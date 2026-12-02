import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/models/staff_mobile_module.dart';
import '../../core/network/crm_api.dart';
import '../../core/presentation/ui_text.dart';
import '../../core/widgets/mobile_async_state.dart';
import '../../core/widgets/mobile_mutation.dart';
import '../../core/widgets/operation_visuals.dart';
import 'workshop_repository.dart';

class WorkshopTab extends StatefulWidget {
  const WorkshopTab({
    super.key,
    required this.session,
    required this.moduleSlug,
    this.module,
  });

  final SessionData session;
  final String moduleSlug;
  final StaffMobileModule? module;

  @override
  State<WorkshopTab> createState() => _WorkshopTabState();
}

class _WorkshopTabState extends State<WorkshopTab> {
  final _repository = const WorkshopRepository();
  String _scope = 'active';
  String _query = '';
  late Future<Map<String, dynamic>> _dashboard = _load();

  bool _allows(String operation, String method) =>
      widget.module?.allows(operation, method) ?? false;

  Future<Map<String, dynamic>> _load() => _repository.dashboard(
    widget.session,
    moduleSlug: widget.moduleSlug,
    scope: _scope,
    query: _query,
  );

  Future<void> _refresh() async {
    setState(() => _dashboard = _load());
    await _dashboard;
  }

  void _changeScope(String scope) {
    if (_scope == scope) return;
    setState(() {
      _scope = scope;
      _dashboard = _load();
    });
  }

  Future<void> _openOrder(Map<String, dynamic> item) async {
    if (!_allows('order', 'GET')) return;
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => WorkshopOrderScreen(
          session: widget.session,
          moduleSlug: widget.moduleSlug,
          module: widget.module,
          orderId: _int(item['id']),
        ),
      ),
    );
    if (mounted) _refresh();
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<Map<String, dynamic>>(
    future: _dashboard,
    builder: (context, snapshot) {
      return MobileAsyncView<Map<String, dynamic>>(
        snapshot: snapshot,
        onRetry: _refresh,
        errorLabel: 'No se pudo cargar el tablero del taller.',
        builder: (data) {
      final counters = data['counters'] is Map
          ? Map<String, dynamic>.from(data['counters'] as Map)
          : const <String, dynamic>{};
      final items = data['items'] is List
          ? (data['items'] as List)
                .whereType<Map>()
                .map((row) => Map<String, dynamic>.from(row))
                .toList(growable: false)
          : const <Map<String, dynamic>>[];
      return Column(
        children: [
          const Padding(
            padding: EdgeInsets.fromLTRB(16, 16, 16, 0),
            child: OperationSectionHeader(
              title: 'Taller',
              subtitle: 'Controla órdenes, piezas, entregas y actividad diaria.',
            ),
          ),
          _WorkshopCounters(counters: counters, onSelected: _changeScope),
          if (_allows('create_reception', 'POST'))
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 4),
              child: SizedBox(
                width: double.infinity,
                height: 48,
                child: FilledButton.icon(
                  onPressed: () async {
                    await Navigator.of(context).push(
                      MaterialPageRoute(
                        builder: (_) => WorkshopReceptionScreen(
                          session: widget.session,
                          moduleSlug: widget.moduleSlug,
                        ),
                      ),
                    );
                    if (mounted) _refresh();
                  },
                  icon: const Icon(Icons.add_business_outlined),
                  label: const Text('Nueva recepción'),
                ),
              ),
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 4),
            child: TextField(
              textInputAction: TextInputAction.search,
              onSubmitted: (value) {
                final query = value.trim();
                if (query == _query) return;
                setState(() {
                  _query = query;
                  _dashboard = _load();
                });
              },
              decoration: const InputDecoration(
                prefixIcon: Icon(Icons.search),
                hintText: 'Matrícula, cliente o código',
                border: OutlineInputBorder(),
              ),
            ),
          ),
          _WorkshopScopeChips(value: _scope, onChanged: _changeScope),
          Expanded(
            child: items.isEmpty
                ? RefreshIndicator(
                    onRefresh: _refresh,
                    child: ListView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      children: const [
                        OperationEmptyState(
                          icon: Icons.build_outlined,
                          title: 'No hay órdenes para este filtro',
                          detail: 'Prueba con otra vista o registra una nueva recepción.',
                        ),
                      ],
                    ),
                  )
                : RefreshIndicator(
                    onRefresh: _refresh,
                    child: ListView.separated(
                      physics: const AlwaysScrollableScrollPhysics(),
                      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
                      itemCount: items.length,
                      separatorBuilder: (_, __) => const SizedBox(height: 8),
                      itemBuilder: (context, index) => _WorkshopOrderCard(
                        item: items[index],
                        onTap: () => _openOrder(items[index]),
                      ),
                    ),
                  ),
          ),
        ],
      );
        },
      );
    },
  );
}

