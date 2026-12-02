<?php
/**
 * PROYECTOS · actions/dash_data.php — KPIs y series del dashboard recalculados
 * para el PERÍODO (pj_export_period) + cliente, como JSON (array return → el
 * router lo emite como JSON en fetch). Complementa el auto-refresh de la vista
 * (que usa el partial #pj-dash-region); este endpoint sirve para consumidores
 * que solo quieran los números. Fechas calculadas en PHP (portabilidad).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_dashboard.ver'], ['GET', 'POST']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/plan.php';
$pdo = $GLOBALS['pdo'];

$src = array_merge($_GET, $_POST);
if (empty($src['period'])) { $src['period'] = 'month'; if (empty($src['month'])) { $src['month'] = date('Y-m'); } }
[$desde, $hasta, $etiqueta] = pj_export_period($src);
$fCliente = (int)($src['cliente'] ?? 0);

$hoy  = date('Y-m-d');
$en30 = (new DateTime('today'))->modify('+30 days')->format('Y-m-d');

$cliSql = ''; $cliParams = [];
if ($fCliente > 0) { $cliSql = ' AND p.client_id = ?'; $cliParams[] = $fCliente; }

$stP = $pdo->prepare("SELECT p.* FROM pj_proyectos p WHERE p.archivado = 0$cliSql");
$stP->execute($cliParams);
$proyectos = $stP->fetchAll(PDO::FETCH_ASSOC);
$activos = array_values(array_filter($proyectos, fn($p) => ($p['fase'] ?? '') !== 'cerrado'));

$sumAv = 0; $horasPresup = 0.0;
foreach ($activos as $p) {
    $sumAv += pj_avance_proyecto($pdo, (int)$p['id']);
    $horasPresup += (float)($p['presupuesto_horas'] ?? 0);
}
$avanceMedio = count($activos) > 0 ? (int)round($sumAv / count($activos)) : 0;

$stH = $pdo->prepare("SELECT COUNT(*) FROM pj_hitos h JOIN pj_proyectos p ON p.id = h.proyecto_id
    WHERE p.archivado = 0$cliSql AND h.estado IN ('pendiente','en_curso') AND h.fecha_objetivo IS NOT NULL
      AND h.fecha_objetivo >= ? AND h.fecha_objetivo <= ?");
$stH->execute(array_merge($cliParams, [$hoy, $en30]));
$hitos30 = (int)$stH->fetchColumn();

$stT = $pdo->prepare("SELECT COUNT(*) FROM pj_tareas t JOIN pj_proyectos p ON p.id = t.proyecto_id
    WHERE p.archivado = 0$cliSql AND t.estado != 'hecho' AND t.fecha_limite IS NOT NULL AND t.fecha_limite < ?");
$stT->execute(array_merge($cliParams, [$hoy]));
$tareasRetrasadas = (int)$stT->fetchColumn();

$stSR = $pdo->prepare("SELECT COUNT(*) FROM pj_tareas t JOIN pj_proyectos p ON p.id = t.proyecto_id
    WHERE p.archivado = 0$cliSql AND t.estado != 'hecho' AND (t.asignado_user_id IS NULL OR t.asignado_user_id = 0)");
$stSR->execute($cliParams);
$sinResponsable = (int)$stSR->fetchColumn();

$stR = $pdo->prepare("SELECT r.nivel FROM pj_riesgos r JOIN pj_proyectos p ON p.id = r.proyecto_id
    WHERE p.archivado = 0$cliSql AND r.estado IN ('abierto','seguimiento')");
$stR->execute($cliParams);
$rAlto = $rMedio = $rBajo = 0;
foreach ($stR->fetchAll(PDO::FETCH_COLUMN) as $niv) {
    $n = (int)$niv;
    if ($n >= 6) { $rAlto++; } elseif ($n >= 3) { $rMedio++; } else { $rBajo++; }
}

$hWhere = 'p.archivado = 0' . $cliSql; $hParams = $cliParams;
if ($desde !== null) { $hWhere .= ' AND h.fecha >= ?'; $hParams[] = $desde; }
if ($hasta !== null) { $hWhere .= ' AND h.fecha <= ?'; $hParams[] = $hasta; }
$stHoras = $pdo->prepare("SELECT COALESCE(SUM(h.horas),0) FROM pj_horas h JOIN pj_proyectos p ON p.id = h.proyecto_id WHERE $hWhere");
$stHoras->execute($hParams);
$horasPeriodo = (float)$stHoras->fetchColumn();

return [
    'ok'       => true,
    'periodo'  => $etiqueta,
    'cliente'  => $fCliente ?: null,
    'kpis'     => [
        'proyectos_activos' => count($activos),
        'avance_medio_pct'  => $avanceMedio,
        'hitos_30d'         => $hitos30,
        'tareas_retrasadas' => $tareasRetrasadas,
        'sin_responsable'   => $sinResponsable,
        'riesgos'           => ['alto' => $rAlto, 'medio' => $rMedio, 'bajo' => $rBajo, 'total' => $rAlto + $rMedio + $rBajo],
        'horas_periodo'     => round($horasPeriodo, 2),
        'horas_presupuestadas' => round($horasPresup, 2),
    ],
];
