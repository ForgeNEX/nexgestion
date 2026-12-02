<?php
/**
 * GOOGLE BUSINESS · mount dashboard.widgets — KPIs de las fichas de Google en
 * el dashboard del core. Autodefensivo: si las tablas no existen, vacío.
 */
require_once __DIR__ . '/../includes/ui.php';

$gbW = ['fichas' => 0, 'completitud' => 0, 'sin_responder' => 0, 'rating' => null, 'tareas' => 0];
try {
    $pdo = $GLOBALS['pdo'];
    $gbW['fichas']        = (int)$pdo->query('SELECT COUNT(*) FROM gb_listings WHERE deleted_at IS NULL')->fetchColumn();
    $gbW['completitud']   = (int)round((float)$pdo->query('SELECT AVG(completitud) FROM gb_listings WHERE deleted_at IS NULL')->fetchColumn());
    $gbW['sin_responder'] = (int)$pdo->query('SELECT COUNT(*) FROM gb_reviews WHERE respondida = 0')->fetchColumn();
    $gbRat = $pdo->query('SELECT AVG(rating) FROM gb_reviews')->fetchColumn();
    $gbW['rating']        = $gbRat !== false && $gbRat !== null ? round((float)$gbRat, 1) : null;
    $gbW['tareas']        = (int)$pdo->query("SELECT COUNT(*) FROM gb_tareas WHERE estado = 'pendiente'")->fetchColumn();
} catch (Throwable $e) { /* módulo sin instalar: widget vacío */ }
?>
<div data-module-root="google_bussines" class="grid grid-cols-2 lg:grid-cols-4 gap-3">
  <?php foreach ([
      ['Fichas de Google',       $gbW['fichas'],                                             'map-pin',        'indigo',  'gb_listings'],
      ['Completitud media',      $gbW['completitud'] . '%',                                  'gauge',          'emerald', 'gb_listings'],
      ['Reseñas sin responder',  $gbW['sin_responder'],                                      'message-square', 'amber',   'gb_reviews'],
      ['Valoración media',       $gbW['rating'] !== null ? number_format($gbW['rating'], 1, ',', '.') . ' ★' : '—', 'star', 'orange', 'gb_reviews'],
  ] as [$gbLbl, $gbVal, $gbIco, $gbColor, $gbView]):
      $gbC = gb_color_classes($gbColor); ?>
  <a href="router.php?view=<?php echo $gbView; ?>"
     hx-get="router.php?view=<?php echo $gbView; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
     class="bg-white rounded-xl border border-slate-200 p-3.5 hover:border-indigo-300 hover:shadow-xs transition-all">
    <div class="flex items-start justify-between gap-1">
      <p class="text-[11px] text-slate-500 leading-tight"><?php echo s($gbLbl); ?></p>
      <i data-lucide="<?php echo $gbIco; ?>" class="w-3.5 h-3.5 <?php echo $gbC['text']; ?> shrink-0"></i>
    </div>
    <p class="text-xl font-bold <?php echo $gbC['text']; ?> mt-0.5"><?php echo $gbVal; ?></p>
  </a>
  <?php endforeach; ?>
</div>
