<?php
/**
 * NEX Obras · gob_clientes360 — CLIENTES 360° (tabla core clients).
 * Deriva de gestion_obras/views/clientes.php (obras_clientes). Los agregados de
 * tablas ajenas (gob_obras, gob_presupuestos, gob_incidencias) se degradan con
 * gob_table_exists: sin el hermano, su columna/KPI/filtro se oculta.
 * Listado con búsqueda en vivo (?partial=table sobre #gob360-cli-region), KPIs,
 * nº de obras y presupuestos por cliente, última interacción (gob_interacciones
 * por client_id) y badge de INACTIVIDAD (>180 días sin interacción) con botón
 * de campaña de reactivación (gob360_cliente_reactivar → interacción 'campana' +
 * gob_notify). Alta/edición en modal (gob360_cliente_save: nombre + teléfono o email),
 * eliminación protegida (gob360_cliente_delete bloquea si tiene obras/presupuestos/
 * facturas) y export.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');
gob_clients_ensure_columns();

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

// Probes de módulos hermanos (degradación: sin tabla → sin columna/KPI/filtro)
$hasObras = gob_table_exists($pdo, 'gob_obras');
$hasPres  = gob_table_exists($pdo, 'gob_presupuestos');
$hasInc   = gob_table_exists($pdo, 'gob_incidencias');

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Filtros → WHERE + chips ───────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') { $where .= ' AND (c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.nif LIKE ? OR c.address LIKE ?)'; for ($i = 0; $i < 5; $i++) $params[] = "%$q%"; $chips[] = ['k' => 'q', 'label' => '“' . $q . '”']; }
$soloInactivos = ($_GET['inact'] ?? '') === '1';
if ($soloInactivos) { $chips[] = ['k' => 'inact', 'label' => 'Solo inactivos >180 días']; }
$conObra = $hasObras && ($_GET['obra'] ?? '') === '1';
if ($conObra) { $where .= ' AND EXISTS (SELECT 1 FROM gob_obras ob WHERE ob.client_id = c.id)'; $chips[] = ['k' => 'obra', 'label' => 'Con obras']; }

// ── Consulta con actividad agregada ───────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('name', 'asc');
$sortMap = ['name' => 'c.name', 'direccion' => 'c.address', 'obras' => 'n_obras', 'pres' => 'n_pres', 'ultima' => 'ultima_inter'];
$orderBy = ($sortMap[$sortCol] ?? 'c.name') . ' ' . $sortDir;

$sqlBase = "SELECT c.*,
    " . ($hasObras ? "(SELECT COUNT(*) FROM gob_obras o WHERE o.client_id = c.id)" : "0") . " AS n_obras,
    " . ($hasPres ? "(SELECT COUNT(*) FROM gob_presupuestos p WHERE p.client_id = c.id)" : "0") . " AS n_pres,
    " . ($hasInc ? "(SELECT COUNT(*) FROM gob_incidencias i WHERE i.client_id = c.id AND i.ambito='postventa' AND i.estado IN ('abierta','en_curso'))" : "0") . " AS n_inc,
    (SELECT MAX(x.created_at) FROM gob_interacciones x WHERE x.client_id = c.id) AS ultima_inter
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

// Paginación en memoria (mismo contrato gob_paginate)
$perPage = gob_per_page();
$total = count($todos);
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);
$rows = array_slice($todos, $offset, $perPage);

// ── KPIs ──────────────────────────────────────────────────────────────────────
$kTotal = (int)$pdo->query("SELECT COUNT(*) FROM clients")->fetchColumn();
$kpis   = [['label' => 'Clientes en cartera', 'value' => $kTotal, 'color' => 'indigo', 'icon' => 'users', 'url' => $urlFn(['p' => 1], ['q', 'inact', 'obra'])]];
if ($hasObras) {
    try {
        $kConObra = (int)$pdo->query("SELECT COUNT(DISTINCT client_id) FROM gob_obras")->fetchColumn();
        $kpis[] = ['label' => 'Con obras contratadas', 'value' => $kConObra, 'color' => 'blue', 'icon' => 'hard-hat', 'url' => $urlFn(['obra' => '1', 'p' => 1], ['q', 'inact'])];
    } catch (Throwable $e) { $hasObras = false; }
}
$kpis[] = ['label' => 'Inactivos >180 días', 'value' => $kInactivos, 'color' => 'amber', 'icon' => 'moon', 'url' => $urlFn(['inact' => '1', 'p' => 1], ['q', 'obra']), 'sub' => 'Candidatos a reactivación'];
if ($hasInc) {
    try {
        $kIncPv = (int)$pdo->query("SELECT COUNT(*) FROM gob_incidencias WHERE ambito='postventa' AND estado IN ('abierta','en_curso')")->fetchColumn();
        $kpis[] = ['label' => 'Incidencias postventa', 'value' => $kIncPv, 'color' => 'rose', 'icon' => 'shield-alert', 'sub' => 'Abiertas o en curso'];
    } catch (Throwable $e) { $hasInc = false; }
}

ob_start(); ?>
<div id="gob360-cli-region" data-url="<?= s($urlFn()) ?>">
  <div id="gob360-guide-kpis"><?= gob_kpis($kpis, '#gob360-cli-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#gob360-cli-region', 'router.php?view=gobcl_clientes') ?>

  <div id="gob360-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th('name', 'Cliente', $sortCol, $sortDir, $urlFn, '#gob360-cli-region') ?>
        <?= gob_th_plain('Contacto') ?>
        <?= gob_th('direccion', 'Dirección', $sortCol, $sortDir, $urlFn, '#gob360-cli-region') ?>
        <?php if ($hasObras): ?><?= gob_th('obras', 'Obras', $sortCol, $sortDir, $urlFn, '#gob360-cli-region') ?><?php endif; ?>
        <?php if ($hasPres): ?><?= gob_th('pres', 'Presupuestos', $sortCol, $sortDir, $urlFn, '#gob360-cli-region') ?><?php endif; ?>
        <?= gob_th('ultima', 'Última interacción', $sortCol, $sortDir, $urlFn, '#gob360-cli-region') ?>
        <?= gob_th_plain('Actividad') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php $nCols = 6 + ($hasObras ? 1 : 0) + ($hasPres ? 1 : 0); ?>
        <?php if (!$rows) echo gob_empty($nCols, 'No hay clientes que coincidan con los filtros.', 'user-x'); ?>
        <?php foreach ($rows as $rIdx => $r):
            $dUrl = 'router.php?view=gobcl_cliente_detalle&id=' . (int)$r['id'];
            $json = s(json_encode(array_intersect_key($r, array_flip(['id', 'name', 'phone', 'email', 'address', 'nif'])), JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2">
            <a href="<?= s($dUrl) ?>" hx-get="<?= s($dUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="flex items-center gap-2 font-semibold text-primary hover:text-indigo-600">
              <?= gob_avatar((string)$r['name']) ?>
              <span><?= s((string)$r['name']) ?><?php if (!empty($r['nif'])): ?><span class="block text-[11px] font-normal text-secondary"><?= s((string)$r['nif']) ?></span><?php endif; ?></span>
            </a>
          </td>
          <td class="px-3 py-2 text-[12px] text-secondary">
            <?php if ($r['phone']): ?><span class="flex items-center gap-1"><i data-lucide="phone" class="w-3 h-3"></i><?= s((string)$r['phone']) ?></span><?php endif; ?>
            <?php if ($r['email']): ?><span class="flex items-center gap-1"><i data-lucide="mail" class="w-3 h-3"></i><?= s((string)$r['email']) ?></span><?php endif; ?>
            <?php if (!$r['phone'] && !$r['email']): ?>—<?php endif; ?>
          </td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)(($r['address'] ?? '') ?: '—')) ?></td>
          <?php if ($hasObras): ?><td class="px-3 py-2 tabular-nums"><?= (int)$r['n_obras'] > 0 ? '<span class="font-semibold text-indigo-700">' . (int)$r['n_obras'] . '</span>' : '<span class="text-secondary">0</span>' ?></td><?php endif; ?>
          <?php if ($hasPres): ?><td class="px-3 py-2 tabular-nums"><?= (int)$r['n_pres'] > 0 ? '<span class="font-semibold">' . (int)$r['n_pres'] . '</span>' : '<span class="text-secondary">0</span>' ?></td><?php endif; ?>
          <td class="px-3 py-2 text-[12px] text-secondary"><?= $r['ultima_inter'] ? s(gob_date_es($r['ultima_inter'])) . ' <span class="text-slate-400">(' . s(gob_ago($r['ultima_inter'])) . ')</span>' : 'Nunca' ?></td>
          <td class="px-3 py-2">
            <?php if ($r['inactivo']): ?>
              <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?>" title="<?= $r['dias_inact'] !== null ? $r['dias_inact'] . ' días sin interacción' : 'Sin interacciones registradas' ?>">
                <i data-lucide="moon" class="w-3 h-3"></i>Inactivo <?= $r['dias_inact'] !== null ? '· ' . (int)$r['dias_inact'] . ' d' : '' ?></span>
            <?php else: ?>
              <span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?>"><i data-lucide="activity" class="w-3 h-3"></i>Activo</span>
            <?php endif; ?>
            <?php if ((int)$r['n_inc'] > 0): ?><span class="<?= htmlspecialchars(ui_badge_classes('danger', 'soft', 'xs'), ENT_QUOTES) ?> ml-1" title="Incidencias postventa abiertas"><i data-lucide="shield-alert" class="w-3 h-3"></i><?= (int)$r['n_inc'] ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2"<?= $rIdx === 0 ? ' id="gob360-guide-acciones"' : '' ?>>
            <div class="flex items-center justify-end gap-0.5">
              <a href="<?= s($dUrl) ?>" hx-get="<?= s($dUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Historial 360°"><i data-lucide="eye" class="w-4 h-4"></i></a>
              <?php if ($r['inactivo']): ?>
              <button type="button" onclick="gob360CliReactivar(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)$r['name'])) ?>')" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Campaña de reactivación"><i data-lucide="megaphone" class="w-4 h-4"></i></button>
              <?php endif; ?>
              <button type="button" onclick='gob360CliEdit(<?= $json ?>)' class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar"><i data-lucide="pencil" class="w-4 h-4"></i></button>
              <button type="button" onclick="gob360CliDelete(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)$r['name'])) ?>')" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gob360-cli-region', 'clientes') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_clientes360">
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('users', 'Clientes 360°', 'Cartera unificada: interacciones, obras, presupuestos, incidencias y facturas',
        '<span id="gob360-guide-export">' . gob_export_menu('router.php?view=gobcl_clientes&action=gob360_cliente_export', array_intersect_key($_GET, array_flip(['q']))) . '</span>'
        . '<button type="button" id="gob360-guide-nuevo" onclick="gob360CliNew()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="user-plus" class="w-3.5 h-3.5"></i>Nuevo cliente</button>'
        . gob360_guide_button('clientes')) ?>
  <div id="gob360-guide-gear" class="flex justify-end -mt-2 mb-3"><?= gob_catalog_gear('gob_clientes360') ?></div>

  <form id="gob360-guide-filtros" hx-get="router.php?view=gobcl_clientes" hx-target="#gob360-cli-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar por nombre, email, teléfono, NIF o dirección…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <div class="relative" x-data="{ open: false, inact: <?= $soloInactivos ? 'true' : 'false' ?>, obra: <?= $conObra ? 'true' : 'false' ?> }">
      <button type="button" @click="open = !open"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold transition-colors"
              :class="(inact || obra) ? 'border-indigo-300 bg-indigo-50 text-indigo-700 hover:bg-indigo-100' : 'border-slate-300 bg-surface text-secondary hover:bg-slate-50'">
        <i data-lucide="sliders-horizontal" class="w-3.5 h-3.5"></i>
        <span>Filtros</span>
        <span x-show="(inact?1:0)+(obra?1:0) > 0" x-cloak
              class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-indigo-600 text-white text-[10px] font-bold"
              x-text="(inact?1:0)+(obra?1:0)"></span>
        <i data-lucide="chevron-down" class="w-3.5 h-3.5 transition-transform" :class="open && 'rotate-180'"></i>
      </button>
      <div x-show="open" @click.outside="open = false" x-transition x-cloak
           class="absolute right-0 mt-2 w-72 bg-white rounded-xl border border-slate-200 shadow-xl p-1.5 z-50">
        <p class="px-2 pt-1.5 pb-1 text-[10.5px] font-bold uppercase tracking-wide text-slate-400">Filtrar clientes</p>
        <label class="flex items-start gap-2.5 p-2 rounded-lg hover:bg-slate-50 cursor-pointer">
          <input type="checkbox" name="inact" value="1" x-model="inact" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?> mt-0.5">
          <span class="min-w-0"><span class="block text-[12.5px] font-semibold text-slate-700">Solo inactivos</span><span class="block text-[11px] text-slate-400">Sin interacción &gt;180 días · candidatos a reactivación</span></span>
        </label>
        <?php if ($hasObras): ?>
        <label class="flex items-start gap-2.5 p-2 rounded-lg hover:bg-slate-50 cursor-pointer">
          <input type="checkbox" name="obra" value="1" x-model="obra" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm'), ENT_QUOTES) ?> mt-0.5">
          <span class="min-w-0"><span class="block text-[12.5px] font-semibold text-slate-700">Con obras contratadas</span><span class="block text-[11px] text-slate-400">Clientes con al menos una obra</span></span>
        </label>
        <?php endif; ?>
        <div x-show="inact || obra" class="border-t border-slate-100 mt-1 pt-1">
          <button type="button" @click="inact = false; obra = false; $nextTick(() => $el.closest('form').querySelectorAll('input[type=checkbox]').forEach(c => c.dispatchEvent(new Event('change', { bubbles: true }))))"
                  class="inline-flex items-center gap-1.5 w-full px-2 py-1.5 rounded-lg text-[11.5px] font-medium text-slate-500 hover:text-red-600 hover:bg-red-50">
            <i data-lucide="x" class="w-3.5 h-3.5"></i>Limpiar filtros
          </button>
        </div>
      </div>
    </div>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición de cliente -->
  <div id="gob360-cli-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-xl w-full my-8">
      <form hx-boost="false" id="gob360-cli-form" class="p-5" onsubmit="return gob360CliSubmit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="gob360-cli-modal-title" class="text-[15px] font-bold text-slate-900">Nuevo cliente</h3>
          <button type="button" onclick="gob360CliClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= gob_label('Nombre / razón social', true) ?><input name="name" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="name" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('NIF / CIF') ?><input name="nif" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Teléfono') ?><input name="phone" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="phone" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Email') ?><input name="email" type="email" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="email" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= gob_label('Dirección') ?><input name="address" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gob360CliClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar cliente</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script data-fragment-script="gob360-guide-steps-clientes">
window.gob360GuideSteps = window.gob360GuideSteps || {};
window.gob360GuideSteps.clientes = [
  { sel: null, title: 'Clientes 360°', text: 'Cartera unificada sobre la tabla de clientes del CRM: cada cliente agrega en un solo sitio sus interacciones, obras, presupuestos, incidencias postventa y facturas (si tienes esos módulos instalados). Sin ellos, el listado funciona igual con menos columnas.' },
  { sel: '#gob360-guide-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Clientes en cartera, con obras contratadas, inactivos (más de 180 días sin ninguna interacción registrada) e incidencias postventa abiertas. Haz clic en cualquiera para filtrar el listado por ese criterio.' },
  { sel: '#gob360-guide-filtros', title: 'Buscador y filtros', text: 'Busca por nombre, email, teléfono, NIF o dirección. El botón «Filtros» despliega opciones adicionales: solo clientes inactivos, o solo los que tienen obras contratadas. Todo se actualiza en vivo, sin recargar la página.' },
  { sel: '#gob360-guide-tabla', title: 'Listado de clientes', text: 'Cada columna es ordenable desde su cabecera. «Última interacción» muestra cuándo fue el último contacto registrado (llamada, email, visita…) y la columna «Actividad» marca el cliente como Activo o Inactivo según ese dato.' },
  { sel: '#gob360-guide-acciones', title: 'Acciones de la fila', text: 'El ojo abre el historial 360° completo del cliente. El megáfono (solo en clientes inactivos) lanza una campaña de reactivación. El lápiz edita los datos básicos y la papelera elimina el cliente: el borrado se bloquea si tiene obras, presupuestos o facturas asociadas.' },
  { sel: '#gob360-guide-nuevo', title: 'Nuevo cliente', text: 'Da de alta un cliente con nombre/razón social, NIF, teléfono, email y dirección en un formulario modal, sin salir del listado.' },
  { sel: '#gob360-guide-export', title: 'Exportar', text: 'Descarga la cartera de clientes (con el filtro de búsqueda activo) en Excel o PDF.' },
  { sel: '#gob360-guide-gear', title: 'Configuración del módulo', text: 'El engranaje abre los ajustes internos de Clientes 360°: catálogos, integraciones con otros módulos y opciones avanzadas.' }
];
</script>
<?= gob360_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="gob360-clientes">
(function () {
  if (window.__gob360CliInit) return;
  window.__gob360CliInit = true;
  var URL = 'router.php?view=gobcl_clientes';

  function modal() { return document.getElementById('gob360-cli-modal'); }
  function form()  { return document.getElementById('gob360-cli-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }

  window.gob360CliClose = function () { modal().classList.add('hidden'); };
  window.gob360CliNew = function () {
    var f = form(); f.reset(); f.elements['id'].value = '';
    document.getElementById('gob360-cli-modal-title').textContent = 'Nuevo cliente';
    clearErrs(); modal().classList.remove('hidden');
    if (window.lucide) lucide.createIcons();
  };
  window.gob360CliEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id', 'name', 'phone', 'email', 'address', 'nif'].forEach(function (k) {
      if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
    });
    document.getElementById('gob360-cli-modal-title').textContent = 'Editar cliente';
    modal().classList.remove('hidden');
    if (window.lucide) lucide.createIcons();
  };
  window.gob360CliSubmit = function (e) {
    e.preventDefault();
    clearErrs();
    gobPost(URL + '&action=gob360_cliente_save', new FormData(form()), function (j) {
      if (j && j.ok) { gob360CliClose(); gobReload('#gob360-cli-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
  window.gob360CliDelete = function (id, name) {
    gobConfirm('Se eliminará el cliente <strong>' + name + '</strong>. Si tiene obras, presupuestos o facturas el borrado se bloqueará.', function () {
      gobPost(URL + '&action=gob360_cliente_delete', { id: id }, function (j) { if (j && j.ok) gobReload('#gob360-cli-region'); });
    }, { title: '¿Eliminar cliente?' });
  };
  window.gob360CliReactivar = function (id, name) {
    gobConfirm('Se lanzará una campaña de reactivación para <strong>' + name + '</strong>: se registrará una interacción de campaña y se notificará al agente.', function () {
      gobPost('router.php?view=gobcl_cliente_detalle&action=gob360_cliente_reactivar', { id: id }, function (j) { if (j && j.ok) gobReload('#gob360-cli-region'); });
    }, { title: '¿Lanzar reactivación?', danger: false, okLabel: 'Lanzar campaña' });
  };
})();
</script>
