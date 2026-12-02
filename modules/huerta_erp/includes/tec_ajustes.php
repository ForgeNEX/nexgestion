<?php
/**
 * Ajustes técnicos (vista tec_ajustes): utilidades de guardado y definición de parámetros.
 * Solo la usan views/ajustes.php y sus acciones.
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';

if (defined('TEC_AJ_LOADED')) {
    return;
}
define('TEC_AJ_LOADED', 1);

function tec_aj_try(callable $fn): array
{
    try {
        return $fn();
    } catch (InvalidArgumentException | RuntimeException $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    } catch (Throwable $e) {
        error_log('[huerta_erp] ajustes: ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
        return ['ok' => false, 'error' => 'No se pudo guardar. Revisa los datos e inténtalo de nuevo.'];
    }
}

/** INSERT/UPDATE genérico (placeholders únicos). Añade created_at en altas. Devuelve id. */
function tec_aj_guardar_fila(PDO $pdo, string $tabla, array $d, int $id): int
{
    if (!in_array($tabla, ['tec_operadoras', 'tec_comercializadoras', 'tec_actividades', 'tec_mapeo_tipos', 'tec_zonas'], true)) {
        throw new InvalidArgumentException('Tabla no permitida.');
    }
    if ($id > 0) {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM $tabla WHERE id = :id");
        $chk->execute([':id' => $id]);
        if ((int) $chk->fetchColumn() === 0) {
            throw new RuntimeException('El registro ya no existe. Recarga la página.');
        }
        $sets = [];
        $p = [':id' => $id];
        $i = 0;
        foreach ($d as $c => $v) {
            $sets[] = "$c = :v$i";
            $p[":v$i"] = $v;
            $i++;
        }
        $pdo->prepare("UPDATE $tabla SET " . implode(', ', $sets) . ' WHERE id = :id')->execute($p);
        return $id;
    }
    $d['created_at'] = tec_now();
    $cols = array_keys($d);
    $ph = [];
    $p = [];
    foreach ($cols as $i => $c) {
        $ph[] = ":c$i";
        $p[":c$i"] = $d[$c];
    }
    $pdo->prepare("INSERT INTO $tabla (" . implode(', ', $cols) . ') VALUES (' . implode(', ', $ph) . ')')->execute($p);
    return (int) $pdo->lastInsertId();
}

function tec_aj_color(string $v, string $defecto): string
{
    $v = trim($v);
    return preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : $defecto;
}

function tec_aj_coord(string $v, int $max): float
{
    $f = (float) str_replace(',', '.', trim($v));
    if (!is_numeric(str_replace(',', '.', trim($v))) || $f < -$max || $f > $max) {
        throw new InvalidArgumentException('Coordenada no válida: ' . $v);
    }
    return round($f, 6);
}

function tec_aj_url(string $v, string $campo): ?string
{
    $v = trim($v);
    if ($v === '') {
        return null;
    }
    if (!preg_match('#^https?://[^\s]+$#i', $v)) {
        throw new InvalidArgumentException($campo . ': debe empezar por http:// o https://');
    }
    return mb_substr($v, 0, 255);
}

function tec_aj_auth_tipos(): array
{
    return ['none' => 'Sin autenticación', 'bearer' => 'Token Bearer', 'basic' => 'Usuario y contraseña (Basic)', 'apikey' => 'API key en cabecera'];
}

