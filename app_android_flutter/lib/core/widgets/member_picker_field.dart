import 'package:flutter/material.dart';

import '../models/staff_member.dart';

class MemberPickerField extends StatelessWidget {
  const MemberPickerField({
    super.key,
    required this.members,
    required this.selectedIds,
    required this.enabled,
    required this.onChanged,
    this.label = 'Asignar a',
  });

  final Future<List<StaffMember>> members;
  final Set<int> selectedIds;
  final bool enabled;
  final ValueChanged<Set<int>> onChanged;
  final String label;

  @override
  Widget build(BuildContext context) => FutureBuilder<List<StaffMember>>(
    future: members,
    builder: (context, snapshot) {
      final people = snapshot.data ?? const <StaffMember>[];
      final selected = people
          .where((member) => selectedIds.contains(member.id))
          .map((member) => member.name)
          .join(', ');
      return ListTile(
        contentPadding: EdgeInsets.zero,
        enabled: enabled && !snapshot.hasError,
        leading: const Icon(Icons.group_outlined),
        title: Text(label),
        subtitle: Text(
          snapshot.connectionState == ConnectionState.waiting
              ? 'Cargando miembros…'
              : snapshot.hasError
              ? 'No se pudo cargar el equipo'
              : selected.isEmpty
              ? 'Sin miembros seleccionados'
              : selected,
          maxLines: 2,
          overflow: TextOverflow.ellipsis,
        ),
        trailing: const Icon(Icons.chevron_right),
        onTap:
            !enabled ||
                snapshot.hasError ||
                snapshot.connectionState == ConnectionState.waiting
            ? null
            : () async {
                final ids = await showModalBottomSheet<Set<int>>(
                  context: context,
                  isScrollControlled: true,
                  showDragHandle: true,
                  builder: (_) => _MemberPickerSheet(
                    members: people,
                    initialIds: selectedIds,
                    title: label,
                  ),
                );
                if (ids != null) onChanged(ids);
              },
      );
    },
  );
}

class _MemberPickerSheet extends StatefulWidget {
  const _MemberPickerSheet({
    required this.members,
    required this.initialIds,
    required this.title,
  });

  final List<StaffMember> members;
  final Set<int> initialIds;
  final String title;

  @override
  State<_MemberPickerSheet> createState() => _MemberPickerSheetState();
}

class _MemberPickerSheetState extends State<_MemberPickerSheet> {
  late final Set<int> _selected = {...widget.initialIds};
  String _query = '';

  @override
  Widget build(BuildContext context) {
    final query = _query.trim().toLowerCase();
    final members = widget.members
        .where((member) {
          if (query.isEmpty) return true;
          return member.name.toLowerCase().contains(query) ||
              member.email.toLowerCase().contains(query);
        })
        .toList(growable: false);
    return SafeArea(
      child: SizedBox(
        height: MediaQuery.sizeOf(context).height * .72,
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 4, 20, 12),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      widget.title,
                      style: Theme.of(context).textTheme.titleLarge,
                    ),
                  ),
                  TextButton(
                    onPressed: () => Navigator.of(context).pop(_selected),
                    child: const Text('Listo'),
                  ),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 20),
              child: TextField(
                autofocus: true,
                onChanged: (value) => setState(() => _query = value),
                decoration: const InputDecoration(
                  prefixIcon: Icon(Icons.search),
                  hintText: 'Buscar miembro',
                ),
              ),
            ),
            const SizedBox(height: 8),
            Expanded(
              child: members.isEmpty
                  ? const Center(child: Text('No hay miembros que coincidan.'))
                  : ListView.separated(
                      itemCount: members.length,
                      separatorBuilder: (_, __) => const Divider(height: 1),
                      itemBuilder: (_, index) {
                        final member = members[index];
                        final checked = _selected.contains(member.id);
                        return CheckboxListTile(
                          value: checked,
                          controlAffinity: ListTileControlAffinity.trailing,
                          title: Text(member.name),
                          subtitle: member.email.isEmpty
                              ? null
                              : Text(member.email),
                          onChanged: (value) => setState(() {
                            if (value == true) {
                              _selected.add(member.id);
                            } else {
                              _selected.remove(member.id);
                            }
                          }),
                        );
                      },
                    ),
            ),
          ],
        ),
      ),
    );
  }
}
