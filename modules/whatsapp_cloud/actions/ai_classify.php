<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ai_helper.php';

$boot = wa_action_bootstrap(['wa_inbox.gestionar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$conversacionId = (int) ($_POST['conversacion_id'] ?? 0);
if ($conversacionId <= 0) { return ['ok' => false, 'error' => 'Conversación no válida.']; }

$res = wa_ai_clasificar_y_guardar($pdo, $conversacionId);
if (!$res['ok']) { return ['ok' => false, 'error' => $res['error']]; }

return [
    'ok' => true,
    'conversacion_id' => $conversacionId,
    'intencion' => $res['intencion'],
    'sentimiento' => $res['sentimiento'],
    'urgente' => $res['urgente'],
    'etiqueta_aplicada' => $res['etiqueta_aplicada'],
];
