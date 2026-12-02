<?php

declare(strict_types=1);

/**
 * FIXTURE DE LA GEOMETRIA QUE DECIDE UNA HOJA ESCRITA DENTRO DE LA VISTA.
 *
 * ---------------------------------------------------------------------------
 * QUE MONTA, Y POR QUE NO SIRVE NINGUNA FIXTURE ANTERIOR
 * ---------------------------------------------------------------------------
 * `ui_field_handwritten_render.php` extrae etiquetas sueltas y las rinde
 * contra las cuatro hojas de la aplicacion. Eso basta para medir el COLOR del
 * borde, que lo decide una regla global, pero no sirve aqui: el sujeto de esta
 * medida es una hoja de componente escrita DENTRO de la propia vista, en un
 * `<style>` SIN CAPA, cuyas reglas son de DESCENDENCIA
 * -`.billing-new-document input`, `.df-node .box select`-. Sin el contenedor
 * real esas reglas no seleccionan nada y la medida saldria limpia con la
 * pantalla igual de rota.
 *
 * Asi que cada escena declara:
 *
 *   - la VISTA de la que sale, cuyos bloques `<style>` se inlinean VERBATIM
 *     -no una copia: se leen del fichero, asi que la medida sigue al codigo-;
 *   - la ASCENDENCIA real, escrita como la cadena de contenedores que la
 *     vista pone por encima del campo;
 *   - los CAMPOS, extraidos del fuente de la vista por un ancla -un trozo de
 *     atributo que identifica la etiqueta-, con su `class` tal como esta hoy.
 *
 * Las islas PHP se resuelven SOLO si son una llamada a la primitiva
 * (`ui_field_classes`, `ui_field_label_classes`); cualquier otra se descarta.
 * Es lo que permite que la misma fixture mida antes y despues de migrar: antes
 * la etiqueta no tiene isla, despues la tiene y se evalua.
 *
 * ---------------------------------------------------------------------------
 * LIMITES DECLARADOS
 * ---------------------------------------------------------------------------
 *  - Una etiqueta cuyo atributo lleve una comilla suelta dentro de una
 *    expresion regular de JavaScript (`replace(/"/g, ...)`) descuadra el
 *    emparejado de comillas y no se puede extraer. Son dos en
 *    `configuracion_triggers.php` y no estan en ninguna escena.
 *  - Un control que CoreSelect, flatpickr o Tagify sustituyen en ejecucion se
 *    mide como el `<select>`/`<input>` nativo que hay en el marcado. Es lo
 *    correcto para esta medida: lo que se compara es que la CAJA no se mueva
 *    al cambiar de origen de piel, no lo que el usuario acaba viendo.
 *
 * Argumento 1: `page` para el documento completo; vacio emite el fragmento.
 */

$baseDir = dirname(__DIR__, 2);
require_once $baseDir . '/helpers.php';

/* -------------------------------------------------------------------------
 * Lectura del fuente de una vista, cacheada.
 * ---------------------------------------------------------------------- */

$fuentes = [];
$fuente = static function (string $vista) use (&$fuentes, $baseDir): string {
    if (!isset($fuentes[$vista])) {
        $ruta = $baseDir . '/' . $vista;
        $fuentes[$vista] = is_file($ruta) ? (string) file_get_contents($ruta) : '';
    }
    return $fuentes[$vista];
};

/**
 * Los bloques `<style>` de la vista, concatenados VERBATIM.
 *
 * Se leen del fichero en cada ejecucion a proposito: si el lote acota una
 * regla con `:not(.ui-field)` o la retira, la medida lo ve sin tocar la
 * fixture.
 */
$hojaDeLaVista = static function (string $vista) use ($fuente): string {
    $source = $fuente($vista);
    if (preg_match_all('#<style\b[^>]*>(.*?)</style>#si', $source, $bloques, PREG_OFFSET_CAPTURE) === 0) {
        return '';
    }
    /*
     * -----------------------------------------------------------------------
     * UN `<style>` ENTRECOMILLADO NO ES LA HOJA DE ESTA VISTA: ES LA DE OTRO
     * DOCUMENTO.
     * -----------------------------------------------------------------------
     *
     * Esto se descubrio poniendo la prueba ROJA SIN NINGUN DEFECTO, y es la
     * DECIMA de esta serie que falla por el motivo equivocado.
     *
     * Al anadir una escena de `views/partials/campaigns_email_dashboard.php`,
     * CUATRO escenas declaradas INTACTAS -que este lote no toca- se pusieron
     * rojas por `ancho`: 1376 -> 1320 y 1416 -> 1360, exactamente 56 px cada
     * una. Ni un campo se movio; se movio la pagina de medida.
     *
     * MEDIDO, el culpable: esa vista lleva en la linea 1127, DENTRO DE UNA
     * CADENA DE JAVASCRIPT, el `<style>` del documento de VISTA PREVIA DEL
     * CORREO que abre en otra ventana. Ese bloque declara
     * `body{margin:0;padding:28px;...}`, y este recolector -que barre el
     * fichero con una expresion regular- se lo traia y se lo aplicaba al
     * `body` de la pagina de escenas. 28 px por lado son los 56 que perdian
     * todas.
     *
     * El arreglo NO es exceptuar esa vista, igual que la septima y la novena
     * no se arreglaron exceptuando un campo: es que el recolector distinga.
     * Un `<style>` de la vista se escribe en modo plantilla; uno que compone
     * OTRO documento va entrecomillado. Se mira el caracter que precede a la
     * etiqueta: si es una comilla, el bloque no es de esta pagina y no entra.
     *
     * COMPROBADO que discrimina: con el filtro puesto las cuatro escenas
     * intactas vuelven a sus anchos de HEAD, y ninguna hoja que ya entraba
     * deja de entrar.
     */
    $propios = [];
    foreach ($bloques[0] as $indice => $apertura) {
        $anterior = substr($source, 0, (int) $apertura[1]);
        $anterior = rtrim($anterior);
        $ultimo = $anterior === '' ? '' : substr($anterior, -1);
        if ($ultimo === "'" || $ultimo === '"') {
            continue;
        }
        $propios[] = $bloques[1][$indice][0];
    }
    $bloques = [1 => $propios];
    // Una isla PHP dentro de la hoja no se puede evaluar aqui; se descarta,
    // igual que se descarta en el marcado.
    return (string) preg_replace('#<\?(?:php|=).*?(?:\?>|$)#s', '', implode("\n", $bloques[1]));
};

/**
 * Resuelve las islas PHP de un trozo de marcado.
 *
 * Solo se evalua la llamada a la primitiva. Todo lo demas -`s($x)`, un
 * `foreach`, un ternario sobre `$billingForm`- se descarta: no decide
 * geometria y evaluarlo exigiria la base de datos de la vista.
 */
$resolverIslas = static function (string $markup): string {
    return (string) preg_replace_callback(
        '#<\?(?:php\b|=)(.*?)(?:\?>|$)#s',
        static function (array $m): string {
            $cuerpo = trim($m[1]);
            if (preg_match('#\bui_field_(classes|label_classes)\s*\((.*?)\)\s*;?\s*$#s', $cuerpo, $llamada) !== 1) {
                return '';
            }
            $args = [];
            if (preg_match_all("#'([^']*)'|\"([^\"]*)\"#", $llamada[2], $crudos, PREG_SET_ORDER) > 0) {
                foreach ($crudos as $crudo) {
                    $args[] = ($crudo[1] ?? '') !== '' ? $crudo[1] : ($crudo[2] ?? '');
                }
            }
            return $llamada[1] === 'classes'
                ? ui_field_classes(
                    $args[0] ?? 'text',
                    $args[1] ?? 'md',
                    $args[2] ?? 'block',
                    $args[3] ?? 'body'
                )
                : ui_field_label_classes($args[0] ?? 'md');
        },
        $markup
    );
};

/**
 * Extrae del fuente la etiqueta `<$tag ...>` cuyo texto de atributos contiene
 * `$ancla`. La expresion es la misma que usa la guarda del trinquete, asi que
 * lo que aqui se mide es exactamente lo que alli se cuenta.
 */
$etiqueta = static function (string $vista, string $tag, string $ancla, int $orden = 0) use ($fuente): string {
    $source = $fuente($vista);
    $patron = '#<' . $tag . '\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>#si';
    if (preg_match_all($patron, $source, $m, PREG_SET_ORDER) === 0) {
        fwrite(STDERR, "No hay ninguna etiqueta <$tag> en $vista\n");
        exit(1);
    }
    $encontradas = [];
    foreach ($m as $set) {
        if (str_contains($set[1], $ancla)) {
            $encontradas[] = $set[0];
        }
    }
    if (!isset($encontradas[$orden])) {
        fwrite(STDERR, "No se encontro <$tag> con ancla '$ancla' (orden $orden) en $vista\n");
        exit(1);
    }
    return $encontradas[$orden];
};

/** Limpia el pegamento de una plantilla de JavaScript: `' + expr + '`. */
$limpiarJs = static function (string $tag): string {
    $tag = (string) preg_replace("#'\s*\+.*?\+\s*'#s", '', $tag);
    return (string) preg_replace("#\"\s*\+.*?\+\s*\"#s", '', $tag);
};

/**
 * Limpia el pegamento de una CADENA PHP: `' . expr . '`.
 *
 * ---------------------------------------------------------------------------
 * POR QUE HACIA FALTA, Y QUE DESBLOQUEA
 * ---------------------------------------------------------------------------
 * Tres campos del core no viven en modo plantilla sino DENTRO de una cadena
 * PHP que se concatena: el `<select>` de orden de `core_list_complete.php` y
 * los dos de `Por pagina` de auditoria y de las ejecuciones de disparadores.
 * El extractor SI los encuentra -su `->` va dentro de unas comillas dobles,
 * asi que el patron de `$etiqueta` lo consume-, pero la clase salia con el
 * pegamento puesto y la primitiva sin resolver, o sea inmedible.
 *
 * Aqui se resuelve el pegamento con el MISMO criterio que `$resolverIslas`:
 * solo se evalua la llamada a la primitiva; cualquier otra expresion se
 * descarta. Asi la fixture sigue al codigo en los dos modos de escritura.
 *
 * Esto pone en la medida el `<select>` de orden de `core_list_complete.php`,
 * que 13a4689 dejo sin instantanea de firma precisamente por estar escrito en
 * cadenas. La firma no se puede grabar; la GEOMETRIA si, y es la de TODA lista
 * del CRM.
 */
