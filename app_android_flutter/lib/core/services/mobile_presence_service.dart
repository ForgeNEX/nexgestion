import 'dart:async';

import 'package:flutter/widgets.dart';

import '../models/session_data.dart';
import '../network/crm_api.dart';

/// Renews staff presence while the mobile app is in the foreground.
///
/// The heartbeat is deliberately sparse: the observatory is a delayed read
/// model, so one request per minute is enough to distinguish mobile from web
/// without turning normal app usage into a write stream.
class MobilePresenceService {
  static const _interval = Duration(seconds: 60);

  Timer? _timer;
  SessionData? _session;
  bool _active = false;
  bool _sending = false;

  void start(SessionData session) {
    if (session.audience != 'staff') return;
    _session = session;
    _active = true;
    _timer?.cancel();
    _timer = Timer.periodic(_interval, (_) => _sendHeartbeat());
    unawaited(_sendHeartbeat());
  }

  void handleLifecycle(AppLifecycleState state) {
    if (_session == null) return;
    if (state == AppLifecycleState.resumed) {
      _active = true;
      unawaited(_sendHeartbeat());
      return;
    }

    _active = false;
  }

  void dispose() {
    _active = false;
    _session = null;
    _timer?.cancel();
    _timer = null;
  }

  Future<void> _sendHeartbeat() async {
    final session = _session;
    if (!_active || _sending || session == null) return;
    _sending = true;
    try {
      await CrmApi.heartbeat(session);
    } on CrmApiException {
      // A transient mobile connection must not interrupt the current screen.
      // Unauthorized responses still notify SessionRecoveryCoordinator through
      // CrmApi and will be handled by the authenticated shell.
    } finally {
      _sending = false;
    }
  }
}
