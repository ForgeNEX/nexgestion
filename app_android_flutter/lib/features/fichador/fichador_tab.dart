import 'dart:io' show Platform;

import 'package:flutter/material.dart';
import 'package:geolocator_android/geolocator_android.dart';
import 'package:geolocator_platform_interface/geolocator_platform_interface.dart';
import 'package:share_plus/share_plus.dart';

import '../../core/models/session_data.dart';
import '../../core/models/staff_mobile_module.dart';
import '../../core/network/crm_api.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/operation_visuals.dart';
import 'fichador_repository.dart';

class FichadorTab extends StatefulWidget {
  const FichadorTab({
    super.key,
    required this.session,
    required this.moduleSlug,
    required this.title,
    this.module,
  });

  final SessionData session;
  final String moduleSlug;
  final String title;
  final StaffMobileModule? module;

  @override
  State<FichadorTab> createState() => _FichadorTabState();
}

class _FichadorTabState extends State<FichadorTab> {
  final _repository = const FichadorRepository();
  late Future<Map<String, dynamic>> _future;
  Future<Map<String, dynamic>>? _reportFuture;
  bool _sending = false;
  bool _showReport = false;

  bool _allows(String operation, String method) =>
      widget.module?.allows(operation, method) ?? false;

  @override
  void initState() {
    super.initState();
    _future = _repository.dashboard(
      widget.session,
      moduleSlug: widget.moduleSlug,
    );
  }

  Future<void> _reload() async {
    setState(
      () => _future = _repository.dashboard(
        widget.session,
        moduleSlug: widget.moduleSlug,
      ),
    );
    await _future;
  }

  void _toggleReport() {
    setState(() {
      _showReport = !_showReport;
      _reportFuture ??= _repository.report(
        widget.session,
        moduleSlug: widget.moduleSlug,
      );
    });
  }

