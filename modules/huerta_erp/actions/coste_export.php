<?php
/** Grupo Huerta · Export del comparativo convenio vs coste real por categoría. */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_costes_mo.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';
require_once __DIR__ . '/../includes/export.php';

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');

$cats = $pdo->query("SELECT c.*,
    (SELECT COUNT(*) FROM hue_trabajadores t WHERE t.categoria = c.nombre AND t.estado='activo') AS n_activos
    FROM hue_categorias c ORDER BY c.label")->fetchAll();

$rows = array_map(function ($c) {
    $conv = (float)$c['coste_hora_convenio'];
    $real = $c['coste_hora_real'] !== null ? (float)$c['coste_hora_real'] : null;
    $delta = ($real !== null && $conv > 0) ? round(($real - $conv) / $conv * 100, 1) : null;
    return [
        $c['label'],
        $c['nombre'],
        (int)$c['n_activos'],
        $conv > 0 ? number_format($conv, 2, ',', '.') . ' €' : '',
        $real !== null ? number_format($real, 2, ',', '.') . ' €' : 'Sin dato',
        $delta !== null ? (($delta > 0 ? '+' : '') . number_format($delta, 1, ',', '.') . '%') : '',
        (string)($c['justificacion_ajuste'] ?? ''),
    ];
}, $cats);

hue_export_emit($fmt, 'coste_hora_categorias', ['Categoría', 'Clave', 'Activos', 'Convenio €/h', 'Real €/h', 'Δ vs convenio', 'Justificación ajuste'], $rows, ['title' => 'Coste/hora real por categoría']);
return;
