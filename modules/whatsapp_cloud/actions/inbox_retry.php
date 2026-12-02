<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/whatsapp_api.php';

$boot = wa_action_bootstrap(['wa_inbox.responder'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$mensajeId = (int) ($_POST['mensaje_id'] ?? 0);
if ($mensajeId <= 0) { return ['ok' => false, 'error' => 'Mensaje no válido.']; }

$stmt = $pdo->prepare('SELECT m.id, m.conversacion_id, m.direccion, m.tipo, m.contenido, m.estado, ct.telefono, ct.no_contactar
                        FROM wa_mensajes m
                        INNER JOIN wa_conversaciones c ON c.id = m.conversacion_id
                        INNER JOIN wa_contactos ct ON ct.id = c.contacto_id
                        WHERE m.id = :id');
$stmt->execute(['id' => $mensajeId]);
$m = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$m) { return ['ok' => false, 'error' => 'El mensaje no existe.']; }
if ($m['direccion'] !== 'out' || $m['estado'] !== 'failed') {
    return ['ok' => false, 'error' => 'Solo se pueden reintentar mensajes salientes fallidos.'];
}
if ((int) $m['no_contactar'] === 1) {
    return ['ok' => false, 'error' => 'Este contacto ha solicitado no ser contactado.'];
}
$conversacionId = (int) $m['conversacion_id'];
if (!wa_puede_enviar_ahora($pdo, $conversacionId)) {
    return ['ok' => false, 'error' => 'La ventana de 24h para responder a este contacto está cerrada.'];
}

$pdo->prepare("UPDATE wa_mensajes SET estado = 'sending', error_motivo = NULL WHERE id = :id")->execute(['id' => $mensajeId]);

$texto = (string) $m['contenido'];
$res = wa_api_send_text($pdo, (string) $m['telefono'], $texto);

if ($res['ok']) {
    $pdo->prepare("UPDATE wa_mensajes SET estado = 'sent', wa_message_id = :wamid, error_motivo = NULL WHERE id = :id")
        ->execute(['wamid' => $res['wa_message_id'], 'id' => $mensajeId]);
    wa_touch_conversacion($pdo, $conversacionId, 'out', (string) $m['tipo'], $texto);
    return ['ok' => true, 'mensaje' => [
        'id' => $mensajeId, 'estado' => 'sent', 'wa_message_id' => $res['wa_message_id'], 'error_motivo' => null,
    ]];
}

$pdo->prepare("UPDATE wa_mensajes SET estado = 'failed', error_motivo = :err WHERE id = :id")
    ->execute(['err' => (string) $res['error'], 'id' => $mensajeId]);

return ['ok' => false, 'error' => (string) $res['error'], 'mensaje' => [
    'id' => $mensajeId, 'estado' => 'failed', 'error_motivo' => (string) $res['error'],
]];
