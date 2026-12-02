<?php
/**
 * Grupo Huerta · D6 Compras — COMPARADOR DE PRECIOS por material.
 * Se elige un material y se muestran las tarifas de TODOS los proveedores,
 * ordenadas por score de sugerencia óptima con la FÓRMULA VISIBLE:
 *   score = 60% × (precio mínimo / precio) + 20% × (puntualidad/5) + 20% × (calidad/5)
 * El mejor precio normaliza a 1, así que un proveedor barato, puntual y de
 * calidad se acerca al 100%. [Marcar preferido] (comp_preferido) fija el
 * proveedor preferido del material (exclusivo: preferido=1 solo en una tarifa),
 * que es el que gana en hue_precio_material() del motor de presupuestos.
 * Export de la comparativa (comp_export).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
hue_require('ver');

$flash = $module_action_result ?? null;
$matId = (int)($_GET['mat'] ?? 0);

$materiales = $pdo->query("SELECT m.*, (SELECT COUNT(*) FROM hue_tarifas t WHERE t.material_id = m.id) AS n_tarifas
                             FROM hue_materiales m ORDER BY m.codigo")->fetchAll();
$mat = null;
foreach ($materiales as $m) { if ((int)$m['id'] === $matId) { $mat = $m; break; } }
if (!$mat && $materiales) { $mat = $materiales[0]; $matId = (int)$mat['id']; }

// Tarifas del material con datos del proveedor
$rows = [];
if ($mat) {
    $st = $pdo->prepare("SELECT t.*, p.nombre AS proveedor, p.puntualidad, p.calidad, p.estado AS prov_estado, p.condiciones_pago
                           FROM hue_tarifas t JOIN hue_proveedores p ON p.id = t.proveedor_id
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

$stars = function ($n) {
    $n = max(0, min(5, (int)$n));
    $h = '<span class="inline-flex items-center gap-px" title="' . $n . '/5">';
    for ($i = 1; $i <= 5; $i++) {
        $h .= '<i data-lucide="star" class="w-3 h-3 ' . ($i <= $n ? 'text-amber-500' : 'text-slate-200') . '"></i>';
    }
    return $h . '</span>';
};
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('scale', 'Materiales · Comparador', 'Tarifas de todos los proveedores por material, con sugerencia óptima ponderada',
        $mat ? hue_export_menu('router.php?view=hue_comparador&action=comp_export', ['mat' => $matId]) : '') ?>

  <form hx-get="router.php?view=hue_comparador" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
        hx-trigger="change" class="flex flex-wrap items-center gap-2 mb-4">
    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Material</label>
    <select name="mat" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?> min-w-[320px]">
      <?php foreach ($materiales as $m): ?>
      <option value="<?= (int)$m['id'] ?>" <?= (int)$m['id'] === $matId ? 'selected' : '' ?>><?= s($m['codigo'] . ' · ' . $m['nombre'] . ' (' . (int)$m['n_tarifas'] . ' tarifas)') ?></option>
      <?php endforeach; ?>
    </select>
    <?php if ($mat): ?><?= hue_badge(hue_categorias_material(), $mat['categoria']) ?><span class="text-[12px] text-secondary">Unidad: <?= s(hue_unidades()[$mat['unidad']]['label'] ?? $mat['unidad']) ?></span><?php endif; ?>
  </form>

  <div class="flex items-start gap-2.5 bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 mb-4">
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
      — <?= hue_money((float)$mejor['precio']) ?>/<?= s($mejor['unidad']) ?>, puntualidad <?= (int)$mejor['puntualidad'] ?>/5, calidad <?= (int)$mejor['calidad'] ?>/5
      → score <?= hue_pct($mejor['score'] * 100, 1) ?>.
      <?= (int)$mejor['preferido'] === 1 ? 'Ya es el proveedor preferido de este material.' : 'Puedes marcarlo como preferido para que el motor lo use primero.' ?></p>
  </div>
  <?php endif; ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= hue_th_plain('#') ?><?= hue_th_plain('Proveedor') ?><?= hue_th_plain('Precio', 'right') ?><?= hue_th_plain('Precio norm.', 'right') ?><?= hue_th_plain('Puntualidad') ?><?= hue_th_plain('Calidad') ?><?= hue_th_plain('Score') ?><?= hue_th_plain('Actualizada', 'right') ?><?= hue_th_plain('Preferido', 'right') ?>
      </tr></thead>
      <tbody>
        <?php foreach ($rows as $i => $r): $pct = (int)round($r['score'] * 100); ?>
        <tr class="border-b border-slate-100 <?= $i === 0 ? 'bg-emerald-50/40' : 'hover:bg-indigo-50/40' ?> <?= $r['prov_estado'] === 'inactivo' ? 'opacity-60' : '' ?>">
          <td class="px-3 py-2 font-bold text-slate-400"><?= $i + 1 ?></td>
          <td class="px-3 py-2">
            <a href="router.php?view=hue_proveedor_detalle&id=<?= (int)$r['proveedor_id'] ?>" hx-get="router.php?view=hue_proveedor_detalle&id=<?= (int)$r['proveedor_id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>"><?= s((string)$r['proveedor']) ?></a>
            <?php if ($r['prov_estado'] === 'inactivo'): ?><span class="ml-1 align-middle"><?= hue_badge(hue_estados_proveedor(), 'inactivo') ?></span><?php endif; ?>
            <?php if (!empty($r['condiciones_pago'])): ?><span class="block text-[11px] text-secondary"><?= s((string)$r['condiciones_pago']) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= hue_money((float)$r['precio']) ?><span class="text-[11px] text-secondary font-normal">/<?= s($r['unidad']) ?></span></td>
          <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= number_format($r['p_norm'], 2, ',', '.') ?></td>
          <td class="px-3 py-2"><?= $stars($r['puntualidad']) ?></td>
          <td class="px-3 py-2"><?= $stars($r['calidad']) ?></td>
          <td class="px-3 py-2 min-w-[130px]">
            <div class="flex items-center gap-2">
              <div class="flex-1 h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full <?= $pct >= 85 ? 'bg-emerald-500' : ($pct >= 65 ? 'bg-indigo-500' : 'bg-amber-500') ?>" style="width:<?= $pct ?>%"></div></div>
              <span class="text-[11.5px] font-bold tabular-nums <?= $i === 0 ? 'text-emerald-600' : 'text-slate-600' ?>"><?= $pct ?>%</span>
            </div>
          </td>
          <td class="px-3 py-2 text-right text-secondary text-[12px]"><?= s(hue_date_es(substr((string)$r['fecha_actualizacion'], 0, 10))) ?></td>
          <td class="px-3 py-2 text-right">
            <?php if ((int)$r['preferido'] === 1): ?>
            <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="star" class="w-3 h-3"></i>Preferido</span>
            <?php else: ?>
            <button type="button" onclick="hueCompPreferido(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)$r['proveedor'])) ?>')"
                    class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
              <i data-lucide="star" class="w-3 h-3"></i>Marcar preferido</button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <?php endif; ?>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-comp">
(function () {
  if (window.__goCompInit) return; window.__goCompInit = true;
  window.hueCompPreferido = function (tarifaId, provName) {
    hueConfirm('Se marcará <strong>' + provName + '</strong> como proveedor preferido de este material (el resto se desmarca). El motor de presupuestos lo usará primero.', function () {
      huePost('router.php?view=hue_comparador&action=comp_preferido', { tarifa_id: tarifaId }, function (j) {
        if (j && j.ok !== false && window.htmx) htmx.ajax('GET', 'router.php?view=hue_comparador' + (j && j.material_id ? '&mat=' + j.material_id : ''), { target: '#main-content', swap: 'innerHTML' });
      });
    }, { title: '¿Marcar preferido?', danger: false, okLabel: 'Sí, marcar' });
  };
})();
</script>