  Future<void> _clock(String type, Map<String, dynamic> policy) async {
    if (_sending) return;
    setState(() => _sending = true);
    try {
      final body = <String, dynamic>{
        'clock_type': type,
        'timezone': DateTime.now().timeZoneName,
      };
      final needsLocation =
          policy['geolocation_required'] == true ||
          policy['geofence_enabled'] == true;
      if (needsLocation) {
        if (!Platform.isAndroid) {
          throw const CrmApiException(
            'Este tenant exige GPS o geovalla. Realiza el fichaje desde Android.',
            kind: CrmApiErrorKind.server,
          );
        }
        GeolocatorAndroid.registerWith();
        final location = GeolocatorPlatform.instance;
        if (!await location.isLocationServiceEnabled()) {
          throw const CrmApiException(
            'Activa la ubicación del dispositivo para poder fichar.',
            kind: CrmApiErrorKind.server,
          );
        }
        var permission = await location.checkPermission();
        if (permission == LocationPermission.denied) {
          permission = await location.requestPermission();
        }
        if (permission == LocationPermission.denied ||
            permission == LocationPermission.deniedForever) {
          throw const CrmApiException(
            'Debes conceder ubicación precisa para fichar en este tenant.',
            kind: CrmApiErrorKind.server,
          );
        }
        final position = await location.getCurrentPosition(
          locationSettings: const LocationSettings(
            accuracy: LocationAccuracy.best,
            timeLimit: Duration(seconds: 15),
          ),
        );
        body.addAll({
          'latitude': position.latitude,
          'longitude': position.longitude,
          'accuracy_meters': position.accuracy,
        });
      }
      final receipt = await _repository.clock(
        widget.session,
        body,
        moduleSlug: widget.moduleSlug,
      );
      if (!mounted) return;
      await showDialog<void>(
        context: context,
        builder: (_) => _ClockReceiptDialog(receipt: receipt),
      );
      await _reload();
    } on CrmApiException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
      }
    } catch (_) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('No se pudo registrar el fichaje.')),
        );
      }
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _showLegalRecords() async {
    final days = await showModalBottomSheet<int>(
      context: context,
      builder: (sheetContext) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              title: const Text('Mis registros de los últimos 30 días'),
              onTap: () => Navigator.pop(sheetContext, 30),
            ),
            ListTile(
              title: const Text('Mis registros del último año'),
              onTap: () => Navigator.pop(sheetContext, 365),
            ),
            ListTile(
              title: const Text('Mis registros disponibles de 4 años'),
              subtitle: const Text('La consulta se muestra por bloques de 200 fichajes.'),
              onTap: () => Navigator.pop(sheetContext, 1461),
            ),
          ],
        ),
      ),
    );
    if (days == null || !mounted) return;
    final until = DateTime.now();
    final from = until.subtract(Duration(days: days));
    final records = _repository.records(
      widget.session,
      moduleSlug: widget.moduleSlug,
      from: _isoDate(from),
      until: _isoDate(until),
    );
    await showDialog<void>(
      context: context,
      builder: (_) => _LegalRecordsDialog(records: records),
    );
  }

  Future<void> _createAbsence() async {
    final result = await showModalBottomSheet<Map<String, String>>(
      context: context,
      isScrollControlled: true,
      builder: (_) => const _AbsenceSheet(),
    );
    if (result == null) return;
    try {
      await _repository.createAbsence(
        widget.session,
        result,
        moduleSlug: widget.moduleSlug,
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Ausencia enviada para revisión.')),
      );
      await _reload();
    } on CrmApiException catch (error) {
      if (mounted)
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  Future<void> _createIncident() async {
    final result = await showModalBottomSheet<Map<String, String>>(
      context: context,
      isScrollControlled: true,
      builder: (_) => const _IncidentSheet(),
    );
    if (result == null) return;
    try {
      await _repository.createIncident(
        widget.session,
        result,
        moduleSlug: widget.moduleSlug,
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Incidencia enviada para revisión.')),
      );
      await _reload();
    } on CrmApiException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(error.message)),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<Map<String, dynamic>>(
    future: _future,
    builder: (context, snapshot) {
      if (snapshot.connectionState != ConnectionState.done) {
        return const Center(child: CircularProgressIndicator());
      }
      if (snapshot.hasError) {
        return Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.cloud_off_outlined, size: 44),
                const SizedBox(height: 12),
                const Text('No se pudo cargar el fichador.'),
                const SizedBox(height: 12),
                FilledButton(
                  onPressed: _reload,
                  child: const Text('Reintentar'),
                ),
              ],
            ),
          ),
        );
      }
      final data = snapshot.data ?? const <String, dynamic>{};
      final policy = data['location_policy'] is Map
          ? Map<String, dynamic>.from(data['location_policy'] as Map)
          : const <String, dynamic>{};
      final state = data['state']?.toString() ?? 'out';
      final today = data['today'] is Map
          ? Map<String, dynamic>.from(data['today'] as Map)
          : const <String, dynamic>{};
      final history = data['history'] is List
          ? data['history'] as List
          : const [];
      final absences = data['absences'] is List
          ? data['absences'] as List
          : const [];
      final incidents = data['incidents'] is List
          ? data['incidents'] as List
          : const [];
      final monthSummary = data['month_summary'] is Map
          ? Map<String, dynamic>.from(data['month_summary'] as Map)
          : const <String, dynamic>{};
      final upcomingShifts = data['upcoming_shifts'] is List
          ? data['upcoming_shifts'] as List
          : const [];
      final employmentProfile = data['employment_profile'] is Map
          ? Map<String, dynamic>.from(data['employment_profile'] as Map)
          : const <String, dynamic>{};
      final compliance = data['compliance'] is Map
          ? Map<String, dynamic>.from(data['compliance'] as Map)
          : const <String, dynamic>{};
      final actions = _actionsFor(state)
          .where((action) => _allows('clock', 'POST'))
          .toList(growable: false);
      return RefreshIndicator(
        onRefresh: _reload,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 28),
          children: [
            const OperationSectionHeader(
              title: 'Fichaje',
              subtitle: 'Registra tu jornada y consulta el cumplimiento horario.',
            ),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(20),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      '${widget.title} · ${_stateLabel(state)}',
                      style: Theme.of(context).textTheme.headlineSmall
                          ?.copyWith(fontWeight: FontWeight.w800),
                    ),
                    const SizedBox(height: 8),
                    Text(
                      'Hoy llevas ${_minutes(today['worked_minutes'])} trabajadas.',
                    ),
                    if (policy['geolocation_required'] == true) ...[
                      const SizedBox(height: 10),
                      const Row(
                        children: [
                          Icon(Icons.my_location_outlined, size: 18),
                          SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              'Este tenant solicita ubicación precisa al fichar.',
                            ),
                          ),
                        ],
                      ),
                    ],
                    const SizedBox(height: 18),
                    for (final action in actions)
                      Padding(
                        padding: const EdgeInsets.only(bottom: 10),
                        child: SizedBox(
                          width: double.infinity,
                          height: 52,
                          child: FilledButton.icon(
                            onPressed: _sending
                                ? null
                                : () => _clock(action.$1, policy),
                            icon: _sending
                                ? const SizedBox(
                                    width: 20,
                                    height: 20,
                                    child: CircularProgressIndicator(
                                      strokeWidth: 2,
                                    ),
                                  )
                                : Icon(action.$3),
                            label: Text(action.$2),
                          ),
                        ),
                      ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 10),
            _WorkAlertsCard(
              state: state,
              absences: absences,
              incidents: incidents,
              upcomingShifts: upcomingShifts,
            ),
            const SizedBox(height: 10),
            _EmploymentProfileCard(profile: employmentProfile),
            const SizedBox(height: 10),
            _MonthSummaryCard(summary: monthSummary),
            const SizedBox(height: 18),
            _UpcomingShiftsSection(shifts: upcomingShifts),
            const SizedBox(height: 8),
            if (_allows('records', 'POST'))
              _ComplianceCard(
                compliance: compliance,
                onOpenRecords: _showLegalRecords,
              ),
            const SizedBox(height: 8),
            if (_allows('report', 'GET')) ...[
              Align(
                alignment: Alignment.centerRight,
                child: TextButton.icon(
                  onPressed: _toggleReport,
                  icon: Icon(
                    _showReport
                        ? Icons.expand_less_outlined
                        : Icons.bar_chart_outlined,
                  ),
                  label: Text(
                    _showReport
                        ? 'Ocultar resumen'
                        : 'Ver resumen de 30 días',
                  ),
                ),
              ),
              if (_showReport)
                _ReportCard(
                  future: _reportFuture!,
                  onRetry: () => setState(
                    () => _reportFuture = _repository.report(
                      widget.session,
                      moduleSlug: widget.moduleSlug,
                    ),
                  ),
                ),
            ],
            const SizedBox(height: 18),
            Row(
              children: [
                Text(
                  'Mis ausencias',
                  style: Theme.of(
                    context,
                  ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
                ),
                const Spacer(),
                if (_allows('absence_create', 'POST'))
                  TextButton.icon(
                    onPressed: _createAbsence,
                    icon: const Icon(Icons.add),
                    label: const Text('Solicitar'),
                  ),
              ],
            ),
            for (final row in absences.whereType<Map>().take(5))
              _EntryTile(
                title:
                    '${_fichadorLabel(row['absence_type']?.toString() ?? 'Ausencia')} · ${_fichadorStatusLabel(row['status']?.toString() ?? 'pendiente')}',
                subtitle:
                    '${row['start_date'] ?? ''} — ${row['end_date'] ?? ''}',
                icon: Icons.event_busy_outlined,
              ),
            const SizedBox(height: 12),
            Row(
              children: [
                Text(
                  'Incidencias de fichaje',
                  style: Theme.of(context).textTheme.titleLarge?.copyWith(
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const Spacer(),
                if (_allows('incident_create', 'POST'))
                  TextButton.icon(
                    onPressed: _createIncident,
                    icon: const Icon(Icons.report_problem_outlined),
                    label: const Text('Comunicar'),
                  ),
              ],
            ),
            if (incidents.isEmpty)
              const _EntryTile(
                title: 'Sin incidencias comunicadas',
                subtitle: 'Si falta un fichaje, comunícalo para su revisión sin modificar el registro.',
                icon: Icons.fact_check_outlined,
              )
            else
              for (final row in incidents.whereType<Map>().take(3))
                _EntryTile(
                  title: '${_incidentLabel(row['incident_type']?.toString() ?? '')} · ${_fichadorStatusLabel(row['status']?.toString() ?? 'comunicada')}',
                  subtitle: '${row['incident_date'] ?? ''} · ${row['details'] ?? ''}',
                  icon: Icons.report_problem_outlined,
                ),
            const SizedBox(height: 14),
            Text(
              'Últimos fichajes',
              style: Theme.of(
                context,
              ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
            ),
            const SizedBox(height: 8),
            for (final row in history.whereType<Map>().take(10))
              _EntryTile(
                title: _clockLabel(row['clock_type']?.toString() ?? ''),
                subtitle: row['clocked_at']?.toString() ?? '',
                icon: Icons.schedule_outlined,
              ),
          ],
        ),
      );
    },
  );
}

