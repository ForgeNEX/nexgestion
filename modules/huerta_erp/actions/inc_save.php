<?php
/**
 * Grupo Huerta · Alta/edición de incidencia de EJECUCIÓN (hue_incidencias ámbito
 * 'obra'): tipo, responsable (users), fecha límite, geolocalización en texto y
 * evidencias (ficheros subidos a ../storage/, guardados como JSON de nombres).
 * Registra la acción en hue_incidencia_acciones (historial auditable).
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$prev = $id > 0 ? hue_fetch('hue_incidencias', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'La incidencia no existe.', 'type' => 'error'];

$obraId = $prev ? (int)$prev['obra_id'] : (int)($_POST['obra_id'] ?? 0);
$obra   = hue_fetch('hue_obras', $obraId);
if (!$obra) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];

$titulo = trim((string)($_POST['titulo'] ?? ''));
$tipo   = (string)($_POST['tipo'] ?? 'otro');
if (!isset(hue_tipos_incidencia()[$tipo])) $tipo = 'otro';
$desc   = trim((string)($_POST['descripcion'] ?? '')) ?: null;
$geo    = trim((string)($_POST['geolocalizacion'] ?? '')) ?: null;
$resp   = (int)($_POST['responsable_id'] ?? 0) ?: null;
$limite = trim((string)($_POST['fecha_limite'] ?? '')) ?: null;
$estado = (string)($_POST['estado'] ?? ($prev['estado'] ?? 'abierta'));
if (!isset(hue_estados_incidencia()[$estado])) $estado = 'abierta';

if ($titulo === '') return ['ok' => false, 'errors' => ['titulo' => 'El título de la incidencia es obligatorio.'], 'old' => $_POST];

// Evidencias: ficheros nuevos se AÑADEN a las existentes (JSON de nombres)
$evid = $prev ? (array)(json_decode((string)$prev['evidencias'], true) ?: []) : [];
if (!empty($_FILES['evidencias']['name']) && is_array($_FILES['evidencias']['name'])) {
    foreach ($_FILES['evidencias']['name'] as $i => $n) {
        if ($n === '' || (int)$_FILES['evidencias']['error'][$i] !== UPLOAD_ERR_OK) continue;
        if (!is_uploaded_file($_FILES['evidencias']['tmp_name'][$i])) continue;
        $orig = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string)$n));
        $fn = 'inc' . $obraId . '_' . uniqid() . '_' . $orig;
        if (@move_uploaded_file($_FILES['evidencias']['tmp_name'][$i], app_module_upload_dir('huerta_erp', 'obras') . '/' . $fn)) $evid[] = $fn;
    }
}
$evidJson = $evid ? json_encode(array_values($evid), JSON_UNESCAPED_UNICODE) : null;

try {
    $uid = hue_current_user_id() ?: 1;
    if ($id > 0) {
        $pdo->prepare("UPDATE hue_incidencias SET tipo=?, titulo=?, descripcion=?, evidencias=?, geolocalizacion=?, responsable_id=?, estado=?, fecha_limite=? WHERE id=?")
            ->execute([$tipo, $titulo, $desc, $evidJson, $geo, $resp, $estado, $limite, $id]);
        $pdo->prepare('INSERT INTO hue_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,?)')
            ->execute([$id, 'Incidencia actualizada', $uid]);
        hue_audit('obras', 'hue_incidencias', $id, 'editar');
        $numero = $prev['numero'];
    } else {
        $numero = hue_next_number($pdo, 'INC');
        $pdo->prepare("INSERT INTO hue_incidencias (numero, ambito, obra_id, client_id, tipo, titulo, descripcion, evidencias, geolocalizacion, responsable_id, estado, fecha_limite) VALUES (?, 'obra', ?,?,?,?,?,?,?,?,?,?)")
            ->execute([$numero, $obraId, (int)$obra['client_id'] ?: null, $tipo, $titulo, $desc, $evidJson, $geo, $resp, $estado, $limite]);
        $id = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO hue_incidencia_acciones (incidencia_id, accion, user_id) VALUES (?,?,?)')
            ->execute([$id, 'Incidencia registrada en obra ' . $obra['numero'], $uid]);
        hue_audit('obras', 'hue_incidencias', $id, 'crear', 'numero', null, $numero);
        if ($resp) hue_notify($resp, 'incidencia', 'Incidencia ' . $numero . ' asignada',
            $titulo . ' · ' . $obra['numero'], 'router.php?view=hue_proyecto_detalle&id=' . $obraId . '&tab=incidencias');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la incidencia: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Incidencia ' . $numero . ' guardada.', 'type' => 'success'];
