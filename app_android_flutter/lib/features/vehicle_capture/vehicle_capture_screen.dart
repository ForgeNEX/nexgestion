import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/models/staff_mobile_module.dart';
import '../../core/network/crm_api.dart';
import '../../core/widgets/mobile_async_state.dart';
import '../../core/widgets/mobile_mutation.dart';
import '../../core/widgets/operation_visuals.dart';
import 'vehicle_capture_repository.dart';

class VehicleCaptureScreen extends StatefulWidget {
  const VehicleCaptureScreen({
    super.key,
    required this.session,
    required this.moduleSlug,
    required this.module,
  });

  final SessionData session;
  final String moduleSlug;
  final StaffMobileModule module;

  @override
  State<VehicleCaptureScreen> createState() => _VehicleCaptureScreenState();
}

class _VehicleCaptureScreenState extends State<VehicleCaptureScreen> {
  final _repository = const VehicleCaptureRepository();
  String _mode = 'kanban';
  String _query = '';
  late Future<Map<String, dynamic>> _board = _load();

  bool _allows(String operation, String method) =>
      widget.module.allows(operation, method);

  Future<Map<String, dynamic>> _load() => _repository.board(
        widget.session,
        moduleSlug: widget.moduleSlug,
        query: _query,
      );

  Future<void> _refresh() async {
    setState(() => _board = _load());
    await _board;
  }

  Future<void> _openDetail(Map<String, dynamic> item) async {
    if (!_allows('detail', 'GET')) return;
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => VehicleCaptureDetailScreen(
          session: widget.session,
          moduleSlug: widget.moduleSlug,
          module: widget.module,
          id: _asInt(item['id']),
        ),
      ),
    );
    if (mounted) _refresh();
  }

  Future<void> _create() async {
    if (!_allows('new_schema', 'GET') || !_allows('create', 'POST')) return;
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => VehicleCaptureFormScreen(
          session: widget.session,
          moduleSlug: widget.moduleSlug,
          module: widget.module,
        ),
      ),
    );
    if (mounted) _refresh();
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<Map<String, dynamic>>(
        future: _board,
        builder: (context, snapshot) => MobileAsyncView<Map<String, dynamic>>(
          snapshot: snapshot,
          onRetry: _refresh,
          errorLabel: 'No se pudo cargar la captación de vehículos.',
          builder: (data) {
            final items = _maps(data['items']);
            final columns = _maps(data['columns']);
            return Column(
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
                  child: OperationSectionHeader(
                    title: 'Captación de vehículos',
                    subtitle: 'Sigue cada oportunidad desde el móvil.',
                    action: _allows('new_schema', 'GET') && _allows('create', 'POST')
                        ? IconButton.filled(
                            onPressed: _create,
                            icon: const Icon(Icons.add),
                            tooltip: 'Nueva captación',
                          )
                        : null,
                  ),
                ),
                _CaptureSummary(data: data),
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
                  child: TextField(
                    textInputAction: TextInputAction.search,
                    onSubmitted: (value) {
                      final query = value.trim();
                      if (query == _query) return;
                      setState(() {
                        _query = query;
                        _board = _load();
                      });
                    },
                    decoration: const InputDecoration(
                      prefixIcon: Icon(Icons.search),
                      hintText: 'Matrícula, propietario, marca o modelo',
                      border: OutlineInputBorder(),
                    ),
                  ),
                ),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  child: SegmentedButton<String>(
                    segments: const [
                      ButtonSegment(
                        value: 'kanban',
                        icon: Icon(Icons.view_kanban_outlined),
                        label: Text('Kanban'),
                      ),
                      ButtonSegment(
                        value: 'tabla',
                        icon: Icon(Icons.table_rows_outlined),
                        label: Text('Tabla'),
                      ),
                    ],
                    selected: {_mode},
                    onSelectionChanged: (value) =>
                        setState(() => _mode = value.first),
                  ),
                ),
                const SizedBox(height: 8),
                Expanded(
                  child: _mode == 'kanban'
                      ? _KanbanView(
                          columns: columns,
                          items: items,
                          onTap: _openDetail,
                          onRefresh: _refresh,
                        )
                      : _TableView(
                          items: items,
                          onTap: _openDetail,
                          onRefresh: _refresh,
                        ),
                ),
              ],
            );
          },
        ),
      );
}

class _CaptureSummary extends StatelessWidget {
  const _CaptureSummary({required this.data});

  final Map<String, dynamic> data;

  @override
  Widget build(BuildContext context) {
    final counts = data['counts'] is Map
        ? Map<String, dynamic>.from(data['counts'] as Map)
        : const <String, dynamic>{};
    final active = counts.entries
        .where((entry) => entry.key != 'archivada' && entry.key != 'liberada')
        .fold<int>(0, (sum, entry) => sum + _asInt(entry.value));
    return SizedBox(
      height: 82,
      child: ListView(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
        children: [
          _SummaryCard(label: 'Visibles', value: '${data['total'] ?? 0}', icon: Icons.directions_car_outlined),
          _SummaryCard(label: 'Activas', value: '$active', icon: Icons.bolt_outlined),
          _SummaryCard(label: 'Nuevas', value: '${counts['nueva'] ?? 0}', icon: Icons.fiber_new_outlined),
        ],
      ),
    );
  }
}

class _SummaryCard extends StatelessWidget {
  const _SummaryCard({required this.label, required this.value, required this.icon});

