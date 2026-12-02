import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../core/models/session_data.dart';
import '../../core/models/staff_mobile_module.dart';
import '../../core/network/crm_api.dart';
import '../../core/presentation/ui_text.dart';
import '../../core/services/cached_collection_store.dart';
import '../../core/services/mobile_connection_service.dart';
import '../../core/services/session_store.dart';
import '../../core/services/mobile_push_service.dart';
import '../../core/services/mobile_presence_service.dart';
import '../../core/services/session_recovery_coordinator.dart';
import '../../core/services/staff_modules_repository.dart';
import '../../core/theme/app_theme.dart';
import '../../core/theme/theme_controller.dart';
import '../../core/widgets/cached_data_notice.dart';
import '../../core/widgets/operation_visuals.dart';
import '../../core/widgets/mutation_outbox_status.dart';
import '../../core/widgets/profile_identity.dart';
import '../auth/login_screen.dart';
import '../tasks/tasks_tab.dart';
import '../notes/notes_tab.dart';
import '../tickets/tickets_tab.dart';
import '../calendar/calendar_tab.dart';
import '../budgets/budgets_tab.dart';
import '../expenses/expenses_tab.dart';
import '../invoices/invoices_tab.dart';
import '../finance/finance_dashboard.dart';
import '../chat/chat_tab.dart';
import '../dashboard/dashboard_screen.dart';
import '../fichador/fichador_tab.dart';
import '../work_reports/work_reports_tab.dart';
import '../modules/generic_module_screen.dart';
import '../vehicle_capture/vehicle_capture_screen.dart';
import '../energy/energy_contracts_screen.dart';
import '../workshop/workshop_tab.dart';
import '../records/read_only_detail_screens.dart';
import '../records/contact_create_sheet.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({
    super.key,
    required this.session,
    this.isOffline = false,
    this.connectionService,
  });

  final SessionData session;
  final bool isOffline;
  final MobileConnectionService? connectionService;

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> with WidgetsBindingObserver {
  int _index = 0;
  int _dashboardRevision = 0;
  int _contentRevision = 0;
  int _outboxRevision = 0;
  bool _leavingSession = false;
  bool _checkingConnection = false;
  bool _recoveringConnection = false;
  DateTime? _lastRootBackPressedAt;
  late bool _isOffline;
  late final MobileConnectionService _connectionService;
  late final Set<String> _visitedSectionKeys;
  Timer? _connectionMonitor;
  final _staffModules = const StaffModulesRepository();
  final _mobilePresence = MobilePresenceService();

  String get _accountName =>
      (widget.session.displayName ?? widget.session.email).trim();

  bool _canMutate(String resource, String action) {
    if (!widget.session.can(resource, action)) return false;
    if (!_isOffline) return true;

    // Estas acciones se guardan en la outbox local y se sincronizan al volver
    // la conexión. El resto requiere una respuesta inmediata del CRM.
    return (resource == 'tasks' && action == 'create') ||
        (resource == 'notes' && action == 'create') ||
        (resource == 'proposals' && action == 'write');
  }

  late final List<_SectionConfig> _sections = [
    const _SectionConfig(
      title: 'Inicio',
      resource: 'dashboard',
      route: '',
      icon: Icons.space_dashboard_outlined,
      emptyMessage: '',
      alwaysVisible: true,
      isHome: true,
    ),
    const _SectionConfig(
      title: 'Tareas',
      resource: 'tasks',
      route: '/staff/tasks?scope=mine',
      icon: Icons.task_alt_outlined,
      emptyMessage: 'No hay tareas para mostrar.',
      showInBottomNavigation: true,
    ),
    const _SectionConfig(
      title: 'Notas',
      resource: 'notes',
      route: '/staff/notes?scope=mine',
      icon: Icons.sticky_note_2_outlined,
      emptyMessage: 'No hay notas disponibles.',
      showInBottomNavigation: true,
    ),
    const _SectionConfig(
      title: 'Clientes',
      resource: 'clients',
      route: '/staff/clients?limit=50',
      icon: Icons.groups_outlined,
      emptyMessage: 'No hay clientes disponibles.',
    ),
    const _SectionConfig(
      title: 'Prospectos',
      resource: 'prospects',
      route: '/staff/prospects?limit=50',
      icon: Icons.person_search_outlined,
      emptyMessage: 'No hay prospectos disponibles.',
    ),
    const _SectionConfig(
      title: 'Finanzas',
      resource: 'finance',
      route: '',
      icon: Icons.account_balance_outlined,
      emptyMessage: '',
    ),
    const _SectionConfig(
      title: 'Presupuestos',
      resource: 'proposals',
      route: '/staff/commercial-documents?document_type=budget&limit=50',
      icon: Icons.request_quote_outlined,
      emptyMessage: 'No hay presupuestos disponibles.',
      hiddenInNavigation: true,
    ),
    const _SectionConfig(
      title: 'Facturas',
      resource: 'invoices',
      route: '/staff/fiscal-invoices',
      icon: Icons.receipt_long_outlined,
      emptyMessage: 'No hay facturas disponibles.',
      hiddenInNavigation: true,
    ),
    const _SectionConfig(
      title: 'Gastos',
      resource: 'expenses',
      route: '/staff/expenses?limit=50',
      icon: Icons.account_balance_wallet_outlined,
      emptyMessage: 'No hay gastos disponibles.',
      hiddenInNavigation: true,
    ),
    const _SectionConfig(
      title: 'Chat',
      resource: 'chat',
      route: '/staff/corechat/bootstrap',
      icon: Icons.forum_outlined,
      emptyMessage: 'No hay conversaciones disponibles.',
      showInBottomNavigation: true,
    ),
    const _SectionConfig(
      title: 'Tickets',
      resource: 'tickets',
      route: '/staff/tickets?limit=20',
      icon: Icons.confirmation_number_outlined,
      emptyMessage: 'No hay tickets recientes.',
    ),
    const _SectionConfig(
      title: 'Formularios',
      resource: 'forms',
      route: '/staff/forms?limit=50',
      icon: Icons.dynamic_form_outlined,
      emptyMessage: 'No hay formularios disponibles.',
    ),
    const _SectionConfig(
      title: 'Citas y reservas',
      resource: 'bookings',
      route: '/staff/bookings?limit=50',
      icon: Icons.event_available_outlined,
      emptyMessage: 'No hay citas ni reservas disponibles.',
    ),
    const _SectionConfig(
      title: 'Agenda',
      resource: 'calendar',
      route: '/staff/calendar?range=today_7d',
      icon: Icons.calendar_month_outlined,
      emptyMessage: 'No hay eventos en agenda.',
      showInBottomNavigation: true,
    ),
    const _SectionConfig(
      title: 'Calendario',
      resource: 'calendar',
      route: '/staff/calendar?range=today_7d',
      icon: Icons.calendar_view_month_outlined,
      emptyMessage: 'No hay eventos de calendario disponibles.',
    ),
  ];

  @override
  void initState() {
    super.initState();
    _isOffline = widget.isOffline;
    CrmApi.setOffline(widget.session, _isOffline);
    _connectionService =
        widget.connectionService ?? MobileConnectionService();
    _visitedSectionKeys = {_sectionKey(_sections.first)};
    WidgetsBinding.instance.addObserver(this);
    SessionRecoveryCoordinator.register(this, _handleSessionExpired);
    _startConnectionMonitor();
    unawaited(_loadMobileModules(preferCache: true).then((_) async {
      if (!_isOffline && mounted) await _loadMobileModules();
    }));
    if (!_isOffline) {
      _mobilePresence.start(widget.session);
    }
  }

  @override
  void dispose() {
    _connectionMonitor?.cancel();
    SessionRecoveryCoordinator.unregister(this);
    _mobilePresence.dispose();
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    _mobilePresence.handleLifecycle(state);
    if (state == AppLifecycleState.resumed) {
      _startConnectionMonitor();
      unawaited(_recoverConnection());
      return;
    }
    _connectionMonitor?.cancel();
    _connectionMonitor = null;
  }

  static const _connectionPollInterval = Duration(seconds: 15);

  void _startConnectionMonitor() {
    _connectionMonitor ??= Timer.periodic(
      _connectionPollInterval,
      (_) => unawaited(_recoverConnection()),
    );
  }

  Future<void> _recoverConnection({bool announce = false}) async {
    if (_recoveringConnection || _leavingSession) return;
    _recoveringConnection = true;
    if (announce && mounted) setState(() => _checkingConnection = true);
    final wasOffline = _isOffline;

    try {
      final result = await _connectionService.recover(widget.session);
      if (!mounted) return;
      if (result.status == MobileConnectionStatus.offline) {
        if (!wasOffline) setState(() => _isOffline = true);
        if (announce) {
          _showConnectionMessage(
            'El CRM sigue sin conexión. Puedes continuar con los datos guardados.',
          );
        }
        return;
      }

      setState(() {
        _isOffline = false;
        if (wasOffline || result.outboxChanges > 0) _outboxRevision++;
        if (result.outboxChanges > 0) _contentRevision++;
        if ((wasOffline || result.outboxChanges > 0) &&
            _sections[_index].resource == 'dashboard') {
          _dashboardRevision++;
        }
      });
      _mobilePresence.start(widget.session);
      if (wasOffline) await _loadMobileModules();
      if (mounted && (wasOffline || announce)) {
        _showConnectionMessage(
          wasOffline
              ? 'Conexión recuperada. Se ha reintentado la sincronización.'
              : 'La conexión con el CRM está activa.',
        );
      }
    } on CrmApiException catch (error) {
      if (!mounted || error.isUnauthorized) return;
      if (announce) _showConnectionMessage(error.message);
    } catch (_) {
      if (mounted && announce) {
        _showConnectionMessage(
          'No fue posible comprobar la conexión. Inténtalo de nuevo.',
        );
      }
    } finally {
      _recoveringConnection = false;
      if (announce && mounted) setState(() => _checkingConnection = false);
    }
  }

  void _showConnectionMessage(String message) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }

  void _handleRootBack({
    required _SectionConfig? current,
    required _SectionConfig? homeSection,
  }) {
    if (homeSection != null && current != homeSection) {
      _selectSection(homeSection);
      _showConnectionMessage('Has vuelto a Inicio.');
      return;
    }

    final now = DateTime.now();
    final shouldExit = _lastRootBackPressedAt != null &&
        now.difference(_lastRootBackPressedAt!) < const Duration(seconds: 2);
    if (shouldExit) {
      SystemNavigator.pop();
      return;
    }

    _lastRootBackPressedAt = now;
    _showConnectionMessage('Pulsa atrás de nuevo para salir.');
  }

  Future<void> _loadMobileModules({bool preferCache = false}) async {
    try {
      final modules = await _staffModules.list(widget.session, preferCache: preferCache);
      if (!mounted) return;
      final dynamicSections = modules
          .where(
            (module) =>
                module.version == 1 &&
                (module.screenType == 'time_clock_v1' ||
                    module.screenType == 'route_execution_v1' ||
                    module.screenType == 'list_v1' ||
                    module.screenType == 'form_v1' ||
                    module.screenType == 'workshop_v1' ||
                    module.screenType == 'vehicle_capture_v1' ||
                    module.screenType == 'energy_contracts_v1') &&
                (module.screenType == 'list_v1'
                    ? module.listUi != null
                    : module.screenType == 'form_v1'
                    ? module.formUi != null
                    : true),
          )
          .map(_moduleSection)
          .toList(growable: false);
      final selectedResource = _sections[_index].resource;
      setState(() {
        _sections.removeWhere((section) => section.moduleSlug != null);
        _sections.addAll(dynamicSections);
        final selectedIndex = _sections.indexWhere(
          (section) => section.resource == selectedResource,
        );
        _index = selectedIndex >= 0 ? selectedIndex : 0;
      });
    } on CrmApiException {
      // El catálogo sólo mejora la navegación: no bloquea el companion offline.
    }
  }

  _SectionConfig _moduleSection(StaffMobileModule module) => _SectionConfig(
    title: module.title,
    resource: 'module:${module.slug}',
    route: '',
    icon: _moduleIcon(module.icon),
    emptyMessage: '',
    // El catálogo /staff/modules ya fue filtrado en el servidor por tenant,
    // instalación, acceso de grupo y permiso del módulo. Las capabilities de
    // sesión sólo contienen recursos del core, por lo que no deben ocultarlo.
    alwaysVisible: true,
    moduleSlug: module.slug,
    moduleScreenType: module.screenType,
    moduleDescriptor: module,
  );

  String _sectionKey(_SectionConfig section) =>
      '${section.resource}|${section.route}|${section.moduleSlug ?? ''}|${section.title}';

  void _selectSection(_SectionConfig section) {
    final target = _sections.indexOf(section);
    if (target < 0) return;
    setState(() {
      _index = target;
      _visitedSectionKeys.add(_sectionKey(section));
    });
  }

  void _selectResource(String resource) {
    final target = _sections.indexWhere((section) => section.resource == resource);
    if (target >= 0) _selectSection(_sections[target]);
  }

  Widget _buildSectionBody(_SectionConfig current) {
    if (current.resource == 'dashboard') {
      return DashboardScreen(
        key: ValueKey('dashboard_$_dashboardRevision'),
        session: widget.session,
        isOffline: _isOffline,
        onOpenSection: _selectResource,
      );
    }
    if (current.resource == 'tasks') {
      return TasksTab(
        key: ValueKey('tasks_$_contentRevision'),
        session: widget.session,
        canCreate: _canMutate('tasks', 'create'),
        canComplete: _canMutate('tasks', 'complete'),
      );
    }
    if (current.resource == 'notes') {
      return NotesTab(
        key: ValueKey('notes_$_contentRevision'),
        session: widget.session,
        canCreate: _canMutate('notes', 'create'),
        canUpdate: _canMutate('notes', 'update'),
      );
    }
    if (current.resource == 'tickets') return TicketsTab(session: widget.session);
    if (current.resource == 'finance') {
      return FinanceDashboard(
        session: widget.session,
        canReadBudgets: widget.session.can('proposals', 'read'),
        canReadInvoices: widget.session.can('invoices', 'read'),
        canReadExpenses: widget.session.can('expenses', 'read'),
        onOpen: _selectResource,
      );
    }
    if (current.resource == 'proposals') {
      return BudgetsTab(
        key: ValueKey('budgets_$_contentRevision'),
        session: widget.session,
        canWrite: _canMutate('proposals', 'write'),
      );
    }
    if (current.resource == 'expenses') {
      return ExpensesTab(
        session: widget.session,
        canCreate: _canMutate('expenses', 'create'),
        canUpdate: _canMutate('expenses', 'update'),
        canDelete: _canMutate('expenses', 'delete'),
      );
    }
    if (current.resource == 'invoices') {
      return InvoicesTab(
        session: widget.session,
        canCreateDraft: _canMutate('invoices', 'write'),
      );
    }
    if (current.resource == 'chat') {
      return ChatTab(
        session: widget.session,
        canPost: _canMutate('chat', 'post'),
      );
    }
    if (current.moduleScreenType == 'time_clock_v1') {
      return FichadorTab(
        session: widget.session,
        moduleSlug: current.moduleSlug ?? 'fichador',
        title: current.title,
        module: current.moduleDescriptor,
      );
    }
    if (current.moduleScreenType == 'route_execution_v1') {
      return WorkReportsTab(
        session: widget.session,
        moduleSlug: current.moduleSlug ?? 'work_reports',
        module: current.moduleDescriptor,
      );
    }
    if (current.moduleScreenType == 'list_v1' ||
        current.moduleScreenType == 'form_v1') {
      return GenericModuleScreen(
        session: widget.session,
        module: current.moduleDescriptor!,
        isOffline: _isOffline,
      );
    }
    if (current.moduleScreenType == 'workshop_v1') {
      return WorkshopTab(
        session: widget.session,
        moduleSlug: current.moduleSlug ?? 'taller_reparaciones',
        module: current.moduleDescriptor,
      );
    }
    if (current.moduleScreenType == 'vehicle_capture_v1') {
      return VehicleCaptureScreen(
        session: widget.session,
        moduleSlug: current.moduleSlug ?? 'captacion_vehiculos',
        module: current.moduleDescriptor!,
      );
    }
    if (current.moduleScreenType == 'energy_contracts_v1') {
      return EnergyContractsScreen(
        session: widget.session,
        module: current.moduleDescriptor!,
      );
    }
    if (current.resource == 'clients' ||
        current.resource == 'prospects' ||
        current.resource == 'forms' ||
        current.resource == 'bookings') {
      return _SectionList(
        key: ValueKey(_sectionKey(current)),
        session: widget.session,
        config: current,
        isOffline: _isOffline,
      );
    }
    return CalendarTab(
      session: widget.session,
      canCreate: _canMutate('calendar', 'create'),
    );
  }

  Future<void> _handleSessionExpired(SessionData session) => _leaveToLogin(
    session: session,
    message: 'La sesión ha caducado o el CRM la ha reiniciado. Inicia sesión de nuevo.',
  );

  Future<void> _logout() => _leaveToLogin(session: widget.session);

  Future<void> _leaveToLogin({required SessionData session, String? message}) async {
    if (_leavingSession) return;
    _leavingSession = true;
    unawaited(MobilePushService.instance.disableForSession(session));
    try {
      await SessionStore().clear(session.destinationId);
    } catch (_) {
      _leavingSession = false;
      if (mounted) {
        _showConnectionMessage(
          'No se pudo borrar la sesión local. Inténtalo de nuevo.',
        );
      }
      return;
    }
    if (!mounted) {
      return;
    }
    Navigator.of(context).pushAndRemoveUntil(
      MaterialPageRoute(
        builder: (_) => LoginScreen(initialMessage: message),
      ),
      (_) => false,
    );
  }

  @override
  Widget build(BuildContext context) {
    final visibleSections = _sections
        .where(
          (section) =>
              section.alwaysVisible ||
              widget.session.can(section.resource, 'read'),
        )
        .toList();
    final bottomSections = visibleSections
        .where((section) => section.showInBottomNavigation || section.isHome)
        .toList();
    final sidebarSections = visibleSections
        .where(
          (section) =>
              !section.showInBottomNavigation &&
              !section.isHome &&
              !section.hiddenInNavigation,
        )
        .toList();
    final homeSections = visibleSections.where((section) => section.isHome);
    final homeSection = homeSections.isEmpty ? null : homeSections.first;
    final selectedSection = _sections[_index];
    final current = visibleSections.contains(selectedSection)
        ? selectedSection
        : visibleSections.isNotEmpty
        ? visibleSections.first
        : null;
    final retainedSections = visibleSections
        .where((section) => _visitedSectionKeys.contains(_sectionKey(section)))
        .toList(growable: false);
    final currentBodyIndex = current == null
        ? -1
        : retainedSections.indexWhere(
            (section) => _sectionKey(section) == _sectionKey(current),
          );

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) {
          _handleRootBack(current: current, homeSection: homeSection);
        }
      },
      child: Scaffold(
      onDrawerChanged: (opened) {
        if (opened && mounted) setState(() => _outboxRevision++);
      },
      appBar: AppBar(
        title: Text(
          current?.title ?? 'NEXGestión',
          style: TextStyle(
            color: Theme.of(context).colorScheme.onSurface,
            fontWeight: FontWeight.w700,
          ),
        ),
        actions: [
          if (_isOffline || _checkingConnection)
            IconButton(
              tooltip: _checkingConnection
                  ? 'Comprobando conexión'
                  : 'Reintentar conexión',
              onPressed: _checkingConnection
                  ? null
                  : () => _recoverConnection(announce: true),
              icon: _checkingConnection
                  ? const SizedBox.square(
                      dimension: 20,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : const Icon(Icons.cloud_off_outlined),
            ),
          if (current?.hiddenInNavigation == true)
            IconButton(
              tooltip: 'Volver a Finanzas',
              onPressed: () {
                _selectResource('finance');
              },
              icon: const Icon(Icons.account_balance_outlined),
            ),
          PopupMenuButton<String>(
            tooltip: 'Cuenta y preferencias',
            onSelected: (value) {
              if (value == 'theme') {
                toggleAppTheme(Theme.of(context).brightness);
              } else if (value == 'logout') {
                _logout();
              }
            },
            itemBuilder: (context) => [
              PopupMenuItem(
                value: 'theme',
                child: ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: Icon(
                    Theme.of(context).brightness == Brightness.dark
                        ? Icons.light_mode_outlined
                        : Icons.dark_mode_outlined,
                  ),
                  title: Text(
                    Theme.of(context).brightness == Brightness.dark
                        ? 'Usar modo claro'
                        : 'Usar modo oscuro',
                  ),
                ),
              ),
              const PopupMenuDivider(),
              const PopupMenuItem(
                value: 'logout',
                child: ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: Icon(Icons.logout_outlined),
                  title: Text('Cerrar sesión'),
                ),
              ),
            ],
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 8),
              child: UserAvatar(
                name: _accountName,
                imageUrl: widget.session.avatarUrl,
                radius: 17,
              ),
            ),
          ),
        ],
      ),
      drawer: Drawer(
        child: SafeArea(
          child: Column(
            children: [
              Expanded(
                child: ListView(
                  padding: EdgeInsets.zero,
                  children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 20, 16, 18),
                child: Row(
                  children: [
                    UserAvatar(
                      name: _accountName,
                      imageUrl: widget.session.avatarUrl,
                      radius: 23,
                      backgroundColor: const Color(0xFF173947),
                      foregroundColor: AppColors.accent,
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            widget.session.displayName ?? 'Cuenta staff',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: Theme.of(context).textTheme.titleMedium
                                ?.copyWith(fontWeight: FontWeight.w700),
                          ),
                          const SizedBox(height: 3),
                          Text(
                            widget.session.email,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: Theme.of(context).textTheme.bodySmall
                                ?.copyWith(
                                  color: Theme.of(
                                    context,
                                  ).colorScheme.onSurfaceVariant,
                                ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              const Divider(height: 1),
              if (homeSection != null)
                Padding(
                  padding: const EdgeInsets.fromLTRB(10, 10, 10, 0),
                  child: ListTile(
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(14),
                    ),
                    selectedTileColor: AppColors.accent.withOpacity(0.13),
                    leading: Icon(
                      homeSection.icon,
                      color: homeSection == current
                          ? AppColors.accent
                          : Theme.of(context).colorScheme.onSurfaceVariant,
                    ),
                    title: Text(
                      homeSection.title,
                      style: TextStyle(
                        color: homeSection == current ? AppColors.accent : null,
                        fontWeight: homeSection == current
                            ? FontWeight.w700
                            : FontWeight.w500,
                      ),
                    ),
                    selected: homeSection == current,
                    onTap: () {
                      Navigator.of(context).pop();
                      _selectSection(homeSection);
                    },
                  ),
                ),
              if (sidebarSections.isNotEmpty) ...[
                const Padding(
                  padding: EdgeInsets.fromLTRB(20, 18, 20, 6),
                  child: Align(
                    alignment: Alignment.centerLeft,
                    child: Text(
                      'MÁS HERRAMIENTAS',
                      style: TextStyle(
                        color: AppColors.accent,
                        fontSize: 12,
                        fontWeight: FontWeight.w800,
                        letterSpacing: 1.1,
                      ),
                    ),
                  ),
                ),
                for (final section in sidebarSections)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(10, 7, 10, 0),
                    child: ListTile(
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(14),
                      ),
                      selectedTileColor: AppColors.accent.withOpacity(0.13),
                      leading: Icon(
                        section.icon,
                        color: section == current
                            ? AppColors.accent
                            : Theme.of(context).colorScheme.onSurfaceVariant,
                      ),
                      title: Text(
                        section.title,
                        style: TextStyle(
                          color: section == current ? AppColors.accent : null,
                          fontWeight: section == current
                              ? FontWeight.w700
                              : FontWeight.w500,
                        ),
                      ),
                      selected: section == current,
                      onTap: () {
                        Navigator.of(context).pop();
                        _selectSection(section);
                      },
                    ),
                  ),
              ],
                  ],
                ),
              ),
              MutationOutboxStatus(
                session: widget.session,
                revision: _outboxRevision,
                online: !_isOffline,
                onRetry: () => _recoverConnection(announce: true),
                onChanged: () {
                  if (!mounted) return;
                  setState(() {
                    _outboxRevision++;
                    _contentRevision++;
                  });
                },
              ),
              Container(
                margin: const EdgeInsets.all(14),
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: Theme.of(context).colorScheme.surface,
                  borderRadius: BorderRadius.circular(16),
                  border: Border.all(
                    color: Theme.of(context).colorScheme.outlineVariant,
                  ),
                ),
                child: Row(
                  children: [
                    Icon(
                      _isOffline
                          ? Icons.cloud_off_outlined
                          : Icons.cloud_done_outlined,
                      color: _isOffline
                          ? AppColors.warning
                          : AppColors.success,
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            CrmApi.extractTenant(
                                  widget.session.crmUrl,
                                ).isNotEmpty
                                ? '${CrmApi.extractTenant(widget.session.crmUrl)}.nexgestion.es'
                                : widget.session.crmUrl,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                          ),
                          Text(
                            _isOffline
                                ? 'Modo sin conexión'
                                : 'Conexión actual',
                            style: Theme.of(context).textTheme.bodySmall
                                ?.copyWith(
                                  color: Theme.of(
                                    context,
                                  ).colorScheme.onSurfaceVariant,
                                ),
                          ),
                        ],
                      ),
                    ),
                    if (_isOffline)
                      IconButton(
                        tooltip: 'Reintentar conexión',
                        onPressed: _checkingConnection
                            ? null
                            : () => _recoverConnection(announce: true),
                        icon: _checkingConnection
                            ? const SizedBox.square(
                                dimension: 20,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                ),
                              )
                            : const Icon(Icons.refresh),
                      ),
                  ],
                ),
              ),
              const SizedBox(height: 4),
            ],
          ),
        ),
      ),
      body: current == null
          ? const _NoAccessView()
          : IndexedStack(
              index: currentBodyIndex,
              children: retainedSections
                  .map(
                    (section) => KeyedSubtree(
                      key: ValueKey(_sectionKey(section)),
                      child: _buildSectionBody(section),
                    ),
                  )
                  .toList(),
            ),
      bottomNavigationBar: current == null || bottomSections.length < 2
          ? null
          : _QuickNavigationBar(
              sections: bottomSections,
              current: current,
              onSelected: _selectSection,
            ),
      ),
    );
  }
}

