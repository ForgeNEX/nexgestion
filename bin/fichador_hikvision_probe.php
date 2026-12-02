<?php
/**
 * Read-only ISAPI probe for the first Fichador terminal integration.
 *
 * Usage:
 *   FICHADOR_HIKVISION_URL=http://192.0.2.10 \
 *   FICHADOR_HIKVISION_USER=admin \
 *   FICHADOR_HIKVISION_PASSWORD=... \
 *   php bin/fichador_hikvision_probe.php
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$baseUrl = rtrim(trim((string) getenv('FICHADOR_HIKVISION_URL')), '/');
$username = (string) getenv('FICHADOR_HIKVISION_USER');
$password = (string) getenv('FICHADOR_HIKVISION_PASSWORD');
$parts = parse_url($baseUrl);

if (!extension_loaded('curl') || !extension_loaded('simplexml')) {
    fwrite(STDERR, "Se requieren las extensiones curl y SimpleXML.\n");
    exit(1);
}
if (!is_array($parts)
    || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
    || empty($parts['host'])
    || isset($parts['user'])
    || isset($parts['pass'])
    || isset($parts['query'])
    || isset($parts['fragment'])
    || !in_array($parts['path'] ?? '', ['', '/'], true)
    || $username === ''
    || $password === ''
) {
    fwrite(STDERR, "Define FICHADOR_HIKVISION_URL (origen HTTP/HTTPS), USER y PASSWORD en el entorno.\n");
    exit(1);
}

function probeGet(string $url, string $username, string $password): array
{
    $curl = curl_init($url);
    if ($curl === false) {
        return ['status' => 0, 'body' => '', 'error' => 'No se pudo iniciar cURL.'];
    }
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPAUTH => CURLAUTH_DIGEST,
        CURLOPT_USERPWD => $username . ':' . $password,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ['Accept: application/xml, application/json'],
    ]);
    $body = curl_exec($curl);
    $result = [
        'status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
        'body' => is_string($body) ? $body : '',
        'error' => $body === false ? (string) curl_error($curl) : '',
    ];
    curl_close($curl);
    return $result;
}

$device = probeGet($baseUrl . '/ISAPI/System/deviceInfo', $username, $password);
if ($device['status'] !== 200) {
    fwrite(STDERR, "deviceInfo: HTTP {$device['status']}" . ($device['error'] !== '' ? " ({$device['error']})" : '') . "\n");
    exit(1);
}

$xml = @simplexml_load_string($device['body'], 'SimpleXMLElement', LIBXML_NONET);
if ($xml === false) {
    fwrite(STDERR, "deviceInfo respondió, pero el XML no se pudo interpretar.\n");
    exit(1);
}
foreach (['model', 'firmwareVersion', 'firmwareReleasedDate'] as $field) {
    $matches = $xml->xpath('//*[local-name()="' . $field . '"]');
    $value = $matches && isset($matches[0]) ? trim((string) $matches[0]) : '';
    echo $field . ': ' . ($value !== '' ? $value : '(no informado)') . PHP_EOL;
}

$capability = probeGet(
    $baseUrl . '/ISAPI/AccessControl/AcsEventTotalNum/capabilities?format=json',
    $username,
    $password
);
echo 'AcsEventTotalNum capabilities: HTTP ' . $capability['status'] . PHP_EOL;
if ($capability['error'] !== '') {
    fwrite(STDERR, "Consulta de capacidades: {$capability['error']}\n");
}
