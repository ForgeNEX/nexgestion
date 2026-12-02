<?php
/** App móvil del taller · lector QR (jsQR, Apache-2.0) para navegadores sin BarcodeDetector (iPhone). */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtm_movil.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
$gtmJs = __DIR__ . '/../assets/js/vendor/jsQR.js';
if (!is_file($gtmJs)) {
    http_response_code(503);
    return ['ok' => false, 'error' => 'El lector no está disponible.'];
}
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: private, max-age=86400');
readfile($gtmJs);
exit;
