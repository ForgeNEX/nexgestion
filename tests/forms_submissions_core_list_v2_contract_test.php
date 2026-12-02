<?php
declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$source = (string) file_get_contents($baseDir . '/views/formularios/submissions.php');
$moduleRegistry = (string) file_get_contents($baseDir . '/src/Modulos/GestorModulos.php');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($source, "new ListDefinition(\n            'formularios-submissions'") && str_contains($source, "contractVersion: 'v2'"), 'Bandeja de Formularios declara CoreList v2.');
$assert(str_contains($source, "ListSearch::server('search'") && str_contains($source, 'Nombre, email, formulario o procedencia'), 'La búsqueda persistente cubre remitente, correo, formulario y procedencia.');
$assert(str_contains($source, "new ListFilter('form'") && str_contains($source, "new ListFilter('status'") && str_contains($source, "new ListFilter('assignee'") && str_contains($source, "new ListFilter('relation'"), 'Los filtros secundarios están declarados y normalizados.');
$assert(str_contains($source, 'data-core-list-bulk-select-all') && str_contains($source, 'data-core-list-bulk-select') && str_contains($source, 'data-core-list-bulk-bar'), 'La selección de página y su barra usan el lifecycle CoreList.');
$assert(str_contains($source, 'data-submission-assignee-select="1"') && str_contains($source, 'data-current-assignee=') && str_contains($source, 'formulariosUpdateSubmissionMeta(submissionId, { assigned_user_id: nextValue })'), 'La asignación se edita inline y guarda inmediatamente mediante el endpoint existente.');
$assert(!str_contains($source, 'formulariosOpenSubmissionAssignee') && !str_contains($source, "title: 'Asignar respuesta'") && !str_contains($source, 'formularios-assignee-picker'), 'La asignación simple no abre un slideover ni duplica botones de confirmación.');
$assert(!str_contains($source, 'submissions-filter-search') && !str_contains($source, 'submissions-grid-filter') && !str_contains($source, 'submissions-grid-sort'), 'Bandeja elimina el chrome y el filtrado local heredados.');
$assert(str_contains($source, "include dirname(__DIR__) . '/partials/core_list_complete.php';"), 'La bandeja delega tabla, toolbar, filtros y pie al compositor.');
$assert(str_contains($source, "root.dataset.coreListTarget || '#main-content'") && str_contains($source, "root.dataset.coreListSwap || 'innerHTML'"), 'La recarga programática respeta el target y swap declarados por CoreList.');
$assert(str_contains($source, 'window.CRMSpaces.reload(reloadUrl, pushUrl, { swap: swap })'), 'La recarga programática conserva el shell de Espacios cuando está embebida.');
$assert(str_contains($source, 'throw error;'), 'Los errores de metadatos permanecen rechazados y no disparan un refresco de éxito.');
$assert(
    str_contains($source, 'action=generate_submission_pdf')
    && str_contains($moduleRegistry, "'id' => 'generate_submission_pdf'")
    && str_contains($moduleRegistry, "'path' => \$this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'formularios' . DIRECTORY_SEPARATOR . 'generate_submission_pdf.php'")
    && str_contains($moduleRegistry, "'id' => 'save_submission_statuses'")
    && str_contains($moduleRegistry, "'path' => \$this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'formularios' . DIRECTORY_SEPARATOR . 'save_submission_statuses.php'"),
    'Las acciones de PDF y estados usadas por la bandeja están publicadas en el manifiesto de Formularios.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
