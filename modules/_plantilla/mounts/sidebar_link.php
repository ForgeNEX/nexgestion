<?php
/**
 * Montaje en `sidebar.main`.
 *
 * Un mount es un FRAGMENTO que una vista del core incluye; no tiene URL propia
 * y el core NO lo incluye solo: `obtenerMontajes('sidebar.main', $grupo)`
 * devuelve la ruta y la vista anfitriona hace el `include`. El permiso
 * declarado en el manifiesto (`mounts[].permission`) ya se comprobo antes de
 * llegar aqui.
 *
 * La navegacion es HTMX con fallback `href`: sin el fallback, el enlace no
 * funciona con JavaScript desactivado ni al abrirlo en una pestana nueva.
 */
?>
<a href="admin.php?view=plantilla_servicios"
   hx-get="router.php?view=plantilla_servicios"
   hx-target="#main-content"
   hx-swap="innerHTML"
   hx-push-url="admin.php?view=plantilla_servicios"
   class="group flex items-center gap-3 rounded-md border border-secondary/20 bg-surface px-3 py-2 hover:border-tertiary/30">
    <span class="inline-flex h-8 w-8 items-center justify-center rounded-md bg-tertiary/10 text-tertiary">
        <i data-core-icon="clipboard" class="w-4 h-4"></i>
    </span>
    <span class="text-xs font-semibold text-primary">Plantilla</span>
</a>
