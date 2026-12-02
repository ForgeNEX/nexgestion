import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/widgets/operation_visuals.dart';
import 'portal_repository.dart';
import 'portal_ticket.dart';
import 'portal_ticket_detail_screen.dart';

class PortalTicketsScreen extends StatefulWidget {
  const PortalTicketsScreen({super.key, required this.session, this.isOffline = false});

  final SessionData session;
  final bool isOffline;

  @override
  State<PortalTicketsScreen> createState() => _PortalTicketsScreenState();
}

class _PortalTicketsScreenState extends State<PortalTicketsScreen> {
  late final _repository = PortalRepository(preferCache: widget.isOffline);
  late Future<List<PortalTicket>> _future;

  @override
  void initState() {
    super.initState();
    _future = _repository.tickets(widget.session);
  }

  Future<void> _reload() async {
    setState(() => _future = const PortalRepository().tickets(widget.session));
    await _future;
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Mis tickets')),
    floatingActionButton: widget.isOffline ? null : FloatingActionButton.extended(
      onPressed: _compose,
      icon: const Icon(Icons.add),
      label: const Text('Nuevo ticket'),
    ),
    body: FutureBuilder<List<PortalTicket>>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) {
          final detail = snapshot.error is CrmApiException
              ? (snapshot.error as CrmApiException).message
              : 'No se pudieron cargar tus tickets.';
          return _PortalTicketsState(
            icon: Icons.cloud_off_outlined,
            message: detail,
            actionLabel: 'Reintentar',
            onAction: _reload,
          );
        }
        final tickets = snapshot.data ?? const <PortalTicket>[];
        if (tickets.isEmpty) {
          return _PortalTicketsState(
            icon: Icons.mark_email_read_outlined,
            message: 'No tienes tickets abiertos ni cerrados todavía.',
            actionLabel: 'Actualizar',
            onAction: _reload,
          );
        }
        return RefreshIndicator(
          onRefresh: _reload,
          child: ListView.separated(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
            itemCount: tickets.length + 1,
            separatorBuilder: (_, _) => const SizedBox(height: 10),
            itemBuilder: (_, index) {
              if (index == 0) {
                return const OperationSectionHeader(
                  title: 'Mis tickets',
                  subtitle: 'Consulta el estado de tus solicitudes de soporte.',
                );
              }
              final ticket = tickets[index - 1];
              return _PortalTicketCard(
                ticket: ticket,
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute(
                    builder: (_) => PortalTicketDetailScreen(
                      session: widget.session,
                      ticket: ticket,
                      isOffline: widget.isOffline,
                    ),
                  ),
                ),
              );
            },
          ),
        );
      },
    ),
  );

  Future<void> _compose() async {
    final created = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => PortalTicketComposeScreen(session: widget.session),
      ),
    );
    if (created == true && mounted) await _reload();
  }
}

class PortalTicketComposeScreen extends StatefulWidget {
  const PortalTicketComposeScreen({super.key, required this.session});
  final SessionData session;
  @override
  State<PortalTicketComposeScreen> createState() =>
      _PortalTicketComposeScreenState();
}

class _PortalTicketComposeScreenState extends State<PortalTicketComposeScreen> {
  final _repository = const PortalRepository();
  final _subject = TextEditingController();
  final _message = TextEditingController();
  String _priority = 'normal';
  bool _sending = false;
  @override
  void dispose() {
    _subject.dispose();
    _message.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final subject = _subject.text.trim();
    final message = _message.text.trim();
    if (subject.length < 3 || message.isEmpty) {
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(const SnackBar(content: Text('Indica asunto y mensaje.')));
      return;
    }
    setState(() => _sending = true);
    try {
      await _repository.createTicket(
        widget.session,
        subject: subject,
        message: message,
        priority: _priority,
      );
      if (mounted) Navigator.of(context).pop(true);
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
    appBar: AppBar(title: const Text('Nuevo ticket')),
    body: SafeArea(
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          children: [
            TextField(
              controller: _subject,
              maxLength: 180,
              decoration: const InputDecoration(labelText: 'Asunto'),
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              value: _priority,
              decoration: const InputDecoration(labelText: 'Prioridad'),
              items: const [
                DropdownMenuItem(value: 'low', child: Text('Baja')),
                DropdownMenuItem(value: 'normal', child: Text('Normal')),
                DropdownMenuItem(value: 'high', child: Text('Alta')),
                DropdownMenuItem(value: 'urgent', child: Text('Urgente')),
              ],
              onChanged: _sending
                  ? null
                  : (String? value) =>
                        setState(() => _priority = value ?? 'normal'),
            ),
            const SizedBox(height: 12),
            Expanded(
              child: TextField(
                controller: _message,
                expands: true,
                maxLines: null,
                minLines: null,
                maxLength: 4000,
                textAlignVertical: TextAlignVertical.top,
                decoration: const InputDecoration(
                  labelText: 'Describe tu solicitud',
                  alignLabelWithHint: true,
                  border: OutlineInputBorder(),
                ),
              ),
            ),
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              child: FilledButton(
                onPressed: _sending ? null : _submit,
                child: Text(_sending ? 'Enviando…' : 'Crear ticket'),
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

class _PortalTicketCard extends StatelessWidget {
  const _PortalTicketCard({required this.ticket, required this.onTap});

  final PortalTicket ticket;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Card(
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(14),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 48,
                height: 48,
                decoration: BoxDecoration(
                  color: scheme.primaryContainer,
                  borderRadius: BorderRadius.circular(14),
                ),
                alignment: Alignment.center,
                child: Icon(
                  Icons.confirmation_number_outlined,
                  color: scheme.onPrimaryContainer,
                ),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      ticket.title,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: Theme.of(context).textTheme.titleMedium?.copyWith(
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    const SizedBox(height: 7),
                    Text(
                      'Estado: ${_statusLabel(ticket.status)} · Prioridad: ${_priorityLabel(ticket.priority)}',
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(
                        color: scheme.onSurfaceVariant,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _PortalTicketsState extends StatelessWidget {
  const _PortalTicketsState({
    required this.icon,
    required this.message,
    required this.actionLabel,
    required this.onAction,
  });

  final IconData icon;
  final String message;
  final String actionLabel;
  final Future<void> Function() onAction;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(28),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 48, color: Theme.of(context).colorScheme.primary),
          const SizedBox(height: 16),
          Text(message, textAlign: TextAlign.center),
          const SizedBox(height: 16),
          FilledButton(onPressed: onAction, child: Text(actionLabel)),
        ],
      ),
    ),
  );
}

String _statusLabel(String value) => switch (value) {
  'answered_staff' => 'Respondido',
  'answered_customer' => 'Enviado por ti',
  'closed' => 'Cerrado',
  _ => 'Abierto',
};

String _priorityLabel(String value) => switch (value) {
  'urgent' => 'Urgente',
  'high' => 'Alta',
  'low' => 'Baja',
  _ => 'Normal',
};
