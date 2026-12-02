<?php
/** NEX Obras · gob_rrhh · Alta/edición de fichaje (gob_fichajes). Al guardar imputa mano de
 *  obra al libro de costes de la obra: horas × coste/hora del trabajador — con
 *  prioridad del override individual (gob_coste_hora_trabajador) sobre el
 *  coste_hora de plantilla (gob_coste_add, idempotente por origen 'fichaje'+id).
 *  También calcula horas extra/nocturnas (campos derivados) y, si el fichaje
 *  viene "desde app" con geolocalización, valida la distancia a la obra. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_fichajes.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$id        = (int)($_POST['id'] ?? 0);
$trab      = (int)($_POST['trabajador_id'] ?? 0);
$obra      = (int)($_POST['obra_id'] ?? 0);
$partida   = (int)($_POST['partida_id'] ?? 0) ?: null;
$fecha     = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');
$horas     = gob_dec($_POST['horas'] ?? null) ?? 0.0;
$tipo      = (string)($_POST['tipo'] ?? 'normal');
$horaIni   = trim((string)($_POST['hora_inicio'] ?? '')) ?: null;
$horaFin   = trim((string)($_POST['hora_fin'] ?? '')) ?: null;
$desdeApp  = !empty($_POST['desde_app']) ? 1 : 0;
$lat       = isset($_POST['lat']) && $_POST['lat'] !== '' ? gob_dec($_POST['lat']) : null;
$lng       = isset($_POST['lng']) && $_POST['lng'] !== '' ? gob_dec($_POST['lng']) : null;

$errors = [];
if ($trab <= 0) $errors['trabajador_id'] = 'Selecciona un trabajador.';
if ($horas <= 0) $errors['horas'] = 'Las horas deben ser mayores que 0.';
if (!isset(gobh_tipos_fichaje()[$tipo])) $tipo = 'normal';
// Validación por geolocalización: un fichaje marcado "desde app móvil" debe
// traer coordenadas (si el cliente las capturó); sin ellas no podemos validar
// nada y lo dejamos constar como aviso, no como bloqueo duro (el móvil puede
// estar sin GPS/permiso en ese instante y el fichaje sigue siendo legítimo).
if ($desdeApp && ($lat === null || $lng === null)) {
    $errors['lat'] = 'Fichaje marcado desde app móvil sin coordenadas de geolocalización.';
}
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    // Coste/hora individual del trabajador para imputar mano de obra (override > plantilla)
    $stT = $pdo->prepare("SELECT nombre, coste_hora FROM gob_trabajadores WHERE id = ?");
    $stT->execute([$trab]);
    $t = $stT->fetch();
    if (!$t) return ['ok' => false, 'msg' => 'Trabajador no encontrado.', 'type' => 'error'];
    $costeHora = gobh_coste_hora_trabajador($pdo, $trab, (float)$t['coste_hora']);

    // Validación de radio respecto a la obra (solo si hay obra, coordenadas del
    // fichaje y gob_obras.geolocalizacion es parseable como "lat,lng" — el
    // campo es texto libre en el resto de casos, ver gobh_parse_geo_obra()).
    $avisoGeo = null;
    $distObra = null; // se PERSISTE (dist_obra_m): el listado muestra dentro/fuera de radio
    if ($obra > 0 && $lat !== null && $lng !== null && gob_module_active('gob_obras')
        && gob_table_exists($pdo, 'gob_obras') && gob_column_exists($pdo, 'gob_obras', 'geolocalizacion')) {
        $stO = $pdo->prepare("SELECT geolocalizacion FROM gob_obras WHERE id = ?");
        $stO->execute([$obra]);
        $geoObra = gobh_parse_geo_obra((string)($stO->fetchColumn() ?: ''));
        if ($geoObra !== null) {
            $distObra = round(gobh_distancia_metros((float)$lat, (float)$lng, $geoObra[0], $geoObra[1]), 2);
            // Sin dato de referencia de radio "razonable" por obra en el sistema:
            // usamos un umbral general configurable (gob_setting) en vez de
            // inventar un número fijo sin justificación.
            $radioM = gobh_radio_fichaje_m();
            if ($distObra > $radioM) {
                $avisoGeo = 'El fichaje se registró a ' . number_format($distObra, 0, ',', '.') . ' m de la obra (umbral ' . number_format($radioM, 0, ',', '.') . ' m).';
            }
        }
        // Si geolocalizacion no es parseable, no podemos comprobar nada: limitación
        // documentada (el campo admite texto libre, no solo coordenadas).
    }

    // Desglose horas extra/nocturnas: extra sobre el TOTAL de horas del
    // trabajador ese día (todos sus fichajes, incluido este tras guardarlo).
    $stDia = $pdo->prepare("SELECT COALESCE(SUM(horas),0) FROM gob_fichajes WHERE trabajador_id = ? AND fecha = ? AND id <> ?");
    $stDia->execute([$trab, $fecha, $id ?: 0]);
    $horasOtrasDelDia = (float)$stDia->fetchColumn();
    $horasDiaTotal = $horasOtrasDelDia + $horas;
    $desglose = gobh_calcular_desglose_horas($horasDiaTotal, $horas, $horaIni, $horaFin);

    if ($id > 0) {
        $pdo->prepare("UPDATE gob_fichajes SET trabajador_id=?, obra_id=?, partida_id=?, fecha=?, horas=?, tipo=?,
                            hora_inicio=?, hora_fin=?, lat=?, lng=?, desde_app=?, horas_extra=?, horas_nocturnas=?, dist_obra_m=? WHERE id=?")
            ->execute([$trab, $obra ?: null, $partida, $fecha, $horas, $tipo, $horaIni, $horaFin, $lat, $lng, $desdeApp, $desglose['extra'], $desglose['nocturnas'], $distObra, $id]);
        gob_audit('rrhh', 'gob_fichajes', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO gob_fichajes (trabajador_id, obra_id, partida_id, fecha, horas, tipo, origen, hora_inicio, hora_fin, lat, lng, desde_app, horas_extra, horas_nocturnas, dist_obra_m)
                        VALUES (?,?,?,?,?,?, 'manual', ?,?,?,?,?,?,?,?)")
            ->execute([$trab, $obra ?: null, $partida, $fecha, $horas, $tipo, $horaIni, $horaFin, $lat, $lng, $desdeApp, $desglose['extra'], $desglose['nocturnas'], $distObra]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('rrhh', 'gob_fichajes', $id, 'crear');
    }

    // Imputación de mano de obra al libro de costes (gob_costes es de gob_obras;
    // gob_coste_add de base devuelve false SIN error si el módulo Obras falta).
    $imputado = false;
    if ($obra > 0) {
        $concepto = 'Mano de obra · ' . (string)$t['nombre'] . ' · ' . number_format($horas, 2, ',', '.') . ' h';
        $imputado = gob_coste_add($pdo, $obra, 'mano_obra', 'fichaje', $id, $concepto, $horas * $costeHora, $fecha, $partida);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

if ($avisoGeo) {
    return ['ok' => true, 'id' => $id, 'type' => 'warning', 'msg' => 'Fichaje guardado. ' . $avisoGeo . ' Queda marcado como «fuera de radio» en el listado.'];
}
if ($imputado) {
    return ['ok' => true, 'msg' => 'Fichaje guardado e imputado a la obra.', 'type' => 'success', 'id' => $id];
}
return ['ok' => true, 'id' => $id, 'type' => 'warning',
        'msg' => 'Fichaje guardado. ' . ($obra > 0
            ? '(coste no imputado: módulo Obras no instalado)'
            : '(sin obra asignada: coste no imputado)')];
