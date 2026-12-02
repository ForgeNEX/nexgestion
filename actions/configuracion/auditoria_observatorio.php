<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/helpers.php';
require_once dirname(__DIR__, 2) . '/src/Audit/audit.php';
require_once dirname(__DIR__, 2) . '/src/Application/Service/ActivityObservatoryService.php';
require_once dirname(__DIR__, 2) . '/actions/_http_gate.php';

use App\Application\Service\ActivityObservatoryService;

crm_guard_direct_action_request($pdo, dirname(__DIR__, 2));

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');

$userId = max(0, (int) ($_GET['user_id'] ?? 0));
$agentProfileId = max(0, (int) ($_GET['agent_profile_id'] ?? 0));
$eventLimit = max(1, min(100, (int) ($_GET['limit'] ?? 40)));
$sinceAuditId = isset($_GET['since_audit_id']) ? max(0, (int) $_GET['since_audit_id']) : null;
$sinceAgentActivityId = isset($_GET['since_agent_activity_id']) ? max(0, (int) $_GET['since_agent_activity_id']) : null;

try {
    $service = new ActivityObservatoryService($pdo);
    $payload = $userId > 0
        ? ['ok' => true, 'detail' => $service->userDetail($userId, $eventLimit)]
        : ($agentProfileId > 0
            ? ['ok' => true, 'detail' => $service->agentDetail($agentProfileId, $eventLimit)]
            : ['ok' => true, 'snapshot' => $service->snapshot($eventLimit, $sinceAuditId, $sinceAgentActivityId)]);
    if (($userId > 0 || $agentProfileId > 0) && $payload['detail'] === null) {
        http_response_code(404);
        $payload = ['ok' => false, 'error' => 'Entidad no encontrada.'];
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('auditoria_observatorio.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo consultar el observatorio.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
