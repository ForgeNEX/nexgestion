<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · perfil_export.
 *
 * Descarga un perfil de configuración como JSON legible, listo para importarlo
 * en otra instalación del módulo. Emite su propio cuerpo y hace `return;`.
 *
 * Sin `id` (o con id=0) exporta la configuración actual sin haberla guardado
 * antes como perfil.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_config.gestionar'], ['GET', 'POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/campos.php';

if (!function_exists('cv_perfil_payload')) {
    function cv_perfil_payload(): array {
        $pdo = $GLOBALS['pdo'];
        $q = function (string $sql) use ($pdo): array {
            try { return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: []; }
            catch (Throwable $e) { return []; }
        };
        $ajustes = [];
        foreach ($q('SELECT clave, valor FROM cv_settings ORDER BY clave') as $r) {
            $ajustes[(string)$r['clave']] = (string)$r['valor'];
        }
        return [
            'modulo'    => 'captacion_vehiculos',
            'version'   => defined('CV_VERSION') ? CV_VERSION : '?',
            'generado'  => cv_now(),
            'pestanas'  => $q('SELECT clave, nombre, icono, orden, oculto, es_sistema FROM cv_pestanas ORDER BY orden, id'),
            'bloques'   => $q('SELECT clave, nombre, icono, pestana, orden, oculto, es_sistema FROM cv_bloques ORDER BY orden, id'),
            'campos'    => $q('SELECT bloque, clave, etiqueta, tipo, obligatorio, valor_defecto, ayuda, validaciones, lista,
                                      relacion, formula, orden, oculto, en_tabla, filtrable, exportable, es_sistema, protegido
                               FROM cv_campos ORDER BY orden, id'),
            'opciones'  => $q('SELECT lista, clave, etiqueta, color, icono, orden, es_defecto, oculto, es_sistema
                               FROM cv_opciones ORDER BY lista, orden, id'),
            'checklist' => $q('SELECT clave, nombre, orden, acepta_adjunto, adjunto_obligatorio, obligatorio_inventario,
                                      es_sistema, oculto FROM cv_doc_items ORDER BY orden, id'),
            'ajustes'   => $ajustes,
        ];
    }
}

$src = $_POST + $_GET;
$id  = (int)($src['id'] ?? 0);

if (!cv_es_admin()) {
    if (!headers_sent()) header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Sin permiso</title></head><body '
       . 'style="font-family:Segoe UI,Arial,sans-serif;padding:28px;color:#0f172a"><p style="font-size:13px">'
       . 'Solo un administrador puede exportar la configuración del módulo.</p></body></html>';
    return;
}

$nombre = 'captacion_configuracion';
if ($id > 0) {
    $row = cv_fetch('cv_perfiles', $id);
    if (!$row) {
        if (!headers_sent()) header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Perfil no encontrado</title></head><body '
           . 'style="font-family:Segoe UI,Arial,sans-serif;padding:28px;color:#0f172a"><p style="font-size:13px">'
           . 'Ese perfil ya no existe.</p></body></html>';
        return;
    }
    $payload = json_decode((string)$row['payload'], true);
    if (!is_array($payload)) $payload = [];
    $payload['perfil'] = ['nombre' => (string)$row['nombre'], 'descripcion' => (string)$row['descripcion'],
                          'guardado_en' => (string)$row['created_at'], 'guardado_por' => (string)$row['usuario']];
    $slug = preg_replace('/[^A-Za-z0-9_-]+/', '_', cv_sin_acentos((string)$row['nombre']));
    $nombre = 'captacion_perfil_' . trim((string)$slug, '_');
} else {
    $payload = cv_perfil_payload();
}
$payload['exportado_en'] = cv_now();

$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if ($json === false) {
    if (!headers_sent()) header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Error</title></head><body '
       . 'style="font-family:Segoe UI,Arial,sans-serif;padding:28px"><p style="font-size:13px">No se pudo generar el JSON: '
       . s(json_last_error_msg()) . '.</p></body></html>';
    return;
}

$fichero = $nombre . '_' . cv_now('Ymd_His') . '.json';
if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fichero . '"');
    header('Content-Length: ' . strlen($json));
}
echo $json;
return;
