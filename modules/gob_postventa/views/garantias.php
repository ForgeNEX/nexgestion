<?php
/**
 * NEX Obras · gob_postventa · Garantías de obra (D7 · gob_garantias): por obra, tipo LOE
 * (gob_tipos_garantia: acabados 12m, instalaciones 36m, estructural 120m),
 * inicio, duración, fin con cuenta atrás (gob_countdown_chip) y estado.
 * KPIs: activas, por vencer ≤60 días, vencidas y obras entregadas sin
 * garantías. Alta manual (gobv_gar_save) + botón "Activar garantías de obra
 * entregada" (gobv_gar_save op=activar_entregada: crea las 3 LOE que falten desde
 * fecha_fin_real). Filtros/orden/paginación/export (gobv_gar_export).
 * Región #go-garantias-region re-renderizada por outerHTML.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash   = $module_action_result ?? null;
$errors  = is_array($flash) ? ($flash['errors'] ?? []) : [];
$old     = is_array($flash) ? ($flash['old'] ?? []) : [];
$partial = ($_GET['partial'] ?? '') === 'table';
$hoy     = date('Y-m-d');

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (o.numero LIKE ? OR o.nombre LIKE ? OR c.name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$tipo = (string)($_GET['tipo'] ?? '');
if (isset(gobv_tipos_garantia()[$tipo])) {
    $where .= ' AND g.tipo = ?'; $params[] = $tipo;
    $chips[] = ['k' => 'tipo', 'label' => 'Tipo: ' . gobv_tipos_garantia()[$tipo]['label']];
}
$est = (string)($_GET['est'] ?? '');
if (isset(gobv_estados_garantia()[$est])) {
    $where .= $est === 'activa' ? " AND g.estado = 'activa' AND date(g.fecha_fin) >= " . gob_sql_today($pdo) . ""
                                : " AND (g.estado = 'vencida' OR date(g.fecha_fin) < " . gob_sql_today($pdo) . ")";
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . gobv_estados_garantia()[$est]['label']];
}
$venc60 = (string)($_GET['venc60'] ?? '') === '1';
if ($venc60) {
    $where .= " AND g.estado = 'activa' AND date(g.fecha_fin) >= " . gob_sql_today($pdo) . " AND date(g.fecha_fin) <= " . gob_sql_date_add_days($pdo, 60) . "";
    $chips[] = ['k' => 'venc60', 'label' => 'Vencen en ≤60 días'];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('fin', 'asc');
$sortMap = ['obra' => 'o.numero', 'cliente' => 'c.name', 'tipo' => 'g.tipo', 'inicio' => 'g.fecha_inicio', 'fin' => 'g.fecha_fin', 'estado' => 'g.estado'];
$orderBy = ($sortMap[$sortCol] ?? 'g.fecha_fin') . ' ' . $sortDir;

$perPage = gob_per_page();
$countSt = $pdo->prepare("SELECT COUNT(*) FROM gob_garantias g LEFT JOIN gob_obras o ON o.id = g.obra_id LEFT JOIN clients c ON c.id = o.client_id WHERE $where");
$countSt->execute($params);
$total = (int)$countSt->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);

$st = $pdo->prepare("SELECT g.*, o.numero AS obra_numero, o.nombre AS obra_nombre, o.estado AS obra_estado, c.name AS cliente
                       FROM gob_garantias g
                       LEFT JOIN gob_obras o ON o.id = g.obra_id
                       LEFT JOIN clients c ON c.id = o.client_id
                      WHERE $where ORDER BY $orderBy, g.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kActivas  = (int)$pdo->query("SELECT COUNT(*) FROM gob_garantias WHERE estado='activa' AND date(fecha_fin) >= " . gob_sql_today($pdo) . "")->fetchColumn();
$kVenc60   = (int)$pdo->query("SELECT COUNT(*) FROM gob_garantias WHERE estado='activa' AND date(fecha_fin) >= " . gob_sql_today($pdo) . " AND date(fecha_fin) <= " . gob_sql_date_add_days($pdo, 60) . "")->fetchColumn();
$kVencidas = (int)$pdo->query("SELECT COUNT(*) FROM gob_garantias WHERE estado='vencida' OR date(fecha_fin) < " . gob_sql_today($pdo) . "")->fetchColumn();
// Obras entregadas SIN ninguna garantía (candidatas al botón de activación)
$sinGar = $pdo->query("SELECT o.id, o.numero, o.nombre, o.fecha_fin_real FROM gob_obras o
                        WHERE o.estado = 'entregada' AND NOT EXISTS (SELECT 1 FROM gob_garantias g WHERE g.obra_id = o.id)
                        ORDER BY o.numero DESC")->fetchAll();

ob_start(); ?>
<div id="go-garantias-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobv-guide-kpis-gar"><?= gob_kpis([
      ['label' => 'Garantías activas', 'value' => $kActivas, 'color' => 'emerald', 'icon' => 'shield-check', 'url' => $urlFn(['est' => 'activa', 'p' => 1], ['q', 'venc60'])],
      ['label' => 'Por vencer (≤60 días)', 'value' => $kVenc60, 'color' => $kVenc60 > 0 ? 'orange' : 'emerald', 'icon' => 'shield-alert', 'url' => $urlFn(['venc60' => '1', 'p' => 1], ['q', 'est'])],
      ['label' => 'Vencidas', 'value' => $kVencidas, 'color' => 'rose', 'icon' => 'shield-off', 'url' => $urlFn(['est' => 'vencida', 'p' => 1], ['q', 'venc60'])],
      ['label' => 'Entregadas sin garantías', 'value' => count($sinGar), 'color' => count($sinGar) > 0 ? 'amber' : 'slate', 'icon' => 'hard-hat', 'sub' => 'pendientes de activar LOE'],
  ], '#go-garantias-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#go-garantias-region', 'router.php?view=gobv_garantias') ?>

  <div id="gobv-guide-tabla-gar" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th('obra', 'Obra', $sortCol, $sortDir, $urlFn, '#go-garantias-region') ?>
        <?= gob_th('cliente', 'Cliente', $sortCol, $sortDir, $urlFn, '#go-garantias-region') ?>
        <?= gob_th('tipo', 'Tipo de garantía', $sortCol, $sortDir, $urlFn, '#go-garantias-region') ?>
        <?= gob_th('inicio', 'Inicio', $sortCol, $sortDir, $urlFn, '#go-garantias-region') ?>
        <?= gob_th_plain('Duración') ?>
        <?= gob_th('fin', 'Fin / cuenta atrás', $sortCol, $sortDir, $urlFn, '#go-garantias-region') ?>
        <?= gob_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#go-garantias-region') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(8, 'No hay garantías que coincidan con los filtros.', 'shield-check'); ?>
        <?php foreach ($rows as $g):
            $vencidaG = $g['estado'] === 'vencida' || (string)$g['fecha_fin'] < $hoy; ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2">
            <?php if ($g['obra_numero']): ?>
              <a href="router.php?view=gobo_proyecto_detalle&id=<?= (int)$g['obra_id'] ?>" hx-get="router.php?view=gobo_proyecto_detalle&id=<?= (int)$g['obra_id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-semibold text-indigo-700 hover:underline font-mono text-[12px]"><?= s($g['obra_numero']) ?></a>
              <div class="text-[11.5px] text-secondary truncate max-w-[220px]"><?= s($g['obra_nombre']) ?></div>
            <?php else: ?><span class="text-secondary text-xs">—</span><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= s($g['cliente'] ?? '—') ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobv_tipos_garantia(), $g['tipo']) ?></td>
          <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= s(gob_date_es($g['fecha_inicio'])) ?></td>
          <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= (int)$g['duracion_meses'] ?> meses</td>
          <td class="px-3 py-2 whitespace-nowrap">
            <span class="text-secondary text-[12px] mr-1.5"><?= s(gob_date_es($g['fecha_fin'])) ?></span>
            <?= gob_countdown_chip($g['fecha_fin']) ?>
          </td>
          <td class="px-3 py-2"><?= gob_badge(gobv_estados_garantia(), $vencidaG ? 'vencida' : 'activa') ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" onclick="goGarDelete(<?= (int)$g['id'] ?>, '<?= s(addslashes((gobv_tipos_garantia()[$g['tipo']]['label'] ?? $g['tipo']) . ' · ' . ($g['obra_numero'] ?? ''))) ?>')" title="Eliminar" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-garantias-region', 'garantías') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }

$obrasOpc = gob_obras_options(false);
?>
<div data-module-root="gob_postventa" x-data="{modalAlta: <?= $errors ? 'true' : 'false' ?>}">
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('shield-check', 'Garantías de obra', 'LOE: acabados 1 año · instalaciones 3 años · estructural 10 años — activadas al entregar',
        '<span id="gobv-guide-alta-gar"><button type="button" @click="modalAlta=true" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-600 text-white text-[12.5px] font-semibold hover:bg-indigo-500"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Alta manual</button></span>'
        . '<span id="gobv-guide-export-gar">' . gob_export_menu('router.php?view=gobv_garantias&action=gobv_gar_export', ['q' => $q, 'tipo' => $tipo, 'est' => $est, 'venc60' => $venc60 ? '1' : '']) . '</span>'
        . gobv_guide_button('garantias')) ?>

  <?php if ($sinGar): ?>
  <!-- Obras entregadas sin garantías: activación LOE en un clic -->
  <div id="gobv-guide-singar" class="bg-amber-50 border border-amber-200 rounded-xl p-3.5 mb-4">
    <p class="text-[12.5px] font-semibold text-amber-800 flex items-center gap-1.5 mb-2"><i data-lucide="alert-triangle" class="w-4 h-4"></i><?= count($sinGar) ?> obra(s) entregadas sin garantías activadas</p>
    <div class="flex flex-wrap gap-2">
      <?php foreach ($sinGar as $so): ?>
      <form hx-post="router.php?view=gobv_garantias&action=gobv_gar_save" hx-target="#main-content" hx-swap="innerHTML" class="inline">
        <input type="hidden" name="op" value="activar_entregada">
        <input type="hidden" name="obra_id" value="<?= (int)$so['id'] ?>">
        <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white border border-amber-300 text-[12px] font-semibold text-amber-800 hover:bg-amber-100">
          <i data-lucide="shield-plus" class="w-3.5 h-3.5"></i>Activar garantías de <?= s($so['numero']) ?>
          <span class="font-normal text-amber-600">(desde <?= s(gob_date_es($so['fecha_fin_real']) ?: 'hoy') ?>)</span>
        </button>
      </form>
      <?php endforeach; ?>
    </div>
    <p class="text-[10.5px] text-amber-700 mt-2">Crea las 3 garantías LOE desde la fecha de fin real: acabados 12 meses · instalaciones 36 · estructural 120.</p>
  </div>
  <?php endif; ?>

  <form id="gobv-guide-filtros-gar" hx-get="router.php?view=gobv_garantias" hx-target="#go-garantias-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <input name="q" value="<?= s($q) ?>" placeholder="Buscar obra o cliente…" class="px-3 py-1.5 rounded-lg border border-slate-300 text-[13px] min-w-[220px]">
    <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los tipos</option>
      <?php foreach (gobv_tipos_garantia() as $k => $v): ?><option value="<?= $k ?>" <?= $tipo === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (gobv_estados_garantia() as $k => $v): ?><option value="<?= $k ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-1.5"><input type="checkbox" name="venc60" value="1" <?= $venc60 ? 'checked' : '' ?> class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?> w-3.5 h-3.5"> Vencen en ≤60 días</label>
  </form>

  <?= $region ?>

  <!-- Modal: alta manual de garantía -->
  <div x-show="modalAlta" x-cloak class="fixed inset-0 z-[350] bg-slate-900/50 flex items-center justify-center p-4" @click.self="modalAlta=false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full p-5">
      <div class="flex items-center justify-between mb-3">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2"><i data-lucide="shield-plus" class="w-4 h-4 text-indigo-500"></i>Alta manual de garantía</p>
        <button type="button" @click="modalAlta=false" class="text-slate-400 hover:text-slate-600"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <form hx-post="router.php?view=gobv_garantias&action=gobv_gar_save" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-2 gap-3 text-[12.5px]">
        <div class="md:col-span-2"><?= gob_label('Obra', true) ?>
          <select name="obra_id" class="<?= gob_input_cls($errors, 'obra_id') ?>">
            <option value="0">— Selecciona obra —</option>
            <?php foreach ($obrasOpc as $oid => $ol): ?><option value="<?= (int)$oid ?>" <?= (int)($old['obra_id'] ?? 0) === (int)$oid ? 'selected' : '' ?>><?= s($ol) ?></option><?php endforeach; ?>
          </select><?= gob_field_error($errors, 'obra_id') ?></div>
        <div><?= gob_label('Tipo', true) ?>
          <select name="tipo" id="go-gar-tipo" class="<?= gob_input_cls($errors, 'tipo') ?>">
            <?php foreach (gobv_tipos_garantia() as $k => $v): ?><option value="<?= $k ?>" data-meses="<?= (int)($v['meses'] ?? 12) ?>" <?= (string)($old['tipo'] ?? '') === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
          </select><?= gob_field_error($errors, 'tipo') ?></div>
        <div><?= gob_label('Fecha de inicio', true) ?>
          <input type="date" name="fecha_inicio" value="<?= s((string)($old['fecha_inicio'] ?? date('Y-m-d'))) ?>" class="<?= gob_input_cls($errors, 'fecha_inicio') ?>"><?= gob_field_error($errors, 'fecha_inicio') ?></div>
        <div><?= gob_label('Duración (meses)') ?>
          <input type="number" min="1" name="duracion_meses" id="go-gar-meses" value="<?= s((string)($old['duracion_meses'] ?? '12')) ?>" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12.5px]">
          <p class="text-[10.5px] text-secondary mt-1">Por defecto, los meses LOE del tipo elegido.</p></div>
        <div class="md:col-span-2 flex justify-end gap-2 mt-1">
          <button type="button" @click="modalAlta=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700"><i data-lucide="save" class="w-3.5 h-3.5"></i>Guardar garantía</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script data-fragment-script="gobv-guide-steps-garantias">
window.gobvGuideSteps = window.gobvGuideSteps || {};
window.gobvGuideSteps.garantias = [
  { sel: null, title: 'Garantías de obra', text: 'Registro de las garantías LOE (Ley de Ordenación de la Edificación) de cada obra entregada: acabados (1 año), instalaciones (3 años) y estructural (10 años). Alimentan la cobertura «en garantía» que se muestra en las incidencias de Postventa.' },
  { sel: '#gobv-guide-kpis-gar', title: 'Indicadores rápidos (KPIs)', text: 'Garantías activas, las que vencen en los próximos 60 días, las ya vencidas, y las obras entregadas que aún no tienen ninguna garantía activada. Haz clic para filtrar la tabla por ese criterio.' },
  { sel: '#gobv-guide-singar', title: 'Activar garantías de obra entregada', text: 'Aparece cuando hay obras marcadas como «entregadas» sin garantías dadas de alta. Un clic crea automáticamente las 3 garantías LOE (acabados, instalaciones, estructural) contando desde la fecha de fin real de la obra.' },
  { sel: '#gobv-guide-filtros-gar', title: 'Buscador y filtros', text: 'Busca por obra o cliente, y combina con tipo de garantía, estado (activa/vencida) o la casilla «Vencen en ≤60 días».' },
  { sel: '#gobv-guide-tabla-gar', title: 'Listado de garantías', text: 'Cada fila muestra la duración en meses y una cuenta atrás hasta la fecha de fin. El estado se recalcula solo: pasa a «vencida» en cuanto se supera la fecha de fin, aunque no la hayas tocado manualmente.' },
  { sel: '#gobv-guide-alta-gar', title: 'Alta manual', text: 'Da de alta una garantía suelta para una obra, eligiendo tipo, fecha de inicio y duración en meses (por defecto, la duración legal del tipo elegido, editable si el contrato pacta otra cosa).' },
  { sel: '#gobv-guide-export-gar', title: 'Exportar', text: 'Descarga el listado de garantías, con los filtros aplicados, en Excel o PDF.' }
];
</script>
<?= gobv_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="go-garantias">
(function () {
  if (window.__goGarantiasInit) return; window.__goGarantiasInit = true;
  window.goGarDelete = function (id, etiqueta) {
    gobConfirm('Se eliminará la garantía <strong>' + etiqueta + '</strong>. Esta acción no se puede deshacer.', function () {
      gobPost('router.php?view=gobv_garantias&action=gobv_gar_delete', { id: id }, function (j) {
        if (j && j.ok !== false) gobReload('#go-garantias-region');
      });
    }, { title: '¿Eliminar garantía?' });
  };
  // Duración por defecto = meses LOE del tipo elegido (delegación: sobrevive a HTMX)
  document.addEventListener('change', function (e) {
    if (e.target && e.target.id === 'go-gar-tipo') {
      var opt = e.target.options[e.target.selectedIndex];
      var meses = opt ? opt.getAttribute('data-meses') : null;
      var inp = document.getElementById('go-gar-meses');
      if (meses && inp) inp.value = meses;
    }
  });
})();
</script>
