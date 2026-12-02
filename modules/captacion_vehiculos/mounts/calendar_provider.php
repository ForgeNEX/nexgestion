<?php
/**
 * CAPTACIÓN · mount calendar.providers — proyección al calendario del core.
 *
 * Proyecta (no almacena):
 *   1) citas concertadas con el propietario         → kind 'appointment'
 *   2) fin de compromiso de depósito de venta       → kind 'deadline'
 *   3) próxima acción de cada captación viva        → kind 'proxima_accion'
 *   4) seguimientos programados pendientes          → kind 'seguimiento'
 *      (los que ya pasaron de fecha)                → kind 'seguimiento_vencido'
 *
 * Se acota SIEMPRE al rango que pide el core en $calendar_provider_context
 * (month_start / month_end): nada de cargar el histórico completo ni filtrar en
 * el navegador. Si el core no manda rango, ventana por defecto −30 / +90 días.
 *
 * Cada bloque va en su propio try/catch: si una consulta falla (instalación
 * antigua sin cv_seguimientos, columna que no existe…) se devuelve el resto y
 * NUNCA se rompe el calendario del core.
 */
require_once __DIR__ . '/../includes/dominio.php';

$cvCtx = $calendar_provider_context ?? [];

// ── Rango efectivo (fechas Y-m-d) ─────────────────────────────────────────────
$cvDesde = substr(trim((string)($cvCtx['month_start'] ?? '')), 0, 10);
$cvHasta = substr(trim((string)($cvCtx['month_end']   ?? '')), 0, 10);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $cvDesde) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $cvHasta) || $cvHasta < $cvDesde) {
    try {
        $cvHoy   = new DateTimeImmutable(cv_today(), cv_tz());
        $cvDesde = $cvHoy->modify('-30 days')->format('Y-m-d');
        $cvHasta = $cvHoy->modify('+90 days')->format('Y-m-d');
    } catch (Throwable $e) {
        $cvDesde = date('Y-m-d', time() - 30 * 86400);
        $cvHasta = date('Y-m-d', time() + 90 * 86400);
    }
}
$cvDesdeDT = $cvDesde . ' 00:00:00';   // para columnas DATETIME (cv_seguimientos)
$cvHastaDT = $cvHasta . ' 23:59:59';
$cvHoyYmd  = cv_today();

// Estados que se consideran cerrados: no tienen «próxima acción» que atender.
$cvCerrados = ['comprada', 'rechazada', 'archivada', 'liberada'];

// owner_user_id tolerante a NULL (desde 1.5.2 una captación puede no tener comercial).
$cvOwner = static function ($v) {
    return ($v === null || $v === '' || (int)$v <= 0) ? null : (int)$v;
};
$cvClient = static function ($v) {
    return ($v === null || $v === '') ? null : (int)$v;
};

$cvEventos = [];
$pdo = $GLOBALS['pdo'] ?? null;

