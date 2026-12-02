import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/widgets/operation_visuals.dart';
import 'portal_knowledge_page.dart';
import 'portal_repository.dart';

class PortalKnowledgeScreen extends StatefulWidget {
  const PortalKnowledgeScreen({super.key, required this.session, this.isOffline = false});

  final SessionData session;
  final bool isOffline;

  @override
  State<PortalKnowledgeScreen> createState() => _PortalKnowledgeScreenState();
}

class _PortalKnowledgeScreenState extends State<PortalKnowledgeScreen> {
  late final _repository = PortalRepository(preferCache: widget.isOffline);
  late Future<List<PortalKnowledgePage>> _future;

  @override
  void initState() {
    super.initState();
    _future = _repository.knowledgePages(widget.session);
  }

  Future<void> _reload() async {
    setState(() => _future = const PortalRepository().knowledgePages(widget.session));
    await _future;
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Conocimiento')),
    body: FutureBuilder<List<PortalKnowledgePage>>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) {
          final message = snapshot.error is CrmApiException
              ? (snapshot.error as CrmApiException).message
              : 'No se pudo cargar el contenido compartido.';
          return _KnowledgeState(message: message, onAction: _reload);
        }
        final pages = snapshot.data ?? const <PortalKnowledgePage>[];
        if (pages.isEmpty) {
          return _KnowledgeState(
            message: 'Tu equipo todavía no ha compartido conocimiento contigo.',
            onAction: _reload,
          );
        }
        return RefreshIndicator(
          onRefresh: _reload,
          child: ListView.separated(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
            itemCount: pages.length + 1,
            separatorBuilder: (_, _) => const SizedBox(height: 10),
            itemBuilder: (_, index) {
              if (index == 0) {
                return const OperationSectionHeader(
                  title: 'Conocimiento',
                  subtitle: 'Guías y recursos compartidos por tu equipo.',
                );
              }
              final page = pages[index - 1];
              return _KnowledgeCard(
                page: page,
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute(
                    builder: (_) => PortalKnowledgeDetailScreen(
                      session: widget.session,
                      page: page,
                      isOffline: widget.isOffline,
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

class PortalKnowledgeDetailScreen extends StatefulWidget {
  const PortalKnowledgeDetailScreen({
    super.key,
    required this.session,
    required this.page,
    this.isOffline = false,
  });

  final SessionData session;
  final PortalKnowledgePage page;
  final bool isOffline;

  @override
  State<PortalKnowledgeDetailScreen> createState() =>
      _PortalKnowledgeDetailScreenState();
}

class _PortalKnowledgeDetailScreenState
    extends State<PortalKnowledgeDetailScreen> {
  late final _repository = PortalRepository(preferCache: widget.isOffline);
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _repository.knowledgePage(widget.session, widget.page.id);
  }

  Future<void> _reload() async {
    setState(
      () => _future = const PortalRepository().knowledgePage(widget.session, widget.page.id),
    );
    await _future;
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Conocimiento')),
    body: FutureBuilder<Map<String, dynamic>>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) {
          return _KnowledgeState(
            message: 'No se pudo abrir esta página.',
            onAction: _reload,
          );
        }
        final page = snapshot.data ?? const <String, dynamic>{};
        final steps = page['steps'] is List
            ? (page['steps'] as List).whereType<Map>().toList()
            : const <Map>[];
        final hierarchy = [
          '${page['book_title'] ?? ''}',
          '${page['article_title'] ?? ''}',
        ].where((item) => item.isNotEmpty).join(' · ');
        return RefreshIndicator(
          onRefresh: _reload,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.all(20),
            children: [
              OperationSectionHeader(
                title: '${page['title'] ?? 'Página'}',
                subtitle: hierarchy.isEmpty
                    ? 'Contenido compartido por tu equipo.'
                    : hierarchy,
              ),
              if ('${page['summary'] ?? ''}'.isNotEmpty) ...[
                const SizedBox(height: 10),
                Text('${page['summary']}'),
              ],
              if ('${page['content_text'] ?? ''}'.isNotEmpty) ...[
                const SizedBox(height: 22),
                Text('${page['content_text']}'),
              ],
              if (steps.isNotEmpty) ...[
                const SizedBox(height: 26),
                Text(
                  'Pasos',
                  style: Theme.of(context).textTheme.titleLarge?.copyWith(
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 10),
                for (var index = 0; index < steps.length; index++)
                  _KnowledgeStep(
                    number: index + 1,
                    step: Map<String, dynamic>.from(steps[index]),
                  ),
              ],
            ],
          ),
        );
      },
    ),
  );
}

class _KnowledgeCard extends StatelessWidget {
  const _KnowledgeCard({required this.page, required this.onTap});

  final PortalKnowledgePage page;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Card(
    child: ListTile(
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
      leading: const Icon(Icons.menu_book_outlined),
      title: Text(page.title, maxLines: 2, overflow: TextOverflow.ellipsis),
      subtitle: Text(
        [
          page.summary,
          page.bookTitle,
          page.articleTitle,
        ].where((item) => item.isNotEmpty).join('\n'),
        maxLines: 3,
        overflow: TextOverflow.ellipsis,
      ),
      trailing: const Icon(Icons.chevron_right),
      onTap: onTap,
    ),
  );
}

class _KnowledgeStep extends StatelessWidget {
  const _KnowledgeStep({required this.number, required this.step});

  final int number;
  final Map<String, dynamic> step;

  @override
  Widget build(BuildContext context) => ListTile(
    contentPadding: EdgeInsets.zero,
    leading: CircleAvatar(radius: 14, child: Text('$number')),
    title: Text('${step['title'] ?? 'Paso'}'),
    subtitle: '${step['body'] ?? ''}'.isEmpty ? null : Text('${step['body']}'),
  );
}

class _KnowledgeState extends StatelessWidget {
  const _KnowledgeState({required this.message, required this.onAction});

  final String message;
  final Future<void> Function() onAction;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(28),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.menu_book_outlined, size: 48),
          const SizedBox(height: 16),
          Text(message, textAlign: TextAlign.center),
          const SizedBox(height: 16),
          FilledButton(onPressed: onAction, child: const Text('Actualizar')),
        ],
      ),
    ),
  );
}
