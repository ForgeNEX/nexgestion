<?php
/**
 * Genera claves VAPID (pública/privada) para Web Push.
 *
 * Uso:
 *   php bin/webpush_generate_vapid.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo CLI.');
}

if (!function_exists('openssl_pkey_new')) {
    fwrite(STDERR, "OpenSSL no disponible en CLI.\n");
    exit(1);
}

$res = openssl_pkey_new([
    'private_key_type' => OPENSSL_KEYTYPE_EC,
    'curve_name' => 'prime256v1',
]);
if ($res === false) {
    fwrite(STDERR, "No se pudo generar clave EC prime256v1.\n");
    exit(1);
}

openssl_pkey_export($res, $privatePem);
$details = openssl_pkey_get_details($res);
if (!is_array($details) || !isset($details['ec']['x'], $details['ec']['y'], $details['ec']['d'])) {
    fwrite(STDERR, "No se pudieron extraer componentes EC.\n");
    exit(1);
}

$x = $details['ec']['x'];
$y = $details['ec']['y'];
$d = $details['ec']['d'];

$publicKeyBin = "\x04" . $x . $y;
$privateKeyBin = $d;

$b64url = static function (string $bin): string {
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
};

$publicKey = $b64url($publicKeyBin);
$privateKey = $b64url($privateKeyBin);

echo "WEBPUSH_VAPID_PUBLIC_KEY={$publicKey}\n";
echo "WEBPUSH_VAPID_PRIVATE_KEY={$privateKey}\n";
echo "WEBPUSH_VAPID_SUBJECT=mailto:admin@tu-dominio.com\n";

