<?php
declare(strict_types=1);

/**
 * Runtime integration coverage for the common error experience.
 *
 * Usage: php tests/error_experience_runtime_integration_test.php
 *
 * The test serves the production endpoints through a temporary PHP server,
 * with a disposable SQLite database and local-only SMTP target. It never
 * starts a tenant database or contacts a mail server.
 */

$root = dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "error_experience_runtime_integration_test requires pdo_sqlite.\n");
    exit(1);
}

/** @return array{port:int,socket:resource} */
$reservePort = static function (): array {
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (!is_resource($socket)) {
        throw new RuntimeException('No se pudo reservar un puerto local: ' . $error);
    }
    $address = (string) stream_socket_get_name($socket, false);
    $port = (int) substr((string) strrchr($address, ':'), 1);
    if ($port <= 0) {
        fclose($socket);
        throw new RuntimeException('No se pudo determinar el puerto local reservado.');
    }
    return ['port' => $port, 'socket' => $socket];
};

/** @return array{status:int,headers:array<string,string>,body:string} */
$request = static function (string $url, string $method, array $headers = [], string $content = ''): array {
    $headers[] = 'Connection: close';
    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $content,
            'ignore_errors' => true,
            'timeout' => 5,
            'protocol_version' => 1.1,
        ],
    ]);
    $body = @file_get_contents($url, false, $context);
    $responseHeaders = $http_response_header ?? [];
    $status = 0;
    $parsed = [];
    foreach ($responseHeaders as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $match) === 1) {
            $status = (int) $match[1];
            continue;
        }
        $separator = strpos($line, ':');
        if ($separator === false) {
            continue;
        }
        $name = strtolower(trim(substr($line, 0, $separator)));
        if ($name !== '') {
            $parsed[$name] = trim(substr($line, $separator + 1));
        }
    }

    return [
        'status' => $status,
        'headers' => $parsed,
        'body' => is_string($body) ? $body : '',
    ];
};

$tempRoot = sys_get_temp_dir() . '/nexgestion-error-runtime-' . bin2hex(random_bytes(8));
$process = null;
$serverPortReservation = null;

$removeTree = static function (string $path) use (&$removeTree): void {
    if (!is_dir($path)) {
        return;
    }
    $items = scandir($path);
    if (!is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $child = $path . DIRECTORY_SEPARATOR . $item;
        if (is_dir($child) && !is_link($child)) {
            $removeTree($child);
        } else {
            @unlink($child);
        }
    }
    @rmdir($path);
};

try {
    foreach ([$tempRoot, $tempRoot . '/cache', $tempRoot . '/logs', $tempRoot . '/sessions', $tempRoot . '/www'] as $directory) {
        if (!mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('No se pudo crear el directorio temporal de integración.');
        }
    }

    $dbPath = $tempRoot . '/runtime.sqlite';
    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT)');
    $pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
    $pdo->exec(
        'CREATE TABLE users ('
        . 'id INTEGER PRIMARY KEY, group_id INTEGER NOT NULL, name TEXT NOT NULL, email TEXT NOT NULL, status TEXT NOT NULL, '
        . 'avatar_style TEXT, avatar_seed TEXT, twofa_enabled INTEGER NOT NULL DEFAULT 0, twofa_secret TEXT, twofa_confirmed_at TEXT'
        . ')'
    );
    $pdo->exec("INSERT INTO groups (id, name) VALUES (1, 'Runtime')");
    $pdo->exec("INSERT INTO users (id, group_id, name, email, status) VALUES (1, 1, 'Runtime User', 'runtime@example.invalid', 'active')");

    $smtpReservation = $reservePort();
    $smtpPort = $smtpReservation['port'];
    fclose($smtpReservation['socket']);
    $setting = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (:key, :value)');
    foreach ([
        'security_advanced_enabled' => '1',
        'security_idle_timeout_enabled' => '1',
        'security_idle_timeout_minutes' => '1',
        'security_idle_warning_seconds' => '15',
        'smtp_mode' => 'custom',
        'smtp_enabled' => '1',
        'smtp_host' => '127.0.0.1',
        'smtp_port' => (string) $smtpPort,
        'smtp_encryption' => 'none',
        'smtp_from_name' => 'Runtime Integration Test',
        'smtp_from_email' => 'sender@example.invalid',
    ] as $key => $value) {
        $setting->execute([':key' => $key, ':value' => $value]);
    }
    unset($pdo);

    $router = $tempRoot . '/runtime-router.php';
    $routerSource = <<<'PHP'
