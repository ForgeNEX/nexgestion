<?php
/**
 * GOOGLE BUSINESS · mount sidebar.primary — enlace del módulo en la
 * navegación del core.
 */
?>
<a href="admin.php?view=gb_dashboard"
   hx-get="router.php?view=gb_dashboard"
   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gb_dashboard"
   class="flex items-center gap-2.5 px-2.5 py-2 rounded-md text-[13px] text-white/70 hover:text-white hover:bg-white/10 transition-colors"
   data-module-root="google_bussines">
  <i data-lucide="map-pin" class="w-4 h-4 shrink-0"></i>
  Google Business
</a>
