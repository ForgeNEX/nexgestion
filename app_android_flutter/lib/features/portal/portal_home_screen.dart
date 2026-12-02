import 'dart:async';

import 'package:flutter/material.dart';

import '../../core/models/session_data.dart';
import '../../core/network/crm_api.dart';
import '../../core/services/session_store.dart';
import '../../core/services/session_recovery_coordinator.dart';
import '../../core/widgets/operation_visuals.dart';
import '../auth/login_screen.dart';
import 'portal_chat_screen.dart';
import 'portal_budgets_screen.dart';
import 'portal_energy_screen.dart';
import 'portal_knowledge_screen.dart';
import 'portal_meetings_screen.dart';
import 'portal_repository.dart';
import 'portal_tickets_screen.dart';

class PortalHomeScreen extends StatefulWidget {
  const PortalHomeScreen({super.key, required this.session, this.isOffline = false});

  final SessionData session;
  final bool isOffline;

  @override
  State<PortalHomeScreen> createState() => _PortalHomeScreenState();
}

class _PortalHomeScreenState extends State<PortalHomeScreen> with WidgetsBindingObserver {
  late bool _isOffline;
  Timer? _reconnectTimer;
  bool _checkingConnection = false;
  PortalRepository get _repository => PortalRepository(preferCache: _isOffline);
  bool _leavingSession = false;
  late Future<Map<String, dynamic>> _summary;

  @override
  void initState() {
    super.initState();
    _isOffline = widget.isOffline;
    CrmApi.setOffline(widget.session, _isOffline);
    WidgetsBinding.instance.addObserver(this);
    SessionRecoveryCoordinator.register(this, _handleSessionExpired);
    _summary = _repository.summary(widget.session);
    _startMonitor();
    if (_isOffline) unawaited(_checkConnection());
  }

