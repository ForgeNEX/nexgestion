<?php
/**
 * CORECONS · mount dashboard.widgets — KPIs de obra en el dashboard del core.
 * Autodefensivo: si las tablas del módulo no existen todavía, muestra vacío.
 */
require_once __DIR__ . '/../includes/ui.php';

$goW = ['obras' => 0, 'presupuestos' => 0, 'pipeline' => 0.0, 'desviadas' => 0];
try {
    $pdo = $GLOBALS['pdo'];
    $goW['obras']        = (int)$pdo->query("SELECT COUNT(*) FROM go_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetchColumn();
    $goW['presupuestos'] = (int)$pdo->query("SELECT COUNT(*) FROM go_presupuestos WHERE estado IN ('borrador','enviado')")->fetchColumn();
    $goW['pipeline']     = (float)$pdo->query("SELECT COALESCE(SUM(importe_estimado),0) FROM go_oportunidades WHERE estado = 'abierta'")->fetchColumn();
    require_once __DIR__ . '/../includes/engine.php';
    foreach ($pdo->query("SELECT * FROM go_obras WHERE estado IN ('planificacion','ejecucion','parada')") as $goObra) {
        if (go_desviacion_obra($pdo, $goObra)['estado'] === 'desviada') $goW['desviadas']++;
    }
} catch (Throwable $e) { /* módulo sin instalar: widget vacío */ }
?>
<div data-module-root="crm_gestion_obras" class="grid grid-cols-2 lg:grid-cols-4 gap-3">
  <?php foreach ([
      ['Obras activas',        $goW['obras'],                 'hard-hat',      'indigo',  'obras_proyectos'],
      ['Presupuestos vivos',   $goW['presupuestos'],          'calculator',    'blue',    'obras_presupuestos'],
      ['Oportunidades de venta', go_money($goW['pipeline']),  'trending-up',   'emerald', 'obras_pipeline'],
      ['Obras desviadas',      $goW['desviadas'],             'trending-down', $goW['desviadas'] ? 'red' : 'slate', 'obras_finanzas'],
  ] as [$goLbl, $goVal, $goIco, $goColor, $goView]):
      $goC = go_color_classes($goColor); ?>
  <a href="router.php?view=<?php echo $goView; ?>"
     hx-get="router.php?view=<?php echo $goView; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
     class="bg-white rounded-xl border border-slate-200 p-3.5 hover:border-indigo-300 hover:shadow-xs transition-all">
    <div class="flex items-start justify-between gap-1">
      <p class="text-[11px] text-slate-500 leading-tight"><?php echo s($goLbl); ?></p>
      <i data-lucide="<?php echo $goIco; ?>" class="w-3.5 h-3.5 <?php echo $goC['text']; ?> shrink-0"></i>
    </div>
    <p class="text-xl font-bold <?php echo $goC['text']; ?> mt-0.5"><?php echo $goVal; ?></p>
  </a>
  <?php endforeach; ?>
</div>
