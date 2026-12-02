<?php
/**
 * RRHH · Guarda los datos laborales ampliados de un trabajador (hue_rrhh_fichas, 1:1 con hue_trabajadores):
 * DNI, nº SS, nacimiento, puesto, línea (solo aplica a no técnicos), contrato, jornada, fin de contrato,
 * fin de prueba, baja. POST: trabajador_id + campos. Upsert portable (SELECT → UPDATE/INSERT).
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['hue_rrhh.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/hue_admin.php';
if (!$pdo instanceof PDO || !hue_admin_schema_ready($pdo)) {
    return hue_admin_err('El esquema de Administración no está instalado.');
}

$tid = (int) ($_POST['trabajador_id'] ?? 0);
$trab = hue_admin_trabajador($pdo, $tid);
if (!$trab) {
    return hue_admin_err('Selecciona un trabajador.', ['trabajador_id' => 'Selecciona un trabajador.']);
}
$errors = [];
$fechas = [];
foreach (['fecha_nacimiento' => 'Nacimiento', 'fecha_fin_contrato' => 'Fin de contrato', 'fecha_fin_prueba' => 'Fin de prueba', 'fecha_baja' => 'Baja'] as $k => $lbl) {
    $txt = trim((string) ($_POST[$k] ?? ''));
    $fechas[$k] = $txt === '' ? null : hue_admin_fecha($txt);
    if ($txt !== '' && $fechas[$k] === null) {
        $errors[$k] = 'Fecha no válida (' . $lbl . ').';
    }
}
$dni = strtoupper(trim((string) ($_POST['dni'] ?? '')));
if ($dni !== '' && !preg_match('/^[A-Z0-9][A-Z0-9 .\-]{4,18}$/', $dni)) {
    $errors['dni'] = 'DNI/NIE no válido.';
}
$tipo = (string) ($_POST['tipo_contrato'] ?? 'indefinido');
if (!isset(hue_admin_tipos_contrato()[$tipo])) {
    $tipo = 'otro';
}
$jornada = (string) ($_POST['jornada'] ?? 'completa');
if (!isset(hue_admin_jornadas()[$jornada])) {
    $jornada = 'completa';
}
$linea = (string) ($_POST['linea'] ?? '');
if (!isset(hue_admin_lineas()[$linea])) {
    $linea = '';
}
if ($errors) {
    return hue_admin_err('Revisa los campos marcados.', $errors);
}
$d = [
    ':dni' => $dni ?: null, ':ss' => trim((string) ($_POST['num_ss'] ?? '')) ?: null, ':fn' => $fechas['fecha_nacimiento'],
    ':pu' => mb_substr(trim((string) ($_POST['puesto'] ?? '')), 0, 120) ?: null, ':li' => $linea ?: null, ':tc' => $tipo, ':jo' => $jornada,
    ':ffc' => $fechas['fecha_fin_contrato'], ':ffp' => $fechas['fecha_fin_prueba'], ':fb' => $fechas['fecha_baja'],
    ':mb' => mb_substr(trim((string) ($_POST['motivo_baja'] ?? '')), 0, 190) ?: null, ':no' => trim((string) ($_POST['notas'] ?? '')) ?: null,
    ':ub' => tec_user_id() ?: null, ':ua' => tec_now(), ':t' => $tid,
];
try {
    $st = $pdo->prepare('SELECT id FROM hue_rrhh_fichas WHERE trabajador_id = :t');
    $st->execute([':t' => $tid]);
    if ($st->fetchColumn()) {
        $pdo->prepare('UPDATE hue_rrhh_fichas SET dni = :dni, num_ss = :ss, fecha_nacimiento = :fn, puesto = :pu, linea = :li, tipo_contrato = :tc, jornada = :jo,
            fecha_fin_contrato = :ffc, fecha_fin_prueba = :ffp, fecha_baja = :fb, motivo_baja = :mb, notas = :no, updated_by = :ub, updated_at = :ua WHERE trabajador_id = :t')
            ->execute($d);
    } else {
        $d[':ca'] = $d[':ua'];
        $pdo->prepare('INSERT INTO hue_rrhh_fichas (trabajador_id, dni, num_ss, fecha_nacimiento, puesto, linea, tipo_contrato, jornada, fecha_fin_contrato, fecha_fin_prueba,
            fecha_baja, motivo_baja, notas, updated_by, created_at, updated_at) VALUES (:t, :dni, :ss, :fn, :pu, :li, :tc, :jo, :ffc, :ffp, :fb, :mb, :no, :ub, :ca, :ua)')
            ->execute($d);
    }
} catch (Throwable $e) {
    return hue_admin_err('No se pudo guardar la ficha: ' . $e->getMessage());
}
return hue_admin_ok('Datos laborales de ' . $trab['nombre'] . ' guardados.');
