<?php
/**
 * FLOTA · mount dashboard.widgets — KPIs del inventario en el dashboard del core.
 * Autodefensivo: si las tablas del módulo no existen todavía, muestra vacío.
 */
require_once __DIR__ . '/../includes/ui.php';

$flW = ['stock' => 0, 'disponibles' => 0, 'reservados' => 0, 'vendidos_mes' => 0, 'valor' => 0.0];
try {
    $pdo = $GLOBALS['pdo'];
    $flVendidoId   = (int)(fl_estado_by_clave('vendido')['id'] ?? 0);
    $flReservadoId = (int)(fl_estado_by_clave('reservado')['id'] ?? 0);
    $flDisponibleId= (int)(fl_estado_by_clave('disponible')['id'] ?? 0);
    $flBajaId      = (int)(fl_estado_by_clave('baja')['id'] ?? 0);
    $flW['stock']       = (int)$pdo->query("SELECT COUNT(*) FROM fl_vehiculos WHERE deleted_at IS NULL AND estado_id NOT IN ($flVendidoId, $flBajaId)")->fetchColumn();
    $flW['disponibles'] = (int)$pdo->query("SELECT COUNT(*) FROM fl_vehiculos WHERE deleted_at IS NULL AND estado_id = $flDisponibleId")->fetchColumn();
    $flW['reservados']  = (int)$pdo->query("SELECT COUNT(*) FROM fl_vehiculos WHERE deleted_at IS NULL AND estado_id = $flReservadoId")->fetchColumn();
    // Mes actual en hora local del negocio (fl_now), no el reloj del servidor de
    // BD: en UTC el «mes en curso» cambiaba a destiempo la última noche del mes.
    $flMes = fl_sql_month_expr($pdo, 'fecha_venta');
    $flStMes = $pdo->prepare("SELECT COUNT(*) FROM fl_vehiculos WHERE deleted_at IS NULL AND estado_id = $flVendidoId AND $flMes = ?");
    $flStMes->execute([fl_now('Y-m')]);
    $flW['vendidos_mes'] = (int)$flStMes->fetchColumn();
    $flW['valor']       = (float)$pdo->query("SELECT COALESCE(SUM(precio_venta),0) FROM fl_vehiculos WHERE deleted_at IS NULL AND estado_id NOT IN ($flVendidoId, $flBajaId)")->fetchColumn();
} catch (Throwable $e) { /* módulo sin instalar: widget vacío */ }
?>
<div data-module-root="flota" class="grid grid-cols-2 lg:grid-cols-4 gap-3">
  <?php foreach ([
      ['Vehículos en stock',   $flW['stock'],            'car',            'indigo',  'flota_panel'],
      ['Disponibles',          $flW['disponibles'],      'circle-check',   'emerald', 'flota_panel&estado_clave=disponible'],
      ['Reservados',           $flW['reservados'],       'bookmark',       'violet',  'flota_panel&estado_clave=reservado'],
      ['Valor del stock',      fl_money($flW['valor']),  'euro',           'blue',    'flota_panel'],
  ] as [$flLbl, $flVal, $flIco, $flColor, $flView]):
      $flC = fl_color_classes($flColor); ?>
  <a href="router.php?view=<?php echo $flView; ?>"
     hx-get="router.php?view=<?php echo $flView; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
     class="bg-white rounded-xl border border-slate-200 p-3.5 hover:border-indigo-300 hover:shadow-xs transition-all">
    <div class="flex items-start justify-between gap-1">
      <p class="text-[11px] text-slate-500 leading-tight"><?php echo s($flLbl); ?></p>
      <i data-lucide="<?php echo $flIco; ?>" class="w-3.5 h-3.5 <?php echo $flC['text']; ?> shrink-0"></i>
    </div>
    <p class="text-xl font-bold <?php echo $flC['text']; ?> mt-0.5"><?php echo $flVal; ?></p>
  </a>
  <?php endforeach; ?>
</div>
