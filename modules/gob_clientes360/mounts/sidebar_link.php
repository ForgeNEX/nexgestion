<?php
/**
 * NEX Obras · gob_clientes360 — mount sidebar.main: enlace a Clientes 360°.
 * Cada módulo de la suite gob_* aporta su propio enlace de sidebar.
 */
?>
<a href="admin.php?view=gobcl_clientes"
   hx-get="router.php?view=gobcl_clientes"
   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gobcl_clientes"
   class="flex items-center gap-2.5 px-2.5 py-2 rounded-md text-[13px] text-white/70 hover:text-white hover:bg-white/10 transition-colors"
   data-module-root="gob_clientes360">
  <i data-lucide="users" class="w-4 h-4 shrink-0"></i>
  Clientes 360°
</a>
