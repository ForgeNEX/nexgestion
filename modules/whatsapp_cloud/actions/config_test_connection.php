<?php
/**
 * whatsapp · Comprueba la conexión con WhatsApp Cloud API.
 *  - solo_comprobar=1 → GET a la Graph API sobre el número (no envía nada) y guarda
 *    conexion_numero / conexion_nombre si Meta los devuelve.
 *  - si no, envía un mensaje de prueba al `telefono` indicado.
 * Ambos caminos devuelven error controlado sin red (timeout de wa_api_request).
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/whatsapp_api.php';

$boot = wa_action_bootstrap(['wa_configuracion.gestionar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

if (!wa_api_configurada($pdo)) {
    return ['ok' => false, 'error' => 'La conexión no está configurada: guarda primero el Phone Number ID y el token de acceso en la pestaña Conexión.'];
}

$soloComprobar = (string) ($_POST['solo_comprobar'] ?? '0') === '1';

if ($soloComprobar) {
    $inicio = microtime(true);
    try {
        $res = wa_api_request($pdo, 'GET', '');
    } catch (Throwable $e) {
        $res = ['ok' => false, 'status' => 0, 'body' => [], 'error' => $e->getMessage()];
    }
    $ms = (int) round((microtime(true) - $inicio) * 1000);
    if (!$res['ok']) {
        $detalle = (string) ($res['error'] ?? 'Error desconocido');
        $status = (int) ($res['status'] ?? 0);
        $prefijo = $status > 0 ? 'Meta respondió HTTP ' . $status . ': ' : 'No se pudo contactar con la Graph API: ';
        return ['ok' => false, 'error' => $prefijo . $detalle, 'status' => $status, 'ms' => $ms];
    }
    $body = is_array($res['body'] ?? null) ? $res['body'] : [];
    $numero = trim((string) ($body['display_phone_number'] ?? ''));
    $nombre = trim((string) ($body['verified_name'] ?? ''));
    $calidad = trim((string) ($body['quality_rating'] ?? ''));
    try {
        if ($numero !== '') { wa_set_setting($pdo, 'conexion_numero', $numero); }
        if ($nombre !== '') { wa_set_setting($pdo, 'conexion_nombre', $nombre); }
    } catch (Throwable $e) {
        // No bloquea la comprobación: el resultado de la API ya es correcto.
    }
    $partes = [];
    if ($nombre !== '') { $partes[] = 'nombre visible «' . $nombre . '»'; }
    if ($numero !== '') { $partes[] = 'número ' . $numero; }
    if ($calidad !== '') { $partes[] = 'calidad ' . $calidad; }
    $mensaje = 'Conexión correcta' . ($partes ? ' (' . implode(', ', $partes) . ')' : '') . '.';
    return [
        'ok' => true,
        'mensaje' => $mensaje,
        'numero' => $numero,
        'nombre' => $nombre,
        'calidad' => $calidad,
        'ms' => $ms,
    ];
}

$telefonoRaw = trim((string) ($_POST['telefono'] ?? ''));
if ($telefonoRaw === '') {
    return ['ok' => false, 'error' => 'Indica el teléfono de destino para el mensaje de prueba.'];
}
$telefono = wa_normalize_phone($telefonoRaw);
if ($telefono === '' || strlen(ltrim($telefono, '+')) < 8 || strlen(ltrim($telefono, '+')) > 15) {
    return ['ok' => false, 'error' => 'El teléfono no es válido. Usa formato internacional, por ejemplo +34 600 000 000.'];
}

$inicio = microtime(true);
try {
    $envio = wa_api_send_test($pdo, $telefono);
} catch (Throwable $e) {
    $envio = ['ok' => false, 'wa_message_id' => null, 'error' => $e->getMessage()];
}
$ms = (int) round((microtime(true) - $inicio) * 1000);

if (empty($envio['ok'])) {
    return ['ok' => false, 'error' => 'No se pudo enviar el mensaje de prueba a ' . wa_format_phone($telefono) . ': ' . (string) ($envio['error'] ?? 'error desconocido'), 'ms' => $ms];
}

try { wa_set_setting($pdo, 'conexion_ultimo_test_en', date('Y-m-d H:i:s')); } catch (Throwable $e) {}

return [
    'ok' => true,
    'mensaje' => 'Mensaje de prueba enviado a ' . wa_format_phone($telefono) . '. Comprueba que llega al teléfono.',
    'wa_message_id' => $envio['wa_message_id'] ?? null,
    'telefono' => $telefono,
    'ms' => $ms,
];
