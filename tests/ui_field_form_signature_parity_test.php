<?php

declare(strict_types=1);

/**
 * LOS FORMULARIOS MIGRADOS SIGUEN ENVIANDO LO MISMO.
 *
 * ---------------------------------------------------------------------------
 * QUE ES ESTO Y POR QUE NO HAY UNA COPIA POR VISTA
 * ---------------------------------------------------------------------------
 * `tests/tareas_task_modal_form_parity_test.php` demostro en el lote 1 que
 * migrar la piel del modal de nueva tarea no cambiaba ni un `name`. Es la
 * prueba correcta y sigue en pie: rinde el modal de verdad con su fixture y
 * compara la firma del HTML resultante.
 *
 * Lo que NO se puede hacer es copiarla sesenta veces. Esta serie va de retirar
 * divergencia; seis copias del mismo comparador la reintroducirian por la
 * puerta de atras. Asi que el comparador vive UNA sola vez en
 * `tests/fixtures/ui_field_form_signature.php` y aqui solo hay un manifiesto:
 * cada vista migrada aporta su instantanea y nada mas.
 *
 * ---------------------------------------------------------------------------
 * DE DONDE SALE CADA INSTANTANEA
 * ---------------------------------------------------------------------------
 * Se graba DEL FICHERO SIN MIGRAR, antes de tocar una sola clase, con:
 *
 *     php tests/ui_field_form_signature_parity_test.php --record views/xxx.php
 *
 * y se comitea EN EL MISMO LOTE que la migracion. Si despues de migrar la
 * firma no es identica byte a byte, la migracion rompio algo y la prueba lo
 * dice con el numero de control y las dos lineas.
 *
 * Grabar despues de migrar convertiria la prueba en una tautologia. Por eso el
 * modo de grabado es explicito, nunca automatico ante un fallo, y por eso la
 * instantanea es un fichero versionado: el commit ensena de donde salio.
 *
 * ---------------------------------------------------------------------------
 * QUE SE HACE SI FALLA
 * ---------------------------------------------------------------------------
 * Si el cambio era intencionado -se anade un campo, se retira otro-, se
 * regraba la instantanea EN EL MISMO COMMIT que lo provoca y se explica ahi.
 * Si no lo era, es dano funcional: hay que deshacerlo.
 */

require_once __DIR__ . '/fixtures/ui_field_form_signature.php';

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$snapshotDir = $baseDir . '/tests/fixtures/ui_field_parity';

/**
 * MANIFIESTO. Vista migrada => nombre de su instantanea.
 *
 * Una linea por lote. El orden es el de migracion, de mayor a menor censo.
 *
 * ---------------------------------------------------------------------------
 * REGRABADO DEL LOTE DE FILTROS DE TABLA -- que se fue y a donde
 * ---------------------------------------------------------------------------
 * Tres instantaneas se regrabaron al unificar los controles de filtro, porque
 * sus controles DEJARON DE ESTAR EN LA VISTA: la vista pasa a DECLARAR sus
 * grupos y los pinta `views/partials/core_table_filter_groups.php`, que este
 * comparador no escanea. Medido con `array_diff` sobre las dos firmas, ni un
 * control cambio y ni uno aparecio; solo se fueron estos, exactamente:
 *
 *   views/partials/clientes/lista.php  162 -> 156 (-6)
 *       3 botones de `client_type`, 1 de `insight` (en bucle) y 2 de `tag_id`
 *   views/notas.php                    146 -> 144 (-2)
 *       2 botones de `category` (el "Todas" y el del bucle)
 *   views/tareas.php                   172 -> 168 (-4)
 *       los 4 `<select>` de `status`, `label_id`, `assignee_id` y `category_id`
 *
 * LA GARANTIA NO SE PIERDE, CAMBIA DE SITIO. Regrabar aqui dejaria sin cubrir
 * justo lo migrado, asi que quien lo cubre ahora es
 * `tests/core_table_filter_groups_contract_test.php`: rinde el bloque de esas
 * vistas TAL COMO ESTABA EN HEAD -guardado en
 * `tests/fixtures/core_table_filter_groups/`- y la declaracion de hoy con el
 * MISMO entorno de variables, y compara URLs, parametros, destinos HTMX,
 * identificadores y contadores. Es una comparacion de comportamiento, no de
 * texto fuente, asi que es mas fuerte que la que aqui se regraba.
 *
 * ---------------------------------------------------------------------------
 * REGRABADO DE AUDITORIA 2026-09-20 -- ocho instantaneas que se quedaron atras
 * ---------------------------------------------------------------------------
 * Ocho vistas llevaban semanas en rojo y el rojo se daba por "ajeno", que es
 * la peor forma de tener una prueba: encendida y desatendida. Auditadas una a
 * una, el desfase es de funcionalidad anadida por commits reales, no de dano:
 *
 *   views/topbar_icons.php              +1  boton de tema claro/oscuro   f5df547
 *   views/prospectos.php                +2  ordenar por columna          f5988fb
 *   views/partials/clientes/lista.php   +2  ordenar por columna          f5988fb
 *   views/tareas.php                    +6  seleccion multiple y estado  f5988fb
 *   views/partials/gestion_facturacion  ~1  vista previa -> primitive    f5988fb
 *   views/propuestas_presupuestos.php   ~2  vista previa -> primitive    f5988fb
 *   views/booking_panel.php             +9/-1 cambio de cita con aviso   f5988fb
 *   views/configuracion_api.php         +1  copiar endpoint publico      86949fe
 *                                       ~3  textos de confirmacion       CFG-070
 *
 * COMPROBADO ANTES DE REGRABAR, no despues: el conjunto de `name=` de cada
 * instantanea es identico al de HEAD salvo altas -`id`, `reservation_id` y
 * `start_at` del cambio de cita, `status` de la accion masiva de tareas-. Ni
 * un `name` perdido en ninguna de las ocho. La unica baja de control es el
 * boton "Ver capacidades activas" de Booking, que su commit retiro a
 * proposito y que ya no existe en la vista.
 */
