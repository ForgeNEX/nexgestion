# Contrato CoreForm y CoreAction

## Propósito

CoreForm y CoreAction son la frontera de presentación para campos y acciones del staff. Evitan que cada vista reconstruya labels, inputs y botones mediante utilidades locales.

No sustituyen la semántica HTML, Theme V2, CoreSelect ni CorePines:

- Theme V2 aporta tokens de color, altura, radio, sombra, foco y tipografía.
- CoreForm fija estructura, espaciado, estados y atributos de un campo.
- CoreAction fija jerarquía, tamaño, icono y estados de una acción.
- CoreSelect y otros wrappers conservan valor, eventos y lifecycle.
- CorePines Modal compone formularios en overlays y consume la misma gramática mediante aliases compatibles.

## Gramática visual

La referencia local TailAdmin demuestra una secuencia estable: label de 14 px y peso medio, control de ancho completo, altura uniforme, padding constante, borde/radio/sombra coherentes, foco visible y acciones con icono/label alineados. NEXGestion adopta esa disciplina sin fijar los colores ni imponer la fuente de TailAdmin: los valores físicos variables proceden de Theme V2.

Un campo canónico contiene, en este orden:

1. label asociado por `for` cuando el control es labelable; los controles `custom` conservan su propia semántica interna;
2. control o contenido custom autorizado;
3. ayuda y/o error enlazados por ARIA cuando el consumidor los declara.

Una acción canónica contiene icono CoreIcons opcional y label visible. Las variantes permitidas son `primary`, `secondary`, `danger` y `ghost`; los tamaños permitidos son `default`, `compact` e `icon`.

La PIEL de una acción no se decide en CoreAction ni en `assets/css/core-pines.css`: la resuelve la primitiva `ui_button_classes()` de `helpers.php`. CoreAction traduce su vocabulario declarativo al de la primitiva y emite la cadena que ésta devuelve.

## Puntos de entrada

- Campo: `views/partials/core_form_field.php` con `$coreFormField`.
- Acción: `views/partials/core_action.php` con `$coreAction`.
- Piel del campo: `ui_field_classes()`, `ui_field_label_classes()` y `ui_field_help_classes()` en `helpers.php`; lo que una cadena de utilidades no puede decidir, en `@layer components` de `assets/css/src/app.css`.
- Presentación y aliases CorePines: `assets/css/core-pines.css`.

**Documento espejo para agentes sin acceso al core.** `modules/` lo trabajan agentes externos que no pueden leer `PROMPTS/` ni el core, y tienen miles de campos escritos a mano que adaptar —la guarda los recuenta en cada pasada, en modo informativo—. Su versión operativa de este contrato —los cuatro ejes, la adopción falsa, el orden de emisión, las utilidades inertes, los seis casos en los que no se migra, qué hacer con una hoja propia y cómo verificarlo— vive en `modules/STACK_CORE_UI.md`, secciones «El campo, eje por eje» y «Migrar un campo escrito a mano», y se alcanza desde `modules/INICIAR_IA.txt`. **Este documento es el canónico**: si los dos discrepan, se corrige el de `modules/`. Aquél no repite rutas del core ni nombres de prueba, porque su lector no puede abrirlos.

## `$coreFormField`

Claves principales:

- `id`, `name`, `label`, `type`, `value`.
- `required`, `disabled`, `readonly`, `hidden`.
- `autocomplete`, `placeholder`.
- `help`, `error`.
- `span`: `default` o `full` dentro de `.core-form-grid`.
- `attributes`: atributos adicionales del control, incluidos `data-core-*` y `aria-*`.
- `options`: opciones para `type=select`, cada una con `value`, `label` y `disabled` opcional.
- `rows`: filas del `type=textarea`. Por defecto **tres**, que es el mínimo del área de descripción; a partir de ahí crece con el contenido.
- `control_html`: sólo para `type=custom`; debe ser HTML seguro generado por servidor. El wrapper, label y estados siguen perteneciendo a CoreForm.

Tipos integrados: `text`, `email`, `password`, `tel`, `url`, `number`, `date`, `datetime-local`, `search`, `textarea`, `select` y `custom`. Checkbox y radio usan CoreChoice; la carga de archivos conserva CoreFilePond o su wrapper especializado. CoreTagify y CoreRichEditor ya tienen adaptadores de presentación: su runtime conserva valores, eventos y lifecycle, mientras que su raíz generada recibe `data-core-tagify="1"` o `data-core-rich-editor="1"` y consume la geometría, borde y foco del contrato. Un editor puede agruparse con `.core-form-editor-field` o el alias `.core-pines-modal__editor-field`; las categorías o dominios no inyectan fondos/bordes inline sobre él.

El partial escapa labels, valores, opciones y atributos. No acepta clases físicas para el control. Toda excepción visual requiere ampliar este contrato y sus pruebas antes de usarse.

### Quién resuelve la piel del campo

`views/partials/core_form_field.php` emite `ui_field_classes($variante)` de `helpers.php`. CoreForm conserva lo que una cadena de clases no puede aportar —lista blanca de `type`, etiqueta asociada por `for`/`id`, `id` derivado del `name`, estado de error con `aria-invalid` y `aria-describedby`, ayuda enlazada, escapado de valores, opciones y atributos, y bloqueo de `class`/`style`/`id`/`name`/`type`/`value` en `attributes`— y delega en la primitiva todo lo visual.

