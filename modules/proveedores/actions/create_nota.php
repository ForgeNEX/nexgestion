<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$provId = (int)($_POST['proveedor_id'] ?? 0);
$nota   = trim($_POST['nota'] ?? '');
if ($provId <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
if ($nota === '')  return ['ok' => false, 'error' => 'La nota no puede estar vacía.'];
try {
    $st = $pdo->prepare('INSERT INTO prov_notas (proveedor_id, nota, usuario_id) VALUES (?,?,?)');
    $st->execute([$provId, $nota, ((int)($GLOBALS['current_user_id'] ?? 0) ?: null)]);
    return ['ok' => true, 'message' => 'Nota añadida.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar la nota.'];
}
