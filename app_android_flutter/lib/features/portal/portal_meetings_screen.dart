import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/widgets/operation_visuals.dart';
import 'portal_repository.dart';

class PortalMeetingsScreen extends StatefulWidget {
  const PortalMeetingsScreen({super.key, required this.session, this.isOffline = false});
  final SessionData session;
  final bool isOffline;
  @override
  State<PortalMeetingsScreen> createState() => _PortalMeetingsScreenState();
}

class _PortalMeetingsScreenState extends State<PortalMeetingsScreen> {
  late final _repository = PortalRepository(preferCache: widget.isOffline);
  late Future<List<Map<String, dynamic>>> _future;
  @override
  void initState() {
    super.initState();
    _future = _repository.meetings(widget.session);
  }

  Future<void> _reload() async {
    setState(() => _future = const PortalRepository().meetings(widget.session));
    await _future;
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Próximas reuniones')),
    body: FutureBuilder<List<Map<String, dynamic>>>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting)
          return const Center(child: CircularProgressIndicator());
        if (snapshot.hasError)
          return Center(
            child: FilledButton(
              onPressed: _reload,
              child: const Text('Reintentar'),
            ),
          );
        final meetings = snapshot.data ?? const <Map<String, dynamic>>[];
        if (meetings.isEmpty)
          return RefreshIndicator(
            onRefresh: _reload,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              children: const [
                SizedBox(height: 180),
                Center(child: Text('No tienes reuniones próximas.')),
              ],
            ),
          );
        return RefreshIndicator(
          onRefresh: _reload,
          child: ListView.separated(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
            itemCount: meetings.length + 1,
            separatorBuilder: (_, _) => const SizedBox(height: 10),
            itemBuilder: (_, index) {
              if (index == 0) {
                return const OperationSectionHeader(
                  title: 'Próximas reuniones',
                  subtitle: 'Consulta tus próximas citas y compromisos.',
                );
              }
              return _MeetingCard(meeting: meetings[index - 1]);
            },
          ),
        );
      },
    ),
  );
}

class _MeetingCard extends StatelessWidget {
  const _MeetingCard({required this.meeting});
  final Map<String, dynamic> meeting;
  @override
  Widget build(BuildContext context) => Card(
    child: InkWell(
      borderRadius: BorderRadius.circular(12),
      onTap: () => showModalBottomSheet(
        context: context,
        showDragHandle: true,
        builder: (_) => _MeetingDetail(meeting: meeting),
      ),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              '${meeting['title'] ?? 'Reunión'}',
              style: Theme.of(
                context,
              ).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
            ),
            const SizedBox(height: 8),
            Text(
              '${meeting['start_at'] ?? ''}${'${meeting['end_at'] ?? ''}'.isNotEmpty ? ' · ${meeting['end_at']}' : ''}',
            ),
            if ('${meeting['location'] ?? ''}'.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Text('${meeting['location']}'),
              ),
            if ('${meeting['description'] ?? ''}'.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 10),
                child: Text('${meeting['description']}'),
              ),
          ],
        ),
      ),
    ),
  );
}

class _MeetingDetail extends StatelessWidget {
  const _MeetingDetail({required this.meeting});
  final Map<String, dynamic> meeting;
  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(24, 8, 24, 32),
    child: Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          '${meeting['title'] ?? 'Reunión'}',
          style: Theme.of(
            context,
          ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
        ),
        const SizedBox(height: 16),
        Text('Inicio: ${meeting['start_at'] ?? ''}'),
        if ('${meeting['end_at'] ?? ''}'.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Text('Fin: ${meeting['end_at']}'),
          ),
        if ('${meeting['location'] ?? ''}'.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 12),
            child: Text('Lugar: ${meeting['location']}'),
          ),
        if ('${meeting['description'] ?? ''}'.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 16),
            child: Text('${meeting['description']}'),
          ),
      ],
    ),
  );
}
