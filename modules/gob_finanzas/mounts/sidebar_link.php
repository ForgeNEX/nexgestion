<?php
/**
 * NEX Obras · gob_finanzas — mount sidebar.main: enlace del módulo financiero.
 */
?>
<a href="admin.php?view=gobf_finanzas"
   hx-get="router.php?view=gobf_finanzas"
   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gobf_finanzas"
   class="flex items-center gap-2.5 px-2.5 py-2 rounded-md text-[13px] text-white/70 hover:text-white hover:bg-white/10 transition-colors"
   data-module-root="gob_finanzas">
  <i data-lucide="landmark" class="w-4 h-4 shrink-0"></i>
  NEX Obras · Finanzas
</a>
