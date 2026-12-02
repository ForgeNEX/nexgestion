<?php

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/propuestas_presupuestos.php');
$router = (string) file_get_contents($root . '/router.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$formActions = [
    'save_grid_config',
    'save_budget',
    'save_proposal',
    'delete_budget',
    'send_document_email',
];

foreach ($formActions as $action) {
    $pattern = '/<form\b[^>]*action="router\.php\?view=propuestas_presupuestos&amp;action=' . preg_quote($action, '/') . '"[^>]*>/s';
    if (!preg_match($pattern, $view, $matches)) {
        $pattern = '/<form\b[^>]*action="router\.php\?view=propuestas_presupuestos&action=' . preg_quote($action, '/') . '"[^>]*>/s';
        $assert((bool) preg_match($pattern, $view, $matches), 'Falta el formulario de ' . $action . '.');
    }
    $form = (string) ($matches[0] ?? '');
    $assert(str_contains($form, 'hx-post='), 'El formulario ' . $action . ' debe usar POST HTMX.');
    $assert(str_contains($form, 'hx-target="#main-content"'), 'El formulario ' . $action . ' debe actualizar #main-content.');
    $assert(str_contains($form, 'hx-swap="innerHTML"'), 'El formulario ' . $action . ' debe conservar el swap del workspace.');
}

$assert(
    !str_contains($view, "define('PP_TAGIFY_ASSETS'") && !str_contains($view, "define('PP_PDF_ASSETS'"),
    'El fragmento no debe reinyectar dependencias globales ni el PDF que ya se carga bajo demanda.'
);
$assert(
    str_contains($router, "\$_SERVER['HTTP_HX_REQUEST']")
        && str_contains($router, "header('HX-Push-Url: admin.php?view=propuestas_presupuestos')"),
    'El router debe distinguir el POST HTMX y conservar una URL navegable.'
);
$htmxBranch = strpos($router, '$isHtmxRequest && !headers_sent()');
$redirectBranch = strpos($router, "header('Location: ' . \$qs)", $htmxBranch ?: 0);
$assert($htmxBranch !== false && $redirectBranch !== false && $htmxBranch < $redirectBranch, 'El fragmento HTMX debe responder antes del redirect PRG tradicional.');
$assert(
    str_contains(substr($router, $htmxBranch, $redirectBranch - $htmxBranch), "include __DIR__ . '/views/propuestas_presupuestos.php'"),
    'El POST HTMX debe devolver la vista actualizada, no el documento admin completo.'
);

echo "proposals_budgets_spa_contract_test: OK\n";
