<?php
/**
 * Radar HTTP no mutante para superficies públicas de NEXGestion.
 *
 * Solo realiza GET y HEAD. No inicia sesión, no envía formularios ni necesita
 * cURL: usa los streams HTTP nativos de PHP.
 *
 * Uso:
 *   php tests/smoke/http_error_radar.php --base-url=https://crm.example.test
 *   php tests/smoke/http_error_radar.php --base-url=https://crm.example.test --json
 *
 * Consulte tests/smoke/README.md para perfiles y opciones avanzadas.
 */

declare(strict_types=1);

const RADAR_DEFAULT_TIMEOUT = 15;
const RADAR_DEFAULT_MAX_REDIRECTS = 5;

/** @return array{base_url:string,timeout:int,max_redirects:int,json:bool,check_assets:bool,defaults:bool,pages:list<string>,json_paths:list<string>,error_json_paths:list<string>,error_pages:list<string>} */
function radar_parse_options(array $argv): array
{
    $options = [
        'base_url' => '',
        'timeout' => RADAR_DEFAULT_TIMEOUT,
        'max_redirects' => RADAR_DEFAULT_MAX_REDIRECTS,
        'json' => false,
        'check_assets' => true,
        'defaults' => true,
        'pages' => [],
        'json_paths' => [],
        'error_json_paths' => [],
        'error_pages' => [],
    ];

    foreach (array_slice($argv, 1) as $argument) {
        if ($argument === '--help' || $argument === '-h') {
            radar_print_usage();
            exit(0);
        }
        if ($argument === '--json') {
            $options['json'] = true;
            continue;
        }
        if ($argument === '--skip-assets') {
            $options['check_assets'] = false;
            continue;
        }
        if ($argument === '--no-defaults') {
            $options['defaults'] = false;
            continue;
        }

        $equals = strpos($argument, '=');
        if (!str_starts_with($argument, '--') || $equals === false) {
            throw new InvalidArgumentException('Opción no reconocida: ' . $argument);
        }

        $name = substr($argument, 2, $equals - 2);
        $value = trim(substr($argument, $equals + 1));
        if ($value === '') {
            throw new InvalidArgumentException('La opción --' . $name . ' requiere un valor.');
        }

        if ($name === 'base-url') {
            $options['base_url'] = radar_normalize_base_url($value);
            continue;
        }
        if ($name === 'timeout') {
            $options['timeout'] = radar_positive_int($value, '--timeout');
            continue;
        }
        if ($name === 'max-redirects') {
            $options['max_redirects'] = radar_positive_int($value, '--max-redirects', true);
            continue;
        }

        $listName = match ($name) {
            'page' => 'pages',
            'json-path' => 'json_paths',
            'error-json-path' => 'error_json_paths',
            'error-page' => 'error_pages',
            default => null,
        };
        if ($listName === null) {
            throw new InvalidArgumentException('Opción no reconocida: --' . $name);
        }
        $options[$listName][] = radar_normalize_path($value);
    }

    if ($options['base_url'] === '') {
        $environmentBaseUrl = trim((string) getenv('BASE_URL'));
        if ($environmentBaseUrl !== '') {
            $options['base_url'] = radar_normalize_base_url($environmentBaseUrl);
        }
    }
    if ($options['base_url'] === '') {
        throw new InvalidArgumentException('Falta --base-url=https://host o BASE_URL.');
    }

    return $options;
}

function radar_positive_int(string $value, string $option, bool $allowZero = false): int
{
    if (!ctype_digit($value)) {
        throw new InvalidArgumentException($option . ' debe ser un entero.');
    }
    $number = (int) $value;
    if ($number < 0 || (!$allowZero && $number === 0)) {
        throw new InvalidArgumentException($option . ' debe ser ' . ($allowZero ? 'mayor o igual que 0.' : 'mayor que 0.'));
    }
    return $number;
}

function radar_normalize_base_url(string $url): string
{
    $parts = parse_url($url);
    if (!is_array($parts)
        || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
        || trim((string) ($parts['host'] ?? '')) === ''
        || isset($parts['user'])
        || isset($parts['pass'])
    ) {
        throw new InvalidArgumentException('--base-url debe ser una URL http(s) absoluta y sin credenciales.');
    }

    $path = rtrim((string) ($parts['path'] ?? ''), '/');
    $authority = strtolower((string) $parts['scheme']) . '://' . strtolower((string) $parts['host']);
    if (isset($parts['port'])) {
        $authority .= ':' . (int) $parts['port'];
    }
    return $authority . $path;
}

