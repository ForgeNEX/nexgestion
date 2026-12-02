<?php
declare(strict_types=1);

/**
 * HTTP/HTMX certification for the seven ERP modules.
 *
 * Uses the real router with a disposable SQLite database and file sessions.
 * It never reads or writes the configured tenant database.
 *
 * Usage: php tests/erp_http_htmx_integration_test.php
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
    fwrite(STDERR, "erp_http_htmx_integration_test requires pdo_sqlite.\n");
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
            'timeout' => 10,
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

$tempRoot = sys_get_temp_dir() . '/nexgestion-erp-http-' . bin2hex(random_bytes(8));
$process = null;
$pipes = [];

$removeTree = static function (string $path) use (&$removeTree): void {
    $allowedPrefix = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'nexgestion-erp-http-';
    if (!str_starts_with($path, $allowedPrefix) || !is_dir($path)) {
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
    foreach ([$tempRoot, $tempRoot . '/cache', $tempRoot . '/logs', $tempRoot . '/sessions'] as $directory) {
        if (!mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('No se pudo crear el entorno temporal ERP HTTP.');
        }
    }

    $dbPath = $tempRoot . '/erp-http.sqlite';
    $cookieName = 'NEXERPHTTPSESSID';
    $environment = getenv();
    if (!is_array($environment)) {
        $environment = [];
    }
    $environment = array_replace($environment, [
        'APP_ENV' => 'testing',
        'APP_CRYPTO_KEY' => 'erp-http-integration-key-0123456789abcdef',
        'CRM_INSTALLED' => 'true',
        'WEB_SCHEMA_BOOTSTRAP' => 'false',
        'MIGRATIONS_AUTO_RUN' => 'off',
        'MODULES_COMMERCIAL_MODE' => 'development',
        'DB_DRIVER' => 'sqlite',
        'DB_PATH' => $dbPath,
        'CACHE_DRIVER' => 'file',
        'CACHE_PATH' => $tempRoot . '/cache',
        'LOG_PATH' => $tempRoot . '/logs',
        'SESSION_DRIVER' => 'files',
        'SESSION_FILES_PATH' => $tempRoot . '/sessions',
        'SESSION_COOKIE_NAME' => $cookieName,
    ]);
    foreach ($environment as $key => $value) {
        if (is_string($key) && is_scalar($value)) {
            putenv($key . '=' . (string) $value);
        }
    }

    define('NEXGESTION_MIGRATION_ENTRYPOINT', true);
    require $root . '/db.php';
    require_once $root . '/src/Modulos/GestorModulos.php';

    if (!$pdo instanceof PDO || strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) !== 'sqlite') {
        throw new RuntimeException('El bootstrap HTTP no quedó aislado en SQLite.');
    }

    $manager = new App\Modulos\GestorModulos($pdo, $root);
    $manager->sincronizar();
    App\Database\MigrationRunner::applyPending($pdo, 'sqlite', $root . '/db/migrations');
    $adminGroupId = (int) $pdo->query("SELECT id FROM groups WHERE name = 'Administrador' LIMIT 1")->fetchColumn();
    $adminUserId = (int) $pdo->query("SELECT id FROM users WHERE group_id = {$adminGroupId} ORDER BY id ASC LIMIT 1")->fetchColumn();
    if ($adminGroupId <= 0 || $adminUserId <= 0) {
        throw new RuntimeException('El bootstrap SQLite no creó la identidad administradora.');
    }

    $installOrder = [
        'erp_logistica_catalogo',
        'erp_logistica_almacenes',
        'erp_logistica_ventas',
        'erp_logistica_compras',
        'erp_logistica_recepcion',
        'erp_logistica_envios',
        'erp_logistica_pos',
    ];
    foreach ($installOrder as $slug) {
        $result = $manager->instalarModulo($slug, true, $adminGroupId);
        if (!($result['ok'] ?? false)) {
            throw new RuntimeException($slug . ': ' . (string) ($result['error'] ?? 'fallo de instalación'));
        }
    }

    $pdo->exec("INSERT INTO clients (name, email) VALUES ('Cliente HTTP ERP', 'erp-http-client@example.invalid')");
    $clientId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO erp_warehouses (code, name) VALUES ('HTTP', 'Almacén HTTP')");
    $warehouseId = (int) $pdo->lastInsertId();

    $pdo->exec("INSERT INTO groups (name, description) VALUES ('ERP HTTP Denied', 'Grupo de prueba aislado')");
    $deniedGroupId = (int) $pdo->lastInsertId();
    $deniedUser = $pdo->prepare('INSERT INTO users (group_id, name, email, password_hash, status) VALUES (?, ?, ?, ?, ?)');
    $deniedUser->execute([$deniedGroupId, 'ERP HTTP Denied', 'erp-http-denied@example.invalid', password_hash('not-used', PASSWORD_DEFAULT), 'active']);
    $deniedUserId = (int) $pdo->lastInsertId();

    $access = $pdo->prepare('INSERT INTO module_group_access (module_slug, group_id, can_access) VALUES (?, ?, ?)');
    $access->execute(['erp_logistica_catalogo', $deniedGroupId, 1]);
    $permission = $pdo->prepare('INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed) VALUES (?, ?, ?, ?)');
    $permission->execute(['erp_logistica_catalogo', $deniedGroupId, 'erp_log_cat_productos.ver', 1]);
    $permission->execute(['erp_logistica_catalogo', $deniedGroupId, 'erp_log_cat_productos.gestionar', 0]);
    $permission->execute(['erp_logistica_catalogo', $deniedGroupId, 'erp_log_cat_packs.ver', 0]);

    $writeSession = static function (string $sessionDir, string $cookie, string $sessionId, int $userId, int $groupId, string $name, string $email): void {
        session_save_path($sessionDir);
        session_name($cookie);
        session_id($sessionId);
        if (!session_start()) {
            throw new RuntimeException('No se pudo crear una sesión ERP aislada.');
        }
        $_SESSION = [
            'user_id' => $userId,
            'group_id' => $groupId,
            'user_name' => $name,
            'user_email' => $email,
            'security_last_deliberate_activity_at' => time(),
        ];
        session_write_close();
    };
    $adminSessionId = 'erp-http-admin-' . bin2hex(random_bytes(6));
    $deniedSessionId = 'erp-http-denied-' . bin2hex(random_bytes(6));
    $writeSession($tempRoot . '/sessions', $cookieName, $adminSessionId, $adminUserId, $adminGroupId, 'Administrador Sistema', 'admin@crm.com');
    $writeSession($tempRoot . '/sessions', $cookieName, $deniedSessionId, $deniedUserId, $deniedGroupId, 'ERP HTTP Denied', 'erp-http-denied@example.invalid');

    $portReservation = $reservePort();
    $port = $portReservation['port'];
    fclose($portReservation['socket']);
    $baseUrl = 'http://127.0.0.1:' . $port;
    $environment['APP_TRUSTED_ORIGINS'] = $baseUrl;

    $process = proc_open(
        [PHP_BINARY, '-d', 'display_errors=0', '-S', '127.0.0.1:' . $port, '-t', $root],
        [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', $tempRoot . '/server.out', 'a'],
            2 => ['file', $tempRoot . '/server.err', 'a'],
        ],
        $pipes,
        $root,
        $environment
    );
    if (!is_resource($process)) {
        throw new RuntimeException('No se pudo iniciar el servidor PHP ERP temporal.');
    }

    $ready = false;
    for ($attempt = 0; $attempt < 40; $attempt++) {
        $probe = @fsockopen('127.0.0.1', $port, $probeErrno, $probeError, 0.2);
        if (is_resource($probe)) {
            fclose($probe);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    if (!$ready) {
        throw new RuntimeException('El servidor PHP ERP temporal no quedó disponible.');
    }

    $htmxHeaders = ['Accept: text/html', 'HX-Request: true'];
    $adminHeaders = array_merge($htmxHeaders, ['Cookie: ' . $cookieName . '=' . $adminSessionId]);
    $deniedHeaders = array_merge($htmxHeaders, ['Cookie: ' . $cookieName . '=' . $deniedSessionId]);

    $anonymous = $request($baseUrl . '/router.php?view=erp_log_dashboard', 'GET', $htmxHeaders);
    $assert(
        $anonymous['status'] === 401 && isset($anonymous['headers']['hx-redirect']) && str_contains($anonymous['body'], 'Sesión requerida'),
        'Una vista ERP HTMX sin sesión responde 401 y exige autenticación.'
    );

    $viewIds = [];
    foreach ($installOrder as $slug) {
        $manifest = json_decode((string) file_get_contents($root . '/modules/' . $slug . '/manifest.json'), true);
        foreach (($manifest['views'] ?? []) as $view) {
            if (is_array($view) && isset($view['id'])) {
                $viewIds[] = (string) $view['id'];
            }
        }
    }
    $assert(count($viewIds) === 32, 'La matriz HTTP contiene las 32 vistas ERP declaradas.');
    $viewErrors = [];
    foreach ($viewIds as $viewId) {
        $response = $request($baseUrl . '/router.php?view=' . rawurlencode($viewId), 'GET', $adminHeaders);
        $invalidBody = str_contains($response['body'], 'data-crm-error-root="1"')
            || str_contains($response['body'], 'Sesión requerida')
            || str_contains($response['body'], 'Acceso no permitido')
            || str_contains($response['body'], 'Módulo inactivo');
        if ($response['status'] !== 200 || strlen(trim($response['body'])) < 100 || $invalidBody) {
            $viewErrors[] = $viewId . ':' . $response['status'];
        }
    }
    $assert($viewErrors === [], 'Las 32 vistas ERP responden fragmentos HTMX autenticados: ' . ($viewErrors === [] ? 'OK' : implode(', ', $viewErrors)));

    $deniedView = $request($baseUrl . '/router.php?view=erp_log_cat_packs', 'GET', $deniedHeaders);
    $assert(
        $deniedView['status'] === 403 && str_contains($deniedView['body'], 'Permiso insuficiente'),
        'Una vista ERP con permiso ver denegado responde 403 sin renderizar datos.'
    );

    $formHeaders = array_merge($adminHeaders, [
        'Content-Type: application/x-www-form-urlencoded',
        'Origin: ' . $baseUrl,
    ]);
    $deniedFormHeaders = array_merge($deniedHeaders, [
        'Content-Type: application/x-www-form-urlencoded',
        'Origin: ' . $baseUrl,
    ]);

    $productsBefore = (int) $pdo->query('SELECT COUNT(*) FROM erp_products')->fetchColumn();
    $deniedAction = $request(
        $baseUrl . '/router.php?view=erp_log_cat_productos&action=erp_logistica_catalogo_save_product',
        'POST',
        $deniedFormHeaders,
        http_build_query(['sku' => 'HTTP-DENIED', 'name' => 'No debe crearse'])
    );
    $productsAfterDenied = (int) $pdo->query('SELECT COUNT(*) FROM erp_products')->fetchColumn();
    $assert(
        $deniedAction['status'] === 200
            && str_contains($deniedAction['body'], 'No tienes permisos')
            && $productsAfterDenied === $productsBefore,
        'Una action ERP sin gestionar devuelve feedback de permiso y no persiste.'
    );

    $wrongMethod = $request(
        $baseUrl . '/router.php?view=erp_log_cat_productos&action=erp_logistica_catalogo_save_product',
        'GET',
        $adminHeaders
    );
    $assert(
        $wrongMethod['status'] === 405 && str_contains($wrongMethod['body'], 'Método HTTP no permitido'),
        'El router rechaza con 405 un método no declarado para la action ERP.'
    );

    $directAction = $request(
        $baseUrl . '/modules/erp_logistica_catalogo/actions/save_product.php',
        'POST',
        $formHeaders,
        http_build_query(['sku' => 'HTTP-DIRECT', 'name' => 'No debe crearse'])
    );
    $assert(
        $directAction['status'] === 404 && str_contains($directAction['body'], 'Ruta de modulo no disponible'),
        'La action física ERP permanece fail-closed fuera del router.'
    );

    $createProduct = $request(
        $baseUrl . '/router.php?view=erp_log_cat_productos&action=erp_logistica_catalogo_save_product',
        'POST',
        $formHeaders,
        http_build_query([
            'sku' => 'HTTP-ERP-001',
            'name' => 'Producto HTTP ERP',
            'product_type' => 'simple',
            'price_cost' => '4.25',
            'price_sale' => '9.95',
        ])
    );
    $productId = (int) $pdo->query("SELECT id FROM erp_products WHERE sku = 'HTTP-ERP-001' LIMIT 1")->fetchColumn();
    $assert(
        $createProduct['status'] === 200
            && str_contains($createProduct['body'], 'data-action-feedback="1"')
            && str_contains($createProduct['body'], 'data-feedback-type="success"')
            && $productId > 0
            && (int) $pdo->query("SELECT is_stock_managed FROM erp_products WHERE id = {$productId}")->fetchColumn() === 1,
        'Crear producto legacy por HTMX conserva la política inventariable compatible.'
    );

    $createService = $request(
        $baseUrl . '/router.php?view=erp_log_cat_productos&action=erp_logistica_catalogo_save_product',
        'POST',
        $formHeaders,
        http_build_query([
            'sku' => 'HTTP-ERP-SVC',
            'name' => 'Servicio HTTP ERP',
            'product_type' => 'service',
            'is_stock_managed' => '0',
            'price_sale' => '25',
        ])
    );
    $servicePolicy = (int) $pdo->query("SELECT is_stock_managed FROM erp_products WHERE sku = 'HTTP-ERP-SVC'")->fetchColumn();
    $assert(
        $createService['status'] === 200
            && str_contains($createService['body'], 'data-feedback-type="success"')
            && $servicePolicy === 0,
        'Catálogo persiste explícitamente un servicio no inventariable por HTMX.'
    );

    $invalidPolicy = $request(
        $baseUrl . '/router.php?view=erp_log_cat_productos&action=erp_logistica_catalogo_save_product',
        'POST',
        $formHeaders,
        http_build_query([
            'sku' => 'HTTP-ERP-BAD-POLICY',
            'name' => 'Política inválida',
            'is_stock_managed' => '2',
        ])
    );
    $assert(
        $invalidPolicy['status'] === 200
            && str_contains($invalidPolicy['body'], 'data-feedback-type="error"')
            && (int) $pdo->query("SELECT COUNT(*) FROM erp_products WHERE sku = 'HTTP-ERP-BAD-POLICY'")->fetchColumn() === 0,
        'Catálogo rechaza una política inventariable fuera de 0/1 sin persistir.'
    );

    $entry = $request(
        $baseUrl . '/router.php?view=erp_log_alm_entradas&action=erp_logistica_almacenes_save_entry&ajax=1',
        'POST',
        $formHeaders,
        http_build_query([
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '7',
            'notes' => 'Entrada HTTP ERP',
        ])
    );
    $entryPayload = json_decode($entry['body'], true);
    $balance = (float) $pdo->query("SELECT quantity FROM erp_stock_balances WHERE warehouse_id = {$warehouseId} AND product_id = {$productId}")->fetchColumn();
    $assert(
        $entry['status'] === 200 && is_array($entryPayload) && ($entryPayload['ok'] ?? false) === true && $balance === 7.0,
        'La entrada de stock por action HTTP devuelve JSON correcto y actualiza saldo.'
    );

    $order = $request(
        $baseUrl . '/router.php?view=erp_log_ventas_pedidos&action=erp_logistica_ventas_save_order&ajax=1',
        'POST',
        $formHeaders,
        http_build_query([
            'client_id' => $clientId,
            'warehouse_id' => $warehouseId,
            'status' => 'confirmed',
            'product_id' => [$productId],
            'quantity' => ['2'],
            'notes' => 'Pedido HTTP ERP',
        ])
    );
    $orderPayload = json_decode($order['body'], true);
    $orderCount = (int) $pdo->query('SELECT COUNT(*) FROM erp_sales_orders')->fetchColumn();
    $reserved = (float) $pdo->query('SELECT COALESCE(SUM(quantity), 0) FROM erp_sales_order_reservations WHERE status = "active"')->fetchColumn();
    $assert(
        $order['status'] === 200
            && is_array($orderPayload)
            && ($orderPayload['ok'] ?? false) === true
            && $orderCount === 1
            && $reserved === 2.0,
        'Crear pedido confirmado por action HTTP persiste pedido y reserva coherente.'
    );

    $serverLog = '';
    foreach ([$tempRoot . '/server.out', $tempRoot . '/server.err'] as $logFile) {
        if (is_file($logFile)) {
            $serverLog .= (string) file_get_contents($logFile);
        }
    }
    $assert(
        !str_contains($serverLog, 'PHP Fatal error') && !str_contains($serverLog, 'Uncaught '),
        'El smoke HTTP ERP termina sin errores fatales en el servidor temporal.'
    );
} catch (Throwable $e) {
    fwrite(STDERR, '[FAIL] ERP HTTP harness: ' . $e->getMessage() . PHP_EOL);
    $failures++;
} finally {
    foreach ($pipes as $pipe) {
        if (is_resource($pipe)) {
            fclose($pipe);
        }
    }
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    $GLOBALS['pdo'] = null;
    $removeTree($tempRoot);
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
