<?php
/** Resguardo de entrada · «Descargar PDF» (desde Recepción o la orden). Lógica en lib/resguardo.php. */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gt_recepcion.ver', 'gtot_orden.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/resguardo.php';

$gtresPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;
$gtresId = (int) ($_GET['id'] ?? $_GET['order_id'] ?? 0);
if (gtres_datos($gtresPdo, $gtresId) === null) {
    return ['ok' => false, 'error' => 'La orden no existe.'];
}
$gtresFirmar = !empty($_GET['firmar']); // «para firmar»: sin firmas digitales, con huecos para firmar en papel
$gtresPdf = gtres_pdf($gtresPdo, $gtresId, $gtresFirmar);
if ($gtresPdf !== null) {
    header('Content-Type: application/pdf');
    // En línea: el PDF se abre en la pestaña nueva (se ve, y desde ahí se descarga o imprime).
    header('Content-Disposition: inline; filename="' . gtres_nombre_fichero($gtresPdo, $gtresId, $gtresFirmar) . '"');
    header('Content-Length: ' . strlen($gtresPdf));
    echo $gtresPdf;
    exit;
}
// Sin generador de PDF en esta instalación: el resguardo listo para «Guardar como PDF» del navegador.
header('Content-Type: text/html; charset=utf-8');
echo str_replace('<body style="margin:0">', '<body style="margin:0"><div style="font:13px sans-serif;background:#fff7ed;border:1px solid #f59e0b;padding:10px 14px;margin:10px" class="no-imprimir">El servidor no ha podido generar el PDF. Usa <b>Imprimir › Guardar como PDF</b> de tu navegador (Ctrl+P). <button onclick="window.print()">Imprimir / Guardar como PDF</button></div><style>@media print{.no-imprimir{display:none}}</style>', gtres_documento($gtresPdo, $gtresId, $gtresFirmar));
exit;
