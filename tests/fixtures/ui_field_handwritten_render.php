<?php

declare(strict_types=1);

/**
 * Fixture de los CAMPOS ESCRITOS A MANO — los 1.093 que la primitiva no ha
 * migrado todavía.
 *
 * QUÉ MONTA. Las etiquetas `<input>`, `<select>` y `<textarea>` EXTRAÍDAS
 * LITERALMENTE de vistas reales del core, con su atributo `class` tal cual lo
 * escribió el autor -`border border-neutral`, `border border-secondary/20`,
 * `border border-secondary/15`...-, dentro del mismo esqueleto de página que
 * usa la aplicación: `html[data-ds-v2="1"]`, `#main-content` y las cuatro
 * hojas reales, con el tema publicado compilado a variables.
 *
 * POR QUÉ NO SE EJECUTA LA VISTA ENTERA. `views/prospectos.php` y compañía
 * abren `$pdo` en su cabecera. Aquí no hace falta: lo que decide el color del
 * borde de un campo sin migrar no es ninguna variable de la vista, es la
 * cascada entre la clase escrita a mano y la regla global de
 * `theme-runtime-v2.css` -sin capa y con `!important`-, que gana siempre. Por
 * eso se extrae la etiqueta y se rinde tal cual: el sujeto de la medida es su
 * atributo `class` frente al token, y eso viaja entero en la etiqueta.
 *
 * QUÉ SE EXCLUYE, Y POR QUÉ NO ES UN FILTRO A CONVENIENCIA:
 *
 *  - `type="hidden"`: no se ve, no tiene borde que medir.
 *  - lo que YA pasa por la primitiva (`ui-field` / `ui_field_classes(`): esos
 *    son los 21 migrados, y su borde lo mide
 *    `ui_field_focus_contrast_render_test.js`. Aquí se miden los OTROS.
 *  - las etiquetas con islas PHP dentro: no se pueden rendir sin la vista.
 *  - `data-core-select`: en ejecución CoreSelect sustituye el `<select>` por
 *    su propio disparador, cuyo borde sale de `--core-select-trigger-border`.
 *    Medir el `<select>` nativo que queda en el marcado mediría algo que el
 *    usuario no llega a ver.
 *
 * CADA CAMPO SE RINDE DOS VECES: sobre `surface.card` y sobre
 * `surface.sunken`. WCAG 1.4.11 mide el contorno contra lo que tiene al lado,
 * y un campo del CRM aparece sobre las dos superficies -tarjeta y barra de
 * filtros-. El relleno del propio campo lo impone la misma regla global
 * (`component.input.background`), así que se mide también contra él.
 *
 * Argumento 1: `page` para el documento completo; vacío emite sólo el
 * fragmento.
 */

$baseDir = dirname(__DIR__, 2);

/*
 * LAS CABEZAS DE LA DEUDA, CALCULADAS, NO ESCRITAS A MANO.
 *
 * Antes eran tres nombres fijos -`configuracion_api`, `prospectos`,
 * `booking_panel`-. El primer lote que migro una de ellas vacio la muestra y
 * la prueba fallo por falta de sujetos, no por un defecto: la lista fija
 * apuntaba justo a lo que la serie esta retirando.
 *
 * Asi que la muestra se calcula: se cuentan los campos escritos a mano de cada
 * vista con el mismo criterio que `ui_field_handwritten_guard_test.php` y se
 * toman las CUATRO cabezas que queden. Mientras haya deuda, la fixture mide la
 * peor parte de la deuda; cuando no quede, no habra nada que medir y la prueba
 * lo dira con su cifra en vez de con una lista obsoleta.
 */
