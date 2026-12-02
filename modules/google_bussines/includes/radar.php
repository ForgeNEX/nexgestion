<?php
/**
 * GOOGLE BUSINESS · RADAR de competencia y keywords (Sección 9) — MOTOR.
 *
 * Arquitectura de fuentes ENCHUFABLE:
 *   - gb_radar_fuentes() cataloga las fuentes de datos (api_google, api_seo,
 *     ia_web) con su disponibilidad REAL en este entorno y el motivo si no
 *     están disponibles.
 *   - Cada fuente tiene su driver gb_radar_driver_*($listing, $config): en
 *     producción se sustituye el cuerpo por la llamada real (Google Business
 *     Profile API / API de la herramienta SEO / agente IA con navegación).
 *     HOY todos delegan en la simulación determinista (misma ficha + misma
 *     semana ISO = mismos resultados → demostrable y sin red).
 *   - gb_radar_run($listingId, $forzar) es el punto de entrada único: lo
 *     llama la vista (auto-run al cargar si la frecuencia venció), la acción
 *     radar_analyze (forzado) y, en producción, el cron del core.
 *
 * Reglas de portabilidad: SQL sin funciones de fecha (todas las fechas se
 * calculan con date() de PHP y viajan como binds).
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/ai.php';

// ═══════════════════════════════════════════════════════════════════════════
// FUENTES DE DATOS (catálogo + drivers enchufables)
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Catálogo de fuentes del radar con disponibilidad real.
 * Devuelve clave => ['label', 'disponible' => bool, 'detalle' => por qué no].
 */
function gb_radar_fuentes(): array {
    $pdo = $GLOBALS['pdo'];

    // api_google: hace falta al menos una cuenta OAuth/agencia conectada.
    $oauthOk = false;
    try {
        $st = $pdo->query("SELECT COUNT(*) FROM gb_cuentas WHERE deleted_at IS NULL AND metodo <> 'manual' AND estado = 'conectada'");
        $oauthOk = (int)$st->fetchColumn() > 0;
    } catch (Throwable $e) { /* tabla aún no instalada */ }

    $seoKey = (string)gb_setting_get('gb_seo_api_key', '');
    $iaOk   = gb_ai_disponible();

    return [
        'api_google' => [
            'label'      => 'API Google Business',
            'disponible' => $oauthOk,
            'detalle'    => $oauthOk
                ? 'Usa la cuenta OAuth conectada para leer datos oficiales de la ficha.'
                : 'No hay ninguna cuenta OAuth/agencia conectada. Conéctala en «Cuentas y conexiones».',
        ],
        'api_seo' => [
            'label'      => 'API herramienta SEO externa',
            'disponible' => $seoKey !== '',
            'detalle'    => $seoKey !== ''
                ? 'Clave configurada: volúmenes y posiciones desde la herramienta SEO.'
                : 'Falta la clave de la API SEO (ajuste gb_seo_api_key en Configuración).',
        ],
        'ia_web' => [
            'label'      => 'Análisis asistido por IA',
            'disponible' => $iaOk,
            'detalle'    => $iaOk
                ? 'La IA analiza competencia y tendencias con los datos disponibles.'
                : 'IA desactivada en Configuración (proveedor «off»).',
        ],
    ];
}

/**
 * Drivers por fuente — PUNTO DE ENCHUFE para producción.
 * Cada driver debe devolver el array de "observaciones" que consume
 * gb_radar_run(). Hoy los tres delegan en la simulación determinista.
 */
function gb_radar_driver_api_google(array $listing, array $config): array {
    // PRODUCCIÓN: llamar a Business Profile Performance API / Places API
    // (búsqueda cercana por categoría + radio_km) y mapear al formato común.
    return gb_radar_simulacion($listing, $config);
}
function gb_radar_driver_api_seo(array $listing, array $config): array {
    // PRODUCCIÓN: llamar a la herramienta SEO externa (SERP local, volúmenes)
    // con la clave gb_seo_api_key y mapear al formato común.
    return gb_radar_simulacion($listing, $config);
}
function gb_radar_driver_ia_web(array $listing, array $config): array {
    // PRODUCCIÓN: agente IA con navegación/busqueda web; el resumen final ya
    // se redacta con gb_ai_generate('seo', …) en gb_radar_run().
    return gb_radar_simulacion($listing, $config);
}

/**
 * Fuentes efectivas de una ejecución: las configuradas que están disponibles;
 * si ninguna lo está, se usa la simulación local (etiqueta 'simulacion').
 * Devuelve [claves usadas (array), etiqueta legible (string)].
 */
function gb_radar_fuentes_efectivas(array $config): array {
    $catalogo = gb_radar_fuentes();
    $pedidas  = gb_json_list($config['fuentes'] ?? '');
    if (!$pedidas) $pedidas = array_keys($catalogo);
    $usadas = [];
    foreach ($pedidas as $f) {
        if (!empty($catalogo[$f]['disponible'])) $usadas[] = $f;
    }
    if (!$usadas) return [['simulacion'], 'simulación local'];
    return [$usadas, implode(',', $usadas)];
}

// ═══════════════════════════════════════════════════════════════════════════
// CONFIGURACIÓN DEL RADAR POR FICHA
// ═══════════════════════════════════════════════════════════════════════════

/** Valores por defecto de gb_radar_config para una ficha sin fila propia. */
function gb_radar_config_defaults(int $listingId): array {
    return [
        'id' => 0, 'listing_id' => $listingId, 'frecuencia' => 'semanal',
        'radio_km' => 5, 'zona' => '', 'fuentes' => json_encode(['ia_web']),
        'max_competidores' => 8, 'ultimo_analisis' => null,
    ];
}

