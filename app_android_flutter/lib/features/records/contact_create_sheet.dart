import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';

enum ContactKind { client, prospect }

class ContactCreateSheet extends StatefulWidget {
  const ContactCreateSheet({super.key, required this.session, required this.kind});

  final SessionData session;
  final ContactKind kind;

  @override
  State<ContactCreateSheet> createState() => _ContactCreateSheetState();
}

class _ContactCreateSheetState extends State<ContactCreateSheet> {
  final _formKey = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _document = TextEditingController();
  final _nationality = TextEditingController();
  final _email = TextEditingController();
  final _phone = TextEditingController();
  final _address = TextEditingController();
  final _zipCode = TextEditingController();
  final _city = TextEditingController();
  final _province = TextEditingController();
  final _source = TextEditingController();
  final _notes = TextEditingController();
  String _type = 'persona';
  String _documentType = '';
  bool _saving = false;
  String? _error;

  bool get _isClient => widget.kind == ContactKind.client;
  String get _label => _isClient ? 'Cliente' : 'Prospecto';
  String get _route => _isClient ? '/staff/clients' : '/staff/prospects';
  bool get _isCompany => _type == 'empresa';
  bool get _needsNationality => _documentType == 'nie';

  void _changeType(String? value) {
    final next = value ?? 'persona';
    setState(() {
      _type = next;
      _documentType = next == 'empresa' ? 'cif' : '';
      _document.clear();
      _nationality.clear();
    });
  }

