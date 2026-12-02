<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = inventario_action_bootstrap(__FILE__, ['inventario_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$campos = [
    'vista_por_defecto'     => trim($_POST['vista_por_defecto']     ?? 'tabla'),
    'registros_por_pagina'  => (string)max(10, min(100, (int)($_POST['registros_por_pagina'] ?? 25))),
    'email_alertas'         => trim($_POST['email_alertas']          ?? ''),
    'notificacion_interna'  => isset($_POST['notificacion_interna']) ? '1' : '0',
    'email_activo'          => isset($_POST['email_activo'])         ? '1' : '0',
    'crear_borrador_pedido' => isset($_POST['crear_borrador_pedido']) ? '1' : '0',
];

if (!in_array($campos['vista_por_defecto'], ['tabla','tarjetas'], true)) $campos['vista_por_defecto'] = 'tabla';
if ($campos['email_alertas'] !== '' && !filter_var($campos['email_alertas'], FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'El email de alertas no es válido.'];
}

try {
    $drv = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    foreach ($campos as $clave => $valor) {
        if ($drv === 'mysql') {
            $pdo->prepare('INSERT INTO inv_module_settings (clave, valor) VALUES (?,?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)')
                ->execute([$clave, $valor !== '' ? $valor : null]);
        } else {
            $pdo->prepare('INSERT OR REPLACE INTO inv_module_settings (clave, valor) VALUES (?,?)')
                ->execute([$clave, $valor !== '' ? $valor : null]);
        }
    }
    return ['ok' => true, 'message' => 'Ajustes guardados correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar los ajustes.'];
}
