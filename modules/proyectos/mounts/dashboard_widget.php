<?php
/**
 * Proyectos · mount dashboard.widgets — resumen compacto de salud de proyectos
 * en el dashboard del core. Autodefensivo si el módulo no está instalado.
 */
require_once __DIR__ . '/../includes/ui.php';

$pjW = ['activos' => 0, 'rojos' => 0, 'hitos7' => 0, 'vencidas' => 0];
try {
    $pdo = $GLOBALS['pdo'];
    $pjHoy  = (new DateTime())->format('Y-m-d');
    $pjMas7 = (new DateTime('+7 days'))->format('Y-m-d');
    $pjW['activos'] = (int)$pdo->query("SELECT COUNT(*) FROM pj_proyectos WHERE fase != 'cerrado' AND archivado = 0")->fetchColumn();
    $pjW['rojos']   = (int)$pdo->query("SELECT COUNT(*) FROM pj_proyectos WHERE fase != 'cerrado' AND archivado = 0 AND salud = 'rojo'")->fetchColumn();
    $st = $pdo->prepare("SELECT COUNT(*) FROM pj_hitos h JOIN pj_proyectos p ON p.id = h.proyecto_id
                         WHERE p.archivado = 0 AND h.estado IN ('pendiente','en_curso') AND h.fecha_objetivo BETWEEN ? AND ?");
    $st->execute([$pjHoy, $pjMas7]);
    $pjW['hitos7'] = (int)$st->fetchColumn();
    $st = $pdo->prepare("SELECT COUNT(*) FROM pj_tareas t JOIN pj_proyectos p ON p.id = t.proyecto_id
                         WHERE p.archivado = 0 AND t.estado != 'hecho' AND t.fecha_limite IS NOT NULL AND t.fecha_limite < ?");
    $st->execute([$pjHoy]);
    $pjW['vencidas'] = (int)$st->fetchColumn();
} catch (Throwable $e) { /* módulo sin instalar: widget vacío */ }
?>
<div data-module-root="proyectos" class="grid grid-cols-2 lg:grid-cols-4 gap-3">
  <?php foreach ([
      ['Proyectos activos',  $pjW['activos'],  'kanban-square',  'indigo',                              'proyectos_roadmap'],
      ['En rojo',            $pjW['rojos'],    'siren',          $pjW['rojos'] ? 'red' : 'slate',       'proyectos_dashboard'],
      ['Hitos ≤ 7 días',     $pjW['hitos7'],   'flag',           $pjW['hitos7'] ? 'amber' : 'slate',    'proyectos_dashboard'],
      ['Tareas vencidas',    $pjW['vencidas'], 'alarm-clock-off', $pjW['vencidas'] ? 'red' : 'emerald', 'proyectos_dashboard'],
  ] as [$pjLbl, $pjVal, $pjIco, $pjColor, $pjView]):
      $pjC = pj_color_classes($pjColor); ?>
  <a href="router.php?view=<?php echo $pjView; ?>"
     hx-get="router.php?view=<?php echo $pjView; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
     class="bg-white rounded-xl border border-slate-200 p-3.5 hover:border-indigo-300 hover:shadow-xs transition-all">
    <div class="flex items-start justify-between gap-1">
      <p class="text-[11px] text-slate-500 leading-tight"><?php echo s($pjLbl); ?></p>
      <i data-lucide="<?php echo $pjIco; ?>" class="w-3.5 h-3.5 <?php echo $pjC['text']; ?> shrink-0"></i>
    </div>
    <p class="text-xl font-bold <?php echo $pjC['text']; ?> mt-0.5"><?php echo $pjVal; ?></p>
  </a>
  <?php endforeach; ?>
</div>
