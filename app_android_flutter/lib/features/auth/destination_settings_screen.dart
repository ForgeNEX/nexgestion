import 'dart:math';

import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/models/crm_destination.dart';
import '../../core/models/tenant_qr_config.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/destination_store.dart';
import '../../core/services/saved_credentials_store.dart';
import '../../core/services/session_store.dart';
import '../../core/widgets/operation_visuals.dart';
import 'tenant_qr_scanner_screen.dart';

class DestinationSettingsScreen extends StatefulWidget {
  const DestinationSettingsScreen({super.key});

  @override
  State<DestinationSettingsScreen> createState() => _DestinationSettingsScreenState();
}

class _DestinationSettingsScreenState extends State<DestinationSettingsScreen> {
  static final Uri _customerAccountUri = Uri.parse('https://panel.forgenex.com/account/onboarding');

  final _store = DestinationStore();
  List<CrmDestination> _destinations = const [];
  String? _activeId;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final destinations = await _store.loadAll();
    final active = await _store.loadActive();
    if (!mounted) return;
    setState(() {
      _destinations = destinations;
      _activeId = active?.id;
      _loading = false;
    });
  }

  Future<void> _save(List<CrmDestination> destinations, {String? activeId}) async {
    await _store.saveAll(destinations, activeId: activeId);
    if (!mounted) return;
    setState(() {
      _destinations = destinations;
      _activeId = activeId;
    });
  }

  Future<void> _edit([CrmDestination? current]) async {
    final labelCtrl = TextEditingController(text: current?.label ?? '');
    final urlCtrl = TextEditingController(text: current?.crmUrl ?? '');
    final formKey = GlobalKey<FormState>();
    var audience = current?.audience ?? CrmAudience.staff;
    final result = await showDialog<CrmDestination>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(current == null ? 'Añadir destino' : 'Editar destino'),
        content: Form(
          key: formKey,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextFormField(
                controller: labelCtrl,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(labelText: 'Nombre'),
                validator: (value) => (value ?? '').trim().isEmpty ? 'Indica un nombre.' : null,
              ),
              const SizedBox(height: 16),
              StatefulBuilder(
                builder: (context, setDialogState) => SegmentedButton<CrmAudience>(
                  segments: const [
                    ButtonSegment(value: CrmAudience.staff, icon: Icon(Icons.badge_outlined), label: Text('Equipo')),
                    ButtonSegment(value: CrmAudience.portal, icon: Icon(Icons.person_outline), label: Text('Cliente')),
                  ],
                  selected: {audience},
                  onSelectionChanged: (value) => setDialogState(() => audience = value.first),
                ),
              ),
              const SizedBox(height: 16),
              TextFormField(
                controller: urlCtrl,
                keyboardType: TextInputType.url,
                textInputAction: TextInputAction.done,
                decoration: const InputDecoration(
                  labelText: 'Tenant o URL',
                  hintText: 'forgenex o forgenex.nexgestion.es',
                ),
                validator: (value) {
                  final url = CrmApi.normalizeDestinationUrl(value ?? '');
                  return url.isEmpty ? 'Indica un tenant o una URL válida.' : null;
                },
              ),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialogContext), child: const Text('Cancelar')),
          FilledButton(
            onPressed: () {
              if (!formKey.currentState!.validate()) return;
              Navigator.pop(
                dialogContext,
                CrmDestination(
                  id: current?.id ?? _newId(),
                  label: labelCtrl.text.trim(),
                  crmUrl: CrmApi.normalizeDestinationUrl(urlCtrl.text),
                  audience: audience,
                ),
              );
            },
            child: const Text('Guardar'),
          ),
        ],
      ),
    );
    labelCtrl.dispose();
    urlCtrl.dispose();
    if (result == null) return;
    if (current != null &&
        (current.crmUrl != result.crmUrl || current.audience != result.audience)) {
      await SessionStore().clear(result.id);
      await SavedCredentialsStore().clear(result.id);
    }
    final next = [..._destinations.where((item) => item.id != result.id), result];
    await _save(next, activeId: _activeId ?? result.id);
  }

  Future<void> _scanTenantQr() async {
    final config = await Navigator.of(context).push<TenantQrConfig>(
      MaterialPageRoute(builder: (_) => const TenantQrScannerScreen()),
    );
    if (config == null || !mounted) return;

    final trusted = await _confirmScannedServer(config);
    if (trusted != true || !mounted) return;
    final audience = await _chooseAudience();
    if (audience == null || !mounted) return;
    final existing = _destinations.where((item) => item.crmUrl == config.tenantUrl && item.audience == audience).toList(growable: false);
    final destination = CrmDestination(
      id: existing.isEmpty ? _newId() : existing.first.id,
      label: config.tenantName,
      crmUrl: config.tenantUrl,
      audience: audience,
    );
    final next = [..._destinations.where((item) => item.id != destination.id), destination];
    await _save(next, activeId: destination.id);
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('${audience.label} configurado. Ya puedes iniciar sesión.')));
  }

  Future<void> _startOwnCrmRegistration() async {
    final opened = await launchUrl(_customerAccountUri, mode: LaunchMode.externalApplication);
    if (opened || !mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(content: Text('No se ha podido abrir el panel de NEXGestion. Inténtalo de nuevo.')),
    );
  }

  Widget _buildOwnCrmCard(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Card(
      color: scheme.primaryContainer,
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(
                  Icons.add_business_outlined,
                  color: scheme.onPrimaryContainer,
                ),
                const SizedBox(width: 10),
                Text(
                  '¿Necesitas tu propio CRM?',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
              ],
            ),
            const SizedBox(height: 10),
            Text(
              'Empieza con 14 días de prueba sin tarjeta. Podrás contratarlo desde tu cuenta de NEXGestión cuando quieras.',
              style: TextStyle(color: scheme.onPrimaryContainer),
            ),
            const SizedBox(height: 16),
            FilledButton.icon(
              onPressed: _startOwnCrmRegistration,
              icon: const Icon(Icons.open_in_new),
              label: const Text('Crear mi NEXGESTION'),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildEmptyState(BuildContext context) => Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 520),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const OperationSectionHeader(
                  title: 'Destinos CRM',
                  subtitle:
                      'Añade el espacio de trabajo al que quieres acceder desde este dispositivo.',
                ),
                const SizedBox(height: 24),
                const Icon(Icons.qr_code_scanner, size: 52),
                const SizedBox(height: 16),
                const Text(
                  'Escanea el QR del acceso web o añade la URL de tu CRM.',
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: 16),
                OutlinedButton.icon(
                  onPressed: _scanTenantQr,
                  icon: const Icon(Icons.qr_code_scanner),
                  label: const Text('Escanear QR'),
                ),
                const SizedBox(height: 8),
                TextButton.icon(
                  onPressed: _edit,
                  icon: const Icon(Icons.add_link),
                  label: const Text('Añadir URL manual'),
                ),
                const SizedBox(height: 28),
                _buildOwnCrmCard(context),
              ],
            ),
          ),
        ),
      );

  List<Widget> _buildDestinationActions() => <Widget>[
      TextButton.icon(
        style: TextButton.styleFrom(minimumSize: const Size(0, 48)),
        onPressed: _edit,
        icon: const Icon(Icons.add_link),
        label: const Text('Añadir URL manual'),
      ),
      TextButton.icon(
        style: TextButton.styleFrom(minimumSize: const Size(0, 48)),
        onPressed: _scanTenantQr,
        icon: const Icon(Icons.qr_code_scanner),
        label: const Text('Escanear QR'),
      ),
      TextButton.icon(
        style: TextButton.styleFrom(minimumSize: const Size(0, 48)),
        onPressed: _startOwnCrmRegistration,
        icon: const Icon(Icons.add_business_outlined),
        label: const Text('Crear CRM'),
      ),
    ];

  Widget _buildDestinationFooter(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return DecoratedBox(
      key: const Key('destination-settings-footer'),
      decoration: BoxDecoration(
        color: scheme.surface,
        border: Border(top: BorderSide(color: scheme.outlineVariant)),
      ),
      child: SafeArea(
        top: false,
        minimum: const EdgeInsets.fromLTRB(8, 8, 8, 8),
        child: Align(
          alignment: Alignment.center,
          heightFactor: 1,
          child: Wrap(
            alignment: WrapAlignment.center,
            spacing: 4,
            runSpacing: 0,
            children: _buildDestinationActions(),
          ),
        ),
      ),
    );
  }

  Future<bool?> _confirmScannedServer(TenantQrConfig config) {
    final uri = Uri.tryParse(config.tenantUrl);
    final host = uri?.host.isNotEmpty == true ? uri!.host : config.tenantUrl;
    return showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        icon: const Icon(Icons.verified_user_outlined),
        title: const Text('Confirmar servidor'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(config.tenantName, style: const TextStyle(fontWeight: FontWeight.w700)),
            const SizedBox(height: 12),
            SelectableText(host, style: Theme.of(context).textTheme.titleMedium),
            const SizedBox(height: 6),
            SelectableText(config.tenantUrl, style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: 16),
            const Text('Las credenciales de acceso se enviarán únicamente a este servidor HTTPS.'),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancelar')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Confiar y continuar')),
        ],
      ),
    );
  }

  Future<CrmAudience?> _chooseAudience() => showDialog<CrmAudience>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('¿Cómo accederás?'),
          content: const Text('Esta elección se guarda en este dispositivo y se puede cambiar después.'),
          actions: [
            TextButton.icon(onPressed: () => Navigator.pop(context, CrmAudience.portal), icon: const Icon(Icons.person_outline), label: const Text('Soy cliente')),
            FilledButton.icon(onPressed: () => Navigator.pop(context, CrmAudience.staff), icon: const Icon(Icons.badge_outlined), label: const Text('Soy equipo')),
          ],
        ),
      );

  Future<void> _remove(CrmDestination destination) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Eliminar destino'),
        content: Text('Se eliminará ${destination.label} de este dispositivo.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancelar')),
          TextButton(onPressed: () => Navigator.pop(context, true), child: const Text('Eliminar')),
        ],
      ),
    );
    if (confirmed != true) return;
    await SessionStore().clear(destination.id);
    await SavedCredentialsStore().clear(destination.id);
    final next = _destinations.where((item) => item.id != destination.id).toList(growable: false);
    final nextActiveId = _activeId == destination.id ? (next.isEmpty ? null : next.first.id) : _activeId;
    await _save(next, activeId: nextActiveId);
  }

  Future<void> _selectDestination(CrmDestination destination) async {
    await _save(_destinations, activeId: destination.id);
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text('${destination.label} seleccionado para este dispositivo.')),
    );
  }

  String _newId() => '${DateTime.now().microsecondsSinceEpoch}-${Random.secure().nextInt(1 << 32)}';

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Destinos CRM')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _destinations.isEmpty
          ? _buildEmptyState(context)
          : ListView.separated(
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 100),
              itemCount: _destinations.length + 1,
              separatorBuilder: (_, _) => const SizedBox(height: 10),
              itemBuilder: (context, index) {
                if (index == 0) {
                  return Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      const OperationSectionHeader(
                        title: 'Destinos CRM',
                        subtitle: 'Elige a qué espacio quieres acceder desde este dispositivo.',
                      ),
                    ],
                  );
                }
                final destination = _destinations[index - 1];
                final selected = destination.id == _activeId;
                final scheme = Theme.of(context).colorScheme;
                return Card(
                  clipBehavior: Clip.antiAlias,
                  child: ListTile(
                    contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                    leading: Container(
                      width: 42,
                      height: 42,
                      decoration: BoxDecoration(
                        color: (selected ? scheme.primary : scheme.surfaceContainerHighest).withOpacity(selected ? 0.13 : 1),
                        borderRadius: BorderRadius.circular(13),
                      ),
                      child: Icon(
                        selected ? Icons.check_circle : Icons.language_outlined,
                        color: selected ? scheme.primary : scheme.onSurfaceVariant,
                      ),
                    ),
                    title: Text(destination.label, style: const TextStyle(fontWeight: FontWeight.w700)),
                    subtitle: Text('${destination.audience.label} · ${destination.crmUrl}'),
                    selected: selected,
                    onTap: () => _selectDestination(destination),
                    trailing: PopupMenuButton<String>(
                      onSelected: (value) => value == 'edit' ? _edit(destination) : _remove(destination),
                      itemBuilder: (_) => const [
                        PopupMenuItem(value: 'edit', child: Text('Editar')),
                        PopupMenuItem(value: 'delete', child: Text('Eliminar')),
                      ],
                    ),
                  ),
                );
              },
            ),
      bottomNavigationBar:
          _loading || _destinations.isEmpty ? null : _buildDestinationFooter(context),
    );
  }
}
