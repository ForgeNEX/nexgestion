# Campos personalizados: un origen, un disenador visual, un contrato

Estado: analisis cerrado 2026-09-09. **Fase 0 y Fase 1 hechas** (2026-09-10,
`962b51c`) y **Fase 4 hecha** (2026-09-10); sus dos secciones de cierre estan al
final del documento y corrigen varias medidas de arriba, que se conservan como
estaban para que se vea que cambio. Pendientes: el registro de superficies ya
existe, falta el **disenador visual** (Fase 3), el contrato para la IA (Fase 5) y
la salida del navegador (Fase 6). Tres decisiones abiertas que corresponden al
usuario, listadas mas abajo.

Origen: peticion del usuario — *"un sistema de multicampos que permita disenar
visualmente los campos que gestiona por ejemplo el modulo de clientes, o el de
prospectos como pilotos... como si fuese el creador de formularios. que nos
permita anadir campos, check box, selectdrop, tabs etc a la creacion de
clientes y luego esto se vea reflejado en su perfil. para expandir los datos
que queremos gestionar en ellos y dejarlo reutilizable para otras areas vistas
modulos incluso externos. hacerlo contrato para que ademas modulos externos o
la IA pueda crear campos."*

---

## Lo que el analisis cambio respecto a la hipotesis de partida

La hipotesis era **dos** sistemas de campos dinamicos y el riesgo de crear un
tercero. Medido: **ya hay cuatro modelos de persistencia distintos y un quinto
camino sin persistencia**, con **cinco vocabularios de tipo** y **tres
codificaciones de opciones**. El tercero y el cuarto los construyeron dos
modulos —proveedores y colaboradores— **y ninguno de los dos usa
`CustomFieldService`**, aunque el core lo ofrecia y estaba instalado.

Eso reordena el encargo. La pregunta util no es "como anado un disenador
visual"; es **por que dos equipos con el servicio del core delante se pagaron
su propia tabla**. La respuesta esta medida abajo y es concreta: al core le
faltan exactamente las dos cosas que ellos necesitaban —agrupacion por
seccion y una via de declaracion desde el modulo— y no tiene ninguna de las dos
hoy.

---

## Medida 1 — El censo de sistemas de campos dinamicos

| Sistema | Persistencia | Tipos | Agrupacion | Opciones | Contrato IA | Contrato modulo |
| --- | --- | --- | --- | --- | --- | --- |
| **core CustomFields** | `custom_field_definitions` + `custom_field_values` (EAV) | **13** | **no** | array JSON | **no** | solo `owner_module_slug` |
| **Formularios publicos** | `mod_form_versions.schema_json` (documento versionado) | **11** | **si** (`page`) | array JSON | **si**, 12 acciones | no |
| **proveedores** | `prov_custom_fields` + `prov_custom_field_values` | **10** | no (`entidad` ENUM) | `opciones_json` | no | propio |
| **colaboradores** | `col_custom_fields` + `col_custom_field_values` + `col_profile_sections` | **6** | **si** (`seccion`) | cadena `\|\|` | no | propio |
| **hook `client.form.fields`** | ninguna: el modulo hace `echo` | — | — | — | no | 1 punto, sin servidor |

Evidencia: `db/migrations/mysql/20260428_000027_add_custom_fields_platform.sql:1,20`
· `src/CustomFields/CustomFieldService.php:11-13`
· `db/migrations/mysql/20260715_000115_add_core_forms.sql:17-29`
· `src/Forms/lib.php:717-733`
· `modules/proveedores/db/install.mysql.sql:203,219`
· `modules/colaboradores/db/install.mysql.sql:173,245,269`
· `views/partials/clientes/lista.php:1033`.

### Los tipos: cinco vocabularios para un mismo concepto

```
core      text textarea email tel   url number integer date datetime bool     select     multiselect json
forms     text textarea email phone     number         date          checkbox select radio        info divider
prov      text textarea email phone     number         date          checkbox select                  file url
col       text textarea email               number     date          checkbox dropdown
```

**Comparten nombre en los cuatro: 5 tipos** (`text`, `textarea`, `email`,
`number`, `date`). Lo demas diverge por el nombre, no por la funcion:

- telefono = `tel` (core) / `phone` (forms, prov)
- desplegable = `select` (core, forms, prov) / `dropdown` (col)
- casilla = `bool` (core) / `checkbox` (forms, prov, col)

**Este es el hallazgo estructural.** Los tres tipos que el usuario nombra en su
peticion —"check box, selectdrop"— son precisamente tres de los que tienen dos
nombres distintos en el mismo CRM. Anadir un disenador visual encima de esto
sin unificar el vocabulario multiplica el problema por la superficie del
disenador.

---

## Medida 2 — Que cubre hoy `CustomFieldService`, exactamente

**Tipos (13):** `text, textarea, email, tel, url, number, integer, date,
datetime, bool, select, multiselect, json` (`CustomFieldService.php:11-13`).
Un tipo desconocido degrada a `text` sin error (`:481-483`).

**Almacenamiento:** EAV con columnas tipadas. `custom_field_values` tiene
`value_text`, `value_number`, `value_date`, `value_datetime`, `value_json`, y
`normalizeForStorage()` (`:519-624`) elige una. `bool` viaja en `value_number`.
`multiselect` y `json` en `value_json`. Clave unica
`uq_custom_field_value_unique (field_id, entity_type, entity_id)`: **un valor
por campo y entidad, sin excepcion.**

**Validacion:** minima. Obligatoriedad (`:167-180`), `field_key` con
`/^[a-z0-9_]+$/`, `owner_module_slug` con el mismo patron, y que
`options_json`/`settings_json` sean JSON valido. **No hay minimo, maximo,
patron, ni longitud.** `prov_custom_fields.validacion_json` existe en el modulo
y en el core no.

**Permisos: ninguno a nivel de campo.** No hay columna de visibilidad ni de
permiso en `custom_field_definitions`. Lo unico que existe es
`configuracion_campos.ver` / `.gestionar`, que gobiernan la consola, no los
datos. Ver "Medida 5".

**`settings_json` en uso real: dos claves.** `transfer_on_conversion`
(`CustomFieldService.php:126-131`) y `placeholder`
(`views/partials/custom_field_control.php:16`). Ninguna esta documentada en la
UI que las escribe.

**Donde se renderiza hoy:**

