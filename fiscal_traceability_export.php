<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';
if (!CRM_INSTALLED) {
    http_response_code(503);
    exit('CRM no instalado');
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/src/Billing/Verifactu/FiscalTraceabilityExportService.php';

use App\Billing\Verifactu\FiscalTraceabilityExportService;

$currentUser = auth_get_current_user($pdo);
if (!$currentUser) {
    http_response_code(401);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Sesión requerida');
}

try {
    $export = (new FiscalTraceabilityExportService($pdo))->createInspectionZip();
    $path = (string) $export['path'];
    $filename = (string) $export['filename'];
    if (!is_file($path)) {
        throw new RuntimeException('El expediente fiscal no se pudo materializar.');
    }

    header('Content-Type: application/zip');
    header('Content-Length: ' . (string) filesize($path));
    header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
    header('Cache-Control: no-store, private');
    readfile($path);
    @unlink($path);
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No se pudo generar el expediente de trazabilidad fiscal: ' . $e->getMessage();
}
