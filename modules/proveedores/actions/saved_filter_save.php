<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
// Filtros guardados se usan desde varias listas (Panel, Productos, Pedidos);
// basta con poder ver cualquiera de ellas.
$guard = proveedores_action_bootstrap(__FILE__, [
    'proveedores_panel.ver',
    'proveedores_productos.ver',
    'proveedores_pedidos.ver',
], ['POST']);
if (!$guard['ok']) return $guard;

$userId    = (int)($_SESSION['user_id'] ?? 0);
$nombre    = trim($_POST['nombre'] ?? '');
$vista     = trim($_POST['vista'] ?? 'panel');
$filtros   = trim($_POST['filtros_json'] ?? '');
$esGlobal  = isset($_POST['es_global']) ? 1 : 0;

if ($nombre === '') return ['ok' => false, 'error' => 'El nombre del filtro es obligatorio.'];
$decoded = json_decode($filtros, true);
if (!is_array($decoded)) {
    $filtros = json_encode([]);
}

try {
    $pdo->prepare('INSERT INTO prov_saved_filters (user_id, vista, nombre, filtros_json, es_global) VALUES (?,?,?,?,?)')
        ->execute([$userId, mb_substr($vista, 0, 50), mb_substr($nombre, 0, 100), $filtros, $esGlobal]);
    return ['ok' => true, 'message' => 'Filtro «' . $nombre . '» guardado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar el filtro.'];
}