| Superficie | Estado | Evidencia |
| --- | --- | --- |
| Alta/edicion de **cliente** (modal) | **si**, editable | `views/partials/clientes/lista.php:1025-1029` |
| **Perfil de cliente** | **si**, solo lectura, rejilla plana | `views/partials/clientes/detalle.php:1236-1262` |
| Alta/edicion de **prospecto** (modal) | **si**, editable | `views/prospectos.php:4062-4066` |
| **Perfil de prospecto** | **NO** | `$prospect_custom_definitions` no aparece fuera del modal |
| Columnas / filtros / busqueda de listado | **NO** | los valores solo viajan como `data-custom-fields` para precargar el modal |
| **API REST** (`ClientsResource`, `ProspectsResource`) | **NO** | 0 referencias a `custom_field` en todo `api/` |
| **App Flutter** | **NO** | 0 referencias en `app_android_flutter/lib/` |
| Consola de diseno | **si, solo `entity_type=client`** | `views/configuracion_campos.php:23,70,138` |

**Asi que "se refleja en el perfil" ya esta hecho para cliente y no existe para
prospecto.** El encargo es mas pequeno de lo que parece en el eje "perfil" y
mas grande en el eje "contrato": un campo personalizado hoy **no existe fuera
del navegador**. Ni la API ni la app movil saben que esta ahi.

**El "disenador visual" de campos hoy es esto:** una tabla con 12 inputs y
**dos `<textarea>` donde se escribe JSON crudo a mano** (`options_json`,
`settings_json` — `views/configuracion_campos.php:109,177`), cableada a
`entity_type=client` por un `<input type="hidden">`. No hay arrastre, ni vista
previa, ni secciones, ni catalogo de tipos con icono.

---

## Medida 3 — Que del constructor de formularios sirve aqui

**Su editor es bueno y esta atado.** 864 lineas de JavaScript sin libreria,
**en linea dentro de `views/formularios/builder.php:254-1117`**. No hay nada en
`assets/js/`. Tiene lo que el usuario pide: arrastrar y soltar (HTML5 nativo,
`:826-841`), catalogo de tipos con icono, panel de propiedades, plantillas por
slideover, y **paginacion por el entero `page`** — que es exactamente la
"pestana/seccion" del encargo, ya implementada y funcionando en el asistente
publico (`public/formularios_form.php:165-182`).

Sus acoplamientos, medidos:

1. Endpoint fijo: `fetch('router.php?view=formularios_builder&action=save_form&ajax=1')` (`:1046`).
2. Payload con nombres fijos: `id, name, description, schema_json, automation_json, publish` (`:1038-1044`).
3. **~40 identificadores de DOM globales** en el objeto `els` (`:288-323`). Sin ambito por instancia; dos editores en la misma pagina chocan.
4. **Logica de dominio CRM dentro del editor**: los conmutadores de vincular cliente/prospecto y el select de asignado viven en el propio panel (`:132-168`).
5. Ramas por tipo cableadas en `renderEditor()` (`:888-892`).
6. Clases de Tailwind y llamadas PHP `ui_button_classes()` interpoladas dentro de cadenas JS (`:849`): **el JS no se puede extraer a un `.js` sin perder esas interpolaciones.**

**Los dos modelos de datos son ajenos por completo.** Verificado en las dos
direcciones: 0 referencias cruzadas entre `src/Forms/` y `src/CustomFields/`.
Un formulario **no puede escribir en un campo personalizado**. Lo unico que
escribe en el CRM es un `INSERT INTO prospects` con columnas nativas
(`src/Forms/lib.php:1445-1453`), y el mapeo formulario→entidad es **heuristico,
no declarado**: coge el primer campo de tipo `email`, el primero de tipo
`phone`, y como nombre el primer `text` cuya etiqueta contenga la subcadena
"nombre" o "name" (`:1493-1496`).

---

## Medida 4 — La IA ya sabe disenar campos. En el modelo equivocado

`src/Agent/AgentManifestRegistry.php` declara **154 acciones** y 28 ambitos.
**Cero contienen `field`, `config`, `setting` o `custom`.**

Pero `forms.create` y `forms.update` **aceptan un `schema_json` arbitrario** con
ambito `forms:write` (`AgentManifestRegistry.php:866-884`,
`AgentActionService.php:280-303`). Es decir: **una IA con una clave de API ya
puede disenar un formulario entero por contrato, y no puede anadir un solo
campo a un cliente.**

Eso responde la pregunta del encargo. **No hace falta un canal nuevo: hace
falta una capacidad mas en el canal que ya existe.** El coste es conocido y
esta medido: registrar una accion agentica exige tocar **dos ficheros PHP en
paralelo** —el `match($actionId)` de `AgentActionService::execute()`
(`:55-221`) y el catalogo `coreActionDefinitions()` de
`AgentManifestRegistry.php:122+`—. No hay registro declarativo. Un modulo
externo **no puede** anadir una accion agentica ejecutable: `agent_api` en el
manifiesto es descriptivo, se publica en `capabilities` y nunca se despacha
(`AgentManifestRegistry.php:2010-2016, 2105-2129`).

---

## Medida 5 — Permisos: la promesa escrita no tiene punto de aplicacion

`modules/CORE_CAPABILITIES.md:59` promete a los desarrolladores externos:

> *"datos financieros o identificativos sensibles deben permanecer ocultos de
> listados, busquedas y contexto IA salvo contrato de permisos especifico."*

**Ese contrato de permisos no existe.** No hay columna de visibilidad en
`custom_field_definitions`, y `views/partials/clientes/lista.php:472-473,670,702`
**vuelca en el HTML de cada fila el JSON con todos los valores personalizados
de ese cliente**, sin condicion alguna, para precargar el modal. Cualquiera con
`clientes.ver` recibe todos los campos personalizados de todos los clientes de
la pagina en el marcado.

Hoy el dano esta acotado porque la migracion `20260810_000142` saco identidad,
nacionalidad e IBAN de los campos personalizados y los llevo a columnas nativas
de `clients`/`prospects`. **Un disenador visual que invite a crear campos
libremente reabre exactamente ese agujero, y a mayor escala.** El permiso por
campo no es una fase opcional del plan: es la condicion para publicarlo.

Los permisos del CRM fallan cerrado (`tienePermiso()` devuelve `false` sin
fila), asi que la forma correcta es un `visibility_permission` nulable en la
definicion: nulo = visible para quien ve la entidad; con valor = se comprueba, y
si falta la fila el campo no se pinta ni viaja al HTML.

---

## Medida 6 — Coste de consulta: el almacenamiento aguanta mejor de lo esperado

Medido leyendo las rutas de render, no estimado:

