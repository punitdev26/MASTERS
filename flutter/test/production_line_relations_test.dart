import 'package:flutter_test/flutter_test.dart';
import 'package:master_india/models.dart';

void main() {
  test('production lines preserve linked dross and mother coil IDs', () {
    final data = MasterData.fromPayload({
      'productionLines': [
        {
          'id': 1,
          'name': 'Line 01',
          'dross_types': [10, 11],
          'mother_coil_products': [
            {'id': 20},
            {'id': 21},
          ],
        },
      ],
      'drossTypes': [
        {'id': 10, 'name': 'White Dross'},
        {'id': 11, 'name': 'Black Dross'},
      ],
      'motherCoils': [
        {'id': 20, 'name': 'Mother Coil A'},
        {'id': 21, 'name': 'Mother Coil B'},
      ],
      'babyProducts': [
        {
          'id': 30,
          'name': 'Baby Coil 250 mm',
          'parameters': [
            {'name': 'Thickness', 'values': '0.5, 0.7', 'unit': 'mm'},
            {'name': 'Width', 'value': '250', 'unit': 'mm'},
          ],
        },
      ],
      'inventoryOptions': {
        'data': {'items_by_category': <String, dynamic>{}},
      },
    });

    expect(data.productionLines.single.drossTypeIds, [10, 11]);
    expect(data.productionLines.single.motherCoilIds, [20, 21]);
    expect(data.babyProducts.single.parameterValues, [
      'Thickness: 0.5 mm',
      'Thickness: 0.7 mm',
      'Width: 250 mm',
    ]);
    expect(
      data.babyProducts.single.parameters
          .map((parameter) => parameter.name)
          .toList(),
      ['Thickness', 'Width'],
    );
    expect(data.babyProducts.single.parameters.first.values, [
      '0.5 mm',
      '0.7 mm',
    ]);
    expect(data.babyProducts.single.parameters.last.values, ['250 mm']);
  });
}
