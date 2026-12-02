<?php
/**
 * NEX Obras · gob_obras/lib.php — catálogos del dominio Obras + motor de
 * coste real/desviación/progreso (troceo de gestion_obras/includes/{helpers,engine}.php).
 * gob_postventa (depends_on duro) reutiliza los catálogos de incidencias de aquí.
 */

require_once __DIR__ . '/../gob_base/lib.php';

if (defined('GOB_OBRAS_LIB')) return;
define('GOB_OBRAS_LIB', 1);


// ── Proyectos y obras ────────────────────────────────────────────────────────

function gobo_estados_obra(): array {
    return gob_catalog('obras.estados_obra', [
        'planificacion' => ['label' => 'Planificación', 'color' => 'sky'],
        'ejecucion'     => ['label' => 'Ejecución',     'color' => 'blue'],
        'parada'        => ['label' => 'Parada',        'color' => 'amber'],
        'terminada'     => ['label' => 'Terminada',     'color' => 'emerald'],
        'entregada'     => ['label' => 'Entregada',     'color' => 'teal'],
    ]);
}

function gobo_prioridades(): array {
    return gob_catalog('obras.prioridades', [
        'baja'    => ['label' => 'Baja',    'color' => 'slate'],
        'media'   => ['label' => 'Media',   'color' => 'blue'],
        'alta'    => ['label' => 'Alta',    'color' => 'orange'],
        'urgente' => ['label' => 'Urgente', 'color' => 'red'],
    ]);
}

function gobo_estados_tarea(): array {
    return gob_catalog('obras.estados_tarea', [
        'pendiente'  => ['label' => 'Pendiente',  'color' => 'amber'],
        'en_curso'   => ['label' => 'En curso',   'color' => 'blue'],
        'completada' => ['label' => 'Completada', 'color' => 'emerald'],
    ]);
}

function gobo_estados_subcontrata(): array {
    return gob_catalog('obras.estados_subcontrata', [
        'activa'     => ['label' => 'Activa',     'color' => 'emerald'],
        'finalizada' => ['label' => 'Finalizada', 'color' => 'slate'],
        'cancelada'  => ['label' => 'Cancelada',  'color' => 'red'],
    ]);
}

function gobo_tipos_documento(): array {
    return gob_catalog('obras.tipos_documento', [
        'plano'       => ['label' => 'Plano',          'color' => 'indigo',  'icon' => 'pencil-ruler'],
        'licencia'    => ['label' => 'Licencia',       'color' => 'amber',   'icon' => 'stamp'],
        'contrato'    => ['label' => 'Contrato',       'color' => 'violet',  'icon' => 'file-signature'],
        'certificado' => ['label' => 'Certificado',    'color' => 'emerald', 'icon' => 'file-check'],
        'manual'      => ['label' => 'Manual técnico', 'color' => 'sky',     'icon' => 'book-open'],
        'otro'        => ['label' => 'Otro',           'color' => 'slate',   'icon' => 'file'],
    ]);
}


function gobo_ambitos_incidencia(): array {
    return [
        'obra'      => ['label' => 'Obra',      'color' => 'blue',   'icon' => 'hard-hat'],
        'postventa' => ['label' => 'Postventa', 'color' => 'violet', 'icon' => 'shield-check'],
    ];
}

function gobo_tipos_incidencia(): array {
    return gob_catalog('obras.tipos_incidencia', [
        'defecto_instalacion' => ['label' => 'Defecto de instalación', 'color' => 'orange'],
        'estructural'         => ['label' => 'Estructural',            'color' => 'red'],
        'acabados'            => ['label' => 'Acabados',               'color' => 'violet'],
        'humedades'           => ['label' => 'Humedades',              'color' => 'sky'],
        'suministro'          => ['label' => 'Suministro',             'color' => 'amber'],
        'seguridad'           => ['label' => 'Seguridad',              'color' => 'rose'],
        'otro'                => ['label' => 'Otro',                   'color' => 'slate'],
    ]);
}

function gobo_estados_incidencia(): array {
    return gob_catalog('obras.estados_incidencia', [
        'abierta'  => ['label' => 'Abierta',  'color' => 'blue'],
        'en_curso' => ['label' => 'En curso', 'color' => 'indigo'],
        'resuelta' => ['label' => 'Resuelta', 'color' => 'emerald'],
        'cerrada'  => ['label' => 'Cerrada',  'color' => 'slate'],
    ]);
}