$resolverPegamentoPhp = static function (string $markup): string {
    $markup = (string) preg_replace_callback(
        '#\x27\s*\.\s*(ui_field_(?:classes|label_classes)\s*\((.*?)\))\s*\.\s*\x27#s',
        static function (array $m): string {
            $args = [];
            if (preg_match_all('#\x27([^\x27]*)\x27|"([^"]*)"#', $m[2], $crudos, PREG_SET_ORDER) > 0) {
                foreach ($crudos as $crudo) {
                    $args[] = ($crudo[1] ?? '') !== '' ? $crudo[1] : ($crudo[2] ?? '');
                }
            }
            return str_contains($m[1], 'label_classes')
                ? ui_field_label_classes($args[0] ?? 'md')
                : ui_field_classes(
                    $args[0] ?? 'text',
                    $args[1] ?? 'md',
                    $args[2] ?? 'block',
                    $args[3] ?? 'body'
                );
        },
        $markup
    );
    /*
     * LO QUE QUEDE DE PEGAMENTO SE RETIRA LEYENDO LA CADENA, NO A COMODIN.
     *
     * Un `preg_replace` de `' . ... . '` no vale: `CoreListRenderer::escape(
     * $definition->id . '-sort')` tiene comillas ANIDADAS, y el comodin las
     * empareja mal. MEDIDO: la etiqueta salia con `id="-sort') . '"`, o sea
     * con codigo PHP dentro de un atributo.
     *
     * Aqui se recorre el fragmento como lo que es -un trozo de cadena PHP- y
     * se conserva SOLO lo literal, que es exactamente lo que el navegador
     * recibiria con todas las expresiones vacias. Solo se aplica si hay
     * pegamento; en modo plantilla una comilla suelta es texto legitimo
     * -`x-show="editorTab==='compose'"`- y tocarla romperia la etiqueta.
     */
    if (!str_contains($markup, ". '") && !str_contains($markup, "' .")) {
        return $markup;
    }
    $limpio = '';
    $dentro = true;
    for ($i = 0, $n = strlen($markup); $i < $n; $i++) {
        $c = $markup[$i];
        if ($c === '\\' && $dentro && $i + 1 < $n) {
            $limpio .= $markup[$i + 1];
            $i++;
            continue;
        }
        if ($c === "'") {
            $dentro = !$dentro;
            continue;
        }
        if ($dentro) {
            $limpio .= $c;
        }
    }
    return $limpio;
};

/* -------------------------------------------------------------------------
 * LAS ESCENAS.
 *
 * `ancestros` es la cadena de contenedores TAL COMO LA ESCRIBE LA VISTA, de
 * fuera hacia dentro. `campos` son [etiqueta, ancla, orden, envoltorio].
 * El envoltorio replica el `<label><span>..</span>` real donde lo hay, porque
 * de el sale el `display:block` que la hoja le da al control.
 * ---------------------------------------------------------------------- */

$FACTURACION = 'views/partials/gestion_facturacion.php';
$TRIGGERS = 'views/configuracion_triggers.php';
$ADMIN = 'admin.php';
$WHITEBOARDS = 'views/whiteboards.php';
$TOPBAR = 'views/topbar_icons.php';
$CRMHELP = 'views/partials/crm_help/widget.php';
$MAILSLIDE = 'views/partials/mail_thread_slideover.php';
$INTRANET = 'views/intranet.php';
$CORECHAT = 'views/corechat.php';

