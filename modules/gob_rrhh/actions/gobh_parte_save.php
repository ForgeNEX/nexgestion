<?php
/** NEX Obras · gob_rrhh · Alta/edición de parte diario (gob_partes). Los partes se crean en
 *  estado 'pendiente'; validarlos genera el fichaje y el coste de mano de obra.
 *  Admite fotos (múltiple, a storage/, JSON en columna fotos) y un campo de
 *  incidencia estructurado (texto + severidad opcional). Las fotos nuevas se
 *  AÑADEN a las ya existentes al editar (no las sustituyen). */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_partes.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$id       = (int)($_POST['id'] ?? 0);
$trab     = (int)($_POST['trabajador_id'] ?? 0);
$obra     = (int)($_POST['obra_id'] ?? 0);
$fecha    = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');
$horas    = gob_dec($_POST['horas'] ?? null) ?? 0.0;
$tareas   = trim((string)($_POST['tareas'] ?? '')) ?: null;
$mats     = trim((string)($_POST['materiales'] ?? '')) ?: null;
$obs      = trim((string)($_POST['observaciones'] ?? '')) ?: null;
$incid    = trim((string)($_POST['incidencia'] ?? '')) ?: null;
$incidSev = (string)($_POST['incidencia_severidad'] ?? '');
if ($incid === null || !isset(gobh_severidades_incidencia()[$incidSev])) $incidSev = $incid !== null ? 'baja' : null;

$errors = [];
if ($trab <= 0) $errors['trabajador_id'] = 'Selecciona un trabajador.';
if ($horas <= 0) $errors['horas'] = 'Las horas deben ser mayores que 0.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

// Fotos (múltiple, opcional): nombre saneado + prefijo antitraversal, a storage/.
$fotosNuevas = [];
if (!empty($_FILES['fotos']['name']) && is_array($_FILES['fotos']['name'])) {
    $dir = app_module_upload_dir('gob_rrhh');
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    foreach ($_FILES['fotos']['name'] as $i => $fname) {
        if ($fname === '' || !is_uploaded_file($_FILES['fotos']['tmp_name'][$i] ?? '')) continue;
        if ((int)($_FILES['fotos']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
        $orig = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string)$fname));
        $dest = 'parte' . ($id ?: 'nuevo') . '_' . uniqid() . '_' . $orig;
        if (@move_uploaded_file($_FILES['fotos']['tmp_name'][$i], $dir . '/' . $dest)) $fotosNuevas[] = $dest;
    }
}

try {
    if ($id > 0) {
        // No se editan partes ya validados (el coste ya está imputado)
        $row = $pdo->query("SELECT estado, fotos FROM gob_partes WHERE id = " . $id)->fetch();
        $est = (string)($row['estado'] ?? '');
        if ($est === 'validado') return ['ok' => false, 'msg' => 'El parte ya está validado y no puede editarse.', 'type' => 'error'];
        $fotosExistentes = json_decode((string)($row['fotos'] ?? '[]'), true);
        if (!is_array($fotosExistentes)) $fotosExistentes = [];
        $fotosFinal = array_merge($fotosExistentes, $fotosNuevas);
        $pdo->prepare("UPDATE gob_partes SET trabajador_id=?, obra_id=?, fecha=?, horas=?, tareas=?, materiales=?, observaciones=?, fotos=?, incidencia=?, incidencia_severidad=? WHERE id=?")
            ->execute([$trab, $obra ?: null, $fecha, $horas, $tareas, $mats, $obs, $fotosFinal ? json_encode($fotosFinal) : null, $incid, $incidSev, $id]);
        gob_audit('rrhh', 'gob_partes', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO gob_partes (trabajador_id, obra_id, fecha, horas, tareas, materiales, observaciones, fotos, incidencia, incidencia_severidad, estado) VALUES (?,?,?,?,?,?,?,?,?,?, 'pendiente')")
            ->execute([$trab, $obra ?: null, $fecha, $horas, $tareas, $mats, $obs, $fotosNuevas ? json_encode($fotosNuevas) : null, $incid, $incidSev]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('rrhh', 'gob_partes', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Parte guardado.', 'type' => 'success', 'id' => $id];
