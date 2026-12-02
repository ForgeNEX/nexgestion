<?php

declare(strict_types=1);

/**
 * GUARDA DEL TRINQUETE DE UI POR MODULO.
 *
 * ---------------------------------------------------------------------------
 * QUE VIGILA
 * ---------------------------------------------------------------------------
 * `scripts/audit_module_ui_primitives.php --linea-base` es la puerta que impide
 * que `modules/` siga abriendose: 82 paquetes, 24.893 desvios, y nadie va a
 * migrarlos, pero si se puede impedir el 24.894. Esta guarda comprueba que esa
 * puerta hace exactamente lo que dice, PORQUE UNA PUERTA QUE NO SE PRUEBA NO SE
 * SABE SI ESTA ABIERTA.
 *
 * Cada caso se monta en un arbol de paquetes DE MENTIRA, en un directorio
 * temporal: la guarda no toca `modules/`, que esta en desarrollo activo, y no
 * depende de que ningun paquete real siga teniendo hoy la cifra de ayer.
 *
 * La unica afirmacion que si mira el arbol real es la ultima, y es la
 * importante: los 82 paquetes de hoy PASAN con la linea base grabada. Si esa
 * falla, o la linea base esta mal grabada o el criterio no es el mismo.
 *
 * ---------------------------------------------------------------------------
 * LAS DOS CIFRAS, Y POR QUE SON DOS
 * ---------------------------------------------------------------------------
 * `total` (los siete tipos) y `roto` (`script` + `interpolacion`). Dos casos de
 * esta guarda son justamente la justificacion de ese reparto:
 *
 *   `intercambio`  un paquete cambia una insignia a mano por un campo a mano.
 *                  Movimiento tipico de una migracion a medias. El total no se
 *                  mueve y el trinquete NO salta: un trinquete por tipo saltaria
 *                  aqui, en mitad de una mejora, y a la tercera vez se apaga.
 *
 *   `roto`         un paquete cambia un matiz de paleta -feo- por una clase
 *                  compuesta por interpolacion -que no llega a existir en el
 *                  CSS y deja el elemento sin piel, sin ningun error-. El total
 *                  tampoco se mueve, y el trinquete SI salta. Por eso los dos
 *                  tipos de fallo vivo llevan techo propio.
 *
 * ---------------------------------------------------------------------------
 * COMO SE EJECUTA
 * ---------------------------------------------------------------------------
 *   php tests/module_ui_primitives_ratchet_test.php
 *   composer test:modulos:ui-trinquete
 */

$baseDir = dirname(__DIR__);
$auditScript = $baseDir . '/scripts/audit_module_ui_primitives.php';
$validatorScript = $baseDir . '/scripts/validate_module_manifests.php';
$lineaBaseReal = $baseDir . '/scripts/module_ui_primitives_baseline.json';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/* -------------------------------------------------------------------------
 * Andamio: un arbol de paquetes de mentira, y la herramienta apuntada a el.
 * ---------------------------------------------------------------------- */

$tmpRoot = sys_get_temp_dir() . '/nexg_ui_trinquete_' . getmypid() . '_' . bin2hex(random_bytes(4));

$rrmdir = static function (string $dir) use (&$rrmdir): void {
    if (!is_dir($dir)) {
        return;
    }
    foreach ((array) scandir($dir) as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $dir . '/' . $entry;
        is_dir($path) ? $rrmdir($path) : @unlink($path);
    }
    @rmdir($dir);
};
register_shutdown_function(static function () use ($rrmdir, $tmpRoot): void {
    $rrmdir($tmpRoot);
});

