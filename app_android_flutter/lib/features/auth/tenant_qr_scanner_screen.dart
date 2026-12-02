import 'package:flutter/material.dart';
import 'package:mobile_scanner/mobile_scanner.dart';

import '../../core/models/tenant_qr_config.dart';

class TenantQrScannerScreen extends StatefulWidget {
  const TenantQrScannerScreen({super.key});

  @override
  State<TenantQrScannerScreen> createState() => _TenantQrScannerScreenState();
}

class _TenantQrScannerScreenState extends State<TenantQrScannerScreen> {
  static const _invalidQrDebounce = Duration(seconds: 2);
  final _controller = MobileScannerController();
  String? _message;
  String? _lastInvalidValue;
  DateTime? _lastInvalidAt;
  bool _handled = false;

  Future<void> _onDetect(BarcodeCapture capture) async {
    if (_handled || capture.barcodes.isEmpty) return;
    final rawValue = capture.barcodes.first.rawValue;
    if (rawValue == null || rawValue.trim().isEmpty) return;
    final config = TenantQrConfig.tryParse(rawValue);
    if (config == null) {
      final now = DateTime.now();
      if (_lastInvalidValue == rawValue &&
          _lastInvalidAt != null &&
          now.difference(_lastInvalidAt!) < _invalidQrDebounce) {
        return;
      }
      _lastInvalidValue = rawValue;
      _lastInvalidAt = now;
      if (mounted) {
        setState(() => _message = 'Este no es un código de configuración NEXGestion válido.');
      }
      return;
    }
    _handled = true;
    await _controller.stop();
    if (mounted) Navigator.of(context).pop(config);
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Scaffold(
      appBar: AppBar(title: const Text('Escanear código QR')),
      body: Stack(
        fit: StackFit.expand,
        children: [
          MobileScanner(controller: _controller, onDetect: _onDetect),
          Center(child: Container(width: 248, height: 248, decoration: BoxDecoration(border: Border.all(color: Colors.white, width: 3), borderRadius: BorderRadius.circular(24)))),
          Positioned(
            left: 24,
            right: 24,
            bottom: 32,
            child: Column(
              children: [
                Container(width: double.infinity, padding: const EdgeInsets.all(16), decoration: BoxDecoration(color: Colors.black87, borderRadius: BorderRadius.circular(16)), child: const Text('Apunta al QR mostrado en el acceso web o en Apps. Solo añadirá la URL del tenant.', textAlign: TextAlign.center, style: TextStyle(color: Colors.white))),
                if (_message != null) ...[
                  const SizedBox(height: 12),
                  Material(borderRadius: BorderRadius.circular(12), color: theme.colorScheme.errorContainer, child: Padding(padding: const EdgeInsets.all(12), child: Text(_message!, style: TextStyle(color: theme.colorScheme.onErrorContainer)))),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}
