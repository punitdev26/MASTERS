import 'dart:convert';

class ApiItem {
  const ApiItem({
    required this.id,
    required this.name,
    this.code = '',
    this.variants = const [],
    this.drossTypeIds = const [],
    this.motherCoilIds = const [],
    this.parameterValues = const [],
    this.parameters = const [],
    this.manualGrossEnabled = false,
    this.manualGrossLabel = '',
  });

  final int id;
  final String name;
  final String code;
  final List<ApiItem> variants;
  final List<int> drossTypeIds;
  final List<int> motherCoilIds;
  final List<String> parameterValues;
  final List<ProductParameter> parameters;
  final bool manualGrossEnabled;
  final String manualGrossLabel;

  factory ApiItem.fromJson(Map<String, dynamic> json) => ApiItem(
    id: int.tryParse('${json['id'] ?? 0}') ?? 0,
    name: '${json['name'] ?? json['label'] ?? ''}'.trim(),
    code: '${json['code'] ?? json['line_code'] ?? ''}'.trim().toUpperCase(),
    variants: _list(json['variants']).map(ApiItem.fromJson).toList(),
    drossTypeIds: _ids(
      json['dross_types'] ??
          json['drossTypes'] ??
          json['dross_type_ids'] ??
          json['drossTypeIds'],
    ),
    motherCoilIds: _ids(
      json['mother_coil_products'] ??
          json['motherCoilProducts'] ??
          json['mother_coils'] ??
          json['motherCoils'] ??
          json['mother_coil_product_ids'],
    ),
    parameterValues: _parameterLabels(json['parameters']),
    parameters: _parameters(json['parameters']),
    manualGrossEnabled: _bool(
      json['manual_gross_enabled'] ?? json['manualGrossEnabled'],
    ),
    manualGrossLabel:
        '${json['manual_gross_label'] ?? json['manualGrossLabel'] ?? ''}'
            .trim(),
  );
}

class ProductParameter {
  const ProductParameter({
    required this.name,
    required this.values,
    this.inputType = 'select',
    this.unit = '',
  });

  final String name;
  final List<String> values;
  final String inputType;
  final String unit;

  bool get isManual => inputType == 'manual';
}

class CustomLabelField {
  const CustomLabelField({
    required this.key,
    required this.label,
    this.elementType = 'text',
    this.fallbackValue = '',
    this.fontSize,
    this.bold = false,
    this.alignment = '',
    this.x,
    this.y,
    this.width,
  });

  final String key;
  final String label;
  final String elementType;
  final String fallbackValue;
  final double? fontSize;
  final bool bold;
  final String alignment;
  final int? x;
  final int? y;
  final int? width;

  Map<String, dynamic> toJson() => {
    'key': key,
    'label': label,
    'elementType': elementType,
    if (fallbackValue.isNotEmpty) 'fallbackValue': fallbackValue,
    if (fontSize != null) 'fontSize': fontSize,
    'bold': bold,
    if (alignment.isNotEmpty) 'alignment': alignment,
    if (x != null) 'x': x,
    if (y != null) 'y': y,
    if (width != null) 'width': width,
  };
}

class CustomLabel {
  const CustomLabel({
    required this.id,
    required this.name,
    required this.fields,
    this.alignment = 'left',
    this.printerLanguage = '',
    this.commandTemplate = '',
    this.labelSize = '75x75',
    this.borderStyle = 'none',
    this.borderWidth = 0,
  });

  final String id;
  final String name;
  final List<CustomLabelField> fields;
  final String alignment;
  final String printerLanguage;
  final String commandTemplate;
  final String labelSize;
  final String borderStyle;
  final int borderWidth;

