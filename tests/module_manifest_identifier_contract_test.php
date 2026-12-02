<?php
/**
 * Contrato del identificador de manifiesto: manifiesto, enrutador, sembrado de
 * permisos y validador tienen que aplicar EXACTAMENTE el mismo criterio.
 *
 * El desacuerdo que cubre esta prueba tenia consecuencia en produccion: un id de
 * vista con digitos (`gob360_clientes`, `oftaexp_explora1`) pasaba el manifiesto
 * y el validador, entraba en el menu, y `router.php` lo rechazaba con HTTP 400
 * en cada peticion; su clave de permiso nunca recibia fila en
 * `module_group_permissions`, asi que quedaba denegada para siempre a cualquier
 * grupo no administrador. No se veia en desarrollo porque el grupo
 * administrador cortocircuita `tienePermiso()` antes de mirar la tabla.
 */

declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

require_once $baseDir . '/src/Modulos/GestorModulos.php';

use App\Modulos\GestorModulos;

// ---------------------------------------------------------------------------
// 1. Un unico criterio, en un unico sitio.
// ---------------------------------------------------------------------------

$idPattern = GestorModulos::PATRON_IDENTIFICADOR;
$keyPattern = GestorModulos::PATRON_CLAVE_PERMISO;

$assert(preg_match($idPattern, 'gob360_clientes') === 1, 'El patron canonico acepta `gob360_clientes`.');
$assert(preg_match($idPattern, 'oftaexp_explora1') === 1, 'El patron canonico acepta `oftaexp_explora1`.');
$assert(preg_match($keyPattern, 'gob360_clientes.editar') === 1, 'El patron de clave de permiso acepta `gob360_clientes.editar`.');

// Lo que el patron sigue prohibiendo es exactamente lo que hace falta para un
// Directory Traversal. Ensanchar a digitos no abre ninguna via nueva.
foreach (['../config', 'a/b', 'a\\b', 'a.b', 'a b', "a\0b", 'A', 'a-b'] as $hostile) {
    $assert(preg_match($idPattern, $hostile) === 0, 'El patron canonico rechaza ' . var_export($hostile, true) . '.');
}

// La regresion concreta: el criterio antiguo rechazaba un id legitimo.
$assert(preg_match('/^[a-z_]+$/', 'oftaexp_explora1') === 0, 'El criterio estricto anterior rechazaba `oftaexp_explora1`: ese era el 400.');
$assert(preg_match('/^[a-z_]+\.[a-z_]+$/', 'gob360_clientes.editar') === 0, 'El criterio estricto anterior rechazaba `gob360_clientes.editar`: por eso nunca recibia fila.');

$routerSource = (string) file_get_contents($baseDir . '/router.php');
$adminSource = (string) file_get_contents($baseDir . '/admin.php');
$registrySource = (string) file_get_contents($baseDir . '/src/Modulos/GestorModulos.php');
$validatorSource = (string) file_get_contents($baseDir . '/scripts/validate_module_manifests.php');

$assert(
    str_contains($routerSource, 'preg_match(\\App\\Modulos\\GestorModulos::PATRON_IDENTIFICADOR, $view)'),
    'router.php filtra el parametro `view` con la constante canonica, no con un literal propio.'
);
$assert(
    str_contains($adminSource, 'preg_match(\\App\\Modulos\\GestorModulos::PATRON_IDENTIFICADOR, $requested_view)'),
    'admin.php resuelve el enlace directo con la misma constante que router.php.'
);
$assert(
    preg_match('/\'\/\^\[a-z_\]\+\$\/\'/', $registrySource) === 0
    && preg_match('/\'\/\^\[a-z_\]\+\\\\\.\[a-z_\]\+\$\/\'/', $registrySource) === 0,
    'No queda ningun criterio estricto suelto en GestorModulos.php.'
);
$assert(
    str_contains($validatorSource, 'GestorModulos::PATRON_IDENTIFICADOR')
    && str_contains($validatorSource, 'GestorModulos::PATRON_CLAVE_PERMISO'),
    'El validador lee los patrones del runtime en vez de reescribirlos.'
);

// ---------------------------------------------------------------------------
// 2. Fixture de modulo externo con digitos, en un rootPath temporal.
// ---------------------------------------------------------------------------