La clase `core-form-control` sigue en el marcado como GANCHO estable para pruebas y selectores, no como piel: sus reglas de `assets/css/core-pines.css` quedan acotadas con `:not(.ui-field)` y se apagan solas en cuanto un campo pasa por la primitiva. No se borraron porque el mismo bloque sostiene `core-pines-modal__input`, que `modules/` usa 52 veces y está fuera de alcance; borrarlo dejaría esos campos sin piel en silencio.

### Escala del campo

Seis variantes y dos tamaños. Salen del censo del core —1.111 campos escritos a mano en 60 ficheros, 219 cadenas de clase distintas—, no de una simetría inventada: lo que cambia de verdad es la caja, y la caja la decide el tipo de control.

| `type` de CoreForm | Variante de la primitiva | Caja |
| --- | --- | --- |
| `text`, `email`, `password`, `tel`, `url`, `number`, `date`, `datetime-local`, `search` | `text` | una línea, 40 px |
| `textarea` | `textarea` | tres filas (`rows`) y crece con el contenido |
| `select` | `select` | la misma caja, con hueco para la flecha NATIVA |
| — (CoreChoice) | `choice` | marca de 18 px; no es una caja de texto |
| — (CoreFilePond) | `file` | la caja lleva dentro el botón del navegador |
| — | `color` | la caja ES el color |

El segundo tamaño (`sm`, 32 px) es para filas de tabla, barras de filtro y controles en línea. CoreForm no tiene vocabulario de densidad y siempre emite `md`; el marcado que necesite el escalón denso llama a la primitiva directamente.

### Los cuatro ejes de `ui_field_classes()`

La firma completa es
`ui_field_classes($variante = 'text', $tamaño = 'md', $ancho = 'block', $familia = 'body')`.
Los cuatro ejes son independientes y ninguno lanza excepción: un valor
desconocido cae al defecto de su eje. **Con los cuatro defectos la cadena es
idéntica byte a byte a la que la primitiva devolvía antes de que cada eje
existiera**, que es la condición con la que se añadieron los dos últimos.

| Eje | Valores | Defecto | Qué emite |
| --- | --- | --- | --- |
| variante | `text`, `textarea`, `select`, `choice`, `file`, `color` | `text` | la geometría de `ui_field_geometry()` |
| tamaño | `md`, `sm` | `md` | `md` = 40 px; `sm` añade `ui-field--sm` (32 px) |
| ancho | `block`, `auto` | `block` | `block` = `w-full`; `auto` = ninguna utilidad de ancho |
| familia | `body`, `mono` | `body` | `body` = `font-sans`; `mono` = `ui-field--mono font-mono` |

**El eje de ancho y el de familia existen por la misma causa medida, y no es
estética: una utilidad escrita al lado de la primitiva sólo gana si Tailwind la
emite después.** Medido sobre `assets/css/compiled.css`, `.w-full` se emite
después de `.w-24` y `.font-sans` después de `.font-mono`. Añadir el ancho
original o `font-mono` junto a la clase de la primitiva no cambia nada: la
primitiva gana por orden de emisión. La única salida es que lo declare quien
llama y lo **emita** la primitiva. De ahí los ejes.

El motivo del ancho es de censo: de los 1.093 campos pendientes tras el piloto,
257 no eran de ancho completo —45 con ancho propio y 212 sin ninguno—, y son los
controles en línea de una fila de tabla o de una barra de filtros. El motivo de
la familia es simétrico al defecto que cerró `8607b9a`: 18 campos —claves de
API, tokens, IBAN, NIF, identificadores de formulario, la URL del tenant del
QR— escribían `font-mono` **con motivo** y no la recibían desde el día en que se
migraron.

`ui-field--mono` **no pinta nada**: es el marcador que permite distinguir una
familia *reconocida* de una *ignorada*. En el píxel, `font-mono` emitida por la
primitiva y `font-mono` escrita al lado y perdida se leen igual, y esa
indistinguibilidad es exactamente lo que dejó pasar los 18 campos.
`tests/ui_field_view_stylesheet_geometry_render_test.js` lee el marcador para
elegir contra qué referencia juzgar, y falla si el marcado declara una familia
que la primitiva no emitió.

`mono` cambia **sólo** la familia. Lo que hace de `.label-mono` un dialecto de
etiqueta no es la familia sino su cuerpo de 0,72 rem, su interletraje de 0,08 em
y sus versalitas; `font-mono` no trae ninguna de las tres, así que un IBAN
recibe cifras de ancho fijo y conserva el cuerpo de su escalón, interletraje
normal y sin transformar.

### Etiqueta y nota: el ritmo vertical viaja en la clase

`ui_field_label_classes($tamaño)` y `ui_field_help_classes($tamaño)` sólo llevan
el eje de tamaño y deben llamarse con el mismo escalón que el campo.

La separación etiqueta → campo viaja **dentro de la clase de la etiqueta**
(`mb-1` en `md`, `mb-0.5` en `sm`), no en un `gap` del envoltorio. Es la única
forma de aplicarla a marcado escrito a mano, que no tiene contenedor donde
declararla: el único punto en común de los 1.093 campos era el atributo `class`
de su etiqueta. Consecuencia obligada: **el envoltorio declarativo apaga su
propia rejilla con `ui-field-block`**, y `core-pines.css` acota su regla de
`gap` con `:not(.ui-field-block)`, porque si no las dos separaciones se sumarían.
Cualquier consumidor con `gap` o `space-y-*` propio hereda ese mismo riesgo.