  factory CustomLabel.fromJson(Map<String, dynamic> json) {
    dynamic fieldSource =
        json['fields'] ??
        json['label_fields'] ??
        json['elements'] ??
        json['columns'];
    final template = _decodedMap(
      json['template'] ??
          json['layout'] ??
          json['configuration'] ??
          json['design'],
    );
    fieldSource ??=
        template['fields'] ??
        template['label_fields'] ??
        template['elements'] ??
        template['columns'];
    final fields = _labelFields(fieldSource);
    final appearance = _decodedMap(json['appearance']);
    final commandTemplate = _printerCommandTemplate(json, template);
    final rawLanguage =
        '${json['printer_language'] ?? json['command_language'] ?? json['language'] ?? json['printer_type'] ?? template['printer_language'] ?? template['language'] ?? ''}'
            .toLowerCase();
    final printerLanguage =
        commandTemplate.toUpperCase().contains('SIZE ') &&
            commandTemplate.toUpperCase().contains('CLS')
        ? 'TSPL'
        : rawLanguage.contains('esc') || rawLanguage.contains('pos')
        ? 'ESC_POS'
        : rawLanguage.contains('tspl') || rawLanguage.contains('tsc')
        ? 'TSPL'
        : '';
    return CustomLabel(
      id: '${json['id'] ?? json['uuid'] ?? json['code'] ?? json['slug'] ?? json.hashCode}',
      name:
          '${json['name'] ?? json['label_name'] ?? json['format_name'] ?? json['title'] ?? template['name'] ?? 'Custom label'}'
              .trim(),
      fields: fields.isEmpty ? _defaultLabelFields : fields,
      alignment:
          '${json['alignment'] ?? json['text_alignment'] ?? template['alignment'] ?? 'left'}'
              .toLowerCase(),
      printerLanguage: printerLanguage,
      commandTemplate: commandTemplate,
      labelSize:
          '${json['label_size'] ?? json['labelSize'] ?? (json['size'] is Map ? (json['size'] as Map)['key'] : json['size']) ?? template['label_size'] ?? template['labelSize'] ?? '75x75'}',
      borderStyle:
          '${json['border_style'] ?? json['borderStyle'] ?? appearance['border_style'] ?? appearance['borderStyle'] ?? template['border_style'] ?? template['borderStyle'] ?? 'none'}'
              .toLowerCase(),
      borderWidth:
          _optionalNumber(
            json['border_width'] ??
                json['borderWidth'] ??
                appearance['border_width'] ??
                appearance['borderWidth'] ??
                template['border_width'] ??
                template['borderWidth'],
          )?.round() ??
          0,
    );
  }

  Map<String, dynamic> toPrintConfig() => {
    'id': id,
    'name': name,
    'alignment': alignment,
    'printerLanguage': printerLanguage,
    'labelSize': labelSize,
    'borderStyle': borderStyle,
    'borderWidth': borderWidth,
    if (commandTemplate.isNotEmpty) 'commandTemplate': commandTemplate,
    'fields': fields.map((field) => field.toJson()).toList(),
  };

  static List<CustomLabel> fromPayload(dynamic payload) {
    dynamic source = payload;
    if (source is Map) {
      source =
          source['data'] ??
          source['custom_labels'] ??
          source['labels'] ??
          source['results'] ??
          const [];
      if (source is Map) source = source['data'] ?? const [];
    }
    if (source is! List) return const [];
    return source
        .whereType<Map>()
        .map((item) => CustomLabel.fromJson(Map<String, dynamic>.from(item)))
        .toList();
  }
}

String _printerCommandTemplate(
  Map<String, dynamic> json,
  Map<String, dynamic> template,
) {
  const keys = [
    'tspl_template',
    'tspl_code',
    'tspl',
    'label_template',
    'print_template',
    'template_content',
    'print_commands',
    'printer_commands',
    'command_template',
    'command',
    'commands',
    'print_data',
    'content',
    'body',
    'code',
  ];
  for (final source in [json, template]) {
    for (final key in keys) {
      final value = source[key];
      if (value is String && _looksLikePrinterCommand(value)) return value;
    }
  }
  final directTemplate = json['template'];
  if (directTemplate is String && _looksLikePrinterCommand(directTemplate)) {
    return directTemplate;
  }
  return '';
}

bool _looksLikePrinterCommand(String value) {
  final upper = value.toUpperCase();
  return (upper.contains('SIZE ') &&
          upper.contains('CLS') &&
          (upper.contains('TEXT ') || upper.contains('BARCODE '))) ||
      upper.contains('\u001B@');
}

