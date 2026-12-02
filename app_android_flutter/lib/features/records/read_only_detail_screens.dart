import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/presentation/ui_text.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/actionable_text.dart';
import '../../core/widgets/operation_visuals.dart';
import '../budgets/budget.dart';
import '../budgets/budgets_repository.dart';
import '../budgets/budgets_tab.dart';
import '../notes/note.dart';
import '../notes/notes_repository.dart';
import '../tasks/task.dart';
import '../tasks/task_create_sheet.dart';

class ReadOnlyRecordDetailScreen extends StatefulWidget {
  const ReadOnlyRecordDetailScreen({
    super.key,
    required this.session,
    required this.route,
    required this.title,
    required this.icon,
    this.initialRecord = const {},
  });

  final SessionData session;
  final String route;
  final String title;
  final IconData icon;
  final Map<String, dynamic> initialRecord;

  @override
  State<ReadOnlyRecordDetailScreen> createState() =>
      _ReadOnlyRecordDetailScreenState();
}

class _ReadOnlyRecordDetailScreenState
    extends State<ReadOnlyRecordDetailScreen> {
  late Future<Map<String, dynamic>> _record = _load();

  Future<Map<String, dynamic>> _load() async {
    final payload = await CrmApi.requestJson(
      widget.session,
      route: widget.route,
      method: 'GET',
    );
    final data = payload['data'];
    if (data is Map) return Map<String, dynamic>.from(data);
    return widget.initialRecord;
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(widget.title)),
    body: FutureBuilder<Map<String, dynamic>>(
      future: _record,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) {
          return Center(
            child: FilledButton(
              onPressed: () => setState(() => _record = _load()),
              child: const Text('Reintentar'),
            ),
          );
        }
        final record = snapshot.data ?? widget.initialRecord;
        final isClient = widget.route.startsWith('/staff/clients/');
        final isProspect = widget.route.startsWith('/staff/prospects/');
        final isTicket = widget.route.startsWith('/staff/tickets/');
        return _isFormSubmission(record)
            ? _FormSubmissionDetail(record: record)
            : isTicket
            ? _StaffTicketDetail(record: record)
            : isClient || isProspect
            ? _ClientProfile(
                record: record,
                session: widget.session,
                contextRoute: '${widget.route}/context',
                entityKind: isClient ? 'cliente' : 'prospecto',
              )
            : _GenericRecordDetail(
                record: record,
                icon: widget.icon,
                title: widget.title,
              );
      },
    ),
  );
}

class FormSubmissionsScreen extends StatefulWidget {
  const FormSubmissionsScreen({
    super.key,
    required this.session,
    required this.formId,
    required this.formName,
  });

  final SessionData session;
  final int formId;
  final String formName;

  @override
  State<FormSubmissionsScreen> createState() => _FormSubmissionsScreenState();
}

class _FormSubmissionsScreenState extends State<FormSubmissionsScreen> {
  late Future<List<dynamic>> _submissions = _load();