$tmpRoot = sys_get_temp_dir() . '/nex_manifest_id_' . bin2hex(random_bytes(6));
$moduleDir = $tmpRoot . '/modules/mod9_demo';
foreach (['views', 'actions', 'mounts'] as $sub) {
    mkdir($moduleDir . '/' . $sub, 0777, true);
}
file_put_contents($moduleDir . '/views/panel1.php', "<?php // fixture\n");
file_put_contents($moduleDir . '/views/detail.php', "<?php // fixture\n");
file_put_contents($moduleDir . '/actions/guardar.php', "<?php // fixture\n");
file_put_contents($moduleDir . '/mounts/sidebar.php', "<?php // fixture\n");

$fixtureManifest = [
    'slug' => 'mod9_demo',
    'name' => 'Modulo 9 demo',
    'version' => '1.0.0',
    'views' => [
        ['id' => 'mod9_panel1', 'title' => 'Panel 1', 'file' => 'panel1.php', 'menu' => true, 'permissions' => ['ver', 'editar']],
        ['id' => 'mod9_detail', 'title' => 'Detalle', 'file' => 'detail.php', 'menu' => false, 'parent_view' => 'mod9_panel1', 'permissions' => ['ver']],
    ],
    'actions' => [
        ['id' => 'mod9_guardar', 'view' => 'mod9_panel1', 'file' => 'guardar.php', 'permission' => 'mod9_panel1.editar', 'methods' => ['POST']],
    ],
    'mounts' => [
        ['id' => 'mod9_sidebar', 'point' => 'sidebar.main', 'file' => 'sidebar.php', 'permission' => 'mod9_panel1.ver'],
    ],
];
file_put_contents($moduleDir . '/manifest.json', json_encode($fixtureManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

$cleanup = static function (string $dir) use (&$cleanup): void {
    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $entry;
        is_dir($path) ? $cleanup($path) : @unlink($path);
    }
    @rmdir($dir);
};

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo '[SKIP] Sin driver sqlite: no se pueden ejercitar resolucion de vista ni sembrado.' . PHP_EOL;
    $cleanup($tmpRoot);
    exit($failures === 0 ? 0 : 1);
}

require_once $baseDir . '/config.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER)');
$pdo->exec('CREATE TABLE modules (slug TEXT PRIMARY KEY, name TEXT, description TEXT, version TEXT, is_core INTEGER, enabled INTEGER, installed INTEGER, metadata TEXT)');
$pdo->exec('CREATE TABLE module_group_access (module_slug TEXT NOT NULL, group_id INTEGER NOT NULL, can_access INTEGER NOT NULL, created_at TEXT, updated_at TEXT, UNIQUE(module_slug, group_id))');
$pdo->exec('CREATE TABLE module_group_permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, module_slug TEXT NOT NULL, group_id INTEGER NOT NULL, permission_key TEXT NOT NULL, is_allowed INTEGER NOT NULL, created_at TEXT, updated_at TEXT, UNIQUE(module_slug, group_id, permission_key))');
$pdo->exec("INSERT INTO groups (name) VALUES ('Administrador'), ('Consulta')");
$adminGroupId = 1;
$plainGroupId = 2; // Grupo NO administrador: aqui si se mira la tabla.
$pdo->exec("INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed) VALUES ('crm_core', 1, 'grupos.editar', 1)");

$gestor = new GestorModulos($pdo, $tmpRoot);

// 2.a El manifiesto con digitos se normaliza y la vista resuelve.
$normalizar = new ReflectionMethod($gestor, 'normalizarManifestExterno');
$normalizar->setAccessible(true);
$normalizado = $normalizar->invoke($gestor, $fixtureManifest, $moduleDir);

