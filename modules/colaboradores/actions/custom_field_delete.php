<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['col_section_settings.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$groupId = isset($current_group_id) ? (int)$current_group_id : (int)($_SESSION['group_id'] ?? 0);
$isAdmin = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('colaboradores', 'col_section_settings.gestionar', $groupId)
    : false;
if (!$isAdmin) return ['ok' => false, 'error' => 'Acceso denegado.'];

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];

try {
    $st = $pdo->prepare('SELECT id FROM col_custom_fields WHERE id = ?');
    $st->execute([$id]);
    if (!$st->fetchColumn()) return ['ok' => false, 'error' => 'Campo personalizado no encontrado.'];

    // Values cascade-delete via FK; just delete the field definition
    $pdo->prepare('DELETE FROM col_custom_fields WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'message' => 'Campo personalizado eliminado correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al eliminar el campo personalizado.'];
}