  Future<List<dynamic>> _load() => CrmApi.fetchCollection(
    widget.session,
    '/staff/forms/${widget.formId}/submissions?limit=50',
  );

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(widget.formName)),
    body: FutureBuilder<List<dynamic>>(
      future: _submissions,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) {
          return Center(
            child: FilledButton(
              onPressed: () => setState(() => _submissions = _load()),
              child: const Text('Reintentar'),
            ),
          );
        }
        final rows = snapshot.data ?? const <dynamic>[];
        if (rows.isEmpty) {
          return const OperationEmptyState(
            icon: Icons.assignment_outlined,
            title: 'Todavía no hay respuestas',
            detail: 'Las respuestas recibidas aparecerán en este listado.',
          );
        }
        return RefreshIndicator(
          onRefresh: () async => setState(() => _submissions = _load()),
          child: ListView.separated(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
            itemCount: rows.length + 1,
            separatorBuilder: (_, __) => const SizedBox(height: 10),
            itemBuilder: (context, index) {
              if (index == 0) {
                return OperationSectionHeader(
                  title: widget.formName,
                  subtitle: 'Respuestas recibidas desde el CRM.',
                );
              }
              final row = rows[index - 1] is Map
                  ? Map<String, dynamic>.from(rows[index - 1] as Map)
                  : <String, dynamic>{};
              final id = int.tryParse('${row['id'] ?? 0}') ?? 0;
              final title =
                  '${row['submitter_name'] ?? row['name'] ?? 'Respuesta #$id'}';
              final email = '${row['submitter_email'] ?? ''}'.trim();
              final submittedAt = _formatDateValue(row['submitted_at']);
              final subtitle = [
                email,
                submittedAt,
              ].where((value) => value.isNotEmpty).join(' · ');
              return Card(
                child: ListTile(
                  leading: const Icon(
                    Icons.assignment_outlined,
                    color: AppColors.accent,
                  ),
                  title: Text(title),
                  subtitle: subtitle.isEmpty ? null : Text(subtitle),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: id <= 0
                      ? null
                      : () => Navigator.of(context).push(
                          MaterialPageRoute(
                            builder: (_) => ReadOnlyRecordDetailScreen(
                              session: widget.session,
                              route: '/staff/form-submissions/$id',
                              title: 'Respuesta',
                              icon: Icons.assignment_outlined,
                              initialRecord: row,
                            ),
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
}

class _GenericRecordDetail extends StatelessWidget {
  const _GenericRecordDetail({
    required this.record,
    required this.icon,
    required this.title,
  });

  final Map<String, dynamic> record;
  final IconData icon;
  final String title;

  @override
  Widget build(BuildContext context) {
    final groups = _groupRecordFields(record);
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        _DetailHeader(icon: icon, title: _recordTitle(record, title)),
        for (final group in groups) ...[
          const SizedBox(height: 12),
          _DetailSection(
            title: group.title,
            icon: group.icon,
            color: group.color,
            children: group.entries
                .map(
                  (entry) => _DetailField(
                    label: _label(entry.key),
                    value: _formatValue(entry.value, key: entry.key),
                  ),
                )
                .toList(growable: false),
          ),
        ],
        const SizedBox(height: 24),
      ],
    );
  }
}

class _FormSubmissionDetail extends StatelessWidget {
  const _FormSubmissionDetail({required this.record});

  final Map<String, dynamic> record;

  @override
  Widget build(BuildContext context) {
    final answers = _formAnswers(record);
    final name = _value(record, ['submitter_name', 'name']);
    final email = _value(record, ['submitter_email', 'email']);
    final phone = _value(record, ['submitter_phone', 'phone', 'mobile']);
    final submittedAt = _formatDateValue(
      record['submitted_at'] ?? record['created_at'],
    );
    final source = _friendlyValue(
      'source_label',
      '${record['source_label'] ?? ''}',
    );
    final relation = _friendlyValue(
      'relation_status',
      '${record['relation_status'] ?? ''}',
    );
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        _DetailHeader(
          icon: Icons.assignment_turned_in_outlined,
          title: name.isEmpty ? 'Respuesta recibida' : 'Respuesta de $name',
        ),
        if (email.isNotEmpty || phone.isNotEmpty) ...[
          const SizedBox(height: 12),
          _ContactActions(email: email, phone: phone),
        ],
        const SizedBox(height: 12),
        _DetailSection(
          title: 'Datos enviados',
          icon: Icons.fact_check_outlined,
          color: AppColors.accent,
          children: answers.isEmpty
              ? const [
                  Padding(
                    padding: EdgeInsets.symmetric(vertical: 8),
                    child: Text(
                      'Esta respuesta no contiene campos rellenados.',
                    ),
                  ),
                ]
              : answers
                    .map(
                      (answer) => _DetailField(
                        label: answer.label,
                        value: _formatFormValue(answer.value),
                      ),
                    )
                    .toList(growable: false),
        ),
        if (name.isNotEmpty ||
            submittedAt.isNotEmpty ||
            source.isNotEmpty ||
            relation.isNotEmpty) ...[
          const SizedBox(height: 12),
          _DetailSection(
            title: 'Información de la respuesta',
            icon: Icons.info_outline,
            color: AppColors.success,
            children: [
              if (name.isNotEmpty) _DetailField(label: 'Contacto', value: name),
              if (email.isNotEmpty) _DetailField(label: 'Correo', value: email),
              if (phone.isNotEmpty)
                _DetailField(label: 'Teléfono', value: phone),
              if (submittedAt.isNotEmpty)
                _DetailField(label: 'Recibida', value: submittedAt),
              if (source.isNotEmpty)
                _DetailField(label: 'Origen', value: source),
              if (relation.isNotEmpty)
                _DetailField(label: 'Vinculación', value: relation),
            ],
          ),
        ],
        const SizedBox(height: 24),
      ],
    );
  }
}

class _FormAnswer {
  const _FormAnswer({required this.label, required this.value});

  final String label;
  final dynamic value;
}

class _StaffTicketDetail extends StatelessWidget {
  const _StaffTicketDetail({required this.record});

  final Map<String, dynamic> record;

  @override
  Widget build(BuildContext context) {
    final email = _value(record, ['client_email', 'guest_email', 'email']);
    final phone = _value(record, [
      'client_phone',
      'guest_phone',
      'phone',
      'mobile',
    ]);
    final contactName = _value(record, ['client_name', 'guest_name']);
    final description = _firstNonEmpty(
      record,
      ['description', 'content', 'body', 'message', 'details'],
    );
    final messages = _ticketMessages(record);
    final status = _friendlyValue('status', '${record['status'] ?? ''}');
    final priority = _friendlyValue('priority', '${record['priority'] ?? ''}');
    final assignedTo = _value(record, ['assigned_to', 'owner_name']);
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        _DetailHeader(
          icon: Icons.confirmation_number_outlined,
          title: _recordTitle(record, 'Ticket'),
        ),
        if (email.isNotEmpty || phone.isNotEmpty) ...[
          const SizedBox(height: 12),
          _ContactActions(email: email, phone: phone),
        ],
        if (description.isNotEmpty) ...[
          const SizedBox(height: 12),
          _DetailSection(
            title: 'Solicitud',
            icon: Icons.chat_outlined,
            color: AppColors.accent,
            children: [_DetailField(label: 'Mensaje', value: description)],
          ),
        ],
        if (messages.isNotEmpty) ...[
          const SizedBox(height: 12),
          _DetailSection(
            title: 'Conversación',
            icon: Icons.forum_outlined,
            color: AppColors.success,
            children: messages
                .map(
                  (message) => _DetailField(
                    label: _ticketMessageLabel(message),
                    value: _ticketMessageText(message),
                  ),
                )
                .toList(growable: false),
          ),
        ],
        const SizedBox(height: 12),
        _DetailSection(
          title: 'Seguimiento',
          icon: Icons.flag_outlined,
          color: AppColors.warning,
          children: [
            if (status.isNotEmpty) _DetailField(label: 'Estado', value: status),
            if (priority.isNotEmpty)
              _DetailField(label: 'Prioridad', value: priority),
            if (assignedTo.isNotEmpty)
              _DetailField(label: 'Asignado a', value: assignedTo),
            if (contactName.isNotEmpty)
              _DetailField(label: 'Cliente', value: contactName),
            if (email.isNotEmpty) _DetailField(label: 'Correo', value: email),
            if (phone.isNotEmpty) _DetailField(label: 'Teléfono', value: phone),
          ],
        ),
        const SizedBox(height: 24),
      ],
    );
  }
}

class _ClientProfile extends StatelessWidget {
  const _ClientProfile({
    required this.record,
    required this.session,
    required this.contextRoute,
    required this.entityKind,
  });

  final Map<String, dynamic> record;
  final SessionData session;
  final String contextRoute;
  final String entityKind;

