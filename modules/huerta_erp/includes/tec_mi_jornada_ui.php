<?php
/** Estilos y JS de la vista tec_mi_jornada (app móvil del técnico). */

declare(strict_types=1);

require_once __DIR__ . '/tec_ui.php';

if (defined('TEC_MJ_UI_LOADED')) {
    return;
}
define('TEC_MJ_UI_LOADED', 1);


function tec_mj_vista_estilos(bool $ocultarSecciones): void
{
    ?>
<style>
<?php if ($ocultarSecciones): ?>[data-tec-view="tec_mi_jornada"] > .tec-sections{display:none}
<?php endif; ?>
@media (max-width:768px){[data-tec-view="tec_mi_jornada"] > .tec-sections{display:none}}
[data-module-root="huerta_erp"] .tec-mj{max-width:640px;margin:0 auto;display:flex;flex-direction:column;gap:12px}
[data-module-root="huerta_erp"] .tec-mj input,[data-module-root="huerta_erp"] .tec-mj select,[data-module-root="huerta_erp"] .tec-mj textarea{font-size:16px}
[data-module-root="huerta_erp"] .tec-mj .tec-card{padding:14px}
[data-module-root="huerta_erp"] .tec-mj-gestor{max-width:640px;margin:0 auto}
[data-module-root="huerta_erp"] .tec-mj-vacio{max-width:560px;margin:0 auto;text-align:center;padding:28px 20px}
[data-module-root="huerta_erp"] .tec-mj-vacio h2{font-size:18px;font-weight:800;margin:8px 0}
[data-module-root="huerta_erp"] .tec-mj-vacio p{font-size:14px;line-height:1.5;margin:8px 0;opacity:.85}
[data-module-root="huerta_erp"] .tec-mj-ico-xl{width:44px;height:44px;opacity:.5}
[data-module-root="huerta_erp"] .tec-mj-vacio__ico{display:flex;justify-content:center}
[data-module-root="huerta_erp"] .tec-mj-head{display:flex;flex-direction:column;gap:10px}
[data-module-root="huerta_erp"] .tec-mj-head__row{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap}
[data-module-root="huerta_erp"] .tec-mj-head__who{display:flex;align-items:center;gap:8px;font-size:15px;min-width:0}
[data-module-root="huerta_erp"] .tec-mj-puntos__txt{font-size:14px}
[data-module-root="huerta_erp"] .tec-mj-puntos__txt [data-mj-puntos]{font-size:22px;font-weight:800}
[data-module-root="huerta_erp"] .tec-mj-bar{height:10px;border-radius:999px;background:rgba(100,116,139,.18);overflow:hidden;margin-top:6px}
[data-module-root="huerta_erp"] .tec-mj-bar span{display:block;height:100%;background:#16a34a;border-radius:999px;transition:width .3s}
[data-module-root="huerta_erp"] .tec-mj-full{width:100%;justify-content:center}
[data-module-root="huerta_erp"] .tec-mj-btn-lg{min-height:46px;min-width:46px;font-size:15px}
[data-module-root="huerta_erp"] .tec-mj-btn-xl{min-height:56px;font-size:17px}
[data-module-root="huerta_erp"] .tec-mj-big{min-height:52px;font-size:18px!important}
[data-module-root="huerta_erp"] .tec-mj-center{text-align:center}
[data-module-root="huerta_erp"] .tec-mj-mt{margin-top:12px}
[data-module-root="huerta_erp"] .tec-mj-mono{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-weight:700;letter-spacing:.02em;word-break:break-all}
/* Pestañas fijas */
[data-module-root="huerta_erp"] .tec-mj-tabs{position:sticky;top:0;z-index:25;display:grid;grid-template-columns:repeat(4,1fr);gap:4px;padding:4px;border-radius:14px;background:var(--color-surface,#fff);border:1px solid rgba(100,116,139,.2);box-shadow:0 4px 14px rgba(15,23,42,.08)}
[data-module-root="huerta_erp"] .tec-mj-tab{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;min-height:54px;border-radius:10px;font-size:12px;font-weight:700}
[data-module-root="huerta_erp"] .tec-mj-tab[aria-selected="true"]{background:rgba(37,99,235,.1);color:#1d4ed8}
[data-module-root="huerta_erp"] .tec-mj-tab__ico{width:22px;height:22px}
[data-module-root="huerta_erp"] .tec-mj-tab__n{position:absolute;top:4px;right:8px;min-width:18px;height:18px;padding:0 5px;border-radius:999px;background:#dc2626;color:#fff;font-size:11px;line-height:18px;text-align:center}
[data-module-root="huerta_erp"] .tec-mj-tab__n--soft{background:rgba(100,116,139,.25);color:inherit}
[data-module-root="huerta_erp"] .tec-mj-subtab .tec-mj-tab__n{position:static;display:inline-block;margin-left:4px}
[data-module-root="huerta_erp"] .tec-mj-panel{display:flex;flex-direction:column;gap:12px}
[data-module-root="huerta_erp"] .tec-mj-sub{display:grid;grid-template-columns:repeat(3,1fr);gap:4px;padding:4px;border-radius:12px}
[data-module-root="huerta_erp"] .tec-mj-subtab{min-height:44px;border-radius:9px;font-size:14px;font-weight:700}
[data-module-root="huerta_erp"] .tec-mj-subtab[aria-selected="true"]{background:var(--color-surface,#fff);box-shadow:0 1px 3px rgba(0,0,0,.12)}
/* Producción */
[data-module-root="huerta_erp"] .tec-mj-prod{display:flex;flex-direction:column;gap:10px}
[data-module-root="huerta_erp"] .tec-mj-step{display:flex;align-items:center;gap:8px;font-size:15px;font-weight:800;margin:0}
[data-module-root="huerta_erp"] .tec-mj-step__n{display:inline-flex;width:24px;height:24px;border-radius:999px;align-items:center;justify-content:center;background:#0f172a;color:#fff;font-size:13px}
[data-module-root="huerta_erp"] .tec-mj-idrow{display:flex;gap:8px;align-items:stretch}
[data-module-root="huerta_erp"] .tec-mj-idrow > input{flex:1;min-width:0}
[data-module-root="huerta_erp"] .tec-mj-sug{display:flex;flex-direction:column;gap:6px}
[data-module-root="huerta_erp"] .tec-mj-chips{display:flex;gap:6px;overflow-x:auto;padding-bottom:4px;-webkit-overflow-scrolling:touch;scrollbar-width:thin}
[data-module-root="huerta_erp"] .tec-mj-chip{flex:none;display:flex;flex-direction:column;align-items:flex-start;min-height:46px;padding:6px 10px;border-radius:10px;border:1px solid rgba(100,116,139,.25);border-left:4px solid var(--tec-orden-color,#64748b);text-align:left}
[data-module-root="huerta_erp"] .tec-mj-chip__cod{font-family:ui-monospace,Menlo,monospace;font-weight:700;font-size:13px}
[data-module-root="huerta_erp"] .tec-mj-chip__sub{font-size:11px;opacity:.7}
[data-module-root="huerta_erp"] .tec-mj-tipos{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
[data-module-root="huerta_erp"] .tec-mj-tipo{display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:60px;padding:6px 4px;border-radius:12px;border:1.5px solid rgba(100,116,139,.3);text-align:center;line-height:1.15}
[data-module-root="huerta_erp"] .tec-mj-tipo__lbl{font-weight:800;font-size:13px;letter-spacing:.01em}
[data-module-root="huerta_erp"] .tec-mj-tipo__sub{font-size:10.5px;opacity:.65;margin-top:3px}
[data-module-root="huerta_erp"] .tec-mj-tipo[aria-checked="true"]{border-color:#1d4ed8;background:rgba(37,99,235,.12);color:#1e3a8a;box-shadow:0 0 0 2px rgba(37,99,235,.35)}
[data-module-root="huerta_erp"] .tec-mj-tipo--otros{border-style:dashed}
[data-module-root="huerta_erp"] .tec-mj-mas{border:1px solid rgba(100,116,139,.2);border-radius:12px;padding:0 12px}
[data-module-root="huerta_erp"] .tec-mj-mas summary{min-height:44px;display:flex;align-items:center;gap:6px;font-size:14px;font-weight:600;cursor:pointer}
[data-module-root="huerta_erp"] .tec-mj-mas__body{display:flex;flex-direction:column;gap:10px;padding:4px 0 12px}
[data-module-root="huerta_erp"] .tec-mj-stepper{display:grid;grid-template-columns:52px 1fr 52px;gap:6px;max-width:260px}
[data-module-root="huerta_erp"] .tec-mj-stepper--sm{grid-template-columns:46px 64px 46px;flex:none}
[data-module-root="huerta_erp"] .tec-mj-stepper--sm input{min-height:46px;padding:0 4px}
[data-module-root="huerta_erp"] .tec-mj-check,[data-module-root="huerta_erp"] .tec-mj-radio{display:flex;align-items:center;gap:10px;min-height:44px;font-size:15px}
[data-module-root="huerta_erp"] .tec-mj-radio{border:1px solid rgba(100,116,139,.25);border-radius:10px;padding:0 10px}
[data-module-root="huerta_erp"] .tec-mj-dia{display:flex;flex-wrap:wrap;gap:4px 16px}
/* Listas */
[data-module-root="huerta_erp"] .tec-mj-list{list-style:none;margin:0;padding:0;display:flex;flex-direction:column}
[data-module-root="huerta_erp"] .tec-mj-list > li{border-bottom:1px solid rgba(100,116,139,.14)}
[data-module-root="huerta_erp"] .tec-mj-list > li:last-child{border-bottom:0}
[data-module-root="huerta_erp"] .tec-mj-item{display:flex;align-items:center;gap:10px;padding:10px 0;min-height:52px}
[data-module-root="huerta_erp"] .tec-mj-list > li.tec-mj-item{padding:10px 0}
[data-module-root="huerta_erp"] .tec-mj-item--col{flex-direction:column;align-items:stretch}
[data-module-root="huerta_erp"] .tec-mj-item--check{cursor:pointer}
[data-module-root="huerta_erp"] .tec-mj-item__main{flex:1;min-width:0;display:flex;flex-direction:column;gap:2px;font-size:14px}
[data-module-root="huerta_erp"] .tec-mj-cb{width:24px!important;height:24px!important;flex:none}
[data-module-root="huerta_erp"] .tec-mj-checklist{max-height:320px;overflow-y:auto;border:1px solid rgba(100,116,139,.18);border-radius:10px;padding:0 10px}
[data-module-root="huerta_erp"] .tec-mj-qty{font-size:16px;white-space:nowrap}
[data-module-root="huerta_erp"] .tec-mj-2btn{display:grid;grid-template-columns:1fr 1fr;gap:8px}
[data-module-root="huerta_erp"] .tec-mj-2col{display:grid;grid-template-columns:1fr 1fr;gap:8px}
[data-module-root="huerta_erp"] .tec-mj-prow{display:flex;align-items:center;gap:10px;padding:10px 0;min-height:52px}
[data-module-root="huerta_erp"] .tec-mj-prow__tipo{font-weight:800;font-size:14px}
[data-module-root="huerta_erp"] .tec-mj-prow__pts{font-weight:800;white-space:nowrap;font-variant-numeric:tabular-nums}
[data-module-root="huerta_erp"] .tec-mj-form{display:flex;flex-direction:column;gap:8px}
[data-module-root="huerta_erp"] .tec-mj-file{font-size:14px;min-height:44px}
/* Órdenes */
[data-module-root="huerta_erp"] .tec-mj-orden{display:flex;flex-direction:column;gap:6px}
[data-module-root="huerta_erp"] .tec-mj-orden .tec-orden__linea{word-break:break-word}
[data-module-root="huerta_erp"] .tec-mj-orden__top{display:flex;justify-content:space-between;align-items:flex-start;gap:8px}
[data-module-root="huerta_erp"] .tec-mj-badges{display:flex;flex-wrap:wrap;gap:4px;margin-top:4px}
[data-module-root="huerta_erp"] .tec-mj-obs{margin-top:4px;padding:6px 8px;border-radius:8px;background:rgba(245,158,11,.1);font-size:12px}
[data-module-root="huerta_erp"] .tec-mj-acts{display:grid;grid-auto-flow:column;grid-auto-columns:minmax(0,1fr);gap:6px;margin-top:4px}
[data-module-root="huerta_erp"] .tec-mj-actbtn{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;height:auto;min-height:58px;padding:6px 2px;font-size:12px;line-height:1.1;white-space:nowrap}
[data-module-root="huerta_erp"] .tec-mj-actbtn .tec-ico{width:20px;height:20px}
[data-module-root="huerta_erp"] .tec-mj-filebtn{position:relative;overflow:hidden;cursor:pointer}
[data-module-root="huerta_erp"] .tec-mj-filebtn input[type=file]{position:absolute;inset:0;opacity:0;width:100%;height:100%;cursor:pointer}
[data-module-root="huerta_erp"] .tec-mj-filebtn [data-mj-file-name]{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:80%}
[data-module-root="huerta_erp"] .tec-mj-estados{display:grid;grid-template-columns:repeat(3,1fr);gap:4px;padding:4px;border-radius:12px;background:rgba(100,116,139,.1);margin-top:4px}
[data-module-root="huerta_erp"] .tec-mj-estado-btn{min-height:44px;border-radius:9px;font-size:14px;font-weight:700}
[data-module-root="huerta_erp"] .tec-mj-estado-btn[aria-pressed="true"]{background:var(--color-surface,#fff);box-shadow:0 1px 3px rgba(0,0,0,.15);color:#15803d}
[data-module-root="huerta_erp"] .tec-mj-parte{border-top:1px solid rgba(100,116,139,.18);margin-top:4px}
[data-module-root="huerta_erp"] .tec-mj-parte summary{min-height:46px;display:flex;align-items:center;gap:8px;font-weight:700;font-size:14px;cursor:pointer}
[data-module-root="huerta_erp"] .tec-mj-parte__body{display:flex;flex-direction:column;gap:16px;padding-bottom:6px}
[data-module-root="huerta_erp"] .tec-mj-sub2{display:flex;align-items:center;gap:6px;font-weight:800;font-size:13px;text-transform:uppercase;letter-spacing:.03em;opacity:.8}
[data-module-root="huerta_erp"] .tec-mj-canvas{width:100%;height:200px;border:2px dashed rgba(100,116,139,.45);border-radius:12px;background:#fff;touch-action:none}
[data-module-root="huerta_erp"] .tec-mj-video{width:100%;max-height:60vh;border-radius:12px;background:#000}
[data-module-root="huerta_erp"] .tec-mj-geo{font-size:14px}
@media (max-width:640px){
  [data-module-root="huerta_erp"] .tec-mj .tec-modal{align-items:flex-end;padding:0}
  [data-module-root="huerta_erp"] .tec-mj .tec-modal__dialog{border-radius:18px 18px 0 0;max-height:92vh;overflow-y:auto}
  [data-module-root="huerta_erp"] .tec-mj .tec-card{border-radius:12px}
}
</style>
    <?php
}

function tec_mj_vista_script(bool $conTecnico): void
{
    ?>
<script data-fragment-script="huerta-tec_mi_jornada">
(function () {
    var root = document.querySelector('[data-mj-root]');
    if (!root || root.dataset.init === '1') { return; }
    root.dataset.init = '1';
    function $(sel, ctx) { return (ctx || root).querySelector(sel); }
    function $$(sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); }
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
    function num(n) { n = Number(n) || 0; return (Math.round(n * 100) / 100).toLocaleString('es-ES'); }
    function toast(m, t) { if (window.tecToast) { window.tecToast(m, t); } }
    function post(url, data) { return window.tecPost ? window.tecPost(url, data) : Promise.reject(); }
    var tones = { pendiente: ['Pendiente', 'warning'], validado: ['Validada', 'success'], rechazado: ['Rechazada', 'danger'] };
    var badgeCls = { neutral: 'background:rgba(100,116,139,.15);color:#334155', info: 'background:#e0f2fe;color:#075985', success: 'background:#dcfce7;color:#166534', warning: 'background:#fef3c7;color:#92400e', danger: 'background:#fee2e2;color:#991b1b', special: 'background:#ede9fe;color:#5b21b6' };
    function badge(label, tone) {
        var tpl = document.querySelector('[data-mj-fichaje] span');
        var cls = tpl ? tpl.className : '';
        return '<span class="' + esc(cls) + '" style="' + (cls ? '' : 'border-radius:999px;padding:2px 8px;font-size:12px;font-weight:600;') + (badgeCls[tone] || badgeCls.neutral) + '">' + esc(label) + '</span>';
    }

    /* ── Pestañas (recordadas en la sesión del navegador) ── */
    var KEY = 'tecMjTab';
    function tab(k) {
        $$('[data-mj-tab]').forEach(function (b) { b.setAttribute('aria-selected', b.dataset.mjTab === k ? 'true' : 'false'); });
        $$('[data-mj-panel]').forEach(function (p) { p.hidden = p.dataset.mjPanel !== k; });
        try { sessionStorage.setItem(KEY, k); } catch (e) {}
    }
    function sub(k) {
        $$('[data-mj-sub]').forEach(function (b) { b.setAttribute('aria-selected', b.dataset.mjSub === k ? 'true' : 'false'); });
        $$('[data-mj-subpanel]').forEach(function (p) { p.hidden = p.dataset.mjSubpanel !== k; });
        try { sessionStorage.setItem(KEY + 'Sub', k); } catch (e) {}
    }
    var ini = root.dataset.mjTabInicial || '';
    try { ini = ini || sessionStorage.getItem(KEY) || 'produccion'; } catch (e) { ini = ini || 'produccion'; }
    if (!document.getElementById('mj-panel-' + ini)) { ini = 'produccion'; }
    tab(ini);
    try { var s0 = sessionStorage.getItem(KEY + 'Sub'); if (s0 && $('[data-mj-sub="' + s0 + '"]')) { sub(s0); } } catch (e) {}

    root.addEventListener('click', function (e) {
        var t = e.target.closest('[data-mj-tab]'); if (t) { tab(t.dataset.mjTab); window.scrollTo({ top: root.offsetTop - 8, behavior: 'smooth' }); return; }
        var sb = e.target.closest('[data-mj-sub]'); if (sb) { sub(sb.dataset.mjSub); return; }
    });

    /* ── Selector de técnico (gestor) ── */
    var selTec = document.querySelector('[data-mj-sel-tec]');
    if (selTec && !selTec.dataset.init) {
        selTec.dataset.init = '1';
        selTec.addEventListener('change', function () { var v = selTec.value; window.tecGo('router.php?view=tec_mi_jornada' + (v ? '&tecnico_id=' + encodeURIComponent(v) : '')); });
    }
    <?php if ($conTecnico): ?>

    /* ── Producción ── */
    var form = $('[data-mj-prod-form]');
    var inpCod = $('#mj-codigo');
    var inpAct = $('[data-mj-actividad]');
    var otrosBox = $('[data-mj-otros-box]');
    var selOtro = $('[data-mj-otro]');
    function elegirTipo(id) {
        var enHoja = false;
        $$('[data-mj-tipo]').forEach(function (b) { var on = String(b.dataset.mjTipo) === String(id); if (on) { enHoja = true; } b.setAttribute('aria-checked', on ? 'true' : 'false'); });
        var bOtros = $('[data-mj-otros]');
        if (!enHoja && id && selOtro && selOtro.querySelector('option[value="' + id + '"]')) {
            selOtro.value = String(id); if (otrosBox) { otrosBox.hidden = false; } if (bOtros) { bOtros.setAttribute('aria-checked', 'true'); }
        } else {
            if (bOtros) { bOtros.setAttribute('aria-checked', 'false'); } if (otrosBox && enHoja) { otrosBox.hidden = true; }
            if (!id && selOtro) { selOtro.value = ''; if (otrosBox) { otrosBox.hidden = true; } }
        }
        inpAct.value = (enHoja || (selOtro && selOtro.value === String(id))) ? String(id || '') : '';
    }
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-mj-tipo]'); if (b) { elegirTipo(b.dataset.mjTipo); return; }
        var o = e.target.closest('[data-mj-otros]');
        if (o) { $$('[data-mj-tipo]').forEach(function (x) { x.setAttribute('aria-checked', 'false'); }); o.setAttribute('aria-checked', 'true'); if (otrosBox) { otrosBox.hidden = false; } inpAct.value = selOtro ? selOtro.value : ''; if (selOtro) { selOtro.focus(); } return; }
        var u = e.target.closest('[data-mj-usar]'); if (u) { inpCod.value = u.dataset.mjUsar; var a = parseInt(u.dataset.mjAct || '0', 10); if (a) { elegirTipo(a); } return; }
        var po = e.target.closest('[data-mj-prod-orden]');
        if (po) { tab('produccion'); inpCod.value = po.dataset.mjProdOrden; var a2 = parseInt(po.dataset.mjAct || '0', 10); if (a2) { elegirTipo(a2); } window.scrollTo({ top: root.offsetTop, behavior: 'smooth' }); return; }
        var st = e.target.closest('[data-mj-step]');
        if (st) { var inp = st.parentNode.querySelector('input'); var v = (parseFloat(String(inp.value).replace(',', '.')) || 0) + parseInt(st.dataset.mjStep, 10); var mn = parseFloat(inp.min || '0'); var mx = inp.max !== '' ? parseFloat(inp.max) : 99999; inp.value = String(Math.max(mn, Math.min(mx, v))); inp.dispatchEvent(new Event('change', { bubbles: true })); return; }
    });
    if (selOtro) { selOtro.addEventListener('change', function () { inpAct.value = selOtro.value; }); }
    if (inpCod) {
        inpCod.addEventListener('input', function () { var p = inpCod.selectionStart; inpCod.value = inpCod.value.toUpperCase().replace(/\s+/g, ''); try { inpCod.setSelectionRange(p, p); } catch (e) {} });
    }
    var bPaste = $('[data-mj-paste]');
    if (bPaste && navigator.clipboard && navigator.clipboard.readText && window.isSecureContext) {
        bPaste.hidden = false;
        bPaste.addEventListener('click', function () { navigator.clipboard.readText().then(function (t) { inpCod.value = String(t || '').toUpperCase().replace(/\s+/g, '').slice(0, 80); inpCod.focus(); }).catch(function () { toast('No se pudo leer el portapapeles: mantén pulsado el campo y elige Pegar.', 'error'); }); });
    }
    var resumenMas = $('[data-mj-mas-resumen]');
    function resumir() {
        if (!resumenMas || !form) { return; }
        var c = form.querySelector('[name=cantidad]').value, f = form.querySelector('[name=festivo]').checked, d = (form.querySelector('[name=dia]:checked') || {}).value;
        var partes = []; if (c && c !== '1') { partes.push('× ' + c); } if (f) { partes.push('festivo'); } if (d === 'ayer') { partes.push('ayer'); }
        resumenMas.textContent = partes.length ? '(' + partes.join(', ') + ')' : '';
    }
    if (form) { form.addEventListener('change', resumir); resumir(); }

    function pintar(d) {
        if (!d || !d.ok) { return; }
        var ul = $('[data-mj-prod-list]'), vacio = $('[data-mj-prod-vacio]');
        if (ul) {
            ul.innerHTML = (d.produccion || []).map(function (p) {
                var t = tones[p.estado] || [p.estado, 'neutral'];
                return '<li class="tec-mj-prow"><div class="tec-mj-item__main"><div><span class="tec-mj-prow__tipo">' + esc(p.tipo) + '</span>' + (p.cantidad !== 1 ? ' × ' + num(p.cantidad) : '') + (p.festivo ? ' · festivo' : '') + '</div>' +
                    '<div class="tec-mj-mono" style="font-size:13px">' + esc(p.codigo || 'sin ID') + '</div><div class="tec-muted">' + esc(p.hora) + ' · ' + badge(t[0], t[1]) + (p.motivo ? ' ' + esc(p.motivo) : '') + '</div></div>' +
                    '<span class="tec-mj-prow__pts">' + num(p.puntos) + ' pt</span>' +
                    (p.borrable ? '<button type="button" class="<?= s(tec_btn('ghost', 'md', true)) ?> tec-mj-btn-lg" data-mj-borrar="' + p.id + '" aria-label="Borrar ' + esc(p.codigo) + '"><?= str_replace("'", "\\'", tec_icon('trash')) ?></button>' : '') + '</li>';
            }).join('');
            if (vacio) { vacio.hidden = (d.produccion || []).length > 0; }
        }
        $$('[data-mj-puntos]').forEach(function (n) { n.textContent = num(d.puntos); });
        $$('[data-mj-nreg]').forEach(function (n) { n.textContent = String((d.produccion || []).length); });
        var bar = $('[data-mj-bar]'); if (bar && d.objetivo > 0) { bar.style.width = Math.min(100, Math.round(d.puntos / d.objetivo * 100)) + '%'; }
        if (d.fichaje) { $$('[data-mj-fichaje]').forEach(function (n) { n.innerHTML = badge(d.fichaje.label + (d.fichaje.entrada ? ' · ' + d.fichaje.entrada : ''), d.fichaje.tone); }); }
        var nEnt = $('[data-mj-entrantes-n]'); if (nEnt) { nEnt.textContent = String(d.entrantes || 0); nEnt.hidden = !d.entrantes; }
        (d.ordenes || []).forEach(function (o) {
            $$('[data-mj-orden-id="' + o.id + '"]').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.mjEstado === o.estado ? 'true' : 'false'); });
        });
        // Las sugerencias de ID desaparecen al registrarlas.
        var hechos = {}; (d.produccion || []).forEach(function (p) { hechos[p.codigo] = 1; });
        $$('[data-mj-usar]').forEach(function (c) { if (hechos[c.dataset.mjUsar]) { c.remove(); } });
    }
    try { pintar(JSON.parse(($('[data-mj-datos]') || {}).textContent || '{}')); } catch (e) {}

    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault(); e.stopImmediatePropagation();
            if (!inpCod.value.trim()) { toast('Escribe o pega el ID de la orden.', 'error'); inpCod.focus(); return; }
            if (!inpAct.value) { toast('Elige el tipo de trabajo.', 'error'); return; }
            var btn = $('[data-mj-guardar]'); btn.disabled = true;
            var fd = new FormData(form); fd.set('festivo', form.querySelector('[name=festivo]').checked ? '1' : '0');
            post(root.dataset.mjUrlProd, fd).then(function (r) {
                btn.disabled = false;
                if (r && r.ok) {
                    toast(r.message || 'Guardado.', 'success'); pintar(r);
                    inpCod.value = ''; elegirTipo(''); form.querySelector('[name=cantidad]').value = '1'; var dh = form.querySelector('[name=dia][value=hoy]'); if (dh) { dh.checked = true; } resumir();
                    if (navigator.vibrate) { try { navigator.vibrate(60); } catch (x) {} }
                    try { form.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (x) {}
                } else { toast((r && (r.error || r.message)) || 'No se pudo guardar.', 'error'); }
            }).catch(function () { btn.disabled = false; toast('Sin conexión. No se ha guardado: vuelve a intentarlo.', 'error'); });
        }, true);
    }
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-mj-borrar]'); if (!b) { return; }
        window.tecConfirm('¿Borrar este registro de producción?', { tone: 'danger' }).then(function (ok) {
            if (!ok) { return; }
            post(root.dataset.mjUrlBorrar, { id: b.dataset.mjBorrar }).then(function (r) { if (r && r.ok) { toast(r.message, 'success'); pintar(r); } else { toast((r && r.error) || 'No se pudo borrar.', 'error'); } });
        });
    });

    /* ── Material: filtros, selección, traspasos ── */
    root.addEventListener('input', function (e) {
        var f = e.target.closest('[data-mj-filtro]'); if (!f) { return; }
        var q = f.value.trim().toUpperCase();
        $$('[data-mj-lista="' + f.dataset.mjFiltro + '"] > li').forEach(function (li) { li.hidden = q !== '' && (li.dataset.mjSerie || '').indexOf(q) < 0; });
    });
    function contarSel() { var n = $$('[data-mj-traspaso-form] input[name="equipos[]"]:checked').length; var el = $('[data-mj-sel-n]'); if (el) { el.textContent = '(' + n + (n === 1 ? ' elegido)' : ' elegidos)'); } }
    root.addEventListener('change', function (e) { if (e.target.matches('input[name="equipos[]"]')) { contarSel(); } });
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-mj-responder]'); if (!b) { return; }
        var acepta = b.dataset.mjResponder === 'aceptar';
        var go = function () {
            b.disabled = true;
            post(root.dataset.mjUrlResponder, { ids: b.dataset.mjIds, respuesta: b.dataset.mjResponder }).then(function (r) {
                b.disabled = false;
                if (r && r.ok) { toast(r.message, 'success'); window.tecReload(); } else { toast((r && r.error) || 'No se pudo.', 'error'); }
            });
        };
        if (acepta) { go(); } else { window.tecConfirm('¿Rechazar? El material vuelve a tu compañero.', { tone: 'danger' }).then(function (ok) { if (ok) { go(); } }); }
    });
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-mj-equipo]'); if (!b) { return; }
        var m = document.getElementById('m-mj-equipo');
        m.querySelector('[data-mj-eq-id]').value = b.dataset.mjEquipo;
        m.querySelector('[data-mj-eq-serie]').textContent = b.dataset.mjEquipoSerie;
        window.tecModal.open('m-mj-equipo');
    });
    var mEq = document.getElementById('m-mj-equipo');
    if (mEq) { mEq.addEventListener('change', function (e) { if (e.target.name === 'op') { var inst = e.target.value === 'instalar'; mEq.querySelector('[data-mj-eq-orden]').hidden = !inst; } }); }

    /* ── Estado de órdenes ── */
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-mj-estado]'); if (!b || b.getAttribute('aria-pressed') === 'true') { return; }
        var go = function () {
            b.disabled = true;
            post(root.dataset.mjUrlEstado, { orden_id: b.dataset.mjOrdenId, estado: b.dataset.mjEstado }).then(function (r) {
                b.disabled = false;
                if (r && r.ok) { toast(r.message, 'success'); window.tecReload(); } else { toast((r && r.error) || 'No se pudo.', 'error'); }
            });
        };
        if (b.dataset.mjEstado === 'en_curso') { go(); } else { window.tecConfirm('¿Marcar la orden como «' + b.textContent.trim() + '»?', { tone: 'primary' }).then(function (ok) { if (ok) { go(); } }); }
    });
    root.addEventListener('change', function (e) {
        if (e.target.type !== 'file') { return; }
        var lb = e.target.closest('.tec-mj-filebtn'); var n = lb ? lb.querySelector('[data-mj-file-name]') : null;
        if (n) { n.textContent = e.target.files && e.target.files[0] ? '✓ ' + e.target.files[0].name : 'Hacer o elegir foto'; }
    });
    // Hora actual por defecto en la llegada de la visita + posición en el parte.
    $$('[data-mj-ahora]').forEach(function (i) { if (!i.value) { var d = new Date(); i.value = ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2); } });

    /* ── Firma ── */
    var cv = $('[data-mj-canvas]'), ctx = cv ? cv.getContext('2d') : null, trazo = false, hay = false;
    function limpiar() { if (!ctx) { return; } ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, cv.width, cv.height); hay = false; $('[data-mj-firma-data]').value = ''; }
    function pt(e) { var r = cv.getBoundingClientRect(); return { x: (e.clientX - r.left) * cv.width / r.width, y: (e.clientY - r.top) * cv.height / r.height }; }
    if (cv) {
        limpiar(); ctx.lineWidth = 3; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#0f172a';
        cv.addEventListener('pointerdown', function (e) { e.preventDefault(); trazo = true; try { cv.setPointerCapture(e.pointerId); } catch (x) {} var p = pt(e); ctx.beginPath(); ctx.moveTo(p.x, p.y); });
        cv.addEventListener('pointermove', function (e) { if (!trazo) { return; } var p = pt(e); ctx.lineTo(p.x, p.y); ctx.stroke(); hay = true; });
        var fin = function () { if (!trazo) { return; } trazo = false; if (hay) { $('[data-mj-firma-data]').value = cv.toDataURL('image/png'); } };
        cv.addEventListener('pointerup', fin); cv.addEventListener('pointercancel', fin); cv.addEventListener('pointerleave', fin);
        $('[data-mj-firma-borrar]').addEventListener('click', limpiar);
    }
    root.addEventListener('click', function (e) {
        var b = e.target.closest('[data-mj-firmar]'); if (!b) { return; }
        limpiar(); $('[data-mj-firma-orden]').value = b.dataset.mjFirmar; $('[data-mj-firma-cod]').textContent = b.dataset.mjFirmarCod;
        window.tecModal.open('m-mj-firma');
    });

    /* ── Escáner (BarcodeDetector) ── */
    var scan = { stream: null, timer: null };
    function pararScan() { if (scan.timer) { clearInterval(scan.timer); scan.timer = null; } if (scan.stream) { scan.stream.getTracks().forEach(function (t) { t.stop(); }); scan.stream = null; } }
    if ('BarcodeDetector' in window && navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.isSecureContext) {
        $$('[data-mj-scan]').forEach(function (b) { b.hidden = false; });
        root.addEventListener('click', function (e) {
            var b = e.target.closest('[data-mj-scan]'); if (!b) { return; }
            var destino = document.getElementById(b.dataset.mjScan), marcar = b.dataset.mjScanMarcar === '1';
            var video = $('[data-mj-video]'), msg = $('[data-mj-scan-msg]'); msg.textContent = 'Buscando código…';
            window.tecModal.open('m-mj-scan');
            var det; try { det = new window.BarcodeDetector(); } catch (x) { msg.textContent = 'Este móvil no puede leer códigos.'; return; }
            navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (st) {
                scan.stream = st; video.srcObject = st; video.play();
                scan.timer = setInterval(function () {
                    if (document.getElementById('m-mj-scan').hidden) { pararScan(); return; }
                    det.detect(video).then(function (cods) {
                        if (!cods || !cods.length) { return; }
                        var v = String(cods[0].rawValue || '').trim().toUpperCase(); if (!v) { return; }
                        pararScan(); window.tecModal.close('m-mj-scan');
                        destino.value = v; destino.dispatchEvent(new Event('input', { bubbles: true }));
                        if (marcar) {
                            var li = root.querySelector('[data-mj-lista="pasar"] > li[data-mj-serie-exacta="' + v.replace(/"/g, '') + '"]');
                            if (li) { var cb = li.querySelector('input[type=checkbox]'); cb.checked = true; contarSel(); destino.value = ''; destino.dispatchEvent(new Event('input', { bubbles: true })); toast('Marcado ' + v, 'success'); }
                            else { toast(v + ' no está en tu furgoneta.', 'error'); }
                        }
                    }).catch(function () {});
                }, 350);
            }).catch(function () { msg.textContent = 'Sin permiso para la cámara. Escribe el nº de serie a mano.'; });
        });
        document.getElementById('m-mj-scan').addEventListener('click', function (e) { if (e.target.closest('[data-mj-scan-cerrar]') || e.target.id === 'm-mj-scan') { pararScan(); } });
    }

    /* ── Refresco periódico sin recargar ── */
    if (window.__tecMjTimer) { clearInterval(window.__tecMjTimer); }
    window.__tecMjTimer = setInterval(function () {
        var r = document.querySelector('[data-mj-root]');
        if (!r) { clearInterval(window.__tecMjTimer); window.__tecMjTimer = null; return; }
        if (document.hidden) { return; }
        window.tecGet(r.dataset.mjUrlDatos).then(pintar).catch(function () {});
    }, 60000);

    /* ── GPS: posición cada 2 min como mucho mientras la vista está abierta ── */
    var geoEstado = $('[data-mj-geo-estado]');
    function geoTxt(t) { if (geoEstado) { geoEstado.textContent = t; } }
    if (root.dataset.mjGeo === '1') {
        if (!window.isSecureContext) { geoTxt('⚠ El navegador solo da el GPS en conexión segura (https). Avisa a la oficina.'); }
        else if (!navigator.geolocation) { geoTxt('Este navegador no tiene GPS.'); }
        else {
            var G = window.__tecMjGeo || (window.__tecMjGeo = { id: null, last: 0, lat: null, lng: null, err: null });
            var enviar = function (pos) {
                var r = document.querySelector('[data-mj-root]');
                if (!r) { if (G.id !== null) { navigator.geolocation.clearWatch(G.id); G.id = null; } return; }
                G.lat = pos.coords.latitude; G.lng = pos.coords.longitude; G.err = null;
                $$('[data-mj-geo-form]', r).forEach(function (f) { f.querySelector('[name=lat]').value = G.lat; f.querySelector('[name=lng]').value = G.lng; });
                if (Date.now() - G.last < 120000) { return; }
                G.last = Date.now();
                window.tecPost(r.dataset.mjUrlPosicion, { lat: G.lat, lng: G.lng, precision: Math.round(pos.coords.accuracy || 0) }).then(function (res) {
                    var el = document.querySelector('[data-mj-geo-estado]'); if (el && res && res.ok) { var d = new Date(); el.textContent = '✓ Ubicación enviada a las ' + ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2) + ' (±' + Math.round(pos.coords.accuracy || 0) + ' m).'; }
                }).catch(function () {});
            };
            var fallo = function (err) {
                G.err = err.code;
                var el = document.querySelector('[data-mj-geo-estado]');
                if (el) { el.textContent = err.code === 1 ? '⚠ Has denegado el permiso de ubicación. Actívalo en los ajustes del navegador para que la oficina te vea en el mapa.' : 'No se pudo obtener la ubicación (' + (err.message || 'sin señal') + ').'; }
            };
            if (G.id === null) { G.id = navigator.geolocation.watchPosition(enviar, fallo, { enableHighAccuracy: true, maximumAge: 60000, timeout: 30000 }); geoTxt('Esperando señal GPS…'); }
            else if (G.err === 1) { fallo({ code: 1 }); }
            else if (G.lat !== null) { geoTxt('✓ Compartiendo ubicación (última ' + (G.last ? new Date(G.last).toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit' }) : '—') + ').'); $$('[data-mj-geo-form]').forEach(function (f) { f.querySelector('[name=lat]').value = G.lat; f.querySelector('[name=lng]').value = G.lng; }); }
        }
    }
    <?php endif; ?>
})();
</script>
    <?php
}
