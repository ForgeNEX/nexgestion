<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_perfil.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$colaboradorId = (int)($_POST['colaborador_id'] ?? 0);
$tipo          = trim($_POST['tipo'] ?? '');
$fechaInicio   = trim($_POST['fecha_inicio'] ?? '');
$fechaFin      = trim($_POST['fecha_fin'] ?? '');
$estado        = trim($_POST['estado'] ?? 'pendiente_firma');
$archivoUrl    = trim($_POST['archivo_url'] ?? '');
$notas         = trim($_POST['notas'] ?? '');

$tiposV   = ['laboral','mercantil','nda','colaboracion','autonomo'];
$estadosV = ['activo','vencido','pendiente_firma','terminado'];

if ($colaboradorId <= 0) return ['ok' => false, 'error' => 'ID de colaborador no válido.'];
if (!in_array($tipo, $tiposV, true)) return ['ok' => false, 'error' => 'Tipo de contrato no válido.'];
if ($fechaInicio === '') return ['ok' => false, 'error' => 'La fecha de inicio es obligatoria.'];
if ($fechaFin !== '' && $fechaFin < $fechaInicio) return ['ok' => false, 'error' => 'La fecha de fin debe ser posterior a la fecha de inicio.'];
if (!in_array($estado, $estadosV, true)) $estado = 'pendiente_firma';

try {
    $st = $pdo->prepare('INSERT INTO col_contratos (colaborador_id, tipo, fecha_inicio, fecha_fin, estado, archivo_url, notas, created_by_user_id) VALUES (?,?,?,?,?,?,?,?)');
    $st->execute([
        $colaboradorId,
        $tipo,
        $fechaInicio,
        $fechaFin !== '' ? $fechaFin : null,
        $estado,
        $archivoUrl !== '' ? mb_substr($archivoUrl, 0, 500) : null,
        $notas !== '' ? $notas : null,
        $_SESSION['user_id'] ?? null,
    ]);
    return ['ok' => true, 'message' => 'Contrato añadido correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar el contrato.'];
}
