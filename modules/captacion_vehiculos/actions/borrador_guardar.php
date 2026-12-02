<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · borrador_guardar.
 *
 * Persiste el borrador del formulario de alta (BUILD_SPEC §4 · form.php) en
 * `cv_settings` con la clave `cv_borrador_<user_id>`, para que lo que el
 * comercial lleva escrito sobreviva a cambiar de equipo o de navegador (en el
 * dispositivo ya lo guarda `localStorage`).
 *
 * Contrato:
 *   payload  → JSON del formulario (objeto campo => valor).
 *   vaciar=1 → descarta el borrador guardado.
 *
 * Responde SIN `msg`: el guardado es automático cada pocos segundos y no debe
 * lanzar un toast en cada latido. Solo los errores hablan.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_form.crear', 'capt_form.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$uid   = cv_current_user_id();
$clave = 'cv_borrador_' . $uid;

if (!empty($_POST['vaciar'])) {
    cv_setting_set($clave, '');
    return cv_action_respond(['ok' => true, 'vaciado' => true]);
}

$payload = (string)($_POST['payload'] ?? '');
if (trim($payload) === '') {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se ha recibido ningún borrador que guardar.']);
}

// Solo se acepta JSON bien formado: el borrador se vuelve a inyectar en el
// formulario y no puede ser texto arbitrario.
$datos = json_decode($payload, true);
if (!is_array($datos)) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El borrador recibido no es válido.']);
}

// Nunca se guardan tokens de duplicado ni ficheros dentro del borrador.
foreach (['dup_token', 'dup_forzar_token', 'payload'] as $k) unset($datos[$k]);

$sobre = [
    'guardado_en' => cv_now(),
    'usuario'     => cv_current_user_name(),
    'captacion_id'=> (int)($_POST['captacion_id'] ?? 0),
    'campos'      => $datos,
];
$json = (string)json_encode($sobre, JSON_UNESCAPED_UNICODE);

// cv_settings.valor es TEXT: se acota para no guardar barbaridades si alguien
// pega un texto enorme en una nota interna.
if (strlen($json) > 200000) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El borrador es demasiado grande para guardarse en el servidor.']);
}

$ok = cv_setting_set($clave, $json);
return cv_action_respond([
    'ok'          => $ok,
    'guardado_en' => $sobre['guardado_en'],
    'type'        => $ok ? 'success' : 'error',
] + ($ok ? [] : ['msg' => 'No se ha podido guardar el borrador en el servidor. Sigue guardado en este equipo.']));
