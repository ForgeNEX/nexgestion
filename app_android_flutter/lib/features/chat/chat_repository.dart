import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/cached_collection_store.dart';
import 'chat_models.dart';

class ChatRepository {
  const ChatRepository();
  static const _cache = CachedCollectionStore();

  Future<Map<String, dynamic>> _get(SessionData session, String route) async {
    final key = 'chat_$route';
    try {
      final payload = await CrmApi.requestJson(session, route: route, method: 'GET');
      await _cache.write(session, key, [payload]);
      return payload;
    } on CrmApiException catch (error) {
      if (!error.isTransient) rethrow;
      final rows = await _cache.read(session, key);
      if (rows.isEmpty) rethrow;
      return rows.first;
    }
  }

  Future<ChatSnapshot> snapshot(SessionData session, {int? channelId}) async {
    final payload = await _get(session, channelId == null
        ? '/staff/corechat/bootstrap'
        : '/staff/corechat/channels/$channelId/topics');
    return ChatSnapshot(
      channels: _items(payload['channels']).map(ChatChannel.fromJson).toList(),
      topics: _items(payload['topics']).map(ChatTopic.fromJson).toList(),
    );
  }

  Future<ChatConversation> topic(SessionData session, int topicId) async {
    final payload = await _get(session, '/staff/corechat/topics/$topicId');
    final rawTopic = payload['topic'];
    if (rawTopic is! Map) {
      throw const CrmApiException(
        'El CRM no devolvió la conversación de ChatCore.',
        kind: CrmApiErrorKind.invalidResponse,
      );
    }
    return ChatConversation(
      topic: ChatTopic.fromJson(Map<String, dynamic>.from(rawTopic)),
      messages: _items(payload['messages']).map(ChatMessage.fromJson).toList(),
    );
  }

  Future<ChatMessage> sendMessage(
    SessionData session, {
    required int topicId,
    required String message,
  }) async {
    final payload = await CrmApi.requestJson(
      session,
      route: '/staff/corechat/topics/$topicId/messages',
      method: 'POST',
      body: {'message': message},
    );
    final raw = payload['message'];
    if (raw is! Map) {
      throw const CrmApiException(
        'El CRM no devolvió el mensaje de ChatCore.',
        kind: CrmApiErrorKind.invalidResponse,
      );
    }
    return ChatMessage.fromJson(Map<String, dynamic>.from(raw));
  }

  Future<ChatTopic> createTopic(
    SessionData session, {
    required int channelId,
    required String title,
  }) async {
    final payload = await CrmApi.requestJson(
      session,
      route: '/staff/corechat/topics',
      method: 'POST',
      body: {'channel_id': channelId, 'title': title},
    );
    final raw = payload['topic'];
    if (raw is! Map) {
      throw const CrmApiException(
        'El CRM no devolvió la conversación creada.',
        kind: CrmApiErrorKind.invalidResponse,
      );
    }
    return ChatTopic.fromJson(Map<String, dynamic>.from(raw));
  }

  Future<Map<String, dynamic>> reference(
    SessionData session,
    ChatReference reference,
  ) async {
    final payload = await _get(session,
        '/staff/corechat/references/${reference.entityType}/${reference.entityId}');
    final data = payload['data'];
    if (data is! Map) {
      throw const CrmApiException(
        'El CRM no devolvió la referencia.',
        kind: CrmApiErrorKind.invalidResponse,
      );
    }
    return Map<String, dynamic>.from(data);
  }

  List<Map<String, dynamic>> _items(dynamic value) => value is List
      ? value
            .whereType<Map>()
            .map((item) => Map<String, dynamic>.from(item))
            .toList()
      : const [];
}
