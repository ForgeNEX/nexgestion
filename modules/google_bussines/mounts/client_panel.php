<?php
/**
 * GOOGLE BUSINESS · mount clients.detail.tabs — fichas de Google del cliente
 * en su perfil del CRM: completitud, valoración y reseñas pendientes.
 */
require_once __DIR__ . '/../includes/ui.php';

$gbCliId = (int)($module_mount_client_id ?? $clientId ?? $client_id ?? $_GET['client_id'] ?? 0);
$gbFichas = [];
if ($gbCliId > 0) {
    try {
        $pdo = $GLOBALS['pdo'];
        $st = $pdo->prepare('SELECT l.*,
                                    (SELECT AVG(r.rating) FROM gb_reviews r WHERE r.listing_id = l.id) AS rating_medio,
                                    (SELECT COUNT(*) FROM gb_reviews r WHERE r.listing_id = l.id AND r.respondida = 0) AS pendientes
                             FROM gb_listings l
                             WHERE l.cliente_id = ? AND l.deleted_at IS NULL
                             ORDER BY l.nombre LIMIT 8');
        $st->execute([$gbCliId]);
        $gbFichas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { /* módulo sin instalar */ }
}
?>
<div data-module-root="google_bussines" class="bg-white rounded-xl border border-slate-200 overflow-hidden">
  <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
    <p class="text-[12px] font-semibold text-slate-800 flex items-center gap-1.5">
      <i data-lucide="map-pin" class="w-3.5 h-3.5 text-indigo-500"></i> Fichas de Google del cliente
    </p>
    <a href="router.php?view=gb_listings" hx-get="router.php?view=gb_listings" hx-target="#main-content"
       hx-swap="innerHTML" hx-push-url="true" class="text-[11px] text-indigo-600 hover:underline">Ver todas</a>
  </div>
  <div class="p-3.5 space-y-2">
    <?php if (!$gbFichas): ?>
      <p class="text-[12px] text-slate-400">Este cliente no tiene fichas de Google vinculadas.</p>
    <?php else: foreach ($gbFichas as $gbF): ?>
      <a href="router.php?view=gb_listing&id=<?php echo (int)$gbF['id']; ?>"
         hx-get="router.php?view=gb_listing&id=<?php echo (int)$gbF['id']; ?>" hx-target="#main-content"
         hx-swap="innerHTML" hx-push-url="true"
         class="flex items-center justify-between gap-3 px-2.5 py-2 rounded-lg border border-slate-100 hover:border-indigo-200 transition-colors">
        <div class="min-w-0">
          <p class="text-[12.5px] font-medium text-slate-800 truncate"><?php echo s($gbF['nombre']); ?></p>
          <p class="text-[11px] text-slate-500 truncate"><?php echo s($gbF['categoria_principal'] ?: '—'); ?></p>
        </div>
        <div class="flex items-center gap-3 shrink-0">
          <?php if ($gbF['rating_medio'] !== null): ?>
            <span class="text-[11.5px] font-semibold text-amber-600"><?php echo number_format((float)$gbF['rating_medio'], 1, ',', '.'); ?> ★</span>
          <?php endif; ?>
          <?php if ((int)$gbF['pendientes'] > 0): ?>
            <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?>"><?php echo (int)$gbF['pendientes']; ?> sin resp.</span>
          <?php endif; ?>
          <?php echo gb_completitud_bar((int)$gbF['completitud']); ?>
        </div>
      </a>
    <?php endforeach; endif; ?>
  </div>
</div>
