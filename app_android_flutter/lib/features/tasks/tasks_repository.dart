import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/cached_collection_store.dart';
import '../../core/services/mutation_outbox.dart';
import 'task.dart';

class TasksRepository {
  const TasksRepository({
    this.cache = const CachedCollectionStore(),
    this.outbox = const MutationOutbox(),
  });

  final CachedCollectionStore cache;
  final MutationOutbox outbox;

  Future<List<Task>> list(SessionData session) async {
    return (await workspace(session)).tasks;
  }

  Future<TaskWorkspace> workspace(SessionData session) async {
    try {
      final payload = await CrmApi.requestJson(
        session,
        route: '/staff/tasks?limit=100',
        method: 'GET',
      );
      final items = _maps(payload['items'] ?? payload['data']);
      await cache.write(session, 'tasks', items);
      return TaskWorkspace(
        tasks: await _mergePending(session, _decode(items)),
        steps: _steps(payload['steps']),
      );
    } on CrmApiException catch (error) {
      if (error.kind == CrmApiErrorKind.network ||
          error.kind == CrmApiErrorKind.timeout) {
        final snapshot = await cache.readSnapshot(session, 'tasks');
        final tasks = await _mergePending(
          session,
          _decode(snapshot?.items ?? const []),
        );
        return TaskWorkspace(
          tasks: tasks,
          steps: _fallbackSteps(tasks),
          isCached: true,
          savedAt: snapshot?.savedAt,
        );
      }
      rethrow;
    }
  }

  Future<void> complete(SessionData session, Task task) async {
    await CrmApi.requestJson(
      session,
      route: '/staff/tasks/${task.id}/complete',
      method: 'POST',
    );
  }

  Future<Task> moveToStep(
    SessionData session,
    Task task,
    TaskFlowStep step,
  ) async {
    final payload = await CrmApi.requestJson(
      session,
      route: '/staff/tasks/${task.id}/step',
      method: 'PATCH',
      body: {'step_id': step.id},
    );
    final data = payload['data'];
    final row = data is Map
        ? Map<String, dynamic>.from(data)
        : const <String, dynamic>{};
    return task.copyWith(
      status: row['status']?.toString() ?? task.status,
      stepId: int.tryParse(row['step_id']?.toString() ?? '') ?? step.id,
      stepName: row['step_name']?.toString() ?? step.name,
    );
  }

  Future<Task> update(
    SessionData session,
    Task task, {
    required String title,
    required String description,
    required String priority,
    DateTime? startAt,
    DateTime? dueAt,
    List<int>? assigneeIds,
  }) async {
    final payload = await CrmApi.requestJson(
      session,
      route: '/staff/tasks/${task.id}',
      method: 'PUT',
      body: {
        'title': title,
        'description': description,
        'priority': priority,
        'start_at': startAt?.toIso8601String() ?? '',
        'due_at': dueAt?.toIso8601String() ?? '',
        if (assigneeIds != null) 'assignee_ids': assigneeIds,
      },
    );
    final data = payload['data'];
    final row = data is Map
        ? Map<String, dynamic>.from(data)
        : const <String, dynamic>{};
    return Task.fromJson({
      ...row,
      'status': task.status,
      'step_id': task.stepId,
      'step_name': task.stepName,
      'labels': task.labels
          .map((item) => {'name': item.name, 'color': item.color})
          .toList(),
      'assignees': task.assignees
          .map((item) => {'id': item.id, 'name': item.name})
          .toList(),
    });
  }

  Future<Task> create(
    SessionData session, {
    required String title,
    required String description,
    required String priority,
    int? clientId,
    int? prospectId,
    DateTime? startAt,
    DateTime? dueAt,
    List<int> assigneeIds = const [],
  }) async {
    final body = {
      'title': title,
      'description': description,
      'priority': priority,
      'start_at': startAt?.toIso8601String() ?? '',
      'due_at': dueAt?.toIso8601String() ?? '',
      'assignee_ids': assigneeIds,
      if ((clientId ?? 0) > 0) 'client_id': clientId,
      if ((prospectId ?? 0) > 0) 'prospect_id': prospectId,
    };
    final operationId = CrmApi.newClientOperationId();
    try {
      final payload = await CrmApi.requestJson(
        session,
        route: '/staff/tasks',
        method: 'POST',
        body: body,
        idempotencyKey: operationId,
      );
      final data = payload['data'];
      if (data is! Map)
        throw const CrmApiException(
        'El CRM no devolvió la tarea creada.',
          kind: CrmApiErrorKind.invalidResponse,
        );
      return Task.fromJson(Map<String, dynamic>.from(data));
    } on CrmApiException catch (error) {
      if (error.kind != CrmApiErrorKind.network &&
          error.kind != CrmApiErrorKind.timeout)
        rethrow;
      final pending = await outbox.enqueue(
        session,
        method: 'POST',
        route: '/staff/tasks',
        body: body,
        operationId: operationId,
      );
      return Task.pending(
        localMutation: pending.localState,
        title: title,
        description: description,
        priority: priority,
      );
    }
  }

  Future<List<Task>> _mergePending(
    SessionData session,
    List<Task> tasks,
  ) async {
    final pending = await outbox.list(session);
    final local = pending
        .where((item) => item.method == 'POST' && item.route == '/staff/tasks')
        .map(
          (item) => Task.pending(
            localMutation: item.localState,
            title: item.body['title']?.toString() ?? 'Tarea sin título',
            description: item.body['description']?.toString() ?? '',
            priority: item.body['priority']?.toString() ?? 'media',
          ),
        );
    return [...local, ...tasks];
  }

  List<Task> _decode(List<Map<String, dynamic>> items) => items
      .map(Task.fromJson)
      .where((task) => task.id > 0)
      .toList(growable: false);

  List<Map<String, dynamic>> _maps(dynamic items) => items is List
      ? items
            .whereType<Map>()
            .map((item) => Map<String, dynamic>.from(item))
            .toList(growable: false)
      : const [];

  List<TaskFlowStep> _steps(dynamic value) => value is List
      ? value
            .whereType<Map>()
            .map(
              (item) => TaskFlowStep.fromJson(Map<String, dynamic>.from(item)),
            )
            .where((step) => step.id > 0)
            .toList(growable: false)
      : const [];

  List<TaskFlowStep> _fallbackSteps(List<Task> tasks) {
    final names = <String>{};
    for (final task in tasks) {
      if ((task.stepName ?? '').trim().isNotEmpty)
        names.add(task.stepName!.trim());
    }
    return names
        .toList()
        .asMap()
        .entries
        .map(
          (entry) => TaskFlowStep(
            id: -(entry.key + 1),
            name: entry.value,
            order: entry.key,
          ),
        )
        .toList(growable: false);
  }
}
