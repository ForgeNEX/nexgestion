<?php
/**
 * gobc_cfg_marca_pdf · Sube un PDF con condiciones comerciales o textos legales
 * ya redactados y devuelve su texto extraído para volcarlo en el campo elegido
 * (condiciones_comerciales | textos_legales). No guarda nada: el usuario revisa
 * el texto en el textarea y confirma con "Guardar marca". Campo de subida:
 * marca_pdf; campo de destino: campo=condiciones_comerciales|textos_legales.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_base_action_bootstrap(__FILE__, ['gobc_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$campo = trim((string)($_POST['campo'] ?? ''));
if (!in_array($campo, ['condiciones_comerciales', 'textos_legales'], true)) {
    return gob_action_respond(['ok' => false, 'msg' => 'Campo de destino no válido.', 'type' => 'error']);
}

if (empty($_FILES['marca_pdf']['tmp_name']) || !is_uploaded_file($_FILES['marca_pdf']['tmp_name'])) {
    return gob_action_respond(['ok' => false, 'msg' => 'No se recibió ningún fichero.', 'type' => 'error']);
}
if ((int)($_FILES['marca_pdf']['error'] ?? 0) !== UPLOAD_ERR_OK) {
    return gob_action_respond(['ok' => false, 'msg' => 'Error en la subida del fichero (código ' . (int)$_FILES['marca_pdf']['error'] . ').', 'type' => 'error']);
}
if ((int)($_FILES['marca_pdf']['size'] ?? 0) > 15 * 1024 * 1024) {
    return gob_action_respond(['ok' => false, 'msg' => 'El fichero supera el máximo de 15 MB.', 'type' => 'error']);
}

$bytes  = (string)@file_get_contents($_FILES['marca_pdf']['tmp_name']);
$nombre = (string)($_FILES['marca_pdf']['name'] ?? 'documento');

if (strncmp($bytes, '%PDF', 4) !== 0) {
    return gob_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Sube un fichero PDF.']);
}
$texto = gob_pdf_extract_text($bytes);
if (strlen(trim($texto)) < 10) {
    return gob_action_respond(['ok' => false, 'type' => 'warning',
        'msg' => 'El PDF no tiene capa de texto legible (probablemente es un escaneo). Pega el texto a mano.']);
}
if (strlen($texto) > 20000) $texto = substr($texto, 0, 20000);

gob_audit('config', 'gob_settings', 0, 'marca_pdf', 'fichero', null, $nombre . ' → ' . $campo . ' (' . strlen($texto) . ' chars)');

return gob_action_respond([
    'ok'    => true,
    'campo' => $campo,
    'texto' => $texto,
    'msg'   => 'Texto extraído de «' . $nombre . '» (' . number_format(strlen($texto), 0, ',', '.') . ' caracteres). Revísalo y pulsa Guardar marca.',
]);
