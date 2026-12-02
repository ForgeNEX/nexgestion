<?php
// modules/recursos_humanos/actions/empleado_foto.php - Cambiar/quitar la foto del empleado
// POST · permiso rrhh_empleados.editar.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_empleados.editar'], ['POST']);
if (!$g['ok']) return $g;
global $pdo;

$id = (int)($_GET['id'] ?? ($_POST['id'] ?? 0));
$st = $pdo->prepare('SELECT * FROM rrhh_empleados WHERE id = ?');
$st->execute([$id]);
$emp = $st->fetch(PDO::FETCH_ASSOC);
if (!$emp) return ['ok' => false, 'msg' => 'Empleado no encontrado.'];

$usuario = rrhh_current_user($pdo);
$fotoAnterior = (string)($emp['foto_path'] ?? '');

if (!empty($_POST['quitar'])) {
    if ($fotoAnterior === '') return ['ok' => false, 'msg' => 'El empleado no tiene foto que quitar.'];
    rrhh_upload_delete($fotoAnterior);
    $pdo->prepare('UPDATE rrhh_empleados SET foto_path = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$id]);
    rrhh_audit($pdo, $id, 'foto_path', $fotoAnterior, null, $usuario['name']);
    return ['ok' => true, 'msg' => 'Foto eliminada.'];
}

$up = rrhh_upload_store('foto', 'fotos', ['jpg', 'jpeg', 'png', 'webp']);
if (!$up['ok']) {
    $msg = ($up['error'] ?? '') === 'no_file' ? 'Selecciona una imagen para subir.' : (string)$up['error'];
    return ['ok' => false, 'msg' => $msg];
}
if ($fotoAnterior !== '') rrhh_upload_delete($fotoAnterior);
$pdo->prepare('UPDATE rrhh_empleados SET foto_path = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([(string)$up['path'], $id]);
rrhh_audit($pdo, $id, 'foto_path', $fotoAnterior !== '' ? $fotoAnterior : null, (string)$up['path'], $usuario['name']);

return ['ok' => true, 'msg' => 'Foto actualizada.'];
