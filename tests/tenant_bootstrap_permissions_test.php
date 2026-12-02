<?php

declare(strict_types=1);

/**
 * UN TENANT RECIEN APROVISIONADO YA TIENE SUS PERMISOS.
 *
 * ---------------------------------------------------------------------------
 * QUE SE MIDE, Y POR QUE NO ES UNA PRUEBA DE CADENA
 * ---------------------------------------------------------------------------
 * `bin/provision_tenant.php` crea el grupo Administrador en crudo, y `db.php`
 * crea ademas los grupos stock Usuarios y Clientes. Ninguno de esos caminos
 * escribe una sola fila en `module_group_permissions`: lo unico que las
 * materializa es `GestorModulos::sincronizar()`. Como los permisos fallan
 * cerrado, hasta que alguien pide una lectura el tenant ensena un CRM en
 * blanco, y es esa primera peticion la que paga la reconciliacion completa.
 *
 * Comprobar que el fichero CONTIENE una llamada solo demostraria que hay texto.
 * Lo que se hace aqui es EJECUTAR EL SCRIPT DE VERDAD, entero, dos veces:
 *
 *   RECORRIDO A -- el script tal cual esta en el repositorio.
 *   RECORRIDO B -- el MISMO script con su llamada a `sincronizar()` retirada.
 *
 * y mirar la base que deja cada uno. Si el arreglo desaparece, B es lo que
 * queda y la prueba falla por la unica razon correcta: un grupo no
 * administrador se queda sin permisos. Medido: 157 filas por grupo frente a 0.
 *
 * ---------------------------------------------------------------------------
 * POR QUE UN ESPEJO Y NO EL REPOSITORIO
 * ---------------------------------------------------------------------------
 * `sincronizar()` escribe dispatchers publicos en disco bajo su `rootPath`, y
 * el script se lo pasa como `dirname(__DIR__)`. Ejecutarlo desde `bin/` del
 * repositorio reescribiria el arbol de trabajo -es lo que llego a borrar
 * `flota/status/` cuatro veces-. Asi que la prueba monta un ESPEJO: un
 * directorio temporal con `bin/provision_tenant.php` copiado, enlaces a
 * `config.php`, `db.php`, `src/`, `db/` y `vendor/`, y copia de los
 * `manifest.json`. Como la copia vive en `<espejo>/bin/`, su `dirname(__DIR__)`
 * es el espejo, y todo lo que el script escriba cae ahi. Se comprueba
 * explicitamente al final que el espejo recibio los dispatchers.
 *
 * La ultima seccion cubre la propiedad de seguridad que hace aceptable la
 * llamada en ESTE script y no en el instalador web.
 */

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo '[SKIP] Sin driver SQLite; la prueba de arranque de tenant no puede ejecutarse.' . PHP_EOL;
    exit(0);
}

$borrarArbol = static function (string $path) use (&$borrarArbol): void {
    if (is_link($path) || !is_dir($path)) {
        @unlink($path);
        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $borrarArbol($path . DIRECTORY_SEPARATOR . $entry);
    }
    @rmdir($path);
};

/** La llamada que este lote anadio; el recorrido B la retira literalmente. */
$LLAMADA = '    (new App\\Modulos\\GestorModulos($pdo, dirname(__DIR__)))->sincronizar();' . "\n";

$espejos = [];

/**
 * Monta un espejo ejecutable del repositorio y devuelve su raiz.
 */
$montarEspejo = static function (string $sufijo) use ($baseDir, &$espejos): string {
    $root = sys_get_temp_dir() . '/nex-tenant-' . $sufijo . '-' . bin2hex(random_bytes(5));
    foreach ([$root, $root . '/bin', $root . '/modules', $root . '/cache', $root . '/logs'] as $dir) {
        if (!mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('No se pudo crear el espejo del tenant: ' . $dir);
        }
    }
    $espejos[] = $root;

    if (!copy($baseDir . '/bin/provision_tenant.php', $root . '/bin/provision_tenant.php')) {
        throw new RuntimeException('No se pudo copiar provision_tenant.php al espejo.');
    }

    // Lo que el script requiere por ruta absoluta desde su raiz.
    foreach (['config.php', 'db.php', 'src', 'db', 'vendor', 'api', 'helpers.php'] as $entrada) {
        $origen = $baseDir . '/' . $entrada;
        if (file_exists($origen)) {
            @symlink($origen, $root . '/' . $entrada);
        }
    }

    // Solo los manifiestos: `sincronizar()` no necesita el resto del modulo y
    // copiar 82 arboles completos haria la prueba inutilmente lenta.
    foreach (glob($baseDir . '/modules/*/manifest.json') ?: [] as $manifest) {
        $slug = basename(dirname($manifest));
        if (mkdir($root . '/modules/' . $slug, 0700, true) || is_dir($root . '/modules/' . $slug)) {
            copy($manifest, $root . '/modules/' . $slug . '/manifest.json');
        }
    }

    return $root;
};