  final String label;
  final String value;
  final IconData icon;

  @override
  Widget build(BuildContext context) => Container(
        width: 116,
        margin: const EdgeInsets.only(right: 8),
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: Theme.of(context).colorScheme.surfaceContainerHighest,
          borderRadius: BorderRadius.circular(16),
        ),
        child: Row(
          children: [
            Icon(icon, size: 20),
            const SizedBox(width: 8),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(value, style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800)),
                  Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: Theme.of(context).textTheme.labelSmall),
                ],
              ),
            ),
          ],
        ),
      );
}

class _KanbanView extends StatelessWidget {
  const _KanbanView({required this.columns, required this.items, required this.onTap, required this.onRefresh});

  final List<Map<String, dynamic>> columns;
  final List<Map<String, dynamic>> items;
  final ValueChanged<Map<String, dynamic>> onTap;
  final Future<void> Function() onRefresh;

  @override
  Widget build(BuildContext context) => RefreshIndicator(
        onRefresh: onRefresh,
        child: ListView(
          scrollDirection: Axis.horizontal,
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
          children: columns
              .map((column) {
                final state = '${column['value'] ?? ''}';
                final columnItems = items.where((item) => '${item['estado'] ?? ''}' == state).toList();
                return SizedBox(
                  width: 280,
                  child: Padding(
                    padding: const EdgeInsets.only(right: 10),
                    child: Card(
                      clipBehavior: Clip.antiAlias,
                      child: Column(
                        children: [
                          Container(
                            width: double.infinity,
                            padding: const EdgeInsets.all(14),
                            color: _stateColor(context, state).withOpacity(.12),
                            child: Row(
                              children: [
                                Expanded(child: Text('${column['label'] ?? state}', style: const TextStyle(fontWeight: FontWeight.w800))),
                                CircleAvatar(radius: 13, child: Text('${column['count'] ?? columnItems.length}', style: const TextStyle(fontSize: 12))),
                              ],
                            ),
                          ),
                          Expanded(
                            child: columnItems.isEmpty
                                ? Center(child: Text('Sin captaciones', style: Theme.of(context).textTheme.bodySmall))
                                : ListView.separated(
                                    padding: const EdgeInsets.all(8),
                                    itemCount: columnItems.length,
                                    separatorBuilder: (_, __) => const SizedBox(height: 8),
                                    itemBuilder: (_, index) => _VehicleCard(item: columnItems[index], onTap: () => onTap(columnItems[index])),
                                  ),
                          ),
                        ],
                      ),
                    ),
                  ),
                );
              })
              .toList(growable: false),
        ),
      );
}

class _TableView extends StatelessWidget {
  const _TableView({required this.items, required this.onTap, required this.onRefresh});

  final List<Map<String, dynamic>> items;
  final ValueChanged<Map<String, dynamic>> onTap;
  final Future<void> Function() onRefresh;

  @override
  Widget build(BuildContext context) => RefreshIndicator(
        onRefresh: onRefresh,
        child: items.isEmpty
            ? ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                children: const [OperationEmptyState(icon: Icons.directions_car_outlined, title: 'No hay captaciones', detail: 'Cambia la búsqueda o registra una nueva captación.')],
              )
            : ListView.separated(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                itemCount: items.length,
                separatorBuilder: (_, __) => const SizedBox(height: 8),
                itemBuilder: (_, index) => _VehicleCard(item: items[index], onTap: () => onTap(items[index])),
              ),
      );
}

class _VehicleCard extends StatelessWidget {
  const _VehicleCard({required this.item, required this.onTap});

  final Map<String, dynamic> item;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final state = '${item['estado_label'] ?? item['estado'] ?? ''}';
    final vehicle = '${item['vehiculo'] ?? ''}'.trim();
    final owner = '${item['propietario'] ?? ''}'.trim();
    final plate = '${item['matricula'] ?? ''}'.trim();
    final commercial = '${item['comercial'] ?? ''}'.trim();
    return Card(
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(children: [
                Expanded(child: Text(vehicle.isEmpty ? 'Vehículo sin identificar' : vehicle, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w800))),
                _Semaforo(value: '${item['semaforo'] ?? ''}'),
              ]),
              const SizedBox(height: 6),
              Text([if (plate.isNotEmpty) plate, if (owner.isNotEmpty) owner].join(' · '), maxLines: 1, overflow: TextOverflow.ellipsis),
              const SizedBox(height: 8),
              Row(children: [
                _Tag(label: state, color: _stateColor(context, '${item['estado'] ?? ''}')),
                const Spacer(),
                if (commercial.isNotEmpty) Flexible(child: Text(commercial, maxLines: 1, overflow: TextOverflow.ellipsis, style: Theme.of(context).textTheme.labelSmall)),
              ]),
            ],
          ),
        ),
      ),
    );
  }
}

class _Tag extends StatelessWidget {
  const _Tag({required this.label, required this.color});
  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
        decoration: BoxDecoration(color: color.withOpacity(.14), borderRadius: BorderRadius.circular(99)),
        child: Text(label, style: TextStyle(color: color, fontSize: 12, fontWeight: FontWeight.w700)),
      );
}

class _Semaforo extends StatelessWidget {
  const _Semaforo({required this.value});
  final String value;

