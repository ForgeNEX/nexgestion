import 'dart:convert';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/mobile_attachment_reader.dart';
import '../../core/widgets/operation_visuals.dart';
import 'work_reports_repository.dart';

class FreeReportLauncher extends StatelessWidget {
  const FreeReportLauncher({super.key, required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => OperationActionCard(
    width: double.infinity,
    label: 'Registrar parte libre',
    detail: 'Intervención no planificada, sin cliente ni ruta previa.',
    icon: Icons.add_task_outlined,
    color: Theme.of(context).colorScheme.primary,
    onTap: onTap,
  );
}

class FreeReportScreen extends StatefulWidget {
  const FreeReportScreen({super.key, required this.session, required this.moduleSlug, this.initialReport});

  final SessionData session;
  final String moduleSlug;
  final Map<String, dynamic>? initialReport;

  @override
  State<FreeReportScreen> createState() => _FreeReportScreenState();
}

class _FreeReportScreenState extends State<FreeReportScreen> {
  final _repository = const WorkReportsRepository();
  final _picker = ImagePicker();
  final _destination = TextEditingController();
  final _contact = TextEditingController();
  final _address = TextEditingController();
  final _travelKm = TextEditingController();
  final Map<String, Map<String, dynamic>> _values = {};
  late Future<List<Map<String, dynamic>>> _templatesFuture;
  late Future<List<Map<String, dynamic>>> _reportsFuture;
  List<Map<String, dynamic>> _templates = const [];
  List<Map<String, dynamic>> _fields = const [];
  int _templateId = 0;
  String _origin = 'emergency';
  bool _sending = false;

  @override
  void initState() {
    super.initState();
    _templatesFuture = _repository.freeTemplates(widget.session, moduleSlug: widget.moduleSlug);
    _reportsFuture = _repository.freeReports(widget.session, moduleSlug: widget.moduleSlug);
    final report = widget.initialReport;
    if (report != null) {
      _templateId = int.tryParse('${report['template_id'] ?? 0}') ?? 0;
      _destination.text = '${report['manual_destination'] ?? ''}';
      _contact.text = '${report['manual_contact'] ?? ''}';
      _address.text = '${report['manual_address'] ?? ''}';
      _travelKm.text = '${report['travel_km'] ?? ''}';
      _origin = '${report['origin_type'] ?? 'other'}';
    }
  }

  @override
  void dispose() {
    _destination.dispose();
    _contact.dispose();
    _address.dispose();
    _travelKm.dispose();
    super.dispose();
  }

  void _selectTemplate(int id, List<Map<String, dynamic>> templates) {
    Map<String, dynamic>? template;
    for (final candidate in templates) {
      if (int.tryParse('${candidate['id']}') == id) {
        template = candidate;
        break;
      }
    }
    if (template == null) return;
    setState(() {
      _templates = templates;
      _templateId = id;
      _values.clear();
      _fields = _decodeFields(template!['structure_json']);
      if (widget.initialReport != null && id == (int.tryParse('${widget.initialReport!['template_id'] ?? 0}') ?? 0)) {
        for (final value in _decodeFields(widget.initialReport!['data_json'])) {
          final key = '${value['key'] ?? ''}';
          if (key.isNotEmpty) _values[key] = value;
        }
      }
    });
  }

  List<Map<String, dynamic>> _decodeFields(Object? raw) {
    try {
      final decoded = jsonDecode('$raw');
      return decoded is List
          ? decoded.whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList(growable: false)
          : const [];
    } catch (_) {
      return const [];
    }
  }

  Map<String, dynamic> _valueFor(Map<String, dynamic> field) => _values.putIfAbsent(
    '${field['key']}',
    () => {
      'key': '${field['key']}',
      'type': '${field['type']}',
      'label': '${field['label']}',
      'value': field['type'] == 'check' ? false : '',
      'files': <Map<String, dynamic>>[],
    },
  );

  bool _visible(Map<String, dynamic> field) {
    final dependency = '${field['depends_on'] ?? ''}';
    return dependency.isEmpty || _values[dependency]?['value'] == true;
  }

  List<Map<String, dynamic>> get _data => _values.values.toList(growable: false);

  Future<void> _attach(Map<String, dynamic> field) async {
    _FreePickedBytes? picked;
    try {
      picked = '${field['type']}' == 'photo' ? await _pickPhoto() : await _pickDocument();
    } on MobileAttachmentTooLargeException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.toString())));
      return;
    } catch (_) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('No se pudo leer el archivo seleccionado.')));
      return;
    }
    if (picked == null) return;
    setState(() => _sending = true);
    try {
      final result = await _repository.uploadFreeAttachment(
        widget.session,
        moduleSlug: widget.moduleSlug,
        templateId: _templateId,
        filename: picked.name,
        mimeType: picked.mimeType,
        contentBase64: base64Encode(picked.data),
      );
      final file = result['file'];
      if (file is Map) {
        setState(() => (_valueFor(field)['files'] as List).add(Map<String, dynamic>.from(file)));
      }
    } on CrmApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<_FreePickedBytes?> _pickPhoto() async {
    final file = await _picker.pickImage(source: ImageSource.camera, imageQuality: 82, maxWidth: 1920);
    if (file == null) return null;
    MobileAttachmentReader.validateSize(await file.length());
    return _FreePickedBytes(name: file.name, mimeType: 'image/jpeg', data: await MobileAttachmentReader.readPath(file.path));
  }

  Future<_FreePickedBytes?> _pickDocument() async {
    final result = await FilePicker.pickFiles(type: FileType.custom, allowedExtensions: const ['pdf', 'doc', 'docx'], withData: false);
    if (result == null || result.files.isEmpty) return null;
    final file = result.files.single;
    MobileAttachmentReader.validateSize(file.size);
    if (file.path == null) return null;
    final data = await MobileAttachmentReader.readPath(file.path!);
    final extension = (file.extension ?? '').toLowerCase();
    final mime = extension == 'pdf' ? 'application/pdf' : extension == 'doc' ? 'application/msword' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    return _FreePickedBytes(name: file.name, mimeType: mime, data: data);
  }

  Future<void> _submit() async {
    if (_destination.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Indica el destino o lugar de la intervención.')));
      return;
    }
    for (final field in _fields.where(_visible)) {
      if (field['required'] != true) continue;
      final value = _valueFor(field);
      final type = '${field['type']}';
      final missing = (type == 'check' && value['value'] != true)
          || (type == 'text' && '${value['value'] ?? ''}'.trim().isEmpty)
          || ((type == 'photo' || type == 'doc') && (value['files'] as List).isEmpty);
      if (missing) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Completa: ${field['label']}')));
        return;
      }
    }
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Enviar parte libre'),
        content: const Text('Se enviará a revisión y no podrá modificarse después.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancelar')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Enviar')),
        ],
      ),
    );
    if (confirmed != true) return;
    setState(() => _sending = true);
    try {
      await _repository.submitFreeReport(
        widget.session,
        moduleSlug: widget.moduleSlug,
        templateId: _templateId,
        header: {
          if (widget.initialReport != null) 'report_id': widget.initialReport!['id'],
          'manual_destination': _destination.text.trim(),
          'manual_contact': _contact.text.trim(),
          'manual_address': _address.text.trim(),
          'origin_type': _origin,
          'travel_km': _travelKm.text.trim(),
          'arrival_time': DateTime.now().toIso8601String(),
        },
        data: _data,
      );
      if (mounted) Navigator.pop(context, true);
    } on CrmApiException catch (error) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(widget.initialReport == null ? 'Registrar parte libre' : 'Corregir parte libre')),
    bottomNavigationBar: SafeArea(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: FilledButton(onPressed: _sending || _templateId <= 0 ? null : _submit, child: Text(_sending ? 'Enviando…' : 'Enviar a revisión')),
      ),
    ),
    body: FutureBuilder<List<Map<String, dynamic>>>(
      future: _templatesFuture,
      builder: (context, snapshot) {
        if (snapshot.connectionState != ConnectionState.done) return const Center(child: CircularProgressIndicator());
        if (snapshot.hasError) return const Center(child: Text('No se pudieron cargar los tipos de parte.'));
        final templates = snapshot.data ?? const <Map<String, dynamic>>[];
        if (templates.isEmpty) return const Center(child: Text('No hay tipos de partes libres disponibles.'));
        if (_fields.isEmpty) {
          final templateId = _templateId > 0 ? _templateId : (int.tryParse('${templates.first['id']}') ?? 0);
          WidgetsBinding.instance.addPostFrameCallback((_) => _selectTemplate(templateId, templates));
        }
        return ListView(
          padding: const EdgeInsets.all(16),
          children: [
            OperationSectionHeader(
              title: widget.initialReport == null
                  ? 'Intervención no planificada'
                  : 'Corrección de parte libre',
              subtitle: widget.initialReport == null
                  ? 'Este parte oficial se enviará a revisión y no requiere cliente ni ruta previa.'
                  : 'Corrige los datos solicitados y vuelve a enviarlo a revisión.',
            ),
            if ('${widget.initialReport?['review_note'] ?? ''}'.trim().isNotEmpty) ...[
              const SizedBox(height: 12),
              Card(color: Theme.of(context).colorScheme.errorContainer, child: Padding(padding: const EdgeInsets.all(12), child: Text('Corrección solicitada: ${widget.initialReport!['review_note']}'))),
            ],
            if (widget.initialReport == null) ...[
              const SizedBox(height: 12),
              FutureBuilder<List<Map<String, dynamic>>>(
                future: _reportsFuture,
                builder: (context, reportsSnapshot) {
                  final returned = (reportsSnapshot.data ?? const <Map<String, dynamic>>[]).where((report) => '${report['status']}' == 'returned').toList(growable: false);
                  if (returned.isEmpty) return const SizedBox.shrink();
                  return Card(
                    color: Theme.of(context).colorScheme.errorContainer,
                    child: Padding(
                      padding: const EdgeInsets.all(12),
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        const Text('Partes devueltos para corregir', style: TextStyle(fontWeight: FontWeight.w800)),
                        const SizedBox(height: 6),
                        for (final report in returned)
                          ListTile(
                            contentPadding: EdgeInsets.zero,
                            title: Text('${report['manual_destination'] ?? 'Parte libre'}'),
                            subtitle: Text('${report['review_note'] ?? 'Revisión solicitada'}'),
                            trailing: const Icon(Icons.chevron_right),
                            onTap: () => Navigator.of(context).pushReplacement(MaterialPageRoute(builder: (_) => FreeReportScreen(session: widget.session, moduleSlug: widget.moduleSlug, initialReport: report))),
                          ),
                      ]),
                    ),
                  );
                },
              ),
            ],
            const SizedBox(height: 18),
            DropdownButtonFormField<int>(value: _templateId <= 0 ? null : _templateId, items: templates.map((item) => DropdownMenuItem(value: int.tryParse('${item['id']}'), child: Text('${item['name']}'))).toList(), onChanged: (value) { if (value != null) _selectTemplate(value, templates); }, decoration: const InputDecoration(labelText: 'Tipo de parte', border: OutlineInputBorder())),
            const SizedBox(height: 14),
            DropdownButtonFormField<String>(value: _origin, items: const [DropdownMenuItem(value: 'emergency', child: Text('Emergencia')), DropdownMenuItem(value: 'manager_request', child: Text('Orden del responsable')), DropdownMenuItem(value: 'client_request', child: Text('Solicitud directa')), DropdownMenuItem(value: 'recurring', child: Text('Trabajo recurrente')), DropdownMenuItem(value: 'other', child: Text('Otro'))], onChanged: (value) => setState(() => _origin = value ?? 'other'), decoration: const InputDecoration(labelText: 'Origen', border: OutlineInputBorder())),
            const SizedBox(height: 14),
            TextField(controller: _destination, decoration: const InputDecoration(labelText: 'Destino o empresa *', border: OutlineInputBorder())),
            const SizedBox(height: 14),
            TextField(controller: _contact, decoration: const InputDecoration(labelText: 'Persona de contacto', border: OutlineInputBorder())),
            const SizedBox(height: 14),
            TextField(controller: _address, decoration: const InputDecoration(labelText: 'Dirección o ubicación', border: OutlineInputBorder())),
            const SizedBox(height: 14),
            TextField(controller: _travelKm, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Kilómetros de desplazamiento', border: OutlineInputBorder())),
            const SizedBox(height: 20),
            for (final field in _fields) if (_visible(field)) _fieldWidget(field),
            const SizedBox(height: 86),
          ],
        );
      },
    ),
  );

  Widget _fieldWidget(Map<String, dynamic> field) {
    final value = _valueFor(field);
    final type = '${field['type']}';
    if (type == 'check') return CheckboxListTile(contentPadding: const EdgeInsets.symmetric(vertical: 8), value: value['value'] == true, onChanged: _sending ? null : (next) => setState(() => value['value'] = next == true), title: Text('${field['label']}'), subtitle: Text('${field['help'] ?? ''}'));
    if (type == 'photo' || type == 'doc') return Card(child: Padding(padding: const EdgeInsets.all(14), child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text('${field['label']}${field['required'] == true ? ' *' : ''}', style: const TextStyle(fontWeight: FontWeight.w700)), if ('${field['help']}'.isNotEmpty) Text('${field['help']}'), const SizedBox(height: 8), OutlinedButton.icon(onPressed: _sending ? null : () => _attach(field), icon: Icon(type == 'photo' ? Icons.camera_alt_outlined : Icons.attach_file), label: Text(type == 'photo' ? 'Tomar foto' : 'Adjuntar documento')), for (final file in (value['files'] as List)) Text('• ${file['name'] ?? 'Archivo adjunto'}')])));
    return Padding(padding: const EdgeInsets.only(bottom: 14), child: TextFormField(initialValue: '${value['value'] ?? ''}', minLines: 1, maxLines: 4, onChanged: (text) => value['value'] = text, decoration: InputDecoration(labelText: '${field['label']}${field['required'] == true ? ' *' : ''}', helperText: '${field['help'] ?? ''}', hintText: '${field['placeholder'] ?? ''}', border: const OutlineInputBorder())));
  }
}

class _FreePickedBytes {
  const _FreePickedBytes({required this.name, required this.mimeType, required this.data});
  final String name;
  final String mimeType;
  final List<int> data;
}
