import 'dart:async';

import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/presentation/ui_text.dart';
import '../../core/services/tenant_weather_service.dart';
import '../../core/services/cached_collection_store.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/operation_visuals.dart';
import '../../core/widgets/profile_identity.dart';
import '../budgets/budget.dart';
import '../budgets/budgets_repository.dart';
import '../expenses/expenses_tab.dart';
import '../invoices/invoices_tab.dart';
import '../notes/note.dart';
import '../notes/notes_repository.dart';
import '../tasks/task.dart';
import '../tasks/tasks_repository.dart';
import '../tickets/ticket.dart';
import '../tickets/tickets_repository.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({
    super.key,
    required this.session,
    required this.onOpenSection,
    this.isOffline = false,
  });

  final SessionData session;
  final ValueChanged<String> onOpenSection;
  final bool isOffline;

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  final _tasksRepository = const TasksRepository();
  final _notesRepository = const NotesRepository();
  final _budgetsRepository = const BudgetsRepository();
  final _invoicesRepository = const InvoicesRepository();
  final _expensesRepository = const ExpensesRepository();
  final _ticketsRepository = const TicketsRepository();
  final _cache = const CachedCollectionStore();
  bool _hasCachedSnapshot = false;
  late Future<_DashboardData> _data;
  late Future<_TenantPresentation> _tenant;

  @override
  void initState() {
    super.initState();
    _data = _loadCached();
    _tenant = Future.value(_tenantFromSession());
    if (!widget.isOffline) unawaited(_refreshInBackground());
  }

  Future<_DashboardData> _loadCached() async {
    Future<List<T>> cached<T>(String key, T Function(Map<String, dynamic>) decode) async {
      final snapshot = await _cache.readSnapshot(widget.session, key);
      if (snapshot != null) _hasCachedSnapshot = true;
      return (snapshot?.items ?? const <Map<String, dynamic>>[]).map(decode).toList(growable: false);
    }
    final results = await Future.wait<Object>([
      widget.session.can('tasks', 'read') ? cached('tasks', Task.fromJson) : Future.value(<Task>[]),
      widget.session.can('notes', 'read') ? cached('notes', Note.fromJson) : Future.value(<Note>[]),
      widget.session.can('proposals', 'read') ? cached('budgets', Budget.fromJson) : Future.value(<Budget>[]),
      widget.session.can('tickets', 'read') ? cached('tickets', Ticket.fromJson) : Future.value(<Ticket>[]),
      widget.session.can('calendar', 'read') ? cached('dashboard_calendar', (row) => row) : Future.value(<Map<String, dynamic>>[]),
      widget.session.can('invoices', 'read') ? cached('invoices', FiscalInvoice.fromJson) : Future.value(<FiscalInvoice>[]),
      widget.session.can('expenses', 'read') ? cached('expenses', Expense.fromJson) : Future.value(<Expense>[]),
    ]);
    return _DashboardData(
      tasks: results[0] as List<Task>,
      notes: results[1] as List<Note>,
      budgets: results[2] as List<Budget>,
      tickets: results[3] as List<Ticket>,
      calendar: results[4] as List<Map<String, dynamic>>,
      invoices: results[5] as List<FiscalInvoice>,
      expenses: results[6] as List<Expense>,
    );
  }

  Future<void> _refreshInBackground() async {
    try {
      final fresh = await _load();
      if (mounted) setState(() {
        _hasCachedSnapshot = true;
        _data = Future.value(fresh);
      });
    } catch (_) {
      // La instantánea local permanece visible mientras se recupera la red.
    }
  }

  _TenantPresentation _tenantFromSession() => _TenantPresentation(
    name: widget.session.tenantName?.trim().isNotEmpty == true
        ? widget.session.tenantName!.trim()
        : CrmApi.extractTenant(widget.session.crmUrl),
    city: '',
    logoUrl: widget.session.tenantLogoUrl,
  );

  Future<_DashboardData> _load() async {
    final results = await Future.wait<Object?>([
      widget.session.can('tasks', 'read')
          ? _loadWithOfflineFallback(
              () => _tasksRepository.list(widget.session),
              const <Task>[],
            )
          : Future.value(const <Task>[]),
      widget.session.can('notes', 'read')
          ? _loadWithOfflineFallback(
              () => _notesRepository.list(widget.session),
              const <Note>[],
            )
          : Future.value(const <Note>[]),
      widget.session.can('proposals', 'read')
          ? _loadWithOfflineFallback(
              () => _budgetsRepository.list(widget.session),
              const <Budget>[],
            )
          : Future.value(const <Budget>[]),
      widget.session.can('tickets', 'read')
          ? _loadWithOfflineFallback(
              () => _ticketsRepository.list(widget.session),
              const <Ticket>[],
            )
          : Future.value(const <Ticket>[]),
      widget.session.can('calendar', 'read')
          ? _loadWithOfflineFallback(
              _loadCalendar,
              const <Map<String, dynamic>>[],
            )
          : Future.value(const <Map<String, dynamic>>[]),
      widget.session.can('invoices', 'read')
          ? _loadWithOfflineFallback(
              () => _invoicesRepository.list(widget.session),
              const <FiscalInvoice>[],
            )
          : Future.value(const <FiscalInvoice>[]),
      widget.session.can('expenses', 'read')
          ? _loadWithOfflineFallback(
              () => _expensesRepository.list(widget.session),
              const <Expense>[],
            )
          : Future.value(const <Expense>[]),
    ]);
    return _DashboardData(
      tasks: results[0]! as List<Task>,
      notes: results[1]! as List<Note>,
      budgets: results[2]! as List<Budget>,
      tickets: results[3]! as List<Ticket>,
      calendar: results[4]! as List<Map<String, dynamic>>,
      invoices: results[5]! as List<FiscalInvoice>,
      expenses: results[6]! as List<Expense>,
    );
  }

  Future<T> _loadWithOfflineFallback<T>(
    Future<T> Function() load,
    T fallback,
  ) async {
    try {
      return await load();
    } on CrmApiException catch (error) {
      if (error.isTransient) return fallback;
      rethrow;
    }
  }

  Future<List<Map<String, dynamic>>> _loadCalendar() async {
    try {
      final payload = await CrmApi.requestJson(
        widget.session,
        route: '/staff/calendar?range=today_7d',
        method: 'GET',
      );
      final items = payload['items'];
      final rows = items is List
          ? items.whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList(growable: false)
          : const <Map<String, dynamic>>[];
      await _cache.write(widget.session, 'dashboard_calendar', rows);
      return rows;
    } on CrmApiException catch (error) {
      if (!error.isTransient) rethrow;
      return _cache.read(widget.session, 'dashboard_calendar');
    }
  }

  Future<void> _reload() async {
    setState(() {
      _data = _load();
      _tenant = Future.value(_tenantFromSession());
    });
    await _data;
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<_DashboardData>(
    future: _data,
    builder: (context, snapshot) {
      if (snapshot.connectionState == ConnectionState.waiting) {
        return const Center(child: CircularProgressIndicator());
      }
      if (snapshot.hasError) {
        return Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(
                  Icons.cloud_off_outlined,
                  size: 44,
                  color: AppColors.warning,
                ),
                const SizedBox(height: 12),
                Text(snapshot.error.toString(), textAlign: TextAlign.center),
                const SizedBox(height: 16),
                FilledButton(
                  onPressed: _reload,
                  child: const Text('Reintentar'),
                ),
              ],
            ),
          ),
        );
      }

      final data = snapshot.data ?? const _DashboardData();
      final focusText = data.overdueTasks > 0
          ? '${data.overdueTasks} tareas vencidas requieren atención.'
          : data.pendingTasks > 0
          ? '${data.pendingTasks} tareas pendientes para hoy.'
          : data.todayEvents > 0
          ? '${data.todayEvents} citas previstas para hoy.'
          : 'Todo al día. Buen momento para avanzar.';
      return RefreshIndicator(
        onRefresh: _reload,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.fromLTRB(
            16,
            16,
            16,
            36 + MediaQuery.viewPaddingOf(context).bottom,
          ),
          children: [
            if (widget.isOffline && !_hasCachedSnapshot)
              const Padding(
                padding: EdgeInsets.only(bottom: 12),
                child: Text('Sin conexión y sin datos guardados para esta cuenta. Conéctate una vez para preparar el inicio.'),
              ),
            OperationAnimatedEntry(
              child: _ProductivityHero(
                name: widget.session.displayName,
                tenant: _tenant,
                focusText: focusText,
              ),
            ),
            const SizedBox(height: 20),
            Text('Tu foco de hoy', style: _overlineStyle(context)),
            const SizedBox(height: 10),
            _MetricsGrid(
              data: data,
              session: widget.session,
              onOpenSection: widget.onOpenSection,
            ),
            if (widget.session.can('tasks', 'read')) ...[
              const SizedBox(height: 18),
              _OperationalLoadCard(data: data),
            ],
            if (data.priorityItems.isNotEmpty) ...[
              const SizedBox(height: 22),
              Text('Necesita tu atención', style: _overlineStyle(context)),
              const SizedBox(height: 10),
              _PriorityQueue(
                items: data.priorityItems,
                onOpenSection: widget.onOpenSection,
              ),
            ],
            if (widget.session.can('proposals', 'read') ||
                widget.session.can('invoices', 'read') ||
                widget.session.can('expenses', 'read')) ...[
              const SizedBox(height: 18),
              _FinanceSnapshotCard(
                data: data,
                onOpenSection: widget.onOpenSection,
              ),
            ],
            if (widget.session.can('tasks', 'read')) ...[
              const SizedBox(height: 24),
              _TaskProgress(
                data: data,
                onOpenTasks: () => widget.onOpenSection('tasks'),
              ),
            ],
            const SizedBox(height: 24),
            Text('Acciones rápidas', style: _overlineStyle(context)),
            const SizedBox(height: 10),
            _QuickActions(
              session: widget.session,
              onOpenSection: widget.onOpenSection,
            ),
          ],
        ),
      );
    },
  );

  TextStyle _overlineStyle(BuildContext context) =>
      Theme.of(context).textTheme.titleMedium!.copyWith(
        color: Theme.of(context).colorScheme.onSurface,
        fontSize: 20,
        height: 1.2,
        fontWeight: FontWeight.w700,
        letterSpacing: 0,
      );
}