function radar_normalize_path(string $path): string
{
    if (preg_match('#^https?://#i', $path) === 1) {
        throw new InvalidArgumentException('Las rutas del radar deben ser relativas a --base-url.');
    }
    return '/' . ltrim($path, '/');
}

function radar_print_usage(): void
{
    echo <<<'USAGE'
Radar HTTP no mutante de NEXGestion

Uso:
  php tests/smoke/http_error_radar.php --base-url=https://crm.example.test [opciones]

Solo usa GET y HEAD; no acepta credenciales ni ejecuta mutaciones.

Opciones:
  --page=/ruta                 Página pública que debe terminar en 2xx (repetible).
  --json-path=/api/v1/ping     JSON 2xx que debe llevar request/correlation IDs (repetible).
  --error-json-path=/api/v1/x  JSON 4xx controlado con IDs (repetible).
  --error-page=/error.php?code=404
                                Página HTML 4xx controlada con ID de solicitud (repetible).
  --no-defaults                No comprobar el perfil público por defecto.
  --skip-assets                No seguir assets locales de las páginas HTML.
  --timeout=15                 Timeout por petición en segundos.
  --max-redirects=5            Saltos locales máximos; 0 desactiva seguimiento.
  --json                       Emite el informe completo como JSON.
  --help                       Muestra esta ayuda.

USAGE;
}

/** @return array{scheme:string,host:string,port:int} */
function radar_origin(string $url): array
{
    $parts = parse_url($url);
    if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
        throw new InvalidArgumentException('URL inválida: ' . $url);
    }
    $scheme = strtolower((string) $parts['scheme']);
    return [
        'scheme' => $scheme,
        'host' => strtolower((string) $parts['host']),
        'port' => (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)),
    ];
}

function radar_is_same_origin(string $left, string $right): bool
{
    return radar_origin($left) === radar_origin($right);
}

function radar_resolve_url(string $base, string $reference): string
{
    $reference = trim(html_entity_decode($reference, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($reference === '' || str_starts_with($reference, '#')) {
        return $base;
    }
    if (str_starts_with($reference, '//')) {
        return (string) parse_url($base, PHP_URL_SCHEME) . ':' . $reference;
    }
    if (preg_match('#^https?://#i', $reference) === 1) {
        return $reference;
    }

    $parts = parse_url($base);
    if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
        throw new InvalidArgumentException('URL base inválida: ' . $base);
    }
    $authority = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    if (str_starts_with($reference, '?')) {
        return $authority . ($parts['path'] ?? '/') . $reference;
    }
    if (str_starts_with($reference, '/')) {
        return $authority . $reference;
    }

    $basePath = (string) ($parts['path'] ?? '/');
    $directory = str_ends_with($basePath, '/') ? $basePath : dirname($basePath) . '/';
    return $authority . $directory . $reference;
}

/** @return array{status:int,headers:array<string,string>,body:string,error:?string,url:string,method:string} */
function radar_http_request(string $url, string $method, int $timeout, string $correlationId): array
{
    $warning = null;
    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => "Accept: text/html,application/xhtml+xml,application/json;q=0.9,*/*;q=0.8\r\n"
                . "User-Agent: NEXGestion-HTTP-Radar/1.0\r\n"
                . 'X-Correlation-Id: ' . $correlationId . "\r\n",
            'ignore_errors' => true,
            'timeout' => $timeout,
            'follow_location' => 0,
            'max_redirects' => 0,
            'protocol_version' => 1.1,
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);

    set_error_handler(static function (int $severity, string $message) use (&$warning): bool {
        $warning = $message;
        return true;
    });
    $body = file_get_contents($url, false, $context);
    restore_error_handler();

    /** @var list<string> $http_response_header */
    $rawHeaders = $http_response_header ?? [];
    $status = 0;
    $headers = [];
    foreach ($rawHeaders as $header) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $header, $matches) === 1) {
            $status = (int) $matches[1];
            continue;
        }
        $separator = strpos($header, ':');
        if ($separator === false) {
            continue;
        }
        $name = strtolower(trim(substr($header, 0, $separator)));
        if ($name !== '') {
            $headers[$name] = trim(substr($header, $separator + 1));
        }
    }

    return [
        'status' => $status,
        'headers' => $headers,
        'body' => is_string($body) ? $body : '',
        'error' => $warning,
        'url' => $url,
        'method' => $method,
    ];
}

