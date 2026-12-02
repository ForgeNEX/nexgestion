<?php
/** Export XLSX de la conciliación del periodo (GET periodo, operadora_id). */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_conciliacion.ver'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Base de datos no disponible.'];
}
require_once dirname(__DIR__) . '/includes/tec_produccion.php';
require_once dirname(__DIR__) . '/includes/export.php';

$periodo = tec_periodo((string) ($_GET['periodo'] ?? ''));
$op = (int) ($_GET['operadora_id'] ?? 0) ?: null;
$c = tec_prod_conciliacion($pdo, $periodo, $op);
$num = static fn(float $v) => abs($v - round($v)) < 0.0001 ? (int) round($v) : round($v, 2);
$rows = [];
foreach ($c['filas'] as $f) {
    $rows[] = [$f['codigo'], $f['descripcion'], $num($f['op_cantidad']), $num($f['op_extra']), $num($f['op_total']), $num($f['reg_validado']), $num($f['reg_pendiente']),
        $num($f['reg_total']), $num($f['diferencia']), tec_fmt_num($f['pct'], 1) . '%', $f['estado'], tec_money($f['precio_cents']), tec_money($f['op_importe_cents']),
        tec_money($f['reg_importe_cents']), tec_money($f['dif_importe_cents'])];
}
$k = $c['kpis'];
$rows[] = ['TOTAL', '', '', '', $num($k['op_total']), '', '', $num($k['reg_total']), $num($k['diferencia']), '', '', '', tec_money($k['op_importe_cents']), tec_money($k['reg_importe_cents']), tec_money($k['riesgo_cents'] - $k['exceso_cents'])];
$ops = tec_operadoras($pdo, false);
hue_export_emit('xlsx', 'conciliacion_' . $periodo . ($op ? '_' . strtolower((string) ($ops[$op]['codigo'] ?? $op)) : ''),
    ['ID Servicio', 'Descripción', 'Operadora: cantidad', 'Extra fest.', 'Operadora: cant. total', 'Registrado validado', 'Registrado pendiente', 'Registrado total',
        'Diferencia', '%', 'Estado', 'Precio baremo', 'Importe operadora', 'Importe registrado', 'Diferencia €'],
    $rows, ['title' => 'Conciliación ' . $periodo]);
exit;
