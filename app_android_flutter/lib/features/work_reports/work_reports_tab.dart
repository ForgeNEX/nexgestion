import 'dart:convert';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:image_picker/image_picker.dart';
import 'package:latlong2/latlong.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/models/session_data.dart';
import '../../core/models/staff_mobile_module.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/mobile_attachment_reader.dart';
import '../../core/widgets/operation_visuals.dart';
import 'free_report_screen.dart';
import 'work_reports_repository.dart';

class WorkReportsTab extends StatefulWidget {
  const WorkReportsTab({
    super.key,
    required this.session,
    required this.moduleSlug,
    this.module,
  });

  final SessionData session;
  final String moduleSlug;
  final StaffMobileModule? module;

  @override
  State<WorkReportsTab> createState() => _WorkReportsTabState();
}

class _WorkReportsTabState extends State<WorkReportsTab> {
  final _repository = const WorkReportsRepository();
  late Future<List<Map<String, dynamic>>> _future;

  bool _allows(String operation, String method) =>
      widget.module?.allows(operation, method) ?? false;

  bool get _canFreeReport =>
      _allows('free_templates', 'GET') &&
      _allows('free_reports', 'GET') &&
      _allows('submit_free_report', 'POST');

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<List<Map<String, dynamic>>> _load() => _repository.dashboard(
    widget.session,
    moduleSlug: widget.moduleSlug,
  );

  Future<void> _reload() async {
    setState(() => _future = _load());
    await _future;
  }

  Future<void> _openFreeReport() async {
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => FreeReportScreen(
          session: widget.session,
          moduleSlug: widget.moduleSlug,
        ),
      ),
    );
    if (mounted) await _reload();
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<List<Map<String, dynamic>>>(
    future: _future,
    builder: (context, snapshot) {
      if (snapshot.connectionState != ConnectionState.done) {
        return const Center(child: CircularProgressIndicator());
      }
      if (snapshot.hasError) {
        final message = snapshot.error is CrmApiException
            ? (snapshot.error as CrmApiException).message
            : 'No se pudieron cargar tus rutas.';
        return _MessageState(message: message, action: _reload);
      }
      final tasks = snapshot.data ?? const [];
      if (tasks.isEmpty) {
        return Column(
          children: [
            const Padding(
              padding: EdgeInsets.fromLTRB(16, 16, 16, 0),
              child: OperationSectionHeader(
                title: 'Partes y rutas',
                subtitle: 'Consulta tus rutas, paradas y formularios asignados.',
              ),
            ),
            Expanded(
              child: _MessageState(
                message: 'No tienes rutas asignadas para los próximos días.',
                action: _reload,
                actionLabel: 'Actualizar',
              ),
            ),
            if (_canFreeReport) FreeReportLauncher(onTap: _openFreeReport),
          ],
        );
      }
      return RefreshIndicator(
        onRefresh: _reload,
        child: ListView.separated(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 28),
          itemCount: tasks.length + 1 + (_canFreeReport ? 1 : 0),
          separatorBuilder: (_, _) => const SizedBox(height: 12),
          itemBuilder: (context, index) {
            if (index == 0) {
              return const OperationSectionHeader(
                title: 'Partes y rutas',
                subtitle: 'Consulta tus rutas, paradas y formularios asignados.',
              );
            }
            if (_canFreeReport && index == 1) {
              return FreeReportLauncher(onTap: _openFreeReport);
            }
            final task = tasks[index - 1 - (_canFreeReport ? 1 : 0)];
            final planId = int.tryParse('${task['id'] ?? 0}') ?? 0;
            final points = int.tryParse('${task['point_count'] ?? 0}') ?? 0;
            final completed = int.tryParse('${task['completed_points'] ?? 0}') ?? 0;
            final forms = int.tryParse('${task['form_count'] ?? 0}') ?? 0;
            final delivered = int.tryParse('${task['delivered_forms'] ?? 0}') ?? 0;
            final state = _deliveryState(task, delivered: delivered, total: forms);
            return Card(
              clipBehavior: Clip.antiAlias,
              child: ListTile(
                contentPadding: const EdgeInsets.all(16),
                minVerticalPadding: 14,
                leading: CircleAvatar(
                  radius: 24,
                  child: Text('${completed + 1}/$points'),
                ),
                title: Text(
                  '${task['title'] ?? 'Ruta asignada'}',
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
                subtitle: Padding(
                  padding: const EdgeInsets.only(top: 6),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text('${_formatDate(task['plan_date'])} · $completed de $points paradas'), const SizedBox(height: 4), Text('$delivered / $forms formularios · $state', style: TextStyle(color: Theme.of(context).colorScheme.secondary))]),
                ),
                trailing: const Icon(Icons.chevron_right),
                onTap: planId <= 0
                    ? null
                    : () async {
                        await Navigator.of(context).push(
                          MaterialPageRoute(
                            builder: (_) => _RouteDetailScreen(
                              session: widget.session,
                              moduleSlug: widget.moduleSlug,
                              planId: planId,
                              module: widget.module,
                            ),
                          ),
                        );
                        if (mounted) _reload();
                      },
              ),
            );
          },
        ),
      );
    },
  );
}

