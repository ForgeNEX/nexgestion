<?php
// action asignacion_save — asigna a un usuario el acceso a una marca.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_ajustes', 'permission' => 'rrss_ajustes.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    $userId = (int) ($_POST['user_id'] ?? 0);
    $marcaId = (int) ($_POST['marca_id'] ?? 0);
    if ($userId <= 0) { return ['ok' => false, 'error' => 'Usuario no indicado.']; }
    if ($marcaId <= 0) { return ['ok' => false, 'error' => 'Marca no indicada.']; }

    $chkM = $pdo->prepare('SELECT nombre FROM gr_marcas WHERE id = ?');
    $chkM->execute([$marcaId]);
    $nombreMarca = $chkM->fetchColumn();
    if ($nombreMarca === false) { return ['ok' => false, 'error' => 'La marca no existe.']; }

    $chk = $pdo->prepare('SELECT id FROM gr_asignaciones WHERE user_id = ? AND marca_id = ?');
    $chk->execute([$userId, $marcaId]);
    if ($chk->fetchColumn()) {
        return ['ok' => false, 'error' => 'Ese usuario ya tenía acceso a esta marca.'];
    }

    $pdo->prepare('INSERT INTO gr_asignaciones (user_id, marca_id) VALUES (?, ?)')->execute([$userId, $marcaId]);

    return ['ok' => true, 'id' => (int) $pdo->lastInsertId(),
            'message' => 'Acceso concedido a «' . $nombreMarca . '».'];
} catch (Throwable $e) {
    error_log('[gestor_rrss asignacion_save] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la asignación.'];
}
