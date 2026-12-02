<?php
/**
 * Sube un adjunto (foto o documento) de una entrada. Los ficheros se guardan en
 * el directorio de subidas del módulo del core (`app_module_upload_dir`), nunca
 * dentro del propio módulo.
 */

require_once __DIR__ . '/_guard.php';
$guard = lev_action_bootstrap(['lev_ficha.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';

$id = (int) ($_POST['entrada_id'] ?? $_POST['id'] ?? 0);
$entrada = $id > 0 ? lev_obtener_entrada($pdo, $id) : null;
if ($entrada === null) {
    return ['ok' => false, 'error' => 'La entrada no existe o fue eliminada.'];
}

$fichero = $_FILES['adjunto'] ?? null;
if (!is_array($fichero) || (int) ($fichero['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    return ['ok' => false, 'error' => 'No se recibió ningún fichero válido.'];
}

$tam = (int) ($fichero['size'] ?? 0);
if ($tam <= 0 || $tam > 10 * 1024 * 1024) {
    return ['ok' => false, 'error' => 'El fichero está vacío o supera 10 MB.'];
}

$nombreOriginal = (string) ($fichero['name'] ?? 'adjunto');
$ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
$permitidas = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'heic'];
if (!in_array($ext, $permitidas, true)) {
    return ['ok' => false, 'error' => 'Formato no permitido. Usa imágenes o PDF.'];
}

if (!function_exists('app_module_upload_dir')) {
    return ['ok' => false, 'error' => 'El almacenamiento de subidas del core no está disponible en esta instalación.'];
}

try {
    $dir = app_module_upload_dir('lista_espera_vehiculos', 'adjuntos');
    if (!is_string($dir) || $dir === '') {
        return ['ok' => false, 'error' => 'No se pudo resolver el directorio de subidas.'];
    }
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $seguro = bin2hex(random_bytes(8)) . '.' . $ext;
    $destino = rtrim($dir, '/') . '/' . $seguro;
    if (!move_uploaded_file((string) $fichero['tmp_name'], $destino)) {
        return ['ok' => false, 'error' => 'No se pudo guardar el fichero subido.'];
    }
    // Ruta relativa a uploads/media para servirla luego.
    $rutaRel = 'uploads/media/lista_espera_vehiculos/adjuntos/' . $seguro;

    $pdo->prepare('INSERT INTO lev_adjuntos (entrada_id, nombre, ruta, mime, tamano, created_by_user_id, created_at) VALUES (:eid, :nombre, :ruta, :mime, :tam, :uid, :ahora)')
        ->execute([
            ':eid' => $id,
            ':nombre' => mb_substr($nombreOriginal, 0, 190),
            ':ruta' => $rutaRel,
            ':mime' => (string) ($fichero['type'] ?? ''),
            ':tam' => $tam,
            ':uid' => (int) ($GLOBALS['current_user_id'] ?? 0) ?: null,
            ':ahora' => lev_now(),
        ]);
} catch (Throwable $e) {
    error_log('[lista_espera_vehiculos] adjunto_subir: ' . $e->getMessage());

    return ['ok' => false, 'error' => 'No se pudo subir el adjunto.'];
}

return ['ok' => true, 'message' => 'Adjunto subido.'];
