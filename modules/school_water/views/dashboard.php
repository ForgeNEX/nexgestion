<?php

declare(strict_types=1);

/** @var PDO $pdo */
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$metrics = ['places' => 0, 'sessions_today' => 0, 'pending_attendance' => 0, 'open_incidents' => 0, 'availability_alerts' => 0, 'justified_30d' => 0];
$ranking = $trend = $coverage = $staff = [];
$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));
try {
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    $metrics['places'] = (int) $pdo->query("SELECT COALESCE(SUM(CASE WHEN g.capacity > COALESCE(x.enrolled, 0) THEN g.capacity - COALESCE(x.enrolled, 0) ELSE 0 END), 0) FROM mod_water_groups g LEFT JOIN (SELECT group_id, COUNT(*) AS enrolled FROM mod_water_enrollments WHERE status = 'active' AND (ends_on IS NULL OR ends_on >= CURRENT_DATE) GROUP BY group_id) x ON x.group_id = g.id WHERE g.status = 'active'")->fetchColumn();
    $sessionMetric = $pdo->prepare("SELECT COUNT(*) AS sessions_today, COALESCE(SUM(CASE WHEN s.starts_at <= CURRENT_TIMESTAMP THEN (SELECT COUNT(*) FROM mod_water_enrollments e WHERE e.group_id = s.group_id AND e.status = 'active' AND e.starts_on <= DATE(s.starts_at) AND (e.ends_on IS NULL OR e.ends_on >= DATE(s.starts_at))) - (SELECT COUNT(*) FROM mod_water_session_attendance a WHERE a.session_id = s.id) ELSE 0 END), 0) AS pending FROM mod_water_sessions s WHERE s.status = 'scheduled' AND s.starts_at >= :today AND s.starts_at < :tomorrow");
    $sessionMetric->execute([':today' => $today . ' 00:00:00', ':tomorrow' => $tomorrow . ' 00:00:00']);
    $sessionRow = $sessionMetric->fetch(PDO::FETCH_ASSOC) ?: [];
    $metrics['sessions_today'] = (int) ($sessionRow['sessions_today'] ?? 0);
    $metrics['pending_attendance'] = max(0, (int) ($sessionRow['pending'] ?? 0));
    $metrics['open_incidents'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_water_operational_incidents WHERE status IN ('abierta', 'en_progreso')")->fetchColumn();
    $justifiedSql = $driver === 'sqlite'
        ? "SELECT COUNT(*) FROM mod_water_session_attendance a INNER JOIN mod_water_sessions s ON s.id = a.session_id WHERE a.attendance_status = 'justificada' AND s.starts_at >= datetime('now', '-30 days')"
        : "SELECT COUNT(*) FROM mod_water_session_attendance a INNER JOIN mod_water_sessions s ON s.id = a.session_id WHERE a.attendance_status = 'justificada' AND s.starts_at >= CURRENT_TIMESTAMP - INTERVAL 30 DAY";
    $metrics['justified_30d'] = (int) $pdo->query($justifiedSql)->fetchColumn();

    $alerts = $pdo->prepare("SELECT COUNT(*) FROM mod_water_sessions s WHERE s.status = 'scheduled' AND s.starts_at >= CURRENT_TIMESTAMP AND s.starts_at < :until_at AND NOT EXISTS (SELECT 1 FROM mod_water_teacher_availability av WHERE av.user_id = s.teacher_user_id AND av.is_active = 1 AND av.day_of_week = :dummy)");
    if ($driver === 'sqlite') {
        $alerts = $pdo->prepare("SELECT COUNT(*) FROM mod_water_sessions s WHERE s.status = 'scheduled' AND s.starts_at >= CURRENT_TIMESTAMP AND s.starts_at < :until_at AND NOT EXISTS (SELECT 1 FROM mod_water_teacher_availability av WHERE av.user_id = s.teacher_user_id AND av.is_active = 1 AND av.day_of_week = CAST(strftime('%w', s.starts_at) AS INTEGER) AND av.valid_from <= DATE(s.starts_at) AND (av.valid_until IS NULL OR av.valid_until >= DATE(s.starts_at)) AND av.start_time <= TIME(s.starts_at) AND av.end_time >= TIME(s.ends_at))");
        $alerts->execute([':until_at' => date('Y-m-d H:i:s', strtotime('+14 days'))]);
    } else {
        $alerts = $pdo->prepare("SELECT COUNT(*) FROM mod_water_sessions s WHERE s.status = 'scheduled' AND s.starts_at >= CURRENT_TIMESTAMP AND s.starts_at < :until_at AND NOT EXISTS (SELECT 1 FROM mod_water_teacher_availability av WHERE av.user_id = s.teacher_user_id AND av.is_active = 1 AND av.day_of_week = WEEKDAY(s.starts_at) + 1 AND av.valid_from <= DATE(s.starts_at) AND (av.valid_until IS NULL OR av.valid_until >= DATE(s.starts_at)) AND av.start_time <= TIME(s.starts_at) AND av.end_time >= TIME(s.ends_at))");
        $alerts->execute([':until_at' => date('Y-m-d H:i:s', strtotime('+14 days'))]);
    }
    $metrics['availability_alerts'] = (int) $alerts->fetchColumn();

    $rankingSql = $driver === 'sqlite'
        ? "SELECT a.student_id, COUNT(*) AS absences, SUM(CASE WHEN a.attendance_status = 'justificada' THEN 1 ELSE 0 END) AS justified, COUNT(DISTINCT s.group_id) AS affected_groups, MAX(s.starts_at) AS last_absence FROM mod_water_session_attendance a INNER JOIN mod_water_sessions s ON s.id = a.session_id WHERE a.attendance_status IN ('falta', 'justificada') AND s.starts_at >= datetime('now', '-60 days') GROUP BY a.student_id HAVING COUNT(*) >= 2 ORDER BY absences DESC, last_absence DESC LIMIT 50"
        : "SELECT a.student_id, COUNT(*) AS absences, SUM(CASE WHEN a.attendance_status = 'justificada' THEN 1 ELSE 0 END) AS justified, COUNT(DISTINCT s.group_id) AS affected_groups, MAX(s.starts_at) AS last_absence FROM mod_water_session_attendance a INNER JOIN mod_water_sessions s ON s.id = a.session_id WHERE a.attendance_status IN ('falta', 'justificada') AND s.starts_at >= CURRENT_TIMESTAMP - INTERVAL 60 DAY GROUP BY a.student_id HAVING COUNT(*) >= 2 ORDER BY absences DESC, last_absence DESC LIMIT 50";
    $trendSql = $driver === 'sqlite'
        ? "SELECT DATE(s.starts_at) AS day, COUNT(*) AS absences, SUM(CASE WHEN a.attendance_status = 'justificada' THEN 1 ELSE 0 END) AS justified FROM mod_water_session_attendance a INNER JOIN mod_water_sessions s ON s.id = a.session_id WHERE a.attendance_status IN ('falta', 'justificada') AND s.starts_at >= datetime('now', '-30 days') GROUP BY DATE(s.starts_at) ORDER BY day"
        : "SELECT DATE(s.starts_at) AS day, COUNT(*) AS absences, SUM(CASE WHEN a.attendance_status = 'justificada' THEN 1 ELSE 0 END) AS justified FROM mod_water_session_attendance a INNER JOIN mod_water_sessions s ON s.id = a.session_id WHERE a.attendance_status IN ('falta', 'justificada') AND s.starts_at >= CURRENT_TIMESTAMP - INTERVAL 30 DAY GROUP BY DATE(s.starts_at) ORDER BY day";
    $coverageSql = $driver === 'sqlite'
        ? "SELECT g.id, g.name, g.capacity, COUNT(DISTINCT e.id) AS enrolled, COUNT(DISTINCT s.id) AS sessions_14d FROM mod_water_groups g LEFT JOIN mod_water_enrollments e ON e.group_id = g.id AND e.status = 'active' AND (e.ends_on IS NULL OR e.ends_on >= DATE('now')) LEFT JOIN mod_water_sessions s ON s.group_id = g.id AND s.status = 'scheduled' AND s.starts_at >= CURRENT_TIMESTAMP AND s.starts_at < datetime('now', '+14 days') WHERE g.status = 'active' GROUP BY g.id, g.name, g.capacity ORDER BY g.name"
        : "SELECT g.id, g.name, g.capacity, COUNT(DISTINCT e.id) AS enrolled, COUNT(DISTINCT s.id) AS sessions_14d FROM mod_water_groups g LEFT JOIN mod_water_enrollments e ON e.group_id = g.id AND e.status = 'active' AND (e.ends_on IS NULL OR e.ends_on >= CURRENT_DATE) LEFT JOIN mod_water_sessions s ON s.group_id = g.id AND s.status = 'scheduled' AND s.starts_at >= CURRENT_TIMESTAMP AND s.starts_at < CURRENT_TIMESTAMP + INTERVAL 14 DAY WHERE g.status = 'active' GROUP BY g.id, g.name, g.capacity ORDER BY g.name";
    $ranking = $pdo->query($rankingSql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $trend = $pdo->query($trendSql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $coverage = $pdo->query($coverageSql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $staff = $pdo->query("SELECT id, name FROM users WHERE status = 'active' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    error_log('school_water dashboard error: ' . $e->getMessage());
}
$rankingJson = json_encode($ranking, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '[]';
$maxTrend = 1;
foreach ($trend as $trendRow) $maxTrend = max($maxTrend, (int) ($trendRow['absences'] ?? 0));
$moduleHeroTitle = 'Coordinación de natación';
$moduleHeroDescription = 'Plazas, sesiones, asistencia pendiente, disponibilidad e incidencias. Sin contactos, pagos ni motivos de ausencia.';
require __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="mt-5 space-y-5" data-ds-dashboard="1">
    <?php if ($flash): ?>
        <?php $feedbackOk = (bool) ($flash['ok'] ?? false); $feedbackMessage = (string) (($flash['message'] ?? '') ?: ($flash['error'] ?? '')); ?>
        <div
            data-action-feedback="1"
            data-feedback-type="<?php echo $feedbackOk ? 'success' : 'error'; ?>"
            data-feedback-message="<?php echo s($feedbackMessage); ?>"
            data-ds-component="badge"
            data-ds-accent="<?php echo $feedbackOk ? 'success' : 'danger'; ?>"
            data-ds-accent-role="indicator"
            role="<?php echo $feedbackOk ? 'status' : 'alert'; ?>"
            aria-live="<?php echo $feedbackOk ? 'polite' : 'assertive'; ?>"
            class="rounded-md border px-4 py-3 text-sm"
        ><?php echo s($feedbackMessage); ?></div>
    <?php endif; ?>
    <?php $kpiDefinitions = [
        ['Plazas disponibles', 'places', 'router.php?view=water_grupos', 'success'],
        ['Sesiones hoy', 'sessions_today', 'router.php?view=water_agenda', 'info'],
        ['Asistencias pendientes', 'pending_attendance', 'router.php?view=water_agenda', 'warning'],
        ['Justificadas, 30 días', 'justified_30d', 'router.php?view=water_agenda', 'neutral'],
        ['Alertas disponibilidad', 'availability_alerts', 'router.php?view=water_agenda', 'attention'],
        ['Incidencias abiertas', 'open_incidents', 'router.php?view=water_incidencias', 'danger'],
    ]; ?>
    <div id="water-coordination-dashboard-layout" data-ds-component="dashboard-layout" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-6"><?php foreach ($kpiDefinitions as [$label, $key, $url, $accent]): ?><a href="<?php echo s($url); ?>" hx-get="<?php echo s($url); ?>" hx-target="#main-content" data-ds-widget-kind="kpi" data-ds-accent="<?php echo s($accent); ?>" class="block rounded-lg border border-secondary/15 bg-surface p-4 transition hover:border-tertiary/30 hover:bg-neutral/20"><p class="label-mono text-[10px] text-secondary"><?php echo s($label); ?></p><p data-ds-accent-role="value" class="mt-2 text-3xl font-bold"><?php echo (int) $metrics[$key]; ?></p></a><?php endforeach; ?></div>
    <div class="grid gap-5 xl:grid-cols-3">
        <section data-ds-widget-kind="table" class="rounded-lg border border-secondary/15 bg-surface xl:col-span-2"><div class="border-b border-secondary/10 p-4"><h3 class="font-semibold text-primary">Patrones agregados de ausencia, 60 días</h3><p class="mt-1 text-xs text-secondary">Referencia operativa, sin identidad pública, contacto ni motivo.</p></div><div id="water-absence-ranking" data-core-select-engine="native" class="p-4"></div></section>
        <section data-ds-widget-kind="chart" class="rounded-lg border border-secondary/15 bg-surface p-4"><h3 class="font-semibold text-primary">Tendencia, 30 días</h3><div class="mt-4 space-y-2"><?php if (!$trend): ?><p class="text-sm text-secondary">Sin faltas registradas.</p><?php endif; ?><?php foreach ($trend as $row): ?><div><div class="flex justify-between text-xs text-secondary"><span><?php echo s((string) $row['day']); ?></span><span><?php echo (int) $row['absences']; ?> faltas, <?php echo (int) $row['justified']; ?> justificadas</span></div><div data-ds-component="progress" data-ds-accent="info" class="mt-1"><div data-ds-accent-role="indicator" style="width:<?php echo (int) round(((int) $row['absences'] / $maxTrend) * 100); ?>%"></div></div></div><?php endforeach; ?></div></section>
    </div>
    <section data-ds-widget-kind="health" class="rounded-lg border border-secondary/15 bg-surface p-4"><h3 class="font-semibold text-primary">Cobertura de grupos, próximos 14 días</h3><div class="mt-3 grid gap-3 md:grid-cols-2 xl:grid-cols-3"><?php foreach ($coverage as $row): ?><article class="rounded border border-secondary/10 p-3"><div class="flex justify-between gap-2"><strong class="text-sm text-primary"><?php echo s((string) $row['name']); ?></strong><span class="text-xs text-secondary"><?php echo (int) $row['enrolled']; ?>/<?php echo (int) $row['capacity']; ?></span></div><p class="mt-1 text-xs text-secondary"><?php echo (int) $row['sessions_14d']; ?> sesiones materializadas</p></article><?php endforeach; ?></div></section>
</div>
<script data-fragment-script="water-coordination-ranking">
(() => { const data=<?php echo $rankingJson; ?>; const staff=<?php echo json_encode($staff, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '[]'; ?>; const mount=()=>{const root=document.getElementById('water-absence-ranking');if(!root||!window.Tabulator||root.dataset.mounted==='1')return;root.dataset.mounted='1';const esc=(value)=>String(value??'').replace(/[&<>"']/g,(char)=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));const options=staff.map((user)=>`<option value="${Number(user.id)}">${esc(user.name)}</option>`).join('');new window.Tabulator(root,{data,layout:'fitColumns',responsiveLayout:'collapse',pagination:true,paginationSize:20,initialSort:[{column:'absences',dir:'desc'}],renderComplete:()=>window.CoreSelect?.mount(root),columns:[{title:'Referencia',field:'student_id',formatter:(cell)=>`Alumno #${Number(cell.getValue())}`,minWidth:130},{title:'Faltas',field:'absences',width:90,hozAlign:'center'},{title:'Justificadas',field:'justified',width:110,hozAlign:'center'},{title:'Grupos',field:'affected_groups',width:90,hozAlign:'center'},{title:'Último registro',field:'last_absence',minWidth:160},{title:'Seguimiento interno',field:'student_id',minWidth:260,headerSort:false,formatter:()=>`<div class="flex gap-1"><select data-role="assignee" data-core-select data-core-select-engine="native" class="min-w-0 flex-1 rounded border px-2 py-1 text-xs"><option value="">Responsable</option>${options}</select><button data-role="create" class="rounded bg-tertiary px-2 py-1 text-xs font-semibold text-white">Crear tarea</button></div>`,cellClick:(event,cell)=>{if(event.target?.dataset?.role!=='create'||!window.htmx)return;const assigneeControl=event.target.parentElement.querySelector('[data-role=assignee]');const assignee=window.CoreSelect?.getValue?window.CoreSelect.getValue(assigneeControl):assigneeControl?.value;if(!assignee)return;window.htmx.ajax('POST','router.php?view=water_coordinacion&action=create_attendance_followup_task',{target:'#main-content',swap:'innerHTML',values:{student_id:cell.getValue(),assigned_user_id:assignee}});}}]});};if(typeof window.Tabulator==='function')mount();else if(window.CRMAssetLoader)window.CRMAssetLoader.load('tabulator').then(mount).catch((error)=>console.error('[Natación] No se pudo cargar Tabulator.',error));})();
</script>