/** @return array{response:array{status:int,headers:array<string,string>,body:string,error:?string,url:string,method:string},chain:list<array{status:int,url:string,method:string}>,issues:list<string>,external_redirect:?string} */
function radar_fetch(string $url, string $method, int $timeout, int $maxRedirects, string $correlationId): array
{
    $chain = [];
    $seen = [];
    $issues = [];
    $currentUrl = $url;
    $currentMethod = $method;
    $externalRedirect = null;

    for ($hop = 0; ; $hop++) {
        if (isset($seen[$currentMethod . ' ' . $currentUrl])) {
            $issues[] = 'bucle de redirección detectado';
            break;
        }
        $seen[$currentMethod . ' ' . $currentUrl] = true;
        $response = radar_http_request($currentUrl, $currentMethod, $timeout, $correlationId);
        $chain[] = ['status' => $response['status'], 'url' => $currentUrl, 'method' => $currentMethod];

        if (!in_array($response['status'], [301, 302, 303, 307, 308], true)) {
            break;
        }
        $location = trim((string) ($response['headers']['location'] ?? ''));
        if ($location === '') {
            $issues[] = 'redirección sin cabecera Location';
            break;
        }
        if ($hop >= $maxRedirects) {
            $issues[] = 'límite de redirecciones excedido (' . $maxRedirects . ')';
            break;
        }

        try {
            $target = radar_resolve_url($currentUrl, $location);
        } catch (InvalidArgumentException $exception) {
            $issues[] = 'Location inválido: ' . $exception->getMessage();
            break;
        }
        if (!radar_is_same_origin($url, $target)) {
            $externalRedirect = $target;
            break;
        }
        $currentUrl = $target;
        $currentMethod = $response['status'] === 303 ? 'GET' : $currentMethod;
    }

    return [
        'response' => $response ?? radar_http_request($url, $method, $timeout, $correlationId),
        'chain' => $chain,
        'issues' => $issues,
        'external_redirect' => $externalRedirect,
    ];
}

/** @return list<string> */
function radar_extract_asset_urls(string $html, string $pageUrl): array
{
    $assets = [];
    $pattern = '#<(script|img|link|source|video|audio|iframe)\b([^>]*)>#i';
    if (preg_match_all($pattern, $html, $matches, PREG_SET_ORDER) !== false) {
        foreach ($matches as $match) {
            $tag = strtolower((string) $match[1]);
            $attributes = (string) $match[2];
            if ($tag === 'link'
                && preg_match('#\brel\s*=\s*(?:"[^\"]*\b(?:stylesheet|icon|manifest|preload|modulepreload)\b[^\"]*"|\'[^\']*\b(?:stylesheet|icon|manifest|preload|modulepreload)\b[^\']*\'|(?:stylesheet|icon|manifest|preload|modulepreload))#i', $attributes) !== 1
            ) {
                continue;
            }
            if (preg_match('#\s(?:src|href)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))#i', $attributes, $attributeMatch) === 1) {
                $reference = (string) ($attributeMatch[1] !== '' ? $attributeMatch[1] : ($attributeMatch[2] !== '' ? $attributeMatch[2] : $attributeMatch[3]));
                radar_add_asset_url($assets, $pageUrl, $reference);
            }
        }
    }
    if (preg_match_all('#\ssrcset\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))#i', $html, $srcsetMatches, PREG_SET_ORDER) !== false) {
        foreach ($srcsetMatches as $match) {
            $srcset = (string) ($match[1] !== '' ? $match[1] : ($match[2] !== '' ? $match[2] : $match[3]));
            foreach (explode(',', $srcset) as $candidate) {
                $reference = preg_split('/\s+/', trim($candidate), 2)[0] ?? '';
                radar_add_asset_url($assets, $pageUrl, $reference);
            }
        }
    }

    ksort($assets);
    return array_values($assets);
}

