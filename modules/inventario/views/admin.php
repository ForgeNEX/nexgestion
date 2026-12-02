<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/alert_helper.php';
$kpiTotal = $kpiMovTotal = $kpiAlertas = $kpiSugerencias = 0;
try {
    $st = $pdo->query('SELECT COUNT(*) FROM inv_stock');           $kpiTotal      = (int)$st->fetchColumn();
    $st = $pdo->query('SELECT COUNT(*) FROM inv_movimientos');     $kpiMovTotal   = (int)$st->fetchColumn();
    $st = $pdo->query('SELECT COUNT(*) FROM inv_alertas WHERE resuelta=0');  $kpiAlertas    = (int)$st->fetchColumn();
    $st = $pdo->query("SELECT COUNT(*) FROM inv_ai_sugerencias WHERE estado='pendiente'"); $kpiSugerencias = (int)$st->fetchColumn();
} catch (Throwable $e) {}
?>
<div data-module-root="inventario" class="space-y-5 p-4">
<div class="flex items-center justify-between">
    <div>
        <h2 class="text-lg font-display font-semibold text-primary">Inventario · Admin</h2>
        <p class="label-mono text-[10px] text-secondary">Estado del módulo y herramientas de administración</p>
    </div>
    <a hx-get="router.php?view=inventario_panel" hx-target="#main-content" class="px-3 py-1.5 rounded-md border border-secondary/20 text-secondary text-xs cursor-pointer">← Panel</a>
</div>

<div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
    <div class="rounded-md border border-secondary/15 bg-surface px-4 py-3">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Productos con stock</p>
        <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo $kpiTotal; ?></p>
    </div>
    <div class="rounded-md border border-secondary/15 bg-surface px-4 py-3">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Movimientos totales</p>
        <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo number_format($kpiMovTotal); ?></p>
    </div>
    <div class="rounded-md border border-secondary/15 bg-surface px-4 py-3">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Alertas activas</p>
        <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo $kpiAlertas; ?></p>
    </div>
    <div class="rounded-md border border-secondary/15 bg-surface px-4 py-3">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Sug. IA pendientes</p>
        <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo $kpiSugerencias; ?></p>
    </div>
</div>

<div class="rounded-md border border-secondary/15 bg-surface p-4 space-y-3">
    <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Navegación rápida</p>
    <div class="flex flex-wrap gap-2">
        <a hx-get="router.php?view=inventario_panel"    hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 text-xs cursor-pointer">Panel</a>
        <a hx-get="router.php?view=inventario_resumen"  hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 text-xs cursor-pointer">Resumen</a>
        <a hx-get="router.php?view=inventario_escanear" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 text-xs cursor-pointer">Escáner</a>
        <a hx-get="router.php?view=inventario_alertas"  hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 text-xs cursor-pointer">Alertas</a>
        <a hx-get="router.php?view=inventario_historial" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 text-xs cursor-pointer">Historial</a>
        <a hx-get="router.php?view=inventario_analisis" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 text-xs cursor-pointer">Análisis</a>
        <a hx-get="router.php?view=inventario_ajustes"  hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 text-xs cursor-pointer">Ajustes</a>
    </div>
</div>

<div class="rounded-md border border-secondary/15 bg-surface p-4 space-y-2">
    <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Info del módulo</p>
    <dl class="grid grid-cols-2 gap-y-1 text-xs">
        <dt class="text-secondary">Versión</dt><dd class="text-primary">1.0.0</dd>
        <dt class="text-secondary">Slug</dt><dd class="font-mono text-primary">inventario</dd>
        <dt class="text-secondary">Depende de</dt><dd class="text-primary">crm_core, proveedores</dd>
        <dt class="text-secondary">Sugiere</dt><dd class="text-primary">facturacion</dd>
        <dt class="text-secondary">Tablas propias</dt><dd class="font-mono text-primary">inv_stock, inv_movimientos, inv_alertas, inv_ubicaciones, inv_ai_sugerencias, inv_module_settings</dd>
        <dt class="text-secondary">Endpoint público</dt><dd class="font-mono text-primary">inventario/status</dd>
    </dl>
</div>
</div>