const _defaultLabelFields = <CustomLabelField>[
  CustomLabelField(key: 'material', label: 'Material'),
  CustomLabelField(key: 'variant', label: 'Variant'),
  CustomLabelField(key: 'gross', label: 'Gross'),
  CustomLabelField(key: 'net', label: 'Net'),
  CustomLabelField(key: 'id', label: 'Barcode'),
];

List<CustomLabelField> _labelFields(dynamic source) {
  if (source is String) {
    try {
      source = jsonDecode(source);
    } catch (_) {
      source = source.split(',');
    }
  }
  if (source is Map) {
    source = source.entries
        .map((entry) => {'key': '${entry.key}', 'label': '${entry.value}'})
        .toList();
  }
  if (source is! List) return const [];
  final fields = <CustomLabelField>[];
  for (final item in source) {
    if (item is String) {
      final key = _normalLabelKey(item);
      if (key.isNotEmpty) {
        fields.add(CustomLabelField(key: key, label: _labelTitle(item)));
      }
    } else if (item is Map) {
      if (item['enabled'] == false || item['visible'] == false) continue;
      final style = _decodedMap(item['style'] ?? item['text_style']);
      final position = _decodedMap(item['position']);
      final rawKey =
          '${item['data_key'] ?? item['dataKey'] ?? item['attribute_key'] ?? item['attributeKey'] ?? item['attribute'] ?? item['field'] ?? item['field_name'] ?? item['fieldName'] ?? item['variable'] ?? item['key'] ?? item['slug'] ?? item['name'] ?? item['attribute_name'] ?? item['attributeName'] ?? item['type'] ?? ''}';
      final key = _normalLabelKey(rawKey);
      if (key.isEmpty) continue;
      final label =
          '${item['attribute_name'] ?? item['attributeName'] ?? item['label'] ?? item['title'] ?? item['caption'] ?? _labelTitle(rawKey)}';
      final weight =
          item['font_weight'] ??
          item['fontWeight'] ??
          style['font_weight'] ??
          style['fontWeight'];
      fields.add(
        CustomLabelField(
          key: key,
          label: label,
          elementType: '${item['type'] ?? 'text'}'.toLowerCase(),
          fallbackValue: '${item['value'] ?? item['text'] ?? ''}',
          fontSize: _optionalNumber(
            item['font_size'] ??
                item['fontSize'] ??
                item['text_size'] ??
                item['size'] ??
                style['font_size'] ??
                style['fontSize'],
          ),
          bold:
              _truthy(item['bold'] ?? item['is_bold'] ?? style['bold']) ||
              '$weight'.toLowerCase().contains('bold') ||
              (_optionalNumber(weight) ?? 0) >= 600,
          alignment:
              '${item['alignment'] ?? item['text_alignment'] ?? item['textAlign'] ?? style['alignment'] ?? style['textAlign'] ?? ''}'
                  .toLowerCase(),
          x: _optionalNumber(
            item['x'] ??
                item['x_position'] ??
                item['left'] ??
                position['x'] ??
                position['left'] ??
                style['x'] ??
                style['left'],
          )?.round(),
          y: _optionalNumber(
            item['y'] ??
                item['y_position'] ??
                item['top'] ??
                position['y'] ??
                position['top'] ??
                style['y'] ??
                style['top'],
          )?.round(),
          width: _optionalNumber(
            item['width'] ??
                item['width_percent'] ??
                position['width'] ??
                style['width'],
          )?.round(),
        ),
      );
    }
  }
  return fields;
}

Map<String, dynamic> _decodedMap(dynamic value) {
  if (value is Map) return Map<String, dynamic>.from(value);
  if (value is String) {
    try {
      final decoded = jsonDecode(value);
      if (decoded is Map) return Map<String, dynamic>.from(decoded);
    } catch (_) {}
  }
  return const {};
}

