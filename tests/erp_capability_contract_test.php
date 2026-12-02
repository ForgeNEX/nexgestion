<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$modules = [
    'erp_logistica_catalogo',
    'erp_logistica_almacenes',
    'erp_logistica_ventas',
    'erp_logistica_envios',
    'erp_logistica_compras',
    'erp_logistica_recepcion',
    'erp_logistica_pos',
];

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

foreach ($modules as $slug) {
    $modulePath = $root . '/modules/' . $slug;
    $manifestPath = $modulePath . '/manifest.json';
    $assert(is_file($manifestPath), $slug . ': manifiesto presente');
    if (!is_file($manifestPath)) {
        continue;
    }

    $manifest = json_decode((string) file_get_contents($manifestPath), true);
    $assert(is_array($manifest), $slug . ': manifiesto JSON válido');
    if (!is_array($manifest)) {
        continue;
    }

    $views = [];
    foreach (($manifest['views'] ?? []) as $view) {
        if (!is_array($view)) {
            continue;
        }
        $viewId = (string) ($view['id'] ?? '');
        $file = (string) ($view['file'] ?? '');
        $views[$viewId] = true;
        $assert($viewId !== '' && $file !== '' && is_file($modulePath . '/views/' . $file), $slug . ': vista ' . $viewId . ' tiene implementación');
    }

    $declaredActionFiles = [];
    foreach (($manifest['actions'] ?? []) as $action) {
        if (!is_array($action)) {
            continue;
        }
        $actionId = (string) ($action['id'] ?? '');
        $viewId = (string) ($action['view'] ?? '');
        $file = (string) ($action['file'] ?? '');
        $assert($actionId !== '' && isset($views[$viewId]), $slug . ': acción ' . $actionId . ' apunta a una vista declarada');
        $assert($file !== '' && is_file($modulePath . '/actions/' . $file), $slug . ': acción ' . $actionId . ' tiene endpoint implementado');
        if ($file !== '') {
            $declaredActionFiles[$file] = true;
        }
    }

    foreach (glob($modulePath . '/actions/*.php') ?: [] as $actionPath) {
        $actionFile = basename($actionPath);
        if ($actionFile === '_guard.php') {
            continue;
        }
        $assert(isset($declaredActionFiles[$actionFile]), $slug . ': action física ' . $actionFile . ' está declarada en el manifiesto');
        $actionSource = file_get_contents($actionPath) ?: '';
        $guardRequirePosition = strpos($actionSource, "require_once __DIR__ . '/_guard.php'");
        $domainLibPosition = strpos($actionSource, "require_once __DIR__ . '/../lib.php'");
        $assert(
            $guardRequirePosition !== false && ($domainLibPosition === false || $guardRequirePosition < $domainLibPosition),
            $slug . ': ' . $actionFile . ' ejecuta el guard antes de cargar lógica de dominio'
        );
    }

    $guardSource = file_get_contents($modulePath . '/actions/_guard.php') ?: '';
    $assert(
        str_contains($guardSource, "!defined('ROUTER_MODULE_CONTEXT') || ROUTER_MODULE_CONTEXT !== true"),
        $slug . ': el guard rechaza ejecución fuera del dispatcher autorizado'
    );

    foreach (glob($modulePath . '/views/*.php') ?: [] as $viewPath) {
        $viewSource = file_get_contents($viewPath) ?: '';
        $assert(
            !preg_match('~(?:href|action|hx-(?:get|post))=["\\\'][^"\\\']*modules/' . preg_quote($slug, '~') . '/actions/~', $viewSource),
            $slug . ': ' . basename($viewPath) . ' no enlaza actions físicas'
        );
    }

    $declaredMountFiles = [];
    foreach (($manifest['mounts'] ?? []) as $mount) {
        if (is_array($mount) && trim((string) ($mount['file'] ?? '')) !== '') {
            $declaredMountFiles[(string) $mount['file']] = true;
        }
    }
    foreach (glob($modulePath . '/mounts/*.php') ?: [] as $mountPath) {
        $mountFile = basename($mountPath);
        $assert(isset($declaredMountFiles[$mountFile]), $slug . ': mount físico ' . $mountFile . ' está declarado en el manifiesto');
    }
}

$routerSource = file_get_contents($root . '/router.php') ?: '';
$dockerfileSource = file_get_contents($root . '/Dockerfile') ?: '';
$assert(
    str_contains($routerSource, "define('ROUTER_MODULE_CONTEXT', true)"),
    'El router marca el contexto antes de despachar actions modulares'
);
$assert(
    str_contains($dockerfileSource, 'COPY docker/nginx/55-deny-direct-modules.conf /etc/nginx/server-opts.d/55-deny-direct-modules.conf'),
    'La imagen Docker instala el bloqueo Nginx de rutas físicas de módulos'
);

$matrixPath = $root . '/docs/architecture/ERP_CAPABILITY_MATRIX.md';
$assert(is_file($matrixPath), 'Existe la matriz de aceptación ERP');

$erpApiResource = $root . '/api/resources/ErpLogisticsResource.php';
$apiIndex = file_get_contents($root . '/api/index.php') ?: '';
$apiConfigView = file_get_contents($root . '/views/configuracion_api.php') ?: '';
$assert(is_file($erpApiResource), 'Existe el recurso de API de lectura ERP');

$erpApiSource = is_file($erpApiResource) ? (file_get_contents($erpApiResource) ?: '') : '';
$assert(
    str_contains($erpApiSource, "Auth::requireScope(\$this->apiKey, 'erp:read')"),
    'La API ERP exige el scope específico erp:read'
);
$assert(
    str_contains($apiIndex, 'ErpLogisticsResource')
    && str_contains($apiIndex, "'/erp/{resource}'")
    && str_contains($apiIndex, "'GET'"),
    'La ruta ERP pública sólo expone la consulta GET'
);
$assert(
    str_contains($apiConfigView, "'erp:read'"),
    'El scope erp:read está disponible al crear o editar claves API'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
