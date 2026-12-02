<?php
/**
 * Grupo Huerta · Administración — COSTE/HORA real por categoría.
 * Fuente del motor de presupuestos para mano de obra: por cada categoría de
 * oficio muestra el coste/hora de convenio frente al coste real calculado desde
 * los partes validados (hue_recalcular_coste_hora), junto a las horas de
 * presencia que registró el FICHADOR DEL CORE (solo lectura, por user_id). Permite ajuste manual con
 * justificación auditada (coste_ajustar) y recálculo global (coste_recalcular).
 * Export de la tabla comparativa.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/hue_fichador.php';
hue_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => hue_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// Enriquecemos cada categoría con las horas de partes validados (últimos 90 días)
$cats = $pdo->query("SELECT c.*,
    (SELECT COUNT(*) FROM hue_trabajadores t WHERE t.categoria = c.nombre AND t.estado='activo') AS n_activos,
    (SELECT COALESCE(SUM(pa.horas),0) FROM hue_partes pa JOIN hue_trabajadores t ON t.id=pa.trabajador_id
        WHERE t.categoria = c.nombre AND pa.estado = 'validado' AND date(pa.fecha) >= " . hue_sql_date_add_days($pdo, -90) . ") AS horas_90,
    (SELECT AVG(t.coste_hora) FROM hue_trabajadores t WHERE t.categoria = c.nombre AND t.estado='activo' AND t.coste_hora>0) AS media_plantilla
    FROM hue_categorias c ORDER BY c.label")->fetchAll();

// KPIs
$kCats   = count($cats);
$kConRe  = 0; $sumReal = 0.0; $nReal = 0;
foreach ($cats as $c) {
    if ($c['coste_hora_real'] !== null && (float)$c['coste_hora_real'] > 0) { $kConRe++; $sumReal += (float)$c['coste_hora_real']; $nReal++; }
}
$kMediaReal = $nReal > 0 ? round($sumReal / $nReal, 2) : 0.0;
$kHoras90 = (float)$pdo->query("SELECT COALESCE(SUM(horas),0) FROM hue_partes WHERE estado = 'validado' AND date(fecha) >= " . hue_sql_date_add_days($pdo, -90) . "")->fetchColumn();

// Horas de presencia del fichador del core (90 días) por categoría
$fichPorCat = [];
$fichActivo = hue_fichador_activo($pdo);
if ($fichActivo) {
    $trabCat = $pdo->query("SELECT id, categoria FROM hue_trabajadores WHERE estado = 'activo'")->fetchAll(PDO::FETCH_KEY_PAIR);
    $tot = hue_fichador_total($pdo, array_keys($trabCat), date('Y-m-d', strtotime('-90 days')), date('Y-m-d'));
    foreach ($tot as $tid => $h) { $fichPorCat[(string)($trabCat[$tid] ?? '')] = ($fichPorCat[(string)($trabCat[$tid] ?? '')] ?? 0) + $h; }
}
$kFich90 = array_sum($fichPorCat);

ob_start(); ?>
<div id="hue-costes-region" data-url="<?= s($urlFn()) ?>">
  <?= hue_kpis([
      ['label' => 'Categorías de oficio', 'value' => $kCats, 'color' => 'indigo', 'icon' => 'layers'],
      ['label' => 'Con coste real',       'value' => $kConRe . ' / ' . $kCats, 'color' => 'emerald', 'icon' => 'badge-check'],
      ['label' => 'Coste real medio/h',   'value' => hue_money($kMediaReal), 'color' => 'blue', 'icon' => 'euro'],
      ['label' => 'Horas en partes (90 días)', 'value' => number_format($kHoras90, 0, ',', '.') . ' h', 'color' => 'slate', 'icon' => 'timer', 'sub' => $fichActivo ? 'Fichador del core: ' . number_format($kFich90, 0, ',', '.') . ' h' : 'Fichador del core no disponible'],
  ], '#hue-costes-region', 'outerHTML') ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= hue_th_plain('Categoría') ?>
        <?= hue_th_plain('Activos', 'right') ?>
        <?= hue_th_plain('Convenio €/h', 'right') ?>
        <?= hue_th_plain('Real €/h', 'right') ?>
        <?= hue_th_plain('Δ vs convenio', 'right') ?>
        <?= hue_th_plain('Media plantilla', 'right') ?>
        <?= hue_th_plain('Horas partes 90d', 'right') ?>
        <?= hue_th_plain('Fichadas 90d (core)', 'right') ?>
        <?= hue_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$cats) echo hue_empty(9, 'No hay categorías de oficio definidas.', 'layers'); ?>
        <?php foreach ($cats as $c):
            $conv = (float)$c['coste_hora_convenio'];
            $real = $c['coste_hora_real'] !== null ? (float)$c['coste_hora_real'] : null;
            $delta = ($real !== null && $conv > 0) ? round(($real - $conv) / $conv * 100, 1) : null;
            $json = s(json_encode([
                'nombre' => $c['nombre'], 'label' => $c['label'],
                'coste_hora_convenio' => $conv, 'coste_hora_real' => $real,
                'justificacion_ajuste' => $c['justificacion_ajuste'],
            ], JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2"><span class="font-semibold text-primary"><?= s((string)$c['label']) ?></span><div class="text-[11px] text-secondary font-mono"><?= s((string)$c['nombre']) ?></div><?php if (!empty($c['justificacion_ajuste'])): ?><div class="text-[10.5px] text-amber-600 mt-0.5 flex items-center gap-1" title="Ajuste manual justificado"><i data-lucide="pencil-line" class="w-3 h-3"></i><?= s((string)$c['justificacion_ajuste']) ?></div><?php endif; ?></td>
          <td class="px-3 py-2 text-right tabular-nums"><?= (int)$c['n_activos'] ?></td>
          <td class="px-3 py-2 text-right tabular-nums"><?= $conv > 0 ? hue_money($conv) : '<span class="text-secondary">—</span>' ?></td>
          <td class="px-3 py-2 text-right tabular-nums font-semibold"><?= $real !== null ? hue_money($real) : '<span class="text-secondary">Sin dato</span>' ?></td>
          <td class="px-3 py-2 text-right tabular-nums">
            <?php if ($delta !== null): ?>
              <span class="<?= $delta > 0 ? 'text-rose-600' : ($delta < 0 ? 'text-emerald-600' : 'text-secondary') ?> font-semibold"><?= ($delta > 0 ? '+' : '') . number_format($delta, 1, ',', '.') ?>%</span>
            <?php else: ?><span class="text-secondary">—</span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= $c['media_plantilla'] !== null ? hue_money((float)$c['media_plantilla']) : '—' ?></td>
          <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= number_format((float)$c['horas_90'], 0, ',', '.') ?></td>
          <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= isset($fichPorCat[(string)$c['nombre']]) ? number_format((float)$fichPorCat[(string)$c['nombre']], 0, ',', '.') : '—' ?></td>
          <td class="px-3 py-2 text-right"><button type="button" onclick='hueCosteAjustar(<?= $json ?>)' title="Ajuste manual" aria-label="Ajuste manual" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="sliders-horizontal" class="w-3.5 h-3.5"></i></button></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <p class="text-[11px] text-slate-400 mt-2 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>El coste real se calcula como media ponderada por horas de los partes validados de los últimos 90 días. Las horas fichadas vienen del fichador del core (trabajadores con usuario enlazado). Es la fuente de mano de obra del motor de presupuestos.</p>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('euro', 'Coste/hora', 'Convenio vs coste real por categoría de oficio — fuente del motor para mano de obra',
        hue_export_menu('router.php?view=hue_costes_mo&action=coste_export')
        . '<button type="button" onclick="hueCosteRecalcular()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>Recalcular desde partes</button>') ?>

  <?= $region ?>

  <!-- Modal ajuste manual -->
  <div id="hue-coste-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full my-8">
      <form id="hue-coste-form" class="p-5" onsubmit="return hueCosteSubmit(event)">
        <input type="hidden" name="categoria">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-[15px] font-bold text-slate-900">Ajuste manual de coste/hora</h3>
          <button type="button" onclick="hueCosteClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <p id="hue-coste-cat" class="text-[12.5px] text-secondary mb-3"></p>
        <div class="space-y-3">
          <div><?= hue_label('Coste/hora real (€)', true) ?><input name="coste_hora_real" inputmode="decimal" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="coste_hora_real" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= hue_label('Justificación del ajuste', true) ?><textarea name="justificacion" rows="2" placeholder="Motivo del ajuste (queda auditado)…" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea><p data-err="justificacion" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
        </div>
        <p class="text-[11px] text-slate-400 mt-3 flex items-center gap-1"><i data-lucide="shield-alert" class="w-3 h-3"></i>El ajuste se registra en el histórico de auditoría con su justificación.</p>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="hueCosteClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Aplicar ajuste</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-costes">
(function () {
  if (window.__goCostesInit) return; window.__goCostesInit = true;
  var URL = 'router.php?view=hue_costes_mo';
  function modal() { return document.getElementById('hue-coste-modal'); }
  function form()  { return document.getElementById('hue-coste-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  window.hueCosteClose = function () { modal().classList.add('hidden'); };
  window.hueCosteAjustar = function (d) {
    var f = form(); f.reset(); clearErrs();
    f.elements['categoria'].value = d.nombre;
    if (d.coste_hora_real != null) f.elements['coste_hora_real'].value = d.coste_hora_real;
    document.getElementById('hue-coste-cat').innerHTML = 'Categoría <strong>' + d.label + '</strong> · convenio ' + (d.coste_hora_convenio || 0) + ' €/h';
    modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.hueCosteSubmit = function (e) {
    e.preventDefault(); clearErrs();
    huePost(URL + '&action=coste_ajustar', new FormData(form()), function (j) {
      if (j && j.ok) { hueCosteClose(); hueReload('#hue-costes-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (kk) { var p = form().querySelector('[data-err="' + kk + '"]'); if (p) { p.textContent = j.errors[kk]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.hueCosteRecalcular = function () {
    hueConfirm('Se recalculará el coste/hora real de cada categoría a partir de los partes validados de los últimos 90 días.', function () {
      huePost(URL + '&action=coste_recalcular', {}, function (j) { if (j && j.ok !== false) hueReload('#hue-costes-region'); });
    }, { title: '¿Recalcular coste/hora?', danger: false, okLabel: 'Sí, recalcular' });
  };
})();
</script>
