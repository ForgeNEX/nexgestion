<?php
/**
 * NEX Obras · gob_clientes360/lib.php — Clientes 360° (ficha e historial
 * unificado del cliente sobre la tabla core clients + timeline propio en
 * gob_interacciones).
 *
 * Deriva de la sección Clientes 360° del monolito gestion_obras (renombrado
 * go_→gob_, cliente_*→gob360_cliente_*). Carga la lib compartida de la suite
 * (gob_base) y aporta SOLO los catálogos de dominio que estas vistas usan al
 * pintar datos de módulos hermanos (estados de obra/presupuesto/factura y
 * tipos/estados de incidencia, renombrados gob360_*). Los bloques que los usan
 * van SIEMPRE detrás de gob_table_exists(): si el hermano no está instalado,
 * el catálogo simplemente no se llega a usar.
 */

if (defined('GOB360_LIB')) return;
define('GOB360_LIB', 1);

require_once __DIR__ . '/../gob_base/lib.php';

// ── Catálogos de dominio (de gestion_obras/includes/helpers.php) ─────────────

/** Estados de obra (para la pestaña Obras del 360; tabla ajena gob_obras). */
function gob360_estados_obra(): array {
    return [
        'planificacion' => ['label' => 'Planificación', 'color' => 'sky'],
        'ejecucion'     => ['label' => 'Ejecución',     'color' => 'blue'],
        'parada'        => ['label' => 'Parada',        'color' => 'amber'],
        'terminada'     => ['label' => 'Terminada',     'color' => 'emerald'],
        'entregada'     => ['label' => 'Entregada',     'color' => 'teal'],
    ];
}

/** Estados de presupuesto (pestaña Presupuestos; tabla ajena gob_presupuestos). */
function gob360_estados_presupuesto(): array {
    return [
        'borrador'  => ['label' => 'Borrador',  'color' => 'slate'],
        'enviado'   => ['label' => 'Enviado',   'color' => 'blue'],
        'aceptado'  => ['label' => 'Aceptado',  'color' => 'emerald'],
        'rechazado' => ['label' => 'Rechazado', 'color' => 'red'],
        'caducado'  => ['label' => 'Caducado',  'color' => 'orange'],
    ];
}

/** Tipos de defecto de incidencia postventa (tabla ajena gob_incidencias). */
function gob360_tipos_incidencia(): array {
    return [
        'defecto_instalacion' => ['label' => 'Defecto de instalación', 'color' => 'orange'],
        'estructural'         => ['label' => 'Estructural',            'color' => 'red'],
        'acabados'            => ['label' => 'Acabados',               'color' => 'violet'],
        'humedades'           => ['label' => 'Humedades',              'color' => 'sky'],
        'suministro'          => ['label' => 'Suministro',             'color' => 'amber'],
        'seguridad'           => ['label' => 'Seguridad',              'color' => 'rose'],
        'otro'                => ['label' => 'Otro',                   'color' => 'slate'],
    ];
}

/** Estados de incidencia (tabla ajena gob_incidencias). */
function gob360_estados_incidencia(): array {
    return [
        'abierta'  => ['label' => 'Abierta',  'color' => 'blue'],
        'en_curso' => ['label' => 'En curso', 'color' => 'indigo'],
        'resuelta' => ['label' => 'Resuelta', 'color' => 'emerald'],
        'cerrada'  => ['label' => 'Cerrada',  'color' => 'slate'],
    ];
}

/** Estados de factura emitida (pestaña Facturas; tabla ajena gob_facturas). */
function gob360_estados_factura(): array {
    return [
        'emitida'     => ['label' => 'Emitida',     'color' => 'blue'],
        'pagada'      => ['label' => 'Pagada',      'color' => 'emerald'],
        'vencida'     => ['label' => 'Vencida',     'color' => 'red'],
        'rectificada' => ['label' => 'Rectificada', 'color' => 'violet'],
    ];
}

