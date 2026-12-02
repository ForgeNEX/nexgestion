<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

tr_workshop_ensure_operational_schema($pdo);
$settings = tr_settings_get($pdo);
$statuses = ['recibido', 'diagnostico', 'esperando_aprobacion', 'esperando_piezas', 'reparando', 'control_calidad', 'listo_entrega', 'entregado'];

$cards = [
    'active' => 0,
    'pending_approval' => 0,
    'waiting_parts' => 0,
    'late_delivery' => 0,
    'due_payments' => 0,
    'delivered_30d' => 0,
];
$statusCounts = array_fill_keys($statuses, 0);
$dailyLabels = [];
$dailyValues = [];
$supplyCounts = ['to_order' => 0, 'ordered' => 0, 'received' => 0, 'installed' => 0];
$payments = ['pending' => 0, 'partial' => 0, 'paid' => 0, 'waived' => 0];
$topTechs = [];
$dailyFocusRows = [];
$dailyFocusCounters = ['stalled' => 0, 'due_today' => 0, 'unassigned' => 0, 'high_priority' => 0];
$now = new DateTimeImmutable('now');
$cutoff30d = date('Y-m-d H:i:s', strtotime('-30 days'));
$cutoff14d = date('Y-m-d H:i:s', strtotime('-14 days'));

