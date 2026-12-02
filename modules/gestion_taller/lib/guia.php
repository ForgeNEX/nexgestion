<?php
/**
 * «Guía de esta sección»: recorrido paso a paso por cada pantalla del taller
 * (mismo patrón que la guía de Configuración del CRM y que gob_* / ofta_*).
 *
 * - Pasos en guia/*.php del módulo: cada fichero devuelve
 *   [clave => [['sel' => '…', 'titulo' => '…', 'texto' => '…'], …]].
 *   La clave es el id de la vista ('gt_recepcion'…) o, en la ficha de la orden,
 *   'gtot_orden.<pestaña>'. `sel` es un selector CSS (normalmente
 *   [data-guia="…"]); si está vacío o el elemento no se ve (otra pestaña,
 *   sección plegada), el recuadro sale centrado.
 * - gt_guia_hero() añade el botón a las acciones de la cabecera de la vista
 *   (parcial module_hero del core) junto con los pasos y el motor.
 * - Los textos se pintan con textContent (nunca como HTML) y los colores salen
 *   de los tokens del tema del CRM.
 *
 * Regla de mantenimiento: al añadir, quitar o cambiar un botón o una sección de
 * una vista con guía, actualizar sus pasos en guia/ en el mismo cambio.
 */

if (!function_exists('gt_guia_pasos')) {
    /** @return array<string, list<array{sel:string,titulo:string,texto:string}>> */
    function gt_guia_pasos(): array
    {
        static $todo = null;
        if ($todo !== null) {
            return $todo;
        }
        $todo = [];
        foreach (glob(__DIR__ . '/../guia/*.php') ?: [] as $f) {
            $r = include $f;
            if (is_array($r)) {
                $todo = array_merge($todo, $r);
            }
        }
        return $todo;
    }
}

if (!function_exists('gt_guia_de')) {
    function gt_guia_de(string $clave): array
    {
        return gt_guia_pasos()[$clave] ?? [];
    }
}

