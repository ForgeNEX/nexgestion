<?php
// action regla_delete — elimina una regla interna de la marca activa.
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

    $pdo->prepare('DELETE FROM gr_reglas WHERE id = ?')->execute([$id]);
    return ['ok' => true, 'message' => 'Regla «' . $regla['nombre'] . '» eliminada.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss regla_delete] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la regla.'];
}
