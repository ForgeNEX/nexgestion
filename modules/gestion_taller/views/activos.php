<?php
use App\UI\List\ListAction;
use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListFilter;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/panel_indicadores.php';
gt_workshop_ensure_operational_schema($pdo);
$settings = gt_settings_get($pdo);

$q = trim((string) ($_GET['q'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$assignedUserId = (int) ($_GET['assigned_user_id'] ?? 0);
$lateOnly = isset($_GET['late_only']) && (string) $_GET['late_only'] === '1';
$pendingPartsOnly = isset($_GET['pending_parts_only']) && (string) $_GET['pending_parts_only'] === '1';
$overduePartsOnly = isset($_GET['overdue_parts_only']) && (string) $_GET['overdue_parts_only'] === '1';
$sort = trim((string) ($_GET['sort'] ?? 'updated_desc'));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 20);
if (!in_array($perPage, [10, 20, 50, 100], true)) {
    $perPage = 20;
}

$allowedStatuses = ['recibido', 'diagnostico', 'esperando_aprobacion', 'esperando_piezas', 'reparando', 'control_calidad', 'listo_entrega'];
if ($status !== '' && !in_array($status, $allowedStatuses, true)) {
    $status = '';
}
// Un solo vocabulario: con el flujo operativo instalado se filtra y se muestra por FASE.
// El parámetro antiguo ?status=… se convierte a su fase ligada; si ninguna fase lo está
// (p. ej. «esperando piezas» en el flujo de partida) se mantiene como filtro por estado.
$faseOptions = gtpi_fase_opciones($pdo, true);
$fase = trim((string) ($_GET['fase'] ?? ''));
if ($faseOptions === null || !isset($faseOptions[$fase])) {
    $fase = '';
}
if ($faseOptions !== null && $fase === '' && $status !== '') {
    $faseDesdeEstado = gtpi_fase_de_estado($pdo, $status);
    if ($faseDesdeEstado !== '' && isset($faseOptions[$faseDesdeEstado])) {
        $fase = $faseDesdeEstado;
        $status = '';
    }
}
$sortOptions = [
    'updated_desc' => 'Actividad reciente',
    'delivery_asc' => 'Compromiso más próximo',
    'status_asc' => $faseOptions !== null ? 'Fase' : 'Estado',
];
if (!isset($sortOptions[$sort])) {
    $sort = 'updated_desc';
}
$staffUsers = gt_fetch_active_users_basic($pdo, 250);
$assignedUserOptions = [];
foreach ($staffUsers as $user) {
    $userId = (int) ($user['id'] ?? 0);
    if ($userId > 0) {
        $assignedUserOptions[(string) $userId] = (string) ($user['name'] ?? '');
    }
}

$rows = [];
$total = 0;
$pages = 1;
$actionOk = null;
$actionError = null;
$actionMessage = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = (string) ($module_action_result['message'] ?? '');
}

try {
    $where = ["o.status <> 'entregado'"];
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
    if ($status !== '') {
        $where[] = 'o.status = :status';
        $params[':status'] = $status;
    }
    if ($fase !== '') {
        $where[] = gtpi_sql_fase($pdo, $fase, 'o');
    }
    if ($assignedUserId > 0) {
        $where[] = 'o.assigned_user_id = :assigned_user_id';
        $params[':assigned_user_id'] = $assignedUserId;
    }
    if ($lateOnly) {
        $where[] = "o.promised_delivery_at IS NOT NULL AND o.promised_delivery_at <> '' AND o.promised_delivery_at < CURRENT_TIMESTAMP";
    }
    if ($pendingPartsOnly) {
        $where[] = "EXISTS (
            SELECT 1
            FROM mod_gt_parts_used pu
            WHERE pu.work_order_id = o.id
              AND COALESCE(pu.supply_status, 'stock') IN ('to_order','ordered')
        )";
    }
    if ($overduePartsOnly) {
        $where[] = "EXISTS (
            SELECT 1
            FROM mod_gt_parts_used pu
            WHERE pu.work_order_id = o.id
              AND COALESCE(pu.supply_status, 'stock') IN ('to_order','ordered')
              AND pu.expected_at IS NOT NULL
              AND pu.expected_at <> ''
              AND pu.expected_at < CURRENT_TIMESTAMP
        )";
    }
    if ($q !== '') {
        $where[] = '(v.plate LIKE :q_1 OR c.name LIKE :q_2 OR o.public_code LIKE :q_3 OR o.breakdown_reason LIKE :q_4 OR u.name LIKE :q_5)';
        foreach ([1, 2, 3, 4, 5] as $qi) {
            $params[':q_' . $qi] = '%' . $q . '%';
        }
    }
    $whereSql = implode(' AND ', $where);
    $countSql = "SELECT COUNT(*)
        FROM mod_gt_work_orders o
        INNER JOIN clients c ON c.id=o.client_id
        INNER JOIN mod_gt_vehicles v ON v.id=o.vehicle_id
        LEFT JOIN users u ON u.id=o.assigned_user_id
        WHERE {$whereSql}";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    if ($page > $pages) {
        $page = $pages;
    }
    $offset = ($page - 1) * $perPage;
    // Orden «Fase»: posición de la fase en el flujo (la de su fila o, sin fila, la que le corresponde por estado).
    $faseOrderSql = 'o.status ASC';
    if ($faseOptions !== null) {
        $faseIdx = array_flip(array_keys(gtpi_fases($pdo) ?? []));
        $caseFila = 'CASE (SELECT gfo.fase FROM mod_gt_ot_ordenes gfo WHERE gfo.work_order_id = o.id)';
        $caseEstado = 'CASE o.status';
        foreach ($faseIdx as $fSlug => $fI) {
            $caseFila .= ' WHEN ' . $pdo->quote((string) $fSlug) . ' THEN ' . (int) $fI;
        }
        foreach (array_merge($allowedStatuses, ['entregado']) as $st) {
            $caseEstado .= ' WHEN ' . $pdo->quote($st) . ' THEN ' . (int) ($faseIdx[gtpi_fase_sin_fila($pdo, $st)[0]] ?? 999);
        }
        $faseOrderSql = 'COALESCE(' . $caseFila . ' END, ' . $caseEstado . ' ELSE 999 END) ASC';
    }
    $orderBy = match ($sort) {
        'delivery_asc' => 'o.promised_delivery_at IS NULL ASC, o.promised_delivery_at ASC, o.updated_at DESC',
        'status_asc' => $faseOrderSql . ', o.updated_at DESC',
        default => 'o.updated_at DESC',
    };
    $sql = "SELECT o.id,o.public_code,o.status,o.opened_at,o.breakdown_reason,o.general_notes,o.order_type,o.promised_delivery_at,o.assigned_user_id,o.priority,o.payment_status,o.paid_amount,
                   (
                       SELECT COUNT(*)
                       FROM mod_gt_parts_used pu
                       WHERE pu.work_order_id = o.id
                         AND COALESCE(pu.supply_status, 'stock') IN ('to_order','ordered')
                   ) AS pending_parts_count,
                   (SELECT COUNT(*) FROM mod_gt_work_order_findings wf WHERE wf.work_order_id = o.id) AS findings_count,
                   (SELECT COUNT(*) FROM mod_gt_parts_used pc WHERE pc.work_order_id = o.id) AS parts_count,
                   (SELECT COUNT(*) FROM mod_gt_labor_entries le WHERE le.work_order_id = o.id) AS labor_count,
                   c.name AS client_name,v.plate,v.brand,v.model,u.name AS assigned_user_name
            FROM mod_gt_work_orders o
            INNER JOIN clients c ON c.id=o.client_id
            INNER JOIN mod_gt_vehicles v ON v.id=o.vehicle_id
            LEFT JOIN users u ON u.id=o.assigned_user_id
            WHERE {$whereSql}
            ORDER BY {$orderBy}
            LIMIT :lim OFFSET :off";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    error_log('[gestion_taller] activos: ' . $e->getMessage());
    $rows = [];
    $total = 0;
    $pages = 1;
}

