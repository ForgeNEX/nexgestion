<?php

declare(strict_types=1);

/**
 * GUARDA DE TRINQUETE: el campo de formulario escrito a mano no crece.
 *
 * ---------------------------------------------------------------------------
 * POR QUE UN TRINQUETE Y NO UNA PROHIBICION
 * ---------------------------------------------------------------------------
 * Las guardas de esta serie -boton, insignia, seleccionado, pestana- pudieron
 * exigir CERO infractores porque su lote migro todos los sitios. Aqui no cabe:
 * medido contra HEAD antes de tocar nada, el detector encuentra 1.111 campos
 * escritos a mano en 60 ficheros del core, y ninguno pasaba por la primitiva.
 * Migrarlos de una vez seria el cambio mas facil de romper del proyecto -un
 * `name` perdido y el formulario deja de enviar lo que envia-.
 *
 * Asi que la guarda REGISTRA lo pendiente y no deja que crezca: pasa mientras
 * el conjunto no aumente y falla en cuanto aparece un campo nuevo escrito a
 * mano. La deuda queda contada, a la vista y con nombre, en vez de escondida
 * detras de un verde.
 *
 * ---------------------------------------------------------------------------
 * QUE CUENTA COMO CAMPO ESCRITO A MANO
 * ---------------------------------------------------------------------------
 * Un `<input>` -salvo `type="hidden"` y `type="range"`, que no son cajas de
 * campo-, un `<textarea>` o un
 * `<select>` del ambito vigilado cuyo atributo `class` NO pasa por la
 * primitiva. Se considera que pasa si contiene una llamada a
 * `ui_field_classes(` o la clase de componente `ui-field` que esa funcion
 * emite.
 *
 * Un campo SIN atributo `class` cuenta igual. No es un descuido del detector:
 * son 147 de los 1.111, y estan tan fuera de la primitiva como los demas -su
 * piel entera se la pone la regla global de `theme-runtime-v2.css`-. Contarlos
 * es lo que hace que el censo sea el censo.
 *
 * El atributo se mira EN CRUDO, sin quitar las islas PHP: la adopcion llega
 * precisamente por una isla (`<?php echo ui_field_classes('text'); ?>`).
 *
 * ---------------------------------------------------------------------------
 * POR QUE EL INVENTARIO SE LLAVEA POR FICHERO Y NO POR LINEA
 * ---------------------------------------------------------------------------
 * El informe SI da fichero y linea de cada sitio pendiente: es lo que hace
 * accionable la deuda. Pero la COMPARACION se hace por fichero, porque el
 * numero de linea se mueve con cualquier edicion ajena -una linea anadida
 * arriba desplaza los 82 campos de `prospectos.php`- y un trinquete que
 * fallara por eso se desactivaria a la semana. Con el techo por fichero, la
 * guarda falla exactamente cuando debe: cuando en un fichero aparece un campo
 * a mano mas de los que ya habia, o cuando aparece un fichero nuevo con
 * campos a mano.
 *
 * ---------------------------------------------------------------------------
 * QUE NO PUEDE VER, Y NO ES UN OLVIDO
 * ---------------------------------------------------------------------------
 *  - Los campos que el JavaScript construye con `document.createElement` y
 *    `setAttribute`: no hay etiqueta que leer. Los que se construyen
 *    concatenando cadenas SI se ven, porque la etiqueta esta escrita.
 *  - Los controles que genera una libreria de terceros -CoreSelect, Tagify,
 *    FilePond, flatpickr, EditorJS-: su marcado no existe en el repositorio.
 *    Su geometria la fija el contrato de CoreForm, no esta guarda.
 *  - Un `<input>` cuyo `type` sea una isla PHP y resuelva a `hidden` en
 *    ejecucion: el detector no lo puede evaluar y lo cuenta como visible.
 *    Prefiero contarlo de mas.
 *  - Una etiqueta con un `>` dentro de un valor de atributo sin comillas.
 *  - `modules/` no falla la guarda: se recorre en MODO INFORMATIVO y se
 *    reporta el recuento. Es un requisito explicito del plan -si la guarda
 *    solo mirara `views/`, el core quedaria limpio y el producto que se vende
 *    no-, pero las verticales externas tienen su propio ciclo y su propia
 *    documentacion; forzarlas hoy pararia la publicacion.
 */

require_once __DIR__ . '/lib/ui_handwritten_criteria.php';

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

/* -------------------------------------------------------------------------
 * Ambito vigilado. El mismo que la guarda del boton.
 * ---------------------------------------------------------------------- */

$scanRoots = ['views', 'src', 'mounts'];
$scanFiles = ['admin.php', 'router.php'];
$scanExtensions = ['php', 'js'];

