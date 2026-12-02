<?php
/**
 * NEX Obras · gob_reservas — mount sidebar.main: enlace a Preventas y reservas
 * (reservas de proyecto con señal, contrato preliminar y conversión).
 */
?>
<a href="admin.php?view=gobr_preventas"
   hx-get="router.php?view=gobr_preventas"
   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gobr_preventas"
   class="flex items-center gap-2.5 px-2.5 py-2 rounded-md text-[13px] text-white/70 hover:text-white hover:bg-white/10 transition-colors"
   data-module-root="gob_reservas">
  <i data-lucide="handshake" class="w-4 h-4 shrink-0"></i>
  Preventas
</a>
