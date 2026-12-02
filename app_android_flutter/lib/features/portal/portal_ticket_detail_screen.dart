import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/widgets/operation_visuals.dart';
import '../../core/widgets/actionable_text.dart';
import 'portal_repository.dart';
import 'portal_ticket.dart';

class PortalTicketDetailScreen extends StatefulWidget {
  const PortalTicketDetailScreen({
    super.key,
    required this.session,
    required this.ticket,
    this.isOffline = false,
  });

  final SessionData session;
  final PortalTicket ticket;
  final bool isOffline;

  @override
  State<PortalTicketDetailScreen> createState() =>
      _PortalTicketDetailScreenState();
}

class _PortalTicketDetailScreenState extends State<PortalTicketDetailScreen> {
  late final _repository = PortalRepository(preferCache: widget.isOffline);
  final _message = TextEditingController();
  late Future<Map<String, dynamic>> _future;
  bool _sending = false;

  @override
  void initState() {
    super.initState();
    _future = _repository.ticket(widget.session, widget.ticket.id);
  }

  Future<void> _reload() async {
    setState(
      () => _future = const PortalRepository().ticket(widget.session, widget.ticket.id),
    );
    await _future;
  }

  @override
  void dispose() {
    _message.dispose();
    super.dispose();
  }

  Future<void> _reply() async {
    final message = _message.text.trim();
    if (message.isEmpty) return;
    setState(() => _sending = true);
    try {
      await _repository.replyTicket(widget.session, widget.ticket.id, message);
      _message.clear();
      await _reload();
    } on CrmApiException catch (error) {
      if (mounted)
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const Text('Detalle del ticket'),
      actions: [
        IconButton(
          onPressed: _reload,
          tooltip: 'Actualizar',
          icon: const Icon(Icons.refresh),
        ),
      ],
    ),
    body: FutureBuilder<Map<String, dynamic>>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) {
          final message = snapshot.error is CrmApiException
              ? (snapshot.error as CrmApiException).message
              : 'No se pudo cargar el ticket.';
          return _DetailError(message: message, onRetry: _reload);
        }
        final ticket = snapshot.data ?? const <String, dynamic>{};
        final messages = ticket['messages'] is List
            ? (ticket['messages'] as List).whereType<Map>().toList()
            : const <Map>[];
        final isClosed = '${ticket['status'] ?? ''}' == 'closed';
        return Column(
          children: [
            Expanded(
              child: RefreshIndicator(
                onRefresh: _reload,
                child: ListView.separated(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
                  itemCount: messages.length + 1,
                  separatorBuilder: (_, _) => const SizedBox(height: 12),
                  itemBuilder: (_, index) => index == 0
                      ? _TicketHeader(ticket: ticket)
                      : _MessageCard(
                          message: Map<String, dynamic>.from(
                            messages[index - 1],
                          ),
                        ),
                ),
              ),
            ),
            if (!isClosed && !widget.isOffline)
              SafeArea(
                top: false,
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
                  child: Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: _message,
                          enabled: !_sending,
                          maxLength: 4000,
                          minLines: 1,
                          maxLines: 4,
                          decoration: const InputDecoration(
                            hintText: 'Escribe una respuesta',
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      IconButton.filled(
                        onPressed: _sending ? null : _reply,
                        tooltip: 'Enviar',
                        icon: const Icon(Icons.send),
                      ),
                    ],
                  ),
                ),
              ),
          ],
        );
      },
    ),
  );
}

class _TicketHeader extends StatelessWidget {
  const _TicketHeader({required this.ticket});

  final Map<String, dynamic> ticket;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(18),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          OperationSectionHeader(
            title: '${ticket['title'] ?? 'Ticket'}',
            subtitle: 'Estado: ${_ticketStatus(ticket['status']?.toString() ?? '')} · Prioridad: ${_ticketPriority(ticket['priority']?.toString() ?? '')}',
          ),
          const SizedBox(height: 2),
          Text(
            'Conversación',
            style: Theme.of(
              context,
            ).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
          ),
        ],
      ),
    ),
  );
}

class _MessageCard extends StatelessWidget {
  const _MessageCard({required this.message});

  final Map<String, dynamic> message;

  @override
  Widget build(BuildContext context) {
    final fromStaff =
        message['is_staff_reply'] == true || message['is_staff_reply'] == 1;
    final scheme = Theme.of(context).colorScheme;
    return Align(
      alignment: fromStaff ? Alignment.centerLeft : Alignment.centerRight,
      child: Container(
        constraints: const BoxConstraints(maxWidth: 560),
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: fromStaff
              ? scheme.secondaryContainer
              : scheme.primaryContainer,
          borderRadius: BorderRadius.circular(16),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              fromStaff ? 'Equipo' : 'Tú',
              style: Theme.of(
                context,
              ).textTheme.labelLarge?.copyWith(fontWeight: FontWeight.w800),
            ),
            const SizedBox(height: 5),
            ActionableText(
              message['message_text']?.toString() ??
                  message['message']?.toString() ??
                  '',
            ),
          ],
        ),
      ),
    );
  }
}

class _DetailError extends StatelessWidget {
  const _DetailError({required this.message, required this.onRetry});

  final String message;
  final Future<void> Function() onRetry;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(28),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(
            Icons.error_outline,
            size: 48,
            color: Theme.of(context).colorScheme.error,
          ),
          const SizedBox(height: 16),
          Text(message, textAlign: TextAlign.center),
          const SizedBox(height: 16),
          FilledButton(onPressed: onRetry, child: const Text('Reintentar')),
        ],
      ),
    ),
  );
}

String _ticketStatus(String value) => switch (value) {
  'answered_staff' => 'Respondido',
  'answered_customer' => 'Enviado por ti',
  'closed' => 'Cerrado',
  _ => 'Abierto',
};

String _ticketPriority(String value) => switch (value) {
  'urgent' => 'Urgente',
  'high' => 'Alta',
  'low' => 'Baja',
  _ => 'Normal',
};