La etiqueta emite `normal-case` y `tracking-normal` explícitos: el marcado que
se migra trae `uppercase` y `tracking-*` sueltos en el mismo atributo, y sin
neutralizarlos la etiqueta migrada seguiría en versalitas por orden de emisión.

### Formulario mínimo escrito con la primitiva

Éste es el ejemplo COMPLETO que un autor de módulo puede copiar y que funciona tal cual. La primitiva se aplica a marcado que YA existe: no obliga a la forma declarativa, no toca `name`, `id`, `required`, `hx-*` ni `data-*`, y por eso sirve tanto para un formulario nuevo como para migrar uno escrito a mano.

El bloque de campo son TRES llamadas —etiqueta, control y nota—, no una. La etiqueta y la ayuda salen de `ui_field_label_classes()` y `ui_field_help_classes()`, no de una clase escrita a mano: son parte del mismo bloque y del mismo ritmo vertical.

```php
<form method="post"
      action="router.php?view=mi_modulo&action=create"
      hx-post="router.php?view=mi_modulo&action=create"
      hx-target="#main-content"
      hx-swap="innerHTML"
      class="grid grid-cols-1 md:grid-cols-2 gap-4">

    <div class="md:col-span-2">
        <label for="mm-nombre" class="<?php echo s(ui_field_label_classes()); ?>">Nombre</label>
        <input id="mm-nombre" type="text" name="nombre" required
               aria-describedby="mm-nombre-help"
               class="<?php echo s(ui_field_classes('text')); ?>">
        <p id="mm-nombre-help" class="<?php echo s(ui_field_help_classes()); ?>">Como lo verá el equipo en el listado.</p>
    </div>

    <div>
        <label for="mm-estado" class="<?php echo s(ui_field_label_classes()); ?>">Estado</label>
        <select id="mm-estado" name="estado" data-core-select data-core-select-search="false"
                class="<?php echo s(ui_field_classes('select')); ?>">
            <option value="abierto">Abierto</option>
            <option value="cerrado">Cerrado</option>
        </select>
    </div>

    <div>
        <label for="mm-color" class="<?php echo s(ui_field_label_classes()); ?>">Color</label>
        <input id="mm-color" type="color" name="color" value="#2F63D9"
               class="<?php echo s(ui_field_classes('color')); ?>">
    </div>

    <div class="md:col-span-2">
        <label for="mm-notas" class="<?php echo s(ui_field_label_classes()); ?>">Notas</label>
        <textarea id="mm-notas" name="notas" rows="3"
                  class="<?php echo s(ui_field_classes('textarea')); ?>"></textarea>
    </div>

    <label class="md:col-span-2 flex items-center gap-2 text-sm">
        <?php /* `class` ANTES de la isla condicional: ver el punto 3 de «Lo que NO hay que hacer». */ ?>
        <input type="checkbox" name="avisar" value="1"
               class="<?php echo s(ui_field_classes('choice')); ?>"
               <?php echo $avisar ? 'checked' : ''; ?>>
        <span>Avisar al responsable</span>
    </label>

    <div class="md:col-span-2 flex justify-end gap-3">
        <button type="button" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Cancelar</button>
        <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Guardar</button>
    </div>
</form>
```

El mismo formulario, escrito de la forma DECLARATIVA (una línea por campo, con `for`/`id`, `aria-describedby` y escapado resueltos por el partial):

```php
<div class="core-form-grid">
    <?php
    foreach ([
        ['name' => 'nombre', 'label' => 'Nombre', 'type' => 'text', 'value' => $nombre, 'required' => true, 'span' => 'full', 'help' => 'Como lo verá el equipo en el listado.'],
        ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'value' => $estado, 'options' => [
            ['value' => 'abierto', 'label' => 'Abierto'],
            ['value' => 'cerrado', 'label' => 'Cerrado'],
        ], 'attributes' => ['data-core-select' => true, 'data-core-select-search' => 'false']],
        ['name' => 'notas', 'label' => 'Notas', 'type' => 'textarea', 'value' => $notas, 'rows' => 3, 'span' => 'full'],
    ] as $coreFormField) {
        include __DIR__ . '/../../../views/partials/core_form_field.php';
    }
    ?>
</div>
<div class="mt-4 flex justify-end gap-3">
    <?php
    $coreAction = ['label' => 'Guardar', 'variant' => 'primary', 'type' => 'submit'];
    include __DIR__ . '/../../../views/partials/core_action.php';
    ?>
</div>
```

Regla práctica para elegir entre las dos: **si el campo se puede describir con datos, usa el partial; si necesita marcado propio alrededor, usa la primitiva.** La piel es idéntica —el partial emite `ui_field_classes()`—, así que la decisión no cambia el aspecto.

### Referencia viva

Las dos formas están escritas, funcionando y con trinquete en **`modules/_plantilla/`**, el esqueleto canónico de módulo externo:

