<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 *
 * Endpoint SSE — mantiene una conexión abierta y empuja notificaciones en tiempo real.
 * El cliente se conecta vía HTMX SSE extension:
 *   <div hx-ext="sse" sse-connect="sse.php">
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/src/Notifications/core_activity_notifications.php';

use App\SSE\EventStream;

$user = auth_get_current_user($pdo);
if (!$user) {
    // Evita bucle de errores en EventSource cuando la sesión ya no es válida.
    // Devolvemos stream válido con retry largo para reducir reconexión agresiva.
    header('Content-Type: text/event-stream; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    echo "retry: 60000\n";
    echo "event: auth\n";
    echo "data: required\n\n";
    flush();
    exit;
}

$userId = (int) ($user['id'] ?? 0);

// Liberar el lock de sesión PHP antes del bucle SSE.
// Sin esto, toda petición HTMX del mismo usuario queda bloqueada
// esperando que este script libere la sesión (hasta 28 s).
session_write_close();

// ID desde el que se reanudan notificaciones (soporte Last-Event-ID del navegador)
$lastId = (int) ($_SERVER['HTTP_LAST_EVENT_ID'] ?? $_GET['last_id'] ?? 0);

set_time_limit(0);

$stream = new EventStream();
$stream->keepAlive();
echo "retry: 3000\n\n";
flush();

if ($lastId <= 0) {
    $snapshot = core_notif_realtime_snapshot($pdo, $userId);
    $lastId = $snapshot['latest_id'];
    $stream->send('notification_summary', $snapshot, $lastId > 0 ? $lastId : null);
}

$attentionTableExists = function_exists('app_notification_attention_table_exists')
    && app_notification_attention_table_exists($pdo);
$attentionJoin = $attentionTableExists
    ? ' LEFT JOIN notification_attention na ON na.notification_id = n.id AND na.user_id = :attention_uid '
    : '';
$attentionSelect = $attentionTableExists
    ? ', na.id AS attention_id, na.state AS attention_state'
    : ', NULL AS attention_id, NULL AS attention_state';

while (true) {
    if ($stream->isAborted()) {
        break;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT n.id, n.type, n.message, n.href, n.created_at{$attentionSelect}
            FROM notifications n{$attentionJoin}
            WHERE (n.user_id = :uid OR n.user_id IS NULL)
              AND n.is_read = 0
              AND n.id > :last_id
            ORDER BY n.id ASC
            LIMIT 10
        ");
        $stmt->execute([
            ':uid' => $userId,
            ':last_id' => $lastId,
            ...($attentionTableExists ? [':attention_uid' => $userId] : []),
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $id     = (int) $row['id'];
            $lastId = max($lastId, $id);
            $stream->send('notification', [
                'id'      => $id,
                'type'    => (string) ($row['type']    ?? 'info'),
                'message' => (string) ($row['message'] ?? ''),
                'href'    => (string) ($row['href']    ?? ''),
                'attention' => (int) ($row['attention_id'] ?? 0) > 0
                    && (string) ($row['attention_state'] ?? '') === 'open',
            ], $id);
        }
    } catch (\Throwable $e) {
        // No interrumpir el stream por errores de DB transitorios
    }

    sleep(5);
    $stream->keepAlive();
}
