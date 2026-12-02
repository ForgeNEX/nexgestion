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

$id = (int) ($_POST['id'] ?? 0);
$nombre = trim((string) ($_POST['nombre'] ?? ''));
$descripcion = trim((string) ($_POST['descripcion'] ?? ''));
$activa = array_key_exists('activa', $_POST) ? 1 : 1;
$tipoPago = strtolower(trim((string) ($_POST['tipo_pago'] ?? 'fijo')));
$modoComision = mb_substr(trim((string) ($_POST['modo_comision'] ?? '')), 0, 50);
$contratosMin = max(0, (int) ($_POST['contratos_min'] ?? 0));
$directorUserId = (int) ($_POST['director_user_id'] ?? 0);
$managerUserId = (int) ($_POST['manager_user_id'] ?? 0);
if (!in_array($tipoPago, ['fijo', 'variable', 'mixto'], true)) {
    $tipoPago = 'fijo';
}

if ($nombre === '') {
    return ['ok' => false, 'error' => 'Nombre obligatorio.'];
}

try {
    $hasDirectorColumn = energia_table_has_column($pdo, 'mod_energia_gerencias', 'director_user_id');
    $hasCommissionMode = energia_table_has_column($pdo, 'mod_energia_gerencias', 'modo_comision');
    if ($id > 0) {
        if ($hasDirectorColumn) {
            $stmt = $pdo->prepare('UPDATE mod_energia_gerencias SET nombre=?, descripcion=?, director_user_id=?, manager_user_id=?, tipo_pago=?' . ($hasCommissionMode ? ', modo_comision=?' : '') . ', contratos_min=?, activa=? WHERE id=?');
            $params = [
                $nombre,
                $descripcion !== '' ? $descripcion : null,
                $directorUserId > 0 ? $directorUserId : null,
                $managerUserId > 0 ? $managerUserId : null,
                $tipoPago,
            ];
            if ($hasCommissionMode) { $params[] = $modoComision !== '' ? $modoComision : null; }
            array_push($params, $contratosMin, $activa, $id);
            $stmt->execute($params);
        } else {
            $stmt = $pdo->prepare('UPDATE mod_energia_gerencias SET nombre=?, descripcion=?, manager_user_id=?, tipo_pago=?' . ($hasCommissionMode ? ', modo_comision=?' : '') . ', contratos_min=?, activa=? WHERE id=?');
            $params = [
                $nombre,
                $descripcion !== '' ? $descripcion : null,
                $managerUserId > 0 ? $managerUserId : null,
                $tipoPago,
            ];
            if ($hasCommissionMode) { $params[] = $modoComision !== '' ? $modoComision : null; }
            array_push($params, $contratosMin, $activa, $id);
            $stmt->execute($params);
        }
        return ['ok' => true, 'message' => 'Gerencia actualizada.'];
    }

    if ($hasDirectorColumn) {
        $stmt = $pdo->prepare('INSERT INTO mod_energia_gerencias (nombre, descripcion, director_user_id, manager_user_id, tipo_pago' . ($hasCommissionMode ? ', modo_comision' : '') . ', contratos_min, activa) VALUES (?, ?, ?, ?, ?' . ($hasCommissionMode ? ', ?' : '') . ', ?, ?)');
        $params = [
            $nombre,
            $descripcion !== '' ? $descripcion : null,
            $directorUserId > 0 ? $directorUserId : null,
            $managerUserId > 0 ? $managerUserId : null,
            $tipoPago,
        ];
        if ($hasCommissionMode) { $params[] = $modoComision !== '' ? $modoComision : null; }
        array_push($params, $contratosMin, $activa);
        $stmt->execute($params);
    } else {
        $stmt = $pdo->prepare('INSERT INTO mod_energia_gerencias (nombre, descripcion, manager_user_id, tipo_pago' . ($hasCommissionMode ? ', modo_comision' : '') . ', contratos_min, activa) VALUES (?, ?, ?, ?' . ($hasCommissionMode ? ', ?' : '') . ', ?, ?)');
        $params = [
            $nombre,
            $descripcion !== '' ? $descripcion : null,
            $managerUserId > 0 ? $managerUserId : null,
            $tipoPago,
        ];
        if ($hasCommissionMode) { $params[] = $modoComision !== '' ? $modoComision : null; }
        array_push($params, $contratosMin, $activa);
        $stmt->execute($params);
    }
    return ['ok' => true, 'message' => 'Gerencia creada.'];
} catch (Throwable $e) {
    error_log('[energia] save_gerencia: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la gerencia.'];
}
