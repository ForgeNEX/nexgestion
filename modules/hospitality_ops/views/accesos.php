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
$permissionManager = $gestor_modulos ?? null;
$canManageAccess = is_object($permissionManager)
    && method_exists($permissionManager, 'tienePermiso')
    && $permissionManager->tienePermiso('hospitality_ops', 'hospitality_ops_accesos.gestionar', $current_group_id ?? null);
$result = is_array($module_action_result ?? null) ? $module_action_result : [];
$actionOk = ($result['ok'] ?? null) === true;
$actionError = (string) ($result['error'] ?? '');
$actionMessage = (string) ($result['message'] ?? '');
$baseAdminUrl = 'admin.php?view=hospitality_ops_accesos';
$baseRouteUrl = 'router.php?view=hospitality_ops_accesos';
$propertyFilter = hos_primary_property_id($pdo);
$unitFilter = (int) ($_GET['unit_id'] ?? 0);
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$providerFilter = trim((string) ($_GET['provider_key'] ?? ''));
$openCreate = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openEditDeviceId = (int) ($_GET['open_edit_device'] ?? 0);
$openTtlockSettings = trim((string) ($_GET['open_ttlock_settings'] ?? $_POST['open_ttlock_settings'] ?? '')) === '1';
$openTtlockSettings = $canManageAccess && $openTtlockSettings;
if (!$canManageAccess) {
    $openCreate = '';
    $openEditDeviceId = 0;
}
$showTtlockLocks = trim((string) ($_GET['show_ttlock_locks'] ?? '')) === '1';
$showTtlockAudit = trim((string) ($_GET['show_ttlock_audit'] ?? '')) === '1';
$accessTab = strtolower(trim((string) ($_GET['access_tab'] ?? $_POST['access_tab'] ?? 'resumen')));
if (!in_array($accessTab, ['resumen', 'cerraduras', 'configuracion'], true)) {
    $accessTab = 'resumen';
}
if ($showTtlockLocks || $showTtlockAudit || $openCreate === 'device' || $openEditDeviceId > 0) {
    $accessTab = 'cerraduras';
} elseif ($openCreate === 'credential') {
    $accessTab = 'resumen';
}
$primaryProperty = hos_primary_property($pdo);
$properties = $primaryProperty ? [$primaryProperty] : [];
$units = hos_fetch_units($pdo, $propertyFilter);
$allUnits = $units;
$reservations = hos_fetch_reservations($pdo, ['property_id' => $propertyFilter]);
$devices = hos_fetch_access_devices($pdo, [
    'property_id' => $propertyFilter,
    'unit_id' => $unitFilter,
    'provider_key' => $providerFilter,
]);
$credentials = hos_fetch_access_credentials($pdo, [
    'property_id' => $propertyFilter,
    'unit_id' => $unitFilter,
    'status' => $statusFilter,
]);
$bundles = hos_fetch_access_bundles($pdo, [
    'property_id' => $propertyFilter,
    'unit_id' => $unitFilter,
]);
$logs = hos_fetch_access_logs($pdo, ['limit' => 12]);
$providerOptions = hos_access_provider_options();
$bundleStatusOptions = hos_access_bundle_status_options();
$credentialStatusOptions = hos_access_credential_status_options();
$credentialTypeOptions = hos_access_credential_type_options();
$bundleSearch = trim((string) ($_GET['bundle_q'] ?? ''));
$bundleSortOptions = ['updated_desc' => 'Actividad reciente', 'guest_asc' => 'Huésped', 'unit_asc' => 'Habitación'];
$bundleSort = trim((string) ($_GET['bundle_sort'] ?? 'updated_desc'));
$bundleSort = array_key_exists($bundleSort, $bundleSortOptions) ? $bundleSort : 'updated_desc';
$bundlePage = max(1, (int) ($_GET['bundle_page'] ?? 1));
$bundlePerPage = hos_core_list_size('bundle_per_page', [10, 25, 50], 10);
$bundleList = hos_prepare_core_list_rows($bundles, $bundleSearch, ['guest_name', 'unit_code', 'unit_name', 'status'], $bundleSort, [
    'updated_desc' => ['field' => 'updated_at', 'direction' => 'desc'],
    'guest_asc' => ['field' => 'guest_name'],
    'unit_asc' => ['field' => 'unit_code'],
], $bundlePage, $bundlePerPage);
$bundles = $bundleList['rows'];
$bundlePage = $bundleList['page'];

$deviceSearch = trim((string) ($_GET['device_q'] ?? ''));
$deviceSortOptions = ['unit_asc' => 'Habitación', 'label_asc' => 'Etiqueta', 'provider_asc' => 'Proveedor'];
$deviceSort = trim((string) ($_GET['device_sort'] ?? 'unit_asc'));
$deviceSort = array_key_exists($deviceSort, $deviceSortOptions) ? $deviceSort : 'unit_asc';
$devicePage = max(1, (int) ($_GET['device_page'] ?? 1));
$devicePerPage = hos_core_list_size('device_per_page', [10, 25, 50], 10);
$deviceList = hos_prepare_core_list_rows($devices, $deviceSearch, ['property_name', 'unit_code', 'unit_name', 'device_label', 'provider_key', 'external_device_id'], $deviceSort, [
    'unit_asc' => ['field' => 'unit_code'],
    'label_asc' => ['field' => 'device_label'],
    'provider_asc' => ['field' => 'provider_key'],
], $devicePage, $devicePerPage);
$devices = $deviceList['rows'];
$devicePage = $deviceList['page'];

