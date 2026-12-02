<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = inventario_action_bootstrap(__FILE__, ['inventario_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$id          = (int)($_POST['id'] ?? 0);
$nombre      = trim($_POST['nombre'] ?? '');
$descripcion = trim($_POST['descripcion'] ?? '');
$activo      = isset($_POST['activo']) ? 1 : 0;

if ($nombre === '') return ['ok' => false, 'error' => 'El nombre es obligatorio.'];
if (mb_strlen($nombre) > 150) return ['ok' => false, 'error' => 'El nombre es demasiado largo (máx. 150 caracteres).'];

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE inv_ubicaciones SET nombre = ?, descripcion = ?, activo = ? WHERE id = ?')
            ->execute([$nombre, $descripcion ?: null, $activo, $id]);
        return ['ok' => true, 'message' => 'Ubicación actualizada.'];
    } else {
        $pdo->prepare('INSERT INTO inv_ubicaciones (nombre, descripcion, activo) VALUES (?,?,?)')
            ->execute([$nombre, $descripcion ?: null, $activo]);
        return ['ok' => true, 'message' => 'Ubicación creada.', 'id' => (int)$pdo->lastInsertId()];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar la ubicación.'];
}
