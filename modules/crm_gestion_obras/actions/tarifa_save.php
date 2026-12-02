<?php
/**
 * tarifa_save · UPSERT de tarifa por (material, proveedor) — la clave única de
 * go_tarifas. Es la fuente viva del motor de presupuestos (go_precio_material):
 *  · Si el precio CAMBIA → se registra en go_tarifa_historial (anterior/nuevo).
 *  · Si además SUBE >5% → go_notify (alerta de subida de tarifa).
 *  · preferido=1 es EXCLUSIVO por material: marca esta y desmarca el resto.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_tarifas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id      = (int)($_POST['id'] ?? 0);
$matId   = (int)($_POST['material_id'] ?? 0);
$provId  = (int)($_POST['proveedor_id'] ?? 0);
$precio  = go_dec($_POST['precio'] ?? '');
$errors  = [];
if ($matId <= 0 || !go_fetch('go_materiales', $matId))    $errors['material_id']  = 'Elige un material del catálogo.';
if ($provId <= 0 || !go_fetch('go_proveedores', $provId)) $errors['proveedor_id'] = 'Elige un proveedor.';
if ($precio === null || $precio < 0)                      $errors['precio']       = 'Indica un precio válido (≥ 0).';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

$precio = round((float)$precio, 2);
$unidad = (string)($_POST['unidad'] ?? 'ud');
if (!isset(go_unidades()[$unidad])) $unidad = 'ud';
$preferido = !empty($_POST['preferido']) ? 1 : 0;

try {
    // UPSERT por (material, proveedor): el id del form es informativo, manda la clave única
    $st = $pdo->prepare('SELECT * FROM go_tarifas WHERE material_id = ? AND proveedor_id = ? LIMIT 1');
    $st->execute([$matId, $provId]);
    $existente = $st->fetch(PDO::FETCH_ASSOC);

    $subida = null;
    if ($existente) {
        $tarifaId = (int)$existente['id'];
        $anterior = (float)$existente['precio'];
        $cambia   = abs($anterior - $precio) > 0.0001;
        if ($cambia) {
            // Historial de precios: SIEMPRE que cambie el precio
            $pdo->prepare('INSERT INTO go_tarifa_historial (tarifa_id, precio_anterior, precio_nuevo, fecha) VALUES (?,?,?,?)')
                ->execute([$tarifaId, $anterior, $precio, date('Y-m-d H:i:s')]);
            if ($anterior > 0) $subida = (($precio - $anterior) / $anterior) * 100;
            $pdo->prepare("UPDATE go_tarifas SET precio = ?, unidad = ?, fecha_actualizacion = " . go_sql_now($pdo) . " WHERE id = ?")
                ->execute([$precio, $unidad, $tarifaId]);
            go_audit('compras', 'go_tarifas', $tarifaId, 'precio', 'precio', $anterior, $precio);
        } else {
            $pdo->prepare('UPDATE go_tarifas SET unidad = ? WHERE id = ?')->execute([$unidad, $tarifaId]);
        }
    } else {
        $pdo->prepare("INSERT INTO go_tarifas (material_id, proveedor_id, precio, unidad, preferido, fecha_actualizacion) VALUES (?,?,?,?,0, " . go_sql_now($pdo) . ")")
            ->execute([$matId, $provId, $precio, $unidad]);
        $tarifaId = (int)$pdo->lastInsertId();
        go_audit('compras', 'go_tarifas', $tarifaId, 'crear');
    }

    // Preferido exclusivo por material
    if ($preferido) {
        $pdo->prepare('UPDATE go_tarifas SET preferido = 0 WHERE material_id = ?')->execute([$matId]);
        $pdo->prepare('UPDATE go_tarifas SET preferido = 1 WHERE id = ?')->execute([$tarifaId]);
    } elseif ($existente && (int)$existente['preferido'] === 1) {
        $pdo->prepare('UPDATE go_tarifas SET preferido = 0 WHERE id = ?')->execute([$tarifaId]);
    }

    // Alerta de subida >5% (afecta a los presupuestos que consolidan en vivo)
    if ($subida !== null && $subida > 5) {
        $mat  = go_fetch('go_materiales', $matId);
        $prov = go_fetch('go_proveedores', $provId);
        go_notify(go_current_user_id(), 'tarifa_subida',
            'Subida de tarifa ' . go_pct($subida, 1) . ': ' . ($mat['nombre'] ?? ''),
            ($prov['nombre'] ?? 'Proveedor') . ' pasa de ' . go_money($existente['precio']) . ' a ' . go_money($precio)
            . '. Revisa los presupuestos en curso que usan este material.',
            'router.php?view=obras_comparador&mat=' . $matId);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

$msg = 'Tarifa guardada.';
if ($subida !== null && $subida > 5) $msg .= ' ⚠ Subida del ' . go_pct($subida, 1) . ': alerta generada.';
return ['ok' => true, 'id' => $tarifaId, 'msg' => $msg, 'type' => ($subida !== null && $subida > 5) ? 'warning' : 'success'];
