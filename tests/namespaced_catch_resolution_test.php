<?php

declare(strict_types=1);

/**
 * UN `catch` QUE NO ATRAPA NADA.
 *
 * ---------------------------------------------------------------------------
 * EL DEFECTO QUE ESTA PRUEBA IMPIDE QUE VUELVA
 * ---------------------------------------------------------------------------
 * `src/Modulos/GestorModulos.php` declara `namespace App\Modulos;` e importa
 * exactamente tres clases. Durante meses tuvo TRECE capturas escritas asi:
 *
 *     } catch (Throwable $e) {
 *
 * Sin barra y sin `use Throwable;`, PHP resuelve ese nombre contra el namespace
 * del fichero: `App\Modulos\Throwable`. Esa clase no existe en ningun sitio del
 * repositorio, asi que el `catch` NO COINCIDE NUNCA. El bloque es codigo
 * muerto: la excepcion sigue subiendo como si no se hubiera escrito, el
 * `rollBack()` de dentro no se ejecuta y el `error_log()` no se escribe.
 *
 * No hay error de sintaxis, `php -l` pasa, el fichero se lee bien y la unica
 * senal es que un dia una pantalla devuelve 500 en vez del mensaje amable que
 * el `catch` prometia. Es el tipo de defecto que solo encuentra una lectura
 * dirigida... o esta prueba.
 *
 * ---------------------------------------------------------------------------
 * QUE COMPRUEBA, EXACTAMENTE
 * ---------------------------------------------------------------------------
 * Para cada `.php` del repositorio que DECLARA namespace (los de namespace
 * global estan bien por definicion: ahi `Throwable` ya es `\Throwable`), se
 * resuelve cada tipo capturado por un `catch` con las reglas reales de PHP:
 *
 *   1. `\Foo\Bar`      -> cualificado. Correcto siempre.
 *   2. `Bar` con `use ...\Bar;` (o `use ...\X as Bar;`) -> correcto.
 *   3. `Bar\Baz` con `use ...\Bar;` -> correcto (prefijo importado).
 *   4. `Bar` sin import -> resuelve a `<namespace actual>\Bar`. SOLO es
 *      correcto si esa clase/interfaz se declara en ese mismo namespace.
 *
 * El caso 4 sin declaracion es el defecto. Se falla.
 *
 * ---------------------------------------------------------------------------
 * POR QUE POR TEXTO Y NO EJECUTANDO
 * ---------------------------------------------------------------------------
 * Mismo criterio que `tests/modulos_zip_lifecycle_test.php` y
 * `tests/group_permissions_contract_test.php`: reproducir un `catch` muerto
 * exige provocar la excepcion concreta de cada uno de los sitios, y son
 * decenas. Lo que se mide aqui no es un comportamiento, es una propiedad del
 * fuente, y el fuente es exactamente el sitio donde mirarla. Se usa el
 * tokenizador de PHP, no expresiones regulares: los comentarios, las cadenas y
 * los `catch` de varios tipos los resuelve el propio lenguaje.
 *
 * ---------------------------------------------------------------------------
 * LINEA BASE
 * ---------------------------------------------------------------------------
 * `OFENSORES_TOLERADOS` es un trinquete: lo que ya estaba roto el dia que se
 * escribio esta prueba no bloquea, pero NO PUEDE CRECER, y ademas se comprueba
 * que sigue estando (una entrada obsoleta se denuncia y hay que borrarla). Un
 * `catch` nuevo mal escrito falla la prueba desde el primer dia.
 */

$baseDir = dirname(__DIR__);

/**
 * Capturas rotas que se toleran hoy. Formato: 'ruta/relativa.php:LINEA' => 'tipo'.
 *
 * Vaciar esta lista es el objetivo; añadirle una entrada requiere explicar por
 * que ese `catch` puede quedarse sin atrapar nada.
 */
const OFENSORES_TOLERADOS = [];

