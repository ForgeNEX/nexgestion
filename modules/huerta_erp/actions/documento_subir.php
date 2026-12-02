<?php
/**
 * RRHH · Sube un documento a la ficha del trabajador (contrato, nómina, DNI, certificado, PRL, otro).
 * POST multipart: trabajador_id, tipo, nombre?, periodo? (AAAA-MM, nóminas), fecha_caducidad?, notas?, fichero `documento`.
 * Se guarda con tec_guardar_subida() en el área 'rrhh' (fuera del paquete) y se sirve por documento_ver.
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
$tipo = (string) ($_POST['tipo'] ?? 'otro');
$nombre = trim((string) ($_POST['nombre'] ?? ''));
$periodoTxt = trim((string) ($_POST['periodo'] ?? ''));
$cadTxt = trim((string) ($_POST['fecha_caducidad'] ?? ''));
$notas = trim((string) ($_POST['notas'] ?? ''));

$errors = [];
$trab = hue_admin_trabajador($pdo, $tid);
if (!$trab) {
    $errors['trabajador_id'] = 'Selecciona un trabajador.';
}
if (!isset(hue_admin_tipos_documento()[$tipo])) {
    $tipo = 'otro';
}
$periodo = $periodoTxt === '' ? null : hue_admin_periodo($periodoTxt);
if ($periodoTxt !== '' && $periodo === null) {
    $errors['periodo'] = 'El periodo debe tener formato AAAA-MM.';
}
$cad = $cadTxt === '' ? null : hue_admin_fecha($cadTxt);
if ($cadTxt !== '' && $cad === null) {
    $errors['fecha_caducidad'] = 'Fecha de caducidad no válida.';
}
if (empty($_FILES['documento']) || (int) ($_FILES['documento']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
    $errors['documento'] = 'Selecciona un fichero.';
}
if ($errors) {
    return hue_admin_err('Revisa los campos marcados.', $errors);
}

try {
    $up = tec_guardar_subida($_FILES['documento'], 'rrhh', hue_admin_mimes_documento());
} catch (Throwable $e) {
    return hue_admin_err($e->getMessage(), ['documento' => $e->getMessage()]);
}
if ($nombre === '') {
    $nombre = (string) pathinfo((string) $up['nombre'], PATHINFO_FILENAME) ?: hue_admin_tipos_documento()[$tipo]['label'];
}
$abs = tec_ruta_subida('rrhh', $up['ruta']);
try {
    $pdo->prepare('INSERT INTO hue_rrhh_documentos (trabajador_id, tipo, nombre, ruta, fichero, mime, size_bytes, periodo, fecha_caducidad, notas, subido_por, created_at)
        VALUES (:t, :ti, :n, :r, :f, :m, :sz, :p, :c, :no, :u, :ca)')
        ->execute([':t' => $tid, ':ti' => $tipo, ':n' => mb_substr($nombre, 0, 190), ':r' => $up['ruta'], ':f' => $up['nombre'], ':m' => $up['mime'],
            ':sz' => $abs ? (int) filesize($abs) : 0, ':p' => $periodo, ':c' => $cad, ':no' => $notas !== '' ? $notas : null,
            ':u' => tec_user_id() ?: null, ':ca' => tec_now()]);
} catch (Throwable $e) {
    if ($abs) {
        @unlink($abs);
    }
    return hue_admin_err('No se pudo guardar el documento: ' . $e->getMessage());
}
return hue_admin_ok('Documento «' . $nombre . '» subido a la ficha de ' . $trab['nombre'] . '.', ['id' => (int) $pdo->lastInsertId()]);