- vía primitiva: `modules/_plantilla/views/servicios.php`;
- vía partial declarativo: `modules/_plantilla/views/ajustes.php`;
- verificación: `php modules/_plantilla/tools/plantilla_contract_test.php` y `php modules/_plantilla/tools/plantilla_render_test.php`.

Cuando este contrato y el esqueleto discrepen, el esqueleto es el que se ejecuta: corregir el contrato.

### Lo que NO hay que hacer

Los cuatro casos son reales y los cuatro se han pagado en este repositorio. Los cuatro fallan **sin ningún error visible**, que es lo que los hace caros.

1. **Escribir la piel a mano.** `w-full rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm` es el dialecto más repetido de `modules/`. No es "casi lo mismo": no responde al tema, no tiene el contraste de borde que exige WCAG 1.4.11 y multiplica las cadenas distintas —219 en el core antes de la primitiva—.

2. **Usar un matiz de la paleta de Tailwind en vez de un token.** `border-slate-300`, `bg-gray-50`, `text-red-600`. Un matiz no cambia cuando cambia el tema, y es exactamente lo que hace que un módulo se lea como otro producto dentro del mismo CRM. El color sale de `--ds-*`; si hace falta un valor nuevo, se añade al tema.

3. **Componer la clase por interpolación.** `class="bg-<?php echo $tono; ?>-100"` o `$cls = 'border-' . $color . '-300';`. Tailwind extrae clases por texto literal: una clase compuesta a trozos **no existe en la hoja compilada**, el elemento se queda sin piel y no hay ningún error. Tampoco la encuentra `rg` ni la guarda. Variante de lo mismo, y más traicionera: **una isla PHP suelta colocada ANTES del atributo `class`** —`<input <?php echo $on ? 'checked' : ''; ?> class="<?php echo ui_field_classes('text'); ?>">`—. El detector de la guarda corta la etiqueta en el primer `>` que no está entre comillas, y el `?>` de esa isla es uno de ellos: el campo pasa por la primitiva y aun así se cuenta como escrito a mano. `class` primero, islas sueltas después.

4. **Llamar a una primitiva dentro de un `<script>` sin imprimirla.** `ui_button_classes('primary')` suelto en un bloque de JavaScript no es PHP: el navegador lo lee como una función que no existe y el bloque **entero** muere con un `ReferenceError`. No hay error de PHP ni página en blanco; simplemente deja de funcionar todo lo que venía después —así se cayó el calendario—. La única forma válida es la isla: `<?php echo json_encode(ui_button_classes('primary')); ?>`. Las guardas del botón (forma C) y del campo lo detectan.

Y una regla de proceso: si el campo necesita algo que la primitiva no da, **se amplía la primitiva**, no el marcado. Una excepción visual local no se queda local: se copia.

### La adopción falsa

Un campo puede llevar `.ui-field` en su `class` y que **otra cosa le siga
decidiendo la caja**. Entonces no está migrado, aunque el trinquete lo cuente
como adoptado. Es el defecto más caro de la serie porque no produce ningún
error, no rompe nada y deja el contador en verde.

Tres formas, las tres medidas:

1. **Una hoja sin capa gana a `@layer components`**, donde vive `.ui-field`.
   Una regla que no está dentro de ningún `@layer` gana a todas las capas
   independientemente de su especificidad, y `theme-runtime-v2.css` pinta todo
   `input`/`textarea`/`select` de `#main-content` con `!important` desde una
   hoja sin capa. Por eso la primitiva **alimenta el token** que esa regla ya lee
   (`--ds-component-input-*` declarados en `.ui-field`) en vez de intentar
   ganarle con especificidad.
2. **Una hoja escrita dentro de la propia vista hace lo mismo.** Un `<style>` en
   un `views/*.php` tampoco está en ninguna capa. Tres vistas pintaban así 102
   campos: añadirles la primitiva no habría cambiado nada
   (`1cb6fa6`). En el constructor de disparadores, medido caso a caso, ponerla
   movía el `min-height` de 38 a 40 px y nada más —en el `select`, ni eso—
   (`437e55c`).
3. **Una clase ajena al lado puede ganarle por orden de emisión.** `.label-mono`,
   en el `<style>` sin capa de `admin.php`, decidía el cuerpo, la familia, el
   interletraje y las versalitas de **27 campos ya migrados en 11 vistas**:
   11,52 px en monoespaciada donde la primitiva pide 14 en la de cuerpo. Toda la
   serie los dio por migrados (`3bde5e0`, `8607b9a`).

Quien vigila esto es
`tests/ui_field_view_stylesheet_geometry_render_test.js`: todo campo con
`.ui-field` debe **medir** en Chromium lo que la primitiva prescribe —relleno de
`ui_field_geometry()`, alto de `--ds-component-input-height`, radio, fondo,
borde, familia, interletraje y caja del texto—. Una guarda que sólo contara
clases habría dado por buena la adopción falsa: por eso la comprobación de
clases (`tests/ui_field_handwritten_guard_test.php`) **no basta por sí sola**.

### Orden de emisión: qué gana cuando dos utilidades pelean

Dos utilidades de Tailwind sobre la misma propiedad y en el mismo `class` no se
resuelven por el orden del atributo: gana la que Tailwind emitió más tarde en
`assets/css/compiled.css`. Invariantes medidos sobre el compilado de este
repositorio:

