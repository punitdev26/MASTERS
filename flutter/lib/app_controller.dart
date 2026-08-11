import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'models.dart';
import 'services/api_service.dart';
import 'services/hardware_service.dart';
import 'services/local_database.dart';

class AppController extends ChangeNotifier {
  AppController({
    ApiService? api,
    LocalDatabase? database,
    HardwareService? hardware,
  }) : api = api ?? ApiService(),
       database = database ?? LocalDatabase(),
       hardware = hardware ?? HardwareService();

  static const _sessionKey = 'master-india-staff-session-v1';
  static const _transactionGroupsKey =
      'master-india-active-transaction-groups-v1';
  static const groupedRecordTypes = {
    'Scrap Weight',
    'Dross Weight',
    'Line Output',
    'Baby Inward',
  };
  final ApiService api;
  final LocalDatabase database;
  final HardwareService hardware;
  StreamSubscription<HardwareState>? _hardwareSubscription;

  bool splash = true;
  bool loading = true;
  bool saving = false;
  bool transactionUpdating = false;
  bool online = false;
  StaffSession? session;
  MasterData masterData = const MasterData();
  List<WeightRecord> records = const [];
  List<WeightRecord> webRecords = const [];
  List<CustomLabel> customLabels = const [];
  List<InventoryTransaction> inventoryTransactions = const [];
  List<WeighbridgeEntry> weighbridgeEntries = const [];
  HardwareState hardwareState = const HardwareState();
  String? message;
  bool messageIsError = false;
  final Random _secureRandom = Random.secure();
  final Map<String, String> activeTransactionIds = {};

  Future<void> initialize() async {
    _hardwareSubscription = hardware.stream.listen((state) {
      hardwareState = state;
      notifyListeners();
    });
    await hardware.initialize();
    hardwareState = hardware.state;
    final preferences = SharedPreferencesAsync();
    final saved = StaffSession.decode(await preferences.getString(_sessionKey));
    await _restoreTransactionGroups(preferences);
    await Future<void>.delayed(const Duration(milliseconds: 1400));
    splash = false;
    if (saved != null) {
      session = saved;
      notifyListeners();
      final valid = await api.validate(saved.token);
      if (!valid) {
        session = null;
        await preferences.remove(_sessionKey);
      } else {
        await refresh();
      }
    }
    loading = false;
    notifyListeners();
  }

  Future<void> login(String email, String password) async {
    loading = true;
    notifyListeners();
    try {
      session = await api.login(email, password);
      await _restoreTransactionGroups(SharedPreferencesAsync());
      await SharedPreferencesAsync().setString(
        _sessionKey,
        jsonEncode(session!.toJson()),
      );
      await refresh();
      showMessage('Welcome ${session!.name}');
    } finally {
      loading = false;
      notifyListeners();
    }
  }

  Future<void> logout() async {
    final token = session?.token;
    session = null;
    masterData = const MasterData();
    records = const [];
    webRecords = const [];
    customLabels = const [];
    inventoryTransactions = const [];
    weighbridgeEntries = const [];
    await SharedPreferencesAsync().remove(_sessionKey);
    notifyListeners();
    if (token != null) {
      try {
        await api.logout(token);
      } catch (_) {}
    }
  }

