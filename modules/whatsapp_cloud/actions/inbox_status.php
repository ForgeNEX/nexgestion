<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_inbox.resolver'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$conversacionId = (int) ($_POST['conversacion_id'] ?? 0);
$estado = trim((string) ($_POST['estado'] ?? ''));
$validos = ['abierta', 'pendiente', 'resuelta'];

if ($conversacionId <= 0) { return ['ok' => false, 'error' => 'Conversación no válida.']; }
if (!in_array($estado, $validos, true)) { return ['ok' => false, 'error' => 'Estado no válido.']; }

$stmt = $pdo->prepare('SELECT id FROM wa_conversaciones WHERE id = :id');
$stmt->execute(['id' => $conversacionId]);
if (!$stmt->fetchColumn()) { return ['ok' => false, 'error' => 'La conversación no existe.']; }

$sets = ['estado = :estado'];
$params = ['estado' => $estado, 'id' => $conversacionId];
if ($estado === 'resuelta') {
    $sets[] = 'resuelta_en = :now';
    $params['now'] = date('Y-m-d H:i:s');
}
$pdo->prepare('UPDATE wa_conversaciones SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);

$userId = wa_current_user_id();
$nombreAgente = $GLOBALS['current_user']['name'] ?? ('Agente #' . $userId);
$etiquetasEstado = ['abierta' => 'abierta', 'pendiente' => 'pendiente', 'resuelta' => 'resuelta'];
wa_system_message($pdo, $conversacionId, 'Marcada como ' . $etiquetasEstado[$estado] . ' por ' . $nombreAgente);

return ['ok' => true, 'conversacion_id' => $conversacionId, 'estado' => $estado];
