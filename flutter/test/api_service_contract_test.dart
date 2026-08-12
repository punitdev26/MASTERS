import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:master_india/models.dart';
import 'package:master_india/services/api_service.dart';

void main() {
  test('login uses live API with Android device name', () async {
    final service = ApiService(
      client: MockClient((request) async {
        expect(request.method, 'POST');
        expect(request.url.toString(), '${ApiService.masterIndiaApiUrl}/login');
        final body = jsonDecode(request.body) as Map<String, dynamic>;
        expect(body['email'], 'staff@example.com');
        expect(body['device_name'], 'Master India Android App');
        return http.Response(
          jsonEncode({
            'token': 'mi_test',
            'user': {'name': 'Staff'},
          }),
          200,
          headers: {'content-type': 'application/json'},
        );
      }),
    );

    final session = await service.login('staff@example.com', 'password');
    expect(session.token, 'mi_test');
  });

  test('weighbridge sync sends all required entry and exit fields', () async {
    final service = ApiService(
      client: MockClient((request) async {
        expect(request.method, 'POST');
        expect(
          request.url.toString(),
          '${ApiService.masterIndiaApiUrl}/weighbridge-entries',
        );
        expect(request.headers['Authorization'], 'Bearer mi_test');
        final body = jsonDecode(request.body) as Map<String, dynamic>;
        expect(body['receipt_number'], 'MI-08176');
        expect(body['truck_number'], 'GJ-01-AB-1234');
        expect(body['driver_name'], 'Ramesh');
        expect(body['gross_weight'], 15250.5);
        expect(body['tare_weight'], 4280.25);
        expect(body['status'], 'completed');
        expect(body['inventory_posting_required'], isFalse);
        expect(body['exit_at'], isNotNull);
        return http.Response(
          jsonEncode({
            'data': {...body, 'id': 15, 'net_weight': 10970.25},
          }),
          200,
          headers: {'content-type': 'application/json'},
        );
      }),
    );

    final result = await service.syncWeighbridgeEntry(
      token: 'mi_test',
      externalId: 'APP-WB-1001',
      weighbridgeId: 1,
      receipt: 'MI-08176',
      truck: 'GJ-01-AB-1234',
      driverName: 'Ramesh',
      driverPhone: '9876543210',
      partyName: 'ABC Metals',
      materialName: 'Aluminium Scrap',
      entryAt: DateTime.parse('2026-08-10T10:30:00+05:30'),
      exitAt: DateTime.parse('2026-08-10T12:30:00+05:30'),
      gross: 15250.5,
      tare: 4280.25,
      status: 'completed',
      remarks: 'Material received',
      inventoryPostingRequired: false,
    );
    expect(result.id, 15);
    expect(result.net, 10970.25);
  });

  test('inventory save links invoice and weighbridge entry', () async {
    final service = ApiService(
      client: MockClient((request) async {
        expect(request.url.toString(), '${ApiService.baseUrl}/api/inventory');
        final body = jsonDecode(request.body) as Map<String, dynamic>;
        expect(body['reference_number'], 'MI-08176');
        expect(body['invoice_number'], 'INV-10');
        expect(body['weighbridge_entry_id'], 15);
        expect(body['stock_category'], 'scrap');
        expect(body['source_module'], 'weighbridge_inward');
        return http.Response('{}', 201);
      }),
    );
    final record = WeightRecord(
      id: 'TR-1',
      receipt: 'MI-08176',
      invoice: 'INV-10',
      material: 'Aluminium Scrap',
      variant: 'Clean 1000 Series',
      gross: 15250.5,
      tare: 4280.25,
      net: 10970.25,
      type: 'Truck Exit',
    );

    await service.saveInventory(
      token: 'mi_test',
      record: record,
      stockCategory: 'scrap',
      itemId: 1,
      movementType: 'inward',
      sourceModule: 'weighbridge_inward',
      weighbridgeEntryId: 15,
    );
  });

  test('mother coil consumption uses live inventory API directly', () async {
    final service = ApiService(
      client: MockClient((request) async {
        expect(
          request.url.toString(),
          '${ApiService.masterIndiaApiUrl}/inventory',
        );
        final body = jsonDecode(request.body) as Map<String, dynamic>;
        expect(body.containsKey('_transaction'), isFalse);
        expect(body['stock_category'], 'mother_coil');
        expect(body['movement_type'], 'outward');
        expect(body['quantity'], 0.058);
        return http.Response('{}', 201);
      }),
    );
    final record = WeightRecord(
      id: 'BC-1',
      receipt: 'MI-10001',
      invoice: 'MC-1',
      material: 'Baby Coil 250 mm',
      variant: 'Thickness: 0.50 mm',
      gross: 0.100,
      tare: 0,
      net: 0.100,
      type: 'Baby Inward',
    );

    await service.saveInventory(
      token: 'mi_test',
      record: record,
      stockCategory: 'mother_coil',
      itemId: 1,
      movementType: 'outward',
      quantity: 0.058,
      includeTransaction: false,
    );
  });

  test('baby product detail loads named parameter values and units', () async {
    final service = ApiService(
      client: MockClient((request) async {
        expect(
          request.url.toString(),
          '${ApiService.masterIndiaApiUrl}/baby-products/1',
        );
        return http.Response(
          jsonEncode({
            'data': {
              'id': 1,
              'name': 'Baby Coil 250 mm',
              'parameters': [
                {'name': 'Grade', 'value': 'AA 1100', 'unit': null},
                {'name': 'Thickness', 'value': '0.50, 1, 30', 'unit': 'mm'},
                {'name': 'Width', 'value': '250', 'unit': 'mm'},
              ],
            },
          }),
          200,
        );
      }),
    );

    final product = await service.loadBabyProduct('mi_test', 1);
    expect(product.name, 'Baby Coil 250 mm');
    expect(product.parameters.map((item) => item.name), [
      'Grade',
      'Thickness',
      'Width',
    ]);
    expect(product.parameters[1].values, ['0.50 mm', '1 mm', '30 mm']);
    expect(product.parameters[2].values, ['250 mm']);
  });

  test('transaction group start and stop use live endpoints', () async {
    var requestNumber = 0;
    final service = ApiService(
      client: MockClient((request) async {
        requestNumber++;
        final body = jsonDecode(request.body) as Map<String, dynamic>;
        if (requestNumber == 1) {
          expect(
            request.url.toString(),
            '${ApiService.masterIndiaApiUrl}/transaction-groups/start',
          );
          expect(body['transaction_id'], 'TXN-APP-1001');
          expect(body['started_at'], isNotNull);
          return http.Response(
            jsonEncode({
              'data': {'transaction_id': 'TXN-APP-1001'},
            }),
            201,
          );
        }
        expect(
          request.url.toString(),
          '${ApiService.masterIndiaApiUrl}/transaction-groups/TXN-APP-1001/stop',
        );
        expect(body['completed_at'], isNotNull);
        return http.Response('{}', 200);
      }),
    );

    final id = await service.startTransactionGroup(
      token: 'mi_test',
      transactionId: 'TXN-APP-1001',
      remarks: 'Line output started',
    );
    expect(id, 'TXN-APP-1001');
    await service.stopTransactionGroup(
      token: 'mi_test',
      transactionId: id,
      remarks: 'Line output completed',
    );
    expect(requestNumber, 2);
  });

  test('inventory entry includes its active transaction id', () async {
    var requestNumber = 0;
    final service = ApiService(
      client: MockClient((request) async {
        requestNumber++;
        final body = jsonDecode(request.body) as Map<String, dynamic>;
        if (requestNumber == 1) {
          expect(
            request.url.toString(),
            '${ApiService.masterIndiaApiUrl}/transaction-groups/TXN-APP-1001/entries',
          );
          expect(body['record_id'], 'MC-HL8IZV5WRQ-777B');
          expect(body['reference_number'], 'MI-32429');
          expect(body['gross_weight'], 110);
          expect(body['tare_weight'], 10);
          expect(body['net_weight'], 100);
          expect(body['quantity'], 100);
          expect(body.containsKey('_transaction'), isFalse);
        } else {
          expect(
            request.url.toString(),
            '${ApiService.baseUrl}/api/transactions',
          );
          expect(body['gross'], 110);
          expect(body['tare'], 10);
          expect(body['net'], 100);
          expect(body['metadata']['transaction_id'], 'TXN-APP-1001');
        }
        return http.Response('{}', 201);
      }),
    );
    final record = WeightRecord(
      id: 'MC-HL8IZV5WRQ-777B',
      receipt: 'MI-32429',
      invoice: 'Mother Coil',
      material: 'Aluminium 1100',
      variant: 'Line 02',
      gross: 110,
      tare: 10,
      net: 100,
      type: 'Line Output',
    );

    await service.saveInventory(
      token: 'mi_test',
      record: record,
      stockCategory: 'mother_coil',
      itemId: 1,
      productionLineId: 2,
      movementType: 'produced',
      transactionId: 'TXN-APP-1001',
    );
    await Future<void>.delayed(Duration.zero);
    expect(requestNumber, 2);
  });

  test('grouped stock deduction sends one direct outward entry', () async {
    var requests = 0;
    final service = ApiService(
      client: MockClient((request) async {
        requests++;
        expect(
          request.url.toString(),
          '${ApiService.masterIndiaApiUrl}/transaction-groups/TXN-APP-1001/entries',
        );
        final body = jsonDecode(request.body) as Map<String, dynamic>;
        expect(body['record_id'], 'BC-100-MC-OUT');
        expect(body['stock_category'], 'mother_coil');
        expect(body['movement_type'], 'outward');
        expect(body['gross_weight'], 58);
        expect(body['tare_weight'], 0);
        expect(body['net_weight'], 58);
        expect(body['quantity'], 58);
        return http.Response('{}', 201);
      }),
    );
    final record = WeightRecord(
      id: 'BC-100',
      receipt: 'MI-10001',
      invoice: 'MC-100',
      material: 'Baby Coil 250 mm',
      variant: 'Width: 250 mm',
      gross: 100,
      tare: 10,
      net: 90,
      type: 'Baby Inward',
    );

    await service.saveInventory(
      token: 'mi_test',
      record: record,
      stockCategory: 'mother_coil',
      itemId: 1,
      productionLineId: 2,
      movementType: 'outward',
      quantity: 58,
      includeTransaction: false,
      transactionId: 'TXN-APP-1001',
    );
    expect(requests, 1);
  });
}
