<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Geo\PostalWeatherService;

$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT NOT NULL)');
$calls = [];
$request = static function (string $url) use (&$calls): ?array {
    $calls[] = $url;
    if (str_starts_with($url, 'https://api.zippopotam.us/es/28001')) {
        return ['body' => json_encode(['places' => [[
            'place name' => 'Madrid', 'latitude' => '40.4200', 'longitude' => '-3.6900',
        ]]], JSON_THROW_ON_ERROR)];
    }
    if (str_starts_with($url, 'https://api.met.no/weatherapi/locationforecast/2.0/compact?')) {
        return ['body' => json_encode(['properties' => ['timeseries' => [[
            'data' => [
                'instant' => ['details' => ['air_temperature' => 18.6]],
                'next_1_hours' => ['summary' => ['symbol_code' => 'partlycloudy_day']],
            ],
        ]]]], JSON_THROW_ON_ERROR)];
    }
    return null;
};

$check(PostalWeatherService::forBusiness($pdo, $request) === null, 'Sin código postal no hay clima');
$check($calls === [], 'Sin código postal no se consulta a terceros');
$pdo->exec("INSERT INTO settings (`key`, `value`) VALUES ('business_postal_code', '28001'), ('business_country', 'España')");
$brief = PostalWeatherService::forBusiness($pdo, $request);
$check($brief === ['temperature' => 19, 'icon' => '🌤️', 'place' => 'Madrid', 'source' => 'MET Norway'], 'Se compone el clima local');
$check(count($calls) === 2, 'Solo geocodificación y previsión');
$check(str_contains($calls[1], 'lat=40.42') && str_contains($calls[1], 'lon=-3.69'), 'Coordenadas limitadas a cuatro decimales');
$calls = [];
$check(PostalWeatherService::forPostalCode('../invalid', 'España', $request) === null, 'Se rechaza código inválido');
$check(PostalWeatherService::forPostalCode('28001', 'País desconocido', $request) === null, 'Se rechaza país desconocido');
$check($calls === [], 'Una localización inválida no dispara solicitudes');
$missingForecast = static function (string $url): ?array {
    if (str_starts_with($url, 'https://api.zippopotam.us/')) {
        return ['body' => '{"places":[{"place name":"Madrid","latitude":"40.42","longitude":"-3.69"}]}'];
    }
    return null;
};
$check(PostalWeatherService::forPostalCode('28001', 'España', $missingForecast) === null, 'Si falla MET Norway se omite el clima');
echo "[PASS] Clima por código postal, icono, temperatura y ausencia segura de datos\n";
