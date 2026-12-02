<?php
/**
 * NEX Obras · gob_compras — COMPARADOR DE PRECIOS por material.
 * Se elige un material y se muestran las tarifas de TODOS los proveedores,
 * ordenadas por score de sugerencia óptima con la FÓRMULA VISIBLE:
 *   score = 60% × (precio mínimo / precio) + 20% × (puntualidad/5) + 20% × (calidad/5)
 * El mejor precio normaliza a 1, así que un proveedor barato, puntual y de
 * calidad se acerca al 100%. [Marcar preferido] (comp_preferido) fija el
 * proveedor preferido del material (exclusivo: preferido=1 solo en una tarifa),
 * que es el que gana en gobk_precio_material() del motor de presupuestos.
 * Export de la comparativa (comp_export).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash = $module_action_result ?? null;
$matId = (int)($_GET['mat'] ?? 0);

$materiales = $pdo->query("SELECT m.*, (SELECT COUNT(*) FROM gob_tarifas t WHERE t.material_id = m.id) AS n_tarifas
                             FROM gob_materiales m ORDER BY m.codigo")->fetchAll();
$mat = null;
foreach ($materiales as $m) { if ((int)$m['id'] === $matId) { $mat = $m; break; } }
if (!$mat && $materiales) { $mat = $materiales[0]; $matId = (int)$mat['id']; }

// Tarifas del material con datos del proveedor
$rows = [];
if ($mat) {
    $st = $pdo->prepare("SELECT t.*, p.nombre AS proveedor, p.puntualidad, p.calidad, p.estado AS prov_estado, p.condiciones_pago
                           FROM gob_tarifas t JOIN gob_proveedores p ON p.id = t.proveedor_id
                          WHERE t.material_id = ? AND t.precio > 0");
    $st->execute([$matId]);
    $rows = $st->fetchAll();
}

// Score = 60% precio normalizado (mínimo/precio) + 20% puntualidad + 20% calidad
$minPrecio = null;
foreach ($rows as $r) { $p = (float)$r['precio']; if ($minPrecio === null || $p < $minPrecio) $minPrecio = $p; }
foreach ($rows as $i => $r) {
    $pNorm = ($minPrecio !== null && (float)$r['precio'] > 0) ? $minPrecio / (float)$r['precio'] : 0;
    $rows[$i]['p_norm'] = $pNorm;
    $rows[$i]['score']  = 0.6 * $pNorm + 0.2 * ((int)$r['puntualidad'] / 5) + 0.2 * ((int)$r['calidad'] / 5);
}
usort($rows, fn($a, $b) => $b['score'] <=> $a['score']);
$mejor = $rows[0] ?? null;

// ── Evolución del precio por proveedor ──────────────────────────────────────
// Reutiliza el histórico que YA escriben gobk_tarifa_save / _bulk / _import
// (gob_tarifa_historial: una fila por cada cambio de precio) — no se crea
// ninguna tabla nueva. Cada serie = un proveedor; los puntos son los precios
// registrados en el histórico más el precio VIGENTE de la tarifa (que aún no
// está en el histórico: allí solo se anota al cambiar). El primer punto usa el
// precio_anterior del cambio más antiguo, así se ve de dónde venía.
$serieProv = [];   // proveedor => [fecha(Y-m-d) => precio]
$provOrden = [];   // proveedor => primer índice del ranking (para colorear igual)
foreach ($rows as $i => $r) {
    $provOrden[(string)$r['proveedor']] = $i;
    $fAct = substr((string)$r['fecha_actualizacion'], 0, 10) ?: substr(gob_now(), 0, 10);
    $serieProv[(string)$r['proveedor']][$fAct] = (float)$r['precio'];
}
if ($mat && $serieProv) {
    try {
        $stH = $pdo->prepare("SELECT p.nombre AS proveedor, h.precio_anterior, h.precio_nuevo, h.fecha
                                FROM gob_tarifa_historial h
                                JOIN gob_tarifas t ON t.id = h.tarifa_id
                                JOIN gob_proveedores p ON p.id = t.proveedor_id
                               WHERE t.material_id = ?
                               ORDER BY h.fecha ASC, h.id ASC");
        $stH->execute([$matId]);
        $vistos = [];
        foreach ($stH->fetchAll() as $h) {
            $prov  = (string)$h['proveedor'];
            $fecha = substr((string)$h['fecha'], 0, 10);
            if ($fecha === '') continue;
            if (!isset($serieProv[$prov])) continue; // proveedor sin tarifa vigente con precio
            // Punto de partida: el precio que había ANTES del cambio más antiguo.
            if (!isset($vistos[$prov]) && $h['precio_anterior'] !== null && (float)$h['precio_anterior'] > 0) {
                $prev = date('Y-m-d', strtotime($fecha . ' -1 day') ?: time());
                $serieProv[$prov][$prev] = (float)$h['precio_anterior'];
            }
            $vistos[$prov] = true;
            $serieProv[$prov][$fecha] = (float)$h['precio_nuevo'];
        }
    } catch (Throwable $e) { /* sin histórico: el gráfico se omite */ }
}

