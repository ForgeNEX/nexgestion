<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_habitaciones.gestionar', 'hospitality_ops_dashboard.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$name = trim((string) ($_POST['name'] ?? ''));
$code = trim((string) ($_POST['code'] ?? ''));
$propertyType = (string) ($_POST['property_type'] ?? 'hotel');
$addressLine = trim((string) ($_POST['address_line'] ?? ''));
$city = trim((string) ($_POST['city'] ?? ''));
$contactPhone = trim((string) ($_POST['contact_phone'] ?? ''));
$contactEmail = trim((string) ($_POST['contact_email'] ?? ''));
$starRating = max(0, min(5, (int) ($_POST['star_rating'] ?? 0)));
$latitude = trim((string) ($_POST['latitude'] ?? ''));
$longitude = trim((string) ($_POST['longitude'] ?? ''));

if ($name === '' || $code === '') {
    return ['ok' => false, 'error' => 'Nombre y código de propiedad son obligatorios.'];
}
if (!isset(hos_property_type_options()[$propertyType])) {
    $propertyType = 'hotel';
}
$latitudeValue = $latitude !== '' && is_numeric($latitude) ? (float) $latitude : null;
$longitudeValue = $longitude !== '' && is_numeric($longitude) ? (float) $longitude : null;
if ($latitudeValue !== null && ($latitudeValue < -90 || $latitudeValue > 90)) {
    $latitudeValue = null;
}
if ($longitudeValue !== null && ($longitudeValue < -180 || $longitudeValue > 180)) {
    $longitudeValue = null;
}
$primaryProperty = hos_primary_property($pdo);
if ($primaryProperty) {
    $isPlaceholder = (string) ($primaryProperty['code'] ?? '') === 'ALOJAMIENTO'
        && (string) ($primaryProperty['name'] ?? '') === 'Mi alojamiento';
    if (!$isPlaceholder) {
        return ['ok' => false, 'error' => 'Ya existe un alojamiento. Puedes editarlo desde Operaciones.'];
    }
    $stmt = $pdo->prepare("UPDATE res_properties SET name = ?, code = ?, property_type = ?, address_line = ?, city = ?, contact_phone = ?, contact_email = ?, star_rating = ?, latitude = ?, longitude = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
    $stmt->execute([$name, $code, $propertyType, $addressLine, $city, $contactPhone, $contactEmail, $starRating, $latitudeValue, $longitudeValue, (int) $primaryProperty['id']]);
    hos_redirect_after_non_htmx_success('admin.php?view=hospitality_ops_dashboard');
    return ['ok' => true, 'message' => 'Alojamiento creado correctamente.'];
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO res_properties (name, code, property_type, address_line, city, contact_phone, contact_email, star_rating, latitude, longitude)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$name, $code, $propertyType, $addressLine, $city, $contactPhone, $contactEmail, $starRating, $latitudeValue, $longitudeValue]);
    hos_redirect_after_non_htmx_success('admin.php?view=hospitality_ops_dashboard');
    return ['ok' => true, 'message' => 'Propiedad creada correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo crear la propiedad.'];
}