$censo = [];
$directorio = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($baseDir . '/views', FilesystemIterator::SKIP_DOTS)
);
foreach ($directorio as $fileInfo) {
    if (!$fileInfo->isFile() || strtolower($fileInfo->getExtension()) !== 'php') {
        continue;
    }
    $ruta = str_replace('\\', '/', $fileInfo->getPathname());
    $relativa = ltrim(substr($ruta, strlen($baseDir)), '/');
    $texto = (string) file_get_contents($ruta);
    if (preg_match_all('~<(input|select|textarea)\b[^>]*>~i', $texto, $etiquetas) === 0) {
        continue;
    }
    $cuenta = 0;
    foreach ($etiquetas[0] as $etiqueta) {
        if (preg_match('~type\s*=\s*["\'](hidden|checkbox|radio|range|color)["\']~i', $etiqueta) === 1) {
            continue;
        }
        if (str_contains($etiqueta, 'ui-field') || str_contains($etiqueta, 'ui_field_classes')) {
            continue;
        }
        $cuenta++;
    }
    if ($cuenta > 0) {
        $censo[$relativa] = $cuenta;
    }
}
arsort($censo);
/*
 * La deuda TOTAL viaja al navegador. Sin ella la prueba tendria que llevar un
 * suelo de muestra escrito a mano y bajarlo en cada lote -que es una tarea que
 * se olvida-, o dejarlo alto y fallar cuando la migracion avanza, que es
 * exactamente lo que hizo. Con la cifra, el suelo se calcula: mientras haya
 * deuda de sobra se exige una muestra ancha; cuando quede poca, se exige toda.
 */
$deudaCore = array_sum($censo);

/*
 * CUANTAS CABEZAS SE TOMAN: LAS QUE HAGAN FALTA, NO SEIS.
 *
 * Habia aqui un `array_slice($censo, 0, 6)`, y ese seis era el defecto. El
 * suelo de la prueba se calcula sobre la deuda TOTAL -60 sitios mientras
 * quede deuda de sobra-, pero la muestra salia de un numero FIJO de vistas.
 * Mientras las cabezas eran gordas -82, 67, 63, 62, 60, 50- seis bastaban de
 * sobra; segun la serie las va vaciando, seis cabezas dejan de dar 60 sitios.
 * MEDIDO: al migrar `clientes/detalle` y `gestion_gastos` las seis cabezas
 * pasaron a rendir 58 sitios y la prueba se puso roja SIN QUE HUBIERA NINGUN
 * DEFECTO DE CONTRASTE. Es el mismo fallo que el comentario de arriba dice
 * haber corregido -una lista fija apuntando justo a lo que la serie retira-,
 * sobrevivido en forma de numero en vez de en forma de nombres.
 *
 * Asi que la muestra se toma por COBERTURA: se van anadiendo cabezas, de
 * mayor a menor, hasta reunir sitios distintos de sobra para el suelo. El
 * minimo de seis vistas se conserva para que la muestra siga siendo ancha
 * cuando las cabezas sean grandes. Ahora si baja solo: cuando la deuda no de
 * para el suelo, el suelo baja con ella y la muestra se agota sin fallar.
 */
$SITIOS_OBJETIVO = 72; // el suelo de la prueba es 60; el margen absorbe las
                       // lineas que llevan varios controles y comparten origen.
$VISTAS_MINIMAS = 6;

$campos = [];
$origenesVistos = [];
foreach (array_keys($censo) as $indiceVista => $vista) {
    if ($indiceVista >= $VISTAS_MINIMAS && count($origenesVistos) >= $SITIOS_OBJETIVO) {
        break;
    }
    $source = (string) file_get_contents($baseDir . '/' . $vista);
    if (preg_match_all('~<(input|select|textarea)\b[^>]*>~i', $source, $matches, PREG_OFFSET_CAPTURE) === 0) {
        continue;
    }
    foreach ($matches[0] as $index => [$tag, $offset]) {
        $etiqueta = strtolower($matches[1][$index][0]);
        if (str_contains($tag, '<?')) {
            continue;
        }
        // Los cinco tipos que la regla global de `theme-runtime-v2.css`
        // excluye con su cadena de `:not([type=...])`. No es un filtro a
        // conveniencia: una casilla, un radio, un deslizador y un selector de
        // color NO se identifican por un contorno -lo hacen por su relleno,
        // que es lo que `accent-color` pinta-, y un `hidden` no se ve. La
        // primitiva los aparta por lo mismo, en `.ui-field--choice`.
        if (preg_match('~type\s*=\s*["\'](hidden|checkbox|radio|range|color)["\']~i', $tag) === 1) {
            continue;
        }
        if (str_contains($tag, 'ui-field') || str_contains($tag, 'ui_field_classes')) {
            continue;
        }
        if (str_contains($tag, 'data-core-select')) {
            continue;
        }
        if (preg_match('~\bclass\s*=\s*"([^"]*)"~', $tag, $clase) !== 1) {
            continue;
        }
        /*
         * UN CAMPO QUE NO SE VE NO TIENE BORDE QUE MEDIR, Y CONTABA IGUAL.
         *
         * El sondeo del navegador descarta lo que resuelve a `display:none`
         * -no tiene caja-, pero esta fixture lo metia en la muestra y lo
         * contaba para su objetivo de cobertura. MEDIDO: de los 72 sitios que
         * la muestra reunia, 13 llevaban `hidden` en la clase -los almacenes
         * ocultos de Tagify, los espejos de editor- y el navegador devolvia
         * 59. El suelo de la prueba pedia 60 y se ponia roja SIN NINGUN
         * DEFECTO DE CONTRASTE: las cinco comprobaciones de borde seguian en
         * verde. La cuenta de la muestra y la del sondeo tienen que mirar lo
         * mismo, o el objetivo de cobertura no significa nada.
         *
         * Con el descarte aqui, el bucle sigue tomando cabezas hasta reunir 72
         * sitios QUE SE MIDEN, y el suelo vuelve a decir lo que dice: cuanta
         * superficie real cubre la medida.
         */
        if (preg_match('~(?:^|\s)(?:hidden|sr-only)(?:\s|$)~', $clase[1]) === 1) {
            continue;
        }
        $linea = substr_count(substr($source, 0, $offset), "\n") + 1;
        $origenesVistos[$vista . ':' . $linea] = true;
        $campos[] = [
            'origen' => $vista . ':' . $linea,
            'etiqueta' => $etiqueta,
            'clase' => $clase[1],
            'tag' => $tag,
        ];
    }
}

