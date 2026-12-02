<?php
require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_planner.ver_todos'], ['GET']);
if (!$guard['ok']) return $guard;

require_once __DIR__ . '/../../../auth.php';
require_once __DIR__ . '/../../../src/Pdf/PdfRenderer.php';
require_once __DIR__ . '/../lib/route_plan_pdf.php';

global $pdo;

$planId = max(0, (int) ($_GET['plan_id'] ?? 0));

try {
    $payload = work_reports_route_plan_payload($pdo, $planId);
    $html = work_reports_render_route_plan_pdf_html($payload, true);
    $pdf = (new \App\Pdf\PdfRenderer())->render($html, 'A4', 'portrait');
    $plan = is_array($payload['plan'] ?? null) ? $payload['plan'] : [];
    $title = trim((string) ($plan['title'] ?? 'parte-operativo'));
    $slug = preg_replace('/[^a-z0-9]+/i', '-', strtolower($title)) ?: 'parte-operativo';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $slug . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
} catch (Throwable $e) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No se pudo exportar el PDF: ' . $e->getMessage();
    exit;
}