/**
 * INVENTARIO DEL TRINQUETE. Fichero => cuantos campos escritos a mano quedan.
 *
 * Extraido del arbol DESPUES de migrar el piloto de este lote. Contra HEAD el
 * mismo detector veia 1.111 campos y los 1.111 eran infractores: ni uno pasaba
 * por la primitiva. El piloto -el formulario de nueva tarea de
 * `views/tareas.php`- dejo 1.093.
 *
 * BAJADAS POSTERIORES, una linea por lote:
 *
 *   1.093  356ea41 / 7c1d2e0   piloto: modal de nueva tarea
 *   1.030  lote por vistas     `views/configuracion_api.php`, 63 campos, retirado
 *                              del inventario porque ya no le queda ninguno
 *     972  lote por vistas     `views/propuestas_presupuestos.php`, 58 de 60; los
 *                              dos que quedan estan declarados abajo con su motivo
 *     926  lote por vistas     `views/partials/clientes/lista.php`, 49 campos
 *                              -48 que veia la guarda mas uno que NO ve, ver abajo-
 *     877  lote por vistas     `views/configuracion_general.php`, 49 campos,
 *                              retirado del inventario porque no le queda ninguno
 *     831  lote por vistas     `views/booking_panel.php`, 46 campos, retirado
 *                              del inventario porque no le queda ninguno
 *     797  lote por vistas     `views/configuracion_agentes.php`, 34 campos,
 *                              retirado del inventario porque no le queda ninguno
 *     769  lote por vistas     `views/configuracion_facturacion.php`, 28 campos,
 *                              retirado del inventario porque no le queda ninguno
 *     749  lote por vistas     `views/partials/gestion_facturacion.php`, 20 de 41.
 *                              LOS OTROS 21 SE QUEDAN, Y NO ES TRABAJO A MEDIAS:
 *                              su piel NO la deciden utilidades, la decide una
 *                              hoja de componente escrita DENTRO de la propia
 *                              vista -`.billing-new-document input, select,
 *                              textarea` y `.billing-quick-context input,
 *                              select`-. Esa hoja NO ESTA EN NINGUNA CAPA, y una
 *                              regla sin capa gana a `@layer components` -donde
 *                              vive `.ui-field`- y a `@layer utilities` -donde
 *                              viven `px-3`, `text-sm` y `w-full`-. MEDIDO en
 *                              Chromium, campo a campo, con la hoja real: anadir
 *                              la primitiva a uno de esos 21 cambia el
 *                              `min-height` de 38 a 40 px y NADA MAS -relleno
 *                              8,8/12 px, cuerpo 14,4 px, borde, radio y fondo
 *                              siguen saliendo de la hoja de la vista-. Migrarlos
 *                              bajaria el trinquete 21 sitios sin que la
 *                              primitiva mande en ninguno: adopcion falsa, que es
 *                              justo lo que esta serie persigue. Cerrarlos exige
 *                              retirar esas reglas de la hoja de la vista, y esa
 *                              hoja lleva ademas la rejilla, los atajos del
 *                              calendario y la piel de sus botones: es otro lote.
 *     710  lote por vistas     `views/notas.php`, 39 de 43. Los cuatro que quedan
 *                              son `<select multiple class="hidden">` declarados
 *                              abajo: el mismo almacen de valores que ya se
 *                              declaro en `clientes/lista.php`.
 *     667  lote por vistas     `views/tareas.php`, 43 de 44. El que queda es el
 *                              `select` que ES la insignia de estado de su
 *                              columna, declarado abajo. AVISO MEDIDO: 15 de
 *                              esos 43 viven detras de `if (false && ...)`, es
 *                              decir que HOY NO SE RINDEN. Se migran igual
 *                              -estan en el censo y en la firma-, pero la
 *                              mejora que se ve en pantalla son 28 campos, no
 *                              43. Ese bloque muerto es candidato a retirarse
 *                              en otro lote, con autorizacion expresa.
 *     642  lote por vistas     `views/partials/clientes/detalle.php`, 25 de 25,
 *                              retirado del inventario porque no le queda
 *                              ninguno. Dos dialectos de caja y uno de casilla,
 *                              sin ninguna utilidad capturada por la regla de
 *                              superficie: no habia borde que recuperar aqui.
 *     618  lote por vistas     `views/partials/gestion_gastos.php`, 24 de 24,
 *                              retirado del inventario. Doce de ellos llevan
 *                              `core-pines-modal__input`: NO se quita, se le
 *                              anade la primitiva al lado, porque esa hoja ya
 *                              acota todas sus reglas con `:not(.ui-field)` y se
 *                              apaga sola en cuanto el campo migra. Cuatro mas
 *                              viven dentro de una plantilla de JavaScript: la
 *                              primitiva entra ahi como isla PHP, que es lo que
 *                              la FORMA C de esta guarda exige.
 *     597  lote por vistas     `views/mensajes.php`, 21 de 22. El que queda es
 *                              el `input type=range` del ritmo de goteo,
 *                              declarado abajo. Se CONSERVA el dialecto
 *                              monoespaciado -`label-mono`, `font-mono`,
 *                              `text-[10px]`- y solo se retira la caja: el
 *                              barrido de mayusculas es otro lote y
 *                              `.label-mono` lleva `text-transform:uppercase`.
 *                              MEDIDO ADEMAS: `.label-mono` se define en un
 *                              `<style>` SIN CAPA de `admin.php`, asi que su
 *                              `font-size:.72rem` gana a `@layer utilities` y el
 *                              `text-[10px]` escrito a su lado ya era inerte
 *                              ANTES de migrar. La primitiva no decide el cuerpo
 *                              de esos campos; decide su caja, que es lo que se
 *                              reclama aqui.
 *     575  lote por vistas     `views/extracciones.php`, 22 de 22, retirado del
 *                              inventario. Un solo dialecto de caja con `h-10`
 *                              explicito: el alto pasa a decidirlo el relleno de
 *                              la primitiva, que es lo que el reporte pedia.
 *     554  lote por vistas     `views/configuracion_pagos.php`, 21 de 21,
 *                              retirado del inventario. AQUI ESTABA LA MITAD DEL
 *                              DEFECTO DE `bg-white`: diez de sus `select` lo
 *                              escribian, y la regla de SUPERFICIE les daba el
 *                              borde de tarjeta en vez del de campo. MEDIDO en
 *                              Chromium, los mismos diez campos antes y despues:
 *                                antes  #C7D1DE  1.54:1 sobre tarjeta, 1.32:1
 *                                       sobre superficie hundida
 *                                ahora  #6D7A91  4.34:1 y 3.72:1
 *                              Es decir, pasan de la mitad del 3:1 que exige
 *                              WCAG 1.4.11 a cumplirlo en las dos superficies.
 *                              No lo arregla el tema: lo arregla migrar, porque
 *                              la primitiva trae su propio fondo y la utilidad
 *                              capturada desaparece con ella.
 *     539  lote por vistas     `views/partials/theme_studio.php`, 15 de 21. Las
 *                              seis que quedan son MUESTRAS DE COLOR de 32x28
 *                              donde la caja es el dato, declaradas abajo con la
 *                              medida. Sus seis casillas hexadecimales SI migran,
 *                              y lo hacen en escalon `sm` con ancho `auto`:
 *                              comparten una fila en linea con la muestra y `md`
 *                              las llevaria a 40 px descuadrando la fila. Es el
 *                              caso para el que `.ui-field--sm` esta escrito.
 *     460  lote por vistas     `views/prospectos.php`, 79 de 82 -el mayor del
 *                              censo-. Los tres que quedan son
 *                              `<select multiple class="hidden">` declarados
 *                              abajo: el mismo almacen de valores ya declarado
 *                              en `clientes/lista.php` y en `notas.php`.
 *                              MEDICION QUE NO CONFIRMA LO ESPERADO, y queda
 *                              escrita porque orientaba el lote: se esperaba
 *                              que los 21 campos desde la linea 3937 salieran
 *                              SIN CONTORNO por no llevar ninguna utilidad
 *                              `border`. NO ES ASI. Medido en Chromium con la
 *                              ascendencia real -`.core-pines-modal--settings
 *                              .core-pines-modal--commercial`-, esos 21 ya
 *                              tenian borde de 1 px a 4.34:1: se lo da el
 *                              bloque de `core-pines.css` que declara
 *                              `border: 1px solid var(--ds-component-input-
 *                              border)`, y esa hoja NO ESTA EN NINGUNA CAPA,
 *                              asi que gana al `border-width: 0` del preflight
 *                              de Tailwind, que si esta en `@layer base`. El
 *                              contorno no se pierde por falta de utilidad
 *                              cuando hay una hoja sin capa que lo pone. La
 *                              migracion no arregla ahi un borde roto -no lo
 *                              habia-: lo que hace es que ese borde deje de
 *                              depender de una hoja heredada, porque el
 *                              `:not(.ui-field)` de esa misma hoja la apaga en
 *                              cuanto el campo migra y la primitiva pasa a
 *                              poner el suyo, medido en el mismo valor.
 *     443  lote por vistas     `views/configuracion_triggers.php`, 17 de 67.
 *                              LOS OTROS 50 SE QUEDAN, Y ES EL MISMO CASO YA
 *                              DECLARADO EN `gestion_facturacion`: el
 *                              constructor visual pinta sus campos con una
 *                              hoja de componente escrita DENTRO de la vista,
 *                              en un `<style>` SIN CAPA y SIN `:not(.ui-field)`
 *                              -`.vb-simple-input, .vb-simple-select,
 *                              .vb-simple-fields input|select|textarea` y
 *                              `.df-node .box input|select|textarea`-. Una
 *                              regla sin capa gana a `@layer components`
 *                              -donde vive `.ui-field`- y a `@layer utilities`.
 *                              MEDIDO en Chromium, caso a caso, con esa misma
 *                              hoja: anadir la primitiva a uno de esos 50
 *                              cambia el `min-height` de 38 a 40 px y NADA
 *                              MAS. Relleno (10/12 px en el constructor
 *                              simple, 8 px en el nodo), radio, cuerpo de
 *                              letra (14 px y 12 px), fondo, color y ancho de
 *                              borde siguen saliendo de la hoja de la vista;
 *                              en el `select` no cambia ni el alto. Bajaria el
 *                              trinquete 50 sitios sin que la primitiva mande
 *                              en ninguno: adopcion falsa.
 *                              41 de esos 50 estan ademas ESCRITOS DENTRO DE
 *                              PLANTILLAS DE JAVASCRIPT que construyen los
 *                              nodos de Drawflow por concatenacion, asi que
 *                              cerrarlos no es cambiar un atributo: es retirar
 *                              esa hoja, que lleva ademas el lienzo, los nodos
 *                              y las tarjetas del constructor. Es otro lote.
 *                              LOS 17 QUE SI MIGRAN son los que pintan
 *                              utilidades de Tailwind -la barra de cron, los
 *                              filtros de ejecuciones, la purga y el
 *                              simulador-, donde la primitiva SI manda.
 *                              UNO DE ELLOS ENTRA POR CONCATENACION, no por
 *                              isla: el selector de «por pagina» se escribe
 *                              dentro de una cadena PHP de comilla simple, asi
 *                              que la primitiva entra como
 *                              `' . ui_field_classes(...) . '`. El detector lo
 *                              ve igual, porque lee el atributo EN CRUDO.
 *     358  lote de las hojas escritas DENTRO de la vista.
 *                              El segundo origen que quedaba no era una hoja
 *                              suelta: eran tres `<style>` escritos dentro de
 *                              la propia vista. Una regla sin capa gana a
 *                              `@layer components` -donde vive `.ui-field`- y
 *                              a `@layer utilities`, asi que anadir la
 *                              primitiva no cambiaba quien mandaba.
 *                                `views/partials/gestion_facturacion.php`, 21
 *                              de 21, retirado del inventario. Se acotan con
 *                              `:not(.ui-field)` las cinco reglas de campo de
 *                              su hoja -`.billing-quick-context`,
 *                              `.billing-new-document`, `__lines` y las dos de
 *                              la piel oscura de `.billing-editor-pane`- y se
 *                              RETIRA `.billing-client-search-shell input {
 *                              padding-left: 2.6rem !important }`, que era lo
 *                              unico que la hoja le seguia decidiendo a un
 *                              campo YA migrado en el lote anterior: ese hueco
 *                              es el sitio de la lupa y pasa al marcado como
 *                              `pl-[2.6rem]`. MEDIDO: los mismos 41,6 px antes
 *                              y despues; cambia el origen, no el pixel.
 *                                `admin.php`, 30 de 31, y la medicion NO
 *                              confirma lo que el encargo suponia: de sus 31
 *                              campos la hoja de la vista solo decidia UNO,
 *                              `#launchpad-search`. Los otros 30 llevaban
 *                              utilidades de Tailwind -22 del asistente
 *                              inicial-, `core-pines-modal__input` -3 selects
 *                              del modal de accesibilidad, cuya hoja ya estaba
 *                              acotada- o ninguna clase -4 casillas-. LO QUE
 *                              SI APARECIO, y no estaba previsto: los cuatro
 *                              sitios cuelgan del `body`, FUERA de
 *                              `#main-content`, asi que la regla global de
 *                              `theme-runtime-v2.css` -que dentro del lienzo
 *                              impone borde, radio y fondo con `!important`-
 *                              alli no llega, y su piel entera salia del
 *                              marcado. Medido en Chromium con la ascendencia
 *                              real: el asistente pintaba su borde a 20 % de
 *                              alfa y el launchpad al 15 %, los dos muy por
 *                              debajo del 3:1 que WCAG 1.4.11 exige; ahora los
 *                              dos en #6D7A91. El bloque `#launchpad-search`
 *                              se RETIRA de la hoja -no se acota: tenia un
 *                              solo sujeto y acotarlo lo dejaria muerto- y su
 *                              hueco de lupa viaja como `pl-9`. Las 4 casillas
 *                              obligaron ademas a acotar
 *                              `.core-pines-choice > input` en
 *                              `core-pines.css`: coincidia en el TAMANO
 *                              -1.125rem son los mismos 18 px que
 *                              `size-[18px]`- pero no en el acento, que salia
 *                              de `--core-pines-choice-accent` en vez de
 *                              `semantic.action.primary`. Llevan `m-0` al lado
 *                              porque la primitiva no emite margen.
 *                                `views/configuracion_triggers.php`, 11 de 50.
 *                              LOS OTROS 39 SE QUEDAN, Y EL MOTIVO MEDIDO NO
 *                              ES "estan en JavaScript": es que la MISMA
 *                              plantilla sirve DOS geometrias. `selectHtml` y
 *                              `actionFieldsHtml` se llaman desde
 *                              `actionNodeHtml` -que pinta dentro de
 *                              `.df-node .box`: 12 px de cuerpo, 8 px de
 *                              relleno- y desde `#trigger-simple-action-fields`
 *                              -que es `.vb-simple-fields`: 14 px y 10/12 px-.
 *                              Una sola cadena de clases no puede servir las
 *                              dos, y la del nodo decide ademas donde caen los
 *                              conectores del lienzo de Drawflow. Cerrarlos
 *                              exige separar las dos plantillas, es decir,
 *                              reescribir el constructor. LOS 11 QUE SI MIGRAN
 *                              son los que solo pinta el constructor simple:
 *                              los cuatro `select` de sus tres pasos, nombre y
 *                              prioridad, los tres del simulador y los dos de
 *                              `conditionValueFieldHtml` -que el nodo NO usa:
 *                              `conditionNodeHtml` lleva su propia copia sin
 *                              clases-. La regla `.vb-simple-*` queda acotada
 *                              con `:not(.ui-field)`; `.df-node .box` no se
 *                              toca.
 *                                La geometria de las tres pantallas, antes y
 *                              despues y en un navegador, la mide
 *                              `tests/ui_field_view_stylesheet_geometry_render_test.js`,
 *                              que ademas exige que ningun campo con la clase
 *                              puesta mida distinto de lo que la primitiva
 *                              prescribe: adopcion falsa no cuenta.
 *     422  lote campos personalizados
 *                              `views/configuracion_campos.php` (16) y
 *                              `views/partials/custom_field_control.php` (5),
 *                              las dos superficies del plan del disenador
 *                              visual de campos. Las dos quedan a CERO y se
 *                              retiran del inventario.
 *                              TRES DE LOS CINCO DEL RENDERIZADOR COMPARTIDO
 *                              NECESITARON REORDENAR ATRIBUTOS, y conviene
 *                              decir por que: el detector corta la etiqueta
 *                              en el primer `>` fuera de comillas, y el `?>`
 *                              de la isla que emite `required` es uno. Con la
 *                              isla ANTES de `class`, el atributo quedaba
 *                              fuera del trozo leido y el campo se contaba a
 *                              mano teniendo ya la primitiva. Mover `class`
 *                              delante de la isla no cambia el marcado que
 *                              rinde -el orden de atributos no significa
 *                              nada en HTML- y es ademas el orden que ya usa
 *                              `clientes/lista.php` en el mismo modal.
 *                              El renderizador compartido conserva
 *                              `core-pines-modal__input` JUNTO a la
 *                              primitiva: es el patron exacto de sus campos
 *                              hermanos del mismo modal (`lista.php:889-910`).
 *     285  lote por vistas     tres lotes seguidos vaciaron el grueso del censo;
 *                              ver el historico de los commits, que llevan el
 *                              detalle de cada vista.
 *     283  lote de las dos hojas que bloqueaban
 *                              `views/topbar_icons.php` (1) y
 *                              `views/partials/crm_help/widget.php` (1),
 *                              retirados del inventario. Los dos estaban
 *                              medidos y APARTADOS por colgar de una hoja sin
 *                              capa, donde migrar habria sido adopcion falsa.
 *                              LA MEDIDA CORRIGIO EL DIAGNOSTICO en el primero:
 *                              lo que se creia que bloqueaba era
 *                              `.admin-control` de `admin.php`, y medido en
 *                              Chromium con la ascendencia real esa regla NO
 *                              decidia ni una propiedad -pierde el alto, el
 *                              borde, el radio y el fondo contra
 *                              `.core-pines-modal--settings .core-pines-modal__input:not(.ui-field)`,
 *                              que ya estaba acotada, y el relleno contra
 *                              `.nx-store-modal ... input.nx-store-search__input`
 *                              de `crm-compact-base.css`-. Asi que se retira la
 *                              CLASE del marcado, que estaba muerta, y la regla
 *                              de la tienda, que era la que mandaba de verdad y
 *                              se quedaba sin sujeto al migrar.
 *                                En el segundo la hoja SI mandaba entera:
 *                              `crm-help.css` no esta en ninguna capa y el
 *                              widget vive fuera de `#main-content`, asi que
 *                              decidia borde, radio, fondo, relleno, alto y
 *                              cuerpo. Se retira su piel y se queda UNA
 *                              propiedad declarada -`resize: none`-, porque la
 *                              primitiva emite `resize-y` y `.resize-y` va
 *                              despues de `.resize-none` en el CSS compilado:
 *                              desde el marcado no se puede ganar. De paso, su
 *                              borde al 18% de alfa pasa al token: era otro
 *                              contorno por debajo del 3:1 de WCAG 1.4.11.
 *                                `views/perfil.php:368` se DECLARA por
 *                              comportamiento: es un radio `peer sr-only` sin
 *                              caja. Sigue contando.
 *     119  lote del compositor de listas
 *                              `views/partials/core_list_complete.php` (5),
 *                              retirado del inventario. ES EL DE MAYOR
 *                              ALCANCE DE TODA LA SERIE aunque sean cinco
 *                              campos: el buscador, el `<select>` de orden, los
 *                              dos de tamano de pagina y la casilla de columna
 *                              los pone este partial en TODA lista del CRM
 *                              -tickets, notas, tareas, clientes, extracciones,
 *                              conocimiento, formularios, usuarios-.
 *                              NO TIENE INSTANTANEA DE FIRMA, y no es un
 *                              descuido: el partial no escribe marcado, lo
 *                              CONCATENA en cadenas PHP, asi que
 *                              `ui_field_signature_of_source()` no encuentra ni
 *                              una etiqueta y `--record` devuelve CERO
 *                              controles. Meter una instantanea vacia en aquel
 *                              manifiesto seria una prueba que pasa por el
 *                              motivo equivocado. La garantia se pone donde SI
 *                              se puede mirar el resultado:
 *                              `tests/core_list_complete_composition_test.php`
 *                              rinde el compositor entero y ahora exige ademas
 *                              que sus controles lleven la primitiva y que
 *                              ninguno vuelva a escribir su caja a mano.
 *                              COMPROBADO que esa exigencia discrimina:
 *                              devolviendole al `select` de orden su cadena de
 *                              utilidades, la prueba se pone roja.
 *                              La primitiva entra por CONCATENACION
 *                              -`' . ui_field_classes('select', 'md', 'auto') . '`-,
 *                              no por isla, porque el marcado vive dentro de
 *                              una cadena de comilla simple. El detector lo ve
 *                              igual: lee el atributo EN CRUDO.
 *     124  lote de campanas y tickets
 *                              `views/partials/campaigns_email_dashboard.php`
 *                              (17), `views/tickets.php` (10) y
 *                              `views/tickets_view.php` (3), los tres
 *                              retirados del inventario. Ninguno escribe hoja
 *                              de campo: el unico `<style>` de las tres es la
 *                              vista de ticket, y sus reglas son el titular del
 *                              hero; el de campanas ni siquiera es de la
 *                              pagina -viaja dentro de una cadena de
 *                              JavaScript que compone la PREVISUALIZACION del
 *                              correo-.
 *                              DOS MUESTRAS DE COLOR DEL MODAL DE ETIQUETAS SI
 *                              MIGRAN, y conviene decir por que no es el caso
 *                              de `theme_studio`: alli la muestra media 32x28
 *                              -por DEBAJO del suelo de 40 px- y migrar la
 *                              estiraba 12 px comiendose el color; aqui miden
 *                              `h-10` y `h-9`, es decir 40 y 38 px efectivos
 *                              -el suelo del token ya las levantaba-, asi que
 *                              el alto se mueve 0 y 2 px. Y el relleno BAJA de
 *                              `px-2` (8 px) al `p-1` (4 px) de la variante
 *                              `color`: la muestra ensena MAS color, no menos.
 *                              La linea sigue siendo de comportamiento, no de
 *                              tipo.
 *                              OTRA CLASE MUERTA: `ticket-bulk-checkbox` no
 *                              tiene regla en ninguna hoja ni uso en ningun
 *                              script -aparece una sola vez en todo el arbol-,
 *                              asi que se retira con el dialecto. Es el segundo
 *                              caso de este barrido, despues de
 *                              `submissions-row-checkbox`.
 *                              Y UNA UTILIDAD DE ACENTO QUE SE RETIRA EN VEZ DE
 *                              PELEAR: la casilla del proveedor de campanas
 *                              escribia `accent-tertiary`. La primitiva emite
 *                              su propio `accent-[var(--ds-semantic-action-
 *                              primary,...)]`, y dejar las dos habria hecho que
 *                              el color lo decidiera el orden de emision del
 *                              compilado en vez del token. Se va con el
 *                              dialecto; es el mismo criterio con el que
 *                              `core-pines.css` acoto su acento de casilla.
 *     154  lote de calendario y dos partials
 *                              `views/calendario_fullcalendar.php` (16 de 20),
 *                              `views/partials/_tenant_qr.php` (2) y
 *                              `views/partials/core_form_choice.php` (1). La
 *                              vista de calendario no escribe hoja; LOS CUATRO
 *                              QUE QUEDAN son `<select class="hidden">` que son
 *                              el ALMACEN de valores de los buscadores de
 *                              cliente, prospecto y staff y de la paleta de
 *                              color, declarados abajo: el mismo caso de
 *                              `clientes/lista.php:962`.
 *                              `_tenant_qr` ES EL PRIMER SITIO DE ESTA SERIE
 *                              QUE NO VIVE EN EL CRM: se incluye desde
 *                              `login.php`, `portal.php` y `views/apps.php`, y
 *                              en los dos primeros no hay `#main-content` ni
 *                              ninguna regla global, asi que su piel salia
 *                              ENTERA del marcado y ahora sale entera de la
 *                              primitiva -que trae su propio foco por
 *                              `.ui-field:focus`, escrito precisamente para
 *                              esas pantallas-. Se conserva `font-mono text-xs`
 *                              -la URL es un dato tecnico- y se pide ancho
 *                              `auto`, porque los dos viven en una fila flex
 *                              con `flex-1` y `w-full` pelearia con la base.
 *                              CoreChoice ES UNA FACHADA, y por eso migra como
 *                              migro CoreForm: su `<input>` recibe la primitiva
 *                              AL LADO de `core-form-choice__control`, que se
 *                              conserva porque es el nombre canonico que exige
 *                              `tools/refactor-audit/core-form-guard.php`.
 *                              MEDIDO EL RELEVO: la regla que le daba tamano y
 *                              acento -`.core-form-choice > input:is([type=
 *                              "checkbox"],[type="radio"]):not(.ui-field)` en
 *                              `core-pines.css`- YA estaba acotada, asi que se
 *                              apaga sola; coincide en el tamano -1.125rem son
 *                              los 18 px de `size-[18px]`- y cambia el acento,
 *                              que pasa de `--core-pines-choice-accent` a
 *                              `semantic.action.primary`. Lleva `m-0` al lado
 *                              porque esa regla tambien declaraba el margen y
 *                              la primitiva no emite ninguno: es el mismo
 *                              patron de las cuatro casillas de `admin.php`.
 *     172  lote de conocimiento
 *                              `views/knowledge.php` (19),
 *                              `views/partials/knowledge/_manage.php` (18 de
 *                              19) y `views/partials/knowledge/_books_table.php`
 *                              (4). Ninguna de las tres decide piel con una
 *                              hoja: la unica que escribe `<style>` es la tabla
 *                              de libros, y sus reglas son los botones de fila.
 *                              EL QUE QUEDA es el `<textarea class="hidden">`
 *                              que ESPEJA el editor EditorJS, declarado abajo:
 *                              mismo caso que `whiteboards.php:717`.
 *                              Y SE MIGRAN DOS CAMPOS QUE EL DETECTOR NO VE.
 *                              `fb45592` los dejo escritos como deuda INVISIBLE
 *                              al trinquete: el area y la casilla de
 *                              `renderStepRow`, dentro de una plantilla de
 *                              JavaScript cuya comilla suelta -`replace(/"/g`-
 *                              descuadra el emparejado del detector. No bajan
 *                              la cifra porque nunca la subieron, pero SI se
 *                              ven: esa plantilla clona en el navegador la
 *                              misma fila de paso que el servidor rinde en
 *                              `_manage.php:126-130`, asi que dejarla sin
 *                              migrar habria hecho que un paso anadido se viera
 *                              distinto de uno guardado. Es la razon por la que
 *                              se migran aunque el contador no lo pida.
 *     214  lote de formularios `views/formularios/builder.php` (18),
 *                              `views/formularios/submissions.php` (14) y
 *                              `views/formularios/manage.php` (8 de 9), los
 *                              tres retirados o rebajados del inventario. Las
 *                              dos hojas que estas vistas escriben NO deciden
 *                              piel de campo: la de `builder` es la rejilla del
 *                              lienzo y la barra lateral, y la de `manage` son
 *                              la insignia de estado y los botones de fila.
 *                              EL QUE QUEDA es el `select` que ES esa insignia,
 *                              declarado abajo: mismo criterio que en `tareas`
 *                              y `propuestas_presupuestos`.
 *                              DOS UTILIDADES INERTES SE RETIRAN EN VEZ DE
 *                              ACTIVARSE. Las tres cajas de codigo de embebido
 *                              de `manage` escriben `bg-slate-950` y
 *                              `text-slate-100`, y NINGUNA de las dos se
 *                              aplica: viven dentro de `#main-content`, donde
 *                              la regla global de campo de
 *                              `theme-runtime-v2.css` impone fondo y color con
 *                              `!important`. El panel ya se veia claro. Se van
 *                              con el dialecto, asi que el pixel no cambia y
 *                              deja de haber una piel oscura escrita que nadie
 *                              rinde. Se CONSERVAN `font-mono` y `text-xs`,
 *                              que si mandan: `.text-xs` se emite despues de
 *                              `.text-sm` en el compilado.
 *                              Y UNA CLASE MUERTA: `submissions-row-checkbox`
 *                              no tiene regla en ninguna hoja ni uso en ningun
 *                              script -aparece una sola vez en todo el arbol-,
 *                              asi que se retira con el dialecto. Es el criterio
 *                              de `.admin-control`.
 *     254  lote por vistas     `views/partials/mail_thread_slideover.php`, 10 de
 *                              10, retirado del inventario. Un solo dialecto
 *                              -`w-full bg-* px-3 py-2 rounded-md text-sm
 *                              border border-secondary/20 focus:border-tertiary
 *                              outline-hidden`- repartido por los cuatro
 *                              formularios del panel, y ninguna hoja propia:
 *                              el partial no escribe ni un `<style>`.
 *                              LO QUE SI HABIA, Y ESTA MEDIDO: el panel NO vive
 *                              en `#main-content`. `core-pines.js` lo cuelga
 *                              del `<body>` -`ensureSlideoverRoot()` hace
 *                              `document.body.appendChild(root)`-, asi que la
 *                              regla global de campo de `theme-runtime-v2.css`
 *                              no le llega. La que si le llega es la de captura
 *                              de superficie, cuya segunda rama nombra
 *                              `[data-core-pines-slideover-panel="1"]` y pinta
 *                              con `!important` el borde de TARJETA a todo
 *                              `.bg-white` que cuelgue de ahi. Siete de los
 *                              diez campos escribian `bg-white`, asi que su
 *                              contorno salia a #C7D1DE -1.54:1 sobre la
 *                              tarjeta, la mitad del 3:1 de WCAG 1.4.11-.
 *                              Medido en Chromium con la ascendencia real,
 *                              antes y despues:
 *                                antes  borde #C7D1DE, sin alto de campo
 *                                       (`min-height: 0`), radio 8 px
 *                                ahora  borde #6D7A91, 40 px de suelo,
 *                                       radio 6 px
 *                              Es el mismo defecto de `configuracion_pagos` y
 *                              se arregla por el mismo mecanismo: la primitiva
 *                              trae su propio fondo, `bg-white` se va con el
 *                              dialecto y la regla de captura deja de
 *                              seleccionar el campo. Las dos escenas nuevas de
 *                              `ui_field_view_stylesheet_geometry` lo miden.
 *                              CUATRO DE LOS DIEZ SON `data-core-select`, y
 *                              dos de ellos -`entity_type` y `ticket_priority`-
 *                              declaran `engine="native"`, asi que el `select`
 *                              nativo NO se recorta y la mejora se ve. Los
 *                              otros dos caen a `pines` solo si su lista pasa
 *                              de doce opciones; con menos tambien se ven.
 *     264  lote por vistas     `views/usuarios.php` (13) y `views/correo.php`
 *                              (6), retirados del inventario. Un solo dialecto
 *                              por vista y ninguna hoja propia.
 *                                Y UNA PRUEBA QUE SE PONIA ROJA SIN DEFECTO,
 *                              que es la cara opuesta de las cinco que pasaban
 *                              por el motivo equivocado:
 *                              `ui_field_handwritten_border_contrast_render_test.js`
 *                              calculaba su suelo de muestra sobre la deuda
 *                              TOTAL, y su fixture no puede rendir la deuda
 *                              entera -descarta isla PHP, CoreSelect, campo sin
 *                              `class` y campo oculto-. Con 398 de deuda el
 *                              censo solo daba 59 sitios medibles y el suelo
 *                              pedia 60. Ahora la fixture declara la deuda
 *                              MEDIBLE, el suelo se calcula sobre ella y se
 *                              exige cobertura total cuando no llega a 60.
 *
 *     102  lote de reparacion  El trinquete se puso rojo por tres cosas de
 *                              naturaleza distinta y conviene no mezclarlas:
 *                                -2  `views/dashboard.php`. Los dos `select`
 *                              del panel `Filtrar` del widget de leads eran
 *                              campos a mano de verdad: se migran a
 *                              `ui_field_classes('select', 'sm')`.
 *                                -4  `views/formularios/submissions.php`. NO
 *                              estaban a mano: el editor de estados pinta sus
 *                              filas desde JavaScript y recibe la cadena de la
 *                              primitiva como dato JSON -`field_text`,
 *                              `field_color`, `field_choice`, publicados en la
 *                              propia vista desde `ui_field_classes()`-. Es la
 *                              via sancionada, porque la alternativa -el
 *                              literal dentro del `<script>`- es justo lo que
 *                              esta guarda prohibe. El detector no podia leer
 *                              esa clase; ahora la PRUEBA con
 *                              `ui_guard_field_bridge_keys()`: la clave
 *                              interpolada tiene que salir de la primitiva en
 *                              el mismo fichero.
 *                                +2  `ModuleUiContract`. Son los dos ejemplos
 *                              de CoreSelect que el contrato publico entrega
 *                              por MCP: dato, no marcado. Se declaran abajo.
 *
 *      38  escalon `node`      Los 39 del constructor de disparadores. La
 *                              decision de producto que el plan dejo abierta
 *                              -subir el nodo a 40/14 o bajarlo a 32/12- la
 *                              resolvio el usuario con una tercera salida:
 *                              anadir a la escala un escalon que reproduce
 *                              38/12 EXACTO, de modo que el lienzo no se mueve
 *                              un pixel. Lo que cambia es de donde sale el
 *                              color: el borde y el fondo dejan de estar
 *                              escritos en la hoja de la vista y pasan al tema.
 *                                Y LA OBJECION DE VISIBILIDAD SE DISUELVE: las
 *                              39 etiquetas viven en plantillas de JavaScript,
 *                              y el detector ya sabe leer una piel que viaja
 *                              como dato JSON desde la propia vista -es el
 *                              puente del primer lote de esta serie-. No hay
 *                              literal dentro del `<script>` ni instantanea que
 *                              regrabar.
 *
 *      77  lote de hoja        `admin.php` deja de decidir la caja del campo.
 *                              `.admin-control` declaraba 2,9 rem de alto, radio
 *                              de 1 rem, borde por `color-mix`, degradado, sombra
 *                              y relleno propio, y esa hoja NO ESTA EN NINGUNA
 *                              CAPA: ganaba a `@layer utilities`, asi que migrar
 *                              un campo suyo habria sido adopcion falsa. Se acota
 *                              con `:not(.ui-field)`, migran sus SEIS sujetos -las
 *                              dos barras de Modulos- y con eso la clase se queda
 *                              sin un solo sujeto en el repositorio: sus reglas se
 *                              RETIRAN, incluida la flecha dibujada del select,
 *                              que la primitiva ya no necesita. `.admin-file`
 *                              queda acotada con su unico sujeto -el ZIP que
 *                              CoreFilePond sustituye- y `.admin-button` intacta:
 *                              viste 57 botones solo en Modulos y es otro lote.
 *
 *      83  lote por vistas     `views/modulos.php`, 19 de 26. Un dialecto propio
 *                              -`rounded-2xl border border-secondary/10 bg-white
 *                              px-3 py-3`- en siete campos del invitador Labs,
 *                              tres areas de solo lectura, tres selects del
 *                              editor de permisos y seis casillas que no
 *                              declaraban NINGUNA clase y se quedaban con la
 *                              regla global. MEDIDO: el radio pasa de 16 a 6 px,
 *                              el relleno de 12 a 8/12 y el borde de
 *                              `secondary/10` al token fuerte.
 *                                LOS SIETE QUE QUEDAN NO SON TRABAJO A MEDIAS:
 *                              seis llevan `.admin-control`/`.admin-file`, y esa
 *                              piel la decide el `<style>` de `admin.php` bajo
 *                              `body.admin-workspace` -2,9 rem de alto, radio de
 *                              1 rem, degradado y sombra-, una hoja SIN CAPA que
 *                              gana a `@layer utilities`: migrarlos sin acotarla
 *                              seria adopcion falsa. La salida es la misma que
 *                              con la hoja de facturacion -`:not(.ui-field)`-,
 *                              pero toca la piel del taller admin entero y va en
 *                              su lote. El septimo es el `input[type=file]` de
 *                              CoreFilePond, que el runtime sustituye por su
 *                              propia superficie.
 *
 * COMO SE ACTUALIZA: bajando numeros. Un lote que migre un fichero baja su
 * cifra -o retira la linea- en el mismo commit. Subir una cifra exige
 * explicar por que se ha escrito un campo a mano en vez de usar la primitiva.
 */