$manifiesto = [
    'views/configuracion_api.php' => 'configuracion_api',
    'views/propuestas_presupuestos.php' => 'propuestas_presupuestos',
    'views/partials/clientes/lista.php' => 'clientes_lista',
    'views/configuracion_general.php' => 'configuracion_general',
    'views/booking_panel.php' => 'booking_panel',
    'views/configuracion_agentes.php' => 'configuracion_agentes',
    'views/configuracion_facturacion.php' => 'configuracion_facturacion',
    'views/partials/gestion_facturacion.php' => 'gestion_facturacion',
    'views/notas.php' => 'notas',
    'views/tareas.php' => 'tareas',
    'views/partials/clientes/detalle.php' => 'clientes_detalle',
    'views/partials/gestion_gastos.php' => 'gestion_gastos',
    'views/mensajes.php' => 'mensajes',
    'views/extracciones.php' => 'extracciones',
    'views/configuracion_pagos.php' => 'configuracion_pagos',
    'views/partials/theme_studio.php' => 'theme_studio',
    'views/prospectos.php' => 'prospectos',
    'views/configuracion_triggers.php' => 'configuracion_triggers',

    /*
     * LOTE DE VISTAS PEQUENAS. Ocho ficheros de censo corto -de 1 a 4 campos-
     * que no tenian instantanea porque hasta ahora no se habia tocado ni uno.
     * Se grabaron con `--record` de cada fichero ANTES de la primera
     * sustitucion, y por eso entran aqui en el mismo lote que las migra.
     */
    'views/ayuda.php' => 'views__ayuda',
    'views/configuracion_temas.php' => 'views__configuracion_temas',
    'views/configuracion_portal_clientes.php' => 'views__configuracion_portal_clientes',
    'views/prospectos_etiquetas.php' => 'views__prospectos_etiquetas',
    'views/grupos.php' => 'views__grupos',
    'views/partials/grupo_permisos.php' => 'views__partials__grupo_permisos',
    'views/partials/core_dashboard_grid_editor.php' => 'views__partials__core_dashboard_grid_editor',
    'views/partials/knowledge/_books_table_rows.php' => 'views__partials__knowledge___books_table_rows',

    /*
     * LOTE DE CONFIGURACION Y OPERACION. Seis vistas de censo medio sin hoja
     * propia: ninguna de las seis escribe un `<style>`, asi que su piel salia
     * entera del atributo `class` y migrarla es adopcion real. Instantaneas
     * grabadas de cada fichero ANTES de la primera sustitucion.
     */
    'views/configuracion_auditoria.php' => 'views__configuracion_auditoria',
    'views/configuracion_papelera.php' => 'views__configuracion_papelera',
    'views/configuracion_seguridad.php' => 'views__configuracion_seguridad',
    'views/configuracion_sidebar.php' => 'views__configuracion_sidebar',
    'views/solicitudes_datos.php' => 'views__solicitudes_datos',
    'views/informes.php' => 'views__informes',
    'views/whiteboards.php' => 'views__whiteboards',

    /*
     * ADOPCION DE CoreSelect. Estas dos vistas NO migran su piel en este lote:
     * lo que ganan es el selector unico del framework. Su instantanea entra
     * aqui porque la pregunta que responde es exactamente la de este
     * comparador -si el `<select>` sigue enviando lo mismo- y la respuesta
     * tiene que ser SI aunque el control se vea distinto. Como
     * `data-core-select*` cuenta como atributo funcional, se compara con esos
     * atributos apartados y se exige aparte que esten; ver
     * `$adopcionCoreSelect`.
     */
    'views/correo.php' => 'views__correo',
    'views/partials/mail_thread_slideover.php' => 'views__partials__mail_thread_slideover',
    /*
     * `admin.php` NO es una vista: es el shell del CRM. Entra en el
     * manifiesto porque el lote de las hojas escritas dentro de la vista le
     * migro 30 de sus 31 campos -el asistente inicial, el modal de
     * accesibilidad y el buscador del launchpad-, y ahi cualquier atributo
     * perdido no rompe una pantalla, las rompe todas. Su instantanea se
     * grabo de `git show HEAD:admin.php`, ANTES de tocar una sola clase.
     */
    'admin.php' => 'admin',

    /*
     * LOTE DE LAS DOS HOJAS QUE BLOQUEABAN. Ninguna de las dos vistas escribe
     * un `<style>`: lo que las bloqueaba era una hoja AJENA sin capa
     * -`crm-compact-base.css` para el buscador del catalogo, `crm-help.css`
     * para el compositor de la ayuda-. Instantaneas grabadas de cada fichero
     * ANTES de la primera sustitucion.
     */
    'views/topbar_icons.php' => 'views__topbar_icons',
    'views/partials/crm_help/widget.php' => 'views__partials__crm_help__widget',

    /*
     * LOTE DE `usuarios`. Trece campos con UN SOLO dialecto
     * -`core-pines-modal__input w-full border px-3 py-2 text-sm`- repartidos por
     * los cuatro modales de la vista. La vista no escribe hoja: su piel salia
     * de `.core-pines-modal--settings .core-pines-modal__input:not(.ui-field)`,
     * que YA estaba acotada, asi que la primitiva la releva sin pelea.
     * Instantanea grabada ANTES de la primera sustitucion.
     */
    'views/usuarios.php' => 'views__usuarios',

    /*
     * LOTE DE FORMULARIOS. Las tres superficies del constructor de
     * formularios. Instantaneas grabadas de cada fichero ANTES de la primera
     * sustitucion. `builder.php` y `submissions.php` migran sus campos
     * enteros -incluidos los que viven dentro de plantillas de JavaScript, que
     * reciben la primitiva como isla PHP-; `manage.php` deja fuera el `select`
     * que ES la insignia de estado de su columna, declarado en la guarda.
     */
    'views/formularios/builder.php' => 'views__formularios__builder',
    'views/formularios/manage.php' => 'views__formularios__manage',
    'views/formularios/submissions.php' => 'views__formularios__submissions',

    /*
     * LOTE DE CONOCIMIENTO. Las tres superficies del gestor de conocimiento.
     * Instantaneas grabadas de cada fichero ANTES de la primera sustitucion.
     * `_manage.php` deja fuera el `<textarea class="hidden">` que espeja el
     * editor EditorJS, declarado en la guarda.
     *
     * OJO CON `views/knowledge.php`: dos de sus campos viven dentro de una
     * plantilla de JavaScript con `replace(/"/g, ...)`, y esa comilla suelta
     * descuadra tambien AQUI el emparejado del extractor. La instantanea se
     * grabo de HEAD con esa misma limitacion, asi que la comparacion es
     * consigo misma y sigue detectando cualquier movimiento en lo que si ve.
     */
    'views/knowledge.php' => 'views__knowledge',
    'views/partials/knowledge/_manage.php' => 'views__partials__knowledge___manage',
    'views/partials/knowledge/_books_table.php' => 'views__partials__knowledge___books_table',

    /*
     * LOTE DE CALENDARIO Y DOS PARTIALS. La instantanea de
     * `calendario_fullcalendar.php` se grabo de `git show HEAD:...`, como se
     * hizo con `admin.php`; las otras dos, del fichero sin migrar.
     *
     * `views/partials/core_form_choice.php` es una FACHADA -CoreChoice- y por
     * eso su firma es de dos controles: el `<input>` de la eleccion y nada
     * mas. Entra igual, porque lo que aqui se vigila es que la eleccion siga
     * llevando su `type`, su `name`, su `value`, su `checked`, su `disabled`
     * y su `required` despues de recibir la primitiva al lado.
     */
    'views/calendario_fullcalendar.php' => 'views__calendario_fullcalendar',
    'views/partials/_tenant_qr.php' => 'views__partials___tenant_qr',
    'views/partials/core_form_choice.php' => 'views__partials__core_form_choice',

    /*
     * LOTE DE CAMPANAS Y TICKETS. Instantaneas grabadas de cada fichero ANTES
     * de la primera sustitucion.
     */
    'views/partials/campaigns_email_dashboard.php' => 'views__partials__campaigns_email_dashboard',
    'views/tickets.php' => 'views__tickets',
    'views/tickets_view.php' => 'views__tickets_view',

    /*
     * LOTE DE LAS DOS HOJAS SIN CAPA. `intranet.css` y `corechat.css` no eran
     * un `<style>` de vista sino dos ficheros enteros enlazados en el `<head>`
     * de `admin.php`. Las dos instantaneas se grabaron del arbol INTACTO,
     * antes de la primera sustitucion.
     */
    'views/intranet.php' => 'views__intranet',
    'views/corechat.php' => 'views__corechat',
];

