<?php
/**
 * Proyectos · mount calendar.providers — proyecta en el calendario del CRM
 * SOLO los eventos del módulo que intersectan el rango pedido (month_start /
 * month_end): hitos y entregas, revisiones de estado y fechas límite de tareas
 * no completadas. Identidad estable proyectos:<tipo>:<id>.
 */

/** @var array<string,mixed> $calendar_provider_context */
$calendar_provider_events = $calendar_provider_events ?? [];

$pjPdo   = $calendar_provider_context['pdo'] ?? ($GLOBALS['pdo'] ?? null);
$pjStart = $calendar_provider_context['month_start'] ?? null;
$pjEnd   = $calendar_provider_context['month_end'] ?? null;

if (!$pjPdo instanceof PDO || !$pjStart instanceof DateTimeImmutable || !$pjEnd instanceof DateTimeImmutable) {
    return;
}

$pjDesde = $pjStart->format('Y-m-d');
$pjHasta = $pjEnd->format('Y-m-d');

$pjPush = static function (string $kind, int $id, string $title, string $date, string $color, string $icon, string $url, array $meta) use (&$calendar_provider_events): void {
    $calendar_provider_events[] = [
        'id'       => 'proyectos:' . $kind . ':' . $id,
        'type'     => 'event',
        'source'   => 'proyectos',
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
        'meta'     => $meta + ['module' => 'proyectos', 'kind' => $kind],
        'extendedProps' => $meta + ['module' => 'proyectos', 'kind' => $kind],
    ];
};

try {
    // Hitos y entregas pendientes o en curso dentro del rango.
    $st = $pjPdo->prepare("SELECT h.id, h.nombre, h.tipo, h.fecha_objetivo, h.proyecto_id, p.nombre AS proyecto, p.client_id, p.responsable_user_id
                           FROM pj_hitos h JOIN pj_proyectos p ON p.id = h.proyecto_id
                           WHERE p.archivado = 0 AND h.fecha_objetivo BETWEEN ? AND ?");
    $st->execute([$pjDesde, $pjHasta]);
    foreach ($st->fetchAll() as $pjH) {
        $pjPush('hito', (int)$pjH['id'],
            ($pjH['tipo'] === 'entrega' ? 'Entrega: ' : 'Hito: ') . $pjH['nombre'] . ' · ' . $pjH['proyecto'],
            (string)$pjH['fecha_objetivo'], 'amber', 'fa-flag',
            'router.php?view=proyectos_detalle&id=' . (int)$pjH['proyecto_id'] . '&tab=entregas',
            ['client_id' => (int)$pjH['client_id'], 'owner_user_id' => (int)$pjH['responsable_user_id'], 'proyecto_id' => (int)$pjH['proyecto_id']]);
    }

    // Revisiones de estado programadas dentro del rango.
    $st = $pjPdo->prepare("SELECT r.id, r.fecha, r.proyecto_id, r.responsable_user_id, p.nombre AS proyecto, p.client_id
                           FROM pj_revisiones r JOIN pj_proyectos p ON p.id = r.proyecto_id
                           WHERE p.archivado = 0 AND r.estado = 'programada' AND r.fecha BETWEEN ? AND ?");
    $st->execute([$pjDesde, $pjHasta]);
    foreach ($st->fetchAll() as $pjR) {
        $pjPush('revision', (int)$pjR['id'],
            'Revisión de estado · ' . $pjR['proyecto'],
            (string)$pjR['fecha'], 'indigo', 'fa-clipboard-check',
            'router.php?view=proyectos_detalle&id=' . (int)$pjR['proyecto_id'] . '&tab=revisiones',
            ['client_id' => (int)$pjR['client_id'], 'owner_user_id' => (int)$pjR['responsable_user_id'], 'proyecto_id' => (int)$pjR['proyecto_id']]);
    }

    // Fechas límite de tareas no completadas dentro del rango.
    $st = $pjPdo->prepare("SELECT t.id, t.titulo, t.fecha_limite, t.asignado_user_id, t.proyecto_id, p.nombre AS proyecto, p.client_id
                           FROM pj_tareas t JOIN pj_proyectos p ON p.id = t.proyecto_id
                           WHERE p.archivado = 0 AND t.estado != 'hecho' AND t.fecha_limite BETWEEN ? AND ?");
    $st->execute([$pjDesde, $pjHasta]);
    foreach ($st->fetchAll() as $pjT) {
        $pjPush('tarea', (int)$pjT['id'],
            'Límite: ' . $pjT['titulo'] . ' · ' . $pjT['proyecto'],
            (string)$pjT['fecha_limite'], 'rose', 'fa-alarm-clock',
            'router.php?view=proyectos_cronograma&pid=' . (int)$pjT['proyecto_id'] . '&modo=lista',
            ['client_id' => (int)$pjT['client_id'], 'owner_user_id' => (int)$pjT['asignado_user_id'], 'proyecto_id' => (int)$pjT['proyecto_id']]);
    }
} catch (Throwable $e) {
    // Módulo sin instalar: no aporta eventos.
}