$inventario = [
    'admin.php' => 1,
    'router.php' => 1,
    // Marcado de EJEMPLO dentro de un contrato que se publica por MCP, no de
    // una pantalla. Los dos estan declarados abajo con su motivo.
    'src/Modulos/Developer/Contracts/ModuleUiContract.php' => 2,
    'views/calendario_fullcalendar.php' => 4,
    'views/corechat.php' => 1,
    'views/formularios/manage.php' => 1,
    'views/intranet.php' => 1,
    'views/mensajes.php' => 1,
    'views/modulos.php' => 1,
    'views/notas.php' => 4,
    'views/partials/clientes/lista.php' => 1,
    'views/partials/core_form_field.php' => 3,
    'views/partials/knowledge/_manage.php' => 1,
    'views/partials/theme_studio.php' => 6,
    'views/perfil.php' => 1,
    'views/propuestas_presupuestos.php' => 2,
    'views/prospectos.php' => 3,
    'views/tareas.php' => 1,
    'views/whiteboards.php' => 2,
];

/**
 * EXCEPCIONES DECLARADAS: el fichero que SI delega, pero cuya adopcion el
 * detector no puede leer.
 *
 * `views/partials/core_form_field.php` compone la cadena de la primitiva en
 * una variable PHP y la imprime escapada, asi que su atributo `class` es una
 * isla que no contiene ni `ui_field_classes(` ni `ui-field` literales. Es el
 * mismo punto ciego que la guarda del boton declara para CoreAction. Aqui no
 * se tapa con fe: mas abajo se exige que el fichero llame a la primitiva y que
 * sus tres controles salgan de la misma variable.
 */
