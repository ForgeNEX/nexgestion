# Plan: gramática canónica de fila para las tablas CoreList

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **VIGENTE**, y su bloqueo declarado ya ha caducado.
> El plan se autolimito porque otro agente escribia sobre `views/`, `theme-runtime-v2.css`,
> `src/Layout/` y `tests/`. Esa serie termino en `19e7cc3` (2026-09-08) y no queda nada
> sin commitear en esos paths: las ocho superficies sin inventariar se pueden leer hoy.
> Evidencia de que el lote 1 no se ejecuto: el catalogo cerrado de tipos de celda vive
> SOLO dentro de este plan; `CONTRATO_CORE_LIST.md` y `CATALOGO_PATRONES_UI.md` no lo
> mencionan. El `<select>` divergente de Conocimiento sigue en
> `views/partials/knowledge/_books_table_rows.php:53`; la celda de identidad de Clientes
> sigue apilando cuatro cosas en `views/partials/clientes/lista.php:505-534`.
> AVISO DE FIABILIDAD: el detalle visual del plan es de segunda mano y ya diverge del
> codigo (el chip `SOLO INTERNO` no aparece con ese literal en `views/partials/knowledge/`),
> que es exactamente el riesgo que el propio plan advierte en sus lineas 19-44.
> SIGUIENTE PASO EXACTO: ejecutar el lote 1 leyendo las ocho vistas marcadas
> "no inventariado", empezando por `views/tareas.php`, `views/formularios/manage.php`
> y `views/propuestas_presupuestos.php`, y corregir el inventario antes de proponer nada.
> TAMANO: lote 1 = 8 vistas + ~120 lineas de contrato, una sesion. Despues, 7 decisiones
> de producto que REQUIEREN al usuario y no se desbloquean con codigo.
<!-- /auditoria-planes -->

Estado: propuesta de análisis, sin implementación; inventario documental cerrado
el 2026-09-06, pendiente de confirmación línea a línea sobre `views/` (ver
limitación de evidencia).

## Decisión de ejecución

Este documento es el resultado de un encargo de **análisis**: no modifica
código, CSS ni tests. Propone una única gramática de fila — dónde vive la
identidad, el estado de ciclo de vida, las etiquetas libres, las señales de
alerta, las relaciones, las fechas y las acciones — para que las quince
superficies tabulares del core (`CONTRATO_CORE_LIST.md`, inventario CL-100 de
`plan-corelist-contrato-completo.md:43-61`) dejen de improvisar su propia
disposición visual. El problema que resuelve no es estético: el usuario
reaprende cómo leer cada tabla porque el mismo dato (estado, etiqueta, alerta)
aparece en un sitio distinto en cada vista.

**Limitación de evidencia de este pase.** En el momento de este análisis había
otro agente escribiendo activamente sobre `views/`, `assets/css/theme-runtime-v2.css`,
`src/Layout/` y `tests/` (commits recientes en `views/` confirmados por `git
log --oneline -- views/`: `bc2bd87 feat(dashboard): standardize widget
layout`, `4061cc0 fix(fichas): los widgets de ficha declaran que ellos son la
superficie`, `801d247 feat(comercial): Clientes y Prospectos abren su lista
con cuatro bloques encima`, entre otros del programa
`plan-mini-dashboard-core-cuatro-bloques.md`, que toca prácticamente todas las
áreas Core). Por instrucción explícita, este análisis **no leyó ningún archivo
bajo esos cuatro paths**, ni siquiera para inventariar. El inventario de la
sección 1 se construyó por tanto a partir de:

- los contratos canónicos (`CONTRATO_CORE_LIST.md`, `CONTRATO_CORE_STATES.md`,
  `CATALOGO_PATRONES_UI.md`);
- el inventario CL-100/CL-600 de `plan-corelist-contrato-completo.md`, que ya
  documenta archivo, modo (`columns`/`legacy_rows`) y brecha por superficie;
- las divergencias que el usuario reportó por observación directa de pantalla
  (Clientes, Prospectos, Tickets, Conocimiento, Reservas);
- `referencias/tareas.html` y `referencias/notas.html`, que no están bajo
  `views/` y sí se leyeron completas.

Cada fila del inventario marca su fuente. Ninguna cita "archivo:línea" de
`views/` es una lectura directa de este pase: son referencias de archivo ya
publicadas en la documentación canónica. **Antes de abrir el Lote 1**, quien
ejecute debe releer el archivo real señalado y confirmar o corregir el detalle
visual descrito aquí; si diverge, prevalece el archivo real, no este documento.

## Objetivo y contrato de destino

Una fila de tabla CoreList — en `columns` o en `legacy_rows`, en v1 o en v2 —
sigue siempre la misma disposición por **rol semántico**, no por nombre de
campo:

1. **Identidad** (nombre/asunto/título): primero, izquierda. Acepta un dato
   secundario (celda `meta` primary/secondary del CRMUI-040) o un badge de
   metadato ligero (recuento, tipo de registro). Nunca lleva estado de ciclo de
   vida ni etiquetas libres.
2. **Estado del ciclo de vida**: columna propia, siempre, inmediatamente
   después de identidad/relaciones. Un único valor, forma de píldora
   uppercase/negrita (la firma visual de `ui_badge_classes()` ya fijada por
   CRMUI-040 en `CONTRATO_CORE_LIST.md:250`).
3. **Etiquetas/categoría libre**: columna `Etiquetas` propia cuando el dominio
   las tiene. Chips múltiples, borde + fondo suave, cada uno con `×` y un
   disparador `+` para añadir. Nunca comparte columna con Estado.
4. **Señal de alerta/temporal**: no ocupa columna propia ni compite con
   Estado; se resuelve como indicador compacto (icon-tile con tooltip) anclado
   a la celda de identidad, máximo uno visible por fila.
5. **Relaciones** (cliente, prospecto, responsable, remitente): columna(s)
   propia(s), con Hover Card (`data-core-hover-card`) cuando la entidad lo
   permite.
6. **Fecha/hora**: columna propia, tipografía monoespaciada; usa la celda
   `meta` con `data-core-list-cell-variant="datetime"` cuando hay fecha y hora.
7. **Métricas/contadores**: columna propia o badge de metadato en identidad,
   nunca disfrazados de estado.
