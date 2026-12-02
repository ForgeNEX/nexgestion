<?php
/**
 * BLOG · mount dashboard.widgets — KPIs del módulo en el dashboard del core.
 * Autodefensivo: si las tablas no existen todavía, muestra ceros.
 */
require_once __DIR__ . '/../includes/helpers.php';

$bgW = ['blogs' => 0, 'posts' => 0, 'likes30' => 0, 'views30' => 0];
try {
    $pdo = $GLOBALS['pdo'];
    $bgW['blogs'] = (int)$pdo->query("SELECT COUNT(*) FROM blog_blogs WHERE status = 'active'")->fetchColumn();
    $bgW['posts'] = (int)$pdo->query("SELECT COUNT(*) FROM blog_posts WHERE status = 'published'")->fetchColumn();
    $bgW['likes30'] = (int)$pdo->query("SELECT COUNT(*) FROM blog_events WHERE type = 'like' AND created_at >= " . bg_sql_days_ago(30, $pdo) . "")->fetchColumn();
    $bgW['views30'] = (int)$pdo->query("SELECT COUNT(*) FROM blog_events WHERE type = 'view' AND created_at >= " . bg_sql_days_ago(30, $pdo) . "")->fetchColumn();
} catch (Throwable $e) { /* módulo sin instalar: widget vacío */ }
?>
<div data-module-root="blog" class="grid grid-cols-2 lg:grid-cols-4 gap-3">
  <?php foreach ([
      ['Blogs activos',      $bgW['blogs'],   'newspaper',   'text-tertiary', 'blog_panel'],
      ['Posts publicados',   $bgW['posts'],   'file-text',   'text-success',  'blog_panel'],
      ['Likes (30 días)',    $bgW['likes30'], 'heart',       'text-danger',   'blog_stats'],
      ['Vistas (30 días)',   $bgW['views30'], 'eye',         'text-info',     'blog_stats'],
  ] as [$bgLbl, $bgVal, $bgIco, $bgCls, $bgView]): ?>
  <a href="router.php?view=<?php echo $bgView; ?>"
     hx-get="router.php?view=<?php echo $bgView; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
     class="bg-surface rounded-xl border border-secondary/15 p-3.5 hover:border-tertiary/40 hover:shadow-xs transition-all">
    <div class="flex items-start justify-between gap-1">
      <p class="text-[11px] text-secondary leading-tight"><?php echo s($bgLbl); ?></p>
      <i data-lucide="<?php echo $bgIco; ?>" class="w-3.5 h-3.5 <?php echo $bgCls; ?> shrink-0"></i>
    </div>
    <p class="text-xl font-bold <?php echo $bgCls; ?> mt-0.5"><?php echo (int)$bgVal; ?></p>
  </a>
  <?php endforeach; ?>
</div>