| Pierde | Gana | Consecuencia |
| --- | --- | --- |
| `.text-sm` | `.text-xs` | el autor puede bajar el cuerpo con una utilidad al lado y **gana**; el contrato lo afirma desde el lote 1 y las pruebas deben respetarlo |
| `.px-*` | `.pl-*` / `.pr-*` | por eso `select` reparte por lados y no con `px-3 pr-8` |
| `.resize-none` | `.resize-y` | quitar el tirador a un área migrada desde el marcado **no se puede**; tiene que salir de una regla |
| `.w-24` | `.w-full` | por eso el ancho es un eje |
| `.font-mono` | `.font-sans` | por eso la familia es un eje |

**La regla general: añadir una utilidad al lado de la primitiva sólo funciona si
esa utilidad se emite después.** Cuando no se emite después, la salida es un
eje —y si el eje no existe, el campo no se migra—. Un parche al lado que pierde
es peor que no ponerlo: queda escrito, parece intención cumplida y no llega a la
pantalla.

Comprobación directa, sin creerse la tabla:

```bash
php -r '$c = file_get_contents("assets/css/compiled.css");
foreach ([".text-sm", ".text-xs"] as $u) printf("%s %d\n", $u, strpos($c, $u . "{"));'
```

### Utilidades inertes, en las dos direcciones

Una utilidad **inerte** está escrita en el `class` y no llega a la pantalla. Las
dos direcciones son defectos y las dos hay que mirarlas **antes** de migrar.

**a) La que hoy no se aplica, y migrar la enciende.** Cuatro casos en la serie:
tres cajas de código escribían fondo oscuro y texto claro que no se aplicaban
—la regla global impone los suyos con `!important` dentro del lienzo— y migrar
las habría encendido cambiando el aspecto en silencio (`13a4689`); un campo de
`usuarios` llevaba `text-secondary` inerte bajo una regla sin capa que ganaba
con `color` (`fb45592`); y un `text-[10px]` no se aplicaba porque `.label-mono`
ganaba y lo dejaba en 11,52 px, así que retirar sólo una de las dos habría
encendido la otra (`3bde5e0`, `8607b9a`).

En los cuatro la salida fue **retirar la utilidad, no activarla**: cambiar el
aspecto no estaba en el encargo.

**b) La que el campo pide con motivo y no recibe.** 18 campos escribían
`font-mono` y no la recibían. En el píxel una familia ignorada y una familia que
nunca se pidió se leen igual, así que ninguna medida las distingue: ése fue el
punto ciego. Lo cierra el marcador `ui-field--mono` más la lectura del marcado
—toda utilidad de familia que el campo declare y la primitiva no haya emitido es
intención ignorada y falla, aunque el píxel salga perfecto— (`0c213db`).

### Cuándo NO migrar

Seis criterios, los seis de **comportamiento y no de etiqueta**. La pregunta
común es siempre la misma: **¿hay una caja de formulario que unificar?** Los
casos vivos están declarados uno a uno, con su motivo medido, en el array de no
migrables de `tests/ui_field_handwritten_guard_test.php`, y la guarda comprueba
que cada declaración sigue existiendo donde dice.

1. **Un `select` que ES la insignia de su columna** (`views/tareas.php`,
   `views/propuestas_presupuestos.php`, `views/formularios/manage.php`). Se ve
   como pastilla desplegable con radio de 999 px, ancho mínimo y versalitas;
   migrarlo le pone radio de 6 px, suelo de 40 px y borde neutro. Su piel es la
   de la insignia, que es otra primitiva.
2. **Un `<select multiple class="hidden">` que sólo almacena valores.** No es un
   control: es el almacén que rellena JavaScript desde el buscador visible de al
   lado —ése sí migra— y que viaja con el formulario. Nunca se ve, no recibe
   foco, no tiene borde que unificar.
3. **Un campo cuya caja ES el dato.** Las muestras de color de Theme Studio
   miden 32×28 px; `.ui-field` declara `min-height: 2.5rem` y `app.css` sólo lo
   desarma para `choice` y `textarea`, así que `color` crece a 40 px y el color
   visible pasa de 32×28 a 22×30. **La línea es la altura, no el tipo**:
   `views/notas.php` sí migra su muestra porque mide 80×44, por encima del
   suelo.
4. **Un `input type="range"`** (`views/mensajes.php`). No hay variante `range` y
   `ui_field_variant()` cae a `text`: le pondría borde, relleno y ancho completo
   alrededor del carril. `theme-runtime-v2.css` ya lo excluye por lo mismo.
5. **Un buscador sin caja dentro de una cáscara que sí la tiene**
   (`admin.php` spotlight, `views/corechat.php`). Medido: 0 px de borde y 0 px
   de relleno por los cuatro lados; la caja que el usuario ve es la cáscara.
   Migrarlo produce dos cajas concéntricas.
6. **Un radio o casilla `sr-only`** (`views/perfil.php`). `sr-only` lo recorta a
   1×1 px; lo que el usuario ve y pulsa es el hermano con `peer-checked:*`. La
   marca de 18 px y el `accent-color` no llegan a verse, y el `accent-color`
   sustituiría la única pista real de selección.

Cada decisión de no migrar se escribe con su motivo **medido**. Una declaración
sin medida se relee entera en cada revisión y acaba revertida.

### Qué hacer con una hoja propia

