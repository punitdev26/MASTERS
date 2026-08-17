import 'package:flutter_test/flutter_test.dart';
import 'package:master_india/app_controller.dart';
import 'package:master_india/models.dart';
import 'package:master_india/services/api_service.dart';
import 'package:master_india/services/hardware_service.dart';
import 'package:master_india/services/local_database.dart';

class _InventoryCall {
  const _InventoryCall({
    required this.category,
    required this.itemId,
    required this.movement,
    required this.sourceModule,
    required this.transactionId,
    required this.quantity,
  });

  final String category;
  final int itemId;
  final String movement;
  final String? sourceModule;
  final String? transactionId;
  final double? quantity;
}

class _FakeApi extends ApiService {
  final inventoryCalls = <_InventoryCall>[];
  int weighbridgeCalls = 0;
  int operationalCalls = 0;
  int reserveCoilIdCalls = 0;
  int startGroupCalls = 0;
  int stopGroupCalls = 0;

  @override
  Future<String> reserveCoilId({
    required String token,
    required int productionLineId,
    required String coilType,
    String? parentRecordId,
  }) async {
    reserveCoilIdCalls++;
    return coilType == 'mother' ? 'PL01MC2608131' : 'PL01BC2608131';
  }

  @override
  Future<String> startTransactionGroup({
    required String token,
    required String transactionId,
    required String remarks,
  }) async {
    startGroupCalls++;
    return transactionId;
  }

  @override
  Future<void> stopTransactionGroup({
    required String token,
    required String transactionId,
    required String remarks,
  }) async {
    stopGroupCalls++;
  }

  @override
  Future<void> saveInventory({
    required String token,
    required WeightRecord record,
    required String stockCategory,
    required int itemId,
    int? productionLineId,
    required String movementType,
    String? referenceNumber,
    double? quantity,
    bool includeTransaction = true,
    String? remarks,
    String? sourceModule,
    int? weighbridgeEntryId,
    String? transactionId,
    String? parentRecordId,
  }) async {
    inventoryCalls.add(
      _InventoryCall(
        category: stockCategory,
        itemId: itemId,
        movement: movementType,
        sourceModule: sourceModule,
        transactionId: transactionId,
        quantity: quantity,
      ),
    );
  }

  @override
  Future<void> saveOperationalRecord({
    required String token,
    required WeightRecord record,
    String? transactionId,
  }) async {
    operationalCalls++;
  }

  @override
  Future<WeighbridgeEntry> syncWeighbridgeEntry({
    required String token,
    required String externalId,
    required int weighbridgeId,
    required String receipt,
    required String truck,
    required String driverName,
    required String driverPhone,
    required String partyName,
    required String materialName,
    required DateTime entryAt,
    DateTime? exitAt,
    required double gross,
    required double tare,
    required String status,
    required String remarks,
    bool inventoryPostingRequired = true,
  }) async {
    weighbridgeCalls++;
    return WeighbridgeEntry(
      id: 10,
      externalId: externalId,
      weighbridgeId: weighbridgeId,
      weighbridge: 'Main Scale',
      receipt: receipt,
      truck: truck,
      driverName: driverName,
      driverPhone: driverPhone,
      partyName: partyName,
      materialName: materialName,
      gross: gross,
      tare: tare,
      net: gross - tare,
      status: status,
      remarks: remarks,
      entryAt: entryAt,
      exitAt: exitAt,
      inventoryPostingRequired: inventoryPostingRequired,
    );
  }

  @override
  Future<Map<String, dynamic>> loadMasterData(String token) async => const {};

  @override
  Future<List<CustomLabel>> loadCustomLabels(String token) async => const [];

  @override
  Future<List<InventoryTransaction>> loadInventoryTransactions(
    String token,
  ) async => const [];

  @override
  Future<List<WeighbridgeEntry>> loadWeighbridgeEntries(String token) async =>
      const [];
}

class _FakeDatabase extends LocalDatabase {
  final saved = <WeightRecord>[];

  @override
  Future<List<WeightRecord>> records() async => List.of(saved);

  @override
  Future<void> upsert(WeightRecord record, {required bool synced}) async {
    saved.removeWhere((item) => item.receipt == record.receipt);
    saved.add(record);
  }
}

class _FakeHardware extends HardwareService {
  int printCalls = 0;

  @override
  Future<void> printLabel(Map<String, dynamic> record) async {
    printCalls++;
  }

  @override
  Future<void> dispose() async {}
}

AppController _controller(_FakeApi api) {
  final controller = AppController(
    api: api,
    database: _FakeDatabase(),
    hardware: _FakeHardware(),
  );
  controller.session = const StaffSession(
    token: 'test-token',
    user: {'name': 'Operator'},
  );
  controller.masterData = const MasterData(
    weighbridges: [ApiItem(id: 1, name: 'Main Scale')],
    productionLines: [ApiItem(id: 2, name: 'Line 01')],
    itemsByCategory: {
      'scrap': [ApiItem(id: 3, name: 'Aluminium Scrap · Clean')],
    },
  );
  return controller;
}