class WorkshopOrderScreen extends StatefulWidget {
  const WorkshopOrderScreen({
    super.key,
    required this.session,
    required this.moduleSlug,
    required this.orderId,
    this.module,
  });

  final SessionData session;
  final String moduleSlug;
  final int orderId;
  final StaffMobileModule? module;

  @override
  State<WorkshopOrderScreen> createState() => _WorkshopOrderScreenState();
}

class _WorkshopOrderScreenState extends State<WorkshopOrderScreen> {
  final _repository = const WorkshopRepository();
  final _mutations = MobileMutationRunner();
  late Future<Map<String, dynamic>> _detail = _load();

  bool _allows(String operation, String method) =>
      widget.module?.allows(operation, method) ?? false;

  Future<Map<String, dynamic>> _load() => _repository.order(
    widget.session,
    moduleSlug: widget.moduleSlug,
    orderId: widget.orderId,
  );

  Future<void> _refresh() async {
    setState(() => _detail = _load());
    await _detail;
  }

  @override
  void dispose() {
    _mutations.dispose();
    super.dispose();
  }

  Future<void> _updateStatus(
    Map<String, dynamic> order,
    List<Map<String, String>> statuses,
  ) async {
    if (!_allows('update_status', 'POST')) return;
    final selected = await showModalBottomSheet<String>(
      context: context,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: ListView(
          shrinkWrap: true,
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
          children: statuses
              .map(
                (status) => ListTile(
                  leading: Icon(
                    status['value'] == order['status']
                        ? Icons.radio_button_checked
                        : Icons.radio_button_unchecked,
                  ),
                  title: Text(
                    status['label']?.toString() ??
                        UiText.value('status', status['value']),
                  ),
                  onTap: () => Navigator.of(context).pop(status['value']),
                ),
              )
              .toList(growable: false),
        ),
      ),
    );
    if (selected == null || selected == order['status']) return;
    try {
      await _mutations.run(() => _repository.updateStatus(
            widget.session,
            moduleSlug: widget.moduleSlug,
            orderId: widget.orderId,
            status: selected,
            expectedStatus: '${order['status'] ?? ''}',
          ));
      if (mounted) _refresh();
    } on CrmApiException catch (error) {
      if (mounted) _showError(mobileMutationErrorMessage(error));
    }
  }

  Future<void> _updatePlanning(
    Map<String, dynamic> order,
    List<Map<String, dynamic>> assignedUsers,
  ) async {
    if (!_allows('update_planning', 'POST')) return;
    final result = await showModalBottomSheet<Map<String, dynamic>>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _WorkshopPlanningSheet(order: order, users: assignedUsers),
    );
    if (result == null) return;
    try {
      await _mutations.run(() => _repository.updatePlanning(
            widget.session,
            moduleSlug: widget.moduleSlug,
            orderId: widget.orderId,
            priority: '${result['priority'] ?? 'media'}',
            assignedUserId: _int(result['assigned_user_id']),
            promisedDeliveryAt: '${result['delivery'] ?? ''}',
            expectedUpdatedAt: order['updated_at']?.toString(),
          ));
      if (mounted) _refresh();
    } on CrmApiException catch (error) {
      if (mounted) _showError(mobileMutationErrorMessage(error));
    }
  }

  Future<void> _addNote(Map<String, dynamic> order) async {
    if (!_allows('add_note', 'POST')) return;
    final result = await showDialog<Map<String, String>>(
      context: context,
      builder: (_) => const _WorkshopNoteDialog(),
    );
    if (result == null) return;
    try {
      await _mutations.run(() => _repository.addNote(
            widget.session,
            moduleSlug: widget.moduleSlug,
            orderId: widget.orderId,
            title: result['title'] ?? '',
            description: result['description'] ?? '',
          ));
      if (mounted) _refresh();
    } on CrmApiException catch (error) {
      if (mounted) _showError(mobileMutationErrorMessage(error));
    }
  }

  Future<void> _updatePart(
    Map<String, dynamic> order,
    Map<String, dynamic> part,
    List<Map<String, String>> statuses,
  ) async {
    if (!_allows('update_part_supply', 'POST')) return;
    final selected = await showModalBottomSheet<String>(
      context: context,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: ListView(
          shrinkWrap: true,
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
          children: statuses
              .map(
                (status) => ListTile(
                  title: Text(
                    status['label']?.toString() ??
                        UiText.value('supply_status', status['value']),
                  ),
                  trailing: status['value'] == part['supply_status']
                      ? const Icon(Icons.check)
                      : null,
                  onTap: () => Navigator.of(context).pop(status['value']),
                ),
              )
              .toList(growable: false),
        ),
      ),
    );
    if (selected == null || selected == part['supply_status']) return;
    try {
      await _mutations.run(() => _repository.updatePartSupply(
            widget.session,
            moduleSlug: widget.moduleSlug,
            orderId: _int(order['id']),
            partId: _int(part['id']),
            supplyStatus: selected,
            expectedAt: part['expected_at']?.toString(),
            supplyNotes: part['supply_notes']?.toString(),
          ));
      if (mounted) _refresh();
    } on CrmApiException catch (error) {
      if (mounted) _showError(mobileMutationErrorMessage(error));
    }
  }

  void _showError(String message) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: FutureBuilder<Map<String, dynamic>>(
        future: _detail,
        builder: (_, snapshot) => Text(
          snapshot.data?['order'] is Map
              ? '${(snapshot.data!['order'] as Map)['plate'] ?? 'Orden'}'
              : 'Orden de taller',
        ),
      ),
      actions: [IconButton(onPressed: _refresh, icon: const Icon(Icons.refresh))],
    ),
    body: FutureBuilder<Map<String, dynamic>>(
      future: _detail,
      builder: (context, snapshot) {
        return MobileAsyncView<Map<String, dynamic>>(
          snapshot: snapshot,
          onRetry: _refresh,
          errorLabel: 'No se pudo cargar la orden del taller.',
          builder: (data) {
        final order = data['order'] is Map
            ? Map<String, dynamic>.from(data['order'] as Map)
            : <String, dynamic>{};
        final parts = _maps(data['parts']);
        final labor = _maps(data['labor']);
        final events = _maps(data['events']);
        final assignedUsers = _maps(data['assigned_users']);
        final estimate = data['estimate'] is Map
            ? Map<String, dynamic>.from(data['estimate'] as Map)
            : <String, dynamic>{};
        final statuses = _optionMaps(data['allowed_statuses']);
        final supplyStatuses = _optionMaps(data['supply_statuses']);
        if (order.isEmpty) return const Center(child: Text('No se encontró la orden.'));
        return RefreshIndicator(
          onRefresh: _refresh,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
            children: [
              _WorkshopOrderHeader(
                order: order,
                busy: _mutations.busy,
                onStatus: statuses.isEmpty || order['status'] == 'entregado' ||
                        _mutations.busy ||
                        !_allows('update_status', 'POST')
                    ? null
                    : () => _updateStatus(order, statuses),
                onPlanning: () => _updatePlanning(order, assignedUsers),
                onNote: () => _addNote(order),
                canPlanning: order['status'] != 'entregado' &&
                    _allows('update_planning', 'POST') && !_mutations.busy,
                canNote: order['status'] != 'entregado' &&
                    _allows('add_note', 'POST') && !_mutations.busy,
              ),
              const SizedBox(height: 12),
              _WorkshopInfoCard(order: order),
              const SizedBox(height: 12),
              _WorkshopEstimateCard(estimate: estimate, order: order),
              const SizedBox(height: 12),
              _WorkshopSection(
                title: 'Piezas',
                icon: Icons.build_outlined,
                child: parts.isEmpty
                    ? const Text('No hay piezas registradas.')
                    : Column(
                        children: parts
                            .map(
                              (part) => _WorkshopPartTile(
                                part: part,
                                onTap: order['status'] == 'entregado' ||
                                        _mutations.busy ||
                                        !_allows('update_part_supply', 'POST')
                                    ? null
                                    : () => _updatePart(order, part, supplyStatuses),
                              ),
                            )
                            .toList(growable: false),
                      ),
              ),
              if (labor.isNotEmpty) ...[
                const SizedBox(height: 12),
                _WorkshopSection(
                  title: 'Mano de obra',
                  icon: Icons.timer_outlined,
                  child: Column(
                    children: labor
                        .map(
                          (item) => ListTile(
                            contentPadding: EdgeInsets.zero,
                            title: Text('${item['concept'] ?? 'Trabajo'}'),
                            subtitle: Text('${item['minutes'] ?? 0} min'),
                            trailing: Text('${item['hourly_rate'] ?? 0} €/h'),
                          ),
                        )
                        .toList(growable: false),
                  ),
                ),
              ],
              const SizedBox(height: 12),
              _WorkshopSection(
                title: 'Actividad reciente',
                icon: Icons.timeline_outlined,
                child: events.isEmpty
                    ? const Text('Sin actividad registrada.')
                    : Column(
                        children: events
                            .take(12)
                            .map(
                              (event) => ListTile(
                                contentPadding: EdgeInsets.zero,
                                leading: const Icon(Icons.circle, size: 10),
                                title: Text('${event['title'] ?? 'Evento'}'),
                                subtitle: Text(
                                  [event['description'], event['event_at']]
                                      .where((value) => value != null && '$value'.trim().isNotEmpty)
                                      .join(' · '),
                                ),
                              ),
                            )
                            .toList(growable: false),
                      ),
              ),
            ],
          ),
        );
          },
        );
      },
    ),
  );
}

