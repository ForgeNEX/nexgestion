<?php
/**
 * Huerta ERP · mount calendar.providers — proyecta en el calendario global del CRM, SOLO en el
 * rango month_start/month_end: bloqueos de furgonetas (taller/ITV/revisión/avería…),
 * vencimientos de ITV/seguro/revisión y, si existe tec_reformas_citas_calendario()
 * (includes/tec_reformas.php), las citas de reformas. Identidad estable huerta_erp:<tipo>:<id>.
 */

/** @var array<string,mixed> $calendar_provider_context */
$calendar_provider_events = $calendar_provider_events ?? [];

$hueCalPdo = $calendar_provider_context['pdo'] ?? ($GLOBALS['pdo'] ?? null);
$hueCalIni = $calendar_provider_context['month_start'] ?? null;
$hueCalFin = $calendar_provider_context['month_end'] ?? null;
if (!$hueCalPdo instanceof PDO || !$hueCalIni instanceof DateTimeInterface || !$hueCalFin instanceof DateTimeInterface) {
    return;
}

try {
    require_once __DIR__ . '/../includes/tec_vehiculos.php';
    if (!tec_schema_ready($hueCalPdo)) {
        return;
    }
    $hueCalDesde = $hueCalIni->format('Y-m-d');
    $hueCalHasta = $hueCalFin->format('Y-m-d');
    $hueCalTz = tec_tz();
    $hueCalPush = static function (array $e) use (&$calendar_provider_events, $hueCalTz): void {
        $allDay = !empty($e['allDay']);
        $ini = new DateTimeImmutable(str_replace('T', ' ', (string) $e['start']) . (strlen((string) $e['start']) === 10 ? ' 00:00:00' : ''), $hueCalTz);
        $finTxt = (string) ($e['end'] ?? '');
        $fin = $finTxt !== '' ? new DateTimeImmutable(str_replace('T', ' ', $finTxt) . (strlen($finTxt) === 10 ? ' 23:59:59' : ''), $hueCalTz) : ($allDay ? $ini->setTime(23, 59, 59) : $ini->modify('+1 hour'));
        $calendar_provider_events[] = [
            'id' => 'huerta_erp:' . (string) $e['id'],
            'type' => 'event',
            'source' => 'huerta_erp',
            'title' => (string) $e['title'],
            'start' => $ini->format('Y-m-d H:i:s'),
            'end' => $fin->format('Y-m-d H:i:s'),
            'start_at' => $ini,
            'end_at' => $fin,
            'allDay' => $allDay,
            'color' => (string) $e['color'],
            'icon' => (string) $e['icon'],
            'href' => (string) $e['url'],
            'url' => (string) $e['url'],
            'meta' => (array) ($e['meta'] ?? []) + ['module' => 'huerta_erp'],
            'extendedProps' => (array) ($e['meta'] ?? []) + ['module' => 'huerta_erp'],
        ];
    };

    foreach (tec_veh_eventos($hueCalPdo, $hueCalDesde, $hueCalHasta, ['todas_asignaciones' => false]) as $ev) {
        $tipo = (string) ($ev['extendedProps']['tipo'] ?? '');
        if ($tipo === 'asignacion') {
            continue; // las asignaciones son operativa interna: se ven en Vehículos → Calendario
        }
        $esBloqueo = $tipo === 'bloqueo';
        $hueCalPush([
            'id' => (string) $ev['id'],
            'title' => ($esBloqueo ? 'Furgoneta · ' : 'Vencimiento · ') . (string) $ev['title'],
            'start' => (string) $ev['start'],
            'end' => (string) ($ev['end'] ?? ''),
            'allDay' => !empty($ev['allDay']),
            'color' => $esBloqueo ? ((string) $ev['color'] === '#dc2626' ? 'rose' : 'amber') : 'violet',
            'icon' => $esBloqueo ? 'fa-truck' : 'fa-calendar-exclamation',
            'url' => (string) ($ev['extendedProps']['url'] ?? 'router.php?view=tec_vehiculos'),
            'meta' => ['kind' => $tipo, 'vehiculo' => (string) ($ev['extendedProps']['vehiculo'] ?? ''), 'motivo' => (string) ($ev['extendedProps']['motivo'] ?? '')],
        ]);
    }

    // Citas de reformas (las aporta el área de reformas si su helper existe).
    if (!function_exists('tec_reformas_citas_calendario') && is_file(__DIR__ . '/../includes/tec_reformas.php')) {
        require_once __DIR__ . '/../includes/tec_reformas.php';
    }
    if (function_exists('tec_reformas_citas_calendario')) {
        foreach ((array) tec_reformas_citas_calendario($hueCalPdo, $hueCalDesde, $hueCalHasta) as $i => $c) {
            if (!is_array($c)) {
                continue;
            }
            $ini = $c['start_at'] ?? ($c['start'] ?? ($c['cita_at'] ?? null));
            if ($ini instanceof DateTimeInterface) {
                $ini = $ini->format('Y-m-d H:i:s');
            }
            if (!is_string($ini) || $ini === '') {
                continue;
            }
            $fin = $c['end_at'] ?? ($c['end'] ?? '');
            if ($fin instanceof DateTimeInterface) {
                $fin = $fin->format('Y-m-d H:i:s');
            }
            $hueCalPush([
                'id' => 'cita:' . (string) ($c['orden_id'] ?? ($c['id'] ?? $i)),
                'title' => (string) ($c['title'] ?? ($c['titulo'] ?? 'Cita de reformas')),
                'start' => $ini,
                'end' => is_string($fin) ? $fin : '',
                'allDay' => !empty($c['allDay']),
                'color' => in_array((string) ($c['color'] ?? ''), ['amber', 'rose', 'violet', 'teal', 'indigo', 'emerald', 'sky', 'blue', 'slate'], true) ? (string) $c['color'] : 'sky',
                'icon' => (string) ($c['icon'] ?? 'fa-screwdriver-wrench'),
                'url' => (string) ($c['href'] ?? ($c['url'] ?? 'router.php?view=tec_reformas')),
                'meta' => (array) ($c['meta'] ?? ($c['extendedProps'] ?? [])) + ['kind' => 'cita_reformas'],
            ]);
        }
    }
} catch (Throwable $e) {
    error_log('[huerta_erp] calendar_provider: ' . $e->getMessage());
}
