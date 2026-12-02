<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

function re_get_property_type_options(): array
{
    return [
        'apartment' => 'Piso / Apartamento',
        'house' => 'Casa / Chalet',
        'commercial' => 'Local Comercial',
        'land' => 'Terreno / Parcela',
        'garage' => 'Garaje',
    ];
}

function re_get_transaction_type_options(): array
{
    return [
        'sale' => 'Venta',
        'rent' => 'Alquiler',
        'transfer' => 'Traspaso',
    ];
}

function re_get_status_options(): array
{
    return [
        'draft' => 'Borrador',
        'captured' => 'Captación',
        'available' => 'Disponible',
        'reserved' => 'Reservado',
        'sold' => 'Vendido',
        'rented' => 'Alquilado',
        'retired' => 'Retirado',
        'inactive' => 'Oculto / Inactivo',
    ];
}

function re_get_followup_route_defaults(): array
{
    return [
        ['id' => 'draft', 'label' => 'Borrador'],
        ['id' => 'captured', 'label' => 'Captación'],
        ['id' => 'available', 'label' => 'Disponible'],
        ['id' => 'reserved', 'label' => 'Reservado'],
        ['id' => 'sold', 'label' => 'Vendido'],
        ['id' => 'rented', 'label' => 'Alquilado'],
        ['id' => 'retired', 'label' => 'Retirado'],
        ['id' => 'inactive', 'label' => 'Oculto / Inactivo'],
    ];
}

function re_normalize_followup_routes(?array $rawRoutes): array
{
    $routes = [];
    foreach ($rawRoutes ?: [] as $row) {
        $id = strtolower(trim((string) ($row['id'] ?? '')));
        $id = preg_replace('/[^a-z0-9_]+/', '_', $id);
        $id = trim((string) $id, '_');
        $label = trim((string) ($row['label'] ?? ''));
        if ($id === '' || $label === '' || isset($routes[$id])) {
            continue;
        }
        $routes[$id] = [
            'id' => substr($id, 0, 80),
            'label' => mb_substr($label, 0, 100),
        ];
        if (count($routes) >= 20) {
            break;
        }
    }

    return array_values($routes);
}

function re_get_followup_routes(PDO $pdo): array
{
    $defaults = re_get_followup_route_defaults();
    try {
        $stmt = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
        $stmt->execute([':key' => 'real_estate_followup_routes_v1']);
        $raw = $stmt->fetchColumn();
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $routes = re_normalize_followup_routes(is_array($decoded) ? $decoded : []);
        return $routes !== [] ? $routes : $defaults;
    } catch (Throwable $e) {
        return $defaults;
    }
}

function re_get_followup_status_options(PDO $pdo): array
{
    $options = [];
    foreach (re_get_followup_routes($pdo) as $route) {
        $options[(string) $route['id']] = (string) $route['label'];
    }
    return $options !== [] ? $options : re_get_status_options();
}

function re_get_mandate_type_options(): array
{
    return [
        'none' => 'Sin mandato formalizado',
        'verbal' => 'Acuerdo verbal',
        'non_exclusive' => 'Mandato no exclusivo',
        'exclusive' => 'Mandato exclusivo',
        'shared' => 'Mandato compartido / colaborativo',
    ];
}

function re_get_mandate_status_options(): array
{
    return [
        'pending' => 'Pendiente de firma',
        'active' => 'Activo',
        'expired' => 'Caducado',
        'terminated' => 'Resuelto',
        'completed' => 'Finalizado',
    ];
}

function re_get_commission_payer_options(): array
{
    return [
        '' => 'Sin especificar',
        'owner' => 'Propietario',
        'buyer' => 'Comprador / inquilino',
        'both' => 'Ambas partes',
    ];
}

function re_normalize_date(?string $value): ?string
{
    $raw = trim((string) $value);
    if ($raw === '') {
        return null;
    }
    foreach (['Y-m-d', 'd/m/Y'] as $format) {
        $date = DateTime::createFromFormat('!' . $format, $raw);
        if ($date instanceof DateTime && $date->format($format) === $raw) {
            return $date->format('Y-m-d');
        }
    }
    return null;
}

function re_get_property_document_type_options(): array
{
    return [
        'owner_id' => 'Identificación del propietario',
        'ownership_title' => 'Escritura / título de propiedad',
        'simple_note' => 'Nota simple',
        'habitability_certificate' => 'Cédula de habitabilidad',
        'energy_certificate' => 'Certificado energético',
        'ibi_receipt' => 'Recibo IBI',
        'community_receipts' => 'Recibos de comunidad',
        'mandate_signed' => 'Mandato firmado',
        'keys_receipt' => 'Recibí de llaves',
        'other' => 'Otro documento',
    ];
}

function re_get_property_document_status_options(): array
{
    return [
        'pending' => 'Pendiente',
        'requested' => 'Solicitado',
        'received' => 'Recibido',
        'validated' => 'Validado',
        'rejected' => 'Rechazado',
        'expired' => 'Caducado',
        'not_applicable' => 'No aplica',
    ];
}

function re_get_visit_status_options(): array
{
    return [
        'scheduled' => 'Programada',
        'confirmed' => 'Confirmada',
        'completed' => 'Realizada',
        'cancelled' => 'Cancelada',
        'no_show' => 'No presentado',
    ];
}

function re_get_visit_result_options(): array
{
    return [
        '' => 'Pendiente de resultado',
        'follow_up' => 'Requiere seguimiento',
        'interested' => 'Interés confirmado',
        'offer' => 'Preparar oferta',
        'no_interest' => 'Sin interés',
        'not_applicable' => 'Sin valoración',
    ];
}

