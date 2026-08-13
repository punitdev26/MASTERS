import 'dart:async';

import 'package:flutter/material.dart';
import 'package:mobile_scanner/mobile_scanner.dart';

import '../app_controller.dart';
import '../main.dart' show green;
import '../models.dart';
import '../services/api_service.dart';
import '../services/hardware_service.dart';

List<String> _names(List<ApiItem> items) =>
    items.map((item) => item.name).where((name) => name.isNotEmpty).toList();
double _tare(TextEditingController controller) =>
    double.tryParse(controller.text.trim()) ?? 0;
String _weight(double value) =>
    value.toStringAsFixed(value.truncateToDouble() == value ? 0 : 3);

class DashboardPage extends StatelessWidget {
  const DashboardPage({
    super.key,
    required this.controller,
    required this.navigate,
    required this.connectDevice,
  });
  final AppController controller;
  final ValueChanged<int> navigate;
  final Future<void> Function(String role) connectDevice;

  @override
  Widget build(BuildContext context) {
    final h = controller.hardwareState;
    return _PageScroll(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Container(
            padding: const EdgeInsets.all(24),
            decoration: BoxDecoration(
              gradient: const LinearGradient(
                colors: [Color(0xFF1A5038), Color(0xFF153C2C)],
              ),
              borderRadius: BorderRadius.circular(16),
            ),
            child: Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'LIVE PLANT OPERATIONS',
                        style: TextStyle(
                          color: Color(0xFF91C4A9),
                          fontSize: 10,
                          letterSpacing: 1.4,
                          fontWeight: FontWeight.bold,
                        ),
                      ),
                      const SizedBox(height: 8),
                      const Text(
                        'Master India operations',
                        style: TextStyle(
                          color: Colors.white,
                          fontSize: 27,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                      const SizedBox(height: 6),
                      Text(
                        controller.online
                            ? 'Production API and online inventory are synchronized.'
                            : 'Working from the secure tablet cache.',
                        style: const TextStyle(color: Color(0xFFB8CFC3)),
                      ),
                    ],
                  ),
                ),
                Container(
                  width: 230,
                  padding: const EdgeInsets.all(16),
                  decoration: BoxDecoration(
                    color: Colors.white10,
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(color: Colors.white12),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Icon(
                            Icons.circle,
                            size: 9,
                            color: h.scaleConnected
                                ? const Color(0xFF3FD48B)
                                : Colors.grey,
                          ),
                          const SizedBox(width: 7),
                          const Text(
                            'LIVE SCALE',
                            style: TextStyle(
                              color: Colors.white70,
                              fontSize: 9,
                              letterSpacing: 1.2,
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 8),
                      Text(
                        h.scaleConnected
                            ? '${_weight(h.liveWeight)} kg'
                            : '— kg',
                        style: const TextStyle(
                          color: Colors.white,
                          fontSize: 30,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      Text(
                        h.scaleConnected ? h.scaleName : 'Connect device',
                        style: const TextStyle(
                          color: Color(0xFF9FC3B0),
                          fontSize: 10,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          LayoutBuilder(
            builder: (context, constraints) {
              final compact = constraints.maxWidth < 950;
              final actions = Card(
                child: Padding(
                  padding: const EdgeInsets.all(18),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const _SectionTitle(
                        eyebrow: 'QUICK ACTIONS',
                        title: 'Start an operation',
                      ),
                      const SizedBox(height: 14),
                      GridView.builder(
                        shrinkWrap: true,
                        physics: const NeverScrollableScrollPhysics(),
                        gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                          crossAxisCount: compact ? 2 : 3,
                          childAspectRatio: 3.3,
                          crossAxisSpacing: 8,
                          mainAxisSpacing: 8,
                        ),
                        itemCount: 7,
                        itemBuilder: (context, index) {
                          const labels = [
                            'Truck Entry',
                            'Truck Exit',
                            'Scrap Weighing',
                            'Dross Weighing',
                            'Line Output',
                            'Coil Dispatch',
                            'Baby Inward',
                          ];
                          const icons = [
                            Icons.call_received,
                            Icons.call_made,
                            Icons.recycling,
                            Icons.blur_circular,
                            Icons.precision_manufacturing,
                            Icons.local_shipping,
                            Icons.add_circle_outline,
                          ];
                          return OutlinedButton.icon(
                            onPressed: () => navigate(index + 1),
                            icon: Icon(icons[index], color: green),
                            label: Text(
                              labels[index],
                              style: const TextStyle(
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          );
                        },
                      ),
                    ],
                  ),
                ),
              );
              final devices = Card(
                child: Padding(
                  padding: const EdgeInsets.all(18),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      const _SectionTitle(
                        eyebrow: 'DEVICES',
                        title: 'Connection centre',
                      ),
                      const SizedBox(height: 14),
                      _DeviceTile(
                        title: h.scaleName.isEmpty
                            ? 'Bluetooth scale'
                            : h.scaleName,
                        connected: h.scaleConnected,
                        icon: Icons.scale,
                        onTap: () => connectDevice('scale'),
                      ),
                      const SizedBox(height: 8),
                      _DeviceTile(
                        title: h.printerName.isEmpty
                            ? 'Label printer'
                            : h.printerName,
                        connected: h.printerConnected,
                        icon: Icons.print,
                        onTap: () => connectDevice('printer'),
                      ),
                      const SizedBox(height: 10),
                      const Text(
                        'Saved devices reconnect automatically when Bluetooth is enabled and the device is available.',
                        style: TextStyle(
                          fontSize: 11,
                          color: Color(0xFF68756E),
                          height: 1.4,
                        ),
                      ),
                    ],
                  ),
                ),
              );
              return compact
                  ? Column(
                      children: [actions, const SizedBox(height: 12), devices],
                    )
                  : Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(flex: 2, child: actions),
                        const SizedBox(width: 14),
                        Expanded(child: devices),
                      ],
                    );
            },
          ),
          const SizedBox(height: 16),
          RecordTable(
            records: controller.records
                .where((record) => !record.isTest)
                .take(8)
                .toList(),
            title: 'Recent operations',
            transactions: controller.inventoryTransactions,
          ),
        ],
      ),
    );
  }
}

class TruckEntryPage extends StatefulWidget {
  const TruckEntryPage({super.key, required this.controller});
  final AppController controller;
  @override
  State<TruckEntryPage> createState() => _TruckEntryPageState();
}

class _TruckEntryPageState extends State<TruckEntryPage> {
  String supplier = '', material = '', variant = '', weighbridge = '';
  final invoice = TextEditingController(), truck = TextEditingController();

  @override
  void dispose() {
    invoice.dispose();
    truck.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final data = widget.controller.masterData;
    supplier = _valid(supplier, _names(data.suppliers));
    material = _valid(material, _names(data.rawMaterials));
    final raw = data.rawMaterials
        .where((item) => item.name == material)
        .firstOrNull;
    variant = _valid(variant, _names(raw?.variants ?? const []));
    weighbridge = _valid(weighbridge, _names(data.weighbridges));
    return _WorkflowPage(
      eyebrow: 'INBOUND MATERIAL',
      title: 'New truck entry',
      description: 'Record supplier material and inbound truck weight',
      children: [
        _FormCard(
          title: 'Material & vehicle details',
          children: [
            _SelectField(
              label: 'Supplier',
              value: supplier,
              options: _names(data.suppliers),
              onChanged: (v) => setState(() => supplier = v),
            ),
            _SelectField(
              label: 'Raw material',
              value: material,
              options: _names(data.rawMaterials),
              onChanged: (v) => setState(() {
                material = v;
                variant = '';
              }),
            ),
            _SelectField(
              label: 'Material variant',
              value: variant,
              options: _names(raw?.variants ?? const []),
              onChanged: (v) => setState(() => variant = v),
            ),
            _TextField(label: 'Supplier invoice no.', controller: invoice),
            _TextField(label: 'Truck number', controller: truck),
            _SelectField(
              label: 'Weighbridge',
              value: weighbridge,
              options: _names(data.weighbridges),
              onChanged: (v) => setState(() => weighbridge = v),
            ),
          ],
        ),
        TruckWeightPanel(
          controller: widget.controller,
          title: 'Truck entry weight',
        ),
        _SaveBar(
          label: 'Save truck entry',
          saving: widget.controller.saving,
          onSave: () => _save(
            context,
            () => widget.controller.saveTruckEntry(
              invoice: invoice.text,
              supplier: supplier,
              material: material,
              variant: variant,
              truck: truck.text,
              weighbridge: weighbridge,
              weight: widget.controller.liveWeight,
            ),
          ),
        ),
        TruckDetailsTable(
          records: widget.controller.records
              .where((r) => r.type == 'Truck Entry' && !r.isTest)
              .toList(),
          apiEntries: widget.controller.weighbridgeEntries,
          title: 'Truck entry records',
          completedOnly: false,
        ),
      ],
    );
  }
}

class TruckExitPage extends StatefulWidget {
  const TruckExitPage({super.key, required this.controller});
  final AppController controller;
  @override
  State<TruckExitPage> createState() => _TruckExitPageState();
}