class _ClockReceiptDialog extends StatelessWidget {
  const _ClockReceiptDialog({required this.receipt});

  final Map<String, dynamic> receipt;

  @override
  Widget build(BuildContext context) {
    final type = _clockLabel(receipt['clock_type']?.toString() ?? '');
    final timestamp = receipt['clocked_at']?.toString() ?? '';
    final zone = receipt['timezone']?.toString() ?? 'UTC';
    final hash = receipt['receipt_hash']?.toString() ?? '';
    return AlertDialog(
      icon: const Icon(Icons.verified_outlined, color: Colors.green),
      title: const Text('Fichaje registrado'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('$type · $timestamp ($zone)'),
          const SizedBox(height: 10),
          const Text(
            'La hora del servidor es la referencia del registro. El fichaje no puede editarse desde la app.',
          ),
          if (hash.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text(
              'Comprobante: ${hash.substring(0, hash.length < 12 ? hash.length : 12)}…',
              style: Theme.of(context).textTheme.labelSmall,
            ),
          ],
        ],
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: const Text('Entendido'),
        ),
      ],
    );
  }
}

class _WorkAlertsCard extends StatelessWidget {
  const _WorkAlertsCard({
    required this.state,
    required this.absences,
    required this.incidents,
    required this.upcomingShifts,
  });