$credentialSearch = trim((string) ($_GET['credential_q'] ?? ''));
$credentialSortOptions = ['validity_desc' => 'Validez reciente', 'guest_asc' => 'Huésped', 'unit_asc' => 'Habitación'];
$credentialSort = trim((string) ($_GET['credential_sort'] ?? 'validity_desc'));
$credentialSort = array_key_exists($credentialSort, $credentialSortOptions) ? $credentialSort : 'validity_desc';
$credentialPage = max(1, (int) ($_GET['credential_page'] ?? 1));
$credentialPerPage = hos_core_list_size('credential_per_page', [10, 25, 50], 10);
$credentialList = hos_prepare_core_list_rows($credentials, $credentialSearch, ['property_name', 'unit_code', 'unit_name', 'guest_name', 'credential_label', 'access_type', 'status'], $credentialSort, [
    'validity_desc' => ['field' => 'valid_from', 'direction' => 'desc'],
    'guest_asc' => ['field' => 'guest_name'],
    'unit_asc' => ['field' => 'unit_code'],
], $credentialPage, $credentialPerPage);
$credentials = $credentialList['rows'];
$credentialPage = $credentialList['page'];
$editDevice = $openEditDeviceId > 0 ? hos_fetch_access_device($pdo, $openEditDeviceId) : null;
$ttlockSettings = hos_ttlock_settings($pdo);
$ttlockConfigured = hos_ttlock_is_configured($pdo);
$ttlockClientSecretSaved = (string) ($ttlockSettings['client_secret'] ?? '') !== '';
$ttlockPasswordSaved = (string) ($ttlockSettings['password_md5'] ?? '') !== '';
$ttlockExpiresAt = (int) ($ttlockSettings['expires_at'] ?? 0);
$ttlockLocks = [];
$ttlockLocksError = '';
$ttlockAuditRows = [];
$ttlockAuditError = '';
$ttlockAuditSummary = ['devices' => 0, 'with_discrepancies' => 0, 'local_missing_remote' => 0, 'remote_missing_local' => 0, 'local_without_external' => 0, 'recent_fail_logs_7d' => 0];
if ($showTtlockLocks && $ttlockConfigured) {
    $ttlockLocksResponse = hos_ttlock_list_locks($pdo, 1, 100);
    if (($ttlockLocksResponse['ok'] ?? false) === true) {
        $ttlockLocks = is_array($ttlockLocksResponse['data']['list'] ?? null) ? $ttlockLocksResponse['data']['list'] : [];
    } else {
        $ttlockLocksError = (string) ($ttlockLocksResponse['error'] ?? 'No se pudieron cargar locks TTLock.');
    }
}
if ($showTtlockAudit && $ttlockConfigured) {
    try {
        $ttlockAuditRows = hos_fetch_ttlock_audit_rows($pdo, [
            'property_id' => $propertyFilter,
            'unit_id' => $unitFilter,
        ]);
        $ttlockAuditSummary['devices'] = count($ttlockAuditRows);
        foreach ($ttlockAuditRows as $auditRow) {
            $hasDiscrepancy = ((int) ($auditRow['local_missing_remote'] ?? 0) + (int) ($auditRow['remote_missing_local'] ?? 0) + (int) ($auditRow['local_without_external'] ?? 0) + (int) ($auditRow['status_mismatch'] ?? 0)) > 0;
            if ($hasDiscrepancy) {
                $ttlockAuditSummary['with_discrepancies']++;
            }
            $ttlockAuditSummary['local_missing_remote'] += (int) ($auditRow['local_missing_remote'] ?? 0);
            $ttlockAuditSummary['remote_missing_local'] += (int) ($auditRow['remote_missing_local'] ?? 0);
            $ttlockAuditSummary['local_without_external'] += (int) ($auditRow['local_without_external'] ?? 0);
            $ttlockAuditSummary['recent_fail_logs_7d'] += (int) ($auditRow['recent_fail_logs_7d'] ?? 0);
        }
    } catch (Throwable $e) {
        $ttlockAuditError = 'No se pudo ejecutar la auditoría TTLock.';
    }
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Accesos';
    $moduleHeroDescription = 'Gestión operativa de Accesos.';
    $moduleHeroSectionClass = 'mb-6';
    $hospitalitySectionActive = 'hospitality_ops_accesos';
    $hospitalitySectionItems = hos_module_navigation_items();
    ob_start();
    include __DIR__ . '/partials/section_actions.php';
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
    $hospitalitySubsectionActive = 'access-' . $accessTab;
    $hospitalitySubsectionItems = [
        ['view' => 'hospitality_ops_accesos', 'key' => 'access-resumen', 'label' => 'Resumen de accesos', 'query' => '&access_tab=resumen', 'icon' => 'list'],
        ['view' => 'hospitality_ops_accesos', 'key' => 'access-cerraduras', 'label' => 'Cerraduras', 'query' => '&access_tab=cerraduras', 'icon' => 'key'],
        ['view' => 'hospitality_ops_accesos', 'key' => 'access-configuracion', 'label' => 'Configuración TTLock', 'query' => '&access_tab=configuracion', 'icon' => 'settings'],
    ];
    ob_start();
    include __DIR__ . '/partials/section_icon_actions.php';
    $hospitalitySubsectionActionsHtml = trim((string) ob_get_clean());
?>
<div class="mb-4"><?php echo $hospitalitySubsectionActionsHtml; ?></div>
<div class="space-y-6" data-core-select-engine="native">
    <?php if ($actionOk): ?><div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?></p></div><?php elseif ($actionError !== ''): ?><div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s($actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s($actionError); ?></p></div><?php endif; ?>

    <?php if ($accessTab === 'configuracion'): ?>
    <section class="grid gap-4 lg:grid-cols-3">
    <article class="rounded-lg border border-secondary/10 bg-surface p-4 lg:col-span-2">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="label-mono text-[10px] text-tertiary">INTEGRACIÓN</p>
                <h3 class="mt-1 font-display font-bold text-primary uppercase">API TTLock</h3>
                <p class="mt-1 text-sm text-secondary">Europa · euapi.ttlock.com. Gestiona una vez las credenciales para emitir y sincronizar accesos.</p>
            </div>
            <div class="flex items-center gap-3">
                <span data-ds-component="badge" data-ds-accent="<?php echo $ttlockConfigured ? 'success' : 'warning'; ?>" class="rounded-full border px-3 py-1 text-xs <?php echo s(ui_badge_skin_classes($ttlockConfigured ? 'success' : 'warning', 'soft')); ?>">
                    <?php echo $ttlockConfigured ? 'Configurado' : 'Pendiente'; ?>
                </span>
                <?php if ($canManageAccess): ?><a href="<?php echo s($baseAdminUrl . '&access_tab=configuracion&open_ttlock_settings=1'); ?>" hx-get="<?php echo s($baseRouteUrl . '&access_tab=configuracion&open_ttlock_settings=1'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&access_tab=configuracion&open_ttlock_settings=1'); ?>" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Gestionar configuración</a><?php endif; ?>
            </div>
        </div>
    </article>
    <article class="rounded-lg border border-secondary/10 bg-surface p-4">
        <p class="label-mono text-[10px] text-secondary">SESIÓN API</p>
        <p class="mt-2 text-sm font-semibold text-primary"><?php echo $ttlockExpiresAt > time() ? 'Token activo' : 'Sin sesión activa'; ?></p>
        <p class="mt-1 text-xs text-secondary"><?php echo $ttlockExpiresAt > time() ? 'Vigente hasta ' . s(date('Y-m-d H:i', $ttlockExpiresAt)) : 'Se generará al probar la conexión.'; ?></p>
    </article>
    </section>
    <section class="rounded-lg border border-secondary/10 bg-surface p-4">
        <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between sm:gap-3">
            <div>
                <p class="label-mono text-[10px] text-tertiary">OPERACIÓN</p>
                <h3 class="mt-1 font-display font-bold text-primary uppercase">Pruebas y sincronización</h3>
                <p class="text-sm text-secondary mt-1">Estas acciones usan la configuración guardada. No vuelven a pedir ni modifican tus credenciales.</p>
            </div>
            <span class="text-xs text-secondary">Token <?php echo $ttlockExpiresAt > time() ? 'vigente hasta ' . s(date('Y-m-d H:i', $ttlockExpiresAt)) : 'sin sesión activa'; ?>.</span>
        </div>
        <?php if ($canManageAccess): ?><div class="mt-4 grid gap-3 md:grid-cols-2">
            <form method="post" action="<?php echo s($baseRouteUrl . '&action=test_ttlock_connection'); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=test_ttlock_connection" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&access_tab=configuracion'); ?>" class="rounded-md border border-secondary/10 bg-neutral p-4">
                <input type="hidden" name="access_tab" value="configuracion">
                <h4 class="font-semibold text-primary">Probar conexión</h4>
                <p class="mt-1 text-xs text-secondary">Autentica contra TTLock y consulta las cerraduras visibles.</p>
                <button type="submit" class="mt-4 rounded-md bg-sky-600 px-4 py-2 text-sm font-semibold text-white">Probar conexión</button>
            </form>
            <form method="post" action="<?php echo s($baseRouteUrl . '&action=sync_ttlock_devices_bulk'); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=sync_ttlock_devices_bulk" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&access_tab=configuracion'); ?>" class="rounded-md border border-secondary/10 bg-neutral p-4">
                <input type="hidden" name="access_tab" value="configuracion">
                <h4 class="font-semibold text-primary">Sincronizar actividad</h4>
                <p class="mt-1 text-xs text-secondary">Lee los registros recientes de las cerraduras ya vinculadas.</p>
                <button type="submit" class="mt-4 rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Sync masiva</button>
            </form>
        </div><?php endif; ?>
        <div class="mt-4 flex flex-wrap items-center gap-3 border-t border-secondary/10 pt-4">
            <a href="<?php echo s($baseAdminUrl . '&show_ttlock_locks=1' . ($propertyFilter > 0 ? '&property_id=' . $propertyFilter : '')); ?>" hx-get="<?php echo s($baseRouteUrl . '&show_ttlock_locks=1' . ($propertyFilter > 0 ? '&property_id=' . $propertyFilter : '')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&show_ttlock_locks=1' . ($propertyFilter > 0 ? '&property_id=' . $propertyFilter : '')); ?>" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Descubrir cerraduras</a>
            <a href="<?php echo s($baseAdminUrl . '&show_ttlock_audit=1' . ($propertyFilter > 0 ? '&property_id=' . $propertyFilter : '') . ($unitFilter > 0 ? '&unit_id=' . $unitFilter : '')); ?>" hx-get="<?php echo s($baseRouteUrl . '&show_ttlock_audit=1' . ($propertyFilter > 0 ? '&property_id=' . $propertyFilter : '') . ($unitFilter > 0 ? '&unit_id=' . $unitFilter : '')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&show_ttlock_audit=1' . ($propertyFilter > 0 ? '&property_id=' . $propertyFilter : '') . ($unitFilter > 0 ? '&unit_id=' . $unitFilter : '')); ?>" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Auditar TTLock</a>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($accessTab === 'cerraduras' && $showTtlockAudit): ?>
    <section class="rounded-lg border border-secondary/10 bg-surface p-4">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h3 class="font-display font-bold text-primary uppercase">Auditoría TTLock</h3>
                <p class="text-sm text-secondary mt-1">Compara credenciales activas locales vs remotas, resume último sync y marca fallos recientes por dispositivo.</p>
            </div>
            <a href="<?php echo s($baseAdminUrl); ?>" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Ocultar</a>
        </div>
        <?php if ($ttlockAuditError !== ''): ?>
            <div class="mt-4 rounded-md border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700"><?php echo s($ttlockAuditError); ?></div>
        <?php else: ?>
            <div class="mt-4 grid gap-3 md:grid-cols-5">
                <div class="rounded-md border border-secondary/10 bg-neutral px-4 py-3"><p class="label-mono text-[10px] text-secondary">Dispositivos auditados</p><p class="mt-1 text-2xl font-semibold text-primary"><?php echo (int) $ttlockAuditSummary['devices']; ?></p></div>
                <div class="rounded-md border border-secondary/10 bg-neutral px-4 py-3"><p class="label-mono text-[10px] text-secondary">Con descuadres</p><p class="mt-1 text-2xl font-semibold text-amber-700"><?php echo (int) $ttlockAuditSummary['with_discrepancies']; ?></p></div>
                <div class="rounded-md border border-secondary/10 bg-neutral px-4 py-3"><p class="label-mono text-[10px] text-secondary">Local sin remoto</p><p class="mt-1 text-2xl font-semibold text-red-700"><?php echo (int) $ttlockAuditSummary['local_missing_remote']; ?></p></div>
                <div class="rounded-md border border-secondary/10 bg-neutral px-4 py-3"><p class="label-mono text-[10px] text-secondary">Remoto sin local</p><p class="mt-1 text-2xl font-semibold text-indigo-700"><?php echo (int) $ttlockAuditSummary['remote_missing_local']; ?></p></div>
                <div class="rounded-md border border-secondary/10 bg-neutral px-4 py-3"><p class="label-mono text-[10px] text-secondary">Fallos 7d</p><p class="mt-1 text-2xl font-semibold text-rose-700"><?php echo (int) $ttlockAuditSummary['recent_fail_logs_7d']; ?></p></div>
            </div>
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead><tr class="border-b border-secondary/10 text-left label-mono text-[10px] text-secondary"><th class="px-3 py-2">Unidad</th><th class="px-3 py-2">Dispositivo</th><th class="px-3 py-2">Activas</th><th class="px-3 py-2">Descuadres</th><th class="px-3 py-2">Registros remotos</th><th class="px-3 py-2">Último sync</th><th class="px-3 py-2">Última conciliación</th><th class="px-3 py-2">Estado</th><th class="px-3 py-2">Acciones</th></tr></thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php if (!$ttlockAuditRows): ?><tr><td colspan="9" class="px-3 py-4 text-secondary">No hay dispositivos TTLock para auditar en este contexto.</td></tr><?php endif; ?>
                        <?php foreach ($ttlockAuditRows as $auditRow): ?>
                            <?php $auditDevice = $auditRow['device'] ?? []; $recommendations = hos_ttlock_audit_recommendations($auditRow); ?>
                            <tr>
                                <td class="px-3 py-2"><?php echo s((string) (($auditDevice['property_name'] ?? '') . ' · ' . ($auditDevice['unit_code'] ?? ''))); ?></td>
                                <td class="px-3 py-2"><?php echo s((string) (($auditDevice['device_label'] ?? '—') . ' · ' . (($auditDevice['external_device_id'] ?? '') !== '' ? $auditDevice['external_device_id'] : 'sin lockId'))); ?></td>
                                <td class="px-3 py-2"><?php echo s((string) ((int) ($auditRow['local_live'] ?? 0) . ' local / ' . (int) ($auditRow['remote_live'] ?? 0) . ' remoto')); ?></td>
                                <td class="px-3 py-2"><?php echo s((string) ('L→R ' . (int) ($auditRow['local_missing_remote'] ?? 0) . ' · R→L ' . (int) ($auditRow['remote_missing_local'] ?? 0) . ' · sin ext ' . (int) ($auditRow['local_without_external'] ?? 0))); ?></td>
                                <td class="px-3 py-2"><?php echo s((string) ((int) ($auditRow['recent_records_success'] ?? 0) . ' ok / ' . (int) ($auditRow['recent_records_failed'] ?? 0) . ' fallo / ' . (int) ($auditRow['recent_records_total'] ?? 0) . ' total')); ?></td>
                                <td class="px-3 py-2"><?php echo s((string) (($auditRow['last_sync_at'] ?? '') ?: '—')); ?></td>
                                <td class="px-3 py-2"><?php echo s((string) (($auditRow['last_reconcile_at'] ?? '') ?: '—')); ?></td>
                                <td class="px-3 py-2">
                                    <?php if (($auditRow['ok'] ?? false) === true): ?>
                                        <span class="<?php echo (((int) ($auditRow['local_missing_remote'] ?? 0) + (int) ($auditRow['remote_missing_local'] ?? 0) + (int) ($auditRow['local_without_external'] ?? 0) + (int) ($auditRow['status_mismatch'] ?? 0)) > 0) ? 'text-amber-700' : 'text-emerald-700'; ?>">
                                            <?php echo (((int) ($auditRow['local_missing_remote'] ?? 0) + (int) ($auditRow['remote_missing_local'] ?? 0) + (int) ($auditRow['local_without_external'] ?? 0) + (int) ($auditRow['status_mismatch'] ?? 0)) > 0) ? 'Revisar' : 'Alineado'; ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-red-700"><?php echo s((string) ($auditRow['error'] ?? 'Error remoto')); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-2">
                                    <div class="flex flex-wrap gap-2">
                                        <?php if ($canManageAccess): ?>
                                        <form method="post" action="<?php echo s($baseRouteUrl . '&action=repair_ttlock_device'); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=repair_ttlock_device" hx-target="#main-content" class="inline">
                                            <input type="hidden" name="id" value="<?php echo (int) ($auditDevice['id'] ?? 0); ?>">
                                            <button type="submit" class="rounded-md border border-violet-500/30 px-2 py-1 text-xs text-violet-700">Reparar</button>
                                        </form>
                                        <form method="post" action="<?php echo s($baseRouteUrl . '&action=sync_ttlock_device'); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=sync_ttlock_device" hx-target="#main-content" class="inline">
                                            <input type="hidden" name="id" value="<?php echo (int) ($auditDevice['id'] ?? 0); ?>">
                                            <button type="submit" class="rounded-md border border-sky-500/30 px-2 py-1 text-xs text-sky-700">Sync</button>
                                        </form>
                                        <form method="post" action="<?php echo s($baseRouteUrl . '&action=reconcile_ttlock_device'); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=reconcile_ttlock_device" hx-target="#main-content" class="inline">
                                            <input type="hidden" name="id" value="<?php echo (int) ($auditDevice['id'] ?? 0); ?>">
                                            <button type="submit" class="rounded-md border border-indigo-500/30 px-2 py-1 text-xs text-indigo-700">Conciliar</button>
                                        </form>
                                        <?php endif; ?>
                                        <span class="text-[11px] text-secondary"><?php echo s(hos_ttlock_audit_recommendations_label($recommendations)); ?></span>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($accessTab === 'cerraduras' && $showTtlockLocks): ?>
    <section class="rounded-lg border border-secondary/10 bg-surface p-4">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h3 class="font-display font-bold text-primary uppercase">Locks TTLock descubiertos</h3>
                <p class="text-sm text-secondary mt-1">Mapea cada lock remoto a una unidad local y crea o actualiza el dispositivo automáticamente.</p>
            </div>
            <a href="<?php echo s($baseAdminUrl); ?>" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Ocultar</a>
        </div>
        <?php if ($ttlockLocksError !== ''): ?>
            <div class="mt-4 rounded-md border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700"><?php echo s($ttlockLocksError); ?></div>
        <?php endif; ?>
        <div class="mt-4 overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead><tr class="border-b border-secondary/10 text-left label-mono text-[10px] text-secondary"><th class="px-3 py-2">Lock</th><th class="px-3 py-2">Alias</th><th class="px-3 py-2">Batería</th><th class="px-3 py-2">Gateway</th><th class="px-3 py-2">Unidad sugerida</th><th class="px-3 py-2">Importar</th></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (!$ttlockLocks && $ttlockLocksError === ''): ?><tr><td colspan="6" class="px-3 py-4 text-secondary">No hay locks TTLock disponibles para esta cuenta.</td></tr><?php endif; ?>
                    <?php foreach ($ttlockLocks as $lock): ?>
                        <?php
                        $matchUnit = hos_match_unit_for_ttlock_lock($allUnits, $lock);
                        $existingDevice = hos_fetch_access_device_by_provider_external($pdo, 'ttlock', (string) ($lock['lockId'] ?? ''));
                        $selectedPropertyId = $propertyFilter;
                        $rowUnits = $units;
                        $selectedUnitId = (int) ($existingDevice['unit_id'] ?? ($matchUnit['id'] ?? 0));
                        ?>
                        <tr>
                            <td class="px-3 py-2"><?php echo s((string) (($lock['lockId'] ?? '—') . ' · ' . ($lock['lockName'] ?? 'Sin nombre'))); ?></td>
                            <td class="px-3 py-2"><?php echo s((string) (($lock['lockAlias'] ?? '') !== '' ? $lock['lockAlias'] : '—')); ?></td>
                            <td class="px-3 py-2"><?php echo s((string) (($lock['electricQuantity'] ?? '—') . '%')); ?></td>
                            <td class="px-3 py-2"><?php echo ((int) ($lock['hasGateway'] ?? 0) === 1) ? 'Sí' : 'No'; ?></td>
                            <td class="px-3 py-2"><?php echo $matchUnit ? s((string) ($matchUnit['property_name'] . ' · ' . $matchUnit['unit_code'])) : 'Sin match'; ?></td>
                            <td class="px-3 py-2">
                                <?php if ($canManageAccess): ?><form method="post" action="<?php echo s($baseRouteUrl . '&action=import_ttlock_lock'); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=import_ttlock_lock" hx-target="#main-content" class="grid gap-2 md:grid-cols-4">
                                    <input type="hidden" name="lock_id" value="<?php echo s((string) ($lock['lockId'] ?? '')); ?>">
                                    <input type="hidden" name="lock_name" value="<?php echo s((string) ($lock['lockName'] ?? '')); ?>">
                                    <input type="hidden" name="lock_alias" value="<?php echo s((string) ($lock['lockAlias'] ?? '')); ?>">
                                    <label class="flex items-center gap-2 rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-xs text-primary md:col-span-4"><input type="checkbox" name="is_active" value="1" class="<?php echo s(ui_field_classes('choice')); ?>" <?php echo !isset($existingDevice['is_active']) || (int) ($existingDevice['is_active'] ?? 1) === 1 ? 'checked' : ''; ?>> Activo</label>
                                    <select name="unit_id" data-core-select data-core-select-search="false" class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                                        <option value="">Unidad</option>
                                        <?php foreach ($rowUnits as $unit): ?><option value="<?php echo (int) $unit['id']; ?>" <?php echo $selectedUnitId === (int) $unit['id'] ? 'selected' : ''; ?>><?php echo s((string) $unit['property_name'] . ' · ' . $unit['unit_code']); ?></option><?php endforeach; ?>
                                    </select>
                                    <select name="device_role" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                                        <?php foreach (hos_access_device_role_options() as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $value === (string) ($existingDevice['device_role'] ?? 'unit') ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
                                    </select>
                                    <div class="md:col-span-2 flex items-center gap-2">
                                        <button type="submit" class="rounded-md border border-emerald-500/30 px-3 py-2 text-xs text-emerald-700"><?php echo $existingDevice ? 'Remapear' : 'Importar'; ?></button>
                                        <?php if ($existingDevice): ?><span class="text-[11px] text-secondary">Ya existe como dispositivo local.</span><?php endif; ?>
                                    </div>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($canManageAccess && ($openCreate === 'device' || $editDevice)): ?>
    <div id="hospitality-access-device-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="hospitality-access-device-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div><h3 id="hospitality-access-device-modal-title" class="font-display font-bold text-primary uppercase"><?php echo $editDevice ? 'Editar dispositivo' : 'Nuevo dispositivo'; ?></h3><p class="mt-1 text-sm text-secondary">Configura el dispositivo local sin alterar su proveedor ni su contrato de sincronización.</p></div>
                    <a href="<?php echo s($baseAdminUrl); ?>" data-core-pines-modal-close="1" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Cerrar</a>
                </header>
        <form method="post" action="<?php echo s($baseRouteUrl . '&action=' . ($editDevice ? 'update_access_device' : 'create_access_device')); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=<?php echo $editDevice ? 'update_access_device' : 'create_access_device'; ?>" hx-target="#main-content" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="mt-4 grid gap-3 md:grid-cols-3">
            <?php if ($editDevice): ?><input type="hidden" name="id" value="<?php echo (int) $editDevice['id']; ?>"><?php endif; ?>
            <select name="unit_id" data-core-select required class="<?php echo s(ui_field_classes('select')); ?>">
                <option value="">Unidad</option>
                <?php foreach ($units as $unit): ?><option value="<?php echo (int) $unit['id']; ?>" <?php echo ((int) ($editDevice['unit_id'] ?? $unitFilter) === (int) $unit['id']) ? 'selected' : ''; ?>><?php echo s((string) $unit['property_name'] . ' · ' . $unit['unit_code']); ?></option><?php endforeach; ?>
            </select>
            <select name="provider_key" data-core-select class="<?php echo s(ui_field_classes('select')); ?>">
                <?php foreach (hos_access_provider_options() as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo (($editDevice['provider_key'] ?? 'manual') === $value) ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
            </select>
            <select name="device_role" data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select')); ?>">
                <?php foreach (hos_access_device_role_options() as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo (($editDevice['device_role'] ?? 'unit') === $value) ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
            </select>
            <input type="text" name="device_label" required placeholder="Etiqueta del dispositivo" value="<?php echo s((string) ($editDevice['device_label'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text')); ?>">
            <input type="text" name="external_device_id" placeholder="ID externo proveedor" value="<?php echo s((string) ($editDevice['external_device_id'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text')); ?>">
            <label class="flex items-center gap-2 rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm text-primary"><input type="checkbox" name="is_active" value="1" class="<?php echo s(ui_field_classes('choice')); ?>" <?php echo !isset($editDevice['is_active']) || (int) $editDevice['is_active'] === 1 ? 'checked' : ''; ?>> Activo</label>
            <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?> md:col-span-3"><?php echo $editDevice ? 'Guardar dispositivo' : 'Registrar dispositivo'; ?></button>
        </form>
            </section>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($canManageAccess && $openCreate === 'credential'): ?>
    <div id="hospitality-access-credential-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="hospitality-access-credential-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div><h3 id="hospitality-access-credential-modal-title" class="font-display font-bold text-primary uppercase">Nueva credencial</h3><p class="mt-1 text-sm text-secondary">Registra una credencial conservando el valor, estado y fechas del contrato actual.</p></div>
                    <a href="<?php echo s($baseAdminUrl); ?>" data-core-pines-modal-close="1" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Cerrar</a>
                </header>
        <form method="post" action="<?php echo s($baseRouteUrl . '&action=create_access_credential'); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=create_access_credential" hx-target="#main-content" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="mt-4 grid gap-3 md:grid-cols-3">
            <select name="reservation_id" data-core-select class="<?php echo s(ui_field_classes('select')); ?>">
                <option value="">Sin estancia asociada</option>
                <?php foreach ($reservations as $reservation): ?><option value="<?php echo (int) $reservation['id']; ?>"><?php echo s((string) $reservation['property_name'] . ' · ' . $reservation['unit_code'] . ' · ' . $reservation['guest_name'] . ' (' . $reservation['checkin_date'] . ' → ' . $reservation['checkout_date'] . ')'); ?></option><?php endforeach; ?>
            </select>
            <select name="unit_id" data-core-select required class="<?php echo s(ui_field_classes('select')); ?>">
                <option value="">Unidad</option>
                <?php foreach ($units as $unit): ?><option value="<?php echo (int) $unit['id']; ?>" <?php echo $unitFilter === (int) $unit['id'] ? 'selected' : ''; ?>><?php echo s((string) $unit['property_name'] . ' · ' . $unit['unit_code']); ?></option><?php endforeach; ?>
            </select>
            <select name="access_device_id" data-core-select class="<?php echo s(ui_field_classes('select')); ?>">
                <option value="">Sin dispositivo concreto</option>
                <?php foreach ($devices as $device): ?><option value="<?php echo (int) $device['id']; ?>"><?php echo s((string) $device['property_name'] . ' · ' . $device['unit_code'] . ' · ' . $device['device_label']); ?></option><?php endforeach; ?>
            </select>
            <select name="access_type" data-core-select class="<?php echo s(ui_field_classes('select')); ?>">
                <?php foreach (hos_access_credential_type_options() as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?>
            </select>
            <select name="provider_key" data-core-select class="<?php echo s(ui_field_classes('select')); ?>">
                <?php foreach (hos_access_provider_options() as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $value === 'manual' ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
            </select>
            <select name="status" data-core-select class="<?php echo s(ui_field_classes('select')); ?>">
                <?php foreach (hos_access_credential_status_options() as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $value === 'active' ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
            </select>
            <input type="text" name="credential_label" placeholder="Etiqueta credencial" class="<?php echo s(ui_field_classes('text')); ?>">
            <input type="text" name="code_value" placeholder="PIN / código / referencia" class="<?php echo s(ui_field_classes('text')); ?>">
            <input type="text" name="valid_from" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Válido desde" class="<?php echo s(ui_field_classes('text')); ?>">
            <input type="text" name="valid_until" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Válido hasta" class="<?php echo s(ui_field_classes('text')); ?>">
            <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?> md:col-span-3">Crear credencial</button>
        </form>
            </section>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($accessTab === 'resumen'): ?>
    <?php ob_start(); ?>
        <select name="unit_id" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?>"><option value="">Todas las unidades</option><?php foreach ($units as $unit): ?><option value="<?php echo (int) $unit['id']; ?>" <?php echo $unitFilter === (int) $unit['id'] ? 'selected' : ''; ?>><?php echo s((string) $unit['unit_code'] . ' · ' . $unit['name']); ?></option><?php endforeach; ?></select>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>
    <?php ob_start(); ?>
        <?php foreach ($bundles as $bundle): ?>
            <?php
            $bundleItems = hos_fetch_access_bundle_items($pdo, (int) ($bundle['id'] ?? 0));
            $activeItems = count(array_filter($bundleItems, static fn(array $item): bool => (string) ($item['status'] ?? '') === 'active'));
            $bundleStatus = (string) ($bundle['status'] ?? 'pending');
            $bundleStatusLabel = $bundleStatusOptions[$bundleStatus] ?? $bundleStatus;
            $bundleStatusColor = in_array($bundleStatus, ['active', 'revoked'], true) ? 'emerald' : (in_array($bundleStatus, ['failed', 'partial_failed', 'revocation_pending'], true) ? 'red' : 'amber');
            ?>
            <tr data-core-list-row data-core-list-row-key="<?php echo (int) $bundle['id']; ?>" class="transition-colors hover:bg-neutral/50 focus-within:bg-neutral/50">
                <td data-core-list-column="stay" class="px-3 py-3 text-primary"><?php echo s('#' . (int) $bundle['reservation_id'] . ' · ' . (string) ($bundle['guest_name'] ?: 'Sin huésped')); ?></td>
                <td data-core-list-column="unit" class="px-3 py-3 text-primary"><?php echo s((string) $bundle['property_name'] . ' · ' . (string) $bundle['unit_code']); ?></td>
                <td data-core-list-column="window" class="px-3 py-3 text-primary"><?php echo s((string) $bundle['valid_from'] . ' → ' . (string) $bundle['valid_until']); ?></td>
                <td data-core-list-column="code" class="px-3 py-3 text-primary"><span class="label-mono text-xs">••<?php echo s((string) ($bundle['code_last4'] ?: '----')); ?></span></td>
                <td data-core-list-column="locks" class="px-3 py-3 text-primary"><?php echo (int) $activeItems . ' / ' . count($bundleItems); ?></td>
                <td data-core-list-column="status" class="px-3 py-3"><?php echo ui_render_badge($bundleStatusLabel, $bundleStatusColor, 'soft', 'sm'); ?></td>
                <td data-core-list-column="actions" class="px-3 py-3"><div class="flex flex-wrap gap-2"><?php if ($canManageAccess && in_array($bundleStatus, ['failed', 'partial_failed'], true) && in_array((string) ($bundle['reservation_status'] ?? ''), ['confirmed', 'in_progress', 'checked_in'], true)): ?><form method="post" action="<?php echo s($baseRouteUrl . '&action=provision_access_bundle'); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=provision_access_bundle" hx-target="#main-content" class="inline"><input type="hidden" name="reservation_id" value="<?php echo (int) $bundle['reservation_id']; ?>"><button type="submit" class="rounded-md border border-indigo-500/30 px-2 py-1 text-xs text-indigo-700">Reintentar</button></form><?php endif; ?><?php if ((string) ($bundle['last_error'] ?? '') !== ''): ?><span class="max-w-xs text-[11px] text-red-700" title="<?php echo s((string) $bundle['last_error']); ?>">Revisar incidencia</span><?php endif; ?></div></td>
            </tr>
        <?php endforeach; ?>
    <?php $coreListRowsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $coreListDefinition = new ListDefinition(
        'hospitality-access-bundles',
        'Paquetes de acceso',
        [
            new ListColumn('stay', 'Estancia', static fn(array $row): string => ''),
            new ListColumn('unit', 'Habitación', static fn(array $row): string => ''),
            new ListColumn('window', 'Ventana', static fn(array $row): string => ''),
            new ListColumn('code', 'PIN', static fn(array $row): string => ''),
            new ListColumn('locks', 'Cerraduras', static fn(array $row): string => ''),
            new ListColumn('status', 'Estado', static fn(array $row): string => ''),
            new ListColumn('actions', 'Acciones', static fn(array $row): string => '', align: 'right'),
        ],
        filters: [
            new ListFilter('unit_id', 'Unidad', 'select'),
        ],
        search: ListSearch::server('bundle_q', 'Buscar huésped, habitación o estado', ['guest_name', 'unit_code', 'unit_name', 'status']),
        sort: new ListSort($bundleSortOptions, 'updated_desc', 'bundle_sort'),
        pagination: ListPagination::paged([10, 25, 50], 10, 'bundle_page', 'bundle_per_page'),
        navigation: new ListNavigation($baseRouteUrl . '&access_tab=resumen', $baseAdminUrl . '&access_tab=resumen'),
        surface: new ListSurface('hospitality-access-bundles', 'hospitality_ops:accesos:bundles:v1', contractVersion: 'v2')
    );
    $coreListState = new ListState(search: $bundleSearch, filters: [
        'unit_id' => $unitFilter > 0 ? (string) $unitFilter : '',
    ], sort: $bundleSort, page: $bundlePage, perPage: $bundlePerPage);
    $coreListResult = new ListResult($bundles, $bundleList['total'], 'No hay paquetes de acceso que coincidan con la vista actual.');
    $coreListTableClass = 'min-w-[1180px] w-full text-left border-collapse text-sm';
    include __DIR__ . '/../../../views/partials/core_list_complete.php';
    ?>
    <?php endif; ?>

    <?php if ($accessTab === 'cerraduras'): ?>
    <?php ob_start(); ?>
        <?php if ($canManageAccess): ?>
        <a href="<?php echo s($baseAdminUrl . '&open_create=device'); ?>" hx-get="<?php echo s($baseRouteUrl . '&open_create=device'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=device'); ?>" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Nuevo dispositivo</a>
        <a href="<?php echo s($baseAdminUrl . '&open_create=credential'); ?>" hx-get="<?php echo s($baseRouteUrl . '&open_create=credential'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=credential'); ?>" class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Nueva credencial</a>
        <?php endif; ?>
        <select name="unit_id" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?>"><option value="">Todas las unidades</option><?php foreach ($units as $unit): ?><option value="<?php echo (int) $unit['id']; ?>" <?php echo $unitFilter === (int) $unit['id'] ? 'selected' : ''; ?>><?php echo s((string) $unit['unit_code'] . ' · ' . $unit['name']); ?></option><?php endforeach; ?></select>
        <select name="provider_key" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?>"><option value="">Todos los proveedores</option><?php foreach ($providerOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $providerFilter === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>
    <?php ob_start(); ?>
        <?php foreach ($devices as $device): ?>
            <tr data-core-list-row data-core-list-row-key="<?php echo (int) $device['id']; ?>" class="transition-colors hover:bg-neutral/50 focus-within:bg-neutral/50">
                <td data-core-list-column="unit" class="px-3 py-3 text-primary"><?php echo s((string) $device['property_name'] . ' · ' . $device['unit_code']); ?></td>
                <td data-core-list-column="label" class="px-3 py-3 text-primary"><?php echo s((string) $device['device_label']); ?></td>
                <td data-core-list-column="role" class="px-3 py-3 text-primary"><?php echo s(hos_access_device_role_options()[(string) $device['device_role']] ?? (string) $device['device_role']); ?></td>
                <td data-core-list-column="provider" class="px-3 py-3 text-primary"><?php echo s($providerOptions[(string) $device['provider_key']] ?? (string) $device['provider_key']); ?></td>
                <td data-core-list-column="external" class="px-3 py-3 text-primary"><?php echo s((string) ($device['external_device_id'] ?: '—')); ?></td>
                <td data-core-list-column="status" class="px-3 py-3 text-primary"><?php echo (int) $device['is_active'] === 1 ? 'Activo' : 'Inactivo'; ?></td>
                <td data-core-list-column="actions" class="px-3 py-3"><?php if ($canManageAccess): ?>
                    <div class="flex flex-wrap justify-end gap-2">
                        <a href="<?php echo s($baseAdminUrl . '&open_edit_device=' . (int) $device['id']); ?>" hx-get="<?php echo s($baseRouteUrl . '&open_edit_device=' . (int) $device['id']); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_edit_device=' . (int) $device['id']); ?>" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Editar</a>
                        <?php if ((string) $device['provider_key'] === 'ttlock'): ?>
                            <form method="post" action="<?php echo s($baseRouteUrl . '&action=sync_ttlock_device'); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=sync_ttlock_device" hx-target="#main-content" class="inline"><input type="hidden" name="id" value="<?php echo (int) $device['id']; ?>"><input type="hidden" name="access_tab" value="cerraduras"><button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Sync TTLock</button></form>
                            <form method="post" action="<?php echo s($baseRouteUrl . '&action=reconcile_ttlock_device'); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=reconcile_ttlock_device" hx-target="#main-content" class="inline"><input type="hidden" name="id" value="<?php echo (int) $device['id']; ?>"><input type="hidden" name="access_tab" value="cerraduras"><button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Conciliar</button></form>
                        <?php endif; ?>
                        <form method="post" action="<?php echo s($baseRouteUrl . '&action=delete_access_device'); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=delete_access_device" hx-target="#main-content" hx-confirm="¿Eliminar esta cerradura de la configuración local?" class="inline"><input type="hidden" name="id" value="<?php echo (int) $device['id']; ?>"><input type="hidden" name="access_tab" value="cerraduras"><button type="submit" class="<?php echo s(ui_button_classes('danger', 'sm')); ?>">Eliminar</button></form>
                    </div>
                <?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
    <?php $coreListRowsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $coreListDefinition = new ListDefinition(
        'hospitality-access-devices',
        'Dispositivos',
        [
            new ListColumn('unit', 'Unidad de referencia', static fn(array $row): string => ''),
            new ListColumn('label', 'Etiqueta', static fn(array $row): string => ''),
            new ListColumn('role', 'Tramo', static fn(array $row): string => ''),
            new ListColumn('provider', 'Proveedor', static fn(array $row): string => ''),
            new ListColumn('external', 'Externo', static fn(array $row): string => ''),
            new ListColumn('status', 'Estado', static fn(array $row): string => ''),
            new ListColumn('actions', 'Acciones', static fn(array $row): string => '', align: 'right'),
        ],
        filters: [
            new ListFilter('unit_id', 'Unidad', 'select'),
            new ListFilter('provider_key', 'Proveedor', 'select', $providerOptions),
        ],
        search: ListSearch::server('device_q', 'Buscar cerradura, habitación o proveedor', ['property_name', 'unit_code', 'unit_name', 'device_label', 'provider_key', 'external_device_id']),
        sort: new ListSort($deviceSortOptions, 'unit_asc', 'device_sort'),
        pagination: ListPagination::paged([10, 25, 50], 10, 'device_page', 'device_per_page'),
        navigation: new ListNavigation($baseRouteUrl . '&access_tab=cerraduras', $baseAdminUrl . '&access_tab=cerraduras'),
        surface: new ListSurface('hospitality-access-devices', 'hospitality_ops:accesos:devices:v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(search: $deviceSearch, filters: [
        'unit_id' => $unitFilter > 0 ? (string) $unitFilter : '',
        'provider_key' => $providerFilter,
    ], sort: $deviceSort, page: $devicePage, perPage: $devicePerPage);
    $coreListResult = new ListResult($devices, $deviceList['total'], 'No hay cerraduras que coincidan con la vista actual.');
    $coreListTableClass = 'min-w-[1120px] w-full text-left border-collapse text-sm';
    include __DIR__ . '/../../../views/partials/core_list_complete.php';
    ?>
    <?php endif; ?>

    <?php if ($accessTab === 'resumen'): ?>
    <?php ob_start(); ?>
        <select name="unit_id" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?>"><option value="">Todas las unidades</option><?php foreach ($units as $unit): ?><option value="<?php echo (int) $unit['id']; ?>" <?php echo $unitFilter === (int) $unit['id'] ? 'selected' : ''; ?>><?php echo s((string) $unit['unit_code'] . ' · ' . $unit['name']); ?></option><?php endforeach; ?></select>
        <select name="status" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?>"><option value="">Todos los estados</option><?php foreach ($credentialStatusOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $statusFilter === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>
    <?php ob_start(); ?>
        <?php foreach ($credentials as $credential): ?>
            <tr data-core-list-row data-core-list-row-key="<?php echo (int) $credential['id']; ?>" class="transition-colors hover:bg-neutral/50 focus-within:bg-neutral/50">
                <td data-core-list-column="unit" class="px-3 py-3 text-primary"><?php echo s((string) $credential['property_name'] . ' · ' . $credential['unit_code']); ?></td>
                <td data-core-list-column="stay" class="px-3 py-3 text-primary"><?php echo s((string) ($credential['guest_name'] ?: '—')); ?></td>
                <td data-core-list-column="label" class="px-3 py-3 text-primary"><?php echo s((string) ($credential['credential_label'] ?: '—')); ?></td>
                <td data-core-list-column="type" class="px-3 py-3 text-primary"><?php echo s($credentialTypeOptions[(string) $credential['access_type']] ?? (string) $credential['access_type']); ?></td>
                <td data-core-list-column="validity" class="px-3 py-3 text-primary"><?php echo s((string) (($credential['valid_from'] ?: '—') . ' / ' . ($credential['valid_until'] ?: '—'))); ?></td>
                <td data-core-list-column="status" class="px-3 py-3 text-primary"><?php echo s($credentialStatusOptions[(string) $credential['status']] ?? (string) $credential['status']); ?></td>
                <td data-core-list-column="actions" class="px-3 py-3"><?php if ($canManageAccess): ?>
                    <div class="flex flex-wrap gap-2">
                        <?php if (in_array((string) $credential['status'], ['pending', 'generated', 'sent', 'active'], true)): ?>
                            <form method="post" action="<?php echo s($baseRouteUrl . '&action=revoke_access_credential'); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=revoke_access_credential" hx-target="#main-content" hx-confirm="¿Revocar credencial?" class="inline"><input type="hidden" name="id" value="<?php echo (int) $credential['id']; ?>"><input type="hidden" name="status" value="revoked"><button type="submit" class="<?php echo s(ui_button_classes('danger', 'sm')); ?>">Revocar</button></form>
                            <form method="post" action="<?php echo s($baseRouteUrl . '&action=revoke_access_credential'); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=revoke_access_credential" hx-target="#main-content" hx-confirm="¿Marcar como expirada?" class="inline"><input type="hidden" name="id" value="<?php echo (int) $credential['id']; ?>"><input type="hidden" name="status" value="expired"><button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Expirar</button></form>
                        <?php endif; ?>
                        <?php if ((string) ($credential['provider_key'] ?? '') === 'ttlock'): ?>
                            <form method="post" action="<?php echo s($baseRouteUrl . '&action=repair_ttlock_credential'); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=repair_ttlock_credential" hx-target="#main-content" class="inline"><input type="hidden" name="id" value="<?php echo (int) $credential['id']; ?>"><button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>"><?php echo trim((string) ($credential['external_credential_id'] ?? '')) === '' ? 'Vincular' : 'Reparar'; ?></button></form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
    <?php $coreListRowsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $coreListDefinition = new ListDefinition(
        'hospitality-access-credentials',
        'Credenciales',
        [
            new ListColumn('unit', 'Unidad', static fn(array $row): string => ''),
            new ListColumn('stay', 'Estancia', static fn(array $row): string => ''),
            new ListColumn('label', 'Etiqueta', static fn(array $row): string => ''),
            new ListColumn('type', 'Tipo', static fn(array $row): string => ''),
            new ListColumn('validity', 'Validez', static fn(array $row): string => ''),
            new ListColumn('status', 'Estado', static fn(array $row): string => ''),
            new ListColumn('actions', 'Acciones', static fn(array $row): string => '', align: 'right'),
        ],
        filters: [
            new ListFilter('unit_id', 'Unidad', 'select'),
            new ListFilter('status', 'Estado', 'select', $credentialStatusOptions),
        ],
        search: ListSearch::server('credential_q', 'Buscar huésped, habitación o credencial', ['property_name', 'unit_code', 'unit_name', 'guest_name', 'credential_label', 'access_type', 'status']),
        sort: new ListSort($credentialSortOptions, 'validity_desc', 'credential_sort'),
        pagination: ListPagination::paged([10, 25, 50], 10, 'credential_page', 'credential_per_page'),
        navigation: new ListNavigation($baseRouteUrl . '&access_tab=resumen', $baseAdminUrl . '&access_tab=resumen'),
        surface: new ListSurface('hospitality-access-credentials', 'hospitality_ops:accesos:credentials:v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(search: $credentialSearch, filters: [
        'unit_id' => $unitFilter > 0 ? (string) $unitFilter : '',
        'status' => $statusFilter,
    ], sort: $credentialSort, page: $credentialPage, perPage: $credentialPerPage);
    $coreListResult = new ListResult($credentials, $credentialList['total'], 'No hay credenciales que coincidan con la vista actual.');
    $coreListTableClass = 'min-w-[1180px] w-full text-left border-collapse text-sm';
    include __DIR__ . '/../../../views/partials/core_list_complete.php';
    ?>
    <?php endif; ?>

    <?php if ($accessTab === 'configuracion'): ?>
    <?php ob_start(); ?>
        <?php foreach ($logs as $log): ?>
            <tr data-core-list-row data-core-list-row-key="<?php echo (int) ($log['id'] ?? 0); ?>" class="transition-colors hover:bg-neutral/50 focus-within:bg-neutral/50">
                <td data-core-list-column="date" class="px-3 py-3 text-primary"><?php echo s((string) $log['created_at']); ?></td>
                <td data-core-list-column="type" class="px-3 py-3 text-primary"><?php echo s((string) $log['log_type']); ?></td>
                <td data-core-list-column="unit" class="px-3 py-3 text-primary"><?php echo s((string) ($log['unit_code'] ?: '—')); ?></td>
                <td data-core-list-column="stay" class="px-3 py-3 text-primary"><?php echo s((string) ($log['guest_name'] ?: '—')); ?></td>
                <td data-core-list-column="message" class="px-3 py-3 text-primary"><?php echo s((string) ($log['message'] ?: '—')); ?></td>
            </tr>
        <?php endforeach; ?>
    <?php $coreListRowsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $coreListDefinition = new ListDefinition(
        'hospitality-access-logs',
        'Bitácora técnica reciente',
        [
            new ListColumn('date', 'Fecha', static fn(array $row): string => ''),
            new ListColumn('type', 'Tipo', static fn(array $row): string => ''),
            new ListColumn('unit', 'Unidad', static fn(array $row): string => ''),
            new ListColumn('stay', 'Estancia', static fn(array $row): string => ''),
            new ListColumn('message', 'Mensaje', static fn(array $row): string => ''),
        ],
        search: ListSearch::disabled('La bitácora muestra los últimos eventos operativos.'),
        sort: ListSort::disabled('La bitácora conserva el orden descendente del servicio.'),
        pagination: ListPagination::disabled('La bitácora muestra una ventana reciente.'),
        navigation: new ListNavigation($baseRouteUrl . '&access_tab=configuracion', $baseAdminUrl . '&access_tab=configuracion'),
        surface: new ListSurface('hospitality-access-logs', 'hospitality_ops:accesos:logs:v2', contractVersion: 'v2')
    );
    $coreListState = new ListState();
    $coreListResult = new ListResult($logs, count($logs), 'Sin eventos técnicos todavía.');
    $coreListTableClass = 'min-w-[980px] w-full text-left border-collapse text-sm';
    $coreListFilterControlsHtml = '';
    include __DIR__ . '/../../../views/partials/core_list_complete.php';
    ?>
    <?php endif; ?>
</div>
<?php if ($openTtlockSettings && !$actionOk): ?>
<div id="hospitality-ttlock-settings-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="hospitality-ttlock-settings-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <p class="label-mono text-[9px] text-secondary">Hospedaje · Accesos</p>
                    <h3 id="hospitality-ttlock-settings-title" class="text-xl font-display font-bold text-primary">Gestionar API TTLock</h3>
                    <p class="mt-1 text-sm text-secondary">Guarda las credenciales una vez. La contraseña se transforma al formato que exige TTLock y nunca se vuelve a mostrar.</p>
                </div>
                <a href="<?php echo s($baseAdminUrl . '&access_tab=configuracion'); ?>" data-core-pines-modal-close="1" hx-get="<?php echo s($baseRouteUrl . '&access_tab=configuracion'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&access_tab=configuracion'); ?>" class="core-pines-modal__close" aria-label="Cerrar">×</a>
            </header>
                            <form method="post" action="<?php echo s($baseRouteUrl . '&action=save_ttlock_settings&open_ttlock_settings=1'); ?>" hx-post="router.php?view=hospitality_ops_accesos&action=save_ttlock_settings&open_ttlock_settings=1" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&access_tab=configuracion'); ?>" class="core-pines-modal__form">
                <input type="hidden" name="access_tab" value="configuracion">
                <input type="hidden" name="open_ttlock_settings" value="1">
                <div class="core-pines-modal__body grid gap-4 md:grid-cols-2">
                    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">CLIENT ID</span><input type="text" name="ttlock_client_id" placeholder="Client ID de la plataforma" value="<?php echo s((string) $ttlockSettings['client_id']); ?>" autocomplete="username" class="<?php echo s(ui_field_classes('text')); ?>"></label>
                    <label class="grid gap-1 text-xs text-primary"><span class="flex items-center justify-between gap-2"><span class="label-mono text-[9px] text-secondary">CLIENT SECRET</span><span class="text-[10px] <?php echo $ttlockClientSecretSaved ? 'text-emerald-700' : 'text-amber-700'; ?>"><?php echo $ttlockClientSecretSaved ? 'Guardado' : 'Pendiente'; ?></span></span><input type="password" name="ttlock_client_secret" placeholder="<?php echo $ttlockClientSecretSaved ? 'Guardado · escribe solo para cambiarlo' : 'Client secret de la plataforma'; ?>" value="" autocomplete="new-password" class="<?php echo s(ui_field_classes('text')); ?>"><span class="text-[11px] text-secondary">Por seguridad no se vuelve a mostrar.</span></label>
                    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">USUARIO TTLOCK</span><input type="text" name="ttlock_username" placeholder="Usuario de la cuenta TTLock" value="<?php echo s((string) $ttlockSettings['username']); ?>" autocomplete="username" class="<?php echo s(ui_field_classes('text')); ?>"></label>
                    <label class="grid gap-1 text-xs text-primary"><span class="flex items-center justify-between gap-2"><span class="label-mono text-[9px] text-secondary">CONTRASEÑA TTLOCK</span><span class="text-[10px] <?php echo $ttlockPasswordSaved ? 'text-emerald-700' : 'text-amber-700'; ?>"><?php echo $ttlockPasswordSaved ? 'Guardada' : 'Pendiente'; ?></span></span><input type="password" name="ttlock_password" placeholder="<?php echo $ttlockPasswordSaved ? 'Guardada · escribe solo para cambiarla' : 'Contraseña de la cuenta TTLock'; ?>" value="" autocomplete="new-password" class="<?php echo s(ui_field_classes('text')); ?>"><span class="text-[11px] text-secondary">El sistema calcula el MD5; por seguridad no se vuelve a mostrar.</span></label>
                </div>
                <div class="core-pines-modal__footer"><a href="<?php echo s($baseAdminUrl . '&access_tab=configuracion'); ?>" data-core-pines-modal-close="1" hx-get="<?php echo s($baseRouteUrl . '&access_tab=configuracion'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&access_tab=configuracion'); ?>" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Cancelar</a><button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Guardar configuración</button></div>
            </form>
        </section>
    </div>
</div>
<?php endif; ?>
<?php if ($openCreate === 'device' || $editDevice || $openCreate === 'credential' || $openTtlockSettings): ?>
<script>
(function(){
    var device = document.getElementById('hospitality-access-device-modal');
    var credential = document.getElementById('hospitality-access-credential-modal');
    var settings = document.getElementById('hospitality-ttlock-settings-modal');
    if (!window.CorePines || (!device && !credential && !settings)) return;
    window.CorePines.mountModals(document);
    if (device) window.CorePines.openModal(device, {initialFocus: '[name="device_label"]'});
    if (credential) window.CorePines.openModal(credential, {initialFocus: '[name="reservation_id"]'});
    if (settings) window.CorePines.openModal(settings, {initialFocus: '[name="ttlock_client_id"]'});
}());
</script>
<?php endif; ?>
