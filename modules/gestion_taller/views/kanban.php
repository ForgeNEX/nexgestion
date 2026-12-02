<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';
gt_workshop_ensure_operational_schema($pdo);

// Tablero único (1.7.0): el kanban por estados se unificó en «Flujo operativo»
// (gtot_flujo), que tiene sus mismos filtros y el arrastre entre columnas. Las URL
// guardadas de este tablero llevan allí con los filtros equivalentes.
if (is_file(__DIR__ . '/gtot_flujo.php')) {
    $_GET = array_intersect_key($_GET, array_flip(['q', 'assigned_user_id', 'priority', 'attention'])) + ['view' => 'gtot_flujo'];
    include __DIR__ . '/gtot_flujo.php';
    return;
}

$statuses = ['recibido', 'diagnostico', 'esperando_aprobacion', 'esperando_piezas', 'reparando', 'control_calidad', 'listo_entrega', 'entregado'];
$statusPalette = [
    'recibido' => ['column' => 'border-sky-500/20 bg-sky-500/5', 'header' => 'bg-sky-500 text-white', 'count' => 'bg-white/20 text-white', 'color' => '#0ea5e9', 'description' => 'Orden recibida y pendiente de iniciar diagnóstico.'],
    'diagnostico' => ['column' => 'border-indigo-500/20 bg-indigo-500/5', 'header' => 'bg-indigo-500 text-white', 'count' => 'bg-white/20 text-white', 'color' => '#6366f1', 'description' => 'El equipo está identificando la avería y el alcance técnico.'],
    'esperando_aprobacion' => ['column' => 'border-amber-500/20 bg-amber-500/5', 'header' => 'bg-amber-400 text-amber-950', 'count' => 'bg-amber-950/10 text-amber-950', 'color' => '#f59e0b', 'description' => 'El presupuesto o la intervención esperan decisión del cliente.'],
    'esperando_piezas' => ['column' => 'border-orange-500/20 bg-orange-500/5', 'header' => 'bg-orange-500 text-white', 'count' => 'bg-white/20 text-white', 'color' => '#f97316', 'description' => 'La reparación está bloqueada por aprovisionamiento.'],
    'reparando' => ['column' => 'border-fuchsia-500/20 bg-fuchsia-500/5', 'header' => 'bg-fuchsia-500 text-white', 'count' => 'bg-white/20 text-white', 'color' => '#d946ef', 'description' => 'La orden está en ejecución en el taller.'],
    'control_calidad' => ['column' => 'border-violet-500/20 bg-violet-500/5', 'header' => 'bg-violet-500 text-white', 'count' => 'bg-white/20 text-white', 'color' => '#8b5cf6', 'description' => 'La reparación está terminada y pendiente de revisión final.'],
    'listo_entrega' => ['column' => 'border-emerald-500/20 bg-emerald-500/5', 'header' => 'bg-emerald-500 text-white', 'count' => 'bg-white/20 text-white', 'color' => '#10b981', 'description' => 'El vehículo está listo para coordinar la entrega.'],
    'entregado' => ['column' => 'border-slate-400/20 bg-slate-500/5', 'header' => 'bg-slate-600 text-white', 'count' => 'bg-white/20 text-white', 'color' => '#475569', 'description' => 'La orden está cerrada y el vehículo ya fue entregado.'],
];
$settings = gt_settings_get($pdo);
$labels = (array) ($settings['status_labels'] ?? []);
$kanbanStatusLabels = [];
$kanbanStatusColors = [];
foreach ($statuses as $status) {
    $kanbanStatusLabels[$status] = (string) ($labels[$status] ?? strtoupper(str_replace('_', ' ', $status)));
    $kanbanStatusColors[$status] = (string) (($statusPalette[$status] ?? $statusPalette['recibido'])['color'] ?? '#64748b');
}
$priorityOptions = gt_priority_options();
$staffUsers = gt_fetch_active_users_basic($pdo, 400);
$assignedUserId = max(0, (int) ($_GET['assigned_user_id'] ?? 0));
$priorityFilter = strtolower(trim((string) ($_GET['priority'] ?? '')));
if ($priorityFilter !== '' && !array_key_exists($priorityFilter, $priorityOptions)) {
    $priorityFilter = '';
}
$attentionOptions = [
    '' => 'Todas las órdenes',
    'late' => 'Compromiso vencido',
    'today' => 'Entrega hoy',
    'stalled' => 'Sin avance',
    'unassigned' => 'Sin responsable',
    'high' => 'Alta o urgente',
];
$attentionFilter = strtolower(trim((string) ($_GET['attention'] ?? '')));
if (!array_key_exists($attentionFilter, $attentionOptions)) {
    $attentionFilter = '';
}
$now = new DateTimeImmutable('now');
$rows = [];
$byStatus = [];
foreach ($statuses as $s) {
    $byStatus[$s] = [];
}

