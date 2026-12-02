<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = inventario_action_bootstrap(__FILE__, ['inventario_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'error' => 'Ubicación no válida.'];
if ($id === 1) return ['ok' => false, 'error' => 'No se puede eliminar el Almacén principal.'];

try {
    $st = $pdo->prepare('SELECT COUNT(*) FROM inv_stock WHERE ubicacion_id = ?');
    $st->execute([$id]);
    if ((int)$st->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'No se puede eliminar: hay productos asignados a esta ubicación.'];
    }
    $pdo->prepare('DELETE FROM inv_ubicaciones WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'message' => 'Ubicación eliminada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar la ubicación.'];
}
