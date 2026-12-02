<?php
/**
 * Proyectos · mount sidebar.main — entrada principal del módulo en el sidebar
 * staff del core. El preview de /workspace usa su propio sidebar en router.php.
 */
$pjSidebarItems = [
    ['proyectos_dashboard',  'layout-dashboard', 'Dashboard'],
    ['proyectos_roadmap',    'map',              'Hoja de ruta'],
    ['proyectos_equipo',     'users',            'Equipo'],
    ['proyectos_plantillas', 'copy',             'Plantillas'],
    ['proyectos_ia',         'sparkles',         'Generador IA'],
];
?>
<div data-module-root="proyectos">
  <p class="px-2 pb-1 text-[10px] uppercase tracking-wider opacity-60">Proyectos</p>
  <?php foreach ($pjSidebarItems as [$pjV, $pjIco, $pjLbl]): ?>
  <a href="admin.php?view=<?php echo $pjV; ?>"
     hx-get="router.php?view=<?php echo $pjV; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=<?php echo $pjV; ?>"
     class="nav-link flex items-center gap-2.5 px-2.5 py-1.5 rounded-md text-[12.5px] transition-colors">
    <i data-lucide="<?php echo $pjIco; ?>" class="w-4 h-4 shrink-0"></i><?php echo s($pjLbl); ?>
  </a>
  <?php endforeach; ?>
</div>
