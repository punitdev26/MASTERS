import 'package:flutter_test/flutter_test.dart';
import 'package:master_india/models.dart';

void main() {
  test('custom label API payload maps formats and fields', () {
    final labels = CustomLabel.fromPayload({
      'data': [
        {
          'id': 7,
          'name': 'Production Coil',
          'alignment': 'center',
          'fields': [
            {'field': 'material_name', 'label': 'Product'},
            {'field': 'net_weight', 'label': 'Net Weight'},
            {'type': 'barcode', 'label': 'Coil Code'},
          ],
        },
      ],
    });

    expect(labels, hasLength(1));
    expect(labels.first.name, 'Production Coil');
    expect(labels.first.alignment, 'center');
    expect(labels.first.fields.map((field) => field.key), [
      'material',
      'net',
      'id',
    ]);
  });

  test('custom label supports JSON template fields', () {
    final labels = CustomLabel.fromPayload({
      'labels': [
        {
          'uuid': 'label-1',
          'title': 'Coil Format',
          'template':
              '{"alignment":"right","fields":["variant","gross_weight"]}',
        },
      ],
    });

    expect(labels.first.alignment, 'right');
    expect(labels.first.fields.map((field) => field.key), ['variant', 'gross']);
  });

  test('custom label preserves native TSPL template', () {
    final labels = CustomLabel.fromPayload({
      'data': [
        {
          'id': 9,
          'name': 'Actual Plant Label',
          'template':
              'SIZE 75 mm,75 mm\nCLS\nTEXT 20,20,"3",0,1,1,"{{material}}"\nBARCODE 20,100,"128",80,1,0,2,2,"{{barcode}}"\nPRINT 1,1',
        },
      ],
    });

    final config = labels.first.toPrintConfig();
    expect(config['printerLanguage'], 'TSPL');
    expect(config['commandTemplate'], contains('{{material}}'));
    expect(config['commandTemplate'], contains('{{barcode}}'));
  });

  test('custom label preserves web font, bold, and netWeight mapping', () {
    final labels = CustomLabel.fromPayload({
      'data': [
        {
          'id': 12,
          'name': 'Styled Net Label',
          'fields': [
            {
              'dataKey': 'netWeight',
              'label': 'Net Weight',
              'fontSize': 28,
              'fontWeight': 700,
              'textAlign': 'center',
              'x': 120,
              'y': 210,
            },
          ],
        },
      ],
    });

    final field = labels.first.fields.single;
    expect(field.key, 'net');
    expect(field.fontSize, 28);
    expect(field.bold, isTrue);
    expect(field.alignment, 'center');
    expect(field.x, 120);
    expect(field.y, 210);
  });

  test('custom label preserves web designer percentage layout', () {
    final labels = CustomLabel.fromPayload({
      'data': [
        {
          'id': 13,
          'name': 'Web Baby Coil Label',
          'label_size': '100x100',
          'border_style': 'solid',
          'border_width': 2,
          'elements': [
            {
              'type': 'product_name',
              'attribute_name': 'Product',
              'x': 5,
              'y': 18,
              'width': 90,
              'font_size': 26,
              'font_weight': 800,
              'text_align': 'center',
            },
            {
              'type': 'barcode',
              'attribute_name': 'Barcode',
              'x': 25,
              'y': 68,
              'width': 65,
            },
          ],
        },
      ],
    });

    final label = labels.single;
    expect(label.labelSize, '100x100');
    expect(label.borderStyle, 'solid');
    expect(label.borderWidth, 2);
    expect(label.fields.first.label, 'Product');
    expect(label.fields.first.width, 90);
    expect(label.fields.last.key, 'id');
    expect(label.fields.last.x, 25);
  });

  test('custom label maps alternate web net-weight attributes', () {
    final labels = CustomLabel.fromPayload({
      'data': [
        {
          'id': 14,
          'name': 'Net Weight Label',
          'elements': [
            {
              'attribute': 'final_weight',
              'attribute_name': 'Net Weight',
              'x': 8,
              'y': 52,
              'width': 84,
              'font_size': 32,
            },
          ],
        },
      ],
    });

    final field = labels.single.fields.single;
    expect(field.key, 'net');
    expect(field.label, 'Net Weight');
    expect(field.fontSize, 32);
  });

  test('custom label maps mother coil source ID to invoice data', () {
    final labels = CustomLabel.fromPayload({
      'data': [
        {
          'id': 15,
          'name': 'Baby Source Label',
          'elements': [
            {'type': 'mother_coil_id', 'attribute_name': 'Mother Coil ID'},
          ],
        },
      ],
    });

    expect(labels.single.fields.single.key, 'invoice');
  });

  test('custom label preserves selected baby parameter field names', () {
    final labels = CustomLabel.fromPayload({
      'data': [
        {
          'id': 16,
          'name': 'Baby Parameter Label',
          'elements': [
            {'type': 'Thickness', 'attribute_name': 'Thickness'},
            {'type': 'Width', 'attribute_name': 'Width'},
            {
              'type': 'selected_parameters',
              'attribute_name': 'Selected Parameters',
            },
          ],
        },
      ],
    });

    expect(labels.single.fields.map((field) => field.key), [
      'thickness',
      'width',
      'selected_parameters',
    ]);
  });

  test('custom label uses attribute name for generic parameter elements', () {
    final labels = CustomLabel.fromPayload({
      'data': [
        {
          'id': 17,
          'name': 'Baby API Parameters',
          'elements': [
            {'type': 'text', 'attribute_name': 'Grade'},
            {'type': 'text', 'attribute_name': 'Thickness'},
            {'type': 'text', 'attribute_name': 'Width'},
          ],
        },
      ],
    });

    expect(labels.single.fields.map((field) => field.key), [
      'grade',
      'thickness',
      'width',
    ]);
  });

  test('API size and serial field preserve exact print semantics', () {
    final labels = CustomLabel.fromPayload({
      'data': [
        {
          'id': 18,
          'name': 'Compact Coil Label',
          'size': {'key': '75x50'},
          'appearance': {'border_style': 'solid', 'border_width': 2},
          'elements': [
            {
              'type': 'serial_number',
              'attribute_name': 'Sr. No.',
              'x': 5,
              'y': 10,
            },
            {
              'type': 'barcode',
              'attribute_name': 'Barcode',
              'x': 20,
              'y': 60,
              'width': 48,
            },
          ],
        },
      ],
    });

    final label = labels.single;
    expect(label.labelSize, '75x50');
    expect(label.borderStyle, 'solid');
    expect(label.borderWidth, 2);
    expect(label.fields.first.key, 'serial_number');
    expect(label.fields.first.elementType, 'serial_number');
    expect(label.fields.last.key, 'id');
    expect(label.fields.last.elementType, 'barcode');
  });

  test('custom text fallback is retained for exact dynamic label printing', () {
    final label = CustomLabel.fromPayload({
      'data': [
        {
          'id': 19,
          'name': 'Static Heading',
          'elements': [
            {
              'type': 'custom_text',
              'attribute_name': 'Plant',
              'value': 'MASTER INDIA',
            },
          ],
        },
      ],
    }).single;

    expect(label.fields.single.fallbackValue, 'MASTER INDIA');
    expect(label.toPrintConfig()['fields'], [
      containsPair('fallbackValue', 'MASTER INDIA'),
    ]);
  });
}