  @override
  Widget build(BuildContext context) {
    final color = switch (value) {
      'rojo' => Colors.red,
      'amarillo' => Colors.amber.shade800,
      'verde' => Colors.green,
      _ => Theme.of(context).colorScheme.outline,
    };
    return Icon(Icons.circle, size: 11, color: color);
  }
}

class VehicleCaptureDetailScreen extends StatefulWidget {
  const VehicleCaptureDetailScreen({super.key, required this.session, required this.moduleSlug, required this.module, required this.id});

  final SessionData session;
  final String moduleSlug;
  final StaffMobileModule module;
  final int id;

  @override
  State<VehicleCaptureDetailScreen> createState() => _VehicleCaptureDetailScreenState();
}

class _VehicleCaptureDetailScreenState extends State<VehicleCaptureDetailScreen> {
  final _repository = const VehicleCaptureRepository();
  final _mutations = MobileMutationRunner();
  late Future<Map<String, dynamic>> _detail = _load();
  late Future<Map<String, dynamic>> _activitySchema = _loadActivitySchema();

  bool _allows(String operation, String method) => widget.module.allows(operation, method);
  Future<Map<String, dynamic>> _load() => _repository.detail(widget.session, moduleSlug: widget.moduleSlug, id: widget.id);
  Future<Map<String, dynamic>> _loadActivitySchema() => _repository.activitySchema(widget.session, moduleSlug: widget.moduleSlug);
  Future<void> _refresh() async {
    setState(() => _detail = _load());
    await _detail;
  }

  @override
  void dispose() {
    _mutations.dispose();
    super.dispose();
  }

  Future<void> _changeState(Map<String, dynamic> item, List<Map<String, dynamic>> states) async {
    if (!_allows('update_status', 'POST')) return;
    final selected = await showModalBottomSheet<String>(
      context: context,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: ListView(
          shrinkWrap: true,
          children: states.map((state) => ListTile(title: Text('${state['label'] ?? state['value']}'), leading: Icon('${state['value']}' == '${item['estado']}' ? Icons.radio_button_checked : Icons.radio_button_unchecked), onTap: () => Navigator.pop(context, '${state['value']}'))).toList(),
        ),
      ),
    );
    if (selected == null || selected == '${item['estado']}') return;
    var reason = '';
    if (selected == 'rechazada') {
      reason = await _askText(context, 'Motivo del rechazo', 'Indica el motivo') ?? '';
      if (reason.trim().isEmpty) return;
    }
    await _mutate(() => _repository.updateStatus(widget.session, moduleSlug: widget.moduleSlug, id: widget.id, state: selected, reason: reason));
  }

  Future<void> _claim() async => _mutate(() => _repository.claim(widget.session, moduleSlug: widget.moduleSlug, id: widget.id));

  Future<void> _transfer() async {
    final reason = await _askText(context, 'Solicitar traspaso', 'Explica por qué necesitas esta captación');
    if (reason == null || reason.trim().isEmpty) return;
    await _mutate(() => _repository.transferRequest(widget.session, moduleSlug: widget.moduleSlug, id: widget.id, reason: reason));
  }

  Future<Map<String, dynamic>?> _activityValues(Future<Map<String, dynamic>?> Function(Map<String, dynamic>) builder) async {
    try {
      final schema = await _activitySchema;
      if (!mounted) return null;
      return await builder(schema);
    } on CrmApiException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(mobileMutationErrorMessage(error))),
        );
      }
      return null;
    }
  }

  Future<void> _registerContact() async {
    if (!_allows('activity_schema', 'GET') || !_allows('contact_create', 'POST')) return;
    final values = await _activityValues(
      (schema) => showDialog<Map<String, dynamic>>(
        context: context,
        builder: (_) => _ContactDialog(schema: schema),
      ),
    );
    if (values == null) return;
    await _mutate(() => _repository.createContact(
          widget.session,
          moduleSlug: widget.moduleSlug,
          id: widget.id,
          values: values,
        ));
  }

  Future<void> _scheduleFollowup() async {
    if (!_allows('activity_schema', 'GET') || !_allows('followup_create', 'POST')) return;
    final values = await _activityValues(
      (schema) => showDialog<Map<String, dynamic>>(
        context: context,
        builder: (_) => _FollowupDialog(schema: schema),
      ),
    );
    if (values == null) return;
    await _mutate(() => _repository.createFollowup(
          widget.session,
          moduleSlug: widget.moduleSlug,
          id: widget.id,
          values: values,
        ));
  }

  Future<void> _completeFollowup(Map<String, dynamic> followup) async {
    if (!_allows('followup_complete', 'POST')) return;
    final values = await _activityValues(
      (schema) => showDialog<Map<String, dynamic>>(
        context: context,
        builder: (_) => _CompleteFollowupDialog(),
      ),
    );
    if (values == null) return;
    await _mutate(() => _repository.completeFollowup(
          widget.session,
          moduleSlug: widget.moduleSlug,
          id: widget.id,
          followupId: _asInt(followup['id']),
          result: '${values['resultado'] ?? ''}',
          newDate: '${values['nueva_fecha'] ?? ''}',
        ));
  }

  Future<void> _mutate(Future<Map<String, dynamic>> Function() action) async {
    try {
      final result = await _mutations.run(action);
      if (!mounted || result == null) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('${result['message'] ?? 'Operación realizada.'}')));
      await _refresh();
    } on CrmApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(mobileMutationErrorMessage(error))));
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('Ficha de captación')),
        body: FutureBuilder<Map<String, dynamic>>(
          future: _detail,
          builder: (context, snapshot) => MobileAsyncView<Map<String, dynamic>>(
            snapshot: snapshot,
            onRetry: _refresh,
            errorLabel: 'No se pudo cargar la ficha.',
            builder: (data) {
              final item = data['item'] is Map ? Map<String, dynamic>.from(data['item'] as Map) : <String, dynamic>{};
              final states = _maps(item['allowed_states'] ?? data['allowed_states']);
              final contacts = _maps(item['contacts']);
              final followups = _maps(item['followups']);
              final history = _maps(item['history']);
              final canEdit = item['puede_editar'] == true;
              return ListView(
                padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
                children: [
                  _DetailHero(item: item),
                  const SizedBox(height: 12),
                  Wrap(spacing: 8, runSpacing: 8, children: [
                    if (_allows('update_status', 'POST') && item['puede_cambiar_estado'] == true) OutlinedButton.icon(onPressed: () => _changeState(item, states), icon: const Icon(Icons.swap_horiz), label: const Text('Cambiar estado')),
                    if (_allows('claim', 'POST') && item['puede_reclamar'] == true) FilledButton.icon(onPressed: _claim, icon: const Icon(Icons.pan_tool_outlined), label: const Text('Reclamar')),
                    if (_allows('transfer_request', 'POST') && item['puede_traspaso'] == true) OutlinedButton.icon(onPressed: _transfer, icon: const Icon(Icons.send_outlined), label: const Text('Pedir traspaso')),
                  ]),
                  if (_allows('contact_create', 'POST') && canEdit || _allows('followup_create', 'POST') && canEdit) ...[
                    const SizedBox(height: 8),
                    Wrap(spacing: 8, runSpacing: 8, children: [
                      if (_allows('contact_create', 'POST') && canEdit) OutlinedButton.icon(onPressed: _registerContact, icon: const Icon(Icons.phone_in_talk_outlined), label: const Text('Registrar contacto')),
                      if (_allows('followup_create', 'POST') && canEdit) OutlinedButton.icon(onPressed: _scheduleFollowup, icon: const Icon(Icons.event_outlined), label: const Text('Programar seguimiento')),
                    ]),
                  ],
                  const SizedBox(height: 16),
                  _DetailSection(title: 'Datos del propietario', children: [
                    _InfoRow(label: 'Nombre', value: item['propietario']),
                    _InfoRow(label: 'Teléfono', value: item['telefono']),
                    _InfoRow(label: 'Teléfono secundario', value: item['prop_tel2']),
                    _InfoRow(label: 'Email', value: item['prop_email']),
                    _InfoRow(label: 'Población', value: item['poblacion']),
                  ]),
                  _DetailSection(title: 'Vehículo y anuncio', children: [
                    _InfoRow(label: 'Matrícula', value: item['matricula']),
                    _InfoRow(label: 'VIN', value: item['vin']),
                    _InfoRow(label: 'Plataforma', value: item['plataforma_label']),
                    _InfoRow(label: 'Precio pedido', value: item['precio_pedido']),
                    _InfoRow(label: 'Notas', value: item['notas_internas']),
                  ]),
                  if (contacts.isNotEmpty) _ContactActivitySection(contacts: contacts),
                  if (followups.isNotEmpty) _FollowupActivitySection(
                    followups: followups,
                    canComplete: canEdit && _allows('followup_complete', 'POST'),
                    onComplete: _completeFollowup,
                  ),
                  if (history.isNotEmpty) _EventSection(title: 'Historial', events: history),
                ],
              );
            },
          ),
        ),
      );
}