  final String state;
  final List<dynamic> absences;
  final List<dynamic> incidents;
  final List<dynamic> upcomingShifts;

  @override
  Widget build(BuildContext context) {
    final pendingAbsences = absences.whereType<Map>().where(
      (row) => row['status']?.toString().toLowerCase() == 'pending',
    ).length;
    final reportedIncidents = incidents.whereType<Map>().length;
    final alerts = <(IconData, String)>[
      if (state == 'in' || state == 'break_start' || state == 'break_end')
        (Icons.timer_outlined, 'Tienes una jornada abierta. Registra la salida al finalizar.'),
      if (pendingAbsences > 0)
        (Icons.event_note_outlined, '$pendingAbsences solicitud${pendingAbsences == 1 ? '' : 'es'} pendiente${pendingAbsences == 1 ? '' : 's'} de revisión.'),
      if (reportedIncidents > 0)
        (Icons.report_problem_outlined, '$reportedIncidents incidencia${reportedIncidents == 1 ? '' : 's'} comunicada${reportedIncidents == 1 ? '' : 's'} pendiente${reportedIncidents == 1 ? '' : 's'} de gestión.'),
      if (upcomingShifts.isEmpty)
        (Icons.event_available_outlined, 'No tienes turnos asignados para los próximos 14 días.'),
    ];
    if (alerts.isEmpty) {
      alerts.add((Icons.check_circle_outline, 'No tienes avisos de jornada pendientes.'));
    }
    return Card(
      child: ExpansionTile(
        initiallyExpanded: alerts.length > 1 || state != 'out',
        leading: const Icon(Icons.notifications_active_outlined, color: AppColors.accent),
        title: const Text('Avisos de jornada'),
        subtitle: Text(alerts.first.$2),
        children: [
          for (final alert in alerts)
            ListTile(
              dense: true,
              leading: Icon(alert.$1, size: 20),
              title: Text(alert.$2),
            ),
        ],
      ),
    );
  }
}

class _EmploymentProfileCard extends StatelessWidget {
  const _EmploymentProfileCard({required this.profile});

  final Map<String, dynamic> profile;

  @override
  Widget build(BuildContext context) {
    final schedule = profile['schedule_name']?.toString() ?? '';
    final start = profile['start_time']?.toString() ?? '';
    final end = profile['end_time']?.toString() ?? '';
    final legalName = profile['legal_name']?.toString() ?? '';
    final document = profile['document_masked']?.toString() ?? '';
    return Card(
      child: ExpansionTile(
        leading: const Icon(Icons.badge_outlined, color: AppColors.accent),
        title: const Text('Mi ficha laboral'),
        subtitle: Text(
          schedule.isEmpty ? 'Sin horario asignado' : '$schedule · $start — $end',
        ),
        childrenPadding: const EdgeInsets.fromLTRB(20, 0, 20, 16),
        children: [
          _ProfileLine('Identidad', legalName.isEmpty ? 'Pendiente de RRHH' : legalName),
          _ProfileLine('Documento', document.isEmpty ? 'Pendiente de validar' : '${profile['document_type'] ?? ''} $document'),
          _ProfileLine('Código', '${profile['employee_code'] ?? '—'}'),
          _ProfileLine('Equipo', '${profile['team_name'] ?? '—'}'),
          _ProfileLine('Contrato', '${profile['contract_type'] ?? '—'}'),
          _ProfileLine('Horas semanales', '${profile['weekly_hours'] ?? 0} h'),
          const SizedBox(height: 8),
          const Text(
            'Datos de solo lectura. Para cualquier corrección, contacta con RRHH.',
          ),
        ],
      ),
    );
  }
}

