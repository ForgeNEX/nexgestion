<?php
/**
 * NEX Obras · gob_obras · Alta/edición de obra (gob_obras) desde proyecto_form.
 * Validación: nombre + cliente + fecha_inicio obligatorios; fin > inicio.
 * El importe_contratado NO es editable si la obra nace de un presupuesto
 * aceptado (baseline). Éxito → HX-Redirect al panel de la obra.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyecto_form.crear', 'gobo_proyecto_form.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

// El core incluye las acciones en su propio ámbito: $pdo NO se hereda, hay que
// tomarlo del global que deja el guard (mismo patrón que las acciones gobc_*).
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$prev   = $id > 0 ? gob_fetch('gob_obras', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];

$nombre = trim((string)($_POST['nombre'] ?? ''));
$cli    = (int)($_POST['client_id'] ?? 0);
$tipo   = (string)($_POST['tipo_obra'] ?? 'reforma_integral');
if (!isset(gob_tipos_obra()[$tipo])) $tipo = 'reforma_integral';
$dir    = trim((string)($_POST['direccion'] ?? '')) ?: null;
$geo    = trim((string)($_POST['geolocalizacion'] ?? '')) ?: null;
$ini    = trim((string)($_POST['fecha_inicio'] ?? '')) ?: null;
$fin    = trim((string)($_POST['fecha_fin_prevista'] ?? '')) ?: null;
$jefe   = (int)($_POST['jefe_obra_id'] ?? 0) ?: null;
$estado = (string)($_POST['estado'] ?? 'planificacion');
if (!isset(gobo_estados_obra()[$estado])) $estado = 'planificacion';
$umbral = gob_dec($_POST['umbral_desviacion_pct'] ?? null);
$umbralDef = (float)gob_setting_get('gob_umbral_desviacion', 10); // default de suite (gob_base)
$umbral = ($umbral !== null && $umbral > 0) ? $umbral : ($umbralDef > 0 ? $umbralDef : 10.0);

$errors = [];
if ($nombre === '')            $errors['nombre'] = 'El nombre de la obra es obligatorio.';
if ($cli <= 0)                 $errors['client_id'] = 'Selecciona el cliente.';
if ($ini === null)             $errors['fecha_inicio'] = 'La fecha de inicio es obligatoria.';
if ($ini !== null && $fin !== null && $fin <= $ini)
    $errors['fecha_fin_prevista'] = 'La fecha fin prevista debe ser posterior al inicio.';
// Con 'msg' para que gob_flash_toast avise: sin él, un error de validación
// re-renderizaba el formulario en silencio y parecía que no había pasado nada.
if ($errors) return ['ok' => false, 'msg' => 'Revisa los campos marcados: la obra no se ha guardado.', 'type' => 'error', 'errors' => $errors, 'old' => $_POST];

// Baseline: solo editable si NO viene de presupuesto aceptado
$dePresu = $prev && !empty($prev['presupuesto_id']);
$importe = $dePresu ? (float)$prev['importe_contratado'] : (gob_dec($_POST['importe_contratado'] ?? null) ?? (float)($prev['importe_contratado'] ?? 0));
if ($importe < 0) $importe = 0.0;

$esAlta = ($id <= 0);
try {
    if ($id > 0) {
        $pdo->prepare("UPDATE gob_obras SET nombre=?, client_id=?, tipo_obra=?, direccion=?, geolocalizacion=?, fecha_inicio=?, fecha_fin_prevista=?, jefe_obra_id=?, estado=?, umbral_desviacion_pct=?, importe_contratado=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?")
            ->execute([$nombre, $cli, $tipo, $dir, $geo, $ini, $fin, $jefe, $estado, $umbral, $importe, $id]);
        gob_audit('obras', 'gob_obras', $id, 'editar');
    } else {
        $numero = gob_next_number($pdo, 'OBR');
        $pdo->prepare('INSERT INTO gob_obras (numero, nombre, client_id, tipo_obra, direccion, geolocalizacion, fecha_inicio, fecha_fin_prevista, jefe_obra_id, estado, umbral_desviacion_pct, importe_contratado) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$numero, $nombre, $cli, $tipo, $dir, $geo, $ini, $fin, $jefe, $estado, $umbral, $importe]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('obras', 'gob_obras', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la obra: ' . $e->getMessage(), 'type' => 'error'];
}

// saved=creada|editada → la ficha muestra el toast concreto (gob_saved_toast).
// gob_admin_url(): el HX-Redirect debe apuntar a admin.php, no a router.php en
// crudo — el navegador hace una navegación completa y router.php solo sirve el
// fragmento sin el shell (el usuario acababa viendo el Dashboard general).
header('HX-Redirect: ' . gob_admin_url('router.php?view=gobo_proyecto_detalle&id=' . $id . '&saved=' . ($esAlta ? 'creada' : 'editada')));
return;