  @override
  Widget build(BuildContext context) {
    final name = _recordTitle(record, 'Cliente');
    final entityId = int.tryParse('${record['id'] ?? 0}') ?? 0;
    final email = _value(record, ['email']);
    final phone = _value(record, ['phone', 'mobile']);
    final stage = _value(record, ['lifecycle_stage', 'status']);
    final shown = <String>{
      'id',
      'name',
      'first_name',
      'last_name',
      'email',
      'phone',
      'mobile',
      'client_type',
      'prospect_type',
      'lifecycle_stage',
      'status',
      'dni',
      'nif',
      'cif',
      'country',
      'city',
      'province',
      'address',
      'postal_code',
      'marketing_consent_status',
      'created_at',
      'updated_at',
    };
    final additional = record.entries
        .where((entry) => !shown.contains(entry.key) && !_isEmpty(entry.value))
        .toList(growable: false);

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        _ClientHero(
          name: name,
          stage: stage,
          type: _value(record, ['client_type', 'prospect_type']),
        ),
        if (email.isNotEmpty || phone.isNotEmpty) ...[
          const SizedBox(height: 12),
          _ContactActions(email: email, phone: phone),
        ],
        const SizedBox(height: 12),
        _DetailSection(
          title: 'Contacto',
          icon: Icons.contact_phone_outlined,
          color: AppColors.accent,
          children: [
            if (email.isNotEmpty) _DetailField(label: 'Correo', value: email),
            if (phone.isNotEmpty) _DetailField(label: 'Teléfono', value: phone),
            _DetailField(label: 'Dirección', value: _joinedAddress(record)),
          ],
        ),
        const SizedBox(height: 12),
        _DetailSection(
          title: 'Perfil',
          icon: Icons.badge_outlined,
          color: AppColors.success,
          children: [
            _DetailField(
              label: 'Tipo de $entityKind',
              value: _value(record, ['client_type', 'prospect_type']),
            ),
            _DetailField(label: 'Estado', value: stage),
            _DetailField(
              label: 'NIF / DNI',
              value: _value(record, ['dni', 'nif', 'cif']),
            ),
            _DetailField(
              label: 'Consentimiento comercial',
              value: _value(record, ['marketing_consent_status']),
            ),
          ],
        ),
        const SizedBox(height: 12),
        if (entityId > 0)
          _EntityActivity(
            session: session,
            route: contextRoute,
            entityId: entityId,
            entityKind: entityKind,
          ),
        if (entityId > 0 && session.can('proposals', 'read')) ...[
          const SizedBox(height: 12),
          _EntityBudgets(
            session: session,
            entityId: entityId,
            entityKind: entityKind,
          ),
        ],
        const SizedBox(height: 12),
        _DetailSection(
          title: 'Registro',
          icon: Icons.schedule_outlined,
          color: AppColors.warning,
          children: [
            _DetailField(label: 'Identificador', value: _value(record, ['id'])),
            _DetailField(
              label: 'Creado',
              value: _value(record, ['created_at']),
            ),
            _DetailField(
              label: 'Actualizado',
              value: _value(record, ['updated_at']),
            ),
          ],
        ),
        if (additional.isNotEmpty) ...[
          const SizedBox(height: 12),
          _DetailSection(
            title: 'Información adicional',
            icon: Icons.notes_outlined,
            color: AppColors.accent,
            children: additional
                .map(
                  (entry) => _DetailField(
                    label: _label(entry.key),
                    value: _formatValue(entry.value),
                  ),
                )
                .toList(growable: false),
          ),
        ],
        const SizedBox(height: 24),
      ],
    );
  }
}

class _EntityBudgets extends StatefulWidget {
  const _EntityBudgets({
    required this.session,
    required this.entityId,
    required this.entityKind,
  });

  final SessionData session;
  final int entityId;
  final String entityKind;

  @override
  State<_EntityBudgets> createState() => _EntityBudgetsState();
}

class _EntityBudgetsState extends State<_EntityBudgets> {
  final _repository = const BudgetsRepository();
  late Future<List<Budget>> _budgets = _load();

  bool get _canWrite => widget.session.can('proposals', 'write');

  Future<List<Budget>> _load() => _repository.list(
    widget.session,
    clientId: widget.entityKind == 'cliente' ? widget.entityId : null,
    prospectId: widget.entityKind == 'prospecto' ? widget.entityId : null,
  );

