<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id    = (int)gpc_post('id', 0);
$name  = trim((string)gpc_post('name', ''));
$_GET['tab'] = 'followup_stages';
if ($name === '') return ['ok' => false, 'error' => 'Nombre requerido.'];
$color = (string)gpc_post('color', 'amber');
$order = (int)gpc_post('order_pos', 100);
$slug  = gpc_slugify($name);
try {
    if ($id > 0) {
        $pdo->prepare('UPDATE mod_gpc_followup_stages SET name = ?, slug = ?, color = ?, order_pos = ? WHERE id = ?')
            ->execute([$name, $slug, $color, $order, $id]);
        return ['ok' => true, 'message' => 'Etapa actualizada.'];
    }
    $pdo->prepare('INSERT INTO mod_gpc_followup_stages (slug, name, color, order_pos) VALUES (?,?,?,?)')->execute([$slug, $name, $color, $order]);
    return ['ok' => true, 'message' => 'Etapa creada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar: ' . $e->getMessage()];
}
