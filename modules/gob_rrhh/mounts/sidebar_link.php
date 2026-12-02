<?php
/**
 * NEX Obras · gob_rrhh — mount sidebar.main: enlace del módulo RRHH de obra.
 * Cada módulo de la suite gob_* aporta su propio enlace de sidebar.
 */
?>
<a href="admin.php?view=gobh_trabajadores"
   hx-get="router.php?view=gobh_trabajadores"
   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gobh_trabajadores"
   class="flex items-center gap-2.5 px-2.5 py-2 rounded-md text-[13px] text-white/70 hover:text-white hover:bg-white/10 transition-colors"
   data-module-root="gob_rrhh">
  <i data-lucide="contact" class="w-4 h-4 shrink-0"></i>
  NEX Obras · RRHH
</a>