class _RouteDetailScreen extends StatefulWidget {
  const _RouteDetailScreen({
    required this.session,
    required this.moduleSlug,
    required this.planId,
    this.module,
  });

  final SessionData session;
  final String moduleSlug;
  final int planId;
  final StaffMobileModule? module;

  @override
  State<_RouteDetailScreen> createState() => _RouteDetailScreenState();
}

class _RouteDetailScreenState extends State<_RouteDetailScreen> {
  final _repository = const WorkReportsRepository();
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() => _repository.task(
    widget.session,
    moduleSlug: widget.moduleSlug,
    planId: widget.planId,
  );

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Ruta asignada')),
    body: FutureBuilder<Map<String, dynamic>>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState != ConnectionState.done) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) {
          return _MessageState(message: 'No se pudo abrir esta ruta.', action: () async => setState(() => _future = _load()));
        }
        final data = snapshot.data ?? const <String, dynamic>{};
        final task = data['task'] is Map ? Map<String, dynamic>.from(data['task']) : const <String, dynamic>{};
        final points = data['points'] is List
            ? (data['points'] as List).whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList(growable: false)
            : const <Map<String, dynamic>>[];
        final forms = data['forms'] is List
            ? (data['forms'] as List)
                  .whereType<Map>()
                  .map((item) => Map<String, dynamic>.from(item))
                  .toList(growable: false)
            : const <Map<String, dynamic>>[];
        final taskForms = forms.where((form) => _formPointId(form) == 0).toList(growable: false);
        return Column(
          children: [
            Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text('${task['title'] ?? 'Ruta'}', style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800)),
                  if ('${task['notes'] ?? ''}'.trim().isNotEmpty) ...[
                    const SizedBox(height: 6),
                    Text('${task['notes']}'),
                  ],
                  if (points.isNotEmpty) ...[
                    const SizedBox(height: 14),
                    _RouteMap(points: points),
                  ],
                  const SizedBox(height: 14),
                  FilledButton.icon(
                    onPressed: () => _openRoute(points),
                    icon: const Icon(Icons.navigation_outlined),
                    label: const Text('Abrir ruta en Google Maps'),
                  ),
                  if (taskForms.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: 8),
                      child: FilledButton.tonalIcon(
                        onPressed: () async {
                          await Navigator.of(context).push(
                            MaterialPageRoute(
                              builder: (_) => _TaskFormsScreen(
                                session: widget.session,
                                moduleSlug: widget.moduleSlug,
                                planId: widget.planId,
                                module: widget.module,
                                forms: taskForms,
                                title: 'Cierre de la tarea',
                                scopeDescription: 'Completa estos formularios cuando hayas terminado toda la ruta.',
                              ),
                            ),
                          );
                          if (mounted) setState(() => _future = _load());
                        },
                        icon: const Icon(Icons.assignment_outlined),
                        label: Text('Completar al finalizar (${taskForms.length})'),
                      ),
                    ),
                ],
              ),
            ),
            const Divider(height: 1),
            Expanded(
              child: ListView.separated(
                padding: const EdgeInsets.all(16),
                itemCount: points.length,
                separatorBuilder: (_, _) => const SizedBox(height: 10),
                itemBuilder: (context, index) {
                  final point = points[index];
                  final pointId = int.tryParse('${point['id'] ?? 0}') ?? 0;
                  final pointForms = forms.where((form) => _formPointId(form) == pointId).toList(growable: false);
                  return Card(
                    child: Column(
                      children: [
                        ListTile(
                          minVerticalPadding: 12,
                          leading: CircleAvatar(child: Text('${index + 1}')),
                          title: Text('${point['title'] ?? 'Parada'}', style: const TextStyle(fontWeight: FontWeight.w700)),
                          subtitle: Text([
                            if ('${point['client_name'] ?? ''}'.isNotEmpty) '${point['client_name']}',
                            if ('${point['address'] ?? ''}'.isNotEmpty) '${point['address']}',
                            _pointStatus(point['status']),
                          ].join('\n')),
                          isThreeLine: true,
                          trailing: IconButton(
                            tooltip: 'Abrir destino en Google Maps',
                            icon: const Icon(Icons.directions_outlined),
                            onPressed: () => _openPoint(point),
                          ),
                        ),
                        if (pointForms.isNotEmpty) ...[
                          const Divider(height: 1),
                          Padding(
                            padding: const EdgeInsets.fromLTRB(16, 10, 16, 14),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.stretch,
                              children: [
                                Text(
                                  pointForms.length == 1
                                      ? 'Debes completar un formulario en esta parada'
                                      : 'Debes completar ${pointForms.length} formularios en esta parada',
                                  style: Theme.of(context).textTheme.labelLarge?.copyWith(fontWeight: FontWeight.w700),
                                ),
                                const SizedBox(height: 8),
                                FilledButton.tonalIcon(
                                  onPressed: () async {
                                    await Navigator.of(context).push(
                                      MaterialPageRoute(
                                        builder: (_) => _TaskFormsScreen(
                                          session: widget.session,
                                          moduleSlug: widget.moduleSlug,
                                          planId: widget.planId,
                                          module: widget.module,
                                          forms: pointForms,
                                          title: 'Formularios de esta parada',
                                          scopeDescription: 'Completa estos formularios antes de dar por terminada esta parada.',
                                        ),
                                      ),
                                    );
                                    if (mounted) setState(() => _future = _load());
                                  },
                                  icon: const Icon(Icons.assignment_turned_in_outlined),
                                  label: const Text('Completar formularios de esta parada'),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ],
                    ),
                  );
                },
              ),
            ),
          ],
        );
      },
    ),
  );

  Future<_MapProvider?> _chooseProvider() => showModalBottomSheet<_MapProvider>(
    context: context,
    showDragHandle: true,
    builder: (context) => SafeArea(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          ListTile(title: const Text('Abrir ruta con'), dense: true),
          ListTile(leading: const Icon(Icons.map_outlined), title: const Text('Google Maps'), onTap: () => Navigator.pop(context, _MapProvider.google)),
          ListTile(leading: const Icon(Icons.navigation_outlined), title: const Text('Apple Maps'), onTap: () => Navigator.pop(context, _MapProvider.apple)),
          ListTile(leading: const Icon(Icons.public), title: const Text('OpenStreetMap'), onTap: () => Navigator.pop(context, _MapProvider.osm)),
          const SizedBox(height: 8),
        ],
      ),
    ),
  );

  Future<void> _openRoute(List<Map<String, dynamic>> points) async {
    if (points.isEmpty) return;
    final provider = await _chooseProvider();
    if (provider == null) return;
    final destinations = points
        .map((point) => '${point['lat']},${point['lng']}')
        .where((value) => !value.startsWith('null'))
        .toList(growable: false);
    if (destinations.isEmpty) return;
    final uri = _routeUri(provider, destinations);
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }

  Future<void> _openPoint(Map<String, dynamic> point) async {
    final provider = await _chooseProvider();
    if (provider == null) return;
    final destination = '${point['lat']},${point['lng']}';
    final uri = _routeUri(provider, [destination]);
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }
}

