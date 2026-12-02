<?php
/**
 * Conectores de órdenes por operadora (Teleco, Obremo, Endesa…).
 *
 * tec_operadoras.conector:
 *   manual  → sin sincronización (alta a mano).
 *   excel   → plan B: volcado del Excel/CSV desde Órdenes → Importar (aquí no-op con mensaje).
 *   webhook → la operadora empuja las órdenes a public/webhook.php (aquí no-op con mensaje).
 *   api_rest→ conector REST genérico configurable (este fichero).
 *
 * Configuración api_rest (columnas de tec_operadoras):
 *   api_base_url           https://api.operadora.es/v1   (obligatoria, http/https)
 *   api_endpoint_ordenes   /tecnicos/{usuario}/ordenes?fecha={fecha}   (obligatorio; ruta relativa o URL absoluta)
 *   api_endpoint_cerradas  /ordenes/cerradas?desde={fecha}             (opcional; sus órdenes se dan por "realizado" si no traen estado)
 *   api_auth               none | bearer | basic | apikey
 *   api_usuario            usuario global (basic) — en modo por técnico se usa el de cada credencial
 *   api_secreto_enc        secreto cifrado (tec_encrypt): token bearer, contraseña basic o API key
 *   api_por_tecnico = 1    itera tec_credenciales de la operadora: una llamada por técnico con SU
 *                          usuario/contraseña (exactamente lo que hoy hace la oficina entrando
 *                          técnico por técnico en el portal). Las órdenes quedan asignadas a ese técnico.
 *   api_mapeo_json         JSON opcional (ver tec_conector_mapeo_ejemplo()):
 *       metodo        "GET" (defecto) | "POST"
 *       cuerpo        objeto JSON enviado en POST (admite placeholders)
 *       headers       cabeceras extra {"Accept":"application/json"}
 *       lista         ruta a la lista de órdenes en la respuesta ("data.orders"; defecto: raíz o
 *                     la primera de data|orders|ordenes|items|results|content que sea lista)
 *       campos        {columna_tec_ordenes: "ruta.json"}; lo no mapeado se reconoce por alias
 *                     (id/codigo/orderId → codigo_externo, cliente, direccion, cp, franja, tipo, estado…)
 *                     La clave especial "tecnico" identifica al técnico (código, usuario de credencial,
 *                     id externo o nombre).
 *       estados       {"CLOSED":"realizado","KO_AUSENTE":"ausente"} texto de la operadora → estado interno
 *                     (sin mapa se traduce por palabras: realizado/finalizada/anulada/ausente…)
 *       defecto       valores por defecto de columnas {"linea":"fibra"}
 *       apikey_header cabecera de la API key (defecto "X-API-Key")
 *       login         {"url":"/auth/login","metodo":"POST","formato":"json|form",
 *                      "cuerpo":{"username":"{usuario}","password":"{password}"},"token":"access_token"}
 *                     obtiene un bearer por contexto (por técnico si api_por_tecnico=1)
 *       paginacion    {"param":"page","inicio":1,"max":20} repite la llamada hasta lista vacía
 *   Placeholders en URLs/cuerpos: {fecha} (Y-m-d), {fecha_dmy} (d/m/Y), {usuario}, {id_externo},
 *   {password} (solo en login), {pagina}.
 *
 * Nada de datos inventados: sin configuración válida se devuelve un error claro.
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';
require_once __DIR__ . '/tec_fibra.php';

if (defined('TEC_CONECTORES_LOADED')) {
    return;
}
define('TEC_CONECTORES_LOADED', 1);

/** Ejemplo documentado de api_mapeo_json (para el formulario de Ajustes). */
function tec_conector_mapeo_ejemplo(): string
{
    return (string) json_encode([
        'metodo' => 'GET',
        'lista' => 'data.orders',
        'campos' => [
            'codigo_externo' => 'id', 'marca' => 'brand', 'tipo_trabajo' => 'type', 'estado' => 'status',
            'fecha' => 'appointment.date', 'franja_inicio' => 'appointment.from', 'franja_fin' => 'appointment.to',
            'cliente_nombre' => 'customer.name', 'direccion' => 'customer.address', 'codigo_postal' => 'customer.zip',
            'poblacion' => 'customer.city', 'telefono' => 'customer.phone', 'email' => 'customer.email', 'tecnico' => 'technician.login',
        ],
        'estados' => ['DONE' => 'realizado', 'CANCELLED' => 'cancelada', 'ABSENT' => 'ausente'],
        'defecto' => ['linea' => 'fibra'],
        'login' => ['url' => '/auth/login', 'metodo' => 'POST', 'formato' => 'json', 'cuerpo' => ['username' => '{usuario}', 'password' => '{password}'], 'token' => 'access_token'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** Operadoras activas con conector api_rest (opcionalmente de una línea). */
function tec_conector_operadoras_api(PDO $pdo, string $linea = ''): array
{
    return array_filter(tec_operadoras($pdo, true, $linea), static fn($o) => (string) $o['conector'] === 'api_rest');
}

/** Lee una ruta "a.b.0.c" de un array. */
function tec_conector_ruta(mixed $data, string $ruta): mixed
{
    if ($ruta === '') {
        return $data;
    }
    foreach (explode('.', $ruta) as $k) {
        if (is_array($data) && array_key_exists($k, $data)) {
            $data = $data[$k];
        } else {
            return null;
        }
    }
    return $data;
}

/** Sustituye placeholders {x} (url-encoded si $url). */
function tec_conector_plantilla(string $t, array $vars, bool $url = true): string
{
    return (string) preg_replace_callback('/\{([a-z_]+)\}/', static function ($m) use ($vars, $url) {
        if (!array_key_exists($m[1], $vars)) {
            return $m[0];
        }
        return $url ? rawurlencode((string) $vars[$m[1]]) : (string) $vars[$m[1]];
    }, $t);
}

function tec_conector_plantilla_arr(mixed $v, array $vars): mixed
{
    if (is_array($v)) {
        return array_map(static fn($x) => tec_conector_plantilla_arr($x, $vars), $v);
    }
    return is_string($v) ? tec_conector_plantilla($v, $vars, false) : $v;
}

/** URL completa desde base + endpoint (relativo o absoluto). */
function tec_conector_url(string $base, string $endpoint, array $vars): string
{
    $endpoint = tec_conector_plantilla(trim($endpoint), $vars);
    if (preg_match('#^https?://#i', $endpoint)) {
        return $endpoint;
    }
    return rtrim($base, '/') . '/' . ltrim($endpoint, '/');
}

/**
 * Petición HTTP. $body: array (JSON o form según $formato) o string. Devuelve [status, cuerpo, error].
 */
function tec_conector_http(string $metodo, string $url, array $headers = [], mixed $body = null, string $formato = 'json', int $timeout = 20): array
{
    if (!preg_match('#^https?://#i', $url)) {
        return [0, '', 'URL no válida: ' . $url];
    }
    $metodo = strtoupper($metodo) === 'POST' ? 'POST' : 'GET';
    $h = ['Accept' => 'application/json', 'User-Agent' => 'NEXGESTION-huerta_erp/1.0'] + $headers;
    $payload = null;
    if ($metodo === 'POST') {
        if (is_array($body)) {
            if ($formato === 'form') {
                $payload = http_build_query($body);
                $h['Content-Type'] = 'application/x-www-form-urlencoded';
            } else {
                $payload = (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $h['Content-Type'] = 'application/json';
            }
        } elseif (is_string($body)) {
            $payload = $body;
        } else {
            $payload = '';
        }
    }
    $lineas = [];
    foreach ($h as $k => $v) {
        $lineas[] = $k . ': ' . str_replace(["\r", "\n"], '', (string) $v);
    }
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => $lineas,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS];
        if ($metodo === 'POST') {
            $opt[CURLOPT_POST] = true;
            $opt[CURLOPT_POSTFIELDS] = $payload;
        }
        curl_setopt_array($ch, $opt);
        $resp = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return [$status, $resp === false ? '' : (string) $resp, $err];
    }
    $ctx = stream_context_create(['http' => ['method' => $metodo, 'timeout' => $timeout, 'ignore_errors' => true, 'follow_location' => 0,
        'header' => implode("\r\n", $lineas) . "\r\n", 'content' => $payload ?? '']]);
    $resp = @file_get_contents($url, false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $l) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $l, $m)) {
            $status = (int) $m[1];
        }
    }
    return [$status, $resp === false ? '' : (string) $resp, $resp === false ? 'Sin respuesta del servidor' : ''];
}

