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
$id    = di_post_int('id');
$label = di_post_str('label');
$icon  = di_post_str('icon');
$orden = di_post_int('orden', 100);
if ($label === '') return ['ok' => false, 'error' => 'Nombre obligatorio.'];

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE mod_docuinmo_sections SET label=?, icon=?, orden=? WHERE id=?')
            ->execute([$label, $icon ?: null, $orden, $id]);
    } else {
        $slug = preg_replace('/[^a-z0-9_]+/', '_', strtolower($label));
        $slug = trim((string)$slug, '_');
        if ($slug === '') $slug = 'sec_' . time();
        $pdo->prepare('INSERT INTO mod_docuinmo_sections (slug, label, icon, orden, visible, is_system) VALUES (?,?,?,?,1,0)')
            ->execute([$slug, $label, $icon ?: null, $orden]);
    }
    return ['ok' => true, 'message' => 'Sección guardada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar la sección.'];
}
