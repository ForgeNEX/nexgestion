<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_helpers.php';

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;

// ── KPIs ────────────────────────────────────────────────────────────────────
$kpis = [
    'total'         => 0,
    'new_7d'        => 0,
    'new_30d'       => 0,
    'active'        => 0,
    'active_pct'    => 0,
    'converted'     => 0,
    'discarded'     => 0,
    'conv_pct'      => 0,
    'followup_due_today'    => 0,
    'followup_overdue'      => 0,
    'followup_next_7d'      => 0,
    'inactive_14d' => 0,
    'inactive_30d' => 0,
];
$bySection  = [];
$byType     = [];
$bySource   = [];
$arrivals30 = []; // [date => count]
try {
    $kpis['total']     = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects")->fetchColumn();
    $kpis['new_7d']    = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE created_at >= datetime('now','-7 days')")->fetchColumn();
    $kpis['new_30d']   = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE created_at >= datetime('now','-30 days')")->fetchColumn();
    $kpis['active']    = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section IN ('PROSPECTS','KANBAN','FOLLOWUP')")->fetchColumn();
    $kpis['converted'] = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section = 'CLIENTS'")->fetchColumn();
    $kpis['discarded'] = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section = 'DISCARDED'")->fetchColumn();

    $kpis['followup_due_today'] = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE next_action_date = date('now')")->fetchColumn();
    $kpis['followup_overdue']   = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE next_action_date < date('now')")->fetchColumn();
    $kpis['followup_next_7d']   = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE next_action_date > date('now') AND next_action_date <= date('now','+7 days')")->fetchColumn();

    $kpis['inactive_14d'] = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section IN ('PROSPECTS','KANBAN','FOLLOWUP') AND (last_contact_at IS NULL OR last_contact_at < datetime('now','-14 days'))")->fetchColumn();
    $kpis['inactive_30d'] = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section IN ('PROSPECTS','KANBAN','FOLLOWUP') AND (last_contact_at IS NULL OR last_contact_at < datetime('now','-30 days'))")->fetchColumn();

    $kpis['active_pct'] = $kpis['total'] > 0 ? (int)round($kpis['active'] * 100 / $kpis['total']) : 0;
    $denomConv = max(1, $kpis['converted'] + $kpis['discarded']);
    $kpis['conv_pct'] = $kpis['converted'] > 0 ? (int)round($kpis['converted'] * 100 / $denomConv) : 0;

    $bySection = $pdo->query("SELECT section, COUNT(*) AS n FROM mod_gpc_prospects GROUP BY section")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    $byType    = $pdo->query("SELECT type, COUNT(*) AS n FROM mod_gpc_prospects GROUP BY type")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    $bySource  = $pdo->query("SELECT COALESCE(source,'manual') AS source, COUNT(*) AS n FROM mod_gpc_prospects GROUP BY source")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

    $rows = $pdo->query("SELECT date(created_at) AS d, COUNT(*) AS n FROM mod_gpc_prospects WHERE created_at >= date('now','-30 days') GROUP BY date(created_at)")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    for ($i = 29; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-$i days"));
        $arrivals30[$d] = (int)($rows[$d] ?? 0);
    }
} catch (Throwable $e) { /* tablas aún no listas */ }

$sectionLabels = gpc_section_catalog();

// ── Datos para el embudo de ventas (barras horizontales) ──────────────────
$funnelCats = [];
$funnelVals = [];
foreach (['PROSPECTS','KANBAN','FOLLOWUP','CLIENTS','DISCARDED'] as $sec) {
    $funnelCats[] = $sectionLabels[$sec]['label'] ?? $sec;
    $funnelVals[] = (int)($bySection[$sec] ?? 0);
}

// ── Tasa de respuesta (donut): lead_score + secciones finales ──────────────
$respStats = ['hot' => 0, 'warm' => 0, 'cold' => 0, 'clients' => 0, 'discarded' => 0];
try {
    $respStats['hot']  = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE lead_score = 'hot'")->fetchColumn();
    $respStats['warm'] = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE lead_score = 'warm'")->fetchColumn();
    $respStats['cold'] = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE lead_score = 'cold'")->fetchColumn();
    $respStats['clients']   = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section = 'CLIENTS'")->fetchColumn();
    $respStats['discarded'] = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section = 'DISCARDED'")->fetchColumn();
} catch (Throwable $e) {}

// Datos para JS (json_encode, igual que el código anterior)
$funnelChart = json_encode([
    'categories' => $funnelCats,
    'values'     => $funnelVals,
], JSON_UNESCAPED_UNICODE);

$responseChart = json_encode([
    'labels' => ['Interés alto', 'Contacto inicial', 'Sin respuesta', 'Clientes ganados', 'Descartados'],
    'values' => [
        (int)$respStats['hot'],
        (int)$respStats['warm'],
        (int)$respStats['cold'],
        (int)$respStats['clients'],
        (int)$respStats['discarded'],
    ],
], JSON_UNESCAPED_UNICODE);

$aiSummaryEnabled = (string)gpc_get_setting($pdo, 'ai_summary_enabled', '0') === '1';