$escenas = [
    [
        'id' => 'facturacion/quick-context',
        'vista' => $FACTURACION,
        'ancestros' => ['<aside class="billing-editor-pane min-w-0">', '<section class="billing-quick-context">'],
        'envoltorio' => ['<label><span>Etiqueta</span>', '</label>'],
        'campos' => [
            ['input', 'data-billing-quick-sync="billing-customer-name"'],
            ['select', 'data-billing-quick-sync="billing-doc-type"'],
            ['input', 'data-billing-quick-sync="billing-issue-date"'],
            ['input', 'data-billing-quick-sync="billing-due-date"'],
        ],
    ],
    [
        /*
         * EL CAMPO QUE YA ESTABA MIGRADO Y SEGUIA MANDANDOLO LA HOJA.
         *
         * `billing-customer-name` llama a la primitiva desde el lote anterior,
         * pero vive dentro de `.billing-client-search-shell`, cuya hoja le
         * declara `padding-left: 2.6rem !important` -y `!important` gana a la
         * utilidad `px-3` de `@layer utilities` sin discutir-. Es adopcion a
         * medias, y esta escena existe para que se vea en una medida.
         */
        'id' => 'facturacion/client-search-shell',
        'vista' => $FACTURACION,
        'ancestros' => [
            '<aside class="billing-editor-pane min-w-0">',
            '<label class="space-y-2 text-sm">',
            '<div class="billing-client-search-shell">',
        ],
        'envoltorio' => ['<span class="billing-client-search-icon">&#8981;</span>', ''],
        'campos' => [
            ['input', 'id="billing-customer-name"'],
        ],
    ],
    [
        'id' => 'facturacion/new-document-context',
        'vista' => $FACTURACION,
        'ancestros' => ['<section class="billing-new-document">', '<div class="billing-new-document__context">'],
        'envoltorio' => ['<label><span>Etiqueta</span>', '</label>'],
        'campos' => [
            ['select', 'data-billing-new-field="customer_name"'],
            ['select', 'data-billing-new-field="doc_type"'],
            ['input', 'data-billing-new-field="issue_date"'],
            ['input', 'data-billing-new-field="due_date"'],
        ],
    ],
    [
        'id' => 'facturacion/new-document-options',
        'vista' => $FACTURACION,
        'ancestros' => [
            '<section class="billing-new-document">',
            '<div class="billing-new-document__options">',
            '<div class="grid gap-3 md:grid-cols-3">',
        ],
        'envoltorio' => ['<label><span>Etiqueta</span>', '</label>'],
        'campos' => [
            ['input', 'data-billing-new-field="customer_tax_id"'],
            ['input', 'data-billing-new-field="customer_country"'],
            ['select', 'data-billing-new-field="payment_method"'],
            ['input', 'data-billing-new-field="customer_address"'],
            ['input', 'data-billing-new-field="customer_zip_code"'],
            ['input', 'data-billing-new-field="customer_city"'],
            ['input', 'data-billing-new-field="customer_province"'],
            ['select', 'data-billing-new-field="tax_key"'],
            ['select', 'data-billing-new-field="irpf_key"'],
            ['textarea', 'data-billing-new-field="notes"'],
        ],
    ],
    [
        'id' => 'facturacion/new-document-lines',
        'vista' => $FACTURACION,
        'ancestros' => [
            '<section class="billing-new-document">',
            '<section class="billing-new-document__lines">',
            '<div class="overflow-x-auto">',
            '<table>',
            '<tbody>',
            '<tr>',
        ],
        'envoltorio' => ['<td>', '</td>'],
        'campos' => [
            ['input', 'data-line-description'],
            ['input', 'data-line-quantity'],
            ['input', 'data-line-price'],
        ],
    ],
    [
        'id' => 'triggers/vb-simple-card',
        'vista' => $TRIGGERS,
        'ancestros' => ['<article class="vb-simple-card space-y-3">'],
        'envoltorio' => ['<div><label class="vb-simple-label">Etiqueta</label>', '</div>'],
        'campos' => [
            ['select', 'id="trigger-simple-event"'],
            ['select', 'id="trigger-simple-condition-field"'],
            ['select', 'id="trigger-simple-action"'],
            ['input', 'id="trigger-visual-name"'],
            ['input', 'id="trigger-visual-priority"'],
            ['input', 'id="trigger-modal-sim-depth"'],
            ['textarea', 'id="trigger-modal-sim-context"'],
        ],
    ],
    [
        'id' => 'triggers/condition-value-wrap',
        'vista' => $TRIGGERS,
        'ancestros' => ['<div id="trigger-simple-condition-value-wrap">'],
        'envoltorio' => ['<div>', '</div>'],
        'campos' => [
            ['select', 'id="trigger-simple-condition-value"'],
            ['input', 'id="trigger-simple-condition-value"'],
        ],
    ],
    [
        'id' => 'triggers/vb-simple-fields',
        'vista' => $TRIGGERS,
        'ancestros' => ['<div id="trigger-simple-action-fields" class="vb-simple-fields space-y-3">'],
        'envoltorio' => ['<label>etiqueta</label>', ''],
        'campos' => [
            ['input', 'df-message'],
            ['input', 'df-title'],
            ['textarea', 'df-description'],
            ['input', 'df-tag_color'],
            ['textarea', 'df-body'],
        ],
    ],
    [
        'id' => 'triggers/df-node-box',
        'vista' => $TRIGGERS,
        'ancestros' => [
            '<div class="drawflow">',
            '<div class="drawflow-node action">',
            '<div class="drawflow_content_node">',
            '<div class="df-node">',
            '<div class="box">',
        ],
        'envoltorio' => ['<label>etiqueta</label>', ''],
        'campos' => [
            ['input', 'df-message'],
            ['input', 'df-title'],
            ['textarea', 'df-description'],
            ['input', 'df-tag_color'],
            ['textarea', 'df-body'],
        ],
    ],
    [
        'id' => 'admin/launchpad-search',
        'vista' => $ADMIN,
        'raiz' => 'overlay',
        'ancestros' => ['<div id="launchpad-overlay">', '<div id="launchpad-shell">', '<div id="launchpad-card">', '<div class="relative flex-1">'],
        'envoltorio' => ['', ''],
        'campos' => [
            ['input', 'id="launchpad-search"'],
        ],
    ],
    [
        'id' => 'admin/spotlight',
        'vista' => $ADMIN,
        'raiz' => 'overlay',
        'ancestros' => ['<div id="spotlight-panel">', '<div class="px-4 py-3 border-b border-secondary/10 flex items-center gap-3">'],
        'envoltorio' => ['', ''],
        'campos' => [
            ['input', 'id="spotlight-input"'],
        ],
    ],
    [
        'id' => 'admin/a11y-choice',
        'vista' => $ADMIN,
        'raiz' => 'overlay',
        'ancestros' => [
            '<div class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">',
            '<div class="core-pines-modal__content a11y-preferences-grid">',
            '<fieldset class="a11y-preferences-group">',
        ],
        'envoltorio' => ['<label class="core-pines-choice">', '<span><strong>Alto contraste</strong><small>Detalle.</small></span></label>'],
        'campos' => [
            ['input', 'data-a11y-high-contrast="1"'],
            ['input', 'data-a11y-reduce-motion="1"'],
        ],
    ],
    [
        'id' => 'admin/a11y-select',
        'vista' => $ADMIN,
        'raiz' => 'overlay',
        'ancestros' => [
            '<div class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">',
            '<div class="core-pines-modal__content a11y-preferences-grid">',
            '<fieldset class="a11y-preferences-group">',
        ],
        'envoltorio' => ['<label class="a11y-field"><span>Etiqueta</span>', '</label>'],
        'campos' => [
            ['select', 'data-a11y-scale="1"'],
            ['select', 'data-a11y-line-height="1"'],
        ],
    ],
    [
        'id' => 'admin/wizard-choice',
        'vista' => $ADMIN,
        'raiz' => 'overlay',
        'ancestros' => ['<div id="first-setup-wizard-modal">', '<form id="first-setup-wizard-form">', '<section class="space-y-4">'],
        'envoltorio' => ['<label class="inline-flex items-center gap-2 text-sm text-primary">', '<span>Etiqueta</span></label>'],
        'campos' => [
            ['input', 'name="smtp_enabled"'],
            ['input', 'name="captcha_enforced_staff"'],
        ],
    ],
    [
        'id' => 'admin/wizard',
        'vista' => $ADMIN,
        'raiz' => 'overlay',
        'ancestros' => ['<div id="first-setup-wizard-modal">', '<form id="first-setup-wizard-form">', '<section class="space-y-4">', '<div class="grid grid-cols-1 md:grid-cols-2 gap-4">'],
        'envoltorio' => ['<label class="block"><span class="block text-xs">Etiqueta</span>', '</label>'],
        'campos' => [
            ['input', 'name="business_name"'],
            ['input', 'name="business_email"'],
            ['select', 'name="smtp_encryption"'],
            ['input', 'name="smtp_port"'],
        ],
    ],
    [
        /*
         * LA CUARTA HOJA ESCRITA DENTRO DE UNA VISTA.
         *
         * `views/whiteboards.php` declaraba `.wb-input,.wb-select,.wb-textarea`
         * en un `<style>` propio, sin capa y sin `:not(.ui-field)`. Se RETIRO
         * en vez de acotarse porque al migrar los cuatro campos del modal de
         * metadatos la regla se quedaba SIN NINGUN sujeto: `.wb-textarea` no
         * aparecia en el marcado y los otros dos nombres solo vestian a esos
         * cuatro. Acotarla habria dejado una regla muerta.
         *
         * El modal vive DENTRO de `#main-content` -no lo mueve nadie al
         * `body`-, asi que aqui la raiz es `main` y no `overlay`, y por eso la
         * hoja NO decidia ni borde ni radio ni fondo: la regla global de
         * `theme-runtime-v2.css` ya ganaba con `!important`. Lo que la hoja SI
         * decidia -y es lo que esta escena mide de HEAD a hoy- es el relleno
         * (10px -> 8px), el alto (38px -> 40px del token de campo) y, por no
         * declarar cuerpo, dejaba los cuatro en los 16px del navegador
         * (-> 14px).
         *
         * `.wb-modal` nace en `display:none`; la escena lo abre con `is-open`
         * porque un campo oculto no tiene caja que medir.
         */
        'id' => 'whiteboards/meta-modal',
        'vista' => $WHITEBOARDS,
        'ancestros' => [
            '<div id="wb-meta-modal" class="wb-modal is-open">',
            '<div class="wb-dialog-wrap">',
            '<div class="wb-dialog">',
            '<form id="wb-meta-form">',
            '<div class="wb-grid">',
        ],
        'envoltorio' => ['<label><span class="wb-label">Etiqueta</span>', '</label>'],
        'campos' => [
            ['input', 'id="wb-meta-title"'],
            ['select', 'id="wb-meta-client"'],
            ['select', 'id="wb-meta-prospect"'],
            ['input', 'id="wb-meta-participants-search"'],
        ],
    ],
    [
        /*
         * LA QUINTA HOJA: `.admin-control`, ESCRITA EN `admin.php` PERO CON UN
         * SUJETO EN OTRA VISTA.
         *
         * El buscador de la tienda interna vive en `views/topbar_icons.php` y
         * su `class` empieza por `admin-control`, que declara el `<style>` de
         * `admin.php`. La vista no escribe hoja propia -no tiene ni un
         * `<style>`-, asi que aqui la hoja que se inlinea es la de `admin.php`
         * y por eso la escena la declara como vista.
         *
         * RAIZ `overlay`, y no es un detalle: `topbar_icons.php` se incluye
         * dentro de `<header id="workspace-header">`, que esta FUERA de
         * `#main-content`. La regla global de `theme-runtime-v2.css` no le
         * llega, asi que la piel entera sale de lo que ganen las hojas sin
         * capa.
         *
         * EL `ancho` DE ESTA REJILLA NO ES UNA AFIRMACION SOBRE LA PANTALLA.
         * `.nx-store-toolbar` coloca en la misma fila las pestanas y el
         * buscador, y la cadena de ancestros es LINEAL: la escena no puede
         * traer el `<nav>` hermano, asi que aqui el ancho del buscador lo
         * decide su contenido en vez de la fila. Lo que esta escena mide del
         * campo -alto, relleno, borde, radio, fondo y cuerpo- si es lo de la
         * pantalla; el `ancho` del contenedor solo vale como comparacion
         * consigo mismo.
         */
        'id' => 'topbar/store-search',
        'vista' => $TOPBAR,
        'hoja' => $ADMIN,
        'raiz' => 'overlay',
        'directo' => true,
        'ancestros' => [
            '<div id="internal-module-store" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide nx-store-modal">',
            '<div class="core-pines-modal__viewport">',
            '<section class="core-pines-modal__dialog nx-store-dialog">',
            '<div class="core-pines-modal__content core-pines-tabs nx-store-content">',
            '<div class="nx-store-toolbar">',
            '<div class="nx-store-search">',
            '<div class="nx-store-search__control">',
        ],
        'envoltorio' => ['', ''],
        'campos' => [
            ['input', 'data-internal-store-search'],
        ],
    ],
    [
        /*
         * LA SEXTA HOJA: `crm-help.css`, UN FICHERO ENTERO SIN CAPA.
         *
         * El compositor de la ayuda no cuelga de un `<style>` de vista sino de
         * `assets/css/crm-help.css`, que no declara `@layer`. Mismo mecanismo:
         * gana a `.ui-field`, que vive en `@layer components`.
         *
         * El widget se monta en `admin.php:1822`, DESPUES de `</main>`, asi
         * que tambien es raiz `overlay`. El panel nace `hidden` y la escena lo
         * abre: un campo oculto no tiene caja que medir.
         */
        'id' => 'crm-help/composer',
        'vista' => $CRMHELP,
        'raiz' => 'overlay',
        'directo' => true,
        'ancestros' => [
            '<div id="crm-help-widget" class="crm-help-widget">',
            '<section class="crm-help-widget__panel">',
            '<footer class="crm-help-widget__footer">',
            '<div class="crm-help-widget__composer">',
        ],
        'envoltorio' => ['', ''],
        'campos' => [
            ['textarea', 'data-crm-help-input'],
        ],
    ],
    [
        /*
         * EL PANEL LATERAL DEL HILO DE CORREO: NINGUNA HOJA DE VISTA, PERO
         * TAMPOCO EL LIENZO.
         *
         * `views/partials/mail_thread_slideover.php` no escribe ni un
         * `<style>`. Lo que lo hace un caso a medir es DONDE se monta:
         * `core-pines.js` cuelga el panel del `<body>` -`ensureSlideoverRoot()`
         * hace `document.body.appendChild(root)`-, asi que la regla global de
         * `theme-runtime-v2.css` que impone borde, radio, fondo y alto de campo
         * DENTRO de `#main-content` no le llega.
         *
         * La que SI le llega es la de captura de superficie, cuya segunda rama
         * nombra `[data-core-pines-slideover-panel="1"]` y pinta con
         * `!important` el borde y el fondo de TARJETA a todo `.bg-white` que
         * cuelgue de ahi. Siete de los diez campos del panel escribian
         * `bg-white`, asi que su contorno salia del token de tarjeta -1.54:1
         * sobre la tarjeta, la mitad del 3:1 que exige WCAG 1.4.11- en vez del
         * de campo. Es el mismo defecto que se midio en
         * `configuracion_pagos.php`, y se arregla por el mismo mecanismo: la
         * primitiva trae su propio fondo, `bg-white` desaparece con el dialecto
         * y la regla de captura deja de seleccionar el campo.
         *
         * LA ASCENDENCIA SE ESCRIBE SIN LA COLOCACION DEL PANEL. `absolute`,
         * `h-full`, `max-w-3xl`, `translate-x-full` y `overflow-auto` son
         * animacion y reparto de espacio: fuera de la pantalla real dejarian el
         * panel desplazado o sin alto y no participan en la cascada del campo,
         * que es lo que aqui se mide. El gancho que SI decide -el atributo
         * `data-core-pines-slideover-panel`- va escrito tal cual.
         */
        'id' => 'correo/slideover-gestion',
        'vista' => $MAILSLIDE,
        'raiz' => 'overlay',
        'ancestros' => [
            '<aside data-core-pines-slideover-panel="1" class="bg-surface border-l border-secondary/20 shadow-2xl">',
            '<div data-core-pines-slideover-body="1" class="p-4">',
            '<section class="rounded-[1.5rem] border border-secondary/10 bg-white/80 px-5 py-4 space-y-4">',
            '<div class="grid grid-cols-1 xl:grid-cols-3 gap-4">',
            '<form class="rounded-2xl border border-secondary/10 bg-neutral px-4 py-4 space-y-3">',
        ],
        'envoltorio' => ['<div><label class="label-mono text-[10px] text-secondary block mb-1">Etiqueta</label>', '</div>'],
        'campos' => [
            ['select', 'name="entity_type"'],
            ['input', 'name="entity_id"'],
            ['select', 'name="ticket_priority"'],
            ['input', 'name="ticket_subject"'],
        ],
    ],
    [
        /*
         * EL REDACTOR DE LA RESPUESTA, EN EL MISMO PANEL Y CON OTRO FONDO.
         *
         * Sus tres campos escriben `bg-neutral`, que la regla de captura NO
         * nombra, asi que aqui no hay borde de tarjeta que corregir: lo que se
         * mide es que la caja pase a decidirla la primitiva -relleno, alto,
         * cuerpo y, en el area, el suelo de `rows`- fuera del lienzo, donde no
         * hay ninguna regla global que la sostenga.
         *
         * El `input type="file"` entra a proposito: es la unica variante
         * `file` de esta serie fuera de `#main-content`, y su boton interno lo
         * viste la primitiva con utilidades `file:*`.
         */
        'id' => 'correo/slideover-respuesta',
        'vista' => $MAILSLIDE,
        'raiz' => 'overlay',
        'ancestros' => [
            '<aside data-core-pines-slideover-panel="1" class="bg-surface border-l border-secondary/20 shadow-2xl">',
            '<div data-core-pines-slideover-body="1" class="p-4">',
            '<section class="rounded-[1.5rem] border border-secondary/10 bg-white/80 px-5 py-4 space-y-4">',
            '<form class="space-y-3">',
        ],
        'envoltorio' => ['<div><label class="label-mono text-[10px] text-secondary block mb-1">Etiqueta</label>', '</div>'],
        'campos' => [
            ['input', 'name="reply_subject"'],
            ['textarea', 'name="reply_body"'],
            ['input', 'name="reply_attachments[]"'],
        ],
    ],
    [
        /*
         * LA SEPTIMA HOJA: `intranet.css`, OTRO FICHERO ENTERO SIN CAPA.
         *
         * `.it-input,.it-select,.it-textarea` viste los campos del panel de
         * filtros y del modal de edicion de la intranet. `admin.php` la enlaza
         * en el `<head>` y la hoja no declara `@layer`, asi que gana a
         * `.ui-field` -que vive en `@layer components`- en todo lo que no
         * lleve `!important` desde el lienzo.
         *
         * RAIZ `main`, y aqui SI importa: la vista entra por HTMX en
         * `#main-content` y el modal NO se mueve al `body` -`intranet.php` solo
         * le pone clases al `body`, nunca lo recoloca-, asi que la regla global
         * de `theme-runtime-v2.css` le llega y le impone borde, radio y fondo
         * con `!important`. Lo que la hoja decidia de verdad es el RELLENO y,
         * por no declarar cuerpo, dejaba los campos en los 16 px del navegador.
         */
        'id' => 'intranet/filters',
        'vista' => $INTRANET,
        'ancestros' => [
            '<div id="it-filters-panel" class="w-full min-w-0 overflow-x-hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3">',
            '<div class="grid gap-3 md:grid-cols-2 min-w-0">',
        ],
        'envoltorio' => ['<label class="it-control"><span class="it-control-label">Etiqueta</span>', '</label>'],
        'campos' => [
            ['input', 'id="it-filter-text"'],
            ['input', 'id="it-filter-tags"'],
        ],
    ],
    [
        /*
         * EL MODAL DE EDICION. `.it-modal` nace en `display:none` y la escena
         * lo abre con `open`, igual que la de whiteboards: un campo oculto no
         * tiene caja que medir.
         */
        'id' => 'intranet/edit-form',
        'vista' => $INTRANET,
        'ancestros' => [
            '<div class="it-modal open" id="it-edit-modal" aria-hidden="true">',
            '<div class="it-panel">',
            '<div class="it-panel-body">',
            '<form id="it-edit-form" class="mt-4">',
            '<div class="it-form-grid">',
        ],
        'envoltorio' => ['<label><div class="it-label">Etiqueta</div>', '</label>'],
        'campos' => [
            ['input', 'name="title"'],
            ['select', 'name="status"'],
            ['input', 'name="bg_color"'],
            ['textarea', 'name="excerpt"'],
            ['input', 'id="it-tags-input"'],
            ['input', 'name="cover_url"'],
            ['input', 'name="link_url"'],
        ],
    ],
    [
        /*
         * LA CASILLA DEL PIE DEL MODAL. No la viste `.it-input` -no lleva esa
         * clase- pero entra en la misma escena porque es uno de los doce
         * campos que el trinquete cuenta en esta vista y comparte contenedor
         * con los otros siete.
         */
        'id' => 'intranet/edit-foot',
        'vista' => $INTRANET,
        'ancestros' => [
            '<div class="it-modal open" id="it-edit-modal" aria-hidden="true">',
            '<div class="it-panel">',
            '<div class="it-panel-body">',
            '<form id="it-edit-form" class="mt-4">',
            '<div class="it-foot">',
        ],
        'envoltorio' => ['<label class="inline-flex items-center gap-2 mr-auto text-xs text-secondary">', '<span>Publicar ahora</span></label>'],
        'campos' => [
            ['input', 'name="publish_now"'],
        ],
    ],
    [
        /*
         * EL SELECTOR DE LAYOUT DE LA BARRA. Tampoco lo viste la hoja: escribe
         * su propio dialecto de utilidades -`bg-neutral px-3 h-10 rounded-md
         * border border-secondary/20`- dentro del lienzo. Se mide aqui para
         * que el cambio de dialecto a primitiva quede en el mismo informe.
         */
        'id' => 'intranet/toolbar-layout',
        'vista' => $INTRANET,
        'ancestros' => [
            '<div data-ds-component="table-toolbar" class="flex flex-wrap items-center gap-2 justify-end">',
            '<div data-core-list-toolbar-region="actions" class="flex flex-wrap items-center gap-2">',
        ],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['select', 'id="it-layout-mode"'],
        ],
    ],
    [
        /*
         * LA OCTAVA HOJA: `corechat.css`, LA SUPERFICIE DE CHAT.
         *
         * Cinco reglas distintas visten sus nueve campos y NO deciden lo
         * mismo, asi que van en escenas separadas. `.corechat-inline-input`
         * viste la fila de creacion en linea de las dos columnas; su `flex: 1`
         * sale de la hoja y por eso la escena monta la fila real y marca el
         * campo con `directo`: un envoltorio lo sacaria del flex y mediria un
         * ancho que en la pantalla no existe.
         */
        'id' => 'corechat/inline-channels',
        'vista' => $CORECHAT,
        'ancestros' => [
            '<section class="corechat-shell">',
            '<aside class="corechat-column corechat-column--channels">',
            '<div class="corechat-list" role="list">',
            '<div class="corechat-inline-creation">',
        ],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['input', 'x-ref="channelInput"'],
            ['input', 'x-ref="channelRenameInput"'],
        ],
    ],
    [
        'id' => 'corechat/inline-topics',
        'vista' => $CORECHAT,
        'ancestros' => [
            '<section class="corechat-shell">',
            '<aside class="corechat-column corechat-column--topics">',
            '<div class="corechat-list" role="list">',
            '<div class="corechat-inline-creation">',
        ],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['input', 'x-ref="topicInput"'],
            ['select', 'x-model="newTopicAudienceScope"'],
            ['input', 'x-ref="topicRenameInput"'],
        ],
    ],
    [
        /*
         * El buscador de cliente de la publicacion compartida vive un nivel mas
         * adentro, en `.corechat-inline-lookup`, que es otra fila flex.
         */
        'id' => 'corechat/inline-lookup',
        'vista' => $CORECHAT,
        'ancestros' => [
            '<section class="corechat-shell">',
            '<aside class="corechat-column corechat-column--topics">',
            '<div class="corechat-list" role="list">',
            '<div class="corechat-inline-creation corechat-inline-creation--stacked">',
            '<div class="corechat-inline-lookup">',
        ],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['input', 'x-model="newTopicClientQuery"'],
        ],
    ],
    [
        /*
         * EL BUSCADOR DEL PANEL DE BUSQUEDA, QUE NO ES UNA CAJA DE CAMPO.
         *
         * `.corechat-search-box__input` declara `border: none` y
         * `background: transparent` DENTRO de `.corechat-search-box`, que si
         * trae borde de 1 px, radio de 999 px, fondo y 2,6 rem de alto. La caja
         * que el usuario ve es la CASCARA. Es el mismo caso que el buscador
         * global de `admin.php`, y por eso esta escena se declara INTACTA.
         *
         * `x-cloak` y `x-show` no se escriben: sin Alpine el atributo se queda
         * puesto y `.corechat-stage__search[x-cloak]` lo ocultaria, y un campo
         * oculto no tiene caja que medir.
         */
        'id' => 'corechat/search-box',
        'vista' => $CORECHAT,
        'ancestros' => [
            '<section class="corechat-shell">',
            '<section class="corechat-column corechat-column--conversation">',
            '<div class="corechat-stage">',
            '<div class="corechat-stage__search">',
            '<form class="corechat-search-form">',
            '<label class="corechat-search-box" aria-label="Buscar mensajes o hashtags">',
        ],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['input', 'x-ref="searchInput"'],
        ],
    ],
    [
        /*
         * EL ASUNTO DE LA PUBLICACION. Su regla es de DESCENDENCIA
         * -`.corechat-publication-title input`- y el campo NO lleva ninguna
         * clase en el marcado: sin el `<label>` de encima la regla no
         * selecciona nada.
         */
        'id' => 'corechat/publication-title',
        'vista' => $CORECHAT,
        'ancestros' => [
            '<section class="corechat-shell">',
            '<div class="corechat-composer-backdrop">',
            '<div class="corechat-composer-dialog" role="dialog" aria-modal="true">',
            '<div class="corechat-composer">',
        ],
        'envoltorio' => ['<label class="corechat-publication-title"><span>Asunto y etiquetas</span>', '</label>'],
        'campos' => [
            ['input', 'x-model="publicationTitle"'],
        ],
    ],
    [
        /*
         * EL DIALOGO DE MEDIOS, dentro del backdrop del compositor. Tambien se
         * escribe sin `x-cloak`: la hoja lo oculta mientras el atributo siga
         * puesto.
         */
        'id' => 'corechat/media-dialog',
        'vista' => $CORECHAT,
        'ancestros' => [
            '<section class="corechat-shell">',
            '<div class="corechat-composer-backdrop">',
            '<div class="corechat-composer-dialog" role="dialog" aria-modal="true">',
            '<div class="corechat-dialog-backdrop">',
            '<div class="corechat-dialog">',
        ],
        'envoltorio' => ['<label class="corechat-dialog__field"><span>URL directa de imagen</span>', '</label>'],
        'campos' => [
            ['input', 'x-ref="mediaUrlInput"'],
        ],
    ],

    /* =====================================================================
     * LOTE DE `.label-mono`: LA CLASE AJENA QUE DECIDE LA TIPOGRAFIA DE UN
     * CAMPO YA MIGRADO.
     * =====================================================================
     *
     * Todas las escenas que hay por encima miden lo que una HOJA le decide a
     * un campo. Estas miden otra cosa: lo que le decide una CLASE puesta a su
     * lado en el propio atributo. `.label-mono` vive en el `<style>` SIN CAPA
     * de `admin.php`, asi que gana a `.ui-field` -que esta en
     * `@layer components`- y a `text-sm` -que esta en `@layer utilities`- sin
     * discutir, y con la primitiva puesta.
     *
     * MEDIDO EN HEAD, campo por campo: 11,52 px en la familia de etiqueta,
     * 0,9216 px de interletraje y VERSALITAS, donde la primitiva pide 14 px
     * en la familia de cuerpo, interletraje normal y sin transformar.
     *
     * NINGUNA escena anterior lo cubria, y por eso la serie entera dio estos
     * 27 campos por adopcion buena. Las escenas van aqui para que no vuelva a
     * pasar: con `familia`, `interletraje` y `versalitas` en la comprobacion
     * de adopcion falsa, un campo con la primitiva y una clase ajena que le
     * decida la tipografia se pone ROJO.
     *
     * LA RAIZ ES `main` EN LAS DIECISEIS: los 27 son contenido de vista y
     * entran por HTMX en `#main-content`. Ahi la regla global de
     * `theme-runtime-v2.css` ya les impone borde, radio, fondo y color con
     * `!important`; lo unico que `.label-mono` decide es la TIPOGRAFIA. Por
     * eso estas escenas no mueven ni un pixel de caja, y eso tambien se mide.
     */
    [
        'id' => 'labelmono/mensajes-filtros',
        'vista' => 'views/mensajes.php',
        'ancestros' => [
            '<div id="campaign-filters" class="mt-4 space-y-4">',
            '<div class="grid grid-cols-1 md:grid-cols-2 gap-3">',
        ],
        'envoltorio' => ['<div><label class="label-mono text-[9px] text-secondary block mb-1">Provincia</label>', '</div>'],
        'campos' => [
            ['select', 'name="filter_province"'],
            ['select', 'name="filter_city"'],
        ],
    ],
    [
        'id' => 'labelmono/mensajes-usar-plantilla',
        'vista' => 'views/mensajes.php',
        'ancestros' => [
            '<div id="campaign-template-tools" class="space-y-3">',
            '<div class="flex items-center gap-2">',
        ],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['select', 'id="use-template-select"'],
        ],
    ],
    [
        'id' => 'labelmono/mensajes-plantilla-nueva',
        'vista' => 'views/mensajes.php',
        'ancestros' => [
            '<div class="space-y-2">',
            '<div class="grid grid-cols-1 md:grid-cols-3 gap-2">',
        ],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['input', 'name="template_name"'],
            ['select', 'name="template_kind"'],
        ],
    ],
    [
        'id' => 'labelmono/mensajes-asunto',
        'vista' => 'views/mensajes.php',
        'ancestros' => ['<div class="space-y-3">', '<div>'],
        'envoltorio' => ['<div class="flex crm-mobile-row items-center justify-between gap-2 mb-1"><label class="label-mono text-[9px] text-secondary block">Asunto del Correo</label></div>', ''],
        'campos' => [
            ['input', 'id="campaign-subject-input"'],
        ],
    ],
    [
        /*
         * EL ADJUNTO ES `file`, Y ES LA VARIANTE QUE YA PUSO UNA PRUEBA ROJA
         * SIN DEFECTO en 13a4689. Entra aqui a proposito: si la tabla de
         * relleno volviera a juzgarlo con la regla de `text`, se veria.
         */
        'id' => 'labelmono/mensajes-adjuntos',
        'vista' => 'views/mensajes.php',
        'ancestros' => ['<div class="pt-2 space-y-2">'],
        'envoltorio' => ['<label class="label-mono text-[9px] text-secondary block mb-1">Adjuntos</label>', ''],
        'campos' => [
            ['input', 'id="campaign-attachments"'],
        ],
    ],
    [
        'id' => 'labelmono/mensajes-programado',
        'vista' => 'views/mensajes.php',
        'ancestros' => ['<div id="campaign-scheduled-wrap" class="">'],
        'envoltorio' => ['', ''],
        'campos' => [
            ['input', 'id="campaign-scheduled-at"'],
        ],
    ],
    [
        /*
         * LOS TRES CONTROLES DE LA BARRA DE LISTA DE CLIENTES. El buscador
         * vive en su `<div class="relative">` -de ahi sale el sitio de la lupa
         * que justifica su `pr-9`-; el de orden lo escribe un `ob_start()` sin
         * envoltorio en el fichero, asi que su padre real es la region de
         * acciones de la barra, la misma ascendencia que ya usa la escena
         * `intranet/toolbar-layout`.
         */
        'id' => 'labelmono/clientes-buscador',
        'vista' => 'views/partials/clientes/lista.php',
        'ancestros' => ['<div class="flex flex-wrap items-center gap-2">', '<div class="relative">'],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['input', 'id="clients-search-input"'],
        ],
    ],
    [
        'id' => 'labelmono/clientes-barra',
        'vista' => 'views/partials/clientes/lista.php',
        'ancestros' => [
            '<div data-ds-component="table-toolbar" class="flex flex-wrap items-center gap-2 justify-end">',
            '<div data-core-list-toolbar-region="actions" class="flex flex-wrap items-center gap-2">',
        ],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['select', 'id="clients-grid-sort"'],
        ],
    ],
    [
        /*
         * EL `select` DE ETIQUETA EN LOTE ES EL UNICO ESCALON `sm` DE ESTE
         * LOTE, junto al de `Por pagina` de la misma vista. Importa: la
         * novena prueba por el motivo equivocado de 3bde5e0 fue exactamente
         * un escalon `sm` sin fila en la tabla.
         */
        'id' => 'labelmono/clientes-lote',
        'vista' => 'views/partials/clientes/lista.php',
        'ancestros' => ['<form class="flex flex-wrap items-end gap-2">'],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['select', 'name="tag_id"'],
        ],
    ],
    [
        'id' => 'labelmono/clientes-paginacion',
        'vista' => 'views/partials/clientes/lista.php',
        'ancestros' => ['<div class="flex items-center gap-2">'],
        'envoltorio' => ['<label class="label-mono text-[10px] text-secondary">Por página</label>', ''],
        'campos' => [
            ['select', 'name="per_page"'],
        ],
    ],
    [
        'id' => 'labelmono/prospectos-buscador',
        'vista' => 'views/prospectos.php',
        'ancestros' => ['<div class="flex flex-wrap items-center gap-2">', '<div class="relative">'],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['input', 'id="prospect-filter-search"'],
        ],
    ],
    [
        'id' => 'labelmono/prospectos-barra',
        'vista' => 'views/prospectos.php',
        'ancestros' => [
            '<div data-ds-component="table-toolbar" class="flex flex-wrap items-center gap-2 justify-end">',
            '<div data-core-list-toolbar-region="actions" class="flex flex-wrap items-center gap-2">',
        ],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['select', 'id="prospects-grid-sort"'],
            ['select', 'name="label_id"'],
            ['select', 'id="prospects-per-page"'],
        ],
    ],
    [
        'id' => 'labelmono/notas',
        'vista' => 'views/notas.php',
        'ancestros' => [
            '<div data-ds-component="table-toolbar" class="flex flex-wrap items-center gap-2 justify-end">',
            '<div data-core-list-toolbar-region="actions" class="flex flex-wrap items-center gap-2">',
        ],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['select', 'id="notes-grid-sort"'],
        ],
    ],
    [
        /*
         * EL `per_page` DE NOTAS SE ANCLA POR `hx-vals`, NO POR `name`: la
         * vista tiene DOS `<select name="per_page">` -uno en el panel de
         * filtros, con `min-w-[120px]` y SIN `.label-mono`, y este del pie- y
         * anclar por el nombre traia el equivocado. MEDIDO: el extractor
         * devolvia el del panel, que ya mide lo que la primitiva prescribe, y
         * la escena habria pasado sin tocar el campo que este lote arregla.
         */
        'id' => 'labelmono/notas-paginacion',
        'vista' => 'views/notas.php',
        'ancestros' => ['<div class="flex items-center gap-2">'],
        'envoltorio' => ['<label class="label-mono text-[10px] text-secondary">Por página</label>', ''],
        'campos' => [
            ['select', 'hx-vals=\'{"page":"1","cursor":"","cursor_dir":"next"}\''],
        ],
    ],
    [
        'id' => 'labelmono/campanas',
        'vista' => 'views/partials/campaigns_email_dashboard.php',
        'ancestros' => ['<div class="mb-3 flex flex-wrap items-center justify-end gap-2 min-w-0">'],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['select', 'id="campaign-grid-sort"'],
            ['select', 'id="campaign-grid-per-page"'],
        ],
    ],
    [
        /*
         * AUDITORIA APORTA LOS DOS MODOS DE ESCRITURA: el de orden esta en
         * modo plantilla y el de `Por pagina` DENTRO DE UNA CADENA PHP. El
         * segundo solo se puede medir desde que la fixture resuelve el
         * pegamento; antes salia con la primitiva sin evaluar.
         */
        'id' => 'labelmono/auditoria',
        'vista' => 'views/configuracion_auditoria.php',
        'ancestros' => ['<div class="flex flex-wrap items-center gap-2">'],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['select', 'id="audit-grid-sort"'],
            ['select', 'id="audit-footer-per-page"'],
        ],
    ],
    [
        /*
         * EL DE LAS EJECUCIONES DE DISPARADORES ES EL UNICO DE LOS 27 QUE
         * DECLARA `data-core-select-engine="native"`: CoreSelect NO lo
         * sustituye, asi que lo que aqui se mide es exactamente lo que el
         * usuario ve en la pantalla, sin hidratacion de por medio.
         *
         * OJO: esta vista tiene ademas el `<style>` del constructor de
         * disparadores, que es el ultimo `<style>` de vista del core que aun
         * viste campos. Este `<select>` no es uno de ellos -vive en el pie de
         * la tabla de ejecuciones, no en el lienzo- y por eso su caja no se
         * mueve.
         */
        'id' => 'labelmono/disparadores-ejecuciones',
        'vista' => 'views/configuracion_triggers.php',
        'ancestros' => ['<div class="flex items-center gap-2">'],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['select', 'id="trigger-runs-per-page"'],
        ],
    ],
    [
        'id' => 'labelmono/formularios-envios',
        'vista' => 'views/formularios/submissions.php',
        'ancestros' => ['<table>', '<tbody>', '<tr>', '<td data-grid-col="estado" data-core-list-column="estado" class="w-[13%] px-4 py-3 align-top">'],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['select', 'data-submission-status-select="1"'],
        ],
    ],
    [
        'id' => 'labelmono/rejilla-panel',
        'vista' => 'views/partials/core_dashboard_grid_editor.php',
        'ancestros' => ['<div class="flex flex-wrap gap-2">'],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['select', 'data-dashboard-grid-breakpoint="1"'],
        ],
    ],
    [
        'id' => 'labelmono/solicitudes',
        'vista' => 'views/solicitudes_datos.php',
        'ancestros' => ['<form class="flex items-center gap-2">'],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['select', 'name="status"'],
        ],
    ],
    /* =====================================================================
     * LOTE DE `font-mono`: LA INTENCION QUE LA PRIMITIVA SE COMIA.
     * =====================================================================
     *
     * El bloque de arriba mide una clase ajena que GANA a la primitiva. Este
     * mide el reverso exacto: una clase del CONSUMIDOR que la primitiva se
     * come. 18 campos escribian `font-mono` al lado de `ui_field_classes()` y
     * no la recibian, porque `.font-sans` se emite DESPUES de `.font-mono` en
     * `compiled.css` -155.984 contra 156.046, medido- y el orden lo decide
     * Tailwind, no el atributo.
     *
     * NO SON DECORACION: son mapas de campos JSON, reglas de transformacion,
     * un secreto de firma, un IBAN, un BIC, el arranque de una serie de
     * numeracion, el JSON de reglas de propietario de IMAP, el HTML de un
     * correo, los tres fragmentos de incrustacion de un formulario, el flujo
     * de n8n y la URL del tenant del QR. Todos muestran algo que se lee
     * caracter a caracter y se compara columna a columna.
     *
     * POR QUE UNA MEDIDA Y NO UNA COMPROBACION DE CADENA: los 18 median
     * EXACTAMENTE lo que la referencia de la primitiva, o sea, pasaban la
     * comprobacion de adopcion falsa con nota. Ese es el punto ciego que este
     * lote cierra: la prueba tiene que separar la familia RECONOCIDA por la
     * primitiva de la IGNORADA, y para eso hace falta leer el marcado ademas
     * del pixel.
     *
     * LA RAIZ ES `main` EN LAS NUEVE: los 18 son contenido de vista y entran
     * por HTMX en `#main-content`.
     */
    [
        'id' => 'mono/api-inbound-alta',
        'vista' => 'views/configuracion_api.php',
        'ancestros' => [
            '<div class="space-y-3">',
            '<div class="grid grid-cols-1 md:grid-cols-2 gap-3">',
        ],
        'envoltorio' => ['<label class="text-sm md:col-span-2">', '</label>'],
        'campos' => [
            ['textarea', 'name="inb_field_map_json"'],
            ['textarea', 'name="inb_rules_json"'],
            ['input', 'name="inb_signing_secret"'],
        ],
    ],
    [
        /*
         * El MISMO formulario en modo edicion. Entra aparte porque sus campos
         * son otras etiquetas del fichero -`inb_edit_*`, `inb_test_*`- y una
         * migracion a medias se veria aqui y no en la de alta.
         */
        'id' => 'mono/api-inbound-edicion',
        'vista' => 'views/configuracion_api.php',
        'ancestros' => [
            '<div class="space-y-3">',
            '<div class="grid grid-cols-1 md:grid-cols-2 gap-3">',
        ],
        'envoltorio' => ['<label class="text-sm md:col-span-2">', '</label>'],
        'campos' => [
            ['textarea', 'id="inb_edit_map"'],
            ['textarea', 'id="inb_edit_rules"'],
            ['input', 'id="inb_edit_secret"'],
            ['textarea', 'name="inb_test_payload_json"'],
        ],
    ],
    [
        /*
         * El flujo de n8n es de solo lectura y ademas lleva `bg-neutral/30`,
         * una utilidad del autor que SI gana: su regla se emite despues del
         * fondo de la primitiva. Esta aqui para que la medida distinga las dos
         * cosas en el mismo campo, la familia que la primitiva ahora declara y
         * el fondo que el autor sigue decidiendo.
         */
        'id' => 'mono/api-n8n',
        'vista' => 'views/configuracion_api.php',
        'ancestros' => [
            '<section class="rounded-2xl border border-secondary/10 bg-white p-4">',
            '<div class="space-y-2">',
        ],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['textarea', 'id="extractions-n8n-workflow"'],
        ],
    ],
    [
        'id' => 'mono/facturacion-banco',
        'vista' => 'views/configuracion_facturacion.php',
        'ancestros' => [
            '<div class="space-y-3">',
            '<div class="grid grid-cols-1 md:grid-cols-2 gap-4">',
        ],
        'envoltorio' => ['<label class="space-y-2 text-sm"><span class="block text-[11px] uppercase tracking-[0.22em]">IBAN</span>', '</label>'],
        'campos' => [
            ['input', 'name="billing_bank_iban"'],
            ['input', 'name="billing_bank_bic"'],
        ],
    ],
    [
        /*
         * El ARRANQUE de una serie de numeracion. `uppercase` viaja al lado en
         * el IBAN y en el BIC y NO es intencion inerte: la primitiva no
         * declara `text-transform` en el campo -solo en la etiqueta-, asi que
         * la utilidad del autor llega. Se mide en `versalitas`.
         */
        'id' => 'mono/facturacion-serie',
        'vista' => 'views/configuracion_facturacion.php',
        'ancestros' => [
            '<article class="rounded-2xl border border-secondary/10 bg-white p-4">',
            '<div class="grid grid-cols-1 md:grid-cols-2 gap-4">',
        ],
        'envoltorio' => ['<label class="space-y-2 text-sm">', '</label>'],
        'campos' => [
            ['input', 'data-doc-start-number'],
        ],
    ],
    [
        'id' => 'mono/general-imap',
        'vista' => 'views/configuracion_general.php',
        'ancestros' => [
            '<div class="rounded-2xl border border-secondary/10 bg-white/70 px-3 py-3">',
            '<div>',
        ],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['textarea', 'id="imap_owner_rules_json"'],
        ],
    ],
    [
        'id' => 'mono/formularios-incrustacion',
        'vista' => 'views/formularios/manage.php',
        'ancestros' => [
            '<div class="grid grid-cols-1 gap-5 xl:grid-cols-3">',
            '<div class="space-y-3">',
        ],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['textarea', 'id="formularios-embed-html"'],
            ['textarea', 'id="formularios-embed-php"'],
            ['textarea', 'id="formularios-embed-js"'],
        ],
    ],
    [
        /*
         * El compositor de la campana. Lleva `text-[10px]`, que TAMBIEN gana
         * -su regla se emite despues de la de `text-sm`- y por eso no entra en
         * este lote: es intencion viva, no inerte.
         */
        'id' => 'mono/mensajes-contenido',
        'vista' => 'views/mensajes.php',
        'ancestros' => ['<div class="space-y-3">', '<div>'],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['textarea', 'id="campaign-content-input"'],
        ],
    ],
    [
        /*
         * LOS DOS `input` DE `_tenant_qr.php` SON LA MISMA ETIQUETA BYTE A
         * BYTE -comprobado con `diff` de las dos lineas-, asi que se mide uno.
         * Es el unico de los 18 con el eje de ancho en `auto`: la URL del
         * tenant va en una fila junto al boton de copiar, no a ancho completo.
         */
        'id' => 'mono/tenant-qr-url',
        'vista' => 'views/partials/_tenant_qr.php',
        'ancestros' => [
            '<div class="rounded-2xl border border-secondary/10 bg-white p-4">',
            '<div class="mt-2 flex gap-2">',
        ],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['input', 'readonly value='],
        ],
    ],
    [
        /*
         * EL DE MAS ALCANCE DE TODO EL LOTE, Y EL QUE NO TENIA MEDIDA.
         *
         * `core_list_complete.php` compone su marcado concatenando cadenas
         * PHP, y por eso 13a4689 no le pudo grabar instantanea de firma: el
         * grabador devuelve CERO controles. La GEOMETRIA si se puede medir en
         * cuanto la fixture resuelve el pegamento, y merece la pena medirla:
         * este `<select>` es el ORDEN DE TODA LISTA DEL CRM.
         */
        'id' => 'labelmono/lista-orden',
        'vista' => 'views/partials/core_list_complete.php',
        'ancestros' => [
            '<div data-ds-component="table-toolbar" class="flex flex-wrap items-center gap-2 justify-end">',
            '<form method="get" data-core-list-control="sort">',
        ],
        'envoltorio' => ['', ''],
        'directo' => true,
        'campos' => [
            ['select', 'onchange="this.form.requestSubmit()"'],
        ],
    ],
];

