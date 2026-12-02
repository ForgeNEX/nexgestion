# Stack UI Core Reutilizable desde Módulos

Esta guía define cómo usar el stack activo del core desde módulos externos.

## Regla base

- La piel de un botón, un campo, una insignia o un seleccionado **no se escribe
  a mano**: sale de una primitiva PHP del core. Ver
  [Primitivas de piel del core](#primitivas-de-piel-del-core-obligatorio-antes-de-escribir-marcado).
- Si el módulo YA existe y sus campos llevan la piel escrita a mano, poner la
  clase de la primitiva **no basta**: leer
  [Migrar un campo escrito a mano](#migrar-un-campo-escrito-a-mano) antes de
  tocar el primero.
- No asumir que una librería vendor está en el shell staff: consultar `modules/CORE_CAPABILITIES.md#assets-diferibles-de-la-shell-staff`.
- No dupliques CDN/librerías equivalentes en el módulo.
- Inicializa siempre con patrón seguro para HTMX.
- Si existe wrapper `window.Core*` o `window.CRM*`, úsalo antes que la librería raw.
- No leas otro módulo de `modules/` para copiar marcado: ninguno de los 86 usa
  las primitivas. Las referencias válidas son `modules/_plantilla/` y
  `modules/modulo-prueba/`.

## Primitivas de piel del core (obligatorio antes de escribir marcado)

Esta seccion es lo primero que hay que leer si el modulo tiene vistas staff.
El resto del documento cataloga los **wrappers de JavaScript** (`window.Core*`);
esto es lo anterior: **quien decide como se ve un boton, un campo, una insignia
o una pestana**. La respuesta ya no es "las utilidades de Tailwind que escriba
cada modulo": es una funcion PHP del core.

`helpers.php` lo carga `router.php` antes de incluir la vista del modulo, asi
que estas funciones estan disponibles en cualquier `views/*.php`, `mounts/*.php`
o `hooks/*.php` sin `require` ninguno.

| Primitiva | Devuelve | Argumentos |
| --- | --- | --- |
| `ui_button_classes()` | clases del boton | `variant` = `primary`\|`secondary`\|`danger`\|`ghost`; `size` = `md` (40px) \| `sm` (32px); `iconOnly` = bool |
| `ui_field_classes()` | clases de la caja del control | `variant` = `text`\|`textarea`\|`select`\|`choice`\|`file`\|`color`; `size` = `md`\|`sm`; `width` = `block` (`w-full`) \| `auto`; `family` = `body` (`font-sans`) \| `mono` (`font-mono`) |
| `ui_field_label_classes()` | clases de la `<label>` | `size` = `md`\|`sm` |
| `ui_field_help_classes()` | clases de la nota de ayuda | `size` = `md`\|`sm` |
| `ui_badge_classes()` | clases de la insignia | `tone` = `neutral`\|`info`\|`success`\|`warning`\|`danger`\|`special`; `variant` = `dot`\|`soft`\|`solid`; `size` = `xs`\|`sm`\|`md`\|`lg` |
| `ui_badge_state_classes()` | lo mismo, a partir de un estado del dominio | `domain` = `prospecto`\|`ticket`\|`tarea`\|`prioridad`\|`cliente_insight`; `state`; `variant`; `size` |
| `ui_badge_skin_classes()` | **solo el color** de la insignia, sin geometria | `tone`; `variant` = `soft`\|`solid`\|`dot` |
| `ui_render_badge()` | el `<span>` entero, ya escapado | `label`, y despues los mismos que `ui_badge_classes()` |
| `ui_selectable_classes()` | el **gancho** de seleccionado | `shape` = `tab`\|`chip`\|`segment`\|`row`\|`card`\|`toggle` |
| `ui_selected_attribute()` | el atributo de estado ya escrito | `(bool $activo, 'selected'\|'pressed'\|'current'\|'data')` |

Un valor desconocido no lanza error: cae al mas discreto (`secondary`, `text`,
`neutral`, `chip`). No hay forma de romper la pantalla escribiendo mal una
variante, y por eso tampoco hay excusa para no usarlas.

### Ejemplo minimo copiable

Un bloque de campo, un boton y una insignia. Es todo lo que hace falta saber
para escribir el 80% de un modulo:

```php
<div>
    <label for="mi-nombre" class="<?php echo s(ui_field_label_classes()); ?>">Nombre</label>
    <input type="text"
           id="mi-nombre"
           name="nombre"
           aria-describedby="mi-nombre-help"
           class="<?php echo s(ui_field_classes('text')); ?>">
    <p id="mi-nombre-help" class="<?php echo s(ui_field_help_classes()); ?>">Como aparece en el listado.</p>
</div>

<button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex">
    Guardar
</button>

<?php echo ui_render_badge('Activo', 'success', 'soft', 'sm'); ?>
```

`inline-flex` va **fuera** de la primitiva a proposito: el boton no declara su
`display` para que una utilidad de ocultar (`hidden`, `md:flex`) siga ganando.
La **geometria del contenedor** —margenes, rejilla, ancho de columna— tampoco es
de la primitiva; se queda en tu marcado.

### El campo, eje por eje

`ui_field_classes()` tiene **cuatro** argumentos y los cuatro son ejes
independientes:

```php
ui_field_classes($variante = 'text', $tamano = 'md', $ancho = 'block', $familia = 'body'): string
```

Ninguno lanza error: un valor desconocido cae al defecto de su eje. Con los
cuatro defectos devuelve la cadena del campo de formulario corriente.

**Eje 1 — VARIANTE. Son seis, y las decide la FORMA DE LA CAJA, no el `type`
del HTML.**

| Variante | Se le pone a | Caja |
| --- | --- | --- |
| `text` | `text`, `email`, `password`, `tel`, `url`, `number`, `date`, `datetime-local`, `search` | una linea de 40 px |
| `textarea` | `<textarea>` | las filas que declare `rows` (tres si no declara) y crece con el contenido |
| `select` | `<select>` | la misma caja, con hueco a la derecha para la flecha nativa |
| `choice` | `type="checkbox"` y `type="radio"` | marca de 18 px; **no es una caja** y no lleva ancho |
| `file` | `type="file"` nativo sin `data-core-filepond` | la caja lleva dentro el boton del navegador |
| `color` | `type="color"` | la caja **es** el color |

No existe variante `range`, y no es un olvido: ver "Cuando NO migrar".

Cuando un `input[type="file"]` declara `data-core-filepond`, el core sustituye
el control nativo por la superficie visible de FilePond. En ese caso no se
añade `ui_field_classes('file', ...)` al input fuente: sus clases no llegan a
la superficie renderizada. El auditor cuenta `data-core-filepond` como la
primitiva especializada; los uploads nativos que no montan FilePond sí deben
usar la variante `file`.

**Eje 2 — TAMANO. Dos alturas, la misma escala del boton.** `md` (40 px, el
defecto) es el del formulario; `sm` (32 px) es el de una fila de tabla, una
barra de filtros o un control en linea. No hay un tercer escalon.

**Eje 3 — ANCHO. `block` (defecto) emite `w-full`; `auto` no emite ninguna
utilidad de ancho.**

Este eje existe porque **anadir tu ancho al lado NO funciona**. En el CSS
compilado `.w-full` se emite DESPUES de `.w-24`, asi que con las dos en el
mismo `class` gana la de la primitiva y el campo sale a ancho completo. `auto`
es la unica forma de que tu ancho, tu `flex-1` o tu contenedor decidan:

```php
<input type="text" name="cantidad"
       class="<?php echo s(ui_field_classes('text', 'sm', 'auto')); ?> w-24">
```

**Eje 4 — FAMILIA. `body` (defecto) emite `font-sans`; `mono` emite
`font-mono`.**

Existe por el mismo motivo medido: `.font-sans` se emite DESPUES de
`.font-mono`, asi que un `font-mono` escrito al lado de la primitiva **no
llega nunca a la pantalla**. Un IBAN, un NIF, una clave de API, un token o un
identificador que quiera cifras de ancho fijo lo pide POR EL EJE:

```php
<input type="text" name="iban"
       class="<?php echo s(ui_field_classes('text', 'md', 'block', 'mono')); ?>">
```

`mono` cambia **solo** la familia. El campo conserva el cuerpo de su escalon,
interletraje normal y sin transformar: recibe las cifras de ancho fijo y no la
piel de una etiqueta.

#### La etiqueta y la nota son del mismo bloque

`ui_field_label_classes($tamano)` y `ui_field_help_classes($tamano)` llevan
solo el eje de tamano, y hay que llamarlas con el **mismo escalon** que el
campo: `sm` con `sm`, `md` con `md`.

La separacion etiqueta -> campo viaja DENTRO de la clase de la etiqueta
(`mb-1` en `md`, `mb-0.5` en `sm`), no en un `gap` del contenedor. Es la unica
forma de aplicarla a marcado escrito a mano, que no tiene contenedor donde
declararla — pero tiene una consecuencia para ti: **si tu envoltorio declara
ademas su propio `gap` o `space-y-*`, las dos separaciones se suman** y el
bloque crece. Lo mismo con la nota, que trae `mt-1` / `mt-0.5`.

Y la etiqueta emite `normal-case` y `tracking-normal` EXPLICITOS. No es ruido:
si tu marcado traia `uppercase`, `tracking-wide` o un cuerpo suelto en el mismo
atributo, retiralos al migrar en vez de dejarlos peleando con la primitiva.

### Barra de secciones: el gancho, el atributo y la pista

`ui_selectable_classes()` no devuelve la piel, devuelve un **gancho**: el estado
cambia en ejecucion y la piel vive en `@layer components` del core seleccionando
por atributo. Hacen falta las tres piezas:

```php
<div class="ui-selectable-track inline-flex flex-wrap items-center gap-1 rounded-md p-1">
    <?php foreach ($secciones as $seccion): ?>
        <a href="admin.php?view=<?php echo s($seccion['view']); ?>"
           hx-get="router.php?view=<?php echo s($seccion['view']); ?>"
           hx-target="#main-content"
           <?php echo ui_selected_attribute($seccion['view'] === $vistaActiva, 'current'); ?>
           class="<?php echo s(ui_selectable_classes('segment')); ?> inline-flex h-8 items-center rounded-md px-3 text-xs font-semibold">
            <?php echo s($seccion['label']); ?>
        </a>
    <?php endforeach; ?>
</div>
```

**`ui-selectable-track` en el CONTENEDOR no es decoracion.** La forma `segment`
marca lo seleccionado elevandolo sobre una pista hundida; sin la pista, sobre un
fondo blanco, eso es blanco sobre blanco: la barra parece migrada y no se
distingue nada. No da ningun error.

El accionador correcto depende del control: `aria-current` para un enlace a otra
vista, `aria-selected` para una pestana de un `role="tablist"`, `aria-pressed`
para un conmutador de filtro, `data-selected` para un envoltorio que no es un
control. Emitir la ARIA equivocada es peor que no emitirla.

### Los tres partials declarativos

Cuando el campo o la accion se pueden describir con datos, hay una via mas corta
que aun asi produce **exactamente la misma piel** (los partials delegan en las
primitivas de arriba):

```php
<?php
$coreFormField = [
    'name' => 'titulo',
    'label' => 'Titulo',
    'type' => 'text',           // text|email|password|tel|url|number|date|datetime-local|search|textarea|select|custom
    'value' => $valor,
    'required' => true,
    'help' => 'Se muestra como cabecera.',
    'error' => $error,          // pinta aria-invalid + aria-describedby
    'span' => 'full',           // ocupa la fila entera de .core-form-grid
    'options' => [['value' => 'a', 'label' => 'A']],   // solo select
    'attributes' => ['data-core-select' => true],      // class/style/id/name/type/value estan bloqueados
];
include __DIR__ . '/../../../views/partials/core_form_field.php';

$coreAction = ['label' => 'Guardar', 'variant' => 'primary', 'type' => 'submit', 'icon' => 'save'];
include __DIR__ . '/../../../views/partials/core_action.php';
?>
```

- `views/partials/core_form_field.php` anade lo que una cadena de clases no
  puede: lista blanca de `type`, `for`/`id` derivados del `name`, `aria-invalid`
  y `aria-describedby`, ayuda enlazada y escapado de valores y opciones.
- `views/partials/core_action.php` anade lista blanca de elemento
  (`button`/`a`) y de `type`, bloqueo de `href` con esquema ejecutable y
  composicion de icono + etiqueta. Sus tamanos declarativos son
  `default` -> 40px, `compact` -> 32px, `icon` -> 40px cuadrado.
- `views/partials/module_hero.php` es la cabecera de superficie; su contrato
  esta mas abajo, en la seccion "Hero de módulo".

Regla practica: **si puedes describir el campo con datos, usa el partial; si
necesitas envolverlo en marcado propio, usa la primitiva.** No son dos
alternativas de calidad distinta, son dos formas de invocar la misma piel.

### Que NO hacer

Los cuatro casos siguientes son reales y se pagaron esta semana. Los cuatro
fallan **en silencio**: ninguno produce un error de PHP ni una linea de log.

1. **Escribir la piel a mano.**
   `class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3"`
   es un campo que no existe para el tema: no responde a los tokens, no comparte
   el alto de los demas y no se puede migrar en bloque. Cuando se abrio la serie
   del core, la guarda contaba **6.166 campos asi en 544 ficheros de
   `modules/`** —los recuenta en cada pasada, en modo informativo—. No sumes uno
   mas.

2. **Usar matices de la paleta de Tailwind en vez de tokens del tema.**
   `bg-emerald-500/10 text-emerald-700`, `bg-amber-100`, `text-red-700` no
   cambian con el tema del CRM ni con el modo oscuro. El tono se pide por
   nombre semantico:
   `ui_badge_classes('success', 'soft')`, no `bg-emerald-*`.

3. **Componer una clase por interpolacion.**

   ```php
   <span class="bg-<?php echo $tono; ?>-100">   <!-- MAL -->
   ```

   Tailwind extrae las clases leyendo el fuente como texto: una clase partida en
   trozos **no la encuentra**, no se compila, y el elemento se queda sin estilo.
   Sin error, sin aviso, y sin que `rg` pueda encontrarlo despues. La forma
   correcta es que el PHP elija entre literales completos, o mejor, que devuelva
   un **tono** y lo traduzca la primitiva.

4. **Llamar a una primitiva dentro de un `<script>` sin imprimirla.**

   ```html
   <script>
     const clases = ui_button_classes('primary');   <!-- MAL: ReferenceError -->
   </script>
   ```

   `ui_button_classes` es una funcion de PHP. Dentro de un `<script>` el
   navegador la lee como una funcion de JavaScript que no existe y **mata el
   bloque entero** con un `ReferenceError`: todo el JavaScript del fragmento
   deja de ejecutarse. Asi se tumbo el calendario en produccion. Si de verdad
   necesitas la cadena en el cliente, **imprimela**:

   ```html
   <script>
     const clases = <?php echo json_encode(ui_button_classes('primary')); ?>;
   </script>
   ```

Y una regla de forma que solo muerde al migrar: **el atributo `class` va antes
de cualquier isla PHP suelta dentro de la etiqueta**. Los detectores de adopcion
cortan la etiqueta en el primer `>` fuera de comillas, y el `?>` de una isla
suelta es uno de ellos: con la isla delante, un campo ya migrado se cuenta como
escrito a mano.

### Los modulos existentes NO son un ejemplo

Es la advertencia mas importante de este documento.

Leer otro modulo de `modules/` para "ver como se hace" es el reflejo natural, y
aqui es exactamente lo que hay que evitar: de los 86 modulos del catalogo,
**ninguno usa una sola de estas primitivas**. No es descuido de sus autores —
nadie se las documento hasta ahora—, pero el efecto practico es que copiar un
modulo vecino garantiza empezar con la piel escrita a mano y con matices de
Tailwind.

Las **unicas** dos referencias validas son:

- **`modules/_plantilla/`** — el esqueleto que se copia para arrancar. Una
  entidad con listado, alta y edicion, escrito entero con estas primitivas, con
  trinquete propio y prueba de recorrido. Responde a *"como se escribe un modulo
  hoy"*.
- **`modules/modulo-prueba/`** — el catalogo de superficie: recorre todo lo que
  un manifiesto puede declarar (hooks, mounts, endpoints publicos, calendario,
  widgets, integration points). Responde a *"que puede declarar un modulo"*.

Cualquier otro modulo se lee para entender un **dominio**, nunca para copiar
**marcado**.

## Migrar un campo escrito a mano

Esta seccion es para cuando el modulo YA existe y sus campos llevan la piel
escrita a mano. No es una guia de estilo: es lo que el core aprendio migrando
los suyos —mas de mil campos, vista a vista, midiendo cada lote en un
navegador— y es lo que separa una migracion de una migracion falsa.

**La regla de cabecera: poner la clase de la primitiva NO ES MIGRAR.** Un campo
puede llevar `ui_field_classes()` en su `class` y que otra cosa le siga
decidiendo la caja. Entonces no esta migrado, aunque cualquier recuento diga que
si.

El auditor de modulos tambien comprueba que la variante emitida coincide con
el control (`text`, `select`, `textarea`, `choice`, `file` o `color`). Si una
funcion local envuelve `ui_field_classes()`, declárala con
`@ui-field-adapter variants=...`; para un wrapper dinamico indica además
`variant-arg=N` y `variant-default=...`. El auditor solo acepta las variantes
que demuestra el cuerpo y que declara la anotacion. No marques como adaptador
una funcion que solo añade clases manuales o que no se usa para devolver el
resultado de la primitiva.

### La adopcion falsa

Se llama asi al campo que lleva la marca de la primitiva y no la obedece. Es el
defecto mas caro de esta serie porque **no da ningun error, no rompe nada y deja
el contador en verde**. Tres formas, las tres medidas en el core:

**1. Una hoja SIN CAPA gana a la primitiva.** La piel de `ui-field` vive en
`@layer components` y las utilidades de Tailwind en `@layer utilities`. Una
regla de CSS que no esta dentro de ningun `@layer` **gana a todas las capas**,
tenga la especificidad que tenga; y si ademas lleva `!important`, no hay
utilidad que le llegue. En este CRM eso no es hipotetico: la hoja de tema pinta
todo `input`, `textarea` y `select` de `#main-content` con `!important` desde
una hoja sin capa. Si tu modulo enlaza un `.css` propio suelto —no pasa por
Tailwind, no declara `@layer`—, sus reglas estan en esa misma posicion y ganan
a la primitiva.

**2. Una hoja escrita DENTRO de la vista hace exactamente lo mismo.** Un
`<style>` en un `views/*.php` tampoco esta en ninguna capa. En el core, tres
vistas pintaban asi 102 campos: **anadirles la primitiva no habria cambiado
nada**, porque quien mandaba seguia mandando. Y en el constructor de
disparadores, medido campo a campo, poner la primitiva movia el `min-height` de
38 a 40 px y nada mas —en el `select`, ni eso—.

**3. Una clase ajena AL LADO puede ganarle por orden de emision.** No hace falta
una hoja entera: basta una clase mas en el mismo atributo. `.label-mono`,
declarada en un `<style>` sin capa, decidia el cuerpo, la familia, el
interletraje y las versalitas de **27 campos YA MIGRADOS en 11 vistas**: 11,52 px
en monoespaciada donde la primitiva pide 14 en la de cuerpo. Toda la serie los
dio por migrados y la guarda estuvo verde todo el tiempo.

**Como se reconoce antes de migrar, sin abrir un navegador.** Dos preguntas:

- ¿hay un `<style>` en la vista, o un `.css` propio del modulo, que seleccione
  `input`, `textarea`, `select`, o una clase que esos campos lleven?
- ¿el campo lleva, ademas de la primitiva, alguna clase que venga de una hoja
  tuya en vez de Tailwind?

Si alguna es que si, **la migracion no esta hecha hasta que esa hoja deje de
decidir**. Ver "Que hacer con una hoja de estilo propia", mas abajo.

### Quien gana cuando dos utilidades pelean: el orden de emision

Dos utilidades de Tailwind sobre la misma propiedad y en el mismo `class` **no
se resuelven por el orden en que las escribiste**: gana la que Tailwind emitio
mas tarde en la hoja compilada. Medido en `assets/css/compiled.css` de este
repositorio:

| Pierde | Gana | Porque importa |
| --- | --- | --- |
| `.text-sm` | `.text-xs` | bajar el cuerpo al lado del campo **si** funciona |
| `.px-*` | `.pl-*` / `.pr-*` | por eso el `select` reparte por lados y no con `px` |
| `.resize-none` | `.resize-y` | quitarle el tirador a un area migrada al lado **no** funciona |
| `.w-24` | `.w-full` | por eso existe el eje de ancho |
| `.font-mono` | `.font-sans` | por eso existe el eje de familia |

La consecuencia practica es una sola frase: **anadir una utilidad al lado de la
primitiva solo funciona si esa utilidad se emite despues.** Cuando no se emite
despues, la unica salida es un eje —o, si el eje no existe, no migrar el campo—.
Un parche al lado que pierde es peor que no ponerlo: queda escrito, parece
intencion cumplida y no llega a la pantalla.

Puedes comprobar cualquier pareja tu mismo, no hay que creerse esta tabla:

```bash
php -r '$c = file_get_contents("assets/css/compiled.css");
foreach ([".text-sm", ".text-xs"] as $u) printf("%s %d\n", $u, strpos($c, $u . "{"));'
```

La que sale con la posicion mas alta se emite despues, y es la que gana.

### Utilidades inertes, en las dos direcciones

Una utilidad **inerte** es una que esta escrita en el `class` y no llega a la
pantalla. Las dos direcciones son defectos y **las dos hay que mirarlas ANTES de
migrar**, no despues.

**a) La que hoy no se aplica, y migrar la ENCIENDE.** Paso cuatro veces en el
core, siempre en silencio:

- tres cajas de codigo escribian fondo oscuro y texto claro que **no** se
  aplicaban —la regla global impone los suyos con `!important` dentro del
  lienzo— y el panel se veia claro. Migrarlas las habria encendido y puesto el
  panel oscuro sin que nadie lo pidiera;
- un campo llevaba `text-secondary` inerte, porque la regla sin capa ganaba con
  `color`. Migrarlo habria puesto gris un campo que hoy se ve en primario;
- un `text-[10px]` no se aplicaba porque `.label-mono` ganaba y lo dejaba en
  11,52 px. Retirar solo una de las dos habria encendido la otra: se retiraron
  juntas.

En los cuatro casos la salida fue **retirar la utilidad, no activarla**: cambiar
el aspecto no estaba en el encargo.

> Antes de migrar un campo, lee su `class` utilidad por utilidad y preguntate
> cuales llegan HOY a la pantalla. Las que no llegan no son sobrantes
> inofensivas: son munición que se dispara en cuanto le quitas de encima a quien
> las estaba ganando.

**b) La que el campo PIDE con motivo y no recibe.** 18 campos del core escribian
`font-mono` —claves de API, tokens, IBAN, NIF, identificadores de formulario,
la URL de un QR— y **no la recibian**, porque `font-sans` de la primitiva se
emite despues. Intencion inerte desde el dia que se migraron.

