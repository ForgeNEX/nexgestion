<?php
/**
 * gobi_mercado_save · Alta/edición de un registro del radar de mercado
 * (gob_mercado): región, zona, precio €/m², tendencia % y demanda.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_ia_action_bootstrap(__FILE__, ['gobi_ia_paneles.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$pdo    = $GLOBALS['pdo'];
$id     = (int)($_POST['id'] ?? 0);
$region = trim((string)($_POST['region'] ?? ''));
$zona   = trim((string)($_POST['zona'] ?? ''));
$precio = gob_dec($_POST['precio_m2'] ?? null);
$tend   = gob_dec($_POST['tendencia_pct'] ?? null) ?? 0.0;
$dem    = (string)($_POST['demanda'] ?? 'media');
$fecha  = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');

$errors = [];
if ($region === '') $errors['region'] = 'La región es obligatoria (ej. Andalucía).';
if ($zona === '') $errors['zona'] = 'La zona es obligatoria (ej. Sevilla capital).';
if ($precio === null || $precio < 0) $errors['precio_m2'] = 'Indica el precio medio €/m².';
if (!isset(gobi_demandas_mercado()[$dem])) $errors['demanda'] = 'Demanda no válida.';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) $errors['fecha'] = 'Fecha no válida.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        if (!gob_fetch('gob_mercado', $id)) return ['ok' => false, 'msg' => 'El registro no existe.', 'type' => 'error'];
        $pdo->prepare('UPDATE gob_mercado SET region = ?, zona = ?, precio_m2 = ?, tendencia_pct = ?, demanda = ?, fecha = ? WHERE id = ?')
            ->execute([$region, $zona, round((float)$precio, 2), round((float)$tend, 2), $dem, $fecha, $id]);
        gob_audit('ia', 'gob_mercado', $id, 'editar', 'zona', null, $zona);
    } else {
        $pdo->prepare('INSERT INTO gob_mercado (region, zona, precio_m2, tendencia_pct, demanda, fecha) VALUES (?,?,?,?,?,?)')
            ->execute([$region, $zona, round((float)$precio, 2), round((float)$tend, 2), $dem, $fecha]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('ia', 'gob_mercado', $id, 'crear', null, null, $zona);
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar el registro de mercado: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Registro de mercado «' . $zona . '» guardado.', 'type' => 'success'];
