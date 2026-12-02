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
tr_workshop_ensure_operational_schema($pdo);
$settings = tr_settings_get($pdo);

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
$sortOptions = [
    'updated_desc' => 'Actividad reciente',
    'delivery_asc' => 'Compromiso más próximo',
    'status_asc' => 'Estado',
];
if (!isset($sortOptions[$sort])) {
    $sort = 'updated_desc';
}
$staffUsers = tr_fetch_active_users_basic($pdo, 250);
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
    if ($status !== '') {
        $where[] = 'o.status = :status';
        $params[':status'] = $status;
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
            FROM mod_tr_parts_used pu
            WHERE pu.work_order_id = o.id
              AND COALESCE(pu.supply_status, 'stock') IN ('to_order','ordered')
        )";
    }
    if ($overduePartsOnly) {
        $where[] = "EXISTS (
            SELECT 1
            FROM mod_tr_parts_used pu
            WHERE pu.work_order_id = o.id
              AND COALESCE(pu.supply_status, 'stock') IN ('to_order','ordered')
              AND pu.expected_at IS NOT NULL
              AND pu.expected_at <> ''
              AND pu.expected_at < CURRENT_TIMESTAMP
        )";
    }
    if ($q !== '') {
        $where[] = '(v.plate LIKE :q OR c.name LIKE :q OR o.public_code LIKE :q OR o.breakdown_reason LIKE :q OR u.name LIKE :q)';
        $params[':q'] = '%' . $q . '%';
    }
    $whereSql = implode(' AND ', $where);
    $countSql = "SELECT COUNT(*)
        FROM mod_tr_work_orders o
        INNER JOIN clients c ON c.id=o.client_id
        INNER JOIN mod_tr_vehicles v ON v.id=o.vehicle_id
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
    $orderBy = match ($sort) {
        'delivery_asc' => 'o.promised_delivery_at IS NULL ASC, o.promised_delivery_at ASC, o.updated_at DESC',
        'status_asc' => 'o.status ASC, o.updated_at DESC',
        default => 'o.updated_at DESC',
    };
    $sql = "SELECT o.id,o.public_code,o.status,o.opened_at,o.breakdown_reason,o.general_notes,o.order_type,o.promised_delivery_at,o.assigned_user_id,o.priority,o.payment_status,o.paid_amount,
                   (
                       SELECT COUNT(*)
                       FROM mod_tr_parts_used pu
                       WHERE pu.work_order_id = o.id
                         AND COALESCE(pu.supply_status, 'stock') IN ('to_order','ordered')
                   ) AS pending_parts_count,
                   (SELECT COUNT(*) FROM mod_tr_work_order_findings wf WHERE wf.work_order_id = o.id) AS findings_count,
                   (SELECT COUNT(*) FROM mod_tr_parts_used pc WHERE pc.work_order_id = o.id) AS parts_count,
                   (SELECT COUNT(*) FROM mod_tr_labor_entries le WHERE le.work_order_id = o.id) AS labor_count,
                   c.name AS client_name,v.plate,v.brand,v.model,u.name AS assigned_user_name
            FROM mod_tr_work_orders o
            INNER JOIN clients c ON c.id=o.client_id
            INNER JOIN mod_tr_vehicles v ON v.id=o.vehicle_id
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
    $quickCounts['pending_approval'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_tr_work_orders WHERE status = 'esperando_aprobacion'")->fetchColumn();
    $quickCounts['waiting_parts'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_tr_work_orders WHERE status = 'esperando_piezas'")->fetchColumn();
    $quickCounts['overdue_parts'] = (int) $pdo->query("SELECT COUNT(DISTINCT o.id) FROM mod_tr_work_orders o INNER JOIN mod_tr_parts_used pu ON pu.work_order_id = o.id WHERE COALESCE(pu.supply_status, 'stock') IN ('to_order','ordered') AND pu.expected_at IS NOT NULL AND pu.expected_at <> '' AND pu.expected_at < CURRENT_TIMESTAMP")->fetchColumn();
    $quickCounts['ready_delivery'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_tr_work_orders WHERE status = 'listo_entrega'")->fetchColumn();
    $quickCounts['late'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_tr_work_orders WHERE status <> 'entregado' AND promised_delivery_at IS NOT NULL AND promised_delivery_at <> '' AND promised_delivery_at < CURRENT_TIMESTAMP")->fetchColumn();
    $quickCounts['pending_payment'] = (int) $pdo->query("SELECT COUNT(*) FROM mod_tr_work_orders WHERE status = 'entregado' AND COALESCE(payment_status, 'pending') <> 'paid'")->fetchColumn();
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
];
$paymentOptions = tr_payment_status_options();
$orderTypeOptions = tr_order_type_options();
$priorityOptions = tr_priority_options();

ob_start();
?>
<div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Estado</span><select name="status" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todos los estados</option><?php foreach ($allowedStatuses as $value): ?><option value="<?php echo s($value); ?>" <?php echo $status === $value ? 'selected' : ''; ?>><?php echo s(tr_status_label($settings, $value)); ?></option><?php endforeach; ?></select></label>
    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Responsable</span><select name="assigned_user_id" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todos los responsables</option><?php foreach ($assignedUserOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $assignedUserId === (int) $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Compromiso</span><select name="late_only" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todos</option><option value="1" <?php echo $lateOnly ? 'selected' : ''; ?>>Solo retrasadas</option></select></label>
    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Piezas</span><select name="pending_parts_only" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Con o sin piezas pendientes</option><option value="1" <?php echo $pendingPartsOnly ? 'selected' : ''; ?>>Solo con piezas pendientes</option></select></label>
    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Fecha de piezas</span><select name="overdue_parts_only" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todas las fechas</option><option value="1" <?php echo $overduePartsOnly ? 'selected' : ''; ?>>Solo piezas retrasadas</option></select></label>
</div>
<?php
$coreListFilterControlsHtml = trim((string) ob_get_clean());

$coreListDefinition = new ListDefinition(
    'tr-activos',
    (string) ($settings['texts']['active_title'] ?? 'Órdenes Activas'),
    [
        ListColumn::meta('orden', 'Orden', 'order_label', 'order_meta'),
        ListColumn::meta('cliente', 'Cliente', 'client_name', 'breakdown_reason'),
        ListColumn::text('vehiculo', 'Vehículo', 'vehicle_label'),
        new ListColumn('estado', 'Estado', static function (array $row) use ($settings, $statusBadgeColors): string {
            $status = (string) ($row['status'] ?? '');
            return ui_render_badge(tr_status_label($settings, $status), $statusBadgeColors[$status] ?? 'slate');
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
            $opened = trim((string) ($row['opened_at'] ?? ''));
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
            $promisedAt = trim((string) ($row['promised_delivery_at'] ?? ''));
            if ($promisedAt === '') {
                return ui_render_badge('Sin compromiso', 'slate');
            }
            $isLate = strtotime($promisedAt) !== false && strtotime($promisedAt) < time();
            return ui_render_badge($promisedAt, $isLate ? 'red' : 'amber');
        }),
    ],
    filters: [
        new ListFilter('status', 'Estado', 'select', array_combine($allowedStatuses, array_map(static fn(string $value): string => tr_status_label($settings, $value), $allowedStatuses))),
        new ListFilter('assigned_user_id', 'Responsable', 'select', $assignedUserOptions),
        new ListFilter('late_only', 'Compromiso', 'select', ['1' => 'Solo retrasadas']),
        new ListFilter('pending_parts_only', 'Piezas', 'select', ['1' => 'Solo con piezas pendientes']),
        new ListFilter('overdue_parts_only', 'Fecha de piezas', 'select', ['1' => 'Solo piezas retrasadas']),
    ],
    rowActions: [
        new ListAction('view', 'Ver ficha', attributes: static function (array $row): array {
            $id = (int) ($row['id'] ?? 0);
            $adminUrl = 'admin.php?view=tr_orden&id=' . $id;
            return ['href' => $adminUrl, 'hx-get' => 'router.php?view=tr_orden&id=' . $id, 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => $adminUrl];
        }, icon: 'eye'),
        new ListAction('edit', 'Editar orden', attributes: static function (array $row): array {
            return [
                'data-tr-active-order-edit' => '1',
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
    sort: new ListSort(['updated_desc' => 'Actividad reciente', 'delivery_asc' => 'Compromiso más próximo', 'status_asc' => 'Estado'], 'updated_desc'),
    pagination: ListPagination::paged([10, 20, 50, 100], 20),
    navigation: new ListNavigation('router.php?view=tr_activos', 'admin.php?view=tr_activos'),
    surface: new ListSurface('tr-activos', 'taller_reparaciones:activos:v2', contractVersion: 'v2')
);
$coreListState = new ListState(
    search: $q,
    filters: ['status' => $status, 'assigned_user_id' => $assignedUserId > 0 ? (string) $assignedUserId : '', 'late_only' => $lateOnly ? '1' : '', 'pending_parts_only' => $pendingPartsOnly ? '1' : '', 'overdue_parts_only' => $overduePartsOnly ? '1' : ''],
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
$coreListTableClass = 'min-w-[1100px] w-full text-left border-collapse text-sm';
$coreListFeedbackHtml = '';
if ($actionOk === true || $actionError) {
    $feedbackText = (string) ($actionOk === true ? ($actionMessage !== '' ? $actionMessage : 'Operación completada.') : $actionError);
    $feedbackTone = $actionOk === true ? 'emerald' : 'red';
    $coreListFeedbackHtml = '<div data-action-feedback="1" data-feedback-type="' . ($actionOk === true ? 'success' : 'error') . '" data-feedback-message="' . s($feedbackText) . '" role="alert" class="rounded-md border border-' . $feedbackTone . '-500/30 bg-' . $feedbackTone . '-500/10 px-4 py-3 text-' . $feedbackTone . '-700"><p class="label-mono text-[10px]">' . s($feedbackText) . '</p></div>';
}
?>
<div class="space-y-6" data-tr-active-orders-root="1">
    <?php ob_start(); ?><div class="flex flex-wrap items-center gap-2"><button type="button" hx-get="router.php?view=tr_recepcion" hx-target="#main-content" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase transition-colors hover:brightness-110 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Nueva recepción</button><button type="button" hx-get="router.php?view=tr_kanban" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase transition-colors hover:border-tertiary/40 hover:text-tertiary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Ver kanban</button></div><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php $moduleHeroKey = 'default'; $moduleHeroTitle = (string) ($settings['texts']['active_title'] ?? 'Órdenes Activas'); $moduleHeroDescription = 'Órdenes abiertas, compromisos de entrega y bloqueos de aprovisionamiento.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>
    <section class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-6">
        <?php foreach ([
            ['key' => 'pending_approval', 'label' => 'Pendientes de aprobación', 'url' => 'router.php?view=tr_activos&status=esperando_aprobacion', 'tone' => 'amber'],
            ['key' => 'waiting_parts', 'label' => 'Esperando piezas', 'url' => 'router.php?view=tr_pedidos&supply_status=ordered', 'tone' => 'orange'],
            ['key' => 'overdue_parts', 'label' => 'Piezas retrasadas', 'url' => 'router.php?view=tr_pedidos&overdue_only=1', 'tone' => 'red'],
            ['key' => 'ready_delivery', 'label' => 'Listas para entregar', 'url' => 'router.php?view=tr_activos&status=listo_entrega', 'tone' => 'emerald'],
            ['key' => 'late', 'label' => 'Compromiso vencido', 'url' => 'router.php?view=tr_activos&late_only=1', 'tone' => 'red'],
            ['key' => 'pending_payment', 'label' => 'Entregadas sin cobrar', 'url' => 'router.php?view=tr_historial&payment_state=due', 'tone' => 'sky'],
        ] as $card): ?>
            <button type="button" hx-get="<?php echo s($card['url']); ?>" hx-target="#main-content" class="text-left rounded-lg border border-<?php echo s($card['tone']); ?>-500/25 bg-<?php echo s($card['tone']); ?>-500/10 p-4 transition-colors hover:border-<?php echo s($card['tone']); ?>-500/50 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40"><p class="label-mono text-[10px] text-<?php echo s($card['tone']); ?>-700"><?php echo s($card['label']); ?></p><p class="mt-1 text-2xl font-display font-bold tabular-nums text-primary"><?php echo (int) $quickCounts[$card['key']]; ?></p></button>
        <?php endforeach; ?>
    </section>
    <?php include __DIR__ . '/../../../views/partials/core_list_complete.php'; ?>
</div>
<div id="tr-active-order-edit-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="tr-active-order-edit-title" aria-describedby="tr-active-order-edit-description" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <p class="core-pines-modal__eyebrow">Orden de trabajo</p>
                    <h3 id="tr-active-order-edit-title" class="core-pines-modal__title">Editar orden</h3>
                    <p id="tr-active-order-edit-description" class="core-pines-modal__description">Actualiza los datos operativos sin abrir una vista previa.</p>
                </div>
                <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar edición de orden" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
            </header>
            <form hx-post="router.php?view=tr_activos&action=update_order" hx-target="#main-content" hx-swap="innerHTML" hx-sync="#main-content:replace" hx-on::before-request="window.CorePines.closeModal('tr-active-order-edit-modal')" class="core-pines-modal__form">
                <input type="hidden" name="work_order_id" id="tr-active-order-edit-id" value="">
                <div class="core-pines-modal__body grid grid-cols-1 gap-4 p-5 md:grid-cols-2">
                    <div class="core-pines-modal__field md:col-span-2">
                        <label for="tr-active-order-edit-reason">Motivo de avería</label>
                        <input id="tr-active-order-edit-reason" type="text" name="breakdown_reason" required class="core-pines-modal__input w-full">
                    </div>
                    <div class="core-pines-modal__field">
                        <label for="tr-active-order-edit-type">Tipo de orden</label>
                        <select id="tr-active-order-edit-type" name="order_type" data-core-select data-core-select-search="false" class="core-pines-modal__input w-full">
                            <?php foreach ($orderTypeOptions as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="core-pines-modal__field">
                        <label for="tr-active-order-edit-priority">Prioridad</label>
                        <select id="tr-active-order-edit-priority" name="priority" data-core-select data-core-select-search="false" class="core-pines-modal__input w-full">
                            <?php foreach ($priorityOptions as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="core-pines-modal__field">
                        <label for="tr-active-order-edit-assigned">Responsable técnico</label>
                        <select id="tr-active-order-edit-assigned" name="assigned_user_id" data-core-select data-core-select-placeholder="Sin asignar" class="core-pines-modal__input w-full">
                            <option value="">Sin asignar</option>
                            <?php foreach ($staffUsers as $staff): ?><option value="<?php echo (int) ($staff['id'] ?? 0); ?>"><?php echo s((string) ($staff['name'] ?? 'Usuario')); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="core-pines-modal__field">
                        <label for="tr-active-order-edit-delivery">Entrega prometida</label>
                        <input id="tr-active-order-edit-delivery" type="text" name="promised_delivery_at" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Entrega prometida" class="core-pines-modal__input w-full">
                    </div>
                    <div class="core-pines-modal__field md:col-span-2">
                        <label for="tr-active-order-edit-notes">Notas internas</label>
                        <textarea id="tr-active-order-edit-notes" name="general_notes" rows="4" class="core-pines-modal__input w-full"></textarea>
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
    const root = document.querySelector('[data-tr-active-orders-root="1"]');
    const modal = document.getElementById('tr-active-order-edit-modal');
    if (!root || !modal || !window.CorePines?.openModal) return;

    const fields = {
        id: modal.querySelector('#tr-active-order-edit-id'),
        title: modal.querySelector('#tr-active-order-edit-title'),
        reason: modal.querySelector('#tr-active-order-edit-reason'),
        notes: modal.querySelector('#tr-active-order-edit-notes'),
        type: modal.querySelector('#tr-active-order-edit-type'),
        priority: modal.querySelector('#tr-active-order-edit-priority'),
        assigned: modal.querySelector('#tr-active-order-edit-assigned'),
        delivery: modal.querySelector('#tr-active-order-edit-delivery'),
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
        window.CorePines.openModal(modal, { initialFocus: '#tr-active-order-edit-reason' });
    };
    root.querySelectorAll('[data-tr-active-order-edit="1"]').forEach((trigger) => {
        if (trigger.dataset.trActiveOrderEditBound === '1') return;
        trigger.dataset.trActiveOrderEditBound = '1';
        trigger.addEventListener('click', () => openEditor(trigger));
    });
})();
</script>
