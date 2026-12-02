import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/cached_collection_store.dart';
import '../../core/services/mutation_outbox.dart';
import 'note.dart';

class NotesRepository {
  const NotesRepository({
    this.cache = const CachedCollectionStore(),
    this.outbox = const MutationOutbox(),
  });

  final CachedCollectionStore cache;
  final MutationOutbox outbox;

  Future<List<Note>> list(SessionData session) async =>
      (await load(session)).items;

  Future<CachedCollectionLoad<Note>> load(SessionData session) async {
    try {
      final payload = await CrmApi.requestJson(
        session,
        route: '/staff/notes?limit=100',
        method: 'GET',
      );
      final items = _maps(payload['items'] ?? payload['data']);
      await cache.write(session, 'notes', items);
      return CachedCollectionLoad(
        items: await _mergePending(session, _decode(items)),
      );
    } on CrmApiException catch (error) {
      if (error.kind == CrmApiErrorKind.network ||
          error.kind == CrmApiErrorKind.timeout) {
        final snapshot = await cache.readSnapshot(session, 'notes');
        return CachedCollectionLoad(
          items: await _mergePending(
            session,
            _decode(snapshot?.items ?? const []),
          ),
          isCached: true,
          savedAt: snapshot?.savedAt,
        );
      }
      rethrow;
    }
  }

  Future<Note> show(SessionData session, int id) async {
    final key = 'note_$id';
    try {
      final payload = await CrmApi.requestJson(session, route: '/staff/notes/$id', method: 'GET');
      final data = payload['data'];
      if (data is! Map) throw const CrmApiException('El CRM no devolvió la nota.', kind: CrmApiErrorKind.invalidResponse);
      final row = Map<String, dynamic>.from(data);
      await cache.write(session, key, [row]);
      return Note.fromJson(row);
    } on CrmApiException catch (error) {
      if (!error.isTransient) rethrow;
      final rows = await cache.read(session, key);
      if (rows.isEmpty) rethrow;
      return Note.fromJson(rows.first);
    }
  }

  Future<Note> create(
    SessionData session, {
    required String title,
    required String content,
    required String category,
    int? clientId,
    int? prospectId,
    List<int> assigneeIds = const [],
  }) async {
    final body = {
      'title': title,
      'content': content,
      'category': category,
      'assignee_ids': assigneeIds,
      if ((clientId ?? 0) > 0) 'client_id': clientId,
      if ((prospectId ?? 0) > 0) 'prospect_id': prospectId,
    };
    final operationId = CrmApi.newClientOperationId();
    try {
      final payload = await CrmApi.requestJson(
        session,
        route: '/staff/notes',
        method: 'POST',
        body: body,
        idempotencyKey: operationId,
      );
      final data = payload['data'];
      if (data is! Map)
        throw const CrmApiException(
          'El CRM no devolvió la nota creada.',
          kind: CrmApiErrorKind.invalidResponse,
        );
      return Note.fromJson(Map<String, dynamic>.from(data));
    } on CrmApiException catch (error) {
      if (error.kind != CrmApiErrorKind.network &&
          error.kind != CrmApiErrorKind.timeout)
        rethrow;
      final pending = await outbox.enqueue(
        session,
        method: 'POST',
        route: '/staff/notes',
        body: body,
        operationId: operationId,
      );
      return Note.pending(
        localMutation: pending.localState,
        title: title,
        content: content,
        category: category,
      );
    }
  }

  Future<void> update(SessionData session, Note note) => CrmApi.requestJson(
    session,
    route: '/staff/notes/${note.id}',
    method: 'PUT',
    body: {
      'title': note.title,
      'content': note.content,
      'category': note.category,
      'assignee_ids': note.assignees
          .map((item) => item.id)
          .where((id) => id > 0)
          .toList(),
    },
  );

  List<Note> _decode(List<Map<String, dynamic>> items) => items
      .map(Note.fromJson)
      .where((note) => note.id > 0)
      .toList(growable: false);

  List<Map<String, dynamic>> _maps(dynamic items) => items is List
      ? items
            .whereType<Map>()
            .map((item) => Map<String, dynamic>.from(item))
            .toList(growable: false)
      : const [];

  Future<List<Note>> _mergePending(
    SessionData session,
    List<Note> notes,
  ) async {
    final pending = await outbox.list(session);
    final local = pending
        .where((item) => item.method == 'POST' && item.route == '/staff/notes')
        .map(
          (item) => Note.pending(
            localMutation: item.localState,
            title: item.body['title']?.toString() ?? 'Nota sin título',
            content: item.body['content']?.toString() ?? '',
            category: item.body['category']?.toString() ?? 'General',
          ),
        );
    return [...local, ...notes];
  }
}
