<?php

declare(strict_types=1);

function transfers_table_exists(PDO $pdo, string $table): bool
{
    try {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
            $stmt->execute([$table]);
            return (bool) $stmt->fetchColumn();
        }
        $stmt = $pdo->prepare('SHOW TABLES LIKE ?');
        $stmt->execute([$table]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function transfers_passenger_bucket(int $passengers): string
{
    if ($passengers <= 4) {
        return '1_4';
    }
    if ($passengers <= 8) {
        return '5_8';
    }
    return '9_11';
}

function transfers_trip_type(string $tripType): string
{
    $normalized = strtolower(trim($tripType));
    return in_array($normalized, ['round-trip', 'round_trip', 'roundtrip'], true) ? 'round-trip' : 'one-way';
}

function transfers_slugify(string $value): string
{
    $value = mb_strtolower(trim($value), 'UTF-8');
    $value = (string) preg_replace('/[^a-z0-9]+/u', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value);
    return trim($value, '-') ?: 'location-' . bin2hex(random_bytes(4));
}

function transfers_normalize_datetime(string $date, string $time): ?DateTimeImmutable
{
    $date = trim($date);
    $time = trim($time);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time)) {
        return null;
    }
    try {
        $value = new DateTimeImmutable($date . ' ' . $time . ':00');
        return $value->format('Y-m-d H:i:s') === $date . ' ' . $time . ':00' ? $value : null;
    } catch (Throwable $e) {
        return null;
    }
}

