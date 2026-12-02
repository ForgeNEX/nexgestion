<script data-fragment-script="gtinv-precios">
(() => {
    // Catálogo: PVP ⇄ margen sobre el coste (delegado en document: HTMX reemplaza el DOM).
    if (window.__gtinvPreciosInit) return;
    window.__gtinvPreciosInit = true;
    const num = (v) => {
        let t = String(v || '').replace(/[\s€%]/g, '');
        if (t.includes(',') && t.includes('.')) t = t.lastIndexOf(',') > t.lastIndexOf('.') ? t.replace(/\./g, '').replace(',', '.') : t.replace(/,/g, '');
        else t = t.replace(',', '.');
        const n = parseFloat(t);
        return Number.isFinite(n) ? n : null;
    };
    const fmt = (n) => String(Math.round(n * 100) / 100).replace('.', ',');
    document.addEventListener('input', (ev) => {
        const el = ev.target instanceof Element ? ev.target : null;
        const form = el ? el.closest('form[data-gtcat-precio]') : null;
        if (!form) return;
        const coste = form.querySelector('[data-gtcat-coste]');
        const margen = form.querySelector('[data-gtcat-margen]');
        const pvp = form.querySelector('[data-gtcat-pvp]');
        if (!coste || !margen || !pvp) return;
        const c = num(coste.value);
        if (!c || c <= 0) return;
        if (el === pvp) {
            const p = num(pvp.value);
            if (p !== null) margen.value = fmt((p / c - 1) * 100);
        } else if (el === margen || el === coste) {
            const m = num(margen.value);
            if (m !== null) pvp.value = fmt(c * (1 + m / 100));
        }
    });
})();
</script>