function re_fetch_property_visits(PDO $pdo, int $propertyId): array
{
    if ($propertyId <= 0 || !re_table_exists($pdo, 'mod_re_property_visits')) {
        return [];
    }
    try {
        $stmt = $pdo->prepare('
            SELECT v.*, e.title AS event_title, e.start_at, e.end_at, e.location,
                   c.name AS client_name, p.name AS prospect_name, u.name AS agent_name
            FROM mod_re_property_visits v
            LEFT JOIN core_calendar_events e ON e.id = v.calendar_event_id
            LEFT JOIN clients c ON c.id = v.client_id
            LEFT JOIN prospects p ON p.id = v.prospect_id
            LEFT JOIN users u ON u.id = v.agent_user_id
            WHERE v.property_id = :property_id
            ORDER BY COALESCE(e.start_at, v.created_at) DESC, v.id DESC
        ');
        $stmt->execute([':property_id' => $propertyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function re_get_demand_status_options(): array
{
    return [
        'active' => 'Activa',
        'paused' => 'Pausada',
        'archived' => 'Archivada',
    ];
}

function re_get_match_status_options(): array
{
    return [
        'new' => 'Nueva oportunidad',
        'reviewed' => 'Revisada',
        'sent' => 'Enviada al cliente',
        'dismissed' => 'Descartada',
    ];
}

function re_normalize_nullable_number($value, bool $integer = false): ?float
{
    $raw = trim((string) $value);
    if ($raw === '') {
        return null;
    }
    $raw = str_replace(',', '.', preg_replace('/[^0-9,.-]+/', '', $raw) ?? '');
    if ($raw === '' || !is_numeric($raw)) {
        return null;
    }
    $number = (float) $raw;
    return $integer ? (float) max(0, (int) round($number)) : max(0, $number);
}

function re_normalize_demand_features($value): array
{
    if (is_array($value)) {
        return re_decode_features(json_encode($value, JSON_UNESCAPED_UNICODE) ?: '[]');
    }
    return re_decode_features((string) $value);
}

function re_get_demand_profile(PDO $pdo, int $profileId): ?array
{
    if ($profileId <= 0 || !re_table_exists($pdo, 'mod_re_demand_profiles')) {
        return null;
    }
    try {
        $stmt = $pdo->prepare('SELECT d.*, c.name AS client_name, p.name AS prospect_name FROM mod_re_demand_profiles d LEFT JOIN clients c ON c.id = d.client_id LEFT JOIN prospects p ON p.id = d.prospect_id WHERE d.id = :id LIMIT 1');
        $stmt->execute([':id' => $profileId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function re_fetch_demand_profiles(PDO $pdo, array $filters = []): array
{
    if (!re_table_exists($pdo, 'mod_re_demand_profiles')) {
        return [];
    }
    $where = [];
    $params = [];
    $status = trim((string) ($filters['status'] ?? ''));
    $q = trim((string) ($filters['q'] ?? ''));
    if ($status !== '') {
        $where[] = 'd.status = :status';
        $params[':status'] = $status;
    }
    if ($q !== '') {
        $where[] = '(d.name LIKE :q OR c.name LIKE :q OR p.name LIKE :q OR d.city LIKE :q OR d.province LIKE :q)';
        $params[':q'] = '%' . $q . '%';
    }
    $sql = 'SELECT d.*, c.name AS client_name, p.name AS prospect_name FROM mod_re_demand_profiles d LEFT JOIN clients c ON c.id = d.client_id LEFT JOIN prospects p ON p.id = d.prospect_id';
    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY CASE d.status WHEN \'active\' THEN 0 WHEN \'paused\' THEN 1 ELSE 2 END, d.updated_at DESC, d.id DESC';
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function re_score_property_against_demand(array $property, array $profile): array
{
    $earned = 0;
    $possible = 0;
    $matched = [];
    $hardMismatch = false;
    $addCriterion = static function (bool $applicable, bool $matches, int $weight, string $label) use (&$earned, &$possible, &$matched): void {
        if (!$applicable) {
            return;
        }
        $possible += $weight;
        if ($matches) {
            $earned += $weight;
            $matched[] = ['label' => $label, 'matched' => true, 'weight' => $weight];
        } else {
            $matched[] = ['label' => $label, 'matched' => false, 'weight' => $weight];
        }
    };

    $transaction = trim((string) ($profile['transaction_type'] ?? ''));
    if ($transaction !== '') {
        $matches = $transaction === (string) ($property['transaction_type'] ?? '');
        $addCriterion(true, $matches, 25, 'Operación: ' . re_get_transaction_type_label($transaction));
        if (!$matches) {
            $hardMismatch = true;
        }
    }
    $propertyType = trim((string) ($profile['property_type'] ?? ''));
    if ($propertyType !== '') {
        $matches = $propertyType === (string) ($property['property_type'] ?? '');
        $addCriterion(true, $matches, 20, 'Tipología: ' . re_get_property_type_label($propertyType));
        if (!$matches) {
            $hardMismatch = true;
        }
    }

    $price = (float) ($property['price'] ?? 0);
    $minPrice = (float) ($profile['min_price'] ?? 0);
    $maxPrice = (float) ($profile['max_price'] ?? 0);
    $priceApplicable = $minPrice > 0 || $maxPrice > 0;
    $priceMatches = (!$minPrice || $price >= $minPrice) && (!$maxPrice || $price <= $maxPrice);
    $addCriterion($priceApplicable, $priceMatches, 20, 'Precio dentro del presupuesto');

    $surface = (float) ($property['usable_area'] ?: ($property['built_area'] ?: ($property['surface_area'] ?? 0)));
    $minSurface = (float) ($profile['min_surface_area'] ?? 0);
    $maxSurface = (float) ($profile['max_surface_area'] ?? 0);
    $addCriterion($minSurface > 0 || $maxSurface > 0, (!$minSurface || $surface >= $minSurface) && (!$maxSurface || $surface <= $maxSurface), 10, 'Superficie dentro del rango');

    $bedrooms = (int) ($property['bedrooms'] ?? 0);
    $minBedrooms = (int) ($profile['min_bedrooms'] ?? 0);
    $maxBedrooms = (int) ($profile['max_bedrooms'] ?? 0);
    $addCriterion($minBedrooms > 0 || $maxBedrooms > 0, (!$minBedrooms || $bedrooms >= $minBedrooms) && (!$maxBedrooms || $bedrooms <= $maxBedrooms), 10, 'Habitaciones en el rango');

    $bathrooms = (int) ($property['bathrooms'] ?? 0);
    $minBathrooms = (int) ($profile['min_bathrooms'] ?? 0);
    $maxBathrooms = (int) ($profile['max_bathrooms'] ?? 0);
    $addCriterion($minBathrooms > 0 || $maxBathrooms > 0, (!$minBathrooms || $bathrooms >= $minBathrooms) && (!$maxBathrooms || $bathrooms <= $maxBathrooms), 5, 'Baños en el rango');

    $locationMatches = 0;
    foreach ([['country', 1], ['province', 2], ['city', 3], ['zone_label', 2]] as [$field, $weight]) {
        $requested = trim((string) ($profile[$field] ?? ''));
        if ($requested === '') {
            continue;
        }
        $possible += $weight;
        $same = mb_strtolower($requested) === mb_strtolower(trim((string) ($property[$field] ?? '')));
        if ($same) {
            $earned += $weight;
            $locationMatches += $weight;
        }
    }
    if ($locationMatches > 0 || trim((string) ($profile['city'] ?? '')) !== '' || trim((string) ($profile['province'] ?? '')) !== '') {
        $matched[] = ['label' => $locationMatches > 0 ? 'Zona de búsqueda compatible' : 'Zona de búsqueda no coincide', 'matched' => $locationMatches > 0, 'weight' => $locationMatches];
    }

    $requestedFeatures = re_normalize_demand_features($profile['features_json'] ?? '');
    $propertyFeatures = array_flip(re_decode_features((string) ($property['features_json'] ?? '')));
    if ($requestedFeatures !== []) {
        $featureMatches = count(array_intersect($requestedFeatures, array_keys($propertyFeatures)));
        $featureWeight = min(5, count($requestedFeatures) * 2);
        $earned += $featureWeight > 0 ? (int) round($featureWeight * ($featureMatches / count($requestedFeatures))) : 0;
        $possible += $featureWeight;
        $matched[] = ['label' => $featureMatches . '/' . count($requestedFeatures) . ' características', 'matched' => $featureMatches === count($requestedFeatures), 'weight' => $featureWeight];
    }

    $score = $possible > 0 ? (int) round(($earned / $possible) * 100) : 100;
    if ($hardMismatch) {
        $score = 0;
    }
    return ['score' => max(0, min(100, $score)), 'eligible' => !$hardMismatch && $score >= 45, 'criteria' => $matched];
}

function re_refresh_property_matches(PDO $pdo, int $propertyId): array
{
    if ($propertyId <= 0 || !re_table_exists($pdo, 'mod_re_property_matches')) {
        return [];
    }
    try {
        $stmt = $pdo->prepare('SELECT * FROM mod_re_properties WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $propertyId]);
        $property = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$property) {
            return [];
        }
        $profiles = re_fetch_demand_profiles($pdo, ['status' => 'active']);
        foreach ($profiles as $profile) {
            $result = re_score_property_against_demand($property, $profile);
            if (!$result['eligible']) {
                continue;
            }
            $find = $pdo->prepare('SELECT id FROM mod_re_property_matches WHERE property_id = :property_id AND demand_profile_id = :demand_profile_id LIMIT 1');
            $find->execute([':property_id' => $propertyId, ':demand_profile_id' => (int) $profile['id']]);
            $matchId = (int) ($find->fetchColumn() ?: 0);
            $payload = json_encode($result['criteria'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
            if ($matchId > 0) {
                $update = $pdo->prepare('UPDATE mod_re_property_matches SET score = :score, matched_json = :matched_json, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
                $update->execute([':score' => $result['score'], ':matched_json' => $payload, ':id' => $matchId]);
            } else {
                $insert = $pdo->prepare('INSERT INTO mod_re_property_matches (property_id, demand_profile_id, score, matched_json) VALUES (:property_id, :demand_profile_id, :score, :matched_json)');
                $insert->execute([':property_id' => $propertyId, ':demand_profile_id' => (int) $profile['id'], ':score' => $result['score'], ':matched_json' => $payload]);
            }
        }
        return re_fetch_property_matches($pdo, $propertyId);
    } catch (Throwable $e) {
        error_log('real_estate property matching failed: ' . $e->getMessage());
        return [];
    }
}

function re_fetch_property_matches(PDO $pdo, int $propertyId, int $limit = 30): array
{
    if ($propertyId <= 0 || !re_table_exists($pdo, 'mod_re_property_matches')) {
        return [];
    }
    try {
        $limit = max(1, min(100, $limit));
        $stmt = $pdo->prepare('SELECT m.*, d.name AS demand_name, d.status AS demand_status, d.transaction_type, d.property_type, d.city, d.province, d.zone_label, d.features_json, c.name AS client_name, p.name AS prospect_name FROM mod_re_property_matches m INNER JOIN mod_re_demand_profiles d ON d.id = m.demand_profile_id LEFT JOIN clients c ON c.id = d.client_id LEFT JOIN prospects p ON p.id = d.prospect_id WHERE m.property_id = :property_id ORDER BY m.score DESC, m.updated_at DESC, m.id DESC LIMIT ' . $limit);
        $stmt->execute([':property_id' => $propertyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function re_get_offer_status_options(): array
{
    return [
        'draft' => 'Borrador',
        'submitted' => 'Presentada',
        'countered' => 'Contraoferta',
        'accepted' => 'Aceptada',
        'rejected' => 'Rechazada',
        'expired' => 'Caducada',
        'withdrawn' => 'Retirada',
    ];
}

function re_get_reservation_status_options(): array
{
    return [
        'pending' => 'Pendiente de pago',
        'active' => 'Reserva activa',
        'expired' => 'Vencida',
        'cancelled' => 'Cancelada',
        'completed' => 'Cerrada',
    ];
}

function re_get_financing_status_options(): array
{
    return [
        '' => 'No indicado',
        'cash' => 'Recursos propios',
        'mortgage' => 'Financiación hipotecaria',
        'pending' => 'Pendiente de confirmar',
    ];
}

function re_fetch_property_offers(PDO $pdo, int $propertyId): array
{
    if ($propertyId <= 0 || !re_table_exists($pdo, 'mod_re_property_offers')) {
        return [];
    }
    try {
        $stmt = $pdo->prepare('SELECT o.*, c.name AS client_name, p.name AS prospect_name, cp.title AS core_proposal_title FROM mod_re_property_offers o LEFT JOIN clients c ON c.id = o.client_id LEFT JOIN prospects p ON p.id = o.prospect_id LEFT JOIN core_proposals cp ON cp.id = o.core_proposal_id WHERE o.property_id = :property_id ORDER BY o.updated_at DESC, o.id DESC');
        $stmt->execute([':property_id' => $propertyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function re_fetch_property_reservations(PDO $pdo, int $propertyId): array
{
    if ($propertyId <= 0 || !re_table_exists($pdo, 'mod_re_property_reservations')) {
        return [];
    }
    try {
        $stmt = $pdo->prepare('SELECT r.*, c.name AS client_name, p.name AS prospect_name, o.offer_reference, o.offered_price FROM mod_re_property_reservations r LEFT JOIN clients c ON c.id = r.client_id LEFT JOIN prospects p ON p.id = r.prospect_id LEFT JOIN mod_re_property_offers o ON o.id = r.offer_id WHERE r.property_id = :property_id ORDER BY r.updated_at DESC, r.id DESC');
        $stmt->execute([':property_id' => $propertyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function re_fetch_property_documents(PDO $pdo, int $propertyId): array
{
    if ($propertyId <= 0 || !re_table_exists($pdo, 'mod_re_property_documents')) {
        return [];
    }
    try {
        $stmt = $pdo->prepare('
            SELECT d.*, i.image_path AS media_path, i.label AS media_label, u.name AS validated_by_name
            FROM mod_re_property_documents d
            LEFT JOIN mod_re_images i ON i.id = d.media_id
            LEFT JOIN users u ON u.id = d.validated_by_user_id
            WHERE d.property_id = :property_id
            ORDER BY d.is_required DESC, d.due_date ASC, d.id ASC
        ');
        $stmt->execute([':property_id' => $propertyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function re_get_document_category_options(): array
{
    return [
        'legal' => 'Legal / titularidad',
        'technical' => 'Técnica / energética',
        'financial' => 'Financiera / fiscal',
        'mandate' => 'Mandato y captación',
        'closing' => 'Reserva y cierre',
        'other' => 'Otra documentación',
    ];
}

function re_get_property_compliance(PDO $pdo, int $propertyId): array
{
    $documents = re_fetch_property_documents($pdo, $propertyId);
    $today = date('Y-m-d');
    $required = 0;
    $validated = 0;
    $pending = 0;
    $expired = 0;
    $rejected = 0;
    $overdue = 0;
    $blockers = [];
    foreach ($documents as $document) {
        $status = (string) ($document['status'] ?? 'pending');
        $isRequired = !empty($document['is_required']) && $status !== 'not_applicable';
        $expiresAt = trim((string) ($document['expires_at'] ?? ''));
        $dueDate = trim((string) ($document['due_date'] ?? ''));
        $isExpired = $expiresAt !== '' && $expiresAt < $today && $status !== 'not_applicable';
        $isOverdue = $dueDate !== '' && $dueDate < $today && !in_array($status, ['validated', 'not_applicable'], true);
        if ($isExpired) {
            $expired++;
        }
        if ($isOverdue) {
            $overdue++;
        }
        if (!$isRequired) {
            continue;
        }
        $required++;
        if ($status === 'validated' && !$isExpired) {
            $validated++;
            continue;
        }
        if ($status === 'rejected') {
            $rejected++;
        } else {
            $pending++;
        }
        $reason = $isExpired ? 'Documento caducado' : ($status === 'rejected' ? 'Documento rechazado' : ($isOverdue ? 'Fecha límite vencida' : 'Pendiente de validar'));
        $blockers[] = ['label' => (string) ($document['label'] ?? 'Documento'), 'reason' => $reason];
    }
    $score = $required > 0 ? (int) round(($validated / $required) * 100) : 100;
    return [
        'score' => $score,
        'ready' => $blockers === [],
        'required' => $required,
        'validated' => $validated,
        'pending' => $pending,
        'expired' => $expired,
        'rejected' => $rejected,
        'overdue' => $overdue,
        'blockers' => $blockers,
    ];
}

function re_get_portfolio_compliance_stats(PDO $pdo): array
{
    $stats = ['properties' => 0, 'ready' => 0, 'blocked' => 0, 'expired' => 0, 'overdue' => 0];
    try {
        $stmt = $pdo->query('SELECT id FROM mod_re_properties');
        foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : []) as $propertyId) {
            $stats['properties']++;
            $compliance = re_get_property_compliance($pdo, (int) $propertyId);
            if (!empty($compliance['ready'])) {
                $stats['ready']++;
            } else {
                $stats['blocked']++;
            }
            $stats['expired'] += (int) ($compliance['expired'] ?? 0) > 0 ? 1 : 0;
            $stats['overdue'] += (int) ($compliance['overdue'] ?? 0) > 0 ? 1 : 0;
        }
    } catch (Throwable $e) {
        // El panel sigue funcionando aunque una instalación antigua no tenga checklist.
    }
    return $stats;
}

function re_seed_property_documents(PDO $pdo, int $propertyId, int $userId = 0): void
{
    if ($propertyId <= 0 || !re_table_exists($pdo, 'mod_re_property_documents')) {
        return;
    }

    $labels = re_get_property_document_type_options();
    $categoryMap = [
        'owner_id' => 'legal', 'ownership_title' => 'legal', 'simple_note' => 'legal',
        'habitability_certificate' => 'technical', 'energy_certificate' => 'technical',
        'ibi_receipt' => 'financial', 'community_receipts' => 'financial',
        'mandate_signed' => 'mandate', 'keys_receipt' => 'closing', 'other' => 'other',
    ];
    $propertyStmt = $pdo->prepare('SELECT property_type, mandate_type, has_key_holder FROM mod_re_properties WHERE id = :id LIMIT 1');
    $propertyStmt->execute([':id' => $propertyId]);
    $property = $propertyStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $required = ['owner_id', 'ownership_title', 'simple_note', 'energy_certificate', 'ibi_receipt'];
    if ((string) ($property['mandate_type'] ?? 'none') !== 'none') {
        $required[] = 'mandate_signed';
    }
    if (in_array((string) ($property['property_type'] ?? ''), ['apartment', 'house'], true)) {
        $required[] = 'habitability_certificate';
    }
    if (!empty($property['has_key_holder'])) {
        $required[] = 'keys_receipt';
    }
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $sql = $driver === 'sqlite'
        ? 'INSERT OR IGNORE INTO mod_re_property_documents (property_id, document_type, category, label, is_required, created_by_user_id) VALUES (:property_id, :document_type, :category, :label, :is_required, :created_by_user_id)'
        : 'INSERT INTO mod_re_property_documents (property_id, document_type, category, label, is_required, created_by_user_id) VALUES (:property_id, :document_type, :category, :label, :is_required, :created_by_user_id) ON DUPLICATE KEY UPDATE label = VALUES(label), category = VALUES(category)';
    try {
        $stmt = $pdo->prepare($sql);
        foreach ($labels as $type => $label) {
            $stmt->execute([
                ':property_id' => $propertyId,
                ':document_type' => $type,
                ':category' => $categoryMap[$type] ?? 'other',
                ':label' => $label,
                ':is_required' => in_array($type, $required, true) ? 1 : 0,
                ':created_by_user_id' => $userId > 0 ? $userId : null,
            ]);
        }
        $dynamicTypes = ['mandate_signed', 'habitability_certificate', 'keys_receipt'];
        $syncStmt = $pdo->prepare('UPDATE mod_re_property_documents SET is_required = :is_required, updated_at = CURRENT_TIMESTAMP WHERE property_id = :property_id AND document_type = :document_type');
        foreach ($dynamicTypes as $type) {
            $syncStmt->execute([
                ':property_id' => $propertyId,
                ':document_type' => $type,
                ':is_required' => in_array($type, $required, true) ? 1 : 0,
            ]);
        }
    } catch (Throwable $e) {
        error_log('real_estate document checklist seed failed: ' . $e->getMessage());
    }
}

function re_get_visibility_options(): array
{
    return [
        'public' => 'Visible en portal',
        'private' => 'Privado cliente',
        'internal' => 'Interno',
    ];
}

function re_get_energy_rating_options(): array
{
    return [
        '' => 'Sin indicar',
        'A' => 'A',
        'B' => 'B',
        'C' => 'C',
        'D' => 'D',
        'E' => 'E',
        'F' => 'F',
        'G' => 'G',
    ];
}

function re_get_energy_scale_options(): array
{
    return [
        '' => 'Sin indicar',
        'A' => 'A',
        'B' => 'B',
        'C' => 'C',
        'D' => 'D',
        'E' => 'E',
        'F' => 'F',
        'G' => 'G',
        'EXENTO' => 'Exento',
        'NO_DISPONIBLE' => 'No disponible',
    ];
}

function re_get_orientation_options(): array
{
    return [
        '' => 'Sin indicar',
        'norte' => 'Norte',
        'sur' => 'Sur',
        'este' => 'Este',
        'oeste' => 'Oeste',
        'noreste' => 'Noreste',
        'noroeste' => 'Noroeste',
        'sureste' => 'Sureste',
        'suroeste' => 'Suroeste',
        'varias' => 'Varias orientaciones',
    ];
}

function re_get_housing_use_options(): array
{
    return [
        '' => 'Sin indicar',
        'habitual' => 'Vivienda habitual',
        'segunda_residencia' => 'Segunda residencia',
        'inversion' => 'Inversión',
        'alquiler_turistico' => 'Alquiler turístico',
        'otro' => 'Otro uso',
    ];
}

function re_get_feature_options(): array
{
    return [
        'acceso_movilidad_reducida' => 'Acceso movilidad reducida',
        'aire_acondicionado' => 'Aire acondicionado',
        'aire_central' => 'Aire central',
        'alarma' => 'Alarma',
        'alarma_incendio' => 'Alarma contra incendios',
        'alarma_antirobo' => 'Alarma antirrobo',
        'armario_empotrado' => 'Armario empotrado',
        'ascensor' => 'Ascensor',
        'balcon' => 'Balcón',
        'barbacoa' => 'Barbacoa',
        'bodega' => 'Bodega',
        'calefaccion' => 'Calefacción',
        'calefaccion_central' => 'Calefacción central',
        'chimenea' => 'Chimenea',
        'cocina_equipada' => 'Cocina equipada',
        'garaje' => 'Garaje',
        'jardin' => 'Jardín',
        'lavadero' => 'Lavadero',
        'piscina' => 'Piscina',
        'planta_baja' => 'Planta baja',
        'puerta_blindada' => 'Puerta blindada',
        'suelos_madera' => 'Suelos de madera',
        'terraza' => 'Terraza',
        'trastero' => 'Trastero',
        'vistas_mar' => 'Vistas al mar',
        'zona_infantil' => 'Zona infantil',
    ];
}

function re_decode_features(?string $value): array
{
    $raw = trim((string) $value);
    if ($raw === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    $items = is_array($decoded) ? $decoded : preg_split('/[,\n]+/', $raw);
    $allowed = re_get_feature_options();
    $features = [];
    foreach ($items ?: [] as $item) {
        $key = is_array($item) ? (string) ($item['value'] ?? '') : (string) $item;
        $key = trim($key);
        if ($key !== '' && isset($allowed[$key])) {
            $features[$key] = true;
        }
    }

    return array_keys($features);
}

function re_encode_features(array $features): string
{
    $allowed = re_get_feature_options();
    $normalized = [];
    foreach ($features as $feature) {
        $key = trim((string) $feature);
        if ($key !== '' && isset($allowed[$key])) {
            $normalized[$key] = true;
        }
    }

    return json_encode(array_keys($normalized), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
}

function re_media_kind_options(): array
{
    return [
        'photo' => 'Fotos',
        'video' => 'Vídeo',
        'tour360' => 'Tour 360',
        'plan' => 'Planos',
        'document' => 'Documentos internos',
    ];
}

function re_get_property_type_label(string $type): string
{
    $options = re_get_property_type_options();
    return $options[$type] ?? $type;
}

function re_get_transaction_type_label(string $type): string
{
    $options = re_get_transaction_type_options();
    return $options[$type] ?? $type;
}

function re_get_status_label(string $status): string
{
    $options = re_get_status_options();
    return $options[$status] ?? $status;
}

function re_get_visibility_label(string $status): string
{
    $options = re_get_visibility_options();
    return $options[$status] ?? $status;
}

function re_get_price_label(array $property, bool $suffix = true): string
{
    if (!empty($property['price_on_request']) || (float) ($property['price'] ?? 0) <= 0) {
        return 'A consultar';
    }

    return number_format((float) $property['price'], 0, ',', '.') . ($suffix ? ' €' : '');
}

function re_get_public_title(array $property): string
{
    if (!empty($property['use_title_on_web'])) {
        return trim((string) ($property['title'] ?? '')) ?: 'Inmueble';
    }

    return 'Inmueble ' . (string) (($property['ref_code'] ?? '') ?: ($property['id'] ?? ''));
}

function re_get_public_description(array $property): string
{
    $description = trim((string) ($property['description'] ?? ''));
    if ($description === '') {
        return '';
    }

    return trim(html_entity_decode(strip_tags($description), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function re_slugify(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return 'inmueble';
    }

    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if (is_string($converted) && $converted !== '') {
            $value = $converted;
        }
    }

    $value = strtolower($value);
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    $value = trim($value, '-');

    return $value !== '' ? $value : 'inmueble';
}

function re_get_table_columns(PDO $pdo, string $table): array
{
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    $columns = [];

    if ($driver === 'sqlite') {
        $stmt = $pdo->query('PRAGMA table_info(' . $table . ')');
        foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
            $name = (string) ($row['name'] ?? '');
            if ($name !== '') {
                $columns[$name] = true;
            }
        }
    } else {
        $stmt = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $table) . '`');
        foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
            $name = (string) ($row['Field'] ?? '');
            if ($name !== '') {
                $columns[$name] = true;
            }
        }
    }

    return $columns;
}

function re_get_table_indexes(PDO $pdo, string $table): array
{
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    $indexes = [];
    if ($driver === 'sqlite') {
        $stmt = $pdo->query('PRAGMA index_list(' . $table . ')');
        foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
            $name = (string) ($row['name'] ?? '');
            if ($name !== '') {
                $indexes[$name] = true;
            }
        }
    } else {
        $stmt = $pdo->query('SHOW INDEX FROM `' . str_replace('`', '``', $table) . '`');
        foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
            $name = (string) ($row['Key_name'] ?? '');
            if ($name !== '') {
                $indexes[$name] = true;
            }
        }
    }

    return $indexes;
}

function re_table_exists(PDO $pdo, string $table): bool
{
    try {
        return re_get_table_columns($pdo, $table) !== [];
    } catch (Throwable $e) {
        return false;
    }
}

function re_has_column(PDO $pdo, string $table, string $column): bool
{
    $columns = re_get_table_columns($pdo, $table);
    return isset($columns[$column]);
}

function re_has_index(PDO $pdo, string $table, string $index): bool
{
    $indexes = re_get_table_indexes($pdo, $table);
    return isset($indexes[$index]);
}

function re_exec_schema(PDO $pdo, string $sql): void
{
    try {
        $pdo->exec($sql);
    } catch (Throwable $e) {
        error_log('real_estate schema update failed: ' . $e->getMessage() . ' | SQL: ' . $sql);
    }
}

function re_property_exists(PDO $pdo, int $propertyId): bool
{
    if ($propertyId <= 0) {
        return false;
    }
    try {
        $stmt = $pdo->prepare('SELECT id FROM mod_re_properties WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $propertyId]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function re_record_activity(PDO $pdo, int $propertyId, string $eventType, string $title, string $description = '', array $metadata = [], int $userId = 0): bool
{
    if ($propertyId <= 0 || trim($title) === '') {
        return false;
    }

    try {
        $stmt = $pdo->prepare('
            INSERT INTO mod_re_property_activity
                (property_id, event_type, title, description, metadata_json, created_by_user_id)
            VALUES
                (:property_id, :event_type, :title, :description, :metadata_json, :created_by_user_id)
        ');
        $stmt->execute([
            ':property_id' => $propertyId,
            ':event_type' => substr(preg_replace('/[^a-z0-9_]+/i', '_', strtolower(trim($eventType))) ?: 'event', 0, 50),
            ':title' => mb_substr(trim($title), 0, 220, 'UTF-8'),
            ':description' => trim($description) !== '' ? mb_substr(trim($description), 0, 4000, 'UTF-8') : null,
            ':metadata_json' => $metadata !== [] ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            ':created_by_user_id' => $userId > 0 ? $userId : null,
        ]);
        return true;
    } catch (Throwable $e) {
        error_log('real_estate activity record failed: ' . $e->getMessage());
        return false;
    }
}

function re_fetch_property_timeline(PDO $pdo, int $propertyId, int $limit = 60): array
{
    if ($propertyId <= 0) {
        return [];
    }

    $limit = max(1, min(200, $limit));
    $items = [];
    $ref = (string) $propertyId;

    try {
        $stmt = $pdo->prepare('
            SELECT a.id, a.event_type AS item_type, a.title, a.description, a.metadata_json,
                   a.created_at, u.name AS user_name
            FROM mod_re_property_activity a
            LEFT JOIN users u ON u.id = a.created_by_user_id
            WHERE a.property_id = :property_id
            ORDER BY a.created_at DESC, a.id DESC
            LIMIT 200
        ');
        $stmt->execute([':property_id' => $propertyId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'item_type' => (string) ($row['item_type'] ?? 'event'),
                'title' => (string) ($row['title'] ?? 'Actividad'),
                'description' => (string) ($row['description'] ?? ''),
                'status' => '',
                'priority' => '',
                'due_at' => '',
                'created_at' => (string) ($row['created_at'] ?? ''),
                'user_name' => (string) ($row['user_name'] ?? ''),
                'metadata_json' => (string) ($row['metadata_json'] ?? ''),
            ];
        }
    } catch (Throwable $e) {
        // La actividad propia se omite en instalaciones antiguas hasta completar su actualización.
    }

    if (re_table_exists($pdo, 'core_notes') && re_has_column($pdo, 'core_notes', 'source_type') && re_has_column($pdo, 'core_notes', 'source_module') && re_has_column($pdo, 'core_notes', 'source_ref')) {
        try {
            $stmt = $pdo->prepare('
                SELECT n.id, n.title, n.content AS description, n.category, n.created_at,
                       u.name AS user_name
                FROM core_notes n
                LEFT JOIN users u ON u.id = n.created_by_user_id
                WHERE n.source_type = \'property\'
                  AND n.source_module = \'real_estate\'
                  AND n.source_ref = :source_ref
                ORDER BY n.created_at DESC, n.id DESC
                LIMIT 200
            ');
            $stmt->execute([':source_ref' => $ref]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $items[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'item_type' => 'note',
                    'title' => (string) ($row['title'] ?? 'Nota'),
                    'description' => (string) ($row['description'] ?? ''),
                    'status' => '',
                    'priority' => '',
                    'due_at' => '',
                    'created_at' => (string) ($row['created_at'] ?? ''),
                    'user_name' => (string) ($row['user_name'] ?? ''),
                    'metadata_json' => json_encode(['category' => (string) ($row['category'] ?? 'General')], JSON_UNESCAPED_UNICODE),
                ];
            }
        } catch (Throwable $e) {
            // Las notas son opcionales en instalaciones que aún no han habilitado core_notes.
        }
    }

    if (re_table_exists($pdo, 'tasks') && re_has_column($pdo, 'tasks', 'source_type') && re_has_column($pdo, 'tasks', 'source_id')) {
        try {
            $stmt = $pdo->prepare('
                SELECT t.id, t.title, t.description, t.status, t.priority, t.due_at, t.created_at,
                       u.name AS user_name
                FROM tasks t
                LEFT JOIN users u ON u.id = t.created_by_user_id
                WHERE t.source_type = \'real_estate\' AND t.source_id = :source_id
                ORDER BY COALESCE(t.due_at, t.created_at) ASC, t.id DESC
                LIMIT 200
            ');
            $stmt->execute([':source_id' => $propertyId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $items[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'item_type' => 'task',
                    'title' => (string) ($row['title'] ?? 'Tarea'),
                    'description' => (string) ($row['description'] ?? ''),
                    'status' => (string) ($row['status'] ?? ''),
                    'priority' => (string) ($row['priority'] ?? ''),
                    'due_at' => (string) ($row['due_at'] ?? ''),
                    'created_at' => (string) ($row['created_at'] ?? ''),
                    'user_name' => (string) ($row['user_name'] ?? ''),
                    'metadata_json' => '',
                ];
            }
        } catch (Throwable $e) {
            // Las tareas no bloquean la consulta de la línea temporal.
        }
    }

    usort($items, static function (array $a, array $b): int {
        $aTime = strtotime((string) ($a['created_at'] ?? '')) ?: 0;
        $bTime = strtotime((string) ($b['created_at'] ?? '')) ?: 0;
        return ($bTime <=> $aTime) ?: ((int) ($b['id'] ?? 0) <=> (int) ($a['id'] ?? 0));
    });

    return array_slice($items, 0, $limit);
}

function re_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $table = 'mod_re_properties';
    $columns = re_get_table_columns($pdo, $table);
    if ($columns === []) {
        $done = true;
        return;
    }

    if ($driver === 'sqlite') {
        re_exec_schema($pdo, '
            CREATE TABLE IF NOT EXISTS mod_re_property_activity (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                property_id INTEGER NOT NULL,
                event_type TEXT NOT NULL,
                title TEXT NOT NULL,
                description TEXT NULL,
                metadata_json TEXT NULL,
                created_by_user_id INTEGER NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
                FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            )
        ');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_activity_property_date ON mod_re_property_activity(property_id, created_at, id)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_activity_type ON mod_re_property_activity(event_type)');
    } else {
        re_exec_schema($pdo, '
            CREATE TABLE IF NOT EXISTS mod_re_property_activity (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                property_id INT UNSIGNED NOT NULL,
                event_type VARCHAR(50) NOT NULL,
                title VARCHAR(220) NOT NULL,
                description TEXT NULL,
                metadata_json LONGTEXT NULL,
                created_by_user_id INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_re_activity_property_date (property_id, created_at, id),
                KEY idx_re_activity_type (event_type),
                CONSTRAINT fk_re_activity_property FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
                CONSTRAINT fk_re_activity_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    }

    if ($driver === 'sqlite') {
        re_exec_schema($pdo, '
            CREATE TABLE IF NOT EXISTS mod_re_property_documents (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                property_id INTEGER NOT NULL,
                document_type TEXT NOT NULL,
                category TEXT NOT NULL DEFAULT \'legal\',
                label TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT \'pending\',
                is_required INTEGER NOT NULL DEFAULT 1,
                due_date TEXT NULL,
                issued_at TEXT NULL,
                expires_at TEXT NULL,
                received_at TEXT NULL,
                validated_at TEXT NULL,
                media_id INTEGER NULL,
                notes TEXT NULL,
                validation_notes TEXT NULL,
                validated_by_user_id INTEGER NULL,
                created_by_user_id INTEGER NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (property_id, document_type),
                FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
                FOREIGN KEY (media_id) REFERENCES mod_re_images(id) ON DELETE SET NULL,
                FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY (validated_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            )
        ');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_documents_property_status ON mod_re_property_documents(property_id, status)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_documents_due_date ON mod_re_property_documents(due_date)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_documents_expiry ON mod_re_property_documents(expires_at, status)');
    } else {
        re_exec_schema($pdo, '
            CREATE TABLE IF NOT EXISTS mod_re_property_documents (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                property_id INT UNSIGNED NOT NULL,
                document_type VARCHAR(50) NOT NULL,
                category VARCHAR(30) NOT NULL DEFAULT \'legal\',
                label VARCHAR(190) NOT NULL,
                status VARCHAR(30) NOT NULL DEFAULT \'pending\',
                is_required TINYINT(1) NOT NULL DEFAULT 1,
                due_date DATE NULL,
                issued_at DATE NULL,
                expires_at DATE NULL,
                received_at DATETIME NULL,
                validated_at DATETIME NULL,
                media_id INT UNSIGNED NULL,
                notes TEXT NULL,
                validation_notes TEXT NULL,
                validated_by_user_id INT UNSIGNED NULL,
                created_by_user_id INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_re_document_type (property_id, document_type),
                KEY idx_re_documents_property_status (property_id, status),
                KEY idx_re_documents_due_date (due_date),
                KEY idx_re_documents_expiry (expires_at, status),
                CONSTRAINT fk_re_document_property FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
                CONSTRAINT fk_re_document_media FOREIGN KEY (media_id) REFERENCES mod_re_images(id) ON DELETE SET NULL,
                CONSTRAINT fk_re_document_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
                CONSTRAINT fk_re_document_validator FOREIGN KEY (validated_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    }

    if ($driver === 'sqlite') {
        re_exec_schema($pdo, '
            CREATE TABLE IF NOT EXISTS mod_re_property_visits (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                property_id INTEGER NOT NULL,
                calendar_event_id INTEGER NULL,
                client_id INTEGER NULL,
                prospect_id INTEGER NULL,
                agent_user_id INTEGER NULL,
                visitor_name TEXT NULL,
                visitor_email TEXT NULL,
                visitor_phone TEXT NULL,
                status TEXT NOT NULL DEFAULT \'scheduled\',
                result TEXT NULL,
                feedback TEXT NULL,
                rating INTEGER NULL,
                created_by_user_id INTEGER NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
                FOREIGN KEY (calendar_event_id) REFERENCES core_calendar_events(id) ON DELETE SET NULL,
                FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
                FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
                FOREIGN KEY (agent_user_id) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            )
        ');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_visits_property_start ON mod_re_property_visits(property_id, calendar_event_id)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_visits_status ON mod_re_property_visits(status)');
    } else {
        re_exec_schema($pdo, '
            CREATE TABLE IF NOT EXISTS mod_re_property_visits (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                property_id INT UNSIGNED NOT NULL,
                calendar_event_id INT UNSIGNED NULL,
                client_id INT UNSIGNED NULL,
                prospect_id INT UNSIGNED NULL,
                agent_user_id INT UNSIGNED NULL,
                visitor_name VARCHAR(190) NULL,
                visitor_email VARCHAR(190) NULL,
                visitor_phone VARCHAR(80) NULL,
                status VARCHAR(30) NOT NULL DEFAULT \'scheduled\',
                result VARCHAR(30) NULL,
                feedback TEXT NULL,
                rating TINYINT UNSIGNED NULL,
                created_by_user_id INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_re_visits_property_start (property_id, calendar_event_id),
                KEY idx_re_visits_status (status),
                CONSTRAINT fk_re_visit_property FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
                CONSTRAINT fk_re_visit_event FOREIGN KEY (calendar_event_id) REFERENCES core_calendar_events(id) ON DELETE SET NULL,
                CONSTRAINT fk_re_visit_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
                CONSTRAINT fk_re_visit_prospect FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
                CONSTRAINT fk_re_visit_agent FOREIGN KEY (agent_user_id) REFERENCES users(id) ON DELETE SET NULL,
                CONSTRAINT fk_re_visit_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    }

    if ($driver === 'sqlite') {
        re_exec_schema($pdo, '
            CREATE TABLE IF NOT EXISTS mod_re_demand_profiles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                prospect_id INTEGER NULL,
                client_id INTEGER NULL,
                name TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT \'active\',
                transaction_type TEXT NULL,
                property_type TEXT NULL,
                min_price REAL NULL,
                max_price REAL NULL,
                min_bedrooms INTEGER NULL,
                max_bedrooms INTEGER NULL,
                min_bathrooms INTEGER NULL,
                max_bathrooms INTEGER NULL,
                min_surface_area INTEGER NULL,
                max_surface_area INTEGER NULL,
                country TEXT NULL,
                province TEXT NULL,
                city TEXT NULL,
                zone_label TEXT NULL,
                features_json TEXT NULL,
                notes TEXT NULL,
                alert_enabled INTEGER NOT NULL DEFAULT 1,
                created_by_user_id INTEGER NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
                FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
                FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            )
        ');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_demand_status ON mod_re_demand_profiles(status, updated_at)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_demand_prospect ON mod_re_demand_profiles(prospect_id)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_demand_client ON mod_re_demand_profiles(client_id)');
        re_exec_schema($pdo, '
            CREATE TABLE IF NOT EXISTS mod_re_property_matches (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                property_id INTEGER NOT NULL,
                demand_profile_id INTEGER NOT NULL,
                score INTEGER NOT NULL DEFAULT 0,
                matched_json TEXT NULL,
                status TEXT NOT NULL DEFAULT \'new\',
                last_notified_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (property_id, demand_profile_id),
                FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
                FOREIGN KEY (demand_profile_id) REFERENCES mod_re_demand_profiles(id) ON DELETE CASCADE
            )
        ');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_matches_property_score ON mod_re_property_matches(property_id, score)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_matches_demand_status ON mod_re_property_matches(demand_profile_id, status)');
    } else {
        re_exec_schema($pdo, '
            CREATE TABLE IF NOT EXISTS mod_re_demand_profiles (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                prospect_id INT UNSIGNED NULL,
                client_id INT UNSIGNED NULL,
                name VARCHAR(190) NOT NULL,
                status VARCHAR(30) NOT NULL DEFAULT \'active\',
                transaction_type VARCHAR(30) NULL,
                property_type VARCHAR(40) NULL,
                min_price DECIMAL(12,2) NULL,
                max_price DECIMAL(12,2) NULL,
                min_bedrooms INT NULL,
                max_bedrooms INT NULL,
                min_bathrooms INT NULL,
                max_bathrooms INT NULL,
                min_surface_area INT NULL,
                max_surface_area INT NULL,
                country VARCHAR(120) NULL,
                province VARCHAR(120) NULL,
                city VARCHAR(120) NULL,
                zone_label VARCHAR(120) NULL,
                features_json TEXT NULL,
                notes TEXT NULL,
                alert_enabled TINYINT(1) NOT NULL DEFAULT 1,
                created_by_user_id INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_re_demand_status (status, updated_at),
                KEY idx_re_demand_prospect (prospect_id),
                KEY idx_re_demand_client (client_id),
                CONSTRAINT fk_re_demand_prospect FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
                CONSTRAINT fk_re_demand_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
                CONSTRAINT fk_re_demand_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
        re_exec_schema($pdo, '
            CREATE TABLE IF NOT EXISTS mod_re_property_matches (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                property_id INT UNSIGNED NOT NULL,
                demand_profile_id INT UNSIGNED NOT NULL,
                score TINYINT UNSIGNED NOT NULL DEFAULT 0,
                matched_json TEXT NULL,
                status VARCHAR(30) NOT NULL DEFAULT \'new\',
                last_notified_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_re_property_demand_match (property_id, demand_profile_id),
                KEY idx_re_matches_property_score (property_id, score),
                KEY idx_re_matches_demand_status (demand_profile_id, status),
                CONSTRAINT fk_re_match_property FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
                CONSTRAINT fk_re_match_demand FOREIGN KEY (demand_profile_id) REFERENCES mod_re_demand_profiles(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    }

    if ($driver === 'sqlite') {
        re_exec_schema($pdo, '
            CREATE TABLE IF NOT EXISTS mod_re_property_offers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                property_id INTEGER NOT NULL,
                client_id INTEGER NULL,
                prospect_id INTEGER NULL,
                core_proposal_id INTEGER NULL,
                offer_reference TEXT NULL,
                status TEXT NOT NULL DEFAULT \'draft\',
                offered_price REAL NOT NULL DEFAULT 0,
                deposit_amount REAL NULL,
                counter_offer_price REAL NULL,
                valid_until TEXT NULL,
                financing_status TEXT NULL,
                conditions TEXT NULL,
                submitted_at DATETIME NULL,
                responded_at DATETIME NULL,
                created_by_user_id INTEGER NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
                FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
                FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
                FOREIGN KEY (core_proposal_id) REFERENCES core_proposals(id) ON DELETE SET NULL,
                FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            )
        ');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_offers_property_status ON mod_re_property_offers(property_id, status, updated_at)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_offers_client ON mod_re_property_offers(client_id)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_offers_prospect ON mod_re_property_offers(prospect_id)');
        re_exec_schema($pdo, '
            CREATE TABLE IF NOT EXISTS mod_re_property_reservations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                property_id INTEGER NOT NULL,
                offer_id INTEGER NULL,
                client_id INTEGER NULL,
                prospect_id INTEGER NULL,
                status TEXT NOT NULL DEFAULT \'pending\',
                reservation_price REAL NOT NULL DEFAULT 0,
                deposit_amount REAL NULL,
                expires_at TEXT NULL,
                paid_at DATETIME NULL,
                cancelled_at DATETIME NULL,
                completed_at DATETIME NULL,
                contract_reference TEXT NULL,
                closing_notes TEXT NULL,
                created_by_user_id INTEGER NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
                FOREIGN KEY (offer_id) REFERENCES mod_re_property_offers(id) ON DELETE SET NULL,
                FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
                FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
                FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            )
        ');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_reservations_property_status ON mod_re_property_reservations(property_id, status, updated_at)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_reservations_expiry ON mod_re_property_reservations(expires_at, status)');
    } else {
        re_exec_schema($pdo, '
            CREATE TABLE IF NOT EXISTS mod_re_property_offers (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                property_id INT UNSIGNED NOT NULL,
                client_id INT UNSIGNED NULL,
                prospect_id INT UNSIGNED NULL,
                core_proposal_id BIGINT UNSIGNED NULL,
                offer_reference VARCHAR(80) NULL,
                status VARCHAR(30) NOT NULL DEFAULT \'draft\',
                offered_price DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                deposit_amount DECIMAL(14,2) NULL,
                counter_offer_price DECIMAL(14,2) NULL,
                valid_until DATE NULL,
                financing_status VARCHAR(30) NULL,
                conditions TEXT NULL,
                submitted_at DATETIME NULL,
                responded_at DATETIME NULL,
                created_by_user_id INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_re_offers_property_status (property_id, status, updated_at),
                KEY idx_re_offers_client (client_id),
                KEY idx_re_offers_prospect (prospect_id),
                CONSTRAINT fk_re_offer_property FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
                CONSTRAINT fk_re_offer_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
                CONSTRAINT fk_re_offer_prospect FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
                CONSTRAINT fk_re_offer_proposal FOREIGN KEY (core_proposal_id) REFERENCES core_proposals(id) ON DELETE SET NULL,
                CONSTRAINT fk_re_offer_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
        re_exec_schema($pdo, '
            CREATE TABLE IF NOT EXISTS mod_re_property_reservations (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                property_id INT UNSIGNED NOT NULL,
                offer_id INT UNSIGNED NULL,
                client_id INT UNSIGNED NULL,
                prospect_id INT UNSIGNED NULL,
                status VARCHAR(30) NOT NULL DEFAULT \'pending\',
                reservation_price DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                deposit_amount DECIMAL(14,2) NULL,
                expires_at DATETIME NULL,
                paid_at DATETIME NULL,
                cancelled_at DATETIME NULL,
                completed_at DATETIME NULL,
                contract_reference VARCHAR(120) NULL,
                closing_notes TEXT NULL,
                created_by_user_id INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_re_reservations_property_status (property_id, status, updated_at),
                KEY idx_re_reservations_expiry (expires_at, status),
                CONSTRAINT fk_re_reservation_property FOREIGN KEY (property_id) REFERENCES mod_re_properties(id) ON DELETE CASCADE,
                CONSTRAINT fk_re_reservation_offer FOREIGN KEY (offer_id) REFERENCES mod_re_property_offers(id) ON DELETE SET NULL,
                CONSTRAINT fk_re_reservation_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
                CONSTRAINT fk_re_reservation_prospect FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
                CONSTRAINT fk_re_reservation_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    }

    try {
        $taskColumns = re_get_table_columns($pdo, 'tasks');
        if ($driver === 'sqlite') {
            if (!isset($taskColumns['source_type'])) {
                re_exec_schema($pdo, 'ALTER TABLE tasks ADD COLUMN source_type TEXT NULL');
            }
            if (!isset($taskColumns['source_id'])) {
                re_exec_schema($pdo, 'ALTER TABLE tasks ADD COLUMN source_id INTEGER NULL');
            }
            re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_tasks_real_estate_source ON tasks(source_type, source_id)');
        } elseif ($taskColumns !== []) {
            if (!isset($taskColumns['source_type'])) {
                re_exec_schema($pdo, 'ALTER TABLE tasks ADD COLUMN source_type VARCHAR(40) NULL');
            }
            if (!isset($taskColumns['source_id'])) {
                re_exec_schema($pdo, 'ALTER TABLE tasks ADD COLUMN source_id BIGINT UNSIGNED NULL');
            }
            if (!re_has_index($pdo, 'tasks', 'idx_tasks_real_estate_source')) {
                re_exec_schema($pdo, 'CREATE INDEX idx_tasks_real_estate_source ON tasks(source_type, source_id)');
            }
        }
    } catch (Throwable $e) {
        error_log('real_estate task source link update failed: ' . $e->getMessage());
    }

    $wanted = $driver === 'sqlite'
        ? [
            'slug' => "ALTER TABLE mod_re_properties ADD COLUMN slug TEXT NULL",
            'postal_code' => "ALTER TABLE mod_re_properties ADD COLUMN postal_code TEXT NULL",
            'province' => "ALTER TABLE mod_re_properties ADD COLUMN province TEXT NULL",
            'neighborhood' => "ALTER TABLE mod_re_properties ADD COLUMN neighborhood TEXT NULL",
            'zone_label' => "ALTER TABLE mod_re_properties ADD COLUMN zone_label TEXT NULL",
            'latitude' => "ALTER TABLE mod_re_properties ADD COLUMN latitude REAL NULL",
            'longitude' => "ALTER TABLE mod_re_properties ADD COLUMN longitude REAL NULL",
            'agent_user_id' => "ALTER TABLE mod_re_properties ADD COLUMN agent_user_id INTEGER NULL",
            'year_built' => "ALTER TABLE mod_re_properties ADD COLUMN year_built INTEGER NULL",
            'floor_label' => "ALTER TABLE mod_re_properties ADD COLUMN floor_label TEXT NULL",
            'energy_rating' => "ALTER TABLE mod_re_properties ADD COLUMN energy_rating TEXT NULL",
            'has_elevator' => "ALTER TABLE mod_re_properties ADD COLUMN has_elevator INTEGER NOT NULL DEFAULT 0",
            'has_terrace' => "ALTER TABLE mod_re_properties ADD COLUMN has_terrace INTEGER NOT NULL DEFAULT 0",
            'has_parking' => "ALTER TABLE mod_re_properties ADD COLUMN has_parking INTEGER NOT NULL DEFAULT 0",
            'has_storage_room' => "ALTER TABLE mod_re_properties ADD COLUMN has_storage_room INTEGER NOT NULL DEFAULT 0",
            'is_exclusive' => "ALTER TABLE mod_re_properties ADD COLUMN is_exclusive INTEGER NOT NULL DEFAULT 0",
            'visibility_state' => "ALTER TABLE mod_re_properties ADD COLUMN visibility_state TEXT NOT NULL DEFAULT 'public'",
            'captured_at' => "ALTER TABLE mod_re_properties ADD COLUMN captured_at TEXT NULL",
        ]
        : [
            'slug' => "ALTER TABLE mod_re_properties ADD COLUMN slug VARCHAR(190) NULL",
            'postal_code' => "ALTER TABLE mod_re_properties ADD COLUMN postal_code VARCHAR(20) NULL",
            'province' => "ALTER TABLE mod_re_properties ADD COLUMN province VARCHAR(120) NULL",
            'neighborhood' => "ALTER TABLE mod_re_properties ADD COLUMN neighborhood VARCHAR(120) NULL",
            'zone_label' => "ALTER TABLE mod_re_properties ADD COLUMN zone_label VARCHAR(120) NULL",
            'latitude' => "ALTER TABLE mod_re_properties ADD COLUMN latitude DECIMAL(10,7) NULL",
            'longitude' => "ALTER TABLE mod_re_properties ADD COLUMN longitude DECIMAL(10,7) NULL",
            'agent_user_id' => "ALTER TABLE mod_re_properties ADD COLUMN agent_user_id INT UNSIGNED NULL",
            'year_built' => "ALTER TABLE mod_re_properties ADD COLUMN year_built INT NULL",
            'floor_label' => "ALTER TABLE mod_re_properties ADD COLUMN floor_label VARCHAR(50) NULL",
            'energy_rating' => "ALTER TABLE mod_re_properties ADD COLUMN energy_rating VARCHAR(8) NULL",
            'has_elevator' => "ALTER TABLE mod_re_properties ADD COLUMN has_elevator TINYINT(1) NOT NULL DEFAULT 0",
            'has_terrace' => "ALTER TABLE mod_re_properties ADD COLUMN has_terrace TINYINT(1) NOT NULL DEFAULT 0",
            'has_parking' => "ALTER TABLE mod_re_properties ADD COLUMN has_parking TINYINT(1) NOT NULL DEFAULT 0",
            'has_storage_room' => "ALTER TABLE mod_re_properties ADD COLUMN has_storage_room TINYINT(1) NOT NULL DEFAULT 0",
            'is_exclusive' => "ALTER TABLE mod_re_properties ADD COLUMN is_exclusive TINYINT(1) NOT NULL DEFAULT 0",
            'visibility_state' => "ALTER TABLE mod_re_properties ADD COLUMN visibility_state ENUM('public','private','internal') NOT NULL DEFAULT 'public'",
            'captured_at' => "ALTER TABLE mod_re_properties ADD COLUMN captured_at DATETIME NULL",
        ];

    $extraWanted = $driver === 'sqlite'
        ? [
            'country' => "ALTER TABLE mod_re_properties ADD COLUMN country TEXT NULL",
            'building_block' => "ALTER TABLE mod_re_properties ADD COLUMN building_block TEXT NULL",
            'staircase_label' => "ALTER TABLE mod_re_properties ADD COLUMN staircase_label TEXT NULL",
            'height_label' => "ALTER TABLE mod_re_properties ADD COLUMN height_label TEXT NULL",
            'door_label' => "ALTER TABLE mod_re_properties ADD COLUMN door_label TEXT NULL",
            'usable_area' => "ALTER TABLE mod_re_properties ADD COLUMN usable_area INTEGER NULL",
            'built_area' => "ALTER TABLE mod_re_properties ADD COLUMN built_area INTEGER NULL",
            'toilets' => "ALTER TABLE mod_re_properties ADD COLUMN toilets INTEGER NULL DEFAULT 0",
            'balconies' => "ALTER TABLE mod_re_properties ADD COLUMN balconies INTEGER NULL DEFAULT 0",
            'terrace_count' => "ALTER TABLE mod_re_properties ADD COLUMN terrace_count INTEGER NULL DEFAULT 0",
            'community_fee' => "ALTER TABLE mod_re_properties ADD COLUMN community_fee REAL NULL",
            'community_fee_public' => "ALTER TABLE mod_re_properties ADD COLUMN community_fee_public INTEGER NOT NULL DEFAULT 0",
            'ibi_fee' => "ALTER TABLE mod_re_properties ADD COLUMN ibi_fee REAL NULL",
            'ibi_fee_public' => "ALTER TABLE mod_re_properties ADD COLUMN ibi_fee_public INTEGER NOT NULL DEFAULT 0",
            'price_on_request' => "ALTER TABLE mod_re_properties ADD COLUMN price_on_request INTEGER NOT NULL DEFAULT 0",
            'habitability_certificate' => "ALTER TABLE mod_re_properties ADD COLUMN habitability_certificate TEXT NULL",
            'key_delivery_date' => "ALTER TABLE mod_re_properties ADD COLUMN key_delivery_date TEXT NULL",
            'housing_use' => "ALTER TABLE mod_re_properties ADD COLUMN housing_use TEXT NULL",
            'orientation' => "ALTER TABLE mod_re_properties ADD COLUMN orientation TEXT NULL",
            'storage_detail' => "ALTER TABLE mod_re_properties ADD COLUMN storage_detail TEXT NULL",
            'garage_detail' => "ALTER TABLE mod_re_properties ADD COLUMN garage_detail TEXT NULL",
            'land_detail' => "ALTER TABLE mod_re_properties ADD COLUMN land_detail TEXT NULL",
            'internal_notes' => "ALTER TABLE mod_re_properties ADD COLUMN internal_notes TEXT NULL",
            'owner_internal_notes' => "ALTER TABLE mod_re_properties ADD COLUMN owner_internal_notes TEXT NULL",
            'has_key_holder' => "ALTER TABLE mod_re_properties ADD COLUMN has_key_holder INTEGER NOT NULL DEFAULT 0",
            'key_holder_detail' => "ALTER TABLE mod_re_properties ADD COLUMN key_holder_detail TEXT NULL",
            'honorarios_percent' => "ALTER TABLE mod_re_properties ADD COLUMN honorarios_percent REAL NULL",
            'commission_fixed' => "ALTER TABLE mod_re_properties ADD COLUMN commission_fixed REAL NULL",
            'commission_payer' => "ALTER TABLE mod_re_properties ADD COLUMN commission_payer TEXT NULL",
            'mandate_type' => "ALTER TABLE mod_re_properties ADD COLUMN mandate_type TEXT NOT NULL DEFAULT 'none'",
            'mandate_status' => "ALTER TABLE mod_re_properties ADD COLUMN mandate_status TEXT NOT NULL DEFAULT 'pending'",
            'mandate_reference' => "ALTER TABLE mod_re_properties ADD COLUMN mandate_reference TEXT NULL",
            'mandate_start_date' => "ALTER TABLE mod_re_properties ADD COLUMN mandate_start_date TEXT NULL",
            'mandate_end_date' => "ALTER TABLE mod_re_properties ADD COLUMN mandate_end_date TEXT NULL",
            'mandate_signed_at' => "ALTER TABLE mod_re_properties ADD COLUMN mandate_signed_at TEXT NULL",
            'owner_asking_price' => "ALTER TABLE mod_re_properties ADD COLUMN owner_asking_price REAL NULL",
            'recommended_price' => "ALTER TABLE mod_re_properties ADD COLUMN recommended_price REAL NULL",
            'valuation_price' => "ALTER TABLE mod_re_properties ADD COLUMN valuation_price REAL NULL",
            'owner_minimum_price' => "ALTER TABLE mod_re_properties ADD COLUMN owner_minimum_price REAL NULL",
            'owner_requirements' => "ALTER TABLE mod_re_properties ADD COLUMN owner_requirements TEXT NULL",
            'mandate_notes' => "ALTER TABLE mod_re_properties ADD COLUMN mandate_notes TEXT NULL",
            'show_exact_location' => "ALTER TABLE mod_re_properties ADD COLUMN show_exact_location INTEGER NOT NULL DEFAULT 0",
            'use_title_on_web' => "ALTER TABLE mod_re_properties ADD COLUMN use_title_on_web INTEGER NOT NULL DEFAULT 1",
            'captor_user_id' => "ALTER TABLE mod_re_properties ADD COLUMN captor_user_id INTEGER NULL",
            'office_label' => "ALTER TABLE mod_re_properties ADD COLUMN office_label TEXT NULL",
            'energy_consumption_scale' => "ALTER TABLE mod_re_properties ADD COLUMN energy_consumption_scale TEXT NULL",
            'energy_consumption_value' => "ALTER TABLE mod_re_properties ADD COLUMN energy_consumption_value REAL NULL",
            'energy_consumption_na' => "ALTER TABLE mod_re_properties ADD COLUMN energy_consumption_na INTEGER NOT NULL DEFAULT 0",
            'energy_emissions_scale' => "ALTER TABLE mod_re_properties ADD COLUMN energy_emissions_scale TEXT NULL",
            'energy_emissions_value' => "ALTER TABLE mod_re_properties ADD COLUMN energy_emissions_value REAL NULL",
            'energy_emissions_na' => "ALTER TABLE mod_re_properties ADD COLUMN energy_emissions_na INTEGER NOT NULL DEFAULT 0",
            'features_json' => "ALTER TABLE mod_re_properties ADD COLUMN features_json TEXT NULL",
            'description_json' => "ALTER TABLE mod_re_properties ADD COLUMN description_json TEXT NULL",
        ]
        : [
            'country' => "ALTER TABLE mod_re_properties ADD COLUMN country VARCHAR(120) NULL",
            'building_block' => "ALTER TABLE mod_re_properties ADD COLUMN building_block VARCHAR(80) NULL",
            'staircase_label' => "ALTER TABLE mod_re_properties ADD COLUMN staircase_label VARCHAR(80) NULL",
            'height_label' => "ALTER TABLE mod_re_properties ADD COLUMN height_label VARCHAR(80) NULL",
            'door_label' => "ALTER TABLE mod_re_properties ADD COLUMN door_label VARCHAR(80) NULL",
            'usable_area' => "ALTER TABLE mod_re_properties ADD COLUMN usable_area INT NULL",
            'built_area' => "ALTER TABLE mod_re_properties ADD COLUMN built_area INT NULL",
            'toilets' => "ALTER TABLE mod_re_properties ADD COLUMN toilets INT NULL DEFAULT 0",
            'balconies' => "ALTER TABLE mod_re_properties ADD COLUMN balconies INT NULL DEFAULT 0",
            'terrace_count' => "ALTER TABLE mod_re_properties ADD COLUMN terrace_count INT NULL DEFAULT 0",
            'community_fee' => "ALTER TABLE mod_re_properties ADD COLUMN community_fee DECIMAL(12,2) NULL",
            'community_fee_public' => "ALTER TABLE mod_re_properties ADD COLUMN community_fee_public TINYINT(1) NOT NULL DEFAULT 0",
            'ibi_fee' => "ALTER TABLE mod_re_properties ADD COLUMN ibi_fee DECIMAL(12,2) NULL",
            'ibi_fee_public' => "ALTER TABLE mod_re_properties ADD COLUMN ibi_fee_public TINYINT(1) NOT NULL DEFAULT 0",
            'price_on_request' => "ALTER TABLE mod_re_properties ADD COLUMN price_on_request TINYINT(1) NOT NULL DEFAULT 0",
            'habitability_certificate' => "ALTER TABLE mod_re_properties ADD COLUMN habitability_certificate VARCHAR(255) NULL",
            'key_delivery_date' => "ALTER TABLE mod_re_properties ADD COLUMN key_delivery_date DATE NULL",
            'housing_use' => "ALTER TABLE mod_re_properties ADD COLUMN housing_use VARCHAR(80) NULL",
            'orientation' => "ALTER TABLE mod_re_properties ADD COLUMN orientation VARCHAR(80) NULL",
            'storage_detail' => "ALTER TABLE mod_re_properties ADD COLUMN storage_detail TEXT NULL",
            'garage_detail' => "ALTER TABLE mod_re_properties ADD COLUMN garage_detail TEXT NULL",
            'land_detail' => "ALTER TABLE mod_re_properties ADD COLUMN land_detail TEXT NULL",
            'internal_notes' => "ALTER TABLE mod_re_properties ADD COLUMN internal_notes TEXT NULL",
            'owner_internal_notes' => "ALTER TABLE mod_re_properties ADD COLUMN owner_internal_notes TEXT NULL",
            'has_key_holder' => "ALTER TABLE mod_re_properties ADD COLUMN has_key_holder TINYINT(1) NOT NULL DEFAULT 0",
            'key_holder_detail' => "ALTER TABLE mod_re_properties ADD COLUMN key_holder_detail VARCHAR(190) NULL",
            'honorarios_percent' => "ALTER TABLE mod_re_properties ADD COLUMN honorarios_percent DECIMAL(6,2) NULL",
            'commission_fixed' => "ALTER TABLE mod_re_properties ADD COLUMN commission_fixed DECIMAL(12,2) NULL",
            'commission_payer' => "ALTER TABLE mod_re_properties ADD COLUMN commission_payer VARCHAR(30) NULL",
            'mandate_type' => "ALTER TABLE mod_re_properties ADD COLUMN mandate_type VARCHAR(30) NOT NULL DEFAULT 'none'",
            'mandate_status' => "ALTER TABLE mod_re_properties ADD COLUMN mandate_status VARCHAR(30) NOT NULL DEFAULT 'pending'",
            'mandate_reference' => "ALTER TABLE mod_re_properties ADD COLUMN mandate_reference VARCHAR(120) NULL",
            'mandate_start_date' => "ALTER TABLE mod_re_properties ADD COLUMN mandate_start_date DATE NULL",
            'mandate_end_date' => "ALTER TABLE mod_re_properties ADD COLUMN mandate_end_date DATE NULL",
            'mandate_signed_at' => "ALTER TABLE mod_re_properties ADD COLUMN mandate_signed_at DATE NULL",
            'owner_asking_price' => "ALTER TABLE mod_re_properties ADD COLUMN owner_asking_price DECIMAL(12,2) NULL",
            'recommended_price' => "ALTER TABLE mod_re_properties ADD COLUMN recommended_price DECIMAL(12,2) NULL",
            'valuation_price' => "ALTER TABLE mod_re_properties ADD COLUMN valuation_price DECIMAL(12,2) NULL",
            'owner_minimum_price' => "ALTER TABLE mod_re_properties ADD COLUMN owner_minimum_price DECIMAL(12,2) NULL",
            'owner_requirements' => "ALTER TABLE mod_re_properties ADD COLUMN owner_requirements TEXT NULL",
            'mandate_notes' => "ALTER TABLE mod_re_properties ADD COLUMN mandate_notes TEXT NULL",
            'show_exact_location' => "ALTER TABLE mod_re_properties ADD COLUMN show_exact_location TINYINT(1) NOT NULL DEFAULT 0",
            'use_title_on_web' => "ALTER TABLE mod_re_properties ADD COLUMN use_title_on_web TINYINT(1) NOT NULL DEFAULT 1",
            'captor_user_id' => "ALTER TABLE mod_re_properties ADD COLUMN captor_user_id INT UNSIGNED NULL",
            'office_label' => "ALTER TABLE mod_re_properties ADD COLUMN office_label VARCHAR(120) NULL",
            'energy_consumption_scale' => "ALTER TABLE mod_re_properties ADD COLUMN energy_consumption_scale VARCHAR(8) NULL",
            'energy_consumption_value' => "ALTER TABLE mod_re_properties ADD COLUMN energy_consumption_value DECIMAL(12,2) NULL",
            'energy_consumption_na' => "ALTER TABLE mod_re_properties ADD COLUMN energy_consumption_na TINYINT(1) NOT NULL DEFAULT 0",
            'energy_emissions_scale' => "ALTER TABLE mod_re_properties ADD COLUMN energy_emissions_scale VARCHAR(8) NULL",
            'energy_emissions_value' => "ALTER TABLE mod_re_properties ADD COLUMN energy_emissions_value DECIMAL(12,2) NULL",
            'energy_emissions_na' => "ALTER TABLE mod_re_properties ADD COLUMN energy_emissions_na TINYINT(1) NOT NULL DEFAULT 0",
            'features_json' => "ALTER TABLE mod_re_properties ADD COLUMN features_json TEXT NULL",
            'description_json' => "ALTER TABLE mod_re_properties ADD COLUMN description_json TEXT NULL",
        ];

    foreach (array_merge($wanted, $extraWanted) as $column => $sql) {
        if (!isset($columns[$column])) {
            re_exec_schema($pdo, $sql);
        }
    }

    if ($driver !== 'sqlite') {
        re_exec_schema($pdo, "ALTER TABLE mod_re_properties MODIFY COLUMN status VARCHAR(80) NOT NULL DEFAULT 'available'");
    }

    $documentColumns = re_get_table_columns($pdo, 'mod_re_property_documents');
    $documentWanted = $driver === 'sqlite'
        ? [
            'category' => "ALTER TABLE mod_re_property_documents ADD COLUMN category TEXT NOT NULL DEFAULT 'legal'",
            'issued_at' => "ALTER TABLE mod_re_property_documents ADD COLUMN issued_at TEXT NULL",
            'expires_at' => "ALTER TABLE mod_re_property_documents ADD COLUMN expires_at TEXT NULL",
            'validation_notes' => "ALTER TABLE mod_re_property_documents ADD COLUMN validation_notes TEXT NULL",
            'validated_by_user_id' => "ALTER TABLE mod_re_property_documents ADD COLUMN validated_by_user_id INTEGER NULL",
        ]
        : [
            'category' => "ALTER TABLE mod_re_property_documents ADD COLUMN category VARCHAR(30) NOT NULL DEFAULT 'legal'",
            'issued_at' => "ALTER TABLE mod_re_property_documents ADD COLUMN issued_at DATE NULL",
            'expires_at' => "ALTER TABLE mod_re_property_documents ADD COLUMN expires_at DATE NULL",
            'validation_notes' => "ALTER TABLE mod_re_property_documents ADD COLUMN validation_notes TEXT NULL",
            'validated_by_user_id' => "ALTER TABLE mod_re_property_documents ADD COLUMN validated_by_user_id INT UNSIGNED NULL",
        ];
    foreach ($documentWanted as $column => $sql) {
        if ($documentColumns !== [] && !isset($documentColumns[$column])) {
            re_exec_schema($pdo, $sql);
        }
    }
    if ($driver === 'sqlite') {
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_documents_expiry ON mod_re_property_documents(expires_at, status)');
    } elseif ($documentColumns !== [] && !re_has_index($pdo, 'mod_re_property_documents', 'idx_re_documents_expiry')) {
        re_exec_schema($pdo, 'CREATE INDEX idx_re_documents_expiry ON mod_re_property_documents(expires_at, status)');
    }

    $mediaColumns = re_get_table_columns($pdo, 'mod_re_images');
    $mediaWanted = $driver === 'sqlite'
        ? [
            'media_kind' => "ALTER TABLE mod_re_images ADD COLUMN media_kind TEXT NOT NULL DEFAULT 'photo'",
            'is_public' => "ALTER TABLE mod_re_images ADD COLUMN is_public INTEGER NOT NULL DEFAULT 1",
            'label' => "ALTER TABLE mod_re_images ADD COLUMN label TEXT NULL",
        ]
        : [
            'media_kind' => "ALTER TABLE mod_re_images ADD COLUMN media_kind VARCHAR(20) NOT NULL DEFAULT 'photo'",
            'is_public' => "ALTER TABLE mod_re_images ADD COLUMN is_public TINYINT(1) NOT NULL DEFAULT 1",
            'label' => "ALTER TABLE mod_re_images ADD COLUMN label VARCHAR(190) NULL",
        ];
    foreach ($mediaWanted as $column => $sql) {
        if (!isset($mediaColumns[$column])) {
            re_exec_schema($pdo, $sql);
        }
    }

    if ($driver === 'sqlite') {
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_prop_type ON mod_re_properties(property_type)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_prop_visibility ON mod_re_properties(visibility_state)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_prop_slug ON mod_re_properties(slug)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_prop_agent ON mod_re_properties(agent_user_id)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_prop_captor ON mod_re_properties(captor_user_id)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_img_kind ON mod_re_images(property_id, media_kind)');
        re_exec_schema($pdo, 'CREATE INDEX IF NOT EXISTS idx_re_prop_mandate ON mod_re_properties(mandate_status, mandate_end_date)');
    } else {
        if (!re_has_index($pdo, 'mod_re_properties', 'idx_re_prop_visibility')) {
            re_exec_schema($pdo, 'CREATE INDEX idx_re_prop_visibility ON mod_re_properties(visibility_state)');
        }
        if (!re_has_index($pdo, 'mod_re_properties', 'idx_re_prop_slug')) {
            re_exec_schema($pdo, 'CREATE INDEX idx_re_prop_slug ON mod_re_properties(slug)');
        }
        if (!re_has_index($pdo, 'mod_re_properties', 'idx_re_prop_agent')) {
            re_exec_schema($pdo, 'CREATE INDEX idx_re_prop_agent ON mod_re_properties(agent_user_id)');
        }
        if (!re_has_index($pdo, 'mod_re_properties', 'idx_re_prop_captor')) {
            re_exec_schema($pdo, 'CREATE INDEX idx_re_prop_captor ON mod_re_properties(captor_user_id)');
        }
        if (!re_has_index($pdo, 'mod_re_images', 'idx_re_img_kind')) {
            re_exec_schema($pdo, 'CREATE INDEX idx_re_img_kind ON mod_re_images(property_id, media_kind)');
        }
        if (!re_has_index($pdo, 'mod_re_properties', 'idx_re_prop_mandate')) {
            re_exec_schema($pdo, 'CREATE INDEX idx_re_prop_mandate ON mod_re_properties(mandate_status, mandate_end_date)');
        }
    }

    $rows = [];
    try {
        $stmt = $pdo->query('SELECT id, title, slug FROM mod_re_properties ORDER BY id ASC');
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        $rows = [];
    }

    foreach ($rows as $row) {
        $currentSlug = trim((string) ($row['slug'] ?? ''));
        if ($currentSlug !== '') {
            continue;
        }
        $slug = re_generate_unique_slug($pdo, (string) ($row['title'] ?? 'inmueble'), (int) $row['id']);
        try {
            $stmt = $pdo->prepare('UPDATE mod_re_properties SET slug = ? WHERE id = ?');
            $stmt->execute([$slug, (int) $row['id']]);
        } catch (Throwable $e) {
            error_log('real_estate slug backfill failed: ' . $e->getMessage());
        }
    }

    $done = true;
}

function re_generate_unique_slug(PDO $pdo, string $value, int $excludeId = 0): string
{
    $base = re_slugify($value);
    $slug = $base;
    $i = 2;

    while (true) {
        try {
            $sql = 'SELECT id FROM mod_re_properties WHERE slug = ?';
            $params = [$slug];
            if ($excludeId > 0) {
                $sql .= ' AND id <> ?';
                $params[] = $excludeId;
            }
            $stmt = $pdo->prepare($sql . ' LIMIT 1');
            $stmt->execute($params);
            $found = $stmt->fetchColumn();
            if (!$found) {
                return $slug;
            }
        } catch (Throwable $e) {
            return $slug;
        }

        $slug = $base . '-' . $i;
        $i++;
    }
}

function re_fetch_staff_users(PDO $pdo): array
{
    try {
        $stmt = $pdo->query('SELECT id, name FROM users ORDER BY name ASC');
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        return [];
    }
}

function re_normalize_filters(array $source): array
{
    return [
        'q' => trim((string) ($source['q'] ?? '')),
        'transaction_type' => trim((string) ($source['transaction_type'] ?? '')),
        'status' => trim((string) ($source['status'] ?? '')),
        'property_type' => trim((string) ($source['property_type'] ?? '')),
        'visibility_state' => trim((string) ($source['visibility_state'] ?? '')),
        'city' => trim((string) ($source['city'] ?? '')),
        'agent_user_id' => (int) ($source['agent_user_id'] ?? 0),
        'featured_only' => !empty($source['featured_only']) ? 1 : 0,
        'exclusive_only' => !empty($source['exclusive_only']) ? 1 : 0,
    ];
}

function re_build_property_where(array $filters, array &$params, bool $publicOnly = false): string
{
    $where = [];
    if ($publicOnly) {
        $where[] = "p.visibility_state = 'public'";
        $where[] = "p.status IN ('available', 'reserved')";
    }

    if ($filters['q'] !== '') {
        $where[] = '(p.title LIKE ? OR p.ref_code LIKE ? OR p.city LIKE ? OR p.zone_label LIKE ? OR p.neighborhood LIKE ?)';
        $q = '%' . $filters['q'] . '%';
        array_push($params, $q, $q, $q, $q, $q);
    }
    if ($filters['transaction_type'] !== '') {
        $where[] = 'p.transaction_type = ?';
        $params[] = $filters['transaction_type'];
    }
    if ($filters['status'] !== '') {
        $where[] = 'p.status = ?';
        $params[] = $filters['status'];
    }
    if ($filters['property_type'] !== '') {
        $where[] = 'p.property_type = ?';
        $params[] = $filters['property_type'];
    }
    if (!$publicOnly && $filters['visibility_state'] !== '') {
        $where[] = 'p.visibility_state = ?';
        $params[] = $filters['visibility_state'];
    }
    if ($filters['city'] !== '') {
        $where[] = 'p.city = ?';
        $params[] = $filters['city'];
    }
    if ($filters['agent_user_id'] > 0) {
        $where[] = 'p.agent_user_id = ?';
        $params[] = $filters['agent_user_id'];
    }
    if ($filters['featured_only']) {
        $where[] = 'p.is_featured = 1';
    }
    if ($filters['exclusive_only']) {
        $where[] = 'p.is_exclusive = 1';
    }

    return $where ? ' WHERE ' . implode(' AND ', $where) : '';
}

function re_get_property_select_sql(): string
{
    return "
        SELECT
            p.*,
            c.name AS client_name,
            u.name AS agent_name,
            (
                SELECT image_path
                FROM mod_re_images
                WHERE property_id = p.id AND media_kind = 'photo' AND is_public = 1
                ORDER BY is_main DESC, sort_order ASC, id ASC
                LIMIT 1
            ) AS main_image,
            (
                SELECT COUNT(*)
                FROM mod_re_images
                WHERE property_id = p.id
            ) AS total_images
        FROM mod_re_properties p
        LEFT JOIN clients c ON p.client_id = c.id
        LEFT JOIN users u ON p.agent_user_id = u.id
    ";
}

function re_fetch_properties(PDO $pdo, array $filters, array $options = []): array
{
    $params = [];
    $publicOnly = !empty($options['public_only']);
    $orderBy = $options['order_by'] ?? 'p.is_featured DESC, p.updated_at DESC, p.id DESC';
    $limit = isset($options['limit']) ? (int) $options['limit'] : 0;
    $offset = isset($options['offset']) ? (int) $options['offset'] : 0;

    $sql = re_get_property_select_sql();
    $sql .= re_build_property_where($filters, $params, $publicOnly);
    $sql .= ' ORDER BY ' . $orderBy;
    if ($limit > 0) {
        $sql .= ' LIMIT ' . $limit;
        if ($offset > 0) {
            $sql .= ' OFFSET ' . $offset;
        }
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function re_count_properties(PDO $pdo, array $filters, bool $publicOnly = false): int
{
    $params = [];
    $sql = 'SELECT COUNT(*) FROM mod_re_properties p';
    $sql .= re_build_property_where($filters, $params, $publicOnly);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function re_fetch_filter_options(PDO $pdo): array
{
    $cities = [];
    try {
        $stmt = $pdo->query("SELECT DISTINCT city FROM mod_re_properties WHERE city IS NOT NULL AND city <> '' ORDER BY city ASC");
        $cities = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
    } catch (Throwable $e) {
        $cities = [];
    }

    return [
        'cities' => $cities,
        'agents' => re_fetch_staff_users($pdo),
    ];
}