| Escenario | Consultas | Depende de N campos |
| --- | --- | --- |
| Ficha de cliente con **30** campos personalizados | **2** (`getDefinitions` + `getEntityValues`, un JOIN) | **no** |
| Listado de **50** clientes × 30 campos | **2** (`getDefinitions` + `getValuesMapForEntityIds`, un `IN`) | **no** |

`views/partials/clientes/detalle.php:201-202` y `views/clientes.php:598,623`.
Las ramas lista/detalle son excluyentes (`views/clientes.php:250-253`), asi que
no se suman. **La lectura EAV ya es O(1) en consultas**; lo que crece son filas
(30 por entidad; 1.500 en un listado de 50), en un unico `fetchAll`. La noche de
latencia no esta en riesgo por este eje.

**Que aguanta y que no:**

- **Pestanas y secciones: aguantan.** Son agrupacion, no dato. Caben en una
  columna `section_key` de la definicion. Coste: **0 consultas adicionales**,
  1 migracion en 2 controladores. Con una tabla de secciones aparte (iconos,
  orden, permiso, i18n) el coste sube a **+1 consulta por render**; es lo que
  hace colaboradores con `col_profile_sections`, y funciona.
- **Grupos repetibles: NO aguantan.** `uq_custom_field_value_unique (field_id,
  entity_type, entity_id)` permite **exactamente un valor** por campo y
  entidad. Un grupo repetible necesita un indice de fila en la clave unica.
  Eso es **cambiar una UNIQUE KEY en una tabla viva, en MySQL y en SQLite**, y
  ademas obliga a revisar el `ON DUPLICATE KEY UPDATE` / `ON CONFLICT` de
  `saveEntityValues()` (`:191-212`). No es un anadido: es un cambio de forma
  del almacen. **Recomendacion: fuera del piloto**, declarado y fechado, no
  silenciado.

---

## Medida 7 — Los fallos silenciosos que este trabajo pisa

Cuatro propios de este dominio, mas las tres del manifiesto que ya estan
documentadas.

**1. Un campo con nombre de identidad se guarda en el vacio.**
`saveEntityValues()` excluye del mapa de definiciones toda aquella cuyo
`identityKind()` no sea vacio (`CustomFieldService.php:161-167`), y
`identityKind()` (`:50-73`) clasifica por **subcadena en clave o etiqueta**:
"iban", "nacionalidad", "tipo de documento", "nationality", "document type".
Un usuario que cree en el disenador un campo etiquetado *"IBAN de la empresa"*
lo vera en el formulario, lo rellenara, pulsara guardar, recibira el toast de
exito **y el valor no se habra escrito**. Sin error, sin log. Un disenador
visual multiplica la probabilidad de tropezar con esto, porque invita
precisamente a nombrar campos en lenguaje natural.

**2. `do_hook` se traga toda excepcion** en `error_log`
(`src/Modulos/GestorModulos.php:1117-1121`). Un modulo que inyecte campos y
falle no muestra nada.

**3. `client.form.fields` no tiene contrapartida en servidor.** El hook
(`views/partials/clientes/lista.php:1033`) solo hace `echo`. Lo que el modulo
imprima con un `name` que no sea `custom_fields[<clave con definicion>]` lo
descarta el filtro `!isset($defsByKey[$key])` de `saveEntityValues()`
(`:182-189`). El campo se pinta y no se guarda. Ademas **no hay hook equivalente
en el modal de prospecto ni en ningun perfil**.

**4. El esquema de formularios no es extensible.**
`formularios_normalize_schema()` (`src/Forms/lib.php:653-710`) reconstruye cada
campo con **10 claves fijas** y descarta cualquier otra sin avisar. Toda
propiedad nueva exige tocar `normalize`.

**5-7. Las tres reglas del manifiesto** (`modules/EXTERNAL_DEV_GUIDE.md:166-196`):
identificador de vista sin digitos; clave de permiso sin digitos o nunca recibe
fila y queda denegada para siempre salvo administrador; `views[].permissions`
vacio hace **desaparecer el modulo entero** sin log. Cualquier ejemplo de
manifiesto que este plan publique debe respetarlas o el desarrollador externo
que lo copie perdera el dia.

---

## Medida 8 — La primitiva de campo esta a medio unificar, y esto la pisa

`ui_field_classes()` existe (`helpers.php:1031`) y hay guarda de trinquete
(`tests/ui_field_handwritten_guard_test.php`). Las dos superficies de este plan
estan **en el censo de deuda**, no migradas:

```
views/configuracion_campos.php ............ 16 campos a mano
views/partials/custom_field_control.php ....  5 campos a mano
```

(`tests/ui_field_handwritten_guard_test.php:277,304`). El trinquete falla en
cuanto un fichero supere su techo. **Todo campo que escriba este plan debe
llamar a `ui_field_classes()`** o la guarda se pone roja; y la ocasion natural
para bajar esos 21 es reescribir estas dos vistas, que es justo lo que el
encargo pide.

---

## Decision estructural recomendada: fundir el vocabulario y el disenador, no la persistencia

El criterio de la serie —*si cambiamos la primitiva cambia todo*— aplica, pero
hay que decir **cual es la primitiva**. Medido, no es el almacen: es el
**vocabulario de campo** y el **editor**.

**Por que no fusionar los dos almacenes.** Tienen formas incompatibles por
motivos legitimos:

| | Formularios | Campos de entidad |
| --- | --- | --- |
| Esquema | **versionado inmutable** (`mod_form_versions`) | vivo, mutable |
| Valor | una respuesta por envio, congelada con su `schema_snapshot_json` | **un valor por entidad**, actualizable |
| Consulta | por envio | **por listado, filtro y busqueda** |
| Propiedad | usuario que lo creo | `owner_module_slug`, con limpieza al desinstalar |

Fusionarlos obliga a que uno de los dos sea incorrecto: o el valor de entidad
pasa a ser una instantanea versionada —y pintar un listado exige resolver la
version vigente de cada fila— o el esquema de formulario pierde su
inmutabilidad —y un envio de hace seis meses deja de renderizarse como se
envio, que es la razon por la que existe `schema_snapshot_json`—. Ninguna de
las dos es aceptable.

**Que si es un solo origen, entonces:**

1. **Un vocabulario de tipo de campo.** Un catalogo unico —nombre canonico,
   etiqueta, icono, si admite opciones, si admite marcador de posicion, como
   se valida— del que beban `formularios_field_types()`,
   `CustomFieldService::SUPPORTED_TYPES` y, por adopcion, los dos modulos.
   Resuelve `tel`/`phone`, `bool`/`checkbox`, `select`/`dropdown`, y las tres
   codificaciones de opciones.