class WorkshopReceptionScreen extends StatefulWidget {
  const WorkshopReceptionScreen({
    super.key,
    required this.session,
    required this.moduleSlug,
  });

  final SessionData session;
  final String moduleSlug;

  @override
  State<WorkshopReceptionScreen> createState() => _WorkshopReceptionScreenState();
}

class _WorkshopReceptionScreenState extends State<WorkshopReceptionScreen> {
  final _formKey = GlobalKey<FormState>();
  final _repository = const WorkshopRepository();
  final _reason = TextEditingController();
  final _securityLastname = TextEditingController();
  final _plate = TextEditingController();
  final _brand = TextEditingController();
  final _model = TextEditingController();
  final _mileage = TextEditingController();
  final _delivery = TextEditingController();
  late Future<Map<String, dynamic>> _options = _repository.receptionOptions(
    widget.session,
    moduleSlug: widget.moduleSlug,
  );
  int? _clientId;
  int? _vehicleId;
  String _priority = 'media';
  String _orderType = 'reparacion';
  bool _saving = false;

  @override
  void dispose() {
    for (final controller in [
      _reason,
      _securityLastname,
      _plate,
      _brand,
      _model,
      _mileage,
      _delivery,
    ]) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate() || _clientId == null) return;
    setState(() => _saving = true);
    try {
      await _repository.createReception(
        widget.session,
        moduleSlug: widget.moduleSlug,
        values: {
          'client_id': _clientId,
          if (_vehicleId != null) 'vehicle_id': _vehicleId,
          'plate': _plate.text.trim(),
          'brand': _brand.text.trim(),
          'model': _model.text.trim(),
          'mileage': int.tryParse(_mileage.text.trim()) ?? 0,
          'breakdown_reason': _reason.text.trim(),
          'security_lastname': _securityLastname.text.trim(),
          'priority': _priority,
          'order_type': _orderType,
          'promised_delivery_at': _delivery.text.trim(),
        },
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Recepción creada en el CRM.')),
      );
      Navigator.of(context).pop(true);
    } on CrmApiException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Nueva recepción')),
    body: FutureBuilder<Map<String, dynamic>>(
      future: _options,
      builder: (context, snapshot) {
        return MobileAsyncView<Map<String, dynamic>>(
          snapshot: snapshot,
          onRetry: () async => setState(() => _options = _repository.receptionOptions(widget.session, moduleSlug: widget.moduleSlug)),
          errorLabel: 'No se pudieron cargar las opciones de recepción.',
          builder: (data) {
        final clients = _maps(data['clients']);
        final vehicles = _maps(data['vehicles'])
            .where((vehicle) => _clientId == null || _int(vehicle['client_id']) == _clientId)
            .toList(growable: false);
        final priorities = _optionMaps(data['priorities']);
        final orderTypes = _optionMaps(data['order_types']);
        return Form(
          key: _formKey,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
            children: [
              DropdownButtonFormField<int>(
                value: _clientId,
                isExpanded: true,
                decoration: const InputDecoration(labelText: 'Cliente'),
                items: clients
                    .map((client) => DropdownMenuItem<int>(value: _int(client['id']), child: Text('${client['name'] ?? ''}')))
                    .toList(growable: false),
                onChanged: (value) => setState(() {
                  _clientId = value;
                  _vehicleId = null;
                }),
                validator: (_) => _clientId == null ? 'Selecciona un cliente' : null,
              ),
              const SizedBox(height: 14),
              DropdownButtonFormField<int?>(
                value: _vehicleId,
                isExpanded: true,
                decoration: const InputDecoration(labelText: 'Vehículo existente (opcional)'),
                items: [
                  const DropdownMenuItem<int?>(value: null, child: Text('Vehículo nuevo')),
                  ...vehicles.map((vehicle) => DropdownMenuItem<int?>(value: _int(vehicle['id']), child: Text('${vehicle['plate'] ?? ''} · ${vehicle['brand'] ?? ''} ${vehicle['model'] ?? ''}'))),
                ],
                onChanged: (value) => setState(() => _vehicleId = value),
              ),
              if (_vehicleId == null) ...[
                const SizedBox(height: 14),
                TextFormField(controller: _plate, textCapitalization: TextCapitalization.characters, decoration: const InputDecoration(labelText: 'Matrícula'), validator: (value) => value == null || value.trim().isEmpty ? 'Indica la matrícula' : null),
                const SizedBox(height: 14),
                Row(
                  children: [
                    Expanded(child: TextField(controller: _brand, decoration: const InputDecoration(labelText: 'Marca'))),
                    const SizedBox(width: 12),
                    Expanded(child: TextField(controller: _model, decoration: const InputDecoration(labelText: 'Modelo'))),
                  ],
                ),
                const SizedBox(height: 14),
                TextField(controller: _mileage, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Kilómetros')),
              ],
              const SizedBox(height: 14),
              TextFormField(controller: _reason, maxLines: 3, decoration: const InputDecoration(labelText: 'Motivo de avería'), validator: (value) => value == null || value.trim().isEmpty ? 'Indica el motivo de avería' : null),
              const SizedBox(height: 14),
              TextFormField(controller: _securityLastname, decoration: const InputDecoration(labelText: 'Apellido de verificación'), validator: (value) => value == null || value.trim().isEmpty ? 'Necesario para el seguimiento público' : null),
              const SizedBox(height: 14),
              Row(
                children: [
                  Expanded(child: DropdownButtonFormField<String>(value: _priority, decoration: const InputDecoration(labelText: 'Prioridad'), items: priorities.map((item) => DropdownMenuItem(value: item['value'], child: Text(item['label'] ?? ''))).toList(growable: false), onChanged: (value) => setState(() => _priority = value ?? 'media'))),
                  const SizedBox(width: 12),
                  Expanded(child: DropdownButtonFormField<String>(value: _orderType, decoration: const InputDecoration(labelText: 'Tipo'), items: orderTypes.map((item) => DropdownMenuItem(value: item['value'], child: Text(item['label'] ?? ''))).toList(growable: false), onChanged: (value) => setState(() => _orderType = value ?? 'reparacion'))),
                ],
              ),
              const SizedBox(height: 14),
              TextField(controller: _delivery, decoration: const InputDecoration(labelText: 'Entrega prometida', hintText: 'YYYY-MM-DD HH:MM')),
              const SizedBox(height: 24),
              MobileSubmitButton(busy: _saving, onPressed: _save, label: 'Crear recepción', busyLabel: 'Guardando…'),
            ],
          ),
        );
          },
        );
      },
    ),
  );
}

