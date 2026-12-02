<?php
// gestor_rrss/actions/cuenta_reconnect.php — Reconecta una cuenta expirada de
// la marca activa (renueva el token simulado +60 días).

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
    if ($cuenta['estado'] !== 'expirada') {
        return ['ok' => false, 'error' => 'Solo se pueden reconectar cuentas con el token expirado.'];
    }

    gr_api_connect_url($pdo, $marca, (string) $cuenta['plataforma']); // flujo OAuth simulado

    $pdo->prepare("UPDATE gr_cuentas SET estado = 'conectada', connected_at = ?, expires_at = ? WHERE id = ?")
        ->execute([date('Y-m-d H:i:s'), date('Y-m-d H:i:s', strtotime('+60 days')), $cuentaId]);

    gr_evento($pdo, 'cuenta.conectada', (int) $marca['id'],
              'Cuenta reconectada: ' . ($cuenta['handle'] ?? $cuenta['plataforma']),
              ['plataforma' => $cuenta['plataforma'], 'handle' => $cuenta['handle'], 'reconexion' => true],
              $cuentaId, 'cuenta', $cuentaId);

    return ['ok' => true, 'message' => 'Cuenta reconectada: token renovado 60 días.', 'cuenta_id' => $cuentaId];
} catch (Throwable $e) {
    error_log('[gestor_rrss cuenta_reconnect] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo reconectar la cuenta: ' . $e->getMessage()];
}
