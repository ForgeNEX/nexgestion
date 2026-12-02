<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';

gt_workshop_ensure_operational_schema($pdo);
$settings = gt_settings_get($pdo);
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
require_once __DIR__ . '/../lib/panel_indicadores.php';
// Cada bloque va por separado: un fallo en una consulta no deja a cero el resto del panel.
$gtPanelTry = static function (string $bloque, callable $fn): void {
    try {
        $fn();
    } catch (Throwable $e) {
        error_log('[gestion_taller] panel ' . $bloque . ': ' . $e->getMessage());
    }
};

$gtPanelTry('tarjetas', static function () use ($pdo, $cutoff30d, &$cards): void {
    $cards['active'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status <> 'entregado'")->fetchColumn();
    $cards['pending_approval'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status = 'esperando_aprobacion'")->fetchColumn();
    $cards['due_payments'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status = 'entregado' AND COALESCE(payment_status, 'pending') <> 'paid'")->fetchColumn();
    $deliveredStmt = $pdo->prepare("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status = 'entregado' AND closed_at IS NOT NULL AND closed_at >= ?");
    $deliveredStmt->execute([$cutoff30d]);
    $cards['delivered_30d'] = (int) $deliveredStmt->fetchColumn();
});
// Esperando piezas: estado (o pausa por pieza) y también piezas pendientes de pedir o pedidas sin recibir.
$gtPanelTry('esperando piezas', static function () use ($pdo, &$cards): void {
    $cards['waiting_parts'] = (int) $pdo->query('SELECT COUNT(*) FROM mod_gt_work_orders o WHERE ' . gt_panel_sql_esperando_piezas('o'))->fetchColumn();
});

// Compromiso vencido, en PHP: una fecha vacía o mal guardada no se compara como texto con CURRENT_TIMESTAMP.
$gtPanelTry('compromisos', static function () use ($pdo, $now, &$cards): void {
    $stmt = $pdo->query("SELECT promised_delivery_at FROM mod_gt_work_orders WHERE status <> 'entregado' AND promised_delivery_at IS NOT NULL");
    foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : []) as $valor) {
        $ts = gt_panel_fecha_ts((string) $valor);
        if ($ts !== null && $ts < $now->getTimestamp()) {
            $cards['late_delivery']++;
        }
    }
});

// Un solo vocabulario: con el flujo operativo se cuenta y se nombra por FASE.
$gtPanelFases = gtpi_fases($pdo);
$faseCounts = $gtPanelFases !== null ? array_fill_keys(array_keys($gtPanelFases), 0) : [];
$gtPanelTry('fases', static function () use ($pdo, $gtPanelFases, &$faseCounts): void {
    if ($gtPanelFases === null) {
        return;
    }
    $stmt = $pdo->query('SELECT o.status, f.fase, COUNT(*) AS total FROM mod_gt_work_orders o LEFT JOIN mod_gt_ot_ordenes f ON f.work_order_id = o.id GROUP BY o.status, f.fase');
    foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $slug = $row['fase'] !== null ? (string) $row['fase'] : gtpi_fase_sin_fila($pdo, (string) $row['status'])[0];
        $faseCounts[$slug] = ($faseCounts[$slug] ?? 0) + (int) $row['total'];
    }
});

