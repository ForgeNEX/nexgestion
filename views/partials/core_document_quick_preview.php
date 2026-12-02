<?php
/**
 * Vista previa documental rápida.
 *
 * El consumidor aporta contenido ya calculado por su dominio. Esta primitive
 * sólo posee la capa CorePines, su cabecera y el cierre; no genera PDF ni
 * recalcula impuestos.
 *
 * @var string $coreDocumentPreviewId
 * @var string $coreDocumentPreviewTitleHtml HTML controlado por el consumidor.
 * @var string $coreDocumentPreviewContentHtml HTML controlado por el consumidor.
 */

$coreDocumentPreviewId = isset($coreDocumentPreviewId) ? (string) $coreDocumentPreviewId : 'core-document-quick-preview';
$coreDocumentPreviewTitleHtml = isset($coreDocumentPreviewTitleHtml) ? (string) $coreDocumentPreviewTitleHtml : '<h3 class="core-pines-modal__title">Vista previa</h3>';
$coreDocumentPreviewContentHtml = isset($coreDocumentPreviewContentHtml) ? (string) $coreDocumentPreviewContentHtml : '';
?>
<div id="<?php echo s($coreDocumentPreviewId); ?>" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="<?php echo s($coreDocumentPreviewId); ?>-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div><?php echo $coreDocumentPreviewTitleHtml; ?></div>
                <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar vista previa"><i data-lucide="x" class="h-4 w-4"></i></button>
            </header>
            <div class="core-pines-modal__body">
                <?php echo $coreDocumentPreviewContentHtml; ?>
            </div>
            <footer class="core-pines-modal__footer">
                <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Cerrar</button>
            </footer>
        </section>
    </div>
</div>
