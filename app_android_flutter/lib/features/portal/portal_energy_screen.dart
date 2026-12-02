import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/widgets/operation_visuals.dart';
import 'portal_repository.dart';

class PortalEnergyScreen extends StatefulWidget {
  const PortalEnergyScreen({super.key, required this.session, this.isOffline = false});

  final SessionData session;
  final bool isOffline;

  @override
  State<PortalEnergyScreen> createState() => _PortalEnergyScreenState();
}

class _PortalEnergyScreenState extends State<PortalEnergyScreen> {
  late final _repository = PortalRepository(preferCache: widget.isOffline);
  late Future<List<Map<String, dynamic>>> _future = _load();

  Future<List<Map<String, dynamic>>> _load() =>
      _repository.energyContracts(widget.session);

  Future<void> _reload() async {
    setState(() => _future = const PortalRepository().energyContracts(widget.session));
    await _future;
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Mis suministros')),
    body: FutureBuilder<List<Map<String, dynamic>>>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) {
          return Center(
            child: FilledButton.icon(
              onPressed: _reload,
              icon: const Icon(Icons.refresh),
              label: const Text('Reintentar'),
            ),
          );
        }
        final contracts = snapshot.data ?? const <Map<String, dynamic>>[];
        return RefreshIndicator(
          onRefresh: _reload,
          child: ListView.separated(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
            itemCount: contracts.isEmpty ? 2 : contracts.length + 1,
            separatorBuilder: (_, __) => const SizedBox(height: 10),
            itemBuilder: (_, index) {
              if (index == 0) {
                return const OperationSectionHeader(
                  title: 'Mis suministros',
                  subtitle: 'Consulta el estado y las fechas de tus contratos.',
                );
              }
              if (contracts.isEmpty) {
                return const Padding(
                  padding: EdgeInsets.only(top: 120),
                  child: Center(child: Text('No tienes suministros vinculados.')),
                );
              }
              final contract = contracts[index - 1];
              return Card(
                child: ListTile(
                  leading: const Icon(Icons.bolt_outlined),
                  title: Text('${contract['service_label'] ?? 'Suministro'}'),
                  subtitle: Text(
                    '${contract['status'] ?? 'Sin estado'}${'${contract['company'] ?? ''}'.isEmpty ? '' : ' · ${contract['company']}'}',
                  ),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => Navigator.of(context).push(
                    MaterialPageRoute(
                      builder: (_) => PortalEnergyDetailScreen(
                        session: widget.session,
                        contractId: int.tryParse('${contract['id']}') ?? 0,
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

class PortalEnergyDetailScreen extends StatefulWidget {
  const PortalEnergyDetailScreen({
    super.key,
    required this.session,
    required this.contractId,
    this.isOffline = false,
  });

  final SessionData session;
  final int contractId;
  final bool isOffline;

  @override
  State<PortalEnergyDetailScreen> createState() => _PortalEnergyDetailScreenState();
}

class _PortalEnergyDetailScreenState extends State<PortalEnergyDetailScreen> {
  late final _repository = PortalRepository(preferCache: widget.isOffline);
  late Future<Map<String, dynamic>> _future = _load();

  Future<Map<String, dynamic>> _load() =>
      _repository.energyContract(widget.session, widget.contractId);

  Future<void> _reload() async {
    setState(() => _future = const PortalRepository().energyContract(widget.session, widget.contractId));
    await _future;
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Suministro')),
    body: FutureBuilder<Map<String, dynamic>>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) return const Center(child: CircularProgressIndicator());
        if (snapshot.hasError) return Center(child: FilledButton(onPressed: _reload, child: const Text('Reintentar')));
        final contract = snapshot.data ?? const <String, dynamic>{};
        return RefreshIndicator(
          onRefresh: _reload,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.all(20),
            children: [
              OperationSectionHeader(
                title: '${contract['service_label'] ?? 'Suministro'}',
                subtitle: '${contract['status'] ?? 'Sin estado'}',
              ),
              const SizedBox(height: 20),
              _EnergyValue(label: 'Referencia', value: '${contract['reference'] ?? '—'}'),
              _EnergyValue(label: 'Comercializadora', value: '${contract['company'] ?? '—'}'),
              _EnergyValue(label: 'Inicio', value: '${contract['started_at'] ?? '—'}'),
              if ('${contract['renewal_due_at'] ?? ''}'.isNotEmpty)
                _EnergyValue(label: 'Próxima renovación', value: '${contract['renewal_due_at']}'),
              if ('${contract['cancelled_at'] ?? ''}'.isNotEmpty)
                _EnergyValue(label: 'Cancelación', value: '${contract['cancelled_at']}'),
            ],
          ),
        );
      },
    ),
  );
}

class _EnergyValue extends StatelessWidget {
  const _EnergyValue({required this.label, required this.value});
  final String label;
  final String value;
  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 16),
    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text(label, style: Theme.of(context).textTheme.labelLarge),
      const SizedBox(height: 4),
      Text(value, style: Theme.of(context).textTheme.titleMedium),
    ]),
  );
}