/**
 * CAMPOS QUE NO DEBEN MIGRAR, CON SU MOTIVO.
 *
 * Un techo del inventario que no baja a cero puede significar dos cosas muy
 * distintas: que falta trabajo, o que ese campo NO es un campo de formulario y
 * forzarlo seria empeorarlo. Sin esta lista no se distinguen, y ya paso dos
 * veces en esta serie clasificar por el nombre en vez de por el comportamiento.
 *
 * Se imprime, no se esconde. Y el techo del inventario sigue mandando: si
 * manana aparece un campo a mano MAS en uno de estos ficheros, la guarda falla
 * igual.
 */
/*
 * ANCLADAS AL MARCADO, NO A LA LINEA. Hasta este lote cada declaracion se
 * escribia como `fichero:linea`. Una linea no es una identidad: basta con que
 * alguien inserte codigo POR ENCIMA -y eso pasa en cada lote de otra serie-
 * para que la declaracion apunte a un sitio que ya no es el suyo. Medido: en
 * una sola semana caducaron NUEVE declaraciones sin que se migrara ni un campo;
 * las nueve por desplazamiento del trabajo de avatares y de MCP. Y una guarda
 * que falla por algo que no es su tema deja de leerse.
 *
 * Ahora la clave es el FICHERO y dentro el ANCLA: un trozo literal de los
 * atributos del propio campo -su `id`, su `name`, su marcador-, que es lo que
 * de verdad lo identifica. El ancla se resuelve contra los infractores que el
 * detector acaba de ver, asi que se mueve con el campo. Si NO aparece, la
 * declaracion esta caducada de verdad: el campo se migro o se borro. Si
 * aparece MAS veces de las declaradas, el censo cambio y hay que mirarlo.
 *
 * El numero de linea se sigue IMPRIMIENDO -resuelto, no escrito-, porque lo
 * que se lee en el informe tiene que llevar a la linea real.
 */
