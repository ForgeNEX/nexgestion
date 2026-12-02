<?php
/**
 * Webhook de órdenes de operadora (alias huerta/webhook). AUTOCONTENIDO.
 *
 * POST JSON. Autenticación (una de):
 *   - token:  ?token=<webhook_token>  o cabecera  X-Huerta-Token: <webhook_token>
 *   - firma:  X-Huerta-Signature: sha256=<hex HMAC-SHA256 del cuerpo> con el secreto de la operadora
 *             (tec_operadoras.webhook_secret) o, si no tiene, con webhook_token.
 * Cuerpo:
 *   {"operadora":"OBREMO","orden":{...}}          una orden
 *   {"operadora":"OBREMO","ordenes":[{...},...]}  lista (máx. 500)
 *   {"operadora":"OBREMO", "id":"PP800…", ...}    una orden en la raíz
 * Campos de orden: columnas de tec_ordenes o sus alias (id/codigo/orden, comercializadora/marca,
 * tipo, estado, fecha, hora, franja "09:00 (09:00 - 12:00)", cliente, direccion, cp, poblacion,
 * telefono, email, tecnico (código/usuario/nombre), lat, lng, observaciones…). Cada orden puede
 * traer su propia "operadora". Upsert idempotente con origen 'webhook'.
 * Respuesta JSON: {ok, recibidas, nuevas, actualizadas, sin_cambios, cerradas, errores[]}
 */

$__hueMetodo = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
}
$__hueResponder = static function (int $code, array $body): void {
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
};
if ($__hueMetodo !== 'POST') {
    $__hueResponder(405, ['ok' => false, 'error' => 'Método no permitido: usa POST con JSON.']);
    return;
}
if (!(($GLOBALS['pdo'] ?? null) instanceof PDO)) {
    foreach ([dirname(__DIR__, 3) . '/db.php', dirname(__DIR__, 2) . '/db.php'] as $__hueBoot) {
        if (is_file($__hueBoot)) {
            require_once $__hueBoot;
            break;
        }
    }
}
if (!(($GLOBALS['pdo'] ?? null) instanceof PDO) && !(($pdo ?? null) instanceof PDO)) {
    $__hueResponder(503, ['ok' => false, 'error' => 'Base de datos no disponible.']);
    return;
}
if (($GLOBALS['pdo'] ?? null) instanceof PDO) {
    $pdo = $GLOBALS['pdo'];
}
require_once dirname(__DIR__) . '/includes/tec_fibra.php';