class _TruckExitPageState extends State<TruckExitPage> {
  String mode = 'Empty exit',
      receipt = '',
      customer = '',
      dispatchType = 'Finished goods';
  final invoice = TextEditingController(), truck = TextEditingController();
  @override
  void dispose() {
    invoice.dispose();
    truck.dispose();
    super.dispose();
  }

  void selectReceipt(String value) {
    final record = widget.controller.records
        .where((item) => item.receipt == value)
        .firstOrNull;
    setState(() {
      receipt = value;
      invoice.text = record?.invoice == '—' ? '' : record?.invoice ?? '';
      truck.text = record?.truck ?? '';
    });
  }

  @override
  Widget build(BuildContext context) {
    final completedReceipts = widget.controller.weighbridgeEntries
        .where((entry) => entry.status.toLowerCase() == 'completed')
        .map((entry) => entry.receipt)
        .toSet();
    final exitedReceipts = widget.controller.records
        .where((item) => item.type == 'Truck Exit' && !item.isTest)
        .map((item) => item.sourceReceipt)
        .whereType<String>()
        .toSet();
    final inbound = widget.controller.records
        .where(
          (item) =>
              item.type == 'Truck Entry' &&
              !item.isTest &&
              !completedReceipts.contains(item.receipt) &&
              !exitedReceipts.contains(item.receipt),
        )
        .toList();
    final receipts = inbound.map((item) => item.receipt).toList();
    if (!receipts.contains(receipt) && receipts.isNotEmpty) {
      WidgetsBinding.instance.addPostFrameCallback(
        (_) => selectReceipt(receipts.first),
      );
    }
    customer = _valid(customer, _names(widget.controller.masterData.customers));
    final selectedEntry = inbound
        .where((item) => item.receipt == receipt)
        .firstOrNull;
    return _WorkflowPage(
      eyebrow: 'OUTBOUND VEHICLE',
      title: 'Truck exit',
      description: 'Process an empty exit or customer dispatch',
      children: [
        _Segmented(
          values: const ['Empty exit', 'Dispatch'],
          value: mode,
          onChanged: (v) => setState(() => mode = v),
        ),
        _FormCard(
          title: '$mode details',
          children: [
            _SelectField(
              label: 'Receipt / inbound record',
              value: receipt,
              options: receipts,
              onChanged: selectReceipt,
            ),
            _TextField(
              label: 'Invoice number',
              controller: invoice,
              enabled: false,
            ),
            _ReadOnlyField(
              label: 'Supplier / party',
              value: selectedEntry?.partyName ?? '—',
            ),
            _ReadOnlyField(
              label: 'Weighbridge',
              value: selectedEntry?.weighbridge ?? '—',
            ),
            _TextField(
              label: 'Truck number',
              controller: truck,
              enabled: false,
            ),
            if (mode == 'Dispatch')
              _SelectField(
                label: 'Customer',
                value: customer,
                options: _names(widget.controller.masterData.customers),
                onChanged: (v) => setState(() => customer = v),
              ),
            if (mode == 'Dispatch')
              _SelectField(
                label: 'Dispatch type',
                value: dispatchType,
                options: const [
                  'Finished goods',
                  'Return material',
                  'Job work',
                ],
                onChanged: (v) => setState(() => dispatchType = v),
              ),
          ],
        ),
        TruckWeightPanel(
          controller: widget.controller,
          title: 'Truck exit weight',
        ),
        _SaveBar(
          label: 'Save ${mode.toLowerCase()}',
          saving: widget.controller.saving,
          onSave: () => _save(
            context,
            () => widget.controller.saveTruckExit(
              entry: selectedEntry,
              mode: mode,
              dispatchType: dispatchType,
              customer: customer,
              exitWeight: widget.controller.liveWeight,
            ),
          ),
        ),
        RecordTable(records: inbound, title: 'Available truck entries'),
        TruckDetailsTable(
          records: widget.controller.records
              .where((item) => item.type == 'Truck Exit' && !item.isTest)
              .toList(),
          apiEntries: widget.controller.weighbridgeEntries,
          title: 'Truck exit records',
          completedOnly: true,
        ),
      ],
    );
  }
}

class ScrapPage extends StatefulWidget {
  const ScrapPage({super.key, required this.controller});
  final AppController controller;
  @override
  State<ScrapPage> createState() => _ScrapPageState();
}

class _ScrapPageState extends State<ScrapPage> {
  String mode = 'Scrap yard to line',
      staff = '',
      line = '',
      material = '',
      motherId = '';
  final tare = TextEditingController();
  @override
  void dispose() {
    tare.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final data = widget.controller.masterData;
    staff = _valid(staff, _names(data.staff));
    line = _valid(line, _names(data.productionLines));
    material = _valid(
      material,
      _names(data.itemsByCategory['scrap'] ?? const []),
    );
    final selectedLine = data.productionLines
        .where((item) => item.name == line)
        .firstOrNull;
    final motherCoils = widget.controller.selectableMotherCoils
        .where(
          (record) =>
              mode == 'Production line to scrap' &&
              (selectedLine == null ||
                  record.productionLineId == selectedLine.id ||
                  record.variant.toLowerCase() ==
                      selectedLine.name.toLowerCase()),
        )
        .toList();
    final motherIds = motherCoils.map((record) => record.id).toList();
    motherId = _valid(motherId, motherIds);
    final selectedMotherCoil = motherCoils
        .where((record) => record.id == motherId)
        .firstOrNull;
    return _WorkflowPage(
      eyebrow: 'INTERNAL MOVEMENT',
      title: 'Scrap weighing',
      description: 'Track scrap movement between yard and production',
      children: [
        _TransactionBar(
          controller: widget.controller,
          recordType: 'Scrap Weight',
        ),
        _Segmented(
          values: const ['Scrap yard to line', 'Production line to scrap'],
          value: mode,
          onChanged: (v) => setState(() => mode = v),
        ),
        _FormCard(
          title: 'Movement details',
          children: [
            _SelectField(
              label: 'Staff',
              value: staff,
              options: _names(data.staff),
              onChanged: (v) => setState(() => staff = v),
            ),
            _SelectField(
              label: 'Production line',
              value: line,
              options: _names(data.productionLines),
              onChanged: (v) => setState(() {
                line = v;
                motherId = '';
              }),
            ),
            _SelectField(
              label: 'Raw material',
              value: material,
              options: _names(data.itemsByCategory['scrap'] ?? const []),
              onChanged: (v) => setState(() => material = v),
            ),
            if (mode == 'Production line to scrap')
              _SelectField(
                label: 'Mother Coil ID',
                value: motherId,
                options: motherIds,
                onChanged: (v) => setState(() => motherId = v),
              ),
          ],
        ),
        if (selectedMotherCoil != null)
          Card(
            color: const Color(0xFFEAF7F0),
            child: ListTile(
              leading: const Icon(Icons.inventory_2_outlined, color: green),
              title: Text(selectedMotherCoil.id),
              subtitle: Text(
                '${_weight(widget.controller.motherCoilRemaining(selectedMotherCoil))} kg remaining in selected Mother Coil',
              ),
            ),
          ),
        WeightPanel(controller: widget.controller, tare: tare),
        _SaveBar(
          label: 'Save scrap weight',
          saving:
              widget.controller.saving || widget.controller.transactionUpdating,
          enabled: true,
          onSave: () => _save(
            context,
            () => widget.controller.saveScrapWeight(
              mode: mode,
              line: line,
              material: material,
              gross: widget.controller.liveWeight,
              tare: _tare(tare),
              motherCoil: selectedMotherCoil,
            ),
          ),
        ),
        RecordTable(
          records: widget.controller.records
              .where((r) => r.type == 'Scrap Weight' && !r.isTest)
              .toList(),
          title: 'Scrap weighing records',
          transactions: widget.controller.inventoryTransactions,
          showTrackingColumns: false,
        ),
      ],
    );
  }
}

class DrossPage extends StatefulWidget {
  const DrossPage({super.key, required this.controller});
  final AppController controller;
  @override
  State<DrossPage> createState() => _DrossPageState();
}

class _DrossPageState extends State<DrossPage> {
  String line = '', dross = '';
  final tare = TextEditingController();
  @override
  void dispose() {
    tare.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final data = widget.controller.masterData;
    line = _selectedOrEmpty(line, _names(data.productionLines));
    final selectedLine = data.productionLines
        .where((item) => item.name == line)
        .firstOrNull;
    final lineDrossTypes = data.drossTypes
        .where((item) => selectedLine?.drossTypeIds.contains(item.id) ?? false)
        .toList();
    dross = _valid(dross, _names(lineDrossTypes));
    return _WorkflowPage(
      eyebrow: 'PRODUCTION BY-PRODUCT',
      title: 'Dross weighing',
      description: 'Save dross weight to inventory and view the record list',
      children: [
        _TransactionBar(
          controller: widget.controller,
          recordType: 'Dross Weight',
        ),
        _FormCard(
          title: 'Dross details',
          children: [
            _SelectField(
              label: 'Production line',
              value: line,
              options: _names(data.productionLines),
              onChanged: (v) => setState(() {
                line = v;
                dross = '';
              }),
            ),
            _SelectField(
              label: 'Dross type',
              value: dross,
              options: _names(lineDrossTypes),
              onChanged: (v) => setState(() => dross = v),
            ),
          ],
        ),
        WeightPanel(controller: widget.controller, tare: tare),
        _SaveBar(
          label: 'Save dross',
          saving:
              widget.controller.saving || widget.controller.transactionUpdating,
          enabled: true,
          onSave: () => _save(
            context,
            () => widget.controller.saveRecord(
              type: 'Dross Weight',
              invoice: 'DROSS',
              material: dross,
              variant: line,
              gross: widget.controller.liveWeight,
              tare: _tare(tare),
            ),
          ),
        ),
        RecordTable(
          records: widget.controller.records
              .where((r) => r.type == 'Dross Weight' && !r.isTest)
              .toList(),
          title: 'Dross records',
          transactions: widget.controller.inventoryTransactions,
          showTrackingColumns: false,
        ),
      ],
    );
  }
}