function transfers_catalog(PDO $pdo): array
{
    $locations = [];
    $vehicles = [];
    try {
        $locations = $pdo->query("SELECT id, name, slug, type, price_1_4, price_5_8, price_9_11 FROM mod_transfers_locations WHERE status = 'active' ORDER BY type = 'airport' DESC, name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $vehicles = $pdo->query("SELECT id, name, capacity, description FROM mod_transfers_vehicles WHERE status = 'active' ORDER BY capacity ASC, name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        // El panel debe seguir renderizando un estado auditable si aún no se ha instalado el módulo.
    }
    return ['locations' => $locations, 'vehicles' => $vehicles];
}

function transfers_find_location(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("SELECT id, name, slug, type, price_1_4, price_5_8, price_9_11 FROM mod_transfers_locations WHERE id = :id AND status = 'active' LIMIT 1");
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function transfers_find_vehicle(PDO $pdo, int $id, int $passengers): ?array
{
    $stmt = $pdo->prepare("SELECT id, name, capacity, description FROM mod_transfers_vehicles WHERE id = :id AND status = 'active' AND capacity >= :passengers LIMIT 1");
    $stmt->execute([':id' => $id, ':passengers' => $passengers]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function transfers_vehicle_is_available(PDO $pdo, int $vehicleId, DateTimeImmutable $startAt, DateTimeImmutable $endAt): bool
{
    $params = [
        ':vehicle_id' => $vehicleId,
        ':start_at' => $startAt->format('Y-m-d H:i:s'),
        ':end_at' => $endAt->format('Y-m-d H:i:s'),
    ];
    $reservation = $pdo->prepare("SELECT id FROM mod_transfers_reservations WHERE vehicle_id = :vehicle_id AND status NOT IN ('cancelled', 'completed') AND start_at < :end_at AND end_at > :start_at LIMIT 1");
    $reservation->execute($params);
    if ($reservation->fetchColumn()) {
        return false;
    }
    $block = $pdo->prepare("SELECT id FROM mod_transfers_blocks WHERE status = 'active' AND (vehicle_id IS NULL OR vehicle_id = :vehicle_id) AND start_at < :end_at AND end_at > :start_at LIMIT 1");
    $block->execute($params);
    return !$block->fetchColumn();
}

function transfers_quote(PDO $pdo, int $originId, int $destinationId, string $date, string $time, int $passengers, string $tripType = 'one-way', string $returnDate = '', string $returnTime = ''): array
{
    if ($passengers < 1 || $passengers > 11) {
        throw new InvalidArgumentException('El número de pasajeros debe estar entre 1 y 11.');
    }
    if ($originId <= 0 || $destinationId <= 0 || $originId === $destinationId) {
        throw new InvalidArgumentException('Selecciona un origen y un destino diferentes.');
    }
    $startAt = transfers_normalize_datetime($date, $time);
    if (!$startAt) {
        throw new InvalidArgumentException('La fecha u hora no es válida.');
    }
    if ($startAt < new DateTimeImmutable('today')) {
        throw new InvalidArgumentException('La fecha del transfer debe ser futura.');
    }
    $endAt = $startAt->modify('+120 minutes');
    $tripType = transfers_trip_type($tripType);
    $returnStartAt = null;
    $returnEndAt = null;
    if ($tripType === 'round-trip') {
        $returnStartAt = transfers_normalize_datetime($returnDate, $returnTime);
        if (!$returnStartAt || $returnStartAt < $endAt) {
            throw new InvalidArgumentException('La vuelta debe comenzar después de terminar el trayecto de ida.');
        }
        if ($returnStartAt < new DateTimeImmutable('today')) {
            throw new InvalidArgumentException('La fecha de vuelta debe ser futura.');
        }
        $returnEndAt = $returnStartAt->modify('+120 minutes');
    }
    $origin = transfers_find_location($pdo, $originId);
    $destination = transfers_find_location($pdo, $destinationId);
    if (!$origin || !$destination) {
        throw new InvalidArgumentException('La ruta seleccionada no está disponible.');
    }

    $bucket = transfers_passenger_bucket($passengers);
    $priceColumn = 'price_' . $bucket;
    $vehiclesStmt = $pdo->prepare("SELECT id, name, capacity, description FROM mod_transfers_vehicles WHERE status = 'active' AND capacity >= :passengers ORDER BY capacity ASC, name ASC");
    $vehiclesStmt->execute([':passengers' => $passengers]);
    $vehicles = [];
    foreach (($vehiclesStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $vehicle) {
        $vehicleId = (int) ($vehicle['id'] ?? 0);
        if (!transfers_vehicle_is_available($pdo, $vehicleId, $startAt, $endAt)) {
            continue;
        }
        if ($returnStartAt && $returnEndAt && !transfers_vehicle_is_available($pdo, $vehicleId, $returnStartAt, $returnEndAt)) {
            continue;
        }
        $basePrice = (float) ($destination[$priceColumn] ?? 0);
        if ((string) ($origin['type'] ?? '') !== 'airport') {
            $basePrice = max($basePrice, (float) ($origin[$priceColumn] ?? 0));
        }
        $vehicles[] = [
            'id' => $vehicleId,
            'name' => (string) ($vehicle['name'] ?? ''),
            'capacity' => (int) ($vehicle['capacity'] ?? 0),
            'description' => (string) ($vehicle['description'] ?? ''),
            'price' => round($basePrice * ($tripType === 'round-trip' ? 2 : 1), 2),
        ];
    }
    return [
        'origin' => $origin,
        'destination' => $destination,
        'date' => $date,
        'time' => $time,
        'passengers' => $passengers,
        'trip_type' => $tripType,
        'return_date' => $returnDate,
        'return_time' => $returnTime,
        'start_at' => $startAt,
        'end_at' => $endAt,
        'return_start_at' => $returnStartAt,
        'return_end_at' => $returnEndAt,
        'vehicles' => $vehicles,
    ];
}

function transfers_find_crm_contact(PDO $pdo, string $email, string $phone): array
{
    $contact = ['client_id' => null, 'prospect_id' => null];
    if ($email !== '') {
        try {
            $stmt = $pdo->prepare('SELECT id FROM clients WHERE LOWER(email) = LOWER(?) LIMIT 1');
            $stmt->execute([$email]);
            $contact['client_id'] = ($id = $stmt->fetchColumn()) ? (int) $id : null;
        } catch (Throwable $e) {
        }
        if (!$contact['client_id']) {
            try {
                $stmt = $pdo->prepare('SELECT id FROM prospects WHERE LOWER(email) = LOWER(?) LIMIT 1');
                $stmt->execute([$email]);
                $contact['prospect_id'] = ($id = $stmt->fetchColumn()) ? (int) $id : null;
            } catch (Throwable $e) {
            }
        }
    }
    if (!$contact['client_id'] && !$contact['prospect_id'] && $phone !== '') {
        try {
            $stmt = $pdo->prepare('SELECT id FROM clients WHERE phone = ? LIMIT 1');
            $stmt->execute([$phone]);
            $contact['client_id'] = ($id = $stmt->fetchColumn()) ? (int) $id : null;
        } catch (Throwable $e) {
        }
    }
    return $contact;
}

function transfers_create_reservation(PDO $pdo, array $input): array
{
    $name = trim((string) ($input['customer_name'] ?? ''));
    $email = strtolower(trim((string) ($input['customer_email'] ?? '')));
    $phone = trim((string) ($input['customer_phone'] ?? ''));
    $originId = (int) ($input['origin_location_id'] ?? 0);
    $destinationId = (int) ($input['destination_location_id'] ?? 0);
    $vehicleId = (int) ($input['vehicle_id'] ?? 0);
    $passengers = (int) ($input['passengers'] ?? 0);
    $date = trim((string) ($input['travel_date'] ?? ''));
    $time = trim((string) ($input['travel_time'] ?? ''));
    $tripType = transfers_trip_type((string) ($input['trip_type'] ?? 'one-way'));
    $returnDate = trim((string) ($input['return_date'] ?? ''));
    $returnTime = trim((string) ($input['return_time'] ?? ''));
    $originReference = trim((string) ($input['origin_reference'] ?? ''));
    $destinationReference = trim((string) ($input['destination_reference'] ?? ''));
    $returnOriginReference = trim((string) ($input['return_origin_reference'] ?? ''));
    $returnDestinationReference = trim((string) ($input['return_destination_reference'] ?? ''));
    $reservationStatus = strtolower(trim((string) ($input['status'] ?? 'confirmed')));
    $paymentStatus = strtolower(trim((string) ($input['payment_status'] ?? 'on_arrival')));
    $paymentMethod = strtolower(trim((string) ($input['payment_method'] ?? '')));
    if ($name === '' || mb_strlen($name) > 190) {
        throw new InvalidArgumentException('Indica el nombre del pasajero principal.');
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('El email no es válido.');
    }
    if ($email === '' && $phone === '') {
        throw new InvalidArgumentException('Indica email o teléfono.');
    }
    if (!in_array($reservationStatus, ['pending', 'confirmed'], true)) {
        $reservationStatus = 'confirmed';
    }
    if (!in_array($paymentStatus, ['on_arrival', 'pending', 'paid', 'failed'], true)) {
        $paymentStatus = 'on_arrival';
    }
    $quote = transfers_quote($pdo, $originId, $destinationId, $date, $time, $passengers, $tripType, $returnDate, $returnTime);
    if ((string) ($quote['origin']['type'] ?? '') !== 'airport' && $originReference === '') {
        throw new InvalidArgumentException('Indica el punto exacto de recogida del origen.');
    }
    if ((string) ($quote['destination']['type'] ?? '') !== 'airport' && $destinationReference === '') {
        throw new InvalidArgumentException('Indica el punto exacto de destino.');
    }
    if ($tripType === 'round-trip') {
        if ((string) ($quote['destination']['type'] ?? '') !== 'airport' && $returnOriginReference === '') {
            throw new InvalidArgumentException('Indica el punto exacto de recogida de la vuelta.');
        }
        if ((string) ($quote['origin']['type'] ?? '') !== 'airport' && $returnDestinationReference === '') {
            throw new InvalidArgumentException('Indica el punto exacto de destino de la vuelta.');
        }
    }
    $vehicle = null;
    foreach ($quote['vehicles'] as $candidate) {
        if ((int) $candidate['id'] === $vehicleId) {
            $vehicle = $candidate;
            break;
        }
    }
    if (!$vehicle) {
        throw new InvalidArgumentException('El vehículo elegido ya no está disponible.');
    }
    $contact = transfers_find_crm_contact($pdo, $email, $phone);
    $token = bin2hex(random_bytes(16));
    $params = [
        ':public_token' => $token,
        ':client_id' => $contact['client_id'],
        ':prospect_id' => $contact['prospect_id'],
        ':customer_name' => $name,
        ':customer_email' => $email !== '' ? $email : null,
        ':customer_phone' => $phone !== '' ? $phone : null,
        ':origin_location_id' => $originId,
        ':destination_location_id' => $destinationId,
        ':origin_text' => (string) $quote['origin']['name'],
        ':destination_text' => (string) $quote['destination']['name'],
        ':trip_type' => $tripType,
        ':return_origin_text' => $tripType === 'round-trip' ? (string) $quote['destination']['name'] : null,
        ':return_destination_text' => $tripType === 'round-trip' ? (string) $quote['origin']['name'] : null,
        ':travel_date' => $date,
        ':travel_time' => $time,
        ':return_date' => $tripType === 'round-trip' ? $returnDate : null,
        ':return_time' => $tripType === 'round-trip' ? $returnTime : null,
        ':passengers' => $passengers,
        ':vehicle_id' => $vehicleId,
        ':total_price' => $vehicle['price'],
        ':status' => $reservationStatus,
        ':payment_order_id' => null,
        ':payment_status' => $paymentStatus,
        ':payment_method' => $paymentMethod !== '' ? $paymentMethod : null,
        ':payment_provider' => null,
        ':paid_at' => null,
        ':source_channel' => (string) ($input['source_channel'] ?? 'public'),
        ':start_at' => $quote['start_at']->format('Y-m-d H:i:s'),
        ':end_at' => $quote['end_at']->format('Y-m-d H:i:s'),
        ':return_start_at' => $quote['return_start_at'] instanceof DateTimeImmutable ? $quote['return_start_at']->format('Y-m-d H:i:s') : null,
        ':return_end_at' => $quote['return_end_at'] instanceof DateTimeImmutable ? $quote['return_end_at']->format('Y-m-d H:i:s') : null,
        ':origin_reference' => $originReference !== '' ? mb_substr($originReference, 0, 255) : null,
        ':destination_reference' => $destinationReference !== '' ? mb_substr($destinationReference, 0, 255) : null,
        ':return_origin_reference' => $returnOriginReference !== '' ? mb_substr($returnOriginReference, 0, 255) : null,
        ':return_destination_reference' => $returnDestinationReference !== '' ? mb_substr($returnDestinationReference, 0, 255) : null,
        ':notes' => trim((string) ($input['notes'] ?? '')) ?: null,
        ':created_by_user_id' => !empty($input['created_by_user_id']) ? (int) $input['created_by_user_id'] : null,
    ];
    $pdo->beginTransaction();
    try {
        if (!transfers_vehicle_is_available($pdo, $vehicleId, $quote['start_at'], $quote['end_at'])) {
            throw new InvalidArgumentException('El vehículo elegido acaba de quedar ocupado.');
        }
        if ($quote['return_start_at'] instanceof DateTimeImmutable && $quote['return_end_at'] instanceof DateTimeImmutable && !transfers_vehicle_is_available($pdo, $vehicleId, $quote['return_start_at'], $quote['return_end_at'])) {
            throw new InvalidArgumentException('El vehículo elegido ya no está disponible para la vuelta.');
        }
        $stmt = $pdo->prepare("INSERT INTO mod_transfers_reservations (public_token, client_id, prospect_id, customer_name, customer_email, customer_phone, origin_location_id, destination_location_id, origin_text, destination_text, trip_type, return_origin_text, return_destination_text, travel_date, travel_time, return_date, return_time, passengers, vehicle_id, total_price, status, payment_order_id, payment_status, payment_method, payment_provider, paid_at, source_channel, start_at, end_at, return_start_at, return_end_at, origin_reference, destination_reference, return_origin_reference, return_destination_reference, notes, created_by_user_id) VALUES (:public_token, :client_id, :prospect_id, :customer_name, :customer_email, :customer_phone, :origin_location_id, :destination_location_id, :origin_text, :destination_text, :trip_type, :return_origin_text, :return_destination_text, :travel_date, :travel_time, :return_date, :return_time, :passengers, :vehicle_id, :total_price, :status, :payment_order_id, :payment_status, :payment_method, :payment_provider, :paid_at, :source_channel, :start_at, :end_at, :return_start_at, :return_end_at, :origin_reference, :destination_reference, :return_origin_reference, :return_destination_reference, :notes, :created_by_user_id)");
        $stmt->execute($params);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();
        return ['id' => $id, 'token' => $token, 'price' => $vehicle['price'], 'vehicle' => $vehicle, 'quote' => $quote, 'status' => $reservationStatus, 'payment_status' => $paymentStatus, 'payment_method' => $paymentMethod];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function transfers_start_payment_checkout(PDO $pdo, array $reservation, string $paymentMethod, string $successUrl, string $cancelUrl): array
{
    if (!function_exists('app_payments')) {
        return ['ok' => false, 'error' => 'Payments Core no está disponible.'];
    }
    $paymentMethod = strtolower(trim($paymentMethod));
    if (!in_array($paymentMethod, ['card', 'bizum'], true)) {
        return ['ok' => false, 'error' => 'Método de pago no válido.'];
    }
    $payments = app_payments();
    if (!$payments->isEnabled()) {
        return ['ok' => false, 'error' => 'Payments Core está desactivado en el CRM.'];
    }
    $reservationId = (int) ($reservation['id'] ?? 0);
    $amountCents = (int) round(((float) ($reservation['price'] ?? $reservation['total_price'] ?? 0)) * 100);
    if ($reservationId <= 0 || $amountCents <= 0) {
        return ['ok' => false, 'error' => 'Importe de reserva no válido.'];
    }
    $order = $payments->createOrder([
        'source_module' => 'transfers',
        'source_ref' => 'transfers_reservation_' . $reservationId,
        'title' => 'Transfer #' . $reservationId,
        'currency' => 'EUR',
        'amount_total_cents' => $amountCents,
        'customer_email' => (string) ($reservation['customer_email'] ?? ''),
        'customer_name' => (string) ($reservation['customer_name'] ?? ''),
        'payment_method' => $paymentMethod,
        'metadata' => [
            'module' => 'transfers',
            'reservation_id' => $reservationId,
            'trip_type' => (string) ($reservation['quote']['trip_type'] ?? $reservation['trip_type'] ?? 'one-way'),
        ],
    ], null);
    if (!($order['ok'] ?? false)) {
        return ['ok' => false, 'error' => (string) ($order['error'] ?? 'No se pudo crear la orden de pago.')];
    }
    $orderId = (int) ($order['order_id'] ?? 0);
    $checkout = $payments->createCheckoutForOrder($orderId, [
        'success_url' => $successUrl,
        'cancel_url' => $cancelUrl,
        'payment_method' => $paymentMethod,
    ]);
    if (!($checkout['ok'] ?? false)) {
        if ($orderId > 0) {
            $failed = $pdo->prepare("UPDATE mod_transfers_reservations SET payment_order_id = :order_id, payment_status = 'failed', payment_method = :method, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
            $failed->execute([':order_id' => $orderId, ':method' => $paymentMethod, ':id' => $reservationId]);
        }
        return ['ok' => false, 'error' => (string) ($checkout['error'] ?? 'No se pudo iniciar el checkout.') , 'order_id' => $orderId];
    }
    $provider = '';
    try {
        $stmt = $pdo->prepare('SELECT provider_code FROM payment_orders WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $orderId]);
        $provider = (string) ($stmt->fetchColumn() ?: '');
    } catch (Throwable $e) {
    }
    $stmt = $pdo->prepare("UPDATE mod_transfers_reservations SET payment_order_id = :order_id, payment_status = 'pending', payment_method = :method, payment_provider = :provider, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    $stmt->execute([':order_id' => $orderId, ':method' => $paymentMethod, ':provider' => $provider !== '' ? $provider : null, ':id' => $reservationId]);
    return ['ok' => true, 'order_id' => $orderId, 'checkout_url' => (string) ($checkout['checkout_url'] ?? '')];
}

function transfers_sync_payment_status(PDO $pdo, array $reservation): array
{
    $orderId = (int) ($reservation['payment_order_id'] ?? 0);
    if ($orderId <= 0 || !transfers_table_exists($pdo, 'payment_orders')) {
        return $reservation;
    }
    try {
        $stmt = $pdo->prepare('SELECT status, provider_code, payment_method, paid_at FROM payment_orders WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $orderId]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($payment)) return $reservation;
        $status = strtolower((string) ($payment['status'] ?? 'pending'));
        $mapped = match ($status) { 'paid' => 'paid', 'failed' => 'failed', default => 'pending' };
        $reservation['payment_status'] = $mapped;
        $reservation['payment_provider'] = (string) ($payment['provider_code'] ?? '');
        $reservation['payment_method'] = (string) ($payment['payment_method'] ?? '');
        $reservation['paid_at'] = (string) ($payment['paid_at'] ?? '');
        if ($mapped === 'paid' && (string) ($reservation['status'] ?? '') === 'pending') $reservation['status'] = 'confirmed';
        $update = $pdo->prepare("UPDATE mod_transfers_reservations SET payment_status = :payment_status, payment_provider = :payment_provider, payment_method = :payment_method, paid_at = :paid_at, status = CASE WHEN :paid_status = 'paid' AND status = 'pending' THEN 'confirmed' ELSE status END, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
        $update->execute([':payment_status' => $mapped, ':payment_provider' => $reservation['payment_provider'] ?: null, ':payment_method' => $reservation['payment_method'] ?: null, ':paid_at' => $reservation['paid_at'] !== '' ? $reservation['paid_at'] : null, ':paid_status' => $mapped, ':id' => (int) ($reservation['id'] ?? 0)]);
    } catch (Throwable $e) {
    }
    return $reservation;
}

function transfers_reservations(PDO $pdo, int $limit = 100): array
{
    $limit = max(1, min($limit, 250));
    try {
        $stmt = $pdo->query("SELECT r.*, v.name AS vehicle_name FROM mod_transfers_reservations r LEFT JOIN mod_transfers_vehicles v ON v.id = r.vehicle_id ORDER BY r.start_at DESC, r.id DESC LIMIT {$limit}");
        $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        foreach ($rows as $index => $row) {
            $rows[$index] = transfers_sync_payment_status($pdo, $row);
        }
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

function transfers_reservation(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("SELECT r.*, v.name AS vehicle_name, v.capacity AS vehicle_capacity FROM mod_transfers_reservations r LEFT JOIN mod_transfers_vehicles v ON v.id = r.vehicle_id WHERE r.id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? transfers_sync_payment_status($pdo, $row) : null;
}

function transfers_calendar_events(PDO $pdo, string $from, string $to): array
{
    $fromValue = transfers_normalize_datetime($from, '00:00');
    $toValue = transfers_normalize_datetime($to, '23:59');
    if (!$fromValue || !$toValue) {
        return [];
    }
    $events = [];
    try {
        $stmt = $pdo->prepare("SELECT r.*, v.name AS vehicle_name FROM mod_transfers_reservations r LEFT JOIN mod_transfers_vehicles v ON v.id = r.vehicle_id WHERE r.status NOT IN ('cancelled', 'completed') AND ((r.start_at < :to_at AND r.end_at > :from_at) OR (r.return_start_at IS NOT NULL AND r.return_end_at IS NOT NULL AND r.return_start_at < :return_to_at AND r.return_end_at > :return_from_at)) ORDER BY r.start_at ASC, r.id DESC");
        $stmt->execute([
            ':from_at' => $fromValue->format('Y-m-d H:i:s'),
            ':to_at' => $toValue->format('Y-m-d H:i:s'),
            ':return_from_at' => $fromValue->format('Y-m-d H:i:s'),
            ':return_to_at' => $toValue->format('Y-m-d H:i:s'),
        ]);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $color = (string) ($row['status'] ?? '') === 'confirmed' ? '#0f766e' : '#a16207';
            $baseProps = [
                'reservation_id' => (int) $row['id'],
                'status' => (string) ($row['status'] ?? ''),
                'vehicle' => (string) ($row['vehicle_name'] ?? ''),
                'edit_url' => 'router.php?view=transfers_panel&open_id=' . (int) $row['id'],
            ];
            $events[] = [
                'id' => 'transfer-' . (int) $row['id'] . '-outbound',
                'title' => 'Transfer · ' . (string) ($row['customer_name'] ?? 'Reserva'),
                'start' => str_replace(' ', 'T', (string) $row['start_at']),
                'end' => str_replace(' ', 'T', (string) $row['end_at']),
                'color' => $color,
                'extendedProps' => $baseProps + ['leg' => 'outbound', 'route' => (string) ($row['origin_text'] ?? '') . ' → ' . (string) ($row['destination_text'] ?? '')],
            ];
            if (!empty($row['return_start_at']) && !empty($row['return_end_at'])) {
                $events[] = [
                    'id' => 'transfer-' . (int) $row['id'] . '-return',
                    'title' => 'Vuelta · ' . (string) ($row['customer_name'] ?? 'Reserva'),
                    'start' => str_replace(' ', 'T', (string) $row['return_start_at']),
                    'end' => str_replace(' ', 'T', (string) $row['return_end_at']),
                    'color' => $color,
                    'extendedProps' => $baseProps + ['leg' => 'return', 'route' => (string) ($row['return_origin_text'] ?? '') . ' → ' . (string) ($row['return_destination_text'] ?? '')],
                ];
            }
        }
        $blockStmt = $pdo->prepare("SELECT b.*, v.name AS vehicle_name FROM mod_transfers_blocks b LEFT JOIN mod_transfers_vehicles v ON v.id = b.vehicle_id WHERE b.status = 'active' AND b.start_at < :to_at AND b.end_at > :from_at ORDER BY b.start_at ASC, b.id DESC");
        $blockStmt->execute([':from_at' => $fromValue->format('Y-m-d H:i:s'), ':to_at' => $toValue->format('Y-m-d H:i:s')]);
        foreach (($blockStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $events[] = [
                'id' => 'transfer-block-' . (int) $row['id'],
                'title' => 'Bloqueo · ' . (string) ($row['reason'] ?? 'Disponibilidad'),
                'start' => str_replace(' ', 'T', (string) $row['start_at']),
                'end' => str_replace(' ', 'T', (string) $row['end_at']),
                'color' => '#b45309',
                'extendedProps' => ['block_id' => (int) $row['id'], 'vehicle' => (string) ($row['vehicle_name'] ?? 'Toda la flota')],
            ];
        }
    } catch (Throwable $e) {
        return [];
    }
    return $events;
}

function transfers_eur(float $value): string
{
    return number_format($value, 2, ',', '.') . ' €';
}
