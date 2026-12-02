<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/inventory_ops.php';

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = (bool) ($module_action_result['ok'] ?? false);
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$selectedClientId = (int) ($_GET['client_id'] ?? 0);
if (isset($module_action_result['selected_client_id'])) {
    $selectedClientId = (int) $module_action_result['selected_client_id'];
}
$selectedCategory = strtolower(trim((string) ($_GET['category'] ?? '')));
if (!array_key_exists($selectedCategory, it_inventory_software_category_catalog())) {
    $selectedCategory = '';
}

$clients = [];
$assets = [];
$licenseCatalog = [];
$assignableUsers = [];
$softwareList = [];

try {
    it_inventory_ensure_schema($pdo);

    $clients = ($pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 1200'))->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $assets = ($pdo->query('SELECT a.id, a.client_id, a.asset_name, c.name AS client_name FROM mod_it_assets a INNER JOIN clients c ON c.id = a.client_id ORDER BY c.name ASC, a.asset_name ASC LIMIT 2000'))->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $licenseStmt = $pdo->query("SELECT id, software_name FROM mod_it_license_catalog WHERE is_active = 1 ORDER BY software_name ASC LIMIT 500");
    $licenseCatalog = $licenseStmt ? ($licenseStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    $assignableUsers = it_inventory_fetch_assignable_users($pdo);

    $where = [];
    $params = [];
    if ($selectedClientId > 0) {
        $where[] = 'sw.client_id = :client_id';
        $params[':client_id'] = $selectedClientId;
    }
    if ($selectedCategory !== '') {
        $where[] = 'sw.category = :category';
        $params[':category'] = $selectedCategory;
    }
    $whereSql = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare("
        SELECT sw.*, c.name AS client_name, a.asset_name, u.name AS assigned_user_name
        FROM mod_it_client_software sw
        INNER JOIN clients c ON c.id = sw.client_id
        LEFT JOIN mod_it_assets a ON a.id = sw.asset_id
        LEFT JOIN users u ON u.id = sw.assigned_user_id
        {$whereSql}
        ORDER BY sw.id DESC
        LIMIT 500
    ");
    $stmt->execute($params);
    $softwareList = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $actionError = $actionError ?: 'No se pudo cargar IT Software.';
    error_log('Error it software: ' . $e->getMessage());
}

$categoryCatalog = it_inventory_software_category_catalog();
$installTypeCatalog = it_inventory_software_install_type_catalog();
$statusCatalog = it_inventory_software_status_catalog();
$today = (new DateTimeImmutable('today'))->format('Y-m-d');
$soon = (new DateTimeImmutable('today +30 day'))->format('Y-m-d');
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'IT Software';
    $moduleHeroDescription = 'Qué software corre en cada equipo del cliente: versión, categoría, asientos y caducidad.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<section class="space-y-4">
    <header>
        <p class="label-mono text-[10px] text-secondary">Área TI</p>
        <p class="text-sm text-secondary mt-1">Inventario de software, distinto de IT Licencias (que gestiona venta y facturación). Aquí se enlaza opcionalmente con el activo donde vive y con la licencia comercial que lo cubre.</p>
    </header>

    <?php if ($actionOk === true): ?>
        <div class="<?php echo ui_badge_skin_classes('success'); ?> rounded-md px-4 py-3">
            <p class="label-mono text-[10px]"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p>
        </div>
    <?php elseif ($actionOk === false && $actionError): ?>
        <div class="<?php echo ui_badge_skin_classes('danger'); ?> rounded-md px-4 py-3">
            <p class="label-mono text-[10px]"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <section class="bg-surface border border-secondary/10 rounded-lg p-5 space-y-4">
        <form method="get" action="router.php" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="view" value="it_software">
            <div>
                <label class="<?php echo ui_field_label_classes('sm'); ?>">Cliente</label>
                <select name="client_id" data-core-select data-core-select-placeholder="Todos" class="<?php echo ui_field_classes('select', 'sm'); ?> min-w-[260px]">
                    <option value="0">Todos</option>
                    <?php foreach ($clients as $client): ?>
                        <?php $cid = (int) ($client['id'] ?? 0); ?>
                        <option value="<?php echo $cid; ?>" <?php echo $selectedClientId === $cid ? 'selected' : ''; ?>><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="<?php echo ui_field_label_classes('sm'); ?>">Categoría</label>
                <select name="category" data-core-select data-core-select-search="false" data-core-select-placeholder="Todas" class="<?php echo ui_field_classes('select', 'sm'); ?> min-w-[200px]">
                    <option value="">Todas</option>
                    <?php foreach ($categoryCatalog as $key => $label): ?>
                        <option value="<?php echo s($key); ?>" <?php echo $selectedCategory === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Aplicar</button>
        </form>
        <?php if ($selectedClientId > 0): ?>
            <div class="rounded-md border border-secondary/20 bg-neutral/20 px-3 py-2 flex items-center justify-between gap-2">
                <p class="label-mono text-[10px] text-secondary">Contexto activo: cliente #<?php echo $selectedClientId; ?></p>
                <button hx-get="router.php?view=clientes&modo=detalle&id=<?php echo $selectedClientId; ?>&tab=it_services" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Abrir Espacio TI del cliente</button>
            </div>
        <?php endif; ?>

        <details>
            <summary class="<?php echo ui_button_classes('primary', 'md'); ?> cursor-pointer list-none">Nuevo software</summary>
            <form hx-post="router.php?view=it_software&action=create_software" hx-target="#main-content" hx-swap="innerHTML" class="mt-4 grid grid-cols-1 md:grid-cols-3 gap-3">
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Cliente *</span>
                    <select name="client_id" required data-core-select data-core-select-placeholder="Seleccionar cliente" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="">Seleccionar cliente</option>
                        <?php foreach ($clients as $client): ?>
                            <?php $cid = (int) ($client['id'] ?? 0); ?>
                            <option value="<?php echo $cid; ?>" <?php echo $selectedClientId === $cid ? 'selected' : ''; ?>><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Nombre del software *</span>
                    <input type="text" name="software_name" required maxlength="180" placeholder="Ej. Microsoft 365 Business" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Fabricante</span>
                    <input type="text" name="publisher" maxlength="180" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Versión</span>
                    <input type="text" name="version" maxlength="80" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Categoría</span>
                    <select name="category" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($categoryCatalog as $key => $label): ?>
                            <option value="<?php echo s($key); ?>" <?php echo $key === 'otro' ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Tipo de instalación</span>
                    <select name="install_type" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($installTypeCatalog as $key => $label): ?>
                            <option value="<?php echo s($key); ?>"><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Activo donde vive</span>
                    <select name="asset_id" data-core-select data-core-select-placeholder="Sin asignar" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="0">Sin asignar</option>
                        <?php foreach ($assets as $asset): ?>
                            <option value="<?php echo (int) $asset['id']; ?>" data-client-id="<?php echo (int) $asset['client_id']; ?>"><?php echo s((string) $asset['client_name'] . ' — ' . (string) $asset['asset_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Licencia de catálogo</span>
                    <select name="license_catalog_id" data-core-select data-core-select-placeholder="Sin enlazar" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="0">Sin enlazar</option>
                        <?php foreach ($licenseCatalog as $lic): ?>
                            <option value="<?php echo (int) $lic['id']; ?>"><?php echo s((string) $lic['software_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Responsable</span>
                    <select name="assigned_user_id" data-core-select data-core-select-placeholder="Sin asignar" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="0">Sin asignar</option>
                        <?php foreach ($assignableUsers as $user): ?>
                            <option value="<?php echo (int) $user['id']; ?>"><?php echo s((string) $user['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Puestos</span>
                    <input type="number" name="seats" value="1" min="1" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Expira</span>
                    <input type="text" name="expires_at" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" data-core-datepicker-placeholder="Sin caducidad" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label class="md:col-span-3">
                    <span class="<?php echo ui_field_label_classes(); ?>">Notas</span>
                    <textarea name="notes" rows="2" maxlength="2000" class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                </label>
                <div class="md:col-span-3 flex justify-end">
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                </div>
            </form>
        </details>
    </section>

    <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden">
        <div class="px-5 py-3 border-b border-secondary/10">
            <p class="font-display font-bold text-primary uppercase tracking-tight">Software</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1180px]">
                <thead>
                    <tr class="bg-neutral/30 border-b border-secondary/10">
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Cliente</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Software</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Categoría</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Activo</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Responsable</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Puestos</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Expira</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Estado</th>
                        <th class="px-4 py-3 text-right label-mono text-[10px] text-secondary">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if ($softwareList === []): ?>
                        <tr><td colspan="9" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin software registrado.</td></tr>
                    <?php else: foreach ($softwareList as $sw): ?>
                        <?php
                            $swId = (int) ($sw['id'] ?? 0);
                            $status = (string) ($sw['status'] ?? 'activo');
                            $expiresAt = (string) ($sw['expires_at'] ?? '');
                            $expiresSoon = $expiresAt !== '' && $expiresAt <= $soon && $expiresAt >= $today;
                            $expired = $expiresAt !== '' && $expiresAt < $today;
                        ?>
                        <tr>
                            <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($sw['client_name'] ?? '')); ?></td>
                            <td class="px-4 py-3 text-sm text-primary font-medium">
                                <?php echo s((string) ($sw['software_name'] ?? '')); ?>
                                <?php if (!empty($sw['publisher'])): ?><p class="text-xs text-secondary"><?php echo s((string) $sw['publisher']); ?><?php if (!empty($sw['version'])): ?> · v<?php echo s((string) $sw['version']); ?><?php endif; ?></p><?php endif; ?>
                            </td>
                            <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s($categoryCatalog[(string) ($sw['category'] ?? '')] ?? $categoryCatalog['otro']); ?></td>
                            <td class="px-4 py-3 text-xs text-secondary"><?php echo s((string) ($sw['asset_name'] ?? '-')); ?></td>
                            <td class="px-4 py-3 text-xs text-secondary"><?php echo s((string) ($sw['assigned_user_name'] ?? '-')); ?></td>
                            <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo (int) ($sw['seats'] ?? 1); ?></td>
                            <td class="px-4 py-3 label-mono text-[10px]">
                                <?php if ($expiresAt !== ''): ?>
                                    <span class="<?php echo $expired ? 'text-red-700' : ($expiresSoon ? 'text-amber-700' : 'text-secondary'); ?>"><?php echo s($expiresAt); ?></span>
                                <?php else: ?>
                                    <span class="text-secondary">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <span class="<?php echo ui_badge_classes(it_inventory_status_tone($status), 'soft', 'sm'); ?>"><?php echo s($statusCatalog[$status] ?? $status); ?></span>
                            </td>
                            <td class="px-4 py-3 text-right space-x-1 whitespace-nowrap">
                                <button type="button" class="<?php echo ui_button_classes('secondary', 'sm'); ?> it-edit-software" data-software="<?php echo htmlspecialchars(json_encode($sw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8'); ?>">Editar</button>
                                <form hx-post="router.php?view=it_software&action=delete_software" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar este registro de software?" class="inline">
                                    <input type="hidden" name="id" value="<?php echo $swId; ?>">
                                    <input type="hidden" name="client_id" value="<?php echo (int) ($sw['client_id'] ?? $selectedClientId); ?>">
                                    <button type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</section>

<div id="it-software-edit-modal" data-core-pines-modal-root="1" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section class="core-pines-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="it-software-edit-title" tabindex="-1" data-core-pines-modal-dialog="1">
            <header class="core-pines-modal__header">
                <div>
                    <p class="core-pines-modal__eyebrow">IT Software</p>
                    <h3 id="it-software-edit-title" class="core-pines-modal__title">Editar software</h3>
                </div>
                <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">Cerrar</button>
            </header>
            <form hx-post="router.php?view=it_software&action=update_software" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__body core-pines-modal__form grid grid-cols-1 md:grid-cols-2 gap-3">
                <input type="hidden" name="id" id="it-software-edit-id">
                <input type="hidden" name="client_id" id="it-software-edit-client_id">
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Nombre del software *</span>
                    <input type="text" name="software_name" id="it-software-edit-software_name" required maxlength="180" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Fabricante</span>
                    <input type="text" name="publisher" id="it-software-edit-publisher" maxlength="180" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Versión</span>
                    <input type="text" name="version" id="it-software-edit-version" maxlength="80" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Categoría</span>
                    <select name="category" id="it-software-edit-category" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($categoryCatalog as $key => $label): ?>
                            <option value="<?php echo s($key); ?>"><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Tipo de instalación</span>
                    <select name="install_type" id="it-software-edit-install_type" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($installTypeCatalog as $key => $label): ?>
                            <option value="<?php echo s($key); ?>"><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Activo donde vive</span>
                    <select name="asset_id" id="it-software-edit-asset_id" data-core-select data-core-select-placeholder="Sin asignar" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="0">Sin asignar</option>
                        <?php foreach ($assets as $asset): ?>
                            <option value="<?php echo (int) $asset['id']; ?>"><?php echo s((string) $asset['client_name'] . ' — ' . (string) $asset['asset_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Responsable</span>
                    <select name="assigned_user_id" id="it-software-edit-assigned_user_id" data-core-select data-core-select-placeholder="Sin asignar" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="0">Sin asignar</option>
                        <?php foreach ($assignableUsers as $user): ?>
                            <option value="<?php echo (int) $user['id']; ?>"><?php echo s((string) $user['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Puestos</span>
                    <input type="number" name="seats" id="it-software-edit-seats" min="1" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Expira</span>
                    <input type="text" name="expires_at" id="it-software-edit-expires_at" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Estado</span>
                    <select name="status" id="it-software-edit-status" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($statusCatalog as $key => $label): ?>
                            <option value="<?php echo s($key); ?>"><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="md:col-span-2">
                    <span class="<?php echo ui_field_label_classes(); ?>">Notas</span>
                    <textarea name="notes" id="it-software-edit-notes" rows="2" maxlength="2000" class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                </label>
                <footer class="core-pines-modal__footer md:col-span-2">
                    <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                    <button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                </footer>
            </form>
        </section>
    </div>
</div>
<script>
(() => {
    const root = document.querySelector('section.space-y-4');
    if (!root || root.dataset.itSoftwareEditMounted === '1') return;
    root.dataset.itSoftwareEditMounted = '1';
    root.addEventListener('click', (event) => {
        const trigger = event.target.closest('.it-edit-software');
        if (!(trigger instanceof HTMLElement)) return;
        let sw = {};
        try {
            sw = JSON.parse(trigger.dataset.software || '{}');
        } catch (_) {
            sw = {};
        }
        const setValue = (id, value) => {
            const el = document.getElementById(id);
            if (el) el.value = value === null || value === undefined ? '' : value;
        };
        setValue('it-software-edit-id', sw.id);
        setValue('it-software-edit-client_id', sw.client_id);
        setValue('it-software-edit-software_name', sw.software_name);
        setValue('it-software-edit-publisher', sw.publisher);
        setValue('it-software-edit-version', sw.version);
        setValue('it-software-edit-category', sw.category);
        setValue('it-software-edit-install_type', sw.install_type);
        setValue('it-software-edit-asset_id', sw.asset_id || 0);
        setValue('it-software-edit-assigned_user_id', sw.assigned_user_id || 0);
        setValue('it-software-edit-seats', sw.seats || 1);
        setValue('it-software-edit-expires_at', sw.expires_at);
        setValue('it-software-edit-status', sw.status);
        setValue('it-software-edit-notes', sw.notes);
        if (window.CorePines && typeof window.CorePines.openModal === 'function') {
            window.CorePines.openModal('it-software-edit-modal');
        }
    });
})();
</script>
