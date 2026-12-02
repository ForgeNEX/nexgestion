<?php
/**
 * PROYECTOS · views/cronograma.php (proyectos_cronograma) — SECCIÓN 2.
 *
 * Cronograma detallado de UN proyecto (?pid=X obligatorio; sin pid, selector).
 * Cuatro modos sin recarga sobre el partial #pj-cron-region (?modo=gantt|kanban|
 * lista|cal & partial=1): Gantt semanal agrupado iniciativa→lista→tarea→subtarea
 * con camino crítico, dependencias, baseline y hitos; Kanban drag&drop nativo;
 * Lista con orden/paginación/bulk; Calendario mensual. Filtros comunes (form
 * FUERA de la región), modal Alpine único crear/editar tarea (tarea_save),
 * baseline (baseline_save), sugerencia IA (ia_replan) y export (cron_export).
 */

require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/plan.php';
require_once __DIR__ . '/../includes/export.php';

pj_require('ver');
$flash = $module_action_result ?? null;

$pid      = (int)($_GET['pid'] ?? 0);
$proyecto = $pid > 0 ? pj_fetch('pj_proyectos', $pid) : null;

// ═══════════════════════════════════════════════════════════════════════════
// SIN pid → selector de proyecto elegante
// ═══════════════════════════════════════════════════════════════════════════
if (!$proyecto): ?>
<div data-module-root="proyectos" x-data>
  <?= pj_flash_toast($flash) ?><?= pj_saved_toast() ?>
  <?= pj_page_header('gantt-chart', 'Cronograma', 'Elige el proyecto cuyo plan de trabajo quieres abrir.',
        pj_btn('router.php?view=proyectos_roadmap', 'map', 'Hoja de ruta', 'secondary')) ?>
  <?php
  $proys = [];
  try {
      $proys = $GLOBALS['pdo']->query('SELECT * FROM pj_proyectos WHERE archivado = 0 ORDER BY fase, nombre')->fetchAll(PDO::FETCH_ASSOC);
  } catch (Throwable $e) {}
  if (!$proys): ?>
    <div class="bg-surface rounded-xl border border-slate-200 p-10 text-center text-secondary text-sm">
      <i data-lucide="folder-open" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
      No hay proyectos todavía. Crea el primero desde la hoja de ruta.
    </div>
  <?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
      <?php foreach ($proys as $p):
        $url = 'router.php?view=proyectos_cronograma&pid=' . (int)$p['id']; ?>
      <a href="<?= s($url) ?>" hx-get="<?= s($url) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="bg-surface rounded-xl border border-slate-200 p-4 hover:border-indigo-300 hover:shadow-xs transition-all block">
        <div class="flex items-start justify-between gap-2 mb-1">
          <p class="text-[13.5px] font-bold text-primary leading-snug"><?= s($p['nombre']) ?></p>
          <?= pj_semaforo($p['salud'] ?? null) ?>
        </div>
        <p class="text-[12px] text-secondary mb-2"><?= s($p['cliente_nombre'] ?: pj_client_name((int)($p['client_id'] ?? 0))) ?></p>
        <div class="flex items-center gap-2 mb-2"><?= pj_badge(pj_fases(), $p['fase']) ?>
          <span class="text-[11px] text-secondary"><?= s(pj_date_es($p['fecha_inicio'])) ?> → <?= s(pj_date_es($p['fecha_fin'])) ?></span></div>
        <?= pj_progress_bar(pj_avance_proyecto($GLOBALS['pdo'], (int)$p['id'])) ?>
      </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?= pj_shared_js() ?>
<?php return; endif;

// ═══════════════════════════════════════════════════════════════════════════
// CON pid → datos comunes de la vista
// ═══════════════════════════════════════════════════════════════════════════
$pdo   = $GLOBALS['pdo'];
$hoy   = date('Y-m-d');
$modos = ['gantt' => ['gantt-chart', 'Gantt'], 'kanban' => ['kanban-square', 'Kanban'], 'lista' => ['list', 'Lista'], 'cal' => ['calendar-days', 'Calendario']];
$modo  = (string)($_POST['modo'] ?? $_GET['modo'] ?? 'gantt');
if (!isset($modos[$modo])) { $modo = 'gantt'; }
$partial = ($_GET['partial'] ?? '') === '1';

$users      = pj_users_options();
$estadosT   = pj_estados_tarea();
$prioridades = pj_prioridades();
$estadoHex  = ['por_hacer' => '#94a3b8', 'en_curso' => '#6366f1', 'en_revision' => '#f59e0b', 'hecho' => '#10b981'];

// ── Filtros comunes (aplican a los 4 modos) ─────────────────────────────────
$fResp  = (int)($_GET['resp'] ?? 0);
$fEst   = isset($estadosT[(string)($_GET['est'] ?? '')]) ? (string)$_GET['est'] : '';
$fPri   = isset($prioridades[(string)($_GET['pri'] ?? '')]) ? (string)$_GET['pri'] : '';
$fIni   = (int)($_GET['ini'] ?? 0);
$fDesde = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['desde'] ?? '')) ? (string)$_GET['desde'] : '';
$fHasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['hasta'] ?? '')) ? (string)$_GET['hasta'] : '';
$fQ     = trim((string)($_GET['q'] ?? ''));
$hayFiltros = $fResp || $fEst !== '' || $fPri !== '' || $fIni || $fDesde !== '' || $fHasta !== '' || $fQ !== '';

$coincide = function (array $t) use ($fResp, $fEst, $fPri, $fIni, $fDesde, $fHasta, $fQ): bool {
    if ($fResp && (int)($t['asignado_user_id'] ?? 0) !== $fResp) return false;
    if ($fEst !== '' && $t['estado'] !== $fEst) return false;
    if ($fPri !== '' && $t['prioridad'] !== $fPri) return false;
    if ($fIni && (int)($t['iniciativa_id'] ?? 0) !== $fIni) return false;
    if ($fDesde !== '' && (empty($t['fecha_limite']) || $t['fecha_limite'] < $fDesde)) return false;
    if ($fHasta !== '' && (empty($t['fecha_limite']) || $t['fecha_limite'] > $fHasta)) return false;
    if ($fQ !== '' && stripos((string)$t['titulo'] . ' ' . (string)($t['descripcion'] ?? ''), $fQ) === false) return false;
    return true;
};

// ── Datos del proyecto ──────────────────────────────────────────────────────
$iniciativas = $listas = $todas = $subsPorPadre = $depsDe = $depTitulos = [];
try {
    $st = $pdo->prepare('SELECT * FROM pj_iniciativas WHERE proyecto_id = ? ORDER BY orden, id');
    $st->execute([$pid]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $iniciativas[(int)$r['id']] = $r; }
    $st = $pdo->prepare('SELECT * FROM pj_listas WHERE proyecto_id = ? ORDER BY orden, id');
    $st->execute([$pid]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $listas[(int)$r['id']] = $r; }
    $st = $pdo->prepare('SELECT * FROM pj_tareas WHERE proyecto_id = ? ORDER BY orden, id');
    $st->execute([$pid]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $todas[(int)$r['id']] = $r;
        if (!empty($r['parent_id'])) { $subsPorPadre[(int)$r['parent_id']][] = (int)$r['id']; }
    }
    $st = $pdo->prepare('SELECT tarea_id, depende_de_id FROM pj_dependencias WHERE proyecto_id = ?');
    $st->execute([$pid]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) { $depsDe[(int)$d['tarea_id']][] = (int)$d['depende_de_id']; }
} catch (Throwable $e) {}
foreach ($depsDe as $tid => $lst) {
    $depTitulos[$tid] = implode(', ', array_map(fn($i) => (string)($todas[$i]['titulo'] ?? ('#' . $i)), $lst));
}

$critico  = array_flip(pj_camino_critico($pdo, $pid));
$avance   = pj_avance_proyecto($pdo, $pid);
$desv     = pj_desviacion_baseline($pdo, $pid);

