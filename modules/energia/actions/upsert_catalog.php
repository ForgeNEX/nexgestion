<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}
$catalog = trim((string)($_POST['catalog'] ?? ''));
$nombre = trim((string)($_POST['nombre'] ?? ''));
if ($nombre === '') {
    return ['ok' => false, 'error' => 'Nombre obligatorio.'];
}
try {
    if ($catalog === 'comercializadora') {
        $servicio = trim((string)($_POST['servicio'] ?? 'electricidad'));
        $comision = round((float)($_POST['comision_base'] ?? 0), 2);
        $cuentaIngreso = trim((string) ($_POST['cuenta_ingreso'] ?? ''));
        $cuentaEmpresa = trim((string) ($_POST['cuenta_empresa'] ?? ''));
        $cuentaGerencia = trim((string) ($_POST['cuenta_gerencia'] ?? ''));
        $cuentaComercial = trim((string) ($_POST['cuenta_comercial'] ?? ''));
        $stmt = $pdo->prepare('INSERT INTO mod_energia_comercializadoras (nombre, servicio, comision_base, cuenta_ingreso, cuenta_empresa, cuenta_gerencia, cuenta_comercial) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $nombre,
            $servicio,
            $comision,
            $cuentaIngreso !== '' ? $cuentaIngreso : null,
            $cuentaEmpresa !== '' ? $cuentaEmpresa : null,
            $cuentaGerencia !== '' ? $cuentaGerencia : null,
            $cuentaComercial !== '' ? $cuentaComercial : null,
        ]);
        return ['ok' => true];
    }
    if ($catalog === 'gerencia') {
        $descripcion = trim((string)($_POST['descripcion'] ?? ''));
        $stmt = $pdo->prepare('INSERT INTO mod_energia_gerencias (nombre, descripcion) VALUES (?, ?)');
        $stmt->execute([$nombre, $descripcion !== '' ? $descripcion : null]);
        return ['ok' => true];
    }
    return ['ok' => false, 'error' => 'Catalogo no valido.'];
} catch (Throwable $e) {
    error_log('[energia] upsert_catalog: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar en el catalogo.'];
}