/** Escribe un paquete con manifiesto valido y una sola vista. */
$crearPaquete = static function (string $modulesRoot, string $slug, string $vista): void {
    @mkdir($modulesRoot . '/' . $slug . '/views', 0777, true);
    file_put_contents($modulesRoot . '/' . $slug . '/views/lista.php', $vista);
    file_put_contents($modulesRoot . '/' . $slug . '/manifest.json', json_encode([
        'slug' => $slug,
        'name' => $slug,
        'version' => '1.0.0',
        'views' => [[
            'id' => $slug . '_lista',
            'title' => 'Lista',
            'file' => 'lista.php',
            'menu' => true,
            'permissions' => ['ver'],
        ]],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
};

/**
 * Ejecuta el trinquete sobre un arbol y devuelve [salida, informe decodificado].
 *
 * @return array{0:int, 1:array<mixed>, 2:string}
 */
$correrTrinquete = static function (string $modulesRoot, ?string $base) use ($auditScript): array {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($auditScript)
        . ' --linea-base --json --modules=' . escapeshellarg($modulesRoot)
        . ($base !== null ? ' --base=' . escapeshellarg($base) : '');
    $out = [];
    $status = 0;
    exec($cmd . ' 2>&1', $out, $status);
    $texto = implode("\n", $out);

    return [$status, (array) (json_decode($texto, true) ?? []), $texto];
};

/** El estado que el informe da a un paquete. */
$estadoDe = static function (array $informe, string $slug): string {
    foreach ((array) ($informe['modulos'] ?? []) as $fila) {
        if (is_array($fila) && ($fila['slug'] ?? null) === $slug) {
            return (string) ($fila['estado'] ?? '?');
        }
    }

    return 'AUSENTE';
};

/* Las tres piezas de marcado con las que se montan los casos. Se comprueba
 * abajo, antes de usarlas, que el criterio compartido las ve como se espera:
 * una guarda que se apoya en un marcado que no dispara el detector es una
 * guarda que pasa siempre. */
$BOTON_A_MANO = '<button type="button" class="px-3 py-1.5 rounded-md bg-slate-900 text-white text-sm font-medium">Guardar</button>';
$INSIGNIA_A_MANO = '<span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium">Activo</span>';
$CAMPO_A_MANO = '<input type="text" class="w-full rounded px-2 py-1">';
$MATIZ_DE_PALETA = '<div class="p-2 bg-emerald-100">bloque</div>';
$INTERPOLACION = '<div class="p-2 bg-<?php echo $tono; ?>-100">bloque</div>';
$LIMPIO = '<div class="bg-surface p-2"><?php echo \'texto\'; ?></div>';

$envolver = static fn (string ...$piezas): string => "<div class=\"bg-surface\">\n  " . implode("\n  ", $piezas) . "\n</div>\n";

/* -------------------------------------------------------------------------
 * 0. El andamio dispara el detector. Sin esto, todo lo demas es humo.
 * ---------------------------------------------------------------------- */

$sondaRoot = $tmpRoot . '/sonda/modules';
@mkdir($sondaRoot, 0777, true);
$crearPaquete($sondaRoot, 'sonda_limpia', $envolver($LIMPIO));
$crearPaquete($sondaRoot, 'sonda_sucia', $envolver($BOTON_A_MANO));
[, $sonda] = $correrTrinquete($sondaRoot, null);
$assert(
    $estadoDe($sonda, 'sonda_limpia') === 'limpio',
    'El andamio sabe escribir un paquete que el criterio ve LIMPIO (si no, la guarda no probaria nada).'
);
$assert(
    $estadoDe($sonda, 'sonda_sucia') === 'nuevo',
    'El andamio sabe escribir un boton a mano que el criterio VE (si no, la guarda pasaria siempre).'
);

/* -------------------------------------------------------------------------
 * 1. UN PAQUETE NUEVO CON UN BOTON A MANO FALLA.
 *
 * Es la pieza que gana terreno: lo que no esta en la linea base arranca en cero
 * y no puede desviarse.
 * ---------------------------------------------------------------------- */

$root1 = $tmpRoot . '/caso1/modules';
@mkdir($root1, 0777, true);
$crearPaquete($root1, 'viejo', $envolver($INSIGNIA_A_MANO, $MATIZ_DE_PALETA));
$crearPaquete($root1, 'recien_llegado', $envolver($BOTON_A_MANO));

/* La linea base del caso se GRABA con la herramienta, no a mano: si el fichero
 * se escribiera aqui con cifras inventadas, la guarda estaria comprobando su
 * propia aritmetica en vez de la del criterio. Se graba sobre un arbol gemelo
 * que solo tiene `viejo`, que es el estado «antes de que llegara el nuevo». */
$base1 = $tmpRoot . '/caso1/base.json';
$rootSoloViejo = $tmpRoot . '/caso1/solo_viejo/modules';
@mkdir($rootSoloViejo, 0777, true);
$crearPaquete($rootSoloViejo, 'viejo', $envolver($INSIGNIA_A_MANO, $MATIZ_DE_PALETA));
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($auditScript)
    . ' --escribir-linea-base --modules=' . escapeshellarg($rootSoloViejo)
    . ' --base=' . escapeshellarg($base1) . ' 2>&1');

[$estado1, $informe1, $texto1] = $correrTrinquete($root1, $base1);
$assert(
    $estado1 === 1 && $estadoDe($informe1, 'recien_llegado') === 'nuevo',
    'Un paquete NUEVO con un boton escrito a mano FALLA el trinquete (salida ' . $estado1 . ', estado '
        . $estadoDe($informe1, 'recien_llegado') . ').'
);
$assert(
    $estadoDe($informe1, 'viejo') === 'igual',
    'Y el paquete que ya estaba en la linea base, con su deuda intacta, NO falla (estado '
        . $estadoDe($informe1, 'viejo') . ').'
);

/* Y un paquete nuevo LIMPIO entra sin ruido: la puerta no es un peaje. */
$crearPaquete($root1, 'recien_llegado_limpio', $envolver($LIMPIO));
[, $informe1b] = $correrTrinquete($root1, $base1);
$assert(
    $estadoDe($informe1b, 'recien_llegado_limpio') === 'limpio',
    'Un paquete NUEVO que escribe su UI desde las primitivas entra sin fallar.'
);

/* -------------------------------------------------------------------------
 * 2. UN PAQUETE EXISTENTE QUE AÑADE UN DESVIO FALLA.
 * ---------------------------------------------------------------------- */

$root2 = $tmpRoot . '/caso2/modules';
$base2 = $tmpRoot . '/caso2/base.json';
@mkdir($root2, 0777, true);
$crearPaquete($root2, 'en_obras', $envolver($INSIGNIA_A_MANO, $MATIZ_DE_PALETA));
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($auditScript)
    . ' --escribir-linea-base --modules=' . escapeshellarg($root2) . ' --base=' . escapeshellarg($base2) . ' 2>&1');

[$estado2previo] = $correrTrinquete($root2, $base2);
$assert($estado2previo === 0, 'Recien grabada la linea base, el arbol pasa.');

/* Un desvio mas, el mismo fichero. */
$crearPaquete($root2, 'en_obras', $envolver($INSIGNIA_A_MANO, $MATIZ_DE_PALETA, $BOTON_A_MANO));
[$estado2, $informe2] = $correrTrinquete($root2, $base2);
$assert(
    $estado2 === 1 && $estadoDe($informe2, 'en_obras') === 'empeora',
    'Un paquete EXISTENTE que añade un desvio FALLA (salida ' . $estado2 . ', estado '
        . $estadoDe($informe2, 'en_obras') . ').'
);

/* -------------------------------------------------------------------------
 * 3. INTERCAMBIO DE TIPO: el total manda, y por eso una migracion a medias no
 *    tropieza con su propia herramienta.
 * ---------------------------------------------------------------------- */

$root3 = $tmpRoot . '/caso3/modules';
$base3 = $tmpRoot . '/caso3/base.json';
@mkdir($root3, 0777, true);
$crearPaquete($root3, 'migrando', $envolver($INSIGNIA_A_MANO, $INSIGNIA_A_MANO));
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($auditScript)
    . ' --escribir-linea-base --modules=' . escapeshellarg($root3) . ' --base=' . escapeshellarg($base3) . ' 2>&1');