2. **Un editor.** El de `builder.php`, extraido con ambito por instancia y
   endpoint parametrizado, capaz de editar **cualquier** esquema que hable ese
   vocabulario. Precedente exacto de esta casa: `ui_button_classes()` frente a
   CoreAction —**la primitiva manda sobre la piel, la fachada declarativa
   delega en ella**— documentado en `plan-unificacion-campo-formulario.md`.
3. **Dos persistencias, un renderizador.** `views/partials/custom_field_control.php`
   ya es el renderizador compartido de los campos de entidad (lo usan cliente y
   prospecto). Es la pieza a extender, no a duplicar.

**El coste honesto de extraer el editor** son los 6 acoplamientos de la Medida
3, y el mas caro es el 6: hay PHP interpolado dentro de las cadenas JS, asi que
"sacarlo a un `.js`" no es mover un fichero. Esto es lo que hace que la
Fase 3 sea la grande del plan y no deba mezclarse con las anteriores.

---

## Arquitectura decidida por el usuario: una zona, dos persistencias, varias puertas

Decidido 2026-09-09. El usuario propone **una zona dedicada en Configuracion**
donde se disenan los campos de TODO: se elige la superficie -Clientes,
Prospectos, el modulo Formularios, un modulo externo- y ahi se construyen sus
campos. Consecuencia: Formularios deja de tener constructor y se queda con
seleccionar y ver respuestas.

**Encaja con la decision estructural de este plan y la refuerza.** Un solo sitio
donde se disena es exactamente "fundir el vocabulario y el disenador"; que por
debajo un formulario publico siga siendo esquema versionado con respuesta
congelada y un campo de entidad siga siendo valor vivo es "no fundir la
persistencia". Las dos mitades se sostienen a la vez.

Y ataca el problema medido en la Medida 1: hoy hay seis sistemas de campos y dos
nombres para cada concepto. **Un sitio unico es lo que impide que aparezca el
septimo.**

### Los tres matices, con su motivo

**1. Los campos fijos se MUESTRAN; moverlos es otro proyecto.** Ensenar nombre,
correo o NIF junto a los personalizados evita que alguien cree un "Telefono 2"
sin saber que ya hay uno: es contexto, y es barato. Pero reordenarlos u
ocultarlos toca TODAS las vistas que los pintan, que es un alcance distinto. En
el piloto se listan en gris, como referencia de solo lectura.

**2. El constructor de Formularios se MUDA, no se reescribe.** Son 864 lineas de
JavaScript en linea dentro de `views/formularios/builder.php`, con endpoint fijo,
~40 ids de DOM globales, logica de dominio empotrada y PHP interpolado dentro de
las cadenas JS. La zona lo HOSPEDA tal cual; reescribirlo es un lote propio y no
va en el mismo. Formularios se queda con seleccionar y respuestas, como pide el
usuario, pero sin tocar el editor en el mismo movimiento.

**3. Configuracion no puede ser la unica puerta.** Ahi entra el administrador de
vez en cuando; si alguien crea formularios a diario, obligarle a pasar por
Configuracion es peor que lo que tiene hoy. La zona es el unico sitio donde se
CONSTRUYE, pero se llega desde varias partes: Formularios lleva un acceso directo
que abre la zona ya filtrada por esa superficie, y lo mismo desde Clientes y
Prospectos. Un origen, varias puertas.

### Lo que esta arquitectura desbloquea y no estaba previsto

La zona es el sitio natural para que aparezcan **tambien las entidades de los
modulos**. Los cinco modulos que hoy tienen tablas propias de campos
-colaboradores, proveedores, docuinmo, gestion_documental, sistema_seguimientos-
las construyeron porque el core no les daba donde declararlas. Si la zona lista
"Clientes, Prospectos, Proveedores, Colaboradores...", esos cinco tienen por fin
un camino de vuelta, y los nuevos no vuelven a inventarse el suyo.

Eso convierte la Fase 4 -el contrato de manifiesto- de "una capacidad mas" en
"la via por la que la divergencia medida se deshace".

### Lo que hay que decidir antes de escribir

**Quien puede disenar campos.** Es una capacidad potente: quien la tiene cambia
lo que el CRM guarda de cada cliente. Y la Medida 5 dice que **no existe permiso
por campo**, mientras `modules/CORE_CAPABILITIES.md` promete a los
desarrolladores externos que los campos sensibles quedan ocultos de listados y
del contexto de la IA. Esa promesa no tiene hoy punto de aplicacion.

## Fases, con tamano medido

Cada fase es entregable por si sola y deja pantalla que se ve al recargar.

### Fase 0 — Cerrar los fallos silenciosos que ya muerden (pequena)

Sin esto, todo lo demas construye sobre trampas.

- El caso identidad (`identityKind`) deja de descartar en silencio: o la
  definicion se rechaza al crearse con un mensaje que explique por que, o el
  guardado devuelve error. **Decidir cual, no ambas.**
- `client.form.fields` deja de ser el unico punto: o se documenta como
  "solo pintado, no persiste", o se retira en favor del contrato de la Fase 4.

Tamano: 1 servicio, 1 accion, 1 prueba. ~40 lineas.

### Fase 1 — El core alcanza a lo que ya hacen los modulos (mediana)

- `section_key` en `custom_field_definitions` (+2 migraciones, 0 consultas
  extra). Modelo de referencia: `col_profile_sections`, que ya funciona.
- `visibility_permission` nulable, fallando cerrado, aplicado en los tres
  sitios: modal, perfil y **el `data-custom-fields` del listado** (Medida 5).
- La consola deja de estar cableada a `entity_type=client`: selector de
  entidad. Es un `<input type="hidden">` y un literal, hoy.
- **Perfil de prospecto** empieza a pintar sus campos, como ya hace cliente.

Tamano: 1 migracion ×2 controladores, 1 servicio, 3 vistas, 1 renderizador
compartido. Los 21 campos a mano de la Medida 8 bajan a 0 por el camino.

### Fase 2 — Los tipos que faltan (pequena, encima de la Fase 1)

`radio`, grupo de casillas, `file` (via `data-core-filepond`, contrato ya
existente), `info` y `divider`. El renderizador compartido ya tiene la forma;
son ramas nuevas en `custom_field_control.php` y entradas en el vocabulario.

**Ojo:** `file` implica almacenamiento y permiso de medios. Puede quedar fuera
si el piloto no lo necesita.

### Fase 3 — El disenador visual (grande; es el grueso del plan)

