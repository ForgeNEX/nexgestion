<?php
/** Grupo Huerta · Export de la plantilla (CSV/XLS/PDF) respetando filtros. */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_trabajadores.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';
require_once __DIR__ . '/../includes/export.php';

$fmt  = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
$cats = $pdo->query("SELECT nombre, label FROM hue_categorias")->fetchAll(PDO::FETCH_KEY_PAIR);

$where = '1=1'; $params = [];
$q = trim((string)($_POST['q'] ?? $_GET['q'] ?? ''));
if ($q !== '') { $where .= ' AND (nombre LIKE ? OR telefono LIKE ? OR email LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; }
$cat = (string)($_POST['cat'] ?? $_GET['cat'] ?? '');
if ($cat !== '') { $where .= ' AND categoria = ?'; $params[] = $cat; }
$est = (string)($_POST['est'] ?? $_GET['est'] ?? '');
if ($est !== '') { $where .= ' AND estado = ?'; $params[] = $est; }

$st = $pdo->prepare("SELECT * FROM hue_trabajadores WHERE $where ORDER BY nombre");
$st->execute($params);
$rows = array_map(fn($r) => [
    $r['nombre'],
    $cats[$r['categoria']] ?? $r['categoria'],
    number_format((float)$r['coste_hora'], 2, ',', '.') . ' €',
    $r['telefono'] ?: '',
    $r['email'] ?: '',
    hue_estados_trabajador()[$r['estado']]['label'] ?? $r['estado'],
    (int)$r['es_jefe_obra'] === 1 ? 'Sí' : 'No',
    hue_date_es($r['fecha_alta']),
], $st->fetchAll());

hue_export_emit($fmt, 'trabajadores', ['Nombre', 'Categoría', 'Coste/hora', 'Teléfono', 'Email', 'Estado', 'Jefe de obra', 'Alta'], $rows, ['title' => 'Plantilla de trabajadores']);
return;