$fechasSerie = [];
foreach ($serieProv as $porFecha) { foreach (array_keys($porFecha) as $f) $fechasSerie[$f] = true; }
$fechasSerie = array_keys($fechasSerie);
sort($fechasSerie);

// Con un único punto por proveedor no hay "evolución" que enseñar.
$hayEvolucion = false;
foreach ($serieProv as $porFecha) { if (count($porFecha) > 1) { $hayEvolucion = true; break; } }

$chartPrecios = null;
if ($hayEvolucion && count($fechasSerie) > 1) {
    $palette = ['#6366f1', '#0ea5e9', '#f59e0b', '#10b981', '#ef4444', '#8b5cf6', '#ec4899', '#14b8a6'];
    $series = [];
    foreach ($serieProv as $prov => $porFecha) {
        $data = [];
        $ultimo = null;
        foreach ($fechasSerie as $f) {
            if (isset($porFecha[$f])) { $ultimo = round($porFecha[$f], 2); $data[] = $ultimo; }
            else { $data[] = $ultimo; } // el precio se mantiene hasta el siguiente cambio
        }
        $ix = $provOrden[$prov] ?? count($series);
        $series[] = [
            'name' => $prov, 'type' => 'line', 'step' => 'end', 'connectNulls' => true,
            'symbolSize' => 6, 'data' => $data,
            'itemStyle' => ['color' => $palette[$ix % count($palette)]],
            'lineStyle' => ['color' => $palette[$ix % count($palette)], 'width' => $ix === 0 ? 2.5 : 1.6],
        ];
    }
    $chartPrecios = [
        'grid'    => ['left' => 8, 'right' => 16, 'top' => 30, 'bottom' => 8, 'containLabel' => true],
        'tooltip' => ['trigger' => 'axis'],
        'legend'  => ['top' => 0, 'right' => 0, 'textStyle' => ['fontSize' => 11]],
        'xAxis'   => ['type' => 'category', 'data' => array_map(fn($f) => gob_date_es($f), $fechasSerie), 'axisLabel' => ['fontSize' => 10]],
        'yAxis'   => ['type' => 'value', 'name' => '€/' . (string)($mat['unidad'] ?? 'ud'), 'nameTextStyle' => ['fontSize' => 10], 'scale' => true],
        'series'  => $series,
    ];
}

