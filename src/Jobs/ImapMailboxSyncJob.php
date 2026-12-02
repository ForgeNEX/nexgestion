<?php
declare(strict_types=1);

namespace App\Jobs;

use App\Mail\EmailLinkingService;
use App\Mail\EmailMessageService;
use App\Mail\EmailThreadService;
use App\Mail\ImapMailboxSyncService;
use App\Mail\MailboxConfigService;
use App\Queue\JobHandler;
use PDO;

final class ImapMailboxSyncJob implements JobHandler
{
    public function handle(array $payload): void
    {
        global $pdo;
        if (!($pdo instanceof PDO)) {
            return;
        }

        $threadService = new EmailThreadService($pdo);
        $linkingService = new EmailLinkingService($pdo);
        $messageService = new EmailMessageService($pdo, $threadService, $linkingService);
        $mailboxConfig = new MailboxConfigService($pdo);
        $syncService = new ImapMailboxSyncService($pdo, $mailboxConfig, $messageService);

        $mailboxId = max(0, (int) ($payload['mailbox_id'] ?? 0));
        $maxPerRun = isset($payload['max_per_run']) ? max(1, (int) $payload['max_per_run']) : null;
        if ($mailboxId > 0) {
            $syncService->syncMailbox($mailboxId, $maxPerRun);
            return;
        }

        $syncService->syncAllActive($maxPerRun);
    }
}
