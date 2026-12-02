<?php

declare(strict_types=1);

namespace App\Geo;

final class AddressAutocompleteService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function search(
        string $query,
        int $limit = 8,
        string $countryCodes = 'es',
        float $timeoutSeconds = 6.0
    ): array
    {
        $query = trim($query);
        if ($query === '' || mb_strlen($query) < 3) {
            return [];
        }

        $limit = max(1, min(10, $limit));
        $countryCodes = preg_replace('/[^a-z,]/', '', strtolower(trim($countryCodes)));
        $timeoutSeconds = max(0.1, min(10.0, $timeoutSeconds));

        $url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1'
            . '&limit=' . $limit
            . '&q=' . rawurlencode($query);
        if ($countryCodes !== '') {
            $url .= '&countrycodes=' . rawurlencode($countryCodes);
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $timeoutSeconds,
                'header' => "User-Agent: NEXGestion/1.0 (+https://forgenex.com)\r\nAccept: application/json\r\n",
            ],
        ]);

        $raw = @file_get_contents($url, false, $ctx);
        if (!is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        $result = [];
        foreach ($decoded as $row) {
            if (!is_array($row)) {
                continue;
            }
            $address = is_array($row['address'] ?? null) ? $row['address'] : [];
            $street = trim((string) (($address['road'] ?? '') . ' ' . ($address['house_number'] ?? '')));
            $city = (string) ($address['city'] ?? $address['town'] ?? $address['village'] ?? $address['municipality'] ?? '');
            $province = (string) ($address['state'] ?? $address['county'] ?? '');
            $zipCode = (string) ($address['postcode'] ?? '');

            $result[] = [
                'label' => (string) ($row['display_name'] ?? $street),
                'address' => $street,
                'zip_code' => $zipCode,
                'city' => $city,
                'province' => $province,
                'country' => (string) ($address['country'] ?? ''),
                'lat' => isset($row['lat']) ? (float) $row['lat'] : null,
                'lon' => isset($row['lon']) ? (float) $row['lon'] : null,
            ];
        }

        return $result;
    }
}
