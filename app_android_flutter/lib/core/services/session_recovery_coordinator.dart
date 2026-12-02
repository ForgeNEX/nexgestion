import 'dart:async';

import '../models/session_data.dart';

typedef SessionRecoveryHandler = Future<void> Function(SessionData session);

/// Coordinates the transition out of an authenticated shell when the CRM
/// rejects the stored token. Only the active shell registers a handler, so a
/// failed bootstrap validation does not trigger a second navigation.
class SessionRecoveryCoordinator {
  static Object? _owner;
  static SessionRecoveryHandler? _handler;
  static bool _notifying = false;

  static void register(Object owner, SessionRecoveryHandler handler) {
    _owner = owner;
    _handler = handler;
  }

  static void unregister(Object owner) {
    if (!identical(_owner, owner)) return;
    _owner = null;
    _handler = null;
  }

  static void notify(SessionData session) {
    final handler = _handler;
    if (handler == null || _notifying) return;

    _notifying = true;
    unawaited(_run(handler, session));
  }

  static Future<void> _run(
    SessionRecoveryHandler handler,
    SessionData session,
  ) async {
    try {
      await handler(session);
    } catch (_) {
      // The original API error is already handled by the screen. Recovery
      // must never create a second uncaught error.
    } finally {
      _notifying = false;
    }
  }
}