Extraer el editor de `builder.php` a un componente con ambito por instancia y
endpoint parametrizado, y montarlo sobre `configuracion_campos`. Los seis
acoplamientos de la Medida 3 son la lista de trabajo literal.

**Esta fase no debe empezar antes de que la Fase 1 exista**, porque el
disenador tiene que poder disenar secciones y permisos; si no, se construye un
editor al que hay que volver.

### Fase 4 — El contrato para modulos externos (mediana)

Clave `custom_fields[]` en `manifest.json`, leida por
`normalizarManifestExterno()` (`GestorModulos.php:4346-4576`, hoy una lista
**cerrada** de claves: todo lo no listado se descarta en silencio — por eso
`migrate_sql_mysql` y `billing` estan en manifiestos vivos y no hacen nada).
Alta idempotente en la instalacion, limpieza ya resuelta por
`deleteDefinitionsOwnedByModule()`.

Es declarativo, se sigue desde `modules/` sin acceso al core, y evita que el
quinto modulo se pague su propia tabla como hicieron proveedores y
colaboradores.

**Aparte, y hay que decirlo:** este contrato **no migra** `prov_custom_fields`
ni `col_custom_fields`. Convertir esos dos modulos es un trabajo propio, con
datos vivos, y no cabe aqui.

### Fase 5 — El contrato para la IA (pequena si la Fase 4 existe)

Tres o cuatro acciones —`custom_fields.list`, `.create`, `.update`,
`.delete`— con ambito nuevo (`custom_fields:read` / `:write`), siguiendo
literalmente la forma de `forms.create`. Coste conocido: dos ficheros en
paralelo (Medida 4).

**Deberia exigir confirmacion explicita**
(`AgentProfileRegistry::actionRequiresConfirmation()`, HTTP 409): crear un campo
cambia el contrato de una entidad para todos los usuarios y para siempre.

### Fase 6 — Cerrar el contrato fuera del navegador (mediana, separable)

Exponer los campos personalizados en `ClientsResource` / `ProspectsResource` y
en la app Flutter. **Hoy son cero en ambos sitios**, asi que un campo creado en
el disenador es invisible para la app movil, para la API externa y para el
portal. Mientras esto no exista, "expandir los datos que gestionamos" es cierto
solo dentro del navegador.

---

## Lo que hay que decidir y no decide este plan

**1. El alcance del piloto.** El encargo nombra clientes y prospectos. Con la
Fase 1 hecha, `entity_type` ya es libre en el servicio
(`/^[a-z0-9_]+(?::[a-z0-9_]+)?$/`, `:471`) y abrirlo a mas entidades es casi
gratis. Pero cada entidad nueva son tres superficies (modal, perfil, listado) y
una decision de permisos. **¿Dos entidades, o abierto desde el principio?**

**2. Si los dos modelos se funden.** Este plan recomienda fundir vocabulario y
editor, y **no** fundir la persistencia, con los motivos de arriba. Es una
recomendacion con argumento, no una decision cerrada: fundir tambien el almacen
es defendible si se acepta versionar el valor de entidad, y el coste esta
identificado (resolver version vigente en cada listado).

**3. El orden respecto al barrido de campos.** `plan-unificacion-campo-formulario.md`
(1.083 campos a mano en 58 ficheros, primitiva sin adoptar) y
`plan-barrido-identidad-clientes-prospectos-20260810.md` (Fase 4 pendiente en
Prospectos, y una brecha de servidor: un NIE de prospecto se guarda sin
nacionalidad) tocan las **mismas dos vistas** que la Fase 1 de este plan.
Hacerlos en paralelo garantiza conflicto. **¿Este plan espera, o absorbe los 21
campos a mano de sus dos ficheros al pasar?**

**4. Grupos repetibles: si o no.** Fuera del piloto en esta propuesta, con el
coste declarado (cambio de UNIQUE KEY en tabla viva, dos controladores). Si
entran, cambia el tamano de la Fase 1.

---

## Lo que este plan no rompe, y lo que si toca

**No cambia** ninguna ruta, ningun `name` de campo existente, ningun formato de
respuesta, ni la semantica `HX-*`. `custom_fields[<clave>]` sigue siendo el
nombre en el POST.

**Si toca**, y hay que verificarlo:

- `custom_field_definitions`: dos columnas nulables. Las filas existentes siguen
  validas con `section_key` nulo (= sin seccion, comportamiento de hoy).
- `20260810_000142_add_core_identity_profile.sql` hace `UPDATE ... LEFT JOIN`
  sobre estas tablas. Es una migracion ya aplicada; anadir columnas nulables no
  la altera, pero conviene comprobarlo antes de tocar.
- `tests/custom_field_identity_contract_test.php`,
  `tests/custom_fields_module_uninstall_test.php`,
  `tests/modulos_zip_lifecycle_test.php` y
  `tests/ui_field_handwritten_guard_test.php` cubren este dominio y son la red.
- La API y Flutter **no se rompen porque no miran**. Eso no es una tranquilidad:
  es la Fase 6.

---

## Adhesion por contrato, no descubrimiento (decidido 2026-09-10)

El usuario lo fija: **el disenador sirve a cualquier modulo, pero quien aparece
como editable lo decidimos nosotros.** Por defecto Clientes, Prospectos y
Formularios; si manana Tareas interesa, o un modulo externo quiere ser editable
desde ahi, **un contrato lo hace compatible**. Sus palabras: *"ahora mismo Notas
no tiene sentido, pero puede que otro modulo nuevo si"*.

**Esto corrige lo que hizo el lote 1.** Alli las entidades se DERIVAN: las dos
pilotos mas todo `entity_type` que ya exista en `custom_field_definitions`. Eso
es descubrimiento — aparece quien ya tiene campos, no quien nosotros elegimos. Y
tiene dos consecuencias malas: una entidad entra en el disenador **por accidente**
en cuanto alguien le crea un campo por otra via, y una entidad que quisieramos
ofrecer **no puede aparecer hasta que ya tenga campos**, que es al reves.

### Lo que implica

**Un registro de superficies.** Una superficie es editable **porque esta
declarada**, no porque tenga datos. El registro dice, por cada una: la tabla y su
columna de identidad, la etiqueta visible, el permiso que la protege, y donde se
rinden sus valores. Sin eso el disenador no puede ni listar los campos fijos ni
saber contra que entidad escribe.

**Dos vias de alta, un solo registro.** Una superficie del core se declara en
codigo; un modulo externo se declara **en su manifiesto**. Las dos alimentan el
mismo registro, o volvemos a tener dos origenes.

