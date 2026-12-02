<?php
/**
 * Plan B: volcado del Excel/CSV de planificación que la operadora envía por correo.
 * Formato de plantillas/planificacion_ordenes.csv y alias tolerantes de cabecera ('ID orden'/'Orden'/
 * 'Código', 'Comercializadora'/'Marca', 'Técnico' por nombre/código/usuario de credencial, 'Franja'
 * "09:00 (09:00 - 12:00)", 'Hora'…). Upsert idempotente por (operadora, ID de orden) con origen 'excel',
 * registro en tec_importaciones. Las órdenes que llegan "Realizado" generan producción.
 * POST (multipart): fichero (xlsx|csv), operadora_id (por defecto si el fichero no trae columna
 * Operadora), tecnico_id (por defecto: el Excel de un técnico), fecha (por defecto), simular=1 (no guarda).
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_ordenes.gestionar', 'tec_reformas.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_fibra.php';
require_once dirname(__DIR__) . '/includes/tec_import.php';

try {
    $file = $_FILES['fichero'] ?? ($_FILES['file'] ?? null);
    if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_file((string) ($file['tmp_name'] ?? ''))) {
        return ['ok' => false, 'error' => 'Adjunta el Excel (.xlsx) o CSV de la operadora.'];
    }
    if ((int) $file['size'] > 15 * 1048576) {
        return ['ok' => false, 'error' => 'El fichero supera 15 MB.'];
    }
    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['xlsx', 'csv', 'txt', 'xls'], true)) {
        return ['ok' => false, 'error' => 'Formato no admitido: sube un .xlsx o .csv.'];
    }
    $opId = (int) ($_POST['operadora_id'] ?? 0);
    if ($opId > 0 && !isset(tec_operadoras($pdo, false)[$opId])) {
        return ['ok' => false, 'error' => 'La operadora elegida no existe.'];
    }
    $tecId = (int) ($_POST['tecnico_id'] ?? 0);
    if ($tecId > 0 && !tec_tecnico($pdo, $tecId)) {
        return ['ok' => false, 'error' => 'El técnico elegido no existe.'];
    }
    $filas = tec_tabla_leer((string) $file['tmp_name'], (string) $file['name']);
    if (count($filas) < 2) {
        return ['ok' => false, 'error' => 'El fichero está vacío o solo tiene cabecera.'];
    }
    $simular = !empty($_POST['simular']);
    $res = tec_fib_importar_filas($pdo, $filas, [
        'operadora_id' => $opId ?: null,
        'tecnico_id' => $tecId ?: null,
        'fecha' => tec_date((string) ($_POST['fecha'] ?? '')) ?: '',
        'linea' => (string) ($_GET['view'] ?? '') === 'tec_reformas' ? 'reformas' : 'fibra',
        'simular' => $simular,
        'fichero' => (string) $file['name'],
    ]);
    if (!$simular) {
        tec_log($pdo, 'importacion', $res['importacion_id'], 'ordenes', tec_fib_resumen_txt($res));
    }
    $ok = ($res['nuevas'] + $res['actualizadas'] + $res['sin_cambios']) > 0;
    $txt = tec_fib_resumen_txt($res, $simular);
    return $ok ? ['ok' => true, 'message' => $txt, 'resumen' => $res] : ['ok' => false, 'error' => 'No se importó ninguna orden. ' . $txt, 'resumen' => $res];
} catch (Throwable $e) {
    error_log('[huerta_erp] ordenes_importar: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e->getMessage()];
}
