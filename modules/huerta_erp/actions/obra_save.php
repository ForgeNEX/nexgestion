<?php
/**
 * Grupo Huerta · Alta/edición de obra (hue_obras) desde proyecto_form.
 * Validación: nombre + cliente + fecha_inicio obligatorios; fin > inicio.
 * El importe_contratado NO es editable si la obra nace de un presupuesto
 * aceptado (baseline). Éxito → HX-Redirect al panel de la obra.
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proyectos.editar', 'hue_proyecto_form.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$prev   = $id > 0 ? hue_fetch('hue_obras', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];

$nombre = trim((string)($_POST['nombre'] ?? ''));
$cli    = (int)($_POST['client_id'] ?? 0);
$tipo   = (string)($_POST['tipo_obra'] ?? 'reforma_integral');
if (!isset(hue_tipos_obra()[$tipo])) $tipo = 'reforma_integral';
$dir    = trim((string)($_POST['direccion'] ?? '')) ?: null;
$geo    = trim((string)($_POST['geolocalizacion'] ?? '')) ?: null;
$ini    = trim((string)($_POST['fecha_inicio'] ?? '')) ?: null;
$fin    = trim((string)($_POST['fecha_fin_prevista'] ?? '')) ?: null;
$jefe   = (int)($_POST['jefe_obra_id'] ?? 0) ?: null;
$estado = (string)($_POST['estado'] ?? 'planificacion');
if (!isset(hue_estados_obra()[$estado])) $estado = 'planificacion';
$umbral = hue_dec($_POST['umbral_desviacion_pct'] ?? null);
$umbral = ($umbral !== null && $umbral > 0) ? $umbral : 10.0;

$errors = [];
if ($nombre === '')            $errors['nombre'] = 'El nombre de la obra es obligatorio.';
if ($cli <= 0)                 $errors['client_id'] = 'Selecciona el cliente.';
if ($ini === null)             $errors['fecha_inicio'] = 'La fecha de inicio es obligatoria.';
if ($ini !== null && $fin !== null && $fin <= $ini)
    $errors['fecha_fin_prevista'] = 'La fecha fin prevista debe ser posterior al inicio.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

// Baseline: solo editable si NO viene de presupuesto aceptado
$dePresu = $prev && !empty($prev['presupuesto_id']);
$importe = $dePresu ? (float)$prev['importe_contratado'] : (hue_dec($_POST['importe_contratado'] ?? null) ?? (float)($prev['importe_contratado'] ?? 0));
if ($importe < 0) $importe = 0.0;

try {
    if ($id > 0) {
        $pdo->prepare("UPDATE hue_obras SET nombre=?, client_id=?, tipo_obra=?, direccion=?, geolocalizacion=?, fecha_inicio=?, fecha_fin_prevista=?, jefe_obra_id=?, estado=?, umbral_desviacion_pct=?, importe_contratado=?, updated_at=" . hue_sql_now($pdo) . " WHERE id=?")
            ->execute([$nombre, $cli, $tipo, $dir, $geo, $ini, $fin, $jefe, $estado, $umbral, $importe, $id]);
        hue_audit('obras', 'hue_obras', $id, 'editar');
    } else {
        $numero = hue_next_number($pdo, 'OBR');
        $pdo->prepare('INSERT INTO hue_obras (numero, nombre, client_id, tipo_obra, direccion, geolocalizacion, fecha_inicio, fecha_fin_prevista, jefe_obra_id, estado, umbral_desviacion_pct, importe_contratado) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$numero, $nombre, $cli, $tipo, $dir, $geo, $ini, $fin, $jefe, $estado, $umbral, $importe]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('obras', 'hue_obras', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la obra: ' . $e->getMessage(), 'type' => 'error'];
}

header('HX-Redirect: router.php?view=hue_proyecto_detalle&id=' . $id . '&saved=1');
return;
