<?php
declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$source = (string) file_get_contents($baseDir . '/views/formularios/manage.php');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($source, "new ListDefinition(\n    'formularios-manage'"), 'Gestión de Formularios declara su definición CoreList v2.');
$assert(substr_count($source, 'new ListColumn(') === 7 && substr_count($source, 'static fn(array $row): string =>') >= 7, 'Cada columna de Gestión declara el renderizador obligatorio de CoreList.');
$assert(str_contains($source, "ListSearch::server('search'"), 'La búsqueda persistente de Formularios se declara fuera de Filtros.');
$assert(str_contains($source, "contractVersion: 'v2'") && str_contains($source, "core_list_complete.php"), 'Gestión de Formularios delega el chrome al compositor completo.');
$assert(str_contains($source, "new ListFilter('status'") && str_contains($source, "new ListFilter('owner'") && str_contains($source, "new ListFilter('link'"), 'Los filtros secundarios conservan estado, responsable y enlace.');
$assert(str_contains($source, 'formulariosUpdateFormMeta') && str_contains($source, 'formulariosOpenEmailModal') && str_contains($source, 'formulariosOpenEmbedModal') && str_contains($source, 'formulariosArchiveForm'), 'La migración conserva las acciones editoriales y de distribución del dominio.');
$assert(!str_contains($source, 'if (window.formulariosManageRefresh) window.formulariosManageRefresh();') && str_contains($source, "if (typeof window.formulariosManageRefresh === 'function')"), 'Las mutaciones recargan la lista sólo después de confirmar la respuesta del servidor.');
$assert(!str_contains($source, 'forms-filters-form') && !str_contains($source, 'forms-grid-body') && !str_contains($source, 'forms-grid-sort'), 'Gestión de Formularios elimina filtros, tabla y orden locales duplicados.');
$assert(substr_count($source, 'data-core-list-column=') === 7, 'Las filas entregan las siete columnas declaradas al compositor.');
$assert(str_contains($source, "typeof window.formulariosManageRefresh === 'function'") && strpos($source, 'window.formulariosManageRefresh();') < strpos($source, 'window.CRMSpaces.reload'), 'Las mutaciones priorizan la recarga CoreList que conserva el estado actual.');
$assert(str_contains($source, "root.dataset.coreListTarget || '#main-content'") && str_contains($source, "root.dataset.coreListSwap || 'innerHTML'"), 'La recarga programática respeta el target y swap declarados por CoreList.');
$assert(str_contains($source, 'window.CRMSpaces.reload(reloadUrl, pushUrl, { swap: swap })'), 'La recarga programática conserva el shell de Espacios cuando está embebida.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
