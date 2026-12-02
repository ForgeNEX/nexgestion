<?php
/** @noinspection PhpUnhandledExceptionInspection */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';

$_ENV['APP_URL'] = 'https://tenant.example.test';
$_SERVER['APP_URL'] = 'https://tenant.example.test';
$_SERVER['SCRIPT_NAME'] = '/var/www/html/bin/cron_entry.php';

require_once dirname(__DIR__) . '/helpers.php';

$actual = app_absolute_url('router.php?view=tareas&task_id=33');
$expected = 'https://tenant.example.test/router.php?view=tareas&task_id=33';

if ($actual !== $expected) {
    fwrite(STDERR, "Expected {$expected}, got {$actual}\n");
    exit(1);
}

echo "PASS public URL is canonical outside HTTP requests\n";