$antes3 = json_decode((string) file_get_contents($base3), true);
$crearPaquete($root3, 'migrando', $envolver($CAMPO_A_MANO, $CAMPO_A_MANO));
[$estado3, $informe3] = $correrTrinquete($root3, $base3);
$tipos3 = (array) ($antes3['modulos']['migrando']['tipos'] ?? []);
$assert(
    (int) ($tipos3['insignia'] ?? 0) === 2 && (int) ($tipos3['campo'] ?? 0) === 0,
    'La linea base GRABA el desglose por tipo, que es la evidencia que se lee (insignia '
        . (int) ($tipos3['insignia'] ?? 0) . ', campo ' . (int) ($tipos3['campo'] ?? 0) . ').'
);
$assert(
    $estado3 === 0,
    'Cambiar dos insignias a mano por dos campos a mano NO hace saltar el trinquete: el total no se movio'
        . ' (salida ' . $estado3 . ', estado ' . $estadoDe($informe3, 'migrando') . ').'
);

/* -------------------------------------------------------------------------
 * 4. LO QUE EL TOTAL SOLO NO VERIA: `script` e `interpolacion` son fallo vivo y
 *    llevan techo propio.
 * ---------------------------------------------------------------------- */

$root4 = $tmpRoot . '/caso4/modules';
$base4 = $tmpRoot . '/caso4/base.json';
@mkdir($root4, 0777, true);
$crearPaquete($root4, 'con_paleta', $envolver($MATIZ_DE_PALETA));
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($auditScript)
    . ' --escribir-linea-base --modules=' . escapeshellarg($root4) . ' --base=' . escapeshellarg($base4) . ' 2>&1');
