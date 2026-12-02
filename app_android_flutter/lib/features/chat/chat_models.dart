class ChatChannel {
  const ChatChannel({
    required this.id,
    required this.name,
    required this.slug,
    required this.kind,
    required this.unreadCount,
    required this.canCreateTopic,
  });

  final int id;
  final String name;
  final String slug;
  final String kind;
  final int unreadCount;
  final bool canCreateTopic;

  factory ChatChannel.fromJson(Map<String, dynamic> json) {
    final permissions = json['permissions'];
    return ChatChannel(
      id: int.tryParse('${json['id'] ?? 0}') ?? 0,
      name: '${json['name'] ?? 'Canal'}',
      slug: '${json['slug'] ?? ''}',
      kind: '${json['channel_kind'] ?? 'team'}',
      unreadCount: int.tryParse('${json['unread_count'] ?? 0}') ?? 0,
      canCreateTopic:
          permissions is Map && permissions['can_create_topic'] == true,
    );
  }
}

class ChatTopic {
  const ChatTopic({
    required this.id,
    required this.channelId,
    required this.title,
    required this.status,
    required this.unreadCount,
    required this.lastMessageAt,
    required this.canPost,
  });

  final int id;
  final int channelId;
  final String title;
  final String status;
  final int unreadCount;
  final String lastMessageAt;
  final bool canPost;

  factory ChatTopic.fromJson(Map<String, dynamic> json) {
    final permissions = json['permissions'];
    return ChatTopic(
      id: int.tryParse('${json['id'] ?? 0}') ?? 0,
      channelId: int.tryParse('${json['channel_id'] ?? 0}') ?? 0,
      title: '${json['title'] ?? 'Conversación'}',
      status: '${json['status'] ?? 'open'}',
      unreadCount: int.tryParse('${json['unread_count'] ?? 0}') ?? 0,
      lastMessageAt: '${json['last_message_at'] ?? ''}',
      canPost: permissions is Map && permissions['can_post'] == true,
    );
  }
}

class ChatReference {
  const ChatReference({
    required this.entityType,
    required this.entityId,
    this.title = '',
  });

  final String entityType;
  final int entityId;
  final String title;

  factory ChatReference.fromJson(Map<String, dynamic> json) => ChatReference(
    entityType: '${json['entity_type'] ?? ''}',
    entityId: int.tryParse('${json['entity_id'] ?? 0}') ?? 0,
    title: '${json['label'] ?? json['entity_label'] ?? ''}',
  );

  String get label => title.isNotEmpty
      ? title
      : switch (entityType) {
          'task' => 'Tarea',
          'note' => 'Nota',
          'budget' => 'Presupuesto',
          'calendar_event' => 'Agenda',
          _ => 'Referencia',
        };
}

class ChatMessage {
  const ChatMessage({
    required this.id,
    required this.text,
    required this.createdAt,
    required this.senderUserId,
    required this.senderName,
    required this.references,
  });

  final int id;
  final String text;
  final String createdAt;
  final int senderUserId;
  final String senderName;
  final List<ChatReference> references;

  factory ChatMessage.fromJson(Map<String, dynamic> json) {
    final actor = json['actor'];
    final rawMentions = json['mentions'];
    return ChatMessage(
      id: int.tryParse('${json['id'] ?? 0}') ?? 0,
      text: '${json['body_text'] ?? ''}',
      createdAt: '${json['created_at'] ?? ''}',
      senderUserId: actor is Map ? int.tryParse('${actor['id'] ?? 0}') ?? 0 : 0,
      senderName: actor is Map ? '${actor['name'] ?? 'Usuario'}' : 'Usuario',
      references: rawMentions is List
          ? rawMentions
                .whereType<Map>()
                .map(
                  (item) =>
                      ChatReference.fromJson(Map<String, dynamic>.from(item)),
                )
                .where(
                  (item) =>
                      item.entityId > 0 &&
                      item.entityType.isNotEmpty &&
                      item.entityType != 'user',
                )
                .toList()
          : const [],
    );
  }
}

class ChatSnapshot {
  const ChatSnapshot({required this.channels, required this.topics});

  final List<ChatChannel> channels;
  final List<ChatTopic> topics;
}

class ChatConversation {
  const ChatConversation({required this.topic, required this.messages});

  final ChatTopic topic;
  final List<ChatMessage> messages;
}
