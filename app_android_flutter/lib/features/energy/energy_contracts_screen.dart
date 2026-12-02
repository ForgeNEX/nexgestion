import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/models/staff_mobile_module.dart';
import '../../core/network/crm_api.dart';
import '../../core/widgets/operation_visuals.dart';

class EnergyContractsScreen extends StatefulWidget {
  const EnergyContractsScreen({super.key, required this.session, required this.module});
  final SessionData session;
  final StaffMobileModule module;
  @override
  State<EnergyContractsScreen> createState() => _EnergyContractsScreenState();
}

class _EnergyContractsScreenState extends State<EnergyContractsScreen> {
  late Future<Map<String, dynamic>> _future = _load();
  Future<Map<String, dynamic>> _load() async {
    final payload = await CrmApi.requestJson(widget.session, route: '/staff/modules/${widget.module.slug}/board', method: 'GET');
    final data = payload['data'];
    return data is Map ? Map<String, dynamic>.from(data) : const {};
  }
  Future<void> _reload() async { setState(() => _future = _load()); await _future; }
  @override
  Widget build(BuildContext context) => FutureBuilder<Map<String, dynamic>>(
    future: _future,
    builder: (context, snapshot) {
      if (snapshot.connectionState == ConnectionState.waiting) return const Center(child: CircularProgressIndicator());
      if (snapshot.hasError) return Center(child: FilledButton(onPressed: _reload, child: const Text('Reintentar')));
      final data = snapshot.data ?? const <String, dynamic>{};
      final items = data['items'] is List ? (data['items'] as List).whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList() : const <Map<String, dynamic>>[];
      return RefreshIndicator(
        onRefresh: _reload,
        child: ListView.separated(
          physics: const AlwaysScrollableScrollPhysics(), padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
          itemCount: items.isEmpty ? 2 : items.length + 1,
          separatorBuilder: (_, __) => const SizedBox(height: 10),
          itemBuilder: (_, index) {
            if (index == 0) return OperationSectionHeader(title: 'Energía', subtitle: '${data['scope_label'] ?? 'Tu cartera'} · ${items.length} contratos');
            if (items.isEmpty) return const Padding(padding: EdgeInsets.only(top: 120), child: Center(child: Text('No hay contratos visibles.')));
            final item = items[index - 1];
            return Card(child: ListTile(
              leading: Icon(item['blocked'] == true ? Icons.warning_amber_outlined : Icons.bolt_outlined),
              title: Text('${item['customer'] ?? 'Cliente'}'),
              subtitle: Text('${item['service'] ?? 'Suministro'} · ${item['status'] ?? 'Sin estado'}'),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => _showDetail(item),
            ));
          },
        ),
      );
    },
  );
  Future<void> _showDetail(Map<String, dynamic> item) => showModalBottomSheet<void>(
    context: context, showDragHandle: true,
    builder: (_) => Padding(padding: const EdgeInsets.fromLTRB(24, 8, 24, 32), child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text('${item['reference'] ?? 'Contrato'}', style: Theme.of(context).textTheme.titleLarge),
      const SizedBox(height: 12), Text('Cliente: ${item['customer'] ?? '—'}'), Text('Estado: ${item['status'] ?? '—'}'), Text('Comercializadora: ${item['company'] ?? '—'}'), Text('Inicio: ${item['started_at'] ?? '—'}'),
    ])),
  );
}