/**
 * Total y desglose por categoría del libro mayor gob_costes de una obra.
 * Categorías no estándar se agregan a 'otros' para no perder importe.
 *
 * @return array{total: float, por_categoria: array}
 */
function gobo_coste_real_obra(PDO $pdo, int $obraId): array
{
    $por = ['materiales' => 0.0, 'mano_obra' => 0.0, 'subcontratas' => 0.0, 'otros' => 0.0];
    $st  = $pdo->prepare('SELECT categoria, SUM(importe) AS total FROM gob_costes WHERE obra_id = ? GROUP BY categoria');
    $st->execute([$obraId]);
    $total = 0.0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $cat = isset($por[$r['categoria']]) ? (string)$r['categoria'] : 'otros';
        $por[$cat] += (float)$r['total'];
        $total     += (float)$r['total'];
    }
    foreach ($por as $k => $v) {
        $por[$k] = round($v, 2);
    }
    return ['total' => round($total, 2), 'por_categoria' => $por];
}

/**
 * Compara el coste REAL ACUMULADO contra el baseline TOTAL (importe_contratado).
 * pct = (real − baseline) / baseline × 100 (0 si el baseline es 0).
 * Solo el sobrecoste (pct > 0) dispara estados de alerta:
 *   ok (pct < umbral/2) · riesgo (pct < umbral) · desviada (pct >= umbral).
 * `sin_datos` = true cuando la obra AÚN no tiene ningún coste real imputado:
 * en ese caso pct sale en -100% (real=0 frente a un baseline > 0) y NO debe
 * leerse como una desviación positiva/ahorro — la UI debe mostrar "Sin datos"
 * en vez de un porcentaje en verde (confuso: parece ahorro y solo es ausencia
 * de datos).
 *
 * @return array{baseline: float, real: float, desviacion: float, pct: float, estado: string, sin_datos: bool}
 */
function gobo_desviacion_obra(PDO $pdo, array $obra): array
{
    $baseline = round((float)($obra['importe_contratado'] ?? 0), 2);
    $real     = gobo_coste_real_obra($pdo, (int)($obra['id'] ?? 0))['total'];
    $desv     = round($real - $baseline, 2);
    $pct      = $baseline > 0 ? round(($real - $baseline) / $baseline * 100, 2) : 0.0;
    $sinDatos = $real <= 0.0;

    $umbral = (float)($obra['umbral_desviacion_pct'] ?? 10);
    if ($umbral <= 0) $umbral = 10;

    if ($pct <= 0) {
        $estado = 'ok'; // por debajo del baseline nunca hay alerta de sobrecoste
    } elseif ($pct >= $umbral) {
        $estado = 'desviada';
    } elseif ($pct >= $umbral / 2) {
        $estado = 'riesgo';
    } else {
        $estado = 'ok';
    }
    return ['baseline' => $baseline, 'real' => $real, 'desviacion' => $desv, 'pct' => $pct, 'estado' => $estado, 'sin_datos' => $sinDatos];
}

/**
 * Progreso de la obra, por orden de fuente MÁS granular primero:
 *   1) Cronograma: media del progreso de las tareas PONDERADA por su duración
 *      en días (mín. 1: una tarea de un día también pesa).
 *   2) Sin cronograma: última certificación emitida (su pct_completado es un
 *      avance REAL medido y certificado, no una estimación) — antes esta rama
 *      devolvía el valor guardado y una obra certificada al 20 % seguía
 *      mostrando 0 % mientras no se cargara un cronograma.
 *   3) Sin cronograma ni certificaciones: no se inventa nada, se devuelve el
 *      valor almacenado tal cual.
 * Persiste gob_obras.progreso_pct y devuelve el valor.
 */
