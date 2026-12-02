<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_comercializadoras.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}

$id = (int) ($_POST['id'] ?? 0);
$nombre = trim((string) ($_POST['nombre'] ?? ''));
$servicio = trim((string) ($_POST['servicio'] ?? 'electricidad'));
$comision = round((float) ($_POST['comision_base'] ?? 0), 2);
$cuentaIngreso = trim((string) ($_POST['cuenta_ingreso'] ?? ''));
$cuentaEmpresa = trim((string) ($_POST['cuenta_empresa'] ?? ''));
$cuentaGerencia = trim((string) ($_POST['cuenta_gerencia'] ?? ''));
$cuentaComercial = trim((string) ($_POST['cuenta_comercial'] ?? ''));
$activa = isset($_POST['activa']) ? 1 : 0;
$advancedFields = energia_table_has_column($pdo, 'mod_energia_comercializadoras', 'modo_retro_comision');
$modoRetro = strtolower(trim((string) ($_POST['modo_retro_comision'] ?? 'sin_periodo')));
$modoProporcional = isset($_POST['modo_proporcional']) ? 1 : 0;
$retroDias = max(0, min(3650, (int) ($_POST['retro_comision_dias'] ?? 0)));
$emailRequerido = isset($_POST['email_requerido_contratos']) ? 1 : 0;
$notificacionEmailActiva = isset($_POST['notificacion_email_activa']) ? 1 : 0;
$notificacionEmail = trim((string) ($_POST['notificacion_email'] ?? ''));
$valorMantenimiento = round((float) ($_POST['valor_mantenimiento'] ?? 0), 2);
$logo = trim((string) ($_POST['logo'] ?? ''));
$docsRaw = trim((string) ($_POST['docs_obligatorios'] ?? ''));

if ($nombre === '') {
    return ['ok' => false, 'error' => 'Nombre obligatorio.'];
}

if (!in_array($servicio, energia_service_keys(), true)) {
    $servicio = 'electricidad';
}
if (!in_array($modoRetro, ['sin_periodo', 'dias', 'fecha_vencimiento'], true)) {
    $modoRetro = 'sin_periodo';
}
try {
    $docsObligatorios = $docsRaw === '' ? null : json_encode(array_values(array_filter(array_map('trim', explode(',', $docsRaw)))), JSON_UNESCAPED_UNICODE);
} catch (Throwable) {
    $docsObligatorios = null;
}

try {
    if ($id > 0) {
        $params = [
            $nombre,
            $servicio,
            $comision,
            $cuentaIngreso !== '' ? $cuentaIngreso : null,
            $cuentaEmpresa !== '' ? $cuentaEmpresa : null,
            $cuentaGerencia !== '' ? $cuentaGerencia : null,
            $cuentaComercial !== '' ? $cuentaComercial : null,
            $activa,
        ];
        $sql = 'UPDATE mod_energia_comercializadoras SET nombre=?, servicio=?, comision_base=?, cuenta_ingreso=?, cuenta_empresa=?, cuenta_gerencia=?, cuenta_comercial=?, activa=?';
        if ($advancedFields) {
            $supportsNotificationFlag = energia_table_has_column($pdo, 'mod_energia_comercializadoras', 'notificacion_email_activa');
            $sql .= ', modo_retro_comision=?, modo_proporcional=?, retro_comision_dias=?, email_requerido_contratos=?' . ($supportsNotificationFlag ? ', notificacion_email_activa=?' : '') . ', notificacion_email=?, valor_mantenimiento=?, docs_obligatorios=?, logo=?';
            array_push($params, $modoRetro, $modoProporcional, $retroDias, $emailRequerido);
            if ($supportsNotificationFlag) {
                $params[] = $notificacionEmailActiva;
            }
            array_push($params, $notificacionEmail !== '' ? $notificacionEmail : null, $valorMantenimiento, $docsObligatorios, $logo !== '' ? $logo : null);
        }
        $params[] = $id;
        $stmt = $pdo->prepare($sql . ' WHERE id=?');
        $stmt->execute($params);
        return ['ok' => true, 'message' => 'Comercializadora actualizada.'];
    }

    $columns = ['nombre', 'servicio', 'comision_base', 'cuenta_ingreso', 'cuenta_empresa', 'cuenta_gerencia', 'cuenta_comercial', 'activa'];
    $params = [
        $nombre,
        $servicio,
        $comision,
        $cuentaIngreso !== '' ? $cuentaIngreso : null,
        $cuentaEmpresa !== '' ? $cuentaEmpresa : null,
        $cuentaGerencia !== '' ? $cuentaGerencia : null,
        $cuentaComercial !== '' ? $cuentaComercial : null,
        $activa,
    ];
    if ($advancedFields) {
        $supportsNotificationFlag = energia_table_has_column($pdo, 'mod_energia_comercializadoras', 'notificacion_email_activa');
        array_push($columns, 'modo_retro_comision', 'modo_proporcional', 'retro_comision_dias', 'email_requerido_contratos');
        array_push($params, $modoRetro, $modoProporcional, $retroDias, $emailRequerido);
        if ($supportsNotificationFlag) {
            $columns[] = 'notificacion_email_activa';
            $params[] = $notificacionEmailActiva;
        }
        array_push($columns, 'notificacion_email', 'valor_mantenimiento', 'docs_obligatorios', 'logo');
        array_push($params, $notificacionEmail !== '' ? $notificacionEmail : null, $valorMantenimiento, $docsObligatorios, $logo !== '' ? $logo : null);
    }
    $stmt = $pdo->prepare('INSERT INTO mod_energia_comercializadoras (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')');
    $stmt->execute($params);
    return ['ok' => true, 'message' => 'Comercializadora creada.'];
} catch (Throwable $e) {
    error_log('[energia] save_comercializadora: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la comercializadora.'];
}