/** Rutas que no se miden. */
const DIRECTORIOS_EXCLUIDOS = [
    'vendor',
    'node_modules',
    '.git',
    'PROMPTS/referencias',
    // Salida de build, ignorada por git: es una COPIA del arbol para construir
    // la imagen, asi que medirla duplicaria cada fichero y ademas la escribe
    // root con permisos propios. Un barrido que entra ahi no falla por lo que
    // mide: falla por donde mira.
    'docker/build',
];

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/* -------------------------------------------------------------------------
 * 1. Recolectar los ficheros PHP medibles.
 * ---------------------------------------------------------------------- */
$excluidos = array_map(
    static fn (string $dir): string => $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dir),
    DIRECTORIOS_EXCLUIDOS
);

$ficheros = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($baseDir, FilesystemIterator::SKIP_DOTS),
        static function (SplFileInfo $current) use ($excluidos): bool {
            $ruta = $current->getPathname();
            foreach ($excluidos as $excluido) {
                if ($ruta === $excluido || str_starts_with($ruta, $excluido . DIRECTORY_SEPARATOR)) {
                    return false;
                }
            }
            return true;
        }
    ),
    RecursiveIteratorIterator::LEAVES_ONLY
);
/*
 * UN DIRECTORIO ILEGIBLE NO PUEDE TUMBAR EL BARRIDO. `docker/build` ya queda
 * fuera, pero cualquier carpeta que otro proceso deje sin permiso de lectura
 * haria que `getChildren()` lanzara y con ella se cayera la prueba entera,
 * ocultando TODO lo que mide. Con `CATCH_GET_CHILD` se salta esa rama y el
 * resto del arbol se sigue midiendo.
 */
$iterator->setFlags(RecursiveIteratorIterator::CATCH_GET_CHILD);
foreach ($iterator as $fichero) {
    if ($fichero->isFile() && strtolower($fichero->getExtension()) === 'php') {
        $ficheros[] = $fichero->getPathname();
    }
}
sort($ficheros);

$assert($ficheros !== [], 'El barrido encuentra ficheros PHP que medir.');

/* -------------------------------------------------------------------------
 * 2. Analizar cada fichero con el tokenizador.
 *
 * Devuelve, por fichero: el namespace declarado, los alias importados y la
 * lista de tipos capturados con su linea. Un fichero con varios bloques
 * `namespace` se analiza por bloques.
 * ---------------------------------------------------------------------- */

/** Nombre completo de un token de nombre, sea T_NAME_QUALIFIED o piezas sueltas. */
$leerNombre = static function (array $tokens, int &$i): string {
    $nombre = '';
    $largo = count($tokens);
    while ($i < $largo) {
        $token = $tokens[$i];
        if (is_array($token)) {
            $id = $token[0];
            if ($id === T_WHITESPACE || $id === T_COMMENT || $id === T_DOC_COMMENT) {
                if ($nombre !== '') {
                    break;
                }
                $i++;
                continue;
            }
            if (
                $id === T_STRING
                || (defined('T_NAME_QUALIFIED') && $id === T_NAME_QUALIFIED)
                || (defined('T_NAME_FULLY_QUALIFIED') && $id === T_NAME_FULLY_QUALIFIED)
                || (defined('T_NAME_RELATIVE') && $id === T_NAME_RELATIVE)
                || $id === T_NS_SEPARATOR
            ) {
                $nombre .= $token[1];
                $i++;
                continue;
            }
            break;
        }
        if ($token === '\\') {
            $nombre .= '\\';
            $i++;
            continue;
        }
        break;
    }
    return $nombre;
};

$declaraciones = [];   // namespace en minusculas => [clase en minusculas => true]
$capturas = [];        // [ruta, linea, tipo escrito, namespace, alias]

