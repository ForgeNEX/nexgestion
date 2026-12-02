<?php
/**
 * RRHH · Evaluaciones de desempeño.
 * KPIs · listado con búsqueda tiempo real (?partial=table → #rrhh-eval-region) ·
 * filas expandibles (comentarios, plan de mejora, objetivos) · gráfica ECharts
 * (evolución por empleado o media por departamento) · form modal con objetivos
 * dinámicos (Alpine) · exportación csv/xls/pdf.
 * Soporta &empleado_id=N (filtro) y &nueva=1 (abre el form preseleccionado).
 */
require_once dirname(__DIR__) . '/includes/helpers.php';
if (!isset($pdo)) { $__db = dirname(__DIR__, 2) . '/db.php'; if (is_file($__db)) require_once $__db; }
$flash = $module_action_result ?? null;

if (!function_exists('s')) {
    function s(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }
}

$partial = ($_GET['partial'] ?? '') === 'table';
$hoy     = date('Y-m-d');
$anio    = date('Y');

// ── Query-string conservando filtros ─────────────────────────────────────────
if (!function_exists('rrhh_eval_qs')) {
    function rrhh_eval_qs(array $set = [], array $unset = []): string {
        $keep = ['q', 'empleado_id', 'dep', 'per', 'rmin', 'rmax', 'fd', 'fh', 'sin_eval', 'p'];
        $params = [];
        foreach ($keep as $k) {
            if (isset($_GET[$k]) && $_GET[$k] !== '') $params[$k] = (string)$_GET[$k];
        }
        foreach ($unset as $k) unset($params[$k]);
        foreach ($set as $k => $v) {
            if ($v === null || $v === '') unset($params[$k]); else $params[$k] = (string)$v;
        }
        return 'router.php?' . http_build_query(array_merge(['view' => 'rrhh_evaluaciones'], $params));
    }
}

// ── Filtros server-side ──────────────────────────────────────────────────────
$fQ    = trim((string)($_GET['q'] ?? ''));
$fEmp  = (int)($_GET['empleado_id'] ?? 0);
$fDep  = (int)($_GET['dep'] ?? 0);
$fPer  = trim((string)($_GET['per'] ?? ''));
$fRmin = (int)($_GET['rmin'] ?? 0);
$fRmax = (int)($_GET['rmax'] ?? 0);
$fFd   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['fd'] ?? '')) ? (string)$_GET['fd'] : '';
$fFh   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['fh'] ?? '')) ? (string)$_GET['fh'] : '';
$fSin  = ($_GET['sin_eval'] ?? '') === '1';

$where  = '1=1';
$params = [];
if ($fQ !== '')  { $where .= ' AND (emp.nombre LIKE :q OR ev.periodo LIKE :q OR eva.nombre LIKE :q OR ev.comentarios LIKE :q)'; $params[':q'] = '%' . $fQ . '%'; }
if ($fEmp > 0)   { $where .= ' AND ev.empleado_id = :emp';       $params[':emp'] = $fEmp; }
if ($fDep > 0)   { $where .= ' AND emp.departamento_id = :dep';  $params[':dep'] = $fDep; }
if ($fPer !== ''){ $where .= ' AND ev.periodo LIKE :per';        $params[':per'] = '%' . $fPer . '%'; }
if ($fRmin >= 1) { $where .= ' AND ev.puntuacion >= :rmin';      $params[':rmin'] = $fRmin; }
if ($fRmax >= 1) { $where .= ' AND ev.puntuacion <= :rmax';      $params[':rmax'] = $fRmax; }
if ($fFd !== '') { $where .= ' AND ev.fecha >= :fd';             $params[':fd'] = $fFd; }
if ($fFh !== '') { $where .= ' AND ev.fecha <= :fh';             $params[':fh'] = $fFh; }

$chips = [];
if ($fQ !== '')  $chips[] = ['k' => 'q',           'label' => 'Buscar: ' . $fQ];
if ($fDep > 0) {
    $stD = $pdo->prepare('SELECT nombre FROM rrhh_departamentos WHERE id = ?'); $stD->execute([$fDep]);
    $chips[] = ['k' => 'dep', 'label' => 'Departamento: ' . (string)($stD->fetchColumn() ?: $fDep)];
}
if ($fPer !== '') $chips[] = ['k' => 'per',        'label' => 'Periodo: ' . $fPer];
if ($fRmin >= 1)  $chips[] = ['k' => 'rmin',       'label' => 'Nota ≥ ' . $fRmin];
if ($fRmax >= 1)  $chips[] = ['k' => 'rmax',       'label' => 'Nota ≤ ' . $fRmax];
if ($fFd !== '')  $chips[] = ['k' => 'fd',         'label' => 'Desde ' . $fFd];
if ($fFh !== '')  $chips[] = ['k' => 'fh',         'label' => 'Hasta ' . $fFh];
if ($fSin)        $chips[] = ['k' => 'sin_eval',   'label' => 'Sin evaluación en 12 meses'];