class _SectionList extends StatefulWidget {
  const _SectionList({super.key, required this.session, required this.config, this.isOffline = false});

  final SessionData session;
  final _SectionConfig config;
  final bool isOffline;

  @override
  State<_SectionList> createState() => _SectionListState();
}

class _SectionListState extends State<_SectionList> {
  final _cache = const CachedCollectionStore();
  final _searchController = TextEditingController();
  late Future<_SectionLoadResult> _future;
  _ContactFilter _contactFilter = _ContactFilter.all;
  String _searchQuery = '';

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  @override
  void didUpdateWidget(covariant _SectionList oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.config.route != widget.config.route ||
        oldWidget.isOffline != widget.isOffline) {
      _future = _load();
    }
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<_SectionLoadResult> _load() async {
    if (widget.isOffline) {
      final snapshot = await _cache.readSnapshot(widget.session, _cacheKey);
      return _SectionLoadResult(items: snapshot?.items ?? const [], isCached: true, savedAt: snapshot?.savedAt);
    }
    try {
      final items = await CrmApi.fetchCollection(
        widget.session,
        widget.config.route,
      );
      final cacheItems = items
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList(growable: false);
      await _cache.write(widget.session, _cacheKey, cacheItems);
      return _SectionLoadResult(items: items);
    } on CrmApiException catch (error) {
      if (error.kind != CrmApiErrorKind.network &&
          error.kind != CrmApiErrorKind.timeout) {
        rethrow;
      }
      final snapshot = await _cache.readSnapshot(widget.session, _cacheKey);
      return _SectionLoadResult(
        items: snapshot?.items ?? const [],
        isCached: true,
        savedAt: snapshot?.savedAt,
      );
    }
  }

