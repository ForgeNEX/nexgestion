import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/cached_collection_store.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/operation_visuals.dart';
import 'calendar_create_sheet.dart';
import '../records/read_only_detail_screens.dart';

class CalendarTab extends StatefulWidget {
  const CalendarTab({
    super.key,
    required this.session,
    required this.canCreate,
  });

  final SessionData session;
  final bool canCreate;

  @override
  State<CalendarTab> createState() => _CalendarTabState();
}

class _CalendarTabState extends State<CalendarTab> {
  final _cache = const CachedCollectionStore();
  late Future<List<dynamic>> _items = _load();

  Future<List<dynamic>> _load() async {
    try {
      final payload = await CrmApi.requestJson(widget.session, route: '/staff/calendar?range=today_7d', method: 'GET');
      final raw = payload['items'] ?? payload['data'];
      final items = raw is List
          ? raw.whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList(growable: false)
          : const <Map<String, dynamic>>[];
      await _cache.write(widget.session, 'dashboard_calendar', items);
      return items;
    } on CrmApiException catch (error) {
      if (!error.isTransient) rethrow;
      return _cache.read(widget.session, 'dashboard_calendar');
    }
  }

  Future<void> _reload() async {
    setState(() => _items = _load());
    await _items;
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<List<dynamic>>(
    future: _items,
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
      final items = snapshot.data ?? const <dynamic>[];
      return Stack(
        children: [
          RefreshIndicator(
            onRefresh: _reload,
            child: ListView.builder(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
              itemCount: items.isEmpty ? 2 : items.length + 1,
              itemBuilder: (_, index) {
                if (index == 0) {
                  return const Padding(
                    padding: EdgeInsets.only(bottom: 10),
                    child: OperationSectionHeader(
                      title: 'Agenda',
                      subtitle: 'Consulta las próximas citas y compromisos.',
                    ),
                  );
                }
                if (items.isEmpty) {
                  return const OperationEmptyState(
                    icon: Icons.calendar_month_outlined,
                    title: 'No hay eventos próximos',
                    detail: 'Crea una cita para verla aparecer en tu agenda.',
                  );
                }
                final item = Map<String, dynamic>.from(items[index - 1] as Map);
                final rawId = '${item['id'] ?? ''}';
                final parts = rawId.split(':');
                final id = parts.length == 2 ? int.tryParse(parts[1]) ?? 0 : 0;
                final type = parts.length == 2 ? parts[0] : '';
                return Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: _CalendarEventCard(
                    item: item,
                    eventId: id,
                    onTap: id <= 0
                        ? null
                        : () => Navigator.of(context).push(
                            MaterialPageRoute(
                              builder: (_) => ReadOnlyRecordDetailScreen(
                                session: widget.session,
                                route: '/staff/calendar/$type/$id',
                                title: type == 'task' ? 'Tarea' : 'Evento',
                                icon: type == 'task'
                                    ? Icons.task_alt_outlined
                                    : Icons.calendar_month_outlined,
                                initialRecord: item,
                              ),
                            ),
                          ),
                  ),
                );
              },
            ),
          ),
          if (widget.canCreate)
            Positioned(
              right: 16,
              bottom: 16,
              child: FloatingActionButton.extended(
                onPressed: () async {
                  final created = await showModalBottomSheet<bool>(
                    context: context,
                    isScrollControlled: true,
                    showDragHandle: true,
                    builder: (_) =>
                        CalendarCreateSheet(session: widget.session),
                  );
                  if (created == true && mounted) _reload();
                },
                icon: const Icon(Icons.add),
                label: const Text('Evento'),
              ),
            ),
        ],
      );
    },
  );
}

class _CalendarEventCard extends StatelessWidget {
  const _CalendarEventCard({
    required this.item,
    required this.eventId,
    required this.onTap,
  });

