<?php
/**
 * Grupo Huerta · mount dashboard.widgets — KPIs de obras de reforma en el dashboard del core.
 * Autodefensivo: si las tablas del módulo no existen todavía, muestra vacío.
 */
require_once __DIR__ . '/../includes/ui.php';

$hueW = ['obras' => 0, 'presupuestos' => 0, 'cobros' => 0.0, 'desviadas' => 0];
try {
    $pdo = $GLOBALS['pdo'];
    $hueW['obras']        = (int)$pdo->query("SELECT COUNT(*) FROM hue_obras WHERE estado IN ('planificacion','ejecucion','parada')")->fetchColumn();
    $hueW['presupuestos'] = (int)$pdo->query("SELECT COUNT(*) FROM hue_presupuestos WHERE estado IN ('borrador','enviado')")->fetchColumn();
    $hueW['cobros']       = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM hue_tesoreria WHERE tipo = 'cobro' AND estado IN ('previsto','vencido')")->fetchColumn();
    require_once __DIR__ . '/../includes/engine.php';
    foreach ($pdo->query("SELECT * FROM hue_obras WHERE estado IN ('planificacion','ejecucion','parada')") as $hueObra) {
        if (hue_desviacion_obra($pdo, $hueObra)['estado'] === 'desviada') $hueW['desviadas']++;
    }
} catch (Throwable $e) { /* módulo sin instalar: widget vacío */ }
?>
<div data-module-root="huerta_erp" class="grid grid-cols-2 lg:grid-cols-4 gap-3">
  <?php foreach ([
      ['Obras activas',        $hueW['obras'],                 'hard-hat',      'indigo',  'hue_proyectos'],
      ['Presupuestos vivos',   $hueW['presupuestos'],          'calculator',    'blue',    'hue_presupuestos'],
      ['Cobros pendientes',    hue_money($hueW['cobros']),     'wallet',        'emerald', 'hue_tesoreria'],
      ['Obras desviadas',      $hueW['desviadas'],             'trending-down', $hueW['desviadas'] ? 'red' : 'slate', 'hue_finanzas'],
  ] as [$hueLbl, $hueVal, $hueIco, $hueColor, $hueView]):
      $hueC = hue_color_classes($hueColor); ?>
  <a href="router.php?view=<?php echo $hueView; ?>"
     hx-get="router.php?view=<?php echo $hueView; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
     class="bg-white rounded-xl border border-slate-200 p-3.5 hover:border-indigo-300 hover:shadow-xs transition-all">
    <div class="flex items-start justify-between gap-1">
      <p class="text-[11px] text-slate-500 leading-tight"><?php echo s($hueLbl); ?></p>
      <i data-lucide="<?php echo $hueIco; ?>" class="w-3.5 h-3.5 <?php echo $hueC['text']; ?> shrink-0"></i>
    </div>
    <p class="text-xl font-bold <?php echo $hueC['text']; ?> mt-0.5"><?php echo $hueVal; ?></p>
  </a>
  <?php endforeach; ?>
</div>
