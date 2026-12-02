<?php
/**
 * NEX Obras · gob_obras · Proyectos y obras — listado (D3).
 * Nº OBR, nombre, cliente, tipo, fechas, % progreso (barra), estado y jefe de
 * obra. KPIs clicables (activas, % medio, retrasadas, contratado total,
 * incidencias abiertas). Filtros en vivo, orden, paginación, selección múltiple
 * (obra_bulk), export (obra_export) e informe de lecciones aprendidas
 * (inc_lecciones). Región #gobo-proyectos-region re-renderizada por outerHTML.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$hasTrab  = gob_table_exists($pdo, 'gob_trabajadores'); // degradación: módulo RRHH opcional
$joinJefe = $hasTrab ? ' LEFT JOIN gob_trabajadores t ON t.id = o.jefe_obra_id' : '';
$selJefe  = $hasTrab ? 't.nombre AS jefe_nombre' : 'NULL AS jefe_nombre';

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (o.numero LIKE ? OR o.nombre LIKE ? OR c.name LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$est = (string)($_GET['est'] ?? '');
if (isset(gobo_estados_obra()[$est])) {
    $where .= ' AND o.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . gobo_estados_obra()[$est]['label']];
}
$tipo = (string)($_GET['tipo'] ?? '');
if (isset(gob_tipos_obra()[$tipo])) {
    $where .= ' AND o.tipo_obra = ?'; $params[] = $tipo;
    $chips[] = ['k' => 'tipo', 'label' => 'Tipo: ' . gob_tipos_obra()[$tipo]['label']];
}
$jefe = (int)($_GET['jefe'] ?? 0);
if ($jefe > 0) {
    $where .= ' AND o.jefe_obra_id = ?'; $params[] = $jefe;
    $jefeNombre = '';
    if ($hasTrab) {
        try { $stJ = $pdo->prepare('SELECT nombre FROM gob_trabajadores WHERE id = ?'); $stJ->execute([$jefe]); $jefeNombre = (string)$stJ->fetchColumn(); } catch (Throwable $e) {}
    }
    $chips[] = ['k' => 'jefe', 'label' => 'Jefe: ' . ($jefeNombre ?: ('#' . $jefe))];
}
$retra = (string)($_GET['retra'] ?? '') === '1';
if ($retra) {
    $where .= " AND o.fecha_fin_prevista IS NOT NULL AND date(o.fecha_fin_prevista) < " . gob_sql_today($pdo) . " AND o.estado NOT IN ('terminada','entregada')";
    $chips[] = ['k' => 'retra', 'label' => 'Solo retrasadas'];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('numero', 'desc');
$sortMap = [
    'numero'   => 'o.numero', 'nombre' => 'o.nombre', 'cliente' => 'c.name',
    'tipo'     => 'o.tipo_obra', 'inicio' => 'o.fecha_inicio', 'fin' => 'o.fecha_fin_prevista',
    'progreso' => 'o.progreso_pct', 'estado' => 'o.estado', 'contratado' => 'o.importe_contratado',
];
$orderBy = ($sortMap[$sortCol] ?? 'o.numero') . ' ' . $sortDir;

$perPage = gob_per_page();
$countSt = $pdo->prepare("SELECT COUNT(*) FROM gob_obras o LEFT JOIN clients c ON c.id = o.client_id WHERE $where");
$countSt->execute($params);
$total = (int)$countSt->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);

$st = $pdo->prepare("SELECT o.*, c.name AS cliente, $selJefe,
                            (SELECT COUNT(*) FROM gob_incidencias i WHERE i.obra_id = o.id AND i.estado IN ('abierta','en_curso')) AS inc_abiertas
                       FROM gob_obras o
                       LEFT JOIN clients c ON c.id = o.client_id$joinJefe
                      WHERE $where ORDER BY $orderBy, o.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kActivas   = (int)$pdo->query("SELECT COUNT(*) FROM gob_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetchColumn();
$kProgMedio = (float)$pdo->query("SELECT AVG(progreso_pct) FROM gob_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetchColumn();
$kRetra     = (int)$pdo->query("SELECT COUNT(*) FROM gob_obras WHERE fecha_fin_prevista IS NOT NULL AND date(fecha_fin_prevista) < " . gob_sql_today($pdo) . " AND estado NOT IN ('terminada','entregada')")->fetchColumn();
$kContrat   = (float)$pdo->query("SELECT COALESCE(SUM(importe_contratado),0) FROM gob_obras")->fetchColumn();
$kIncid     = (int)$pdo->query("SELECT COUNT(*) FROM gob_incidencias WHERE ambito='obra' AND estado IN ('abierta','en_curso')")->fetchColumn();

// Opciones de jefe de obra para el filtro ([] sin el módulo RRHH: el select se oculta)
$jefes = [];
if ($hasTrab) {
    try { $jefes = $pdo->query("SELECT id, nombre FROM gob_trabajadores WHERE estado='activo' ORDER BY es_jefe_obra DESC, nombre")->fetchAll(); } catch (Throwable $e) {}
}

ob_start(); ?>
<div id="gobo-proyectos-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobo-guide-kpis"><?= gob_kpis([
      ['label' => 'Obras activas', 'value' => $kActivas, 'color' => 'blue', 'icon' => 'hard-hat', 'url' => $urlFn(['est' => 'ejecucion', 'p' => 1], ['q'])],
      ['label' => '% progreso medio', 'value' => gob_pct($kProgMedio, 1), 'color' => 'indigo', 'icon' => 'gauge'],
      ['label' => 'Retrasadas', 'value' => $kRetra, 'color' => 'rose', 'icon' => 'alarm-clock', 'url' => $urlFn(['retra' => '1', 'p' => 1], ['q'])],
      ['label' => 'Contratado total', 'value' => gob_money($kContrat), 'color' => 'emerald', 'icon' => 'file-signature'],
      ['label' => 'Incidencias abiertas', 'value' => $kIncid, 'color' => 'amber', 'icon' => 'triangle-alert'],
  ], '#gobo-proyectos-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#gobo-proyectos-region', 'router.php?view=gobo_proyectos') ?>

  <div id="gobo-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <th class="px-3 py-2 w-8"><input type="checkbox" data-gob-check-all class="w-3.5 h-3.5 rounded border-slate-300"></th>
        <?= gob_th('numero', 'Nº / Obra', $sortCol, $sortDir, $urlFn, '#gobo-proyectos-region') ?>
        <?= gob_th('cliente', 'Cliente', $sortCol, $sortDir, $urlFn, '#gobo-proyectos-region') ?>
        <?= gob_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#gobo-proyectos-region') ?>
        <?= gob_th('inicio', 'Inicio', $sortCol, $sortDir, $urlFn, '#gobo-proyectos-region') ?>
        <?= gob_th('fin', 'Fin previsto', $sortCol, $sortDir, $urlFn, '#gobo-proyectos-region') ?>
        <?= gob_th('progreso', 'Progreso', $sortCol, $sortDir, $urlFn, '#gobo-proyectos-region') ?>
        <?= gob_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#gobo-proyectos-region') ?>
        <?= gob_th_plain('Jefe de obra') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(10, 'No hay obras que coincidan con los filtros.', 'hard-hat'); ?>
        <?php foreach ($rows as $r):
            $retrasada = !empty($r['fecha_fin_prevista']) && strtotime($r['fecha_fin_prevista']) < strtotime(date('Y-m-d')) && !in_array($r['estado'], ['terminada', 'entregada'], true);
            $detUrl = 'router.php?view=gobo_proyecto_detalle&id=' . (int)$r['id'];
        ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2"><input type="checkbox" class="gob-row-check w-3.5 h-3.5 rounded border-slate-300" value="<?= (int)$r['id'] ?>"></td>
          <td class="px-3 py-2">
            <a href="<?= s($detUrl) ?>" hx-get="<?= s($detUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-semibold text-indigo-700 hover:underline"><?= s($r['numero']) ?></a>
            <div class="text-[12px] text-primary truncate max-w-[220px]"><?= s($r['nombre']) ?></div>
            <?php if (!empty($r['inc_abiertas'])): ?><span class="text-[10.5px] text-amber-600 font-semibold"><i data-lucide="triangle-alert" class="w-3 h-3 inline"></i> <?= (int)$r['inc_abiertas'] ?> incid.</span><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= s($r['cliente'] ?? '—') ?></td>
          <td class="px-3 py-2"><?= gob_type_chip($r['tipo_obra']) ?></td>
          <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= s(gob_date_es($r['fecha_inicio']) ?: '—') ?></td>
          <td class="px-3 py-2 whitespace-nowrap <?= $retrasada ? 'text-rose-600 font-semibold' : 'text-secondary' ?>">
            <?= s(gob_date_es($r['fecha_fin_prevista']) ?: '—') ?>
            <?php if ($retrasada): ?><i data-lucide="alarm-clock" class="w-3 h-3 inline"></i><?php endif; ?>
          </td>
          <td class="px-3 py-2 min-w-[120px]">
            <?php $pg = max(0, min(100, (float)$r['progreso_pct'])); ?>
            <div class="flex items-center gap-1.5">
              <div class="flex-1 h-2 rounded-full bg-slate-100 overflow-hidden">
                <div class="h-full rounded-full <?= $pg >= 100 ? 'bg-emerald-500' : 'bg-indigo-500' ?>" style="width:<?= $pg ?>%"></div>
              </div>
              <span class="text-[11px] font-semibold text-secondary w-9 text-right"><?= gob_pct($pg, 0) ?></span>
            </div>
          </td>
          <td class="px-3 py-2"><?= gob_badge(gobo_estados_obra(), $r['estado']) ?></td>
          <td class="px-3 py-2 whitespace-nowrap">
            <?php if (!empty($r['jefe_nombre'])): ?>
              <span class="inline-flex items-center gap-1.5"><?= gob_avatar((string)$r['jefe_nombre'], 'w-6 h-6') ?><span class="text-[12px]"><?= s($r['jefe_nombre']) ?></span></span>
            <?php else: ?><span class="text-secondary text-xs">Sin asignar</span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a href="<?= s($detUrl) ?>" hx-get="<?= s($detUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" title="Ver panel" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="eye" class="w-3.5 h-3.5"></i></a>
            <a<?= gob_nav_attrs('router.php?view=gobo_proyecto_form&id=' . (int)$r['id']) ?> title="Editar" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></a>
            <button type="button" onclick="goboObraDelete(<?= (int)$r['id'] ?>, '<?= s(addslashes($r['numero'])) ?>')" title="Eliminar" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gobo-proyectos-region', 'obras') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_obras" x-ignore x-data="goboProyectosUI()">
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('hard-hat', 'Obras y proyectos', 'Ejecución de obra: cronograma, tareas, subcontratas, incidencias y costes',
        '<span id="gobo-guide-nueva">' . gob_btn('router.php?view=gobo_proyecto_form&nuevo=1', 'plus', 'Nueva obra') . '</span>'
        . '<button type="button" id="gobo-guide-alertas" @click="openAlertas()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50"><i data-lucide="alarm-clock" class="w-3.5 h-3.5"></i>Plazos próximos a vencer</button>'
        . '<a id="gobo-guide-lecciones" href="router.php?view=gobo_proyectos&action=gobo_inc_lecciones&format=pdf" hx-boost="false" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50"><i data-lucide="graduation-cap" class="w-3.5 h-3.5"></i>Lecciones aprendidas</a>'
        . '<span id="gobo-guide-export">' . gob_export_menu('router.php?view=gobo_proyectos&action=gobo_obra_export', ['q' => $q, 'est' => $est, 'tipo' => $tipo, 'jefe' => $jefe]) . '</span>'
        . gobo_guide_button('proyectos')) ?>
  <div id="gobo-guide-gear" class="flex justify-end -mt-2 mb-3"><?= gob_catalog_gear('gob_obras') ?></div>

  <form id="gobo-guide-filtros" hx-get="router.php?view=gobo_proyectos" hx-target="#gobo-proyectos-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <input name="q" value="<?= s($q) ?>" placeholder="Buscar nº, obra o cliente…" class="px-3 py-1.5 rounded-lg border border-slate-300 text-[13px] min-w-[220px]">
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (gobo_estados_obra() as $k => $v): ?><option value="<?= $k ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los tipos</option>
      <?php foreach (gob_tipos_obra() as $k => $v): ?><option value="<?= $k ?>" <?= $tipo === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <?php if ($jefes): ?>
    <select name="jefe" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todos los jefes de obra</option>
      <?php foreach ($jefes as $j): ?><option value="<?= (int)$j['id'] ?>" <?= $jefe === (int)$j['id'] ? 'selected' : '' ?>><?= s($j['nombre']) ?></option><?php endforeach; ?>
    </select>
    <?php endif; ?>
    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-1.5"><input type="checkbox" name="retra" value="1" <?= $retra ? 'checked' : '' ?> class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?> w-3.5 h-3.5"> Solo retrasadas</label>
  </form>

  <?= $region ?>

  <!-- Barra de selección múltiple -->
  <div id="gob-bulk-bar" class="hidden fixed bottom-4 left-1/2 -translate-x-1/2 z-[300] bg-slate-900 text-white rounded-xl shadow-2xl px-4 py-2.5 flex items-center gap-3">
    <span class="text-[12.5px]"><span id="gob-bulk-count">0</span> seleccionadas</span>
    <select id="gobo-bulk-estado" class="text-[12px] rounded-lg border-0 bg-slate-700 text-white px-2 py-1.5">
      <option value="">Cambiar estado a…</option>
      <?php foreach (gobo_estados_obra() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <button type="button" onclick="goboObraBulk()" class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-[12px] font-semibold">Aplicar</button>
  </div>

  <!-- Plazos próximos a vencer (bajo demanda) -->
  <div x-show="alertOpen" x-cloak class="fixed inset-0 z-[300] bg-slate-900/50 flex items-center justify-center p-4" @click.self="alertOpen=false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-2xl w-full p-5 max-h-[85vh] flex flex-col">
      <h3 class="text-[14px] font-bold text-slate-900 mb-1 flex items-center gap-1.5"><i data-lucide="alarm-clock" class="w-4 h-4 text-rose-500"></i>Plazos próximos a vencer</h3>
      <p class="text-[12px] text-slate-500 mb-3">Obras con fin previsto en los próximos <span x-text="alertDias"></span> días (incluye ya vencidas), excluidas terminadas/entregadas.</p>
      <div class="overflow-y-auto flex-1 -mx-1 px-1">
        <template x-if="alertLoading"><p class="text-[12px] text-slate-400 py-6 text-center">Cargando…</p></template>
        <template x-if="!alertLoading && alertRows.length === 0"><p class="text-[12px] text-slate-400 py-6 text-center">Ninguna obra en riesgo de plazo ahora mismo.</p></template>
        <div class="space-y-1.5" x-show="!alertLoading && alertRows.length">
          <template x-for="row in alertRows" :key="row.id">
            <a :href="row.url" hx-boost="false" class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg border hover:bg-slate-50" :class="row.vencida ? 'bg-rose-50 border-rose-200' : 'border-slate-200'">
              <div class="min-w-0">
                <p class="text-[12.5px] font-semibold text-slate-900 truncate"><span x-text="row.numero"></span> · <span x-text="row.nombre"></span></p>
                <p class="text-[10.5px] text-slate-400 truncate" x-text="row.cliente"></p>
              </div>
              <div class="text-right shrink-0">
                <p class="text-[12px] font-semibold" x-text="row.fecha_fin"></p>
                <p class="text-[10.5px] font-semibold" :class="row.vencida ? 'text-rose-600' : 'text-amber-600'">
                  <span x-text="row.vencida ? ('Vencida hace ' + Math.abs(row.dias) + ' días') : (row.dias + ' días restantes')"></span>
                </p>
                <p class="text-[10.5px] text-slate-400"><span x-text="row.progreso"></span>% progreso</p>
              </div>
            </a>
          </template>
        </div>
      </div>
      <div class="flex justify-end mt-4"><button type="button" @click="alertOpen=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cerrar</button></div>
    </div>
  </div>
</div>
<?= gob_shared_js() ?>
<script data-fragment-script="gobo-guide-steps-proyectos">
window.goboGuideSteps = window.goboGuideSteps || {};
window.goboGuideSteps.proyectos = [
  { sel: null, title: 'Obras y proyectos', text: 'Aquí gestionas todas las obras y su ejecución completa: cronograma, tareas, subcontratas, documentos, incidencias y coste real. Cada fila es una obra con acceso directo a su ficha.' },
  { sel: '#gobo-guide-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Cinco métricas en vivo: obras activas, % de progreso medio, obras retrasadas, importe total contratado e incidencias abiertas. Haz clic en «Obras activas» o «Retrasadas» para filtrar la tabla automáticamente por ese criterio.' },
  { sel: '#gobo-guide-filtros', title: 'Buscador y filtros', text: 'Busca por número de obra, nombre o cliente, y combina con estado, tipo de obra, jefe de obra (si tienes el módulo de RRHH) y la casilla «Solo retrasadas». Los resultados se actualizan solos, sin recargar la página.' },
  { sel: '#gobo-guide-tabla', title: 'Listado de obras', text: 'Cada columna es ordenable haciendo clic en su cabecera. La barra de progreso se calcula desde el cronograma de cada obra y el icono de reloj indica que va retrasada sobre su fecha fin prevista.' },
  { sel: '#gobo-guide-tabla tbody tr:first-child td:last-child', title: 'Acciones de la fila', text: 'El icono del ojo abre la ficha completa de la obra, el lápiz edita sus datos generales y la papelera la elimina junto con TODO su cronograma, tareas, subcontratas, documentos, incidencias y costes: esta acción no se puede deshacer.' },
  { sel: '#gob-bulk-bar', title: 'Selección múltiple', text: 'Marca varias obras con las casillas de la izquierda de la tabla: aparecerá esta barra flotante para cambiar el estado a todas a la vez, por ejemplo pasar un lote de «planificación» a «ejecución».' },
  { sel: '#gobo-guide-nueva', title: 'Nueva obra', text: 'Da de alta una obra manualmente. Si además tienes el módulo de Presupuestos, una obra también puede crearse automáticamente al aceptar un presupuesto, ya con el importe contratado y el presupuesto de origen enlazados.' },
  { sel: '#gobo-guide-alertas', title: 'Plazos próximos a vencer', text: 'Abre un listado de obras cuya fecha fin prevista vence pronto (o ya venció), excluyendo las terminadas o entregadas. Útil para anticipar retrasos antes de que se marquen en rojo en la tabla.' },
  { sel: '#gobo-guide-lecciones', title: 'Lecciones aprendidas', text: 'Genera un informe en PDF con las incidencias registradas en todas las obras: pensado para revisar qué salió mal (y por qué) al cerrar cada proyecto, y mejorar en los siguientes.' },
  { sel: '#gobo-guide-export', title: 'Exportar', text: 'Descarga el listado de obras, con los filtros que tengas aplicados, en Excel o PDF, eligiendo además el periodo de fechas.' },
  { sel: '#gobo-guide-gear', title: 'Configuración del módulo', text: 'El engranaje abre los ajustes internos de Obras y proyectos: catálogos, integraciones con otros módulos y opciones avanzadas.' }
];
</script>
<?= gobo_guide_engine_js() ?>
<script data-fragment-script="gobo-proyectos">
(function () {
  if (window.__goboProyectosInit) return; window.__goboProyectosInit = true;
  window.goboProyectosUI = function () {
    return {
      alertOpen: false, alertLoading: false, alertRows: [], alertDias: 30,
      openAlertas: function () {
        var self = this;
        this.alertOpen = true; this.alertLoading = true; this.alertRows = [];
        fetch('router.php?view=gobo_proyectos&action=gobo_obra_alertas', { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            self.alertLoading = false;
            self.alertRows = (j && j.rows) || [];
            if (j && j.dias) self.alertDias = j.dias;
          })
          .catch(function () { self.alertLoading = false; gobToast('No se pudo cargar el listado de plazos.', 'error'); });
      }
    };
  };
  window.goboObraDelete = function (id, numero) {
    gobConfirm('Se eliminará la obra <strong>' + numero + '</strong> y todos sus datos de ejecución (cronograma, tareas, subcontratas, documentos, incidencias y costes). Esta acción no se puede deshacer.', function () {
      gobPost('router.php?view=gobo_proyectos&action=gobo_obra_delete', { id: id }, function (j) {
        if (j && j.ok !== false) gobReload('#gobo-proyectos-region');
      });
    }, { title: '¿Eliminar obra?' });
  };
  window.goboObraBulk = function () {
    var ids = gobSelectedIds();
    if (!ids.length) { gobToast('Selecciona al menos una obra.', 'error'); return; }
    var estado = document.getElementById('gobo-bulk-estado').value;
    if (!estado) { gobToast('Elige un estado de destino.', 'error'); return; }
    gobPost('router.php?view=gobo_proyectos&action=gobo_obra_bulk', { ids: ids, op: 'estado', estado: estado }, function (j) {
      if (j && j.ok !== false) gobReload('#gobo-proyectos-region');
    });
  };
})();
// Registro/reparación del componente Alpine: el shell ejecuta este script
// DESPUÉS de insertar el fragmento, cuando Alpine ya ha evaluado el x-data.
if (window.gobAlpine) gobAlpine('goboProyectosUI');
</script>