class _WorkshopCounters extends StatelessWidget {
  const _WorkshopCounters({required this.counters, required this.onSelected});

  final Map<String, dynamic> counters;
  final ValueChanged<String> onSelected;

  @override
  Widget build(BuildContext context) => SizedBox(
    height: 92,
    child: ListView(
      scrollDirection: Axis.horizontal,
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
      children: [
        _Counter(label: 'Activas', value: counters['active'], onTap: () => onSelected('active')),
        _Counter(label: 'Piezas', value: counters['waiting_parts'], onTap: () => onSelected('waiting_parts')),
        _Counter(label: 'Entrega', value: counters['ready_delivery'], onTap: () => onSelected('ready_delivery')),
        _Counter(label: 'Hoy', value: counters['due_today'], onTap: () => onSelected('due_today')),
        _Counter(label: 'Sin asignar', value: counters['unassigned'], onTap: () => onSelected('unassigned')),
        _Counter(label: 'Vencidas', value: counters['overdue'], onTap: () => onSelected('overdue')),
      ],
    ),
  );
}

class _Counter extends StatelessWidget {
  const _Counter({required this.label, required this.value, required this.onTap});

  final String label;
  final dynamic value;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(right: 8),
    child: InkWell(
      borderRadius: BorderRadius.circular(14),
      onTap: onTap,
      child: Container(
        width: 102,
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: Theme.of(context).colorScheme.surface,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: Theme.of(context).colorScheme.outlineVariant),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(label, style: Theme.of(context).textTheme.bodySmall),
            const Spacer(),
            Text('${value ?? 0}', style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800)),
          ],
        ),
      ),
    ),
  );
}

