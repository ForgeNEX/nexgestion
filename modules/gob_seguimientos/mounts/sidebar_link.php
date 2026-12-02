<?php
/**
 * NEX Obras · gob_seguimientos — mount sidebar.main: enlace al pipeline
 * comercial (kanban de oportunidades + leads + etapas).
 */
?>
<a href="admin.php?view=gobs_pipeline"
   hx-get="router.php?view=gobs_pipeline"
   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gobs_pipeline"
   class="flex items-center gap-2.5 px-2.5 py-2 rounded-md text-[13px] text-white/70 hover:text-white hover:bg-white/10 transition-colors"
   data-module-root="gob_seguimientos">
  <i data-lucide="kanban" class="w-4 h-4 shrink-0"></i>
  Seguimientos
</a>