  Future<void> _create() async {
    final budget = await showModalBottomSheet<Budget>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => BudgetCreateSheet(
        session: widget.session,
        repository: _repository,
        clientId: widget.entityKind == 'cliente' ? widget.entityId : null,
        prospectId: widget.entityKind == 'prospecto' ? widget.entityId : null,
      ),
    );
    if (budget == null || !mounted) return;
    final current = await _budgets;
    if (!mounted) return;
    setState(() => _budgets = Future.value([budget, ...current]));
  }

  Future<void> _open(Budget budget) async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => FutureBuilder<Budget>(
        future: _repository.detail(widget.session, budget.id),
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const SizedBox(
              height: 240,
              child: Center(child: CircularProgressIndicator()),
            );
          }
          if (snapshot.hasError) {
            return Padding(
              padding: const EdgeInsets.all(24),
              child: Text(snapshot.error.toString()),
            );
          }
          return BudgetDetailSheet(
            budget: snapshot.data ?? budget,
            session: widget.session,
            repository: _repository,
            canSend: _canWrite,
            canEdit: false,
          );
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<List<Budget>>(
    future: _budgets,
    builder: (context, snapshot) {
      final budgets = snapshot.data ?? const <Budget>[];
      if (snapshot.hasError && budgets.isEmpty && !_canWrite) {
        return const SizedBox.shrink();
      }
      return Card(
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: BorderSide(color: AppColors.success.withOpacity(0.22)),
        ),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Container(
                    width: 32,
                    height: 32,
                    decoration: BoxDecoration(
                      color: AppColors.success.withOpacity(0.13),
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: const Icon(
                      Icons.request_quote_outlined,
                      color: AppColors.success,
                      size: 18,
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      'Presupuestos',
                      style: Theme.of(context).textTheme.titleMedium?.copyWith(
                        color: AppColors.success,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                  if (_canWrite)
                    IconButton(
                      onPressed: _create,
                      icon: const Icon(Icons.add),
                      tooltip: 'Nuevo presupuesto',
                    ),
                ],
              ),
              if (snapshot.connectionState == ConnectionState.waiting) ...[
                const SizedBox(height: 16),
                const Center(child: CircularProgressIndicator()),
              ] else if (budgets.isEmpty) ...[
                const SizedBox(height: 10),
                const Text('No hay presupuestos vinculados.'),
              ] else ...[
                const SizedBox(height: 8),
                for (final budget in budgets.take(4))
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: Icon(
                      Icons.description_outlined,
                      color: _budgetStatusColor(budget.status),
                    ),
                    title: Text(
                      budget.title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                    subtitle: Text(
                      '${_budgetStatusLabel(budget.status)} · ${_budgetMoney(budget.total, budget.currency)}',
                    ),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: budget.isPendingSync ? null : () => _open(budget),
                  ),
                if (budgets.length > 4)
                  Text(
                    '+ ${budgets.length - 4} presupuestos más',
                    style: Theme.of(context).textTheme.labelMedium,
                  ),
              ],
            ],
          ),
        ),
      );
    },
  );
}

class _EntityActivity extends StatefulWidget {
  const _EntityActivity({
    required this.session,
    required this.route,
    required this.entityId,
    required this.entityKind,
  });

  final SessionData session;
  final String route;
  final int entityId;
  final String entityKind;

  @override
  State<_EntityActivity> createState() => _EntityActivityState();
}

class _EntityActivityState extends State<_EntityActivity> {
  late Future<Map<String, List<Map<String, dynamic>>>> _activity = _load();
  final List<Map<String, dynamic>> _localTasks = [];
  final List<Map<String, dynamic>> _localNotes = [];

  bool get _canCreateTask => widget.session.can('tasks', 'create');
  bool get _canCreateNote => widget.session.can('notes', 'create');

  Future<void> _createTask() async {
    final task = await showModalBottomSheet<Task>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => TaskCreateSheet(
        session: widget.session,
        clientId: widget.entityKind == 'cliente' ? widget.entityId : null,
        prospectId: widget.entityKind == 'prospecto' ? widget.entityId : null,
      ),
    );
    if (task == null || !mounted) return;
    setState(() {
      if (task.isPendingSync) {
        _localTasks.insert(0, {
          'title': task.title,
          'status': 'Pendiente de sincronización',
          'priority': task.priority,
        });
      } else {
        _activity = _load();
      }
    });
  }

  Future<void> _createNote() async {
    final note = await showModalBottomSheet<Note>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _EntityNoteSheet(
        session: widget.session,
        clientId: widget.entityKind == 'cliente' ? widget.entityId : null,
        prospectId: widget.entityKind == 'prospecto' ? widget.entityId : null,
      ),
    );
    if (note == null || !mounted) return;
    setState(() {
      if (note.isPendingSync) {
        _localNotes.insert(0, {
          'title': note.title,
          'category': 'Pendiente de sincronización',
        });
      } else {
        _activity = _load();
      }
    });
  }

  Future<Map<String, List<Map<String, dynamic>>>> _load() async {
    final payload = await CrmApi.requestJson(
      widget.session,
      route: widget.route,
      method: 'GET',
    );
    final data = payload['data'];
    if (data is! Map) return const {};

    List<Map<String, dynamic>> items(String key) {
      final rows = data[key];
      if (rows is! List) return const [];
      return rows
          .whereType<Map>()
          .map((row) => Map<String, dynamic>.from(row))
          .toList(growable: false);
    }

    return {
      'tasks': items('tasks'),
      'notes': items('notes'),
      'tickets': items('tickets'),
      'form_submissions': items('form_submissions'),
      'bookings': items('bookings'),
    };
  }

  Future<void> _openDetail({
    required Map<String, dynamic> row,
    required String route,
    required String title,
    required IconData icon,
  }) async {
    final id = int.tryParse('${row['id'] ?? ''}') ?? 0;
    if (id <= 0) return;
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => ReadOnlyRecordDetailScreen(
          session: widget.session,
          route: '$route/$id',
          title: title,
          icon: icon,
          initialRecord: row,
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) => FutureBuilder(
    future: _activity,
    builder: (context, snapshot) {
      if (snapshot.connectionState == ConnectionState.waiting) {
        return const Card(
          child: Padding(
            padding: EdgeInsets.all(18),
            child: Center(child: CircularProgressIndicator()),
          ),
        );
      }
      final activity =
          snapshot.data ?? const <String, List<Map<String, dynamic>>>{};
      final List<Map<String, dynamic>> tasks = [
        ..._localTasks,
        ...(activity['tasks'] ?? const <Map<String, dynamic>>[]),
      ];
      final List<Map<String, dynamic>> notes = [
        ..._localNotes,
        ...(activity['notes'] ?? const <Map<String, dynamic>>[]),
      ];
      final List<Map<String, dynamic>> tickets =
          activity['tickets'] ?? const <Map<String, dynamic>>[];
      final List<Map<String, dynamic>> formSubmissions =
          activity['form_submissions'] ?? const <Map<String, dynamic>>[];
      final List<Map<String, dynamic>> bookings =
          activity['bookings'] ?? const <Map<String, dynamic>>[];
      final hasActions = _canCreateTask || _canCreateNote;
      final hasRecords =
          tasks.isNotEmpty ||
          notes.isNotEmpty ||
          tickets.isNotEmpty ||
          formSubmissions.isNotEmpty ||
          bookings.isNotEmpty;
      if (!hasActions && !hasRecords) {
        return const SizedBox.shrink();
      }

      return Card(
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: BorderSide(color: AppColors.accent.withOpacity(0.22)),
        ),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Container(
                    width: 32,
                    height: 32,
                    decoration: BoxDecoration(
                      color: AppColors.accent.withOpacity(0.13),
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: const Icon(
                      Icons.timeline_outlined,
                      color: AppColors.accent,
                      size: 18,
                    ),
                  ),
                  const SizedBox(width: 10),
                  Text(
                    'Actividad vinculada',
                    style: Theme.of(context).textTheme.titleMedium?.copyWith(
                      color: AppColors.accent,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              if (hasActions)
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    if (_canCreateTask)
                      OutlinedButton.icon(
                        onPressed: _createTask,
                        icon: const Icon(Icons.add_task, size: 18),
                        label: const Text('Nueva tarea'),
                      ),
                    if (_canCreateNote)
                      OutlinedButton.icon(
                        onPressed: _createNote,
                        icon: const Icon(Icons.note_add_outlined, size: 18),
                        label: const Text('Nueva nota'),
                      ),
                  ],
                ),
              if (hasActions && hasRecords) const SizedBox(height: 6),
              if (!hasRecords)
                const Text('Todavía no hay actividad vinculada.'),
              if (tasks.isNotEmpty)
                _ActivityGroup(
                  icon: Icons.check_circle_outline,
                  title: 'Tareas',
                  color: AppColors.success,
                  rows: tasks,
                  onTap: (row) => _openDetail(
                    row: row,
                    route: '/staff/tasks',
                    title: 'Tarea',
                    icon: Icons.task_alt_outlined,
                  ),
                ),
              if (notes.isNotEmpty)
                _ActivityGroup(
                  icon: Icons.sticky_note_2_outlined,
                  title: 'Notas',
                  color: AppColors.warning,
                  rows: notes,
                  onTap: (row) => _openDetail(
                    row: row,
                    route: '/staff/notes',
                    title: 'Nota',
                    icon: Icons.sticky_note_2_outlined,
                  ),
                ),
              if (tickets.isNotEmpty)
                _ActivityGroup(
                  icon: Icons.confirmation_number_outlined,
                  title: 'Tickets',
                  color: AppColors.danger,
                  rows: tickets,
                  onTap: (row) => _openDetail(
                    row: row,
                    route: '/staff/tickets',
                    title: 'Ticket',
                    icon: Icons.confirmation_number_outlined,
                  ),
                ),
              if (formSubmissions.isNotEmpty)
                _ActivityGroup(
                  icon: Icons.assignment_outlined,
                  title: 'Respuestas de formulario',
                  color: AppColors.accent,
                  rows: formSubmissions,
                  onTap: (row) => _openDetail(
                    row: row,
                    route: '/staff/form-submissions',
                    title: 'Respuesta de formulario',
                    icon: Icons.assignment_outlined,
                  ),
                ),
              if (bookings.isNotEmpty)
                _ActivityGroup(
                  icon: Icons.event_available_outlined,
                  title: 'Citas y reservas',
                  color: AppColors.success,
                  rows: bookings,
                  onTap: (row) => _openDetail(
                    row: row,
                    route: '/staff/bookings',
                    title: 'Cita o reserva',
                    icon: Icons.event_available_outlined,
                  ),
                ),
            ],
          ),
        ),
      );
    },
  );
}