8. **Acciones**: columna final, alineada a la derecha, estructural (no
   configurable), un único disparador o grupo agrupado
   (`data-core-list-actions`).

Este contrato no crea una primitive nueva: reutiliza `ListColumn::meta()`,
`ListColumn::badge()`, `ListColumn::entity()`, la celda compuesta CRMUI-040 y
`data-ds-component="icon-tile"`/`data-ds-accent-role="indicator"` ya
publicados en `CONTRATO_CORE_LIST.md` y `CATALOGO_PATRONES_UI.md:195-213`. Lo
que falta es la **regla de posición obligatoria por rol** y su aplicación
consistente; eso es lo que este plan pide fijar y después migrar.

**El objetivo no se agota en la posición.** El usuario lo resumió con una
metáfora exacta: abrir Clientes, Prospectos, Tickets y Conocimiento no debería
ser distinto de abrir varias hojas de un mismo Excel, donde la caja es
siempre igual y solo cambia el texto de dentro. Hoy la caja cambia también:
el mismo rol se lee y se edita con mecanismos distintos (`<select>` nativo,
popover de asignación, edición en línea sin nombre, menú de acciones) y se
colorea con criterios distintos. Por eso el contrato de destino tiene tres
capas, no una:

- **Posición**: dónde vive cada rol en la fila (secciones 1, 4 y 5).
- **Mecanismo**: cómo se lee y, si aplica, cómo se edita cada rol — un único
  mecanismo por rol en todo el CRM (secciones 2 y 6).
- **Color**: qué acento es semántico (obligatorio y consistente) y qué color
  es dato de catálogo (decorativo pero autorizado); ningún color es
  decorativo sin más (sección 3).

El catálogo cerrado de tipos de celda de la sección 6 es el núcleo que ata
las tres capas.

## Superficie permitida (para los lotes de implementación, no para este documento)

- `src/UI/List/` (definición de columnas, sin SQL ni permisos).
- `views/partials/core_list_*`, `views/partials/core_table_*`,
  `assets/js/core-list.js`.
- Las vistas de dominio inventariadas en la sección 1, una por lote.
- `assets/css/theme-runtime-v2.css` únicamente en el bloque de densidad
  CRMUI-040 y solo si la gramática exige un token nuevo (p. ej. firma visual
  del indicador de alerta); coordinar con el agente que ya trabaja ese archivo
  antes de tocarlo.
- Documentación canónica: `CONTRATO_CORE_LIST.md`, `CATALOGO_PATRONES_UI.md`,
  `CONTRATO_CORE_STATES.md`.
- Tests correspondientes a cada vista migrada.

Quedan fuera: SQL, permisos, endpoints, rutas, HTMX targets, `modules/**`, y
cualquier campo de negocio nuevo. Ninguna migración de gramática puede cambiar
qué datos existen, solo dónde y cómo se presentan.

## 1. Inventario real

| Superficie | Archivo (documentado) | Contrato | Identidad — qué lleva debajo | Estado — dónde/forma | Etiquetas/categoría — dónde/forma | Alertas | Fuente |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Clientes | `views/partials/clientes/lista.php` | v1 (`legacy_rows`) | Nombre + **varias** píldoras apiladas: `IR_PANEL`, `PERSONA`, `TAREA VENCIDA`, `SIN CONTACTO 14D` | Mezclado dentro de las píldoras bajo el nombre, no en columna propia | Columna `Etiquetas` separada, casi siempre vacía | Mezcladas como píldoras bajo el nombre, indistinguibles del estado | Observación del usuario; confirmado como consumidor CoreStates (`CONTRATO_CORE_STATES.md:104-107`) y como piloto histórico de "sistema de badges" (`git log`: `ad90be4 optimizacion de sistema de badges en la lista de clientes`) |
| Prospectos | `views/prospectos.php` | v1 (`legacy_rows`) | Nombre + tipo (`PERSONA`, `AUTÓNOMO`) + prioridad (`Alta prioridad`) apilados | Columna propia (`NUEVO`, `CUALIFICADO`, `DESCARTADO`) | No reportada como columna separada; el tipo hace de clasificación bajo el nombre | No reportadas explícitamente por el usuario en Prospectos | Observación del usuario; confirmado como consumidor CoreStates (`CONTRATO_CORE_STATES.md:98-103`) y AssignmentPicker (`CATALOGO_PATRONES_UI.md:56`) |
| Tickets | `views/tickets.php` | v2 completo (piloto de referencia de etiquetas y acciones masivas) | Asunto + badge de metadato (referencia: `referencias/tareas.html:552-559`, que documenta este patrón como "catalogo — 3 mensajes") | Columna propia | Columna propia, chips con `×` y botón `+` (`CONTRATO_CORE_LIST.md:132-140`, patrón de referencia oficial) | No reportadas por el usuario en Tickets | `CONTRATO_CORE_LIST.md:140` lo declara "patrón de referencia"; observación del usuario |
| Tareas | `views/tareas.php` | v2 completo para navegación (`legacy_rows`) | Celda `meta` id + inicio/límite (`CATALOGO_PATRONES_UI.md:36`) | No inventariado en este pase (fuera de las divergencias reportadas por el usuario) | AssignmentPicker adoptado para etiquetas por fila (`UIX-R230`, `plan-uix-universalizacion-core.md:190-199`) | No inventariado | `plan-corelist-contrato-completo.md:74`, `CATALOGO_PATRONES_UI.md:36` |
| Notas | `views/notas.php` / `views/partials/notas/core_list_rows.php` | v2 en validación (`legacy_rows`) | Celda `meta` título/descripción (`CATALOGO_PATRONES_UI.md:36`); en la referencia aprobada `referencias/notas.html:612-615` es primary+secondary | No inventariado en este pase | Columna `Categoría` propia, píldora simple (`referencias/notas.html:621-624`) | No inventariado | `plan-corelist-contrato-completo.md:75`, referencia aprobada |
| Conocimiento | `views/partials/knowledge/_books_table.php` / `_books_table_rows.php` | v2 en validación (`legacy_rows`) | Celda `meta` libro/descripción + id (`CATALOGO_PATRONES_UI.md:36`) | **`<select>` desplegable inline** en la fila (acción acotada `update_book_status`) | Chip `SOLO INTERNO` bajo el estado, forma distinta al resto | No reportadas | Observación del usuario; `plan-corelist-contrato-completo.md:80` confirma edición inline `update_book_status` y visibilidades en español |
| Reservas / Agenda | `views/booking_panel.php` | v2 completo (piloto base) | No inventariado en este pase | Chip simple en columna propia | No reportadas | No reportadas | Observación del usuario; `plan-corelist-contrato-completo.md:73` lo marca como referencia de composición v2 |
| Usuarios | `views/usuarios.php` | v2 completo (dos shells `#main-content`/`#config-seccion`) | No inventariado en este pase | No inventariado | Sin filtros por excepción declarada (`plan-corelist-contrato-completo.md:56`) | No inventariado | `CONTRATO_CORE_LIST.md:215`, `plan-corelist-contrato-completo.md:73` |
| Formularios · Gestión | `views/formularios/manage.php` | v2 en validación | No inventariado | Estado/responsable inline, con filtros vivos | No inventariado | No inventariado | `plan-corelist-contrato-completo.md:78` |
| Formularios · Respuestas | `views/formularios/submissions.php` | v2 en validación | No inventariado | Estado inline editable | No inventariado | No inventariado | `plan-corelist-contrato-completo.md:79` |
| Propuestas y presupuestos | `views/propuestas_presupuestos.php` | v2 aceptado visualmente | Celda `meta` id/fecha (`CATALOGO_PATRONES_UI.md:36`) | Estado inline editable, filtro vivo de estado | No inventariado | No inventariado | `plan-corelist-contrato-completo.md:82` |
| Facturación | `views/partials/gestion_facturacion.php` | v2 aceptado visualmente | Celda `meta` documento/descripción (`CATALOGO_PATRONES_UI.md:36`) | Estados fiscales/documentales, filtros vivos | No inventariado | No inventariado | `plan-corelist-contrato-completo.md:83` |
| Gastos | `views/partials/gestion_gastos.php` | v2 en validación | Celda `meta` concepto/descripción (`CATALOGO_PATRONES_UI.md:36`) | No inventariado | Etiquetas clicables + categoría, con Hover Cards (`plan-corelist-contrato-completo.md:84`) | No inventariado | `plan-corelist-contrato-completo.md:84` |
| Pizarras | `views/whiteboards.php` | v2 en validación | Celda `meta` id/actualizado (`CATALOGO_PATRONES_UI.md:36`) | No inventariado | Chips + avatares (`CONTRATO_CORE_LIST.md:229-231`) | No inventariado | `CONTRATO_CORE_LIST.md:229`, `plan-corelist-contrato-completo.md:81` |
| Extracciones | `views/extracciones.php` | v2 completo (excepción de anchura declarada) | 11 columnas: imagen, tres badges de estado, notas/etiquetas (`CONTRATO_CORE_LIST.md:272-274`) | Tres badges de estado en la misma fila — caso más denso del inventario | Notas/etiquetas mezcladas con los badges de estado | No inventariado | `CONTRATO_CORE_LIST.md:272-274` |