// ── Datos maestros ───────────────────────────────────────────────────────────
$departamentos = $pdo->query('SELECT id, nombre FROM rrhh_departamentos WHERE activo = 1 ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC);
$empleadosAll  = $pdo->query("SELECT id, nombre, estado, responsable_id, user_id FROM rrhh_empleados ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
$empleadosActivos = array_values(array_filter($empleadosAll, static fn($e) => $e['estado'] === 'activo'));
$respMap = [];
foreach ($empleadosAll as $e) { if (!empty($e['responsable_id'])) $respMap[(int)$e['id']] = (int)$e['responsable_id']; }

$empFiltradoNombre = '';
if ($fEmp > 0) {
    foreach ($empleadosAll as $e) { if ((int)$e['id'] === $fEmp) { $empFiltradoNombre = (string)$e['nombre']; break; } }
    if ($empFiltradoNombre !== '') array_unshift($chips, ['k' => 'empleado_id', 'label' => 'Empleado: ' . $empFiltradoNombre]);
}

// ── KPIs ─────────────────────────────────────────────────────────────────────
$stK = $pdo->prepare("SELECT COUNT(*) AS n, AVG(puntuacion) AS media FROM rrhh_evaluaciones WHERE substr(fecha,1,4) = ?");
$stK->execute([$anio]);
$kAnio = $stK->fetch(PDO::FETCH_ASSOC) ?: ['n' => 0, 'media' => null];
$kpiMedia = $kAnio['media'] !== null ? number_format((float)$kAnio['media'], 1, ',', '.') : '—';
$kpiNum   = (int)$kAnio['n'];

$lim12 = date('Y-m-d', strtotime('-12 months'));
$stK = $pdo->prepare("SELECT COUNT(*) FROM rrhh_empleados e WHERE e.estado = 'activo'
    AND e.id NOT IN (SELECT empleado_id FROM rrhh_evaluaciones WHERE fecha >= ?)");
$stK->execute([$lim12]);
$kpiSinEval = (int)$stK->fetchColumn();

$stK = $pdo->prepare("SELECT COUNT(*) AS t, SUM(CASE WHEN o.estado = 'cumplido' THEN 1 ELSE 0 END) AS c
    FROM rrhh_evaluacion_objetivos o JOIN rrhh_evaluaciones ev ON ev.id = o.evaluacion_id
    WHERE substr(ev.fecha,1,4) = ?");
$stK->execute([$anio]);
$kObj = $stK->fetch(PDO::FETCH_ASSOC) ?: ['t' => 0, 'c' => 0];
$kpiObjPct = (int)$kObj['t'] > 0 ? round(100 * (int)$kObj['c'] / (int)$kObj['t']) : null;

// ── Listado paginado ─────────────────────────────────────────────────────────
$perPage = 25;
$page    = max(1, (int)($_GET['p'] ?? 1));
$stC = $pdo->prepare("SELECT COUNT(*) FROM rrhh_evaluaciones ev
    JOIN rrhh_empleados emp ON emp.id = ev.empleado_id
    LEFT JOIN rrhh_empleados eva ON eva.id = ev.evaluador_id
    WHERE {$where}");
$stC->execute($params);
$total    = (int)$stC->fetchColumn();
$lastPage = max(1, (int)ceil($total / $perPage));
$page     = min($page, $lastPage);
$offset   = ($page - 1) * $perPage;

$st = $pdo->prepare("SELECT ev.*, emp.nombre AS emp_nombre, emp.foto_path AS emp_foto, emp.puesto AS emp_puesto,
        d.nombre AS dep_nombre, eva.nombre AS eva_nombre
    FROM rrhh_evaluaciones ev
    JOIN rrhh_empleados emp ON emp.id = ev.empleado_id
    LEFT JOIN rrhh_departamentos d ON d.id = emp.departamento_id
    LEFT JOIN rrhh_empleados eva ON eva.id = ev.evaluador_id
    WHERE {$where} ORDER BY ev.fecha DESC, ev.id DESC LIMIT {$perPage} OFFSET {$offset}");
$st->execute($params);
$evaluaciones = $st->fetchAll(PDO::FETCH_ASSOC);

// Objetivos de las evaluaciones de la página (agrupados en PHP)
$objetivosPorEval = [];
$ids = array_map(static fn($r) => (int)$r['id'], $evaluaciones);
if ($ids) {
    $in = implode(',', $ids);
    foreach ($pdo->query("SELECT * FROM rrhh_evaluacion_objetivos WHERE evaluacion_id IN ({$in}) ORDER BY evaluacion_id, orden, id") as $o) {
        $objetivosPorEval[(int)$o['evaluacion_id']][] = $o;
    }
}

// Empleados sin evaluación en 12 meses (para el bloque del KPI clicable)
$sinEval = [];
if ($fSin) {
    $stS = $pdo->prepare("SELECT e.id, e.nombre, e.foto_path, e.puesto, d.nombre AS dep_nombre
        FROM rrhh_empleados e LEFT JOIN rrhh_departamentos d ON d.id = e.departamento_id
        WHERE e.estado = 'activo' AND e.id NOT IN (SELECT empleado_id FROM rrhh_evaluaciones WHERE fecha >= ?)
        ORDER BY e.nombre");
    $stS->execute([$lim12]);
    $sinEval = $stS->fetchAll(PDO::FETCH_ASSOC);
}

// ── Datos de la gráfica ──────────────────────────────────────────────────────
if ($fEmp > 0) {
    $stG = $pdo->prepare('SELECT fecha, periodo, puntuacion FROM rrhh_evaluaciones WHERE empleado_id = ? ORDER BY fecha, id');
    $stG->execute([$fEmp]);
    $serie = $stG->fetchAll(PDO::FETCH_ASSOC);
    $mediaEmp = $serie ? round(array_sum(array_column($serie, 'puntuacion')) / count($serie), 2) : 0;
    $chartData = [
        'tipo'   => 'linea',
        'titulo' => 'Evolución de ' . $empFiltradoNombre . ' (media ' . number_format($mediaEmp, 1, ',', '') . ')',
        'labels' => array_map(static fn($r) => (string)$r['fecha'], $serie),
        'valores'=> array_map(static fn($r) => (int)$r['puntuacion'], $serie),
        'media'  => $mediaEmp,
    ];
} else {
    $rowsG = $pdo->query("SELECT COALESCE(d.nombre, 'Sin departamento') AS dep, ROUND(AVG(ev.puntuacion), 2) AS media, COUNT(*) AS n
        FROM rrhh_evaluaciones ev
        JOIN rrhh_empleados emp ON emp.id = ev.empleado_id
        LEFT JOIN rrhh_departamentos d ON d.id = emp.departamento_id
        GROUP BY COALESCE(d.nombre, 'Sin departamento') ORDER BY media DESC")->fetchAll(PDO::FETCH_ASSOC);
    $chartData = [
        'tipo'   => 'barras',
        'titulo' => 'Nota media por departamento',
        'labels' => array_map(static fn($r) => (string)$r['dep'], $rowsG),
        'valores'=> array_map(static fn($r) => (float)$r['media'], $rowsG),
        'media'  => null,
    ];
}

// ── Helpers de presentación ──────────────────────────────────────────────────
$scoreBadge = static function (int $p): string {
    if ($p >= 8)     { $accent = 'success'; }
    elseif ($p >= 5) { $accent = 'warning'; }
    else             { $accent = 'danger'; }
    $pct = max(0, min(100, $p * 10));
    return '<span class="inline-flex items-center gap-2">'
        . '<span data-ds-component="badge" data-ds-accent="' . $accent . '" data-ds-accent-role="badge" class="inline-flex items-center justify-center min-w-9 px-1.5 py-0.5 rounded-md border text-[12px] font-bold ' . s(ui_badge_skin_classes('neutral', 'soft')) . '">' . $p . '/10</span>'
        . '<span data-ds-component="progress" data-ds-accent="' . $accent . '" class="hidden sm:inline-block w-16 h-1.5 rounded-full bg-slate-100 overflow-hidden"><span data-ds-accent-role="indicator" class="block h-1.5 rounded-full" style="width:' . $pct . '%"></span></span>'
        . '</span>';
};
$avatar = static function (?string $foto, string $nombre): string {
    if ($foto !== null && $foto !== '') {
        return '<img src="' . s(rrhh_file_url($foto)) . '" alt="" class="w-7 h-7 rounded-full object-cover border border-slate-200">';
    }
    $ini = strtoupper(function_exists('mb_substr') ? mb_substr(trim($nombre), 0, 1) : substr(trim($nombre), 0, 1));
    return '<span class="w-7 h-7 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-[11px] font-bold text-slate-600">' . s($ini) . '</span>';
};
$objEstados = ['cumplido' => ['Cumplido', 'success'],
               'parcial' => ['Parcial', 'warning'],
               'no_cumplido' => ['No cumplido', 'danger']];
$fechaEs = static function (?string $f): string {
    if (!$f || !($t = strtotime($f . ' 12:00:00'))) return '—';
    return date('d/m/Y', $t);
};

// ── Estado inicial del formulario (nueva=1 / errores con old) ────────────────
$old = (is_array($flash) && empty($flash['ok']) && !empty($flash['old']) && is_array($flash['old'])) ? $flash['old'] : null;
$preEmp = ($_GET['nueva'] ?? '') === '1' ? $fEmp : 0;
$formOpen = $old !== null || ($_GET['nueva'] ?? '') === '1';
$formSeed = [
    'id'          => $old ? (int)($old['id'] ?? 0) : 0,
    'empleado_id' => $old ? (string)($old['empleado_id'] ?? '') : ($preEmp > 0 ? (string)$preEmp : ''),
    'evaluador_id'=> $old ? (string)($old['evaluador_id'] ?? '') : (($preEmp > 0 && isset($respMap[$preEmp])) ? (string)$respMap[$preEmp] : ''),
    'fecha'       => $old ? (string)($old['fecha'] ?? $hoy) : $hoy,
    'periodo'     => $old ? (string)($old['periodo'] ?? '') : '',
    'puntuacion'  => $old ? max(1, min(10, (int)($old['puntuacion'] ?? 7))) : 7,
    'comentarios' => $old ? (string)($old['comentarios'] ?? '') : '',
    'plan_mejora' => $old ? (string)($old['plan_mejora'] ?? '') : '',
];
$formObjs = [];
if ($old) {
    $ts = (array)($old['objetivo_titulo'] ?? []);
    $es = (array)($old['objetivo_estado'] ?? []);
    foreach ($ts as $i => $t) $formObjs[] = ['titulo' => (string)$t, 'estado' => (string)($es[$i] ?? 'parcial')];
}
if (!$formObjs) $formObjs = [['titulo' => '', 'estado' => 'parcial']];

// ── Región de resultados (KPIs + chips + gráfica + tabla) ────────────────────
ob_start();
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Evaluaciones';
    $moduleHeroDescription = 'Gestión operativa de Evaluaciones.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div id="rrhh-eval-region" data-url="<?php echo s(rrhh_eval_qs(['partial' => 'table'])); ?>">

  <!-- KPIs -->
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5">
      <p class="text-[11px] text-slate-500 flex items-center gap-1"><i data-lucide="gauge" class="w-3.5 h-3.5"></i> Nota media (<?php echo s($anio); ?>)</p>
      <p class="text-xl font-bold text-slate-900 mt-0.5"><?php echo s($kpiMedia); ?><?php if ($kpiMedia !== '—'): ?><span class="text-[12px] font-medium text-slate-400"> /10</span><?php endif; ?></p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5">
      <p class="text-[11px] text-slate-500 flex items-center gap-1"><i data-lucide="clipboard-check" class="w-3.5 h-3.5"></i> Evaluaciones este año</p>
      <p class="text-xl font-bold text-indigo-600 mt-0.5"><?php echo $kpiNum; ?></p>
    </div>
    <a href="#" hx-get="<?php echo s(rrhh_eval_qs(['sin_eval' => '1', 'p' => 1, 'partial' => 'table'])); ?>" hx-target="#rrhh-eval-region" hx-swap="outerHTML"
       class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5 hover:border-orange-300 transition-colors">
      <p class="text-[11px] text-slate-500 flex items-center gap-1"><i data-lucide="user-x" class="w-3.5 h-3.5"></i> Sin evaluación en 12 meses</p>
      <p class="text-xl font-bold <?php echo $kpiSinEval > 0 ? 'text-orange-500' : 'text-emerald-600'; ?> mt-0.5"><?php echo $kpiSinEval; ?></p>
    </a>
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5">
      <p class="text-[11px] text-slate-500 flex items-center gap-1"><i data-lucide="target" class="w-3.5 h-3.5"></i> Objetivos cumplidos (<?php echo s($anio); ?>)</p>
      <p class="text-xl font-bold <?php echo $kpiObjPct !== null && $kpiObjPct >= 60 ? 'text-emerald-600' : 'text-amber-600'; ?> mt-0.5">
        <?php echo $kpiObjPct !== null ? $kpiObjPct . ' %' : '—'; ?>
      </p>
    </div>
  </div>

  <?php if ($chips): ?>
  <div class="flex flex-wrap items-center gap-1.5 mb-3">
    <?php foreach ($chips as $c): ?>
      <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'sm'), ENT_QUOTES) ?> pl-2.5 pr-1">
        <?php echo s($c['label']); ?>
        <a href="#" hx-get="<?php echo s(rrhh_eval_qs(['p' => 1, 'partial' => 'table'], [$c['k']])); ?>" hx-target="#rrhh-eval-region" hx-swap="outerHTML"
           class="w-4 h-4 flex items-center justify-center rounded-full hover:bg-indigo-100" title="Quitar filtro">✕</a>
      </span>
    <?php endforeach; ?>
    <a href="#" hx-get="router.php?view=rrhh_evaluaciones&partial=table" hx-target="#rrhh-eval-region" hx-swap="outerHTML"
       class="text-[11px] text-slate-500 hover:text-slate-900 underline underline-offset-2 ml-1">Limpiar filtros</a>
  </div>
  <?php endif; ?>

  <?php if ($fSin): ?>
  <!-- Empleados activos sin evaluación en los últimos 12 meses -->
  <div class="bg-white rounded-xl border border-orange-200 shadow-xs mb-4">
    <div class="px-4 py-3 border-b border-orange-100 flex items-center gap-2">
      <i data-lucide="user-x" class="w-4 h-4 text-orange-500"></i>
      <h3 class="text-sm font-semibold text-slate-900">Empleados sin evaluación en los últimos 12 meses (<?php echo count($sinEval); ?>)</h3>
    </div>
    <?php if (!$sinEval): ?>
      <p class="px-4 py-5 text-sm text-slate-500">Todos los empleados activos tienen alguna evaluación reciente.</p>
    <?php else: ?>
    <ul class="divide-y divide-slate-100">
      <?php foreach ($sinEval as $e): ?>
      <li class="px-4 py-2.5 flex flex-wrap items-center gap-3">
        <?php echo $avatar($e['foto_path'] ?? null, (string)$e['nombre']); ?>
        <a href="#" hx-get="router.php?view=rrhh_empleado_detalle&id=<?php echo (int)$e['id']; ?>&tab=evaluaciones"
           hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="text-[13px] font-semibold text-slate-900 hover:text-indigo-600"><?php echo s((string)$e['nombre']); ?></a>
        <span class="text-[11px] text-slate-500"><?php echo s((string)($e['dep_nombre'] ?? '')); ?><?php if (!empty($e['emp_puesto'] ?? $e['puesto'])): ?> · <?php echo s((string)$e['puesto']); ?><?php endif; ?></span>
        <a href="#" hx-get="<?php echo s('router.php?view=rrhh_evaluaciones&empleado_id=' . (int)$e['id'] . '&nueva=1'); ?>"
           hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="ml-auto <?= s(ui_button_classes('secondary', 'sm')) ?>">
          <i data-lucide="plus" class="w-3 h-3"></i> Evaluar
        </a>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <!-- Evolución / comparativa -->
  <div class="bg-white rounded-xl border border-slate-200 shadow-xs mb-4">
    <div class="px-4 py-3 border-b border-slate-100 flex items-center gap-2">
      <i data-lucide="line-chart" class="w-4 h-4 text-indigo-500"></i>
      <h3 class="text-sm font-semibold text-slate-900"><?php echo s($chartData['titulo']); ?></h3>
      <?php if ($fEmp > 0): ?>
      <a href="#" hx-get="router.php?view=rrhh_evaluaciones&partial=table" hx-target="#rrhh-eval-region" hx-swap="outerHTML"
         class="ml-auto text-[11px] text-slate-500 hover:text-slate-900 underline underline-offset-2">Ver todos los departamentos</a>
      <?php endif; ?>
    </div>
    <?php if (!$chartData['labels']): ?>
      <p class="px-4 py-8 text-center text-sm text-slate-500">Aún no hay evaluaciones para representar.</p>
    <?php else: ?>
      <div id="rrhh-eval-chart" style="height:280px" class="w-full"></div>
    <?php endif; ?>
  </div>
  <script data-fragment-script="recursos-humanos-evaluaciones-1">
  (function () {
    var el = document.getElementById('rrhh-eval-chart');
    var ec = window.CRMECharts || window.echarts;
    if (!el || !ec) return;
    var d = <?php echo json_encode($chartData, JSON_UNESCAPED_UNICODE); ?>;
    if (el.__chart) el.__chart.dispose();
    var ch = ec.init(el);
    el.__chart = ch;
    var base = {
      grid: { left: 40, right: 20, top: 30, bottom: 55 },
      tooltip: { trigger: 'axis' },
      yAxis: { type: 'value', min: 0, max: 10 }
    };
    if (d.tipo === 'linea') {
      ch.setOption(Object.assign(base, {
        xAxis: { type: 'category', data: d.labels, axisLabel: { rotate: 35, fontSize: 10 } },
        series: [{
          type: 'line', data: d.valores, smooth: true, symbolSize: 8,
          lineStyle: { color: '#6366f1', width: 2.5 }, itemStyle: { color: '#6366f1' },
          areaStyle: { color: 'rgba(99,102,241,0.08)' },
          markLine: { silent: true, symbol: 'none', data: [{ yAxis: d.media, name: 'Media' }],
                      lineStyle: { color: '#f59e0b', type: 'dashed' },
                      label: { formatter: 'Media ' + d.media, color: '#b45309', fontSize: 10 } }
        }]
      }));
    } else {
      ch.setOption(Object.assign(base, {
        xAxis: { type: 'category', data: d.labels, axisLabel: { rotate: 25, fontSize: 10, interval: 0 } },
        series: [{
          type: 'bar', data: d.valores, barMaxWidth: 42, itemStyle: { color: '#6366f1', borderRadius: [4, 4, 0, 0] },
          label: { show: true, position: 'top', fontSize: 10, color: '#475569' }
        }]
      }));
    }
    if (!el.__resizeBound) {
      el.__resizeBound = true;
      window.addEventListener('resize', function () { if (el.__chart) el.__chart.resize(); });
    }
  })();
  </script>

  <!-- Tabla -->
  <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200">
          <tr>
            <th class="px-3 py-2 w-8"></th>
            <th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-slate-500">Empleado</th>
            <th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-slate-500">Periodo</th>
            <th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-slate-500">Evaluador</th>
            <th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-slate-500">Puntuación</th>
            <th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-slate-500">Objetivos</th>
            <th class="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wide text-slate-500">Fecha</th>
            <th class="px-3 py-2 text-right text-[11px] font-semibold uppercase tracking-wide text-slate-500">Acciones</th>
          </tr>
        </thead>
        <?php if (!$evaluaciones): ?>
        <tbody>
          <tr><td colspan="8" class="px-4 py-10 text-center text-slate-500 text-sm">
            <i data-lucide="clipboard-x" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
            No hay evaluaciones que coincidan con los filtros.
          </td></tr>
        </tbody>
        <?php endif; ?>
        <?php foreach ($evaluaciones as $ev):
            $objs = $objetivosPorEval[(int)$ev['id']] ?? [];
            $objTotal = count($objs);
            $objOk = count(array_filter($objs, static fn($o) => $o['estado'] === 'cumplido'));
            $editJson = json_encode([
                'id' => (int)$ev['id'], 'empleado_id' => (int)$ev['empleado_id'],
                'evaluador_id' => $ev['evaluador_id'] !== null ? (int)$ev['evaluador_id'] : null,
                'fecha' => (string)$ev['fecha'], 'periodo' => (string)$ev['periodo'],
                'puntuacion' => (int)$ev['puntuacion'],
                'comentarios' => (string)($ev['comentarios'] ?? ''), 'plan_mejora' => (string)($ev['plan_mejora'] ?? ''),
                'objetivos' => array_map(static fn($o) => ['titulo' => (string)$o['titulo'], 'estado' => (string)$o['estado']], $objs),
            ], JSON_UNESCAPED_UNICODE);
        ?>
        <tbody x-data="{ open: false }" class="border-b border-slate-100">
          <tr class="hover:bg-indigo-50/40 transition-colors">
            <td class="px-3 py-2 align-middle">
              <button type="button" @click="open = !open" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Ver detalle">
                <svg class="w-4 h-4 transition-transform" :class="open ? 'rotate-90' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
              </button>
            </td>
            <td class="px-3 py-2">
              <span class="flex items-center gap-2">
                <?php echo $avatar($ev['emp_foto'] ?? null, (string)$ev['emp_nombre']); ?>
                <span>
                  <a href="#" hx-get="router.php?view=rrhh_empleado_detalle&id=<?php echo (int)$ev['empleado_id']; ?>&tab=evaluaciones"
                     hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                     class="font-semibold text-slate-900 hover:text-indigo-600 block leading-tight"><?php echo s((string)$ev['emp_nombre']); ?></a>
                  <span class="text-[11px] text-slate-500"><?php echo s((string)($ev['dep_nombre'] ?? '')); ?></span>
                </span>
              </span>
            </td>
            <td class="px-3 py-2 whitespace-nowrap font-medium text-slate-700"><?php echo s((string)$ev['periodo']); ?></td>
            <td class="px-3 py-2 text-slate-500"><?php echo $ev['eva_nombre'] !== null ? s((string)$ev['eva_nombre']) : '—'; ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?php echo $scoreBadge((int)$ev['puntuacion']); ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php if ($objTotal > 0): ?>
              <span data-ds-component="badge" data-ds-accent="<?php echo $objOk === $objTotal ? 'success' : 'neutral'; ?>" data-ds-accent-role="badge" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border text-[11px] font-medium <?= s(ui_badge_skin_classes('neutral', 'soft')) ?>">
                <i data-lucide="target" class="w-3 h-3"></i> <?php echo $objOk; ?>/<?php echo $objTotal; ?>
              </span>
              <?php else: ?><span class="text-[11px] text-slate-400">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap text-slate-600"><?php echo s($fechaEs((string)$ev['fecha'])); ?></td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <button type="button" data-eval-edit='<?php echo s((string)$editJson); ?>'
                        class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>" title="Editar" aria-label="Editar evaluación">
                  <i data-lucide="pencil" class="w-4 h-4"></i>
                </button>
                <button type="button" data-eval-del="<?php echo (int)$ev['id']; ?>"
                        data-eval-label="<?php echo s((string)$ev['emp_nombre'] . ' · ' . (string)$ev['periodo']); ?>"
                        class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" title="Eliminar" aria-label="Eliminar evaluación">
                  <i data-lucide="trash-2" class="w-4 h-4"></i>
                </button>
              </div>
            </td>
          </tr>
          <tr x-show="open" x-cloak>
            <td colspan="8" class="px-4 pb-4 pt-1 bg-slate-50/60">
              <div class="grid md:grid-cols-3 gap-3">
                <div class="bg-white rounded-lg border border-slate-200 p-3">
                  <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-1 flex items-center gap-1"><i data-lucide="message-square" class="w-3.5 h-3.5"></i> Comentarios</p>
                  <p class="text-[12px] text-slate-700 whitespace-pre-line"><?php echo trim((string)($ev['comentarios'] ?? '')) !== '' ? s((string)$ev['comentarios']) : '<span class="text-slate-400">Sin comentarios.</span>'; ?></p>
                </div>
                <div class="bg-white rounded-lg border border-slate-200 p-3">
                  <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-1 flex items-center gap-1"><i data-lucide="trending-up" class="w-3.5 h-3.5"></i> Plan de mejora</p>
                  <p class="text-[12px] text-slate-700 whitespace-pre-line"><?php echo trim((string)($ev['plan_mejora'] ?? '')) !== '' ? s((string)$ev['plan_mejora']) : '<span class="text-slate-400">Sin plan de mejora.</span>'; ?></p>
                </div>
                <div class="bg-white rounded-lg border border-slate-200 p-3">
                  <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-1 flex items-center gap-1"><i data-lucide="target" class="w-3.5 h-3.5"></i> Objetivos (<?php echo $objOk; ?>/<?php echo $objTotal; ?>)</p>
                  <?php if (!$objs): ?>
                    <p class="text-[12px] text-slate-400">Sin objetivos definidos.</p>
                  <?php else: ?>
                  <ul class="space-y-1">
                    <?php foreach ($objs as $o): [$lbl, $accent] = $objEstados[$o['estado']] ?? ['?', 'neutral']; ?>
                    <li class="flex items-start justify-between gap-2 text-[12px]">
                      <span class="text-slate-700"><?php echo s((string)$o['titulo']); ?></span>
                      <span data-ds-component="badge" data-ds-accent="<?php echo s($accent); ?>" data-ds-accent-role="badge" class="shrink-0 px-1.5 py-0.5 rounded-md border text-[10px] font-semibold <?= s(ui_badge_skin_classes('neutral', 'soft')) ?>"><?php echo s($lbl); ?></span>
                    </li>
                    <?php endforeach; ?>
                  </ul>
                  <?php endif; ?>
                </div>
              </div>
            </td>
          </tr>
        </tbody>
        <?php endforeach; ?>
      </table>
    </div>

    <!-- Paginación -->
    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 border-t border-slate-200 bg-slate-50/60">
      <p class="text-[12px] text-slate-500">
        Mostrando <?php echo $total ? ($offset + 1) . '–' . min($offset + $perPage, $total) : 0; ?> de <?php echo $total; ?> evaluaciones
      </p>
      <div class="flex items-center gap-1">
        <?php
        $pageBtn = static function (int $n, string $label, bool $active = false, bool $disabled = false): string {
            if ($disabled) return '<span class="px-2.5 py-1 rounded-md text-[12px] text-slate-300">' . s($label) . '</span>';
            $url = rrhh_eval_qs(['p' => $n, 'partial' => 'table']);
            $cls = $active ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100';
            return '<a href="#" hx-get="' . s($url) . '" hx-target="#rrhh-eval-region" hx-swap="outerHTML" class="px-2.5 py-1 rounded-md text-[12px] font-medium ' . $cls . '">' . s($label) . '</a>';
        };
        echo $pageBtn(max(1, $page - 1), '‹', false, $page <= 1);
        $from = max(1, $page - 2);
        $to   = min($lastPage, $page + 2);
        if ($from > 1) echo $pageBtn(1, '1') . ($from > 2 ? '<span class="text-slate-300 text-[12px]">…</span>' : '');
        for ($i = $from; $i <= $to; $i++) echo $pageBtn($i, (string)$i, $i === $page);
        if ($to < $lastPage) echo ($to < $lastPage - 1 ? '<span class="text-slate-300 text-[12px]">…</span>' : '') . $pageBtn($lastPage, (string)$lastPage);
        echo $pageBtn(min($lastPage, $page + 1), '›', false, $page >= $lastPage);
        ?>
      </div>
    </div>
  </div>
  <script data-fragment-script="recursos-humanos-evaluaciones-2">if (window.lucide) lucide.createIcons();</script>
</div>
<?php
$regionHtml = ob_get_clean();

// Toast del flash (resultado de acción previa)
$flashJs = '';
if (is_array($flash) && !empty($flash['msg'])) {
    $tipo = !empty($flash['ok']) ? 'success' : 'error';
    $flashJs = '<script data-fragment-script="recursos-humanos-evaluaciones-3">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE) . ',type:' . json_encode($tipo) . '}}));</script>';
}

if ($partial) { echo $regionHtml . $flashJs; return; }
?>
<section id="rrhh-evaluaciones" class="p-4 md:p-6 space-y-4">

  <?php if (is_array($flash) && !empty($flash['msg'])): ?>
  <div class="rounded-lg border px-3.5 py-2.5 text-[13px] flex items-start gap-2
      <?php echo !empty($flash['ok']) ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-700'; ?>">
    <i data-lucide="<?php echo !empty($flash['ok']) ? 'check-circle-2' : 'alert-triangle'; ?>" class="w-4 h-4 mt-0.5 shrink-0"></i>
    <div>
      <p class="font-medium"><?php echo s((string)$flash['msg']); ?></p>
      <?php if (!empty($flash['errors']) && is_array($flash['errors'])): ?>
      <ul class="list-disc ml-4 mt-1">
        <?php foreach ($flash['errors'] as $e): ?><li><?php echo s((string)$e); ?></li><?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- Cabecera + toolbar -->
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div>
      <h1 class="text-lg font-semibold text-slate-900 flex items-center gap-2">
        <i data-lucide="clipboard-check" class="w-5 h-5 text-indigo-500"></i> Evaluaciones de desempeño
      </h1>
      <p class="text-[12px] text-slate-500 mt-0.5">Puntuaciones, objetivos y planes de mejora del equipo</p>
    </div>
    <div class="flex items-center gap-2" x-data="{ exp: false, modal: false }" @keydown.escape.window="exp = false; modal = false">
      <button type="button" onclick="window.dispatchEvent(new CustomEvent('rrhh-eval-open', { detail: null }))"
              class="<?= s(ui_button_classes('primary', 'md')) ?>">
        <i data-lucide="plus" class="w-4 h-4"></i> Nueva evaluación
      </button>
      <div class="relative">
        <button type="button" @click="exp = !exp" class="<?= s(ui_button_classes('secondary', 'md')) ?>">
          <i data-lucide="download" class="w-4 h-4"></i> Exportar <i data-lucide="chevron-down" class="w-3.5 h-3.5"></i>
        </button>
        <div x-show="exp" x-cloak @click.outside="exp = false" x-transition.opacity.duration.150ms
             class="absolute right-0 mt-1.5 w-52 bg-white rounded-lg border border-slate-200 shadow-xl z-30 py-1 text-[12px]">
          <button type="button" @click="modal = 'anio'; exp = false" class="w-full text-left px-3 py-2 hover:bg-slate-50">Exportar por año</button>
          <button type="button" @click="modal = 'rango'; exp = false" class="w-full text-left px-3 py-2 hover:bg-slate-50">Exportar por rango de fechas</button>
          <button type="button" @click="modal = 'filtrado'; exp = false" class="w-full text-left px-3 py-2 hover:bg-slate-50">Exportar filtros actuales</button>
        </div>
      </div>

      <!-- Modal de exportación -->
      <template x-if="modal">
        <div class="fixed inset-0 z-[200] flex items-center justify-center bg-slate-900/40 p-4" @click.self="modal = false">
          <form method="POST" target="_blank"
                action="router.php?view=rrhh_evaluaciones&action=evaluacion_export<?php
                    foreach (['q', 'empleado_id', 'dep', 'per', 'rmin', 'rmax', 'fd', 'fh'] as $fk) {
                        if (isset($_GET[$fk]) && $_GET[$fk] !== '') echo '&' . $fk . '=' . urlencode((string)$_GET[$fk]);
                    }
                ?>"
                class="bg-white rounded-xl border border-slate-200 shadow-2xl w-full p-5" style="max-width:380px" @submit="modal = false">
            <input type="hidden" name="periodo" :value="modal">
            <h3 class="text-[14px] font-bold text-slate-900 mb-1">Exportar evaluaciones</h3>
            <p class="text-[11px] text-slate-500 mb-4" x-text="{
                anio: 'Evaluaciones con fecha dentro del año elegido.',
                rango: 'Evaluaciones con fecha dentro del rango.',
                filtrado: 'Exactamente lo que muestra ahora la tabla filtrada.'
              }[modal]"></p>
            <div x-show="modal === 'anio'" class="mb-3">
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Año
                <select name="anio" data-core-select class="mt-1 <?= s(ui_field_classes('select', 'sm')) ?>">
                  <?php for ($y = (int)date('Y') + 1; $y >= (int)date('Y') - 5; $y--): ?>
                  <option value="<?php echo $y; ?>" <?php echo $y === (int)date('Y') ? 'selected' : ''; ?>><?php echo $y; ?></option>
                  <?php endfor; ?>
                </select></label>
            </div>
            <div x-show="modal === 'rango'" class="grid grid-cols-2 gap-2 mb-3">
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Desde
                <input type="date" name="desde" value="<?php echo s(date('Y') . '-01-01'); ?>" class="mt-1 <?= s(ui_field_classes('text', 'sm')) ?>"></label>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Hasta
                <input type="date" name="hasta" value="<?php echo s($hoy); ?>" class="mt-1 <?= s(ui_field_classes('text', 'sm')) ?>"></label>
            </div>
            <p class="text-[11px] font-semibold text-slate-500 mb-1.5">Formato</p>
            <div class="flex gap-2 mb-5">
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex-1 flex items-center gap-1.5 has-[:checked]:border-indigo-400 has-[:checked]:bg-indigo-50">
                <input type="radio" name="formato" value="pdf" checked class="<?= s(ui_field_classes('choice')) ?>"> <i data-lucide="file-type" class="w-3.5 h-3.5 text-red-500"></i> PDF</label>
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex-1 flex items-center gap-1.5 has-[:checked]:border-indigo-400 has-[:checked]:bg-indigo-50">
                <input type="radio" name="formato" value="xls" class="<?= s(ui_field_classes('choice')) ?>"> <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 text-emerald-600"></i> Excel</label>
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex-1 flex items-center gap-1.5 has-[:checked]:border-indigo-400 has-[:checked]:bg-indigo-50">
                <input type="radio" name="formato" value="csv" class="<?= s(ui_field_classes('choice')) ?>"> <i data-lucide="file-down" class="w-3.5 h-3.5 text-slate-500"></i> CSV</label>
            </div>
            <div class="flex justify-end gap-2">
              <button type="button" @click="modal = false" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
              <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Exportar</button>
            </div>
          </form>
        </div>
      </template>
    </div>
  </div>

  <!-- Búsqueda y filtros (fuera de la región: el input no pierde el foco) -->
  <form id="rrhh-eval-filters" x-data="{ open: false }"
        hx-get="router.php" hx-target="#rrhh-eval-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name='q']"
        onsubmit="return false">
    <input type="hidden" name="view" value="rrhh_evaluaciones">
    <input type="hidden" name="partial" value="table">
    <?php if ($fSin): ?><input type="hidden" name="sin_eval" value="1"><?php endif; ?>
    <div class="flex flex-wrap items-center gap-2">
      <div class="relative flex-1" style="min-width:220px">
        <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
        <input type="search" name="q" aria-label="Buscar evaluaciones" value="<?php echo s($fQ); ?>"
               placeholder="Buscar por empleado, evaluador, periodo o comentarios…"
               class="<?= s(ui_field_classes('text', 'sm')) ?> pl-9 pr-3">
      </div>
      <div class="relative">
        <button type="button" @click="open = !open" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
          <i data-lucide="filter" class="w-4 h-4"></i> Filtros
          <?php if ($chips): ?><span class="px-1.5 rounded-full bg-indigo-500 text-white text-[10px] font-bold"><?php echo count($chips); ?></span><?php endif; ?>
          <i data-lucide="chevron-down" class="w-3.5 h-3.5"></i>
        </button>
        <div x-show="open" x-cloak @click.outside="open = false" x-transition.opacity.duration.150ms
             class="absolute right-0 mt-1.5 bg-white rounded-xl border border-slate-200 shadow-xl z-30 p-4 w-full" style="width:520px;max-width:85vw">
          <div class="grid grid-cols-2 gap-4">
            <div>
              <p class="text-[11px] font-semibold text-slate-500 mb-1.5">Empleado</p>
              <select name="empleado_id" aria-label="Filtrar por empleado" data-core-select class="<?= s(ui_field_classes('select', 'sm')) ?>">
                <option value="">Todos</option>
                <?php foreach ($empleadosAll as $e): ?>
                <option value="<?php echo (int)$e['id']; ?>" <?php echo $fEmp === (int)$e['id'] ? 'selected' : ''; ?>><?php echo s((string)$e['nombre']); ?></option>
                <?php endforeach; ?>
              </select>
              <p class="text-[11px] font-semibold text-slate-500 mt-3 mb-1.5">Departamento</p>
              <select name="dep" aria-label="Filtrar por departamento" data-core-select class="<?= s(ui_field_classes('select', 'sm')) ?>">
                <option value="">Todos</option>
                <?php foreach ($departamentos as $d): ?>
                <option value="<?php echo (int)$d['id']; ?>" <?php echo $fDep === (int)$d['id'] ? 'selected' : ''; ?>><?php echo s((string)$d['nombre']); ?></option>
                <?php endforeach; ?>
              </select>
              <p class="text-[11px] font-semibold text-slate-500 mt-3 mb-1.5">Periodo</p>
              <input type="text" name="per" aria-label="Filtrar por periodo" value="<?php echo s($fPer); ?>" placeholder="p. ej. S1 2026"
                     class="<?= s(ui_field_classes('text', 'sm')) ?>">
            </div>
            <div>
              <p class="text-[11px] font-semibold text-slate-500 mb-1.5">Puntuación</p>
              <div class="grid grid-cols-2 gap-2">
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Mínima
                  <select name="rmin" data-core-select class="mt-0.5 <?= s(ui_field_classes('select', 'sm')) ?>">
                    <option value="">—</option>
                    <?php for ($i = 1; $i <= 10; $i++): ?><option value="<?php echo $i; ?>" <?php echo $fRmin === $i ? 'selected' : ''; ?>><?php echo $i; ?></option><?php endfor; ?>
                  </select></label>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Máxima
                  <select name="rmax" data-core-select class="mt-0.5 <?= s(ui_field_classes('select', 'sm')) ?>">
                    <option value="">—</option>
                    <?php for ($i = 1; $i <= 10; $i++): ?><option value="<?php echo $i; ?>" <?php echo $fRmax === $i ? 'selected' : ''; ?>><?php echo $i; ?></option><?php endfor; ?>
                  </select></label>
              </div>
              <p class="text-[11px] font-semibold text-slate-500 mt-3 mb-1.5">Fecha de evaluación</p>
              <div class="grid grid-cols-2 gap-2">
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Desde
                  <input type="date" name="fd" value="<?php echo s($fFd); ?>" class="mt-0.5 <?= s(ui_field_classes('text', 'sm')) ?>"></label>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Hasta
                  <input type="date" name="fh" value="<?php echo s($fFh); ?>" class="mt-0.5 <?= s(ui_field_classes('text', 'sm')) ?>"></label>
              </div>
            </div>
          </div>
          <div class="flex justify-between items-center mt-4 pt-3 border-t border-slate-100">
            <a href="#" hx-get="router.php?view=rrhh_evaluaciones&partial=table" hx-target="#rrhh-eval-region" hx-swap="outerHTML"
               class="text-[12px] text-slate-500 hover:text-slate-900 underline underline-offset-2"
               onclick="var f = document.getElementById('rrhh-eval-filters'); if (f) f.reset();">Limpiar filtros</a>
            <button type="button" @click="open = false" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cerrar</button>
          </div>
        </div>
      </div>
    </div>
  </form>

  <?php echo $regionHtml; ?>

  <!-- Modal Nueva/Editar evaluación (fuera de la región: sobrevive a los swaps) -->
  <div x-data="{
        open: <?php echo $formOpen ? 'true' : 'false'; ?>,
        ev: <?php echo json_encode($formSeed, JSON_UNESCAPED_UNICODE); ?>,
        objetivos: <?php echo json_encode($formObjs, JSON_UNESCAPED_UNICODE); ?>,
        resp: <?php echo json_encode((object)$respMap); ?>,
        hoy: '<?php echo s($hoy); ?>',
        openForm(d) {
          if (d) {
            this.ev = { id: d.id, empleado_id: String(d.empleado_id), evaluador_id: d.evaluador_id ? String(d.evaluador_id) : '',
                        fecha: d.fecha, periodo: d.periodo, puntuacion: Number(d.puntuacion) || 7,
                        comentarios: d.comentarios || '', plan_mejora: d.plan_mejora || '' };
            this.objetivos = (d.objetivos && d.objetivos.length)
              ? d.objetivos.map(o => ({ titulo: o.titulo, estado: o.estado }))
              : [{ titulo: '', estado: 'parcial' }];
          } else {
            this.ev = { id: 0, empleado_id: '', evaluador_id: '', fecha: this.hoy, periodo: '', puntuacion: 7, comentarios: '', plan_mejora: '' };
            this.objetivos = [{ titulo: '', estado: 'parcial' }];
          }
          this.open = true;
        },
        onEmpChange() {
          const r = this.resp[this.ev.empleado_id];
          if (r) this.ev.evaluador_id = String(r);
        },
        addObj() { this.objetivos.push({ titulo: '', estado: 'parcial' }); },
        rmObj(i) { this.objetivos.splice(i, 1); if (!this.objetivos.length) this.addObj(); },
        scoreColor() { return this.ev.puntuacion >= 8 ? 'text-emerald-600' : (this.ev.puntuacion >= 5 ? 'text-amber-600' : 'text-red-600'); }
      }"
      @rrhh-eval-open.window="openForm($event.detail)"
      @keydown.escape.window="open = false">
    <template x-if="open">
      <div class="fixed inset-0 z-[210] flex items-start md:items-center justify-center bg-slate-900/40 p-4 overflow-y-auto" @click.self="open = false">
        <form method="POST" action="router.php?view=rrhh_evaluaciones&action=evaluacion_save<?php echo $fEmp > 0 ? '&empleado_id=' . $fEmp : ''; ?>"
              hx-post="router.php?view=rrhh_evaluaciones&action=evaluacion_save<?php echo $fEmp > 0 ? '&empleado_id=' . $fEmp : ''; ?>"
              hx-target="#main-content" hx-swap="innerHTML"
              class="bg-white rounded-xl border border-slate-200 shadow-2xl w-full my-4" style="max-width:640px">
          <input type="hidden" name="id" :value="ev.id">
          <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
            <h3 class="text-[15px] font-bold text-slate-900" x-text="ev.id > 0 ? 'Editar evaluación' : 'Nueva evaluación'"></h3>
            <button type="button" @click="open = false" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>">
              <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
          </div>
          <div class="p-5 space-y-4">
            <div class="grid md:grid-cols-2 gap-3">
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Empleado *
                <select name="empleado_id" data-core-select x-init="$nextTick(() => window.CoreSelect && window.CoreSelect.mount($el))" x-model="ev.empleado_id" @change="onEmpChange()" required
                        class="mt-1 <?= s(ui_field_classes('select', 'md')) ?>">
                  <option value="">— Selecciona empleado —</option>
                  <?php foreach ($empleadosActivos as $e): ?>
                  <option value="<?php echo (int)$e['id']; ?>"><?php echo s((string)$e['nombre']); ?></option>
                  <?php endforeach; ?>
                </select></label>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Evaluador
                <select name="evaluador_id" data-core-select x-init="$nextTick(() => window.CoreSelect && window.CoreSelect.mount($el))" x-model="ev.evaluador_id"
                        class="mt-1 <?= s(ui_field_classes('select', 'md')) ?>">
                  <option value="">— Sin evaluador —</option>
                  <?php foreach ($empleadosAll as $e): ?>
                  <option value="<?php echo (int)$e['id']; ?>"><?php echo s((string)$e['nombre']); ?></option>
                  <?php endforeach; ?>
                </select></label>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Fecha *
                <input type="date" name="fecha" x-model="ev.fecha" required
                       class="mt-1 <?= s(ui_field_classes('text', 'md')) ?>"></label>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Periodo *
                <input type="text" name="periodo" x-model="ev.periodo" required placeholder="S1 2026"
                       class="mt-1 <?= s(ui_field_classes('text', 'md')) ?>"></label>
            </div>

            <div>
              <p class="text-[11px] font-semibold text-slate-500 mb-1">Puntuación *
                <span class="ml-1 text-[14px] font-bold" :class="scoreColor()" x-text="ev.puntuacion + '/10'"></span></p>
              <input type="range" name="puntuacion" min="1" max="10" step="1" x-model.number="ev.puntuacion" class="w-full accent-indigo-600">
              <div class="flex justify-between text-[10px] text-slate-400 px-0.5"><span>1</span><span>5</span><span>10</span></div>
            </div>

            <div class="grid md:grid-cols-2 gap-3">
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Comentarios
                <textarea name="comentarios" x-model="ev.comentarios" rows="3"
                          class="mt-1 <?= s(ui_field_classes('textarea', 'md')) ?>"
                          placeholder="Valoración general, fortalezas, áreas de mejora…"></textarea></label>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Plan de mejora
                <textarea name="plan_mejora" x-model="ev.plan_mejora" rows="3"
                          class="mt-1 <?= s(ui_field_classes('textarea', 'md')) ?>"
                          placeholder="Acciones acordadas para el próximo periodo…"></textarea></label>
            </div>

            <div>
              <div class="flex items-center justify-between mb-1.5">
                <p class="text-[11px] font-semibold text-slate-500">Objetivos del periodo</p>
                <button type="button" @click="addObj()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
                  <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                  Añadir objetivo
                </button>
              </div>
              <div class="space-y-2">
                <template x-for="(o, i) in objetivos" :key="i">
                  <div class="flex items-center gap-2">
                    <input type="text" name="objetivo_titulo[]" x-model="o.titulo" placeholder="Título del objetivo"
                           class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> flex-1">
                    <select name="objetivo_estado[]" data-core-select x-init="$nextTick(() => window.CoreSelect && window.CoreSelect.mount($el))" x-model="o.estado" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
                      <option value="cumplido">Cumplido</option>
                      <option value="parcial">Parcial</option>
                      <option value="no_cumplido">No cumplido</option>
                    </select>
                    <button type="button" @click="rmObj(i)" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Quitar" aria-label="Quitar objetivo">
                      <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path><path d="M10 11v6M14 11v6"></path><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path></svg>
                    </button>
                  </div>
                </template>
              </div>
              <p class="text-[10px] text-slate-400 mt-1">Las filas con título vacío se ignoran al guardar.</p>
            </div>
          </div>
          <div class="px-5 py-3.5 border-t border-slate-100 flex justify-end gap-2">
            <button type="button" @click="open = false" class="<?= s(ui_button_classes('secondary', 'md')) ?>">Cancelar</button>
            <button type="submit" class="<?= s(ui_button_classes('primary', 'md')) ?>"
                    x-text="ev.id > 0 ? 'Guardar cambios' : 'Crear evaluación'"></button>
          </div>
        </form>
      </div>
    </template>
  </div>