function gobo_obra_progreso(PDO $pdo, int $obraId): float
{
    $st = $pdo->prepare('SELECT progreso_pct, fecha_inicio, fecha_fin FROM gob_crono_tareas WHERE obra_id = ?');
    $st->execute([$obraId]);
    $tareas = $st->fetchAll(PDO::FETCH_ASSOC);

    if (!$tareas) {
        // gob_certificaciones es de gob_finanzas: probe, degrada si no está.
        if (gob_table_exists($pdo, 'gob_certificaciones')) {
            try {
                $stCe = $pdo->prepare('SELECT pct_completado FROM gob_certificaciones
                                        WHERE obra_id = ? AND pct_completado IS NOT NULL
                                        ORDER BY fecha DESC, id DESC LIMIT 1');
                $stCe->execute([$obraId]);
                $pctCert = $stCe->fetchColumn();
                if ($pctCert !== false && $pctCert !== null) {
                    $prog = max(0.0, min(100.0, round((float)$pctCert, 2)));
                    $pdo->prepare("UPDATE gob_obras SET progreso_pct = ?, updated_at = " . gob_sql_now($pdo) . " WHERE id = ?")
                        ->execute([$prog, $obraId]);
                    return $prog;
                }
            } catch (Throwable $e) { /* esquema distinto: cae al valor almacenado */ }
        }
        $st = $pdo->prepare('SELECT progreso_pct FROM gob_obras WHERE id = ?');
        $st->execute([$obraId]);
        return round((float)$st->fetchColumn(), 2);
    }

    $sumPeso = 0.0;
    $sumProg = 0.0;
    foreach ($tareas as $t) {
        $ini  = strtotime((string)$t['fecha_inicio']);
        $fin  = strtotime((string)$t['fecha_fin']);
        $dias = ($ini && $fin && $fin > $ini) ? (int)round(($fin - $ini) / 86400) : 1;
        $dias = max(1, $dias);
        $sumPeso += $dias;
        $sumProg += (float)$t['progreso_pct'] * $dias;
    }
    $prog = $sumPeso > 0 ? round($sumProg / $sumPeso, 2) : 0.0;
    $prog = max(0.0, min(100.0, $prog));

    $pdo->prepare("UPDATE gob_obras SET progreso_pct = ?, updated_at = " . gob_sql_now($pdo) . " WHERE id = ?")->execute([$prog, $obraId]);
    return $prog;
}

/**
 * Estados de certificación (copia de REFERENCIA local): el catálogo canónico
 * vive en gob_finanzas (gobf_estados_certificacion), pero el panel de obra los
 * muestra en su bloque de certificaciones sin exigir la lib de Finanzas.
 */
function gobo_estados_certificacion_ref(): array {
    return gob_catalog('finanzas.estados_certificacion', [
        'emitida'   => ['label' => 'Emitida',   'color' => 'blue'],
        'facturada' => ['label' => 'Facturada', 'color' => 'emerald'],
    ]);
}


// ═══════════════════════════════════════════════════════════════════════════
// GEOLOCALIZACIÓN DE LA OBRA · enlace a mapa, mapa embebido y geocodificación
// bajo demanda contra Nominatim (OpenStreetMap).
//
// Por qué Nominatim y no Google Maps: es gratuito y NO requiere clave API ni
// cuenta de facturación, así que funciona en cualquier instalación sin pedirle
// nada al usuario. A cambio impone su política de uso, que aquí se respeta:
//   · User-Agent identificativo en cada petición (obligatorio).
//   · Máximo 1 petición por segundo (throttle server-side, ver gobo_geocode()).
//   · Cachear los resultados (tabla gob_geocache) para no repetir consultas.
// Nunca se geocodifica automáticamente al teclear: solo cuando el usuario pulsa
// "Localizar dirección" (una acción = como mucho una petición saliente).
// ═══════════════════════════════════════════════════════════════════════════

/** Interruptor de llamadas salientes al geocodificador. Ajuste `gob_geocoding_enabled` (1 por defecto). */
function gobo_geocoding_enabled(): bool {
    $v = gob_setting_get('gob_geocoding_enabled', '1');
    return !in_array(strtolower(trim((string)$v)), ['0', 'no', 'off', 'false'], true);
}

/**
 * Caché de direcciones geocodificadas. Idempotente: el install.*.sql solo corre
 * al instalar el módulo, así que las instalaciones anteriores a esta versión
 * crean la tabla aquí, en runtime.
 */
function gobo_geocache_ensure_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $isSqlite = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
        $pdo->exec($isSqlite
            ? "CREATE TABLE IF NOT EXISTS gob_geocache (
                   id INTEGER PRIMARY KEY AUTOINCREMENT,
                   direccion_norm TEXT NOT NULL UNIQUE,
                   direccion TEXT NOT NULL,
                   lat REAL NOT NULL,
                   lon REAL NOT NULL,
                   display_name TEXT,
                   origen TEXT NOT NULL DEFAULT 'nominatim',
                   created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
               )"
            : "CREATE TABLE IF NOT EXISTS gob_geocache (
                   id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                   direccion_norm VARCHAR(191) NOT NULL UNIQUE,
                   direccion TEXT NOT NULL,
                   lat DECIMAL(10,7) NOT NULL,
                   lon DECIMAL(10,7) NOT NULL,
                   display_name TEXT,
                   origen VARCHAR(32) NOT NULL DEFAULT 'nominatim',
                   created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) { /* sin permisos DDL: se geocodifica sin caché */ }
}

