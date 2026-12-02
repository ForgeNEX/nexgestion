<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_comunicaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$unitId = (int) ($_POST['unit_id'] ?? 0);
$propertyId = hos_primary_property_id($pdo);
$accessMode = trim((string) ($_POST['access_mode'] ?? 'manual'));
$providerKey = trim((string) ($_POST['provider_key'] ?? 'manual'));
$guideTitle = trim((string) ($_POST['guide_title'] ?? ''));
$manualCode = trim((string) ($_POST['manual_code'] ?? ''));
$lockboxLocation = trim((string) ($_POST['lockbox_location'] ?? ''));
$lockboxCode = trim((string) ($_POST['lockbox_code'] ?? ''));
$wifiName = trim((string) ($_POST['wifi_name'] ?? ''));
$wifiPassword = trim((string) ($_POST['wifi_password'] ?? ''));
$arrivalGuideUrl = trim((string) ($_POST['arrival_guide_url'] ?? ''));
$videoUrl = trim((string) ($_POST['video_url'] ?? ''));
$accessInstructionsHtml = trim((string) ($_POST['access_instructions_html'] ?? ''));
$fallbackInstructionsHtml = trim((string) ($_POST['fallback_instructions_html'] ?? ''));
$photosRaw = trim((string) ($_POST['photos_json'] ?? ''));
$isActive = isset($_POST['is_active']) ? 1 : 0;

if ($unitId <= 0 || $propertyId <= 0) {
    return ['ok' => false, 'error' => 'La habitación es obligatoria para la guía de acceso.'];
}
if (!isset(hos_access_guide_mode_options()[$accessMode])) {
    $accessMode = 'manual';
}
if (!isset(hos_access_provider_options()[$providerKey])) {
    $providerKey = 'manual';
}

$unit = hos_fetch_unit($pdo, $unitId);
if (!$unit || (int) $unit['property_id'] !== $propertyId) {
    return ['ok' => false, 'error' => 'La unidad seleccionada no pertenece a la propiedad indicada.'];
}

$photosJson = null;
if ($photosRaw !== '') {
    $decoded = json_decode($photosRaw, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        $photosJson = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } else {
        $photosJson = json_encode(array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $photosRaw)))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

try {
    $existing = hos_fetch_access_guide($pdo, $unitId);
    if ($existing) {
        $stmt = $pdo->prepare("
            UPDATE res_unit_access_guides
            SET property_id = ?, access_mode = ?, provider_key = ?, guide_title = ?, manual_code = ?, lockbox_location = ?, lockbox_code = ?,
                wifi_name = ?, wifi_password = ?, arrival_guide_url = ?, video_url = ?, photos_json = ?, access_instructions_html = ?,
                fallback_instructions_html = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP
            WHERE unit_id = ?
        ");
        $stmt->execute([$propertyId, $accessMode, $providerKey, $guideTitle !== '' ? $guideTitle : null, $manualCode !== '' ? $manualCode : null, $lockboxLocation !== '' ? $lockboxLocation : null, $lockboxCode !== '' ? $lockboxCode : null, $wifiName !== '' ? $wifiName : null, $wifiPassword !== '' ? $wifiPassword : null, $arrivalGuideUrl !== '' ? $arrivalGuideUrl : null, $videoUrl !== '' ? $videoUrl : null, $photosJson, $accessInstructionsHtml !== '' ? $accessInstructionsHtml : null, $fallbackInstructionsHtml !== '' ? $fallbackInstructionsHtml : null, $isActive, $unitId]);
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO res_unit_access_guides (
                property_id, unit_id, access_mode, provider_key, guide_title, manual_code, lockbox_location, lockbox_code,
                wifi_name, wifi_password, arrival_guide_url, video_url, photos_json, access_instructions_html, fallback_instructions_html, is_active
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$propertyId, $unitId, $accessMode, $providerKey, $guideTitle !== '' ? $guideTitle : null, $manualCode !== '' ? $manualCode : null, $lockboxLocation !== '' ? $lockboxLocation : null, $lockboxCode !== '' ? $lockboxCode : null, $wifiName !== '' ? $wifiName : null, $wifiPassword !== '' ? $wifiPassword : null, $arrivalGuideUrl !== '' ? $arrivalGuideUrl : null, $videoUrl !== '' ? $videoUrl : null, $photosJson, $accessInstructionsHtml !== '' ? $accessInstructionsHtml : null, $fallbackInstructionsHtml !== '' ? $fallbackInstructionsHtml : null, $isActive]);
    }
    return ['ok' => true, 'message' => 'Guía de acceso guardada correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar la guía de acceso.'];
}
