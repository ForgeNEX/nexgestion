<?php
declare(strict_types=1);

use App\Themes\ThemeManager;
use App\Themes\ThemeStudioService;

$slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
if ($slug === '' || !preg_match('/^[a-z0-9\-]+$/', $slug)) {
    return ['ok' => false, 'error' => 'Slug de tema inválido.'];
}

$current_user = auth_get_current_user($pdo);
$current_user_id = isset($current_user['id']) ? (int) $current_user['id'] : 0;
if ($current_user_id > 0) {
    $stmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
    $stmt->execute([
        ':user_id' => $current_user_id,
        ':setting_key' => 'theme_slug',
    ]);
    $activeSlug = strtolower(trim((string) ($stmt->fetchColumn() ?: '')));
    if ($activeSlug !== '' && $activeSlug === $slug) {
        return ['ok' => false, 'error' => 'No puedes eliminar el tema activo de tu usuario.'];
    }
}

$themeManager = new ThemeManager(dirname(__DIR__, 2) . '/themes');
$deleted = $themeManager->deleteThemeBySlug($slug);
if (!($deleted['ok'] ?? false)) {
    return $deleted;
}
$studioService = new ThemeStudioService(dirname(__DIR__, 2) . '/themes', dirname(__DIR__, 2) . '/storage/theme-studio');
$studioService->purgeThemeArtifacts($slug);

return [
    'ok' => true,
    'message' => 'Tema eliminado correctamente.',
    'slug' => $slug,
];