$antes4 = json_decode((string) file_get_contents($base4), true);

$crearPaquete($root4, 'con_paleta', $envolver($INTERPOLACION));
[$estado4, $informe4] = $correrTrinquete($root4, $base4);
$filaMedida = null;
foreach ((array) ($informe4['modulos'] ?? []) as $fila) {
    if (is_array($fila) && ($fila['slug'] ?? null) === 'con_paleta') {
        $filaMedida = $fila;
    }
}
$assert(
    (int) ($antes4['modulos']['con_paleta']['roto'] ?? -1) === 0 && (int) ($filaMedida['roto'] ?? -1) > 0,
    'Cambiar un matiz de paleta por una clase interpolada sube `roto` (' . (int) ($antes4['modulos']['con_paleta']['roto'] ?? -1)
        . ' -> ' . (int) ($filaMedida['roto'] ?? -1) . ').'
);
$assert(
    $estado4 === 1 && $estadoDe($informe4, 'con_paleta') === 'empeora',
    'Y el trinquete SALTA aunque el total no crezca: un fallo vivo no se cambia por un desvio estetico'
        . ' (salida ' . $estado4 . ').'
);

/* -------------------------------------------------------------------------
 * 5. UN PAQUETE QUE MEJORA NO ROMPE NADA -- y su techo no baja solo.
 * ---------------------------------------------------------------------- */

$root5 = $tmpRoot . '/caso5/modules';
$base5 = $tmpRoot . '/caso5/base.json';
@mkdir($root5, 0777, true);
$crearPaquete($root5, 'mejorando', $envolver($INSIGNIA_A_MANO, $MATIZ_DE_PALETA, $BOTON_A_MANO));
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($auditScript)
    . ' --escribir-linea-base --modules=' . escapeshellarg($root5) . ' --base=' . escapeshellarg($base5) . ' 2>&1');
$techo5 = (int) (json_decode((string) file_get_contents($base5), true)['modulos']['mejorando']['total'] ?? -1);

$crearPaquete($root5, 'mejorando', $envolver($LIMPIO));
[$estado5, $informe5] = $correrTrinquete($root5, $base5);
$assert(
    $estado5 === 0 && $estadoDe($informe5, 'mejorando') === 'mejora',
    'Un paquete que MEJORA no rompe nada; se marca como mejora (salida ' . $estado5 . ', estado '
        . $estadoDe($informe5, 'mejorando') . ').'
);
$techo5despues = (int) (json_decode((string) file_get_contents($base5), true)['modulos']['mejorando']['total'] ?? -1);
$assert(
    $techo5despues === $techo5 && $techo5 > 0,
    'Y la linea base NO ha bajado sola al ejecutarla: sigue en ' . $techo5despues . '. Bajarla sola borraria la'
        . ' evidencia de la mejora y dejaria sitio para una regresion posterior bajo el techo viejo.'
);

/* El gesto explicito SI la baja, y sin pedir nada: bajar un techo es seguro. */
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($auditScript)
    . ' --escribir-linea-base --modules=' . escapeshellarg($root5) . ' --base=' . escapeshellarg($base5) . ' 2>&1',
    $salida5, $gesto5);
$assert(
    $gesto5 === 0 && (int) (json_decode((string) file_get_contents($base5), true)['modulos']['mejorando']['total'] ?? -1) === 0,
    'El gesto explicito `--escribir-linea-base` baja el techo de un paquete que mejora sin pedir nada.'
);

/* -------------------------------------------------------------------------
 * 6. SUBIR UN TECHO EXIGE UN MOTIVO ESCRITO, Y EL MOTIVO SE GRABA.
 *
 * Es lo que impide que la linea base se actualice sin querer: un
 * `--escribir-linea-base` de tramite no puede tapar una regresion.
 * ---------------------------------------------------------------------- */

