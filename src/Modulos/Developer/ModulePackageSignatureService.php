<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

use RuntimeException;
use ZipArchive;

/** Global, versioned attestation for externally produced module ZIP packages. */
final class ModulePackageSignatureService
{
    public const FORMAT = 'nexgestion-module-package/v1';
    public const ATTESTATION_FILE = '.nexgestion-package.json';

    /** @param array<string, string> $publicKeys */
    public function __construct(
        private string $keyId,
        private string $policyVersion,
        private array $publicKeys,
        private ?string $secretKey = null,
    ) {
    }

    public static function fromEnvironment(): self
    {
        $keyId = trim((string) app_env('MODULE_PACKAGE_SIGNING_KEY_ID', ''));
        $policy = trim((string) app_env('MODULE_PACKAGE_POLICY_VERSION', ''));
        $secret = self::decodeKey((string) app_env('MODULE_PACKAGE_SIGNING_SECRET_KEY', ''));
        $rawKeyring = trim((string) app_env('MODULE_PACKAGE_SIGNING_PUBLIC_KEYS', ''));
        $decoded = $rawKeyring === '' ? [] : json_decode($rawKeyring, true);
        $publicKeys = [];
        if (is_array($decoded)) {
            foreach ($decoded as $id => $key) {
                if (is_string($id) && is_string($key)) {
                    $decodedKey = self::decodeKey($key);
                    if ($decodedKey !== null) {
                        $publicKeys[$id] = $decodedKey;
                    }
                }
            }
        }
        return new self($keyId, $policy, $publicKeys, $secret);
    }

    /** @return array{format:string,key_id:string,policy_version:string,attestation_file:string,signature_algorithm:string,signed_at_required:bool} */
    public function policy(): array
    {
        return [
            'format' => self::FORMAT,
            'key_id' => $this->keyId,
            'policy_version' => $this->policyVersion,
            'attestation_file' => self::ATTESTATION_FILE,
            'signature_algorithm' => 'ed25519',
            'signed_at_required' => true,
        ];
    }

    /**
     * @param array<int, array{path:mixed,sha256:mixed,bytes:mixed}> $files
     * @return array{format:string,slug:string,version:string,files:array<int, array{path:string,sha256:string,bytes:int}>,package_sha256:string}
     */
    public static function package(string $slug, string $version, array $files): array
    {
        if (preg_match('/^[a-z0-9_]+$/', $slug) !== 1 || $version === '') {
            throw new RuntimeException('El paquete debe declarar slug y versión válidos.');
        }
        $normalized = [];
        foreach ($files as $file) {
            $path = str_replace('\\', '/', trim((string) ($file['path'] ?? '')));
            $hash = strtolower(trim((string) ($file['sha256'] ?? '')));
            $bytes = $file['bytes'] ?? null;
            if ($path === '' || str_starts_with($path, '/') || str_contains($path, "\0") || preg_match('#(^|/)\.\.(/|$)#', $path) === 1 || $path === self::ATTESTATION_FILE || preg_match('/^[a-f0-9]{64}$/', $hash) !== 1 || !is_int($bytes) && !ctype_digit((string) $bytes) || (int) $bytes < 0) {
                throw new RuntimeException('El índice del paquete contiene una entrada inválida.');
            }
            if (isset($normalized[$path])) {
                throw new RuntimeException('El índice del paquete contiene rutas duplicadas.');
            }
            $normalized[$path] = ['path' => $path, 'sha256' => $hash, 'bytes' => (int) $bytes];
        }
        if (!isset($normalized['manifest.json'])) {
            throw new RuntimeException('El índice del paquete debe incluir manifest.json.');
        }
        ksort($normalized, SORT_STRING);
        $payload = ['format' => self::FORMAT, 'slug' => $slug, 'version' => $version, 'files' => array_values($normalized)];
        return $payload + ['package_sha256' => hash('sha256', self::canonicalJson($payload))];
    }

