<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/real_estate/actions/save.php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';

$guard = real_estate_action_bootstrap(__FILE__, ['re_form.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);

$id = (int) ($_POST['id'] ?? 0);
$clientId = !empty($_POST['client_id']) ? (int) $_POST['client_id'] : null;
$refCode = trim((string) ($_POST['ref_code'] ?? ''));
$title = trim((string) ($_POST['title'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$propertyType = (string) ($_POST['property_type'] ?? 'apartment');
$transactionType = (string) ($_POST['transaction_type'] ?? 'sale');
$status = (string) ($_POST['status'] ?? 'available');
$visibilityState = (string) ($_POST['visibility_state'] ?? 'public');
$price = (float) ($_POST['price'] ?? 0.00);
$surfaceArea = !empty($_POST['surface_area']) ? (int) $_POST['surface_area'] : null;
$bedrooms = (int) ($_POST['bedrooms'] ?? 0);
$bathrooms = (int) ($_POST['bathrooms'] ?? 0);
$address = trim((string) ($_POST['address'] ?? ''));
$country = trim((string) ($_POST['country'] ?? ''));
$city = trim((string) ($_POST['city'] ?? ''));
$postalCode = trim((string) ($_POST['postal_code'] ?? ''));
$province = trim((string) ($_POST['province'] ?? ''));
$neighborhood = trim((string) ($_POST['neighborhood'] ?? ''));
$zoneLabel = trim((string) ($_POST['zone_label'] ?? ''));
$buildingBlock = trim((string) ($_POST['building_block'] ?? ''));
$staircaseLabel = trim((string) ($_POST['staircase_label'] ?? ''));
$heightLabel = trim((string) ($_POST['height_label'] ?? ''));
$doorLabel = trim((string) ($_POST['door_label'] ?? ''));
$latitude = trim((string) ($_POST['latitude'] ?? ''));
$longitude = trim((string) ($_POST['longitude'] ?? ''));
$agentUserId = !empty($_POST['agent_user_id']) ? (int) $_POST['agent_user_id'] : null;
$yearBuilt = !empty($_POST['year_built']) ? (int) $_POST['year_built'] : null;
$floorLabel = trim((string) ($_POST['floor_label'] ?? ''));
$usableArea = !empty($_POST['usable_area']) ? (int) $_POST['usable_area'] : null;
$builtArea = !empty($_POST['built_area']) ? (int) $_POST['built_area'] : null;
$toilets = (int) ($_POST['toilets'] ?? 0);
$balconies = (int) ($_POST['balconies'] ?? 0);
$terraceCount = (int) ($_POST['terrace_count'] ?? 0);
$communityFee = ($_POST['community_fee'] ?? '') !== '' ? (float) $_POST['community_fee'] : null;
$communityFeePublic = isset($_POST['community_fee_public']) ? 1 : 0;
$ibiFee = ($_POST['ibi_fee'] ?? '') !== '' ? (float) $_POST['ibi_fee'] : null;
$ibiFeePublic = isset($_POST['ibi_fee_public']) ? 1 : 0;
$priceOnRequest = isset($_POST['price_on_request']) ? 1 : 0;
$habitabilityCertificate = trim((string) ($_POST['habitability_certificate'] ?? ''));
$keyDeliveryDate = trim((string) ($_POST['key_delivery_date'] ?? ''));
$housingUse = trim((string) ($_POST['housing_use'] ?? ''));
$orientation = trim((string) ($_POST['orientation'] ?? ''));
$storageDetail = trim((string) ($_POST['storage_detail'] ?? ''));
$garageDetail = trim((string) ($_POST['garage_detail'] ?? ''));
$landDetail = trim((string) ($_POST['land_detail'] ?? ''));
$internalNotes = trim((string) ($_POST['internal_notes'] ?? ''));
$ownerInternalNotes = trim((string) ($_POST['owner_internal_notes'] ?? ''));
$hasKeyHolder = (int) ($_POST['has_key_holder'] ?? 0) === 1 ? 1 : 0;
$keyHolderDetail = trim((string) ($_POST['key_holder_detail'] ?? ''));
$honorariosPercent = ($_POST['honorarios_percent'] ?? '') !== '' ? max(0, min(100, (float) $_POST['honorarios_percent'])) : null;
$commissionFixed = ($_POST['commission_fixed'] ?? '') !== '' ? max(0, (float) $_POST['commission_fixed']) : null;
$commissionPayer = trim((string) ($_POST['commission_payer'] ?? ''));
$mandateType = trim((string) ($_POST['mandate_type'] ?? 'none'));
$mandateStatus = trim((string) ($_POST['mandate_status'] ?? 'pending'));
$mandateReference = trim((string) ($_POST['mandate_reference'] ?? ''));
$mandateStartDate = re_normalize_date((string) ($_POST['mandate_start_date'] ?? '')) ?? '';
$mandateEndDate = re_normalize_date((string) ($_POST['mandate_end_date'] ?? '')) ?? '';
$mandateSignedAt = re_normalize_date((string) ($_POST['mandate_signed_at'] ?? '')) ?? '';
$ownerAskingPrice = ($_POST['owner_asking_price'] ?? '') !== '' ? max(0, (float) $_POST['owner_asking_price']) : null;
$recommendedPrice = ($_POST['recommended_price'] ?? '') !== '' ? max(0, (float) $_POST['recommended_price']) : null;
$valuationPrice = ($_POST['valuation_price'] ?? '') !== '' ? max(0, (float) $_POST['valuation_price']) : null;
$ownerMinimumPrice = ($_POST['owner_minimum_price'] ?? '') !== '' ? max(0, (float) $_POST['owner_minimum_price']) : null;
$ownerRequirements = trim((string) ($_POST['owner_requirements'] ?? ''));
$mandateNotes = trim((string) ($_POST['mandate_notes'] ?? ''));
$showExactLocation = isset($_POST['show_exact_location']) ? 1 : 0;
$useTitleOnWeb = isset($_POST['use_title_on_web']) ? 1 : 0;
$captorUserId = !empty($_POST['captor_user_id']) ? (int) $_POST['captor_user_id'] : null;
$officeLabel = trim((string) ($_POST['office_label'] ?? ''));
$energyRating = trim((string) ($_POST['energy_rating'] ?? ''));
$energyConsumptionScale = trim((string) ($_POST['energy_consumption_scale'] ?? ''));
$energyConsumptionValue = ($_POST['energy_consumption_value'] ?? '') !== '' ? (float) $_POST['energy_consumption_value'] : null;
$energyConsumptionNa = isset($_POST['energy_consumption_na']) ? 1 : 0;
$energyEmissionsScale = trim((string) ($_POST['energy_emissions_scale'] ?? ''));
$energyEmissionsValue = ($_POST['energy_emissions_value'] ?? '') !== '' ? (float) $_POST['energy_emissions_value'] : null;
$energyEmissionsNa = isset($_POST['energy_emissions_na']) ? 1 : 0;
$featuresJson = re_encode_features(re_decode_features((string) ($_POST['features_json'] ?? '')));
$descriptionJson = trim((string) ($_POST['description_json'] ?? ''));
$capturedAt = trim((string) ($_POST['captured_at'] ?? ''));
$slugInput = trim((string) ($_POST['slug'] ?? ''));
$hasElevator = isset($_POST['has_elevator']) ? 1 : 0;
$hasTerrace = isset($_POST['has_terrace']) ? 1 : 0;
$hasParking = isset($_POST['has_parking']) ? 1 : 0;
$hasStorageRoom = isset($_POST['has_storage_room']) ? 1 : 0;
$isExclusive = isset($_POST['is_exclusive']) ? 1 : 0;
$isFeatured = isset($_POST['is_featured']) ? 1 : 0;

$propertyTypeOptions = re_get_property_type_options();
$transactionTypeOptions = re_get_transaction_type_options();
$statusOptions = re_get_followup_status_options($pdo);
$visibilityOptions = re_get_visibility_options();
$energyOptions = re_get_energy_rating_options();
$energyScaleOptions = re_get_energy_scale_options();
$mandateTypeOptions = re_get_mandate_type_options();
$mandateStatusOptions = re_get_mandate_status_options();
$commissionPayerOptions = re_get_commission_payer_options();

if (!isset($propertyTypeOptions[$propertyType])) {
    $propertyType = 'apartment';
}
if (!isset($transactionTypeOptions[$transactionType])) {
    $transactionType = 'sale';
}
if (!isset($statusOptions[$status])) {
    $status = (string) (array_key_first($statusOptions) ?: 'available');
}
if (!isset($visibilityOptions[$visibilityState])) {
    $visibilityState = 'public';
}
if (!array_key_exists($energyRating, $energyOptions)) {
    $energyRating = '';
}
if (!array_key_exists($energyConsumptionScale, $energyScaleOptions)) {
    $energyConsumptionScale = '';
}
if (!array_key_exists($energyEmissionsScale, $energyScaleOptions)) {
    $energyEmissionsScale = '';
}
if (!isset($mandateTypeOptions[$mandateType])) {
    $mandateType = 'none';
}
if (!isset($mandateStatusOptions[$mandateStatus])) {
    $mandateStatus = 'pending';
}
if (!array_key_exists($commissionPayer, $commissionPayerOptions)) {
    $commissionPayer = '';
}

$slug = re_generate_unique_slug($pdo, $slugInput !== '' ? $slugInput : $title, $id);
$latitudeValue = $latitude !== '' ? (float) $latitude : null;
$longitudeValue = $longitude !== '' ? (float) $longitude : null;
$capturedAtValue = $capturedAt !== '' ? $capturedAt : null;
$previous = null;
if ($id > 0) {
    try {
        $previousStmt = $pdo->prepare('SELECT title, status, price, mandate_type, mandate_status, mandate_end_date FROM mod_re_properties WHERE id = :id LIMIT 1');
        $previousStmt->execute([':id' => $id]);
        $previous = $previousStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        $previous = null;
    }
}

if ($title === '') {
    return ['ok' => false, 'error' => 'El título de la propiedad es obligatorio.'];
}

try {
    $data = [
        'client_id' => $clientId,
        'ref_code' => $refCode,
        'title' => $title,
        'description' => $description,
        'description_json' => $descriptionJson !== '' ? $descriptionJson : null,
        'slug' => $slug,
        'property_type' => $propertyType,
        'transaction_type' => $transactionType,
        'status' => $status,
        'visibility_state' => $visibilityState,
        'price' => $price,
        'price_on_request' => $priceOnRequest,
        'surface_area' => $surfaceArea,
        'usable_area' => $usableArea,
        'built_area' => $builtArea,
        'bedrooms' => $bedrooms,
        'bathrooms' => $bathrooms,
        'toilets' => $toilets,
        'balconies' => $balconies,
        'terrace_count' => $terraceCount,
        'address' => $address,
        'country' => $country,
        'city' => $city,
        'postal_code' => $postalCode,
        'province' => $province,
        'neighborhood' => $neighborhood,
        'zone_label' => $zoneLabel,
        'building_block' => $buildingBlock,
        'staircase_label' => $staircaseLabel,
        'height_label' => $heightLabel,
        'door_label' => $doorLabel,
        'latitude' => $latitudeValue,
        'longitude' => $longitudeValue,
        'agent_user_id' => $agentUserId,
        'captor_user_id' => $captorUserId,
        'office_label' => $officeLabel,
        'year_built' => $yearBuilt,
        'floor_label' => $floorLabel,
        'energy_rating' => $energyRating !== '' ? $energyRating : null,
        'energy_consumption_scale' => $energyConsumptionScale !== '' ? $energyConsumptionScale : null,
        'energy_consumption_value' => $energyConsumptionValue,
        'energy_consumption_na' => $energyConsumptionNa,
        'energy_emissions_scale' => $energyEmissionsScale !== '' ? $energyEmissionsScale : null,
        'energy_emissions_value' => $energyEmissionsValue,
        'energy_emissions_na' => $energyEmissionsNa,
        'has_elevator' => $hasElevator,
        'has_terrace' => $hasTerrace,
        'has_parking' => $hasParking,
        'has_storage_room' => $hasStorageRoom,
        'storage_detail' => $storageDetail,
        'garage_detail' => $garageDetail,
        'land_detail' => $landDetail,
        'community_fee' => $communityFee,
        'community_fee_public' => $communityFeePublic,
        'ibi_fee' => $ibiFee,
        'ibi_fee_public' => $ibiFeePublic,
        'habitability_certificate' => $habitabilityCertificate,
        'key_delivery_date' => $keyDeliveryDate !== '' ? $keyDeliveryDate : null,
        'housing_use' => $housingUse,
        'orientation' => $orientation,
        'internal_notes' => $internalNotes,
        'owner_internal_notes' => $ownerInternalNotes,
        'has_key_holder' => $hasKeyHolder,
        'key_holder_detail' => $keyHolderDetail,
        'honorarios_percent' => $honorariosPercent,
        'commission_fixed' => $commissionFixed,
        'commission_payer' => $commissionPayer !== '' ? $commissionPayer : null,
        'mandate_type' => $mandateType,
        'mandate_status' => $mandateStatus,
        'mandate_reference' => $mandateReference,
        'mandate_start_date' => $mandateStartDate !== '' ? $mandateStartDate : null,
        'mandate_end_date' => $mandateEndDate !== '' ? $mandateEndDate : null,
        'mandate_signed_at' => $mandateSignedAt !== '' ? $mandateSignedAt : null,
        'owner_asking_price' => $ownerAskingPrice,
        'recommended_price' => $recommendedPrice,
        'valuation_price' => $valuationPrice,
        'owner_minimum_price' => $ownerMinimumPrice,
        'owner_requirements' => $ownerRequirements !== '' ? $ownerRequirements : null,
        'mandate_notes' => $mandateNotes !== '' ? $mandateNotes : null,
        'show_exact_location' => $showExactLocation,
        'use_title_on_web' => $useTitleOnWeb,
        'features_json' => $featuresJson,
        'is_exclusive' => $isExclusive,
        'is_featured' => $isFeatured,
        'captured_at' => $capturedAtValue,
    ];
    $columns = array_keys($data);
    $quotedColumns = implode(', ', array_map(static fn(string $column): string => '`' . $column . '`', $columns));
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    if ($id > 0) {
        $setClause = implode(', ', array_map(static fn(string $column): string => '`' . $column . '` = ?', $columns));
        $update = $pdo->prepare("UPDATE mod_re_properties SET {$setClause} WHERE id = ?");
        $values = array_values($data);
        $values[] = $id;
        $update->execute($values);
    } else {
        $insert = $pdo->prepare("INSERT INTO mod_re_properties ({$quotedColumns}) VALUES ({$placeholders})");
        $insert->execute(array_values($data));
        $id = $pdo->lastInsertId();
    }

    $activityUserId = isset($current_user_id) ? (int) $current_user_id : 0;
    re_seed_property_documents($pdo, (int) $id, $activityUserId);
    if (!is_array($previous)) {
        re_record_activity($pdo, (int) $id, 'property_created', 'Inmueble creado', 'Se ha creado la ficha del inmueble.', [
            'status' => $status,
            'price' => $price,
        ], $activityUserId);
    } else {
        $changes = [];
        if ((string) ($previous['status'] ?? '') !== $status) {
            $changes['status'] = ['from' => (string) ($previous['status'] ?? ''), 'to' => $status];
        }
        if ((float) ($previous['price'] ?? 0) !== $price) {
            $changes['price'] = ['from' => (float) ($previous['price'] ?? 0), 'to' => $price];
        }
        if ((string) ($previous['title'] ?? '') !== $title) {
            $changes['title'] = ['from' => (string) ($previous['title'] ?? ''), 'to' => $title];
        }
        if ((string) ($previous['mandate_type'] ?? '') !== $mandateType || (string) ($previous['mandate_status'] ?? '') !== $mandateStatus || (string) ($previous['mandate_end_date'] ?? '') !== $mandateEndDate) {
            $changes['mandate'] = [
                'from_type' => (string) ($previous['mandate_type'] ?? ''),
                'to_type' => $mandateType,
                'from_status' => (string) ($previous['mandate_status'] ?? ''),
                'to_status' => $mandateStatus,
                'from_end_date' => (string) ($previous['mandate_end_date'] ?? ''),
                'to_end_date' => $mandateEndDate,
            ];
        }
        if ($changes !== []) {
            re_record_activity($pdo, (int) $id, 'property_updated', 'Ficha actualizada', 'Se han modificado datos operativos del inmueble.', $changes, $activityUserId);
        }
    }

    $_GET['id'] = (int) $id;
    return ['ok' => true, 'id' => (int) $id, 'message' => 'Inmueble guardado correctamente.'];
} catch (Throwable $e) {
    error_log('Error save_property real_estate: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar el inmueble.'];
}
