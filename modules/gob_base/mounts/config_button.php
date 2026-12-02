<?php
/**
 * NEX Obras · mount admin.settings.modules — acceso a la configuración del
 * módulo desde Configuración → Módulos del core.
 */
?>
<a href="admin.php?view=gobc_config"
   hx-get="router.php?view=gobc_config"
   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gobc_config"
   class="inline-flex items-center gap-2 px-3 py-2 rounded-lg border border-slate-200 bg-white text-[12.5px] font-medium text-slate-700 hover:border-indigo-300 hover:text-indigo-700 transition-colors"
   data-module-root="gob_base">
  <i data-lucide="hard-hat" class="w-4 h-4 text-indigo-500"></i>
  NEX Obras · Configuración
</a>
