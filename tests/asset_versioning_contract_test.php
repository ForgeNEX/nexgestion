<?php

declare(strict_types=1);

/**
 * Contrato de invalidación de caché de assets por fichero.
 *
 * Fija que el versionado de assets tiene un único dueño (`app_asset_build_token`
 * / `app_asset_url` en `helpers.php`), que el parámetro `build` incorpora el
 * `mtime` del fichero servido y que las degradaciones previstas (asset
 * inexistente, ruta fuera de la raíz, `ASSET_VERSION` en el entorno, query
 * previa) se comportan como el contrato describe.
 *
 * El comportamiento en runtime se ejercita sobre una copia aislada de
 * `helpers.php` en un directorio temporal: el test nunca hace `touch` ni
 * escribe sobre ficheros del repositorio. La raíz temporal se puede fijar con
 * `NEX_TEST_TMP`; por defecto usa `sys_get_temp_dir()`.
 */

$root = dirname(__DIR__);

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

// ---------------------------------------------------------------------------
// 1. Un solo dueño
// ---------------------------------------------------------------------------

$phpSources = static function (string $root): array {
    /*
     * `docker/build` es salida de build ignorada por git: una COPIA del arbol
     * para construir la imagen. Medirla duplica cada fichero -y por tanto
     * cada dueño de versionado- y ademas la escribe root con permisos
     * propios, asi que el barrido moria antes de afirmar nada.
     */
    $skip = ['/vendor/', '/node_modules/', '/graphify-out/', '/.git/', '/docker/build/'];
    $files = [];
    /*
     * La poda ocurre ANTES de descender, no al filtrar el fichero: si el
     * barrido entra en la carpeta, ya es tarde -la crea root con permisos
     * propios y `getChildren()` lanza-. `CATCH_GET_CHILD` queda como red por
     * si aparece otra rama ilegible: sin el, una sola carpeta sin permiso
     * tumba la prueba entera y oculta todo lo que mide.
     */
    $podar = static function (SplFileInfo $current) use ($skip): bool {
        $ruta = str_replace('\\', '/', $current->getPathname()) . '/';
        foreach ($skip as $fragmento) {
            if (str_contains($ruta, $fragmento)) {
                return false;
            }
        }
        return true;
    };
    $iterator = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            $podar
        ),
        RecursiveIteratorIterator::LEAVES_ONLY,
        RecursiveIteratorIterator::CATCH_GET_CHILD
    );
    foreach ($iterator as $file) {
        /** @var SplFileInfo $file */
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
            continue;
        }
        $path = str_replace('\\', '/', $file->getPathname());
        foreach ($skip as $fragment) {
            if (str_contains($path, $fragment)) {
                continue 2;
            }
        }
        $files[] = $path;
    }
    sort($files);

    return $files;
};

$definitionsOf = static function (string $function, array $files): array {
    $owners = [];
    foreach ($files as $path) {
        $contents = (string) @file_get_contents($path);
        if (preg_match('/^\s*function\s+' . preg_quote($function, '/') . '\s*\(/mi', $contents) === 1) {
            $owners[] = $path;
        }
    }

    return $owners;
};

$sources = $phpSources($root);
$expectedOwner = str_replace('\\', '/', $root . '/helpers.php');

foreach (['app_asset_build_token', 'app_asset_url'] as $function) {
    $owners = $definitionsOf($function, $sources);
    $assert(
        $owners === [$expectedOwner],
        sprintf(
            '%s() tiene un único dueño en helpers.php (encontrado en: %s).',
            $function,
            $owners === [] ? 'ninguna ubicación' : implode(', ', $owners)
        )
    );
}

$helpers = (string) file_get_contents($root . '/helpers.php');
$assert(
    str_contains($helpers, "function app_path(string \$path = ''): string"),
    'El helper convive con app_path(), que sigue siendo el constructor de rutas internas.'
);

// ---------------------------------------------------------------------------
// 2. admin.php consume el helper y no reimplementa la lógica
// ---------------------------------------------------------------------------

$admin = (string) file_get_contents($root . '/admin.php');