Tres salidas, y el criterio no es el parecido de las reglas sino **a quién sigue
sirviendo la hoja**:

1. **Acotar con `:not(.ui-field)`** si la regla todavía viste sujetos no
   migrados. Se apaga sola en cada campo en el momento en que ese campo pasa por
   la primitiva, sin una segunda edición. Precedente `:not(.ui-btn)`. Por eso un
   campo con `core-pines-modal__input` y `ui_field_classes()` a la vez es
   adopción **real** —la hoja acota— mientras que el mismo campo bajo una hoja
   sin capa y sin acotar sería adopción **falsa**: *la diferencia entre los dos
   casos es el `:not()`, no el parecido de las dos hojas* (`067bc01`).
2. **Retirarla** si se queda sin sujetos. Acotar una regla cuyo único sujeto ya
   está migrado deja **una regla muerta**, que la siguiente lectura tomará por
   viva: es el criterio de `whiteboards` (`196d9ec`), de la tienda interna
   (`fb45592`) y de `intranet.css`/`corechat.css` (`3bde5e0`). Lo que la regla
   aportaba y no es piel —el hueco de una lupa, el de un aspa— pasa al marcado,
   medido antes y después: cambia el origen, no el píxel.
3. **No tocarla, y quitar la clase a los campos**, cuando la clase tiene muchos
   más sujetos fuera de los campos. `.label-mono` tenía 2.130 sujetos en 106
   ficheros y sólo 27 eran campos, el 1,3 %: acotarla habría sido pagar el shell
   entero por un lote de veintisiete (`8607b9a`).

**Y por encima de las tres: medir antes de creerse el nombre de una clase.**
`.admin-control` **no decidía ni una propiedad** donde se usaba —perdía alto,
borde, radio y fondo contra una regla de modal ya acotada, y el relleno contra
la de la tienda—: era una clase muerta, y se retiró del marcado sin tocar su
regla, que conservaba sujetos en otros dos sitios (`fb45592`). Dos veces más el
encargo dio una hoja por "bloqueante" y la medida dijo que no decidía ni borde
ni radio, porque la regla global del tema ya se los imponía con `!important`
(`1cb6fa6`, `3bde5e0`). El nombre de una clase no es una medida.

### Cómo se verifica

Dos condiciones, y las dos son duras:

1. **La prueba tiene que fallar sin el arreglo**, comprobado revirtiendo y
   volviendo a medir. En esta serie **once pruebas pasaban —o fallaban— por el
   motivo equivocado**, y varias se pusieron rojas **sin ningún defecto**, que
   es lo que enseña a ignorar los rojos.
2. **Tiene que medir el recorrido, no la cadena.** Una prueba anclada en una
   cadena de clases sigue verde mientras la cadena exista, aunque en pantalla
   mande otra cosa: es exactamente el hueco por el que pasa la adopción falsa.

Tres de las once, que son las tres formas de equivocarse:

- **Un techo sin suelo.** La prueba anunciaba «el área de descripción, tres
  filas» y sólo afirmaba `alto <= 110`. Al medir de verdad las 36 áreas ya
  migradas, **las 36 salían a 38 px —una fila—**, declarasen `rows="1"` o
  `rows="14"`: `field-sizing: content` dejaba inerte el atributo `rows`. Una
  prueba que sólo pone techo no puede detectar un colapso (`03e9264`).
- **Anclada en una cadena literal.** `clientes_main_modal_contract_test`
  afirmaba `class="core-pines-modal__input w-full"` para comprobar el motor de
  CoreSelect. Eso prueba una cadena, no el motor, y la cadena dejó de existir al
  migrar el campo. Pasó a mirar los `data-*`, con `class` fuera a propósito
  —si `class` estuviera dentro, no se podría migrar nada— (`5c152d3`).
- **Comparando medidas contra sitios.** Una prueba exigía una proporción entre
  campos con borde y sitios medidos; un sitio sin contorno aporta dos medidas y
  cero con borde, así que al migrar justamente los campos con borde la
  proporción se invirtió y la prueba se puso roja sin ningún defecto
  (`13a4689`).

**La regla con la que se arreglaron las cuatro de ese tipo, y la más
transferible de la serie: cuando lo esperado y el marcado discrepan, se hace que
lo esperado SIGA AL MARCADO; no se excepciona el campo.** Exceptuar deja la
prueba verde y ciega justo donde acaba de fallar. En la práctica: derivar lo
esperado de un campo de referencia que lleva exactamente lo que emite la
primitiva, y clasificar por variante **y** escalón —indexar sólo por variante ya
puso una prueba roja midiendo exactamente lo prescrito (`3bde5e0`)—.

Dos reglas menores que la serie aplicó y conviene tener escritas:

- **Un cambio que no mueve el píxel no se escribe.** Se probó añadir `rows="3"`
  a un área y daba el mismo píxel: habría movido la firma funcional sin mover la
  pantalla, así que no se escribió (`3bde5e0`).