La trampa es que en el pixel **una familia ignorada y una familia que nunca se
pidio se leen igual**, asi que ninguna medida los distingue. Ese fue exactamente
el punto ciego que dejo pasar esos 18. Si tu modulo escribe `font-mono` —o
cualquier familia— al lado de un campo migrado, **traducelo al eje**; no lo
dejes escrito esperando que llegue.

### Cuando NO migrar

Seis criterios, los seis salidos de campos reales del core y los seis de
**comportamiento, no de etiqueta**. La pregunta comun es siempre la misma:
**¿hay una caja de formulario que unificar?** Si no la hay, la primitiva no
aplica.

1. **Un `select` que ES la insignia de su columna.** El estado de una fila que
   se ve como pastilla de color desplegable —radio de 999 px, ancho minimo,
   versalitas, un fondo por estado—. Migrarlo le pone radio de 6 px, suelo de
   40 px y borde neutro, y rompe la lectura de la columna. Su piel es la de la
   insignia (`ui_badge_classes()`), que es **otra** primitiva.

2. **Un `<select multiple class="hidden">` que solo almacena valores.** No es un
   control: es el ALMACEN que rellena JavaScript desde el buscador visible de al
   lado y que viaja con el formulario. Nunca se ve, no recibe foco, no tiene
   borde que unificar. (El buscador de al lado **si** migra.)