/** Configuración de mapeo decodificada (array vacío si no hay o es inválida). */
function tec_conector_mapeo(array $op): array
{
    $raw = trim((string) ($op['api_mapeo_json'] ?? ''));
    if ($raw === '') {
        return [];
    }
    $j = json_decode($raw, true);
    return is_array($j) ? $j : [];
}

/** Valida la configuración de la operadora. Devuelve '' si es correcta o el mensaje de error. */
function tec_conector_validar(array $op): string
{
    $nombre = (string) ($op['nombre'] ?? 'la operadora');
    if ((string) ($op['conector'] ?? '') !== 'api_rest') {
        $tipo = tec_conectores()[(string) ($op['conector'] ?? 'manual')] ?? (string) ($op['conector'] ?? '');
        return $nombre . ' no tiene conector API (usa «' . $tipo . '»).' . ((string) ($op['conector'] ?? '') === 'excel' ? ' Vuelca su Excel desde Órdenes de fibra → Importar Excel.' : '');
    }
    if (!preg_match('#^https?://[^\s/]+#i', (string) ($op['api_base_url'] ?? ''))) {
        return 'Falta la URL base de la API de ' . $nombre . ' (Ajustes → Operadoras).';
    }
    if (trim((string) ($op['api_endpoint_ordenes'] ?? '')) === '') {
        return 'Falta el endpoint de órdenes de ' . $nombre . ' (Ajustes → Operadoras).';
    }
    if (trim((string) ($op['api_mapeo_json'] ?? '')) !== '' && json_decode((string) $op['api_mapeo_json'], true) === null) {
        return 'El mapeo JSON de ' . $nombre . ' no es un JSON válido.';
    }
    if (!in_array((string) ($op['api_auth'] ?? 'none'), ['none', 'bearer', 'basic', 'apikey'], true)) {
        return 'Tipo de autenticación desconocido para ' . $nombre . '.';
    }
    return '';
}