/* -------------------------------------------------------------------------
 * MODO DE GRABADO. Explicito, una vista por invocacion, y solo desde la
 * linea de ordenes.
 * ---------------------------------------------------------------------- */

$recordIndex = array_search('--record', $argv, true);
if ($recordIndex !== false) {
    $target = $argv[$recordIndex + 1] ?? '';
    if ($target === '') {
        fwrite(STDERR, 'Uso: --record <ruta/de/la/vista.php>' . PHP_EOL);
        exit(2);
    }
    $target = ltrim(str_replace('\\', '/', $target), '/');
    $slug = $manifiesto[$target] ?? str_replace('/', '__', preg_replace('/\.php$/', '', $target));
    $absolute = $baseDir . '/' . $target;
    if (!is_file($absolute)) {
        fwrite(STDERR, 'No existe: ' . $target . PHP_EOL);
        exit(2);
    }
    $lines = ui_field_signature_of_source((string) file_get_contents($absolute));
    if (!is_dir($snapshotDir)) {
        mkdir($snapshotDir, 0o775, true);
    }
    $destination = $snapshotDir . '/' . $slug . '.signature.txt';
    file_put_contents($destination, implode("\n", $lines) . "\n");
    echo 'Grabados ' . count($lines) . ' controles de ' . $target . ' en '
        . substr($destination, strlen($baseDir) + 1) . PHP_EOL;
    exit(0);
}

