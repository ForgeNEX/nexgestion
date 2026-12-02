<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · Captaciones archivadas (capt_archivo).
 *
 * Listado de todo lo que salió del pipeline por inactividad (archivado
 * automático) o por decisión del comercial (archivado manual). Mismas columnas
 * que la tabla del panel MÁS fecha de archivado, motivo, comercial que la
 * llevaba y días que estuvo activa (de la captación al archivado).
 *
 * Búsqueda en tiempo real y filtros con el patrón del panel: el formulario vive
 * FUERA de la región recargable (#cv-archivo-region) y la repinta por
 * ?partial=table sin perder el foco. KPIs, chips, orden por columna,
 * paginación, exportación completa (cv_export_menu → archivo_export) y
 * acciones de fila / masivas: reactivar y asignármela (captacion_reactivar) y
 * eliminar (solo administrador, soft delete vía captacion_delete).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
cv_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$pdo     = $GLOBALS['pdo'];
$esAdmin = cv_es_admin();

$urlFn = fn(array $over = [], array $remove = []) => cv_qs(['partial' => 'table'] + $over, $remove);

// Expresión portable «días que estuvo activa» (alta → archivado).
$diasExpr = cv_sql_datediff($pdo, 'c.archivado_en', 'c.created_at');

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
// Base: solo archivadas vivas (el borrado es lógico, regla §12).
$base      = 'c.deleted_at IS NULL AND c.archivado_en IS NOT NULL';
$where     = $base;      $params    = []; $chips = [];
// Los KPIs se calculan con los mismos filtros MENOS los que cada KPI impone
// por su cuenta (tipo de archivado y mes de archivado).
$kpiWhere  = $base;      $kpiParams = [];

$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $sqlQ = ' AND (c.matricula LIKE ? OR c.prop_tel1 LIKE ? OR c.prop_tel2 LIKE ? OR c.prop_nombre LIKE ?
                   OR c.marca LIKE ? OR c.modelo LIKE ?)';
    $like = "%$q%";
    $where    .= $sqlQ; array_push($params,    $like, $like, $like, $like, $like, $like);
    $kpiWhere .= $sqlQ; array_push($kpiParams, $like, $like, $like, $like, $like, $like);
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}

$com = trim((string)($_GET['com'] ?? ''));
if ($com !== '' && ctype_digit($com)) {
    $where    .= ' AND c.comercial_id = ?'; $params[]    = (int)$com;
    $kpiWhere .= ' AND c.comercial_id = ?'; $kpiParams[] = (int)$com;
    $chips[] = ['k' => 'com', 'label' => 'Comercial: ' . cv_user_name((int)$com)];
}

$plat = trim((string)($_GET['plat'] ?? ''));
if ($plat !== '') {
    $where    .= ' AND c.plataforma = ?'; $params[]    = $plat;
    $kpiWhere .= ' AND c.plataforma = ?'; $kpiParams[] = $plat;
    $chips[] = ['k' => 'plat', 'label' => 'Plataforma: ' . cv_opt_label('plataforma', $plat)];
}

$tipo = trim((string)($_GET['tipo'] ?? ''));
if ($tipo === 'auto' || $tipo === 'manual') {
    $where .= ' AND c.archivado_tipo = ?'; $params[] = $tipo;
    $chips[] = ['k' => 'tipo', 'label' => 'Archivado ' . ($tipo === 'auto' ? 'automático' : 'manual')];
}

$ep = trim((string)($_GET['ep'] ?? ''));
if ($ep !== '') {
    $where    .= ' AND c.estado_previo = ?'; $params[]    = $ep;
    $kpiWhere .= ' AND c.estado_previo = ?'; $kpiParams[] = $ep;
    $chips[] = ['k' => 'ep', 'label' => 'Estado previo: ' . cv_opt_label('estado', $ep)];
}

$da = trim((string)($_GET['da'] ?? ''));
if ($da !== '') {
    $where    .= ' AND c.archivado_en >= ?'; $params[]    = $da . ' 00:00:00';
    $kpiWhere .= ' AND c.archivado_en >= ?'; $kpiParams[] = $da . ' 00:00:00';
    $chips[] = ['k' => 'da', 'label' => 'Archivada desde ' . cv_date_es($da)];
}
$dh = trim((string)($_GET['dh'] ?? ''));
if ($dh !== '') {
    $where    .= ' AND c.archivado_en <= ?'; $params[]    = $dh . ' 23:59:59';
    $kpiWhere .= ' AND c.archivado_en <= ?'; $kpiParams[] = $dh . ' 23:59:59';
    $chips[] = ['k' => 'dh', 'label' => 'Archivada hasta ' . cv_date_es($dh)];
}

