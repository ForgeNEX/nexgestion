<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$scriptPath = tempnam(sys_get_temp_dir(), 'nex-cli-error-');
if ($scriptPath === false) {
    throw new RuntimeException('No se pudo crear el script temporal de la prueba CLI.');
}

$source = '<?php require ' . var_export($root . '/error_handler.php', true)
    . '; throw new RuntimeException("CLI_INTERNAL_SENTINEL");' . PHP_EOL;
if (file_put_contents($scriptPath, $source) === false) {
    @unlink($scriptPath);
    throw new RuntimeException('No se pudo escribir el script temporal de la prueba CLI.');
}

$process = proc_open(
    [PHP_BINARY, $scriptPath],
    [
        0 => ['file', '/dev/null', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ],
    $pipes,
    $root
);
if (!is_resource($process)) {
    @unlink($scriptPath);
    throw new RuntimeException('No se pudo iniciar el proceso PHP de prueba.');
}

$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);
@unlink($scriptPath);

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert($exitCode !== 0, 'Una excepción CLI termina con código distinto de cero.');
$assert(!str_contains((string) $stdout, '<!doctype html>'), 'Una excepción CLI no renderiza la pantalla HTML web.');
$assert(
    preg_match('/ID de solicitud: [a-f0-9]{16}/', (string) $stderr) === 1,
    'La salida CLI conserva un request_id correlacionable.'
);

echo 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
