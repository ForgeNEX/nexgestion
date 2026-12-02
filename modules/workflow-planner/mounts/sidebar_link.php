<?php
/**
 * Mount: sidebar_link
 * Enlace en la barra lateral principal.
 */
?>
<a href="admin.php?view=workflow_planner_canvas"
   class="nav-link" 
   hx-get="router.php?view=workflow_planner_canvas" 
   hx-target="#main-content"
   hx-swap="innerHTML"
   hx-push-url="admin.php?view=workflow_planner_canvas">
    <span class="icon">🗺️</span>
    <span class="title">Workflow Planner</span>
</a>
