import 'dart:async';
import 'dart:convert';

import 'package:flutter/services.dart';

class HardwareDevice {
  const HardwareDevice({
    required this.name,
    required this.address,
    this.saved = false,
  });
  final String name;
  final String address;
  final bool saved;

  factory HardwareDevice.fromMap(Map<dynamic, dynamic> map) => HardwareDevice(
    name: '${map['name'] ?? 'Bluetooth device'}',
    address: '${map['address'] ?? ''}',
    saved: map['saved'] == true,
  );
}

class HardwareState {
  const HardwareState({
    this.scaleConnected = false,
    this.printerConnected = false,
    this.scaleName = '',
    this.printerName = '',
    this.liveWeight = 0,
    this.printerLanguage = 'AUTO',
    this.scannerConnected = false,
    this.scannerName = '',
  });
  final bool scaleConnected;
  final bool printerConnected;
  final String scaleName;
  final String printerName;
  final double liveWeight;
  final String printerLanguage;
  final bool scannerConnected;
  final String scannerName;

  HardwareState copyWith({
    bool? scaleConnected,
    bool? printerConnected,
    String? scaleName,
    String? printerName,
    double? liveWeight,
    String? printerLanguage,
    bool? scannerConnected,
    String? scannerName,
  }) => HardwareState(
    scaleConnected: scaleConnected ?? this.scaleConnected,
    printerConnected: printerConnected ?? this.printerConnected,
    scaleName: scaleName ?? this.scaleName,
    printerName: printerName ?? this.printerName,
    liveWeight: liveWeight ?? this.liveWeight,
    printerLanguage: printerLanguage ?? this.printerLanguage,
    scannerConnected: scannerConnected ?? this.scannerConnected,
    scannerName: scannerName ?? this.scannerName,
  );
}

class HardwareService {
  static const _methods = MethodChannel('master_india/hardware');
  static const _events = EventChannel('master_india/hardware/events');
  final _controller = StreamController<HardwareState>.broadcast();
  final _barcodeController = StreamController<String>.broadcast();
  HardwareState _state = const HardwareState();
  StreamSubscription<dynamic>? _subscription;

  HardwareState get state => _state;
  Stream<HardwareState> get stream => _controller.stream;
  Stream<String> get barcodeStream => _barcodeController.stream;

  Future<void> initialize() async {
    _subscription ??= _events.receiveBroadcastStream().listen(_handleEvent);
    try {
      final status = await _methods.invokeMapMethod<String, dynamic>('status');
      if (status != null) _handleEvent(status);
      await _methods.invokeMethod<void>('autoConnect');
    } on PlatformException {
      // Hardware stays offline on non-Android test targets.
    }
  }

  void _handleEvent(dynamic value) {
    if (value is! Map) return;
    final map = Map<dynamic, dynamic>.from(value);
    final role = '${map['role'] ?? ''}';
    if (role == 'scale') {
      _state = _state.copyWith(
        scaleConnected: map['connected'] == true,
        scaleName: '${map['device'] ?? _state.scaleName}',
        liveWeight: map['weight'] is num
            ? (map['weight'] as num).toDouble()
            : _state.liveWeight,
      );
    } else if (role == 'printer') {
      _state = _state.copyWith(
        printerConnected: map['connected'] == true,
        printerName: '${map['device'] ?? _state.printerName}',
        printerLanguage: '${map['language'] ?? _state.printerLanguage}',
      );
    } else if (role == 'scanner') {
      _state = _state.copyWith(
        scannerConnected: map['connected'] == true,
        scannerName: '${map['device'] ?? _state.scannerName}',
      );
      final barcode = '${map['barcode'] ?? ''}'.trim();
      if (barcode.isNotEmpty) _barcodeController.add(barcode);
    } else {
      _state = _state.copyWith(
        scaleConnected: map['scaleConnected'] == true,
        printerConnected: map['printerConnected'] == true,
        scaleName: '${map['scaleName'] ?? _state.scaleName}',
        printerName: '${map['printerName'] ?? _state.printerName}',
        liveWeight: map['liveWeight'] is num
            ? (map['liveWeight'] as num).toDouble()
            : _state.liveWeight,
        printerLanguage: '${map['printerLanguage'] ?? _state.printerLanguage}',
        scannerConnected: map['scannerConnected'] == true,
        scannerName: '${map['scannerName'] ?? _state.scannerName}',
      );
    }
    _controller.add(_state);
  }

  Future<List<HardwareDevice>> pairedDevices(String role) async {
    final result =
        await _methods.invokeListMethod<dynamic>('pairedDevices', {
          'role': role,
        }) ??
        const [];
    return result
        .whereType<Map>()
        .map((item) => HardwareDevice.fromMap(item))
        .toList();
  }

  Future<List<HardwareDevice>> nearbyDevices(String role) async {
    final result =
        await _methods.invokeListMethod<dynamic>('nearbyDevices', {
          'role': role,
        }) ??
        const [];
    return result
        .whereType<Map>()
        .map((item) => HardwareDevice.fromMap(item))
        .toList();
  }

  Future<void> connect(String role, String address) => _methods
      .invokeMethod<void>('connect', {'role': role, 'address': address});

  Future<void> disconnect(String role) =>
      _methods.invokeMethod<void>('disconnect', {'role': role});

  Future<void> printLabel(Map<String, dynamic> record) async {
    if (!_state.printerConnected) {
      await _methods.invokeMethod<void>('autoConnect');
      try {
        await stream
            .firstWhere((status) => status.printerConnected)
            .timeout(const Duration(seconds: 4));
      } on TimeoutException {
        // The native print call below returns the correct offline message.
      }
    }
    await _methods.invokeMethod<void>('printLabel', record);
  }

  Future<void> savePdf(Uint8List bytes, String filename) =>
      _methods.invokeMethod<void>('savePdf', {
        'filename': filename,
        'data': base64Encode(bytes),
      });

  Future<void> dispose() async {
    await _subscription?.cancel();
    await _barcodeController.close();
    await _controller.close();
  }
}
