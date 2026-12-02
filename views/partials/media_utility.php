<?php
/** Explorador global de Medios; el permiso media.ver se comprueba en admin.php. */
?>
<div id="media-utility-modal" data-core-pines-modal-root="1" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--media-utility">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="media-utility-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div class="media-utility-title">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7z"></path></svg>
                    <h2 id="media-utility-title">Medios</h2>
                </div>
                <div class="media-utility-actions">
                    <button id="media-utility-refresh" type="button" class="<?php echo ui_button_classes('secondary', 'sm'); ?>" aria-label="Recargar explorador" title="Recargar explorador">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7"></path></svg>
                        <span class="media-utility-action-label">Recargar</span>
                    </button>
                    <button id="media-utility-close" type="button" data-core-pines-modal-close="1" class="<?php echo ui_button_classes('secondary', 'sm'); ?>" aria-label="Cerrar Medios" title="Cerrar Medios">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6 6 18M6 6l12 12"></path></svg>
                        <span class="media-utility-action-label">Cerrar</span>
                    </button>
                </div>
            </header>
            <div class="core-pines-modal__body">
                <iframe id="media-utility-frame" title="Explorador de archivos de Medios" data-src="<?php echo s(app_path('elfinder_host.php')); ?>" loading="lazy"></iframe>
            </div>
        </section>
    </div>
</div>
<script>
(() => {
    const modal = document.getElementById('media-utility-modal');
    const frame = document.getElementById('media-utility-frame');
    const refresh = document.getElementById('media-utility-refresh');
    if (!(modal instanceof HTMLElement) || !(frame instanceof HTMLIFrameElement) || modal.dataset.bound === '1') return;
    modal.dataset.bound = '1';

    const syncFrame = () => {
        try { frame.contentWindow?.dispatchEvent(new Event('resize')); } catch (_) {}
    };
    frame.addEventListener('load', syncFrame);
    refresh?.addEventListener('click', () => {
        if (frame.hasAttribute('src')) frame.src = frame.src;
    });
    document.addEventListener('click', (event) => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const trigger = event.target instanceof Element ? event.target.closest('[data-media-utility-open="1"]') : null;
        if (!trigger || !window.CorePines || typeof window.CorePines.openModal !== 'function') return;
        const src = frame.dataset.src || '';
        if (!frame.hasAttribute('src') && !src) return;
        event.preventDefault();
        if (!frame.hasAttribute('src')) frame.src = src;
        window.CorePines.openModal(modal, { initialFocus: '#media-utility-close' });
        requestAnimationFrame(syncFrame);
    });
})();
</script>
