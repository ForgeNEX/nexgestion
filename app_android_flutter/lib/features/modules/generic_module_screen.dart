import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/models/staff_mobile_module.dart';
import '../../core/network/crm_api.dart';
import '../../core/presentation/ui_text.dart';
import '../../core/widgets/mobile_async_state.dart';
import '../../core/widgets/operation_visuals.dart';
import 'generic_module_repository.dart';

class GenericModuleScreen extends StatelessWidget {
  const GenericModuleScreen({
    super.key,
    required this.session,
    required this.module,
    this.isOffline = false,
  });

  final SessionData session;
  final StaffMobileModule module;
  final bool isOffline;

  @override
  Widget build(BuildContext context) {
    if (module.listUi != null) {
      return GenericModuleListScreen(session: session, module: module, isOffline: isOffline);
    }
    if (module.formUi != null) {
      return isOffline
          ? const Center(child: Text('Este formulario requiere conexión con el CRM.'))
          : GenericModuleFormScreen(session: session, module: module);
    }
    return const Center(child: Text('Este módulo no tiene una vista móvil disponible.'));
  }
}

class GenericModuleListScreen extends StatefulWidget {
  const GenericModuleListScreen({
    super.key,
    required this.session,
    required this.module,
    this.isOffline = false,
  });

  final SessionData session;
  final StaffMobileModule module;
  final bool isOffline;

  @override
  State<GenericModuleListScreen> createState() => _GenericModuleListScreenState();
}

class _GenericModuleListScreenState extends State<GenericModuleListScreen> {
  final _repository = const GenericModuleRepository();
  late Future<List<Map<String, dynamic>>> _items = _load();
  String _query = '';

  Future<List<Map<String, dynamic>>> _load() =>
      _repository.list(widget.session, widget.module);

  Future<void> _refresh() async {
    setState(() => _items = _load());
    await _items;
  }

  Future<void> _openForm([Map<String, dynamic>? item]) async {
    final result = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => GenericModuleFormScreen(
          session: widget.session,
          module: widget.module,
          initialValues: item,
        ),
      ),
    );
    if (result == true && mounted) _refresh();
  }

  @override
  Widget build(BuildContext context) {
    final ui = widget.module.listUi!;
    final canEdit = !widget.isOffline && widget.module.formUi != null &&
        widget.module.methodFor(
              widget.module.formUi!.saveOperation,
              preferred: const ['POST', 'PUT', 'PATCH'],
            ) !=
            null;
    final canCreate = canEdit &&
        widget.module.allows(widget.module.formUi!.saveOperation, 'POST');
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
          child: OperationSectionHeader(
            title: widget.module.title,
            subtitle: 'Consulta y gestiona los registros disponibles.',
          ),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 4),
          child: TextField(
            onChanged: (value) => setState(() => _query = value.trim().toLowerCase()),
            decoration: const InputDecoration(
              prefixIcon: Icon(Icons.search),
              hintText: 'Buscar',
              border: OutlineInputBorder(),
            ),
          ),
        ),
        Expanded(
          child: FutureBuilder<List<Map<String, dynamic>>>(
            future: _items,
            builder: (context, snapshot) {
              return MobileAsyncView<List<Map<String, dynamic>>>(
                snapshot: snapshot,
                onRetry: _refresh,
                errorLabel: 'No se pudieron cargar los registros.',
                builder: (data) {
              final items = data
                  .where((item) => _matches(item, ui))
                  .toList(growable: false);
              if (items.isEmpty) {
                return RefreshIndicator(
                  onRefresh: _refresh,
                  child: ListView(
                    physics: const AlwaysScrollableScrollPhysics(),
                    children: [
                      OperationEmptyState(
                        icon: Icons.extension_outlined,
                        title: 'Sin registros',
                        detail: ui.emptyLabel,
                      ),
                    ],
                  ),
                );
              }
              return RefreshIndicator(
                onRefresh: _refresh,
                child: ListView.separated(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.fromLTRB(16, 12, 16, 96),
                  itemCount: items.length,
                  separatorBuilder: (_, __) => const SizedBox(height: 8),
                  itemBuilder: (context, index) => _GenericModuleCard(
                    item: items[index],
                    ui: ui,
                    onTap: !canEdit
                        ? null
                        : () => _openForm(items[index]),
                  ),
                ),
              );
                },
              );
            },
          ),
        ),
        if (canCreate)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 12),
            child: SizedBox(
              width: double.infinity,
              height: 48,
              child: FilledButton.icon(
                onPressed: _openForm,
                icon: const Icon(Icons.add),
                label: Text(widget.module.formUi!.submitLabel),
              ),
            ),
          ),
      ],
    );
  }

  bool _matches(Map<String, dynamic> item, StaffMobileListUi ui) {
    if (_query.isEmpty) return true;
    return ui.columns.any(
      (column) => _displayValue(item[column.key], key: column.key)
          .toLowerCase()
          .contains(_query),
    );
  }
}

