<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/Mail/MailboxSchema.php';
require_once __DIR__ . '/../../src/Mail/MailMonitoringService.php';
require_once __DIR__ . '/../../src/Mail/MailThreadMutationService.php';

$mailThreadId = max(0, (int) ($_POST['thread_id'] ?? 0));
$mailThreadEntityCompound = trim((string) ($_POST['entity_compound'] ?? ''));
$mailThreadEntityType = strtolower(trim((string) ($_POST['entity_type'] ?? '')));
$mailThreadEntityId = max(0, (int) ($_POST['entity_id'] ?? 0));
$mailThreadManageResult = null;
$mailThreadDetail = null;
$mailThreadMessages = [];

if ($mailThreadEntityCompound !== '' && str_contains($mailThreadEntityCompound, ':')) {
    [$mailThreadEntityTypeRaw, $mailThreadEntityIdRaw] = explode(':', $mailThreadEntityCompound, 2);
    $mailThreadEntityType = strtolower(trim((string) $mailThreadEntityTypeRaw));
    $mailThreadEntityId = max(0, (int) $mailThreadEntityIdRaw);
}

try {
    $mailThreadMutationResult = (new \App\Mail\MailThreadMutationService($pdo))->linkThreadToEntity($mailThreadId, $mailThreadEntityType, $mailThreadEntityId);
    $mailThreadManageResult = [
        'ok' => (bool) ($mailThreadMutationResult['ok'] ?? false),
        'message' => (string) ($mailThreadMutationResult['message'] ?? ''),
        'error' => (string) ($mailThreadMutationResult['error'] ?? ''),
    ];

    $mailMonitoringService = new \App\Mail\MailMonitoringService($pdo);
    $mailThreadDetail = $mailMonitoringService->getThreadDetail($mailThreadId);
    $mailThreadMessages = $mailMonitoringService->getThreadMessages($mailThreadId, 120);
} catch (\Throwable) {
    $mailThreadManageResult = ['ok' => false, 'error' => 'No se pudo enlazar el hilo a la entidad indicada.'];
}

if ($mailThreadDetail === null) {
    http_response_code(404);
    echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">El hilo de correo no existe.</div>';
    return;
}

require __DIR__ . '/thread_slideover_context.php';
include __DIR__ . '/../../views/partials/mail_thread_slideover.php';