class _DashboardData {
  const _DashboardData({
    this.tasks = const [],
    this.notes = const [],
    this.budgets = const [],
    this.tickets = const [],
    this.calendar = const [],
    this.invoices = const [],
    this.expenses = const [],
  });

  final List<Task> tasks;
  final List<Note> notes;
  final List<Budget> budgets;
  final List<Ticket> tickets;
  final List<Map<String, dynamic>> calendar;
  final List<FiscalInvoice> invoices;
  final List<Expense> expenses;

  int get pendingTasks => tasks.where((task) => !task.isDone).length;
  int get completedTasks => tasks.where((task) => task.isDone).length;
  int get overdueTasks {
    final today = DateUtils.dateOnly(DateTime.now());
    return tasks.where((task) {
      final due = task.dueAt == null ? null : DateUtils.dateOnly(task.dueAt!);
      return !task.isDone && due != null && due.isBefore(today);
    }).length;
  }

  double get completion => tasks.isEmpty ? 0 : completedTasks / tasks.length;
  int get draftBudgets =>
      budgets.where((budget) => budget.status.toLowerCase() == 'draft').length;
  double get budgetTotal =>
      budgets.fold(0, (total, budget) => total + budget.total);
  double get invoiceTotal =>
      invoices.fold(0, (total, invoice) => total + invoice.total);
  double get expenseTotal =>
      expenses.fold(0, (total, expense) => total + expense.amount);
  int get openTickets => tickets.where((ticket) {
    final status = ticket.status.toLowerCase();
    return !status.contains('cerr') && !status.contains('resuelt');
  }).length;
  int get todayEvents => calendar.where((item) {
    final raw = '${item['start_at'] ?? ''}';
    final date = DateTime.tryParse(raw);
    return date != null && DateUtils.isSameDay(date, DateTime.now());
  }).length;