  Future<void> refresh() async {
    final token = session?.token;
    if (token == null) return;
    final local = await database.records();
    try {
      final payload = await api.loadMasterData(token);
      final summary = MasterData.fromPayload(payload);
      final babyProducts = await Future.wait(
        summary.babyProducts.map((product) async {
          if (product.id <= 0) return product;
          try {
            return await api.loadBabyProduct(token, product.id);
          } catch (_) {
            return product;
          }
        }),
      );
      masterData = summary.withBabyProducts(babyProducts);
      try {
        customLabels = await api.loadCustomLabels(token);
      } catch (_) {
        customLabels = const [];
      }
      try {
        inventoryTransactions = await api.loadInventoryTransactions(token);
      } catch (_) {
        inventoryTransactions = InventoryTransaction.fromPayload(
          payload['inventory'],
        );
      }
      try {
        weighbridgeEntries = await api.loadWeighbridgeEntries(token);
      } catch (_) {
        weighbridgeEntries = const [];
      }
      final private = (payload['privateTransactions'] as List? ?? const [])
          .whereType<Map>()
          .map((item) => WeightRecord.fromJson(Map<String, dynamic>.from(item)))
          .map(_withWeighbridgeDetails)
          .toList();
      webRecords = private;
      final ids = private.map((item) => item.receipt).toSet();
      records = [
        ...private,
        ...local.where((item) => !ids.contains(item.receipt)),
      ];
      online = true;
    } catch (_) {
      records = local;
      online = false;
    }
    notifyListeners();
  }

  WeightRecord _withWeighbridgeDetails(WeightRecord record) {
    if (record.type != 'Truck Entry') return record;
    final entry = weighbridgeEntries
        .where((item) => item.receipt == record.receipt)
        .firstOrNull;
    return entry == null ? record : record.withWeighbridge(entry);
  }

  Future<WeightRecord> saveRecord({
    required String type,
    required String invoice,
    required String material,
    required String variant,
    required double gross,
    required double tare,
    String? truck,
    String? customer,
    bool print = false,
    CustomLabel? labelFormat,
    WeightRecord? inventorySource,
    WeightRecord? motherCoilSource,
    Map<String, String> labelDetails = const {},
    String? driverName,
    String? driverPhone,
    String? partyName,
    String? weighbridge,
    double? entryWeight,
    double? exitWeight,
    DateTime? entryAt,
    DateTime? exitAt,
    String? status,
    String? remarks,
    String? sourceReceipt,
    Future<int?> Function(WeightRecord record)? syncDetails,
  }) async {
    if (saving) {
      throw const ApiException('A record is already being saved.');
    }
    if (gross <= 0) {
      throw const ApiException('Live gross weight is required.');
    }
    final net = double.parse((gross - tare).toStringAsFixed(3));
    if (net < 0) {
      throw const ApiException('Tare weight cannot exceed gross weight.');
    }
    if (material.trim().isEmpty || variant.trim().isEmpty) {
      throw const ApiException('Complete selection details are required.');
    }
    if (print && labelFormat == null) {
      throw const ApiException('Select a custom label format before saving.');
    }
    final transactionId = activeTransactionIds[type];
    if (groupedRecordTypes.contains(type) && transactionId == null) {
      throw const ApiException('Start a transaction before saving an entry.');
    }
    double? motherCoilDebit;
    if (motherCoilSource != null) {
      final available = webRecords.any(
        (record) =>
            record.type == 'Line Output' && record.id == motherCoilSource.id,
      );
      if (!available) {
        throw const ApiException('Select an available web Mother Coil ID.');
      }
      final remaining = motherCoilRemaining(motherCoilSource);
      motherCoilDebit = remaining;
    }
    saving = true;
    notifyListeners();
    final stamp = DateTime.now().millisecondsSinceEpoch.toString();
    final record = WeightRecord(
      id: _newRecordId(type),
      receipt: 'MI-${stamp.substring(stamp.length - 5)}',
      invoice: invoice.trim().isEmpty ? 'PENDING' : invoice.trim(),
      material: material,
      variant: variant,
      gross: gross,
      tare: tare,
      net: net,
      type: type,
      truck: truck?.trim(),
      customer: customer?.trim(),
      operator: session?.name ?? 'Staff',
      printStatus: print ? 'printed' : 'not_required',
      createdAt: DateTime.now(),
      driverName: driverName?.trim(),
      driverPhone: driverPhone?.trim(),
      partyName: partyName?.trim(),
      weighbridge: weighbridge?.trim(),
      entryWeight: entryWeight,
      exitWeight: exitWeight,
      entryAt: entryAt,
      exitAt: exitAt,
      status: status,
      remarks: remarks?.trim(),
      sourceReceipt: sourceReceipt,
    );
    var synced = false;
    try {
      await database.upsert(record, synced: false);
      records = [
        record,
        ...records.where((item) => item.receipt != record.receipt),
      ];
      notifyListeners();
      final weighbridgeEntryId = syncDetails == null
          ? null
          : await syncDetails(record);
      final inventory = _inventoryFor(record, source: inventorySource);
      await api.saveInventory(
        token: session!.token,
        record: record,
        stockCategory: inventory.category,
        itemId: inventory.item.id,
        productionLineId: inventory.line?.id,
        movementType: inventory.movement,
        weighbridgeEntryId: weighbridgeEntryId,
        transactionId: transactionId,
      );
      if (motherCoilSource != null) {
        await _saveMotherCoilConsumption(
          record,
          motherCoilSource,
          motherCoilDebit!,
          transactionId: transactionId,
        );
      }
      synced = true;
      await database.upsert(record, synced: true);
      webRecords = [
        record,
        ...webRecords.where((item) => item.receipt != record.receipt),
      ];
      online = true;
      if (print) {
        try {
          await hardware.printLabel({
            ...record.toJson(),
            ...labelDetails,
            'labelConfig': labelFormat!.toPrintConfig(),
          });
          showMessage('$type saved and label printed.');
        } catch (error) {
          showMessage(
            '$type saved, but the label could not print. Check the printer connection and try again.',
            error: true,
          );
        }
      } else {
        showMessage('$type saved.');
      }
      unawaited(refresh());
      return record;
    } catch (error) {
      online = false;
      showMessage('Online save failed. Tablet backup saved.', error: true);
      if (error is ApiException) rethrow;
      throw ApiException('$error');
    } finally {
      saving = false;
      if (!synced) await database.upsert(record, synced: false);
      notifyListeners();
    }
  }

