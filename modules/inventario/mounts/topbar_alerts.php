<?php
/** @var PDO $pdo */
$alertas = 0;
try {
    $st = $pdo->query('SELECT COUNT(*) FROM inv_alertas WHERE resuelta = 0');
    $alertas = (int)($st ? $st->fetchColumn() : 0);
} catch (Throwable $e) {}
if ($alertas <= 0) return;
?>
<a hx-get="router.php?view=inventario_alertas" hx-target="#main-content"
   class="relative inline-flex items-center justify-center h-8 w-8 rounded-md text-secondary hover:text-primary hover:bg-neutral/30 transition-colors cursor-pointer"
   title="<?php echo $alertas; ?> alerta(s) de inventario">
    <i data-core-icon="boxes" class="w-3.5 h-3.5"></i>
    <span class="absolute -top-0.5 -right-0.5 inline-flex items-center justify-center h-3.5 min-w-[0.875rem] px-0.5 rounded-full bg-red-500 text-white text-[8px] font-bold"><?php echo min($alertas, 99); ?></span>
</a>
