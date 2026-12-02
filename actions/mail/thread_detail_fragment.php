<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/Mail/MailboxSchema.php';
require_once __DIR__ . '/../../src/Mail/MailMonitoringService.php';

$mailThreadId = max(0, (int) ($_GET['thread_id'] ?? 0));
$mailThreadDetail = null;
$mailThreadMessages = [];

try {
    $mailMonitoringService = new \App\Mail\MailMonitoringService($pdo);
    $mailThreadDetail = $mailMonitoringService->getThreadDetail($mailThreadId);
    $mailThreadMessages = $mailMonitoringService->getThreadMessages($mailThreadId, 120);
} catch (\Throwable $e) {
    http_response_code(500);
    echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No se pudo cargar el hilo de correo.</div>';
    return;
}

require __DIR__ . '/thread_slideover_context.php';
include __DIR__ . '/../../views/partials/mail_thread_slideover.php';
