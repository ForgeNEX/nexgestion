import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import 'chat_models.dart';
import 'chat_repository.dart';

class CreateTopicSheet extends StatefulWidget {
  const CreateTopicSheet({
    super.key,
    required this.session,
    required this.channels,
  });

  final SessionData session;
  final List<ChatChannel> channels;

  @override
  State<CreateTopicSheet> createState() => _CreateTopicSheetState();
}

class _CreateTopicSheetState extends State<CreateTopicSheet> {
  final _repository = const ChatRepository();
  final _title = TextEditingController();
  final _formKey = GlobalKey<FormState>();
  late int _channelId;
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    _channelId = widget.channels.first.id;
  }

  @override
  void dispose() {
    _title.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (_saving || !_formKey.currentState!.validate()) return;
    setState(() => _saving = true);
    try {
      final topic = await _repository.createTopic(
        widget.session,
        channelId: _channelId,
        title: _title.text.trim(),
      );
      if (mounted) Navigator.of(context).pop(topic);
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(error.toString())),
        );
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) => SafeArea(
    top: false,
    child: Padding(
      padding: EdgeInsets.fromLTRB(
        20,
        12,
        20,
        20 + MediaQuery.viewInsetsOf(context).bottom,
      ),
      child: Form(
        key: _formKey,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Center(
              child: Container(
                width: 36,
                height: 4,
                decoration: BoxDecoration(
                  color: Theme.of(context).colorScheme.outlineVariant,
                  borderRadius: BorderRadius.circular(99),
                ),
              ),
            ),
            const SizedBox(height: 20),
            Text(
              'Nuevo chat',
              style: Theme.of(context).textTheme.headlineSmall?.copyWith(
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 6),
            Text(
              'Crea un tema en el canal. Las etiquetas # del asunto se reconocen en CoreChat.',
              style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                color: Theme.of(context).colorScheme.onSurfaceVariant,
              ),
            ),
            const SizedBox(height: 20),
            DropdownButtonFormField<int>(
              value: _channelId,
              decoration: const InputDecoration(
                labelText: 'Canal',
                prefixIcon: Icon(Icons.tag_outlined),
              ),
              items: widget.channels
                  .map(
                    (channel) => DropdownMenuItem(
                      value: channel.id,
                      child: Text(
                        '# ${channel.slug.isEmpty ? channel.name : channel.slug}',
                      ),
                    ),
                  )
                  .toList(),
              onChanged: _saving
                  ? null
                  : (value) => setState(() => _channelId = value ?? _channelId),
            ),
            const SizedBox(height: 16),
            TextFormField(
              controller: _title,
              autofocus: true,
              maxLength: 180,
              textCapitalization: TextCapitalization.sentences,
              textInputAction: TextInputAction.done,
              onFieldSubmitted: (_) => _save(),
              decoration: const InputDecoration(
                labelText: 'Asunto del tema',
                hintText: '#seguimiento #cliente Revisar propuesta',
                prefixIcon: Icon(Icons.topic_outlined),
              ),
              validator: (value) => (value ?? '').trim().isEmpty
                  ? 'Indica un asunto para abrir el chat.'
                  : null,
            ),
            const SizedBox(height: 8),
            FilledButton.icon(
              onPressed: _saving ? null : _save,
              icon: _saving
                  ? const SizedBox.square(
                      dimension: 18,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : const Icon(Icons.forum_outlined),
              label: const Text('Crear y abrir'),
            ),
          ],
        ),
      ),
    ),
  );
}