$assert(
    str_contains($admin, '$asset_deploy_version = app_asset_build_token();'),
    'admin.php obtiene la identidad de compilación del helper compartido.'
);
$assert(
    str_contains($admin, 'return app_asset_url($path);'),
    'El closure $asset_url de admin.php delega en app_asset_url().'
);
$assert(
    !str_contains($admin, "app_env('ASSET_VERSION'")
        && !str_contains($admin, "rawurlencode(\$asset_deploy_version)"),
    'admin.php ya no reimplementa la resolución de ASSET_VERSION ni el parámetro build.'
);
$assert(
    substr_count($admin, '$asset_url(') >= 30,
    'admin.php conserva los puntos de llamada $asset_url(...) que auditan el presupuesto de assets del shell.'
);
$assert(
    str_contains($admin, 'window.CRM_ASSET_VERSION = <?php echo json_encode($asset_deploy_version'),
    'window.CRM_ASSET_VERSION sigue publicando la identidad de compilación global (Service Worker y CRMAssetLoader).'
);

// ---------------------------------------------------------------------------
// 3. Puntos de entrada HTML servidos por el core
// ---------------------------------------------------------------------------

$entryPoints = [
    'index.php',
    'login.php',
    'portal.php',
    'privacy.php',
    'forgot_password.php',
    'reset_password.php',
    'twofa_setup.php',
    'invite_accept.php',
    'portal_impersonate.php',
    'theme_preview.php',
    'public_whiteboard.php',
    'public/booking_form.php',
    'public/formularios_form.php',
];

foreach ($entryPoints as $entryPoint) {
    $contents = (string) @file_get_contents($root . '/' . $entryPoint);
    $assert(
        str_contains($contents, 'app_asset_url('),
        sprintf('%s versiona sus assets con el helper compartido.', $entryPoint)
    );
}

foreach (array_merge(['admin.php'], $entryPoints) as $entryPoint) {
    $contents = (string) @file_get_contents($root . '/' . $entryPoint);
    $assert(
        !preg_match('/(?:href|src)="assets\/(?:css|js)\/[^"]*"/', $contents),
        sprintf('%s no sirve CSS/JS propio con una ruta literal sin parámetro de caché.', $entryPoint)
    );
}

// ---------------------------------------------------------------------------
// 4. APP_VERSION conserva sus otros usos
// ---------------------------------------------------------------------------

$appVersionOwners = [
    'views/configuracion_general.php',
    'views/configuracion_temas.php',
    'actions/modulos/store_catalog.php',
];
foreach ($appVersionOwners as $owner) {
    $contents = (string) @file_get_contents($root . '/' . $owner);
    $assert(
        str_contains($contents, 'APP_VERSION'),
        sprintf('%s conserva su uso de APP_VERSION como identidad de compilación.', $owner)
    );
}

// ---------------------------------------------------------------------------
// 5. Comportamiento en runtime, sobre una copia aislada de helpers.php
// ---------------------------------------------------------------------------

$tmpRoot = rtrim((string) (getenv('NEX_TEST_TMP') ?: sys_get_temp_dir()), '/\\');
$sandbox = $tmpRoot . '/nex_asset_versioning_' . bin2hex(random_bytes(6));

$cleanup = static function (string $dir) use (&$cleanup): void {
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $dir . '/' . $entry;
        is_dir($path) ? $cleanup($path) : @unlink($path);
    }
    @rmdir($dir);
};

$assetRelative = 'assets/css/sandbox-asset.css';
$assetPath = $sandbox . '/' . $assetRelative;

if (!@mkdir($sandbox . '/assets/css', 0777, true) || !@copy($root . '/helpers.php', $sandbox . '/helpers.php')) {
    echo '[FAIL] No se pudo preparar el sandbox temporal en ' . $sandbox . PHP_EOL;
    echo PHP_EOL . 'Failures: ' . ($failures + 1) . PHP_EOL;
    exit(1);
}
file_put_contents($assetPath, ".sandbox { color: red; }\n");

