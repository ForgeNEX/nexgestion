import 'dart:async';

import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/models/staff_member.dart';
import '../../core/services/cached_collection_store.dart';
import '../../core/services/staff_members_repository.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/cached_data_notice.dart';
import '../../core/widgets/member_picker_field.dart';
import '../../core/widgets/operation_visuals.dart';
import 'note.dart';
import 'note_draft_store.dart';
import 'note_detail_screen.dart';
import 'note_visuals.dart';
import 'notes_repository.dart';

class NotesTab extends StatefulWidget {
  const NotesTab({
    super.key,
    required this.session,
    required this.canCreate,
    required this.canUpdate,
  });

  final SessionData session;
  final bool canCreate;
  final bool canUpdate;

  @override
  State<NotesTab> createState() => _NotesTabState();
}

class _NotesTabState extends State<NotesTab> {
  final _repo = const NotesRepository();
  final _drafts = NoteDraftStore();
  late Future<CachedCollectionLoad<Note>> _notes = _repo.load(widget.session);

  Future<void> _reload() async {
    setState(() => _notes = _repo.load(widget.session));
    await _notes;
  }

  Future<void> _create() async {
    final created = await _openEditor();
    if (created == null) return;

    final current = await _notes;
    if (mounted) {
      setState(
        () => _notes = Future.value(
          CachedCollectionLoad(
            items: [created, ...current.items],
            isCached: current.isCached,
            savedAt: current.savedAt,
          ),
        ),
      );
    }
  }

  Future<Note?> _openEditor([Note? note]) async {
    final isNew = note == null;
    final canEdit = isNew || (widget.canUpdate && !note.isPendingSync);
    return showModalBottomSheet<Note>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _NoteEditorSheet(
        session: widget.session,
        drafts: _drafts,
        repository: _repo,
        note: note,
        canEdit: canEdit,
      ),
    );
  }

  Future<bool> _edit(Note note) async {
    final saved = await _openEditor(note);
    if (saved == null) return false;

    final current = await _notes;
    if (mounted) {
      setState(() {
        _notes = Future.value(
          CachedCollectionLoad(
            items: current.items
                .map((item) => item.id == saved.id ? saved : item)
                .toList(),
            isCached: current.isCached,
            savedAt: current.savedAt,
          ),
        );
      });
    }
    return true;
  }

  Future<void> _open(Note note) async {
    await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => NoteDetailScreen(
          note: note,
          canEdit: widget.canUpdate && !note.isPendingSync,
          onEdit: () => _edit(note),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<CachedCollectionLoad<Note>>(
      future: _notes,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) {
          return Center(
            child: FilledButton(
              onPressed: _reload,
              child: const Text('Reintentar'),
            ),
          );
        }
        final result = snapshot.data ??
            const CachedCollectionLoad<Note>(items: []);
        final notes = result.items;
        return Stack(
          children: [
            RefreshIndicator(
              onRefresh: _reload,
              child: Column(
                children: [
                  const Padding(
                    padding: EdgeInsets.fromLTRB(16, 16, 16, 0),
                    child: OperationSectionHeader(
                      title: 'Notas',
                      subtitle: 'Captura contexto, seguimiento e información útil.',
                    ),
                  ),
                  if (result.isCached)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
                      child: CachedDataNotice(savedAt: result.savedAt),
                    ),
                  Expanded(
                    child: GridView.builder(
                      physics: const AlwaysScrollableScrollPhysics(),
                      padding: const EdgeInsets.fromLTRB(16, 0, 16, 96),
                      gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(
                        maxCrossAxisExtent: 250,
                        mainAxisExtent: 220,
                        mainAxisSpacing: 12,
                        crossAxisSpacing: 12,
                      ),
                      itemCount: notes.isEmpty ? 1 : notes.length,
                      itemBuilder: (_, index) {
                        if (notes.isEmpty) return const _EmptyNotes();
                        return _NoteCard(
                          note: notes[index],
                          onTap: () => _open(notes[index]),
                        );
                      },
                    ),
                  ),
                ],
              ),
            ),
            if (widget.canCreate)
              Positioned(
                right: 16,
                bottom: 16,
                child: FloatingActionButton.extended(
                  onPressed: _create,
                  icon: const Icon(Icons.add),
                  label: const Text('Nueva'),
                ),
              ),
          ],
        );
      },
    );
  }
}

