<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Devuelve puntos para el mapa Leaflet.
 * Incluye TODOS los prospectos: si no tienen lat/lng, se usa el centroide
 * de su provincia (España); si tampoco hay provincia, se sitúan cerca del
 * centro geográfico de España con un pequeño jitter para no apilarse.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';
header('Content-Type: application/json; charset=utf-8');

// Centroides aproximados de provincias españolas (lat, lng).
$PROV_CENTROIDS = [
    'alava' => [42.85, -2.67], 'álava' => [42.85, -2.67], 'araba' => [42.85, -2.67],
    'albacete' => [38.99, -1.86],
    'alicante' => [38.35, -0.49], 'alacant' => [38.35, -0.49],
    'almeria' => [36.84, -2.46], 'almería' => [36.84, -2.46],
    'asturias' => [43.36, -5.85], 'oviedo' => [43.36, -5.85],
    'avila' => [40.66, -4.70], 'ávila' => [40.66, -4.70],
    'badajoz' => [38.88, -6.97],
    'baleares' => [39.57, 2.65], 'illes balears' => [39.57, 2.65], 'islas baleares' => [39.57, 2.65],
    'barcelona' => [41.39, 2.17],
    'burgos' => [42.34, -3.70],
    'caceres' => [39.47, -6.37], 'cáceres' => [39.47, -6.37],
    'cadiz' => [36.53, -6.29], 'cádiz' => [36.53, -6.29],
    'cantabria' => [43.46, -3.81], 'santander' => [43.46, -3.81],
    'castellon' => [39.99, -0.04], 'castellón' => [39.99, -0.04],
    'ceuta' => [35.89, -5.32],
    'ciudad real' => [38.99, -3.93],
    'cordoba' => [37.89, -4.78], 'córdoba' => [37.89, -4.78],
    'cuenca' => [40.07, -2.13],
    'girona' => [41.98, 2.82], 'gerona' => [41.98, 2.82],
    'granada' => [37.18, -3.60],
    'guadalajara' => [40.63, -3.17],
    'gipuzkoa' => [43.32, -1.98], 'guipuzcoa' => [43.32, -1.98], 'guipúzcoa' => [43.32, -1.98],
    'huelva' => [37.26, -6.94],
    'huesca' => [42.14, -0.41],
    'jaen' => [37.78, -3.78], 'jaén' => [37.78, -3.78],
    'la coruña' => [43.36, -8.41], 'a coruña' => [43.36, -8.41], 'coruña' => [43.36, -8.41],
    'la rioja' => [42.27, -2.47], 'rioja' => [42.27, -2.47], 'logroño' => [42.27, -2.47],
    'las palmas' => [28.10, -15.43],
    'leon' => [42.60, -5.57], 'león' => [42.60, -5.57],
    'lleida' => [41.62, 0.62], 'lerida' => [41.62, 0.62], 'lérida' => [41.62, 0.62],
    'lugo' => [43.01, -7.56],
    'madrid' => [40.42, -3.70],
    'malaga' => [36.72, -4.42], 'málaga' => [36.72, -4.42],
    'melilla' => [35.29, -2.94],
    'murcia' => [37.99, -1.13],
    'navarra' => [42.82, -1.65], 'pamplona' => [42.82, -1.65], 'nafarroa' => [42.82, -1.65],
    'ourense' => [42.34, -7.86], 'orense' => [42.34, -7.86],
    'palencia' => [42.01, -4.53],
    'pontevedra' => [42.43, -8.64],
    'salamanca' => [40.97, -5.66],
    'santa cruz de tenerife' => [28.46, -16.25], 'tenerife' => [28.46, -16.25],
    'segovia' => [40.95, -4.12],
    'sevilla' => [37.39, -5.98], 'seville' => [37.39, -5.98],
    'soria' => [41.76, -2.46],
    'tarragona' => [41.12, 1.24],
    'teruel' => [40.34, -1.11],
    'toledo' => [39.86, -4.02],
    'valencia' => [39.47, -0.38], 'valència' => [39.47, -0.38],
    'valladolid' => [41.65, -4.72],
    'vizcaya' => [43.26, -2.93], 'bizkaia' => [43.26, -2.93], 'bilbao' => [43.26, -2.93],
    'zamora' => [41.50, -5.74],
    'zaragoza' => [41.65, -0.88],
];

function gpc_match_province(string $hint, array $centroids): ?array {
    $h = mb_strtolower(trim($hint));
    if ($h === '') return null;
    if (isset($centroids[$h])) return $centroids[$h];
    // Búsqueda parcial: el texto puede ser una dirección con la provincia incluida
    foreach ($centroids as $key => $latlng) {
        if (mb_strpos($h, $key) !== false) return $latlng;
    }
    return null;
}

try {
    $where = [];
    $params = [];
    gpc_apply_sector_filter($pdo, $where, $params, 'p.');
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $st = $pdo->prepare("SELECT p.id, p.name, p.latitude AS lat, p.longitude AS lng,
                                p.address, p.province,
                                s.name AS sector, s.color AS color
                         FROM mod_gpc_prospects p
                         LEFT JOIN mod_gpc_sectors s ON s.id = p.sector_id
                         $whereSql");
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // Centro aproximado de la península para los que no tienen ni lat/lng ni provincia.
    $fallback = [40.4168, -3.7038];

    $points = [];
    foreach ($rows as $r) {
        $lat = $r['lat']; $lng = $r['lng']; $approx = false;
        if ($lat === null || $lng === null) {
            $hint = trim((string)($r['province'] ?? '')) ?: trim((string)($r['address'] ?? ''));
            $match = $hint !== '' ? gpc_match_province($hint, $PROV_CENTROIDS) : null;
            $base = $match ?: $fallback;
            // Jitter determinista por id para que no se solapen los del mismo origen.
            $seed = (int)$r['id'];
            $jLat = ((($seed * 9301 + 49297) % 233280) / 233280.0 - 0.5) * 0.6; // ±0.3°
            $jLng = ((($seed * 49297 + 9301) % 233280) / 233280.0 - 0.5) * 0.6;
            $lat = $base[0] + $jLat;
            $lng = $base[1] + $jLng;
            $approx = true;
        }
        $points[] = [
            'id'     => (int)$r['id'],
            'name'   => (string)$r['name'],
            'lat'    => (float)$lat,
            'lng'    => (float)$lng,
            'sector' => (string)($r['sector'] ?? ''),
            'color'  => (string)($r['color'] ?? ''),
            'approx' => $approx,
        ];
    }

    echo json_encode(['ok' => true, 'points' => $points], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage(), 'points' => []]);
}
exit;