/* -------------------------------------------------------------------------
 * Comparacion.
 * ---------------------------------------------------------------------- */

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/**
 * Compara dos firmas y devuelve las diferencias legibles.
 *
 * @param array<int, string> $esperado
 * @param array<int, string> $obtenido
 * @return array<int, string>
 */
$comparar = static function (array $esperado, array $obtenido): array {
    $diferencias = [];
    $maximo = max(count($esperado), count($obtenido));
    for ($i = 0; $i < $maximo; $i++) {
        $a = $esperado[$i] ?? '(no habia control en esta posicion)';
        $b = $obtenido[$i] ?? '(falta el control de esta posicion)';
        if ($a !== $b) {
            $diferencias[] = '#' . ($i + 1) . PHP_EOL
                . '      antes: ' . $a . PHP_EOL
                . '      ahora: ' . $b;
        }
    }
    return $diferencias;
};

/**
 * VISTAS SIN NINGUN CONTROL CON `name`, Y POR QUE.
 *
 * La comprobacion de abajo existe para que una firma no quede satisfecha con
 * un formulario vaciado. Hay una vista del manifiesto donde esa premisa es
 * falsa de origen: no es un formulario. Se declara con su motivo en vez de
 * ablandar la comprobacion para todas.
 *
 * @var array<string, string>
 */