class _EntityNoteSheet extends StatefulWidget {
  const _EntityNoteSheet({
    required this.session,
    this.clientId,
    this.prospectId,
  });

  final SessionData session;
  final int? clientId;
  final int? prospectId;

  @override
  State<_EntityNoteSheet> createState() => _EntityNoteSheetState();
}

class _EntityNoteSheetState extends State<_EntityNoteSheet> {
  final _title = TextEditingController();
  final _content = TextEditingController();
  final _repository = const NotesRepository();
  bool _saving = false;
  String? _error;

  @override
  void dispose() {
    _title.dispose();
    _content.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    final title = _title.text.trim();
    final content = _content.text.trim();
    if (title.isEmpty || content.isEmpty) {
      setState(() => _error = 'Indica un título y el contenido.');
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final note = await _repository.create(
        widget.session,
        title: title,
        content: content,
        category: 'General',
        clientId: widget.clientId,
        prospectId: widget.prospectId,
      );
      if (mounted) Navigator.of(context).pop(note);
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) => SafeArea(
    child: Padding(
      padding: EdgeInsets.fromLTRB(
        20,
        8,
        20,
        20 + MediaQuery.viewInsetsOf(context).bottom,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('Nueva nota', style: Theme.of(context).textTheme.headlineSmall),
          const SizedBox(height: 16),
          TextField(
            controller: _title,
            autofocus: true,
            textInputAction: TextInputAction.next,
            decoration: const InputDecoration(labelText: 'Título'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _content,
            minLines: 4,
            maxLines: 8,
            decoration: const InputDecoration(labelText: 'Contenido'),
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
                : const Icon(Icons.save_outlined),
            label: Text(_saving ? 'Guardando...' : 'Guardar nota'),
            style: FilledButton.styleFrom(
              minimumSize: const Size.fromHeight(52),
            ),
          ),
        ],
      ),
    ),
  );
}

class _ActivityGroup extends StatelessWidget {
  const _ActivityGroup({
    required this.icon,
    required this.title,
    required this.color,
    required this.rows,
    this.onTap,
  });

