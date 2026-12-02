<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Modulos/Developer/ModulePackageSignatureService.php';

use App\Modulos\Developer\ModulePackageSignatureService;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

if (!class_exists(ZipArchive::class) || !function_exists('sodium_crypto_sign_keypair')) {
    echo "[SKIP] ZipArchive o sodium no disponible.\n";
    exit(0);
}

$keypair = sodium_crypto_sign_keypair();
$secret = sodium_crypto_sign_secretkey($keypair);
$public = sodium_crypto_sign_publickey($keypair);
$service = new ModulePackageSignatureService('test-key-1', '2026.09', ['test-key-1' => $public], $secret);
$manifest = "{\"slug\":\"package_demo\",\"version\":\"1.0.0\"}";
$view = "<?php\ndeclare(strict_types=1);\n";
$package = ModulePackageSignatureService::package('package_demo', '1.0.0', [
    ['path' => 'views/inicio.php', 'sha256' => hash('sha256', $view), 'bytes' => strlen($view)],
    ['path' => 'manifest.json', 'sha256' => hash('sha256', $manifest), 'bytes' => strlen($manifest)],
]);
$attestation = $service->attest($package);
$assert(($attestation['package_sha256'] ?? '') === $package['package_sha256'] && ($attestation['key_id'] ?? '') === 'test-key-1' && preg_match('/^\d{4}-\d{2}-\d{2}T/', (string) ($attestation['signed_at'] ?? '')) === 1, 'La atestación firma el índice canónico con la política actual y fecha trazable.');

$path = sys_get_temp_dir() . '/nex_package_signature_' . bin2hex(random_bytes(6)) . '.zip';
$zip = new ZipArchive();
$assert($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 'Se crea un ZIP temporal para verificar firma.');
if (is_file($path)) {
    $zip->addFromString('package_demo/manifest.json', $manifest);
    $zip->addFromString('package_demo/views/inicio.php', $view);
    $zip->addFromString('package_demo/' . ModulePackageSignatureService::ATTESTATION_FILE, json_encode($attestation, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    $zip->close();
    $zip = new ZipArchive();
    $zip->open($path);
    $assert(($service->verifyZip($zip)['ok'] ?? false) === true, 'Un ZIP atestado se verifica antes de extraer.');
    $zip->close();

    $rotated = new ModulePackageSignatureService('test-key-2', '2026.10', ['test-key-1' => $public, 'test-key-2' => $public], $secret);
    $zip = new ZipArchive();
    $zip->open($path);
    $assert(($rotated->verifyZip($zip)['ok'] ?? true) === false, 'Rotar key_id o política invalida intencionalmente los paquetes anteriores.');
    $zip->close();

    $zip = new ZipArchive();
    $zip->open($path);
    $zip->addFromString('package_demo/views/inicio.php', "<?php echo 'alterado';\n");
    $zip->close();
    $zip = new ZipArchive();
    $zip->open($path);
    $assert(($service->verifyZip($zip)['ok'] ?? true) === false, 'Modificar un archivo invalida la atestación del ZIP.');
    $zip->close();
    @unlink($path);
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "module_package_signature_service_test: OK\n";