  List<_PriorityItem> get priorityItems {
    final items = <_PriorityItem>[];
    for (final task in tasks.where(
      (task) => !task.isDone && task.dueAt != null,
    )) {
      final due = DateUtils.dateOnly(task.dueAt!);
      final today = DateUtils.dateOnly(DateTime.now());
      if (due.isBefore(today)) {
        items.add(
          _PriorityItem(
            title: task.title,
            detail: 'Tarea vencida',
            resource: 'tasks',
            icon: Icons.warning_amber_rounded,
            color: AppColors.danger,
          ),
        );
      }
    }
    for (final event in calendar.where((event) {
      final date = DateTime.tryParse('${event['start_at'] ?? ''}');
      return date != null && DateUtils.isSameDay(date, DateTime.now());
    })) {
      items.add(
        _PriorityItem(
          title: '${event['title'] ?? 'Evento de agenda'}',
          detail: 'Hoy · ${UiText.value('start_at', event['start_at'])}',
          resource: 'calendar',
          icon: Icons.calendar_today_outlined,
          color: AppColors.accent,
        ),
      );
    }
    for (final ticket in tickets.where((ticket) {
      final status = ticket.status.toLowerCase();
      return !status.contains('cerr') && !status.contains('resuelt');
    })) {
      items.add(
        _PriorityItem(
          title: ticket.title,
          detail:
              "Ticket ${ticket.priority.isEmpty ? 'abierto' : ticket.priority}",
          resource: 'tickets',
          icon: Icons.confirmation_number_outlined,
          color: AppColors.warning,
        ),
      );
    }
    return items.take(6).toList(growable: false);
  }
}