String _normalLabelKey(String value) {
  final key = value
      .trim()
      .replaceAllMapped(
        RegExp(r'([a-z0-9])([A-Z])'),
        (match) => '${match.group(1)}_${match.group(2)}',
      )
      .toLowerCase()
      .replaceAll(RegExp(r'[^a-z0-9]+'), '_')
      .replaceAll(RegExp(r'^_+|_+$'), '');
  const aliases = {
    'barcode': 'id',
    'barcode_string': 'id',
    'barcode_value': 'id',
    'coil_id': 'id',
    'serial_no': 'serial_number',
    'serial_number': 'serial_number',
    'sr_no': 'serial_number',
    'mother_coil_id': 'invoice',
    'parent_coil_id': 'invoice',
    'source_coil_id': 'invoice',
    'net_weight': 'net',
    'netweight': 'net',
    'net_weigh': 'net',
    'net_weight_kg': 'net',
    'actual_net_weight': 'net',
    'gross_weight': 'gross',
    'grossweight': 'gross',
    'gross_weight_kg': 'gross',
    'tare_weight': 'tare',
    'tareweight': 'tare',
    'material_name': 'material',
    'product': 'material',
    'product_name': 'material',
    'parameter': 'variant',
    'product_parameter': 'variant',
    'baby_product_parameter': 'variant',
  };
  if (aliases.containsKey(key)) return aliases[key]!;
  if (key == 'net' ||
      key.contains('net_weight') ||
      key.contains('net_weigh') ||
      const {
        'actual_weight',
        'finished_weight',
        'final_weight',
        'weight',
        'quantity',
      }.contains(key)) {
    return 'net';
  }
  if (key == 'gross' || key.contains('gross_weight')) return 'gross';
  if (key == 'tare' || key.contains('tare_weight')) return 'tare';
  if (const {'raw_material', 'raw_material_name'}.contains(key)) {
    return 'material';
  }
  if (const {
    'material_variant',
    'raw_material_variant',
    'variant_name',
  }.contains(key)) {
    return 'variant';
  }
  return key;
}

double? _optionalNumber(dynamic value) =>
    value == null ? null : double.tryParse('$value');

bool _truthy(dynamic value) =>
    value == true ||
    value == 1 ||
    const ['true', 'yes', 'bold'].contains('$value'.toLowerCase());

String _labelTitle(String value) => value
    .trim()
    .replaceAll(RegExp(r'[_-]+'), ' ')
    .split(' ')
    .where((part) => part.isNotEmpty)
    .map((part) => '${part[0].toUpperCase()}${part.substring(1)}')
    .join(' ');

class StaffSession {
  const StaffSession({required this.token, required this.user});

  final String token;
  final Map<String, dynamic> user;

  String get name => '${user['name'] ?? user['email'] ?? 'Staff member'}';
  String get email => '${user['email'] ?? ''}';

  Map<String, dynamic> toJson() => {'token': token, 'user': user};
  factory StaffSession.fromJson(Map<String, dynamic> json) => StaffSession(
    token: '${json['token'] ?? ''}',
    user: Map<String, dynamic>.from(json['user'] as Map? ?? const {}),
  );

  static StaffSession? decode(String? value) {
    if (value == null || value.isEmpty) return null;
    try {
      return StaffSession.fromJson(jsonDecode(value) as Map<String, dynamic>);
    } catch (_) {
      return null;
    }
  }
}

class WeightRecord {
  const WeightRecord({
    required this.id,
    required this.receipt,
    required this.invoice,
    required this.material,
    required this.variant,
    required this.gross,
    required this.tare,
    required this.net,
    required this.type,
    this.truck,
    this.customer,
    this.operator,
    this.printStatus = 'not_required',
    this.createdAt,
    this.driverName,
    this.driverPhone,
    this.partyName,
    this.weighbridge,
    this.entryWeight,
    this.exitWeight,
    this.entryAt,
    this.exitAt,
    this.status,
    this.remarks,
    this.sourceReceipt,
    this.productionLineId,
    this.productionLineCode,
    this.isTest = false,
  });

