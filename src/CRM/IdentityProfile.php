<?php

declare(strict_types=1);

namespace App\CRM;

final class IdentityProfile
{
    /** @var array<string, string> */
    private const DOCUMENT_TYPES = [
        'dni' => 'DNI',
        'nie' => 'NIE',
        'passport' => 'Pasaporte',
        'cif' => 'CIF',
    ];

    public static function normalizeDocumentType(string $value): string
    {
        $value = strtolower(trim($value));
        $value = strtr($value, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
        if (in_array($value, ['pasaporte', 'passport'], true)) {
            return 'passport';
        }
        return array_key_exists($value, self::DOCUMENT_TYPES) ? $value : '';
    }

    public static function label(string $value): string
    {
        $key = self::normalizeDocumentType($value);
        return self::DOCUMENT_TYPES[$key] ?? '';
    }

    /** @return array<string, string> */
    public static function optionsForParty(string $partyType): array
    {
        return strtolower(trim($partyType)) === 'empresa'
            ? ['cif' => self::DOCUMENT_TYPES['cif']]
            : [
                'dni' => self::DOCUMENT_TYPES['dni'],
                'nie' => self::DOCUMENT_TYPES['nie'],
                'passport' => self::DOCUMENT_TYPES['passport'],
            ];
    }

    public static function isAllowed(string $partyType, string $documentType): bool
    {
        $documentType = self::normalizeDocumentType($documentType);
        return $documentType === '' || array_key_exists($documentType, self::optionsForParty($partyType));
    }

    public static function requiresNationality(string $documentType): bool
    {
        return self::normalizeDocumentType($documentType) === 'nie';
    }

    public static function normalizeIban(string $value): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', trim($value)));
    }

    public static function isValidIban(string $value): bool
    {
        $value = self::normalizeIban($value);
        if ($value === '') {
            return true;
        }
        return (bool) preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $value);
    }
}