  Future<WeightRecord> saveTruckEntry({
    required String invoice,
    required String supplier,
    required String material,
    required String variant,
    required String truck,
    String driverName = '',
    String driverPhone = '',
    required String weighbridge,
    String remarks = '',
    required double weight,
  }) {
    if (truck.trim().isEmpty) {
      throw const ApiException('Truck number is required.');
    }
    final bridge = masterData.weighbridges
        .where((item) => item.name == weighbridge)
        .firstOrNull;
    if (bridge == null) {
      throw const ApiException('Select a valid weighbridge.');
    }
    final entryTime = DateTime.now();
    return saveRecord(
      type: 'Truck Entry',
      invoice: invoice,
      material: material,
      variant: variant,
      gross: weight,
      tare: 0,
      truck: truck,
      driverName: driverName,
      driverPhone: driverPhone,
      partyName: supplier,
      weighbridge: weighbridge,
      entryWeight: weight,
      entryAt: entryTime,
      status: 'inside',
      remarks: remarks,
      syncDetails: (record) async {
        final synced = await api.syncWeighbridgeEntry(
          token: session!.token,
          externalId: record.id,
          weighbridgeId: bridge.id,
          receipt: record.receipt,
          truck: truck,
          driverName: driverName,
          driverPhone: driverPhone,
          partyName: supplier,
          materialName: '$material / $variant',
          entryAt: entryTime,
          gross: weight,
          tare: 0,
          status: 'inside',
          remarks: remarks,
        );
        weighbridgeEntries = [
          synced,
          ...weighbridgeEntries.where((item) => item.receipt != synced.receipt),
        ];
        return synced.id;
      },
    );
  }

