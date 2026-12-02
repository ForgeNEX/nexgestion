<?php
/**
 * CORECONS · mount admin.settings.modules — acceso a la configuración del
 * módulo desde Configuración → Módulos del core.
 */
?>
<a href="router.php?view=obras_config"
   hx-get="router.php?view=obras_config"
   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
   class="<?php echo s(ui_button_classes('secondary', 'md')); ?>"
   data-module-root="crm_gestion_obras">
  <i data-lucide="hard-hat" class="w-4 h-4 text-indigo-500"></i>
  CORECONS · Configuración
</a>
