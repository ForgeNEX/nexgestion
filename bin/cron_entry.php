<?php
/**
 * Punto único de entrada para cron.
 *
 * Ejecuta en orden:
 * 1) Automatizaciones operativas (señales/eventos/triggers)
 * 2) Cola de jobs (entregas push, webhooks, etc.)
 *
 * Uso:
 *   php bin/cron_entry.php
 *   php bin/cron_entry.php --max-jobs=60 --queue=default,email,fiscal
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo CLI.');
}

require_once dirname(__DIR__) . '/db_runtime.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/src/Mail/imap_ticket_ingest.php';
require_once dirname(__DIR__) . '/src/Notifications/core_activity_notifications.php';

$hospitalityLib = dirname(__DIR__) . '/modules/hospitality_ops/lib.php';
if (is_file($hospitalityLib)) {
    require_once $hospitalityLib;
}

use App\Automation\AutomationEngine;
use App\Automation\ModuleLifecycleCron;
use App\Automation\ReminderCron;
use App\Api\ApiKeyRotationService;
use App\Insights\HealthService;
use App\Insights\InactivityRiskService;
use App\Jobs\JobMonitor;
use App\Modulos\GestorModulos;
use App\Queue\Worker;

$options = getopt('', ['max-jobs::', 'queue::']);
$maxJobs = max(1, (int) ($options['max-jobs'] ?? 50));
$queueOption = strtolower(trim((string) ($options['queue'] ?? 'default,email,fiscal')));
$queues = array_values(array_unique(array_filter(array_map(
    static fn(string $item): string => strtolower(trim($item)),
    preg_split('/[\s,;]+/', $queueOption) ?: []
), static fn(string $item): bool => $item !== '')));
if ($queues === []) {
    $queues = ['default', 'email', 'fiscal'];
}

$automationEnabled = ((string) app_env('AUTOMATION_ENABLED', '1')) === '1';
$automationResult = ['signals' => 0, 'emitted' => 0, 'enabled' => $automationEnabled];
$moduleLifecycleEnabled = ((string) app_env('MODULE_LIFECYCLE_AUTOMATION_ENABLED', '1')) === '1';
$moduleLifecycleResult = ['processed' => 0, 'emitted' => 0, 'enabled' => $moduleLifecycleEnabled];
$reminderEnabled = ((string) app_env('REMINDER_CRON_ENABLED', '1')) === '1';
$reminderResult = ['tasks_scanned' => 0, 'events_scanned' => 0, 'emitted' => 0, 'emails_sent' => 0, 'enabled' => $reminderEnabled];
$healthEnabled = ((string) app_env('HEALTH_SCORE_ENABLED', '1')) === '1';
$healthResult = ['processed' => 0, 'enabled' => $healthEnabled];
$inactivityEnabled = ((string) app_env('INACTIVITY_RISK_ENABLED', '1')) === '1';
$inactivityResult = ['processed' => 0, 'emitted' => 0, 'clients' => 0, 'prospects' => 0, 'enabled' => $inactivityEnabled];
$apiKeyRotationEnabled = ((string) app_env('API_KEY_ROTATION_ENABLED', '1')) === '1';
$apiKeyRotationResult = ['processed' => 0, 'alerts' => 0, 'revoked' => 0, 'enabled' => $apiKeyRotationEnabled];
$imapIngestEnabled = ((string) app_env('IMAP_INGEST_ENABLED', '1')) === '1';
$imapIngestResult = ['processed' => 0, 'created' => 0, 'updated' => 0, 'enabled' => $imapIngestEnabled, 'skipped' => true];
$hospitalityEnabled = ((string) app_env('HOSPITALITY_OPS_CRON_ENABLED', '1')) === '1';
$hospitalityResult = ['enabled' => $hospitalityEnabled, 'skipped' => true];
$notificationPurgeResult = ['processed_users' => 0, 'enabled' => true];

try {
    $notificationPurgeResult['processed_users'] = core_notif_purge_orphans_for_active_users(
        $pdo,
        date('Y-m-d H:i:s', time() - (3 * 24 * 60 * 60))
    );
} catch (Throwable $e) {
    $notificationPurgeResult = ['processed_users' => 0, 'enabled' => true, 'error' => $e->getMessage()];
}

if ($automationEnabled) {
    try {
        $automation = new AutomationEngine($pdo);
        $automationResult = $automation->runCycle() + ['enabled' => true];
    } catch (Throwable $e) {
        $automationResult = ['signals' => 0, 'emitted' => 0, 'enabled' => true, 'error' => $e->getMessage()];
    }
}

if ($moduleLifecycleEnabled) {
    try {
        $moduleManager = new GestorModulos($pdo, dirname(__DIR__));
        $moduleLifecycle = new ModuleLifecycleCron($pdo, $moduleManager);
        $moduleLifecycleResult = $moduleLifecycle->runCycle(200) + ['enabled' => true];
    } catch (Throwable $e) {
        $moduleLifecycleResult = ['processed' => 0, 'emitted' => 0, 'enabled' => true, 'error' => $e->getMessage()];
    }
}

if ($reminderEnabled) {
    try {
        $reminderCron = new ReminderCron($pdo);
        $reminderResult = $reminderCron->runCycle(300, 300) + ['enabled' => true];
    } catch (Throwable $e) {
        $reminderResult = ['tasks_scanned' => 0, 'events_scanned' => 0, 'emitted' => 0, 'emails_sent' => 0, 'enabled' => true, 'error' => $e->getMessage()];
    }
}

if ($healthEnabled) {
    try {
        $health = new HealthService($pdo);
        $healthResult = $health->refreshBatch(30) + ['enabled' => true];
    } catch (Throwable $e) {
        $healthResult = ['processed' => 0, 'enabled' => true, 'error' => $e->getMessage()];
    }
}

if ($inactivityEnabled) {
    try {
        $inactivity = new InactivityRiskService($pdo);
        $inactivityResult = $inactivity->runCycle(200) + ['enabled' => true];
    } catch (Throwable $e) {
        $inactivityResult = ['processed' => 0, 'emitted' => 0, 'clients' => 0, 'prospects' => 0, 'enabled' => true, 'error' => $e->getMessage()];
    }
}

if ($apiKeyRotationEnabled) {
    try {
        $rotation = new ApiKeyRotationService($pdo);
        $apiKeyRotationResult = $rotation->runCycle(300) + ['enabled' => true];
    } catch (Throwable $e) {
        $apiKeyRotationResult = ['processed' => 0, 'alerts' => 0, 'revoked' => 0, 'enabled' => true, 'error' => $e->getMessage()];
    }
}

if ($imapIngestEnabled) {
    try {
        $imapIngestResult = imap_ticket_ingest_run($pdo) + ['enabled' => true];
    } catch (Throwable $e) {
        $imapIngestResult = ['processed' => 0, 'created' => 0, 'updated' => 0, 'enabled' => true, 'skipped' => false, 'error' => $e->getMessage()];
    }
}

if ($hospitalityEnabled) {
    try {
        if (function_exists('hos_run_scheduled_jobs')) {
            $hospitalityResult = hos_run_scheduled_jobs($pdo, date('Y-m-d H:i:s')) + ['enabled' => true, 'skipped' => false];
        } else {
            $hospitalityResult = ['enabled' => true, 'skipped' => true, 'reason' => 'module_not_available'];
        }
    } catch (Throwable $e) {
        $hospitalityResult = ['enabled' => true, 'skipped' => false, 'error' => $e->getMessage()];
    }
}

$jobMonitor = new JobMonitor($pdo);
$processed = 0;
$queueStats = [];
foreach ($queues as $queue) {
    $worker = new Worker($pdo, $queue);
    $queueProcessed = $worker->runOnce($maxJobs);
    $processed += $queueProcessed;
    $queueStats[$queue] = [
        'processed_jobs' => $queueProcessed,
        'job_monitor' => $jobMonitor->captureSnapshot($queue, $queueProcessed),
    ];
}

$result = [
    'ok' => true,
    'queue' => implode(',', $queues),
    'queues' => $queueStats,
    'max_jobs' => $maxJobs,
    'processed_jobs' => $processed,
    'automation' => $automationResult,
    'module_lifecycle' => $moduleLifecycleResult,
    'reminders' => $reminderResult,
    'health' => $healthResult,
    'inactivity' => $inactivityResult,
    'api_key_rotation' => $apiKeyRotationResult,
    'imap_ingest' => $imapIngestResult,
    'hospitality_ops' => $hospitalityResult,
    'notification_purge' => $notificationPurgeResult,
    'ran_at' => date('Y-m-d H:i:s'),
];

if (function_exists('app_log')) {
    app_log()->info('Cron entry cycle', $result);
}

echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
