<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/licenses_inventory.php';

$actionOk = null;
$actionError = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = (bool) ($module_action_result['ok'] ?? false);
    $actionError = $module_action_result['error'] ?? null;
}

$selectedClientId = (int) ($_GET['client_id'] ?? 0);
if (isset($module_action_result['selected_client_id'])) {
    $selectedClientId = (int) $module_action_result['selected_client_id'];
}
$licenciasTab = strtolower(trim((string) ($_POST['tab'] ?? $_GET['tab'] ?? 'proveedores')));
if (!in_array($licenciasTab, ['proveedores', 'catalogo', 'ventas'], true)) {
    $licenciasTab = 'proveedores';
}

$today = (new DateTimeImmutable('today'))->format('Y-m-d');
$in30 = (new DateTimeImmutable('today +30 day'))->format('Y-m-d');

$clients = [];
$providers = [];
$catalog = [];
$clientLicenses = [];

try {
    it_licenses_ensure_schema($pdo);

    $cStmt = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 1200');
    $clients = $cStmt ? ($cStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    $pStmt = $pdo->query('
        SELECT id, provider_name, website_url, payment_url, cost_notes
        FROM mod_it_license_providers
        WHERE is_active = 1
        ORDER BY provider_name ASC
        LIMIT 400
    ');
    $providers = $pStmt ? ($pStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    $catStmt = $pdo->query('
        SELECT c.id, c.provider_id, p.provider_name, p.website_url AS provider_website_url, c.software_name, c.license_type, c.billing_model, c.term_months, c.cost_price, c.sale_price, c.payment_url, c.notes
        FROM mod_it_license_catalog c
        INNER JOIN mod_it_license_providers p ON p.id = c.provider_id
        WHERE c.is_active = 1
        ORDER BY c.software_name ASC, c.id DESC
        LIMIT 800
    ');
    $catalog = $catStmt ? ($catStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    $sqlLic = '
        SELECT
            cl.id,
            cl.client_id,
            c.name AS client_name,
            cl.catalog_id,
            cat.software_name,
            cat.license_type,
            cat.billing_model,
            p.provider_name,
            cl.quantity,
            cl.sale_unit_price,
            cl.total_sale_amount,
            cl.starts_at,
            cl.expires_at,
            cl.status,
            cl.purchase_date
        FROM mod_it_client_licenses cl
        INNER JOIN clients c ON c.id = cl.client_id
        INNER JOIN mod_it_license_catalog cat ON cat.id = cl.catalog_id
        INNER JOIN mod_it_license_providers p ON p.id = cat.provider_id
        WHERE cl.status = "activa"
    ';

    if ($selectedClientId > 0) {
        $sqlLic .= ' AND cl.client_id = :client_id ';
    }

    $sqlLic .= ' ORDER BY cl.expires_at IS NULL DESC, cl.expires_at ASC, cl.id DESC LIMIT 800';
    $licStmt = $pdo->prepare($sqlLic);
    if ($selectedClientId > 0) {
        $licStmt->execute([':client_id' => $selectedClientId]);
    } else {
        $licStmt->execute();
    }
    $clientLicenses = $licStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $actionError = 'No se pudo cargar IT Licencias.';
    error_log('Error it licencias: ' . $e->getMessage());
}

$kpi = [
    'active' => 0,
    'expiring_30d' => 0,
    'lifetime' => 0,
    'monthly_sales' => 0.0,
];
foreach ($clientLicenses as $row) {
    $kpi['active']++;
    $exp = trim((string) ($row['expires_at'] ?? ''));
    $billingModel = strtolower(trim((string) ($row['billing_model'] ?? '')));
    if ($billingModel === 'lifetime' || $exp === '') {
        $kpi['lifetime']++;
    } elseif ($exp >= $today && $exp <= $in30) {
        $kpi['expiring_30d']++;
    }
    $kpi['monthly_sales'] += (float) ($row['total_sale_amount'] ?? 0);
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'IT Licencias';
    $moduleHeroDescription = 'Gestión operativa de IT Licencias.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<section class="space-y-4" x-data="{ licTab: '<?php echo s($licenciasTab); ?>' }">
    <header>
        <p class="label-mono text-[10px] text-secondary">Area TI</p>
        <p class="text-sm text-secondary mt-1">Inventario de software/licencias por proveedor + venta rápida por cliente con cantidad, vencimiento o lifetime.</p>
    </header>

    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Operación ejecutada correctamente.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
        <article class="bg-surface border border-secondary/10 rounded-lg p-4">
            <p class="label-mono text-[10px] text-secondary">Licencias activas</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo (int) $kpi['active']; ?></p>
        </article>
        <article class="bg-surface border border-secondary/10 rounded-lg p-4">
            <p class="label-mono text-[10px] text-secondary">Vencen en 30 días</p>
            <p class="text-3xl font-display font-bold text-amber-700"><?php echo (int) $kpi['expiring_30d']; ?></p>
        </article>
        <article class="bg-surface border border-secondary/10 rounded-lg p-4">
            <p class="label-mono text-[10px] text-secondary">Licencias lifetime</p>
            <p class="text-3xl font-display font-bold text-emerald-700"><?php echo (int) $kpi['lifetime']; ?></p>
        </article>
        <article class="bg-surface border border-secondary/10 rounded-lg p-4">
            <p class="label-mono text-[10px] text-secondary">Venta total cargada (€)</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo number_format((float) $kpi['monthly_sales'], 2, ',', '.'); ?></p>
        </article>
    </div>

    <div class="flex flex-wrap gap-6 border-b border-secondary/10 overflow-x-auto">
        <button type="button" @click="licTab = 'proveedores'" role="tab" :aria-selected="licTab === 'proveedores'" class="<?php echo ui_selectable_classes('tab'); ?> pb-2 font-display font-bold uppercase tracking-tight transition-all whitespace-nowrap">Proveedores <span class="label-mono text-[9px] text-secondary">(<?php echo count($providers); ?>)</span></button>
        <button type="button" @click="licTab = 'catalogo'" role="tab" :aria-selected="licTab === 'catalogo'" class="<?php echo ui_selectable_classes('tab'); ?> pb-2 font-display font-bold uppercase tracking-tight transition-all whitespace-nowrap">Catálogo <span class="label-mono text-[9px] text-secondary">(<?php echo count($catalog); ?>)</span></button>
        <button type="button" @click="licTab = 'ventas'" role="tab" :aria-selected="licTab === 'ventas'" class="<?php echo ui_selectable_classes('tab'); ?> pb-2 font-display font-bold uppercase tracking-tight transition-all whitespace-nowrap">Ventas a cliente <span class="label-mono text-[9px] text-secondary">(<?php echo count($clientLicenses); ?>)</span></button>
    </div>

    <section x-show="licTab === 'proveedores'" class="space-y-4">
        <section class="bg-surface border border-secondary/10 rounded-lg p-5 space-y-4">
            <details class="bg-neutral/20 border border-secondary/10 rounded-lg p-3">
                <summary class="list-none inline-flex w-full justify-center px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight cursor-pointer">Nuevo proveedor</summary>
                <form hx-post="router.php?view=it_licencias&action=create_license_provider" hx-target="#main-content" hx-swap="innerHTML" class="mt-4 grid grid-cols-1 gap-3">
<input type="hidden" name="tab" :value="licTab">
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Proveedor</span><input type="text" name="provider_name" required class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Web proveedor</span><input type="url" name="website_url" placeholder="https://..." class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Link pago proveedor</span><input type="url" name="payment_url" placeholder="https://..." class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Notas de costo / condiciones</span><textarea name="cost_notes" rows="2" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden resize-none"></textarea></label>
                    <div class="flex justify-end"><button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar proveedor</button></div>
                </form>
            </details>
        </section>
        <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden">
        <div class="px-5 py-3 border-b border-secondary/10">
            <p class="font-display font-bold text-primary uppercase tracking-tight">Proveedores de licencias</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[980px]">
                <thead>
                    <tr class="bg-neutral/30 border-b border-secondary/10">
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Proveedor</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Web</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Pago</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Notas costo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if ($providers === []): ?>
                        <tr><td colspan="4" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin proveedores.</td></tr>
                    <?php else: ?>
                        <?php foreach ($providers as $p): ?>
                            <tr>
                                <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($p['provider_name'] ?? '')); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php if (!empty($p['website_url'])): ?><a href="<?php echo s((string) $p['website_url']); ?>" target="_blank" rel="noopener noreferrer" class="hover:underline">Abrir</a><?php else: ?>-<?php endif; ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php if (!empty($p['payment_url'])): ?><a href="<?php echo s((string) $p['payment_url']); ?>" target="_blank" rel="noopener noreferrer" class="hover:underline">Abrir</a><?php else: ?>-<?php endif; ?></td>
                                <td class="px-4 py-3 text-xs text-secondary"><?php echo s((string) ($p['cost_notes'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    </section>

    <section x-show="licTab === 'catalogo'" class="space-y-4">
        <section class="bg-surface border border-secondary/10 rounded-lg p-5 space-y-4">
            <details class="bg-neutral/20 border border-secondary/10 rounded-lg p-3">
                <summary class="list-none inline-flex w-full justify-center px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight cursor-pointer">Nueva licencia en inventario</summary>
                <form hx-post="router.php?view=it_licencias&action=create_license_catalog" hx-target="#main-content" hx-swap="innerHTML" class="mt-4 grid grid-cols-1 gap-3">
<input type="hidden" name="tab" :value="licTab">
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Proveedor</span><select name="provider_id" required class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"><option value="">Seleccionar proveedor</option><?php foreach ($providers as $p): ?><option value="<?php echo (int) ($p['id'] ?? 0); ?>"><?php echo s((string) ($p['provider_name'] ?? 'Proveedor')); ?></option><?php endforeach; ?></select></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Software / licencia</span><input type="text" name="software_name" required placeholder="Microsoft 365 Business Standard" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Tipo</span><input type="text" name="license_type" placeholder="suscripción" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Modelo</span><select name="billing_model" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"><option value="vencimiento">Vencimiento</option><option value="compra">Compra</option><option value="lifetime">Lifetime</option></select></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Duración (meses)</span><input type="number" name="term_months" min="1" placeholder="12" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Precio costo (€)</span><input type="text" name="cost_price" placeholder="20.00" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Precio venta (€)</span><input type="text" name="sale_price" placeholder="35.00" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Link pago / compra rápida</span><input type="url" name="payment_url" placeholder="https://..." class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Notas</span><textarea name="notes" rows="2" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden resize-none"></textarea></label>
                    <div class="flex justify-end"><button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar inventario</button></div>
                </form>
            </details>
        </section>
        <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden">
        <div class="px-5 py-3 border-b border-secondary/10">
            <p class="font-display font-bold text-primary uppercase tracking-tight">Inventario de software/licencias</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1150px]">
                <thead>
                    <tr class="bg-neutral/30 border-b border-secondary/10">
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Software</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Proveedor</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Modelo</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Duración</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Costo (€)</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Venta (€)</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Pago</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if ($catalog === []): ?>
                        <tr><td colspan="7" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin licencias en inventario.</td></tr>
                    <?php else: ?>
                        <?php foreach ($catalog as $row): ?>
                            <tr>
                                <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['software_name'] ?? '')); ?><p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($row['license_type'] ?? '')); ?></p></td>
                                <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['provider_name'] ?? '')); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($row['billing_model'] ?? '')); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo (int) ($row['term_months'] ?? 0) > 0 ? ((int) $row['term_months'] . ' meses') : '-'; ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary">€<?php echo number_format((float) ($row['cost_price'] ?? 0), 2, ',', '.'); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary">€<?php echo number_format((float) ($row['sale_price'] ?? 0), 2, ',', '.'); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php if (!empty($row['payment_url'])): ?><a href="<?php echo s((string) $row['payment_url']); ?>" target="_blank" rel="noopener noreferrer" class="hover:underline">Abrir</a><?php else: ?>-<?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    </section>

    <section x-show="licTab === 'ventas'" class="space-y-4">
        <section class="bg-surface border border-secondary/10 rounded-lg p-5 space-y-4">
            <p class="label-mono text-[10px] text-secondary">Este filtro solo afecta a las licencias vendidas a cliente.</p>
            <form hx-get="router.php?view=it_licencias" hx-target="#main-content" hx-swap="innerHTML" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="tab" :value="licTab">
                <input type="hidden" name="view" value="it_licencias">
                <label>
                    <span class="label-mono text-[10px] text-secondary block mb-1">Filtrar activas por cliente</span>
                    <select name="client_id" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden min-w-[280px]">
                        <option value="0">Todos</option>
                        <?php foreach ($clients as $client): ?>
                            <?php $cid = (int) ($client['id'] ?? 0); ?>
                            <option value="<?php echo $cid; ?>" <?php echo $selectedClientId === $cid ? 'selected' : ''; ?>><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary hover:border-tertiary/30 transition-all">Aplicar</button>
            </form>
            <details class="bg-neutral/20 border border-secondary/10 rounded-lg p-3">
                <summary class="list-none inline-flex w-full justify-center px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight cursor-pointer">Vender licencia a cliente</summary>
                <form hx-post="router.php?view=it_licencias&action=sell_license_to_client" hx-target="#main-content" hx-swap="innerHTML" class="mt-4 grid grid-cols-1 gap-3">
<input type="hidden" name="tab" :value="licTab">
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Cliente</span><select name="client_id" required class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"><option value="">Seleccionar cliente</option><?php foreach ($clients as $client): ?><?php $cid = (int) ($client['id'] ?? 0); ?><option value="<?php echo $cid; ?>" <?php echo $selectedClientId === $cid ? 'selected' : ''; ?>><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option><?php endforeach; ?></select></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Licencia inventario</span><select name="catalog_id" required class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"><option value="">Seleccionar licencia</option><?php foreach ($catalog as $row): ?><option value="<?php echo (int) ($row['id'] ?? 0); ?>"><?php echo s((string) ($row['software_name'] ?? 'Software')); ?> · <?php echo s((string) ($row['provider_name'] ?? 'Proveedor')); ?></option><?php endforeach; ?></select></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Cantidad</span><input type="number" name="quantity" min="1" value="1" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Fecha compra</span><input type="text" name="purchase_date" data-core-datepicker data-core-datepicker-placeholder="Fecha compra" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Inicio</span><input type="text" name="starts_at" data-core-datepicker data-core-datepicker-placeholder="Inicio" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Vencimiento (si aplica)</span><input type="text" name="expires_at" data-core-datepicker data-core-datepicker-placeholder="Vencimiento" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Precio venta unitario (€)</span><input type="text" name="sale_unit_price" placeholder="(opcional: toma inventario)" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Estado</span><select name="status" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"><option value="activa">Activa</option><option value="vencida">Vencida</option><option value="cancelada">Cancelada</option></select></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Notas</span><textarea name="notes" rows="2" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden resize-none"></textarea></label>
                    <div class="flex justify-end"><button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar venta</button></div>
                </form>
            </details>
        </section>
        <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden">
        <div class="px-5 py-3 border-b border-secondary/10">
            <p class="font-display font-bold text-primary uppercase tracking-tight">Licencias activas en clientes</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1200px]">
                <thead>
                    <tr class="bg-neutral/30 border-b border-secondary/10">
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Cliente</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Software</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Proveedor</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Cantidad</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Compra</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Vencimiento</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Modelo</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Venta total (€)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if ($clientLicenses === []): ?>
                        <tr><td colspan="8" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin licencias activas.</td></tr>
                    <?php else: ?>
                        <?php foreach ($clientLicenses as $row): ?>
                            <?php
                            $exp = trim((string) ($row['expires_at'] ?? ''));
                            $isExpSoon = ($exp !== '' && $exp >= $today && $exp <= $in30);
                            $isExpired = ($exp !== '' && $exp < $today);
                            ?>
                            <tr>
                                <td class="px-4 py-3 text-sm text-primary"><button hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) ($row['client_id'] ?? 0); ?>" hx-target="#main-content" class="hover:underline text-left"><?php echo s((string) ($row['client_name'] ?? '')); ?></button></td>
                                <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['software_name'] ?? '')); ?></td>
                                <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['provider_name'] ?? '')); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo (int) ($row['quantity'] ?? 1); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($row['purchase_date'] ?? '-')); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] <?php echo $isExpired ? 'text-red-700' : ($isExpSoon ? 'text-amber-700' : 'text-secondary'); ?>"><?php echo $exp !== '' ? s($exp) : 'lifetime'; ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($row['billing_model'] ?? '')); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary">€<?php echo number_format((float) ($row['total_sale_amount'] ?? 0), 2, ',', '.'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    </section>
</section>

