<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_agentes.exportar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/** AGENTES · ranking mensual en PDF para reuniones. */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_agentes.php';

cs_require('exportar');
$period = (string)($_POST['periodo'] ?? $_GET['periodo'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $period)) $period = date('Y-m');

$ranking = cs_age_ranking($pdo, $period);
$header = ['Posición', 'Agente', 'Pólizas nuevas', 'Prima generada', 'Renovaciones %', 'Comisión ganada', 'Objetivo', '% objetivo'];
$rows = [];
foreach ($ranking as $i => $r) {
    $target = (float)($r['monthly_target'] ?? 0);
    $rows[] = [
        $i + 1, $r['name'], (int)$r['npol_new'],
        number_format($r['premium_new'], 2, ',', '.') . ' €',
        $r['renewal_rate'] !== null ? number_format($r['renewal_rate'], 0) . ' %' : '—',
        number_format($r['commission'], 2, ',', '.') . ' €',
        $target > 0 ? number_format($target, 2, ',', '.') . ' €' : '—',
        $target > 0 ? min(100, round($r['premium_new'] / $target * 100)) . ' %' : '—',
    ];
}
cs_export_emit('pdf', 'ranking_agentes_' . $period, $header, $rows, [
    'title' => 'Ranking de agentes · ' . date('m/Y', strtotime($period . '-01')),
    'filters' => 'Periodo ' . $period, 'orientation' => 'landscape',
]);
return;
