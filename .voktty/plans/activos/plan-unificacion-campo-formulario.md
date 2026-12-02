# Unificacion del campo de formulario

Estado: propuesto 2026-09-08, no iniciado.
Origen: reporte del usuario con capturas — *"cada input tiene bordes internos
azules, hace que cubra mucho espacio y se pierda el foco real"*, *"modales con
campos sobredimensionados al nivel que hay scroll porque no cabe todo en la
vista"*, *"muy grande todo"*.

Es la ultima primitiva sin unificar del core y la que mas se toca. La serie de
2026-09-07/08 dejo insignia, boton, estado seleccionado, pista y pestanas con un
solo origen y guardas; el campo se quedo fuera.

## La medida, que cambia el planteamiento

```
core_form_field.php ......  6 usos en 1 fichero
campos visibles a mano ... 1.083 en 58 ficheros
```

Cabezas: `prospectos` 82, `configuracion_triggers` 67, `configuracion_api` 63,
`tareas` 62, `propuestas_presupuestos` 60, `clientes/lista` 50,
`configuracion_general` 49, `booking_panel` 46.

**No es una migracion a medias: es una primitiva que nunca se adopto.** Y el
motivo es de forma, no de calidad.

## Por que no se adopto, y que hacer al respecto

`views/partials/core_form_field.php` es un **partial declarativo**: recibe un
array y emite el campo entero. Adoptarlo obliga a **reescribir el marcado** de
cada campo. Con 1.083 campos, eso explica sus 6 usos.

El precedente esta medido en esta misma serie. `6a68f12` documento por que
CoreAction tenia 15 usos y `ui_button_classes()` 574: **una funcion que devuelve
una cadena de clases se aplica a marcado que YA existe; un partial declarativo
exige reescribirlo.** La conclusion de aquel lote —la primitiva manda sobre la
piel, la fachada declarativa delega en ella— es la que aplica aqui.

Direccion propuesta:

1. **`ui_field_classes()`** en `helpers.php`, siguiendo la forma de
   `ui_button_classes()`: variantes y tamanos, clases **literales** (compuestas
   por interpolacion Tailwind no las extrae y el campo se queda sin estilo, sin
   error), color desde los tokens del tema y nunca matices de la paleta.
2. **`core_form_field.php` conserva lo suyo** —etiqueta, estado de error, texto
   de ayuda, `for`/`id`, `required`, escapado— y **delega la piel** en la
   primitiva, como hizo CoreAction.
3. Migracion por lotes con guarda de trinquete: la guarda registra los sitios
   pendientes con fichero y linea, pasa mientras el conjunto no crezca, y falla
   en cuanto aparezca uno nuevo. Asi la guarda queda verde sin esconder deuda.

## Los tres defectos concretos que hay que corregir

**1. El borde azul no es foco, es permanente.** El usuario lo diagnostico bien:
si todos los campos estan resaltados, ninguno lo esta. El borde en reposo debe
ser neutro de 1px y el color aparecer **solo al enfocar**.

Ojo: el borde de campo mide hoy **1.54:1** contra la tarjeta blanca, por debajo
del 3:1 que WCAG 1.4.11 exige al contorno de un componente — y **el borde es el
unico identificador del control**. Es vinculante, no decorativo.

**2. La altura.** Los campos superan los 55px; la referencia moderna ronda los 40.
Con ocho campos son ~120px de mas, que es lo que provoca el scroll del modal.

**3. El area de descripcion** ocupa 270px vacios. Tres filas y que crezca.

Y una cuarta que el usuario no menciono pero suma: las etiquetas son versalitas
monoespaciadas con interletraje (`TITULO`, `DESCRIPCION`); en texto normal en
negrita se leen antes y ocupan menos. **El barrido de mayusculas es otro lote**
—el usuario lo separo expresamente—, pero la etiqueta del campo entra aqui porque
la emite la primitiva.

## Lo que este lote NO puede romper

Es la superficie mas facil de romper del proyecto y hay urgencia por publicar:

- **`name` de cada campo**, o el formulario deja de enviar lo que envia hoy.
- `id` y `for`, o se rompe la etiqueta accesible y el JS que selecciona por id.
- `required`, `type`, `pattern`, `min`, `max`, `step`, `accept`, `multiple`.
- Atributos HTMX (`hx-*`), de Alpine (`x-model`, `@input`) y `data-*`.
- Los ganchos de CoreSelect (`data-core-select`) y CoreFilePond.
- El orden del DOM: mover un campo cambia el orden de tabulacion.

## Verificacion exigible

Las pruebas de cadena no valen. En esta serie fallaron cuatro lotes con los
contratos en verde y la pantalla rota, y una prueba llego a **afirmar el fallo
como si fuera el contrato**.

- **Que el modal quepa**: medir en Chromium que el alto del contenido no supera
  el del viewport a una altura de ventana realista, con el modal de nueva tarea
  como caso. Que falle sin el arreglo.
