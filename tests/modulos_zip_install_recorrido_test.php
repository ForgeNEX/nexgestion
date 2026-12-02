<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

/**
 * Recorrido real de instalacion de modulos por ZIP.
 *
 * `modulos_zip_lifecycle_test.php` solo lee el fuente como texto: pasaria
 * aunque el camino no instalase nada. Esta prueba instala ZIPs de verdad
 * contra un arbol espejo y comprueba EL MENSAJE que recibe el usuario.
 *
 * El arbol espejo es obligatorio: `sincronizar()` escribe dispatchers publicos
 * bajo su `rootPath` y purga los que sobran, de modo que apuntar el gestor a la
 * raiz del repositorio borra modulos versionados.
 */

declare(strict_types=1);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "modulos_zip_install_recorrido_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}
if (!class_exists('ZipArchive')) {
    echo "modulos_zip_install_recorrido_test: SKIPPED (ZipArchive no disponible)\n";
    exit(0);
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

if (!function_exists('app_env')) {
    function app_env(string $key, $default = null)
    {
        return $GLOBALS['__zip_test_env'][$key] ?? $default;
    }
}
$GLOBALS['__zip_test_env'] = ['MODULES_CUSTOM_PATH' => 'modules_custom'];

use App\Modulos\GestorModulos;

$fallos = [];
$comprobaciones = 0;

function comprobar(string $titulo, bool $condicion, string $detalle = ''): void
{
    global $fallos, $comprobaciones;
    $comprobaciones++;
    if (!$condicion) {
        $fallos[] = $titulo . ($detalle !== '' ? ' -> ' . $detalle : '');
    }
}

function borrarArbol(string $ruta): void
{
    if (is_link($ruta) || (!is_dir($ruta) && file_exists($ruta))) {
        @unlink($ruta);
        return;
    }
    if (!is_dir($ruta)) {
        return;
    }
    foreach (scandir($ruta) ?: [] as $entrada) {
        if ($entrada === '.' || $entrada === '..') {
            continue;
        }
        borrarArbol($ruta . DIRECTORY_SEPARATOR . $entrada);
    }
    @rmdir($ruta);
}

/** Arbol espejo aislado: nunca la raiz del repositorio. */
function nuevoEspejo(): string
{
    $root = sys_get_temp_dir() . '/nex_zip_recorrido_' . bin2hex(random_bytes(6));
    mkdir($root . '/modules', 0775, true);
    mkdir($root . '/modules_custom', 0775, true);
    return $root;
}

function nuevaPdo(): PDO
{
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, description TEXT)');
    $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER)');
    $pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT)');
    $pdo->exec('CREATE TABLE modules (slug TEXT PRIMARY KEY, name TEXT NOT NULL, description TEXT, version TEXT NOT NULL DEFAULT \'1.0.0\', is_core INTEGER NOT NULL DEFAULT 0, installed INTEGER NOT NULL DEFAULT 1, enabled INTEGER NOT NULL DEFAULT 0, metadata TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE module_group_access (id INTEGER PRIMARY KEY AUTOINCREMENT, module_slug TEXT NOT NULL, group_id INTEGER NOT NULL, can_access INTEGER NOT NULL DEFAULT 1, created_at DATETIME, updated_at DATETIME, UNIQUE (module_slug, group_id))');
    $pdo->exec('CREATE TABLE module_group_permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, module_slug TEXT NOT NULL, group_id INTEGER NOT NULL, permission_key TEXT NOT NULL, is_allowed INTEGER NOT NULL DEFAULT 1, created_at DATETIME, updated_at DATETIME, UNIQUE (module_slug, group_id, permission_key))');
    $pdo->exec('CREATE TABLE public_route_aliases (id INTEGER PRIMARY KEY AUTOINCREMENT, module_slug TEXT NOT NULL, endpoint_id TEXT NOT NULL, title TEXT NOT NULL, target_file TEXT NOT NULL, methods TEXT NOT NULL DEFAULT \'GET\', alias_path TEXT NOT NULL UNIQUE, is_enabled INTEGER NOT NULL DEFAULT 1, is_iframe_enabled INTEGER NOT NULL DEFAULT 1, iframe_height INTEGER NOT NULL DEFAULT 820, created_at DATETIME, updated_at DATETIME, UNIQUE (module_slug, endpoint_id))');
    $pdo->exec("INSERT INTO groups (name) VALUES ('Administrador'), ('Consulta')");
    return $pdo;
}

