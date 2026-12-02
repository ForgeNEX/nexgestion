<?php
/** @var PDO $pdo */
$total   = 0;
$activos = 0;
try {
    $st = $pdo->query('SELECT COUNT(*) FROM prov_proveedores');
    $total = (int)($st ? $st->fetchColumn() : 0);
    $st = $pdo->query("SELECT COUNT(*) FROM prov_proveedores WHERE estado = 'activo'");
    $activos = (int)($st ? $st->fetchColumn() : 0);
} catch (Throwable $e) {}
?>
<div class="rounded-md border border-secondary/15 bg-surface px-4 py-3">
    <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Proveedores</p>
    <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo $activos; ?></p>
    <p class="label-mono text-[10px] text-secondary mt-1"><?php echo $total; ?> en total · <?php echo $activos; ?> activos</p>
</div>
