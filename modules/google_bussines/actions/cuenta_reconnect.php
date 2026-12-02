<?php
/**
 * GOOGLE BUSINESS · cuenta_reconnect — renueva la autorización de una conexión.
 * SIMULA el flujo OAuth (sin APIs reales en preview): token_expira pasa a
 * +60 días, estado → 'conectada' y se registra en gb_sync_log (tipo reconnect).
 * En producción, este es el punto de enchufe para relanzar el consentimiento
 * OAuth real de Google Business Profile.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_cuentas.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$cuenta = gb_cuenta($id);
if (!$cuenta) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La conexión no existe o fue eliminada.']);
}
if ($cuenta['metodo'] === 'manual') {
    return gb_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Las conexiones manuales no usan token: no hay nada que reconectar.']);
}

$now         = date('Y-m-d H:i:s');
$tokenExpira = date('Y-m-d H:i:s', strtotime('+60 days'));

$pdo->prepare("UPDATE gb_cuentas SET estado = 'conectada', token_expira = ?, updated_at = ? WHERE id = ?")
    ->execute([$tokenExpira, $now, $id]);
$pdo->prepare('INSERT INTO gb_sync_log (cuenta_id, fecha, tipo, resultado, detalle) VALUES (?,?,?,?,?)')
    ->execute([$id, $now, 'reconnect', 'ok',
               'Token renovado (OAuth simulado). Nueva caducidad: ' . gb_date_es($tokenExpira) . '.']);

return gb_action_respond([
    'ok'  => true,
    'id'  => $id,
    'msg' => 'Conexión «' . $cuenta['nombre'] . '» re-autorizada. Token válido hasta ' . gb_date_es($tokenExpira) . '.',
]);
