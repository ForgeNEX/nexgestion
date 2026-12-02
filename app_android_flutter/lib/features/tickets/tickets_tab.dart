import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/operation_visuals.dart';
import '../records/read_only_detail_screens.dart';
import 'ticket.dart';
import 'tickets_repository.dart';

class TicketsTab extends StatefulWidget {
  const TicketsTab({super.key, required this.session});

  final SessionData session;

  @override
  State<TicketsTab> createState() => _TicketsTabState();
}

class _TicketsTabState extends State<TicketsTab> {
  final _repo = const TicketsRepository();
  late Future<List<Ticket>> _tickets = _repo.list(widget.session);

  Future<void> _reload() async {
    setState(() => _tickets = _repo.list(widget.session));
    await _tickets;
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<List<Ticket>>(
      future: _tickets,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) {
          return Center(
            child: FilledButton(
              onPressed: _reload,
              child: const Text('Reintentar'),
            ),
          );
        }
        final tickets = snapshot.data ?? const <Ticket>[];
        return RefreshIndicator(
          onRefresh: _reload,
          child: ListView.separated(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
            itemCount: tickets.isEmpty ? 2 : tickets.length + 1,
            separatorBuilder: (_, __) => const SizedBox(height: 12),
            itemBuilder: (_, index) {
              if (index == 0) {
                return const OperationSectionHeader(
                  title: 'Tickets',
                  subtitle: 'Sigue incidencias, prioridades y respuestas pendientes.',
                );
              }
              if (tickets.isEmpty) return const _EmptyTickets();
              return _TicketCard(
                session: widget.session,
                ticket: tickets[index - 1],
              );
            },
          ),
        );
      },
    );
  }
}

class _EmptyTickets extends StatelessWidget {
  const _EmptyTickets();

  @override
  Widget build(BuildContext context) {
    return const OperationEmptyState(
      icon: Icons.confirmation_number_outlined,
      title: 'No hay tickets recientes',
      detail: 'Las incidencias nuevas aparecerán aquí.',
    );
  }
}

class _TicketCard extends StatelessWidget {
  const _TicketCard({required this.session, required this.ticket});

  final SessionData session;
  final Ticket ticket;

  @override
  Widget build(BuildContext context) {
    final statusColor = _statusColor(ticket.status);
    final priorityColor = _priorityColor(ticket.priority);
    return Card(
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: () => Navigator.of(context).push(
          MaterialPageRoute(
            builder: (_) => ReadOnlyRecordDetailScreen(
              session: session,
              route: '/staff/tickets/${ticket.id}',
              title: 'Ticket #${ticket.id}',
              icon: Icons.confirmation_number_outlined,
              initialRecord: {
                'id': ticket.id,
                'title': ticket.title,
                'status': ticket.status,
                'priority': ticket.priority,
                'client_name': ticket.clientName,
              },
            ),
          ),
        ),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: statusColor.withOpacity(0.13),
                  borderRadius: BorderRadius.circular(13),
                ),
                child: Icon(
                  Icons.confirmation_number_outlined,
                  color: statusColor,
                ),
              ),
              const SizedBox(width: 13),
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
                    const SizedBox(height: 10),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        _TicketPill(
                          label: ticket.statusLabel,
                          color: statusColor,
                        ),
                        _TicketPill(
                          label: ticket.priorityLabel,
                          color: priorityColor,
                        ),
                        if ((ticket.clientName ?? '').isNotEmpty)
                          _TicketPill(
                            label: ticket.clientName!,
                            color: AppColors.accent,
                            icon: Icons.person_outline,
                          ),
                      ],
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              Text(
                '#${ticket.id}',
                style: Theme.of(context).textTheme.labelMedium?.copyWith(
                  color: Theme.of(context).colorScheme.onSurfaceVariant,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Color _statusColor(String status) {
    final value = status.toLowerCase();
    if (value.contains('cerr') || value.contains('resuelt'))
      return AppColors.success;
    if (value.contains('esper') || value.contains('pend'))
      return AppColors.warning;
    if (value.contains('urgent')) return AppColors.danger;
    return AppColors.accent;
  }

  Color _priorityColor(String priority) {
    final value = priority.toLowerCase();
    if (value.contains('alta') || value.contains('high'))
      return AppColors.danger;
    if (value.contains('media') || value.contains('medium'))
      return AppColors.warning;
    return AppColors.success;
  }
}

class _TicketPill extends StatelessWidget {
  const _TicketPill({required this.label, required this.color, this.icon});

  final String label;
  final Color color;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    if (label.trim().isEmpty) return const SizedBox.shrink();
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
      decoration: BoxDecoration(
        color: color.withOpacity(0.12),
        borderRadius: BorderRadius.circular(99),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (icon != null) ...[
            Icon(icon, size: 13, color: color),
            const SizedBox(width: 5),
          ],
          Text(
            label,
            overflow: TextOverflow.ellipsis,
            style: Theme.of(context).textTheme.labelMedium?.copyWith(
              color: color,
              fontWeight: FontWeight.w700,
            ),
          ),
        ],
      ),
    );
  }
}
