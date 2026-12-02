<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/section_cf_helper.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$provId    = (int)($_POST['proveedor_id'] ?? 0);
$cal       = max(1, min(5, (int)($_POST['calificacion'] ?? 3)));
$comentario= trim($_POST['comentario'] ?? '');
$tipo      = trim($_POST['tipo'] ?? 'rutina');
$fechaEval = trim($_POST['fecha_eval'] ?? '');
if ($provId <= 0) return ['ok' => false, 'error' => 'ID no válido.'];
if (!in_array($tipo, ['rutina','incidencia','auditoria'], true)) $tipo = 'rutina';
// La fecha de evaluación del formulario se guarda como created_at (única columna de fecha del esquema)
$createdAt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaEval) ? $fechaEval . ' ' . date('H:i:s') : date('Y-m-d H:i:s');
try {
    $pdo->prepare('INSERT INTO prov_evaluaciones (proveedor_id, calificacion, comentario, tipo, usuario_id, created_at) VALUES (?,?,?,?,?,?)')->execute([$provId, $cal, $comentario !== '' ? $comentario : null, $tipo, ((int)($GLOBALS['current_user_id'] ?? 0) ?: null), $createdAt]);
    $evalId = (int)$pdo->lastInsertId();
    // Actualizar calificación media en proveedor
    $st = $pdo->prepare('SELECT AVG(calificacion) FROM prov_evaluaciones WHERE proveedor_id = ?');
    $st->execute([$provId]);
    $media = (int)round((float)$st->fetchColumn());
    $pdo->prepare('UPDATE prov_proveedores SET calificacion = ? WHERE id = ?')->execute([$media, $provId]);

    // Guardar campos personalizados de sección evaluacion
    if ($evalId > 0) {
        try {
            $__cfs = prov_section_cf_list($pdo, 'evaluacion', 'id');
            $__drv = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            foreach ($__cfs as $__cf) {
                $__key = 'scfv_' . (int)$__cf['id'];
                $__val = trim($_POST[$__key] ?? '');
                if ($__drv === 'mysql') {
                    $pdo->prepare('INSERT INTO prov_scf_item_vals (seccion, entity_id, cf_id, valor) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)')
                        ->execute(['evaluacion', $evalId, (int)$__cf['id'], $__val !== '' ? $__val : null]);
                } else {
                    $pdo->prepare('INSERT OR REPLACE INTO prov_scf_item_vals (seccion, entity_id, cf_id, valor) VALUES (?,?,?,?)')
                        ->execute(['evaluacion', $evalId, (int)$__cf['id'], $__val !== '' ? $__val : null]);
                }
            }
        } catch (Throwable $__e) {}
    }

    return ['ok' => true, 'message' => 'Evaluación registrada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al registrar la evaluación.'];
}
