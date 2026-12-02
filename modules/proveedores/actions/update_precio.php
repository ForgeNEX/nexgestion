<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar', 'proveedores_productos.editar'], ['POST']);
if (!$guard['ok']) return $guard;
$ppId        = (int)($_POST['pp_id'] ?? 0);
$nuevoPrecio = (float)str_replace(',', '.', trim($_POST['nuevo_precio'] ?? ''));

if ($ppId <= 0)        return ['ok' => false, 'error' => 'ID de producto no válido.'];
if ($nuevoPrecio < 0)  return ['ok' => false, 'error' => 'El precio no puede ser negativo.'];

// Obtener precio y moneda actuales
$precioAnterior = null;
$moneda         = 'EUR';
try {
    $__st = $pdo->prepare('SELECT precio_compra, moneda FROM prov_proveedor_producto WHERE id = ?');
    $__st->execute([$ppId]);
    $__row = $__st->fetch(PDO::FETCH_ASSOC);
    if (!$__row) return ['ok' => false, 'error' => 'Producto no encontrado.'];
    $precioAnterior = $__row['precio_compra'] !== null ? (float)$__row['precio_compra'] : null;
    $moneda         = $__row['moneda'] ?: 'EUR';
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al obtener el precio actual.'];
}

// Sin cambio real de precio: no ensuciar el historial
if ($precioAnterior !== null && abs($nuevoPrecio - $precioAnterior) < 0.00001) {
    return ['ok' => true, 'message' => 'El precio no ha cambiado: no se registra en el historial.'];
}

// Obtener nombre de usuario
$userId        = (int)($_SESSION['user_id'] ?? 0);
$usuarioNombre = '';
try {
    $__st = $pdo->prepare('SELECT nombre FROM usuarios WHERE id = ? LIMIT 1');
    $__st->execute([$userId]);
    $__nom = $__st->fetchColumn();
    if ($__nom) $usuarioNombre = (string)$__nom;
} catch (Throwable $e) {}
if ($usuarioNombre === '' && $userId > 0) $usuarioNombre = 'Usuario #' . $userId;
if ($usuarioNombre === '') $usuarioNombre = 'Sistema';

// Comprobar umbral de alerta y generar notificación interna si procede
try {
    $__st = $pdo->query("SELECT valor FROM prov_module_settings WHERE clave='hist_alerta_umbral' LIMIT 1");
    $__umbral = (float)($__st ? $__st->fetchColumn() : 0);
    if ($__umbral > 0 && $precioAnterior !== null && $precioAnterior > 0) {
        $__variacion = abs($nuevoPrecio - $precioAnterior) / $precioAnterior * 100;
        if ($__variacion >= $__umbral) {
            // Intentar registrar notificación interna si existe la tabla
            $__dir = $nuevoPrecio > $precioAnterior ? 'subida' : 'bajada';
            $__msg = sprintf('Alerta de precio: variación del %.1f%% (%s) en producto pp_id=%d. Nuevo precio: %.2f %s.', $__variacion, $__dir, $ppId, $nuevoPrecio, $moneda);
            try {
                $pdo->prepare('INSERT INTO notificaciones (tipo, mensaje, leida, created_at) VALUES (?,?,0,?)')
                    ->execute(['alerta_precio', $__msg, date('Y-m-d H:i:s')]);
            } catch (Throwable $e) {}
        }
    }
} catch (Throwable $e) {}

// Actualización atómica: precio + historial
try {
    $pdo->beginTransaction();

    $pdo->prepare('UPDATE prov_proveedor_producto SET precio_compra = ?, ultima_actualizacion_precio = ? WHERE id = ?')
        ->execute([$nuevoPrecio, date('Y-m-d H:i:s'), $ppId]);

    $pdo->prepare('INSERT INTO prov_historial_precios (proveedor_producto_id, precio, precio_anterior, moneda, fecha_registro, fecha_cambio, usuario_id, usuario_nombre) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$ppId, $nuevoPrecio, $precioAnterior, $moneda, date('Y-m-d'), date('Y-m-d H:i:s'), $userId ?: null, $usuarioNombre]);

    $pdo->commit();
    return ['ok' => true, 'message' => 'Precio actualizado correctamente y registrado en el historial.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'Error al actualizar el precio. Por favor, inténtalo de nuevo.'];
}