/**
 * VISTAS QUE ADOPTAN CoreSelect EN ESTE LOTE, y cuantos `<select>` lo ganan.
 *
 * ---------------------------------------------------------------------------
 * POR QUE NO SE PUEDE COMPARAR LA FIRMA TAL CUAL
 * ---------------------------------------------------------------------------
 * `ui_field_signature_is_functional()` da por funcional TODO `data-*`, y con
 * razon: un `data-` decide comportamiento. Pero eso incluye los tres o cuatro
 * `data-core-select*` que ESTE lote anade a proposito, asi que comparar la
 * firma entera contra la instantanea de antes fallaria por el propio cambio y
 * no dice nada de lo que importa.
 *
 * Lo que importa es esto: CoreSelect es ADITIVO sobre el `<select>` nativo -el
 * elemento que envia sigue siendo el mismo-, asi que el `name`, las opciones,
 * cual viene marcada, `required`, `multiple` y `disabled` NO pueden moverse.
 * Por eso aqui la firma se compara con los `data-core-select*` APARTADOS, y
 * por separado se exige que aparezcan en el numero declarado. Apartarlos sin
 * contarlos convertiria la prueba en un permiso para no hacer nada.
 *
 * @var array<string, int>
 */
$adopcionCoreSelect = [
    'views/correo.php' => 5,
    'views/partials/mail_thread_slideover.php' => 4,
];

$sinNombreDeclarado = [
    'views/ayuda.php' => 'No es un formulario: es el buscador en cliente del centro de ayuda. `#help-search` y `#help-module-filter` filtran las tarjetas ya pintadas con JavaScript y nunca se envian, asi que ninguno lleva `name`. Los tres botones de la firma son pestanas de Alpine, no envios.',
    'views/partials/crm_help/widget.php' => 'No es un formulario: es el compositor del asistente de ayuda. No hay `<form>` y nada se envia por HTTP desde el marcado; `crm-help.js` lee el `<textarea>` por `data-crm-help-input` y manda la pregunta por `fetch`. Por eso ningun control lleva `name`, y exigirle uno seria exigirle que dejara de ser lo que es. Su instantanea sigue valiendo: lo que vigila aqui es que el `rows`, el `placeholder`, el `aria-label` y el gancho de datos no se muevan al cambiar de origen la piel.',
    'views/formularios/builder.php' => 'No es un formulario: es el CONSTRUCTOR de formularios. Sus campos describen el formulario que se esta editando -nombre, descripcion, etiqueta y nombre tecnico de cada bloque, automatizaciones-, y quien los lee es `formularios-builder.js` por `id` y por `data-role`; lo que viaja al servidor lo arma ese script en JSON contra `api/formularios/*`, no un envio del navegador. COMPROBADO CONTRA HEAD: `git show HEAD:views/formularios/builder.php` tampoco tiene ni un `name=`, asi que la ausencia es de origen y no la trajo la migracion. Su instantanea sigue valiendo: lo que vigila aqui es que los `id`, los `data-role`, los `rows`, los `type` y el orden del DOM -que es el de tabulacion del editor- no se muevan al cambiar de origen la piel.',
    'views/partials/_tenant_qr.php' => 'No es un formulario: es la tarjeta de conexion por QR de `login.php`, `portal.php` y `views/apps.php`. Sus dos `<input>` son de SOLO LECTURA -llevan `readonly`- y existen para ensenar la URL del tenant y dejar copiarla; no hay `<form>`, no hay envio y por eso ninguno lleva `name`. COMPROBADO CONTRA HEAD: tampoco lo tenian antes de migrar. Lo que su instantanea vigila es que el `id` -al que apunta el `for` de la etiqueta y del que tira el boton de copiar-, el `readonly` y el `value` no se muevan al cambiar de origen la piel.',
    'views/partials/core_form_choice.php' => 'NO es que no tenga `name`: es que su `name` viaja DENTRO DE UNA ISLA PHP. CoreChoice emite el atributo entero con `<?php echo $name !== \'\' ? \' name="\' . $escape($name) . \'"\' : \'\'; ?>`, asi que en el fuente no hay ningun `name=` literal que el extractor pueda leer, exactamente igual que pasa con `class` en CoreForm y por el mismo motivo. Es un limite del extractor, no del marcado: el `name` lo pone el array de entrada del contrato y llega al HTML rendido. Su instantanea sigue valiendo -compara las dos etiquetas y su orden-, y quien comprueba que el atributo se emite de verdad es `tests/core_form_contract_test.php`, que rinde el partial con datos y lee el HTML.',
    'views/corechat.php' => 'No es un formulario: es una aplicacion de Alpine. Los 76 controles de la firma se leen por `x-model` y `x-ref` y lo que viaja al servidor lo arma `corechat.js` en JSON contra `actions/corechat/*`; el unico `<form>` de la vista es el del buscador y lleva `@submit.prevent`, asi que no envia nada por el navegador. COMPROBADO CONTRA HEAD: `git show HEAD:views/corechat.php` tampoco tiene ni un `name=`, asi que la ausencia es de origen y no la trajo la migracion. Lo que su instantanea vigila es que los `x-model`, los `x-ref`, los `type`, los `placeholder` y el orden del DOM -que es el de tabulacion de las tres columnas- no se muevan al cambiar de origen la piel.',
    'views/partials/core_dashboard_grid_editor.php' => 'No es un formulario: es el panel de organizacion del escritorio. Su unico control -el `<select>` de punto de ruptura- se identifica por `data-dashboard-grid-breakpoint` y lo lee JavaScript; no hay `<form>`, no hay envio y por eso ningun control lleva `name`. Exigirle uno seria exigirle que dejara de ser lo que es.',
];