class _ProfileLine extends StatelessWidget {
  const _ProfileLine(this.label, this.value);

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 6),
    child: Row(
      children: [
        SizedBox(
          width: 118,
          child: Text(label, style: Theme.of(context).textTheme.labelMedium),
        ),
        Expanded(child: Text(value)),
      ],
    ),
  );
}

class _ComplianceCard extends StatelessWidget {
  const _ComplianceCard({required this.compliance, required this.onOpenRecords});

  final Map<String, dynamic> compliance;
  final VoidCallback onOpenRecords;

  @override
  Widget build(BuildContext context) {
    final years = compliance['record_retention_years'] ?? 4;
    return Card(
      child: ListTile(
        leading: const Icon(Icons.gpp_good_outlined, color: AppColors.accent),
        title: const Text('Control de jornada'),
        subtitle: Text(
          'Tus registros personales están disponibles durante $years años. Solo puedes consultarlos.',
        ),
        trailing: const Icon(Icons.chevron_right_outlined),
        onTap: onOpenRecords,
      ),
    );
  }
}

class _LegalRecordsDialog extends StatelessWidget {
  const _LegalRecordsDialog({required this.records});

  final Future<Map<String, dynamic>> records;

  Future<void> _share(Map<String, dynamic> data) => SharePlus.instance.share(
    ShareParams(
      title: 'Mis registros de jornada',
      subject: 'Extracto personal de registros de jornada',
      text: [
        'EXTRACTO PERSONAL DE REGISTROS DE JORNADA',
        'Periodo: ${data['period_start'] ?? ''} — ${data['period_end'] ?? ''}',
        'Consulta generada desde la app del trabajador. La hora del servidor es la referencia.',
        '',
        for (final raw in (data['items'] is List ? data['items'] as List : const []))
          if (raw is Map)
            '${_clockLabel(raw['clock_type']?.toString() ?? '')}; ${raw['clocked_at'] ?? ''}; ${raw['timezone'] ?? ''}',
      ].join('\n'),
    ),
  );

  @override
  Widget build(BuildContext context) => Dialog(
    child: ConstrainedBox(
      constraints: const BoxConstraints(maxWidth: 540, maxHeight: 620),
      child: FutureBuilder<Map<String, dynamic>>(
        future: records,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const Padding(
              padding: EdgeInsets.all(32),
              child: Center(child: CircularProgressIndicator()),
            );
          }
          if (snapshot.hasError) {
            return Padding(
              padding: const EdgeInsets.all(24),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  const Icon(Icons.cloud_off_outlined, size: 40),
                  const SizedBox(height: 12),
                  const Text('No se pudieron consultar tus registros.'),
                  TextButton(
                    onPressed: () => Navigator.pop(context),
                    child: const Text('Cerrar'),
                  ),
                ],
              ),
            );
          }
          final data = snapshot.data ?? const <String, dynamic>{};
          final rows = data['items'] is List ? data['items'] as List : const [];
          return Column(
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(20, 20, 12, 8),
                child: Row(
                  children: [
                    Expanded(
                      child: Text(
                        'Mis registros oficiales',
                        style: Theme.of(context).textTheme.titleLarge?.copyWith(
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                    ),
                    IconButton(
                      tooltip: 'Compartir extracto',
                      onPressed: () => _share(data),
                      icon: const Icon(Icons.ios_share_outlined),
                    ),
                    IconButton(
                      tooltip: 'Cerrar',
                      onPressed: () => Navigator.pop(context),
                      icon: const Icon(Icons.close),
                    ),
                  ],
                ),
              ),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 20),
                child: Align(
                  alignment: Alignment.centerLeft,
                  child: Text(
                    '${data['period_start'] ?? ''} — ${data['period_end'] ?? ''} · Solo lectura',
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                ),
              ),
              const SizedBox(height: 10),
              Expanded(
                child: rows.isEmpty
                    ? const Center(child: Text('No hay fichajes en este periodo.'))
                    : ListView.separated(
                        itemCount: rows.length,
                        separatorBuilder: (_, __) => const Divider(height: 1),
                        itemBuilder: (context, index) {
                          final row = rows[index] is Map
                              ? Map<String, dynamic>.from(rows[index] as Map)
                              : const <String, dynamic>{};
                          return ListTile(
                            dense: true,
                            leading: const Icon(Icons.schedule_outlined),
                            title: Text(_clockLabel(row['clock_type']?.toString() ?? '')),
                            subtitle: Text('${row['clocked_at'] ?? ''} · ${row['timezone'] ?? ''}'),
                          );
                        },
                      ),
              ),
            ],
          );
        },
      ),
    ),
  );
}