class _WorkshopScopeChips extends StatelessWidget {
  const _WorkshopScopeChips({required this.value, required this.onChanged});

  final String value;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) => SingleChildScrollView(
    scrollDirection: Axis.horizontal,
    padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
    child: Row(
      children: [
        _ScopeChip(label: 'Todas', value: 'active', selected: value == 'active', onTap: onChanged),
        _ScopeChip(label: 'Piezas', value: 'waiting_parts', selected: value == 'waiting_parts', onTap: onChanged),
        _ScopeChip(label: 'Listas', value: 'ready_delivery', selected: value == 'ready_delivery', onTap: onChanged),
        _ScopeChip(label: 'Entrega hoy', value: 'due_today', selected: value == 'due_today', onTap: onChanged),
        _ScopeChip(label: 'Sin asignar', value: 'unassigned', selected: value == 'unassigned', onTap: onChanged),
        _ScopeChip(label: 'Vencidas', value: 'overdue', selected: value == 'overdue', onTap: onChanged),
      ],
    ),
  );
}

class _ScopeChip extends StatelessWidget {
  const _ScopeChip({required this.label, required this.value, required this.selected, required this.onTap});

  final String label;
  final String value;
  final bool selected;
  final ValueChanged<String> onTap;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(right: 8),
    child: ChoiceChip(label: Text(label), selected: selected, onSelected: (_) => onTap(value)),
  );
}

