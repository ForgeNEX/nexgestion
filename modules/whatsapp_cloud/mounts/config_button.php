<?php
/**
 * mount admin.settings.modules — botón hacia la pantalla de configuración
 * del módulo (vista wa_configuracion, menu:false, solo accesible desde aquí
 * y con permiso wa_configuracion.gestionar).
 */
?>
<a href="router.php?view=wa_configuracion"
   hx-get="router.php?view=wa_configuracion"
   hx-target="#main-content"
   hx-swap="innerHTML"
   hx-push-url="true"
   class="inline-flex items-center gap-2 text-sm font-medium"
   style="color:#128C7E">
    <i data-lucide="settings" style="width:15px;height:15px"></i>Configurar WhatsApp Cloud →
</a>
