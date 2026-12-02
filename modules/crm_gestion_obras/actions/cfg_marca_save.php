<?php
/**
 * cfg_marca_save · Guarda la marca en documentos (go_settings, grupo 'empresa'):
 * condiciones comerciales y textos legales que se estampan en presupuestos,
 * contratos, certificados y facturas PDF (go_pdf_shell y plantillas propias).
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../includes/engine.php';

$condiciones = trim((string)($_POST['condiciones_comerciales'] ?? ''));
$legales     = trim((string)($_POST['textos_legales'] ?? ''));

$errors = [];
if ($condiciones === '') $errors['condiciones_comerciales'] = 'Las condiciones comerciales no pueden quedar vacías (van en cada presupuesto).';
if ($legales === '')     $errors['textos_legales'] = 'Los textos legales no pueden quedar vacíos (pie obligatorio de los documentos).';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

try {
    $oldCond = go_setting_get('go_condiciones_comerciales');
    go_setting_set('go_condiciones_comerciales', $condiciones, 'empresa');
    go_setting_set('go_textos_legales', $legales, 'empresa');
    go_audit('config', 'go_settings', 0, 'editar', 'marca_documentos', $oldCond === $condiciones ? null : 'condiciones', 'actualizado');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Marca en documentos guardada. Los próximos PDF (presupuestos, certificados, facturas) ya la incluyen.', 'type' => 'success'];
