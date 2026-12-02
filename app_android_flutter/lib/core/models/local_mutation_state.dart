class LocalMutationState {
  const LocalMutationState({
    required this.operationId,
    required this.createdAt,
    this.attempts = 0,
    this.lastError,
    this.requiresReview = false,
  });

  final String operationId;
  final DateTime createdAt;
  final int attempts;
  final String? lastError;
  final bool requiresReview;

  String get label => requiresReview ? 'Revisión necesaria' : 'Pendiente de envío';

  String description({DateTime? now}) {
    final local = createdAt.toLocal();
    final clock = '${local.hour.toString().padLeft(2, '0')}:'
        '${local.minute.toString().padLeft(2, '0')}';
    final today = now?.toLocal() ?? DateTime.now();
    final sameDay = local.year == today.year &&
        local.month == today.month &&
        local.day == today.day;
    final date = sameDay
        ? 'hoy a las $clock'
        : '${local.day.toString().padLeft(2, '0')}/'
              '${local.month.toString().padLeft(2, '0')}/${local.year} a las $clock';
    final error = _safeError(lastError);
    final prefix = requiresReview
        ? 'Guardado localmente $date. Revisa el error en Sincronización; puedes descartar allí este cambio local.'
        : 'Guardado localmente $date. Se enviará al recuperar conexión.';
    return error == null ? prefix : '$prefix\n$error';
  }

  static String? _safeError(String? value) {
    final normalized = value?.trim().replaceAll(RegExp(r'\s+'), ' ');
    if (normalized == null || normalized.isEmpty) return null;
    return normalized.length > 180
        ? '${normalized.substring(0, 180)}…'
        : normalized;
  }
}