class _EntryTile extends StatelessWidget {
  const _EntryTile({
    required this.title,
    required this.subtitle,
    required this.icon,
  });
  final String title;
  final String subtitle;
  final IconData icon;
  @override
  Widget build(BuildContext context) => Card(
    margin: const EdgeInsets.only(bottom: 8),
    child: ListTile(
      leading: Icon(icon, color: AppColors.accent),
      title: Text(title),
      subtitle: Text(subtitle),
    ),
  );
}

class _MonthSummaryCard extends StatelessWidget {
  const _MonthSummaryCard({required this.summary});

  final Map<String, dynamic> summary;

  @override
  Widget build(BuildContext context) {
    final planned = _minutes(summary['planned_minutes']);
    final worked = _minutes(summary['worked_minutes']);
    final extra = _minutes(summary['extra_minutes']);
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Mi mes',
              style: Theme.of(context).textTheme.titleMedium?.copyWith(
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                _Metric(label: 'Plan', value: planned),
                _Metric(label: 'Trabajado', value: worked),
                _Metric(label: 'Extra', value: extra),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _Metric extends StatelessWidget {
  const _Metric({required this.label, required this.value});
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Expanded(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          label,
          style: Theme.of(context).textTheme.labelSmall?.copyWith(
            color: Theme.of(context).colorScheme.onSurfaceVariant,
          ),
        ),
        const SizedBox(height: 3),
        Text(value, style: const TextStyle(fontWeight: FontWeight.w800)),
      ],
    ),
  );
}

class _UpcomingShiftsSection extends StatelessWidget {
  const _UpcomingShiftsSection({required this.shifts});
  final List<dynamic> shifts;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(
        'Próximos turnos',
        style: Theme.of(context).textTheme.titleLarge?.copyWith(
          fontWeight: FontWeight.w800,
        ),
      ),
      const SizedBox(height: 8),
      if (shifts.isEmpty)
        const _EntryTile(
          title: 'Sin turnos programados',
          subtitle: 'No hay turnos asignados para los próximos 14 días.',
          icon: Icons.event_available_outlined,
        )
      else
        for (final shift in shifts.whereType<Map>().take(5))
          _EntryTile(
            title: '${shift['work_date'] ?? ''} · ${shift['planned_start'] ?? '--:--'} — ${shift['planned_end'] ?? '--:--'}',
            subtitle: '${shift['schedule_name'] ?? _fichadorStatusLabel(shift['status']?.toString() ?? 'Turno asignado')}',
            icon: Icons.calendar_month_outlined,
          ),
    ],
  );
}

class _ReportCard extends StatelessWidget {
  const _ReportCard({required this.future, required this.onRetry});

