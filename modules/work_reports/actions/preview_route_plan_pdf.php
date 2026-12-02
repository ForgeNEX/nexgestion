<?php
require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_planner.ver_todos'], ['GET']);
if (!$guard['ok']) return $guard;

require_once __DIR__ . '/../../../auth.php';
require_once __DIR__ . '/../lib/route_plan_pdf.php';

header('Content-Type: text/html; charset=utf-8');
global $pdo;

$planId = max(0, (int) ($_GET['plan_id'] ?? 0));

try {
    $payload = work_reports_route_plan_payload($pdo, $planId);
    echo work_reports_render_route_plan_pdf_html($payload, false);
    exit;
} catch (Throwable $e) {
    http_response_code(400);
    echo '<!doctype html><html lang="es"><body style="font-family:Arial,sans-serif;padding:24px;color:#991b1b"><h1>No se pudo generar la vista previa</h1><p>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p></body></html>';
    exit;
}
