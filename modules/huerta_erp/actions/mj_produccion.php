<?php
/** Mi jornada · registrar producción con solo ID de orden + tipo. */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_mi_jornada.ver'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_mi_jornada.php';

return tec_mj_try(static function () use ($pdo): array {
    $tec = tec_mj_tecnico($pdo);
    $tecId = (int) $tec['id'];
    $codigo = tec_mj_codigo((string) ($_POST['codigo_orden'] ?? ''));
    $act = (int) ($_POST['actividad_id'] ?? 0);
    if ($codigo === '') {
        return ['ok' => false, 'error' => 'Escribe o pega el ID de la orden.'];
    }
    if (!preg_match('/^[A-Z0-9][A-Z0-9_\-\.\/]{2,79}$/u', $codigo)) {
        return ['ok' => false, 'error' => 'El ID de la orden solo admite letras, números, guiones, puntos y barras.'];
    }
    if ($act <= 0) {
        return ['ok' => false, 'error' => 'Elige el tipo de trabajo.'];
    }
    [$hoja, $resto] = tec_mj_actividades($pdo, $tec);
    if (!isset($hoja[$act]) && !isset($resto[$act])) {
        return ['ok' => false, 'error' => 'Ese tipo de trabajo no está disponible.'];
    }
    $fecha = tec_today();
    if (($_POST['dia'] ?? '') === 'ayer') {
        $fecha = (new DateTimeImmutable($fecha, tec_tz()))->modify('-1 day')->format('Y-m-d');
    }
    $cant = tec_num($_POST['cantidad'] ?? '1');
    if ($cant <= 0 || $cant > 999) {
        $cant = 1.0;
    }
    $festivo = array_key_exists('festivo', $_POST) ? (int) ($_POST['festivo'] === '1' || $_POST['festivo'] === 'on') : (tec_es_festivo($fecha) ? 1 : 0);
    $dup = $pdo->prepare("SELECT fecha FROM tec_produccion WHERE tecnico_id = :t AND codigo_orden = :c AND actividad_id = :a AND estado <> 'rechazado' LIMIT 1");
    $dup->execute([':t' => $tecId, ':c' => $codigo, ':a' => $act]);
    $ya = $dup->fetchColumn();
    if ($ya) {
        $tipo = $hoja[$act]['columna_hoja'] ?? ($resto[$act]['codigo'] ?? '');
        return ['ok' => false, 'error' => 'Ya tienes ' . $codigo . ' · ' . $tipo . ' registrado el ' . tec_fecha_humana((string) $ya) . '.'];
    }
    $ord = $pdo->prepare('SELECT id, operadora_id FROM tec_ordenes WHERE codigo_externo = :c AND tecnico_id = :t ORDER BY id DESC LIMIT 1');
    $ord->execute([':c' => $codigo, ':t' => $tecId]);
    $o = $ord->fetch(PDO::FETCH_ASSOC) ?: null;
    $id = tec_produccion_insertar($pdo, [
        'tecnico_id' => $tecId, 'fecha' => $fecha, 'actividad_id' => $act, 'codigo_orden' => $codigo,
        'orden_id' => $o ? (int) $o['id'] : null, 'operadora_id' => $o ? (int) $o['operadora_id'] : null,
        'cantidad' => $cant, 'festivo' => $festivo, 'origen' => 'app', 'estado' => 'pendiente',
    ]);
    tec_log($pdo, 'produccion', $id, 'app_alta', $codigo, $tecId);
    $datos = tec_mj_datos($pdo, $tec);
    $datos['message'] = 'Guardado: ' . $codigo . ' · ' . ($hoja[$act]['columna_hoja'] ?? $resto[$act]['codigo']) . '.';
    $datos['id'] = $id;
    return $datos;
});