try {
    $raw = (string) file_get_contents('php://input');
    if (strlen($raw) > 5 * 1048576) {
        $__hueResponder(413, ['ok' => false, 'error' => 'Cuerpo demasiado grande (máx. 5 MB).']);
        return;
    }
    $json = json_decode($raw, true);
    if (!is_array($json)) {
        $__hueResponder(400, ['ok' => false, 'error' => 'El cuerpo no es JSON válido.']);
        return;
    }
    // Operadora de cabecera (para la firma con su secreto).
    $opCab = null;
    if (isset($json['operadora']) && is_scalar($json['operadora'])) {
        $opCab = ctype_digit((string) $json['operadora']) ? (tec_operadoras($pdo, false)[(int) $json['operadora']] ?? null) : tec_fib_resolver_operadora($pdo, (string) $json['operadora']);
    }
    // Autenticación.
    $token = tec_ajuste($pdo, 'webhook_token', '');
    $recibido = (string) ($_GET['token'] ?? ($_SERVER['HTTP_X_HUERTA_TOKEN'] ?? ''));
    $firma = strtolower((string) ($_SERVER['HTTP_X_HUERTA_SIGNATURE'] ?? ''));
    $firma = str_starts_with($firma, 'sha256=') ? substr($firma, 7) : $firma;
    $autorizado = false;
    if ($token !== '' && $recibido !== '' && hash_equals($token, $recibido)) {
        $autorizado = true;
    } elseif ($firma !== '') {
        $secreto = trim((string) ($opCab['webhook_secret'] ?? '')) !== '' ? (string) $opCab['webhook_secret'] : $token;
        if ($secreto !== '' && hash_equals(hash_hmac('sha256', $raw, $secreto), $firma)) {
            $autorizado = true;
        }
    }
    if (!$autorizado) {
        $__hueResponder(401, ['ok' => false, 'error' => 'No autorizado: token o firma no válidos.']);
        return;
    }
    if (isset($json['ordenes']) && is_array($json['ordenes'])) {
        $lista = array_values(array_filter($json['ordenes'], 'is_array'));
    } elseif (isset($json['orden']) && is_array($json['orden'])) {
        $lista = [$json['orden']];
    } else {
        $solo = $json;
        unset($solo['operadora']);
        $lista = [$solo];
    }
    if (count($lista) > 500) {
        $__hueResponder(413, ['ok' => false, 'error' => 'Máximo 500 órdenes por llamada.']);
        return;
    }
    $res = ['ok' => true, 'recibidas' => count($lista), 'nuevas' => 0, 'actualizadas' => 0, 'sin_cambios' => 0, 'cerradas' => 0, 'errores' => [], 'ids' => []];
    $inicio = tec_now();
    $ops = [];
    foreach ($lista as $i => $rec) {
        $n = tec_fib_normalizar($pdo, $rec, ['operadora_id' => $opCab ? (int) $opCab['id'] : 0]);
        if ($n['error'] !== '') {
            $res['errores'][] = 'Orden ' . ($i + 1) . ': ' . $n['error'];
            continue;
        }
        $d = $n['datos'];
        $d['payload_json'] = mb_substr((string) json_encode($rec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 60000);
        try {
            $r = tec_fib_upsert($pdo, $d, 'webhook');
            $res[$r['accion'] === 'nueva' ? 'nuevas' : ($r['accion'] === 'actualizada' ? 'actualizadas' : 'sin_cambios')]++;
            if ($r['cerrada']) {
                $res['cerradas']++;
            }
            $res['ids'][] = ['codigo' => $d['codigo_externo'], 'id' => $r['id'], 'accion' => $r['accion']];
            $ops[(int) $d['operadora_id']] = true;
        } catch (Throwable $e) {
            $res['errores'][] = 'Orden ' . ($i + 1) . ' (' . $d['codigo_externo'] . '): ' . $e->getMessage();
        }
    }
    $msg = $res['recibidas'] . ' recibidas · ' . $res['nuevas'] . ' nuevas · ' . $res['actualizadas'] . ' actualizadas · ' . $res['cerradas'] . ' cerradas' . ($res['errores'] ? ' · ' . count($res['errores']) . ' con error' : '');
    foreach (array_keys($ops ?: [($opCab ? (int) $opCab['id'] : 0) => true]) as $opId) {
        $pdo->prepare('INSERT INTO tec_sync_log (operadora_id, inicio, fin, estado, nuevas, actualizadas, cerradas, mensaje, origen) VALUES (:o, :i, :f, :e, :n, :a, :c, :m, :g)')
            ->execute([':o' => $opId ?: null, ':i' => $inicio, ':f' => tec_now(), ':e' => $res['errores'] ? ($res['nuevas'] + $res['actualizadas'] + $res['sin_cambios'] > 0 ? 'parcial' : 'error') : 'ok',
                ':n' => $res['nuevas'], ':a' => $res['actualizadas'], ':c' => $res['cerradas'], ':m' => mb_substr($msg . ($res['errores'] ? ': ' . implode(' | ', array_slice($res['errores'], 0, 5)) : ''), 0, 2000), ':g' => 'webhook']);
    }
    $res['ok'] = $res['errores'] === [] || ($res['nuevas'] + $res['actualizadas'] + $res['sin_cambios']) > 0;
    $res['mensaje'] = $msg;
    $__hueResponder($res['ok'] ? 200 : 422, $res);
} catch (Throwable $e) {
    error_log('[huerta_erp] webhook: ' . $e->getMessage());
    $__hueResponder(500, ['ok' => false, 'error' => 'Error interno al procesar las órdenes.']);
}
