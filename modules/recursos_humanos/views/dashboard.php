<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/recursos_humanos/views/dashboard.php — panel del módulo Recursos Humanos.

require_once dirname(__DIR__) . '/includes/helpers.php';
if (!isset($pdo)) { $__db = dirname(__DIR__, 2) . '/db.php'; if (is_file($__db)) require_once $__db; }
if (!function_exists('s')) { function s($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); } }

$hoy = date('Y-m-d');

// Periodo del panel: day | week | month | year | range (default mes actual)
$periodo = in_array(($_GET['periodo'] ?? 'month'), ['day', 'week', 'month', 'year', 'range'], true) ? (string)($_GET['periodo'] ?? 'month') : 'month';
switch ($periodo) {
    case 'day':   $desde = $hoy; $hasta = $hoy; $periodoLbl = 'Hoy'; break;
    case 'week':  $desde = date('Y-m-d', strtotime('monday this week')); $hasta = date('Y-m-d', strtotime('sunday this week')); $periodoLbl = 'Esta semana'; break;
    case 'year':  $desde = date('Y') . '-01-01'; $hasta = date('Y') . '-12-31'; $periodoLbl = 'Este año'; break;
    case 'range':
        $desde = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['desde'] ?? '')) ? (string)$_GET['desde'] : date('Y-m-01');
        $hasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['hasta'] ?? '')) ? (string)$_GET['hasta'] : $hoy;
        $periodoLbl = 'Del ' . $desde . ' al ' . $hasta; break;
    default:      $desde = date('Y-m-01'); $hasta = date('Y-m-t'); $periodoLbl = 'Este mes'; break;
}

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kActivos = (int)$pdo->query("SELECT COUNT(*) FROM rrhh_empleados WHERE estado = 'activo'")->fetchColumn();
$kBaja    = (int)$pdo->query("SELECT COUNT(*) FROM rrhh_empleados WHERE estado = 'baja'")->fetchColumn();
$kDeps    = (int)$pdo->query("SELECT COUNT(*) FROM rrhh_departamentos WHERE activo = 1")->fetchColumn();
$stK = $pdo->prepare("SELECT COUNT(DISTINCT empleado_id) FROM rrhh_ausencias WHERE estado = 'aprobada' AND '{$hoy}' BETWEEN fecha_inicio AND fecha_fin");
$kAusHoy = (int)$pdo->query("SELECT COUNT(DISTINCT empleado_id) FROM rrhh_ausencias WHERE estado = 'aprobada' AND '{$hoy}' BETWEEN fecha_inicio AND fecha_fin")->fetchColumn();
$kPend   = (int)$pdo->query("SELECT COUNT(*) FROM rrhh_ausencias WHERE estado = 'pendiente'")->fetchColumn();
$mediaAnio = $pdo->query("SELECT AVG(puntuacion) FROM rrhh_evaluaciones WHERE substr(fecha,1,4) = '" . date('Y') . "'")->fetchColumn();
$kMedia = $mediaAnio !== null ? round((float)$mediaAnio, 1) : null;

// Overtime del mes desde el fichador
$fichadorOn = rrhh_fichador_activo($pdo);
$kExtra = null;
if ($fichadorOn) {
    $extra = 0;
    foreach (rrhh_fichador_resumen_mensual($pdo, null, date('Y-m-01'), $hoy) as $r) { $extra += (int)$r['extra']; }
    $kExtra = round($extra / 60, 1);
}

