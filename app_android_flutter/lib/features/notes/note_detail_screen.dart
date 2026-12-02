import 'package:flutter/material.dart';

import 'note.dart';
import 'note_visuals.dart';

class NoteDetailScreen extends StatefulWidget {
  const NoteDetailScreen({
    super.key,
    required this.note,
    required this.canEdit,
    required this.onEdit,
  });

  final Note note;
  final bool canEdit;
  final Future<bool> Function() onEdit;

  @override
  State<NoteDetailScreen> createState() => _NoteDetailScreenState();
}

class _NoteDetailScreenState extends State<NoteDetailScreen> {
  bool _editing = false;

  Future<void> _edit() async {
    setState(() => _editing = true);
    final changed = await widget.onEdit();
    if (!mounted) return;
    setState(() => _editing = false);
    if (changed) Navigator.of(context).pop(true);
  }

  @override
  Widget build(BuildContext context) {
    final note = widget.note;
    final color = noteColor(note.category, note.id);
    final scheme = Theme.of(context).colorScheme;
    final assignees = note.assignees
        .map((assignee) => assignee.name.trim())
        .where((name) => name.isNotEmpty)
        .join(', ');
    final category = note.isPendingSync
        ? note.localMutation!.label
        : note.category;

    return Scaffold(
      appBar: AppBar(title: const Text('Nota')),
      body: ListView(
        padding: EdgeInsets.fromLTRB(
          16,
          16,
          16,
          112 + MediaQuery.viewPaddingOf(context).bottom,
        ),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(20),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Container(
                        width: 46,
                        height: 46,
                        decoration: BoxDecoration(
                          color: color.withOpacity(0.15),
                          borderRadius: BorderRadius.circular(14),
                        ),
                        child: Icon(
                          Icons.sticky_note_2_outlined,
                          color: color,
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Text(
                          'Nota',
                          style: Theme.of(context).textTheme.titleLarge
                              ?.copyWith(fontWeight: FontWeight.w800),
                        ),
                      ),
                      NoteCategoryPill(category: category),
                    ],
                  ),
                  const SizedBox(height: 22),
                  Text(
                    note.title,
                    style: Theme.of(context).textTheme.headlineSmall
                        ?.copyWith(fontWeight: FontWeight.w800),
                  ),
                  const SizedBox(height: 14),
                  SelectableText(
                    note.content,
                    style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                      height: 1.55,
                    ),
                  ),
                ],
              ),
            ),
          ),
          if (assignees.isNotEmpty) ...[
            const SizedBox(height: 16),
            Card(
              child: ListTile(
                minVerticalPadding: 14,
                leading: const Icon(Icons.group_outlined),
                title: const Text('Compartida con'),
                subtitle: Text(assignees),
              ),
            ),
          ],
          if (note.isPendingSync) ...[
            const SizedBox(height: 16),
            Card(
              color: note.localMutation!.requiresReview
                  ? scheme.errorContainer
                  : scheme.surfaceContainerHighest,
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Text(
                  note.localMutation!.description(),
                  style: TextStyle(
                    color: note.localMutation!.requiresReview
                        ? scheme.onErrorContainer
                        : scheme.onSurfaceVariant,
                  ),
                ),
              ),
            ),
          ],
        ],
      ),
      bottomNavigationBar: widget.canEdit
          ? SafeArea(
              top: false,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                child: FilledButton.icon(
                  onPressed: _editing ? null : _edit,
                  icon: _editing
                      ? const SizedBox.square(
                          dimension: 18,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : const Icon(Icons.edit_outlined),
                  label: Text(_editing ? 'Abriendo editor...' : 'Editar nota'),
                ),
              ),
            )
          : null,
    );
  }
}
