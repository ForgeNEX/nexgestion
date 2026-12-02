<?php
/**
 * BLOG · mount admin.settings.modules — acceso al módulo desde
 * Configuración → Módulos del core.
 */
?>
<a href="router.php?view=blog_panel"
   hx-get="router.php?view=blog_panel"
   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
   class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>"
   data-module-root="blog">
  <i data-lucide="newspaper" class="w-4 h-4 text-tertiary"></i>
  Blogs · Gestión
</a>
