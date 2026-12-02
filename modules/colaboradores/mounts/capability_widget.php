<?php
/** @var PDO $pdo */
$count = 0;
try {
    $stmt = $pdo->query('SELECT COUNT(*) FROM mod_prueba_public_cta');
    $count = (int) ($stmt ? $stmt->fetchColumn() : 0);
} catch (Throwable $e) {
    $count = 0;
}
?>
<div class="rounded-md border border-secondary/15 bg-surface px-4 py-3">
    <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Modulo Prueba</p>
    <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo $count; ?></p>
    <p class="label-mono text-[10px] text-secondary mt-1">CTAs públicos captados</p>
</div>