class LineOutputPage extends StatefulWidget {
  const LineOutputPage({super.key, required this.controller});
  final AppController controller;
  @override
  State<LineOutputPage> createState() => _LineOutputPageState();
}

class _LineOutputPageState extends State<LineOutputPage> {
  String line = '', coil = '', alloy = '', labelFormatId = '';
  bool printLabel = true;
  final tare = TextEditingController();
  @override
  void dispose() {
    tare.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final data = widget.controller.masterData;
    line = _selectedOrEmpty(line, _names(data.productionLines));
    final selectedLine = data.productionLines
        .where((item) => item.name == line)
        .firstOrNull;
    final lineMotherCoils = data.motherCoils
        .where((item) => selectedLine?.motherCoilIds.contains(item.id) ?? false)
        .toList();
    coil = _valid(coil, _names(lineMotherCoils));
    alloy = _valid(alloy, _names(data.metalAlloys));
    final labelFormats = widget.controller.customLabels;
    if (!labelFormats.any((format) => format.id == labelFormatId)) {
      labelFormatId = '';
    }
    final labelFormat = labelFormats.cast<CustomLabel?>().firstWhere(
      (format) => format!.id == labelFormatId,
      orElse: () => null,
    );
    return _WorkflowPage(
      eyebrow: 'PRODUCTION OUTPUT',
      title: 'Line output weighing',
      description: 'Create a weighed mother coil output and print its label',
      children: [
        _TransactionBar(
          controller: widget.controller,
          recordType: 'Line Output',
        ),
        _FormCard(
          title: 'Output details',
          children: [
            _SelectField(
              label: 'Production line',
              value: line,
              options: _names(data.productionLines),
              onChanged: (v) => setState(() {
                line = v;
                coil = '';
              }),
            ),
            _SelectField(
              label: 'Mother coil',
              value: coil,
              options: _names(lineMotherCoils),
              onChanged: (v) => setState(() => coil = v),
            ),
            _SelectField(
              label: 'Metal alloy',
              value: alloy,
              options: _names(data.metalAlloys),
              onChanged: (v) => setState(() => alloy = v),
            ),
            if (printLabel)
              _CustomLabelFormatField(
                value: labelFormatId,
                formats: labelFormats,
                onChanged: (value) => setState(() => labelFormatId = value),
              ),
            SwitchListTile(
              value: printLabel,
              onChanged: (value) => setState(() => printLabel = value),
              title: const Text('Print mother coil label'),
              subtitle: const Text('Turn off to save stock without printing.'),
              contentPadding: EdgeInsets.zero,
            ),
          ],
        ),
        WeightPanel(controller: widget.controller, tare: tare),
        _SaveBar(
          label: printLabel
              ? 'Save and print mother coil output'
              : 'Save mother coil output',
          saving:
              widget.controller.saving || widget.controller.transactionUpdating,
          enabled: true,
          onSave: () => _save(context, () {
            if (selectedLine == null) {
              throw ApiException('Select a production line.');
            }
            return widget.controller.saveLineOutput(
              line: selectedLine,
              coil: coil,
              alloy: alloy,
              gross: widget.controller.liveWeight,
              tare: _tare(tare),
              labelFormat: labelFormat,
              printLabel: printLabel,
            );
          }),
        ),
        RecordTable(
          records: widget.controller.records
              .where((r) => r.type == 'Line Output' && !r.isTest)
              .toList(),
          title: 'Mother coil outputs',
          transactions: widget.controller.inventoryTransactions,
          showTrackingColumns: false,
        ),
      ],
    );
  }
}

class DispatchPage extends StatefulWidget {
  const DispatchPage({super.key, required this.controller});
  final AppController controller;
  @override
  State<DispatchPage> createState() => _DispatchPageState();
}

class _DispatchPageState extends State<DispatchPage> {
  String mode = 'Mother coil', customer = '';
  final barcode = TextEditingController();
  StreamSubscription<String>? scannerSubscription;

  @override
  void initState() {
    super.initState();
    scannerSubscription = widget.controller.hardware.barcodeStream.listen((
      value,
    ) {
      if (!mounted || value.trim().isEmpty) return;
      setState(() => barcode.text = value.trim());
      widget.controller.showMessage('Barcode received from Bluetooth scanner');
    });
  }

  @override
  void dispose() {
    scannerSubscription?.cancel();
    barcode.dispose();
    super.dispose();
  }

  Future<void> scan() async {
    final value = await Navigator.push<String>(
      context,
      MaterialPageRoute(builder: (_) => const BarcodeScannerPage()),
    );
    if (value != null) {
      barcode.text = value;
      setState(() {});
    }
  }

  Future<void> connectScanner() => showDialog<void>(
    context: context,
    builder: (_) => _ScannerConnectionDialog(controller: widget.controller),
  );

  @override
  Widget build(BuildContext context) {
    final data = widget.controller.masterData;
    customer = _valid(customer, _names(data.customers));
    final source = widget.controller.dispatchSource(mode, barcode.text);
    final barcodeEntry = widget.controller.barcodeSource(barcode.text);
    final remaining = source == null
        ? 0.0
        : widget.controller.dispatchRemaining(barcode.text, source);
    return _WorkflowPage(
      eyebrow: 'FINISHED GOODS',
      title: 'Coil dispatch',
      description: 'Dispatch mother or baby coils and reduce inventory',
      headerActions: [
        Tooltip(
          message: widget.controller.hardwareState.scannerConnected
              ? 'Scanner connected'
              : 'Connect Bluetooth scanner',
          child: IconButton.filledTonal(
            onPressed: connectScanner,
            icon: Icon(
              Icons.barcode_reader,
              color: widget.controller.hardwareState.scannerConnected
                  ? green
                  : null,
            ),
          ),
        ),
      ],
      children: [
        _Segmented(
          values: const ['Mother coil', 'Baby coil'],
          value: mode,
          onChanged: (v) => setState(() => mode = v),
        ),
        _FormCard(
          title: '$mode dispatch',
          children: [
            _TextField(
              label: 'Barcode / coil code',
              controller: barcode,
              onChanged: (_) => setState(() {}),
            ),
            _SelectField(
              label: 'Customer',
              value: customer,
              options: _names(data.customers),
              onChanged: (v) => setState(() => customer = v),
            ),
            Padding(
              padding: const EdgeInsets.only(top: 22),
              child: FilledButton.icon(
                onPressed: scan,
                icon: const Icon(Icons.qr_code_scanner),
                label: const Text('Scan with camera'),
              ),
            ),
          ],
        ),
        if (barcode.text.trim().isNotEmpty)
          Card(
            color: source == null
                ? const Color(0xFFFFF1EF)
                : const Color(0xFFEAF7F0),
            child: ListTile(
              leading: Icon(
                source == null ? Icons.error_outline : Icons.verified,
                color: source == null ? Colors.red.shade700 : green,
              ),
              title: Text(
                source == null
                    ? 'Invalid barcode'
                    : '${source.material} · ${source.id}',
              ),
              subtitle: Text(
                source == null
                    ? barcodeEntry == null
                          ? 'No available $mode entry matches this barcode.'
                          : 'This barcode belongs to ${barcodeEntry.type == 'Baby Inward' ? 'Baby coil' : 'Mother coil'} dispatch.'
                    : 'Valid online entry · ${_weight(remaining)} kg available',
              ),
            ),
          ),
        _SaveBar(
          label: 'Save coil dispatch',
          saving: widget.controller.saving,
          onSave: () => _save(
            context,
            () => widget.controller.saveDispatch(
              mode: mode,
              barcode: barcode.text,
              invoice:
                  'DSP-${DateTime.now().millisecondsSinceEpoch.toString().substring(9)}',
              gross: remaining,
              tare: 0,
              customer: customer,
            ),
          ),
        ),
        RecordTable(
          records: widget.controller.records
              .where((r) => r.type == 'Dispatch' && !r.isTest)
              .toList(),
          title: 'Dispatch records',
          transactions: widget.controller.inventoryTransactions,
        ),
      ],
    );
  }
}

class BabyInwardPage extends StatefulWidget {
  const BabyInwardPage({super.key, required this.controller});
  final AppController controller;
  @override
  State<BabyInwardPage> createState() => _BabyInwardPageState();
}