$assert($manifiesto !== [], 'El manifiesto declara al menos una vista migrada.');

$totalControles = 0;
foreach ($manifiesto as $vista => $slug) {
    $absolute = $baseDir . '/' . $vista;
    $snapshot = $snapshotDir . '/' . $slug . '.signature.txt';

    if (!is_file($absolute)) {
        $assert(false, $vista . ': la vista del manifiesto no existe.');
        continue;
    }
    if (!is_file($snapshot)) {
        $assert(false, $vista . ': falta su instantanea (' . $slug . '.signature.txt). Grabala con --record ANTES de migrar.');
        continue;
    }

    $esperado = array_values(array_filter(
        explode("\n", (string) file_get_contents($snapshot)),
        static fn (string $line): bool => trim($line) !== ''
    ));
    $obtenido = ui_field_signature_of_source((string) file_get_contents($absolute));
    $totalControles += count($obtenido);

    if (isset($adopcionCoreSelect[$vista])) {
        /*
         * SE CUENTA `data-core-select=` A SECAS, no "cualquier
         * `data-core-select-*`". Es el atributo por el que CoreSelect
         * engancha -`select[data-core-select]` en `selectNodes()`-, y es el
         * unico que decide si el control se monta. Contar los acompanantes
         * -`-engine`, `-search`, `-placeholder`- daria verde a un `<select>`
         * que los llevara TODOS menos el que lo monta: comprobado quitando
         * solo el de enganche, la cuenta baja y la prueba falla.
         */
        $ganados = 0;
        $obtenido = array_map(
            static function (string $linea) use (&$ganados): string {
                if (preg_match('/(?:^|\s)data-core-select=/', $linea) === 1) {
                    $ganados++;
                }
                /*
                 * El valor va SIN comillas en la firma y puede llevar
                 * espacios -`data-core-select-placeholder=Por pagina`-, asi
                 * que no vale cortar en el primer blanco: se consume hasta el
                 * siguiente `atributo=` o hasta el final de la linea.
                 */
                return (string) preg_replace(
                    '/ data-core-select(?:-[a-z-]+)?=(?:(?! [^\s=]+=).)*/',
                    '',
                    $linea,
                );
            },
            $obtenido,
        );
        $assert(
            $ganados === $adopcionCoreSelect[$vista],
            $vista . ': ' . $ganados . ' `<select>` pasan por CoreSelect (declarados '
                . $adopcionCoreSelect[$vista] . ').',
        );
    }

    $assert(
        $esperado !== [],
        $vista . ': la instantanea no esta vacia (' . count($esperado) . ' controles).'
    );
    $assert(
        count($obtenido) === count($esperado),
        $vista . ': conserva sus ' . count($esperado) . ' controles (obtenidos: ' . count($obtenido) . ').'
    );

    $diferencias = $comparar($esperado, $obtenido);
    $assert(
        $diferencias === [],
        $vista . ': FIRMA FUNCIONAL IDENTICA -- mismos controles, mismos atributos, mismo orden de DOM.'
            . ($diferencias === [] ? '' : PHP_EOL . '   ' . implode(PHP_EOL . '   ', array_slice($diferencias, 0, 10))
                . (count($diferencias) > 10 ? PHP_EOL . '   ...' . (count($diferencias) - 10) . ' mas' : '')),
    );

    /*
     * Una firma que solo se compara consigo misma puede quedar satisfecha con
     * un formulario vacio. Se exige ademas que la vista siga emitiendo al
     * menos un control con `name`: es lo que la hace un formulario.
     */
    $conNombre = 0;
    foreach ($obtenido as $linea) {
        if (preg_match('/(?:^| )name=/', $linea) === 1) {
            $conNombre++;
        }
    }
    if (isset($sinNombreDeclarado[$vista])) {
        /*
         * La vista declara que NINGUNO de sus controles lleva `name`. No se
         * salta la comprobacion: se invierte. Si manana aparece un `name`,
         * la declaracion deja de ser cierta y hay que borrarla de aqui.
         */
        $assert(
            $conNombre === 0,
            $vista . ': declarada SIN controles con `name`, y sigue sin ninguno. ' . $sinNombreDeclarado[$vista]
                . ($conNombre === 0 ? '' : ' Ahora hay ' . $conNombre . ': la declaracion ya no vale.'),
        );
    } else {
        $assert($conNombre > 0, $vista . ': sigue emitiendo controles con `name` (' . $conNombre . ').');
    }
}