  final Future<Map<String, dynamic>> future;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) => FutureBuilder<Map<String, dynamic>>(
    future: future,
    builder: (context, snapshot) {
      if (snapshot.connectionState != ConnectionState.done) {
        return const Padding(
          padding: EdgeInsets.all(16),
          child: Center(child: CircularProgressIndicator()),
        );
      }
      if (snapshot.hasError) {
        return Card(
          child: ListTile(
            leading: const Icon(Icons.cloud_off_outlined),
            title: const Text('No se pudo cargar el resumen.'),
            trailing: IconButton(
              tooltip: 'Reintentar',
              onPressed: onRetry,
              icon: const Icon(Icons.refresh_outlined),
            ),
          ),
        );
      }

      final data = snapshot.data ?? const <String, dynamic>{};
      final rows = data['items'] is List ? data['items'] as List : const [];
      final today = data['today'] is Map
          ? Map<String, dynamic>.from(data['today'] as Map)
          : const <String, dynamic>{};
      return Card(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Mi resumen operativo',
                style: Theme.of(context).textTheme.titleMedium?.copyWith(
                  fontWeight: FontWeight.w800,
                ),
              ),
              const SizedBox(height: 4),
              Text('Hoy: ${_minutes(today['worked_minutes'])} trabajadas.'),
              const SizedBox(height: 12),
              if (rows.isEmpty)
                const Text('Todavía no hay cierres diarios disponibles.')
              else
                for (final row in rows.whereType<Map>().take(7))
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Row(
                      children: [
                        const Icon(Icons.calendar_today_outlined, size: 17),
                        const SizedBox(width: 8),
                        Expanded(child: Text('${row['work_date'] ?? ''}')),
                        Text(
                          _minutes(row['worked_minutes']),
                          style: const TextStyle(fontWeight: FontWeight.w700),
                        ),
                      ],
                    ),
                  ),
            ],
          ),
        ),
      );
    },
  );
}

class _AbsenceSheet extends StatefulWidget {
  const _AbsenceSheet();
  @override
  State<_AbsenceSheet> createState() => _AbsenceSheetState();
}

class _AbsenceSheetState extends State<_AbsenceSheet> {
  String _type = 'ausencia';
  DateTime? _start;
  DateTime? _end;
  final _notes = TextEditingController();

  @override
  void initState() {
    super.initState();
    final today = DateUtils.dateOnly(DateTime.now());
    _start = today;
    _end = today;
  }

  @override
  void dispose() {
    _notes.dispose();
    super.dispose();
  }

