<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$visible = $_POST['visible'] ?? [];
if (!is_array($visible)) $visible = [];
$visible = array_values(array_filter(array_map('strval', $visible)));

try {
    $pdo->beginTransaction();
    // Set all to invisible…
    $pdo->exec('UPDATE mod_docuinmo_sections SET visible = 0');
    // …except 'datos' (locked system base) and the user-checked ones
    $allowed = array_unique(array_merge($visible, ['datos']));
    if ($allowed) {
        $placeholders = implode(',', array_fill(0, count($allowed), '?'));
        $st = $pdo->prepare("UPDATE mod_docuinmo_sections SET visible = 1 WHERE slug IN ($placeholders)");
        $st->execute($allowed);
    }
    $pdo->commit();
    return ['ok' => true, 'message' => 'Visibilidad de secciones actualizada.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'No se pudo guardar la visibilidad.'];
}
