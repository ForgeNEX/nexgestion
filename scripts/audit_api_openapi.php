<?php
/**
 * Audita contratos API por audiencia sin ejecutar el runtime.
 *
 * Uso:
 *   php scripts/audit_api_openapi.php            # informe, no rompe CI durante la migración
 *   php scripts/audit_api_openapi.php --strict   # falla si falta una operación en su contrato
 *   php scripts/audit_api_openapi.php --audience=agent
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/api/RouteContractCatalog.php';

use App\Api\RouteContractCatalog;

$root = dirname(__DIR__);
$runtimePath = $root . '/api/index.php';
$strict = in_array('--strict', $argv, true);
$audienceFilter = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--audience=')) {
        $audienceFilter = substr($arg, strlen('--audience='));
    }
}

if (!is_file($runtimePath)) {
    fwrite(STDERR, "Falta api/index.php.\n");
    exit(1);
}
if ($audienceFilter !== null && !isset(RouteContractCatalog::audiences()[$audienceFilter])) {
    fwrite(STDERR, "Audiencia no válida: {$audienceFilter}.\n");
    exit(1);
}

$runtimeRoutes = [];
$runtimeContent = (string) file_get_contents($runtimePath);
if (preg_match_all("/\\\$router->add\\(\\s*'([A-Z]+)'\\s*,\\s*'([^']+)'/m", $runtimeContent, $matches, PREG_SET_ORDER)) {
    foreach ($matches as $match) {
        $method = strtoupper(trim((string) ($match[1] ?? '')));
        $path = trim((string) ($match[2] ?? ''));
        if ($method === '' || $path === '') {
            continue;
        }
        $audience = RouteContractCatalog::audienceFor($path);
        if ($audienceFilter !== null && $audience !== $audienceFilter) {
            continue;
        }
        $runtimeRoutes[$audience][$path][$method] = true;
    }
}

$summary = [];
$errors = [];
foreach (RouteContractCatalog::audiences() as $audience => $contract) {
    if ($audienceFilter !== null && $audience !== $audienceFilter) {
        continue;
    }
    $contractPath = $root . '/' . $contract['openapi'];
    $openapi = is_file($contractPath) ? json_decode((string) file_get_contents($contractPath), true) : null;
    if (!is_array($openapi)) {
        $errors[] = "Contrato {$audience} inválido o ausente: {$contract['openapi']}";
        continue;
    }
    $sources = [$openapi];
    $inherits = trim((string) ($openapi['x-inherits'] ?? ''));
    if ($inherits !== '') {
        $inheritedPath = dirname($contractPath) . '/' . basename($inherits);
        $inherited = is_file($inheritedPath) ? json_decode((string) file_get_contents($inheritedPath), true) : null;
        if (!is_array($inherited)) {
            $errors[] = "Contrato {$audience} hereda un OpenAPI inválido: {$inherits}";
        } else {
            $sources[] = $inherited;
        }
    }
    $documented = [];
    foreach ($sources as $source) {
        foreach ((array) ($source['paths'] ?? []) as $path => $operations) {
            if (!is_string($path) || RouteContractCatalog::audienceFor($path) !== $audience || !is_array($operations)) {
                continue;
            }
            foreach ($operations as $method => $_operation) {
                $method = strtoupper((string) $method);
                if (in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    $documented[$path][$method] = true;
                }
            }
        }
    }
    $missing = [];
    foreach ($runtimeRoutes[$audience] ?? [] as $path => $methods) {
        foreach (array_keys($methods) as $method) {
            if (!isset($documented[$path][$method])) {
                $missing[] = "{$method} {$path}";
            }
        }
    }
    $summary[$audience] = [
        'runtime_operations' => array_sum(array_map('count', $runtimeRoutes[$audience] ?? [])),
        'documented_operations' => array_sum(array_map('count', $documented)),
        'missing_operations' => count($missing),
        'contract' => $contract['openapi'],
    ];
    foreach ($missing as $operation) {
        $errors[] = "{$audience}: operación runtime sin contrato: {$operation}";
    }
}

fwrite(STDOUT, 'Resumen: ' . json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
if ($errors === []) {
    fwrite(STDOUT, "API contract audit OK\n");
    exit(0);
}

fwrite(STDERR, $strict ? "API contract audit FAILED\n" : "API contract audit REPORT (migración no bloqueante)\n");
foreach ($errors as $error) {
    fwrite(STDERR, "ERROR: {$error}\n");
}
exit($strict ? 1 : 0);