/**
 * Contextos de llamada: uno global, o uno por técnico con credencial (api_por_tecnico=1).
 * @return list<array{tecnico_id:?int,usuario:string,password:string,id_externo:string,etiqueta:string}>
 */
function tec_conector_contextos(PDO $pdo, array $op): array
{
    if ((int) ($op['api_por_tecnico'] ?? 0) !== 1) {
        return [['tecnico_id' => null, 'usuario' => (string) ($op['api_usuario'] ?? ''), 'password' => tec_decrypt($pdo, (string) ($op['api_secreto_enc'] ?? '')), 'id_externo' => '', 'etiqueta' => 'global']];
    }
    $st = $pdo->prepare("SELECT c.tecnico_id, c.usuario, c.password_enc, c.id_externo, t.nombre, t.apellidos FROM tec_credenciales c
        JOIN tec_tecnicos t ON t.id = c.tecnico_id WHERE c.operadora_id = :op AND t.estado <> 'baja' ORDER BY t.nombre, t.apellidos");
    $st->execute([':op' => (int) $op['id']]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
        if (trim((string) $c['usuario']) === '' && trim((string) $c['id_externo']) === '') {
            continue;
        }
        $out[] = ['tecnico_id' => (int) $c['tecnico_id'], 'usuario' => (string) $c['usuario'], 'password' => tec_decrypt($pdo, (string) $c['password_enc']),
            'id_externo' => (string) $c['id_externo'], 'etiqueta' => trim((string) $c['nombre'] . ' ' . (string) $c['apellidos'])];
    }
    return $out;
}

/** Cabeceras de autenticación para un contexto (puede hacer login). Devuelve [headers, error]. */
function tec_conector_auth(PDO $pdo, array $op, array $ctx, array $map): array
{
    $auth = (string) ($op['api_auth'] ?? 'none');
    $secretoGlobal = tec_decrypt($pdo, (string) ($op['api_secreto_enc'] ?? ''));
    $vars = ['usuario' => $ctx['usuario'], 'password' => $ctx['password'], 'id_externo' => $ctx['id_externo']];
    if (!empty($map['login']) && is_array($map['login'])) {
        $l = $map['login'];
        $url = tec_conector_url((string) $op['api_base_url'], (string) ($l['url'] ?? ''), $vars);
        $body = tec_conector_plantilla_arr($l['cuerpo'] ?? ['username' => '{usuario}', 'password' => '{password}'], $vars);
        [$st, $resp, $err] = tec_conector_http((string) ($l['metodo'] ?? 'POST'), $url, [], $body, (string) ($l['formato'] ?? 'json'));
        if ($st < 200 || $st >= 300) {
            return [[], 'Login rechazado (' . ($st ?: $err) . ') para ' . $ctx['etiqueta']];
        }
        $tok = tec_conector_ruta(json_decode($resp, true), (string) ($l['token'] ?? 'access_token'));
        if (!is_string($tok) || $tok === '') {
            return [[], 'El login de ' . $ctx['etiqueta'] . ' no devolvió token en «' . (string) ($l['token'] ?? 'access_token') . '».'];
        }
        return [['Authorization' => 'Bearer ' . $tok], ''];
    }
    return match ($auth) {
        'bearer' => [['Authorization' => 'Bearer ' . ($ctx['tecnico_id'] !== null && $ctx['password'] !== '' ? $ctx['password'] : $secretoGlobal)], ''],
        'basic' => [['Authorization' => 'Basic ' . base64_encode($ctx['usuario'] . ':' . ($ctx['password'] !== '' ? $ctx['password'] : $secretoGlobal))], ''],
        'apikey' => [[(string) ($map['apikey_header'] ?? 'X-API-Key') => $secretoGlobal], ''],
        default => [[], ''],
    };
}

/** Extrae la lista de registros de una respuesta decodificada. */
function tec_conector_lista(mixed $json, array $map): ?array
{
    if (!is_array($json)) {
        return null;
    }
    if (isset($map['lista'])) {
        $l = tec_conector_ruta($json, (string) $map['lista']);
        return is_array($l) ? array_values(array_filter($l, 'is_array')) : null;
    }
    if (array_is_list($json)) {
        return array_values(array_filter($json, 'is_array'));
    }
    foreach (['data', 'orders', 'ordenes', 'items', 'results', 'content', 'data.orders', 'data.items'] as $k) {
        $l = tec_conector_ruta($json, $k);
        if (is_array($l) && array_is_list($l)) {
            return array_values(array_filter($l, 'is_array'));
        }
    }
    return null;
}

/** Registro crudo → registro con claves de columna según "campos" (conserva el crudo para alias). */
function tec_conector_mapear(array $rec, array $map, bool $cerradas): array
{
    $out = $rec;
    foreach ((array) ($map['campos'] ?? []) as $col => $ruta) {
        $v = tec_conector_ruta($rec, (string) $ruta);
        if ($v !== null && !is_array($v)) {
            $out[(string) $col] = $v;
        }
    }
    $estadoTxt = (string) ($out['estado'] ?? tec_fib_valor(tec_fib_aplanar($rec), 'estado'));
    $estados = (array) ($map['estados'] ?? []);
    if ($estadoTxt !== '' && isset($estados[$estadoTxt]) && tec_estado_orden_valido((string) $estados[$estadoTxt])) {
        $out['estado_origen'] = $estadoTxt;
        $out['estado'] = (string) $estados[$estadoTxt];
    } elseif ($estadoTxt === '' && $cerradas) {
        $out['estado'] = 'realizado';
    }
    foreach ((array) ($map['defecto'] ?? []) as $col => $v) {
        if (!isset($out[$col]) || $out[$col] === '') {
            $out[$col] = $v;
        }
    }
    return $out;
}

/** Descarga los registros de un endpoint para un contexto (con paginación opcional). [lista, error, status] */
function tec_conector_descargar(PDO $pdo, array $op, array $ctx, array $map, string $endpoint, string $fecha): array
{
    [$auth, $err] = tec_conector_auth($pdo, $op, $ctx, $map);
    if ($err !== '') {
        return [[], $err, 0];
    }
    $headers = $auth + array_map('strval', (array) ($map['headers'] ?? []));
    $pag = is_array($map['paginacion'] ?? null) ? $map['paginacion'] : null;
    $pagina = (int) ($pag['inicio'] ?? 1);
    $maxPag = $pag ? max(1, min(50, (int) ($pag['max'] ?? 20))) : 1;
    $todos = [];
    $status = 0;
    for ($i = 0; $i < $maxPag; $i++) {
        $vars = ['fecha' => $fecha, 'fecha_dmy' => tec_fecha_humana($fecha), 'usuario' => $ctx['usuario'], 'id_externo' => $ctx['id_externo'], 'pagina' => $pagina];
        $url = tec_conector_url((string) $op['api_base_url'], $endpoint, $vars);
        if ($pag && !str_contains($endpoint, '{pagina}')) {
            $url .= (str_contains($url, '?') ? '&' : '?') . rawurlencode((string) ($pag['param'] ?? 'page')) . '=' . $pagina;
        }
        $body = isset($map['cuerpo']) ? tec_conector_plantilla_arr($map['cuerpo'], $vars) : null;
        [$status, $resp, $herr] = tec_conector_http((string) ($map['metodo'] ?? 'GET'), $url, $headers, $body);
        if ($status === 0) {
            return [$todos, 'Sin conexión con ' . parse_url($url, PHP_URL_HOST) . ($herr !== '' ? ' (' . $herr . ')' : ''), 0];
        }
        if ($status === 401 || $status === 403) {
            return [$todos, 'Credenciales rechazadas (HTTP ' . $status . ') para ' . $ctx['etiqueta'], $status];
        }
        if ($status < 200 || $status >= 300) {
            return [$todos, 'La API respondió HTTP ' . $status . ' para ' . $ctx['etiqueta'], $status];
        }
        $lista = tec_conector_lista(json_decode($resp, true), $map);
        if ($lista === null) {
            return [$todos, 'Respuesta no reconocida (no es JSON o no contiene la lista «' . (string) ($map['lista'] ?? 'data/orders') . '»)', $status];
        }
        $todos = array_merge($todos, $lista);
        if (!$pag || $lista === []) {
            break;
        }
        $pagina++;
    }
    return [$todos, '', $status];
}

/**
 * Sincroniza las órdenes de una operadora para una fecha.
 * $origen: quién lo lanza (manual|cron|control) — se guarda en tec_sync_log.
 * @return array{ok:bool,mensaje:string,nuevas:int,actualizadas:int,sin_cambios:int,cerradas:int,registros:int,errores:list<string>}
 */
function tec_conector_sync(PDO $pdo, array $operadora, string $fecha, string $origen = 'manual'): array
{
    $res = ['ok' => false, 'mensaje' => '', 'nuevas' => 0, 'actualizadas' => 0, 'sin_cambios' => 0, 'cerradas' => 0, 'registros' => 0, 'errores' => []];
    $fecha = tec_date($fecha) ?: tec_today();
    $nombre = (string) ($operadora['nombre'] ?? '');
    $err = tec_conector_validar($operadora);
    if ($err !== '') {
        $res['mensaje'] = $err;
        return $res;
    }
    $map = tec_conector_mapeo($operadora);
    $inicio = tec_now();
    $pdo->prepare('INSERT INTO tec_sync_log (operadora_id, inicio, estado, origen) VALUES (:o, :i, :e, :g)')
        ->execute([':o' => (int) $operadora['id'], ':i' => $inicio, ':e' => 'en_curso', ':g' => mb_substr($origen, 0, 30)]);
    $logId = (int) $pdo->lastInsertId();
    $ctxs = tec_conector_contextos($pdo, $operadora);
    if ($ctxs === []) {
        $res['errores'][] = 'Modo por técnico activo pero ningún técnico tiene credenciales de ' . $nombre . ' (Técnicos → Credenciales).';
    }
    $lineaDef = in_array((string) $operadora['linea'], ['fibra', 'reformas'], true) ? (string) $operadora['linea'] : 'fibra';
    $okCtx = 0;
    foreach ($ctxs as $ctx) {
        $endpoints = [[(string) $operadora['api_endpoint_ordenes'], false]];
        if (trim((string) ($operadora['api_endpoint_cerradas'] ?? '')) !== '') {
            $endpoints[] = [(string) $operadora['api_endpoint_cerradas'], true];
        }
        $ctxOk = true;
        $sinRed = false;
        foreach ($endpoints as [$ep, $cerr]) {
            [$lista, $e, $st] = tec_conector_descargar($pdo, $operadora, $ctx, $map, $ep, $fecha);
            if ($e !== '') {
                $res['errores'][] = $e;
                $ctxOk = false;
                // Sin conexión con el servidor: no insistir técnico por técnico.
                $sinRed = $st === 0 && str_starts_with($e, 'Sin conexión');
                if ($sinRed) {
                    break;
                }
            }
            foreach ($lista as $rec) {
                $res['registros']++;
                $n = tec_fib_normalizar($pdo, tec_conector_mapear($rec, $map, $cerr), ['operadora_id' => (int) $operadora['id'], 'fecha' => $fecha, 'linea' => $lineaDef, 'tecnico_id' => $ctx['tecnico_id']]);
                if ($n['error'] !== '') {
                    $res['errores'][] = $n['error'];
                    continue;
                }
                $d = $n['datos'];
                if ($ctx['tecnico_id'] !== null) {
                    $d['tecnico_id'] = $ctx['tecnico_id'];
                }
                $d['operadora_id'] = (int) $operadora['id'];
                $d['payload_json'] = mb_substr(tec_json($rec), 0, 60000);
                try {
                    $r = tec_fib_upsert($pdo, $d, 'api');
                    $res[$r['accion'] === 'nueva' ? 'nuevas' : ($r['accion'] === 'actualizada' ? 'actualizadas' : 'sin_cambios')]++;
                    if ($r['cerrada']) {
                        $res['cerradas']++;
                    }
                } catch (Throwable $ex) {
                    $res['errores'][] = (string) ($d['codigo_externo'] ?? '?') . ': ' . $ex->getMessage();
                }
            }
        }
        if ($ctxOk) {
            $okCtx++;
        }
        if ($sinRed) {
            break;
        }
    }
    $res['ok'] = $okCtx > 0 && ($res['errores'] === [] || $res['registros'] > 0);
    $estado = $res['errores'] === [] ? 'ok' : ($res['ok'] ? 'parcial' : 'error');
    $res['mensaje'] = $nombre . ': ' . $res['registros'] . ' órdenes recibidas · ' . $res['nuevas'] . ' nuevas · ' . $res['actualizadas'] . ' actualizadas · ' . $res['cerradas'] . ' cerradas'
        . ($res['errores'] ? ' · ' . count(array_unique($res['errores'])) . ' incidencias: ' . implode(' | ', array_slice(array_unique($res['errores']), 0, 3)) : '');
    $pdo->prepare('UPDATE tec_sync_log SET fin = :f, estado = :e, nuevas = :n, actualizadas = :a, cerradas = :c, mensaje = :m WHERE id = :id')
        ->execute([':f' => tec_now(), ':e' => $estado, ':n' => $res['nuevas'], ':a' => $res['actualizadas'], ':c' => $res['cerradas'], ':m' => mb_substr($res['mensaje'], 0, 2000), ':id' => $logId]);
    $pdo->prepare('UPDATE tec_operadoras SET ultima_sync_at = :f, ultima_sync_estado = :e, ultima_sync_msg = :m, updated_at = :u WHERE id = :id')
        ->execute([':f' => $inicio, ':e' => $estado, ':m' => mb_substr($res['mensaje'], 0, 500), ':u' => tec_now(), ':id' => (int) $operadora['id']]);
    tec_log($pdo, 'operadora', (int) $operadora['id'], 'sync', $res['mensaje']);
    return $res;
}

/**
 * Sincroniza todas las operadoras con API (o una concreta).
 * $soloVencidas: respeta sync_cada_min (cron). Devuelve ['ok','mensaje','resultados'=>list].
 */
function tec_conector_sync_todas(PDO $pdo, string $fecha, string $origen = 'manual', bool $soloVencidas = false, int $operadoraId = 0, string $linea = ''): array
{
    if ($operadoraId > 0) {
        $op = tec_operadoras($pdo, false)[$operadoraId] ?? null;
        if (!$op) {
            return ['ok' => false, 'mensaje' => 'La operadora no existe.', 'resultados' => []];
        }
        $r = tec_conector_sync($pdo, $op, $fecha, $origen);
        return ['ok' => $r['ok'], 'mensaje' => $r['mensaje'], 'resultados' => [$r]];
    }
    $ops = tec_conector_operadoras_api($pdo, $linea);
    if ($ops === []) {
        $excel = array_filter(tec_operadoras($pdo, true, $linea), static fn($o) => (string) $o['conector'] === 'excel');
        return ['ok' => false, 'resultados' => [], 'mensaje' => 'Ninguna operadora tiene la API configurada todavía (Ajustes → Operadoras → conector «API REST»).'
            . ($excel ? ' Mientras tanto, vuelca el Excel de ' . implode(', ', array_map(static fn($o) => (string) $o['nombre'], $excel)) . ' desde Órdenes de fibra → Importar Excel.' : '')];
    }
    $ahora = (new DateTimeImmutable('now', tec_tz()))->getTimestamp();
    $res = [];
    $msgs = [];
    $algunaOk = false;
    foreach ($ops as $op) {
        if ($soloVencidas && !empty($op['ultima_sync_at'])) {
            $ult = (new DateTimeImmutable((string) $op['ultima_sync_at'], tec_tz()))->getTimestamp();
            if ($ahora - $ult < max(1, (int) $op['sync_cada_min']) * 60 - 20) {
                continue;
            }
        }
        $r = tec_conector_sync($pdo, $op, $fecha, $origen);
        $r['operadora_id'] = (int) $op['id'];
        $res[] = $r;
        $msgs[] = $r['mensaje'];
        $algunaOk = $algunaOk || $r['ok'];
    }
    if ($res === []) {
        return ['ok' => true, 'mensaje' => 'Nada que sincronizar: ninguna operadora ha cumplido su intervalo.', 'resultados' => []];
    }
    return ['ok' => $algunaOk, 'mensaje' => implode(' — ', $msgs), 'resultados' => $res];
}

/**
 * Prueba de conexión (botón de Ajustes): autentica y descarga las órdenes de hoy con el
 * primer contexto SIN guardar nada. Devuelve ['ok','mensaje','status','registros','muestra'=>list].
 */
function tec_conector_probar(PDO $pdo, array $operadora, ?string $fecha = null): array
{
    $err = tec_conector_validar($operadora);
    if ($err !== '') {
        return ['ok' => false, 'mensaje' => $err, 'status' => 0, 'registros' => 0, 'muestra' => []];
    }
    $map = tec_conector_mapeo($operadora);
    $ctxs = tec_conector_contextos($pdo, $operadora);
    if ($ctxs === []) {
        return ['ok' => false, 'mensaje' => 'Modo por técnico activo pero ningún técnico tiene credenciales de esta operadora.', 'status' => 0, 'registros' => 0, 'muestra' => []];
    }
    $fecha = tec_date((string) $fecha) ?: tec_today();
    [$lista, $e, $status] = tec_conector_descargar($pdo, $operadora, $ctxs[0], $map, (string) $operadora['api_endpoint_ordenes'], $fecha);
    if ($e !== '') {
        return ['ok' => false, 'mensaje' => $e, 'status' => $status, 'registros' => 0, 'muestra' => []];
    }
    $muestra = [];
    foreach (array_slice($lista, 0, 3) as $rec) {
        $n = tec_fib_normalizar($pdo, tec_conector_mapear($rec, $map, false), ['operadora_id' => (int) $operadora['id'], 'fecha' => $fecha, 'tecnico_id' => $ctxs[0]['tecnico_id']]);
        $muestra[] = $n['error'] !== '' ? ['error' => $n['error']] : $n['datos'];
    }
    return ['ok' => true, 'status' => $status, 'registros' => count($lista), 'muestra' => $muestra,
        'mensaje' => 'Conexión correcta (' . $ctxs[0]['etiqueta'] . '): ' . count($lista) . ' órdenes para el ' . tec_fecha_humana($fecha) . '.'];
}