enum _MapProvider { google, apple, osm }

Uri _routeUri(_MapProvider provider, List<String> destinations) {
  final first = destinations.first;
  final last = destinations.last;
  return switch (provider) {
    _MapProvider.apple => Uri.https('maps.apple.com', '/', {'saddr': first, 'daddr': last, 'dirflg': 'd'}),
    _MapProvider.osm => Uri.https('www.openstreetmap.org', '/directions', {'engine': 'fossgis_osrm_car', 'route': destinations.join(';')}),
    _MapProvider.google => Uri.https('www.google.com', '/maps/dir/', {'api': '1', 'origin': first, 'destination': last, if (destinations.length > 2) 'waypoints': destinations.sublist(1, destinations.length - 1).join('|'), 'travelmode': 'driving'}),
  };
}

int _formPointId(Map<String, dynamic> form) => int.tryParse('${form['point_id'] ?? 0}') ?? 0;

class _MessageState extends StatelessWidget {
  const _MessageState({required this.message, required this.action, this.actionLabel = 'Reintentar'});

  final String message;
  final Future<void> Function() action;
  final String actionLabel;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(28),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.route_outlined, size: 44),
          const SizedBox(height: 14),
          Text(message, textAlign: TextAlign.center),
          const SizedBox(height: 14),
          OutlinedButton(onPressed: action, child: Text(actionLabel)),
        ],
      ),
    ),
  );
}

