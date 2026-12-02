<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_contratos.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../../../src/CustomFields/CustomFieldService.php';
require_once __DIR__ . '/../../../src/CRM/IdentityProfile.php';

use App\CustomFields\CustomFieldService;
use App\CRM\IdentityProfile;

if (!energia_table_has_column($pdo, 'clients', 'id')) {
    return ['ok' => false, 'error' => 'La tabla de clientes CRM no está disponible.'];
}

$clientType = strtolower(trim((string) ($_POST['client_type'] ?? 'persona')));
$clientType = $clientType === 'empresa' ? 'empresa' : 'persona';
$representativeIds = $_POST['representative_ids'] ?? [];
if (!is_array($representativeIds)) {
    $representativeIds = [$representativeIds];
}
$representativeIds = array_values(array_unique(array_filter(array_map(static fn($value): int => (int) $value, $representativeIds), static fn(int $value): bool => $value > 0)));
if ($clientType === 'empresa' && $representativeIds === []) {
    return ['ok' => false, 'error' => 'Selecciona al menos un representante para la empresa.'];
}
if ($clientType === 'empresa' && !energia_table_exists($pdo, 'client_representatives')) {
    return ['ok' => false, 'error' => 'La relación de representantes del CRM no está disponible.'];
}
$firstName = trim((string) ($_POST['first_name'] ?? ''));
$lastName1 = trim((string) ($_POST['last_name1'] ?? ''));
$lastName2 = trim((string) ($_POST['last_name2'] ?? ''));
$companyName = trim((string) ($_POST['company_name'] ?? ''));
$name = $clientType === 'empresa'
    ? $companyName
    : trim(implode(' ', array_filter([$firstName, $lastName1, $lastName2], static fn (string $value): bool => $value !== '')));
if ($name === '') {
    return ['ok' => false, 'error' => $clientType === 'empresa' ? 'Indica la razón social.' : 'Indica al menos el nombre del titular.'];
}

$dni = strtoupper(trim((string) ($_POST['dni'] ?? '')));
$documentType = IdentityProfile::normalizeDocumentType((string) ($_POST['document_type'] ?? ''));
$nationality = trim((string) ($_POST['nationality'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'El correo electrónico no es válido.'];
}
$clientIban = energia_normalize_iban((string) ($_POST['iban'] ?? $_POST['iban_cliente'] ?? ''));
if (!energia_iban_is_valid($clientIban)) {
    return ['ok' => false, 'error' => 'El IBAN del cliente no es válido.'];
}
if (!IdentityProfile::isAllowed($clientType, $documentType) || ($clientType === 'empresa' && $documentType !== 'cif')) {
    return ['ok' => false, 'error' => 'El tipo de documento no corresponde al tipo de titular.'];
}
if ($documentType !== 'nie') {
    $nationality = '';
}

$documentColumn = energia_table_has_column($pdo, 'clients', 'document_id') ? 'document_id' : (energia_table_has_column($pdo, 'clients', 'dni') ? 'dni' : '');
try {
    if ($dni !== '' && $documentColumn !== '') {
        $existing = $pdo->prepare('SELECT id, name, ' . $documentColumn . ' AS documento, phone, email FROM clients WHERE UPPER(REPLACE(REPLACE(COALESCE(' . $documentColumn . ', ""), " ", ""), "-", "")) = ? LIMIT 1');
        $existing->execute([energia_normalize_supply_code($dni)]);
        $row = $existing->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            return ['ok' => true, 'existing' => true, 'message' => 'Se ha seleccionado el cliente CRM ya existente.', 'client' => $row];
        }
    }
    if ($email !== '' && energia_table_has_column($pdo, 'clients', 'email')) {
        $existing = $pdo->prepare('SELECT id, name, ' . ($documentColumn !== '' ? $documentColumn : 'NULL') . ' AS documento, phone, email FROM clients WHERE LOWER(email) = LOWER(?) LIMIT 1');
        $existing->execute([$email]);
        $row = $existing->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            return ['ok' => true, 'existing' => true, 'message' => 'Se ha seleccionado el cliente CRM ya existente.', 'client' => $row];
        }
    }

    $raw = [
        'name' => $name, 'first_name' => $clientType === 'empresa' ? '' : $firstName,
        'last_name1' => $clientType === 'empresa' ? '' : $lastName1, 'last_name2' => $clientType === 'empresa' ? '' : $lastName2,
        'birth_date' => $clientType === 'empresa' ? '' : trim((string) ($_POST['birth_date'] ?? '')),
        'client_type' => $clientType, 'lifecycle_stage' => 'cliente',
        'address' => trim((string) ($_POST['address'] ?? '')), 'zip_code' => trim((string) ($_POST['zip_code'] ?? '')),
        'city' => trim((string) ($_POST['city'] ?? '')), 'province' => trim((string) ($_POST['province'] ?? '')),
        'country' => trim((string) ($_POST['country'] ?? '')) ?: 'España', 'phone' => trim((string) ($_POST['phone'] ?? '')), 'email' => $email,
        'document_type' => $documentType, 'nationality' => $nationality, 'iban' => $clientIban,
    ];
    if ($documentColumn !== '') { $raw[$documentColumn] = $dni; }
    $columns = [];
    $params = [];
    foreach ($raw as $column => $value) {
        if (!energia_table_has_column($pdo, 'clients', $column)) { continue; }
        $columns[] = $column;
        $params[':' . $column] = $value === '' ? null : $value;
    }
    $stmt = $pdo->prepare('INSERT INTO clients (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_keys($params)) . ')');
    $pdo->beginTransaction();
    $stmt->execute($params);
    $clientId = (int) $pdo->lastInsertId();
    $custom = CustomFieldService::saveEntityValues($pdo, 'client', $clientId, [
        'clasificacion_energia' => trim((string) ($_POST['clasificacion_energia'] ?? '')),
    ]);
    if (!($custom['ok'] ?? false)) { throw new RuntimeException((string) ($custom['error'] ?? 'No se pudieron guardar los datos de Energía.')); }
    if ($clientType === 'empresa') {
        $placeholders = implode(', ', array_fill(0, count($representativeIds), '?'));
        $representativeSql = 'SELECT id FROM clients WHERE id IN (' . $placeholders . ')';
        if (energia_table_has_column($pdo, 'clients', 'client_type')) {
            $representativeSql .= " AND COALESCE(client_type, 'persona') <> 'empresa'";
        }
        $representativeStmt = $pdo->prepare($representativeSql);
        $representativeStmt->execute($representativeIds);
        $validRepresentativeIds = array_map(static fn(array $row): int => (int) ($row['id'] ?? 0), $representativeStmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        if (count($validRepresentativeIds) !== count($representativeIds)) {
            throw new RuntimeException('Todos los representantes deben ser clientes persona válidos.');
        }
        $linkRepresentative = $pdo->prepare('INSERT INTO client_representatives (company_client_id, representative_client_id) VALUES (?, ?)');
        foreach ($validRepresentativeIds as $representativeId) {
            $linkRepresentative->execute([$clientId, $representativeId]);
        }
    }
    $pdo->commit();
    return ['ok' => true, 'message' => 'Ficha de cliente creada y vinculada al contrato.', 'client' => ['id' => $clientId, 'name' => $name, 'documento' => $dni, 'phone' => $raw['phone'], 'email' => $email, 'iban_cliente' => $clientIban]];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('[energia] create_contract_client: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la ficha del cliente.'];
}
