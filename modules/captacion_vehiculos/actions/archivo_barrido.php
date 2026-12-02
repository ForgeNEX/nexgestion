<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · archivo_barrido — barrido de archivado automático.
 *
 * Lo llama el panel de forma perezosa (cvPost en segundo plano, como mucho una
 * vez al día: la marca se guarda en localStorage) y no bloquea el render. Toda
 * la lógica vive en cv_archivo_barrido(): preaviso N días antes del umbral y
 * archivado al alcanzarlo, con su notificación y su entrada de auditoría.
 * Es idempotente: repetirlo el mismo día no duplica avisos.
 */

require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_panel.ver'], ['POST', 'GET']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

if ((int)cv_setting_get('cv_archivo_activo', 1) !== 1) {
    return cv_action_respond(['ok' => true, 'type' => 'success', 'activo' => false,
        'avisadas' => 0, 'archivadas' => 0, 'msg' => '']);
}

try {
    $res = cv_archivo_barrido();
} catch (Throwable $e) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No se pudo ejecutar el barrido de archivado: ' . $e->getMessage()]);
}

$avisadas   = (int)($res['avisadas'] ?? 0);
$archivadas = (int)($res['archivadas'] ?? 0);

$msg = '';
if ($archivadas > 0 || $avisadas > 0) {
    $partes = [];
    if ($archivadas > 0) $partes[] = $archivadas . ' captación' . ($archivadas === 1 ? '' : 'es') . ' archivada' . ($archivadas === 1 ? '' : 's') . ' por inactividad';
    if ($avisadas > 0)   $partes[] = $avisadas . ' con preaviso de archivado';
    $msg = ucfirst(implode(' y ', $partes)) . '.';
}

return cv_action_respond([
    'ok'         => true,
    'type'       => 'success',
    'activo'     => true,
    'avisadas'   => $avisadas,
    'archivadas' => $archivadas,
    'msg'        => $msg,
]);
