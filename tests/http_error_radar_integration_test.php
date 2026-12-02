<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$router = __DIR__ . '/fixtures/http_error_radar_router.php';
$radar = $root . '/tests/smoke/http_error_radar.php';

$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($socket === false) {
    fwrite(STDERR, "No se pudo reservar un puerto de prueba: {$error}\n");
    exit(1);
}
$address = (string) stream_socket_get_name($socket, false);
fclose($socket);
$port = (int) substr(strrchr($address, ':'), 1);
if ($port <= 0) {
    fwrite(STDERR, "No se pudo obtener un puerto de prueba.\n");
    exit(1);
}

$process = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, $router],
    [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a']],
    $pipes,
    $root
);
if (!is_resource($process)) {
    fwrite(STDERR, "No se pudo iniciar el servidor de fixture.\n");
    exit(1);
}

$ready = false;
for ($attempt = 0; $attempt < 30; $attempt++) {
    $probe = @fsockopen('127.0.0.1', $port, $probeErrno, $probeError, 0.2);
    if (is_resource($probe)) {
        fclose($probe);
        $ready = true;
        break;
    }
    usleep(100000);
}

$run = static function (array $arguments) use ($radar): array {
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($radar);
    foreach ($arguments as $argument) {
        $command .= ' ' . escapeshellarg($argument);
    }
    $output = [];
    $code = 0;
    exec($command . ' 2>&1', $output, $code);
    return [$code, implode("\n", $output)];
};

try {
    if (!$ready) {
        throw new RuntimeException('El servidor de fixture no quedó disponible.');
    }
    $baseUrl = 'http://127.0.0.1:' . $port;
    [$validCode, $validOutput] = $run([
        '--base-url=' . $baseUrl,
        '--no-defaults',
        '--page=/page',
        '--page=/redirect',
        '--json-path=/api/ping',
        '--error-json-path=/api/unauthorized',
        '--error-page=/error',
    ]);
    if ($validCode !== 0) {
        throw new RuntimeException('El perfil válido falló: ' . $validOutput);
    }
    [$brokenCode, $brokenOutput] = $run([
        '--base-url=' . $baseUrl,
        '--no-defaults',
        '--skip-assets',
        '--page=/broken',
    ]);
    if ($brokenCode !== 1 || !str_contains($brokenOutput, 'página pública no termina en 2xx (404)')) {
        throw new RuntimeException('No detectó la redirección local rota: ' . $brokenOutput);
    }
} finally {
    foreach ($pipes as $pipe) {
        if (is_resource($pipe)) {
            fclose($pipe);
        }
    }
    proc_terminate($process);
    proc_close($process);
}

echo "http_error_radar_integration_test: OK\n";