- **La firma funcional se compara siempre, y `class` queda fuera a propósito.**
  `tests/ui_field_form_signature_parity_test.php` compara
  `name/id/type/required/pattern/min/max/step/accept/multiple/readonly/disabled`,
  todo `data-*`, `hx-*`, `x-*`, `@*`, `:*`, `aria-*` y los `value` de cada
  `option`, contra una instantánea grabada **antes** de tocar una clase. Es la
  única forma barata de saber que un formulario sigue enviando lo que enviaba.
  Un partial que concatene su marcado en cadenas PHP devuelve cero controles, y
  una instantánea vacía sería una prueba que pasa por el motivo equivocado: en
  ese caso la garantía se pone donde sí se puede mirar el resultado (`13a4689`).

### Estado del trinquete

`php tests/ui_field_handwritten_guard_test.php` registra los campos del core que todavía se escriben a mano, con fichero y línea, pasa mientras el conjunto no crezca y falla en cuanto aparece uno nuevo. La comparación es **por fichero**, no por línea: un número de línea se mueve con cualquier edición ajena y un trinquete que fallara por eso se desactivaría en una semana.

Recorrido de la serie: 1.111 campos a mano contra HEAD, ninguno pasando por la primitiva → 1.093 tras el piloto (el modal de nueva tarea de `views/tareas.php`) → **100 en 19 ficheros** al cerrar el eje de familia. `modules/` se recorre en **modo informativo** y no hace fallar la guarda: eran 6.166 campos en 544 ficheros cuando se abrió la serie, y son los que adaptan los agentes externos con `modules/STACK_CORE_UI.md`.

Al cierre de la serie (`0c213db`): de los 1.010 campos migrados, 96 llevan una clase ajena que decide piel y **las 96 ganan**; inertes, cero.

**El censo es un SUELO, no un total.** El detector no puede ver: los campos que el JavaScript construye con `createElement`/`setAttribute` —los que se construyen concatenando cadenas sí—; los controles que genera una librería de terceros, cuya geometría fija este contrato y no la guarda; un `<input>` cuyo `type` sea una isla PHP y resuelva a `hidden` (se cuenta de más a propósito); y una etiqueta con un `>` dentro de un valor de atributo sin comillas. Dos cegueras más se cerraron durante la serie y merecen quedar escritas porque se repetirán:

- **La isla PHP delante de `class`.** El detector corta la etiqueta en el primer `>` fuera de comillas, y el `?>` de una isla suelta es uno de ellos: un campo ya migrado seguía contando como deuda **para siempre**. No sólo descuenta: impide llegar a cero. Se resuelve moviendo `class` delante de la isla —el campo ya estaba migrado, lo que cambia es que el detector puede leerlo, y la firma no se mueve porque el comparador ordena atributos— (`196d9ec`, cerrado y verificado a cero en `fb45592`).
- **La plantilla de JavaScript.** Dos campos de `knowledge.php` dentro de una plantilla se perdían en el emparejado y no contaban **ni como deuda ni como censo** (`fb45592`; migrados en `13a4689`).

Y hay adopción que se cuenta y **no se ve**: campos cuya piel de primitiva no pinta nada porque su regla de origen los recorta a 1×1 px (el motor de búsqueda de CoreSelect) o porque su columna declara `display:none` en todos los anchos (`.corechat-column--topics`). No es regresión —lo recortado ya estaba recortado— pero no debe leerse como progreso visible.

## `$coreAction`

Claves principales:

- `element`: `button` o `a`.
- `label`.
- `variant`: `primary`, `secondary`, `danger` o `ghost`.
- `size`: `default`, `compact` o `icon`.
- `icon`: nombre admitido por `data-core-icon`.
- `type` para botones; `href` para enlaces.
- `attributes`: atributos funcionales adicionales como HTMX, `data-core-*`, `aria-*` u `onclick` heredado.

La acción no acepta utilidades de color, padding, radio, hover o tipografía. Esos parámetros se resuelven centralmente.

### Quién resuelve la piel

`views/partials/core_action.php` emite `ui_button_classes($variant, $size, $iconOnly)`. CoreAction conserva lo que una cadena de clases no puede aportar —lista blanca de elemento (`button`/`a`) y de `type`, bloqueo de `href` con esquema ejecutable, escapado de label y atributos, composición de icono más etiqueta— y delega en la primitiva todo lo visual.

Las clases `core-action`, `core-action--{variante}` y `core-action--{tamaño}` siguen en el marcado como GANCHO estable para pruebas y selectores, no como piel: sus reglas de color y geometría se retiraron de `assets/css/core-pines.css`. Esa hoja no pasa por Tailwind —no está en ningún `@source` de `assets/css/src/app.css` y `admin.php` la enlaza suelta—, así que mientras pintara `.core-action*` cambiar la primitiva no cambiaba CoreAction.

### Tabla de tamaños

La escala son DOS alturas, no tres. El escalón intermedio de 36 px que CoreAction tenía cuando llevaba piel propia ya no existe.

| `size` de CoreAction | Tamaño de la primitiva | Altura | Forma |
| --- | --- | --- | --- |
| `default` | `md` | 40 px | relleno horizontal, tipografía de display en versalitas |
| `compact` | `sm` | 32 px | fila densa, tipografía micro `label-mono` |
| `icon` | `md` + `iconOnly` | 40 px | cuadrado; la etiqueta queda sólo para lectores de pantalla |

Verificación: `php tests/ui_button_core_action_delegation_test.php` compara, para las cuatro variantes y los tres tamaños, la cadena que emite CoreAction contra la que devuelve la primitiva.

## Compatibilidad CorePines

