<?php
/**
 * Carga de la furgoneta de un técnico desde el almacén principal, o devolución al almacén. POST.
 *  direccion = cargar|devolver, tecnico_id (o almacen_id de la furgoneta), almacen_id_base (principal por defecto),
 *  series (nº de serie o MAC, uno por línea) y/o equipos[] (ids), fungible_articulo[] + fungible_cantidad[],
 *  averiados=1 (devolver: marca los equipos devueltos como averiados), notas.
 * Todo o nada: si una línea falla no se mueve nada.
 */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_almacen.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_almacen.php';

$dir = (string) ($_POST['direccion'] ?? 'cargar') === 'devolver' ? 'devolver' : 'cargar';
$tecId = (int) ($_POST['tecnico_id'] ?? 0);
$furgo = $tecId > 0 ? tec_almacen_de_tecnico($pdo, $tecId) : tec_almacen($pdo, (int) ($_POST['almacen_id'] ?? 0));
if (!$furgo || (string) $furgo['tipo'] !== 'furgoneta') {
    return ['ok' => false, 'error' => 'Elige el técnico (su furgoneta).'];
}
$tecId = $tecId ?: (int) $furgo['tecnico_id'];
$base = (int) ($_POST['almacen_id_base'] ?? 0) ?: tec_almacen_principal_id($pdo);
$notas = mb_substr(trim((string) ($_POST['notas'] ?? '')), 0, 200);
$averiados = !empty($_POST['averiados']);

$refs = [];
foreach (preg_split('/[\r\n,;]+/', (string) ($_POST['series'] ?? '')) ?: [] as $l) {
    if (trim($l) !== '') {
        $refs[] = trim($l);
    }
}
foreach ((array) ($_POST['equipos'] ?? []) as $eid) {
    if ((int) $eid > 0) {
        $refs[] = (int) $eid;
    }
}
$fung = [];
$arts = (array) ($_POST['fungible_articulo'] ?? []);
$cants = (array) ($_POST['fungible_cantidad'] ?? []);
foreach ($arts as $i => $aid) {
    $c = tec_num($cants[$i] ?? 0);
    if ((int) $aid > 0 && $c > 0) {
        $fung[(int) $aid] = ($fung[(int) $aid] ?? 0) + $c;
    }
}
if ($refs === [] && $fung === []) {
    return ['ok' => false, 'error' => 'Añade al menos un equipo o una cantidad de material.'];
}
try {
    $n = tec_alm_tx($pdo, static function () use ($pdo, $refs, $fung, $dir, $furgo, $tecId, $base, $notas, $averiados) {
        $n = ['equipos' => 0, 'material' => 0];
        $vistos = [];
        foreach ($refs as $r) {
            $e = is_int($r) ? tec_equipo($pdo, $r) : tec_equipo_por_serie($pdo, $r);
            if (!$e) {
                throw new InvalidArgumentException('No existe ningún equipo con nº de serie/MAC «' . $r . '».');
            }
            if (isset($vistos[(int) $e['id']])) {
                continue;
            }
            $vistos[(int) $e['id']] = true;
            if ($dir === 'cargar') {
                tec_equipo_mover($pdo, (int) $e['id'], 'carga_furgoneta', ['tecnico_id' => $tecId, 'almacen_id' => (int) $furgo['id']], ['notas' => $notas]);
            } else {
                if ((int) $e['almacen_id'] !== (int) $furgo['id']) {
                    throw new RuntimeException('El equipo ' . $e['numero_serie'] . ' no está en esa furgoneta.');
                }
                tec_equipo_mover($pdo, (int) $e['id'], 'devolucion_almacen', ['almacen_id' => $base, 'averiado' => $averiados], ['notas' => $notas]);
            }
            $n['equipos']++;
        }
        foreach ($fung as $aid => $c) {
            if ($dir === 'cargar') {
                tec_stock_mover($pdo, $aid, $c, $base, (int) $furgo['id'], 'carga_furgoneta', ['notas' => $notas]);
            } else {
                tec_stock_mover($pdo, $aid, $c, (int) $furgo['id'], $base, 'devolucion_almacen', ['notas' => $notas]);
            }
            $n['material']++;
        }
        return $n;
    });
} catch (InvalidArgumentException | RuntimeException $e) {
    return ['ok' => false, 'error' => $e->getMessage()];
}
$txt = [];
if ($n['equipos']) {
    $txt[] = $n['equipos'] . ' ' . ($n['equipos'] === 1 ? 'equipo' : 'equipos');
}
if ($n['material']) {
    $txt[] = $n['material'] . ' ' . ($n['material'] === 1 ? 'línea de material' : 'líneas de material');
}
return ['ok' => true, 'message' => ($dir === 'cargar' ? 'Cargado en ' : 'Devuelto desde ') . $furgo['nombre'] . ': ' . implode(' y ', $txt) . '.'];
