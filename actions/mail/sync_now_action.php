<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/Mail/MailboxSchema.php';
require_once __DIR__ . '/../../src/Mail/MailboxConfigService.php';
require_once __DIR__ . '/../../src/Mail/EmailThreadService.php';
require_once __DIR__ . '/../../src/Mail/EmailLinkingService.php';
require_once __DIR__ . '/../../src/Mail/EmailMessageService.php';
require_once __DIR__ . '/../../src/Mail/ImapMailboxSyncService.php';

try {
    $threadService = new \App\Mail\EmailThreadService($pdo);
    $linkingService = new \App\Mail\EmailLinkingService($pdo);
    $messageService = new \App\Mail\EmailMessageService($pdo, $threadService, $linkingService);
    $mailboxConfig = new \App\Mail\MailboxConfigService($pdo);
    $syncService = new \App\Mail\ImapMailboxSyncService($pdo, $mailboxConfig, $messageService);

    $results = $syncService->syncAllActive();
    if ($results === []) {
        return [
            'ok' => false,
            'error' => 'No hay ningún buzón activo listo para sincronizar.',
            'result_type' => 'mail_sync',
        ];
    }

    $processed = 0;
    $createdThreads = 0;
    $createdMessages = 0;
    $skipped = 0;
    $lastUid = 0;
    $mailboxesOk = 0;
    $errors = [];

    foreach ($results as $result) {
        if (!is_array($result)) {
            continue;
        }
        if (!empty($result['ok'])) {
            $mailboxesOk++;
        } elseif (!empty($result['error'])) {
            $errors[] = (string) $result['error'];
        }
        $processed += max(0, (int) ($result['processed'] ?? 0));
        $createdThreads += max(0, (int) ($result['created_threads'] ?? 0));
        $createdMessages += max(0, (int) ($result['created_messages'] ?? 0));
        $skipped += max(0, (int) ($result['skipped'] ?? 0));
        $lastUid = max($lastUid, max(0, (int) ($result['last_uid'] ?? 0)));
    }

    return [
        'ok' => $mailboxesOk > 0,
        'error' => $mailboxesOk > 0 ? null : implode(' | ', array_values(array_unique(array_filter($errors)))),
        'result_type' => 'mail_sync',
        'mailboxes_ok' => $mailboxesOk,
        'mailboxes_total' => count($results),
        'processed' => $processed,
        'created_threads' => $createdThreads,
        'created_messages' => $createdMessages,
        'skipped' => $skipped,
        'last_uid' => $lastUid,
    ];
} catch (\Throwable $e) {
    return [
        'ok' => false,
        'error' => 'Falló la sincronización IMAP: ' . $e->getMessage(),
        'result_type' => 'mail_sync',
    ];
}
