<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$provId  = (int)($_POST['proveedor_id'] ?? 0);
$titulo  = trim($_POST['titulo'] ?? '');
$desc    = trim($_POST['descripcion'] ?? '');
$estado  = trim($_POST['estado'] ?? 'abierta');
$fecha   = trim($_POST['fecha_apertura'] ?? '');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) $fecha = date('Y-m-d');
if ($provId <= 0)   return ['ok' => false, 'error' => 'ID no válido.'];
if ($titulo === '') return ['ok' => false, 'error' => 'El título es obligatorio.'];
$estadosValidos = ['abierta', 'en_gestion', 'escalada', 'resuelta', 'cerrada'];
if (!in_array($estado, $estadosValidos, true)) $estado = 'abierta';
try {
    $pdo->prepare('INSERT INTO prov_incidencias (proveedor_id, titulo, descripcion, estado, fecha_apertura, usuario_id) VALUES (?,?,?,?,?,?)')
        ->execute([$provId, mb_substr($titulo, 0, 200), $desc !== '' ? $desc : null, $estado, $fecha, ((int)($GLOBALS['current_user_id'] ?? 0) ?: null)]);

    if ($estado === 'escalada' && function_exists('core_notify')) {
        try {
            $st = $pdo->prepare('SELECT created_by, nombre FROM prov_proveedores WHERE id = ?');
            $st->execute([$provId]);
            $prov = $st->fetch(PDO::FETCH_ASSOC);
            $destino = (int)($prov['created_by'] ?? 0);
            if ($prov && $destino > 0 && $destino !== ((int)($GLOBALS['current_user_id'] ?? 0) ?: null)) {
                core_notify($destino, 'Incidencia escalada con el proveedor ' . $prov['nombre'] . ': ' . mb_substr($titulo, 0, 80), 'warning',
                    'router.php?view=proveedores_perfil&id=' . $provId . '&tab=evaluacion',
                    ['module' => 'proveedores', 'entity_type' => 'incidencia', 'entity_id' => $provId]);
            }
        } catch (Throwable $e) {}
    }

    return ['ok' => true, 'message' => 'Incidencia registrada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al registrar la incidencia.'];
}