  Future<void> _date(bool start) async {
    final value = await showDatePicker(
      context: context,
      firstDate: DateTime.now().subtract(const Duration(days: 1)),
      lastDate: DateTime.now().add(const Duration(days: 730)),
      initialDate: start
          ? (_start ?? DateTime.now())
          : (_end ?? _start ?? DateTime.now()),
    );
    if (value != null) {
      setState(() {
        if (start) {
          _start = value;
          if (_end == null || _end!.isBefore(value)) {
            _end = value;
          }
        } else {
          _end = value;
          if (_start == null || value.isBefore(_start!)) {
            _start = value;
          }
        }
      });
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
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Solicitar ausencia',
              style: Theme.of(context).textTheme.headlineSmall,
            ),
            const SizedBox(height: 16),
            DropdownButtonFormField(
              value: _type,
              items: const [
                'baja',
                'ausencia',
                'vacaciones',
                'permiso',
              ].map((x) => DropdownMenuItem(value: x, child: Text(x))).toList(),
              onChanged: (v) => setState(() => _type = v ?? 'ausencia'),
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton(
                    onPressed: () => _date(true),
                    child: Text(
                      _start == null
                          ? 'Inicio'
                          : _start!.toIso8601String().substring(0, 10),
                    ),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: OutlinedButton(
                    onPressed: () => _date(false),
                    child: Text(
                      _end == null
                          ? 'Fin'
                          : _end!.toIso8601String().substring(0, 10),
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _notes,
              maxLines: 3,
              decoration: const InputDecoration(labelText: 'Detalle opcional'),
            ),
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              height: 52,
              child: FilledButton(
                onPressed:
                    _start == null || _end == null || _start!.isAfter(_end!)
                    ? null
                    : () => Navigator.pop(context, {
                        'absence_type': _type,
                        'start_date': _start!.toIso8601String().substring(
                          0,
                          10,
                        ),
                        'end_date': _end!.toIso8601String().substring(0, 10),
                        'notes': _notes.text.trim(),
                      }),
                child: const Text('Enviar solicitud'),
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

class _IncidentSheet extends StatefulWidget {
  const _IncidentSheet();

  @override
  State<_IncidentSheet> createState() => _IncidentSheetState();
}

class _IncidentSheetState extends State<_IncidentSheet> {
  String _type = 'missing_entry';
  DateTime _date = DateUtils.dateOnly(DateTime.now());
  final _details = TextEditingController();

  @override
  void dispose() {
    _details.dispose();
    super.dispose();
  }

  Future<void> _selectDate() async {
    final selected = await showDatePicker(
      context: context,
      firstDate: DateTime.now().subtract(const Duration(days: 1461)),
      lastDate: DateTime.now(),
      initialDate: _date,
    );
    if (selected != null) setState(() => _date = selected);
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
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Comunicar incidencia',
              style: Theme.of(context).textTheme.headlineSmall,
            ),
            const SizedBox(height: 8),
            const Text(
              'Esta solicitud no modifica ningún fichaje. La empresa deberá revisarla y dejar trazabilidad de su resolución.',
            ),
            const SizedBox(height: 16),
            DropdownButtonFormField<String>(
              value: _type,
              decoration: const InputDecoration(labelText: 'Tipo de incidencia'),
              items: const [
                DropdownMenuItem(value: 'missing_entry', child: Text('Olvidé registrar la entrada')),
                DropdownMenuItem(value: 'missing_exit', child: Text('Olvidé registrar la salida')),
                DropdownMenuItem(value: 'technical_issue', child: Text('Problema técnico')),
                DropdownMenuItem(value: 'other', child: Text('Otra incidencia')),
              ],
              onChanged: (value) => setState(() => _type = value ?? 'other'),
            ),
            const SizedBox(height: 12),
            OutlinedButton.icon(
              onPressed: _selectDate,
              icon: const Icon(Icons.calendar_today_outlined),
              label: Text(_isoDate(_date)),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _details,
              onChanged: (_) => setState(() {}),
              minLines: 3,
              maxLines: 5,
              maxLength: 1000,
              decoration: const InputDecoration(
                labelText: 'Explica la incidencia',
                hintText: 'Indica qué ocurrió y, si procede, la hora aproximada.',
              ),
            ),
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              height: 52,
              child: FilledButton(
                onPressed: _details.text.trim().isEmpty
                    ? null
                    : () => Navigator.pop(context, {
                        'incident_type': _type,
                        'incident_date': _isoDate(_date),
                        'details': _details.text.trim(),
                      }),
                child: const Text('Enviar para revisión'),
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

List<(String, String, IconData)> _actionsFor(String state) => switch (state) {
  'in' || 'break_end' => [
    ('break_start', 'Iniciar pausa', Icons.pause_circle_outline),
    ('out', 'Registrar salida', Icons.logout),
  ],
  'break_start' => [('break_end', 'Terminar pausa', Icons.play_circle_outline)],
  _ => [('in', 'Registrar entrada', Icons.login)],
};
String _stateLabel(String state) => switch (state) {
  'in' => 'Jornada en curso',
  'break_start' => 'En pausa',
  'break_end' => 'Jornada reanudada',
  _ => 'Sin jornada activa',
};
String _clockLabel(String type) => switch (type) {
  'in' => 'Entrada',
  'out' => 'Salida',
  'break_start' => 'Inicio de pausa',
  'break_end' => 'Fin de pausa',
  _ => type,
};
String _incidentLabel(String type) => switch (type) {
  'missing_entry' => 'Entrada no registrada',
  'missing_exit' => 'Salida no registrada',
  'technical_issue' => 'Problema técnico',
  _ => 'Incidencia',
};

String _fichadorStatusLabel(String value) => switch (value.trim().toLowerCase()) {
  'pending' || 'pendiente' => 'Pendiente',
  'approved' || 'aprobada' || 'aprobado' => 'Aprobada',
  'rejected' || 'rechazada' || 'rechazado' => 'Rechazada',
  'reported' || 'comunicada' => 'Comunicada',
  'assigned' => 'Asignado',
  _ => _fichadorLabel(value),
};

String _fichadorLabel(String value) => value
    .trim()
    .replaceAll('_', ' ')
    .split(RegExp(r'\s+'))
    .where((word) => word.isNotEmpty)
    .map((word) => '${word[0].toUpperCase()}${word.substring(1).toLowerCase()}')
    .join(' ');
String _minutes(dynamic value) {
  final minutes = int.tryParse('${value ?? 0}') ?? 0;
  return '${minutes ~/ 60} h ${minutes % 60} min';
}

String _isoDate(DateTime value) =>
    '${value.year.toString().padLeft(4, '0')}-${value.month.toString().padLeft(2, '0')}-${value.day.toString().padLeft(2, '0')}';
