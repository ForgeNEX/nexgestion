<?php
/**
 * NEX Obras · gob_rrhh — COSTE/HORA real por categoría.
 * Fuente del motor de presupuestos para mano de obra: por cada categoría de
 * oficio muestra el coste/hora de convenio frente al coste real calculado desde
 * fichajes y partes (gobh_recalcular_coste_hora). Permite ajuste manual con
 * justificación auditada (coste_ajustar), override individual por trabajador
 * (gob_coste_hora_trabajador, prioridad sobre el cálculo por categoría) y
 * recálculo global (coste_recalcular, guarda histórico en
 * gob_coste_hora_historico → gráfico de evolución). Desde 1.2.0 compara además
 * el coste real con el ESTIMADO en los presupuestos
 * (gobh_desviacion_coste_hora) y ALERTA a los responsables cuando la desviación
 * supera gob_umbral_desviacion, igual que las desviaciones de obra; degrada con
 * probe si gob_presupuestos no está instalado. Export de la tabla.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');
gobh_ensure_schema($pdo);

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

// ── Desviación coste/hora REAL vs ESTIMADO en presupuestos ───────────────────
// Mismo umbral configurable que las desviaciones de obra (gob_umbral_desviacion).
// Degrada con probe: sin gob_presupuestos instalado, $desv['disponible']=false
// y la vista lo dice en vez de inventar un estimado.
$desv = gobh_desviacion_coste_hora($pdo);
// Aviso a los responsables (gob_notify), una tanda al día como máximo: no hay
// ejecución programada garantizada para módulos externos, así que se dispara al
// entrar en la vista. Ver gobh_alertar_desviacion_coste() en lib.php.
$desvNotificado = gobh_alertar_desviacion_coste($pdo, $desv);

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// Enriquecemos cada categoría con métricas vivas de fichajes (últimos 90 días)
$cats = $pdo->query("SELECT c.*,
    (SELECT COUNT(*) FROM gob_trabajadores t WHERE t.categoria = c.nombre AND t.estado='activo') AS n_activos,
    (SELECT COALESCE(SUM(f.horas),0) FROM gob_fichajes f JOIN gob_trabajadores t ON t.id=f.trabajador_id
        WHERE t.categoria = c.nombre AND date(f.fecha) >= " . gob_sql_date_add_days($pdo, -90) . ") AS horas_90,
    (SELECT AVG(t.coste_hora) FROM gob_trabajadores t WHERE t.categoria = c.nombre AND t.estado='activo' AND t.coste_hora>0) AS media_plantilla
    FROM gob_categorias c ORDER BY c.label")->fetchAll();

// KPIs
$kCats   = count($cats);
$kConRe  = 0; $sumReal = 0.0; $nReal = 0;
foreach ($cats as $c) {
    if ($c['coste_hora_real'] !== null && (float)$c['coste_hora_real'] > 0) { $kConRe++; $sumReal += (float)$c['coste_hora_real']; $nReal++; }
}
$kMediaReal = $nReal > 0 ? round($sumReal / $nReal, 2) : 0.0;
$kHoras90 = (float)$pdo->query("SELECT COALESCE(SUM(horas),0) FROM gob_fichajes WHERE date(fecha) >= " . gob_sql_date_add_days($pdo, -90) . "")->fetchColumn();

// Trabajadores con override individual vigente
$overrides = $pdo->query("SELECT o.*, t.nombre AS trab_nombre, t.categoria FROM gob_coste_hora_trabajador o
                           LEFT JOIN gob_trabajadores t ON t.id = o.trabajador_id ORDER BY t.nombre")->fetchAll();
$trabOpts  = $pdo->query("SELECT id, nombre FROM gob_trabajadores WHERE estado='activo' ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);

// Histórico de evolución del coste/hora real por categoría (últimos recálculos)
$hist = $pdo->query("SELECT categoria, coste_hora, fecha FROM gob_coste_hora_historico ORDER BY fecha ASC, id ASC")->fetchAll();
$histPorCat = [];
foreach ($hist as $h) $histPorCat[$h['categoria']][$h['fecha']] = (float)$h['coste_hora'];
$fechasHist = array_values(array_unique(array_map(fn($h) => $h['fecha'], $hist)));
sort($fechasHist);
$catLabels = [];
foreach ($cats as $c) $catLabels[$c['nombre']] = $c['label'];
$chartHist = null;
if ($fechasHist) {
    $palette = ['#6366f1', '#0ea5e9', '#f59e0b', '#10b981', '#ef4444', '#8b5cf6', '#ec4899', '#14b8a6'];
    $series = []; $i = 0;
    foreach ($histPorCat as $catNombre => $porFecha) {
        $data = [];
        foreach ($fechasHist as $f) $data[] = isset($porFecha[$f]) ? $porFecha[$f] : null;
        $series[] = [
            'name' => $catLabels[$catNombre] ?? $catNombre, 'type' => 'line', 'smooth' => true, 'connectNulls' => true,
            'data' => $data, 'itemStyle' => ['color' => $palette[$i % count($palette)]],
        ];
        $i++;
    }
    $chartHist = [
        'grid' => ['left' => 8, 'right' => 16, 'top' => 30, 'bottom' => 8, 'containLabel' => true],
        'tooltip' => ['trigger' => 'axis'],
        'legend' => ['top' => 0, 'right' => 0, 'textStyle' => ['fontSize' => 11]],
        'xAxis' => ['type' => 'category', 'data' => array_map(fn($f) => gob_date_es($f), $fechasHist), 'axisLabel' => ['fontSize' => 10]],
        'yAxis' => ['type' => 'value', 'name' => '€/h', 'nameTextStyle' => ['fontSize' => 10]],
        'series' => $series,
    ];
}

ob_start(); ?>
<div id="gobh-costes-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobh-guide-kpis"><?= gob_kpis([
      ['label' => 'Categorías de oficio', 'value' => $kCats, 'color' => 'indigo', 'icon' => 'layers'],
      ['label' => 'Con coste real',       'value' => $kConRe . ' / ' . $kCats, 'color' => 'emerald', 'icon' => 'badge-check'],
      ['label' => 'Coste real medio/h',   'value' => gob_money($kMediaReal), 'color' => 'blue', 'icon' => 'euro'],
      ['label' => 'Horas base (90 días)', 'value' => number_format($kHoras90, 0, ',', '.') . ' h', 'color' => 'slate', 'icon' => 'timer'],
      ['label' => 'Desviadas vs presupuesto',
       'value' => $desv['disponible'] ? (int)$desv['desviadas'] : '—',
       'color' => ($desv['disponible'] && $desv['desviadas'] > 0) ? 'rose' : 'emerald', 'icon' => 'trending-up',
       'sub' => $desv['disponible']
            ? 'Umbral ' . number_format($desv['umbral'], 1, ',', '.') . '%'
            : 'Requiere Presupuestos'],
  ], '#gobh-costes-region', 'outerHTML') ?></div>

  <?php if ($desv['disponible'] && $desv['desviadas'] > 0): ?>
  <div class="rounded-xl border border-rose-200 bg-rose-50 text-rose-800 px-4 py-3 mb-4 flex items-start gap-3">
    <i data-lucide="alert-triangle" class="w-5 h-5 mt-0.5 shrink-0"></i>
    <div class="flex-1">
      <p class="text-[13px] font-bold"><?= (int)$desv['desviadas'] ?> categoría(s) con el coste/hora REAL desviado más de <?= s(number_format($desv['umbral'], 1, ',', '.')) ?>% del presupuestado</p>
      <p class="text-[11.5px] opacity-90 mt-0.5">
        <?php
        $ls = [];
        foreach ($desv['filas'] as $f) { if ($f['supera']) $ls[] = $f['label'] . ' ' . ($f['desviacion'] > 0 ? '+' : '') . number_format($f['desviacion'], 1, ',', '.') . '%'; }
        echo s(implode(' · ', array_slice($ls, 0, 8)));
        ?>
      </p>
      <p class="text-[10.5px] opacity-70 mt-1"><?= $desvNotificado
            ? 'Aviso enviado hoy a los responsables en sus notificaciones.'
            : 'Los responsables ya fueron avisados hoy (un aviso al día).' ?> Umbral configurable en Configuración › Parámetros (<code>gob_umbral_desviacion</code>).</p>
    </div>
  </div>
  <?php endif; ?>

  <div id="gobh-guide-tabla-cats" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th_plain('Categoría') ?>
        <?= gob_th_plain('Activos', 'right') ?>
        <?= gob_th_plain('Convenio €/h', 'right') ?>
        <?= gob_th_plain('Real €/h', 'right') ?>
        <?= gob_th_plain('Δ vs convenio', 'right') ?>
        <?= gob_th_plain('Media plantilla', 'right') ?>
        <?= gob_th_plain('Horas 90d', 'right') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$cats) echo gob_empty(8, 'No hay categorías de oficio definidas.', 'layers'); ?>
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
          <td class="px-3 py-2 text-right tabular-nums"><?= $conv > 0 ? gob_money($conv) : '<span class="text-secondary">—</span>' ?></td>
          <td class="px-3 py-2 text-right tabular-nums font-semibold"><?= $real !== null ? gob_money($real) : '<span class="text-secondary">Sin dato</span>' ?></td>
          <td class="px-3 py-2 text-right tabular-nums">
            <?php if ($delta !== null): ?>
              <span class="<?= $delta > 0 ? 'text-rose-600' : ($delta < 0 ? 'text-emerald-600' : 'text-secondary') ?> font-semibold"><?= ($delta > 0 ? '+' : '') . number_format($delta, 1, ',', '.') ?>%</span>
            <?php else: ?><span class="text-secondary">—</span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= $c['media_plantilla'] !== null ? gob_money((float)$c['media_plantilla']) : '—' ?></td>
          <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= number_format((float)$c['horas_90'], 0, ',', '.') ?></td>
          <td class="px-3 py-2 text-right"><button type="button" onclick='gobhCosteAjustar(<?= $json ?>)' title="Ajuste manual" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="sliders-horizontal" class="w-3.5 h-3.5"></i></button></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <p class="text-[11px] text-slate-400 mt-2 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>El coste real se calcula como media ponderada por horas de los fichajes de los últimos 90 días. Es la fuente de mano de obra del motor de presupuestos.</p>

  <!-- Real vs presupuestado: la desviación que dispara la alerta -->
  <div id="gobh-guide-desviacion" class="bg-surface rounded-xl border border-slate-200 overflow-hidden mt-4">
    <div class="px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
      <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="scale" class="w-3.5 h-3.5 text-indigo-500"></i>Coste/hora real vs presupuestado<?= $desv['disponible'] ? ' · umbral ' . s(number_format($desv['umbral'], 1, ',', '.')) . '%' : '' ?></p>
    </div>
    <?php if (!$desv['disponible']): ?>
    <div class="p-4 text-[12px] text-secondary flex items-start gap-2">
      <i data-lucide="plug" class="w-4 h-4 mt-0.5 text-slate-300 shrink-0"></i>
      <span>El módulo <strong>Presupuestos</strong> no está instalado: sin él no hay coste/hora estimado con el que comparar. El resto de la vista (convenio vs real) funciona igual.</span>
    </div>
    <?php elseif (!$desv['filas']): ?>
    <div class="p-4 text-[12px] text-secondary flex items-start gap-2">
      <i data-lucide="info" class="w-4 h-4 mt-0.5 text-slate-300 shrink-0"></i>
      <span>Aún no hay comparación posible: hacen falta partidas presupuestadas con <code>categoria_mo</code> y horas de mano de obra, y coste real calculado para esas categorías.</span>
    </div>
    <?php else: ?>
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th_plain('Categoría') ?><?= gob_th_plain('Presupuestado €/h', 'right') ?><?= gob_th_plain('Real €/h', 'right') ?>
        <?= gob_th_plain('Desviación', 'right') ?><?= gob_th_plain('Horas presupuestadas', 'right') ?><?= gob_th_plain('') ?>
      </tr></thead>
      <tbody>
        <?php foreach ($desv['filas'] as $f): ?>
        <tr class="border-b border-slate-100 <?= $f['supera'] ? 'bg-rose-50/40' : '' ?>">
          <td class="px-3 py-2 font-semibold text-primary"><?= s($f['label']) ?></td>
          <td class="px-3 py-2 text-right tabular-nums"><?= s(gob_money($f['estimado'])) ?></td>
          <td class="px-3 py-2 text-right tabular-nums font-semibold"><?= s(gob_money($f['real'])) ?></td>
          <td class="px-3 py-2 text-right tabular-nums font-bold <?= $f['supera'] ? ($f['desviacion'] > 0 ? 'text-rose-600' : 'text-amber-600') : 'text-secondary' ?>">
            <?= ($f['desviacion'] > 0 ? '+' : '') . s(number_format($f['desviacion'], 1, ',', '.')) ?>%
          </td>
          <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= s(number_format($f['horas_pres'], 2, ',', '.')) ?> h</td>
          <td class="px-3 py-2">
            <?php if ($f['supera']): ?>
            <span class="<?= htmlspecialchars(ui_badge_classes('danger', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="alert-triangle" class="w-3 h-3"></i>Supera el umbral</span>
            <?php else: ?><span class="text-[11px] text-emerald-600 inline-flex items-center gap-1"><i data-lucide="check" class="w-3 h-3"></i>En rango</span><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="text-[10.5px] text-slate-400 px-3.5 py-2">Presupuestado = media ponderada por horas de <code>precio_mano_obra / horas_mo</code> de las partidas con esa categoría de mano de obra, sobre presupuestos no rechazados ni caducados.</p>
    <?php endif; ?>
  </div>

  <?php if ($chartHist): ?>
  <div class="bg-surface rounded-xl border border-slate-200 p-4 mt-4">
    <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="trending-up" class="w-3.5 h-3.5 text-indigo-500"></i>Evolución del coste/hora real por categoría</p>
    <div data-crm-chart="echarts" data-chart-config='<?= s(json_encode($chartHist, JSON_UNESCAPED_UNICODE)) ?>' style="min-height:260px"></div>
  </div>
  <?php else: ?>
  <div class="bg-surface rounded-xl border border-slate-200 p-4 mt-4 text-center text-[12px] text-secondary"><i data-lucide="trending-up" class="w-5 h-5 mx-auto mb-1.5 text-slate-300"></i>Aún no hay histórico: se registra una fila por categoría cada vez que se recalcula desde fichajes.</div>
  <?php endif; ?>

  <!-- Override individual de coste/hora por trabajador -->
  <div id="gobh-guide-overrides" class="bg-surface rounded-xl border border-slate-200 overflow-hidden mt-4">
    <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
      <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="user-cog" class="w-3.5 h-3.5 text-indigo-500"></i>Ajuste individual de coste/hora (prioridad sobre la categoría)</p>
      <button type="button" onclick="gobhCosteTrabNew()" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex"><i data-lucide="plus" class="w-3 h-3"></i>Fijar override</button>
    </div>
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr><?= gob_th_plain('Trabajador') ?><?= gob_th_plain('Categoría') ?><?= gob_th_plain('Coste/hora fijado', 'right') ?><?= gob_th_plain('Notas') ?><?= gob_th_plain('', 'right') ?></tr></thead>
      <tbody>
        <?php if (!$overrides) echo gob_empty(5, 'Sin overrides individuales: se usa el coste por categoría para todos.', 'user-cog'); ?>
        <?php foreach ($overrides as $o):
            $jsonO = s(json_encode($o, JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2 font-medium"><?= s((string)($o['trab_nombre'] ?? ('#' . $o['trabajador_id']))) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s($catLabels[$o['categoria']] ?? (string)($o['categoria'] ?? '—')) ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= gob_money((float)$o['coste_hora']) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px] truncate max-w-[220px]"><?= s((string)($o['notas'] ?: '—')) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" onclick='gobhCosteTrabEdit(<?= $jsonO ?>)' title="Editar" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick="gobhCosteTrabQuitar(<?= (int)$o['trabajador_id'] ?>)" title="Quitar override" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_rrhh" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('euro', 'Coste/hora real', 'Convenio vs coste real por categoría de oficio — fuente del motor para mano de obra',
        '<span id="gobh-guide-export">' . gob_export_menu('router.php?view=gobh_costes_mo&action=gobh_coste_export') . '</span>'
        . '<button type="button" id="gobh-guide-recalcular" onclick="gobhCosteRecalcular()" class="' . htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) . ' inline-flex"><i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>Recalcular desde fichajes</button>'
        . gobh_guide_button('costes_mo')) ?>

  <?= $region ?>

  <!-- Modal ajuste manual -->
  <!-- Visibilidad por UN SOLO mecanismo (style.display), como en Ausencias/PRL. -->
  <div id="gobh-coste-modal" data-gobh-modal style="display:none" class="fixed inset-0 z-[300] bg-slate-900/50 items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full my-8">
      <form hx-boost="false" id="gobh-coste-form" class="p-5" onsubmit="return gobhCosteSubmit(event)">
        <input type="hidden" name="categoria">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-[15px] font-bold text-slate-900">Ajuste manual de coste/hora</h3>
          <button type="button" onclick="gobhCosteClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <p id="gobh-coste-cat" class="text-[12.5px] text-secondary mb-3"></p>
        <div class="space-y-3">
          <div><?= gob_label('Coste/hora real (€)', true) ?><input name="coste_hora_real" inputmode="decimal" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="coste_hora_real" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Justificación del ajuste', true) ?><textarea name="justificacion" rows="2" placeholder="Motivo del ajuste (queda auditado)…" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea><p data-err="justificacion" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
        </div>
        <p class="text-[11px] text-slate-400 mt-3 flex items-center gap-1"><i data-lucide="shield-alert" class="w-3 h-3"></i>El ajuste se registra en el histórico de auditoría con su justificación.</p>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobhCosteClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Aplicar ajuste</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal override individual -->
  <div id="gobh-coste-trab-modal" data-gobh-modal style="display:none" class="fixed inset-0 z-[300] bg-slate-900/50 items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full my-8">
      <form hx-boost="false" id="gobh-coste-trab-form" class="p-5" onsubmit="return gobhCosteTrabSubmit(event)">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-[15px] font-bold text-slate-900">Coste/hora individual del trabajador</h3>
          <button type="button" onclick="gobhCosteTrabClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="space-y-3">
          <div><?= gob_label('Trabajador', true) ?><select name="trabajador_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Selecciona —</option><?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>"><?= s($tn) ?></option><?php endforeach; ?></select></div>
          <div><?= gob_label('Coste/hora fijado (€)', true) ?><input name="coste_hora" inputmode="decimal" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="coste_hora" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Notas') ?><input name="notas" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        </div>
        <p class="text-[11px] text-slate-400 mt-3 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>Este coste tiene prioridad sobre el cálculo por categoría al imputar fichajes. Deja el coste vacío o a 0 para quitar el override.</p>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobhCosteTrabClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script data-fragment-script="gobh-guide-steps-costes">
window.gobhGuideSteps = window.gobhGuideSteps || {};
window.gobhGuideSteps.costes_mo = [
  { sel: null, title: 'Coste/hora real', text: 'Por cada categoría de oficio (albañilería, electricidad…) compara el coste/hora de convenio con el REAL, calculado como media ponderada por horas de los fichajes de los últimos 90 días. Es la fuente que usa el motor de presupuestos para estimar mano de obra.' },
  { sel: '#gobh-guide-kpis', title: 'Indicadores', text: 'Categorías definidas, cuántas ya tienen coste real calculado, el coste real medio y las horas base usadas (últimos 90 días). «Desviadas vs presupuesto» solo está disponible si tienes el módulo de Presupuestos.' },
  { sel: '#gobh-guide-tabla-cats', title: 'Convenio vs real por categoría', text: 'Δ vs convenio muestra cuánto se desvía el coste real del de convenio, en %. El icono de ajustes abre un ajuste manual con justificación auditada (por ejemplo, si sabes que el dato real está sesgado por pocos fichajes).' },
  { sel: '#gobh-guide-recalcular', title: 'Recalcular desde fichajes', text: 'Vuelve a calcular el coste/hora real de todas las categorías a partir de los fichajes recientes y guarda un punto en el histórico de evolución (el gráfico de más abajo).' },
  { sel: '#gobh-guide-desviacion', title: 'Real vs presupuestado', text: 'Compara el coste/hora real con el ESTIMADO en los presupuestos vivos (ni rechazados ni caducados). Cuando la desviación supera el umbral configurado, se avisa automáticamente a los responsables (una vez al día). Requiere el módulo de Presupuestos.' },
  { sel: '#gobh-guide-overrides', title: 'Ajuste individual de coste/hora', text: 'Fija un coste/hora específico para un trabajador concreto: tiene prioridad sobre el cálculo por categoría al imputar sus fichajes. Útil para especialistas cuyo coste real difiere mucho de la media de su categoría.' },
  { sel: '#gobh-guide-export', title: 'Exportar', text: 'Descarga la comparativa de coste/hora en Excel o PDF.' }
];
</script>
<?= gobh_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="gobh-costes">
(function () {
  var GOBH_COSTES_JS = '1.2.0';
  if (window.__gobhCostesInit === GOBH_COSTES_JS) return;
  window.__gobhCostesInit = GOBH_COSTES_JS;
  var URL = 'router.php?view=gobh_costes_mo';
  function modal() { return document.getElementById('gobh-coste-modal'); }
  function form()  { return document.getElementById('gobh-coste-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  function openModal(el) { if (el) el.style.display = 'flex'; }
  function closeModal(el) { if (el) el.style.display = 'none'; }
  window.gobhCosteClose = function () { closeModal(modal()); };
  window.gobhCosteAjustar = function (d) {
    var f = form(); f.reset(); clearErrs();
    f.elements['categoria'].value = d.nombre;
    if (d.coste_hora_real != null) f.elements['coste_hora_real'].value = d.coste_hora_real;
    document.getElementById('gobh-coste-cat').innerHTML = 'Categoría <strong>' + d.label + '</strong> · convenio ' + (d.coste_hora_convenio || 0) + ' €/h';
    openModal(modal()); if (window.lucide) lucide.createIcons();
  };
  window.gobhCosteSubmit = function (e) {
    e.preventDefault(); clearErrs();
    gobPost(URL + '&action=gobh_coste_ajustar', new FormData(form()), function (j) {
      if (j && j.ok) { gobhCosteClose(); gobReload('#gobh-costes-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (kk) { var p = form().querySelector('[data-err="' + kk + '"]'); if (p) { p.textContent = j.errors[kk]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.gobhCosteRecalcular = function () {
    gobConfirm('Se recalculará el coste/hora real de cada categoría a partir de los fichajes de los últimos 90 días.', function () {
      gobPost(URL + '&action=gobh_coste_recalcular', {}, function (j) { if (j && j.ok !== false) gobReload('#gobh-costes-region'); });
    }, { title: '¿Recalcular coste/hora?', danger: false, okLabel: 'Sí, recalcular' });
  };

  // ── Override individual de coste/hora ────────────────────────────────────
  function trabModal() { return document.getElementById('gobh-coste-trab-modal'); }
  function trabForm()  { return document.getElementById('gobh-coste-trab-form'); }
  window.gobhCosteTrabClose = function () { closeModal(trabModal()); };
  window.gobhCosteTrabNew = function () {
    var f = trabForm(); f.reset();
    f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); });
    openModal(trabModal()); if (window.lucide) lucide.createIcons();
  };
  window.gobhCosteTrabEdit = function (d) {
    var f = trabForm(); f.reset();
    if (f.elements['trabajador_id']) f.elements['trabajador_id'].value = d.trabajador_id;
    if (f.elements['coste_hora']) f.elements['coste_hora'].value = d.coste_hora;
    if (f.elements['notas']) f.elements['notas'].value = d.notas || '';
    openModal(trabModal()); if (window.lucide) lucide.createIcons();
  };
  window.gobhCosteTrabSubmit = function (e) {
    e.preventDefault();
    trabForm().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); });
    gobPost(URL + '&action=gobh_coste_trab_ajustar', new FormData(trabForm()), function (j) {
      if (j && j.ok) { gobhCosteTrabClose(); gobReload('#gobh-costes-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (kk) { var p = trabForm().querySelector('[data-err="' + kk + '"]'); if (p) { p.textContent = j.errors[kk]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.gobhCosteTrabQuitar = function (trabajadorId) {
    gobConfirm('Se eliminará el override individual y volverá a usarse el cálculo por categoría.', function () {
      var fd = new FormData(); fd.append('trabajador_id', trabajadorId); fd.append('coste_hora', '0');
      gobPost(URL + '&action=gobh_coste_trab_ajustar', fd, function (j) { if (j && j.ok !== false) gobReload('#gobh-costes-region'); });
    }, { title: '¿Quitar override?' });
  };
})();
</script>