<?php
declare(strict_types=1);

$root = __NEXGESTION_ROOT__;
$path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');

if ($path === '/__runtime/unhandled') {
    $_SERVER['SCRIPT_NAME'] = '/error.php';
    $_SERVER['SCRIPT_FILENAME'] = $root . '/error.php';
    require_once $root . '/error_handler.php';
    throw new RuntimeException('RUNTIME_SECRET_INTERNAL_MESSAGE');
}

$endpoints = [
    '/actions/security/session.php' => $root . '/actions/security/session.php',
    '/actions/errors/report.php' => $root . '/actions/errors/report.php',
];
if (isset($endpoints[$path])) {
    $_SERVER['SCRIPT_NAME'] = $path;
    $_SERVER['SCRIPT_FILENAME'] = $endpoints[$path];
    require $endpoints[$path];
    exit;
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo 'not found';
PHP;
    $routerSource = str_replace('__NEXGESTION_ROOT__', var_export($root, true), $routerSource);
    if (file_put_contents($router, $routerSource) === false) {
        throw new RuntimeException('No se pudo escribir el router temporal.');
    }

    $serverPortReservation = $reservePort();
    $serverPort = $serverPortReservation['port'];
    fclose($serverPortReservation['socket']);
    $serverPortReservation = null;

    $environment = getenv();
    if (!is_array($environment)) {
        $environment = [];
    }
    $environment = array_replace($environment, [
        'APP_ENV' => 'testing',
        'APP_CRYPTO_KEY' => 'runtime-integration-key-0123456789abcdef',
        'CRM_INSTALLED' => 'true',
        'WEB_SCHEMA_BOOTSTRAP' => 'false',
        'MIGRATIONS_AUTO_RUN' => 'off',
        'DB_DRIVER' => 'sqlite',
        'DB_PATH' => $dbPath,
        'CACHE_DRIVER' => 'file',
        'CACHE_PATH' => $tempRoot . '/cache',
        'LOG_PATH' => $tempRoot . '/logs',
        'SESSION_DRIVER' => 'files',
        'SESSION_FILES_PATH' => $tempRoot . '/sessions',
        'SESSION_COOKIE_NAME' => 'NEXRUNTIMESESSID',
        'APP_TRUSTED_ORIGINS' => 'http://127.0.0.1:' . $serverPort,
        'CRM_SMTP_CONNECT_TIMEOUT_SECONDS' => '1',
        'CRM_SMTP_COMMAND_TIMEOUT_SECONDS' => '1',
    ]);
    $process = proc_open(
        [PHP_BINARY, '-d', 'display_errors=0', '-S', '127.0.0.1:' . $serverPort, '-t', $tempRoot . '/www', $router],
        [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', $tempRoot . '/server.out', 'a'],
            2 => ['file', $tempRoot . '/server.err', 'a'],
        ],
        $pipes,
        $tempRoot,
        $environment
    );
    if (!is_resource($process)) {
        throw new RuntimeException('No se pudo iniciar el servidor PHP temporal.');
    }

    $baseUrl = 'http://127.0.0.1:' . $serverPort;
    $ready = false;
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $probe = @fsockopen('127.0.0.1', $serverPort, $probeErrno, $probeError, 0.2);
        if (is_resource($probe)) {
            fclose($probe);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    if (!$ready) {
        throw new RuntimeException('El servidor PHP temporal no quedó disponible.');
    }

    $sessionCorrelationId = 'runtime-session-correlation';
    $sessionJson = $request($baseUrl . '/actions/security/session.php', 'GET', [
        'Accept: application/json',
        'X-Correlation-Id: ' . $sessionCorrelationId,
    ]);
    $sessionJsonPayload = json_decode($sessionJson['body'], true);
    $sessionJsonRequestId = $sessionJson['headers']['x-request-id'] ?? '';
    $assert(
        $sessionJson['status'] === 401
            && str_starts_with(strtolower($sessionJson['headers']['content-type'] ?? ''), 'application/json')
            && is_array($sessionJsonPayload)
            && ($sessionJsonPayload['ok'] ?? true) === false
            && ($sessionJsonPayload['authenticated'] ?? true) === false
            && ($sessionJsonPayload['code'] ?? '') === 'unauthenticated'
            && ($sessionJsonPayload['redirect_url'] ?? '') === '/login.php'
            && preg_match('/^[a-f0-9]{16}$/', $sessionJsonRequestId) === 1
            && ($sessionJsonPayload['request_id'] ?? '') === $sessionJsonRequestId
            && ($sessionJsonPayload['correlation_id'] ?? '') === $sessionCorrelationId
            && ($sessionJson['headers']['x-correlation-id'] ?? '') === $sessionCorrelationId,
        'GET session sin cookie conserva JSON 401, redirect_url e IDs de trazabilidad.'
    );
    $assert(
        !str_contains($sessionJson['body'], 'Exception') && !str_contains($sessionJson['body'], $tempRoot),
        'La respuesta JSON de sesión no revela detalles internos.'
    );

    $staleSessionId = 'runtime-stale-session';
    $staleActivityAt = time() - 120;
    $staleSessionData = 'user_id|i:1;security_last_deliberate_activity_at|i:' . $staleActivityAt . ';';
    if (file_put_contents($tempRoot . '/sessions/sess_' . $staleSessionId, $staleSessionData) === false) {
        throw new RuntimeException('No se pudo preparar la sesión caducada aislada.');
    }
    $staleSession = $request($baseUrl . '/actions/security/session.php', 'GET', [
        'Accept: application/json',
        'Cookie: NEXRUNTIMESESSID=' . $staleSessionId,
    ]);
    $staleSessionPayload = json_decode($staleSession['body'], true);
    $staleRequestId = $staleSession['headers']['x-request-id'] ?? '';
    $assert(
        $staleSession['status'] === 401
            && is_array($staleSessionPayload)
            && ($staleSessionPayload['code'] ?? '') === 'idle_timeout_expired'
            && ($staleSessionPayload['redirect_url'] ?? '') === '/login.php'
            && preg_match('/^[a-f0-9]{16}$/', $staleRequestId) === 1
            && ($staleSessionPayload['request_id'] ?? '') === $staleRequestId,
        'Una sesión SQLite real caducada devuelve 401 idle_timeout_expired con redirect e ID.'
    );

    $sessionHtmx = $request($baseUrl . '/actions/security/session.php', 'GET', [
        'Accept: text/html',
        'HX-Request: true',
    ]);
    $sessionRequestId = $sessionHtmx['headers']['x-request-id'] ?? '';
    $assert(
        $sessionHtmx['status'] === 401
            && preg_match('/^[a-f0-9]{16}$/', $sessionRequestId) === 1
            && str_contains($sessionHtmx['body'], 'data-crm-error-root="1"')
            && str_contains($sessionHtmx['body'], $sessionRequestId)
            && !str_contains($sessionHtmx['body'], '"authenticated"'),
        'GET session con HX-Request devuelve fragmento 401 trazable, no JSON crudo.'
    );

    $unhandled = $request($baseUrl . '/__runtime/unhandled', 'GET', [
        'Accept: text/html',
        'HX-Request: true',
    ]);
    $unhandledRequestId = $unhandled['headers']['x-request-id'] ?? '';
    $assert(
        $unhandled['status'] === 500
            && preg_match('/^[a-f0-9]{16}$/', $unhandledRequestId) === 1
            && str_contains($unhandled['body'], 'data-crm-error-root="1"')
            && str_contains($unhandled['body'], $unhandledRequestId),
        'Una excepción real con HX-Request pasa por error_handler y devuelve fragmento 500 con request_id.'
    );
    $assert(
        !str_contains($unhandled['body'], 'RUNTIME_SECRET_INTERNAL_MESSAGE')
            && !str_contains($unhandled['body'], 'RuntimeException')
            && !str_contains($unhandled['body'], '#0 '),
        'El fragmento 500 no expone el mensaje interno ni la traza de la excepción.'
    );

    $reportedRequestId = 'd4c3b2a1e5f60718';
    $reportedAt = time();
    $reportToken = $reportedAt . '.' . hash_hmac(
        'sha256',
        $reportedAt . '|' . $reportedRequestId,
        (string) $environment['APP_CRYPTO_KEY']
    );
    $reportPayload = json_encode([
        'request_id' => $reportedRequestId,
        'status' => 500,
        'method' => 'GET',
        'path' => '/__runtime/unhandled?not-visible=1',
        'occurred_at' => gmdate('c'),
        'note' => 'Reporte aislado de integración.',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($reportPayload)) {
        throw new RuntimeException('No se pudo preparar el payload del reporte.');
    }
    $report = $request($baseUrl . '/actions/errors/report.php', 'POST', [
        'Accept: application/json',
        'Content-Type: application/json',
        'Origin: ' . $baseUrl,
        'X-Error-Report-Token: ' . $reportToken,
    ], $reportPayload);
    $reportBody = json_decode($report['body'], true);
    $reportResponseId = $report['headers']['x-request-id'] ?? '';
    $assert(
        $report['status'] === 503
            && is_array($reportBody)
            && ($reportBody['ok'] ?? true) === false
            && ($reportBody['error_code'] ?? '') === 'report_delivery_failed'
            && preg_match('/^[a-f0-9]{16}$/', $reportResponseId) === 1,
        'El reporte firmado llega al transporte SMTP local no disponible y responde 503 seguro.'
    );
    $assert(
        !str_contains($report['body'], '127.0.0.1')
            && !str_contains(strtolower($report['body']), 'smtp')
            && !str_contains($report['body'], 'RUNTIME_SECRET_INTERNAL_MESSAGE'),
        'El fallo de entrega no expone host SMTP ni detalles internos al cliente.'
    );

    $assert(is_dir($tempRoot . '/cache') && (scandir($tempRoot . '/cache') ?: []) !== ['.', '..'], 'El rate limit usa una caché temporal aislada.');
    $assert(is_dir($tempRoot . '/logs') && (scandir($tempRoot . '/logs') ?: []) !== ['.', '..'], 'Los fallos internos se registran únicamente en el log temporal.');
    $runtimeLog = '';
    foreach (glob($tempRoot . '/logs/*') ?: [] as $logFile) {
        if (is_file($logFile)) {
            $runtimeLog .= (string) file_get_contents($logFile);
        }
    }
    $runtimeLog .= is_file($tempRoot . '/server.err')
        ? (string) file_get_contents($tempRoot . '/server.err')
        : '';
    $assert(
        $unhandledRequestId !== ''
            && str_contains($runtimeLog, $unhandledRequestId)
            && str_contains($runtimeLog, 'RUNTIME_SECRET_INTERNAL_MESSAGE'),
        'El request_id del 500 correlaciona la respuesta segura con el detalle del log interno.'
    );
    $assert(is_dir($tempRoot . '/sessions') && (scandir($tempRoot . '/sessions') ?: []) !== ['.', '..'], 'La sesión HTTP usa el directorio temporal aislado.');
} catch (Throwable $exception) {
    fwrite(STDERR, '[ERROR] ' . $exception->getMessage() . PHP_EOL);
    $failures++;
} finally {
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    if (is_resource($serverPortReservation['socket'] ?? null)) {
        fclose($serverPortReservation['socket']);
    }
    $removeTree($tempRoot);
}

echo 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
