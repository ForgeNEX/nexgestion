<?php
/**
 * CAPTACIÓN · mount dashboard.widgets — pipeline de captación en el dashboard
 * del core. Autodefensivo: si las tablas aún no existen, el widget sale vacío.
 */
require_once __DIR__ . '/../includes/ui.php';

$cvW = ['activas' => 0, 'nuevas_mes' => 0, 'compradas_mes' => 0, 'importe_mes' => 0.0, 'sin_contacto' => 0, 'por_archivar' => 0];
try {
    $pdo = $GLOBALS['pdo'];
    $mes = cv_now('Y-m');
    $mesExpr = cv_sql_month_expr($pdo, 'created_at');

    $cvW['activas'] = (int)$pdo->query("SELECT COUNT(*) FROM cv_captaciones
                                        WHERE deleted_at IS NULL AND archivado_en IS NULL
                                          AND estado NOT IN ('comprada','rechazada')")->fetchColumn();

    $st = $pdo->prepare("SELECT COUNT(*) FROM cv_captaciones WHERE deleted_at IS NULL AND $mesExpr = ?");
    $st->execute([$mes]);
    $cvW['nuevas_mes'] = (int)$st->fetchColumn();

    $st = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(precio_final),0) FROM cv_captaciones
                         WHERE deleted_at IS NULL AND estado = 'comprada' AND " . cv_sql_month_expr($pdo, 'updated_at') . ' = ?');
    $st->execute([$mes]);
    $fila = $st->fetch(PDO::FETCH_NUM) ?: [0, 0];
    $cvW['compradas_mes'] = (int)$fila[0];
    $cvW['importe_mes']   = (float)$fila[1];

    // «Sin contacto» y «por archivar» se calculan en PHP: el umbral de archivado
    // depende del estado y de los ajustes, no de una expresión SQL fija.
    $filas = $pdo->query("SELECT * FROM cv_captaciones
                          WHERE deleted_at IS NULL AND archivado_en IS NULL
                            AND estado NOT IN ('comprada','rechazada')")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $limiteContacto = max(1, (int)cv_setting_get('cv_dias_sin_contacto_tarea', 7));
    $preaviso = max(0, (int)cv_setting_get('cv_archivo_preaviso_dias', 3));
    foreach ($filas as $c) {
        $sin = cv_dias_sin_contacto($c);
        if ($sin === null || $sin > $limiteContacto) $cvW['sin_contacto']++;
        $restan = cv_dias_para_archivo($c);
        if ($restan !== null && $restan <= $preaviso) $cvW['por_archivar']++;
    }
} catch (Throwable $e) { /* módulo sin instalar: widget vacío */ }

// ── Tarjetas v1.5.0, degradables por separado: si las tablas nuevas aún no
//    existen (BD sin migrar), la tarjeta muestra 0 y el resto del widget vive.
$cvW['seg_hoy'] = 0; $cvW['seg_venc'] = 0;
try {
    $pdo   = $GLOBALS['pdo'];
    $cvHoy0 = cv_today() . ' 00:00:00';
    $cvHoy1 = cv_today() . ' 23:59:59';
    $cvBase = "SELECT COUNT(*) FROM cv_seguimientos s JOIN cv_captaciones c ON c.id = s.captacion_id
               WHERE s.estado = 'pendiente' AND c.deleted_at IS NULL AND c.archivado_en IS NULL";
    $st = $pdo->prepare($cvBase . ' AND s.fecha_prevista >= ? AND s.fecha_prevista <= ?');
    $st->execute([$cvHoy0, $cvHoy1]);
    $cvW['seg_hoy'] = (int)$st->fetchColumn();
    $st = $pdo->prepare($cvBase . ' AND s.fecha_prevista < ?');
    $st->execute([$cvHoy0]);
    $cvW['seg_venc'] = (int)$st->fetchColumn();
} catch (Throwable $e) { /* cv_seguimientos aún sin crear */ }

$cvW['bajadas_7d'] = 0;
try {
    $pdo = $GLOBALS['pdo'];
    // Fecha límite calculada en PHP, no con funciones de fecha del motor SQL (portabilidad).
    $cvDesde7 = date('Y-m-d', (strtotime(cv_now()) ?: time()) - 7 * 86400) . ' 00:00:00';
    $st = $pdo->prepare("SELECT COUNT(*) FROM cv_anuncio_eventos e
                         JOIN cv_captaciones c ON c.id = e.captacion_id
                         WHERE e.tipo = 'precio_baja' AND c.deleted_at IS NULL AND e.created_at >= ?");
    $st->execute([$cvDesde7]);
    $cvW['bajadas_7d'] = (int)$st->fetchColumn();
} catch (Throwable $e) { /* cv_anuncio_eventos aún sin crear */ }
?>
<div data-module-root="captacion_vehiculos" class="grid grid-cols-2 lg:grid-cols-3 gap-3">
  <?php foreach ([
      ['Captaciones activas',  (string)$cvW['activas'],                'crosshair',    'indigo',  'capt_panel'],
      ['Nuevas este mes',      (string)$cvW['nuevas_mes'],             'sparkles',     'sky',     'capt_panel&periodo=mes'],
      ['Compradas este mes',   $cvW['compradas_mes'] . ' · ' . cv_money($cvW['importe_mes']), 'check-circle-2', 'emerald', 'capt_panel&estado=comprada'],
      ['A punto de archivarse',(string)$cvW['por_archivar'],           'alarm-clock',  'amber',   'capt_panel&por_archivar=1'],
      ['Seguimientos hoy · vencidos', $cvW['seg_hoy'] . ' · ' . $cvW['seg_venc'], 'calendar-clock', $cvW['seg_venc'] > 0 ? 'red' : 'violet', 'capt_dashboard'],
      ['Bajadas de precio (7 días)', (string)$cvW['bajadas_7d'],       'trending-down', 'teal',   'capt_dashboard'],
  ] as [$cvLbl, $cvVal, $cvIco, $cvColor, $cvView]):
      $cvC = cv_color_classes($cvColor); ?>
  <a href="router.php?view=<?php echo $cvView; ?>"
     hx-get="router.php?view=<?php echo $cvView; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
     class="bg-white rounded-xl border border-slate-200 p-3.5 hover:border-indigo-300 hover:shadow-xs transition-all">
    <div class="flex items-start justify-between gap-1">
      <p class="text-[11px] text-slate-500 leading-tight"><?php echo s($cvLbl); ?></p>
      <i data-lucide="<?php echo $cvIco; ?>" class="w-3.5 h-3.5 <?php echo $cvC['text']; ?> shrink-0"></i>
    </div>
    <p class="text-xl font-bold <?php echo $cvC['text']; ?> mt-0.5"><?php echo s($cvVal); ?></p>
  </a>
  <?php endforeach; ?>
</div>