if ($campos === []) {
    fwrite(STDERR, "No se extrajo ningún campo escrito a mano de las vistas declaradas\n");
    exit(1);
}

/*
 * LA DEUDA QUE SE PUEDE MEDIR NO ES LA DEUDA, Y EL SUELO SE CALCULABA SOBRE LA
 * QUE NO.
 *
 * `$deudaCore` cuenta TODOS los campos escritos a mano. Esta fixture no puede
 * rendir todos: descarta la etiqueta con isla PHP -no se puede evaluar aqui-,
 * la que engancha CoreSelect -su marcado lo pone el runtime-, la que no
 * declara `class`, los cinco tipos sin contorno y la que sale oculta. Mientras
 * la deuda era enorme la diferencia no se notaba; segun la serie la vacia, lo
 * que queda es cada vez mas isla PHP y menos etiqueta literal.
 *
 * MEDIDO en este lote: 264 campos de deuda en el core -398 con lo declarado-,
 * y el censo ENTERO rinde 59 sitios que un navegador pueda medir. El suelo
 * pedia 60 y la prueba se ponia roja SIN NINGUN DEFECTO DE CONTRASTE: las
 * cinco comprobaciones de borde seguian en verde. Es el mismo defecto que ya
 * se corrigio dos veces en esta fixture -una lista fija de vistas, y despues
 * un numero fijo de cabezas- sobrevivido una tercera vez en la BASE del
 * calculo.
 *
 * Asi que ademas de la deuda viaja la deuda MEDIBLE, con los mismos filtros
 * que la muestra. El suelo se calcula sobre ella y la prueba exige que la
 * muestra las cubra TODAS cuando no llegan a 60. Cegar la fixture no lo
 * satisface: si dejara de ver etiquetas, medible y muestra caerian a la vez, y
 * la deuda declarada -que sale del mismo censo, sin filtrar- delataria la
 * diferencia.
 */
$medibles = [];
foreach (array_keys($censo) as $vista) {
    $source = (string) file_get_contents($baseDir . '/' . $vista);
    if (preg_match_all('~<(input|select|textarea)\b[^>]*>~i', $source, $todas, PREG_OFFSET_CAPTURE) === 0) {
        continue;
    }
    foreach ($todas[0] as [$tag, $offset]) {
        if (str_contains($tag, '<?')
            || preg_match('~type\s*=\s*["\'](hidden|checkbox|radio|range|color)["\']~i', $tag) === 1
            || str_contains($tag, 'ui-field')
            || str_contains($tag, 'ui_field_classes')
            || str_contains($tag, 'data-core-select')
            || preg_match('~\bclass\s*=\s*"([^"]*)"~', $tag, $clase) !== 1
            || preg_match('~(?:^|\s)(?:hidden|sr-only)(?:\s|$)~', $clase[1]) === 1
        ) {
            continue;
        }
        $medibles[$vista . ':' . (substr_count(substr($source, 0, $offset), "\n") + 1)] = true;
    }
}
$deudaMedible = count($medibles);