  String get _cacheKey => 'sidebar_${widget.config.resource}';

  Future<void> _reload() async {
    setState(() {
      _future = _load();
    });
    await _future;
  }

  bool get _canCreateContact =>
      !widget.isOffline && _hasContactFilters && widget.session.can(widget.config.resource, 'create');

  Future<void> _createContact() async {
    final created = await showModalBottomSheet<Map<String, dynamic>>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => ContactCreateSheet(
        session: widget.session,
        kind: widget.config.resource == 'clients'
            ? ContactKind.client
            : ContactKind.prospect,
      ),
    );
    if (created == null || !mounted) return;
    final current = await _future;
    if (!mounted) return;
    setState(() {
      _future = Future.value(
        _SectionLoadResult(
          items: [created, ...current.items],
          isCached: current.isCached,
          savedAt: current.savedAt,
        ),
      );
    });
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        behavior: SnackBarBehavior.floating,
        content: Text('${widget.config.title.substring(0, widget.config.title.length - 1)} creado.'),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return FutureBuilder<_SectionLoadResult>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }

        if (snapshot.hasError) {
          return Center(
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(
                    Icons.error_outline,
                    size: 40,
                    color: theme.colorScheme.error,
                  ),
                  const SizedBox(height: 12),
                  Text(snapshot.error.toString(), textAlign: TextAlign.center),
                  const SizedBox(height: 16),
                  FilledButton(
                    onPressed: _reload,
                    child: const Text('Reintentar'),
                  ),
                ],
              ),
            ),
          );
        }

        final result = snapshot.data ?? const _SectionLoadResult(items: []);
        final items = _filteredItems(result.items);
        if (items.isEmpty) {
          return Stack(
            children: [
              RefreshIndicator(
            onRefresh: _reload,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.all(24),
              children: [
                SizedBox(height: MediaQuery.of(context).size.height * 0.18),
                Icon(
                  widget.config.icon,
                  size: 48,
                  color: theme.colorScheme.primary,
                ),
                const SizedBox(height: 16),
                Text(
                  _hasActiveContactFilters && result.items.isNotEmpty
                      ? 'No hay coincidencias para los filtros aplicados.'
                      : result.isCached
                      ? 'Sin conexión y no hay datos guardados para esta vista.'
                      : widget.config.emptyMessage,
                  textAlign: TextAlign.center,
                  style: theme.textTheme.bodyLarge,
                ),
              ],
            ),
              ),
              if (_canCreateContact)
                _ContactCreateButton(
                  label: widget.config.resource == 'clients' ? 'Cliente' : 'Prospecto',
                  onPressed: _createContact,
                ),
            ],
          );
        }

        return Stack(
          children: [
            Column(
              children: [
            if (result.isCached)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
                child: CachedDataNotice(savedAt: result.savedAt),
              ),
            if (_hasContactFilters)
              _ContactListFilters(
                controller: _searchController,
                query: _searchQuery,
                selected: _contactFilter,
                resultCount: items.length,
                onQueryChanged: (value) => setState(() => _searchQuery = value),
                onClear: () {
                  _searchController.clear();
                  setState(() => _searchQuery = '');
                },
                onFilterChanged: (value) =>
                    setState(() => _contactFilter = value),
              ),
            Expanded(
              child: RefreshIndicator(
                onRefresh: _reload,
                child: ListView.separated(
                  padding: EdgeInsets.fromLTRB(
                    16,
                    16,
                    16,
                    _canCreateContact ? 96 : 16,
                  ),
                  itemCount: items.length,
                  separatorBuilder: (context, index) =>
                      const SizedBox(height: 12),
                  itemBuilder: (context, index) {
                    final raw = items[index];
                    final map = raw is Map<String, dynamic>
                        ? raw
                        : <String, dynamic>{'value': raw.toString()};
                    return _RecordCard(
                      icon: widget.config.icon,
                      record: map,
                      onTap: () => _openDetail(context, map),
                    );
                  },
                ),
              ),
            ),
              ],
            ),
            if (_canCreateContact)
              _ContactCreateButton(
                label: widget.config.resource == 'clients' ? 'Cliente' : 'Prospecto',
                onPressed: _createContact,
              ),
          ],
        );
      },
    );
  }

  void _openDetail(BuildContext context, Map<String, dynamic> record) {
    final id = int.tryParse('${record['id'] ?? 0}') ?? 0;
    if (id <= 0) return;
    if (widget.config.resource == 'forms') {
      Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) => FormSubmissionsScreen(
            session: widget.session,
            formId: id,
            formName: _RecordCard.titleFor(record),
          ),
        ),
      );
      return;
    }
    final route = switch (widget.config.resource) {
      'clients' => '/staff/clients/$id',
      'prospects' => '/staff/prospects/$id',
      'bookings' => '/staff/bookings/$id',
      _ => '',
    };
    if (route.isEmpty) return;
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => ReadOnlyRecordDetailScreen(
          session: widget.session,
          route: route,
          title: widget.config.title,
          icon: widget.config.icon,
          initialRecord: record,
        ),
      ),
    );
  }

  bool get _hasContactFilters =>
      widget.config.resource == 'clients' ||
      widget.config.resource == 'prospects';

  bool get _hasActiveContactFilters =>
      _searchQuery.trim().isNotEmpty || _contactFilter != _ContactFilter.all;

  List<dynamic> _filteredItems(List<dynamic> items) {
    if (!_hasContactFilters) return items;
    final query = _normalizeSearch(_searchQuery);
    return items
        .where((item) {
          if (item is! Map) return false;
          final record = Map<String, dynamic>.from(item);
          final typeKey = widget.config.resource == 'clients'
              ? 'client_type'
              : 'prospect_type';
          if (_contactFilter != _ContactFilter.all &&
              _contactCategory(record[typeKey]?.toString() ?? '') !=
                  _contactFilter) {
            return false;
          }
          if (query.isEmpty) return true;
          final searchable = [
            'name',
            'email',
            'phone',
            'city',
            'province',
          ].map((key) => record[key]?.toString() ?? '').join(' ');
          return _normalizeSearch(searchable).contains(query);
        })
        .toList(growable: false);
  }
}

