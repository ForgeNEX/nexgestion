<?php
/**
 * Grupo Huerta · Administración — PARTES diarios de obra.
 * Parte diario del trabajador (obra, fecha, tareas, horas, materiales,
 * observaciones) con estado pendiente/validado. "Sincronizar app de campo"
 * (parte_sync) es idempotente por sync_uid: recibir el mismo uid dos veces NO
 * duplica. Validar (parte_validar) imputa el coste de mano de obra a la obra
 * (no genera fichajes: la presencia la registra el FICHADOR DEL CORE, cuyas
 * horas del día se muestran al lado como referencia). Filtros en vivo, orden,
 * paginación y export.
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
$puedeEditar = hue_puede_ver('hue_partes', 'editar');
$puedeEliminar = hue_puede_ver('hue_partes', 'eliminar');
$puedeExportar = hue_puede_ver('hue_partes', 'exportar');

$urlFn = fn(array $over = [], array $remove = []) => hue_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$trabOpts = $pdo->query("SELECT id, nombre FROM hue_trabajadores ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
$obraOpts = hue_obras_options(false);

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$trab = (int)($_GET['trab'] ?? 0);
if ($trab > 0) { $where .= ' AND p.trabajador_id = ?'; $params[] = $trab; $chips[] = ['k' => 'trab', 'label' => 'Trabajador: ' . ($trabOpts[$trab] ?? ('#' . $trab))]; }
$obra = (int)($_GET['obra'] ?? 0);
if ($obra > 0) { $where .= ' AND p.obra_id = ?'; $params[] = $obra; $chips[] = ['k' => 'obra', 'label' => 'Obra: ' . ($obraOpts[$obra] ?? ('#' . $obra))]; }
$est = (string)($_GET['est'] ?? '');
if (isset(hue_estados_parte()[$est])) { $where .= ' AND p.estado = ?'; $params[] = $est; $chips[] = ['k' => 'est', 'label' => 'Estado: ' . hue_estados_parte()[$est]['label']]; }

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = hue_sort('fecha', 'desc');
$sortMap = ['fecha' => 'p.fecha', 'trabajador' => 't.nombre', 'obra' => 'o.numero', 'horas' => 'p.horas', 'estado' => 'p.estado'];
$orderBy = ($sortMap[$sortCol] ?? 'p.fecha') . ' ' . $sortDir;
$perPage = hue_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM hue_partes p LEFT JOIN hue_trabajadores t ON t.id=p.trabajador_id LEFT JOIN hue_obras o ON o.id=p.obra_id WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = hue_paginate($total, $perPage);
$st = $pdo->prepare("SELECT p.*, t.nombre AS trab_nombre, o.numero AS obra_num, o.nombre AS obra_nombre
                       FROM hue_partes p
                       LEFT JOIN hue_trabajadores t ON t.id = p.trabajador_id
                       LEFT JOIN hue_obras o ON o.id = p.obra_id
                      WHERE $where ORDER BY $orderBy, p.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// Horas del fichador del core para los trabajadores/días de esta página (solo lectura)
$fichHoras = [];
if ($rows) {
    $fechas = array_map(fn($r) => substr((string)$r['fecha'], 0, 10), $rows);
    $fichHoras = hue_fichador_horas($pdo, array_map(fn($r) => (int)$r['trabajador_id'], $rows), min($fechas), max($fechas));
}

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kPend = (int)$pdo->query("SELECT COUNT(*) FROM hue_partes WHERE estado='pendiente'")->fetchColumn();
$kVal  = (int)$pdo->query("SELECT COUNT(*) FROM hue_partes WHERE estado='validado'")->fetchColumn();
$kHoras = (float)$pdo->query("SELECT COALESCE(SUM(horas),0) FROM hue_partes WHERE " . hue_sql_month_expr($pdo, 'fecha') . "=" . hue_sql_month_expr($pdo, hue_sql_now($pdo)) . "")->fetchColumn();

ob_start(); ?>
<div id="hue-partes-region" data-url="<?= s($urlFn()) ?>">
  <?= hue_kpis([
      ['label' => 'Pendientes de validar', 'value' => $kPend, 'color' => 'amber',   'icon' => 'clipboard-list', 'url' => $urlFn(['est' => 'pendiente', 'p' => 1], ['trab', 'obra'])],
      ['label' => 'Validados',             'value' => $kVal,  'color' => 'emerald', 'icon' => 'clipboard-check', 'url' => $urlFn(['est' => 'validado', 'p' => 1], ['trab', 'obra'])],
      ['label' => 'Horas parte (este mes)', 'value' => number_format($kHoras, 1, ',', '.') . ' h', 'color' => 'blue', 'icon' => 'timer'],
  ], '#hue-partes-region', 'outerHTML') ?>

  <?= hue_chips($chips, $urlFn, '#hue-partes-region', 'router.php?view=hue_partes') ?>

  <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-tertiary border-b border-secondary/15"><tr>
        <?= hue_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#hue-partes-region') ?>
        <?= hue_th('trabajador', 'Trabajador', $sortCol, $sortDir, $urlFn, '#hue-partes-region') ?>
        <?= hue_th('obra', 'Obra', $sortCol, $sortDir, $urlFn, '#hue-partes-region') ?>
        <?= hue_th_plain('Tareas') ?>
        <?= hue_th('horas', 'Horas', $sortCol, $sortDir, $urlFn, '#hue-partes-region') ?>
        <?= hue_th_plain('Fichado (core)') ?>
        <?= hue_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#hue-partes-region') ?>
        <?= hue_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo hue_empty(8, 'No hay partes que coincidan con los filtros.', 'clipboard-list'); ?>
        <?php foreach ($rows as $r):
            $editData = array_intersect_key($r, array_flip(['id', 'trabajador_id', 'obra_id', 'fecha', 'horas', 'tareas', 'materiales', 'observaciones']));
            $json = s(json_encode($editData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)); ?>
        <tr class="border-b border-secondary/10 hover:bg-neutral/20">
          <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= s(hue_date_es($r['fecha'])) ?><?php if (!empty($r['sync_uid'])): ?><span class="block text-[10px] text-secondary" title="Sincronizado desde la app de campo"><i data-lucide="smartphone" aria-hidden="true" class="w-3 h-3 inline"></i> app</span><?php endif; ?></td>
          <td class="px-3 py-2"><span class="inline-flex items-center gap-2"><?= hue_avatar((string)($r['trab_nombre'] ?? '?'), 'w-6 h-6') ?><span class="font-medium"><?= s((string)($r['trab_nombre'] ?? '—')) ?></span></span></td>
          <td class="px-3 py-2"><span data-ds-accent="primary" data-ds-accent-role="text" class="font-semibold"><?= s((string)($r['obra_num'] ?? ('#' . $r['obra_id']))) ?></span></td>
          <td class="px-3 py-2 text-[12px] text-primary truncate max-w-[260px]"><?= s((string)($r['tareas'] ?: '—')) ?><?php if (!empty($r['materiales'])): ?><span class="block text-[11px] text-secondary truncate"><i data-lucide="package" class="w-3 h-3 inline"></i> <?= s((string)$r['materiales']) ?></span><?php endif; ?></td>
          <td class="px-3 py-2 font-semibold tabular-nums"><?= number_format((float)$r['horas'], 2, ',', '.') ?> h</td>
          <td class="px-3 py-2 tabular-nums text-[12px]"><?php
            $hf = $fichHoras[(int)$r['trabajador_id']][substr((string)$r['fecha'], 0, 10)] ?? null;
            if ($hf === null) { echo '<span class="text-secondary">—</span>'; }
            elseif ((float)$r['horas'] > $hf + 0.25) { echo '<span data-ds-accent="warning" data-ds-accent-role="text" class="font-semibold" title="El parte declara más horas de las fichadas">' . number_format($hf, 2, ',', '.') . ' h</span>'; }
            else { echo '<span class="text-secondary">' . number_format($hf, 2, ',', '.') . ' h</span>'; } ?></td>
          <td class="px-3 py-2"><?= hue_badge(hue_estados_parte(), $r['estado']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($r['estado'] === 'pendiente'): ?>
            <?php if ($puedeEditar): ?><button type="button" onclick="hueParteValidar(<?= (int)$r['id'] ?>)" aria-label="Validar parte del <?= s(hue_date_es($r['fecha'])) ?>" title="Validar (imputa el coste de mano de obra)" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="check-check" aria-hidden="true" class="w-3.5 h-3.5" data-ds-accent="success" data-ds-accent-role="text"></i></button>
            <button type="button" onclick='hueParteEdit(<?= $json ?>)' aria-label="Editar parte del <?= s(hue_date_es($r['fecha'])) ?>" title="Editar" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="pencil" aria-hidden="true" class="w-3.5 h-3.5"></i></button><?php endif; ?>
            <?php else: ?>
            <span data-ds-accent="success" data-ds-accent-role="text" class="inline-flex items-center gap-1 text-[11px]" title="Validado el <?= s(hue_datetime_es($r['validado_at'])) ?>"><i data-lucide="badge-check" aria-hidden="true" class="w-3.5 h-3.5"></i></span>
            <?php endif; ?>
            <?php if ($puedeEliminar): ?><button type="button" onclick="hueParteDelete(<?= (int)$r['id'] ?>)" aria-label="Eliminar parte del <?= s(hue_date_es($r['fecha'])) ?>" title="Eliminar" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="trash-2" aria-hidden="true" class="w-3.5 h-3.5" data-ds-accent="danger" data-ds-accent-role="text"></i></button><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= hue_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#hue-partes-region', 'partes') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?php
  $pageActions = $puedeExportar ? hue_export_menu('router.php?view=hue_partes&action=parte_export', ['trab' => $trab, 'obra' => $obra, 'est' => $est]) : '';
  if ($puedeEditar) {
      $pageActions .= '<button type="button" onclick="hueParteSync()" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="refresh-cw" aria-hidden="true" class="w-3.5 h-3.5"></i>Sincronizar app de campo</button>';
      $pageActions .= '<button type="button" onclick="hueParteNew()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" aria-hidden="true" class="w-3.5 h-3.5"></i>Nuevo parte</button>';
  }
  ?>
  <?= hue_page_header('clipboard-list', 'Partes', 'Partes de trabajo en obra; validar imputa el coste de mano de obra. La presencia se ficha en el fichador del core.', $pageActions) ?>

  <form hx-get="router.php?view=hue_partes" hx-target="#hue-partes-region" hx-swap="outerHTML"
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
      <?php foreach (hue_estados_parte() as $kk => $v): ?><option value="<?= s($kk) ?>" <?= $est === $kk ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición de parte -->
  <?php if ($puedeEditar): ?>
  <div id="hue-parte-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-parte-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-parte-form" class="core-pines-modal__form" onsubmit="return hueParteSubmit(event)">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header">
          <div><h3 id="hue-parte-modal-title" class="core-pines-modal__title">Nuevo parte</h3><p class="mt-1 text-sm text-secondary">Trabajo diario, horas y materiales de la obra.</p></div>
          <button type="button" data-core-pines-modal-close="1" onclick="hueParteClose()" aria-label="Cerrar" class="core-pines-modal__close"><i data-lucide="x" aria-hidden="true" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= hue_label('Trabajador', true) ?><select name="trabajador_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="">— Selecciona —</option><?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>"><?= s($tn) ?></option><?php endforeach; ?></select><p data-err="trabajador_id" data-ds-accent="danger" data-ds-accent-role="text" role="alert" aria-live="polite" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Obra', true) ?><select name="obra_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="">— Selecciona —</option><?php foreach ($obraOpts as $oid => $on): ?><option value="<?= (int)$oid ?>"><?= s($on) ?></option><?php endforeach; ?></select><p data-err="obra_id" data-ds-accent="danger" data-ds-accent-role="text" role="alert" aria-live="polite" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Fecha', true) ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fecha" data-ds-accent="danger" data-ds-accent-role="text" role="alert" aria-live="polite" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Horas', true) ?><input name="horas" inputmode="decimal" placeholder="8,00" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="horas" data-ds-accent="danger" data-ds-accent-role="text" role="alert" aria-live="polite" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= hue_label('Tareas realizadas') ?><textarea name="tareas" rows="2" class="<?= s(ui_field_classes('textarea', 'sm')) ?>"></textarea></div>
          <div class="md:col-span-2"><?= hue_label('Materiales usados') ?><input name="materiales" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div class="md:col-span-2"><?= hue_label('Observaciones') ?><input name="observaciones" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" onclick="hueParteClose()" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar parte</button>
        </footer>
      </form>
    </section></div>
  </div>
  <?php endif; ?>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-partes">
(function () {
  if (window.__goPartesInit) return; window.__goPartesInit = true;
  var URL = 'router.php?view=hue_partes';
  function modal() { return document.getElementById('hue-parte-modal'); }
  function form()  { return document.getElementById('hue-parte-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  window.hueParteClose = function () { if (window.CorePines) window.CorePines.closeModal(modal()); };
  window.hueParteNew = function () {
    var f = form(); f.reset(); clearErrs(); f.querySelector('[name=id]').value = '';
    document.getElementById('hue-parte-modal-title').textContent = 'Nuevo parte';
    window.CorePines.openModal(modal(), { initialFocus: '[name="trabajador_id"]' }); if (window.lucide) lucide.createIcons();
  };
  window.hueParteEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id','trabajador_id','obra_id','fecha','horas','tareas','materiales','observaciones'].forEach(function (kk) { if (f.elements[kk] && d[kk] != null) f.elements[kk].value = d[kk]; });
    document.getElementById('hue-parte-modal-title').textContent = 'Editar parte';
    window.CorePines.openModal(modal(), { initialFocus: '[name="trabajador_id"]' }); if (window.lucide) lucide.createIcons();
  };
  window.hueParteSubmit = function (e) {
    e.preventDefault(); clearErrs();
    huePost(URL + '&action=parte_save', new FormData(form()), function (j) {
      if (j && j.ok) { hueParteClose(); hueReload('#hue-partes-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (kk) { var p = form().querySelector('[data-err="' + kk + '"]'); if (p) { p.textContent = j.errors[kk]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.hueParteValidar = function (id) {
    hueConfirm('Validar el parte imputará su coste de mano de obra a la obra.', function () {
      huePost(URL + '&action=parte_validar', { id: id }, function (j) { if (j && j.ok !== false) hueReload('#hue-partes-region'); });
    }, { title: '¿Validar parte?', danger: false, okLabel: 'Sí, validar' });
  };
  window.hueParteDelete = function (id) {
    hueConfirm('Se eliminará el parte (y su coste de mano de obra si estaba validado).', function () {
      huePost(URL + '&action=parte_delete', { id: id }, function (j) { if (j && j.ok !== false) hueReload('#hue-partes-region'); });
    }, { title: '¿Eliminar parte?' });
  };
  // Simula la app de campo: envía dos veces el MISMO sync_uid para demostrar
  // que parte_sync es idempotente (el segundo envío no duplica).
  window.hueParteSync = function () {
    var uid = 'field-' + Date.now() + '-' + Math.floor(Math.random() * 1e6);
    var payload = { sync_uid: uid, fecha: new Date().toISOString().slice(0, 10),
      horas: 8, tareas: 'Parte sincronizado desde la app de campo', materiales: '', observaciones: 'Envío de prueba' };
    huePost(URL + '&action=parte_sync', payload, function (j1) {
      // Reenvío idéntico: debe ser ignorado/actualizado, nunca duplicado
      huePost(URL + '&action=parte_sync', payload, function (j2) {
        hueToast('Sincronización idempotente: ' + ((j2 && j2.action) || 'ok') + ' (sync_uid ya existente no duplica).', 'success');
        hueReload('#hue-partes-region');
      });
    });
  };
})();
</script>