/* -------------------------------------------------------------------------
 * Montaje.
 * ---------------------------------------------------------------------- */

$cerrar = static fn (string $tag): string => $tag === 'input' ? '' : ('<' === '' ? '' : '</' . $tag . '>');

/*
 * DOS RAICES, Y LA DIFERENCIA NO ES COSMETICA.
 *
 * `theme-runtime-v2.css` pinta borde, radio, fondo y color de TODO campo con
 *
 *     html[data-ds-v2="1"] #main-content input:not(...), textarea, select
 *
 * y lo hace con `!important`. Dentro del lienzo esas cuatro propiedades NO las
 * decide ninguna hoja de vista, por mucho que las escriba. Pero el launchpad,
 * el buscador global, el modal de accesibilidad y el asistente inicial cuelgan
 * del `body`, FUERA de `#main-content` -medido en `admin.php`: los cuatro
 * aparecen despues de `</main>`-, asi que ahi no hay ninguna regla global y la
 * piel entera sale de lo que escriba la vista.
 *
 * Por eso cada escena declara su raiz. Medir el launchpad dentro del lienzo
 * daria un borde y un radio que en la pantalla real no tiene.
 */
$fragmento = '';
$fueraDelLienzo = '';
$hojasVistas = [];
foreach ($escenas as $escena) {
    $vista = $escena['vista'];
    /*
     * LA HOJA NO SIEMPRE ESTA EN LA VISTA QUE ESCRIBE EL CAMPO. El buscador de
     * la tienda lo escribe `topbar_icons.php`, que no tiene ni un `<style>`;
     * quien decide su piel es el `<style>` de `admin.php`. `hoja` deja que la
     * escena diga de donde se lee, sin dejar de leerla VERBATIM del fichero.
     */
    $hoja = $escena['hoja'] ?? $vista;
    if (!isset($hojasVistas[$hoja])) {
        $hojasVistas[$hoja] = true;
        $fragmento .= '<style data-hoja-de="' . htmlspecialchars($hoja, ENT_QUOTES) . '">'
            . $hojaDeLaVista($hoja) . '</style>';
    }

    $interior = '';
    foreach ($escena['campos'] as $indice => [$tag, $ancla]) {
        $orden = 0;
        // Dos etiquetas comparten `id` en `condition-value-wrap`: se
        // distinguen por el nombre de etiqueta, que ya va en la busqueda.
        $crudo = $etiqueta($vista, $tag, $ancla, $orden);
        $crudo = $limpiarJs($crudo);
        $crudo = $resolverPegamentoPhp($crudo);
        $crudo = $resolverIslas($crudo);
        /*
         * LA ISLA QUE SE LLEVABA EL CIERRE DE LA ETIQUETA.
         *
         * `topbar_icons.php` termina su `<input>` con
         * `<?php echo $x === [] ? 'disabled' : ''; ?>>`: el PRIMER `>` que ve
         * el extractor es el de `?>`, asi que la etiqueta cruda acaba en `?>`
         * y el descarte de islas -que ante una isla sin cierre borra hasta el
         * final- se llevaba tambien ese `>`. La etiqueta salia ABIERTA y se
         * tragaba el `</div>` siguiente como atributos, con lo que la medida
         * era de otro arbol. Se repone el cierre; ninguna etiqueta ya medida
         * cambia, porque todas terminaban ya en `>`.
         */
        if (substr(rtrim($crudo), -1) !== '>') {
            $crudo = rtrim($crudo) . '>';
        }
        // El sondeo necesita un identificador propio; se inyecta delante para
        // que gane al que la etiqueta ya trae.
        /*
         * EL SONDEO MARCA CON `data-vsg`, NO CON `id`.
         *
         * Inyectar un `id` propio parecia inocente y no lo era: en HTML manda
         * el PRIMER `id` de la etiqueta, asi que el campo dejaba de responder
         * al suyo y una regla por identificador -`#launchpad-search`, que es
         * exactamente uno de los sujetos de esta medida- no le llegaba a
         * aplicar. MEDIDO: con el `id` inyectado, el buscador del launchpad
         * salia sin relleno, sin borde y a 16 px; con `data-vsg`, con su
         * relleno de 8/12/8/36 px, su borde y sus 13 px.
         */
        $id = 'vsg-' . preg_replace('#[^a-z0-9]+#i', '-', $escena['id']) . '-' . $indice;
        $crudo = (string) preg_replace('#^<([a-z]+)#i', '<$1 data-vsg="' . $id . '"', $crudo, 1);
        $crudo = (string) preg_replace('#\s+autofocus(?:="[^"]*")?#i', '', $crudo);
        /*
         * EL ENVOLTORIO DEL SONDEO ROMPIA UN COMBINADOR DE HIJO.
         *
         * La regla que de verdad viste el buscador de la tienda es
         * `.nx-store-modal .nx-store-search__control > input.nx-store-search__input`,
         * y el `<div data-campo>` que el sondeo mete por encima convertia al
         * campo en NIETO del control: la regla dejaba de seleccionarlo y la
         * escena media una cascada que en la pantalla real no ocurre. MEDIDO:
         * con el envoltorio salian 10/16 px de relleno -los de `core-pines`-;
         * sin el, los 8/36/8/40 px de la hoja de la tienda.
         *
         * Con `directo` la marca del sondeo viaja EN LA PROPIA ETIQUETA, asi
         * que el campo conserva su padre real. Exige `envoltorio` vacio, que
         * es justo el caso donde tiene sentido.
         */
        if (($escena['directo'] ?? false) === true) {
            $crudo = (string) preg_replace(
                '#^<([a-z]+)#i',
                '<$1 data-campo="' . $id . '" data-tag="' . $tag . '"',
                $crudo,
                1
            );
            $interior .= $crudo . $cerrar($tag);
        } else {
            $interior .= '<div data-campo="' . $id . '" data-tag="' . $tag . '">'
                . $escena['envoltorio'][0] . $crudo . $cerrar($tag) . $escena['envoltorio'][1]
                . '</div>';
        }
    }

    $abre = implode('', $escena['ancestros']);
    $cierra = '';
    foreach (array_reverse($escena['ancestros']) as $ancestro) {
        preg_match('#^<([a-z]+)#i', $ancestro, $nombre);
        $cierra .= '</' . strtolower($nombre[1]) . '>';
    }
    /*
     * EL CONTENEDOR TAMBIEN SE MIDE. La hoja de la vista no lleva solo la
     * piel del campo: lleva la REJILLA que los coloca. Si acotar una regla
     * moviera la rejilla, una medida que solo mirase el campo lo dejaria
     * pasar. El contenedor mas interno se marca para que el sondeo lo lea.
     */
    $marca = htmlspecialchars($escena['id'], ENT_QUOTES);
    $ultimo = $escena['ancestros'][count($escena['ancestros']) - 1];
    $posicion = strrpos($abre, $ultimo);
    $abre = substr($abre, 0, $posicion)
        . (string) preg_replace('#^<([a-z]+)#i', '<$1 data-rejilla="' . $marca . '"', $ultimo, 1)
        . substr($abre, $posicion + strlen($ultimo));
    $bloque = '<div data-escena="' . htmlspecialchars($escena['id'], ENT_QUOTES) . '" style="padding:12px">'
        . $abre . $interior . $cierra . '</div>';
    if (($escena['raiz'] ?? 'main') === 'overlay') {
        $fueraDelLienzo .= $bloque;
    } else {
        $fragmento .= $bloque;
    }
}