try {
    $where = ['1=1'];
    $params = [];

    // Permisos por rol: sin «Ver órdenes de otros», solo las asignadas o con tareas propias.
    $gtpHook = __DIR__ . '/../lib/permisos.php';
    if (is_file($gtpHook)) {
        require_once $gtpHook;
        if (function_exists('gt_perm_filtro_asignadas')) {
            [$gtpSql, $gtpParams] = gt_perm_filtro_asignadas($pdo, 'o');
            if ($gtpSql !== '') {
                $where[] = $gtpSql;
                $params += $gtpParams;
            }
        }
    }
    if ($assignedUserId > 0) {
        $where[] = 'o.assigned_user_id = :assigned_user_id';
        $params[':assigned_user_id'] = $assignedUserId;
    }
    if ($priorityFilter !== '') {
        $where[] = 'o.priority = :priority';
        $params[':priority'] = $priorityFilter;
    }
    if ($attentionFilter !== '') {
        $where[] = "o.status <> 'entregado'";
    }
    $whereSql = implode(' AND ', $where);
    $sql = "SELECT o.id,o.client_id,o.status,o.breakdown_reason,o.public_code,o.opened_at,o.updated_at,o.general_notes,o.order_type,o.priority,o.assigned_user_id,o.promised_delivery_at,o.payment_status,o.paid_amount,
                   COALESCE(se.status_since, o.opened_at, o.created_at) AS status_since,
                   (
                       SELECT COUNT(*)
                       FROM mod_gt_parts_used pu
                       WHERE pu.work_order_id = o.id
                         AND COALESCE(pu.supply_status, 'stock') IN ('to_order','ordered')
                   ) AS pending_parts_count,
                   (
                       SELECT COUNT(*)
                       FROM mod_gt_parts_used pu
                       WHERE pu.work_order_id = o.id
                         AND COALESCE(pu.supply_status, 'stock') IN ('to_order','ordered')
                         AND pu.expected_at IS NOT NULL
                         AND pu.expected_at <> ''
                         AND pu.expected_at < CURRENT_TIMESTAMP
                   ) AS overdue_parts_count,
                   c.name AS client_name,c.email AS client_email,v.id AS vehicle_id,v.plate,v.brand,v.model,v.model_year,v.mileage,u.name AS assigned_user_name
            FROM mod_gt_work_orders o
            INNER JOIN clients c ON c.id=o.client_id
            INNER JOIN mod_gt_vehicles v ON v.id=o.vehicle_id
            LEFT JOIN users u ON u.id=o.assigned_user_id
            LEFT JOIN (
                SELECT work_order_id, MAX(event_at) AS status_since
                FROM mod_gt_work_order_events
                WHERE event_type = 'status'
                GROUP BY work_order_id
            ) se ON se.work_order_id = o.id
            WHERE {$whereSql}
            ORDER BY CASE o.priority WHEN 'urgente' THEN 1 WHEN 'alta' THEN 2 WHEN 'media' THEN 3 ELSE 4 END, o.updated_at DESC
            LIMIT 500";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
}

// Nº de orden correlativo (sección de facturación, si existe).
$gtfNumerosKanban = [];
if (is_file(__DIR__ . '/../lib/facturacion.php')) {
    require_once __DIR__ . '/../lib/facturacion.php';
    $gtfNumerosKanban = function_exists('gtf_numeros') ? gtf_numeros($pdo, array_column($rows, 'id')) : [];
}
// Fase de «Orden de trabajo y flujo operativo» (solo si el taller usa esa sección).
$gtotFasesKanban = [];
$gtotHook = __DIR__ . '/../lib/orden_flujo.php';
if (is_file($gtotHook)) {
    require_once $gtotHook;
    if (function_exists('gtot_fases_de_ordenes')) {
        $gtotFasesKanban = gtot_fases_de_ordenes($pdo, array_column($rows, 'id'));
    }
}

