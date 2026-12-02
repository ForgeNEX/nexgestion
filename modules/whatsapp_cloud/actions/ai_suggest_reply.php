<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ai_helper.php';

$boot = wa_action_bootstrap(['wa_inbox.responder'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$conversacionId = (int) ($_POST['conversacion_id'] ?? 0);
if ($conversacionId <= 0) { return ['ok' => false, 'error' => 'Conversación no válida.']; }

$stmt = $pdo->prepare('SELECT c.id, ct.nombre, ct.telefono
                        FROM wa_conversaciones c
                        INNER JOIN wa_contactos ct ON ct.id = c.contacto_id
                        WHERE c.id = :id');
$stmt->execute(['id' => $conversacionId]);
$conv = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$conv) { return ['ok' => false, 'error' => 'La conversación no existe.']; }

$stmtM = $pdo->prepare('SELECT direccion, tipo, contenido, creado_en FROM wa_mensajes WHERE conversacion_id = :id ORDER BY id ASC');
$stmtM->execute(['id' => $conversacionId]);
$mensajes = $stmtM->fetchAll(PDO::FETCH_ASSOC);

$contacto = ['nombre' => (string) $conv['nombre'], 'telefono' => (string) $conv['telefono']];
$res = wa_ai_sugerir_respuesta($pdo, $contacto, $mensajes);

if (!$res['ok']) {
    return ['ok' => false, 'error' => $res['error']];
}

// Nunca se envía: se devuelve el texto sugerido para que el agente lo revise/edite.
return ['ok' => true, 'texto' => $res['content'], 'sugerencia' => $res['content']];