/** Clave de caché: minúsculas, sin acentos ni signos, espacios colapsados (máx. 190 por el UNIQUE de MySQL). */
function gobo_geo_cache_key(string $direccion): string {
    $t = function_exists('mb_strtolower') ? mb_strtolower(trim($direccion), 'UTF-8') : strtolower(trim($direccion));
    $t = strtr($t, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n','à'=>'a','è'=>'e','ç'=>'c']);
    $t = preg_replace('/[^a-z0-9]+/u', ' ', $t) ?? $t;
    $t = trim(preg_replace('/\s+/', ' ', $t) ?? $t);
    return substr($t, 0, 190);
}

/**
 * Extrae lat/lon de gob_obras.geolocalizacion. El campo es libre (puede
 * contener una referencia textual como "Nave 3, polígono X"): devuelve null si
 * no son coordenadas válidas, nunca inventa una posición.
 *
 * @return array{lat: float, lon: float}|null
 */
function gobo_geo_parse(?string $raw): ?array {
    $raw = trim((string)$raw);
    if ($raw === '') return null;
    if (!preg_match('/^\s*(-?\d{1,3}(?:[.,]\d+)?)\s*[;,\s]\s*(-?\d{1,3}(?:[.,]\d+)?)\s*$/', $raw, $m)) return null;
    // Coma decimal ("37,3891 -5,9845") solo si el separador de pares no era la coma.
    $lat = (float)str_replace(',', '.', $m[1]);
    $lon = (float)str_replace(',', '.', $m[2]);
    if (!is_finite($lat) || !is_finite($lon)) return null;
    if ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) return null;
    if ($lat === 0.0 && $lon === 0.0) return null; // isla nula: dato basura, no una obra
    return ['lat' => $lat, 'lon' => $lon];
}

/** "37.389100,-5.984500" normalizado para el input del formulario. */
function gobo_geo_format(float $lat, float $lon): string {
    return number_format($lat, 6, '.', '') . ',' . number_format($lon, 6, '.', '');
}

/**
 * URL pública de OpenStreetMap para "ver en mapa": con coordenadas cae en el
 * punto exacto; sin ellas, busca por la dirección. '' si no hay ni una cosa ni
 * la otra (el llamante oculta el enlace).
 */
function gobo_map_url(?string $geo, ?string $direccion = ''): string {
    $c = gobo_geo_parse($geo);
    if ($c) {
        return 'https://www.openstreetmap.org/?mlat=' . rawurlencode(number_format($c['lat'], 6, '.', ''))
             . '&mlon=' . rawurlencode(number_format($c['lon'], 6, '.', ''))
             . '#map=17/' . number_format($c['lat'], 6, '.', '') . '/' . number_format($c['lon'], 6, '.', '');
    }
    $q = trim((string)$direccion);
    if ($q === '') $q = trim((string)$geo); // referencia textual: mejor buscarla que nada
    if ($q === '') return '';
    return 'https://www.openstreetmap.org/search?query=' . rawurlencode($q);
}

/** Igual que gobo_map_url pero para Google Maps (el usuario elige; ninguno necesita clave para un simple enlace). */
function gobo_map_url_google(?string $geo, ?string $direccion = ''): string {
    $c = gobo_geo_parse($geo);
    if ($c) return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(gobo_geo_format($c['lat'], $c['lon']));
    $q = trim((string)$direccion);
    if ($q === '') $q = trim((string)$geo);
    if ($q === '') return '';
    return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($q);
}

