<?php
/**
 * Reformas: alta/edición de una visita (técnico, fecha, horas, resultado, notas).
 * En altas puede generar a la vez las partidas de mano de obra (REF-HORA) y
 * desplazamiento (REF-DESP) con precio del baremo y coste/hora del técnico.
 * Ajusta el estado de la orden según el resultado y recalcula totales.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_reformas.gestionar'], ['POST']);
if (!$g['ok']) { return $g; }
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_reformas.php';

$ordenId = (int) ($_POST['orden_id'] ?? 0);
$o = tec_ref_orden($pdo, $ordenId);
if (!$o) { return ['ok' => false, 'error' => 'Orden de reformas no encontrada.']; }
if ((string) $o['estado'] === 'certificada') { return ['ok' => false, 'error' => 'La orden ya está certificada; no se pueden modificar sus visitas.']; }

$visitaId = (int) ($_POST['id'] ?? 0);
$tecnicoId = (int) ($_POST['tecnico_id'] ?? 0) ?: (int) $o['tecnico_id'];
$fecha = tec_date((string) ($_POST['fecha'] ?? ''));
$hIni = tec_time((string) ($_POST['hora_inicio'] ?? ''));
$hFin = tec_time((string) ($_POST['hora_fin'] ?? ''));
$horas = tec_num($_POST['horas'] ?? '');
$resultado = (string) ($_POST['resultado'] ?? '');
$notas = trim(mb_substr((string) ($_POST['notas'] ?? ''), 0, 2000));

if ($fecha === '') { return ['ok' => false, 'error' => 'La fecha de la visita es obligatoria.']; }
if ($tecnicoId <= 0 || !($tec = tec_tecnico($pdo, $tecnicoId))) { return ['ok' => false, 'error' => 'Indica el técnico que hizo la visita.']; }
if (!array_key_exists($resultado, tec_visita_resultados())) { return ['ok' => false, 'error' => 'Selecciona el resultado de la visita.']; }
if ($horas <= 0 && $hIni !== '' && $hFin !== '' && $hFin > $hIni) {
    [$a, $b] = [explode(':', $hIni), explode(':', $hFin)];
    $horas = round((((int) $b[0] * 60 + (int) $b[1]) - ((int) $a[0] * 60 + (int) $a[1])) / 60, 2);
}
if ($horas < 0 || $horas > 24) { return ['ok' => false, 'error' => 'Horas no válidas.']; }

$datos = [':o' => $ordenId, ':t' => $tecnicoId, ':f' => $fecha, ':hi' => $hIni ?: null, ':hf' => $hFin ?: null, ':h' => $horas, ':r' => $resultado, ':n' => $notas !== '' ? $notas : null];
if ($visitaId > 0) {
    $chk = $pdo->prepare('SELECT id FROM tec_orden_visitas WHERE id = :id AND orden_id = :o');
    $chk->execute([':id' => $visitaId, ':o' => $ordenId]);
    if (!$chk->fetchColumn()) { return ['ok' => false, 'error' => 'La visita no existe.']; }
    $pdo->prepare('UPDATE tec_orden_visitas SET orden_id = :o, tecnico_id = :t, fecha = :f, hora_inicio = :hi, hora_fin = :hf, horas = :h, resultado = :r, notas = :n WHERE id = :id')
        ->execute($datos + [':id' => $visitaId]);
} else {
    $pdo->prepare('INSERT INTO tec_orden_visitas (orden_id, tecnico_id, fecha, hora_inicio, hora_fin, horas, resultado, notas, created_by, created_at) VALUES (:o, :t, :f, :hi, :hf, :h, :r, :n, :by, :c)')
        ->execute($datos + [':by' => tec_user_id() ?: null, ':c' => tec_now()]);
    $visitaId = (int) $pdo->lastInsertId();
    // Partidas automáticas desde el baremo de reformas.
    $auto = [];
    if (!empty($_POST['partida_mo']) && $horas > 0) { $auto[] = ['mano_obra', 'REF-HORA', $horas, (int) $tec['coste_hora_cents']]; }
    if (!empty($_POST['partida_desp'])) { $auto[] = ['desplazamiento', 'REF-DESP', 1.0, 0]; }
    if (!empty($_POST['partida_urg'])) { $auto[] = ['otro', 'REF-URG', 1.0, 0]; }
    foreach ($auto as [$tipo, $cod, $cant, $coste]) {
        $act = tec_actividad_por_codigo($pdo, $cod, (int) $o['operadora_id']);
        if (!$act) { continue; }
        $pdo->prepare('INSERT INTO tec_orden_partidas (orden_id, tipo, actividad_id, descripcion, cantidad, precio_cents, coste_cents, facturable, created_by, created_at) VALUES (:o, :t, :a, :d, :q, :p, :c, 1, :by, :at)')
            ->execute([':o' => $ordenId, ':t' => $tipo, ':a' => (int) $act['id'], ':d' => mb_substr((string) $act['descripcion'] . ' · visita ' . tec_fecha_humana($fecha), 0, 255), ':q' => $cant, ':p' => (int) $act['precio_cents'], ':c' => $coste, ':by' => tec_user_id() ?: null, ':at' => tec_now()]);
    }
}
if (empty($o['tecnico_id'])) {
    $pdo->prepare('UPDATE tec_ordenes SET tecnico_id = :t WHERE id = :id')->execute([':t' => $tecnicoId, ':id' => $ordenId]);
}
$nuevo = tec_ref_estado_tras_visita($resultado, (string) $o['estado']);
if ($nuevo !== null && $nuevo !== (string) $o['estado']) {
    tec_ref_set_estado($pdo, $ordenId, $nuevo);
}
if ($resultado === 'pendiente_presupuesto' && in_array((string) $o['presupuesto_estado'], ['', 'no_requiere'], true)) {
    $pdo->prepare("UPDATE tec_ordenes SET presupuesto_estado = 'pendiente' WHERE id = :id")->execute([':id' => $ordenId]);
}
tec_orden_recalcular($pdo, $ordenId);
tec_log($pdo, 'orden', $ordenId, 'ref_visita', 'Visita ' . tec_fecha_humana($fecha) . ' · ' . tec_visita_resultados()[$resultado] . ' · ' . tec_fmt_num($horas) . ' h', $tecnicoId);
return ['ok' => true, 'message' => 'Visita guardada.', 'id' => $visitaId];