  final String id;
  final String receipt;
  final String invoice;
  final String material;
  final String variant;
  final double gross;
  final double tare;
  final double net;
  final String type;
  final String? truck;
  final String? customer;
  final String? operator;
  final String printStatus;
  final DateTime? createdAt;
  final String? driverName;
  final String? driverPhone;
  final String? partyName;
  final String? weighbridge;
  final double? entryWeight;
  final double? exitWeight;
  final DateTime? entryAt;
  final DateTime? exitAt;
  final String? status;
  final String? remarks;
  final String? sourceReceipt;
  final int? productionLineId;
  final String? productionLineCode;
  final bool isTest;

  Map<String, dynamic> toJson() => {
    'id': id,
    'receipt': receipt,
    'invoice': invoice,
    'material': material,
    'variant': variant,
    'gross': gross,
    'tare': tare,
    'net': net,
    'type': type,
    'truck': truck,
    'customer': customer,
    'operator': operator,
    'printStatus': printStatus,
    'createdAt': (createdAt ?? DateTime.now()).toIso8601String(),
    'driverName': driverName,
    'driverPhone': driverPhone,
    'partyName': partyName,
    'weighbridge': weighbridge,
    'entryWeight': entryWeight,
    'exitWeight': exitWeight,
    'entryAt': entryAt?.toIso8601String(),
    'exitAt': exitAt?.toIso8601String(),
    'status': status,
    'remarks': remarks,
    'sourceReceipt': sourceReceipt,
    'productionLineId': productionLineId,
    'productionLineCode': productionLineCode,
    'isTest': isTest,
  };

  factory WeightRecord.fromJson(Map<String, dynamic> json) => WeightRecord(
    id: '${json['id'] ?? ''}',
    receipt: '${json['receipt'] ?? json['reference'] ?? ''}',
    invoice: '${json['invoice'] ?? json['reference'] ?? '—'}',
    material: '${json['material'] ?? 'Inventory'}',
    variant: '${json['variant'] ?? '—'}',
    gross: _number(json['gross'] ?? json['quantity']),
    tare: _number(json['tare']),
    net: _number(json['net'] ?? json['quantity']),
    type: '${json['type'] ?? json['movement_type'] ?? 'Inventory'}',
    truck: _nullable(json['truck']),
    customer: _nullable(json['customer']),
    operator: _nullable(json['operator']),
    printStatus: '${json['printStatus'] ?? 'not_required'}',
    createdAt: DateTime.tryParse(
      '${json['createdAt'] ?? json['created_at'] ?? json['date'] ?? ''}',
    ),
    driverName: _nullable(json['driverName'] ?? json['driver_name']),
    driverPhone: _nullable(json['driverPhone'] ?? json['driver_phone']),
    partyName: _nullable(json['partyName'] ?? json['party_name']),
    weighbridge: _nullable(
      json['weighbridge'] is Map
          ? (json['weighbridge'] as Map)['name']
          : json['weighbridge'],
    ),
    entryWeight: _optionalNumber(
      json['entryWeight'] ?? json['entry_weight'] ?? json['gross_weight'],
    ),
    exitWeight: _optionalNumber(json['exitWeight'] ?? json['exit_weight']),
    entryAt: DateTime.tryParse('${json['entryAt'] ?? json['entry_at'] ?? ''}'),
    exitAt: DateTime.tryParse('${json['exitAt'] ?? json['exit_at'] ?? ''}'),
    status: _nullable(json['status']),
    remarks: _nullable(json['remarks']),
    sourceReceipt: _nullable(json['sourceReceipt'] ?? json['source_receipt']),
    productionLineId: int.tryParse(
      '${json['productionLineId'] ?? json['production_line_id'] ?? ''}',
    ),
    productionLineCode: _nullable(
      json['productionLineCode'] ?? json['production_line_code'],
    ),
    isTest: json['isTest'] == true || json['isTest'] == 1,
  );

