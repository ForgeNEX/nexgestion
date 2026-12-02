<?php
/**
 * Ubica en el mapa órdenes sin coordenadas: ids[] concretos o pendientes=1 (las del rango
 * desde/hasta sin lat/lng). Consulta caché y, si el ajuste "geocodificar" está activo,
 * Nominatim (1 petición/segundo, máx. 15 por pulsación). Sin resultado preciso la orden
 * queda "aproximada" en el centro de su zona (no se guarda una posición inventada).
 * POST: ids[]|id | pendientes=1 [desde, hasta], forzar=1 (re-geocodifica aunque ya tenga coordenadas)
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_ordenes.gestionar', 'tec_reformas.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_fibra.php';
require_once dirname(__DIR__) . '/includes/tec_geo.php';

try {
    $red = tec_ajuste($pdo, 'geocodificar', '0') === '1';
    $max = $red ? 15 : 500;
    $ids = tec_fib_ids($_POST);
    $forzar = !empty($_POST['forzar']);
    if ($ids === [] && !empty($_POST['pendientes'])) {
        $linea = (string) ($_GET['view'] ?? '') === 'tec_reformas' ? 'reformas' : 'fibra';
        $desde = tec_date((string) ($_POST['desde'] ?? '')) ?: tec_today();
        $hasta = tec_date((string) ($_POST['hasta'] ?? '')) ?: $desde;
        $st = $pdo->prepare("SELECT id FROM tec_ordenes WHERE lat IS NULL AND linea = :l AND fecha >= :d AND fecha <= :h AND direccion IS NOT NULL AND direccion <> '' ORDER BY fecha, id LIMIT " . ($max + 1));
        $st->execute([':l' => $linea, ':d' => $desde, ':h' => $hasta]);
        $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }
    if ($ids === []) {
        return ['ok' => false, 'error' => 'No hay órdenes que ubicar (todas tienen coordenadas o no tienen dirección).'];
    }
    $quedan = count($ids) > $max;
    $ids = array_slice($ids, 0, $max);
    $n = ['precisa' => 0, 'aprox' => 0, 'nada' => 0, 'ya' => 0];
    foreach (tec_fib_ordenes_por_ids($pdo, $ids) as $o) {
        if (!$forzar && $o['lat'] !== null) {
            $n['ya']++;
            continue;
        }
        if ($forzar && $o['lat'] !== null) {
            $pdo->prepare('UPDATE tec_ordenes SET lat = NULL, lng = NULL WHERE id = :id')->execute([':id' => (int) $o['id']]);
        }
        $r = tec_orden_geocodificar($pdo, (int) $o['id'], $red);
        $n[$r === null ? 'nada' : ($r['aprox'] ? 'aprox' : 'precisa')]++;
    }
    $msg = $n['precisa'] . ' ubicadas' . ($n['aprox'] ? ' · ' . $n['aprox'] . ' aproximadas al centro de su zona' : '') . ($n['nada'] ? ' · ' . $n['nada'] . ' sin ubicar' : '') . ($n['ya'] ? ' · ' . $n['ya'] . ' ya tenían coordenadas' : '') . '.';
    if (!$red && ($n['aprox'] + $n['nada']) > 0) {
        $msg .= ' Activa «Geocodificar direcciones» en Ajustes para buscarlas en OpenStreetMap.';
    }
    if ($quedan) {
        $msg .= ' Quedan más: vuelve a pulsar para continuar (máx. ' . $max . ' por vez).';
    }
    return ['ok' => true, 'message' => $msg, 'resumen' => $n];
} catch (Throwable $e) {
    error_log('[huerta_erp] orden_geocodificar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo geocodificar: ' . $e->getMessage()];
}