  void _startMonitor() {
    _reconnectTimer ??= Timer.periodic(
      const Duration(seconds: 15),
      (_) => unawaited(_checkConnection()),
    );
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      _startMonitor();
      unawaited(_checkConnection());
    } else {
      _reconnectTimer?.cancel();
      _reconnectTimer = null;
    }
  }

  Future<void> _checkConnection() async {
    if (_leavingSession || _checkingConnection) return;
    _checkingConnection = true;
    try {
      await CrmApi.me(widget.session);
      CrmApi.setOffline(widget.session, false);
      if (!mounted) return;
      if (_isOffline) {
        setState(() {
          _isOffline = false;
          _summary = const PortalRepository().summary(widget.session);
        });
      }
    } on CrmApiException catch (error) {
      if (error.isTransient && mounted && !_isOffline) {
        CrmApi.setOffline(widget.session, true);
        setState(() => _isOffline = true);
      }
    } catch (_) {
      // Un error local no debe detener los siguientes intentos de reconexión.
    } finally {
      _checkingConnection = false;
    }
  }

  @override
  void dispose() {
    _reconnectTimer?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    SessionRecoveryCoordinator.unregister(this);
    super.dispose();
  }

  Future<void> _reload() async {
    setState(() => _summary = const PortalRepository().summary(widget.session));
    await _summary;
  }

  Future<void> _logout() async {
    if (_leavingSession) return;
    _leavingSession = true;
    try {
      await SessionStore().clear(widget.session.destinationId);
    } catch (_) {
      _leavingSession = false;
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text(
              'No se pudo borrar la sesión local. Inténtalo de nuevo.',
            ),
          ),
        );
      }
      return;
    }
    if (!mounted) return;
    Navigator.of(context).pushAndRemoveUntil(
      MaterialPageRoute(builder: (_) => const LoginScreen()),
      (_) => false,
    );
    unawaited(_revokeRemoteSession());
  }

  Future<void> _revokeRemoteSession() async {
    try {
      await CrmApi.requestJson(
        widget.session,
        route: '/portal/auth/logout',
        method: 'POST',
      );
    } catch (_) {
      // La sesión ya se eliminó del dispositivo; el servidor expirará el token.
    }
  }

  Future<void> _handleSessionExpired(SessionData session) async {
    if (_leavingSession) return;
    _leavingSession = true;
    try {
      await SessionStore().clear(session.destinationId);
    } catch (_) {
      _leavingSession = false;
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text(
              'La sesión ha caducado, pero no se pudo borrar del dispositivo.',
            ),
          ),
        );
      }
      return;
    }
    if (!mounted) return;
    Navigator.of(context).pushAndRemoveUntil(
      MaterialPageRoute(
        builder: (_) => const LoginScreen(
          initialMessage:
              'La sesión ha caducado o el CRM la ha reiniciado. Inicia sesión de nuevo.',
        ),
      ),
      (_) => false,
    );
  }

  void _openTickets() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => PortalTicketsScreen(session: widget.session, isOffline: _isOffline),
      ),
    );
  }

  void _openKnowledge() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => PortalKnowledgeScreen(session: widget.session, isOffline: _isOffline),
      ),
    );
  }

  void _openChat() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => PortalChatScreen(session: widget.session, isOffline: _isOffline),
      ),
    );
  }

  void _openBudgets() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => PortalBudgetsScreen(session: widget.session, isOffline: _isOffline),
      ),
    );
  }

  void _openMeetings() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => PortalMeetingsScreen(session: widget.session, isOffline: _isOffline),
      ),
    );
  }

  void _openEnergy() {
    Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => PortalEnergyScreen(session: widget.session, isOffline: _isOffline)),
    );
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const Text('Mi portal'),
      actions: [
        IconButton(
          onPressed: _reload,
          tooltip: 'Actualizar',
          icon: const Icon(Icons.refresh),
        ),
        IconButton(
          onPressed: _logout,
          tooltip: 'Cerrar sesión',
          icon: const Icon(Icons.logout),
        ),
      ],
    ),
    body: SafeArea(
      child: FutureBuilder<Map<String, dynamic>>(
        future: _summary,
        builder: (context, snapshot) {
          final content = snapshot.data ?? const <String, dynamic>{};
          final tickets = content['tickets'] is Map
              ? Map<String, dynamic>.from(content['tickets'] as Map)
              : const <String, dynamic>{};
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            final detail = snapshot.error is CrmApiException
                ? (snapshot.error as CrmApiException).message
                : 'No se pudo cargar el portal.';
            return _PortalLoadError(message: detail, onRetry: _reload);
          }
          return RefreshIndicator(
            onRefresh: _reload,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.all(20),
              children: [
                if (_isOffline)
                  const Padding(
                    padding: EdgeInsets.only(bottom: 12),
                    child: Text('Sin conexión · mostrando datos guardados. Las acciones requieren conexión.'),
                  ),
                OperationSectionHeader(
                  title: 'Hola, ${widget.session.displayName ?? widget.session.email}',
                  subtitle: 'Consulta tus solicitudes de soporte desde el portal.',
                ),
                const SizedBox(height: 8),
                _SummaryCard(
                  label: 'Tickets abiertos',
                  value: '${tickets['open'] ?? 0}',
                  icon: Icons.support_agent_outlined,
                  onTap: _openTickets,
                ),
                const SizedBox(height: 12),
                _SummaryCard(
                  label: 'Respondidos por el equipo',
                  value: '${tickets['answered_staff'] ?? 0}',
                  icon: Icons.mark_email_unread_outlined,
                  onTap: _openTickets,
                ),
                const SizedBox(height: 12),
                _SummaryCard(
                  label: 'Próximas reuniones',
                  value: '${content['upcoming_meetings'] ?? 0}',
                  icon: Icons.event_available_outlined,
                  onTap: _openMeetings,
                ),
                const SizedBox(height: 24),
                FilledButton.icon(
                  onPressed: _openTickets,
                  icon: const Icon(Icons.confirmation_number_outlined),
                  label: const Text('Ver mis tickets'),
                ),
                const SizedBox(height: 12),
                OutlinedButton.icon(
                  onPressed: _openMeetings,
                  icon: const Icon(Icons.event_available_outlined),
                  label: const Text('Ver próximas reuniones'),
                ),
                const SizedBox(height: 12),
                OutlinedButton.icon(
                  onPressed: _openChat,
                  icon: const Icon(Icons.forum_outlined),
                  label: const Text('Abrir conversaciones'),
                ),
                const SizedBox(height: 12),
                OutlinedButton.icon(
                  onPressed: _openEnergy,
                  icon: const Icon(Icons.bolt_outlined),
                  label: const Text('Ver mis suministros'),
                ),
                const SizedBox(height: 12),
                OutlinedButton.icon(
                  onPressed: _openBudgets,
                  icon: const Icon(Icons.request_quote_outlined),
                  label: const Text('Ver mis presupuestos'),
                ),
                const SizedBox(height: 12),
                OutlinedButton.icon(
                  onPressed: _openKnowledge,
                  icon: const Icon(Icons.menu_book_outlined),
                  label: const Text('Ver conocimiento compartido'),
                ),
                const SizedBox(height: 8),
                TextButton.icon(
                  onPressed: _reload,
                  icon: const Icon(Icons.refresh),
                  label: const Text('Actualizar datos'),
                ),
              ],
            ),
          );
        },
      ),
    ),
  );
}

class _SummaryCard extends StatelessWidget {
  const _SummaryCard({
    required this.label,
    required this.value,
    required this.icon,
    this.onTap,
  });

  final String label;
  final String value;
  final IconData icon;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Card(
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(14),
        child: Padding(
          padding: const EdgeInsets.all(18),
          child: Row(
            children: [
              Container(
                width: 48,
                height: 48,
                decoration: BoxDecoration(
                  color: scheme.primaryContainer,
                  borderRadius: BorderRadius.circular(14),
                ),
                child: Icon(icon, color: scheme.onPrimaryContainer),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Text(
                  label,
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
              Text(
                value,
                style: Theme.of(context).textTheme.headlineSmall?.copyWith(
                  fontWeight: FontWeight.w800,
                  color: scheme.primary,
                ),
              ),
              if (onTap != null)
                const Padding(
                  padding: EdgeInsets.only(left: 8),
                  child: Icon(Icons.chevron_right),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _PortalLoadError extends StatelessWidget {
  const _PortalLoadError({required this.message, required this.onRetry});

  final String message;
  final Future<void> Function() onRetry;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(28),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(
            Icons.cloud_off_outlined,
            size: 48,
            color: Theme.of(context).colorScheme.error,
          ),
          const SizedBox(height: 16),
          Text(message, textAlign: TextAlign.center),
          const SizedBox(height: 16),
          FilledButton(onPressed: onRetry, child: const Text('Reintentar')),
        ],
      ),
    ),
  );
}
