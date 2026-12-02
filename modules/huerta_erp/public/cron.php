<?php
/**
 * Sincronización programada (alias huerta/cron). AUTOCONTENIDO. GET o POST.
 * Autenticación: ?token=<cron_token> o cabecera X-Huerta-Token (ajuste cron_token).
 * Hace:
 *   1. Sincroniza las operadoras con conector api_rest cuyo intervalo sync_cada_min haya vencido
 *      (hoy; y además ayer mientras no pase la hora de corte de cerradas, p. ej. 18:00).
 *   2. Vuelca a tec_posiciones las posiciones de los fichajes geolocalizados de hoy (fichador del core).
 * Parámetros opcionales: fecha=Y-m-d (fuerza esa fecha), forzar=1 (ignora el intervalo).
 * Ejemplo crontab:  *\/5 7-21 * * *  curl -fsS "https://CRM/public.php?alias=huerta/cron&token=XXXX"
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
if (!in_array($__hueMetodo, ['GET', 'POST'], true)) {
    $__hueResponder(405, ['ok' => false, 'error' => 'Método no permitido.']);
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
require_once dirname(__DIR__) . '/includes/tec_conectores.php';

try {
    $token = tec_ajuste($pdo, 'cron_token', '');
    $recibido = (string) ($_GET['token'] ?? ($_POST['token'] ?? ($_SERVER['HTTP_X_HUERTA_TOKEN'] ?? '')));
    if ($token === '' || $recibido === '' || !hash_equals($token, $recibido)) {
        $__hueResponder(401, ['ok' => false, 'error' => 'No autorizado: token de cron no válido (Ajustes → Integraciones).']);
        return;
    }
    @set_time_limit(300);
    $forzar = !empty($_GET['forzar']) || !empty($_POST['forzar']);
    $fechaPedida = tec_date((string) ($_GET['fecha'] ?? ($_POST['fecha'] ?? '')));
    $fechas = [$fechaPedida ?: tec_today()];
    if ($fechaPedida === '' && substr(tec_now(), 11, 5) < (tec_time(tec_ajuste($pdo, 'hora_corte_cerradas', '18:00')) ?: '18:00')) {
        $fechas[] = (new DateTimeImmutable('yesterday', tec_tz()))->format('Y-m-d');
    }
    $out = ['ok' => true, 'ahora' => tec_now(), 'sync' => [], 'posiciones' => null];
    $vencidas = null;
    foreach ($fechas as $i => $fecha) {
        // La primera fecha decide qué operadoras tocan; la segunda (ayer) repite solo esas.
        if ($i === 0) {
            $r = tec_conector_sync_todas($pdo, $fecha, 'cron', !$forzar);
            $vencidas = array_map(static fn($x) => (int) ($x['operadora_id'] ?? 0), $r['resultados']);
        } else {
            $r = ['ok' => true, 'mensaje' => '', 'resultados' => []];
            foreach (array_filter((array) $vencidas) as $opId) {
                $op = tec_operadoras($pdo, false)[$opId] ?? null;
                if ($op) {
                    $x = tec_conector_sync($pdo, $op, $fecha, 'cron');
                    $r['resultados'][] = $x;
                    $r['mensaje'] .= ($r['mensaje'] !== '' ? ' — ' : '') . $x['mensaje'];
                }
            }
        }
        $out['sync'][] = ['fecha' => $fecha, 'ok' => $r['ok'], 'mensaje' => $r['mensaje'], 'operadoras' => count($r['resultados'])];
    }
    try {
        tec_fichador_volcar_posiciones($pdo, tec_tecnicos($pdo));
        $out['posiciones'] = 'ok';
    } catch (Throwable $e) {
        $out['posiciones'] = 'error: ' . $e->getMessage();
    }
    tec_ajuste_set($pdo, 'cron_ultima_ejecucion', tec_now());
    $__hueResponder(200, $out);
} catch (Throwable $e) {
    error_log('[huerta_erp] cron: ' . $e->getMessage());
    $__hueResponder(500, ['ok' => false, 'error' => 'Error interno en la sincronización programada.']);
}