  WeightRecord withWeighbridge(WeighbridgeEntry entry) => WeightRecord(
    id: id,
    receipt: receipt,
    invoice: invoice,
    material: material,
    variant: variant,
    gross: gross,
    tare: tare,
    net: net,
    type: type,
    truck: entry.truck.isEmpty ? truck : entry.truck,
    customer: customer,
    operator: operator,
    printStatus: printStatus,
    createdAt: createdAt,
    driverName: entry.driverName,
    driverPhone: entry.driverPhone,
    partyName: entry.partyName,
    weighbridge: entry.weighbridge,
    entryWeight: entry.gross,
    exitWeight: entry.exitAt == null ? null : entry.tare,
    entryAt: entry.entryAt,
    exitAt: entry.exitAt,
    status: entry.status,
    remarks: entry.remarks,
    sourceReceipt: sourceReceipt,
    productionLineId: productionLineId,
    productionLineCode: productionLineCode,
    isTest: isTest,
  );
}

class InventoryTransaction {
  const InventoryTransaction({
    required this.id,
    required this.reference,
    required this.invoice,
    required this.stockCategory,
    required this.product,
    required this.productionLine,
    required this.movement,
    required this.quantity,
    required this.unit,
    this.createdAt,
  });

  final String id;
  final String reference;
  final String invoice;
  final String stockCategory;
  final String product;
  final String productionLine;
  final String movement;
  final double quantity;
  final String unit;
  final DateTime? createdAt;

  factory InventoryTransaction.fromJson(Map<String, dynamic> json) {
    String relatedName(dynamic value) {
      if (value is Map) {
        return '${value['name'] ?? value['label'] ?? value['title'] ?? ''}'
            .trim();
      }
      return '${value ?? ''}'.trim();
    }

    return InventoryTransaction(
      id: '${json['id'] ?? json['transaction_id'] ?? ''}',
      reference:
          '${json['reference_number'] ?? json['reference'] ?? json['receipt_number'] ?? json['receipt'] ?? ''}',
      invoice: '${json['invoice_number'] ?? json['invoice'] ?? '—'}'.trim(),
      stockCategory: '${json['stock_category'] ?? json['category'] ?? ''}'
          .trim(),
      product: relatedName(
        json['item'] ??
            json['product'] ??
            json['stock_item'] ??
            json['item_name'] ??
            json['product_name'],
      ),
      productionLine: relatedName(
        json['production_line'] ??
            json['productionLine'] ??
            json['line'] ??
            json['production_line_name'],
      ),
      movement: '${json['movement_type'] ?? json['movement'] ?? ''}'.trim(),
      quantity: _number(json['quantity'] ?? json['net_weight']),
      unit: '${json['unit'] ?? 'kg'}'.trim(),
      createdAt: DateTime.tryParse(
        '${json['created_at'] ?? json['transaction_date'] ?? json['date'] ?? ''}',
      ),
    );
  }

  static List<InventoryTransaction> fromPayload(dynamic payload) =>
      _payloadList(payload)
          .map(InventoryTransaction.fromJson)
          .where((item) => item.reference.isNotEmpty)
          .toList();
}

class WeighbridgeEntry {
  const WeighbridgeEntry({
    required this.id,
    required this.externalId,
    required this.weighbridgeId,
    required this.weighbridge,
    required this.receipt,
    required this.truck,
    required this.driverName,
    required this.driverPhone,
    required this.partyName,
    required this.materialName,
    required this.gross,
    required this.tare,
    required this.net,
    required this.status,
    required this.remarks,
    this.inventoryPostingRequired = true,
    this.inventoryPostingStatus = '',
    this.entryAt,
    this.exitAt,
  });

  final int id;
  final String externalId;
  final int weighbridgeId;
  final String weighbridge;
  final String receipt;
  final String truck;
  final String driverName;
  final String driverPhone;
  final String partyName;
  final String materialName;
  final double gross;
  final double tare;
  final double net;
  final String status;
  final String remarks;
  final bool inventoryPostingRequired;
  final String inventoryPostingStatus;
  final DateTime? entryAt;
  final DateTime? exitAt;

