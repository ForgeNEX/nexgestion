<?php
declare(strict_types=1);

$viewPath = dirname(__DIR__) . '/modules/google_bussines/views/posts.php';
$source = file_get_contents($viewPath);
if ($source === false) {
    throw new RuntimeException('No se pudo leer la vista de Publicaciones.');
}

$checks = [
    'permiso de lectura intacto' => "gb_require('ver');",
    'filtro HTMX conserva destino y swap' => 'hx-target="#gb-posts-region" hx-swap="outerHTML"',
    'navegación de calendario conserva push URL' => 'hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"',
    'nombre de búsqueda intacto' => 'name="q"',
    'payload de publicación conserva listing_id' => 'name="listing_id" value="<?= $listingId ?>"',
    'payload de CTA conserva el nombre de campo' => 'name="boton_url"',
    'payload de programación conserva el nombre de campo' => 'name="fecha_programada"',
    'multi-ficha conserva el payload' => 'name="multi[]"',
    'factoría Alpine de la vista intacta' => 'window.gbPostsPage = function ()',
    'script de fragmento HTMX conservado' => 'data-fragment-script="gb-posts"',
    'campo fecha usa variante de texto' => "ui_field_classes('text', 'sm')",
    'textarea usa variante específica' => "ui_field_classes('textarea', 'sm')",
    'archivo usa variante específica' => "ui_field_classes('file', 'sm')",
    'checkbox usa variante choice' => "ui_field_classes('choice')",
    'select usa variante específica' => "ui_field_classes('select', 'sm')",
    'botones consumen primitivas del core' => "ui_button_classes('primary', 'sm'",
    'selección dinámica consume primitiva core' => "ui_selectable_classes('chip')",
    'errores conservan el vínculo con su campo' => 'data-err-for="fecha_programada"',
];

$failures = [];
foreach ($checks as $label => $needle) {
    if (!str_contains($source, $needle)) {
        $failures[] = $label;
    }
}

if ($failures !== []) {
    fwrite(STDERR, "FALLO — " . implode('; ', $failures) . PHP_EOL);
    exit(1);
}

echo 'OK — ' . count($checks) . " contratos de Publicaciones verificados." . PHP_EOL;
