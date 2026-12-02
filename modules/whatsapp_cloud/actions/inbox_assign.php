<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_inbox.asignar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$conversacionId = (int) ($_POST['conversacion_id'] ?? 0);
$agenteIdRaw = trim((string) ($_POST['agente_id'] ?? ''));
$agenteId = $agenteIdRaw === '' ? null : (int) $agenteIdRaw;

if ($conversacionId <= 0) { return ['ok' => false, 'error' => 'Conversación no válida.']; }

$stmt = $pdo->prepare('SELECT id FROM wa_conversaciones WHERE id = :id');
$stmt->execute(['id' => $conversacionId]);
if (!$stmt->fetchColumn()) { return ['ok' => false, 'error' => 'La conversación no existe.']; }

if ($agenteId !== null && $agenteId > 0) {
    $stmtA = $pdo->prepare('SELECT usuario_id FROM wa_agentes WHERE usuario_id = :u AND activo = 1');
    $stmtA->execute(['u' => $agenteId]);
    if (!$stmtA->fetchColumn()) {
        return ['ok' => false, 'error' => 'El agente indicado no está registrado o no está activo.'];
    }
}

$pdo->prepare('UPDATE wa_conversaciones SET agente_id = :ag WHERE id = :id')
    ->execute(['ag' => $agenteId, 'id' => $conversacionId]);

if ($agenteId) {
    $nombre = null;
    try {
        $stmtN = $pdo->prepare('SELECT name FROM users WHERE id = :id');
        $stmtN->execute(['id' => $agenteId]);
        $nombre = $stmtN->fetchColumn() ?: null;
    } catch (Throwable $e) { $nombre = null; }
    $nombre = $nombre ?: ('Agente #' . $agenteId);
    wa_system_message($pdo, $conversacionId, 'Asignada a ' . $nombre);
    wa_notify($pdo, $agenteId, 'Se te ha asignado una conversación de WhatsApp.', 'info');
} else {
    wa_system_message($pdo, $conversacionId, 'Conversación desasignada');
}

return ['ok' => true, 'conversacion_id' => $conversacionId, 'agente_id' => $agenteId];
