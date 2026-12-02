<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$id = (int)($_POST['field_id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
try {
    $st = $pdo->prepare('SELECT id FROM prov_custom_fields WHERE id = ?');
    $st->execute([$id]);
    if (!$st->fetchColumn()) return ['ok' => false, 'error' => 'Campo no encontrado.'];
    // Borrado explícito de valores por si las FK están desactivadas (SQLite)
    $pdo->prepare('DELETE FROM prov_custom_field_values WHERE field_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM prov_custom_fields WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'message' => 'Campo eliminado junto con sus valores.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar el campo.'];
}
