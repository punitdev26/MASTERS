import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:master_india/app_controller.dart';
import 'package:master_india/models.dart';
import 'package:master_india/services/hardware_service.dart';
import 'package:master_india/ui/workflows.dart';

void main() {
  testWidgets('tare entry recalculates net weight immediately', (tester) async {
    final controller = AppController()
      ..hardwareState = const HardwareState(
        scaleConnected: true,
        scaleName: 'Test scale',
        liveWeight: 100,
      );
    final tare = TextEditingController();

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: WeightPanel(controller: controller, tare: tare),
        ),
      ),
    );
    expect(find.text('100'), findsNWidgets(2));

    await tester.enterText(find.byType(TextField), '25');
    await tester.pump();
    expect(find.text('75'), findsOneWidget);

    tare.dispose();
    controller.dispose();
  });

  testWidgets('decimal tare instantly subtracts from decimal live weight', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(1280, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final controller = AppController()
      ..hardwareState = const HardwareState(
        scaleConnected: true,
        scaleName: 'BT002',
        liveWeight: 0.050,
      );
    final tare = TextEditingController();

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: WeightPanel(controller: controller, tare: tare),
        ),
      ),
    );
    await tester.enterText(find.byType(TextField), '0.010');
    await tester.pump();

    expect(find.text('0.040'), findsOneWidget);

    tare.dispose();
    controller.dispose();
  });

  testWidgets('truck entry weighing shows only the live weight panel', (
    tester,
  ) async {
    final controller = AppController()
      ..hardwareState = const HardwareState(
        scaleConnected: true,
        scaleName: 'Test scale',
        liveWeight: 1250,
      );

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: TruckWeightPanel(
            controller: controller,
            title: 'Truck entry weight',
          ),
        ),
      ),
    );
    expect(find.text('Truck entry weight'), findsOneWidget);
    expect(find.text('Gross weight'), findsNothing);
    expect(find.text('Tare weight'), findsNothing);
    expect(find.text('Net weight'), findsNothing);

    controller.dispose();
  });

  testWidgets('truck exit hides gross tare and net summary boxes', (
    tester,
  ) async {
    final controller = AppController()
      ..hardwareState = const HardwareState(
        scaleConnected: true,
        scaleName: 'Test scale',
        liveWeight: 500,
      );

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: TruckWeightPanel(
            controller: controller,
            title: 'Truck exit weight',
          ),
        ),
      ),
    );
    expect(find.text('Truck exit weight'), findsOneWidget);
    expect(find.text('Gross weight'), findsNothing);
    expect(find.text('Tare weight'), findsNothing);
    expect(find.text('Net weight'), findsNothing);

    controller.dispose();
  });

  testWidgets('baby parameters use one list with closing value sheets', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(1280, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final controller = AppController()
      ..masterData = const MasterData(
        babyProducts: [
          ApiItem(
            id: 1,
            name: 'Baby Coil 500 mm',
            parameters: [
              ProductParameter(name: 'Thickness', values: ['0.5 mm', '0.7 mm']),
              ProductParameter(name: 'Width', values: ['250 mm', '500 mm']),
            ],
          ),
        ],
      )
      ..webRecords = [
        WeightRecord(
          id: 'MC-1',
          receipt: 'MI-1',
          invoice: 'INV-1',
          material: 'Mother Coil',
          variant: 'Line 01',
          gross: 100,
          tare: 0,
          net: 100,
          type: 'Line Output',
        ),
      ];

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(body: BabyInwardPage(controller: controller)),
      ),
    );
    expect(find.text('Product parameters *'), findsOneWidget);
    expect(find.text('Thickness'), findsNothing);

    await tester.tap(find.text('Select all required values'));
    await tester.pumpAndSettle();
    expect(find.text('Thickness'), findsOneWidget);
    await tester.tap(find.text('Thickness'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('0.5 mm'));
    await tester.pumpAndSettle();
    expect(find.text('0.5 mm'), findsOneWidget);

    await tester.tap(find.text('Width'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('500 mm'));
    await tester.pumpAndSettle();
    expect(find.text('500 mm'), findsOneWidget);
    await tester.tap(find.text('Done'));
    await tester.pumpAndSettle();
    expect(find.text('2 of 2 selected'), findsOneWidget);
    expect(find.text('Thickness: 0.5 mm'), findsOneWidget);
    expect(find.text('Width: 500 mm'), findsOneWidget);

    controller.dispose();
  });

  testWidgets('record table uses matching web inventory columns', (
    tester,
  ) async {
    final record = WeightRecord(
      id: 'MC-1',
      receipt: 'MI-59579',
      invoice: 'Standard Aluminium Mother Coil',
      material: 'Aluminium 1100',
      variant: 'Line 02 - Recoiling',
      gross: 300,
      tare: 50,
      net: 250,
      type: 'Line Output',
    );
    final transaction = InventoryTransaction(
      id: '69',
      reference: 'MI-59579',
      invoice: '—',
      stockCategory: 'mother_coil',
      product: 'Standard Aluminium Mother Coil',
      productionLine: 'Line 02 - Recoiling',
      movement: 'produced',
      quantity: 250,
      unit: 'kg',
      createdAt: DateTime(2026, 8, 5, 5, 49),
    );

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: RecordTable(
            records: [record],
            title: 'Mother coil outputs',
            transactions: [transaction],
          ),
        ),
      ),
    );
    expect(find.text('Web ID'), findsOneWidget);
    expect(find.text('#69'), findsOneWidget);
    expect(find.text('Stock category'), findsNothing);
    expect(find.text('mother coil'), findsNothing);
    expect(find.text('Standard Aluminium Mother Coil'), findsOneWidget);
  });

  testWidgets('record table never shows stock category', (tester) async {
    final record = WeightRecord(
      id: 'MI-1',
      receipt: 'MI-10001',
      invoice: 'DROSS',
      material: 'White Dross',
      variant: 'Line 01',
      gross: 10,
      tare: 2,
      net: 8,
      type: 'Dross Weight',
    );
    final transaction = InventoryTransaction(
      id: '71',
      reference: 'MI-10001',
      invoice: '—',
      stockCategory: 'dross',
      product: 'White Dross',
      productionLine: 'Line 01',
      movement: 'produced',
      quantity: 8,
      unit: 'kg',
    );

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: RecordTable(
            records: [record],
            title: 'Dross records',
            transactions: [transaction],
          ),
        ),
      ),
    );
    expect(find.text('Stock category'), findsNothing);
    expect(find.text('#71'), findsOneWidget);
  });

  testWidgets('operational table hides web receipt and invoice columns', (
    tester,
  ) async {
    final record = WeightRecord(
      id: 'MC-1',
      receipt: 'MI-32429',
      invoice: 'Mother Coil',
      material: 'Aluminium 1100',
      variant: 'Line 02',
      gross: 110,
      tare: 10,
      net: 100,
      type: 'Line Output',
    );
    final transaction = InventoryTransaction(
      id: '71',
      reference: 'MI-32429',
      invoice: 'Mother Coil',
      stockCategory: 'mother_coil',
      product: 'Mother Coil',
      productionLine: 'Line 02',
      movement: 'produced',
      quantity: 100,
      unit: 'kg',
    );

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: RecordTable(
            records: [record],
            title: 'Mother coil outputs',
            transactions: [transaction],
            showTrackingColumns: false,
          ),
        ),
      ),
    );

    expect(find.text('Record ID'), findsOneWidget);
    expect(find.text('Web ID'), findsNothing);
    expect(find.text('Receipt'), findsNothing);
    expect(find.text('Invoice'), findsNothing);
    expect(find.text('MI-32429'), findsNothing);
  });
}