class _WorkshopOrderCard extends StatelessWidget {
  const _WorkshopOrderCard({required this.item, required this.onTap});

  final Map<String, dynamic> item;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Card(
    child: ListTile(
      minVerticalPadding: 12,
      onTap: onTap,
      title: Text('${item['plate'] ?? 'Vehículo'} · ${item['client_name'] ?? ''}'),
      subtitle: Text(
        [item['status_label'], item['vehicle_label'], item['promised_delivery_at']]
            .where((value) => value != null && '$value'.trim().isNotEmpty)
            .join(' · '),
      ),
      trailing: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Text('${item['priority_label'] ?? ''}', style: Theme.of(context).textTheme.labelSmall),
          if (_int(item['pending_parts_count']) > 0)
            Text('${item['pending_parts_count']} piezas', style: TextStyle(color: Theme.of(context).colorScheme.error)),
        ],
      ),
    ),
  );
}

class _WorkshopOrderHeader extends StatelessWidget {
  const _WorkshopOrderHeader({required this.order, required this.busy, this.onStatus, this.onPlanning, this.onNote, required this.canPlanning, required this.canNote});

  final Map<String, dynamic> order;
  final bool busy;
  final VoidCallback? onStatus;
  final VoidCallback? onPlanning;
  final VoidCallback? onNote;
  final bool canPlanning;
  final bool canNote;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (busy) const LinearProgressIndicator(minHeight: 3),
          if (busy) const SizedBox(height: 12),
          Text('${order['plate'] ?? 'Vehículo'}', style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800)),
          const SizedBox(height: 4),
          Text('${order['client_name'] ?? ''} · ${order['vehicle_label'] ?? ''}'),
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              Chip(
                label: Text(
                  order['status_label']?.toString() ??
                      UiText.value('status', order['status']),
                ),
              ),
              Chip(
                label: Text(
                  order['priority_label']?.toString() ??
                      UiText.value('priority', order['priority']),
                ),
              ),
              if (order['promised_delivery_at'] != null && '${order['promised_delivery_at']}'.isNotEmpty)
                Chip(
                  label: Text(
                    'Entrega ${UiText.value('promised_delivery_at', order['promised_delivery_at'])}',
                  ),
                ),
            ],
          ),
          const SizedBox(height: 8),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              if (onStatus != null) FilledButton.icon(onPressed: onStatus, icon: const Icon(Icons.swap_horiz), label: const Text('Estado')),
              if (canPlanning) OutlinedButton.icon(onPressed: onPlanning, icon: const Icon(Icons.event_outlined), label: const Text('Planificar')),
              if (canNote) OutlinedButton.icon(onPressed: onNote, icon: const Icon(Icons.note_add_outlined), label: const Text('Nota')),
            ],
          ),
        ],
      ),
    ),
  );
}

