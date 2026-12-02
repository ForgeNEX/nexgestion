<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$id     = (int)($_POST['id'] ?? 0);
$estado = trim($_POST['estado'] ?? '');
if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];

// Estados dinámicos desde prov_estados (fallback a los de fábrica)
$estadosValidos = [];
$estadoLabel    = $estado;
try {
    foreach ($pdo->query('SELECT slug, nombre FROM prov_estados')->fetchAll(PDO::FETCH_ASSOC) as $__e) {
        $estadosValidos[] = $__e['slug'];
        if ($__e['slug'] === $estado) $estadoLabel = $__e['nombre'];
    }
} catch (Throwable $e) {}
if (!$estadosValidos) $estadosValidos = ['activo','inactivo','en_evaluacion'];
if (!in_array($estado, $estadosValidos, true)) return ['ok' => false, 'error' => 'Estado no válido.'];

try {
    $st = $pdo->prepare('UPDATE prov_proveedores SET estado = ? WHERE id = ?');
    $st->execute([$estado, $id]);
    return ['ok' => true, 'message' => 'Estado actualizado a ' . $estadoLabel . '.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al cambiar el estado.'];
}