/* -------------------------------------------------------------------------
 * TESTIGOS: LO QUE `.label-mono` VISTE FUERA DE LOS CAMPOS.
 *
 * ---------------------------------------------------------------------------
 * POR QUE ESTAN AQUI
 * ---------------------------------------------------------------------------
 * `.label-mono` NO es una clase de campo: es el dialecto tipografico del CRM.
 * CONTADO sobre el arbol del core -sin `modules/` ni `modules_lab/`- tiene
 * 2.130 sujetos literales en 106 ficheros, y solo 27 son campos. Los otros
 * 2.103 son parrafos, tramos, ETIQUETAS de campo, cabeceras de tabla,
 * insignias, botones y pies.
 *
 * Por eso este lote NO TOCA LA REGLA: le quita la clase a los 27 campos y
 * deja la regla exactamente como esta. Estos testigos son la MEDIDA de esa
 * afirmacion. Si alguien acotara `.label-mono` -por ejemplo con
 * `:not(.ui-field)`, que para 27 sujetos de 2.130 seria pagar el shell entero
 * por un lote pequeno- o le tocara el `text-transform`, aqui se veria.
 *
 * ---------------------------------------------------------------------------
 * Y EL `text-transform` IMPORTA ESPECIALMENTE
 * ---------------------------------------------------------------------------
 * `.label-mono` declara CUATRO propiedades: familia, cuerpo, interletraje y
 * `text-transform: uppercase`. El barrido de mayusculas es OTRO LOTE que el
 * usuario separo expresamente, asi que este no puede moverlo ni de rebote.
 * Quitarle la clase a un campo no es aquel barrido -lo que ahi se destransforma
 * es el DATO que el usuario escribe o elige, no una etiqueta-, pero estos
 * testigos son la prueba de que ninguna etiqueta, cabecera ni insignia perdio
 * sus versalitas.
 *
 * Cada testigo se escribe VERBATIM como lo escribe su fichero, con la
 * referencia al lado.
 * ---------------------------------------------------------------------- */

