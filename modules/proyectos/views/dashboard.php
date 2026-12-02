<?php
/**
 * PROYECTOS · views/dashboard.php — vista proyectos_dashboard (BUILD_SPEC D0).
 *
 * Dashboard GLOBAL del módulo: KPIs clicables (proyectos activos, % avance
 * medio, hitos próximos 30d, tareas retrasadas, tareas sin responsable, riesgos
 * activos por nivel, horas del período vs presupuestadas), charts ECharts
 * (barras % avance por proyecto, línea horas acumuladas por semana, pastel de
 * distribución de carga por persona), semáforos de salud por proyecto, listas
 * (hitos próximos, tareas vencidas, riesgos altos abiertos), panel de
 * notificaciones no leídas del usuario (marcar leída / marcar todas) y
 * criterios de éxito por proyecto con su avance.
 *
 * Selector de PERÍODO (día/semana/mes/año/rango, defecto mes actual) + filtro
 * por cliente en un form FUERA de la región #pj-dash-region (patrón partial):
 * afectan a KPIs/charts/horas. Auto-refresh cada 60s del partial.
 * Fechas SIEMPRE calculadas en PHP (portabilidad SQL). data-module-root.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/plan.php';
pj_require('ver');

$flash   = $module_action_result ?? null;
$partial = (string)($_GET['partial'] ?? '') === '1';

// ── Período (defecto: mes actual) + cliente ─────────────────────────────────
$src = $_GET;
if (empty($src['period'])) { $src['period'] = 'month'; $src['month'] = date('Y-m'); }
[$desde, $hasta, $etiquetaPeriodo] = pj_export_period($src);
$fCliente = (int)($_GET['cliente'] ?? 0);
$projectDashboardContext = array_filter([
    'period' => $src['period'] ?? 'month',
    'day' => $src['day'] ?? '',
    'wday' => $src['wday'] ?? '',
    'month' => $src['month'] ?? '',
    'year' => $src['year'] ?? '',
    'from' => $src['from'] ?? '',
    'to' => $src['to'] ?? '',
    'cliente' => $fCliente > 0 ? $fCliente : '',
], static fn($value): bool => $value !== '' && $value !== null);
$projectDashboardQuery = http_build_query($projectDashboardContext);
$projectRoadmapUrl = 'router.php?view=proyectos_roadmap' . ($projectDashboardQuery !== '' ? '&' . $projectDashboardQuery : '');
$projectTeamUrl = 'router.php?view=proyectos_equipo' . ($projectDashboardQuery !== '' ? '&' . $projectDashboardQuery : '');

$hoy   = date('Y-m-d');
$en30  = (new DateTime('today'))->modify('+30 days')->format('Y-m-d');
$uid   = pj_current_user_id();

// Filtro de cliente reutilizable sobre p.*
$cliSql = ''; $cliParams = [];
if ($fCliente > 0) { $cliSql = ' AND p.client_id = ?'; $cliParams[] = $fCliente; }

// URL de la región (conserva período + cliente + partial): auto-refresh y filtros
$regionUrl = pj_qs(['partial' => '1']);

// ── Proyectos (no archivados, con filtro de cliente) ────────────────────────
$stP = $pdo->prepare("SELECT p.* FROM pj_proyectos p WHERE p.archivado = 0$cliSql ORDER BY (p.fase = 'cerrado'), p.fecha_inicio DESC, p.id DESC");
$stP->execute($cliParams);
$proyectos = $stP->fetchAll(PDO::FETCH_ASSOC);

$avances = [];
foreach ($proyectos as $p) { $avances[(int)$p['id']] = pj_avance_proyecto($pdo, (int)$p['id']); }
$activos = array_values(array_filter($proyectos, fn($p) => ($p['fase'] ?? '') !== 'cerrado'));

// ── KPIs ────────────────────────────────────────────────────────────────────
$kActivos = count($activos);
$sumAv = 0; foreach ($activos as $p) { $sumAv += $avances[(int)$p['id']]; }
$kAvanceMedio = $kActivos > 0 ? (int)round($sumAv / $kActivos) : 0;

$stH = $pdo->prepare("SELECT h.*, p.nombre AS proyecto_nombre FROM pj_hitos h JOIN pj_proyectos p ON p.id = h.proyecto_id
    WHERE p.archivado = 0$cliSql AND h.estado IN ('pendiente','en_curso') AND h.fecha_objetivo IS NOT NULL
      AND h.fecha_objetivo >= ? AND h.fecha_objetivo <= ? ORDER BY h.fecha_objetivo, h.id");
$stH->execute(array_merge($cliParams, [$hoy, $en30]));
$hitosProximos = $stH->fetchAll(PDO::FETCH_ASSOC);
$kHitos = count($hitosProximos);

$stT = $pdo->prepare("SELECT t.id, t.titulo, t.fecha_limite, t.estado, t.asignado_user_id, p.nombre AS proyecto_nombre, p.id AS pid
    FROM pj_tareas t JOIN pj_proyectos p ON p.id = t.proyecto_id
    WHERE p.archivado = 0$cliSql AND t.estado != 'hecho' AND t.fecha_limite IS NOT NULL AND t.fecha_limite < ?
    ORDER BY t.fecha_limite, t.id");
$stT->execute(array_merge($cliParams, [$hoy]));
$tareasVencidas = $stT->fetchAll(PDO::FETCH_ASSOC);
$kVencidas = count($tareasVencidas);

$stSR = $pdo->prepare("SELECT COUNT(*) FROM pj_tareas t JOIN pj_proyectos p ON p.id = t.proyecto_id
    WHERE p.archivado = 0$cliSql AND t.estado != 'hecho' AND (t.asignado_user_id IS NULL OR t.asignado_user_id = 0)");
$stSR->execute($cliParams);
$kSinResp = (int)$stSR->fetchColumn();

// Riesgos activos por nivel (abierto/seguimiento): 1-2 bajo · 3-4 medio · 6-9 alto
$stR = $pdo->prepare("SELECT r.*, p.nombre AS proyecto_nombre FROM pj_riesgos r JOIN pj_proyectos p ON p.id = r.proyecto_id
    WHERE p.archivado = 0$cliSql AND r.estado IN ('abierto','seguimiento') ORDER BY r.nivel DESC, r.id DESC");
$stR->execute($cliParams);
$riesgosActivos = $stR->fetchAll(PDO::FETCH_ASSOC);
$rAlto = $rMedio = $rBajo = 0;
$riesgosAltos = [];
foreach ($riesgosActivos as $r) {
    $n = (int)$r['nivel'];
    if ($n >= 6) { $rAlto++; $riesgosAltos[] = $r; }
    elseif ($n >= 3) { $rMedio++; }
    else { $rBajo++; }
}

// Horas del período vs presupuestadas (de los proyectos activos filtrados)
$hWhere = 'p.archivado = 0' . $cliSql; $hParams = $cliParams;
if ($desde !== null) { $hWhere .= ' AND h.fecha >= ?'; $hParams[] = $desde; }
if ($hasta !== null) { $hWhere .= ' AND h.fecha <= ?'; $hParams[] = $hasta; }
$stHoras = $pdo->prepare("SELECT h.fecha, h.horas FROM pj_horas h JOIN pj_proyectos p ON p.id = h.proyecto_id WHERE $hWhere ORDER BY h.fecha, h.id");
$stHoras->execute($hParams);
$horasPeriodoRows = $stHoras->fetchAll(PDO::FETCH_ASSOC);
$horasPeriodo = 0.0; foreach ($horasPeriodoRows as $hr) { $horasPeriodo += (float)$hr['horas']; }
$horasPresup = 0.0; foreach ($activos as $p) { $horasPresup += (float)($p['presupuesto_horas'] ?? 0); }

// ── Charts (ECharts vía data-crm-chart) ─────────────────────────────────────
// 1) Barras: % avance por proyecto (activos)
$avCats = []; $avData = [];
foreach ($activos as $p) {
    $avCats[] = mb_strlen($p['nombre']) > 22 ? mb_substr($p['nombre'], 0, 21) . '…' : $p['nombre'];
    $avData[] = $avances[(int)$p['id']];
}
$cfgAvance = [
    'chart'       => ['type' => 'bar', 'height' => 240, 'toolbar' => ['show' => false]],
    'series'      => [['name' => '% avance', 'data' => $avData]],
    'xaxis'       => ['categories' => $avCats, 'labels' => ['style' => ['fontSize' => '10px'], 'rotate' => -20]],
    'yaxis'       => ['max' => 100],
    'colors'      => ['#6366f1'],
    'dataLabels'  => ['enabled' => true],
    'plotOptions' => ['bar' => ['borderRadius' => 5, 'columnWidth' => '45%']],
    'grid'        => ['strokeDashArray' => 3],
];

// 2) Línea: horas acumuladas por semana (lunes de cada semana) dentro del período
$porSemana = [];
foreach ($horasPeriodoRows as $hr) {
    if (empty($hr['fecha']) || !strtotime((string)$hr['fecha'])) { continue; }
    $lunes = date('Y-m-d', strtotime('monday this week', strtotime((string)$hr['fecha'])));
    $porSemana[$lunes] = ($porSemana[$lunes] ?? 0.0) + (float)$hr['horas'];
}
ksort($porSemana);
$hCats = []; $hData = []; $acc = 0.0;
foreach ($porSemana as $lunes => $h) {
    $acc += $h;
    $hCats[] = date('d/m', strtotime($lunes));
    $hData[] = round($acc, 1);
}
$cfgHoras = [
    'chart'      => ['type' => 'line', 'height' => 240, 'toolbar' => ['show' => false]],
    'series'     => [['name' => 'Horas acumuladas', 'data' => $hData]],
    'xaxis'      => ['categories' => $hCats, 'labels' => ['style' => ['fontSize' => '10px']]],
    'colors'     => ['#0ea5e9'],
    'stroke'     => ['curve' => 'smooth', 'width' => 3],
    'markers'    => ['size' => 4],
    'dataLabels' => ['enabled' => false],
    'grid'       => ['strokeDashArray' => 3],
];

// 3) Pastel: distribución de carga por persona (pj_carga_equipo)
$carga = pj_carga_equipo($pdo, array_filter([
    'client_id' => $fCliente ?: null,
    'desde'     => $desde,
    'hasta'     => $hasta,
]));
$cargaConTareas = array_values(array_filter($carga, fn($c) => $c['pct_carga'] > 0 || $c['total'] > 0));
$pieLabels = []; $pieData = [];
foreach ($cargaConTareas as $c) { $pieLabels[] = $c['nombre']; $pieData[] = round($c['pct_carga'], 1); }
$cfgCarga = [
    'chart'  => ['type' => 'pie', 'height' => 240],
    'series' => $pieData,
    'labels' => $pieLabels,
    'legend' => ['position' => 'bottom', 'fontSize' => '11px'],
];

// ── Notificaciones no leídas del usuario actual ─────────────────────────────
$stN = $pdo->prepare('SELECT * FROM pj_notificaciones WHERE (user_id = ? OR user_id IS NULL) AND leida = 0 ORDER BY created_at DESC, id DESC LIMIT 12');
$stN->execute([$uid]);
$notifs = $stN->fetchAll(PDO::FETCH_ASSOC);
$notifColor = ['info' => 'indigo', 'success' => 'emerald', 'warning' => 'amber', 'error' => 'red'];
$notifIcon  = ['info' => 'info', 'success' => 'check-circle-2', 'warning' => 'alert-triangle', 'error' => 'circle-alert'];

// Clientes con proyectos para el filtro
$clientesFiltro = pj_clients_options(); // TODOS los clientes del CRM (no solo con proyectos)
foreach ($pdo->query('SELECT DISTINCT client_id, cliente_nombre FROM pj_proyectos WHERE client_id IS NOT NULL AND archivado = 0') as $c) {
    // nombre "congelado" del proyecto por si el cliente ya no existe en el CRM
    if (!isset($clientesFiltro[(int)$c['client_id']])) $clientesFiltro[(int)$c['client_id']] = (string)($c['cliente_nombre'] ?: pj_client_name((int)$c['client_id']));
}
asort($clientesFiltro, SORT_NATURAL | SORT_FLAG_CASE);

$estadosTarea = pj_estados_tarea();
$estadosHito  = pj_estados_hito();

ob_start(); ?>
<div id="pj-dash-region" data-url="<?= s($regionUrl) ?>"
     hx-get="<?= s($regionUrl) ?>" hx-trigger="every 60s" hx-target="#pj-dash-region" hx-swap="outerHTML"
     data-module-root="proyectos">
  <p class="text-[11px] text-secondary mb-3 flex items-center gap-1.5">
    <i data-lucide="calendar-range" class="w-3.5 h-3.5 text-indigo-400"></i>
    Período: <span class="font-semibold text-primary"><?= s($etiquetaPeriodo) ?></span>
    <?php if ($fCliente > 0): ?> · Cliente: <span class="font-semibold text-primary"><?= s(pj_client_name($fCliente)) ?></span><?php endif; ?>
    <span class="text-slate-300">· se actualiza solo cada 60&nbsp;s</span>
  </p>

  <div id="pj-guide-kpis"><?= pj_kpis([
      ['label' => 'Proyectos activos', 'value' => $kActivos, 'color' => 'indigo', 'icon' => 'folder-kanban',
       'url' => $projectRoadmapUrl],
      ['label' => '% avance medio', 'value' => $kAvanceMedio . '%', 'color' => 'violet', 'icon' => 'trending-up',
       'url' => $projectRoadmapUrl],
      ['label' => 'Hitos próximos 30d', 'value' => $kHitos, 'color' => 'sky', 'icon' => 'flag',
       'url' => $projectRoadmapUrl],
      ['label' => 'Tareas retrasadas', 'value' => $kVencidas, 'color' => $kVencidas > 0 ? 'red' : 'emerald', 'icon' => 'alarm-clock',
       'url' => $projectTeamUrl],
      ['label' => 'Sin responsable', 'value' => $kSinResp, 'color' => $kSinResp > 0 ? 'amber' : 'emerald', 'icon' => 'user-x',
       'url' => $projectTeamUrl],
      ['label' => 'Riesgos activos', 'value' => count($riesgosActivos), 'color' => $rAlto > 0 ? 'red' : ($rMedio > 0 ? 'amber' : 'emerald'), 'icon' => 'shield-alert',
       'sub' => $rAlto . ' altos · ' . $rMedio . ' medios · ' . $rBajo . ' bajos',
       'url' => $projectRoadmapUrl . '&salud=rojo'],
      ['label' => 'Horas período', 'value' => pj_horas_fmt($horasPeriodo), 'color' => 'blue', 'icon' => 'clock',
       'sub' => 'de ' . pj_horas_fmt($horasPresup) . ' presupuestadas',
       'url' => $projectTeamUrl],
  ], '#main-content', 'innerHTML') ?></div>

  <!-- Charts -->
  <div id="pj-guide-charts" class="grid grid-cols-1 lg:grid-cols-3 gap-3 mb-4">
    <div class="bg-surface rounded-xl border border-slate-200 p-3.5">
      <p class="text-[12px] font-semibold text-slate-600 mb-2 flex items-center gap-1.5"><i data-lucide="bar-chart-3" class="w-3.5 h-3.5 text-indigo-500"></i>% Avance por proyecto</p>
      <?php if ($avData): ?>
        <div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($cfgAvance)) ?>" style="min-height:240px"></div>
      <?php else: ?><p class="text-[12px] text-secondary py-8 text-center">Sin proyectos activos en este filtro.</p><?php endif; ?>
    </div>
    <div class="bg-surface rounded-xl border border-slate-200 p-3.5">
      <p class="text-[12px] font-semibold text-slate-600 mb-2 flex items-center gap-1.5"><i data-lucide="line-chart" class="w-3.5 h-3.5 text-sky-500"></i>Horas acumuladas por semana</p>
      <?php if ($hData): ?>
        <div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($cfgHoras)) ?>" style="min-height:240px"></div>
      <?php else: ?><p class="text-[12px] text-secondary py-8 text-center">Sin horas registradas en el período.</p><?php endif; ?>
    </div>
    <div class="bg-surface rounded-xl border border-slate-200 p-3.5">
      <p class="text-[12px] font-semibold text-slate-600 mb-2 flex items-center gap-1.5"><i data-lucide="pie-chart" class="w-3.5 h-3.5 text-violet-500"></i>Distribución de carga por persona</p>
      <?php if ($pieData): ?>
        <div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($cfgCarga)) ?>" style="min-height:240px"></div>
      <?php else: ?><p class="text-[12px] text-secondary py-8 text-center">Sin tareas asignadas en este filtro.</p><?php endif; ?>
    </div>
  </div>

  <!-- Semáforos de salud por proyecto -->
  <div id="pj-guide-salud" class="bg-surface rounded-xl border border-slate-200 p-3.5 mb-4">
    <p class="text-[12px] font-semibold text-slate-600 mb-2.5 flex items-center gap-1.5"><i data-lucide="activity" class="w-3.5 h-3.5 text-indigo-500"></i>Salud de los proyectos</p>
    <?php if (!$proyectos): ?>
      <p class="text-[12px] text-secondary">No hay proyectos para este filtro.</p>
    <?php else: ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
      <?php foreach ($proyectos as $p): $pid = (int)$p['id']; ?>
        <a href="router.php?view=proyectos_detalle&id=<?= $pid ?>" hx-get="router.php?view=proyectos_detalle&id=<?= $pid ?>"
           hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="flex items-center justify-between gap-2 px-3 py-2 rounded-lg border border-slate-200 hover:border-indigo-300 hover:bg-indigo-50/40 transition-colors">
          <span class="min-w-0 flex-1">
            <span class="block text-[12.5px] font-semibold text-primary truncate"><?= s($p['nombre']) ?></span>
            <span class="block text-[11px] text-secondary truncate"><?= s($p['cliente_nombre'] ?: pj_client_name((int)$p['client_id'])) ?> · <?= s(pj_fases()[$p['fase']]['label'] ?? $p['fase']) ?></span>
          </span>
          <span class="flex items-center gap-2 shrink-0">
            <span class="text-[11px] font-semibold text-secondary tabular-nums"><?= (int)$avances[$pid] ?>%</span>
            <?= pj_semaforo($p['salud']) ?>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- Listas + Notificaciones -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 mb-4">
    <!-- Hitos próximos 30d -->
    <div id="pj-guide-hitos" class="bg-surface rounded-xl border border-slate-200 p-3.5">
      <p class="text-[12px] font-semibold text-slate-600 mb-2 flex items-center gap-1.5"><i data-lucide="flag" class="w-3.5 h-3.5 text-sky-500"></i>Hitos próximos (30 días)</p>
      <?php if (!$hitosProximos): ?>
        <p class="text-[12px] text-secondary py-2">No hay hitos en los próximos 30 días.</p>
      <?php else: ?>
      <ul class="divide-y divide-slate-100">
        <?php foreach ($hitosProximos as $h): $dias = pj_days_until($h['fecha_objetivo']); ?>
        <li class="py-1.5 flex items-center justify-between gap-2">
          <a href="router.php?view=proyectos_detalle&id=<?= (int)$h['proyecto_id'] ?>&tab=entregas"
             hx-get="router.php?view=proyectos_detalle&id=<?= (int)$h['proyecto_id'] ?>&tab=entregas" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="min-w-0 flex-1">
            <span class="block text-[12.5px] font-medium text-primary truncate">◆ <?= s($h['nombre']) ?></span>
            <span class="block text-[11px] text-secondary truncate"><?= s($h['proyecto_nombre']) ?></span>
          </a>
          <span class="text-right shrink-0">
            <span class="block text-[11.5px] font-semibold <?= $dias !== null && $dias <= 7 ? 'text-amber-600' : 'text-secondary' ?> whitespace-nowrap"><?= pj_date_es($h['fecha_objetivo']) ?></span>
            <span class="block text-[10.5px] text-slate-400"><?= $dias !== null ? ($dias === 0 ? 'hoy' : 'en ' . $dias . ' d') : '' ?></span>
          </span>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>

    <!-- Tareas vencidas -->
    <div class="bg-surface rounded-xl border border-slate-200 p-3.5">
      <p class="text-[12px] font-semibold text-slate-600 mb-2 flex items-center gap-1.5"><i data-lucide="alarm-clock" class="w-3.5 h-3.5 text-red-500"></i>Tareas vencidas</p>
      <?php if (!$tareasVencidas): ?>
        <p class="text-[12px] text-secondary py-2">Sin tareas vencidas. 🎉</p>
      <?php else: ?>
      <ul class="divide-y divide-slate-100">
        <?php foreach (array_slice($tareasVencidas, 0, 12) as $t): ?>
        <li class="py-1.5 flex items-center justify-between gap-2">
          <a href="router.php?view=proyectos_cronograma&pid=<?= (int)$t['pid'] ?>"
             hx-get="router.php?view=proyectos_cronograma&pid=<?= (int)$t['pid'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="min-w-0 flex-1">
            <span class="block text-[12.5px] font-medium text-primary truncate"><?= s($t['titulo']) ?></span>
            <span class="block text-[11px] text-secondary truncate"><?= s($t['proyecto_nombre']) ?> · <?= s(pj_users_options()[(int)$t['asignado_user_id']] ?? 'sin responsable') ?></span>
          </a>
          <span class="text-right shrink-0">
            <span class="block text-[11.5px] font-semibold text-red-600 whitespace-nowrap"><?= pj_date_es($t['fecha_limite']) ?></span>
            <span class="inline-block mt-0.5"><?= pj_badge($estadosTarea, $t['estado']) ?></span>
          </span>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php if (count($tareasVencidas) > 12): ?><p class="text-[11px] text-secondary mt-1.5">y <?= count($tareasVencidas) - 12 ?> más…</p><?php endif; ?>
      <?php endif; ?>
    </div>

    <!-- Riesgos altos abiertos -->
    <div class="bg-surface rounded-xl border border-slate-200 p-3.5">
      <p class="text-[12px] font-semibold text-slate-600 mb-2 flex items-center gap-1.5"><i data-lucide="shield-alert" class="w-3.5 h-3.5 text-red-500"></i>Riesgos altos abiertos</p>
      <?php if (!$riesgosAltos): ?>
        <p class="text-[12px] text-secondary py-2">Sin riesgos de nivel alto abiertos.</p>
      <?php else: ?>
      <ul class="divide-y divide-slate-100">
        <?php foreach ($riesgosAltos as $r): ?>
        <li class="py-1.5 flex items-center justify-between gap-2">
          <a href="router.php?view=proyectos_detalle&id=<?= (int)$r['proyecto_id'] ?>&tab=riesgos"
             hx-get="router.php?view=proyectos_detalle&id=<?= (int)$r['proyecto_id'] ?>&tab=riesgos" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="min-w-0 flex-1">
            <span class="block text-[12.5px] font-medium text-primary truncate"><?= s($r['descripcion']) ?></span>
            <span class="block text-[11px] text-secondary truncate"><?= s($r['proyecto_nombre']) ?></span>
          </a>
          <span class="<?= htmlspecialchars(ui_badge_classes('danger', 'soft', 'sm'), ENT_QUOTES) ?> shrink-0 justify-center min-w-[26px] h-6" title="Nivel <?= (int)$r['nivel'] ?>">N<?= (int)$r['nivel'] ?></span>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>

    <!-- Notificaciones del módulo -->
    <div id="pj-guide-notifs" class="bg-surface rounded-xl border border-slate-200 p-3.5" data-pj-notif-panel>
      <div class="flex items-center justify-between gap-2 mb-2">
        <p class="text-[12px] font-semibold text-slate-600 flex items-center gap-1.5"><i data-lucide="bell" class="w-3.5 h-3.5 text-indigo-500"></i>Notificaciones sin leer
          <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'xs'), ENT_QUOTES) ?>" data-pj-notif-badge><?= count($notifs) ?></span></p>
        <?php if ($notifs): ?>
        <button type="button" data-pj-notif-read-all class="text-[11px] font-semibold text-indigo-600 hover:text-indigo-500">Marcar todas</button>
        <?php endif; ?>
      </div>
      <?php if (!$notifs): ?>
        <p class="text-[12px] text-secondary py-2" data-pj-notif-empty>No tienes notificaciones sin leer.</p>
      <?php else: ?>
      <ul class="divide-y divide-slate-100" data-pj-notif-list>
        <?php foreach ($notifs as $n): $col = $notifColor[$n['tipo']] ?? 'indigo'; $ic = $notifIcon[$n['tipo']] ?? 'info'; ?>
        <li class="py-1.5 flex items-start justify-between gap-2" data-pj-notif="<?= (int)$n['id'] ?>">
          <span class="min-w-0 flex-1 flex items-start gap-2">
            <i data-lucide="<?= s($ic) ?>" class="w-3.5 h-3.5 mt-0.5 shrink-0 <?= s(pj_color_classes($col)['text']) ?>"></i>
            <span class="min-w-0">
              <?php if (!empty($n['link'])): ?>
              <a href="<?= s($n['link']) ?>" hx-get="<?= s($n['link']) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="block text-[12.5px] font-medium text-primary hover:text-indigo-600 truncate"><?= s($n['titulo']) ?></a>
              <?php else: ?>
              <span class="block text-[12.5px] font-medium text-primary truncate"><?= s($n['titulo']) ?></span>
              <?php endif; ?>
              <?php if (!empty($n['mensaje'])): ?><span class="block text-[11px] text-secondary"><?= s($n['mensaje']) ?></span><?php endif; ?>
              <span class="block text-[10.5px] text-slate-400"><?= s(pj_ago($n['created_at'])) ?></span>
            </span>
          </span>
          <button type="button" data-pj-notif-read="<?= (int)$n['id'] ?>" title="Marcar como leída"
                  class="shrink-0 inline-flex items-center justify-center w-6 h-6 rounded-md text-slate-400 hover:bg-emerald-50 hover:text-emerald-600">
            <i data-lucide="check" class="w-3.5 h-3.5"></i></button>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
  </div>

  <!-- Criterios de éxito por proyecto con su avance -->
  <div id="pj-guide-criterios" class="bg-surface rounded-xl border border-slate-200 p-3.5">
    <p class="text-[12px] font-semibold text-slate-600 mb-2.5 flex items-center gap-1.5"><i data-lucide="target" class="w-3.5 h-3.5 text-emerald-500"></i>Criterios de éxito por proyecto</p>
    <?php
    $conCriterios = array_values(array_filter($proyectos, fn($p) => trim((string)($p['criterios_exito'] ?? '')) !== ''));
    if (!$conCriterios): ?>
      <p class="text-[12px] text-secondary">Ningún proyecto del filtro tiene criterios de éxito definidos.</p>
    <?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
      <?php foreach ($conCriterios as $p): $pid = (int)$p['id'];
          $lineas = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$p['criterios_exito']))); ?>
      <div class="rounded-lg border border-slate-200 p-3">
        <div class="flex items-center justify-between gap-2 mb-2">
          <a href="router.php?view=proyectos_detalle&id=<?= $pid ?>" hx-get="router.php?view=proyectos_detalle&id=<?= $pid ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="text-[12.5px] font-semibold text-primary hover:text-indigo-600 truncate"><?= s($p['nombre']) ?></a>
          <span class="shrink-0" style="min-width:110px"><?= pj_progress_bar($avances[$pid]) ?></span>
        </div>
        <ul class="space-y-1">
          <?php foreach ($lineas as $l): ?>
          <li class="text-[12px] text-secondary flex items-start gap-1.5"><i data-lucide="check-circle-2" class="w-3.5 h-3.5 mt-0.5 shrink-0 text-emerald-400"></i><span><?= s($l) ?></span></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }

// Valores actuales del selector de período para pintar el form
$curPeriod = strtolower((string)($_GET['period'] ?? 'month'));
$periodAlias = ['mes' => 'month', 'dia' => 'day', 'semana' => 'week', 'anio' => 'year', 'ano' => 'year', 'año' => 'year', 'rango' => 'range', 'todo' => 'all', 'all' => 'all', 'month' => 'month', 'day' => 'day', 'week' => 'week', 'year' => 'year', 'range' => 'range'];
$curPeriod = $periodAlias[$curPeriod] ?? 'month';

$exportExtra = array_filter([
    'period' => $curPeriod, 'day' => $_GET['day'] ?? '', 'wday' => $_GET['wday'] ?? '',
    'month' => $_GET['month'] ?? '', 'year' => $_GET['year'] ?? '', 'from' => $_GET['from'] ?? '', 'to' => $_GET['to'] ?? '',
    'cliente' => $fCliente ?: '',
], fn($v) => $v !== '' && $v !== null);
?>
<div data-module-root="proyectos" x-data>
  <?= pj_flash_toast($flash) ?><?= pj_saved_toast() ?>
  <?= pj_page_header('layout-dashboard', 'Dashboard de proyectos', 'Estado global de la cartera: KPIs, avance, carga, hitos, riesgos y notificaciones',
        '<span id="pj-guide-export">' . pj_export_menu('router.php?view=proyectos_dashboard&action=dash_export', $exportExtra) . '</span>'
        . pj_guide_button('dashboard')) ?>

  <!-- Filtros de período + cliente FUERA de la región (patrón partial) -->
  <form id="pj-guide-filtros" hx-get="router.php?view=proyectos_dashboard" hx-target="#pj-dash-region" hx-swap="outerHTML"
        hx-trigger="change, submit" class="flex flex-wrap items-end gap-2 mb-4"
        x-data="{ period: '<?= s($curPeriod) ?>' }">
    <input type="hidden" name="view" value="proyectos_dashboard">
    <input type="hidden" name="partial" value="1">
    <div>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Período</label>
      <select name="period" x-model="period" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[13px] bg-white">
        <option value="day">Por día</option>
        <option value="week">Por semana</option>
        <option value="month">Por mes</option>
        <option value="year">Por año</option>
        <option value="range">Por rango</option>
        <option value="all">Todo</option>
      </select>
    </div>
    <div x-show="period==='day'" x-cloak>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Día</label>
      <input type="date" name="day" value="<?= s((string)($_GET['day'] ?? date('Y-m-d'))) ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
    </div>
    <div x-show="period==='week'" x-cloak>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Semana (cualquier día)</label>
      <input type="date" name="wday" value="<?= s((string)($_GET['wday'] ?? date('Y-m-d'))) ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
    </div>
    <div x-show="period==='month'" x-cloak>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Mes</label>
      <input type="month" name="month" value="<?= s((string)($_GET['month'] ?? date('Y-m'))) ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
    </div>
    <div x-show="period==='year'" x-cloak>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Año</label>
      <input type="number" name="year" min="2000" max="2100" value="<?= s((string)($_GET['year'] ?? date('Y'))) ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>" style="width:100px">
    </div>
    <div x-show="period==='range'" x-cloak class="flex items-end gap-1.5">
      <div>
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Desde</label>
        <input type="date" name="from" value="<?= s((string)($_GET['from'] ?? '')) ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
      </div>
      <div>
        <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Hasta</label>
        <input type="date" name="to" value="<?= s((string)($_GET['to'] ?? '')) ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
      </div>
    </div>
    <div>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Cliente</label>
      <select name="cliente" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[13px] bg-white">
        <option value="">Todos los clientes</option>
        <?php foreach ($clientesFiltro as $cid => $cn): ?>
          <option value="<?= $cid ?>" <?= $fCliente === $cid ? 'selected' : '' ?>><?= s($cn) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </form>

  <?= $region ?>
</div>
<?php
// JS del dashboard (guard __pjDashInit + delegación en document, HTMX-safe).
echo <<<'HTML'
<script data-fragment-script="pj-dash">
(function () {
  if (window.__pjDashInit) return;
  window.__pjDashInit = true;

  function removeNotif(id) {
    var li = document.querySelector('[data-pj-notif="' + id + '"]');
    if (li) li.remove();
    var badge = document.querySelector('[data-pj-notif-badge]');
    var list = document.querySelector('[data-pj-notif-list]');
    var rest = list ? list.querySelectorAll('[data-pj-notif]').length : 0;
    if (badge) badge.textContent = rest;
    if (rest === 0 && list) {
      var panel = document.querySelector('[data-pj-notif-panel]');
      list.remove();
      var allBtn = panel && panel.querySelector('[data-pj-notif-read-all]');
      if (allBtn) allBtn.remove();
      if (panel) { var p = document.createElement('p'); p.className = 'text-[12px] text-secondary py-2'; p.textContent = 'No tienes notificaciones sin leer.'; panel.appendChild(p); }
    }
  }

  document.addEventListener('click', function (e) {
    var readBtn = e.target.closest('[data-pj-notif-read]');
    if (readBtn) {
      e.preventDefault();
      var id = readBtn.getAttribute('data-pj-notif-read');
      window.pjPost('router.php?view=proyectos_dashboard&action=notif_read', { id: id }, function (j) {
        if (j && j.ok) removeNotif(id);
      });
      return;
    }
    var allBtn = e.target.closest('[data-pj-notif-read-all]');
    if (allBtn) {
      e.preventDefault();
      window.pjPost('router.php?view=proyectos_dashboard&action=notif_read_all', {}, function (j) {
        if (j && j.ok) {
          var badge = document.querySelector('[data-pj-notif-badge]');
          if (badge) badge.textContent = '0';
          var list = document.querySelector('[data-pj-notif-list]');
          if (list) list.remove();
          allBtn.remove();
          var panel = document.querySelector('[data-pj-notif-panel]');
          if (panel) { var p = document.createElement('p'); p.className = 'text-[12px] text-secondary py-2'; p.textContent = 'No tienes notificaciones sin leer.'; panel.appendChild(p); }
        }
      });
      return;
    }
  });
})();
</script>
HTML;
?>
<script data-fragment-script="pj-guide-steps-dashboard">
window.pjGuideSteps = window.pjGuideSteps || {};
window.pjGuideSteps.dashboard = [
  { sel: null, title: 'Dashboard de proyectos', text: 'Vista global de toda la cartera de proyectos activos: avance, carga del equipo, hitos y riesgos próximos, y notificaciones. Se actualiza sola cada 60 segundos.' },
  { sel: '#pj-guide-filtros', title: 'Período y cliente', text: 'Cambia el período (día, semana, mes, año o un rango de fechas) para acotar las horas y notificaciones mostradas, y filtra por un cliente concreto para ver solo sus proyectos.' },
  { sel: '#pj-guide-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Proyectos activos, % de avance medio, hitos que vencen en 30 días, tareas retrasadas, tareas sin responsable asignado, riesgos activos (desglosados por nivel bajo/medio/alto) y horas del período frente a las presupuestadas. Haz clic en cualquiera para ir directo al listado filtrado.' },
  { sel: '#pj-guide-charts', title: 'Gráficos', text: 'Tres vistas: % de avance por proyecto activo, horas acumuladas por semana dentro del período elegido, y distribución de la carga de trabajo entre las personas del equipo.' },
  { sel: '#pj-guide-salud', title: 'Salud de los proyectos', text: 'Un semáforo (verde/ámbar/rojo) por proyecto que resume su estado general a simple vista, junto a su % de avance. Haz clic en cualquiera para abrir su ficha completa.' },
  { sel: '#pj-guide-hitos', title: 'Hitos próximos', text: 'Entregas o fechas clave (hitos) que vencen en los próximos 30 días, ordenadas por cercanía. Un hito en menos de 7 días se resalta en ámbar.' },
  { sel: '#pj-guide-notifs', title: 'Notificaciones', text: 'Avisos del módulo pendientes de leer (por ejemplo, un riesgo elevado o una tarea vencida). Márcalas una a una o todas a la vez con el botón «Marcar todas».' },
  { sel: '#pj-guide-criterios', title: 'Criterios de éxito', text: 'Para los proyectos que tienen definidos sus criterios de éxito, se muestran aquí junto a la barra de avance del proyecto, para comprobar de un vistazo si se están cumpliendo.' },
  { sel: '#pj-guide-export', title: 'Exportar', text: 'Descarga los datos del dashboard (con el período y cliente que tengas seleccionados) en Excel o PDF.' }
];
</script>
<?= pj_guide_engine_js() ?>
<?= pj_shared_js() ?>