$gtPanelTry('estados', static function () use ($pdo, &$statusCounts): void {
    $statusStmt = $pdo->query("SELECT status, COUNT(*) AS total FROM mod_gt_work_orders GROUP BY status");
    foreach (($statusStmt ? $statusStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $statusKey = (string) ($row['status'] ?? '');
        if (isset($statusCounts[$statusKey])) {
            $statusCounts[$statusKey] = (int) ($row['total'] ?? 0);
        }
    }
});

// Entradas por día: se agrupan en PHP (misma zona horaria que las etiquetas y sin DATE() del motor).
for ($i = 13; $i >= 0; $i--) {
    $date = $now->modify("-{$i} day");
    $dailyLabels[] = $date->format('d/m');
    $dailyValues[$date->format('Y-m-d')] = 0;
}
$gtPanelTry('entradas 14 dias', static function () use ($pdo, $now, &$dailyValues): void {
    $dailyStmt = $pdo->prepare('SELECT COALESCE(opened_at, created_at) AS entrada FROM mod_gt_work_orders WHERE COALESCE(opened_at, created_at) >= ?');
    $dailyStmt->execute([$now->modify('-13 day')->format('Y-m-d 00:00:00')]);
    foreach ($dailyStmt->fetchAll(PDO::FETCH_COLUMN) as $entrada) {
        $ts = gt_panel_fecha_ts((string) $entrada);
        $key = $ts !== null ? date('Y-m-d', $ts) : '';
        if (array_key_exists($key, $dailyValues)) {
            $dailyValues[$key]++;
        }
    }
});

$gtPanelTry('aprovisionamiento', static function () use ($pdo, &$supplyCounts): void {
    $supplyStmt = $pdo->query("
        SELECT COALESCE(supply_status, 'stock') AS supply_status, COUNT(*) AS total
        FROM mod_gt_parts_used
        WHERE COALESCE(supply_status, 'stock') IN ('to_order','ordered','received','installed')
        GROUP BY COALESCE(supply_status, 'stock')
    ");
    foreach (($supplyStmt ? $supplyStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $key = (string) ($row['supply_status'] ?? '');
        if (isset($supplyCounts[$key])) {
            $supplyCounts[$key] = (int) ($row['total'] ?? 0);
        }
    }
});

$gtPanelTry('cobros', static function () use ($pdo, &$payments): void {
    $paymentStmt = $pdo->query("
        SELECT COALESCE(payment_status, 'pending') AS payment_status, COUNT(*) AS total
        FROM mod_gt_work_orders
        GROUP BY COALESCE(payment_status, 'pending')
    ");
    foreach (($paymentStmt ? $paymentStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $key = (string) ($row['payment_status'] ?? 'pending');
        if (isset($payments[$key])) {
            $payments[$key] = (int) ($row['total'] ?? 0);
        }
    }
});

$gtPanelTry('equipo', static function () use ($pdo, &$topTechs): void {
    $techStmt = $pdo->query("
        SELECT COALESCE(u.name, 'Sin asignar') AS technician_name, COUNT(*) AS total
        FROM mod_gt_work_orders o
        LEFT JOIN users u ON u.id = o.assigned_user_id
        WHERE o.status <> 'entregado'
        GROUP BY COALESCE(u.name, 'Sin asignar')
        ORDER BY total DESC
        LIMIT 6
    ");
    $topTechs = $techStmt ? ($techStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
});

$gtPanelTry('hoy en taller', static function () use ($pdo, $settings, $now, &$dailyFocusRows, &$dailyFocusCounters): void {
    // Permisos por rol: sin «Ver órdenes de otros», solo las asignadas o con tareas propias.
    $gtpFocoSql = '';
    $gtpFocoParams = [];
    $gtpHook = __DIR__ . '/../lib/permisos.php';
    if (is_file($gtpHook)) {
        require_once $gtpHook;
        if (function_exists('gt_perm_filtro_asignadas')) {
            [$gtpFocoSql, $gtpFocoParams] = gt_perm_filtro_asignadas($pdo, 'o');
        }
    }
    // LEFT JOIN a cliente y vehículo: una orden con la ficha incompleta también cuenta.
    $focusStmt = $pdo->prepare("
        SELECT o.id, o.status, o.priority, o.promised_delivery_at, o.assigned_user_id,
               COALESCE(se.status_since, o.opened_at, o.created_at) AS status_since,
               c.name AS client_name, v.plate, v.brand, v.model, u.name AS assigned_user_name
        FROM mod_gt_work_orders o
        LEFT JOIN clients c ON c.id = o.client_id
        LEFT JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
        LEFT JOIN users u ON u.id = o.assigned_user_id
        LEFT JOIN (
            SELECT work_order_id, MAX(event_at) AS status_since
            FROM mod_gt_work_order_events
            WHERE event_type = 'status'
            GROUP BY work_order_id
        ) se ON se.work_order_id = o.id
        WHERE o.status <> 'entregado'" . ($gtpFocoSql !== '' ? ' AND ' . $gtpFocoSql : '') . "
        ORDER BY o.updated_at DESC
        LIMIT 500
    ");
    $focusStmt->execute($gtpFocoParams);
    $hoy = $now->format('Y-m-d');
    foreach ($focusStmt->fetchAll(PDO::FETCH_ASSOC) as $focusRow) {
        $focusStatus = (string) ($focusRow['status'] ?? 'recibido');
        $focusPriority = array_key_exists((string) ($focusRow['priority'] ?? ''), gt_priority_options()) ? (string) $focusRow['priority'] : 'media';
        $elapsedHours = gt_elapsed_hours((string) ($focusRow['status_since'] ?? ''), $now);
        $thresholdHours = gt_status_stale_threshold_hours($settings, $focusStatus);
        $isStalled = $thresholdHours > 0 && $elapsedHours >= $thresholdHours;
        $promisedAt = trim((string) ($focusRow['promised_delivery_at'] ?? ''));
        $promisedTimestamp = gt_panel_fecha_ts($promisedAt);
        // «Entrega hoy»: la fecha prometida es hoy, esté o no pasada ya la hora (mismo criterio que el tablero).
        $isDueToday = $promisedTimestamp !== null && date('Y-m-d', $promisedTimestamp) === $hoy;
        $isLate = $promisedTimestamp !== null && $promisedTimestamp < $now->getTimestamp();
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
        $focusRow['_promised_label'] = $promisedTimestamp !== null ? gt_panel_fecha_corta($promisedAt) : '';
        $focusRow['_score'] = ($isLate ? 1000 : 0)
            + ($focusPriority === 'urgente' ? 800 : ($focusPriority === 'alta' ? 600 : 0))
            + ($isStalled ? 400 : 0)
            + ($isDueToday ? 300 : 0)
            + ($isUnassigned ? 200 : 0);
        $dailyFocusRows[] = $focusRow;
    }
    usort($dailyFocusRows, static fn(array $a, array $b): int => ((int) ($b['_score'] ?? 0)) <=> ((int) ($a['_score'] ?? 0)));
    $dailyFocusRows = array_slice($dailyFocusRows, 0, 12);
    // Fase visible (o estado, sin flujo) de las órdenes que se muestran.
    $faseInfo = gtpi_fases_de_ordenes($pdo, $dailyFocusRows, $settings);
    foreach ($dailyFocusRows as &$focusRow) {
        $info = $faseInfo[(int) ($focusRow['id'] ?? 0)] ?? null;
        $focusRow['_fase_label'] = $info !== null ? gtpi_etiqueta($info) : gt_status_label($settings, (string) ($focusRow['status'] ?? 'recibido'));
    }
    unset($focusRow);
});

$statusChartLabels = [];
$statusChartValues = [];
if ($gtPanelFases !== null) {
    foreach ($faseCounts as $slug => $total) {
        $statusChartLabels[] = gtot_fase_label($pdo, (string) $slug);
        $statusChartValues[] = (int) $total;
    }
} else {
    foreach ($statuses as $status) {
        $statusChartLabels[] = gt_status_label($settings, $status);
        $statusChartValues[] = (int) ($statusCounts[$status] ?? 0);
    }
}
// Tarjetas que cuentan por estado: con flujo llevan el nombre de su fase (cuentan lo mismo).
$gtPanelLabelAprobacion = gtpi_fase_de_estado_label($pdo, 'esperando_aprobacion', 'Aprobación');
$gtPanelLabelAprobacion = $gtPanelFases !== null && $gtPanelLabelAprobacion !== 'Aprobación' ? 'En ' . $gtPanelLabelAprobacion : $gtPanelLabelAprobacion;
$gtPanelLabelPiezas = $gtPanelFases !== null ? 'Con piezas pendientes' : 'Esperando piezas';
// Gráficas por el contrato declarativo del core (data-crm-chart="echarts"): el wrapper CRMECharts
// carga ECharts, aplica los colores del tema y las vuelve a montar tras cada swap de HTMX.
// Tipos que entiende el wrapper: line (con areaStyle para el área), bar, pie y donut; «area» no existe en ECharts.
$gtChartAttr = static function (array $config): string {
    return 'data-crm-chart="echarts" data-chart-config="' . htmlspecialchars((string) json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') . '"';
};
$gtChartOrders = [
    'type' => 'line',
    'height' => 280,
    'categories' => $dailyLabels,
    'series' => [['name' => 'Órdenes', 'data' => array_values($dailyValues), 'smooth' => true, 'areaStyle' => ['opacity' => 0.18]]],
    'colors' => ['accent'],
    'legend' => ['show' => false],
];
$gtChartStatus = [
    'type' => 'donut',
    'height' => 280,
    'title' => 'Órdenes',
    'labels' => $statusChartLabels,
    'series' => $statusChartValues,
    'legend' => ['position' => 'bottom'],
    'emptyText' => 'Sin órdenes todavía',
];
$gtChartSupply = [
    'type' => 'bar',
    'height' => 260,
    'categories' => ['Pendiente de pedir', 'Pedida', 'Recibida', 'Montada'],
    'series' => [['name' => 'Piezas', 'data' => [(int) $supplyCounts['to_order'], (int) $supplyCounts['ordered'], (int) $supplyCounts['received'], (int) $supplyCounts['installed']]]],
    'colors' => ['attention'],
    'legend' => ['show' => false],
];
$gtChartPayments = [
    'type' => 'pie',
    'height' => 240,
    'title' => 'Cobro',
    'labels' => ['Pendiente', 'Parcial', 'Cobrado', 'Sin cobro'],
    'series' => [(int) $payments['pending'], (int) $payments['partial'], (int) $payments['paid'], (int) $payments['waived']],
    'colors' => ['attention', 'info', 'positive', 'muted'],
    'legend' => ['position' => 'bottom'],
    'emptyText' => 'Sin órdenes todavía',
];
?>
<div class="space-y-6" data-gt-panel-root="1">
    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" data-guia="panel-accesos" hx-get="router.php?view=gt_recepcion" hx-target="#main-content" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase" hx-push-url="admin.php?view=gt_recepcion">Nueva recepción</button>
            <button type="button" hx-get="router.php?view=gt_agenda" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase" hx-push-url="admin.php?view=gt_agenda">Abrir agenda</button>
            <button type="button" hx-get="router.php?view=gt_activos" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase" hx-push-url="admin.php?view=gt_activos">Órdenes activas</button>
        </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'default';
        $moduleHeroTitle = (string) ($settings['texts']['dashboard_title'] ?? 'Panel Taller');
        $moduleHeroDescription = 'Resumen operativo del taller, compromisos, aprovisionamiento y cobros.';
        require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gt_panel'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-6 gap-3" data-guia="panel-tarjetas">
        <article class="rounded-lg border border-secondary/15 bg-surface p-4"><p class="label-mono text-[10px] text-secondary">Activas</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $cards['active']; ?></p></article>
        <article class="rounded-lg border border-amber-500/25 bg-amber-500/10 p-4"><p class="label-mono text-[10px] text-amber-700"><?php echo s($gtPanelLabelAprobacion); ?></p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $cards['pending_approval']; ?></p></article>
        <article class="rounded-lg border border-orange-500/25 bg-orange-500/10 p-4"><p class="label-mono text-[10px] text-orange-700"><?php echo s($gtPanelLabelPiezas); ?></p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $cards['waiting_parts']; ?></p></article>
        <article class="rounded-lg border border-red-500/25 bg-red-500/10 p-4"><p class="label-mono text-[10px] text-red-700">Compromiso vencido</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $cards['late_delivery']; ?></p></article>
        <article class="rounded-lg border border-sky-500/25 bg-sky-500/10 p-4"><p class="label-mono text-[10px] text-sky-700">Pendiente cobro</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $cards['due_payments']; ?></p></article>
        <article class="rounded-lg border border-emerald-500/25 bg-emerald-500/10 p-4"><p class="label-mono text-[10px] text-emerald-700">Entregadas 30d</p><p class="text-3xl font-display font-bold text-primary mt-1"><?php echo (int) $cards['delivered_30d']; ?></p></article>
    </section>

    <section class="rounded-lg border border-secondary/10 bg-surface p-5 space-y-4" data-guia="panel-hoy">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Prioridad operativa</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Hoy en taller</h3>
                <p class="text-xs text-secondary mt-1">Compromisos, órdenes sin avance y trabajo que necesita asignación.</p>
            </div>
            <button type="button" data-guia="panel-tablero" hx-get="router.php?view=gtot_flujo" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[9px] uppercase" hx-push-url="admin.php?view=gtot_flujo">Abrir tablero</button>
        </div>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2" data-guia="panel-atencion">
            <button type="button" hx-get="router.php?view=gtot_flujo&amp;attention=stalled" hx-target="#main-content" class="rounded-md border border-red-500/20 bg-red-500/5 px-3 py-2 text-left" hx-push-url="admin.php?view=gtot_flujo&amp;attention=stalled"><span class="label-mono text-[9px] text-red-700 block">Sin avance</span><span class="text-xl font-display font-bold text-primary"><?php echo (int) $dailyFocusCounters['stalled']; ?></span></button>
            <button type="button" hx-get="router.php?view=gtot_flujo&amp;attention=today" hx-target="#main-content" class="rounded-md border border-amber-500/20 bg-amber-500/5 px-3 py-2 text-left" hx-push-url="admin.php?view=gtot_flujo&amp;attention=today"><span class="label-mono text-[9px] text-amber-700 block">Entrega hoy</span><span class="text-xl font-display font-bold text-primary"><?php echo (int) $dailyFocusCounters['due_today']; ?></span></button>
            <button type="button" hx-get="router.php?view=gtot_flujo&amp;attention=unassigned" hx-target="#main-content" class="rounded-md border border-secondary/15 bg-neutral/30 px-3 py-2 text-left" hx-push-url="admin.php?view=gtot_flujo&amp;attention=unassigned"><span class="label-mono text-[9px] text-secondary block">Sin responsable</span><span class="text-xl font-display font-bold text-primary"><?php echo (int) $dailyFocusCounters['unassigned']; ?></span></button>
            <button type="button" hx-get="router.php?view=gtot_flujo&amp;attention=high" hx-target="#main-content" class="rounded-md border border-orange-500/20 bg-orange-500/5 px-3 py-2 text-left" hx-push-url="admin.php?view=gtot_flujo&amp;attention=high"><span class="label-mono text-[9px] text-orange-700 block">Alta o urgente</span><span class="text-xl font-display font-bold text-primary"><?php echo (int) $dailyFocusCounters['high_priority']; ?></span></button>
        </div>
        <div class="divide-y divide-secondary/10 border-y border-secondary/10" data-guia="panel-lista">
            <?php if ($dailyFocusRows === []): ?><p class="py-6 text-sm text-secondary text-center">No hay órdenes que requieran atención operativa.</p><?php endif; ?>
            <?php foreach ($dailyFocusRows as $focusRow): ?>
                <article class="py-3 grid grid-cols-1 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)_auto] gap-3 items-center">
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-primary truncate">#<?php echo (int) ($focusRow['id'] ?? 0); ?> · <?php echo s((string) ($focusRow['plate'] ?? '')); ?> · <?php echo s(trim((string) ($focusRow['brand'] ?? '') . ' ' . (string) ($focusRow['model'] ?? ''))); ?></p>
                        <p class="label-mono text-[9px] text-secondary truncate"><?php echo s((string) ($focusRow['client_name'] ?? '')); ?></p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span data-ds-component="badge" data-ds-accent="<?php echo s(gt_priority_accent((string) $focusRow['_priority'])); ?>" class="inline-flex rounded-md border border-secondary/20 bg-neutral px-2 py-1 label-mono text-[9px] text-primary"><?php echo s(gt_priority_label((string) $focusRow['_priority'])); ?></span>
                        <span class="label-mono text-[9px] text-secondary"><?php echo s((string) ($focusRow['_fase_label'] ?? gt_status_label($settings, (string) ($focusRow['status'] ?? 'recibido')))); ?> · <?php echo s(gt_format_elapsed_hours((int) $focusRow['_elapsed_hours'])); ?></span>
                        <?php if (!empty($focusRow['_is_stalled'])): ?><span data-ds-component="badge" data-ds-accent="danger" class="inline-flex rounded-md border border-red-500/30 bg-red-500/10 px-2 py-1 label-mono text-[9px] text-red-700">Sin avance</span><?php endif; ?>
                    </div>
                    <div class="min-w-0">
                        <p class="label-mono text-[9px] text-secondary truncate">Resp: <?php echo s((string) (($focusRow['assigned_user_name'] ?? '') !== '' ? $focusRow['assigned_user_name'] : 'Sin asignar')); ?></p>
                        <p class="label-mono text-[9px] <?php echo !empty($focusRow['_is_late']) ? 'text-red-700' : 'text-secondary'; ?> truncate">Entrega: <?php echo s((string) (($focusRow['_promised_label'] ?? '') !== '' ? $focusRow['_promised_label'] : 'Sin compromiso')); ?></p>
                    </div>
                    <button type="button" hx-get="router.php?view=gtot_orden&amp;id=<?php echo (int) ($focusRow['id'] ?? 0); ?>" hx-target="#main-content" hx-push-url="admin.php?view=gtot_orden&amp;id=<?php echo (int) ($focusRow['id'] ?? 0); ?>" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[9px] uppercase">Abrir</button>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="grid grid-cols-1 xl:grid-cols-3 gap-4" data-guia="panel-graficas">
        <article class="xl:col-span-2 rounded-lg border border-secondary/10 bg-surface p-5 space-y-3">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Entrada</p>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Órdenes recibidas 14 días</h3>
                </div>
                <button type="button" hx-get="router.php?view=gt_recepcion" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[9px] uppercase" hx-push-url="admin.php?view=gt_recepcion">Nueva orden</button>
            </div>
            <div id="gt-orders-14d-chart" class="min-h-[280px]" <?php echo $gtChartAttr($gtChartOrders); ?>></div>
        </article>

        <article class="rounded-lg border border-secondary/10 bg-surface p-5 space-y-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Flujo</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo $gtPanelFases !== null ? 'Fase actual' : 'Estado actual'; ?></h3>
            </div>
            <div id="gt-status-chart" class="min-h-[280px]" <?php echo $gtChartAttr($gtChartStatus); ?>></div>
        </article>
    </section>

    <section class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <article class="rounded-lg border border-secondary/10 bg-surface p-5 space-y-3" data-guia="panel-piezas">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Aprovisionamiento</p>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Piezas en seguimiento</h3>
                </div>
                <button type="button" hx-get="router.php?view=gt_pedidos" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[9px] uppercase" hx-push-url="admin.php?view=gt_pedidos">Abrir pedidos</button>
            </div>
            <div id="gt-supply-chart" class="min-h-[260px]" <?php echo $gtChartAttr($gtChartSupply); ?>></div>
        </article>

        <article class="rounded-lg border border-secondary/10 bg-surface p-5 space-y-3" data-guia="panel-equipo">
            <div>
                <p class="label-mono text-[10px] text-secondary">Cobro y carga</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Equipo y cobro</h3>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div id="gt-payments-chart" class="min-h-[240px]" <?php echo $gtChartAttr($gtChartPayments); ?>></div>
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
    <?php
    // Avisos de ITV, seguro y mantenimiento (ficha del vehículo): recordatorio y ocasión de contactar.
    require_once __DIR__ . '/../lib/tipos_taller.php';
    $gtAvisos = gt_avisos_vehiculos($pdo, 30, 40);
    ?>
    <section class="rounded-lg border border-secondary/10 bg-surface p-5 space-y-3" data-gt-avisos-vehiculos="1" data-guia="panel-avisos">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <p class="label-mono text-[10px] text-secondary">Clientes a contactar</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">ITV, seguro y mantenimiento próximos</h3>
            </div>
            <div class="flex flex-wrap gap-2">
                <?php foreach (['itv' => 'ITV', 'seguro' => 'Seguro', 'mantenimiento' => 'Mantenimiento'] as $gtAk => $gtAl): ?>
                    <a href="admin.php?view=gtv_vehiculos&amp;kpi=<?php echo s($gtAk); ?>" hx-get="router.php?view=gtv_vehiculos&amp;kpi=<?php echo s($gtAk); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtv_vehiculos&amp;kpi=<?php echo s($gtAk); ?>" class="label-mono text-[10px] text-tertiary hover:underline">Ver todos · <?php echo s($gtAl); ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($gtAvisos === []): ?>
            <p class="text-sm text-secondary">Ningún vehículo con ITV, seguro o mantenimiento en los próximos 30 días.</p>
        <?php else: ?>
            <ul class="divide-y divide-secondary/10">
                <?php foreach ($gtAvisos as $gtA): ?>
                    <li class="py-2 flex flex-wrap items-center justify-between gap-2">
                        <div class="min-w-0">
                            <a href="admin.php?view=gtv_ficha&amp;id=<?php echo (int) $gtA['id']; ?>" hx-get="router.php?view=gtv_ficha&amp;id=<?php echo (int) $gtA['id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtv_ficha&amp;id=<?php echo (int) $gtA['id']; ?>" class="font-bold text-primary hover:underline"><?php echo s((string) $gtA['plate']); ?></a>
                            <span class="text-sm text-secondary"><?php echo s(trim((string) $gtA['brand'] . ' ' . (string) $gtA['model'])); ?> · <?php echo s((string) $gtA['cliente']); ?></span>
                            <p class="text-xs <?php echo $gtA['vencido'] ? 'text-red-700' : 'text-amber-700'; ?>"><?php echo s(implode(' · ', $gtA['motivos'])); ?></p>
                        </div>
                        <div class="flex gap-2">
                            <?php if ($gtA['whatsapp'] !== ''): ?><a href="<?php echo s($gtA['whatsapp']); ?>" target="_blank" rel="noopener" class="px-3 py-1.5 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase hover:text-tertiary">WhatsApp</a><?php endif; ?>
                            <?php if ($gtA['tel'] !== ''): ?><a href="tel:<?php echo s((string) $gtA['tel']); ?>" class="px-3 py-1.5 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase hover:text-tertiary">Llamar</a><?php endif; ?>
                            <a href="admin.php?view=gt_recepcion&amp;vehicle_id=<?php echo (int) $gtA['id']; ?>" hx-get="router.php?view=gt_recepcion&amp;vehicle_id=<?php echo (int) $gtA['id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gt_recepcion&amp;vehicle_id=<?php echo (int) $gtA['id']; ?>" class="px-3 py-1.5 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Nueva recepción</a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
<script data-fragment-script="gt-panel-charts">
(() => {
    // El wrapper del core monta solo las gráficas declarativas (carga diferida y remontaje tras swap);
    // esto solo lo fuerza cuando el panel se pinta sin swap (primera carga) o el wrapper llegó antes que el marcado.
    const root = document.querySelector('[data-gt-panel-root]');
    if (!root) return;
    const montar = () => {
        const pendientes = [...root.querySelectorAll('[data-crm-chart="echarts"]')].some((el) => !el.querySelector('canvas'));
        if (pendientes && window.CRMECharts && typeof window.CRMECharts.autoMount === 'function') {
            window.CRMECharts.autoMount(root);
        }
    };
    window.requestAnimationFrame(() => window.requestAnimationFrame(montar));
})();
</script>