/* -------------------------------------------------------------------------
 * DETECCION DE DANO. Una prueba de paridad que no sepa fallar no vale nada:
 * se compara la primera vista del manifiesto consigo misma con UN atributo
 * estropeado y se exige que el comparador lo vea.
 * ---------------------------------------------------------------------- */

$primera = (string) array_key_first($manifiesto);
$sano = ui_field_signature_of_source((string) file_get_contents($baseDir . '/' . $primera));

$sinName = $sano;
$indiceConName = null;
foreach ($sinName as $i => $linea) {
    if (preg_match('/(?:^| )name=/', $linea) === 1) {
        $indiceConName = $i;
        break;
    }
}
$assert($indiceConName !== null, 'La deteccion de dano tiene un control con `name` con el que probarse.');
if ($indiceConName !== null) {
    $sinName[$indiceConName] = preg_replace('/(?:^| )name=[^ ]*/', '', $sinName[$indiceConName], 1) ?? '';
    $assert(
        $comparar($sano, $sinName) !== [],
        'DETECCION DE DANO: perder un `name` se ve.'
    );

    $reordenado = $sano;
    if (count($reordenado) > 1) {
        [$reordenado[0], $reordenado[1]] = [$reordenado[1], $reordenado[0]];
        $assert(
            $comparar($sano, $reordenado) !== [],
            'DETECCION DE DANO: cambiar el ORDEN DEL DOM de dos controles se ve.'
        );
    }

    $recortado = array_slice($sano, 0, count($sano) - 1);
    $assert(
        $comparar($sano, $recortado) !== [],
        'DETECCION DE DANO: perder un control entero se ve.'
    );
}

/*
 * Y que el extractor NO mire `class`: si la mirara, esta serie no podria
 * migrar una sola vista sin regrabar la instantanea, que es tanto como no
 * tener prueba.
 */
$conClase = ui_field_signature_of_source('<input class="border border-neutral" name="a" type="text">');
$sinClase = ui_field_signature_of_source('<input class="ui-field font-sans" name="a" type="text">');
$assert(
    $conClase === $sinClase && $conClase !== [],
    'El extractor IGNORA `class`: la migracion de piel no mueve la firma.'
);

/*
 * Las islas PHP viajan tal cual: no se evaluan, se comparan. Es lo que permite
 * leer del fuente en vez de montar una fixture con sesenta variables
 * inventadas por vista.
 */
$isla = ui_field_signature_of_source('<input type="text" name="<?= $campo[\'slug\'] ?>" class="x">');
$assert(
    count($isla) === 1 && str_contains($isla[0], "name=<?= \$campo['slug'] ?>"),
    'Una isla PHP dentro de un atributo se compara literal, sin evaluarla.'
);

echo $failures === 0
    ? 'OK: ' . count($manifiesto) . ' vista(s) migrada(s), ' . $totalControles
        . ' controles, firma funcional identica a la de antes de migrar.' . PHP_EOL
    : 'Failures: ' . $failures . PHP_EOL;
exit($failures === 0 ? 0 : 1);