/**
 * Ejecuta el script del espejo y devuelve [codigo, salida].
 *
 * @return array{0:int,1:string}
 */
$ejecutar = static function (string $root): array {
    $entorno = [
        'PATH' => (string) (getenv('PATH') ?: '/usr/bin:/bin'),
        'HOME' => $root,
        'APP_ENV' => 'testing',
        'APP_CRYPTO_KEY' => 'tenant-bootstrap-permissions-0123456789abcdef',
        'CRM_INSTALLED' => 'true',
        'WEB_SCHEMA_BOOTSTRAP' => 'false',
        'MIGRATIONS_AUTO_RUN' => 'off',
        'MODULES_COMMERCIAL_MODE' => 'development',
        'DB_DRIVER' => 'sqlite',
        'DB_PATH' => $root . '/tenant.sqlite',
        'CACHE_DRIVER' => 'file',
        'CACHE_PATH' => $root . '/cache',
        'LOG_PATH' => $root . '/logs',
    ];

    $comando = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/provision_tenant.php')
        . ' --admin-name=' . escapeshellarg('Admin de prueba')
        . ' --admin-email=' . escapeshellarg('provision-test@example.invalid')
        . ' --admin-password=' . escapeshellarg('secreto-de-prueba-123')
        . ' --write-env=0 2>&1';

    $proceso = proc_open(
        $comando,
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $tuberias,
        $root,
        $entorno
    );
    if (!is_resource($proceso)) {
        throw new RuntimeException('No se pudo lanzar provision_tenant.php en el espejo.');
    }
    $salida = (string) stream_get_contents($tuberias[1]);
    fclose($tuberias[1]);
    fclose($tuberias[2]);

    return [(int) proc_close($proceso), $salida];
};

/**
 * @return array<string,int> nombre de grupo => filas de permiso
 */
