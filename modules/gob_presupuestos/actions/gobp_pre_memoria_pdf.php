<?php
/**
 * gobp_pre_memoria_pdf · Sube una memoria de calidades en PDF (o TXT), extrae
 * el texto y lo devuelve para el asistente (que lo analiza con gobp_pre_memoria).
 * HONESTO: si el PDF es escaneado (sin capa de texto) lo dice — no inventa.
 * Campo de subida: memoria_pdf (multipart/form-data). Respuesta JSON.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuesto_form.crear'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

if (empty($_FILES['memoria_pdf']['tmp_name']) || !is_uploaded_file($_FILES['memoria_pdf']['tmp_name'])) {
    return gob_action_respond(['ok' => false, 'msg' => 'No se recibió ningún fichero.', 'type' => 'error']);
}
if ((int)($_FILES['memoria_pdf']['error'] ?? 0) !== UPLOAD_ERR_OK) {
    return gob_action_respond(['ok' => false, 'msg' => 'Error en la subida del fichero (código ' . (int)$_FILES['memoria_pdf']['error'] . ').', 'type' => 'error']);
}
if ((int)($_FILES['memoria_pdf']['size'] ?? 0) > 15 * 1024 * 1024) {
    return gob_action_respond(['ok' => false, 'msg' => 'El fichero supera el máximo de 15 MB.', 'type' => 'error']);
}

$bytes = (string)@file_get_contents($_FILES['memoria_pdf']['tmp_name']);
$nombre = (string)($_FILES['memoria_pdf']['name'] ?? 'memoria');

if (strncmp($bytes, '%PDF', 4) === 0) {
    $texto = gobp_pdf_extract_text($bytes);
    if (strlen(trim($texto)) < 40) {
        return gob_action_respond(['ok' => false, 'type' => 'warning',
            'msg' => 'El PDF no tiene capa de texto legible (probablemente es un escaneo). Pega el texto de la memoria a mano o sube un PDF digital / .txt.']);
    }
} else {
    // TXT u otro texto plano: validar que sea texto de verdad, no un binario
    $texto = $bytes;
    $muestra = substr($texto, 0, 2000);
    $noImprimibles = strlen((string)preg_replace('/[\x09\x0A\x0D\x20-\x7E\x80-\xFF]/', '', $muestra));
    if ($texto === '' || $noImprimibles > strlen($muestra) * 0.1) {
        return gob_action_respond(['ok' => false, 'type' => 'error',
            'msg' => 'Formato no reconocido: sube un PDF con texto o un fichero .txt.']);
    }
    if (!preg_match('//u', $texto)) {
        $conv = '';
        for ($i = 0, $len = strlen($texto); $i < $len; $i++) {
            $c = ord($texto[$i]);
            $conv .= $c < 0x80 ? $texto[$i] : chr(0xC0 | ($c >> 6)) . chr(0x80 | ($c & 0x3F));
        }
        $texto = $conv;
    }
}

// Límite razonable para el analizador (memorias muy largas: los primeros 60k bastan)
if (strlen($texto) > 60000) $texto = substr($texto, 0, 60000);

gob_audit('presupuestos', 'gob_presupuestos', 0, 'memoria_pdf', 'fichero', null, $nombre . ' (' . strlen($texto) . ' chars)');

return gob_action_respond([
    'ok'    => true,
    'texto' => $texto,
    'msg'   => 'Texto extraído de «' . $nombre . '» (' . number_format(strlen($texto), 0, ',', '.') . ' caracteres). Analizando capítulos…',
]);
