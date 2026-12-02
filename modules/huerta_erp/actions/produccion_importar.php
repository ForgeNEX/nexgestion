<?php
/** Importa la hoja física "PRODUCCION ORANGE" transcrita (CSV/XLSX, cabecera TECNICO: en la fila 1). Campos: file, tecnico_id?, operadora_id?. */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_produccion.registrar'], ['POST']);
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
    return ['ok' => false, 'error' => 'Adjunta la hoja en CSV o XLSX.'];
}
$ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['csv', 'xlsx', 'txt'], true) || (int) $f['size'] > 10485760) {
    return ['ok' => false, 'error' => 'Formato no admitido: sube un .xlsx o .csv (máx. 10 MB).'];
}
try {
    $filas = tec_tabla_leer((string) $f['tmp_name'], (string) $f['name']);
    $r = tec_prod_hoja_importar($pdo, $filas, [
        'tecnico_id' => (int) ($_POST['tecnico_id'] ?? 0), 'operadora_id' => (int) ($_POST['operadora_id'] ?? 0), 'fichero' => (string) $f['name'],
    ]);
    tec_log($pdo, 'importacion', $r['importacion_id'], 'hoja_produccion', tec_json($r), $r['tecnico_id']);
    $msg = sprintf('Hoja de %s: %d líneas de producción creadas', $r['tecnico'], $r['insertadas']);
    if ($r['duplicadas'] > 0) {
        $msg .= ', ' . $r['duplicadas'] . ' ya existían';
    }
    if ($r['errores'] !== []) {
        $msg .= '. ' . count($r['errores']) . ' con error: ' . rtrim(implode(' ', array_slice($r['errores'], 0, 3)), '.');
    }
    return ['ok' => true, 'message' => $msg . '.', 'resumen' => $r];
} catch (PDOException $e) {
    error_log('[huerta_erp] importar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error de base de datos al importar.'];
} catch (InvalidArgumentException | RuntimeException $e) {
    return ['ok' => false, 'error' => $e->getMessage()];
} catch (Throwable $e) {
    error_log('[huerta_erp] produccion_importar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo importar la hoja.'];
}