void main() {
  test(
    'truck entry syncs weighbridge but does not add scrap inventory',
    () async {
      final api = _FakeApi();
      final controller = _controller(api);

      await controller.saveTruckEntry(
        invoice: 'INV-1',
        supplier: 'Supplier',
        material: 'Aluminium Scrap',
        variant: 'Clean',
        truck: 'GJ-01-AA-0001',
        weighbridge: 'Main Scale',
        weight: 25000,
      );

      expect(api.weighbridgeCalls, 1);
      expect(api.inventoryCalls, isEmpty);
      expect(api.operationalCalls, 1);
      await Future<void>.delayed(const Duration(milliseconds: 20));
      controller.dispose();
    },
  );

  test(
    'manual hardware mode keeps live transaction inventory and coil ID sync',
    () async {
      final api = _FakeApi();
      final hardware = _FakeHardware();
      final controller = AppController(
        api: api,
        database: _FakeDatabase(),
        hardware: hardware,
      );
      controller.session = const StaffSession(
        token: 'live-token',
        user: {'name': 'Operator'},
      );
      controller.masterData = const MasterData(
        productionLines: [ApiItem(id: 2, name: 'Line 01', code: 'PL01')],
        itemsByCategory: {
          'mother_coil': [ApiItem(id: 8, name: 'Standard Mother')],
        },
      );
      controller.testMode = true;
      controller.setTestWeight(510);
      final record = await controller.saveLineOutput(
        line: controller.masterData.productionLines.single,
        coil: 'Standard Mother',
        alloy: 'Alloy 1100',
        gross: controller.liveWeight,
        tare: 10,
        labelFormat: const CustomLabel(
          id: 'label-1',
          name: 'Mother Coil',
          fields: [],
        ),
      );

      expect(api.reserveCoilIdCalls, 1);
      expect(api.startGroupCalls, 1);
      expect(api.inventoryCalls, hasLength(1));
      expect(api.inventoryCalls.single.category, 'mother_coil');
      expect(api.inventoryCalls.single.transactionId, isNotNull);
      expect(
        controller.activeTransactionId('Line Output'),
        api.inventoryCalls.single.transactionId,
      );
      expect(record.id, 'PL01MC2608131');
      expect(record.isTest, isFalse);
      expect(controller.lastLabelPreview?['id'], record.id);
      expect(hardware.printCalls, 0);
      await Future<void>.delayed(const Duration(milliseconds: 20));
      controller.dispose();
    },
  );

  test('completed empty exit adds only net scrap once', () async {
    final api = _FakeApi();
    final controller = _controller(api);
    final entry = WeightRecord(
      id: 'TRUCK-1',
      receipt: 'WB-1',
      invoice: 'INV-1',
      material: 'Aluminium Scrap',
      variant: 'Clean',
      gross: 25000,
      tare: 0,
      net: 25000,
      type: 'Truck Entry',
      truck: 'GJ-01-AA-0001',
      partyName: 'Supplier',
      weighbridge: 'Main Scale',
      entryWeight: 25000,
      entryAt: DateTime(2026, 8, 12, 9),
    );
    controller.weighbridgeEntries = [
      WeighbridgeEntry(
        id: 10,
        externalId: entry.id,
        weighbridgeId: 1,
        weighbridge: 'Main Scale',
        receipt: entry.receipt,
        truck: entry.truck!,
        driverName: '',
        driverPhone: '',
        partyName: 'Supplier',
        materialName: 'Aluminium Scrap / Clean',
        gross: 25000,
        tare: 0,
        net: 25000,
        status: 'inside',
        remarks: '',
      ),
    ];

    final result = await controller.saveTruckExit(
      entry: entry,
      mode: 'Empty exit',
      dispatchType: 'Finished goods',
      customer: '',
      exitWeight: 10000,
    );

    expect(result.net, 15000);
    expect(api.inventoryCalls, hasLength(1));
    expect(api.inventoryCalls.single.category, 'scrap');
    expect(api.inventoryCalls.single.itemId, 3);
    expect(api.inventoryCalls.single.movement, 'inward');
    expect(api.inventoryCalls.single.sourceModule, 'weighbridge_inward');
    await Future<void>.delayed(const Duration(milliseconds: 20));
    controller.dispose();
  });

  test(
    'dispatch-mode truck exit completes weighbridge without adding scrap',
    () async {
      final api = _FakeApi();
      final controller = _controller(api);
      final entry = WeightRecord(
        id: 'TRUCK-2',
        receipt: 'WB-2',
        invoice: 'INV-2',
        material: 'Aluminium Scrap',
        variant: 'Clean',
        gross: 10000,
        tare: 0,
        net: 10000,
        type: 'Truck Entry',
        truck: 'GJ-01-AA-0002',
        weighbridge: 'Main Scale',
        entryWeight: 10000,
        entryAt: DateTime(2026, 8, 12, 9),
      );
      controller.weighbridgeEntries = [
        WeighbridgeEntry(
          id: 11,
          externalId: entry.id,
          weighbridgeId: 1,
          weighbridge: 'Main Scale',
          receipt: entry.receipt,
          truck: entry.truck!,
          driverName: '',
          driverPhone: '',
          partyName: '',
          materialName: 'Aluminium Scrap / Clean',
          gross: 10000,
          tare: 0,
          net: 10000,
          status: 'inside',
          remarks: '',
        ),
      ];

      await controller.saveTruckExit(
        entry: entry,
        mode: 'Dispatch',
        dispatchType: 'Finished goods',
        customer: 'Customer',
        exitWeight: 25000,
      );

      expect(api.weighbridgeCalls, 1);
      expect(api.inventoryCalls, isEmpty);
      expect(api.operationalCalls, 1);
      await Future<void>.delayed(const Duration(milliseconds: 20));
      controller.dispose();
    },
  );

  test(
    'scrap directions use minus for yard to line and plus for return',
    () async {
      final api = _FakeApi();
      final controller = _controller(api);
      controller.activeTransactionIds['Scrap Weight'] = 'TXN-SCRAP-1';

      await controller.saveRecord(
        type: 'Scrap Weight',
        invoice: 'INTERNAL',
        material: 'Aluminium Scrap · Clean',
        variant: 'Scrap yard to line · Line 01',
        gross: 400,
        tare: 0,
        inventoryMovement: 'used',
        inventorySourceModule: 'scrap_yard_to_line',
      );
      await controller.saveRecord(
        type: 'Scrap Weight',
        invoice: 'INTERNAL',
        material: 'Aluminium Scrap · Clean',
        variant: 'Line to scrap yard · Line 01',
        gross: 75,
        tare: 0,
        inventoryMovement: 'produced',
        inventorySourceModule: 'line_to_scrap_yard',
      );

      expect(api.inventoryCalls.map((call) => call.movement), [
        'used',
        'produced',
      ]);
      expect(api.inventoryCalls.map((call) => call.sourceModule), [
        'scrap_yard_to_line',
        'line_to_scrap_yard',
      ]);
      await Future<void>.delayed(const Duration(milliseconds: 20));
      controller.dispose();
    },
  );

  test(
    'unknown material is rejected instead of using first stock item',
    () async {
      final api = _FakeApi();
      final controller = _controller(api);
      controller.activeTransactionIds['Scrap Weight'] = 'TXN-SCRAP-1';

      await expectLater(
        controller.saveRecord(
          type: 'Scrap Weight',
          invoice: 'INTERNAL',
          material: 'Wrong material',
          variant: 'Line to scrap yard · Line 01',
          gross: 10,
          tare: 0,
        ),
        throwsA(isA<ApiException>()),
      );
      expect(api.inventoryCalls, isEmpty);
      await Future<void>.delayed(const Duration(milliseconds: 20));
      controller.dispose();
    },
  );

  test(
    'baby inward manual gross prints label gross but deducts mother coil by scale net only',
    () async {
      final api = _FakeApi();
      final hardware = _FakeHardware();
      final controller = AppController(
        api: api,
        database: _FakeDatabase(),
        hardware: hardware,
      );
      controller.session = const StaffSession(
        token: 'live-token',
        user: {'name': 'Operator'},
      );
      controller.masterData = const MasterData(
        productionLines: [ApiItem(id: 2, name: 'Line 01', code: 'PL01')],
        itemsByCategory: {
          'mother_coil': [ApiItem(id: 8, name: 'Standard Mother')],
          'baby_product': [ApiItem(id: 9, name: 'Baby Coil 250 mm')],
        },
      );
      final motherCoil = WeightRecord(
        id: '1260812045',
        receipt: 'MI-MC',
        invoice: 'Standard Mother',
        material: 'Standard Mother',
        variant: 'Line 01',
        gross: 1000,
        tare: 0,
        net: 1000,
        type: 'Line Output',
        productionLineId: 2,
      );
      controller.webRecords = [motherCoil];
      controller.testMode = true;
      controller.setTestWeight(800);

      final baby = await controller.saveBabyInward(
        motherCoil: motherCoil,
        product: 'Baby Coil 250 mm',
        productParameters: const {'MTR': '125 mtr'},
        manualGrossLabel: 'Packing Weight',
        additionalGrossWeight: 1.2,
        gross: controller.liveWeight,
        tare: 0,
        labelFormat: const CustomLabel(
          id: 'label-1',
          name: 'Baby Label',
          fields: [],
        ),
      );

      expect(baby.net, 800);
      expect(baby.gross, 801.2);
      expect(baby.tare, 1.2);
      expect(
        api.inventoryCalls.where((call) => call.category == 'mother_coil'),
        hasLength(1),
      );
      final motherDebit = api.inventoryCalls.singleWhere(
        (call) => call.category == 'mother_coil',
      );
      expect(motherDebit.movement, 'outward');
      expect(motherDebit.quantity, 800);
      expect(controller.lastLabelPreview?['packing_weight'], '1.200');
      expect(controller.lastLabelPreview?['label_gross_weight'], '801.200');
      expect(controller.lastLabelPreview?['mtr'], '125 mtr');
      await Future<void>.delayed(const Duration(milliseconds: 20));
      controller.dispose();
    },
  );
}
