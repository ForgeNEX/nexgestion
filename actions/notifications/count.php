<?php
/**
 * Devuelve el badge de notificaciones no leídas (HTML parcial para HTMX).
 * Responde al trigger SSE "notification" desde admin.php.
 */
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/helpers.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/src/Notifications/core_activity_notifications.php';

$user = auth_get_current_user($pdo);
if (!$user) {
    exit;
}

$userId = (int) ($user['id'] ?? 0);
$count  = 0;

try {
    $purgeThrottleKey = 'notifications:purge-orphans:' . $userId;
    $shouldPurgeOrphans = true;
    try {
        if (app_cache()->get($purgeThrottleKey) !== null) {
            $shouldPurgeOrphans = false;
        } else {
            app_cache()->set($purgeThrottleKey, 1, 60);
        }
    } catch (Throwable) {
        // Si la cache no está disponible, mantener la limpieza como fallback.
    }
    if ($shouldPurgeOrphans) {
        core_notif_purge_orphans($pdo, $userId, date('Y-m-d H:i:s', time() - (3 * 24 * 60 * 60)));
    }
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM notifications
        WHERE (user_id = :uid OR user_id IS NULL)
          AND is_read = 0
    ");
    $stmt->execute([':uid' => $userId]);
    $count = (int) $stmt->fetchColumn();
} catch (\Throwable $e) {
    // Silencioso — devuelve badge vacío
}
?>
<span id="notif-count-badge"
      hx-get="<?php echo s(app_path('actions/notifications/count.php')); ?>"
      hx-trigger="sse:notification"
      hx-target="this"
      hx-swap="outerHTML"
      <?php if ($count > 0): ?>
      class="absolute -top-0.5 -right-0.5 min-w-[16px] h-4 px-1 inline-flex items-center justify-center rounded-full bg-tertiary text-white text-[9px] font-bold"
      <?php endif; ?>
><?php echo $count > 0 ? (int) min($count, 99) : ''; ?></span>