class _PriorityItem {
  const _PriorityItem({
    required this.title,
    required this.detail,
    required this.resource,
    required this.icon,
    required this.color,
  });

  final String title;
  final String detail;
  final String resource;
  final IconData icon;
  final Color color;
}

class _TenantPresentation {
  const _TenantPresentation({
    required this.name,
    required this.city,
    this.logoUrl,
  });

  final String name;
  final String city;
  final String? logoUrl;
}

class _ProductivityHero extends StatelessWidget {
  const _ProductivityHero({
    required this.name,
    required this.tenant,
    required this.focusText,
  });

  final String? name;
  final Future<_TenantPresentation> tenant;
  final String focusText;

  @override
  Widget build(BuildContext context) => FutureBuilder<_TenantPresentation>(
    future: tenant,
    builder: (context, snapshot) {
      final tenantData = snapshot.data ??
          const _TenantPresentation(name: 'NEXGestión', city: '');
      final hour = DateTime.now().hour;
      final greeting = hour < 12
          ? 'Buenos días'
          : hour < 20
          ? 'Buenas tardes'
          : 'Buenas noches';
      final displayName = name?.trim() ?? '';
      final theme = Theme.of(context);
      final colorScheme = theme.colorScheme;
      final heroSurface = Color.alphaBlend(
        colorScheme.primary.withOpacity(
          theme.brightness == Brightness.dark ? .08 : .018,
        ),
        colorScheme.surface,
      );
      return Container(
        padding: const EdgeInsets.fromLTRB(18, 15, 18, 15),
        decoration: BoxDecoration(
          color: heroSurface,
          borderRadius: BorderRadius.circular(22),
          border: Border.all(color: colorScheme.outlineVariant),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                TenantLogo(
                  name: tenantData.name,
                  imageUrl: tenantData.logoUrl,
                  size: 40,
                ),
                const SizedBox(width: 11),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        tenantData.name.isEmpty ? 'NEXGestión' : tenantData.name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context).textTheme.titleMedium?.copyWith(
                          color: colorScheme.onSurface,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        'Espacio operativo',
                        style: Theme.of(context).textTheme.bodySmall?.copyWith(
                          color: colorScheme.onSurfaceVariant,
                        ),
                      ),
                    ],
                  ),
                ),
                _TenantWeather(city: tenantData.city),
              ],
            ),
            const SizedBox(height: 12),
            Text(
              displayName.isEmpty ? greeting : '$greeting, $displayName',
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: Theme.of(context).textTheme.headlineSmall?.copyWith(
                color: colorScheme.onSurface,
                fontSize: 28,
                height: 1.12,
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 5),
            Text(
              focusText,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                color: colorScheme.onSurfaceVariant,
                fontSize: 15,
                height: 1.3,
              ),
            ),
            if (tenantData.city.isNotEmpty) ...[
              const SizedBox(height: 12),
              Row(
                children: [
                  Icon(
                    Icons.location_on_outlined,
                    size: 17,
                    color: colorScheme.primary,
                  ),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(
                      tenantData.city,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                        color: colorScheme.onSurfaceVariant,
                      ),
                    ),
                  ),
                ],
              ),
            ],
          ],
        ),
      );
    },
  );
}

