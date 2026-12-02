<?php
/** comp_export · Export de la comparativa de proveedores de un material con el
 *  score visible: 60% precio normalizado + 20% puntualidad + 20% calidad. */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_comparador.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';
require_once __DIR__ . '/../includes/export.php';

$fmt   = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
$matId = (int)($_POST['mat'] ?? $_GET['mat'] ?? 0);
$mat   = $matId > 0 ? hue_fetch('hue_materiales', $matId) : null;

if (!$mat) {
    hue_export_emit($fmt, 'comparador', ['Aviso'], [['Material no encontrado: elige un material en el comparador.']], ['title' => 'Comparador de precios']);
    return;
}

$st = $pdo->prepare("SELECT t.*, p.nombre AS proveedor, p.puntualidad, p.calidad, p.estado AS prov_estado
                       FROM hue_tarifas t JOIN hue_proveedores p ON p.id = t.proveedor_id
                      WHERE t.material_id = ? AND t.precio > 0");
$st->execute([$matId]);
$tarifas = $st->fetchAll();

$min = null;
foreach ($tarifas as $t) { $p = (float)$t['precio']; if ($min === null || $p < $min) $min = $p; }
foreach ($tarifas as $i => $t) {
    $pNorm = ($min !== null && (float)$t['precio'] > 0) ? $min / (float)$t['precio'] : 0;
    $tarifas[$i]['score'] = 0.6 * $pNorm + 0.2 * ((int)$t['puntualidad'] / 5) + 0.2 * ((int)$t['calidad'] / 5);
}
usort($tarifas, fn($a, $b) => $b['score'] <=> $a['score']);

$rows = [];
foreach ($tarifas as $i => $t) {
    $rows[] = [
        $i + 1,
        $t['proveedor'] . ($t['prov_estado'] === 'inactivo' ? ' (inactivo)' : ''),
        number_format((float)$t['precio'], 2, ',', '.') . ' €/' . $t['unidad'],
        (int)$t['puntualidad'] . '/5',
        (int)$t['calidad'] . '/5',
        number_format($t['score'] * 100, 1, ',', '.') . '%',
        (int)$t['preferido'] === 1 ? 'Sí' : 'No',
        hue_date_es(substr((string)$t['fecha_actualizacion'], 0, 10)),
    ];
}

hue_export_emit($fmt, 'comparador_' . $mat['codigo'],
    ['#', 'Proveedor', 'Precio', 'Puntualidad', 'Calidad', 'Score', 'Preferido', 'Actualizada'], $rows,
    ['title'   => 'Comparador · ' . $mat['codigo'] . ' — ' . $mat['nombre'],
     'filters' => 'Score = 60% × (precio mínimo ÷ precio) + 20% × (puntualidad ÷ 5) + 20% × (calidad ÷ 5)']);
return;
