<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

$id = (int)gpc_post('id', 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID de prospecto requerido.'];

$name = trim((string)gpc_post('name', ''));
if ($name === '') return ['ok' => false, 'error' => 'El nombre es obligatorio.'];

$email = trim((string)gpc_post('email', ''));
if (!gpc_valid_email($email)) return ['ok' => false, 'error' => 'Email inválido.'];

$prefix = (string)gpc_get_setting($pdo, 'default_phone_prefix', '+34');
$type   = strtoupper((string)gpc_post('type', 'COMPANY'));
$type   = in_array($type, array_keys(gpc_type_catalog()), true) ? $type : 'COMPANY';

$province = trim((string)gpc_post('province', '')) ?: null;
// Re-geocodificamos solo si el prospecto no tenía lat/lng o cambia de provincia.
$currentRow = null;
try {
    $stCur = $pdo->prepare('SELECT latitude, longitude, province FROM mod_gpc_prospects WHERE id = ? LIMIT 1');
    $stCur->execute([$id]);
    $currentRow = $stCur->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {}
$lat = $currentRow['latitude']  ?? null;
$lng = $currentRow['longitude'] ?? null;
$needsGeo = !$lat || !$lng || ($currentRow && (string)($currentRow['province'] ?? '') !== (string)($province ?? ''));
if ($needsGeo) {
    $geo = gpc_geocode_from_province($province);
    if ($geo) { $lat = $geo['lat']; $lng = $geo['lng']; }
}

$lang = (string)gpc_post('lang', '');
if ($lang !== '' && !array_key_exists($lang, gpc_languages_catalog())) $lang = '';
try {
    $pdo->prepare("UPDATE mod_gpc_prospects SET
            type = ?, name = ?, company_name = ?, mobile_phone = ?, landline_phone = ?, email = ?,
            address = ?, province = ?, website = ?, sector_id = ?, subsector_id = ?,
            latitude = ?, longitude = ?, lang = ?,
            lead_score = ?, next_action_date = ?, notes = ?, default_message = ?, updated_at = CURRENT_TIMESTAMP
        WHERE id = ?")
        ->execute([
            $type, $name,
            trim((string)gpc_post('company_name', '')) ?: null,
            gpc_normalize_phone((string)gpc_post('mobile_phone', ''), $prefix),
            gpc_normalize_phone((string)gpc_post('landline_phone', ''), $prefix),
            $email ?: null,
            trim((string)gpc_post('address', '')) ?: null,
            $province,
            gpc_normalize_url((string)gpc_post('website', '')),
            (int)gpc_post('sector_id', 0) ?: null,
            (int)gpc_post('subsector_id', 0) ?: null,
            $lat, $lng, ($lang ?: null),
            in_array(gpc_post('lead_score', 'cold'), ['hot','warm','cold'], true) ? gpc_post('lead_score', 'cold') : 'cold',
            trim((string)gpc_post('next_action_date', '')) ?: null,
            trim((string)gpc_post('notes', '')) ?: null,
            trim((string)gpc_post('default_message', '')) ?: null,
            $id,
        ]);

    gpc_set_tags($pdo, $id, (array)($_POST['tag_ids'] ?? []));
    gpc_log_event($pdo, $id, 'updated', 'Datos editados manualmente');
    gpc_dispatch_webhook($pdo, 'prospect.updated', ['id' => $id, 'name' => $name]);

    $_GET['mode'] = 'list';
    return ['ok' => true, 'message' => 'Prospecto actualizado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo actualizar: ' . $e->getMessage()];
}
