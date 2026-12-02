import '../../core/models/local_mutation_state.dart';

class Task {
  const Task({
    required this.id,
    required this.title,
    required this.status,
    required this.priority,
    this.description,
    this.startAt,
    this.dueAt,
    this.createdAt,
    this.stepId,
    this.stepName,
    this.labels = const [],
    this.assignees = const [],
    this.localMutation,
  });

  final int id;
  final String title;
  final String status;
  final String priority;
  final String? description;
  final DateTime? startAt;
  final DateTime? dueAt;
  final DateTime? createdAt;
  final int? stepId;
  final String? stepName;
  final List<TaskLabel> labels;
  final List<TaskAssignee> assignees;
  final LocalMutationState? localMutation;

  String? get localOperationId => localMutation?.operationId;
  bool get isPendingSync => localMutation != null;

  bool get isDone =>
      status.toLowerCase() == 'realizada' ||
      status.toLowerCase() == 'completada';

  Task copyWith({String? status, int? stepId, String? stepName}) => Task(
    id: id,
    title: title,
    status: status ?? this.status,
    priority: priority,
    description: description,
    startAt: startAt,
    dueAt: dueAt,
    createdAt: createdAt,
    stepId: stepId ?? this.stepId,
    stepName: stepName ?? this.stepName,
    labels: labels,
    assignees: assignees,
    localMutation: localMutation,
  );

  factory Task.pending({
    required LocalMutationState localMutation,
    required String title,
    required String description,
    required String priority,
  }) => Task(
    id: 0,
    title: title,
    status: 'pendiente_sincronizacion',
    priority: priority,
    description: description,
    startAt: null,
    localMutation: localMutation,
  );

  factory Task.fromJson(Map<String, dynamic> json) {
    DateTime? date(String key) =>
        DateTime.tryParse(json[key]?.toString() ?? '');
    return Task(
      id: int.tryParse(json['id']?.toString() ?? '') ?? 0,
      title: json['title']?.toString().trim().isNotEmpty == true
          ? json['title'].toString().trim()
          : 'Tarea sin título',
      status: json['status']?.toString() ?? 'por_hacer',
      priority: json['priority']?.toString() ?? 'media',
      description: _plainText(json['description']?.toString() ?? ''),
      startAt: date('start_at'),
      dueAt: date('due_at'),
      createdAt: date('created_at'),
      stepId: int.tryParse(json['step_id']?.toString() ?? ''),
      stepName: json['step_name']?.toString(),
      labels: _items(json['labels']).map(TaskLabel.fromJson).toList(),
      assignees: _items(json['assignees']).map(TaskAssignee.fromJson).toList(),
    );
  }

  static List<Map<String, dynamic>> _items(dynamic value) => value is List
      ? value
            .whereType<Map>()
            .map((item) => Map<String, dynamic>.from(item))
            .toList()
      : const [];

  static String _plainText(String value) => value
      .replaceAll(RegExp(r'<[^>]*>'), ' ')
      .replaceAll('&nbsp;', ' ')
      .replaceAll('&amp;', '&')
      .replaceAll(RegExp(r'\s+'), ' ')
      .trim();
}

String taskStatusLabel(String value, {bool isDone = false}) {
  final normalized = value.trim().toLowerCase();
  if (isDone || normalized == 'realizada') return 'Completada';
  return switch (normalized) {
    'en_progreso' || 'in_progress' => 'En progreso',
    'por_hacer' || 'todo' || 'open' => 'Por hacer',
    'review' => 'En revisión',
    'pendiente_sincronizacion' || 'pending_sync' => 'Pendiente de sincronización',
    '' => 'Pendiente',
    _ => _taskHumanize(value),
  };
}

String taskPriorityLabel(String value) => switch (value.trim().toLowerCase()) {
  'high' || 'alta' => 'Alta',
  'medium' || 'media' => 'Media',
  'low' || 'baja' => 'Baja',
  '' || 'normal' => 'Normal',
  _ => _taskHumanize(value),
};

String _taskHumanize(String value) => value
    .trim()
    .replaceAll('_', ' ')
    .split(RegExp(r'\s+'))
    .where((word) => word.isNotEmpty)
    .map((word) => '${word[0].toUpperCase()}${word.substring(1).toLowerCase()}')
    .join(' ');

class TaskLabel {
  const TaskLabel({required this.name, required this.color});
  final String name;
  final String color;
  factory TaskLabel.fromJson(Map<String, dynamic> json) => TaskLabel(
    name: json['name']?.toString() ?? 'Etiqueta',
    color: json['color']?.toString() ?? '',
  );
}

class TaskAssignee {
  const TaskAssignee({required this.id, required this.name});
  final int id;
  final String name;
  factory TaskAssignee.fromJson(Map<String, dynamic> json) => TaskAssignee(
    id: int.tryParse('${json['id'] ?? ''}') ?? 0,
    name: json['name']?.toString() ?? 'Usuario',
  );
}

class TaskFlowStep {
  const TaskFlowStep({
    required this.id,
    required this.name,
    required this.order,
  });
  final int id;
  final String name;
  final int order;
  factory TaskFlowStep.fromJson(Map<String, dynamic> json) => TaskFlowStep(
    id: int.tryParse(json['id']?.toString() ?? '') ?? 0,
    name: json['name']?.toString() ?? 'Sin etapa',
    order: int.tryParse(json['sort_order']?.toString() ?? '') ?? 0,
  );
}

class TaskWorkspace {
  const TaskWorkspace({
    required this.tasks,
    required this.steps,
    this.isCached = false,
    this.savedAt,
  });
  final List<Task> tasks;
  final List<TaskFlowStep> steps;
  final bool isCached;
  final DateTime? savedAt;
}
