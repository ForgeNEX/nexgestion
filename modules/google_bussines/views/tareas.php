<?php
/**
 * GOOGLE BUSINESS · Tareas pendientes (gb_tareas).
 * Checklist "pendiente de aplicar en Google" del modo manual/asistido: lista
 * con filtros (estado, ficha, origen, conexión) y búsqueda en tiempo real,
 * checkbox que aplica/desaplica (tarea_toggle), descartar/reactivar, alta
 * manual en modal Alpine (tarea_save), eliminación con confirmación
 * (tarea_delete) y exportación (tareas_export). KPIs arriba con el detalle de
 * pendientes por cuenta manual (chips clicables que filtran por conexión).
 * ?partial=table re-renderiza solo #gb-tareas-region (búsqueda sin perder foco).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
gb_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$pdo     = $GLOBALS['pdo'];

// Catálogos locales de la tabla gb_tareas (claves EXACTAS del esquema)
$estadosTarea = [
    'pendiente'  => ['label' => 'Pendiente',  'color' => 'amber',   'icon' => 'circle-dashed'],
    'aplicada'   => ['label' => 'Aplicada',   'color' => 'emerald', 'icon' => 'check-circle-2'],
    'descartada' => ['label' => 'Descartada', 'color' => 'slate',   'icon' => 'ban'],
];
$origenes = [
    'manual'        => ['label' => 'Manual',          'color' => 'slate',  'icon' => 'hand'],
    'cambio'        => ['label' => 'Cambio de ficha', 'color' => 'indigo', 'icon' => 'pencil'],
    'radar'         => ['label' => 'Radar SEO',       'color' => 'violet', 'icon' => 'radar'],
    'recomendacion' => ['label' => 'Recomendación',   'color' => 'blue',   'icon' => 'lightbulb'],
    'review'        => ['label' => 'Reseña',          'color' => 'amber',  'icon' => 'message-square'],
];

$fichas = gb_listings_activos();
$cuentasRows = $pdo->query('SELECT id, nombre, metodo FROM gb_cuentas WHERE deleted_at IS NULL ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC) ?: [];

$urlFn = fn(array $over = [], array $remove = []) => gb_qs(['partial' => 'table'] + $over, $remove);

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];

$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (t.titulo LIKE ? OR t.detalle LIKE ? OR l.nombre LIKE ? OR c.nombre LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$estadoGet = trim((string)($_GET['estado'] ?? ''));
if ($estadoGet !== '' && isset($estadosTarea[$estadoGet])) {
    $where .= ' AND t.estado = ?'; $params[] = $estadoGet;
    $chips[] = ['k' => 'estado', 'label' => 'Estado: ' . $estadosTarea[$estadoGet]['label']];
}
$origenGet = trim((string)($_GET['origen'] ?? ''));
if ($origenGet !== '' && isset($origenes[$origenGet])) {
    $where .= ' AND t.origen = ?'; $params[] = $origenGet;
    $chips[] = ['k' => 'origen', 'label' => 'Origen: ' . $origenes[$origenGet]['label']];
}
$listingGet = (int)($_GET['listing_id'] ?? 0);
if ($listingGet > 0) {
    $where .= ' AND t.listing_id = ?'; $params[] = $listingGet;
    $chips[] = ['k' => 'listing_id', 'label' => 'Ficha: ' . ($fichas[$listingGet]['nombre'] ?? ('#' . $listingGet))];
}
$cuentaGet = (int)($_GET['cuenta'] ?? 0);
if ($cuentaGet > 0) {
    $where .= ' AND t.cuenta_id = ?'; $params[] = $cuentaGet;
    $cNom = '#' . $cuentaGet;
    foreach ($cuentasRows as $c0) if ((int)$c0['id'] === $cuentaGet) { $cNom = $c0['nombre']; break; }
    $chips[] = ['k' => 'cuenta', 'label' => 'Conexión: ' . $cNom];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gb_sort(['titulo', 'ficha', 'origen', 'estado', 'creada'], 'creada', 'desc');
$sortMap = ['titulo' => 't.titulo', 'ficha' => 'l.nombre', 'origen' => 't.origen', 'estado' => 't.estado', 'creada' => 't.created_at'];
$orderBy = $sortMap[$sortCol] . ' ' . $sortDir;

$joins = 'FROM gb_tareas t
          LEFT JOIN gb_listings l ON l.id = t.listing_id
          LEFT JOIN gb_cuentas  c ON c.id = t.cuenta_id';
$countSt = $pdo->prepare("SELECT COUNT(*) $joins WHERE $where");
$countSt->execute($params);
$total = (int)$countSt->fetchColumn();
$perPage = gb_per_page();
[$page, $lastPage, $offset] = gb_paginate($total, $perPage);

$st = $pdo->prepare("SELECT t.*, l.nombre AS listing_nombre, c.nombre AS cuenta_nombre, c.metodo AS cuenta_metodo
                     $joins WHERE $where ORDER BY $orderBy, t.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// ── KPIs + pendientes por cuenta manual ──────────────────────────────────────
$kEst = ['pendiente' => 0, 'aplicada' => 0, 'descartada' => 0];
foreach ($pdo->query('SELECT estado, COUNT(*) n FROM gb_tareas GROUP BY estado')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r0) {
    if (isset($kEst[$r0['estado']])) $kEst[$r0['estado']] = (int)$r0['n'];
}
$pendManualRows = $pdo->query("SELECT c.id, c.nombre, COUNT(*) n
                                 FROM gb_tareas t JOIN gb_cuentas c ON c.id = t.cuenta_id
                                WHERE t.estado = 'pendiente' AND c.metodo = 'manual' AND c.deleted_at IS NULL
                                GROUP BY c.id, c.nombre ORDER BY n DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
$kPendManual = array_sum(array_map(fn($r0) => (int)$r0['n'], $pendManualRows));

// Filtros actuales → hidden del menú Exportar
$filtrosActuales = [];
foreach (['q', 'estado', 'origen', 'listing_id'] as $fk) {
    if (($v = trim((string)($_GET[$fk] ?? ''))) !== '') $filtrosActuales[$fk] = $v;
}

// ── Región de resultados ─────────────────────────────────────────────────────
ob_start(); ?>
<div id="gb-tareas-region" data-url="<?= s($urlFn()) ?>">
  <?= gb_kpis([
      ['label' => 'Pendientes',                 'value' => $kEst['pendiente'],  'color' => 'amber',   'icon' => 'circle-dashed',  'url' => $urlFn(['estado' => 'pendiente', 'p' => 1], [])],
      ['label' => 'Aplicadas en Google',        'value' => $kEst['aplicada'],   'color' => 'emerald', 'icon' => 'check-circle-2', 'url' => $urlFn(['estado' => 'aplicada', 'p' => 1], [])],
      ['label' => 'Descartadas',                'value' => $kEst['descartada'], 'color' => 'slate',   'icon' => 'ban',            'url' => $urlFn(['estado' => 'descartada', 'p' => 1], [])],
      ['label' => 'Pendientes · cuentas manuales', 'value' => $kPendManual,     'color' => 'sky',     'icon' => 'hand',           'sub' => 'cambios por aplicar a mano'],
  ], '#gb-tareas-region', 'outerHTML') ?>

  <?php if ($pendManualRows): ?>
  <div class="flex flex-wrap items-center gap-1.5 mb-3">
    <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-400 mr-1">Por cuenta manual:</span>
    <?php foreach ($pendManualRows as $pm): ?>
    <a href="#" hx-get="<?= s($urlFn(['cuenta' => (int)$pm['id'], 'estado' => 'pendiente', 'p' => 1], [])) ?>"
       hx-target="#gb-tareas-region" hx-swap="outerHTML"
       class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-sky-50 border border-sky-200 text-sky-700 text-[11px] font-medium hover:bg-sky-100">
      <i data-lucide="hand" class="w-3 h-3"></i><?= s((string)$pm['nombre']) ?>
      <span class="px-1.5 rounded-full bg-sky-600 text-white text-[10px] font-bold"><?= (int)$pm['n'] ?></span>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?= gb_chips($chips, $urlFn, '#gb-tareas-region', 'router.php?view=gb_tareas') ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr>
          <?= gb_th_plain('✓', 'center') ?>
          <?= gb_th('titulo', 'Tarea', $sortCol, $sortDir, $urlFn, '#gb-tareas-region') ?>
          <?= gb_th('ficha', 'Ficha', $sortCol, $sortDir, $urlFn, '#gb-tareas-region') ?>
          <?= gb_th_plain('Conexión') ?>
          <?= gb_th('origen', 'Origen', $sortCol, $sortDir, $urlFn, '#gb-tareas-region') ?>
          <?= gb_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#gb-tareas-region') ?>
          <?= gb_th('creada', 'Creada', $sortCol, $sortDir, $urlFn, '#gb-tareas-region') ?>
          <?= gb_th_plain('Aplicada') ?>
          <?= gb_th_plain('Acciones', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$rows) echo gb_empty(9, 'No hay tareas que coincidan con los filtros. ¡Checklist al día!', 'list-checks'); ?>
          <?php foreach ($rows as $t):
              $tid       = (int)$t['id'];
              $aplicada  = $t['estado'] === 'aplicada';
              $descartada = $t['estado'] === 'descartada';
              $tituloJs  = s(addslashes((string)$t['titulo'])); ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors <?= $descartada ? 'opacity-60' : '' ?>">
            <td class="px-3 py-2 text-center">
              <input type="checkbox" class="gb-tarea-check w-4 h-4 rounded border-slate-300 text-emerald-600 cursor-pointer"
                     data-id="<?= $tid ?>" <?= $aplicada ? 'checked' : '' ?> <?= $descartada ? 'disabled' : '' ?>
                     title="<?= $aplicada ? 'Desmarcar (vuelve a pendiente)' : 'Marcar como aplicada en Google' ?>">
            </td>
            <td class="px-3 py-2">
              <p class="font-semibold text-primary <?= $aplicada ? 'line-through text-slate-400' : '' ?>"><?= s((string)$t['titulo']) ?></p>
              <?php if (!empty($t['detalle'])): ?>
              <p class="text-[11.5px] text-secondary mt-0.5 whitespace-pre-line max-w-[420px]"><?= s((string)$t['detalle']) ?></p>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php if (!empty($t['listing_nombre'])): ?>
              <span class="inline-flex items-center gap-1 text-[12px] text-primary"><i data-lucide="map-pin" class="w-3 h-3 text-indigo-500"></i><?= s((string)$t['listing_nombre']) ?></span>
              <?php else: ?><span class="text-secondary text-xs">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php if (!empty($t['cuenta_nombre'])): ?>
              <p class="text-[12px] text-primary"><?= s((string)$t['cuenta_nombre']) ?></p>
              <?php if (!empty($t['cuenta_metodo'])): ?><div class="mt-0.5"><?= gb_type_chip((string)$t['cuenta_metodo'], gb_metodos_conexion()) ?></div><?php endif; ?>
              <?php else: ?><span class="text-secondary text-xs">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap"><?= gb_type_chip((string)$t['origen'], $origenes) ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= gb_badge($estadosTarea, (string)$t['estado']) ?></td>
            <td class="px-3 py-2 whitespace-nowrap text-[12px] text-secondary" title="<?= s(gb_datetime_es($t['created_at'])) ?>"><?= s(gb_ago($t['created_at'])) ?></td>
            <td class="px-3 py-2 whitespace-nowrap text-[12px] text-secondary"><?= s($t['fecha_aplicada'] ? gb_datetime_es($t['fecha_aplicada']) : '—') ?></td>
            <td class="px-3 py-2 text-right whitespace-nowrap">
              <?php if ($descartada): ?>
              <button type="button" onclick="gbTareaEstado(<?= $tid ?>, 'pendiente')" title="Reactivar tarea"
                      class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i></button>
              <?php else: ?>
              <button type="button" onclick="gbTareaEstado(<?= $tid ?>, 'descartada')" title="Descartar (no se aplicará)"
                      class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-amber-600 hover:border-amber-300"><i data-lucide="ban" class="w-3.5 h-3.5"></i></button>
              <?php endif; ?>
              <button type="button" onclick="gbTareaDelete(<?= $tid ?>, '<?= $tituloJs ?>')" title="Eliminar"
                      class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= gb_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gb-tareas-region', 'tareas') ?>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

echo gb_flash_toast($flash) . gb_saved_toast();
?>
<div data-module-root="google_bussines" x-data="{ nueva: false }" @gb-tarea-close.window="nueva = false">
  <style>[x-cloak]{display:none !important}</style>
  <?php
  echo gb_page_header('list-checks', 'Tareas pendientes',
      'Checklist de cambios pendientes de aplicar a mano en Google (conexiones manuales, radar y recomendaciones)',
      '<button type="button" @click="nueva = true; $nextTick(() => { var i = document.querySelector(\'#gb-tarea-form [name=titulo]\'); if (i) i.focus(); })"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-900 bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700 transition-colors">
         <i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva tarea</button>'
      . gb_export_menu('router.php?view=gb_tareas&action=tareas_export', $filtrosActuales));
  ?>

  <!-- Barra de búsqueda + filtros (FUERA de la región: no pierde el foco) -->
  <form id="gb-tareas-filters" hx-get="router.php?view=gb_tareas" hx-target="#gb-tareas-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="view" value="gb_tareas">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar tarea, ficha o conexión…"
             style="padding-left:2.25rem"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pr-3">
    </div>
    <select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <?php foreach ($estadosTarea as $k => $e): ?>
      <option value="<?= s($k) ?>" <?= $estadoGet === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="listing_id" class="rounded-lg border border-slate-300 px-2 py-1.5 text-[12.5px] max-w-[190px]">
      <option value="">Ficha: todas</option>
      <?php foreach ($fichas as $fid => $f): ?>
      <option value="<?= (int)$fid ?>" <?= $listingGet === (int)$fid ? 'selected' : '' ?>><?= s((string)$f['nombre']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="origen" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Origen: todos</option>
      <?php foreach ($origenes as $k => $o): ?>
      <option value="<?= s($k) ?>" <?= $origenGet === $k ? 'selected' : '' ?>><?= s($o['label']) ?></option>
      <?php endforeach; ?>
    </select>
    <?php if ($cuentaGet > 0): ?><input type="hidden" name="cuenta" value="<?= $cuentaGet ?>"><?php endif; ?>
  </form>

  <?= $regionHtml ?>

  <!-- ── Modal "Nueva tarea" ─────────────────────────────────────────────── -->
  <div x-show="nueva" x-cloak class="fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto"
       @keydown.escape.window="nueva = false">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-lg my-8" @click.outside="nueva = false">
      <div class="flex items-center justify-between px-5 py-3.5 border-b border-slate-100">
        <p class="text-[14px] font-bold text-primary flex items-center gap-2">
          <span class="w-8 h-8 rounded-lg bg-indigo-50 border border-indigo-100 flex items-center justify-center">
            <i data-lucide="list-plus" class="w-4 h-4 text-indigo-600"></i></span>
          Nueva tarea manual</p>
        <button type="button" @click="nueva = false" class="w-7 h-7 rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600 flex items-center justify-center">✕</button>
      </div>
      <form id="gb-tarea-form" class="p-5 space-y-3.5" autocomplete="off">
        <div>
          <?= gb_label('Título de la tarea', true) ?>
          <input type="text" name="titulo" maxlength="200" placeholder="p. ej. Actualizar horario de agosto en Google" class="<?= s(gb_input_cls([], 'titulo')) ?>">
          <p data-err-for="titulo" class="text-[11px] text-red-600 mt-1"></p>
        </div>
        <div>
          <?= gb_label('Detalle / checklist') ?>
          <textarea name="detalle" rows="3" placeholder="Qué hay que aplicar exactamente en la ficha de Google…" class="<?= s(gb_input_cls([], 'detalle')) ?>"></textarea>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <?= gb_label('Ficha') ?>
            <select name="listing_id" class="<?= s(gb_input_cls([], 'listing_id')) ?>">
              <option value="">— Sin ficha concreta —</option>
              <?php foreach ($fichas as $fid => $f): ?>
              <option value="<?= (int)$fid ?>"><?= s((string)$f['nombre']) ?></option>
              <?php endforeach; ?>
            </select>
            <p data-err-for="listing_id" class="text-[11px] text-red-600 mt-1"></p>
          </div>
          <div>
            <?= gb_label('Conexión') ?>
            <select name="cuenta_id" class="<?= s(gb_input_cls([], 'cuenta_id')) ?>">
              <option value="">— Derivar de la ficha —</option>
              <?php foreach ($cuentasRows as $c0): ?>
              <option value="<?= (int)$c0['id'] ?>"><?= s((string)$c0['nombre']) ?><?= $c0['metodo'] === 'manual' ? ' (manual)' : '' ?></option>
              <?php endforeach; ?>
            </select>
            <p data-err-for="cuenta_id" class="text-[11px] text-red-600 mt-1"></p>
          </div>
        </div>
        <div class="flex justify-end gap-2 pt-1">
          <button type="button" @click="nueva = false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700">
            <i data-lucide="save" class="w-3.5 h-3.5"></i>Añadir tarea</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?= gb_shared_js() ?>
<script data-fragment-script="gb-tareas">
(function () {
  if (window.__gbTareasInit) return;
  window.__gbTareasInit = true;

  var ACTION = function (a) { return 'router.php?view=gb_tareas&action=' + a; };

  // Checkbox aplicar/desaplicar (delegación: sobrevive a los swaps de HTMX)
  document.addEventListener('change', function (e) {
    var cb = e.target;
    if (!cb.matches || !cb.matches('.gb-tarea-check')) return;
    var id = cb.getAttribute('data-id');
    cb.disabled = true;
    gbPost(ACTION('tarea_toggle'), { id: id, estado: cb.checked ? 'aplicada' : 'pendiente' }, function (j) {
      gbReload('#gb-tareas-region');
    });
  });

  window.gbTareaEstado = function (id, estado) {
    gbPost(ACTION('tarea_toggle'), { id: id, estado: estado }, function (j) {
      if (j && j.ok !== false) gbReload('#gb-tareas-region');
    });
  };

  window.gbTareaDelete = function (id, titulo) {
    gbConfirm('Se eliminará definitivamente la tarea <strong>' + titulo + '</strong>. Si solo quieres apartarla sin borrarla, usa «Descartar».', function () {
      gbPost(ACTION('tarea_delete'), { id: id }, function (j) {
        if (j && j.ok !== false) gbReload('#gb-tareas-region');
      });
    }, { title: '¿Eliminar tarea?', okLabel: 'Sí, eliminar' });
  };

  // Alta manual (modal)
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || f.id !== 'gb-tarea-form') return;
    e.preventDefault();
    f.querySelectorAll('[data-err-for]').forEach(function (el) { el.textContent = ''; });
    gbPost(ACTION('tarea_save'), new FormData(f), function (j) {
      if (j && j.errors) {
        Object.keys(j.errors).forEach(function (k) {
          var el = f.querySelector('[data-err-for="' + k + '"]');
          if (el) el.textContent = j.errors[k];
        });
        return;
      }
      if (j && j.ok !== false) {
        f.reset();
        window.dispatchEvent(new CustomEvent('gb-tarea-close'));
        gbReload('#gb-tareas-region');
      }
    });
  });
})();
</script>