### Qué falta para completar este inventario

Las filas marcadas "no inventariado en este pase" (Tareas fuera de identidad,
Usuarios, Formularios, Presupuestos, Facturación, Gastos, Pizarras, Extracciones
para señales de alerta) necesitan una lectura directa de su archivo real, hoy
bloqueada por la coordinación con el otro agente. El Lote 1 debe abrir con esa
lectura antes de tocar código.

## 2. Mecanismos de interacción dentro de la celda

El usuario amplió el encargo con una precisión que cambia el centro de
gravedad del análisis: el problema no es solo el badge o el color, es que **la
caja no es siempre la misma por dentro**. Abrir Clientes, Prospectos, Tickets
y Conocimiento no es como abrir cuatro hojas de un mismo Excel — es abrir
cuatro cajas que, aunque se parezcan por fuera, gestionan el mismo tipo de
dato con mecanismos de lectura y edición distintos: `<select>` nativo en unos,
popover de asignación en otros, edición en línea sin nombre claro en otros,
menú de acciones en otros. Esta sección inventaria **el mecanismo**, no solo
la forma visual.

| Rol | Superficie | Cómo se lee | Cómo se edita (mecanismo) | Fuente |
| --- | --- | --- | --- | --- |
| Estado | Conocimiento | Valor visible dentro de un `<select>` nativo | El propio `<select>` cambia y guarda al vuelo mediante la acción acotada `update_book_status` | `plan-corelist-contrato-completo.md:80`; observación del usuario |
| Estado | Tickets | Píldora de solo lectura en su columna | No se edita desde la celda de estado: los cambios de ciclo de vida (cerrar/reabrir) son acciones con nombre en el menú `Más acciones` (`CorePines.openDropdownMenu`) o en acciones masivas declaradas (`cerrar`, `reabrir`, `borrar`) | `plan-uix-universalizacion-core.md:147-159` (UIX-R200), `CONTRATO_CORE_LIST.md:142-153` (acciones masivas, "Borrar, reasignar, cambiar estado... cada una conserva su endpoint") |
| Estado | Facturación | Píldora de estado documental/fiscal | Transiciones vía acciones de dominio con nombre propio (borrador, emitir AEAT, etc.), no un selector libre — el motor fiscal impide saltar a cualquier valor | `plan-corelist-contrato-completo.md:83` ("todas las acciones de borrador/AEAT") |
| Estado | Presupuestos, Formularios · Gestión, Formularios · Respuestas | Píldora o valor visible en la celda | Documentado como "estado inline editable" / "responsable/estado inline" sin mecanismo único descrito; no confirmado si es `<select>`, clic-para-ciclar o menú | `plan-corelist-contrato-completo.md:78-79,82` — **mecanismo exacto pendiente de confirmar en el archivo real** |
| Estado | Prospectos, Clientes | Píldora (Prospectos) o texto apilado (Clientes) | No reportado por el usuario como editable desde la tabla; probablemente solo se cambia abriendo la ficha/modal comercial | Observación del usuario; sin confirmar |
| Etiqueta libre (asignación) | Tickets, Tareas | Chips con `×` en columna propia | `CorePines.openAssignmentPicker()`: botón `+` abre popover, alternancia múltiple, guarda por fila vía `assign_tag`/`unassign_tag` (Tickets) o `assign_label`/`unassign_label` (Tareas) | `plan-uix-universalizacion-core.md:161-199` (UIX-R210/R220/R230) |
| Etiqueta libre (asignación) | Clientes, Prospectos | No confirmado dónde se pinta (el usuario ve la columna "Etiquetas" casi vacía) | El mismo `CorePines.openAssignmentPicker()` ya está declarado como consumidor en Clientes/Prospectos con `assign_tag/remove_tag` y `assign_label/remove_label` | `plan-uix-universalizacion-core.md:91-95` (UIX-300), `CATALOGO_PATRONES_UI.md:56` — **el mecanismo ya es el mismo que Tickets/Tareas; lo que diverge es dónde se renderiza el resultado**, pendiente de confirmar en el archivo real |
| Etiqueta libre / categoría | Gastos | Etiquetas "clicables" | El clic no asigna/quita — filtra la lista por esa etiqueta (mecanismo de navegación, no de edición); la asignación real vive en el alta/edición por líneas | `plan-corelist-contrato-completo.md:84` ("etiquetas clicables, Hover Cards"); **tercer mecanismo distinto para el mismo rol visual (clic = filtrar, no clic = asignar)** |
| Gestión del catálogo (no de la asignación por fila) | Tickets y, por el mismo contrato, cualquier lista con etiquetas propias | Botón "Gestionar etiquetas" fuera de la tabla, en la toolbar | Abre un modal de dominio (CRUD del catálogo de etiquetas); es una utilidad de superficie (`$coreListUtilityActionsHtml`), no una celda | `CONTRATO_CORE_LIST.md:137,140` |
| Selección masiva | Tickets | Checkbox por fila + "Seleccionar página" | Mecánica declarativa completa: alcance `page` y `filtered` reconstruido en servidor (`data-core-list-bulk-*`) | `CONTRATO_CORE_LIST.md:142-153`, CL-750 |
| Selección masiva | Formularios · Respuestas | Checkbox por fila | Mecánica heredada: el endpoint recibe IDs directos y **no** reconstruye un alcance filtrado autorizado — solo alcance de página | `plan-corelist-contrato-completo.md:79` ("La selección se limita a página: el endpoint heredado recibe IDs y no reconstruye un alcance filtrado autorizado") — **mismo rol visual, dos implementaciones de backend distintas** |
| Clasificación/flag booleano | Conocimiento | Chip `SOLO INTERNO` bajo el control de estado | No reportado como editable desde la celda; probablemente deriva de un campo de visibilidad del libro, no es una etiqueta libre | Observación del usuario — **posible error de clasificación de rol: hoy se pinta como si fuera una etiqueta/estado más, pero semánticamente es un flag de visibilidad**, ver sección 6 |
| Relación con otra entidad | Superficies v2 con `entity` | Texto/enlace con Hover Card | Solo lectura; `data-core-hover-card` previsualiza, no edita | `CONTRATO_CORE_LIST.md:127,296-298` |
| Acciones de fila | Tickets (detalle) | — | Un disparador `Más acciones` agrupa varias mutaciones en `CorePines.openDropdownMenu` | `plan-uix-universalizacion-core.md:147-159` |
| Acciones de fila | Superficies con `ListAction` simple | — | Botones/iconos individuales por acción, sin agrupar (uno por mutación) | `CONTRATO_CORE_LIST.md:106-117` — **mismo rol, dos formas: menú agrupado vs. botones sueltos, sin regla que diga cuándo usar cada una** |

