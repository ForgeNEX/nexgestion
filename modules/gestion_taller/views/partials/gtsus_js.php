<?php
/**
 * Sustitución coche · JS común de la sección (ficha y ajustes):
 *  - recuadros de firma `[data-gtsus-firma]` (signature_pad del core) → input oculto;
 *  - imprimir `[data-gtsus-imprimir]`: ventana aparte con el `<template data-gtsus-documento>`;
 *  - al elegir una orden se selecciona su cliente, y al elegir el coche se proponen sus km.
 * Se enlaza por elemento (dataset) y el delegado de impresión lleva versión,
 * porque la shell del CRM no se recarga al navegar.
 */
require_once __DIR__ . '/../../lib/sustitucion.php';
?>
<script src="<?php echo s(app_path('assets/vendor/signature_pad/signature_pad.umd.min.js?v=1')); ?>"></script>
<script data-fragment-script="gtsus-js">
(() => {
    const VERSION = '2';
    const css = <?php echo json_encode(gtsus_css(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    // La librería del recuadro (signature_pad) llega por <script src> y, al entrar navegando por el CRM (htmx),
    // puede tardar más que este script: se espera a que esté (hasta 15 s) antes de activar el recuadro.
    const conFirma = (cb) => { if (window.SignaturePad) { cb(); return; } let n = 0; const t = setInterval(() => { if (window.SignaturePad) { clearInterval(t); cb(); } else if (++n > 150) { clearInterval(t); } }, 100); };
    conFirma(() => document.querySelectorAll('[data-gtsus-firma]').forEach((box) => {
        if (box.dataset.gtsusBound === VERSION) return;
        box.dataset.gtsusBound = VERSION;
        const canvas = box.querySelector('[data-gtsus-firma-canvas]');
        const dato = box.querySelector('[data-gtsus-firma-dato]');
        if (!(canvas instanceof HTMLCanvasElement) || !(dato instanceof HTMLInputElement)) return;
        const ajustar = () => {
            const r = Math.max(window.devicePixelRatio || 1, 1);
            const rect = canvas.getBoundingClientRect();
            canvas.width = Math.max(1, Math.floor(rect.width * r));
            canvas.height = Math.max(1, Math.floor(rect.height * r));
            const ctx = canvas.getContext('2d');
            if (ctx) ctx.scale(r, r);
        };
        ajustar();
        const pad = new window.SignaturePad(canvas, { backgroundColor: 'rgb(255,255,255)', penColor: 'rgb(15,23,42)' });
        const sync = () => { dato.value = pad.isEmpty() ? '' : pad.toDataURL('image/png'); };
        ['pointerup', 'mouseup', 'touchend', 'mouseleave'].forEach((t) => canvas.addEventListener(t, () => setTimeout(sync, 0)));
        box.querySelector('[data-gtsus-firma-limpiar]')?.addEventListener('click', () => { pad.clear(); dato.value = ''; });
        const form = box.closest('form');
        form?.addEventListener('submit', sync, true);
        form?.addEventListener('htmx:configRequest', (ev) => { sync(); if (ev.detail && ev.detail.parameters) ev.detail.parameters[dato.name] = dato.value; });
    }));

    document.querySelectorAll('[data-gtsus-form]').forEach((form) => {
        if (form.dataset.gtsusBound === VERSION) return;
        form.dataset.gtsusBound = VERSION;
        const orden = form.querySelector('select[name="work_order_id"]');
        const cliente = form.querySelector('select[name="client_id"]');
        orden?.addEventListener('change', () => {
            const c = orden.selectedOptions[0]?.getAttribute('data-cliente') || '';
            if (c && cliente && cliente.value !== c) {
                cliente.value = c;
                cliente.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
        // Opción elegida resaltada aunque el CSS del core no traiga la variante has-[:checked].
        const marcar = () => form.querySelectorAll('[role="radiogroup"] input[type="radio"]').forEach((r) => {
            const l = r.closest('label');
            if (l) ['border-tertiary/50', 'bg-tertiary/10', 'text-tertiary'].forEach((c) => l.classList.toggle(c, r.checked));
        });
        form.addEventListener('change', (ev) => { if (ev.target instanceof HTMLInputElement && ev.target.type === 'radio') marcar(); });
        marcar();
        const veh = form.querySelector('select[name="vehicle_id"]');
        const km = form.querySelector('[data-gtsus-km]');
        veh?.addEventListener('change', () => {
            const k = parseInt(veh.selectedOptions[0]?.getAttribute('data-km') || '0', 10);
            if (km instanceof HTMLInputElement && km.value.trim() === '' && k > 0) km.value = String(k);
        });
    });

    if (window.__gtsusPrintVersion === VERSION) return;
    if (window.__gtsusPrintOff) window.__gtsusPrintOff();
    window.__gtsusPrintVersion = VERSION;
    const imprimir = (ev) => {
        const b = ev.target instanceof Element ? ev.target.closest('[data-gtsus-imprimir]') : null;
        if (!b) return;
        const tpl = document.querySelector('template[data-gtsus-documento]');
        const w = window.open('', '_blank');
        if (!tpl || !w) return;
        // Sin etiqueta de título literal: htmx la tomaría como título de la pestaña del CRM.
        w.document.write('<!doctype html><html lang="es"><head><meta charset="utf-8"><style>' + css + '</style></head><body>' + tpl.innerHTML + '</body></html>');
        w.document.close();
        w.document.title = 'Cesión de vehículo de sustitución';
        w.focus();
        setTimeout(() => w.print(), 300);
    };
    document.addEventListener('click', imprimir);
    window.__gtsusPrintOff = () => document.removeEventListener('click', imprimir);
})();
</script>