class _RouteMap extends StatelessWidget {
  const _RouteMap({required this.points});

  final List<Map<String, dynamic>> points;

  @override
  Widget build(BuildContext context) {
    final route = <LatLng>[];
    for (final point in points) {
      final latitude = double.tryParse('${point['lat'] ?? ''}');
      final longitude = double.tryParse('${point['lng'] ?? ''}');
      if (latitude != null && longitude != null) {
        route.add(LatLng(latitude, longitude));
      }
    }
    if (route.isEmpty) return const SizedBox.shrink();

    final color = Theme.of(context).colorScheme.primary;
    return Semantics(
      label: 'Mapa de la ruta con ${route.length} paradas',
      child: ClipRRect(
        borderRadius: BorderRadius.circular(16),
        child: SizedBox(
          height: 220,
          child: Stack(
            children: [
              FlutterMap(
                options: MapOptions(initialCenter: route.first, initialZoom: route.length == 1 ? 14 : 11),
                children: [
                  TileLayer(
                    urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
                    userAgentPackageName: 'es.forgenex.nexgestion',
                  ),
                  if (route.length > 1)
                    PolylineLayer(polylines: [Polyline(points: route, color: color, strokeWidth: 4)]),
                  MarkerLayer(
                    markers: [
                      for (var index = 0; index < route.length; index++)
                        Marker(
                          point: route[index],
                          width: 34,
                          height: 34,
                          child: CircleAvatar(
                            backgroundColor: _markerColor(points[index]['marker_color'], color),
                            foregroundColor: Theme.of(context).colorScheme.onPrimary,
                            child: Text('${index + 1}', style: const TextStyle(fontWeight: FontWeight.w800)),
                          ),
                        ),
                    ],
                  ),
                ],
              ),
              const Positioned(
                right: 6,
                bottom: 4,
                child: DecoratedBox(
                  decoration: BoxDecoration(color: Color(0xCCFFFFFF)),
                  child: Padding(
                    padding: EdgeInsets.symmetric(horizontal: 4, vertical: 2),
                    child: Text('© OpenStreetMap', style: TextStyle(fontSize: 10, color: Colors.black87)),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

Color _markerColor(Object? raw, Color fallback) {
  final value = '${raw ?? ''}'.trim();
  if (!RegExp(r'^#[0-9a-fA-F]{6}$').hasMatch(value)) return fallback;
  return Color(int.parse(value.substring(1), radix: 16) | 0xFF000000);
}

class _TaskFormsScreen extends StatelessWidget {
  const _TaskFormsScreen({
    required this.session,
    required this.moduleSlug,
    required this.planId,
    required this.forms,
    required this.title,
    required this.scopeDescription,
    this.module,
  });

  final SessionData session;
  final String moduleSlug;
  final int planId;
  final List<Map<String, dynamic>> forms;
  final String title;
  final String scopeDescription;
  final StaffMobileModule? module;

  @override
  Widget build(BuildContext context) {
    final allSubmitted = forms.isNotEmpty && forms.every((form) => const {'submitted', 'approved'}.contains('${form['delivery_status'] ?? ''}'));
    final visibleForms = allSubmitted ? forms : forms.where((form) => !const {'submitted', 'approved'}.contains('${form['delivery_status'] ?? ''}')).toList(growable: false);
    return Scaffold(
    appBar: AppBar(title: Text(title)),
    body: ListView.separated(
      padding: const EdgeInsets.all(16),
      itemCount: visibleForms.length + 1,
      separatorBuilder: (_, index) => SizedBox(height: index == 0 ? 14 : 10),
      itemBuilder: (context, index) {
        if (index == 0) {
          return DecoratedBox(
            decoration: BoxDecoration(
              color: Theme.of(context).colorScheme.secondaryContainer,
              borderRadius: BorderRadius.circular(12),
            ),
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Text(scopeDescription),
            ),
          );
        }
        final form = visibleForms[index - 1];
        final assignmentId = int.tryParse('${form['id'] ?? 0}') ?? 0;
        return Card(
          child: ListTile(
            contentPadding: const EdgeInsets.all(16),
            leading: Icon(
              '${form['delivery_status']}' == 'submitted'
                  ? Icons.check_circle_outline
                  : Icons.description_outlined,
            ),
            title: Text('${form['template_name_snapshot'] ?? 'Formulario'}'),
            subtitle: Text(scopeDescription),
            trailing: const Icon(Icons.chevron_right),
            onTap: assignmentId <= 0
                ? null
                : () => Navigator.of(context).push(
                    MaterialPageRoute(
                      builder: (_) => _AssignedFormScreen(
                        session: session,
                        moduleSlug: moduleSlug,
                        planId: planId,
                        assignment: form,
                        module: module,
                      ),
                    ),
                  ),
          ),
        );
      },
    ),
  );
  }
}

class _AssignedFormScreen extends StatefulWidget {
  const _AssignedFormScreen({
    required this.session,
    required this.moduleSlug,
    required this.planId,
    required this.assignment,
    this.module,
  });

  final SessionData session;
  final String moduleSlug;
  final int planId;
  final Map<String, dynamic> assignment;
  final StaffMobileModule? module;

  @override
  State<_AssignedFormScreen> createState() => _AssignedFormScreenState();
}

class _AssignedFormScreenState extends State<_AssignedFormScreen> {
  final _repository = const WorkReportsRepository();
  final _picker = ImagePicker();
  final Map<String, Map<String, dynamic>> _values = {};
  late final List<Map<String, dynamic>> _fields;
  bool _sending = false;

  @override
  void initState() {
    super.initState();
    _fields = _decodeList(widget.assignment['structure_json_snapshot']);
    for (final value in _decodeList(widget.assignment['data_json'])) {
      final key = '${value['key'] ?? ''}';
      if (key.isNotEmpty) _values[key] = value;
    }
  }

  @override
  void dispose() {
    super.dispose();
  }

  List<Map<String, dynamic>> get _data => _values.values.toList(growable: false);
  bool get _locked => const {'submitted', 'approved'}.contains('${widget.assignment['delivery_status'] ?? ''}');

  bool _allows(String operation, String method) =>
      widget.module?.allows(operation, method) ?? false;

  bool _visible(Map<String, dynamic> field) {
    final dependency = '${field['depends_on'] ?? ''}';
    return dependency.isEmpty || _values[dependency]?['value'] == true;
  }

  Map<String, dynamic> _valueFor(Map<String, dynamic> field) => _values.putIfAbsent(
    '${field['key']}',
    () => {'key': '${field['key']}', 'type': '${field['type']}', 'label': '${field['label']}', 'value': field['type'] == 'check' ? false : '', 'files': <Map<String, dynamic>>[]},
  );

  Future<void> _saveDraft() async {
    setState(() => _sending = true);
    try {
      await _repository.saveDraft(widget.session, moduleSlug: widget.moduleSlug, planId: widget.planId, assignmentId: int.parse('${widget.assignment['id']}'), data: _data);
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Borrador guardado.')));
    } on CrmApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _attach(Map<String, dynamic> field) async {
    final photo = '${field['type']}' == 'photo';
    _PickedBytes? bytes;
    try {
      bytes = photo ? await _pickPhoto() : await _pickDocument();
    } on MobileAttachmentTooLargeException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.toString())));
      return;
    } catch (_) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('No se pudo leer el archivo seleccionado.')));
      return;
    }
    if (bytes == null) return;
    setState(() => _sending = true);
    try {
      final uploaded = await _repository.uploadAttachment(widget.session, moduleSlug: widget.moduleSlug, planId: widget.planId, assignmentId: int.parse('${widget.assignment['id']}'), filename: bytes.name, mimeType: bytes.mimeType, contentBase64: base64Encode(bytes.data));
      final file = uploaded['file'];
      if (file is Map) {
        final value = _valueFor(field);
        (value['files'] as List).add(Map<String, dynamic>.from(file));
        if (mounted) setState(() {});
      }
    } on CrmApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<_PickedBytes?> _pickPhoto() async {
    final file = await _picker.pickImage(source: ImageSource.camera, imageQuality: 82, maxWidth: 1920);
    if (file == null) return null;
    MobileAttachmentReader.validateSize(await file.length());
    return _PickedBytes(name: file.name, mimeType: 'image/jpeg', data: await MobileAttachmentReader.readPath(file.path));
  }

  Future<_PickedBytes?> _pickDocument() async {
    final result = await FilePicker.pickFiles(
      type: FileType.custom,
      allowedExtensions: const ['pdf', 'doc', 'docx'],
      withData: false,
    );
    if (result == null || result.files.isEmpty) return null;
    final file = result.files.single;
    MobileAttachmentReader.validateSize(file.size);
    if (file.path == null) return null;
    final data = await MobileAttachmentReader.readPath(file.path!);
    final extension = (file.extension ?? '').toLowerCase();
    final type = extension == 'pdf' ? 'application/pdf' : extension == 'doc' ? 'application/msword' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    return _PickedBytes(name: file.name, mimeType: type, data: data);
  }

  Future<void> _submit() async {
    setState(() => _sending = true);
    try {
      await _repository.submitDelivery(widget.session, moduleSlug: widget.moduleSlug, planId: widget.planId, assignmentId: int.parse('${widget.assignment['id']}'), data: _data);
      if (mounted) Navigator.of(context).pop();
    } on CrmApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text('${widget.assignment['template_name_snapshot'] ?? 'Formulario'}')),
    bottomNavigationBar: SafeArea(child: Padding(padding: const EdgeInsets.all(16), child: Row(children: [if (_allows('save_draft', 'POST')) Expanded(child: OutlinedButton(onPressed: _sending || _locked ? null : _saveDraft, child: const Text('Guardar borrador'))), if (_allows('save_draft', 'POST') && _allows('submit_delivery', 'POST')) const SizedBox(width: 10), if (_allows('submit_delivery', 'POST')) Expanded(child: FilledButton(onPressed: _sending || _locked ? null : _submit, child: const Text('Entregar')))]))),
    body: ListView(
      padding: const EdgeInsets.all(16),
      children: [
        if (_locked)
          const Padding(
            padding: EdgeInsets.only(bottom: 16),
            child: Text('Este formulario ya está enviado. Podrás editarlo si se devuelve para corregir.'),
          ),
        if (!_locked && '${widget.assignment['returned_note'] ?? ''}'.trim().isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: 16),
            child: Text('Corrección solicitada: ${widget.assignment['returned_note']}'),
          ),
        for (final field in _fields)
          if (_visible(field)) _fieldWidget(field),
        const SizedBox(height: 90),
      ],
    ),
  );

  Widget _fieldWidget(Map<String, dynamic> field) {
    final value = _valueFor(field); final type = '${field['type']}';
    if (type == 'check') return CheckboxListTile(contentPadding: const EdgeInsets.symmetric(vertical: 8), value: value['value'] == true, onChanged: _locked ? null : (next) => setState(() => value['value'] = next == true), title: Text('${field['label']}'), subtitle: Text('${field['help'] ?? ''}'));
    if (type == 'photo' || type == 'doc') return Card(child: Padding(padding: const EdgeInsets.all(14), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text('${field['label']}${field['required'] == true ? ' *' : ''}', style: const TextStyle(fontWeight: FontWeight.w700)), if ('${field['help']}'.isNotEmpty) Text('${field['help']}'), const SizedBox(height: 8), if (_allows('upload_attachment', 'POST')) OutlinedButton.icon(onPressed: _sending || _locked ? null : () => _attach(field), icon: Icon(type == 'photo' ? Icons.camera_alt_outlined : Icons.attach_file), label: Text(type == 'photo' ? 'Tomar foto' : 'Adjuntar documento')), for (final file in (value['files'] as List)) Text('• ${file['name'] ?? 'Archivo adjunto'}')])));
    return Padding(padding: const EdgeInsets.only(bottom: 14), child: TextFormField(initialValue: '${value['value'] ?? ''}', minLines: 1, maxLines: 4, enabled: !_locked, onChanged: (text) => value['value'] = text, decoration: InputDecoration(labelText: '${field['label']}${field['required'] == true ? ' *' : ''}', helperText: '${field['help'] ?? ''}', hintText: '${field['placeholder'] ?? ''}', border: const OutlineInputBorder())));
  }
}

