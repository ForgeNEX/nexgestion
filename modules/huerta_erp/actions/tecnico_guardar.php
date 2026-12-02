<?php
/** Alta / edición de la ficha operativa de un técnico. POST. */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_tecnicos.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_tecnicos.php';

$in = static fn(string $k): string => trim((string) ($_POST[$k] ?? ''));
$id = (int) ($_POST['id'] ?? 0);
$previo = $id > 0 ? tec_tecnico($pdo, $id) : null;
if ($id > 0 && !$previo) {
    return ['ok' => false, 'error' => 'El técnico no existe.'];
}
$nombre = $in('nombre');
if ($nombre === '') {
    return ['ok' => false, 'error' => 'El nombre es obligatorio.'];
}
$email = $in('email');
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'El email no es válido.'];
}
$linea = $in('linea') ?: 'fibra';
if (!isset(tec_lineas()[$linea])) {
    return ['ok' => false, 'error' => 'Línea no válida.'];
}
$contrato = $in('tipo_contrato') ?: 'plantilla';
$modalidad = $in('modalidad_pago') ?: 'fijo';
if (!isset(tec_tipos_contrato()[$contrato]) || !isset(tec_modalidades_pago()[$modalidad])) {
    return ['ok' => false, 'error' => 'Tipo de contrato o modalidad de pago no válidos.'];
}
$estado = $in('estado') ?: (string) ($previo['estado'] ?? 'activo');
if (!isset(tec_estados_tecnico()[$estado])) {
    $estado = 'activo';
}
$gremiosIn = $_POST['gremios'] ?? [];
$gremios = array_values(array_intersect(array_keys(tec_gremios()), is_array($gremiosIn) ? array_map('strval', $gremiosIn) : explode(',', (string) $gremiosIn)));
$fechaAlta = tec_date($in('fecha_alta'));
$fechaBaja = tec_date($in('fecha_baja'));
if ($in('fecha_alta') !== '' && $fechaAlta === '') {
    return ['ok' => false, 'error' => 'La fecha de alta no es válida (dd/mm/aaaa).'];
}
if ($fechaAlta !== '' && $fechaBaja !== '' && $fechaBaja < $fechaAlta) {
    return ['ok' => false, 'error' => 'La fecha de baja no puede ser anterior a la de alta.'];
}
$userId = (int) ($_POST['user_id'] ?? 0);
if ($userId > 0) {
    if (!isset(tec_usuarios($pdo)[$userId])) {
        return ['ok' => false, 'error' => 'El usuario del CRM no existe.'];
    }
    $dup = $pdo->prepare("SELECT nombre, apellidos FROM tec_tecnicos WHERE user_id = :u AND id <> :id AND estado <> 'baja' LIMIT 1");
    $dup->execute([':u' => $userId, ':id' => $id]);
    if ($o = $dup->fetch(PDO::FETCH_ASSOC)) {
        return ['ok' => false, 'error' => 'Ese usuario del CRM ya está vinculado a ' . tec_tecnico_nombre($o) . '.'];
    }
}
$zonaId = (int) ($_POST['zona_id'] ?? 0);
if ($zonaId > 0 && !isset(tec_zonas($pdo, false)[$zonaId])) {
    $zonaId = 0;
}
$vehiculoId = (int) ($_POST['vehiculo_id'] ?? 0);
if ($vehiculoId > 0 && !isset(tec_tec_vehiculos($pdo)[$vehiculoId])) {
    return ['ok' => false, 'error' => 'La furgoneta no existe.'];
}
$codigo = mb_substr($in('codigo'), 0, 40);
if ($codigo === '' && $previo) {
    $codigo = (string) ($previo['codigo'] ?: sprintf('T%02d', $id));
}
if ($codigo !== '') {
    $dup = $pdo->prepare('SELECT COUNT(*) FROM tec_tecnicos WHERE codigo = :c AND id <> :id');
    $dup->execute([':c' => $codigo, ':id' => $id]);
    if ((int) $dup->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'Ya existe otro técnico con el código ' . $codigo . '.'];
    }
}
$obj = $in('objetivo_puntos_dia');
$d = [
    'codigo' => $codigo !== '' ? $codigo : null,
    'nombre' => mb_substr($nombre, 0, 120),
    'apellidos' => mb_substr($in('apellidos'), 0, 160) ?: null,
    'dni' => mb_strtoupper(mb_substr($in('dni'), 0, 20)) ?: null,
    'telefono' => mb_substr($in('telefono'), 0, 40) ?: null,
    'email' => $email !== '' ? mb_substr($email, 0, 160) : null,
    'user_id' => $userId > 0 ? $userId : null,
    'zona_id' => $zonaId > 0 ? $zonaId : null,
    'centro' => mb_substr($in('centro'), 0, 120) ?: null,
    'linea' => $linea,
    'gremios' => $gremios !== [] ? implode(',', $gremios) : null,
    'tipo_contrato' => $contrato,
    'modalidad_pago' => $modalidad,
    'coste_mensual_cents' => max(0, tec_cents($in('coste_mensual'))),
    'coste_hora_cents' => max(0, tec_cents($in('coste_hora'))),
    'objetivo_puntos_dia' => $obj !== '' ? max(0, tec_num($obj)) : null,
    'color' => tec_tec_color($in('color'), '#2563eb'),
    'fecha_alta' => $fechaAlta ?: ($previo ? ($previo['fecha_alta'] ?: null) : tec_today()),
    'fecha_baja' => $fechaBaja ?: null,
    'estado' => $estado,
    'notas' => mb_substr($in('notas'), 0, 4000) ?: null,
];
$trabId = (int) ($_POST['trabajador_id'] ?? 0);
$crearTrab = !empty($_POST['crear_trabajador']) && $trabId <= 0;
if ($trabId > 0 && !isset(tec_trabajadores($pdo)[$trabId])) {
    return ['ok' => false, 'error' => 'El trabajador de RRHH no existe.'];
}