$testigos = [
    // views/partials/core_list_complete.php:217 -- cabecera de columna de
    // TODA lista del CRM.
    'cabecera-de-lista' => [
        'ancestros' => ['<table>', '<thead>', '<tr>'],
        'marcado' => '<th class="px-4 py-4 label-mono text-secondary">Nombre</th>',
    ],
    // views/notas.php:2242 -- el pie de recuento de la lista.
    'pie-de-recuento' => [
        'ancestros' => ['<div class="mt-3 flex flex-col md:flex-row md:items-center md:justify-between gap-3">'],
        'marcado' => '<p class="label-mono text-[10px] text-secondary">Mostrando 20 de 148 notas</p>',
    ],
    // views/notas.php:2243 -- la ETIQUETA que acompana al `select` de pagina.
    // Es el sujeto legitimo de la clase, y el vecino del que los 27 la
    // copiaron.
    'etiqueta-de-paginacion' => [
        'ancestros' => ['<div class="flex items-center gap-2">'],
        'marcado' => '<label class="label-mono text-[10px] text-secondary">Por página</label>',
    ],
    // views/configuracion_auditoria.php:561 -- la etiqueta de una casilla de
    // columna, con la casilla migrada dentro.
    'etiqueta-de-casilla' => [
        'ancestros' => ['<div class="flex flex-wrap gap-2">'],
        'marcado' => '<label class="label-mono text-[9px] text-primary inline-flex items-center gap-1">Fecha</label>',
    ],
    // admin.php:1687 -- la insignia de modo admin de la barra superior.
    'insignia-modo-admin' => [
        'ancestros' => ['<div class="flex items-center gap-3">'],
        'marcado' => '<span class="items-center rounded-full border border-tertiary/25 bg-tertiary/10 px-2 py-0.5 label-mono text-[8px] uppercase tracking-[0.22em] text-tertiary">Modo admin</span>',
    ],
    // admin.php:1701 -- el recordatorio de atajo del buscador global.
    'atajo-de-teclado' => [
        'ancestros' => ['<div class="flex items-center gap-2">'],
        'marcado' => '<span class="label-mono text-[9px] text-secondary/70">Ctrl+K</span>',
    ],
    // assets/js/activity-observatory.js:85 -- un sujeto que NO esta en ningun
    // `.php`: lo escribe el JavaScript al pintar el observatorio.
    'linea-de-observatorio' => [
        'ancestros' => ['<div class="mt-1 flex items-center justify-between gap-2">'],
        'marcado' => '<p class="label-mono text-[9px] text-secondary">Agente IA</p>',
    ],
];

