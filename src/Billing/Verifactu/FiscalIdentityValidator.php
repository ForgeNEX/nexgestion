<?php

declare(strict_types=1);

namespace App\Billing\Verifactu;

use RuntimeException;

/** Validates the Spanish fiscal identity required before an invoice is issued. */
final class FiscalIdentityValidator
{
    private const DNI_LETTERS = 'TRWAGMYFPDXBNJZSQVHLCKE';
    private const CIF_CONTROL_LETTERS = 'JABCDEFGHI';

    /** @return array<string,string> */
    public static function businessTypes(): array
    {
        return [
            'autonomo' => 'Autónomo / profesional',
            'sociedad_limitada' => 'Sociedad limitada (SL)',
            'sociedad_anonima' => 'Sociedad anónima (SA)',
            'cooperativa' => 'Cooperativa',
            'comunidad_bienes' => 'Comunidad de bienes',
            'asociacion_fundacion' => 'Asociación o fundación',
            'otra_persona_juridica' => 'Otra persona jurídica',
        ];
    }

    public static function normalizeIdentifier(string $identifier): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', trim($identifier)));
    }

    public static function isValidSpanishIdentifier(string $identifier): bool
    {
        return self::identifierKind($identifier) !== null;
    }

    /** @return 'dni'|'nie'|'cif'|null */
    public static function identifierKind(string $identifier): ?string
    {
        $value = self::normalizeIdentifier($identifier);
        if (preg_match('/^\d{8}[A-Z]$/', $value) === 1) {
            return self::dniLetterMatches(substr($value, 0, 8), $value[8]) ? 'dni' : null;
        }
        if (preg_match('/^[XYZ]\d{7}[A-Z]$/', $value) === 1) {
            $numeric = strtr($value[0], ['X' => '0', 'Y' => '1', 'Z' => '2']) . substr($value, 1, 7);
            return self::dniLetterMatches($numeric, $value[8]) ? 'nie' : null;
        }
        if (preg_match('/^[ABCDEFGHJKLMNPQRSUVW]\d{7}[0-9A-J]$/', $value) !== 1) {
            return null;
        }

        $digits = substr($value, 1, 7);
        $sum = 0;
        foreach (str_split($digits) as $index => $digit) {
            $number = (int) $digit;
            if ($index % 2 === 0) {
                $number *= 2;
                $sum += intdiv($number, 10) + ($number % 10);
            } else {
                $sum += $number;
            }
        }
        $controlNumber = (10 - ($sum % 10)) % 10;
        $control = $value[8];
        $first = $value[0];
        $letterControl = self::CIF_CONTROL_LETTERS[$controlNumber];
        if (in_array($first, ['K', 'P', 'Q', 'S'], true)) {
            return $control === $letterControl ? 'cif' : null;
        }
        if (in_array($first, ['A', 'B', 'E', 'H'], true)) {
            return $control === (string) $controlNumber ? 'cif' : null;
        }
        return ($control === (string) $controlNumber || $control === $letterControl) ? 'cif' : null;
    }

    /** @param array<string,mixed> $config */
    public static function assertIssuerConfiguration(array $config): void
    {
        $name = trim((string) ($config['taxpayer_name'] ?? ''));
        $type = trim((string) ($config['taxpayer_business_type'] ?? ''));
        $identifier = self::normalizeIdentifier((string) ($config['taxpayer_nif'] ?? ''));
        $kind = self::identifierKind($identifier);
        if ($name === '' || self::length($name) < 2 || self::length($name) > 120) {
            throw new RuntimeException('Completa el nombre o razón social del obligado tributario (2 a 120 caracteres).');
        }
        if (!array_key_exists($type, self::businessTypes())) {
            throw new RuntimeException('Selecciona la forma jurídica o tipo de actividad del obligado tributario.');
        }
        if ($kind === null) {
            throw new RuntimeException('El NIF/NIE/CIF del obligado tributario no supera la validación oficial de control.');
        }
        if ($type === 'autonomo' && !in_array($kind, ['dni', 'nie'], true)) {
            throw new RuntimeException('Un autónomo debe identificarse con un DNI o NIE válido.');
        }
        if ($type !== 'autonomo' && $kind !== 'cif') {
            throw new RuntimeException('La forma jurídica seleccionada debe identificarse con un CIF válido.');
        }

        $address = trim((string) ($config['taxpayer_address'] ?? ''));
        $postalCode = trim((string) ($config['taxpayer_postal_code'] ?? ''));
        $city = trim((string) ($config['taxpayer_city'] ?? ''));
        $province = trim((string) ($config['taxpayer_province'] ?? ''));
        $country = self::lower(trim((string) ($config['taxpayer_country'] ?? 'España')));
        if (self::length($address) < 4 || self::length($city) < 2 || self::length($province) < 2 || preg_match('/^\d{5}$/', $postalCode) !== 1) {
            throw new RuntimeException('Completa domicilio fiscal, código postal español, municipio y provincia antes de emitir.');
        }
        if (!in_array($country, ['españa', 'espana', 'es', 'spain'], true)) {
            throw new RuntimeException('La primera fase fiscal solo admite obligados tributarios establecidos en España.');
        }
    }

    private static function dniLetterMatches(string $number, string $letter): bool
    {
        return self::DNI_LETTERS[((int) $number) % 23] === $letter;
    }

    private static function length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    private static function lower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }
}
