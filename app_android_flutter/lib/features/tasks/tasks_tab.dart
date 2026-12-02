import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../core/models/session_data.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/cached_data_notice.dart';
import '../../core/widgets/operation_visuals.dart';
import 'task.dart';
import 'task_create_sheet.dart';
import 'task_detail_screen.dart';
import 'tasks_repository.dart';

class TasksTab extends StatefulWidget {
  const TasksTab({
    super.key,
    required this.session,
    required this.canCreate,
    required this.canComplete,
  });

  final SessionData session;
  final bool canCreate;
  final bool canComplete;

  @override
  State<TasksTab> createState() => _TasksTabState();
}

class _TasksTabState extends State<TasksTab> {
  final _repository = const TasksRepository();
  late Future<TaskWorkspace> _workspace;
  _TaskFilter _filter = _TaskFilter.pending;
  _TaskSort _sort = _TaskSort.dueDate;
  _TaskView _view = _TaskView.list;
  final Set<int> _completingTaskIds = <int>{};

  @override
  void initState() {
    super.initState();
    _workspace = _repository.workspace(widget.session);
    _restoreViewPreferences();
  }

  String get _preferencesKey {
    final identity = base64Url
        .encode(utf8.encode('${widget.session.crmUrl}|${widget.session.email}'))
        .replaceAll('=', '');
    return 'tasks_view_v1_$identity';
  }

  Future<void> _restoreViewPreferences() async {
    final preferences = await SharedPreferences.getInstance();
    final raw = preferences.getString(_preferencesKey);
    if (raw == null || !mounted) return;
    try {
      final value = jsonDecode(raw);
      if (value is! Map) return;
      setState(() {
        _filter = _TaskFilter.values.byName(
          value['filter']?.toString() ?? _filter.name,
        );
        _sort = _TaskSort.values.byName(
          value['sort']?.toString() ?? _sort.name,
        );
      });
    } catch (_) {
      // A stale local preference should not prevent loading tasks.
    }
  }

  Future<void> _saveViewPreferences() async {
    final preferences = await SharedPreferences.getInstance();
    await preferences.setString(
      _preferencesKey,
      jsonEncode({'filter': _filter.name, 'sort': _sort.name}),
    );
  }

  Future<void> _reload() async {
    setState(() => _workspace = _repository.workspace(widget.session));
    await _workspace;
  }

