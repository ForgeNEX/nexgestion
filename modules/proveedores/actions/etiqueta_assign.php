<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$proveedorId = (int)($_POST['proveedor_id'] ?? 0);
$etiquetaId  = (int)($_POST['etiqueta_id'] ?? 0);

if ($proveedorId <= 0 || $etiquetaId <= 0) {
    return ['ok' => false, 'error' => 'Parámetros no válidos.'];
}



try {
    $st = $pdo->prepare('SELECT id FROM prov_proveedores WHERE id = ?');
    $st->execute([$proveedorId]);
    if (!$st->fetchColumn()) return ['ok' => false, 'error' => 'Proveedor no encontrado.'];

    $st = $pdo->prepare('SELECT id FROM prov_etiquetas WHERE id = ?');
    $st->execute([$etiquetaId]);
    if (!$st->fetchColumn()) return ['ok' => false, 'error' => 'Etiqueta no encontrada.'];

    // Usar INSERT OR IGNORE para SQLite, INSERT IGNORE para MySQL
    $__drv = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $__sql = $__drv === 'sqlite'
        ? 'INSERT OR IGNORE INTO prov_proveedor_etiquetas (proveedor_id, etiqueta_id) VALUES (?,?)'
        : 'INSERT IGNORE INTO prov_proveedor_etiquetas (proveedor_id, etiqueta_id) VALUES (?,?)';

    $pdo->prepare($__sql)->execute([$proveedorId, $etiquetaId]);
    return ['ok' => true, 'message' => 'Etiqueta asignada correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error: ' . $e->getMessage()];
}
