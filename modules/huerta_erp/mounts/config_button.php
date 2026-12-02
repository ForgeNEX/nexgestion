<?php
/**
 * Grupo Huerta · mount admin.settings.modules — acceso a la configuración del
 * módulo desde Configuración → Módulos del core.
 */
?>
<a href="router.php?view=hue_config"
   hx-get="router.php?view=hue_config"
   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
   class="<?php echo s(ui_button_classes('secondary', 'md')); ?>"
   data-module-root="huerta_erp">
  <i data-lucide="hard-hat" class="w-4 h-4 text-indigo-500"></i>
  Grupo Huerta ERP · Configuración de reformas
</a>
