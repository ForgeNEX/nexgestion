<?php
/**
 * CORECONS · D5 RRHH — PARTES diarios de obra.
 * Parte diario del trabajador (obra, fecha, tareas, horas, materiales,
 * observaciones) con estado pendiente/validado. "Sincronizar app de campo"
 * (parte_sync) es idempotente por sync_uid: recibir el mismo uid dos veces NO
 * duplica. Validar (parte_validar) genera el fichaje y su coste de mano de obra
 * si no existía. Filtros en vivo, orden, paginación y export.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
go_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$puedeEditar = go_puede_ver('obras_partes', 'editar');
$puedeEliminar = go_puede_ver('obras_partes', 'eliminar');
$puedeExportar = go_puede_ver('obras_partes', 'exportar');

$urlFn = fn(array $over = [], array $remove = []) => go_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$trabOpts = $pdo->query("SELECT id, nombre FROM go_trabajadores ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
$obraOpts = go_obras_options(false);

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$trab = (int)($_GET['trab'] ?? 0);
if ($trab > 0) { $where .= ' AND p.trabajador_id = ?'; $params[] = $trab; $chips[] = ['k' => 'trab', 'label' => 'Trabajador: ' . ($trabOpts[$trab] ?? ('#' . $trab))]; }
$obra = (int)($_GET['obra'] ?? 0);
if ($obra > 0) { $where .= ' AND p.obra_id = ?'; $params[] = $obra; $chips[] = ['k' => 'obra', 'label' => 'Obra: ' . ($obraOpts[$obra] ?? ('#' . $obra))]; }
$est = (string)($_GET['est'] ?? '');
if (isset(go_estados_parte()[$est])) { $where .= ' AND p.estado = ?'; $params[] = $est; $chips[] = ['k' => 'est', 'label' => 'Estado: ' . go_estados_parte()[$est]['label']]; }

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = go_sort('fecha', 'desc');
$sortMap = ['fecha' => 'p.fecha', 'trabajador' => 't.nombre', 'obra' => 'o.numero', 'horas' => 'p.horas', 'estado' => 'p.estado'];
$orderBy = ($sortMap[$sortCol] ?? 'p.fecha') . ' ' . $sortDir;
$perPage = go_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM go_partes p LEFT JOIN go_trabajadores t ON t.id=p.trabajador_id LEFT JOIN go_obras o ON o.id=p.obra_id WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = go_paginate($total, $perPage);
$st = $pdo->prepare("SELECT p.*, t.nombre AS trab_nombre, o.numero AS obra_num, o.nombre AS obra_nombre
                       FROM go_partes p
                       LEFT JOIN go_trabajadores t ON t.id = p.trabajador_id
                       LEFT JOIN go_obras o ON o.id = p.obra_id
                      WHERE $where ORDER BY $orderBy, p.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kPend = (int)$pdo->query("SELECT COUNT(*) FROM go_partes WHERE estado='pendiente'")->fetchColumn();
$kVal  = (int)$pdo->query("SELECT COUNT(*) FROM go_partes WHERE estado='validado'")->fetchColumn();
$kHoras = (float)$pdo->query("SELECT COALESCE(SUM(horas),0) FROM go_partes WHERE " . go_sql_month_expr($pdo, 'fecha') . "=" . go_sql_month_expr($pdo, go_sql_now($pdo)) . "")->fetchColumn();

ob_start(); ?>
<div id="go-partes-region" data-url="<?= s($urlFn()) ?>">
  <?= go_kpis([
      ['label' => 'Pendientes de validar', 'value' => $kPend, 'color' => 'amber',   'icon' => 'clipboard-list', 'url' => $urlFn(['est' => 'pendiente', 'p' => 1], ['trab', 'obra'])],
      ['label' => 'Validados',             'value' => $kVal,  'color' => 'emerald', 'icon' => 'clipboard-check', 'url' => $urlFn(['est' => 'validado', 'p' => 1], ['trab', 'obra'])],
      ['label' => 'Horas parte (este mes)', 'value' => number_format($kHoras, 1, ',', '.') . ' h', 'color' => 'blue', 'icon' => 'timer'],
  ], '#go-partes-region', 'outerHTML') ?>

  <?= go_chips($chips, $urlFn, '#go-partes-region', 'router.php?view=obras_partes') ?>

  <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-tertiary border-b border-secondary/15"><tr>
        <?= go_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#go-partes-region') ?>
        <?= go_th('trabajador', 'Trabajador', $sortCol, $sortDir, $urlFn, '#go-partes-region') ?>
        <?= go_th('obra', 'Obra', $sortCol, $sortDir, $urlFn, '#go-partes-region') ?>
        <?= go_th_plain('Tareas') ?>
        <?= go_th('horas', 'Horas', $sortCol, $sortDir, $urlFn, '#go-partes-region') ?>
        <?= go_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#go-partes-region') ?>
        <?= go_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo go_empty(7, 'No hay partes que coincidan con los filtros.', 'clipboard-list'); ?>
        <?php foreach ($rows as $r):
            $editData = array_intersect_key($r, array_flip(['id', 'trabajador_id', 'obra_id', 'fecha', 'horas', 'tareas', 'materiales', 'observaciones']));
            $json = s(json_encode($editData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)); ?>
        <tr class="border-b border-secondary/10 hover:bg-neutral/20">
          <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= s(go_date_es($r['fecha'])) ?><?php if (!empty($r['sync_uid'])): ?><span class="block text-[10px] text-secondary" title="Sincronizado desde la app de campo"><i data-lucide="smartphone" aria-hidden="true" class="w-3 h-3 inline"></i> app</span><?php endif; ?></td>
          <td class="px-3 py-2"><span class="inline-flex items-center gap-2"><?= go_avatar((string)($r['trab_nombre'] ?? '?'), 'w-6 h-6') ?><span class="font-medium"><?= s((string)($r['trab_nombre'] ?? '—')) ?></span></span></td>
          <td class="px-3 py-2"><span data-ds-accent="primary" data-ds-accent-role="text" class="font-semibold"><?= s((string)($r['obra_num'] ?? ('#' . $r['obra_id']))) ?></span></td>
          <td class="px-3 py-2 text-[12px] text-primary truncate max-w-[260px]"><?= s((string)($r['tareas'] ?: '—')) ?><?php if (!empty($r['materiales'])): ?><span class="block text-[11px] text-secondary truncate"><i data-lucide="package" class="w-3 h-3 inline"></i> <?= s((string)$r['materiales']) ?></span><?php endif; ?></td>
          <td class="px-3 py-2 font-semibold tabular-nums"><?= number_format((float)$r['horas'], 2, ',', '.') ?> h</td>
          <td class="px-3 py-2"><?= go_badge(go_estados_parte(), $r['estado']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($r['estado'] === 'pendiente'): ?>
            <?php if ($puedeEditar): ?><button type="button" onclick="goParteValidar(<?= (int)$r['id'] ?>)" aria-label="Validar parte del <?= s(go_date_es($r['fecha'])) ?>" title="Validar (genera fichaje y coste)" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="check-check" aria-hidden="true" class="w-3.5 h-3.5" data-ds-accent="success" data-ds-accent-role="text"></i></button>
            <button type="button" onclick='goParteEdit(<?= $json ?>)' aria-label="Editar parte del <?= s(go_date_es($r['fecha'])) ?>" title="Editar" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="pencil" aria-hidden="true" class="w-3.5 h-3.5"></i></button><?php endif; ?>
            <?php else: ?>
            <span data-ds-accent="success" data-ds-accent-role="text" class="inline-flex items-center gap-1 text-[11px]" title="Validado el <?= s(go_datetime_es($r['validado_at'])) ?>"><i data-lucide="badge-check" aria-hidden="true" class="w-3.5 h-3.5"></i></span>
            <?php endif; ?>
            <?php if ($puedeEliminar): ?><button type="button" onclick="goParteDelete(<?= (int)$r['id'] ?>)" aria-label="Eliminar parte del <?= s(go_date_es($r['fecha'])) ?>" title="Eliminar" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="trash-2" aria-hidden="true" class="w-3.5 h-3.5" data-ds-accent="danger" data-ds-accent-role="text"></i></button><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= go_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-partes-region', 'partes') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="crm_gestion_obras" x-data>
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?php
  $pageActions = $puedeExportar ? go_export_menu('router.php?view=obras_partes&action=parte_export', ['trab' => $trab, 'obra' => $obra, 'est' => $est]) : '';
  if ($puedeEditar) {
      $pageActions .= '<button type="button" onclick="goParteSync()" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="refresh-cw" aria-hidden="true" class="w-3.5 h-3.5"></i>Sincronizar app de campo</button>';
      $pageActions .= '<button type="button" onclick="goParteNew()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" aria-hidden="true" class="w-3.5 h-3.5"></i>Nuevo parte</button>';
  }
  ?>
  <?= go_page_header('clipboard-list', 'Partes diarios', 'Partes de trabajo del tajo; validar genera el fichaje y el coste de mano de obra', $pageActions) ?>

  <form hx-get="router.php?view=obras_partes" hx-target="#go-partes-region" hx-swap="outerHTML"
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
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (go_estados_parte() as $kk => $v): ?><option value="<?= s($kk) ?>" <?= $est === $kk ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición de parte -->
  <?php if ($puedeEditar): ?>
  <div id="go-parte-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="go-parte-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="go-parte-form" class="core-pines-modal__form" onsubmit="return goParteSubmit(event)">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header">
          <div><h3 id="go-parte-modal-title" class="core-pines-modal__title">Nuevo parte</h3><p class="mt-1 text-sm text-secondary">Trabajo diario, horas y materiales de la obra.</p></div>
          <button type="button" data-core-pines-modal-close="1" onclick="goParteClose()" aria-label="Cerrar" class="core-pines-modal__close"><i data-lucide="x" aria-hidden="true" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= go_label('Trabajador', true) ?><select name="trabajador_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="">— Selecciona —</option><?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>"><?= s($tn) ?></option><?php endforeach; ?></select><p data-err="trabajador_id" data-ds-accent="danger" data-ds-accent-role="text" role="alert" aria-live="polite" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Obra', true) ?><select name="obra_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="">— Selecciona —</option><?php foreach ($obraOpts as $oid => $on): ?><option value="<?= (int)$oid ?>"><?= s($on) ?></option><?php endforeach; ?></select><p data-err="obra_id" data-ds-accent="danger" data-ds-accent-role="text" role="alert" aria-live="polite" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Fecha', true) ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fecha" data-ds-accent="danger" data-ds-accent-role="text" role="alert" aria-live="polite" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Horas', true) ?><input name="horas" inputmode="decimal" placeholder="8,00" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="horas" data-ds-accent="danger" data-ds-accent-role="text" role="alert" aria-live="polite" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= go_label('Tareas realizadas') ?><textarea name="tareas" rows="2" class="<?= s(ui_field_classes('textarea', 'sm')) ?>"></textarea></div>
          <div class="md:col-span-2"><?= go_label('Materiales usados') ?><input name="materiales" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div class="md:col-span-2"><?= go_label('Observaciones') ?><input name="observaciones" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" onclick="goParteClose()" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar parte</button>
        </footer>
      </form>
    </section></div>
  </div>
  <?php endif; ?>
</div>
<?= go_shared_js() ?>
<script data-fragment-script="go-partes">
(function () {
  if (window.__goPartesInit) return; window.__goPartesInit = true;
  var URL = 'router.php?view=obras_partes';
  function modal() { return document.getElementById('go-parte-modal'); }
  function form()  { return document.getElementById('go-parte-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  window.goParteClose = function () { if (window.CorePines) window.CorePines.closeModal(modal()); };
  window.goParteNew = function () {
    var f = form(); f.reset(); clearErrs(); f.querySelector('[name=id]').value = '';
    document.getElementById('go-parte-modal-title').textContent = 'Nuevo parte';
    window.CorePines.openModal(modal(), { initialFocus: '[name="trabajador_id"]' }); if (window.lucide) lucide.createIcons();
  };
  window.goParteEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id','trabajador_id','obra_id','fecha','horas','tareas','materiales','observaciones'].forEach(function (kk) { if (f.elements[kk] && d[kk] != null) f.elements[kk].value = d[kk]; });
    document.getElementById('go-parte-modal-title').textContent = 'Editar parte';
    window.CorePines.openModal(modal(), { initialFocus: '[name="trabajador_id"]' }); if (window.lucide) lucide.createIcons();
  };
  window.goParteSubmit = function (e) {
    e.preventDefault(); clearErrs();
    goPost(URL + '&action=parte_save', new FormData(form()), function (j) {
      if (j && j.ok) { goParteClose(); goReload('#go-partes-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (kk) { var p = form().querySelector('[data-err="' + kk + '"]'); if (p) { p.textContent = j.errors[kk]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.goParteValidar = function (id) {
    goConfirm('Validar el parte generará su fichaje y el coste de mano de obra en la obra.', function () {
      goPost(URL + '&action=parte_validar', { id: id }, function (j) { if (j && j.ok !== false) goReload('#go-partes-region'); });
    }, { title: '¿Validar parte?', danger: false, okLabel: 'Sí, validar' });
  };
  window.goParteDelete = function (id) {
    goConfirm('Se eliminará el parte (y su fichaje/coste si estaba validado).', function () {
      goPost(URL + '&action=parte_delete', { id: id }, function (j) { if (j && j.ok !== false) goReload('#go-partes-region'); });
    }, { title: '¿Eliminar parte?' });
  };
  // Simula la app de campo: envía dos veces el MISMO sync_uid para demostrar
  // que parte_sync es idempotente (el segundo envío no duplica).
  window.goParteSync = function () {
    var uid = 'field-' + Date.now() + '-' + Math.floor(Math.random() * 1e6);
    var payload = { sync_uid: uid, fecha: new Date().toISOString().slice(0, 10),
      horas: 8, tareas: 'Parte sincronizado desde la app de campo', materiales: '', observaciones: 'Envío de prueba' };
    goPost(URL + '&action=parte_sync', payload, function (j1) {
      // Reenvío idéntico: debe ser ignorado/actualizado, nunca duplicado
      goPost(URL + '&action=parte_sync', payload, function (j2) {
        goToast('Sincronización idempotente: ' + ((j2 && j2.action) || 'ok') + ' (sync_uid ya existente no duplica).', 'success');
        goReload('#go-partes-region');
      });
    });
  };
})();
</script>