$noMigrables = [
    'views/partials/clientes/lista.php' => [
        'id="client-representative-ids"' => 'El `<select multiple class="hidden" aria-hidden="true" tabindex="-1">` de representantes NO es un control: es el ALMACEN de valores del selector de representantes, que se rellena por JavaScript y viaja al servidor. Nunca se ve, no recibe foco y no tiene borde que unificar. Darle piel de campo seria pintar algo que esta oculto.',
    ],
    'admin.php' => [
        'id="spotlight-input"' => 'El buscador global (`#spotlight-input`) NO es una caja de campo: es un control TRANSPARENTE Y SIN CONTORNO dentro de la fila de cabecera del panel del spotlight, entre la lupa y el boton de cerrar. MEDIDO en Chromium con la ascendencia real y FUERA de `#main-content`, que es donde vive: 20 px de alto, 0 px de relleno, 0 px de borde y fondo transparente. La caja que el usuario ve es el PANEL, que ya trae su borde y su sombra. Migrarlo le pondria contorno, fondo, radio de 6 px y un suelo de 40 px dentro de una fila que mide 49: partiria la cabecera en dos cajas. Es el mismo criterio que aparta al deslizador de `mensajes.php` y a las muestras de color de `theme_studio.php` -no se clasifica por la etiqueta, se clasifica por si hay una caja que unificar-.',
    ],
    'views/notas.php' => [
        'id="note-assignee-ids"' => 'El `<select id="note-assignee-ids" multiple class="hidden">` NO es un control: es el ALMACEN de valores del buscador de asignados, que se rellena por JavaScript desde el `<input>` de busqueda de al lado y viaja al servidor con el formulario. Nunca se ve, no recibe foco y no tiene borde que unificar. Es el mismo caso ya declarado en `clientes/lista.php:962`.',
        'id="note-client-id"' => 'Igual que el anterior con `note-client-id`: almacen oculto del buscador de clientes, poblado por JavaScript. Darle piel de campo seria pintar algo que esta oculto.',
        'id="note-prospect-id"' => 'Igual con `note-prospect-id`: almacen oculto del buscador de prospectos.',
        'id="note-task-id"' => 'Igual con `note-task-id`: almacen oculto del buscador de tareas relacionadas.',
    ],
    'views/prospectos.php' => [
        'id="prospect-representative-ids"' => 'El `<select id="prospect-representative-ids" name="related_client_ids[]" multiple class="hidden" aria-hidden="true" tabindex="-1">` NO es un control: es el ALMACEN de valores del selector de representantes, que rellena Tagify desde el `<input>` de busqueda de al lado -ese SI migra- y viaja al servidor con el formulario. Nunca se ve, no recibe foco y no tiene borde que unificar. Es el mismo caso ya declarado en `clientes/lista.php:962` y en los cuatro de `notas.php`.',
        'id="prospect-related-prospect-ids"' => 'Igual con `prospect-related-prospect-ids`: almacen oculto del buscador de leads vinculados, poblado por Tagify. Darle piel de campo seria pintar algo que esta oculto.',
        'id="prospect-label-ids"' => 'Igual con `prospect-label-ids`: almacen oculto del buscador de etiquetas. Su `<input>` de busqueda si migra.',
    ],
    'views/partials/theme_studio.php' => [
        'data-theme-color-picker' => ['veces' => 6, 'motivo' => 'Las SEIS muestras de color del estudio de temas -paleta base, superficie, contenido, estados, graficos y modo oscuro- NO son cajas de campo: LA CAJA ES EL DATO. Declaran `h-7 w-8` -32x28- y todo ese rectangulo es color, de borde a borde. MEDIDO en Chromium, el mismo control con y sin la primitiva: la caja pasa de 32x28 a 32x40 y el color VISIBLE de 32x28 a 26x34, porque `p-0.5` y el borde le comen el dato por los cuatro lados. Se declaran juntas y con su numero: las seis son el MISMO control repetido por seccion, y separarlas en seis motivos identicos solo multiplicaba el mantenimiento. Si manana aparece una septima, la cuenta no cuadra y la guarda lo dice.'],
    ],
    'views/tareas.php' => [
        'action=update_status' => 'El `select` de estado de la fila NO es un campo de formulario: es la INSIGNIA de estado de su columna, y su piel sale de `$statusChip`, que es `ui_badge_classes()` -otra primitiva-. Lo que el usuario ve es una pastilla de color que se puede desplegar, no una caja de texto. Es el mismo caso ya declarado en `propuestas_presupuestos.php:1197`.',
    ],
    'views/formularios/manage.php' => [
        'class="formularios-status-badge' => 'El `select` de estado de la lista de formularios NO es un campo de formulario: es la INSIGNIA de estado de su columna. Su caja la declara `.formularios-status-badge`, una regla del `<style>` de la propia vista: capsula de `border-radius: 999px`, `min-width: 152px` y versalitas de 10 px. Lo que el usuario ve es una pastilla de color desplegable, no una caja de texto: migrarla le pondria el radio de 6 px, el suelo de 40 px y el borde neutro del campo y romperia la lectura de la columna. Es el mismo caso ya declarado en `views/tareas.php:2239` y en `views/propuestas_presupuestos.php:1197`. EL COLOR YA NO ES SUYO: el barrido de insignias le quito a esa hoja las tres reglas `.status-*` con `rgba()` a mano, y ahora la piel sale de `formularios_form_status_options()` -la misma que viste la insignia de solo lectura de al lado-, vigilada por `tests/formularios_status_badge_primitive_contract_test.php`. Lo que queda en la hoja es geometria.',
    ],
    'views/propuestas_presupuestos.php' => [
        'data-status-select="1"' => 'El `select` de estado de la lista NO es un campo de formulario: es la INSIGNIA de estado, y su piel sale de `ui_badge_classes()` -que ya es una primitiva-. Se puede desplegar, pero lo que se ve es una pastilla de color, no una caja de texto. Migrarlo le pondria borde y alto de campo y romperia la lectura de la columna.',
        'id="pp-budget-thread-message"' => 'La caja de nota interna del panel de presupuesto declara `resize-none` a proposito: vive en una rejilla `[40px_1fr_auto] items-end` de alto fijo. La primitiva emite `resize-y`, y `.resize-y` se emite DESPUES de `.resize-none` en el CSS compilado -medido-, asi que migrarla reactivaria el tirador en silencio. Es una decision de producto, no un dialecto.',
    ],
    'views/whiteboards.php' => [
        'id="wb-meta-participants"' => 'El `<select id="wb-meta-participants" name="participant_ids[]" multiple class="hidden">` NO es un control: es el ALMACEN de valores del buscador de participantes del modal de metadatos, que rellena JavaScript desde el `<input>` de busqueda de al lado -ese SI migra en este lote- y viaja al servidor con el formulario. Nunca se ve, no recibe foco y no tiene borde que unificar. Es el mismo caso ya declarado en `clientes/lista.php:962`, en los cuatro de `notas.php` y en los tres de `prospectos.php`.',
        'id="wb-meta-description"' => 'El `<textarea id="wb-meta-description" name="description" class="hidden">` NO es un control: es el ESPEJO del editor enriquecido `#wb-meta-description-editor` que hay justo encima. JavaScript vuelca ahi el contenido para que viaje con el formulario; el usuario escribe en el editor, nunca en la caja. Es el mismo criterio de almacen oculto, con `textarea` en vez de `select`.',
    ],
    'views/partials/knowledge/_manage.php' => [
        'id="knowledge-content-html"' => 'El `<textarea id="knowledge-content-html" name="content_html" rows="10" class="hidden">` NO es un control: es el ESPEJO del editor enriquecido `#knowledge-content-editor` que hay justo encima. EditorJS escribe ahi el HTML resultante para que viaje con el formulario; el usuario escribe en el editor, nunca en la caja, que `hidden` saca del flujo. Es el mismo criterio de almacen oculto ya declarado en `views/whiteboards.php:717`, con la misma variante de etiqueta.',
    ],
    'views/calendario_fullcalendar.php' => [
        'name="client_id"' => 'El `<select name="client_id" class="hidden">` NO es un control: es el ALMACEN de valores del buscador de clientes `#fc-client-search` que hay justo encima -ese SI migra-, y lo rellena JavaScript. Nunca se ve, no recibe foco y no tiene borde que unificar. Es el mismo caso ya declarado en `clientes/lista.php:962`.',
        'name="prospect_id"' => 'Igual con `prospect_id`: almacen oculto del buscador de prospectos `#fc-prospect-search`.',
        'name="staff_user_ids[]"' => 'Igual con `staff_user_ids[]`: almacen oculto -y multiple- del buscador de participantes internos `#fc-staff-search`.',
        'name="color"' => 'Igual con `color`: almacen oculto de la PALETA `#fc-color-picker`, que es lo que el usuario ve y pulsa -seis botones de color con `ui_selectable_classes()`, otra primitiva-. El `<select>` solo guarda cual esta elegido para que viaje con el formulario.',
    ],
    'views/perfil.php' => [
        'name="avatar_pick"' => 'El `<input type="radio" name="avatar_pick" class="peer sr-only">` del selector de avatar NO es una caja de campo: no tiene ninguna. `sr-only` lo recorta a 1x1 px y lo saca del flujo; lo que el usuario ve y pulsa es el `<span>` hermano con la miniatura, que se colorea con `peer-checked:border-tertiary` y `peer-checked:ring-1`. El radio es solo el ESTADO. Migrarlo seria adopcion invisible de la peor clase: `ui_field_classes(\\\'choice\\\')` emite `size-[18px]` y un `accent-color` que nadie llega a ver, porque `sr-only` los recorta igualmente -es el mismo mecanismo por el que la guarda ya cuenta diez adopciones invisibles del motor de busqueda-, y encima el `accent-color` sustituiria a la unica pista real de seleccion, que es el anillo del hermano. La linea es de comportamiento y no de tipo: un radio CON caja migra; uno recortado a 1x1 no tiene caja que unificar.',
    ],
    'views/corechat.php' => [
        'class="corechat-search-box__input"' => 'El buscador de CoreChat (`.corechat-search-box__input`) NO es una caja de campo: declara `border: none` y `background: transparent` DENTRO de `.corechat-search-box`, que es una CASCARA con 1 px de borde, radio de 999 px, fondo propio y 2,6 rem de alto, y con la lupa a la izquierda y dos botones a la derecha. MEDIDO en Chromium con la ascendencia real y DENTRO de `#main-content`: 0 px de borde y 0 px de relleno por los cuatro lados; la caja que el usuario ve es la cascara, no el campo. Migrarlo le pondria contorno de 1 px, radio de 6 px, fondo y relleno de 8/12 px METIDOS DENTRO de la pastilla redonda: dos cajas concentricas donde hoy hay una. Es exactamente el mismo criterio ya declarado para el buscador global de `admin.php:1830`, y la escena `corechat/search-box` de `tests/fixtures/ui_field_view_stylesheet_geometry.php` lo vigila como INTACTA para que la afirmacion sea una medida y no una opinion. Su regla es la unica de `corechat.css` que este lote NO retira.',
    ],
    'views/intranet.php' => [
        'type="checkbox" disabled' => 'La casilla de la lista de tareas del articulo NO es un control: es una MARCA DE CONTENIDO RENDIDO. La plantilla la escribe dentro de `.ce-checklist-readonly`, que es como el visor pinta un bloque de checklist de EditorJS, y la escribe SIEMPRE `disabled`: el usuario no la pulsa nunca, solo lee si la tarea del articulo estaba marcada. Migrarla no seria neutro y el mecanismo esta escrito en la propia primitiva: `ui_field_classes()` emite `disabled:opacity-60` en su base, asi que TODAS las marcas de TODAS las checklists publicadas pasarian al 60 %% de opacidad -incluida la palomita de las marcadas, que es justo el dato que la lista comunica-. La linea es la misma que ya aparta a la insignia de estado de `tareas.php:2239`: se clasifica por si hay una caja de formulario que unificar, no por la etiqueta. La casilla de `publish_now` del pie del modal, que SI es un control, migra en este mismo lote.',
    ],
    'src/Modulos/Developer/Contracts/ModuleUiContract.php' => [
        'id="status" name="status" data-core-select' => 'El `<select id="status" name="status" data-core-select>` de `ModuleUiContract` NO es marcado de ninguna pantalla: es el EJEMPLO que el contrato publico `module.ui` entrega por MCP a un desarrollador externo para que declare CoreSelect sobre un `select` nativo. Vive dentro de un literal PHP que termina en JSON, no en HTML: no hay caja que unificar porque no se pinta ninguna. Y omite `class` a proposito -ensena la MEJORA sobre el control nativo, no la piel-; la piel la publica el mismo contrato en su lista de helpers PHP, donde `ui_field_classes` ya figura junto a las otras tres primitivas. Meter la cadena en el ejemplo mezclaria las dos cosas en la unica linea que un modulo externo copia literal.',
        'name="category" data-core-select' => 'El `<select name="category" data-core-select data-core-select-engine="pines">` es el SEGUNDO ejemplo del mismo contrato -el que ensena a elegir motor-, y vale el mismo motivo: es dato publicado por MCP, no marcado renderizado.',
    ],
];