$pdo->beginTransaction();
try {
    if ($crearTrab) {
        $trabId = tec_trabajador_crear($pdo, $d);
    }
    $d['trabajador_id'] = $trabId > 0 ? $trabId : null;
    $d['updated_at'] = tec_now();
    if ($previo) {
        $sets = [];
        $p = [':id' => $id];
        $i = 0;
        foreach ($d as $c => $v) {
            $sets[] = "$c = :v$i";
            $p[":v$i"] = $v;
            $i++;
        }
        $pdo->prepare('UPDATE tec_tecnicos SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($p);
    } else {
        $d['created_at'] = tec_now();
        $cols = array_keys($d);
        $ph = [];
        $p = [];
        foreach ($cols as $i => $c) {
            $ph[] = ":c$i";
            $p[":c$i"] = $d[$c];
        }
        $pdo->prepare('INSERT INTO tec_tecnicos (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $ph) . ')')->execute($p);
        $id = (int) $pdo->lastInsertId();
        if ($codigo === '') {
            $pdo->prepare('UPDATE tec_tecnicos SET codigo = :c WHERE id = :id')->execute([':c' => sprintf('T%02d', $id), ':id' => $id]);
        }
    }
    if (array_key_exists('vehiculo_id', $_POST) && $vehiculoId !== (int) ($previo['vehiculo_id'] ?? 0)) {
        tec_tec_asignar_vehiculo($pdo, $id, $vehiculoId > 0 ? $vehiculoId : null);
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('[huerta_erp] tecnico_guardar: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo guardar el técnico.'];
}
tec_log($pdo, 'tecnico', $id, $previo ? 'editar' : 'alta', tec_tecnico_nombre($d) . ($crearTrab ? ' · ficha de trabajador creada en RRHH' : ''), $id);
return ['ok' => true, 'message' => $previo ? 'Técnico actualizado.' : 'Técnico dado de alta.' . ($crearTrab ? ' Ficha de trabajador creada.' : ''), 'id' => $id];
