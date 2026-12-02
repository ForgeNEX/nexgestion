<?php
/**
 * ia_panel_save · Guarda la selección y el ORDEN de widgets del panel IA del
 * usuario actual (go_paneles.widgets_json). Acepta widgets[] (FormData) o
 * widgets como JSON string. Valida cada clave contra go_widgets_disponibles().
 * Devuelve flash array (fetch JSON desde la vista).
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_ia_paneles.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/helpers.php';

$raw = $_POST['widgets'] ?? [];
if (is_string($raw)) $raw = json_decode($raw, true) ?: [];
if (!is_array($raw)) $raw = [];

$catalogo = go_widgets_disponibles();
$widgets  = [];
foreach ($raw as $w) {
    $w = (string)$w;
    if (isset($catalogo[$w]) && !in_array($w, $widgets, true)) $widgets[] = $w;
}

$userId = go_current_user_id();
try {
    $st = $pdo->prepare('SELECT id FROM go_paneles WHERE user_id = ? ORDER BY id LIMIT 1');
    $st->execute([$userId]);
    $panelId = (int)$st->fetchColumn();
    $json = json_encode($widgets, JSON_UNESCAPED_UNICODE);
    if ($panelId > 0) {
        $pdo->prepare('UPDATE go_paneles SET widgets_json = ? WHERE id = ?')->execute([$json, $panelId]);
    } else {
        $pdo->prepare("INSERT INTO go_paneles (user_id, nombre, widgets_json) VALUES (?, 'Mi panel', ?)")->execute([$userId, $json]);
        $panelId = (int)$pdo->lastInsertId();
    }
    go_audit('ia', 'go_paneles', $panelId, 'guardar', 'widgets_json', null, $json);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar el panel: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Panel guardado (' . count($widgets) . ' widget(s)).', 'type' => 'success', 'widgets' => $widgets];