  Future<WeightRecord> saveTruckExit({
    required WeightRecord? entry,
    required String mode,
    required String dispatchType,
    required String customer,
    String remarks = '',
    required double exitWeight,
  }) {
    if (entry == null) {
      throw const ApiException('Select a truck entry receipt.');
    }
    if (exitWeight <= 0) {
      throw const ApiException('Live truck exit weight is required.');
    }
    final firstWeight = entry.entryWeight ?? entry.gross;
    final gross = max(firstWeight, exitWeight).toDouble();
    final tare = min(firstWeight, exitWeight).toDouble();
    final exitTime = DateTime.now();
    final bridge = masterData.weighbridges
        .where((item) => item.name == entry.weighbridge)
        .firstOrNull;
    final apiEntry = weighbridgeEntries
        .where((item) => item.receipt == entry.receipt)
        .firstOrNull;
    final bridgeId = bridge?.id ?? apiEntry?.weighbridgeId ?? 0;
    if (bridgeId <= 0) {
      throw const ApiException(
        'The entry weighbridge could not be identified.',
      );
    }
    return saveRecord(
      type: 'Truck Exit',
      invoice: entry.invoice,
      material: mode,
      variant: mode == 'Dispatch' ? dispatchType : 'Empty vehicle',
      gross: gross,
      tare: tare,
      truck: entry.truck,
      customer: mode == 'Dispatch' ? customer : '',
      driverName: entry.driverName,
      driverPhone: entry.driverPhone,
      partyName: entry.partyName,
      weighbridge: entry.weighbridge,
      entryWeight: firstWeight,
      exitWeight: exitWeight,
      entryAt: entry.entryAt ?? entry.createdAt,
      exitAt: exitTime,
      status: 'completed',
      remarks: remarks,
      sourceReceipt: entry.receipt,
      syncDetails: (record) async {
        final synced = await api.syncWeighbridgeEntry(
          token: session!.token,
          externalId: apiEntry?.externalId.isNotEmpty == true
              ? apiEntry!.externalId
              : entry.id,
          weighbridgeId: bridgeId,
          receipt: entry.receipt,
          truck: entry.truck ?? '',
          driverName: entry.driverName ?? apiEntry?.driverName ?? '',
          driverPhone: entry.driverPhone ?? apiEntry?.driverPhone ?? '',
          partyName: entry.partyName ?? apiEntry?.partyName ?? customer,
          materialName: apiEntry?.materialName.isNotEmpty == true
              ? apiEntry!.materialName
              : '${entry.material} / ${entry.variant}',
          entryAt:
              entry.entryAt ?? apiEntry?.entryAt ?? entry.createdAt ?? exitTime,
          exitAt: exitTime,
          gross: gross,
          tare: tare,
          status: 'completed',
          remarks: remarks,
        );
        weighbridgeEntries = [
          synced,
          ...weighbridgeEntries.where((item) => item.receipt != synced.receipt),
        ];
        return synced.id;
      },
    );
  }

  WeightRecord? dispatchSource(String mode, String barcode) {
    final source = barcodeSource(barcode);
    if (source == null) return null;
    final sourceType = mode.toLowerCase().contains('baby')
        ? 'Baby Inward'
        : 'Line Output';
    return source.type == sourceType ? source : null;
  }

  List<WeightRecord> get availableMotherCoils => webRecords
      .where(
        (record) =>
            record.type == 'Line Output' && motherCoilRemaining(record) > 0,
      )
      .toList();

  double motherCoilRemaining(WeightRecord source) {
    final code = source.id.trim().toLowerCase();
    final convertedToBaby = records.any(
      (record) =>
          record.type == 'Baby Inward' &&
          (record.invoice.trim().toLowerCase() == code ||
              record.variant.trim().toLowerCase() == code),
    );
    if (convertedToBaby) return 0;
    final dispatched = records
        .where(
          (record) =>
              record.type == 'Dispatch' &&
              record.variant.trim().toLowerCase() == code,
        )
        .fold<double>(0, (total, record) => total + record.net);
    return double.parse(
      (source.net - dispatched).clamp(0, source.net).toStringAsFixed(3),
    );
  }

