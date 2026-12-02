<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/helpers.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;

$pdo->exec('CREATE TABLE notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NULL,
    type TEXT NOT NULL,
    message TEXT NOT NULL,
    href TEXT NULL,
    idempotency_key TEXT NULL,
    is_read INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
)');
$pdo->exec('CREATE UNIQUE INDEX uq_notifications_idempotency_key ON notifications (idempotency_key) WHERE idempotency_key IS NOT NULL');
$pdo->exec('CREATE TABLE notification_entities (notification_id INTEGER, entity_type TEXT, entity_id INTEGER)');
$pdo->exec('CREATE TABLE notification_deliveries (notification_id INTEGER, channel TEXT, status TEXT, delivered_at TEXT, provider_message TEXT)');
$pdo->exec('CREATE TABLE notification_attention (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    attention_key TEXT NOT NULL,
    entity_type TEXT NOT NULL,
    entity_id INTEGER NOT NULL,
    state TEXT NOT NULL DEFAULT \'open\',
    snoozed_until TEXT NULL,
    last_notified_at TEXT NULL,
    resolved_at TEXT NULL,
    notification_id INTEGER NULL,
    revision INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(user_id, attention_key)
)');

$meta = [
    'source' => 'test',
    'skip_email' => true,
    'skip_push' => true,
    'attention_entity_type' => 'prospect',
    'attention_entity_id' => 7,
];
$key = 'prospect.inactive_72h:7:revision-a';

app_notify_attention(3, $key, 'warning', 'Lead sin actividad 72h', 'router.php?view=prospectos&id=7', $meta);
app_notify_attention(3, $key, 'warning', 'Lead sin actividad 72h', 'router.php?view=prospectos&id=7', $meta);

if ((int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn() !== 1) {
    throw new RuntimeException('El mismo asunto recurrente no debe crear dos notificaciones.');
}
if ((string) $pdo->query('SELECT state FROM notification_attention LIMIT 1')->fetchColumn() !== 'open') {
    throw new RuntimeException('El asunto recurrente debe quedar abierto tras la primera emisión.');
}

$notificationId = (int) $pdo->query('SELECT id FROM notifications LIMIT 1')->fetchColumn();
app_notification_attention_mark_read($pdo, 3, $notificationId);
app_notify_attention(3, $key, 'warning', 'Lead sin actividad 72h', 'router.php?view=prospectos&id=7', $meta);
if ((int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn() !== 1) {
    throw new RuntimeException('Leer un aviso no debe reactivarlo en el siguiente ciclo.');
}

$until = date('Y-m-d H:i:s', time() + 3600);
if (!app_notification_attention_snooze($pdo, 3, $notificationId, $until)) {
    throw new RuntimeException('El aplazamiento debe aceptar el aviso activo.');
}
app_notify_attention(3, $key, 'warning', 'Lead sin actividad 72h', 'router.php?view=prospectos&id=7', $meta);
if ((int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn() !== 1) {
    throw new RuntimeException('Un asunto aplazado no debe reaparecer antes de tiempo.');
}

$pdo->exec("UPDATE notification_attention SET snoozed_until = DATETIME('now', '-1 minute')");
app_notify_attention(3, $key, 'warning', 'Lead sin actividad 72h', 'router.php?view=prospectos&id=7', $meta);
if ((int) $pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn() !== 2) {
    throw new RuntimeException('Un asunto aplazado debe poder reaparecer cuando vence el aplazamiento.');
}

$pdo->exec("INSERT INTO notifications (user_id, type, message, is_read) VALUES (3, 'warning', 'Aviso relacionado no recurrente', 0)");
$linkedNotificationId = (int) $pdo->lastInsertId();
$linked = $pdo->prepare('INSERT INTO notification_entities (notification_id, entity_type, entity_id) VALUES (:notification_id, :entity_type, :entity_id)');
$linked->execute([
    ':notification_id' => $linkedNotificationId,
    ':entity_type' => 'prospect',
    ':entity_id' => 7,
]);

app_notification_attention_resolve_entity($pdo, 'prospect', 7);
if ((string) $pdo->query('SELECT state FROM notification_attention ORDER BY id DESC LIMIT 1')->fetchColumn() !== 'resolved') {
    throw new RuntimeException('Resolver la entidad debe cerrar su atención recurrente.');
}
if ((int) $pdo->query('SELECT is_read FROM notifications WHERE id = ' . $linkedNotificationId)->fetchColumn() !== 1) {
    throw new RuntimeException('Resolver la entidad debe retirar también los avisos normales enlazados a ella.');
}

echo "notification_attention_contract_test: OK\n";
