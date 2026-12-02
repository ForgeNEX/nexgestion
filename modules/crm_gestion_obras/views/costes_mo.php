<?php
/**
 * CORECONS · D5 RRHH — COSTE/HORA real por categoría.
 * Fuente del motor de presupuestos para mano de obra: por cada categoría de
 * oficio muestra el coste/hora de convenio frente al coste real calculado desde
 * fichajes y partes (go_recalcular_coste_hora). Permite ajuste manual con
 * justificación auditada (coste_ajustar) y recálculo global (coste_recalcular).
 * Export de la tabla comparativa.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
go_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => go_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// Enriquecemos cada categoría con métricas vivas de fichajes (últimos 90 días)
$cats = $pdo->query("SELECT c.*,
    (SELECT COUNT(*) FROM go_trabajadores t WHERE t.categoria = c.nombre AND t.estado='activo') AS n_activos,
    (SELECT COALESCE(SUM(f.horas),0) FROM go_fichajes f JOIN go_trabajadores t ON t.id=f.trabajador_id
        WHERE t.categoria = c.nombre AND date(f.fecha) >= " . go_sql_date_add_days($pdo, -90) . ") AS horas_90,
    (SELECT AVG(t.coste_hora) FROM go_trabajadores t WHERE t.categoria = c.nombre AND t.estado='activo' AND t.coste_hora>0) AS media_plantilla
    FROM go_categorias c ORDER BY c.label")->fetchAll();

// KPIs
$kCats   = count($cats);
$kConRe  = 0; $sumReal = 0.0; $nReal = 0;
foreach ($cats as $c) {
    if ($c['coste_hora_real'] !== null && (float)$c['coste_hora_real'] > 0) { $kConRe++; $sumReal += (float)$c['coste_hora_real']; $nReal++; }
}
$kMediaReal = $nReal > 0 ? round($sumReal / $nReal, 2) : 0.0;
$kHoras90 = (float)$pdo->query("SELECT COALESCE(SUM(horas),0) FROM go_fichajes WHERE date(fecha) >= " . go_sql_date_add_days($pdo, -90) . "")->fetchColumn();

ob_start(); ?>
<div id="go-costes-region" data-url="<?= s($urlFn()) ?>">
  <?= go_kpis([
      ['label' => 'Categorías de oficio', 'value' => $kCats, 'color' => 'indigo', 'icon' => 'layers'],
      ['label' => 'Con coste real',       'value' => $kConRe . ' / ' . $kCats, 'color' => 'emerald', 'icon' => 'badge-check'],
      ['label' => 'Coste real medio/h',   'value' => go_money($kMediaReal), 'color' => 'blue', 'icon' => 'euro'],
      ['label' => 'Horas base (90 días)', 'value' => number_format($kHoras90, 0, ',', '.') . ' h', 'color' => 'slate', 'icon' => 'timer'],
  ], '#go-costes-region', 'outerHTML') ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= go_th_plain('Categoría') ?>
        <?= go_th_plain('Activos', 'right') ?>
        <?= go_th_plain('Convenio €/h', 'right') ?>
        <?= go_th_plain('Real €/h', 'right') ?>
        <?= go_th_plain('Δ vs convenio', 'right') ?>
        <?= go_th_plain('Media plantilla', 'right') ?>
        <?= go_th_plain('Horas 90d', 'right') ?>
        <?= go_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$cats) echo go_empty(8, 'No hay categorías de oficio definidas.', 'layers'); ?>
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
          <td class="px-3 py-2 text-right tabular-nums"><?= $conv > 0 ? go_money($conv) : '<span class="text-secondary">—</span>' ?></td>
          <td class="px-3 py-2 text-right tabular-nums font-semibold"><?= $real !== null ? go_money($real) : '<span class="text-secondary">Sin dato</span>' ?></td>
          <td class="px-3 py-2 text-right tabular-nums">
            <?php if ($delta !== null): ?>
              <span class="<?= $delta > 0 ? 'text-rose-600' : ($delta < 0 ? 'text-emerald-600' : 'text-secondary') ?> font-semibold"><?= ($delta > 0 ? '+' : '') . number_format($delta, 1, ',', '.') ?>%</span>
            <?php else: ?><span class="text-secondary">—</span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= $c['media_plantilla'] !== null ? go_money((float)$c['media_plantilla']) : '—' ?></td>
          <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= number_format((float)$c['horas_90'], 0, ',', '.') ?></td>
          <td class="px-3 py-2 text-right"><button type="button" onclick='goCosteAjustar(<?= $json ?>)' title="Ajuste manual" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="sliders-horizontal" class="w-3.5 h-3.5"></i></button></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <p class="text-[11px] text-slate-400 mt-2 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>El coste real se calcula como media ponderada por horas de los fichajes de los últimos 90 días. Es la fuente de mano de obra del motor de presupuestos.</p>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="crm_gestion_obras" x-data>
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_page_header('euro', 'Coste/hora real', 'Convenio vs coste real por categoría de oficio — fuente del motor para mano de obra',
        go_export_menu('router.php?view=obras_costes_mo&action=coste_export')
        . '<button type="button" onclick="goCosteRecalcular()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold transition-colors bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>Recalcular desde fichajes</button>') ?>

  <?= $region ?>

  <!-- Modal ajuste manual -->
  <div id="go-coste-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full my-8">
      <form id="go-coste-form" class="p-5" onsubmit="return goCosteSubmit(event)">
        <input type="hidden" name="categoria">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-[15px] font-bold text-slate-900">Ajuste manual de coste/hora</h3>
          <button type="button" onclick="goCosteClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <p id="go-coste-cat" class="text-[12.5px] text-secondary mb-3"></p>
        <div class="space-y-3">
          <div><?= go_label('Coste/hora real (€)', true) ?><input name="coste_hora_real" inputmode="decimal" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="coste_hora_real" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= go_label('Justificación del ajuste', true) ?><textarea name="justificacion" rows="2" placeholder="Motivo del ajuste (queda auditado)…" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea><p data-err="justificacion" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
        </div>
        <p class="text-[11px] text-slate-400 mt-3 flex items-center gap-1"><i data-lucide="shield-alert" class="w-3 h-3"></i>El ajuste se registra en el histórico de auditoría con su justificación.</p>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="goCosteClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Aplicar ajuste</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?= go_shared_js() ?>
<script data-fragment-script="go-costes">
(function () {
  if (window.__goCostesInit) return; window.__goCostesInit = true;
  var URL = 'router.php?view=obras_costes_mo';
  function modal() { return document.getElementById('go-coste-modal'); }
  function form()  { return document.getElementById('go-coste-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  window.goCosteClose = function () { modal().classList.add('hidden'); };
  window.goCosteAjustar = function (d) {
    var f = form(); f.reset(); clearErrs();
    f.elements['categoria'].value = d.nombre;
    if (d.coste_hora_real != null) f.elements['coste_hora_real'].value = d.coste_hora_real;
    document.getElementById('go-coste-cat').innerHTML = 'Categoría <strong>' + d.label + '</strong> · convenio ' + (d.coste_hora_convenio || 0) + ' €/h';
    modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.goCosteSubmit = function (e) {
    e.preventDefault(); clearErrs();
    goPost(URL + '&action=coste_ajustar', new FormData(form()), function (j) {
      if (j && j.ok) { goCosteClose(); goReload('#go-costes-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (kk) { var p = form().querySelector('[data-err="' + kk + '"]'); if (p) { p.textContent = j.errors[kk]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.goCosteRecalcular = function () {
    goConfirm('Se recalculará el coste/hora real de cada categoría a partir de los fichajes de los últimos 90 días.', function () {
      goPost(URL + '&action=coste_recalcular', {}, function (j) { if (j && j.ok !== false) goReload('#go-costes-region'); });
    }, { title: '¿Recalcular coste/hora?', danger: false, okLabel: 'Sí, recalcular' });
  };
})();
</script>
