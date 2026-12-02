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

$allSlugsRaw   = trim($_POST['all_sections'] ?? '');
$visibleSlugs  = array_map('trim', (array)($_POST['visible'] ?? []));

if ($allSlugsRaw === '') {
    return ['ok' => false, 'error' => 'No se recibieron secciones para guardar.'];
}

$allSlugs = array_filter(array_map('trim', explode(',', $allSlugsRaw)));

try {
    foreach ($allSlugs as $slug) {
        $slug = preg_replace('/[^a-z0-9_]/', '', $slug);
        if ($slug === '') continue;
        $isVisible = ($slug === 'perfil') ? 1 : (in_array($slug, $visibleSlugs, true) ? 1 : 0);
        $pdo->prepare('UPDATE col_profile_sections SET visible = ? WHERE slug = ?')
            ->execute([$isVisible, $slug]);
    }
    return ['ok' => true, 'message' => 'Visibilidad de secciones guardada correctamente.'];
} catch (Throwable $e) {
    error_log('section_visibility_save error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar la visibilidad: ' . $e->getMessage()];
}