// ── 1) Citas concertadas: la fecha de la próxima acción es la de la visita ────
try {
    $st = $pdo->prepare("SELECT * FROM cv_captaciones
                         WHERE deleted_at IS NULL AND archivado_en IS NULL
                           AND estado = 'cita'
                           AND proxima_accion_fecha IS NOT NULL
                           AND proxima_accion_fecha >= ? AND proxima_accion_fecha <= ?");
    $st->execute([$cvDesde, $cvHasta]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
        $lugar = trim(implode(', ', array_filter([
            (string)($c['direccion'] ?? ''), (string)($c['poblacion'] ?? ''), (string)($c['provincia'] ?? ''),
        ])));
        $cvEventos[] = [
            'id'      => 'captacion_vehiculos:cita:' . (int)$c['id'],
            'title'   => 'Cita · ' . cv_captacion_label($c),
            'start'   => substr((string)$c['proxima_accion_fecha'], 0, 10) . ' 10:00:00',
            'end'     => substr((string)$c['proxima_accion_fecha'], 0, 10) . ' 11:00:00',
            'allDay'  => false,
            'type'    => 'event',
            'source'  => 'captacion_vehiculos',
            'url'     => cv_url_externa('router.php?view=capt_ficha&id=' . (int)$c['id']),
            'extendedProps' => [
                'client_id'     => $cvClient($c['cliente_id'] ?? null),
                'prospect_id'   => null,
                'owner_user_id' => $cvOwner($c['comercial_id'] ?? null),
                'kind'          => 'appointment',
                'summary'       => trim('Visita para valorar el vehículo. ' . ($lugar !== '' ? 'Lugar: ' . $lugar . '. ' : '')
                                 . ($c['prop_nombre'] ? 'Propietario: ' . (string)$c['prop_nombre'] . '. ' : '')
                                 . ($c['ubicacion_url'] ? 'Mapa: ' . (string)$c['ubicacion_url'] : '')),
            ],
        ];
    }
} catch (Throwable $e) { /* bloque caído: seguimos con el resto */ }

// ── 2) Vencimientos del compromiso de depósito de venta ───────────────────────
try {
    $st = $pdo->prepare("SELECT * FROM cv_captaciones
                         WHERE deleted_at IS NULL AND archivado_en IS NULL
                           AND tipo_adquisicion = 'deposito_venta'
                           AND compromiso_fin IS NOT NULL
                           AND compromiso_fin >= ? AND compromiso_fin <= ?");
    $st->execute([$cvDesde, $cvHasta]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
        $cvEventos[] = [
            'id'      => 'captacion_vehiculos:compromiso:' . (int)$c['id'],
            'title'   => 'Fin de compromiso · ' . cv_captacion_label($c),
            'start'   => substr((string)$c['compromiso_fin'], 0, 10),
            'end'     => substr((string)$c['compromiso_fin'], 0, 10),
            'allDay'  => true,
            'type'    => 'event',
            'source'  => 'captacion_vehiculos',
            'url'     => cv_url_externa('router.php?view=capt_ficha&id=' . (int)$c['id'] . '&tab=compromiso'),
            'extendedProps' => [
                'client_id'     => $cvClient($c['cliente_id'] ?? null),
                'prospect_id'   => null,
                'owner_user_id' => $cvOwner($c['comercial_id'] ?? null),
                'kind'          => 'deadline',
                'summary'       => 'Vence el compromiso de venta. Importe garantizado al propietario: '
                                 . cv_money($c['importe_garantizado']) . '.',
            ],
        ];
    }
} catch (Throwable $e) { /* bloque caído: seguimos con el resto */ }

// ── 3) Próxima acción de las captaciones vivas ───────────────────────────────
// Se excluye 'cita' porque ese mismo dato ya se proyecta arriba como cita.
try {
    $ph  = implode(',', array_fill(0, count($cvCerrados), '?'));
    $sql = "SELECT * FROM cv_captaciones
             WHERE deleted_at IS NULL AND archivado_en IS NULL
               AND estado <> 'cita'
               AND estado NOT IN ($ph)
               AND proxima_accion_fecha IS NOT NULL
               AND proxima_accion_fecha >= ? AND proxima_accion_fecha <= ?
             ORDER BY proxima_accion_fecha, id";
    $st = $pdo->prepare($sql);
    $st->execute(array_merge($cvCerrados, [$cvDesde, $cvHasta]));
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
        $dia    = substr((string)$c['proxima_accion_fecha'], 0, 10);
        $accion = trim((string)($c['proxima_accion'] ?? ''));
        if ($accion === '') $accion = 'Próxima acción';
        $vencida = $dia < $cvHoyYmd;
        $prop    = trim((string)($c['prop_nombre'] ?? ''));
        $cvEventos[] = [
            'id'      => 'captacion_vehiculos:accion:' . (int)$c['id'],
            'title'   => ($vencida ? '⚠ ' : '') . $accion . ' · ' . cv_captacion_label($c),
            'start'   => $dia,
            'end'     => $dia,
            'allDay'  => true,
            'type'    => 'event',
            'source'  => 'captacion_vehiculos',
            'url'     => cv_url_externa('router.php?view=capt_ficha&id=' . (int)$c['id']),
            'extendedProps' => [
                'client_id'     => $cvClient($c['cliente_id'] ?? null),
                'prospect_id'   => null,
                'owner_user_id' => $cvOwner($c['comercial_id'] ?? null),
                'kind'          => $vencida ? 'proxima_accion_vencida' : 'proxima_accion',
                'summary'       => trim('Próxima acción prevista para el ' . cv_date_es($dia) . ': ' . $accion . '. '
                                 . 'Estado: ' . cv_opt_label('estado', (string)($c['estado'] ?? '')) . '. '
                                 . ($prop !== '' ? 'Propietario: ' . $prop . '. ' : '')
                                 . ($c['prop_tel1'] ? 'Teléfono: ' . (string)$c['prop_tel1'] . '.' : '')),
            ],
        ];
    }
} catch (Throwable $e) { /* instalación sin esas columnas: seguimos */ }

// ── 4) Seguimientos programados pendientes (tabla cv_seguimientos, ≥ 1.5.0) ──
// Se proyectan aunque la captación esté cerrada (el seguimiento sigue pendiente
// y hay que atenderlo o cancelarlo); solo se excluyen borradas y archivadas.
try {
    $st = $pdo->prepare("SELECT s.id AS seg_id, s.fecha_prevista, s.motivo, s.prioridad, s.creado_por,
                                c.id AS capt_id, c.marca, c.modelo, c.matricula, c.estado AS capt_estado,
                                c.prop_nombre, c.prop_tel1, c.comercial_id, c.cliente_id
                           FROM cv_seguimientos s
                           JOIN cv_captaciones c ON c.id = s.captacion_id
                          WHERE s.estado = 'pendiente'
                            AND c.deleted_at IS NULL AND c.archivado_en IS NULL
                            AND c.estado <> 'archivada'
                            AND s.fecha_prevista IS NOT NULL
                            AND s.fecha_prevista >= ? AND s.fecha_prevista <= ?
                          ORDER BY s.fecha_prevista, s.id");
    $st->execute([$cvDesdeDT, $cvHastaDT]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $s) {
        $fecha = (string)$s['fecha_prevista'];
        $dia   = substr($fecha, 0, 10);
        $hora  = substr($fecha, 11, 8);
        if ($hora === '' || $hora === '00:00:00') { $hora = null; }
        $vencido  = $dia < $cvHoyYmd;
        $motivo   = trim((string)($s['motivo'] ?? ''));
        if ($motivo === '') $motivo = 'Seguimiento';
        $label    = cv_captacion_label([
            'id' => $s['capt_id'], 'marca' => $s['marca'], 'modelo' => $s['modelo'], 'matricula' => $s['matricula'],
        ]);
        $prioLbl  = cv_opt_label('prioridad', (string)($s['prioridad'] ?? ''), 'Media');
        $prefijo  = $vencido ? 'Seguimiento VENCIDO · ' : 'Seguimiento · ';
        $cvEventos[] = [
            'id'      => 'captacion_vehiculos:seguimiento:' . (int)$s['seg_id'],
            'title'   => $prefijo . $motivo . ' · ' . $label,
            'start'   => $hora === null ? $dia : $dia . ' ' . $hora,
            'end'     => $hora === null ? $dia : date('Y-m-d H:i:s', (int)strtotime($dia . ' ' . $hora) + 1800),
            'allDay'  => $hora === null,
            'type'    => 'event',
            'source'  => 'captacion_vehiculos',
            'url'     => cv_url_externa('router.php?view=capt_ficha&id=' . (int)$s['capt_id']),
            'extendedProps' => [
                'client_id'     => $cvClient($s['cliente_id'] ?? null),
                'prospect_id'   => null,
                'owner_user_id' => $cvOwner($s['comercial_id'] ?? null),
                'kind'          => $vencido ? 'seguimiento_vencido' : 'seguimiento',
                'summary'       => trim(($vencido ? 'Seguimiento VENCIDO (previsto el ' : 'Seguimiento previsto (')
                                 . cv_date_es($dia) . ($hora !== null ? ' a las ' . substr($hora, 0, 5) : '') . '). '
                                 . 'Motivo: ' . $motivo . '. Prioridad: ' . $prioLbl . '. '
                                 . 'Estado de la captación: ' . cv_opt_label('estado', (string)($s['capt_estado'] ?? '')) . '. '
                                 . ($s['prop_nombre'] ? 'Propietario: ' . (string)$s['prop_nombre'] . '. ' : '')
                                 . ($s['prop_tel1'] ? 'Teléfono: ' . (string)$s['prop_tel1'] . '.' : '')),
            ],
        ];
    }
} catch (Throwable $e) { /* instalación anterior a 1.5.0 sin cv_seguimientos: seguimos */ }

return $cvEventos;
