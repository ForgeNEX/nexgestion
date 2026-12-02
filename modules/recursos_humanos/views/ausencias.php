<?php
/**
 * RRHH · Ausencias y vacaciones (vista rrhh_ausencias)
 * Dos modos: &vista=lista (default) y &vista=calendario (&mes=YYYY-MM).
 * KPIs clicables · lista con búsqueda tiempo real (?partial=table sobre
 * #rrhh-aus-region) · calendario mensual de equipo · saldo de vacaciones ·
 * solicitar/editar (modal) · aprobar/rechazar (popover) · exportar.
 */
require_once dirname(__DIR__) . '/includes/helpers.php';
if (!isset($pdo)) { $__db = dirname(__DIR__, 2) . '/db.php'; if (is_file($__db)) require_once $__db; }
if (!function_exists('s')) { function s(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); } }

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$vista = ($_GET['vista'] ?? 'lista') === 'calendario' ? 'calendario' : 'lista';
$mes   = (string)($_GET['mes'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $mes)) $mes = date('Y-m');

$hoy  = date('Y-m-d');
$anio = date('Y');

$tipos       = rrhh_tipos_ausencia();
$estadosCat  = rrhh_estados_ausencia();

$tipoBadge = [
    'vacaciones'      => 'info',
    'baja_medica'     => 'danger',
    'permiso'         => 'special',
    'asuntos_propios' => 'warning',
    'otro'            => 'neutral',
];
$estadoBadge = [
    'pendiente' => 'warning',
    'aprobada'  => 'success',
    'rechazada' => 'danger',
];

// Constructor de URLs conservando filtros vigentes
$qs = function (array $set = [], array $unset = []): string {
    $keep = ['vista', 'mes', 'q', 'emp', 'dep', 'tipo', 'estado', 'fd', 'fh'];
    $p = ['view' => 'rrhh_ausencias'];
    foreach ($keep as $k) { $v = (string)($_GET[$k] ?? ''); if ($v !== '') $p[$k] = $v; }
    foreach ($unset as $k) unset($p[$k]);
    foreach ($set as $k => $v) { if ($v === null || $v === '') unset($p[$k]); else $p[$k] = (string)$v; }
    return 'router.php?' . http_build_query($p);
};
$selfUrl = $qs();

