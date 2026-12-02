<?php
/**
 * Montaje en `sidebar.main`. Fragmento sin URL propia; el core comprueba el
 * permiso (`mounts[].permission`) antes de incluirlo. Navegación HTMX con
 * fallback `href`.
 */
?>
<a href="admin.php?view=gtlev_lista"
   hx-get="router.php?view=gtlev_lista"
   hx-target="#main-content"
   hx-swap="innerHTML"
   hx-push-url="admin.php?view=gtlev_lista"
   class="group flex items-center gap-3 rounded-md border border-secondary/20 bg-surface px-3 py-2 hover:border-tertiary/30">
    <span class="inline-flex h-8 w-8 items-center justify-center rounded-md bg-tertiary/10 text-tertiary">
        <i data-core-icon="clock" class="w-4 h-4"></i>
    </span>
    <span class="text-xs font-semibold text-primary">Lista de espera</span>
</a>