class _DetailHero extends StatelessWidget {
  const _DetailHero({required this.item});
  final Map<String, dynamic> item;

  @override
  Widget build(BuildContext context) => Card(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('${item['vehiculo'] ?? 'Vehículo'}', style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800)),
            const SizedBox(height: 8),
            Wrap(spacing: 8, runSpacing: 8, children: [
              _Tag(label: '${item['estado_label'] ?? item['estado'] ?? ''}', color: _stateColor(context, '${item['estado'] ?? ''}')),
              if ('${item['matricula'] ?? ''}'.isNotEmpty) _Tag(label: '${item['matricula']}', color: Theme.of(context).colorScheme.primary),
            ]),
            const SizedBox(height: 12),
            Text('Comercial: ${item['comercial'] ?? 'Sin asignar'}'),
          ]),
        ),
      );
}

class _DetailSection extends StatelessWidget {
  const _DetailSection({required this.title, required this.children});
  final String title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Card(
        margin: const EdgeInsets.only(top: 12),
        child: Padding(padding: const EdgeInsets.all(16), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(title, style: const TextStyle(fontWeight: FontWeight.w800)), const SizedBox(height: 8), ...children])),
      );
}

class _InfoRow extends StatelessWidget {
  const _InfoRow({required this.label, required this.value});
  final String label;
  final dynamic value;

  @override
  Widget build(BuildContext context) {
    final text = value == null ? '' : '$value'.trim();
    if (text.isEmpty) return const SizedBox.shrink();
    return Padding(padding: const EdgeInsets.symmetric(vertical: 4), child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [SizedBox(width: 138, child: Text(label, style: Theme.of(context).textTheme.bodySmall)), Expanded(child: Text(text))]));
  }
}

class _EventSection extends StatelessWidget {
  const _EventSection({required this.title, required this.events});
  final String title;
  final List<Map<String, dynamic>> events;

