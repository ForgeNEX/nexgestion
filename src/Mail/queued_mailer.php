<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

require_once __DIR__ . '/../Queue/JobDispatcher.php';

use App\Queue\JobDispatcher;

function smtp_mailer_queue_log(string $level, string $message, array $context = []): void
{
    try {
        if (function_exists('app_log')) {
            app_log()->log($level, $message, $context);
            return;
        }
    } catch (Throwable) {
        // fallback
    }

    $encoded = $context !== [] ? json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
    error_log('[smtp_queue][' . strtoupper($level) . '] ' . $message . ($encoded ? ' ' . $encoded : ''));
}

function smtp_mailer_queue(
    PDO $pdo,
    string $toEmail,
    string $subject,
    string $textBody,
    ?string $htmlBody = null,
    ?string $toName = null,
    array $options = [],
    int $delaySeconds = 0,
    string $queue = 'email',
    int $maxAttempts = 5
): array {
    $email = strtolower(trim($toEmail));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        smtp_mailer_queue_log('warning', 'Correo no encolado: destinatario inválido.', [
            'to_email' => $toEmail,
            'queue' => $queue,
            'subject' => $subject,
        ]);
        return ['ok' => false, 'error' => 'Destinatario inválido.'];
    }

    try {
        $dispatcher = function_exists('app_queue') ? app_queue() : new JobDispatcher($pdo);
        $jobId = $dispatcher->dispatch(\App\Jobs\SendQueuedEmailJob::class, [
            'to_email' => $email,
            'subject' => $subject,
            'text_body' => $textBody,
            'html_body' => $htmlBody,
            'to_name' => $toName,
            'options' => $options,
        ], $delaySeconds, $queue, $maxAttempts);
    } catch (Throwable $e) {
        smtp_mailer_queue_log('error', 'Correo no encolado: excepción del dispatcher.', [
            'to_email' => $email,
            'queue' => $queue,
            'delay_seconds' => $delaySeconds,
            'max_attempts' => $maxAttempts,
            'subject' => $subject,
            'error' => $e->getMessage(),
        ]);
        return ['ok' => false, 'error' => 'No se pudo encolar el correo.'];
    }

    smtp_mailer_queue_log('info', 'Correo encolado.', [
        'to_email' => $email,
        'queue' => $queue,
        'delay_seconds' => $delaySeconds,
        'max_attempts' => $maxAttempts,
        'job_id' => $jobId,
        'subject' => $subject,
    ]);

    return [
        'ok' => true,
        'queued' => true,
        'job_id' => $jobId,
        'queue' => $queue,
    ];
}