foreach ($ficheros as $ruta) {
    $codigo = file_get_contents($ruta);
    if ($codigo === false || strpos($codigo, '<?') === false) {
        continue;
    }

    $tokens = @token_get_all($codigo);
    $largo = count($tokens);
    $namespaceActual = '';
    $alias = [];        // alias en minusculas => FQCN sin barra inicial

    for ($i = 0; $i < $largo; $i++) {
        $token = $tokens[$i];
        if (!is_array($token)) {
            continue;
        }

        switch ($token[0]) {
            case T_NAMESPACE:
                $j = $i + 1;
                $nombre = $leerNombre($tokens, $j);
                // `namespace\foo()` es un operador, no una declaración.
                if ($nombre !== '' && $nombre[0] !== '\\') {
                    $namespaceActual = trim($nombre, '\\');
                    $alias = [];
                    $i = $j - 1;
                }
                break;

            case T_USE:
                // Interesan sólo los `use` de importación. Los de clausura
                // (`function () use ($x)`) se reconocen porque empiezan por `(`
                // y los `use` de trait dentro de una clase importan un nombre
                // que ya vive en el namespace: registrarlo como alias es
                // inofensivo para lo que aquí se mide.
                $j = $i + 1;
                $texto = '';
                $prefijoGrupo = '';
                $esClausura = false;
                for (; $j < $largo; $j++) {
                    $t = $tokens[$j];
                    if (is_array($t)) {
                        if (in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                            continue;
                        }
                        if ($t[0] === T_AS) {
                            $texto .= ' as ';
                            continue;
                        }
                        if (in_array($t[0], [T_FUNCTION, T_CONST], true)) {
                            $esClausura = true; // `use function` / `use const`: no son clases
                            break;
                        }
                        $texto .= $t[1];
                        continue;
                    }
                    if ($t === '(') {
                        $esClausura = true;
                        break;
                    }
                    if ($t === '{') {
                        $prefijoGrupo = $texto;
                        $texto = '';
                        continue;
                    }
                    if ($t === '}') {
                        continue;
                    }
                    if ($t === ';') {
                        break;
                    }
                    $texto .= $t;
                }
                $i = $j;
                if ($esClausura || trim($texto) === '') {
                    break;
                }

                foreach (explode(',', $texto) as $entrada) {
                    $entrada = trim($entrada);
                    if ($entrada === '') {
                        continue;
                    }
                    if ($prefijoGrupo !== '') {
                        $entrada = rtrim($prefijoGrupo, '\\') . '\\' . ltrim($entrada, '\\');
                    }
                    if (stripos($entrada, ' as ') !== false) {
                        [$fqcn, $nombreAlias] = array_map('trim', explode(' as ', $entrada, 2));
                    } else {
                        $fqcn = $entrada;
                        $partes = explode('\\', trim($entrada, '\\'));
                        $nombreAlias = end($partes) ?: '';
                    }
                    if ($nombreAlias === '') {
                        continue;
                    }
                    $alias[strtolower($nombreAlias)] = trim($fqcn, '\\');
                }
                break;

            case T_CLASS:
            case T_INTERFACE:
            case T_TRAIT:
            case T_ENUM:
                // `new class`, `Foo::class` y los tipos de retorno no declaran
                // un nombre: sólo cuenta si lo siguiente es un T_STRING.
                $j = $i + 1;
                while ($j < $largo && is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    $j++;
                }
                if ($j < $largo && is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
                    $declaraciones[strtolower($namespaceActual)][strtolower($tokens[$j][1])] = true;
                }
                break;

            case T_CATCH:
                $j = $i + 1;
                // Saltar hasta el `(`.
                while ($j < $largo && $tokens[$j] !== '(') {
                    $j++;
                }
                $j++;
                $tipoActual = '';
                $linea = $token[2];
                $profundidad = 1;
                for (; $j < $largo; $j++) {
                    $t = $tokens[$j];
                    if (is_array($t)) {
                        if (in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                            continue;
                        }
                        if ($t[0] === T_VARIABLE) {
                            continue;
                        }
                        $tipoActual .= $t[1];
                        continue;
                    }
                    if ($t === '|') {
                        if ($tipoActual !== '') {
                            $capturas[] = [$ruta, $linea, $tipoActual, $namespaceActual, $alias];
                        }
                        $tipoActual = '';
                        continue;
                    }
                    if ($t === '(') {
                        $profundidad++;
                        continue;
                    }
                    if ($t === ')') {
                        $profundidad--;
                        if ($profundidad === 0) {
                            break;
                        }
                        continue;
                    }
                    $tipoActual .= $t;
                }
                if ($tipoActual !== '') {
                    $capturas[] = [$ruta, $linea, $tipoActual, $namespaceActual, $alias];
                }
                $i = $j;
                break;

            default:
                break;
        }
    }
}

