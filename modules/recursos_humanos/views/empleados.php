<?php
/**
 * RRHH · Empleados: listado con tres modos (tabla | cards | organigrama),
 * búsqueda en tiempo real server-side (?partial=table re-renderiza solo
 * #rrhh-emp-region), filtros, ordenación, paginación 25/pág, KPIs clicables
 * y exportación por periodo (csv|xls|pdf).
 */
require_once dirname(__DIR__) . '/includes/helpers.php';
if (!isset($pdo)) { $__db = dirname(__DIR__, 2) . '/db.php'; if (is_file($__db)) require_once $__db; }
if (!function_exists('s')) { function s($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); } }
$flash = $module_action_result ?? null;

$partial = ($_GET['partial'] ?? '') === 'table';

// ── Parámetros ───────────────────────────────────────────────────────────────
$modo = in_array((string)($_GET['modo'] ?? 'tabla'), ['tabla', 'cards', 'organigrama'], true) ? (string)($_GET['modo'] ?? 'tabla') : 'tabla';
$q    = trim((string)($_GET['q'] ?? ''));
$fDep = (int)($_GET['departamento_id'] ?? 0);
$fEst = (string)($_GET['estado'] ?? '');
$fTc  = (string)($_GET['tipo_contrato'] ?? '');
$fResp = (int)($_GET['responsable_id'] ?? 0);
if (!isset(rrhh_estados_empleado()[$fEst])) $fEst = '';
if (!isset(rrhh_tipos_contrato()[$fTc]))   $fTc = '';