class _PickedBytes { const _PickedBytes({required this.name, required this.mimeType, required this.data}); final String name; final String mimeType; final List<int> data; }

List<Map<String, dynamic>> _decodeList(Object? raw) {
  try {
    final value = jsonDecode(raw?.toString() ?? '[]');
    return value is List
        ? value
              .whereType<Map>()
              .map((item) => Map<String, dynamic>.from(item))
              .toList(growable: false)
        : const [];
  } catch (_) {
    return const [];
  }
}

String _formatDate(Object? raw) {
  final value = '$raw';
  if (!RegExp(r'^\d{4}-\d{2}-\d{2}').hasMatch(value)) return value;
  return '${value.substring(8, 10)}/${value.substring(5, 7)}/${value.substring(0, 4)}';
}

String _pointStatus(Object? raw) => switch ('$raw') {
  'completed' => 'Completado',
  'in_progress' => 'En curso',
  'blocked' => 'Bloqueado',
  'assigned' => 'Asignado',
  _ => 'Pendiente',
};

String _deliveryState(Map<String, dynamic> task, {required int delivered, required int total}) {
  if ('${task['status']}' == 'cancelled') return 'Cancelada';
  if (total > 0 && delivered >= total) return 'Completada';
  if ('${task['status']}' == 'under_review') return 'En revisión';
  return 'Pendiente';
}