**Y esa es la via de vuelta de los cinco modulos** que hoy tienen tablas propias
de campos —colaboradores, proveedores, docuinmo, gestion_documental,
sistema_seguimientos—. No se inventaron su almacen por capricho: **no habia clave
de manifiesto para declararse**. En cuanto la haya, tienen por donde volver, y los
nuevos no repiten el camino.

**El permiso lo decide la superficie, no el disenador.** Quien puede editar los
campos de Clientes no tiene por que poder editar los de un modulo de nomina. El
registro declara el permiso y el disenador lo respeta; hoy la zona entera se gatea
con un solo permiso, lo cual basta para el piloto y no para lo abierto.

**Lo que NO cambia**: la persistencia sigue sin fundirse -formularios es esquema
versionado con respuesta congelada, campos de entidad es valor vivo-, y el
disenador sigue siendo uno solo.

### Consecuencia de orden

El registro pasa a ser **prerequisito**, no una fase tardia: sin el, el disenador
se construiria contra una lista derivada y habria que rehacerlo. Va antes que la
fase 3.

## Lote 1, definido: cerrar lo que muerde y abrir la zona vacia

Un solo lote, pequeno, que deja la casa lista antes de construir el disenador.
Nada de esto es interfaz nueva: es quitar dos trampas y crear el contenedor.

**1. El descarte silencioso.** `CustomFieldService::saveEntityValues()` salta
cualquier definicion cuya `identityKind()` no sea vacia, y esa funcion clasifica
POR SUBCADENA sobre clave y etiqueta: "iban", "nacionalidad", "tipo de
documento". Un campo llamado "IBAN de la empresa" se pinta, se rellena, sale el
aviso de exito y el valor NO SE ESCRIBE. Un disenador visual multiplica la
probabilidad de tropezar, porque invita a nombrar en lenguaje natural.

El arreglo no es levantar el descarte -esas tres identidades viven en columnas
nativas desde la migracion de identidad y duplicarlas seria peor-: es que el
servicio **lo diga**. Que la definicion se rechace al crearse, con mensaje, en
vez de aceptarse y perder el dato al guardar.

**2. El volcado de valores en el listado.** `views/partials/clientes/lista.php`
imprime en el HTML de cada fila todos los valores personalizados del cliente, sin
condicion. Hoy esta acotado por casualidad -la identidad se saco a columnas
nativas-, pero un disenador visual que invita a crear campos libremente reabre el
agujero a mayor escala, y contradice por escrito lo que `CORE_CAPABILITIES.md`
promete a los desarrolladores externos.

**3. La zona, vacia y navegable.** Una superficie en Configuracion que liste las
entidades con campos -Clientes, Prospectos, y las de modulo que se detecten- y
para cada una muestre sus campos fijos en gris y sus personalizados editables,
reutilizando lo que `views/configuracion_campos.php` ya hace. Sin disenador
todavia: solo el contenedor, la seleccion de superficie y el acceso directo desde
Formularios, Clientes y Prospectos.

**Y una condicion que no es negociable**: las dos superficies que este lote toca
estan en el censo del trinquete de campos -`configuracion_campos.php` 16 campos,
`custom_field_control.php` 5-. Cualquier campo que se escriba aqui llama a
`ui_field_classes()`, o la guarda se pone roja. El lote no puede subir el
trinquete.

## Siguiente paso exacto

**Contestar las cuatro decisiones abiertas de arriba** —y en particular la
tercera, el orden respecto al barrido de campos, porque determina si se puede
empezar ya o no.

Si la respuesta es "empezar ya", el primer cambio es la **Fase 0, caso
identidad**: en `src/CustomFields/CustomFieldService.php:161-167`, que
`saveEntityValues()` deje de descartar en silencio las definiciones con
`identityKind()` no vacio, y que `upsertDefinition()` (`:290`) rechace crear una
definicion cuya clave o etiqueta caiga en `identityKind()` con el mensaje
*"esa clave la gestiona el perfil de identidad del core"*. Prueba a ampliar:
`tests/custom_field_identity_contract_test.php`. Tamano: ~15 lineas de servicio,
~20 de prueba. Un solo fichero de aplicacion.

## Fase 1, hecha (2026-09-10). Lo que se decidio, y lo que la medida corrigio

**La seccion: columna Y tabla.** El plan suponia una tabla de tres y columna
suelta en los otros dos. Medido: **tres de tres** llevan las dos piezas —
`col_profile_sections`, `mod_docuinmo_sections` y `mod_gestdoc_sections`, todas
con slug/label/icon/orden/visible, mas la columna en su tabla de definiciones—.
Se copia esa convergencia: `custom_field_definitions.section_key` NOT NULL
DEFAULT `general` (pertenencia, 0 consultas) y `custom_field_sections`
(etiqueta y orden, 1 consulta por superficie; sin `is_active`, porque apagar una
seccion escondería sus campos sin decirlo y una columna que nadie lee es el
defecto de `validacion_json` repetido). Diferencia deliberada con los
tres: **la tabla es metadato opcional**. Una seccion existe porque un campo la
nombra; sin fila declarada se pinta con la etiqueta derivada de su clave. Por
eso la migracion no siembra nada y retirar una seccion no pierde ningun campo.

**La clave unica se queda, y el motivo no es el indice.** La Medida del registro
decia que `UNIQUE (entity_type, field_key)` era lo que dejaba fuera a docuinmo y
gestion_documental. Lo que de verdad los deja fuera es que el almacen esta
**direccionado por clave en cinco capas**: el `name` del control
(`custom_fields[<field_key>]`), el `$defsByKey` de `saveEntityValues()`, el mapa
de `getEntityValues()`, el JSON de `data-custom-fields` y el JavaScript del
listado. Levantar el indice sin re-direccionar las cinco haria caer dos
definiciones en una sola casilla del POST y perder una en silencio —el descarte
que cerro el lote 1, a mayor escala—, y re-direccionarlas significa cambiar
`custom_fields[<clave>]`, la firma que este plan promete no mover. Se rechaza el
duplicado con mensaje. **Deja fuera** a docuinmo y gestdoc solo en los campos
cuya clave slugificada se repita entre secciones; la salida es renombrar la
clave al migrar, sin coste de datos, porque ambas direccionan sus valores por
`cf[<id>]`. Documentado en `modules/EXTERNAL_DEV_GUIDE.md` §3.3.1.