class GenericModuleFormScreen extends StatefulWidget {
  const GenericModuleFormScreen({
    super.key,
    required this.session,
    required this.module,
    this.initialValues,
  });

  final SessionData session;
  final StaffMobileModule module;
  final Map<String, dynamic>? initialValues;

  @override
  State<GenericModuleFormScreen> createState() => _GenericModuleFormScreenState();
}

class _GenericModuleFormScreenState extends State<GenericModuleFormScreen> {
  final _formKey = GlobalKey<FormState>();
  final _repository = const GenericModuleRepository();
  final _controllers = <String, TextEditingController>{};
  final _checks = <String, bool>{};
  final _selects = <String, String?>{};
  bool _saving = false;

  StaffMobileFormUi get _ui => widget.module.formUi!;

  @override
  void initState() {
    super.initState();
    for (final field in _ui.fields) {
      final value = widget.initialValues?[field.key];
      if (field.type == 'checkbox') {
        _checks[field.key] = value == true || value?.toString() == '1';
      } else if (field.type == 'select') {
        _selects[field.key] = value?.toString();
      } else {
        _controllers[field.key] = TextEditingController(
          text: _displayValue(value, key: field.key),
        );
      }
    }
  }

  @override
  void dispose() {
    for (final controller in _controllers.values) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() => _saving = true);
    try {
      await _repository.save(widget.session, widget.module, _values());
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Guardado en el CRM.')),
      );
      Navigator.of(context).pop(true);
    } on CrmApiException catch (error) {
      if (mounted) _showError(error.message);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Map<String, dynamic> _values() {
    final values = <String, dynamic>{};
    final identityKey = widget.module.listUi?.itemId;
    final identityValue = identityKey == null
        ? null
        : widget.initialValues?[identityKey];
    if (identityKey != null && identityKey.isNotEmpty && identityValue != null) {
      values[identityKey] = identityValue;
    }
    for (final field in _ui.fields) {
      if (field.type == 'checkbox') {
        values[field.key] = _checks[field.key] ?? false;
      } else if (field.type == 'select') {
        values[field.key] = _selects[field.key];
      } else {
        final raw = _controllers[field.key]!.text.trim();
        values[field.key] = _numericValue(field.type, raw) ?? raw;
      }
    }
    return values;
  }

  dynamic _numericValue(String type, String value) {
    if (value.isEmpty || (type != 'number' && type != 'currency')) return null;
    return double.tryParse(value.replaceAll(',', '.'));
  }

  void _showError(String message) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(widget.module.title)),
    body: Form(
      key: _formKey,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
        children: [
          OperationSectionHeader(
            title: widget.module.title,
            subtitle: widget.initialValues == null
                ? 'Completa los datos para crear un registro.'
                : 'Actualiza la información del registro.',
          ),
          for (final field in _ui.fields) ...[
            _fieldWidget(field),
            const SizedBox(height: 14),
          ],
          const SizedBox(height: 8),
          MobileSubmitButton(
            busy: _saving,
            onPressed: _save,
            label: _ui.submitLabel,
            busyLabel: 'Guardando…',
          ),
        ],
      ),
    ),
  );

  Widget _fieldWidget(StaffMobileField field) {
    if (field.type == 'checkbox') {
      return FormField<bool>(
        initialValue: _checks[field.key] ?? false,
        validator: field.required
            ? (value) => value == true
                ? null
                : 'Marca ${UiText.labelFor(field.key, field.label).toLowerCase()}'
            : null,
        builder: (state) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            CheckboxListTile(
              value: _checks[field.key] ?? false,
              onChanged: (value) {
                setState(() => _checks[field.key] = value ?? false);
                state.didChange(value ?? false);
              },
              contentPadding: EdgeInsets.zero,
              title: Text(UiText.labelFor(field.key, field.label)),
              controlAffinity: ListTileControlAffinity.leading,
            ),
            if (state.hasError)
              Padding(
                padding: const EdgeInsets.only(left: 12),
                child: Text(
                  state.errorText!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              ),
          ],
        ),
      );
    }
    if (field.type == 'select') {
      return DropdownButtonFormField<String>(
        value: field.options.any((item) => item['value'] == _selects[field.key])
            ? _selects[field.key]
            : null,
        decoration: InputDecoration(
          labelText: UiText.labelFor(field.key, field.label),
        ),
        items: field.options
            .map(
              (item) => DropdownMenuItem<String>(
                value: item['value'],
                child: Text(
                  item['label']?.toString() ??
                      UiText.value(field.key, item['value']),
                ),
              ),
            )
            .toList(growable: false),
        onChanged: (value) => setState(() => _selects[field.key] = value),
        validator: field.required
            ? (value) => value == null || value.isEmpty
                ? 'Completa ${UiText.labelFor(field.key, field.label).toLowerCase()}'
                : null
            : null,
      );
    }
    final numeric = field.type == 'number' || field.type == 'currency';
    return TextFormField(
      controller: _controllers[field.key],
      maxLines: field.type == 'multiline' ? 4 : 1,
      keyboardType: numeric ? const TextInputType.numberWithOptions(decimal: true) : null,
      decoration: InputDecoration(
        labelText: UiText.labelFor(field.key, field.label),
        prefixText: field.type == 'currency' ? '€ ' : null,
      ),
      validator: (value) {
        final text = value?.trim() ?? '';
        if (field.required && text.isEmpty) {
          return 'Completa ${UiText.labelFor(field.key, field.label).toLowerCase()}';
        }
        if (numeric && text.isNotEmpty && _numericValue(field.type, text) == null) {
          return 'Introduce un número válido';
        }
        return null;
      },
    );
  }
}

