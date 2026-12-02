<?php

require_once __DIR__ . '/DocumentTemplateCatalog.php';

final class BillingDocumentContext
{
    /**
     * @return array<string,array<string,mixed>>
     */
    public static function load(PDO $pdo): array
    {
        $business = [
            'name' => 'NEXGestion CRM',
            'legal_name' => 'NEXGestion CRM',
            'tax_id' => '',
            'email' => '',
            'phone' => '',
            'website' => '',
            'privacy_policy_url' => '',
            'country' => 'España',
            'address' => '',
            'logo_path' => '',
            'logo_data_uri' => '',
        ];
        $runtime = [
            'series_code' => 'FRA',
            'initial_invoice_number' => '0001',
            'default_currency' => 'EUR',
            'default_template_key' => DocumentTemplateCatalog::DEFAULT_KEY,
            'document_type_defaults' => self::defaultDocumentTypeDefaults(),
            'tax_catalog' => self::defaultTaxCatalog(),
            'bank_iban' => '',
            'bank_holder' => '',
            'bank_bic' => '',
            'footer_note' => '',
        ];

        $verifactu = function_exists('app_verifactu') ? app_verifactu()->getConfig() : [];

        try {
            $settingsStmt = $pdo->query("
                SELECT `key`, `value`
                FROM settings
                WHERE `key` IN (
                    'business_name',
                    'business_legal_name',
                    'business_tax_id',
                    'business_email',
                    'business_phone',
                    'business_website',
                    'business_privacy_policy_url',
                    'business_country',
                    'business_address',
                    'business_logo_path',
                    'billing_default_series_code',
                    'billing_initial_invoice_number',
                    'billing_default_currency',
                    'billing_default_template_key',
                    'billing_document_type_defaults',
                    'billing_tax_catalog',
                    'billing_bank_iban',
                    'billing_bank_holder',
                    'billing_bank_bic',
                    'billing_footer_note'
                )
            ");
            foreach (($settingsStmt ? ($settingsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : []) as $settingRow) {
                $settingKey = (string) ($settingRow['key'] ?? '');
                $settingValue = trim((string) ($settingRow['value'] ?? ''));
                if ($settingKey === 'business_name' && $settingValue !== '') {
                    $business['name'] = $settingValue;
                } elseif ($settingKey === 'business_legal_name' && $settingValue !== '') {
                    $business['legal_name'] = $settingValue;
                } elseif ($settingKey === 'business_tax_id') {
                    $business['tax_id'] = $settingValue;
                } elseif ($settingKey === 'business_email') {
                    $business['email'] = $settingValue;
                } elseif ($settingKey === 'business_phone') {
                    $business['phone'] = $settingValue;
                } elseif ($settingKey === 'business_website') {
                    $business['website'] = $settingValue;
                } elseif ($settingKey === 'business_privacy_policy_url') {
                    $business['privacy_policy_url'] = $settingValue;
                } elseif ($settingKey === 'business_country') {
                    $business['country'] = $settingValue !== '' ? $settingValue : 'España';
                } elseif ($settingKey === 'business_address') {
                    $business['address'] = $settingValue;
                } elseif ($settingKey === 'business_logo_path') {
                    $business['logo_path'] = $settingValue;
                } elseif ($settingKey === 'billing_default_series_code' && $settingValue !== '') {
                    $runtime['series_code'] = strtoupper($settingValue);
                } elseif ($settingKey === 'billing_initial_invoice_number' && $settingValue !== '') {
                    $runtime['initial_invoice_number'] = $settingValue;
                } elseif ($settingKey === 'billing_default_currency' && $settingValue !== '') {
                    $runtime['default_currency'] = strtoupper($settingValue);
                } elseif ($settingKey === 'billing_default_template_key') {
                    $runtime['default_template_key'] = DocumentTemplateCatalog::normalizeKey($settingValue);
                } elseif ($settingKey === 'billing_document_type_defaults') {
                    $runtime['document_type_defaults'] = self::normalizeDocumentTypeDefaults($settingValue);
                } elseif ($settingKey === 'billing_tax_catalog') {
                    $runtime['tax_catalog'] = self::normalizeTaxCatalog($settingValue);
                } elseif ($settingKey === 'billing_bank_iban') {
                    $runtime['bank_iban'] = strtoupper($settingValue);
                } elseif ($settingKey === 'billing_bank_holder') {
                    $runtime['bank_holder'] = $settingValue;
                } elseif ($settingKey === 'billing_bank_bic') {
                    $runtime['bank_bic'] = strtoupper($settingValue);
                } elseif ($settingKey === 'billing_footer_note') {
                    $runtime['footer_note'] = $settingValue;
                }
            }
        } catch (Throwable $e) {
            // noop
        }

        if (trim((string) ($verifactu['taxpayer_name'] ?? '')) !== '') {
            $business['legal_name'] = trim((string) $verifactu['taxpayer_name']);
        }
        if (trim((string) ($verifactu['taxpayer_nif'] ?? '')) !== '') {
            $business['tax_id'] = trim((string) $verifactu['taxpayer_nif']);
        }

        self::hydrateLogoSources($business);

        return [
            'business' => $business,
            'runtime' => $runtime,
            'verifactu' => $verifactu,
        ];
    }

    /**
     * Keep a browser-safe URL for previews and an embedded variant for PDF output.
     * The CRM mark is used when the tenant has not uploaded a business logo yet.
     *
     * @param array<string,mixed> $business
     */
    private static function hydrateLogoSources(array &$business): void
    {
        $relativePath = ltrim(str_replace('\\', '/', trim((string) ($business['logo_path'] ?? ''))), '/');
        $root = dirname(__DIR__, 2);
        $fallback = 'assets/logo.svg';

        if ($relativePath === '' || !preg_match('#^(uploads/business|assets)/[a-zA-Z0-9_./-]+$#', $relativePath)) {
            $relativePath = $fallback;
        }

        $absolutePath = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        if (!is_file($absolutePath) || !is_readable($absolutePath)) {
            $relativePath = $fallback;
            $absolutePath = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        }

        $business['logo_path'] = function_exists('app_path') ? app_path($relativePath) : $relativePath;
        if (!is_file($absolutePath) || !is_readable($absolutePath)) {
            return;
        }

        $extension = strtolower((string) pathinfo($absolutePath, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            default => '',
        };
        if ($mime === '') {
            return;
        }

        $contents = file_get_contents($absolutePath);
        if ($contents !== false) {
            $business['logo_data_uri'] = 'data:' . $mime . ';base64,' . base64_encode($contents);
        }
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    public static function defaultDocumentTypeDefaults(): array
    {
        return [
            'FACTURA' => ['label' => 'Factura', 'series_code' => 'FRA', 'start_number' => '0001'],
            'ALBARAN' => ['label' => 'Albarán (Entrega)', 'series_code' => 'ALB', 'start_number' => '0001'],
            'RECTIFICATIVA' => ['label' => 'Factura Rectificativa', 'series_code' => 'REC', 'start_number' => '0001'],
            'FACTURA PROFORMA' => ['label' => 'Factura Proforma', 'series_code' => 'PRO', 'start_number' => '0001'],
            'PRESUPUESTO' => ['label' => 'Presupuesto', 'series_code' => 'PRE', 'start_number' => '0001'],
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function defaultTaxCatalog(): array
    {
        return [
            ['key' => 'iva_21', 'name' => 'IVA General 21%', 'type' => 'IVA', 'rate' => 21.0, 'is_default' => true],
            ['key' => 'iva_10', 'name' => 'IVA Reducido 10%', 'type' => 'IVA', 'rate' => 10.0, 'is_default' => false],
            ['key' => 'iva_4', 'name' => 'IVA Superreducido 4%', 'type' => 'IVA', 'rate' => 4.0, 'is_default' => false],
            ['key' => 'iva_0', 'name' => 'IVA Exento 0%', 'type' => 'IVA', 'rate' => 0.0, 'is_default' => false],
            ['key' => 'irpf_0', 'name' => 'Sin IRPF', 'type' => 'IRPF', 'rate' => 0.0, 'is_default' => true],
            ['key' => 'irpf_7', 'name' => 'IRPF 7%', 'type' => 'IRPF', 'rate' => 7.0, 'is_default' => false],
            ['key' => 'irpf_15', 'name' => 'IRPF 15%', 'type' => 'IRPF', 'rate' => 15.0, 'is_default' => false],
        ];
    }

    /**
     * @param mixed $raw
     * @return array<string,array<string,mixed>>
     */
    public static function normalizeDocumentTypeDefaults($raw): array
    {
        $defaults = self::defaultDocumentTypeDefaults();
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($decoded)) {
            return $defaults;
        }

        $normalized = [];
        foreach ($defaults as $docType => $baseConfig) {
            $row = isset($decoded[$docType]) && is_array($decoded[$docType]) ? $decoded[$docType] : [];
            $seriesCode = strtoupper(trim((string) ($row['series_code'] ?? $baseConfig['series_code'])));
            if ($seriesCode === '') {
                $seriesCode = (string) $baseConfig['series_code'];
            }
            $startNumber = trim((string) ($row['start_number'] ?? $baseConfig['start_number']));
            if ($startNumber === '' || !preg_match('/^\d+$/', $startNumber)) {
                $startNumber = (string) $baseConfig['start_number'];
            }
            $normalized[$docType] = [
                'label' => (string) $baseConfig['label'],
                'series_code' => $seriesCode,
                'start_number' => str_pad($startNumber, max(4, strlen($startNumber)), '0', STR_PAD_LEFT),
            ];
        }

        return $normalized;
    }

    /**
     * @param mixed $raw
     * @return array<int,array<string,mixed>>
     */
    public static function normalizeTaxCatalog($raw): array
    {
        $defaults = self::defaultTaxCatalog();
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        $rows = is_array($decoded) ? array_values($decoded) : [];
        $normalized = [];
        $defaultSeen = ['IVA' => false, 'IRPF' => false];

        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                continue;
            }
            $type = strtoupper(trim((string) ($row['type'] ?? '')));
            if (!in_array($type, ['IVA', 'IRPF'], true)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            $rate = round((float) ($row['rate'] ?? 0), 2);
            $key = trim((string) ($row['key'] ?? ''));
            if ($name === '') {
                $name = $type . ' ' . rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.') . '%';
            }
            if ($key === '') {
                $key = strtolower($type) . '_' . $index;
            }
            $isDefault = !empty($row['is_default']) && !$defaultSeen[$type];
            if ($isDefault) {
                $defaultSeen[$type] = true;
            }
            $normalized[] = [
                'key' => preg_replace('/[^a-z0-9_\\-]/i', '_', strtolower($key)) ?: strtolower($type) . '_' . $index,
                'name' => $name,
                'type' => $type,
                'rate' => $rate,
                'is_default' => $isDefault,
            ];
        }

        foreach (['IVA', 'IRPF'] as $type) {
            $exists = array_values(array_filter($normalized, static fn (array $row): bool => (string) ($row['type'] ?? '') === $type));
            if ($exists === []) {
                foreach ($defaults as $defaultRow) {
                    if ((string) $defaultRow['type'] === $type) {
                        $normalized[] = $defaultRow;
                    }
                }
                continue;
            }
            if (!$defaultSeen[$type]) {
                foreach ($normalized as $idx => $row) {
                    if ((string) ($row['type'] ?? '') === $type) {
                        $normalized[$idx]['is_default'] = true;
                        break;
                    }
                }
            }
        }

        return array_values($normalized);
    }
}
