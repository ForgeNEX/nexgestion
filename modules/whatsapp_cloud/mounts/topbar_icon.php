<?php
/**
 * mount topbar.icons — icono de burbuja de chat con badge de no leídos
 * (conversaciones visibles para el agente actual, ver wa_visibility_sql).
 * Defensivo: si $pdo o el usuario no están disponibles, no pinta nada.
 */

if (!isset($pdo) || !($pdo instanceof PDO)) { return; }

require_once __DIR__ . '/../includes/helpers.php';

$waNoLeidos = 0;
try {
    $waUserId = wa_current_user_id();
    $waVis = wa_visibility_sql($pdo, $waUserId, 'c');
    $sql = "SELECT COALESCE(SUM(c.no_leidos), 0) FROM wa_conversaciones c
            WHERE c.archivada = 0 AND {$waVis['sql']}";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($waVis['params']);
    $waNoLeidos = (int) $stmt->fetchColumn();
} catch (Throwable $e) {
    $waNoLeidos = 0;
}
?>
<a href="router.php?view=wa_inbox"
   hx-get="router.php?view=wa_inbox"
   hx-target="#main-content"
   hx-swap="innerHTML"
   hx-push-url="true"
   class="relative inline-flex p-2 text-secondary hover:text-tertiary transition-all"
   title="WhatsApp">
    <i data-lucide="message-circle" style="width:20px;height:20px"></i>
    <?php if ($waNoLeidos > 0): ?>
        <span style="position:absolute;top:2px;right:2px;min-width:16px;height:16px;padding:0 4px;
                     border-radius:9px;background:#25D366;color:#fff;font-size:10px;line-height:16px;
                     text-align:center;font-weight:600">
            <?= $waNoLeidos > 99 ? '99+' : $waNoLeidos ?>
        </span>
    <?php endif; ?>
</a>
