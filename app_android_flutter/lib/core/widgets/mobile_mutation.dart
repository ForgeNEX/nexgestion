import 'package:flutter/foundation.dart';

import '../network/crm_api.dart';

/// Coordinates one server mutation at a time per screen.
///
/// It intentionally does not retry or queue writes. Critical workshop and
/// finance mutations must be confirmed by the CRM before the UI refreshes.
class MobileMutationRunner extends ChangeNotifier {
  bool _busy = false;
  bool _disposed = false;

  bool get busy => _busy;

  Future<T?> run<T>(Future<T> Function() operation) async {
    if (_busy || _disposed) return null;
    _busy = true;
    _notify();
    try {
      return await operation();
    } finally {
      _busy = false;
      _notify();
    }
  }

  void _notify() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }
}

String mobileMutationErrorMessage(CrmApiException error) {
  if (error.statusCode == 409) {
    return 'El registro cambió en el CRM. Recarga la ficha antes de continuar.';
  }
  return switch (error.kind) {
    CrmApiErrorKind.unauthorized =>
      'Tu sesión o permiso ha cambiado. Vuelve a cargar la pantalla.',
    CrmApiErrorKind.forbidden => 'No tienes permiso para realizar esta acción.',
    CrmApiErrorKind.network || CrmApiErrorKind.timeout => error.message,
    _ => error.message,
  };
}
