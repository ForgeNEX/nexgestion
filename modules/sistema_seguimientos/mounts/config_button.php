<?php
/**
 * Mount: admin.settings.modules
 * Botón en la página de configuración del CRM que abre la vista interna
 * de configuración del módulo.
 */
?>
<a href="router.php?view=gpc_config"
   hx-get="router.php?view=gpc_config"
   hx-target="#config-seccion"
   hx-swap="innerHTML"
   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-secondary/20 text-[12px]">
    <i data-lucide="users" class="w-3.5 h-3.5"></i>
    Configurar Prospectos &amp; Clientes
</a>
