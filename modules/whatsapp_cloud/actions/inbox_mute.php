<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_inbox.gestionar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$conversacionId = (int) ($_POST['conversacion_id'] ?? 0);
if ($conversacionId <= 0) { return ['ok' => false, 'error' => 'Conversación no válida.']; }

$stmt = $pdo->prepare('SELECT silenciada FROM wa_conversaciones WHERE id = :id');
$stmt->execute(['id' => $conversacionId]);
$actual = $stmt->fetchColumn();
if ($actual === false) { return ['ok' => false, 'error' => 'La conversación no existe.']; }

$nuevo = (int) $actual === 1 ? 0 : 1;
$pdo->prepare('UPDATE wa_conversaciones SET silenciada = :s WHERE id = :id')->execute(['s' => $nuevo, 'id' => $conversacionId]);

return ['ok' => true, 'conversacion_id' => $conversacionId, 'silenciada' => (bool) $nuevo];