  @override
  Widget build(BuildContext context) {
    final rows = events
        .map(
          (event) => Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Text(
              event.values
                  .where((value) => '$value'.trim().isNotEmpty)
                  .map((value) => '$value')
                  .join(' · '),
            ),
          ),
        )
        .toList(growable: false);
    return _DetailSection(title: title, children: rows);
  }
}

class _ContactActivitySection extends StatelessWidget {
  const _ContactActivitySection({required this.contacts});

  final List<Map<String, dynamic>> contacts;

  @override
  Widget build(BuildContext context) => _DetailSection(
        title: 'Contactos recientes',
        children: contacts.map((contact) {
          final details = <String>[
            if ('${contact['tipo_label'] ?? ''}'.trim().isNotEmpty) '${contact['tipo_label']}',
            if ('${contact['resultado_label'] ?? ''}'.trim().isNotEmpty) '${contact['resultado_label']}',
            if ('${contact['usuario'] ?? ''}'.trim().isNotEmpty) 'por ${contact['usuario']}',
          ];
          return Card(
            margin: const EdgeInsets.only(bottom: 8),
            color: Theme.of(context).colorScheme.surfaceContainerHighest,
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('${contact['fecha'] ?? ''}', style: Theme.of(context).textTheme.labelMedium),
                  if (details.isNotEmpty) ...[
                    const SizedBox(height: 4),
                    Text(details.join(' · '), style: const TextStyle(fontWeight: FontWeight.w700)),
                  ],
                  if ('${contact['notas'] ?? ''}'.trim().isNotEmpty) ...[
                    const SizedBox(height: 6),
                    Text('${contact['notas']}'),
                  ],
                  if ('${contact['interes_label'] ?? ''}'.trim().isNotEmpty || '${contact['objecion_label'] ?? ''}'.trim().isNotEmpty) ...[
                    const SizedBox(height: 6),
                    Text([
                      if ('${contact['interes_label'] ?? ''}'.trim().isNotEmpty) 'Interés: ${contact['interes_label']}',
                      if ('${contact['objecion_label'] ?? ''}'.trim().isNotEmpty) 'Objeción: ${contact['objecion_label']}',
                    ].join(' · '), style: Theme.of(context).textTheme.bodySmall),
                  ],
                ],
              ),
            ),
          );
        }).toList(growable: false),
      );
}

class _FollowupActivitySection extends StatelessWidget {
  const _FollowupActivitySection({required this.followups, required this.canComplete, required this.onComplete});

  final List<Map<String, dynamic>> followups;
  final bool canComplete;
  final Future<void> Function(Map<String, dynamic>) onComplete;

  @override
  Widget build(BuildContext context) => _DetailSection(
        title: 'Seguimientos',
        children: followups.map((followup) {
          final pending = '${followup['estado'] ?? ''}' == 'pendiente';
          return Card(
            margin: const EdgeInsets.only(bottom: 8),
            color: Theme.of(context).colorScheme.surfaceContainerHighest,
            child: ListTile(
              contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 2),
              title: Text('${followup['motivo'] ?? 'Seguimiento'}', style: const TextStyle(fontWeight: FontWeight.w700)),
              subtitle: Text([
                '${followup['fecha_prevista'] ?? ''}',
                if ('${followup['prioridad_label'] ?? ''}'.trim().isNotEmpty) '${followup['prioridad_label']}',
                if (!pending && '${followup['resultado'] ?? ''}'.trim().isNotEmpty) '${followup['resultado']}',
              ].join(' · ')),
              trailing: pending && canComplete
                  ? TextButton(onPressed: () => onComplete(followup), child: const Text('Completar'))
                  : _Tag(label: pending ? 'Pendiente' : 'Completado', color: pending ? Colors.orange : Colors.green),
            ),
          );
        }).toList(growable: false),
      );
}

class _ContactDialog extends StatefulWidget {
  const _ContactDialog({required this.schema});

  final Map<String, dynamic> schema;

  @override
  State<_ContactDialog> createState() => _ContactDialogState();
}

class _ContactDialogState extends State<_ContactDialog> {
  final _formKey = GlobalKey<FormState>();
  final _date = TextEditingController(text: _activityDate());
  final _duration = TextEditingController();
  final _notes = TextEditingController();
  final _nextDate = TextEditingController();
  final _followupReason = TextEditingController();
  String _type = '';
  String _result = '';
  String _objection = '';
  String _interest = '';

  @override
  void initState() {
    super.initState();
    final defaults = widget.schema['defaults'] is Map
        ? Map<String, dynamic>.from(widget.schema['defaults'] as Map)
        : const <String, dynamic>{};
    _type = '${defaults['tipo'] ?? ''}';
    _result = '${defaults['resultado'] ?? ''}';
  }

  @override
  void dispose() {
    for (final controller in [_date, _duration, _notes, _nextDate, _followupReason]) controller.dispose();
    super.dispose();
  }

  List<Map<String, String>> _optionsFor(String key) => _schemaOptions(widget.schema, key);

