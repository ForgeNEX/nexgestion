<?php
// modules/recursos_humanos/actions/empleado_save.php - Alta/edición de empleado
// POST · permiso rrhh_empleados.crear|editar · valida, sube foto, audita y redirige.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_empleados.crear', 'rrhh_empleados.editar'], ['POST']);
if (!$g['ok']) return $g;
global $pdo;

$id = (int)($_GET['id'] ?? ($_POST['id'] ?? 0));
$anterior = null;
if ($id > 0) {
    $st = $pdo->prepare('SELECT * FROM rrhh_empleados WHERE id = ?');
    $st->execute([$id]);
    $anterior = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$anterior) return ['ok' => false, 'msg' => 'Empleado no encontrado.', 'old' => $_POST];
}
$isEdit = $anterior !== null;

$in = static fn(string $k) => trim((string)($_POST[$k] ?? ''));

$nombre     = $in('nombre');
$dni        = $in('dni');
$email      = $in('email');
$fechaAlta  = $in('fecha_alta');
$errors = [];

if ($nombre === '')    $errors['nombre'] = 'El nombre es obligatorio.';
if ($dni === '')       $errors['dni'] = 'El DNI / NIE es obligatorio.';
if ($email === '')     $errors['email'] = 'El email es obligatorio.';
elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'El formato del email no es válido.';
if ($fechaAlta === '') $errors['fecha_alta'] = 'La fecha de alta es obligatoria.';
elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaAlta)) $errors['fecha_alta'] = 'Formato de fecha no válido.';

// DNI único (excluyendo el propio registro en edición)
if ($dni !== '' && !isset($errors['dni'])) {
    $st = $pdo->prepare('SELECT COUNT(*) FROM rrhh_empleados WHERE dni = ? AND id != ?');
    $st->execute([$dni, $id]);
    if ((int)$st->fetchColumn() > 0) $errors['dni'] = 'Ya existe otro empleado con ese DNI.';
}

// Fechas opcionales con formato
foreach (['fecha_nacimiento', 'fecha_fin_contrato', 'fecha_fin_prueba'] as $fk) {
    $fv = $in($fk);
    if ($fv !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fv)) $errors[$fk] = 'Formato de fecha no válido.';
}

// Salario (acepta coma decimal)
$salarioRaw = str_replace(',', '.', $in('salario_base'));
if ($salarioRaw !== '' && !is_numeric($salarioRaw)) $errors['salario_base'] = 'Debe ser un importe numérico.';

$tipoContrato = $in('tipo_contrato');
if (!isset(rrhh_tipos_contrato()[$tipoContrato])) $tipoContrato = 'indefinido';
$estado = $in('estado');
if (!isset(rrhh_estados_empleado()[$estado])) $estado = 'activo';

// user_id: evitar vincular el mismo usuario a dos empleados
$userId = $in('user_id') !== '' ? (int)$in('user_id') : null;
if ($userId !== null && $userId > 0) {
    $st = $pdo->prepare('SELECT COUNT(*) FROM rrhh_empleados WHERE user_id = ? AND id != ?');
    $st->execute([$userId, $id]);
    if ((int)$st->fetchColumn() > 0) $errors['user_id'] = 'Ese usuario ya está vinculado a otro empleado.';
} else {
    $userId = null;
}

// Foto (opcional): validar antes de decidir guardado
$fotoPath = $isEdit ? (string)($anterior['foto_path'] ?? '') : '';
$fotoNueva = null;
$up = rrhh_upload_store('foto', 'fotos', ['jpg', 'jpeg', 'png', 'webp']);
if ($up['ok']) {
    $fotoNueva = (string)$up['path'];
} elseif (($up['error'] ?? '') !== 'no_file') {
    $errors['foto'] = (string)$up['error'];
    if ($fotoNueva !== null) rrhh_upload_delete($fotoNueva);
}

if ($errors) {
    // La foto subida con errores de validación se descarta para no dejar huérfanos
    if ($fotoNueva !== null) rrhh_upload_delete($fotoNueva);
    return ['ok' => false, 'errors' => $errors, 'old' => $_POST];
}

// Resolver foto definitiva
if ($fotoNueva !== null) {
    if ($fotoPath !== '') rrhh_upload_delete($fotoPath);
    $fotoPath = $fotoNueva;
} elseif (!empty($_POST['quitar_foto'])) {
    if ($fotoPath !== '') rrhh_upload_delete($fotoPath);
    $fotoPath = '';
}

// Normalizar etiquetas CSV
$etiquetas = implode(',', array_values(array_unique(array_filter(array_map('trim', explode(',', $in('etiquetas')))))));

$campos = [
    'user_id'                 => $userId,
    'foto_path'               => $fotoPath !== '' ? $fotoPath : null,
    'nombre'                  => $nombre,
    'dni'                     => $dni,
    'fecha_nacimiento'        => $in('fecha_nacimiento') !== '' ? $in('fecha_nacimiento') : null,
    'telefono'                => $in('telefono') !== '' ? $in('telefono') : null,
    'email'                   => $email,
    'direccion'               => $in('direccion') !== '' ? $in('direccion') : null,
    'departamento_id'         => $in('departamento_id') !== '' ? (int)$in('departamento_id') : null,
    'puesto'                  => $in('puesto') !== '' ? $in('puesto') : null,
    'responsable_id'          => ($in('responsable_id') !== '' && (int)$in('responsable_id') !== $id) ? (int)$in('responsable_id') : null,
    'tipo_contrato'           => $tipoContrato,
    'fecha_alta'              => $fechaAlta,
    'fecha_fin_contrato'      => $in('fecha_fin_contrato') !== '' ? $in('fecha_fin_contrato') : null,
    'fecha_fin_prueba'        => $in('fecha_fin_prueba') !== '' ? $in('fecha_fin_prueba') : null,
    'salario_base'            => $salarioRaw !== '' ? (float)$salarioRaw : null,
    'estado'                  => $estado,
    'dias_vacaciones_anuales' => $in('dias_vacaciones_anuales') !== '' ? (int)$in('dias_vacaciones_anuales') : null,
    'etiquetas'               => $etiquetas !== '' ? $etiquetas : null,
];

$usuario = rrhh_current_user($pdo);

try {
    if ($isEdit) {
        $sets = [];
        $vals = [];
        foreach ($campos as $c => $v) { $sets[] = $c . ' = ?'; $vals[] = $v; }
        $vals[] = $id;
        $pdo->prepare('UPDATE rrhh_empleados SET ' . implode(', ', $sets) . ', updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute($vals);
        rrhh_audit_diff($pdo, $id, $anterior, $campos, $usuario['name']);
    } else {
        $cols = array_keys($campos);
        $pdo->prepare('INSERT INTO rrhh_empleados (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')
            ->execute(array_values($campos));
        $id = (int)$pdo->lastInsertId();
        rrhh_audit($pdo, $id, 'empleado', '', 'creado', $usuario['name']);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'old' => $_POST, 'errors' => []];
}

$dest = 'router.php?view=rrhh_empleado_detalle&id=' . $id . '&saved=1';
if (!empty($_SERVER['HTTP_HX_REQUEST'])) {
    header('HX-Redirect: ' . $dest);
    return;
}
header('Location: ' . $dest);
exit;
