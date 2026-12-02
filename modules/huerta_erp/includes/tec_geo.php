<?php
/**
 * Geocodificación opcional de direcciones de órdenes.
 *
 *  - Solo consulta la red si el ajuste `geocodificar` = 1 (Nominatim de OpenStreetMap,
 *    User-Agent propio, máximo 1 petición por segundo, caché en tec_geocache por hash de
 *    dirección normalizada — también se cachean los "no encontrado" para no repetir).
 *  - Sin red o sin resultado: respaldo con el centro de la zona del CP (aproximado). El
 *    respaldo NO se guarda en la orden (la orden queda sin lat/lng y el mapa la pinta como
 *    "ubicación aproximada" en su zona), para no confundir una posición inventada con una real.
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';

if (defined('TEC_GEO_LOADED')) {
    return;
}
define('TEC_GEO_LOADED', 1);

const TEC_GEO_NOMINATIM = 'https://nominatim.openstreetmap.org/search';

/** Texto de consulta normalizado de una dirección. */
function tec_geo_consulta(string $direccion, string $cp = '', string $poblacion = '', string $provincia = ''): string
{
    $partes = array_filter(array_map(static fn($x) => trim(preg_replace('/\s+/', ' ', $x) ?? $x), [$direccion, trim($cp . ' ' . $poblacion), $provincia]), static fn($x) => $x !== '');
    return implode(', ', $partes) . ($partes ? ', España' : '');
}

function tec_geo_clave(string $consulta): string
{
    return sha1(mb_strtolower(trim($consulta)));
}

/** Busca en caché. null = no está; ['lat'=>?float,'lng'=>?float] = está (lat null = no encontrado). */
function tec_geo_cache_get(PDO $pdo, string $consulta): ?array
{
    try {
        $st = $pdo->prepare('SELECT lat, lng FROM tec_geocache WHERE clave = :c');
        $st->execute([':c' => tec_geo_clave($consulta)]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return null;
    }
    if (!$r) {
        return null;
    }
    return ['lat' => $r['lat'] !== null ? (float) $r['lat'] : null, 'lng' => $r['lng'] !== null ? (float) $r['lng'] : null];
}

function tec_geo_cache_set(PDO $pdo, string $consulta, ?float $lat, ?float $lng): void
{
    try {
        $clave = tec_geo_clave($consulta);
        $up = $pdo->prepare('UPDATE tec_geocache SET lat = :la, lng = :ln, created_at = :c WHERE clave = :k');
        $up->execute([':la' => $lat, ':ln' => $lng, ':c' => tec_now(), ':k' => $clave]);
        if ($up->rowCount() === 0) {
            $pdo->prepare('INSERT INTO tec_geocache (clave, direccion, lat, lng, created_at) VALUES (:k, :d, :la, :ln, :c)')
                ->execute([':k' => $clave, ':d' => mb_substr($consulta, 0, 250), ':la' => $lat, ':ln' => $lng, ':c' => tec_now()]);
        }
    } catch (Throwable $e) {
        error_log('[huerta_erp] geocache: ' . $e->getMessage());
    }
}

/** Respeta 1 petición/segundo a Nominatim también entre peticiones PHP distintas. */
function tec_geo_esperar_turno(): void
{
    $f = sys_get_temp_dir() . '/huerta_erp_nominatim.lock';
    $fh = @fopen($f, 'c+');
    if (!$fh) {
        usleep(1100000);
        return;
    }
    flock($fh, LOCK_EX);
    $ultimo = (float) stream_get_contents($fh);
    $espera = $ultimo + 1.1 - microtime(true);
    if ($espera > 0) {
        usleep((int) ($espera * 1000000));
    }
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, (string) microtime(true));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
}

