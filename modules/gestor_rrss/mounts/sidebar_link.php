<?php
// mount sidebar.main — enlace del módulo en el menú del CRM.
?>
<a href="admin.php?view=rrss_panel" class="flex items-center gap-2.5 px-2.5 py-1.5 rounded-md text-sm"
   data-module-root="gestor_rrss" hx-get="router.php?view=rrss_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=rrss_panel">
    <i data-lucide="share-2" class="w-4 h-4 shrink-0"></i>
    <span>Redes Sociales</span>
</a>