  @override
  void dispose() {
    _name.dispose();
    _document.dispose();
    _nationality.dispose();
    _email.dispose();
    _phone.dispose();
    _address.dispose();
    _zipCode.dispose();
    _city.dispose();
    _province.dispose();
    _source.dispose();
    _notes.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final payload = await CrmApi.requestJson(
        widget.session,
        route: _route,
        method: 'POST',
        body: {
          'name': _name.text.trim(),
          (_isClient ? 'client_type' : 'prospect_type'): _type,
          if (_documentType.isNotEmpty) 'document_type': _documentType,
          if (_document.text.trim().isNotEmpty) 'dni': _document.text.trim(),
          if (_nationality.text.trim().isNotEmpty) 'nationality': _nationality.text.trim(),
          if (_email.text.trim().isNotEmpty) 'email': _email.text.trim(),
          if (_phone.text.trim().isNotEmpty) 'phone': _phone.text.trim(),
          if (_address.text.trim().isNotEmpty) 'address': _address.text.trim(),
          if (_zipCode.text.trim().isNotEmpty) 'zip_code': _zipCode.text.trim(),
          if (_city.text.trim().isNotEmpty) 'city': _city.text.trim(),
          if (_province.text.trim().isNotEmpty) 'province': _province.text.trim(),
          if (_source.text.trim().isNotEmpty)
            (_isClient ? 'lead_source' : 'source'): _source.text.trim(),
          if (_notes.text.trim().isNotEmpty)
            (_isClient ? 'lead_notes' : 'notes'): _notes.text.trim(),
        },
      );
      final data = payload['data'];
      if (data is! Map) {
        throw const CrmApiException(
          'El CRM no devolvió el registro creado.',
          kind: CrmApiErrorKind.invalidResponse,
        );
      }
      if (mounted) Navigator.of(context).pop(Map<String, dynamic>.from(data));
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) => SafeArea(
    child: Padding(
      padding: EdgeInsets.fromLTRB(
        20,
        20,
        20,
        20 + MediaQuery.viewInsetsOf(context).bottom,
      ),
      child: Form(
        key: _formKey,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('Nuevo $_label', style: Theme.of(context).textTheme.headlineSmall),
              const SizedBox(height: 20),
              DropdownButtonFormField<String>(
                value: _type,
                decoration: InputDecoration(labelText: 'Tipo de $_label'),
                items: const [
                  DropdownMenuItem(value: 'persona', child: Text('Persona')),
                  DropdownMenuItem(value: 'empresa', child: Text('Empresa')),
                  DropdownMenuItem(value: 'autonomo', child: Text('Autónomo')),
                ],
                onChanged: _saving ? null : _changeType,
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _name,
                autofocus: true,
                textInputAction: TextInputAction.next,
                decoration: InputDecoration(labelText: _isCompany ? 'Razón social' : 'Nombre completo'),
                validator: (value) {
                  if ((value ?? '').trim().isNotEmpty) return null;
                  return _isCompany ? 'La razón social es obligatoria.' : 'El nombre es obligatorio.';
                },
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<String>(
                value: _documentType,
                decoration: const InputDecoration(labelText: 'Tipo de documento'),
                items: _isCompany
                    ? const [DropdownMenuItem(value: 'cif', child: Text('CIF'))]
                    : const [
                        DropdownMenuItem(value: '', child: Text('Sin documento por ahora')),
                        DropdownMenuItem(value: 'dni', child: Text('DNI')),
                        DropdownMenuItem(value: 'nie', child: Text('NIE')),
                        DropdownMenuItem(value: 'passport', child: Text('Pasaporte')),
                      ],
                onChanged: _saving || _isCompany
                    ? null
                    : (value) => setState(() {
                        _documentType = value ?? '';
                        if (_documentType != 'nie') _nationality.clear();
                      }),
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _document,
                textInputAction: TextInputAction.next,
                textCapitalization: TextCapitalization.characters,
                decoration: InputDecoration(
                  labelText: _isCompany ? 'CIF' : 'Número de documento (opcional)',
                  hintText: _isCompany ? 'A12345678' : null,
                ),
                validator: (value) {
                  if (_isCompany && (value ?? '').trim().isEmpty) return 'El CIF es obligatorio.';
                  if ((value ?? '').trim().isNotEmpty && _documentType.isEmpty) return 'Selecciona el tipo de documento.';
                  return null;
                },
              ),
              if (_needsNationality) ...[
                const SizedBox(height: 12),
                TextFormField(
                  controller: _nationality,
                  textInputAction: TextInputAction.next,
                  decoration: const InputDecoration(labelText: 'Nacionalidad'),
                  validator: (value) => (value ?? '').trim().isEmpty ? 'La nacionalidad es obligatoria para NIE.' : null,
                ),
              ],
              const SizedBox(height: 12),
              TextFormField(
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(labelText: 'Correo electrónico (opcional)'),
                validator: (value) {
                  final email = (value ?? '').trim();
                  return email.isNotEmpty && !RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(email)
                      ? 'Indica un correo válido.'
                      : null;
                },
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _phone,
                keyboardType: TextInputType.phone,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(labelText: 'Teléfono (opcional)'),
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _city,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(labelText: 'Ciudad (opcional)'),
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _address,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(labelText: 'Dirección (opcional)'),
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _zipCode,
                keyboardType: TextInputType.text,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(labelText: 'Código postal (opcional)'),
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _province,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(labelText: 'Provincia (opcional)'),
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _source,
                textInputAction: TextInputAction.done,
                decoration: const InputDecoration(labelText: 'Origen (opcional)'),
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _notes,
                minLines: 3,
                maxLines: 5,
                textInputAction: TextInputAction.done,
                onFieldSubmitted: (_) => _saving ? null : _save(),
                decoration: const InputDecoration(labelText: 'Notas (opcional)'),
              ),
              if (_error != null) ...[
                const SizedBox(height: 12),
                Text(_error!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
              ],
              const SizedBox(height: 20),
              FilledButton.icon(
                onPressed: _saving ? null : _save,
                icon: _saving
                    ? const SizedBox.square(
                        dimension: 18,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      )
                    : const Icon(Icons.person_add_alt_1_outlined),
                label: Text(_saving ? 'Guardando...' : 'Crear $_label'),
                style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(52)),
              ),
            ],
          ),
        ),
      ),
    ),
  );
}
