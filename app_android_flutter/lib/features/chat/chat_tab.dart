import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/operation_visuals.dart';
import 'chat_models.dart';
import 'chat_repository.dart';
import 'create_topic_sheet.dart';

class ChatTab extends StatefulWidget {
  const ChatTab({super.key, required this.session, required this.canPost});

  final SessionData session;
  final bool canPost;

  @override
  State<ChatTab> createState() => _ChatTabState();
}

class _ChatTabState extends State<ChatTab> {
  final _repository = const ChatRepository();
  late Future<ChatSnapshot> _snapshot = _repository.snapshot(widget.session);

  Future<void> _reload() async {
    setState(() => _snapshot = _repository.snapshot(widget.session));
    await _snapshot;
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<ChatSnapshot>(
    future: _snapshot,
    builder: (context, snapshot) {
      if (snapshot.connectionState == ConnectionState.waiting) {
        return const Center(child: CircularProgressIndicator());
      }
      if (snapshot.hasError) return _Retry(onRetry: _reload);
      final channels = snapshot.data?.channels ?? const <ChatChannel>[];
      return RefreshIndicator(
        onRefresh: _reload,
        child: ListView.separated(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
          itemCount: channels.isEmpty ? 2 : channels.length + 1,
          separatorBuilder: (_, __) => const SizedBox(height: 10),
          itemBuilder: (context, index) {
            if (index == 0) {
              return const OperationSectionHeader(
                title: 'Chat',
                subtitle: 'Canales y conversaciones operativas.',
              );
            }
            if (channels.isEmpty) {
              return const _EmptyChat(
                icon: Icons.forum_outlined,
                label: 'No hay canales disponibles para esta cuenta.',
              );
            }
            final channel = channels[index - 1];
            return _EntryCard(
              icon: _channelIcon(channel.kind),
              title: '# ${channel.slug.isEmpty ? channel.name : channel.slug}',
              subtitle: channel.name,
              unreadCount: channel.unreadCount,
              onTap: () => Navigator.of(context).push(
                MaterialPageRoute(
                  builder: (_) => _TopicsScreen(
                    session: widget.session,
                    channel: channel,
                    canPost: widget.canPost,
                  ),
                ),
              ),
            );
          },
        ),
      );
    },
  );
}

class _TopicsScreen extends StatefulWidget {
  const _TopicsScreen({
    required this.session,
    required this.channel,
    required this.canPost,
  });

  final SessionData session;
  final ChatChannel channel;
  final bool canPost;

  @override
  State<_TopicsScreen> createState() => _TopicsScreenState();
}

class _TopicsScreenState extends State<_TopicsScreen> {
  final _repository = const ChatRepository();
  late Future<ChatSnapshot> _topics = _load();

  Future<ChatSnapshot> _load() =>
      _repository.snapshot(widget.session, channelId: widget.channel.id);

  Future<void> _reload() async {
    setState(() => _topics = _load());
    await _topics;
  }

