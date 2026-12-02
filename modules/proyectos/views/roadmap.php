<?php
/**
 * PROYECTOS · views/roadmap.php — vista proyectos_roadmap (SECCIÓN 1).
 *
 * Listado/tablero de proyectos con búsqueda en vivo (partial=table sobre
 * #pj-roadmap-region), filtros cliente/salud/responsable/fase con chips,
 * KPIs clicables y, por cada fila, un expandible Alpine con el mini-Gantt de
 * ALTO NIVEL: línea temporal por meses entre fecha_inicio y fecha_fin, una
 * barra por iniciativa (color pj_colores_iniciativa + avatar del responsable)
 * y los hitos como rombos ◆ posicionados por fecha. Clic en iniciativa →
 * cronograma filtrado; clic en hito → detalle pestaña entregas.
 * Posiciones/anchos del Gantt SIEMPRE con style inline (regla 8 del spec).
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/plan.php';
pj_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => pj_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Filtros → WHERE + chips ─────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (p.nombre LIKE ? OR p.cliente_nombre LIKE ? OR p.objetivo LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$fCliente = (int)($_GET['cliente'] ?? 0);
if ($fCliente > 0) {
    $where .= ' AND p.client_id = ?'; $params[] = $fCliente;
    $chips[] = ['k' => 'cliente', 'label' => 'Cliente: ' . pj_client_name($fCliente)];
}
$fSalud = (string)($_GET['salud'] ?? '');
if (isset(pj_saludes()[$fSalud])) {
    $where .= ' AND p.salud = ?'; $params[] = $fSalud;
    $chips[] = ['k' => 'salud', 'label' => 'Salud: ' . pj_saludes()[$fSalud]['label']];
}
$fResp = (int)($_GET['resp'] ?? 0);
if ($fResp > 0) {
    $where .= ' AND p.responsable_user_id = ?'; $params[] = $fResp;
    $chips[] = ['k' => 'resp', 'label' => 'Responsable: ' . (pj_users_options()[$fResp] ?? ('#' . $fResp))];
}
$fFase = (string)($_GET['fase'] ?? '');
if (isset(pj_fases()[$fFase])) {
    $where .= ' AND p.fase = ?'; $params[] = $fFase;
    $chips[] = ['k' => 'fase', 'label' => 'Fase: ' . pj_fases()[$fFase]['label']];
}

// ── Orden + paginación ──────────────────────────────────────────────────────
[$sortCol, $sortDir] = pj_sort('inicio', 'desc');
$sortMap = [
    'nombre'  => 'p.nombre',
    'cliente' => 'p.cliente_nombre',
    'fase'    => 'p.fase',
    'salud'   => 'p.salud',
    'inicio'  => 'p.fecha_inicio',
    'fin'     => 'p.fecha_fin',
];
$orderBy = ($sortMap[$sortCol] ?? 'p.fecha_inicio') . ' ' . $sortDir;
$perPage = pj_per_page();
$stC = $pdo->prepare("SELECT COUNT(*) FROM pj_proyectos p WHERE $where");
$stC->execute($params);
$total = (int)$stC->fetchColumn();
[$page, $lastPage, $offset] = pj_paginate($total, $perPage);
$st = $pdo->prepare("SELECT p.* FROM pj_proyectos p WHERE $where ORDER BY $orderBy, p.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// ── Datos del mini-Gantt (solo los proyectos de la página) ──────────────────
$pids = array_map(fn($r) => (int)$r['id'], $rows);
$inisPorProyecto = []; $hitosPorProyecto = []; $nHitos = [];
if ($pids) {
    $ph = rtrim(str_repeat('?,', count($pids)), ',');
    $stI = $pdo->prepare("SELECT * FROM pj_iniciativas WHERE proyecto_id IN ($ph) ORDER BY orden, id");
    $stI->execute($pids);
    foreach ($stI->fetchAll(PDO::FETCH_ASSOC) as $i) $inisPorProyecto[(int)$i['proyecto_id']][] = $i;
    $stH = $pdo->prepare("SELECT * FROM pj_hitos WHERE proyecto_id IN ($ph) ORDER BY fecha_objetivo, id");
    $stH->execute($pids);
    foreach ($stH->fetchAll(PDO::FETCH_ASSOC) as $h) {
        $hitosPorProyecto[(int)$h['proyecto_id']][] = $h;
        $nHitos[(int)$h['proyecto_id']] = ($nHitos[(int)$h['proyecto_id']] ?? 0) + 1;
    }
}

// ── KPIs (sobre el total, no la página) ─────────────────────────────────────
$kAct = (int)$pdo->query("SELECT COUNT(*) FROM pj_proyectos WHERE fase <> 'cerrado'")->fetchColumn();
$kCur = (int)$pdo->query("SELECT COUNT(*) FROM pj_proyectos WHERE fase = 'en_curso'")->fetchColumn();
$kRojo = (int)$pdo->query("SELECT COUNT(*) FROM pj_proyectos WHERE salud = 'rojo' AND fase <> 'cerrado'")->fetchColumn();
$kCerr = (int)$pdo->query("SELECT COUNT(*) FROM pj_proyectos WHERE fase = 'cerrado'")->fetchColumn();

// Selects de filtros: clientes con proyectos y responsables
$clientesFiltro = pj_clients_options(); // TODOS los clientes del CRM (no solo con proyectos)
foreach ($pdo->query('SELECT DISTINCT client_id, cliente_nombre FROM pj_proyectos WHERE client_id IS NOT NULL AND archivado = 0') as $c) {
    // nombre "congelado" del proyecto por si el cliente ya no existe en el CRM
    if (!isset($clientesFiltro[(int)$c['client_id']])) $clientesFiltro[(int)$c['client_id']] = (string)($c['cliente_nombre'] ?: pj_client_name((int)$c['client_id']));
}
asort($clientesFiltro, SORT_NATURAL | SORT_FLAG_CASE);

$mesesEs = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
$fmtPct  = fn(float $v): string => number_format(max(0, min(100, $v)), 3, '.', '');

ob_start(); ?>
<div id="pj-roadmap-region" data-url="<?= s($urlFn()) ?>">
  <div id="pj-guide-kpis"><?= pj_kpis([
      ['label' => 'Proyectos activos', 'value' => $kAct,  'color' => 'indigo',  'icon' => 'folder-kanban', 'url' => $urlFn(['fase' => null, 'salud' => null, 'p' => 1], ['fase', 'salud'])],
      ['label' => 'En curso',          'value' => $kCur,  'color' => 'blue',    'icon' => 'play',          'url' => $urlFn(['fase' => 'en_curso', 'p' => 1], ['salud'])],
      ['label' => 'En riesgo (rojo)',  'value' => $kRojo, 'color' => 'red',     'icon' => 'circle-alert',  'url' => $urlFn(['salud' => 'rojo', 'p' => 1], ['fase'])],
      ['label' => 'Cerrados',          'value' => $kCerr, 'color' => 'emerald', 'icon' => 'check-circle-2','url' => $urlFn(['fase' => 'cerrado', 'p' => 1], ['salud'])],
  ], '#pj-roadmap-region', 'outerHTML') ?></div>
  <?= pj_chips($chips, $urlFn, '#pj-roadmap-region', 'router.php?view=proyectos_roadmap') ?>
  <div id="pj-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <th class="w-8"></th>
        <?= pj_th('nombre', 'Proyecto', $sortCol, $sortDir, $urlFn, '#pj-roadmap-region') ?>
        <?= pj_th('cliente', 'Cliente', $sortCol, $sortDir, $urlFn, '#pj-roadmap-region') ?>
        <?= pj_th_plain('Responsable') ?>
        <?= pj_th('fase', 'Fase', $sortCol, $sortDir, $urlFn, '#pj-roadmap-region') ?>
        <?= pj_th('salud', 'Salud', $sortCol, $sortDir, $urlFn, '#pj-roadmap-region') ?>
        <?= pj_th('inicio', 'Inicio', $sortCol, $sortDir, $urlFn, '#pj-roadmap-region') ?>
        <?= pj_th('fin', 'Fin', $sortCol, $sortDir, $urlFn, '#pj-roadmap-region') ?>
        <?= pj_th_plain('Avance') ?>
        <?= pj_th_plain('Hitos', 'center') ?>
        <?= pj_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <?php if (!$rows): ?>
      <tbody><?= pj_empty(11, 'No hay proyectos que coincidan con los filtros.', 'folder-search') ?></tbody>
      <?php endif; ?>
      <?php foreach ($rows as $r):
          $pid    = (int)$r['id'];
          $avance = pj_avance_proyecto($pdo, $pid);
          $inis   = $inisPorProyecto[$pid] ?? [];
          $hitos  = $hitosPorProyecto[$pid] ?? [];

          // Rango temporal del mini-Gantt: meses completos entre inicio y fin
          $pIni = (string)($r['fecha_inicio'] ?? '');
          $pFin = (string)($r['fecha_fin'] ?? '');
          foreach ($inis as $i) {
              if (!empty($i['fecha_inicio']) && ($pIni === '' || $i['fecha_inicio'] < $pIni)) $pIni = $i['fecha_inicio'];
              if (!empty($i['fecha_fin'])    && ($pFin === '' || $i['fecha_fin'] > $pFin))    $pFin = $i['fecha_fin'];
          }
          $ganttOk = $pIni !== '' && $pFin !== '' && strtotime($pIni) && strtotime($pFin) && $pFin >= $pIni;
          $meses = []; $tsIni = $tsFin = 0; $totalDias = 1;
          if ($ganttOk) {
              $tsIni = strtotime(date('Y-m-01', strtotime($pIni)));
              $tsFin = strtotime(date('Y-m-t', strtotime($pFin)));
              $totalDias = max(1, (int)round(($tsFin - $tsIni) / 86400) + 1);
              $cur = $tsIni;
              while ($cur <= $tsFin) {
                  $dias = (int)date('t', $cur);
                  $meses[] = ['label' => $mesesEs[(int)date('n', $cur) - 1] . ' ' . date('y', $cur), 'w' => $dias / $totalDias * 100];
                  $cur = strtotime(date('Y-m-01', $cur) . ' +1 month');
              }
          }
      ?>
      <tbody x-data="{open:false}" class="border-b border-slate-100">
        <tr class="hover:bg-indigo-50/40 transition-colors">
          <td class="px-2 py-2 text-center">
            <button type="button" @click="open=!open" class="w-6 h-6 rounded-md border border-slate-200 inline-flex items-center justify-center text-slate-500 hover:bg-slate-100"
                    :title="open ? 'Ocultar roadmap' : 'Ver roadmap'">
              <span x-show="!open">▸</span><span x-show="open" x-cloak>▾</span>
            </button>
          </td>
          <td class="px-3 py-2">
            <a href="router.php?view=proyectos_detalle&id=<?= $pid ?>" hx-get="router.php?view=proyectos_detalle&id=<?= $pid ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="font-semibold text-primary hover:text-indigo-600"><?= s($r['nombre']) ?></a>
          </td>
          <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s($r['cliente_nombre'] ?: pj_client_name((int)$r['client_id'])) ?></td>
          <td class="px-3 py-2">
            <span class="inline-flex items-center gap-1.5 whitespace-nowrap"><?= pj_avatar((int)$r['responsable_user_id']) ?>
              <span class="text-[12px] text-secondary"><?= s(pj_users_options()[(int)$r['responsable_user_id']] ?? '—') ?></span></span>
          </td>
          <td class="px-3 py-2"><?= pj_badge(pj_fases(), $r['fase']) ?></td>
          <td class="px-3 py-2"><?= pj_semaforo($r['salud']) ?></td>
          <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= pj_date_es($r['fecha_inicio']) ?></td>
          <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= pj_date_es($r['fecha_fin']) ?></td>
          <td class="px-3 py-2" style="min-width:120px"><?= pj_progress_bar($avance) ?></td>
          <td class="px-3 py-2 text-center">
            <span class="inline-flex items-center gap-1 text-[12px] text-secondary" title="Hitos del proyecto">◆ <?= (int)($nHitos[$pid] ?? 0) ?></span>
          </td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a href="router.php?view=proyectos_detalle&id=<?= $pid ?>" hx-get="router.php?view=proyectos_detalle&id=<?= $pid ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="inline-flex items-center justify-center w-7 h-7 rounded-md text-slate-500 hover:bg-indigo-50 hover:text-indigo-600" title="Ver detalle">
              <i data-lucide="eye" class="w-3.5 h-3.5"></i></a>
            <a href="router.php?view=proyectos_cronograma&pid=<?= $pid ?>" hx-get="router.php?view=proyectos_cronograma&pid=<?= $pid ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="inline-flex items-center justify-center w-7 h-7 rounded-md text-slate-500 hover:bg-indigo-50 hover:text-indigo-600" title="Cronograma">
              <i data-lucide="calendar-range" class="w-3.5 h-3.5"></i></a>
            <form id="pj-del-<?= $pid ?>" method="POST" action="router.php?view=proyectos_roadmap&action=proyecto_delete"
                  hx-post="router.php?view=proyectos_roadmap&action=proyecto_delete" hx-target="#main-content" hx-swap="innerHTML" class="hidden">
              <input type="hidden" name="id" value="<?= $pid ?>">
            </form>
            <button type="button"
                    onclick="pjConfirm('Se eliminará el proyecto «<?= s(addslashes($r['nombre'])) ?>» con todas sus iniciativas, tareas, hitos, riesgos, revisiones, horas y notas. Esta acción no se puede deshacer.', function(){ document.getElementById('pj-del-<?= $pid ?>').requestSubmit(); }, {title:'Eliminar proyecto', okLabel:'Sí, eliminar'})"
                    class="inline-flex items-center justify-center w-7 h-7 rounded-md text-slate-500 hover:bg-red-50 hover:text-red-600" title="Eliminar">
              <i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <tr x-show="open" x-cloak>
          <td colspan="11" class="px-4 pb-4 pt-1 bg-slate-50/60">
            <?php if (!$ganttOk): ?>
              <p class="text-[12px] text-secondary py-3"><i data-lucide="calendar-off" class="w-3.5 h-3.5 inline mr-1"></i>El proyecto no tiene fechas de inicio/fin definidas: no se puede dibujar el roadmap.</p>
            <?php else: ?>
            <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
              <div style="min-width:640px">
                <!-- Cabecera de meses -->
                <div class="flex border-b border-slate-200 bg-slate-50">
                  <?php foreach ($meses as $m): ?>
                    <div class="text-[10px] font-semibold uppercase tracking-wide text-slate-400 px-1 py-1 border-r border-slate-100 whitespace-nowrap overflow-hidden"
                         style="width:<?= $fmtPct($m['w']) ?>%"><?= s($m['label']) ?></div>
                  <?php endforeach; ?>
                </div>
                <!-- Barras por iniciativa -->
                <?php if (!$inis): ?>
                  <p class="text-[12px] text-secondary px-3 py-3">Sin iniciativas todavía. Créalas desde el detalle del proyecto.</p>
                <?php endif; ?>
                <?php foreach ($inis as $i):
                    $iIni = (string)($i['fecha_inicio'] ?: $pIni);
                    $iFin = (string)($i['fecha_fin'] ?: $pFin);
                    if (!strtotime($iIni) || !strtotime($iFin) || $iFin < $iIni) { $iIni = $pIni; $iFin = $pFin; }
                    $left  = (strtotime($iIni) - $tsIni) / 86400 / $totalDias * 100;
                    $width = ((strtotime($iFin) - strtotime($iIni)) / 86400 + 1) / $totalDias * 100;
                    $col   = pj_colores_iniciativa()[$i['color']] ?? pj_colores_iniciativa()['indigo'];
                    $cronoUrl = 'router.php?view=proyectos_cronograma&pid=' . $pid . '&ini=' . (int)$i['id'];
                ?>
                <div class="relative h-8 border-b border-slate-100">
                  <a href="<?= s($cronoUrl) ?>" hx-get="<?= s($cronoUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                     class="absolute top-1 h-6 rounded-md <?= s($col['bg']) ?> hover:opacity-90 transition-opacity flex items-center gap-1 px-1.5 overflow-hidden"
                     style="left:<?= $fmtPct($left) ?>%;width:<?= $fmtPct(max($width, 2)) ?>%;min-width:26px"
                     title="<?= s($i['nombre']) ?> · <?= pj_date_es($iIni) ?> – <?= pj_date_es($iFin) ?> · Abrir en cronograma">
                    <?= pj_avatar((int)$i['responsable_user_id'], 'w-4 h-4') ?>
                    <span class="text-white text-[10.5px] font-semibold whitespace-nowrap overflow-hidden text-ellipsis"><?= s($i['nombre']) ?></span>
                  </a>
                </div>
                <?php endforeach; ?>
                <!-- Hitos: rombos ◆ posicionados por fecha -->
                <div class="relative h-7">
                  <?php foreach ($hitos as $h):
                      if (empty($h['fecha_objetivo']) || !strtotime($h['fecha_objetivo'])) continue;
                      $hl = ((strtotime($h['fecha_objetivo']) - $tsIni) / 86400 + 0.5) / $totalDias * 100;
                      $hEstado = pj_estados_hito()[$h['estado']] ?? null;
                      $hCol = match ($h['estado'] ?? '') { 'aprobado' => 'text-emerald-600', 'entregado' => 'text-indigo-600', 'en_curso' => 'text-blue-600', default => 'text-amber-500' };
                      $hUrl = 'router.php?view=proyectos_detalle&id=' . $pid . '&tab=entregas';
                  ?>
                  <a href="<?= s($hUrl) ?>" hx-get="<?= s($hUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                     class="absolute top-0.5 text-[15px] leading-none <?= $hCol ?> hover:scale-125 transition-transform"
                     style="left:<?= $fmtPct($hl) ?>%;transform:translateX(-50%)"
                     title="◆ <?= s($h['nombre']) ?> · <?= pj_date_es($h['fecha_objetivo']) ?> · <?= s($hEstado['label'] ?? $h['estado']) ?>">◆</a>
                  <?php endforeach; ?>
                  <?php if (!$hitos): ?><span class="text-[11px] text-slate-300 px-3">Sin hitos</span><?php endif; ?>
                </div>
              </div>
            </div>
            <p class="text-[10.5px] text-slate-400 mt-1.5">Barras = iniciativas (clic para abrir el cronograma filtrado) · ◆ = hitos (clic para ver entregas). El detalle fino de tareas vive en el cronograma.</p>
            <?php endif; ?>
          </td>
        </tr>
      </tbody>
      <?php endforeach; ?>
    </table></div>
    <?= pj_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#pj-roadmap-region', 'proyectos') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }

// ── Modal "Crear desde plantilla" (dropdown Alpine con las pj_plantillas) ────
$plantillas = $pdo->query('SELECT id, nombre, tipo FROM pj_plantillas ORDER BY tipo, nombre')->fetchAll(PDO::FETCH_ASSOC);
$tplBtn = '<div x-data="{open:false}" class="relative">
  <button type="button" @click="open=!open" @click.outside="open=false"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50">
    <i data-lucide="layout-template" class="w-3.5 h-3.5"></i>Crear desde plantilla <i data-lucide="chevron-down" class="w-3 h-3"></i></button>
  <div x-show="open" x-cloak x-transition class="absolute right-0 mt-1 w-72 bg-white rounded-xl border border-slate-200 shadow-xl z-50 p-2">
    <p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 px-2 py-1">Elige una plantilla</p>';
if (!$plantillas) {
    $tplBtn .= '<p class="text-[12px] text-secondary px-2 py-2">No hay plantillas todavía. Créalas en la sección Plantillas.</p>';
}
foreach ($plantillas as $t) {
    $u = 'router.php?view=proyectos_form&plantilla=' . (int)$t['id'];
    $tplBtn .= '<a href="' . s($u) . '" hx-get="' . s($u) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
        class="flex items-center justify-between gap-2 px-2 py-1.5 rounded-lg hover:bg-indigo-50 text-[12.5px] text-primary">
        <span class="font-medium">' . s($t['nombre']) . '</span>' . pj_badge(pj_tipos_plantilla(), $t['tipo']) . '</a>';
}
$tplBtn .= '<div class="border-t border-slate-100 mt-1 pt-1">
    <a href="router.php?view=proyectos_plantillas" hx-get="router.php?view=proyectos_plantillas" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="block px-2 py-1.5 text-[11.5px] text-secondary hover:text-indigo-600">Gestionar plantillas →</a></div></div></div>';

$exportExtra = array_filter([
    'q' => $q, 'cliente' => $fCliente ?: '', 'salud' => $fSalud, 'resp' => $fResp ?: '', 'fase' => $fFase,
], fn($v) => $v !== '' && $v !== null);
?>
<div data-module-root="proyectos" x-data>
  <?= pj_flash_toast($flash) ?><?= pj_saved_toast() ?>
  <?= pj_page_header('map', 'Roadmap de proyectos', 'Visión de alto nivel: iniciativas, hitos y salud de cada proyecto de cliente',
        '<span id="pj-guide-nuevo">' . pj_btn('router.php?view=proyectos_form', 'plus', 'Nuevo proyecto') . '</span>'
        . '<span id="pj-guide-plantilla">' . $tplBtn . '</span>'
        . '<span id="pj-guide-export">' . pj_export_menu('router.php?view=proyectos_roadmap&action=roadmap_export', $exportExtra) . '</span>'
        . pj_guide_button('roadmap')) ?>

  <!-- Form de filtros FUERA de la región: la búsqueda en vivo no pierde el foco -->
  <form id="pj-guide-filtros" hx-get="router.php?view=proyectos_roadmap" hx-target="#pj-roadmap-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="view" value="proyectos_roadmap">
    <input type="hidden" name="partial" value="table">
    <div class="relative">
      <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute" style="left:10px;top:50%;transform:translateY(-50%)"></i>
      <input name="q" value="<?= s($q) ?>" placeholder="Buscar proyecto, cliente u objetivo…" autocomplete="off"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> pr-3"
             style="padding-left:30px;min-width:250px">
    </div>
    <select name="cliente" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[13px] bg-white">
      <option value="">Todos los clientes</option>
      <?php foreach ($clientesFiltro as $cid => $cn): ?>
        <option value="<?= $cid ?>" <?= $fCliente === $cid ? 'selected' : '' ?>><?= s($cn) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="salud" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[13px] bg-white">
      <option value="">Cualquier salud</option>
      <?php foreach (pj_saludes() as $k => $v): ?>
        <option value="<?= $k ?>" <?= $fSalud === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="resp" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[13px] bg-white">
      <option value="">Cualquier responsable</option>
      <?php foreach (pj_users_options() as $uid => $un): ?>
        <option value="<?= $uid ?>" <?= $fResp === $uid ? 'selected' : '' ?>><?= s($un) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="fase" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[13px] bg-white">
      <option value="">Todas las fases</option>
      <?php foreach (pj_fases() as $k => $v): ?>
        <option value="<?= $k ?>" <?= $fFase === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option>
      <?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>
</div>
<script data-fragment-script="pj-guide-steps-roadmap">
window.pjGuideSteps = window.pjGuideSteps || {};
window.pjGuideSteps.roadmap = [
  { sel: null, title: 'Roadmap de proyectos', text: 'Visión de alto nivel de todos los proyectos: fase, salud, avance y fechas. Cada fila se puede desplegar para ver su mini-cronograma (roadmap) de iniciativas e hitos, sin entrar en el detalle fino de tareas.' },
  { sel: '#pj-guide-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Proyectos activos, en curso, en riesgo (salud «rojo») y cerrados. Haz clic en cualquiera para filtrar el listado automáticamente por ese criterio.' },
  { sel: '#pj-guide-filtros', title: 'Buscador y filtros', text: 'Busca por nombre de proyecto, cliente u objetivo, y combina con cliente, salud (verde/ámbar/rojo), responsable y fase. Los resultados se actualizan solos, sin recargar la página.' },
  { sel: '#pj-guide-tabla', title: 'Listado de proyectos', text: 'Cada columna es ordenable haciendo clic en su cabecera. La flecha ▸ de la izquierda despliega el mini-roadmap: una barra de color por iniciativa (con el avatar de su responsable) y un rombo ◆ por cada hito, posicionados en una línea de tiempo por meses. Haz clic en una barra para abrir esa iniciativa en el cronograma detallado, o en un rombo para ver sus entregas.' },
  { sel: '#pj-guide-tabla tbody:first-child td:first-child button', title: 'Desplegar el roadmap de una fila', text: 'Este botón (▸/▾) muestra u oculta el mini-cronograma del proyecto de esa fila, sin salir del listado.' },
  { sel: '#pj-guide-nuevo', title: 'Nuevo proyecto', text: 'Da de alta un proyecto en blanco, con su cliente, fechas, responsable y objetivo.' },
  { sel: '#pj-guide-plantilla', title: 'Crear desde plantilla', text: 'Arranca un proyecto nuevo copiando la estructura (iniciativas, tareas, hitos) de una plantilla ya definida en la sección Plantillas, para no montar cada proyecto similar desde cero.' },
  { sel: '#pj-guide-export', title: 'Exportar', text: 'Descarga el listado de proyectos, con los filtros que tengas aplicados, en Excel o PDF.' }
];
</script>
<?= pj_guide_engine_js() ?>
<?= pj_shared_js() ?>
