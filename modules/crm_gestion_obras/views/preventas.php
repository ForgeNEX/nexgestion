<?php
/**
 * CORECONS · D2 CRM Comercial — PREVENTAS y reservas con señal (go_preventas).
 * Listado con búsqueda en vivo (?partial=table sobre #go-pv-region), KPIs,
 * filtros estado/forma de pago con chips, export y modal de alta/edición
 * (preventa_save: cliente + señal > 0). Acciones por fila: confirmar/cancelar
 * (preventa_estado), contrato preliminar PDF con datos de empresa de
 * go_settings (preventa_contrato, target _blank) y eliminar. Si llega
 * ?nuevo=1&opp=N&cliente=N (flujo «ganada» del pipeline) abre el modal
 * prellenado. Recordatorio: pendientes de más de 14 días marcadas en ámbar.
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

// ── Filtros → WHERE + chips ───────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') { $where .= ' AND (c.name LIKE ? OR p.condiciones LIKE ? OR o.nombre LIKE ?)'; for ($i = 0; $i < 3; $i++) $params[] = "%$q%"; $chips[] = ['k' => 'q', 'label' => '“' . $q . '”']; }
$est = (string)($_GET['est'] ?? '');
if (isset(go_estados_preventa()[$est])) { $where .= ' AND p.estado = ?'; $params[] = $est; $chips[] = ['k' => 'est', 'label' => 'Estado: ' . go_estados_preventa()[$est]['label']]; }
$fp = (string)($_GET['fp'] ?? '');
if (isset(go_formas_pago()[$fp])) { $where .= ' AND p.forma_pago = ?'; $params[] = $fp; $chips[] = ['k' => 'fp', 'label' => 'Pago: ' . go_formas_pago()[$fp]['label']]; }

// ── Orden + paginación ────────────────────────────────────────────────────────
[$sortCol, $sortDir] = go_sort('fecha', 'desc');
$sortMap = ['cliente' => 'c.name', 'importe' => 'p.importe_senal', 'estado' => 'p.estado', 'fecha' => 'p.fecha'];
$orderBy = ($sortMap[$sortCol] ?? 'p.fecha') . ' ' . $sortDir;
$perPage = go_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM go_preventas p LEFT JOIN clients c ON c.id=p.client_id LEFT JOIN go_oportunidades o ON o.id=p.oportunidad_id WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = go_paginate($total, $perPage);
$st = $pdo->prepare("SELECT p.*, c.name AS cliente, o.nombre AS oportunidad
                       FROM go_preventas p
                       LEFT JOIN clients c ON c.id = p.client_id
                       LEFT JOIN go_oportunidades o ON o.id = p.oportunidad_id
                      WHERE $where ORDER BY $orderBy, p.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ──────────────────────────────────────────────────────────────────────
$kPend = (int)$pdo->query("SELECT COUNT(*) FROM go_preventas WHERE estado='pendiente'")->fetchColumn();
$kConf = (int)$pdo->query("SELECT COUNT(*) FROM go_preventas WHERE estado='confirmada'")->fetchColumn();
$kSenal = (float)$pdo->query("SELECT COALESCE(SUM(importe_senal),0) FROM go_preventas WHERE estado!='cancelada'")->fetchColumn();
$kSinContrato = (int)$pdo->query("SELECT COUNT(*) FROM go_preventas WHERE contrato_generado=0 AND estado!='cancelada'")->fetchColumn();

$clientesOpt = go_clients_options();
$oppsOpt = [];
foreach ($pdo->query("SELECT id, nombre FROM go_oportunidades ORDER BY id DESC") as $r) $oppsOpt[(int)$r['id']] = $r['nombre'];

// Prefill del modal desde el flujo «ganada» del pipeline
$autoNuevo   = !empty($_GET['nuevo']);
$autoOpp     = (int)($_GET['opp'] ?? 0);
$autoCliente = (int)($_GET['cliente'] ?? 0);
if ($autoOpp > 0 && $autoCliente <= 0) {
    $o = go_fetch('go_oportunidades', $autoOpp);
    if ($o && !empty($o['client_id'])) $autoCliente = (int)$o['client_id'];
}

ob_start(); ?>
<div id="go-pv-region" data-url="<?= s($urlFn()) ?>">
  <?= go_kpis([
      ['label' => 'Reservas pendientes',  'value' => $kPend, 'color' => 'amber',   'icon' => 'hourglass', 'url' => $urlFn(['est' => 'pendiente', 'p' => 1], ['q', 'fp'])],
      ['label' => 'Confirmadas',          'value' => $kConf, 'color' => 'emerald', 'icon' => 'badge-check', 'url' => $urlFn(['est' => 'confirmada', 'p' => 1], ['q', 'fp'])],
      ['label' => 'Señales acumuladas',   'value' => go_money($kSenal), 'color' => 'indigo', 'icon' => 'euro', 'sub' => 'Sin contar canceladas'],
      ['label' => 'Sin contrato generado', 'value' => $kSinContrato, 'color' => 'orange', 'icon' => 'file-x'],
  ], '#go-pv-region', 'outerHTML') ?>

  <?= go_chips($chips, $urlFn, '#go-pv-region', 'router.php?view=obras_preventas') ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= go_th('cliente', 'Cliente', $sortCol, $sortDir, $urlFn, '#go-pv-region') ?>
        <?= go_th_plain('Oportunidad') ?>
        <?= go_th_plain('Condiciones') ?>
        <?= go_th('importe', 'Señal', $sortCol, $sortDir, $urlFn, '#go-pv-region') ?>
        <?= go_th_plain('Forma de pago') ?>
        <?= go_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#go-pv-region') ?>
        <?= go_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#go-pv-region') ?>
        <?= go_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo go_empty(8, 'No hay preventas que coincidan con los filtros.', 'file-x'); ?>
        <?php foreach ($rows as $r):
            $diasPend = $r['estado'] === 'pendiente' ? max(0, (int)floor((time() - (strtotime((string)$r['fecha']) ?: time())) / 86400)) : 0;
            $recordar = $diasPend > 14;
            $json = s(json_encode(array_intersect_key($r, array_flip(['id', 'oportunidad_id', 'client_id', 'condiciones', 'importe_senal', 'forma_pago', 'estado', 'fecha'])), JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40 <?= $r['estado'] === 'cancelada' ? 'opacity-60' : '' ?>">
          <td class="px-3 py-2">
            <a href="router.php?view=obras_cliente_detalle&id=<?= (int)$r['client_id'] ?>" hx-get="router.php?view=obras_cliente_detalle&id=<?= (int)$r['client_id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="flex items-center gap-2 font-semibold text-primary hover:text-indigo-600"><?= go_avatar((string)($r['cliente'] ?? '?')) ?><?= s((string)($r['cliente'] ?? '—')) ?></a>
          </td>
          <td class="px-3 py-2 text-secondary text-[12px] max-w-[180px] truncate"><?= s((string)($r['oportunidad'] ?: '—')) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px] max-w-[240px] truncate" title="<?= s((string)($r['condiciones'] ?? '')) ?>"><?= s((string)($r['condiciones'] ?: '—')) ?></td>
          <td class="px-3 py-2 font-bold tabular-nums"><?= s(go_money($r['importe_senal'])) ?></td>
          <td class="px-3 py-2"><?= go_badge(go_formas_pago(), $r['forma_pago']) ?></td>
          <td class="px-3 py-2">
            <div class="flex items-center gap-1.5"><?= go_badge(go_estados_preventa(), $r['estado']) ?>
            <?php if ($recordar): ?><span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'xs'), ENT_QUOTES) ?>" title="Recordatorio: pendiente desde hace <?= $diasPend ?> días"><i data-lucide="bell-ring" class="w-3 h-3"></i><?= $diasPend ?> d</span><?php endif; ?></div>
          </td>
          <td class="px-3 py-2 text-secondary text-[11.5px]"><?= s(go_date_es($r['fecha'])) ?></td>
          <td class="px-3 py-2">
            <div class="flex items-center justify-end gap-0.5">
              <a href="router.php?view=obras_preventas&action=preventa_contrato&id=<?= (int)$r['id'] ?>" hx-boost="false" target="_blank"
                 class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> text-secondary"
                 aria-label="<?= (int)$r['contrato_generado'] === 1 ? 'Contrato ya generado · volver a abrir' : 'Generar contrato preliminar (PDF)' ?>"
                 title="<?= (int)$r['contrato_generado'] === 1 ? 'Contrato ya generado · volver a abrir' : 'Generar contrato preliminar (PDF)' ?>"><i data-lucide="file-signature" class="w-4 h-4"></i></a>
              <?php if ($r['estado'] === 'pendiente'): ?>
              <button type="button" onclick="goPvEstado(<?= (int)$r['id'] ?>, 'confirmada')" class="p-1.5 rounded-md text-secondary hover:text-emerald-600 hover:bg-emerald-50" title="Confirmar"><i data-lucide="check-circle-2" class="w-4 h-4"></i></button>
              <?php endif; ?>
              <?php if ($r['estado'] !== 'cancelada'): ?>
              <button type="button" onclick="goPvEstado(<?= (int)$r['id'] ?>, 'cancelada')" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Cancelar reserva"><i data-lucide="ban" class="w-4 h-4"></i></button>
              <?php else: ?>
              <button type="button" onclick="goPvEstado(<?= (int)$r['id'] ?>, 'pendiente')" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Reactivar como pendiente"><i data-lucide="rotate-ccw" class="w-4 h-4"></i></button>
              <?php endif; ?>
              <button type="button" onclick='goPvEdit(<?= $json ?>)' class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar"><i data-lucide="pencil" class="w-4 h-4"></i></button>
              <button type="button" onclick="goPvDelete(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)($r['cliente'] ?? ''))) ?>')" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= go_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-pv-region', 'preventas') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="crm_gestion_obras">
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_page_header('file-signature', 'Preventas y reservas', 'Reservas con señal, contrato preliminar y recordatorios',
        go_export_menu('router.php?view=obras_preventas&action=preventa_export', array_intersect_key($_GET, array_flip(['q', 'est', 'fp'])))
        . '<button type="button" onclick="goPvNew()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva preventa</button>') ?>

  <form hx-get="router.php?view=obras_preventas" hx-target="#go-pv-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar por cliente, oportunidad o condiciones…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <?php foreach (go_estados_preventa() as $k => $v): ?><option value="<?= $k ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="fp" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Forma de pago: todas</option>
      <?php foreach (go_formas_pago() as $k => $v): ?><option value="<?= $k ?>" <?= $fp === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición de preventa -->
  <div id="go-pv-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-2xl w-full my-8">
      <form id="go-pv-form" class="p-5" onsubmit="return goPvSubmit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="go-pv-modal-title" class="text-[15px] font-bold text-slate-900">Nueva preventa</h3>
          <button type="button" onclick="goPvClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= go_label('Cliente', true) ?>
            <select name="client_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <option value="">Selecciona cliente…</option>
              <?php foreach ($clientesOpt as $cid => $cn): ?><option value="<?= (int)$cid ?>"><?= s($cn) ?></option><?php endforeach; ?>
            </select><p data-err="client_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= go_label('Oportunidad ligada') ?>
            <select name="oportunidad_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <option value="">Sin oportunidad</option>
              <?php foreach ($oppsOpt as $oid => $on): ?><option value="<?= (int)$oid ?>"><?= s($on) ?></option><?php endforeach; ?>
            </select></div>
          <div class="md:col-span-2"><?= go_label('Condiciones de la reserva') ?><textarea name="condiciones" rows="3" placeholder="Condiciones particulares, plazos, acabados acordados…" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea></div>
          <div><?= go_label('Importe de la señal (€)', true) ?><input name="importe_senal" inputmode="decimal" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="importe_senal" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= go_label('Forma de pago') ?><select name="forma_pago" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (go_formas_pago() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= go_label('Fecha') ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= go_label('Estado') ?><select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (go_estados_preventa() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="goPvClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar preventa</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?= go_shared_js() ?>
<script data-fragment-script="go-preventas">
(function () {
  var AUTO = <?= json_encode($autoNuevo ? ['opp' => $autoOpp, 'cliente' => $autoCliente] : null) ?>;

  if (!window.__goPvInit) {
    window.__goPvInit = true;
    var URL = 'router.php?view=obras_preventas';

    function modal() { return document.getElementById('go-pv-modal'); }
    function form()  { return document.getElementById('go-pv-form'); }
    function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }

    window.goPvClose = function () { modal().classList.add('hidden'); };
    window.goPvNew = function (pre) {
      var f = form(); f.reset(); f.elements['id'].value = '';
      f.elements['fecha'].value = new Date().toISOString().slice(0, 10);
      if (pre) {
        if (pre.opp) f.elements['oportunidad_id'].value = pre.opp;
        if (pre.cliente) f.elements['client_id'].value = pre.cliente;
      }
      document.getElementById('go-pv-modal-title').textContent = 'Nueva preventa';
      clearErrs(); modal().classList.remove('hidden');
      if (window.lucide) lucide.createIcons();
    };
    window.goPvEdit = function (d) {
      var f = form(); f.reset(); clearErrs();
      ['id', 'oportunidad_id', 'client_id', 'condiciones', 'importe_senal', 'forma_pago', 'estado', 'fecha'].forEach(function (k) {
        if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
      });
      document.getElementById('go-pv-modal-title').textContent = 'Editar preventa';
      modal().classList.remove('hidden');
      if (window.lucide) lucide.createIcons();
    };
    window.goPvSubmit = function (e) {
      e.preventDefault();
      clearErrs();
      goPost(URL + '&action=preventa_save', new FormData(form()), function (j) {
        if (j && j.ok) { goPvClose(); goReload('#go-pv-region'); }
        else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
          var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
        });
      });
      return false;
    };
    window.goPvEstado = function (id, estado) {
      var run = function () {
        goPost(URL + '&action=preventa_estado', { id: id, estado: estado }, function (j) { if (j && j.ok) goReload('#go-pv-region'); });
      };
      if (estado === 'cancelada') goConfirm('Se cancelará la reserva (la señal deja de contar en los KPIs).', run, { title: '¿Cancelar preventa?' });
      else run();
    };
    window.goPvDelete = function (id, name) {
      goConfirm('Se eliminará la preventa de <strong>' + name + '</strong> de forma permanente.', function () {
        goPost(URL + '&action=preventa_delete', { id: id }, function (j) { if (j && j.ok) goReload('#go-pv-region'); });
      }, { title: '¿Eliminar preventa?' });
    };
  }

  // Auto-apertura desde el pipeline (?nuevo=1&opp=N&cliente=N)
  if (AUTO) { setTimeout(function () { window.goPvNew(AUTO); }, 50); }
})();
</script>
