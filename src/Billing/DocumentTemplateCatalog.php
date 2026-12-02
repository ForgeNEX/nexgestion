<?php

final class DocumentTemplateCatalog
{
    public const DEFAULT_KEY = 'forge_classic_v1';

    /**
     * @return array<string,array<string,mixed>>
     */
    public static function all(): array
    {
        return [
            self::DEFAULT_KEY => [
                'key' => self::DEFAULT_KEY,
                'version' => 1,
                'label' => 'Clásica corporativa',
                'description' => 'Cabecera corporativa, datos fiscales en dos columnas, líneas, totales y pie bancario.',
                'tokens' => [
                    'accent' => '#cf2e2e',
                    'accent_strong' => '#b91c1c',
                    'ink' => '#111827',
                    'muted' => '#64748b',
                    'line' => '#d1d5db',
                    'watermark' => '#fee2e2',
                ],
            ],
            'forge_physical_v1' => [
                'key' => 'forge_physical_v1',
                'version' => 1,
                'label' => 'Papel profesional',
                'description' => 'Formato documental sobrio con cabecera enmarcada, inspirado en la composición física de Invio.',
                'tokens' => [
                    'accent' => '#0f766e',
                    'accent_strong' => '#115e59',
                    'ink' => '#172033',
                    'muted' => '#64748b',
                    'line' => '#cbd5e1',
                    'watermark' => '#ccfbf1',
                ],
            ],
        ];
    }

    public static function normalizeKey(string $key): string
    {
        $key = strtolower(trim($key));
        if (in_array($key, ['detailed', 'hero'], true)) {
            return self::DEFAULT_KEY;
        }

        return array_key_exists($key, self::all()) ? $key : self::DEFAULT_KEY;
    }

    /**
     * @return array<string,mixed>
     */
    public static function definition(string $key): array
    {
        return self::all()[self::normalizeKey($key)];
    }

    /**
     * @param array<string,mixed> $business
     * @param array<string,mixed> $runtime
     * @return array<string,mixed>
     */
    public static function snapshot(string $key, array $business, array $runtime): array
    {
        $template = self::definition($key);

        return [
            'key' => (string) $template['key'],
            'version' => (int) $template['version'],
            'tokens' => (array) $template['tokens'],
            'business' => [
                'name' => (string) ($business['name'] ?? ''),
                'legal_name' => (string) ($business['legal_name'] ?? ''),
                'tax_id' => (string) ($business['tax_id'] ?? ''),
                'email' => (string) ($business['email'] ?? ''),
                'phone' => (string) ($business['phone'] ?? ''),
                'website' => (string) ($business['website'] ?? ''),
                'country' => (string) ($business['country'] ?? ''),
                'address' => (string) ($business['address'] ?? ''),
                'logo_data_uri' => (string) ($business['logo_data_uri'] ?? ''),
            ],
            'runtime' => [
                'bank_iban' => (string) ($runtime['bank_iban'] ?? ''),
                'bank_holder' => (string) ($runtime['bank_holder'] ?? ''),
                'bank_bic' => (string) ($runtime['bank_bic'] ?? ''),
                'footer_note' => (string) ($runtime['footer_note'] ?? ''),
            ],
        ];
    }
}
