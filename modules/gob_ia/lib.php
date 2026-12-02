<?php
/**
 * NEX Obras · gob_ia/lib.php — catálogos de analítica + motor de riesgos
 * (lee de toda la suite con probes; escribe solo gob_riesgos).
 */

require_once __DIR__ . '/../gob_base/lib.php';
// Motores de coste/desviación del módulo Obras (suggests): include suave — las
// rutas que los usan ya están guardadas por probes de gob_obras/gob_table_exists.
if (is_file(__DIR__ . '/../gob_obras/lib.php')) {
    require_once __DIR__ . '/../gob_obras/lib.php';
}

if (defined('GOB_IA_LIB')) return;
define('GOB_IA_LIB', 1);

function gobi_tipos_riesgo(): array {
    return gob_catalog('ia.tipos_riesgo', [
        'retraso'    => ['label' => 'Retraso',    'color' => 'amber',  'icon' => 'clock'],
        'sobrecoste' => ['label' => 'Sobrecoste', 'color' => 'rose',   'icon' => 'trending-up'],
        'calidad'    => ['label' => 'Calidad',    'color' => 'violet', 'icon' => 'shield-alert'],
    ]);
}

function gobi_niveles_riesgo(): array {
    return gob_catalog('ia.niveles_riesgo', [
        'bajo'  => ['label' => 'Bajo',  'color' => 'emerald'],
        'medio' => ['label' => 'Medio', 'color' => 'amber'],
        'alto'  => ['label' => 'Alto',  'color' => 'red'],
    ]);
}

function gobi_estados_riesgo(): array {
    return gob_catalog('ia.estados_riesgo', [
        'activo'     => ['label' => 'Activo',     'color' => 'orange'],
        'gestionado' => ['label' => 'Gestionado', 'color' => 'emerald'],
    ]);
}

function gobi_demandas_mercado(): array {
    return [
        'alta'  => ['label' => 'Alta',  'color' => 'emerald'],
        'media' => ['label' => 'Media', 'color' => 'amber'],
        'baja'  => ['label' => 'Baja',  'color' => 'slate'],
    ];
}

function gobi_sentimientos_cat(): array {
    return [
        'positivo' => ['label' => 'Positivo', 'color' => 'emerald', 'icon' => 'smile'],
        'negativo' => ['label' => 'Negativo', 'color' => 'red',     'icon' => 'frown'],
        'neutral'  => ['label' => 'Neutral',  'color' => 'slate',   'icon' => 'meh'],
    ];
}

function gobi_temas_sentimiento(): array {
    return gob_catalog('ia.temas_sentimiento', [
        'plazos'   => ['label' => 'Plazos',   'color' => 'amber'],
        'calidad'  => ['label' => 'Calidad',  'color' => 'violet'],
        'precio'   => ['label' => 'Precio',   'color' => 'indigo'],
        'trato'    => ['label' => 'Trato',    'color' => 'sky'],
        'limpieza' => ['label' => 'Limpieza', 'color' => 'teal'],
        'otro'     => ['label' => 'Otro',     'color' => 'slate'],
    ]);
}

function gobi_widgets_disponibles(): array {
    return [
        'ventas_mes'           => ['label' => 'Ventas del mes',        'icon' => 'trending-up'],
        'pipeline_valor'       => ['label' => 'Valor del pipeline',    'icon' => 'filter'],
        'costes_obra'          => ['label' => 'Costes por obra',       'icon' => 'euro'],
        'avance_obras'         => ['label' => 'Avance de obras',       'icon' => 'gauge'],
        'satisfaccion'         => ['label' => 'Satisfacción',          'icon' => 'smile'],
        'presupuestos_ratio'   => ['label' => 'Ratio de presupuestos', 'icon' => 'percent'],
        'tesoreria_neto'       => ['label' => 'Tesorería neta',        'icon' => 'wallet'],
        'incidencias_abiertas' => ['label' => 'Incidencias abiertas',  'icon' => 'triangle-alert'],
    ];
}