class _GenericModuleCard extends StatelessWidget {
  const _GenericModuleCard({required this.item, required this.ui, this.onTap});

  final Map<String, dynamic> item;
  final StaffMobileListUi ui;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final title = _displayValue(item[ui.titleField], key: ui.titleField);
    final subtitle = ui.subtitleFields
        .map((key) => _displayValue(item[key], key: key))
        .where((value) => value.isNotEmpty)
        .join(' · ');
    return Card(
      child: ListTile(
        minVerticalPadding: 12,
        leading: Container(
          width: 42,
          height: 42,
          decoration: BoxDecoration(
            color: Theme.of(context).colorScheme.primary.withOpacity(0.11),
            borderRadius: BorderRadius.circular(13),
          ),
          child: Icon(
            Icons.extension_outlined,
            color: Theme.of(context).colorScheme.primary,
          ),
        ),
        title: Text(title.isEmpty ? 'Registro' : title),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (subtitle.isNotEmpty) Text(subtitle),
            const SizedBox(height: 8),
            Wrap(
              spacing: 12,
              runSpacing: 4,
              children: ui.columns
                  .where((column) => column.key != ui.titleField)
                  .take(3)
                  .map(
                    (column) => Text(
                      '${UiText.labelFor(column.key, column.label)}: '
                      '${_displayValue(item[column.key], key: column.key)}',
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                  )
                  .toList(growable: false),
            ),
          ],
        ),
        trailing: onTap == null ? null : const Icon(Icons.chevron_right),
        onTap: onTap,
      ),
    );
  }
}

String _displayValue(dynamic value, {String key = ''}) {
  if (value is double) {
    return value.toStringAsFixed(value == value.roundToDouble() ? 0 : 2);
  }
  return UiText.value(key, value);
}
