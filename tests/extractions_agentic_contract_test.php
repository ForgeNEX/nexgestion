<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Extracciones/ExtractionService.php';
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/src/Agent/AgentScopeResolver.php';
require_once dirname(__DIR__) . '/src/Agent/AgentOperationProtocolRegistry.php';
require_once dirname(__DIR__) . '/src/Agent/AgentActionService.php';

use App\Extracciones\ExtractionService;

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) { $failures++; }
};

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "[SKIP] PDO SQLite no está disponible." . PHP_EOL;
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE core_extraction_batches (id INTEGER PRIMARY KEY, batch_name TEXT, batch_uid TEXT, query_text TEXT, source_app TEXT, raw_payload_json TEXT)");
$pdo->exec("CREATE TABLE core_extraction_records (id INTEGER PRIMARY KEY, batch_id INTEGER, business_name TEXT, address TEXT, website TEXT, phone_number TEXT, emails_json TEXT, introduction TEXT, image_path TEXT, source_payload_json TEXT, status TEXT, created_at TEXT, updated_at TEXT)");
$pdo->exec("CREATE TABLE core_extraction_agent_events (id INTEGER PRIMARY KEY AUTOINCREMENT, record_id INTEGER, event_type TEXT, actor_type TEXT, actor_reference TEXT, payload_json TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)");
$pdo->exec("CREATE TABLE settings (`key` TEXT PRIMARY KEY, value TEXT)");
$pdo->prepare("INSERT INTO settings (`key`, `value`) VALUES (:key, :value)")
    ->execute([':key' => 'extractions_integration_v1', ':value' => '{"is_enabled":true,"can_read_records":true}']);
$pdo->exec("INSERT INTO core_extraction_batches VALUES (1, 'Madrid julio', 'batch-1', 'talleres Madrid', 'app_scrapper', '{}')");
$pdo->exec("INSERT INTO core_extraction_records (id, batch_id, business_name, address, website, phone_number, emails_json, introduction, image_path, source_payload_json, status, created_at, updated_at) VALUES (1, 1, 'Taller Uno', 'Calle Uno', 'https://uno.test', '600000000', '[\"hola@uno.test\"]', 'Taller especializado en restauración.', '', '{\"kind\":\"scraper\"}', 'pending_review', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");

$service = new ExtractionService($pdo);
$list = $service->list(['q' => 'restauración']);
$assert(($list['total'] ?? 0) === 1, 'La API de extracciones puede filtrar por introducción.');
$detail = $service->detail(1) ?? [];
$assert(($detail['introduction'] ?? '') === 'Taller especializado en restauración.', 'El detalle expone la descripción enriquecida.');
$assert(($detail['source_payload']['kind'] ?? '') === 'scraper', 'El detalle conserva el payload de app_scrapper.');
$updated = $service->update(1, ['qualification_status' => 'prioritario', 'tags_text' => 'taller, local', 'linked_entity_type' => 'prospect', 'linked_entity_id' => 7], 'test-agent');
$assert(($updated['qualification_status'] ?? '') === 'prioritario' && ($updated['linked_entity_id'] ?? 0) === 7, 'El agente puede curar y enlazar una extracción sin convertirla.');
$contact = $service->registerContactAttempt(1, ['channel' => 'email', 'contact_status' => 'contacted', 'note' => 'Enviado por canal core'], 'test-agent');
$assert(($contact['contact_status'] ?? '') === 'contacted', 'El registro de contacto actualiza estado sin enviar comunicación.');
$assert(count($service->events(1)) >= 2, 'Las mutaciones agenticas quedan auditadas.');

$agentAction = (new App\Agent\AgentActionService($pdo, ['scopes' => ['extractions:read']]))
    ->execute('list_extractions', []);
$agentData = (array) ($agentAction['data'] ?? []);
$assert(($agentAction['ok'] ?? false) === true, 'El wrapper agentico de extracciones devuelve 200 con el servicio core.');
$assert(array_key_exists('entity_id', $agentData) && $agentData['entity_id'] === null, 'El listado agentico de extracciones no inventa entity_id.');
$assert(($agentData['canonical_url'] ?? '') === '/api/v1/extractions', 'El wrapper de extracciones conserva la URL canónica.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
