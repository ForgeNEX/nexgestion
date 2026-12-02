<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 *
 * Worker de cola de larga duración.
 *
 * Uso:
 *   php bin/worker.php
 *   php bin/worker.php --queue=default --sleep=2 --max-jobs=20
 *   php bin/worker.php --once --max-jobs=50
 *
 * Flags:
 *   --queue=NAME      Cola a procesar (default: default)
 *   --sleep=N         Segundos entre ciclos cuando no hay jobs (default: 2)
 *   --max-jobs=N      Máx jobs por ciclo (default: 10)
 *   --once            Ejecuta un único ciclo y termina
 *
 * Ejecución recomendada:
 * - Supervisor/systemd: proceso permanente con autorestart.
 * - Cron fallback: * * * * * php /ruta/crm/bin/worker.php --once --max-jobs=50
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo CLI.');
}

require_once dirname(__DIR__) . '/db_runtime.php';
require_once dirname(__DIR__) . '/helpers.php';

use App\Queue\Worker;

$options = getopt('', ['queue::', 'sleep::', 'max-jobs::', 'once']);

$queue = strtolower(trim((string) ($options['queue'] ?? 'default')));
if ($queue === '') {
    $queue = 'default';
}

$sleepSeconds = max(1, (int) ($options['sleep'] ?? 2));
$maxJobs = max(1, (int) ($options['max-jobs'] ?? 10));
$runOnce = array_key_exists('once', $options);

$shouldStop = false;
if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, static function () use (&$shouldStop): void {
        $shouldStop = true;
    });
    pcntl_signal(SIGINT, static function () use (&$shouldStop): void {
        $shouldStop = true;
    });
}

$worker = new Worker($pdo, $queue);

app_log()->info('Queue worker iniciado', [
    'queue' => $queue,
    'sleep_seconds' => $sleepSeconds,
    'max_jobs' => $maxJobs,
    'once' => $runOnce,
]);

$cycles = 0;
$totalProcessed = 0;

while (true) {
    $cycles++;
    $processed = $worker->runOnce($maxJobs);
    $totalProcessed += $processed;

    if ($processed > 0) {
        app_log()->info('Queue worker ciclo', [
            'queue' => $queue,
            'cycle' => $cycles,
            'processed' => $processed,
            'total_processed' => $totalProcessed,
        ]);
    }

    if ($runOnce) {
        break;
    }
    if ($shouldStop) {
        break;
    }

    if ($processed === 0) {
        sleep($sleepSeconds);
    }
}

app_log()->info('Queue worker detenido', [
    'queue' => $queue,
    'cycles' => $cycles,
    'total_processed' => $totalProcessed,
    'stopped_by_signal' => $shouldStop,
]);