class _BabyInwardPageState extends State<BabyInwardPage> {
  String motherId = '', product = '', labelFormatId = '';
  String lastBabyCoilId = '';
  final Map<String, String> parameterSelections = {};
  final Map<String, TextEditingController> manualParameterControllers = {};
  final tare = TextEditingController();
  final manualGross = TextEditingController();
  @override
  void dispose() {
    tare.dispose();
    manualGross.dispose();
    for (final controller in manualParameterControllers.values) {
      controller.dispose();
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final data = widget.controller.masterData;
    product = _valid(product, _names(data.babyProducts));
    final selectedProduct = data.babyProducts
        .where((item) => item.name == product)
        .firstOrNull;
    final parameters =
        selectedProduct?.parameters ?? const <ProductParameter>[];
    final selectParameters = parameters
        .where((parameter) => !parameter.isManual)
        .toList();
    final manualParameters = parameters
        .where((parameter) => parameter.isManual)
        .toList();
    for (final parameter in selectParameters) {
      final selectedValue = parameterSelections[parameter.name] ?? '';
      if (!parameter.values.contains(selectedValue)) {
        parameterSelections[parameter.name] = '';
      }
    }
    parameterSelections.removeWhere(
      (name, _) => !selectParameters.any((parameter) => parameter.name == name),
    );
    for (final parameter in manualParameters) {
      manualParameterControllers.putIfAbsent(
        parameter.name,
        () => TextEditingController(),
      );
    }
    final staleManualControllers = manualParameterControllers.keys
        .where((name) => !manualParameters.any((p) => p.name == name))
        .toList();
    for (final name in staleManualControllers) {
      manualParameterControllers.remove(name)?.dispose();
    }
    final motherCoils = widget.controller.selectableMotherCoils;
    final motherIds = motherCoils.map((record) => record.id).toList();
    motherId = _valid(motherId, motherIds);
    final labelFormats = widget.controller.customLabels;
    if (!labelFormats.any((format) => format.id == labelFormatId)) {
      labelFormatId = '';
    }
    final labelFormat = labelFormats.cast<CustomLabel?>().firstWhere(
      (format) => format!.id == labelFormatId,
      orElse: () => null,
    );
    final selected = motherCoils
        .where((record) => record.id == motherId)
        .firstOrNull;
    final grossLabel =
        selectedProduct?.manualGrossLabel.trim().isNotEmpty == true
        ? selectedProduct!.manualGrossLabel.trim()
        : 'Packing Weight';
    final scaleNet = widget.controller.liveWeight - _tare(tare);
    final additionalWeight = selectedProduct?.manualGrossEnabled == true
        ? _tare(manualGross)
        : 0.0;
    final labelGross = scaleNet + additionalWeight;
    return _WorkflowPage(
      eyebrow: 'BABY COIL PRODUCTION',
      title: 'Baby inward',
      description: 'Create a baby coil, save it, and print its label',
      children: [
        _TransactionBar(
          controller: widget.controller,
          recordType: 'Baby Inward',
        ),
        _FormCard(
          title: 'Baby coil details',
          children: [
            _SelectField(
              label: 'Baby product',
              value: product,
              options: _names(data.babyProducts),
              onChanged: (v) => setState(() {
                product = v;
                parameterSelections.clear();
                manualGross.clear();
                lastBabyCoilId = '';
                for (final controller in manualParameterControllers.values) {
                  controller.dispose();
                }
                manualParameterControllers.clear();
              }),
            ),
            if (selectParameters.isNotEmpty)
              _ProductParameterList(
                parameters: selectParameters,
                selections: parameterSelections,
                onSelected: (name, value) =>
                    setState(() => parameterSelections[name] = value),
              ),
            for (final parameter in manualParameters)
              TextField(
                controller: manualParameterControllers[parameter.name],
                decoration: InputDecoration(
                  labelText:
                      '${parameter.name}${parameter.unit.isNotEmpty ? ' (${parameter.unit})' : ''} *',
                  hintText: 'Enter ${parameter.name}',
                ),
                onChanged: (_) => setState(() {}),
              ),
            _SearchableSelectField(
              label: 'Available Mother Coil ID',
              value: motherId,
              options: motherIds,
              onChanged: (v) => setState(() => motherId = v),
            ),
            _CustomLabelFormatField(
              value: labelFormatId,
              formats: labelFormats,
              onChanged: (value) => setState(() => labelFormatId = value),
            ),
          ],
        ),
        WeightPanel(controller: widget.controller, tare: tare),
        if (selectedProduct?.manualGrossEnabled == true ||
            manualParameters.isNotEmpty ||
            lastBabyCoilId.isNotEmpty)
          _BabyInwardSummaryCard(
            selectedMotherCoilId: motherId,
            generatedBabyCoilId: lastBabyCoilId,
            scaleNet: scaleNet,
            manualGrossLabel: grossLabel,
            additionalWeight: additionalWeight,
            labelGross: labelGross,
            showManualGross: selectedProduct?.manualGrossEnabled == true,
            manualGrossController: manualGross,
          ),
        _SaveBar(
          label: 'Save and print baby inward',
          saving:
              widget.controller.saving || widget.controller.transactionUpdating,
          enabled: true,
          onSave: () => _save(context, () async {
            final missing = selectParameters
                .where(
                  (parameter) =>
                      (parameterSelections[parameter.name] ?? '').isEmpty,
                )
                .firstOrNull;
            if (missing != null) {
              throw ApiException('Select ${missing.name}.');
            }
            final manualValues = <String, String>{};
            for (final parameter in manualParameters) {
              final value =
                  manualParameterControllers[parameter.name]?.text.trim() ?? '';
              if (value.isEmpty) {
                throw ApiException('Enter ${parameter.name}.');
              }
              manualValues[parameter.name] = parameter.unit.isEmpty
                  ? value
                  : '$value ${parameter.unit}';
            }
            if (selectedProduct?.manualGrossEnabled == true &&
                manualGross.text.trim().isEmpty) {
              throw ApiException('Enter $grossLabel.');
            }
            final record = await widget.controller.saveBabyInward(
              motherCoil: selected,
              product: product,
              productParameters: {
                for (final parameter in selectParameters)
                  parameter.name: parameterSelections[parameter.name]!,
                ...manualValues,
              },
              manualGrossLabel: grossLabel,
              additionalGrossWeight: selectedProduct?.manualGrossEnabled == true
                  ? _tare(manualGross)
                  : 0,
              gross: widget.controller.liveWeight,
              tare: _tare(tare),
              labelFormat: labelFormat,
            );
            if (mounted) setState(() => lastBabyCoilId = record.id);
            return record;
          }),
        ),
        RecordTable(
          records: widget.controller.records
              .where((r) => r.type == 'Baby Inward' && !r.isTest)
              .toList(),
          title: 'Baby inward records',
          transactions: widget.controller.inventoryTransactions,
          showTrackingColumns: false,
        ),
      ],
    );
  }
}

class BarcodeScannerPage extends StatefulWidget {
  const BarcodeScannerPage({super.key});
  @override
  State<BarcodeScannerPage> createState() => _BarcodeScannerPageState();
}

class _ScannerConnectionDialog extends StatefulWidget {
  const _ScannerConnectionDialog({required this.controller});
  final AppController controller;

  @override
  State<_ScannerConnectionDialog> createState() =>
      _ScannerConnectionDialogState();
}

class _ScannerConnectionDialogState extends State<_ScannerConnectionDialog> {
  late Future<List<HardwareDevice>> devices;

  @override
  void initState() {
    super.initState();
    devices = widget.controller.hardware.nearbyDevices('scanner');
  }

  void refresh() => setState(
    () => devices = widget.controller.hardware.nearbyDevices('scanner'),
  );

  Future<void> connect(HardwareDevice device) async {
    try {
      await widget.controller.hardware.connect('scanner', device.address);
      if (!mounted) return;
      Navigator.pop(context);
      widget.controller.showMessage('Connecting to ${device.name}');
    } catch (error) {
      widget.controller.showMessage('$error', error: true);
    }
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    icon: const CircleAvatar(
      backgroundColor: Color(0xFFE4F4EA),
      child: Icon(Icons.barcode_reader, color: green),
    ),
    title: const Text('Connect Bluetooth scanner'),
    content: SizedBox(
      width: 560,
      height: 390,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Text(
            'Keep the Bluetooth Classic scanner switched on and nearby. Select it below to connect.',
            textAlign: TextAlign.center,
          ),
          const SizedBox(height: 16),
          Expanded(
            child: FutureBuilder<List<HardwareDevice>>(
              future: devices,
              builder: (context, snapshot) {
                if (snapshot.connectionState != ConnectionState.done) {
                  return const Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      CircularProgressIndicator(),
                      SizedBox(height: 14),
                      Text('Searching for nearby scanners...'),
                    ],
                  );
                }
                if (snapshot.hasError) {
                  return Center(
                    child: Text(
                      '${snapshot.error}',
                      textAlign: TextAlign.center,
                      style: TextStyle(color: Colors.red.shade700),
                    ),
                  );
                }
                final rows = snapshot.data ?? const <HardwareDevice>[];
                if (rows.isEmpty) {
                  return const Center(
                    child: Text(
                      'No scanner found. Pair it in Android Bluetooth settings, then refresh.',
                      textAlign: TextAlign.center,
                    ),
                  );
                }
                return ListView.separated(
                  itemCount: rows.length,
                  separatorBuilder: (_, _) => const Divider(height: 1),
                  itemBuilder: (context, index) {
                    final device = rows[index];
                    return ListTile(
                      leading: const CircleAvatar(
                        backgroundColor: Color(0xFFF0F7F2),
                        child: Icon(Icons.bluetooth, color: green),
                      ),
                      title: Text(
                        device.name,
                        style: const TextStyle(fontWeight: FontWeight.w700),
                      ),
                      subtitle: Text(
                        '${device.address}${device.saved ? ' - Saved scanner' : ''}',
                      ),
                      trailing: const Icon(Icons.chevron_right_rounded),
                      onTap: () => connect(device),
                    );
                  },
                );
              },
            ),
          ),
        ],
      ),
    ),
    actions: [
      TextButton.icon(
        onPressed: refresh,
        icon: const Icon(Icons.refresh_rounded),
        label: const Text('Refresh'),
      ),
      TextButton(
        onPressed: () => Navigator.pop(context),
        child: const Text('Cancel'),
      ),
    ],
  );
}

