<?php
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

require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$result = is_array($module_action_result ?? null) ? $module_action_result : [];
$actionOk = ($result['ok'] ?? null) === true;
$actionError = (string) ($result['error'] ?? '');
$actionMessage = (string) ($result['message'] ?? '');
$propertyId = hos_primary_property_id($pdo);
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$paymentsSearch = trim((string) ($_GET['payments_q'] ?? ''));
$paymentsSortOptions = ['created_desc' => 'Más recientes', 'amount_desc' => 'Mayor importe', 'guest_asc' => 'Huésped'];
$paymentsSort = trim((string) ($_GET['payments_sort'] ?? 'created_desc'));
if (!array_key_exists($paymentsSort, $paymentsSortOptions)) {
    $paymentsSort = 'created_desc';
}
$paymentsPage = max(1, (int) ($_GET['payments_page'] ?? 1));
$paymentsPerPage = hos_core_list_size('payments_per_page', [10, 25, 50], 10);
$paymentLinks = hos_fetch_payment_links($pdo, [
    'property_id' => $propertyId,
    'status' => $statusFilter,
]);
$paymentsList = hos_prepare_core_list_rows(
    $paymentLinks,
    $paymentsSearch,
    ['guest_name', 'property_name', 'unit_code', 'unit_name', 'link_label', 'status'],
    $paymentsSort,
    [
        'created_desc' => ['field' => 'created_at', 'direction' => 'desc'],
        'amount_desc' => ['field' => 'amount', 'direction' => 'desc', 'numeric' => true],
        'guest_asc' => ['field' => 'guest_name'],
    ],
    $paymentsPage,
    $paymentsPerPage
);
$paymentLinks = $paymentsList['rows'];
$paymentsPage = $paymentsList['page'];
$overview = hos_fetch_payment_overview($pdo, [
    'property_id' => $propertyId,
    'status' => $statusFilter,
]);
$paymentStatusOptions = hos_payment_link_status_options();
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Cobros';
    $moduleHeroDescription = 'Gestión operativa de Cobros.';
    $moduleHeroSectionClass = 'mb-6';
    $hospitalitySectionActive = 'hospitality_ops_cobros';
    $hospitalitySectionItems = hos_module_navigation_items();
    ob_start();
    include __DIR__ . '/partials/section_actions.php';
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6" data-core-select-engine="native">
    <?php if ($actionOk): ?><div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?></p></div><?php elseif ($actionError !== ''): ?><div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s($actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s($actionError); ?></p></div><?php endif; ?>

    <section class="grid gap-4 md:grid-cols-3">
        <article class="rounded-lg border border-secondary/10 bg-surface p-4">
            <p class="label-mono text-[10px] text-secondary">Pendientes</p>
            <p class="mt-2 text-3xl font-display font-bold text-primary"><?php echo (int) ($overview['pending_count'] ?? 0); ?></p>
            <p class="mt-1 text-sm text-secondary"><?php echo s(number_format((float) ($overview['pending_amount'] ?? 0), 2, ',', '.')); ?> EUR</p>
        </article>
        <article class="rounded-lg border border-secondary/10 bg-surface p-4">
            <p class="label-mono text-[10px] text-secondary">Pagados</p>
            <p class="mt-2 text-3xl font-display font-bold text-primary"><?php echo (int) ($overview['paid_count'] ?? 0); ?></p>
            <p class="mt-1 text-sm text-secondary"><?php echo s(number_format((float) ($overview['paid_amount'] ?? 0), 2, ',', '.')); ?> EUR</p>
        </article>
        <article class="rounded-lg border border-secondary/10 bg-surface p-4">
            <p class="label-mono text-[10px] text-secondary">Borradores</p>
            <p class="mt-2 text-3xl font-display font-bold text-primary"><?php echo (int) ($overview['draft_count'] ?? 0); ?></p>
            <p class="mt-1 text-sm text-secondary"><?php echo s(number_format((float) ($overview['draft_amount'] ?? 0), 2, ',', '.')); ?> EUR</p>
        </article>
    </section>

    <div class="flex justify-end"><form method="post" action="router.php?view=hospitality_ops_cobros&action=reconcile_payment_links" hx-post="router.php?view=hospitality_ops_cobros&action=reconcile_payment_links" hx-target="#main-content" hx-push-url="admin.php?view=hospitality_ops_cobros" class="inline"><button type="submit" class="bg-tertiary px-4 h-10 rounded-md text-white label-mono text-[10px]">Conciliar cobros</button></form></div>
    <?php ob_start(); ?>
        <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Estado</span><select name="status" data-core-select data-core-select-search="false" data-core-select-engine="native" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 text-primary"><option value="">Todos los estados</option><?php foreach ($paymentStatusOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $statusFilter === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>
    <?php ob_start(); ?>
        <?php foreach ($paymentLinks as $link): ?>
            <?php $checkoutUrl = (string) (($link['core_checkout_url'] ?? '') ?: ($link['payment_url'] ?? '')); ?>
            <tr data-core-list-row data-core-list-row-key="<?php echo (int) ($link['id'] ?? 0); ?>" class="transition-colors hover:bg-neutral/50 focus-within:bg-neutral/50">
                <td data-core-list-column="reservation" class="px-3 py-3"><div class="font-medium text-primary"><?php echo s((string) $link['guest_name']); ?></div><div class="text-secondary"><?php echo s((string) $link['property_name']); ?></div></td>
                <td data-core-list-column="unit" class="px-3 py-3 text-primary"><?php echo s((string) $link['unit_code'] . ' · ' . $link['unit_name']); ?></td>
                <td data-core-list-column="label" class="px-3 py-3"><div class="font-medium text-primary"><?php echo s((string) $link['link_label']); ?></div><div class="text-secondary"><?php echo s(hos_payment_link_source_options()[(string) $link['source_type']] ?? (string) $link['source_type']); ?></div></td>
                <td data-core-list-column="amount" class="px-3 py-3 text-primary"><?php echo s(number_format((float) ($link['amount'] ?? 0), 2, ',', '.')); ?> <?php echo s((string) ($link['currency'] ?? 'EUR')); ?></td>
                <td data-core-list-column="pms-status" class="px-3 py-3 text-primary"><?php echo s($paymentStatusOptions[(string) $link['status']] ?? (string) $link['status']); ?></td>
                <td data-core-list-column="core-status" class="px-3 py-3 text-primary"><?php echo s((string) (($link['core_order_status'] ?? '') ?: '—')); ?></td>
                <td data-core-list-column="link" class="px-3 py-3"><?php if ($checkoutUrl !== ''): ?><a href="<?php echo s($checkoutUrl); ?>" target="_blank" rel="noopener" class="text-tertiary underline">Abrir</a><?php else: ?><span class="text-secondary">—</span><?php endif; ?></td>
                <td data-core-list-column="actions" class="px-3 py-3"><a href="admin.php?view=hospitality_ops_estancias&open_edit=<?php echo (int) $link['reservation_id']; ?>" hx-get="router.php?view=hospitality_ops_estancias&open_edit=<?php echo (int) $link['reservation_id']; ?>" hx-target="#main-content" hx-push-url="admin.php?view=hospitality_ops_estancias&open_edit=<?php echo (int) $link['reservation_id']; ?>" class="rounded-md border border-secondary/20 px-2 py-1 text-xs text-primary">Abrir</a></td>
            </tr>
        <?php endforeach; ?>
    <?php $coreListRowsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $coreListDefinition = new ListDefinition(
        'hospitality-payment-links',
        'Links de cobro',
        [
            new ListColumn('reservation', 'Reserva', static fn(array $row): string => ''),
            new ListColumn('unit', 'Unidad', static fn(array $row): string => ''),
            new ListColumn('label', 'Etiqueta', static fn(array $row): string => ''),
            new ListColumn('amount', 'Importe', static fn(array $row): string => '', align: 'right'),
            new ListColumn('pms-status', 'Estado PMS', static fn(array $row): string => ''),
            new ListColumn('core-status', 'Estado core', static fn(array $row): string => ''),
            new ListColumn('link', 'Link', static fn(array $row): string => ''),
            new ListColumn('actions', 'Reserva', static fn(array $row): string => '', align: 'right'),
        ],
        filters: [
            new ListFilter('status', 'Estado', 'select', $paymentStatusOptions),
        ],
        search: ListSearch::server('payments_q', 'Buscar huésped, habitación o cobro', ['guest_name', 'property_name', 'unit_code', 'unit_name', 'link_label', 'status']),
        sort: new ListSort($paymentsSortOptions, 'created_desc', 'payments_sort'),
        pagination: ListPagination::paged([10, 25, 50], 10, 'payments_page', 'payments_per_page'),
        navigation: new ListNavigation('router.php?view=hospitality_ops_cobros', 'admin.php?view=hospitality_ops_cobros'),
        surface: new ListSurface('hospitality-payment-links', 'hospitality_ops:cobros:v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(
        search: $paymentsSearch,
        filters: ['status' => $statusFilter],
        sort: $paymentsSort,
        page: $paymentsPage,
        perPage: $paymentsPerPage
    );
    $coreListResult = new ListResult($paymentLinks, $paymentsList['total'], 'No hay cobros que coincidan con la vista actual.');
    $coreListTableClass = 'min-w-[1180px] w-full text-left border-collapse text-sm';
    include __DIR__ . '/../../../views/partials/core_list_complete.php';
    ?>
</div>
<?php include __DIR__ . '/partials/uix_contract.php'; ?>
