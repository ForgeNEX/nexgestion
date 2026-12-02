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
    $hdr = $pdo->prepare('SELECT * FROM mod_energia_liquidaciones WHERE id = ? LIMIT 1');
    $hdr->execute([$liquidacionId]);
    $liq = $hdr->fetch(PDO::FETCH_ASSOC);
    if (!$liq) {
        return ['ok' => false, 'error' => 'Liquidacion no encontrada.'];
    }

    $stmt = $pdo->prepare('SELECT i.*, c.contrato_ref, c.cliente_nombre FROM mod_energia_liquidacion_items i INNER JOIN mod_energia_contratos c ON c.id = i.contrato_id WHERE i.liquidacion_id = ? ORDER BY i.id ASC');
    $stmt->execute([$liquidacionId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $preflight = energia_liquidacion_preflight($pdo, $liquidacionId);
    $asientosPreview = energia_liquidacion_asientos_preview_rows($rows);
    $detailSnapshot = energia_liquidacion_detail_snapshot($rows);
    $integrity = energia_liquidacion_integrity_snapshot($liq, $rows, $asientosPreview);
    $executionSummary = energia_liquidacion_execution_summary($preflight, $detailSnapshot, $integrity, $asientosPreview);

    $dir = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'exports' . DIRECTORY_SEPARATOR . 'energia';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'No se pudo crear carpeta de exportacion.'];
    }

    $safePeriodo = preg_replace('/[^0-9\-]/', '', (string) ($liq['periodo'] ?? 'periodo'));
    $filename = 'liquidacion_' . $safePeriodo . '_' . $liquidacionId . '.csv';
    $absPath = $dir . DIRECTORY_SEPARATOR . $filename;

    $fp = fopen($absPath, 'wb');
    if (!$fp) {
        energia_log_liquidacion_execution($pdo, [
            'liquidacion_id' => $liquidacionId,
            'action_code' => 'export_liquidacion_csv',
            'result_status' => 'error',
            'actor_user_id' => $actorId,
            'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
            'preflight_snapshot' => $preflight,
            'summary_snapshot' => $executionSummary,
            'notes' => 'No se pudo escribir el archivo CSV.',
        ]);
        return ['ok' => false, 'error' => 'No se pudo escribir el archivo CSV.'];
    }

    fputcsv($fp, ['liquidacion_id', 'periodo', 'estado', 'contrato_id', 'contrato_ref', 'cliente', 'tipo_linea', 'motivo_ajuste', 'recovery_status', 'recovery_notes', 'recovery_resolved_at', 'ingreso_bruto', 'pct_empresa', 'importe_empresa', 'pct_gerencia', 'importe_gerencia', 'importe_director', 'importe_gerente', 'gerente_scope', 'importe_gerente_venta_propia', 'importe_gerente_equipo', 'pct_comercial', 'importe_comercial'], ';');
    foreach ($rows as $r) {
        fputcsv($fp, [
            (int) $liq['id'],
            (string) ($liq['periodo'] ?? ''),
            (string) ($liq['estado'] ?? ''),
            (int) ($r['contrato_id'] ?? 0),
            (string) ($r['contrato_ref'] ?? ''),
            (string) ($r['cliente_nombre'] ?? ''),
            (string) ($r['tipo_linea'] ?? 'comision'),
            (string) ($r['motivo_ajuste'] ?? ''),
            (string) ($r['recovery_status'] ?? ''),
            (string) ($r['recovery_notes'] ?? ''),
            (string) ($r['recovery_resolved_at'] ?? ''),
            (float) ($r['ingreso_bruto'] ?? 0),
            (float) ($r['pct_empresa'] ?? 0),
            (float) ($r['importe_empresa'] ?? 0),
            (float) ($r['pct_gerencia'] ?? 0),
            (float) ($r['importe_gerencia'] ?? 0),
            (float) ($r['importe_director'] ?? 0),
            (float) ($r['importe_gerente'] ?? 0),
            (string) ($r['gerente_scope'] ?? ''),
            (float) ($r['importe_gerente_venta_propia'] ?? 0),
            (float) ($r['importe_gerente_equipo'] ?? 0),
            (float) ($r['pct_comercial'] ?? 0),
            (float) ($r['importe_comercial'] ?? 0),
        ], ';');
    }
    fclose($fp);

    $publicPath = 'uploads/exports/energia/' . $filename;
    energia_log_liquidacion_execution($pdo, [
        'liquidacion_id' => $liquidacionId,
        'action_code' => 'export_liquidacion_csv',
        'result_status' => 'ok',
        'actor_user_id' => $actorId,
        'logic_version' => (string) ($preflight['metadata']['logic_version'] ?? energia_liquidacion_logic_version()),
        'preflight_snapshot' => $preflight,
        'summary_snapshot' => $executionSummary,
        'notes' => 'CSV exportado: ' . $publicPath,
    ]);
    return ['ok' => true, 'message' => 'CSV exportado: ' . $publicPath];
} catch (Throwable $e) {
    energia_log_liquidacion_execution($pdo, [
        'liquidacion_id' => $liquidacionId,
        'action_code' => 'export_liquidacion_csv',
        'result_status' => 'error',
        'actor_user_id' => isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
        'logic_version' => isset($preflight['metadata']['logic_version']) ? (string) $preflight['metadata']['logic_version'] : energia_liquidacion_logic_version(),
        'preflight_snapshot' => isset($preflight) && is_array($preflight) ? $preflight : [],
        'summary_snapshot' => isset($executionSummary) && is_array($executionSummary) ? $executionSummary : [],
        'notes' => 'No se pudo exportar la liquidacion: ' . $e->getMessage(),
    ]);
    error_log('[energia] export_liquidacion_csv: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo exportar la liquidacion.'];
}
