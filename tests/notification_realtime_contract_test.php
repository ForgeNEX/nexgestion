<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Notifications/core_activity_notifications.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NULL,
    type TEXT NOT NULL,
    message TEXT NOT NULL,
    href TEXT NULL,
    is_read INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
)');
$pdo->exec("INSERT INTO notifications (user_id, type, message, is_read) VALUES
    (3, 'info', 'Leída', 1),
    (3, 'warning', 'Pendiente propia', 0),
    (NULL, 'info', 'Pendiente global', 0),
    (4, 'info', 'Pendiente ajena', 0)");

$snapshot = core_notif_realtime_snapshot($pdo, 3);
if ($snapshot !== ['latest_id' => 3, 'unread' => 2]) {
    throw new RuntimeException('El cursor SSE inicial debe incluir el último aviso visible y el total pendiente, sin incorporar avisos ajenos.');
}

$sseSource = (string) file_get_contents(dirname(__DIR__) . '/sse.php');
if (!str_contains($sseSource, "send('notification_summary'")
    || !str_contains($sseSource, '$lastId = $snapshot[\'latest_id\']')) {
    throw new RuntimeException('Una conexión SSE nueva debe sembrar el cursor con un resumen y no reproducir el histórico pendiente.');
}

$adminSource = (string) file_get_contents(dirname(__DIR__) . '/admin.php');
if (!str_contains($adminSource, "addEventListener('notification_summary'")
    || !str_contains($adminSource, 'handleRealtimeNotificationSummary')) {
    throw new RuntimeException('El shell debe actualizar el contador desde el resumen SSE sin convertirlo en toast.');
}

echo "notification_realtime_contract_test: OK\n";
