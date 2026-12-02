<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/prospectos.php');
$partialPath = $root . '/views/partials/import_results.php';
$failures = 0;

if (!function_exists('s')) {
    function s(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

$assert = static function (bool $condition, string $message) use (&$failures): void {
    if ($condition) {
        echo "[PASS] {$message}\n";
        return;
    }
    $failures++;
    echo "[FAIL] {$message}\n";
};

$between = static function (string $source, string $start, string $end): string {
    $offset = strpos($source, $start);
    if ($offset === false) {
        return '';
    }
    $offset += strlen($start);
    $endOffset = strpos($source, $end, $offset);
    return $endOffset === false ? '' : substr($source, $offset, $endOffset - $offset);
};

$renderPartial = static function (array $results) use ($partialPath): string {
    ob_start();
    require $partialPath;
    return (string) ob_get_clean();
};

$modal = $between($view, '<div id="prospects-import-modal"', '<script>');
$flow = $between($view, "<script>\n(function () {\n    const modal = document.getElementById('prospects-import-modal');", '</script>');
$okResult = $renderPartial(['errors' => [], 'files' => [], 'success' => 0, 'updated' => 0, 'skipped' => 0]);
$errorResult = $renderPartial(['errors' => ['CSV inválido'], 'files' => [], 'success' => 0, 'updated' => 0, 'skipped' => 0]);

$assert(
    substr_count($view, 'router.php?view=prospectos&action=dataport_import&entity=prospects') === 1
        && str_contains($view, 'data-prospects-import-open="1"')
        && str_contains($view, 'aria-label="Importar prospectos CSV"')
        && str_contains($view, 'focus-visible:ring-2')
        && str_contains($view, '<svg class="w-4 h-4" aria-hidden="true"'),
    'El trigger deja de envolver un formulario redundante, conserva su acción y es accesible.'
);
$assert(
    str_contains($view, 'id="import-status" role="status" aria-live="polite"'),
    'El destino de resultados de importación anuncia cambios de forma accesible.'
);
$assert(
    $modal !== ''
        && str_contains($modal, 'data-core-pines-modal-root="1"')
        && str_contains($modal, 'data-core-pines-modal-variant="settings"')
        && str_contains($modal, 'data-core-pines-modal-size="wide"')
        && str_contains($modal, 'hidden aria-hidden="true"')
        && str_contains($modal, 'data-core-pines-modal-backdrop="1"')
        && str_contains($modal, 'core-pines-modal__viewport')
        && str_contains($modal, 'role="dialog" aria-modal="true"')
        && str_contains($modal, 'data-core-pines-modal-dialog="1"'),
    'El modal de importación adopta root, backdrop, viewport y diálogo CorePines settings wide.'
);
$assert(
    str_contains($modal, 'class="core-pines-modal__header"')
        && str_contains($modal, 'id="prospects-import-modal-title"')
        && str_contains($modal, 'data-core-pines-modal-close="1"')
        && str_contains($modal, 'aria-label="Cerrar importación de prospectos"')
        && str_contains($modal, 'class="core-pines-modal__form"')
        && str_contains($modal, 'class="core-pines-modal__body')
        && str_contains($modal, 'class="core-pines-modal__footer"'),
    'El encabezado, cierres y composición formulario/cuerpo/footer siguen el contrato settings.'
);
$assert(
    str_contains($modal, 'hx-post="router.php?view=prospectos&action=dataport_import&entity=prospects"')
        && str_contains($modal, 'hx-target="#import-status"')
        && str_contains($modal, 'hx-swap="innerHTML"')
        && str_contains($modal, 'hx-encoding="multipart/form-data"')
        && str_contains($modal, 'enctype="multipart/form-data"')
        && str_contains($modal, '<label for="prospects-import-file">Archivo CSV</label>')
        && str_contains($modal, 'id="prospects-import-file" type="file" name="file" accept=".csv,text/csv" required')
        && str_contains($modal, 'data-core-filepond ')
        && str_contains($modal, 'data-core-filepond-allow-image-preview="false"')
        && str_contains($modal, 'data-core-filepond-store-as-file="true"')
        && str_contains($modal, 'data-core-filepond-multiple="false"')
        && str_contains($modal, 'data-core-filepond-max-files="1"')
        && str_contains($modal, 'data-core-filepond-max-file-size="16MB"')
        && str_contains($modal, 'data-core-filepond-label-idle=')
        && str_contains($modal, 'data-core-filepond-expected-types="Solo CSV"'),
    'El formulario conserva el contrato HTMX/multipart y todos los atributos FilePond del archivo CSV.'
);
$assert(
    str_contains($modal, 'min-w-0')
        && str_contains($modal, 'overflow-y-auto')
        && str_contains($modal, 'overscroll-contain')
        && str_contains($modal, 'id="prospects-import-submit"')
        && str_contains($modal, 'focus-visible:ring-2')
        && !str_contains($modal, 'hx-on::after-request'),
    'El contenido y acciones admiten contenido largo, foco visible y no conservan el cierre inline.'
);
$assert(
    str_contains($flow, "window.CorePines.openModal('prospects-import-modal', { initialFocus: '#prospects-import-cancel' })")
        && str_contains($flow, 'window.requestAnimationFrame(() => {')
        && str_contains($flow, 'window.CoreFilePond.remount(modal)')
        && str_contains($flow, 'window.CoreFilePond.mount(modal)')
        && !str_contains($flow, 'modal.classList')
        && !str_contains($flow, 'prospects-import-backdrop')
        && !str_contains($flow, 'prospects-import-close'),
    'La apertura CorePines enfoca un control estable, remonta FilePond en RAF y retira el ciclo vanilla.'
);
$assert(
    str_contains($flow, "form.addEventListener('htmx:beforeRequest'")
        && str_contains($flow, "form.addEventListener('htmx:afterRequest'")
        && str_contains($flow, 'importSubmit.disabled = true;')
        && str_contains($flow, "importSubmit.textContent = 'Importando…';")
        && str_contains($flow, 'importSubmit.disabled = false;')
        && str_contains($flow, 'detail.successful === true')
        && str_contains($flow, "responseText.includes('data-dataport-import-ok=\"1\"')")
        && str_contains($flow, "window.CorePines.closeModal('prospects-import-modal');"),
    'HTMX restaura el submit y cierra exclusivamente tras éxito con marcador DataPort positivo.'
);
$assert(
    str_contains($okResult, 'data-dataport-import-result="1"')
        && str_contains($okResult, 'data-dataport-import-ok="1"')
        && str_contains($okResult, 'Sincronización completada')
        && str_contains($errorResult, 'data-dataport-import-result="1"')
        && str_contains($errorResult, 'data-dataport-import-ok="0"')
        && str_contains($errorResult, 'Sincronización con incidencias')
        && !str_contains($errorResult, 'Sincronización completada'),
    'El partial real diferencia semántica y visualmente resultados DataPort correctos y con errores, incluso sin archivos.'
);
$assert(
    str_contains((string) file_get_contents($partialPath), 'empty($results[\'errors\'])')
        && str_contains($view, 'id="prospect-modal" data-core-pines-modal-root="1"')
        && str_contains($view, 'id="prospect-quick-representative-modal" data-core-pines-modal-root="1"')
        && str_contains($view, 'id="prospect-routes-modal" data-core-pines-modal-root="1"')
        && str_contains($view, 'id="prospect-quick-activity-modal" data-core-pines-modal-root="1"')
        && str_contains($view, 'id="prospects-tags-modal" data-core-pines-modal-root="1"'),
    'El marcador deriva sólo de errores y los otros cinco overlays conservan sus fronteras CorePines.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