**La validacion no sale de proveedores.** `prov_custom_fields.validacion_json`
**no la lee nadie**: aparece en dos `CREATE TABLE` y en cero ficheros PHP o JS.
El esquema sale de lo que `normalizeForStorage()` ya hace, que es lo unico que
no puede contradecirla: `min_length`/`max_length`/`pattern` en la familia de
texto, `min`/`max` en la numerica, ninguna en el resto, aplicadas sobre el valor
**ya normalizado**. No puede rechazar lo que ya se guardaba por construccion:
`validation_json` nace nula en toda definicion existente.

**El `file` de proveedores era decorativo** —esta en el ENUM y en el desplegable,
y su guardado hace `trim($_POST['cfv_<id>'])`: ninguna vista pinta un control de
fichero—. El core guarda una **referencia a `core_media`** en `value_number`, la
comprueba antes de escribirla y la rellena con el selector de Medios que ya
existe (`media_picker_modal.php`), sin endpoint ni permiso nuevos.

**Lo que la Fase 1 del plan pedia y este lote NO cubre**, y hay que decirlo:
`visibility_permission` (Medida 5) y el **perfil de prospecto**, que sigue sin
pintar sus campos fuera del modal.

**¿Podrian volver ya los cinco modulos?** `sistema_seguimientos` y
`colaboradores`, si: su clave es unica por entidad. `proveedores`, si, y ademas
gana —sus tres `entidad` pasan a tres superficies con permiso propio—; su tipo
`file` no pierde nada porque no hacia nada. `docuinmo` y `gestion_documental`
pueden volver **con un renombrado de clave** en los campos que repitan clave
entre secciones. Lo que a los cinco les seguiria faltando no es del almacen: es
la **Fase 4**, la clave `custom_fields[]` del manifiesto que da de alta sus
definiciones al instalar. Con la Fase 1 tienen donde vivir; con la Fase 4,
como llegar.

## Fase 4, hecha (2026-09-10). Lo que la medida corrigio, otra vez

**El censo de la Medida 1 se queda corto: son ocho sistemas completos y uno
parcial, no cuatro.** A los que ya contaba —core, formularios, proveedores,
colaboradores— hay que sumar `captacion_vehiculos`
(`cv_campos`/`cv_valores`, mas `cv_pestanas`/`cv_bloques`, con **106
definiciones** en `includes/campos.php:44` y **20 tipos en castellano** sin un
solo nombre comun con el core), `ofta_core` (`ofta_ui_campos`, 24 definiciones
en `lib_filiacion_config.php:74`, 5 tipos), `sistema_seguimientos`
(`mod_gpc_custom_fields`), `gestion_documental` (`mod_gestdoc_custom_fields`),
`docuinmo` (`mod_docuinmo_custom_fields`) y el segundo sistema de `energia`, que
guarda campos tecnicos por tipo de contrato en un JSON dentro de `settings`
(`mod_energia_service_fields_json`, editado con un `<textarea>` de JSON crudo en
`views/admin.php:66`).

**Y el corolario que reordena la fase: cinco de los nueve no siembran NI UNA
definicion.** `proveedores`, `colaboradores`, `sistema_seguimientos`,
`gestion_documental` y `docuinmo` no tienen un solo INSERT sobre su tabla de
campos: sus definiciones las crea el administrador en caliente. Lo que si
siembran los cinco son sus **secciones** (`prov_profile_sections`,
`col_profile_sections`, `mod_gestdoc_sections`, `mod_docuinmo_sections`). Asi
que `custom_fields[]` a solas **no les habria servido de nada**, y por eso la
fase entrega DOS claves: `custom_field_sections[]` -etiqueta y orden- y
`custom_fields[]` -definiciones-, independientes entre si.

**El unico precedente vivo de siembra es `energia`, y tres de sus cuatro campos
estan rotos desde que se escribieron.** `20260731_000018` y `20260731_000024`
insertan sobre `client` con SQL crudo: `iban_cliente`, `nacionalidad` y
`tipo_documento_identidad` caen los tres en `identityKind()`, o sea que se
pintan, se rellenan, sale el aviso de exito y su valor **no se escribe nunca**.
El lote 1 cerro esa puerta en `upsertDefinition()`, pero un INSERT crudo no pasa
por ahi. La clave nueva los rechaza —el validador de manifiestos lo dice antes
de produccion— y solo `clasificacion_energia` sobrevive. Es la mejor prueba de
por que el alta tiene que pasar por el servicio y no por SQL.

**Donde se aplica: en `sincronizar()`, no en `instalarModulo()`.** El plan lo
daba por hecho al reves. Medido: `instalarModulo()` no siembra los permisos del
manifiesto —solo se los concede al grupo que pulsa el boton—; quien crea las
filas de `module_group_permissions` es `sincronizarPermisosGrupo()`,
reconciliando en cada llamada. Copiar esa forma es lo unico que cubre la
**actualizacion por ZIP sobre un modulo ya instalado**, que rechaza pasar por
`instalarModulo()` («El modulo ya esta instalado») y solo ejecuta migraciones:
con el alta colgada de la instalacion, un `custom_fields[]` nuevo en la version 2
no habria llegado jamas.

**Que gana en cada columna: el modulo crea, nunca actualiza.** Ni `label`, ni
`sort_order`, ni `section_key`, ni `is_required`, ni `is_active` de una fila que
ya existe. Sin una linea base guardada no se puede distinguir «el administrador
cambio la etiqueta» de «nunca la toco», y reencender en cada sincronizacion un
campo que alguien apago seria peor, porque el CRM sincroniza en cada peticion.
Los dos precedentes del repositorio ya lo hacen asi: `sincronizarPermisosGrupo()`
jamas reescribe `is_allowed`, y el INSERT de `energia` cierra con `ON DUPLICATE
KEY UPDATE id = id`. El precio, dicho: un modulo no puede corregir por manifiesto
la etiqueta de un campo que ya sembro.

**La frontera de superficie**, que es el «lo decidimos nosotros» del usuario:
`CustomFieldSurfaceRegistry::manifestEntityTypeWhitelist()` admite las
superficies **EAV** del core —`client` y `prospect`, no `form`, cuyo esquema es
versionado y donde una definicion EAV se crearia sin error y no se pintaria
nunca— mas las que el propio manifiesto declara en `custom_field_surfaces[]`. La
superficie de otro modulo queda fuera, y una clave que ya tiene otro dueño se
reporta como choque en vez de adoptarse: adoptarla haria que al desinstalar se
borrasen datos ajenos, porque `deleteDefinitionsOwnedByModule()` filtra por
propietario.

**Dos defectos encontrados que la lectura no daba, y NO corregidos:**

