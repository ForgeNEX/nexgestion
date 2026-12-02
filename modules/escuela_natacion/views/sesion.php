<?php
/** @var PDO $pdo */
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$sessionId = max(0, (int) ($_GET['session_id'] ?? 0));
$session = null;
$roster = [];
try {
    $sessionStmt = $pdo->prepare("SELECT s.id, s.starts_at, s.ends_at, s.status, g.name AS group_name, g.code AS group_code, u.name AS teacher_name FROM mod_swim_sessions s INNER JOIN mod_swim_groups g ON g.id = s.group_id LEFT JOIN users u ON u.id = COALESCE(s.teacher_user_id, g.teacher_user_id) WHERE s.id = :id");
    $sessionStmt->execute([':id' => $sessionId]);
    $session = $sessionStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($session) {
        $rosterStmt = $pdo->prepare("SELECT st.id AS student_id, st.first_name, st.last_name, st.age_years, a.attendance_status FROM mod_swim_enrollments e INNER JOIN mod_swim_students st ON st.id = e.student_id LEFT JOIN mod_swim_session_attendance a ON a.session_id = :session_id AND a.student_id = st.id WHERE e.group_id = (SELECT group_id FROM mod_swim_sessions WHERE id = :session_id_again) AND e.status = 'active' AND e.starts_on <= DATE((SELECT starts_at FROM mod_swim_sessions WHERE id = :session_id_date)) AND (e.ends_on IS NULL OR e.ends_on >= DATE((SELECT starts_at FROM mod_swim_sessions WHERE id = :session_id_end))) AND st.is_active = 1 ORDER BY st.first_name, st.last_name");
        $rosterStmt->execute([':session_id' => $sessionId, ':session_id_again' => $sessionId, ':session_id_date' => $sessionId, ':session_id_end' => $sessionId]);
        foreach ($rosterStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $surname = trim((string) ($row['last_name'] ?? ''));
            $roster[] = ['student_id' => (int) $row['student_id'], 'student' => trim((string) $row['first_name'] . ' ' . ($surname !== '' ? mb_substr($surname, 0, 1) . '.' : '')), 'age' => (int) ($row['age_years'] ?? 0), 'status' => (string) (($row['attendance_status'] ?? '') ?: 'pendiente')];
        }
    }
} catch (Throwable $e) { error_log('escuela_natacion session roster view error: ' . $e->getMessage()); }
$moduleHeroTitle = 'Pase de lista';
$moduleHeroDescription = $session ? ((string) $session['group_name'] . ' · ' . (string) $session['starts_at'] . ' · ' . (string) ($session['teacher_name'] ?? 'Sin profesor')) : 'Sesión no disponible.';
require __DIR__ . '/../../../views/partials/module_hero.php';
$rosterPayload = json_encode($roster, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
?>
<div id="swim-session-root" class="mt-5 space-y-4">
    <?php if ($flash): ?><?php $feedbackOk = (bool) ($flash['ok'] ?? false); $feedbackMessage = (string) (($flash['message'] ?? '') ?: ($flash['error'] ?? ($feedbackOk ? 'Asistencia actualizada.' : 'Error'))); ?><div data-action-feedback="1" data-feedback-type="<?php echo $feedbackOk ? 'success' : 'error'; ?>" data-feedback-message="<?php echo s($feedbackMessage); ?>" data-ds-component="badge" data-ds-accent="<?php echo $feedbackOk ? 'success' : 'danger'; ?>" data-ds-accent-role="indicator" role="<?php echo $feedbackOk ? 'status' : 'alert'; ?>" class="rounded-md border px-4 py-3 text-sm"><?php echo s($feedbackMessage); ?></div><?php endif; ?>
    <?php if (!$session): ?><div data-ds-component="badge" data-ds-accent="warning" data-ds-accent-role="indicator" role="status" class="rounded-lg border p-5 text-sm">No se encontró la sesión solicitada.</div><?php else: ?><section class="rounded-lg border border-secondary/15 bg-surface p-4"><p class="text-sm text-secondary">Se muestra solo el nombre necesario para el pase de lista, edad y estado. No se cargan contactos, pagador, tutela ni notas sensibles.</p><div id="swim-session-roster" class="mt-4"></div></section><a hx-get="router.php?view=natacion_agenda" hx-target="#main-content" href="router.php?view=natacion_agenda" class="inline-flex rounded-md border border-secondary/20 px-4 py-2 text-sm font-semibold text-primary">Volver a agenda</a><?php endif; ?>
</div>
<script data-fragment-script="swim-session-roster">
(() => { const data = <?php echo $rosterPayload; ?>; const sessionId = <?php echo $sessionId; ?>; const mount=()=>{const root=document.getElementById('swim-session-roster');if(!root||!window.Tabulator||root.dataset.mounted==='1')return;root.dataset.mounted='1';const label={presente:'Presente',falta:'Falta',justificada:'Justificada',tarde:'Tarde',pendiente:'Pendiente'};new window.Tabulator(root,{data,layout:'fitColumns',responsiveLayout:'collapse',placeholder:'No hay alumnos matriculados para esta sesión.',columns:[{title:'Alumno',field:'student',minWidth:200},{title:'Edad',field:'age',width:90,hozAlign:'center'},{title:'Estado',field:'status',width:140,formatter:(cell)=>label[cell.getValue()]||'Pendiente'},{title:'Registrar',field:'student_id',minWidth:260,headerSort:false,formatter:()=>'<div class="flex flex-wrap gap-1"><button type="button" data-status="presente" data-ds-accent="success" data-ds-accent-role="text" class="rounded border border-secondary/20 px-2 py-1 text-xs">Presente</button><button type="button" data-status="falta" data-ds-accent="danger" data-ds-accent-role="text" class="rounded border border-secondary/20 px-2 py-1 text-xs">Falta</button><button type="button" data-status="justificada" data-ds-accent="warning" data-ds-accent-role="text" class="rounded border border-secondary/20 px-2 py-1 text-xs">Justificada</button><button type="button" data-status="tarde" data-ds-accent="neutral" data-ds-accent-role="text" class="rounded border border-secondary/20 px-2 py-1 text-xs">Tarde</button></div>',cellClick:(event,cell)=>{const status=event.target?.dataset?.status;if(!status||!window.htmx)return;window.htmx.ajax('POST',`router.php?view=natacion_sesion&session_id=${encodeURIComponent(sessionId)}&action=register_session_attendance_from_roster`,{target:'#main-content',swap:'innerHTML',values:{session_id:sessionId,student_id:cell.getValue(),attendance_status:status}});}}]});};if(typeof window.Tabulator==='function')mount();else if(window.CRMAssetLoader)window.CRMAssetLoader.load('tabulator').then(mount).catch((error)=>console.error('[Natación] No se pudo cargar Tabulator.',error));})();
</script>