/** Columnas de tec_operadoras a partir del formulario. El secreto vacío conserva el guardado. */
function tec_aj_operadora_desde_post(PDO $pdo, array $in, int $id): array
{
    $nombre = trim((string) ($in['nombre'] ?? ''));
    $codigo = mb_strtoupper(preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($in['codigo'] ?? '')) ?? '');
    if ($codigo === '') {
        $codigo = mb_strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $nombre) ?? '');
    }
    if ($nombre === '' || $codigo === '') {
        throw new InvalidArgumentException('Nombre y código de la operadora son obligatorios.');
    }
    $con = (string) ($in['conector'] ?? 'manual');
    if (!array_key_exists($con, tec_conectores())) {
        $con = 'manual';
    }
    $auth = (string) ($in['api_auth'] ?? 'none');
    if (!array_key_exists($auth, tec_aj_auth_tipos())) {
        $auth = 'none';
    }
    $mapeo = trim((string) ($in['api_mapeo_json'] ?? ''));
    if ($mapeo !== '') {
        $j = json_decode($mapeo, true);
        if (!is_array($j)) {
            throw new InvalidArgumentException('El mapeo JSON no es válido (' . json_last_error_msg() . ').');
        }
        $mapeo = (string) json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    $linea = (string) ($in['linea'] ?? 'fibra');
    $d = [
        'codigo' => mb_substr($codigo, 0, 40), 'nombre' => mb_substr($nombre, 0, 120),
        'linea' => array_key_exists($linea, tec_lineas()) ? $linea : 'fibra',
        'color' => tec_aj_color((string) ($in['color'] ?? ''), '#2563eb'),
        'portal_url' => tec_aj_url((string) ($in['portal_url'] ?? ''), 'URL del portal'),
        'conector' => $con, 'api_base_url' => tec_aj_url((string) ($in['api_base_url'] ?? ''), 'URL base de la API'),
        'api_auth' => $auth, 'api_usuario' => mb_substr(trim((string) ($in['api_usuario'] ?? '')), 0, 160) ?: null,
        'api_endpoint_ordenes' => mb_substr(trim((string) ($in['api_endpoint_ordenes'] ?? '')), 0, 255) ?: null,
        'api_endpoint_cerradas' => mb_substr(trim((string) ($in['api_endpoint_cerradas'] ?? '')), 0, 255) ?: null,
        'api_mapeo_json' => $mapeo !== '' ? $mapeo : null,
        'api_por_tecnico' => !empty($in['api_por_tecnico']) ? 1 : 0,
        'webhook_secret' => mb_substr(trim((string) ($in['webhook_secret'] ?? '')), 0, 128) ?: null,
        'sync_cada_min' => max(1, min(1440, (int) ($in['sync_cada_min'] ?? 15) ?: 15)),
        'activo' => !empty($in['activo']) ? 1 : 0,
        'notas' => trim((string) ($in['notas'] ?? '')) ?: null,
    ];
    $sec = (string) ($in['api_secreto'] ?? '');
    if (!empty($in['api_secreto_borrar'])) {
        $d['api_secreto_enc'] = null;
    } elseif ($sec !== '') {
        $d['api_secreto_enc'] = tec_encrypt($pdo, $sec);
    }
    if ($con === 'api_rest' && !empty($d['activo'])) {
        if ($d['api_base_url'] === null || $d['api_endpoint_ordenes'] === null) {
            throw new InvalidArgumentException('Para el conector API REST indica la URL base y el endpoint de órdenes.');
        }
    }
    return $d;
}

