<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/src/Fichador/actions/_schema.php';

if (!function_exists('app_env')) {
    function app_env(string $key, mixed $default = null): mixed
    {
        return $default;
    }
}

$root = dirname(__DIR__);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$manager = new App\Modulos\GestorModulos($pdo, $root);
$method = new ReflectionMethod($manager, 'obtenerManifiestosCore');
$manifest = $method->invoke($manager)['fichador'] ?? null;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$assert(is_array($manifest) && ($manifest['is_core'] ?? false) === true, 'Fichador debe figurar como core.');
$assert(($manifest['enabled_by_default'] ?? false) === true, 'Fichador debe activarse al iniciar el stack.');
$assert(
    array_column($manifest['views'] ?? [], 'id') === ['fichador_panel', 'fichador_turnos', 'fichador_reportes', 'fichador_exportar', 'fichador_admin'],
    'Las rutas web históricas deben permanecer.'
);
$assert(is_file((string) ($manifest['staff_mobile']['adapter_path'] ?? '')), 'La API staff debe apuntar al core.');
$assert(
    ($manifest['public_endpoints'][0]['file'] ?? '') === 'src/Fichador/public/kiosco.php',
    'El alias público debe resolver el archivo incluido en el build del core.'
);
$assert(!is_dir($root . '/modules/fichador'), 'No debe quedar una segunda copia externa de Fichador.');

$migration = file_get_contents($root . '/db/migrations/sqlite/20260924_000001_fichador_core.sql');
$assert(is_string($migration) && $migration !== '', 'Falta la migración core.');
$pdo->exec($migration);
fichador_ensure_schema($pdo);
$tableCount = (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name LIKE 'time_clock_%'")->fetchColumn();
$assert($tableCount === 10, 'El esquema inicial debe incluir las tablas de jornada y el resumen mensual.');

echo "Fichador core contract assertions passed.\n";
