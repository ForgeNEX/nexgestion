<?php
/** Alta/edición de vehículo. Al crear: almacén tipo furgoneta y, opcionalmente, asignación a un técnico desde hoy. */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_vehiculos.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/tec_vehiculos.php';

try {
    $id = (int) ($_POST['id'] ?? 0);
    $mat = strtoupper(preg_replace('/\s+/', ' ', trim((string) ($_POST['matricula'] ?? ''))) ?? '');
    if ($mat === '' || strlen($mat) < 4 || strlen($mat) > 20) {
        return ['ok' => false, 'error' => 'Indica una matrícula válida.'];
    }
    $dup = $pdo->prepare('SELECT id FROM tec_vehiculos WHERE matricula = :m AND id <> :id');
    $dup->execute([':m' => $mat, ':id' => $id]);
    if ($dup->fetchColumn()) {
        return ['ok' => false, 'error' => 'Ya existe un vehículo con la matrícula ' . $mat . '.'];
    }
    $estado = (string) ($_POST['estado'] ?? 'activo');
    if (!array_key_exists($estado, tec_veh_estados())) {
        $estado = 'activo';
    }
    $comb = (string) ($_POST['combustible'] ?? 'diesel');
    if (!array_key_exists($comb, tec_combustibles())) {
        $comb = 'diesel';
    }
    $txt = static fn(string $k, int $n) => ($v = trim((string) ($_POST[$k] ?? ''))) === '' ? null : mb_substr($v, 0, $n);
    $anio = (int) ($_POST['anio'] ?? 0);
    $datos = [
        'matricula' => $mat, 'nombre' => $txt('nombre', 80), 'marca' => $txt('marca', 80), 'modelo' => $txt('modelo', 80),
        'anio' => $anio >= 1980 && $anio <= 2100 ? $anio : null, 'combustible' => $comb,
        'km_actual' => max(0, tec_veh_km($_POST['km_actual'] ?? 0)),
        'itv_fecha' => tec_date((string) ($_POST['itv_fecha'] ?? '')) ?: null,
        'seguro_fecha' => tec_date((string) ($_POST['seguro_fecha'] ?? '')) ?: null,
        'revision_fecha' => tec_date((string) ($_POST['revision_fecha'] ?? '')) ?: null,
        'revision_km' => ($rk = tec_veh_km($_POST['revision_km'] ?? 0)) > 0 ? $rk : null,
        'renting_mensual_cents' => max(0, tec_cents($_POST['renting_mensual'] ?? '0')),
        'estado' => $estado, 'notas' => $txt('notas', 2000), 'updated_at' => tec_now(),
    ];
    $pdo->beginTransaction();
    if ($id > 0) {
        if (!tec_veh_get($pdo, $id)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'El vehículo no existe.'];
        }
        $sets = [];
        $p = [':id' => $id];
        $i = 0;
        foreach ($datos as $c => $v) {
            $sets[] = "$c = :v$i";
            $p[":v$i"] = $v;
            $i++;
        }
        $pdo->prepare('UPDATE tec_vehiculos SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($p);
        tec_veh_almacen_asegurar($pdo, $id);
        $msg = 'Vehículo ' . $mat . ' actualizado.';
    } else {
        $datos['created_at'] = tec_now();
        $cols = array_keys($datos);
        $ph = [];
        $p = [];
        foreach ($cols as $i => $c) {
            $ph[] = ":c$i";
            $p[":c$i"] = $datos[$c];
        }
        $pdo->prepare('INSERT INTO tec_vehiculos (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $ph) . ')')->execute($p);
        $id = (int) $pdo->lastInsertId();
        tec_veh_almacen_asegurar($pdo, $id);
        $msg = 'Vehículo ' . $mat . ' dado de alta con su almacén de furgoneta.';
        $tec = (int) ($_POST['tecnico_inicial'] ?? 0);
        if ($tec > 0 && tec_tecnico($pdo, $tec)) {
            $ini = tec_now();
            $fin = (new DateTimeImmutable('now', tec_tz()))->modify('last day of december next year')->format('Y-m-d') . ' 23:59:59';
            $pdo->prepare("INSERT INTO tec_vehiculo_asignaciones (vehiculo_id, tecnico_id, start_at, end_at, km_salida, motivo, estado, created_by, created_at) VALUES (:v, :t, :i, :f, :km, :m, 'activa', :by, :c)")
                ->execute([':v' => $id, ':t' => $tec, ':i' => $ini, ':f' => $fin, ':km' => $datos['km_actual'], ':m' => 'Asignación habitual', ':by' => tec_user_id() ?: null, ':c' => tec_now()]);
            tec_veh_sincronizar_hoy($pdo, $id, [$tec]);
            $msg .= ' Asignado a ' . tec_tecnico_nombre((array) tec_tecnico($pdo, $tec)) . '.';
        }
    }
    $pdo->commit();
    tec_log($pdo, 'vehiculo', $id, $id > 0 ? 'guardar' : 'alta', $mat);
    return ['ok' => true, 'message' => $msg, 'id' => $id];
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[huerta_erp] vehiculo_guardar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el vehículo: ' . $e->getMessage()];
}
