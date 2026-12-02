<?php
/**
 * gobc_cfg_empresa_pdf · Sube un PDF (escritura, tarjeta de empresa, membrete
 * existente…), extrae su texto y detecta ahí CIF/NIF, email y teléfono con
 * patrones (nada inventado: lo que no se reconoce se deja en blanco para que
 * el usuario lo revise antes de guardar). Campo de subida: empresa_pdf.
 * No guarda nada: el frontend rellena el formulario y el usuario confirma
 * con "Guardar datos de empresa".
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_base_action_bootstrap(__FILE__, ['gobc_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

if (empty($_FILES['empresa_pdf']['tmp_name']) || !is_uploaded_file($_FILES['empresa_pdf']['tmp_name'])) {
    return gob_action_respond(['ok' => false, 'msg' => 'No se recibió ningún fichero.', 'type' => 'error']);
}
if ((int)($_FILES['empresa_pdf']['error'] ?? 0) !== UPLOAD_ERR_OK) {
    return gob_action_respond(['ok' => false, 'msg' => 'Error en la subida del fichero (código ' . (int)$_FILES['empresa_pdf']['error'] . ').', 'type' => 'error']);
}
if ((int)($_FILES['empresa_pdf']['size'] ?? 0) > 15 * 1024 * 1024) {
    return gob_action_respond(['ok' => false, 'msg' => 'El fichero supera el máximo de 15 MB.', 'type' => 'error']);
}

$bytes  = (string)@file_get_contents($_FILES['empresa_pdf']['tmp_name']);
$nombre = (string)($_FILES['empresa_pdf']['name'] ?? 'documento');

if (strncmp($bytes, '%PDF', 4) !== 0) {
    return gob_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Sube un fichero PDF.']);
}
$texto = gob_pdf_extract_text($bytes);
if (strlen(trim($texto)) < 10) {
    return gob_action_respond(['ok' => false, 'type' => 'warning',
        'msg' => 'El PDF no tiene capa de texto legible (probablemente es un escaneo). Rellena los datos a mano.']);
}

$campos = [];

if (preg_match('/\b([ABCDEFGHJNPQRSUVW]\d{7}[0-9A-J]|\d{8}[A-Z])\b/', strtoupper($texto), $m)) {
    $campos['cif'] = $m[1];
}
if (preg_match('/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', $texto, $m)) {
    $campos['email'] = $m[0];
}
if (preg_match('/(?:\+34[\s.\-]?)?\b[6789]\d{2}[\s.\-]?\d{3}[\s.\-]?\d{3}\b/', $texto, $m)) {
    $campos['telefono'] = trim((string)preg_replace('/[\s.\-]/', ' ', $m[0]));
}

if (!$campos) {
    return gob_action_respond(['ok' => false, 'type' => 'warning',
        'msg' => 'Se leyó el texto de «' . $nombre . '» pero no se reconoció CIF, email ni teléfono en un formato estándar. Cópialos a mano del documento.']);
}

$detectados = implode(', ', array_map(fn($k) => ['cif' => 'CIF/NIF', 'email' => 'email', 'telefono' => 'teléfono'][$k], array_keys($campos)));
gob_audit('config', 'gob_settings', 0, 'empresa_pdf', 'fichero', null, $nombre . ' → ' . $detectados);

return gob_action_respond([
    'ok'     => true,
    'campos' => $campos,
    'msg'    => 'Detectado en «' . $nombre . '»: ' . $detectados . '. Revisa los campos y pulsa Guardar.',
]);
