<?php
// mount admin.settings.modules — acceso a los ajustes del módulo.
?>
<a href="router.php?view=rrss_ajustes" data-module-root="gestor_rrss"
   class="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-sm" hx-get="router.php?view=rrss_ajustes" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">
    <i data-lucide="share-2" class="w-4 h-4"></i>
    <span>Gestor de Redes Sociales</span>
</a>