3. **Un campo cuya caja ES el dato.** Una muestra de color de 32x28 px: la
   primitiva fija un suelo de altura de 40 px y solo lo desarma para `choice` y
   `textarea`, asi que `color` crece a 40 y el color visible se deforma —medido:
   la caja de 32x28 a 32x40 y el color visible de 32x28 a 22x30—. **La linea es
   la altura, no el tipo**: una muestra de 80x44 SI migra, porque ya esta por
   encima del suelo. Una muestra mas alta que el suelo puede migrar; una mas
   baja deja de ser una muestra al hacerlo.

4. **Un `<input type="range">`.** No hay variante `range`, y un valor
   desconocido cae a `text`: la primitiva le pondria borde, relleno y ancho
   completo alrededor del carril. Un deslizador no tiene contorno que unificar
   —lo identifican su carril y su pulgar—.

5. **Un buscador sin caja dentro de una cascara que si la tiene.** Un `input`
   con `border: none` y fondo transparente dentro de una pildora que ya trae
   borde, radio, fondo, la lupa a un lado y botones al otro. Medido: 0 px de
   borde y 0 px de relleno por los cuatro lados. Migrarlo mete una segunda caja
   concentrica dentro de la primera.

6. **Un radio o una casilla `sr-only`.** Lo que el usuario ve y pulsa es el
   hermano, que se colorea con `peer-checked:*`; el control es solo el ESTADO.
   `sr-only` lo recorta a 1x1 px, asi que la marca de 18 px y el `accent-color`
   de la primitiva no llegan a verse —y el `accent-color` sustituiria la unica
   pista real de seleccion—. Un radio **con** caja migra; uno recortado a 1x1 no
   tiene caja que unificar.

