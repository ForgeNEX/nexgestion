<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = file_get_contents($root . '/modules/inventario/views/escanear.php');
$manifest = json_decode((string) file_get_contents($root . '/modules/inventario/manifest.json'), true);
$movement = file_get_contents($root . '/modules/inventario/actions/scan_movimiento.php');
$product = file_get_contents($root . '/modules/inventario/actions/scan_producto_create.php');
$lookup = file_get_contents($root . '/modules/inventario/actions/scan_lookup.php');

if (!is_string($view) || !is_array($manifest) || !is_string($movement) || !is_string($product) || !is_string($lookup)) {
    fwrite(STDERR, "No se pudieron leer los contratos del escáner de inventario.\n");
    exit(1);
}

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if ($condition) {
        echo "[PASS] {$message}\n";
        return;
    }
    $failures++;
    fwrite(STDERR, "[FAIL] {$message}\n");
};

$actions = [];
foreach ($manifest['actions'] ?? [] as $action) {
    if (($action['view'] ?? '') === 'inventario_escanear') {
        $actions[$action['id']] = $action;
    }
}
$assert(($actions['scan_lookup']['permission'] ?? '') === 'inventario_escanear.ver'
    && ($actions['scan_lookup']['methods'] ?? []) === ['GET']
    && str_contains($lookup, "['inventario_escanear.ver'], ['GET']"),
    'La búsqueda sigue siendo GET y exige inventario_escanear.ver en manifest y handler.');
$assert(($actions['scan_movimiento']['permission'] ?? '') === 'inventario_escanear.editar'
    && ($actions['scan_movimiento']['methods'] ?? []) === ['POST']
    && str_contains($movement, "['inventario_escanear.editar'], ['POST']"),
    'El registro sigue siendo POST y exige inventario_escanear.editar en manifest y handler.');
$assert(($actions['scan_producto_create']['permission'] ?? '') === 'inventario_escanear.editar'
    && ($actions['scan_producto_create']['methods'] ?? []) === ['POST']
    && str_contains($product, "['inventario_escanear.editar'], ['POST']"),
    'El alta rápida conserva POST y el permiso de edición en manifest y handler.');

$assert(str_contains($view, "tienePermiso('inventario', 'inventario_escanear.editar'")
    && str_contains($view, 'data-scan-can-edit=')
    && str_contains($view, 'if (!c.canEdit || !prod || !c.modo'),
    'La vista calcula y vuelve a comprobar el permiso antes de exponer mutaciones.');
$assert(!str_contains($view, 'document.addEventListener(')
    && !str_contains($view, 'document.body.addEventListener(')
    && !str_contains($view, 'window.__invScanDelegated'),
    'Los listeners del fragmento no quedan instalados globalmente tras los swaps.');
$assert(str_contains($view, "root.addEventListener('htmx:beforeCleanupElement'")
    && str_contains($view, 'window.CorePines.mountModals(root)')
    && str_contains($view, "ui_selectable_classes('tab')"),
    'La cámara, las pestañas y el modal siguen los contratos de ciclo de vida y UI del core.');
$assert(str_contains($view, 'producto_id:')
    && str_contains($view, 'sesion_escaneo:')
    && str_contains($view, 'pedido_id:')
    && str_contains($view, 'new FormData(form)'),
    'Los payloads de movimiento y alta rápida mantienen sus nombres de campo.');

if ($failures > 0) {
    fwrite(STDERR, "Failures: {$failures}\n");
    exit(1);
}

echo "inventario_escanear_contract_test: OK\n";
