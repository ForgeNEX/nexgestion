<?php
// modules/recursos_humanos/actions/documento_upload.php - Subir documento a la ficha
// POST · permiso rrhh_empleados.editar · file field `documento`.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_empleados.editar'], ['POST']);
if (!$g['ok']) return $g;
global $pdo;

$empleadoId = (int)($_GET['id'] ?? ($_POST['empleado_id'] ?? 0));
$st = $pdo->prepare('SELECT id, nombre FROM rrhh_empleados WHERE id = ?');
$st->execute([$empleadoId]);
$emp = $st->fetch(PDO::FETCH_ASSOC);
if (!$emp) return ['ok' => false, 'msg' => 'Empleado no encontrado.'];

$nombre = trim((string)($_POST['nombre'] ?? ''));
$tipo   = trim((string)($_POST['tipo'] ?? 'otro'));
if (!isset(rrhh_tipos_documento()[$tipo])) $tipo = 'otro';

$periodo = trim((string)($_POST['periodo'] ?? ''));
if ($tipo !== 'nomina') $periodo = '';
if ($periodo !== '' && !preg_match('/^\d{4}-\d{2}$/', $periodo)) {
    return ['ok' => false, 'msg' => 'El periodo de la nómina debe tener formato AAAA-MM.', 'old' => $_POST];
}
$fechaCaducidad = trim((string)($_POST['fecha_caducidad'] ?? ''));
if ($fechaCaducidad !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaCaducidad)) {
    return ['ok' => false, 'msg' => 'La fecha de caducidad no es válida.', 'old' => $_POST];
}

$up = rrhh_upload_store('documento', 'documentos', ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx']);
if (!$up['ok']) {
    $msg = ($up['error'] ?? '') === 'no_file' ? 'Selecciona un fichero para subir.' : (string)$up['error'];
    return ['ok' => false, 'msg' => $msg, 'old' => $_POST];
}

if ($nombre === '') $nombre = (string)pathinfo((string)$up['name'], PATHINFO_FILENAME);

$usuario = rrhh_current_user($pdo);
$pdo->prepare('INSERT INTO rrhh_documentos (empleado_id, tipo, nombre, file_path, mime, size_bytes, periodo, fecha_caducidad, subido_por) VALUES (?,?,?,?,?,?,?,?,?)')
    ->execute([
        $empleadoId, $tipo, $nombre, (string)$up['path'], (string)$up['mime'], (int)$up['size'],
        $periodo !== '' ? $periodo : null,
        $fechaCaducidad !== '' ? $fechaCaducidad : null,
        $usuario['name'],
    ]);
rrhh_audit($pdo, $empleadoId, 'documento', '', 'alta: ' . $nombre . ' (' . $tipo . ')', $usuario['name']);

return ['ok' => true, 'msg' => 'Documento «' . $nombre . '» subido correctamente.'];