  void _submit() {
    if (!_formKey.currentState!.validate()) return;
    final values = <String, dynamic>{
      'fecha': _date.text.trim(),
      'tipo': _type,
      'resultado': _result,
      if (_duration.text.trim().isNotEmpty) 'duracion': _duration.text.trim(),
      if (_notes.text.trim().isNotEmpty) 'notas': _notes.text.trim(),
      if (_objection.isNotEmpty) 'objecion': _objection,
      if (_interest.isNotEmpty) 'interes': _interest,
      if (_nextDate.text.trim().isNotEmpty) 'proximo_seguimiento': _nextDate.text.trim(),
      if (_followupReason.text.trim().isNotEmpty) 'seguimiento_motivo': _followupReason.text.trim(),
    };
    Navigator.of(context).pop(values);
  }

  @override
  Widget build(BuildContext context) {
    final objections = _optionsFor('objecion');
    final interests = _optionsFor('interes');
    return AlertDialog(
      title: const Text('Registrar contacto'),
      content: SizedBox(
        width: 520,
        child: Form(
          key: _formKey,
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                _activityText(_date, 'Fecha y hora', required: true, hint: 'YYYY-MM-DD HH:MM'),
                _activitySelect('Tipo', _type, _optionsFor('contacto_tipo'), (value) => setState(() => _type = value), required: true),
                _activitySelect('Resultado', _result, _optionsFor('contacto_resultado'), (value) => setState(() => _result = value), required: true),
                _activityText(_duration, 'Duración (MM:SS)', hint: 'Opcional'),
                _activityText(_notes, 'Notas', maxLines: 4, hint: 'Qué se habló y próximos pasos'),
                if (interests.isNotEmpty) _activitySelect('Interés', _interest, interests, (value) => setState(() => _interest = value)),
                if (objections.isNotEmpty) _activitySelect('Objeción', _objection, objections, (value) => setState(() => _objection = value)),
                const Divider(height: 24),
                _activityText(_nextDate, 'Próximo seguimiento', hint: 'Opcional · YYYY-MM-DD HH:MM'),
                _activityText(_followupReason, 'Motivo del seguimiento', hint: 'Opcional'),
              ],
            ),
          ),
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancelar')),
        FilledButton(onPressed: _submit, child: const Text('Guardar')),
      ],
    );
  }
}

class _FollowupDialog extends StatefulWidget {
  const _FollowupDialog({required this.schema});

  final Map<String, dynamic> schema;

  @override
  State<_FollowupDialog> createState() => _FollowupDialogState();
}

class _FollowupDialogState extends State<_FollowupDialog> {
  final _formKey = GlobalKey<FormState>();
  final _date = TextEditingController(text: _activityDate(offset: const Duration(days: 1)));
  final _reason = TextEditingController();
  String _priority = '';

  @override
  void initState() {
    super.initState();
    final defaults = widget.schema['defaults'] is Map
        ? Map<String, dynamic>.from(widget.schema['defaults'] as Map)
        : const <String, dynamic>{};
    _priority = '${defaults['prioridad'] ?? ''}';
  }

  @override
  void dispose() {
    _date.dispose();
    _reason.dispose();
    super.dispose();
  }

  void _submit() {
    if (!_formKey.currentState!.validate()) return;
    Navigator.of(context).pop(<String, dynamic>{
      'fecha_prevista': _date.text.trim(),
      'motivo': _reason.text.trim(),
      'prioridad': _priority,
    });
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: const Text('Programar seguimiento'),
        content: SizedBox(
          width: 520,
          child: Form(
            key: _formKey,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                _activityText(_date, 'Fecha y hora', required: true, hint: 'YYYY-MM-DD HH:MM'),
                _activityText(_reason, 'Motivo', required: true, maxLines: 3),
                _activitySelect('Prioridad', _priority, _schemaOptions(widget.schema, 'prioridad'), (value) => setState(() => _priority = value), required: true),
              ],
            ),
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancelar')),
          FilledButton(onPressed: _submit, child: const Text('Guardar')),
        ],
      );
}

class _CompleteFollowupDialog extends StatefulWidget {
  const _CompleteFollowupDialog();

  @override
  State<_CompleteFollowupDialog> createState() => _CompleteFollowupDialogState();
}

class _CompleteFollowupDialogState extends State<_CompleteFollowupDialog> {
  final _formKey = GlobalKey<FormState>();
  final _result = TextEditingController();
  final _newDate = TextEditingController();

  @override
  void dispose() {
    _result.dispose();
    _newDate.dispose();
    super.dispose();
  }

  void _submit() {
    if (!_formKey.currentState!.validate()) return;
    Navigator.of(context).pop(<String, dynamic>{
      'resultado': _result.text.trim(),
      'nueva_fecha': _newDate.text.trim(),
    });
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
        title: const Text('Completar seguimiento'),
        content: SizedBox(
          width: 520,
          child: Form(
            key: _formKey,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                _activityText(_result, 'Resultado', required: true, maxLines: 4),
                _activityText(_newDate, 'Reprogramar para', hint: 'Opcional · YYYY-MM-DD HH:MM'),
              ],
            ),
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancelar')),
          FilledButton(onPressed: _submit, child: const Text('Completar')),
        ],
      );
}

Widget _activityText(
  TextEditingController controller,
  String label, {
  bool required = false,
  String? hint,
  int maxLines = 1,
}) => Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: TextFormField(
        controller: controller,
        maxLines: maxLines,
        decoration: InputDecoration(labelText: required ? '$label *' : label, hintText: hint, border: const OutlineInputBorder()),
        validator: required ? (value) => value == null || value.trim().isEmpty ? 'Este campo es obligatorio.' : null : null,
      ),
    );