$assert(is_array($normalizado), 'El gestor normaliza un manifiesto cuyo id de vista lleva digitos.');
$viewIds = array_column(is_array($normalizado) ? ($normalizado['views'] ?? []) : [], 'id');
$assert(in_array('mod9_panel1', $viewIds, true), 'La vista `mod9_panel1` sobrevive a la normalizacion.');
$actionKeys = array_column(is_array($normalizado) ? ($normalizado['actions'] ?? []) : [], 'permission');
$assert(in_array('mod9_panel1.editar', $actionKeys, true), 'La accion con clave `mod9_panel1.editar` sobrevive a la normalizacion.');
$assert(count(is_array($normalizado) ? ($normalizado['mounts'] ?? []) : []) === 1, 'El montaje con permiso `mod9_panel1.ver` sobrevive a la normalizacion.');
$normalizedDetail = array_values(array_filter($normalizado['views'] ?? [], static fn (array $view): bool => ($view['id'] ?? '') === 'mod9_detail'))[0] ?? [];
$assert(($normalizedDetail['parent_view'] ?? '') === 'mod9_panel1', 'Una vista externa conserva su parent_view declarado para la navegación contextual.');

// 2.b La guarda que aplica router.php sobre `view` deja pasar ese mismo id.
$assert(preg_match($idPattern, 'mod9_panel1') === 1, 'La guarda de `router.php` resuelve `mod9_panel1` en vez de devolver 400.');

// ---------------------------------------------------------------------------
// 3. La clave con digitos recibe fila y deja de estar denegada.
// ---------------------------------------------------------------------------

$claves = new ReflectionMethod($gestor, 'obtenerPermissionKeysDeManifest');
$claves->setAccessible(true);
$keys = $claves->invoke($gestor, $normalizado);

$assert(in_array('mod9_panel1.ver', $keys, true), 'El sembrado incluye `mod9_panel1.ver` (derivada de views[].permissions).');
$assert(in_array('mod9_panel1.editar', $keys, true), 'El sembrado incluye `mod9_panel1.editar` (clave de accion con digitos).');

$sembrar = new ReflectionMethod($gestor, 'sincronizarPermisosGrupo');
$sembrar->setAccessible(true);
$sembrar->invoke($gestor, ['mod9_demo' => $normalizado]);

$fila = $pdo->prepare('SELECT is_allowed FROM module_group_permissions WHERE module_slug = :s AND group_id = :g AND permission_key = :k');
$fila->execute([':s' => 'mod9_demo', ':g' => $plainGroupId, ':k' => 'mod9_panel1.editar']);
$valor = $fila->fetchColumn();

$assert($valor !== false, 'El grupo no administrador recibe fila para `mod9_panel1.editar`: la clave existe y es concedible.');
$assert((int) $valor === 0, 'La fila nace denegada, como cualquier permiso sembrado por defecto.');

$assert(
    $gestor->tienePermiso('mod9_demo', 'mod9_panel1.editar', $plainGroupId) === false,
    'Con la fila a 0 el grupo no administrador no tiene el permiso.'
);

$pdo->prepare('UPDATE module_group_permissions SET is_allowed = 1 WHERE module_slug = :s AND group_id = :g AND permission_key = :k')
    ->execute([':s' => 'mod9_demo', ':g' => $plainGroupId, ':k' => 'mod9_panel1.editar']);

$gestorFresco = new GestorModulos($pdo, $tmpRoot);
$assert(
    $gestorFresco->tienePermiso('mod9_demo', 'mod9_panel1.editar', $plainGroupId) === true,
    'Concedida la fila, el grupo NO administrador obtiene `mod9_panel1.editar`: deja de estar denegada para siempre.'
);

// El administrador cortocircuita antes de mirar la tabla: por eso el fallo era
// invisible en desarrollo.
$assert(
    $gestorFresco->tienePermiso('mod9_demo', 'clave_que_no_existe.jamas', $adminGroupId) === true,
    'El grupo administrador concede sin consultar la tabla: ahi el fallo no se ve.'
);

// ---------------------------------------------------------------------------
// 4. El validador se pone rojo con lo que el runtime rechaza.
// ---------------------------------------------------------------------------

$validator = $baseDir . '/scripts/validate_module_manifests.php';
$ejecutar = static function (string $modulesDir) use ($validator): array {
    $output = [];
    $status = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($validator) . ' ' . escapeshellarg($modulesDir) . ' 2>&1', $output, $status);
    return [$status, implode("\n", $output)];
};

[$status, $salida] = $ejecutar($tmpRoot . '/modules');
$assert($status === 0, 'El validador acepta el modulo con digitos: es exactamente lo que el runtime resuelve.');

