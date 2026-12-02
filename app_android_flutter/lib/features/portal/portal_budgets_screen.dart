import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/widgets/operation_visuals.dart';
import 'portal_repository.dart';

class PortalBudgetsScreen extends StatefulWidget {
  const PortalBudgetsScreen({super.key, required this.session, this.isOffline = false});

  final SessionData session;
  final bool isOffline;

  @override
  State<PortalBudgetsScreen> createState() => _PortalBudgetsScreenState();
}

class _PortalBudgetsScreenState extends State<PortalBudgetsScreen> {
  late final _repository = PortalRepository(preferCache: widget.isOffline);
  late Future<List<Map<String, dynamic>>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<List<Map<String, dynamic>>> _load() async {
    final payload = await _repository.getPayload(widget.session, '/portal/budgets');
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
    setState(() => _future = const PortalRepository().getPayload(widget.session, '/portal/budgets').then((payload) {
      final data = payload['data'];
      final items = data is Map ? data['items'] : null;
      return items is List
          ? items.whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList(growable: false)
          : const <Map<String, dynamic>>[];
    }));
    await _future;
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Mis presupuestos')),
    body: FutureBuilder<List<Map<String, dynamic>>>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting)
          return const Center(child: CircularProgressIndicator());
        if (snapshot.hasError)
          return _BudgetState(
            message: 'No se pudieron cargar tus presupuestos.',
            onAction: _reload,
          );
        final budgets = snapshot.data ?? const <Map<String, dynamic>>[];
        if (budgets.isEmpty)
          return _BudgetState(
            message: 'No tienes presupuestos vinculados todavía.',
            onAction: _reload,
          );
        return RefreshIndicator(
          onRefresh: _reload,
          child: ListView.separated(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
            itemCount: budgets.length + 1,
            separatorBuilder: (_, _) => const SizedBox(height: 10),
            itemBuilder: (_, index) {
              if (index == 0) {
                return const OperationSectionHeader(
                  title: 'Mis presupuestos',
                  subtitle: 'Consulta propuestas y decisiones pendientes.',
                );
              }
              final budget = budgets[index - 1];
              return Card(
                child: ListTile(
                  leading: const Icon(Icons.request_quote_outlined),
                  title: Text('${budget['title'] ?? 'Presupuesto'}'),
                  subtitle: Text(
                    '${_status('${budget['status'] ?? ''}')} · ${_money(budget['total'], '${budget['currency'] ?? 'EUR'}')}',
                  ),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => Navigator.of(context).push(
                    MaterialPageRoute(
                      builder: (_) => PortalBudgetDetailScreen(
                        session: widget.session,
                        budgetId: int.tryParse('${budget['id']}') ?? 0,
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

class PortalBudgetDetailScreen extends StatefulWidget {
  const PortalBudgetDetailScreen({
    super.key,
    required this.session,
    required this.budgetId,
    this.isOffline = false,
  });
  final SessionData session;
  final int budgetId;
  final bool isOffline;
  @override
  State<PortalBudgetDetailScreen> createState() =>
      _PortalBudgetDetailScreenState();
}

class _PortalBudgetDetailScreenState extends State<PortalBudgetDetailScreen> {
  late final _repository = PortalRepository(preferCache: widget.isOffline);
  late Future<Map<String, dynamic>> _future;
  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() async {
    final payload = await _repository.getPayload(widget.session, '/portal/budgets/${widget.budgetId}');
    final data = payload['data'];
    return data is Map
        ? Map<String, dynamic>.from(data)
        : const <String, dynamic>{};
  }

  Future<void> _reload() async {
    setState(() => _future = const PortalRepository().getPayload(widget.session, '/portal/budgets/${widget.budgetId}').then((payload) {
      final data = payload['data'];
      return data is Map ? Map<String, dynamic>.from(data) : const <String, dynamic>{};
    }));
    await _future;
  }

  Future<void> _decide(String decision) async {
    final label = decision == 'accept' ? 'aceptar' : 'rechazar';
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(
          '${label[0].toUpperCase()}${label.substring(1)} presupuesto',
        ),
        content: Text(
          '¿Confirmas que deseas $label este presupuesto? Esta decisión se notificará al equipo.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Cancelar'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Confirmar'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      await CrmApi.requestJson(
        widget.session,
        route: '/portal/budgets/${widget.budgetId}/decision',
        method: 'POST',
        body: {'decision': decision},
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            decision == 'accept'
                ? 'Presupuesto aceptado.'
                : 'Presupuesto rechazado.',
          ),
        ),
      );
      await _reload();
    } on CrmApiException catch (error) {
      if (mounted)
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Presupuesto')),
    body: FutureBuilder<Map<String, dynamic>>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting)
          return const Center(child: CircularProgressIndicator());
        if (snapshot.hasError)
          return _BudgetState(
            message: 'No se pudo abrir el presupuesto.',
            onAction: _reload,
          );
        final budget = snapshot.data ?? const <String, dynamic>{};
        final items = budget['items'] is List
            ? (budget['items'] as List).whereType<Map>().toList()
            : const <Map>[];
        return RefreshIndicator(
          onRefresh: _reload,
          child: ListView(
            padding: const EdgeInsets.all(20),
            physics: const AlwaysScrollableScrollPhysics(),
            children: [
              OperationSectionHeader(
                title: '${budget['title'] ?? 'Presupuesto'}',
                subtitle: '${_status('${budget['status'] ?? ''}')} · ${_money(budget['total'], '${budget['currency'] ?? 'EUR'}')}',
              ),
              if ('${budget['valid_until'] ?? ''}'.isNotEmpty) ...[
                const SizedBox(height: 6),
                Text('Válido hasta: ${budget['valid_until']}'),
              ],
              if ('${budget['description'] ?? ''}'.isNotEmpty) ...[
                const SizedBox(height: 20),
                Text('${budget['description']}'),
              ],
              const SizedBox(height: 24),
              Text(
                'Conceptos',
                style: Theme.of(
                  context,
                ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 8),
              for (final raw in items)
                _BudgetLine(
                  item: Map<String, dynamic>.from(raw),
                  currency: '${budget['currency'] ?? 'EUR'}',
                ),
              if ('${budget['footer_terms'] ?? ''}'.isNotEmpty) ...[
                const SizedBox(height: 22),
                Text(
                  'Condiciones',
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 6),
                Text('${budget['footer_terms']}'),
              ],
              if (!widget.isOffline && '${budget['status'] ?? ''}' == 'sent') ...[
                const SizedBox(height: 28),
                Text(
                  'Decisión',
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton(
                        onPressed: () => _decide('reject'),
                        child: const Text('Rechazar'),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: FilledButton(
                        onPressed: () => _decide('accept'),
                        child: const Text('Aceptar'),
                      ),
                    ),
                  ],
                ),
              ],
            ],
          ),
        );
      },
    ),
  );
}

class _BudgetLine extends StatelessWidget {
  const _BudgetLine({required this.item, required this.currency});
  final Map<String, dynamic> item;
  final String currency;
  @override
  Widget build(BuildContext context) => ListTile(
    contentPadding: EdgeInsets.zero,
    title: Text('${item['concept'] ?? 'Concepto'}'),
    subtitle: Text(
      '${item['qty'] ?? 0} × ${_money(item['unit_price'], currency)}',
    ),
    trailing: Text(
      _money(item['line_total'], currency),
      style: const TextStyle(fontWeight: FontWeight.w700),
    ),
  );
}

class _BudgetState extends StatelessWidget {
  const _BudgetState({required this.message, required this.onAction});
  final String message;
  final Future<void> Function() onAction;
  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(28),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.request_quote_outlined, size: 48),
          const SizedBox(height: 16),
          Text(message, textAlign: TextAlign.center),
          const SizedBox(height: 16),
          FilledButton(onPressed: onAction, child: const Text('Actualizar')),
        ],
      ),
    ),
  );
}

String _status(String value) => switch (value) {
  'sent' => 'Enviado',
  'accepted' => 'Aceptado',
  'rejected' => 'Rechazado',
  'expired' => 'Vencido',
  _ => 'Borrador',
};
String _money(dynamic value, String currency) =>
    '${(double.tryParse('$value') ?? 0).toStringAsFixed(2)} $currency';
