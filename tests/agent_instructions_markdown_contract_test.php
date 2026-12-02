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

require_once $root . '/config.php';
require_once $root . '/helpers.php';
require_once $root . '/api/RequestContext.php';
require_once $root . '/src/Agent/AgentKnowledgeService.php';

$reflection = new ReflectionClass(App\Agent\AgentKnowledgeService::class);
$service = $reflection->newInstanceWithoutConstructor();
$pdoProperty = $reflection->getProperty('pdo');
$pdoProperty->setValue($service, new PDO('sqlite::memory:'));
$apiKeyProperty = $reflection->getProperty('apiKey');
$apiKeyProperty->setValue($service, []);
$rootPathProperty = $reflection->getProperty('rootPath');
$rootPathProperty->setValue($service, $root);

$render = $reflection->getMethod('renderMarkdown');
$markdown = (string) $render->invoke($service, [], ['name' => 'Agente de pruebas']);

$assert(str_contains($markdown, "## Autenticación\n\n"), 'instructions.md publica autenticación como sección Markdown independiente.');
$assert(str_contains($markdown, '- Authorization: Bearer [API_KEY]'), 'instructions.md documenta Bearer sin anidar el bloque.');
$assert(str_contains($markdown, '- X-API-Key: [API_KEY]'), 'instructions.md documenta X-API-Key sin anidar el bloque.');
$assert(!str_contains($markdown, '- Autenticación:'), 'instructions.md no conserva el bloque de autenticación ambiguo.');

$timezoneMethod = $reflection->getMethod('effectiveTenantTimezone');
$effectiveTimezone = (string) $timezoneMethod->invoke($service, [
    'timezone' => 'UTC',
    'business_country' => 'España',
]);
$assert($effectiveTimezone === 'Europe/Madrid', 'El tenant español con timezone UTC recibe Europe/Madrid en la configuración efectiva del agente.');

$rulesMethod = $reflection->getMethod('defaultTenantWorkingRules');
$defaultRules = (string) $rulesMethod->invoke($service, [
    'business_name' => 'Tenant de pruebas',
    'timezone' => 'UTC',
    'business_country' => 'España',
]);
$assert(str_contains($defaultRules, 'Europe/Madrid'), 'Las reglas agenticas por defecto no heredan UTC para un tenant español.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
