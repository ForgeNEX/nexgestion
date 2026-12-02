import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/widgets/operation_visuals.dart';
import 'portal_repository.dart';

class PortalChatScreen extends StatefulWidget {
  const PortalChatScreen({super.key, required this.session, this.isOffline = false});

  final SessionData session;
  final bool isOffline;

  @override
  State<PortalChatScreen> createState() => _PortalChatScreenState();
}

class _PortalChatScreenState extends State<PortalChatScreen> {
  late final _repository = PortalRepository(preferCache: widget.isOffline);
  late Future<List<Map<String, dynamic>>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<List<Map<String, dynamic>>> _load() async {
    final payload = await _repository.getPayload(widget.session, '/portal/chat/topics');
    final data = payload['data'];
    final items = data is Map ? data['items'] : null;
    return items is List
        ? items
              .whereType<Map>()
              .map((item) => Map<String, dynamic>.from(item))
              .toList(growable: false)
        : const [];
  }

  Future<void> _reload() async {
    setState(() => _future = _loadOnline());
    await _future;
  }

  Future<List<Map<String, dynamic>>> _loadOnline() async {
    final payload = await const PortalRepository().getPayload(widget.session, '/portal/chat/topics');
    final data = payload['data'];
    final items = data is Map ? data['items'] : null;
    return items is List
        ? items.whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList(growable: false)
        : const [];
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Conversaciones')),
    body: FutureBuilder<List<Map<String, dynamic>>>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting)
          return const Center(child: CircularProgressIndicator());
        if (snapshot.hasError)
          return _ChatState(
            message: 'No se pudieron cargar las conversaciones.',
            onAction: _reload,
          );
        final topics = snapshot.data ?? const <Map<String, dynamic>>[];
        if (topics.isEmpty)
          return _ChatState(
            message: 'No tienes conversaciones compartidas por el equipo.',
            onAction: _reload,
          );
        return RefreshIndicator(
          onRefresh: _reload,
          child: ListView.separated(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
            itemCount: topics.length + 1,
            separatorBuilder: (_, _) => const SizedBox(height: 10),
            itemBuilder: (_, index) {
              if (index == 0) {
                return const OperationSectionHeader(
                  title: 'Conversaciones',
                  subtitle: 'Mantén el contexto con el equipo desde el portal.',
                );
              }
              final topic = topics[index - 1];
              return Card(
                child: ListTile(
                  leading: const Icon(Icons.forum_outlined),
                  title: Text('${topic['title'] ?? 'Conversación'}'),
                  subtitle: Text(
                    '${topic['last_message_preview'] ?? topic['channel_name'] ?? ''}',
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => Navigator.of(context).push(
                    MaterialPageRoute(
                      builder: (_) => PortalChatTopicScreen(
                        session: widget.session,
                        topic: topic,
                        isOffline: widget.isOffline,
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

class PortalChatTopicScreen extends StatefulWidget {
  const PortalChatTopicScreen({
    super.key,
    required this.session,
    required this.topic,
    this.isOffline = false,
  });

  final SessionData session;
  final Map<String, dynamic> topic;
  final bool isOffline;

  @override
  State<PortalChatTopicScreen> createState() => _PortalChatTopicScreenState();
}

class _PortalChatTopicScreenState extends State<PortalChatTopicScreen> {
  late final _repository = PortalRepository(preferCache: widget.isOffline);
  final _composer = TextEditingController();
  late Future<Map<String, dynamic>> _future;
  bool _sending = false;

  int get _topicId => int.tryParse('${widget.topic['id'] ?? 0}') ?? 0;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  @override
  void dispose() {
    _composer.dispose();
    super.dispose();
  }

  Future<Map<String, dynamic>> _load() async {
    final payload = await _repository.getPayload(widget.session, '/portal/chat/topics/$_topicId');
    final data = payload['data'];
    return data is Map
        ? Map<String, dynamic>.from(data)
        : const <String, dynamic>{};
  }

  Future<void> _reload() async {
    setState(() => _future = const PortalRepository().getPayload(widget.session, '/portal/chat/topics/$_topicId').then((payload) {
      final data = payload['data'];
      return data is Map ? Map<String, dynamic>.from(data) : const <String, dynamic>{};
    }));
    await _future;
  }

  Future<void> _send() async {
    final message = _composer.text.trim();
    if (message.isEmpty || _sending) return;
    setState(() => _sending = true);
    try {
      await CrmApi.requestJson(
        widget.session,
        route: '/portal/chat/topics/$_topicId/messages',
        method: 'POST',
        body: {'message': message},
      );
      _composer.clear();
      await _reload();
    } on CrmApiException catch (error) {
      if (mounted)
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text('${widget.topic['title'] ?? 'Conversación'}')),
    body: Column(
      children: [
        Expanded(
          child: FutureBuilder<Map<String, dynamic>>(
            future: _future,
            builder: (context, snapshot) {
              if (snapshot.connectionState == ConnectionState.waiting)
                return const Center(child: CircularProgressIndicator());
              if (snapshot.hasError)
                return _ChatState(
                  message: 'No se pudo cargar la conversación.',
                  onAction: _reload,
                );
              final data = snapshot.data ?? const <String, dynamic>{};
              final messages = data['messages'] is List
                  ? (data['messages'] as List).whereType<Map>().toList()
                  : const <Map>[];
              return RefreshIndicator(
                onRefresh: _reload,
                child: ListView.builder(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
                  itemCount: messages.isEmpty ? 2 : messages.length + 1,
                  itemBuilder: (_, index) {
                    if (index == 0) {
                      return Padding(
                        padding: const EdgeInsets.only(bottom: 12),
                        child: OperationSectionHeader(
                          title: '${widget.topic['title'] ?? 'Conversación'}',
                          subtitle: 'Mensajes compartidos con tu equipo.',
                        ),
                      );
                    }
                    if (messages.isEmpty) {
                      return const OperationEmptyState(
                        icon: Icons.forum_outlined,
                        title: 'Todavía no hay mensajes',
                        detail: 'Escribe el primer mensaje para iniciar la conversación.',
                      );
                    }
                    final message = Map<String, dynamic>.from(messages[index - 1]);
                    final actor = message['actor'] is Map
                        ? Map<String, dynamic>.from(message['actor'] as Map)
                        : const <String, dynamic>{};
                    final own = actor['type'] == 'client';
                    return Align(
                      alignment: own
                          ? Alignment.centerRight
                          : Alignment.centerLeft,
                      child: Container(
                        margin: const EdgeInsets.only(bottom: 10),
                        constraints: const BoxConstraints(maxWidth: 560),
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: own
                              ? Theme.of(context).colorScheme.primaryContainer
                              : Theme.of(
                                  context,
                                ).colorScheme.secondaryContainer,
                          borderRadius: BorderRadius.circular(16),
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              '${actor['name'] ?? 'Equipo'}',
                              style: Theme.of(context).textTheme.labelLarge
                                  ?.copyWith(fontWeight: FontWeight.w700),
                            ),
                            const SizedBox(height: 4),
                            Text('${message['body_text'] ?? ''}'),
                          ],
                        ),
                      ),
                    );
                  },
                ),
              );
            },
          ),
        ),
        if (!widget.isOffline) SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 8, 12, 12),
            child: Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _composer,
                    minLines: 1,
                    maxLines: 4,
                    textCapitalization: TextCapitalization.sentences,
                    decoration: const InputDecoration(
                      hintText: 'Escribe un mensaje',
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                IconButton(
                  onPressed: _sending ? null : _send,
                  tooltip: 'Enviar',
                  icon: _sending
                      ? const CircularProgressIndicator()
                      : const Icon(Icons.send),
                ),
              ],
            ),
          ),
        ),
      ],
    ),
  );
}

class _ChatState extends StatelessWidget {
  const _ChatState({required this.message, required this.onAction});

  final String message;
  final Future<void> Function() onAction;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(28),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.forum_outlined, size: 48),
          const SizedBox(height: 16),
          Text(message, textAlign: TextAlign.center),
          const SizedBox(height: 16),
          FilledButton(onPressed: onAction, child: const Text('Actualizar')),
        ],
      ),
    ),
  );
}
