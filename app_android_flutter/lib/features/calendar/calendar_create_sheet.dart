import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/models/staff_member.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/staff_members_repository.dart';
import '../../core/widgets/member_picker_field.dart';

class CalendarCreateSheet extends StatefulWidget {
  const CalendarCreateSheet({super.key, required this.session});

  final SessionData session;

  @override
  State<CalendarCreateSheet> createState() => _CalendarCreateSheetState();
}

class _CalendarCreateSheetState extends State<CalendarCreateSheet> {
  final _formKey = GlobalKey<FormState>();
  final _title = TextEditingController();
  final _description = TextEditingController();
  final _membersRepository = const StaffMembersRepository();
  late Future<List<StaffMember>> _members;
  late DateTime _startAt;
  late DateTime _endAt;
  Set<int> _participantIds = <int>{};
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    final now = DateTime.now();
    _startAt = DateTime(now.year, now.month, now.day, now.hour + 1);
    _endAt = _startAt.add(const Duration(hours: 1));
    _members = _membersRepository.list(widget.session, 'calendar');
  }

  @override
  void dispose() {
    _title.dispose();
    _description.dispose();
    super.dispose();
  }

  Future<void> _pickDateTime(bool isStart) async {
    final current = isStart ? _startAt : _endAt;
    final date = await showDatePicker(
      context: context,
      initialDate: current,
      firstDate: DateTime(2020),
      lastDate: DateTime(2100),
    );
    if (date == null || !mounted) return;
    final time = await showTimePicker(
      context: context,
      initialTime: TimeOfDay.fromDateTime(current),
    );
    if (time == null || !mounted) return;
    final selected = DateTime(
      date.year,
      date.month,
      date.day,
      time.hour,
      time.minute,
    );
    setState(() {
      if (isStart) {
        _startAt = selected;
        if (!_endAt.isAfter(_startAt)) {
          _endAt = _startAt.add(const Duration(hours: 1));
        }
      } else {
        _endAt = selected.isBefore(_startAt)
            ? _startAt.add(const Duration(hours: 1))
            : selected;
      }
    });
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await CrmApi.requestJson(
        widget.session,
        route: '/staff/calendar',
        method: 'POST',
        body: {
          'event_type': 'event',
          'title': _title.text.trim(),
          'description': _description.text.trim(),
          'start_at': _startAt.toIso8601String(),
          'end_at': _endAt.toIso8601String(),
          'staff_user_ids': _participantIds.toList(growable: false),
        },
      );
      if (mounted) Navigator.of(context).pop(true);
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  String _format(DateTime value) =>
      '${value.day.toString().padLeft(2, '0')}/${value.month.toString().padLeft(2, '0')} · ${value.hour.toString().padLeft(2, '0')}:${value.minute.toString().padLeft(2, '0')}';

  @override
  Widget build(BuildContext context) => SafeArea(
    child: Padding(
      padding: EdgeInsets.fromLTRB(
        20,
        12,
        20,
        20 + MediaQuery.viewInsetsOf(context).bottom,
      ),
      child: Form(
        key: _formKey,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Nuevo evento',
                style: Theme.of(context).textTheme.headlineSmall,
              ),
              const SizedBox(height: 16),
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
                minLines: 2,
                maxLines: 4,
                decoration: const InputDecoration(
                  labelText: 'Descripción (opcional)',
                ),
              ),
              const SizedBox(height: 12),
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: const Icon(Icons.play_circle_outline),
                title: const Text('Inicio'),
                subtitle: Text(_format(_startAt)),
                trailing: const Icon(Icons.chevron_right),
                onTap: _saving ? null : () => _pickDateTime(true),
              ),
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: const Icon(Icons.schedule_outlined),
                title: const Text('Fin'),
                subtitle: Text(_format(_endAt)),
                trailing: const Icon(Icons.chevron_right),
                onTap: _saving ? null : () => _pickDateTime(false),
              ),
              MemberPickerField(
                members: _members,
                selectedIds: _participantIds,
                enabled: !_saving,
                label: 'Participantes',
                onChanged: (ids) => setState(() => _participantIds = ids),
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
                    : const Icon(Icons.event_available_outlined),
                label: Text(_saving ? 'Guardando…' : 'Crear evento'),
                style: FilledButton.styleFrom(
                  minimumSize: const Size.fromHeight(52),
                ),
              ),
            ],
          ),
        ),
      ),
    ),
  );
}
