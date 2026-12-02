import '../../core/models/local_mutation_state.dart';

class Note {
  const Note({
    required this.id,
    required this.title,
    required this.content,
    required this.category,
    this.assignees = const [],
    this.localMutation,
  });

  final int id;
  final String title;
  final String content;
  final String category;
  final List<NoteAssignee> assignees;
  final LocalMutationState? localMutation;

  String? get localOperationId => localMutation?.operationId;
  bool get isPendingSync => localMutation != null;

  factory Note.pending({
    required LocalMutationState localMutation,
    required String title,
    required String content,
    required String category,
  }) => Note(
    id: 0,
    title: title,
    content: content,
    category: category,
    localMutation: localMutation,
  );

  factory Note.fromJson(Map<String, dynamic> json) => Note(
    id: int.tryParse('${json['id'] ?? ''}') ?? 0,
    title: '${json['title'] ?? 'Nota sin título'}',
    content: '${json['content'] ?? ''}',
    category: '${json['category'] ?? 'General'}',
    assignees: json['assignees'] is List
        ? (json['assignees'] as List)
              .whereType<Map>()
              .map(
                (row) => NoteAssignee.fromJson(Map<String, dynamic>.from(row)),
              )
              .toList(growable: false)
        : const [],
  );
}

class NoteAssignee {
  const NoteAssignee({required this.id, required this.name});
  final int id;
  final String name;

  factory NoteAssignee.fromJson(Map<String, dynamic> json) => NoteAssignee(
    id: int.tryParse('${json['id'] ?? ''}') ?? 0,
    name: '${json['name'] ?? 'Usuario'}',
  );
}