class _TenantWeather extends StatelessWidget {
  const _TenantWeather({required this.city});

  final String city;

  @override
  Widget build(BuildContext context) {
    if (city.isEmpty) return const SizedBox.shrink();
    return FutureBuilder<TenantWeather?>(
      future: TenantWeatherService().loadForCity(city),
      builder: (context, snapshot) {
        final weather = snapshot.data;
        if (weather == null) return const SizedBox.shrink();
        return Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(
              _weatherIcon(weather.weatherCode),
              color: Theme.of(context).colorScheme.primary,
            ),
            const SizedBox(width: 5),
            Text(
              '${weather.temperature.round()}°',
              style: Theme.of(context).textTheme.titleMedium?.copyWith(
                color: Theme.of(context).colorScheme.onSurface,
                fontWeight: FontWeight.w700,
              ),
            ),
          ],
        );
      },
    );
  }
}

IconData _weatherIcon(int code) {
  if (code <= 1) return Icons.wb_sunny_outlined;
  if (code <= 3) return Icons.cloud_queue_outlined;
  if (code >= 95) return Icons.thunderstorm_outlined;
  if (code >= 51) return Icons.grain_outlined;
  return Icons.cloud_outlined;
}

class _MetricsGrid extends StatelessWidget {
  const _MetricsGrid({
    required this.data,
    required this.session,
    required this.onOpenSection,
  });

  final _DashboardData data;
  final SessionData session;
  final ValueChanged<String> onOpenSection;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, constraints) {
      final width = (constraints.maxWidth - 12) / 2;
      final secondaryMetrics = <_DashboardMetric>[
        if (session.can('notes', 'read'))
          _DashboardMetric(
            label: 'Notas',
            value: data.notes.length.toString(),
            detail: data.notes.length == 1 ? '1 registrada' : 'Registradas',
            icon: Icons.sticky_note_2_outlined,
            color: AppColors.accent,
            resource: 'notes',
          ),
        if (session.can('proposals', 'read'))
          _DashboardMetric(
            label: 'Borradores',
            value: data.draftBudgets.toString(),
            detail: 'Pendientes de envío',
            icon: Icons.request_quote_outlined,
            color: AppColors.accent,
            resource: 'proposals',
          ),
        if (session.can('tickets', 'read'))
          _DashboardMetric(
            label: 'Tickets abiertos',
            value: data.openTickets.toString(),
            detail: data.openTickets > 0 ? 'Sin resolver' : 'Sin incidencias',
            icon: Icons.confirmation_number_outlined,
            color: data.openTickets > 0
                ? AppColors.warning
                : AppColors.success,
            resource: 'tickets',
          ),
        if (session.can('calendar', 'read'))
          _DashboardMetric(
            label: 'Citas hoy',
            value: data.todayEvents.toString(),
            detail: 'Próximos 7 días',
            icon: Icons.calendar_today_outlined,
            color: AppColors.accent,
            resource: 'calendar',
          ),
      ];
      final primaryMetrics = <Widget>[
        if (session.can('tasks', 'read'))
          OperationKpiCard(
            width: width,
            compact: true,
            label: 'Pendientes',
            value: data.pendingTasks.toString(),
            icon: Icons.task_alt_outlined,
            color: AppColors.accent,
            onTap: () => onOpenSection('tasks'),
            detail: '${data.completedTasks} hechas · ${data.tasks.length} total',
            progress: data.tasks.isEmpty
                ? 0
                : data.completedTasks / data.tasks.length,
          ),
        if (session.can('tasks', 'read'))
          OperationKpiCard(
            width: width,
            compact: true,
            label: 'Vencidas',
            value: data.overdueTasks.toString(),
            icon: Icons.warning_amber_rounded,
            color: data.overdueTasks > 0 ? AppColors.danger : AppColors.success,
            onTap: () => onOpenSection('tasks'),
            detail: data.overdueTasks > 0
                ? 'Requieren atención'
                : 'Todo al día',
            progress: data.tasks.isEmpty
                ? 0
                : data.overdueTasks / data.tasks.length,
          ),
      ];
      return Column(
        children: [
          Wrap(spacing: 12, runSpacing: 12, children: primaryMetrics),
          if (secondaryMetrics.isNotEmpty) ...[
            const SizedBox(height: 12),
            Card(
              clipBehavior: Clip.antiAlias,
              child: Column(
                children: [
                  for (var index = 0; index < secondaryMetrics.length; index++)
                    _CompactMetricRow(
                      metric: secondaryMetrics[index],
                      onTap: () =>
                          onOpenSection(secondaryMetrics[index].resource),
                      showDivider: index < secondaryMetrics.length - 1,
                    ),
                ],
              ),
            ),
          ],
        ],
      );
    },
  );
}