/** GET HTTP simple (curl o streams). Devuelve [status, cuerpo, error]. */
function tec_geo_http_get(string $url, string $ua, int $timeout = 10): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_USERAGENT => $ua,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Accept-Language: es'], CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return [$status, $body === false ? '' : (string) $body, $err];
    }
    $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => $timeout, 'ignore_errors' => true, 'header' => "User-Agent: $ua\r\nAccept: application/json\r\nAccept-Language: es\r\n"]]);
    $body = @file_get_contents($url, false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
            $status = (int) $m[1];
        }
    }
    return [$status, $body === false ? '' : (string) $body, $body === false ? 'Sin respuesta' : ''];
}

/**
 * Geocodifica una dirección. Devuelve ['lat','lng','fuente'=>'cache'|'nominatim'|'zona','aprox'=>bool]
 * o null si no hay forma de ubicarla. $red=false impide consultar Nominatim (solo caché + zona).
 */
function tec_geocodificar(PDO $pdo, string $direccion, string $cp = '', string $poblacion = '', string $provincia = '', bool $red = true): ?array
{
    $consulta = tec_geo_consulta($direccion, $cp, $poblacion, $provincia);
    if (trim($direccion) !== '' && $consulta !== '') {
        $c = tec_geo_cache_get($pdo, $consulta);
        if ($c !== null && $c['lat'] !== null) {
            return ['lat' => $c['lat'], 'lng' => $c['lng'], 'fuente' => 'cache', 'aprox' => false];
        }
        if ($c === null && $red && tec_ajuste($pdo, 'geocodificar', '0') === '1') {
            tec_geo_esperar_turno();
            $ua = 'NEXGESTION-huerta_erp/1.0 (' . preg_replace('/[^A-Za-z0-9 .,-]/', '', tec_ajuste($pdo, 'empresa_nombre', 'Grupo Huerta')) . ')';
            $url = TEC_GEO_NOMINATIM . '?' . http_build_query(['format' => 'jsonv2', 'limit' => 1, 'countrycodes' => 'es', 'q' => $consulta]);
            [$status, $body] = tec_geo_http_get($url, $ua);
            if ($status === 200) {
                $j = json_decode($body, true);
                if (is_array($j) && isset($j[0]['lat'], $j[0]['lon'])) {
                    $lat = (float) $j[0]['lat'];
                    $lng = (float) $j[0]['lon'];
                    tec_geo_cache_set($pdo, $consulta, $lat, $lng);
                    return ['lat' => $lat, 'lng' => $lng, 'fuente' => 'nominatim', 'aprox' => false];
                }
                tec_geo_cache_set($pdo, $consulta, null, null);
            }
        }
    }
    // Respaldo: centro de la zona del CP.
    $zid = tec_zona_por_cp($pdo, $cp);
    if ($zid) {
        $z = tec_zonas($pdo, false)[$zid] ?? null;
        if ($z && $z['centro_lat'] !== null && $z['centro_lng'] !== null) {
            return ['lat' => (float) $z['centro_lat'], 'lng' => (float) $z['centro_lng'], 'fuente' => 'zona', 'aprox' => true];
        }
    }
    return null;
}

/**
 * Geocodifica una orden y guarda lat/lng solo si el resultado es preciso (caché o Nominatim).
 * Devuelve el resultado de tec_geocodificar (o null).
 */
function tec_orden_geocodificar(PDO $pdo, int $ordenId, bool $red = true): ?array
{
    $st = $pdo->prepare('SELECT id, direccion, codigo_postal, poblacion, provincia FROM tec_ordenes WHERE id = :id');
    $st->execute([':id' => $ordenId]);
    $o = $st->fetch(PDO::FETCH_ASSOC);
    if (!$o) {
        return null;
    }
    $r = tec_geocodificar($pdo, (string) $o['direccion'], (string) $o['codigo_postal'], (string) $o['poblacion'], (string) $o['provincia'], $red);
    if ($r && !$r['aprox']) {
        $pdo->prepare('UPDATE tec_ordenes SET lat = :la, lng = :ln, updated_at = :u WHERE id = :id')
            ->execute([':la' => $r['lat'], ':ln' => $r['lng'], ':u' => tec_now(), ':id' => $ordenId]);
    }
    return $r;
}
