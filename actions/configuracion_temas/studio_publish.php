<?php
declare(strict_types=1);

use App\Themes\ThemeStudioService;

$studio = new ThemeStudioService(dirname(__DIR__, 2) . '/themes', dirname(__DIR__, 2) . '/storage/theme-studio');
$slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
if (isset($_POST['name']) || isset($_POST['preset'])) {
    $studio->saveDraft($slug, $_POST);
}
$studio->publish($slug);
return ['ok' => true, 'message' => 'Tema v2 publicado; versión anterior archivada.', 'slug' => $slug];