// 4.a permissions vacio descarta la vista, y sin ninguna vista valida el modulo
//     entero desaparece del CRM sin una sola llamada a error_log.
$mudo = $tmpRoot . '/mudo/modules/mod_mudo';
mkdir($mudo . '/views', 0777, true);
file_put_contents($mudo . '/views/panel.php', "<?php // fixture\n");
file_put_contents($mudo . '/manifest.json', json_encode([
    'slug' => 'mod_mudo',
    'name' => 'Modulo mudo',
    'views' => [['id' => 'mudo_panel', 'title' => 'Panel', 'file' => 'panel.php', 'permissions' => []]],
], JSON_PRETTY_PRINT));

[$status, $salida] = $ejecutar($tmpRoot . '/mudo/modules');
$assert($status !== 0, 'El validador rechaza una vista con permissions[] vacio: el runtime la descartaba en silencio.');
$assert(str_contains($salida, 'desaparece del CRM'), 'El validador nombra la consecuencia: el modulo entero desaparece del CRM sin traza.');

// 4.b Un token de permiso que el runtime descarta silenciosamente.
$token = $tmpRoot . '/token/modules/mod_token';
mkdir($token . '/views', 0777, true);
file_put_contents($token . '/views/panel.php', "<?php // fixture\n");
file_put_contents($token . '/manifest.json', json_encode([
    'slug' => 'mod_token',
    'name' => 'Modulo token',
    'views' => [['id' => 'token_panel', 'title' => 'Panel', 'file' => 'panel.php', 'permissions' => ['ver', 'nivel-alto']]],
], JSON_PRETTY_PRINT));

[$status, $salida] = $ejecutar($tmpRoot . '/token/modules');
$assert($status !== 0, 'El validador rechaza un token de permiso que `normalizarPermisos()` tira sin avisar.');

// 4.c Un montaje que el runtime descarta por permiso mal formado.
$montaje = $tmpRoot . '/montaje/modules/mod_montaje';
mkdir($montaje . '/views', 0777, true);
mkdir($montaje . '/mounts', 0777, true);
file_put_contents($montaje . '/views/panel.php', "<?php // fixture\n");
file_put_contents($montaje . '/mounts/side.php', "<?php // fixture\n");
file_put_contents($montaje . '/manifest.json', json_encode([
    'slug' => 'mod_montaje',
    'name' => 'Modulo montaje',
    'views' => [['id' => 'montaje_panel', 'title' => 'Panel', 'file' => 'panel.php', 'permissions' => ['ver']]],
    'mounts' => [['id' => 'montaje_side', 'point' => 'sidebar.main', 'file' => 'side.php', 'permission' => 'sin_punto']],
], JSON_PRETTY_PRINT));

[$status, $salida] = $ejecutar($tmpRoot . '/montaje/modules');
$assert($status !== 0, 'El validador rechaza un montaje cuyo permiso el runtime descarta en silencio.');

// 4.d clickup_show es un no-op en un modulo externo: se avisa sin romper.
$clickup = $tmpRoot . '/clickup/modules/mod_clickup';
mkdir($clickup . '/views', 0777, true);
file_put_contents($clickup . '/views/panel.php', "<?php // fixture\n");
file_put_contents($clickup . '/manifest.json', json_encode([
    'slug' => 'mod_clickup',
    'name' => 'Modulo clickup',
    'views' => [['id' => 'clickup_panel', 'title' => 'Panel', 'file' => 'panel.php', 'menu' => true, 'permissions' => ['ver']]],
    'clickup_show' => ['links' => [['view' => 'clickup_panel', 'label' => 'Panel']]],
], JSON_PRETTY_PRINT));

[$status, $salida] = $ejecutar($tmpRoot . '/clickup/modules');
$assert($status === 0, 'clickup_show no rompe el validador: no es un rechazo del runtime, es un no-op.');
$assert(str_contains($salida, 'clickup_show es un no-op'), 'El validador avisa de que clickup_show no viaja al manifiesto normalizado.');

$cleanup($tmpRoot);

echo PHP_EOL . ($failures === 0
    ? 'Contrato de identificador de manifiesto: OK.'
    : "Contrato de identificador de manifiesto: {$failures} fallo(s).") . PHP_EOL;

exit($failures === 0 ? 0 : 1);
