import 'package:flutter_test/flutter_test.dart';
import 'package:master_india/models.dart';

void main() {
  test('inventory pagination maps web transaction columns', () {
    final transactions = InventoryTransaction.fromPayload({
      'current_page': 1,
      'data': [
        {
          'id': 69,
          'reference_number': 'MI-59579',
          'invoice_number': 'INV-10',
          'stock_category': 'mother_coil',
          'item': {'id': 2, 'name': 'Standard Aluminium Mother Coil'},
          'production_line': {'id': 1, 'name': 'Line 02 - Recoiling'},
          'movement_type': 'produced',
          'quantity': 250.5,
          'unit': 'kg',
          'created_at': '2026-08-05T05:49:00+05:30',
        },
      ],
    });

    expect(transactions.single.id, '69');
    expect(transactions.single.reference, 'MI-59579');
    expect(transactions.single.product, 'Standard Aluminium Mother Coil');
    expect(transactions.single.productionLine, 'Line 02 - Recoiling');
    expect(transactions.single.quantity, 250.5);
  });

  test('weighbridge pagination maps entry and exit details', () {
    final entries = WeighbridgeEntry.fromPayload({
      'data': [
        {
          'id': 15,
          'external_id': 'APP-WB-1001',
          'weighbridge_id': 1,
          'weighbridge': {'id': 1, 'name': 'Main Weighbridge'},
          'receipt_number': 'MI-08176',
          'truck_number': 'GJ-01-AB-1234',
          'driver_name': 'Ramesh',
          'driver_phone': '9876543210',
          'party_name': 'ABC Metals',
          'material_name': 'Aluminium Scrap',
          'entry_at': '2026-08-10T10:30:00+05:30',
          'exit_at': '2026-08-10T12:30:00+05:30',
          'weights': {
            'gross_kg': 15250.5,
            'tare_kg': 4280.25,
            'net_kg': 10970.25,
          },
          'status': {'key': 'completed', 'label': 'Exit completed'},
          'inventory_posting': {
            'required': true,
            'status': 'posted',
            'transaction_count': 1,
          },
          'remarks': 'Material received',
        },
      ],
    });

    expect(entries.single.receipt, 'MI-08176');
    expect(entries.single.weighbridge, 'Main Weighbridge');
    expect(entries.single.gross, 15250.5);
    expect(entries.single.tare, 4280.25);
    expect(entries.single.net, 10970.25);
    expect(entries.single.status, 'completed');
    expect(entries.single.inventoryPostingRequired, isTrue);
    expect(entries.single.inventoryPostingStatus, 'posted');
  });
}
