<?php
/** banco_save · Crea o edita una partida del banco de precios (hue_precios). */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_banco_precios.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$codigo = trim((string)($_POST['codigo'] ?? ''));
$desc   = trim((string)($_POST['descripcion'] ?? ''));
$unidad = (string)($_POST['unidad'] ?? 'ud'); if (!isset(hue_unidades()[$unidad])) $unidad = 'ud';
$precio = (float)(hue_dec($_POST['precio_base'] ?? '0') ?? 0);
$fuente = (string)($_POST['fuente'] ?? 'propio'); if (!isset(hue_fuentes_banco()[$fuente])) $fuente = 'propio';

$errors = [];
if ($codigo === '') $errors['codigo'] = 'El código es obligatorio.';
if ($desc === '')   $errors['descripcion'] = 'La descripción es obligatoria.';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare("UPDATE hue_precios SET codigo=?, descripcion=?, unidad=?, precio_base=?, fuente=?, updated_at=" . hue_sql_now($pdo) . " WHERE id=?")
            ->execute([$codigo, $desc, $unidad, $precio, $fuente, $id]);
        hue_audit('presupuestos', 'hue_precios', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO hue_precios (codigo, descripcion, unidad, precio_base, fuente) VALUES (?,?,?,?,?)')
            ->execute([$codigo, $desc, $unidad, $precio, $fuente]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('presupuestos', 'hue_precios', $id, 'crear', null, null, $codigo);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Partida ' . $codigo . ' guardada en el banco.', 'type' => 'success'];