// ── Métricas de la semana actual ─────────────────────────────────────────────
$dayOfWeek = (int)(new DateTime())->format('N'); // 1=Lun … 7=Dom
$weekStart  = (new DateTime())->modify('-' . ($dayOfWeek - 1) . ' days')->format('Y-m-d');
$weekMetrics = ['new_prospects' => 0, 'contacted' => 0, 'replied' => 0, 'notes' => 0, 'moved_followup' => 0];
$repliedThisWeek = [];
try {
    $weekMetrics['new_prospects']  = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE date(created_at) >= '$weekStart'")->fetchColumn();
    $weekMetrics['contacted']      = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_history WHERE event_type = 'contacted' AND date(created_at) >= '$weekStart'")->fetchColumn();
    $weekMetrics['replied']        = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_history WHERE event_type = 'replied' AND date(created_at) >= '$weekStart'")->fetchColumn();
    $weekMetrics['notes']          = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_history WHERE event_type = 'note' AND date(created_at) >= '$weekStart'")->fetchColumn();
    $weekMetrics['moved_followup'] = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_history WHERE event_type = 'section_changed' AND date(created_at) >= '$weekStart'")->fetchColumn();
    $stRep = $pdo->query("
        SELECT p.id, p.name, p.company_name, h.message, h.created_at
        FROM mod_gpc_history h
        JOIN mod_gpc_prospects p ON p.id = h.prospect_id
        WHERE h.event_type = 'replied' AND date(h.created_at) >= '$weekStart'
        ORDER BY h.created_at DESC LIMIT 10
    ");
    $repliedThisWeek = $stRep ? $stRep->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {}

// ── Diagnóstico: asignaciones huérfanas y archivo ──────────────────────────
$diag = [
    'prospects_total'        => 0,
    'assignments_total'      => 0,
    'orphan_assignments'     => 0,
    'archive_total'          => 0,
    'archive_recoverable'    => 0,
    'history_total'          => 0,
    'orphan_history'         => 0,
];
try {
    $diag['prospects_total']     = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects")->fetchColumn();
    $diag['assignments_total']   = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_assignments")->fetchColumn();
    $diag['orphan_assignments']  = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_assignments a
                                                       LEFT JOIN mod_gpc_prospects p ON p.id = a.prospect_id
                                                       WHERE p.id IS NULL")->fetchColumn();
    $diag['archive_total']       = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects_archive")->fetchColumn();
    $diag['archive_recoverable'] = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects_archive ar
                                                       LEFT JOIN mod_gpc_prospects p ON p.id = ar.original_id
                                                       WHERE p.id IS NULL")->fetchColumn();
    $diag['history_total']       = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_history")->fetchColumn();
    $diag['orphan_history']      = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_history h
                                                       LEFT JOIN mod_gpc_prospects p ON p.id = h.prospect_id
                                                       WHERE p.id IS NULL")->fetchColumn();
} catch (Throwable $e) {}
$showDiag = ($diag['orphan_assignments'] > 0) || ($diag['archive_recoverable'] > 0) || ($diag['prospects_total'] === 0 && $diag['assignments_total'] > 0);
?>
<?php
// ── Widget "Mi día" — sólo si hay usuario en sesión ────────────────────────
$me     = (int)($_SESSION['user_id'] ?? 0);
$myDay  = null;
if ($me > 0) {
    try {
        $myDay = [
            // Sólo cuenta prospectos que EXISTEN. Las asignaciones huérfanas no se cuentan aquí.
            'assigned'    => (int)$pdo->query("SELECT COUNT(DISTINCT a.prospect_id)
                                               FROM mod_gpc_assignments a
                                               JOIN mod_gpc_prospects p ON p.id = a.prospect_id
                                               WHERE a.user_id = $me")->fetchColumn(),
            'due_today'   => 0,
            'overdue'     => 0,
            'next_7d'     => 0,
            'stale_14d'   => 0,
            'urgent'      => [],
        ];
        $stU = $pdo->prepare("SELECT p.id, p.name, p.company_name, p.section, p.next_action_date, p.last_contact_at, p.lead_score,
                                     s.color AS sector_color, s.name AS sector_name
                              FROM mod_gpc_prospects p
                              JOIN mod_gpc_assignments a ON a.prospect_id = p.id
                              LEFT JOIN mod_gpc_sectors s ON s.id = p.sector_id
                              WHERE a.user_id = ? AND p.section IN ('PROSPECTS','KANBAN','FOLLOWUP')");
        $stU->execute([$me]);
        $today = date('Y-m-d');
        $sevenD = date('Y-m-d', strtotime('+7 days'));
        $allMine = $stU->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($allMine as $r) {
            $d = (string)($r['next_action_date'] ?? '');
            if ($d && $d  < $today) $myDay['overdue']++;
            if ($d && $d === $today) $myDay['due_today']++;
            if ($d && $d  > $today && $d <= $sevenD) $myDay['next_7d']++;
            $lastC = (string)($r['last_contact_at'] ?? '');
            if (!$lastC || $lastC < date('Y-m-d', strtotime('-14 days'))) $myDay['stale_14d']++;
        }
        usort($allMine, function($a, $b) use ($today) {
            $da = (string)($a['next_action_date'] ?? '9999-12-31');
            $db = (string)($b['next_action_date'] ?? '9999-12-31');
            return strcmp($da, $db);
        });
        $myDay['urgent'] = array_slice($allMine, 0, 5);
    } catch (Throwable $e) { $myDay = null; }
}
$pendingToday = $myDay !== null ? ((int)$myDay['overdue'] + (int)$myDay['due_today']) : 0;
?>
<div data-module-root="gestion_prospectos_clientes" class="space-y-5">
    <?php echo gpc_render_module_header('gpc_dashboard', 'Dashboard del pipeline', 'Visión rápida de captación, conversión y seguimiento.', $flash); ?>

    <!-- ── Contenedor oscuro del dashboard ─────────────────────────────────── -->
    <div style="background-color:#0f0f1a;border-radius:14px;padding:18px;" class="space-y-4">

        <?php if ($showDiag): ?>
            <section style="background-color:#1a1a2e;border:1px solid #b4530933;border-left:3px solid #f59e0b;border-radius:10px;padding:16px;">
                <div class="flex items-start gap-3">
                    <i data-lucide="alert-triangle" class="w-5 h-5 shrink-0 mt-0.5" style="color:#f59e0b"></i>
                    <div class="flex-1 min-w-0">
                        <p class="text-[11px] label-mono uppercase tracking-widest" style="color:#f59e0b">Diagnóstico de datos</p>
                        <h3 class="text-sm font-display font-bold mt-0.5" style="color:#ffffff">
                            <?php if ($diag['prospects_total'] === 0 && $diag['assignments_total'] > 0): ?>
                                No hay prospectos en la tabla principal pero sí hay asignaciones y/o archivo.
                            <?php else: ?>
                                Detectados registros huérfanos en la base de datos.
                            <?php endif; ?>
                        </h3>
                        <div class="mt-2 grid grid-cols-2 md:grid-cols-4 gap-2 text-[12px]">
                            <?php foreach ([
                                ['Prospectos vivos',        (int)$diag['prospects_total'],     '#e2e8f0', ''],
                                ['Asignaciones huérfanas',  (int)$diag['orphan_assignments'],  '#fb7185', 'de ' . (int)$diag['assignments_total'] . ' totales'],
                                ['En archivo recuperables', (int)$diag['archive_recoverable'], '#34d399', 'de ' . (int)$diag['archive_total'] . ' archivados'],
                                ['Historial huérfano',      (int)$diag['orphan_history'],      '#fbbf24', 'de ' . (int)$diag['history_total'] . ' eventos'],
                            ] as [$dLab, $dVal, $dCol, $dSub]): ?>
                            <div style="background-color:#13132280;border:1px solid #2d2d44;border-radius:8px;padding:8px 12px;">
                                <p class="text-[10px] uppercase label-mono" style="color:#9ca3af"><?php echo s($dLab); ?></p>
                                <p class="font-bold text-base" style="color:<?php echo s($dCol); ?>"><?php echo $dVal; ?></p>
                                <?php if ($dSub !== ''): ?><p class="text-[10px]" style="color:#6b7280"><?php echo s($dSub); ?></p><?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <?php if ($diag['archive_recoverable'] > 0): ?>
                                <form hx-post="<?php echo s(gpc_url('gpc_dashboard', ['action' => 'prospect_recover_orphans'])); ?>"
                                      hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Recuperar <?php echo (int)$diag['archive_recoverable']; ?> prospectos del archivo y devolverlos a la sección PROSPECTS?">
                                    <button class="px-3 py-1.5 rounded-md text-[12px] font-medium inline-flex items-center gap-1.5"
                                            style="background-color:#10b981;color:#fff;border:1px solid #059669">
                                        <i data-lucide="archive-restore" class="w-3.5 h-3.5"></i>
                                        Recuperar <?php echo (int)$diag['archive_recoverable']; ?> del archivo
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php if ($diag['orphan_assignments'] > 0 && $diag['archive_recoverable'] === 0): ?>
                                <form hx-post="<?php echo s(gpc_url('gpc_dashboard', ['action' => 'prospect_restore_from_assignments'])); ?>"
                                      hx-target="#main-content" hx-swap="innerHTML"
                                      hx-confirm="¿Restaurar <?php echo (int)$diag['orphan_assignments']; ?> prospectos en Mis Prospectos? Se crearán fichas vacías que podrás editar para completar los datos.">
                                    <button class="px-3 py-1.5 rounded-md text-[12px] font-medium inline-flex items-center gap-1.5"
                                            style="background-color:#7c3aed;color:#fff;border:1px solid #6d28d9">
                                        <i data-lucide="user-check" class="w-3.5 h-3.5"></i>
                                        Restaurar <?php echo (int)$diag['orphan_assignments']; ?> en Mis Prospectos
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php if ($diag['orphan_assignments'] > 0): ?>
                                <form hx-post="<?php echo s(gpc_url('gpc_dashboard', ['action' => 'cleanup_orphans'])); ?>"
                                      hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar las asignaciones huérfanas y el historial huérfano? Esta acción no afecta a prospectos existentes.">
                                    <button class="px-3 py-1.5 rounded-md text-[12px] font-medium inline-flex items-center gap-1.5"
                                            style="background-color:transparent;color:#fb7185;border:1px solid #fb718566">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                        Limpiar asignaciones huérfanas
                                    </button>
                                </form>
                            <?php endif; ?>
                            <a href="<?php echo s(gpc_url('gpc_prospects', ['section' => 'ALL'])); ?>"
                               hx-get="<?php echo s(gpc_url('gpc_prospects', ['section' => 'ALL'])); ?>"
                               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                               class="px-3 py-1.5 rounded-md text-[12px]"
                               style="background-color:transparent;color:#e2e8f0;border:1px solid #2d2d44">
                                Ver lista de prospectos
                            </a>
                        </div>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <!-- ── Fila 1 · KPI cards ──────────────────────────────────────────── -->
        <section class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <?php
            $kpiCards = [
                ['Leads Totales',     (int)$kpis['total'],     '',  'users',            '#3b82f6', gpc_url('gpc_prospects', ['section' => 'ALL'])],
                ['En Seguimiento',    (int)$kpis['active'],    '',  'arrow-left-right', '#7c3aed', gpc_url('gpc_prospects', ['section' => 'FOLLOWUP'])],
                ['Clientes Cerrados', (int)$kpis['converted'], '',  'check-circle',     '#10b981', gpc_url('gpc_prospects', ['section' => 'CLIENTS'])],
                ['Conversión',        (int)$kpis['conv_pct'],  '%', 'bar-chart-2',      '#f59e0b', gpc_url('gpc_prospects', ['section' => 'CLIENTS'])],
            ];
            foreach ($kpiCards as [$kLabel, $kValue, $kSuffix, $kIcon, $kColor, $kUrl]): ?>
            <a href="<?php echo s($kUrl); ?>" hx-get="<?php echo s($kUrl); ?>" hx-target="#main-content" style="background-color:#1a1a2e;border:1px solid #2d2d44;border-radius:12px;padding:16px;" class="flex items-start gap-3 transition hover:border-tertiary/50">
                <span class="w-10 h-10 rounded-lg flex items-center justify-center shrink-0"
                      style="background-color:<?php echo s($kColor); ?>">
                    <i data-lucide="<?php echo s($kIcon); ?>" class="w-5 h-5" style="color:#fff"></i>
                </span>
                <div class="min-w-0">
                    <p class="text-2xl font-display font-bold leading-tight" style="color:#ffffff"
                       data-gpc-countup="<?php echo $kValue; ?>" data-gpc-suffix="<?php echo s($kSuffix); ?>">0<?php echo s($kSuffix); ?></p>
                    <p class="text-[11px] mt-0.5" style="color:#9ca3af"><?php echo s($kLabel); ?></p>
                </div>
            </a>
            <?php endforeach; ?>
        </section>

        <!-- ── Fila 2 · Embudo de ventas + Tasa de respuesta ───────────────── -->
        <section class="grid grid-cols-1 lg:grid-cols-5 gap-3">
            <div class="lg:col-span-3" style="background-color:#1a1a2e;border:1px solid #2d2d44;border-radius:12px;padding:16px;">
                <h3 class="text-sm font-display font-bold" style="color:#ffffff">Embudo de ventas</h3>
                <p class="text-[11px] mt-0.5" style="color:#9ca3af">Distribución de prospectos por etapa de venta</p>
                <div id="gpc-dash-funnel" class="mt-2" style="min-height:280px;"></div>
            </div>
            <div class="lg:col-span-2" style="background-color:#1a1a2e;border:1px solid #2d2d44;border-radius:12px;padding:16px;">
                <h3 class="text-sm font-display font-bold" style="color:#ffffff">Tasa de respuesta</h3>
                <p class="text-[11px] mt-0.5" style="color:#9ca3af">Análisis cualitativo del estado de contacto</p>
                <div id="gpc-dash-response" class="mt-2" style="min-height:280px;"></div>
            </div>
        </section>

        <!-- ── Fila 3 · Tareas de seguimiento de hoy ───────────────────────── -->
        <section style="background-color:#1a1a2e;border:1px solid #2d2d44;border-radius:12px;padding:16px;">
            <div class="flex items-center justify-between gap-2 mb-3">
                <div>
                    <h3 class="text-sm font-display font-bold" style="color:#ffffff">Tareas de seguimiento de hoy</h3>
                    <p class="text-[11px] mt-0.5" style="color:#9ca3af">Prospectos asignados a ti con acción vencida o prevista para hoy</p>
                </div>
                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold shrink-0"
                      style="background-color:#7c3aed;color:#fff;">
                    <?php echo (int)$pendingToday; ?> pendiente<?php echo $pendingToday === 1 ? '' : 's'; ?>
                </span>
            </div>
            <?php if ($myDay !== null): ?>
                <div class="grid grid-cols-2 md:grid-cols-5 gap-2 mb-3">
                    <?php foreach ([
                        ['Asignados',           (int)$myDay['assigned'],  '#7c3aed'],
                        ['Vencidos',            (int)$myDay['overdue'],   '#ef4444'],
                        ['Hoy',                 (int)$myDay['due_today'], '#f59e0b'],
                        ['Próx. 7d',            (int)$myDay['next_7d'],   '#3b82f6'],
                        ['Sin contacto >14d',   (int)$myDay['stale_14d'], '#64748b'],
                    ] as [$mLab, $mVal, $mCol]): ?>
                    <div style="background-color:#13132280;border:1px solid #2d2d44;border-radius:8px;padding:8px;" class="text-center">
                        <p class="text-lg font-display font-bold leading-none" style="color:<?php echo s($mCol); ?>"><?php echo $mVal; ?></p>
                        <p class="text-[10px] mt-1" style="color:#9ca3af"><?php echo s($mLab); ?></p>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($myDay !== null && $myDay['urgent']): ?>
                <div class="space-y-1.5">
                    <?php foreach ($myDay['urgent'] as $r):
                        $d = (string)($r['next_action_date'] ?? '');
                        $isOver = $d && $d < date('Y-m-d');
                    ?>
                        <div class="flex items-center gap-1.5 px-2.5 py-2 rounded-md"
                             style="background-color:#13132280;border:1px solid <?php echo $isOver ? '#ef444455' : '#2d2d44'; ?>;">
                            <a href="<?php echo s(gpc_url('gpc_prospects', ['mode'=>'detail','id'=>$r['id']])); ?>"
                               hx-get="<?php echo s(gpc_url('gpc_prospects', ['mode'=>'detail','id'=>$r['id']])); ?>"
                               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                               class="flex items-center gap-2 min-w-0 flex-1 hover:opacity-75 transition-opacity">
                                <span class="w-1.5 h-1.5 rounded-full shrink-0" style="background-color: <?php echo s((string)($r['sector_color'] ?? '#94a3b8')); ?>"></span>
                                <span class="text-[12px] font-semibold truncate min-w-0 flex-1" style="color:#ffffff"><?php echo s((string)$r['name']); ?></span>
                                <?php if (!empty($r['sector_name'])): ?>
                                    <span class="text-[10px] hidden md:inline" style="color:#9ca3af"><?php echo s((string)$r['sector_name']); ?></span>
                                <?php endif; ?>
                                <span class="px-1.5 py-0.5 rounded text-[10px] border <?php echo gpc_lead_score_classes((string)$r['lead_score']); ?>">
                                    <?php echo s(gpc_lead_score_label((string)$r['lead_score'])); ?>
                                </span>
                                <span class="text-[10px] font-bold" style="color:<?php echo $isOver ? '#fb7185' : '#9ca3af'; ?>">
                                    <?php echo s($d ?: 'sin fecha'); ?>
                                </span>
                            </a>
                            <div class="flex items-center gap-1 shrink-0">
                                <button type="button"
                                        id="gpc-replied-btn-<?php echo (int)$r['id']; ?>"
                                        onclick="gpcOpenRepliedPopup(<?php echo (int)$r['id']; ?>)"
                                        class="px-2 py-1 rounded text-[10px] font-medium text-white transition-colors whitespace-nowrap"
                                        style="background:#64748b;border:1px solid #475569">
                                    Respondido
                                </button>
                                <button type="button"
                                        onclick="gpcOpenDashPopup(<?php echo (int)$r['id']; ?>, 'services')"
                                        class="px-2 py-1 rounded text-[10px] font-medium text-white transition-colors whitespace-nowrap"
                                        style="background:#8b5cf6;border:1px solid #7c3aed">
                                    Servicios
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-[13px] py-4 text-center" style="color:#9ca3af">
                    No tienes tareas de seguimiento pendientes para hoy. 🎉
                </p>
            <?php endif; ?>
        </section>

        <!-- ── Bloque IA (opcional) ────────────────────────────────────────── -->
        <section style="background-color:#1a1a2e;border:1px solid #2d2d44;border-radius:12px;padding:16px;">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-[10px] label-mono uppercase tracking-widest" style="color:#a78bfa">Resumen IA · opcional</p>
                    <h3 class="text-base font-display font-bold mt-1" style="color:#ffffff">Resumen del periodo en lenguaje natural</h3>
                    <p class="text-[12px] mt-1" style="color:#9ca3af">
                        <?php if ($aiSummaryEnabled): ?>
                            Disponible. Genera un párrafo con los hitos del mes (alta de prospectos, sector dominante, movimientos a seguimiento y conversiones).
                        <?php else: ?>
                            Activa esta función en <a href="<?php echo s(gpc_url('gpc_config')); ?>" hx-get="<?php echo s(gpc_url('gpc_config')); ?>" hx-target="#main-content" style="color:#a78bfa" class="underline">Configuración → IA</a> para que el sistema redacte el resumen automáticamente.
                        <?php endif; ?>
                    </p>
                </div>
                <?php if ($aiSummaryEnabled): ?>
                    <button type="button"
                            hx-post="<?php echo s(gpc_url('gpc_dashboard', ['action' => 'ai_summary'])); ?>"
                            hx-target="#gpc-ai-summary-box" hx-swap="innerHTML"
                            class="px-3 py-1.5 rounded-md text-[12px] inline-flex items-center gap-1.5"
                            style="background-color:#7c3aed;color:#fff;border:1px solid #6d28d9">
                        <i data-lucide="sparkles" class="w-3.5 h-3.5"></i>
                        Generar resumen
                    </button>
                <?php endif; ?>
            </div>
            <div id="gpc-ai-summary-box" class="mt-3 text-[13px]" style="color:#e2e8f0"></div>
        </section>

    </div>
</div>

<!-- ── Popups de acciones rápidas del dashboard ──────────────────────────────── -->

<!-- Popup "Respondido" (Sí / No) -->
<div id="gpc-replied-popup"
     style="display:none;position:fixed;inset:0;z-index:9999;align-items:center;justify-content:center;background:rgba(0,0,0,0.45);"
     onclick="if(event.target===this)gpcCloseRepliedPopup()">
    <div style="background:#fff;border-radius:0.75rem;padding:1.5rem;width:min(420px,92vw);box-shadow:0 20px 60px rgba(0,0,0,0.2);">
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-sm font-display font-bold text-primary">¿Ha respondido el prospecto?</h3>
            <button type="button" onclick="gpcCloseRepliedPopup()"
                    style="width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:18px;color:#64748b;border:none;background:transparent;cursor:pointer">&times;</button>
        </div>
        <!-- Paso 1: Sí / No -->
        <div id="gpc-replied-step1">
            <p class="text-[12px] text-secondary mb-4">Selecciona si el prospecto te ha respondido o no.</p>
            <div class="flex gap-3">
                <button type="button" onclick="gpcRepliedYes()"
                        style="flex:1;padding:0.6rem;border-radius:0.5rem;background:#14b8a6;border:1px solid #0d9488;color:#fff;font-size:13px;font-weight:600;cursor:pointer">
                    Sí, ha respondido
                </button>
                <button type="button" onclick="gpcRepliedNo()"
                        style="flex:1;padding:0.6rem;border-radius:0.5rem;background:#ef4444;border:1px solid #dc2626;color:#fff;font-size:13px;font-weight:600;cursor:pointer">
                    No ha respondido
                </button>
            </div>
        </div>
        <!-- Paso 2: añadir nota (solo si Sí) -->
        <div id="gpc-replied-step2" style="display:none">
            <label for="gpc-replied-note" class="<?= s(ui_field_label_classes('md')) ?>">¿Qué te ha dicho? <span class="opacity-60">(opcional)</span></label>
            <textarea id="gpc-replied-note" rows="3" placeholder="Escribe lo que te respondió…"
                      class="<?= s(ui_field_classes('textarea', 'md')) ?> resize-y mb-2"></textarea>
            <p id="gpc-replied-err" style="font-size:11px;color:#dc2626;min-height:1rem;margin-bottom:0.5rem"></p>
            <div style="display:flex;gap:0.5rem;justify-content:flex-end">
                <button type="button" onclick="gpcCloseRepliedPopup()"
                        style="padding:0.4rem 0.9rem;border-radius:0.4rem;border:1px solid #cbd5e1;background:#fff;font-size:12px;color:#64748b;cursor:pointer">Cancelar</button>
                <button type="button" id="gpc-replied-save-btn" onclick="gpcSubmitReplied()"
                        style="padding:0.4rem 0.9rem;border-radius:0.4rem;background:#14b8a6;border:1px solid #0d9488;color:#fff;font-size:12px;font-weight:600;cursor:pointer">Guardar</button>
            </div>
        </div>
    </div>
</div>

<!-- Popup genérico (servicios) -->
<div id="gpc-dash-popup"
     style="display:none;position:fixed;inset:0;z-index:9999;align-items:center;justify-content:center;background:rgba(0,0,0,0.45);"
     onclick="if(event.target===this)gpcCloseDashPopup()">
    <div style="background:#fff;border-radius:0.75rem;padding:1.5rem;width:min(460px,92vw);box-shadow:0 20px 60px rgba(0,0,0,0.2);">
        <div class="flex items-center justify-between mb-2">
            <h3 id="gpc-dash-popup-title" class="text-sm font-display font-bold text-primary"></h3>
            <button type="button" onclick="gpcCloseDashPopup()"
                    style="width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:18px;color:#64748b;border:none;background:transparent;cursor:pointer">&times;</button>
        </div>
        <p id="gpc-dash-popup-desc" class="text-[12px] text-secondary mb-3"></p>
        <label for="gpc-dash-popup-text" class="<?= s(ui_field_label_classes('md')) ?>">Detalle de interés</label>
        <textarea id="gpc-dash-popup-text" rows="4" placeholder="Escribe aquí…"
                  class="<?= s(ui_field_classes('textarea', 'md')) ?> resize-y mb-2"
                  oninput="document.getElementById('gpc-dash-popup-err').textContent=''"></textarea>
        <p id="gpc-dash-popup-err" style="font-size:11px;color:#dc2626;min-height:1rem;margin-bottom:0.5rem"></p>
        <div style="display:flex;gap:0.5rem;justify-content:flex-end">
            <button type="button" onclick="gpcCloseDashPopup()"
                    style="padding:0.4rem 0.9rem;border-radius:0.4rem;border:1px solid #cbd5e1;background:#fff;font-size:12px;color:#64748b;cursor:pointer">Cancelar</button>
            <button type="button" id="gpc-dash-popup-btn"
                    style="padding:0.4rem 0.9rem;border-radius:0.4rem;color:#fff;font-size:12px;font-weight:600;cursor:pointer"
                    onclick="gpcSubmitDashPopup()">Guardar</button>
        </div>
    </div>
</div>

<div id="gpc-dash-toast"
     style="display:none;position:fixed;bottom:1.5rem;right:1.5rem;z-index:10000;background:#10b981;color:#fff;padding:0.65rem 1.1rem;border-radius:0.5rem;font-size:13px;box-shadow:0 4px 16px rgba(0,0,0,0.15);">
</div>
<script data-fragment-script="gestion-prospectos-clientes-dashboard-1">
(function(){
    // NOTE: URLs use json_encode (not s/htmlspecialchars) to avoid &amp; inside JS strings.
    var URL_REPLY    = <?php echo json_encode(gpc_url('gpc_prospects', ['action' => 'prospect_reply'])); ?>;
    var URL_SERVICES = <?php echo json_encode(gpc_url('gpc_prospects', ['action' => 'prospect_services'])); ?>;

    var _rId = 0; // prospect id for replied popup

    // ── Toast helper ─────────────────────────────────────────────────────────
    function showToast(msg, ok) {
        var t = document.getElementById('gpc-dash-toast');
        if (!t) return;
        t.textContent = msg;
        t.style.background = ok === false ? '#ef4444' : '#10b981';
        t.style.display = 'block';
        setTimeout(function(){ t.style.display = 'none'; }, 3000);
    }

    // ── Helpers localStorage para estado respondido ───────────────────────────
    function gpcApplyReplyBtn(btn, state) {
        if (!btn) return;
        if (state === 'yes') {
            btn.style.background = '#14b8a6'; btn.style.borderColor = '#0d9488';
            btn.textContent = 'Respondió ✓';
        } else if (state === 'no') {
            btn.style.background = '#ef4444'; btn.style.borderColor = '#dc2626';
            btn.textContent = 'No respondió';
        }
    }
    function gpcSetReplyState(id, state) {
        try { localStorage.setItem('gpcReplied_' + id, state); } catch(e){}
        gpcApplyReplyBtn(document.getElementById('gpc-replied-btn-' + id), state);
    }
    function gpcApplyStoredReplyStates() {
        try {
            document.querySelectorAll('[id^="gpc-replied-btn-"]').forEach(function(btn) {
                var id = btn.id.replace('gpc-replied-btn-', '');
                var state = localStorage.getItem('gpcReplied_' + id);
                if (state) gpcApplyReplyBtn(btn, state);
            });
        } catch(e) {}
    }

    // ── Popup "Respondido" ────────────────────────────────────────────────────
    window.gpcOpenRepliedPopup = function(id) {
        _rId = id;
        document.getElementById('gpc-replied-step1').style.display = 'block';
        document.getElementById('gpc-replied-step2').style.display = 'none';
        document.getElementById('gpc-replied-note').value = '';
        document.getElementById('gpc-replied-err').textContent = '';
        document.getElementById('gpc-replied-popup').style.display = 'flex';
    };
    window.gpcCloseRepliedPopup = function() {
        var p = document.getElementById('gpc-replied-popup');
        if (p) p.style.display = 'none';
    };
    window.gpcRepliedYes = function() {
        document.getElementById('gpc-replied-step1').style.display = 'none';
        document.getElementById('gpc-replied-step2').style.display = 'block';
        setTimeout(function(){ document.getElementById('gpc-replied-note').focus(); }, 40);
    };
    window.gpcRepliedNo = function() {
        gpcCloseRepliedPopup();
        var fd = new FormData();
        fd.append('id', _rId);
        fd.append('note', 'No ha respondido');
        var savedId = _rId;
        fetch(URL_REPLY, { method: 'POST', body: fd })
            .then(function(r){ return r.text(); })
            .then(function(raw) {
                try {
                    var data = JSON.parse(raw);
                    if (data && data.ok) gpcSetReplyState(savedId, 'no');
                    showToast(data && data.ok ? 'Sin respuesta registrado.' : (data.error || 'Error'), data && data.ok);
                } catch(je) {
                    gpcSetReplyState(savedId, 'no');
                    showToast('Sin respuesta registrado.', true);
                }
            })
            .catch(function(){ showToast('Error de red.', false); });
    };
    window.gpcSubmitReplied = function() {
        var note = document.getElementById('gpc-replied-note').value.trim();
        var btn  = document.getElementById('gpc-replied-save-btn');
        btn.textContent = 'Guardando…'; btn.disabled = true;
        var fd = new FormData();
        fd.append('id', _rId);
        fd.append('note', note || 'Ha respondido');
        var savedId = _rId;
        fetch(URL_REPLY, { method: 'POST', body: fd })
            .then(function(r){ return r.text(); })
            .then(function(raw) {
                try {
                    var data = JSON.parse(raw);
                    btn.textContent = 'Guardar'; btn.disabled = false;
                    if (data && data.ok) {
                        gpcSetReplyState(savedId, 'yes');
                        gpcCloseRepliedPopup();
                        showToast(data.message || 'Respuesta registrada.');
                    } else {
                        var errEl = document.getElementById('gpc-replied-err');
                        if (errEl) errEl.textContent = (data && data.error) ? data.error : 'Error desconocido.';
                    }
                } catch(je) {
                    btn.textContent = 'Guardar'; btn.disabled = false;
                    gpcSetReplyState(savedId, 'yes');
                    gpcCloseRepliedPopup();
                    showToast('Respuesta registrada.');
                }
            })
            .catch(function(e){
                try { btn.textContent = 'Guardar'; btn.disabled = false; } catch(e2){}
                var errEl = document.getElementById('gpc-replied-err');
                if (errEl) errEl.textContent = 'Red: ' + (e ? (e.message || String(e)) : 'sin conexión');
            });
    };

    // ── Popup genérico (servicios) ────────────────────────────────────────────
    var _p = { id: 0, kind: '' };
    var CFG = {
        services: {
            title: '¿Qué servicios quiere?',
            desc:  'Escribe los servicios en los que está interesado.',
            color: '#8b5cf6',
            field: 'services',
            url:   URL_SERVICES
        }
    };
    window.gpcOpenDashPopup = function(id, kind) {
        var cfg = CFG[kind]; if (!cfg) return;
        _p = { id: id, kind: kind };
        document.getElementById('gpc-dash-popup-title').textContent = cfg.title;
        document.getElementById('gpc-dash-popup-desc').textContent  = cfg.desc;
        document.getElementById('gpc-dash-popup-btn').style.background = cfg.color;
        document.getElementById('gpc-dash-popup-btn').style.borderColor = cfg.color;
        document.getElementById('gpc-dash-popup-text').value = '';
        document.getElementById('gpc-dash-popup-err').textContent = '';
        document.getElementById('gpc-dash-popup').style.display = 'flex';
        setTimeout(function(){ document.getElementById('gpc-dash-popup-text').focus(); }, 60);
    };
    window.gpcCloseDashPopup = function() {
        var p = document.getElementById('gpc-dash-popup');
        if (p) p.style.display = 'none';
    };
    window.gpcSubmitDashPopup = function() {
        var cfg = CFG[_p.kind]; if (!cfg) return;
        var text = document.getElementById('gpc-dash-popup-text').value.trim();
        if (!text) { document.getElementById('gpc-dash-popup-err').textContent = 'El campo no puede estar vacío.'; return; }
        var btn = document.getElementById('gpc-dash-popup-btn');
        btn.textContent = 'Guardando…'; btn.disabled = true;
        var fd = new FormData(); fd.append('id', _p.id); fd.append(cfg.field, text);
        fetch(cfg.url, { method: 'POST', body: fd })
            .then(function(r){ return r.text(); })
            .then(function(raw) {
                try {
                    var data = JSON.parse(raw);
                    btn.textContent = 'Guardar'; btn.disabled = false;
                    if (data && data.ok) {
                        gpcCloseDashPopup();
                        showToast(data.message || 'Guardado.');
                    } else {
                        var errEl = document.getElementById('gpc-dash-popup-err');
                        if (errEl) errEl.textContent = (data && data.error) ? data.error : 'Error desconocido.';
                    }
                } catch(je) {
                    // Servidor legacy: devuelve HTML en vez de JSON → asumir éxito
                    btn.textContent = 'Guardar'; btn.disabled = false;
                    gpcCloseDashPopup();
                    showToast('Guardado.');
                }
            })
            .catch(function(e) {
                console.error('gpcSubmitDashPopup fetch error:', e);
                try { btn.textContent = 'Guardar'; btn.disabled = false; } catch(e2){}
                var errEl = document.getElementById('gpc-dash-popup-err');
                if (errEl) errEl.textContent = 'Error de red. Intenta de nuevo.';
            });
    };

    document.addEventListener('keydown', function(e){
        if (e.key === 'Escape') { gpcCloseDashPopup(); gpcCloseRepliedPopup(); }
    });
    gpcApplyStoredReplyStates();
})();
</script>
<script data-fragment-script="gpc-dash-charts">
(function(){
    var FUNNEL   = <?php echo $funnelChart; ?>;
    var RESPONSE = <?php echo $responseChart; ?>;

    // ── Animación count-up de los KPI (0 → valor en ~600ms) ──────────────────
    function runCountUp() {
        document.querySelectorAll('[data-gpc-countup]').forEach(function(el) {
            if (el.getAttribute('data-gpc-countup-done')) return;
            el.setAttribute('data-gpc-countup-done', '1');
            var target = parseInt(el.getAttribute('data-gpc-countup'), 10) || 0;
            var suffix = el.getAttribute('data-gpc-suffix') || '';
            var dur = 600, start = null;
            function step(ts) {
                if (!start) start = ts;
                var p = Math.min((ts - start) / dur, 1);
                el.textContent = Math.round(target * p) + suffix;
                if (p < 1) requestAnimationFrame(step);
            }
            requestAnimationFrame(step);
        });
    }

    // ── Render con Apache ECharts ─────────────────────────────────────────────
    function renderECharts() {
        if (!window.CRMECharts || typeof window.CRMECharts.render !== 'function') return false;
        var funnelEl = document.getElementById('gpc-dash-funnel');
        var respEl   = document.getElementById('gpc-dash-response');
        if (funnelEl && !funnelEl.getAttribute('data-chart-mounted')) {
            funnelEl.setAttribute('data-chart-mounted', '1');
            window.CRMECharts.render(funnelEl, {
                chart: { type: 'bar', height: 280, background: 'transparent', toolbar: { show: false } },
                theme: { mode: 'dark' },
                series: [{ name: 'Prospectos', data: FUNNEL.values }],
                xaxis: { categories: FUNNEL.categories, labels: { style: { colors: '#9ca3af' } } },
                yaxis: { labels: { style: { colors: '#9ca3af' } } },
                plotOptions: { bar: { horizontal: true, borderRadius: 6, barHeight: '55%' } },
                dataLabels: { enabled: true, textAnchor: 'end', offsetX: 28, style: { colors: ['#ffffff'] } },
                colors: ['#6366f1'],
                grid: { borderColor: '#2d2d44' },
                tooltip: { theme: 'dark' }
            });
        }
        if (respEl && !respEl.getAttribute('data-chart-mounted')) {
            respEl.setAttribute('data-chart-mounted', '1');
            window.CRMECharts.render(respEl, {
                chart: { type: 'donut', height: 280, background: 'transparent' },
                theme: { mode: 'dark' },
                series: RESPONSE.values,
                labels: RESPONSE.labels,
                colors: ['#7c3aed', '#3b82f6', '#f59e0b', '#10b981', '#ef4444'],
                legend: { position: 'right', labels: { colors: '#e2e8f0' } },
                stroke: { colors: ['#1a1a2e'] },
                dataLabels: { enabled: true },
                tooltip: { theme: 'dark' }
            });
        }
        return true;
    }

    function init() {
        runCountUp();
        if (!renderECharts()) window.setTimeout(init, 120);
    }

    init();
})();
</script>
<?php echo gpc_enter_to_next_script(); ?>