enum _ContactFilter { all, business, selfEmployed, person }

class _ContactListFilters extends StatelessWidget {
  const _ContactListFilters({
    required this.controller,
    required this.query,
    required this.selected,
    required this.resultCount,
    required this.onQueryChanged,
    required this.onClear,
    required this.onFilterChanged,
  });

  final TextEditingController controller;
  final String query;
  final _ContactFilter selected;
  final int resultCount;
  final ValueChanged<String> onQueryChanged;
  final VoidCallback onClear;
  final ValueChanged<_ContactFilter> onFilterChanged;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
    child: Column(
      children: [
        TextField(
          controller: controller,
          onChanged: onQueryChanged,
          textInputAction: TextInputAction.search,
          decoration: InputDecoration(
            hintText: 'Buscar por nombre, correo, teléfono o ciudad',
            prefixIcon: const Icon(Icons.search),
            suffixIcon: query.isEmpty
                ? null
                : IconButton(
                    tooltip: 'Limpiar búsqueda',
                    onPressed: onClear,
                    icon: const Icon(Icons.close),
                  ),
          ),
        ),
        const SizedBox(height: 10),
        Row(
          children: [
            Expanded(
              child: SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                child: Row(
                  children: [
                    for (final filter in _ContactFilter.values)
                      Padding(
                        padding: const EdgeInsets.only(right: 8),
                        child: ChoiceChip(
                          label: Text(_contactFilterLabel(filter)),
                          selected: selected == filter,
                          onSelected: (_) => onFilterChanged(filter),
                        ),
                      ),
                  ],
                ),
              ),
            ),
            const SizedBox(width: 8),
            Text(
              '$resultCount',
              semanticsLabel: '$resultCount resultados',
              style: Theme.of(context).textTheme.labelLarge?.copyWith(
                color: Theme.of(context).colorScheme.primary,
                fontWeight: FontWeight.w800,
              ),
            ),
          ],
        ),
      ],
    ),
  );
}