if (!function_exists('gt_guia_boton')) {
    /** Botón + pasos + motor; '' si la clave no tiene guía. */
    function gt_guia_boton(string $clave): string
    {
        $pasos = gt_guia_de($clave);
        if ($pasos === []) {
            return '';
        }
        $limpios = [];
        foreach ($pasos as $p) {
            $limpios[] = ['sel' => (string) ($p['sel'] ?? ''), 'titulo' => (string) ($p['titulo'] ?? ''), 'texto' => (string) ($p['texto'] ?? '')];
        }
        $json = json_encode($limpios, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $claveJs = json_encode($clave, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $claveAttr = htmlspecialchars($clave, ENT_QUOTES, 'UTF-8');
        $clases = function_exists('ui_button_classes') ? ui_button_classes('secondary', 'sm') : 'px-3 py-1.5 rounded-md border';
        return '<button type="button" data-gt-guia="' . $claveAttr . '" data-testid="gt-guia-boton" class="' . htmlspecialchars($clases, ENT_QUOTES, 'UTF-8') . ' inline-flex items-center gap-1.5">'
            . (function_exists('core_icon_attrs') ? '<i ' . core_icon_attrs('circle-help', 'h-4 w-4') . '></i>' : '')
            . 'Guía de esta sección</button>'
            . '<script data-fragment-script="gt-guia-pasos">(window.gtGuiaPasos = window.gtGuiaPasos || {})[' . $claveJs . '] = ' . $json . ';</script>'
            . gt_guia_motor_js();
    }
}

if (!function_exists('gt_guia_hero')) {
    /** Acciones de la cabecera (module_hero) con el botón de guía añadido al final. */
    function gt_guia_hero(?string $acciones, string $clave): string
    {
        $boton = gt_guia_boton($clave);
        if ($boton === '') {
            return (string) $acciones;
        }
        $acciones = trim((string) $acciones);
        return $acciones === '' ? '<div class="flex flex-wrap items-center gap-2">' . $boton . '</div>' : '<div class="flex flex-wrap items-center gap-2">' . $acciones . $boton . '</div>';
    }
}

if (!function_exists('gt_guia_motor_js')) {
    /**
     * Motor del recorrido. Una sola vez por documento (la shell del CRM no se
     * recarga al navegar): guarda con versión y escucha clics delegados en
     * [data-gt-guia], así sirve para cualquier vista que llegue por htmx.
     */
    function gt_guia_motor_js(): string
    {
        return <<<'HTML'
<script data-fragment-script="gt-guia-motor">
(function () {
  var VERSION = '1';
  if (window.__gtGuiaVersion === VERSION) return;
  if (window.__gtGuiaOff) { try { window.__gtGuiaOff(); } catch (e) {} }
  window.__gtGuiaVersion = VERSION;
  window.gtGuiaPasos = window.gtGuiaPasos || {};
  var C = {
    fondo: 'var(--color-surface, #ffffff)',
    texto: 'var(--color-primary, #0f172a)',
    suave: 'var(--color-secondary, #64748b)',
    acento: 'var(--color-tertiary, #4f46e5)',
    borde: 'color-mix(in srgb, var(--color-secondary, #64748b) 25%, transparent)'
  };
  var els = null, st = { pasos: [], i: 0 };

  function crear(tag, css) { var e = document.createElement(tag); e.style.cssText = css; return e; }
  function montar() {
    els = {};
    els.velo = crear('div', 'position:fixed;inset:0;z-index:2000;background:rgba(15,23,42,.45);display:none');
    els.foco = crear('div', 'position:fixed;z-index:2001;border-radius:10px;box-shadow:0 0 0 3px ' + C.acento + ',0 0 0 9999px rgba(15,23,42,.45);transition:all .2s ease;pointer-events:none;display:none');
    els.caja = crear('div', 'position:fixed;z-index:2002;width:360px;max-width:calc(100vw - 24px);background:' + C.fondo + ';color:' + C.texto + ';border-radius:12px;box-shadow:0 20px 40px rgba(15,23,42,.28);border:1px solid ' + C.borde + ';padding:16px;display:none;font-family:inherit');
    els.caja.setAttribute('role', 'dialog');
    els.caja.setAttribute('aria-modal', 'true');
    els.caja.setAttribute('data-gt-guia-caja', '1');
    var cab = crear('div', 'display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:8px');
    els.titulo = crear('h3', 'font-size:14px;font-weight:700;margin:0;line-height:1.3');
    els.cerrar = crear('button', 'border:0;background:none;cursor:pointer;color:' + C.suave + ';font-size:15px;line-height:1;padding:2px');
    els.cerrar.type = 'button'; els.cerrar.textContent = '✕'; els.cerrar.setAttribute('aria-label', 'Cerrar la guía');
    cab.appendChild(els.titulo); cab.appendChild(els.cerrar);
    els.texto = crear('p', 'font-size:12.5px;color:' + C.suave + ';line-height:1.55;margin:0 0 14px;white-space:pre-line');
    var pie = crear('div', 'display:flex;align-items:center;justify-content:space-between;gap:8px');
    els.cuenta = crear('span', 'font-size:11px;color:' + C.suave + ';font-weight:600');
    var bots = crear('div', 'display:flex;gap:6px');
    els.ant = crear('button', 'padding:5px 10px;border-radius:8px;border:1px solid ' + C.borde + ';background:transparent;color:' + C.texto + ';font-size:12px;font-weight:600;cursor:pointer');
    els.ant.type = 'button'; els.ant.textContent = 'Anterior';
    els.sig = crear('button', 'padding:5px 14px;border-radius:8px;border:0;background:' + C.acento + ';color:#fff;font-size:12px;font-weight:600;cursor:pointer');
    els.sig.type = 'button';
    bots.appendChild(els.ant); bots.appendChild(els.sig);
    pie.appendChild(els.cuenta); pie.appendChild(bots);
    els.caja.appendChild(cab); els.caja.appendChild(els.texto); els.caja.appendChild(pie);
    document.body.appendChild(els.velo); document.body.appendChild(els.foco); document.body.appendChild(els.caja);
    els.velo.addEventListener('click', cerrar);
    els.cerrar.addEventListener('click', cerrar);
    els.ant.addEventListener('click', function () { if (st.i > 0) { st.i--; pintar(); } });
    els.sig.addEventListener('click', function () { if (st.i < st.pasos.length - 1) { st.i++; pintar(); } else { cerrar(); } });
  }
  function visible(el) {
    if (!el) return false;
    var r = el.getBoundingClientRect();
    return el.offsetParent !== null && r.width > 0 && r.height > 0;
  }
  function pintar() {
    var p = st.pasos[st.i], n = st.pasos.length, obj = null;
    try { obj = p.sel ? document.querySelector(p.sel) : null; } catch (e) { obj = null; }
    var ve = visible(obj);
    if (ve) {
      obj.scrollIntoView({ block: 'center' });
      var r = obj.getBoundingClientRect();
      els.foco.style.display = 'block';
      els.foco.style.top = (r.top - 6) + 'px'; els.foco.style.left = (r.left - 6) + 'px';
      els.foco.style.width = (r.width + 12) + 'px'; els.foco.style.height = (r.height + 12) + 'px';
      els.velo.style.background = 'transparent';
    } else {
      els.foco.style.display = 'none';
      els.velo.style.background = 'rgba(15,23,42,.45)';
    }
    els.titulo.textContent = p.titulo || '';
    els.texto.textContent = p.texto || '';
    els.cuenta.textContent = 'Paso ' + (st.i + 1) + ' de ' + n;
    els.ant.disabled = st.i === 0; els.ant.style.opacity = st.i === 0 ? '.45' : '1';
    els.sig.textContent = st.i === n - 1 ? 'Finalizar' : 'Siguiente';
    els.caja.style.display = 'block';
    var tw = els.caja.offsetWidth || 360, th = els.caja.offsetHeight || 160, pad = 14, x, y;
    if (ve) {
      var r2 = obj.getBoundingClientRect();
      x = Math.min(window.innerWidth - tw - pad, Math.max(pad, r2.left));
      y = r2.bottom + 14;
      if (y + th > window.innerHeight - pad) y = Math.max(pad, r2.top - th - 14);
    } else {
      x = window.innerWidth / 2 - tw / 2; y = window.innerHeight / 2 - th / 2;
    }
    els.caja.style.left = Math.max(pad, x) + 'px'; els.caja.style.top = Math.max(pad, y) + 'px';
    els.sig.focus();
  }
  function cerrar() {
    if (!els) return;
    els.velo.style.display = 'none'; els.foco.style.display = 'none'; els.caja.style.display = 'none';
  }
  window.gtGuiaStart = function (clave) {
    var pasos = window.gtGuiaPasos[clave];
    if (!pasos || !pasos.length) return;
    if (!els || !document.body.contains(els.caja)) montar();
    st.pasos = pasos; st.i = 0;
    els.velo.style.display = 'block';
    pintar();
  };
  var alClic = function (ev) {
    var b = ev.target instanceof Element ? ev.target.closest('[data-gt-guia]') : null;
    if (!b) return;
    ev.preventDefault();
    window.gtGuiaStart(b.getAttribute('data-gt-guia'));
  };
  var alTecla = function (ev) {
    if (!els || els.caja.style.display !== 'block') return;
    if (ev.key === 'Escape') cerrar();
    else if (ev.key === 'ArrowRight') els.sig.click();
    else if (ev.key === 'ArrowLeft' && !els.ant.disabled) els.ant.click();
  };
  var alRedim = function () { if (els && els.caja.style.display === 'block') pintar(); };
  var alNavegar = function () { cerrar(); };
  document.addEventListener('click', alClic);
  document.addEventListener('keydown', alTecla);
  window.addEventListener('resize', alRedim);
  document.addEventListener('htmx:beforeSwap', alNavegar);
  window.__gtGuiaOff = function () {
    document.removeEventListener('click', alClic);
    document.removeEventListener('keydown', alTecla);
    window.removeEventListener('resize', alRedim);
    document.removeEventListener('htmx:beforeSwap', alNavegar);
    if (els) { [els.velo, els.foco, els.caja].forEach(function (e) { if (e && e.parentNode) e.parentNode.removeChild(e); }); }
  };
})();
</script>
HTML;
    }
}
