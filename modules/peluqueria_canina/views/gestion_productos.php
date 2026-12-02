<?php
$products = [];
try {
    $stmt = $pdo->query("SELECT id, nombre, descripcion, precio, activo, created_at FROM peluqueria_canina_productos ORDER BY activo DESC, nombre ASC");
    $products = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    error_log('peluqueria_canina gestion_productos error: ' . $e->getMessage());
}
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-300 space-y-6">
    <div>
        <p class="label-mono text-secondary mb-1">Peluquería Canina</p>
        <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Gestión de Productos</h2>
        <p class="text-sm text-secondary mt-2">Define catálogo de productos aplicables (champú, acondicionador, loción, antipulgas...).</p>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs p-6">
        <p class="label-mono text-secondary mb-3">Nuevo Producto</p>
        <form
            action="router.php?view=peluqueria_productos&action=save_product"
            method="POST"
            hx-post="router.php?view=peluqueria_productos&action=save_product"
            hx-target="#main-content"
            hx-swap="innerHTML"
            class="grid grid-cols-1 md:grid-cols-5 gap-3"
        >
            <input type="text" name="nombre" class="<?= htmlspecialchars(ui_field_classes('text'), ENT_QUOTES) ?>" placeholder="Nombre del producto" required>
            <input type="text" name="descripcion" class="md:col-span-2 <?= htmlspecialchars(ui_field_classes('text'), ENT_QUOTES) ?>" placeholder="Descripción / uso">
            <input type="number" name="precio" class="<?= htmlspecialchars(ui_field_classes('text'), ENT_QUOTES) ?>" placeholder="Precio" step="0.01" min="0">
            <div class="flex gap-3">
                <select name="activo" class="flex-1 <?= htmlspecialchars(ui_field_classes('select'), ENT_QUOTES) ?>">
                    <option value="1">Activo</option>
                    <option value="0">Inactivo</option>
                </select>
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary'), ENT_QUOTES) ?>">Guardar</button>
            </div>
        </form>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 shadow-xs overflow-hidden">
        <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20">
            <p class="label-mono text-[10px] text-secondary">Catálogo actual</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[780px]">
                <thead>
                    <tr class="bg-neutral/30 border-b border-secondary/10">
                        <th class="px-4 py-3 label-mono text-secondary">ID</th>
                        <th class="px-4 py-3 label-mono text-secondary">Nombre</th>
                        <th class="px-4 py-3 label-mono text-secondary">Descripción</th>
                        <th class="px-4 py-3 label-mono text-secondary">Precio</th>
                        <th class="px-4 py-3 label-mono text-secondary">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                <?php if (empty($products)): ?>
                    <tr><td colspan="5" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">No hay productos definidos.</td></tr>
                <?php else: foreach ($products as $row): ?>
                    <tr>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo (int) ($row['id'] ?? 0); ?></td>
                        <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['nombre'] ?? '')); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($row['descripcion'] ?? '')); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-primary"><?php echo number_format((float) ($row['precio'] ?? 0), 2, ',', '.'); ?> €</td>
                        <td class="px-4 py-3">
                            <span class="<?= htmlspecialchars(ui_badge_classes(((int) ($row['activo'] ?? 1) === 1) ? 'success' : 'neutral', 'soft', 'sm'), ENT_QUOTES) ?>">
                                <?php echo ((int) ($row['activo'] ?? 1) === 1) ? 'Activo' : 'Inactivo'; ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