foreach ($rows as $r) {
    $priority = array_key_exists((string) ($r['priority'] ?? ''), $priorityOptions) ? (string) $r['priority'] : 'media';
    $elapsedHours = gt_elapsed_hours((string) ($r['status_since'] ?? ''), $now);
    $thresholdHours = gt_status_stale_threshold_hours($settings, (string) ($r['status'] ?? 'recibido'));
    $isStalled = (string) ($r['status'] ?? '') !== 'entregado' && $thresholdHours > 0 && $elapsedHours >= $thresholdHours;
    $promisedAt = trim((string) ($r['promised_delivery_at'] ?? ''));
    $promisedTimestamp = $promisedAt !== '' ? strtotime($promisedAt) : false;
    $isLate = (string) ($r['status'] ?? '') !== 'entregado' && $promisedTimestamp !== false && $promisedTimestamp < $now->getTimestamp();
    $isDueToday = (string) ($r['status'] ?? '') !== 'entregado' && $promisedTimestamp !== false && date('Y-m-d', $promisedTimestamp) === $now->format('Y-m-d');
    $isUnassigned = (int) ($r['assigned_user_id'] ?? 0) <= 0;
    $matchesAttention = match ($attentionFilter) {
        'late' => $isLate,
        'today' => $isDueToday,
        'stalled' => $isStalled,
        'unassigned' => $isUnassigned,
        'high' => in_array($priority, ['alta', 'urgente'], true),
        default => true,
    };
    if (!$matchesAttention) {
        continue;
    }
    $r['_priority'] = $priority;
    $r['_elapsed_hours'] = $elapsedHours;
    $r['_is_stalled'] = $isStalled;
    $r['_is_late'] = $isLate;
    $s = (string) ($r['status'] ?? 'recibido');
    if (!isset($byStatus[$s])) {
        $s = 'recibido';
    }
    $byStatus[$s][] = $r;
}
?>
<div class="space-y-6" data-gt-kanban-root="1">
    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" hx-get="router.php?view=gt_recepcion" hx-target="#main-content" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Nueva recepción</button>
            <button type="button" hx-get="router.php?view=gt_activos" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Órdenes activas</button>
        </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'default';
        $moduleHeroTitle = (string) ($settings['texts']['kanban_title'] ?? 'Kanban de Estados');
        $moduleHeroDescription = 'Mueve las órdenes entre etapas y abre su detalle operativo.';
        require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gt_kanban'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <form id="gt-kanban-filters" hx-get="router.php?view=gt_kanban" hx-target="#main-content" hx-swap="innerHTML" class="rounded-lg border border-secondary/10 bg-surface p-4 grid grid-cols-1 md:grid-cols-2 xl:grid-cols-[1fr_1fr_1fr_auto] gap-3 items-end">
        <div>
            <label class="label-mono text-[10px] text-secondary block mb-1">Responsable</label>
            <select name="assigned_user_id" data-core-select data-core-select-placeholder="Todo el equipo" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <option value="">Todo el equipo</option>
                <?php foreach ($staffUsers as $staff): ?><option value="<?php echo (int) ($staff['id'] ?? 0); ?>" <?php echo $assignedUserId === (int) ($staff['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($staff['name'] ?? 'Usuario')); ?></option><?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="label-mono text-[10px] text-secondary block mb-1">Prioridad</label>
            <select name="priority" data-core-select data-core-select-search="false" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <option value="">Todas las prioridades</option>
                <?php foreach ($priorityOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $priorityFilter === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="label-mono text-[10px] text-secondary block mb-1">Atención</label>
            <select name="attention" data-core-select data-core-select-search="false" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <?php foreach ($attentionOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $attentionFilter === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Aplicar</button>
            <button type="button" hx-get="router.php?view=gt_kanban" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Limpiar</button>
        </div>
    </form>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4" id="gt-kanban-board">
        <?php foreach ($statuses as $status): ?>
            <?php $palette = $statusPalette[$status] ?? $statusPalette['recibido']; $statusLabel = (string) ($labels[$status] ?? strtoupper(str_replace('_', ' ', $status))); ?>
            <section class="rounded-lg border <?php echo s($palette['column']); ?> p-3 min-h-[360px]" data-kanban-column="1" data-status="<?php echo s($status); ?>">
                <header class="flex items-center justify-between mb-4 px-3 py-2 rounded-md <?php echo s($palette['header']); ?> shadow-xs" data-core-pines-tooltip="1" data-tooltip-content="<?php echo s($palette['description']); ?>">
                    <h3 class="font-display font-semibold uppercase tracking-tight text-sm"><?php echo s($statusLabel); ?></h3>
                    <span class="inline-flex px-2 py-0.5 rounded-xs label-mono text-[10px] <?php echo s($palette['count']); ?>" data-kanban-count><?php echo count($byStatus[$status]); ?></span>
                </header>
                <div class="space-y-2 min-h-[280px]" data-kanban-body>
                    <?php foreach ($byStatus[$status] as $r): ?>
                        <?php
                        $vehicle = trim((string) ($r['brand'] ?? '') . ' ' . (string) ($r['model'] ?? ''));
                        $vehicleMeta = trim($vehicle . ' ' . (string) ($r['model_year'] ?? ''));
                        $promisedAt = trim((string) ($r['promised_delivery_at'] ?? ''));
                        $isLate = !empty($r['_is_late']);
                        $isStalled = !empty($r['_is_stalled']);
                        $priority = (string) ($r['_priority'] ?? 'media');
                        $stageAgeLabel = gt_format_elapsed_hours((int) ($r['_elapsed_hours'] ?? 0));
                        ?>
                        <article
                            class="bg-surface border border-secondary/20 border-l-4 rounded-md shadow-xs p-3 space-y-2 cursor-move hover:border-tertiary/40 transition-all duration-200 ease-out"
                            style="--gt-kanban-card-color: <?php echo s($palette['color']); ?>; border-left-color: var(--gt-kanban-card-color);"
                            draggable="<?php echo (string) ($r['status'] ?? '') === 'entregado' ? 'false' : 'true'; ?>"
                            role="button"
                            tabindex="0"
                            aria-label="Abrir orden #<?php echo (int) $r['id']; ?>, matrícula <?php echo s((string) $r['plate']); ?>"
                            data-kanban-card="1"
                            data-order-id="<?php echo (int) $r['id']; ?>"
                            data-order-status="<?php echo s((string) $r['status']); ?>"
                            data-order-client-id="<?php echo (int) ($r['client_id'] ?? 0); ?>"
                            data-order-vehicle-id="<?php echo (int) ($r['vehicle_id'] ?? 0); ?>"
                            data-modal-id="<?php echo (int) $r['id']; ?>"
                            data-modal-plate="<?php echo s((string) $r['plate']); ?>"
                            data-modal-client="<?php echo s((string) $r['client_name']); ?>"
                            data-modal-email="<?php echo s((string) ($r['client_email'] ?? '')); ?>"
                            data-modal-reason="<?php echo s((string) ($r['breakdown_reason'] ?? '')); ?>"
                            data-modal-code="<?php echo s((string) ($r['public_code'] ?? '')); ?>"
                            data-modal-opened="<?php echo s((string) ($r['opened_at'] ?? '')); ?>"
                            data-modal-updated="<?php echo s((string) ($r['updated_at'] ?? '')); ?>"
                            data-modal-vehicle="<?php echo s($vehicleMeta); ?>"
                            data-modal-km="<?php echo s((string) ($r['mileage'] ?? '')); ?>"
                            data-modal-notes="<?php echo s((string) ($r['general_notes'] ?? '')); ?>"
                            data-modal-assigned="<?php echo s((string) ($r['assigned_user_name'] ?? '')); ?>"
                            data-modal-promised="<?php echo s($promisedAt); ?>"
                            data-modal-order-type="<?php echo s((string) ($r['order_type'] ?? '')); ?>"
                            data-modal-payment-status="<?php echo s(gt_payment_status_options()[(string) ($r['payment_status'] ?? 'pending')] ?? 'Pendiente'); ?>"
                            data-modal-paid-amount="<?php echo s(number_format((float) ($r['paid_amount'] ?? 0), 2)); ?>"
                            data-modal-pending-parts="<?php echo (int) ($r['pending_parts_count'] ?? 0); ?>"
                            data-modal-overdue-parts="<?php echo (int) ($r['overdue_parts_count'] ?? 0); ?>"
                            data-modal-priority="<?php echo s(gt_priority_label($priority)); ?>"
                            data-modal-stage-age="<?php echo s($stageAgeLabel); ?>"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center rounded-xs bg-secondary/5 px-1.5 py-0.5 label-mono text-[9px] text-secondary/80" data-core-pines-tooltip="1" data-tooltip-content="Código interno de la orden">#<?php echo (int) $r['id']; ?></span>
                                    <?php if (isset($gtfNumerosKanban[(int) $r['id']])): ?><span class="label-mono text-[9px] text-primary font-semibold" title="Nº de orden"><?php echo s($gtfNumerosKanban[(int) $r['id']]); ?></span><?php endif; ?><?php if ((string) ($r['public_code'] ?? '') !== ''): ?><span class="label-mono text-[9px] text-secondary truncate max-w-[130px]" title="Código de seguimiento"><?php echo s((string) $r['public_code']); ?></span><?php endif; ?>
                                </div>
                                <div class="flex items-center gap-1 shrink-0">
                                    <button type="button" hx-get="router.php?view=gtot_orden&id=<?php echo (int) $r['id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtot_orden&id=<?php echo (int) $r['id']; ?>" data-kanban-interactive="1" class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-secondary/15 bg-surface text-secondary hover:border-tertiary/40 hover:text-tertiary transition-colors" title="Abrir ficha de la orden" aria-label="Abrir ficha de la orden #<?php echo (int) $r['id']; ?>"><i <?php echo core_icon_attrs('eye', 'h-3.5 w-3.5'); ?>></i></button>
                                    <?php if ((int) ($r['client_id'] ?? 0) > 0): ?><button type="button" hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) $r['client_id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=clientes&modo=detalle&id=<?php echo (int) $r['client_id']; ?>" data-kanban-interactive="1" data-core-hover-card="1" data-hover-entity-type="client" data-hover-entity-id="<?php echo (int) $r['client_id']; ?>" class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-secondary/15 bg-surface text-secondary hover:border-tertiary/40 hover:text-tertiary transition-colors" title="Abrir ficha del cliente" aria-label="Abrir ficha de <?php echo s((string) $r['client_name']); ?>"><i <?php echo core_icon_attrs('user-round', 'h-3.5 w-3.5'); ?>></i></button><?php endif; ?>
                                </div>
                            </div>
                            <div class="min-w-0">
                                <?php if ((int) ($r['client_id'] ?? 0) > 0): ?><button type="button" hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) $r['client_id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=clientes&modo=detalle&id=<?php echo (int) $r['client_id']; ?>" data-kanban-interactive="1" data-core-hover-card="1" data-hover-entity-type="client" data-hover-entity-id="<?php echo (int) $r['client_id']; ?>" class="block max-w-full text-left font-display font-semibold text-primary leading-tight text-sm truncate hover:text-tertiary transition-colors" title="Abrir ficha del cliente"><?php echo s((string) $r['client_name']); ?></button><?php else: ?><p class="font-display font-semibold text-primary leading-tight text-sm truncate"><?php echo s((string) $r['client_name']); ?></p><?php endif; ?>
                                <button type="button" data-kanban-open-card="1" data-kanban-interactive="1" class="mt-1 block max-w-full text-left label-mono text-[9px] text-secondary truncate hover:text-tertiary transition-colors" title="Ver vehículo relacionado en la orden" aria-label="Ver vehículo relacionado en la orden"><span class="font-semibold"><?php echo s((string) $r['plate']); ?></span><?php echo $vehicleMeta !== '' ? ' · ' . s($vehicleMeta) : ''; ?></button>
                                <p class="label-mono text-[9px] text-secondary truncate" title="Motivo de avería"><?php echo s((string) ($r['breakdown_reason'] ?? '')); ?></p>
                            </div>
                            <div class="mt-2 space-y-1">
                                <div class="flex flex-wrap items-center gap-1">
                                    <span data-ds-component="badge" data-ds-accent="<?php echo s(gt_priority_accent($priority)); ?>" class="inline-flex rounded-md border border-secondary/20 bg-surface px-2 py-1 label-mono text-[9px] text-primary"><?php echo s(gt_priority_label($priority)); ?></span>
                                    <span data-card-status-label class="inline-flex rounded-md border border-secondary/15 bg-neutral/60 px-2 py-1 label-mono text-[9px] text-secondary" data-core-pines-tooltip="1" data-tooltip-content="Etapa actual de la orden"><?php echo s($statusLabel); ?></span>
                                    <span data-card-stage-age class="label-mono text-[9px] text-secondary"><?php echo s($stageAgeLabel); ?> en etapa</span>
                                    <?php $gtotFk = $gtotFasesKanban[(int) $r['id']] ?? null; if ($gtotFk !== null && ($gtotFk['label'] !== '' && mb_strtolower($gtotFk['label'], 'UTF-8') !== mb_strtolower((string) $statusLabel, 'UTF-8') || $gtotFk['pausada'])): ?><span class="inline-flex rounded-md border border-tertiary/25 bg-tertiary/5 px-2 py-1 label-mono text-[9px] text-tertiary" title="Fase en el flujo operativo">Fase: <?php echo s($gtotFk['label']); ?><?php echo $gtotFk['pausada'] ? ' · en pausa' : ''; ?></span><?php endif; ?>
                                    <?php if ($isStalled): ?><span data-card-stalled data-ds-component="badge" data-ds-accent="danger" class="inline-flex rounded-md border border-red-500/30 bg-red-500/10 px-2 py-1 label-mono text-[9px] text-red-700">Sin avance</span><?php endif; ?>
                                </div>
                                <p class="label-mono text-[9px] text-secondary truncate" title="Responsable técnico">Resp: <?php echo s((string) (($r['assigned_user_name'] ?? '') !== '' ? $r['assigned_user_name'] : 'Sin asignar')); ?></p>
                                <?php if ($promisedAt !== ''): ?>
                                    <span class="inline-flex items-center gap-1 rounded-md border px-2 py-1 text-[9px] label-mono <?php echo $isLate ? 'border-red-500/30 bg-red-500/10 text-red-700' : 'border-amber-500/30 bg-amber-500/10 text-amber-700'; ?>">
                                        <span class="inline-flex h-2 w-2 rounded-full <?php echo $isLate ? 'bg-red-500' : 'bg-amber-500'; ?>"></span>
                                        <?php echo s($promisedAt); ?>
                                    </span>
                                <?php endif; ?>
                                <p class="label-mono text-[9px] text-secondary truncate">Cobro: <?php echo s(gt_payment_status_options()[(string) ($r['payment_status'] ?? 'pending')] ?? 'Pendiente'); ?></p>
                                <?php if ((int) ($r['pending_parts_count'] ?? 0) > 0): ?>
                                    <p class="label-mono text-[9px] text-orange-700 truncate">Piezas pendientes: <?php echo (int) ($r['pending_parts_count'] ?? 0); ?></p>
                                <?php endif; ?>
                                <?php if ((int) ($r['overdue_parts_count'] ?? 0) > 0): ?>
                                    <p class="label-mono text-[9px] text-red-700 truncate">Retrasadas: <?php echo (int) ($r['overdue_parts_count'] ?? 0); ?></p>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>

<div id="gt-vehicle-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div id="gt-vehicle-modal-backdrop" data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="gt-vehicle-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <p class="core-pines-modal__eyebrow">Taller · Kanban</p>
                    <h3 id="gt-vehicle-modal-title" class="core-pines-modal__title">Detalle operativo</h3>
                    <p class="core-pines-modal__description">Consulta la orden, el vehículo relacionado y cambia de etapa sin abandonar el tablero.</p>
                </div>
                <button type="button" id="gt-vehicle-modal-close" data-core-pines-modal-close="1" aria-label="Cerrar detalle de la orden" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">
                    <i <?php echo core_icon_attrs('x', 'w-4 h-4'); ?>></i>
                </button>
            </header>
            <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3 p-5">
                <div><p class="label-mono text-[10px] text-secondary">Orden</p><p id="gt-m-id" class="font-bold text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Código</p><p id="gt-m-code" class="font-bold text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Cliente</p><p id="gt-m-client" class="text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Email</p><p id="gt-m-email" class="text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Vehículo</p><p id="gt-m-vehicle" class="text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">KM</p><p id="gt-m-km" class="text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Responsable</p><p id="gt-m-assigned" class="text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Entrega prometida</p><p id="gt-m-promised" class="text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Prioridad</p><p id="gt-m-priority" class="text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Tiempo en etapa</p><p id="gt-m-stage-age" class="text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Tipo orden</p><p id="gt-m-order-type" class="text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Cobro</p><p id="gt-m-payment-status" class="text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Cobrado</p><p id="gt-m-paid-amount" class="text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Piezas pendientes</p><p id="gt-m-pending-parts" class="text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Piezas retrasadas</p><p id="gt-m-overdue-parts" class="text-primary"></p></div>
                <div class="md:col-span-2"><p class="label-mono text-[10px] text-secondary">Motivo</p><p id="gt-m-reason" class="text-primary"></p></div>
                <div class="md:col-span-2"><p class="label-mono text-[10px] text-secondary">Notas</p><p id="gt-m-notes" class="text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Apertura</p><p id="gt-m-opened" class="text-primary"></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Última actualización</p><p id="gt-m-updated" class="text-primary"></p></div>
                <div id="gt-m-status-control" class="md:col-span-2 rounded-lg border border-secondary/15 bg-neutral/30 p-4 space-y-3">
                    <div>
                        <p class="label-mono text-[10px] text-secondary">Cambio de etapa</p>
                        <p class="text-xs text-secondary mt-1">Alternativa accesible al arrastre para teclado y dispositivos táctiles.</p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-[1fr_auto] gap-2 items-end">
                        <select id="gt-m-status" data-core-select data-core-select-search="false" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20" aria-label="Nuevo estado de la orden">
                            <?php foreach ($statuses as $status): ?><option value="<?php echo s($status); ?>"><?php echo s(gt_status_label($settings, $status)); ?></option><?php endforeach; ?>
                        </select>
                        <button id="gt-m-update-status" type="button" class="px-4 py-2 rounded-md border border-secondary/20 bg-surface text-primary label-mono text-[10px] uppercase">Actualizar estado</button>
                    </div>
                </div>
            </div>
            <footer class="core-pines-modal__footer">
                <button id="gt-m-open-client" type="button" class="core-pines-modal__secondary-action" hidden>Abrir cliente</button>
                <button id="gt-m-open-order" type="button" class="core-pines-modal__primary-action">Abrir orden completa</button>
            </footer>
        </section>
    </div>
</div>

<script>
(() => {
    const board = document.getElementById('gt-kanban-board');
    if (!board) return;
    const viewRoot = document.querySelector('[data-gt-kanban-root="1"]');
    const dropUrl = 'router.php?view=gt_kanban&action=update_status';
    const attentionFilter = <?php echo json_encode($attentionFilter, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const statusLabels = <?php echo json_encode($kanbanStatusLabels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const statusColors = <?php echo json_encode($kanbanStatusColors, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const cards = Array.from(board.querySelectorAll('[data-kanban-card="1"]'));
    const columns = Array.from(board.querySelectorAll('[data-kanban-column="1"]'));
    if (cards.length === 0 || columns.length === 0) return;

    const placeholder = document.createElement('div');
    placeholder.className = 'h-20 rounded-md border border-dashed border-tertiary/60 bg-tertiary/5';

    const dragActiveClass = ['opacity-70'];
    const columnActiveClass = ['ring-2', 'ring-tertiary/30'];
    let draggingCard = null;
    let dragOrigin = null;

    const closeModal = () => {
        const modal = document.getElementById('gt-vehicle-modal');
        if (window.CorePines?.closeModal) window.CorePines.closeModal(modal || 'gt-vehicle-modal');
        else modal?.setAttribute('hidden', 'hidden');
    };
    const applyCardStatusTone = (card, status) => {
        const nextStatus = String(status || 'recibido');
        card.dataset.orderStatus = nextStatus;
        card.style.setProperty('--gt-kanban-card-color', statusColors[nextStatus] || '#64748b');
        const label = card.querySelector('[data-card-status-label]');
        if (label) label.textContent = statusLabels[nextStatus] || nextStatus;
    };
    const openModal = (card) => {
        const modal = document.getElementById('gt-vehicle-modal');
        if (!modal || !card) return;
        const setTxt = (id, value) => {
            const el = document.getElementById(id);
            if (el) el.textContent = String(value || '');
        };
        setTxt('gt-m-id', '#' + (card.dataset.modalId || ''));
        setTxt('gt-m-code', card.dataset.modalCode || '');
        setTxt('gt-m-client', card.dataset.modalClient || '');
        setTxt('gt-m-email', card.dataset.modalEmail || '');
        setTxt('gt-m-vehicle', card.dataset.modalVehicle || '');
        setTxt('gt-m-km', card.dataset.modalKm || '');
        setTxt('gt-m-assigned', card.dataset.modalAssigned || 'Sin asignar');
        setTxt('gt-m-promised', card.dataset.modalPromised || 'Sin compromiso');
        setTxt('gt-m-priority', card.dataset.modalPriority || 'Media');
        setTxt('gt-m-stage-age', card.dataset.modalStageAge || 'Menos de 1 h');
        setTxt('gt-m-order-type', card.dataset.modalOrderType || 'reparacion');
        setTxt('gt-m-payment-status', card.dataset.modalPaymentStatus || 'Pendiente');
        setTxt('gt-m-paid-amount', (card.dataset.modalPaidAmount || '0.00') + ' EUR');
        setTxt('gt-m-pending-parts', card.dataset.modalPendingParts || '0');
        setTxt('gt-m-overdue-parts', card.dataset.modalOverdueParts || '0');
        setTxt('gt-m-reason', card.dataset.modalReason || '');
        setTxt('gt-m-notes', card.dataset.modalNotes || '-');
        setTxt('gt-m-opened', card.dataset.modalOpened || '');
        setTxt('gt-m-updated', card.dataset.modalUpdated || '');
        const statusSelect = document.getElementById('gt-m-status');
        const isDelivered = String(card.dataset.orderStatus || '') === 'entregado';
        document.getElementById('gt-m-status-control')?.classList.toggle('hidden', isDelivered);
        if (statusSelect) {
            statusSelect.value = card.dataset.orderStatus || 'recibido';
            statusSelect.dispatchEvent(new Event('change', { bubbles: true }));
            if (window.CoreSelect && typeof window.CoreSelect.sync === 'function') {
                window.CoreSelect.sync(modal);
            }
        }
        const statusBtn = document.getElementById('gt-m-update-status');
        if (statusBtn) {
            statusBtn.onclick = async () => {
                const targetStatus = String(statusSelect?.value || '');
                const previousStatus = String(card.dataset.orderStatus || '');
                const targetColumn = columns.find((column) => String(column.dataset.status || '') === targetStatus);
                const targetBody = targetColumn?.querySelector('[data-kanban-body]');
                if (!targetStatus || targetStatus === previousStatus) {
                    closeModal();
                    return;
                }
                statusBtn.disabled = true;
                try {
                    await persistMove(String(card.dataset.orderId || ''), targetStatus);
                    applyCardStatusTone(card, targetStatus);
                    card.setAttribute('draggable', targetStatus === 'entregado' ? 'false' : 'true');
                    resetStageSignal(card);
                    if ((attentionFilter === 'stalled') || (targetStatus === 'entregado' && attentionFilter !== '')) {
                        card.remove();
                    } else if (targetBody) {
                        targetBody.prepend(card);
                    }
                    refreshCounts();
                    closeModal();
                    if (window.CorePines && typeof window.CorePines.toast === 'function') {
                        window.CorePines.toast({ type: 'success', message: 'Estado actualizado.' });
                    }
                } catch (error) {
                    if (window.CorePines && typeof window.CorePines.toast === 'function') {
                        window.CorePines.toast({ type: 'error', message: error?.message || 'No se pudo mover la orden.' });
                    }
                } finally {
                    statusBtn.disabled = false;
                }
            };
        }
        const btn = document.getElementById('gt-m-open-order');
        if (btn) {
            btn.onclick = () => {
                if (window.htmx) {
                    window.htmx.ajax('GET', `router.php?view=gtot_orden&id=${encodeURIComponent(card.dataset.modalId || '')}`, { target: '#main-content', swap: 'innerHTML' });
                }
                closeModal();
            };
        }
        const clientBtn = document.getElementById('gt-m-open-client');
        const clientId = Number(card.dataset.orderClientId || 0);
        if (clientBtn) {
            clientBtn.hidden = clientId <= 0;
            clientBtn.onclick = () => {
                if (clientId <= 0) return;
                window.htmx?.ajax('GET', `router.php?view=clientes&modo=detalle&id=${encodeURIComponent(String(clientId))}`, { target: '#main-content', swap: 'innerHTML' });
                closeModal();
            };
        }
        window.CorePines?.mountAll?.(viewRoot || board);
        if (window.CorePines?.openModal) window.CorePines.openModal(modal, { initialFocus: '#gt-m-status' });
        else modal.removeAttribute('hidden');
    };

    const cleanupDrag = () => {
        columns.forEach((column) => column.classList.remove(...columnActiveClass));
        if (placeholder.parentNode) placeholder.parentNode.removeChild(placeholder);
    };

    const refreshCounts = () => {
        columns.forEach((column) => {
            const body = column.querySelector('[data-kanban-body]');
            const countEl = column.querySelector('[data-kanban-count]');
            if (!body || !countEl) return;
            countEl.textContent = String(body.querySelectorAll('[data-kanban-card="1"]').length);
        });
    };

    const resetStageSignal = (card) => {
        card.dataset.modalStageAge = 'Menos de 1 h';
        const stageAge = card.querySelector('[data-card-stage-age]');
        if (stageAge) stageAge.textContent = 'Menos de 1 h en etapa';
        card.querySelector('[data-card-stalled]')?.remove();
    };

    const persistMove = async (orderId, status) => {
        const body = new URLSearchParams();
        body.set('work_order_id', orderId);
        body.set('status', status);
        const response = await fetch(dropUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: body.toString(),
            credentials: 'same-origin',
        });
        const ok = response.headers.get('X-Task-Status-Ok') === '1';
        if (!ok) {
            const msg = decodeURIComponent(response.headers.get('X-Task-Status-Error') || 'No se pudo mover la orden.');
            throw new Error(msg);
        }
    };

    cards.forEach((card) => {
        card.addEventListener('click', (event) => {
            if (event.defaultPrevented) return;
            if (draggingCard) return;
            const interactive = event.target instanceof Element ? event.target.closest('[data-kanban-interactive="1"],button,a,input,select,textarea') : null;
            if (interactive) return;
            openModal(card);
        });
        card.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter' && event.key !== ' ') return;
            event.preventDefault();
            openModal(card);
        });

        card.setAttribute('draggable', card.dataset.orderStatus === 'entregado' ? 'false' : 'true');
        card.addEventListener('dragstart', (event) => {
            if (card.dataset.orderStatus === 'entregado') {
                event.preventDefault();
                return;
            }
            draggingCard = card;
            dragOrigin = {
                parent: card.parentNode,
                nextSibling: card.nextSibling,
                status: String(card.dataset.orderStatus || ''),
            };
            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', String(card.dataset.orderId || ''));
            }
            card.classList.add(...dragActiveClass);
        });
        card.addEventListener('dragend', () => {
            card.classList.remove(...dragActiveClass);
            cleanupDrag();
            draggingCard = null;
            dragOrigin = null;
        });
        card.querySelectorAll('[data-kanban-open-card="1"]').forEach((trigger) => {
            trigger.addEventListener('click', (event) => {
                event.preventDefault();
                event.stopPropagation();
                openModal(card);
            });
        });
    });

    columns.forEach((column) => {
        const body = column.querySelector('[data-kanban-body]');
        if (!body) return;

        column.addEventListener('dragover', (event) => {
            if (!draggingCard) return;
            event.preventDefault();
            column.classList.add(...columnActiveClass);
            const siblings = Array.from(body.querySelectorAll('[data-kanban-card="1"]')).filter((el) => el !== draggingCard);
            const next = siblings.find((el) => event.clientY <= el.getBoundingClientRect().top + (el.offsetHeight / 2));
            if (next) body.insertBefore(placeholder, next);
            else body.appendChild(placeholder);
        });
        column.addEventListener('dragleave', (event) => {
            if (!column.contains(event.relatedTarget)) {
                column.classList.remove(...columnActiveClass);
            }
        });
        column.addEventListener('drop', async (event) => {
            if (!draggingCard || !dragOrigin) return;
            event.preventDefault();
            const movedCard = draggingCard;
            const moveOrigin = dragOrigin;
            const targetStatus = String(column.dataset.status || '');
            const orderId = String(movedCard.dataset.orderId || '');
            if (!targetStatus || !orderId) return;

            const dropNextSibling = placeholder.parentNode === body ? placeholder.nextSibling : null;
            cleanupDrag();
            if (dropNextSibling) body.insertBefore(movedCard, dropNextSibling);
            else body.appendChild(movedCard);
            const previousStatus = String(movedCard.dataset.orderStatus || '');
            applyCardStatusTone(movedCard, targetStatus);
            refreshCounts();

            try {
                if (previousStatus !== targetStatus) {
                    await persistMove(orderId, targetStatus);
                    movedCard.setAttribute('draggable', targetStatus === 'entregado' ? 'false' : 'true');
                    resetStageSignal(movedCard);
                    if (attentionFilter === 'stalled' || (targetStatus === 'entregado' && attentionFilter !== '')) {
                        movedCard.remove();
                        refreshCounts();
                    }
                }
            } catch (error) {
                if (moveOrigin.parent) {
                    if (moveOrigin.nextSibling) moveOrigin.parent.insertBefore(movedCard, moveOrigin.nextSibling);
                    else moveOrigin.parent.appendChild(movedCard);
                }
                applyCardStatusTone(movedCard, moveOrigin.status);
                refreshCounts();
                if (window.CorePines && typeof window.CorePines.toast === 'function') {
                    window.CorePines.toast({ type: 'error', message: error?.message || 'No se pudo mover la orden.' });
                }
            }
        });
    });

    window.CorePines?.mountAll?.(viewRoot || board);
})();
</script>
<?php /* El root incluye el modal para que CorePines monte tooltips y relaciones en un único scope. */ ?>
</div>