  Future<WeightRecord> saveBabyInward({
    required WeightRecord? motherCoil,
    required String product,
    Map<String, String> productParameters = const {},
    required double gross,
    required double tare,
    required CustomLabel? labelFormat,
  }) {
    if (motherCoil == null) {
      throw const ApiException('Select an available Mother Coil ID.');
    }
    if (gross - tare <= 0) {
      throw const ApiException('A valid baby inward net weight is required.');
    }
    return saveRecord(
      type: 'Baby Inward',
      invoice: motherCoil.id,
      material: product,
      variant: [
        ...productParameters.entries.map(
          (entry) => '${entry.key}: ${entry.value}',
        ),
        motherCoil.variant.trim(),
      ].where((value) => value.isNotEmpty).join(' · '),
      gross: gross,
      tare: tare,
      print: true,
      labelFormat: labelFormat,
      motherCoilSource: motherCoil,
      labelDetails: {
        for (final entry in productParameters.entries)
          _labelDetailKey(entry.key): entry.value,
        for (final key in const [
          'product_parameters',
          'selected_parameters',
          'parameter_values',
          'parameters',
          'product_parameter',
          'baby_product_parameter',
        ])
          key: productParameters.entries
              .map((entry) => '${entry.key}: ${entry.value}')
              .join(' · '),
      },
    );
  }

  WeightRecord? barcodeSource(String barcode) {
    final code = barcode.trim().toLowerCase();
    if (code.isEmpty) return null;
    return records.cast<WeightRecord?>().firstWhere(
      (record) =>
          (record!.type == 'Line Output' || record.type == 'Baby Inward') &&
          record.id.trim().toLowerCase() == code,
      orElse: () => null,
    );
  }

  double dispatchRemaining(String barcode, WeightRecord source) {
    if (source.type == 'Line Output') return motherCoilRemaining(source);
    final code = barcode.trim().toLowerCase();
    final dispatched = records
        .where(
          (record) =>
              record.type == 'Dispatch' &&
              record.variant.trim().toLowerCase() == code,
        )
        .fold<double>(0, (total, record) => total + record.net);
    return double.parse((source.net - dispatched).toStringAsFixed(3));
  }

  Future<WeightRecord> saveDispatch({
    required String mode,
    required String barcode,
    required String invoice,
    required String customer,
    required double gross,
    required double tare,
  }) {
    final code = barcode.trim();
    final source = dispatchSource(mode, code);
    if (source == null) {
      final otherSource = barcodeSource(code);
      if (otherSource != null) {
        final correctSection = otherSource.type == 'Baby Inward'
            ? 'Baby coil'
            : 'Mother coil';
        throw ApiException(
          'This barcode belongs to a $correctSection. Select $correctSection dispatch.',
        );
      }
      throw const ApiException(
        'Invalid barcode. No available online coil entry matches this code.',
      );
    }
    final quantity = double.parse((gross - tare).toStringAsFixed(3));
    if (quantity <= 0) {
      throw const ApiException('A valid dispatch net weight is required.');
    }
    final remaining = dispatchRemaining(code, source);
    if (remaining <= 0) {
      throw const ApiException(
        'This barcode has already been fully dispatched.',
      );
    }
    if (quantity > remaining) {
      throw ApiException(
        'Dispatch weight exceeds the ${remaining.toStringAsFixed(3)} kg available for this barcode.',
      );
    }
    return saveRecord(
      type: 'Dispatch',
      invoice: invoice,
      material: mode,
      variant: code,
      gross: gross,
      tare: tare,
      customer: customer,
      inventorySource: source,
    );
  }

  String _newRecordId(String type) {
    final prefix = type == 'Line Output'
        ? 'MC'
        : type == 'Baby Inward'
        ? 'BC'
        : 'MI';
    String id;
    do {
      final time = DateTime.now().microsecondsSinceEpoch
          .toRadixString(36)
          .toUpperCase();
      final random = _secureRandom
          .nextInt(0x10000)
          .toRadixString(16)
          .padLeft(4, '0')
          .toUpperCase();
      id = '$prefix-$time-$random';
    } while (records.any((record) => record.id == id));
    return id;
  }

