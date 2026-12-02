<?php
declare(strict_types=1);

use App\Themes\ThemeStudioService;

$studio = new ThemeStudioService(dirname(__DIR__, 2) . '/themes', dirname(__DIR__, 2) . '/storage/theme-studio');
$slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
$draft = $studio->saveDraft($slug, $_POST);
return [
    'ok' => true,
    'message' => 'Borrador guardado.',
    'slug' => (string) ($draft['slug'] ?? $slug),
];