  final IconData icon;
  final String title;
  final Color color;
  final List<Map<String, dynamic>> rows;
  final void Function(Map<String, dynamic> row)? onTap;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 8),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Icon(icon, size: 16, color: color),
            const SizedBox(width: 6),
            Text(
              '$title (${rows.length})',
              style: Theme.of(context).textTheme.labelLarge?.copyWith(
                color: color,
                fontWeight: FontWeight.w800,
              ),
            ),
          ],
        ),
        const SizedBox(height: 4),
        for (final row in rows.take(3))
          InkWell(
            onTap: onTap == null ? null : () => onTap!(row),
            borderRadius: BorderRadius.circular(8),
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: 5, horizontal: 2),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      '${_activityTitle(row)}${_activityMeta(row).isEmpty ? '' : ' · ${_activityMeta(row)}'}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: Theme.of(context).textTheme.bodyMedium,
                    ),
                  ),
                  if (onTap != null)
                    Icon(Icons.chevron_right, size: 18, color: color),
                ],
              ),
            ),
          ),
        if (rows.length > 3)
          Text(
            '+ ${rows.length - 3} más',
            style: Theme.of(context).textTheme.labelMedium,
          ),
      ],
    ),
  );
}

class _ClientHero extends StatelessWidget {
  const _ClientHero({
    required this.name,
    required this.stage,
    required this.type,
  });

  final String name;
  final String stage;
  final String type;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(20),
    decoration: BoxDecoration(
      color: Theme.of(context).colorScheme.surfaceContainerHighest,
      borderRadius: BorderRadius.circular(20),
      border: Border.all(color: AppColors.accent.withOpacity(0.28)),
    ),
    child: Row(
      children: [
        CircleAvatar(
          radius: 30,
          backgroundColor: AppColors.accent.withOpacity(0.16),
          child: const Icon(
            Icons.groups_2_outlined,
            color: AppColors.accent,
            size: 30,
          ),
        ),
        const SizedBox(width: 16),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                name,
                style: Theme.of(context).textTheme.headlineSmall?.copyWith(
                  fontWeight: FontWeight.w800,
                ),
              ),
              if (type.isNotEmpty) ...[
                const SizedBox(height: 5),
                Text(type, style: Theme.of(context).textTheme.bodyMedium),
              ],
              if (stage.isNotEmpty) ...[
                const SizedBox(height: 10),
                _StatusBadge(value: stage),
              ],
            ],
          ),
        ),
      ],
    ),
  );
}

class _ContactActions extends StatelessWidget {
  const _ContactActions({required this.email, required this.phone});

  final String email;
  final String phone;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(12),
      child: Wrap(
        spacing: 10,
        runSpacing: 10,
        children: [
          if (phone.isNotEmpty)
            _ContactAction(
              icon: Icons.call_outlined,
              label: 'Llamar',
              uri: Uri(scheme: 'tel', path: phone.replaceAll(' ', '')),
            ),
          if (phone.isNotEmpty)
            _ContactAction(
              icon: Icons.chat_bubble_outline,
              label: 'WhatsApp',
              uri: Uri.parse(
                'https://wa.me/${phone.replaceAll(RegExp(r'[^0-9]'), '')}',
              ),
            ),
          if (email.isNotEmpty)
            _ContactAction(
              icon: Icons.email_outlined,
              label: 'Correo',
              uri: Uri(scheme: 'mailto', path: email),
            ),
        ],
      ),
    ),
  );
}

class _ContactAction extends StatelessWidget {
  const _ContactAction({
    required this.icon,
    required this.label,
    required this.uri,
  });

  final IconData icon;
  final String label;
  final Uri uri;

  @override
  Widget build(BuildContext context) => OutlinedButton.icon(
    onPressed: () => launchUrl(uri, mode: LaunchMode.externalApplication),
    icon: Icon(icon, size: 18),
    label: Text(label),
  );
}

class _StatusBadge extends StatelessWidget {
  const _StatusBadge({required this.value});

  final String value;

  @override
  Widget build(BuildContext context) {
    final normalized = value.toLowerCase();
    final color =
        normalized.contains('activo') || normalized.contains('cliente')
        ? AppColors.success
        : normalized.contains('perdid') || normalized.contains('inactivo')
        ? AppColors.danger
        : AppColors.warning;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: color.withOpacity(0.13),
        borderRadius: BorderRadius.circular(99),
      ),
      child: Text(
        value,
        style: TextStyle(color: color, fontWeight: FontWeight.w700),
      ),
    );
  }
}

class _DetailSection extends StatelessWidget {
  const _DetailSection({
    required this.title,
    required this.icon,
    required this.color,
    required this.children,
  });

  final String title;
  final IconData icon;
  final Color color;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final visible = children
        .whereType<_DetailField>()
        .where((field) => field.value.isNotEmpty)
        .toList();
    if (visible.isEmpty) return const SizedBox.shrink();
    return Card(
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(16),
        side: BorderSide(color: color.withOpacity(0.22)),
      ),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Container(
                  width: 32,
                  height: 32,
                  decoration: BoxDecoration(
                    color: color.withOpacity(0.13),
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: Icon(icon, size: 18, color: color),
                ),
                const SizedBox(width: 10),
                Text(
                  title,
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(
                    color: color,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 8),
            ...visible,
          ],
        ),
      ),
    );
  }
}

class _DetailHeader extends StatelessWidget {
  const _DetailHeader({required this.icon, required this.title});

  final IconData icon;
  final String title;

  @override
  Widget build(BuildContext context) => Card(
    color: Theme.of(context).colorScheme.surfaceContainerHighest,
    child: Padding(
      padding: const EdgeInsets.all(18),
      child: Row(
        children: [
          Icon(icon, size: 30, color: AppColors.accent),
          const SizedBox(width: 14),
          Expanded(
            child: Text(
              title,
              style: Theme.of(
                context,
              ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
            ),
          ),
        ],
      ),
    ),
  );
}

class _DetailField extends StatelessWidget {
  const _DetailField({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 8),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                label,
                style: Theme.of(context).textTheme.labelMedium,
              ),
            ),
            if (_isAddressLabel(label) && value.isNotEmpty)
              IconButton(
                tooltip: 'Abrir en el mapa',
                icon: const Icon(Icons.map_outlined, size: 19),
                onPressed: () => launchUrl(
                  Uri.https('www.google.com', '/maps/search/', {
                    'api': '1',
                    'query': value,
                  }),
                  mode: LaunchMode.externalApplication,
                ),
              ),
          ],
        ),
        const SizedBox(height: 3),
        ActionableText(value),
      ],
    ),
  );
}

