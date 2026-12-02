<?php
/**
 * BLOG · Enlace del sidebar (mount point sidebar.main).
 */
?>
<a href="admin.php?view=blog_panel"
   hx-get="router.php?view=blog_panel"
   hx-target="#main-content"
   hx-swap="innerHTML"
   hx-push-url="admin.php?view=blog_panel"
   class="nav-link flex items-center gap-2.5 px-2.5 py-2 rounded-md text-[13px] text-white/70 hover:text-white hover:bg-white/10 transition-colors">
  <i data-lucide="newspaper" class="w-4 h-4 shrink-0"></i>
  Blogs
</a>
