<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$id = (int)($_POST['contacto_id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
try {
    $st = $pdo->prepare('DELETE FROM prov_contactos WHERE id = ?');
    $st->execute([$id]);
    return ['ok' => true, 'message' => 'Contacto eliminado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar el contacto.'];
}