  factory WeighbridgeEntry.fromJson(Map<String, dynamic> json) {
    final bridge = json['weighbridge'];
    final weights = json['weights'];
    final statusValue = json['status'];
    final posting = json['inventory_posting'];
    return WeighbridgeEntry(
      id: int.tryParse('${json['id'] ?? 0}') ?? 0,
      externalId: '${json['external_id'] ?? ''}',
      weighbridgeId:
          int.tryParse(
            '${json['weighbridge_id'] ?? (bridge is Map ? bridge['id'] : 0)}',
          ) ??
          0,
      weighbridge: bridge is Map
          ? '${bridge['name'] ?? ''}'
          : '${json['weighbridge_name'] ?? bridge ?? ''}',
      receipt:
          '${json['receipt_number'] ?? json['receipt'] ?? json['reference_number'] ?? ''}',
      truck: '${json['truck_number'] ?? json['truck'] ?? ''}',
      driverName: '${json['driver_name'] ?? ''}',
      driverPhone: '${json['driver_phone'] ?? ''}',
      partyName: '${json['party_name'] ?? ''}',
      materialName: '${json['material_name'] ?? ''}',
      gross: _number(
        json['gross_weight'] ??
            json['gross'] ??
            (weights is Map ? weights['gross_kg'] : null),
      ),
      tare: _number(
        json['tare_weight'] ??
            json['tare'] ??
            (weights is Map ? weights['tare_kg'] : null),
      ),
      net: _number(
        json['net_weight'] ??
            json['net'] ??
            (weights is Map ? weights['net_kg'] : null),
      ),
      status: statusValue is Map
          ? '${statusValue['key'] ?? ''}'
          : '${statusValue ?? ''}',
      remarks: '${json['remarks'] ?? ''}',
      inventoryPostingRequired: posting is Map
          ? posting['required'] != false
          : json['inventory_posting_required'] != false,
      inventoryPostingStatus: posting is Map
          ? '${posting['status'] ?? ''}'
          : '${json['inventory_posting_status'] ?? ''}',
      entryAt: DateTime.tryParse('${json['entry_at'] ?? ''}'),
      exitAt: DateTime.tryParse('${json['exit_at'] ?? ''}'),
    );
  }

  static List<WeighbridgeEntry> fromPayload(dynamic payload) =>
      _payloadList(payload)
          .map(WeighbridgeEntry.fromJson)
          .where((entry) => entry.receipt.isNotEmpty)
          .toList();
}

class MasterData {
  const MasterData({
    this.suppliers = const [],
    this.customers = const [],
    this.staff = const [],
    this.weighbridges = const [],
    this.metalAlloys = const [],
    this.drossTypes = const [],
    this.motherCoils = const [],
    this.rawMaterials = const [],
    this.productionLines = const [],
    this.babyProducts = const [],
    this.itemsByCategory = const {},
  });

  final List<ApiItem> suppliers;
  final List<ApiItem> customers;
  final List<ApiItem> staff;
  final List<ApiItem> weighbridges;
  final List<ApiItem> metalAlloys;
  final List<ApiItem> drossTypes;
  final List<ApiItem> motherCoils;
  final List<ApiItem> rawMaterials;
  final List<ApiItem> productionLines;
  final List<ApiItem> babyProducts;
  final Map<String, List<ApiItem>> itemsByCategory;

  MasterData withBabyProducts(List<ApiItem> products) => MasterData(
    suppliers: suppliers,
    customers: customers,
    staff: staff,
    weighbridges: weighbridges,
    metalAlloys: metalAlloys,
    drossTypes: drossTypes,
    motherCoils: motherCoils,
    rawMaterials: rawMaterials,
    productionLines: productionLines,
    babyProducts: products,
    itemsByCategory: itemsByCategory,
  );

  MasterData withProductionLines(List<ApiItem> lines) => MasterData(
    suppliers: suppliers,
    customers: customers,
    staff: staff,
    weighbridges: weighbridges,
    metalAlloys: metalAlloys,
    drossTypes: drossTypes,
    motherCoils: motherCoils,
    rawMaterials: rawMaterials,
    productionLines: lines,
    babyProducts: babyProducts,
    itemsByCategory: itemsByCategory,
  );

