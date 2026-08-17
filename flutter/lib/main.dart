import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import 'app_controller.dart';
import 'services/hardware_service.dart';
import 'ui/workflows.dart';

const green = Color(0xFF126B45);
const darkGreen = Color(0xFF10251B);
const canvas = Color(0xFFF3F5F1);

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await SystemChrome.setPreferredOrientations([
    DeviceOrientation.landscapeLeft,
    DeviceOrientation.landscapeRight,
  ]);
  await SystemChrome.setEnabledSystemUIMode(SystemUiMode.immersiveSticky);
  final controller = AppController();
  runApp(MasterIndiaApp(controller: controller));
  controller.initialize();
}

class MasterIndiaApp extends StatelessWidget {
  const MasterIndiaApp({super.key, required this.controller});
  final AppController controller;

  @override
  Widget build(BuildContext context) => AnimatedBuilder(
    animation: controller,
    builder: (context, _) => MaterialApp(
      debugShowCheckedModeBanner: false,
      title: 'Master India',
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(
          seedColor: green,
          surface: Colors.white,
        ),
        scaffoldBackgroundColor: canvas,
        fontFamily: 'Roboto',
        inputDecorationTheme: InputDecorationTheme(
          filled: true,
          fillColor: const Color(0xFFFAFCFA),
          border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
          enabledBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(10),
            borderSide: const BorderSide(color: Color(0xFFD5DED8)),
          ),
          contentPadding: const EdgeInsets.symmetric(
            horizontal: 14,
            vertical: 13,
          ),
        ),
        cardTheme: CardThemeData(
          color: Colors.white,
          elevation: 0,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(14),
            side: const BorderSide(color: Color(0xFFDFE6E1)),
          ),
        ),
      ),
      home: controller.splash
          ? const SplashScreen()
          : controller.session == null
          ? LoginScreen(controller: controller)
          : HomeShell(controller: controller),
    ),
  );
}