/** Definición de los parámetros editables: clave => [etiqueta, tipo, ayuda, grupo]. */
function tec_aj_parametros(): array
{
    return [
        'empresa_nombre' => ['Nombre de la empresa', 'text', 'Aparece en informes y exportaciones.', 'Empresa'],
        'centro_defecto' => ['Centro por defecto', 'text', 'Centro de trabajo de las órdenes sin centro (liquidación de la operadora).', 'Empresa'],
        'mapa_lat' => ['Latitud del mapa', 'coord', 'Centro inicial del mapa de control.', 'Mapa'],
        'mapa_lng' => ['Longitud del mapa', 'coord', '', 'Mapa'],
        'mapa_zoom' => ['Zoom del mapa', 'int:3:19', '11 ≈ provincia, 14 ≈ ciudad.', 'Mapa'],
        'refresco_segundos' => ['Refresco del control (s)', 'int:15:3600', 'Cada cuánto se actualiza la pantalla de las 8:00.', 'Mapa'],
        'posicion_caduca_min' => ['Posición caduca a los (min)', 'int:5:1440', 'Pasado este tiempo la última posición se muestra como antigua.', 'Mapa'],
        'geocodificar' => ['Geocodificar direcciones', 'bool', 'Situar en el mapa las órdenes sin coordenadas a partir de la dirección.', 'Mapa'],
        'produccion_autovalidar_api' => ['Validar sola la producción de API/Excel', 'bool', 'Las órdenes cerradas que llegan de la operadora generan producción ya validada.', 'Producción'],
        'produccion_desde_cierre' => ['Producción desde el cierre de la orden', 'bool', 'Al quedar «Realizada», la orden genera su línea de producción.', 'Producción'],
        'puntos_objetivo_dia' => ['Objetivo de puntos por día', 'dec', 'Por defecto para técnicos sin objetivo propio (0 = sin objetivo).', 'Producción'],
        'hora_corte_cerradas' => ['Hora de corte de cerradas', 'time', 'Hasta esta hora se esperan las cerradas del día anterior.', 'Producción'],
        'traspaso_requiere_aceptacion' => ['El compañero acepta los traspasos', 'bool', 'Si no, el material pasa de furgoneta al instante.', 'Almacén'],
        'sla_contacto_horas' => ['SLA contacto (h)', 'int:1:720', 'Reformas/averías: horas para contactar con el cliente.', 'Reformas'],
        'sla_resolucion_horas' => ['SLA resolución (h)', 'int:1:2160', 'Horas para resolver.', 'Reformas'],
        'sla_urgente_horas' => ['SLA urgente (h)', 'int:1:240', 'Contacto en órdenes urgentes/emergencia.', 'Reformas'],
        'fichador_vista' => ['Vista del fichador', 'slug', 'Vista del CRM a la que lleva el botón «Fichar» (por defecto fichador_panel).', 'Fichador'],
    ];
}

function tec_aj_parametros_guardar(PDO $pdo, array $in): int
{
    $n = 0;
    foreach (tec_aj_parametros() as $k => [$lbl, $tipo]) {
        if ($tipo === 'bool') {
            $v = !empty($in[$k]) ? '1' : '0';
        } else {
            if (!array_key_exists($k, $in)) {
                continue;
            }
            $raw = trim((string) $in[$k]);
            if (str_starts_with($tipo, 'int')) {
                [, $min, $max] = explode(':', $tipo);
                if ($raw === '' || !preg_match('/^\d+$/', $raw) || (int) $raw < (int) $min || (int) $raw > (int) $max) {
                    throw new InvalidArgumentException($lbl . ': entre ' . $min . ' y ' . $max . '.');
                }
                $v = (string) (int) $raw;
            } elseif ($tipo === 'coord') {
                $v = (string) tec_aj_coord($raw, $k === 'mapa_lat' ? 90 : 180);
            } elseif ($tipo === 'dec') {
                $f = tec_num($raw);
                if ($f < 0) {
                    throw new InvalidArgumentException($lbl . ': no puede ser negativo.');
                }
                $v = (string) round($f, 2);
            } elseif ($tipo === 'time') {
                $v = tec_time($raw);
                if ($v === '') {
                    throw new InvalidArgumentException($lbl . ': hora no válida (HH:MM).');
                }
            } elseif ($tipo === 'slug') {
                $v = preg_replace('/[^a-z_]/', '', mb_strtolower($raw)) ?: 'fichador_panel';
            } else {
                if ($raw === '') {
                    throw new InvalidArgumentException($lbl . ' no puede quedar vacío.');
                }
                $v = mb_substr($raw, 0, 190);
            }
        }
        tec_ajuste_set($pdo, $k, $v);
        $n++;
    }
    return $n;
}
