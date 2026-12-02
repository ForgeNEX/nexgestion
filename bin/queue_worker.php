<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 *
 * Wrapper legacy para ejecución única del worker.
 * Recomendado: usar bin/worker.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo CLI.');
}

require_once dirname(__DIR__) . '/db_runtime.php';
require_once dirname(__DIR__) . '/helpers.php';

use App\Queue\Worker;

$queue   = $argv[1] ?? 'default';
$maxJobs = isset($argv[2]) ? max(1, (int) $argv[2]) : 10;

$worker = new Worker($pdo, $queue);
$count  = $worker->runOnce($maxJobs);

if ($count > 0) {
    app_log()->info("Queue worker: {$count} job(s) procesados", [
        'queue'    => $queue,
        'max_jobs' => $maxJobs,
    ]);
}
