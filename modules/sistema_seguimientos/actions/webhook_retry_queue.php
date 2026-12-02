<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['GET', 'POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Procesa la cola de webhooks. Modos:
 *   GET ?cron=1  → JSON con stats (para cron externo).
 *   POST         → flash + render config tab=webhooks.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';
$stats = gpc_process_webhook_queue($pdo);

if ((string)($_GET['cron'] ?? '') === '1') {
    header('Content-Type: application/json');
    echo json_encode(['ok' => true] + $stats);
    exit;
}

$_GET['tab'] = 'webhooks';
return [
    'ok' => true,
    'message' => 'Cola procesada · ' . $stats['processed'] . ' entradas · ' . $stats['sent'] . ' enviadas, ' . $stats['requeued'] . ' reencoladas, ' . $stats['failed'] . ' fallidas.',
];