$root6 = $tmpRoot . '/caso6/modules';
$base6 = $tmpRoot . '/caso6/base.json';
@mkdir($root6, 0777, true);
$crearPaquete($root6, 'sube', $envolver($INSIGNIA_A_MANO));
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($auditScript)
    . ' --escribir-linea-base --modules=' . escapeshellarg($root6) . ' --base=' . escapeshellarg($base6) . ' 2>&1');

$crearPaquete($root6, 'sube', $envolver($INSIGNIA_A_MANO, $BOTON_A_MANO));
$copia6 = (string) file_get_contents($base6);
$salida6 = [];
$estado6 = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($auditScript)
    . ' --escribir-linea-base --modules=' . escapeshellarg($root6) . ' --base=' . escapeshellarg($base6) . ' 2>&1',
    $salida6, $estado6);
$assert(
    $estado6 === 2 && (string) file_get_contents($base6) === $copia6,
    'Grabar una linea base que SUBE un techo se rechaza sin --motivo, y el fichero queda intacto (salida ' . $estado6 . ').'
);

$salida6b = [];
$estado6b = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($auditScript)
    . ' --escribir-linea-base --motivo=' . escapeshellarg('rediseno del listado, se migra en el siguiente lote')
    . ' --modules=' . escapeshellarg($root6) . ' --base=' . escapeshellarg($base6) . ' 2>&1', $salida6b, $estado6b);
$grabado6 = json_decode((string) file_get_contents($base6), true);
$assert(
    $estado6b === 0 && str_contains((string) ($grabado6['modulos']['sube']['deuda_aceptada'] ?? ''), 'siguiente lote'),
    'Con --motivo si se graba, Y EL MOTIVO QUEDA ESCRITO en el fichero versionado: "'
        . (string) ($grabado6['modulos']['sube']['deuda_aceptada'] ?? '(nada)') . '".'
);

/* -------------------------------------------------------------------------
 * 7. BORRAR O RENOMBRAR UN PAQUETE NO ROMPE LA HERRAMIENTA NI DEJA UNA FILA
 *    FANTASMA MUDA.
 * ---------------------------------------------------------------------- */

$root7 = $tmpRoot . '/caso7/modules';
$base7 = $tmpRoot . '/caso7/base.json';
@mkdir($root7, 0777, true);
$crearPaquete($root7, 'se_va', $envolver($INSIGNIA_A_MANO));
$crearPaquete($root7, 'se_queda', $envolver($MATIZ_DE_PALETA));
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($auditScript)
    . ' --escribir-linea-base --modules=' . escapeshellarg($root7) . ' --base=' . escapeshellarg($base7) . ' 2>&1');

$rrmdir($root7 . '/se_va');
[$estado7, $informe7, $texto7] = $correrTrinquete($root7, $base7);
$assert(
    $estado7 === 0,
    'Borrar un paquete NO rompe la herramienta ni la pone roja (salida ' . $estado7 . ').'
);
$assert(
    $estadoDe($informe7, 'se_va') === 'huerfano',
    'La fila del paquete borrado se nombra como HUERFANA en vez de quedarse muda (estado '
        . $estadoDe($informe7, 'se_va') . ').'
);

/* Renombrar es borrar + estrenar, y eso es lo que se ve: el nombre viejo queda
 * huerfano y el nuevo entra por la puerta de los nuevos. Se deja escrito porque
 * es el unico caso en que un renombrado con deuda hereda un techo cero. */
$crearPaquete($root7, 'se_va_v2', $envolver($INSIGNIA_A_MANO));
[$estado7b, $informe7b] = $correrTrinquete($root7, $base7);
$assert(
    $estado7b === 1 && $estadoDe($informe7b, 'se_va') === 'huerfano' && $estadoDe($informe7b, 'se_va_v2') === 'nuevo',
    'Renombrar un paquete con deuda se lee como borrado + estreno: el nombre nuevo arranca con techo cero'
        . ' (se_va=' . $estadoDe($informe7b, 'se_va') . ', se_va_v2=' . $estadoDe($informe7b, 'se_va_v2') . ').'
);

/* -------------------------------------------------------------------------
 * 8. LA PUERTA: el validador de manifiestos reparte error y aviso.
 * ---------------------------------------------------------------------- */

