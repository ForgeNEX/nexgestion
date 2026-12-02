<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Geo/AddressAutocompleteService.php';

use App\Geo\AddressAutocompleteService;

$q = trim((string) ($_GET['q'] ?? ''));
$limit = (int) ($_GET['limit'] ?? 8);
$countryCodes = trim((string) ($_GET['country_codes'] ?? 'es'));

if ($q === '' || mb_strlen($q) < 3) {
    return ['ok' => true, 'suggestions' => []];
}

$cacheKey = 'addr:auto:' . md5($q . '|' . $limit . '|' . $countryCodes);
try {
    $cached = app_cache()->get($cacheKey);
    if (is_array($cached) && isset($cached['suggestions']) && is_array($cached['suggestions'])) {
        return ['ok' => true, 'suggestions' => $cached['suggestions']];
    }
} catch (Throwable $e) {
}

$service = new AddressAutocompleteService();
$suggestions = $service->search($q, $limit, $countryCodes);

try {
    app_cache()->set($cacheKey, ['suggestions' => $suggestions], 600);
} catch (Throwable $e) {
}

return ['ok' => true, 'suggestions' => $suggestions];