  _InventorySelection _inventoryFor(
    WeightRecord record, {
    WeightRecord? source,
  }) {
    final category = record.type == 'Dross Weight'
        ? 'dross'
        : record.type == 'Line Output'
        ? 'mother_coil'
        : record.type == 'Baby Inward'
        ? 'baby_product'
        : record.type == 'Dispatch' &&
              record.material.toLowerCase().contains('baby')
        ? 'baby_product'
        : record.type == 'Dispatch'
        ? 'mother_coil'
        : 'scrap';
    final available = masterData.itemsByCategory[category] ?? const <ApiItem>[];
    if (available.isEmpty) {
      throw const ApiException('No matching API inventory item is configured.');
    }
    final lookup = source ?? record;
    final terms = '${lookup.material} ${lookup.variant} ${lookup.invoice}'
        .toLowerCase();
    final item = available.cast<ApiItem?>().firstWhere(
      (candidate) => terms.contains(candidate!.name.toLowerCase()),
      orElse: () => available.first,
    )!;
    final line = masterData.productionLines.cast<ApiItem?>().firstWhere(
      (candidate) =>
          record.variant.toLowerCase().contains(candidate!.name.toLowerCase()),
      orElse: () => null,
    );
    final movement = record.type == 'Dispatch'
        ? 'outward'
        : record.type == 'Truck Entry'
        ? 'inward'
        : 'produced';
    return _InventorySelection(category, item, line, movement);
  }

  Future<void> _saveMotherCoilConsumption(
    WeightRecord babyRecord,
    WeightRecord motherCoil,
    double quantity, {
    String? transactionId,
  }) async {
    final items =
        masterData.itemsByCategory['mother_coil'] ?? const <ApiItem>[];
    if (items.isEmpty) {
      throw const ApiException('No Mother Coil inventory item is configured.');
    }
    final terms =
        '${motherCoil.material} ${motherCoil.variant} ${motherCoil.invoice}'
            .toLowerCase();
    final item = items.cast<ApiItem?>().firstWhere(
      (candidate) => terms.contains(candidate!.name.toLowerCase()),
      orElse: () => items.first,
    )!;
    final line = masterData.productionLines.cast<ApiItem?>().firstWhere(
      (candidate) => motherCoil.variant.toLowerCase().contains(
        candidate!.name.toLowerCase(),
      ),
      orElse: () => null,
    );
    await api.saveInventory(
      token: session!.token,
      record: babyRecord,
      stockCategory: 'mother_coil',
      itemId: item.id,
      productionLineId: line?.id,
      movementType: 'outward',
      referenceNumber: '${babyRecord.receipt}-MC',
      quantity: quantity,
      includeTransaction: false,
      transactionId: transactionId,
      remarks: 'Baby Inward · Mother Coil ${motherCoil.id} · ${babyRecord.id}',
    );
  }

  String? activeTransactionId(String recordType) =>
      activeTransactionIds[recordType];

  Future<void> startTransaction(String recordType) async {
    if (!groupedRecordTypes.contains(recordType)) {
      throw const ApiException('This screen does not use transaction groups.');
    }
    if (activeTransactionIds.containsKey(recordType)) {
      throw const ApiException('This transaction is already active.');
    }
    final token = session?.token;
    if (token == null) throw const ApiException('Staff login is required.');
    transactionUpdating = true;
    notifyListeners();
    try {
      final suffix = recordType
          .replaceAll(RegExp(r'[^A-Za-z]'), '')
          .toUpperCase();
      final requestedId =
          'TXN-APP-${DateTime.now().millisecondsSinceEpoch}-$suffix';
      final transactionId = await api.startTransactionGroup(
        token: token,
        transactionId: requestedId,
        remarks: '$recordType transaction started from Master India app',
      );
      activeTransactionIds[recordType] = transactionId;
      await _saveTransactionGroups();
      showMessage('$recordType transaction started: $transactionId');
    } finally {
      transactionUpdating = false;
      notifyListeners();
    }
  }