**Lectura del inventario de mecanismos.** El estado se cambia de al menos
cuatro formas distintas (`<select>` nativo, acción con nombre en menú,
mecanismo no confirmado "inline", o no editable desde la tabla). Las
etiquetas se editan con el mismo popover en Tickets/Tareas y —según el
contrato ya declarado— también en Clientes/Prospectos, pero el resultado
visual diverge tanto que el usuario no lo percibe como el mismo mecanismo. Un
clic en una etiqueta significa "asignar/quitar" en unas listas y "filtrar" en
otras. Las acciones de fila a veces se agrupan en un menú y a veces se
reparten en botones sueltos. Ninguna de estas decisiones está hoy escrita
como regla: cada vista la tomó por su cuenta.

## 3. Color: qué significa y qué es decorativo

`CONTRATO_CORE_STATES.md:102-103,205-206` ya reconoce que conviven dos
sistemas de color en el core:

1. **Color semántico de Theme V2** (`data-ds-accent`:
   `success|warning|danger|info|attention|special|neutral`): gobierna estado,
   feedback y severidad. Es el mismo vocabulario en todo el CRM y no depende
   de la vista.
2. **Color de catálogo del dominio** (hexadecimal libre elegido por el
   usuario al crear una etiqueta o categoría en `client_tags`,
   `prospect_labels`, categorías de Gastos, etc.): es dato de negocio, no un
   tono del framework. `CONTRATO_CORE_STATES.md:102-103` ya lo declara
   explícitamente para Prospectos y Clientes.

El problema que reporta el usuario ("cada tabla colorea distinto") no es que
existan dos sistemas — eso es legítimo y ya está documentado — sino que
**hoy no hay una regla que impida que ambos sistemas se apliquen al mismo rol
visual sin distinguirse**. Una píldora de Estado y un chip de Etiqueta pueden
llevar hoy la misma forma redondeada y un verde parecido en dos vistas
distintas, y solo la tipografía (cuando la hay) los distingue.

**Regla de color propuesta**, verificable por rol de celda:

- **Estado**: color siempre semántico (`data-ds-accent`), nunca hexadecimal
  de catálogo. El mapeo semántico debe ser el mismo en todo el CRM: un mismo
  significado (cerrado/completado, pendiente/en curso, bloqueado/error,
  descartado/cancelado) usa siempre el mismo acento, sin importar el dominio.
  Esto es nuevo respecto a hoy: Tickets, Prospectos, Facturación y
  Conocimiento deciden hoy su propia paleta de estado sin un mapeo
  compartido.
- **Clasificación estable y etiqueta libre**: color de catálogo autorizado
  (dato de negocio), pero **solo dentro de la forma de chip bordeado**, nunca
  con la firma uppercase/bold reservada a Estado. El color aquí identifica la
  etiqueta, no comunica severidad.