try {
    $cards['active'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_tr_work_orders WHERE status <> 'entregado'")->fetchColumn();
    $cards['pending_approval'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_tr_work_orders WHERE status = 'esperando_aprobacion'")->fetchColumn();
    $cards['waiting_parts'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_tr_work_orders WHERE status = 'esperando_piezas'")->fetchColumn();
    $cards['late_delivery'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_tr_work_orders WHERE status <> 'entregado' AND promised_delivery_at IS NOT NULL AND promised_delivery_at <> '' AND promised_delivery_at < CURRENT_TIMESTAMP")->fetchColumn();
    $cards['due_payments'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_tr_work_orders WHERE status = 'entregado' AND COALESCE(payment_status, 'pending') <> 'paid'")->fetchColumn();
    $deliveredStmt = $pdo->prepare("SELECT COUNT(*) FROM mod_tr_work_orders WHERE status = 'entregado' AND closed_at IS NOT NULL AND closed_at >= ?");
    $deliveredStmt->execute([$cutoff30d]);
    $cards['delivered_30d'] = (int) $deliveredStmt->fetchColumn();

    $statusStmt = $pdo->query("SELECT status, COUNT(*) AS total FROM mod_tr_work_orders GROUP BY status");
    foreach (($statusStmt ? $statusStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $statusKey = (string) ($row['status'] ?? '');
        if (isset($statusCounts[$statusKey])) {
            $statusCounts[$statusKey] = (int) ($row['total'] ?? 0);
        }
    }

    for ($i = 13; $i >= 0; $i--) {
        $date = new DateTimeImmutable("-{$i} day");
        $dailyLabels[] = $date->format('d/m');
        $dailyValues[$date->format('Y-m-d')] = 0;
    }
    $dailyStmt = $pdo->prepare("
        SELECT DATE(opened_at) AS day_key, COUNT(*) AS total
        FROM mod_tr_work_orders
        WHERE opened_at >= ?
        GROUP BY DATE(opened_at)
        ORDER BY day_key ASC
    ");
    $dailyStmt->execute([$cutoff14d]);
    foreach (($dailyStmt ? $dailyStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $key = (string) ($row['day_key'] ?? '');
        if (array_key_exists($key, $dailyValues)) {
            $dailyValues[$key] = (int) ($row['total'] ?? 0);
        }
    }

    $supplyStmt = $pdo->query("
        SELECT COALESCE(supply_status, 'stock') AS supply_status, COUNT(*) AS total
        FROM mod_tr_parts_used
        WHERE COALESCE(supply_status, 'stock') IN ('to_order','ordered','received','installed')
        GROUP BY COALESCE(supply_status, 'stock')
    ");
    foreach (($supplyStmt ? $supplyStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $key = (string) ($row['supply_status'] ?? '');
        if (isset($supplyCounts[$key])) {
            $supplyCounts[$key] = (int) ($row['total'] ?? 0);
        }
    }

    $paymentStmt = $pdo->query("
        SELECT COALESCE(payment_status, 'pending') AS payment_status, COUNT(*) AS total
        FROM mod_tr_work_orders
        GROUP BY COALESCE(payment_status, 'pending')
    ");
    foreach (($paymentStmt ? $paymentStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $key = (string) ($row['payment_status'] ?? 'pending');
        if (isset($payments[$key])) {
            $payments[$key] = (int) ($row['total'] ?? 0);
        }
    }

    $techStmt = $pdo->query("
        SELECT COALESCE(u.name, 'Sin asignar') AS technician_name, COUNT(*) AS total
        FROM mod_tr_work_orders o
        LEFT JOIN users u ON u.id = o.assigned_user_id
        WHERE o.status <> 'entregado'
        GROUP BY COALESCE(u.name, 'Sin asignar')
        ORDER BY total DESC
        LIMIT 6
    ");
    $topTechs = $techStmt ? ($techStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    $focusStmt = $pdo->query("
        SELECT o.id, o.status, o.priority, o.promised_delivery_at, o.assigned_user_id,
               COALESCE(se.status_since, o.opened_at, o.created_at) AS status_since,
               c.name AS client_name, v.plate, v.brand, v.model, u.name AS assigned_user_name
        FROM mod_tr_work_orders o
        INNER JOIN clients c ON c.id = o.client_id
        INNER JOIN mod_tr_vehicles v ON v.id = o.vehicle_id
        LEFT JOIN users u ON u.id = o.assigned_user_id
        LEFT JOIN (
            SELECT work_order_id, MAX(event_at) AS status_since
            FROM mod_tr_work_order_events
            WHERE event_type = 'status'
            GROUP BY work_order_id
        ) se ON se.work_order_id = o.id
        WHERE o.status <> 'entregado'
        ORDER BY o.updated_at DESC
        LIMIT 500
    ");
    foreach (($focusStmt ? $focusStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $focusRow) {
        $focusStatus = (string) ($focusRow['status'] ?? 'recibido');
        $focusPriority = array_key_exists((string) ($focusRow['priority'] ?? ''), tr_priority_options()) ? (string) $focusRow['priority'] : 'media';
        $elapsedHours = tr_elapsed_hours((string) ($focusRow['status_since'] ?? ''), $now);
        $thresholdHours = tr_status_stale_threshold_hours($settings, $focusStatus);
        $isStalled = $thresholdHours > 0 && $elapsedHours >= $thresholdHours;
        $promisedAt = trim((string) ($focusRow['promised_delivery_at'] ?? ''));
        $promisedTimestamp = $promisedAt !== '' ? strtotime($promisedAt) : false;
        $isLate = $promisedTimestamp !== false && $promisedTimestamp < $now->getTimestamp();
        $isDueToday = $promisedTimestamp !== false && date('Y-m-d', $promisedTimestamp) === $now->format('Y-m-d');
        $isUnassigned = (int) ($focusRow['assigned_user_id'] ?? 0) <= 0;
        $isHighPriority = in_array($focusPriority, ['alta', 'urgente'], true);

        if ($isStalled) { $dailyFocusCounters['stalled']++; }
        if ($isDueToday) { $dailyFocusCounters['due_today']++; }
        if ($isUnassigned) { $dailyFocusCounters['unassigned']++; }
        if ($isHighPriority) { $dailyFocusCounters['high_priority']++; }
        if (!$isStalled && !$isLate && !$isDueToday && !$isUnassigned && !$isHighPriority) {
            continue;
        }

        $focusRow['_priority'] = $focusPriority;
        $focusRow['_elapsed_hours'] = $elapsedHours;
        $focusRow['_is_stalled'] = $isStalled;
        $focusRow['_is_late'] = $isLate;
        $focusRow['_is_due_today'] = $isDueToday;
        $focusRow['_score'] = ($isLate ? 1000 : 0)
            + ($focusPriority === 'urgente' ? 800 : ($focusPriority === 'alta' ? 600 : 0))
            + ($isStalled ? 400 : 0)
            + ($isDueToday ? 300 : 0)
            + ($isUnassigned ? 200 : 0);
        $dailyFocusRows[] = $focusRow;
    }
    usort($dailyFocusRows, static fn(array $a, array $b): int => ((int) ($b['_score'] ?? 0)) <=> ((int) ($a['_score'] ?? 0)));
    $dailyFocusRows = array_slice($dailyFocusRows, 0, 12);
} catch (Throwable $e) {
}

$statusChartLabels = [];
$statusChartValues = [];
foreach ($statuses as $status) {
    $statusChartLabels[] = tr_status_label($settings, $status);
    $statusChartValues[] = (int) ($statusCounts[$status] ?? 0);
}
?>
<div class="space-y-6">
    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" hx-get="router.php?view=tr_recepcion" hx-target="#main-content" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Nueva recepción</button>
            <button type="button" hx-get="router.php?view=tr_agenda" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Abrir agenda</button>
            <button type="button" hx-get="router.php?view=tr_activos" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Órdenes activas</button>
        </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'default';
        $moduleHeroTitle = (string) ($settings['texts']['dashboard_title'] ?? 'Panel Taller');
        $moduleHeroDescription = 'Resumen operativo del taller, compromisos, aprovisionamiento y cobros.';
        include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-6 gap-3">
        <article class="rounded-lg border border-secondary/15 bg-surface p-4"><p class="label-mono text-[10px] text-secondary">Activas</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $cards['active']; ?></p></article>
        <article class="rounded-lg border border-amber-500/25 bg-amber-500/10 p-4"><p class="label-mono text-[10px] text-amber-700">Aprobación</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $cards['pending_approval']; ?></p></article>
        <article class="rounded-lg border border-orange-500/25 bg-orange-500/10 p-4"><p class="label-mono text-[10px] text-orange-700">Esperando piezas</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $cards['waiting_parts']; ?></p></article>
        <article class="rounded-lg border border-red-500/25 bg-red-500/10 p-4"><p class="label-mono text-[10px] text-red-700">Compromiso vencido</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $cards['late_delivery']; ?></p></article>
        <article class="rounded-lg border border-sky-500/25 bg-sky-500/10 p-4"><p class="label-mono text-[10px] text-sky-700">Pendiente cobro</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $cards['due_payments']; ?></p></article>
        <article class="rounded-lg border border-emerald-500/25 bg-emerald-500/10 p-4"><p class="label-mono text-[10px] text-emerald-700">Entregadas 30d</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $cards['delivered_30d']; ?></p></article>
    </section>

    <section class="rounded-lg border border-secondary/10 bg-surface p-5 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Prioridad operativa</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Hoy en taller</h3>
                <p class="text-xs text-secondary mt-1">Compromisos, órdenes sin avance y trabajo que necesita asignación.</p>
            </div>
            <button type="button" hx-get="router.php?view=tr_kanban" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[9px] uppercase">Abrir kanban</button>
        </div>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2">
            <button type="button" hx-get="router.php?view=tr_kanban&amp;attention=stalled" hx-target="#main-content" class="rounded-md border border-red-500/20 bg-red-500/5 px-3 py-2 text-left"><span class="label-mono text-[9px] text-red-700 block">Sin avance</span><span class="text-xl font-display font-bold text-primary"><?php echo (int) $dailyFocusCounters['stalled']; ?></span></button>
            <button type="button" hx-get="router.php?view=tr_kanban&amp;attention=today" hx-target="#main-content" class="rounded-md border border-amber-500/20 bg-amber-500/5 px-3 py-2 text-left"><span class="label-mono text-[9px] text-amber-700 block">Entrega hoy</span><span class="text-xl font-display font-bold text-primary"><?php echo (int) $dailyFocusCounters['due_today']; ?></span></button>
            <button type="button" hx-get="router.php?view=tr_kanban&amp;attention=unassigned" hx-target="#main-content" class="rounded-md border border-secondary/15 bg-neutral/30 px-3 py-2 text-left"><span class="label-mono text-[9px] text-secondary block">Sin responsable</span><span class="text-xl font-display font-bold text-primary"><?php echo (int) $dailyFocusCounters['unassigned']; ?></span></button>
            <button type="button" hx-get="router.php?view=tr_kanban&amp;attention=high" hx-target="#main-content" class="rounded-md border border-orange-500/20 bg-orange-500/5 px-3 py-2 text-left"><span class="label-mono text-[9px] text-orange-700 block">Alta o urgente</span><span class="text-xl font-display font-bold text-primary"><?php echo (int) $dailyFocusCounters['high_priority']; ?></span></button>
        </div>
        <div class="divide-y divide-secondary/10 border-y border-secondary/10">
            <?php if ($dailyFocusRows === []): ?><p class="py-6 text-sm text-secondary text-center">No hay órdenes que requieran atención operativa.</p><?php endif; ?>
            <?php foreach ($dailyFocusRows as $focusRow): ?>
                <article class="py-3 grid grid-cols-1 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)_auto] gap-3 items-center">
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-primary truncate">#<?php echo (int) ($focusRow['id'] ?? 0); ?> · <?php echo s((string) ($focusRow['plate'] ?? '')); ?> · <?php echo s(trim((string) ($focusRow['brand'] ?? '') . ' ' . (string) ($focusRow['model'] ?? ''))); ?></p>
                        <p class="label-mono text-[9px] text-secondary truncate"><?php echo s((string) ($focusRow['client_name'] ?? '')); ?></p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span data-ds-component="badge" data-ds-accent="<?php echo s(tr_priority_accent((string) $focusRow['_priority'])); ?>" class="inline-flex rounded-md border border-secondary/20 bg-neutral px-2 py-1 label-mono text-[9px] text-primary"><?php echo s(tr_priority_label((string) $focusRow['_priority'])); ?></span>
                        <span class="label-mono text-[9px] text-secondary"><?php echo s(tr_status_label($settings, (string) ($focusRow['status'] ?? 'recibido'))); ?> · <?php echo s(tr_format_elapsed_hours((int) $focusRow['_elapsed_hours'])); ?></span>
                        <?php if (!empty($focusRow['_is_stalled'])): ?><span data-ds-component="badge" data-ds-accent="danger" class="inline-flex rounded-md border border-red-500/30 bg-red-500/10 px-2 py-1 label-mono text-[9px] text-red-700">Sin avance</span><?php endif; ?>
                    </div>
                    <div class="min-w-0">
                        <p class="label-mono text-[9px] text-secondary truncate">Resp: <?php echo s((string) (($focusRow['assigned_user_name'] ?? '') !== '' ? $focusRow['assigned_user_name'] : 'Sin asignar')); ?></p>
                        <p class="label-mono text-[9px] <?php echo !empty($focusRow['_is_late']) ? 'text-red-700' : 'text-secondary'; ?> truncate">Entrega: <?php echo s((string) (($focusRow['promised_delivery_at'] ?? '') !== '' ? $focusRow['promised_delivery_at'] : 'Sin compromiso')); ?></p>
                    </div>
                    <button type="button" hx-get="router.php?view=tr_orden&amp;id=<?php echo (int) ($focusRow['id'] ?? 0); ?>" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[9px] uppercase">Abrir</button>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="grid grid-cols-1 xl:grid-cols-3 gap-4">
        <article class="xl:col-span-2 rounded-lg border border-secondary/10 bg-surface p-5 space-y-3">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Entrada</p>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Órdenes recibidas 14 días</h3>
                </div>
                <button type="button" hx-get="router.php?view=tr_recepcion" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[9px] uppercase">Nueva orden</button>
            </div>
            <div id="tr-orders-14d-chart" class="min-h-[280px]"></div>
        </article>

        <article class="rounded-lg border border-secondary/10 bg-surface p-5 space-y-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Flujo</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Estado actual</h3>
            </div>
            <div id="tr-status-chart" class="min-h-[280px]"></div>
        </article>
    </section>

    <section class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <article class="rounded-lg border border-secondary/10 bg-surface p-5 space-y-3">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Aprovisionamiento</p>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Piezas en seguimiento</h3>
                </div>
                <button type="button" hx-get="router.php?view=tr_pedidos" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[9px] uppercase">Abrir pedidos</button>
            </div>
            <div id="tr-supply-chart" class="min-h-[260px]"></div>
        </article>

        <article class="rounded-lg border border-secondary/10 bg-surface p-5 space-y-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Cobro y carga</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Equipo y cobro</h3>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div id="tr-payments-chart" class="min-h-[240px]"></div>
                <div class="space-y-2">
                    <?php if (empty($topTechs)): ?>
                        <p class="label-mono text-[10px] text-secondary">Sin carga asignada todavía.</p>
                    <?php endif; ?>
                    <?php foreach ($topTechs as $tech): ?>
                        <article class="rounded-md border border-secondary/10 bg-neutral/30 px-4 py-3 flex items-center justify-between gap-3">
                            <div>
                                <p class="text-sm font-bold text-primary"><?php echo s((string) ($tech['technician_name'] ?? 'Sin asignar')); ?></p>
                                <p class="label-mono text-[9px] text-secondary">Órdenes activas asignadas</p>
                            </div>
                            <p class="text-2xl font-display font-bold text-primary"><?php echo (int) ($tech['total'] ?? 0); ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </article>
    </section>
</div>
<script>
(() => {
    const ordersLabels = <?php echo json_encode($dailyLabels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const ordersSeries = <?php echo json_encode(array_values($dailyValues), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const statusLabels = <?php echo json_encode($statusChartLabels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const statusSeries = <?php echo json_encode($statusChartValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const supplyLabels = <?php echo json_encode([
        'Pendiente de pedir',
        'Pedida',
        'Recibida',
        'Montada',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const supplySeries = <?php echo json_encode([
        (int) $supplyCounts['to_order'],
        (int) $supplyCounts['ordered'],
        (int) $supplyCounts['received'],
        (int) $supplyCounts['installed'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const paymentLabels = <?php echo json_encode(['Pendiente', 'Parcial', 'Cobrado', 'Sin cobro'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const paymentSeries = <?php echo json_encode([
        (int) $payments['pending'],
        (int) $payments['partial'],
        (int) $payments['paid'],
        (int) $payments['waived'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

    if (window.CRMECharts && typeof window.CRMECharts.render === 'function') {
        const hasValidBox = (el) => {
            if (!el) return false;
            const rect = el.getBoundingClientRect();
            return Number.isFinite(rect.width) && Number.isFinite(rect.height) && rect.width > 0;
        };
        const mk = (selector, options) => {
            const el = document.querySelector(selector);
            if (!el) return;
            el.innerHTML = '';
            if (!hasValidBox(el)) {
                window.requestAnimationFrame(() => mk(selector, options));
                return;
            }
            try {
                window.CRMECharts.render(el, options);
            } catch (error) {
                console.error('TR panel chart render error', selector, error);
            }
        };
        const bootCharts = () => {
            mk('#tr-orders-14d-chart', {
                chart: { type: 'area', height: 280, toolbar: { show: false } },
                series: [{ name: 'Órdenes', data: ordersSeries }],
                xaxis: { categories: ordersLabels },
                stroke: { curve: 'smooth', width: 3 },
                colors: ['#0f766e'],
                fill: { type: 'gradient', gradient: { opacityFrom: 0.35, opacityTo: 0.05 } },
                dataLabels: { enabled: false },
                grid: { borderColor: 'rgba(148,163,184,.15)' }
            });

            mk('#tr-status-chart', {
                chart: { type: 'donut', height: 280 },
                series: statusSeries,
                labels: statusLabels,
                legend: { position: 'bottom' },
                dataLabels: { enabled: true }
            });

            mk('#tr-supply-chart', {
                chart: { type: 'bar', height: 260, toolbar: { show: false } },
                series: [{ name: 'Piezas', data: supplySeries }],
                xaxis: { categories: supplyLabels },
                colors: ['#ea580c'],
                dataLabels: { enabled: false },
                grid: { borderColor: 'rgba(148,163,184,.15)' }
            });

            mk('#tr-payments-chart', {
                chart: { type: 'pie', height: 240 },
                series: paymentSeries,
                labels: paymentLabels,
                legend: { position: 'bottom' }
            });
        };
        window.requestAnimationFrame(() => window.requestAnimationFrame(bootCharts));
        return;
    }

    const fallback = (selector, title, values) => {
        const el = document.querySelector(selector);
        if (!el) return;
        el.innerHTML = `<div class="rounded-md border border-secondary/10 bg-neutral/20 p-4"><p class="label-mono text-[10px] text-secondary mb-2">${title}</p><pre class="text-xs text-primary whitespace-pre-wrap">${values}</pre></div>`;
    };
    fallback('#tr-orders-14d-chart', 'Órdenes 14 días', JSON.stringify(ordersSeries));
    fallback('#tr-status-chart', 'Estados', JSON.stringify(statusSeries));
    fallback('#tr-supply-chart', 'Piezas', JSON.stringify(supplySeries));
    fallback('#tr-payments-chart', 'Cobro', JSON.stringify(paymentSeries));
})();
</script>