/**
 * Configuración del radar de la ficha. Con $crear=true inserta la fila por
 * defecto si no existe (necesario antes de un run para poder anotar
 * ultimo_analisis). Devuelve siempre un array con todas las claves.
 */
function gb_radar_config(int $listingId, bool $crear = false): array {
    $pdo = $GLOBALS['pdo'];
    $st  = $pdo->prepare('SELECT * FROM gb_radar_config WHERE listing_id = ?');
    $st->execute([$listingId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if ($row) return $row;
    if (!$crear) return gb_radar_config_defaults($listingId);
    $def = gb_radar_config_defaults($listingId);
    $pdo->prepare('INSERT INTO gb_radar_config (listing_id, frecuencia, radio_km, zona, fuentes, max_competidores, ultimo_analisis)
                   VALUES (?,?,?,?,?,?,NULL)')
        ->execute([$listingId, $def['frecuencia'], $def['radio_km'], $def['zona'], $def['fuentes'], $def['max_competidores']]);
    $st->execute([$listingId]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: $def;
}

/** Catálogo de frecuencias del radar. */
function gb_radar_frecuencias(): array {
    return [
        'diaria'  => ['label' => 'Diaria (cada 24 h)',  'horas' => 24],
        'semanal' => ['label' => 'Semanal (cada 7 días)', 'horas' => 168],
        'manual'  => ['label' => 'Manual (solo con «Analizar ahora»)', 'horas' => 0],
    ];
}

/** ¿Le toca analizar según su frecuencia? (manual nunca vence sola). */
function gb_radar_vencido(array $config): bool {
    $frec = (string)($config['frecuencia'] ?? 'semanal');
    if ($frec === 'manual') return false;
    $ultimo = (string)($config['ultimo_analisis'] ?? '');
    if ($ultimo === '') return true;
    $t = strtotime($ultimo);
    if ($t === false) return true;
    $horas = gb_radar_frecuencias()[$frec]['horas'] ?? 168;
    return (time() - $t) >= $horas * 3600;
}

// ═══════════════════════════════════════════════════════════════════════════
// SIMULACIÓN DETERMINISTA (driver del preview) + utilidades de dominio
// ═══════════════════════════════════════════════════════════════════════════

/** Lunes (ISO) de la semana actual, la "fecha de snapshot" del radar. */
function gb_radar_fecha_snapshot(): string {
    $t = strtotime(date('o') . '-W' . date('W') . '-1');
    return $t !== false ? date('Y-m-d', $t) : date('Y-m-d');
}

/** Ciudad/zona en minúsculas para construir keywords creíbles ('' si no hay). */
function gb_radar_ciudad(array $listing): string {
    $candidatos = [];
    $dir = (string)($listing['direccion'] ?? '');
    if ($dir !== '' && strpos($dir, ',') !== false) {
        $parts = explode(',', $dir);
        $candidatos[] = trim((string)preg_replace('/[0-9ºª\.]+/u', '', (string)end($parts)));
    }
    $zona = trim((string)($listing['zona_servicio'] ?? ''));
    if ($zona !== '') {
        $p = preg_split('/[,y\/]| e /u', $zona) ?: [];
        $candidatos[] = trim((string)($p[0] ?? ''));
    }
    foreach ($candidatos as $c) {
        if ($c !== '' && strlen($c) >= 3) {
            return function_exists('mb_strtolower') ? mb_strtolower($c) : strtolower($c);
        }
    }
    return '';
}

/** Perfil del sector: término de servicio, nombres de competidor y keywords estacionales. */
function gb_radar_perfil_sector(array $listing): array {
    $cat = function_exists('mb_strtolower')
        ? mb_strtolower((string)($listing['categoria_principal'] ?? ''))
        : strtolower((string)($listing['categoria_principal'] ?? ''));

    // estaciones: primavera (3-5) · verano (6-8) · otoño (9-11) · navidad (12-2)
    $perfiles = [
        'canin' => [
            'servicio' => 'peluquería canina',
            'nombres'  => ['Bigotes Pet Spa', 'Lola Grooming', 'Patitas Limpias', 'Can & Style', 'El Salón del Perro'],
            'estacional' => [
                'primavera' => ['corte de primavera perro', 'antiparasitarios perro'],
                'verano'    => ['deslanado perro', 'baño refrescante perro'],
                'otoño'     => ['hidratación pelo perro', 'corte otoño perro'],
                'navidad'   => ['peluquería canina navidad', 'lazo y corte navideño perro'],
            ],
        ],
        'cafeter' => [
            'servicio' => 'cafetería',
            'nombres'  => ['Café Origen', 'La Tostadora', 'Aroma & Grano', 'Cafetería El Patio', 'Brunch Lab'],
            'estacional' => [
                'primavera' => ['terraza brunch', 'café de especialidad terraza'],
                'verano'    => ['café frío', 'smoothies desayuno'],
                'otoño'     => ['chocolate con churros', 'pumpkin latte'],
                'navidad'   => ['roscón de reyes', 'merienda navideña'],
            ],
        ],
        'dental' => [
            'servicio' => 'clínica dental',
            'nombres'  => ['Clínica Dental Alba', 'Dental Salud Plus', 'Odontología Vega', 'Sonríe Dental', 'Clínica Perio'],
            'estacional' => [
                'primavera' => ['blanqueamiento dental primavera', 'ortodoncia invisible'],
                'verano'    => ['blanqueamiento dental verano', 'urgencias dentales agosto'],
                'otoño'     => ['revisión dental vuelta al cole', 'limpieza dental otoño'],
                'navidad'   => ['blanqueamiento antes de navidad', 'urgencias dentales navidad'],
            ],
        ],
        'restaurante' => [
            'servicio' => 'restaurante',
            'nombres'  => ['Casa Manuela', 'El Rincón del Sur', 'Taberna Alcázar', 'La Lonja Chica', 'Fogón de Ana'],
            'estacional' => [
                'primavera' => ['terraza para comer', 'menú de feria'],
                'verano'    => ['salmorejo', 'cenas en terraza'],
                'otoño'     => ['menú de temporada otoño', 'arroces y guisos'],
                'navidad'   => ['menú de navidad para empresas', 'comida de navidad'],
            ],
        ],
        'inmobiliar' => [
            'servicio' => 'inmobiliaria',
            'nombres'  => ['Habitat Sur Inmobiliaria', 'Pisos & Casas Real', 'Inmoluz', 'Vivienda Directa', 'Casas del Río'],
            'estacional' => [
                'primavera' => ['comprar piso primavera', 'tasación gratuita vivienda'],
                'verano'    => ['alquiler vacacional', 'vender piso antes de septiembre'],
                'otoño'     => ['alquiler piso estudiantes', 'hipotecas tipo fijo'],
                'navidad'   => ['vender piso año nuevo', 'inversión inmobiliaria'],
            ],
        ],
        'taller' => [
            'servicio' => 'taller mecánico',
            'nombres'  => ['AutoTaller Reyes', 'Mecánica Rápida Sur', 'Talleres Giralda', 'Box Motor', 'Neumáticos y Más'],
            'estacional' => [
                'primavera' => ['pre-itv', 'cambio neumáticos verano'],
                'verano'    => ['revisión aire acondicionado coche', 'puesta a punto viaje'],
                'otoño'     => ['neumáticos de invierno', 'revisión batería coche'],
                'navidad'   => ['revisión antes de viaje navidad', 'taller abierto en navidad'],
            ],
        ],
    ];
    foreach ($perfiles as $k => $p) {
        if ($cat !== '' && strpos($cat, $k) !== false) return $p;
    }
    $servicio = $cat !== '' ? $cat : 'negocio local';
    return [
        'servicio' => $servicio,
        'nombres'  => ['Competidor del Barrio', 'Grupo Local Sur', 'Servicios Giralda', 'Centro Avenida', 'Norte y Sur'],
        'estacional' => [
            'primavera' => [$servicio . ' ofertas primavera'],
            'verano'    => [$servicio . ' verano'],
            'otoño'     => [$servicio . ' ofertas otoño'],
            'navidad'   => [$servicio . ' navidad'],
        ],
    ];
}

/** Estación "comercial" del mes actual (para keywords estacionales). */
function gb_radar_estacion(?int $mes = null): string {
    $m = $mes ?? (int)date('n');
    if ($m >= 3 && $m <= 5) return 'primavera';
    if ($m >= 6 && $m <= 8) return 'verano';
    if ($m >= 9 && $m <= 11) return 'otoño';
    return 'navidad';
}

/**
 * Driver de SIMULACIÓN determinista: no toca BD, solo "observa" y propone.
 * Los drivers reales deben devolver este mismo formato.
 */
function gb_radar_simulacion(array $listing, array $config): array {
    return [
        'fecha_snapshot' => gb_radar_fecha_snapshot(),
        'semana'         => date('o-W'),
        'perfil'         => gb_radar_perfil_sector($listing),
        'ciudad'         => gb_radar_ciudad($listing),
        'estacion'       => gb_radar_estacion(),
    ];
}

// ═══════════════════════════════════════════════════════════════════════════
// PIEZAS DEL ANÁLISIS (snapshots, detección, keywords, recos, alertas)
// ═══════════════════════════════════════════════════════════════════════════

/** ¿Existe ya una alerta abierta (no leída) con este título? (anti-duplicados). */
function gb_radar_alerta_crear(int $listingId, string $tipo, string $titulo, string $detalle, string $prioridad = 'media'): bool {
    $pdo = $GLOBALS['pdo'];
    $st = $pdo->prepare('SELECT COUNT(*) FROM gb_alertas WHERE listing_id = ? AND titulo = ? AND leida = 0');
    $st->execute([$listingId, $titulo]);
    if ((int)$st->fetchColumn() > 0) return false;
    $pdo->prepare('INSERT INTO gb_alertas (listing_id, tipo, titulo, detalle, prioridad, leida, created_at) VALUES (?,?,?,?,?,0,?)')
        ->execute([$listingId, $tipo, $titulo, $detalle, $prioridad, date('Y-m-d H:i:s')]);
    return true;
}

/**
 * Snapshot semanal de un competidor activo: evolución determinista pequeña
 * (semilla crc32(nombre.semana ISO)). Inserta en gb_competidor_historial solo
 * si no existe (competidor_id, fecha) — DELETE+INSERT portable — y actualiza
 * la fila del competidor con los últimos valores.
 * Devuelve el snapshot ['nuevo'=>bool, 'prev_reviews'=>?int, …métricas].
 */
function gb_radar_snapshot_competidor(array $comp, string $fechaSnap): array {
    $pdo = $GLOBALS['pdo'];
    $cid = (int)$comp['id'];

    $st = $pdo->prepare('SELECT COUNT(*) FROM gb_competidor_historial WHERE competidor_id = ? AND fecha = ?');
    $st->execute([$cid, $fechaSnap]);
    $yaExiste = (int)$st->fetchColumn() > 0;

    // Último snapshot ANTERIOR a esta semana (para % de crecimiento de reseñas).
    $st = $pdo->prepare('SELECT num_reviews FROM gb_competidor_historial WHERE competidor_id = ? AND fecha < ? ORDER BY fecha DESC LIMIT 1');
    $st->execute([$cid, $fechaSnap]);
    $prevReviews = $st->fetchColumn();
    $prevReviews = $prevReviews === false ? null : (int)$prevReviews;

    if ($yaExiste) {
        // Ya analizado esta semana: no re-derivar (2ª ejecución = sin duplicados).
        return [
            'nuevo' => false, 'prev_reviews' => $prevReviews,
            'rating' => (float)$comp['rating'], 'num_reviews' => (int)$comp['num_reviews'],
            'posts_mes' => (int)$comp['posts_mes'], 'completitud' => (int)$comp['completitud'],
        ];
    }

    mt_srand(crc32((string)$comp['nombre'] . date('o-W')));
    $rating = round(max(3.5, min(5.0, (float)$comp['rating'] + mt_rand(-10, 10) / 100)), 1);
    $numRev = max(0, (int)$comp['num_reviews'] + mt_rand(0, 6));
    $posts  = max(0, (int)$comp['posts_mes'] + mt_rand(-1, 1));
    $compl  = max(0, min(100, (int)$comp['completitud'] + mt_rand(-3, 3)));

    // DELETE+INSERT (portable SQLite/MySQL, sin ON CONFLICT/ON DUPLICATE).
    $pdo->prepare('DELETE FROM gb_competidor_historial WHERE competidor_id = ? AND fecha = ?')->execute([$cid, $fechaSnap]);
    $pdo->prepare('INSERT INTO gb_competidor_historial (competidor_id, fecha, rating, num_reviews, posts_mes, completitud) VALUES (?,?,?,?,?,?)')
        ->execute([$cid, $fechaSnap, $rating, $numRev, $posts, $compl]);
    $pdo->prepare('UPDATE gb_competidores SET rating = ?, num_reviews = ?, posts_mes = ?, completitud = ?, updated_at = ? WHERE id = ?')
        ->execute([$rating, $numRev, $posts, $compl, date('Y-m-d H:i:s'), $cid]);

    return ['nuevo' => true, 'prev_reviews' => $prevReviews, 'rating' => $rating,
            'num_reviews' => $numRev, 'posts_mes' => $posts, 'completitud' => $compl];
}

/**
 * Detección de 0-1 competidor nuevo esta semana si hay hueco (menos activos
 * que max_competidores). Determinista por (ficha, semana). Devuelve la fila
 * insertada o null.
 */
function gb_radar_detectar_competidor(array $listing, array $config, array $obs): ?array {
    $pdo = $GLOBALS['pdo'];
    $lid = (int)$listing['id'];

    $st = $pdo->prepare('SELECT COUNT(*) FROM gb_competidores WHERE listing_id = ? AND activo = 1');
    $st->execute([$lid]);
    if ((int)$st->fetchColumn() >= (int)($config['max_competidores'] ?? 8)) return null;

    mt_srand(crc32($lid . '|nuevo-comp|' . date('o-W')));
    if (mt_rand(1, 100) > 40) return null; // no siempre aparece uno

    $st = $pdo->prepare('SELECT nombre FROM gb_competidores WHERE listing_id = ?');
    $st->execute([$lid]);
    $existentes = array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);

    $perfil   = $obs['perfil'];
    $sufijos  = ['', ' Centro', ' Sur', ' Express', ' Premium'];
    $nombre   = null;
    foreach ($perfil['nombres'] as $i => $base) {
        $cand = $perfil['nombres'][(crc32($lid . date('o-W')) + $i) % count($perfil['nombres'])]
              . $sufijos[($i + mt_rand(0, 4)) % count($sufijos)];
        if (!in_array($cand, $existentes, true)) { $nombre = $cand; break; }
    }
    if ($nombre === null) return null;

    $ciudad = $obs['ciudad'] !== '' ? $obs['ciudad'] : 'la zona';
    $kw1 = $perfil['servicio'] . ($obs['ciudad'] !== '' ? ' ' . $obs['ciudad'] : '');
    $est = $perfil['estacional'][$obs['estacion']] ?? [];
    $kw2 = $est ? ($est[mt_rand(0, count($est) - 1)] . ($obs['ciudad'] !== '' ? ' ' . $obs['ciudad'] : '')) : '';
    $keywords = array_values(array_filter([$kw1, $kw2]));

    $now = date('Y-m-d H:i:s');
    $pdo->prepare('INSERT INTO gb_competidores (listing_id, nombre, categoria_principal, rating, num_reviews, posts_mes,
                   completitud, distancia_km, keywords, atributos, detectado_auto, activo, created_at, updated_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,1,1,?,?)')
        ->execute([
            $lid, $nombre, $listing['categoria_principal'] ?: null,
            round(mt_rand(37, 49) / 10, 1), mt_rand(8, 60), mt_rand(0, 4),
            mt_rand(45, 85), round(mt_rand(4, (int)max(5, (float)($config['radio_km'] ?? 5) * 10)) / 10, 1),
            json_encode($keywords, JSON_UNESCAPED_UNICODE), json_encode([]), $now, $now,
        ]);
    $id = (int)$pdo->lastInsertId();
    $row = gb_fetch('gb_competidores', $id) ?? [];

    gb_radar_alerta_crear($lid, 'competidor',
        'Competidor nuevo detectado: ' . $nombre,
        'El radar ha detectado a «' . $nombre . '» (' . ($listing['categoria_principal'] ?: 'misma categoría') . ') a '
        . str_replace('.', ',', (string)$row['distancia_km']) . ' km, en ' . $ciudad . '. Añadido a la vigilancia automática.',
        'media');
    return $row;
}

/**
 * Keywords: recalcula tendencias por evolución de posición y añade 1-2
 * keywords gap/estacionales según el mes (origen 'radar', sin duplicar por el
 * UNIQUE (listing_id, keyword)). Devuelve ['nuevas'=>[...], 'tendencias'=>n].
 */
function gb_radar_actualizar_keywords(array $listing, array $obs): array {
    $pdo = $GLOBALS['pdo'];
    $lid = (int)$listing['id'];
    $now = date('Y-m-d H:i:s');
    $hace7 = date('Y-m-d', strtotime('-7 days'));

    $st = $pdo->prepare('SELECT * FROM gb_keywords WHERE listing_id = ? AND activo = 1');
    $st->execute([$lid]);
    $keywords = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $propias  = [];
    foreach ($keywords as $k) $propias[] = function_exists('mb_strtolower') ? mb_strtolower((string)$k['keyword']) : strtolower((string)$k['keyword']);

    // (1) Recalcular tendencia: posición actual vs hace 7 días (gb_rankings).
    $tendenciasCambiadas = 0;
    $stPrev = $pdo->prepare('SELECT posicion FROM gb_rankings WHERE keyword_id = ? AND fecha <= ? ORDER BY fecha DESC LIMIT 1');
    foreach ($keywords as $k) {
        if ($k['posicion'] === null) continue;
        $stPrev->execute([(int)$k['id'], $hace7]);
        $prev = $stPrev->fetchColumn();
        $prev = $prev === false ? $k['posicion_anterior'] : $prev;
        if ($prev === null) continue;
        $delta = (int)$prev - (int)$k['posicion']; // >0 = mejora (número menor)
        $nueva = $delta > 0 ? 'subiendo' : ($delta < 0 ? 'bajando' : 'estable');
        if ($nueva !== (string)$k['tendencia']) {
            $pdo->prepare('UPDATE gb_keywords SET tendencia = ?, updated_at = ? WHERE id = ?')
                ->execute([$nueva, $now, (int)$k['id']]);
            $tendenciasCambiadas++;
        }
    }

    // (2) Candidatas nuevas: gap (las usa la competencia y la ficha no) +
    //     estacionales del mes actual. Máximo 2 por ejecución.
    $candidatas = [];
    $st = $pdo->prepare('SELECT keywords FROM gb_competidores WHERE listing_id = ? AND activo = 1');
    $st->execute([$lid]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) ?: [] as $json) {
        foreach (gb_json_list($json) as $kw) {
            $kwL = function_exists('mb_strtolower') ? mb_strtolower((string)$kw) : strtolower((string)$kw);
            if ($kwL !== '' && !in_array($kwL, $propias, true)) {
                $candidatas[$kwL] = ['keyword' => $kwL, 'es_gap' => 1, 'estacional' => 0];
            }
        }
    }
    $sufCiudad = $obs['ciudad'] !== '' ? ' ' . $obs['ciudad'] : '';
    foreach (($obs['perfil']['estacional'][$obs['estacion']] ?? []) as $kw) {
        $kwL = (function_exists('mb_strtolower') ? mb_strtolower($kw) : strtolower($kw)) . $sufCiudad;
        if (!in_array($kwL, $propias, true) && !isset($candidatas[$kwL])) {
            $candidatas[$kwL] = ['keyword' => $kwL, 'es_gap' => 0, 'estacional' => 1];
        }
    }

    $nuevas = [];
    $stDup  = $pdo->prepare('SELECT COUNT(*) FROM gb_keywords WHERE listing_id = ? AND keyword = ?');
    foreach ($candidatas as $c) {
        if (count($nuevas) >= 2) break;
        $stDup->execute([$lid, $c['keyword']]);
        if ((int)$stDup->fetchColumn() > 0) continue; // respeta el UNIQUE sin fallar
        mt_srand(crc32($c['keyword'] . '|' . $lid));
        $volumen    = 60 + (crc32($c['keyword']) % 340);
        $dificultad = mt_rand(15, 55);
        $pdo->prepare("INSERT INTO gb_keywords (listing_id, keyword, volumen, tendencia, dificultad, viral, es_gap,
                       estacional, posicion, posicion_anterior, origen, activo, created_at, updated_at)
                       VALUES (?,?,?,?,?,?,?,?,NULL,NULL,'radar',1,?,?)")
            ->execute([$lid, $c['keyword'], $volumen, $c['estacional'] ? 'subiendo' : 'estable', $dificultad,
                       $c['estacional'] ? 1 : 0, $c['es_gap'], $c['estacional'], $now, $now]);
        $c['id'] = (int)$pdo->lastInsertId();
        $c['volumen'] = $volumen;
        $nuevas[] = $c;

        if ($c['es_gap']) {
            gb_radar_alerta_crear($lid, 'keyword',
                'La competencia posiciona por «' . $c['keyword'] . '» y tú no',
                'Keyword gap detectada por el radar (volumen estimado ' . gb_num($volumen) . '/mes). Añadida a tu lista de keywords con origen radar.',
                'media');
        }
    }

    // (3) Caída de posición propia >3 puestos vs hace 7 días → alerta.
    foreach ($keywords as $k) {
        if ($k['posicion'] === null) continue;
        $stPrev->execute([(int)$k['id'], $hace7]);
        $prev = $stPrev->fetchColumn();
        if ($prev === false || $prev === null) continue;
        $caida = (int)$k['posicion'] - (int)$prev;
        if ($caida > 3) {
            gb_radar_alerta_crear($lid, 'keyword',
                'Caída de posición en «' . $k['keyword'] . '»',
                'Has pasado del puesto ' . (int)$prev . ' al ' . (int)$k['posicion'] . ' en los últimos 7 días (-' . $caida . '). Revisa contenido y reseñas recientes.',
                'alta');
        }
    }

    return ['nuevas' => $nuevas, 'tendencias' => $tendenciasCambiadas];
}

/** Puntuación 0-100 de una recomendación (fórmula determinista y coherente). */
function gb_radar_puntuar(string $tipo, int $prioridad, ?array $kw = null, int $semanasAntiguedad = 0): int {
    $base = ['keyword' => 70, 'review' => 66, 'post' => 60, 'foto' => 52, 'categoria' => 46, 'atributo' => 42, 'horario' => 44][$tipo] ?? 50;
    $p = $base + (3 - max(1, min(3, $prioridad))) * 9 - min(20, $semanasAntiguedad * 2);
    if ($kw) {
        $p += (int)min(15, ((int)($kw['volumen'] ?? 0)) / 60);
        if (!empty($kw['es_gap'])) $p += 8;
        if (($kw['tendencia'] ?? '') === 'subiendo') $p += 5;
        if (!empty($kw['viral'])) $p += 4;
    }
    return max(5, min(100, (int)round($p)));
}

/**
 * Recalcula la puntuación de las recomendaciones abiertas y genera 3-6 nuevas
 * accionables sin duplicar títulos abiertos. Devuelve nº de nuevas.
 */
function gb_radar_recomendaciones(array $listing, array $obs): int {
    $pdo = $GLOBALS['pdo'];
    $lid = (int)$listing['id'];
    $now = date('Y-m-d H:i:s');
    $hoyTs = time();

    $st = $pdo->prepare("SELECT * FROM gb_recomendaciones WHERE listing_id = ? AND estado IN ('nueva','tarea','post')");
    $st->execute([$lid]);
    $abiertas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $titulosAbiertos = array_map(fn($r) => (string)$r['titulo'], $abiertas);

    $stKw = $pdo->prepare('SELECT * FROM gb_keywords WHERE id = ?');

    // (e.1) Re-puntuar las abiertas (envejecen; las de keyword siguen el dato real).
    foreach ($abiertas as $r) {
        $kw = null;
        if (!empty($r['keyword_id'])) {
            $stKw->execute([(int)$r['keyword_id']]);
            $kw = $stKw->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        $sem = (int)floor(max(0, $hoyTs - (strtotime((string)$r['created_at']) ?: $hoyTs)) / 604800);
        $p = gb_radar_puntuar((string)$r['tipo'], (int)$r['prioridad'], $kw, $sem);
        if ($p !== (int)$r['puntuacion']) {
            $pdo->prepare('UPDATE gb_recomendaciones SET puntuacion = ?, updated_at = ? WHERE id = ?')
                ->execute([$p, $now, (int)$r['id']]);
        }
    }

    // (e.2) Candidatas nuevas a partir del estado REAL de la ficha.
    $cand = [];
    $add = function (string $tipo, string $titulo, string $detalle, int $prio, ?array $kw = null) use (&$cand, $titulosAbiertos) {
        if (in_array($titulo, $titulosAbiertos, true)) return;
        foreach ($cand as $c) if ($c['titulo'] === $titulo) return;
        $cand[] = ['tipo' => $tipo, 'titulo' => $titulo, 'detalle' => $detalle, 'prioridad' => $prio,
                   'keyword_id' => $kw['id'] ?? null, 'puntuacion' => gb_radar_puntuar($tipo, $prio, $kw)];
    };

    // Keywords gap / estacionales sin posición o lejos del top 3.
    $st = $pdo->prepare('SELECT * FROM gb_keywords WHERE listing_id = ? AND activo = 1 ORDER BY volumen DESC');
    $st->execute([$lid]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $kw) {
        $kw['id'] = (int)$kw['id'];
        if (!empty($kw['es_gap']) && ($kw['posicion'] === null || (int)$kw['posicion'] > 3)) {
            $add('keyword', 'Posiciona la keyword «' . $kw['keyword'] . '»',
                'La competencia ya posiciona por esta búsqueda (volumen ' . gb_num($kw['volumen']) . '/mes). Añádela a la descripción, publica sobre ella y pide reseñas que la mencionen.',
                1, $kw);
        } elseif (!empty($kw['estacional']) && $obs['estacion'] === gb_radar_estacion()) {
            $add('post', 'Publica sobre «' . $kw['keyword'] . '» (' . $obs['estacion'] . ')',
                'Keyword estacional en su mejor momento del año. Una publicación con foto y botón de contacto puede captar la demanda de ' . $obs['estacion'] . '.',
                2, $kw);
        }
    }

    // Reseñas pendientes (las 1-2★ con prioridad máxima).
    $st = $pdo->prepare('SELECT COUNT(*) FROM gb_reviews WHERE listing_id = ? AND respondida = 0');
    $st->execute([$lid]);
    $sinResp = (int)$st->fetchColumn();
    $st = $pdo->prepare('SELECT autor, rating FROM gb_reviews WHERE listing_id = ? AND respondida = 0 AND rating <= 2 ORDER BY fecha ASC LIMIT 1');
    $st->execute([$lid]);
    if ($neg = $st->fetch(PDO::FETCH_ASSOC)) {
        $add('review', 'Atiende la reseña negativa de ' . ((string)$neg['autor'] ?: 'un cliente'),
            'Reseña de ' . (int)$neg['rating'] . '★ sin responder. Una respuesta rápida y empática reduce su impacto en la nota media y demuestra atención al cliente.', 1);
    } elseif ($sinResp > 0) {
        $add('review', 'Responde las reseñas pendientes (' . $sinResp . ')',
            'Tienes ' . $sinResp . ' reseña' . ($sinResp === 1 ? '' : 's') . ' sin responder. El ratio de respuesta influye en la posición local.', 2);
    }

    // Ritmo de publicaciones (>30 días sin publicar).
    $st = $pdo->prepare("SELECT MAX(fecha_publicado) FROM gb_posts WHERE listing_id = ? AND estado = 'publicado'");
    $st->execute([$lid]);
    $ultimoPost = (string)($st->fetchColumn() ?: '');
    if ($ultimoPost === '' || strtotime($ultimoPost) < strtotime('-30 days')) {
        $add('post', 'Retoma el ritmo de publicaciones',
            ($ultimoPost === '' ? 'La ficha no tiene ninguna publicación.' : 'Última publicación: ' . gb_date_es($ultimoPost) . '.')
            . ' Google premia la actividad: al menos una novedad semanal.', 2);
    }

    // Fotos recientes (>60 días sin subir ninguna).
    $st = $pdo->prepare("SELECT MAX(fecha_subida) FROM gb_fotos WHERE listing_id = ? AND estado = 'subida'");
    $st->execute([$lid]);
    $ultimaFoto = (string)($st->fetchColumn() ?: '');
    if ($ultimaFoto === '' || strtotime($ultimaFoto) < strtotime('-60 days')) {
        $add('foto', 'Renueva las fotos de la ficha',
            'Sin fotos nuevas en los últimos 60 días. Las fichas con fotos recientes reciben más clics y solicitudes de ruta.', 2);
    }

    // Atributos incompletos.
    if (count(gb_json_list($listing['atributos'] ?? '')) < 3) {
        $add('atributo', 'Completa los atributos de la ficha',
            'Menos de 3 atributos marcados (parking, accesibilidad, pago con tarjeta…). Los atributos activan filtros de búsqueda de Google.', 3);
    }

    // Categoría secundaria que la competencia sí usa.
    $st = $pdo->prepare('SELECT categoria_principal, COUNT(*) n FROM gb_competidores WHERE listing_id = ? AND activo = 1 AND categoria_principal IS NOT NULL GROUP BY categoria_principal ORDER BY n DESC');
    $st->execute([$lid]);
    $secundarias = gb_json_list($listing['categorias_secundarias'] ?? '');
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $cRow) {
        $catComp = (string)$cRow['categoria_principal'];
        if ($catComp !== '' && $catComp !== (string)$listing['categoria_principal'] && !in_array($catComp, $secundarias, true) && (int)$cRow['n'] >= 2) {
            $add('categoria', 'Valora añadir la categoría «' . $catComp . '»',
                (int)$cRow['n'] . ' competidores vigilados usan esta categoría y tu ficha no la tiene ni como secundaria.', 3);
            break;
        }
    }

    // Horario semanal incompleto.
    $st = $pdo->prepare('SELECT COUNT(*) FROM gb_horarios WHERE listing_id = ? AND (cerrado = 1 OR apertura1 IS NOT NULL)');
    $st->execute([$lid]);
    if ((int)$st->fetchColumn() < 7) {
        $add('horario', 'Completa el horario semanal',
            'Faltan días por definir en el horario. Un horario incompleto genera desconfianza y consultas innecesarias.', 2);
    }

    usort($cand, fn($a, $b) => $b['puntuacion'] <=> $a['puntuacion']);
    $cand = array_slice($cand, 0, 6);

    $ins = $pdo->prepare("INSERT INTO gb_recomendaciones (listing_id, tipo, titulo, detalle, prioridad, puntuacion, keyword_id, estado, created_at, updated_at)
                          VALUES (?,?,?,?,?,?,?, 'nueva', ?, ?)");
    foreach ($cand as $c) {
        $ins->execute([$lid, $c['tipo'], $c['titulo'], $c['detalle'], $c['prioridad'], $c['puntuacion'], $c['keyword_id'], $now, $now]);
    }
    return count($cand);
}

// ═══════════════════════════════════════════════════════════════════════════
// EJECUCIÓN COMPLETA DEL RADAR
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Ejecuta el radar de una ficha. Si !$forzar respeta la frecuencia de
 * gb_radar_config (diaria=24h, semanal=7d, manual=solo forzado).
 *
 * Devuelve ['ok', 'ejecutado' => bool, 'resumen', 'fuente', 'snapshots',
 *           'competidores_nuevos', 'keywords_nuevas', 'alertas',
 *           'recomendaciones', 'run_id', 'msg'].
 */
function gb_radar_run(int $listingId, bool $forzar = false): array {
    $pdo = $GLOBALS['pdo'];
    $listing = gb_listing($listingId);
    if (!$listing) {
        return ['ok' => false, 'ejecutado' => false, 'msg' => 'La ficha no existe o fue eliminada.'];
    }
    $config = gb_radar_config($listingId, true);

    if (!$forzar) {
        if (($config['frecuencia'] ?? 'semanal') === 'manual') {
            return ['ok' => true, 'ejecutado' => false, 'msg' => 'Radar en modo manual: usa «Analizar ahora».'];
        }
        if (!gb_radar_vencido($config)) {
            return ['ok' => true, 'ejecutado' => false,
                    'msg' => 'Análisis al día (último: ' . gb_datetime_es($config['ultimo_analisis'] ?? null) . ').'];
        }
    }

    [$fuentesUsadas, $fuenteLabel] = gb_radar_fuentes_efectivas($config);

    // Observaciones de la(s) fuente(s): todos los drivers comparten formato y
    // hoy delegan en la simulación determinista, así que basta el primero.
    $driver = 'gb_radar_driver_' . $fuentesUsadas[0];
    $obs = function_exists($driver) ? $driver($listing, $config) : gb_radar_simulacion($listing, $config);

    $now       = date('Y-m-d H:i:s');
    $fechaSnap = $obs['fecha_snapshot'];

    // (a)+(b) Snapshot semanal de cada competidor activo + alerta por subidas >15%.
    $st = $pdo->prepare('SELECT * FROM gb_competidores WHERE listing_id = ? AND activo = 1 ORDER BY num_reviews DESC');
    $st->execute([$listingId]);
    $competidores = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $snapshots = 0;
    foreach ($competidores as $comp) {
        $snap = gb_radar_snapshot_competidor($comp, $fechaSnap);
        if (!$snap['nuevo']) continue;
        $snapshots++;
        if ($snap['prev_reviews'] !== null && $snap['prev_reviews'] > 0) {
            $inc = ($snap['num_reviews'] - $snap['prev_reviews']) / $snap['prev_reviews'];
            if ($inc > 0.15) {
                gb_radar_alerta_crear($listingId, 'competidor',
                    '«' . $comp['nombre'] . '» suma +' . round($inc * 100) . '% de reseñas',
                    'Pasó de ' . gb_num($snap['prev_reviews']) . ' a ' . gb_num($snap['num_reviews'])
                    . ' reseñas desde el último análisis y publica ' . (int)$snap['posts_mes'] . ' posts/mes. Refuerza tu captación de reseñas.',
                    'alta');
            }
        }
    }

    // (c) Detección de 0-1 competidor nuevo si hay hueco.
    $nuevoComp = gb_radar_detectar_competidor($listing, $config, $obs);

    // (d) Keywords: tendencias + 1-2 gap/estacionales nuevas + alertas de caída.
    $kwRes = gb_radar_actualizar_keywords($listing, $obs);

    // (e) Recomendaciones: re-puntuar abiertas + 3-6 nuevas accionables.
    $numRecos = gb_radar_recomendaciones($listing, $obs);

    // (f) Nº de alertas realmente creadas en esta ejecución.
    $st = $pdo->prepare('SELECT COUNT(*) FROM gb_alertas WHERE listing_id = ? AND created_at >= ?');
    $st->execute([$listingId, $now]);
    $numAlertas = (int)$st->fetchColumn();

    // (g) Resumen en lenguaje natural con los datos del análisis.
    $st = $pdo->prepare('SELECT COUNT(*), AVG(posicion) FROM gb_keywords WHERE listing_id = ? AND activo = 1 AND posicion IS NOT NULL');
    $st->execute([$listingId]);
    [$nKwPos, $posMedia] = $st->fetch(PDO::FETCH_NUM) ?: [0, null];
    $top = $competidores[0] ?? null;
    $datos = [
        'semana analizada'        => $obs['semana'],
        'competidores vigilados'  => count($competidores) + ($nuevoComp ? 1 : 0),
        'competidor más fuerte'   => $top ? $top['nombre'] . ' (' . gb_num($top['num_reviews']) . ' reseñas)' : 'ninguno',
        'competidor nuevo'        => $nuevoComp ? $nuevoComp['nombre'] : 'no',
        'posición media propia'   => $posMedia !== null ? number_format((float)$posMedia, 1, ',', '.') . ' (' . (int)$nKwPos . ' keywords)' : 'sin datos',
        'keywords nuevas del radar' => $kwRes['nuevas'] ? implode(' · ', array_map(fn($k) => $k['keyword'], $kwRes['nuevas'])) : 'ninguna',
        'alertas generadas'       => $numAlertas,
        'recomendaciones nuevas'  => $numRecos,
    ];
    $ia = gb_ai_generate('seo',
        'Redacta un resumen breve (4-6 frases, tono profesional y accionable, en español) del análisis semanal del radar de '
        . 'competencia local de la ficha de Google Business, a partir de los datos facilitados. Menciona el competidor a vigilar, '
        . 'las keywords nuevas y qué conviene hacer esta semana.',
        ['listing' => $listing, 'datos' => $datos]);
    $resumen = $ia['ok'] && trim((string)$ia['texto']) !== ''
        ? trim((string)$ia['texto'])
        : 'Análisis de la semana ' . $obs['semana'] . ': ' . count($competidores) . ' competidores vigilados, '
          . count($kwRes['nuevas']) . ' keywords nuevas, ' . $numAlertas . ' alertas y ' . $numRecos . ' recomendaciones.';

    $pdo->prepare('INSERT INTO gb_radar_runs (listing_id, fecha, fuente, resumen, num_alertas, num_recomendaciones) VALUES (?,?,?,?,?,?)')
        ->execute([$listingId, $now, $fuenteLabel, $resumen, $numAlertas, $numRecos]);
    $runId = (int)$pdo->lastInsertId();

    // (h) Marca de último análisis + traza en el historial de la ficha.
    $pdo->prepare('UPDATE gb_radar_config SET ultimo_analisis = ? WHERE listing_id = ?')->execute([$now, $listingId]);
    gb_historial_log($listingId, 'sistema', 'Radar', null,
        'Análisis ejecutado (' . $fuenteLabel . '): ' . $snapshots . ' snapshots, '
        . count($kwRes['nuevas']) . ' keywords nuevas, ' . $numAlertas . ' alertas, ' . $numRecos . ' recomendaciones.');

    return [
        'ok' => true, 'ejecutado' => true, 'run_id' => $runId, 'fuente' => $fuenteLabel,
        'resumen' => $resumen, 'snapshots' => $snapshots,
        'competidores_nuevos' => $nuevoComp ? 1 : 0, 'competidor_nuevo' => $nuevoComp['nombre'] ?? null,
        'keywords_nuevas' => count($kwRes['nuevas']), 'alertas' => $numAlertas, 'recomendaciones' => $numRecos,
        'msg' => 'Análisis completado: ' . $snapshots . ' snapshots, ' . count($kwRes['nuevas']) . ' keywords nuevas, '
               . $numAlertas . ' alerta' . ($numAlertas === 1 ? '' : 's') . ' y ' . $numRecos . ' recomendaci'
               . ($numRecos === 1 ? 'ón' : 'ones') . ' nueva' . ($numRecos === 1 ? '' : 's') . '.',
    ];
}
