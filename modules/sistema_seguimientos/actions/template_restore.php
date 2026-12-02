<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** Restaura una plantilla desde una versión histórica. @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$historyId = (int)gpc_post('history_id', 0);
if ($historyId <= 0) return ['ok' => false, 'error' => 'history_id requerido.'];
try {
    $st = $pdo->prepare("SELECT template_id, kind, name, subject, body, body_json, sector_id, lang FROM mod_gpc_template_history WHERE id = ? LIMIT 1");
    $st->execute([$historyId]);
    $snap = $st->fetch(PDO::FETCH_ASSOC);
    if (!$snap) return ['ok' => false, 'error' => 'Snapshot no encontrado.'];
    // Snapshot del estado actual antes de restaurar
    gpc_template_snapshot($pdo, (int)$snap['template_id'], 'pre-restore');
    $pdo->prepare("UPDATE mod_gpc_templates SET kind = ?, name = ?, subject = ?, body = ?, body_json = ?, sector_id = ?, lang = ? WHERE id = ?")
        ->execute([$snap['kind'], $snap['name'], $snap['subject'], $snap['body'], $snap['body_json'], $snap['sector_id'], $snap['lang'] ?? 'es', (int)$snap['template_id']]);
    $_GET['tab'] = 'templates';
    return ['ok' => true, 'message' => 'Plantilla restaurada al snapshot #' . $historyId . '.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'Error: ' . $e->getMessage()]; }
