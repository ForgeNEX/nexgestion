<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

?>
<div id="core-media-picker-modal" data-core-pines-modal-root="1" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide core-pines-modal--media">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section class="core-pines-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="core-media-picker-title" tabindex="-1" data-core-pines-modal-dialog="1">
            <header class="core-pines-modal__header">
                <div>
                    <p class="core-pines-modal__eyebrow">Medios</p>
                    <h3 id="core-media-picker-title" class="core-pines-modal__title">Seleccionar archivo</h3>
                    <p id="core-media-picker-target-label" class="core-pines-modal__description">Archivos</p>
                </div>
                <button type="button" id="core-media-picker-close" data-core-pines-modal-close="1" class="core-pines-modal__close rounded-md px-3 py-2 text-sm font-semibold" aria-label="Cerrar selector de archivos">Cerrar</button>
            </header>

            <div class="core-pines-modal__body core-media-picker-modal__body">
                <iframe id="core-media-picker-elfinder-frame" src="about:blank" class="core-media-picker-modal__frame" loading="lazy" title="Selector de archivos"></iframe>
            </div>
        </section>
    </div>
</div>

<script>
(() => {
    const modal = document.getElementById('core-media-picker-modal');
    if (!modal) return;
    if (window.__coreMediaPicker && typeof window.__coreMediaPicker.destroy === 'function') {
        window.__coreMediaPicker.destroy();
    }

    const labelNode = document.getElementById('core-media-picker-target-label');
    const elfinderFrame = document.getElementById('core-media-picker-elfinder-frame');
    const resolveUrl = 'router.php?view=media&action=resolve_from_path';
    let state = {
        targetInputId: '',
        targetLabel: 'Archivos',
        entityType: '',
        entityId: 0,
        lockContext: false,
        folder: '',
        lockFolder: false
    };

    let isOpen = false;
    const notifyClosed = () => {
        if (!isOpen) return;
        isOpen = false;
        window.dispatchEvent(new CustomEvent('core:media-picker:closed'));
    };
    const close = () => {
        if (modal.hidden) return;
        if (window.CorePines && typeof window.CorePines.closeModal === 'function') {
            window.CorePines.closeModal(modal);
            return;
        }
        modal.hidden = true;
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        notifyClosed();
    };
    const open = async (detail = {}) => {
        state = {
            targetInputId: String(detail?.targetInputId || '').trim(),
            targetLabel: String(detail?.targetLabel || 'Archivos').trim() || 'Archivos',
            entityType: String(detail?.entityType || '').trim(),
            entityId: Math.max(0, parseInt(String(detail?.entityId || '0'), 10) || 0),
            lockContext: !!detail?.lockContext,
            folder: String(detail?.folder || '').trim().replace(/^\/+|\/+$/g, ''),
            lockFolder: !!detail?.lockFolder
        };
        if (labelNode) labelNode.textContent = state.targetLabel;
        isOpen = true;
        if (window.CorePines && typeof window.CorePines.openModal === 'function') {
            window.CorePines.openModal(modal, { initialFocus: '#core-media-picker-close' });
        } else {
            modal.hidden = false;
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
        }
        const frameUrl = new URL('elfinder_host.php', window.location.href);
        frameUrl.searchParams.set('picker', '1');
        if (state.lockContext && state.entityType && state.entityId > 0) {
            frameUrl.searchParams.set('entity_type', state.entityType);
            frameUrl.searchParams.set('entity_id', String(state.entityId));
            frameUrl.searchParams.set('lock_context', '1');
        }
        if (state.folder !== '') {
            frameUrl.searchParams.set('folder', state.folder);
            frameUrl.searchParams.set('lock_folder', state.lockFolder ? '1' : '0');
        }
        if (elfinderFrame instanceof HTMLIFrameElement) {
            elfinderFrame.src = frameUrl.toString();
        }
    };

    const emitPicked = (mediaId, mediaMeta = null) => {
        if (mediaId <= 0) return;
        if (!state.targetInputId) { close(); return; }
        const input = document.getElementById(state.targetInputId);
        if (!input) return;
        input.value = String(mediaId);
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
        window.dispatchEvent(new CustomEvent('core:media-picker:selected', {
            detail: { targetInputId: state.targetInputId, mediaId, mediaMeta: mediaMeta || null }
        }));
        close();
    };

    const onFrameMessage = async (event) => {
        const data = event?.data;
        if (!data || data.type !== 'nexgestion:elfinder:file') return;
        try {
            const file = data.file || null;
            const candidate = String(file?.url || file?.path || '');
            if (candidate === '') return;
            const fd = new FormData();
            fd.append('path', candidate);
            if (state.entityType) fd.append('entity_type', state.entityType);
            if (state.entityId > 0) fd.append('entity_id', String(state.entityId));
            const response = await fetch(resolveUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
            const payload = await response.json();
            if (!response.ok || !payload || payload.ok !== true) {
                throw new Error((payload && payload.error) ? payload.error : 'No se pudo seleccionar el archivo.');
            }
            const mediaId = parseInt(String(payload?.media?.id || '0'), 10) || 0;
            emitPicked(mediaId, payload?.media || null);
        } catch (error) {
            alert((error && error.message) ? error.message : 'No se pudo seleccionar el archivo.');
        }
    };

    const onOpen = (event) => open(event.detail || {});
    const onTrigger = (event) => {
        const target = event.target instanceof Element
            ? event.target.closest('[data-core-media-picker-open="1"]')
            : null;
        if (!(target instanceof HTMLElement)) return;
        const entityType = String(target.dataset.coreMediaEntityType || '').trim();
        const entityId = Math.max(0, parseInt(String(target.dataset.coreMediaEntityId || '0'), 10) || 0);
        if (entityType === '' || entityId <= 0) return;
        event.preventDefault();
        open({
            entityType,
            entityId,
            lockContext: true,
            targetLabel: String(target.dataset.coreMediaTargetLabel || target.getAttribute('title') || 'Archivos').trim() || 'Archivos',
        });
    };
    const observer = new MutationObserver(() => {
        if (modal.hidden) notifyClosed();
    });
    observer.observe(modal, { attributes: true, attributeFilter: ['hidden'] });

    window.addEventListener('core:media-picker:open', onOpen);
    window.addEventListener('message', onFrameMessage);
    document.addEventListener('click', onTrigger);

    window.__coreMediaPicker = {
        destroy: () => {
            window.removeEventListener('core:media-picker:open', onOpen);
            window.removeEventListener('message', onFrameMessage);
            document.removeEventListener('click', onTrigger);
            observer.disconnect();
        },
    };
    window.coreOpenMediaPicker = (detail = {}) => {
        const d = Object.assign({}, detail || {});
        if (!('lockContext' in d) && d.entityType && Number(d.entityId || 0) > 0) {
            d.lockContext = true;
        }
        window.dispatchEvent(new CustomEvent('core:media-picker:open', { detail: d }));
    };
})();
</script>
