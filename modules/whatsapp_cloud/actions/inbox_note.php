<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_inbox.notas'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$conversacionId = (int) ($_POST['conversacion_id'] ?? 0);
$texto = trim((string) ($_POST['texto'] ?? ''));

if ($conversacionId <= 0) { return ['ok' => false, 'error' => 'Conversación no válida.']; }
if ($texto === '') { return ['ok' => false, 'error' => 'Escribe el texto de la nota.']; }

$stmt = $pdo->prepare('SELECT id FROM wa_conversaciones WHERE id = :id');
$stmt->execute(['id' => $conversacionId]);
if (!$stmt->fetchColumn()) { return ['ok' => false, 'error' => 'La conversación no existe.']; }

$userId = wa_current_user_id();
$now = date('Y-m-d H:i:s');
$ins = $pdo->prepare("INSERT INTO wa_mensajes (conversacion_id, direccion, tipo, contenido, estado, agente_id, creado_en)
                       VALUES (:c, 'out', 'note', :txt, 'sent', :ag, :now)");
$ins->execute(['c' => $conversacionId, 'txt' => $texto, 'ag' => $userId ?: null, 'now' => $now]);
$mensajeId = (int) $pdo->lastInsertId();

wa_touch_conversacion($pdo, $conversacionId, 'out', 'note', $texto);

return ['ok' => true, 'mensaje' => [
    'id' => $mensajeId,
    'conversacion_id' => $conversacionId,
    'direccion' => 'out',
    'tipo' => 'note',
    'contenido' => $texto,
    'estado' => 'sent',
    'agente_id' => $userId ?: null,
    'creado_en' => $now,
]];
