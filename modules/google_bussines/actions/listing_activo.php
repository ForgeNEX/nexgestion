<?php
/**
 * GOOGLE BUSINESS · Acción listing_activo — persiste la ficha activa del
 * switcher global (gb_listing_selector, regla dura §14) en core_settings.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_listings.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$id = (int)($_POST['id'] ?? 0);
$l  = $id ? gb_listing($id) : null;
if (!$l) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha no existe o fue eliminada.']);
}

gb_setting_set('gb_listing_activo', $id);

// Sin msg: el cambio de ficha ya navega la vista; un toast sería ruido.
return gb_action_respond(['ok' => true, 'id' => $id]);
