<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/Mail/MailboxSchema.php';
require_once __DIR__ . '/../../src/Mail/MailMonitoringService.php';
require_once __DIR__ . '/../../src/Mail/MailThreadMutationService.php';

$mailThreadId = max(0, (int) ($_POST['thread_id'] ?? 0));
$mailThreadAssignUserId = max(0, (int) ($_POST['assigned_user_id'] ?? 0));
$mailThreadManageResult = null;
$mailThreadDetail = null;
$mailThreadMessages = [];

try {
    $mailThreadMutationResult = (new \App\Mail\MailThreadMutationService($pdo))->assignThread($mailThreadId, $mailThreadAssignUserId);
    $mailThreadManageResult = [
        'ok' => (bool) ($mailThreadMutationResult['ok'] ?? false),
        'message' => (string) ($mailThreadMutationResult['message'] ?? ''),
        'error' => (string) ($mailThreadMutationResult['error'] ?? ''),
    ];

    $mailMonitoringService = new \App\Mail\MailMonitoringService($pdo);
    $mailThreadDetail = $mailMonitoringService->getThreadDetail($mailThreadId);
    $mailThreadMessages = $mailMonitoringService->getThreadMessages($mailThreadId, 120);
} catch (\Throwable) {
    $mailThreadManageResult = ['ok' => false, 'error' => 'No se pudo actualizar el responsable del hilo.'];
}

if ($mailThreadDetail === null) {
    http_response_code(404);
    echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">El hilo de correo no existe.</div>';
    return;
}

require __DIR__ . '/thread_slideover_context.php';
include __DIR__ . '/../../views/partials/mail_thread_slideover.php';