/*
 * LA REFERENCIA DE LA PRIMITIVA.
 *
 * La comprobacion de adopcion falsa no puede llevar la familia escrita a
 * mano: `font-sans` resuelve a lo que el tema diga, y fijar
 * `"IBM Plex Sans", sans-serif` en la prueba la ataria a un tema concreto.
 * Aqui se emite un campo con EXACTAMENTE lo que emite `ui_field_classes()` y
 * nada mas, y la prueba compara contra lo que ese campo mide. Si manana el
 * tema cambia de familia, la referencia cambia con el y la prueba sigue
 * diciendo lo mismo: que el campo lleva la tipografia de la primitiva y no
 * la de una clase ajena.
 */
/*
 * Y LA REFERENCIA DEL EJE DE FAMILIA, POR EL MISMO MOTIVO.
 *
 * Un campo que declara `mono` no puede compararse contra `text-md`: mediria
 * distinto A PROPOSITO y la comprobacion lo llamaria adopcion falsa. Necesita
 * su propia referencia, emitida igual -por la primitiva y nada mas-, para que
 * lo que se exija sea `--font-label` resuelto por el tema y no una cadena
 * escrita a mano.
 */
$fragmento .= '<div data-escena="referencia/primitiva" style="padding:12px">'
    . '<input data-referencia="text-md" class="' . ui_field_classes('text', 'md') . '">'
    . '<select data-referencia="select-sm" class="' . ui_field_classes('select', 'sm') . '"><option>x</option></select>'
    . '<input data-referencia="mono-md" class="' . ui_field_classes('text', 'md', 'block', 'mono') . '">'
    . '<select data-referencia="mono-sm" class="' . ui_field_classes('select', 'sm', 'block', 'mono') . '"><option>x</option></select>'
    . '</div>';