$quickCounts = [
    'pending_approval' => 0,
    'waiting_parts' => 0,
    'overdue_parts' => 0,
    'ready_delivery' => 0,
    'late' => 0,
    'pending_payment' => 0,
];
try {
    $quickCounts['pending_approval'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status = 'esperando_aprobacion'")->fetchColumn();
    // Mismo criterio que el Panel Taller: estado/pausa por pieza o piezas por pedir o pedidas sin recibir.
    $quickCounts['waiting_parts'] = (int) $pdo->query('SELECT COUNT(*) FROM mod_gt_work_orders o WHERE ' . gt_panel_sql_esperando_piezas('o'))->fetchColumn();
    $quickCounts['overdue_parts'] = (int) $pdo->query("SELECT COUNT(DISTINCT o.id) FROM mod_gt_work_orders o INNER JOIN mod_gt_parts_used pu ON pu.work_order_id = o.id WHERE COALESCE(pu.supply_status, 'stock') IN ('to_order','ordered') AND pu.expected_at IS NOT NULL AND pu.expected_at <> '' AND pu.expected_at < CURRENT_TIMESTAMP")->fetchColumn();
    $quickCounts['ready_delivery'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status = 'listo_entrega'")->fetchColumn();
    $quickCounts['late'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status <> 'entregado' AND promised_delivery_at IS NOT NULL AND promised_delivery_at <> '' AND promised_delivery_at < CURRENT_TIMESTAMP")->fetchColumn();
    $quickCounts['pending_payment'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status = 'entregado' AND COALESCE(payment_status, 'pending') <> 'paid'")->fetchColumn();
} catch (Throwable $e) {
}

$statusBadgeColors = [
    'recibido' => 'sky',
    'diagnostico' => 'indigo',
    'esperando_aprobacion' => 'amber',
    'esperando_piezas' => 'orange',
    'reparando' => 'tertiary',
    'control_calidad' => 'violet',
    'listo_entrega' => 'emerald',
    'entregado' => 'slate',
];
// Fase visible de cada orden de la página (en lote); sin flujo, la etiqueta del estado.
$faseInfo = gtpi_fases_de_ordenes($pdo, $rows, $settings);
$paymentOptions = gt_payment_status_options();
$orderTypeOptions = gt_order_type_options();
$priorityOptions = gt_priority_options();

ob_start();
?>
<div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3" data-guia="activos-filtros">
    <?php if ($faseOptions !== null): ?>
    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Fase</span><select name="fase" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todas las fases</option><?php foreach ($faseOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $fase === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
    <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?php echo s($status); ?>"><?php endif; ?>
    <?php else: ?>
    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Estado</span><select name="status" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todos los estados</option><?php foreach ($allowedStatuses as $value): ?><option value="<?php echo s($value); ?>" <?php echo $status === $value ? 'selected' : ''; ?>><?php echo s(gt_status_label($settings, $value)); ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Responsable</span><select name="assigned_user_id" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todos los responsables</option><?php foreach ($assignedUserOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $assignedUserId === (int) $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Compromiso</span><select name="late_only" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todos</option><option value="1" <?php echo $lateOnly ? 'selected' : ''; ?>>Solo retrasadas</option></select></label>
    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Piezas</span><select name="pending_parts_only" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Con o sin piezas pendientes</option><option value="1" <?php echo $pendingPartsOnly ? 'selected' : ''; ?>>Solo con piezas pendientes</option></select></label>
    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Fecha de piezas</span><select name="overdue_parts_only" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todas las fechas</option><option value="1" <?php echo $overduePartsOnly ? 'selected' : ''; ?>>Solo piezas retrasadas</option></select></label>
</div>
<?php
$coreListFilterControlsHtml = trim((string) ob_get_clean());

$coreListDefinition = new ListDefinition(
    'gt-activos',
    (string) ($settings['texts']['active_title'] ?? 'Órdenes Activas'),
    [
        ListColumn::meta('orden', 'Orden', 'order_label', 'order_meta'),
        // Cliente y vehículo en una sola columna (antes eran dos): la tabla cabe en un portátil con el menú abierto.
        new ListColumn('cliente', 'Cliente y vehículo', static function (array $row): string {
            $html = '<div data-core-list-cell="meta"><p data-core-list-cell="primary">' . s((string) ($row['client_name'] ?? '')) . '</p>'
                . '<p data-core-list-cell="secondary">' . s((string) ($row['vehicle_label'] ?? '')) . '</p>';
            $reason = trim((string) ($row['breakdown_reason'] ?? ''));
            if ($reason !== '') {
                $html .= '<p data-core-list-cell="secondary">' . s(function_exists('mb_strimwidth') ? mb_strimwidth($reason, 0, 80, '…', 'UTF-8') : $reason) . '</p>';
            }
            return $html . '</div>';
        }),
        new ListColumn('estado', $faseOptions !== null ? 'Fase' : 'Estado', static function (array $row) use ($settings, $statusBadgeColors, $faseInfo): string {
            $status = (string) ($row['status'] ?? '');
            $info = $faseInfo[(int) ($row['id'] ?? 0)] ?? ['label' => gt_status_label($settings, $status), 'pausada' => false, 'status' => $status];
            return ui_render_badge(gtpi_etiqueta($info), $statusBadgeColors[(string) $info['status']] ?? 'slate');
        }),
        new ListColumn('actividad', 'Actividad', static function (array $row): string {
            $badges = [
                ui_render_badge('Diagnóstico ' . (int) ($row['findings_count'] ?? 0), 'indigo'),
                ui_render_badge('Piezas ' . (int) ($row['parts_count'] ?? 0), 'orange'),
                ui_render_badge('Mano de obra ' . (int) ($row['labor_count'] ?? 0), 'violet'),
            ];
            return '<div data-core-list-cell="meta" class="flex flex-wrap items-center gap-1.5">' . implode('', $badges) . '</div>';
        }),
        new ListColumn('responsable', 'Responsable', static function (array $row) use ($paymentOptions): string {
            $assigned = trim((string) ($row['assigned_user_name'] ?? ''));
            $assigned = $assigned !== '' ? $assigned : 'Sin asignar';
            $opened = gt_panel_fecha_corta((string) ($row['opened_at'] ?? ''));
            $payment = $paymentOptions[(string) ($row['payment_status'] ?? 'pending')] ?? 'Pendiente';
            $html = '<div data-core-list-cell="meta"><p data-core-list-cell="primary">' . s($assigned) . '</p>';
            if ($opened !== '') {
                $html .= '<p data-core-list-cell="secondary">Entrada: ' . s($opened) . '</p>';
            }
            $html .= '<p data-core-list-cell="secondary">Cobro: ' . s($payment) . '</p>';
            if ((int) ($row['pending_parts_count'] ?? 0) > 0) {
                $html .= '<p data-core-list-cell="secondary">Piezas pendientes: ' . (int) $row['pending_parts_count'] . '</p>';
            }
            return $html . '</div>';
        }),
        new ListColumn('compromiso', 'Compromiso', static function (array $row): string {
            $promisedTs = gt_panel_fecha_ts((string) ($row['promised_delivery_at'] ?? ''));
            if ($promisedTs === null) {
                return ui_render_badge('Sin compromiso', 'slate');
            }
            return ui_render_badge(gt_panel_fecha_corta((string) $row['promised_delivery_at']), $promisedTs < time() ? 'red' : 'amber');
        }),
    ],
    filters: [
        $faseOptions !== null
            ? new ListFilter('fase', 'Fase', 'select', $faseOptions)
            : new ListFilter('status', 'Estado', 'select', array_combine($allowedStatuses, array_map(static fn(string $value): string => gt_status_label($settings, $value), $allowedStatuses))),
        new ListFilter('assigned_user_id', 'Responsable', 'select', $assignedUserOptions),
        new ListFilter('late_only', 'Compromiso', 'select', ['1' => 'Solo retrasadas']),
        new ListFilter('pending_parts_only', 'Piezas', 'select', ['1' => 'Solo con piezas pendientes']),
        new ListFilter('overdue_parts_only', 'Fecha de piezas', 'select', ['1' => 'Solo piezas retrasadas']),
    ],
    rowActions: [
        new ListAction('view', 'Ver ficha', attributes: static function (array $row): array {
            $id = (int) ($row['id'] ?? 0);
            $adminUrl = 'admin.php?view=gtot_orden&id=' . $id;
            return ['href' => $adminUrl, 'hx-get' => 'router.php?view=gtot_orden&id=' . $id, 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => $adminUrl];
        }, icon: 'eye'),
        new ListAction('edit', 'Editar orden', attributes: static function (array $row): array {
            return [
                'data-gt-active-order-edit' => '1',
                'data-order-id' => (int) ($row['id'] ?? 0),
                'data-order-label' => '#' . (int) ($row['id'] ?? 0) . ' · ' . (string) ($row['public_code'] ?? ''),
                'data-order-type' => (string) ($row['order_type'] ?? 'reparacion'),
                'data-breakdown-reason' => (string) ($row['breakdown_reason'] ?? ''),
                'data-general-notes' => (string) ($row['general_notes'] ?? ''),
                'data-assigned-user-id' => (int) ($row['assigned_user_id'] ?? 0),
                'data-priority' => (string) ($row['priority'] ?? 'media'),
                'data-promised-delivery-at' => trim((string) ($row['promised_delivery_at'] ?? '')) !== ''
                    ? str_replace(' ', 'T', substr((string) $row['promised_delivery_at'], 0, 16))
                    : '',
            ];
        }, icon: 'pencil'),
    ],
    search: ListSearch::server('q', 'Buscar matrícula, cliente, código o responsable…', ['plate', 'client_name', 'public_code', 'breakdown_reason', 'assigned_user_name']),
    sort: new ListSort($sortOptions, 'updated_desc'),
    pagination: ListPagination::paged([10, 20, 50, 100], 20),
    navigation: new ListNavigation('router.php?view=gt_activos', 'admin.php?view=gt_activos'),
    surface: new ListSurface('gt-activos', 'gestion_taller:activos:v2', contractVersion: 'v2')
);
$coreListState = new ListState(
    search: $q,
    filters: ($faseOptions !== null ? ['fase' => $fase] : ['status' => $status]) + ['assigned_user_id' => $assignedUserId > 0 ? (string) $assignedUserId : '', 'late_only' => $lateOnly ? '1' : '', 'pending_parts_only' => $pendingPartsOnly ? '1' : '', 'overdue_parts_only' => $overduePartsOnly ? '1' : ''],
    sort: $sort,
    page: $page,
    perPage: $perPage
);
$coreListResult = new ListResult(array_map(static function (array $row): array {
    $row['order_label'] = '#' . (int) ($row['id'] ?? 0);
    $row['order_meta'] = trim((string) ($row['public_code'] ?? '') . ' · ' . (string) ($row['order_type'] ?? ''));
    $row['vehicle_label'] = trim((string) ($row['plate'] ?? '') . ' · ' . (string) ($row['brand'] ?? '') . ' ' . (string) ($row['model'] ?? ''));
    return $row;
}, $rows), $total, 'No hay órdenes activas que coincidan con los filtros actuales.');
$coreListRowsMode = 'columns';
$coreListSurfaceClass = 'space-y-2';
// Sin ancho mínimo fijo (antes 1100 px): con el menú lateral abierto la tabla se cortaba por la derecha.
$coreListTableClass = 'w-full text-left border-collapse text-sm';
$coreListFeedbackHtml = '';
if ($actionOk === true || $actionError) {
    $feedbackText = (string) ($actionOk === true ? ($actionMessage !== '' ? $actionMessage : 'Operación completada.') : $actionError);
    $feedbackTone = $actionOk === true ? 'emerald' : 'red';
    $coreListFeedbackHtml = '<div data-action-feedback="1" data-feedback-type="' . ($actionOk === true ? 'success' : 'error') . '" data-feedback-message="' . s($feedbackText) . '" role="alert" class="rounded-md border border-' . $feedbackTone . '-500/30 bg-' . $feedbackTone . '-500/10 px-4 py-3 text-' . $feedbackTone . '-700"><p class="label-mono text-[10px]">' . s($feedbackText) . '</p></div>';
}
?>
<style>
    /* Tablas que no se salen de la vista (incidencia 20). `contain: inline-size` hace que la caja
       mida lo que le da el CRM y no lo que pide la tabla, aunque algún contenedor del core sea
       un elemento flex sin min-width:0; la tabla se desplaza dentro y la última columna
       (Acciones) queda fija a la derecha, siempre visible. */
    [data-gt-lista-ajustada] .gt-lista-caja { contain: inline-size; max-width: 100%; min-width: 0; }
    [data-gt-lista-ajustada] .gt-lista-caja div:has(table) { max-width: 100%; min-width: 0; }
    [data-gt-lista-ajustada] .gt-lista-caja div:has(> table) { overflow-x: auto; }
    [data-gt-lista-ajustada] .gt-lista-caja table { min-width: 0; }
    [data-gt-lista-ajustada] .gt-lista-caja table tr > :last-child { position: sticky; right: 0; z-index: 1; background: var(--color-surface, Canvas); box-shadow: -8px 0 8px -8px rgb(0 0 0 / .25); }
</style>
<div class="space-y-6" data-gt-active-orders-root="1" data-gt-lista-ajustada="1">
    <?php ob_start(); ?><div class="flex flex-wrap items-center gap-2" data-guia="activos-accesos"><button type="button" hx-get="router.php?view=gt_recepcion" hx-target="#main-content" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase transition-colors hover:brightness-110 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40" hx-push-url="admin.php?view=gt_recepcion">Nueva recepción</button><button type="button" hx-get="router.php?view=gtot_flujo" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase transition-colors hover:border-tertiary/40 hover:text-tertiary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40" hx-push-url="admin.php?view=gtot_flujo">Ver tablero</button></div><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php $moduleHeroKey = 'default'; $moduleHeroTitle = (string) ($settings['texts']['active_title'] ?? 'Órdenes Activas'); $moduleHeroDescription = 'Órdenes abiertas, compromisos de entrega y bloqueos de aprovisionamiento.'; require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gt_activos'); include __DIR__ . '/../../../views/partials/module_hero.php'; ?>
    <section class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-6" data-guia="activos-tarjetas">
        <?php
        // Tarjetas que cuentan por estado: con flujo se nombran con su fase («En Autorización»,
        // «En Facturación») y llevan al filtro por esa fase; cuentan lo mismo que antes.
        $kpiFase = static function (string $estado, string $sinFlujo, string $url) use ($pdo, $faseOptions): array {
            $slug = $faseOptions !== null ? gtpi_fase_de_estado($pdo, $estado) : '';
            return $slug !== ''
                ? ['label' => 'En ' . gtot_fase_label($pdo, $slug), 'url' => 'view=gt_activos&fase=' . rawurlencode($slug)]
                : ['label' => $sinFlujo, 'url' => $url];
        };
        $kpiAprobacion = $kpiFase('esperando_aprobacion', 'Pendientes de aprobación', 'view=gt_activos&status=esperando_aprobacion');
        $kpiEntrega = $kpiFase('listo_entrega', 'Listas para entregar', 'view=gt_activos&status=listo_entrega');
        foreach ([
            ['key' => 'pending_approval', 'label' => $kpiAprobacion['label'], 'url' => $kpiAprobacion['url'], 'tone' => 'amber'],
            // Criterio de piezas (no un estado): texto neutro que no compite con las fases.
            ['key' => 'waiting_parts', 'label' => $faseOptions !== null ? 'Con piezas pendientes' : 'Esperando piezas', 'url' => 'view=gt_pedidos&supply_status=ordered', 'tone' => 'orange'],
            ['key' => 'overdue_parts', 'label' => 'Piezas retrasadas', 'url' => 'view=gt_pedidos&overdue_only=1', 'tone' => 'red'],
            ['key' => 'ready_delivery', 'label' => $kpiEntrega['label'], 'url' => $kpiEntrega['url'], 'tone' => 'emerald'],
            ['key' => 'late', 'label' => 'Compromiso vencido', 'url' => 'view=gt_activos&late_only=1', 'tone' => 'red'],
            ['key' => 'pending_payment', 'label' => 'Entregadas sin cobrar', 'url' => 'view=gt_historial&payment_state=due', 'tone' => 'sky'],
        ] as $card): ?>
            <button type="button" hx-get="router.php?<?php echo s($card['url']); ?>" hx-target="#main-content" hx-push-url="admin.php?<?php echo s($card['url']); ?>" class="text-left rounded-lg border border-<?php echo s($card['tone']); ?>-500/25 bg-<?php echo s($card['tone']); ?>-500/10 p-4 transition-colors hover:border-<?php echo s($card['tone']); ?>-500/50 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40"><p class="label-mono text-[10px] text-<?php echo s($card['tone']); ?>-700"><?php echo s($card['label']); ?></p><p class="mt-1 text-2xl font-display font-bold tabular-nums text-primary"><?php echo (int) $quickCounts[$card['key']]; ?></p></button>
        <?php endforeach; ?>
    </section>
    <div class="gt-lista-caja" data-guia="activos-lista"><?php include __DIR__ . '/../../../views/partials/core_list_complete.php'; ?></div>
</div>
<div id="gt-active-order-edit-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="gt-active-order-edit-title" aria-describedby="gt-active-order-edit-description" tabindex="-1" data-core-pines-modal-dialog="1" data-guia="activos-editar" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <p class="core-pines-modal__eyebrow">Orden de trabajo</p>
                    <h3 id="gt-active-order-edit-title" class="core-pines-modal__title">Editar orden</h3>
                    <p id="gt-active-order-edit-description" class="core-pines-modal__description">Actualiza los datos operativos sin abrir una vista previa.</p>
                </div>
                <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar edición de orden" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
            </header>
            <form hx-post="router.php?view=gt_activos&action=update_order" hx-target="#main-content" hx-swap="innerHTML" hx-sync="#main-content:replace" hx-on::before-request="window.CorePines.closeModal('gt-active-order-edit-modal')" class="core-pines-modal__form">
                <input type="hidden" name="work_order_id" id="gt-active-order-edit-id" value="">
                <div class="core-pines-modal__body grid grid-cols-1 gap-4 p-5 md:grid-cols-2">
                    <div class="core-pines-modal__field md:col-span-2">
                        <label for="gt-active-order-edit-reason">Motivo de avería</label>
                        <input id="gt-active-order-edit-reason" type="text" name="breakdown_reason" required class="core-pines-modal__input w-full">
                    </div>
                    <div class="core-pines-modal__field">
                        <label for="gt-active-order-edit-type">Tipo de orden</label>
                        <select id="gt-active-order-edit-type" name="order_type" data-core-select data-core-select-search="false" class="core-pines-modal__input w-full">
                            <?php foreach ($orderTypeOptions as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="core-pines-modal__field">
                        <label for="gt-active-order-edit-priority">Prioridad</label>
                        <select id="gt-active-order-edit-priority" name="priority" data-core-select data-core-select-search="false" class="core-pines-modal__input w-full">
                            <?php foreach ($priorityOptions as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="core-pines-modal__field">
                        <label for="gt-active-order-edit-assigned">Responsable técnico</label>
                        <select id="gt-active-order-edit-assigned" name="assigned_user_id" data-core-select data-core-select-placeholder="Sin asignar" class="core-pines-modal__input w-full">
                            <option value="">Sin asignar</option>
                            <?php foreach ($staffUsers as $staff): ?><option value="<?php echo (int) ($staff['id'] ?? 0); ?>"><?php echo s((string) ($staff['name'] ?? 'Usuario')); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="core-pines-modal__field">
                        <label for="gt-active-order-edit-delivery">Entrega prometida</label>
                        <input id="gt-active-order-edit-delivery" type="text" name="promised_delivery_at" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Entrega prometida" class="core-pines-modal__input w-full">
                    </div>
                    <div class="core-pines-modal__field md:col-span-2">
                        <label for="gt-active-order-edit-notes">Notas internas</label>
                        <textarea id="gt-active-order-edit-notes" name="general_notes" rows="4" class="core-pines-modal__input w-full"></textarea>
                    </div>
                </div>
                <footer class="core-pines-modal__footer">
                    <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action">Cancelar</button>
                    <button type="submit" class="core-pines-modal__primary-action">Guardar cambios</button>
                </footer>
            </form>
        </section>
    </div>
</div>
<script>
(() => {
    const root = document.querySelector('[data-gt-active-orders-root="1"]');
    const modal = document.getElementById('gt-active-order-edit-modal');
    if (!root || !modal || !window.CorePines?.openModal) return;

    const fields = {
        id: modal.querySelector('#gt-active-order-edit-id'),
        title: modal.querySelector('#gt-active-order-edit-title'),
        reason: modal.querySelector('#gt-active-order-edit-reason'),
        notes: modal.querySelector('#gt-active-order-edit-notes'),
        type: modal.querySelector('#gt-active-order-edit-type'),
        priority: modal.querySelector('#gt-active-order-edit-priority'),
        assigned: modal.querySelector('#gt-active-order-edit-assigned'),
        delivery: modal.querySelector('#gt-active-order-edit-delivery'),
    };
    const setSelectValue = (select, value) => {
        if (!select) return;
        if (window.CoreSelect?.setValue) window.CoreSelect.setValue(select, value ?? '');
        else select.value = value ?? '';
    };
    const openEditor = (trigger) => {
        fields.id.value = trigger.dataset.orderId || '';
        fields.title.textContent = `Editar orden ${trigger.dataset.orderLabel || ''}`.trim();
        fields.reason.value = trigger.dataset.breakdownReason || '';
        fields.notes.value = trigger.dataset.generalNotes || '';
        setSelectValue(fields.type, trigger.dataset.orderType || 'reparacion');
        setSelectValue(fields.priority, trigger.dataset.priority || 'media');
        setSelectValue(fields.assigned, trigger.dataset.assignedUserId || '');
        fields.delivery.value = trigger.dataset.promisedDeliveryAt || '';
        window.CorePines.mountAll?.(modal);
        window.CorePines.openModal(modal, { initialFocus: '#gt-active-order-edit-reason' });
    };
    root.querySelectorAll('[data-gt-active-order-edit="1"]').forEach((trigger) => {
        if (trigger.dataset.gtActiveOrderEditBound === '1') return;
        trigger.dataset.gtActiveOrderEditBound = '1';
        trigger.addEventListener('click', () => openEditor(trigger));
    });
})();
</script>