/** @param array<string,string> $assets */
function radar_add_asset_url(array &$assets, string $pageUrl, string $reference): void
{
    $reference = trim(html_entity_decode($reference, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($reference === ''
        || str_starts_with($reference, '#')
        || preg_match('#^(?:data:|javascript:|mailto:|tel:)#i', $reference) === 1
    ) {
        return;
    }
    try {
        $url = radar_resolve_url($pageUrl, $reference);
    } catch (InvalidArgumentException) {
        return;
    }
    if (radar_is_same_origin($pageUrl, $url)) {
        $assets[$url] = $url;
    }
}

/** @return list<string> */
function radar_json_contract_issues(array $response, bool $expectsError, string $correlationId): array
{
    $issues = [];
    $contentType = strtolower((string) ($response['headers']['content-type'] ?? ''));
    if (!str_contains($contentType, 'json')) {
        $issues[] = 'Content-Type no es JSON';
    }
    $payload = json_decode((string) $response['body'], true);
    if (!is_array($payload)) {
        return [...$issues, 'cuerpo JSON inválido'];
    }
    if (trim((string) ($payload['request_id'] ?? '')) === '') {
        $issues[] = 'payload sin request_id';
    }
    if (trim((string) ($response['headers']['x-request-id'] ?? '')) === '') {
        $issues[] = 'cabecera X-Request-Id ausente';
    }
    $receivedCorrelationId = trim((string) ($response['headers']['x-correlation-id'] ?? ''));
    if ($receivedCorrelationId === '') {
        $issues[] = 'cabecera X-Correlation-Id ausente';
    }
    // Algunos puntos de entrada responden antes de inicializar RequestContext
    // (por ejemplo, un 401 de Auth o el ping). En esos casos el contrato exige
    // trazabilidad, pero no que se refleje el ID enviado por el cliente.
    if ($receivedCorrelationId !== '' && strlen($receivedCorrelationId) > 120) {
        $issues[] = 'X-Correlation-Id supera el límite contractual';
    }
    if ($expectsError
        && (($payload['ok'] ?? null) !== false || trim((string) ($payload['message'] ?? '')) === '')
    ) {
        $issues[] = 'payload de error sin ok=false y mensaje controlado';
    }
    return $issues;
}

/** @return list<string> */
function radar_html_error_contract_issues(array $response): array
{
    $issues = [];
    $contentType = strtolower((string) ($response['headers']['content-type'] ?? ''));
    if (!str_contains($contentType, 'html')) {
        $issues[] = 'Content-Type no es HTML';
    }

    $body = (string) $response['body'];
    $requestId = '';
    foreach ($response['headers'] as $name => $value) {
        if (strtolower((string) $name) === 'x-request-id') {
            $requestId = trim((string) $value);
            break;
        }
    }

    // El render HTML puede exponer el ID como texto plano o como el par
    // semántico <dt>/<dd>; las respuestas también pueden transportarlo solo
    // en X-Request-Id. En todos los casos exigimos un valor no vacío.
    $plainText = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $hasTextId = preg_match('/ID de solicitud\s*:\s*([^\s]+)/iu', $plainText) === 1;
    $hasSemanticId = preg_match(
        '/<dt\b[^>]*>\s*ID de solicitud\s*<\/dt>\s*<dd\b[^>]*>(.*?)<\/dd>/isu',
        $body,
        $semanticMatch
    ) === 1
        && trim(html_entity_decode(strip_tags((string) ($semanticMatch[1] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== '';

    if ($requestId === '' && !$hasTextId && !$hasSemanticId) {
        $issues[] = 'página de error sin ID de solicitud visible';
    }
    return $issues;
}

/** @return array{kind:string,url:string,status:int,chain:list<array{status:int,url:string,method:string}>,ok:bool,issues:list<string>,note:?string} */
function radar_check_endpoint(string $kind, string $url, array $options, string $correlationId): array
{
    $method = $kind === 'asset' ? 'HEAD' : 'GET';
    $fetched = radar_fetch($url, $method, $options['timeout'], $options['max_redirects'], $correlationId);
    $response = $fetched['response'];
    if ($kind === 'asset' && in_array($response['status'], [405, 501], true) && $fetched['issues'] === []) {
        $fetched = radar_fetch($url, 'GET', $options['timeout'], $options['max_redirects'], $correlationId);
        $response = $fetched['response'];
    }

    $issues = $fetched['issues'];
    if ($response['status'] === 0) {
        $issues[] = 'sin respuesta HTTP' . ($response['error'] !== null ? ': ' . $response['error'] : '');
    }
    if ($response['status'] >= 500) {
        $issues[] = 'respuesta 5xx inesperada (' . $response['status'] . ')';
    }

    if ($kind === 'page' && ($response['status'] < 200 || $response['status'] >= 300)) {
        $issues[] = 'página pública no termina en 2xx (' . $response['status'] . ')';
    }
    if ($kind === 'asset' && ($response['status'] < 200 || $response['status'] >= 300)) {
        $issues[] = 'asset local no disponible (' . $response['status'] . ')';
    }
    if ($kind === 'json') {
        if ($response['status'] < 200 || $response['status'] >= 300) {
            $issues[] = 'endpoint JSON no termina en 2xx (' . $response['status'] . ')';
        }
        $issues = [...$issues, ...radar_json_contract_issues($response, false, $correlationId)];
    }
    if ($kind === 'error_json') {
        if ($response['status'] < 400 || $response['status'] >= 500) {
            $issues[] = 'endpoint de error no termina en 4xx (' . $response['status'] . ')';
        }
        $issues = [...$issues, ...radar_json_contract_issues($response, true, $correlationId)];
    }
    if ($kind === 'error_page') {
        if ($response['status'] < 400 || $response['status'] >= 500) {
            $issues[] = 'página de error no termina en 4xx (' . $response['status'] . ')';
        }
        $issues = [...$issues, ...radar_html_error_contract_issues($response)];
    }

    return [
        'kind' => $kind,
        'url' => $url,
        'status' => $response['status'],
        'chain' => $fetched['chain'],
        'ok' => $issues === [],
        'issues' => array_values(array_unique($issues)),
        'note' => $fetched['external_redirect'] === null ? null : 'redirección externa no seguida: ' . $fetched['external_redirect'],
    ];
}

/** @return array{results:list<array{kind:string,url:string,status:int,chain:list<array{status:int,url:string,method:string}>,ok:bool,issues:list<string>,note:?string}>,checked_assets:int} */
function radar_run(array $options): array
{
    $profiles = $options['defaults'] ? [
        'pages' => ['/', '/login.php', '/forgot_password.php', '/privacy.php'],
        'json_paths' => ['/api/v1/ping'],
        'error_json_paths' => ['/api/v1/__http_error_radar_missing__'],
        'error_pages' => ['/error.php?code=404'],
    ] : ['pages' => [], 'json_paths' => [], 'error_json_paths' => [], 'error_pages' => []];
    foreach (['pages', 'json_paths', 'error_json_paths', 'error_pages'] as $key) {
        if ($options[$key] !== []) {
            $profiles[$key] = $options[$key];
        }
    }

    $correlationId = 'radar-' . bin2hex(random_bytes(8));
    $results = [];
    $assetUrls = [];
    foreach ($profiles['pages'] as $path) {
        $url = radar_resolve_url($options['base_url'] . '/', $path);
        $result = radar_check_endpoint('page', $url, $options, $correlationId);
        $results[] = $result;
        if ($options['check_assets'] && $result['ok'] && $result['status'] >= 200 && $result['status'] < 300) {
            $page = radar_fetch($url, 'GET', $options['timeout'], $options['max_redirects'], $correlationId);
            if ($page['external_redirect'] === null) {
                foreach (radar_extract_asset_urls($page['response']['body'], $page['response']['url']) as $assetUrl) {
                    $assetUrls[$assetUrl] = $assetUrl;
                }
            }
        }
    }
    foreach ($profiles['json_paths'] as $path) {
        $results[] = radar_check_endpoint('json', radar_resolve_url($options['base_url'] . '/', $path), $options, $correlationId);
    }
    foreach ($profiles['error_json_paths'] as $path) {
        $results[] = radar_check_endpoint('error_json', radar_resolve_url($options['base_url'] . '/', $path), $options, $correlationId);
    }
    foreach ($profiles['error_pages'] as $path) {
        $results[] = radar_check_endpoint('error_page', radar_resolve_url($options['base_url'] . '/', $path), $options, $correlationId);
    }
    foreach ($assetUrls as $assetUrl) {
        $results[] = radar_check_endpoint('asset', $assetUrl, $options, $correlationId);
    }

    return ['results' => $results, 'checked_assets' => count($assetUrls)];
}

function radar_main(array $argv): int
{
    try {
        $options = radar_parse_options($argv);
        $report = radar_run($options);
    } catch (Throwable $exception) {
        fwrite(STDERR, 'ERROR: ' . $exception->getMessage() . PHP_EOL);
        return 2;
    }

    $failures = 0;
    foreach ($report['results'] as $result) {
        if (!$result['ok']) {
            $failures++;
        }
    }
    if ($options['json']) {
        echo json_encode([
            'ok' => $failures === 0,
            'failures' => $failures,
            'checked' => count($report['results']),
            'checked_assets' => $report['checked_assets'],
            'results' => $report['results'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
    } else {
        foreach ($report['results'] as $result) {
            echo ($result['ok'] ? '[PASS] ' : '[FAIL] ')
                . strtoupper($result['kind']) . ' ' . $result['url'] . ' -> ' . $result['status'];
            if ($result['issues'] !== []) {
                echo ' | ' . implode('; ', $result['issues']);
            }
            if ($result['note'] !== null) {
                echo ' | ' . $result['note'];
            }
            echo PHP_EOL;
        }
        echo 'Resumen: ' . count($report['results']) . ' comprobaciones, '
            . $report['checked_assets'] . ' assets locales, ' . $failures . ' fallos.' . PHP_EOL;
    }
    return $failures === 0 ? 0 : 1;
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(404);
        exit;
    }
    exit(radar_main($argv));
}