/** URL del iframe de OpenStreetMap (solo lectura, sin librerías JS). '' si no hay coordenadas. */
function gobo_map_embed_url(?string $geo, float $delta = 0.004): string {
    $c = gobo_geo_parse($geo);
    if (!$c) return '';
    $f = fn(float $v) => number_format($v, 6, '.', '');
    $bbox = $f(max(-180, $c['lon'] - $delta)) . ',' . $f(max(-90, $c['lat'] - $delta)) . ','
          . $f(min(180, $c['lon'] + $delta)) . ',' . $f(min(90, $c['lat'] + $delta));
    return 'https://www.openstreetmap.org/export/embed.html?bbox=' . rawurlencode($bbox)
         . '&layer=mapnik&marker=' . rawurlencode($f($c['lat']) . ',' . $f($c['lon']));
}

/**
 * Geocodifica una dirección: primero la caché, y solo si no está, UNA petición
 * a Nominatim (timeout corto, User-Agent identificativo, 1 req/s). El resultado
 * se guarda junto a la dirección consultada para no volver a llamar.
 * NUNCA lanza: si no hay red, el servicio falla o no hay coincidencias devuelve
 * ok=false con un mensaje explicando qué pasó — jamás coordenadas inventadas.
 *
 * @return array{ok: bool, lat?: float, lon?: float, display_name?: string, cached?: bool, msg: string}
 */
