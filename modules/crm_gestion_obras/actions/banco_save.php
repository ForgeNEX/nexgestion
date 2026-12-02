<?php
/** banco_save · Crea o edita una partida del banco de precios (go_precios). */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_banco_precios.editar'], ['POST']);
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
$unidad = (string)($_POST['unidad'] ?? 'ud'); if (!isset(go_unidades()[$unidad])) $unidad = 'ud';
$precio = (float)(go_dec($_POST['precio_base'] ?? '0') ?? 0);
$fuente = (string)($_POST['fuente'] ?? 'propio'); if (!isset(go_fuentes_banco()[$fuente])) $fuente = 'propio';

$errors = [];
if ($codigo === '') $errors['codigo'] = 'El código es obligatorio.';
if ($desc === '')   $errors['descripcion'] = 'La descripción es obligatoria.';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare("UPDATE go_precios SET codigo=?, descripcion=?, unidad=?, precio_base=?, fuente=?, updated_at=" . go_sql_now($pdo) . " WHERE id=?")
            ->execute([$codigo, $desc, $unidad, $precio, $fuente, $id]);
        go_audit('presupuestos', 'go_precios', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO go_precios (codigo, descripcion, unidad, precio_base, fuente) VALUES (?,?,?,?,?)')
            ->execute([$codigo, $desc, $unidad, $precio, $fuente]);
        $id = (int)$pdo->lastInsertId();
        go_audit('presupuestos', 'go_precios', $id, 'crear', null, null, $codigo);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Partida ' . $codigo . ' guardada en el banco.', 'type' => 'success'];
