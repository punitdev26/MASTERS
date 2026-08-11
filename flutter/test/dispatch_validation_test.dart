import 'package:flutter_test/flutter_test.dart';
import 'package:master_india/app_controller.dart';
import 'package:master_india/models.dart';
import 'package:master_india/services/api_service.dart';

WeightRecord record({
  required String id,
  required String type,
  required double net,
  String variant = '',
  String? invoice,
}) => WeightRecord(
  id: id,
  receipt: 'R-$id',
  invoice: invoice ?? 'I-$id',
  material: type == 'Baby Inward' ? 'Baby Coil 250 mm' : 'Mother Coil',
  variant: variant,
  gross: net,
  tare: 0,
  net: net,
  type: type,
);

void main() {
  test('dispatch barcode matches the correct coil type', () {
    final controller = AppController();
    controller.records = [
      record(id: 'MC-100', type: 'Line Output', net: 100),
      record(id: 'BC-200', type: 'Baby Inward', net: 50),
    ];

    expect(controller.dispatchSource('Mother coil', 'mc-100')?.id, 'MC-100');
    expect(controller.dispatchSource('Baby coil', 'BC-200')?.id, 'BC-200');
    expect(controller.dispatchSource('Mother coil', 'BC-200'), isNull);
    expect(controller.dispatchSource('Mother coil', 'R-MC-100'), isNull);
    controller.dispose();
  });

  test('remaining barcode stock subtracts previous dispatch records', () {
    final controller = AppController();
    final source = record(id: 'MC-100', type: 'Line Output', net: 100);
    controller.records = [
      source,
      record(id: 'DSP-1', type: 'Dispatch', net: 35.5, variant: 'MC-100'),
    ];

    expect(controller.dispatchRemaining('mc-100', source), 64.5);
    controller.dispose();
  });

  test('mother coil becomes unavailable after one baby inward', () {
    final controller = AppController();
    final first = record(id: 'MC-100', type: 'Line Output', net: 100);
    final second = record(id: 'MC-200', type: 'Line Output', net: 50);
    controller.webRecords = [first, second];
    controller.records = [
      first,
      second,
      record(id: 'BC-1', type: 'Baby Inward', net: 35, invoice: 'MC-100'),
    ];

    expect(controller.motherCoilRemaining(first), 0);
    expect(controller.dispatchRemaining('MC-100', first), 0);
    expect(controller.availableMotherCoils.map((record) => record.id), [
      'MC-200',
    ]);
    controller.dispose();
  });

  test('grouped workflow cannot save before transaction start', () async {
    final controller = AppController();

    await expectLater(
      controller.saveRecord(
        type: 'Line Output',
        invoice: 'Mother Coil',
        material: 'Aluminium 1100',
        variant: 'Line 02',
        gross: 110,
        tare: 10,
      ),
      throwsA(
        isA<ApiException>().having(
          (error) => error.message,
          'message',
          'Start a transaction before saving an entry.',
        ),
      ),
    );
    controller.dispose();
  });
}
