<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/src/Agent/AgentScopeResolver.php';
require_once dirname(__DIR__) . '/src/Agent/AgentOperationProtocolRegistry.php';
require_once dirname(__DIR__) . '/src/Agent/AgentManifestRegistry.php';
require_once dirname(__DIR__) . '/src/Agent/AgentActionService.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

putenv('CRM_PUBLIC_BASE_URL=http://forgenex.nexgestion.es/api');
$_ENV['CRM_PUBLIC_BASE_URL'] = 'http://forgenex.nexgestion.es/api';
$_SERVER['CRM_PUBLIC_BASE_URL'] = 'http://forgenex.nexgestion.es/api';

$assert(
    app_agent_api_base_url() === 'https://forgenex.nexgestion.es/api/v1',
    'La base agentica normaliza esquema y prefijo API una sola vez.'
);
$assert(
    app_agent_absolute_url('/api/v1/clients') === 'https://forgenex.nexgestion.es/api/v1/clients',
    'Las URLs agenticas absolutas no duplican /api ni usan HTTP.'
);

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $pdo = new PDO('sqlite::memory:');
    $service = new App\Agent\AgentActionService($pdo, ['scopes' => []]);
    $method = new ReflectionMethod($service, 'success');
    $method->setAccessible(true);
    $result = $method->invoke($service, 'list_expenses', 'expense', null, [
        '_canonical_url' => '/api/v1/expenses',
        'items' => [],
    ]);
    $data = (array) ($result['data'] ?? []);
    $assert(array_key_exists('entity_id', $data) && $data['entity_id'] === null, 'Las colecciones agenticas exponen entity_id=null.');
    $assert(($data['canonical_url'] ?? '') === '/api/v1/expenses', 'Las colecciones conservan su URL API de colección.');
    $assert(!str_contains((string) ($data['canonical_url'] ?? ''), '/0'), 'Las colecciones no generan IDs ficticios en canonical_url.');
    $assert(array_key_exists('warnings', $data) && $data['warnings'] === [], 'El contrato de éxito siempre expone warnings aunque no haya advertencias.');

    $registry = new App\Agent\AgentManifestRegistry($pdo, dirname(__DIR__));
    $enabledWithoutScopes = array_values(array_filter(
        $registry->listActions([]),
        static fn(array $action): bool => (bool) ($action['enabled_for_key'] ?? false)
    ));
    $assert($enabledWithoutScopes === [], 'El catálogo no habilita acciones sin scopes efectivos.');

    $bookingDenied = $service->execute('list_booking_appointments', []);
    $extractionsDenied = $service->execute('list_extractions', []);
    $assert(($bookingDenied['error_code'] ?? '') === 'agent_action_forbidden', 'Las acciones sin scope exponen error_code de permisos.');
    $assert(($extractionsDenied['error_code'] ?? '') === 'agent_action_forbidden', 'Extracciones sin scope exponen error_code de permisos.');
    $assert((new ReflectionClass($service))->hasMethod('bookingService'), 'El dispatcher tiene factory para BookingService.');

    $extractionDefinition = array_values(array_filter(
        $registry->listActions(['extractions:read']),
        static fn(array $action): bool => ($action['id'] ?? '') === 'list_extractions'
    ));
    $extractionsWithScope = (new App\Agent\AgentActionService($pdo, ['scopes' => ['extractions:read']]))
        ->execute('list_extractions', []);
    $assert(($extractionDefinition[0]['enabled_for_key'] ?? true) === false, 'Extracciones deshabilitadas no se publican como disponibles.');
    $assert(($extractionsWithScope['status'] ?? 0) === 403, 'Extracciones deshabilitadas responden 403 controlado.');

    $revisionsService = new App\Agent\AgentActionService($pdo, ['scopes' => ['knowledge:read']]);
    $revisionsWithoutPage = $revisionsService->execute('list_knowledge_page_revisions', []);
    $assert(($revisionsWithoutPage['status'] ?? 0) === 422, 'Las revisiones sin page_id responden validación 422.');
    $assert(($revisionsWithoutPage['error_code'] ?? '') === 'agent_action_validation_error', 'Las revisiones sin page_id exponen error_code de validación.');
    $revisionDefinition = array_values(array_filter(
        $registry->listActions(['knowledge:read']),
        static fn(array $action): bool => ($action['id'] ?? '') === 'list_knowledge_page_revisions'
    ));
    $assert(in_array('knowledge:read', (array) ($revisionDefinition[0]['required_scopes'] ?? []), true), 'Listar revisiones es una operación de lectura y usa knowledge:read.');
} else {
    echo '[SKIP] PDO SQLite no está disponible para probar el sobre agentico.' . PHP_EOL;
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
