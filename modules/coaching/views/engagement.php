<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

/** @var PDO $pdo */
$engagementId = (int) ($_GET['id'] ?? $_POST['engagement_id'] ?? 0);
$catalogs = coaching_catalogs();
$engagement = null;
$goals = [];
$actions = [];
$sessions = [];
$checkins = [];
$notes = [];
$media = [];
$formOptions = [];
$users = coaching_user_options($pdo);
try {
    $stmt = $pdo->prepare('SELECT e.*, c.name AS client_name, u.name AS coach_name FROM coaching_engagements e LEFT JOIN clients c ON c.id = e.client_id LEFT JOIN users u ON u.id = e.coach_user_id WHERE e.id = ? LIMIT 1');
    $stmt->execute([$engagementId]);
    $engagement = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($engagement) {
        $goalStmt = $pdo->prepare('SELECT * FROM coaching_goals WHERE engagement_id = ? ORDER BY CASE status WHEN \'blocked\' THEN 0 WHEN \'active\' THEN 1 ELSE 2 END, due_date IS NULL, due_date, id');
        $goalStmt->execute([$engagementId]);
        $goals = $goalStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $actions = coaching_get_actions($pdo, $engagementId);
        $sessionStmt = $pdo->prepare('SELECT * FROM coaching_sessions WHERE engagement_id = ? ORDER BY start_at DESC LIMIT 30');
        $sessionStmt->execute([$engagementId]);
        $sessions = $sessionStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $checkins = coaching_get_checkins($pdo, $engagementId);
        $notes = coaching_get_notes($pdo, $engagementId);
        $media = coaching_get_media($pdo, $engagementId);
        $formOptions = coaching_get_form_options($pdo);
    }
} catch (Throwable $e) {
    $engagement = null;
}

if (!$engagement):
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Expediente no encontrado';
    $moduleHeroDescription = 'El acompañamiento solicitado no existe o no está disponible.';
    $moduleHeroActionsHtml = '<a href="router.php?view=coaching_panel" hx-get="router.php?view=coaching_panel" hx-target="#main-content" class="' . s(ui_button_classes('secondary', 'md')) . ' inline-flex">Volver a Coaching</a>';
    include __DIR__ . '/../../../views/partials/module_hero.php';
    echo '<section class="rounded-xl border border-secondary/10 bg-surface p-6 text-sm text-secondary">No se pudo abrir el expediente.</section>';
    return;
endif;

$status = $catalogs['statuses'][$engagement['status']] ?? $catalogs['statuses']['active'];
$progress = coaching_normalize_progress($engagement['progress_percent'] ?? 0);
$engagementRoute = 'router.php?view=coaching_engagement&id=' . $engagementId;
$moduleHeroKey = 'dashboard';
$moduleHeroTitle = (string) $engagement['title'];
$moduleHeroDescription = 'Expediente · ' . (($catalogs['types'][$engagement['coaching_type']]['label'] ?? 'Personal')) . ' · ' . ($engagement['client_name'] ?: 'Sin cliente vinculado');
ob_start();
?>
<div class="flex flex-wrap items-center gap-2">
    <a href="router.php?view=coaching_panel" hx-get="router.php?view=coaching_panel" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex"><i data-core-icon="arrow-left" class="h-4 w-4"></i> Todos los expedientes</a>
    <button type="button" data-coaching-open-goal class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex"><i data-core-icon="target" class="h-4 w-4"></i> Añadir objetivo</button>
    <button type="button" data-coaching-open-action class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex"><i data-core-icon="list-checks" class="h-4 w-4"></i> Añadir compromiso</button>
    <button type="button" data-coaching-open-session class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex"><i data-core-icon="calendar-plus" class="h-4 w-4"></i> Programar sesión</button>
    <button type="button" data-coaching-open-checkin class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex"><i data-core-icon="clipboard-check" class="h-4 w-4"></i> Nuevo check-in</button>