$root8 = $tmpRoot . '/caso8/modules';
$base8 = $tmpRoot . '/caso8/base.json';
@mkdir($root8, 0777, true);
$crearPaquete($root8, 'registrado', $envolver($INSIGNIA_A_MANO, $MATIZ_DE_PALETA));
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($auditScript)
    . ' --escribir-linea-base --modules=' . escapeshellarg($root8) . ' --base=' . escapeshellarg($base8) . ' 2>&1');

$correrValidador = static function (string $modulesRoot, string $base) use ($validatorScript): array {
    $out = [];
    $status = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($validatorScript) . ' '
        . escapeshellarg($modulesRoot) . ' ' . escapeshellarg($base) . ' 2>&1', $out, $status);

    return [$status, implode("\n", $out)];
};

[$estado8, $texto8] = $correrValidador($root8, $base8);
$assert(
    $estado8 === 0,
    'El validador pasa sobre un arbol cuya deuda esta registrada en la linea base (salida ' . $estado8 . ').'
);
$assert(
    str_contains($texto8, 'desvíos de UI ya registrados'),
    'Y la deuda registrada se dice como AVISO, no como error.'
);

$crearPaquete($root8, 'intruso', $envolver($BOTON_A_MANO));
[$estado8b, $texto8b] = $correrValidador($root8, $base8);
$assert(
    $estado8b === 1 && str_contains($texto8b, 'modules/intruso: paquete NUEVO'),
    'El validador FALLA con un paquete nuevo que escribe su UI a mano (salida ' . $estado8b . ').'
);

$rrmdir($root8 . '/intruso');
$crearPaquete($root8, 'registrado', $envolver($INSIGNIA_A_MANO, $MATIZ_DE_PALETA, $BOTON_A_MANO));
[$estado8c, $texto8c] = $correrValidador($root8, $base8);
$assert(
    $estado8c === 1 && str_contains($texto8c, 'modules/registrado: la conformidad de UI EMPEORA'),
    'El validador FALLA con un paquete registrado que empeora (salida ' . $estado8c . ').'
);

$crearPaquete($root8, 'registrado', $envolver($LIMPIO));
[$estado8d, $texto8d] = $correrValidador($root8, $base8);
$assert(
    $estado8d === 0 && str_contains($texto8d, 'ha MEJORADO'),
    'Y con un paquete que MEJORA pasa, avisando de que hay que bajar su techo (salida ' . $estado8d . ').'
);

/* -------------------------------------------------------------------------
 * 9. EL ARBOL REAL DE HOY PASA. Esta es la afirmacion que importa: si falla, o
 *    la linea base esta mal grabada o el criterio no es el mismo que mide.
 * ---------------------------------------------------------------------- */

$assert(is_file($lineaBaseReal), 'La linea base vive en scripts/module_ui_primitives_baseline.json y esta versionada.');

$comienzo = microtime(true);
[$estadoReal, $informeReal, $textoReal] = $correrTrinquete($baseDir . '/modules', $lineaBaseReal);
$segundos = microtime(true) - $comienzo;

$rojosReales = [];
foreach ((array) ($informeReal['modulos'] ?? []) as $fila) {
    if (is_array($fila) && in_array($fila['estado'] ?? '', ['nuevo', 'empeora'], true)) {
        $rojosReales[] = (string) ($fila['slug'] ?? '?') . ' (' . (string) ($fila['estado'] ?? '') . ': '
            . (string) ($fila['motivo'] ?? '') . ')';
    }
}
$assert(
    $estadoReal === 0 && $rojosReales === [],
    'Los ' . (int) ($informeReal['paquetes'] ?? 0) . ' paquetes de modules/ PASAN hoy con su linea base grabada.'
        . ($rojosReales === [] ? '' : ' Rojos: ' . implode(' | ', array_slice($rojosReales, 0, 8))),
);

/* Una herramienta lenta no se ejecuta, y una que no se ejecuta no es una
 * puerta. El techo es generoso a proposito -una maquina cargada no deberia
 * poner la guarda roja-, pero deja registrado el orden de magnitud. */
$assert(
    $segundos < 15.0,
    sprintf('Recorrer los 82 paquetes cuesta %.2f s: sigue siendo un comando que se ejecuta a mano sin pensarlo.', $segundos)
);

echo PHP_EOL . ($failures === 0
    ? 'OK: el trinquete de UI por modulo cierra la puerta y no la atranca.'
    : "FALLOS: {$failures}") . PHP_EOL;

exit($failures === 0 ? 0 : 1);
