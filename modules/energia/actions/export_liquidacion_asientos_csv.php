<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_liquidaciones.exportar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}
$liquidacionId = (int) ($_POST['liquidacion_id'] ?? 0);
if ($liquidacionId <= 0) {
    return ['ok' => false, 'error' => 'Liquidacion invalida.'];
}
try {
    $actorId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    $stmt = $pdo->prepare('SELECT i.*, l.periodo, c.contrato_ref, c.cliente_nombre, c.servicio, c.comercializadora_id, co.nombre AS comercializadora_nombre, co.cuenta_ingreso, co.cuenta_empresa, co.cuenta_gerencia, co.cuenta_comercial FROM mod_energia_liquidacion_items i INNER JOIN mod_energia_liquidaciones l ON l.id=i.liquidacion_id INNER JOIN mod_energia_contratos c ON c.id=i.contrato_id LEFT JOIN mod_energia_comercializadoras co ON co.id=c.comercializadora_id WHERE i.liquidacion_id = ? ORDER BY i.id ASC');
    $stmt->execute([$liquidacionId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) {
        return ['ok' => false, 'error' => 'Liquidacion sin lineas para exportar.'];
    }

    $periodo = (string) ($rows[0]['periodo'] ?? 'periodo');
    $dir = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'exports' . DIRECTORY_SEPARATOR . 'energia';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'No se pudo crear carpeta de exportacion.'];
    }
    $safePeriodo = preg_replace('/[^0-9\-]/', '', $periodo);
    $filename = 'asientos_' . $safePeriodo . '_' . $liquidacionId . '.csv';
    $absPath = $dir . DIRECTORY_SEPARATOR . $filename;

    $fp = fopen($absPath, 'wb');
    if (!$fp) {
        return ['ok' => false, 'error' => 'No se pudo escribir archivo de asientos.'];
    }

    fputcsv($fp, ['fecha', 'asiento_ref', 'concepto', 'cuenta', 'debe', 'haber', 'contrato_ref', 'cliente', 'servicio', 'comercializadora'], ';');
    $preview = energia_liquidacion_asientos_preview_rows($rows);
    $preflight = energia_liquidacion_preflight($pdo, $liquidacionId);
    $detailSnapshot = energia_liquidacion_detail_snapshot($rows);
    $liqHeader = ['id' => $liquidacionId, 'periodo' => $periodo];
    $integrity = energia_liquidacion_integrity_snapshot($liqHeader, $rows, $preview);
    $executionSummary = energia_liquidacion_execution_summary($preflight, $detailSnapshot, $integrity, $preview);
    foreach ((array) ($preview['rows'] ?? []) as $entry) {
        fputcsv($fp, [
            (string) ($entry['fecha'] ?? ''),
            (string) ($entry['asiento_ref'] ?? ''),
            (string) ($entry['concepto'] ?? ''),
            (string) ($entry['cuenta'] ?? ''),
            number_format((float) ($entry['debe'] ?? 0), 2, '.', ''),
            number_format((float) ($entry['haber'] ?? 0), 2, '.', ''),
            (string) ($entry['contrato_ref'] ?? ''),
            (string) ($entry['cliente'] ?? ''),
            (string) ($entry['servicio'] ?? ''),
            (string) ($entry['comercializadora'] ?? ''),
        ], ';');
    }

    fclose($fp);
    energia_log_liquidacion_execution($pdo, [
        'liquidacion_id' => $liquidacionId,
        'action_code' => 'export_liquidacion_asientos_csv',
        'result_status' => 'ok',
        'actor_user_id' => $actorId,
        'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
        'preflight_snapshot' => $preflight,
        'summary_snapshot' => $executionSummary,
        'notes' => 'Asientos exportados: uploads/exports/energia/' . $filename,
    ]);
    return ['ok' => true, 'message' => 'Asientos exportados: uploads/exports/energia/' . $filename];
} catch (Throwable $e) {
    energia_log_liquidacion_execution($pdo, [
        'liquidacion_id' => $liquidacionId,
        'action_code' => 'export_liquidacion_asientos_csv',
        'result_status' => 'error',
        'actor_user_id' => isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
        'logic_version' => isset($preflight['metadata']['logic_version']) ? (string) $preflight['metadata']['logic_version'] : energia_liquidacion_logic_version(),
        'preflight_snapshot' => isset($preflight) && is_array($preflight) ? $preflight : [],
        'summary_snapshot' => isset($executionSummary) && is_array($executionSummary) ? $executionSummary : [],
        'notes' => 'No se pudo exportar asientos contables: ' . $e->getMessage(),
    ]);
    error_log('[energia] export_liquidacion_asientos_csv: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo exportar asientos contables.'];
}