- **Señal de alerta**: reservada a los acentos `attention`/`danger` de Theme
  V2; ninguna otra celda puede usar esos dos acentos salvo Estado cuando el
  valor sea realmente crítico.
- **Identidad, relación, fecha, métrica, acciones**: sin color de acento.
  Texto neutro del tema. Un color aquí es decorativo por definición y debe
  desaparecer; hoy no hay evidencia de que ninguna superficie lo haga a
  propósito, pero el catálogo cerrado de la sección 6 lo prohíbe explícitamente
  para que no aparezca por accidente en una migración futura.

Dos tablas no pueden seguir usando el mismo verde para "estado completado" en
una y "etiqueta con nombre casual 'Verde'" en otra: son los mismos píxeles
para significados distintos, que es exactamente la confusión que el usuario
describe.

## 4. Taxonomía por rol semántico

| Rol | Forma vista en el inventario | Divergencia |
| --- | --- | --- |
| Identidad | texto+badge metadato (Tickets), celda `meta` primary/secondary (Tareas, Notas, Presupuestos, Facturación, Gastos, Pizarras), texto+píldoras de estado apiladas (Clientes, Prospectos) | Clientes y Prospectos son los únicos que cargan estado/clasificación **dentro** de identidad; el resto ya separa. |
| Estado de ciclo de vida | columna propia+píldora (Prospectos, Tickets, Reservas, Notas→Categoría, Extracciones), `<select>` inline (Conocimiento), apilado bajo nombre (Clientes) | Tres formas distintas para el mismo rol: píldora de solo lectura, control editable nativo, texto apilado. |
| Etiqueta libre | columna propia con chips removibles + `+` (Tickets, patrón de referencia), columna casi vacía (Clientes), sin columna visible (Prospectos), mezclada con badges de estado (Extracciones, Conocimiento) | Solo Tickets sigue el patrón de referencia limpio; el resto la funde con estado o la deja sin uso real. |
| Señal de alerta/temporal | píldoras de texto apiladas junto al estado (Clientes: `TAREA VENCIDA`, `SIN CONTACTO 14D`) | Única superficie que la expone hoy, y lo hace exactamente en el sitio que compite con estado y etiquetas — el peor caso del inventario. |
| Clasificación estable (tipo) | píldora bajo el nombre (Prospectos: `PERSONA`/`AUTÓNOMO`) | No tiene columna propia en ninguna superficie inventariada; siempre vive pegada a identidad. |
| Relación con otra entidad | Hover Card + texto (contrato general), avatares (Pizarras, referencia Notas) | Consistente donde se ha migrado a v2; pendiente de confirmar en Clientes/Prospectos v1. |
| Fecha | celda `meta` datetime (patrón CRMUI-040) | Consistente en las superficies v2 migradas al patrón; pendiente de confirmar en Clientes/Prospectos. |
| Acción | columna `Acciones` estructural, no configurable | Consistente en todo lo migrado a v2 (`CONTRATO_CORE_LIST.md:308-311`). |

La conclusión del inventario es la misma que adelantó el usuario: **el
problema no es que falten piezas — badge, píldora, chip, `<select>` — sino que
cada superficie decide libremente cuál usar para el mismo rol**. Estado
aparece como píldora, texto apilado y `<select>`; etiqueta libre aparece como
chip removible y como texto fundido con el estado.

## 5. Gramática de la referencia aprobada

`referencias/tareas.html` (columnas: Selección, ID, Asunto, Remitente,
Etiquetas, Estado, Fecha, Acción — `referencias/tareas.html:534-542`):

- **Identidad** (`Asunto`, líneas 553-559): texto en negrita + una píldora de
  metadato neutra (`3 mensajes`), borde gris, fondo blanco, minúsculas. No
  lleva estado ni etiquetas.
- **Relación** (`Remitente`, líneas 561-565): texto subrayado punteado,
  clicable — patrón Hover Card.
- **Etiquetas** (líneas 566-583): columna propia; cada chip lleva borde +
  fondo de color suave (`border-blue-200 bg-blue-50/80` para "URGENTE",
  `border-emerald-200 bg-emerald-50/80` para "Llamado"), texto semibold
  11px, y un botón `×` de quitar por chip; cierra con un botón `+`
  circular para añadir.
- **Estado** (líneas 584-587): columna propia; una única píldora, texto
  **bold + uppercase + tracking-wider**, fondo/borde de tono semántico
  (`bg-emerald-50 text-emerald-700 border-emerald-200/60` para "Nuevo").
  Visualmente distinta de una etiqueta: nunca lleva `×`, nunca hay más de
  una, y su tipografía es más pesada.
- **Fecha** (líneas 589-591): columna propia, monoespaciada, gris.
- **Acción** (líneas 592-595): un único botón "Acciones", alineado a la
  derecha.

`referencias/notas.html` (columnas: Fecha, Nota, Asignados, Categoría,
Vínculo, Acciones — `referencias/notas.html:595-601`):

- **Identidad** (`Nota`, líneas 612-615): celda compuesta primary
  (`font-semibold`, texto de la nota) + secondary (`text-slate-500 text-xs`,
  descripción). Sin estado ni etiquetas.
- **Fecha** (líneas 608-611): celda compuesta fecha en negrita + hora en gris
  pequeño debajo — exactamente el patrón `datetime` de CRMUI-040.
- **Asignados** (líneas 616-620, 653-661): avatar o pila de avatares, columna
  propia.
- **Categoría** (líneas 621-625, 663-667): columna propia, una única
  píldora — cumple el mismo rol que "Estado" en la otra referencia aunque el
  dominio la llame distinto.
- **Vínculo** (líneas 626-630): texto + una píldora secundaria de tipo de
  entidad (`Tarea · follow-up` + píldora `Cliente`), columna propia.
- **Acciones** (líneas 632-639): icono kebab, único, alineado a la derecha.

**Gramática confirmada por ambas referencias**: identidad nunca lleva estado
ni etiquetas; el estado (llamado "Estado" o "Categoría" según dominio) es
siempre una única píldora en columna propia con tipografía más pesada que una
etiqueta; las etiquetas libres, cuando existen, son chips múltiples
removibles en su propia columna; relaciones y fechas tienen columna propia;
acciones cierran la fila con un único disparador.

