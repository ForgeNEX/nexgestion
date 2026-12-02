<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_ajustes.gestionar', 'prov_section_settings.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];

try {
    $st = $pdo->prepare('SELECT id FROM prov_section_cf WHERE id = ?');
    $st->execute([$id]);
    if (!$st->fetchColumn()) return ['ok' => false, 'error' => 'Campo no encontrado.'];

    $pdo->prepare('DELETE FROM prov_section_cf WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'message' => 'Campo personalizado eliminado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar el campo.'];
}
