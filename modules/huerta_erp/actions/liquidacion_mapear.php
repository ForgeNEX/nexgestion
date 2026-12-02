<?php
/**
 * Resuelve un código de servicio de la liquidación que no está en el baremo.
 *  modo=mapear: codigo, operadora_id?, actividad_id → guarda el mapeo (tec_mapeo_tipos) y asigna las líneas.
 *  modo=crear:  codigo, descripcion, grupo, columna_hoja?, puntos, precio, pago → crea la actividad en el baremo y asigna las líneas.
 */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_conciliacion.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Base de datos no disponible.'];
}
require_once dirname(__DIR__) . '/includes/tec_produccion.php';

$codigo = mb_substr(trim((string) ($_POST['codigo'] ?? '')), 0, 40);
$op = (int) ($_POST['operadora_id'] ?? 0) ?: null;
$modo = (string) ($_POST['modo'] ?? 'mapear');
if ($codigo === '') {
    return ['ok' => false, 'error' => 'Falta el código de servicio.'];
}
try {
    $pdo->beginTransaction();
    if ($modo === 'crear') {
        if (tec_actividad_por_codigo($pdo, $codigo, $op)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Ya existe una actividad con el código ' . $codigo . ': usa «Mapear».'];
        }
        $desc = mb_substr(trim((string) ($_POST['descripcion'] ?? '')), 0, 255);
        if ($desc === '') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Indica la descripción de la actividad.'];
        }
        $grupo = preg_replace('/[^a-z_]/', '', mb_strtolower((string) ($_POST['grupo'] ?? 'otros'))) ?: 'otros';
        $orden = (int) $pdo->query('SELECT COALESCE(MAX(orden),0) FROM tec_actividades WHERE linea = ' . $pdo->quote('fibra'))->fetchColumn() + 10;
        $pdo->prepare('INSERT INTO tec_actividades (operadora_id, linea, codigo, descripcion, grupo, columna_hoja, puntos, precio_cents, precio_festivo_cents, pago_tecnico_cents, unidad, activo, orden, created_at, updated_at)
            VALUES (NULL, :lin, :cod, :des, :gru, :col, :pts, :pre, :pref, :pago, :uni, 1, :ord, :c, :u)')->execute([
            ':lin' => 'fibra', ':cod' => $codigo, ':des' => $desc, ':gru' => mb_substr($grupo, 0, 40),
            ':col' => mb_substr(mb_strtoupper(trim((string) ($_POST['columna_hoja'] ?? ''))), 0, 40) ?: null,
            ':pts' => tec_num($_POST['puntos'] ?? '0'), ':pre' => tec_cents($_POST['precio'] ?? '0'), ':pref' => tec_cents($_POST['precio_festivo'] ?? '0'),
            ':pago' => tec_cents($_POST['pago'] ?? '0'), ':uni' => 'ud', ':ord' => $orden, ':c' => tec_now(), ':u' => tec_now(),
        ]);
        $actId = (int) $pdo->lastInsertId();
    } else {
        $actId = (int) ($_POST['actividad_id'] ?? 0);
        if ($actId <= 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Elige la actividad del baremo a la que corresponde el código.'];
        }
    }
    $n = tec_prod_liquidacion_mapear($pdo, $codigo, $op, $actId);
    $pdo->commit();
    tec_log($pdo, 'actividad', $actId, $modo === 'crear' ? 'crear_desde_liquidacion' : 'mapear_codigo', $codigo);
    return ['ok' => true, 'message' => ($modo === 'crear' ? 'Actividad ' . $codigo . ' creada en el baremo' : 'Código ' . $codigo . ' mapeado') . '; ' . $n . ' línea' . ($n === 1 ? '' : 's') . ' de liquidación asignada' . ($n === 1 ? '' : 's') . '.'];
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    return ['ok' => false, 'error' => $e->getMessage()];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[huerta_erp] liquidacion_mapear: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo mapear el código.'];
}