  Future<bool> _complete(Task task) async {
    if (_completingTaskIds.contains(task.id)) return false;
    setState(() => _completingTaskIds.add(task.id));
    try {
      await _repository.complete(widget.session, task);
      final current = await _workspace;
      if (!mounted) return true;
      setState(() {
        _completingTaskIds.remove(task.id);
        _workspace = Future.value(
          TaskWorkspace(
            steps: current.steps,
            isCached: current.isCached,
            savedAt: current.savedAt,
            tasks: current.tasks
                .map(
                  (item) => item.id == task.id
                      ? item.copyWith(status: 'realizada')
                      : item,
                )
                .toList(),
          ),
        );
      });
      _showCompletionFeedback(task);
      return true;
    } catch (error) {
      if (!mounted) return false;
      setState(() => _completingTaskIds.remove(task.id));
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(error.toString())));
      return false;
    }
  }

  void _showCompletionFeedback(Task task) {
    final scheme = Theme.of(context).colorScheme;
    final messenger = ScaffoldMessenger.of(context);
    messenger.hideCurrentSnackBar();
    messenger.showSnackBar(
      SnackBar(
        behavior: SnackBarBehavior.floating,
        backgroundColor: AppColors.success,
        content: Row(
          children: [
            Icon(Icons.check_circle_outline, color: scheme.onPrimary),
            const SizedBox(width: 10),
            Expanded(child: Text('Tarea completada: ${task.title}')),
          ],
        ),
      ),
    );
  }

  Future<void> _create() async {
    final created = await showModalBottomSheet<Task>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (context) => TaskCreateSheet(session: widget.session),
    );
    if (created == null) return;

    final current = await _workspace;
    if (mounted) {
      setState(
        () => _workspace = Future.value(
          TaskWorkspace(
            tasks: [created, ...current.tasks],
            steps: current.steps,
            isCached: current.isCached,
            savedAt: current.savedAt,
          ),
        ),
      );
    }
  }

  Future<void> _move(Task task, TaskFlowStep step) async {
    if (task.isPendingSync || task.stepId == step.id) return;
    try {
      final moved = await _repository.moveToStep(widget.session, task, step);
      final current = await _workspace;
      if (!mounted) return;
      setState(
        () => _workspace = Future.value(
          TaskWorkspace(
            steps: current.steps,
            isCached: current.isCached,
            savedAt: current.savedAt,
            tasks: current.tasks
                .map((item) => item.id == moved.id ? moved : item)
                .toList(),
          ),
        ),
      );
    } catch (error) {
      if (mounted)
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.toString())));
    }
  }

  Future<void> _open(Task task) async {
    final completed = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => TaskDetailSheet(
        session: widget.session,
        task: task,
        canComplete: widget.canComplete,
        onComplete: _complete,
      ),
    );
    if (completed == true) await _reload();
  }

  List<Task> _visibleTasks(List<Task> source) {
    final filtered = source
        .where((task) => _matchesFilter(task, _filter))
        .toList();
    filtered.sort((left, right) {
      if (_sort == _TaskSort.priority) {
        final byPriority = _priorityRank(
          right.priority,
        ).compareTo(_priorityRank(left.priority));
        if (byPriority != 0) return byPriority;
      }
      return _dueSortValue(left).compareTo(_dueSortValue(right));
    });
    return filtered;
  }

  bool _matchesFilter(Task task, _TaskFilter filter) {
    final today = DateUtils.dateOnly(DateTime.now());
    final due = task.dueAt == null ? null : DateUtils.dateOnly(task.dueAt!);
    switch (filter) {
      case _TaskFilter.pending:
        return !task.isDone;
      case _TaskFilter.today:
        return !task.isDone && due == today;
      case _TaskFilter.overdue:
        return !task.isDone && due != null && due.isBefore(today);
      case _TaskFilter.completed:
        return task.isDone;
    }
  }

  int _countFor(_TaskFilter filter, List<Task> tasks) =>
      tasks.where((task) => _matchesFilter(task, filter)).length;

  int _priorityRank(String priority) {
    switch (priority.trim().toLowerCase()) {
      case 'alta':
      case 'high':
        return 3;
      case 'media':
      case 'medium':
        return 2;
      default:
        return 1;
    }
  }

  int _dueSortValue(Task task) =>
      task.dueAt?.millisecondsSinceEpoch ??
      DateTime(9999).millisecondsSinceEpoch;

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<TaskWorkspace>(
      future: _workspace,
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
        final workspace =
            snapshot.data ?? const TaskWorkspace(tasks: [], steps: []);
        final source = workspace.tasks;
        final tasks = _visibleTasks(source);
        return Stack(
          children: [
            Column(
              children: [
                const Padding(
                  padding: EdgeInsets.fromLTRB(16, 16, 16, 0),
                  child: OperationSectionHeader(
                    title: 'Tareas',
                    subtitle: 'Organiza prioridades, vencimientos y próximos pasos.',
                  ),
                ),
                if (workspace.isCached)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
                    child: CachedDataNotice(savedAt: workspace.savedAt),
                  ),
                _TaskFilters(
                  selected: _filter,
                  sort: _sort,
                  counts: {
                    for (final filter in _TaskFilter.values)
                      filter: _countFor(filter, source),
                  },
                  onFilterChanged: (filter) async {
                    setState(() => _filter = filter);
                    await _saveViewPreferences();
                  },
                  onSortChanged: (sort) async {
                    setState(() => _sort = sort);
                    await _saveViewPreferences();
                  },
                ),
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
                  child: SegmentedButton<_TaskView>(
                    segments: const [
                      ButtonSegment(
                        value: _TaskView.list,
                        icon: Icon(Icons.view_list_outlined),
                        label: Text('Lista'),
                      ),
                      ButtonSegment(
                        value: _TaskView.kanban,
                        icon: Icon(Icons.view_kanban_outlined),
                        label: Text('Kanban'),
                      ),
                      ButtonSegment(
                        value: _TaskView.plan,
                        icon: Icon(Icons.timeline_outlined),
                        label: Text('Plan'),
                      ),
                    ],
                    selected: {_view},
                    onSelectionChanged: (selection) =>
                        setState(() => _view = selection.first),
                  ),
                ),
                Expanded(
                  child: RefreshIndicator(
                    onRefresh: _reload,
                    child: _view == _TaskView.kanban
                        ? _TaskKanban(
                            tasks: tasks,
                            steps: workspace.steps,
                            onTap: _open,
                            onMove: _move,
                            canMove: widget.canComplete,
                          )
                        : _view == _TaskView.plan
                        ? _TaskPlan(tasks: tasks, onTap: _open)
                        : ListView.separated(
                            physics: const AlwaysScrollableScrollPhysics(),
                            padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
                            itemCount: tasks.isEmpty ? 1 : tasks.length,
                            separatorBuilder: (context, index) =>
                                const SizedBox(height: 12),
                            itemBuilder: (context, index) {
                              if (tasks.isEmpty) {
                                return _EmptyTasks(filter: _filter);
                              }
                              final task = tasks[index];
                              return _TaskCard(
                                task: task,
                                onTap: () => _open(task),
                                isCompleting: _completingTaskIds.contains(task.id),
                                onComplete:
                                    task.isDone ||
                                        task.isPendingSync ||
                                        _completingTaskIds.contains(task.id) ||
                                        !widget.canComplete
                                    ? null
                                    : () => _complete(task),
                              );
                            },
                          ),
                  ),
                ),
              ],
            ),
            if (widget.canCreate)
              Positioned(
                right: 16,
                bottom: 16,
                child: FloatingActionButton.extended(
                  onPressed: _create,
                  icon: const Icon(Icons.add),
                  label: const Text('Nueva'),
                ),
              ),
          ],
        );
      },
    );
  }
}

