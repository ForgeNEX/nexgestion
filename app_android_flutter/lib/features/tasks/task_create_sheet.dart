import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/models/staff_member.dart';
import '../../core/services/staff_members_repository.dart';
import '../../core/widgets/member_picker_field.dart';
import 'task.dart';
import 'tasks_repository.dart';

class TaskCreateSheet extends StatefulWidget {
  const TaskCreateSheet({
    super.key,
    required this.session,
    this.clientId,
    this.prospectId,
    this.initialTask,
  });

  final SessionData session;
  final int? clientId;
  final int? prospectId;
  final Task? initialTask;

  @override
  State<TaskCreateSheet> createState() => _TaskCreateSheetState();
}

class _TaskCreateSheetState extends State<TaskCreateSheet> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _title;
  late final TextEditingController _description;
  final _repository = const TasksRepository();
  final _membersRepository = const StaffMembersRepository();
  String _priority = 'media';
  DateTime? _startAt;
  DateTime? _dueAt;
  bool _saving = false;
  String? _error;
  late Future<List<StaffMember>> _members;
  late Set<int> _assigneeIds;

  @override
  void initState() {
    super.initState();
    _title = TextEditingController(text: widget.initialTask?.title ?? '');
    _description = TextEditingController(
      text: widget.initialTask?.description ?? '',
    );
    _priority = widget.initialTask?.priority ?? 'media';
    _startAt = widget.initialTask?.startAt;
    _dueAt = widget.initialTask?.dueAt;
    _members = _membersRepository.list(widget.session, 'tasks');
    _assigneeIds =
        widget.initialTask?.assignees
            .map((assignee) => assignee.id)
            .where((id) => id > 0)
            .toSet() ??
        <int>{};
  }

  @override
  void dispose() {
    _title.dispose();
    _description.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final task = widget.initialTask == null
          ? await _repository.create(
              widget.session,
              title: _title.text.trim(),
              description: _description.text.trim(),
              priority: _priority,
              clientId: widget.clientId,
              prospectId: widget.prospectId,
              startAt: _startAt,
              dueAt: _dueAt,
              assigneeIds: _assigneeIds.toList(growable: false),
            )
          : await _repository.update(
              widget.session,
              widget.initialTask!,
              title: _title.text.trim(),
              description: _description.text.trim(),
              priority: _priority,
              startAt: _startAt,
              dueAt: _dueAt,
              assigneeIds: _assigneeIds.toList(growable: false),
            );
      if (mounted) Navigator.of(context).pop(task);
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: EdgeInsets.fromLTRB(
          20,
          20,
          20,
          20 + MediaQuery.viewInsetsOf(context).bottom,
        ),
        child: Form(
          key: _formKey,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                widget.initialTask == null ? 'Nueva tarea' : 'Editar tarea',
                style: Theme.of(context).textTheme.headlineSmall,
              ),
              const SizedBox(height: 20),
              TextFormField(
                controller: _title,
                autofocus: true,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(labelText: 'Título'),
                validator: (value) => (value ?? '').trim().isEmpty
                    ? 'El título es obligatorio.'
                    : null,
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _description,
                minLines: 3,
                maxLines: 5,
                decoration: const InputDecoration(
                  labelText: 'Descripcion (opcional)',
                ),
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<String>(
                value: _priority,
                decoration: const InputDecoration(labelText: 'Prioridad'),
                items: const [
                  DropdownMenuItem(value: 'baja', child: Text('Baja')),
                  DropdownMenuItem(value: 'media', child: Text('Media')),
                  DropdownMenuItem(value: 'alta', child: Text('Alta')),
                ],
                onChanged: _saving
                    ? null
                    : (value) => setState(() => _priority = value ?? 'media'),
              ),
              const SizedBox(height: 12),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: _saving
                          ? null
                          : () async {
                              final value = await showDatePicker(
                                context: context,
                                initialDate: _startAt ?? DateTime.now(),
                                firstDate: DateTime(2020),
                                lastDate: DateTime(2100),
                              );
                              if (value != null)
                                setState(() => _startAt = value);
                            },
                      icon: const Icon(Icons.play_arrow_outlined),
                      label: Text(
                        _startAt == null
                            ? 'Inicio'
                            : '${_startAt!.day}/${_startAt!.month}/${_startAt!.year}',
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: _saving
                          ? null
                          : () async {
                              final value = await showDatePicker(
                                context: context,
                                initialDate:
                                    _dueAt ?? _startAt ?? DateTime.now(),
                                firstDate: DateTime(2020),
                                lastDate: DateTime(2100),
                              );
                              if (value != null) setState(() => _dueAt = value);
                            },
                      icon: const Icon(Icons.event_outlined),
                      label: Text(
                        _dueAt == null
                            ? 'Vencimiento'
                            : '${_dueAt!.day}/${_dueAt!.month}/${_dueAt!.year}',
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 4),
              MemberPickerField(
                members: _members,
                selectedIds: _assigneeIds,
                enabled: !_saving,
                label: 'Responsables',
                onChanged: (ids) => setState(() => _assigneeIds = ids),
              ),
              if (_error != null) ...[
                const SizedBox(height: 12),
                Text(
                  _error!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              ],
              const SizedBox(height: 20),
              FilledButton.icon(
                onPressed: _saving ? null : _save,
                icon: _saving
                    ? const SizedBox(
                        width: 18,
                        height: 18,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      )
                    : const Icon(Icons.add_task),
                label: Text(
                  _saving
                      ? 'Guardando...'
                      : widget.initialTask == null
                      ? 'Crear tarea'
                      : 'Guardar cambios',
                ),
                style: FilledButton.styleFrom(
                  minimumSize: const Size.fromHeight(52),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
