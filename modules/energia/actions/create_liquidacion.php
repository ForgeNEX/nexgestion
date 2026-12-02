<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_liquidaciones.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}
$periodo = trim((string) ($_POST['periodo'] ?? ''));
if (!preg_match('/^\d{4}-\d{2}$/', $periodo)) {
    return ['ok' => false, 'error' => 'Periodo invalido.'];
}
$pctEmpresa = round((float) ($_POST['pct_empresa'] ?? 40), 2);
$pctComercial = round((float) ($_POST['pct_comercial'] ?? 40), 2);
$pctGerenciaFallback = round((float) ($_POST['pct_gerencia'] ?? 20), 2);
$sum = round($pctEmpresa + $pctGerenciaFallback + $pctComercial, 2);
$includeRecoveries = (int) ($_POST['include_recoveries'] ?? 1) === 1;
if (abs($sum - 100.00) > 0.01) {
    return ['ok' => false, 'error' => 'Los porcentajes base deben sumar 100.'];
}
if (!energia_table_has_column($pdo, 'mod_energia_liquidaciones', 'total_directores') || !energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'tipo_linea') || !energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'recovery_status')) {
    return ['ok' => false, 'error' => 'La liquidación avanzada no está disponible temporalmente.'];
}
$hasManagerSplit = energia_table_has_column($pdo, 'mod_energia_liquidaciones', 'total_venta_propia_gerente')
    && energia_table_has_column($pdo, 'mod_energia_liquidaciones', 'total_equipo_gerente')
    && energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'gerente_scope')
    && energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'importe_gerente_venta_propia')
    && energia_table_has_column($pdo, 'mod_energia_liquidacion_items', 'importe_gerente_equipo');
$actorId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
try {
    $check = $pdo->prepare('SELECT id FROM mod_energia_liquidaciones WHERE periodo = ? LIMIT 1');
    $check->execute([$periodo]);
    if ($check->fetchColumn()) {
        return ['ok' => false, 'error' => 'Ya existe liquidacion para ese periodo.'];
    }

    $start = $periodo . '-01';
    $end = date('Y-m-t', strtotime($start));

    $pdo->beginTransaction();
    $ins = $pdo->prepare('INSERT INTO mod_energia_liquidaciones (periodo, estado, created_by) VALUES (?, "borrador", ?)');
    $ins->execute([$periodo, $actorId]);
    $liquidacionId = (int) $pdo->lastInsertId();
    $rebuild = energia_rebuild_liquidacion($pdo, $liquidacionId, [
        'pct_empresa' => $pctEmpresa,
        'pct_gerencia' => $pctGerenciaFallback,
        'pct_comercial' => $pctComercial,
        'include_recoveries' => $includeRecoveries,
        'mark_recoveries_applied' => false,
    ]);
    if (empty($rebuild['ok'])) {
        throw new RuntimeException((string) ($rebuild['error'] ?? 'No se pudo reconstruir la liquidacion.'));
    }

    $pdo->commit();
    return ['ok' => true, 'message' => 'Liquidacion generada correctamente.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('[energia] create_liquidacion: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo generar la liquidacion.'];
}