/**
 * Tipos de interacción del timeline 360 (tabla PROPIA gob_interacciones).
 * En el monolito este mapa vivía inline en cliente_detalle.php; aquí se
 * comparte entre la vista y el resto del módulo.
 */
function gob360_tipos_interaccion(): array {
    return [
        'llamada'  => ['label' => 'Llamada',  'icon' => 'phone',          'color' => 'blue'],
        'email'    => ['label' => 'Email',    'icon' => 'mail',           'color' => 'indigo'],
        'visita'   => ['label' => 'Visita',   'icon' => 'map-pin',        'color' => 'emerald'],
        'whatsapp' => ['label' => 'WhatsApp', 'icon' => 'message-circle', 'color' => 'teal'],
        'reunion'  => ['label' => 'Reunión',  'icon' => 'users',          'color' => 'violet'],
        'nota'     => ['label' => 'Nota',     'icon' => 'sticky-note',    'color' => 'slate'],
        'tarea'    => ['label' => 'Tarea',    'icon' => 'check-square',   'color' => 'amber'],
        'campana'  => ['label' => 'Campaña',  'icon' => 'megaphone',      'color' => 'fuchsia'],
    ];
}

// ── Guía de esta sección (tour contextual) ──────────────────────────────────
/**
 * Botón "Guía de esta sección" (mismo patrón visual que Configuración →
 * Módulos del core, y el implementado en gob_obras). $key identifica el array
 * de pasos registrado en JS con window.gob360GuideSteps[$key] (cada vista
 * vuelca su propio <script> con los pasos justo antes de
 * gob360_guide_engine_js()). Namespace JS propio (gob360*) para no chocar con
 * el motor de guía de otros módulos gob_* que convivan en la misma sesión.
 */
function gob360_guide_button(string $key): string {
    return '<button type="button" onclick="gob360GuideStart(\'' . $key . '\')"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-[12.5px] font-semibold hover:bg-indigo-100">
              <i data-lucide="circle-help" class="w-3.5 h-3.5"></i>Guía de esta sección</button>';
}

/**
 * Motor del tour (una sola vez por documento, guardado en <body> para que
 * sobreviva a la navegación htmx entre vistas del módulo, que solo reemplaza
 * #main-content). Sin dependencias de Alpine: cada paso es {sel, title, text}
 * y si `sel` no está visible en el DOM (p. ej. pertenece a otra pestaña) el
 * tooltip se muestra centrado en vez de fallar.
 */
