import 'dart:convert';
import 'dart:typed_data';

import 'package:http/http.dart' as http;

import '../models.dart';

class ApiException implements Exception {
  const ApiException(this.message, [this.statusCode]);
  final String message;
  final int? statusCode;
  @override
  String toString() => message;
}

class ApiService {
  ApiService({http.Client? client}) : _client = client ?? http.Client();

  static const baseUrl =
      'https://weighflow-plant-ops.punittechnologies23.chatgpt.site';
  static const masterIndiaApiUrl = 'https://mastersindia.puniterp.com/api/v1';
  final http.Client _client;

  Future<StaffSession> login(String email, String password) async {
    final response = await _client.post(
      Uri.parse('$masterIndiaApiUrl/login'),
      headers: const {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
      },
      body: jsonEncode({
        'email': email.trim(),
        'password': password,
        'device_name': 'Master India Android App',
      }),
    );
    final body = _json(response);
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw ApiException(
        _error(body, 'Unable to sign in.'),
        response.statusCode,
      );
    }
    final token = '${body['token'] ?? body['access_token'] ?? ''}';
    if (token.isEmpty) {
      throw const ApiException('The server did not return a staff token.');
    }
    return StaffSession(
      token: token,
      user: Map<String, dynamic>.from(
        body['user'] as Map? ?? {'email': email.trim()},
      ),
    );
  }

  Future<bool> validate(String token) async {
    final response = await _client.get(
      Uri.parse('$masterIndiaApiUrl/me'),
      headers: _headers(token),
    );
    if (response.statusCode == 401) return false;
    if (response.statusCode >= 500) return true;
    return response.statusCode >= 200 && response.statusCode < 300;
  }

  Future<Map<String, dynamic>> loadMasterData(String token) async {
    final response = await _client.get(
      Uri.parse('$baseUrl/api/master-data'),
      headers: _headers(token),
    );
    final body = _json(response);
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw ApiException(
        _error(body, 'Unable to load live API data.'),
        response.statusCode,
      );
    }
    return body;
  }

  Future<List<CustomLabel>> loadCustomLabels(String token) async {
    final response = await _client.get(
      Uri.parse('$masterIndiaApiUrl/custom-labels'),
      headers: _headers(token),
    );
    dynamic body;
    try {
      body = jsonDecode(response.body);
    } catch (_) {
      body = const <String, dynamic>{};
    }
    if (response.statusCode < 200 || response.statusCode >= 300) {
      final map = body is Map
          ? Map<String, dynamic>.from(body)
          : const <String, dynamic>{};
      throw ApiException(
        _error(map, 'Unable to load custom label formats.'),
        response.statusCode,
      );
    }
    return CustomLabel.fromPayload(body);
  }

  Future<ApiItem> loadBabyProduct(String token, int productId) async {
    final response = await _client.get(
      Uri.parse('$masterIndiaApiUrl/baby-products/$productId'),
      headers: _headers(token),
    );
    final body = _json(response);
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw ApiException(
        _error(body, 'Unable to load baby product parameters.'),
        response.statusCode,
      );
    }
    final data = body['data'];
    if (data is! Map) {
      throw const ApiException('Baby product details are unavailable.');
    }
    return ApiItem.fromJson(Map<String, dynamic>.from(data));
  }

  Future<String> startTransactionGroup({
    required String token,
    required String transactionId,
    required String remarks,
  }) async {
    final response = await _client.post(
      Uri.parse('$masterIndiaApiUrl/transaction-groups/start'),
      headers: _headers(token, json: true),
      body: jsonEncode({
        'transaction_id': transactionId,
        'started_at': DateTime.now().toIso8601String(),
        'remarks': remarks,
      }),
    );
    final body = _json(response);
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw ApiException(
        _error(body, 'Unable to start the transaction.'),
        response.statusCode,
      );
    }
    final data = body['data'] is Map
        ? Map<String, dynamic>.from(body['data'] as Map)
        : body;
    return '${data['transaction_id'] ?? data['transactionId'] ?? transactionId}';
  }

  Future<void> stopTransactionGroup({
    required String token,
    required String transactionId,
    required String remarks,
  }) async {
    final encodedId = Uri.encodeComponent(transactionId);
    final response = await _client.post(
      Uri.parse('$masterIndiaApiUrl/transaction-groups/$encodedId/stop'),
      headers: _headers(token, json: true),
      body: jsonEncode({
        'completed_at': DateTime.now().toIso8601String(),
        'remarks': remarks,
      }),
    );
    final body = _json(response);
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw ApiException(
        _error(body, 'Unable to stop the transaction.'),
        response.statusCode,
      );
    }
  }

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
    int? weighbridgeEntryId,
    String? transactionId,
  }) async {
    final movementQuantity = quantity ?? record.net;
    final movementRemarks =
        remarks ??
        '${record.type}${record.invoice.isNotEmpty ? ' · ${record.invoice}' : ''}';
    if (transactionId != null && transactionId.isNotEmpty) {
      final encodedId = Uri.encodeComponent(transactionId);
      final groupedGross = includeTransaction ? record.gross : movementQuantity;
      final groupedTare = includeTransaction ? record.tare : 0.0;
      final groupedNet = includeTransaction ? record.net : movementQuantity;
      final groupedRecordId = includeTransaction
          ? record.id
          : '${record.id}-${stockCategory == 'mother_coil' ? 'MC' : 'STOCK'}-OUT';
      final response = await _client.post(
        Uri.parse('$masterIndiaApiUrl/transaction-groups/$encodedId/entries'),
        headers: _headers(token, json: true),
        body: jsonEncode({
          'transaction_date': DateTime.now().toIso8601String().substring(0, 10),
          'reference_number': referenceNumber ?? record.receipt,
          'record_id': groupedRecordId,
          'stock_category': stockCategory,
          'item_id': itemId,
          'production_line_id': productionLineId,
          'movement_type': movementType,
          'quantity': movementQuantity,
          'gross_weight': groupedGross,
          'tare_weight': groupedTare,
          'net_weight': groupedNet,
          'unit': 'kg',
          'remarks': movementRemarks,
        }),
      );
      final body = _json(response);
      if (response.statusCode < 200 || response.statusCode >= 300) {
        throw ApiException(
          _error(body, 'Unable to update grouped inventory.'),
          response.statusCode,
        );
      }
      if (includeTransaction) {
        await _savePrivateTransaction(
          token: token,
          record: record,
          transactionId: transactionId,
        );
      }
      return;
    }
    final inventoryUrl = includeTransaction
        ? '$baseUrl/api/inventory'
        : '$masterIndiaApiUrl/inventory';
    final response = await _client.post(
      Uri.parse(inventoryUrl),
      headers: _headers(token, json: true),
      body: jsonEncode({
        'transaction_date': DateTime.now().toIso8601String().substring(0, 10),
        'reference_number': referenceNumber ?? record.receipt,
        if (weighbridgeEntryId != null && weighbridgeEntryId > 0)
          'weighbridge_entry_id': weighbridgeEntryId,
        if (record.invoice.trim().isNotEmpty && record.invoice != 'PENDING')
          'invoice_number': record.invoice,
        'stock_category': stockCategory,
        'item_id': itemId,
        'production_line_id': productionLineId,
        'movement_type': movementType,
        'quantity': movementQuantity,
        'unit': 'kg',
        if (includeTransaction) '_transaction': record.toJson(),
        'remarks': movementRemarks,
      }),
    );
    final body = _json(response);
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw ApiException(
        _error(body, 'Unable to update inventory.'),
        response.statusCode,
      );
    }
  }

  Future<void> _savePrivateTransaction({
    required String token,
    required WeightRecord record,
    required String transactionId,
  }) async {
    try {
      await _client.post(
        Uri.parse('$baseUrl/api/transactions'),
        headers: _headers(token, json: true),
        body: jsonEncode({
          ...record.toJson(),
          'metadata': {'transaction_id': transactionId},
        }),
      );
    } catch (_) {
      // The live grouped inventory entry is authoritative. SQLite retains the
      // private app record if this non-stock mirror is temporarily unavailable.
    }
  }

  Future<void> logout(String token) async {
    await _client.post(
      Uri.parse('$masterIndiaApiUrl/logout'),
      headers: _headers(token),
    );
  }

  Future<List<InventoryTransaction>> loadInventoryTransactions(
    String token,
  ) async {
    final response = await _client.get(
      Uri.parse('$masterIndiaApiUrl/inventory?per_page=100'),
      headers: _headers(token),
    );
    dynamic body;
    try {
      body = jsonDecode(response.body);
    } catch (_) {
      body = const <String, dynamic>{};
    }
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw ApiException(
        'Unable to load inventory transaction details.',
        response.statusCode,
      );
    }
    return InventoryTransaction.fromPayload(body);
  }

  Future<List<WeighbridgeEntry>> loadWeighbridgeEntries(String token) async {
    final response = await _client.get(
      Uri.parse('$masterIndiaApiUrl/weighbridge-entries?per_page=100'),
      headers: _headers(token),
    );
    dynamic body;
    try {
      body = jsonDecode(response.body);
    } catch (_) {
      body = const <String, dynamic>{};
    }
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw ApiException(
        'Unable to load weighbridge entry details.',
        response.statusCode,
      );
    }
    return WeighbridgeEntry.fromPayload(body);
  }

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
  }) async {
    final response = await _client.post(
      Uri.parse('$masterIndiaApiUrl/weighbridge-entries'),
      headers: _headers(token, json: true),
      body: jsonEncode({
        'external_id': externalId,
        'weighbridge_id': weighbridgeId,
        'receipt_number': receipt,
        'truck_number': truck,
        'driver_name': driverName,
        'driver_phone': driverPhone,
        'party_name': partyName,
        'material_name': materialName,
        'entry_at': entryAt.toIso8601String(),
        if (exitAt != null) 'exit_at': exitAt.toIso8601String(),
        'gross_weight': gross,
        'tare_weight': tare,
        'status': status,
        'remarks': remarks,
      }),
    );
    final body = _json(response);
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw ApiException(
        _error(body, 'Unable to synchronize weighbridge details.'),
        response.statusCode,
      );
    }
    final source = body['data'] is Map
        ? Map<String, dynamic>.from(body['data'] as Map)
        : body;
    return WeighbridgeEntry.fromJson(source);
  }

  Future<Uint8List> inventoryReport(String token) async {
    final response = await _client.get(
      Uri.parse('$baseUrl/api/inventory-report'),
      headers: _headers(token),
    );
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw ApiException(
        'Unable to create the inventory PDF.',
        response.statusCode,
      );
    }
    return response.bodyBytes;
  }

  Map<String, String> _headers(String token, {bool json = false}) => {
    'Accept': 'application/json',
    'Authorization': 'Bearer $token',
    if (json) 'Content-Type': 'application/json',
  };

  Map<String, dynamic> _json(http.Response response) {
    try {
      return Map<String, dynamic>.from(jsonDecode(response.body) as Map);
    } catch (_) {
      return const {};
    }
  }

  String _error(Map<String, dynamic> body, String fallback) =>
      '${body['message'] ?? body['error'] ?? fallback}';
}