class SplashScreen extends StatelessWidget {
  const SplashScreen({super.key});
  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: darkGreen,
    body: Container(
      decoration: const BoxDecoration(
        gradient: RadialGradient(
          colors: [Color(0xFF205B40), darkGreen],
          radius: 1.25,
        ),
      ),
      child: const Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            _BrandMark(size: 74),
            SizedBox(height: 18),
            Text(
              'Master India',
              style: TextStyle(
                color: Colors.white,
                fontSize: 32,
                fontWeight: FontWeight.w700,
              ),
            ),
            SizedBox(height: 7),
            Text(
              'Smart plant weighing & dispatch',
              style: TextStyle(color: Color(0xFFB7CEC1), fontSize: 13),
            ),
            SizedBox(height: 34),
            SizedBox(
              width: 180,
              child: LinearProgressIndicator(
                color: Color(0xFF3BD488),
                backgroundColor: Colors.white12,
              ),
            ),
            SizedBox(height: 10),
            Text(
              'INITIALIZING DEVICES',
              style: TextStyle(
                color: Color(0xFF82A997),
                fontSize: 9,
                letterSpacing: 2,
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key, required this.controller});
  final AppController controller;
  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final email = TextEditingController();
  final password = TextEditingController();
  String? error;

  Future<void> submit() async {
    if (email.text.trim().isEmpty || password.text.isEmpty) {
      setState(() => error = 'Enter your staff email and password.');
      return;
    }
    setState(() => error = null);
    try {
      await widget.controller.login(email.text, password.text);
    } catch (exception) {
      if (mounted) setState(() => error = '$exception');
    }
  }

  @override
  void dispose() {
    email.dispose();
    password.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    body: Container(
      decoration: const BoxDecoration(
        gradient: RadialGradient(
          center: Alignment(0.7, -0.8),
          colors: [Color(0xFF2A6749), darkGreen],
          radius: 1.35,
        ),
      ),
      child: Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(28),
          child: SizedBox(
            width: 470,
            child: Card(
              elevation: 20,
              child: Padding(
                padding: const EdgeInsets.all(30),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const Row(
                      children: [
                        _BrandMark(size: 56),
                        SizedBox(width: 16),
                        Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'MASTER INDIA',
                              style: TextStyle(
                                color: green,
                                fontSize: 10,
                                letterSpacing: 1.5,
                                fontWeight: FontWeight.bold,
                              ),
                            ),
                            SizedBox(height: 4),
                            Text(
                              'Staff access',
                              style: TextStyle(
                                fontSize: 24,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                    const Divider(height: 34),
                    const Text(
                      'Sign in to plant operations',
                      style: TextStyle(
                        fontSize: 24,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    const SizedBox(height: 7),
                    const Text(
                      'Use your approved staff account. Your session is remembered securely on this tablet.',
                      style: TextStyle(color: Color(0xFF68756E), height: 1.45),
                    ),
                    const SizedBox(height: 22),
                    TextField(
                      controller: email,
                      keyboardType: TextInputType.emailAddress,
                      decoration: const InputDecoration(
                        labelText: 'Staff email',
                      ),
                    ),
                    const SizedBox(height: 14),
                    TextField(
                      controller: password,
                      obscureText: true,
                      onSubmitted: (_) => submit(),
                      decoration: const InputDecoration(labelText: 'Password'),
                    ),
                    if (error != null) ...[
                      const SizedBox(height: 12),
                      Container(
                        padding: const EdgeInsets.all(11),
                        decoration: BoxDecoration(
                          color: const Color(0xFFFFEFED),
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Text(
                          error!,
                          style: const TextStyle(color: Color(0xFF8F302A)),
                        ),
                      ),
                    ],
                    const SizedBox(height: 18),
                    FilledButton(
                      onPressed: widget.controller.loading ? null : submit,
                      style: FilledButton.styleFrom(
                        minimumSize: const Size.fromHeight(52),
                        backgroundColor: green,
                      ),
                      child: widget.controller.loading
                          ? const SizedBox(
                              width: 22,
                              height: 22,
                              child: CircularProgressIndicator(
                                strokeWidth: 2,
                                color: Colors.white,
                              ),
                            )
                          : const Text(
                              'Sign in securely',
                              style: TextStyle(fontWeight: FontWeight.bold),
                            ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    ),
  );
}

class HomeShell extends StatefulWidget {
  const HomeShell({super.key, required this.controller});
  final AppController controller;
  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int selected = 0;

  static const destinations = <(String, IconData)>[
    ('Dashboard', Icons.dashboard_rounded),
    ('Truck Entry', Icons.call_received_rounded),
    ('Truck Exit', Icons.call_made_rounded),
    ('Scrap Weighing', Icons.recycling_rounded),
    ('Dross Weighing', Icons.blur_circular_rounded),
    ('Line Output', Icons.precision_manufacturing_rounded),
    ('Coil Dispatch', Icons.local_shipping_rounded),
    ('Baby Inward', Icons.add_circle_outline_rounded),
  ];

  Future<void> deviceDialog(String role) async {
    List<HardwareDevice> devices;
    try {
      devices = await widget.controller.hardware.pairedDevices(role);
    } catch (error) {
      widget.controller.showMessage('$error', error: true);
      return;
    }
    if (!mounted) return;
    await showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(
          role == 'scale' ? 'Connect weighing scale' : 'Connect label printer',
        ),
        content: SizedBox(
          width: 500,
          child: devices.isEmpty
              ? const Padding(
                  padding: EdgeInsets.all(20),
                  child: Text(
                    'No paired Bluetooth devices found. Pair the device in Android Bluetooth settings first.',
                  ),
                )
              : ListView.separated(
                  shrinkWrap: true,
                  itemCount: devices.length,
                  separatorBuilder: (_, _) => const Divider(height: 1),
                  itemBuilder: (context, index) {
                    final device = devices[index];
                    return ListTile(
                      leading: Icon(
                        role == 'scale'
                            ? Icons.scale_rounded
                            : Icons.print_rounded,
                        color: green,
                      ),
                      title: Text(
                        device.name,
                        style: const TextStyle(fontWeight: FontWeight.w700),
                      ),
                      subtitle: Text(
                        '${device.address}${device.saved ? ' · Saved device' : ''}',
                      ),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () async {
                        Navigator.pop(context);
                        try {
                          await widget.controller.hardware.connect(
                            role,
                            device.address,
                          );
                        } catch (error) {
                          widget.controller.showMessage('$error', error: true);
                        }
                      },
                    );
                  },
                ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Cancel'),
          ),
        ],
      ),
    );
  }

  Future<void> labelPreview() async {
    final preview = widget.controller.lastLabelPreview;
    if (preview == null) {
      widget.controller.showMessage('Create or reprint a coil label first.');
      return;
    }
    await showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Label preview'),
        content: SizedBox(
          width: 520,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'Live record saved. No printer command was sent.',
                style: TextStyle(color: green, fontWeight: FontWeight.w700),
              ),
              const SizedBox(height: 16),
              SelectableText('Coil ID: ${preview['id'] ?? '—'}'),
              SelectableText('Product: ${preview['material'] ?? '—'}'),
              SelectableText('Details: ${preview['variant'] ?? '—'}'),
              SelectableText('Gross: ${preview['gross'] ?? 0} kg'),
              SelectableText('Tare: ${preview['tare'] ?? 0} kg'),
              SelectableText('Net: ${preview['net'] ?? 0} kg'),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Close'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final controller = widget.controller;
    final screen = switch (selected) {
      0 => DashboardPage(
        controller: controller,
        navigate: (index) => setState(() => selected = index),
        connectDevice: deviceDialog,
      ),
      1 => TruckEntryPage(controller: controller),
      2 => TruckExitPage(controller: controller),
      3 => ScrapPage(controller: controller),
      4 => DrossPage(controller: controller),
      5 => LineOutputPage(controller: controller),
      6 => DispatchPage(controller: controller),
      _ => BabyInwardPage(controller: controller),
    };
    return Scaffold(
      body: Row(
        children: [
          Container(
            width: 230,
            color: darkGreen,
            child: SafeArea(
              child: Column(
                children: [
                  const Padding(
                    padding: EdgeInsets.fromLTRB(18, 20, 12, 18),
                    child: Row(
                      children: [
                        _BrandMark(size: 43),
                        SizedBox(width: 12),
                        Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Master India',
                              style: TextStyle(
                                color: Colors.white,
                                fontSize: 17,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                            Text(
                              'Plant operations',
                              style: TextStyle(
                                color: Color(0xFF9BB1A5),
                                fontSize: 11,
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                  const Divider(color: Colors.white12, height: 1),
                  Expanded(
                    child: ListView.builder(
                      padding: const EdgeInsets.all(10),
                      itemCount: destinations.length,
                      itemBuilder: (context, index) {
                        final active = index == selected;
                        return Padding(
                          padding: const EdgeInsets.only(bottom: 4),
                          child: ListTile(
                            dense: true,
                            shape: RoundedRectangleBorder(
                              borderRadius: BorderRadius.circular(9),
                            ),
                            tileColor: active
                                ? const Color(0xFF214433)
                                : Colors.transparent,
                            leading: Icon(
                              destinations[index].$2,
                              color: active
                                  ? Colors.white
                                  : const Color(0xFFAEBDB5),
                              size: 21,
                            ),
                            title: Text(
                              destinations[index].$1,
                              style: TextStyle(
                                color: active
                                    ? Colors.white
                                    : const Color(0xFFAEBDB5),
                                fontSize: 12,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                            onTap: () => setState(() => selected = index),
                          ),
                        );
                      },
                    ),
                  ),
                  ListTile(
                    leading: CircleAvatar(
                      backgroundColor: const Color(0xFFD5EADF),
                      foregroundColor: green,
                      child: Text(
                        controller.session!.name.substring(0, 1).toUpperCase(),
                      ),
                    ),
                    title: Text(
                      controller.session!.name,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: Colors.white,
                        fontSize: 12,
                        fontWeight: FontWeight.bold,
                      ),
                    ),
                    subtitle: const Text(
                      'Staff session',
                      style: TextStyle(color: Color(0xFF9BB1A5), fontSize: 10),
                    ),
                    trailing: IconButton(
                      icon: const Icon(
                        Icons.logout,
                        color: Colors.white70,
                        size: 19,
                      ),
                      onPressed: controller.logout,
                    ),
                  ),
                ],
              ),
            ),
          ),
          Expanded(
            child: Column(
              children: [
                Container(
                  height: 74,
                  padding: const EdgeInsets.symmetric(horizontal: 24),
                  decoration: const BoxDecoration(
                    color: Colors.white,
                    border: Border(
                      bottom: BorderSide(color: Color(0xFFDFE6E1)),
                    ),
                  ),
                  child: Row(
                    children: [
                      Expanded(
                        child: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            const Text(
                              'WEIGHBRIDGE CONTROL',
                              style: TextStyle(
                                fontSize: 9,
                                letterSpacing: 1.3,
                                color: Color(0xFF758078),
                                fontWeight: FontWeight.bold,
                              ),
                            ),
                            const SizedBox(height: 4),
                            Text(
                              destinations[selected].$1,
                              style: const TextStyle(
                                fontSize: 20,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ],
                        ),
                      ),
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const Text(
                            'Manual Hardware',
                            style: TextStyle(
                              fontSize: 12,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                          Switch(
                            value: controller.testMode,
                            activeThumbColor: Colors.orange,
                            onChanged: controller.setTestMode,
                          ),
                        ],
                      ),
                      if (controller.testMode)
                        IconButton.filledTonal(
                          onPressed: labelPreview,
                          icon: const Icon(Icons.preview_outlined),
                          tooltip: 'View last live label preview',
                        ),
                      const SizedBox(width: 8),
                      _DeviceButton(
                        role: 'scale',
                        connected: controller.weightAvailable,
                        icon: Icons.scale_rounded,
                        onTap: () => deviceDialog('scale'),
                      ),
                      const SizedBox(width: 8),
                      _DeviceButton(
                        role: 'printer',
                        connected: controller.hardwareState.printerConnected,
                        icon: Icons.print_rounded,
                        onTap: () => deviceDialog('printer'),
                      ),
                      const SizedBox(width: 8),
                      IconButton.filledTonal(
                        onPressed: controller.refresh,
                        icon: const Icon(Icons.sync_rounded),
                        tooltip: 'Refresh API data',
                      ),
                      IconButton.filledTonal(
                        onPressed: controller.exportPdf,
                        icon: const Icon(Icons.picture_as_pdf_rounded),
                        tooltip: 'Inventory PDF',
                      ),
                    ],
                  ),
                ),
                Expanded(child: screen),
              ],
            ),
          ),
        ],
      ),
      floatingActionButton: controller.message == null
          ? null
          : Container(
              padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 13),
              decoration: BoxDecoration(
                color: controller.messageIsError
                    ? const Color(0xFF8F302A)
                    : const Color(0xFF183E2D),
                borderRadius: BorderRadius.circular(11),
                boxShadow: const [
                  BoxShadow(color: Colors.black26, blurRadius: 18),
                ],
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(
                    controller.messageIsError
                        ? Icons.error_outline
                        : Icons.check_circle,
                    color: Colors.white,
                  ),
                  const SizedBox(width: 9),
                  Text(
                    controller.message!,
                    style: const TextStyle(
                      color: Colors.white,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ],
              ),
            ),
    );
  }
}

class _DeviceButton extends StatelessWidget {
  const _DeviceButton({
    required this.role,
    required this.connected,
    required this.icon,
    required this.onTap,
  });
  final String role;
  final bool connected;
  final IconData icon;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) => OutlinedButton.icon(
    onPressed: onTap,
    icon: Icon(icon, size: 18, color: connected ? green : Colors.grey),
    label: Text(
      '${role == 'scale' ? 'Scale' : 'Printer'}\n${connected ? 'Connected' : 'Connect'}',
      style: TextStyle(fontSize: 10, color: connected ? green : Colors.black87),
    ),
  );
}

class _BrandMark extends StatelessWidget {
  const _BrandMark({required this.size});
  final double size;
  @override
  Widget build(BuildContext context) => Container(
    width: size,
    height: size,
    decoration: BoxDecoration(
      color: const Color(0xFF2D9B68),
      borderRadius: BorderRadius.circular(size * .28),
    ),
    alignment: Alignment.center,
    child: Text(
      'M',
      style: TextStyle(
        color: Colors.white,
        fontSize: size * .48,
        fontWeight: FontWeight.w900,
      ),
    ),
  );
}