Y una regla de proceso que va con esto: cuando decidas no migrar, **escribelo
con su motivo medido**, en el `README.md` del modulo o al lado del campo. Un
campo sin migrar y sin explicacion se vuelve a mirar entero en cada revision, y
alguien acaba migrandolo.

### Que hacer con una hoja de estilo propia

Cuatro salidas, y el criterio no es el parecido de las reglas: es **a quien
sigue sirviendo la hoja**.

1. **Acotar con `:not(.ui-field)`** si la regla todavia viste sujetos NO
   migrados. Asi se apaga sola en cada campo, en el momento exacto en que ese
   campo pasa por la primitiva, y no hay que volver a editarla. Es lo que el
   core hizo con la piel heredada de sus modales: por eso un campo de modulo que
   lleve a la vez `core-pines-modal__input` y `ui_field_classes()` es adopcion
   **real** —la piel heredada se aparta sola—, mientras que el mismo campo bajo
   una hoja propia sin capa y sin acotar seria adopcion **falsa**. La diferencia
   entre los dos casos es el `:not()`, no el parecido de las dos hojas.

2. **Retirar la regla** si se queda sin sujetos. Acotar una regla cuyo unico
   sujeto ya esta migrado deja **una regla muerta**, que la siguiente lectura
   tomara por viva. Si la regla aportaba ademas algo que no es piel —el hueco de
   una lupa, el de un aspa—, ese hueco pasa al marcado: medido antes y despues,
   cambia el origen y no el pixel.

3. **No tocarla, y quitarle la clase a los campos** cuando la clase tiene muchos
   mas sujetos fuera de los campos. `.label-mono` tenia 2.130 sujetos en el core
   y solo 27 eran campos, el 1,3 %: se le quito la clase a esos 27 y la regla
   quedo en pie. Acotarla habria sido pagar la hoja entera por un lote de
   veintisiete.

4. **Repartir: la hoja se queda la CAJA y el core decide el COLOR.** Es la
   salida cuando la regla sigue viva y su geometria no cabe en la escala de la
   primitiva -una capsula con ancho minimo, un contador con alto fijo-. Se le
   quitan a la regla `background`, `color` y `border-color`, y el elemento pide
   el color con `ui_badge_skin_classes()`. La seccion siguiente lo detalla.

**Y por encima de las cuatro: mide antes de creerte el nombre de una clase.** En
esta serie una clase que se llamaba como si vistiera el control resulto no
decidir **ni una sola propiedad** donde se usaba: perdia el alto, el borde, el
radio y el fondo contra una regla de modal ya acotada, y el relleno contra otra.
Era una clase muerta. Y dos veces mas el encargo daba una hoja por "bloqueante"
y la medida dijo que no decidia ni borde ni radio, porque la regla global del
tema ya se los imponia con `!important`. **El nombre de una clase no es una
medida.**

### Cuando la caja ya existe: `ui_badge_skin_classes()`

`ui_badge_classes()` devuelve piel **y** geometria: relleno, radio, cuerpo de
letra y versalitas. Sirve cuando la insignia es nueva o cuando su caja cabe en
una de las cuatro tallas.

No sirve cuando el modulo ya tiene su propia caja y moverla seria un cambio
visible que nadie pidio: una capsula con un ancho minimo que sostiene el ancho
de una columna, un contador con alto fijo, una pastilla de 152 px. Para eso
esta el accesor de piel suelta: devuelve **solo** las tres clases de color del
tono, y la caja se queda donde estaba.

```php
<!-- la hoja del modulo decide la caja; el color lo decide el core -->
<span class="mi-modulo-chip <?php echo s(ui_badge_skin_classes('neutral', 'soft')); ?>">
    <?php echo s($estado); ?>
</span>
```