$driver = <<<'PHPDRIVER'
<?php
// Ejercita el helper real con el sandbox como raíz del proyecto.
define('APP_VERSION', getenv('SANDBOX_APP_VERSION') !== false ? (string) getenv('SANDBOX_APP_VERSION') : '9.9.9');
// Réplica mínima del contrato de app_env() de config.php (getenv primero).
function app_env(string $key, $default = null)
{
    $value = getenv($key);
    return ($value !== false && $value !== '') ? $value : $default;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = '';
require __DIR__ . '/helpers.php';

$asset = (string) ($argv[1] ?? '');
$out = [
    'token_global' => app_asset_build_token(),
    'url' => app_asset_url($asset),
    'token' => app_asset_build_token($asset),
];

// Segunda lectura tras alterar el mtime dentro de la misma "petición":
// el helper debe devolver el valor ya cacheado en memoria.
$file = __DIR__ . '/' . $asset;
if (($argv[2] ?? '') === 'probe-cache' && is_file($file)) {
    @touch($file, time() + 4321);
    clearstatcache(true, $file);
    $out['token_cached'] = app_asset_build_token($asset);
    $out['mtime_after_touch'] = (string) @filemtime($file);
}

echo json_encode($out, JSON_UNESCAPED_SLASHES);
PHPDRIVER;
file_put_contents($sandbox . '/driver.php', $driver);

$run = static function (string $sandbox, string $asset, array $env = [], string $mode = ''): array {
    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $command = escapeshellarg(PHP_BINARY)
        . ' -d error_reporting=E_ALL -d display_errors=stderr -d log_errors=0 '
        . escapeshellarg($sandbox . '/driver.php') . ' ' . escapeshellarg($asset)
        . ($mode !== '' ? ' ' . escapeshellarg($mode) : '');

    $process = proc_open($command, $descriptors, $pipes, $sandbox, array_merge($_ENV, $env));
    if (!is_resource($process)) {
        return ['stdout' => '', 'stderr' => 'proc_open failed', 'data' => []];
    }
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);

    return [
        'stdout' => $stdout,
        'stderr' => $stderr,
        'data' => json_decode($stdout, true) ?: [],
    ];
};

$appVersion = '4.5.6';
$baseEnv = ['SANDBOX_APP_VERSION' => $appVersion, 'ASSET_VERSION' => ''];

// 5.1 Un asset real produce una URL con build=<APP_VERSION>.<mtime>.
@touch($assetPath, 1700000000);
clearstatcache(true, $assetPath);
$first = $run($sandbox, $assetRelative, $baseEnv);
$firstUrl = (string) ($first['data']['url'] ?? '');

$assert(
    $firstUrl === '/' . $assetRelative . '?build=' . $appVersion . '.1700000000',
    sprintf('Un asset existente produce build=<APP_VERSION>.<mtime> (obtenido: %s).', $firstUrl !== '' ? $firstUrl : 'sin salida')
);
$assert(
    trim((string) ($first['stderr'] ?? '')) === '',
    'La resolución de un asset existente no emite warnings.'
);

// 5.2 Cambiar el mtime cambia la URL.
@touch($assetPath, 1800000000);
clearstatcache(true, $assetPath);
$second = $run($sandbox, $assetRelative, $baseEnv, 'probe-cache');
$secondUrl = (string) ($second['data']['url'] ?? '');

$assert(
    $secondUrl === '/' . $assetRelative . '?build=' . $appVersion . '.1800000000',
    sprintf('Tocar el fichero cambia su parámetro build sin reconstruir ni tocar .env (obtenido: %s).', $secondUrl !== '' ? $secondUrl : 'sin salida')
);
$assert(
    $firstUrl !== '' && $secondUrl !== '' && $firstUrl !== $secondUrl,
    'La URL del asset cambia cuando cambia su mtime.'
);
$assert(
    (string) ($second['data']['token_global'] ?? '') === $appVersion,
    'La identidad de compilación global (token sin ruta) sigue siendo APP_VERSION, sin sufijo de fichero.'
);

// 5.3 Caché en memoria por ruta dentro de la misma petición.
$cachedToken = (string) ($second['data']['token_cached'] ?? '');
$mtimeAfterTouch = (string) ($second['data']['mtime_after_touch'] ?? '');
$assert(
    $cachedToken === $appVersion . '.1800000000' && $mtimeAfterTouch !== '' && $mtimeAfterTouch !== '1800000000',
    sprintf(
        'El stat se cachea en memoria por ruta dentro de la misma petición (token repetido: %s, mtime real: %s).',
        $cachedToken !== '' ? $cachedToken : 'sin salida',
        $mtimeAfterTouch !== '' ? $mtimeAfterTouch : 'sin salida'
    )
);

