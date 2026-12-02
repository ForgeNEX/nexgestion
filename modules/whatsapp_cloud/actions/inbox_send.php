<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/whatsapp_api.php';

$boot = wa_action_bootstrap(['wa_inbox.responder'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$conversacionId = (int) ($_POST['conversacion_id'] ?? 0);
$texto = trim((string) ($_POST['texto'] ?? ''));

if ($conversacionId <= 0) { return ['ok' => false, 'error' => 'Conversación no válida.']; }
if ($texto === '') { return ['ok' => false, 'error' => 'Escribe un mensaje antes de enviar.']; }

$userId = wa_current_user_id();
$agentName = (string) ($GLOBALS['current_user']['name'] ?? '');
return wa_send_text_from_conversation($pdo, $conversacionId, $texto, $userId ?: null, $agentName);