class _WorkshopInfoCard extends StatelessWidget {
  const _WorkshopInfoCard({required this.order});

  final Map<String, dynamic> order;

  @override
  Widget build(BuildContext context) => _WorkshopSection(
    title: 'Información de recepción',
    icon: Icons.info_outline,
    child: Wrap(
      runSpacing: 14,
      children: [
        _Info(label: 'Motivo', value: order['breakdown_reason']),
        _Info(label: 'Responsable', value: order['assigned_user_name'] ?? 'Sin asignar'),
        _Info(label: 'Combustible', value: order['intake_fuel_level'] ?? 'No indicado'),
        _Info(label: 'Llaves', value: order['intake_key_count'] ?? 'No indicado'),
        _Info(label: 'Avisos', value: order['intake_warning_lights'] ?? 'Sin observaciones'),
        _Info(label: 'Daños', value: order['intake_visible_damage'] ?? 'Sin observaciones'),
      ],
    ),
  );
}

class _WorkshopEstimateCard extends StatelessWidget {
  const _WorkshopEstimateCard({required this.estimate, required this.order});

  final Map<String, dynamic> estimate;
  final Map<String, dynamic> order;

  @override
  Widget build(BuildContext context) {
    final hasEstimate = estimate.isNotEmpty;
    return _WorkshopSection(
      title: 'Presupuesto y cobro',
      icon: Icons.receipt_long_outlined,
      child: hasEstimate
          ? Wrap(
              spacing: 24,
              runSpacing: 14,
              children: [
                _Info(
                  label: 'Estado presupuesto',
                  value: UiText.value('status', estimate['status'] ?? 'Pendiente'),
                ),
                _Info(label: 'Total', value: '${estimate['total_amount'] ?? 0} €'),
                _Info(label: 'Piezas', value: '${estimate['total_parts'] ?? 0} €'),
                _Info(label: 'Mano de obra', value: '${estimate['total_labor'] ?? 0} €'),
                _Info(
                  label: 'Cobro',
                  value: UiText.value(
                    'payment_status',
                    order['payment_status'] ?? 'pending',
                  ),
                ),
              ],
            )
          : Text(
              'Sin presupuesto. Cobro: ${UiText.value('payment_status', order['payment_status'] ?? 'pending')}.',
            ),
    );
  }
}

class _Info extends StatelessWidget {
  const _Info({required this.label, required this.value});

  final String label;
  final dynamic value;

  @override
  Widget build(BuildContext context) => SizedBox(
    width: 180,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: Theme.of(context).textTheme.labelSmall),
        const SizedBox(height: 3),
        Text('${value ?? ''}', maxLines: 3, overflow: TextOverflow.ellipsis),
      ],
    ),
  );
}

class _WorkshopPartTile extends StatelessWidget {
  const _WorkshopPartTile({required this.part, required this.onTap});

  final Map<String, dynamic> part;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => ListTile(
    contentPadding: EdgeInsets.zero,
    onTap: onTap,
    title: Text('${part['part_name'] ?? 'Pieza'}'),
    subtitle: Text(
      'Cantidad ${part['quantity'] ?? 0} · '
      '${UiText.value('supply_status', part['supply_status'] ?? 'stock')}',
    ),
    trailing: onTap == null ? null : const Icon(Icons.chevron_right),
  );
}

class _WorkshopSection extends StatelessWidget {
  const _WorkshopSection({required this.title, required this.icon, required this.child});

  final String title;
  final IconData icon;
  final Widget child;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(children: [Icon(icon, size: 20), const SizedBox(width: 8), Text(title, style: const TextStyle(fontWeight: FontWeight.w700))]),
          const SizedBox(height: 12),
          child,
        ],
      ),
    ),
  );
}