class _DashboardMetric {
  const _DashboardMetric({
    required this.label,
    required this.value,
    required this.detail,
    required this.icon,
    required this.color,
    required this.resource,
  });

  final String label;
  final String value;
  final String detail;
  final IconData icon;
  final Color color;
  final String resource;
}

class _CompactMetricRow extends StatelessWidget {
  const _CompactMetricRow({
    required this.metric,
    required this.onTap,
    required this.showDivider,
  });

  final _DashboardMetric metric;
  final VoidCallback onTap;
  final bool showDivider;

  @override
  Widget build(BuildContext context) {
    final colors = Theme.of(context).colorScheme;
    return Semantics(
      button: true,
      label: '${metric.label}: ${metric.value}. ${metric.detail}',
      child: InkWell(
        onTap: onTap,
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
              child: Row(
                children: [
                  Container(
                    width: 36,
                    height: 36,
                    decoration: BoxDecoration(
                      color: metric.color.withOpacity(.13),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Icon(metric.icon, color: metric.color, size: 20),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          metric.label,
                          style: Theme.of(context).textTheme.labelLarge?.copyWith(
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          metric.detail,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: Theme.of(context).textTheme.bodySmall?.copyWith(
                            color: colors.onSurfaceVariant,
                          ),
                        ),
                      ],
                    ),
                  ),
                  Text(
                    metric.value,
                    style: Theme.of(context).textTheme.titleLarge?.copyWith(
                      color: metric.color,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                  const SizedBox(width: 8),
                  Icon(
                    Icons.arrow_forward_rounded,
                    size: 18,
                    color: colors.onSurfaceVariant,
                  ),
                ],
              ),
            ),
            if (showDivider)
              Divider(
                height: 1,
                indent: 62,
                endIndent: 14,
                color: colors.outlineVariant,
              ),
          ],
        ),
      ),
    );
  }
}

class _OperationalLoadCard extends StatelessWidget {
  const _OperationalLoadCard({required this.data});