```css
/* Solo geometria. Ni background, ni color, ni border-color. */
.mi-modulo-chip { display: inline-flex; border-radius: 999px; padding: 2px 8px; font-size: 10px; }
```

**El reparto no es una preferencia de estilo, es una regla de cascada.** Una
hoja escrita dentro de una vista NO ESTA EN NINGUNA CAPA, y una regla sin capa
gana a `@layer components` —donde vive `.ui-field`— y a `@layer utilities`
—donde viven las clases que emiten estas primitivas—. Si esa hoja declara
`background`, `color` o `border-color` sobre el mismo elemento que adopta la
primitiva, el marcado queda adoptado en el fichero y pisado en la pantalla:
adopcion falsa, sin error de consola y sin nada roto que mirar.

El core lo vigila en su propio arbol con
`tests/ui_badge_local_stylesheet_guard_test.php`, que cuenta las pildoras que
pinta una hoja local y falla cuando aparece una nueva. La regla practica para
un modulo es la misma y no necesita guarda: **la hoja del modulo puede decidir
la caja; el color lo decide siempre la primitiva.**

### Como se verifica de verdad

Dos condiciones, y las dos son duras:

**1. La prueba tiene que FALLAR sin el arreglo.** Compruebalo revirtiendo el
cambio y volviendo a medir. En esta serie **once pruebas pasaban —o fallaban—
por el motivo equivocado**, y varias se pusieron rojas **sin ningun defecto**,
que es lo que enseña a ignorar los rojos.

**2. Tiene que medir el RECORRIDO, no la cadena.** Una prueba que afirma una
cadena de clases sigue verde mientras la cadena exista, aunque en pantalla mande
otra cosa. Eso es precisamente lo que la adopcion falsa aprovecha.

Tres de las once, que son las tres formas de equivocarse:

- **Un techo sin suelo.** La prueba anunciaba "el area de descripcion, tres
  filas" y solo afirmaba `alto <= 110`. Al medir de verdad las 36 areas ya
  migradas, **las 36 salian a 38 px —una fila—**, declarasen `rows="1"` o
  `rows="14"`: `field-sizing: content` dejaba inerte el atributo `rows`. Una
  prueba que solo pone techo no puede detectar un colapso, que es exactamente lo
  que habia pasado.
- **Anclada en una cadena literal.** Un contrato afirmaba
  `class="core-pines-modal__input w-full"` para comprobar el motor de un
  `select`. Eso no prueba el motor: prueba una cadena, y la cadena dejo de
  existir en cuanto el campo migro. Paso a mirar los `data-*`, con `class` fuera
  a proposito —si `class` estuviera dentro, no se podria migrar nada—.
- **Comparando medidas contra sitios.** Una prueba exigia una proporcion entre
  campos con borde y sitios medidos. Un sitio sin contorno aporta dos medidas y
  cero con borde, asi que al migrar justamente los campos con borde la
  proporcion se invirtio y la prueba se puso roja **sin ningun defecto**.

Y la regla con la que se arreglaron cuatro de las once, que es la mas util de
todas:
**cuando lo esperado y el marcado discrepan, se hace que lo esperado SIGA AL
MARCADO; no se excepciona el campo.** Exceptuar deja la prueba verde y ciega
justo donde acaba de fallar. Las cuatro veces el arreglo correcto fue derivar lo
esperado de un campo de referencia que lleva exactamente lo que emite la
primitiva, en vez de escribirlo a mano.

Lo minimo exigible en un modulo, sin herramienta de navegador:

- carga la vista antes y despues y **compara la pantalla**. Si no ves diferencia
  donde esperabas una, la migracion probablemente no esta mandando: vuelve a
  "La adopcion falsa";
- si no ves diferencia y **tampoco** esperabas ninguna, sospecha igual. Un
  cambio que no mueve el pixel no hace falta escribirlo: en esta serie se probo
  anadir `rows="3"` a un area, dio el mismo pixel y no se escribio, porque
  habria movido la firma sin mover la pantalla;
- comprueba que **no se ha movido ni un** `name`, `id`, `type`, `required`,
  `pattern`, `min`, `max`, `step`, `accept`, `multiple`, `readonly`, `disabled`,
  `hx-*`, `x-*`, `aria-*`, `data-*` ni el `value` de una `<option>`. La
  primitiva **solo** devuelve una cadena de clases: no toca un solo atributo. Si
  algo mas se ha movido, lo has movido tu y es un error;
- si migras varios campos de golpe, graba antes esa lista de atributos y
  comparala despues. Es la unica forma barata de saber que un formulario sigue
  enviando lo que enviaba.

## Contrato de adopción UIX

Un módulo externo con vistas staff debe documentar en su `README.md` qué familias
UIX consume y qué excepciones mantiene. Usa estos estados:

- `adopted`: consume la primitive o compositor oficial.
- `compatible`: mantiene markup local, pero respeta Theme V2, HTMX y wrappers
  públicos sin duplicar runtime.
- `legacy`: patrón anterior tolerado temporalmente, con deuda explícita.
- `exception`: motor o layout especializado justificado.

Plantilla corta:

```md
### UIX v2

- CoreHero: adopted en `views/panel.php`.
- CoreList: adopted en `views/items.php`; prueba `tools/uix_v2_contract_test.php`.
- Selectores: adopted con `data-core-select`.
- Overlays: adopted con CorePines; sin `window.confirm()`.
- Estados: compatible con Theme V2/CoreStates.
- Excepciones: FullCalendar se mantiene como motor especializado.
```

Excepciones típicas válidas: FullCalendar, Tabulator, mapas, drag and drop,
canvas y editores visuales. Siguen siendo locales sólo si cargan assets por
contrato, sobreviven a swaps HTMX y no reemplazan una primitive core existente.

## Regla de montaje

Preferencias:

- botones, campos, insignias y seleccionados: `ui_button_classes()`,
  `ui_field_classes()` / `ui_field_label_classes()` / `ui_field_help_classes()`,
  `ui_badge_classes()` / `ui_badge_state_classes()` y `ui_selectable_classes()`;
- campo o acción describibles con datos: `views/partials/core_form_field.php` y
  `views/partials/core_action.php`;
- cabecera de superficie: `views/partials/module_hero.php` para vistas staff convencionales;
- selectores enriquecidos: `window.CoreSelect`; relaciones remotas con cliente/prospecto: `window.CoreEntitySelect`
- máscaras y saneado: `window.CoreMask`
- edición rica: `window.CoreRichEditor`
- tag inputs: `window.CoreTagify`
- charts: `window.CRMECharts`
- iconos: `window.CoreIcons`
- feedback UI: `window.CorePines`
- copia al portapapeles: `window.CorePines.copyText({ value, successMessage, errorMessage })`
- uploads: `window.CoreFilePond`
- motion: `window.CoreMotion`
- transiciones de lista: `window.CoreAutoAnimate`
- paneles divididos: `window.CoreSplit`
- QR: `window.CoreQr`

### Hero de módulo

Las vistas que aparecen en el menú deben montar la cabecera común del core en lugar de
crear un título, descripción y barra de acciones paralelos. El parcial espera:

```php
<?php
$moduleHeroKey = 'default';
$moduleHeroTitle = 'Título de la vista';
$moduleHeroDescription = 'Descripción breve y operativa.';
$moduleHeroActionsHtml = '';
include __DIR__ . '/../../../views/partials/module_hero.php';
?>
```

El título debe proceder del contexto de la vista o del manifiesto y la superficie no
debe repetir después un `h1`/`h2` equivalente. Se conservan cabeceras locales únicamente
en shells de pantalla completa —por ejemplo chat, el editor de Store Builder o editores visuales— cuando el hero
estándar consumiría viewport o rompería el layout del canvas.