function manifiesto(array $override = []): array
{
    return array_merge([
        'slug' => 'demo_taller',
        'name' => 'Demo Taller',
        'description' => 'Modulo de prueba',
        'version' => '1.0.0',
        'views' => [[
            'id' => 'demo_panel',
            'title' => 'Panel',
            'file' => 'panel.php',
            'menu' => true,
            'permissions' => ['ver' => 'Ver panel'],
        ]],
        'actions' => [[
            'id' => 'guardar',
            'view' => 'demo_panel',
            'file' => 'guardar.php',
            'permission' => 'demo_panel.crear',
            'methods' => ['POST'],
        ]],
    ], $override);
}

/** @param array<string,string> $extra */
function ficheros(array $manifiesto, array $extra = []): array
{
    $carpeta = (string) ($manifiesto['slug'] ?? 'modulo');
    return array_merge([
        $carpeta . '/manifest.json' => json_encode($manifiesto, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        $carpeta . '/views/panel.php' => "<?php // vista de prueba\n",
        $carpeta . '/actions/guardar.php' => "<?php // accion de prueba\n",
    ], $extra);
}

/**
 * Escribe un modulo ya desplegado en disco, sin pasar por el ZIP. Es el otro
 * camino del recorrido: lo que el CARGADOR acepta al sincronizar.
 *
 * @param array<string,mixed> $manifiesto
 */
function escribirModuloEnDisco(string $basePath, array $manifiesto): string
{
    $carpeta = $basePath . '/' . (string) ($manifiesto['slug'] ?? 'modulo');
    mkdir($carpeta . '/views', 0775, true);
    mkdir($carpeta . '/actions', 0775, true);
    file_put_contents($carpeta . '/manifest.json', json_encode($manifiesto, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    file_put_contents($carpeta . '/views/panel.php', "<?php // vista de prueba\n");
    file_put_contents($carpeta . '/actions/guardar.php', "<?php // accion de prueba\n");
    return $carpeta;
}

/**
 * Que copia sirve el CRM para ese slug: la fila que deja `sincronizar()` con
 * la ruta real del manifiesto elegido. Sin esto una prueba de mensaje pasaria
 * aunque el CRM siguiera sirviendo la copia equivocada, que es justo el
 * defecto.
 *
 * @return array<string,mixed>
 */
function moduloServido(PDO $pdo, string $slug): array
{
    $fila = $pdo->query('SELECT * FROM modules WHERE slug = ' . $pdo->quote($slug))->fetch(PDO::FETCH_ASSOC);
    if (!is_array($fila)) {
        return [];
    }
    $metadata = json_decode((string) ($fila['metadata'] ?? ''), true);
    $fila['__path'] = is_array($metadata) ? (string) ($metadata['path'] ?? '') : '';
    $fila['__actions'] = is_array($metadata) && is_array($metadata['actions'] ?? null) ? $metadata['actions'] : [];
    return $fila;
}

/** @param array<string,string> $contenidos */
function crearZip(string $destino, array $contenidos): string
{
    @unlink($destino);
    $zip = new ZipArchive();
    if ($zip->open($destino, ZipArchive::CREATE) !== true) {
        throw new RuntimeException('No se pudo crear el ZIP de prueba.');
    }
    foreach ($contenidos as $ruta => $contenido) {
        $zip->addFromString($ruta, $contenido);
    }
    $zip->close();
    return $destino;
}

$tmp = sys_get_temp_dir() . '/nex_zip_recorrido_fixtures_' . bin2hex(random_bytes(6));
mkdir($tmp, 0775, true);

/**
 * Instala un ZIP reproduciendo el estado real de una peticion web: el gestor
 * YA sincronizo antes de que se despache la accion (router.php llama a
 * obtenerVista() en cada peticion autenticada). Ese detalle es justamente el
 * que rompia la instalacion, asi que la prueba no puede omitirlo.
 *
 * @return array<string,mixed>
 */
function instalarComoEnLaWeb(string $root, string $zipPath, ?PDO &$pdo = null): array
{
    $pdo = nuevaPdo();
    $gestor = new GestorModulos($pdo, $root);
    $gestor->sincronizar();
    return $gestor->instalarModuloDesdeZipPath($zipPath);
}

/**
 * Sincroniza un arbol ya desplegado, sin ZIP: devuelve lo que el CARGADOR deja
 * en la tabla `modules`.
 *
 * @return array<string,mixed>
 */
function sincronizarComoEnLaWeb(string $root, string $slug): array
{
    $pdo = nuevaPdo();
    $gestor = new GestorModulos($pdo, $root);
    $gestor->sincronizar();
    return moduloServido($pdo, $slug);
}

// ---------------------------------------------------------------------------
// 1. Un ZIP valido se instala aunque el gestor ya hubiese sincronizado.
//    Regresion: sincronizar() sin force era un no-op y obtenerManifiestos()
//    devolvia el mapa memoizado sin el modulo recien copiado, asi que el
//    camino lo borraba acusando al manifiesto de incumplir el contrato.
// ---------------------------------------------------------------------------
$root = nuevoEspejo();
$zipValido = crearZip($tmp . '/valido.zip', ficheros(manifiesto()));
$res = instalarComoEnLaWeb($root, $zipValido);
comprobar('ZIP valido se instala tras sincronizar', ($res['ok'] ?? false) === true, (string) ($res['error'] ?? ''));
comprobar('ZIP valido deja la carpeta en disco', is_dir($root . '/modules_custom/demo_taller'));
comprobar('ZIP valido reporta operacion install', ($res['operation'] ?? '') === 'install');
borrarArbol($root);

// Un slug con digitos es legitimo desde que el criterio de identificador se
// unifico; el diagnostico de contrato ya no puede rechazarlo.
$root = nuevoEspejo();
$res = instalarComoEnLaWeb($root, crearZip($tmp . '/digitos.zip', ficheros(manifiesto(['slug' => 'demo360']))));
comprobar('slug con digitos se instala', ($res['ok'] ?? false) === true, (string) ($res['error'] ?? ''));
borrarArbol($root);

// ---------------------------------------------------------------------------
// 2. Cada motivo de rechazo nombra SU motivo, no una formula generica.
// ---------------------------------------------------------------------------
$rechazos = [
    'slug invalido' => [ficheros(manifiesto(['slug' => 'demo-taller'])), 'slug inv'],
    'sin views' => [ficheros(manifiesto(['views' => []])), 'views debe declarar al menos una vista'],
    'vista sin permissions' => [
        ficheros(manifiesto(['views' => [['id' => 'demo_panel', 'title' => 'P', 'file' => 'panel.php']], 'actions' => []])),
        'permissions no vac',
    ],
    'vista sin fichero' => [
        ficheros(manifiesto(['views' => [['id' => 'demo_panel', 'title' => 'P', 'file' => 'noexiste.php', 'permissions' => ['ver' => 'Ver']]], 'actions' => []])),
        'no existe en views/noexiste.php',
    ],
    'permiso mal formado' => [
        ficheros(manifiesto(['actions' => [['id' => 'guardar', 'view' => 'demo_panel', 'file' => 'guardar.php', 'permission' => 'crear', 'methods' => ['POST']]]])),
        'formato vista.permiso',
    ],
    'accion sin vista' => [
        ficheros(manifiesto(['actions' => [['id' => 'guardar', 'view' => 'otra', 'file' => 'guardar.php', 'permission' => 'otra.crear', 'methods' => ['POST']]]])),
        'no corresponde a una vista declarada',
    ],
    'json invalido' => [['demo_taller/manifest.json' => '{ roto', 'demo_taller/views/panel.php' => '<?php'], 'no contiene JSON'],
    'sin manifest' => [['demo_taller/views/panel.php' => '<?php'], 'exactamente un manifest.json'],
    'varios manifest' => [
        ficheros(manifiesto(), ['otro/manifest.json' => json_encode(manifiesto(['slug' => 'otro_mod']))]),
        'varios manifest.json',
    ],
];

foreach ($rechazos as $titulo => [$contenidos, $fragmento]) {
    $root = nuevoEspejo();
    $res = instalarComoEnLaWeb($root, crearZip($tmp . '/rechazo.zip', $contenidos));
    $mensaje = (string) ($res['error'] ?? '');
    comprobar("rechazo '{$titulo}' falla", ($res['ok'] ?? false) === false);
    comprobar("rechazo '{$titulo}' nombra el motivo", str_contains($mensaje, $fragmento), $mensaje);
    comprobar(
        "rechazo '{$titulo}' no deja restos",
        array_values(array_diff(scandir($root . '/modules_custom') ?: [], ['.', '..'])) === [],
        'quedo: ' . json_encode(array_values(array_diff(scandir($root . '/modules_custom') ?: [], ['.', '..'])))
    );
    borrarArbol($root);
}

// ---------------------------------------------------------------------------
// 3. Un archivo que no es un ZIP dice que no es un ZIP, no "No se pudo abrir".
// ---------------------------------------------------------------------------
$root = nuevoEspejo();
file_put_contents($tmp . '/noeszip.zip', "no soy un zip\n");
$res = instalarComoEnLaWeb($root, $tmp . '/noeszip.zip');
comprobar('archivo no-ZIP falla', ($res['ok'] ?? false) === false);
comprobar('archivo no-ZIP explica el motivo', str_contains((string) ($res['error'] ?? ''), 'no es un ZIP legible'), (string) ($res['error'] ?? ''));
borrarArbol($root);

// ---------------------------------------------------------------------------
// 4. Actualizar preserva lo bueno, y un ZIP roto no se lleva por delante la
//    version que ya funcionaba.
// ---------------------------------------------------------------------------
$root = nuevoEspejo();
$res = instalarComoEnLaWeb($root, crearZip($tmp . '/v1.zip', ficheros(manifiesto(['version' => '1.0.0']))));
comprobar('v1 se instala', ($res['ok'] ?? false) === true, (string) ($res['error'] ?? ''));

$res = instalarComoEnLaWeb($root, crearZip($tmp . '/v2.zip', ficheros(manifiesto(['version' => '2.0.0']))));
comprobar('v2 actualiza', ($res['ok'] ?? false) === true, (string) ($res['error'] ?? ''));
comprobar('v2 reporta operacion update', ($res['operation'] ?? '') === 'update');
$enDisco = json_decode((string) @file_get_contents($root . '/modules_custom/demo_taller/manifest.json'), true);
comprobar('v2 quedo en disco', is_array($enDisco) && ($enDisco['version'] ?? '') === '2.0.0');

$res = instalarComoEnLaWeb($root, crearZip($tmp . '/v3roto.zip', ficheros(manifiesto(['version' => '3.0.0', 'views' => []]))));
comprobar('v3 rota se rechaza', ($res['ok'] ?? false) === false);
$enDisco = json_decode((string) @file_get_contents($root . '/modules_custom/demo_taller/manifest.json'), true);
comprobar('v3 rota deja intacta la v2', is_array($enDisco) && ($enDisco['version'] ?? '') === '2.0.0', 'quedo: ' . json_encode($enDisco));
comprobar(
    'v3 rota no deja backups sueltos',
    array_values(array_diff(scandir($root . '/modules_custom') ?: [], ['.', '..'])) === ['demo_taller'],
    'quedo: ' . json_encode(array_values(array_diff(scandir($root . '/modules_custom') ?: [], ['.', '..'])))
);
borrarArbol($root);

// ---------------------------------------------------------------------------
// 5. El falso exito: un slug que ya sirve otra copia.
//    El ZIP se copiaba a modules_custom/, se respondia "promocionado
//    correctamente" y el CRM seguia sirviendo la otra copia, porque
//    `externalModulePaths` antepone siempre `modules/` a MODULES_CUSTOM_PATH y
//    el nucleo gana a los dos. No se ve, y por eso es peor que un error.
// ---------------------------------------------------------------------------
$root = nuevoEspejo();
escribirModuloEnDisco($root . '/modules', manifiesto(['version' => '1.0.0', 'name' => 'La que se sirve']));
$res = instalarComoEnLaWeb($root, crearZip($tmp . '/ocupado.zip', ficheros(manifiesto(['version' => '9.9.9', 'name' => 'La del ZIP']))), $pdoOcupado);
$mensaje = (string) ($res['error'] ?? '');
comprobar('slug ocupado por modules/ se rechaza', ($res['ok'] ?? false) === false, (string) ($res['message'] ?? ''));
comprobar('slug ocupado nombra la copia que si se sirve', str_contains($mensaje, $root . '/modules/demo_taller'), $mensaje);
comprobar('slug ocupado dice que la copia no se serviria', str_contains($mensaje, 'sin llegar a servirse'), $mensaje);
comprobar('slug ocupado dice que hacer', str_contains($mensaje, 'otro «slug»'), $mensaje);
comprobar('slug ocupado no deja restos', array_values(array_diff(scandir($root . '/modules_custom') ?: [], ['.', '..'])) === []);
$servido = moduloServido($pdoOcupado, 'demo_taller');
comprobar('slug ocupado deja intacta la copia servida', ($servido['__path'] ?? '') === $root . '/modules/demo_taller', json_encode($servido['__path'] ?? null));
comprobar('slug ocupado no altera la version servida', ($servido['version'] ?? '') === '1.0.0', (string) ($servido['version'] ?? ''));
borrarArbol($root);

// Un slug del nucleo no lo sirve ninguna carpeta: lo sirve el propio CRM.
$root = nuevoEspejo();
$res = instalarComoEnLaWeb($root, crearZip($tmp . '/nucleo.zip', ficheros(manifiesto(['slug' => 'booking']))), $pdoNucleo);
$mensaje = (string) ($res['error'] ?? '');
comprobar('slug del nucleo se rechaza', ($res['ok'] ?? false) === false, (string) ($res['message'] ?? ''));
comprobar('slug del nucleo lo dice', str_contains($mensaje, 'núcleo del CRM'), $mensaje);
comprobar('slug del nucleo no deja restos', array_values(array_diff(scandir($root . '/modules_custom') ?: [], ['.', '..'])) === []);
comprobar('slug del nucleo sigue sirviendo el nucleo', (moduloServido($pdoNucleo, 'booking')['__path'] ?? '') === $root, json_encode(moduloServido($pdoNucleo, 'booking')['__path'] ?? null));
borrarArbol($root);

// El caso en que la copia externa SI gana: si la de `modules/` esta rota, el
// cargador la descarta y la de modules_custom pasa a servirse. Entonces
// instalar no miente y no se puede rechazar. Por eso la precedencia se le
// pregunta a `obtenerManifiestos()` y no a `is_dir()`.
$root = nuevoEspejo();
escribirModuloEnDisco($root . '/modules', manifiesto(['views' => [], 'actions' => [], 'name' => 'Rota, no carga']));
$res = instalarComoEnLaWeb($root, crearZip($tmp . '/gana_externa.zip', ficheros(manifiesto(['version' => '9.9.9', 'name' => 'La del ZIP']))), $pdoGana);
comprobar('con la copia de modules/ rota, el ZIP se instala', ($res['ok'] ?? false) === true, (string) ($res['error'] ?? ''));
comprobar('con la copia de modules/ rota, el CRM sirve la del ZIP', (moduloServido($pdoGana, 'demo_taller')['__path'] ?? '') === $root . '/modules_custom/demo_taller', json_encode(moduloServido($pdoGana, 'demo_taller')['__path'] ?? null));
borrarArbol($root);

// Y actualizar la copia que SI se sirve sigue siendo un update legitimo.
//
// La ultima comprobacion es la que descubrio el tercer defecto: el backup del
// update se deja como `.<slug>__backup_...` DENTRO de modules_custom/, y el
// escaneo de modulos externos lo devolvia antes que la carpeta real. La
// sincronizacion posterior a la copia registraba entonces el modulo VIEJO, con
// una `path` que se borra acto seguido, y las migraciones del update recibian
// el manifiesto anterior. Mirar solo el disco no lo veia.
$root = nuevoEspejo();
escribirModuloEnDisco($root . '/modules_custom', manifiesto(['version' => '1.0.0']));
$res = instalarComoEnLaWeb($root, crearZip($tmp . '/mismo_sitio.zip', ficheros(manifiesto(['version' => '2.0.0']))), $pdoMismo);
comprobar('actualizar la copia servida no se confunde con un conflicto', ($res['ok'] ?? false) === true, (string) ($res['error'] ?? ''));
comprobar('actualizar la copia servida reporta update', ($res['operation'] ?? '') === 'update');
$servido = moduloServido($pdoMismo, 'demo_taller');
comprobar('tras actualizar, el CRM sirve la version nueva', ($servido['version'] ?? '') === '2.0.0', (string) ($servido['version'] ?? ''));
comprobar('tras actualizar, el CRM sirve la carpeta real y no el backup', ($servido['__path'] ?? '') === $root . '/modules_custom/demo_taller', (string) ($servido['__path'] ?? ''));
comprobar('tras actualizar, la ruta servida existe', is_dir((string) ($servido['__path'] ?? '')), (string) ($servido['__path'] ?? ''));
borrarArbol($root);

// Un directorio oculto junto al modulo no es un modulo: no puede ganarle la
// precedencia ni al instalar ni al sincronizar.
$root = nuevoEspejo();
escribirModuloEnDisco($root . '/modules_custom', manifiesto(['version' => '1.0.0', 'name' => 'La real']));
rename($root . '/modules_custom/demo_taller', $root . '/modules_custom/.demo_taller__backup_viejo');
escribirModuloEnDisco($root . '/modules_custom', manifiesto(['version' => '2.0.0', 'name' => 'La real']));
$servido = sincronizarComoEnLaWeb($root, 'demo_taller');
comprobar('un backup oculto no se sirve', ($servido['__path'] ?? '') === $root . '/modules_custom/demo_taller', (string) ($servido['__path'] ?? ''));
comprobar('un backup oculto no impone su version', ($servido['version'] ?? '') === '2.0.0', (string) ($servido['version'] ?? ''));
borrarArbol($root);

// ---------------------------------------------------------------------------
// 6. Una accion sin `methods` es valida en disco -el cargador le pone POST- y
//    el diagnostico la rechazaba al instalar por ZIP. Latente hasta que un
//    modulo real la omitiese.
// ---------------------------------------------------------------------------
$sinMethods = manifiesto();
unset($sinMethods['actions'][0]['methods']);
$root = nuevoEspejo();
$res = instalarComoEnLaWeb($root, crearZip($tmp . '/sin_methods.zip', ficheros($sinMethods)), $pdoMethods);
comprobar('accion sin methods se instala', ($res['ok'] ?? false) === true, (string) ($res['error'] ?? ''));
$acciones = moduloServido($pdoMethods, 'demo_taller')['__actions'] ?? [];
comprobar('accion sin methods conserva la accion', count($acciones) === 1, json_encode($acciones));
comprobar('el cargador le pone POST', ($acciones[0]['methods'] ?? []) === ['POST'], json_encode($acciones[0]['methods'] ?? null));
borrarArbol($root);

// El mismo modulo desplegado a mano carga igual: el defecto es UNO, no dos.
$root = nuevoEspejo();
escribirModuloEnDisco($root . '/modules_custom', $sinMethods);
$acciones = sincronizarComoEnLaWeb($root, 'demo_taller')['__actions'] ?? [];
comprobar('el cargador ya aceptaba la accion sin methods', ($acciones[0]['methods'] ?? []) === ['POST'], json_encode($acciones));
borrarArbol($root);

$methodsNulo = manifiesto();
$methodsNulo['actions'][0]['methods'] = null;
$root = nuevoEspejo();
$res = instalarComoEnLaWeb($root, crearZip($tmp . '/methods_nulo.zip', ficheros($methodsNulo)));
comprobar('accion con methods:null se instala igual que sin la clave', ($res['ok'] ?? false) === true, (string) ($res['error'] ?? ''));
borrarArbol($root);

// ---------------------------------------------------------------------------
// 7. Divergencias diagnostico/cargador que SE CONSERVAN a proposito.
//    Se midieron doce; una sola era el defecto de arriba. Las demas caen en
//    tres familias y relajarlas seria peor que el rechazo:
//      - ocho en que el cargador carga el modulo pero DESCARTA en silencio la
//        pieza declarada (aqui, la accion entera);
//      - tres en que el cargador ignora la seccion completa: para un modulo
//        externo `normalizarManifestExterno()` ni siquiera lee `clickup_show`;
//      - una en que el laxo es el CARGADOR: acepta un `file` con `..` que sale
//        de views/ aunque siga dentro del modulo.
//    Esta seccion las fija: si alguna cambia de lado, se vera aqui.
// ---------------------------------------------------------------------------
$deliberadas = [
    'methods vacio pierde la accion' => [
        static function (array $m): array { $m['actions'][0]['methods'] = []; return $m; },
        'methods debe declarar métodos HTTP válidos',
        0,
    ],
    'clickup_show que el cargador ni lee' => [
        static function (array $m): array { $m['clickup_show'] = ['links' => []]; return $m; },
        'clickup_show.links debe ser un array no vacío',
        1,
    ],
    'file con .. que el cargador aceptaria' => [
        static function (array $m): array { $m['views'][0]['file'] = '../actions/guardar.php'; return $m; },
        'no existe en views/../actions/guardar.php',
        1,
    ],
];

foreach ($deliberadas as $titulo => [$mutar, $fragmento, $accionesEsperadas]) {
    $variante = $mutar(manifiesto());

    $root = nuevoEspejo();
    escribirModuloEnDisco($root . '/modules_custom', $variante);
    $servido = sincronizarComoEnLaWeb($root, 'demo_taller');
    comprobar("divergencia deliberada '{$titulo}': el cargador lo carga", ($servido['slug'] ?? '') === 'demo_taller');
    comprobar("divergencia deliberada '{$titulo}': el cargador deja {$accionesEsperadas} accion(es)", count($servido['__actions'] ?? []) === $accionesEsperadas, json_encode($servido['__actions'] ?? null));
    borrarArbol($root);

    $root = nuevoEspejo();
    $res = instalarComoEnLaWeb($root, crearZip($tmp . '/deliberada.zip', ficheros($variante)));
    comprobar("divergencia deliberada '{$titulo}': el ZIP lo rechaza", ($res['ok'] ?? false) === false);
    comprobar("divergencia deliberada '{$titulo}': nombra el motivo", str_contains((string) ($res['error'] ?? ''), $fragmento), (string) ($res['error'] ?? ''));
    borrarArbol($root);
}

borrarArbol($tmp);

if ($fallos !== []) {
    fwrite(STDERR, "modulos_zip_install_recorrido_test: FALLOS (" . count($fallos) . "/{$comprobaciones})\n");
    foreach ($fallos as $fallo) {
        fwrite(STDERR, '  - ' . $fallo . "\n");
    }
    exit(1);
}

fwrite(STDOUT, "modulos_zip_install_recorrido_test: OK ({$comprobaciones} comprobaciones)\n");