String _contactFilterLabel(_ContactFilter filter) => switch (filter) {
  _ContactFilter.all => 'Todos',
  _ContactFilter.business => 'Empresas',
  _ContactFilter.selfEmployed => 'Autónomos',
  _ContactFilter.person => 'Personas',
};

_ContactFilter _contactCategory(String value) {
  final normalized = _normalizeSearch(value);
  if (normalized.contains('empresa') ||
      normalized.contains('sociedad') ||
      normalized.contains('company')) {
    return _ContactFilter.business;
  }
  if (normalized.contains('autonom') || normalized.contains('freelance')) {
    return _ContactFilter.selfEmployed;
  }
  return _ContactFilter.person;
}

String _normalizeSearch(String value) => value
    .trim()
    .toLowerCase()
    .replaceAll('á', 'a')
    .replaceAll('é', 'e')
    .replaceAll('í', 'i')
    .replaceAll('ó', 'o')
    .replaceAll('ú', 'u')
    .replaceAll('ü', 'u');

class _SectionLoadResult {
  const _SectionLoadResult({
    required this.items,
    this.isCached = false,
    this.savedAt,
  });

  final List<dynamic> items;
  final bool isCached;
  final DateTime? savedAt;
}

class _ContactCreateButton extends StatelessWidget {
  const _ContactCreateButton({required this.label, required this.onPressed});

