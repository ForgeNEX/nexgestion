<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_inbox.gestionar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$conversacionId = (int) ($_POST['conversacion_id'] ?? 0);
if ($conversacionId <= 0) { return ['ok' => false, 'error' => 'Conversación no válida.']; }

$stmt = $pdo->prepare('SELECT id FROM wa_conversaciones WHERE id = :id');
$stmt->execute(['id' => $conversacionId]);
if (!$stmt->fetchColumn()) { return ['ok' => false, 'error' => 'La conversación no existe.']; }

$pdo->prepare('UPDATE wa_conversaciones SET archivada = 0 WHERE id = :id')->execute(['id' => $conversacionId]);
wa_system_message($pdo, $conversacionId, 'Conversación desarchivada');

return ['ok' => true, 'conversacion_id' => $conversacionId, 'archivada' => false];
