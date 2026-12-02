<?php
/**
 * PROYECTOS · views/equipo.php — vista proyectos_equipo (BUILD_SPEC SECCIÓN 8).
 *
 * Distribución de carga del equipo con pj_carga_equipo (filtros proyecto /
 * cliente / rango de fechas / estado, en un form FUERA de la región partial).
 * Una card por persona: avatar + nombre, nº de tareas total/completadas/
 * pendientes (y dentro de pendientes: en curso / por hacer / vencidas), % de
 * carga sobre el total del equipo (suma 100 %), pj_carga_bar con color por
 * umbral sobre la media (umbral_carga_alto_pct ámbar, umbral_carga_pct rojo,
 * de pj_settings), y horas asignadas vs capacidad (capacidad_semanal_horas ×
 * semanas del rango). Se resalta el sobrecargado y el que tiene margen.
 * Chart pastel de distribución (ECharts). Clic en persona (?persona=N) → panel
 * detalle con sus tareas (proyecto, fecha límite, estado) + reasignar por tarea
 * (equipo_reasignar) y marcar hecha/no completada (tarea_estado, que ya existe).
 * Fechas calculadas en PHP (portabilidad). data-module-root.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/plan.php';
pj_require('ver');

$flash   = $module_action_result ?? null;
$partial = (string)($_GET['partial'] ?? '') === '1';

// ── Filtros ─────────────────────────────────────────────────────────────────
$fProyecto = (int)($_GET['proyecto'] ?? 0);
$fCliente  = (int)($_GET['cliente'] ?? 0);
$fEstado   = (string)($_GET['estado'] ?? '');   // '', 'hecho' (completadas), 'pendiente' (no completadas)
$fDesde    = trim((string)($_GET['desde'] ?? ''));
$fHasta    = trim((string)($_GET['hasta'] ?? ''));
$desde = ($fDesde !== '' && strtotime($fDesde)) ? date('Y-m-d', strtotime($fDesde)) : null;
$hasta = ($fHasta !== '' && strtotime($fHasta)) ? date('Y-m-d', strtotime($fHasta)) : null;
$personaSel = (int)($_GET['persona'] ?? 0);

// Estado para pj_carga_equipo: 'hecho' filtra completadas. "No completadas" no
// es un único estado, se resuelve luego en la card; para el motor solo pasamos
// 'hecho' si el usuario pidió explícitamente completadas.
$filtros = array_filter([
    'proyecto_id' => $fProyecto ?: null,
    'client_id'   => $fCliente ?: null,
    'desde'       => $desde,
    'hasta'       => $hasta,
    'estado'      => $fEstado === 'hecho' ? 'hecho' : null,
]);

$carga = pj_carga_equipo($pdo, $filtros);
// Si el filtro es "no completadas", quedarnos con quien tenga pendientes
if ($fEstado === 'pendiente') {
    $carga = array_values(array_filter($carga, fn($c) => $c['pendientes'] > 0));
}
$conCarga = array_values(array_filter($carga, fn($c) => $c['total'] > 0 || $c['pct_carga'] > 0));

// ── Umbrales + capacidad (pj_settings) ──────────────────────────────────────
$umbralAlto = (float)pj_setting_get('umbral_carga_alto_pct', 110);
$umbralRojo = (float)pj_setting_get('umbral_carga_pct', 130);
$capSemanal = (float)pj_setting_get('capacidad_semanal_horas', 35);

// Semanas del rango (para capacidad). Sin rango → estimar por defecto 4 semanas.
$semanas = 4.0;
if ($desde !== null && $hasta !== null) {
    $dias = (strtotime($hasta) - strtotime($desde)) / 86400 + 1;
    $semanas = max(1.0, round($dias / 7, 1));
}
$capacidadPersona = round($capSemanal * $semanas, 1);

// Media de % de carga sobre las personas con carga (para pj_carga_bar)
$mediaPct = 0.0;
if ($conCarga) {
    $suma = 0.0; foreach ($conCarga as $c) { $suma += $c['pct_carga']; }
    $mediaPct = $suma / count($conCarga);
}

// ── Chart pastel de distribución ────────────────────────────────────────────
$pieLabels = []; $pieData = [];
foreach ($conCarga as $c) { $pieLabels[] = $c['nombre']; $pieData[] = round($c['pct_carga'], 1); }
$cfgPie = [
    'chart'  => ['type' => 'pie', 'height' => 260],
    'series' => $pieData,
    'labels' => $pieLabels,
    'legend' => ['position' => 'bottom', 'fontSize' => '11px'],
];

// ── Opciones de filtro ──────────────────────────────────────────────────────
$proyectosOpt = [];
foreach ($pdo->query('SELECT id, nombre FROM pj_proyectos WHERE archivado = 0 ORDER BY nombre') as $p) {
    $proyectosOpt[(int)$p['id']] = (string)$p['nombre'];
}
$clientesFiltro = [];
foreach ($pdo->query('SELECT DISTINCT client_id, cliente_nombre FROM pj_proyectos WHERE client_id IS NOT NULL AND archivado = 0 ORDER BY cliente_nombre') as $c) {
    $clientesFiltro[(int)$c['client_id']] = (string)($c['cliente_nombre'] ?: pj_client_name((int)$c['client_id']));
}

$estadosTarea = pj_estados_tarea();
$usersOpt     = pj_users_options();

// ── Tareas de la persona seleccionada (panel detalle) ───────────────────────
$tareasPersona = [];
if ($personaSel > 0) {
    $tw = ['t.asignado_user_id = ?', 'p.archivado = 0']; $tp = [$personaSel];
    if ($fProyecto > 0) { $tw[] = 't.proyecto_id = ?'; $tp[] = $fProyecto; }
    if ($fCliente > 0)  { $tw[] = 'p.client_id = ?';   $tp[] = $fCliente; }
    if ($desde !== null) { $tw[] = 't.fecha_limite >= ?'; $tp[] = $desde; }
    if ($hasta !== null) { $tw[] = 't.fecha_limite <= ?'; $tp[] = $hasta; }
    if ($fEstado === 'hecho')     { $tw[] = "t.estado = 'hecho'"; }
    if ($fEstado === 'pendiente') { $tw[] = "t.estado != 'hecho'"; }
    $stTP = $pdo->prepare('SELECT t.*, p.nombre AS proyecto_nombre, p.id AS pid
        FROM pj_tareas t JOIN pj_proyectos p ON p.id = t.proyecto_id
        WHERE ' . implode(' AND ', $tw) . ' ORDER BY (t.estado = \'hecho\'), t.fecha_limite IS NULL, t.fecha_limite, t.id');
    $stTP->execute($tp);
    $tareasPersona = $stTP->fetchAll(PDO::FETCH_ASSOC);
}

$hoy = date('Y-m-d');
$regionUrl = pj_qs(['partial' => '1']);

ob_start(); ?>
<div id="pj-equipo-region" data-url="<?= s($regionUrl) ?>" data-module-root="proyectos">
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 mb-4">
    <!-- Cards de personas -->
    <div id="pj-guide-cards" class="lg:col-span-2 space-y-2.5">
      <?php if (!$conCarga): ?>
        <div class="bg-surface rounded-xl border border-slate-200 p-8 text-center text-secondary text-sm">
          <i data-lucide="users" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
          No hay tareas asignadas que coincidan con los filtros.
        </div>
      <?php else: foreach ($conCarga as $c):
          $ratio = $mediaPct > 0 ? $c['pct_carga'] / $mediaPct * 100 : 0.0;
          if ($ratio >= $umbralRojo)      { $tag = ['Sobrecargado', 'red',     'flame']; }
          elseif ($ratio >= $umbralAlto)  { $tag = ['Carga alta',   'amber',   'trending-up']; }
          else                            { $tag = ['Con margen',    'emerald', 'check']; }
          $tc = pj_color_classes($tag[1]);
          $horasAsig = (float)$c['horas_asignadas'];
          $capPct = $capacidadPersona > 0 ? min(100, round($horasAsig / $capacidadPersona * 100)) : 0;
          $isSel = $personaSel === (int)$c['user_id'];
          $selUrl = pj_qs(['persona' => $isSel ? null : (int)$c['user_id']]);
      ?>
      <div class="bg-surface rounded-xl border <?= $isSel ? 'border-indigo-400 ring-1 ring-indigo-200' : 'border-slate-200' ?> overflow-hidden">
        <div class="p-3.5">
          <div class="flex items-start justify-between gap-3 mb-2.5">
            <div class="flex items-center gap-2.5 min-w-0">
              <?= pj_avatar((int)$c['user_id'], 'w-9 h-9') ?>
              <div class="min-w-0">
                <p class="text-[13.5px] font-semibold text-primary truncate"><?= s($c['nombre']) ?></p>
                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full border <?= $tc['badge'] ?> text-[10.5px] font-semibold">
                  <i data-lucide="<?= $tag[2] ?>" class="w-3 h-3"></i><?= $tag[0] ?></span>
              </div>
            </div>
            <a href="<?= s($selUrl) ?>" hx-get="<?= s($selUrl) ?>" hx-target="#pj-equipo-region" hx-swap="outerHTML"
               class="shrink-0 inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-300 text-[11.5px] font-semibold text-primary hover:bg-slate-50">
              <i data-lucide="<?= $isSel ? 'chevron-up' : 'list' ?>" class="w-3.5 h-3.5"></i><?= $isSel ? 'Ocultar' : 'Ver tareas' ?></a>
          </div>

          <!-- Contadores -->
          <div class="grid grid-cols-3 gap-2 mb-2.5">
            <div class="rounded-lg bg-slate-50 border border-slate-100 px-2 py-1.5 text-center">
              <p class="text-[15px] font-bold text-primary tabular-nums"><?= (int)$c['total'] ?></p>
              <p class="text-[10px] text-secondary">tareas</p>
            </div>
            <div class="rounded-lg bg-emerald-50 border border-emerald-100 px-2 py-1.5 text-center">
              <p class="text-[15px] font-bold text-emerald-700 tabular-nums"><?= (int)$c['hechas'] ?></p>
              <p class="text-[10px] text-emerald-600">completadas</p>
            </div>
            <div class="rounded-lg bg-amber-50 border border-amber-100 px-2 py-1.5 text-center">
              <p class="text-[15px] font-bold text-amber-700 tabular-nums"><?= (int)$c['pendientes'] ?></p>
              <p class="text-[10px] text-amber-600">pendientes</p>
            </div>
          </div>
          <p class="text-[11px] text-secondary mb-2.5">
            Pendientes: <span class="font-semibold text-blue-600"><?= (int)$c['en_curso'] ?></span> en curso ·
            <span class="font-semibold text-slate-600"><?= (int)$c['por_hacer'] ?></span> por hacer ·
            <span class="font-semibold text-red-600"><?= (int)$c['vencidas'] ?></span> vencidas
          </p>

          <!-- % de carga sobre el total del equipo -->
          <div class="mb-2">
            <div class="flex items-center justify-between text-[11px] text-secondary mb-1">
              <span>% de carga sobre el equipo</span>
              <span class="text-slate-400">media <?= number_format($mediaPct, 1, ',', '.') ?>%</span>
            </div>
            <?= pj_carga_bar((float)$c['pct_carga'], $mediaPct, $umbralAlto, $umbralRojo) ?>
          </div>

          <!-- Horas asignadas vs capacidad -->
          <div>
            <div class="flex items-center justify-between text-[11px] text-secondary mb-1">
              <span>Horas asignadas vs capacidad</span>
              <span class="font-semibold <?= $horasAsig > $capacidadPersona ? 'text-red-600' : 'text-primary' ?>"><?= pj_horas_fmt($horasAsig) ?> / <?= pj_horas_fmt($capacidadPersona) ?></span>
            </div>
            <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?> block h-2 overflow-hidden">
              <span class="block h-full rounded-full <?= $horasAsig > $capacidadPersona ? 'bg-red-500' : 'bg-indigo-500' ?>" style="width:<?= $capPct ?>%"></span>
            </span>
          </div>
        </div>

        <?php if ($isSel): ?>
        <!-- Panel de detalle: tareas de la persona -->
        <div class="border-t border-slate-200 bg-slate-50/60 p-3.5">
          <p class="text-[11.5px] font-semibold text-slate-600 mb-2 flex items-center gap-1.5"><i data-lucide="list-checks" class="w-3.5 h-3.5 text-indigo-500"></i>Tareas de <?= s($c['nombre']) ?></p>
          <?php if (!$tareasPersona): ?>
            <p class="text-[12px] text-secondary">Sin tareas con los filtros actuales.</p>
          <?php else: ?>
          <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
            <table class="w-full text-[12px]">
              <thead class="bg-slate-50 border-b border-slate-200 text-slate-400">
                <tr>
                  <th class="px-2.5 py-1.5 text-left font-semibold">Tarea</th>
                  <th class="px-2.5 py-1.5 text-left font-semibold">Proyecto</th>
                  <th class="px-2.5 py-1.5 text-left font-semibold">Fecha límite</th>
                  <th class="px-2.5 py-1.5 text-left font-semibold">Estado</th>
                  <th class="px-2.5 py-1.5 text-right font-semibold">Acciones</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($tareasPersona as $t): $vencida = $t['estado'] !== 'hecho' && !empty($t['fecha_limite']) && $t['fecha_limite'] < $hoy; ?>
                <tr class="border-b border-slate-100" data-pj-task-row="<?= (int)$t['id'] ?>">
                  <td class="px-2.5 py-2 font-medium text-primary"><?= s($t['titulo']) ?></td>
                  <td class="px-2.5 py-2 text-secondary truncate" style="max-width:160px"><?= s($t['proyecto_nombre']) ?></td>
                  <td class="px-2.5 py-2 whitespace-nowrap <?= $vencida ? 'text-red-600 font-semibold' : 'text-secondary' ?>"><?= $t['fecha_limite'] ? pj_date_es($t['fecha_limite']) : '—' ?></td>
                  <td class="px-2.5 py-2"><?= pj_badge($estadosTarea, $t['estado']) ?></td>
                  <td class="px-2.5 py-2">
                    <div class="flex items-center justify-end gap-1">
                      <!-- Marcar hecha / no completada -->
                      <?php if ($t['estado'] === 'hecho'): ?>
                        <button type="button" data-pj-task-estado="<?= (int)$t['id'] ?>" data-estado="por_hacer" title="Marcar como no completada"
                                class="inline-flex items-center justify-center w-7 h-7 rounded-md text-slate-500 hover:bg-amber-50 hover:text-amber-600"><i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i></button>
                      <?php else: ?>
                        <button type="button" data-pj-task-estado="<?= (int)$t['id'] ?>" data-estado="hecho" title="Marcar como hecha"
                                class="inline-flex items-center justify-center w-7 h-7 rounded-md text-slate-500 hover:bg-emerald-50 hover:text-emerald-600"><i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i></button>
                      <?php endif; ?>
                      <!-- Reasignar -->
                      <form class="inline-flex items-center gap-1" data-pj-reasignar="<?= (int)$t['id'] ?>" onsubmit="return false">
                        <select name="user_id" class="px-1.5 py-1 rounded-md border border-slate-300 text-[11.5px] bg-white" title="Reasignar a…">
                          <?php foreach ($usersOpt as $uid2 => $un2): ?>
                            <option value="<?= $uid2 ?>" <?= (int)$t['asignado_user_id'] === $uid2 ? 'selected' : '' ?>><?= s($un2) ?></option>
                          <?php endforeach; ?>
                        </select>
                        <button type="submit" title="Reasignar tarea"
                                class="inline-flex items-center justify-center w-7 h-7 rounded-md text-slate-500 hover:bg-indigo-50 hover:text-indigo-600"><i data-lucide="user-check" class="w-3.5 h-3.5"></i></button>
                      </form>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
      <?php endforeach; endif; ?>
    </div>

    <!-- Chart de distribución + resumen -->
    <div id="pj-guide-chart" class="space-y-3">
      <div class="bg-surface rounded-xl border border-slate-200 p-3.5">
        <p class="text-[12px] font-semibold text-slate-600 mb-2 flex items-center gap-1.5"><i data-lucide="pie-chart" class="w-3.5 h-3.5 text-violet-500"></i>Distribución de carga</p>
        <?php if ($pieData): ?>
          <div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($cfgPie)) ?>" style="min-height:260px"></div>
        <?php else: ?><p class="text-[12px] text-secondary py-8 text-center">Sin datos para el gráfico.</p><?php endif; ?>
      </div>
      <div class="bg-surface rounded-xl border border-slate-200 p-3.5 text-[11.5px] text-secondary space-y-1">
        <p class="font-semibold text-slate-600 mb-1">Referencia de umbrales</p>
        <p><span class="inline-block w-2.5 h-2.5 rounded-full bg-emerald-500 align-middle mr-1"></span>Con margen: bajo el <?= (int)$umbralAlto ?>% de la media</p>
        <p><span class="inline-block w-2.5 h-2.5 rounded-full bg-amber-500 align-middle mr-1"></span>Carga alta: ≥ <?= (int)$umbralAlto ?>% de la media</p>
        <p><span class="inline-block w-2.5 h-2.5 rounded-full bg-red-500 align-middle mr-1"></span>Sobrecarga: ≥ <?= (int)$umbralRojo ?>% de la media</p>
        <p class="pt-1 border-t border-slate-100 mt-1">Capacidad estimada: <?= number_format($capSemanal, 0, ',', '.') ?> h/semana × <?= number_format($semanas, 1, ',', '.') ?> semanas = <?= pj_horas_fmt($capacidadPersona) ?>/persona.</p>
      </div>
    </div>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }

$exportExtra = array_filter([
    'proyecto' => $fProyecto ?: '', 'cliente' => $fCliente ?: '', 'estado' => $fEstado,
    'desde' => $desde ?: '', 'hasta' => $hasta ?: '',
], fn($v) => $v !== '' && $v !== null);
?>
<div data-module-root="proyectos" x-data>
  <?= pj_flash_toast($flash) ?><?= pj_saved_toast() ?>
  <?= pj_page_header('users', 'Distribución de carga del equipo', 'Tareas, % de carga y horas asignadas vs capacidad por persona',
        '<span id="pj-guide-export">' . pj_export_menu('router.php?view=proyectos_equipo&action=equipo_export', $exportExtra) . '</span>'
        . pj_guide_button('equipo')) ?>

  <!-- Filtros FUERA de la región (patrón partial) -->
  <form id="pj-guide-filtros" hx-get="router.php?view=proyectos_equipo" hx-target="#pj-equipo-region" hx-swap="outerHTML"
        hx-trigger="change, submit" class="flex flex-wrap items-end gap-2 mb-4">
    <input type="hidden" name="view" value="proyectos_equipo">
    <input type="hidden" name="partial" value="1">
    <?php if ($personaSel > 0): ?><input type="hidden" name="persona" value="<?= $personaSel ?>"><?php endif; ?>
    <div>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Proyecto</label>
      <select name="proyecto" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[13px] bg-white">
        <option value="">Todos</option>
        <?php foreach ($proyectosOpt as $pid2 => $pn2): ?>
          <option value="<?= $pid2 ?>" <?= $fProyecto === $pid2 ? 'selected' : '' ?>><?= s($pn2) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Cliente</label>
      <select name="cliente" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[13px] bg-white">
        <option value="">Todos</option>
        <?php foreach ($clientesFiltro as $cid => $cn): ?>
          <option value="<?= $cid ?>" <?= $fCliente === $cid ? 'selected' : '' ?>><?= s($cn) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Estado</label>
      <select name="estado" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[13px] bg-white">
        <option value="">Todas</option>
        <option value="hecho" <?= $fEstado === 'hecho' ? 'selected' : '' ?>>Completadas</option>
        <option value="pendiente" <?= $fEstado === 'pendiente' ? 'selected' : '' ?>>No completadas</option>
      </select>
    </div>
    <div>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Desde</label>
      <input type="date" name="desde" value="<?= s($fDesde) ?>" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[13px]">
    </div>
    <div>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Hasta</label>
      <input type="date" name="hasta" value="<?= s($fHasta) ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
    </div>
  </form>

  <?= $region ?>
</div>
<?php
// JS del equipo (guard __pjEquipoInit + delegación en document, HTMX-safe).
echo <<<'HTML'
<script data-fragment-script="pj-equipo">
(function () {
  if (window.__pjEquipoInit) return;
  window.__pjEquipoInit = true;

  function reloadRegion() {
    var el = document.getElementById('pj-equipo-region');
    if (el && window.htmx) htmx.ajax('GET', el.getAttribute('data-url'), { target: '#pj-equipo-region', swap: 'outerHTML' });
  }

  document.addEventListener('submit', function (e) {
    var form = e.target.closest('[data-pj-reasignar]');
    if (!form) return;
    e.preventDefault();
    var id = form.getAttribute('data-pj-reasignar');
    var sel = form.querySelector('select[name=user_id]');
    var uid = sel ? sel.value : '';
    window.pjPost('router.php?view=proyectos_equipo&action=equipo_reasignar', { tarea_id: id, user_id: uid }, function (j) {
      if (j && j.ok) reloadRegion();
    });
  });

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-pj-task-estado]');
    if (!btn) return;
    e.preventDefault();
    var id = btn.getAttribute('data-pj-task-estado');
    var estado = btn.getAttribute('data-estado');
    window.pjPost('router.php?view=proyectos_cronograma&action=tarea_estado', { id: id, estado: estado }, function (j) {
      if (j && j.ok) reloadRegion();
    });
  });
})();
</script>
HTML;
?>
<script data-fragment-script="pj-guide-steps-equipo">
window.pjGuideSteps = window.pjGuideSteps || {};
window.pjGuideSteps.equipo = [
  { sel: null, title: 'Distribución de carga del equipo', text: 'Cuánto trabajo tiene asignado cada persona ahora mismo: nº de tareas, % de carga sobre el total del equipo y horas asignadas frente a su capacidad estimada.' },
  { sel: '#pj-guide-filtros', title: 'Filtros', text: 'Acota por proyecto, cliente, si las tareas están completadas o no, y un rango de fechas — todo afecta a las cards, al gráfico y a la capacidad calculada (más semanas en el rango = más capacidad estimada).' },
  { sel: '#pj-guide-cards', title: 'Cards por persona', text: 'Cada persona muestra una etiqeta («Con margen», «Carga alta» o «Sobrecargado») según su % de carga respecto a la media del equipo, el desglose de tareas pendientes (en curso / por hacer / vencidas) y una comparativa de horas asignadas vs capacidad semanal estimada. El botón «Ver tareas» despliega su listado con reasignación rápida y marcar hecha/no completada, sin salir de esta pantalla.' },
  { sel: '#pj-guide-chart', title: 'Gráfico y umbrales', text: 'El pastel visualiza la distribución de carga entre todo el equipo. Debajo, la referencia de los umbrales que definen cuándo alguien pasa a «carga alta» o «sobrecarga», y cómo se calcula la capacidad por persona (horas/semana configuradas × semanas del rango de fechas).' },
  { sel: '#pj-guide-export', title: 'Exportar', text: 'Descarga los datos de carga del equipo (con los filtros aplicados) en Excel o PDF.' }
];
</script>
<?= pj_guide_engine_js() ?>
<?= pj_shared_js() ?>