// 5.4 Asset inexistente degrada a build=<APP_VERSION> y no emite warnings.
$missing = $run($sandbox, 'assets/js/no-existe.js', $baseEnv);
$missingUrl = (string) ($missing['data']['url'] ?? '');
$assert(
    $missingUrl === '/assets/js/no-existe.js?build=' . $appVersion,
    sprintf('Un asset inexistente degrada exactamente a build=<APP_VERSION> (obtenido: %s).', $missingUrl !== '' ? $missingUrl : 'sin salida')
);
$assert(
    trim((string) ($missing['stderr'] ?? '')) === '',
    'Un stat fallido no produce error ni warning.'
);

// 5.5 Una ruta con query previa conserva el separador correcto.
// El sondeo de caché anterior dejó el mtime desplazado a propósito; se reponen
// unas condiciones conocidas antes de medir el separador.
@touch($assetPath, 1800000000);
clearstatcache(true, $assetPath);
$withQuery = $run($sandbox, $assetRelative . '?v=18', $baseEnv);
$withQueryUrl = (string) ($withQuery['data']['url'] ?? '');
$assert(
    $withQueryUrl === '/' . $assetRelative . '?v=18&build=' . $appVersion . '.1800000000',
    sprintf('Una ruta con query previa usa & y conserva el mtime del fichero (obtenido: %s).', $withQueryUrl !== '' ? $withQueryUrl : 'sin salida')
);

// 5.6 Una ruta con ../ no hace stat fuera de la raíz del proyecto.
$escape = $run($sandbox, '../../etc/passwd', $baseEnv);
$escapeToken = (string) ($escape['data']['token'] ?? '');
$assert(
    $escapeToken === $appVersion,
    sprintf('Una ruta con ../ no resuelve fuera de la raíz y degrada a APP_VERSION (obtenido: %s).', $escapeToken !== '' ? $escapeToken : 'sin salida')
);
$assert(
    trim((string) ($escape['stderr'] ?? '')) === '',
    'Una ruta fuera de la raíz no produce error ni warning.'
);

// 5.7 ASSET_VERSION del entorno sigue mandando (escape para CDN).
$overrideEnv = ['SANDBOX_APP_VERSION' => $appVersion, 'ASSET_VERSION' => 'cdn-2026.08.1'];
$override = $run($sandbox, $assetRelative, $overrideEnv);
$overrideUrl = (string) ($override['data']['url'] ?? '');
$assert(
    $overrideUrl === '/' . $assetRelative . '?build=cdn-2026.08.1',
    sprintf('ASSET_VERSION del entorno tiene prioridad y se emite sin sufijo de mtime (obtenido: %s).', $overrideUrl !== '' ? $overrideUrl : 'sin salida')
);

$overrideMissing = $run($sandbox, 'assets/js/no-existe.js', $overrideEnv);
$assert(
    (string) ($overrideMissing['data']['url'] ?? '') === '/assets/js/no-existe.js?build=cdn-2026.08.1',
    'ASSET_VERSION también manda para un asset que no existe en disco.'
);

// 5.8 El override se sanea igual que antes.
$dirtyOverride = $run($sandbox, $assetRelative, ['SANDBOX_APP_VERSION' => $appVersion, 'ASSET_VERSION' => 'cdn/2026 v1"<>']);
$assert(
    (string) ($dirtyOverride['data']['url'] ?? '') === '/' . $assetRelative . '?build=cdn2026v1',
    'ASSET_VERSION se sanea con [^A-Za-z0-9._-] igual que en el comportamiento anterior.'
);

// 5.9 Nunca se emite una URL sin parámetro build.
$always = true;
foreach ([$first, $second, $missing, $withQuery, $escape, $override, $overrideMissing, $dirtyOverride] as $result) {
    $url = (string) ($result['data']['url'] ?? '');
    if ($url === '' || !str_contains($url, 'build=')) {
        $always = false;
        break;
    }
}
$assert($always, 'Ningún caso emite una URL de asset sin parámetro build.');

$cleanup($sandbox);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