function gobo_geocode(PDO $pdo, string $direccion): array {
    $direccion = trim(preg_replace('/\s+/', ' ', $direccion) ?? $direccion);
    if (mb_strlen($direccion) < 5) {
        return ['ok' => false, 'msg' => 'Escribe una dirección más completa (mínimo 5 caracteres).'];
    }

    gobo_geocache_ensure_schema($pdo);
    $key = gobo_geo_cache_key($direccion);

    try {
        $st = $pdo->prepare('SELECT lat, lon, display_name FROM gob_geocache WHERE direccion_norm = ?');
        $st->execute([$key]);
        $hit = $st->fetch(PDO::FETCH_ASSOC);
        if ($hit) {
            return ['ok' => true, 'lat' => (float)$hit['lat'], 'lon' => (float)$hit['lon'],
                    'display_name' => (string)($hit['display_name'] ?? ''), 'cached' => true,
                    'msg' => 'Dirección localizada (resultado en caché, sin nueva consulta al servicio).'];
        }
    } catch (Throwable $e) { /* sin caché: se consulta igualmente */ }

    if (!gobo_geocoding_enabled()) {
        return ['ok' => false, 'msg' => 'La geocodificación online está desactivada (ajuste gob_geocoding_enabled). Escribe las coordenadas a mano o actívala.'];
    }

    // Política de Nominatim: máximo 1 petición por segundo en toda la instalación.
    try {
        $last = (float)gob_setting_get('gob_geocoding_last_call', 0);
        $wait = 1.0 - (microtime(true) - $last);
        if ($wait > 0 && $wait <= 1.0) usleep((int)round($wait * 1000000));
        gob_setting_set('gob_geocoding_last_call', (string)microtime(true), 'geocoding');
    } catch (Throwable $e) { /* sin ajustes: se sigue, la llamada es única por clic */ }

    $url = 'https://nominatim.openstreetmap.org/search?' . http_build_query([
        'format' => 'json', 'limit' => 1, 'addressdetails' => 0, 'q' => $direccion,
    ]);
    $agent = 'NEXGESTION-gob_obras/1.0 (CRM NEXGESTION; contacto: '
           . (string)gob_setting_get('gob_empresa_email', 'admin@localhost') . ')';

    $body = null; $err = '';
    try {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_USERAGENT      => $agent,
                CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Accept-Language: es'],
            ]);
            $body   = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err    = (string)curl_error($ch);
            curl_close($ch);
            if (!is_string($body) || $body === '' || $status >= 400) {
                throw new RuntimeException($err !== '' ? $err : ('HTTP ' . $status));
            }
        } else {
            $ctx = stream_context_create(['http' => [
                'method' => 'GET', 'timeout' => 5, 'ignore_errors' => true,
                'header' => "Accept: application/json\r\nAccept-Language: es\r\nUser-Agent: {$agent}\r\n",
            ]]);
            $body = @file_get_contents($url, false, $ctx);
            if (!is_string($body) || $body === '') throw new RuntimeException('sin respuesta');
        }
    } catch (Throwable $e) {
        error_log('gob_obras · geocodificación fallida: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'No se pudo contactar con el servicio de mapas (OpenStreetMap). Escribe las coordenadas a mano o inténtalo más tarde.'];
    }

    $rows = json_decode($body, true);
    if (!is_array($rows)) {
        return ['ok' => false, 'msg' => 'El servicio de mapas devolvió una respuesta no válida. Inténtalo más tarde.'];
    }
    $first = null;
    foreach ($rows as $r) {
        if (!is_array($r) || !isset($r['lat'], $r['lon'])) continue;
        $first = $r; break;
    }
    if (!$first) {
        return ['ok' => false, 'msg' => 'Sin coincidencias para esa dirección. Prueba a añadir número, código postal y ciudad.'];
    }
    $lat = (float)$first['lat'];
    $lon = (float)$first['lon'];
    if (!is_finite($lat) || !is_finite($lon) || $lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
        return ['ok' => false, 'msg' => 'El servicio devolvió una posición no válida. Escribe las coordenadas a mano.'];
    }
    $display = (string)($first['display_name'] ?? '');

    try {
        $pdo->prepare('INSERT INTO gob_geocache (direccion_norm, direccion, lat, lon, display_name, origen, created_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([$key, $direccion, $lat, $lon, $display, 'nominatim', gob_now()]);
    } catch (Throwable $e) { /* carrera o sin tabla: el resultado ya es válido */ }

    return ['ok' => true, 'lat' => $lat, 'lon' => $lon, 'display_name' => $display, 'cached' => false,
            'msg' => 'Dirección localizada en OpenStreetMap.'];
}

// ── Guía de esta sección (tour contextual) ──────────────────────────────────
/**
 * Botón "Guía de esta sección" (mismo patrón visual que Configuración →
 * Módulos del core). $key identifica el array de pasos registrado en JS con
 * window.goboGuideSteps[$key] (ver las vistas: cada una vuelca su propio
 * <script> con los pasos justo antes de gobo_guide_engine_js()).
 */
function gobo_guide_button(string $key): string {
    return '<button type="button" onclick="goboGuideStart(\'' . $key . '\')"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-[12.5px] font-semibold hover:bg-indigo-100">
              <i data-lucide="circle-help" class="w-3.5 h-3.5"></i>Guía de esta sección</button>';
}

/**
 * Motor del tour (una sola vez por documento, guardado en <body> para que
 * sobreviva a la navegación htmx entre vistas del módulo, que solo reemplaza
 * #main-content). Sin dependencias de Alpine: cada paso es {sel, title, text}
 * y si `sel` no está visible en el DOM (p. ej. pertenece a otra pestaña) el
 * tooltip se muestra centrado en vez de fallar.
 */
function gobo_guide_engine_js(): string {
    return <<<'HTML'
<script data-fragment-script="gobo-guide-engine">
(function () {
  if (window.__goboGuideEngineInit) return; window.__goboGuideEngineInit = true;
  window.goboGuideSteps = window.goboGuideSteps || {};
  var els = {}, state = { steps: [], i: 0 };

  function build() {
    els.backdrop = document.createElement('div');
    els.backdrop.id = 'gobo-guide-backdrop';
    els.backdrop.style.cssText = 'position:fixed;inset:0;z-index:2000;background:rgba(15,23,42,.5);display:none';
    els.highlight = document.createElement('div');
    els.highlight.style.cssText = 'position:fixed;z-index:2001;border-radius:10px;box-shadow:0 0 0 3px #6366f1,0 0 0 9999px rgba(15,23,42,.5);transition:all .2s ease;pointer-events:none;display:none';
    els.tooltip = document.createElement('div');
    els.tooltip.style.cssText = 'position:fixed;z-index:2002;width:340px;max-width:calc(100vw - 24px);background:#fff;border-radius:12px;box-shadow:0 20px 40px rgba(15,23,42,.28);border:1px solid #e2e8f0;padding:16px;display:none;font-family:inherit';
    document.body.appendChild(els.backdrop);
    document.body.appendChild(els.highlight);
    document.body.appendChild(els.tooltip);
    els.backdrop.addEventListener('click', close);
  }

  function render() {
    var step = state.steps[state.i], n = state.steps.length;
    var target = step.sel ? document.querySelector(step.sel) : null;
    var visible = !!(target && target.offsetParent !== null);

    if (visible) {
      var r = target.getBoundingClientRect();
      els.highlight.style.display = 'block';
      els.highlight.style.top = (r.top - 6) + 'px';
      els.highlight.style.left = (r.left - 6) + 'px';
      els.highlight.style.width = (r.width + 12) + 'px';
      els.highlight.style.height = (r.height + 12) + 'px';
    } else {
      els.highlight.style.display = 'none';
    }

    var prevDisabled = state.i === 0;
    els.tooltip.innerHTML =
      '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:8px">' +
        '<h3 style="font-size:14px;font-weight:700;color:#0f172a;margin:0;line-height:1.3">' + step.title + '</h3>' +
        '<button type="button" data-gg="close" style="border:0;background:none;cursor:pointer;color:#94a3b8;font-size:15px;line-height:1;padding:2px">✕</button>' +
      '</div>' +
      '<p style="font-size:12.5px;color:#475569;line-height:1.55;margin:0 0 14px">' + step.text + '</p>' +
      '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px">' +
        '<span style="font-size:11px;color:#94a3b8;font-weight:600">Paso ' + (state.i + 1) + ' de ' + n + '</span>' +
        '<div style="display:flex;gap:6px">' +
          '<button type="button" data-gg="prev" ' + (prevDisabled ? 'disabled' : '') + ' style="padding:5px 10px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;font-size:12px;font-weight:600;color:#334155;cursor:' + (prevDisabled ? 'not-allowed' : 'pointer') + ';opacity:' + (prevDisabled ? '.45' : '1') + '">Anterior</button>' +
          '<button type="button" data-gg="next" style="padding:5px 14px;border-radius:8px;border:0;background:#4f46e5;color:#fff;font-size:12px;font-weight:600;cursor:pointer">' + (state.i === n - 1 ? 'Finalizar' : 'Siguiente') + '</button>' +
        '</div>' +
      '</div>';
    els.tooltip.style.display = 'block';

    var tw = els.tooltip.offsetWidth || 340, pad = 14, tx, ty;
    if (visible) {
      var r2 = target.getBoundingClientRect();
      tx = Math.min(window.innerWidth - tw - pad, Math.max(pad, r2.left));
      ty = r2.bottom + 14;
      var th = els.tooltip.offsetHeight || 150;
      if (ty + th > window.innerHeight - pad) ty = Math.max(pad, r2.top - th - 14);
    } else {
      tx = window.innerWidth / 2 - tw / 2;
      ty = window.innerHeight / 2 - 90;
    }
    els.tooltip.style.left = tx + 'px';
    els.tooltip.style.top = ty + 'px';

    if (visible) target.scrollIntoView({ behavior: 'smooth', block: 'center' });

    els.tooltip.querySelector('[data-gg="close"]').onclick = close;
    var pb = els.tooltip.querySelector('[data-gg="prev"]');
    if (pb) pb.onclick = function () { if (state.i > 0) { state.i--; render(); } };
    els.tooltip.querySelector('[data-gg="next"]').onclick = function () {
      if (state.i < n - 1) { state.i++; render(); } else close();
    };
  }

  function close() {
    if (!els.backdrop) return;
    els.backdrop.style.display = 'none';
    els.highlight.style.display = 'none';
    els.tooltip.style.display = 'none';
  }

  window.goboGuideStart = function (key) {
    var steps = window.goboGuideSteps[key];
    if (!steps || !steps.length) return;
    if (!els.backdrop) build();
    state.i = 0; state.steps = steps;
    els.backdrop.style.display = 'block';
    render();
  };

  window.addEventListener('resize', function () {
    if (els.tooltip && els.tooltip.style.display === 'block') render();
  });
})();
</script>
HTML;
}