$excepcionesDeclaradas = [
    'views/partials/core_form_field.php' => 'CoreForm delega la piel: compone `ui_field_classes()` en $controlClass y lo imprime escapado, asi que su `class` es una isla PHP que el detector no puede leer. La delegacion se comprueba abajo, no se supone.',
];

/* -------------------------------------------------------------------------
 * Detector.
 * ---------------------------------------------------------------------- */

/*
 * El criterio -ambito, lectura del marcado y deteccion- vive en
 * `tests/lib/ui_handwritten_criteria.php`, compartido con las otras tres
 * guardas de la serie y con `scripts/audit_module_ui_primitives.php`. Aqui
 * quedan el AMBITO, el INVENTARIO y las AFIRMACIONES, que son lo propio de
 * esta guarda.
 */
$collect = static fn (string $absoluteRoot): array => ui_guard_collect($absoluteRoot, $scanExtensions);

/**
 * Recorre un conjunto de ficheros y devuelve [vistos, infractores por fichero].
 * Cada infractor se registra como `ruta:linea`, que es lo que se imprime.
 */
$escanear = static fn (array $files, string $baseDir): array => ui_guard_scan_fields_detailed($files, $baseDir);

$files = [];
foreach ($scanRoots as $root) {
    $files = array_merge($files, $collect($baseDir . '/' . $root));
}
foreach ($scanFiles as $file) {
    if (is_file($baseDir . '/' . $file)) {
        $files[] = str_replace('\\', '/', $baseDir . '/' . $file);
    }
}

