<?php
/**
 * Grupo Huerta · Reformas — CLIENTES (tabla core clients).
 * Listado con búsqueda en vivo (?partial=table sobre #hue-cli-region), KPIs,
 * nº de obras y presupuestos por cliente, última interacción (hue_interacciones
 * por client_id) y badge de INACTIVIDAD (>180 días sin interacción) con botón
 * de campaña de reactivación (cliente_reactivar → interacción 'campana' +
 * hue_notify). Alta/edición en modal (cliente_save: nombre + teléfono o email),
 * eliminación protegida (cliente_delete bloquea si tiene obras/presupuestos/
 * cobros) y export. Importe pendiente de cobro por cliente (hue_tesoreria).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
hue_require('ver');
hue_clients_ensure_columns();
$puedeEditar = hue_puede_ver('hue_clientes', 'editar');
$puedeEliminar = hue_puede_ver('hue_clientes', 'eliminar');
$puedeExportar = hue_puede_ver('hue_clientes', 'exportar');
$puedeReactivar = hue_puede_ver('hue_cliente_detalle', 'editar');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => hue_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Filtros → WHERE + chips ───────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') { $where .= ' AND (c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.nif LIKE ? OR c.address LIKE ?)'; for ($i = 0; $i < 5; $i++) $params[] = "%$q%"; $chips[] = ['k' => 'q', 'label' => '“' . $q . '”']; }
$soloInactivos = ($_GET['inact'] ?? '') === '1';
if ($soloInactivos) { $chips[] = ['k' => 'inact', 'label' => 'Solo inactivos >180 días']; }
$conObra = ($_GET['obra'] ?? '') === '1';
if ($conObra) { $where .= ' AND EXISTS (SELECT 1 FROM hue_obras ob WHERE ob.client_id = c.id)'; $chips[] = ['k' => 'obra', 'label' => 'Con obras']; }

// ── Consulta con actividad agregada ───────────────────────────────────────────
[$sortCol, $sortDir] = hue_sort('name', 'asc');
$sortMap = ['name' => 'c.name', 'direccion' => 'c.address', 'obras' => 'n_obras', 'pres' => 'n_pres', 'ultima' => 'ultima_inter'];
$orderBy = ($sortMap[$sortCol] ?? 'c.name') . ' ' . $sortDir;

$sqlBase = "SELECT c.*,
    (SELECT COUNT(*) FROM hue_obras o WHERE o.client_id = c.id) AS n_obras,
    (SELECT COUNT(*) FROM hue_presupuestos p WHERE p.client_id = c.id) AS n_pres,
    (SELECT COALESCE(SUM(t.importe),0) FROM hue_tesoreria t LEFT JOIN hue_obras tob ON tob.id = t.obra_id
      WHERE t.tipo = 'cobro' AND t.estado IN ('previsto','vencido') AND (t.client_id = c.id OR tob.client_id = c.id)) AS pend_cobro,
    (SELECT MAX(x.created_at) FROM hue_interacciones x WHERE x.client_id = c.id) AS ultima_inter
  FROM clients c WHERE $where";

// El filtro de inactividad se calcula en PHP (SQLite + fechas NULL) sobre el total filtrado
$st = $pdo->prepare("$sqlBase ORDER BY $orderBy, c.id DESC");
$st->execute($params);
$todos = $st->fetchAll();

$limite = time() - 180 * 86400;
foreach ($todos as &$c) {
    $ts = $c['ultima_inter'] ? (strtotime((string)$c['ultima_inter']) ?: null) : null;
    $c['inactivo']   = $ts === null || $ts < $limite;
    $c['dias_inact'] = $ts !== null ? max(0, (int)floor((time() - $ts) / 86400)) : null;
}
unset($c);
$kInactivos = count(array_filter($todos, fn($c) => $c['inactivo']));
if ($soloInactivos) $todos = array_values(array_filter($todos, fn($c) => $c['inactivo']));

// Paginación en memoria (mismo contrato hue_paginate)
$perPage = hue_per_page();
$total = count($todos);
[$page, $lastPage, $offset] = hue_paginate($total, $perPage);
$rows = array_slice($todos, $offset, $perPage);

// ── KPIs ──────────────────────────────────────────────────────────────────────
$kTotal   = (int)$pdo->query("SELECT COUNT(*) FROM clients")->fetchColumn();
$kConObra = (int)$pdo->query("SELECT COUNT(DISTINCT client_id) FROM hue_obras")->fetchColumn();
$kPendCob = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM hue_tesoreria WHERE tipo = 'cobro' AND estado IN ('previsto','vencido')")->fetchColumn();

ob_start(); ?>
<div id="hue-cli-region" data-url="<?= s($urlFn()) ?>">
  <?= hue_kpis([
      ['label' => 'Clientes en cartera',      'value' => $kTotal,     'color' => 'indigo',  'icon' => 'users', 'url' => $urlFn(['p' => 1], ['q', 'inact', 'obra'])],
      ['label' => 'Con obras contratadas',    'value' => $kConObra,   'color' => 'blue',    'icon' => 'hard-hat', 'url' => $urlFn(['obra' => '1', 'p' => 1], ['q', 'inact'])],
      ['label' => 'Inactivos >180 días',      'value' => $kInactivos, 'color' => 'amber',   'icon' => 'moon', 'url' => $urlFn(['inact' => '1', 'p' => 1], ['q', 'obra']), 'sub' => 'Candidatos a reactivación'],
      ['label' => 'Pendiente de cobro',       'value' => hue_money($kPendCob), 'color' => 'rose', 'icon' => 'wallet', 'sub' => 'Cobros previstos y vencidos'],
  ], '#hue-cli-region', 'outerHTML') ?>

  <?= hue_chips($chips, $urlFn, '#hue-cli-region', 'router.php?view=hue_clientes') ?>

  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= hue_th('name', 'Cliente', $sortCol, $sortDir, $urlFn, '#hue-cli-region') ?>
        <?= hue_th_plain('Contacto') ?>
        <?= hue_th('direccion', 'Dirección', $sortCol, $sortDir, $urlFn, '#hue-cli-region') ?>
        <?= hue_th('obras', 'Obras', $sortCol, $sortDir, $urlFn, '#hue-cli-region') ?>
        <?= hue_th('pres', 'Presupuestos', $sortCol, $sortDir, $urlFn, '#hue-cli-region') ?>
        <?= hue_th('ultima', 'Última interacción', $sortCol, $sortDir, $urlFn, '#hue-cli-region') ?>
        <?= hue_th_plain('Actividad') ?>
        <?= hue_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo hue_empty(8, 'No hay clientes que coincidan con los filtros.', 'user-x'); ?>
        <?php foreach ($rows as $r):
            $dUrl = 'router.php?view=hue_cliente_detalle&id=' . (int)$r['id'];
            $json = s(json_encode(array_intersect_key($r, array_flip(['id', 'name', 'phone', 'email', 'address', 'nif'])), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)); ?>
        <tr class="border-b border-secondary/10">
          <td class="px-3 py-2">
            <a href="<?= s($dUrl) ?>" hx-get="<?= s($dUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               data-ds-accent="primary" data-ds-accent-role="link" class="flex items-center gap-2 font-semibold">
              <?= hue_avatar((string)$r['name']) ?>
              <span><?= s((string)$r['name']) ?><?php if (!empty($r['nif'])): ?><span class="block text-[11px] font-normal text-secondary"><?= s((string)$r['nif']) ?></span><?php endif; ?></span>
            </a>
          </td>
          <td class="px-3 py-2 text-[12px] text-secondary">
            <?php if ($r['phone']): ?><span class="flex items-center gap-1"><i data-lucide="phone" aria-hidden="true" class="w-3 h-3"></i><?= s((string)$r['phone']) ?></span><?php endif; ?>
            <?php if ($r['email']): ?><span class="flex items-center gap-1"><i data-lucide="mail" aria-hidden="true" class="w-3 h-3"></i><?= s((string)$r['email']) ?></span><?php endif; ?>
            <?php if (!$r['phone'] && !$r['email']): ?>—<?php endif; ?>
          </td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)(($r['address'] ?? '') ?: '—')) ?></td>
          <td class="px-3 py-2 tabular-nums"><?= (int)$r['n_obras'] > 0 ? '<span data-ds-accent="primary" data-ds-accent-role="value" class="font-semibold">' . (int)$r['n_obras'] . '</span>' : '<span class="text-secondary">0</span>' ?></td>
          <td class="px-3 py-2 tabular-nums"><?= (int)$r['n_pres'] > 0 ? '<span class="font-semibold">' . (int)$r['n_pres'] . '</span>' : '<span class="text-secondary">0</span>' ?></td>
          <td class="px-3 py-2 text-[12px] text-secondary"><?= $r['ultima_inter'] ? s(hue_date_es($r['ultima_inter'])) . ' <span class="text-tertiary">(' . s(hue_ago($r['ultima_inter'])) . ')</span>' : 'Nunca' ?></td>
          <td class="px-3 py-2">
            <?php if ($r['inactivo']): ?>
              <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?>" title="<?= $r['dias_inact'] !== null ? $r['dias_inact'] . ' días sin interacción' : 'Sin interacciones registradas' ?>">
                <i data-lucide="moon" aria-hidden="true" class="w-3 h-3"></i>Inactivo <?= $r['dias_inact'] !== null ? '· ' . (int)$r['dias_inact'] . ' d' : '' ?></span>
            <?php else: ?>
              <span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="activity" aria-hidden="true" class="w-3 h-3"></i>Activo</span>
            <?php endif; ?>
            <?php if ((float)$r['pend_cobro'] > 0): ?><span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'xs'), ENT_QUOTES) ?> ml-1" title="Pendiente de cobro"><i data-lucide="wallet" aria-hidden="true" class="w-3 h-3"></i><?= s(hue_money($r['pend_cobro'])) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2">
            <div class="flex items-center justify-end gap-0.5">
              <a href="<?= s($dUrl) ?>" hx-get="<?= s($dUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>" aria-label="Ver ficha de <?= s((string)$r['name']) ?>" title="Ver ficha"><i data-lucide="eye" aria-hidden="true" class="w-4 h-4"></i></a>
              <?php if ($r['inactivo'] && $puedeReactivar): ?>
              <button type="button" onclick="hueCliReactivar(<?= (int)$r['id'] ?>, <?= s(json_encode((string)$r['name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>)" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Campaña de reactivación para <?= s((string)$r['name']) ?>" title="Campaña de reactivación"><i data-lucide="megaphone" aria-hidden="true" class="w-4 h-4"></i></button>
              <?php endif; ?>
              <?php if ($puedeEditar): ?><button type="button" onclick='hueCliEdit(<?= $json ?>)' class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Editar <?= s((string)$r['name']) ?>" title="Editar"><i data-lucide="pencil" aria-hidden="true" class="w-4 h-4"></i></button><?php endif; ?>
              <?php if ($puedeEliminar): ?><button type="button" onclick="hueCliDelete(<?= (int)$r['id'] ?>, <?= s(json_encode((string)$r['name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>)" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>" aria-label="Eliminar <?= s((string)$r['name']) ?>" title="Eliminar"><i data-lucide="trash-2" aria-hidden="true" class="w-4 h-4"></i></button><?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= hue_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#hue-cli-region', 'clientes') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="huerta_erp">
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('users', 'Clientes', 'Clientes de reformas: interacciones, obras, presupuestos y cobros',
        ($puedeExportar ? hue_export_menu('router.php?view=hue_clientes&action=cliente_export', array_intersect_key($_GET, array_flip(['q']))) : '')
        . ($puedeEditar ? '<button type="button" onclick="hueCliNew()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="user-plus" aria-hidden="true" class="w-3.5 h-3.5"></i>Nuevo cliente</button>' : '')) ?>

  <form hx-get="router.php?view=hue_clientes" hx-target="#hue-cli-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" aria-hidden="true" data-ds-accent="neutral" data-ds-accent-role="icon" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar por nombre, email, teléfono, NIF o dirección…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <div class="relative" x-data="{ open: false, inact: <?= $soloInactivos ? 'true' : 'false' ?>, obra: <?= $conObra ? 'true' : 'false' ?> }" @keydown.escape.stop="open = false">
      <button type="button" @click="open = !open" aria-controls="hue-cli-filter-panel" :aria-expanded="open" :aria-pressed="inact || obra"
              :data-ds-accent="(inact || obra) ? 'primary' : 'neutral'" data-ds-accent-role="text" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
        <i data-lucide="sliders-horizontal" aria-hidden="true" class="w-3.5 h-3.5"></i>
        <span>Filtros</span>
        <span x-show="(inact?1:0)+(obra?1:0) > 0" x-cloak
              data-ds-accent="primary" data-ds-accent-role="badge" data-ds-component="badge" data-ds-tone="info" class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full text-[10px] font-bold"
              x-text="(inact?1:0)+(obra?1:0)"></span>
        <i data-lucide="chevron-down" aria-hidden="true" class="w-3.5 h-3.5 transition-transform" :class="open && 'rotate-180'"></i>
      </button>
      <div id="hue-cli-filter-panel" x-show="open" @click.outside="open = false" x-transition x-cloak
           class="absolute right-0 mt-2 w-72 bg-surface rounded-xl border border-secondary/10 shadow-xl p-1.5 z-50">
        <p class="px-2 pt-1.5 pb-1 text-[10.5px] font-bold uppercase tracking-wide text-tertiary">Filtrar clientes</p>
        <label class="flex items-start gap-2.5 p-2 rounded-lg hover:bg-neutral/30 cursor-pointer">
          <input type="checkbox" name="inact" value="1" x-model="inact" class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?> mt-0.5">
          <span class="min-w-0"><span class="block text-[12.5px] font-semibold text-primary">Solo inactivos</span><span class="block text-[11px] text-secondary">Sin interacción &gt;180 días · candidatos a reactivación</span></span>
        </label>
        <label class="flex items-start gap-2.5 p-2 rounded-lg hover:bg-neutral/30 cursor-pointer">
          <input type="checkbox" name="obra" value="1" x-model="obra" class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?> mt-0.5">
          <span class="min-w-0"><span class="block text-[12.5px] font-semibold text-primary">Con obras contratadas</span><span class="block text-[11px] text-secondary">Clientes con al menos una obra</span></span>
        </label>
        <div x-show="inact || obra" class="border-t border-secondary/10 mt-1 pt-1">
          <button type="button" @click="inact = false; obra = false; $nextTick(() => $el.closest('form').querySelectorAll('input[type=checkbox]').forEach(c => c.dispatchEvent(new Event('change', { bubbles: true }))))"
                  data-ds-accent="danger" data-ds-accent-role="text" class="<?= s(ui_button_classes('ghost', 'sm')) ?> w-full justify-start">
            <i data-lucide="x" aria-hidden="true" class="w-3.5 h-3.5"></i>Limpiar filtros
          </button>
        </div>
      </div>
    </div>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición de cliente -->
  <?php if ($puedeEditar): ?>
  <div id="hue-cli-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" aria-labelledby="hue-cli-modal-title" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-cli-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-cli-form" class="core-pines-modal__form" onsubmit="return hueCliSubmit(event)">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header">
          <h3 id="hue-cli-modal-title" class="core-pines-modal__title">Nuevo cliente</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar formulario de cliente" class="core-pines-modal__close"><i data-lucide="x" aria-hidden="true" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= hue_label('Nombre / razón social', true) ?><input name="name" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="name" role="alert" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('NIF / CIF') ?><input name="nif" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= hue_label('Teléfono') ?><input name="phone" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="phone" role="alert" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Email') ?><input name="email" type="email" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="email" role="alert" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= hue_label('Dirección') ?><input name="address" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar cliente</button>
        </footer>
      </form>
    </section></div>
  </div>
  <?php endif; ?>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-clientes">
(function () {
  if (window.__goCliInit) return;
  window.__goCliInit = true;
  var URL = 'router.php?view=hue_clientes';

  function modal() { return document.getElementById('hue-cli-modal'); }
  function form()  { return document.getElementById('hue-cli-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }

  window.hueCliClose = function () { if (window.CorePines) window.CorePines.closeModal(modal()); };
  window.hueCliNew = function () {
    var f = form(); f.reset(); f.elements['id'].value = '';
    document.getElementById('hue-cli-modal-title').textContent = 'Nuevo cliente';
    clearErrs();
    if (window.CorePines) window.CorePines.openModal(modal(), { initialFocus: '[name="name"]' });
  };
  window.hueCliEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id', 'name', 'phone', 'email', 'address', 'nif'].forEach(function (k) {
      if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
    });
    document.getElementById('hue-cli-modal-title').textContent = 'Editar cliente';
    if (window.CorePines) window.CorePines.openModal(modal(), { initialFocus: '[name="name"]' });
  };
  window.hueCliSubmit = function (e) {
    e.preventDefault();
    clearErrs();
    huePost(URL + '&action=cliente_save', new FormData(form()), function (j) {
      if (j && j.ok) { hueCliClose(); hueReload('#hue-cli-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
  window.hueCliDelete = function (id, name) {
    hueConfirm('Se eliminará el cliente <strong>' + name + '</strong>. Si tiene obras, presupuestos o cobros el borrado se bloqueará.', function () {
      huePost(URL + '&action=cliente_delete', { id: id }, function (j) { if (j && j.ok) hueReload('#hue-cli-region'); });
    }, { title: '¿Eliminar cliente?' });
  };
  window.hueCliReactivar = function (id, name) {
    hueConfirm('Se lanzará una campaña de reactivación para <strong>' + name + '</strong>: se registrará una interacción de campaña en su ficha.', function () {
      huePost('router.php?view=hue_cliente_detalle&action=cliente_reactivar', { id: id }, function (j) { if (j && j.ok) hueReload('#hue-cli-region'); });
    }, { title: '¿Lanzar reactivación?', danger: false, okLabel: 'Lanzar campaña' });
  };
})();
</script>
