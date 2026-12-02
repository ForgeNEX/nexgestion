<?php

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/src/Billing/DocumentContext.php';
require_once __DIR__ . '/src/Billing/DocumentRenderer.php';
require_once __DIR__ . '/src/Billing/DocumentExportService.php';
require_once __DIR__ . '/src/Pdf/PdfRenderer.php';
require_once __DIR__ . '/src/Modulos/GestorModulos.php';

use App\Modulos\GestorModulos;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    http_response_code(405); exit('Método no permitido.');
}
$user = auth_get_current_user($pdo);
if (!$user) { http_response_code(401); exit('Sesión requerida.'); }
$groupId = (int) ($user['group_id'] ?? 0);
$type = strtolower(trim((string) ($_GET['type'] ?? '')));
$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0 || !in_array($type, ['billing', 'budget', 'expense'], true)) { http_response_code(422); exit('Documento no válido.'); }
$modules = new GestorModulos($pdo, __DIR__);
$permission = $type === 'expense' ? 'gastos.ver' : 'propuestas_presupuestos.ver';
if (!$modules->tienePermiso('crm_core', $permission, $groupId)) { http_response_code(403); exit('No tienes permiso para exportar este documento.'); }
try {
    $export = (new DocumentExportService($pdo))->build($type, $id, $groupId);
    if (strtolower((string) ($_GET['format'] ?? '')) === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($export, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    $html = BillingDocumentRenderer::renderPage($export['document'], $export['business'], $export['lines'], $export['runtime'], ['title' => pathinfo($export['filename'], PATHINFO_FILENAME), 'for_pdf' => true]);
    (new \App\Pdf\PdfRenderer())->download($html, $export['filename']);
} catch (Throwable $e) {
    http_response_code(404); echo 'No se pudo exportar el documento: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
}