$assert($files !== [], 'El escaneo encuentra ficheros en el ambito vigilado (' . count($files) . ').');

[$vistos, $infractores, $detalles] = $escanear($files, $baseDir);

/*
 * EL DETECTOR SIGUE VIENDO EL CENSO. Una guarda que solo prohibe se puede
 * satisfacer cegando el detector: si manana un cambio de expresion regular
 * dejara de ver la mitad de los campos, todo saldria verde. Contra HEAD veia
 * 1.111; se exige que siga viendo del orden de esa cifra.
 */
$assert(
    $vistos >= 1050,
    "El detector ve el censo completo de campos del core: {$vistos} (contra HEAD veia 1.111; minimo exigido 1.050)."
);

/* -------------------------------------------------------------------------
 * El trinquete.
 * ---------------------------------------------------------------------- */

$crecidos = [];
$nuevos = [];
foreach ($infractores as $relative => $sitios) {
    if (isset($excepcionesDeclaradas[$relative])) {
        continue;
    }
    $techo = $inventario[$relative] ?? null;
    if ($techo === null) {
        $nuevos[] = $relative . ' (' . count($sitios) . '): ' . implode(', ', array_slice($sitios, 0, 6))
            . (count($sitios) > 6 ? ' ...' : '');
        continue;
    }
    if (count($sitios) > $techo) {
        $crecidos[] = $relative . ': ' . count($sitios) . ' campos a mano, el inventario registraba ' . $techo
            . '. Nuevos posibles: ' . implode(', ', array_slice($sitios, $techo, 6));
    }
}

$assert(
    $nuevos === [],
    'Ningun fichero NUEVO escribe campos a mano.'
        . ($nuevos === [] ? '' : ' Encontrados ' . count($nuevos) . ': ' . implode(' | ', array_slice($nuevos, 0, 10))),
);

$assert(
    $crecidos === [],
    'Ningun fichero del inventario ESCRIBE MAS campos a mano de los que ya tenia.'
        . ($crecidos === [] ? '' : ' Encontrados ' . count($crecidos) . ': ' . implode(' | ', array_slice($crecidos, 0, 10))),
);

/*
 * El trinquete tambien mira hacia el otro lado: una linea del inventario cuyo
 * fichero ya no tiene campos a mano es deuda saldada que hay que retirar, o un
 * fichero que se ha borrado. Se avisa sin fallar: no es un defecto, es
 * mantenimiento.
 */
$saldados = [];
foreach ($inventario as $relative => $techo) {
    $reales = count($infractores[$relative] ?? []);
    if ($reales < $techo) {
        $saldados[] = $relative . ': ' . $reales . ' de ' . $techo;
    }
}
if ($saldados !== []) {
    echo '[NOTA] ' . count($saldados) . ' ficheros tienen MENOS campos a mano de los registrados; baja sus cifras en el inventario: '
        . implode(' | ', array_slice($saldados, 0, 8)) . PHP_EOL;
}

/*
 * Los declarados NO MIGRABLES se imprimen con su motivo. Y se comprueba que
 * siguen ahi: un motivo que apunta a un sitio que ya no existe es un motivo
 * caducado, y un motivo caducado es como no tener ninguno.
 */
