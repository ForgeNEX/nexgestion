<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Mobile/AppReleaseManifest.php';

use App\Mobile\AppReleaseManifest;

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures++;
        echo "[FAIL] {$message}\n";
        return;
    }
    echo "[PASS] {$message}\n";
};

$valid = AppReleaseManifest::windowsReleaseFromJson(json_encode([
    'windows' => [
        'version' => '35.0',
        'download_url' => 'https://www.nexgestion.es/apps/nexgestion-35.0-windows.zip',
    ],
], JSON_THROW_ON_ERROR));
$assert($valid === [
    'version' => '35.0',
    'download_url' => 'https://www.nexgestion.es/apps/nexgestion-35.0-windows.zip',
], 'Acepta la versión y descarga oficiales de Windows.');

$macos = AppReleaseManifest::macosReleaseFromJson(json_encode([
    'macos' => [
        'version' => '35.0',
        'download_url' => 'https://www.nexgestion.es/apps/nexgestion-35.0-macos.dmg',
    ],
], JSON_THROW_ON_ERROR));
$assert($macos === [
    'version' => '35.0',
    'download_url' => 'https://www.nexgestion.es/apps/nexgestion-35.0-macos.dmg',
], 'Acepta la versión y descarga oficiales de macOS.');

$android = AppReleaseManifest::androidReleaseFromJson(json_encode([
    'android' => [
        'version' => '35.0',
        'store_url' => 'https://play.google.com/store/apps/details?id=com.forgenex.website',
    ],
], JSON_THROW_ON_ERROR));
$assert($android === [
    'version' => '35.0',
    'store_url' => 'https://play.google.com/store/apps/details?id=com.forgenex.website',
], 'Acepta la versión Android y su enlace oficial de Google Play.');

$invalidHost = AppReleaseManifest::windowsReleaseFromJson(json_encode([
    'windows' => ['version' => '35.0', 'download_url' => 'https://downloads.example.com/nexgestion.zip'],
], JSON_THROW_ON_ERROR));
$assert($invalidHost === null, 'Rechaza enlaces de descarga fuera del host oficial.');

$invalidJson = AppReleaseManifest::windowsReleaseFromJson('{');
$assert($invalidJson === null, 'Rechaza manifiestos inválidos sin romper Login o Perfil.');

echo "\nFailures: {$failures}\n";
exit($failures > 0 ? 1 : 0);
