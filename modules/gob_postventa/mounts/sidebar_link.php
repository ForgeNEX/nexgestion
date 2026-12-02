<?php
/**
 * NEX Obras · gob_postventa — mount sidebar.main: enlace del módulo de postventa.
 */
?>
<a href="admin.php?view=gobv_postventa"
   hx-get="router.php?view=gobv_postventa"
   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gobv_postventa"
   class="flex items-center gap-2.5 px-2.5 py-2 rounded-md text-[13px] text-white/70 hover:text-white hover:bg-white/10 transition-colors"
   data-module-root="gob_postventa">
  <i data-lucide="wrench" class="w-4 h-4 shrink-0"></i>
  NEX Obras · Postventa
</a>