$cerrar = static fn (string $etiqueta): string => $etiqueta === 'input' ? '' : '</' . $etiqueta . '>';

$bloque = static function (string $superficie, array $campos) use ($cerrar): string {
    $html = '<div data-superficie="' . $superficie . '" style="background:var(--ds-semantic-surface-'
        . $superficie . ');padding:16px">';
    foreach ($campos as $indice => $campo) {
        $id = 'campo-' . $superficie . '-' . $indice;
        // El `id` se INYECTA, no se reemplaza: si la etiqueta ya trae uno, el
        // primero que aparece es el que vale en HTML, así que el sondeo
        // encuentra el suyo sin alterar el resto de atributos.
        $tag = preg_replace('~^<([a-z]+)~i', '<$1 id="' . $id . '"', $campo['tag'], 1) ?? $campo['tag'];
        /*
         * SE QUITA `autofocus`, Y NO ES UN FILTRO A CONVENIENCIA.
         *
         * Aqui se rinden decenas de campos en la MISMA pagina y el sujeto de
         * la medida es el borde EN REPOSO. Un `autofocus` heredado de la vista
         * hace que el navegador enfoque ese campo y lo mida con el borde de
         * FOCO -#2F63D9-, que es otro estado y otra prueba. MEDIDO: con dos
         * campos `autofocus` en la muestra, la comprobacion de "un solo color"
         * fallaba una de cada cinco ejecuciones segun le diera tiempo al foco
         * a asentarse antes del sondeo. Una guarda intermitente se acaba
         * ignorando, asi que se retira la causa en vez del sintoma. El borde
         * de foco lo mide `ui_field_focus_contrast_render_test.js`.
         */
        $tag = (string) preg_replace('~\s+autofocus(?==|\b)(?:="[^"]*")?~i', '', $tag);
        $html .= '<div style="margin:8px 0" data-origen="' . htmlspecialchars($campo['origen'], ENT_QUOTES) . '">'
            . $tag . $cerrar($campo['etiqueta']) . '</div>';
    }
    return $html . '</div>';
};

$fragment = $bloque('card', $campos) . $bloque('sunken', $campos);

if ((string) ($argv[1] ?? '') !== 'page') {
    echo $fragment;
    return;
}

require_once $baseDir . '/src/Themes/ThemeSchema.php';
require_once $baseDir . '/src/Themes/ThemeResolver.php';
require_once $baseDir . '/src/Themes/ThemeCompiler.php';
$themeDefinition = json_decode((string) file_get_contents($baseDir . '/themes/nexo-foundation.json'), true);
$resolvedTheme = (new \App\Themes\ThemeResolver())->resolve(is_array($themeDefinition) ? $themeDefinition : []);
$themeCss = (new \App\Themes\ThemeCompiler())->compileCss($resolvedTheme['tokens'], ':root');

$links = '';
foreach ([
    'assets/css/core-pines.css',
    'assets/css/compiled.css',
    'assets/css/theme-runtime-v2.css',
    'assets/css/crm-compact-base.css',
] as $sheet) {
    $links .= '<link rel="stylesheet" href="file://' . $baseDir . '/' . $sheet . '">' . "\n";
}

echo '<!DOCTYPE html><html lang="es" data-ds-v2="1" data-ds-theme="nexo" data-ds-appearance="light"><head><meta charset="utf-8">' . "\n"
    . $links
    . '<style>' . $themeCss . '</style>' . "\n"
    . '<style>:root{--color-primary:#17191C;--color-secondary:#636870;--color-tertiary:#FF6A00;'
    . '--color-neutral:#F2F3F5;--color-surface:#FFFFFF;--font-body:sans-serif;--font-display:sans-serif;'
    . '--font-label:monospace;--radius-sm:4px;--radius-md:6px;--radius-lg:10px}'
    . 'body{margin:0;background:var(--color-neutral)}</style>' . "\n"
    . '</head><body class="admin-workspace" data-deuda-core="' . $deudaCore . '" data-deuda-medible="' . $deudaMedible . '"><div id="main-content">' . $fragment . '</div>'
    . '<pre id="probe-out" style="position:fixed;left:-9999px"></pre>'
    . '</body></html>';
