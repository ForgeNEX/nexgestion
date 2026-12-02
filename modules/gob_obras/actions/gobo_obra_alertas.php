<?php
/**
 * NEX Obras · gob_obras · Listado bajo demanda de obras cuya fecha fin
 * prevista cae dentro de los próximos N días (N = gob_setting_get
 * ('gob_dias_alerta', 30), el mismo parámetro configurable en Configuración >
 * Parámetros del motor de gob_base). Excluye obras 'terminada'/'entregada'
 * (mismo criterio que el badge "retrasada" del listado y el KPI "Retrasadas").
 * Incluye también las ya vencidas (días restantes negativos) para que el
 * usuario vea de un vistazo TODO lo urgente, no solo lo que aún no ha vencido.
 * GET, no persiste nada. Alimenta el modal de views/proyectos.php.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyectos.ver'], ['GET']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

// El core incluye las acciones en su propio ámbito: $pdo NO se hereda, hay que
// tomarlo del global que deja el guard (mismo patrón que el resto de gobo_*).
$pdo = $GLOBALS['pdo'];

$dias = (int)gob_setting_get('gob_dias_alerta', 30);
if ($dias <= 0) $dias = 30;

$hoy = new DateTimeImmutable('today');
$limite = $hoy->modify('+' . $dias . ' days');

$st = $pdo->prepare("SELECT o.id, o.numero, o.nombre, o.fecha_fin_prevista, o.progreso_pct, o.estado, c.name AS cliente
                       FROM gob_obras o LEFT JOIN clients c ON c.id = o.client_id
                      WHERE o.fecha_fin_prevista IS NOT NULL
                        AND date(o.fecha_fin_prevista) <= ?
                        AND o.estado NOT IN ('terminada', 'entregada')
                      ORDER BY o.fecha_fin_prevista ASC");
$st->execute([$limite->format('Y-m-d')]);

$rows = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $fin = new DateTimeImmutable((string)$r['fecha_fin_prevista']);
    $restantes = (int)$hoy->diff($fin)->format('%r%a');
    $rows[] = [
        'id'          => (int)$r['id'],
        'numero'      => (string)$r['numero'],
        'nombre'      => (string)$r['nombre'],
        'cliente'     => (string)($r['cliente'] ?? '—'),
        'fecha_fin'   => gob_date_es((string)$r['fecha_fin_prevista']),
        'dias'        => $restantes,
        'vencida'     => $restantes < 0,
        'progreso'    => round((float)$r['progreso_pct'], 0),
        'estado'      => (string)$r['estado'],
        'estado_label' => gobo_estados_obra()[$r['estado']]['label'] ?? $r['estado'],
        'url'         => gob_admin_url('router.php?view=gobo_proyecto_detalle&id=' . (int)$r['id']),
    ];
}

return ['ok' => true, 'dias' => $dias, 'rows' => $rows];
