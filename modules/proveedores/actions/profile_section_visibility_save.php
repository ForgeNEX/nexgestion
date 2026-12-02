<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$secciones_siempre_visibles = ['datos'];

$allSlugsRaw  = trim($_POST['all_sections'] ?? '');
$visibleSlugs = array_map('trim', (array)($_POST['visible'] ?? []));

if ($allSlugsRaw === '') {
    return ['ok' => false, 'error' => 'No se recibieron secciones para guardar.'];
}

$allSlugs = array_filter(array_map('trim', explode(',', $allSlugsRaw)));

try {
    foreach ($allSlugs as $slug) {
        $slug = preg_replace('/[^a-z0-9_]/', '', $slug);
        if ($slug === '') continue;
        $isVisible = in_array($slug, $secciones_siempre_visibles, true) ? 1 : (in_array($slug, $visibleSlugs, true) ? 1 : 0);
        $pdo->prepare('UPDATE prov_profile_sections SET visible = ? WHERE slug = ?')
            ->execute([$isVisible, $slug]);
    }
    return ['ok' => true, 'message' => 'Visibilidad de secciones guardada correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar la visibilidad: ' . $e->getMessage()];
}
