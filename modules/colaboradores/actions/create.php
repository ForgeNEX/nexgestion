<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_panel.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$nombre   = trim($_POST['nombre'] ?? '');
$apellidos = trim($_POST['apellidos'] ?? '');
$cargo    = trim($_POST['cargo'] ?? '');
$telefono = trim($_POST['telefono'] ?? '');
$email    = trim($_POST['email_personal'] ?? '');
$fechaAlta = trim($_POST['fecha_alta'] ?? '');
$tipo     = trim($_POST['tipo'] ?? '');
$estado   = trim($_POST['estado'] ?? 'activo');
$zona     = trim($_POST['zona_geografica'] ?? '');

if ($nombre === '') return ['ok' => false, 'error' => 'El nombre es obligatorio.'];
if ($cargo === '')  return ['ok' => false, 'error' => 'El cargo es obligatorio.'];
if ($telefono === '') return ['ok' => false, 'error' => 'El teléfono es obligatorio.'];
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

if (!in_array($tipo, $tiposSlugs, true))    return ['ok' => false, 'error' => 'Tipo de colaborador no válido.'];
if (!in_array($estado, $estadosSlugs, true)) $estado = $estadosSlugs[0] ?? 'activo';

try {
    $st = $pdo->prepare('INSERT INTO col_colaboradores (nombre, apellidos, cargo, telefono, email_personal, fecha_alta, tipo, estado, zona_geografica, created_by_user_id) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $st->execute([
        mb_substr($nombre, 0, 100),
        mb_substr($apellidos, 0, 150) ?: null,
        mb_substr($cargo, 0, 150),
        mb_substr($telefono, 0, 30),
        mb_substr($email, 0, 120),
        $fechaAlta,
        $tipo,
        $estado,
        $zona !== '' ? mb_substr($zona, 0, 100) : null,
        $_SESSION['user_id'] ?? null,
    ]);
    return ['ok' => true, 'message' => 'Colaborador creado correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al crear el colaborador.'];
}