class _BarcodeScannerPageState extends State<BarcodeScannerPage> {
  bool handled = false;
  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Scan coil barcode')),
    body: MobileScanner(
      onDetect: (capture) {
        if (handled || capture.barcodes.isEmpty) return;
        final value = capture.barcodes.first.rawValue;
        if (value == null || value.isEmpty) return;
        handled = true;
        Navigator.pop(context, value);
      },
    ),
  );
}

class TruckWeightPanel extends StatelessWidget {
  const TruckWeightPanel({
    super.key,
    required this.controller,
    required this.title,
  });
  final AppController controller;
  final String title;
  @override
  Widget build(BuildContext context) {
    final state = controller.hardwareState;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                const Expanded(
                  child: _SectionTitle(
                    eyebrow: 'WEIGHT CAPTURE',
                    title: 'Weighing section',
                  ),
                ),
                _ScaleStatus(state: state, testMode: controller.testMode),
              ],
            ),
            const SizedBox(height: 14),
            if (controller.testMode) ...[
              _TestWeightField(controller: controller),
              const SizedBox(height: 12),
            ],
            _WeightBox(
              title: title,
              value: controller.weightAvailable
                  ? _weight(controller.liveWeight)
                  : '—',
              color: const Color(0xFF193E2D),
              valueColor: Colors.white,
              caption: 'Continuous live truck weight',
              prominent: true,
              centerValue: true,
            ),
          ],
        ),
      ),
    );
  }
}

