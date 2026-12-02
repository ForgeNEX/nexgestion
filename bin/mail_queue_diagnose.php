<?php
/**
 * Diagnóstico seguro de la cola de correo.
 *
 * Uso de solo lectura:
 *   php bin/mail_queue_diagnose.php
 *
 * Prueba real por el mismo handler que usa el worker (envía un correo):
 *   php bin/mail_queue_diagnose.php --to=persona@dominio.test
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo CLI.');
}

require_once dirname(__DIR__) . '/db_runtime.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/src/Mail/smtp_mailer.php';

use App\Jobs\SendQueuedEmailJob;

function mail_queue_diagnose_count(PDO $pdo, string $sql, array $params = []): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return max(0, (int) ($stmt->fetchColumn() ?: 0));
}

function mail_queue_diagnose_settings(array $settings): array
{
    return [
        'mode' => (string) ($settings['mode'] ?? ''),
        'enabled' => (bool) ($settings['enabled'] ?? false),
        'platform_available' => (bool) ($settings['platform_available'] ?? false),
        'host' => (string) ($settings['host'] ?? ''),
        'port' => (int) ($settings['port'] ?? 0),
        'encryption' => (string) ($settings['encryption'] ?? ''),
        'username_configured' => trim((string) ($settings['username'] ?? '')) !== '',
        'password_configured' => trim((string) ($settings['password'] ?? '')) !== '',
        'from_name' => (string) ($settings['from_name'] ?? ''),
        'from_email' => (string) ($settings['from_email'] ?? ''),
    ];
}

/** @return array{counts:array<string,int>,recent:array<int,array<string,mixed>>}|null */
function mail_queue_diagnose_notification_email(PDO $pdo): ?array
{
    try {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sinceExpression = $driver === 'sqlite'
            ? "datetime('now', '-1 day')"
            : 'DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 24 HOUR)';
        $counts = [];
        $countStmt = $pdo->query("\n            SELECT status, COUNT(*) AS total\n            FROM notification_deliveries\n            WHERE channel = 'email'\n              AND created_at >= {$sinceExpression}\n            GROUP BY status\n        ");
        foreach ($countStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $counts[(string) ($row['status'] ?? 'unknown')] = (int) ($row['total'] ?? 0);
        }

        $recentStmt = $pdo->query("\n            SELECT d.id, d.notification_id, d.status, d.provider_message, d.created_at, d.delivered_at,\n                   n.user_id, n.message, n.href\n            FROM notification_deliveries d\n            INNER JOIN notifications n ON n.id = d.notification_id\n            WHERE d.channel = 'email'\n            ORDER BY d.id DESC\n            LIMIT 10\n        ");
        $recent = [];
        foreach ($recentStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $recent[] = [
                'delivery_id' => (int) ($row['id'] ?? 0),
                'notification_id' => (int) ($row['notification_id'] ?? 0),
                'user_id' => (int) ($row['user_id'] ?? 0),
                'status' => (string) ($row['status'] ?? ''),
                'provider_message' => (string) ($row['provider_message'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'delivered_at' => (string) ($row['delivered_at'] ?? ''),
                'message' => (string) ($row['message'] ?? ''),
                'href' => (string) ($row['href'] ?? ''),
            ];
        }

        return ['counts' => $counts, 'recent' => $recent];
    } catch (Throwable) {
        // Compatibilidad con tenants que aún no hayan aplicado la migración.
        return null;
    }
}

$settings = smtp_mailer_load_settings($pdo);
$result = [
    'ok' => true,
    'ran_at' => date(DATE_ATOM),
    'smtp' => mail_queue_diagnose_settings($settings),
    'email_queue' => [
        'ready' => mail_queue_diagnose_count($pdo, "SELECT COUNT(*) FROM jobs WHERE queue = 'email' AND reserved_at IS NULL AND failed_at IS NULL AND available_at <= CURRENT_TIMESTAMP"),
        'delayed_or_reserved' => mail_queue_diagnose_count($pdo, "SELECT COUNT(*) FROM jobs WHERE queue = 'email' AND (reserved_at IS NOT NULL OR available_at > CURRENT_TIMESTAMP)"),
        'failed' => mail_queue_diagnose_count($pdo, "SELECT COUNT(*) FROM failed_jobs WHERE queue = 'email'"),
    ],
];

$notificationEmail = mail_queue_diagnose_notification_email($pdo);
if ($notificationEmail !== null) {
    $result['notification_email'] = $notificationEmail;
}

$latestFailure = $pdo->query("SELECT id, failed_at, exception FROM failed_jobs WHERE queue = 'email' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (is_array($latestFailure)) {
    $result['email_queue']['latest_failure'] = [
        'id' => (int) ($latestFailure['id'] ?? 0),
        'failed_at' => (string) ($latestFailure['failed_at'] ?? ''),
        'exception' => substr(trim((string) ($latestFailure['exception'] ?? '')), 0, 1000),
    ];
}

$options = getopt('', ['to::']);
$recipient = strtolower(trim((string) ($options['to'] ?? '')));
if ($recipient !== '') {
    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        fwrite(STDERR, "El valor de --to no es un email válido.\n");
        exit(2);
    }

    try {
        // No encola: ejecuta exactamente SendQueuedEmailJob en el mismo CLI que cron.
        // Así el resultado identifica el transporte sin dejar jobs de prueba pendientes.
        (new SendQueuedEmailJob())->handle([
            'to_email' => $recipient,
            'subject' => '[Diagnóstico NEXGestión] SMTP + cola',
            'text_body' => "Correo de diagnóstico generado por el worker de NEXGestión.\nFecha: " . date(DATE_ATOM),
            'html_body' => null,
            'to_name' => null,
            'options' => [],
        ]);
        $result['delivery_probe'] = ['ok' => true, 'to_email' => $recipient];
    } catch (Throwable $e) {
        $result['ok'] = false;
        $result['delivery_probe'] = [
            'ok' => false,
            'to_email' => $recipient,
            'error' => $e->getMessage(),
        ];
    }
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit(($result['ok'] ?? false) ? 0 : 1);