- **Que el foco se vea y solo al enfocar**: medir el color del borde en reposo y
  con foco, y que el contraste en reposo supere 3:1.
- **Que el formulario siga enviando lo mismo**: comparar el conjunto de pares
  `name`/`value` del formulario renderizado antes y despues. Byte a byte.
- Guarda que demuestre, **contra HEAD y antes de migrar**, que ve todos los
  campos escritos a mano.

## Plan por lotes

**Lote 1 — la primitiva y el piloto.** `ui_field_classes()`, `core_form_field`
delegando, y migracion del modal de nueva tarea de `views/tareas.php` (62 campos
en el fichero; el modal es un subconjunto). Es el que el usuario reporto, asi que
es el que se mira primero. Guarda con trinquete que registre los 1.083.

**Lote 2 — los modales que no caben.** Buscar los que hoy tienen scroll por
altura y migrarlos. Salida visible e inmediata.

**Lote 3 en adelante — por fichero, de mayor a menor**, vaciando el trinquete.
`prospectos` (82) y `configuracion_triggers` (67) son los dos mayores y los dos
mas arriesgados: van al final, no al principio.

## Siguiente paso exacto

Lote 1. Antes de escribir nada: contar cuantos de los 1.083 campos son de cada
tipo (`input` por `type`, `textarea`, `select`) y cuantas variantes de clase
distintas existen hoy, porque de ahi sale el numero de variantes que la primitiva
tiene que cubrir. Si salen mas de seis o siete, la escala esta mal planteada y hay
que decidir antes de migrar.

## Por que ahora y no despues: los modulos replican el core

El core es la plantilla de la que se copia. Manana empiezan los modulos externos
—talleres, clinicas— que son el producto que se vende, y cada uno copiara lo que
encuentre en el core el dia que se escriba. Lo que hoy es un desorden en 58
ficheros, manana es un desorden en 58 mas 86 paquetes de modulo.

No es una hipotesis: **ya esta pasando, y medido**.

```
vistas de modulo que usan `core_form_field` o `ui_button_classes` ....... 0
```

Cero. Los modulos estan hoy integramente fuera de las primitivas. Y se nota en
cada lote de esta serie:

- La piel heredada de `core-pines-tabs` **no se pudo borrar** en `03daa44`: hubo
  que acotarla con `:not(.ui-selectable)` porque cuatro vistas de modulo la usan.
- Las insignias y botones de `modules/` quedaron fuera de alcance en los diez
  lotes de unificacion, asi que su divergencia sigue intacta.
- Los modulos siguen con la sintaxis heredada de FontAwesome (`fas fa-`) despues
  de que el shell lo retirara.
- Las pestanas que los modulos inyectan en la ficha de cliente entran con su
  propio marcado dentro de la pista de la primitiva.

**Consecuencia para este plan**: no basta con unificar el core. La primitiva tiene
que ser *alcanzable y evidente* para quien escribe un modulo, o cada modulo nuevo
volvera a escribir sus campos a mano — que es exactamente lo que hicieron los 86
existentes.

Tres requisitos que salen de ahi, y que no son opcionales:

1. **`CONTRATO_CORE_FORM.md` tiene que quedar utilizable por un autor de modulo**,
   con el ejemplo minimo de un formulario completo escrito con la primitiva. Hoy
   los contratos existen pero ningun modulo los consume: eso es un sintoma de
   documentacion que no llega, no de autores descuidados.
2. **La guarda debe poder ejecutarse sobre `modules/`**, aunque al principio sea
   en modo informativo. Si la guarda solo mira `views/`, el core queda limpio y el
   producto que se vende no.
3. **No hay plantilla de modulo** (`modules/_plantilla` no existe). Un esqueleto
   con un formulario, una tabla y una cabecera ya escritos con las primitivas vale
   mas que cualquier documento, porque es lo que se copia de verdad.

El orden correcto sigue siendo core primero —una primitiva que aun cambia de forma
no se puede imponer a nadie—, pero el core deja de ser el objetivo final: es la
plantilla. Cerrar esto antes de que empiecen los modulos externos evita replicar el
desorden 86 veces.

## Anexo: densidad global y puntos de corte (no prioritario, 2026-09-09)

Reportado por el usuario tras revisar en su pantalla: **el CRM no cabe a 1280 px
CSS**. Las rejillas principales apilan a una columna y se colocan bien solo al
alejar el zoom al 80%.

Medido: **37 vistas dependen de `xl` (1280 px) para su rejilla principal y solo
12 usan `lg`**. Todas se degradan en el mismo pixel. Y 1280 no es un caso raro:
es la resolucion CSS de la mayoria de portatiles de 13-14 pulgadas y de
cualquier 1920 al 150% de escalado de Windows — es decir, **la pantalla del
cliente de oficina al que apunta el plan del cliente de escritorio**.

Dos trabajos distintos, ninguno prioritario ahora:

