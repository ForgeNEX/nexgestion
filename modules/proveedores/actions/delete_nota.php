<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$id = (int)($_POST['nota_id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
try {
    $pdo->prepare('DELETE FROM prov_notas WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'message' => 'Nota eliminada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar la nota.'];
}
