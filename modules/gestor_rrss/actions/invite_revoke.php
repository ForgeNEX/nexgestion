<?php
// gestor_rrss/actions/invite_revoke.php — Revoca una invitación activa de la
// marca activa (el enlace público deja de funcionar).

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_cuentas', 'permission' => 'rrss_cuentas.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/socialapi.php';

$pdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : ($pdo ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }

    $inviteId = (int) ($_POST['invite_id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM gr_invitaciones WHERE id = ?');
    $st->execute([$inviteId]);
    $inv = $st->fetch(PDO::FETCH_ASSOC);
    if (!$inv || (int) $inv['marca_id'] !== (int) $marca['id']) {
        return ['ok' => false, 'error' => 'Invitación no encontrada en la marca activa.'];
    }
    if ($inv['estado'] !== 'activa') {
        return ['ok' => false, 'error' => 'Solo se pueden revocar invitaciones activas.'];
    }

    $pdo->prepare("UPDATE gr_invitaciones SET estado = 'revocada' WHERE id = ?")->execute([$inviteId]);

    return ['ok' => true, 'message' => 'Invitación revocada: el enlace ya no funciona.', 'invite_id' => $inviteId];
} catch (Throwable $e) {
    error_log('[gestor_rrss invite_revoke] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo revocar la invitación: ' . $e->getMessage()];
}
