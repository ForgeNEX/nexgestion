import 'package:flutter/material.dart';

import '../../core/services/destination_store.dart';
import '../../core/services/session_store.dart';
import '../auth/login_screen.dart';
import '../notes/note_draft_store.dart';

class BootstrapGate extends StatefulWidget {
  const BootstrapGate({super.key});

  @override
  State<BootstrapGate> createState() => _BootstrapGateState();
}

class _BootstrapGateState extends State<BootstrapGate> {
  bool _loading = true;
  String? _message;

  @override
  void initState() {
    super.initState();
    _clearPreviousSession();
  }

  Future<void> _clearPreviousSession() async {
    try {
      final destinations = await DestinationStore().loadAll();
      final sessions = SessionStore();
      await sessions.clearLegacy();
      await NoteDraftStore().purgeLegacy();
      for (final destination in destinations) {
        await sessions.clearOldForDestination(destination.id);
      }
    } catch (_) {
      _message = 'No se pudo limpiar la sesión anterior del dispositivo.';
    }
    if (mounted) setState(() => _loading = false);
  }

  @override
  Widget build(BuildContext context) => _loading
      ? const Scaffold(body: Center(child: CircularProgressIndicator()))
      : LoginScreen(initialMessage: _message);
}
