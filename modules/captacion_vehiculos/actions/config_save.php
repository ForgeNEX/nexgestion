<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · config_save.
 *
 * Guarda los ajustes generales del módulo (cv_settings): archivado automático
 * (global y por estado), preaviso, límite de «Mantener activa», días sin
 * contacto que generan tarea, avisos de vencimiento del compromiso, umbrales de
 * duplicado y activación individual de cada notificación.
 *
 * IMPORTANTE (regla del BUILD_SPEC): cv_setting_set() devuelve true SOLO si el
 * valor se relee igual. Aquí se comprueba SIEMPRE ese retorno y, si algún
 * ajuste no se guarda, se informa del error real — nunca un «Guardado
 * correctamente» en falso.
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

if (!cv_es_admin()) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Solo un administrador puede cambiar la configuración del módulo.']);
}

$entero = function (string $campo, int $min, int $max, int $def): int {
    $v = $_POST[$campo] ?? null;
    if ($v === null || $v === '') return $def;
    return max($min, min($max, (int)$v));
};
$flag = function (string $campo): string {
    return !empty($_POST[$campo]) ? '1' : '0';
};

$bloqueoPct = $entero('cv_dup_bloqueo_pct', 1, 100, 90);
$avisoPct   = $entero('cv_dup_aviso_pct', 1, 100, 60);
if ($avisoPct > $bloqueoPct) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'El umbral de aviso (' . $avisoPct . ' %) no puede ser mayor que el de bloqueo (' . $bloqueoPct . ' %).']);
}

// Umbral por estado: solo los estados con valor > 0 entran en el JSON.
$porEstado = [];
$in = $_POST['dias_estado'] ?? [];
if (is_array($in)) {
    foreach (cv_opciones('estado', true) as $clave => $o) {
        if (!isset($in[$clave])) continue;
        $v = trim((string)$in[$clave]);
        if ($v === '') continue;
        $n = (int)$v;
        if ($n > 0) $porEstado[(string)$clave] = min(3650, $n);
    }
}

$valores = [
    'cv_archivo_activo'           => $flag('cv_archivo_activo'),
    'cv_archivo_dias'             => (string)$entero('cv_archivo_dias', 1, 3650, 30),
    // JSON_FORCE_OBJECT: sin entradas, json_encode([]) daría «[]» y el ajuste
    // dejaría de parecer un objeto clave/valor al leerlo o exportarlo.
    'cv_archivo_dias_por_estado'  => json_encode($porEstado, JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT),
    'cv_archivo_preaviso_dias'    => (string)$entero('cv_archivo_preaviso_dias', 0, 90, 3),
    'cv_mantener_activa_max'      => (string)$entero('cv_mantener_activa_max', 0, 20, 2),
    'cv_dias_sin_contacto_tarea'  => (string)$entero('cv_dias_sin_contacto_tarea', 0, 365, 7),
    'cv_compromiso_aviso_dias'    => (string)$entero('cv_compromiso_aviso_dias', 0, 365, 15),
    'cv_compromiso_aviso_dias2'   => (string)$entero('cv_compromiso_aviso_dias2', 0, 365, 5),
    'cv_inventario_exigir_docs'   => $flag('cv_inventario_exigir_docs'),
    'cv_dup_bloqueo_pct'          => (string)$bloqueoPct,
    'cv_dup_aviso_pct'            => (string)$avisoPct,
    'cv_reactivar_sin_aprobacion' => $flag('cv_reactivar_sin_aprobacion'),
    'cv_notif_duplicado'          => $flag('cv_notif_duplicado'),
    'cv_notif_archivo'            => $flag('cv_notif_archivo'),
    'cv_notif_traspaso'           => $flag('cv_notif_traspaso'),
    'cv_notif_reactivacion'       => $flag('cv_notif_reactivacion'),
    'cv_notif_compromiso'         => $flag('cv_notif_compromiso'),
];

$cambiados = [];
$fallidos  = [];
foreach ($valores as $clave => $nuevo) {
    $actual = (string)cv_setting_get($clave, '');
    if ($actual === (string)$nuevo) continue;
    if (cv_setting_set($clave, $nuevo)) {
        $cambiados[] = $clave;
        cv_cfg_log('ajuste', $clave, 'editar', '', $actual, $nuevo);
    } else {
        $fallidos[] = $clave;
    }
}

if ($fallidos) {
    return cv_action_respond([
        'ok'   => false,
        'type' => 'error',
        'msg'  => 'No se han podido guardar estos ajustes: ' . implode(', ', $fallidos)
                . '. El valor no quedó escrito en la base de datos (revisa los permisos de la tabla cv_settings).'
                . ($cambiados ? ' Sí se guardaron: ' . implode(', ', $cambiados) . '.' : ''),
        'fallidos'  => $fallidos,
        'guardados' => $cambiados,
    ]);
}

if (!$cambiados) {
    return cv_action_respond(['ok' => true, 'type' => 'info', 'msg' => 'No había cambios que guardar.', 'guardados' => []]);
}

return cv_action_respond([
    'ok'        => true,
    'guardados' => $cambiados,
    'msg'       => count($cambiados) === 1
        ? 'Ajuste guardado y comprobado en la base de datos.'
        : count($cambiados) . ' ajustes guardados y comprobados en la base de datos.',
]);