$hitos = $revisiones = [];
try {
    $st = $pdo->prepare('SELECT * FROM pj_hitos WHERE proyecto_id = ? ORDER BY fecha_objetivo, id');
    $st->execute([$pid]);
    $hitos = $st->fetchAll(PDO::FETCH_ASSOC);
    $st = $pdo->prepare('SELECT * FROM pj_revisiones WHERE proyecto_id = ? ORDER BY fecha, id');
    $st->execute([$pid]);
    $revisiones = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Baseline activa → mapa id tarea => fechas del snapshot
$baselineMap = []; $baselineNombre = '';
if (!empty($proyecto['baseline_id'])) {
    $bl = pj_fetch('pj_baselines', (int)$proyecto['baseline_id']);
    if ($bl) {
        $baselineNombre = (string)$bl['nombre'];
        $snap = json_decode((string)$bl['snapshot'], true);
        foreach (($snap['tareas'] ?? []) as $tp) {
            $baselineMap[(int)($tp['id'] ?? 0)] = ['fi' => $tp['fecha_inicio'] ?? null, 'fl' => $tp['fecha_limite'] ?? null];
        }
    }
}

// Visibilidad con jerarquía: una raíz se muestra si ella o una subtarea coincide
$visible = [];
foreach ($todas as $tid => $t) {
    if (!empty($t['parent_id'])) { continue; }
    $subsVis = [];
    foreach ($subsPorPadre[$tid] ?? [] as $sid) {
        if ($coincide($todas[$sid])) { $subsVis[] = $sid; }
    }
    if ($coincide($t) || $subsVis) { $visible[$tid] = $subsVis; }
}

// JSON de una tarea para el modal (atributo data-task)
$taskJson = function (array $t) use ($depsDe, $subsPorPadre): string {
    $segs = json_decode((string)($t['seguidores'] ?? ''), true);
    return json_encode([
        'id' => (int)$t['id'], 'titulo' => (string)$t['titulo'], 'descripcion' => (string)($t['descripcion'] ?? ''),
        'asignado_user_id' => (string)($t['asignado_user_id'] ?? ''), 'seguidores' => is_array($segs) ? $segs : [],
        'estado' => (string)$t['estado'], 'prioridad' => (string)$t['prioridad'],
        'fecha_inicio' => (string)($t['fecha_inicio'] ?? ''), 'fecha_limite' => (string)($t['fecha_limite'] ?? ''),
        'horas_estimadas' => $t['horas_estimadas'] !== null ? (string)$t['horas_estimadas'] : '',
        'avance' => (int)$t['avance'], 'avance_auto' => (int)$t['avance_auto'],
        'lista_id' => (string)($t['lista_id'] ?? ''), 'iniciativa_id' => (string)($t['iniciativa_id'] ?? ''),
        'parent_id' => (string)($t['parent_id'] ?? ''),
        'deps' => array_map('strval', $depsDe[(int)$t['id']] ?? []),
        'subs' => count($subsPorPadre[(int)$t['id']] ?? []),
    ], JSON_UNESCAPED_UNICODE);
};

$urlFn = fn(array $over = [], array $remove = []) => pj_qs(array_merge(['partial' => '1', 'modo' => $modo], $over, array_fill_keys($remove, null)));
$regionUrl = $urlFn();

// Popover de reasignación (avatar clicable) — compartido kanban/lista
$avatarPopover = function (array $t) use ($users): string {
    $h = '<span x-data="{op:false}" class="relative inline-flex">';
    $h .= '<button type="button" @click.stop="op=!op" @click.outside="op=false" title="Reasignar tarea" class="rounded-full hover:ring-2 hover:ring-indigo-300 transition-shadow">'
        . pj_avatar((int)($t['asignado_user_id'] ?? 0), 'w-6 h-6') . '</button>';
    $h .= '<div x-show="op" x-cloak @click.stop class="absolute z-40 bg-white rounded-xl border border-slate-200 shadow-xl p-2" style="top:110%;right:0;min-width:180px">';
    $h .= '<p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 mb-1 px-1">Reasignar a</p>';
    $h .= '<select onchange="pjCronAsignar(' . (int)$t['id'] . ', this.value)" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-[12px]">';
    $h .= '<option value="">Elegir persona…</option>';
    foreach ($users as $uid => $un) {
        $sel = (int)($t['asignado_user_id'] ?? 0) === $uid ? ' selected' : '';
        $h .= '<option value="' . $uid . '"' . $sel . '>' . s($un) . '</option>';
    }
    $h .= '</select></div></span>';
    return $h;
};

// ═══════════════════════════════════════════════════════════════════════════
// REGIÓN #pj-cron-region según modo
// ═══════════════════════════════════════════════════════════════════════════
ob_start();
?>
<div id="pj-cron-region" data-url="<?= s($regionUrl) ?>" data-modo="<?= s($modo) ?>" data-pid="<?= (int)$pid ?>">
<?php
// ─────────────────────────────────────────────────────────────── GANTT ─────
if ($modo === 'gantt'):
    // Rango temporal: min/max de tareas visibles + hitos + fechas del proyecto
    $fechas = array_filter([$proyecto['fecha_inicio'] ?? null, $proyecto['fecha_fin'] ?? null]);
    foreach ($visible as $tid => $subsVis) {
        foreach (array_merge([$tid], $subsVis) as $xid) {
            $t = $todas[$xid];
            if (!empty($t['fecha_inicio'])) $fechas[] = $t['fecha_inicio'];
            if (!empty($t['fecha_limite'])) $fechas[] = $t['fecha_limite'];
        }
    }
    foreach ($hitos as $h) { if (!empty($h['fecha_objetivo'])) $fechas[] = $h['fecha_objetivo']; }
    foreach ($baselineMap as $b) { foreach (['fi', 'fl'] as $k) { if (!empty($b[$k])) $fechas[] = $b[$k]; } }
    if (!$fechas) { $fechas = [$hoy, date('Y-m-d', strtotime($hoy . ' +28 days'))]; }
    $minF = min($fechas); $maxF = max($fechas);
    $rIni = date('Y-m-d', strtotime('monday this week', strtotime($minF)));
    $rFin = date('Y-m-d', strtotime('sunday this week', strtotime($maxF)));
    $totalDias = max(7, pj_plan_dias($rIni, $rFin) + 1);
    $semanas   = (int)ceil($totalDias / 7);
    $anchoPx   = max(720, $semanas * 72);
    $pctSemana = 100 / $semanas;

    // Posición de una barra en % [left, width] (o null sin fechas)
    $pos = function (?string $fi, ?string $fl) use ($rIni, $totalDias): ?array {
        if (empty($fi) && empty($fl)) return null;
        $fi = $fi ?: $fl; $fl = $fl ?: $fi;
        if ($fl < $fi) { [$fi, $fl] = [$fl, $fi]; }
        $l = max(0, pj_plan_dias($rIni, $fi)) / $totalDias * 100;
        $w = max(0.6, (pj_plan_dias($fi, $fl) + 1) / $totalDias * 100);
        if ($l > 99) { $l = 99; }
        if ($l + $w > 100) { $w = 100 - $l; }
        return [round($l, 3), round($w, 3)];
    };
    $hoyPct = ($hoy >= $rIni && $hoy <= $rFin) ? round((pj_plan_dias($rIni, $hoy) + 0.5) / $totalDias * 100, 3) : null;
    $gridBg = 'background-image:linear-gradient(to right,#eef1f6 1px,transparent 1px);background-size:' . round($pctSemana, 4) . '% 100%;';
    $hoyLinea = $hoyPct !== null ? '<span style="position:absolute;top:0;bottom:0;left:' . $hoyPct . '%;width:2px;background:#ef4444;opacity:.45;z-index:1"></span>' : '';

    // Fila Gantt de una tarea
    $filaGantt = function (array $t, bool $esSub) use ($pos, $estadoHex, $critico, $depsDe, $depTitulos, $baselineMap, $taskJson, $estadosT, $gridBg, $hoyLinea) {
        $tid = (int)$t['id'];
        $enCritico = isset($critico[$tid]);
        $tieneDeps = !empty($depsDe[$tid]);
        $p = $pos($t['fecha_inicio'] ?? null, $t['fecha_limite'] ?? null);
        $bl = $baselineMap[$tid] ?? null;
        $pBl = $bl ? $pos($bl['fi'], $bl['fl']) : null;
        $tip = ($estadosT[$t['estado']]['label'] ?? $t['estado']) . ' · ' . pj_date_es($t['fecha_inicio'] ?? null) . ' → ' . pj_date_es($t['fecha_limite'] ?? null)
             . ' · ' . (int)$t['avance'] . '%' . ($tieneDeps ? ' · Espera a: ' . $depTitulos[$tid] : '') . ($enCritico ? ' · CAMINO CRÍTICO' : '');
        $h  = '<div class="flex items-stretch border-b border-slate-100 hover:bg-indigo-50/30">';
        $h .= '<div class="shrink-0 flex items-center gap-1.5 px-2 py-1 border-r border-slate-200 bg-white/80" style="width:280px' . ($esSub ? ';padding-left:34px' : ';padding-left:14px') . '">';
        if ($tieneDeps) { $h .= '<i data-lucide="lock" class="w-3 h-3 text-slate-400 shrink-0" title="Espera a: ' . s($depTitulos[$tid]) . '"></i>'; }
        $h .= '<button type="button" data-pj-task-open data-task="' . s($taskJson($t)) . '" class="text-left text-[12px] ' . ($esSub ? 'text-slate-500' : 'font-medium text-slate-700') . ' hover:text-indigo-700 truncate" title="' . s($t['titulo']) . ' — clic para editar">' . s($t['titulo']) . '</button>';
        $h .= '</div>';
        $h .= '<div class="flex-1 relative" style="height:' . ($pBl ? 34 : 28) . 'px;' . $gridBg . '">' . $hoyLinea;
        if ($p !== null) {
            $estilo = 'position:absolute;top:5px;height:18px;left:' . $p[0] . '%;width:' . $p[1] . '%;background:' . ($estadoHex[$t['estado']] ?? '#94a3b8') . ';border-radius:5px;z-index:2;'
                    . ($enCritico ? 'border:2px solid #ef4444;box-shadow:0 0 6px rgba(239,68,68,.55);' : '');
            $h .= '<button type="button" data-pj-task-open data-task="' . s($taskJson($t)) . '" title="' . s($tip) . '" style="' . $estilo . '" class="group text-left">';
            $h .= '<span style="position:absolute;inset:0;width:' . (int)$t['avance'] . '%;background:rgba(0,0,0,.28);border-radius:4px 0 0 4px"></span>';
            $h .= '<span style="position:absolute;top:0;bottom:0;left:6px;display:inline-flex;align-items:center;gap:4px;color:#fff;font-size:10px;font-weight:700;white-space:nowrap;overflow:hidden;max-width:92%">'
                . ($tieneDeps ? '<i data-lucide="lock" style="width:10px;height:10px"></i>' : '') . (int)$t['avance'] . '%</span>';
            $h .= '</button>';
            $h .= '<span style="position:absolute;top:3px;left:calc(' . min(97.5, $p[0] + $p[1]) . '% + 4px);z-index:2">' . pj_avatar((int)($t['asignado_user_id'] ?? 0), 'w-5 h-5') . '</span>';
        } else {
            $h .= '<span class="absolute top-1.5 left-2 text-[10.5px] text-slate-400 italic">sin fechas</span>';
        }
        if ($pBl !== null) {
            $h .= '<span title="Baseline: ' . s(pj_date_es($bl['fi']) . ' → ' . pj_date_es($bl['fl'])) . '" style="position:absolute;top:26px;height:4px;left:' . $pBl[0] . '%;width:' . $pBl[1] . '%;background:#94a3b8;opacity:.75;border-radius:2px;z-index:2"></span>';
        }
        $h .= '</div></div>';
        return $h;
    };

    // Agrupación iniciativa → lista → tareas visibles
    $grupos = []; // iniId => [listaId => [tareaIds]]
    foreach ($visible as $tid => $subsVis) {
        $t = $todas[$tid];
        $grupos[(int)($t['iniciativa_id'] ?? 0)][(int)($t['lista_id'] ?? 0)][] = $tid;
    }
    $ordenInis = array_merge(array_keys($iniciativas), [0]);
?>
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <div style="min-width:<?= (int)(280 + $anchoPx) ?>px">
        <!-- Cabecera de semanas -->
        <div class="flex items-stretch border-b-2 border-slate-200 bg-slate-50">
          <div class="shrink-0 px-3 py-1.5 border-r border-slate-200 text-[10.5px] font-semibold uppercase tracking-wide text-secondary" style="width:280px">
            Semanas del <?= s(pj_date_es($rIni)) ?> al <?= s(pj_date_es($rFin)) ?>
          </div>
          <div class="flex-1 flex">
            <?php for ($w = 0; $w < $semanas; $w++): ?>
            <div class="text-[10px] text-secondary font-semibold py-1.5 text-center border-r border-slate-100" style="width:<?= round($pctSemana, 4) ?>%">
              <?= s(date('d/m', strtotime($rIni . ' +' . ($w * 7) . ' days'))) ?>
            </div>
            <?php endfor; ?>
          </div>
        </div>
        <!-- Fila de hitos ◆ -->
        <?php if ($hitos): ?>
        <div class="flex items-stretch border-b border-slate-200 bg-violet-50/40">
          <div class="shrink-0 flex items-center gap-1.5 px-3 py-1 border-r border-slate-200 text-[11px] font-semibold text-violet-700" style="width:280px">
            <i data-lucide="flag" class="w-3 h-3"></i> Hitos del proyecto
          </div>
          <div class="flex-1 relative" style="height:26px;<?= s($gridBg) ?>"><?= $hoyLinea ?>
            <?php foreach ($hitos as $h):
              if (empty($h['fecha_objetivo'])) continue;
              $ph = $pos($h['fecha_objetivo'], $h['fecha_objetivo']);
              if ($ph === null) continue;
              $colH = ['pendiente' => '#f59e0b', 'en_curso' => '#3b82f6', 'entregado' => '#6366f1', 'aprobado' => '#10b981'][$h['estado']] ?? '#8b5cf6'; ?>
            <span title="<?= s($h['nombre'] . ' · ' . (pj_estados_hito()[$h['estado']]['label'] ?? $h['estado']) . ' · ' . pj_date_es($h['fecha_objetivo'])) ?>"
                  style="position:absolute;top:2px;left:<?= $ph[0] ?>%;transform:translateX(-50%);font-size:15px;line-height:22px;color:<?= s($colH) ?>;z-index:2;cursor:help">◆</span>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
        <?php if (!$visible): ?>
          <div class="px-4 py-10 text-center text-secondary text-sm">
            <i data-lucide="search-x" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>
            No hay tareas que coincidan con los filtros.
          </div>
        <?php endif; ?>
        <?php foreach ($ordenInis as $iid):
          if (!isset($grupos[$iid])) continue;
          $iniRow = $iniciativas[$iid] ?? null;
          $colIni = pj_colores_iniciativa()[$iniRow['color'] ?? 'slate'] ?? pj_colores_iniciativa()['slate']; ?>
        <div class="flex items-stretch border-b border-slate-200 bg-slate-50/80">
          <div class="shrink-0 flex items-center gap-2 px-3 py-1.5 border-r border-slate-200" style="width:280px">
            <span class="w-2.5 h-2.5 rounded-xs <?= s($colIni['bg']) ?> shrink-0"></span>
            <span class="text-[12px] font-bold <?= s($colIni['text']) ?> truncate"><?= s($iniRow['nombre'] ?? 'Sin iniciativa') ?></span>
          </div>
          <div class="flex-1 relative" style="<?= s($gridBg) ?>"><?= $hoyLinea ?></div>
        </div>
          <?php foreach ($grupos[$iid] as $lid => $tids):
            $listaRow = $listas[$lid] ?? null; ?>
          <div class="flex items-stretch border-b border-slate-100">
            <div class="shrink-0 flex items-center gap-1.5 px-3 py-1 border-r border-slate-200" style="width:280px;padding-left:24px">
              <i data-lucide="list" class="w-3 h-3 text-slate-400"></i>
              <span class="text-[11px] font-semibold text-slate-500 uppercase tracking-wide truncate"><?= s($listaRow['nombre'] ?? 'Sin lista') ?></span>
              <?php if ($listaRow): ?>
              <button type="button" data-pj-lista-del data-id="<?= (int)$lid ?>" data-nombre="<?= s($listaRow['nombre']) ?>"
                      title="Eliminar lista (las tareas se conservan)" class="p-0.5 rounded hover:bg-red-100 text-slate-300 hover:text-red-600 shrink-0">
                <i data-lucide="trash-2" class="w-3 h-3"></i></button>
              <?php endif; ?>
            </div>
            <div class="flex-1 relative" style="<?= s($gridBg) ?>"><?= $hoyLinea ?></div>
          </div>
            <?php foreach ($tids as $tid):
              echo $filaGantt($todas[$tid], false);
              foreach ($visible[$tid] as $sid) { echo $filaGantt($todas[$sid], true); }
            endforeach; ?>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="flex flex-wrap items-center gap-3 px-4 py-2 border-t border-slate-200 bg-slate-50/60 text-[10.5px] text-secondary">
      <?php foreach ($estadosT as $k => $v): ?>
        <span class="inline-flex items-center gap-1"><span class="w-3 h-2 rounded-xs inline-block" style="background:<?= s($estadoHex[$k]) ?>"></span><?= s($v['label']) ?></span>
      <?php endforeach; ?>
      <span class="inline-flex items-center gap-1"><span class="w-3 h-2 rounded-xs inline-block" style="border:2px solid #ef4444"></span>Camino crítico</span>
      <span class="inline-flex items-center gap-1"><i data-lucide="lock" class="w-3 h-3"></i>Con dependencias</span>
      <?php if ($baselineMap): ?><span class="inline-flex items-center gap-1"><span class="w-3 h-1 rounded-xs inline-block" style="background:#94a3b8"></span>Baseline «<?= s($baselineNombre) ?>»</span><?php endif; ?>
      <span class="inline-flex items-center gap-1"><span class="w-0.5 h-3 inline-block" style="background:#ef4444"></span>Hoy</span>
    </div>
  </div>
<?php
// ────────────────────────────────────────────────────────────── KANBAN ─────
elseif ($modo === 'kanban'):
    $cols = [];
    foreach ($estadosT as $k => $v) { $cols[$k] = []; }
    foreach ($visible as $tid => $subsVis) { $cols[$todas[$tid]['estado']][] = $tid; }
?>
  <div class="overflow-x-auto pb-2">
    <div style="display:grid;grid-template-columns:repeat(4,minmax(230px,1fr));gap:12px;min-width:940px">
      <?php foreach ($estadosT as $ek => $ev): ?>
      <div data-pj-col="<?= s($ek) ?>" class="bg-slate-50 rounded-xl border border-slate-200 flex flex-col" style="min-height:220px">
        <div class="flex items-center justify-between px-3 py-2 border-b border-slate-200">
          <span class="inline-flex items-center gap-1.5 text-[12px] font-bold text-slate-600">
            <span class="w-2 h-2 rounded-full inline-block" style="background:<?= s($estadoHex[$ek]) ?>"></span><?= s($ev['label']) ?>
          </span>
          <span data-pj-col-count class="text-[10.5px] font-bold text-slate-400 bg-white border border-slate-200 rounded-full px-2 py-0.5"><?= count($cols[$ek]) ?></span>
        </div>
        <div data-pj-col-cards class="flex-1 p-2 space-y-2">
          <?php foreach ($cols[$ek] as $tid):
            $t = $todas[$tid];
            $subs = $subsPorPadre[$tid] ?? [];
            $subsHechas = count(array_filter($subs, fn($sid) => $todas[$sid]['estado'] === 'hecho'));
            $iniRow = $iniciativas[(int)($t['iniciativa_id'] ?? 0)] ?? null;
            $colIni = pj_colores_iniciativa()[$iniRow['color'] ?? 'slate'] ?? pj_colores_iniciativa()['slate'];
            $vencida = !empty($t['fecha_limite']) && $t['fecha_limite'] < $hoy && $t['estado'] !== 'hecho'; ?>
          <div data-pj-card data-id="<?= $tid ?>" draggable="true"
               class="bg-white rounded-lg border border-slate-200 p-2.5 shadow-xs hover:border-indigo-300 cursor-grab active:cursor-grabbing">
            <div class="flex items-start justify-between gap-1.5">
              <button type="button" data-pj-task-open data-task="<?= s($taskJson($t)) ?>"
                      class="text-left text-[12.5px] font-semibold text-slate-700 hover:text-indigo-700 leading-snug"><?= s($t['titulo']) ?></button>
              <?php if (!empty($depsDe[$tid])): ?>
                <i data-lucide="lock" class="w-3 h-3 text-slate-400 shrink-0 mt-0.5" title="Espera a: <?= s($depTitulos[$tid]) ?>"></i>
              <?php endif; ?>
            </div>
            <?php if ($iniRow): ?>
            <span class="inline-flex items-center gap-1 mt-1.5 px-1.5 py-0.5 rounded border text-[10px] font-medium <?= s($colIni['soft'] . ' ' . $colIni['text']) ?>">
              <span class="w-1.5 h-1.5 rounded-full <?= s($colIni['bg']) ?>"></span><?= s($iniRow['nombre']) ?></span>
            <?php endif; ?>
            <div class="flex items-center justify-between gap-1.5 mt-2">
              <div class="flex items-center gap-1.5 flex-wrap">
                <?= pj_badge($prioridades, $t['prioridad']) ?>
                <?php if (!empty($t['fecha_limite'])): ?>
                <span class="text-[10.5px] font-semibold <?= $vencida ? 'text-red-600' : 'text-slate-500' ?>" title="Fecha límite">
                  <?= s(pj_date_es($t['fecha_limite'])) ?></span>
                <?php endif; ?>
                <?php if ($subs): ?>
                <span class="text-[10.5px] text-slate-500 inline-flex items-center gap-0.5" title="Subtareas completadas">
                  <i data-lucide="list-checks" class="w-3 h-3"></i><?= $subsHechas ?>/<?= count($subs) ?></span>
                <?php endif; ?>
              </div>
              <?= $avatarPopover($t) ?>
            </div>
          </div>
          <?php endforeach; ?>
          <?php if (!$cols[$ek]): ?><p class="text-[11px] text-slate-400 text-center py-4">Sin tareas</p><?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <p class="text-[10.5px] text-secondary mt-1"><i data-lucide="move" class="w-3 h-3 inline"></i> Arrastra una tarjeta a otra columna para cambiar su estado. El avatar reasigna; solo se muestran tareas principales (las subtareas cuentan en su tarjeta).</p>
<?php
// ─────────────────────────────────────────────────────────────── LISTA ─────
elseif ($modo === 'lista'):
    [$sortCol, $sortDir] = pj_sort('fecha', 'asc');
    $sorters = [
        'titulo'   => fn($a, $b) => strcasecmp($a['titulo'], $b['titulo']),
        'estado'   => fn($a, $b) => strcmp($a['estado'], $b['estado']),
        'prioridad'=> fn($a, $b) => array_search($a['prioridad'], array_keys($prioridades)) <=> array_search($b['prioridad'], array_keys($prioridades)),
        'fecha'    => fn($a, $b) => strcmp((string)$a['fecha_limite'], (string)$b['fecha_limite']),
        'asignado' => fn($a, $b) => strcasecmp($users[(int)($a['asignado_user_id'] ?? 0)] ?? '', $users[(int)($b['asignado_user_id'] ?? 0)] ?? ''),
    ];
    $rootIds = array_keys($visible);
    $rootRows = array_map(fn($i) => $todas[$i], $rootIds);
    usort($rootRows, $sorters[$sortCol] ?? $sorters['fecha']);
    if ($sortDir === 'desc') { $rootRows = array_reverse($rootRows); }
    $total = count($rootRows);
    $perPage = pj_per_page();
    [$page, $lastPage, $offset] = pj_paginate($total, $perPage);
    $rootRows = array_slice($rootRows, $offset, $perPage);

    $filaLista = function (array $t, bool $esSub) use ($estadosT, $prioridades, $users, $depsDe, $depTitulos, $taskJson, $avatarPopover, $hoy, $subsPorPadre, $todas) {
        $tid = (int)$t['id'];
        $vencida = !empty($t['fecha_limite']) && $t['fecha_limite'] < $hoy && $t['estado'] !== 'hecho';
        $subs = $subsPorPadre[$tid] ?? [];
        $h  = '<tr class="border-b border-slate-100 hover:bg-indigo-50/40 ' . ($esSub ? 'bg-slate-50/50' : '') . '">';
        $h .= '<td class="px-2 py-1.5 text-center"><input type="checkbox" value="' . $tid . '" class="pj-row-check rounded border-slate-300"></td>';
        $h .= '<td class="px-3 py-1.5"><div class="flex items-center gap-1.5" style="' . ($esSub ? 'padding-left:22px' : '') . '">';
        if ($esSub) { $h .= '<span class="text-slate-300">└</span>'; }
        if (!empty($depsDe[$tid])) { $h .= '<i data-lucide="lock" class="w-3 h-3 text-slate-400 shrink-0" title="Espera a: ' . s($depTitulos[$tid]) . '"></i>'; }
        $h .= '<button type="button" data-pj-task-open data-task="' . s($taskJson($t)) . '" class="text-left text-[12.5px] ' . ($esSub ? 'text-slate-500' : 'font-semibold text-slate-700') . ' hover:text-indigo-700">' . s($t['titulo']) . '</button>';
        if ($subs) { $h .= '<span class="text-[10px] text-slate-400">(' . count(array_filter($subs, fn($x) => $todas[$x]['estado'] === 'hecho')) . '/' . count($subs) . ')</span>'; }
        $h .= '</div></td>';
        $h .= '<td class="px-3 py-1.5"><select data-pj-estado-sel data-id="' . $tid . '" class="rounded-lg border border-slate-300 px-1.5 py-1 text-[11.5px] bg-white">';
        foreach ($estadosT as $ek => $ev) { $h .= '<option value="' . $ek . '"' . ($t['estado'] === $ek ? ' selected' : '') . '>' . s($ev['label']) . '</option>'; }
        $h .= '</select></td>';
        $h .= '<td class="px-3 py-1.5">' . pj_badge($prioridades, $t['prioridad']) . '</td>';
        $h .= '<td class="px-3 py-1.5 text-[12px] ' . ($vencida ? 'text-red-600 font-semibold' : 'text-slate-600') . '">' . s(pj_date_es($t['fecha_limite'] ?? null)) . ($vencida ? ' <span class="text-[10px]">(vencida)</span>' : '') . '</td>';
        $h .= '<td class="px-3 py-1.5">' . $avatarPopover($t) . '</td>';
        $autoBloq = $subs && (int)($t['avance_auto'] ?? 0) === 1;
        $h .= '<td class="px-3 py-1.5" style="min-width:110px">';
        if ($autoBloq) {
            $h .= '<span title="Avance automático (media de subtareas)">' . pj_progress_bar((int)$t['avance']) . '</span>';
        } else {
            $h .= '<button type="button" data-pj-avance data-id="' . $tid . '" data-avance="' . (int)$t['avance'] . '" title="Cambiar % de avance" class="block w-full text-left cursor-pointer">' . pj_progress_bar((int)$t['avance']) . '</button>';
        }
        $h .= '</td>';
        $h .= '<td class="px-2 py-1.5 text-right whitespace-nowrap">';
        $h .= '<button type="button" data-pj-task-open data-task="' . s($taskJson($t)) . '" title="Editar" class="p-1 rounded hover:bg-indigo-100 text-slate-500 hover:text-indigo-700"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>';
        if (!$esSub) { $h .= '<button type="button" data-pj-sub-add data-parent="' . $tid . '" title="Añadir subtarea" class="p-1 rounded hover:bg-indigo-100 text-slate-500 hover:text-indigo-700"><i data-lucide="plus" class="w-3.5 h-3.5"></i></button>'; }
        if ($t['estado'] !== 'hecho') { $h .= '<button type="button" data-pj-done data-id="' . $tid . '" title="Marcar como hecha" class="p-1 rounded hover:bg-emerald-100 text-slate-500 hover:text-emerald-700"><i data-lucide="check" class="w-3.5 h-3.5"></i></button>'; }
        $h .= '<button type="button" data-pj-del data-id="' . $tid . '" data-titulo="' . s($t['titulo']) . '" title="Eliminar" class="p-1 rounded hover:bg-red-100 text-slate-500 hover:text-red-600"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>';
        $h .= '</td></tr>';
        return $h;
    };
    // Chips de filtros activos (quitan el filtro y sincronizan el form de fuera)
    $chipsActivos = [];
    if ($fQ !== '')     { $chipsActivos[] = ['k' => 'q',     'label' => 'Búsqueda: «' . $fQ . '»']; }
    if ($fResp)         { $chipsActivos[] = ['k' => 'resp',  'label' => 'Responsable: ' . ($users[$fResp] ?? ('#' . $fResp))]; }
    if ($fEst !== '')   { $chipsActivos[] = ['k' => 'est',   'label' => 'Estado: ' . $estadosT[$fEst]['label']]; }
    if ($fPri !== '')   { $chipsActivos[] = ['k' => 'pri',   'label' => 'Prioridad: ' . $prioridades[$fPri]['label']]; }
    if ($fIni)          { $chipsActivos[] = ['k' => 'ini',   'label' => 'Iniciativa: ' . ($iniciativas[$fIni]['nombre'] ?? ('#' . $fIni))]; }
    if ($fDesde !== '') { $chipsActivos[] = ['k' => 'desde', 'label' => 'Desde ' . pj_date_es($fDesde)]; }
    if ($fHasta !== '') { $chipsActivos[] = ['k' => 'hasta', 'label' => 'Hasta ' . pj_date_es($fHasta)]; }
?>
  <?php if ($chipsActivos): ?>
  <div class="flex flex-wrap items-center gap-1.5 mb-2">
    <?php foreach ($chipsActivos as $c): ?>
    <span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'sm'), ENT_QUOTES) ?> pl-2.5 pr-1">
      <?= s($c['label']) ?>
      <a href="#" hx-get="<?= s($urlFn(['p' => 1], [$c['k']])) ?>" hx-target="#pj-cron-region" hx-swap="outerHTML"
         onclick="var f=document.getElementById('pj-cron-filtros');var el=f&&f.querySelector('[name=<?= s($c['k']) ?>]');if(el)el.value='';"
         class="w-4 h-4 flex items-center justify-center rounded-full hover:bg-indigo-100" title="Quitar filtro">✕</a>
    </span>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <div id="pj-bulk-bar" class="hidden flex items-center gap-3 mb-2 px-3 py-2 bg-indigo-50 border border-indigo-200 rounded-lg">
    <span class="text-[12px] font-semibold text-indigo-700"><span id="pj-bulk-count">0</span> tareas seleccionadas</span>
    <button type="button" data-pj-bulk-done class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 text-white text-[11.5px] font-semibold hover:bg-emerald-500">
      <i data-lucide="check-check" class="w-3.5 h-3.5"></i>Marcar completadas</button>
  </div>
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]" style="min-width:860px">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <th class="px-2 py-2 w-8 text-center"><input type="checkbox" data-pj-check-all class="rounded border-slate-300"></th>
        <?= pj_th('titulo', 'Tarea', $sortCol, $sortDir, $urlFn, '#pj-cron-region') ?>
        <?= pj_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#pj-cron-region') ?>
        <?= pj_th('prioridad', 'Prioridad', $sortCol, $sortDir, $urlFn, '#pj-cron-region') ?>
        <?= pj_th('fecha', 'Fecha límite', $sortCol, $sortDir, $urlFn, '#pj-cron-region') ?>
        <?= pj_th('asignado', 'Asignado', $sortCol, $sortDir, $urlFn, '#pj-cron-region') ?>
        <?= pj_th_plain('Avance') ?>
        <?= pj_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rootRows) echo pj_empty(8, 'No hay tareas que coincidan con los filtros.'); ?>
        <?php foreach ($rootRows as $t):
          echo $filaLista($t, false);
          foreach ($visible[(int)$t['id']] as $sid) { echo $filaLista($todas[$sid], true); }
        endforeach; ?>
      </tbody>
    </table></div>
    <?= pj_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#pj-cron-region', 'tareas') ?>
  </div>