    /** @param array<string, mixed> $package @return array<string, string> */
    public function attest(array $package): array
    {
        if (!function_exists('sodium_crypto_sign_detached') || $this->keyId === '' || $this->policyVersion === '' || $this->secretKey === null || strlen($this->secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException('La atestación global de paquetes no está configurada en este CRM.');
        }
        $normalized = self::package((string) ($package['slug'] ?? ''), (string) ($package['version'] ?? ''), is_array($package['files'] ?? null) ? $package['files'] : []);
        if (!hash_equals($normalized['package_sha256'], strtolower((string) ($package['package_sha256'] ?? '')))) {
            throw new RuntimeException('package_sha256 no coincide con el índice canónico del paquete.');
        }
        $unsigned = ['format' => self::FORMAT, 'package_sha256' => $normalized['package_sha256'], 'key_id' => $this->keyId, 'policy_version' => $this->policyVersion, 'signed_at' => gmdate('c')];
        return $unsigned + ['signature' => base64_encode(sodium_crypto_sign_detached(self::canonicalJson($unsigned), $this->secretKey))];
    }

    /** @return array{ok:bool,error?:string} */
    public function verifyZip(ZipArchive $zip): array
    {
        $root = null;
        $files = [];
        $attestation = null;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);
            $name = is_array($stat) ? (string) ($stat['name'] ?? '') : '';
            if ($name === '' || str_ends_with($name, '/')) continue;
            $parts = explode('/', str_replace('\\', '/', $name));
            if (count($parts) < 2 || $parts[0] === '') return ['ok' => false, 'error' => 'El ZIP firmado debe contener una única carpeta raíz de módulo.'];
            $candidateRoot = array_shift($parts);
            if ($root === null) $root = $candidateRoot;
            if ($root !== $candidateRoot) return ['ok' => false, 'error' => 'El ZIP firmado contiene más de una raíz de módulo.'];
            $relative = implode('/', $parts);
            $content = $zip->getFromIndex($index);
            if (!is_string($content)) return ['ok' => false, 'error' => 'No se pudo leer una entrada del ZIP firmado.'];
            if ($relative === self::ATTESTATION_FILE) {
                $decoded = json_decode($content, true);
                if (!is_array($decoded) || $attestation !== null) return ['ok' => false, 'error' => 'La atestación del paquete no es válida.'];
                $attestation = $decoded;
                continue;
            }
            $files[] = ['path' => $relative, 'sha256' => hash('sha256', $content), 'bytes' => strlen($content)];
            if ($relative === 'manifest.json') $manifest = json_decode($content, true);
        }
        if (!isset($manifest) || !is_array($manifest) || $attestation === null) return ['ok' => false, 'error' => 'El ZIP debe incluir manifest.json y una atestación de paquete.'];
        if ($root !== (string) ($manifest['slug'] ?? '')) return ['ok' => false, 'error' => 'La raíz del ZIP firmado no coincide con el slug del manifest.'];
        try {
            $package = self::package((string) ($manifest['slug'] ?? ''), (string) ($manifest['version'] ?? ''), $files);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        $keyId = (string) ($attestation['key_id'] ?? '');
        $signature = base64_decode((string) ($attestation['signature'] ?? ''), true);
        $unsigned = ['format' => (string) ($attestation['format'] ?? ''), 'package_sha256' => (string) ($attestation['package_sha256'] ?? ''), 'key_id' => $keyId, 'policy_version' => (string) ($attestation['policy_version'] ?? ''), 'signed_at' => (string) ($attestation['signed_at'] ?? '')];
        if (($unsigned['format'] ?? '') !== self::FORMAT || !hash_equals($package['package_sha256'], $unsigned['package_sha256']) || $keyId !== $this->keyId || ($unsigned['policy_version'] ?? '') !== $this->policyVersion || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $unsigned['signed_at']) !== 1 || !isset($this->publicKeys[$keyId]) || !is_string($signature) || !function_exists('sodium_crypto_sign_verify_detached') || !sodium_crypto_sign_verify_detached($signature, self::canonicalJson($unsigned), $this->publicKeys[$keyId])) {
            return ['ok' => false, 'error' => 'La firma global del paquete no es válida o ha sido rotada.'];
        }
        return ['ok' => true];
    }

    private static function canonicalJson(array $payload): string
    {
        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private static function decodeKey(string $encoded): ?string
    {
        $encoded = trim($encoded);
        if ($encoded === '') return null;
        $decoded = base64_decode($encoded, true);
        return is_string($decoded) ? $decoded : null;
    }
}
