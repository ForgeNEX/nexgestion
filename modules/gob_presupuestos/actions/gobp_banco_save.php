<?php
/** gobp_banco_save · Crea o edita una partida del banco de precios (gob_precios). */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_banco_precios.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$codigo = trim((string)($_POST['codigo'] ?? ''));
$desc   = trim((string)($_POST['descripcion'] ?? ''));
$unidad = (string)($_POST['unidad'] ?? 'ud'); if (!isset(gobp_unidades()[$unidad])) $unidad = 'ud';
$precio = (float)(gob_dec($_POST['precio_base'] ?? '0') ?? 0);
$fuente = (string)($_POST['fuente'] ?? 'propio'); if (!isset(gobp_fuentes_banco()[$fuente])) $fuente = 'propio';

$errors = [];
if ($codigo === '') $errors['codigo'] = 'El código es obligatorio.';
if ($desc === '')   $errors['descripcion'] = 'La descripción es obligatoria.';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $prev = gob_fetch('gob_precios', $id);
        $pdo->prepare("UPDATE gob_precios SET codigo=?, descripcion=?, unidad=?, precio_base=?, fuente=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?")
            ->execute([$codigo, $desc, $unidad, $precio, $fuente, $id]);
        if ($prev) gobp_historico_registrar($pdo, $id, (float)$prev['precio_base'], $precio, 'edicion');
        gob_audit('presupuestos', 'gob_precios', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO gob_precios (codigo, descripcion, unidad, precio_base, fuente) VALUES (?,?,?,?,?)')
            ->execute([$codigo, $desc, $unidad, $precio, $fuente]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('presupuestos', 'gob_precios', $id, 'crear', null, null, $codigo);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Partida ' . $codigo . ' guardada en el banco.', 'type' => 'success'];