$stars = function ($n) {
    $n = max(0, min(5, (int)$n));
    $h = '<span class="inline-flex items-center gap-px" title="' . $n . '/5">';
    for ($i = 1; $i <= 5; $i++) {
        $h .= '<i data-lucide="star" class="w-3 h-3 ' . ($i <= $n ? 'text-amber-500' : 'text-slate-200') . '"></i>';
    }
    return $h . '</span>';
};
?>
<div data-module-root="gob_compras" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('scale', 'Comparador de precios', 'Tarifas de todos los proveedores por material, con sugerencia óptima ponderada',
        ($mat ? '<span id="gobk-guide-export">' . gob_export_menu('router.php?view=gobk_comparador&action=gobk_comp_export', ['mat' => $matId]) . '</span>' : '')
        . gobk_guide_button('comparador')) ?>

  <form id="gobk-guide-selector" hx-get="router.php?view=gobk_comparador" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
        hx-trigger="change" class="flex flex-wrap items-center gap-2 mb-4">
    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Material</label>
    <select name="mat" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[13px] min-w-[320px]">
      <?php foreach ($materiales as $m): ?>
      <option value="<?= (int)$m['id'] ?>" <?= (int)$m['id'] === $matId ? 'selected' : '' ?>><?= s($m['codigo'] . ' · ' . $m['nombre'] . ' (' . (int)$m['n_tarifas'] . ' tarifas)') ?></option>
      <?php endforeach; ?>
    </select>
    <?php if ($mat): ?><?= gob_badge(gobk_categorias_material(), $mat['categoria']) ?><span class="text-[12px] text-secondary">Unidad: <?= s(gobk_unidades()[$mat['unidad']]['label'] ?? $mat['unidad']) ?></span><?php endif; ?>
  </form>

  <div id="gobk-guide-formula" class="flex items-start gap-2.5 bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 mb-4">
    <i data-lucide="function-square" class="w-4 h-4 text-indigo-600 mt-0.5 shrink-0"></i>
    <p class="text-[12.5px] text-slate-700 leading-snug"><strong>Fórmula del score</strong> (sugerencia óptima):
      <code class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-[11.5px]">score = 60% × (precio mínimo ÷ precio) + 20% × (puntualidad ÷ 5) + 20% × (calidad ÷ 5)</code><br>
      El precio se normaliza contra el mínimo del material (el más barato puntúa 1). El proveedor <strong>preferido</strong> es el que usa el motor de presupuestos en primer lugar.</p>
  </div>

  <?php if (!$mat): ?>
  <div class="bg-surface rounded-xl border border-slate-200 p-10 text-center text-secondary">
    <i data-lucide="package-x" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>No hay materiales en el catálogo todavía.
  </div>
  <?php elseif (!$rows): ?>
  <div class="bg-surface rounded-xl border border-slate-200 p-10 text-center text-secondary">
    <i data-lucide="search-x" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>Ningún proveedor tiene tarifa con precio para <strong><?= s((string)$mat['nombre']) ?></strong>. Añádela en Tarifas.
  </div>
  <?php else: ?>

  <?php if ($mejor): ?>
  <div class="flex items-start gap-2.5 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3 mb-4">
    <i data-lucide="badge-check" class="w-4 h-4 text-emerald-600 mt-0.5 shrink-0"></i>
    <p class="text-[12.5px] text-emerald-900 leading-snug"><strong>Sugerencia óptima: <?= s((string)$mejor['proveedor']) ?></strong>
      — <?= gob_money((float)$mejor['precio']) ?>/<?= s($mejor['unidad']) ?>, puntualidad <?= (int)$mejor['puntualidad'] ?>/5, calidad <?= (int)$mejor['calidad'] ?>/5
      → score <?= gob_pct($mejor['score'] * 100, 1) ?>.
      <?= (int)$mejor['preferido'] === 1 ? 'Ya es el proveedor preferido de este material.' : 'Puedes marcarlo como preferido para que el motor lo use primero.' ?></p>
  </div>
  <?php endif; ?>

  <div id="gobk-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th_plain('#') ?><?= gob_th_plain('Proveedor') ?><?= gob_th_plain('Precio', 'right') ?><?= gob_th_plain('Precio norm.', 'right') ?><?= gob_th_plain('Puntualidad') ?><?= gob_th_plain('Calidad') ?><?= gob_th_plain('Score') ?><?= gob_th_plain('Actualizada', 'right') ?><?= gob_th_plain('Preferido', 'right') ?>
      </tr></thead>
      <tbody>
        <?php foreach ($rows as $i => $r): $pct = (int)round($r['score'] * 100); ?>
        <tr class="border-b border-slate-100 <?= $i === 0 ? 'bg-emerald-50/40' : 'hover:bg-indigo-50/40' ?> <?= $r['prov_estado'] === 'inactivo' ? 'opacity-60' : '' ?>">
          <td class="px-3 py-2 font-bold text-slate-400"><?= $i + 1 ?></td>
          <td class="px-3 py-2">
            <a<?= gob_nav_attrs('router.php?view=gobk_proveedor_detalle&id=' . ((int)$r['proveedor_id'])) ?> class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>"><?= s((string)$r['proveedor']) ?></a>
            <?php if ($r['prov_estado'] === 'inactivo'): ?><span class="ml-1 align-middle"><?= gob_badge(gobk_estados_proveedor(), 'inactivo') ?></span><?php endif; ?>
            <?php if (!empty($r['condiciones_pago'])): ?><span class="block text-[11px] text-secondary"><?= s((string)$r['condiciones_pago']) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= gob_money((float)$r['precio']) ?><span class="text-[11px] text-secondary font-normal">/<?= s($r['unidad']) ?></span></td>
          <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= number_format($r['p_norm'], 2, ',', '.') ?></td>
          <td class="px-3 py-2"><?= $stars($r['puntualidad']) ?></td>
          <td class="px-3 py-2"><?= $stars($r['calidad']) ?></td>
          <td class="px-3 py-2 min-w-[130px]">
            <div class="flex items-center gap-2">
              <div class="flex-1 h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full <?= $pct >= 85 ? 'bg-emerald-500' : ($pct >= 65 ? 'bg-indigo-500' : 'bg-amber-500') ?>" style="width:<?= $pct ?>%"></div></div>
              <span class="text-[11.5px] font-bold tabular-nums <?= $i === 0 ? 'text-emerald-600' : 'text-slate-600' ?>"><?= $pct ?>%</span>
            </div>
          </td>
          <td class="px-3 py-2 text-right text-secondary text-[12px]"><?= s(gob_date_es(substr((string)$r['fecha_actualizacion'], 0, 10))) ?></td>
          <td class="px-3 py-2 text-right">
            <?php if ((int)$r['preferido'] === 1): ?>
            <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="star" class="w-3 h-3"></i>Preferido</span>
            <?php else: ?>
            <button type="button" onclick="gobkCompPreferido(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)$r['proveedor'])) ?>')"
                    class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-slate-300 text-[11px] font-semibold text-slate-600 hover:border-amber-300 hover:text-amber-700 hover:bg-amber-50">
              <i data-lucide="star" class="w-3 h-3"></i>Marcar preferido</button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

  <!-- Evolución del precio por proveedor (histórico real de tarifas) -->
  <div id="gobk-guide-evolucion" class="bg-surface rounded-xl border border-slate-200 p-4 mt-4">
    <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5">
      <i data-lucide="trending-up" class="w-3.5 h-3.5 text-indigo-500"></i>Evolución del precio por proveedor
      <span class="font-normal text-secondary">· <?= s((string)$mat['nombre']) ?></span>
    </p>
    <?php if ($chartPrecios): ?>
    <div data-crm-chart="echarts" data-chart-config='<?= s(json_encode($chartPrecios, JSON_UNESCAPED_UNICODE)) ?>' style="min-height:280px"></div>
    <p class="text-[11px] text-slate-400 mt-2 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>
      Serie escalonada: cada punto es un cambio de precio registrado en el histórico de tarifas; entre cambios el precio se mantiene. El último tramo es el precio vigente.</p>
    <?php else: ?>
    <div class="text-center text-[12px] text-secondary py-6">
      <i data-lucide="trending-up" class="w-5 h-5 mx-auto mb-1.5 text-slate-300"></i>
      Todavía no hay evolución que mostrar: solo se conoce un precio por proveedor. En cuanto se actualice una tarifa (Tarifas, importación o cambio masivo) el cambio queda registrado y aparecerá aquí.
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<script data-fragment-script="gobk-guide-steps-comparador">
window.gobkGuideSteps = window.gobkGuideSteps || {};
window.gobkGuideSteps.comparador = [
  { sel: null, title: 'Comparador de precios', text: 'Elige un material y compara las tarifas de TODOS los proveedores que lo tienen tarificado, ordenadas por una sugerencia óptima que combina precio, puntualidad y calidad.' },
  { sel: '#gobk-guide-selector', title: 'Selector de material', text: 'Cambia el material a comparar desde este desplegable; la comparativa entera se recalcula al vuelo.' },
  { sel: '#gobk-guide-formula', title: 'Fórmula del score', text: 'score = 60% × (precio mínimo ÷ precio) + 20% × (puntualidad ÷ 5) + 20% × (calidad ÷ 5). El precio se normaliza contra el más barato del material (ese proveedor puntúa 1 en precio); así un proveedor barato, puntual y de calidad se acerca al 100%.' },
  { sel: '#gobk-guide-tabla', title: 'Ranking de proveedores', text: 'Ordenado de mayor a menor score. «Marcar preferido» fija ese proveedor como el que usará primero el motor de presupuestos para este material (desmarca automáticamente al resto).' },
  { sel: '#gobk-guide-evolucion', title: 'Evolución del precio', text: 'Gráfico escalonado con el histórico real de cambios de precio de cada proveedor para este material: cada punto es un cambio registrado (en Tarifas, importación CSV o incremento masivo); entre cambios el precio se mantiene.' },
  { sel: '#gobk-guide-export', title: 'Exportar', text: 'Descarga la comparativa de este material en Excel o PDF.' }
];
</script>
<?= gobk_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="gobk-comp">
(function () {
  if (window.__gobkCompInit) return; window.__gobkCompInit = true;
  window.gobkCompPreferido = function (tarifaId, provName) {
    gobConfirm('Se marcará <strong>' + provName + '</strong> como proveedor preferido de este material (el resto se desmarca). El motor de presupuestos lo usará primero.', function () {
      gobPost('router.php?view=gobk_comparador&action=gobk_comp_preferido', { tarifa_id: tarifaId }, function (j) {
        if (j && j.ok !== false && window.htmx) htmx.ajax('GET', 'router.php?view=gobk_comparador' + (j && j.material_id ? '&mat=' + j.material_id : ''), { target: '#main-content', swap: 'innerHTML' });
      });
    }, { title: '¿Marcar preferido?', danger: false, okLabel: 'Sí, marcar' });
  };
})();
</script>