class _WorkshopPlanningSheet extends StatefulWidget {
  const _WorkshopPlanningSheet({required this.order, required this.users});

  final Map<String, dynamic> order;
  final List<Map<String, dynamic>> users;

  @override
  State<_WorkshopPlanningSheet> createState() => _WorkshopPlanningSheetState();
}

class _WorkshopPlanningSheetState extends State<_WorkshopPlanningSheet> {
  late String _priority = '${widget.order['priority'] ?? 'media'}';
  late final TextEditingController _delivery = TextEditingController(text: '${widget.order['promised_delivery_at'] ?? ''}');
  late int? _assignedUserId;

  @override
  void initState() {
    super.initState();
    final assignedUserId = _int(widget.order['assigned_user_id']);
    _assignedUserId = assignedUserId > 0 ? assignedUserId : null;
  }

  @override
  void dispose() {
    _delivery.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Padding(
    padding: EdgeInsets.fromLTRB(16, 8, 16, MediaQuery.viewInsetsOf(context).bottom + 24),
    child: Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Text('Planificación', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
        const SizedBox(height: 16),
        DropdownButtonFormField<String>(
          value: _priority,
          decoration: const InputDecoration(labelText: 'Prioridad'),
          items: const [
            DropdownMenuItem(value: 'baja', child: Text('Baja')),
            DropdownMenuItem(value: 'media', child: Text('Media')),
            DropdownMenuItem(value: 'alta', child: Text('Alta')),
            DropdownMenuItem(value: 'urgente', child: Text('Urgente')),
          ],
          onChanged: (value) => setState(() => _priority = value ?? 'media'),
        ),
        const SizedBox(height: 12),
        DropdownButtonFormField<int?>(
          value: _assignedUserId,
          isExpanded: true,
          decoration: const InputDecoration(labelText: 'Responsable técnico'),
          items: [
            const DropdownMenuItem<int?>(value: null, child: Text('Sin asignar')),
            ...widget.users.map(
              (user) => DropdownMenuItem<int?>(
                value: _int(user['id']),
                child: Text('${user['name'] ?? 'Usuario'}'),
              ),
            ),
          ],
          onChanged: (value) => setState(() => _assignedUserId = value),
        ),
        const SizedBox(height: 12),
        TextField(controller: _delivery, decoration: const InputDecoration(labelText: 'Entrega prometida', hintText: 'YYYY-MM-DD HH:MM')),
        const SizedBox(height: 16),
        FilledButton(onPressed: () => Navigator.of(context).pop({'priority': _priority, 'assigned_user_id': _assignedUserId ?? 0, 'delivery': _delivery.text.trim()}), child: const Text('Guardar')),
      ],
    ),
  );
}

class _WorkshopNoteDialog extends StatefulWidget {
  const _WorkshopNoteDialog();

  @override
  State<_WorkshopNoteDialog> createState() => _WorkshopNoteDialogState();
}

class _WorkshopNoteDialogState extends State<_WorkshopNoteDialog> {
  final _title = TextEditingController();
  final _description = TextEditingController();

  @override
  void dispose() {
    _title.dispose();
    _description.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: const Text('Añadir nota'),
    content: SingleChildScrollView(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          TextField(controller: _title, decoration: const InputDecoration(labelText: 'Título')),
          const SizedBox(height: 12),
          TextField(controller: _description, maxLines: 4, decoration: const InputDecoration(labelText: 'Detalle')),
        ],
      ),
    ),
    actions: [
      TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancelar')),
      FilledButton(
        onPressed: () {
          if (_title.text.trim().isEmpty) return;
          Navigator.pop(context, {'title': _title.text.trim(), 'description': _description.text.trim()});
        },
        child: const Text('Guardar'),
      ),
    ],
  );
}

List<Map<String, dynamic>> _maps(dynamic value) => value is List
    ? value.whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList(growable: false)
    : const [];

List<Map<String, String>> _optionMaps(dynamic value) => value is List
    ? value.whereType<Map>().map((item) => {'value': '${item['value'] ?? ''}', 'label': '${item['label'] ?? item['value'] ?? ''}'}).where((item) => item['value']!.isNotEmpty).toList(growable: false)
    : const [];

int _int(dynamic value) => int.tryParse('$value') ?? 0;
