<?php
/**
 * NEX Obras · gob_rrhh · "Comprobar solapes con vacaciones" (bajo demanda).
 * Compara fichajes (gob_fichajes) registrados durante fechas de ausencias
 * APROBADAS del MISMO trabajador y devuelve la lista de solapes encontrados
 * (trabajador, fecha, ausencia, fichaje). Es solo un informe: NO bloquea ni
 * borra nada automáticamente.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_ausencias.ver'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$trab = (int)($_POST['trab'] ?? $_GET['trab'] ?? 0);

$where = "a.estado = 'aprobada'"; $params = [];
if ($trab > 0) { $where .= ' AND a.trabajador_id = ?'; $params[] = $trab; }

try {
    $st = $pdo->prepare("SELECT a.id AS ausencia_id, a.trabajador_id, a.tipo, a.fecha_inicio, a.fecha_fin, t.nombre AS trab_nombre
                           FROM gob_ausencias a
                           LEFT JOIN gob_trabajadores t ON t.id = a.trabajador_id
                          WHERE $where ORDER BY date(a.fecha_inicio) DESC");
    $st->execute($params);
    $ausencias = $st->fetchAll();

    $stF = $pdo->prepare("SELECT id, fecha, horas, tipo FROM gob_fichajes
                            WHERE trabajador_id = ? AND date(fecha) >= date(?) AND date(fecha) <= date(?)
                            ORDER BY date(fecha) ASC");

    $solapes = [];
    foreach ($ausencias as $a) {
        $stF->execute([$a['trabajador_id'], $a['fecha_inicio'], $a['fecha_fin']]);
        foreach ($stF->fetchAll() as $f) {
            $solapes[] = [
                'trabajador_id'   => (int)$a['trabajador_id'],
                'trabajador'      => (string)($a['trab_nombre'] ?? ('#' . $a['trabajador_id'])),
                'ausencia_id'     => (int)$a['ausencia_id'],
                'ausencia_tipo'   => gobh_tipos_ausencia()[$a['tipo']]['label'] ?? $a['tipo'],
                'ausencia_desde'  => gob_date_es($a['fecha_inicio']),
                'ausencia_hasta'  => gob_date_es($a['fecha_fin']),
                'fichaje_id'      => (int)$f['id'],
                'fichaje_fecha'   => gob_date_es($f['fecha']),
                'fichaje_horas'   => (float)$f['horas'],
                'fichaje_tipo'    => gobh_tipos_fichaje()[$f['tipo']]['label'] ?? $f['tipo'],
            ];
        }
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al comprobar solapes: ' . $e->getMessage(), 'type' => 'error'];
}

$n = count($solapes);
return [
    'ok'      => true,
    'msg'     => $n > 0 ? ($n . ' solape(s) encontrado(s) entre fichajes y ausencias aprobadas.') : 'Sin solapes: ningún fichaje coincide con ausencias aprobadas.',
    'type'    => $n > 0 ? 'warning' : 'success',
    'solapes' => $solapes,
];