function gob360_guide_engine_js(): string {
    return <<<'HTML'
<script data-fragment-script="gob360-guide-engine">
(function () {
  if (window.__gob360GuideEngineInit) return; window.__gob360GuideEngineInit = true;
  window.gob360GuideSteps = window.gob360GuideSteps || {};
  var els = {}, state = { steps: [], i: 0 };

  function build() {
    els.backdrop = document.createElement('div');
    els.backdrop.id = 'gob360-guide-backdrop';
    els.backdrop.style.cssText = 'position:fixed;inset:0;z-index:2000;background:rgba(15,23,42,.5);display:none';
    els.highlight = document.createElement('div');
    els.highlight.style.cssText = 'position:fixed;z-index:2001;border-radius:10px;box-shadow:0 0 0 3px #6366f1,0 0 0 9999px rgba(15,23,42,.5);transition:all .2s ease;pointer-events:none;display:none';
    els.tooltip = document.createElement('div');
    els.tooltip.style.cssText = 'position:fixed;z-index:2002;width:340px;max-width:calc(100vw - 24px);background:#fff;border-radius:12px;box-shadow:0 20px 40px rgba(15,23,42,.28);border:1px solid #e2e8f0;padding:16px;display:none;font-family:inherit';
    document.body.appendChild(els.backdrop);
    document.body.appendChild(els.highlight);
    document.body.appendChild(els.tooltip);
    els.backdrop.addEventListener('click', close);
  }

  function render() {
    var step = state.steps[state.i], n = state.steps.length;
    var target = step.sel ? document.querySelector(step.sel) : null;
    var visible = !!(target && target.offsetParent !== null);

    if (visible) {
      var r = target.getBoundingClientRect();
      els.highlight.style.display = 'block';
      els.highlight.style.top = (r.top - 6) + 'px';
      els.highlight.style.left = (r.left - 6) + 'px';
      els.highlight.style.width = (r.width + 12) + 'px';
      els.highlight.style.height = (r.height + 12) + 'px';
    } else {
      els.highlight.style.display = 'none';
    }

    var prevDisabled = state.i === 0;
    els.tooltip.innerHTML =
      '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:8px">' +
        '<h3 style="font-size:14px;font-weight:700;color:#0f172a;margin:0;line-height:1.3">' + step.title + '</h3>' +
        '<button type="button" data-gg="close" style="border:0;background:none;cursor:pointer;color:#94a3b8;font-size:15px;line-height:1;padding:2px">✕</button>' +
      '</div>' +
      '<p style="font-size:12.5px;color:#475569;line-height:1.55;margin:0 0 14px">' + step.text + '</p>' +
      '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px">' +
        '<span style="font-size:11px;color:#94a3b8;font-weight:600">Paso ' + (state.i + 1) + ' de ' + n + '</span>' +
        '<div style="display:flex;gap:6px">' +
          '<button type="button" data-gg="prev" ' + (prevDisabled ? 'disabled' : '') + ' style="padding:5px 10px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;font-size:12px;font-weight:600;color:#334155;cursor:' + (prevDisabled ? 'not-allowed' : 'pointer') + ';opacity:' + (prevDisabled ? '.45' : '1') + '">Anterior</button>' +
          '<button type="button" data-gg="next" style="padding:5px 14px;border-radius:8px;border:0;background:#4f46e5;color:#fff;font-size:12px;font-weight:600;cursor:pointer">' + (state.i === n - 1 ? 'Finalizar' : 'Siguiente') + '</button>' +
        '</div>' +
      '</div>';
    els.tooltip.style.display = 'block';

    var tw = els.tooltip.offsetWidth || 340, pad = 14, tx, ty;
    if (visible) {
      var r2 = target.getBoundingClientRect();
      tx = Math.min(window.innerWidth - tw - pad, Math.max(pad, r2.left));
      ty = r2.bottom + 14;
      var th = els.tooltip.offsetHeight || 150;
      if (ty + th > window.innerHeight - pad) ty = Math.max(pad, r2.top - th - 14);
    } else {
      tx = window.innerWidth / 2 - tw / 2;
      ty = window.innerHeight / 2 - 90;
    }
    els.tooltip.style.left = tx + 'px';
    els.tooltip.style.top = ty + 'px';

    if (visible) target.scrollIntoView({ behavior: 'smooth', block: 'center' });

    els.tooltip.querySelector('[data-gg="close"]').onclick = close;
    var pb = els.tooltip.querySelector('[data-gg="prev"]');
    if (pb) pb.onclick = function () { if (state.i > 0) { state.i--; render(); } };
    els.tooltip.querySelector('[data-gg="next"]').onclick = function () {
      if (state.i < n - 1) { state.i++; render(); } else close();
    };
  }

  function close() {
    if (!els.backdrop) return;
    els.backdrop.style.display = 'none';
    els.highlight.style.display = 'none';
    els.tooltip.style.display = 'none';
  }

  window.gob360GuideStart = function (key) {
    var steps = window.gob360GuideSteps[key];
    if (!steps || !steps.length) return;
    if (!els.backdrop) build();
    state.i = 0; state.steps = steps;
    els.backdrop.style.display = 'block';
    render();
  };

  window.addEventListener('resize', function () {
    if (els.tooltip && els.tooltip.style.display === 'block') render();
  });
})();
</script>
HTML;
}
