<?php
/**
 * Importa el Excel mensual de liquidación de la operadora (Periodo, Operadora, Tipo Mov, Contrata, Centro, ID Servicio,
 * Descripción Servicio, Cantidad, Extra Fest. Altas, Cant. Total). Campos: file, operadora_id?, reemplazar (1 por defecto).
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

$f = $_FILES['file'] ?? null;
if (!is_array($f) || (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_file((string) ($f['tmp_name'] ?? ''))) {
    return ['ok' => false, 'error' => 'Adjunta el Excel de liquidación (.xlsx o .csv).'];
}
$ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['csv', 'xlsx', 'txt'], true) || (int) $f['size'] > 10485760) {
    return ['ok' => false, 'error' => 'Formato no admitido: sube un .xlsx o .csv (máx. 10 MB).'];
}
try {
    $filas = tec_tabla_leer((string) $f['tmp_name'], (string) $f['name']);
    $r = tec_prod_liquidacion_importar($pdo, $filas, [
        'operadora_id' => (int) ($_POST['operadora_id'] ?? 0), 'fichero' => (string) $f['name'],
        'reemplazar' => (string) ($_POST['reemplazar'] ?? '1') === '1', 'periodo' => (string) ($_POST['periodo'] ?? ''),
    ]);
    tec_log($pdo, 'importacion', $r['importacion_id'], 'liquidacion', tec_json($r));
    $msg = sprintf('Liquidación %s importada: %d líneas (%s uds.), %d con actividad del baremo', $r['periodo'], $r['lineas'], tec_fmt_num($r['cantidad_total']), $r['con_actividad']);
    if ($r['sin_actividad'] !== []) {
        $msg .= '; códigos sin mapear: ' . implode(', ', array_keys($r['sin_actividad']));
    }
    if ($r['reemplazadas'] > 0) {
        $msg .= ' (sustituye a la importación anterior del mismo periodo)';
    }
    return ['ok' => true, 'message' => $msg . '.', 'resumen' => $r];
} catch (PDOException $e) {
    error_log('[huerta_erp] liquidacion_importar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error de base de datos al importar la liquidación.'];
} catch (InvalidArgumentException | RuntimeException $e) {
    return ['ok' => false, 'error' => $e->getMessage()];
} catch (Throwable $e) {
    error_log('[huerta_erp] liquidacion_importar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo importar la liquidación.'];
}