$ordMap = [
    'nombre'       => 'e.nombre',
    'departamento' => 'd.nombre',
    'puesto'       => 'e.puesto',
    'estado'       => 'e.estado',
    'fecha_alta'   => 'e.fecha_alta',
];
$ord = isset($ordMap[(string)($_GET['ord'] ?? '')]) ? (string)$_GET['ord'] : 'nombre';
$dir = strtolower((string)($_GET['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
$orderBy = $ordMap[$ord] . ' COLLATE NOCASE ' . strtoupper($dir) . ', e.nombre COLLATE NOCASE ASC';

// ── Filtros SQL ──────────────────────────────────────────────────────────────
$where  = '1=1';
$params = [];
if ($q !== '') {
    $where .= ' AND (e.nombre LIKE :q OR e.dni LIKE :q OR e.email LIKE :q OR e.puesto LIKE :q OR d.nombre LIKE :q)';
    $params[':q'] = '%' . $q . '%';
}
if ($fDep > 0)      { $where .= ' AND e.departamento_id = :dep'; $params[':dep'] = $fDep; }
if ($fEst !== '')   { $where .= ' AND e.estado = :est';          $params[':est'] = $fEst; }
if ($fTc !== '')    { $where .= ' AND e.tipo_contrato = :tc';    $params[':tc'] = $fTc; }
if ($fResp > 0)     { $where .= ' AND e.responsable_id = :resp'; $params[':resp'] = $fResp; }

$sqlBase = 'FROM rrhh_empleados e
    LEFT JOIN rrhh_departamentos d ON d.id = e.departamento_id
    LEFT JOIN rrhh_empleados r ON r.id = e.responsable_id
    WHERE ' . $where;

$stC = $pdo->prepare('SELECT COUNT(*) ' . $sqlBase);
$stC->execute($params);
$total = (int)$stC->fetchColumn();

$perPage  = 25;
$pag      = max(1, (int)($_GET['pag'] ?? 1));
$lastPage = max(1, (int)ceil($total / $perPage));
$pag      = min($pag, $lastPage);
$offset   = ($pag - 1) * $perPage;

$select = 'SELECT e.*, d.nombre AS dep_nombre, d.color AS dep_color, r.nombre AS resp_nombre ' . $sqlBase . ' ORDER BY ' . $orderBy;
if ($modo === 'organigrama') {
    $st = $pdo->prepare($select); // árbol completo, sin paginar
} else {
    $st = $pdo->prepare($select . " LIMIT {$perPage} OFFSET {$offset}");
}
$st->execute($params);
$empleados = $st->fetchAll(PDO::FETCH_ASSOC);

// ── KPIs y catálogos para filtros ────────────────────────────────────────────
$kpis = [
    'activos'    => (int)$pdo->query("SELECT COUNT(*) FROM rrhh_empleados WHERE estado = 'activo'")->fetchColumn(),
    'baja'       => (int)$pdo->query("SELECT COUNT(*) FROM rrhh_empleados WHERE estado = 'baja'")->fetchColumn(),
    'temporales' => (int)$pdo->query("SELECT COUNT(*) FROM rrhh_empleados WHERE tipo_contrato = 'temporal' AND estado = 'activo'")->fetchColumn(),
    'deps'       => (int)$pdo->query('SELECT COUNT(*) FROM rrhh_departamentos WHERE activo = 1')->fetchColumn(),
];
$departamentos = $pdo->query('SELECT id, nombre, color FROM rrhh_departamentos WHERE activo = 1 ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC);
$responsables  = $pdo->query('SELECT DISTINCT r.id, r.nombre FROM rrhh_empleados e JOIN rrhh_empleados r ON r.id = e.responsable_id ORDER BY r.nombre')->fetchAll(PDO::FETCH_ASSOC);

// ── Helpers de presentación (guardados: la vista puede re-incluirse) ─────────
if (!function_exists('rrhh_emp_qs')) {
    /** URL router.php?view=rrhh_empleados conservando parámetros; $set sobreescribe, $drop elimina. */
    function rrhh_emp_qs(array $set = [], array $drop = []): string {
        $keep = ['q', 'departamento_id', 'estado', 'tipo_contrato', 'responsable_id', 'modo', 'ord', 'dir', 'pag'];
        $p = ['view' => 'rrhh_empleados'];
        foreach ($keep as $k) { $v = (string)($_GET[$k] ?? ''); if ($v !== '' && $v !== '0') $p[$k] = $v; }
        foreach ($drop as $k) unset($p[$k]);
        foreach ($set as $k => $v) { if ($v === null) unset($p[$k]); else $p[$k] = $v; }
        return 'router.php?' . http_build_query($p);
    }
}
if (!function_exists('rrhh_emp_avatar')) {
    /** Foto circular o inicial con el color del departamento. */
    function rrhh_emp_avatar(array $e, int $px = 32): string {
        $color = (string)($e['dep_color'] ?? '') ?: '#6366f1';
        if (!empty($e['foto_path'])) {
            return '<img src="' . s(rrhh_file_url((string)$e['foto_path'])) . '" alt="" class="rounded-full object-cover shrink-0"'
                . ' style="width:' . $px . 'px;height:' . $px . 'px">';
        }
        $ini = function_exists('mb_substr') ? mb_substr(trim((string)$e['nombre']), 0, 1) : substr(trim((string)$e['nombre']), 0, 1);
        $fs  = max(11, (int)round($px * 0.42));
        return '<span class="rounded-full flex items-center justify-center font-bold shrink-0"'
            . ' style="width:' . $px . 'px;height:' . $px . 'px;font-size:' . $fs . 'px;background:' . s($color) . '1f;color:' . s($color) . ';border:1px solid ' . s($color) . '40">'
            . s(strtoupper((string)$ini)) . '</span>';
    }
}
if (!function_exists('rrhh_emp_badge')) {
    function rrhh_emp_badge(string $estado): string {
        $map = [
            'activo'   => ['Activo',   'bg-emerald-50 text-emerald-700 border-emerald-200'],
            'baja'     => ['De baja',  'bg-amber-50 text-amber-700 border-amber-200'],
            'inactivo' => ['Inactivo', 'bg-slate-100 text-slate-600 border-slate-200'],
        ];
        [$label, $cls] = $map[$estado] ?? [$estado, 'bg-slate-100 text-slate-600 border-slate-200'];
        return '<span class="inline-flex items-center px-2 py-0.5 rounded-full border text-[11px] font-medium ' . $cls . '">' . s($label) . '</span>';
    }
}
if (!function_exists('rrhh_emp_chip_dep')) {
    function rrhh_emp_chip_dep(?string $nombre, ?string $color): string {
        if (!$nombre) return '<span class="text-[12px] text-slate-400">—</span>';
        $c = $color ?: '#6366f1';
        return '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[11px] font-medium border"'
            . ' style="background:' . s($c) . '14;color:' . s($c) . ';border-color:' . s($c) . '40">'
            . '<span class="w-1.5 h-1.5 rounded-full" style="background:' . s($c) . '"></span>' . s($nombre) . '</span>';
    }
}
if (!function_exists('rrhh_emp_fecha')) {
    function rrhh_emp_fecha(?string $ymd): string {
        if (!$ymd) return '—';
        $t = strtotime($ymd . ' 12:00:00');
        return $t ? date('d/m/Y', $t) : s($ymd);
    }
}

// Cabecera ordenable (alterna asc/desc, conserva filtros y modo)
$th = function (string $key, string $label) use ($ord, $dir): string {
    $next  = ($ord === $key && $dir === 'asc') ? 'desc' : 'asc';
    $arrow = $ord === $key ? ($dir === 'asc' ? '↑' : '↓') : '';
    $url   = rrhh_emp_qs(['ord' => $key, 'dir' => $next, 'pag' => 1, 'partial' => 'table']);
    return '<th class="px-3 py-2 text-left"><a href="#" hx-get="' . s($url) . '" hx-target="#rrhh-emp-region" hx-swap="outerHTML"
        class="inline-flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-slate-500 hover:text-slate-900">'
        . s($label) . ' <span class="text-indigo-500">' . $arrow . '</span></a></th>';
};

// ── Región de resultados (KPIs + conmutador + listado + paginación) ──────────
ob_start();
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Empleados';
    $moduleHeroDescription = 'Gestión operativa de Empleados.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div id="rrhh-emp-region" data-url="<?php echo s(rrhh_emp_qs(['partial' => 'table'])); ?>"
     data-modo="<?php echo s($modo); ?>" data-ord="<?php echo s($ord); ?>" data-dir="<?php echo s($dir); ?>">

  <!-- KPIs clicables -->
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
    <a href="#" hx-get="<?php echo s(rrhh_emp_qs(['estado' => 'activo', 'pag' => 1, 'partial' => 'table'], ['tipo_contrato', 'q', 'responsable_id'])); ?>"
       hx-target="#rrhh-emp-region" hx-swap="outerHTML"
       class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5 hover:border-emerald-300 transition-colors">
      <p class="text-[11px] text-slate-500 flex items-center gap-1"><i data-lucide="user-check" class="w-3.5 h-3.5 text-emerald-500"></i> Activos</p>
      <p class="text-xl font-bold text-emerald-600 mt-0.5"><?php echo $kpis['activos']; ?></p>
    </a>
    <a href="#" hx-get="<?php echo s(rrhh_emp_qs(['estado' => 'baja', 'pag' => 1, 'partial' => 'table'], ['tipo_contrato', 'q', 'responsable_id'])); ?>"
       hx-target="#rrhh-emp-region" hx-swap="outerHTML"
       class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5 hover:border-amber-300 transition-colors">
      <p class="text-[11px] text-slate-500 flex items-center gap-1"><i data-lucide="user-minus" class="w-3.5 h-3.5 text-amber-500"></i> De baja</p>
      <p class="text-xl font-bold text-amber-600 mt-0.5"><?php echo $kpis['baja']; ?></p>
    </a>
    <a href="#" hx-get="<?php echo s(rrhh_emp_qs(['tipo_contrato' => 'temporal', 'estado' => 'activo', 'pag' => 1, 'partial' => 'table'], ['q', 'responsable_id'])); ?>"
       hx-target="#rrhh-emp-region" hx-swap="outerHTML"
       class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5 hover:border-orange-300 transition-colors">
      <p class="text-[11px] text-slate-500 flex items-center gap-1"><i data-lucide="file-clock" class="w-3.5 h-3.5 text-orange-500"></i> Contratos temporales</p>
      <p class="text-xl font-bold text-orange-500 mt-0.5"><?php echo $kpis['temporales']; ?></p>
    </a>
    <a href="#" hx-get="<?php echo s(rrhh_emp_qs(['modo' => 'organigrama', 'pag' => 1, 'partial' => 'table'], ['q', 'estado', 'tipo_contrato', 'responsable_id', 'departamento_id'])); ?>"
       hx-target="#rrhh-emp-region" hx-swap="outerHTML"
       class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5 hover:border-indigo-300 transition-colors">
      <p class="text-[11px] text-slate-500 flex items-center gap-1"><i data-lucide="network" class="w-3.5 h-3.5 text-indigo-500"></i> Departamentos</p>
      <p class="text-xl font-bold text-indigo-600 mt-0.5"><?php echo $kpis['deps']; ?></p>
    </a>
  </div>

  <!-- Conmutador de modo + contador -->
  <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
    <div class="inline-flex rounded-lg border border-slate-200 bg-white shadow-xs overflow-hidden">
      <?php foreach (['tabla' => ['table-2', 'Tabla'], 'cards' => ['layout-grid', 'Cards'], 'organigrama' => ['network', 'Organigrama']] as $m => [$icon, $label]):
        $active = $modo === $m; ?>
      <a href="#" hx-get="<?php echo s(rrhh_emp_qs(['modo' => $m, 'pag' => 1, 'partial' => 'table'])); ?>" hx-target="#rrhh-emp-region" hx-swap="outerHTML"
         class="inline-flex items-center gap-1.5 px-3 py-1.5 text-[12px] font-semibold <?php echo $active ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-50'; ?><?php echo $m !== 'tabla' ? ' border-l border-slate-200' : ''; ?>">
        <i data-lucide="<?php echo $icon; ?>" class="w-3.5 h-3.5"></i> <?php echo $label; ?>
      </a>
      <?php endforeach; ?>
    </div>
    <p class="text-[12px] text-slate-500"><?php echo $total; ?> empleado<?php echo $total === 1 ? '' : 's'; ?><?php echo ($q !== '' || $fDep || $fEst !== '' || $fTc !== '' || $fResp) ? ' (con filtros)' : ''; ?></p>
  </div>

<?php if ($modo === 'tabla'): ?>
  <!-- MODO TABLA -->
  <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200">
          <tr>
            <th class="px-3 py-2 w-10 text-left text-[11px] font-semibold uppercase tracking-wide text-slate-500">Foto</th>
            <?php
            echo $th('nombre', 'Nombre');
            echo $th('departamento', 'Departamento');
            echo $th('puesto', 'Puesto');
            echo $th('estado', 'Estado');
            echo $th('fecha_alta', 'Fecha alta');
            ?>
            <th class="px-3 py-2 text-right text-[11px] font-semibold uppercase tracking-wide text-slate-500">Acciones</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$empleados): ?>
          <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500 text-sm">
            <i data-lucide="users" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
            No hay empleados que coincidan con los filtros.
          </td></tr>
          <?php endif; ?>
          <?php foreach ($empleados as $e): $dUrl = 'router.php?view=rrhh_empleado_detalle&id=' . (int)$e['id']; ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">
            <td class="px-3 py-2"><?php echo rrhh_emp_avatar($e, 32); ?></td>
            <td class="px-3 py-2">
              <a href="#" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="font-semibold text-slate-900 hover:text-indigo-600"><?php echo s($e['nombre']); ?></a>
              <p class="text-[11px] text-slate-400"><?php echo s((string)$e['dni']); ?></p>
            </td>
            <td class="px-3 py-2"><?php echo rrhh_emp_chip_dep($e['dep_nombre'] ?? null, $e['dep_color'] ?? null); ?></td>
            <td class="px-3 py-2 text-slate-600"><?php echo s((string)($e['puesto'] ?? '') ?: '—'); ?></td>
            <td class="px-3 py-2"><?php echo rrhh_emp_badge((string)$e['estado']); ?></td>
            <td class="px-3 py-2 whitespace-nowrap text-slate-600"><?php echo rrhh_emp_fecha($e['fecha_alta']); ?></td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <a href="#" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-slate-500 hover:text-indigo-600 hover:bg-indigo-50" title="Ver detalle">
                  <i data-lucide="eye" class="w-4 h-4"></i></a>
                <a href="#" hx-get="router.php?view=rrhh_empleado_form&id=<?php echo (int)$e['id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="p-1.5 rounded-md text-slate-500 hover:text-indigo-600 hover:bg-indigo-50" title="Editar">
                  <i data-lucide="pencil" class="w-4 h-4"></i></a>
                <button type="button" data-rrhh-emp-del="<?php echo (int)$e['id']; ?>" data-nombre="<?php echo s($e['nombre']); ?>"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar">
                  <i data-lucide="trash-2" class="w-4 h-4"></i></button>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

<?php elseif ($modo === 'cards'): ?>
  <!-- MODO CARDS -->
  <?php if (!$empleados): ?>
  <div class="bg-white rounded-xl border border-slate-200 shadow-xs px-4 py-10 text-center text-slate-500 text-sm">
    <i data-lucide="users" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
    No hay empleados que coincidan con los filtros.
  </div>
  <?php else: ?>
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
    <?php foreach ($empleados as $e): $dUrl = 'router.php?view=rrhh_empleado_detalle&id=' . (int)$e['id']; ?>
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4 flex flex-col items-center text-center hover:border-indigo-300 transition-colors">
      <?php echo rrhh_emp_avatar($e, 64); ?>
      <p class="mt-2.5 font-semibold text-slate-900 text-[14px] leading-tight"><?php echo s($e['nombre']); ?></p>
      <p class="text-[12px] text-slate-500 mt-0.5"><?php echo s((string)($e['puesto'] ?? '') ?: 'Sin puesto'); ?></p>
      <div class="mt-2 flex flex-wrap items-center justify-center gap-1.5">
        <?php echo rrhh_emp_chip_dep($e['dep_nombre'] ?? null, $e['dep_color'] ?? null); ?>
        <?php echo rrhh_emp_badge((string)$e['estado']); ?>
      </div>
      <a href="#" hx-get="<?php echo s($dUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="mt-3 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-900 text-white text-[12px] font-semibold hover:bg-slate-700 transition-colors">
        <i data-lucide="eye" class="w-3.5 h-3.5"></i> Ver ficha
      </a>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

<?php else: ?>
  <!-- MODO ORGANIGRAMA -->
  <?php
  $byId = []; $children = [];
  foreach ($empleados as $e) { $byId[(int)$e['id']] = $e; }
  $roots = [];
  foreach ($empleados as $e) {
      $rid = (int)($e['responsable_id'] ?? 0);
      if ($rid > 0 && isset($byId[$rid])) { $children[$rid][] = $e; }
      else { $roots[] = $e; } // sin responsable o responsable fuera del filtro
  }
  $renderNode = function (array $e, int $nivel) use (&$renderNode, &$children): string {
      $color = (string)($e['dep_color'] ?? '') ?: '#6366f1';
      $dUrl  = 'router.php?view=rrhh_empleado_detalle&id=' . (int)$e['id'];
      $html  = '<div class="mt-2' . ($nivel > 0 ? ' ml-5 pl-4 border-l-2 border-slate-200' : '') . '">';
      $html .= '<a href="#" hx-get="' . s($dUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
          class="inline-flex items-center gap-2.5 bg-white rounded-lg border border-slate-200 shadow-xs px-3 py-2 hover:border-indigo-300 transition-colors"
          style="border-left:4px solid ' . s($color) . '">';
      $html .= rrhh_emp_avatar($e, 32);
      $html .= '<span class="text-left"><span class="block text-[13px] font-semibold text-slate-900">' . s($e['nombre']) . '</span>';
      $html .= '<span class="block text-[11px] text-slate-500">' . s((string)($e['puesto'] ?? '') ?: '—')
          . ((string)($e['dep_nombre'] ?? '') !== '' ? ' · <span style="color:' . s($color) . '">' . s($e['dep_nombre']) . '</span>' : '') . '</span></span>';
      $html .= '</a>';
      foreach ($children[(int)$e['id']] ?? [] as $hijo) { $html .= $renderNode($hijo, $nivel + 1); }
      $html .= '</div>';
      return $html;
  };
  ?>
  <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4 overflow-x-auto">
    <?php if (!$roots): ?>
      <p class="text-slate-500 text-sm py-6 text-center">
        <i data-lucide="network" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
        No hay empleados que coincidan con los filtros.
      </p>
    <?php else: ?>
      <p class="text-[11px] text-slate-400 mb-1">Jerarquía por responsable. Los empleados sin responsable (o cuyo responsable queda fuera del filtro) aparecen como raíz.</p>
      <?php foreach ($roots as $raiz) echo $renderNode($raiz, 0); ?>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($modo !== 'organigrama'): ?>
  <!-- Paginación -->
  <div class="flex flex-wrap items-center justify-between gap-2 mt-3">
    <p class="text-[12px] text-slate-500">
      Mostrando <?php echo $total ? ($offset + 1) . '–' . min($offset + $perPage, $total) : 0; ?> de <?php echo $total; ?>
    </p>
    <div class="flex items-center gap-1">
      <?php
      $pageBtn = function (int $n, string $label, bool $active = false, bool $disabled = false): string {
          if ($disabled) return '<span class="px-2.5 py-1 rounded-md text-[12px] text-slate-300">' . s($label) . '</span>';
          $url = rrhh_emp_qs(['pag' => $n, 'partial' => 'table']);
          $cls = $active ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100';
          return '<a href="#" hx-get="' . s($url) . '" hx-target="#rrhh-emp-region" hx-swap="outerHTML" class="px-2.5 py-1 rounded-md text-[12px] font-medium ' . $cls . '">' . s($label) . '</a>';
      };
      echo $pageBtn(max(1, $pag - 1), '‹', false, $pag <= 1);
      $from = max(1, $pag - 2); $to = min($lastPage, $pag + 2);
      if ($from > 1) echo $pageBtn(1, '1') . ($from > 2 ? '<span class="text-slate-300 text-[12px]">…</span>' : '');
      for ($i = $from; $i <= $to; $i++) echo $pageBtn($i, (string)$i, $i === $pag);
      if ($to < $lastPage) echo ($to < $lastPage - 1 ? '<span class="text-slate-300 text-[12px]">…</span>' : '') . $pageBtn($lastPage, (string)$lastPage);
      echo $pageBtn(min($lastPage, $pag + 1), '›', false, $pag >= $lastPage);
      ?>
    </div>
  </div>
<?php endif; ?>
</div>
<?php
$regionHtml = ob_get_clean();

// Flash → toast del shell (y banner en página completa)
$flashJs = '';
if (is_array($flash) && !empty($flash['msg'])) {
    $flashJs = '<script data-fragment-script="recursos-humanos-empleados-1">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE)
        . ',type:' . json_encode(!empty($flash['ok']) ? 'success' : 'error') . '}}));</script>';
}
$lucideJs = '<script data-fragment-script="recursos-humanos-empleados-2">if (window.lucide) lucide.createIcons();</script>';

if ($partial) { echo $regionHtml . $flashJs . $lucideJs; return; }
?>
<section id="rrhh-empleados" class="p-4 md:p-6 space-y-4">

  <?php if (is_array($flash) && !empty($flash['msg'])): ?>
  <div class="rounded-lg border px-3.5 py-2.5 text-[13px] <?php echo !empty($flash['ok']) ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-700'; ?>">
    <?php echo s((string)$flash['msg']); ?>
    <?php if (!empty($flash['errors']) && is_array($flash['errors'])): ?>
      <ul class="list-disc ml-4 mt-1"><?php foreach ($flash['errors'] as $err): ?><li><?php echo s((string)$err); ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <!-- Cabecera + toolbar -->
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div>
      <h1 class="text-lg font-semibold text-slate-900 flex items-center gap-2">
        <i data-lucide="users" class="w-5 h-5 text-indigo-500"></i> Empleados
      </h1>
      <p class="text-[12px] text-slate-500 mt-0.5">Plantilla, organigrama y ficha de personal</p>
    </div>
    <div class="flex items-center gap-2" x-data="{ exp:false }" @keydown.escape.window="exp=false">
      <a href="router.php?view=rrhh_empleado_form" hx-get="router.php?view=rrhh_empleado_form" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="inline-flex items-center gap-1.5 bg-slate-900 text-white rounded-lg px-3.5 py-2 text-sm font-semibold hover:bg-slate-700 transition-colors">
        <i data-lucide="user-plus" class="w-4 h-4"></i> Añadir empleado
      </a>
      <a href="router.php?view=rrhh_importar" hx-get="router.php?view=rrhh_importar" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-sm font-semibold text-slate-900 hover:bg-slate-50 transition-colors">
        <i data-lucide="upload" class="w-4 h-4"></i> Importar
      </a>
      <div class="relative">
        <button type="button" @click="exp=!exp"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-sm font-semibold text-slate-900 hover:bg-slate-50 transition-colors">
          <i data-lucide="download" class="w-4 h-4"></i> Exportar <i data-lucide="chevron-down" class="w-3.5 h-3.5"></i>
        </button>
        <div x-show="exp" x-cloak @click.outside="exp=false" x-transition.opacity.duration.150ms
             class="absolute right-0 mt-1.5 w-72 bg-white rounded-xl border border-slate-200 shadow-xl z-30 p-3 space-y-3 text-[12px]">
          <?php
          // Filtros activos → hidden en cada mini-form de exportación
          $hiddenFiltros = '';
          foreach (['q', 'departamento_id', 'estado', 'tipo_contrato', 'responsable_id'] as $fk) {
              $fv = (string)($_GET[$fk] ?? '');
              if ($fv !== '' && $fv !== '0') $hiddenFiltros .= '<input type="hidden" name="' . s($fk) . '" value="' . s($fv) . '">';
          }
          $expAction = 'router.php?view=rrhh_empleados&action=empleado_export';
          $fmtSelect = '<select name="formato" class="border border-slate-200 rounded-md px-1.5 py-1 text-[12px]">'
              . '<option value="csv">CSV</option><option value="xls">Excel</option><option value="pdf">PDF</option></select>';
          $btnGo = '<button type="submit" class="px-2.5 py-1 rounded-md bg-slate-900 text-white text-[12px] font-semibold hover:bg-slate-700">Exportar</button>';
          ?>
          <form method="POST" target="_blank" action="<?php echo s($expAction); ?>" class="space-y-1.5">
            <input type="hidden" name="periodo" value="mes"><?php echo $hiddenFiltros; ?>
            <p class="font-semibold text-slate-700">Por mes (fecha de alta)</p>
            <div class="flex items-center gap-1.5">
              <input type="month" name="mes" value="<?php echo date('Y-m'); ?>" class="flex-1 border border-slate-200 rounded-md px-1.5 py-1 text-[12px]">
              <?php echo $fmtSelect . $btnGo; ?>
            </div>
          </form>
          <form method="POST" target="_blank" action="<?php echo s($expAction); ?>" class="space-y-1.5 border-t border-slate-100 pt-2.5">
            <input type="hidden" name="periodo" value="anio"><?php echo $hiddenFiltros; ?>
            <p class="font-semibold text-slate-700">Por año (fecha de alta)</p>
            <div class="flex items-center gap-1.5">
              <select name="anio" class="flex-1 border border-slate-200 rounded-md px-1.5 py-1 text-[12px]">
                <?php for ($y = (int)date('Y'); $y >= (int)date('Y') - 10; $y--): ?>
                <option value="<?php echo $y; ?>"><?php echo $y; ?></option>
                <?php endfor; ?>
              </select>
              <?php echo $fmtSelect . $btnGo; ?>
            </div>
          </form>
          <form method="POST" target="_blank" action="<?php echo s($expAction); ?>" class="space-y-1.5 border-t border-slate-100 pt-2.5">
            <input type="hidden" name="periodo" value="rango"><?php echo $hiddenFiltros; ?>
            <p class="font-semibold text-slate-700">Por rango de fechas de alta</p>
            <div class="grid grid-cols-2 gap-1.5">
              <input type="date" name="desde" value="<?php echo date('Y-m-01'); ?>" class="border border-slate-200 rounded-md px-1.5 py-1 text-[12px]">
              <input type="date" name="hasta" value="<?php echo date('Y-m-d'); ?>" class="border border-slate-200 rounded-md px-1.5 py-1 text-[12px]">
            </div>
            <div class="flex items-center justify-end gap-1.5"><?php echo $fmtSelect . $btnGo; ?></div>
          </form>
          <form method="POST" target="_blank" action="<?php echo s($expAction); ?>" class="space-y-1.5 border-t border-slate-100 pt-2.5">
            <input type="hidden" name="periodo" value="filtrado"><?php echo $hiddenFiltros; ?>
            <p class="font-semibold text-slate-700">Filtrado (lo que muestra la lista)</p>
            <div class="flex items-center justify-end gap-1.5"><?php echo $fmtSelect . $btnGo; ?></div>
          </form>
        </div>
      </div>
    </div>
  </div>

  <!-- Búsqueda y filtros (fuera de la región: el input no pierde el foco) -->
  <form id="rrhh-emp-filters" x-data="{ open:false }"
        hx-get="router.php" hx-target="#rrhh-emp-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name='q']"
        onsubmit="return false">
    <input type="hidden" name="view" value="rrhh_empleados">
    <input type="hidden" name="partial" value="table">
    <input type="hidden" name="modo" value="<?php echo s($modo); ?>" data-rrhh-sync="modo">
    <input type="hidden" name="ord" value="<?php echo s($ord); ?>" data-rrhh-sync="ord">
    <input type="hidden" name="dir" value="<?php echo s($dir); ?>" data-rrhh-sync="dir">
    <div class="flex flex-wrap items-center gap-2">
      <div class="relative flex-1" style="min-width:220px">
        <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
        <input type="search" name="q" value="<?php echo s($q); ?>"
               placeholder="Buscar por nombre, DNI, email, departamento o puesto…"
               class="w-full pl-9 pr-3 py-2 rounded-lg border border-slate-200 bg-white text-[13px] focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 outline-hidden">
      </div>
      <div class="relative">
        <?php $nFiltros = (int)($fDep > 0) + (int)($fEst !== '') + (int)($fTc !== '') + (int)($fResp > 0); ?>
        <button type="button" @click="open=!open"
                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-white border border-slate-200 text-[12px] font-semibold text-slate-900 hover:bg-slate-50">
          <i data-lucide="filter" class="w-4 h-4"></i> Filtros
          <?php if ($nFiltros): ?><span class="px-1.5 rounded-full bg-indigo-500 text-white text-[10px] font-bold"><?php echo $nFiltros; ?></span><?php endif; ?>
          <i data-lucide="chevron-down" class="w-3.5 h-3.5"></i>
        </button>
        <div x-show="open" x-cloak @click.outside="open=false" x-transition.opacity.duration.150ms
             class="absolute right-0 mt-1.5 w-80 max-w-[85vw] bg-white rounded-xl border border-slate-200 shadow-xl z-30 p-4 space-y-3">
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Departamento
            <select name="departamento_id" class="mt-1 w-full border border-slate-200 rounded-md px-2 py-1.5 text-[12px] font-normal text-slate-900">
              <option value="">Todos</option>
              <?php foreach ($departamentos as $d): ?>
              <option value="<?php echo (int)$d['id']; ?>" <?php echo $fDep === (int)$d['id'] ? 'selected' : ''; ?>><?php echo s($d['nombre']); ?></option>
              <?php endforeach; ?>
            </select></label>
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Estado
            <select name="estado" class="mt-1 w-full border border-slate-200 rounded-md px-2 py-1.5 text-[12px] font-normal text-slate-900">
              <option value="">Todos</option>
              <?php foreach (rrhh_estados_empleado() as $k => $v): ?>
              <option value="<?php echo s($k); ?>" <?php echo $fEst === $k ? 'selected' : ''; ?>><?php echo s($v); ?></option>
              <?php endforeach; ?>
            </select></label>
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Tipo de contrato
            <select name="tipo_contrato" class="mt-1 w-full border border-slate-200 rounded-md px-2 py-1.5 text-[12px] font-normal text-slate-900">
              <option value="">Todos</option>
              <?php foreach (rrhh_tipos_contrato() as $k => $v): ?>
              <option value="<?php echo s($k); ?>" <?php echo $fTc === $k ? 'selected' : ''; ?>><?php echo s($v); ?></option>
              <?php endforeach; ?>
            </select></label>
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Responsable
            <select name="responsable_id" class="mt-1 w-full border border-slate-200 rounded-md px-2 py-1.5 text-[12px] font-normal text-slate-900">
              <option value="">Todos</option>
              <?php foreach ($responsables as $r): ?>
              <option value="<?php echo (int)$r['id']; ?>" <?php echo $fResp === (int)$r['id'] ? 'selected' : ''; ?>><?php echo s($r['nombre']); ?></option>
              <?php endforeach; ?>
            </select></label>
          <div class="flex justify-between items-center pt-2 border-t border-slate-100">
            <a href="router.php?view=rrhh_empleados" hx-get="router.php?view=rrhh_empleados" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="text-[12px] text-slate-500 hover:text-slate-900 underline underline-offset-2">Limpiar filtros</a>
            <button type="button" @click="open=false" class="px-3 py-1.5 rounded-md bg-slate-900 text-white text-[12px] font-semibold hover:bg-slate-700">Cerrar</button>
          </div>
        </div>
      </div>
    </div>
  </form>

  <?php echo $regionHtml; ?>
</section>

<?php echo $flashJs; ?>

<script data-fragment-script="rrhh-empleados">
if (!window.nxConfirm) {
  // Confirmación accesible con promesa (sustituye a window.confirm): role=alertdialog, foco atrapado, Escape cancela, devuelve el foco.
  window.nxConfirm = function (msg, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var prev = document.activeElement;
      var ov = document.createElement('div');
      ov.setAttribute('data-nx-confirm', '1');
      ov.className = 'fixed inset-0 z-[400] flex items-center justify-center bg-slate-900/50 p-4';
      ov.innerHTML = '<div role="alertdialog" aria-modal="true" aria-labelledby="nx-confirm-msg" class="w-full max-w-sm rounded-xl bg-white p-5 shadow-xl">'
        + '<p id="nx-confirm-msg" class="text-sm text-slate-800 whitespace-pre-line"></p>'
        + '<div class="mt-4 flex justify-end gap-2">'
        + '<button type="button" data-nx-cancel class="inline-flex items-center rounded-lg border border-slate-300 px-3 py-1.5 text-[12.5px] font-medium text-slate-700 hover:bg-slate-50"></button>'
        + '<button type="button" data-nx-ok class="inline-flex items-center rounded-lg px-3 py-1.5 text-[12.5px] font-semibold text-white ' + (opts.tone === 'danger' ? 'bg-red-600 hover:bg-red-500' : 'bg-slate-900 hover:bg-slate-700') + '"></button>'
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
  if (window.__rrhhEmpleadosInit) { if (window.lucide) lucide.createIcons(); return; }
  window.__rrhhEmpleadosInit = true;

  function region() { return document.getElementById('rrhh-emp-region'); }
  function toast(msg, type) {
    window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type || 'info' } }));
  }
  function refresh() {
    var r = region();
    if (r && window.htmx) htmx.ajax('GET', r.dataset.url, { target: '#rrhh-emp-region', swap: 'outerHTML' });
  }

  // Eliminar empleado (delegado: sobrevive a los swaps de HTMX)
  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('[data-rrhh-emp-del]') : null;
    if (!btn) return;
    e.preventDefault();
    var id = btn.getAttribute('data-rrhh-emp-del');
    var nombre = btn.getAttribute('data-nombre') || 'este empleado';
    if (!btn.dataset.nxConfirmed) {
      nxConfirm('¿Eliminar a ' + nombre + '? Se borrarán también sus documentos, notas, evaluaciones y ausencias. Esta acción no se puede deshacer.', { tone: 'danger' }).then(function (ok) { if (!ok) return; btn.dataset.nxConfirmed = '1'; btn.click(); delete btn.dataset.nxConfirmed; });
      return;
    }
    var fd = new FormData();
    fd.append('id', id);
    fetch('router.php?view=rrhh_empleados&action=empleado_delete&ajax=1', { method: 'POST', body: fd })
      .then(function (x) { return x.json(); })
      .then(function (r) {
        toast(r && r.msg ? r.msg : 'Error al eliminar', r && r.ok ? 'success' : 'error');
        if (r && r.ok) refresh();
      })
      .catch(function () { toast('Error de red al eliminar', 'error'); });
  });

  // Tras cada swap de la región, sincroniza modo/orden en el form de filtros
  // (los hidden quedarían obsoletos al cambiar de modo u ordenar).
  document.body.addEventListener('htmx:afterSwap', function () {
    var r = region();
    var f = document.getElementById('rrhh-emp-filters');
    if (!r || !f) return;
    ['modo', 'ord', 'dir'].forEach(function (k) {
      var inp = f.querySelector('[data-rrhh-sync="' + k + '"]');
      if (inp && r.dataset[k]) inp.value = r.dataset[k];
    });
    if (window.lucide) lucide.createIcons();
  });
})();
if (window.lucide) lucide.createIcons();
</script>
