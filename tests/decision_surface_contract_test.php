<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$budget = (string) file_get_contents($root . '/views/propuestas_presupuestos.php');
$expenses = (string) file_get_contents($root . '/views/partials/gestion_gastos.php');
$billing = (string) file_get_contents($root . '/views/partials/gestion_facturacion.php');
$quickPreview = (string) file_get_contents($root . '/views/partials/core_document_quick_preview.php');
$contract = (string) file_get_contents($root . '/PROMPTS/arquitectura/CONTRATO_CORE_DECISION_SURFACE.md');
$catalog = (string) file_get_contents($root . '/PROMPTS/arquitectura/CATALOGO_PATRONES_UI.md');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) $failures++;
};

$assert(str_contains($contract, 'Crear o editar un registro con líneas') && str_contains($contract, 'Vista in-page con ruta propia') && str_contains($contract, 'Elegir una opción pequeña y visual'), 'El contrato distingue composición deliberada, overlay temporal y elección visual.');
$assert(str_contains($catalog, 'CONTRATO_CORE_DECISION_SURFACE.md'), 'El catálogo UIX publica la frontera para consumidores futuros.');
$assert(str_contains($budget, 'data-core-decision-surface="composer"') && str_contains($budget, 'open_create=budget') && str_contains($budget, 'Volver al listado'), 'Nuevo presupuesto usa composer in-page con ruta y retorno explícitos.');
$assert(!str_contains($budget, 'createBudgetOpen') && !str_contains($budget, 'Alta comercial en modal flotante'), 'El presupuesto no conserva el ciclo de vida ni el discurso de modal.');
$assert(str_contains($budget, "'budget-quick-preview'") && str_contains($budget, 'CorePines?.openModal') && str_contains($budget, 'core_document_quick_preview.php'), 'La previsualización temporal usa la primitive CorePines fuera de la superficie de composición.');
$assert(str_contains($budget, 'ppSyncBudgetCounterparty') && str_contains($budget, 'data-budget-counterparty="client"') && str_contains($budget, 'data-budget-counterparty="prospect"'), 'El borrador resuelve la contraparte antes de guardar y mantiene Cliente/Prospecto como elección excluyente.');
$assert(str_contains($quickPreview, 'data-core-pines-modal-root="1"') && str_contains($quickPreview, 'data-core-pines-modal-close="1"') && str_contains($quickPreview, 'no genera PDF'), 'La primitive de vista previa se limita al overlay CorePines y no asume la salida documental del dominio.');
$assert(str_contains($expenses, 'data-core-decision-surface="composer"') && str_contains($expenses, 'mode=composer') && str_contains($expenses, 'Volver al listado'), 'Gastos adopta el mismo composer in-page con URL y retorno explícito.');
$assert(str_contains($expenses, 'expense_id=<?php echo (int) $gastosRow[\'id\']; ?>') && str_contains($expenses, '$gastosComposerPayload'), 'La edición de gastos usa el composer navegable y no un estado modal local.');
$assert(!str_contains($expenses, 'data-expense-close-composer') && str_contains($expenses, 'function appendComposerLine(selectedCategory)'), 'Gastos no cierra un composer como dialog y centraliza su inserción repetible.');
$assert(str_contains($expenses, "'expense-quick-preview'") && str_contains($expenses, 'data-expense-open-preview') && str_contains($expenses, 'openExpenseQuickPreview'), 'Gastos compone la vista previa breve CorePines y conserva el composer como superficie de edición.');
$assert(!str_contains($expenses, 'previewOpen') && !str_contains($expenses, 'absolute inset-0 z-[140]'), 'Gastos no conserva el overlay local que quedaba recortado por el composer.');
$assert(str_contains($billing, "'billing-quick-preview'") && str_contains($billing, 'openQuickPreview') && str_contains($billing, 'core_document_quick_preview.php'), 'Facturación compone la misma vista previa breve para el borrador antes de guardar.');
$assert(!str_contains($billing, 'DocumentTemplateEngine.openData'), 'Vista previa de factura no abre el visor PDF; la salida documental permanece separada.');
$assert(str_contains($budget, 'data-core-document-export-preview-type="budget"') && str_contains($billing, 'data-core-document-export-preview-type="billing"'), 'Los listados de documentos persistidos usan la vista breve protegida en lugar del visor PDF.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
