<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_perfil.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$colaboradorId = (int)($_POST['colaborador_id'] ?? 0);
if ($colaboradorId <= 0) return ['ok' => false, 'error' => 'ID de colaborador no válido.'];

$categoriasV = ['comercial','marketing','desarrollo','administracion','soporte','consultoria','operaciones','logistica'];
$accesoV     = ['sin_acceso','lectura','escritura','administrador'];
$tarifaV     = ['fijo','por_hora','por_proyecto','comision'];
$prioridadV  = ['alta','media','baja'];

$categoria  = in_array($_POST['categoria'] ?? '', $categoriasV, true) ? $_POST['categoria'] : null;
$acceso     = in_array($_POST['nivel_acceso_crm'] ?? '', $accesoV, true) ? $_POST['nivel_acceso_crm'] : 'sin_acceso';
$tipoTarifa = in_array($_POST['tipo_tarifa'] ?? '', $tarifaV, true) ? $_POST['tipo_tarifa'] : null;
$prioridad  = in_array($_POST['prioridad'] ?? '', $prioridadV, true) ? $_POST['prioridad'] : 'media';
$managerId  = ($_POST['manager_id'] ?? '') !== '' ? (int)$_POST['manager_id'] : null;
$comision   = ($_POST['comision_tarifa'] ?? '') !== '' ? (float)$_POST['comision_tarifa'] : null;
$rolProy    = mb_substr(trim($_POST['rol_proyecto'] ?? ''), 0, 200) ?: null;
$tags       = trim($_POST['especializacion_tags'] ?? '') ?: null;

try {
    $st = $pdo->prepare('SELECT id FROM col_rol_funciones WHERE colaborador_id = ?');
    $st->execute([$colaboradorId]);
    $exists = $st->fetchColumn();

    if ($exists) {
        $st = $pdo->prepare('UPDATE col_rol_funciones SET categoria=?, rol_proyecto=?, nivel_acceso_crm=?, manager_id=?, comision_tarifa=?, tipo_tarifa=?, especializacion_tags=?, prioridad=? WHERE colaborador_id=?');
        $st->execute([$categoria, $rolProy, $acceso, $managerId, $comision, $tipoTarifa, $tags, $prioridad, $colaboradorId]);
    } else {
        $st = $pdo->prepare('INSERT INTO col_rol_funciones (colaborador_id, categoria, rol_proyecto, nivel_acceso_crm, manager_id, comision_tarifa, tipo_tarifa, especializacion_tags, prioridad) VALUES (?,?,?,?,?,?,?,?,?)');
        $st->execute([$colaboradorId, $categoria, $rolProy, $acceso, $managerId, $comision, $tipoTarifa, $tags, $prioridad]);
    }
    return ['ok' => true, 'message' => 'Rol y función actualizados.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar el rol.'];
}
