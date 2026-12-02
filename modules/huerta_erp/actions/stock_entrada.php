<?php
/**
 * Entrada de stock en un almacén. POST.
 *  - Fungible: articulo_id + cantidad (+ almacen_id, notas).
 *  - Serializado: articulo_id + series (una por línea, "SERIE" o "SERIE;MAC") y/o fichero CSV/XLSX
 *    (columnas nº serie [, MAC] [, código de artículo]) en el campo `fichero`.
 */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_almacen.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_almacen.php';

$artId = (int) ($_POST['articulo_id'] ?? 0);
$art = tec_articulo($pdo, $artId);
$almId = (int) ($_POST['almacen_id'] ?? 0) ?: tec_almacen_principal_id($pdo);
$notas = mb_substr(trim((string) ($_POST['notas'] ?? '')), 0, 200);
$hayFichero = isset($_FILES['fichero']) && (int) ($_FILES['fichero']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;
if (!$art && !$hayFichero) {
    return ['ok' => false, 'error' => 'Elige el artículo.'];
}
if (!tec_almacen($pdo, $almId)) {
    return ['ok' => false, 'error' => 'Almacén no válido.'];
}
try {
    if ($art && (int) $art['serializado'] !== 1) {
        $cant = tec_num($_POST['cantidad'] ?? 0);
        if ($cant <= 0) {
            return ['ok' => false, 'error' => 'Indica una cantidad mayor que cero.'];
        }
        tec_stock_mover($pdo, $artId, $cant, null, $almId, 'entrada', ['notas' => $notas ?: 'Entrada de stock']);
        return ['ok' => true, 'message' => 'Entrada registrada: ' . tec_fmt_num($cant) . ' ' . $art['unidad'] . ' de ' . $art['nombre'] . '.'];
    }
    // Serializados: agrupa líneas por artículo (el fichero puede traer su propio código de artículo).
    $porArticulo = [];
    foreach (preg_split('/\r\n|\r|\n/', (string) ($_POST['series'] ?? '')) ?: [] as $l) {
        if (trim($l) !== '' && $art) {
            $porArticulo[$artId][] = $l;
        }
    }
    if ($hayFichero) {
        $filas = tec_tabla_leer((string) $_FILES['fichero']['tmp_name'], (string) ($_FILES['fichero']['name'] ?? ''));
        $idx = ['serie' => 0, 'mac' => null, 'art' => null];
        $datos = $filas;
        foreach (array_slice($filas, 0, 10, true) as $i => $f) {
            $ix = tec_tabla_indices($f, ['serie' => ['numero de serie', 'n serie', 'num serie', 'serie', 'sn', 'serial', 'serial number', 'numero serie'],
                'mac' => ['mac', 'direccion mac'], 'art' => ['codigo articulo', 'articulo', 'codigo', 'referencia', 'modelo']]);
            if ($ix['serie'] !== null) {
                $idx = $ix;
                $datos = array_slice($filas, $i + 1);
                break;
            }
        }
        $codigos = [];
        foreach (tec_articulos($pdo, '', false) as $a) {
            $codigos[mb_strtoupper((string) $a['codigo'])] = $a;
        }
        foreach ($datos as $f) {
            $serie = tec_celda($f, $idx['serie']);
            if ($serie === '') {
                continue;
            }
            $aid = $artId;
            $cod = mb_strtoupper(tec_celda($f, $idx['art']));
            if ($cod !== '' && isset($codigos[$cod])) {
                $aid = (int) $codigos[$cod]['id'];
            }
            if ($aid <= 0) {
                return ['ok' => false, 'error' => 'La fila «' . $serie . '» no indica artículo y no has elegido uno.'];
            }
            $mac = tec_celda($f, $idx['mac']);
            $porArticulo[$aid][] = $serie . ($mac !== '' ? ';' . $mac : '');
        }
    }
    if ($porArticulo === []) {
        return ['ok' => false, 'error' => 'Pega al menos un nº de serie (uno por línea) o sube un fichero.'];
    }
    $res = tec_alm_tx($pdo, static function () use ($pdo, $porArticulo, $almId, $notas) {
        $tot = ['creados' => 0, 'duplicados' => [], 'errores' => []];
        foreach ($porArticulo as $aid => $lineas) {
            $r = tec_equipos_alta_lote($pdo, (int) $aid, $lineas, $almId, $notas ?: 'Entrada de equipos');
            $tot['creados'] += $r['creados'];
            $tot['duplicados'] = array_merge($tot['duplicados'], $r['duplicados']);
            $tot['errores'] = array_merge($tot['errores'], $r['errores']);
        }
        return $tot;
    });
} catch (InvalidArgumentException | RuntimeException $e) {
    return ['ok' => false, 'error' => $e->getMessage()];
}
$msg = $res['creados'] . ' ' . ($res['creados'] === 1 ? 'equipo dado de alta' : 'equipos dados de alta');
if ($res['duplicados'] !== []) {
    $msg .= '; ' . count($res['duplicados']) . (count($res['duplicados']) === 1 ? ' ya existía (' : ' ya existían (') . implode(', ', array_slice($res['duplicados'], 0, 5)) . (count($res['duplicados']) > 5 ? '…' : '') . ')';
}
if ($res['errores'] !== []) {
    $msg .= '; errores: ' . implode(' | ', array_slice($res['errores'], 0, 3));
}
return ['ok' => $res['creados'] > 0, 'message' => $msg . '.', 'error' => $res['creados'] > 0 ? null : 'Ningún equipo nuevo: ' . $msg . '.', 'creados' => $res['creados'], 'duplicados' => $res['duplicados']];
