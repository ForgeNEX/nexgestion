<?php
/**
 * gobp_banco_export · Exporta el banco de precios (CSV/Excel/PDF). Respeta el filtro de
 * fuente si viene en el request. Emite el fichero y hace return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_banco_precios.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
$fte = (string)($_POST['fte'] ?? $_GET['fte'] ?? '');

$where = '1=1'; $params = []; $filtros = 'Todas las fuentes';
if (isset(gobp_fuentes_banco()[$fte])) {
    $where .= ' AND fuente = ?'; $params[] = $fte;
    $filtros = 'Fuente: ' . gobp_fuentes_banco()[$fte]['label'];
}

$st = $pdo->prepare("SELECT * FROM gob_precios WHERE $where ORDER BY codigo");
$st->execute($params);

$rows = array_map(fn($r) => [
    $r['codigo'],
    $r['descripcion'],
    gobp_unidades()[$r['unidad']]['label'] ?? $r['unidad'],
    gob_money($r['precio_base']),
    gobp_fuentes_banco()[$r['fuente']]['label'] ?? $r['fuente'],
    gob_date_es($r['updated_at']),
], $st->fetchAll(PDO::FETCH_ASSOC));

gob_export_emit($fmt, 'banco_precios',
    ['Código', 'Descripción', 'Unidad', 'Precio base', 'Fuente', 'Actualizado'],
    $rows, ['title' => 'Banco de precios', 'filters' => $filtros, 'orientation' => 'landscape']);
return;