Widget _activitySelect(
  String label,
  String value,
  List<Map<String, String>> options,
  ValueChanged<String> onChanged, {
  bool required = false,
}) => Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: DropdownButtonFormField<String>(
        value: options.any((option) => option['value'] == value) ? value : null,
        decoration: InputDecoration(labelText: required ? '$label *' : label, border: const OutlineInputBorder()),
        items: options.map((option) => DropdownMenuItem<String>(value: option['value'], child: Text(option['label'] ?? option['value'] ?? ''))).toList(growable: false),
        onChanged: (next) {
          if (next != null) onChanged(next);
        },
        validator: required ? (next) => next == null || next.isEmpty ? 'Selecciona una opción.' : null : null,
      ),
    );

class VehicleCaptureFormScreen extends StatefulWidget {
  const VehicleCaptureFormScreen({super.key, required this.session, required this.moduleSlug, required this.module});
  final SessionData session;
  final String moduleSlug;
  final StaffMobileModule module;

  @override
  State<VehicleCaptureFormScreen> createState() => _VehicleCaptureFormScreenState();
}

class _VehicleCaptureFormScreenState extends State<VehicleCaptureFormScreen> {
  final _repository = const VehicleCaptureRepository();
  final _mutations = MobileMutationRunner();
  final _formKey = GlobalKey<FormState>();
  final _controllers = <String, TextEditingController>{};
  late Future<Map<String, dynamic>> _schema = _load();
  String _state = 'nueva';
  String _type = 'compra_directa';
  String _priority = 'media';
  String _platform = '';

  bool _allows(String operation, String method) => widget.module.allows(operation, method);
  Future<Map<String, dynamic>> _load() => _repository.newSchema(widget.session, moduleSlug: widget.moduleSlug);

  TextEditingController _controller(String key) => _controllers.putIfAbsent(key, TextEditingController.new);

  @override
  void dispose() {
    for (final controller in _controllers.values) controller.dispose();
    _mutations.dispose();
    super.dispose();
  }

