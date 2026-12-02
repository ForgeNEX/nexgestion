<?php
/**
 * FLOTA · Panel de inventario (flota_panel).
 * Listado dual tabla ⇄ tarjetas (toggle Alpine persistido en localStorage
 * `flVista`), KPIs clicables (stock, disponibles, reservados, vendidos del mes,
 * valor del stock), búsqueda en tiempo real (matrícula/marca/modelo/cliente),
 * filtros (estado, marca, rango de fecha de alta, rango de precio), orden por
 * columnas, paginación y chips. Selector rápido de estado por fila (flPost →
 * vehiculo_estado) y eliminación con confirmación (vehiculo_delete, soft delete).
 * ?partial=table re-renderiza solo #fl-panel-region (la búsqueda no pierde foco).
 * Cross-links entrantes soportados: ?estado=<clave|id>, ?q=, ?marca=, ?vm=YYYY-MM.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
fl_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$pdo     = $GLOBALS['pdo'];

$estados     = fl_estados();
$estVendido  = fl_estado_by_clave('vendido');
$estBaja     = fl_estado_by_clave('baja');
$fueraStock  = array_map('intval', array_filter([$estVendido['id'] ?? null, $estBaja['id'] ?? null]));

$urlFn = fn(array $over = [], array $remove = []) => fl_qs(['partial' => 'table'] + $over, $remove);

// ── Filtros → WHERE + chips (SIEMPRE deleted_at IS NULL) ─────────────────────
$where = 'v.deleted_at IS NULL'; $params = []; $chips = [];

// Los KPIs se calculan sobre el MISMO resultado filtrado (búsqueda, marca,
// fechas de alta, precio), pero sin `estado` ni `vm`: cada KPI impone su propio
// estado/mes de venta. Así «Disponibles» con marca=BMW cuenta BMW disponibles.
$kpiWhere = 'v.deleted_at IS NULL'; $kpiParams = [];

$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (v.matricula LIKE ? OR v.marca LIKE ? OR v.modelo LIKE ? OR c.name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
    $kpiWhere .= ' AND (v.matricula LIKE ? OR v.marca LIKE ? OR v.modelo LIKE ? OR c.name LIKE ?)';
    array_push($kpiParams, "%$q%", "%$q%", "%$q%", "%$q%");
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
// Estado entrante por clave ('disponible') o por id numérico
$estadoGet = trim((string)($_GET['estado'] ?? ''));
$estadoRow = null;
if ($estadoGet !== '') {
    $estadoRow = ctype_digit($estadoGet) ? fl_estado((int)$estadoGet) : fl_estado_by_clave($estadoGet);
    if ($estadoRow) {
        $where .= ' AND v.estado_id = ?'; $params[] = (int)$estadoRow['id'];
        $chips[] = ['k' => 'estado', 'label' => 'Estado: ' . $estadoRow['nombre']];
    }
}
$marca = trim((string)($_GET['marca'] ?? ''));
if ($marca !== '') {
    $where .= ' AND v.marca = ?'; $params[] = $marca;
    $kpiWhere .= ' AND v.marca = ?'; $kpiParams[] = $marca;
    $chips[] = ['k' => 'marca', 'label' => 'Marca: ' . $marca];
}
$fa = trim((string)($_GET['fa'] ?? ''));
if ($fa !== '') {
    $where .= ' AND v.fecha_alta >= ?'; $params[] = $fa;
    $kpiWhere .= ' AND v.fecha_alta >= ?'; $kpiParams[] = $fa;
    $chips[] = ['k' => 'fa', 'label' => 'Alta desde ' . fl_date_es($fa)];
}
$fh = trim((string)($_GET['fh'] ?? ''));
if ($fh !== '') {
    $where .= ' AND v.fecha_alta <= ?'; $params[] = $fh;
    $kpiWhere .= ' AND v.fecha_alta <= ?'; $kpiParams[] = $fh;
    $chips[] = ['k' => 'fh', 'label' => 'Alta hasta ' . fl_date_es($fh)];
}
$pmin = fl_dec($_GET['pmin'] ?? '');
if ($pmin !== null) {
    $where .= ' AND v.precio_venta >= ?'; $params[] = $pmin;
    $kpiWhere .= ' AND v.precio_venta >= ?'; $kpiParams[] = $pmin;
    $chips[] = ['k' => 'pmin', 'label' => 'Precio ≥ ' . fl_money($pmin)];
}
$pmax = fl_dec($_GET['pmax'] ?? '');
if ($pmax !== null) {
    $where .= ' AND v.precio_venta <= ?'; $params[] = $pmax;
    $kpiWhere .= ' AND v.precio_venta <= ?'; $kpiParams[] = $pmax;
    $chips[] = ['k' => 'pmax', 'label' => 'Precio ≤ ' . fl_money($pmax)];
}
// Mes de venta (KPI «Vendidos este mes» → estado=vendido&vm=YYYY-MM)
$vm = trim((string)($_GET['vm'] ?? ''));
if (preg_match('/^\d{4}-\d{2}$/', $vm)) {
    $where .= ' AND ' . fl_sql_month_expr($pdo, 'v.fecha_venta') . ' = ?'; $params[] = $vm;
    $chips[] = ['k' => 'vm', 'label' => 'Vendido en ' . date('m/Y', strtotime($vm . '-01'))];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = fl_sort(['matricula', 'marca', 'anio', 'km', 'precio', 'estado', 'cliente', 'stock', 'ubicacion'], 'stock', 'desc');
$sortMap = [
    'matricula' => 'v.matricula', 'marca' => 'v.marca', 'anio' => 'v.anio', 'km' => 'v.km',
    'precio' => 'v.precio_venta', 'estado' => 'e.orden', 'cliente' => 'c.name',
    'stock' => 'v.fecha_alta', 'ubicacion' => 'v.ubicacion_zona',
];
// «Días en stock» crece cuando la fecha de alta decrece: invertimos la dirección SQL.
$sqlDir  = $sortCol === 'stock' ? ($sortDir === 'asc' ? 'desc' : 'asc') : $sortDir;
$orderBy = $sortMap[$sortCol] . ' ' . $sqlDir;

$perPage = fl_per_page();
$countSt = $pdo->prepare("SELECT COUNT(*) FROM fl_vehiculos v LEFT JOIN clients c ON c.id = v.cliente_id WHERE $where");
$countSt->execute($params);
$total = (int)$countSt->fetchColumn();
[$page, $lastPage, $offset] = fl_paginate($total, $perPage);

$st = $pdo->prepare("SELECT v.*, c.name AS cliente_nombre, e.nombre AS estado_nombre,
                            (SELECT f.id FROM fl_fotos f WHERE f.vehiculo_id = v.id
                              ORDER BY f.es_principal DESC, f.orden, f.id LIMIT 1) AS foto_id
                       FROM fl_vehiculos v
                       LEFT JOIN clients c ON c.id = v.cliente_id
                       LEFT JOIN fl_estados e ON e.id = v.estado_id
                      WHERE $where ORDER BY $orderBy, v.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// ── KPIs (sobre el MISMO resultado filtrado; ver $kpiWhere) ──────────────
$mesActual = fl_now('Y-m');
// El JOIN con clients solo hace falta cuando la búsqueda mira el nombre del
// cliente, pero se deja siempre: una sola forma de consulta para los 5 KPIs.
$kpiFrom  = 'FROM fl_vehiculos v LEFT JOIN clients c ON c.id = v.cliente_id';
// «Fuera de stock» (vendido/baja) con el alias v de estas consultas.
$fueraSqlV = $fueraStock ? ' AND v.estado_id NOT IN (' . implode(',', $fueraStock) . ')' : '';
$kpiCount = function (string $extraSql = '', array $extraParams = []) use ($pdo, $kpiFrom, $kpiWhere, $kpiParams): int {
    $st = $pdo->prepare("SELECT COUNT(*) $kpiFrom WHERE $kpiWhere$extraSql");
    $st->execute(array_merge($kpiParams, $extraParams));
    return (int)$st->fetchColumn();
};

$kStock = $kpiCount($fueraSqlV);
$kDisp  = 0; $kRes = 0;
if ($eDisp = fl_estado_by_clave('disponible')) $kDisp = $kpiCount(' AND v.estado_id = ?', [(int)$eDisp['id']]);
if ($eRes  = fl_estado_by_clave('reservado'))  $kRes  = $kpiCount(' AND v.estado_id = ?', [(int)$eRes['id']]);
$kVendMes = 0;
if ($estVendido) {
    $kVendMes = $kpiCount(' AND v.estado_id = ? AND ' . fl_sql_month_expr($pdo, 'v.fecha_venta') . ' = ?',
                          [(int)$estVendido['id'], $mesActual]);
}
$stValor = $pdo->prepare("SELECT COALESCE(SUM(v.precio_venta),0) $kpiFrom WHERE $kpiWhere$fueraSqlV");
$stValor->execute($kpiParams);
$kValor = (float)$stValor->fetchColumn();

// ¿Hay filtros activos aparte de estado/vm (que cada KPI impone por su cuenta)?
// Se avisa en las cards para no confundir un total filtrado con el total global.
$kpiFiltrado = $q !== '' || $marca !== '' || $fa !== '' || $fh !== '' || $pmin !== null || $pmax !== null;

// Marcas existentes para el filtro
$marcas = $pdo->query('SELECT DISTINCT marca FROM fl_vehiculos WHERE deleted_at IS NULL ORDER BY marca')->fetchAll(PDO::FETCH_COLUMN) ?: [];

// Filtros actuales → hidden del menú Exportar (mismos nombres que este listado)
$filtrosActuales = [];
foreach (['q', 'estado', 'marca', 'fa', 'fh', 'pmin', 'pmax', 'vm'] as $fk) {
    if (($v = trim((string)($_GET[$fk] ?? ''))) !== '') $filtrosActuales[$fk] = $v;
}

// ── Región de resultados (tabla + tarjetas) ──────────────────────────────────
ob_start(); ?>
<div id="fl-panel-region" data-url="<?= s($urlFn()) ?>"
     x-data="{ vista: (function(){ try { return localStorage.getItem('flVista') || 'tabla'; } catch (e) { return 'tabla'; } })(),
               setVista(n) { this.vista = n; try { localStorage.setItem('flVista', n); } catch (e) {} } }">
  <?php
  // Los KPIs cuentan sobre los filtros activos (menos estado/vm). Por eso
  // «Total en stock» ya no limpia todos los filtros: solo suelta estado y vm,
  // que es justo lo que las otras cards imponen.
  $kpiNota = $kpiFiltrado ? 'con los filtros activos' : null;
  echo '<div id="fl-guide-kpis">' . fl_kpis([
      ['label' => 'Total en stock',     'value' => $kStock,   'color' => 'indigo',  'icon' => 'warehouse',      'url' => $urlFn(['p' => 1], ['estado', 'vm']),        'sub' => $kpiNota],
      ['label' => 'Disponibles',        'value' => $kDisp,    'color' => 'emerald', 'icon' => 'circle-check-big', 'url' => $urlFn(['estado' => 'disponible', 'p' => 1], ['vm']), 'sub' => $kpiNota],
      ['label' => 'Reservados',         'value' => $kRes,     'color' => 'violet',  'icon' => 'bookmark-check', 'url' => $urlFn(['estado' => 'reservado', 'p' => 1], ['vm']),   'sub' => $kpiNota],
      ['label' => 'Vendidos este mes',  'value' => $kVendMes, 'color' => 'blue',    'icon' => 'handshake',      'url' => $urlFn(['estado' => 'vendido', 'vm' => $mesActual, 'p' => 1], []), 'sub' => $kpiNota],
      ['label' => 'Valor del stock',    'value' => fl_money($kValor), 'color' => 'amber', 'icon' => 'badge-euro',
       'sub' => 'suma de precios de venta sin vender' . ($kpiFiltrado ? ' · filtrado' : '')],
  ], '#fl-panel-region', 'outerHTML') . '</div>';
  ?>

  <?= fl_chips($chips, $urlFn, '#fl-panel-region', 'router.php?view=flota_panel') ?>

  <div class="flex items-center justify-between gap-2 mb-2">
    <p class="text-[12px] text-secondary"><?= $total ?> vehículo<?= $total === 1 ? '' : 's' ?> en el resultado</p>
    <div id="fl-guide-vista-toggle" class="inline-flex rounded-lg border border-slate-300 overflow-hidden bg-surface">
      <button type="button" @click="setVista('tabla')"
              :class="vista === 'tabla' ? 'bg-slate-900 text-white' : 'text-secondary hover:bg-slate-50'"
              class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-[12px] font-semibold transition-colors" title="Vista de tabla">
        <i data-lucide="table-2" class="w-3.5 h-3.5"></i>Tabla</button>
      <button type="button" @click="setVista('tarjetas')"
              :class="vista === 'tarjetas' ? 'bg-slate-900 text-white' : 'text-secondary hover:bg-slate-50'"
              class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-[12px] font-semibold border-l border-slate-300 transition-colors" title="Vista de tarjetas">
        <i data-lucide="layout-grid" class="w-3.5 h-3.5"></i>Tarjetas</button>
    </div>
  </div>

  <?php
  // Fragmentos reutilizados por tabla y tarjetas.
  // El estado se muestra solo como chip: se edita desde el lápiz (formulario
  // de edición) o desde la ficha del vehículo.
  $accionesHtml = function (array $r): string {
      $fichaUrl = 'router.php?view=flota_vehiculo&id=' . (int)$r['id'];
      $editUrl  = 'router.php?view=flota_vehiculo_form&id=' . (int)$r['id'];
      $label    = s(addslashes(fl_vehiculo_label($r)));
      return '<a href="' . s($fichaUrl) . '" hx-get="' . s($fichaUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" title="Ver ficha"
                 class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="eye" class="w-3.5 h-3.5"></i></a>
              <a href="' . s($editUrl) . '" hx-get="' . s($editUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" title="Editar"
                 class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="square-pen" class="w-3.5 h-3.5"></i></a>
              <button type="button" onclick="flVehDelete(' . (int)$r['id'] . ', \'' . $label . '\')" title="Eliminar"
                 class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>';
  };
  $pagHtml = fl_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#fl-panel-region', 'vehículos');
  ?>

  <!-- ── Vista tabla ─────────────────────────────────────────────────────── -->
  <div id="fl-guide-tabla" x-show="vista === 'tabla'" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-900 border-b border-slate-700"><tr>
          <?= fl_th_plain('Foto') ?>
          <?= fl_th('matricula', 'Matrícula', $sortCol, $sortDir, $urlFn, '#fl-panel-region') ?>
          <?= fl_th('marca', 'Vehículo', $sortCol, $sortDir, $urlFn, '#fl-panel-region') ?>
          <?= fl_th('anio', 'Año', $sortCol, $sortDir, $urlFn, '#fl-panel-region') ?>
          <?= fl_th('km', 'Km', $sortCol, $sortDir, $urlFn, '#fl-panel-region') ?>
          <?= fl_th('precio', 'Precio venta', $sortCol, $sortDir, $urlFn, '#fl-panel-region') ?>
          <?= fl_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#fl-panel-region') ?>
          <?= fl_th('cliente', 'Cliente', $sortCol, $sortDir, $urlFn, '#fl-panel-region') ?>
          <?= fl_th('stock', 'Días stock', $sortCol, $sortDir, $urlFn, '#fl-panel-region') ?>
          <?= fl_th('ubicacion', 'Ubicación', $sortCol, $sortDir, $urlFn, '#fl-panel-region') ?>
          <?= fl_th_plain('Acciones', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$rows) echo fl_empty(11, 'No hay vehículos que coincidan con los filtros.', 'car-front'); ?>
          <?php foreach ($rows as $r):
              $fichaUrl = 'router.php?view=flota_vehiculo&id=' . (int)$r['id']; ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">
            <td class="px-3 py-2">
              <a href="<?= s($fichaUrl) ?>" hx-get="<?= s($fichaUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="block w-14 h-10 rounded-md overflow-hidden bg-slate-100 border border-slate-200">
                <?php if (!empty($r['foto_id'])): ?>
                <img src="<?= s(fl_foto_url((int)$r['foto_id'])) ?>" alt="<?= s((string)$r['matricula']) ?>"
                     class="w-full h-full object-cover" style="width:100%;height:100%;object-fit:cover" loading="lazy">
                <?php else: ?>
                <span class="w-full h-full flex items-center justify-center"><i data-lucide="car-front" class="w-4 h-4 text-slate-500"></i></span>
                <?php endif; ?>
              </a>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <a href="<?= s($fichaUrl) ?>" hx-get="<?= s($fichaUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="font-mono text-[12.5px] font-bold text-indigo-700 hover:underline"><?= s((string)$r['matricula']) ?></a>
            </td>
            <td class="px-3 py-2">
              <p class="font-semibold text-primary"><?= s(trim($r['marca'] . ' ' . $r['modelo'])) ?></p>
              <?php if (!empty($r['version'])): ?><p class="text-[11px] text-secondary truncate max-w-[200px]"><?= s((string)$r['version']) ?></p><?php endif; ?>
            </td>
            <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= (int)$r['anio'] ?></td>
            <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(fl_km($r['km'])) ?></td>
            <td class="px-3 py-2 whitespace-nowrap font-semibold text-primary"><?= s(fl_money($r['precio_venta'])) ?></td>
            <td class="px-3 py-2">
              <?= fl_estado_badge((int)$r['estado_id']) ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php if (!empty($r['cliente_id']) && !empty($r['cliente_nombre'])): ?>
              <a href="<?= s($fichaUrl) ?>" hx-get="<?= s($fichaUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="inline-flex items-center gap-1.5 text-[12px] font-medium text-primary hover:text-indigo-600">
                <?= fl_avatar((string)$r['cliente_nombre'], 'w-5 h-5') ?><?= s((string)$r['cliente_nombre']) ?></a>
              <?php else: ?><span class="text-secondary text-xs">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap"><?= fl_stock_chip($r) ?></td>
            <td class="px-3 py-2">
              <?php if (!empty($r['ubicacion_zona'])): ?>
                <p class="text-[12px] text-primary"><?= s((string)$r['ubicacion_zona']) ?></p>
                <?php if (!empty($r['ubicacion_posicion'])): ?><p class="text-[10.5px] text-secondary"><?= s((string)$r['ubicacion_posicion']) ?></p><?php endif; ?>
              <?php else: ?><span class="text-secondary text-xs">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 text-right whitespace-nowrap"><?= $accionesHtml($r) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= $pagHtml ?>
  </div>

  <!-- ── Vista tarjetas ──────────────────────────────────────────────────── -->
  <div x-show="vista === 'tarjetas'" x-cloak>
    <?php if (!$rows): ?>
    <div class="bg-surface rounded-xl border border-slate-200 px-4 py-10 text-center text-secondary text-sm">
      <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?> w-12 h-12 mx-auto mb-2.5 flex justify-center">
        <i data-lucide="car-front" class="w-6 h-6 text-slate-500"></i>
      </span>No hay vehículos que coincidan con los filtros.
    </div>
    <?php else: ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
      <?php foreach ($rows as $r):
          $fichaUrl = 'router.php?view=flota_vehiculo&id=' . (int)$r['id']; ?>
      <div class="fl-card bg-surface rounded-xl border border-slate-200 overflow-hidden hover:border-indigo-300 hover:shadow-xs transition-all">
        <a href="<?= s($fichaUrl) ?>" hx-get="<?= s($fichaUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="fl-card-media border-b border-slate-200">
          <?php if (!empty($r['foto_id'])): ?>
          <img src="<?= s(fl_foto_url((int)$r['foto_id'])) ?>" alt="<?= s(fl_vehiculo_label($r)) ?>" loading="lazy">
          <?php else: ?>
          <span class="items-center justify-center"><i data-lucide="car-front" class="w-10 h-10 text-slate-500"></i></span>
          <?php endif; ?>
        </a>
        <div class="p-3 flex-1 flex flex-col gap-1.5">
          <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
              <p class="font-semibold text-primary truncate"><?= s(trim($r['marca'] . ' ' . $r['modelo'])) ?></p>
              <?php if (!empty($r['version'])): ?><p class="text-[11px] text-secondary truncate"><?= s((string)$r['version']) ?></p><?php endif; ?>
            </div>
            <?= fl_estado_badge((int)$r['estado_id']) ?>
          </div>
          <p class="font-mono text-[12px] font-bold text-indigo-700"><?= s((string)$r['matricula']) ?></p>
          <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11.5px] text-secondary">
            <span class="inline-flex items-center gap-1"><i data-lucide="calendar" class="w-3 h-3"></i><?= (int)$r['anio'] ?></span>
            <span class="inline-flex items-center gap-1"><i data-lucide="circle-gauge" class="w-3 h-3"></i><?= s(fl_km($r['km'])) ?></span>
            <?= fl_stock_chip($r) ?>
          </div>
          <div class="flex items-center justify-between gap-2 mt-auto pt-1.5">
            <p class="text-[15px] font-bold text-primary"><?= s(fl_money($r['precio_venta'])) ?></p>
            <?php if (!empty($r['cliente_id']) && !empty($r['cliente_nombre'])): ?>
            <a href="<?= s($fichaUrl) ?>" hx-get="<?= s($fichaUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="inline-flex items-center gap-1 text-[11px] font-medium text-primary hover:text-indigo-600 truncate max-w-[45%]">
              <?= fl_avatar((string)$r['cliente_nombre'], 'w-4.5 h-4.5') ?><span class="truncate"><?= s((string)$r['cliente_nombre']) ?></span></a>
            <?php endif; ?>
          </div>
          <?php if (!empty($r['ubicacion_zona'])): ?>
          <p class="text-[10.5px] text-secondary inline-flex items-center gap-1"><i data-lucide="map-pin" class="w-3 h-3"></i>
            <?= s((string)$r['ubicacion_zona']) ?><?= !empty($r['ubicacion_posicion']) ? ' · ' . s((string)$r['ubicacion_posicion']) : '' ?></p>
          <?php endif; ?>
        </div>
        <div class="flex items-center justify-between gap-2 px-3 py-2 border-t border-slate-100 bg-slate-50/60">
          <?= fl_estado_badge((int)$r['estado_id']) ?>
          <div class="flex items-center gap-1"><?= $accionesHtml($r) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden mt-3"><?= $pagHtml ?></div>
    <?php endif; ?>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

echo fl_flash_toast($flash) . fl_saved_toast();
?>
<!-- hx-history=false: el snapshot de esta vista (tabla+fotos) revienta la cuota
     de localStorage del historial de htmx (htmx:historyCacheError en producción) -->
<div data-module-root="flota" hx-history="false">
  <style>[x-cloak]{display:none !important}</style>
  <?php
  $configBtn = '<span id="fl-guide-config"><a href="router.php?view=flota_config" hx-get="router.php?view=flota_config" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   title="Configuración de flota" class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-slate-300 bg-surface text-slate-500 hover:text-indigo-600 hover:border-indigo-300">
                   <i data-lucide="settings-2" class="w-4 h-4"></i></a></span>';
  echo fl_page_header('car-front', 'Inventario de vehículos', 'Compraventa: stock, ciclo de vida, ubicación y operaciones con clientes',
      '<span id="fl-guide-nuevo">' . fl_btn('router.php?view=flota_vehiculo_form', 'plus', 'Añadir vehículo') . '</span>'
      . '<span id="fl-guide-importar">' . fl_btn('router.php?view=flota_importar', 'cloud-upload', 'Importar', 'secondary') . '</span>'
      . '<span id="fl-guide-exportar">' . fl_export_menu('router.php?view=flota_panel&action=vehiculo_export', $filtrosActuales) . '</span>'
      . $configBtn
      . fl_guide_button('panel'));
  ?>

  <!-- Barra de búsqueda + filtros (FUERA de la región: no pierde el foco) -->
  <!-- hx-trigger: `input delay:400ms` para TODOS los campos (antes solo para q,
       así que precio mín/máx y las fechas solo filtraban al perder el foco:
       escribir el máximo mandaba pmax vacío en la petición del mínimo).
       Sin el modificador `changed`: en versiones de htmx que lo evalúan contra el
       elemento del hx-trigger (el form, que no tiene value) cancelaría el evento.
       hx-sync=this:replace: al teclear rápido, la petición nueva cancela la que
       esté en vuelo (menos carga en el servidor y sin respuestas fuera de orden).
       El hidden `view` se retiró: ya viaja en la URL de hx-get y se duplicaba
       (view=flota_panel&view=flota_panel). -->
  <form id="fl-panel-filters" hx-get="router.php?view=flota_panel" hx-target="#fl-panel-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input delay:600ms"
        hx-sync="this:replace"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <!-- padding-left inline: el Tailwind compilado del core de producción no
           incluye pl-8 y la lupa taparía el texto -->
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar matrícula, marca, modelo o cliente…"
             style="padding-left:2.25rem"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pr-3">
    </div>
    <select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <?php foreach ($estados as $e): ?>
      <option value="<?= s((string)$e['clave']) ?>" <?= $estadoRow && (int)$estadoRow['id'] === (int)$e['id'] ? 'selected' : '' ?>><?= s((string)$e['nombre']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="marca" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Marca: todas</option>
      <?php foreach ($marcas as $m): ?><option value="<?= s((string)$m) ?>" <?= $marca === (string)$m ? 'selected' : '' ?>><?= s((string)$m) ?></option><?php endforeach; ?>
    </select>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1">Alta
      <input type="date" name="fa" value="<?= s($fa) ?>" class="rounded-lg border border-slate-300 px-2 py-1.5 text-[12px]" title="Fecha de alta desde">
      –
      <input type="date" name="fh" value="<?= s($fh) ?>" class="rounded-lg border border-slate-300 px-2 py-1.5 text-[12px]" title="Fecha de alta hasta">
    </label>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1">€
      <input type="number" name="pmin" value="<?= s((string)($_GET['pmin'] ?? '')) ?>" placeholder="mín" min="0" step="100" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-20" title="Precio de venta mínimo">
      –
      <input type="number" name="pmax" value="<?= s((string)($_GET['pmax'] ?? '')) ?>" placeholder="máx" min="0" step="100" class="w-20 rounded-lg border border-slate-300 px-2 py-1.5 text-[12px]" title="Precio de venta máximo">
    </label>
    <?php if ($vm !== ''): ?><input type="hidden" name="vm" value="<?= s($vm) ?>"><?php endif; ?>
  </form>

  <?= $regionHtml ?>
</div>

<script data-fragment-script="fl-guide-steps-panel">
window.flGuideSteps = window.flGuideSteps || {};
window.flGuideSteps.panel = [
  { sel: null, title: 'Inventario de vehículos', text: 'Aquí gestionas todo el stock de compraventa: alta, ubicación física, documentación, reservas y ventas vinculadas a clientes del CRM. Cada fila es un vehículo con acceso directo a su ficha completa.' },
  { sel: '#fl-guide-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Cinco métricas en vivo: total en stock, disponibles, reservados, vendidos este mes y el valor total del stock (suma de precios de venta de lo que aún no se ha vendido). Haz clic en «Disponibles» o «Reservados» para filtrar la tabla automáticamente por ese estado.' },
  { sel: '#fl-panel-filters', title: 'Buscador y filtros', text: 'Busca por matrícula, marca, modelo o cliente, y combina con estado, marca, rango de fecha de alta y rango de precio de venta. Los resultados se actualizan solos, sin recargar la página.' },
  { sel: '#fl-guide-vista-toggle', title: 'Vista tabla / tarjetas', text: 'Alterna entre una tabla compacta con más columnas o tarjetas con foto grande de cada vehículo. La preferencia se recuerda en tu navegador la próxima vez que entres.' },
  { sel: '#fl-guide-tabla', title: 'Listado de vehículos', text: 'Cada columna es ordenable haciendo clic en su cabecera. «Días stock» es el tiempo que lleva el vehículo en el inventario desde su fecha de alta.' },
  { sel: '#fl-guide-tabla tbody tr:first-child td:last-child', title: 'Acciones de la fila', text: 'El icono del ojo abre la ficha completa del vehículo, el lápiz abre el formulario de edición y la papelera lo da de baja del inventario (baja lógica: su historial se conserva, no se borra de verdad).' },
  { sel: '#fl-guide-nuevo', title: 'Añadir vehículo', text: 'Da de alta un vehículo manualmente, con su ficha técnica, precios, ubicación y documentación.' },
  { sel: '#fl-guide-importar', title: 'Importar', text: 'Alta masiva desde un fichero CSV: descarga la plantilla, sube el fichero relleno, revisa una previsualización fila a fila (válidas vs con error) y confirma la importación.' },
  { sel: '#fl-guide-exportar', title: 'Exportar', text: 'Descarga el listado de vehículos, con los filtros que tengas aplicados, en CSV, Excel o PDF, eligiendo además el periodo.' },
  { sel: '#fl-guide-config', title: 'Configuración de flota', text: 'El engranaje abre los ajustes del módulo: los estados del ciclo de vida del vehículo (colores, orden, activos/inactivos), las fuentes de adquisición y los datos de empresa que se usan en los PDF y exportaciones.' }
];
</script>
<?= fl_guide_engine_js() ?>
<?= fl_shared_js() ?>
<script data-fragment-script="fl-panel">
(function () {
  if (window.__flPanelInit) return;
  window.__flPanelInit = true;

  var ACTION = function (a) { return 'router.php?view=flota_panel&action=' + a; };

  // Eliminar (soft delete) con confirmación
  window.flVehDelete = function (id, label) {
    flConfirm('Se eliminará el vehículo <strong>' + label + '</strong> del inventario (baja lógica: su historial se conserva).', function () {
      flPost(ACTION('vehiculo_delete'), { id: id }, function (j) {
        if (j && j.ok !== false) flReload('#fl-panel-region');
      });
    }, { title: '¿Eliminar vehículo?', okLabel: 'Sí, eliminar' });
  };

  // (El selector rápido de estado se retiró de la lista: el estado se edita
  // desde el lápiz —formulario— o desde la ficha del vehículo.)

  // El servidor rechaza ráfagas de peticiones (503). Además del debounce y de
  // hx-sync, se descartan las peticiones REDUNDANTES: al soltar el foco de un
  // campo, el `change` repetía exactamente la misma consulta que el `input` ya
  // había lanzado. Si la query es idéntica a la última que salió, no se envía.
  var ultimaQuery = null;
  document.body.addEventListener('htmx:configRequest', function (evt) {
    var d = evt.detail || {};
    var elt = d.elt;
    if (!elt || elt.id !== 'fl-panel-filters') return;
    var pares = Object.keys(d.parameters || {}).sort().map(function (k) {
      return k + '=' + d.parameters[k];
    }).join('&');
    if (pares === ultimaQuery) { evt.preventDefault(); return; }  // nada nuevo que pedir
    ultimaQuery = pares;
  });

  // 502/503/504 intermitentes del servidor al filtrar rápido: un reintento
  // silencioso (una sola vez por fallo) para no dejar la región desincronizada
  // con los campos de filtro. Si el reintento también falla, el error de htmx
  // queda en consola como hasta ahora.
  document.body.addEventListener('htmx:responseError', function (evt) {
    var d = evt.detail || {};
    var status = (d.xhr && d.xhr.status) || 0;
    if (status !== 502 && status !== 503 && status !== 504) return;
    ultimaQuery = null;   // la consulta no llegó a aplicarse: permitir repetirla
    var info = d.pathInfo || {};
    var path = info.finalRequestPath || info.requestPath || '';
    if (path.indexOf('view=flota_panel') === -1) return;
    if (!document.getElementById('fl-panel-region')) return;
    if (window.__flPanelRetrying) return;
    window.__flPanelRetrying = true;
    setTimeout(function () {
      var done = function () { window.__flPanelRetrying = false; };
      try {
        var p = htmx.ajax('GET', path, { target: '#fl-panel-region', swap: 'outerHTML' });
        if (p && p.then) p.then(done, done); else done();
      } catch (e) { done(); }
    }, 700);
  });

  // Tras cada swap de la región, sincronizar el form de filtros con los
  // parámetros vivos del data-url (KPIs y chips cambian estado/vm/q…).
  document.body.addEventListener('htmx:afterSettle', function () {
    var reg = document.getElementById('fl-panel-region');
    var form = document.getElementById('fl-panel-filters');
    if (!reg || !form) return;
    var qs = new URLSearchParams((reg.getAttribute('data-url') || '').split('?')[1] || '');
    ['estado', 'marca', 'fa', 'fh', 'pmin', 'pmax'].forEach(function (k) {
      var el = form.querySelector('[name="' + k + '"]');
      if (el && el !== document.activeElement) el.value = qs.get(k) || '';
    });
    var vm = form.querySelector('input[type=hidden][name=vm]');
    if (qs.get('vm')) {
      if (!vm) { vm = document.createElement('input'); vm.type = 'hidden'; vm.name = 'vm'; form.appendChild(vm); }
      vm.value = qs.get('vm');
    } else if (vm) {
      vm.remove();
    }
  });
})();
</script>
