<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_perfil.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$id       = (int)($_POST['id'] ?? 0);
$nombre   = trim($_POST['nombre'] ?? '');
$apellidos = trim($_POST['apellidos'] ?? '');
$dniNie   = trim($_POST['dni_nie'] ?? '');
$fechaNac = trim($_POST['fecha_nacimiento'] ?? '');
$nac      = trim($_POST['nacionalidad'] ?? '');
$dir      = trim($_POST['direccion'] ?? '');
$tel      = trim($_POST['telefono'] ?? '');
$email    = trim($_POST['email_personal'] ?? '');
$emailCorp = trim($_POST['email_corporativo'] ?? '');
$foto     = trim($_POST['foto_url'] ?? '');
$cargo    = trim($_POST['cargo'] ?? '');
$depart   = trim($_POST['departamento'] ?? '');
$espec    = trim($_POST['especializacion'] ?? '');
$codigo   = trim($_POST['codigo_interno'] ?? '');
$tipo     = trim($_POST['tipo'] ?? '');
$zona     = trim($_POST['zona_geografica'] ?? '');
$fechaAlta = trim($_POST['fecha_alta'] ?? '');
$estado   = trim($_POST['estado'] ?? '');

if ($id <= 0)       return ['ok' => false, 'error' => 'ID de colaborador no válido.'];
if ($nombre === '') return ['ok' => false, 'error' => 'El nombre es obligatorio.'];
if ($cargo === '')  return ['ok' => false, 'error' => 'El cargo es obligatorio.'];
if ($tel === '')    return ['ok' => false, 'error' => 'El teléfono es obligatorio.'];
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'Email personal no válido.'];
if ($fechaAlta === '') return ['ok' => false, 'error' => 'La fecha de alta es obligatoria.'];

// Dynamic validation from col_tipos and col_estados
$tiposSlugs   = [];
$estadosSlugs = [];
try {
    $st = $pdo->query('SELECT slug FROM col_tipos ORDER BY orden ASC');
    $tiposSlugs = $st->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    $tiposSlugs = ['comercial','freelance','empleado','proveedor','socio'];
}
try {
    $st = $pdo->query('SELECT slug FROM col_estados ORDER BY orden ASC');
    $estadosSlugs = $st->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    $estadosSlugs = ['activo','inactivo','baja','suspendido'];
}

if (!in_array($tipo, $tiposSlugs, true))    return ['ok' => false, 'error' => 'Tipo no válido.'];
if (!in_array($estado, $estadosSlugs, true)) return ['ok' => false, 'error' => 'Estado no válido.'];

try {
    $st = $pdo->prepare('
        UPDATE col_colaboradores SET
            nombre=?, apellidos=?, dni_nie=?, fecha_nacimiento=?, nacionalidad=?, direccion=?,
            telefono=?, email_personal=?, email_corporativo=?, foto_url=?, cargo=?, departamento=?,
            especializacion=?, codigo_interno=?, tipo=?, zona_geografica=?, fecha_alta=?, estado=?
        WHERE id=?
    ');
    $st->execute([
        mb_substr($nombre, 0, 100),
        $apellidos !== '' ? mb_substr($apellidos, 0, 150) : null,
        $dniNie !== '' ? mb_substr($dniNie, 0, 20) : null,
        $fechaNac !== '' ? $fechaNac : null,
        $nac !== '' ? mb_substr($nac, 0, 60) : null,
        $dir !== '' ? mb_substr($dir, 0, 300) : null,
        mb_substr($tel, 0, 30),
        mb_substr($email, 0, 120),
        $emailCorp !== '' && filter_var($emailCorp, FILTER_VALIDATE_EMAIL) ? mb_substr($emailCorp, 0, 120) : null,
        $foto !== '' ? mb_substr($foto, 0, 500) : null,
        mb_substr($cargo, 0, 150),
        $depart !== '' ? mb_substr($depart, 0, 100) : null,
        $espec !== '' ? $espec : null,
        $codigo !== '' ? mb_substr($codigo, 0, 50) : null,
        $tipo,
        $zona !== '' ? mb_substr($zona, 0, 100) : null,
        $fechaAlta,
        $estado,
        $id,
    ]);
    return ['ok' => true, 'message' => 'Datos del colaborador actualizados.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al actualizar el colaborador.'];
}