  final _DashboardData data;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.fromLTRB(18, 18, 18, 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 36,
                height: 36,
                decoration: BoxDecoration(
                  color: AppColors.accent.withOpacity(0.13),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: const Icon(
                  Icons.insights_outlined,
                  color: AppColors.accent,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  'Carga de trabajo',
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              Text(
                '${data.tasks.length} visibles',
                style: Theme.of(context).textTheme.bodySmall?.copyWith(
                  color: Theme.of(context).colorScheme.onSurfaceVariant,
                ),
              ),
            ],
          ),
          const SizedBox(height: 16),
          OperationBarChart(
            data: [
              OperationChartDatum(
                label: 'Pend.',
                value: data.pendingTasks,
                color: AppColors.accent,
              ),
              OperationChartDatum(
                label: 'Hechas',
                value: data.completedTasks,
                color: AppColors.success,
              ),
              OperationChartDatum(
                label: 'Venc.',
                value: data.overdueTasks,
                color: data.overdueTasks > 0
                    ? AppColors.danger
                    : AppColors.success,
              ),
            ],
            semanticLabel:
                'Carga de trabajo: ${data.pendingTasks} pendientes, ${data.completedTasks} completadas y ${data.overdueTasks} vencidas.',
          ),
          Text(
            data.overdueTasks > 0
                ? 'Conviene empezar por las tareas vencidas.'
                : 'No hay tareas vencidas en la vista actual.',
            style: Theme.of(context).textTheme.bodySmall?.copyWith(
              color: data.overdueTasks > 0
                  ? AppColors.danger
                  : Theme.of(context).colorScheme.onSurfaceVariant,
              fontWeight: FontWeight.w600,
            ),
          ),
        ],
      ),
    ),
  );
}

class _FinanceSnapshotCard extends StatelessWidget {
  const _FinanceSnapshotCard({required this.data, required this.onOpenSection});

  final _DashboardData data;
  final ValueChanged<String> onOpenSection;