Los helpers de cabecera de módulo (`*_page_header` y equivalentes) deben delegar en
este parcial. No se debe montar además un bloque genérico antes o después del helper:
la cabecera compartida es la única dueña del título, descripción y acciones de la
superficie.

## Assets diferibles

Los wrappers anteriores cargan por sí mismos sus vendors cuando el contrato lo permite. Si una vista necesita una API raw, debe esperar `await window.CRMAssetLoader.load('<asset>')`; los nombres válidos se publican en el contrato MCP `module.assets` y actualmente incluyen `editorjs`, `filepond`, `flatpickr`, `imask`, `echarts`, `tabulator`, `fullCalendar`, `gridstack`, `geo`, `qr`, `motion`, `confetti` y `three`. `CoreSelect` usa `<select>` nativo como fuente de verdad y ofrece motor PineUI buscable para catálogos grandes; Tagify y Lucide permanecen globales actualmente. Apache ECharts es el único runtime de gráficas admitido. Que exista una carpeta vendor no convierte una librería en API pública: las entradas `restricted` o `unavailable` del catálogo no se cargan ni se copian a un módulo.

### Three.js compartido

El runtime local de Three.js vive en `assets/vendor/three/` y se registra como
asset diferible `three`. Tras `await window.CRMAssetLoader.load('three')`, una
superficie consume `await window.CoreThree.load()`; el adaptador devuelve el
runtime ESM y los addons aprobados (`OrbitControls` y `GLTFLoader`) sin
contaminar `window` con clases raw. Los módulos pueden mantener renderers de
dominio, pero no deben copiar el vendor ni importar Three.js desde `modules/`.

Para copiar texto desde una vista staff, usar `CorePines.copyText()` antes de
llamar directamente a `navigator.clipboard` o crear un fallback propio. El
módulo aporta el valor y decide si un dato sensible puede copiarse; CorePines
resuelve Clipboard API, fallback y feedback local.

## 1) EditorJS

Uso: edición rica por bloques.

```js
const editor = await window.CoreRichEditor.createEditor({
  holder: 'editor-holder',
  data: {},
  placeholder: 'Escribe...'
});
```

Qué esperar del wrapper:

- normaliza HTML o bloques simples;
- evita payloads inválidos del editor raw;
- está pensado para flujos HTMX y formularios del CRM.

Cuándo usarlo:

- notas estructuradas;
- descripciones largas;
- briefings o contenido editorial ligero.

Cuándo no:

- si solo necesitas un textarea corto;
- si el flujo requiere edición HTML avanzada tipo newsletter, mejor evaluar `GrapesJS` o `tiptap` según caso.

## 2) Tagify

Uso: tags, miembros, emails, selectores multi-valor.

```js
const input = document.querySelector('#members');
const tagify = new window.CoreTagify(input, { enforceWhitelist: false });
```

Buenas prácticas:

- para entidades grandes, no precargar miles de opciones;
- usar búsqueda remota o carga diferida;
- ideal para emails, miembros, representantes, relaciones multi-valor.

No usarlo para:

- un simple select único;
- relaciones binarias tipo "cliente o prospecto" donde primero conviene elegir el tipo y luego buscar.

Patrón recomendado para selector condicional:

- `select[data-core-select]` para escoger contexto;
- campo Tagify a la derecha para buscar la entidad concreta.

## 2.1 Select nativo y PineUI para entidades grandes

Uso: `CoreSelect` conserva el `<select>` nativo para enums y catálogos cortos,
filtros, relaciones simples y dependencias. Para clientes, leads y catálogos
extensos, `data-core-select-engine="pines"` activa el select buscable de
PineUI sobre el mismo nodo. Expone `mount`, `mountAll`,
`remount`, `refresh`, `sync`, `reset`, `getValue`, `getOptions`, `setValue` y
`setOptions` para que los fragmentos HTMX mantengan un contrato único.

Para selección multi-valor con chips se usa `CoreTagify`. Una relación única a
cliente o prospecto usa `CoreEntitySelect`: el módulo declara
`data-core-entity-target="client|prospect"` y `data-core-entity-name`, el
selector consulta el bridge staff del core usando la sesión vigente y el
módulo persiste sólo el ID en su tabla. No precargar clientes/leads, no usar
Bearer/API key en JavaScript y volver a resolver el ID con
`ModuleEntityRelationService` antes de guardar. PineUI queda para selección
única con catálogo local. Al reabrir una edición, el servidor resuelve de
nuevo ese ID autorizado y entrega `data-core-entity-label` y
`data-core-entity-secondary`; nunca se conserva ni se reutiliza un label
persistido.

## 3) FullCalendar

Uso: agenda/planificación de módulo.

```js
const cal = new FullCalendar.Calendar(document.getElementById('cal'), {
  initialView: 'dayGridMonth',
  events: 'router.php?view=mi_modulo_panel&action=feed'
});
cal.render();
```

Buenas prácticas:

- usarlo para agenda visual, no para persistencia de negocio;
- enriquecer `extendedProps` para que el preview o el click tengan contexto;
- si el módulo proyecta fechas al calendario global, documentarlo también en `README.md`.

Si el evento representa trabajo operativo:

- enlazar a la tarea real o a la ficha operativa;
- no resolverlo como evento decorativo sin destino.

## 4) Excalidraw

Uso: pizarra/diagramas visuales.

Integración recomendada: abrir editor core o reutilizar librerías locales según contrato del módulo.

Casos buenos:

- mapas mentales;
- bocetos de flujo;
- diagramas asociados a expedientes o reuniones.

## 5) Apache ECharts

Uso: KPIs y gráficas.

```html
<div
  data-crm-chart="echarts"
  data-chart-config='{"chart":{"type":"line"},"series":[{"name":"Ventas","data":[3,5,4]}],"xaxis":{"categories":["L","M","X"]}}'
></div>
```

Contrato runtime: `window.CRMECharts.autoMount(...)`.

Cuándo usarlo:

- KPIs comerciales;
- evolución temporal;
- comparativas simples;
- tarjetas analíticas ligeras.

Ventaja del wrapper:

- aplica tokens visuales del CRM;
- sanea configuraciones habituales;
- remonta mejor tras swaps HTMX.

## 5.1 ECharts

Uso: gráficas más avanzadas, heatmaps, treemaps o configuraciones menos triviales.

Markup recomendado:

```html
<div
  data-crm-chart="echarts"
  data-chart-config='{"type":"bar","series":[{"name":"Carga","data":[12,8,4]}],"categories":["Alta","Media","Baja"]}'
></div>
```

Contrato runtime:

- `window.CRMECharts`. El markup declarativo solicita ECharts al aproximarse al viewport; si se usa `window.echarts` raw, esperar antes `CRMAssetLoader.load('echarts')`.

Cuándo preferirlo frente a Apex:

- heatmaps;
- treemaps;
- composiciones más custom;
- datasets no axis tradicionales.

## 6) Tailwind