$marca = trim((string)($_GET['marca'] ?? ''));
if ($marca !== '') {
    $where    .= ' AND c.marca = ?'; $params[]    = $marca;
    $kpiWhere .= ' AND c.marca = ?'; $kpiParams[] = $marca;
    $chips[] = ['k' => 'marca', 'label' => 'Marca: ' . $marca];
}

$prov = trim((string)($_GET['prov'] ?? ''));
if ($prov !== '') {
    $where    .= ' AND c.provincia = ?'; $params[]    = $prov;
    $kpiWhere .= ' AND c.provincia = ?'; $kpiParams[] = $prov;
    $chips[] = ['k' => 'prov', 'label' => 'Provincia: ' . $prov];
}

// Mes de archivado (lo impone el KPI «Archivadas este mes»)
$am = trim((string)($_GET['am'] ?? ''));
if (preg_match('/^\d{4}-\d{2}$/', $am)) {
    $where .= ' AND ' . cv_sql_month_expr($pdo, 'c.archivado_en') . ' = ?'; $params[] = $am;
    $chips[] = ['k' => 'am', 'label' => 'Archivada en ' . date('m/Y', strtotime($am . '-01'))];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = cv_sort(
    ['matricula', 'vehiculo', 'anio', 'km', 'pedido', 'acordado', 'plataforma', 'comercial',
     'previo', 'captada', 'archivada', 'dias', 'modificada'],
    'archivada', 'desc');
$sortMap = [
    'matricula' => 'c.matricula', 'vehiculo' => 'c.marca', 'anio' => 'c.anio', 'km' => 'c.km',
    'pedido' => 'c.precio_pedido', 'acordado' => 'c.precio_final', 'plataforma' => 'c.plataforma',
    'comercial' => 'c.comercial_nombre', 'previo' => 'c.estado_previo', 'captada' => 'c.created_at',
    'archivada' => 'c.archivado_en', 'dias' => $diasExpr, 'modificada' => 'c.updated_at',
];
$orderBy = $sortMap[$sortCol] . ' ' . ($sortDir === 'asc' ? 'asc' : 'desc');

$perPage = cv_per_page();
$countSt = $pdo->prepare("SELECT COUNT(*) FROM cv_captaciones c WHERE $where");
$countSt->execute($params);
$total = (int)$countSt->fetchColumn();
[$page, $lastPage, $offset] = cv_paginate($total, $perPage);

$st = $pdo->prepare("SELECT c.*, $diasExpr AS dias_activa,
                            (SELECT f.id FROM cv_fotos f WHERE f.captacion_id = c.id
                              ORDER BY f.es_principal DESC, f.orden, f.id LIMIT 1) AS foto_id
                       FROM cv_captaciones c
                      WHERE $where ORDER BY $orderBy, c.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Aviso «Ya registrado» (teléfono repetido): mismo motor y mismo chip que en la
// bandeja de Scrapeados y que en el panel de captaciones.
$dupAviso = cv_dup_tel_marcar($rows);

// ── KPIs ─────────────────────────────────────────────────────────────────────
$mesActual = cv_now('Y-m');
$kpiCount = function (string $extraSql = '', array $extraParams = []) use ($pdo, $kpiWhere, $kpiParams): int {
    $st = $pdo->prepare("SELECT COUNT(*) FROM cv_captaciones c WHERE $kpiWhere$extraSql");
    $st->execute(array_merge($kpiParams, $extraParams));
    return (int)$st->fetchColumn();
};
$kTotales = $kpiCount();
$kMes     = $kpiCount(' AND ' . cv_sql_month_expr($pdo, 'c.archivado_en') . ' = ?', [$mesActual]);

// Reactivadas este mes: ya no están archivadas, así que se cuentan aparte
// (misma base de filtros, sin la condición de archivado).
$stReact = $pdo->prepare('SELECT COUNT(*) FROM cv_captaciones c
                           WHERE c.deleted_at IS NULL AND c.reactivada_en IS NOT NULL
                             AND ' . cv_sql_month_expr($pdo, 'c.reactivada_en') . ' = ?');
$stReact->execute([$mesActual]);
$kReact = (int)$stReact->fetchColumn();

$stMedia = $pdo->prepare("SELECT AVG($diasExpr) FROM cv_captaciones c WHERE $kpiWhere");
$stMedia->execute($kpiParams);
$mediaDias = $stMedia->fetchColumn();
$kMedia = ($mediaDias === null || $mediaDias === false) ? 0 : max(0, (int)round((float)$mediaDias));

$kpiFiltrado = $q !== '' || $com !== '' || $plat !== '' || $ep !== '' || $da !== '' || $dh !== ''
            || $marca !== '' || $prov !== '';
$kpiNota = $kpiFiltrado ? 'con los filtros activos' : null;

// ── Catálogos para los desplegables del filtro ───────────────────────────────
$comerciales = $pdo->query('SELECT DISTINCT comercial_id, comercial_nombre FROM cv_captaciones
                             WHERE deleted_at IS NULL AND archivado_en IS NOT NULL AND comercial_id IS NOT NULL
                             ORDER BY comercial_nombre')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$marcas = $pdo->query("SELECT DISTINCT marca FROM cv_captaciones
                        WHERE deleted_at IS NULL AND archivado_en IS NOT NULL AND marca IS NOT NULL AND marca <> ''
                        ORDER BY marca")->fetchAll(PDO::FETCH_COLUMN) ?: [];
$provincias = $pdo->query("SELECT DISTINCT provincia FROM cv_captaciones
                            WHERE deleted_at IS NULL AND archivado_en IS NOT NULL AND provincia IS NOT NULL AND provincia <> ''
                            ORDER BY provincia")->fetchAll(PDO::FETCH_COLUMN) ?: [];

// Filtros actuales → hidden del menú Exportar (mismos nombres que este listado)
$filtrosActuales = [];
foreach (['q', 'com', 'plat', 'tipo', 'ep', 'da', 'dh', 'marca', 'prov', 'am'] as $fk) {
    if (($v = trim((string)($_GET[$fk] ?? ''))) !== '') $filtrosActuales[$fk] = $v;
}

// ── Región recargable ────────────────────────────────────────────────────────
ob_start(); ?>
<div id="cv-archivo-region" data-url="<?= s($urlFn()) ?>">
  <?php
  echo '<div id="cv-arch-guide-kpis">' . cv_kpis([
      ['label' => 'Archivadas totales',   'value' => $kTotales, 'color' => 'slate',  'icon' => 'archive',
       'url' => $urlFn(['p' => 1], ['tipo', 'am']), 'sub' => $kpiNota],
      ['label' => 'Archivadas este mes',  'value' => $kMes,     'color' => 'amber',  'icon' => 'calendar-x',
       'url' => $urlFn(['am' => $mesActual, 'p' => 1], []), 'sub' => $kpiNota],
      ['label' => 'Reactivadas este mes', 'value' => $kReact,   'color' => 'emerald', 'icon' => 'rotate-ccw',
       'sub' => 'vuelven al pipeline'],
      ['label' => 'Media de días activa', 'value' => $kMedia . ' d', 'color' => 'indigo', 'icon' => 'hourglass',
       'sub' => 'del alta al archivado' . ($kpiFiltrado ? ' · filtrado' : '')],
  ], '#cv-archivo-region', 'outerHTML') . '</div>';
  ?>

  <?= cv_chips($chips, $urlFn, '#cv-archivo-region', 'router.php?view=capt_archivo') ?>

  <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
    <p class="text-[12px] text-secondary"><?= $total ?> captación<?= $total === 1 ? '' : 'es' ?> en el archivo</p>
  </div>

  <!-- Barra de acciones masivas (se muestra sola al marcar filas) -->
  <div id="cv-bulk-bar" class="hidden flex flex-wrap items-center gap-2 mb-2 px-3 py-2 rounded-xl border border-indigo-200 bg-indigo-50">
    <span class="text-[12px] font-semibold text-indigo-700">
      <span id="cv-bulk-count">0</span> seleccionadas</span>
    <button type="button" onclick="cvArchBulkReactivar()"
            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-emerald-300 bg-white text-[12px] font-semibold text-emerald-700 hover:bg-emerald-50">
      <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>Reactivar y asignármelas</button>
    <?php if ($esAdmin): ?>
    <button type="button" onclick="cvArchBulkEliminar()"
            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-red-300 bg-white text-[12px] font-semibold text-red-600 hover:bg-red-50">
      <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>Eliminar seleccionadas</button>
    <?php endif; ?>
  </div>

  <div id="cv-arch-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-900 border-b border-slate-700"><tr>
          <th class="px-3 py-2 text-left" style="width:28px">
            <input type="checkbox" data-cv-check-all title="Seleccionar todas" class="rounded border-slate-300">
          </th>
          <?= cv_th_plain('') ?>
          <?= cv_th('matricula',  'Matrícula',    $sortCol, $sortDir, $urlFn, '#cv-archivo-region') ?>
          <?= cv_th('vehiculo',   'Vehículo',     $sortCol, $sortDir, $urlFn, '#cv-archivo-region') ?>
          <?= cv_th('anio',       'Año',          $sortCol, $sortDir, $urlFn, '#cv-archivo-region') ?>
          <?= cv_th('km',         'Km',           $sortCol, $sortDir, $urlFn, '#cv-archivo-region') ?>
          <?= cv_th('pedido',     'Precio pedido', $sortCol, $sortDir, $urlFn, '#cv-archivo-region') ?>
          <?= cv_th('acordado',   'Precio acordado', $sortCol, $sortDir, $urlFn, '#cv-archivo-region') ?>
          <?= cv_th('plataforma', 'Plataforma',   $sortCol, $sortDir, $urlFn, '#cv-archivo-region') ?>
          <?= cv_th('comercial',  'Comercial',    $sortCol, $sortDir, $urlFn, '#cv-archivo-region') ?>
          <?= cv_th('previo',     'Estado',       $sortCol, $sortDir, $urlFn, '#cv-archivo-region') ?>
          <?= cv_th('captada',    'Captada',      $sortCol, $sortDir, $urlFn, '#cv-archivo-region') ?>
          <?= cv_th('archivada',  'Archivada',    $sortCol, $sortDir, $urlFn, '#cv-archivo-region') ?>
          <?= cv_th_plain('Motivo') ?>
          <?= cv_th('dias',       'Días activa',  $sortCol, $sortDir, $urlFn, '#cv-archivo-region') ?>
          <?= cv_th('modificada', 'Últ. modif.',  $sortCol, $sortDir, $urlFn, '#cv-archivo-region') ?>
          <?= cv_th_plain('Acciones', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$rows) echo cv_empty(17, 'No hay captaciones archivadas que coincidan con los filtros.', 'archive'); ?>
          <?php foreach ($rows as $r):
              $id       = (int)$r['id'];
              $fichaUrl = 'router.php?view=capt_ficha&id=' . $id;
              $etiqueta = cv_captacion_label($r);
              $dias     = max(0, (int)$r['dias_activa']);
              $auto     = (string)($r['archivado_tipo'] ?? '') === 'auto';
              $motivo   = trim((string)($r['archivado_motivo'] ?? '')); ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">
            <td class="px-3 py-2">
              <input type="checkbox" class="cv-row-check rounded border-slate-300" value="<?= $id ?>"
                     data-label="<?= s($etiqueta) ?>">
            </td>
            <td class="px-3 py-2"><?= cv_semaforo_dot($r) ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <a href="<?= s($fichaUrl) ?>" hx-get="<?= s($fichaUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                 class="font-mono text-[12.5px] font-bold text-indigo-700 hover:underline"><?= s((string)($r['matricula'] ?: '—')) ?></a>
            </td>
            <td class="px-3 py-2">
              <p class="font-semibold text-primary"><?= s(trim((string)$r['marca'] . ' ' . (string)$r['modelo'])) ?: '—' ?></p>
              <?php if (!empty($r['version'])): ?>
              <p class="text-[11px] text-secondary truncate" style="max-width:180px"><?= s((string)$r['version']) ?></p>
              <?php endif; ?>
              <?php if (!empty($dupAviso[$id])): ?>
              <div class="mt-0.5"><?= cv_dup_chip($id, (string)($r['prop_tel1'] ?? ''), (string)($r['prop_tel2'] ?? ''), 'sm') ?></div>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= $r['anio'] ? (int)$r['anio'] : '—' ?></td>
            <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(cv_km($r['km'])) ?></td>
            <td class="px-3 py-2 whitespace-nowrap font-semibold text-primary"><?= s(cv_money($r['precio_pedido'])) ?></td>
            <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= s(cv_money($r['precio_final'])) ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= cv_opt_badge('plataforma', (string)($r['plataforma'] ?? '')) ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php if (!empty($r['comercial_nombre'])): ?>
              <span class="inline-flex items-center gap-1.5 text-[12px] font-medium text-primary">
                <?= cv_avatar((string)$r['comercial_nombre'], 'w-5 h-5') ?><?= s((string)$r['comercial_nombre']) ?></span>
              <?php else: ?><span class="text-secondary text-xs">Sin asignar</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?= cv_opt_badge('estado', 'archivada') ?>
              <?php if (!empty($r['estado_previo'])): ?>
              <p class="text-[10.5px] text-secondary mt-0.5">Previo: <?= s(cv_opt_label('estado', (string)$r['estado_previo'])) ?></p>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(cv_date_es($r['created_at'])) ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <span class="text-primary font-medium"><?= s(cv_date_es($r['archivado_en'])) ?></span>
              <p class="text-[10.5px] text-secondary"><?= s(substr((string)$r['archivado_en'], 11, 5)) ?></p>
            </td>
            <td class="px-3 py-2">
              <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[11px] font-semibold whitespace-nowrap <?= $auto ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-slate-100 text-slate-600 border-slate-200' ?>">
                <i data-lucide="<?= $auto ? 'alarm-clock' : 'hand' ?>" class="w-3 h-3"></i><?= $auto ? 'Automático por inactividad' : 'Manual' ?></span>
              <?php if ($motivo !== ''): ?>
              <p class="text-[10.5px] text-secondary mt-0.5 truncate" style="max-width:220px" title="<?= s($motivo) ?>"><?= s($motivo) ?></p>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap font-semibold text-primary"><?= $dias ?> d</td>
            <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(cv_date_es($r['updated_at'])) ?></td>
            <td class="px-3 py-2 text-right whitespace-nowrap">
              <a href="<?= s($fichaUrl) ?>" hx-get="<?= s($fichaUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                 title="Ver ficha (solo lectura)"
                 class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="eye" class="w-3.5 h-3.5"></i></a>
              <button type="button" onclick="cvArchReactivar(<?= $id ?>, <?= s(json_encode($etiqueta)) ?>)"
                 title="Reactivar y asignármela"
                 class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-emerald-600 hover:border-emerald-300"><i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i></button>
              <?php if ($esAdmin): ?>
              <button type="button" onclick="cvArchEliminar(<?= $id ?>, <?= s(json_encode($etiqueta)) ?>)"
                 title="Eliminar"
                 class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= cv_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#cv-archivo-region', 'captaciones') ?>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

echo cv_flash_toast($flash) . cv_saved_toast();
?>
<div data-module-root="captacion_vehiculos" hx-history="false">
  <?php
  echo cv_page_header('archive', 'Captaciones archivadas',
      'Oportunidades que salieron del pipeline por inactividad o archivado manual. Se pueden reactivar y volver a trabajar.',
      '<span id="cv-arch-guide-panel">' . cv_btn('router.php?view=capt_panel', 'layout-dashboard', 'Volver a captaciones', 'secondary') . '</span>'
      . '<span id="cv-arch-guide-exportar">' . cv_export_menu('router.php?view=capt_archivo&action=archivo_export', $filtrosActuales) . '</span>'
      . cv_guide_button('archivo'),
      'router.php?view=capt_panel', 'Captaciones');
  ?>

  <!-- Filtros FUERA de la región recargable: la búsqueda no pierde el foco.
       Sin el modificador `changed` en hx-trigger y con hx-sync para que la
       pulsación nueva cancele la petición en vuelo. El hidden `view` no se
       incluye: ya viaja en la URL del hx-get. -->
  <form id="cv-arch-filtros" hx-get="router.php?view=capt_archivo" hx-target="#cv-archivo-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input delay:400ms"
        hx-sync="this:replace"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1" style="min-width:220px">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar matrícula, teléfono, propietario, marca o modelo…"
             style="padding-left:2.25rem"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pr-3">
    </div>
    <select name="com" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Comercial: todos</option>
      <?php foreach ($comerciales as $cm): ?>
      <option value="<?= (int)$cm['comercial_id'] ?>" <?= $com === (string)(int)$cm['comercial_id'] ? 'selected' : '' ?>>
        <?= s((string)($cm['comercial_nombre'] ?: cv_user_name((int)$cm['comercial_id']))) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="plat" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Plataforma: todas</option>
      <?= cv_opt_options('plataforma', $plat, '') ?>
    </select>
    <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Archivado: todos</option>
      <option value="auto"   <?= $tipo === 'auto' ? 'selected' : '' ?>>Automático por inactividad</option>
      <option value="manual" <?= $tipo === 'manual' ? 'selected' : '' ?>>Manual</option>
    </select>
    <select name="ep" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado previo: todos</option>
      <?= cv_opt_options('estado', $ep, '') ?>
    </select>
    <select name="marca" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Marca: todas</option>
      <?php foreach ($marcas as $m): ?>
      <option value="<?= s((string)$m) ?>" <?= $marca === (string)$m ? 'selected' : '' ?>><?= s((string)$m) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="prov" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Provincia: todas</option>
      <?php foreach ($provincias as $p): ?>
      <option value="<?= s((string)$p) ?>" <?= $prov === (string)$p ? 'selected' : '' ?>><?= s((string)$p) ?></option>
      <?php endforeach; ?>
    </select>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1">Archivada
      <input type="date" name="da" value="<?= s($da) ?>" class="rounded-lg border border-slate-300 px-2 py-1.5 text-[12px]" title="Archivada desde">
      –
      <input type="date" name="dh" value="<?= s($dh) ?>" class="rounded-lg border border-slate-300 px-2 py-1.5 text-[12px]" title="Archivada hasta">
    </label>
    <?php if ($am !== ''): ?><input type="hidden" name="am" value="<?= s($am) ?>"><?php endif; ?>
  </form>

  <?= $regionHtml ?>
</div>

<script data-fragment-script="cv-guide-steps-archivo">
window.cvGuideSteps = window.cvGuideSteps || {};
window.cvGuideSteps.archivo = [
  { sel: null, title: 'Captaciones archivadas', text: 'Aquí están las captaciones que salieron del pipeline: las que se archivaron solas por inactividad y las que archivó un comercial a mano. No se pierde nada: cualquiera puede reactivarlas y volver a trabajarlas.' },
  { sel: '#cv-arch-guide-kpis', title: 'Indicadores del archivo', text: 'Cuántas captaciones hay archivadas en total y este mes, cuántas se han reactivado este mes y cuántos días de media estuvieron activas desde su alta hasta que se archivaron. Las dos primeras tarjetas filtran la tabla al pulsarlas.' },
  { sel: '#cv-arch-filtros', title: 'Buscador y filtros', text: 'Busca por matrícula, teléfono, propietario, marca o modelo, y combina con comercial, plataforma, tipo de archivado, estado previo, marca, provincia y rango de fechas de archivado. La tabla se actualiza sola.' },
  { sel: '#cv-arch-guide-tabla', title: 'Listado del archivo', text: 'Las mismas columnas del panel más la fecha de archivado, el motivo (automático por inactividad o manual), el comercial que la llevaba y los días que estuvo activa. Cualquier cabecera ordena la tabla. Junto al vehículo aparece el chip rojo «Ya registrado» si ese teléfono está repetido en el sistema: es el mismo aviso de Scrapeados y del panel, con el detalle de quién lo lleva.' },
  { sel: '#cv-arch-guide-tabla tbody tr:first-child td:last-child', title: 'Acciones de la fila', text: 'El ojo abre la ficha en solo lectura. El icono de reactivar te asigna la captación y la devuelve al pipeline (a su estado anterior o como nueva, tú eliges). La papelera, solo para administradores, la elimina.' },
  { sel: '#cv-bulk-bar', title: 'Acciones masivas', text: 'Marca varias filas con las casillas de la izquierda y reactívalas o elimínalas de una vez. Aparece automáticamente en cuanto seleccionas la primera.' },
  { sel: '#cv-arch-guide-exportar', title: 'Exportar', text: 'Descarga el archivo completo con los filtros aplicados en CSV, Excel o PDF, eligiendo el periodo y las columnas que quieres incluir.' }
];
</script>
<?= cv_guide_engine_js() ?>
<?= cv_shared_js() ?>
<script data-fragment-script="cv-archivo">
(function () {
  if (window.__cvArchivoInit) return;
  window.__cvArchivoInit = true;

  var ACTION = function (a) { return 'router.php?view=capt_archivo&action=' + a; };

  function destinoSelector() {
    window.__cvArchDestino = 'previo';
    return '<label style="display:block;margin-top:10px;font-size:12px;color:#475569;font-weight:600">Al reactivar, la captación vuelve a:' +
           '<select onchange="window.__cvArchDestino=this.value" style="display:block;margin-top:4px;width:100%;padding:6px 8px;border:1px solid #cbd5e1;border-radius:8px;font-size:12.5px">' +
           '<option value="previo">Su estado anterior al archivado</option>' +
           '<option value="nueva">Estado «Nueva»</option>' +
           '</select></label>';
  }

  window.cvArchReactivar = function (id, label) {
    cvConfirm('La captación <strong>' + label + '</strong> volverá al pipeline y quedará asignada a ti. Se avisará al comercial que la llevaba.'
              + destinoSelector(), function () {
      cvPost(ACTION('captacion_reactivar'), { id: id, destino: window.__cvArchDestino || 'previo' }, function (j) {
        if (j && j.ok !== false) cvReload('#cv-archivo-region');
      });
    }, { title: '¿Reactivar y asignártela?', okLabel: 'Sí, reactivar', danger: false });
  };

  window.cvArchBulkReactivar = function () {
    var ids = cvSelectedIds();
    if (!ids.length) { cvToast('No has seleccionado ninguna captación.', 'error'); return; }
    cvConfirm('Se reactivarán <strong>' + ids.length + '</strong> captaciones y quedarán asignadas a ti.'
              + destinoSelector(), function () {
      cvPost(ACTION('captacion_reactivar'), { ids: ids, destino: window.__cvArchDestino || 'previo' }, function (j) {
        if (j && j.ok !== false) cvReload('#cv-archivo-region');
      });
    }, { title: '¿Reactivar las seleccionadas?', okLabel: 'Sí, reactivar', danger: false });
  };

  window.cvArchEliminar = function (id, label) {
    cvConfirm('Se eliminará la captación archivada <strong>' + label + '</strong> (baja lógica: su historial se conserva).', function () {
      cvPost(ACTION('captacion_delete'), { id: id }, function (j) {
        if (j && j.ok !== false) cvReload('#cv-archivo-region');
      });
    }, { title: '¿Eliminar captación?', okLabel: 'Sí, eliminar' });
  };

  window.cvArchBulkEliminar = function () {
    var ids = cvSelectedIds();
    if (!ids.length) { cvToast('No has seleccionado ninguna captación.', 'error'); return; }
    cvConfirm('Se eliminarán <strong>' + ids.length + '</strong> captaciones archivadas (baja lógica: su historial se conserva).', function () {
      var pendientes = ids.slice();
      (function siguiente() {
        if (!pendientes.length) { cvToast('Captaciones eliminadas.', 'success'); cvReload('#cv-archivo-region'); return; }
        cvPost(ACTION('captacion_delete'), { id: pendientes.shift() }, function () { siguiente(); });
      })();
    }, { title: '¿Eliminar las seleccionadas?', okLabel: 'Sí, eliminar' });
  };

  // Evita repetir la misma consulta de filtros (el `change` al salir del campo
  // repetía la que el `input` ya había lanzado).
  var ultimaQuery = null;
  document.body.addEventListener('htmx:configRequest', function (evt) {
    var d = evt.detail || {};
    if (!d.elt || d.elt.id !== 'cv-arch-filtros') return;
    var pares = Object.keys(d.parameters || {}).sort().map(function (k) { return k + '=' + d.parameters[k]; }).join('&');
    if (pares === ultimaQuery) { evt.preventDefault(); return; }
    ultimaQuery = pares;
  });

  // Tras cada swap, sincronizar los campos del formulario con los parámetros
  // vivos de la región (los KPIs y los chips cambian filtros por su cuenta).
  document.body.addEventListener('htmx:afterSettle', function () {
    var reg = document.getElementById('cv-archivo-region');
    var form = document.getElementById('cv-arch-filtros');
    if (!reg || !form) return;
    var qs = new URLSearchParams((reg.getAttribute('data-url') || '').split('?')[1] || '');
    ['com', 'plat', 'tipo', 'ep', 'marca', 'prov', 'da', 'dh'].forEach(function (k) {
      var el = form.querySelector('[name="' + k + '"]');
      if (el && el !== document.activeElement) el.value = qs.get(k) || '';
    });
    var am = form.querySelector('input[type=hidden][name=am]');
    if (qs.get('am')) {
      if (!am) { am = document.createElement('input'); am.type = 'hidden'; am.name = 'am'; form.appendChild(am); }
      am.value = qs.get('am');
    } else if (am) {
      am.remove();
    }
  });
})();
</script>