  Future<void> _createTopic(ChatTopic topic) async {
    await _reload();
    if (!mounted) return;
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => _TopicScreen(
          session: widget.session,
          topic: topic,
          canPost: widget.canPost,
        ),
      ),
    );
    if (mounted) await _reload();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: Text('# ${widget.channel.name}'),
      actions: [
        if (widget.canPost && widget.channel.canCreateTopic)
          _CreateTopicButton(
            compact: true,
            label: 'Nuevo tema',
            session: widget.session,
            channels: [widget.channel],
            onCreated: _createTopic,
          ),
      ],
    ),
    body: FutureBuilder<ChatSnapshot>(
      future: _topics,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) return _Retry(onRetry: _reload);
        final topics = snapshot.data?.topics ?? const <ChatTopic>[];
        return RefreshIndicator(
          onRefresh: _reload,
          child: ListView.separated(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.all(16),
            itemCount: topics.isEmpty ? 1 : topics.length,
            separatorBuilder: (_, __) => const SizedBox(height: 10),
            itemBuilder: (context, index) {
              if (topics.isEmpty) {
                return const _EmptyChat(
                  icon: Icons.topic_outlined,
                  label: 'No hay conversaciones abiertas en este canal.',
                );
              }
              final topic = topics[index];
              return _EntryCard(
                icon: Icons.topic_outlined,
                title: topic.title,
                subtitle: topic.status == 'resolved' ? 'Resuelto' : 'Abierto',
                unreadCount: topic.unreadCount,
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute(
                    builder: (_) => _TopicScreen(
                      session: widget.session,
                      topic: topic,
                      canPost: widget.canPost,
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

class _TopicScreen extends StatefulWidget {
  const _TopicScreen({
    required this.session,
    required this.topic,
    required this.canPost,
  });

  final SessionData session;
  final ChatTopic topic;
  final bool canPost;

  @override
  State<_TopicScreen> createState() => _TopicScreenState();
}

class _TopicScreenState extends State<_TopicScreen> {
  final _repository = const ChatRepository();
  final _composer = TextEditingController();
  late Future<ChatConversation> _conversation = _load();
  bool _sending = false;

  Future<ChatConversation> _load() =>
      _repository.topic(widget.session, widget.topic.id);

  Future<void> _reload() async {
    setState(() => _conversation = _load());
    await _conversation;
  }

  Future<void> _send() async {
    final text = _composer.text.trim();
    if (text.isEmpty || _sending) return;
    setState(() => _sending = true);
    try {
      final message = await _repository.sendMessage(
        widget.session,
        topicId: widget.topic.id,
        message: text,
      );
      final current = await _conversation;
      _composer.clear();
      if (mounted) {
        setState(
          () => _conversation = Future.value(
            ChatConversation(
              topic: current.topic,
              messages: [...current.messages, message],
            ),
          ),
        );
      }
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.toString())));
      }
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  void dispose() {
    _composer.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(widget.topic.title)),
    body: FutureBuilder<ChatConversation>(
      future: _conversation,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) return _Retry(onRetry: _reload);
        final conversation = snapshot.data;
        final messages = conversation?.messages ?? const <ChatMessage>[];
        final canPost =
            widget.canPost && (conversation?.topic.canPost ?? false);
        return Column(
          children: [
            Expanded(
              child: RefreshIndicator(
                onRefresh: _reload,
                child: ListView.separated(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.all(16),
                  itemCount: messages.isEmpty ? 1 : messages.length,
                  separatorBuilder: (_, __) => const SizedBox(height: 10),
                  itemBuilder: (context, index) => messages.isEmpty
                      ? const _EmptyChat(
                          icon: Icons.forum_outlined,
                          label: 'Aún no hay mensajes en esta conversación.',
                        )
                      : _MessageBubble(
                          message: messages[index],
                          mine:
                              messages[index].senderUserId ==
                              widget.session.userId,
                          onReferenceTap: (reference) =>
                              Navigator.of(context).push(
                                MaterialPageRoute(
                                  builder: (_) => _ChatReferenceScreen(
                                    session: widget.session,
                                    reference: reference,
                                  ),
                                ),
                              ),
                        ),
                ),
              ),
            ),
            if (canPost)
              _Composer(controller: _composer, busy: _sending, onSend: _send),
            if (!canPost)
              const Padding(
                padding: EdgeInsets.all(16),
                child: Text('No tienes permiso para publicar en esta conversación.'),
              ),
          ],
        );
      },
    ),
  );
}

class _CreateTopicButton extends StatelessWidget {
  const _CreateTopicButton({
    required this.label,
    required this.session,
    required this.channels,
    required this.onCreated,
    this.compact = false,
  });

  final String label;
  final SessionData session;
  final List<ChatChannel> channels;
  final ValueChanged<ChatTopic> onCreated;
  final bool compact;

  Future<void> _open(BuildContext context) async {
    final topic = await showModalBottomSheet<ChatTopic>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (_) => CreateTopicSheet(session: session, channels: channels),
    );
    if (topic != null) onCreated(topic);
  }

  @override
  Widget build(BuildContext context) => compact
      ? IconButton(
          tooltip: label,
          onPressed: () => _open(context),
          icon: const Icon(Icons.add_comment_outlined),
        )
      : FilledButton.icon(
          onPressed: () => _open(context),
          icon: const Icon(Icons.add_comment_outlined),
          label: Text(label),
        );
}

class _Composer extends StatelessWidget {
  const _Composer({
    required this.controller,
    required this.busy,
    required this.onSend,
  });

  final TextEditingController controller;
  final bool busy;
  final VoidCallback onSend;

  @override
  Widget build(BuildContext context) => SafeArea(
    top: false,
    child: Padding(
      padding: const EdgeInsets.fromLTRB(12, 8, 12, 12),
      child: Row(
        children: [
          Expanded(
            child: TextField(
              controller: controller,
              minLines: 1,
              maxLines: 4,
              textInputAction: TextInputAction.newline,
              decoration: const InputDecoration(hintText: 'Escribe un mensaje'),
            ),
          ),
          const SizedBox(width: 8),
          IconButton.filled(
            tooltip: 'Enviar',
            onPressed: busy ? null : onSend,
            icon: busy
                ? const SizedBox.square(
                    dimension: 18,
                    child: CircularProgressIndicator(strokeWidth: 2),
                  )
                : const Icon(Icons.send),
          ),
        ],
      ),
    ),
  );
}

