<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$groupId = isset($current_group_id) ? (int)$current_group_id : (int)($_SESSION['group_id'] ?? 0);
$isAdmin = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('colaboradores', 'colaboradores_admin.gestionar', $groupId)
    : false;
if (!$isAdmin) return ['ok' => false, 'error' => 'Acceso denegado.'];

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];

try {
    $st = $pdo->prepare('SELECT id, slug, nombre, is_system FROM col_profile_sections WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['ok' => false, 'error' => 'Sección no encontrada.'];
    if ($row['is_system']) return ['ok' => false, 'error' => 'Las secciones del sistema no se pueden eliminar.'];

    $slug = $row['slug'];

    // Delete section settings and custom fields (cascade deletes values via FK)
    $pdo->prepare('DELETE FROM col_section_settings WHERE seccion = ?')->execute([$slug]);
    $pdo->prepare('DELETE FROM col_custom_fields WHERE seccion = ?')->execute([$slug]);
    $pdo->prepare('DELETE FROM col_profile_sections WHERE id = ?')->execute([$id]);

    return ['ok' => true, 'message' => 'Sección «' . $row['nombre'] . '» eliminada correctamente.'];
} catch (Throwable $e) {
    error_log('custom_section_delete error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al eliminar la sección: ' . $e->getMessage()];
}
