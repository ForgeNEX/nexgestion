import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import 'task.dart';
import 'task_create_sheet.dart';

class TaskDetailSheet extends StatefulWidget {
  const TaskDetailSheet({
    super.key,
    required this.session,
    required this.task,
    required this.canComplete,
    required this.onComplete,
  });

  final SessionData session;
  final Task task;
  final bool canComplete;
  final Future<bool> Function(Task task) onComplete;

  @override
  State<TaskDetailSheet> createState() => _TaskDetailSheetState();
}

class _TaskDetailSheetState extends State<TaskDetailSheet> {
  bool _completing = false;

  Future<void> _edit() async {
    final edited = await showModalBottomSheet<Task>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => TaskCreateSheet(
        session: widget.session,
        initialTask: widget.task,
      ),
    );
    if (edited != null && mounted) Navigator.of(context).pop(true);
  }

  Future<void> _complete() async {
    setState(() => _completing = true);
    final completed = await widget.onComplete(widget.task);
    if (!mounted) return;
    setState(() => _completing = false);
    if (completed) Navigator.of(context).pop(true);
  }

  @override
  Widget build(BuildContext context) {
    final task = widget.task;
    final scheme = Theme.of(context).colorScheme;
    final description = task.description?.trim() ?? '';
    final canAct = !task.isPendingSync && !task.isDone && widget.canComplete;

    return FractionallySizedBox(
      heightFactor: 0.88,
      child: Column(
        children: [
          Expanded(
            child: ListView(
              padding: const EdgeInsets.fromLTRB(20, 12, 20, 20),
              children: [
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    _TaskStatusChip(task: task),
                    _TaskPriorityChip(priority: task.priority),
                    const Chip(
                      avatar: Icon(Icons.task_alt_outlined, size: 18),
                      label: Text('Tarea'),
                    ),
                  ],
                ),
                const SizedBox(height: 18),
                Text(
                  task.title,
                  style: Theme.of(context).textTheme.headlineSmall?.copyWith(
                    fontWeight: FontWeight.w800,
                  ),
                ),
                if (description.isNotEmpty) ...[
                  const SizedBox(height: 14),
                  Text(
                    description,
                    style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                      height: 1.45,
                    ),
                  ),
                ],
                const SizedBox(height: 20),
                _TaskInfoCard(task: task),
                if (task.labels.isNotEmpty) ...[
                  const SizedBox(height: 16),
                  Text(
                    'Etiquetas',
                    style: Theme.of(context).textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                  const SizedBox(height: 10),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: task.labels
                        .map((label) => Chip(label: Text(label.name)))
                        .toList(growable: false),
                  ),
                ],
                if (task.isPendingSync) ...[
                  const SizedBox(height: 16),
                  Card(
                    color: task.localMutation!.requiresReview
                        ? scheme.errorContainer
                        : scheme.surfaceContainerHighest,
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Text(
                        task.localMutation!.description(),
                        style: TextStyle(
                          color: task.localMutation!.requiresReview
                              ? scheme.onErrorContainer
                              : scheme.onSurfaceVariant,
                        ),
                      ),
                    ),
                  ),
                ],
              ],
            ),
          ),
          if (canAct)
            SafeArea(
              top: false,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(20, 8, 20, 12),
                child: Row(
                  children: [
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: _completing ? null : _edit,
                        icon: const Icon(Icons.edit_outlined),
                        label: const Text('Editar'),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      flex: 2,
                      child: FilledButton.icon(
                        onPressed: _completing ? null : _complete,
                        icon: _completing
                            ? const SizedBox.square(
                                dimension: 18,
                                child: CircularProgressIndicator(strokeWidth: 2),
                              )
                            : const Icon(Icons.done),
                        label: Text(
                          _completing ? 'Completando...' : 'Completar',
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class _TaskInfoCard extends StatelessWidget {
  const _TaskInfoCard({required this.task});

  final Task task;

  @override
  Widget build(BuildContext context) {
    final rows = <({IconData icon, String label, String value})>[
      (
        icon: Icons.event_outlined,
        label: 'Vencimiento',
        value: _formatDate(task.dueAt) ?? 'Sin fecha límite',
      ),
      (
        icon: Icons.play_circle_outline,
        label: 'Inicio',
        value: _formatDate(task.startAt) ?? 'Sin fecha de inicio',
      ),
      (
        icon: Icons.schedule_outlined,
        label: 'Creada',
        value: _formatDate(task.createdAt, includeTime: true) ?? 'Sin fecha disponible',
      ),
      (
        icon: Icons.account_tree_outlined,
        label: 'Etapa',
        value: (task.stepName ?? '').trim().isEmpty
            ? 'Sin etapa asignada'
            : task.stepName!.trim(),
      ),
      (
        icon: Icons.group_outlined,
        label: 'Responsables',
        value: task.assignees.isEmpty
            ? 'Sin responsables asignados'
            : task.assignees.map((assignee) => assignee.name).join(', '),
      ),
    ];

    return Card(
      child: Column(
        children: [
          for (var index = 0; index < rows.length; index++) ...[
            ListTile(
              minVerticalPadding: 12,
              leading: Icon(rows[index].icon),
              title: Text(rows[index].label),
              subtitle: Text(rows[index].value),
            ),
            if (index < rows.length - 1) const Divider(height: 1),
          ],
        ],
      ),
    );
  }
}

class _TaskStatusChip extends StatelessWidget {
  const _TaskStatusChip({required this.task});

  final Task task;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final color = task.isDone ? scheme.secondary : scheme.primary;
    return Chip(
      avatar: Icon(task.isDone ? Icons.done : Icons.pending_outlined, size: 18),
      label: Text(taskStatusLabel(task.status, isDone: task.isDone)),
      side: BorderSide(color: color.withOpacity(0.35)),
    );
  }
}

class _TaskPriorityChip extends StatelessWidget {
  const _TaskPriorityChip({required this.priority});

  final String priority;

  @override
  Widget build(BuildContext context) => Chip(
    avatar: const Icon(Icons.flag_outlined, size: 18),
    label: Text('Prioridad ${taskPriorityLabel(priority)}'),
  );
}

String? _formatDate(DateTime? value, {bool includeTime = false}) {
  if (value == null) return null;
  final date =
      '${value.day.toString().padLeft(2, '0')}/${value.month.toString().padLeft(2, '0')}/${value.year}';
  if (!includeTime) return date;
  return '$date · ${value.hour.toString().padLeft(2, '0')}:${value.minute.toString().padLeft(2, '0')}';
}
