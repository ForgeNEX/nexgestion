<?php
// modules/recursos_humanos/actions/documento_delete.php - Eliminar documento (fila + fichero)
// POST · permiso rrhh_empleados.editar.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_empleados.editar'], ['POST']);
if (!$g['ok']) return $g;
global $pdo;

$docId = (int)($_POST['doc_id'] ?? ($_POST['id'] ?? 0));
$st = $pdo->prepare('SELECT * FROM rrhh_documentos WHERE id = ?');
$st->execute([$docId]);
$doc = $st->fetch(PDO::FETCH_ASSOC);
if (!$doc) return ['ok' => false, 'msg' => 'Documento no encontrado.'];

rrhh_upload_delete((string)$doc['file_path']);
$pdo->prepare('DELETE FROM rrhh_documentos WHERE id = ?')->execute([$docId]);

$usuario = rrhh_current_user($pdo);
rrhh_audit($pdo, (int)$doc['empleado_id'], 'documento', $doc['nombre'] . ' (' . $doc['tipo'] . ')', 'eliminado', $usuario['name']);

return ['ok' => true, 'msg' => 'Documento «' . (string)$doc['nombre'] . '» eliminado.'];
