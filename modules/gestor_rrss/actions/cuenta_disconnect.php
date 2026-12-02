<?php
// gestor_rrss/actions/cuenta_disconnect.php — Desconecta una cuenta de la
// marca activa (deja de sincronizarse; la fila se conserva para reactivarla).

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

    $cuentaId = (int) ($_POST['cuenta_id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM gr_cuentas WHERE id = ?');
    $st->execute([$cuentaId]);
    $cuenta = $st->fetch(PDO::FETCH_ASSOC);
    if (!$cuenta || (int) $cuenta['marca_id'] !== (int) $marca['id']) {
        return ['ok' => false, 'error' => 'Cuenta no encontrada en la marca activa.'];
    }
    if ($cuenta['estado'] === 'desconectada') {
        return ['ok' => false, 'error' => 'La cuenta ya está desconectada.'];
    }

    $pdo->prepare("UPDATE gr_cuentas SET estado = 'desconectada', expires_at = NULL WHERE id = ?")
        ->execute([$cuentaId]);

    gr_evento($pdo, 'cuenta.desconectada', (int) $marca['id'],
              'Cuenta desconectada: ' . ($cuenta['handle'] ?? $cuenta['plataforma']),
              ['plataforma' => $cuenta['plataforma'], 'handle' => $cuenta['handle']],
              $cuentaId, 'cuenta', $cuentaId);

    return ['ok' => true, 'message' => 'Cuenta desconectada.', 'cuenta_id' => $cuentaId];
} catch (Throwable $e) {
    error_log('[gestor_rrss cuenta_disconnect] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo desconectar la cuenta: ' . $e->getMessage()];
}