  @override
  Widget build(BuildContext context) {
    final metrics = <({
      String label,
      String resource,
      IconData icon,
      Color color,
      double value,
    })>[
      if (data.budgets.isNotEmpty)
        (
          label: 'Presupuestos',
          resource: 'proposals',
          icon: Icons.request_quote_outlined,
          color: AppColors.accent,
          value: data.budgetTotal,
        ),
      if (data.invoices.isNotEmpty)
        (
          label: 'Facturación',
          resource: 'invoices',
          icon: Icons.receipt_long_outlined,
          color: AppColors.success,
          value: data.invoiceTotal,
        ),
      if (data.expenses.isNotEmpty)
        (
          label: 'Gastos',
          resource: 'expenses',
          icon: Icons.account_balance_wallet_outlined,
          color: AppColors.danger,
          value: data.expenseTotal,
        ),
    ];
    final maxValue = metrics.fold<double>(
      1,
      (max, metric) => metric.value > max ? metric.value : max,
    );
    final balance = data.invoiceTotal - data.expenseTotal;

    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(18, 18, 18, 16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    'Pulso financiero',
                    style: Theme.of(context).textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
                if (data.invoices.isNotEmpty && data.expenses.isNotEmpty)
                  Text(
                    'Balance ${_dashboardMoney(balance)}',
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(
                      color: balance < 0 ? AppColors.danger : AppColors.success,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
              ],
            ),
            const SizedBox(height: 14),
            for (final metric in metrics) ...[
              _FinanceMetricLine(
                label: metric.label,
                value: metric.value,
                maxValue: maxValue,
                icon: metric.icon,
                color: metric.color,
                onTap: () => onOpenSection(metric.resource),
              ),
              if (metric != metrics.last) const SizedBox(height: 14),
            ],
            if (metrics.isEmpty)
              Text(
                'No hay movimientos financieros disponibles para este perfil.',
                style: Theme.of(context).textTheme.bodySmall?.copyWith(
                  color: Theme.of(context).colorScheme.onSurfaceVariant,
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _FinanceMetricLine extends StatelessWidget {
  const _FinanceMetricLine({
    required this.label,
    required this.value,
    required this.maxValue,
    required this.icon,
    required this.color,
    required this.onTap,
  });

  final String label;
  final double value;
  final double maxValue;
  final IconData icon;
  final Color color;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Semantics(
    button: true,
    label: '$label: ${_dashboardMoney(value)}',
    child: InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(14),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 4),
        child: Column(
          children: [
            Row(
              children: [
                Icon(icon, size: 19, color: color),
                const SizedBox(width: 9),
                Expanded(
                  child: Text(
                    label,
                    style: Theme.of(context).textTheme.labelLarge?.copyWith(
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                Text(
                  _dashboardMoney(value),
                  style: Theme.of(context).textTheme.labelLarge?.copyWith(
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 7),
            ClipRRect(
              borderRadius: BorderRadius.circular(99),
              child: LinearProgressIndicator(
                value: maxValue == 0 ? 0 : value / maxValue,
                minHeight: 8,
                color: color,
                backgroundColor: color.withOpacity(0.10),
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

class _PriorityQueue extends StatelessWidget {
  const _PriorityQueue({required this.items, required this.onOpenSection});

  final List<_PriorityItem> items;
  final ValueChanged<String> onOpenSection;

  @override
  Widget build(BuildContext context) => Card(
    child: Column(
      children: [
        for (var index = 0; index < items.length; index++) ...[
          ListTile(
            leading: Container(
              width: 38,
              height: 38,
              decoration: BoxDecoration(
                color: items[index].color.withOpacity(0.13),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Icon(items[index].icon, color: items[index].color),
            ),
            title: Text(
              items[index].title,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(fontWeight: FontWeight.w700),
            ),
            subtitle: Text(
              items[index].detail,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => onOpenSection(items[index].resource),
          ),
          if (index < items.length - 1) const Divider(height: 1),
        ],
      ],
    ),
  );
}

class _TaskProgress extends StatelessWidget {
  const _TaskProgress({required this.data, required this.onOpenTasks});

  final _DashboardData data;
  final VoidCallback onOpenTasks;

  @override
  Widget build(BuildContext context) => Card(
    child: InkWell(
      onTap: onOpenTasks,
      borderRadius: BorderRadius.circular(20),
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                const Icon(Icons.insights_outlined, color: AppColors.accent),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    'Ritmo de tareas',
                    style: Theme.of(context).textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
                Text('${(data.completion * 100).round()}%'),
              ],
            ),
            const SizedBox(height: 14),
            ClipRRect(
              borderRadius: BorderRadius.circular(99),
              child: LinearProgressIndicator(
                value: data.completion,
                minHeight: 9,
                backgroundColor: Theme.of(context).colorScheme.outlineVariant,
                color: AppColors.success,
              ),
            ),
            const SizedBox(height: 10),
            Text(
              '${data.completedTasks} completadas de ${data.tasks.length} tareas visibles',
              style: Theme.of(context).textTheme.bodySmall?.copyWith(
                color: Theme.of(context).colorScheme.onSurfaceVariant,
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

class _QuickActions extends StatelessWidget {
  const _QuickActions({required this.session, required this.onOpenSection});

  final SessionData session;
  final ValueChanged<String> onOpenSection;

  @override
  Widget build(BuildContext context) {
    final actions = <({
      String label,
      String detail,
      String resource,
      IconData icon,
      Color color,
    })>[
      if (session.can('tasks', 'read'))
        (
          label: 'Tareas',
          detail: 'Revisa tu carga pendiente',
          resource: 'tasks',
          icon: Icons.task_alt_outlined,
          color: AppColors.accent,
        ),
      if (session.can('notes', 'read'))
        (
          label: 'Notas',
          detail: 'Captura una idea o seguimiento',
          resource: 'notes',
          icon: Icons.sticky_note_2_outlined,
          color: AppColors.warning,
        ),
      if (session.can('chat', 'read'))
        (
          label: 'Chat',
          detail: 'Continúa tus conversaciones',
          resource: 'chat',
          icon: Icons.forum_outlined,
          color: AppColors.success,
        ),
      if (session.can('calendar', 'read'))
        (
          label: 'Agenda',
          detail: 'Consulta tus próximas citas',
          resource: 'calendar',
          icon: Icons.calendar_month_outlined,
          color: AppColors.primary,
        ),
    ];
    return LayoutBuilder(
      builder: (context, constraints) {
        final width = (constraints.maxWidth - 10) / 2;
        return Wrap(
          spacing: 10,
          runSpacing: 10,
          children: actions
              .map(
                (action) => OperationActionCard(
                  width: width,
                  label: action.label,
                  detail: action.detail,
                  icon: action.icon,
                  color: action.color,
                  onTap: () => onOpenSection(action.resource),
                ),
              )
              .toList(growable: false),
        );
      },
    );
  }
}

String _dashboardMoney(double amount) =>
    '${amount.toStringAsFixed(2).replaceAll('.', ',')} EUR';
