<?php

declare(strict_types=1);

function fichador_normalize_legal_document(string $value): string
{
    return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', trim($value)));
}

function fichador_validate_legal_document(string $type, string $document): bool
{
    $document = fichador_normalize_legal_document($document);
    $letters = 'TRWAGMYFPDXBNJZSQVHLCKE';

    if ($type === 'dni' && preg_match('/^(\d{8})([A-Z])$/', $document, $matches)) {
        return $matches[2] === $letters[((int) $matches[1]) % 23];
    }

    if ($type === 'nie' && preg_match('/^([XYZ])(\d{7})([A-Z])$/', $document, $matches)) {
        $prefix = ['X' => '0', 'Y' => '1', 'Z' => '2'][$matches[1]];
        return $matches[3] === $letters[((int) ($prefix . $matches[2])) % 23];
    }

    return false;
}

/** @return array<string, mixed>|null */
function fichador_legal_identity_for_user(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM time_clock_staff WHERE user_id = :user_id LIMIT 1');
    $stmt->execute([':user_id' => $userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

/** @return array{ok: bool, error: ?string, identity: ?array<string, mixed>} */
function fichador_require_legal_identity(PDO $pdo, int $userId): array
{
    $identity = fichador_legal_identity_for_user($pdo, $userId);
    if ($identity === null || (string) ($identity['legal_identity_locked_at'] ?? '') === '') {
        return ['ok' => false, 'error' => 'No puedes fichar hasta que RRHH complete y valide tu identidad laboral.', 'identity' => null];
    }
    if ((string) ($identity['employment_status'] ?? '') !== 'active') {
        return ['ok' => false, 'error' => 'Tu perfil laboral no está activo para fichar.', 'identity' => null];
    }

    $type = strtolower((string) ($identity['legal_document_type'] ?? ''));
    $document = fichador_normalize_legal_document((string) ($identity['legal_document_number'] ?? ''));
    $firstName = trim((string) ($identity['legal_first_name'] ?? ''));
    $surnames = trim((string) ($identity['legal_surnames'] ?? ''));
    $email = trim((string) ($identity['contact_email'] ?? ''));
    $address = trim((string) ($identity['address_line1'] ?? ''));
    $postalCode = trim((string) ($identity['address_postal_code'] ?? ''));
    $locality = trim((string) ($identity['address_locality'] ?? ''));
    $country = strtoupper(trim((string) ($identity['address_country_code'] ?? '')));

    if ($firstName === '' || $surnames === '' || !fichador_validate_legal_document($type, $document)
        || !filter_var($email, FILTER_VALIDATE_EMAIL) || $address === '' || $postalCode === '' || $locality === '' || !preg_match('/^[A-Z]{2}$/', $country)) {
        return ['ok' => false, 'error' => 'Tu perfil laboral legal está incompleto o no es válido. Contacta con RRHH.', 'identity' => null];
    }

    $identity['legal_document_number'] = $document;
    return ['ok' => true, 'error' => null, 'identity' => $identity];
}

/** @param array<string, mixed> $identity */
function fichador_legal_identity_snapshot(array $identity): array
{
    return [
        'name' => trim((string) $identity['legal_first_name'] . ' ' . (string) $identity['legal_surnames']),
        'document' => strtoupper((string) $identity['legal_document_type']) . ':' . fichador_normalize_legal_document((string) $identity['legal_document_number']),
    ];
}
