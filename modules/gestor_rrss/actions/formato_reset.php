<?php
// action formato_reset — restaura los valores de fábrica de una plataforma.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_ajustes', 'permission' => 'rrss_ajustes.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/formats.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    $plataforma = (string) ($_POST['plataforma'] ?? '');
    $pl = gr_platform($plataforma);
    if (!$pl) { return ['ok' => false, 'error' => 'Plataforma no soportada.']; }

    $pdo->prepare('DELETE FROM gr_formatos WHERE plataforma = ?')->execute([$plataforma]);

    return ['ok' => true, 'message' => 'Formato de ' . $pl['nombre'] . ' restaurado a los valores de fábrica.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss formato_reset] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo restaurar el formato.'];
}