Uso: **maquetación** del módulo —rejilla, separaciones, anchos, orden—. La
**piel** de los controles no es de aquí: sale de las primitivas descritas en
[Primitivas de piel del core](#primitivas-de-piel-del-core-obligatorio-antes-de-escribir-marcado).

- Reutiliza clases utilitarias del shell para la caja, no para el color.
- Nunca matices de la paleta (`bg-emerald-500/10`, `text-red-700`,
  `bg-amber-100`): no siguen el tema. El tono se pide por nombre semántico a
  `ui_badge_classes()`.
- Nunca una clase compuesta por interpolación (`'bg-' . $tono`): Tailwind no la
  extrae y el elemento se queda sin estilo, sin ningún error.

Regla:

- preservar el lenguaje visual del CRM;
- no montar mini design systems paralelos dentro del módulo.

## 7) List.js

Uso: búsquedas y listas filtrables locales.

```js
const list = new List('users-list', { valueNames: ['name', 'email'] });
```

## 8) Alpine.js

Uso: estado UI ligero dentro de fragmentos.

```html
<div x-data="{ open:false }">
  <button @click="open=!open">Toggle</button>
  <div x-show="open">...</div>
</div>
```

Ideal para:

- modales ligeros;
- filtros;
- toggles;
- pequeños estados de formulario.

No ideal para:

- árboles de estado enormes;
- builders complejos con mucha lógica transversal.

### Fábricas declaradas por el propio fragmento

Este patrón está soportado y es el normal aquí:

```html
<div x-data="miUI()"> … </div>
<script data-fragment-script="mi-vista">window.miUI = function () { return { … }; };</script>
```

Trae una carrera dentro, y conviene conocerla: el shell inserta el HTML del
fragmento y ejecuta sus `<script>` **después**, así que Alpine puede haber
evaluado `miUI()` cuando `window.miUI` todavía no existe. Alpine anota un
`ReferenceError`, se queda con un objeto vacío y a partir de ahí **todas** las
expresiones de esa vista fallan igual. En consola verás el primer nombre por
orden de DOM (`enviando is not defined`), que no es la causa; en pantalla verás
botones y modales muertos y formularios que «no hacen nada».

**No hay que hacer nada.** El core lo repara solo después de cada swap
(`assets/js/core-alpine-swap-teardown.js` y, para esto,
`assets/js/core-alpine-fragment-components.js`). Si quieres adelantarte —o tu
vista no llega por HTMX— llama a `window.crmAlpineFactory('miUI', fabrica)`
después de definirla. No hace falta `x-ignore` ni una función de reparación
propia.

### Lo que un módulo NO debe hacer

| Nunca | Por qué, y qué usar |
| --- | --- |
| `htmx.config.*` | Es configuración **global** de la aplicación. La decide el core en `admin.php`. Cuatro módulos pusieron cada uno su `refreshOnHistoryMiss` y el core acabó teniéndolo cuatro veces. |
| Un `htmx:beforeSwap` propio que haga `Alpine.destroyTree()` | Ya lo hace el core, una sola vez y bien. Dos copias destruían además **el objetivo** del swap, y en un swap `innerHTML` el objetivo sobrevive: destruirlo mata un componente que nadie va a volver a montar. Así se quedó el lateral del CRM sin abrir durante toda una sesión. |
| Comillas dobles dentro de un atributo Alpine | La primera cierra el atributo y Alpine recibe un trozo suelto. Vale también para un comentario dentro de `x-data="{ … }"`. Usa `«»` o comillas simples. |
| Un listener global en `document`/`window` para algo de tu vista | Ámbito a tu raíz, e idempotente: tu fragmento se vuelve a montar en cada swap. |

Las dos primeras las vigila `composer guard:modulos` (trinquete
`tests/module_global_hooks_ratchet_test.php`). La tercera, y cualquier otro
JavaScript que no compile, los vigila
`tests/module_fragment_javascript_guard_test.js`: compila de verdad, con un
parser, todo el JavaScript y todas las expresiones Alpine que emiten los
módulos. Un `php -l` limpio no dice nada sobre el JavaScript que el fichero
publica.

## 9) Leaflet

Uso: mapas/geoposición. Leaflet no pertenece a la carga global de la shell: la vista que lo necesite debe declarar `core.geo.leaflet` en su manifiesto y solicitar el paquete `geo` antes de crear el mapa.

```js
async function mountMap(node) {
  await window.CRMAssetLoader.load('geo');
  const mapApi = window.CoreGeoMap.create(node, {
    center: { lat: 40.4168, lng: -3.7038 },
    zoom: 12
  });
  mapApi.setPoints([{ id: 'office', lat: 40.4168, lng: -3.7038, title: 'Oficina' }]);
}
```

No asumir `window.L` ni `window.CoreGeoMap` disponibles al inicio; el loader deduplica solicitudes simultáneas y carga estilos, Leaflet y el wrapper en orden.

## 10) Gridstack.js

Uso: layouts drag/drop tipo tiles.

```js
await window.CRMAssetLoader.load('gridstack');
const grid = window.GridStack.init({ float: true }, '#my-grid');
grid.addWidget('<div class="grid-stack-item"><div class="grid-stack-item-content">Widget</div></div>');
```

Uso recomendado:

- dashboards modulares;
- paneles configurables;
- tiles reordenables en vistas analíticas.

## 11) Rete.js

Uso: builders visuales tipo nodos/flujo en módulos avanzados.

Regla: mantener el builder dentro del módulo y persistir datos por acciones del módulo.

Si el caso es más simple, evaluar antes `drawflow` o una UI de reglas tradicional.

## 12) core-qr

Uso: generar/leer QR usando runtime del core.

```js
const canvas = document.getElementById('qr');
if (window.CoreQr && canvas) {
  window.CoreQr.renderToCanvas(canvas, 'CLIENT:123', { width: 220 });
}
```

Uso típico:

- fichas rápidas;
- accesos a expediente;
- check-in;
- identificadores visuales.

## 13) Tabulator

Uso: tablas avanzadas (edición, filtro, paginación cliente).

```js
const table = new Tabulator('#items', {
  data: [],
  layout: 'fitColumns',
  columns: [{ title: 'Nombre', field: 'name' }]
});
```

Cuándo usarlo:

- tablas densas con mucha columna;
- edición inline;
- filtros cliente;
- exportaciones o vistas operativas.

Cuándo no:

- listados pequeños que ya resuelve el table toolbar del CRM.

## 13.1 List.js

Uso: filtros ligeros en listas locales sin peso de grid completa.

```js
const list = new List('users-list', { valueNames: ['name', 'email'] });
```

Preferirlo para:

- catálogos simples;
- listas de tarjetas;
- resultados de un panel lateral.

## 14) AutoAnimate (local)

Uso: transiciones automáticas en inserción/eliminación de nodos (ideal con HTMX).

```html
<div data-auto-animate="1">
  <!-- lista dinámica -->
</div>
```

Contrato runtime: `window.CoreAutoAnimate` (auto-mount en carga y `htmx:afterSwap`).

## 15) Motion One (local)

Uso: micro-interacciones de botones y entradas de bloques.

```html
<button data-motion-pop="1">Guardar</button>
<section data-motion-reveal="1">...</section>
```

Contrato runtime: `window.CoreMotion`; el wrapper solicita Motion al usarlo.

## 16) canvas-confetti (local)

Uso: feedback visual atómico en hitos (ganado/conversión/cierre).

```js
if (window.CoreConfetti) {
  window.CoreConfetti.success();
}
```

Alternativa desacoplada:

```js
document.dispatchEvent(new CustomEvent('crm:celebrate'));
```

Contrato runtime: `window.CoreConfetti`; el wrapper solicita canvas-confetti al usarlo.

Uso correcto:

- cierres de hito;
- conversión comercial;
- éxito excepcional.

No usarlo:

- en cada guardado rutinario;
- en flujos administrativos de alto volumen.

## 17) Lucide Icons (autoalojado)

Uso: iconografía moderna SaaS con runtime local del core.

En HTML de módulo (sin CDN):

```php
<i <?php echo core_icon_attrs('calendar', 'w-5 h-5 text-secondary'); ?>></i>
```

También puedes escribir atributos manuales:

```html
<i data-core-icon="calendar" class="w-5 h-5 text-secondary"></i>
```

Contrato runtime:
- `window.CoreIcons.mount(root?)` (auto-mount en `DOMContentLoaded` y `htmx:afterSwap`)
- Script local: `assets/vendor/lucide/lucide.min.js`
- Wrapper local: `assets/js/core-icons.js`

## 18) PineUI / CorePines

El catálogo completo, sus 42 elementos oficiales, cinco plantillas auxiliares,
equivalencias con otros wrappers y gaps de implementación viven en
`PROMPTS/arquitectura/CONTRATO_CORE_PINES.md`. Consultarlo antes de crear una
interacción vanilla o copiar un snippet de Pines.

Uso actual: select buscable, toasts, tooltips, hover cards, rating, modal, slideover, context menu, tabs
y feedback ligero alineado con el CRM. El contrato CorePines adapta PineUI al
shell, Theme V2, HTMX, permisos y accesibilidad del CRM; no se carga Pines
completo ni se usan CDN.

Contrato runtime:

- `window.CorePines.toast(...)`
- `window.CorePines.mountSelect(root)` para `CoreSelect` PineUI
- Modal declarativo vía `data-core-pines-modal-root="1"` y `window.CorePines.openModal(...)` / `closeModal(...)`
- tooltips y hover cards vía atributos `data-core-pines-*`
- Tabs vía `data-core-pines-tabs="1"`, `data-core-pines-tab-trigger="1"` y `data-core-pines-tabs-panel="1"`
- rating vía `data-pines-rating-group="1"` y `data-star-value`
- context menu y slideover vía `window.CorePines.openContextMenu(...)` y `window.CorePines.openSlideover(...)`

Ejemplo toast:

```js
if (window.CorePines) {
  window.CorePines.toast({ type: 'success', message: 'Expediente guardado.' });
}
```

Ejemplo tooltip:

```html
<button
  data-core-pines-tooltip="1"
  data-tooltip-content="Solo lo verás tú salvo que añadas participantes internos"
  data-tooltip-placement="top"
>
  ?
</button>
```

Regla:

- si el shell ya ofrece tooltip, hover card o toast, no reinventarlos.
- para navegación entre vistas relacionadas, usar tabs CorePines con enlaces HTMX; para contenido local, usar botones con `aria-controls` y las clases `core-pines-tabs`, `core-pines-tabs__list`, `core-pines-tabs__trigger` y `core-pines-tabs__panel`. El consumidor no fija colores activos y puede componer `grid`/`flex`: CorePines mantiene en `display:none` cualquier panel marcado `hidden`.
- para selects, fechas, tablas/listados y uploads, usar `CoreSelect`, `CoreDatepicker`, `CoreList`/`core_table_*` y `CoreFilePond`; no duplicar sus variantes Pines raw.

## 19) FilePond

Uso: subida de archivos e imágenes con UX cuidada.

Markup recomendado:

```html
<input
  type="file"
  data-core-filepond
  data-core-filepond-multiple="1"
  data-core-filepond-max-files="5"
  data-core-filepond-accepted-file-types="image/png,image/jpeg,application/pdf"
>
```

Contrato runtime:

- `window.CoreFilePond.mount(root?)`
- eventos `core:filepond:*`

El wrapper solicita FilePond y sus estilos al montar; no usar `window.FilePond` raw sin `CRMAssetLoader.load('filepond')`.

Preferirlo para:

- adjuntos de expediente;
- galerías;
- documentación operativa.

## 20) IMask y saneado de inputs

Uso: máscaras ligeras y normalización.

Markup recomendado:

```html
<input data-core-mask="dni_nie">
<input data-core-mask="phone_es">
<input data-core-mask="postal_es">
<input data-core-mask="email_sanitize">
```

Contrato runtime:

- `window.CoreMask.mount(root?)`

El wrapper solicita IMask cuando existe un campo declarativo; no asumir `window.IMask` global.

## 21) split.js

Uso: paneles redimensionables.

```js
if (window.CoreSplit) {
  window.CoreSplit.init(['#left-panel', '#right-panel'], { sizes: [62, 38] });
}
```

Casos buenos:

- master/detail;
- panel de lista + preview;
- constructores o workspaces.

## 22) Leaflet

Uso: mapas, ubicaciones, rutas simples, geopuntos de cliente/prospecto.

Regla:

- declarar `core.geo.leaflet` y esperar `CRMAssetLoader.load('geo')`; la capacidad no implica una librería global;
- si el valor de negocio es espacial, vincularlo también a cliente/prospecto cuando aplique;
- no usar mapa como decoración vacía.

## 23) cal-heatmap

Uso: actividad por día, densidad temporal, uso o cumplimiento.

Preferirlo para:

- actividad comercial;
- carga de incidencias;
- hábitos o recurrencias operativas.

## 24) signature_pad

Uso: capturas de firma en procesos controlados del módulo.

Regla:

- persistir imagen o vector en una entidad documentada;
- si tiene valor contractual, evaluar antes integración con contratos o flujos de firma del CRM.

## 25) Elfinder

Uso: exploración/selección de archivos si el módulo necesita navegar un almacén documental existente.

Regla:

- no asumir acceso libre a cualquier ruta del servidor;
- documentar claramente desde qué contexto abre y qué selecciona.

## 26) GrapesJS

Uso: composición visual de piezas HTML ricas, plantillas o builders de contenido.

Cuándo sí:

- diseños de plantillas;
- landings o piezas visuales complejas ligadas al módulo.

Cuándo no:

- formularios normales;
- notas;
- contenido editorial breve.

## 27) tiptap

Uso: edición rica más controlada cuando EditorJS no encaja por modelo documental.

Cuándo sí:

- contenido inline más sofisticado;
- documentos enriquecidos con semántica más cercana a editor tradicional.

Regla:

- elegir entre `EditorJS`, `tiptap` o `GrapesJS` según el tipo de contenido;
- no mezclar tres editores para la misma entidad sin una razón fuerte.

## 28) Alpine + HTMX + wrappers del core

Combinación recomendada para la mayoría de módulos staff:

- HTMX para cargar vistas o refrescar fragmentos;
- Alpine para estado local ligero;
- wrappers `Core*` para selects, uploads, máscaras, tooltips, charts y feedback.

Eso suele bastar para el 80% de los módulos sin añadir frameworks extra.

### Mount `sidebar.main`

Un mount del sidebar es contenido del shell persistente. Su enlace primario
debe conservar siempre este contrato: `href="admin.php?view=…"` como fallback,
`hx-get="router.php?view=…"`, `hx-target="#main-content"`,
`hx-swap="innerHTML"` y `hx-push-url="admin.php?view=…"`. Nunca publicar
`router.php` como `href` o como URL de historial: un refresco debe reconstruir
el shell completo, no mostrar un fragmento aislado.

Un mount no inserta `<script>` ni listeners globales, no altera `htmx.config`
y no repara Alpine por su cuenta. La inicialización de fragmentos pertenece al
runtime core; una fábrica Alpine que necesite registrarse usa
`window.crmAlpineFactory(nombre, fábrica)`.

## Patrón universal HTMX-safe

```html
<script data-fragment-script="mi-modulo-stack-init">
(function () {
  const root = document.getElementById('mi-modulo-root');
  if (!root || root.dataset.initialized === '1') return;
  root.dataset.initialized = '1';
  // init librerias aqui
})();
</script>
```