class _EmptyNotes extends StatelessWidget {
  const _EmptyNotes();

  @override
  Widget build(BuildContext context) {
    return const Padding(
      padding: EdgeInsets.only(top: 96),
      child: Center(
        child: Column(
          children: [
            Icon(
              Icons.sticky_note_2_outlined,
              size: 44,
              color: AppColors.accent,
            ),
            SizedBox(height: 12),
            Text('No hay notas disponibles.'),
          ],
        ),
      ),
    );
  }
}

class _NoteEditorSheet extends StatefulWidget {
  const _NoteEditorSheet({
    required this.session,
    required this.drafts,
    required this.repository,
    required this.note,
    required this.canEdit,
  });

  final SessionData session;
  final NoteDraftStore drafts;
  final NotesRepository repository;
  final Note? note;
  final bool canEdit;

  @override
  State<_NoteEditorSheet> createState() => _NoteEditorSheetState();
}

class _NoteEditorSheetState extends State<_NoteEditorSheet> {
  late final TextEditingController _title;
  late final TextEditingController _content;
  final _membersRepository = const StaffMembersRepository();
  bool _saving = false;
  String? _error;
  late Future<List<StaffMember>> _members;
  late Set<int> _assigneeIds;

  bool get _isNew => widget.note == null;
  String get _scope => _isNew ? 'new' : 'edit_${widget.note!.id}';

  @override
  void initState() {
    super.initState();
    _title = TextEditingController(text: widget.note?.title ?? '');
    _content = TextEditingController(text: widget.note?.content ?? '');
    _members = _membersRepository.list(widget.session, 'notes');
    _assigneeIds =
        widget.note?.assignees
            .map((assignee) => assignee.id)
            .where((id) => id > 0)
            .toSet() ??
        <int>{};
    _restoreDraft();
  }

  Future<void> _restoreDraft() async {
    final draft = await widget.drafts.load(widget.session, _scope);
    if (!mounted || (draft.title.isEmpty && draft.content.isEmpty)) return;
    _title.text = draft.title.isEmpty ? _title.text : draft.title;
    _content.text = draft.content.isEmpty ? _content.text : draft.content;
    setState(() {});
  }

  Timer? _draftDebounce;
  bool _draftCommitted = false;

  void _saveDraft() {
    _draftDebounce?.cancel();
    _draftDebounce = Timer(const Duration(milliseconds: 500), () {
      unawaited(widget.drafts.save(widget.session, _scope, _title.text, _content.text).catchError((Object _) {}));
    });
  }

