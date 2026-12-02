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

$stmt = $pdo->prepare('SELECT contacto_id FROM wa_conversaciones WHERE id = :id');
$stmt->execute(['id' => $conversacionId]);
$contactoId = $stmt->fetchColumn();
if (!$contactoId) { return ['ok' => false, 'error' => 'La conversación no existe.']; }

$userId = wa_current_user_id();
$now = date('Y-m-d H:i:s');

$insNota = $pdo->prepare('INSERT INTO wa_notas (conversacion_id, contacto_id, texto, autor_id, creado_en)
                           VALUES (:c, :ct, :txt, :au, :now)');
$insNota->execute(['c' => $conversacionId, 'ct' => (int) $contactoId, 'txt' => $texto, 'au' => $userId ?: null, 'now' => $now]);
$notaId = (int) $pdo->lastInsertId();

// Se registra también como mensaje tipo "note" en el hilo, factorizando la lógica
// de inbox_note.php directamente aquí (mismo contrato de inserción).
$insMsg = $pdo->prepare("INSERT INTO wa_mensajes (conversacion_id, direccion, tipo, contenido, estado, agente_id, creado_en)
                          VALUES (:c, 'out', 'note', :txt, 'sent', :ag, :now)");
$insMsg->execute(['c' => $conversacionId, 'txt' => $texto, 'ag' => $userId ?: null, 'now' => $now]);
$mensajeId = (int) $pdo->lastInsertId();

wa_touch_conversacion($pdo, $conversacionId, 'out', 'note', $texto);

return [
    'ok' => true,
    'nota_id' => $notaId,
    'mensaje' => [
        'id' => $mensajeId,
        'conversacion_id' => $conversacionId,
        'direccion' => 'out',
        'tipo' => 'note',
        'contenido' => $texto,
        'estado' => 'sent',
        'agente_id' => $userId ?: null,
        'creado_en' => $now,
    ],
];
