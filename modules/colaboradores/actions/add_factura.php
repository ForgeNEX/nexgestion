<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_perfil.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$colaboradorId = (int)($_POST['colaborador_id'] ?? 0);
$numFactura    = trim($_POST['num_factura'] ?? '');
$fecha         = trim($_POST['fecha'] ?? '');
$importe       = (float)str_replace(',', '.', $_POST['importe'] ?? '0');
$estado        = trim($_POST['estado'] ?? 'pendiente');
$archivoUrl    = trim($_POST['archivo_url'] ?? '');

$estadosV = ['pendiente','pagada','vencida'];

if ($colaboradorId <= 0) return ['ok' => false, 'error' => 'ID de colaborador no válido.'];
if ($numFactura === '')  return ['ok' => false, 'error' => 'El número de factura es obligatorio.'];
if ($fecha === '')       return ['ok' => false, 'error' => 'La fecha es obligatoria.'];
if ($importe <= 0)       return ['ok' => false, 'error' => 'El importe debe ser mayor que 0.'];
if (!in_array($estado, $estadosV, true)) $estado = 'pendiente';

try {
    $st = $pdo->prepare('INSERT INTO col_facturas (colaborador_id, num_factura, fecha, importe, estado, archivo_url) VALUES (?,?,?,?,?,?)');
    $st->execute([
        $colaboradorId,
        mb_substr($numFactura, 0, 60),
        $fecha,
        $importe,
        $estado,
        $archivoUrl !== '' ? mb_substr($archivoUrl, 0, 500) : null,
    ]);
    return ['ok' => true, 'message' => 'Factura registrada correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al registrar la factura.'];
}
