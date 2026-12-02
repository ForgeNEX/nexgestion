<?php

declare(strict_types=1);

/**
 * EL ESTADO DE UN FORMULARIO SE PINTA UNA SOLA VEZ.
 *
 * ---------------------------------------------------------------------------
 * QUE SE MIDIO
 * ---------------------------------------------------------------------------
 * La columna «Estado» del listado de formularios pintaba el MISMO dato de dos
 * maneras segun el permiso:
 *
 *   sin permiso   `<span>` con `ui_badge_classes($tono, 'soft', 'sm')`, o sea
 *                 la primitiva.
 *   con permiso   `<select class="formularios-status-badge status-published">`,
 *                 cuyo color salia de tres reglas del `<style>` de la propia
 *                 vista con `rgba(148,163,184,.12)`, `rgba(16,185,129,.12)` y
 *                 `rgba(245,158,11,.12)` escritos a mano.
 *
 * Dos cosas mal a la vez: el mismo formulario se veia de un color distinto
 * segun quien lo mirara, y cambiar el tono de un estado exigia tocar dos
 * ficheros. Y el segundo no lo veia ninguna guarda: la del boton y la de la
 * insignia leen el atributo `class`, y un color escrito en una hoja de la
 * vista no esta ahi.
 *
 * ---------------------------------------------------------------------------
 * QUE VIGILA ESTA PRUEBA
 * ---------------------------------------------------------------------------
 * Que el color de los dos caminos sale de `formularios_form_status_options()`,
 * y que la hoja de la vista se queda SOLO con la geometria que la primitiva no
 * da -la capsula de 152 px-. La hoja no esta en ninguna capa, asi que gana a
 * `@layer utilities`: si una propiedad de color vuelve a esa hoja, vuelve a
 * pisar a la primitiva sin que nada lo diga.
 */

require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../src/Forms/lib.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$vista = (string) file_get_contents(__DIR__ . '/../views/formularios/manage.php');

/* -------------------------------------------------------------------------
 * 1. Un solo origen para el tono.
 * ---------------------------------------------------------------------- */

$opciones = formularios_form_status_options();
$assert(
    array_keys($opciones) === ['draft', 'published', 'archived'],
    'El catalogo de estados sigue siendo draft/published/archived, que es lo que valida FormsDomainService.'
);

foreach ($opciones as $clave => $meta) {
    $assert(
        isset($meta['tone'], $meta['class'], $meta['skin']),
        "El estado `{$clave}` publica tono, insignia entera y piel suelta."
    );
    $assert(
        $meta['class'] === ui_badge_classes((string) $meta['tone'], 'soft', 'sm'),
        "El estado `{$clave}` compone su insignia con la primitiva, no a mano."
    );
    $assert(
        $meta['skin'] === ui_badge_skin_classes((string) $meta['tone'], 'soft'),
        "El estado `{$clave}` toma su piel suelta del MISMO tono que la insignia: los dos caminos no pueden divergir."
    );
    $assert(
        str_contains((string) $meta['class'], (string) $meta['skin']),
        "El estado `{$clave}`: la insignia entera CONTIENE la piel suelta, asi que las dos pintan el mismo color."
    );
}

/* -------------------------------------------------------------------------
 * 2. La vista usa ese origen en sus dos caminos.
 * ---------------------------------------------------------------------- */

$assert(
    str_contains($vista, 'class="formularios-status-badge <?php echo s((string) ($statusMeta[\'skin\'] ?? \'\')); ?>"'),
    'La pildora desplegable toma su color de la primitiva, no de un modificador local.'
);
$assert(
    str_contains($vista, '$statusMeta[\'class\'] ?? ui_badge_classes('),
    'La insignia de solo lectura sigue saliendo de la primitiva.'
);
$assert(
    !preg_match('/status-(draft|published|archived)/', str_replace('* `status-draft`/`status-published`/`status-archived`', '', $vista)),
    'Ya no queda ningun modificador `status-*`: ni en el marcado, ni en la hoja, ni en el repintado de JavaScript.'
);

/* -------------------------------------------------------------------------
 * 3. La hoja de la vista no decide ni un color.
 *
 * Se mira el bloque `<style>` entero y se exige que ninguna regla de la
 * pildora declare una propiedad de color. `box-shadow` del foco SI se acepta:
 * es la senal de foco, sale del token `--color-tertiary` y la primitiva de
 * insignia no la cubre.
 * ---------------------------------------------------------------------- */

preg_match('#<style>(.*?)</style>#s', $vista, $bloque);
$hoja = $bloque[1] ?? '';
$assert($hoja !== '', 'La vista sigue teniendo su hoja local, que es donde vive la geometria.');

preg_match_all('#\.formularios-status-badge[^{]*\{([^}]*)\}#s', $hoja, $reglas);
$declaracionesDeColor = [];
foreach ($reglas[1] ?? [] as $indice => $cuerpo) {
    foreach (preg_split('/;\s*/', $cuerpo) ?: [] as $declaracion) {
        $declaracion = trim($declaracion);
        if ($declaracion === '') {
            continue;
        }
        [$propiedad] = array_pad(explode(':', $declaracion, 2), 2, '');
        $propiedad = strtolower(trim($propiedad));
        if (in_array($propiedad, ['background', 'background-color', 'color', 'border-color', 'border'], true)) {
            $declaracionesDeColor[] = trim($reglas[0][$indice]) . ' -> ' . $declaracion;
        }
    }
}
$assert(
    $declaracionesDeColor === [],
    'Ninguna regla de `.formularios-status-badge` declara color, fondo ni borde: esa hoja NO esta en ninguna capa y ganaria a la primitiva.'
        . ($declaracionesDeColor === [] ? '' : ' Encontradas: ' . implode(' | ', array_slice($declaracionesDeColor, 0, 4))),
);
$assert(
    str_contains($hoja, 'min-width: 152px'),
    'La hoja conserva la geometria que la primitiva no da: la capsula de 152 px que sostiene el ancho de la columna.'
);

/* -------------------------------------------------------------------------
 * 4. El repintado del navegador usa el mismo color, y llega como dato.
 * ---------------------------------------------------------------------- */

$assert(
    str_contains($vista, '<script type="application/json" id="formularios-manage-status-skin-json">'),
    'Los colores viajan al navegador como JSON, no como isla PHP dentro de un literal JavaScript.'
);
$assert(
    str_contains($vista, 'function formulariosManageStatusSkins()')
        && str_contains($vista, 'formulariosManageStatusSkins()'),
    'El repintado lee ese dato en vez de intercambiar modificadores locales.'
);

echo $failures === 0
    ? PHP_EOL . 'OK: el estado de un formulario se pinta desde un solo origen.' . PHP_EOL
    : PHP_EOL . "FALLOS: {$failures}" . PHP_EOL;

exit($failures === 0 ? 0 : 1);