class _EmptyTasks extends StatelessWidget {
  const _EmptyTasks({required this.filter});

  final _TaskFilter filter;

  @override
  Widget build(BuildContext context) {
    return OperationEmptyState(
      icon: Icons.task_alt_outlined,
      title: filter == _TaskFilter.pending
          ? 'No hay tareas pendientes'
          : 'No hay tareas en este filtro',
      detail: 'Cuando haya actividad, aparecerá aquí organizada por prioridad.',
    );
  }
}

class _TaskFilters extends StatelessWidget {
  const _TaskFilters({
    required this.selected,
    required this.sort,
    required this.counts,
    required this.onFilterChanged,
    required this.onSortChanged,
  });

  final _TaskFilter selected;
  final _TaskSort sort;
  final Map<_TaskFilter, int> counts;
  final ValueChanged<_TaskFilter> onFilterChanged;
  final ValueChanged<_TaskSort> onSortChanged;

  @override
  Widget build(BuildContext context) => Container(
    height: 62,
    padding: const EdgeInsets.only(left: 16),
    child: Row(
      children: [
        Expanded(
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            itemCount: _TaskFilter.values.length,
            separatorBuilder: (context, index) => const SizedBox(width: 8),
            itemBuilder: (context, index) {
              final filter = _TaskFilter.values[index];
              return ChoiceChip(
                label: Text('${filter.label} ${counts[filter] ?? 0}'),
                selected: filter == selected,
                onSelected: (_) => onFilterChanged(filter),
              );
            },
          ),
        ),
        PopupMenuButton<_TaskSort>(
          tooltip: 'Ordenar tareas',
          initialValue: sort,
          onSelected: onSortChanged,
          itemBuilder: (context) => const [
            PopupMenuItem(
              value: _TaskSort.dueDate,
              child: Text('Vencimiento primero'),
            ),
            PopupMenuItem(
              value: _TaskSort.priority,
              child: Text('Prioridad primero'),
            ),
          ],
          icon: const Icon(Icons.sort),
        ),
      ],
    ),
  );
}

enum _TaskFilter {
  pending('Pendientes'),
  today('Hoy'),
  overdue('Vencidas'),
  completed('Completadas');

  const _TaskFilter(this.label);
  final String label;
}

enum _TaskSort { dueDate, priority }

enum _TaskView { list, kanban, plan }

