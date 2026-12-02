import 'dart:async';
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/models/crm_destination.dart';
import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/destination_store.dart';
import '../../core/services/saved_credentials_store.dart';
import '../../core/services/mobile_push_service.dart';
import '../../core/services/session_store.dart';
import '../../core/theme/app_theme.dart';
import '../home/home_screen.dart';
import '../portal/portal_home_screen.dart';
import 'destination_settings_screen.dart';
import 'login_productivity_background.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key, this.initialMessage});

  final String? initialMessage;

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _formKey = GlobalKey<FormState>();
  final _emailCtrl = TextEditingController();
  final _passwordCtrl = TextEditingController();
  final _otpCtrl = TextEditingController();
  final _credentialsStore = SavedCredentialsStore();
  final _sessionStore = SessionStore();
  final _destinationStore = DestinationStore();

  CrmDestination? _destination;
  bool _loading = false;
  bool _requiresOtp = false;
  bool _rememberCredentials = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _error = widget.initialMessage;
    _loadDestination();
  }

  @override
  void dispose() {
    _emailCtrl.dispose();
    _passwordCtrl.dispose();
    _otpCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadDestination() async {
    try {
      final destination = await _destinationStore.loadActive();
      SavedCredentials? credentials;
      String? storageError;
      if (destination != null) {
        try {
          credentials = await _credentialsStore.load(destination.id);
        } catch (_) {
          storageError = 'No se pudieron leer las credenciales guardadas. Puedes introducirlas manualmente.';
        }
      }
      if (!mounted) return;
      setState(() {
        _destination = destination;
        _emailCtrl.text = credentials?.username ?? '';
        _passwordCtrl.text = credentials?.password ?? '';
        _rememberCredentials = credentials != null;
        _requiresOtp = false;
        _otpCtrl.clear();
        _error = storageError ?? widget.initialMessage;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _destination = null;
        _error =
            'No fue posible leer los destinos guardados. Abre configuración e inténtalo de nuevo.';
      });
    }
  }

  Future<void> _openSettings() async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => const DestinationSettingsScreen()),
    );
    await _loadDestination();
  }

  Future<void> _submit() async {
    FocusScope.of(context).unfocus();
    final destination = _destination;
    if (destination == null) {
      setState(() => _error = 'Añade y selecciona un destino CRM desde configuración.');
      return;
    }
    if (!_formKey.currentState!.validate()) return;

    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      final session = await CrmApi.login(
        destinationId: destination.id,
        crmUrl: destination.crmUrl,
        email: _emailCtrl.text.trim(),
        password: _passwordCtrl.text,
        otp: _requiresOtp ? _otpCtrl.text.trim() : '',
        audience: destination.audience,
      );
      await _completeLogin(session);
    } on CrmApiException catch (error) {
      if (!mounted) return;
      if (error.isTransient && await _tryOfflineLogin(destination)) return;
      if (error.kind == CrmApiErrorKind.twoFactorRequired) {
        setState(() {
          _requiresOtp = true;
          _error = null;
        });
        return;
      }
      setState(() => _error = error.message);
    } catch (_) {
      if (mounted) setState(() => _error = 'No fue posible iniciar sesión. Inténtalo de nuevo.');
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<bool> _tryOfflineLogin(CrmDestination destination) async {
    if (!_rememberCredentials) return false;
    try {
      final credentials = await _credentialsStore.load(destination.id);
      final offline = await _sessionStore.loadOffline(destination.id);
      if (credentials == null || offline == null ||
          credentials.username.trim().toLowerCase() !=
              _emailCtrl.text.trim().toLowerCase() ||
          credentials.password != _passwordCtrl.text) return false;
      final session = offline.session;
      if (session.crmUrl.trim().toLowerCase() !=
              destination.crmUrl.trim().toLowerCase() ||
          session.audience != destination.audience.storageValue ||
          session.email.trim().toLowerCase() !=
              credentials.username.trim().toLowerCase()) return false;
      if (!mounted) return false;
      Navigator.of(context).pushReplacement(MaterialPageRoute(
        builder: (_) => session.audience == 'portal'
            ? PortalHomeScreen(session: session, isOffline: true)
            : HomeScreen(session: session, isOffline: true),
      ));
      return true;
    } catch (_) {
      return false;
    }
  }

  Future<void> _openOnboarding() async {
    try {
      final opened = await launchUrl(
        Uri.parse('https://panel.forgenex.com/account/onboarding'),
        mode: LaunchMode.externalApplication,
      );
      if (opened) return;
    } catch (_) {
      // El error se muestra en el formulario.
    }
    if (mounted) {
      setState(() => _error = 'No se ha podido abrir el panel de NEXGestión.');
    }
  }

  Future<void> _setRememberCredentials(bool? value) async {
    final remember = value ?? false;
    setState(() => _rememberCredentials = remember);
    if (remember || _destination == null) return;
    try {
      await _credentialsStore.clear(_destination!.id);
    } catch (_) {
      if (mounted) {
        setState(() => _error = 'No se pudieron borrar las credenciales guardadas.');
      }
    }
  }

  Future<void> _completeLogin(SessionData session) async {
    final me = await CrmApi.me(session);
    final data = me['data'];
    final rawTenant = data is Map && data['tenant'] is Map
        ? Map<String, dynamic>.from(data['tenant'] as Map)
        : const <String, dynamic>{};
    final remoteAvatar = data is Map
        ? '${data['avatar_url'] ?? ''}'.trim()
        : '';
    final remoteTenantLogo = '${rawTenant['logo_url'] ?? ''}'.trim();
    final enriched = session.copyWith(
      userId: data is Map ? int.tryParse('${data['id'] ?? 0}') ?? 0 : 0,
      displayName: data is Map ? data['name']?.toString() : null,
      avatarUrl: remoteAvatar.isNotEmpty ? remoteAvatar : null,
      tenantName: rawTenant['name']?.toString(),
      tenantLogoUrl: remoteTenantLogo.isNotEmpty ? remoteTenantLogo : null,
      capabilities: data is Map && data['capabilities'] is Map
          ? Map<String, dynamic>.from(data['capabilities'] as Map)
          : const <String, dynamic>{},
      audience: session.audience,
    );
    CrmApi.setOffline(enriched, false);
    if (_rememberCredentials) {
      await _credentialsStore.save(
        enriched.destinationId,
        SavedCredentials(username: _emailCtrl.text.trim(), password: _passwordCtrl.text),
      );
      await _sessionStore.saveOffline(enriched);
    } else {
      await _credentialsStore.clear(enriched.destinationId);
      await _sessionStore.clear(enriched.destinationId);
    }
    unawaited(MobilePushService.instance.enableForSession(enriched));
    if (!mounted) return;
    Navigator.of(context).pushReplacement(MaterialPageRoute(
      builder: (_) => enriched.audience == 'portal' ? PortalHomeScreen(session: enriched) : HomeScreen(session: enriched),
    ));
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final destination = _destination;
    final audience = destination?.audience ?? CrmAudience.staff;
    return Scaffold(
      body: SafeArea(
        child: Stack(
          children: [
            const Positioned.fill(child: LoginProductivityBackground()),
            Positioned(
              top: 8,
              right: 8,
              child: IconButton(
                tooltip: 'Configurar destinos',
                onPressed: _loading ? null : _openSettings,
                icon: const Icon(Icons.settings_outlined),
              ),
            ),
            Center(
              child: SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(24, 72, 24, 32),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 420),
                  child: Form(
                    key: _formKey,
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Container(
                          padding: const EdgeInsets.all(18),
                          decoration: BoxDecoration(
                            color: AppColors.brandNavy,
                            borderRadius: BorderRadius.circular(24),
                            border: Border.all(
                              color: AppColors.accent.withOpacity(0.34),
                            ),
                          ),
                          child: Row(
                            children: [
                              Container(
                                width: 48,
                                height: 48,
                                padding: const EdgeInsets.all(8),
                                decoration: BoxDecoration(
                                  color: Colors.white.withOpacity(0.12),
                                  borderRadius: BorderRadius.circular(15),
                                ),
                                child: Image.asset(
                                  'assets/nexgestion_logo.png',
                                  fit: BoxFit.contain,
                                  semanticLabel: 'NEXGestión',
                                ),
                              ),
                              const SizedBox(width: 14),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    const Text(
                                      'NEXGestión',
                                      style: TextStyle(
                                        color: Colors.white,
                                        fontSize: 20,
                                        fontWeight: FontWeight.w800,
                                      ),
                                    ),
                                    const SizedBox(height: 3),
                                    Text(
                                      audience == CrmAudience.staff
                                          ? 'Espacio operativo del equipo'
                                          : 'Acceso al portal cliente',
                                      style: const TextStyle(
                                        color: Color(0xFFC8D8ED),
                                        fontSize: 13,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 18),
                        Text(
                          _requiresOtp ? 'Verifica tu acceso' : 'Bienvenido',
                          textAlign: TextAlign.center,
                          style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800),
                        ),
                        const SizedBox(height: 8),
                        Text(
                          _requiresOtp
                              ? 'Introduce el código de tu aplicación de autenticación.'
                              : audience == CrmAudience.staff ? 'Acceso del equipo.' : 'Acceso al portal cliente.',
                          textAlign: TextAlign.center,
                          style: theme.textTheme.bodyLarge?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                        ),
                        const SizedBox(height: 28),
                        InkWell(
                          borderRadius: BorderRadius.circular(16),
                          onTap: _loading ? null : _openSettings,
                          child: Ink(
                            padding: const EdgeInsets.all(14),
                            decoration: BoxDecoration(
                              color: theme.colorScheme.surface,
                              borderRadius: BorderRadius.circular(16),
                              border: Border.all(color: theme.colorScheme.outlineVariant),
                            ),
                            child: Row(
                              children: [
                                Container(
                                  width: 40,
                                  height: 40,
                                  decoration: BoxDecoration(
                                    color: theme.colorScheme.primary.withOpacity(0.11),
                                    borderRadius: BorderRadius.circular(13),
                                  ),
                                  child: Icon(
                                    Icons.business_outlined,
                                    color: theme.colorScheme.primary,
                                  ),
                                ),
                                const SizedBox(width: 12),
                                Expanded(
                                  child: Text(
                                    destination?.label ?? 'Selecciona un destino',
                                    style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                                  ),
                                ),
                                const Icon(Icons.chevron_right),
                              ],
                            ),
                          ),
                        ),
                        if (destination != null) ...[
                          const SizedBox(height: 8),
                          Text(audience.label, textAlign: TextAlign.center, style: theme.textTheme.labelMedium?.copyWith(color: theme.colorScheme.primary)),
                        ],
                        const SizedBox(height: 20),
                        if (_requiresOtp)
                          TextFormField(
                            controller: _otpCtrl,
                            autofocus: true,
                            keyboardType: TextInputType.number,
                            textInputAction: TextInputAction.done,
                            decoration: const InputDecoration(
                              labelText: 'Código de verificación',
                              prefixIcon: Icon(Icons.shield_outlined),
                            ),
                            validator: (value) => (value ?? '').trim().length == 6 ? null : 'Introduce los 6 dígitos.',
                            onFieldSubmitted: (_) => _submit(),
                          )
                        else ...[
                          TextFormField(
                            controller: _emailCtrl,
                            keyboardType: TextInputType.emailAddress,
                            autofillHints: const [AutofillHints.username],
                            textInputAction: TextInputAction.next,
                            decoration: const InputDecoration(
                              labelText: 'Correo electrónico',
                              prefixIcon: Icon(Icons.person_outline),
                            ),
                            validator: (value) => (value ?? '').trim().isEmpty ? 'Indica tu correo.' : null,
                          ),
                          const SizedBox(height: 16),
                          TextFormField(
                            controller: _passwordCtrl,
                            obscureText: true,
                            autofillHints: const [AutofillHints.password],
                            textInputAction: TextInputAction.done,
                            decoration: const InputDecoration(
                              labelText: 'Contraseña',
                              prefixIcon: Icon(Icons.lock_outline),
                            ),
                            validator: (value) => (value ?? '').isEmpty ? 'Indica tu contraseña.' : null,
                            onFieldSubmitted: (_) => _submit(),
                          ),
                          CheckboxListTile(
                            value: _rememberCredentials,
                            onChanged: _loading ? null : _setRememberCredentials,
                            title: const Text('Guardar usuario y contraseña'),
                            controlAffinity: ListTileControlAffinity.leading,
                            contentPadding: EdgeInsets.zero,
                          ),
                        ],
                        if (_error != null) ...[
                          const SizedBox(height: 16),
                          _ErrorMessage(message: _error!),
                        ],
                        const SizedBox(height: 24),
                        FilledButton(
                          onPressed: _loading ? null : _submit,
                          style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(56)),
                          child: _loading
                              ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2))
                              : Text(_requiresOtp ? 'Verificar y continuar' : 'Iniciar sesión'),
                        ),
                        const SizedBox(height: 12),
                        TextButton(
                          onPressed: _loading ? null : _openOnboarding,
                          child: const Text('Crear mi NEXGESTION'),
                        ),
                        if (_requiresOtp)
                          TextButton(
                            onPressed: _loading ? null : () => setState(() { _requiresOtp = false; _otpCtrl.clear(); }),
                            child: const Text('Volver a credenciales'),
                          ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _ErrorMessage extends StatelessWidget {
  const _ErrorMessage({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: theme.colorScheme.errorContainer,
        borderRadius: BorderRadius.circular(14),
      ),
      child: Text(message, style: TextStyle(color: theme.colorScheme.onErrorContainer)),
    );
  }
}