  Future<void> stopTransaction(String recordType) async {
    final transactionId = activeTransactionIds[recordType];
    if (transactionId == null) {
      throw const ApiException('No active transaction to stop.');
    }
    final token = session?.token;
    if (token == null) throw const ApiException('Staff login is required.');
    transactionUpdating = true;
    notifyListeners();
    try {
      await api.stopTransactionGroup(
        token: token,
        transactionId: transactionId,
        remarks: '$recordType transaction completed from Master India app',
      );
      activeTransactionIds.remove(recordType);
      await _saveTransactionGroups();
      showMessage('$recordType transaction completed: $transactionId');
    } finally {
      transactionUpdating = false;
      notifyListeners();
    }
  }

  Future<void> _restoreTransactionGroups(
    SharedPreferencesAsync preferences,
  ) async {
    activeTransactionIds.clear();
    final saved = await preferences.getString(_transactionGroupsKey);
    if (saved == null || saved.isEmpty) return;
    try {
      final decoded = jsonDecode(saved);
      if (decoded is Map) {
        for (final entry in decoded.entries) {
          final type = '${entry.key}';
          final id = '${entry.value}'.trim();
          if (groupedRecordTypes.contains(type) && id.isNotEmpty) {
            activeTransactionIds[type] = id;
          }
        }
      }
    } catch (_) {}
  }

  Future<void> _saveTransactionGroups() => SharedPreferencesAsync().setString(
    _transactionGroupsKey,
    jsonEncode(activeTransactionIds),
  );

  Future<void> exportPdf() async {
    final token = session?.token;
    if (token == null) return;
    final bytes = await api.inventoryReport(token);
    await hardware.savePdf(bytes, 'Master-India-Inventory.pdf');
    showMessage('Inventory PDF saved in Downloads.');
  }

  Future<void> reprintLabel(WeightRecord record, {CustomLabel? format}) async {
    try {
      await hardware.printLabel({
        ...record.toJson(),
        ..._labelDetailsFromVariant(record.variant),
        if (format != null) 'labelConfig': format.toPrintConfig(),
      });
      showMessage('${record.id} label printed.');
    } catch (_) {
      showMessage(
        'Label could not print. Check the printer connection and try again.',
        error: true,
      );
    }
  }

  void showMessage(String value, {bool error = false}) {
    message = value;
    messageIsError = error;
    notifyListeners();
    Future<void>.delayed(const Duration(seconds: 3), () {
      if (message == value) {
        message = null;
        notifyListeners();
      }
    });
  }

  @override
  void dispose() {
    _hardwareSubscription?.cancel();
    hardware.dispose();
    super.dispose();
  }
}

String _labelDetailKey(String value) => value
    .trim()
    .replaceAllMapped(
      RegExp(r'([a-z0-9])([A-Z])'),
      (match) => '${match.group(1)}_${match.group(2)}',
    )
    .toLowerCase()
    .replaceAll(RegExp(r'[^a-z0-9]+'), '_')
    .replaceAll(RegExp(r'^_+|_+$'), '');

Map<String, String> _labelDetailsFromVariant(String variant) {
  final details = <String, String>{};
  final labels = <String>[];
  for (final part in variant.split(RegExp(r'\s*[\u00b7|]\s*'))) {
    final separator = part.indexOf(':');
    if (separator <= 0) continue;
    final name = part.substring(0, separator).trim();
    final value = part.substring(separator + 1).trim();
    final key = _labelDetailKey(name);
    if (key.isEmpty || value.isEmpty) continue;
    details[key] = value;
    labels.add('$name: $value');
  }
  if (labels.isNotEmpty) details['product_parameters'] = labels.join(' · ');
  return details;
}

class _InventorySelection {
  const _InventorySelection(this.category, this.item, this.line, this.movement);
  final String category;
  final ApiItem item;
  final ApiItem? line;
  final String movement;
}