<?php
// ─────────────────────────────────────────────────────────── CALENDARIO ────
else:
    $mes = (string)($_GET['mes'] ?? date('Y-m'));
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) { $mes = date('Y-m'); }
    $mesIni = $mes . '-01';
    $mesFin = date('Y-m-t', strtotime($mesIni));
    $calIni = date('Y-m-d', strtotime('monday this week', strtotime($mesIni)));
    $calFin = date('Y-m-d', strtotime('sunday this week', strtotime($mesFin)));
    $mesPrev = date('Y-m', strtotime($mesIni . ' -1 month'));
    $mesNext = date('Y-m', strtotime($mesIni . ' +1 month'));
    $mesesEs = [1=>'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
    $tituloMes = $mesesEs[(int)date('n', strtotime($mesIni))] . ' ' . date('Y', strtotime($mesIni));

    // Eventos por día (solo del rango del calendario)
    $porDia = [];
    foreach ($visible as $tid => $subsVis) {
        foreach (array_merge([$tid], $subsVis) as $xid) {
            $t = $todas[$xid];
            $f = (string)($t['fecha_limite'] ?? '');
            if ($f !== '' && $f >= $calIni && $f <= $calFin) { $porDia[$f]['tareas'][] = $xid; }
        }
    }
    foreach ($hitos as $i => $h) {
        $f = (string)($h['fecha_objetivo'] ?? '');
        if ($f !== '' && $f >= $calIni && $f <= $calFin) { $porDia[$f]['hitos'][] = $i; }
    }
    foreach ($revisiones as $i => $r) {
        $f = (string)($r['fecha'] ?? '');
        if ($f !== '' && $f >= $calIni && $f <= $calFin) { $porDia[$f]['revisiones'][] = $i; }
    }
?>
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="flex items-center justify-between px-4 py-2.5 border-b border-slate-200 bg-slate-50/60">
      <a href="#" hx-get="<?= s($urlFn(['mes' => $mesPrev])) ?>" hx-target="#pj-cron-region" hx-swap="outerHTML"
         class="p-1.5 rounded-lg hover:bg-slate-200 text-secondary" title="Mes anterior"><i data-lucide="chevron-left" class="w-4 h-4"></i></a>
      <p class="text-[13.5px] font-bold text-primary"><?= s($tituloMes) ?></p>
      <a href="#" hx-get="<?= s($urlFn(['mes' => $mesNext])) ?>" hx-target="#pj-cron-region" hx-swap="outerHTML"
         class="p-1.5 rounded-lg hover:bg-slate-200 text-secondary" title="Mes siguiente"><i data-lucide="chevron-right" class="w-4 h-4"></i></a>
    </div>
    <div class="overflow-x-auto">
      <div style="min-width:840px">
        <div style="display:grid;grid-template-columns:repeat(7,1fr)" class="border-b border-slate-200 bg-slate-50">
          <?php foreach (['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'] as $dn): ?>
          <div class="px-2 py-1.5 text-[10.5px] font-semibold uppercase tracking-wide text-secondary text-center"><?= s($dn) ?></div>
          <?php endforeach; ?>
        </div>
        <div style="display:grid;grid-template-columns:repeat(7,1fr)">
          <?php
          $cursor = $calIni;
          while ($cursor <= $calFin):
            $enMes = substr($cursor, 0, 7) === $mes;
            $esHoy = $cursor === $hoy;
            $dia = $porDia[$cursor] ?? []; ?>
          <div class="border-b border-r border-slate-100 p-1.5 align-top <?= $enMes ? 'bg-white' : 'bg-slate-50/70' ?>" style="min-height:96px">
            <p class="text-[11px] font-bold mb-1 <?= $esHoy ? 'text-white bg-indigo-600 rounded-full w-5 h-5 flex items-center justify-center' : ($enMes ? 'text-slate-600' : 'text-slate-300') ?>">
              <?= (int)substr($cursor, 8, 2) ?></p>
            <div class="space-y-0.5">
              <?php foreach (($dia['hitos'] ?? []) as $hi): $h = $hitos[$hi]; ?>
              <p class="text-[10px] font-semibold text-violet-700 truncate" title="Hito: <?= s($h['nombre'] . ' · ' . (pj_estados_hito()[$h['estado']]['label'] ?? '')) ?>">◆ <?= s($h['nombre']) ?></p>
              <?php endforeach; ?>
              <?php foreach (($dia['revisiones'] ?? []) as $ri): $r = $revisiones[$ri]; ?>
              <p class="text-[10px] font-semibold text-sky-700 truncate" title="Revisión de estado (<?= s(pj_estados_revision()[$r['estado']]['label'] ?? '') ?>)">
                <i data-lucide="calendar-clock" class="w-2.5 h-2.5 inline"></i> Revisión</p>
              <?php endforeach; ?>
              <?php $tds = $dia['tareas'] ?? []; foreach (array_slice($tds, 0, 4) as $xid): $t = $todas[$xid]; ?>
              <button type="button" data-pj-task-open data-task="<?= s($taskJson($t)) ?>"
                      class="block w-full text-left text-[10px] font-medium text-white truncate rounded px-1 py-0.5 hover:opacity-80"
                      style="background:<?= s($estadoHex[$t['estado']] ?? '#94a3b8') ?>"
                      title="<?= s($t['titulo'] . ' · ' . ($estadosT[$t['estado']]['label'] ?? '') . ' · ' . ($users[(int)($t['asignado_user_id'] ?? 0)] ?? 'Sin asignar')) ?>"><?= s($t['titulo']) ?></button>
              <?php endforeach; ?>
              <?php if (count($tds) > 4): ?><p class="text-[9.5px] text-slate-400">+<?= count($tds) - 4 ?> más</p><?php endif; ?>
            </div>
          </div>
          <?php $cursor = date('Y-m-d', strtotime($cursor . ' +1 day')); endwhile; ?>
        </div>
      </div>
    </div>
    <div class="flex flex-wrap items-center gap-3 px-4 py-2 border-t border-slate-200 bg-slate-50/60 text-[10.5px] text-secondary">
      <span class="text-violet-700 font-semibold">◆ Hito</span>
      <span class="text-sky-700 font-semibold"><i data-lucide="calendar-clock" class="w-3 h-3 inline"></i> Revisión</span>
      <?php foreach ($estadosT as $k => $v): ?>
        <span class="inline-flex items-center gap-1"><span class="w-3 h-2 rounded-xs inline-block" style="background:<?= s($estadoHex[$k]) ?>"></span><?= s($v['label']) ?> (fecha límite)</span>
      <?php endforeach; ?>
      <span>Clic en una tarea para ver el detalle y editar.</span>
    </div>
  </div>
<?php endif; ?>
</div>
<?php
$region = ob_get_clean();

if ($partial) {
    echo pj_flash_toast($flash);
    echo $region;
    return;
}

// ═══════════════════════════════════════════════════════════════════════════
// PÁGINA COMPLETA: cabecera + conmutador + filtros + región + modales + JS
// ═══════════════════════════════════════════════════════════════════════════
$exportExtra = array_filter([
    'pid' => $pid, 'resp' => $fResp ?: null, 'est' => $fEst ?: null, 'pri' => $fPri ?: null,
    'ini' => $fIni ?: null, 'desde' => $fDesde ?: null, 'hasta' => $fHasta ?: null,
    'q' => $fQ !== '' ? $fQ : null,
], fn($v) => $v !== null);
?>
<div data-module-root="proyectos" x-data>
  <?= pj_flash_toast($flash) ?><?= pj_saved_toast() ?>

  <?= pj_page_header('gantt-chart', s($proyecto['nombre']),
        s($proyecto['cliente_nombre'] ?: pj_client_name((int)($proyecto['client_id'] ?? 0)))
          . ' · ' . s(pj_date_es($proyecto['fecha_inicio'])) . ' → ' . s(pj_date_es($proyecto['fecha_fin']))
          . ' · Responsable: ' . s($users[(int)($proyecto['responsable_user_id'] ?? 0)] ?? '—'),
        '<button type="button" id="pj-guide-baseline" data-pj-baseline class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50"><i data-lucide="camera" class="w-3.5 h-3.5"></i>Guardar baseline</button>'
        . '<button type="button" id="pj-guide-ia-replan" data-pj-ia-replan class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-violet-300 bg-violet-50 text-[12.5px] font-semibold text-violet-700 hover:bg-violet-100"><i data-lucide="sparkles" class="w-3.5 h-3.5"></i>Sugerencia IA</button>'
        . '<span id="pj-guide-export">' . pj_export_menu('router.php?view=proyectos_cronograma&action=cron_export', $exportExtra) . '</span>'
        . '<button type="button" id="pj-guide-add-tarea" data-pj-task-add class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-900 bg-slate-900 text-[12.5px] font-semibold text-white hover:bg-slate-700"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir tarea</button>'
        . pj_guide_button('cronograma'),
        'router.php?view=proyectos_detalle&id=' . $pid, 'Volver al detalle') ?>

  <!-- Avance global + aviso de desviación vs baseline -->
  <div id="pj-guide-avance" class="flex flex-wrap items-center gap-4 mb-3">
    <div class="flex items-center gap-2" style="min-width:220px;max-width:340px;flex:1">
      <span class="text-[11px] font-semibold text-secondary whitespace-nowrap">Avance global</span>
      <?= pj_progress_bar($avance) ?>
    </div>
    <?php if ($desv !== null && (int)$desv['tareas_movidas'] > 0): ?>
    <div class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-amber-50 border border-amber-200 text-[11.5px] text-amber-800">
      <i data-lucide="triangle-alert" class="w-3.5 h-3.5 shrink-0"></i>
      <span><strong><?= (int)$desv['tareas_movidas'] ?></strong> tarea<?= (int)$desv['tareas_movidas'] === 1 ? '' : 's' ?> desviada<?= (int)$desv['tareas_movidas'] === 1 ? '' : 's' ?> respecto a la baseline
        (máx. <?= (int)$desv['dias_desplazamiento_max'] ?> días<?php if (!empty($desv['fin_plan']) && !empty($desv['fin_actual'])): ?>; fin previsto <?= s(pj_date_es($desv['fin_plan'])) ?> → actual <?= s(pj_date_es($desv['fin_actual'])) ?><?php endif; ?>).</span>
    </div>
    <?php elseif ($baselineMap): ?>
    <div class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-emerald-50 border border-emerald-200 text-[11.5px] text-emerald-800">
      <i data-lucide="badge-check" class="w-3.5 h-3.5"></i> Plan alineado con la baseline «<?= s($baselineNombre) ?>».
    </div>
    <?php endif; ?>
  </div>

  <!-- Conmutador de modo (partial, sin recarga) + filtros comunes -->
  <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
    <div id="pj-guide-modo" class="inline-flex items-center rounded-lg border border-slate-300 bg-surface p-0.5">
      <?php foreach ($modos as $mk => [$mIcon, $mLabel]): ?>
      <a href="#" data-pj-modo="<?= s($mk) ?>"
         hx-get="<?= s(pj_qs(['modo' => $mk, 'partial' => '1'])) ?>" hx-target="#pj-cron-region" hx-swap="outerHTML"
         hx-push-url="<?= s(pj_qs(['modo' => $mk, 'partial' => null])) ?>"
         class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-[12px] font-semibold transition-colors <?= $mk === $modo ? 'bg-slate-900 text-white' : 'text-secondary hover:text-primary' ?>">
        <i data-lucide="<?= s($mIcon) ?>" class="w-3.5 h-3.5"></i><?= s($mLabel) ?></a>
      <?php endforeach; ?>
    </div>
    <form id="pj-cron-filtros" hx-get="router.php" hx-target="#pj-cron-region" hx-swap="outerHTML"
          hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]" class="flex flex-wrap items-center gap-1.5">
      <input type="hidden" name="view" value="proyectos_cronograma">
      <input type="hidden" name="pid" value="<?= (int)$pid ?>">
      <input type="hidden" name="partial" value="1">
      <input type="hidden" name="modo" id="pj-filtro-modo" value="<?= s($modo) ?>">
      <input type="search" name="q" value="<?= s($fQ) ?>" placeholder="Buscar tarea…"
             class="px-2 py-1.5 rounded-lg border border-slate-300 text-[12px] bg-white" style="width:150px">
      <select name="resp" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[12px] bg-white">
        <option value="">Responsable</option>
        <?php foreach ($users as $uid => $un): ?><option value="<?= $uid ?>" <?= $fResp === $uid ? 'selected' : '' ?>><?= s($un) ?></option><?php endforeach; ?>
      </select>
      <select name="est" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[12px] bg-white">
        <option value="">Estado</option>
        <?php foreach ($estadosT as $k => $v): ?><option value="<?= s($k) ?>" <?= $fEst === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
      </select>
      <select name="pri" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[12px] bg-white">
        <option value="">Prioridad</option>
        <?php foreach ($prioridades as $k => $v): ?><option value="<?= s($k) ?>" <?= $fPri === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
      </select>
      <select name="ini" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[12px] bg-white">
        <option value="">Iniciativa</option>
        <?php foreach ($iniciativas as $iid => $ir): ?><option value="<?= $iid ?>" <?= $fIni === $iid ? 'selected' : '' ?>><?= s($ir['nombre']) ?></option><?php endforeach; ?>
      </select>
      <input type="date" name="desde" value="<?= s($fDesde) ?>" title="Fecha límite desde" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[12px] bg-white">
      <input type="date" name="hasta" value="<?= s($fHasta) ?>" title="Fecha límite hasta" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[12px] bg-white">
      <?php if ($hayFiltros): ?>
      <a href="#" hx-get="<?= s('router.php?view=proyectos_cronograma&pid=' . $pid . '&modo=' . $modo . '&partial=1') ?>"
         hx-target="#pj-cron-region" hx-swap="outerHTML"
         onclick="var f=document.getElementById('pj-cron-filtros');f.querySelectorAll('select,input[type=date],input[name=q]').forEach(function(x){x.value=''});"
         class="text-[11px] text-secondary hover:text-primary underline underline-offset-2">Limpiar</a>
      <?php endif; ?>
    </form>
  </div>

  <?= $region ?>

  <!-- Form oculto de baseline (lo dispara pjConfirm) -->
  <form id="pj-baseline-form" hx-post="<?= s(pj_qs(['action' => 'baseline_save'])) ?>" hx-target="#main-content" hx-swap="innerHTML" class="hidden">
    <input type="hidden" name="pid" value="<?= (int)$pid ?>">
    <input type="hidden" name="modo" value="<?= s($modo) ?>">
  </form>

  <!-- ══════════ MODAL ÚNICO DE TAREA (crear/editar) ══════════ -->
  <script data-fragment-script="pj-cron-modal-def">
    window.pjCronModal = function () {
      return {
        open: false, esNueva: true, deps: [], segs: [],
        t: {},
        base: function () {
          return { id: '', titulo: '', descripcion: '', asignado_user_id: '', estado: 'por_hacer', prioridad: 'media',
                   fecha_inicio: '', fecha_limite: '', horas_estimadas: '', avance: 0, avance_auto: 1,
                   lista_id: '', iniciativa_id: '', parent_id: '', subs: 0 };
        },
        abrir: function (det) {
          det = det || {};
          this.t = Object.assign(this.base(), det);
          this.t.id = this.t.id ? String(this.t.id) : '';
          this.deps = (det.deps || []).map(String);
          this.segs = (det.seguidores || []).map(String);
          this.esNueva = !det.id;
          this.open = true;
        },
        avanceBloqueado: function () { return Number(this.t.avance_auto) === 1 && Number(this.t.subs) > 0; }
      };
    };
  </script>
  <div x-data="pjCronModal()" x-cloak x-show="open"
       @pj-task-edit.window="abrir($event.detail)"
       @pj-task-new.window="abrir($event.detail || {})"
       @keydown.escape.window="open=false"
       class="fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div @click.outside="open=false" class="bg-white rounded-xl shadow-2xl border border-slate-200 w-full my-6" style="max-width:680px">
      <div class="flex items-center justify-between px-5 py-3 border-b border-slate-200">
        <p class="text-[14px] font-bold text-primary" x-text="esNueva ? (t.parent_id ? 'Nueva subtarea' : 'Nueva tarea') : 'Editar tarea'"></p>
        <button type="button" @click="open=false" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <form hx-post="<?= s(pj_qs(['action' => 'tarea_save'])) ?>" hx-target="#main-content" hx-swap="innerHTML"
            id="pj-tarea-form" @submit="open=false" class="p-5">
        <input type="hidden" name="pid" value="<?= (int)$pid ?>">
        <input type="hidden" name="id" :value="t.id">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2">
            <?= pj_label('Título', true) ?>
            <input name="titulo" x-model="t.titulo" required class="<?= s(pj_input_cls([], 'titulo')) ?>" placeholder="Qué hay que hacer…">
          </div>
          <div class="md:col-span-2">
            <?= pj_label('Descripción') ?>
            <textarea name="descripcion" x-model="t.descripcion" rows="3" class="<?= s(pj_input_cls([], 'descripcion')) ?>"
                      placeholder="Detalle, enlaces, checklist…"></textarea>
          </div>
          <div>
            <?= pj_label('Asignado a', true) ?>
            <div class="flex items-center gap-2">
              <span x-html="''"></span>
              <select name="asignado_user_id" x-model="t.asignado_user_id" required class="<?= s(pj_input_cls([], 'asignado_user_id')) ?>">
                <option value="">Elegir persona…</option>
                <?php foreach ($users as $uid => $un): ?><option value="<?= $uid ?>"><?= s($un) ?></option><?php endforeach; ?>
              </select>
            </div>
          </div>
          <div>
            <?= pj_label('Seguidores') ?>
            <div class="border border-slate-300 rounded-lg px-2 py-1.5 bg-white" style="max-height:76px;overflow-y:auto">
              <?php foreach ($users as $uid => $un): ?>
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex items-center gap-2">
                <input type="checkbox" name="seguidores[]" value="<?= $uid ?>" x-model="segs" class="rounded border-slate-300">
                <?= pj_avatar($uid, 'w-4 h-4') ?> <?= s($un) ?></label>
              <?php endforeach; ?>
            </div>
          </div>
          <div>
            <?= pj_label('Estado') ?>
            <select name="estado" x-model="t.estado" class="<?= s(pj_input_cls([], 'estado')) ?>">
              <?php foreach ($estadosT as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div>
            <?= pj_label('Prioridad') ?>
            <select name="prioridad" x-model="t.prioridad" class="<?= s(pj_input_cls([], 'prioridad')) ?>">
              <?php foreach ($prioridades as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div>
            <?= pj_label('Fecha de inicio') ?>
            <input type="date" name="fecha_inicio" x-model="t.fecha_inicio" class="<?= s(pj_input_cls([], 'fecha_inicio')) ?>">
          </div>
          <div>
            <?= pj_label('Fecha límite') ?>
            <input type="date" name="fecha_limite" x-model="t.fecha_limite" :min="t.fecha_inicio || null" class="<?= s(pj_input_cls([], 'fecha_limite')) ?>">
            <p class="text-[10.5px] text-slate-400 mt-0.5">Si mueves las fechas, las tareas dependientes se re-planifican en cascada.</p>
          </div>
          <div>
            <?= pj_label('Horas estimadas') ?>
            <input name="horas_estimadas" x-model="t.horas_estimadas" inputmode="decimal" placeholder="p. ej. 12,5" class="<?= s(pj_input_cls([], 'horas_estimadas')) ?>">
          </div>
          <div>
            <?= pj_label('% de avance') ?>
            <input type="number" name="avance" x-model="t.avance" min="0" max="100" :disabled="avanceBloqueado()" class="<?= s(pj_input_cls([], 'avance')) ?>">
            <p class="text-[10.5px] text-amber-600 mt-0.5" x-show="avanceBloqueado()" x-cloak>
              Se calcula automáticamente desde las subtareas (avance automático activo).</p>
          </div>
          <div>
            <?= pj_label('Lista') ?>
            <div class="flex items-center gap-1.5">
              <select name="lista_id" x-model="t.lista_id" class="<?= s(pj_input_cls([], 'lista_id')) ?>">
                <option value="">Sin lista</option>
                <?php foreach ($listas as $lid => $lr): ?><option value="<?= $lid ?>"><?= s($lr['nombre']) ?></option><?php endforeach; ?>
              </select>
              <button type="button" onclick="pjCronNuevaLista(this)" title="Crear una lista nueva"
                      class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> shrink-0">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i></button>
            </div>
          </div>
          <div>
            <?= pj_label('Iniciativa') ?>
            <select name="iniciativa_id" x-model="t.iniciativa_id" class="<?= s(pj_input_cls([], 'iniciativa_id')) ?>">
              <option value="">Sin iniciativa</option>
              <?php foreach ($iniciativas as $iid => $ir): ?><option value="<?= $iid ?>"><?= s($ir['nombre']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div>
            <?= pj_label('Subtarea de') ?>
            <select name="parent_id" x-model="t.parent_id" class="<?= s(pj_input_cls([], 'parent_id')) ?>">
              <option value="">— (tarea principal)</option>
              <?php foreach ($todas as $tid => $t):
                if (!empty($t['parent_id'])) continue; ?>
              <option value="<?= $tid ?>" x-show="String(<?= $tid ?>)!==String(t.id)"><?= s($t['titulo']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <?= pj_label('Dependencias (espera a…)') ?>
            <div class="border border-slate-300 rounded-lg px-2 py-1.5 bg-white" style="max-height:96px;overflow-y:auto">
              <?php foreach ($todas as $tid => $t): ?>
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex items-center gap-2" x-show="String(<?= $tid ?>)!==String(t.id)">
                <input type="checkbox" name="dependencias[]" value="<?= $tid ?>" x-model="deps" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
                <span class="truncate"><?= s($t['titulo']) ?><?= !empty($t['parent_id']) ? ' <span class="text-slate-400">(subtarea)</span>' : '' ?></span></label>
              <?php endforeach; ?>
            </div>
            <p class="text-[10.5px] text-slate-400 mt-0.5">El servidor valida que no se creen ciclos.</p>
          </div>
        </div>
        <div class="flex justify-end gap-2 mt-5 pt-3 border-t border-slate-200">
          <button type="button" @click="open=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="px-4 py-1.5 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700">
            <span x-text="esNueva ? 'Crear tarea' : 'Guardar cambios'"></span></button>
        </div>
      </form>
    </div>
  </div>

  <!-- ══════════ MODAL SUGERENCIA IA (ia_replan) ══════════ -->
  <div x-data="{open:false, sugerencias:[], resumen:''}" x-cloak x-show="open"
       @pj-ia.window="sugerencias=($event.detail&&$event.detail.sugerencias)||[];resumen=($event.detail&&$event.detail.resumen)||'';open=true"
       @keydown.escape.window="open=false"
       class="fixed inset-0 z-[310] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div @click.outside="open=false" class="bg-white rounded-xl shadow-2xl border border-slate-200 w-full my-10" style="max-width:560px">
      <div class="flex items-center justify-between px-5 py-3 border-b border-slate-200">
        <p class="text-[14px] font-bold text-primary inline-flex items-center gap-2">
          <i data-lucide="sparkles" class="w-4 h-4 text-violet-600"></i>Sugerencias de re-planificación</p>
        <button type="button" @click="open=false" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <div class="p-5">
        <p class="text-[12px] text-secondary mb-3" x-show="resumen" x-text="resumen"></p>
        <template x-if="!sugerencias.length">
          <p class="text-[12.5px] text-slate-500 text-center py-4">No hay sugerencias: el plan no tiene tareas vencidas ni desequilibrios detectables.</p>
        </template>
        <ul class="space-y-2">
          <template x-for="(sg, i) in sugerencias" :key="i">
            <li class="flex items-start gap-2 p-2.5 rounded-lg bg-violet-50/60 border border-violet-100">
              <i data-lucide="corner-down-right" class="w-3.5 h-3.5 text-violet-500 shrink-0 mt-0.5"></i>
              <span class="text-[12.5px] text-slate-700 leading-snug" x-text="sg.texto || sg"></span>
            </li>
          </template>
        </ul>
        <p class="text-[10.5px] text-slate-400 mt-3">Las sugerencias no modifican el plan: aplícalas editando cada tarea desde el cronograma.</p>
      </div>
    </div>
  </div>
</div>

<?= pj_shared_js() ?>
<script data-fragment-script="pj-cron">
(function () {
  if (window.__pjCronInit) return;
  window.__pjCronInit = true;

  function region() { return document.getElementById('pj-cron-region'); }
  function pid() { var r = region(); return r ? r.getAttribute('data-pid') : ''; }
  function actionUrl(a) { return 'router.php?view=proyectos_cronograma&action=' + a + '&pid=' + pid(); }
  function reload() { window.pjReload && pjReload('#pj-cron-region'); }

  // Reasignación desde popover de avatar (kanban / lista)
  window.pjCronAsignar = function (id, userId) {
    if (!userId) return;
    pjPost(actionUrl('tarea_asignar'), { id: id, user_id: userId }, function (j) { if (j && j.ok) reload(); });
  };

  // Crear lista desde el modal de tarea (lista_save) sin cerrar el modal
  window.pjCronNuevaLista = function (btn) {
    var nombre = window.prompt('Nombre de la nueva lista de tareas:');
    if (!nombre || !nombre.trim()) return;
    pjPost(actionUrl('lista_save'), { pid: pid(), nombre: nombre.trim() }, function (j) {
      if (!j || !j.ok || !j.id) return;
      var sel = btn.parentElement.querySelector('select[name=lista_id]');
      if (sel) {
        var op = document.createElement('option');
        op.value = j.id;
        op.textContent = nombre.trim();
        sel.appendChild(op);
        sel.value = String(j.id);
        sel.dispatchEvent(new Event('change')); // sincroniza x-model del modal
      }
    });
  };

  // Delegación global (sobrevive a los swaps de HTMX)
  document.addEventListener('click', function (e) {
    var el;
    if ((el = e.target.closest && e.target.closest('[data-pj-task-open]'))) {
      e.preventDefault();
      try { window.dispatchEvent(new CustomEvent('pj-task-edit', { detail: JSON.parse(el.getAttribute('data-task') || '{}') })); } catch (err) {}
      return;
    }
    if ((el = e.target.closest && e.target.closest('[data-pj-task-add]'))) {
      e.preventDefault();
      window.dispatchEvent(new CustomEvent('pj-task-new', { detail: {} }));
      return;
    }
    if ((el = e.target.closest && e.target.closest('[data-pj-sub-add]'))) {
      e.preventDefault();
      window.dispatchEvent(new CustomEvent('pj-task-new', { detail: { parent_id: el.getAttribute('data-parent') } }));
      return;
    }
    if ((el = e.target.closest && e.target.closest('[data-pj-done]'))) {
      e.preventDefault();
      pjPost(actionUrl('tarea_estado'), { id: el.getAttribute('data-id'), estado: 'hecho' }, function (j) { if (j && j.ok) reload(); });
      return;
    }
    if ((el = e.target.closest && e.target.closest('[data-pj-del]'))) {
      e.preventDefault();
      var id = el.getAttribute('data-id'), titulo = el.getAttribute('data-titulo') || 'esta tarea';
      pjConfirm('Se eliminará «' + titulo + '» junto con sus subtareas y dependencias. Las horas registradas se conservan en el histórico.', function () {
        pjPost(actionUrl('tarea_delete'), { id: id }, function (j) { if (j && j.ok) reload(); });
      }, { title: '¿Eliminar tarea?', okLabel: 'Sí, eliminar' });
      return;
    }
    if ((el = e.target.closest && e.target.closest('[data-pj-avance]'))) {
      e.preventDefault();
      var actual = el.getAttribute('data-avance') || '0';
      var v = window.prompt('% de avance (0-100):', actual);
      if (v === null) return;
      v = parseInt(v, 10);
      if (isNaN(v) || v < 0 || v > 100) { pjToast('Indica un % entre 0 y 100.', 'error'); return; }
      pjPost(actionUrl('tarea_avance'), { id: el.getAttribute('data-id'), avance: v }, function (j) { if (j && j.ok) reload(); });
      return;
    }
    if ((el = e.target.closest && e.target.closest('[data-pj-lista-del]'))) {
      e.preventDefault();
      var lid = el.getAttribute('data-id'), lnombre = el.getAttribute('data-nombre') || 'esta lista';
      pjConfirm('Se eliminará la lista «' + lnombre + '». Sus tareas NO se borran: quedan sin lista.', function () {
        pjPost(actionUrl('lista_delete'), { id: lid }, function (j) { if (j && j.ok) reload(); });
      }, { title: '¿Eliminar lista?', okLabel: 'Sí, eliminar' });
      return;
    }
    if ((el = e.target.closest && e.target.closest('[data-pj-bulk-done]'))) {
      e.preventDefault();
      var ids = (window.pjSelectedIds ? pjSelectedIds() : []);
      if (!ids.length) { pjToast('No hay tareas seleccionadas.', 'error'); return; }
      pjPost(actionUrl('tarea_estado'), { ids: ids.join(','), estado: 'hecho' }, function (j) { if (j && j.ok) reload(); });
      return;
    }
    if ((el = e.target.closest && e.target.closest('[data-pj-baseline]'))) {
      e.preventDefault();
      pjConfirm('Se guardará una foto del plan actual (fechas y horas de todas las tareas e hitos) como baseline activa para comparar plan vs real.', function () {
        var f = document.getElementById('pj-baseline-form');
        if (f) f.requestSubmit();
      }, { danger: false, title: 'Congelar el plan actual', okLabel: 'Guardar baseline' });
      return;
    }
    if ((el = e.target.closest && e.target.closest('[data-pj-ia-replan]'))) {
      e.preventDefault();
      el.disabled = true;
      pjPost(actionUrl('ia_replan'), { pid: pid() }, function (j) {
        el.disabled = false;
        window.dispatchEvent(new CustomEvent('pj-ia', { detail: j || {} }));
      });
      return;
    }
  });

  // Cambio de estado inline (select de la vista Lista)
  document.addEventListener('change', function (e) {
    if (e.target.matches && e.target.matches('[data-pj-estado-sel]')) {
      pjPost(actionUrl('tarea_estado'), { id: e.target.getAttribute('data-id'), estado: e.target.value }, function (j) { if (j && j.ok) reload(); });
    }
  });

  // ── Kanban drag&drop nativo (fetch tarea_move SIN cabecera HX-Request) ────
  document.addEventListener('dragstart', function (e) {
    var card = e.target.closest && e.target.closest('[data-pj-card]');
    if (!card) return;
    window.__pjDragCard = card;
    try { e.dataTransfer.setData('text/plain', card.getAttribute('data-id')); e.dataTransfer.effectAllowed = 'move'; } catch (err) {}
    setTimeout(function () { card.style.opacity = '0.4'; }, 0);
  });
  document.addEventListener('dragend', function (e) {
    var card = e.target.closest && e.target.closest('[data-pj-card]');
    if (card) card.style.opacity = '';
  });
  document.addEventListener('dragover', function (e) {
    var col = e.target.closest && e.target.closest('[data-pj-col]');
    if (col && window.__pjDragCard) { e.preventDefault(); col.classList.add('ring-2', 'ring-indigo-300'); }
  });
  document.addEventListener('dragleave', function (e) {
    var col = e.target.closest && e.target.closest('[data-pj-col]');
    if (col) col.classList.remove('ring-2', 'ring-indigo-300');
  });
  function contadores() {
    document.querySelectorAll('[data-pj-col]').forEach(function (c) {
      var n = c.querySelectorAll('[data-pj-card]').length;
      var badge = c.querySelector('[data-pj-col-count]');
      if (badge) badge.textContent = n;
    });
  }
  document.addEventListener('drop', function (e) {
    var col = e.target.closest && e.target.closest('[data-pj-col]');
    if (!col) return;
    e.preventDefault();
    col.classList.remove('ring-2', 'ring-indigo-300');
    var card = window.__pjDragCard;
    window.__pjDragCard = null;
    if (!card) return;
    var origen = card.closest('[data-pj-col]');
    if (!origen || origen === col) return;
    var destCards = col.querySelector('[data-pj-col-cards]');
    var origCards = origen.querySelector('[data-pj-col-cards]');
    destCards.appendChild(card);
    contadores();
    // fetch SIN cabecera HX-Request → el router responde JSON
    fetch(actionUrl('tarea_move') + '&ajax=1', {
      method: 'POST',
      headers: { 'Accept': 'application/json' },
      body: new URLSearchParams({ id: card.getAttribute('data-id'), estado: col.getAttribute('data-pj-col') })
    }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j || !j.ok) {
        origCards.appendChild(card);
        contadores();
        alert((j && j.msg) || 'No se pudo mover la tarea.');
      } else if (j.msg) { pjToast(j.msg, 'success'); }
    }).catch(function () {
      origCards.appendChild(card);
      contadores();
      alert('Error de red al mover la tarea.');
    });
  });

  // Sincroniza estado activo del conmutador + hidden modo del form de filtros +
  // modo del form del modal, tras cada swap de la región
  document.addEventListener('htmx:afterSwap', function (e) {
    if (!e.target || e.target.id !== 'pj-cron-region') return;
    var m = e.target.getAttribute('data-modo') || 'gantt';
    var hid = document.getElementById('pj-filtro-modo');
    if (hid) hid.value = m;
    document.querySelectorAll('[data-pj-modo]').forEach(function (b) {
      var on = b.getAttribute('data-pj-modo') === m;
      b.classList.toggle('bg-slate-900', on);
      b.classList.toggle('text-white', on);
      b.classList.toggle('text-secondary', !on);
    });
  });
  // El form del modal siempre envía el modo actual (vuelve al mismo sitio)
  document.addEventListener('htmx:configRequest', function (e) {
    if (e.detail && e.detail.elt && (e.detail.elt.id === 'pj-tarea-form' || e.detail.elt.id === 'pj-baseline-form')) {
      var r = region();
      if (r) e.detail.parameters['modo'] = r.getAttribute('data-modo') || 'gantt';
    }
  });
})();
</script>
<script data-fragment-script="pj-guide-steps-cronograma">
window.pjGuideSteps = window.pjGuideSteps || {};
window.pjGuideSteps.cronograma = [
  { sel: null, title: 'Cronograma del proyecto', text: 'Plan de trabajo detallado de este proyecto, a nivel de tarea (por debajo de las iniciativas del roadmap), en 4 vistas intercambiables: Gantt, Kanban, Lista y Calendario. Filtros comunes a las 4.' },
  { sel: '#pj-guide-modo', title: 'Cambiar de vista', text: 'Gantt: barras por fecha con camino crítico y dependencias. Kanban: tarjetas arrastrables por estado. Lista: tabla ordenable con selección múltiple. Calendario: tareas, hitos y revisiones por día del mes.' },
  { sel: '#pj-cron-filtros', title: 'Filtros comunes', text: 'Busca por texto y filtra por responsable, estado, prioridad, iniciativa o rango de fecha límite — el filtro se aplica igual en las 4 vistas.' },
  { sel: '#pj-guide-avance', title: 'Avance global y desviación', text: 'El avance global del proyecto y, si hay una baseline (foto congelada del plan) guardada, un aviso de cuántas tareas se han desviado respecto a ella y cuántos días como máximo.' },
  { sel: '#pj-guide-baseline', title: 'Guardar baseline', text: 'Congela una foto del plan actual (fechas de todas las tareas) para poder comparar más adelante cuánto se ha desviado el cronograma real respecto a lo planificado.' },
  { sel: '#pj-guide-ia-replan', title: 'Sugerencia IA', text: 'Pide una propuesta de replanificación generada por IA a partir del estado actual de las tareas, sus dependencias y los retrasos detectados.' },
  { sel: '#pj-guide-export', title: 'Exportar', text: 'Descarga las tareas del cronograma (con los filtros aplicados) en Excel o PDF.' },
  { sel: '#pj-guide-add-tarea', title: 'Añadir tarea', text: 'Crea una tarea nueva: título, responsable, estado, prioridad, fechas, horas estimadas, % de avance, lista, iniciativa y dependencias.' },
  { sel: '[data-pj-modo="gantt"]', title: 'Vista Gantt', text: 'Barras agrupadas por iniciativa y lista. El candado indica que la tarea espera a otra (dependencia); el contorno rojo marca el camino crítico (la cadena de tareas que, si se retrasa, retrasa todo el proyecto). La línea vertical roja es el día de hoy, y la barra gris fina bajo cada tarea es su posición en la baseline, si existe.' },
  { sel: '[data-pj-modo="kanban"]', title: 'Vista Kanban', text: 'Arrastra una tarjeta a otra columna para cambiar su estado directamente. El avatar de cada tarjeta permite reasignarla sin abrir el detalle.' },
  { sel: '[data-pj-modo="lista"]', title: 'Vista Lista', text: 'Tabla con selección múltiple: marca varias tareas y usa la barra que aparece arriba para marcarlas completadas de golpe. El % de avance es editable salvo que esté en «automático» (se calcula solo desde las subtareas).' },
  { sel: '[data-pj-modo="cal"]', title: 'Vista Calendario', text: 'Un mes a la vista con las tareas (por su fecha límite), los hitos ◆ y las revisiones de seguimiento programadas cada día. Clic en cualquier elemento para abrir su detalle.' }
];
</script>
<?= pj_guide_engine_js() ?>
