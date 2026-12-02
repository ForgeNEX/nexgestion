<?php
// gestor_rrss/actions/marca_switch.php — Cambia la marca activa del usuario.
// marca_id = 0 → vista de agencia (válido). Aislamiento: gr_set_active_brand
// rechaza marcas fuera de las asignaciones del usuario.

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_panel', 'permission' => 'rrss_panel.ver', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }
require_once __DIR__ . '/../includes/helpers.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    if (!isset($_POST['marca_id']) || !is_numeric($_POST['marca_id'])) {
        return ['ok' => false, 'error' => 'Marca no indicada.'];
    }
    $marcaId = (int) $_POST['marca_id'];
    if ($marcaId < 0) {
        return ['ok' => false, 'error' => 'Marca no válida.'];
    }
    if ($marcaId === 0) {
        gr_set_active_brand($pdo, 0);
        return ['ok' => true, 'message' => 'Vista de agencia activada.', 'marca_id' => 0];
    }
    if (!gr_set_active_brand($pdo, $marcaId)) {
        return ['ok' => false, 'error' => 'No tienes acceso a esa marca o no existe.'];
    }
    return ['ok' => true, 'message' => 'Marca activa cambiada.', 'marca_id' => $marcaId];
} catch (Throwable $e) {
    error_log('[gestor_rrss marca_switch] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cambiar de marca.'];
}
