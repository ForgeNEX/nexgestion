<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/whatsapp_api.php';

$boot = wa_action_bootstrap(['wa_inbox.responder'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$conversacionId = (int) ($_POST['conversacion_id'] ?? 0);
$nombreFormulario = trim((string) ($_POST['nombre_formulario'] ?? ''));
$url = trim((string) ($_POST['url'] ?? ''));

if ($conversacionId <= 0) { return ['ok' => false, 'error' => 'Conversación no válida.']; }
if ($nombreFormulario === '') { return ['ok' => false, 'error' => 'Indica el nombre del formulario.']; }
if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) { return ['ok' => false, 'error' => 'Indica una URL válida.']; }

$stmt = $pdo->prepare('SELECT c.id, ct.telefono, ct.no_contactar
                        FROM wa_conversaciones c
                        INNER JOIN wa_contactos ct ON ct.id = c.contacto_id
                        WHERE c.id = :id');
$stmt->execute(['id' => $conversacionId]);
$conv = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$conv) { return ['ok' => false, 'error' => 'La conversación no existe.']; }

$ins = $pdo->prepare('INSERT INTO wa_formularios_enviados (conversacion_id, nombre_formulario, url, completado, creado_en)
                       VALUES (:c, :n, :u, 0, :now)');
$ins->execute(['c' => $conversacionId, 'n' => $nombreFormulario, 'u' => $url, 'now' => date('Y-m-d H:i:s')]);
$formularioId = (int) $pdo->lastInsertId();

$enviadoPorWhatsapp = false;
$errorEnvio = null;

if ((int) $conv['no_contactar'] === 1) {
    $errorEnvio = 'Este contacto ha solicitado no ser contactado; el formulario se registró pero no se envió por WhatsApp.';
} elseif (!wa_puede_enviar_ahora($pdo, $conversacionId)) {
    $errorEnvio = 'La ventana de 24h está cerrada; el formulario se registró pero no se envió por WhatsApp.';
} else {
    $texto = 'Te enviamos el formulario "' . $nombreFormulario . '": ' . $url;
    $userId = wa_current_user_id();
    $now = date('Y-m-d H:i:s');
    $insMsg = $pdo->prepare("INSERT INTO wa_mensajes (conversacion_id, direccion, tipo, contenido, estado, agente_id, creado_en)
                              VALUES (:c, 'out', 'text', :txt, 'sending', :ag, :now)");
    $insMsg->execute(['c' => $conversacionId, 'txt' => $texto, 'ag' => $userId ?: null, 'now' => $now]);
    $mensajeId = (int) $pdo->lastInsertId();

    $res = wa_api_send_text($pdo, (string) $conv['telefono'], $texto);
    if ($res['ok']) {
        $pdo->prepare("UPDATE wa_mensajes SET estado = 'sent', wa_message_id = :wamid WHERE id = :id")
            ->execute(['wamid' => $res['wa_message_id'], 'id' => $mensajeId]);
        wa_touch_conversacion($pdo, $conversacionId, 'out', 'text', $texto);
        $enviadoPorWhatsapp = true;
    } else {
        $pdo->prepare("UPDATE wa_mensajes SET estado = 'failed', error_motivo = :err WHERE id = :id")
            ->execute(['err' => (string) $res['error'], 'id' => $mensajeId]);
        $errorEnvio = 'El formulario se registró, pero no se pudo enviar por WhatsApp: ' . $res['error'];
    }
}

return [
    'ok' => true,
    'formulario_id' => $formularioId,
    'conversacion_id' => $conversacionId,
    'enviado_por_whatsapp' => $enviadoPorWhatsapp,
    'aviso' => $errorEnvio,
];