/* -------------------------------------------------------------------------
 * 3. Resolver cada captura y separar ofensores.
 * ---------------------------------------------------------------------- */
$ofensores = [];
$capturasMedidas = 0;

foreach ($capturas as [$ruta, $linea, $tipo, $namespaceActual, $alias]) {
    if ($namespaceActual === '') {
        // Namespace global: `Throwable` YA es `\Throwable`.
        continue;
    }
    $tipo = trim($tipo);
    if ($tipo === '') {
        continue;
    }
    $capturasMedidas++;

    if ($tipo[0] === '\\') {
        continue; // cualificado
    }

    $partes = explode('\\', $tipo);
    $primera = strtolower($partes[0]);

    if (isset($alias[$primera])) {
        continue; // importado (directo o como prefijo)
    }
    if ($primera === 'namespace') {
        continue; // `namespace\Foo`: relativo explícito, el autor sabe lo que hace
    }

    // Resuelve contra el namespace del fichero. Sólo vale si la clase está
    // declarada ahí mismo.
    $fqcn = strtolower($namespaceActual . '\\' . $tipo);
    $namespaceDestino = strtolower($namespaceActual);
    $claseDestino = strtolower($tipo);
    if (str_contains($claseDestino, '\\')) {
        $trozos = explode('\\', $claseDestino);
        $claseDestino = array_pop($trozos);
        $namespaceDestino = $namespaceDestino . '\\' . implode('\\', $trozos);
    }
    if (isset($declaraciones[$namespaceDestino][$claseDestino])) {
        continue; // declarada en el mismo namespace: resuelve
    }

    $ofensores[str_replace($baseDir . DIRECTORY_SEPARATOR, '', $ruta) . ':' . $linea] = $tipo . ' -> ' . $fqcn;
}

ksort($ofensores);

echo PHP_EOL . '--- Capturas en ficheros con namespace declarado ---' . PHP_EOL;
$assert($capturasMedidas > 0, "El analizador encuentra capturas que medir ({$capturasMedidas}).");
$assert(
    isset($declaraciones['app\modulos']) && $declaraciones['app\modulos'] !== [],
    'El índice de declaraciones ve las clases de App\\Modulos (control de que el tokenizador funciona).',
);
$assert(
    !isset($declaraciones['app\modulos']['throwable']),
    'Y confirma que `App\\Modulos\\Throwable` NO existe: por eso la captura sin barra estaba muerta.',
);

echo PHP_EOL . '--- El defecto medido está cerrado ---' . PHP_EOL;
$gestor = 'src/Modulos/GestorModulos.php';
$deGestor = array_filter(
    array_keys($ofensores),
    static fn (string $clave): bool => str_starts_with($clave, $gestor . ':')
);
$assert(
    $deGestor === [],
    'src/Modulos/GestorModulos.php no tiene ninguna captura que resuelva a una clase inexistente'
        . ($deGestor === [] ? '.' : ': ' . implode(', ', $deGestor)),
);

echo PHP_EOL . '--- Trinquete ---' . PHP_EOL;
$nuevos = array_diff_key($ofensores, OFENSORES_TOLERADOS);
$assert(
    $nuevos === [],
    $nuevos === []
        ? 'Ningún `catch` nuevo captura un nombre que su namespace no puede resolver.'
        : "Capturas muertas NO registradas en la línea base:\n    - " . implode(
            "\n    - ",
            array_map(static fn (string $k, string $v): string => $k . '  (' . $v . ')', array_keys($nuevos), $nuevos)
        ),
);

$obsoletos = array_diff_key(OFENSORES_TOLERADOS, $ofensores);
$assert(
    $obsoletos === [],
    $obsoletos === []
        ? 'La línea base no arrastra entradas obsoletas.'
        : 'Entradas de la línea base que ya no existen (bórralas): ' . implode(', ', array_keys($obsoletos)),
);

echo PHP_EOL;
if ($failures > 0) {
    echo "FALLOS: {$failures}" . PHP_EOL;
    exit(1);
}
echo 'OK: ' . $capturasMedidas . ' capturas con namespace revisadas en ' . count($ficheros)
    . ' ficheros; ' . count($ofensores) . ' toleradas en línea base.' . PHP_EOL;
exit(0);
