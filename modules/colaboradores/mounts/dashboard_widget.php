<?php
/** @var PDO $pdo */
$total   = 0;
$activos = 0;
try {
    $st = $pdo->query('SELECT COUNT(*) FROM col_colaboradores');
    $total = (int)($st ? $st->fetchColumn() : 0);
    $st = $pdo->query('SELECT COUNT(*) FROM col_colaboradores WHERE estado = "activo"');
    $activos = (int)($st ? $st->fetchColumn() : 0);
} catch (Throwable $e) {}
?>
<a href="router.php?view=colaboradores_panel" hx-get="router.php?view=colaboradores_panel" hx-target="#main-content" class="block rounded-md border border-secondary/15 bg-surface px-4 py-3 transition hover:border-tertiary/30 hover:bg-neutral/20">
    <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Colaboradores</p>
    <p class="text-3xl font-display font-bold text-primary mt-1"><?php echo $total; ?></p>
    <p class="label-mono text-[10px] text-secondary mt-1"><?php echo $activos; ?> activos</p>
</a>