- `GestorModulos.php` tiene **catorce `catch (Throwable $e)` muertos**.
  `Throwable` no esta importado y en el namespace `App\Modulos` se resuelve a
  `App\Modulos\Throwable`, que no existe, asi que ninguno atrapa nada. Fuera de
  alcance: son catorce sitios y cambia el manejo de errores del gestor entero.
- La **desinstalacion borra definiciones y valores aunque el usuario pida
  conservar los datos**: el bloque de `deleteDefinitionsOwnedByModule()` corre
  FUERA del `if ($purgeData)`, y el recuento que vuelve en
  `custom_fields_cleaned` no lo pinta ninguna vista. Caracterizado en la prueba
  para que se vea el dia que se toque.

**Lo que esta fase NO hace:** no migra ninguno de los nueve modulos —eso lo
trabaja otro agente sobre `modules/`—, no expone los campos en la API ni en la
app (Fase 6), y no toca `visibility_permission` ni el perfil de prospecto, que
seguian pendientes de la Fase 1.

## Fase 3, medida (2026-09-10). Lo que la medida cambio del encargo, primero

**El encargo de la fase 3 era casi todo falso, y esa es la parte util.** El
encargo pedia, por este orden: (1) el opt-in por contrato, (2) ordenar y
seccionar desde la vista, (3) que lo diseñado se pinte donde toca. Medido en el
arbol antes de tocar nada:

- **(1) ya estaba entera.** `CustomFieldSurfaceRegistry::CORE_SURFACES`
  (`src/CustomFields/CustomFieldSurfaceRegistry.php:131`) declara las tres del
  core; la clave `custom_field_surfaces` del manifiesto es la segunda via; la
  vista NO deriva nada -`views/configuracion_campos.php:79-83` arma la lista con
  `surfaces()` y `resolveEntityTypeFrom()`-; el permiso lo decide la superficie
  (`canManage()`, `:122`); la accion vuelve a cerrar la puerta en el POST
  (`actions/configuracion_campos/save.php:39-45`); y una entidad con
  definiciones y sin declaracion se dice con su cifra en vez de desaparecer
  (`:274-296`). **No habia nada que construir.**
- **(2) ya estaba entera.** La vista edita `sort_order` y `section_key` por
  campo (`views/configuracion_campos.php:495,502,614,621`), declara etiqueta y
  orden de seccion con su ruta propia `action=section_save` (`:369-402`), y
  retirar una seccion no pierde campos porque la tabla es metadato.
- **(2 bis) la Medida 8 esta caducada.** Decia «`configuracion_campos.php` 16
  campos a mano, `custom_field_control.php` 5». Medido hoy con
  `tests/ui_field_handwritten_guard_test.php`: **0 y 0**; los dos ficheros
  aportan 23 y 6 ADOPCIONES de la primitiva. Se migraron por el camino.
- **(3) era lo unico que faltaba, y solo la mitad.** El perfil de prospecto no
  pintaba sus campos: `$prospect_custom_groups` solo se usaba en el modal
  (`views/prospectos.php:4131`) y el mapa de valores solo se cargaba en la rama
  de listado. **Cliente si los pintaba** -con seccion y orden- desde la fase 1.

Asi que la fase 3 no fue construir un disenador: fue **cerrar la unica
superficie del piloto que diseñaba campos y no los enseñaba**, y hacerlo con un
renderizador y no con una segunda copia.

### Lo que entro

1. **`views/partials/custom_field_profile_values.php`**, el renderizador de
   SOLO LECTURA de la ficha: la contraparte de `custom_field_control.php`, que
   es el editable. Contrato de dos variables -`$custom_field_profile_groups` y
   `$custom_field_profile_values`-. La ficha de cliente deja de tener su copia
   escrita a mano (54 lineas menos en `views/partials/clientes/detalle.php`) y
   pasa a delegar; el marcado que emite es el mismo.
2. **El perfil de prospecto pinta sus campos**, con seccion y orden, y con
   acceso directo a la zona. Va FUERA de `#prospect-profile-layout` a proposito:
   `EntityProfileWidgetCatalog` comparte UNA composicion entre las dos fichas
   bajo el ambito `entity_profile`, asi que dar de alta un widget nuevo
   cambiaria tambien la composicion guardada de Clientes.
3. **La puerta de Formularios abria la superficie equivocada.**
   `views/formularios/manage.php:282` llevaba `entity_type=client`: el boton
   «Zona de campos» de Formularios aterrizaba en Clientes. Ahora abre `form`.

### Lo que encontro la PRUEBA y no la lectura

**`upsertDefinition()` no comprobaba la clave repetida.** Sin `id` siempre hace
`INSERT`, asi que una clave ya usada estallaba como `PDOException` contra
`uq_custom_field_entity_key`; el `catch` general de la accion la convertia en
«No se pudieron guardar los campos personalizados», que no dice ni cual es el
problema ni como salir. Y **la prueba que lo cubria pasaba por el motivo
equivocado**: `tests/custom_field_sections_validation_journey_test.php:229`
envolvia la llamada en un `try/catch` y trataba la excepcion de base de datos
como si fuera el rechazo del servicio. Ahora el servicio lo comprueba y lo dice
-en el alta y al renombrar hacia una clave ocupada-, y la prueba exige el
mensaje en vez de aceptar la excepcion. Con el disenador delante el caso deja de
ser raro: invita a nombrar campos en lenguaje natural.

### Lo que esta fase NO hace, y por que

- **El constructor de formularios sigue donde estaba.** Medido, no estimado:
  1.117 lineas de vista con **864 de JavaScript en linea**, endpoint fijo
  (`views/formularios/builder.php:1046`), **22 identificadores de DOM globales**
  en su objeto `els` y **6 islas PHP dentro de las cadenas JS**, asi que no es
  un fichero que se mueva. La respuesta honesta a «los formularios dejan de
  tener constructor y pasan a seleccionar y respuestas» es **no en este lote**:
  es un lote propio, y el propio plan ya lo decia en su matiz 2.
- **Sin arrastrar y soltar, sin vista previa y sin catalogo de tipos con
  icono.** La zona sigue siendo formularios con `sort_order` numerico y dos
  `<textarea>` de JSON crudo. Es lo que hay, y decirlo vale mas que insinuar que
  la fase 3 esta cerrada.
- **Siguen pendientes de la fase 1**: `visibility_permission` (Medida 5) y el
  volcado de `data-custom-fields` en el listado.
- **La API, la app Flutter y el portal siguen sin ver un solo campo** (Fase 6).