  final String label;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) => Positioned(
    right: 16,
    bottom: 16,
    child: FloatingActionButton.extended(
      onPressed: onPressed,
      icon: const Icon(Icons.person_add_alt_1_outlined),
      label: Text('Nuevo $label'),
    ),
  );
}

class _RecordCard extends StatelessWidget {
  const _RecordCard({
    required this.icon,
    required this.record,
    required this.onTap,
  });

  final IconData icon;
  final Map<String, dynamic> record;
  final VoidCallback onTap;

  static String titleFor(Map<String, dynamic> record) {
    const candidates = [
      'title',
      'subject',
      'name',
      'guest_name',
      'service_name',
      'label',
      'summary',
      'ticket_number',
      'start',
      'value',
    ];
    for (final key in candidates) {
      final value = record[key]?.toString().trim() ?? '';
      if (value.isNotEmpty) {
        return value;
      }
    }
    return 'Registro';
  }

  String _pickSubtitle() {
    const candidates = [
      'status',
      'lifecycle_stage',
      'prospect_type',
      'service_name',
      'email',
      'description',
      'body',
      'notes',
      'scheduled_for',
      'starts_at',
      'start_at',
      'due_date',
      'created_at',
      'updated_at',
    ];
    for (final key in candidates) {
      final value = record[key]?.toString().trim() ?? '';
      if (value.isNotEmpty) {
        return UiText.value(key, value);
      }
    }
    return '';
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final title = titleFor(record);
    final subtitle = _pickSubtitle();

    return OperationAnimatedEntry(
      child: Card(
        elevation: theme.brightness == Brightness.dark ? 0 : 1.5,
        shadowColor: theme.colorScheme.primary.withOpacity(.08),
        child: InkWell(
          borderRadius: BorderRadius.circular(14),
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 44,
                height: 44,
                decoration: BoxDecoration(
                  color: theme.colorScheme.primary.withOpacity(0.12),
                  borderRadius: BorderRadius.circular(14),
                ),
                child: Icon(icon, color: theme.colorScheme.primary),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: theme.textTheme.titleMedium?.copyWith(
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    if (subtitle.isNotEmpty) ...[
                      const SizedBox(height: 6),
                      Text(
                        subtitle,
                        style: theme.textTheme.bodyMedium?.copyWith(
                          color: theme.colorScheme.onSurfaceVariant,
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            ],
            ),
          ),
        ),
      ),
    );
  }
}

class _SectionConfig {
  const _SectionConfig({
    required this.title,
    required this.resource,
    required this.route,
    required this.icon,
    required this.emptyMessage,
    this.showInBottomNavigation = false,
    this.alwaysVisible = false,
    this.isHome = false,
    this.hiddenInNavigation = false,
    this.moduleSlug,
    this.moduleScreenType,
    this.moduleDescriptor,
  });

