<?php
/**
 * NEX Obras · gob_presupuestos — mount sidebar.main: enlace del módulo.
 */
?>
<a href="admin.php?view=gobp_presupuestos"
   hx-get="router.php?view=gobp_presupuestos"
   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gobp_presupuestos"
   class="flex items-center gap-2.5 px-2.5 py-2 rounded-md text-[13px] text-white/70 hover:text-white hover:bg-white/10 transition-colors"
   data-module-root="gob_presupuestos">
  <i data-lucide="calculator" class="w-4 h-4 shrink-0"></i>
  NEX Obras · Presupuestos
</a>