  Map<String, dynamic> _values() {
    final values = <String, dynamic>{for (final entry in _controllers.entries) entry.key: entry.value.text};
    values['estado'] = _state;
    values['tipo_adquisicion'] = _type;
    values['prioridad'] = _priority;
    if (_platform.isNotEmpty) values['plataforma'] = _platform;
    return values;
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    final values = _values();
    try {
      final duplicate = await _mutations.run(() => _repository.duplicateCheck(widget.session, moduleSlug: widget.moduleSlug, values: values));
      if (!mounted || duplicate == null) return;
      final blocking = _asInt(duplicate['blocking']);
      final warnings = _asInt(duplicate['warnings']);
      if (blocking > 0) {
        await _showDuplicateDialog(duplicate, blocking: true);
        return;
      }
      if (warnings > 0) {
        final confirmed = await _showDuplicateDialog(duplicate, blocking: false);
        if (!confirmed || !mounted) return;
        final confirmation = await _mutations.run(() => _repository.duplicateConfirm(widget.session, moduleSlug: widget.moduleSlug, values: values));
        if (confirmation == null) return;
        values['duplicate_token'] = confirmation['token'];
      }
      final result = await _mutations.run(() => _repository.create(widget.session, moduleSlug: widget.moduleSlug, values: values));
      if (!mounted || result == null) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('${result['message'] ?? 'Captación creada.'}')));
      Navigator.of(context).pop(true);
    } on CrmApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(mobileMutationErrorMessage(error))));
    }
  }

  Future<bool> _showDuplicateDialog(Map<String, dynamic> duplicate, {required bool blocking}) async {
    final candidates = _maps(duplicate['candidates']);
    final result = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(blocking ? 'Captación posiblemente duplicada' : 'Revisa posibles duplicados'),
        content: SizedBox(
          width: 420,
          child: SingleChildScrollView(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(blocking ? 'El CRM bloquea esta alta porque ya existe una captación coincidente.' : 'No se ha encontrado un bloqueo, pero hay coincidencias que debes confirmar.'),
            const SizedBox(height: 12),
            ...candidates.map((candidate) => ListTile(contentPadding: EdgeInsets.zero, title: Text('${candidate['vehiculo'] ?? candidate['propietario'] ?? 'Captación'}'), subtitle: Text('${candidate['motivo'] ?? candidate['estado_label'] ?? ''}'))),
          ])),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cerrar')),
          if (!blocking) FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('No es la misma')),
        ],
      ),
    );
    return result == true;
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('Nueva captación')),
        body: FutureBuilder<Map<String, dynamic>>(
          future: _schema,
          builder: (context, snapshot) => MobileAsyncView<Map<String, dynamic>>(
            snapshot: snapshot,
            onRetry: () async => setState(() => _schema = _load()),
            errorLabel: 'No se pudo cargar el formulario.',
            builder: (data) {
              final fields = _maps(data['fields']);
              final options = data['options'] is Map ? Map<String, dynamic>.from(data['options'] as Map) : const <String, dynamic>{};
              final defaults = data['defaults'] is Map ? Map<String, dynamic>.from(data['defaults'] as Map) : const <String, dynamic>{};
              if (_state == 'nueva' && defaults['estado'] != null) _state = '${defaults['estado']}';
              if (_type == 'compra_directa' && defaults['tipo_adquisicion'] != null) _type = '${defaults['tipo_adquisicion']}';
              if (_priority == 'media' && defaults['prioridad'] != null) _priority = '${defaults['prioridad']}';
              return Form(
                key: _formKey,
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
                  children: [
                    const Text('Registra el propietario y los datos disponibles. El CRM comprobará duplicados antes de guardar.', style: TextStyle(height: 1.35)),
                    const SizedBox(height: 16),
                    ...fields.map((field) => _field(field, options)),
                    const SizedBox(height: 8),
                    _select(label: 'Estado inicial', value: _state, options: _options(options['estado']), onChanged: (value) => setState(() => _state = value)),
                    _select(label: 'Tipo de captación', value: _type, options: _options(options['tipo_adquisicion']), onChanged: (value) => setState(() => _type = value)),
                    _select(label: 'Prioridad', value: _priority, options: _options(options['prioridad']), onChanged: (value) => setState(() => _priority = value)),
                    const SizedBox(height: 16),
                    ListenableBuilder(
                      listenable: _mutations,
                      builder: (context, _) => SizedBox(
                        width: double.infinity,
                        child: FilledButton.icon(
                          onPressed: _mutations.busy ? null : _submit,
                          icon: const Icon(Icons.save_outlined),
                          label: Text(
                            _mutations.busy
                                ? 'Comprobando…'
                                : 'Comprobar y guardar',
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              );
            },
          ),
        ),
      );

  Widget _field(Map<String, dynamic> field, Map<String, dynamic> options) {
    final key = '${field['key'] ?? ''}';
    final type = '${field['type'] ?? 'text'}';
    if (type == 'select') {
      final list = _options(options[key]);
      final selected = list.any((option) => option['value'] == _platform) ? _platform : (list.isEmpty ? '' : list.first['value']!);
      if (key == 'plataforma' && _platform.isEmpty) _platform = selected;
      return _select(label: '${field['label'] ?? key}', value: selected, options: list, onChanged: (value) => setState(() { if (key == 'plataforma') _platform = value; }));
    }
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: TextFormField(
        controller: _controller(key),
        keyboardType: type == 'number' || type == 'currency' ? const TextInputType.numberWithOptions(decimal: true) : type == 'tel' ? TextInputType.phone : type == 'email' ? TextInputType.emailAddress : TextInputType.text,
        maxLines: type == 'multiline' ? 4 : 1,
        decoration: InputDecoration(labelText: '${field['label'] ?? key}${field['required'] == true ? ' *' : ''}', border: const OutlineInputBorder()),
        validator: field['required'] == true ? (value) => value == null || value.trim().isEmpty ? 'Este campo es obligatorio.' : null : null,
      ),
    );
  }

  Widget _select({
    required String label,
    required String value,
    required List<Map<String, String>> options,
    required ValueChanged<String> onChanged,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: DropdownButtonFormField<String>(
        value: options.any((option) => option['value'] == value)
            ? value
            : null,
        decoration: InputDecoration(
          labelText: label,
          border: const OutlineInputBorder(),
        ),
        items: options
            .map(
              (option) => DropdownMenuItem(
                value: option['value'],
                child: Text(option['label'] ?? option['value'] ?? ''),
              ),
            )
            .toList(growable: false),
        onChanged: (next) {
          if (next != null) onChanged(next);
        },
      ),
    );
  }
}

Future<String?> _askText(BuildContext context, String title, String hint) async {
  final controller = TextEditingController();
  final result = await showDialog<String>(
    context: context,
    builder: (context) => AlertDialog(
      title: Text(title),
      content: TextField(controller: controller, autofocus: true, maxLines: 3, decoration: InputDecoration(hintText: hint, border: const OutlineInputBorder())),
      actions: [TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancelar')), FilledButton(onPressed: () => Navigator.pop(context, controller.text), child: const Text('Continuar'))],
    ),
  );
  controller.dispose();
  return result;
}

List<Map<String, dynamic>> _maps(dynamic value) => value is List
    ? value.whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList(growable: false)
    : const <Map<String, dynamic>>[];

List<Map<String, String>> _options(dynamic value) => value is List
    ? value.whereType<Map>().map((item) => <String, String>{'value': '${item['value'] ?? ''}', 'label': '${item['label'] ?? item['value'] ?? ''}'}).where((item) => item['value']!.isNotEmpty).toList(growable: false)
    : const <Map<String, String>>[];

List<Map<String, String>> _schemaOptions(Map<String, dynamic> schema, String key) {
  final options = schema['options'];
  if (options is! Map) return const <Map<String, String>>[];
  return _options(options[key]);
}

String _activityDate({Duration offset = Duration.zero}) {
  final date = DateTime.now().add(offset).toLocal();
  String two(int value) => value.toString().padLeft(2, '0');
  return '${date.year}-${two(date.month)}-${two(date.day)} ${two(date.hour)}:${two(date.minute)}';
}

int _asInt(dynamic value) => value is int ? value : int.tryParse('$value') ?? 0;

Color _stateColor(BuildContext context, String state) => switch (state) {
      'nueva' => Colors.blue,
      'contactada' => Colors.indigo,
      'cita' => Colors.deepPurple,
      'inspeccionada' => Colors.teal,
      'oferta' => Colors.orange,
      'negociando' => Colors.amber.shade800,
      'comprada' => Colors.green,
      'rechazada' || 'archivada' => Colors.grey,
      'liberada' => Colors.pink,
      _ => Theme.of(context).colorScheme.primary,
    };