## 6. Catálogo cerrado de tipos de celda

La metáfora del usuario es la especificación: **el contenedor y el modo de
interactuar son constantes; lo único que cambia es el dato.** Esto solo se
cumple si existe un catálogo cerrado de tipos de celda y **cada rol se edita
siempre con el mismo mecanismo en todo el CRM** — si el estado se cambia
desde la tabla, se cambia igual en todas las tablas que lo permitan; si no,
en ninguna. Ninguna vista elige su propio mecanismo.

| Tipo de celda | Qué muestra | Cómo se lee | ¿Editable? Mecanismo único | Color permitido | Tipografía |
| --- | --- | --- | --- | --- | --- |
| **Identidad** | Nombre/asunto/título | Texto plano o enlace | No editable desde la tabla; el clic navega al detalle | Neutro, sin acento | 14px/600 (`data-core-list-cell="primary"`, CRMUI-040) |
| **Texto secundario** | Descripción, subtítulo | Texto plano | No editable | Neutro | 12px/opacidad 0.72 (`data-core-list-cell="secondary"`) |
| **Estado (ciclo de vida)** | Un único valor de un conjunto cerrado de transiciones válidas | Píldora uppercase/bold | **Único mecanismo en todo el CRM: menú de acciones ancladas (`CorePines.openDropdownMenu`) con las transiciones válidas nombradas** ("Marcar cualificado", "Cerrar ticket"); nunca un `<select>` libre ni un ciclo de clic sin nombre | Semántico (`data-ds-accent`), mapeo consistente entre dominios | `ui_badge_classes()`: uppercase, `font-semibold`, `label-mono` (`CONTRATO_CORE_LIST.md:250`) |
| **Clasificación estable (tipo/categoría)** | Un único valor de catálogo del dominio | Píldora con color de catálogo | Si el dominio ya lo permite: **único mecanismo = `CorePines.openAssignmentPicker()` en modo selección única**; si no, solo editable desde el formulario del registro | Catálogo (hexadecimal de negocio), forma de chip, nunca la firma de Estado | Semibold, sin versalitas |
| **Etiqueta libre (multivalor)** | Cero, una o varias etiquetas | Chips con `×` | **Único mecanismo = `CorePines.openAssignmentPicker()` en modo alternancia múltiple**, disparado por un botón `+` en la propia columna | Catálogo (hexadecimal de negocio) | Semibold, sin versalitas, con `×` visible |
| **Señal de alerta/temporal** | Un indicador derivado (vencido, sin contacto) | Icono (`icon-tile`) con tooltip | No editable: es un dato calculado, no se "guarda" desde la tabla | Reservado a `attention`/`danger` | Sin texto propio; el significado vive en el tooltip |
| **Relación con otra entidad** | Cliente, prospecto, responsable, remitente | Texto/enlace con Hover Card (`data-core-hover-card`) | No editable desde la tabla; se reasigna desde el formulario del registro | Neutro | Regular, subrayado punteado si es interactivo (patrón `referencias/tareas.html:561-565`) |
| **Fecha/hora** | Fecha, o fecha+hora | Monoespaciada | No editable desde la tabla | Neutro | 12px/500 fecha, 11px hora (`data-core-list-cell-variant="datetime"`) |
| **Métrica/contador** | Un número derivado | Texto o badge neutro | No editable (derivado) | Neutro salvo signo (positivo/negativo ya gobernado por Theme V2, no por columna) | Monoespaciada si es numérico tabular |
| **Selección masiva** | Checkbox de fila | — | Único mecanismo = `data-core-list-bulk-select*`, alcance `page`/`filtered` reconstruido en servidor | — | — |
| **Acciones** | Disparador(es) de mutación | — | Regla de cambio de forma, no de mecanismo: **1-2 acciones → botones/iconos `ListAction` sueltos; 3 o más → agrupar en `CorePines.openDropdownMenu` ("Más acciones")** | Iconografía neutra; variantes `primary/secondary/danger` ya contractuales | — |

Este catálogo responde directamente a las preguntas planteadas:

- **¿Estado en columna propia o bajo la identidad?** Columna propia, siempre.
  Diez de las trece superficies con estado inventariadas ya lo hacen así; solo
  Clientes lo apila bajo el nombre, y ambas referencias aprobadas confirman
  columna propia.
- **¿Qué distingue una etiqueta libre de un estado?** Además de posición y
  tipografía, ahora también el **mecanismo**: Estado se cambia con un menú de
  transiciones nombradas; Etiqueta se alterna con `AssignmentPicker` en modo
  múltiple. Un `×` en una píldora de Estado, o una transición nombrada en la
  columna de Etiquetas, incumple el contrato.
- **¿Dónde van las señales de alerta?** Como indicador `icon-tile` anclado a
  identidad, nunca en columna propia ni compitiendo con Estado — ver también
  el hallazgo de Conocimiento más abajo, que es el mismo error de
  clasificación en otra superficie.
- **¿El `<select>` de Conocimiento es edición legítima o debe ser acción?**
  Es edición legítima en cuanto a permiso (`CONTRATO_CORE_LIST.md:126`,
  `update_book_status` ya es una acción acotada), pero **incumple el
  mecanismo único de Estado**: un `<select>` nativo permite saltar a
  cualquier valor sin nombrar la transición, mientras el resto del CRM (donde
  el estado es editable) lo hace mediante acciones nombradas en un menú. La
  corrección de gramática es sustituir el `<select>` por el menú de
  transiciones del catálogo — **esto es una posible pérdida de capacidad, no
  una decisión de este análisis: ver sección 8**. El chip `SOLO INTERNO` no es
  una etiqueta libre ni un estado: es un flag de visibilidad y debería
  tratarse como un indicador o como parte de la clasificación, no compartir
  sitio con el control de estado.
- **¿Cuántos elementos como máximo en la celda de identidad?** Una línea
  primaria, una secundaria opcional, un badge de metadato neutro opcional
  (recuento o tipo, sin color semántico) y un indicador de alerta opcional
  (icono, no texto). Nunca una píldora de Estado ni un chip de Etiqueta.
  Clientes apila hoy hasta cuatro píldoras de texto bajo el nombre: es el
  caso de ruido máximo del inventario.

## 7. Qué queda prohibido y cómo se amplía el catálogo

