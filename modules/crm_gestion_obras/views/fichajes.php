<?php
/**
 * CORECONS · D5 RRHH — FICHAJES de horas.
 * Registro de horas por trabajador y obra/partida con tipo normal/extra. Al
 * guardar (fich_save) el fichaje imputa mano de obra al libro de costes de la
 * obra (go_coste_add: horas × coste/hora del trabajador). Listado con filtros
 * en vivo (trabajador / obra / fecha), KPIs, orden, paginación y export.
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

$trabOpts = $pdo->query("SELECT id, nombre FROM go_trabajadores ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
$obraOpts = go_obras_options(false);

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$trab = (int)($_GET['trab'] ?? 0);
if ($trab > 0) { $where .= ' AND f.trabajador_id = ?'; $params[] = $trab; $chips[] = ['k' => 'trab', 'label' => 'Trabajador: ' . ($trabOpts[$trab] ?? ('#' . $trab))]; }
$obra = (int)($_GET['obra'] ?? 0);
if ($obra > 0) { $where .= ' AND f.obra_id = ?'; $params[] = $obra; $chips[] = ['k' => 'obra', 'label' => 'Obra: ' . ($obraOpts[$obra] ?? ('#' . $obra))]; }
$tipo = (string)($_GET['tipo'] ?? '');
if (isset(go_tipos_fichaje()[$tipo])) { $where .= ' AND f.tipo = ?'; $params[] = $tipo; $chips[] = ['k' => 'tipo', 'label' => 'Tipo: ' . go_tipos_fichaje()[$tipo]['label']]; }
$desde = (string)($_GET['desde'] ?? '');
if ($desde !== '') { $where .= ' AND date(f.fecha) >= date(?)'; $params[] = $desde; $chips[] = ['k' => 'desde', 'label' => 'Desde: ' . go_date_es($desde)]; }
$hasta = (string)($_GET['hasta'] ?? '');
if ($hasta !== '') { $where .= ' AND date(f.fecha) <= date(?)'; $params[] = $hasta; $chips[] = ['k' => 'hasta', 'label' => 'Hasta: ' . go_date_es($hasta)]; }

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = go_sort('fecha', 'desc');
$sortMap = ['fecha' => 'f.fecha', 'trabajador' => 't.nombre', 'obra' => 'o.numero', 'horas' => 'f.horas', 'tipo' => 'f.tipo'];
$orderBy = ($sortMap[$sortCol] ?? 'f.fecha') . ' ' . $sortDir;
$perPage = go_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM go_fichajes f LEFT JOIN go_trabajadores t ON t.id=f.trabajador_id LEFT JOIN go_obras o ON o.id=f.obra_id WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = go_paginate($total, $perPage);
$st = $pdo->prepare("SELECT f.*, t.nombre AS trab_nombre, t.coste_hora, o.numero AS obra_num, o.nombre AS obra_nombre
                       FROM go_fichajes f
                       LEFT JOIN go_trabajadores t ON t.id = f.trabajador_id
                       LEFT JOIN go_obras o ON o.id = f.obra_id
                      WHERE $where ORDER BY $orderBy, f.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs (sobre el filtro actual) ────────────────────────────────────────────
$stK = $pdo->prepare("SELECT COALESCE(SUM(f.horas),0) AS h, COALESCE(SUM(CASE WHEN f.tipo='extra' THEN f.horas ELSE 0 END),0) AS he,
                             COALESCE(SUM(f.horas * COALESCE(t.coste_hora,0)),0) AS coste
                        FROM go_fichajes f LEFT JOIN go_trabajadores t ON t.id=f.trabajador_id LEFT JOIN go_obras o ON o.id=f.obra_id WHERE $where");
$stK->execute($params);
$k = $stK->fetch();

ob_start(); ?>
<div id="go-fich-region" data-url="<?= s($urlFn()) ?>">
  <?= go_kpis([
      ['label' => 'Fichajes (filtro)', 'value' => $total, 'color' => 'indigo', 'icon' => 'clock'],
      ['label' => 'Horas totales',     'value' => number_format((float)$k['h'], 1, ',', '.') . ' h', 'color' => 'blue', 'icon' => 'timer'],
      ['label' => 'Horas extra',       'value' => number_format((float)$k['he'], 1, ',', '.') . ' h', 'color' => 'orange', 'icon' => 'zap'],
      ['label' => 'Coste mano de obra', 'value' => go_money((float)$k['coste']), 'color' => 'emerald', 'icon' => 'euro'],
  ], '#go-fich-region', 'outerHTML') ?>

  <?= go_chips($chips, $urlFn, '#go-fich-region', 'router.php?view=obras_fichajes') ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= go_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#go-fich-region') ?>
        <?= go_th('trabajador', 'Trabajador', $sortCol, $sortDir, $urlFn, '#go-fich-region') ?>
        <?= go_th('obra', 'Obra', $sortCol, $sortDir, $urlFn, '#go-fich-region') ?>
        <?= go_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#go-fich-region') ?>
        <?= go_th('horas', 'Horas', $sortCol, $sortDir, $urlFn, '#go-fich-region') ?>
        <?= go_th_plain('Coste imputado', 'right') ?>
        <?= go_th_plain('Origen') ?>
        <?= go_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo go_empty(8, 'No hay fichajes que coincidan con los filtros.', 'clock'); ?>
        <?php foreach ($rows as $r):
            $coste = round((float)$r['horas'] * (float)($r['coste_hora'] ?? 0), 2);
            $json  = s(json_encode($r, JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= s(go_date_es($r['fecha'])) ?></td>
          <td class="px-3 py-2"><span class="inline-flex items-center gap-2"><?= go_avatar((string)($r['trab_nombre'] ?? '?'), 'w-6 h-6') ?><span class="font-medium"><?= s((string)($r['trab_nombre'] ?? '—')) ?></span></span></td>
          <td class="px-3 py-2"><span class="font-semibold text-indigo-700"><?= s((string)($r['obra_num'] ?? ('#' . $r['obra_id']))) ?></span><div class="text-[11px] text-secondary truncate max-w-[180px]"><?= s((string)($r['obra_nombre'] ?? '')) ?></div></td>
          <td class="px-3 py-2"><?= go_badge(go_tipos_fichaje(), $r['tipo']) ?></td>
          <td class="px-3 py-2 font-semibold tabular-nums"><?= number_format((float)$r['horas'], 2, ',', '.') ?> h</td>
          <td class="px-3 py-2 text-right tabular-nums"><?= go_money($coste) ?></td>
          <td class="px-3 py-2"><?php if ($r['origen'] === 'parte'): ?><span class="inline-flex items-center gap-1 text-[11px] text-indigo-600" title="Generado al validar un parte"><i data-lucide="clipboard-check" class="w-3.5 h-3.5"></i>Parte</span><?php else: ?><span class="text-secondary text-[11px]">Manual</span><?php endif; ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" onclick='goFichEdit(<?= $json ?>)' title="Editar" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick="goFichDelete(<?= (int)$r['id'] ?>)" title="Eliminar" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= go_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-fich-region', 'fichajes') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="crm_gestion_obras" x-data>
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_page_header('clock', 'Fichajes de horas', 'Horas por trabajador y obra; cada fichaje imputa mano de obra al coste real de la obra',
        go_export_menu('router.php?view=obras_fichajes&action=fich_export', ['trab' => $trab, 'obra' => $obra, 'tipo' => $tipo, 'desde' => $desde, 'hasta' => $hasta])
        . '<button type="button" onclick="goFichNew()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold transition-colors bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nuevo fichaje</button>') ?>

  <form hx-get="router.php?view=obras_fichajes" hx-target="#go-fich-region" hx-swap="outerHTML"
        hx-trigger="submit, change" class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <select name="trab" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todos los trabajadores</option>
      <?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>" <?= $trab === (int)$tid ? 'selected' : '' ?>><?= s($tn) ?></option><?php endforeach; ?>
    </select>
    <select name="obra" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todas las obras</option>
      <?php foreach ($obraOpts as $oid => $on): ?><option value="<?= (int)$oid ?>" <?= $obra === (int)$oid ? 'selected' : '' ?>><?= s($on) ?></option><?php endforeach; ?>
    </select>
    <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los tipos</option>
      <?php foreach (go_tipos_fichaje() as $kk => $v): ?><option value="<?= s($kk) ?>" <?= $tipo === $kk ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> flex items-center gap-1">Desde <input type="date" name="desde" value="<?= s($desde) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>"></label>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> flex items-center gap-1">Hasta <input type="date" name="hasta" value="<?= s($hasta) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>"></label>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición de fichaje -->
  <div id="go-fich-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full my-8">
      <form id="go-fich-form" class="p-5" onsubmit="return goFichSubmit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="go-fich-modal-title" class="text-[15px] font-bold text-slate-900">Nuevo fichaje</h3>
          <button type="button" onclick="goFichClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= go_label('Trabajador', true) ?><select name="trabajador_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Selecciona —</option><?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>"><?= s($tn) ?></option><?php endforeach; ?></select><p data-err="trabajador_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= go_label('Obra', true) ?><select name="obra_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Selecciona —</option><?php foreach ($obraOpts as $oid => $on): ?><option value="<?= (int)$oid ?>"><?= s($on) ?></option><?php endforeach; ?></select><p data-err="obra_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= go_label('Fecha', true) ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="fecha" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= go_label('Horas', true) ?><input name="horas" inputmode="decimal" placeholder="8,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="horas" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= go_label('Tipo') ?><select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (go_tipos_fichaje() as $kk => $v): ?><option value="<?= s($kk) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= go_label('Partida (id opcional)') ?><input name="partida_id" inputmode="numeric" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        </div>
        <p class="text-[11px] text-slate-400 mt-3 flex items-center gap-1"><i data-lucide="calculator" class="w-3 h-3"></i>Al guardar se imputa mano de obra a la obra: horas × coste/hora del trabajador.</p>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="goFichClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar fichaje</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?= go_shared_js() ?>
<script data-fragment-script="go-fich">
(function () {
  if (window.__goFichInit) return; window.__goFichInit = true;
  var URL = 'router.php?view=obras_fichajes';
  function modal() { return document.getElementById('go-fich-modal'); }
  function form()  { return document.getElementById('go-fich-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  window.goFichClose = function () { modal().classList.add('hidden'); };
  window.goFichNew = function () {
    var f = form(); f.reset(); clearErrs(); f.querySelector('[name=id]').value = '';
    document.getElementById('go-fich-modal-title').textContent = 'Nuevo fichaje';
    modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.goFichEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id','trabajador_id','obra_id','fecha','horas','tipo','partida_id'].forEach(function (kk) { if (f.elements[kk] && d[kk] != null) f.elements[kk].value = d[kk]; });
    document.getElementById('go-fich-modal-title').textContent = 'Editar fichaje';
    modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.goFichSubmit = function (e) {
    e.preventDefault(); clearErrs();
    goPost(URL + '&action=fich_save', new FormData(form()), function (j) {
      if (j && j.ok) { goFichClose(); goReload('#go-fich-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (kk) { var p = form().querySelector('[data-err="' + kk + '"]'); if (p) { p.textContent = j.errors[kk]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.goFichDelete = function (id) {
    goConfirm('Se eliminará el fichaje y su coste imputado a la obra.', function () {
      goPost(URL + '&action=fich_delete', { id: id }, function (j) { if (j && j.ok !== false) goReload('#go-fich-region'); });
    }, { title: '¿Eliminar fichaje?' });
  };
})();
</script>