class WeightPanel extends StatelessWidget {
  const WeightPanel({super.key, required this.controller, required this.tare});
  final AppController controller;
  final TextEditingController tare;
  @override
  Widget build(BuildContext context) => AnimatedBuilder(
    animation: Listenable.merge([controller, tare]),
    builder: (context, _) {
      final state = controller.hardwareState;
      final gross = state.liveWeight;
      final tareText = tare.text.trim();
      final parsedTare = double.tryParse(tareText);
      final hasTare = tareText.isNotEmpty && parsedTare != null;
      final tareValue = parsedTare ?? 0;
      final net = gross - tareValue;
      return Card(
        child: Padding(
          padding: const EdgeInsets.all(18),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const Expanded(
                    child: _SectionTitle(
                      eyebrow: 'WEIGHT CAPTURE',
                      title: 'Weighing section',
                    ),
                  ),
                  _ScaleStatus(state: state, testMode: controller.testMode),
                ],
              ),
              const SizedBox(height: 14),
              if (controller.testMode) ...[
                _TestWeightField(controller: controller),
                const SizedBox(height: 12),
              ],
              Row(
                children: [
                  Expanded(
                    flex: hasTare ? 1 : 2,
                    child: _WeightBox(
                      title: 'Gross weight',
                      value: controller.weightAvailable ? _weight(gross) : '—',
                      color: hasTare
                          ? const Color(0xFFF1FAF5)
                          : const Color(0xFF193E2D),
                      valueColor: hasTare
                          ? const Color(0xFF17231D)
                          : Colors.white,
                      caption: 'Continuous live weight',
                      prominent: !hasTare,
                      centerValue: true,
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Container(
                      height: 196,
                      padding: const EdgeInsets.all(14),
                      decoration: BoxDecoration(
                        color: const Color(0xFFFAFBFA),
                        border: Border.all(color: const Color(0xFFDFE6E1)),
                        borderRadius: BorderRadius.circular(10),
                      ),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text(
                            'Tare weight · Manual entry',
                            style: TextStyle(
                              fontSize: 13,
                              fontWeight: FontWeight.w800,
                            ),
                          ),
                          const SizedBox(height: 5),
                          TextField(
                            controller: tare,
                            style: const TextStyle(
                              fontSize: 15,
                              fontWeight: FontWeight.w700,
                            ),
                            keyboardType: const TextInputType.numberWithOptions(
                              decimal: true,
                            ),
                            decoration: const InputDecoration(
                              hintText: 'Enter tare weight',
                              suffixText: 'kg',
                              isDense: true,
                              contentPadding: EdgeInsets.symmetric(
                                horizontal: 10,
                                vertical: 11,
                              ),
                            ),
                          ),
                          const SizedBox(height: 3),
                          const Text(
                            'Enter empty vehicle / container weight',
                            style: TextStyle(
                              fontSize: 10,
                              fontWeight: FontWeight.w600,
                              color: Color(0xFF87918B),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    flex: hasTare ? 2 : 1,
                    child: _WeightBox(
                      title: 'Net weight',
                      value: _weight(net < 0 ? 0 : net),
                      color: hasTare
                          ? const Color(0xFF193E2D)
                          : const Color(0xFFF1FAF5),
                      valueColor: hasTare
                          ? Colors.white
                          : const Color(0xFF17231D),
                      caption: 'Gross − tare',
                      prominent: hasTare,
                      centerValue: true,
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      );
    },
  );
}

class _ScaleStatus extends StatelessWidget {
  const _ScaleStatus({required this.state, required this.testMode});
  final HardwareState state;
  final bool testMode;
  @override
  Widget build(BuildContext context) => Chip(
    avatar: Icon(
      Icons.circle,
      size: 9,
      color: testMode || state.scaleConnected ? Colors.orange : Colors.grey,
    ),
    label: Text(
      testMode
          ? 'LIVE · Manual weight'
          : state.scaleConnected
          ? 'Live from ${state.scaleName}'
          : 'Scale offline',
    ),
  );
}

class _TestWeightField extends StatefulWidget {
  const _TestWeightField({required this.controller});
  final AppController controller;

  @override
  State<_TestWeightField> createState() => _TestWeightFieldState();
}

class _TestWeightFieldState extends State<_TestWeightField> {
  late final TextEditingController input = TextEditingController(
    text: widget.controller.liveWeight > 0
        ? widget.controller.liveWeight.toStringAsFixed(3)
        : '',
  );

  @override
  void dispose() {
    input.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => TextField(
    controller: input,
    keyboardType: const TextInputType.numberWithOptions(decimal: true),
    onChanged: (value) =>
        widget.controller.setTestWeight(double.tryParse(value) ?? 0),
    decoration: const InputDecoration(
      labelText: 'Manual gross/live weight (Live sync)',
      hintText: 'Enter simulated scale weight',
      suffixText: 'kg',
      prefixIcon: Icon(Icons.science_outlined),
    ),
  );
}

class TruckDetailsTable extends StatelessWidget {
  const TruckDetailsTable({
    super.key,
    required this.records,
    required this.apiEntries,
    required this.title,
    required this.completedOnly,
  });

  final List<WeightRecord> records;
  final List<WeighbridgeEntry> apiEntries;
  final String title;
  final bool completedOnly;

  @override
  Widget build(BuildContext context) {
    final filteredApi = apiEntries
        .where(
          (entry) =>
              !completedOnly || entry.status.toLowerCase() == 'completed',
        )
        .toList();
    final rows = filteredApi.isNotEmpty
        ? filteredApi
              .map(
                (entry) => _TruckDetailRow(
                  id: entry.id > 0 ? '#${entry.id}' : entry.externalId,
                  receipt: entry.receipt,
                  truck: entry.truck,
                  party: entry.partyName,
                  material: entry.materialName,
                  weighbridge: entry.weighbridge,
                  entryWeight: entry.gross,
                  exitWeight: entry.exitAt == null ? null : entry.tare,
                  gross: entry.gross,
                  tare: entry.tare,
                  net: entry.net,
                  status: entry.status,
                  entryAt: entry.entryAt,
                  exitAt: entry.exitAt,
                ),
              )
              .toList()
        : records
              .map(
                (record) => _TruckDetailRow(
                  id: record.id,
                  receipt: record.sourceReceipt ?? record.receipt,
                  truck: record.truck ?? '—',
                  party: record.partyName ?? record.customer ?? '—',
                  material: record.type == 'Truck Entry'
                      ? '${record.material} / ${record.variant}'
                      : record.material,
                  weighbridge: record.weighbridge ?? '—',
                  entryWeight: record.entryWeight ?? record.gross,
                  exitWeight: record.exitWeight,
                  gross: record.gross,
                  tare: record.tare,
                  net: record.net,
                  status:
                      record.status ??
                      (record.type == 'Truck Exit' ? 'completed' : 'inside'),
                  entryAt: record.entryAt ?? record.createdAt,
                  exitAt: record.exitAt,
                ),
              )
              .toList();
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: _SectionTitle(
                    eyebrow: 'WEIGHBRIDGE DETAILS',
                    title: title,
                  ),
                ),
                Chip(label: Text('${rows.length} records')),
              ],
            ),
            const SizedBox(height: 10),
            if (rows.isEmpty)
              const Padding(
                padding: EdgeInsets.all(24),
                child: Center(child: Text('No truck records yet.')),
              )
            else
              SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                child: DataTable(
                  columns: const [
                    'ID',
                    'Receipt',
                    'Truck',
                    'Party',
                    'Material',
                    'Weighbridge',
                    'Entry weight',
                    'Exit weight',
                    'Gross',
                    'Tare',
                    'Net',
                    'Status',
                    'Entry time',
                    'Exit time',
                  ].map((label) => DataColumn(label: Text(label))).toList(),
                  rows: rows
                      .take(100)
                      .map(
                        (row) => DataRow(
                          cells: [
                            row.id,
                            row.receipt,
                            row.truck,
                            row.party,
                            row.material,
                            row.weighbridge,
                            '${_weight(row.entryWeight)} kg',
                            row.exitWeight == null
                                ? '—'
                                : '${_weight(row.exitWeight!)} kg',
                            '${_weight(row.gross)} kg',
                            '${_weight(row.tare)} kg',
                            '${_weight(row.net)} kg',
                            row.status,
                            _dateTime(row.entryAt),
                            _dateTime(row.exitAt),
                          ].map((value) => DataCell(Text(value))).toList(),
                        ),
                      )
                      .toList(),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _TruckDetailRow {
  const _TruckDetailRow({
    required this.id,
    required this.receipt,
    required this.truck,
    required this.party,
    required this.material,
    required this.weighbridge,
    required this.entryWeight,
    required this.exitWeight,
    required this.gross,
    required this.tare,
    required this.net,
    required this.status,
    required this.entryAt,
    required this.exitAt,
  });

  final String id, receipt, truck, party, material, weighbridge;
  final double entryWeight, gross, tare, net;
  final double? exitWeight;
  final String status;
  final DateTime? entryAt, exitAt;
}

String _dateTime(DateTime? value) {
  if (value == null) return '—';
  String two(int number) => number.toString().padLeft(2, '0');
  return '${two(value.day)}/${two(value.month)}/${value.year} '
      '${two(value.hour)}:${two(value.minute)}';
}

class RecordTable extends StatelessWidget {
  const RecordTable({
    super.key,
    required this.records,
    required this.title,
    this.transactions = const [],
    this.showTrackingColumns = true,
  });
  final List<WeightRecord> records;
  final String title;
  final List<InventoryTransaction> transactions;
  final bool showTrackingColumns;
  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: _SectionTitle(eyebrow: 'SAVED RECORDS', title: title),
              ),
              Chip(label: Text('${records.length} records')),
            ],
          ),
          const SizedBox(height: 10),
          if (records.isEmpty)
            const Padding(
              padding: EdgeInsets.all(24),
              child: Center(
                child: Text(
                  'No saved records yet.',
                  style: TextStyle(color: Color(0xFF68756E)),
                ),
              ),
            )
          else
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: transactions.isEmpty
                  ? DataTable(
                      columns: [
                        'ID',
                        if (showTrackingColumns) 'Receipt',
                        if (showTrackingColumns) 'Invoice',
                        'Material',
                        'Variant',
                        'Truck',
                        'Gross',
                        'Tare',
                        'Net',
                      ].map((label) => DataColumn(label: Text(label))).toList(),
                      rows: records
                          .take(100)
                          .map(
                            (r) => DataRow(
                              cells: [
                                DataCell(Text(r.id)),
                                if (showTrackingColumns)
                                  DataCell(Text(r.receipt)),
                                if (showTrackingColumns)
                                  DataCell(Text(r.invoice)),
                                DataCell(Text(r.material)),
                                DataCell(Text(r.variant)),
                                DataCell(Text(r.truck ?? '—')),
                                DataCell(Text(_weight(r.gross))),
                                DataCell(Text(_weight(r.tare))),
                                DataCell(
                                  Text(
                                    '${_weight(r.net)} kg',
                                    style: const TextStyle(
                                      color: green,
                                      fontWeight: FontWeight.bold,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                          )
                          .toList(),
                    )
                  : _inventoryTable(),
            ),
        ],
      ),
    ),
  );

  DataTable _inventoryTable() => DataTable(
    columns: [
      'Record ID',
      if (showTrackingColumns) 'Web ID',
      if (showTrackingColumns) 'Receipt',
      if (showTrackingColumns) 'Invoice',
      'Product',
      'Production line',
      'Movement',
      'Gross',
      'Tare',
      'Net',
      'Date',
    ].map((label) => DataColumn(label: Text(label))).toList(),
    rows: records.take(100).map((record) {
      final detail = _transactionFor(record);
      final product = detail?.product.isNotEmpty == true
          ? detail!.product
          : record.type == 'Line Output'
          ? record.invoice
          : record.material;
      return DataRow(
        cells: [
          record.id,
          if (showTrackingColumns)
            detail == null || detail.id.isEmpty ? '—' : '#${detail.id}',
          if (showTrackingColumns) record.receipt,
          if (showTrackingColumns)
            detail?.invoice.isNotEmpty == true
                ? detail!.invoice
                : record.invoice,
          product,
          detail?.productionLine.isNotEmpty == true
              ? detail!.productionLine
              : record.variant,
          detail?.movement.isNotEmpty == true ? detail!.movement : record.type,
          '${_weight(record.gross)} kg',
          '${_weight(record.tare)} kg',
          '${_weight(record.net)} kg',
          _dateTime(detail?.createdAt ?? record.createdAt),
        ].map((value) => DataCell(Text(value))).toList(),
      );
    }).toList(),
  );

  InventoryTransaction? _transactionFor(WeightRecord record) {
    final candidates = transactions
        .where((item) => item.reference == record.receipt)
        .toList();
    if (candidates.isEmpty) return null;
    final category = _recordCategory(record);
    return candidates.cast<InventoryTransaction?>().firstWhere(
      (item) => item!.stockCategory == category,
      orElse: () => candidates.first,
    );
  }

  String _recordCategory(WeightRecord record) {
    if (record.type == 'Dross Weight') return 'dross';
    if (record.type == 'Line Output') return 'mother_coil';
    if (record.type == 'Baby Inward') return 'baby_product';
    if (record.type == 'Dispatch' &&
        record.material.toLowerCase().contains('baby')) {
      return 'baby_product';
    }
    if (record.type == 'Dispatch') return 'mother_coil';
    return 'scrap';
  }
}

class _WorkflowPage extends StatelessWidget {
  const _WorkflowPage({
    required this.eyebrow,
    required this.title,
    required this.description,
    required this.children,
    this.headerActions = const [],
  });
  final String eyebrow, title, description;
  final List<Widget> children;
  final List<Widget> headerActions;
  @override
  Widget build(BuildContext context) => _PageScroll(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    eyebrow,
                    style: const TextStyle(
                      color: Color(0xFF758078),
                      fontSize: 9,
                      letterSpacing: 1.4,
                      fontWeight: FontWeight.bold,
                    ),
                  ),
                  const SizedBox(height: 6),
                  Text(
                    title,
                    style: const TextStyle(
                      fontSize: 25,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    description,
                    style: const TextStyle(
                      color: Color(0xFF68756E),
                      fontSize: 11,
                    ),
                  ),
                ],
              ),
            ),
            ...headerActions,
            if (headerActions.isNotEmpty) const SizedBox(width: 8),
            const Chip(
              avatar: Icon(Icons.circle, color: Color(0xFF3FD48B), size: 9),
              label: Text('New record'),
            ),
          ],
        ),
        const SizedBox(height: 17),
        ...children.map(
          (child) =>
              Padding(padding: const EdgeInsets.only(bottom: 13), child: child),
        ),
      ],
    ),
  );
}

class _PageScroll extends StatelessWidget {
  const _PageScroll({required this.child});
  final Widget child;
  @override
  Widget build(BuildContext context) => SingleChildScrollView(
    padding: const EdgeInsets.fromLTRB(24, 22, 24, 50),
    child: Center(
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 1280),
        child: child,
      ),
    ),
  );
}

class _SectionTitle extends StatelessWidget {
  const _SectionTitle({required this.eyebrow, required this.title});
  final String eyebrow, title;
  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    mainAxisSize: MainAxisSize.min,
    children: [
      Text(
        eyebrow,
        style: const TextStyle(
          fontSize: 9,
          letterSpacing: 1.2,
          color: Color(0xFF758078),
          fontWeight: FontWeight.bold,
        ),
      ),
      const SizedBox(height: 4),
      Text(
        title,
        style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
      ),
    ],
  );
}

class _FormCard extends StatelessWidget {
  const _FormCard({required this.title, required this.children});
  final String title;
  final List<Widget> children;
  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(18),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            title,
            style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: 15),
          LayoutBuilder(
            builder: (context, c) {
              final width = (c.maxWidth - 28) / 3;
              return Wrap(
                spacing: 14,
                runSpacing: 14,
                children: children
                    .map(
                      (child) => SizedBox(
                        width: c.maxWidth < 800 ? (c.maxWidth - 14) / 2 : width,
                        child: child,
                      ),
                    )
                    .toList(),
              );
            },
          ),
        ],
      ),
    ),
  );
}

