<?php
/**
 * Grupo Huerta · Reformas — OBRAS (listado).
 * Nº OBR, nombre, cliente, tipo, fechas, % progreso (barra), estado y jefe de
 * obra. KPIs clicables (activas, % medio, retrasadas, contratado total,
 * incidencias abiertas). Filtros en vivo, orden, paginación, selección múltiple
 * (obra_bulk), export (obra_export) e informe de lecciones aprendidas
 * (inc_lecciones). Región #hue-proyectos-region re-renderizada por outerHTML.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
hue_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => hue_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (o.numero LIKE ? OR o.nombre LIKE ? OR c.name LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$est = (string)($_GET['est'] ?? '');
if (isset(hue_estados_obra()[$est])) {
    $where .= ' AND o.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . hue_estados_obra()[$est]['label']];
}
$tipo = (string)($_GET['tipo'] ?? '');
if (isset(hue_tipos_obra()[$tipo])) {
    $where .= ' AND o.tipo_obra = ?'; $params[] = $tipo;
    $chips[] = ['k' => 'tipo', 'label' => 'Tipo: ' . hue_tipos_obra()[$tipo]['label']];
}
$jefe = (int)($_GET['jefe'] ?? 0);
if ($jefe > 0) {
    $where .= ' AND o.jefe_obra_id = ?'; $params[] = $jefe;
    $stJ = $pdo->prepare('SELECT nombre FROM hue_trabajadores WHERE id = ?'); $stJ->execute([$jefe]);
    $chips[] = ['k' => 'jefe', 'label' => 'Jefe: ' . ($stJ->fetchColumn() ?: ('#' . $jefe))];
}
$retra = (string)($_GET['retra'] ?? '') === '1';
if ($retra) {
    $where .= " AND o.fecha_fin_prevista IS NOT NULL AND date(o.fecha_fin_prevista) < " . hue_sql_today($pdo) . " AND o.estado NOT IN ('terminada','entregada')";
    $chips[] = ['k' => 'retra', 'label' => 'Solo retrasadas'];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = hue_sort('numero', 'desc');
$sortMap = [
    'numero'   => 'o.numero', 'nombre' => 'o.nombre', 'cliente' => 'c.name',
    'tipo'     => 'o.tipo_obra', 'inicio' => 'o.fecha_inicio', 'fin' => 'o.fecha_fin_prevista',
    'progreso' => 'o.progreso_pct', 'estado' => 'o.estado', 'contratado' => 'o.importe_contratado',
];
$orderBy = ($sortMap[$sortCol] ?? 'o.numero') . ' ' . $sortDir;

$perPage = hue_per_page();
$countSt = $pdo->prepare("SELECT COUNT(*) FROM hue_obras o LEFT JOIN clients c ON c.id = o.client_id WHERE $where");
$countSt->execute($params);
$total = (int)$countSt->fetchColumn();
[$page, $lastPage, $offset] = hue_paginate($total, $perPage);

$st = $pdo->prepare("SELECT o.*, c.name AS cliente, t.nombre AS jefe_nombre,
                            (SELECT COUNT(*) FROM hue_incidencias i WHERE i.obra_id = o.id AND i.estado IN ('abierta','en_curso')) AS inc_abiertas
                       FROM hue_obras o
                       LEFT JOIN clients c ON c.id = o.client_id
                       LEFT JOIN hue_trabajadores t ON t.id = o.jefe_obra_id
                      WHERE $where ORDER BY $orderBy, o.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kActivas   = (int)$pdo->query("SELECT COUNT(*) FROM hue_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetchColumn();
$kProgMedio = (float)$pdo->query("SELECT AVG(progreso_pct) FROM hue_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetchColumn();
$kRetra     = (int)$pdo->query("SELECT COUNT(*) FROM hue_obras WHERE fecha_fin_prevista IS NOT NULL AND date(fecha_fin_prevista) < " . hue_sql_today($pdo) . " AND estado NOT IN ('terminada','entregada')")->fetchColumn();
$kContrat   = (float)$pdo->query("SELECT COALESCE(SUM(importe_contratado),0) FROM hue_obras")->fetchColumn();
$kIncid     = (int)$pdo->query("SELECT COUNT(*) FROM hue_incidencias WHERE ambito='obra' AND estado IN ('abierta','en_curso')")->fetchColumn();

// Opciones de jefe de obra para el filtro
$jefes = $pdo->query("SELECT id, nombre FROM hue_trabajadores WHERE estado='activo' ORDER BY es_jefe_obra DESC, nombre")->fetchAll();

ob_start(); ?>
<div id="hue-proyectos-region" data-url="<?= s($urlFn()) ?>">
  <?= hue_kpis([
      ['label' => 'Obras activas', 'value' => $kActivas, 'color' => 'blue', 'icon' => 'hard-hat', 'url' => $urlFn(['est' => 'ejecucion', 'p' => 1], ['q'])],
      ['label' => '% progreso medio', 'value' => hue_pct($kProgMedio, 1), 'color' => 'indigo', 'icon' => 'gauge'],
      ['label' => 'Retrasadas', 'value' => $kRetra, 'color' => 'rose', 'icon' => 'alarm-clock', 'url' => $urlFn(['retra' => '1', 'p' => 1], ['q'])],
      ['label' => 'Contratado total', 'value' => hue_money($kContrat), 'color' => 'emerald', 'icon' => 'file-signature'],
      ['label' => 'Incidencias abiertas', 'value' => $kIncid, 'color' => 'amber', 'icon' => 'triangle-alert'],
  ], '#hue-proyectos-region', 'outerHTML') ?>

  <?= hue_chips($chips, $urlFn, '#hue-proyectos-region', 'router.php?view=hue_proyectos') ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <th class="px-3 py-2 w-8"><input type="checkbox" data-hue-check-all class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>"></th>
        <?= hue_th('numero', 'Nº / Obra', $sortCol, $sortDir, $urlFn, '#hue-proyectos-region') ?>
        <?= hue_th('cliente', 'Cliente', $sortCol, $sortDir, $urlFn, '#hue-proyectos-region') ?>
        <?= hue_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#hue-proyectos-region') ?>
        <?= hue_th('inicio', 'Inicio', $sortCol, $sortDir, $urlFn, '#hue-proyectos-region') ?>
        <?= hue_th('fin', 'Fin previsto', $sortCol, $sortDir, $urlFn, '#hue-proyectos-region') ?>
        <?= hue_th('progreso', 'Progreso', $sortCol, $sortDir, $urlFn, '#hue-proyectos-region') ?>
        <?= hue_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#hue-proyectos-region') ?>
        <?= hue_th_plain('Jefe de obra') ?>
        <?= hue_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo hue_empty(10, 'No hay obras que coincidan con los filtros.', 'hard-hat'); ?>
        <?php foreach ($rows as $r):
            $retrasada = !empty($r['fecha_fin_prevista']) && strtotime($r['fecha_fin_prevista']) < strtotime(date('Y-m-d')) && !in_array($r['estado'], ['terminada', 'entregada'], true);
            $detUrl = 'router.php?view=hue_proyecto_detalle&id=' . (int)$r['id'];
        ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2"><input type="checkbox" class="hue-row-check <?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>" value="<?= (int)$r['id'] ?>"></td>
          <td class="px-3 py-2">
            <a href="<?= s($detUrl) ?>" hx-get="<?= s($detUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-semibold text-indigo-700 hover:underline"><?= s($r['numero']) ?></a>
            <div class="text-[12px] text-primary truncate max-w-[220px]"><?= s($r['nombre']) ?></div>
            <?php if (!empty($r['inc_abiertas'])): ?><span class="text-[10.5px] text-amber-600 font-semibold"><i data-lucide="triangle-alert" class="w-3 h-3 inline"></i> <?= (int)$r['inc_abiertas'] ?> incid.</span><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= s($r['cliente'] ?? '—') ?></td>
          <td class="px-3 py-2"><?= hue_type_chip($r['tipo_obra']) ?></td>
          <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= s(hue_date_es($r['fecha_inicio']) ?: '—') ?></td>
          <td class="px-3 py-2 whitespace-nowrap <?= $retrasada ? 'text-rose-600 font-semibold' : 'text-secondary' ?>">
            <?= s(hue_date_es($r['fecha_fin_prevista']) ?: '—') ?>
            <?php if ($retrasada): ?><i data-lucide="alarm-clock" class="w-3 h-3 inline"></i><?php endif; ?>
          </td>
          <td class="px-3 py-2 min-w-[120px]">
            <?php $pg = max(0, min(100, (float)$r['progreso_pct'])); ?>
            <div class="flex items-center gap-1.5">
              <div class="flex-1 h-2 rounded-full bg-slate-100 overflow-hidden">
                <div class="h-full rounded-full <?= $pg >= 100 ? 'bg-emerald-500' : 'bg-indigo-500' ?>" style="width:<?= $pg ?>%"></div>
              </div>
              <span class="text-[11px] font-semibold text-secondary w-9 text-right"><?= hue_pct($pg, 0) ?></span>
            </div>
          </td>
          <td class="px-3 py-2"><?= hue_badge(hue_estados_obra(), $r['estado']) ?></td>
          <td class="px-3 py-2 whitespace-nowrap">
            <?php if (!empty($r['jefe_nombre'])): ?>
              <span class="inline-flex items-center gap-1.5"><?= hue_avatar((string)$r['jefe_nombre'], 'w-6 h-6') ?><span class="text-[12px]"><?= s($r['jefe_nombre']) ?></span></span>
            <?php else: ?><span class="text-secondary text-xs">Sin asignar</span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a href="<?= s($detUrl) ?>" hx-get="<?= s($detUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" title="Ver panel" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="eye" class="w-3.5 h-3.5"></i></a>
            <a href="router.php?view=hue_proyecto_form&id=<?= (int)$r['id'] ?>" hx-get="router.php?view=hue_proyecto_form&id=<?= (int)$r['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" title="Editar" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></a>
            <button type="button" onclick="hueObraDelete(<?= (int)$r['id'] ?>, '<?= s(addslashes($r['numero'])) ?>')" title="Eliminar" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= hue_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#hue-proyectos-region', 'obras') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('hard-hat', 'Obras', 'Obras de reforma: cronograma, tareas, subcontratas, incidencias y costes',
        hue_btn('router.php?view=hue_proyecto_form&nuevo=1', 'plus', 'Nueva obra')
        . '<a href="router.php?view=hue_proyectos&action=inc_lecciones&format=pdf" hx-boost="false" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50"><i data-lucide="graduation-cap" class="w-3.5 h-3.5"></i>Lecciones aprendidas</a>'
        . hue_export_menu('router.php?view=hue_proyectos&action=obra_export', ['q' => $q, 'est' => $est, 'tipo' => $tipo, 'jefe' => $jefe])) ?>

  <form hx-get="router.php?view=hue_proyectos" hx-target="#hue-proyectos-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <input name="q" value="<?= s($q) ?>" placeholder="Buscar nº, obra o cliente…" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> min-w-[220px]">
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (hue_estados_obra() as $k => $v): ?><option value="<?= $k ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los tipos</option>
      <?php foreach (hue_tipos_obra() as $k => $v): ?><option value="<?= $k ?>" <?= $tipo === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="jefe" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todos los jefes de obra</option>
      <?php foreach ($jefes as $j): ?><option value="<?= (int)$j['id'] ?>" <?= $jefe === (int)$j['id'] ? 'selected' : '' ?>><?= s($j['nombre']) ?></option><?php endforeach; ?>
    </select>
    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-1.5"><input type="checkbox" name="retra" value="1" <?= $retra ? 'checked' : '' ?> class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>"> Solo retrasadas</label>
  </form>

  <?= $region ?>

  <!-- Barra de selección múltiple -->
  <div id="hue-bulk-bar" class="hidden fixed bottom-4 left-1/2 -translate-x-1/2 z-[300] bg-slate-900 text-white rounded-xl shadow-2xl px-4 py-2.5 flex items-center gap-3">
    <span class="text-[12.5px]"><span id="hue-bulk-count">0</span> seleccionadas</span>
    <select id="hue-bulk-estado" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="">Cambiar estado a…</option>
      <?php foreach (hue_estados_obra() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <button type="button" onclick="hueObraBulk()" class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-[12px] font-semibold">Aplicar</button>
  </div>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-proyectos">
(function () {
  if (window.__goProyectosInit) return; window.__goProyectosInit = true;
  window.hueObraDelete = function (id, numero) {
    hueConfirm('Se eliminará la obra <strong>' + numero + '</strong> y todos sus datos de ejecución (cronograma, tareas, subcontratas, documentos, incidencias y costes). Esta acción no se puede deshacer.', function () {
      huePost('router.php?view=hue_proyectos&action=obra_delete', { id: id }, function (j) {
        if (j && j.ok !== false) hueReload('#hue-proyectos-region');
      });
    }, { title: '¿Eliminar obra?' });
  };
  window.hueObraBulk = function () {
    var ids = hueSelectedIds();
    if (!ids.length) { hueToast('Selecciona al menos una obra.', 'error'); return; }
    var estado = document.getElementById('hue-bulk-estado').value;
    if (!estado) { hueToast('Elige un estado de destino.', 'error'); return; }
    huePost('router.php?view=hue_proyectos&action=obra_bulk', { ids: ids, op: 'estado', estado: estado }, function (j) {
      if (j && j.ok !== false) hueReload('#hue-proyectos-region');
    });
  };
})();
</script>