</section>

<?php echo $flashJs; ?>

<script data-fragment-script="rrhh-evaluaciones">
if (!window.nxConfirm) {
  // Confirmación accesible con promesa (sustituye a window.confirm): role=alertdialog, foco atrapado, Escape cancela, devuelve el foco.
  window.nxConfirm = function (msg, opts) {
    opts = opts || {};
    var cancelClasses = <?= json_encode(ui_button_classes('secondary', 'sm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    var okClasses = opts.tone === 'danger'
      ? <?= json_encode(ui_button_classes('danger', 'sm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>
      : <?= json_encode(ui_button_classes('primary', 'sm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    return new Promise(function (resolve) {
      var prev = document.activeElement;
      var ov = document.createElement('div');
      ov.setAttribute('data-nx-confirm', '1');
      ov.className = 'fixed inset-0 z-[400] flex items-center justify-center bg-slate-900/50 p-4';
      ov.innerHTML = '<div role="alertdialog" aria-modal="true" aria-labelledby="nx-confirm-msg" class="w-full max-w-sm rounded-xl bg-white p-5 shadow-xl">'
        + '<p id="nx-confirm-msg" class="text-sm text-slate-800 whitespace-pre-line"></p>'
        + '<div class="mt-4 flex justify-end gap-2">'
        + '<button type="button" data-nx-cancel class="' + cancelClasses + '"></button>'
        + '<button type="button" data-nx-ok class="' + okClasses + '"></button>'
        + '</div></div>';
      ov.querySelector('#nx-confirm-msg').textContent = String(msg);
      ov.querySelector('[data-nx-cancel]').textContent = opts.cancelLabel || 'Cancelar';
      ov.querySelector('[data-nx-ok]').textContent = opts.okLabel || 'Aceptar';
      var onKey = function (e) {
        if (e.key === 'Escape') { e.preventDefault(); done(false); return; }
        if (e.key === 'Tab') {
          var b = ov.querySelectorAll('button'); var f = b[0], l = b[b.length - 1];
          if (e.shiftKey && document.activeElement === f) { e.preventDefault(); l.focus(); }
          else if (!e.shiftKey && document.activeElement === l) { e.preventDefault(); f.focus(); }
        }
      };
      var done = function (ok) {
        ov.remove(); document.removeEventListener('keydown', onKey, true);
        if (prev && prev.focus) { try { prev.focus(); } catch (e) {} }
        resolve(ok);
      };
      ov.querySelector('[data-nx-cancel]').addEventListener('click', function () { done(false); });
      ov.querySelector('[data-nx-ok]').addEventListener('click', function () { done(true); });
      ov.addEventListener('click', function (e) { if (e.target === ov) done(false); });
      document.addEventListener('keydown', onKey, true);
      document.body.appendChild(ov);
      ov.querySelector('[data-nx-ok]').focus();
    });
  };
}

(function () {
  if (window.__rrhhEvalInit) return;
  window.__rrhhEvalInit = true;

  function toast(msg, type) {
    window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type || 'info' } }));
  }
  window.__rrhhEvalRefresh = function () {
    var r = document.getElementById('rrhh-eval-region');
    if (r && window.htmx) htmx.ajax('GET', r.dataset.url, { target: '#rrhh-eval-region', swap: 'outerHTML' });
  };

  // Delegación en document: sobrevive a los swaps de HTMX
  document.addEventListener('click', function (e) {
    var t = e.target;
    if (!t || !t.closest) return;

    var edit = t.closest('[data-eval-edit]');
    if (edit) {
      e.preventDefault();
      var data = null;
      try { data = JSON.parse(edit.getAttribute('data-eval-edit')); } catch (err) { data = null; }
      if (data) window.dispatchEvent(new CustomEvent('rrhh-eval-open', { detail: data }));
      return;
    }

    var del = t.closest('[data-eval-del]');
    if (del) {
      e.preventDefault();
      var id = del.getAttribute('data-eval-del');
      var label = del.getAttribute('data-eval-label') || '';
      if (!del.dataset.nxConfirmed) {
        nxConfirm('¿Eliminar la evaluación de ' + label + '? Se borrarán también sus objetivos. Esta acción no se puede deshacer.', { tone: 'danger' }).then(function (ok) { if (!ok) return; del.dataset.nxConfirmed = '1'; del.click(); delete del.dataset.nxConfirmed; });
        return;
      }
      var fd = new FormData();
      fd.append('id', id);
      fetch('router.php?view=rrhh_evaluaciones&action=evaluacion_delete&ajax=1', { method: 'POST', body: fd })
        .then(function (x) { return x.json(); })
        .catch(function () { return null; })
        .then(function (r) {
          toast(r && r.msg ? r.msg : 'Error al eliminar la evaluación', r && r.ok ? 'success' : 'error');
          if (r && r.ok) window.__rrhhEvalRefresh();
        });
    }
  });
})();
if (window.lucide) lucide.createIcons();
</script>
