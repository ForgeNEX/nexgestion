<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$vendor = $root . '/assets/vendor/three';
$assert(is_file($vendor . '/build/three.module.js'), 'El core conserva el build ESM local de Three.js.');
$assert(is_file($vendor . '/build/three.core.js'), 'El core conserva el build base local de Three.js.');
$assert(is_file($vendor . '/examples/jsm/controls/OrbitControls.js'), 'El core conserva OrbitControls.');
$assert(is_file($vendor . '/examples/jsm/loaders/GLTFLoader.js'), 'El core conserva GLTFLoader.');
$assert(!is_dir($root . '/modules/taller_reparaciones/assets/vendor/three'), 'Taller no tiene un vendor Three.js propio.');

$adapter = (string) file_get_contents($root . '/assets/js/core-three.js');
foreach ([
    "const version = '0.185.1'",
    "import('../vendor/three/build/three.module.js')",
    "import('../vendor/three/examples/jsm/controls/OrbitControls.js')",
    "import('../vendor/three/examples/jsm/loaders/GLTFLoader.js')",
    'window.CoreThree = { version, load }',
] as $needle) {
    $assert(str_contains($adapter, $needle), 'core-three.js expone el contrato compartido: ' . $needle);
}

$loader = (string) file_get_contents($root . '/assets/js/core-asset-loader.js');
$assert(str_contains($loader, "three: { scripts: ['assets/js/core-three.js?v=1'] }"), 'CRMAssetLoader registra el asset Three.js compartido.');
$assert(str_contains($loader, "name === 'three'"), 'CRMAssetLoader valida la API CoreThree.');

$renderer = (string) file_get_contents($root . '/modules/taller_reparaciones/assets/js/vehicle_3d.js');
$assert(str_contains($renderer, "getContext('2d')"), 'El renderer del módulo usa Canvas 2D para el blueprint.');
$assert(str_contains($renderer, 'window.TallerVehiculo3D'), 'El renderer del módulo expone el contrato local del blueprint.');
$assert(!str_contains($renderer, "../vendor/three/"), 'El renderer del módulo no importa Three.js desde modules/.');

$bundle = (string) file_get_contents($root . '/modules/taller_reparaciones/assets/js/vehicle_3d.bundle.js');
$assert(!str_contains($bundle, 'Three.js Authors'), 'El bundle del renderer no embebe el vendor Three.js.');

echo "Core Three asset contract tests passed\n";
