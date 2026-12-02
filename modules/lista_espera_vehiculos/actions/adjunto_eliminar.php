<?php
/**
 * Elimina un adjunto de una entrada (borra la fila y el fichero físico si existe).
 */

require_once __DIR__ . '/_guard.php';
$guard = lev_action_bootstrap(['lev_ficha.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';

$adjuntoId = (int) ($_POST['adjunto_id'] ?? 0);
if ($adjuntoId <= 0) {
    return ['ok' => false, 'error' => 'Falta el identificador del adjunto.'];
}

try {
    $stmt = $pdo->prepare('SELECT * FROM lev_adjuntos WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $adjuntoId]);
    $adjunto = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($adjunto)) {
        return ['ok' => false, 'error' => 'El adjunto ya no existe.'];
    }

    $pdo->prepare('DELETE FROM lev_adjuntos WHERE id = :id')->execute([':id' => $adjuntoId]);

    // Borra el fichero físico si está bajo el directorio del módulo.
    if (function_exists('app_module_upload_dir')) {
        $dir = app_module_upload_dir('lista_espera_vehiculos', 'adjuntos');
        $nombre = basename((string) ($adjunto['ruta'] ?? ''));
        $ruta = rtrim((string) $dir, '/') . '/' . $nombre;
        if ($nombre !== '' && is_file($ruta)) {
            @unlink($ruta);
        }
    }
} catch (Throwable $e) {
    error_log('[lista_espera_vehiculos] adjunto_eliminar: ' . $e->getMessage());

    return ['ok' => false, 'error' => 'No se pudo eliminar el adjunto.'];
}

return ['ok' => true, 'message' => 'Adjunto eliminado.'];