  final Map<String, dynamic> item;
  final int eventId;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final type = '${item['type'] ?? item['event_type'] ?? 'event'}';
    final tone = _calendarTypeTone(type);
    final start = DateTime.tryParse('${item['start_at'] ?? item['start'] ?? ''}');
    final urgency = _calendarUrgency(start);
    final scheme = Theme.of(context).colorScheme;

    return Card(
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(20),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 46,
                height: 46,
                decoration: BoxDecoration(
                  color: tone.color.withOpacity(0.14),
                  borderRadius: BorderRadius.circular(14),
                ),
                child: Icon(tone.icon, color: tone.color),
              ),
              const SizedBox(width: 13),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Wrap(
                      spacing: 7,
                      runSpacing: 7,
                      children: [
                        _CalendarPill(label: tone.label, color: tone.color),
                        _CalendarPill(label: urgency.label, color: urgency.color),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Text(
                      '${item['title'] ?? item['name'] ?? 'Evento'}',
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: Theme.of(context).textTheme.titleMedium?.copyWith(
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    const SizedBox(height: 6),
                    Row(
                      children: [
                        Icon(Icons.schedule_outlined, size: 17, color: scheme.onSurfaceVariant),
                        const SizedBox(width: 6),
                        Expanded(
                          child: Text(
                            _formatCalendarDate(start),
                            style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                              color: scheme.onSurfaceVariant,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
              if (eventId > 0)
                Padding(
                  padding: const EdgeInsets.only(top: 18),
                  child: Icon(Icons.chevron_right, color: tone.color),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _CalendarPill extends StatelessWidget {
  const _CalendarPill({required this.label, required this.color});

  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
    decoration: BoxDecoration(
      color: color.withOpacity(0.14),
      borderRadius: BorderRadius.circular(99),
    ),
    child: Text(
      label,
      style: Theme.of(context).textTheme.labelSmall?.copyWith(
        color: color,
        fontWeight: FontWeight.w800,
      ),
    ),
  );
}

({String label, IconData icon, Color color}) _calendarTypeTone(String value) {
  final type = value.trim().toLowerCase();
  if (type == 'task' || type == 'tarea') {
    return (label: 'Tarea', icon: Icons.task_alt_outlined, color: AppColors.success);
  }
  if (type == 'meeting' || type == 'reunion' || type == 'reunión') {
    return (label: 'Reunión', icon: Icons.groups_outlined, color: AppColors.warning);
  }
  if (type == 'call' || type == 'llamada') {
    return (label: 'Llamada', icon: Icons.call_outlined, color: AppColors.accent);
  }
  if (type == 'booking' || type == 'cita' || type == 'appointment') {
    return (label: 'Cita', icon: Icons.event_available_outlined, color: const Color(0xFFBF9DE8));
  }
  return (label: 'Evento', icon: Icons.calendar_month_outlined, color: AppColors.accent);
}

({String label, Color color}) _calendarUrgency(DateTime? start) {
  if (start == null) return (label: 'Sin fecha', color: AppColors.danger);
  final today = DateUtils.dateOnly(DateTime.now());
  final day = DateUtils.dateOnly(start);
  if (day.isBefore(today)) return (label: 'Vencido', color: AppColors.danger);
  if (day == today) return (label: 'Hoy', color: AppColors.warning);
  if (day.difference(today).inDays == 1) {
    return (label: 'Mañana', color: AppColors.accent);
  }
  if (day.difference(today).inDays <= 3) {
    return (label: 'Próximamente', color: AppColors.accent);
  }
  return (label: 'Programado', color: AppColors.success);
}

String _formatCalendarDate(DateTime? value) {
  if (value == null) return 'Fecha no disponible';
  final today = DateUtils.dateOnly(DateTime.now());
  final day = DateUtils.dateOnly(value);
  final time = '${value.hour.toString().padLeft(2, '0')}:${value.minute.toString().padLeft(2, '0')}';
  if (day == today) return 'Hoy · $time';
  if (day == today.add(const Duration(days: 1))) return 'Mañana · $time';
  return '${value.day.toString().padLeft(2, '0')}/${value.month.toString().padLeft(2, '0')} · $time';
}
