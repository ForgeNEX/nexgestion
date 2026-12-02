<?php
/**
 * JS compartido de la lista de espera (lista y ficha), delegado en `document` e
 * inicializado una sola vez aunque el fragmento se reejecute tras cada swap.
 *
 * - `form[data-gtlev-form]`: al enviar, el botón `[data-gtlev-busy]` pasa a
 *   «Guardando…», se deshabilita (evita el doble envío) y avisa de inmediato;
 *   al volver con error se restaura. El resultado lo confirma el toast global.
 * - `[data-gtlev-toggle="<id>"]`: muestra/oculta un panel por id sin mover los
 *   botones de la barra (p. ej. el motivo del descarte).
 * - Vuelta desde una recepción abandonada (marca `gtlevRecepcionSalida`): devuelve la
 *   entrada y refresca la vista.
 */
?>
<script data-fragment-script="gtlev-acciones">(function(){
/* Se salió de una recepción de la lista de espera cargando otra página (Atrás, enlace…): esta
   lista/ficha pudo pintarse antes de que llegara el aviso. Se devuelve la entrada (idempotente) y
   se vuelve a pedir la vista para que ya aparezca. La marca es por pestaña (sessionStorage). */
if (!window.__gtlevRecuperar) {
    window.__gtlevRecuperar = function(){
        var id = '';
        try { id = sessionStorage.getItem('gtlevRecepcionSalida') || ''; sessionStorage.removeItem('gtlevRecepcionSalida'); } catch (e) { id = ''; }
        if (!id || !window.fetch) return;
        var fd = new FormData(); fd.append('id', id); fd.append('ajax', '1');
        fetch('router.php?view=gtlev_lista&action=lev_devolver&ajax=1', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } })
            .then(function(r){ return r.ok ? r.json() : null; })
            .then(function(j){ if (j && j.ok && window.htmx && /\/admin\.php$/.test(location.pathname) && /[?&]view=gtlev_/.test(location.search)) window.htmx.ajax('GET', 'router.php' + location.search, { target: '#main-content', swap: 'innerHTML' }); })
            .catch(function(){});
    };
    window.addEventListener('pageshow', function(e){ if (e.persisted) window.__gtlevRecuperar(); });
}
window.__gtlevRecuperar();
if (window.__gtlevAccionesInit === 1) return;
window.__gtlevAccionesInit = 1;
function boton(form){ return form ? form.querySelector('[data-gtlev-busy]') : null; }
function ocupar(form){
    var b = boton(form);
    if (!b || b.getAttribute('aria-busy') === 'true') return;
    b.setAttribute('data-gtlev-texto', b.innerHTML);
    b.textContent = b.getAttribute('data-gtlev-busy') || 'Guardando…';
    b.setAttribute('aria-busy', 'true');
    b.disabled = true;
    form.setAttribute('data-gtlev-enviando', '1');
}
function liberar(form){
    var b = boton(form);
    if (!b || b.getAttribute('aria-busy') !== 'true') return;
    b.innerHTML = b.getAttribute('data-gtlev-texto') || b.innerHTML;
    b.removeAttribute('aria-busy');
    b.disabled = false;
    form.removeAttribute('data-gtlev-enviando');
}
function formDe(evt){
    var el = evt && evt.detail ? evt.detail.elt : null;
    return el && el.matches && el.matches('form[data-gtlev-form]') ? el : null;
}
document.addEventListener('submit', function(e){
    var f = e.target;
    if (!f || !f.matches || !f.matches('form[data-gtlev-form]')) return;
    if (f.getAttribute('data-gtlev-enviando') === '1') { e.preventDefault(); e.stopPropagation(); return; }
    if (!f.hasAttribute('hx-post')) ocupar(f);
}, true);
document.addEventListener('htmx:beforeRequest', function(e){ var f = formDe(e); if (f) ocupar(f); });
document.addEventListener('htmx:afterRequest', function(e){
    var f = formDe(e);
    if (f && (!e.detail || !e.detail.successful)) {
        liberar(f);
        if (window.CorePines && window.CorePines.toast) window.CorePines.toast({ type: 'error', message: 'No se pudo guardar. Revisa la conexión e inténtalo de nuevo.' });
    }
});
document.addEventListener('click', function(e){
    var t = e.target && e.target.closest ? e.target.closest('[data-gtlev-toggle]') : null;
    if (!t) return;
    var panel = document.getElementById(t.getAttribute('data-gtlev-toggle'));
    if (!panel) return;
    e.preventDefault();
    var abrir = panel.hasAttribute('hidden');
    if (abrir) panel.removeAttribute('hidden'); else panel.setAttribute('hidden', '');
    t.setAttribute('aria-expanded', abrir ? 'true' : 'false');
    if (abrir) { var campo = panel.querySelector('input:not([type=hidden]),textarea'); if (campo) campo.focus(); }
});
}());</script>