// ── Datos comunes ────────────────────────────────────────────────────────────
$departamentos = $pdo->query('SELECT id, nombre FROM rrhh_departamentos WHERE activo = 1 ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC);
$empleadosAll  = $pdo->query("SELECT id, nombre, estado FROM rrhh_empleados ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
$empleadosAct  = array_values(array_filter($empleadosAll, static fn($e) => $e['estado'] === 'activo'));

// KPIs
$kPend = (int)$pdo->query("SELECT COUNT(*) FROM rrhh_ausencias WHERE estado = 'pendiente'")->fetchColumn();
$stK = $pdo->prepare("SELECT COUNT(*) AS n, COUNT(DISTINCT empleado_id) AS p FROM rrhh_ausencias WHERE estado = 'aprobada' AND fecha_inicio <= ? AND fecha_fin >= ?");
$stK->execute([$hoy, $hoy]);
$kHoyRow = $stK->fetch(PDO::FETCH_ASSOC) ?: ['n' => 0, 'p' => 0];
$stK = $pdo->prepare("SELECT COALESCE(SUM(dias_solicitados),0) FROM rrhh_ausencias WHERE tipo = 'vacaciones' AND estado = 'aprobada' AND substr(fecha_inicio,1,4) = ?");
$stK->execute([$anio]);
$kVacDias = (float)$stK->fetchColumn();

// ── Datos de lista (filtros server-side) ────────────────────────────────────
$ausencias = [];
if ($vista === 'lista') {
    $where = ['1=1']; $params = [];
    $fq = trim((string)($_GET['q'] ?? ''));
    if ($fq !== '') { $where[] = '(e.nombre LIKE :q1 OR a.motivo LIKE :q2)'; $params[':q1'] = "%{$fq}%"; $params[':q2'] = "%{$fq}%"; }
    if ((int)($_GET['emp'] ?? 0) > 0)  { $where[] = 'a.empleado_id = :emp';     $params[':emp'] = (int)$_GET['emp']; }
    if ((int)($_GET['dep'] ?? 0) > 0)  { $where[] = 'e.departamento_id = :dep'; $params[':dep'] = (int)$_GET['dep']; }
    if (isset($tipos[(string)($_GET['tipo'] ?? '')]))          { $where[] = 'a.tipo = :tipo';     $params[':tipo'] = (string)$_GET['tipo']; }
    if (isset($estadosCat[(string)($_GET['estado'] ?? '')]))   { $where[] = 'a.estado = :estado'; $params[':estado'] = (string)$_GET['estado']; }
    $ffd = (string)($_GET['fd'] ?? ''); $ffh = (string)($_GET['fh'] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $ffd)) { $where[] = 'a.fecha_fin >= :fd';    $params[':fd'] = $ffd; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $ffh)) { $where[] = 'a.fecha_inicio <= :fh'; $params[':fh'] = $ffh; }
    $st = $pdo->prepare("SELECT a.*, e.nombre AS emp_nombre, e.foto_path, d.nombre AS dep_nombre
        FROM rrhh_ausencias a
        JOIN rrhh_empleados e ON e.id = a.empleado_id
        LEFT JOIN rrhh_departamentos d ON d.id = e.departamento_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY CASE a.estado WHEN 'pendiente' THEN 0 ELSE 1 END, a.fecha_inicio DESC, a.id DESC LIMIT 300");
    $st->execute($params);
    $ausencias = $st->fetchAll(PDO::FETCH_ASSOC);
}

// ── Datos de calendario ─────────────────────────────────────────────────────
$calAus = []; $festivosMes = [];
$primerDia = $mes . '-01';
$ultimoDia = date('Y-m-t', strtotime($primerDia . ' 12:00:00'));
if ($vista === 'calendario') {
    $st = $pdo->prepare("SELECT a.id, a.empleado_id, a.tipo, a.fecha_inicio, a.fecha_fin, a.motivo, e.nombre AS emp_nombre
        FROM rrhh_ausencias a JOIN rrhh_empleados e ON e.id = a.empleado_id
        WHERE a.estado = 'aprobada' AND a.fecha_inicio <= ? AND a.fecha_fin >= ?
        ORDER BY e.nombre");
    $st->execute([$ultimoDia, $primerDia]);
    $calAus = $st->fetchAll(PDO::FETCH_ASSOC);
    $st = $pdo->prepare('SELECT fecha, nombre FROM rrhh_festivos WHERE fecha BETWEEN ? AND ?');
    $st->execute([$primerDia, $ultimoDia]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $f) $festivosMes[$f['fecha']] = $f['nombre'];
}
$mesesEs  = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
$prevMes  = date('Y-m', strtotime($primerDia . ' 12:00:00 -1 month'));
$nextMes  = date('Y-m', strtotime($primerDia . ' 12:00:00 +1 month'));
$nomCorto = function (string $nombre): string {
    $p = preg_split('/\s+/', trim($nombre)) ?: [];
    return ($p[0] ?? '') . (isset($p[1]) ? ' ' . mb_substr($p[1], 0, 1) . '.' : '');
};

// ── Región re-renderizable (#rrhh-aus-region) ───────────────────────────────
ob_start();
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Ausencias y vacaciones';
    $moduleHeroDescription = 'Gestión operativa de Ausencias y vacaciones.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div id="rrhh-aus-region" data-url="<?php echo s($qs(['partial' => 'table'])); ?>">

  <!-- KPIs -->
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
    <a href="#" hx-get="<?php echo s($qs(['vista' => 'lista', 'estado' => 'pendiente', 'partial' => 'table'], ['q', 'emp', 'dep', 'tipo', 'fd', 'fh', 'mes'])); ?>" hx-target="#rrhh-aus-region" hx-swap="outerHTML"
       class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5 hover:border-amber-300 transition-colors">
      <p class="text-[11px] text-slate-500 flex items-center gap-1"><i data-lucide="clock" class="w-3.5 h-3.5"></i> Pendientes de aprobar</p>
      <p class="text-xl font-bold text-amber-600 mt-0.5"><?php echo $kPend; ?></p>
    </a>
    <a href="#" hx-get="<?php echo s($qs(['vista' => 'lista', 'estado' => 'aprobada', 'fd' => $hoy, 'fh' => $hoy, 'partial' => 'table'], ['q', 'emp', 'dep', 'tipo', 'mes'])); ?>" hx-target="#rrhh-aus-region" hx-swap="outerHTML"
       class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5 hover:border-indigo-300 transition-colors">
      <p class="text-[11px] text-slate-500 flex items-center gap-1"><i data-lucide="calendar-off" class="w-3.5 h-3.5"></i> Ausencias en curso hoy</p>
      <p class="text-xl font-bold text-indigo-600 mt-0.5"><?php echo (int)$kHoyRow['n']; ?></p>
    </a>
    <a href="#" hx-get="<?php echo s($qs(['vista' => 'lista', 'tipo' => 'vacaciones', 'estado' => 'aprobada', 'fd' => $anio . '-01-01', 'fh' => $anio . '-12-31', 'partial' => 'table'], ['q', 'emp', 'dep', 'mes'])); ?>" hx-target="#rrhh-aus-region" hx-swap="outerHTML"
       class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5 hover:border-sky-300 transition-colors">
      <p class="text-[11px] text-slate-500 flex items-center gap-1"><i data-lucide="palmtree" class="w-3.5 h-3.5"></i> Días de vacaciones aprobados <?php echo $anio; ?></p>
      <p class="text-xl font-bold text-sky-600 mt-0.5"><?php echo rtrim(rtrim(number_format($kVacDias, 1, ',', '.'), '0'), ','); ?></p>
    </a>
    <a href="#" hx-get="<?php echo s($qs(['vista' => 'lista', 'estado' => 'aprobada', 'fd' => $hoy, 'fh' => $hoy, 'partial' => 'table'], ['q', 'emp', 'dep', 'tipo', 'mes'])); ?>" hx-target="#rrhh-aus-region" hx-swap="outerHTML"
       class="bg-white rounded-xl border border-slate-200 shadow-xs p-3.5 hover:border-rose-300 transition-colors">
      <p class="text-[11px] text-slate-500 flex items-center gap-1"><i data-lucide="user-x" class="w-3.5 h-3.5"></i> Personas ausentes hoy</p>
      <p class="text-xl font-bold text-rose-600 mt-0.5"><?php echo (int)$kHoyRow['p']; ?></p>
    </a>
  </div>

  <?php if ($vista === 'lista'): ?>
  <!-- LISTA -->
  <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200">
          <tr class="text-left text-[11px] font-semibold uppercase tracking-wide text-slate-500">
            <th class="px-3 py-2">Empleado</th>
            <th class="px-3 py-2">Departamento</th>
            <th class="px-3 py-2">Tipo</th>
            <th class="px-3 py-2">Fecha inicio</th>
            <th class="px-3 py-2">Fecha fin</th>
            <th class="px-3 py-2 text-right">Días</th>
            <th class="px-3 py-2">Estado</th>
            <th class="px-3 py-2 text-center">Justif.</th>
            <th class="px-3 py-2 text-right">Acciones</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$ausencias): ?>
          <tr><td colspan="9" class="px-4 py-10 text-center text-slate-500 text-sm">
            <i data-lucide="calendar-x-2" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
            No hay ausencias que coincidan con los filtros.
          </td></tr>
          <?php endif; ?>
          <?php foreach ($ausencias as $a):
              $detUrl = 'router.php?view=rrhh_empleado_detalle&id=' . (int)$a['empleado_id'] . '&tab=ausencias';
              $ausJson = json_encode([
                  'id' => (int)$a['id'], 'empleado_id' => (int)$a['empleado_id'],
                  'tipo' => (string)$a['tipo'], 'fecha_inicio' => (string)$a['fecha_inicio'],
                  'fecha_fin' => (string)$a['fecha_fin'], 'motivo' => (string)($a['motivo'] ?? ''),
              ], JSON_UNESCAPED_UNICODE);
          ?>
          <tr class="border-b border-slate-100 hover:bg-slate-50/70 transition-colors">
            <td class="px-3 py-2">
              <a href="#" hx-get="<?php echo s($detUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="inline-flex items-center gap-2 font-medium text-slate-900 hover:text-indigo-600">
                <?php if (!empty($a['foto_path'])): ?>
                  <img src="<?php echo s(rrhh_file_url((string)$a['foto_path'])); ?>" alt="" class="w-7 h-7 rounded-full object-cover border border-slate-200">
                <?php else: ?>
                  <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'sm'), ENT_QUOTES) ?> w-7 h-7 flex justify-center"><?php echo s(mb_substr(trim((string)$a['emp_nombre']), 0, 1)); ?></span>
                <?php endif; ?>
                <?php echo s((string)$a['emp_nombre']); ?>
              </a>
            </td>
            <td class="px-3 py-2 text-slate-500"><?php echo s((string)($a['dep_nombre'] ?? '—')); ?></td>
            <td class="px-3 py-2">
              <?php $tipoTone = $tipoBadge[$a['tipo']] ?? $tipoBadge['otro']; ?>
              <span data-ds-component="badge" data-ds-accent="<?php echo s($tipoTone); ?>" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes($tipoTone, 'soft', 'xs')); ?>"><?php echo s($tipos[$a['tipo']] ?? (string)$a['tipo']); ?></span>
            </td>
            <td class="px-3 py-2 whitespace-nowrap"><?php echo s(date('d/m/Y', strtotime((string)$a['fecha_inicio'] . ' 12:00:00'))); ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?php echo s(date('d/m/Y', strtotime((string)$a['fecha_fin'] . ' 12:00:00'))); ?></td>
            <td class="px-3 py-2 text-right font-medium"><?php echo rtrim(rtrim(number_format((float)$a['dias_solicitados'], 1, ',', '.'), '0'), ','); ?></td>
            <td class="px-3 py-2">
              <?php $estadoTone = $estadoBadge[$a['estado']] ?? $estadoBadge['pendiente']; ?>
              <span data-ds-component="badge" data-ds-accent="<?php echo s($estadoTone); ?>" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes($estadoTone, 'soft', 'xs')); ?>"
                    <?php if (!empty($a['revisado_por'])): ?>title="Revisado por <?php echo s((string)$a['revisado_por']); ?><?php echo !empty($a['review_notas']) ? ' · ' . s((string)$a['review_notas']) : ''; ?>"<?php endif; ?>>
                <?php echo s($estadosCat[$a['estado']] ?? (string)$a['estado']); ?>
              </span>
            </td>
            <td class="px-3 py-2 text-center">
              <?php if (!empty($a['documento_path'])): ?>
              <a href="<?php echo s(rrhh_file_url((string)$a['documento_path'])); ?>" target="_blank" class="inline-flex p-1.5 rounded-md text-slate-500 hover:text-indigo-600 hover:bg-indigo-50" title="Descargar justificante">
                <i data-lucide="file-down" class="w-4 h-4"></i></a>
              <?php else: ?><span class="text-slate-300">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <div class="flex items-center justify-end gap-0.5">
                <?php if ($a['estado'] === 'pendiente'): ?>
                <div class="relative inline-block" x-data="{ op: false }">
                  <button type="button" @click="op = !op" data-ds-accent="warning" data-ds-accent-role="text"
                          class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>" title="Aprobar o rechazar">
                    <i data-lucide="check-check" class="w-3.5 h-3.5"></i> Revisar
                  </button>
                  <div x-show="op" x-cloak @click.outside="op = false" x-transition.opacity.duration.150ms
                       class="absolute right-0 top-full mt-1 w-64 bg-white rounded-lg border border-slate-200 shadow-xl z-30 p-3 text-left">
                    <form hx-post="<?php echo s($selfUrl . '&action=ausencia_review'); ?>" hx-target="#main-content" hx-swap="innerHTML" class="space-y-2">
                      <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                      <p class="text-[11px] font-semibold text-slate-500">Revisar solicitud de <?php echo s((string)$a['emp_nombre']); ?></p>
                      <input type="text" name="review_notas" placeholder="Notas (opcional)"
                             class="<?php echo s(ui_field_classes('text', 'sm')); ?>">
                      <div class="flex gap-2">
                        <button type="submit" name="decision" value="aprobada"
                                class="<?php echo s(ui_button_classes('primary', 'sm')); ?> flex-1">
                          <i data-lucide="check" class="w-3.5 h-3.5"></i> Aprobar</button>
                        <button type="submit" name="decision" value="rechazada"
                                class="<?php echo s(ui_button_classes('danger', 'sm')); ?> flex-1">
                          <i data-lucide="x" class="w-3.5 h-3.5"></i> Rechazar</button>
                      </div>
                    </form>
                  </div>
                </div>
                <?php endif; ?>
                <button type="button" data-aus-edit data-aus="<?php echo s((string)$ausJson); ?>"
                        class="<?php echo s(ui_button_classes('ghost', 'sm', true)); ?>" title="Editar">
                  <i data-lucide="pencil" class="w-4 h-4"></i></button>
                <button type="button" data-aus-del data-id="<?php echo (int)$a['id']; ?>" data-nombre="<?php echo s((string)$a['emp_nombre']); ?>"
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar">
                  <i data-lucide="trash-2" class="w-4 h-4"></i></button>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="px-4 py-2.5 border-t border-slate-200 bg-slate-50/60">
      <p class="text-[12px] text-slate-500"><?php echo count($ausencias); ?> ausencia(s) mostradas<?php echo count($ausencias) >= 300 ? ' (límite 300: afina los filtros)' : ''; ?></p>
    </div>
  </div>

  <?php else: ?>
  <!-- CALENDARIO -->
  <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
    <div class="flex items-center justify-between px-4 py-3 border-b border-slate-200">
      <a href="#" hx-get="<?php echo s($qs(['vista' => 'calendario', 'mes' => $prevMes, 'partial' => 'table'])); ?>" hx-target="#rrhh-aus-region" hx-swap="outerHTML"
         class="p-1.5 rounded-md text-slate-500 hover:bg-slate-100" title="Mes anterior"><i data-lucide="chevron-left" class="w-4 h-4"></i></a>
      <h2 class="text-lg font-semibold text-slate-900"><?php echo s(($mesesEs[(int)substr($mes, 5, 2)] ?? '') . ' ' . substr($mes, 0, 4)); ?></h2>
      <a href="#" hx-get="<?php echo s($qs(['vista' => 'calendario', 'mes' => $nextMes, 'partial' => 'table'])); ?>" hx-target="#rrhh-aus-region" hx-swap="outerHTML"
         class="p-1.5 rounded-md text-slate-500 hover:bg-slate-100" title="Mes siguiente"><i data-lucide="chevron-right" class="w-4 h-4"></i></a>
    </div>
    <div class="overflow-x-auto">
      <div class="min-w-[840px]">
        <div class="grid grid-cols-7 border-b border-slate-200 bg-slate-50">
          <?php foreach (['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $d): ?>
          <div class="px-2 py-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500 text-center"><?php echo s($d); ?></div>
          <?php endforeach; ?>
        </div>
        <div class="grid grid-cols-7">
          <?php
          $offset  = (int)date('N', strtotime($primerDia . ' 12:00:00')) - 1;
          $numDias = (int)date('t', strtotime($primerDia . ' 12:00:00'));
          $celdas  = $offset + $numDias;
          $celdas  = (int)(ceil($celdas / 7) * 7);
          for ($c = 0; $c < $celdas; $c++):
              $dia = $c - $offset + 1;
              if ($dia < 1 || $dia > $numDias): ?>
                <div class="min-h-24 border-b border-r border-slate-100 bg-slate-50/50"></div>
              <?php continue; endif;
              $fecha   = $mes . '-' . str_pad((string)$dia, 2, '0', STR_PAD_LEFT);
              $dow     = (int)date('N', strtotime($fecha . ' 12:00:00'));
              $finde   = $dow >= 6;
              $festivo = $festivosMes[$fecha] ?? null;
              $esHoy   = $fecha === $hoy;
              $delDia  = array_values(array_filter($calAus, static fn($x) => $x['fecha_inicio'] <= $fecha && $x['fecha_fin'] >= $fecha));
          ?>
          <div class="min-h-24 border-b border-r border-slate-100 p-1.5 <?php echo $finde ? 'bg-slate-50/70' : ''; ?> <?php echo $festivo ? 'bg-rose-50/50' : ''; ?>">
            <div class="flex items-center justify-between mb-1">
              <span class="text-[11px] font-semibold <?php echo $esHoy ? 'w-5 h-5 rounded-full bg-indigo-600 text-white flex items-center justify-center' : ($finde ? 'text-slate-400' : 'text-slate-600'); ?>"><?php echo $dia; ?></span>
              <?php if ($festivo): ?><span class="text-[9px] text-rose-500 font-medium truncate max-w-16" title="<?php echo s($festivo); ?>">Festivo</span><?php endif; ?>
            </div>
            <div class="space-y-0.5">
              <?php $mostrar = array_slice($delDia, 0, 3); foreach ($mostrar as $x): ?>
              <a href="#" hx-get="router.php?view=rrhh_empleado_detalle&id=<?php echo (int)$x['empleado_id']; ?>&tab=ausencias" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="block truncate px-1.5 py-0.5 rounded border text-[10px] font-medium <?php echo s($tipoBadge[$x['tipo']] ?? $tipoBadge['otro']); ?> hover:opacity-80"
                 title="<?php echo s($x['emp_nombre'] . ' · ' . ($tipos[$x['tipo']] ?? $x['tipo']) . ' · ' . $x['fecha_inicio'] . ' → ' . $x['fecha_fin'] . (!empty($x['motivo']) ? ' · ' . $x['motivo'] : '')); ?>">
                <?php echo s($nomCorto((string)$x['emp_nombre'])); ?>
              </a>
              <?php endforeach; ?>
              <?php if (count($delDia) > 3): ?><span class="block text-[10px] text-slate-400 px-1.5">+<?php echo count($delDia) - 3; ?> más</span><?php endif; ?>
            </div>
          </div>
          <?php endfor; ?>
        </div>
      </div>
    </div>
    <div class="flex flex-wrap items-center gap-3 px-4 py-2.5 border-t border-slate-200 bg-slate-50/60">
      <span class="text-[11px] text-slate-500 font-semibold">Leyenda:</span>
      <?php foreach ($tipos as $tk => $tl): $tipoTone = $tipoBadge[$tk] ?? $tipoBadge['otro']; ?>
      <span data-ds-component="badge" data-ds-accent="<?php echo s($tipoTone); ?>" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes($tipoTone, 'soft', 'xs')); ?>"><?php echo s($tl); ?></span>
      <?php endforeach; ?>
      <span data-ds-component="badge" data-ds-accent="danger" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes('danger', 'soft', 'xs')); ?>">Festivo</span>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php
