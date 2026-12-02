<?php
/**
 * gobc_cfg_marca_save · Guarda la marca en documentos (gob_settings, grupo 'empresa'):
 * condiciones comerciales y textos legales que se estampan en presupuestos,
 * contratos, certificados y facturas PDF (gob_pdf_shell y plantillas propias).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_base_action_bootstrap(__FILE__, ['gobc_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$condiciones = trim((string)($_POST['condiciones_comerciales'] ?? ''));
$legales     = trim((string)($_POST['textos_legales'] ?? ''));

$errors = [];
if ($condiciones === '') $errors['condiciones_comerciales'] = 'Las condiciones comerciales no pueden quedar vacías (van en cada presupuesto).';
if ($legales === '')     $errors['textos_legales'] = 'Los textos legales no pueden quedar vacíos (pie obligatorio de los documentos).';
if ($errors) return ['ok' => false, 'msg' => 'Revisa los campos marcados: no se ha guardado nada.', 'type' => 'error', 'errors' => $errors, 'old' => $_POST];

try {
    $oldCond = gob_setting_get('gob_condiciones_comerciales');
    gob_setting_set('gob_condiciones_comerciales', $condiciones, 'empresa');
    gob_setting_set('gob_textos_legales', $legales, 'empresa');
    gob_audit('config', 'gob_settings', 0, 'editar', 'marca_documentos', $oldCond === $condiciones ? null : 'condiciones', 'actualizado');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Marca en documentos guardada. Los próximos PDF (presupuestos, certificados, facturas) ya la incluyen.', 'type' => 'success'];