class _FieldGroup {
  const _FieldGroup({
    required this.title,
    required this.icon,
    required this.color,
    required this.entries,
  });

  final String title;
  final IconData icon;
  final Color color;
  final List<MapEntry<String, dynamic>> entries;
}

List<_FieldGroup> _groupRecordFields(Map<String, dynamic> record) {
  final source = record.entries
      .where((entry) => !_isEmpty(entry.value) && !_isTechnicalField(entry.key))
      .toList(growable: false);
  final used = <String>{'id', 'name', 'title', 'subject', 'guest_name'};
  List<MapEntry<String, dynamic>> take(Iterable<String> keys) {
    final keySet = keys.toSet();
    final result = source
        .where(
          (entry) => keySet.contains(entry.key) && !used.contains(entry.key),
        )
        .toList(growable: false);
    used.addAll(result.map((entry) => entry.key));
    return result;
  }

  final groups = <_FieldGroup>[];
  void add(
    String title,
    IconData icon,
    Color color,
    List<MapEntry<String, dynamic>> entries,
  ) {
    if (entries.isNotEmpty) {
      groups.add(
        _FieldGroup(title: title, icon: icon, color: color, entries: entries),
      );
    }
  }

  add(
    'Estado y seguimiento',
    Icons.flag_outlined,
    AppColors.warning,
    take([
      'status',
      'priority',
      'lifecycle_stage',
      'stage',
      'followup_status',
      'assigned_to',
      'owner_name',
    ]),
  );
  add(
    'Contacto',
    Icons.contact_phone_outlined,
    AppColors.accent,
    take([
      'email',
      'phone',
      'mobile',
      'guest_email',
      'guest_phone',
      'client_name',
      'prospect_name',
      'submitter_name',
      'submitter_email',
    ]),
  );
  add(
    'Planificación',
    Icons.schedule_outlined,
    AppColors.success,
    take([
      'start_at',
      'end_at',
      'starts_at',
      'ends_at',
      'due_at',
      'scheduled_for',
      'created_at',
      'updated_at',
    ]),
  );
  add(
    'Contenido',
    Icons.notes_outlined,
    AppColors.accent,
    take([
      'description',
      'content',
      'notes',
      'body',
      'message',
      'service_description',
      'response_data',
      'answers',
    ]),
  );
  add(
    'Relaciones',
    Icons.account_tree_outlined,
    AppColors.success,
    take([
      'client_id',
      'prospect_id',
      'service_name',
      'form_name',
      'resource_name',
      'resource_group_name',
      'ticket_number',
      'relation_status',
      'source_label',
    ]),
  );
  final remaining = source
      .where((entry) => !used.contains(entry.key))
      .toList(growable: false);
  add('Información adicional', Icons.info_outline, AppColors.accent, remaining);
  return groups;
}

String _activityMeta(Map<String, dynamic> row) {
  for (final key in [
    'status',
    'category',
    'priority',
    'starts_at',
    'submitted_at',
    'due_at',
    'updated_at',
  ]) {
    final value = '${row[key] ?? ''}'.trim();
    if (value.isNotEmpty) return UiText.value(key, value);
  }
  return '';
}

String _activityTitle(Map<String, dynamic> row) {
  for (final key in [
    'title',
    'form_name',
    'service_name',
    'guest_name',
    'submitter_name',
  ]) {
    final value = '${row[key] ?? ''}'.trim();
    if (value.isNotEmpty) return value;
  }
  return 'Sin título';
}

Color _budgetStatusColor(String status) {
  final normalized = status.toLowerCase();
  if (normalized.contains('accepted') || normalized.contains('acept')) {
    return AppColors.success;
  }
  if (normalized.contains('reject') || normalized.contains('cancel')) {
    return AppColors.danger;
  }
  return AppColors.warning;
}

String _budgetStatusLabel(String status) {
  switch (status.toLowerCase()) {
    case 'draft':
      return 'Borrador';
    case 'sent':
      return 'Enviado';
    case 'accepted':
      return 'Aceptado';
    case 'rejected':
      return 'Rechazado';
    case 'pending_sync':
    case 'pendiente_sincronizacion':
      return 'Pendiente de sincronización';
    default:
      return status.isEmpty ? 'Sin estado' : status;
  }
}

String _budgetMoney(double amount, String currency) =>
    '${amount.toStringAsFixed(2)} ${currency.trim().isEmpty ? 'EUR' : currency}';

String _value(Map<String, dynamic> record, List<String> keys) {
  for (final key in keys) {
    final value = '${record[key] ?? ''}'.trim();
    if (value.isNotEmpty) return value;
  }
  return '';
}

String _joinedAddress(Map<String, dynamic> record) => [
  _value(record, ['address']),
  _value(record, ['postal_code']),
  _value(record, ['city']),
  _value(record, ['province']),
  _value(record, ['country']),
].where((value) => value.isNotEmpty).join(', ');

String _recordTitle(Map<String, dynamic> record, String fallback) {
  for (final key in [
    'name',
    'title',
    'guest_name',
    'submitter_name',
    'email',
  ]) {
    final value = '${record[key] ?? ''}'.trim();
    if (value.isNotEmpty) return value;
  }
  return fallback;
}

String _label(String key) {
  return UiText.fieldLabel(key);
}

bool _isEmpty(dynamic value) =>
    value == null ||
    value == '' ||
    (value is List && value.isEmpty) ||
    (value is Map && value.isEmpty);

bool _isTechnicalField(String key) => UiText.isTechnicalField(key);

bool _isAddressLabel(String label) {
  final normalized = label.toLowerCase();
  return normalized.contains('dirección') ||
      normalized.contains('direccion') ||
      normalized.contains('address');
}

