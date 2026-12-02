<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$parent = (int)gpc_post('parent_history_id', 0);
$prospectId = (int)gpc_post('prospect_id', 0);
$body = trim((string)gpc_post('body', ''));
if ($parent <= 0 || $prospectId <= 0 || $body === '') return ['ok' => false, 'error' => 'Faltan datos.'];
$uid = (int)($_SESSION['user_id'] ?? 0) ?: null;
try {
    $pdo->prepare("INSERT INTO mod_gpc_note_replies (parent_history_id, prospect_id, body, created_by) VALUES (?,?,?,?)")
        ->execute([$parent, $prospectId, $body, $uid]);
    // Detecta menciones también en replies
    $mentions = gpc_extract_mentions($pdo, $body);
    if ($mentions) {
        $stP = $pdo->prepare("SELECT name FROM mod_gpc_prospects WHERE id = ? LIMIT 1");
        $stP->execute([$prospectId]);
        $pname = (string)($stP->fetchColumn() ?: '#' . $prospectId);
        foreach ($mentions as $u) {
            gpc_upsert_notification($pdo, $prospectId, 'mentioned',
                'Te han mencionado en una respuesta',
                'Sobre ' . $pname . ': "' . mb_substr($body, 0, 140) . '"',
                'info'
            );
        }
    }
    return ['ok' => true, 'message' => 'Respuesta guardada.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'Error: ' . $e->getMessage()]; }