</div>
<?php
$moduleHeroActionsHtml = (string) ob_get_clean();
include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div id="coaching-engagement-root" data-module-root="coaching" class="space-y-5">
    <section class="grid gap-4 xl:grid-cols-[1.4fr_0.6fr]">
        <article class="rounded-xl border border-secondary/10 bg-surface p-5">
            <div class="flex flex-wrap items-center justify-between gap-3"><div><p class="label-mono text-[10px] uppercase tracking-[0.14em] text-secondary">Resultado deseado</p><p class="mt-2 max-w-3xl text-lg font-semibold leading-relaxed text-primary"><?php echo coaching_escape((string) ($engagement['objective'] ?: 'Todavía no has escrito el resultado deseado.')); ?></p></div><span class="inline-flex rounded-full px-2.5 py-1 label-mono text-[9px] <?php echo s(ui_badge_skin_classes($status['accent'], 'soft')); ?>"><?php echo coaching_escape($status['label']); ?></span></div>
            <div class="mt-5"><div class="flex items-center justify-between gap-3"><span class="label-mono text-[10px] uppercase tracking-[0.14em] text-secondary">Progreso del acompañamiento</span><strong class="text-2xl font-display text-primary"><?php echo $progress; ?>%</strong></div><div data-ds-component="progress" data-ds-accent="special" class="mt-2"><div data-ds-accent-role="indicator" style="width: <?php echo $progress; ?>%"></div></div><p class="mt-2 text-xs text-secondary">Se calcula como la media de los objetivos del expediente.</p></div>
        </article>
        <article class="rounded-xl border border-secondary/10 bg-surface p-5"><p class="label-mono text-[10px] uppercase tracking-[0.14em] text-secondary">Siguiente conversación</p><p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo coaching_escape(coaching_format_date($engagement['next_review_date'] ?? null)); ?></p><p class="mt-2 text-sm text-secondary">Coach: <?php echo coaching_escape((string) ($engagement['coach_name'] ?: 'Usuario actual')); ?></p><p class="mt-1 text-sm text-secondary">Inicio: <?php echo coaching_escape(coaching_format_date($engagement['start_date'] ?? null)); ?></p></article>
    </section>

    <div class="grid gap-5 xl:grid-cols-[1.1fr_0.9fr]">
        <section class="rounded-xl border border-secondary/10 bg-surface p-5 space-y-4">
            <div class="flex items-start justify-between gap-3"><div><p class="label-mono text-[10px] uppercase tracking-[0.14em] text-secondary">Objetivos</p><h2 class="mt-1 text-xl font-display font-bold text-primary">Lo que vamos a conseguir</h2></div><div class="flex items-center gap-2"><span class="rounded-full px-2.5 py-1 label-mono text-[9px] <?php echo s(ui_badge_skin_classes('special', 'soft')); ?>"><?php echo count($goals); ?> objetivos</span><button type="button" data-coaching-open-goal class="<?php echo s(ui_button_classes('secondary', 'sm', true)); ?> inline-flex" aria-label="Añadir objetivo"><i data-core-icon="plus" class="h-4 w-4"></i></button></div></div>
            <div class="space-y-3">
                <?php if (!$goals): ?><div class="rounded-lg border border-dashed border-secondary/20 bg-neutral/30 p-5 text-center text-sm text-secondary">Aún no hay objetivos. Añade el primero para convertir la visión en acción.</div><?php endif; ?>
                <?php foreach ($goals as $goal): $goalStatus = $catalogs['goal_statuses'][$goal['status']] ?? $catalogs['goal_statuses']['active']; $goalProgress = coaching_normalize_progress($goal['progress_percent'] ?? 0); $goalActions = array_values(array_filter($actions, static fn (array $action): bool => (int) ($action['goal_id'] ?? 0) === (int) $goal['id'])); ?>
                    <article class="rounded-lg border border-secondary/10 bg-neutral/25 p-4">
                        <div class="flex items-start justify-between gap-3"><div><h3 class="font-semibold text-primary"><?php echo coaching_escape((string) $goal['title']); ?></h3><p class="mt-1 text-sm text-secondary"><?php echo coaching_escape((string) ($goal['description'] ?: 'Sin descripción')); ?></p></div><span class="shrink-0 rounded-full px-2 py-1 label-mono text-[9px] <?php echo s(ui_badge_skin_classes($goalStatus['accent'], 'soft')); ?>"><?php echo coaching_escape($goalStatus['label']); ?></span></div>
                        <div class="mt-3 flex items-center gap-3"><div data-ds-component="progress" data-ds-accent="<?php echo coaching_escape($goalStatus['accent']); ?>" class="flex-1"><div data-ds-accent-role="indicator" style="width: <?php echo $goalProgress; ?>%"></div></div><span class="label-mono text-[10px] text-primary"><?php echo $goalProgress; ?>%</span></div>
                        <?php if ($goalActions): ?><div class="mt-4 border-t border-secondary/10 pt-3"><div class="flex items-center justify-between gap-2"><span class="label-mono text-[9px] uppercase tracking-[0.12em] text-secondary">Compromisos · <?php echo count($goalActions); ?></span><button type="button" data-coaching-open-action data-goal-id="<?php echo (int) $goal['id']; ?>" class="<?php echo s(ui_button_classes('ghost', 'sm')); ?> inline-flex">Añadir</button></div><div class="mt-2 space-y-2"><?php foreach ($goalActions as $action): $actionStatus = $catalogs['action_statuses'][$action['status']] ?? $catalogs['action_statuses']['pending']; ?><button type="button" data-coaching-edit-action data-action-id="<?php echo (int) $action['id']; ?>" data-action-goal-id="<?php echo (int) ($action['goal_id'] ?? 0); ?>" data-action-session-id="<?php echo (int) ($action['session_id'] ?? 0); ?>" data-action-title="<?php echo coaching_escape((string) $action['title']); ?>" data-action-description="<?php echo coaching_escape((string) ($action['description'] ?? '')); ?>" data-action-status="<?php echo coaching_escape((string) $action['status']); ?>" data-action-priority="<?php echo coaching_escape((string) $action['priority']); ?>" data-action-due-at="<?php echo coaching_escape((string) ($action['due_at'] ?? '')); ?>" data-action-owner-id="<?php echo (int) ($action['owner_user_id'] ?? 0); ?>" data-action-task-id="<?php echo (int) ($action['task_id'] ?? 0); ?>" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> flex w-full gap-2 text-left bg-surface p-2"><span data-ds-accent="<?php echo coaching_escape($actionStatus['accent']); ?>" class="h-2 w-2 shrink-0 rounded-full bg-[var(--ds-accent)]"></span><span class="min-w-0 flex-1 truncate text-xs text-primary"><?php echo coaching_escape((string) $action['title']); ?></span><span data-ds-accent="<?php echo coaching_escape($actionStatus['accent']); ?>" data-ds-accent-role="text" class="label-mono text-[9px]"><?php echo coaching_escape($actionStatus['label']); ?></span></button><?php endforeach; ?></div></div><?php else: ?><div class="mt-4 border-t border-secondary/10 pt-3"><button type="button" data-coaching-open-action data-goal-id="<?php echo (int) $goal['id']; ?>" class="<?php echo s(ui_button_classes('ghost', 'sm')); ?> inline-flex">Añadir primer compromiso</button></div><?php endif; ?>
                        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-secondary/10 pt-3"><div><span class="label-mono text-[9px] uppercase tracking-[0.12em] text-secondary">Progreso actual</span><p class="mt-1 text-sm font-semibold text-primary"><?php echo $goalProgress; ?>% · <?php echo coaching_escape($goalStatus['label']); ?></p></div><button type="button" data-coaching-edit-goal data-goal-id="<?php echo (int) $goal['id']; ?>" data-goal-title="<?php echo coaching_escape((string) $goal['title']); ?>" data-goal-description="<?php echo coaching_escape((string) ($goal['description'] ?? '')); ?>" data-goal-metric="<?php echo coaching_escape((string) ($goal['metric_label'] ?? '')); ?>" data-goal-due-date="<?php echo coaching_escape((string) ($goal['due_date'] ?? '')); ?>" data-goal-progress="<?php echo $goalProgress; ?>" data-goal-status="<?php echo coaching_escape((string) $goal['status']); ?>" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex"><i data-core-icon="pencil" class="h-3.5 w-3.5"></i> Editar progreso</button></div>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php $generalActions = array_values(array_filter($actions, static fn (array $action): bool => (int) ($action['goal_id'] ?? 0) === 0)); if ($generalActions): ?><div class="border-t border-secondary/10 pt-4"><div class="flex items-center justify-between gap-2"><div><p class="label-mono text-[9px] uppercase tracking-[0.12em] text-secondary">Compromisos generales</p><p class="mt-1 text-xs text-secondary">Acciones del acompañamiento que todavía no pertenecen a un objetivo concreto.</p></div><span class="rounded-full px-2 py-1 label-mono text-[9px] <?php echo s(ui_badge_skin_classes('neutral', 'soft')); ?>"><?php echo count($generalActions); ?></span></div><div class="mt-3 space-y-2"><?php foreach ($generalActions as $action): $actionStatus = $catalogs['action_statuses'][$action['status']] ?? $catalogs['action_statuses']['pending']; ?><button type="button" data-coaching-edit-action data-action-id="<?php echo (int) $action['id']; ?>" data-action-goal-id="0" data-action-session-id="<?php echo (int) ($action['session_id'] ?? 0); ?>" data-action-title="<?php echo coaching_escape((string) $action['title']); ?>" data-action-description="<?php echo coaching_escape((string) ($action['description'] ?? '')); ?>" data-action-status="<?php echo coaching_escape((string) $action['status']); ?>" data-action-priority="<?php echo coaching_escape((string) $action['priority']); ?>" data-action-due-at="<?php echo coaching_escape((string) ($action['due_at'] ?? '')); ?>" data-action-owner-id="<?php echo (int) ($action['owner_user_id'] ?? 0); ?>" data-action-task-id="<?php echo (int) ($action['task_id'] ?? 0); ?>" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> flex w-full gap-2 text-left bg-surface p-2"><span data-ds-accent="<?php echo coaching_escape($actionStatus['accent']); ?>" class="h-2 w-2 shrink-0 rounded-full bg-[var(--ds-accent)]"></span><span class="min-w-0 flex-1 truncate text-xs text-primary"><?php echo coaching_escape((string) $action['title']); ?></span><span data-ds-accent="<?php echo coaching_escape($actionStatus['accent']); ?>" data-ds-accent-role="text" class="label-mono text-[9px]"><?php echo coaching_escape($actionStatus['label']); ?></span></button><?php endforeach; ?></div></div><?php endif; ?>
            <div class="border-t border-secondary/10 pt-4"><div class="flex flex-wrap gap-2"><button type="button" data-coaching-open-goal class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex"><i data-core-icon="plus" class="h-4 w-4"></i> Añadir objetivo</button><button type="button" data-coaching-open-action class="<?php echo s(ui_button_classes('ghost', 'sm')); ?> inline-flex"><i data-core-icon="list-checks" class="h-4 w-4"></i> Añadir compromiso</button></div><p class="mt-2 text-xs text-secondary">Define el resultado, su indicador y la siguiente acción observable.</p></div>
        </section>

        <section class="rounded-xl border border-secondary/10 bg-surface p-5 space-y-4">
            <div class="flex items-start justify-between gap-3"><div><p class="label-mono text-[10px] uppercase tracking-[0.14em] text-secondary">Agenda</p><h2 class="mt-1 text-xl font-display font-bold text-primary">Próximas sesiones</h2></div><button type="button" data-coaching-open-session class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex"><i data-core-icon="calendar-plus" class="h-4 w-4"></i> Programar</button></div>
            <ol class="space-y-2" aria-label="Sesiones programadas"><?php if (!$sessions): ?><li class="rounded-lg border border-dashed border-secondary/20 p-4 text-sm text-secondary">No hay sesiones programadas.</li><?php endif; ?><?php foreach ($sessions as $session): $sessionStatus = $catalogs['session_statuses'][$session['status']] ?? $catalogs['session_statuses']['scheduled']; ?><li class="flex items-start gap-3 rounded-lg border border-secondary/10 p-3"><span data-ds-component="icon-tile" data-ds-accent="info" data-ds-accent-role="icon" class="mt-0.5 shrink-0"><i data-core-icon="calendar-days" class="h-4 w-4"></i></span><div class="min-w-0 flex-1"><div class="flex items-start justify-between gap-2"><div><p class="font-semibold text-primary"><?php echo coaching_escape((string) $session['title']); ?></p><p class="mt-1 label-mono text-[9px] text-secondary"><?php echo coaching_escape(coaching_format_datetime($session['start_at'])); ?><?php if ($session['end_at']): ?> · hasta <?php echo coaching_escape(coaching_format_datetime($session['end_at'])); ?><?php endif; ?></p></div><span class="shrink-0 rounded-full px-2 py-1 label-mono text-[9px] <?php echo s(ui_badge_skin_classes($sessionStatus['accent'], 'soft')); ?>"><?php echo coaching_escape($sessionStatus['label']); ?></span></div><?php if ($session['shared_summary']): ?><p class="mt-2 text-xs text-secondary"><?php echo coaching_escape((string) $session['shared_summary']); ?></p><?php elseif ($session['notes']): ?><p class="mt-2 text-xs text-secondary"><?php echo coaching_escape((string) $session['notes']); ?></p><?php endif; ?><div class="mt-3 flex flex-wrap items-center gap-2"><span class="label-mono text-[9px] text-secondary">Asistencia: <?php echo coaching_escape((string) ($session['attendance_status'] ?? 'pending')); ?></span><button type="button" data-coaching-edit-session data-session-id="<?php echo (int) $session['id']; ?>" data-session-title="<?php echo coaching_escape((string) $session['title']); ?>" data-session-start-at="<?php echo coaching_escape((string) $session['start_at']); ?>" data-session-end-at="<?php echo coaching_escape((string) ($session['end_at'] ?? '')); ?>" data-session-status="<?php echo coaching_escape((string) ($session['status'] ?? 'scheduled')); ?>" data-session-attendance="<?php echo coaching_escape((string) ($session['attendance_status'] ?? 'pending')); ?>" data-session-notes="<?php echo coaching_escape((string) ($session['notes'] ?? '')); ?>" data-session-agenda="<?php echo coaching_escape((string) ($session['agenda'] ?? '')); ?>" data-session-private-notes="<?php echo coaching_escape((string) ($session['private_notes'] ?? '')); ?>" data-session-shared-summary="<?php echo coaching_escape((string) ($session['shared_summary'] ?? '')); ?>" data-session-decisions="<?php echo coaching_escape((string) ($session['decisions'] ?? '')); ?>" data-session-next-steps="<?php echo coaching_escape((string) ($session['next_steps'] ?? '')); ?>" data-session-rating="<?php echo (int) ($session['session_rating'] ?? 0); ?>" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> ml-auto inline-flex"><i data-core-icon="pencil" class="h-3.5 w-3.5"></i> <?php echo ($session['status'] ?? '') === 'completed' ? 'Editar registro' : 'Registrar resultado'; ?></button></div></div></li><?php endforeach; ?></ol>
            <p data-ds-accent="info" class="rounded-lg border border-[var(--ds-accent-border)] bg-[var(--ds-accent-surface)] p-3 text-xs text-secondary"><i data-core-icon="info" class="mr-1 inline h-3.5 w-3.5 text-secondary"></i>Las sesiones también se proyectan al calendario global del CRM.</p>
        </section>
    </div>

    <section class="grid gap-5 xl:grid-cols-[1.1fr_0.9fr]">
        <article class="rounded-xl border border-secondary/10 bg-surface p-5 space-y-4">
            <div class="flex items-start justify-between gap-3"><div><p class="label-mono text-[10px] uppercase tracking-[0.14em] text-secondary">Seguimiento</p><h2 class="mt-1 text-xl font-display font-bold text-primary">Check-ins y formularios</h2><p class="mt-1 text-sm text-secondary">Envía una medición de avance usando Formularios del CRM.</p></div><button type="button" data-coaching-open-checkin class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex"><i data-core-icon="plus" class="h-4 w-4"></i> Añadir</button></div>
            <?php if (!$checkins): ?><div class="rounded-lg border border-dashed border-secondary/20 bg-neutral/30 p-5 text-sm text-secondary">Todavía no hay check-ins. Crea uno a partir de un formulario publicado en el core.</div><?php endif; ?>
            <div class="space-y-2">
                <?php foreach ($checkins as $checkin): $responseCount = (int) ($checkin['response_count'] ?? 0); $checkinUrl = !empty($checkin['public_token']) && function_exists('formularios_public_url') ? formularios_public_url((string) $checkin['public_token']) : ''; $comparison = is_array($checkin['comparison'] ?? null) ? $checkin['comparison'] : []; $scoreDelta = $comparison['score_delta'] ?? null; ?>
                    <article class="rounded-lg border border-secondary/10 bg-neutral/25 p-3"><div class="flex items-start justify-between gap-3"><div><h3 class="font-semibold text-primary"><?php echo coaching_escape((string) $checkin['title']); ?></h3><p class="mt-1 label-mono text-[9px] text-secondary"><?php echo coaching_escape((string) ($checkin['form_name'] ?: 'Formulario')); ?> · <?php echo coaching_escape(ucfirst((string) $checkin['checkin_type'])); ?><?php if ($checkin['due_at']): ?> · <?php echo coaching_escape(coaching_format_datetime($checkin['due_at'])); ?><?php endif; ?></p></div><span class="rounded-full px-2 py-1 label-mono text-[9px] <?php echo s(ui_badge_skin_classes('info', 'soft')); ?>"><?php echo $responseCount > 0 ? $responseCount . ' respuesta' . ($responseCount === 1 ? '' : 's') : 'Pendiente'; ?></span></div><?php if ($responseCount > 1 && $scoreDelta !== null): ?><div data-ds-accent="<?php echo (float) $scoreDelta >= 0 ? 'success' : 'danger'; ?>" class="mt-3 rounded-md border border-[var(--ds-accent-border)] bg-[var(--ds-accent-surface)] p-3"><div class="flex items-center justify-between gap-2"><span class="label-mono text-[9px] uppercase tracking-[0.12em] text-secondary">Evolución línea base → última</span><strong data-ds-accent-role="value" class="text-sm"><?php echo (float) $scoreDelta >= 0 ? '+' : ''; ?><?php echo number_format((float) $scoreDelta, 1, ',', '.'); ?></strong></div><div class="mt-2 grid gap-1 sm:grid-cols-2"><?php foreach (array_slice((array) ($comparison['metrics'] ?? []), 0, 4) as $metric): ?><span class="text-xs text-secondary"><?php echo coaching_escape((string) $metric['label']); ?>: <?php echo number_format((float) $metric['baseline'], 1, ',', '.'); ?> → <?php echo number_format((float) $metric['latest'], 1, ',', '.'); ?></span><?php endforeach; ?></div></div><?php elseif ($responseCount > 0): ?><p class="mt-3 text-xs text-secondary">Primera respuesta registrada. Las siguientes permitirán comparar la evolución.</p><?php endif; ?><div class="mt-3 flex flex-wrap items-center gap-2"><?php if ($checkinUrl): ?><a href="<?php echo coaching_escape($checkinUrl); ?>" target="_blank" rel="noopener" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Abrir formulario <i data-core-icon="external-link" class="h-3.5 w-3.5"></i></a><?php endif; ?><?php if (!empty($checkin['latest_submission_id'])): ?><button type="button" onclick="coachingOpenSubmissionDetail(<?php echo (int) $checkin['latest_submission_id']; ?>)" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Ver última respuesta</button><?php endif; ?></div></article>
                <?php endforeach; ?>
            </div>
        </article>
        <article class="rounded-xl border border-secondary/10 bg-surface p-5 space-y-4">
            <div class="flex items-start justify-between gap-3"><div><p class="label-mono text-[10px] uppercase tracking-[0.14em] text-secondary">Bitácora</p><h2 class="mt-1 text-xl font-display font-bold text-primary">Notas y documentos</h2><p class="mt-1 text-sm text-secondary">Contexto privado del equipo y archivos del acompañamiento.</p></div><div class="flex gap-2"><button type="button" data-coaching-open-note class="<?php echo s(ui_button_classes('secondary', 'sm', true)); ?> inline-flex" aria-label="Añadir nota"><i data-core-icon="sticky-note" class="h-4 w-4"></i></button><button type="button" data-coaching-open-media class="<?php echo s(ui_button_classes('secondary', 'sm', true)); ?> inline-flex" aria-label="Añadir documento"><i data-core-icon="paperclip" class="h-4 w-4"></i></button></div></div>
            <div class="space-y-2"><?php if (!$notes): ?><p class="rounded-lg border border-dashed border-secondary/20 p-4 text-sm text-secondary">No hay notas todavía.</p><?php endif; ?><?php foreach ($notes as $note): ?><a href="router.php?view=notas&focus_note=<?php echo (int) $note['id']; ?>" hx-get="router.php?view=notas&focus_note=<?php echo (int) $note['id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="block rounded-lg border border-secondary/10 bg-neutral/25 p-3 hover:border-tertiary/40"><p class="font-semibold text-primary"><?php echo coaching_escape((string) $note['title']); ?></p><p class="mt-1 line-clamp-2 text-xs text-secondary"><?php echo coaching_escape((string) $note['content']); ?></p><p class="mt-2 label-mono text-[9px] text-secondary"><?php echo coaching_escape(coaching_format_datetime($note['updated_at'] ?: $note['created_at'])); ?></p></a><?php endforeach; ?><?php foreach ($media as $item): ?><div class="flex items-center gap-2 rounded-lg border border-secondary/10 p-3"><i data-core-icon="file-text" data-ds-accent="info" data-ds-accent-role="text" class="h-4 w-4"></i><span class="min-w-0 flex-1 truncate text-sm text-primary"><?php echo coaching_escape((string) ($item['original_name'] ?: $item['filename'])); ?></span><span class="label-mono text-[9px] text-secondary"><?php echo coaching_escape(strtoupper((string) ($item['mime_type'] ?? 'FILE'))); ?></span></div><?php endforeach; ?></div>
            <div class="flex flex-wrap gap-2 border-t border-secondary/10 pt-3"><button type="button" data-coaching-open-note class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex"><i data-core-icon="plus" class="h-3.5 w-3.5"></i> Nueva nota</button><button type="button" data-coaching-open-media class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex"><i data-core-icon="paperclip" class="h-3.5 w-3.5"></i> Añadir documento</button></div>
        </article>
    </section>

    <div id="coaching-goal-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="coaching-goal-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header"><div><p class="core-pines-modal__eyebrow">Coaching · Ejecución</p><h3 id="coaching-goal-modal-title" class="core-pines-modal__title">Añadir objetivo</h3><p class="core-pines-modal__description">Convierte el resultado deseado en un compromiso observable.</p></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg" aria-label="Cerrar añadir objetivo">×</button></header>
                <form id="coaching-goal-modal-form" hx-post="router.php?view=coaching_engagement&id=<?php echo $engagementId; ?>&action=goal_save" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo coaching_escape($engagementRoute); ?>" hx-on::after-request="if (event.detail.successful) window.CorePines.closeModal('coaching-goal-modal')" class="core-pines-modal__form">
                    <input type="hidden" name="engagement_id" value="<?php echo $engagementId; ?>">
                    <input type="hidden" name="goal_id" value="" data-coaching-goal-id>
                    <div class="core-pines-modal__body grid gap-4 md:grid-cols-2"><div class="core-pines-modal__field md:col-span-2"><label for="coaching-goal-title" class="<?php echo s(ui_field_label_classes()); ?>">Título del objetivo</label><input id="coaching-goal-title" name="title" required maxlength="190" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>" placeholder="Ej. Cerrar la primera propuesta"></div><div class="core-pines-modal__field"><label for="coaching-goal-metric" class="<?php echo s(ui_field_label_classes()); ?>">Indicador</label><input id="coaching-goal-metric" name="metric_label" maxlength="190" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>" placeholder="Ej. Propuestas enviadas"></div><div class="core-pines-modal__field"><label for="coaching-goal-due-date" class="<?php echo s(ui_field_label_classes()); ?>">Fecha objetivo</label><input id="coaching-goal-due-date" type="text" name="due_date" data-core-datepicker data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div><div class="core-pines-modal__field md:col-span-2"><label for="coaching-goal-description" class="<?php echo s(ui_field_label_classes()); ?>">Qué significa conseguirlo</label><textarea id="coaching-goal-description" name="description" rows="4" class="core-pines-modal__input <?php echo s(ui_field_classes('textarea')); ?>" placeholder="Describe la evidencia que nos permitirá revisarlo."></textarea></div><div class="core-pines-modal__field"><label for="coaching-goal-progress" class="<?php echo s(ui_field_label_classes()); ?>">Progreso inicial</label><input id="coaching-goal-progress" type="number" name="progress_percent" min="0" max="100" value="0" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div><div class="core-pines-modal__field"><label for="coaching-goal-status" class="<?php echo s(ui_field_label_classes()); ?>">Estado</label><select id="coaching-goal-status" name="status" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><?php foreach ($catalogs['goal_statuses'] as $key => $item): ?><option value="<?php echo coaching_escape($key); ?>"><?php echo coaching_escape($item['label']); ?></option><?php endforeach; ?></select></div></div>
                    <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Cancelar</button><button type="submit" class="core-pines-modal__primary-action <?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex"><i data-core-icon="plus" class="mr-1 inline h-4 w-4"></i> Guardar objetivo</button></footer>
                </form>
            </section>
        </div>
    </div>

    <div id="coaching-action-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="coaching-action-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header"><div><p class="core-pines-modal__eyebrow">Coaching · Ejecución</p><h3 id="coaching-action-modal-title" class="core-pines-modal__title">Añadir compromiso</h3><p class="core-pines-modal__description">Convierte una decisión en una acción observable y, si procede, en una tarea del CRM.</p></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg" aria-label="Cerrar compromiso">×</button></header>
                <form id="coaching-action-modal-form" hx-post="router.php?view=coaching_engagement&id=<?php echo $engagementId; ?>&action=action_save" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo coaching_escape($engagementRoute); ?>" hx-on::after-request="if (event.detail.successful) window.CorePines.closeModal('coaching-action-modal')" class="core-pines-modal__form">
                    <input type="hidden" name="engagement_id" value="<?php echo $engagementId; ?>"><input type="hidden" name="action_id" value="" data-coaching-action-id>
                    <div class="core-pines-modal__body grid gap-4 md:grid-cols-2"><div class="core-pines-modal__field md:col-span-2"><label for="coaching-action-title" class="<?php echo s(ui_field_label_classes()); ?>">Compromiso</label><input id="coaching-action-title" name="title" required maxlength="190" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>" placeholder="Ej. Enviar tres propuestas antes del viernes"></div><div class="core-pines-modal__field md:col-span-2"><label for="coaching-action-description" class="<?php echo s(ui_field_label_classes()); ?>">Qué hará avanzar el objetivo</label><textarea id="coaching-action-description" name="description" rows="3" class="core-pines-modal__input <?php echo s(ui_field_classes('textarea')); ?>" placeholder="Describe la evidencia o el siguiente movimiento."></textarea></div><div class="core-pines-modal__field"><label for="coaching-action-goal" class="<?php echo s(ui_field_label_classes()); ?>">Objetivo relacionado</label><select id="coaching-action-goal" name="goal_id" data-core-select data-core-select-placeholder="Sin objetivo concreto" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="">Sin objetivo concreto</option><?php foreach ($goals as $goal): ?><option value="<?php echo (int) $goal['id']; ?>"><?php echo coaching_escape((string) $goal['title']); ?></option><?php endforeach; ?></select></div><div class="core-pines-modal__field"><label for="coaching-action-session" class="<?php echo s(ui_field_label_classes()); ?>">Sesión relacionada</label><select id="coaching-action-session" name="session_id" data-core-select data-core-select-placeholder="Sin sesión" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="">Sin sesión</option><?php foreach ($sessions as $session): ?><option value="<?php echo (int) $session['id']; ?>"><?php echo coaching_escape((string) $session['title']); ?> · <?php echo coaching_escape(coaching_format_datetime($session['start_at'])); ?></option><?php endforeach; ?></select></div><div class="core-pines-modal__field"><label for="coaching-action-due-at" class="<?php echo s(ui_field_label_classes()); ?>">Fecha límite</label><input id="coaching-action-due-at" type="text" name="due_at" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d H:i:s" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div><div class="core-pines-modal__field"><label for="coaching-action-owner" class="<?php echo s(ui_field_label_classes()); ?>">Responsable</label><select id="coaching-action-owner" name="owner_user_id" data-core-select data-core-select-placeholder="Usuario actual" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="">Usuario actual</option><?php foreach ($users as $user): ?><option value="<?php echo (int) $user['id']; ?>"><?php echo coaching_escape((string) $user['name']); ?></option><?php endforeach; ?></select></div><div class="core-pines-modal__field"><label for="coaching-action-status" class="<?php echo s(ui_field_label_classes()); ?>">Estado</label><select id="coaching-action-status" name="status" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><?php foreach ($catalogs['action_statuses'] as $key => $item): ?><option value="<?php echo coaching_escape($key); ?>"><?php echo coaching_escape($item['label']); ?></option><?php endforeach; ?></select></div><div class="core-pines-modal__field"><label for="coaching-action-priority" class="<?php echo s(ui_field_label_classes()); ?>">Prioridad</label><select id="coaching-action-priority" name="priority" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="low">Baja</option><option value="medium" selected>Media</option><option value="high">Alta</option></select></div><label class="md:col-span-2 flex items-center gap-2 text-sm text-secondary"><input type="checkbox" name="create_task" value="1" checked class="core-pines-modal__input <?php echo s(ui_field_classes('choice')); ?>"> Crear también una tarea operativa del CRM</label></div>
                    <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Cancelar</button><button type="submit" class="core-pines-modal__primary-action <?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex"><i data-core-icon="list-checks" class="mr-1 inline h-4 w-4"></i> Guardar compromiso</button></footer>
                </form>
            </section>
        </div>
    </div>

    <div id="coaching-session-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="coaching-session-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header"><div><p class="core-pines-modal__eyebrow">Coaching · Revisión</p><h3 id="coaching-session-modal-title" class="core-pines-modal__title">Programar sesión</h3><p class="core-pines-modal__description">Reserva el siguiente momento de conversación y acción.</p></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg" aria-label="Cerrar programar sesión">×</button></header>
                <form id="coaching-session-modal-form" hx-post="router.php?view=coaching_engagement&id=<?php echo $engagementId; ?>&action=session_save" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo coaching_escape($engagementRoute); ?>" hx-on::after-request="if (event.detail.successful) window.CorePines.closeModal('coaching-session-modal')" class="core-pines-modal__form">
                    <input type="hidden" name="engagement_id" value="<?php echo $engagementId; ?>"><input type="hidden" name="session_id" value="" data-coaching-session-id>
                    <div class="core-pines-modal__body grid gap-4 md:grid-cols-2"><div class="core-pines-modal__field md:col-span-2"><label for="coaching-session-title" class="<?php echo s(ui_field_label_classes()); ?>">Título de la sesión</label><input id="coaching-session-title" name="title" required maxlength="190" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>" placeholder="Ej. Revisión de foco comercial"></div><div class="core-pines-modal__field"><label for="coaching-session-start" class="<?php echo s(ui_field_label_classes()); ?>">Inicio</label><input id="coaching-session-start" type="text" name="start_at" required data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div><div class="core-pines-modal__field"><label for="coaching-session-end" class="<?php echo s(ui_field_label_classes()); ?>">Fin</label><input id="coaching-session-end" type="text" name="end_at" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div><div class="core-pines-modal__field"><label for="coaching-session-status" class="<?php echo s(ui_field_label_classes()); ?>">Estado</label><select id="coaching-session-status" name="status" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><?php foreach ($catalogs['session_statuses'] as $key => $item): ?><option value="<?php echo coaching_escape($key); ?>"><?php echo coaching_escape($item['label']); ?></option><?php endforeach; ?></select></div><div class="core-pines-modal__field"><label for="coaching-session-attendance" class="<?php echo s(ui_field_label_classes()); ?>">Asistencia</label><select id="coaching-session-attendance" name="attendance_status" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="pending">Pendiente</option><option value="attended">Asistió</option><option value="no_show">No asistió</option><option value="excused">Justificada</option></select></div><div class="core-pines-modal__field md:col-span-2"><label for="coaching-session-notes" class="<?php echo s(ui_field_label_classes()); ?>">Preparación o foco</label><textarea id="coaching-session-notes" name="notes" rows="3" class="core-pines-modal__input <?php echo s(ui_field_classes('textarea')); ?>" placeholder="Qué conviene traer a la conversación."></textarea></div><div class="core-pines-modal__field md:col-span-2"><label for="coaching-session-agenda" class="<?php echo s(ui_field_label_classes()); ?>">Agenda tratada</label><textarea id="coaching-session-agenda" name="agenda" rows="3" class="core-pines-modal__input <?php echo s(ui_field_classes('textarea')); ?>" placeholder="Temas y preguntas de la conversación."></textarea></div><div class="core-pines-modal__field md:col-span-2"><label for="coaching-session-private-notes" class="<?php echo s(ui_field_label_classes()); ?>">Notas privadas del coach</label><textarea id="coaching-session-private-notes" name="private_notes" rows="4" class="core-pines-modal__input <?php echo s(ui_field_classes('textarea')); ?>" placeholder="Contexto privado, hipótesis de trabajo y observaciones."></textarea></div><div class="core-pines-modal__field md:col-span-2"><label for="coaching-session-shared-summary" class="<?php echo s(ui_field_label_classes()); ?>">Resumen compartible</label><textarea id="coaching-session-shared-summary" name="shared_summary" rows="3" class="core-pines-modal__input <?php echo s(ui_field_classes('textarea')); ?>" placeholder="Resumen que puede recibir el cliente o sponsor."></textarea></div><div class="core-pines-modal__field"><label for="coaching-session-decisions" class="<?php echo s(ui_field_label_classes()); ?>">Decisiones</label><textarea id="coaching-session-decisions" name="decisions" rows="3" class="core-pines-modal__input <?php echo s(ui_field_classes('textarea')); ?>"></textarea></div><div class="core-pines-modal__field"><label for="coaching-session-next-steps" class="<?php echo s(ui_field_label_classes()); ?>">Próximos pasos</label><textarea id="coaching-session-next-steps" name="next_steps" rows="3" class="core-pines-modal__input <?php echo s(ui_field_classes('textarea')); ?>"></textarea></div><div class="core-pines-modal__field"><label for="coaching-session-rating" class="<?php echo s(ui_field_label_classes()); ?>">Valoración 1–5</label><input id="coaching-session-rating" type="number" name="session_rating" min="1" max="5" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div></div>
                    <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Cancelar</button><button type="submit" class="core-pines-modal__primary-action <?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex"><i data-core-icon="calendar-plus" class="mr-1 inline h-4 w-4"></i> <span data-coaching-session-submit-label>Programar sesión</span></button></footer>
                </form>
            </section>
        </div>
    </div>

    <div id="coaching-checkin-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="coaching-checkin-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog"><header class="core-pines-modal__header"><div><p class="core-pines-modal__eyebrow">Coaching · Seguimiento</p><h3 id="coaching-checkin-modal-title" class="core-pines-modal__title">Nuevo check-in</h3><p class="core-pines-modal__description">Crea un enlace de respuesta usando un formulario publicado del CRM.</p></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg" aria-label="Cerrar nuevo check-in">×</button></header><form id="coaching-checkin-modal-form" hx-post="router.php?view=coaching_engagement&action=checkin_save" hx-target="#main-content" hx-swap="innerHTML" hx-on::after-request="if (event.detail.successful) window.CorePines.closeModal('coaching-checkin-modal')" class="core-pines-modal__form"><input type="hidden" name="engagement_id" value="<?php echo $engagementId; ?>"><div class="core-pines-modal__body grid gap-4 md:grid-cols-2"><div class="core-pines-modal__field md:col-span-2"><label for="coaching-checkin-title" class="<?php echo s(ui_field_label_classes()); ?>">Nombre del check-in</label><input id="coaching-checkin-title" name="title" required maxlength="190" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>" placeholder="Ej. Revisión semanal de foco"></div><div class="core-pines-modal__field md:col-span-2"><label for="coaching-checkin-form" class="<?php echo s(ui_field_label_classes()); ?>">Formulario publicado</label><select id="coaching-checkin-form" name="form_id" required data-core-select data-core-select-placeholder="Seleccionar formulario" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="">Seleccionar formulario</option><?php foreach ($formOptions as $formOption): ?><?php if (($formOption['status'] ?? '') === 'published'): ?><option value="<?php echo (int) $formOption['id']; ?>"><?php echo coaching_escape((string) $formOption['name']); ?></option><?php endif; ?><?php endforeach; ?></select><?php if (!$formOptions): ?><p class="mt-2 text-xs text-secondary">No hay formularios del core disponibles. Crea uno desde Formularios y publícalo.</p><?php endif; ?></div><div class="core-pines-modal__field"><label for="coaching-checkin-type" class="<?php echo s(ui_field_label_classes()); ?>">Momento</label><select id="coaching-checkin-type" name="checkin_type" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="baseline">Línea base</option><option value="weekly" selected>Seguimiento semanal</option><option value="session">Antes de sesión</option><option value="closure">Cierre</option></select></div><div class="core-pines-modal__field"><label for="coaching-checkin-due" class="<?php echo s(ui_field_label_classes()); ?>">Fecha prevista</label><input id="coaching-checkin-due" type="text" name="due_at" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div><div class="core-pines-modal__field md:col-span-2"><label for="coaching-checkin-session" class="<?php echo s(ui_field_label_classes()); ?>">Vincular a sesión (opcional)</label><select id="coaching-checkin-session" name="session_id" data-core-select data-core-select-placeholder="Sin sesión vinculada" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="">Sin sesión vinculada</option><?php foreach ($sessions as $session): ?><option value="<?php echo (int) $session['id']; ?>"><?php echo coaching_escape((string) $session['title']); ?> · <?php echo coaching_escape(coaching_format_datetime($session['start_at'])); ?></option><?php endforeach; ?></select></div></div><footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Cancelar</button><button type="submit" class="core-pines-modal__primary-action <?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex"><i data-core-icon="clipboard-check" class="mr-1 inline h-4 w-4"></i> Crear check-in</button></footer></form></section></div>
    </div>

    <div id="coaching-note-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings"><div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="coaching-note-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog"><header class="core-pines-modal__header"><div><p class="core-pines-modal__eyebrow">Coaching · Bitácora</p><h3 id="coaching-note-modal-title" class="core-pines-modal__title">Nueva nota</h3><p class="core-pines-modal__description">Se guardará como nota externa del CRM vinculada a este expediente.</p></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg" aria-label="Cerrar nueva nota">×</button></header><form id="coaching-note-modal-form" hx-post="router.php?view=coaching_engagement&action=note_save" hx-target="#main-content" hx-swap="innerHTML" hx-on::after-request="if (event.detail.successful) window.CorePines.closeModal('coaching-note-modal')" class="core-pines-modal__form"><input type="hidden" name="engagement_id" value="<?php echo $engagementId; ?>"><div class="core-pines-modal__body space-y-4"><div class="core-pines-modal__field"><label for="coaching-note-title" class="<?php echo s(ui_field_label_classes()); ?>">Título</label><input id="coaching-note-title" name="title" required maxlength="190" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>" placeholder="Ej. Insight de la sesión"></div><div class="core-pines-modal__field"><label for="coaching-note-content" class="<?php echo s(ui_field_label_classes()); ?>">Contenido</label><textarea id="coaching-note-content" name="content" required rows="7" maxlength="12000" class="core-pines-modal__input <?php echo s(ui_field_classes('textarea')); ?>" placeholder="Escribe el contexto, decisiones o compromisos."></textarea></div></div><footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Cancelar</button><button type="submit" class="core-pines-modal__primary-action <?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex"><i data-core-icon="sticky-note" class="mr-1 inline h-4 w-4"></i> Guardar nota</button></footer></form></section></div></div>

    <div id="coaching-media-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings"><div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="coaching-media-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog"><header class="core-pines-modal__header"><div><p class="core-pines-modal__eyebrow">Coaching · Documentos</p><h3 id="coaching-media-modal-title" class="core-pines-modal__title">Añadir documento</h3><p class="core-pines-modal__description">El archivo se registrará en Medios con el contexto del acompañamiento.</p></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg" aria-label="Cerrar añadir documento">×</button></header><form id="coaching-media-modal-form" hx-encoding="multipart/form-data" hx-post="router.php?view=coaching_engagement&action=media_save" hx-target="#main-content" hx-swap="innerHTML" hx-on::after-request="if (event.detail.successful) window.CorePines.closeModal('coaching-media-modal')" class="core-pines-modal__form"><input type="hidden" name="engagement_id" value="<?php echo $engagementId; ?>"><div class="core-pines-modal__body"><div class="core-pines-modal__field"><label for="coaching-media-file" class="<?php echo s(ui_field_label_classes()); ?>">Archivo</label><input id="coaching-media-file" type="file" name="coaching_media" required accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg,.gif,.webp,.txt,.csv,.zip" data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-instant-upload="false" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="12MB" data-core-filepond-accepted-file-types=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg,.gif,.webp,.txt,.csv,.zip" data-core-filepond-expected-types="PDF, DOC, DOCX, XLS, XLSX, PNG, JPG, JPEG, GIF, WEBP, TXT, CSV o ZIP"></div><p class="mt-2 text-xs text-secondary">Máximo 12 MB. Se aplican los tipos permitidos por Medios del CRM.</p></div><footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Cancelar</button><button type="submit" class="core-pines-modal__primary-action <?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex"><i data-core-icon="upload" class="mr-1 inline h-4 w-4"></i> Guardar en Medios</button></footer></form></section></div></div>
    <script>
    window.coachingOpenSubmissionDetail = function (submissionId) {
        const id = Number(submissionId || 0);
        if (id <= 0) return;
        if (!(window.CorePines && typeof window.CorePines.openSlideover === 'function')) {
            window.crmOpenView('router.php?view=formularios_submissions', {
                target: '#main-content', swap: 'innerHTML'
            });
            return;
        }
        window.CorePines.openSlideover({ title: 'Respuesta #' + id, html: '<p class="py-8 text-center text-sm text-secondary">Cargando respuesta...</p>', width: 'xl' });
        fetch('router.php?view=formularios_submissions&action=submission_detail&ajax=1&id=' + encodeURIComponent(String(id)), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then((response) => response.json())
            .then((data) => {
                if (!data || !data.ok) throw new Error((data && (data.msg || data.error)) || 'No se pudo cargar la respuesta.');
                window.CorePines.openSlideover({ title: data.title || ('Respuesta #' + id), html: data.html || '', width: 'xl' });
            })
            .catch((error) => window.CorePines.openSlideover({ title: 'Respuesta #' + id, html: '<p data-ds-accent="danger" data-ds-accent-role="text" class="p-5 text-sm">' + (error.message || 'No se pudo cargar la respuesta.') + '</p>', width: 'xl' }));
    };
    (function () {
        const root = document.getElementById('coaching-engagement-root');
        if (!root || root.dataset.coachingModalBound === '1') return;
        root.dataset.coachingModalBound = '1';
        if (window.CorePines && typeof window.CorePines.mountModals === 'function') window.CorePines.mountModals(root);
        const open = (id, focus) => {
            const modal = document.getElementById(id);
            if (!modal || !window.CorePines || typeof window.CorePines.openModal !== 'function') return;
            window.CorePines.openModal(id, { initialFocus: focus });
            window.requestAnimationFrame(() => {
                if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') window.CoreSelect.mount(modal);
                if (window.CoreSelect && typeof window.CoreSelect.sync === 'function') window.CoreSelect.sync(modal);
                if (window.CoreDatepicker && typeof window.CoreDatepicker.mount === 'function') window.CoreDatepicker.mount(modal);
                if (window.CoreFilePond && typeof window.CoreFilePond.mount === 'function') window.CoreFilePond.mount(modal);
            });
        };
        const goalForm = document.getElementById('coaching-goal-modal-form');
        const goalTitle = document.getElementById('coaching-goal-modal-title');
        const goalSubmit = goalForm ? goalForm.querySelector('button[type="submit"]') : null;
        const goalField = (name) => goalForm ? goalForm.querySelector('[name="' + name + '"]') : null;
        const setGoalDate = (value) => {
            const field = goalField('due_date');
            if (!field) return;
            if (window.CoreDatepicker && typeof window.CoreDatepicker.setValue === 'function') {
                window.CoreDatepicker.setValue(field, value || '', false);
                return;
            }
            field.value = value || '';
        };
        const openGoalCreate = () => {
            if (!goalForm) return;
            goalForm.reset();
            const goalId = goalForm.querySelector('[data-coaching-goal-id]');
            if (goalId) goalId.value = '';
            setGoalDate('');
            if (window.CoreSelect && typeof window.CoreSelect.sync === 'function') window.CoreSelect.sync(goalForm);
            if (goalTitle) goalTitle.textContent = 'Añadir objetivo';
            if (goalSubmit) goalSubmit.innerHTML = '<i data-core-icon="plus" class="mr-1 inline h-4 w-4"></i> Guardar objetivo';
            open('coaching-goal-modal', '#coaching-goal-title');
        };
        const openGoalEdit = (button) => {
            if (!goalForm) return;
            const values = {
                goal_id: button.dataset.goalId || '',
                title: button.dataset.goalTitle || '',
                description: button.dataset.goalDescription || '',
                metric_label: button.dataset.goalMetric || '',
                due_date: button.dataset.goalDueDate || '',
                progress_percent: button.dataset.goalProgress || '0',
                status: button.dataset.goalStatus || 'active'
            };
            Object.keys(values).forEach((name) => {
                const field = goalField(name);
                if (field && name !== 'due_date') field.value = values[name];
            });
            setGoalDate(values.due_date);
            if (window.CoreSelect && typeof window.CoreSelect.sync === 'function') window.CoreSelect.sync(goalForm);
            if (goalTitle) goalTitle.textContent = 'Editar objetivo';
            if (goalSubmit) goalSubmit.innerHTML = '<i data-core-icon="check" class="mr-1 inline h-4 w-4"></i> Guardar cambios';
            open('coaching-goal-modal', '#coaching-goal-title');
        };
        const actionForm = document.getElementById('coaching-action-modal-form');
        const actionTitle = document.getElementById('coaching-action-modal-title');
        const actionSubmit = actionForm ? actionForm.querySelector('button[type="submit"]') : null;
        const actionField = (name) => actionForm ? actionForm.querySelector('[name="' + name + '"]') : null;
        const setActionDate = (value) => {
            const field = actionField('due_at');
            if (!field) return;
            if (window.CoreDatepicker && typeof window.CoreDatepicker.setValue === 'function') {
                window.CoreDatepicker.setValue(field, value || '', false);
                return;
            }
            field.value = value || '';
        };
        const openActionCreate = (button) => {
            if (!actionForm) return;
            actionForm.reset();
            const actionId = actionForm.querySelector('[data-coaching-action-id]');
            if (actionId) actionId.value = '';
            const goal = actionField('goal_id');
            if (goal) goal.value = button && button.dataset.goalId ? button.dataset.goalId : '';
            const session = actionField('session_id');
            if (session) session.value = '';
            setActionDate('');
            if (window.CoreSelect && typeof window.CoreSelect.sync === 'function') window.CoreSelect.sync(actionForm);
            if (actionTitle) actionTitle.textContent = 'Añadir compromiso';
            if (actionSubmit) actionSubmit.innerHTML = '<i data-core-icon="list-checks" class="mr-1 inline h-4 w-4"></i> Guardar compromiso';
            open('coaching-action-modal', '#coaching-action-title');
        };
        const openActionEdit = (button) => {
            if (!actionForm) return;
            const values = { action_id: button.dataset.actionId || '', goal_id: button.dataset.actionGoalId || '', session_id: button.dataset.actionSessionId || '', title: button.dataset.actionTitle || '', description: button.dataset.actionDescription || '', status: button.dataset.actionStatus || 'pending', priority: button.dataset.actionPriority || 'medium', owner_user_id: button.dataset.actionOwnerId || '' };
            Object.keys(values).forEach((name) => { const field = actionField(name); if (field) field.value = values[name]; });
            setActionDate(button.dataset.actionDueAt || '');
            const createTask = actionField('create_task');
            if (createTask) createTask.checked = false;
            if (window.CoreSelect && typeof window.CoreSelect.sync === 'function') window.CoreSelect.sync(actionForm);
            if (actionTitle) actionTitle.textContent = 'Editar compromiso';
            if (actionSubmit) actionSubmit.innerHTML = '<i data-core-icon="check" class="mr-1 inline h-4 w-4"></i> Guardar cambios';
            open('coaching-action-modal', '#coaching-action-title');
        };
        const sessionForm = document.getElementById('coaching-session-modal-form');
        const sessionTitle = document.getElementById('coaching-session-modal-title');
        const sessionSubmitLabel = sessionForm ? sessionForm.querySelector('[data-coaching-session-submit-label]') : null;
        const sessionField = (name) => sessionForm ? sessionForm.querySelector('[name="' + name + '"]') : null;
        const setSessionDate = (name, value) => {
            const field = sessionField(name);
            if (!field) return;
            if (window.CoreDatepicker && typeof window.CoreDatepicker.setValue === 'function') {
                window.CoreDatepicker.setValue(field, value || '', false);
                return;
            }
            field.value = value || '';
        };
        const openSessionCreate = () => {
            if (!sessionForm) return;
            sessionForm.reset();
            const sessionId = sessionForm.querySelector('[data-coaching-session-id]');
            if (sessionId) sessionId.value = '';
            setSessionDate('start_at', '');
            setSessionDate('end_at', '');
            if (window.CoreSelect && typeof window.CoreSelect.sync === 'function') window.CoreSelect.sync(sessionForm);
            if (sessionTitle) sessionTitle.textContent = 'Programar sesión';
            if (sessionSubmitLabel) sessionSubmitLabel.textContent = 'Programar sesión';
            open('coaching-session-modal', '#coaching-session-title');
        };
        const openSessionEdit = (button) => {
            if (!sessionForm) return;
            const values = { session_id: button.dataset.sessionId || '', title: button.dataset.sessionTitle || '', status: button.dataset.sessionStatus || 'scheduled', attendance_status: button.dataset.sessionAttendance || 'pending', notes: button.dataset.sessionNotes || '', agenda: button.dataset.sessionAgenda || '', private_notes: button.dataset.sessionPrivateNotes || '', shared_summary: button.dataset.sessionSharedSummary || '', decisions: button.dataset.sessionDecisions || '', next_steps: button.dataset.sessionNextSteps || '', session_rating: button.dataset.sessionRating || '' };
            Object.keys(values).forEach((name) => { const field = sessionField(name); if (field) field.value = values[name]; });
            setSessionDate('start_at', button.dataset.sessionStartAt || '');
            setSessionDate('end_at', button.dataset.sessionEndAt || '');
            if (window.CoreSelect && typeof window.CoreSelect.sync === 'function') window.CoreSelect.sync(sessionForm);
            if (sessionTitle) sessionTitle.textContent = 'Registrar resultado';
            if (sessionSubmitLabel) sessionSubmitLabel.textContent = 'Guardar resultado';
            open('coaching-session-modal', '#coaching-session-title');
        };
        root.querySelectorAll('[data-coaching-open-goal]').forEach((button) => button.addEventListener('click', openGoalCreate));
        root.querySelectorAll('[data-coaching-edit-goal]').forEach((button) => button.addEventListener('click', () => openGoalEdit(button)));
        root.querySelectorAll('[data-coaching-open-action]').forEach((button) => button.addEventListener('click', () => openActionCreate(button)));
        root.querySelectorAll('[data-coaching-edit-action]').forEach((button) => button.addEventListener('click', () => openActionEdit(button)));
        root.querySelectorAll('[data-coaching-open-session]').forEach((button) => button.addEventListener('click', openSessionCreate));
        root.querySelectorAll('[data-coaching-edit-session]').forEach((button) => button.addEventListener('click', () => openSessionEdit(button)));
        root.querySelectorAll('[data-coaching-open-checkin]').forEach((button) => button.addEventListener('click', () => open('coaching-checkin-modal', '#coaching-checkin-title')));
        root.querySelectorAll('[data-coaching-open-note]').forEach((button) => button.addEventListener('click', () => open('coaching-note-modal', '#coaching-note-title')));
        root.querySelectorAll('[data-coaching-open-media]').forEach((button) => button.addEventListener('click', () => open('coaching-media-modal', '#coaching-media-file')));
        document.querySelectorAll('[data-coaching-open-goal], [data-coaching-open-action], [data-coaching-open-session], [data-coaching-open-checkin], [data-coaching-open-note], [data-coaching-open-media]').forEach((button) => {
            if (root.contains(button)) return;
            if (button.dataset.coachingExternalBound === '1') return;
            button.dataset.coachingExternalBound = '1';
            button.addEventListener('click', () => {
                if (button.hasAttribute('data-coaching-open-goal')) {
                    openGoalCreate();
                    return;
                }
                if (button.hasAttribute('data-coaching-open-action')) {
                    openActionCreate(button);
                    return;
                }
                if (button.hasAttribute('data-coaching-open-session')) {
                    openSessionCreate();
                    return;
                }
                const kind = button.hasAttribute('data-coaching-open-checkin') ? ['coaching-checkin-modal', '#coaching-checkin-title'] : button.hasAttribute('data-coaching-open-note') ? ['coaching-note-modal', '#coaching-note-title'] : ['coaching-media-modal', '#coaching-media-file'];
                open(kind[0], kind[1]);
            });
        });
    })();
    </script>
</div>
