<?php
/**
 * PROYECTOS · actions/horas_export.php — Export del timesheet del proyecto:
 * período estándar (día/semana/mes/año/rango/todo, pj_export_period) +
 * filtros de persona y tarea. Columnas fecha/tarea/persona/horas/nota/origen
 * + fila de total. Emite CSV/XLS/PDF-print y hace return (nunca doble body).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.ver'], ['POST', 'GET']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/export.php';
$pdo = $GLOBALS['pdo'];

$pid = (int)($_POST['pid'] ?? $_POST['proyecto_id'] ?? $_GET['id'] ?? 0);
$p   = $pid > 0 ? pj_fetch('pj_proyectos', $pid) : null;
if (!$p) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Proyecto no encontrado.';
    return;
}

[$desde, $hasta, $etiqueta] = pj_export_period(array_merge($_GET, $_POST));
$fmt      = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
$fUser    = (int)($_POST['hpersona'] ?? $_GET['hpersona'] ?? 0);
$fTarea   = (int)($_POST['htarea'] ?? $_GET['htarea'] ?? 0);

$where  = 'h.proyecto_id = ?';
$params = [$pid];
$filtrosTxt = [];
if ($desde !== null) { $where .= ' AND h.fecha >= ?'; $params[] = $desde; }
if ($hasta !== null) { $where .= ' AND h.fecha <= ?'; $params[] = $hasta; }
if ($fUser > 0)  { $where .= ' AND h.user_id = ?';  $params[] = $fUser;  $filtrosTxt[] = 'Persona: ' . (pj_users_options()[$fUser] ?? ('#' . $fUser)); }
if ($fTarea > 0) { $where .= ' AND h.tarea_id = ?'; $params[] = $fTarea; }

$st = $pdo->prepare(
    "SELECT h.fecha, h.horas, h.nota, h.origen, h.user_id, t.titulo AS tarea
       FROM pj_horas h
       LEFT JOIN pj_tareas t ON t.id = h.tarea_id
      WHERE $where
      ORDER BY h.fecha DESC, h.id DESC"
);
$st->execute($params);
if ($fTarea > 0) {
    $t = pj_fetch('pj_tareas', $fTarea);
    $filtrosTxt[] = 'Tarea: ' . ($t ? (string)$t['titulo'] : ('#' . $fTarea));
}

$users = pj_users_options();
$origenes = pj_origenes_horas();
$rows = [];
$total = 0.0;
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $total += (float)$r['horas'];
    $rows[] = [
        pj_date_es((string)$r['fecha']),
        (string)($r['tarea'] ?? 'Sin tarea'),
        $users[(int)$r['user_id']] ?? ('Usuario #' . (int)$r['user_id']),
        str_replace('.', ',', (string)round((float)$r['horas'], 2)),
        (string)($r['nota'] ?? ''),
        $origenes[(string)$r['origen']]['label'] ?? (string)$r['origen'],
    ];
}
$rows[] = ['TOTAL', '', '', str_replace('.', ',', (string)round($total, 2)), '', ''];

pj_export_emit(
    $fmt,
    'horas_proyecto_' . $pid . '_' . date('Ymd'),
    ['Fecha', 'Tarea', 'Persona', 'Horas', 'Nota', 'Origen'],
    $rows,
    [
        'title'   => 'Horas · ' . (string)$p['nombre'] . ' · ' . $etiqueta,
        'filters' => trim($etiqueta . ($filtrosTxt ? ' · ' . implode(' · ', $filtrosTxt) : '')),
        'extra_html' => '<div class="filters"><b>Aviso:</b> registro interno de horas de desarrollo — no se envía al módulo de Facturas.</div>',
    ]
);
return; // body ya emitido