class _ProductParameterList extends StatelessWidget {
  const _ProductParameterList({
    required this.parameters,
    required this.selections,
    required this.onSelected,
  });

  final List<ProductParameter> parameters;
  final Map<String, String> selections;
  final void Function(String name, String value) onSelected;

  Future<void> _openPicker(BuildContext context) async {
    String expandedName = '';
    await showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      constraints: const BoxConstraints(maxWidth: 620),
      builder: (context) => StatefulBuilder(
        builder: (context, refresh) => SafeArea(
          child: ConstrainedBox(
            constraints: BoxConstraints(
              maxHeight: MediaQuery.sizeOf(context).height * .78,
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(22, 4, 10, 12),
                  child: Row(
                    children: [
                      const Expanded(
                        child: Text(
                          'Product parameters',
                          style: TextStyle(
                            fontSize: 20,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ),
                      TextButton(
                        onPressed: () => Navigator.pop(context),
                        child: const Text('Done'),
                      ),
                    ],
                  ),
                ),
                const Divider(height: 1),
                Flexible(
                  child: ListView(
                    shrinkWrap: true,
                    padding: const EdgeInsets.symmetric(vertical: 8),
                    children: [
                      for (final parameter in parameters) ...[
                        ListTile(
                          contentPadding: const EdgeInsets.symmetric(
                            horizontal: 22,
                            vertical: 2,
                          ),
                          title: Text(
                            parameter.name,
                            style: const TextStyle(
                              fontSize: 15,
                              fontWeight: FontWeight.w800,
                            ),
                          ),
                          subtitle: Text(
                            selections[parameter.name]?.isNotEmpty == true
                                ? selections[parameter.name]!
                                : 'Select ${parameter.name}',
                            style: TextStyle(
                              color:
                                  selections[parameter.name]?.isNotEmpty == true
                                  ? green
                                  : Colors.grey.shade600,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                          trailing: Icon(
                            expandedName == parameter.name
                                ? Icons.keyboard_arrow_up_rounded
                                : Icons.keyboard_arrow_down_rounded,
                          ),
                          onTap: () => refresh(
                            () => expandedName = expandedName == parameter.name
                                ? ''
                                : parameter.name,
                          ),
                        ),
                        if (expandedName == parameter.name)
                          Material(
                            color: const Color(0xFFF2F8F4),
                            child: Column(
                              children: [
                                for (final value in parameter.values)
                                  ListTile(
                                    contentPadding: const EdgeInsets.only(
                                      left: 38,
                                      right: 22,
                                    ),
                                    title: Text(
                                      value,
                                      style: const TextStyle(
                                        fontSize: 15,
                                        fontWeight: FontWeight.w600,
                                      ),
                                    ),
                                    trailing:
                                        selections[parameter.name] == value
                                        ? const Icon(
                                            Icons.check_circle,
                                            color: green,
                                          )
                                        : const Icon(Icons.circle_outlined),
                                    onTap: () {
                                      onSelected(parameter.name, value);
                                      refresh(() => expandedName = '');
                                    },
                                  ),
                              ],
                            ),
                          ),
                        const Divider(height: 1),
                      ],
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final selectedCount = parameters
        .where((parameter) => selections[parameter.name]?.isNotEmpty == true)
        .length;
    final summary = selectedCount == 0
        ? 'Select all required values'
        : '$selectedCount of ${parameters.length} selected';
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        InkWell(
          borderRadius: BorderRadius.circular(10),
          onTap: () => _openPicker(context),
          child: InputDecorator(
            decoration: const InputDecoration(
              labelText: 'Product parameters *',
              suffixIcon: Icon(Icons.keyboard_arrow_down_rounded),
            ),
            child: Text(
              summary,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                color: selectedCount == parameters.length
                    ? green
                    : Colors.grey.shade700,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
        ),
        if (selectedCount > 0) ...[
          const SizedBox(height: 8),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
            decoration: BoxDecoration(
              color: const Color(0xFFF0F7F2),
              borderRadius: BorderRadius.circular(9),
              border: Border.all(color: const Color(0xFFCDE3D5)),
            ),
            child: Wrap(
              spacing: 12,
              runSpacing: 6,
              children: [
                for (final parameter in parameters)
                  if (selections[parameter.name]?.isNotEmpty == true)
                    Text.rich(
                      TextSpan(
                        children: [
                          TextSpan(
                            text: '${parameter.name}: ',
                            style: const TextStyle(fontWeight: FontWeight.w700),
                          ),
                          TextSpan(text: selections[parameter.name]),
                        ],
                      ),
                      style: const TextStyle(fontSize: 12.5, color: green),
                    ),
              ],
            ),
          ),
        ],
      ],
    );
  }
}

class _BabyInwardSummaryCard extends StatelessWidget {
  const _BabyInwardSummaryCard({
    required this.selectedMotherCoilId,
    required this.generatedBabyCoilId,
    required this.scaleNet,
    required this.manualGrossLabel,
    required this.additionalWeight,
    required this.labelGross,
    required this.showManualGross,
    required this.manualGrossController,
  });

  final String selectedMotherCoilId;
  final String generatedBabyCoilId;
  final double scaleNet;
  final String manualGrossLabel;
  final double additionalWeight;
  final double labelGross;
  final bool showManualGross;
  final TextEditingController manualGrossController;

  @override
  Widget build(BuildContext context) => AnimatedBuilder(
    animation: manualGrossController,
    builder: (context, _) => Card(
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const _SectionTitle(
              eyebrow: 'BABY COIL TRACEABILITY',
              title: 'Generated ID and label weight',
            ),
            const SizedBox(height: 12),
            if (showManualGross) ...[
              TextField(
                controller: manualGrossController,
                keyboardType: const TextInputType.numberWithOptions(
                  decimal: true,
                ),
                decoration: InputDecoration(
                  labelText: '$manualGrossLabel *',
                  helperText:
                      'Used for label gross only. Mother Coil deduction uses scale net.',
                ),
              ),
              const SizedBox(height: 12),
            ],
            Wrap(
              spacing: 10,
              runSpacing: 10,
              children: [
                _InfoPill(
                  label: 'Selected MC',
                  value: selectedMotherCoilId.isEmpty
                      ? 'Select Mother Coil'
                      : selectedMotherCoilId,
                ),
                _InfoPill(
                  label: 'Generated BC ID',
                  value: generatedBabyCoilId.isEmpty
                      ? 'After save'
                      : generatedBabyCoilId,
                ),
                _InfoPill(
                  label: 'MC deduction',
                  value: '${_weight(scaleNet)} kg',
                ),
                if (showManualGross)
                  _InfoPill(
                    label: manualGrossLabel,
                    value: '${_weight(additionalWeight)} kg',
                  ),
                if (showManualGross)
                  _InfoPill(
                    label: 'Label gross',
                    value: '${_weight(labelGross)} kg',
                  ),
              ],
            ),
          ],
        ),
      ),
    ),
  );
}

class _InfoPill extends StatelessWidget {
  const _InfoPill({required this.label, required this.value});
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
    decoration: BoxDecoration(
      color: const Color(0xFFF0F7F2),
      borderRadius: BorderRadius.circular(10),
      border: Border.all(color: const Color(0xFFCDE3D5)),
    ),
    child: Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          label.toUpperCase(),
          style: const TextStyle(
            color: green,
            fontSize: 10,
            letterSpacing: .7,
            fontWeight: FontWeight.w800,
          ),
        ),
        const SizedBox(height: 3),
        Text(value, style: const TextStyle(fontWeight: FontWeight.w800)),
      ],
    ),
  );
}

class _SearchableSelectField extends StatelessWidget {
  const _SearchableSelectField({
    required this.label,
    required this.value,
    required this.options,
    required this.onChanged,
  });

  final String label, value;
  final List<String> options;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) {
    final uniqueOptions = options.toSet().toList();
    return Autocomplete<String>(
      key: ValueKey('$label-$value-${uniqueOptions.length}'),
      initialValue: TextEditingValue(text: value),
      optionsBuilder: (text) {
        final query = text.text.trim().toLowerCase();
        if (query.isEmpty) return uniqueOptions.take(25);
        return uniqueOptions
            .where((option) => option.toLowerCase().contains(query))
            .take(25);
      },
      onSelected: onChanged,
      fieldViewBuilder: (context, controller, focusNode, onFieldSubmitted) =>
          TextField(
            controller: controller,
            focusNode: focusNode,
            decoration: InputDecoration(
              labelText: label,
              hintText: uniqueOptions.isEmpty
                  ? 'No Mother Coil stock available'
                  : 'Search or scan Mother Coil ID',
              suffixIcon: const Icon(Icons.search_rounded),
            ),
            onChanged: (text) {
              if (uniqueOptions.contains(text)) onChanged(text);
            },
            onSubmitted: (text) {
              if (uniqueOptions.contains(text)) onChanged(text);
            },
          ),
    );
  }
}

class _SelectField extends StatelessWidget {
  const _SelectField({
    required this.label,
    required this.value,
    required this.options,
    required this.onChanged,
  });
  final String label, value;
  final List<String> options;
  final ValueChanged<String> onChanged;
  @override
  Widget build(BuildContext context) {
    final safe = options.contains(value) ? value : null;
    return DropdownButtonFormField<String>(
      initialValue: safe,
      isExpanded: true,
      decoration: InputDecoration(labelText: label),
      hint: Text(options.isEmpty ? 'No API data available' : 'Select $label'),
      items: options
          .toSet()
          .map(
            (v) => DropdownMenuItem(
              value: v,
              child: Text(v, overflow: TextOverflow.ellipsis),
            ),
          )
          .toList(),
      onChanged: options.isEmpty
          ? null
          : (v) {
              if (v != null) onChanged(v);
            },
    );
  }
}

class _CustomLabelFormatField extends StatelessWidget {
  const _CustomLabelFormatField({
    required this.value,
    required this.formats,
    required this.onChanged,
  });

