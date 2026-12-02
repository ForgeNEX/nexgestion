<?php
/**
 * NEX Obras · gob_reservas — lib del módulo (Reservas y preventas).
 *
 * Carga la lib compartida de la suite (gob_base/lib.php: portabilidad SQL,
 * formato, settings, permisos, probes, UI y export) y añade el catálogo de
 * DOMINIO de las preventas renombrado del monolito gestion_obras
 * (helpers.php) con prefijo gobr_. Las formas de pago (gob_formas_pago) son
 * vocabulario de familia y viven ya en gob_base.
 */

if (defined('GOB_RESERVAS_LIB')) return;
define('GOB_RESERVAS_LIB', 1);

require_once __DIR__ . '/../gob_base/lib.php';

// ── Catálogo de dominio (claves = enums del install SQL: estado) ─────────────

function gobr_estados_preventa(): array {
    return gob_catalog('reservas.estados_preventa', [
        'pendiente'  => ['label' => 'Pendiente',  'color' => 'amber'],
        'confirmada' => ['label' => 'Confirmada', 'color' => 'emerald'],
        'cancelada'  => ['label' => 'Cancelada',  'color' => 'red'],
    ]);
}

// ── Plantilla editable del bloque "Objeto de la reserva" del contrato ───────
// Las condiciones comerciales generales y el aviso legal ya son ajustes
// editables en gob_base (gob_condiciones_comerciales / gob_textos_legales,
// Configuración > Datos de empresa). El bloque 1 del contrato (objeto de la
// reserva) iba con texto fijo en el PHP: ahora es una plantilla en
// gob_settings (clave gob_plantilla_contrato_preventa) con placeholders
// {{cliente}}, {{empresa}}, {{importe}}, {{fecha}}, {{proyecto}} que se
// sustituyen con datos reales de la reserva al generar el documento.

function gobr_plantilla_contrato_default(): string {
    return '{{cliente}} entrega a {{empresa}} la cantidad de {{importe}} en concepto de señal de reserva{{proyecto}}, '
         . 'con fecha {{fecha}}, a cuenta del importe final que resulte del presupuesto definitivo aceptado.';
}

function gobr_plantilla_contrato_get(): string {
    $tpl = (string)gob_setting_get('gob_plantilla_contrato_preventa', '');
    return $tpl !== '' ? $tpl : gobr_plantilla_contrato_default();
}

function gobr_plantilla_contrato_render(string $tpl, array $vars): string {
    $out = $tpl;
    foreach ($vars as $k => $v) $out = str_replace('{{' . $k . '}}', (string)$v, $out);
    return $out;
}

// ── Guía de esta sección (tour contextual) ──────────────────────────────────
/**
 * Botón "Guía de esta sección" (mismo patrón visual que Configuración →
 * Módulos del core, y que gob_obras). $key identifica el array de pasos
 * registrado en JS con window.gobrGuideSteps[$key].
 */
function gobr_guide_button(string $key): string {
    return '<button type="button" onclick="gobrGuideStart(\'' . $key . '\')"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-[12.5px] font-semibold hover:bg-indigo-100">
              <i data-lucide="circle-help" class="w-3.5 h-3.5"></i>Guía de esta sección</button>';
}

/**
 * Motor del tour (una sola vez por documento, guardado en <body> para que
 * sobreviva a la navegación htmx entre vistas del módulo). Namespace propio
 * (gobrGuideSteps/gobrGuideStart) para no chocar con el de otros módulos gob_*
 * cargados en la misma sesión de admin. Sin dependencias de Alpine: cada paso
 * es {sel, title, text} y si `sel` no está visible en el DOM el tooltip se
 * muestra centrado en vez de fallar.
 */
function gobr_guide_engine_js(): string {
    return <<<'HTML'
<script data-fragment-script="gobr-guide-engine">
(function () {
  if (window.__gobrGuideEngineInit) return; window.__gobrGuideEngineInit = true;
  window.gobrGuideSteps = window.gobrGuideSteps || {};
  var els = {}, state = { steps: [], i: 0 };

  function build() {
    els.backdrop = document.createElement('div');
    els.backdrop.id = 'gobr-guide-backdrop';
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

  window.gobrGuideStart = function (key) {
    var steps = window.gobrGuideSteps[key];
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