Los selectores existentes de Modal CorePines son aliases de CoreForm/CoreAction:

- `.core-pines-modal__field` → campo canónico;
- `.core-pines-modal__input` → control canónico;
- `.core-pines-modal__primary-action` → acción primaria;
- `.core-pines-modal__secondary-action` → acción secundaria;
- `.core-pines-modal__danger-action` → acción destructiva.

Esto alinea los consumidores actuales sin cambiar nombres de campo, rutas, permisos, HTMX o runtime. El alias es una transición: las vistas nuevas consumen los partials explícitos y las vistas existentes migran por familias.

Los tres aliases de acción son GANCHO, no piel. Las 50 acciones de pie de modal del core emiten además `ui_button_classes(...)`; el nombre se conserva porque de él cuelga el indicador de envío de HTMX (`.core-pines-modal__primary-action.htmx-request`) y porque varias pruebas de contrato lo usan como selector. La piel heredada que queda en `core-pines.css` está acotada con `:not(.ui-btn)` y sólo alcanza al marcado que todavía no delega —los modales de `modules/`, fuera del ámbito de este contrato—.

Un `<button>`/`<a>` que declare uno de esos aliases sin pasar por la primitiva lo rechaza `php tests/ui_button_handwritten_guard_test.php` (forma D).

### Bridge automático para markup heredado

`CorePines.mountModals()` aplica un bridge de presentación a controles nativos heredados dentro de `.core-pines-modal__body` de un modal `settings`. Marca el wrapper label con `data-core-form-compat-field="1"`, el control con `data-core-form-compat-control="1"` y la ayuda posterior con `data-core-form-compat-help="1"`; `core-pines.css` los consume como aliases de CoreForm. Así un ajuste de tokens o de la gramática se propaga a los modales existentes sin una migración vista a vista.

El bridge de campos no altera `name`, `value`, eventos, HTMX, CoreSelect ni `FormData`. Excluye controles ya canónicos, `hidden`, checkbox, radio, file, botones, range/color, CoreTagify, CoreRichEditor, FilePond y cualquier ancestro con `data-core-form-compat="off"`. El mismo montaje adapta checkbox/radio simples a CoreChoice; las listas de scopes/elecciones y wrappers especializados mantienen su composición declarada.

## `$coreFormChoice`

`views/partials/core_form_choice.php` compone checkbox y radio con label envolvente, input nativo y contenido opcional descriptivo. Recibe `type` (`checkbox` o `radio`), `name`, `id`, `value`, `label`, `description`, `checked`, `disabled`, `required`, `variant` (`compact` o `card`) y `attributes` funcionales. No acepta `class` ni `style` del consumidor.

La variante `compact` es la opción por defecto para flags y grupos densos; `card` se reserva para elecciones con descripción o espacio suficiente. La primitive conserva la semántica y envío nativo. No crea un switch, un selector visual alternativo ni listeners propios.

## Reglas de adopción

- Una vista nueva no construye un input o botón staff con una cadena local de utilidades si CoreForm/CoreAction cubre el caso.
- El layout usa `.core-form-grid`; un campo completo declara `span=full`.
- CoreSelect se activa mediante atributos del control, no con un select visual alternativo.
- Los errores de servidor se muestran mediante `error`; no se codifica un color local.
- El dominio conserva validación, nombres, endpoints, permisos y respuesta.
- Un tipo ausente se añade primero al contrato con prueba y al menos un consumidor real.
- Las vistas nuevas y superficies migradas ejecutan `php tools/refactor-audit/core-form-guard.php --files=...` antes de integrarse. El guard rechaza controles y acciones con utilidades físicas locales si no consumen CoreForm, CoreChoice, CoreAction o un alias contractual; el legado no incluido en `--files` no queda bloqueado por arrastre.

## Verificación

```powershell
php tests/core_form_contract_test.php
php tests/core_form_guard_test.php
php tests/ui_button_core_action_delegation_test.php
php tests/ui_button_handwritten_guard_test.php
php tests/ui_button_hidden_cascade_test.php
composer guard:core-form
```

Del campo en concreto, y en este orden —las de cadena primero, las de píxel
después, porque las primeras son baratas y las segundas son las que detectan la
adopción falsa—:

```powershell
php tests/ui_field_primitive_contract_test.php
php tests/ui_field_handwritten_guard_test.php
php tests/ui_field_form_signature_parity_test.php
node tests/ui_field_view_stylesheet_geometry_render_test.js
node tests/ui_field_focus_contrast_render_test.js
node tests/ui_field_handwritten_border_contrast_render_test.js
```

Las tres de `node` necesitan Chromium y miden en el navegador. La de geometría
regraba **sólo** su `_expected.json` con `--record`; su `_baseline.json` no se
regraba nunca, porque es la única prueba de que la pantalla de HEAD medía lo que
la serie dice que medía.

## Verificación mínima

- `php tests/core_form_contract_test.php`
- `php tests/core_detail_composition_test.php`
- contratos focales de Modal CorePines y de los consumidores afectados;
- `git diff --check`.

## Procedencia

La disciplina de composición se estudió en la referencia local de TailAdmin, distribuida bajo licencia MIT. CoreForm/CoreAction es una implementación propia sobre los tokens y runtimes existentes de NEXGestion; no incorpora sus fuentes, iconos, assets ni markup sustancial.
