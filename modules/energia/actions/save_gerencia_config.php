<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_gerencias.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}
$gerenciaId = (int) ($_POST['gerencia_id'] ?? 0);
if ($gerenciaId <= 0) {
    return ['ok' => false, 'error' => 'Gerencia invalida.'];
}
$tipoPago = strtolower(trim((string) ($_POST['tipo_pago'] ?? 'fijo')));
if (!in_array($tipoPago, ['fijo', 'variable', 'mixto', 'por_objetivo'], true)) {
    $tipoPago = 'fijo';
}
$modoComision = trim((string) ($_POST['modo_comision'] ?? ''));
$modoComision = mb_substr($modoComision, 0, 50);
$contratosMin = max(0, (int) ($_POST['contratos_min'] ?? 0));
$directorUserId = (int) ($_POST['director_user_id'] ?? 0);
$managerUserId = (int) ($_POST['manager_user_id'] ?? 0);
$distGerencia = max(0, min(100, (float) ($_POST['dist_gerencia_pct'] ?? 50)));
$distComercial = max(0, min(100, (float) ($_POST['dist_comercial_pct'] ?? 50)));
$distDirector = max(0, min(100, (float) ($_POST['dist_director_pct'] ?? 30)));
$distManager = max(0, min(100, (float) ($_POST['dist_manager_pct'] ?? 70)));
$distribucion = json_encode([
    'gerencia_pct' => round($distGerencia, 2),
    'comercial_pct' => round($distComercial, 2),
    'director_pct' => round($distDirector, 2),
    'gerente_pct' => round($distManager, 2),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$comercializadoras = $_POST['comercializadoras'] ?? [];
if (!is_array($comercializadoras)) {
    $comercializadoras = [];
}
$comercializadoras = array_values(array_unique(array_filter(array_map(static fn($v): int => (int) $v, $comercializadoras), static fn($v): bool => $v > 0)));

try {
    $hasDirectorColumn = energia_table_has_column($pdo, 'mod_energia_gerencias', 'director_user_id');
    $hasCommissionMode = energia_table_has_column($pdo, 'mod_energia_gerencias', 'modo_comision');
    $pdo->beginTransaction();
    if ($hasDirectorColumn) {
        $upd = $pdo->prepare('UPDATE mod_energia_gerencias SET director_user_id = ?, manager_user_id = ?, tipo_pago = ?' . ($hasCommissionMode ? ', modo_comision = ?' : '') . ', contratos_min = ?, distribucion_json = ? WHERE id = ?');
        $params = [$directorUserId > 0 ? $directorUserId : null, $managerUserId > 0 ? $managerUserId : null, $tipoPago];
        if ($hasCommissionMode) { $params[] = $modoComision !== '' ? $modoComision : null; }
        array_push($params, $contratosMin, $distribucion, $gerenciaId);
        $upd->execute($params);
    } else {
        $upd = $pdo->prepare('UPDATE mod_energia_gerencias SET manager_user_id = ?, tipo_pago = ?' . ($hasCommissionMode ? ', modo_comision = ?' : '') . ', contratos_min = ?, distribucion_json = ? WHERE id = ?');
        $params = [$managerUserId > 0 ? $managerUserId : null, $tipoPago];
        if ($hasCommissionMode) { $params[] = $modoComision !== '' ? $modoComision : null; }
        array_push($params, $contratosMin, $distribucion, $gerenciaId);
        $upd->execute($params);
    }

    $del = $pdo->prepare('DELETE FROM mod_energia_gerencia_comercializadoras WHERE gerencia_id = ?');
    $del->execute([$gerenciaId]);

    if (!empty($comercializadoras)) {
        $ins = $pdo->prepare('INSERT INTO mod_energia_gerencia_comercializadoras (gerencia_id, comercializadora_id) VALUES (?, ?)');
        foreach ($comercializadoras as $comId) {
            $ins->execute([$gerenciaId, (int) $comId]);
        }
    }
    $pdo->commit();
    return ['ok' => true, 'message' => 'Configuracion de gerencia guardada.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[energia] save_gerencia_config: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la configuracion de gerencia.'];
}