  final String value;
  final List<CustomLabel> formats;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) => DropdownButtonFormField<String>(
    initialValue: formats.any((format) => format.id == value) ? value : null,
    isExpanded: true,
    decoration: const InputDecoration(labelText: 'Label format'),
    hint: Text(
      formats.isEmpty
          ? 'No custom-labels API formats available'
          : 'Select label format',
    ),
    items: formats
        .map(
          (format) => DropdownMenuItem(
            value: format.id,
            child: Text(format.name, overflow: TextOverflow.ellipsis),
          ),
        )
        .toList(),
    onChanged: formats.isEmpty
        ? null
        : (selected) {
            if (selected != null) onChanged(selected);
          },
  );
}

class _TextField extends StatelessWidget {
  const _TextField({
    required this.label,
    required this.controller,
    this.enabled = true,
    this.onChanged,
  });
  final String label;
  final TextEditingController controller;
  final bool enabled;
  final ValueChanged<String>? onChanged;
  @override
  Widget build(BuildContext context) => TextField(
    controller: controller,
    enabled: enabled,
    onChanged: onChanged,
    decoration: InputDecoration(labelText: label),
  );
}

class _ReadOnlyField extends StatelessWidget {
  const _ReadOnlyField({required this.label, required this.value});
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => InputDecorator(
    decoration: InputDecoration(
      labelText: label,
      filled: true,
      fillColor: const Color(0xFFF2F5F3),
    ),
    child: Text(
      value,
      maxLines: 1,
      overflow: TextOverflow.ellipsis,
      style: const TextStyle(fontWeight: FontWeight.w600),
    ),
  );
}

class _Segmented extends StatelessWidget {
  const _Segmented({
    required this.values,
    required this.value,
    required this.onChanged,
  });
  final List<String> values;
  final String value;
  final ValueChanged<String> onChanged;
  @override
  Widget build(BuildContext context) => Align(
    alignment: Alignment.centerLeft,
    child: SegmentedButton<String>(
      segments: values
          .map((v) => ButtonSegment(value: v, label: Text(v)))
          .toList(),
      selected: {value},
      onSelectionChanged: (s) => onChanged(s.first),
    ),
  );
}

class _TransactionBar extends StatelessWidget {
  const _TransactionBar({required this.controller, required this.recordType});

  final AppController controller;
  final String recordType;

  Future<void> _run(
    BuildContext context,
    Future<void> Function() action,
  ) async {
    try {
      await action();
    } catch (error) {
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('$error'),
            backgroundColor: Colors.red.shade800,
          ),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final transactionId = controller.activeTransactionId(recordType);
    final active = transactionId != null;
    final busy = controller.transactionUpdating || controller.saving;
    return Card(
      color: active ? const Color(0xFFEAF7F0) : const Color(0xFFFFE8C2),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(12),
        side: BorderSide(
          color: active ? green : const Color(0xFFF08A24),
          width: active ? 1 : 2,
        ),
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 13),
        child: Row(
          children: [
            Icon(
              active ? Icons.play_circle_fill : Icons.pause_circle_outline,
              color: active ? green : const Color(0xFFD96700),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    active ? 'Transaction active' : 'Transaction not started',
                    style: const TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    transactionId ??
                        'Optional: start now, or the first Save will start it automatically.',
                    style: const TextStyle(
                      fontSize: 10,
                      color: Color(0xFF68756E),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 10),
            FilledButton.icon(
              onPressed: busy || active
                  ? null
                  : () => _run(
                      context,
                      () => controller.startTransaction(recordType),
                    ),
              icon: const Icon(Icons.play_arrow),
              label: const Text('Start transaction'),
              style: FilledButton.styleFrom(
                backgroundColor: const Color(0xFFD96700),
                foregroundColor: Colors.white,
              ),
            ),
            const SizedBox(width: 8),
            OutlinedButton.icon(
              onPressed: busy || !active
                  ? null
                  : () => _run(
                      context,
                      () => controller.stopTransaction(recordType),
                    ),
              icon: const Icon(Icons.stop),
              label: const Text('Stop'),
            ),
          ],
        ),
      ),
    );
  }
}

class _SaveBar extends StatelessWidget {
  const _SaveBar({
    required this.label,
    required this.saving,
    required this.onSave,
    this.enabled = true,
  });
  final String label;
  final bool saving;
  final VoidCallback onSave;
  final bool enabled;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.symmetric(horizontal: 15, vertical: 11),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  enabled
                      ? 'All required fields are ready'
                      : 'Complete the required fields to save',
                  style: const TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const Text(
                  'The record will be stored online and on this tablet.',
                  style: TextStyle(fontSize: 9, color: Color(0xFF68756E)),
                ),
              ],
            ),
          ),
          FilledButton(
            onPressed: saving || !enabled ? null : onSave,
            style: FilledButton.styleFrom(
              backgroundColor: green,
              padding: const EdgeInsets.symmetric(horizontal: 22, vertical: 15),
            ),
            child: saving
                ? const SizedBox(
                    width: 18,
                    height: 18,
                    child: CircularProgressIndicator(
                      strokeWidth: 2,
                      color: Colors.white,
                    ),
                  )
                : Text(
                    label,
                    style: const TextStyle(fontWeight: FontWeight.bold),
                  ),
          ),
        ],
      ),
    ),
  );
}

class _WeightBox extends StatelessWidget {
  const _WeightBox({
    required this.title,
    required this.value,
    required this.color,
    required this.valueColor,
    required this.caption,
    this.prominent = false,
    this.centerValue = false,
  });
  final String title, value, caption;
  final Color color, valueColor;
  final bool prominent;
  final bool centerValue;
  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(15),
    height: prominent ? 210 : 132,
    decoration: BoxDecoration(
      color: color,
      border: Border.all(color: const Color(0xFFDFE6E1)),
      borderRadius: BorderRadius.circular(10),
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          title,
          style: TextStyle(
            color: valueColor,
            fontSize: prominent ? 15 : 12,
            fontWeight: FontWeight.w800,
          ),
        ),
        const Spacer(),
        Row(
          mainAxisAlignment: centerValue
              ? MainAxisAlignment.center
              : MainAxisAlignment.start,
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            Text(
              value,
              style: TextStyle(
                color: valueColor,
                fontSize: prominent ? 90 : 32,
                fontWeight: FontWeight.w900,
              ),
            ),
            Padding(
              padding: const EdgeInsets.only(bottom: 6, left: 5),
              child: Text(
                'kg',
                style: TextStyle(
                  color: valueColor.withValues(alpha: .7),
                  fontSize: prominent ? 14 : 12,
                  fontWeight: FontWeight.w800,
                ),
              ),
            ),
          ],
        ),
        const Spacer(),
        Text(
          caption,
          style: TextStyle(
            color: valueColor.withValues(alpha: .7),
            fontSize: prominent ? 11 : 10,
            fontWeight: FontWeight.w700,
          ),
        ),
      ],
    ),
  );
}

class _DeviceTile extends StatelessWidget {
  const _DeviceTile({
    required this.title,
    required this.connected,
    required this.icon,
    required this.onTap,
  });
  final String title;
  final bool connected;
  final IconData icon;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) => ListTile(
    shape: RoundedRectangleBorder(
      side: const BorderSide(color: Color(0xFFDFE6E1)),
      borderRadius: BorderRadius.circular(10),
    ),
    leading: Icon(icon, color: green),
    title: Text(
      title,
      style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
    ),
    subtitle: Text(
      connected ? 'Connected' : 'Tap to connect',
      style: TextStyle(color: connected ? green : Colors.grey, fontSize: 10),
    ),
    trailing: Icon(
      connected ? Icons.check_circle : Icons.chevron_right,
      color: connected ? green : Colors.grey,
    ),
    onTap: onTap,
  );
}

String _valid(String current, List<String> options) => options.contains(current)
    ? current
    : (options.isEmpty ? '' : options.first);
String _selectedOrEmpty(String current, List<String> options) =>
    options.contains(current) ? current : '';
Future<void> _save(
  BuildContext context,
  Future<WeightRecord> Function() action,
) async {
  try {
    await action();
  } catch (error) {
    if (context.mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('$error'), backgroundColor: Colors.red.shade800),
      );
    }
  }
}