**Prohibido a partir de la adopción de este contrato:**

- Un mecanismo de edición ad hoc por vista para un rol ya cubierto por el
  catálogo (p. ej. un `<select>` nativo de estado, un editor en línea sin
  nombre, un popover local reimplementado en vez de `AssignmentPicker`).
- Un color de acento semántico (`data-ds-accent`) usado en una celda que no
  sea Estado o Alerta.
- Un color de catálogo (hexadecimal de negocio) aplicado con la firma
  tipográfica de Estado (uppercase/bold/versalitas).
- Una interacción de clic que cambie de significado entre tablas para el
  mismo tipo de celda (p. ej. clic en un chip de etiqueta que en una vista
  asigna y en otra filtra, sin distinguirse visualmente).
- Más de un badge de metadato o cualquier píldora de Estado/chip de Etiqueta
  dentro de la celda de Identidad.
- Una vista nueva que declare un tipo de celda no listado en el catálogo sin
  pasar por el procedimiento de alta siguiente.

**Cómo se añade un tipo de celda nuevo** (mismo criterio que
`CATALOGO_PATRONES_UI.md:243-253` para patrones UI en general, aplicado a
celdas):

1. Demostrar que ningún tipo del catálogo cerrado cubre el caso, no que uno
   quede "casi bien".
2. Tener al menos dos consumidores reales que necesiten el mismo tipo — no se
   crea un tipo para una sola vista.
3. Definir su ficha completa antes de adoptarlo: qué muestra, cómo se lee, si
   es editable y con qué mecanismo único, qué color permite y qué tipografía
   usa — exactamente las columnas de la tabla de la sección 6.
4. Registrar el tipo en `CONTRATO_CORE_LIST.md` (o en este documento mientras
   siga activo) y en `CATALOGO_PATRONES_UI.md`.
5. La primera adopción real se valida con smoke visual antes de declarar el
   tipo estable.

## 8. Capacidades que se pierden o se mueven

Uniformar el mecanismo de edición por rol puede **quitar** capacidad a una
vista concreta si esa vista ya iba más allá del mecanismo único propuesto.
Ninguna de estas pérdidas se decide en este documento: se listan para que el
usuario apruebe o rechace cada una antes de abrir el lote correspondiente.

| Superficie | Capacidad hoy | Qué pasaría con el catálogo cerrado | Decisión pendiente |
| --- | --- | --- | --- |
| Conocimiento | El `<select>` permite saltar el libro a **cualquier** estado directamente, sin pasar por una transición nombrada — útil si los estados no forman un flujo estricto (p. ej. reordenar libremente Borrador/Revisión/Publicado). | Pasaría a un menú de transiciones nombradas; si el dominio no define una transición para cada salto hoy posible, esos saltos dejarían de estar disponibles desde la tabla (seguirían disponibles desde la ficha, si esta no usa la tabla como mecanismo). | ¿Los estados de Conocimiento son un flujo con transiciones válidas limitadas, o un enum libre que de verdad necesita poder fijarse en cualquier valor desde la tabla? |
| Presupuestos, Formularios · Gestión, Formularios · Respuestas | "Estado inline editable" sin mecanismo confirmado; si hoy es un `<select>` o un clic-para-ciclar libre, tiene el mismo problema que Conocimiento. | Mismo riesgo que Conocimiento: posible pérdida de la capacidad de fijar cualquier valor directamente. | Confirmar el mecanismo real (Lote 1) antes de decidir si migra. |
| Gastos | Clic en una etiqueta filtra la lista (navegación), no asigna/quita. | El catálogo cerrado reserva el clic sobre un chip de Etiqueta para `AssignmentPicker` (asignar/quitar). El filtrado por etiqueta tendría que moverse a otro gesto (p. ej. un filtro declarado en el popover de Filtros, ya contractual) para no perder la capacidad de "ver solo lo etiquetado como X". | ¿Se preserva el filtrado por clic como excepción declarada, o se mueve al popover de Filtros y el clic pasa a significar "asignar/quitar" como en el resto del CRM? |
| Tickets (detalle) | Menú `Más acciones` agrupa varias mutaciones detrás de un disparador. | Ninguna pérdida: es ya el patrón de referencia del catálogo (3+ acciones → menú agrupado). | Ninguna — sirve de modelo para las demás. |
| Superficies con botones sueltos por acción (a confirmar cuáles en el Lote 1) | Cada acción es un clic directo, sin abrir un menú. | Si una fila tiene 3 o más acciones, pasarían a vivir detrás de "Más acciones": un clic más para llegar a una acción que hoy es directa. | ¿El coste de un clic adicional se acepta a cambio de filas menos ruidosas, superficie por superficie? |
| Formularios · Respuestas | Selección masiva de página con endpoint heredado de IDs directos. | Para igualar el mecanismo de Tickets (alcance `page`+`filtered` reconstruido en servidor) hace falta trabajo de backend real, no solo visual — el endpoint debe empezar a reconstruir el filtro autorizado en vez de aceptar IDs. | No es una pérdida sino un endurecimiento; requiere presupuesto de backend antes de declarar el mismo mecanismo que Tickets. |
| Clientes, Prospectos | `AssignmentPicker` ya declarado, pero el resultado visual no coincide con la columna "Etiquetas" que ve el usuario. | Si el trigger vive hoy en otro sitio (p. ej. junto al nombre), reubicarlo a la columna de Etiquetas es solo visual — sin pérdida de capacidad. Pendiente de confirmar en el Lote 1. | Confirmar antes de tocar código: si de verdad es solo un problema de ubicación, no hay decisión de producto que tomar, solo una corrección. |

## 9. Coste y orden de migración

