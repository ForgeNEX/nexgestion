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
$paymentState = trim((string) ($_GET['payment_state'] ?? ''));
if (!in_array($paymentState, ['', 'due'], true)) {
    $paymentState = '';
}
$sort = trim((string) ($_GET['sort'] ?? 'closed_desc'));
$sortOptions = ['closed_desc' => 'Entrega más reciente', 'payment_asc' => 'Cobro pendiente primero'];
if (!isset($sortOptions[$sort])) {
    $sort = 'closed_desc';
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 20);
if (!in_array($perPage, [10, 20, 50, 100], true)) {
    $perPage = 20;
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
    $where = ["o.status='entregado'"];
    $params = [];
    if ($paymentState === 'due') {
        $where[] = "COALESCE(o.payment_status, 'pending') <> 'paid'";
    }
    if ($q !== '') {
        $where[] = '(v.plate LIKE :q OR c.name LIKE :q OR o.public_code LIKE :q)';
        $params[':q'] = '%' . $q . '%';
    }
    $whereSql = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM mod_tr_work_orders o INNER JOIN clients c ON c.id=o.client_id INNER JOIN mod_tr_vehicles v ON v.id=o.vehicle_id WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    if ($page > $pages) {
        $page = $pages;
    }
    $offset = ($page - 1) * $perPage;
    $orderBy = $sort === 'payment_asc'
        ? "COALESCE(o.payment_status, 'pending') = 'paid' ASC, o.closed_at DESC, o.updated_at DESC"
        : 'o.closed_at DESC, o.updated_at DESC';
    $stmt = $pdo->prepare("SELECT o.id,o.public_code,o.closed_at,o.payment_status,o.paid_amount,c.name AS client_name,v.plate,v.brand,v.model
        FROM mod_tr_work_orders o
        INNER JOIN clients c ON c.id=o.client_id
        INNER JOIN mod_tr_vehicles v ON v.id=o.vehicle_id
        WHERE {$whereSql}
        ORDER BY {$orderBy}
        LIMIT :lim OFFSET :off");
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

$paymentOptions = tr_payment_status_options();
ob_start();
?>
<label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Cobro</span><select name="payment_state" data-core-select data-core-select-search="false" data-core-select-engine="native" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-primary"><option value="">Todos los estados</option><option value="due" <?php echo $paymentState === 'due' ? 'selected' : ''; ?>>Entregadas sin cobrar completo</option></select></label>
<?php
$coreListFilterControlsHtml = trim((string) ob_get_clean());
$coreListDefinition = new ListDefinition(
    'tr-historial',
    (string) ($settings['texts']['history_title'] ?? 'Historial Cerrado'),
    [
        ListColumn::meta('orden', 'Orden', 'order_label', 'public_code'),
        ListColumn::text('cliente', 'Cliente', 'client_name'),
        ListColumn::text('vehiculo', 'Vehículo', 'vehicle_label'),
        ListColumn::text('entrega', 'Entrega', 'closed_at'),
        new ListColumn('cobro', 'Cobro', static function (array $row) use ($paymentOptions): string {
            $status = (string) ($row['payment_status'] ?? 'pending');
            $label = $paymentOptions[$status] ?? 'Pendiente';
            $color = $status === 'paid' ? 'emerald' : ($status === 'partial' ? 'amber' : 'red');
            return ui_render_badge($label . ' · ' . number_format((float) ($row['paid_amount'] ?? 0), 2) . ' EUR', $color);
        }),
    ],
    filters: [new ListFilter('payment_state', 'Cobro', 'select', ['due' => 'Entregadas sin cobrar completo'])],
    rowActions: [
        new ListAction('view', 'Ver orden', attributes: static function (array $row): array {
            $id = (int) ($row['id'] ?? 0);
            $adminUrl = 'admin.php?view=tr_orden&id=' . $id;
            return ['href' => $adminUrl, 'hx-get' => 'router.php?view=tr_orden&id=' . $id, 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => $adminUrl];
        }, icon: 'eye'),
        ListAction::post('delete', 'Eliminar orden', static fn(array $row): array => ['action' => 'router.php?view=tr_historial&action=delete_order', 'hx-post' => 'router.php?view=tr_historial&action=delete_order', 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-confirm' => '¿Eliminar definitivamente esta orden entregada? Esta acción no se puede deshacer.'], static fn(array $row): array => ['work_order_id' => (int) ($row['id'] ?? 0)], variant: 'danger', icon: 'trash-2'),
    ],
    search: ListSearch::server('q', 'Buscar matrícula, cliente o código…', ['plate', 'client_name', 'public_code']),
    sort: new ListSort($sortOptions, 'closed_desc'),
    pagination: ListPagination::paged([10, 20, 50, 100], 20),
    navigation: new ListNavigation('router.php?view=tr_historial', 'admin.php?view=tr_historial'),
    surface: new ListSurface('tr-historial', 'taller_reparaciones:historial:v2', contractVersion: 'v2')
);
$coreListState = new ListState(search: $q, filters: ['payment_state' => $paymentState], sort: $sort, page: $page, perPage: $perPage);
$coreListResult = new ListResult(array_map(static function (array $row): array {
    $row['order_label'] = '#' . (int) ($row['id'] ?? 0);
    $row['vehicle_label'] = trim((string) ($row['plate'] ?? '') . ' · ' . (string) ($row['brand'] ?? '') . ' ' . (string) ($row['model'] ?? ''));
    return $row;
}, $rows), $total, 'No hay órdenes entregadas que coincidan con los filtros actuales.');
$coreListRowsMode = 'columns';
$coreListSurfaceClass = 'space-y-2';
$coreListTableClass = 'min-w-[980px] w-full text-left border-collapse text-sm';
$coreListFeedbackHtml = '';
if ($actionOk === true || $actionError) {
    $feedbackText = (string) ($actionOk === true ? ($actionMessage !== '' ? $actionMessage : 'Operación completada.') : $actionError);
    $feedbackTone = $actionOk === true ? 'emerald' : 'red';
    $coreListFeedbackHtml = '<div data-action-feedback="1" data-feedback-type="' . ($actionOk === true ? 'success' : 'error') . '" data-feedback-message="' . s($feedbackText) . '" role="alert" class="rounded-md border border-' . $feedbackTone . '-500/30 bg-' . $feedbackTone . '-500/10 px-4 py-3 text-' . $feedbackTone . '-700"><p class="label-mono text-[10px]">' . s($feedbackText) . '</p></div>';
}
?>
<div class="space-y-6">
    <?php ob_start(); ?><div class="flex flex-wrap items-center gap-2"><button type="button" hx-get="router.php?view=tr_recepcion" hx-target="#main-content" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase transition-colors hover:brightness-110 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Nueva recepción</button><button type="button" hx-get="router.php?view=tr_activos" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase transition-colors hover:border-tertiary/40 hover:text-tertiary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Órdenes activas</button></div><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php $moduleHeroKey = 'default'; $moduleHeroTitle = (string) ($settings['texts']['history_title'] ?? 'Historial Cerrado'); $moduleHeroDescription = 'Consulta las órdenes entregadas, su cobro y su trazabilidad.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>
    <?php if ($paymentState === 'due'): ?><div class="rounded-md border border-sky-500/30 bg-sky-500/10 px-4 py-3" role="status"><p class="label-mono text-[10px] text-sky-700">Filtro activo: entregadas sin cobro completo.</p></div><?php endif; ?>
    <?php include __DIR__ . '/../../../views/partials/core_list_complete.php'; ?>
</div>
