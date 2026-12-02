<?php
// action regla_toggle — activa/desactiva una regla interna de la marca activa.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_automatizacion', 'permission' => 'rrss_automatizacion.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) { return ['ok' => false, 'error' => 'Regla no indicada.']; }

    $st = $pdo->prepare('SELECT * FROM gr_reglas WHERE id = ?');
    $st->execute([$id]);
    $regla = $st->fetch(PDO::FETCH_ASSOC);
    if (!$regla) { return ['ok' => false, 'error' => 'La regla no existe.']; }
    if ((int) $regla['marca_id'] !== (int) $marca['id']) {
        return ['ok' => false, 'error' => 'Esa regla pertenece a otra marca.'];
    }

    $nuevo = (int) $regla['activa'] === 1 ? 0 : 1;
    $pdo->prepare('UPDATE gr_reglas SET activa = ? WHERE id = ?')->execute([$nuevo, $id]);

    return ['ok' => true, 'activa' => $nuevo,
            'message' => 'Regla ' . ($nuevo === 1 ? 'activada' : 'desactivada') . '.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss regla_toggle] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cambiar el estado de la regla.'];
}