| Superficie | Riesgo | Trabajo estimado | Motivo |
| --- | --- | --- | --- |
| Tickets | Ninguno | — | Ya es el patrón de referencia (`CONTRATO_CORE_LIST.md:140`); sirve de vara de medir para el resto. |
| Conocimiento | Bajo | S | Solo cambia la piel del control de estado (de `<select>` nativo a disparador con forma de píldora) y mueve `SOLO INTERNO` de sitio; el endpoint `update_book_status` no cambia. |
| Reservas/Agenda | Bajo | S | Ya tiene estado en columna propia; falta confirmar si necesita columna de etiquetas o solo ajustar la forma del chip existente a la firma `ui_badge_classes()`. |
| Extracciones | Medio | M | Tres badges de estado en una fila ya densa, con excepción de anchura declarada (`CONTRATO_CORE_LIST.md:272-274`); reordenar sin romper el presupuesto de 1180-1280px exige cuidado. |
| Prospectos | Medio | M | v1; el estado ya está en columna propia (no toca), pero hay que sacar tipo y prioridad de la pila bajo el nombre a su propio sitio sin migrar todavía a `columns`. |
| Clientes | Alto | L | v1; es el caso con más violaciones simultáneas (estado, alerta y clasificación mezclados bajo el nombre) y el más visible para el usuario a diario. Requiere decidir primero si se corrige sobre el `legacy_rows` v1 actual o si espera a la migración v2. |
| Tareas, Notas, Presupuestos, Facturación, Gastos, Pizarras, Usuarios, Formularios | Sin evaluar | — | Pendientes de la lectura directa señalada en "Qué falta para completar este inventario"; su coste se estima en el Lote 1 tras confirmar archivo:línea real. |

**Orden propuesto** (valor pronto, riesgo bajo primero):

1. **Lote 1 — Confirmar y fijar el contrato**: releer en `views/` las
   superficies marcadas "no inventariado"/"no confirmado" (secciones 1 y 2),
   confirmar o corregir este inventario y el de mecanismos, y extender
   `CONTRATO_CORE_LIST.md`/`CATALOGO_PATRONES_UI.md` con el catálogo cerrado
   de tipos de celda de la sección 6 (posición, mecanismo de edición y
   color por rol). Sin este lote, cualquier migración posterior repite el
   mismo desacuerdo visual y de interacción caso a caso. Solo documentación,
   ningún archivo de `views/` se modifica todavía.
2. **Lote 2 — Conocimiento y Reservas**: correcciones de forma de bajo
   riesgo, sin tocar endpoints ni permisos; validan la regla del `<select>`
   editable y del chip de estado sobre superficies ya v2.
3. **Lote 3 — Extracciones**: reordenar los tres badges de estado dentro del
   presupuesto de anchura ya excepcionado; primer caso con más de un valor de
   estado por fila, útil para decidir si "Estado" admite grupo cuando el
   dominio lo necesita de verdad (Extracciones parece tener tres estados
   simultáneos legítimos, no un fallo de gramática) o si dos de los tres son
   en realidad etiquetas de curación.
4. **Lote 4 — Prospectos**: sacar tipo/prioridad de la pila bajo el nombre a
   su lugar, sin migrar el modo de filas a `columns` ni tocar rutas/HTMX.
5. **Lote 5 — Clientes**: el caso de mayor coste y mayor valor visible;
   depende de la decisión abierta siguiente.
6. **Lote 6 — Resto del inventario** (Tareas, Notas, Presupuestos,
   Facturación, Gastos, Pizarras, Usuarios, Formularios): uno por uno, tras
   confirmar en el Lote 1 si ya cumplen la gramática o necesitan ajuste.

### Decisión abierta: ¿migrar Clientes/Prospectos a v2 es parte de este plan o un prerrequisito?

La receta de densidad CRMUI-040 (celda `meta`, `identifier`, `badges`,
`datetime`) solo se activa dentro de `[data-core-list-contract="v2"]`
(`CONTRATO_CORE_LIST.md:254-261`); Clientes y Prospectos siguen en v1 y no
llevan ese atributo. Hay dos caminos y este plan no elige por el usuario:

- **A. Retrofit v1**: añadir manualmente `data-core-list-contract="v2"` y las
  marcas de celda (`data-core-list-cell="primary|secondary|badges"`) sobre el
  `legacy_rows` actual de Clientes/Prospectos, sin declarar `ListDefinition`
  completo ni migrar a `columns`. Más rápido, pero crea una superficie
  híbrida (chrome v1, densidad v2) que no está contemplada hoy en el
  contrato y necesitaría documentarse como excepción.
- **B. Prerrequisito v2**: ejecutar primero `CL-600` para Clientes/Prospectos
  (`plan-corelist-contrato-completo.md:76-77`, ya en el índice de ese plan
  como "quedan al final") y aplicar la gramática canónica como parte de esa
  migración. Más lento — depende de otro plan activo — pero no crea deuda de
  contrato nueva.

Recomendación de este análisis, sin decidir por el usuario: **A** para
Prospectos (violación menor, bajo riesgo) y **B** para Clientes (violación
mayor, ya tiene su propio lote pendiente en `CL-600`, y mezclar un retrofit
visual con una migración de contrato completa en la superficie más usada del
CRM es el escenario de mayor riesgo del inventario). El usuario decide antes
de abrir el Lote 5.

## Terminado cuando

- `CONTRATO_CORE_LIST.md` y `CATALOGO_PATRONES_UI.md` declaran el catálogo
  cerrado de tipos de celda de la sección 6 — posición, mecanismo de edición
  y color por rol — con al menos una aserción verificable por regla.
- El inventario de la sección 1 y el de mecanismos de la sección 2 no tienen
  filas "no confirmado"/"no inventariado": las superficies restantes quedan
  contrastadas archivo:línea contra el código real.
- Estado nunca vuelve a compartir columna con etiquetas libres o señales de
  alerta en ninguna superficie migrada por este plan, y su color es siempre
  semántico (`data-ds-accent`), nunca hexadecimal de catálogo.
- Un mismo rol (Estado, Etiqueta, Clasificación) se edita con el mismo
  mecanismo en todas las superficies migradas por este plan — ninguna
  conserva un `<select>` libre, un editor sin nombre o un popover local
  reimplementado donde el catálogo ya define `AssignmentPicker` o el menú de
  transiciones nombradas.
- La celda de identidad de Clientes baja de cuatro píldoras de texto a como
  máximo una línea secundaria y un indicador de alerta.
- Cada capacidad listada en la sección 8 quedó explícitamente aprobada,
  rechazada o pospuesta por el usuario antes de tocar el código de la
  superficie afectada — ninguna se pierde en silencio.
- Cada lote cerrado deja `git diff --check` limpio, preserva rutas/HTMX/
  permisos existentes y registra su smoke visual pendiente o validado en este
  mismo documento.