// ── Gráfica: empleados por departamento (barras) ────────────────────────────
$deps = $pdo->query("SELECT COALESCE(d.nombre,'Sin asignar') AS nombre, COALESCE(d.color,'#94a3b8') AS color, COUNT(e.id) AS n
    FROM rrhh_empleados e LEFT JOIN rrhh_departamentos d ON d.id = e.departamento_id
    WHERE e.estado = 'activo' GROUP BY d.id ORDER BY n DESC")->fetchAll(PDO::FETCH_ASSOC);
$chartDeps = [
    'grid' => ['left' => 8, 'right' => 16, 'top' => 20, 'bottom' => 8, 'containLabel' => true],
    'tooltip' => ['trigger' => 'axis', 'axisPointer' => ['type' => 'shadow']],
    'xAxis' => ['type' => 'category', 'data' => array_map(static fn($d) => $d['nombre'], $deps), 'axisLabel' => ['fontSize' => 10, 'interval' => 0, 'rotate' => count($deps) > 5 ? 25 : 0]],
    'yAxis' => ['type' => 'value', 'minInterval' => 1],
    'series' => [[
        'type' => 'bar', 'data' => array_map(static fn($d) => ['value' => (int)$d['n'], 'itemStyle' => ['color' => $d['color'], 'borderRadius' => [4, 4, 0, 0]]], $deps),
        'barMaxWidth' => 46, 'label' => ['show' => true, 'position' => 'top', 'fontSize' => 11],
    ]],
];

// ── Gráfica: tipos de contrato (pie) ────────────────────────────────────────
$labelsContrato = rrhh_tipos_contrato();
$paletaContrato = ['indefinido' => '#059669', 'temporal' => '#d97706', 'practicas' => '#6366f1', 'freelance' => '#0284c7', 'otro' => '#94a3b8'];
$rowsContrato = $pdo->query("SELECT tipo_contrato, COUNT(*) AS n FROM rrhh_empleados WHERE estado = 'activo' GROUP BY tipo_contrato")->fetchAll(PDO::FETCH_ASSOC);
$chartContratos = [
    'tooltip' => ['trigger' => 'item'],
    'legend' => ['bottom' => 0, 'left' => 'center', 'textStyle' => ['fontSize' => 11]],
    'series' => [[
        'type' => 'pie', 'radius' => ['42%', '68%'], 'center' => ['50%', '44%'], 'avoidLabelOverlap' => true,
        'itemStyle' => ['borderColor' => '#fff', 'borderWidth' => 2],
        'label' => ['show' => true, 'formatter' => "{b}: {c}", 'fontSize' => 11],
        'data' => array_map(static fn($r) => ['value' => (int)$r['n'], 'name' => $labelsContrato[$r['tipo_contrato']] ?? $r['tipo_contrato'], 'itemStyle' => ['color' => $paletaContrato[$r['tipo_contrato']] ?? '#94a3b8']], $rowsContrato),
    ]],
];

// ── Gráfica: horas trabajadas/extra por mes (línea, últimos 6m) ─────────────
$chartHoras = null;
if ($fichadorOn) {
    $res = rrhh_fichador_resumen_mensual($pdo, null, date('Y-m-01', strtotime('-5 months')), $hoy);
    if ($res) {
        $chartHoras = [
            'grid' => ['left' => 8, 'right' => 16, 'top' => 30, 'bottom' => 8, 'containLabel' => true],
            'tooltip' => ['trigger' => 'axis'],
            'legend' => ['top' => 0, 'right' => 0, 'textStyle' => ['fontSize' => 11]],
            'xAxis' => ['type' => 'category', 'data' => array_map(static fn($r) => $r['mes'], $res), 'axisLabel' => ['fontSize' => 10]],
            'yAxis' => ['type' => 'value', 'name' => 'h', 'nameTextStyle' => ['fontSize' => 10]],
            'series' => [
                ['name' => 'Trabajadas', 'type' => 'line', 'smooth' => true, 'data' => array_map(static fn($r) => round(((int)$r['worked']) / 60, 1), $res), 'itemStyle' => ['color' => '#6366f1'], 'areaStyle' => ['opacity' => 0.08]],
                ['name' => 'Extra', 'type' => 'line', 'smooth' => true, 'data' => array_map(static fn($r) => round(((int)$r['extra']) / 60, 1), $res), 'itemStyle' => ['color' => '#d97706']],
            ],
        ];
    }
}

// ── Alertas y absentismo ────────────────────────────────────────────────────
$alertas = rrhh_alertas($pdo);
$absentismo = array_slice(rrhh_absentismo_analisis($pdo), 0, 6);

$nivelColor = ['danger' => 'red', 'warning' => 'orange', 'info' => 'indigo', 'success' => 'emerald'];
$nivelIcon  = ['contrato' => 'file-contract', 'prueba' => 'user-clock', 'documento' => 'file-warning', 'cumple' => 'cake'];
$riesgoBadge = ['alto' => 'bg-red-100 text-red-700', 'medio' => 'bg-orange-100 text-orange-700', 'bajo' => 'bg-yellow-100 text-yellow-700'];

$periodos = ['day' => 'Día', 'week' => 'Semana', 'month' => 'Mes', 'year' => 'Año', 'range' => 'Rango'];
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Recursos Humanos';
    $moduleHeroDescription = 'Panel de personal · ' . (string) $periodoLbl;
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<section id="rrhh-dashboard" class="p-4 md:p-6 space-y-4">

  <!-- Encabezado + selector de periodo -->
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div class="flex items-center gap-1.5 bg-white border border-slate-200 rounded-lg p-1">
      <?php foreach ($periodos as $pk => $pl): ?>
        <a href="router.php?view=rrhh_dashboard&periodo=<?php echo $pk; ?>"
           hx-get="router.php?view=rrhh_dashboard&periodo=<?php echo $pk; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="px-2.5 py-1 rounded-md text-[12px] font-medium transition-colors <?php echo $periodo === $pk ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'; ?>"><?php echo s($pl); ?></a>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- KPIs -->
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
    <?php
    $kpis = [
      ['Empleados activos', $kActivos, 'user-check', 'emerald', 'router.php?view=rrhh_empleados&estado=activo'],
      ['De baja', $kBaja, 'user-x', 'red', 'router.php?view=rrhh_empleados&estado=baja'],
      ['Ausentes hoy', $kAusHoy, 'calendar-off', 'orange', 'router.php?view=rrhh_ausencias&vista=lista'],
      ['Solicitudes pendientes', $kPend, 'clock', 'amber', 'router.php?view=rrhh_ausencias&estado=pendiente'],
      ['Departamentos', $kDeps, 'building-2', 'indigo', 'router.php?view=rrhh_empleados&modo=organigrama'],
      ['Nota media (' . date('Y') . ')', $kMedia === null ? '—' : $kMedia, 'star', 'violet', 'router.php?view=rrhh_evaluaciones'],
    ];
    foreach ($kpis as [$lbl, $val, $ico, $col, $href]):
    ?>
    <a href="<?php echo s($href); ?>" hx-get="<?php echo s($href); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5 hover:border-<?php echo $col; ?>-300 hover:shadow transition-all group">
      <div class="flex items-center justify-between">
        <span class="text-[11px] text-slate-500 leading-tight"><?php echo s($lbl); ?></span>
        <i data-lucide="<?php echo $ico; ?>" class="w-4 h-4 text-<?php echo $col; ?>-500"></i>
      </div>
      <p class="text-2xl font-bold text-slate-900 mt-1 group-hover:text-<?php echo $col; ?>-600"><?php echo s((string)$val); ?></p>
    </a>
    <?php endforeach; ?>
  </div>

  <?php if ($fichadorOn): ?>
  <div class="bg-gradient-to-r from-indigo-50 to-white rounded-xl border border-indigo-100 p-3.5 flex items-center gap-3">
    <i data-lucide="alarm-clock" class="w-5 h-5 text-indigo-500 shrink-0"></i>
    <p class="text-[13px] text-slate-700">Horas extra acumuladas este mes (control horario): <span class="font-bold text-indigo-700"><?php echo s((string)$kExtra); ?> h</span></p>
    <a href="router.php?view=fichador_panel" hx-get="router.php?view=fichador_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="ml-auto text-[12px] font-medium text-indigo-600 hover:text-indigo-700">Ver Fichador →</a>
  </div>
  <?php else: ?>
  <div class="bg-slate-50 rounded-xl border border-slate-200 p-3.5 flex items-center gap-3">
    <i data-lucide="info" class="w-5 h-5 text-slate-400 shrink-0"></i>
    <p class="text-[13px] text-slate-600">Activa el módulo <strong>Fichador</strong> (control horario) para ver horas trabajadas, horas extra y detección de absentismo por fichajes.</p>
  </div>
  <?php endif; ?>

  <!-- Gráficas -->
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4 lg:col-span-2">
      <h3 class="text-[13px] font-semibold text-slate-900 mb-2">Empleados por departamento</h3>
      <div data-crm-chart="echarts" data-chart-config='<?php echo s(json_encode($chartDeps, JSON_UNESCAPED_UNICODE)); ?>' style="min-height:260px"></div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4">
      <h3 class="text-[13px] font-semibold text-slate-900 mb-2">Tipos de contrato</h3>
      <div data-crm-chart="echarts" data-chart-config='<?php echo s(json_encode($chartContratos, JSON_UNESCAPED_UNICODE)); ?>' style="min-height:260px"></div>
    </div>
  </div>

  <?php if ($chartHoras): ?>
  <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4">
    <h3 class="text-[13px] font-semibold text-slate-900 mb-2">Horas trabajadas y extra por mes <span class="text-slate-400 font-normal">· últimos 6 meses (Fichador)</span></h3>
    <div data-crm-chart="echarts" data-chart-config='<?php echo s(json_encode($chartHoras, JSON_UNESCAPED_UNICODE)); ?>' style="min-height:280px"></div>
  </div>
  <?php endif; ?>

  <!-- Alertas + Absentismo -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4">
      <div class="flex items-center justify-between mb-3">
        <h3 class="text-[13px] font-semibold text-slate-900 flex items-center gap-1.5"><i data-lucide="bell-ring" class="w-4 h-4 text-orange-500"></i> Alertas activas</h3>
        <span class="text-[11px] text-slate-400"><?php echo count($alertas); ?></span>
      </div>
      <?php if (!$alertas): ?>
        <p class="text-[12px] text-slate-400 py-6 text-center">Sin alertas. Todo en orden.</p>
      <?php else: ?>
      <ul class="space-y-1.5 max-h-80 overflow-y-auto">
        <?php foreach ($alertas as $al): $c = $nivelColor[$al['nivel']] ?? 'slate'; ?>
        <li>
          <a href="router.php?view=rrhh_empleado_detalle&id=<?php echo (int)$al['empleado_id']; ?><?php echo $al['tipo'] === 'documento' ? '&tab=documentos' : '&tab=datos'; ?>"
             hx-get="router.php?view=rrhh_empleado_detalle&id=<?php echo (int)$al['empleado_id']; ?><?php echo $al['tipo'] === 'documento' ? '&tab=documentos' : '&tab=datos'; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             class="flex items-center gap-2.5 p-2 rounded-lg hover:bg-slate-50 transition-colors">
            <span class="w-7 h-7 rounded-lg bg-<?php echo $c; ?>-100 text-<?php echo $c; ?>-600 flex items-center justify-center shrink-0">
              <i data-lucide="<?php echo $nivelIcon[$al['tipo']] ?? 'bell'; ?>" class="w-3.5 h-3.5"></i></span>
            <span class="min-w-0">
              <span class="block text-[12.5px] font-medium text-slate-800 truncate"><?php echo s($al['nombre']); ?></span>
              <span class="block text-[11px] text-slate-500 truncate"><?php echo s($al['texto']); ?></span>
            </span>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4">
      <div class="flex items-center justify-between mb-3">
        <h3 class="text-[13px] font-semibold text-slate-900 flex items-center gap-1.5"><i data-lucide="activity" class="w-4 h-4 text-red-500"></i> Riesgo de absentismo</h3>
        <span class="text-[11px] text-slate-400">IA · 90 días</span>
      </div>
      <?php if (!$absentismo): ?>
        <p class="text-[12px] text-slate-400 py-6 text-center">Sin patrones de absentismo detectados.</p>
      <?php else: ?>
      <ul class="space-y-2 max-h-80 overflow-y-auto">
        <?php foreach ($absentismo as $ab): ?>
        <li class="p-2.5 rounded-lg border border-slate-100 hover:border-slate-200 transition-colors">
          <div class="flex items-center justify-between gap-2">
            <a href="router.php?view=rrhh_empleado_detalle&id=<?php echo (int)$ab['empleado_id']; ?>"
               hx-get="router.php?view=rrhh_empleado_detalle&id=<?php echo (int)$ab['empleado_id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="text-[12.5px] font-medium text-slate-800 hover:text-indigo-600 truncate"><?php echo s($ab['nombre']); ?></a>
            <span class="text-[10px] font-bold uppercase px-1.5 py-0.5 rounded <?php echo $riesgoBadge[$ab['riesgo']] ?? 'bg-slate-100 text-slate-600'; ?>">Riesgo <?php echo s($ab['riesgo']); ?></span>
          </div>
          <ul class="mt-1 space-y-0.5">
            <?php foreach ($ab['motivos'] as $m): ?>
            <li class="text-[11px] text-slate-500 flex items-start gap-1"><i data-lucide="dot" class="w-3 h-3 mt-0.5 shrink-0"></i><?php echo s($m); ?></li>
            <?php endforeach; ?>
          </ul>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
  </div>

  <!-- Accesos rápidos -->
  <div class="flex flex-wrap gap-2">
    <a href="router.php?view=rrhh_empleado_form" hx-get="router.php?view=rrhh_empleado_form" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-slate-900 text-white text-sm font-semibold hover:bg-slate-700 transition-colors">
      <i data-lucide="user-plus" class="w-4 h-4"></i> Añadir empleado</a>
    <a href="router.php?view=rrhh_ausencias" hx-get="router.php?view=rrhh_ausencias" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition-colors">
      <i data-lucide="calendar-off" class="w-4 h-4"></i> Ausencias y vacaciones</a>
    <a href="router.php?view=rrhh_evaluaciones" hx-get="router.php?view=rrhh_evaluaciones" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition-colors">
      <i data-lucide="star" class="w-4 h-4"></i> Evaluaciones</a>
    <a href="router.php?view=rrhh_ajustes" hx-get="router.php?view=rrhh_ajustes" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition-colors">
      <i data-lucide="settings-2" class="w-4 h-4"></i> Ajustes</a>
  </div>
</section>

<script data-fragment-script="rrhh-dashboard">
(function () {
  if (window.lucide) window.lucide.createIcons();
  if (window.CRMECharts && window.CRMECharts.autoMount) window.CRMECharts.autoMount(document.getElementById('rrhh-dashboard'));
})();
</script>
