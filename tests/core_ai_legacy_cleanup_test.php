<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$read = static fn (string $path): string => (string) file_get_contents($root . '/' . $path);
$configSources = implode("\n", [
    $read('admin.php'),
    $read('helpers.php'),
    $read('views/configuracion_general.php'),
    $read('actions/configuracion/save_general.php'),
    $read('actions/configuracion_seguridad/first_setup_wizard.php'),
]);

$assert(!str_contains($configSources, 'app_ai('), 'El core no expone app_ai()');
$assert(!str_contains($configSources, 'AI_DEFAULT_'), 'La configuración del shell no consume AI_DEFAULT_*');
$assert(!str_contains($configSources, "'ai_enabled'"), 'La configuración general no transporta ai_enabled');
$assert(!str_contains($configSources, "'ai_api_key'"), 'La configuración general no transporta ai_api_key');

$envExamples = implode("\n", [
    $read('.env.example'),
    $read('docker/tenant/.env.crm.example'),
]);
$assert(!str_contains($envExamples, 'AI_DEFAULT_'), 'Las plantillas de entorno no declaran variables IA legacy');

$assert(is_file($root . '/src/AI/AIEngine.php') === false, 'El runtime AIEngine legacy no existe');
$assert(is_file($root . '/src/AI/Provider/DeepSeekProvider.php') === false, 'El provider DeepSeek legacy no existe');

$migration = $read('db/migrations/sqlite/20260802_000131_retire_legacy_ai_core.sql');
$assert(str_contains($migration, 'DELETE FROM settings'), 'La migración retira settings legacy');
$assert(!str_contains(strtoupper($migration), 'DROP TABLE'), 'La migración conserva snapshots históricos');

foreach (['customer_summary.php', 'prospect_summary.php', 'ticket_summary.php'] as $tombstone) {
    $source = $read('actions/ai/' . $tombstone);
    $assert(str_contains($source, 'http_response_code(410)'), 'El tombstone ' . $tombstone . ' responde 410');
}

$agentSource = implode("\n", [
    $read('src/Agent/AgentActionService.php'),
    $read('api/resources/MailThreadsResource.php'),
]);
$assert(str_contains($agentSource, 'reply_ticket'), 'La superficie agentica reply_ticket permanece disponible');
$assert(str_contains($agentSource, 'reply_mail_thread'), 'La superficie agentica reply_mail_thread permanece disponible');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