$regionHtml = ob_get_clean();

// Flash → toast + banner de errores
$flashJs = '';
if (is_array($flash) && !empty($flash['msg'])) {
    $flashJs = '<script data-fragment-script="recursos-humanos-ausencias-1">window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:' . json_encode((string)$flash['msg'], JSON_UNESCAPED_UNICODE) . ',type:' . json_encode(!empty($flash['ok']) ? 'success' : 'error') . '}}));</script>';
}
$flashErrors = is_array($flash) && !empty($flash['errors']) && is_array($flash['errors']) ? $flash['errors'] : [];
$old = is_array($flash) && !empty($flash['old']) && is_array($flash['old']) ? $flash['old'] : [];
$modalAbierto = $flashErrors !== [];

if ($partial) {
    echo $regionHtml . $flashJs . '<script data-fragment-script="recursos-humanos-ausencias-2">if (window.lucide) lucide.createIcons();</script>';
    return;
}
?>
<section id="rrhh-ausencias" class="p-4 md:p-6 space-y-4">

  <!-- Cabecera + toolbar -->
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div>
      <h1 class="text-lg font-semibold text-slate-900 flex items-center gap-2">
        <i data-lucide="calendar-off" class="w-5 h-5 text-indigo-500"></i> Ausencias y vacaciones
      </h1>
      <p class="text-[12px] text-slate-500 mt-0.5">Solicitudes, aprobaciones, calendario de equipo y saldo de vacaciones</p>
    </div>
    <div class="flex items-center gap-2" x-data="{ exp: false, expModal: false, periodo: 'filtrado' }" @keydown.escape.window="exp = false; expModal = false">
      <!-- Conmutador lista / calendario -->
      <div class="inline-flex rounded-lg border border-slate-200 bg-white overflow-hidden">
        <a href="#" hx-get="<?php echo s($qs(['vista' => 'lista'], ['mes'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           <?php echo ui_selected_attribute($vista === 'lista', 'current'); ?> class="<?php echo s(ui_selectable_classes('segment')); ?> inline-flex items-center gap-1.5 px-3 py-2 text-[12px] font-semibold">
          <i data-lucide="list" class="w-4 h-4"></i> Lista</a>
        <a href="#" hx-get="<?php echo s($qs(['vista' => 'calendario', 'mes' => $mes])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           <?php echo ui_selected_attribute($vista === 'calendario', 'current'); ?> class="<?php echo s(ui_selectable_classes('segment')); ?> inline-flex items-center gap-1.5 px-3 py-2 text-[12px] font-semibold">
          <i data-lucide="calendar-days" class="w-4 h-4"></i> Calendario</a>
      </div>
      <button type="button" data-aus-new class="<?php echo s(ui_button_classes('primary', 'sm')); ?>">
        <i data-lucide="plus" class="w-4 h-4"></i> Solicitar ausencia
      </button>
      <div class="relative">
        <button type="button" @click="exp = !exp" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">
          <i data-lucide="download" class="w-4 h-4"></i> Exportar <i data-lucide="chevron-down" class="w-3.5 h-3.5"></i>
        </button>
        <div x-show="exp" x-cloak @click.outside="exp = false" x-transition.opacity.duration.150ms
             class="absolute right-0 mt-1.5 w-56 bg-white rounded-lg border border-slate-200 shadow-xl z-30 py-1 text-[12px]">
          <button type="button" @click="periodo = 'mes'; expModal = true; exp = false" class="w-full text-left px-3 py-2 hover:bg-slate-50">Exportar por mes</button>
          <button type="button" @click="periodo = 'anio'; expModal = true; exp = false" class="w-full text-left px-3 py-2 hover:bg-slate-50">Exportar por año</button>
          <button type="button" @click="periodo = 'rango'; expModal = true; exp = false" class="w-full text-left px-3 py-2 hover:bg-slate-50">Exportar por rango de fechas</button>
          <button type="button" @click="periodo = 'filtrado'; expModal = true; exp = false" class="w-full text-left px-3 py-2 hover:bg-slate-50">Exportar filtros actuales</button>
        </div>
      </div>

      <!-- Modal de exportación -->
      <template x-if="expModal">
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" @click.self="expModal = false">
          <form method="POST" target="_blank" @submit="expModal = false"
                action="router.php?view=rrhh_ausencias&action=ausencia_export<?php
                    foreach (['q', 'emp', 'dep', 'tipo', 'estado', 'fd', 'fh'] as $fk) {
                        if (($v = (string)($_GET[$fk] ?? '')) !== '') echo '&' . $fk . '=' . urlencode($v);
                    }
                ?>"
                class="bg-white rounded-xl border border-slate-200 shadow-2xl w-full p-5" style="max-width:380px">
            <input type="hidden" name="periodo" :value="periodo">
            <h3 class="text-[14px] font-bold text-slate-900 mb-1">Exportar ausencias</h3>
            <p class="text-[11px] text-slate-500 mb-4" x-text="{
                mes: 'Ausencias que tocan el mes elegido.',
                anio: 'Ausencias que tocan el año elegido.',
                rango: 'Ausencias que solapan con el rango de fechas.',
                filtrado: 'Exactamente lo que muestra ahora la lista filtrada.'
              }[periodo]"></p>
            <div x-show="periodo === 'mes'" class="mb-3">
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Mes
                <input type="month" name="mes" value="<?php echo s($mes); ?>" class="<?php echo s(ui_field_classes('text', 'sm')); ?> mt-1"></label>
            </div>
            <div x-show="periodo === 'anio'" class="mb-3">
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Año
                <select name="anio" data-core-select data-core-select-search="false" x-init="$nextTick(() => window.CoreSelect && window.CoreSelect.mount($el))" class="<?php echo s(ui_field_classes('select', 'sm')); ?> mt-1">
                  <?php for ($y = (int)$anio + 1; $y >= (int)$anio - 5; $y--): ?>
                  <option value="<?php echo $y; ?>" <?php echo $y === (int)$anio ? 'selected' : ''; ?>><?php echo $y; ?></option>
                  <?php endfor; ?>
                </select></label>
            </div>
            <div x-show="periodo === 'rango'" class="grid grid-cols-2 gap-2 mb-3">
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Desde
                <input type="date" name="desde" class="<?php echo s(ui_field_classes('text', 'sm')); ?> mt-1"></label>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Hasta
                <input type="date" name="hasta" class="<?php echo s(ui_field_classes('text', 'sm')); ?> mt-1"></label>
            </div>
            <p class="text-[11px] font-semibold text-slate-500 mb-1.5">Formato</p>
            <div class="flex gap-2 mb-5">
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex-1 flex items-center gap-1.5 has-[:checked]:border-indigo-400 has-[:checked]:bg-indigo-50">
                <input type="radio" name="formato" value="csv" checked class="<?php echo s(ui_field_classes('choice')); ?>"> CSV</label>
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex-1 flex items-center gap-1.5 has-[:checked]:border-indigo-400 has-[:checked]:bg-indigo-50">
                <input type="radio" name="formato" value="xls" class="<?php echo s(ui_field_classes('choice')); ?>"> Excel</label>
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex-1 flex items-center gap-1.5 has-[:checked]:border-indigo-400 has-[:checked]:bg-indigo-50">
                <input type="radio" name="formato" value="pdf" class="<?php echo s(ui_field_classes('choice')); ?>"> PDF</label>
            </div>
            <div class="flex justify-end gap-2">
              <button type="button" @click="expModal = false" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Cancelar</button>
              <button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?>">Exportar</button>
            </div>
          </form>
        </div>
      </template>
    </div>
  </div>

  <?php if ($flashErrors): ?>
  <div class="bg-red-50 border border-red-200 rounded-xl p-3.5 text-[13px] text-red-700">
    <p class="font-semibold flex items-center gap-1.5 mb-1"><i data-lucide="alert-triangle" class="w-4 h-4"></i> Revisa el formulario:</p>
    <ul class="list-disc pl-6 space-y-0.5">
      <?php foreach ($flashErrors as $err): ?><li><?php echo s(is_string($err) ? $err : json_encode($err)); ?></li><?php endforeach; ?>
    </ul>
  </div>
  <?php elseif (is_array($flash) && !empty($flash['msg']) && !empty($flash['ok'])): ?>
  <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-3.5 text-[13px] text-emerald-700 flex items-center gap-1.5">
    <i data-lucide="check-circle-2" class="w-4 h-4"></i> <?php echo s((string)$flash['msg']); ?>
  </div>
  <?php endif; ?>

  <?php if ($vista === 'lista'): ?>
  <!-- Búsqueda y filtros (fuera de la región: el input no pierde el foco) -->
  <form id="rrhh-aus-filters" hx-get="router.php" hx-target="#rrhh-aus-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name='q']"
        onsubmit="return false">
    <input type="hidden" name="view" value="rrhh_ausencias">
    <input type="hidden" name="partial" value="table">
    <input type="hidden" name="vista" value="lista">
    <div class="flex flex-wrap items-center gap-2">
      <div class="relative flex-1" style="min-width:220px">
        <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
        <input type="search" name="q" value="<?php echo s((string)($_GET['q'] ?? '')); ?>" placeholder="Buscar por empleado o motivo…"
               class="<?php echo s(ui_field_classes('text', 'sm')); ?> pl-9 pr-3">
      </div>
      <select name="emp" data-core-select data-core-select-search="false" class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?>">
        <option value="">Empleado: todos</option>
        <?php foreach ($empleadosAll as $e): ?>
        <option value="<?php echo (int)$e['id']; ?>" <?php echo (int)($_GET['emp'] ?? 0) === (int)$e['id'] ? 'selected' : ''; ?>><?php echo s((string)$e['nombre']); ?></option>
        <?php endforeach; ?>
      </select>
      <select name="dep" data-core-select data-core-select-search="false" class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?>">
        <option value="">Departamento: todos</option>
        <?php foreach ($departamentos as $d): ?>
        <option value="<?php echo (int)$d['id']; ?>" <?php echo (int)($_GET['dep'] ?? 0) === (int)$d['id'] ? 'selected' : ''; ?>><?php echo s((string)$d['nombre']); ?></option>
        <?php endforeach; ?>
      </select>
      <select name="tipo" data-core-select data-core-select-search="false" class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?>">
        <option value="">Tipo: todos</option>
        <?php foreach ($tipos as $k => $l): ?>
        <option value="<?php echo s($k); ?>" <?php echo (string)($_GET['tipo'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option>
        <?php endforeach; ?>
      </select>
      <select name="estado" data-core-select data-core-select-search="false" class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?>">
        <option value="">Estado: todos</option>
        <?php foreach ($estadosCat as $k => $l): ?>
        <option value="<?php echo s($k); ?>" <?php echo (string)($_GET['estado'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option>
        <?php endforeach; ?>
      </select>
      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> flex items-center gap-1">Del
        <input type="date" name="fd" value="<?php echo s((string)($_GET['fd'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'sm', 'auto')); ?>"></label>
      <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> flex items-center gap-1">al
        <input type="date" name="fh" value="<?php echo s((string)($_GET['fh'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'sm', 'auto')); ?>"></label>
      <a href="router.php?view=rrhh_ausencias" hx-get="router.php?view=rrhh_ausencias" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="text-[12px] text-slate-500 hover:text-slate-900 underline underline-offset-2">Limpiar</a>
    </div>
  </form>
  <?php endif; ?>

  <?php echo $regionHtml; ?>

  <!-- Saldo de vacaciones por empleado -->
  <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
    <div class="px-4 py-3 border-b border-slate-200 flex items-center gap-2">
      <i data-lucide="palmtree" class="w-4 h-4 text-sky-500"></i>
      <h2 class="text-lg font-semibold text-slate-900">Saldo de vacaciones por empleado · <?php echo $anio; ?></h2>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200">
          <tr class="text-left text-[11px] font-semibold uppercase tracking-wide text-slate-500">
            <th class="px-3 py-2">Empleado</th>
            <th class="px-3 py-2 text-right">Total</th>
            <th class="px-3 py-2 text-right">Usados</th>
            <th class="px-3 py-2 text-right">Pendientes</th>
            <th class="px-3 py-2 text-right">Restantes</th>
            <th class="px-3 py-2 w-1/3">Consumo</th>
          </tr>
        </thead>
        <tbody>
          <?php
          $empRows = $pdo->query("SELECT * FROM rrhh_empleados WHERE estado = 'activo' ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
          if (!$empRows): ?>
          <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500 text-sm">No hay empleados activos.</td></tr>
          <?php endif;
          foreach ($empRows as $e):
              $bal = rrhh_balance_vacaciones($pdo, $e);
              $pct = $bal['total'] > 0 ? min(100, (int)round($bal['usados'] * 100 / $bal['total'])) : 0;
              $neg = $bal['restantes'] < 0;
          ?>
          <tr class="border-b border-slate-100 hover:bg-slate-50/70">
            <td class="px-3 py-2">
              <a href="#" hx-get="router.php?view=rrhh_empleado_detalle&id=<?php echo (int)$e['id']; ?>&tab=ausencias" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="font-medium text-slate-900 hover:text-indigo-600"><?php echo s((string)$e['nombre']); ?></a>
            </td>
            <td class="px-3 py-2 text-right"><?php echo (int)$bal['total']; ?></td>
            <td class="px-3 py-2 text-right"><?php echo rtrim(rtrim(number_format((float)$bal['usados'], 1, ',', '.'), '0'), ','); ?></td>
            <td class="px-3 py-2 text-right text-amber-600"><?php echo rtrim(rtrim(number_format((float)$bal['pendientes'], 1, ',', '.'), '0'), ','); ?></td>
            <td class="px-3 py-2 text-right font-semibold <?php echo $neg ? 'text-red-600' : 'text-emerald-600'; ?>"><?php echo rtrim(rtrim(number_format((float)$bal['restantes'], 1, ',', '.'), '0'), ','); ?></td>
            <td class="px-3 py-2">
              <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
                <div class="h-2 rounded-full <?php echo $neg ? 'bg-red-500' : ($pct >= 80 ? 'bg-amber-500' : 'bg-sky-500'); ?>" style="width:<?php echo $pct; ?>%"></div>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Modal solicitar/editar ausencia -->
  <div id="rrhh-aus-modal" class="fixed inset-0 z-50 items-center justify-center bg-slate-900/40 p-4 <?php echo $modalAbierto ? 'flex' : 'hidden'; ?>">
    <div class="bg-white rounded-xl border border-slate-200 shadow-2xl w-full max-h-full overflow-y-auto p-5" style="max-width:440px">
      <div class="flex items-center justify-between mb-3">
        <h3 id="rrhh-aus-modal-title" class="text-[14px] font-bold text-slate-900"><?php echo !empty($old['id']) ? 'Editar ausencia' : 'Solicitar ausencia'; ?></h3>
        <button type="button" data-aus-close class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <form id="rrhh-aus-form" hx-post="<?php echo s($selfUrl . '&action=ausencia_save'); ?>" hx-target="#main-content" hx-swap="innerHTML"
            hx-encoding="multipart/form-data" class="space-y-3 text-[13px]">
        <input type="hidden" name="id" id="rrhh-aus-f-id" value="<?php echo (int)($old['id'] ?? 0) ?: ''; ?>">
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Empleado *
          <select name="empleado_id" id="rrhh-aus-f-emp" required data-core-select data-core-select-placeholder="Seleccionar empleado" class="<?php echo s(ui_field_classes('select')); ?> mt-1">
            <option value="">— Selecciona —</option>
            <?php foreach ($empleadosAll as $e): if ($e['estado'] !== 'activo' && (int)($old['empleado_id'] ?? 0) !== (int)$e['id']) continue; ?>
            <option value="<?php echo (int)$e['id']; ?>" <?php echo (int)($old['empleado_id'] ?? 0) === (int)$e['id'] ? 'selected' : ''; ?>><?php echo s((string)$e['nombre']); ?></option>
            <?php endforeach; ?>
          </select></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Tipo *
          <select name="tipo" id="rrhh-aus-f-tipo" required data-core-select data-core-select-search="false" class="<?php echo s(ui_field_classes('select')); ?> mt-1">
            <?php foreach ($tipos as $k => $l): ?>
            <option value="<?php echo s($k); ?>" <?php echo (string)($old['tipo'] ?? 'vacaciones') === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option>
            <?php endforeach; ?>
          </select></label>
        <div class="grid grid-cols-2 gap-2">
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Fecha inicio *
            <input type="date" name="fecha_inicio" id="rrhh-aus-f-ini" required value="<?php echo s((string)($old['fecha_inicio'] ?? '')); ?>"
                   class="<?php echo s(ui_field_classes('text')); ?> mt-1"></label>
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Fecha fin *
            <input type="date" name="fecha_fin" id="rrhh-aus-f-fin" required value="<?php echo s((string)($old['fecha_fin'] ?? '')); ?>"
                   class="<?php echo s(ui_field_classes('text')); ?> mt-1"></label>
        </div>
        <p id="rrhh-aus-f-dias" class="text-[11px] text-slate-500 flex items-center gap-1"><i data-lucide="info" class="w-3.5 h-3.5"></i>
          Los días laborables (sin fines de semana ni festivos) se calcularán al guardar.</p>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Motivo
          <textarea name="motivo" id="rrhh-aus-f-motivo" rows="2" class="<?php echo s(ui_field_classes('textarea')); ?> mt-1"
                    placeholder="Opcional"><?php echo s((string)($old['motivo'] ?? '')); ?></textarea></label>
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Justificante (PDF / JPG / PNG, opcional)
          <input type="file" name="justificante" accept=".pdf,.jpg,.jpeg,.png" data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-instant-upload="false" data-core-filepond-accepted-file-types="application/pdf,image/jpeg,image/png" data-core-filepond-expected-types="Admite PDF, JPG y PNG" data-core-filepond-max-file-size="10MB"></label>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" data-aus-close class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Cancelar</button>
          <button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?>">Guardar</button>
        </div>
      </form>
    </div>
  </div>
</section>

<?php echo $flashJs; ?>

<script data-fragment-script="rrhh-ausencias">
if (!window.nxConfirm) {
  var nxConfirmSecondaryClass = <?php echo json_encode(ui_button_classes('secondary', 'sm')); ?>;
  var nxConfirmPrimaryClass = <?php echo json_encode(ui_button_classes('primary', 'sm')); ?>;
  var nxConfirmDangerClass = <?php echo json_encode(ui_button_classes('danger', 'sm')); ?>;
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
        + '<button type="button" data-nx-cancel class="' + nxConfirmSecondaryClass + '"></button>'
        + '<button type="button" data-nx-ok class="' + (opts.tone === 'danger' ? nxConfirmDangerClass : nxConfirmPrimaryClass) + '"></button>'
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
  if (!window.__rrhhAusInit) {
    window.__rrhhAusInit = true;

    function modal() { return document.getElementById('rrhh-aus-modal'); }
    function setVal(id, v) { var el = document.getElementById(id); if (el) el.value = v == null ? '' : v; }
    function toast(msg, type) { window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: msg, type: type || 'info' } })); }

    window.__rrhhAusOpen = function (data) {
      var m = modal();
      if (!m) return;
      data = data || {};
      var title = document.getElementById('rrhh-aus-modal-title');
      if (title) title.textContent = data.id ? 'Editar ausencia' : 'Solicitar ausencia';
      setVal('rrhh-aus-f-id', data.id || '');
      setVal('rrhh-aus-f-emp', data.empleado_id || '');
      setVal('rrhh-aus-f-tipo', data.tipo || 'vacaciones');
      setVal('rrhh-aus-f-ini', data.fecha_inicio || '');
      setVal('rrhh-aus-f-fin', data.fecha_fin || '');
      setVal('rrhh-aus-f-motivo', data.motivo || '');
      m.classList.remove('hidden'); m.classList.add('flex');
    };

    window.__rrhhAusClose = function () {
      var m = modal();
      if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
    };

    // Delegación en document: sobrevive a los swaps de HTMX
    document.addEventListener('click', function (e) {
      var t = e.target;
      if (!t || !t.closest) return;

      if (t.closest('[data-aus-new]')) { e.preventDefault(); window.__rrhhAusOpen({}); return; }
      if (t.closest('[data-aus-close]')) { e.preventDefault(); window.__rrhhAusClose(); return; }

      var m = modal();
      if (m && !m.classList.contains('hidden') && t === m) { window.__rrhhAusClose(); return; }

      var be = t.closest('[data-aus-edit]');
      if (be) {
        e.preventDefault();
        var data = {};
        try { data = JSON.parse(be.dataset.aus || '{}'); } catch (err) { data = {}; }
        window.__rrhhAusOpen(data);
        return;
      }

      var bd = t.closest('[data-aus-del]');
      if (bd) {
        e.preventDefault();
        if (!bd.dataset.nxConfirmed) {
          nxConfirm('¿Eliminar la ausencia de ' + (bd.dataset.nombre || 'este empleado') + '? Se borrará también el justificante y su espejo en el fichador.', { tone: 'danger' }).then(function (ok) { if (!ok) return; bd.dataset.nxConfirmed = '1'; bd.click(); delete bd.dataset.nxConfirmed; });
          return;
        }
        if (window.htmx) {
          htmx.ajax('POST', 'router.php?view=rrhh_ausencias&action=ausencia_delete', {
            target: '#main-content', swap: 'innerHTML', values: { id: bd.dataset.id }
          });
        } else {
          toast('HTMX no disponible', 'error');
        }
        return;
      }
    });

    // Aviso en vivo del rango de fechas del formulario
    document.addEventListener('change', function (e) {
      var t = e.target;
      if (!t || (t.id !== 'rrhh-aus-f-ini' && t.id !== 'rrhh-aus-f-fin')) return;
      var ini = document.getElementById('rrhh-aus-f-ini');
      var fin = document.getElementById('rrhh-aus-f-fin');
      var p = document.getElementById('rrhh-aus-f-dias');
      if (!ini || !fin || !p) return;
      if (ini.value && fin.value && fin.value < ini.value) {
        p.textContent = 'La fecha fin no puede ser anterior a la fecha de inicio.';
        p.classList.add('text-red-600');
      } else if (ini.value && fin.value) {
        var d1 = new Date(ini.value + 'T12:00:00'), d2 = new Date(fin.value + 'T12:00:00');
        var naturales = Math.round((d2 - d1) / 86400000) + 1;
        p.textContent = naturales + ' día(s) naturales seleccionados. Los laborables exactos (sin findes ni festivos) se calcularán al guardar.';
        p.classList.remove('text-red-600');
      }
    });
  }
  if (window.lucide) lucide.createIcons();
})();
</script>
