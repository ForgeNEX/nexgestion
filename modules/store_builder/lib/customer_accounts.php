<?php

require_once dirname(__DIR__, 3) . '/src/Auth/client_portal_accounts.php';
require_once dirname(__DIR__, 3) . '/src/Auth/password_reset.php';

if (!function_exists('store_builder_split_customer_name')) {
    function store_builder_split_customer_name(string $fullName): array
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $fullName) ?? '');
        if ($clean === '') {
            return ['name' => 'Cliente tienda', 'first_name' => 'Cliente', 'last_name1' => 'Tienda'];
        }

        $parts = preg_split('/\s+/u', $clean) ?: [];
        $firstName = trim((string) ($parts[0] ?? 'Cliente'));
        $rest = array_slice($parts, 1);
        $lastName1 = trim(implode(' ', $rest));
        if ($lastName1 === '') {
            $lastName1 = 'Tienda';
        }

        return [
            'name' => $clean,
            'first_name' => $firstName,
            'last_name1' => $lastName1,
        ];
    }
}

if (!function_exists('store_builder_resolve_customer_client')) {
    function store_builder_resolve_customer_client(PDO $pdo, string $customerName, string $customerEmail, array $profile = []): array
    {
        $email = strtolower(trim($customerEmail));
        $nameParts = store_builder_split_customer_name($customerName);
        $phone = trim((string) ($profile['phone'] ?? ''));
        $dni = trim((string) ($profile['dni'] ?? ''));
        $address = trim((string) ($profile['address'] ?? ''));
        $zipCode = trim((string) ($profile['zip_code'] ?? ''));
        $city = trim((string) ($profile['city'] ?? ''));
        $province = trim((string) ($profile['province'] ?? ''));
        $country = trim((string) ($profile['country'] ?? 'España'));
        if ($country === '') {
            $country = 'España';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Email de cliente inválido.'];
        }

        try {
            $stmt = $pdo->prepare('
                SELECT id, name, email, client_type, lifecycle_stage
                FROM clients
                WHERE LOWER(email) = LOWER(:email)
                LIMIT 1
            ');
            $stmt->execute([':email' => $email]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

            $clientId = 0;
            $sendWelcome = false;
            $wasCreated = false;
            $stageChanged = false;

            if ($existing) {
                $clientId = (int) ($existing['id'] ?? 0);
                $clientType = strtolower(trim((string) ($existing['client_type'] ?? 'persona')));
                $stage = strtolower(trim((string) ($existing['lifecycle_stage'] ?? '')));
                if ($clientType === 'empresa') {
                    return ['ok' => false, 'error' => 'Este email ya está asociado a una empresa del CRM; usa otro correo o revisa la ficha existente.'];
                }
                if ($stage !== 'cliente') {
                    $update = $pdo->prepare("
                        UPDATE clients
                        SET lifecycle_stage = 'cliente',
                            name = CASE WHEN COALESCE(TRIM(name), '') = '' THEN :name ELSE name END,
                            first_name = CASE WHEN COALESCE(TRIM(first_name), '') = '' THEN :first_name ELSE first_name END,
                            last_name1 = CASE WHEN COALESCE(TRIM(last_name1), '') = '' THEN :last_name1 ELSE last_name1 END,
                            phone = CASE WHEN COALESCE(TRIM(phone), '') = '' THEN :phone ELSE phone END,
                            dni = CASE WHEN COALESCE(TRIM(dni), '') = '' THEN :dni ELSE dni END,
                            address = CASE WHEN COALESCE(TRIM(address), '') = '' THEN :address ELSE address END,
                            zip_code = CASE WHEN COALESCE(TRIM(zip_code), '') = '' THEN :zip_code ELSE zip_code END,
                            city = CASE WHEN COALESCE(TRIM(city), '') = '' THEN :city ELSE city END,
                            province = CASE WHEN COALESCE(TRIM(province), '') = '' THEN :province ELSE province END,
                            country = CASE WHEN COALESCE(TRIM(country), '') = '' THEN :country ELSE country END,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE id = :id
                    ");
                    $update->execute([
                        ':name' => $nameParts['name'],
                        ':first_name' => $nameParts['first_name'],
                        ':last_name1' => $nameParts['last_name1'],
                        ':phone' => $phone !== '' ? $phone : null,
                        ':dni' => $dni !== '' ? $dni : null,
                        ':address' => $address !== '' ? $address : null,
                        ':zip_code' => $zipCode !== '' ? $zipCode : null,
                        ':city' => $city !== '' ? $city : null,
                        ':province' => $province !== '' ? $province : null,
                        ':country' => $country,
                        ':id' => $clientId,
                    ]);
                    $stageChanged = true;
                } else {
                    $update = $pdo->prepare("
                        UPDATE clients
                        SET phone = CASE WHEN COALESCE(TRIM(phone), '') = '' THEN :phone ELSE phone END,
                            dni = CASE WHEN COALESCE(TRIM(dni), '') = '' THEN :dni ELSE dni END,
                            address = CASE WHEN COALESCE(TRIM(address), '') = '' THEN :address ELSE address END,
                            zip_code = CASE WHEN COALESCE(TRIM(zip_code), '') = '' THEN :zip_code ELSE zip_code END,
                            city = CASE WHEN COALESCE(TRIM(city), '') = '' THEN :city ELSE city END,
                            province = CASE WHEN COALESCE(TRIM(province), '') = '' THEN :province ELSE province END,
                            country = CASE WHEN COALESCE(TRIM(country), '') = '' THEN :country ELSE country END,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE id = :id
                    ");
                    $update->execute([
                        ':phone' => $phone !== '' ? $phone : null,
                        ':dni' => $dni !== '' ? $dni : null,
                        ':address' => $address !== '' ? $address : null,
                        ':zip_code' => $zipCode !== '' ? $zipCode : null,
                        ':city' => $city !== '' ? $city : null,
                        ':province' => $province !== '' ? $province : null,
                        ':country' => $country,
                        ':id' => $clientId,
                    ]);
                }
            } else {
                $insert = $pdo->prepare("
                    INSERT INTO clients (
                        name, first_name, last_name1, client_type, lifecycle_stage, email, phone, dni, address, zip_code, city, province, country
                    ) VALUES (
                        :name, :first_name, :last_name1, 'persona', 'cliente', :email, :phone, :dni, :address, :zip_code, :city, :province, :country
                    )
                ");
                $insert->execute([
                    ':name' => $nameParts['name'],
                    ':first_name' => $nameParts['first_name'],
                    ':last_name1' => $nameParts['last_name1'],
                    ':email' => $email,
                    ':phone' => $phone !== '' ? $phone : null,
                    ':dni' => $dni !== '' ? $dni : null,
                    ':address' => $address !== '' ? $address : null,
                    ':zip_code' => $zipCode !== '' ? $zipCode : null,
                    ':city' => $city !== '' ? $city : null,
                    ':province' => $province !== '' ? $province : null,
                    ':country' => $country,
                ]);
                $clientId = (int) $pdo->lastInsertId();
                $wasCreated = $clientId > 0;
            }

            if ($clientId <= 0) {
                return ['ok' => false, 'error' => 'No se pudo resolver el cliente del CRM.'];
            }

            $portalBefore = $pdo->prepare('SELECT client_id FROM client_portal_accounts WHERE client_id = :client_id LIMIT 1');
            $portalBefore->execute([':client_id' => $clientId]);
            $hadPortalAccount = (bool) $portalBefore->fetchColumn();

            client_portal_sync_accounts_from_clients($pdo, $clientId);
            $sendWelcome = $wasCreated || $stageChanged || !$hadPortalAccount;

            $welcomeWarning = '';
            if ($sendWelcome) {
                $welcome = password_reset_request($pdo, 'client', $email, true);
                if (!($welcome['ok'] ?? false)) {
                    $welcomeWarning = (string) ($welcome['error'] ?? 'No se pudo enviar el email de acceso al portal.');
                }
            }

            return [
                'ok' => true,
                'client_id' => $clientId,
                'was_created' => $wasCreated,
                'stage_changed' => $stageChanged,
                'welcome_sent' => $sendWelcome && $welcomeWarning === '',
                'warning' => $welcomeWarning,
            ];
        } catch (Throwable $e) {
            error_log('store_builder resolve customer client: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo preparar la ficha del cliente en el CRM.'];
        }
    }
}
