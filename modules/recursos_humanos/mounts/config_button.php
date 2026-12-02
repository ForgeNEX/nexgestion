<?php
/**
 * RRHH · Botón de configuración en admin.settings.modules.
 */
?>
<a href="router.php?view=rrhh_ajustes"
   hx-get="router.php?view=rrhh_ajustes"
   hx-target="#main-content"
   hx-swap="innerHTML"
   hx-push-url="true"
   class="inline-flex items-center gap-2 px-3 py-2 rounded-lg border border-slate-200 bg-white text-sm text-slate-700 hover:bg-slate-50 transition-colors">
  <i data-lucide="settings-2" class="w-4 h-4"></i>
  Configurar Recursos Humanos
</a>
