<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_perfil.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$colaboradorId = (int)($_POST['colaborador_id'] ?? 0);
$empresaId     = (int)($_POST['empresa_id'] ?? 0);
$nombre        = trim($_POST['nombre'] ?? '');

if ($colaboradorId <= 0) return ['ok' => false, 'error' => 'ID de colaborador no válido.'];
if ($nombre === '')      return ['ok' => false, 'error' => 'El nombre de empresa es obligatorio.'];

$estadosValidos = ['activa','en_liquidacion','inactiva'];
$estado = in_array($_POST['estado'] ?? '', $estadosValidos, true) ? $_POST['estado'] : 'activa';

$fields = [
    'nombre'           => mb_substr($nombre, 0, 200),
    'cif'              => mb_substr(trim($_POST['cif'] ?? ''), 0, 30) ?: null,
    'razon_social'     => mb_substr(trim($_POST['razon_social'] ?? ''), 0, 200) ?: null,
    'domicilio_fiscal' => mb_substr(trim($_POST['domicilio_fiscal'] ?? ''), 0, 300) ?: null,
    'telefono'         => mb_substr(trim($_POST['telefono'] ?? ''), 0, 30) ?: null,
    'email'            => mb_substr(trim($_POST['email'] ?? ''), 0, 120) ?: null,
    'web'              => mb_substr(trim($_POST['web'] ?? ''), 0, 200) ?: null,
    'sector'           => mb_substr(trim($_POST['sector'] ?? ''), 0, 100) ?: null,
    'num_empleados'    => ($_POST['num_empleados'] ?? '') !== '' ? (int)$_POST['num_empleados'] : null,
    'persona_contacto' => mb_substr(trim($_POST['persona_contacto'] ?? ''), 0, 150) ?: null,
    'estado'           => $estado,
];

try {
    if ($empresaId > 0) {
        $set = implode(', ', array_map(fn($k) => "{$k} = ?", array_keys($fields)));
        $st  = $pdo->prepare("UPDATE col_empresas SET {$set} WHERE id = ?");
        $st->execute([...array_values($fields), $empresaId]);
    } else {
        $cols = implode(', ', array_keys($fields));
        $phs  = implode(', ', array_fill(0, count($fields), '?'));
        $st   = $pdo->prepare("INSERT INTO col_empresas ({$cols}) VALUES ({$phs})");
        $st->execute(array_values($fields));
        $empresaId = (int)$pdo->lastInsertId();
        // Vincular al colaborador
        $st2 = $pdo->prepare('UPDATE col_colaboradores SET empresa_id = ? WHERE id = ?');
        $st2->execute([$empresaId, $colaboradorId]);
    }
    return ['ok' => true, 'message' => 'Datos de empresa guardados.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar la empresa.'];
}
