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
  static const _testModeKey = 'master-india-test-mode-v1';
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
  bool testMode = false;
  StaffSession? session;
  MasterData masterData = const MasterData();
  List<WeightRecord> records = const [];
  List<WeightRecord> webRecords = const [];
  List<WeightRecord> liveMotherCoils = const [];
  List<CustomLabel> customLabels = const [];
  List<InventoryTransaction> inventoryTransactions = const [];
  List<WeighbridgeEntry> weighbridgeEntries = const [];
  HardwareState hardwareState = const HardwareState();
  String? message;
  bool messageIsError = false;
  final Random _secureRandom = Random.secure();
  final Map<String, String> activeTransactionIds = {};
  Map<String, dynamic>? lastLabelPreview;

  double get liveWeight => hardwareState.liveWeight;
  bool get weightAvailable => testMode || hardwareState.scaleConnected;

  Future<void> initialize() async {
    _hardwareSubscription = hardware.stream.listen((state) {
      hardwareState = state;
      notifyListeners();
    });
    await hardware.initialize();
    hardwareState = hardware.state;
    final preferences = SharedPreferencesAsync();
    testMode = await preferences.getBool(_testModeKey) ?? false;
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
    liveMotherCoils = const [];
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
        masterData = masterData.withProductionLines(
          await api.loadProductionLines(token),
        );
      } catch (_) {}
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
      var availableMotherCoils = const <WeightRecord>[];
      try {
        availableMotherCoils = await api.loadAvailableMotherCoils(token);
      } catch (_) {}
      liveMotherCoils = availableMotherCoils;
      final privateIds = private.map((item) => item.id).toSet();
      webRecords = [
        ...availableMotherCoils.where((item) => !privateIds.contains(item.id)),
        ...private,
      ];
      final ids = private.map((item) => item.receipt).toSet();
      records = [
        ...private,
        ...local.where((item) => !ids.contains(item.receipt)),
      ];
      online = true;
    } catch (_) {
      liveMotherCoils = const [];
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
    WeightRecord? scrapMotherCoilSource,
    bool postInventory = true,
    String? inventoryMovement,
    String? inventorySourceModule,
    String? inventoryRemarks,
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
    String? recordId,
    int? productionLineId,
    String? productionLineCode,
    String? parentRecordId,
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
    var transactionId = activeTransactionIds[type];
    if (groupedRecordTypes.contains(type) && transactionId == null) {
      transactionId = await _startTransaction(type, announce: false);
    }
    double? motherCoilDebit;
    if (motherCoilSource != null) {
      final available = webRecords
          .followedBy(records)
          .any(
            (record) =>
                record.type == 'Line Output' &&
                !record.isTest &&
                record.id == motherCoilSource.id,
          );
      if (!available) {
        throw const ApiException('Select an available web Mother Coil ID.');
      }
      final remaining = motherCoilRemaining(motherCoilSource);
      motherCoilDebit = net;
      if (motherCoilDebit > remaining) {
        throw ApiException(
          'Baby coil weight exceeds the ${remaining.toStringAsFixed(3)} kg available in this Mother Coil.',
        );
      }
    }
    if (scrapMotherCoilSource != null) {
      final remaining = motherCoilRemaining(scrapMotherCoilSource);
      if (net > remaining) {
        throw ApiException(
          'Scrap weight exceeds the ${remaining.toStringAsFixed(3)} kg available in this Mother Coil.',
        );
      }
    }
    saving = true;
    notifyListeners();
    final stamp = DateTime.now().millisecondsSinceEpoch.toString();
    final record = WeightRecord(
      id: recordId ?? _newRecordId(type),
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
      printStatus: print
          ? (testMode ? 'test_preview' : 'printed')
          : 'not_required',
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
      productionLineId: productionLineId,
      productionLineCode: productionLineCode,
      isTest: false,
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
      if (postInventory) {
        final inventory = _inventoryFor(
          record,
          source: inventorySource,
          movementOverride: inventoryMovement,
        );
        await api.saveInventory(
          token: session!.token,
          record: record,
          stockCategory: inventory.category,
          itemId: inventory.item.id,
          productionLineId: inventory.line?.id,
          movementType: inventory.movement,
          sourceModule: inventorySourceModule ?? _sourceModuleFor(record.type),
          remarks: inventoryRemarks,
          weighbridgeEntryId: weighbridgeEntryId,
          transactionId: transactionId,
          parentRecordId: parentRecordId ?? scrapMotherCoilSource?.id,
        );
      } else {
        await api.saveOperationalRecord(token: session!.token, record: record);
      }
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
        final preview = {
          ...record.toJson(),
          ...labelDetails,
          if (labelFormat != null) 'labelConfig': labelFormat.toPrintConfig(),
        };
        lastLabelPreview = preview;
        if (testMode) {
          showMessage('$type saved to live inventory. Label preview is ready.');
        } else {
          unawaited(_printLabelInBackground(type, preview));
          showMessage('$type saved. Printing label…');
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
      postInventory: false,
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
          inventoryPostingRequired: true,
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
      postInventory: mode == 'Empty exit',
      inventorySource: entry,
      inventoryMovement: 'inward',
      inventorySourceModule: 'weighbridge_inward',
      inventoryRemarks:
          'Weighbridge inward · ${entry.receipt} · ${entry.material} / ${entry.variant}',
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
          inventoryPostingRequired: mode == 'Empty exit',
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
      .followedBy(records)
      .where(
        (record) =>
            record.type == 'Line Output' &&
            !record.isTest &&
            motherCoilRemaining(record) > 0,
      )
      .fold(<String, WeightRecord>{}, (rows, record) {
        rows[record.id] = record;
        return rows;
      })
      .values
      .toList();

  List<WeightRecord> get selectableMotherCoils {
    final source = liveMotherCoils.isNotEmpty
        ? liveMotherCoils
        : availableMotherCoils;
    return source
        .where(
          (record) =>
              record.type == 'Line Output' &&
              !record.isTest &&
              motherCoilRemaining(record) > 0,
        )
        .fold(<String, WeightRecord>{}, (rows, record) {
          rows[record.id] = record;
          return rows;
        })
        .values
        .toList();
  }

  double motherCoilRemaining(WeightRecord source) {
    final code = source.id.trim().toLowerCase();
    final hasOriginalLocalRecord = records.any(
      (record) =>
          record.type == 'Line Output' &&
          record.id.trim().toLowerCase() == code &&
          record.receipt == source.receipt,
    );
    if (!hasOriginalLocalRecord) {
      return double.parse(source.net.clamp(0, source.net).toStringAsFixed(3));
    }
    final babyConsumed = records
        .where(
          (record) =>
              record.type == 'Baby Inward' &&
              record.isTest == source.isTest &&
              (record.invoice.trim().toLowerCase() == code ||
                  record.variant.trim().toLowerCase() == code),
        )
        .fold<double>(0, (total, record) => total + record.net);
    final scrapConsumed = records
        .where(
          (record) =>
              record.type == 'Scrap Weight' &&
              record.isTest == source.isTest &&
              (record.invoice.trim().toLowerCase() == code ||
                  record.sourceReceipt?.trim().toLowerCase() == code),
        )
        .fold<double>(0, (total, record) => total + record.net);
    final dispatched = records
        .where(
          (record) =>
              record.type == 'Dispatch' &&
              record.isTest == source.isTest &&
              record.variant.trim().toLowerCase() == code,
        )
        .fold<double>(0, (total, record) => total + record.net);
    return double.parse(
      (source.net - babyConsumed - scrapConsumed - dispatched)
          .clamp(0, source.net)
          .toStringAsFixed(3),
    );
  }

  Future<WeightRecord> saveLineOutput({
    required ApiItem line,
    required String coil,
    required String alloy,
    required double gross,
    required double tare,
    required CustomLabel? labelFormat,
    bool printLabel = true,
  }) async {
    final id = await _coilId(type: 'mother', line: line);
    return saveRecord(
      type: 'Line Output',
      invoice: coil,
      material: alloy,
      variant: line.name,
      gross: gross,
      tare: tare,
      print: printLabel,
      labelFormat: labelFormat,
      recordId: id,
      productionLineId: line.id,
      productionLineCode: line.code,
    );
  }

  Future<WeightRecord> saveBabyInward({
    required WeightRecord? motherCoil,
    required String product,
    Map<String, String> productParameters = const {},
    String manualGrossLabel = '',
    double additionalGrossWeight = 0,
    required double gross,
    required double tare,
    required CustomLabel? labelFormat,
  }) async {
    if (motherCoil == null) {
      throw const ApiException('Select an available Mother Coil ID.');
    }
    if (gross - tare <= 0) {
      throw const ApiException('A valid baby inward net weight is required.');
    }
    final line = masterData.productionLines.cast<ApiItem?>().firstWhere(
      (candidate) =>
          candidate!.id == motherCoil.productionLineId ||
          candidate.name.toLowerCase() == motherCoil.variant.toLowerCase(),
      orElse: () => null,
    );
    if (line == null) {
      throw const ApiException(
        'The Mother Coil production line is unavailable.',
      );
    }
    final scaleNet = gross - tare;
    final double additionalWeight = additionalGrossWeight < 0
        ? 0.0
        : additionalGrossWeight;
    final double labelGross = additionalWeight > 0
        ? scaleNet + additionalWeight
        : gross;
    final double labelTare = additionalWeight > 0 ? additionalWeight : tare;
    final cleanManualGrossLabel = manualGrossLabel.trim().isEmpty
        ? 'Packing Weight'
        : manualGrossLabel.trim();
    final parameterText = productParameters.entries
        .map((entry) => '${entry.key}: ${entry.value}')
        .join(' · ');
    final id = await _coilId(
      type: 'baby',
      line: line,
      parentRecordId: motherCoil.id,
    );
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
      gross: labelGross,
      tare: labelTare,
      print: true,
      labelFormat: labelFormat,
      motherCoilSource: motherCoil,
      recordId: id,
      productionLineId: line.id,
      productionLineCode: line.code,
      parentRecordId: motherCoil.id,
      labelDetails: {
        for (final entry in productParameters.entries)
          _labelDetailKey(entry.key): entry.value,
        if (additionalWeight > 0) ...{
          _labelDetailKey(cleanManualGrossLabel): _formatWeight(
            additionalWeight,
          ),
          'manual_gross_weight': _formatWeight(additionalWeight),
          'packing_weight': _formatWeight(additionalWeight),
          'additional_weight': _formatWeight(additionalWeight),
          'label_gross_weight': _formatWeight(labelGross),
          'scale_net_weight': _formatWeight(scaleNet),
        },
        for (final key in const [
          'product_parameters',
          'selected_parameters',
          'parameter_values',
          'parameters',
          'product_parameter',
          'baby_product_parameter',
        ])
          key: parameterText,
      },
    );
  }

  Future<WeightRecord> saveScrapWeight({
    required String mode,
    required String line,
    required String material,
    required double gross,
    required double tare,
    WeightRecord? motherCoil,
  }) {
    final fromMotherCoil =
        (mode == 'Production line to scrap' || mode == 'Line to scrap yard') &&
        motherCoil != null;
    return saveRecord(
      type: 'Scrap Weight',
      invoice: fromMotherCoil ? motherCoil.id : 'INTERNAL',
      material: material,
      variant: '$mode · $line',
      gross: gross,
      tare: tare,
      inventoryMovement: mode == 'Scrap yard to line' ? 'used' : 'produced',
      inventorySourceModule: mode == 'Scrap yard to line'
          ? 'scrap_yard_to_line'
          : 'line_to_scrap_yard',
      inventoryRemarks: fromMotherCoil
          ? '$mode · $line · $material · Mother Coil ${motherCoil.id}'
          : '$mode · $line · $material',
      scrapMotherCoilSource: fromMotherCoil ? motherCoil : null,
      sourceReceipt: fromMotherCoil ? motherCoil.id : null,
    );
  }

  WeightRecord? barcodeSource(String barcode) {
    final code = barcode.trim().toLowerCase();
    if (code.isEmpty) return null;
    return records.cast<WeightRecord?>().firstWhere(
      (record) =>
          (record!.type == 'Line Output' || record.type == 'Baby Inward') &&
          !record.isTest &&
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
              record.isTest == source.isTest &&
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

  Future<String> _coilId({
    required String type,
    required ApiItem line,
    String? parentRecordId,
  }) async {
    final token = session?.token;
    if (token == null) throw const ApiException('Staff login is required.');
    return api.reserveCoilId(
      token: token,
      productionLineId: line.id,
      coilType: type,
      parentRecordId: parentRecordId,
    );
  }

  _InventorySelection _inventoryFor(
    WeightRecord record, {
    WeightRecord? source,
    String? movementOverride,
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
    final item = _exactInventoryItem(category, available, lookup);
    final line = masterData.productionLines.cast<ApiItem?>().firstWhere(
      (candidate) =>
          record.variant.toLowerCase().contains(candidate!.name.toLowerCase()),
      orElse: () => null,
    );
    final movement =
        movementOverride ??
        (record.type == 'Dispatch'
            ? 'outward'
            : record.type == 'Truck Entry'
            ? 'inward'
            : 'produced');
    return _InventorySelection(category, item, line, movement);
  }

  ApiItem _exactInventoryItem(
    String category,
    List<ApiItem> available,
    WeightRecord lookup,
  ) {
    final aliases = <String>{
      _normalInventoryName(lookup.material),
      _normalInventoryName(lookup.invoice),
      _normalInventoryName('${lookup.material} ${lookup.variant}'),
    }..removeWhere((value) => value.isEmpty || value == 'internal');
    final exact = available
        .where(
          (candidate) => aliases.contains(_normalInventoryName(candidate.name)),
        )
        .toList();
    if (exact.length == 1) return exact.single;

    // Dross screens select a dross type. A type is safe only when it maps to
    // exactly one configured inventory item; ambiguity must be fixed in master
    // data instead of silently posting to the first item.
    if (category == 'dross') {
      final selectedType = _normalInventoryName(lookup.material);
      final typeMatches = available
          .where(
            (candidate) => _normalInventoryName(
              candidate.name,
            ).startsWith('$selectedType '),
          )
          .toList();
      if (typeMatches.length == 1) return typeMatches.single;
    }

    throw ApiException(
      'No exact $category inventory item matches "${lookup.material}". Check the master-data mapping before saving.',
    );
  }

  String _sourceModuleFor(String recordType) => switch (recordType) {
    'Scrap Weight' => 'line_to_scrap_yard',
    'Dross Weight' => 'dross_weight',
    'Line Output' => 'line_output',
    'Baby Inward' => 'baby_inward',
    'Dispatch' => 'coil_dispatch',
    _ => 'admin_inventory',
  };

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
    final item = _exactInventoryItem('mother_coil', items, motherCoil);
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
      sourceModule: 'baby_inward_mother_consumption',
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
    await _startTransaction(recordType);
  }

  Future<String> _startTransaction(
    String recordType, {
    bool announce = true,
  }) async {
    if (!groupedRecordTypes.contains(recordType)) {
      throw const ApiException('This screen does not use transaction groups.');
    }
    if (activeTransactionIds.containsKey(recordType)) {
      return activeTransactionIds[recordType]!;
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
      if (announce) {
        showMessage('$recordType transaction started: $transactionId');
      }
      return transactionId;
    } finally {
      transactionUpdating = false;
      notifyListeners();
    }
  }

  Future<void> _printLabelInBackground(
    String recordType,
    Map<String, dynamic> preview,
  ) async {
    try {
      await hardware.printLabel({...preview});
      showMessage('$recordType label printed.');
    } catch (_) {
      showMessage(
        '$recordType was saved, but the label could not print. Check the printer connection and use Reprint.',
        error: true,
      );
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
          if (groupedRecordTypes.contains(type) &&
              id.isNotEmpty &&
              !id.startsWith('TEST-')) {
            activeTransactionIds[type] = id;
          }
        }
      }
    } catch (_) {}
  }

  Future<void> _saveTransactionGroups() async {
    try {
      await SharedPreferencesAsync().setString(
        _transactionGroupsKey,
        jsonEncode(activeTransactionIds),
      );
    } catch (_) {
      // The server and in-memory transaction remain authoritative if local
      // preference storage is temporarily unavailable.
    }
  }

  Future<void> exportPdf() async {
    final token = session?.token;
    if (token == null) return;
    final bytes = await api.inventoryReport(token);
    await hardware.savePdf(bytes, 'Master-India-Inventory.pdf');
    showMessage('Inventory PDF saved in Downloads.');
  }

  Future<void> reprintLabel(WeightRecord record, {CustomLabel? format}) async {
    if (testMode) {
      lastLabelPreview = {
        ...record.toJson(),
        ..._labelDetailsFromVariant(record.variant),
        if (format != null) 'labelConfig': format.toPrintConfig(),
      };
      showMessage('${record.id} label preview is ready.');
      return;
    }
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

  Future<void> setTestMode(bool enabled) async {
    testMode = enabled;
    activeTransactionIds.removeWhere((_, id) => id.startsWith('TEST-'));
    await _saveTransactionGroups();
    await SharedPreferencesAsync().setBool(_testModeKey, enabled);
    showMessage(
      enabled
          ? 'Manual Hardware Mode enabled. Live inventory sync remains active.'
          : 'Hardware Mode enabled. Live scale and printer are active.',
    );
    notifyListeners();
  }

  void setTestWeight(double value) {
    if (!testMode) return;
    hardwareState = hardwareState.copyWith(
      liveWeight: value < 0 ? 0 : value,
      scaleName: 'Manual test weight',
    );
    notifyListeners();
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

String _formatWeight(double value) =>
    value.toStringAsFixed(value.truncateToDouble() == value ? 0 : 3);

String _normalInventoryName(String value) => value
    .trim()
    .toLowerCase()
    .replaceAll(RegExp(r'[^a-z0-9]+'), ' ')
    .replaceAll(RegExp(r'\s+'), ' ')
    .trim();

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
