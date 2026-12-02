import 'package:flutter/material.dart';

import '../models/session_data.dart';
import '../services/mutation_outbox.dart';

typedef MutationOutboxLoader = Future<List<PendingMutation>> Function(
  SessionData session,
);
typedef MutationOutboxDiscard = Future<void> Function(
  SessionData session,
  String operationId,
);

class MutationOutboxStatus extends StatefulWidget {
  const MutationOutboxStatus({
    super.key,
    required this.session,
    required this.revision,
    required this.online,
    required this.onRetry,
    this.loader,
    this.discard,
    this.onChanged,
  });

  final SessionData session;
  final int revision;
  final bool online;
  final Future<void> Function() onRetry;
  final MutationOutboxLoader? loader;
  final MutationOutboxDiscard? discard;
  final VoidCallback? onChanged;

  @override
  State<MutationOutboxStatus> createState() => _MutationOutboxStatusState();
}

class _MutationOutboxStatusState extends State<MutationOutboxStatus> {
  List<PendingMutation> _items = const [];
  bool _loading = true;
  bool _syncing = false;
  bool _unavailable = false;

  @override
  void initState() {
    super.initState();
    _reload();
  }

  @override
  void didUpdateWidget(covariant MutationOutboxStatus oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.revision != widget.revision ||
        oldWidget.session.destinationId != widget.session.destinationId ||
        oldWidget.session.userId != widget.session.userId) {
      _reload();
    }
  }

  Future<void> _reload() async {
    if (mounted && !_loading) setState(() => _loading = true);
    try {
      final loader = widget.loader;
      final items = loader != null
          ? await loader(widget.session)
          : await (const MutationOutbox()).list(widget.session);
      if (!mounted) return;
      setState(() {
        _items = items;
        _unavailable = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _items = const [];
        _unavailable = true;
      });
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _retry() async {
    if (_syncing || !widget.online) return;
    setState(() => _syncing = true);
    try {
      await widget.onRetry();
      await _reload();
    } finally {
      if (mounted) setState(() => _syncing = false);
    }
  }

  Future<void> _confirmDiscard(PendingMutation mutation) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Descartar cambio local'),
        content: const Text(
          'Este cambio pendiente se eliminará del dispositivo y no se enviará al CRM.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Cancelar'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Descartar'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      final discard = widget.discard;
      if (discard != null) {
        await discard(widget.session, mutation.operationId);
      } else {
        await (const MutationOutbox()).discard(
          widget.session,
          mutation.operationId,
        );
      }
      await _reload();
      widget.onChanged?.call();
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('No se pudo descartar el cambio local.'),
        ),
      );
    }
  }

  Future<void> _showDetails() async {
    await _reload();
    if (!mounted) return;
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => _OutboxDetails(
        items: _items,
        unavailable: _unavailable,
        online: widget.online,
        syncing: _syncing,
        onRetry: () async {
          Navigator.of(sheetContext).pop();
          await _retry();
        },
        onDiscard: (mutation) async {
          Navigator.of(sheetContext).pop();
          await _confirmDiscard(mutation);
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final reviewCount = _items.where((item) => item.requiresReview).length;
    final pendingCount = _items.length;
    final colorScheme = Theme.of(context).colorScheme;

    final String subtitle;
    if (_loading) {
      subtitle = 'Consultando estado';
    } else if (_unavailable) {
      subtitle = 'No se pudo consultar el estado';
    } else if (pendingCount == 0) {
      subtitle = 'Sin cambios pendientes';
    } else if (reviewCount > 0) {
      subtitle = '$pendingCount pendientes · $reviewCount requieren revisión';
    } else {
      subtitle = '$pendingCount cambios pendientes de envío';
    }

    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 4, 14, 0),
      child: ListTile(
        minTileHeight: 56,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: BorderSide(color: colorScheme.outlineVariant),
        ),
        leading: _loading
            ? const SizedBox.square(
                dimension: 22,
                child: CircularProgressIndicator(strokeWidth: 2),
              )
            : Icon(
                _unavailable
                    ? Icons.lock_outline
                    : pendingCount > 0
                    ? Icons.sync_problem_outlined
                    : Icons.cloud_done_outlined,
                color: _unavailable
                    ? colorScheme.error
                    : pendingCount > 0
                    ? colorScheme.tertiary
                    : colorScheme.primary,
              ),
        title: const Text('Sincronización'),
        subtitle: Text(subtitle, maxLines: 2, overflow: TextOverflow.ellipsis),
        trailing: const Icon(Icons.chevron_right),
        onTap: _showDetails,
      ),
    );
  }
}