class _TaskKanban extends StatelessWidget {
  const _TaskKanban({
    required this.tasks,
    required this.steps,
    required this.onTap,
    required this.onMove,
    required this.canMove,
  });
  final List<Task> tasks;
  final List<TaskFlowStep> steps;
  final ValueChanged<Task> onTap;
  final void Function(Task task, TaskFlowStep step) onMove;
  final bool canMove;

  @override
  Widget build(BuildContext context) {
    final flow = steps.isEmpty
        ? const [TaskFlowStep(id: 0, name: 'Sin etapa', order: 0)]
        : steps;
    return ListView.separated(
      scrollDirection: Axis.horizontal,
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 96),
      itemCount: flow.length,
      separatorBuilder: (_, __) => const SizedBox(width: 12),
      itemBuilder: (context, index) {
        final step = flow[index];
        final column = tasks
            .where((task) => step.id == 0 || task.stepId == step.id)
            .toList();
        return SizedBox(
          width: 290,
          child: Card(
            color: Theme.of(context).colorScheme.surfaceContainerHighest,
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          step.name,
                          style: Theme.of(context).textTheme.titleSmall
                              ?.copyWith(fontWeight: FontWeight.w800),
                        ),
                      ),
                      _TaskPill(
                        label: '${column.length}',
                        color: AppColors.accent,
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  Expanded(
                    child: DragTarget<Task>(
                      onWillAcceptWithDetails: (details) =>
                          canMove && details.data.stepId != step.id,
                      onAcceptWithDetails: (details) =>
                          onMove(details.data, step),
                      builder: (context, candidates, _) => DecoratedBox(
                        decoration: BoxDecoration(
                          color: candidates.isEmpty
                              ? Colors.transparent
                              : AppColors.accent.withOpacity(0.10),
                          borderRadius: BorderRadius.circular(12),
                        ),
                        child: ListView.separated(
                          padding: const EdgeInsets.all(4),
                          itemCount: column.length,
                          separatorBuilder: (_, __) =>
                              const SizedBox(height: 8),
                          itemBuilder: (_, itemIndex) => _KanbanTaskCard(
                            task: column[itemIndex],
                            draggable:
                                canMove && !column[itemIndex].isPendingSync,
                            onTap: () => onTap(column[itemIndex]),
                          ),
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}

class _TaskPlan extends StatelessWidget {
  const _TaskPlan({required this.tasks, required this.onTap});
  final List<Task> tasks;
  final ValueChanged<Task> onTap;

  @override
  Widget build(BuildContext context) => ListView.separated(
    padding: const EdgeInsets.fromLTRB(16, 4, 16, 96),
    itemCount: tasks.length,
    separatorBuilder: (_, __) => const SizedBox(height: 10),
    itemBuilder: (_, index) =>
        _PlanTaskCard(task: tasks[index], onTap: () => onTap(tasks[index])),
  );
}

class _KanbanTaskCard extends StatelessWidget {
  const _KanbanTaskCard({
    required this.task,
    required this.onTap,
    required this.draggable,
  });
  final Task task;
  final VoidCallback onTap;
  final bool draggable;
  @override
  Widget build(BuildContext context) {
    final card = Card(
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                task.title,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: Theme.of(
                  context,
                ).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w800),
              ),
              if (task.isPendingSync) ...[
                const SizedBox(height: 8),
                _TaskPill(
                  label: task.localMutation!.label,
                  color: task.localMutation!.requiresReview
                      ? AppColors.danger
                      : AppColors.warning,
                ),
              ],
              if (task.labels.isNotEmpty) ...[
                const SizedBox(height: 8),
                Wrap(
                  spacing: 5,
                  runSpacing: 5,
                  children: task.labels
                      .take(2)
                      .map(
                        (label) => _TaskPill(
                          label: label.name,
                          color: _labelColor(label.color),
                        ),
                      )
                      .toList(),
                ),
              ],
              if (task.assignees.isNotEmpty) ...[
                const SizedBox(height: 10),
                Text(
                  task.assignees.map((person) => person.name).join(', '),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: Theme.of(context).textTheme.labelMedium?.copyWith(
                    color: Theme.of(context).colorScheme.onSurfaceVariant,
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
    if (!draggable) return card;
    return Draggable<Task>(
      data: task,
      feedback: SizedBox(
        width: 250,
        child: Material(
          color: Colors.transparent,
          child: Opacity(opacity: .86, child: card),
        ),
      ),
      childWhenDragging: Opacity(opacity: .35, child: card),
      child: card,
    );
  }
}

class _PlanTaskCard extends StatelessWidget {
  const _PlanTaskCard({required this.task, required this.onTap});
  final Task task;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) {
    final start = task.startAt ?? task.createdAt;
    final end = task.dueAt;
    final now = DateTime.now();
    final total = start != null && end != null
        ? end.difference(start).inMinutes
        : 0;
    final elapsed = start != null ? now.difference(start).inMinutes : 0;
    final progress = total > 0
        ? (elapsed / total).clamp(0.0, 1.0).toDouble()
        : 0.0;
    final color = task.localMutation?.requiresReview == true
        ? AppColors.danger
        : task.isPendingSync
        ? AppColors.warning
        : progress >= 1
        ? AppColors.danger
        : progress >= .75
        ? AppColors.warning
        : AppColors.accent;
    return Card(
      color: Theme.of(context).colorScheme.surfaceContainerHighest,
      elevation: 2,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(20),
        side: BorderSide(
          color: Theme.of(context).colorScheme.outlineVariant,
          width: 1.2,
        ),
      ),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(20),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      task.title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: Theme.of(context).textTheme.titleMedium?.copyWith(
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                  _TaskPill(
                    label: task.localMutation?.label ??
                        task.stepName ??
                        task.status,
                    color: color,
                  ),
                ],
              ),
              const SizedBox(height: 12),
              LinearProgressIndicator(
                value: progress,
                minHeight: 8,
                borderRadius: BorderRadius.circular(99),
                color: color,
                backgroundColor: Theme.of(context).colorScheme.outlineVariant,
              ),
              const SizedBox(height: 8),
              Text(
                end == null
                    ? 'Sin vencimiento definido'
                    : '${(progress * 100).round()}% del tiempo transcurrido · vence ${end.day.toString().padLeft(2, '0')}/${end.month.toString().padLeft(2, '0')}',
                style: Theme.of(context).textTheme.labelMedium?.copyWith(
                  color: Theme.of(context).colorScheme.onSurfaceVariant,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

Color _labelColor(String raw) {
  final match = RegExp(r'^#?([0-9a-fA-F]{6})$').firstMatch(raw.trim());
  return match == null
      ? AppColors.accent
      : Color(int.parse('FF${match.group(1)}', radix: 16));
}

class _TaskCard extends StatelessWidget {
  const _TaskCard({
    required this.task,
    required this.onTap,
    required this.onComplete,
    required this.isCompleting,
  });

  final Task task;
  final VoidCallback onTap;
  final VoidCallback? onComplete;
  final bool isCompleting;

  @override
  Widget build(BuildContext context) {
    final due = task.dueAt == null
        ? null
        : '${task.dueAt!.day.toString().padLeft(2, '0')}/${task.dueAt!.month.toString().padLeft(2, '0')}';
    final completed = task.isDone;

    final dueTone = _dueTone(task.dueAt);
    final accent = task.localMutation?.requiresReview == true
        ? AppColors.danger
        : task.isPendingSync
        ? AppColors.warning
        : completed
        ? AppColors.success
        : task.dueAt == null
        ? _priorityColor(task.priority)
        : dueTone.color;
    return Card(
      color: Theme.of(context).colorScheme.surfaceContainerHighest,
      elevation: 2,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(20),
        side: BorderSide(
          color: Theme.of(context).colorScheme.outlineVariant,
          width: 1.2,
        ),
      ),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(20),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 4,
                height: 96,
                decoration: BoxDecoration(
                  color: accent,
                  borderRadius: BorderRadius.circular(99),
                ),
              ),
              const SizedBox(width: 12),
              _CompletionButton(
                completed: completed,
                isCompleting: isCompleting,
                onPressed: onComplete,
              ),
              const SizedBox(width: 13),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      task.title,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: Theme.of(context).textTheme.titleMedium?.copyWith(
                        fontWeight: FontWeight.w700,
                        decoration: completed
                            ? TextDecoration.lineThrough
                            : TextDecoration.none,
                        color: completed
                            ? Theme.of(context).colorScheme.onSurfaceVariant
                            : null,
                      ),
                    ),
                    const SizedBox(height: 10),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        _TaskPill(
                          label: task.localMutation?.label ??
                              _labelStatus(task.status),
                          color: _statusColor(task),
                        ),
                        _TaskPill(
                          label: _labelPriority(task.priority),
                          color: _priorityColor(task.priority),
                          icon: Icons.flag_outlined,
                        ),
                        if (due != null)
                          _TaskPill(
                            label: dueTone.label,
                            color: dueTone.color,
                            icon: Icons.calendar_today_outlined,
                          ),
                        ...task.labels.map(
                          (label) => _TaskPill(
                            label: label.name,
                            color: _labelColor(label.color),
                          ),
                        ),
                      ],
                    ),
                    if (task.assignees.isNotEmpty) ...[
                      const SizedBox(height: 9),
                      Row(
                        children: [
                          const Icon(
                            Icons.group_outlined,
                            size: 16,
                            color: AppColors.accent,
                          ),
                          const SizedBox(width: 6),
                          Expanded(
                            child: Text(
                              task.assignees
                                  .map((person) => person.name)
                                  .join(', '),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: Theme.of(context).textTheme.labelMedium
                                  ?.copyWith(
                                    color: Theme.of(
                                      context,
                                    ).colorScheme.onSurfaceVariant,
                                  ),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ],
                ),
              ),
              const SizedBox(width: 8),
              Icon(
                Icons.chevron_right,
                color: Theme.of(context).colorScheme.onSurfaceVariant,
              ),
            ],
          ),
        ),
      ),
    );
  }

  String _labelStatus(String value) {
    return taskStatusLabel(value, isDone: task.isDone);
  }

  Color _statusColor(Task task) => task.localMutation?.requiresReview == true
      ? AppColors.danger
      : task.isPendingSync
      ? AppColors.warning
      : task.isDone
      ? AppColors.success
      : AppColors.accent;

  String _labelPriority(String value) {
    return taskPriorityLabel(value);
  }

  Color _priorityColor(String value) {
    switch (value.trim().toLowerCase()) {
      case 'alta':
      case 'high':
        return AppColors.danger;
      case 'media':
      case 'medium':
        return AppColors.warning;
      default:
        return AppColors.success;
    }
  }

}

({String label, Color color}) _dueTone(DateTime? dueAt) {
  if (dueAt == null) return (label: 'Sin fecha', color: AppColors.accent);
  final due = DateUtils.dateOnly(dueAt);
  final today = DateUtils.dateOnly(DateTime.now());
  if (due.isBefore(today)) return (label: 'Vencida', color: AppColors.danger);
  if (due == today) return (label: 'Vence hoy', color: AppColors.warning);
  final days = due.difference(today).inDays;
  if (days == 1) return (label: 'Mañana', color: AppColors.accent);
  if (days <= 3) return (label: 'En $days días', color: AppColors.accent);
  return (
    label: '${due.day.toString().padLeft(2, '0')}/${due.month.toString().padLeft(2, '0')}',
    color: AppColors.success,
  );
}

class _CompletionButton extends StatelessWidget {
  const _CompletionButton({
    required this.completed,
    required this.isCompleting,
    required this.onPressed,
  });

  final bool completed;
  final bool isCompleting;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) {
    final color = completed ? AppColors.success : AppColors.accent;
    return Semantics(
      button: true,
      label: isCompleting
          ? 'Completando tarea'
          : completed
          ? 'Tarea completada'
          : 'Completar tarea',
      child: InkResponse(
        onTap: onPressed,
        radius: 24,
        child: Container(
          width: 48,
          height: 48,
          decoration: BoxDecoration(
            color: color.withOpacity(completed ? 0.2 : 0.12),
            shape: BoxShape.circle,
            border: Border.all(color: color.withOpacity(0.7)),
          ),
          child: isCompleting
              ? SizedBox.square(
                  dimension: 18,
                  child: CircularProgressIndicator(color: color, strokeWidth: 2),
                )
              : Icon(
                  completed ? Icons.check : Icons.circle_outlined,
                  color: color,
                  size: 21,
                ),
        ),
      ),
    );
  }
}

class _TaskPill extends StatelessWidget {
  const _TaskPill({required this.label, required this.color, this.icon});

  final String label;
  final Color color;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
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
