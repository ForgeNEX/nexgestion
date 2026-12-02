<?php
/** @var PDO $pdo */
$kpiTotal = $kpiAgotado = $kpiBajoMin = $kpiValor = 0;
try {
    $st = $pdo->query('SELECT COUNT(*) FROM inv_stock');                  $kpiTotal   = (int)$st->fetchColumn();
    $st = $pdo->query("SELECT COUNT(*) FROM inv_alertas WHERE resuelta=0 AND tipo='agotado'");   $kpiAgotado = (int)$st->fetchColumn();
    $st = $pdo->query("SELECT COUNT(*) FROM inv_alertas WHERE resuelta=0 AND tipo='bajo_minimo'"); $kpiBajoMin = (int)$st->fetchColumn();
    $st = $pdo->query('SELECT COALESCE(SUM(s.stock_actual * pp.precio_compra),0) FROM inv_stock s JOIN prov_proveedor_producto pp ON pp.producto_id=s.producto_id AND pp.proveedor_id=s.proveedor_habitual_id');
    $kpiValor = (float)$st->fetchColumn();
} catch (Throwable $e) {}
?>
<div class="rounded-md border border-secondary/15 bg-surface px-4 py-3">
    <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Inventario</p>
    <p class="text-3xl font-display font-bold text-primary mt-1"><?php echo $kpiTotal; ?> <span class="text-sm font-normal text-secondary">refs.</span></p>
    <div class="flex gap-3 mt-1">
        <?php if ($kpiAgotado > 0): ?>
        <p class="label-mono text-[9px] text-red-600"><?php echo $kpiAgotado; ?> agotado(s)</p>
        <?php endif; ?>
        <?php if ($kpiBajoMin > 0): ?>
        <p class="label-mono text-[9px] text-amber-600"><?php echo $kpiBajoMin; ?> bajo mínimo</p>
        <?php endif; ?>
    </div>
    <?php if ($kpiValor > 0): ?>
    <p class="label-mono text-[9px] text-secondary mt-1"><?php echo number_format($kpiValor, 2, ',', '.'); ?> € valor</p>
    <?php endif; ?>
    <a hx-get="router.php?view=inventario_panel" hx-target="#main-content" class="mt-2 inline-block label-mono text-[9px] text-tertiary cursor-pointer">Ver inventario →</a>
</div>