  final String title;
  final String resource;
  final String route;
  final IconData icon;
  final String emptyMessage;
  final bool showInBottomNavigation;
  final bool alwaysVisible;
  final bool isHome;
  final bool hiddenInNavigation;
  final String? moduleSlug;
  final String? moduleScreenType;
  final StaffMobileModule? moduleDescriptor;
}

IconData _moduleIcon(String value) => switch (value) {
  'schedule' => Icons.schedule_outlined,
  'assignment' => Icons.assignment_outlined,
  'calendar' => Icons.calendar_month_outlined,
  'route' => Icons.route_outlined,
  'car_repair' => Icons.directions_car_outlined,
  'directions_car' => Icons.directions_car_outlined,
  _ => Icons.extension_outlined,
};

class _QuickNavigationBar extends StatelessWidget {
  const _QuickNavigationBar({
    required this.sections,
    required this.current,
    required this.onSelected,
  });

  final List<_SectionConfig> sections;
  final _SectionConfig current;
  final ValueChanged<_SectionConfig> onSelected;

  @override
  Widget build(BuildContext context) => SafeArea(
    top: false,
    child: Material(
      color: Theme.of(context).colorScheme.surface,
      elevation: 8,
      shadowColor: Colors.black.withOpacity(0.20),
      child: Container(
        height: 80,
        decoration: BoxDecoration(
          border: Border(
            top: BorderSide(
              color: Theme.of(context).colorScheme.outlineVariant,
            ),
          ),
        ),
        child: Row(
          children: sections
              .map(
                (section) => Expanded(
                  child: _QuickNavigationItem(
                    section: section,
                    selected: section == current,
                    onTap: () => onSelected(section),
                  ),
                ),
              )
              .toList(growable: false),
        ),
      ),
    ),
  );
}

class _QuickNavigationItem extends StatelessWidget {
  const _QuickNavigationItem({
    required this.section,
    required this.selected,
    required this.onTap,
  });

