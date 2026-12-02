<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_kanban.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id   = (int)gpc_post('id', 0);
$body = trim((string)gpc_post('body', ''));
if ($id <= 0 || $body === '') return ['ok' => false, 'error' => 'Faltan datos.'];

// Detectar menciones @usuario
$mentionedIds = gpc_extract_mentions($pdo, $body);

gpc_log_event($pdo, $id, 'note', $body, $mentionedIds ? ['mentioned_user_ids' => $mentionedIds] : null);

// Crear notificación para cada usuario mencionado
if ($mentionedIds) {
    try {
        $stP = $pdo->prepare("SELECT name FROM mod_gpc_prospects WHERE id = ? LIMIT 1");
        $stP->execute([$id]);
        $pname = (string)($stP->fetchColumn() ?: ('#' . $id));
        $authorId = (int)($_SESSION['user_id'] ?? 0);
        $authorName = '';
        if ($authorId > 0) {
            $stA = $pdo->prepare("SELECT name FROM users WHERE id = ? LIMIT 1");
            $stA->execute([$authorId]);
            $authorName = (string)($stA->fetchColumn() ?: '');
        }
        foreach ($mentionedIds as $uid) {
            gpc_upsert_notification(
                $pdo, $id, 'mentioned',
                ($authorName ? $authorName . ' te ha mencionado' : 'Te han mencionado'),
                'En una nota sobre ' . $pname . ': "' . mb_substr($body, 0, 140) . (strlen($body) > 140 ? '…' : '') . '"',
                'info'
            );
            // gpc_upsert_notification dedupe es por (prospect, kind, día) — para múltiples menciones
            // del mismo prospecto el día se dedupe, lo cual es correcto: no spamearmos al asignar varias veces.
        }
    } catch (Throwable $e) {}
}

return ['ok' => true, 'message' => $mentionedIds
    ? ('Nota guardada · ' . count($mentionedIds) . ' usuario(s) notificado(s).')
    : 'Nota guardada.'];
