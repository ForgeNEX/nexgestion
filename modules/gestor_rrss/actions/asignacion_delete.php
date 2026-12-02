<?php
// action asignacion_delete — retira a un usuario el acceso a una marca.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_ajustes', 'permission' => 'rrss_ajustes.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) { return ['ok' => false, 'error' => 'Asignación no indicada.']; }

    $st = $pdo->prepare('SELECT a.*, m.nombre AS marca_nombre FROM gr_asignaciones a
                         JOIN gr_marcas m ON m.id = a.marca_id WHERE a.id = ?');
    $st->execute([$id]);
    $asig = $st->fetch(PDO::FETCH_ASSOC);
    if (!$asig) { return ['ok' => false, 'error' => 'La asignación no existe.']; }

    $pdo->prepare('DELETE FROM gr_asignaciones WHERE id = ?')->execute([$id]);

    // Si el usuario se queda sin marca activa válida, se resetea a vista de agencia.
    $resto = $pdo->prepare('SELECT COUNT(*) FROM gr_asignaciones WHERE user_id = ?');
    $resto->execute([(int) $asig['user_id']]);
    if ((int) $resto->fetchColumn() > 0) {
        $activa = (int) gr_setting_get($pdo, 'active_brand_user_' . (int) $asig['user_id'], '0');
        if ($activa === (int) $asig['marca_id']) {
            gr_setting_set($pdo, 'active_brand_user_' . (int) $asig['user_id'], '0');
        }
    }

    return ['ok' => true, 'message' => 'Acceso a «' . $asig['marca_nombre'] . '» retirado.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss asignacion_delete] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo retirar el acceso.'];
}