bool _isFormSubmission(Map<String, dynamic> record) =>
    record.containsKey('schema_snapshot') ||
    record.containsKey('response_data') ||
    record.containsKey('submitter_profile');

String _formatValue(dynamic value, {String? key}) {
  if (key != null && value is! Map && value is! List) {
    return _friendlyValue(key, '$value');
  }
  if (value is Map || value is List) {
    return const JsonEncoder.withIndent('  ').convert(value);
  }
  final raw = '$value'.trim();
  if ((raw.startsWith('{') && raw.endsWith('}')) ||
      (raw.startsWith('[') && raw.endsWith(']'))) {
    try {
      return const JsonEncoder.withIndent('  ').convert(jsonDecode(raw));
    } catch (_) {}
  }
  return raw;
}

String _friendlyValue(String key, String value) {
  return UiText.value(key, value);
}

String _formatDateValue(dynamic value) {
  return UiText.dateTime(value ?? '');
}

List<_FormAnswer> _formAnswers(Map<String, dynamic> record) {
  final values = _formResponseValues(record);
  final answers = <_FormAnswer>[];
  final used = <String>{};
  for (final field in _formSchema(record)) {
    final type = '${field['type'] ?? ''}'.toLowerCase();
    if (const {'info', 'heading', 'section', 'divider'}.contains(type))
      continue;
    final keys = [field['id'], field['name'], field['key']]
        .map((value) => '${value ?? ''}'.trim())
        .where((value) => value.isNotEmpty);
    final key = keys.firstWhere(values.containsKey, orElse: () => '');
    final value = key.isEmpty ? field['value'] : values[key];
    if (_isEmpty(value)) continue;
    if (key.isNotEmpty) used.add(key);
    final label = '${field['label'] ?? field['title'] ?? field['name'] ?? key}'
        .trim();
    answers.add(
      _FormAnswer(
        label: label.isEmpty ? 'Respuesta' : label,
        value: _unwrapFormValue(value),
      ),
    );
  }
  for (final entry in values.entries) {
    if (used.contains(entry.key) ||
        _isTechnicalField(entry.key) ||
        _isEmpty(entry.value)) {
      continue;
    }
    answers.add(
      _FormAnswer(
        label: _label(entry.key),
        value: _unwrapFormValue(entry.value),
      ),
    );
  }
  return answers;
}

List<Map<String, dynamic>> _formSchema(Map<String, dynamic> record) {
  for (final key in ['schema_snapshot', 'schema']) {
    final decoded = _decodeStructured(record[key]);
    final fields = decoded is Map
        ? decoded['fields'] ?? decoded['schema']
        : decoded;
    if (fields is List) {
      return fields
          .whereType<Map>()
          .map((field) => Map<String, dynamic>.from(field))
          .toList(growable: false);
    }
  }
  return const [];
}

Map<String, dynamic> _formResponseValues(Map<String, dynamic> record) {
  final values = <String, dynamic>{};
  for (final key in ['response_data', 'answers', 'values', 'data']) {
    final decoded = _decodeStructured(record[key]);
    if (decoded is! Map) continue;
    for (final nestedKey in ['answers', 'values', 'data']) {
      final nested = _decodeStructured(decoded[nestedKey]);
      if (nested is Map) values.addAll(Map<String, dynamic>.from(nested));
    }
    values.addAll(Map<String, dynamic>.from(decoded));
  }
  return values;
}

dynamic _decodeStructured(dynamic value) {
  if (value is Map || value is List) return value;
  if (value is! String) return null;
  final raw = value.trim();
  if (raw.isEmpty) return null;
  try {
    return jsonDecode(raw);
  } catch (_) {
    return null;
  }
}

dynamic _unwrapFormValue(dynamic value) {
  if (value is! Map) return value;
  for (final key in ['label', 'value', 'text', 'answer']) {
    if (!_isEmpty(value[key])) return value[key];
  }
  return value.values.where((item) => !_isEmpty(item)).toList(growable: false);
}

String _formatFormValue(dynamic value) {
  if (value is List) {
    return value
        .map(_formatFormValue)
        .where((item) => item.isNotEmpty)
        .join(', ');
  }
  if (value is Map) {
    return value.values
        .map(_formatFormValue)
        .where((item) => item.isNotEmpty)
        .join(', ');
  }
  return '$value'.trim();
}

String _firstNonEmpty(Map<String, dynamic> record, List<String> keys) {
  for (final key in keys) {
    final value = '${record[key] ?? ''}'.trim();
    if (value.isNotEmpty) return value;
  }
  return '';
}

List<Map<String, dynamic>> _ticketMessages(Map<String, dynamic> record) {
  for (final key in ['messages', 'replies', 'comments', 'thread']) {
    final rows = _decodeStructured(record[key]);
    if (rows is List) {
      return rows
          .whereType<Map>()
          .map((row) => Map<String, dynamic>.from(row))
          .where((row) => _ticketMessageText(row).isNotEmpty)
          .toList(growable: false);
    }
  }
  return const [];
}

String _ticketMessageText(Map<String, dynamic> message) => _firstNonEmpty(
  message,
  ['message', 'content', 'body', 'text', 'description'],
);

String _ticketMessageLabel(Map<String, dynamic> message) {
  final sender = _firstNonEmpty(
    message,
    ['staff_name', 'author_name', 'sender_name', 'user_name', 'name'],
  );
  final isStaffReply = message['is_staff_reply'] == 1 ||
      message['is_staff_reply'] == true ||
      message['is_staff_reply'] == '1';
  final sentAt = _formatDateValue(
    message['created_at'] ?? message['sent_at'] ?? message['date'],
  );
  return [sender.isEmpty ? (isStaffReply ? 'Equipo' : 'Cliente') : sender, sentAt]
      .where((value) => value.isNotEmpty)
      .join(' · ');
}
