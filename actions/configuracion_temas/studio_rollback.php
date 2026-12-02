<?php
declare(strict_types=1);

use App\Themes\ThemeStudioService;

$studio = new ThemeStudioService(dirname(__DIR__, 2) . '/themes', dirname(__DIR__, 2) . '/storage/theme-studio');
$slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
$version = trim((string) ($_POST['version'] ?? ''));
$studio->rollback($slug, $version);
return ['ok' => true, 'message' => 'Versión restaurada.', 'slug' => $slug];
