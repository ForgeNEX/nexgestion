<?php
/**
 * RRHH · mount calendar.providers — proyecta en el calendario del CRM SOLO los
 * eventos del módulo que intersectan el rango pedido (month_start / month_end):
 * ausencias aprobadas, vencimientos de contrato, fin de periodo de prueba y
 * cumpleaños. Identidad estable recursos_humanos:<tipo>:<id>.
 */

/** @var array<string,mixed> $calendar_provider_context */
$calendar_provider_events = $calendar_provider_events ?? [];

$rhPdo   = $calendar_provider_context['pdo'] ?? ($GLOBALS['pdo'] ?? null);
$rhStart = $calendar_provider_context['month_start'] ?? null;
$rhEnd   = $calendar_provider_context['month_end'] ?? null;

if (!$rhPdo instanceof PDO || !$rhStart instanceof DateTimeImmutable || !$rhEnd instanceof DateTimeImmutable) {
    return;
}

$rhDesde = $rhStart->format('Y-m-d');
$rhHasta = $rhEnd->format('Y-m-d');

$rhPush = static function (string $kind, string $id, string $title, string $date, string $color, string $icon, string $url, array $meta) use (&$calendar_provider_events): void {
    $calendar_provider_events[] = [
        'id'       => 'recursos_humanos:' . $kind . ':' . $id,
        'type'     => 'event',
        'source'   => 'recursos_humanos',
        'title'    => $title,
        'start'    => $date . ' 09:00:00',
        'end'      => $date . ' 10:00:00',
        'start_at' => new DateTimeImmutable($date . ' 09:00:00'),
        'end_at'   => new DateTimeImmutable($date . ' 10:00:00'),
        'allDay'   => true,
        'color'    => $color,
        'icon'     => $icon,
        'href'     => $url,
        'url'      => $url,
        'meta'     => $meta + ['module' => 'recursos_humanos', 'kind' => $kind],
        'extendedProps' => $meta + ['module' => 'recursos_humanos', 'kind' => $kind],
    ];
};

try {
    // Ausencias aprobadas que intersectan el rango (una barra por ausencia).
    $st = $rhPdo->prepare("SELECT a.id, a.tipo, a.fecha_inicio, a.fecha_fin, a.empleado_id, e.nombre, e.user_id
                           FROM rrhh_ausencias a JOIN rrhh_empleados e ON e.id = a.empleado_id
                           WHERE a.estado = 'aprobada' AND a.fecha_inicio <= ? AND a.fecha_fin >= ?");
    $st->execute([$rhHasta, $rhDesde]);
    $tipoLbl = ['vacaciones' => 'Vacaciones', 'baja_medica' => 'Baja médica', 'permiso' => 'Permiso', 'asuntos_propios' => 'Asuntos propios', 'otro' => 'Ausencia'];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $calendar_provider_events[] = [
            'id'     => 'recursos_humanos:ausencia:' . (int)$r['id'],
            'type'   => 'event', 'source' => 'recursos_humanos',
            'title'  => ($tipoLbl[$r['tipo']] ?? 'Ausencia') . ': ' . $r['nombre'],
            'start'  => (string)$r['fecha_inicio'] . ' 00:00:00',
            'end'    => (string)$r['fecha_fin'] . ' 23:59:59',
            'start_at' => new DateTimeImmutable((string)$r['fecha_inicio'] . ' 00:00:00'),
            'end_at'   => new DateTimeImmutable((string)$r['fecha_fin'] . ' 23:59:59'),
            'allDay' => true,
            'color'  => $r['tipo'] === 'baja_medica' ? 'rose' : ($r['tipo'] === 'vacaciones' ? 'emerald' : 'amber'),
            'icon'   => 'fa-umbrella-beach',
            'href'   => 'router.php?view=rrhh_empleado_detalle&id=' . (int)$r['empleado_id'] . '&tab=ausencias',
            'url'    => 'router.php?view=rrhh_empleado_detalle&id=' . (int)$r['empleado_id'] . '&tab=ausencias',
            'meta'   => ['module' => 'recursos_humanos', 'kind' => 'ausencia', 'empleado_id' => (int)$r['empleado_id'], 'owner_user_id' => (int)($r['user_id'] ?? 0)],
            'extendedProps' => ['module' => 'recursos_humanos', 'kind' => 'ausencia', 'empleado_id' => (int)$r['empleado_id']],
        ];
    }

    // Vencimientos de contrato dentro del rango.
    $st = $rhPdo->prepare("SELECT id, nombre, fecha_fin_contrato FROM rrhh_empleados
                           WHERE estado = 'activo' AND fecha_fin_contrato IS NOT NULL AND fecha_fin_contrato != '' AND fecha_fin_contrato BETWEEN ? AND ?");
    $st->execute([$rhDesde, $rhHasta]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rhPush('contrato', (string)$r['id'], 'Vence contrato: ' . $r['nombre'], (string)$r['fecha_fin_contrato'], 'orange', 'fa-file-contract',
            'router.php?view=rrhh_empleado_detalle&id=' . (int)$r['id'] . '&tab=datos', ['empleado_id' => (int)$r['id']]);
    }

    // Fin de periodo de prueba dentro del rango.
    $st = $rhPdo->prepare("SELECT id, nombre, fecha_fin_prueba FROM rrhh_empleados
                           WHERE estado = 'activo' AND fecha_fin_prueba IS NOT NULL AND fecha_fin_prueba != '' AND fecha_fin_prueba BETWEEN ? AND ?");
    $st->execute([$rhDesde, $rhHasta]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rhPush('prueba', (string)$r['id'], 'Fin de prueba: ' . $r['nombre'], (string)$r['fecha_fin_prueba'], 'indigo', 'fa-user-clock',
            'router.php?view=rrhh_empleado_detalle&id=' . (int)$r['id'] . '&tab=datos', ['empleado_id' => (int)$r['id']]);
    }

    // Cumpleaños del rango (mismo año del month_start).
    $anio = $rhStart->format('Y');
    $st = $rhPdo->query("SELECT id, nombre, fecha_nacimiento FROM rrhh_empleados WHERE estado = 'activo' AND fecha_nacimiento IS NOT NULL AND fecha_nacimiento != ''");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $md = substr((string)$r['fecha_nacimiento'], 5); // MM-DD
        $fecha = $anio . '-' . $md;
        if ($fecha >= $rhDesde && $fecha <= $rhHasta) {
            $rhPush('cumple', (string)$r['id'], '🎂 Cumpleaños: ' . $r['nombre'], $fecha, 'pink', 'fa-cake-candles',
                'router.php?view=rrhh_empleado_detalle&id=' . (int)$r['id'], ['empleado_id' => (int)$r['id']]);
        }
    }
} catch (Throwable $e) {
    // Módulo sin instalar: no aporta eventos.
}
