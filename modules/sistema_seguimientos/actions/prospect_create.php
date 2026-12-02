<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}

$name = trim((string)gpc_post('name', ''));
if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre es obligatorio.'];
}

$type        = strtoupper((string)gpc_post('type', 'COMPANY'));
$type        = in_array($type, array_keys(gpc_type_catalog()), true) ? $type : 'COMPANY';
$email       = trim((string)gpc_post('email', ''));
if (!gpc_valid_email($email)) {
    return ['ok' => false, 'error' => 'El email no tiene un formato válido.'];
}
$prefix      = (string)gpc_get_setting($pdo, 'default_phone_prefix', '+34');
$mobile      = gpc_normalize_phone((string)gpc_post('mobile_phone', ''), $prefix);
$landline    = gpc_normalize_phone((string)gpc_post('landline_phone', ''), $prefix);
$website     = gpc_normalize_url((string)gpc_post('website', ''));
$company     = trim((string)gpc_post('company_name', '')) ?: null;
$address     = trim((string)gpc_post('address', '')) ?: null;
$province    = trim((string)gpc_post('province', '')) ?: null;
$sectorId    = (int)gpc_post('sector_id', 0)    ?: null;
$subsectorId = (int)gpc_post('subsector_id', 0) ?: null;
$leadScore   = (string)gpc_post('lead_score', 'cold');
$leadScore   = in_array($leadScore, ['hot','warm','cold'], true) ? $leadScore : 'cold';
$nextDate    = trim((string)gpc_post('next_action_date', '')) ?: null;
$notes       = trim((string)gpc_post('notes', '')) ?: null;
$source      = trim((string)gpc_post('source', 'manual')) ?: 'manual';
$userId      = (int)($_SESSION['user_id'] ?? 0) ?: null;

$geo = gpc_geocode_from_province($province);
$lat = $geo['lat'] ?? null;
$lng = $geo['lng'] ?? null;

try {
    $lang = (string)gpc_post('lang', '');
    if ($lang !== '' && !array_key_exists($lang, gpc_languages_catalog())) $lang = '';
    $defaultMessage = trim((string)gpc_post('default_message', '')) ?: null;
    $pdo->prepare("INSERT INTO mod_gpc_prospects
        (type, name, company_name, mobile_phone, landline_phone, email, address, province, website,
         sector_id, subsector_id, latitude, longitude, section, status, source, lead_score, next_action_date, notes, default_message, lang, created_by)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([
            $type, $name, $company, $mobile, $landline, ($email ?: null), $address, $province, $website,
            $sectorId, $subsectorId, $lat, $lng, 'PROSPECTS', 'NUEVO', $source, $leadScore, $nextDate, $notes, $defaultMessage, ($lang ?: null), $userId,
        ]);
    $id = (int)$pdo->lastInsertId();

    // Auto-asignar al usuario creador para que aparezca en "Mis prospectos"
    if ($userId && $id) {
        try {
            $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'mysql') {
                $pdo->prepare("INSERT INTO mod_gpc_assignments (prospect_id, user_id, role) VALUES (?, ?, 'owner')
                               ON DUPLICATE KEY UPDATE role = VALUES(role)")->execute([$id, $userId]);
            } else {
                $pdo->prepare("INSERT INTO mod_gpc_assignments (prospect_id, user_id, role) VALUES (?, ?, 'owner')
                               ON CONFLICT(prospect_id, user_id) DO UPDATE SET role = excluded.role")->execute([$id, $userId]);
            }
        } catch (Throwable $e) {}
    }

    // tags
    $tagIds = (array)($_POST['tag_ids'] ?? []);
    gpc_set_tags($pdo, $id, $tagIds);

    gpc_log_event($pdo, $id, 'created', 'Prospecto creado manualmente', ['source' => $source]);
    gpc_dispatch_webhook($pdo, 'prospect.created', [
        'id' => $id, 'name' => $name, 'company_name' => $company, 'email' => $email ?: null,
        'sector_id' => $sectorId, 'source' => $source,
    ]);

    // Redirige a "Mis prospectos" para que el nuevo aparezca de inmediato
    $_GET['mode'] = 'list';
    $_GET['mine'] = '1';
    return ['ok' => true, 'message' => 'Prospecto creado y añadido a Mis prospectos.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo crear: ' . $e->getMessage()];
}
