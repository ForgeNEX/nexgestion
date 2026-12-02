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

$categoryCatalog = it_inventory_supplier_category_catalog();
$selectedCategory = strtolower(trim((string) ($_GET['category'] ?? '')));
if (!array_key_exists($selectedCategory, $categoryCatalog)) {
    $selectedCategory = '';
}
$includeInactive = (int) ($_GET['include_inactive'] ?? 0) === 1;

$suppliers = [];
try {
    it_inventory_ensure_schema($pdo);

    $where = [];
    $params = [];
    if (!$includeInactive) {
        $where[] = 'is_active = 1';
    }
    if ($selectedCategory !== '') {
        $where[] = 'category = :category';
        $params[':category'] = $selectedCategory;
    }
    $whereSql = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare("
        SELECT id, name, category, contact_name, phone, email, website_url, notes, is_active
        FROM mod_it_suppliers
        {$whereSql}
        ORDER BY is_active DESC, name ASC
        LIMIT 500
    ");
    $stmt->execute($params);
    $suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // Cuantos activos referencia cada proveedor: da contexto antes de
    // desactivar uno ("este proveedor tiene 12 activos comprados aqui").
    $assetCountMap = [];
    if ($suppliers !== []) {
        $ids = array_map(static fn(array $s): int => (int) $s['id'], $suppliers);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $cStmt = $pdo->prepare("SELECT supplier_id, COUNT(*) AS total FROM mod_it_assets WHERE supplier_id IN ($ph) GROUP BY supplier_id");
        $cStmt->execute($ids);
        foreach ($cStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $assetCountMap[(int) $row['supplier_id']] = (int) $row['total'];
        }
    }
} catch (Throwable $e) {
    $actionError = $actionError ?: 'No se pudo cargar IT Proveedores.';
    error_log('Error it proveedores: ' . $e->getMessage());
    $assetCountMap = [];
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'IT Proveedores';
    $moduleHeroDescription = 'Con quién se compra hardware, conectividad y servicios: contacto, categoría y ficha rápida.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<section class="space-y-4">
    <header>
        <p class="label-mono text-[10px] text-secondary">Área TI</p>
        <p class="text-sm text-secondary mt-1">Proveedores generales del área TI. Un activo puede indicar de quién se compró; las licencias siguen su propio catálogo de proveedores en IT Licencias.</p>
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
            <input type="hidden" name="view" value="it_proveedores">
            <div>
                <label class="<?php echo ui_field_label_classes('sm'); ?>">Categoría</label>
                <select name="category" data-core-select data-core-select-search="false" data-core-select-placeholder="Todas" class="<?php echo ui_field_classes('select', 'sm'); ?> min-w-[220px]">
                    <option value="">Todas</option>
                    <?php foreach ($categoryCatalog as $key => $label): ?>
                        <option value="<?php echo s($key); ?>" <?php echo $selectedCategory === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <label class="inline-flex items-center gap-2 pb-2">
                <input type="checkbox" name="include_inactive" value="1" <?php echo $includeInactive ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>">
                <span class="label-mono text-[10px] text-secondary">Incluir desactivados</span>
            </label>
            <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Aplicar</button>
        </form>

        <details>
            <summary class="<?php echo ui_button_classes('primary', 'md'); ?> cursor-pointer list-none">Nuevo proveedor</summary>
            <form hx-post="router.php?view=it_proveedores&action=create_supplier" hx-target="#main-content" hx-swap="innerHTML" class="mt-4 grid grid-cols-1 md:grid-cols-3 gap-3">
                <label class="md:col-span-2">
                    <span class="<?php echo ui_field_label_classes(); ?>">Nombre *</span>
                    <input type="text" name="name" required maxlength="180" placeholder="Ej. Ingram Micro" class="<?php echo ui_field_classes('text'); ?>">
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
                    <span class="<?php echo ui_field_label_classes(); ?>">Persona de contacto</span>
                    <input type="text" name="contact_name" maxlength="180" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Teléfono</span>
                    <input type="text" name="phone" maxlength="60" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Email</span>
                    <input type="email" name="email" maxlength="180" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label class="md:col-span-3">
                    <span class="<?php echo ui_field_label_classes(); ?>">Web</span>
                    <input type="url" name="website_url" placeholder="https://..." maxlength="255" class="<?php echo ui_field_classes('text'); ?>">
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
            <p class="font-display font-bold text-primary uppercase tracking-tight">Proveedores</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[980px]">
                <thead>
                    <tr class="bg-neutral/30 border-b border-secondary/10">
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Nombre</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Categoría</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Contacto</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Teléfono / Email</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Activos</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Estado</th>
                        <th class="px-4 py-3 text-right label-mono text-[10px] text-secondary">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if ($suppliers === []): ?>
                        <tr><td colspan="7" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin proveedores.</td></tr>
                    <?php else: foreach ($suppliers as $supplier): ?>
                        <?php
                            $supplierId = (int) ($supplier['id'] ?? 0);
                            $isActive = (int) ($supplier['is_active'] ?? 1) === 1;
                        ?>
                        <tr>
                            <td class="px-4 py-3 text-sm text-primary font-medium"><?php echo s((string) ($supplier['name'] ?? '')); ?></td>
                            <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s($categoryCatalog[(string) ($supplier['category'] ?? '')] ?? it_inventory_supplier_category_catalog()['otro']); ?></td>
                            <td class="px-4 py-3 text-sm text-secondary"><?php echo s((string) ($supplier['contact_name'] ?? '-')); ?></td>
                            <td class="px-4 py-3 text-xs text-secondary">
                                <?php echo s((string) ($supplier['phone'] ?? '-')); ?><?php if (!empty($supplier['email'])): ?><br><?php echo s((string) $supplier['email']); ?><?php endif; ?>
                            </td>
                            <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo (int) ($assetCountMap[$supplierId] ?? 0); ?></td>
                            <td class="px-4 py-3">
                                <span class="<?php echo ui_badge_classes($isActive ? 'success' : 'neutral', 'soft', 'sm'); ?>"><?php echo $isActive ? 'Activo' : 'Desactivado'; ?></span>
                            </td>
                            <td class="px-4 py-3 text-right space-x-1 whitespace-nowrap">
                                <?php if (!empty($supplier['website_url'])): ?>
                                    <a href="<?php echo s((string) $supplier['website_url']); ?>" target="_blank" rel="noopener noreferrer" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex">Web</a>
                                <?php endif; ?>
                                <button type="button" class="<?php echo ui_button_classes('secondary', 'sm'); ?> it-edit-supplier" data-supplier="<?php echo htmlspecialchars(json_encode($supplier, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8'); ?>">Editar</button>
                                <form hx-post="router.php?view=it_proveedores&action=toggle_supplier" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="<?php echo $isActive ? '¿Desactivar este proveedor?' : '¿Reactivar este proveedor?'; ?>" class="inline">
                                    <input type="hidden" name="id" value="<?php echo $supplierId; ?>">
                                    <button type="submit" class="<?php echo ui_button_classes($isActive ? 'danger' : 'secondary', 'sm'); ?>"><?php echo $isActive ? 'Desactivar' : 'Reactivar'; ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</section>

<div id="it-supplier-edit-modal" data-core-pines-modal-root="1" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section class="core-pines-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="it-supplier-edit-title" tabindex="-1" data-core-pines-modal-dialog="1">
            <header class="core-pines-modal__header">
                <div>
                    <p class="core-pines-modal__eyebrow">IT Proveedores</p>
                    <h3 id="it-supplier-edit-title" class="core-pines-modal__title">Editar proveedor</h3>
                </div>
                <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">Cerrar</button>
            </header>
            <form hx-post="router.php?view=it_proveedores&action=update_supplier" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__body core-pines-modal__form grid grid-cols-1 md:grid-cols-2 gap-3">
                <input type="hidden" name="id" id="it-supplier-edit-id">
                <label class="md:col-span-2">
                    <span class="<?php echo ui_field_label_classes(); ?>">Nombre *</span>
                    <input type="text" name="name" id="it-supplier-edit-name" required maxlength="180" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Categoría</span>
                    <select name="category" id="it-supplier-edit-category" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($categoryCatalog as $key => $label): ?>
                            <option value="<?php echo s($key); ?>"><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Persona de contacto</span>
                    <input type="text" name="contact_name" id="it-supplier-edit-contact" maxlength="180" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Teléfono</span>
                    <input type="text" name="phone" id="it-supplier-edit-phone" maxlength="60" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Email</span>
                    <input type="email" name="email" id="it-supplier-edit-email" maxlength="180" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label class="md:col-span-2">
                    <span class="<?php echo ui_field_label_classes(); ?>">Web</span>
                    <input type="url" name="website_url" id="it-supplier-edit-website" maxlength="255" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label class="md:col-span-2">
                    <span class="<?php echo ui_field_label_classes(); ?>">Notas</span>
                    <textarea name="notes" id="it-supplier-edit-notes" rows="2" maxlength="2000" class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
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
    if (!root || root.dataset.itSupplierEditMounted === '1') return;
    root.dataset.itSupplierEditMounted = '1';
    root.addEventListener('click', (event) => {
        const trigger = event.target.closest('.it-edit-supplier');
        if (!(trigger instanceof HTMLElement)) return;
        let supplier = {};
        try {
            supplier = JSON.parse(trigger.dataset.supplier || '{}');
        } catch (_) {
            supplier = {};
        }
        const setValue = (id, value) => {
            const el = document.getElementById(id);
            if (el) el.value = value || '';
        };
        setValue('it-supplier-edit-id', supplier.id);
        setValue('it-supplier-edit-name', supplier.name);
        setValue('it-supplier-edit-category', supplier.category);
        setValue('it-supplier-edit-contact', supplier.contact_name);
        setValue('it-supplier-edit-phone', supplier.phone);
        setValue('it-supplier-edit-email', supplier.email);
        setValue('it-supplier-edit-website', supplier.website_url);
        setValue('it-supplier-edit-notes', supplier.notes);
        if (window.CorePines && typeof window.CorePines.openModal === 'function') {
            window.CorePines.openModal('it-supplier-edit-modal');
        }
    });
})();
</script>
