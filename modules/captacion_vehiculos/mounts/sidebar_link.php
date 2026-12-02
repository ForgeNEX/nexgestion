<?php
/**
 * CAPTACIÓN · mount sidebar.main — enlace del módulo en la navegación del core.
 */
?>
<a href="admin.php?view=capt_panel"
   hx-get="router.php?view=capt_panel"
   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=capt_panel"
   class="flex items-center gap-2.5 px-2.5 py-2 rounded-md text-[13px] text-white/70 hover:text-white hover:bg-white/10 transition-colors"
   data-module-root="captacion_vehiculos">
  <i data-lucide="crosshair" class="w-4 h-4 shrink-0"></i>
  Captación de vehículos
</a>