  Future<void> _save() async {
    final title = _title.text.trim();
    final content = _content.text.trim();
    if (title.isEmpty || content.isEmpty) {
      setState(() => _error = 'El título y el contenido son obligatorios.');
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final saved = _isNew
          ? await widget.repository.create(
              widget.session,
              title: title,
              content: content,
              category: 'General',
              assigneeIds: _assigneeIds.toList(growable: false),
            )
          : Note(
              id: widget.note!.id,
              title: title,
              content: content,
              category: widget.note!.category,
              assignees: _assigneeIds
                  .map((id) => NoteAssignee(id: id, name: ''))
                  .toList(growable: false),
            );
      if (!_isNew) await widget.repository.update(widget.session, saved);
      _draftDebounce?.cancel();
      await widget.drafts.clear(widget.session, _scope);
      _draftCommitted = true;
      if (mounted) Navigator.of(context).pop(saved);
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  void dispose() {
    _draftDebounce?.cancel();
    if (!_draftCommitted) {
      unawaited(widget.drafts.save(widget.session, _scope, _title.text, _content.text).catchError((Object _) {}));
    }
    _title.dispose();
    _content.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final note = widget.note;
    final color = noteColor(note?.category ?? 'General', note?.id ?? 0);
    return SafeArea(
      child: Padding(
        padding: EdgeInsets.fromLTRB(
          20,
          8,
          20,
          20 + MediaQuery.viewInsetsOf(context).bottom,
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Container(
                  width: 38,
                  height: 38,
                  decoration: BoxDecoration(
                    color: color.withOpacity(0.16),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Icon(Icons.sticky_note_2_outlined, color: color),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    _isNew ? 'Nueva nota' : 'Nota',
                    style: Theme.of(context).textTheme.titleLarge?.copyWith(
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
                NoteCategoryPill(category: note?.category ?? 'General'),
              ],
            ),
            const SizedBox(height: 16),
            if (widget.canEdit)
              MemberPickerField(
                members: _members,
                selectedIds: _assigneeIds,
                enabled: !_saving,
                label: 'Compartir con',
                onChanged: (ids) => setState(() => _assigneeIds = ids),
              ),
            if (widget.canEdit) const SizedBox(height: 8),
            Container(
              constraints: const BoxConstraints(minHeight: 280, maxHeight: 520),
              padding: const EdgeInsets.fromLTRB(20, 18, 20, 12),
              decoration: BoxDecoration(
                color: Theme.of(context).colorScheme.surfaceContainerHighest,
                borderRadius: BorderRadius.circular(20),
                border: Border.all(color: color.withOpacity(0.34)),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  TextField(
                    controller: _title,
                    enabled: widget.canEdit && !_saving,
                    onChanged: (_) => _saveDraft(),
                    style: Theme.of(context).textTheme.headlineSmall?.copyWith(
                      fontWeight: FontWeight.w800,
                    ),
                    textInputAction: TextInputAction.next,
                    decoration: const InputDecoration(
                      hintText: 'Pon un título',
                      border: InputBorder.none,
                      enabledBorder: InputBorder.none,
                      focusedBorder: InputBorder.none,
                      filled: false,
                      contentPadding: EdgeInsets.zero,
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 14),
                    child: Divider(color: color.withOpacity(0.28)),
                  ),
                  Expanded(
                    child: TextField(
                      controller: _content,
                      enabled: widget.canEdit && !_saving,
                      onChanged: (_) => _saveDraft(),
                      maxLines: null,
                      expands: true,
                      textAlignVertical: TextAlignVertical.top,
                      style: Theme.of(
                        context,
                      ).textTheme.bodyLarge?.copyWith(height: 1.5),
                      decoration: const InputDecoration(
                        hintText: 'Escribe aquí la nota...',
                        border: InputBorder.none,
                        enabledBorder: InputBorder.none,
                        focusedBorder: InputBorder.none,
                        filled: false,
                        contentPadding: EdgeInsets.zero,
                      ),
                    ),
                  ),
                ],
              ),
            ),
            if (_error != null) ...[
              const SizedBox(height: 10),
              Text(_error!, style: const TextStyle(color: AppColors.danger)),
            ],
            if (widget.canEdit) ...[
              const SizedBox(height: 16),
              FilledButton.icon(
                onPressed: _saving ? null : _save,
                icon: _saving
                    ? const SizedBox(
                        width: 18,
                        height: 18,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      )
                    : const Icon(Icons.check),
                label: Text(_saving ? 'Guardando...' : 'Guardar nota'),
                style: FilledButton.styleFrom(
                  minimumSize: const Size.fromHeight(52),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _NoteCard extends StatelessWidget {
  const _NoteCard({required this.note, required this.onTap});

  final Note note;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final color = noteColor(note.category, note.id);
    return Card(
      color: color.withOpacity(0.11),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(20),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Container(
                    width: 28,
                    height: 28,
                    decoration: BoxDecoration(
                      color: color.withOpacity(0.16),
                      borderRadius: BorderRadius.circular(9),
                    ),
                    child: Icon(
                      Icons.sticky_note_2_outlined,
                      size: 17,
                      color: color,
                    ),
                  ),
                  const Spacer(),
                  NoteCategoryPill(
                    category: note.isPendingSync
                        ? note.localMutation!.label
                        : note.category,
                  ),
                ],
              ),
              const Spacer(),
              Text(
                note.title,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: Theme.of(context).textTheme.titleMedium?.copyWith(
                  fontWeight: FontWeight.w800,
                  height: 1.1,
                ),
              ),
              const SizedBox(height: 9),
              Text(
                note.content,
                maxLines: 3,
                overflow: TextOverflow.ellipsis,
                style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                  color: Theme.of(context).colorScheme.onSurfaceVariant,
                  height: 1.35,
                ),
              ),
              const Spacer(),
              Row(
                children: [
                  Icon(Icons.visibility_outlined, size: 15, color: color),
                  const SizedBox(width: 5),
                  Text(
                    onTap == null ? 'Solo lectura' : 'Ver nota',
                    style: Theme.of(context).textTheme.labelMedium?.copyWith(
                      color: color,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
