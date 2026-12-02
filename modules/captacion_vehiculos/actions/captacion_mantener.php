<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · captacion_mantener.
 *
 * «Mantener activa» desde la ficha (BUILD_SPEC §3.3): reinicia el contador de
 * inactividad y limpia el preaviso de archivado. Está limitado a
 * `cv_mantener_activa_max` veces consecutivas (por defecto 2): superado el
 * límite se rechaza y se explica que hay que registrar un contacto real, que es
 * lo único que vuelve a poner el contador a cero de verdad.
 *
 * El contador se reinicia con cualquier actividad real (contacto, cambio de
 * estado, edición…) desde las acciones que llaman a cv_touch().
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
$c  = $id ? cv_captacion($id) : null;
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación no existe o fue eliminada.']);
}
if (!empty($c['archivado_en'])) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta captación ya está archivada. Reactívala desde el archivo para volver a trabajarla.']);
}
if (cv_estado_cerrado($c['estado'] ?? null)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'La captación está cerrada: no se archiva por inactividad y no necesita mantenerse activa.']);
}

$max   = max(0, (int)cv_setting_get('cv_mantener_activa_max', 2));
$veces = (int)($c['mantener_activa_veces'] ?? 0);
if ($veces >= $max) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Ya has mantenido activa esta captación ' . $veces . ' ' . ($veces === 1 ? 'vez' : 'veces')
               . ' seguidas (máximo ' . $max . '). Para seguir manteniéndola en el pipeline tienes que registrar un '
               . 'contacto real con el propietario: cualquier contacto, cambio de estado o nota reinicia el contador.']);
}

$ahora = cv_now();
$pdo->prepare('UPDATE cv_captaciones
                  SET ultima_actividad = ?, aviso_archivo_en = NULL, mantener_activa_veces = ?,
                      updated_at = ?, updated_by = ?
                WHERE id = ?')
    ->execute([$ahora, $veces + 1, $ahora, cv_current_user_name(), $id]);

$c['ultima_actividad'] = $ahora;
$restan = cv_dias_para_archivo($c);

cv_audit($id, 'archivo', 'Mantener activa', 'Uso ' . $veces . ' de ' . $max, 'Uso ' . ($veces + 1) . ' de ' . $max,
         'El comercial pidió mantener la captación activa sin registrar contacto.');

return cv_action_respond([
    'ok'     => true,
    'msg'    => 'Captación mantenida activa'
              . ($restan !== null ? '. Vuelve a contar desde hoy: se archivaría en ' . $restan . ' día(s) sin actividad' : '')
              . '. Te queda' . (($max - $veces - 1) === 1 ? ' 1 uso' : 'n ' . ($max - $veces - 1) . ' usos')
              . ' antes de tener que registrar un contacto real.',
    'veces'  => $veces + 1,
    'max'    => $max,
    'restan' => $restan,
]);