function gobi_riesgos_calcular(PDO $pdo): int
{
    // Analítica transversal: sin el módulo Obras no hay datos que puntuar.
    if (!gob_table_exists($pdo, 'gob_obras')) return 0;
    $hoy   = date('Y-m-d');
    $obras = $pdo->query("SELECT * FROM gob_obras WHERE estado IN ('ejecucion','planificacion')")->fetchAll(PDO::FETCH_ASSOC);

    $selRiesgo = $pdo->prepare("SELECT id FROM gob_riesgos WHERE obra_id = ? AND tipo = ? AND estado = 'activo' LIMIT 1");
    $updRiesgo = $pdo->prepare('UPDATE gob_riesgos SET nivel = ?, probabilidad = ?, descripcion = ?, recomendacion = ? WHERE id = ?');
    $insRiesgo = $pdo->prepare("INSERT INTO gob_riesgos (obra_id, tipo, nivel, probabilidad, descripcion, recomendacion, estado) VALUES (?,?,?,?,?,?,'activo')");
    $cerrar    = $pdo->prepare("UPDATE gob_riesgos SET estado = 'gestionado', gestionado_at = " . gob_sql_now($pdo) . " WHERE obra_id = ? AND tipo = ? AND estado = 'activo'");

    foreach ($obras as $obra) {
        $obraId     = (int)$obra['id'];
        $detectados = []; // tipo => [nivel, probabilidad, descripcion, recomendacion]

        // (a) RETRASO: tareas del cronograma con fecha fin pasada y avance < 100%
        $st = $pdo->prepare('SELECT nombre, es_hito FROM gob_crono_tareas
                              WHERE obra_id = ? AND date(fecha_fin) < date(?) AND progreso_pct < 100
                              ORDER BY fecha_fin ASC');
        $st->execute([$obraId, $hoy]);
        $vencidas = $st->fetchAll(PDO::FETCH_ASSOC);
        if ($vencidas) {
            $n = count($vencidas);
            $hito = false;
            $nombres = [];
            foreach ($vencidas as $i => $t) {
                if ((int)$t['es_hito'] === 1) $hito = true;
                if ($i < 3) $nombres[] = (string)$t['nombre'];
            }
            // Nivel alto con más de 2 tareas vencidas o si hay un hito comprometido
            $detectados['retraso'] = [
                ($n > 2 || $hito) ? 'alto' : 'medio',
                min(95, 40 + 15 * $n + ($hito ? 10 : 0)),
                $n . ' tarea(s) del cronograma vencidas sin completar' . ($hito ? ' (incluye hito)' : '') . ': '
                    . implode(', ', $nombres) . ($n > 3 ? '…' : ''),
                'Replanificar el cronograma: priorizar "' . $vencidas[0]['nombre'] . '", reasignar recursos y ajustar las fechas de las tareas dependientes.',
            ];
        }

        // (b) SOBRECOSTE: la desviación financiera manda (riesgo→medio, desviada→alto)
        $d = gobo_desviacion_obra($pdo, $obra);
        if ($d['estado'] === 'riesgo' || $d['estado'] === 'desviada') {
            $detectados['sobrecoste'] = [
                $d['estado'] === 'desviada' ? 'alto' : 'medio',
                min(95, 50 + 2 * max(0, $d['pct'])),
                'Coste real ' . gob_money($d['real']) . ' frente a baseline ' . gob_money($d['baseline'])
                    . ' (desviación +' . number_format($d['pct'], 1, ',', '.') . '%)',
                'Congelar compras no críticas, revisar los pedidos abiertos y renegociar tarifas de los materiales con mayor peso en la obra.',
            ];
        }

        // (c) CALIDAD: 3 o más incidencias del MISMO tipo en la obra o en su cliente
        $st = $pdo->prepare('SELECT tipo, COUNT(*) AS n FROM gob_incidencias
                              WHERE obra_id = ? OR (client_id IS NOT NULL AND client_id = ?)
                              GROUP BY tipo HAVING COUNT(*) >= 3
                              ORDER BY n DESC LIMIT 1');
        $st->execute([$obraId, (int)$obra['client_id']]);
        if ($inc = $st->fetch(PDO::FETCH_ASSOC)) {
            $detectados['calidad'] = [
                'medio',
                min(90, 30 + 10 * (int)$inc['n']),
                (int)$inc['n'] . ' incidencias de tipo "' . $inc['tipo'] . '" en la obra o su cliente',
                'Auditar el origen de los defectos "' . $inc['tipo'] . '" (material/subcontrata/proceso) y reforzar el control de calidad en las siguientes fases.',
            ];
        }

        // Upsert por (obra, tipo) + cierre automático de condiciones desaparecidas
        foreach (['retraso', 'sobrecoste', 'calidad'] as $tipo) {
            if (isset($detectados[$tipo])) {
                [$nivel, $prob, $desc, $rec] = $detectados[$tipo];
                $selRiesgo->execute([$obraId, $tipo]);
                $rid = (int)$selRiesgo->fetchColumn();
                if ($rid) {
                    $updRiesgo->execute([$nivel, $prob, $desc, $rec, $rid]);
                } else {
                    $insRiesgo->execute([$obraId, $tipo, $nivel, $prob, $desc, $rec]);
                }
            } else {
                $cerrar->execute([$obraId, $tipo]); // la condición ya no se da
            }
        }
    }

    return (int)$pdo->query("SELECT COUNT(*) FROM gob_riesgos WHERE estado = 'activo'")->fetchColumn();
}

// ── Guía de esta sección (tour contextual) ──────────────────────────────────
/**
 * Botón "Guía de esta sección" (mismo patrón visual que Configuración →
 * Módulos del core, y el ya implementado en gob_obras). $key identifica el
 * array de pasos registrado en JS con window.gobiGuideSteps[$key] (cada vista
 * vuelca su propio <script> con los pasos justo antes de gobi_guide_engine_js()).
 */
function gobi_guide_button(string $key): string {
    return '<button type="button" onclick="gobiGuideStart(\'' . $key . '\')"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-[12.5px] font-semibold hover:bg-indigo-100">
              <i data-lucide="circle-help" class="w-3.5 h-3.5"></i>Guía de esta sección</button>';
}

/**
 * Motor del tour (una sola vez por documento, guardado en <body> para que
 * sobreviva a la navegación htmx entre vistas del módulo, que solo reemplaza
 * #main-content). Namespace propio (gobi) para no colisionar con el motor de
 * otros módulos gob_* si conviven en la misma sesión de administración.
 */
function gobi_guide_engine_js(): string {
    return <<<'HTML'
<script data-fragment-script="gobi-guide-engine">
(function () {
  if (window.__gobiGuideEngineInit) return; window.__gobiGuideEngineInit = true;
  window.gobiGuideSteps = window.gobiGuideSteps || {};
  var els = {}, state = { steps: [], i: 0 };

  function build() {
    els.backdrop = document.createElement('div');
    els.backdrop.id = 'gobi-guide-backdrop';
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

  window.gobiGuideStart = function (key) {
    var steps = window.gobiGuideSteps[key];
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
