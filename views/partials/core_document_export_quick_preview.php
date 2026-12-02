<?php
/**
 * Vista breve de un documento persistido.
 *
 * El contenido se hidrata desde `document_export.php?format=json`, que ya
 * resuelve permiso, snapshot del emisor, contraparte, líneas y liquidación.
 * Esta partial no es un visor PDF ni calcula importes en el navegador.
 *
 * @var string $coreDocumentExportQuickPreviewId
 */

$coreDocumentExportQuickPreviewId = isset($coreDocumentExportQuickPreviewId)
    ? (string) $coreDocumentExportQuickPreviewId
    : 'core-document-export-quick-preview';
$coreDocumentPreviewId = $coreDocumentExportQuickPreviewId;
$coreDocumentPreviewTitleHtml = '<p class="core-pines-modal__eyebrow">Vista previa</p><h3 id="' . s($coreDocumentPreviewId) . '-title" class="core-pines-modal__title" data-core-document-quick-title>Documento</h3>';
ob_start();
?>
<div data-core-document-export-quick-preview="1">
    <div class="grid gap-3 md:grid-cols-2">
        <section class="rounded-lg border border-secondary/10 bg-neutral/25 p-3">
            <p class="label-mono text-[10px] text-secondary">EMISOR</p>
            <p data-core-document-quick-issuer-name class="mt-1 font-semibold">—</p>
            <p data-core-document-quick-issuer-tax class="text-sm text-secondary">—</p>
            <p data-core-document-quick-issuer-address class="text-sm text-secondary">—</p>
        </section>
        <section class="rounded-lg border border-secondary/10 bg-neutral/25 p-3">
            <p class="label-mono text-[10px] text-secondary">DESTINATARIO</p>
            <p data-core-document-quick-recipient-name class="mt-1 font-semibold">—</p>
            <p data-core-document-quick-recipient-tax class="text-sm text-secondary">—</p>
            <p data-core-document-quick-recipient-address class="text-sm text-secondary">—</p>
        </section>
    </div>
    <div class="mt-4 grid gap-2 text-sm sm:grid-cols-3">
        <p><span class="label-mono text-[10px] text-secondary">DOCUMENTO</span><span data-core-document-quick-reference class="mt-1 block font-semibold">—</span></p>
        <p><span class="label-mono text-[10px] text-secondary">EMISIÓN</span><span data-core-document-quick-issue-date class="mt-1 block font-semibold">—</span></p>
        <p><span class="label-mono text-[10px] text-secondary">VENCIMIENTO</span><span data-core-document-quick-due-date class="mt-1 block font-semibold">—</span></p>
    </div>
    <div class="mt-5 overflow-x-auto">
        <table class="w-full min-w-[560px] text-sm">
            <thead class="border-b border-secondary/15 text-left label-mono text-[10px] uppercase text-secondary"><tr><th class="pb-3">Concepto</th><th class="pb-3 text-right">Cant.</th><th class="pb-3 text-right">Precio</th><th class="pb-3 text-right">Total</th></tr></thead>
            <tbody data-core-document-quick-lines></tbody>
        </table>
    </div>
    <dl class="ml-auto mt-5 max-w-sm space-y-2 text-sm">
        <div class="flex justify-between gap-5"><dt>Base imponible</dt><dd data-core-document-quick-base>—</dd></div>
        <div class="flex justify-between gap-5"><dt data-core-document-quick-tax-label>IVA</dt><dd data-core-document-quick-tax>—</dd></div>
        <div data-core-document-quick-irpf-row class="flex justify-between gap-5"><dt data-core-document-quick-irpf-label>IRPF</dt><dd data-core-document-quick-irpf>—</dd></div>
        <div class="flex justify-between gap-5 border-t border-secondary/15 pt-2 text-base font-bold"><dt>Total</dt><dd data-core-document-quick-total class="text-tertiary">—</dd></div>
    </dl>
</div>
<?php
$coreDocumentPreviewContentHtml = trim((string) ob_get_clean());
include __DIR__ . '/core_document_quick_preview.php';