  factory MasterData.fromPayload(Map<String, dynamic> payload) {
    List<ApiItem> page(String key) {
      final source = payload[key];
      final data = source is Map ? source['data'] : source;
      return _list(
        data,
      ).map(ApiItem.fromJson).where((item) => item.name.isNotEmpty).toList();
    }

    final options = payload['inventoryOptions'] is Map
        ? (payload['inventoryOptions']['data'] as Map? ?? const {})
        : const {};
    final rawCategories = options['items_by_category'] as Map? ?? const {};
    final categories = <String, List<ApiItem>>{};
    for (final entry in rawCategories.entries) {
      categories['${entry.key}'] = _list(
        entry.value,
      ).map(ApiItem.fromJson).toList();
    }
    return MasterData(
      suppliers: page('suppliers'),
      customers: page('customers'),
      staff: page('staff'),
      weighbridges: page('weighbridges'),
      metalAlloys: page('metalAlloys'),
      drossTypes: page('drossTypes'),
      motherCoils: page('motherCoils'),
      rawMaterials: page('rawMaterials'),
      productionLines: page('productionLines'),
      babyProducts: page('babyProducts'),
      itemsByCategory: categories,
    );
  }
}

List<Map<String, dynamic>> _list(dynamic value) => value is List
    ? value
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList()
    : const [];

List<Map<String, dynamic>> _payloadList(dynamic payload) {
  dynamic source = payload;
  while (source is Map) {
    final next =
        source['data'] ??
        source['results'] ??
        source['entries'] ??
        source['transactions'];
    if (identical(next, source) || next == null) break;
    source = next;
  }
  return _list(source);
}

List<int> _ids(dynamic value) {
  final source = value is Map ? value['data'] : value;
  if (source is! List) return const [];
  return source
      .map((item) => item is Map ? item['id'] : item)
      .map((item) => int.tryParse('$item'))
      .whereType<int>()
      .toSet()
      .toList();
}

List<String> _parameterLabels(dynamic value) {
  return _parameters(value)
      .where((parameter) => !parameter.isManual)
      .expand(
        (parameter) =>
            parameter.values.map((value) => '${parameter.name}: $value'),
      )
      .toList();
}

List<ProductParameter> _parameters(dynamic value) {
  dynamic source = value;
  if (source is String) {
    try {
      source = jsonDecode(source);
    } catch (_) {
      return const [];
    }
  }
  final parameters = <ProductParameter>[];
  for (final parameter in _list(source)) {
    final name =
        '${parameter['name'] ?? parameter['parameter_name'] ?? parameter['label'] ?? ''}'
            .trim();
    final rawValue =
        parameter['value'] ??
        parameter['parameter_value'] ??
        parameter['values'] ??
        '';
    final inputType =
        '${parameter['input_type'] ?? parameter['inputType'] ?? parameter['type'] ?? 'select'}'
                .toLowerCase()
                .trim() ==
            'manual'
        ? 'manual'
        : 'select';
    final values = rawValue is List
        ? rawValue
        : rawValue is String
        ? rawValue
              .split(RegExp(r'\s*[,;|\n]\s*'))
              .where((item) => item.trim().isNotEmpty)
              .toList()
        : [rawValue];
    final unit = '${parameter['unit'] ?? ''}'.trim();
    final options = <String>[];
    for (final item in values) {
      final parameterValue = '$item'.trim();
      final valueWithUnit = [
        parameterValue,
        unit,
      ].where((part) => part.isNotEmpty).join(' ');
      if (valueWithUnit.isNotEmpty) options.add(valueWithUnit);
    }
    if (name.isNotEmpty && (inputType == 'manual' || options.isNotEmpty)) {
      parameters.add(
        ProductParameter(
          name: name,
          values: options.toSet().toList(),
          inputType: inputType,
          unit: unit,
        ),
      );
    }
  }
  return parameters;
}

bool _bool(dynamic value) =>
    value == true ||
    value == 1 ||
    '${value ?? ''}'.trim().toLowerCase() == '1' ||
    '${value ?? ''}'.trim().toLowerCase() == 'true';

double _number(dynamic value) => double.tryParse('${value ?? 0}') ?? 0;
String? _nullable(dynamic value) {
  final text = '${value ?? ''}'.trim();
  return text.isEmpty ? null : text;
}
