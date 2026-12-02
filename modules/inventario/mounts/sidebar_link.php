<?php
/** @var PDO $pdo */
$alertas = 0;
try {
    $st = $pdo->query('SELECT COUNT(*) FROM inv_alertas WHERE resuelta = 0');
    $alertas = (int)($st ? $st->fetchColumn() : 0);
} catch (Throwable $e) {}
?>
<a href="admin.php?view=inventario_panel" hx-get="router.php?view=inventario_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=inventario_panel"
   class="flex items-center gap-2.5 px-3 py-2 rounded-md text-sm text-secondary hover:text-primary hover:bg-neutral/30 transition-colors cursor-pointer">
    <i data-core-icon="boxes" class="w-4 h-4 w-4 text-center"></i>
    <span>Inventario</span>
    <?php if ($alertas > 0): ?>
    <span class="ml-auto inline-flex items-center justify-center h-4 min-w-[1rem] px-1 rounded-full bg-red-500 text-white text-[9px] font-bold"><?php echo $alertas; ?></span>
    <?php endif; ?>
</a>
