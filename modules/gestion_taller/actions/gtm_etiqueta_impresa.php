<?php
/** Etiqueta QR · deja constancia de cada impresión (quién y cuántas). */
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gtm_etiqueta.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/movil.php';

$gtmPdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : $pdo;
$gtmId = (int) ($_POST['work_order_id'] ?? 0);
if (!gtm_puede($gtmPdo, 'etiqueta')) {
    return gtm_sin_permiso('etiqueta');
}
if ($gtmId <= 0 || gtot_orden_taller($gtmPdo, $gtmId) === null) {
    return ['ok' => false, 'error' => 'No se encontró la orden.'];
}
$gtmCopias = max(1, min(48, (int) ($_POST['copias'] ?? 1)));
$gtmFormato = (string) ($_POST['formato'] ?? '');
$gtmCodigo = gtm_codigo_orden($gtmPdo, $gtmId);
$gtmPdo->prepare('UPDATE mod_gt_etiquetas SET impresiones = impresiones + ?, ultima_impresion = ? WHERE work_order_id = ?')->execute([$gtmCopias, gtot_now(), $gtmId]);
gtm_registrar($gtmPdo, $gtmId, (int) ($GLOBALS['current_user_id'] ?? 0) ?: null, 'etiqueta', 'Imprimió la etiqueta ' . gtm_codigo_mostrar($gtmCodigo), $gtmCopias . ' copia(s) · ' . (gtm_etiqueta_formatos()[$gtmFormato]['label'] ?? $gtmFormato), (string) ($_POST['canal'] ?? '') === 'movil' ? 'movil' : 'escritorio');
return ['ok' => true, 'message' => 'Impresión registrada.'];