1. **Escalonar los puntos de corte** en vez de todo-o-nada: en el tablero, dos
   columnas a `md`, tres a `lg`, cuatro a `xl`; en las fichas, panel lateral y
   cuerpo a partir de `lg`. No es cambiar el diseno, es que el que ya existe
   empiece antes. La prueba debe medir a 1024, 1280 y 1440 y exigir mas de una
   columna a 1280, o vuelve en un mes.
2. **Densidad global ajustable** por el usuario: un control de tamano general
   -compacto / normal / amplio- que escale espaciado y tipografia. El sistema ya
   tiene por donde: Theme V2 emite `data-ds-density` y los tokens de altura ya
   estan centralizados en las primitivas de boton, campo y pestana. Es
   precisamente lo que la unificacion de esta semana hace posible: antes habria
   exigido tocar cientos de marcados.


## Los 39 del constructor de disparadores: medido, y la decision es de producto

Medido 2026-09-10 en Chromium con las hojas reales, la ascendencia real y una
instancia VIVA de Drawflow. **No se toco ningun fichero.**

**Las dos geometrias difieren en exactamente dos propiedades: relleno y cuerpo.**

                          `.df-node .box`    `.vb-simple-fields`
      relleno             8/8/8/8            10/12/10/12
      cuerpo              12 px              14 px
      alto input          38                 43
      borde/radio/fondo   identicos -salen del tema, no de las hojas de la vista-

**El nodo NO puede usar la primitiva sin mover la pantalla**, y esto responde a
la pregunta de si habia "una geometria y una excepcion historica": hay dos. La
primitiva tiene dos escalones -`md` 40/14 y `sm` 32/12- y **el nodo corre a
38/12: no coincide con ninguno.**

Con la hoja acotada, o sea con adopcion de verdad:

      md   nodos +2/+6/+10/+126 px    conectores +1/+3/+5/+63
      sm   nodos -6/-18/-30/-74 px    conectores -3/-9/-15/-37

Los conectores no se desprenden -Drawflow recalcula el trazado del DOM- pero la
caja y el flujo entero se desplazan.

**Parametrizar es la forma correcta y es barata** -tres llamadores-, pero
entrega un cambio real **que ninguna prueba de la suite puede ver**: el detector
solo da por adoptado un campo cuyo `class` LITERAL lleve la primitiva, y una piel
que viaja en un argumento de JavaScript le es invisible. Las tres salidas para
hacerla visible se probaron y se descartan: la isla literal en cada etiqueta
convierte el nodo en adopcion falsa y el test de geometria lo caza; el pegamento
de cadena deja las dos escenas leyendo `class=""` y el test CIEGO al cambio
entero -seria la duodecima prueba en verde por el motivo equivocado-; y la
fabrica de etiquetas baja el trinquete honestamente pero invalida la instantanea
de firma -65 de sus 221 lineas son esos literales- y regrabarla es la tautologia
que la paridad existe para impedir.

**La decision que quedaba era de producto y la tomo el usuario el 2026-09-19:
ninguna de las dos.** Se anade un TERCER ESCALON a la escala, `node`, que
reproduce 38/12 exacto -`px-2 py-2 text-xs` mas
`.ui-field--node { --ds-component-input-height: 2.375rem }`-. El lienzo no se
mueve un pixel y los 39 campos adoptan la primitiva de verdad.

Lo que cambia al migrarlos no es la caja, es el ORIGEN DEL COLOR: el borde
dejaba de ser `rgba(85,97,118,.2)` y el fondo `#f7f9fc`, los dos escritos en la
hoja de la vista, para salir de los tokens del tema. El nodo sigue por fin al
modo oscuro y a los temas publicados.

Y la objecion de visibilidad tambien se disuelve, aunque no por el escalon: las
39 etiquetas viven dentro de plantillas de JavaScript, y desde el lote del
puente -`ui_guard_field_bridge_keys()`- el detector SI ve una piel que viaja
como dato JSON publicado desde la propia vista. Es la cuarta salida, la que no
existia cuando se midieron las tres que se descartaron: no hay literal dentro
del `<script>`, no hay pegamento de cadena y la instantanea de firma no se
toca, porque el `class` no formaba parte de ella.

### Estado de cierre de la serie

Trinquete **38**, tras el barrido del 2026-09-19: 31 declarados por
comportamiento + 3 de la fachada que delega + 2 del ejemplo publicado por MCP +
1 de `router.php` + 1 del ZIP que CoreFilePond sustituye. Los 39 del
constructor de disparadores y los 26 de `views/modulos.php` ya no estan: los
primeros con el escalon `node`, los segundos migrados y los siete que les
quedaban resueltos al retirar la hoja de `admin.php`.

Ese 1 es `router.php:530`: la pagina de suscripcion al calendario que el router
imprime el mismo, un documento aparte que no enlaza ninguna hoja de la aplicacion
y escribe su propio `input{padding:10px;border:1px solid #d1d5db}`. **La
primitiva no puede llegar porque no es el documento del CRM.**

Fuera de lo declarado y de `views/modulos.php`, **no queda ningun campo del core
cuya piel decida algo que no sea la primitiva.**
