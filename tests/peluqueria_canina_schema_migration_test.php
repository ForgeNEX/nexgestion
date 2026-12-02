<?php
declare(strict_types=1);

$root = dirname(__DIR__);
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "peluqueria_canina_schema_migration_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

require_once $root . '/config.php';
require_once $root . '/src/Modulos/GestorModulos.php';

$assertions = 0;
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$assertions, &$failures): void {
    $assertions++;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE peluqueria_canina_perros (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cliente_id INTEGER NOT NULL,
    nombre TEXT NOT NULL,
    tipo_pelo TEXT,
    alergias TEXT,
    tamano TEXT DEFAULT \'mediano\',
    preferencias TEXT,
    productos_recomendados TEXT,
    en_peluqueria INTEGER DEFAULT 0,
    estado TEXT DEFAULT \'espera\',
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)');
$pdo->exec('CREATE TABLE peluqueria_canina_productos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    descripcion TEXT,
    precio REAL DEFAULT 0,
    activo INTEGER DEFAULT 1,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)');
$pdo->exec('CREATE TABLE peluqueria_canina_perro_productos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    perro_id INTEGER NOT NULL,
    producto_id INTEGER NOT NULL,
    notas TEXT,
    aplicado_por INTEGER,
    aplicado_at DATETIME DEFAULT CURRENT_TIMESTAMP
)');

$manager = new App\Modulos\GestorModulos($pdo, $root);
$runMigrations = new ReflectionMethod($manager, 'ejecutarMigracionesModulo');
$runMigrations->setAccessible(true);
$manifest = ['path' => $root . '/modules/peluqueria_canina'];
$runMigrations->invoke($manager, 'peluqueria_canina', $manifest);
$runMigrations->invoke($manager, 'peluqueria_canina', $manifest);

$columns = array_column($pdo->query('PRAGMA table_info(peluqueria_canina_perros)')->fetchAll(PDO::FETCH_ASSOC), 'name');
$indexes = array_column($pdo->query('PRAGMA index_list(peluqueria_canina_perros)')->fetchAll(PDO::FETCH_ASSOC), 'name');
$productIndexes = array_column($pdo->query('PRAGMA index_list(peluqueria_canina_productos)')->fetchAll(PDO::FETCH_ASSOC), 'name');

$assert(in_array('public_token', $columns, true), 'La migración añade public_token a instalaciones heredadas');
$assert(in_array('idx_pc_perros_cliente', $indexes, true), 'La migración crea el índice de cliente');
$assert(in_array('idx_pc_perros_shop', $indexes, true), 'La migración crea el índice operativo de recepción');
$assert(in_array('uk_pc_perros_public_token', $indexes, true), 'La migración crea el índice único del token público');
$assert(in_array('idx_pc_productos_activo', $productIndexes, true), 'La migración crea el índice del catálogo activo');
$assert(
    (int) $pdo->query("SELECT COUNT(*) FROM module_schema_migrations WHERE module_slug = 'peluqueria_canina' AND status = 'applied'")->fetchColumn() === 1,
    'La migración queda registrada una sola vez tras reintento idempotente'
);

echo PHP_EOL . 'Assertions: ' . $assertions . PHP_EOL;
echo 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