class _OutboxDetails extends StatelessWidget {
  const _OutboxDetails({
    required this.items,
    required this.unavailable,
    required this.online,
    required this.syncing,
    required this.onRetry,
    required this.onDiscard,
  });

  final List<PendingMutation> items;
  final bool unavailable;
  final bool online;
  final bool syncing;
  final Future<void> Function() onRetry;
  final Future<void> Function(PendingMutation mutation) onDiscard;

  @override
  Widget build(BuildContext context) {
    final retryable = items.any((item) => !item.requiresReview);
    final height = MediaQuery.sizeOf(context).height * .72;

    return SafeArea(
      child: SizedBox(
        height: height,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 4, 20, 12),
              child: Text(
                'Cambios pendientes',
                style: Theme.of(context).textTheme.titleLarge?.copyWith(
                  fontWeight: FontWeight.w700,
                ),
              ),
            ),
            Expanded(
              child: unavailable
                  ? const _OutboxEmpty(
                      icon: Icons.lock_outline,
                      message: 'No se pudo leer la bandeja local segura.',
                    )
                  : items.isEmpty
                  ? const _OutboxEmpty(
                      icon: Icons.cloud_done_outlined,
                      message: 'Todos los cambios están sincronizados.',
                    )
                  : ListView.separated(
                      padding: const EdgeInsets.symmetric(horizontal: 12),
                      itemCount: items.length,
                      separatorBuilder: (_, __) => const Divider(height: 1),
                      itemBuilder: (context, index) {
                        final item = items[index];
                        return ListTile(
                          contentPadding: const EdgeInsets.symmetric(
                            horizontal: 8,
                            vertical: 6,
                          ),
                          leading: Icon(
                            item.requiresReview
                                ? Icons.error_outline
                                : Icons.schedule_send_outlined,
                          ),
                          title: Text(_operationLabel(item.route)),
                          subtitle: Text(
                            _operationDetails(item),
                            maxLines: 3,
                            overflow: TextOverflow.ellipsis,
                          ),
                          trailing: item.requiresReview
                              ? IconButton(
                                  tooltip: 'Descartar cambio local',
                                  onPressed: () => onDiscard(item),
                                  icon: const Icon(Icons.delete_outline),
                                )
                              : null,
                        );
                      },
                    ),
            ),
            if (items.isNotEmpty)
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 12, 20, 16),
                child: FilledButton.icon(
                  onPressed: online && retryable && !syncing ? onRetry : null,
                  icon: syncing
                      ? const SizedBox.square(
                          dimension: 18,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : const Icon(Icons.sync),
                  label: Text(
                    online
                        ? retryable
                              ? 'Reintentar envío'
                              : 'Revisión necesaria'
                        : 'Sin conexión',
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _OutboxEmpty extends StatelessWidget {
  const _OutboxEmpty({required this.icon, required this.message});

  final IconData icon;
  final String message;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 42),
          const SizedBox(height: 12),
          Text(message, textAlign: TextAlign.center),
        ],
      ),
    ),
  );
}

String _operationLabel(String route) {
  if (route.contains('/tasks')) return 'Tarea';
  if (route.contains('/notes')) return 'Nota';
  if (route.contains('/commercial-documents')) return 'Presupuesto';
  return 'Cambio pendiente';
}

String _operationDetails(PendingMutation item) {
  final local = item.createdAt.toLocal();
  final date = '${local.day.toString().padLeft(2, '0')}/'
      '${local.month.toString().padLeft(2, '0')}/'
      '${local.year} ${local.hour.toString().padLeft(2, '0')}:'
      '${local.minute.toString().padLeft(2, '0')}';
  final status = item.requiresReview
      ? 'Requiere revisión'
      : item.attempts > 0
      ? '${item.attempts} intentos'
      : 'Pendiente de envío';
  final rawError = item.lastError?.trim().replaceAll(RegExp(r'\s+'), ' ');
  final error = rawError != null && rawError.length > 180
      ? '${rawError.substring(0, 180)}…'
      : rawError;
  return error == null || error.isEmpty
      ? '$status · $date'
      : '$status · $date\n$error';
}
