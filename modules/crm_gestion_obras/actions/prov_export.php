<?php
/** prov_export · Export de proveedores (CSV/XLS/PDF) respetando filtros. */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_proveedores.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';
require_once __DIR__ . '/../includes/export.php';

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');

$where = '1=1'; $params = [];
$q = trim((string)($_POST['q'] ?? $_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (nombre LIKE ? OR razon_social LIKE ? OR nif LIKE ? OR email LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
}
$est = (string)($_POST['est'] ?? $_GET['est'] ?? '');
if ($est !== '') { $where .= ' AND estado = ?'; $params[] = $est; }

$st = $pdo->prepare("SELECT * FROM go_proveedores WHERE $where ORDER BY nombre");
$st->execute($params);
$rows = array_map(fn($r) => [
    $r['nombre'],
    $r['razon_social'] ?: '',
    $r['nif'] ?: '',
    $r['telefono'] ?: '',
    $r['email'] ?: '',
    $r['condiciones_pago'] ?: '',
    (int)$r['puntualidad'] . '/5',
    (int)$r['calidad'] . '/5',
    go_estados_proveedor()[$r['estado']]['label'] ?? $r['estado'],
], $st->fetchAll());

go_export_emit($fmt, 'proveedores', ['Nombre', 'Razón social', 'NIF', 'Teléfono', 'Email', 'Condiciones de pago', 'Puntualidad', 'Calidad', 'Estado'], $rows,
    ['title' => 'Proveedores', 'filters' => $q !== '' || $est !== '' ? trim(($q !== '' ? 'Búsqueda: ' . $q . ' ' : '') . ($est !== '' ? 'Estado: ' . $est : '')) : '']);
return;