  final _SectionConfig section;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final color = selected
        ? Theme.of(context).colorScheme.primary
        : Theme.of(context).colorScheme.onSurfaceVariant;
    return Semantics(
      button: true,
      selected: selected,
      label: section.title,
      child: InkWell(
        onTap: onTap,
        child: Center(
          child: Container(
            constraints: const BoxConstraints(minHeight: 56),
            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 8),
            decoration: BoxDecoration(
              color: selected
                  ? Theme.of(context).colorScheme.primary.withOpacity(0.12)
                  : null,
              borderRadius: BorderRadius.circular(18),
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(section.icon, color: color),
                const SizedBox(height: 4),
                Text(
                  section.title,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: Theme.of(context).textTheme.labelMedium?.copyWith(
                    color: color,
                    fontWeight: selected ? FontWeight.w800 : FontWeight.w500,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _NoAccessView extends StatelessWidget {
  const _NoAccessView();

  @override
  Widget build(BuildContext context) {
    return const Center(
      child: Padding(
        padding: EdgeInsets.all(32),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.lock_outline, size: 44, color: AppColors.warning),
            SizedBox(height: 14),
            Text(
              'Tu cuenta no tiene modulos moviles disponibles.',
              textAlign: TextAlign.center,
            ),
          ],
        ),
      ),
    );
  }
}
