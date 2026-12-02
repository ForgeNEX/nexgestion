<?php
/**
 * PROYECTOS · actions/dash_export.php — export del estado GLOBAL de la cartera
 * (una fila por proyecto: cliente, responsable, fase, salud, % avance, hitos
 * próximos 30d, riesgos altos abiertos, horas del período y presupuestadas).
 * Respeta el filtro de cliente y el período (pj_export_period) del dashboard.
 * Emite CSV/XLS/PDF con pj_export_emit y hace return (body ya emitido).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_dashboard.ver'], ['POST', 'GET']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/plan.php';
$pdo = $GLOBALS['pdo'];

$src = array_merge($_GET, $_POST);
$fmt = (string)($src['format'] ?? 'csv');
[$desde, $hasta, $periodo] = pj_export_period($src);
$fCliente = (int)($src['cliente'] ?? 0);

$hoy  = date('Y-m-d');
$en30 = (new DateTime('today'))->modify('+30 days')->format('Y-m-d'); // fechas en PHP: portabilidad

$where = 'p.archivado = 0'; $params = []; $filtrosTxt = [];
if ($fCliente > 0) { $where .= ' AND p.client_id = ?'; $params[] = $fCliente; $filtrosTxt[] = 'Cliente: ' . pj_client_name($fCliente); }
$filtrosTxt[] = $periodo;

$st = $pdo->prepare("SELECT p.* FROM pj_proyectos p WHERE $where ORDER BY (p.fase = 'cerrado'), p.fecha_inicio DESC, p.id DESC");
$st->execute($params);
$proyectos = $st->fetchAll(PDO::FETCH_ASSOC);

$users = pj_users_options();
$rows = [];
$totHoras = 0.0; $totPresup = 0.0;
foreach ($proyectos as $p) {
    $pid = (int)$p['id'];

    // Hitos próximos 30d
    $stH = $pdo->prepare("SELECT COUNT(*) FROM pj_hitos WHERE proyecto_id = ? AND estado IN ('pendiente','en_curso')
        AND fecha_objetivo IS NOT NULL AND fecha_objetivo >= ? AND fecha_objetivo <= ?");
    $stH->execute([$pid, $hoy, $en30]);
    $nHitos = (int)$stH->fetchColumn();

    // Riesgos altos abiertos
    $stR = $pdo->prepare("SELECT COUNT(*) FROM pj_riesgos WHERE proyecto_id = ? AND estado IN ('abierto','seguimiento') AND nivel >= 6");
    $stR->execute([$pid]);
    $nRiesgos = (int)$stR->fetchColumn();

    // Horas del período
    $hWhere = 'proyecto_id = ?'; $hP = [$pid];
    if ($desde !== null) { $hWhere .= ' AND fecha >= ?'; $hP[] = $desde; }
    if ($hasta !== null) { $hWhere .= ' AND fecha <= ?'; $hP[] = $hasta; }
    $stHoras = $pdo->prepare("SELECT COALESCE(SUM(horas),0) FROM pj_horas WHERE $hWhere");
    $stHoras->execute($hP);
    $horas = (float)$stHoras->fetchColumn();
    $presup = (float)($p['presupuesto_horas'] ?? 0);
    $totHoras += $horas; $totPresup += $presup;

    $rows[] = [
        (string)$p['nombre'],
        (string)($p['cliente_nombre'] ?: pj_client_name((int)$p['client_id'])),
        $users[(int)($p['responsable_user_id'] ?? 0)] ?? '—',
        pj_fases()[$p['fase']]['label'] ?? (string)$p['fase'],
        pj_saludes()[$p['salud']]['label'] ?? (string)$p['salud'],
        number_format(pj_avance_proyecto($pdo, $pid), 0, ',', '.') . '%',
        (string)$nHitos,
        (string)$nRiesgos,
        str_replace('.', ',', (string)round($horas, 2)),
        str_replace('.', ',', (string)round($presup, 2)),
    ];
}
$rows[] = ['TOTAL', '', '', '', '', '', '', '',
    str_replace('.', ',', (string)round($totHoras, 2)),
    str_replace('.', ',', (string)round($totPresup, 2))];

pj_export_emit($fmt, 'dashboard_proyectos_' . date('Ymd'),
    ['Proyecto', 'Cliente', 'Responsable', 'Fase', 'Salud', 'Avance', 'Hitos 30d', 'Riesgos altos', 'Horas período', 'Horas presup.'],
    $rows,
    ['title'       => 'Estado global de proyectos · ' . $periodo,
     'filters'     => implode(' · ', $filtrosTxt),
     'orientation' => 'landscape']);
return;
