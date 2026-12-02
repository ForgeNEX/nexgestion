<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · perfil_save.
 *
 * Guarda la configuración actual completa (pestañas, bloques, campos,
 * desplegables, checklist y ajustes) como un perfil con nombre, para poder
 * volver a ella o llevársela a otra instalación.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_config.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/campos.php';

if (!function_exists('cv_cfg_log')) {
    function cv_cfg_log(string $ambito, string $objeto, string $accion, string $detalle = '', $old = null, $new = null): void {
        try {
            $st = $GLOBALS['pdo']->prepare('INSERT INTO cv_config_log
                (ambito, objeto, accion, detalle, usuario_id, usuario, created_at) VALUES (?,?,?,?,?,?,?)');
            $st->execute([$ambito, $objeto, $accion, $detalle, cv_current_user_id(), cv_current_user_name(), cv_now()]);
        } catch (Throwable $e) { error_log('[captacion config_log] ' . $e->getMessage()); }
        cv_audit(null, 'config', $ambito . ' · ' . $objeto, $old, $new, $accion . ($detalle !== '' ? ' — ' . $detalle : ''));
    }
}

if (!function_exists('cv_perfil_payload')) {
    /** Fotografía completa de la configuración actual del módulo. */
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

if (!cv_es_admin()) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Solo un administrador puede cambiar la configuración del módulo.']);
}

$pdo    = $GLOBALS['pdo'];
$id     = (int)($_POST['id'] ?? 0);
$nombre = trim((string)($_POST['nombre'] ?? ''));
$desc   = trim((string)($_POST['descripcion'] ?? ''));

if ($nombre === '') {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ponle un nombre al perfil para poder reconocerlo después.']);
}

$payload = cv_perfil_payload();
$json    = json_encode($payload, JSON_UNESCAPED_UNICODE);
if ($json === false) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No se pudo serializar la configuración actual: ' . json_last_error_msg() . '.']);
}

$resumen = count($payload['campos']) . ' campos · ' . count($payload['bloques']) . ' bloques · '
         . count($payload['pestanas']) . ' pestañas · ' . count($payload['opciones']) . ' opciones · '
         . count($payload['checklist']) . ' documentos · ' . count($payload['ajustes']) . ' ajustes';

if ($id > 0) {
    $row = cv_fetch('cv_perfiles', $id);
    if (!$row) return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ese perfil ya no existe.']);
    $pdo->prepare('UPDATE cv_perfiles SET nombre = ?, descripcion = ?, payload = ?, usuario = ?, created_at = ? WHERE id = ?')
        ->execute([$nombre, $desc, $json, cv_current_user_name(), cv_now(), $id]);
    cv_cfg_log('perfil', $nombre, 'editar', 'Perfil sobrescrito con la configuración actual · ' . $resumen);
    return cv_action_respond(['ok' => true, 'id' => $id,
        'msg' => 'Perfil «' . $nombre . '» actualizado con la configuración actual (' . $resumen . ').']);
}

$pdo->prepare('INSERT INTO cv_perfiles (nombre, descripcion, payload, usuario, created_at) VALUES (?,?,?,?,?)')
    ->execute([$nombre, $desc, $json, cv_current_user_name(), cv_now()]);

cv_cfg_log('perfil', $nombre, 'crear', 'Perfil guardado · ' . $resumen);

return cv_action_respond(['ok' => true, 'id' => (int)$pdo->lastInsertId(),
    'msg' => 'Perfil «' . $nombre . '» guardado (' . $resumen . ').']);
