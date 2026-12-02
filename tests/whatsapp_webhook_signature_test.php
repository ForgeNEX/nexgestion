<?php
declare(strict_types=1);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE wa_ajustes (clave TEXT PRIMARY KEY, valor TEXT)');

require_once dirname(__DIR__) . '/modules/whatsapp_cloud/includes/helpers.php';
require_once dirname(__DIR__) . '/modules/whatsapp_cloud/includes/whatsapp_api.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$payload = '{"entry":[]}';
$source = (string) file_get_contents(dirname(__DIR__) . '/modules/whatsapp_cloud/includes/whatsapp_api.php');
$assert(str_contains($source, "if (\$secret === '') return false;"), 'Sin App Secret el webhook debe fallar cerrado.');

$pdo->prepare('INSERT INTO wa_ajustes (clave, valor) VALUES (?, ?)')->execute(['conexion_app_secret', 'test-app-secret']);
$valid = 'sha256=' . hash_hmac('sha256', $payload, 'test-app-secret');
$assert(wa_api_verify_signature($pdo, $payload, $valid), 'La firma HMAC válida debe aceptarse.');
$assert(!wa_api_verify_signature($pdo, $payload, 'sha256=' . str_repeat('0', 64)), 'Una firma distinta debe rechazarse.');

echo "whatsapp_webhook_signature_test: OK\n";
