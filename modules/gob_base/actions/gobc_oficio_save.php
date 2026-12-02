<?php
/**
 * gobc_oficio_save · Crea o edita una categoría de oficio (gob_categorias):
 * nombre interno, etiqueta y coste/hora de convenio. El coste/hora REAL lo
 * recalcula el job de RRHH a partir de fichajes y no se edita a mano.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_base_action_bootstrap(__FILE__, ['gobc_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$pdo      = $GLOBALS['pdo'];
$id       = (int)($_POST['id'] ?? 0);
$nombre   = strtolower(trim((string)($_POST['nombre'] ?? '')));
$label    = trim((string)($_POST['label'] ?? ''));
$convenio = gob_dec($_POST['coste_hora_convenio'] ?? null);

$errors = [];
if ($id <= 0 && ($nombre === '' || !preg_match('/^[a-z0-9_]{1,60}$/', $nombre))) {
    $errors['nombre'] = 'Nombre interno obligatorio: minúsculas, números y _ (ej. oficial_1a).';
}
if ($label === '') $errors['label'] = 'La etiqueta visible es obligatoria.';
if ($convenio === null || $convenio < 0 || $convenio > 500) {
    $errors['coste_hora_convenio'] = 'Coste/hora de convenio entre 0 y 500 €.';
}
if ($errors) return ['ok' => false, 'msg' => 'Revisa los campos marcados: no se ha guardado nada.', 'type' => 'error', 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $prev = gob_fetch('gob_categorias', $id);
        if (!$prev) return ['ok' => false, 'msg' => 'La categoría no existe.', 'type' => 'error'];
        $pdo->prepare('UPDATE gob_categorias SET label = ?, coste_hora_convenio = ? WHERE id = ?')
            ->execute([$label, $convenio, $id]);
        gob_audit('config', 'gob_categorias', $id, 'editar', 'convenio', $prev['coste_hora_convenio'], $convenio);
    } else {
        $st = $pdo->prepare('SELECT id FROM gob_categorias WHERE nombre = ?');
        $st->execute([$nombre]);
        if ((int)$st->fetchColumn()) {
            return ['ok' => false, 'msg' => 'Ya existe una categoría con ese nombre interno.', 'type' => 'error', 'errors' => ['nombre' => 'Ya existe una categoría con ese nombre interno.'], 'old' => $_POST];
        }
        $pdo->prepare('INSERT INTO gob_categorias (nombre, label, coste_hora_convenio, coste_hora_real) VALUES (?,?,?,NULL)')
            ->execute([$nombre, $label, $convenio]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('config', 'gob_categorias', $id, 'crear', null, null, $nombre);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Oficio «' . $label . '» guardado. El motor de presupuestos y RRHH ya lo usan.', 'type' => 'success'];
