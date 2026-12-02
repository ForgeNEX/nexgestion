<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

/** @var PDO $pdo */
$catalogs = coaching_catalogs();
coaching_ensure_phase_three_schema($pdo);
$schemaReady = true;
$engagements = [];
$clients = coaching_client_options($pdo);
$users = coaching_user_options($pdo);
$stats = ['active' => 0, 'average' => 0, 'sessions' => 0, 'blocked' => 0, 'actions' => 0, 'overdue_actions' => 0];
$operationalActions = [];

try {
    $pdo->query('SELECT 1 FROM coaching_engagements LIMIT 1');
    $pdo->query('SELECT 1 FROM coaching_goals LIMIT 1');
    $pdo->query('SELECT 1 FROM coaching_sessions LIMIT 1');
    $stats['active'] = (int) $pdo->query("SELECT COUNT(*) FROM coaching_engagements WHERE status = 'active'")->fetchColumn();
    $stats['average'] = coaching_normalize_progress(round((float) $pdo->query('SELECT COALESCE(AVG(progress_percent), 0) FROM coaching_engagements WHERE status != \'closed\'')->fetchColumn()));
    $nextSession = $pdo->prepare("SELECT COUNT(*) FROM coaching_sessions WHERE start_at >= ? AND start_at < ?");
    $nextSession->execute([date('Y-m-d H:i:s'), date('Y-m-d H:i:s', strtotime('+7 days'))]);
    $stats['sessions'] = (int) $nextSession->fetchColumn();
    $stats['blocked'] = (int) $pdo->query("SELECT COUNT(*) FROM coaching_goals WHERE status = 'blocked'")->fetchColumn();
    if (coaching_table_exists($pdo, 'coaching_actions')) {
        $stats['actions'] = (int) $pdo->query("SELECT COUNT(*) FROM coaching_actions WHERE status NOT IN ('completed')")->fetchColumn();
        $stats['overdue_actions'] = (int) $pdo->query("SELECT COUNT(*) FROM coaching_actions WHERE status NOT IN ('completed') AND due_at IS NOT NULL AND due_at < CURRENT_TIMESTAMP")->fetchColumn();
        $actionStmt = $pdo->query("SELECT a.*, e.title AS engagement_title FROM coaching_actions a INNER JOIN coaching_engagements e ON e.id = a.engagement_id WHERE a.status NOT IN ('completed') ORDER BY CASE a.status WHEN 'blocked' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END, CASE WHEN a.due_at IS NULL THEN 1 ELSE 0 END, a.due_at, a.id DESC LIMIT 12");
        $operationalActions = $actionStmt ? ($actionStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }
    $stmt = $pdo->query(
        'SELECT e.*, c.name AS client_name, u.name AS coach_name,
            (SELECT COUNT(*) FROM coaching_goals g WHERE g.engagement_id = e.id) AS goal_count,
            (SELECT COUNT(*) FROM coaching_sessions s WHERE s.engagement_id = e.id AND s.start_at >= CURRENT_TIMESTAMP) AS session_count
         FROM coaching_engagements e
         LEFT JOIN clients c ON c.id = e.client_id
         LEFT JOIN users u ON u.id = e.coach_user_id
         ORDER BY CASE e.status WHEN \'active\' THEN 0 WHEN \'paused\' THEN 1 ELSE 2 END, e.updated_at DESC, e.id DESC
         LIMIT 50'
    );
    $engagements = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) {
    $schemaReady = false;
}

$chartConfig = [
    'chart' => ['type' => 'bar', 'height' => 220, 'toolbar' => ['show' => false]],
    'series' => [[
        'name' => 'Progreso',
        'data' => array_map(static fn (array $row): int => coaching_normalize_progress($row['progress_percent'] ?? 0), array_slice($engagements, 0, 8)),
    ]],
    'xaxis' => ['categories' => array_map(static fn (array $row): string => mb_strimwidth((string) $row['title'], 0, 24, '…'), array_slice($engagements, 0, 8))],
    'yaxis' => ['max' => 100],
    'colors' => ['#7c3aed'],
    'dataLabels' => ['enabled' => true],
    'plotOptions' => ['bar' => ['borderRadius' => 6, 'columnWidth' => '48%']],
    'grid' => ['strokeDashArray' => 3],
];

$moduleHeroKey = 'dashboard';
$moduleHeroTitle = 'Coaching';
$moduleHeroDescription = 'Convierte visión en objetivos, sesiones y acciones sostenibles.';
ob_start();
?>
<button id="coaching-new-engagement-button" type="button" data-coaching-open-engagement class="<?php echo s(ui_button_classes('primary', 'sm')); ?>">
    <i data-core-icon="sparkles" class="h-4 w-4"></i>
    Nuevo acompañamiento
</button>
<?php
$moduleHeroActionsHtml = (string) ob_get_clean();
include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div id="coaching-root" data-module-root="coaching" class="space-y-5">
    <?php if (!$schemaReady): ?>
        <section data-ds-accent="warning" class="rounded-xl border border-[var(--ds-accent-border)] bg-[var(--ds-accent-surface)] p-4" role="alert">
            <p data-ds-accent-role="text" class="font-semibold">El esquema de Coaching todavía no está instalado.</p>
            <p data-ds-accent-role="text" class="mt-1 text-sm">Activa o reinstala el módulo para ejecutar sus migraciones MySQL/SQLite.</p>
        </section>
    <?php else: ?>
        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5" aria-label="Resumen de coaching">
            <?php foreach ([
                ['label' => 'Acompañamientos activos', 'value' => $stats['active'], 'icon' => 'users-round', 'accent' => 'special', 'detail' => 'Personas, equipos y negocios'],
                ['label' => 'Progreso medio', 'value' => $stats['average'] . '%', 'icon' => 'trending-up', 'accent' => 'success', 'detail' => 'Objetivos en marcha'],
                ['label' => 'Sesiones próximas', 'value' => $stats['sessions'], 'icon' => 'calendar-clock', 'accent' => 'info', 'detail' => 'Próximos 7 días'],
                ['label' => 'Acciones pendientes', 'value' => $stats['actions'], 'icon' => 'list-checks', 'accent' => $stats['overdue_actions'] > 0 ? 'warning' : 'success', 'detail' => $stats['overdue_actions'] . ' vencidas'],
                ['label' => 'Bloqueos', 'value' => $stats['blocked'], 'icon' => 'triangle-alert', 'accent' => $stats['blocked'] > 0 ? 'warning' : 'success', 'detail' => 'Requieren conversación'],
            ] as $kpi): ?>
                <article class="rounded-xl border border-secondary/10 bg-surface p-4" data-ds-component="kpi">
                    <div class="flex items-start justify-between gap-3">
                        <p class="label-mono text-[10px] uppercase tracking-[0.14em] text-secondary"><?php echo coaching_escape($kpi['label']); ?></p>
                        <span data-ds-component="icon-tile" data-ds-accent="<?php echo coaching_escape($kpi['accent']); ?>" class="inline-flex h-8 w-8 items-center justify-center rounded-lg">
                            <i data-core-icon="<?php echo coaching_escape($kpi['icon']); ?>" class="h-4 w-4"></i>
                        </span>
                    </div>
                    <p class="mt-3 text-3xl font-display font-bold text-primary"><?php echo coaching_escape((string) $kpi['value']); ?></p>
                    <p class="mt-1 text-xs text-secondary"><?php echo coaching_escape($kpi['detail']); ?></p>
                </article>
            <?php endforeach; ?>
        </section>

        <section class="rounded-xl border border-secondary/10 bg-surface p-5" aria-labelledby="coaching-operational-title">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div><p class="label-mono text-[10px] uppercase tracking-[0.14em] text-secondary">Ejecución</p><h2 id="coaching-operational-title" class="mt-1 text-xl font-display font-bold text-primary">Lo que necesita movimiento</h2><p class="mt-1 text-sm text-secondary">Compromisos pendientes, vencidos o bloqueados en tus acompañamientos.</p></div>
                <span data-ds-component="badge" data-ds-accent="warning" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes('warning', 'soft', 'xs', true)); ?>"><?php echo (int) $stats['overdue_actions']; ?> vencidas</span>
            </div>
            <?php if (!$operationalActions): ?>
                <div class="mt-4 rounded-lg border border-dashed border-secondary/20 bg-neutral/30 p-5 text-center text-sm text-secondary">No hay compromisos pendientes. Añade acciones desde un expediente para convertir la conversación en movimiento.</div>
            <?php else: ?>
                <div class="mt-4 grid gap-2 md:grid-cols-2 xl:grid-cols-3">
                    <?php foreach ($operationalActions as $operationalAction): $actionStatus = $catalogs['action_statuses'][$operationalAction['status']] ?? $catalogs['action_statuses']['pending']; $dueTs = !empty($operationalAction['due_at']) ? strtotime((string) $operationalAction['due_at']) : false; $isOverdue = $dueTs !== false && $dueTs < time(); ?>
                        <a href="router.php?view=coaching_engagement&id=<?php echo (int) $operationalAction['engagement_id']; ?>" hx-get="router.php?view=coaching_engagement&id=<?php echo (int) $operationalAction['engagement_id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="rounded-lg border border-secondary/10 bg-neutral/25 p-3 hover:border-tertiary/40">
                            <div class="flex items-start justify-between gap-2"><p class="font-semibold text-primary"><?php echo coaching_escape((string) $operationalAction['title']); ?></p><span data-ds-component="badge" data-ds-accent="<?php echo coaching_escape($actionStatus['accent']); ?>" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes($actionStatus['accent'], 'soft', 'xs', true)); ?> shrink-0"><?php echo coaching_escape($actionStatus['label']); ?></span></div>
                            <p class="mt-1 text-xs text-secondary"><?php echo coaching_escape((string) $operationalAction['engagement_title']); ?></p>
                            <p class="mt-2 label-mono text-[9px] <?php echo $isOverdue ? '' : 'text-secondary'; ?>" <?php echo $isOverdue ? 'data-ds-accent="danger" data-ds-accent-role="text"' : ''; ?>><?php echo $operationalAction['due_at'] ? ($isOverdue ? 'Vencida · ' : 'Vence · ') . coaching_escape(coaching_format_datetime((string) $operationalAction['due_at'])) : 'Sin fecha límite'; ?></p>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="rounded-xl border border-secondary/10 bg-surface p-5" aria-labelledby="coaching-quick-actions-title">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="label-mono text-[10px] uppercase tracking-[0.14em] text-secondary">Vista general</p>
                    <h2 id="coaching-quick-actions-title" class="mt-1 text-xl font-display font-bold text-primary">¿Qué quieres mover hoy?</h2>
                    <p class="mt-1 text-sm text-secondary">Abre una conversación, revisa el avance o continúa con un expediente.</p>
                </div>
                <span class="rounded-full px-2.5 py-1 label-mono text-[9px] <?php echo s(ui_badge_skin_classes('special', 'soft')); ?>">MVP · no clínico</span>
            </div>
            <div class="mt-4 grid gap-3 md:grid-cols-3">
                <button type="button" data-coaching-open-engagement class="group flex items-start gap-3 rounded-lg border border-tertiary/20 bg-tertiary/5 p-4 text-left hover:border-tertiary/50 hover:bg-tertiary/10">
                    <span data-ds-component="icon-tile" data-ds-accent="primary" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg"><i data-core-icon="plus" class="h-4 w-4"></i></span>
                    <span><strong class="block text-sm text-primary">Nuevo acompañamiento</strong><span class="mt-1 block text-xs text-secondary">Define dirección, resultado y responsable.</span></span>
                </button>
                <?php if (!$engagements): ?>
                    <form hx-post="router.php?view=coaching_panel&action=demo_seed" hx-target="#main-content">
                        <button type="submit" class="group flex h-full w-full items-start gap-3 rounded-lg border border-secondary/15 bg-neutral/30 p-4 text-left hover:border-tertiary/40 hover:bg-neutral/60">
                            <span data-ds-component="icon-tile" data-ds-accent="special" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg"><i data-core-icon="wand-sparkles" class="h-4 w-4"></i></span>
                            <span><strong class="block text-sm text-primary">Cargar recorrido de ejemplo</strong><span class="mt-1 block text-xs text-secondary">Explora el MVP con datos listos.</span></span>
                        </button>
                    </form>
                <?php else: ?>
                    <button type="button" data-coaching-scroll-to="coaching-engagements-table" class="group flex items-start gap-3 rounded-lg border border-secondary/15 bg-neutral/30 p-4 text-left hover:border-tertiary/40 hover:bg-neutral/60">
                        <span data-ds-component="icon-tile" data-ds-accent="info" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg"><i data-core-icon="list-checks" class="h-4 w-4"></i></span>
                        <span><strong class="block text-sm text-primary">Revisar acompañamientos</strong><span class="mt-1 block text-xs text-secondary">Abre un expediente y trabaja sus objetivos.</span></span>
                    </button>
                <?php endif; ?>
                <button type="button" data-coaching-scroll-to="coaching-progress-title" class="group flex items-start gap-3 rounded-lg border border-secondary/15 bg-neutral/30 p-4 text-left hover:border-tertiary/40 hover:bg-neutral/60">
                    <span data-ds-component="icon-tile" data-ds-accent="success" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg"><i data-core-icon="trending-up" class="h-4 w-4"></i></span>
                    <span><strong class="block text-sm text-primary">Ver mapa de avance</strong><span class="mt-1 block text-xs text-secondary">Compara el movimiento de tus expedientes.</span></span>
                </button>
            </div>
        </section>

        <section class="rounded-xl border border-secondary/10 bg-surface p-5" aria-labelledby="coaching-progress-title">
            <div class="flex items-start justify-between gap-4">
                <div><p class="label-mono text-[10px] uppercase tracking-[0.14em] text-secondary">Mapa de avance</p><h2 id="coaching-progress-title" class="mt-1 text-xl font-display font-bold text-primary">La conversación se convierte en movimiento</h2></div>
                <span class="label-mono text-[10px] text-secondary">Progreso por expediente</span>
            </div>
            <?php if ($engagements): ?><div data-crm-chart="echarts" data-chart-config='<?php echo coaching_escape((string) json_encode($chartConfig, JSON_UNESCAPED_UNICODE)); ?>' class="mt-4 min-h-[220px]"></div><?php else: ?>
                <div class="mt-5 rounded-lg border border-dashed border-secondary/20 bg-neutral/30 p-8 text-center"><i data-core-icon="route" data-ds-accent="special" data-ds-accent-role="icon" class="mx-auto h-8 w-8"></i><p class="mt-3 font-semibold text-primary">Tu mapa aparecerá aquí</p><p class="mt-1 text-sm text-secondary">Crea el primer acompañamiento para empezar.</p></div>
            <?php endif; ?>
            <div class="mt-4 grid gap-3 sm:grid-cols-3">
                <div class="rounded-lg bg-neutral/60 p-3"><p class="label-mono text-[9px] text-secondary">1 · Dirección</p><p class="mt-1 text-sm font-semibold text-primary">Visión y resultado deseado</p></div>
                <div class="rounded-lg bg-neutral/60 p-3"><p class="label-mono text-[9px] text-secondary">2 · Ejecución</p><p class="mt-1 text-sm font-semibold text-primary">Objetivos y acciones</p></div>
                <div class="rounded-lg bg-neutral/60 p-3"><p class="label-mono text-[9px] text-secondary">3 · Revisión</p><p class="mt-1 text-sm font-semibold text-primary">Sesiones y progreso</p></div>
            </div>
        </section>

        <?php
        ob_start();
        foreach ($engagements as $engagement):
            $type = $catalogs['types'][$engagement['coaching_type']] ?? $catalogs['types']['personal'];
            $status = $catalogs['statuses'][$engagement['status']] ?? $catalogs['statuses']['active'];
            $clientName = trim((string) ($engagement['client_name'] ?? '')) ?: 'Sin cliente vinculado';
            $progress = coaching_normalize_progress($engagement['progress_percent'] ?? 0);
        ?>
            <tr class="border-t border-secondary/10 hover:bg-neutral/20">
                <td data-core-list-column="title" class="px-4 py-3 min-w-[260px]"><a href="router.php?view=coaching_engagement&id=<?php echo (int) $engagement['id']; ?>" hx-get="router.php?view=coaching_engagement&id=<?php echo (int) $engagement['id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-semibold text-primary hover:text-tertiary"><?php echo coaching_escape((string) $engagement['title']); ?></a><p class="mt-1 label-mono text-[9px] text-secondary"><?php echo coaching_escape($type['label']); ?> · <?php echo coaching_escape($clientName); ?></p></td>
                <td data-core-list-column="status" class="px-4 py-3"><span data-ds-component="badge" data-ds-accent="<?php echo coaching_escape($status['accent']); ?>" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes($status['accent'], 'soft', 'xs', true)); ?>"><?php echo coaching_escape($status['label']); ?></span></td>
                <td data-core-list-column="progress" class="px-4 py-3 min-w-[160px]"><div class="flex items-center gap-2"><div data-ds-component="progress" data-ds-accent="<?php echo coaching_escape($status['accent']); ?>" class="h-2 flex-1"><div data-ds-accent-role="indicator" class="h-full" style="width: <?php echo $progress; ?>%"></div></div><span class="label-mono text-[10px] text-primary"><?php echo $progress; ?>%</span></div><p class="mt-1 label-mono text-[9px] text-secondary"><?php echo (int) $engagement['goal_count']; ?> objetivos · <?php echo (int) $engagement['session_count']; ?> sesiones futuras</p></td>
                <td data-core-list-column="review" class="px-4 py-3 text-sm text-secondary"><?php echo coaching_escape(coaching_format_date($engagement['next_review_date'] ?? null)); ?></td>
                <td data-core-list-column="actions" class="px-4 py-3 text-right"><a href="router.php?view=coaching_engagement&id=<?php echo (int) $engagement['id']; ?>" hx-get="router.php?view=coaching_engagement&id=<?php echo (int) $engagement['id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir <i data-core-icon="arrow-up-right" class="h-3.5 w-3.5"></i></a></td>
            </tr>
        <?php endforeach;
        $tableRowsHtml = (string) ob_get_clean();
        $tableColumns = [
            ['id' => 'title', 'label' => 'Acompañamiento', 'class' => 'px-4 py-3 label-mono text-[10px] text-secondary'],
            ['id' => 'status', 'label' => 'Estado', 'class' => 'px-4 py-3 label-mono text-[10px] text-secondary'],
            ['id' => 'progress', 'label' => 'Progreso', 'class' => 'px-4 py-3 label-mono text-[10px] text-secondary'],
            ['id' => 'review', 'label' => 'Próxima revisión', 'class' => 'px-4 py-3 label-mono text-[10px] text-secondary'],
            ['id' => 'actions', 'label' => 'Acciones', 'align' => 'right', 'class' => 'px-4 py-3 label-mono text-[10px] text-secondary'],
        ];
        $tableEmptyMessage = 'No hay acompañamientos todavía.';
        $tableId = 'coaching-engagements-table';
        $tableWrapperClass = 'overflow-hidden rounded-xl border border-secondary/10 bg-surface';
        $tableScrollClass = 'overflow-x-auto';
        $tableClass = 'w-full min-w-[900px] border-collapse text-left';
        $tableWrapperAttributes = ['data-core-list' => 'coaching_engagements', 'data-core-list-contract' => 'v1', 'data-core-list-preferences' => 'coaching_engagements_v1'];
        include __DIR__ . '/../../../views/partials/core_table.php';
        ?>

        <div id="coaching-engagement-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport">
                <section role="dialog" aria-modal="true" aria-labelledby="coaching-engagement-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                    <header class="core-pines-modal__header">
                        <div><p class="core-pines-modal__eyebrow">Coaching · Dirección</p><h3 id="coaching-engagement-modal-title" class="core-pines-modal__title">Nuevo acompañamiento</h3><p class="core-pines-modal__description">Define el punto de partida antes de convertirlo en objetivos y sesiones.</p></div>
                        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg" aria-label="Cerrar nuevo acompañamiento">×</button>
                    </header>
                    <form id="coaching-engagement-modal-form" hx-post="router.php?view=coaching_panel&action=engagement_save" hx-target="#main-content" hx-swap="innerHTML" hx-on::after-request="if (event.detail.successful) window.CorePines.closeModal('coaching-engagement-modal')" class="core-pines-modal__form">
                        <div class="core-pines-modal__body grid gap-4 md:grid-cols-2">
                            <div class="core-pines-modal__field md:col-span-2"><label for="coaching-engagement-title">Nombre del acompañamiento</label><input id="coaching-engagement-title" name="title" required maxlength="190" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>" placeholder="Ej. Impulso comercial 90 días"></div>
                            <div class="core-pines-modal__field"><label for="coaching-engagement-type">Tipo</label><select id="coaching-engagement-type" name="coaching_type" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><?php foreach ($catalogs['types'] as $key => $item): ?><option value="<?php echo coaching_escape($key); ?>"><?php echo coaching_escape($item['label']); ?></option><?php endforeach; ?></select></div>
                            <div class="core-pines-modal__field"><label for="coaching-engagement-client">Cliente CRM</label><select id="coaching-engagement-client" name="client_id" data-core-select data-core-select-placeholder="Seleccionar cliente" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="">Sin vincular todavía</option><?php foreach ($clients as $client): ?><option value="<?php echo (int) $client['id']; ?>"><?php echo coaching_escape((string) $client['name']); ?></option><?php endforeach; ?></select></div>
                            <div class="core-pines-modal__field md:col-span-2"><label for="coaching-engagement-objective">Resultado deseado</label><textarea id="coaching-engagement-objective" name="objective" rows="3" class="core-pines-modal__input <?php echo s(ui_field_classes('textarea')); ?>" placeholder="¿Qué tendría que ser diferente al terminar?"></textarea></div>
                            <?php foreach ([['name' => 'start_date', 'label' => 'Inicio'], ['name' => 'target_date', 'label' => 'Objetivo'], ['name' => 'next_review_date', 'label' => 'Próxima revisión']] as $dateField): ?>
                                <div class="core-pines-modal__field"><label for="coaching-engagement-<?php echo coaching_escape($dateField['name']); ?>"><?php echo coaching_escape($dateField['label']); ?></label><input id="coaching-engagement-<?php echo coaching_escape($dateField['name']); ?>" type="text" name="<?php echo coaching_escape($dateField['name']); ?>" data-core-datepicker data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <?php endforeach; ?>
                            <div class="core-pines-modal__field"><label for="coaching-engagement-coach">Coach responsable</label><select id="coaching-engagement-coach" name="coach_user_id" data-core-select data-core-select-placeholder="Coach responsable" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="">Usuario actual</option><?php foreach ($users as $user): ?><option value="<?php echo (int) $user['id']; ?>"><?php echo coaching_escape((string) $user['name']); ?></option><?php endforeach; ?></select></div>
                        </div>
                        <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo s(ui_button_classes('secondary', 'sm')); ?>">Cancelar</button><button type="submit" class="core-pines-modal__primary-action <?php echo s(ui_button_classes('primary', 'sm')); ?>"><i data-core-icon="plus" class="mr-1 inline h-4 w-4"></i> Crear acompañamiento</button></footer>
                    </form>
                </section>
            </div>
        </div>
        <script>
        (function () {
            const root = document.getElementById('coaching-root');
            const modal = document.getElementById('coaching-engagement-modal');
            if (!root) return;
            root.querySelectorAll('[data-coaching-scroll-to]').forEach((button) => {
                button.addEventListener('click', () => {
                    const target = document.getElementById(button.dataset.coachingScrollTo || '');
                    if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
            });
            if (!modal || root.dataset.coachingModalBound === '1') return;
            root.dataset.coachingModalBound = '1';
            if (window.CorePines && typeof window.CorePines.mountModals === 'function') window.CorePines.mountModals(root);
            const open = () => {
                if (!window.CorePines || typeof window.CorePines.openModal !== 'function') return;
                window.CorePines.openModal('coaching-engagement-modal', { initialFocus: '#coaching-engagement-title' });
                window.requestAnimationFrame(() => {
                    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') window.CoreSelect.mount(modal);
                    if (window.CoreDatepicker && typeof window.CoreDatepicker.mount === 'function') window.CoreDatepicker.mount(modal);
                });
            };
            document.querySelectorAll('[data-coaching-open-engagement]').forEach((button) => button.addEventListener('click', open));
        })();
        </script>
    <?php endif; ?>
</div>
