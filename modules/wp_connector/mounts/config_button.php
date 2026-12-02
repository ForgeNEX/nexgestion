<?php
/** @var array $module_mount */
$targetView = 'wp_connector_admin';
?>
<button
    hx-get="router.php?view=<?php echo urlencode($targetView); ?>"
    hx-target="#config-seccion"
    hx-swap="innerHTML"
    class="w-full text-left px-4 py-3 rounded-md border border-secondary/10 hover:border-tertiary/40 hover:bg-neutral/30 transition-all label-mono text-[10px] text-primary"
>
    <?php echo s((string) ($module_mount['title'] ?? 'WordPress Connector')); ?>
</button>
