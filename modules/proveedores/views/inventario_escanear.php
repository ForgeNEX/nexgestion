<?php
/**
 * Shim de compatibilidad: el escáner vive en el módulo «Inventario»
 * (incluida la creación de producto desde código desconocido).
 * Redirige ÚNICAMENTE si el módulo Inventario está ACTIVO.
 *
 * @var PDO $pdo
 */
$invActivo = function_exists('core_module_active') && core_module_active('inventario');
?>
<?php if ($invActivo): ?>
<div data-module-root="proveedores"
     hx-get="router.php?view=inventario_escanear<?php echo isset($_GET['modo']) ? '&modo=' . urlencode((string)$_GET['modo']) : ''; ?>"
     hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
     hx-trigger="load" class="p-6">
    <p class="label-mono text-[10px] text-secondary">Abriendo el escáner del módulo Inventario…</p>
</div>
<?php else: ?>
<div data-module-root="proveedores" class="max-w-xl mx-auto mt-10 bg-surface rounded-lg border border-amber-500/30 p-6 space-y-3">
    <h2 class="text-lg font-display font-bold text-primary"><i data-lucide="scan-line" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>El escáner pertenece al módulo «Inventario»</h2>
    <p class="text-sm text-secondary">
        Instala y activa el módulo <strong>Inventario</strong> para usar el escáner de códigos de barras
        (entradas, salidas y alta de productos desde códigos desconocidos).
    </p>
    <a hx-get="router.php?view=proveedores_panel" hx-target="#main-content" hx-push-url="true"
       class="inline-flex items-center gap-1 px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] cursor-pointer"><i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Volver a Proveedores</a>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/ui_enter_tab.php'; prov_enter_tab_js(); ?>