$permisosPorGrupo = static function (string $root): array {
    $pdo = new PDO('sqlite:' . $root . '/tenant.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $filas = $pdo->query('
        SELECT g.name AS name,
               (SELECT COUNT(*) FROM module_group_permissions p WHERE p.group_id = g.id) AS total
        FROM groups g
        ORDER BY g.id
    ')->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $mapa = [];
    foreach ($filas as $fila) {
        $mapa[(string) $fila['name']] = (int) $fila['total'];
    }

    return $mapa;
};

try {
    /* ---------------------------------------------------------------------
     * El script del repositorio lleva la llamada, y la lleva donde debe.
     * ------------------------------------------------------------------ */

    $fuente = (string) file_get_contents($baseDir . '/bin/provision_tenant.php');
    $assert(
        substr_count($fuente, $LLAMADA) === 1,
        'El aprovisionamiento llama a `sincronizar()` exactamente una vez.'
    );
    $posCommit = strpos($fuente, '$pdo->commit();');
    $posSync = strpos($fuente, $LLAMADA);
    $posInstalado = strpos($fuente, "provision_write_env(['CRM_INSTALLED' => true]);");
    $assert(
        $posCommit !== false && $posSync !== false && $posInstalado !== false
            && $posCommit < $posSync && $posSync < $posInstalado,
        'Y la llamada va DESPUES del commit -fuera de la transaccion del alta- y ANTES de marcar '
            . 'CRM_INSTALLED, para que un tenant sin permisos no se declare instalado.'
    );

    /* ---------------------------------------------------------------------
     * RECORRIDO A -- el script tal cual.
     * ------------------------------------------------------------------ */

    $espejoA = $montarEspejo('con');
    [$codigoA, $salidaA] = $ejecutar($espejoA);
    $assert($codigoA === 0, 'El aprovisionamiento termina bien: ' . trim(substr($salidaA, -160)));

    $permisosA = $permisosPorGrupo($espejoA);
    $assert($permisosA !== [], 'El aprovisionamiento deja grupos en la base: ' . implode(', ', array_keys($permisosA)));

    /*
     * El sujeto es un grupo NO administrador: el Administrador tiene caminos de
     * autorreparacion propios y medir sobre el podria dar un falso verde.
     */
    $grupoNoAdmin = 'Usuarios';
    $assert(
        isset($permisosA[$grupoNoAdmin]),
        "El arranque deja el grupo stock no administrador '{$grupoNoAdmin}'."
    );
    $conArreglo = $permisosA[$grupoNoAdmin] ?? 0;
    $assert(
        $conArreglo > 0,
        "TRAS el aprovisionamiento y SIN ninguna peticion de lectura, '{$grupoNoAdmin}' ya tiene sus filas "
            . "de permisos: {$conArreglo}."
    );

    $noAdministradores = array_diff_key($permisosA, ['Administrador' => true]);
    $vacios = array_keys(array_filter($noAdministradores, static fn (int $n): bool => $n === 0));
    $assert(
        $vacios === [],
        'Ningun grupo no administrador se queda sin permisos: '
            . implode(', ', array_map(
                static fn (string $g): string => $g . '=' . $noAdministradores[$g],
                array_keys($noAdministradores)
            ))
            . ($vacios === [] ? '' : ' -- vacios: ' . implode(', ', $vacios))
    );

    /*
     * Lo que el script escribe cae en el espejo, no en el arbol de trabajo.
     */
    $dispatchers = glob($espejoA . '/*/.nex_public_alias') ?: [];
    $dispatchers = array_merge($dispatchers, glob($espejoA . '/*/*/.nex_public_alias') ?: []);
    $assert(
        $dispatchers !== [],
        'Los dispatchers publicos se escriben bajo la raiz que recibe el gestor -el espejo-, no en el repositorio ('
            . count($dispatchers) . ' escritos).'
    );

    /* ---------------------------------------------------------------------
     * RECORRIDO B -- el mismo script SIN la llamada. Debe quedarse a cero.
     * ------------------------------------------------------------------ */

    $espejoB = $montarEspejo('sin');
    $rutaB = $espejoB . '/bin/provision_tenant.php';
    $fuenteB = (string) file_get_contents($rutaB);
    $retiradas = substr_count($fuenteB, $LLAMADA);
    file_put_contents($rutaB, str_replace($LLAMADA, '', $fuenteB));
    $assert(
        $retiradas === 1 && !str_contains((string) file_get_contents($rutaB), '->sincronizar();'),
        'Para el contraste se retira la llamada del espejo B y no queda ninguna activa.'
    );

    [$codigoB, $salidaB] = $ejecutar($espejoB);
    $assert($codigoB === 0, 'El aprovisionamiento SIN la llamada tambien termina "bien" -por eso hacia falta medirlo-.');

    $permisosB = $permisosPorGrupo($espejoB);
    $sinArreglo = $permisosB[$grupoNoAdmin] ?? -1;
    $assert(
        $sinArreglo === 0,
        "SIN la llamada, '{$grupoNoAdmin}' llega al final del aprovisionamiento con {$sinArreglo} filas de permiso. "
            . 'Ese es el fallo que este lote corrige.'
    );
    $assert(
        $conArreglo > $sinArreglo,
        "LA PRUEBA FALLA SIN EL ARREGLO: {$sinArreglo} filas sin la llamada frente a {$conArreglo} con ella."
    );

    /* ---------------------------------------------------------------------
     * La propiedad que hace aceptable la llamada en ESTE script.
     * ------------------------------------------------------------------ */

    require_once $baseDir . '/src/Modulos/GestorModulos.php';

    $pdoA = new PDO('sqlite:' . $espejoA . '/tenant.sqlite');
    $pdoA->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $aliases = $pdoA->query('SELECT alias_path FROM public_route_aliases WHERE is_enabled = 1')->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $aliases = array_values(array_filter(array_map('strval', $aliases)));

    $assert(
        App\Modulos\GestorModulos::puedePurgarDispatchersPublicos($aliases, 'cli') === false,
        'En CLI -el unico SAPI de `bin/provision_tenant.php`, que aborta en cualquier otro- la purga de dispatchers '
            . 'queda descartada, asi que sincronizar desde ahi no puede borrar nada del arbol ('
            . count($aliases) . ' alias activos).'
    );

    /*
     * Y el reverso, que es la razon por la que la llamada NO se anadio a
     * `install.php`: con esos mismos alias, en un SAPI de peticion la purga SI
     * se autoriza, y todo dispatcher gestionado cuyo alias no este activo se
     * borra del arbol. Queda afirmado aqui para que quien retome esto lo lea y
     * no lo descubra por un directorio desaparecido.
     */
    $assert(
        $aliases !== []
            && App\Modulos\GestorModulos::puedePurgarDispatchersPublicos($aliases, 'fpm-fcgi') === true,
        'Con esos mismos alias, en un SAPI web la purga SI se autoriza: por eso `install.php` -que corre en web- '
            . 'no recibe esta llamada.'
    );
} catch (Throwable $e) {
    echo '[FAIL] Excepcion durante el arranque del tenant: ' . $e->getMessage() . PHP_EOL;
    $failures++;
} finally {
    foreach ($espejos as $espejo) {
        $borrarArbol($espejo);
    }
}

if ($failures > 0) {
    echo "FALLOS: {$failures}" . PHP_EOL;
    exit(1);
}

echo 'OK: el tenant recien aprovisionado llega con sus permisos materializados, sin pasar por una peticion de lectura.' . PHP_EOL;
exit(0);
