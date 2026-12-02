<?php

declare(strict_types=1);

namespace App\Mobile;

/**
 * Obtiene los enlaces oficiales de las aplicaciones de escritorio publicados
 * por NEXGestion, sin aceptar destinos ajenos al canal oficial.
 */
final class AppReleaseManifest
{
    public const MANIFEST_URL = 'https://www.nexgestion.es/apps/nexgestion-version.json';

    /** @var array<string,array{version:string,download_url?:string,store_url?:string}|null> */
    private static array $desktopReleases = [];

    private static bool $manifestLoaded = false;
    private static ?string $manifestRaw = null;

    /**
     * @return array{version:string,download_url:string}|null
     */
    public static function currentWindowsRelease(): ?array
    {
        return self::currentDesktopRelease('windows');
    }

    /**
     * @return array{version:string,download_url:string}|null
     */
    public static function currentMacosRelease(): ?array
    {
        return self::currentDesktopRelease('macos');
    }

    /**
     * @return array{version:string,store_url:string}|null
     */
    public static function currentAndroidRelease(): ?array
    {
        if (array_key_exists('android', self::$desktopReleases)) {
            return self::$desktopReleases['android'];
        }

        self::loadManifest();
        return self::$desktopReleases['android'] = is_string(self::$manifestRaw)
            ? self::androidReleaseFromJson(self::$manifestRaw)
            : null;
    }

    /**
     * @return array{version:string,download_url:string}|null
     */
    private static function currentDesktopRelease(string $platform): ?array
    {
        if (array_key_exists($platform, self::$desktopReleases)) {
            return self::$desktopReleases[$platform];
        }

        self::loadManifest();

        return self::$desktopReleases[$platform] = is_string(self::$manifestRaw)
            ? self::desktopReleaseFromJson(self::$manifestRaw, $platform)
            : null;
    }

    private static function loadManifest(): void
    {
        if (self::$manifestLoaded) {
            return;
        }

        self::$manifestLoaded = true;
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 2,
                'ignore_errors' => true,
                'header' => "Accept: application/json\r\nCache-Control: no-cache\r\n",
            ],
        ]);
        $separator = str_contains(self::MANIFEST_URL, '?') ? '&' : '?';
        $raw = @file_get_contents(self::MANIFEST_URL . $separator . 'ts=' . rawurlencode((string) time()), false, $context);
        self::$manifestRaw = is_string($raw) ? $raw : null;
    }

    /**
     * @return array{version:string,download_url:string}|null
     */
    public static function windowsReleaseFromJson(string $raw): ?array
    {
        return self::desktopReleaseFromJson($raw, 'windows');
    }

    /**
     * @return array{version:string,download_url:string}|null
     */
    public static function macosReleaseFromJson(string $raw): ?array
    {
        return self::desktopReleaseFromJson($raw, 'macos');
    }

    /**
     * @return array{version:string,store_url:string}|null
     */
    public static function androidReleaseFromJson(string $raw): ?array
    {
        try {
            $manifest = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (!is_array($manifest) || !is_array($manifest['android'] ?? null)) {
            return null;
        }

        $version = trim((string) ($manifest['android']['version'] ?? ''));
        $storeUrl = trim((string) ($manifest['android']['store_url'] ?? ''));
        $parts = parse_url($storeUrl);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        $path = is_array($parts) ? (string) ($parts['path'] ?? '') : '';

        if ($version === '' || $scheme !== 'https' || $host !== 'play.google.com' || $path !== '/store/apps/details') {
            return null;
        }

        return [
            'version' => $version,
            'store_url' => $storeUrl,
        ];
    }

    /**
     * @return array{version:string,download_url:string}|null
     */
    private static function desktopReleaseFromJson(string $raw, string $platform): ?array
    {
        try {
            $manifest = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (!is_array($manifest) || !is_array($manifest[$platform] ?? null)) {
            return null;
        }

        $version = trim((string) ($manifest[$platform]['version'] ?? ''));
        $downloadUrl = trim((string) ($manifest[$platform]['download_url'] ?? ''));
        $parts = parse_url($downloadUrl);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        $path = is_array($parts) ? (string) ($parts['path'] ?? '') : '';

        if ($version === '' || $scheme !== 'https' || $host !== 'www.nexgestion.es' || !str_starts_with($path, '/apps/')) {
            return null;
        }

        return [
            'version' => $version,
            'download_url' => $downloadUrl,
        ];
    }
}