$declaradosSinSitio = [];
$declaradosCambiados = [];
$declarados = [];
foreach ($noMigrables as $relativo => $anclasDelFichero) {
    foreach ($anclasDelFichero as $ancla => $declaracion) {
        $motivo = is_array($declaracion) ? $declaracion['motivo'] : $declaracion;
        $veces = is_array($declaracion) ? $declaracion['veces'] : 1;

        $encontrados = [];
        foreach ($detalles[$relativo] ?? [] as $detalle) {
            if (str_contains($detalle['atributos'], $ancla)) {
                $encontrados[] = $detalle;
            }
        }

        if ($encontrados === []) {
            $declaradosSinSitio[] = $relativo . ' :: ' . $ancla;
            continue;
        }
        if (count($encontrados) !== $veces) {
            $declaradosCambiados[] = $relativo . ' :: ' . $ancla . ' -> ' . count($encontrados)
                . ' campos, la declaracion cubre ' . $veces;
            continue;
        }

        $lineas = array_map(static fn (array $detalle): int => $detalle['linea'], $encontrados);
        $declarados[] = [$relativo . ':' . implode('/', $lineas), $ancla, $motivo];
    }
}

$declaracionesTotales = 0;
foreach ($noMigrables as $anclasDelFichero) {
    foreach ($anclasDelFichero as $declaracion) {
        $declaracionesTotales += is_array($declaracion) ? $declaracion['veces'] : 1;
    }
}

$assert(
    $declaradosSinSitio === [],
    'Cada campo declarado NO MIGRABLE sigue existiendo donde dice su ancla.'
        . ($declaradosSinSitio === [] ? ' (' . $declaracionesTotales . ')' : ' Sin sitio: ' . implode(', ', $declaradosSinSitio)
            . ' -- si el campo se migro o se borro, retira su linea; si cambio de marcado, corrige el ancla.'),
);

$assert(
    $declaradosCambiados === [],
    'Cada ancla cubre EXACTAMENTE los campos que declara.'
        . ($declaradosCambiados === [] ? '' : ' Descuadres: ' . implode(' | ', $declaradosCambiados)
            . ' -- un ancla que empieza a coger mas campos ya no declara lo que decia.'),
);

foreach ($declarados as [$donde, $ancla, $motivo]) {
    echo '[DECLARADO] ' . $donde . ' (' . $ancla . ') no migra: ' . $motivo . PHP_EOL;
}

$pendientes = array_sum(array_map('count', $infractores));
echo '[NOTA] Deuda pendiente en el core: ' . $pendientes . ' campos escritos a mano en '
    . count($infractores) . ' ficheros, de ' . $vistos . ' vistos.' . PHP_EOL;

/* -------------------------------------------------------------------------
 * La primitiva SE USA de verdad.
 *
 * Una guarda que solo prohibe puede quedar satisfecha borrando los campos.
 * ---------------------------------------------------------------------- */

$adopciones = 0;
$adoptantes = [];
foreach ($files as $absolute) {
    $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($baseDir))), '/');
    $hits = preg_match_all('/\bui_field_classes\s*\(/', (string) file_get_contents($absolute));
    if ($hits > 0) {
        $adopciones += $hits;
        $adoptantes[] = $relative . ' (' . $hits . ')';
    }
}

/*
 * EL SUELO SUBE CON CADA LOTE. Es la otra mitad del trinquete: el techo de
 * campos a mano baja y el suelo de adopciones sube, asi que un lote no puede
 * bajar la deuda BORRANDO campos -eso bajaria el techo sin mover el suelo-.
 *
 *    19   piloto (modal de nueva tarea) + CoreForm
 *    82   + `views/configuracion_api.php` (63)
 *   140   + `views/propuestas_presupuestos.php` (58)
 *   189   + `views/partials/clientes/lista.php` (49)
 *   238   + `views/configuracion_general.php` (49)
 *   284   + `views/booking_panel.php` (46)
 */
$assert(
    $adopciones >= 284,
    'La primitiva tiene adopcion real: ' . $adopciones . ' llamadas en ' . count($adoptantes)
        . ' ficheros (' . implode(', ', $adoptantes) . '). Minimo exigido: 284.'
);

/* -------------------------------------------------------------------------
 * La excepcion declarada delega de verdad.
 * ---------------------------------------------------------------------- */

foreach ($excepcionesDeclaradas as $relative => $motivo) {
    $absolute = $baseDir . '/' . $relative;
    $contents = is_file($absolute) ? (string) file_get_contents($absolute) : '';
    $assert(
        $contents !== '' && preg_match('/\bui_field_classes\s*\(/', $contents) === 1,
        'La excepcion declarada DELEGA en la primitiva: ' . $relative . ' -- ' . substr($motivo, 0, 80) . '...'
    );
    $assert(
        substr_count($contents, '$controlClass') >= 4,
        'La excepcion declarada usa la MISMA cadena en sus tres controles: ' . $relative . ' (input, textarea y select desde $controlClass).'
    );
}

/* -------------------------------------------------------------------------
 * FORMA B - el token del campo, escrito a mano en una vista.
 *
 * Una vista que escriba `--ds-component-input-*` en un atributo `class` se
 * saltaria la primitiva por el otro lado: mismo color, misma deriva, solo que
 * con el nombre nuevo. El unico sitio donde ese token se decide es
 * `helpers.php`, y el unico sitio donde se lee, las hojas de estilo.
 * ---------------------------------------------------------------------- */

$tokenOffenders = [];
foreach ($files as $absolute) {
    $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($baseDir))), '/');
    $contents = (string) file_get_contents($absolute);
    if (preg_match_all(ui_guard_class_pattern(), $contents, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
        continue;
    }
    foreach ($matches as $set) {
        $value = ($set[1][0] ?? '') !== '' ? $set[1][0] : ($set[2][0] ?? '');
        if (!str_contains($value, '--ds-component-input-')) {
            continue;
        }
        // La cadena que emite la primitiva SI lo lleva, y llega por una isla.
        if (preg_match('#\bui_field_classes\s*\(#', $value) === 1) {
            continue;
        }
        $line = substr_count(substr($contents, 0, $set[0][1]), "\n") + 1;
        $tokenOffenders[] = $relative . ':' . $line;
    }
}

$assert(
    $tokenOffenders === [],
    'Ninguna vista escribe `--ds-component-input-*` en un atributo class: ese token solo se decide en helpers.php.'
        . ($tokenOffenders === [] ? '' : ' Encontrados: ' . implode(' | ', array_slice($tokenOffenders, 0, 10))),
);

/* -------------------------------------------------------------------------
 * FORMA C - contexto de plantilla.
 *
 * Una llamada a la primitiva que se cuela sin etiqueta PHP dentro de un bloque
 * `<script>` viaja literal al navegador y lanza
 * `ReferenceError: ui_field_classes is not defined`. Eso no estropea un campo:
 * revienta el arranque de la vista entera. Es el mismo defecto que ya mordio
 * con la insignia y con FontAwesome.
 * ---------------------------------------------------------------------- */

$scriptOffenders = [];
foreach ($files as $absolute) {
    $relative = ui_guard_relative($absolute, $baseDir);
    $contents = (string) file_get_contents($absolute);
    foreach (ui_guard_literal_primitive_in_script($contents, ['ui_field_classes']) as $hit) {
        $scriptOffenders[] = $relative . ':' . $hit['line'];
    }
}

$assert(
    $scriptOffenders === [],
    'Ninguna llamada a `ui_field_classes()` viaja literal dentro de un `<script>`.'
        . ($scriptOffenders === [] ? '' : ' Encontrados: ' . implode(' | ', array_slice($scriptOffenders, 0, 10))),
);

/* -------------------------------------------------------------------------
 * MODO INFORMATIVO SOBRE `modules/`.
 *
 * El plan lo pide expresamente: si la guarda solo mirara `views/`, el core
 * quedaria limpio y el producto que se vende no. No falla -las verticales
 * externas tienen su propio ciclo-, pero el numero se imprime en cada
 * ejecucion para que no se pueda ignorar.
 * ---------------------------------------------------------------------- */

$moduleFiles = $collect($baseDir . '/modules');
if ($moduleFiles !== []) {
    [$modulosVistos, $modulosInfractores] = $escanear($moduleFiles, $baseDir);
    $modulosPendientes = array_sum(array_map('count', $modulosInfractores));
    arsort($modulosInfractores);
    $cabezas = [];
    foreach (array_slice($modulosInfractores, 0, 5, true) as $relative => $sitios) {
        $cabezas[] = $relative . ' (' . count($sitios) . ')';
    }
    echo '[INFO] modules/: ' . $modulosPendientes . ' campos escritos a mano en '
        . count($modulosInfractores) . ' ficheros, de ' . $modulosVistos . ' vistos. '
        . 'Cabezas: ' . implode(', ', $cabezas) . '. No falla la guarda: fuera del alcance de este lote.' . PHP_EOL;
}

echo $failures === 0
    ? 'OK: el campo escrito a mano no crece. ' . $pendientes . ' pendientes en el core, ' . $adopciones . ' adopciones de la primitiva.' . PHP_EOL
    : 'Failures: ' . $failures . PHP_EOL;
exit($failures === 0 ? 0 : 1);
