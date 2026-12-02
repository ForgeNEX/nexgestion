<?php
/**
 * Runner de automatizaciones core.
 *
 * Uso:
 *   php bin/automation_cron.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo CLI.');
}

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/helpers.php';

use App\Automation\AutomationEngine;

$engine = new AutomationEngine($pdo);
$result = $engine->runCycle();

app_log()->info('Automation cron cycle', $result);
echo json_encode(['ok' => true] + $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;

