<?php
$target = (string) ($module_mount_target ?? '#main-content');
$swap = (string) ($module_mount_swap ?? 'innerHTML');
?>
<a
    href="admin.php?view=peluqueria_recepcion"
    hx-get="router.php?view=peluqueria_recepcion"
    hx-target="#main-content"
    hx-swap="innerHTML"
    hx-push-url="admin.php?view=peluqueria_recepcion"
    class="group flex items-center gap-3 px-3 py-2 rounded-md hover:bg-neutral text-primary font-medium cursor-pointer transition-all border border-transparent hover:border-secondary/10"
>
    <span class="inline-flex h-8 w-8 items-center justify-center rounded-md bg-tertiary/10 text-tertiary">
        <i data-core-icon="bath" class="w-4 h-4"></i>
    </span>
    <span x-show="!<?php echo s((string) ($module_mount_sidebar_collapsed_expr ?? 'sidebarCollapsed')); ?>">Recepción Peluquería</span>
</a>