class _EntryCard extends StatelessWidget {
  const _EntryCard({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.unreadCount,
    required this.onTap,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final int unreadCount;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Card(
    child: ListTile(
      leading: Icon(icon, color: AppColors.accent),
      title: Text(title),
      subtitle: Text(subtitle),
      trailing: unreadCount > 0
          ? CircleAvatar(
              radius: 13,
              backgroundColor: AppColors.accent,
              child: Text(
                '$unreadCount',
                style: const TextStyle(fontSize: 12, color: Colors.white),
              ),
            )
          : const Icon(Icons.chevron_right),
      onTap: onTap,
    ),
  );
}

class _MessageBubble extends StatelessWidget {
  const _MessageBubble({
    required this.message,
    required this.mine,
    required this.onReferenceTap,
  });

  final ChatMessage message;
  final bool mine;
  final ValueChanged<ChatReference> onReferenceTap;

  @override
  Widget build(BuildContext context) => Align(
    alignment: mine ? Alignment.centerRight : Alignment.centerLeft,
    child: Container(
      constraints: const BoxConstraints(maxWidth: 420),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: mine
            ? AppColors.accentStrong
            : Theme.of(context).colorScheme.surfaceContainerHighest,
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (!mine)
            Text(
              message.senderName,
              style: Theme.of(context).textTheme.labelMedium?.copyWith(
                color: AppColors.accent,
                fontWeight: FontWeight.w700,
              ),
            ),
          if (!mine) const SizedBox(height: 4),
          Text(message.text),
          if (message.references.isNotEmpty) ...[
            const SizedBox(height: 8),
            Wrap(
              spacing: 6,
              runSpacing: 6,
              children: message.references
                  .map(
                    (reference) => ActionChip(
                      avatar: const Icon(Icons.link, size: 15),
                      label: Text(reference.label),
                      visualDensity: VisualDensity.compact,
                      onPressed: () => onReferenceTap(reference),
                    ),
                  )
                  .toList(),
            ),
          ],
        ],
      ),
    ),
  );
}

class _ChatReferenceScreen extends StatefulWidget {
  const _ChatReferenceScreen({required this.session, required this.reference});

  final SessionData session;
  final ChatReference reference;

  @override
  State<_ChatReferenceScreen> createState() => _ChatReferenceScreenState();
}

class _ChatReferenceScreenState extends State<_ChatReferenceScreen> {
  final _repository = const ChatRepository();
  late Future<Map<String, dynamic>> _reference = _load();

  Future<Map<String, dynamic>> _load() =>
      _repository.reference(widget.session, widget.reference);

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(widget.reference.label)),
    body: FutureBuilder<Map<String, dynamic>>(
      future: _reference,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) {
          return _Retry(
            onRetry: () async => setState(() => _reference = _load()),
          );
        }
        final item = snapshot.data ?? const <String, dynamic>{};
        final title =
            '${item['title'] ?? item['name'] ?? widget.reference.label}';
        final body =
            '${item['description'] ?? item['content'] ?? item['notes'] ?? ''}'
                .trim();
        return ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Card(
              child: Padding(
                padding: const EdgeInsets.all(18),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: Theme.of(context).textTheme.headlineSmall
                          ?.copyWith(fontWeight: FontWeight.w700),
                    ),
                    if (body.isNotEmpty) ...[
                      const Divider(height: 28),
                      Text(body),
                    ],
                  ],
                ),
              ),
            ),
          ],
        );
      },
    ),
  );
}

class _EmptyChat extends StatelessWidget {
  const _EmptyChat({required this.icon, required this.label});

  final IconData icon;
  final String label;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 64),
    child: Column(
      children: [Icon(icon, size: 42), const SizedBox(height: 12), Text(label)],
    ),
  );
}

class _Retry extends StatelessWidget {
  const _Retry({required this.onRetry});

  final Future<void> Function() onRetry;

  @override
  Widget build(BuildContext context) => Center(
    child: FilledButton(onPressed: onRetry, child: const Text('Reintentar')),
  );
}

IconData _channelIcon(String kind) => switch (kind) {
  'client' => Icons.groups_2_outlined,
  'ai' => Icons.auto_awesome_outlined,
  'ops' => Icons.hub_outlined,
  _ => Icons.tag_outlined,
};
