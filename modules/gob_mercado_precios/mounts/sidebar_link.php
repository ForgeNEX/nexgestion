<?php
/**
 * NEX Obras · gob_mercado_precios — mount sidebar.main: enlace del módulo de
 * estudios de precios de mercado.
 */
?>
<a href="admin.php?view=gobm_mercado"
   hx-get="router.php?view=gobm_mercado"
   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gobm_mercado"
   class="flex items-center gap-2.5 px-2.5 py-2 rounded-md text-[13px] text-white/70 hover:text-white hover:bg-white/10 transition-colors"
   data-module-root="gob_mercado_precios">
  <i data-lucide="search-check" class="w-4 h-4 shrink-0"></i>
  NEX Obras · Precios de mercado
</a>
