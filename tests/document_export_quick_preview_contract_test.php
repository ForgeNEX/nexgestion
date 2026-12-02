<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$budget = (string) file_get_contents($root . '/views/propuestas_presupuestos.php');
$billing = (string) file_get_contents($root . '/views/partials/gestion_facturacion.php');
$partial = (string) file_get_contents($root . '/views/partials/core_document_export_quick_preview.php');
$runtime = (string) file_get_contents($root . '/assets/js/core-document-quick-preview.js');
$export = (string) file_get_contents($root . '/src/Billing/DocumentExportService.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) $failures++;
};

$assert(str_contains($partial, 'core_document_quick_preview.php') && str_contains($partial, 'data-core-document-quick-lines') && str_contains($partial, 'data-core-document-quick-total'), 'La vista breve persistida compone el marco CorePines y declara líneas y liquidación.');
$assert(str_contains($runtime, 'document_export.php?format=json') && str_contains($runtime, 'window.CorePines.openModal') && !str_contains($runtime, 'DocumentTemplateEngine'), 'El runtime carga el documento protegido y abre CorePines, sin invocar el visor PDF.');
$assert(str_contains($export, "'summary' => \$this->summary") && str_contains($export, 'private function summary'), 'El exportador entrega la liquidación ya calculada para no calcular fiscalidad en el navegador.');
$assert(str_contains($budget, 'data-core-document-export-preview-type="budget"') && str_contains($budget, "'budget-list-quick-preview'") && !str_contains($budget, "DocumentTemplateEngine.open('budget', Number(payload.id || 0))"), 'Presupuestos abre la vista breve desde la tabla y deja el PDF en su acción separada.');
$assert(str_contains($billing, 'data-core-document-export-preview-type="billing"') && str_contains($billing, "'billing-list-quick-preview'") && str_contains($billing, "closest('[data-billing-pdf]')"), 'Facturación abre la vista breve desde Ver y conserva el disparador PDF independiente.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