/*
 * -------------------------------------------------------------------------
 * REFERENCIA DE CADA UTILIDAD QUE EL AUTOR ESCRIBE AL LADO.
 * -------------------------------------------------------------------------
 *
 * Nace de la UNDECIMA PRUEBA ROJA POR EL MOTIVO EQUIVOCADO de esta serie, y
 * el motivo es el de siempre: la comprobacion exigia a TODO campo migrado el
 * cuerpo de su escalon y el `text-transform` de la primitiva, y hay campos
 * que declaran otro EN EL MARCADO y lo reciben. Al medir por primera vez las
 * areas de codigo -que van a `text-xs` desde que se migraron- y el IBAN -que
 * va a `uppercase`-, salieron 16 falsos que no lo eran.
 *
 * Es la misma leccion que el relleno con hueco de icono: `pl-9` al lado de la
 * primitiva NO es adopcion falsa, es el autor decidiendo lo que la primitiva
 * no decide. `ui_field_primitive_contract_test.php` lo tiene escrito desde el
 * lote 1: el cuerpo se baja con una utilidad al lado PORQUE GANA por orden de
 * emision, y la primitiva no declara `text-transform` en el campo.
 *
 * Pero lo esperado NO se escribe a mano -12 px, 10 px-, por lo mismo que no
 * se escribe la familia: ataria la prueba a una escala concreta. Aqui se
 * emite un campo POR CADA utilidad de cuerpo o de caja que aparezca en el
 * marcado medido, con esa utilidad y nada mas, y lo esperado sale de lo que
 * ese campo mide.
 *
 * Y no lo ablanda: si la utilidad declarada PERDIERA -que es exactamente lo
 * que le pasaba a `font-mono`-, el campo mediria lo de la primitiva, la
 * referencia otra cosa, y la comprobacion se pondria roja. La regla queda
 * igual de estricta para las tres propiedades: lo que el marcado declara,
 * el campo lo tiene que recibir.
 */
$utilidadesMedidas = [];
if (preg_match_all('#<[a-z]+[^>]*\bdata-vsg="[^"]*"[^>]*>#i', $fragmento . $fueraDelLienzo, $marcas) > 0) {
    foreach ($marcas[0] as $marca) {
        if (preg_match('#\bclass="([^"]*)"#i', $marca, $atributo) !== 1) {
            continue;
        }
        foreach (preg_split('#\s+#', trim($atributo[1]), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $utilidad) {
            $esCuerpo = preg_match('#^text-(xs|sm|base|lg|\d?xl)$#', $utilidad) === 1
                || preg_match('#^text-\[\d+(\.\d+)?(px|rem|em)\]$#', $utilidad) === 1;
            $esCaja = in_array($utilidad, ['uppercase', 'lowercase', 'capitalize', 'normal-case'], true);
            if ($esCuerpo || $esCaja) {
                $utilidadesMedidas[$utilidad] = true;
            }
        }
    }
}
ksort($utilidadesMedidas);
$fragmento .= '<div data-escena="referencia/utilidades" style="padding:12px">';
foreach (array_keys($utilidadesMedidas) as $utilidad) {
    $fragmento .= '<input data-referencia="util:' . htmlspecialchars($utilidad, ENT_QUOTES)
        . '" class="' . htmlspecialchars($utilidad, ENT_QUOTES) . '">';
}
$fragmento .= '</div>';

foreach ($testigos as $id => $testigo) {
    $abre = implode('', $testigo['ancestros']);
    $cierra = '';
    foreach (array_reverse($testigo['ancestros']) as $ancestro) {
        preg_match('#^<([a-z]+)#i', $ancestro, $nombre);
        $cierra .= '</' . strtolower($nombre[1]) . '>';
    }
    $marcado = (string) preg_replace(
        '#^<([a-z]+)#i',
        '<$1 data-testigo="' . htmlspecialchars($id, ENT_QUOTES) . '"',
        $testigo['marcado'],
        1
    );
    $fragmento .= '<div data-escena="testigo/' . htmlspecialchars($id, ENT_QUOTES) . '" style="padding:12px">'
        . $abre . $marcado . $cierra . '</div>';
}

if ((string) ($argv[1] ?? '') !== 'page') {
    echo $fragmento . $fueraDelLienzo;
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
    // Sin capa, y por eso entra: es la hoja de la escena `crm-help/composer`.
    'assets/css/crm-help.css',
    // Sin capa tampoco: las hojas de las escenas `intranet/*` y `corechat/*`.
    'assets/css/intranet.css',
    'assets/css/corechat.css',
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
    . '</head><body class="admin-workspace"><main><div id="main-content">' . $fragmento . '</div></main>'
    . $fueraDelLienzo
    . '<pre id="probe-out" style="position:fixed;left:-9999px"></pre>'
    . '</body></html>';
