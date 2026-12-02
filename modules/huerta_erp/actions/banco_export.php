<?php
/**
 * banco_export · Exporta el banco de precios (CSV/Excel/PDF). Respeta el filtro de
 * fuente si viene en el request. Emite el fichero y hace return; (no array).
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_banco_precios.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/export.php';

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
$fte = (string)($_POST['fte'] ?? $_GET['fte'] ?? '');

$where = '1=1'; $params = []; $filtros = 'Todas las fuentes';
if (isset(hue_fuentes_banco()[$fte])) {
    $where .= ' AND fuente = ?'; $params[] = $fte;
    $filtros = 'Fuente: ' . hue_fuentes_banco()[$fte]['label'];
}

$st = $pdo->prepare("SELECT * FROM hue_precios WHERE $where ORDER BY codigo");
$st->execute($params);

$rows = array_map(fn($r) => [
    $r['codigo'],
    $r['descripcion'],
    hue_unidades()[$r['unidad']]['label'] ?? $r['unidad'],
    hue_money($r['precio_base']),
    hue_fuentes_banco()[$r['fuente']]['label'] ?? $r['fuente'],
    hue_date_es($r['updated_at']),
], $st->fetchAll(PDO::FETCH_ASSOC));

hue_export_emit($fmt, 'banco_precios',
    ['Código', 'Descripción', 'Unidad', 'Precio base', 'Fuente', 'Actualizado'],
    $rows, ['title' => 'Banco de precios', 'filters' => $filtros, 'orientation' => 'landscape']);
return;
