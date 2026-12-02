<?php
/**
 * Shim de compatibilidad de URLs antiguas del submódulo de inventario.
 *
 * El inventario embebido de Proveedores fue eliminado: la ÚNICA implementación
 * vive en el módulo «Inventario». Esta vista solo existe para que los enlaces
 * antiguos sigan funcionando, y redirige ÚNICAMENTE cuando el módulo
 * Inventario está ACTIVO (no basta con que exista en disco).
 *
 * @var PDO $pdo
 */
$invActivo = function_exists('core_module_active') && core_module_active('inventario');

// Mapear pestañas del submódulo legacy a vistas del módulo Inventario
$tab = trim($_GET['tab'] ?? 'panel');
$destino = [
    'panel'     => 'inventario_panel',
    'alertas'   => 'inventario_alertas',
    'historial' => 'inventario_historial',
    'analisis'  => 'inventario_analisis',
    'ajustes'   => 'inventario_ajustes',
][$tab] ?? 'inventario_panel';

if ($invActivo): ?>
<div data-module-root="proveedores"
     hx-get="router.php?view=<?php echo s($destino); ?>"
     hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
     hx-trigger="load" class="p-6">
    <p class="label-mono text-[10px] text-secondary">Redirigiendo al módulo Inventario…</p>
</div>
<?php else: ?>
<div data-module-root="proveedores" class="max-w-xl mx-auto mt-10 bg-surface rounded-lg border border-amber-500/30 p-6 space-y-3">
    <h2 class="text-lg font-display font-bold text-primary"><i data-lucide="package" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>El inventario se gestiona en el módulo «Inventario»</h2>
    <p class="text-sm text-secondary">
        La gestión de stock ya no forma parte del módulo Proveedores. Para usar el panel de stock,
        el escáner, las alertas y el historial de movimientos, instala y activa el módulo
        <strong>Inventario</strong> desde el gestor de módulos.
    </p>
    <p class="label-mono text-[10px] text-secondary/70">
        Proveedores conserva: fichas de proveedor, catálogo de productos, comparativa de precios y pedidos.
    </p>
    <a hx-get="router.php?view=proveedores_panel" hx-target="#main-content" hx-push-url="true"
       class="inline-flex items-center gap-1 px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] cursor-pointer"><i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Volver a Proveedores</a>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/ui_enter_tab.php'; prov_enter_tab_js(); ?>
