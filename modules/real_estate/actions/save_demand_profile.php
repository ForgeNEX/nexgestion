<?php
/** Guarda o actualiza un perfil de demanda de un cliente o prospecto. */

declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';

$guard = real_estate_action_bootstrap(__FILE__, ['re_demand.gestionar', 're_form.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);
$profileId = (int) ($_POST['id'] ?? 0);
$prospectId = (int) ($_POST['prospect_id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$status = trim((string) ($_POST['status'] ?? 'active'));
$transactionType = trim((string) ($_POST['transaction_type'] ?? ''));
$propertyType = trim((string) ($_POST['property_type'] ?? ''));
$featureValue = $_POST['features_json'] ?? ($_POST['features'] ?? '');
$features = re_normalize_demand_features($featureValue);
$userId = isset($current_user_id) ? (int) $current_user_id : 0;

if (!re_table_exists($pdo, 'mod_re_demand_profiles')) {
    return ['ok' => false, 'error' => 'La cartera de demanda no está disponible en esta instalación.'];
}
if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre de la demanda es obligatorio.'];
}
if ($prospectId <= 0 && $clientId <= 0) {
    return ['ok' => false, 'error' => 'Vincula la demanda a un cliente o a un prospecto.'];
}
if ($prospectId > 0 && $clientId > 0) {
    return ['ok' => false, 'error' => 'Selecciona un solo titular: cliente o prospecto.'];
}
if (!isset(re_get_demand_status_options()[$status])) {
    $status = 'active';
}
if ($transactionType !== '' && !isset(re_get_transaction_type_options()[$transactionType])) {
    $transactionType = '';
}
if ($propertyType !== '' && !isset(re_get_property_type_options()[$propertyType])) {
    $propertyType = '';
}

$numeric = static function (string $key, bool $integer = false): ?float {
    return re_normalize_nullable_number($_POST[$key] ?? '', $integer);
};
$payload = [
    ':prospect_id' => $prospectId > 0 ? $prospectId : null,
    ':client_id' => $clientId > 0 ? $clientId : null,
    ':name' => mb_substr($name, 0, 190, 'UTF-8'),
    ':status' => $status,
    ':transaction_type' => $transactionType !== '' ? $transactionType : null,
    ':property_type' => $propertyType !== '' ? $propertyType : null,
    ':min_price' => $numeric('min_price'),
    ':max_price' => $numeric('max_price'),
    ':min_bedrooms' => $numeric('min_bedrooms', true),
    ':max_bedrooms' => $numeric('max_bedrooms', true),
    ':min_bathrooms' => $numeric('min_bathrooms', true),
    ':max_bathrooms' => $numeric('max_bathrooms', true),
    ':min_surface_area' => $numeric('min_surface_area', true),
    ':max_surface_area' => $numeric('max_surface_area', true),
    ':country' => trim((string) ($_POST['country'] ?? '')) ?: null,
    ':province' => trim((string) ($_POST['province'] ?? '')) ?: null,
    ':city' => trim((string) ($_POST['city'] ?? '')) ?: null,
    ':zone_label' => trim((string) ($_POST['zone_label'] ?? '')) ?: null,
    ':features_json' => re_encode_features($features),
    ':notes' => trim((string) ($_POST['notes'] ?? '')) ?: null,
    ':alert_enabled' => isset($_POST['alert_enabled']) ? 1 : 0,
];

try {
    if ($profileId > 0) {
        $payload[':id'] = $profileId;
        $stmt = $pdo->prepare('UPDATE mod_re_demand_profiles SET prospect_id = :prospect_id, client_id = :client_id, name = :name, status = :status, transaction_type = :transaction_type, property_type = :property_type, min_price = :min_price, max_price = :max_price, min_bedrooms = :min_bedrooms, max_bedrooms = :max_bedrooms, min_bathrooms = :min_bathrooms, max_bathrooms = :max_bathrooms, min_surface_area = :min_surface_area, max_surface_area = :max_surface_area, country = :country, province = :province, city = :city, zone_label = :zone_label, features_json = :features_json, notes = :notes, alert_enabled = :alert_enabled, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->execute($payload);
    } else {
        $payload[':created_by_user_id'] = $userId > 0 ? $userId : null;
        $stmt = $pdo->prepare('INSERT INTO mod_re_demand_profiles (prospect_id, client_id, name, status, transaction_type, property_type, min_price, max_price, min_bedrooms, max_bedrooms, min_bathrooms, max_bathrooms, min_surface_area, max_surface_area, country, province, city, zone_label, features_json, notes, alert_enabled, created_by_user_id) VALUES (:prospect_id, :client_id, :name, :status, :transaction_type, :property_type, :min_price, :max_price, :min_bedrooms, :max_bedrooms, :min_bathrooms, :max_bathrooms, :min_surface_area, :max_surface_area, :country, :province, :city, :zone_label, :features_json, :notes, :alert_enabled, :created_by_user_id)');
        $stmt->execute($payload);
        $profileId = (int) $pdo->lastInsertId();
    }

    return ['ok' => true, 'id' => $profileId, 'message' => 'Perfil de demanda guardado. Las coincidencias se recalcularán al abrir cada inmueble.'];
} catch (Throwable $e) {
    error_log('Error saving real_estate demand profile: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el perfil de demanda.'];
}
