# External Module Dev Guide

Esta guía está pensada para desarrolladores externos que no tienen acceso al código fuente del core.

Lectura complementaria obligatoria antes de construir integraciones no triviales:
- `modules/CORE_CAPABILITIES.md`
- `modules/HOOKS_AND_MOUNTS_CATALOG.md`
- `modules/AI_AGENTIC_RUNTIME.md`
- `modules/MAIL_AND_COMMUNICATIONS_CONTRACT.md`

Al trabajar mediante MCP, leer también `module.assets` y `module.hooks`: el
primero decide qué runtime se puede usar y cómo cargarlo; el segundo declara el
contexto exacto de widgets, cliente y prospecto. La presencia de un vendor en
el CRM no autoriza CDN, copias en el módulo ni acceso directo.

## 1. Contrato de integración

- Runtime de vistas:
  - `GET router.php?view=<view_id>`
- Runtime de acciones:
  - `POST|GET router.php?view=<view_id>&action=<action_id>`
- Permisos:
  - Cada `view` define `permissions`.
  - Cada `action` define `permission` (`view.permiso`) y `methods`.

No usar:
- `router.php?action=<...>&module=<...>` (legacy)
- rutas directas a ficheros del módulo como contrato público.

## 1.1 Modelo mental obligatorio del CRM

Antes de diseñar un módulo, asumir esto:

- el centro funcional del CRM son `clientes` y `prospectos`;
- casi toda operación importante debe poder colgar de una de esas dos entidades o terminar impactándolas;
- tareas, calendario, tickets, presupuestos, contratos, facturación y correo son dominios transversales, no islas separadas.

Preguntas mínimas antes de crear una entidad nueva en un módulo:

- ¿esto pertenece a un cliente, a un prospecto o a ambos?
- ¿esto genera trabajo operativo real y por tanto debería crear tarea real?
- ¿esto es agenda/proyección y por tanto debería reflejarse en calendario?
- ¿esto requiere avisar a un miembro del equipo y por tanto debería pasar por notificaciones del core?
- ¿esto produce documento comercial, contractual o económico que ya existe en el CRM?

Si un módulo no puede responder esas preguntas, normalmente está modelando mal su integración.

## 2. Estructura recomendada

```text
modules/<slug>/
├── manifest.json
├── views/
│   └── *.php
├── actions/
│   └── *.php
├── mounts/
│   └── *.php
└── db/
    ├── install.mysql.sql
    ├── install.sqlite.sql
    ├── uninstall.mysql.sql
    └── uninstall.sqlite.sql
```

Al exportar para instalar por ZIP, comprimir la carpeta del módulo como una única raíz. El paquete debe contener exactamente un `manifest.json`; no comprimir el repositorio completo ni varios módulos juntos.

Las rutas del manifiesto son relativas a su superficie canónica: `views[].file` a `views/`, `actions[].file` a `actions/`, `mounts[].file` a `mounts/` y `hooks[].file` a `hooks/`. **No anteponer esos cuatro directorios** en el valor ni usar `..`: el instalador y el validador rechazan rutas que salgan de esa convención. Cada ID debe ser único dentro de su superficie.

**`public_endpoints[].file` es la excepción y va al revés: DEBE empezar por `public/`.** Su ruta se resuelve contra la raíz del módulo, no contra `public/`. `GestorModulos::normalizarPublicEndpoints()` descarta en silencio —sin log, sin aviso, el endpoint simplemente no existe— cualquier entrada cuyo `file` no empiece por `public/`, y `scripts/validate_module_manifests.php` la marca como error. Escribir `"file": "landing.php"` es el fallo; lo correcto es:

```json
"public_endpoints": [
  { "id": "landing", "title": "Landing pública", "file": "public/landing.php", "methods": ["GET", "POST"] }
]
```

No crear routers, dispatchers, front controllers ni PHP compartido bajo `modules/` o dentro de un módulo. El router del core ya despacha las superficies declaradas en el manifiesto. El archivo histórico `modules/db.php` es solo un harness de preview: no es una API ni un bootstrap válido para módulos nuevos.

Los ficheros de negocio tampoco pertenecen al ZIP del módulo: `modules_custom/<slug>` es código reemplazable. Usar `app_module_upload_dir('<slug>', '<area>')` para archivos operativos persistentes (`uploads/media/<slug>/<area>`) y `app_media()` cuando deban formar parte de Medios/core_media. El CI ejecuta `php scripts/audit_module_storage_paths.php` y rechaza escrituras en `storage/` o `uploads/` del propio módulo.

## 2.1 Seguridad obligatoria para modulos nuevos

- Si el modulo expone `actions/*.php` staff, debe nacer ya con guard comun local:
  - `actions/_guard.php`, o
  - `_common.php` si el modulo adopta de forma consciente ese patron.
- Ese guard solo puede apoyarse en el core real:
  - `db.php`
  - `helpers.php`
  - `auth.php`
  - `src/Modulos/GestorModulos.php`
- Toda action staff fisica debe validar:
  - metodo HTTP permitido,
  - politica `Same-Origin` en mutaciones,
  - usuario autenticado real,
  - modulo instalado/habilitado,
  - acceso del grupo al modulo,
  - permiso granular de la action.
- El slug del modulo debe salir de `manifest.json`.
  - No inferirlo del nombre de carpeta si hay guiones, mayusculas o nombres legacy.
- No usar:
  - `includes/auth.php`
  - `includes/csrf.php`
  - helpers de permisos inventados fuera del runtime real del core.

## 2.2 Distincion obligatoria de superficies

- `actions/*.php`
  - son actions staff internas del CRM;
  - deben ir protegidas por el guard del modulo.
- `public_endpoints`
  - son endpoints publicos o maquina-a-maquina;
  - no deben copiar por defecto el guard staff.
- Si un endpoint publico recibe formularios del navegador y escribe datos:
  - debe exigir `Same-Origin` en mutaciones (`POST`, `PUT`, `PATCH`, `DELETE`);
  - debe usar el helper del core en vez de inventar un control ad hoc.
- Si un endpoint publico necesita `$pdo`, helpers o bootstrap minimo:
  - debe cargar `db.php` y/o `helpers.php` por si mismo con `require_once`;
  - no debe asumir que siempre entrara encapsulado por `router.php`.
- Webhooks, callbacks, firmas o endpoints consumidos por terceros:
  - deben declarar autenticacion propia por token, firma HMAC o contrato equivalente;
  - esa politica debe quedar documentada en el `README.md` del modulo.
- Un módulo no puede reservar aliases del core:
  - `api/v1`
  - `api/openapi.php`
  - `api/docs.php`
  - `api/guide.php`
  - `portal`
  - `admin`
- No crear wrappers físicos en raíz del proyecto para resolver aliases públicos.
  - Evitar patrones tipo `/<alias>/index.php` o marcadores `.nex_public_alias` nuevos.
  - La resolución canónica es `router.php?public_alias=<alias>` y, si se quiere URL limpia, debe hacerlo el rewrite del servidor.
- Antes de dar por bueno un módulo:
  - ejecutar `php scripts/validate_module_manifests.php`;
  - ejecutar `php scripts/audit_public_endpoints.php`;
  - ejecutar `php scripts/audit_public_aliases.php`.
  - ejecutar `php scripts/audit_public_dispatchers.php` para comprobar los wrappers físicos autogenerados si el tenant los usa;
  - si se tocó marcado, ejecutar `php scripts/audit_module_ui_primitives.php <slug>` y comprobar que la cifra no sube respecto a antes del cambio.
  - eso lo comprueba ya el propio validador: `validate_module_manifests.php` compara cada paquete contra su techo grabado en `scripts/module_ui_primitives_baseline.json` y **da error si el paquete empeora**. Un paquete NUEVO tiene techo cero: cualquier desvío lo pone rojo. Tras una mejora, baja el techo con `php scripts/audit_module_ui_primitives.php --escribir-linea-base` (subirlo exige `--motivo="..."`, que queda grabado). Detalles en `modules/README.md`, sección «Trinquete de conformidad de UI».
- Si el cambio también toca endpoints públicos del core fuera de `modules/<slug>/public`:
  - ejecutar `php scripts/audit_external_surfaces.php`.

## 3. Manifest mínimo

```json
{
  "slug": "mi_modulo",
  "name": "Mi Modulo",
  "version": "0.1.0",
  "enabled_by_default": false,
  "views": [
    {
      "id": "mi_modulo_panel",
      "title": "Mi Modulo",
      "file": "panel.php",
      "menu": true,
      "order": 220,
      "permissions": ["ver", "crear"]
    }
  ],
  "actions": [
    {
      "id": "create_item",
      "view": "mi_modulo_panel",
      "file": "create_item.php",
      "permission": "mi_modulo_panel.crear",
      "methods": ["POST"]
    }
  ]
}
```

## 3.1 Reglas del manifiesto que fallan en silencio

Estas reglas las aplica el código de `src/Modulos/GestorModulos.php` y de
`router.php`. Ninguna produce un error visible: el módulo se instala, el
validador pasa, y lo que falla lo hace en ejecución y sin log.

1. **El `id` de una vista sólo admite `[a-z_]`, sin dígitos.** El manifiesto los
   acepta (`/^[a-z0-9_]+$/` en `normalizarManifestExterno()`), pero `router.php`
   sanea el parámetro `view` con `/^[a-z_]+$/` y responde **HTTP 400** a
   cualquier otra cosa. Una vista llamada `mi_modulo_v2` o `panel360` aparece en
   el sidebar, se instala, recibe permisos… y devuelve error en cada petición.
   Hay módulos vivos en ese estado. Escribe `mi_modulo_dos`, no `mi_modulo_2`.

2. **La clave de permiso de una acción o de un mount tampoco admite dígitos.**
   El manifiesto valida `/^[a-z0-9_]+\.[a-z0-9_]+$/`, pero el sembrado de
   `module_group_permissions` (`obtenerPermissionKeysDeManifest()`) filtra con
   `/^[a-z_]+\.[a-z_]+$/`. Una clave con dígitos **nunca recibe fila**, y
   `tienePermiso()` devuelve `false` cuando no hay fila: la acción queda
   denegada para siempre a cualquier grupo que no sea administrador. Como el
   grupo Administrador se salta la comprobación, el fallo no aparece durante el
   desarrollo. Lo mismo vale para los nombres de `views[].permissions`: uno con
   dígitos lo descarta `normalizarPermisos()`, y si se descartan todos la vista
   cae a `['ver']` sin decirlo.

3. **`views[].permissions` vacío descarta la vista entera.** No es un valor por
   defecto: `normalizarManifestExterno()` salta la entrada si `permissions` no
   existe, no es un array o está vacío. Y si con eso el módulo se queda **sin
   ninguna vista válida**, la función devuelve `null` y `obtenerManifiestosExternos()`
   lo ignora: el módulo **desaparece del CRM** —del sidebar, de Configuración >
   Módulos, de la matriz de permisos— sin log ni aviso. Declara siempre al menos
   `"permissions": ["ver"]`.

4. **Una ficha interna declara su padre y su etiqueta.** Para una vista de
   detalle, usar `"menu": false` y `"parent_view": "mi_modulo_lista"`, donde
   el padre es otra `views[].id` del mismo módulo. El normalizador rechaza una
   referencia inexistente o a sí misma y el validador lo informa. Si la página
   representa una entidad concreta, puede emitir dentro de `#main-content` un
   único nodo oculto con `data-workspace-breadcrumb-label="Nombre seguro"`.
   El shell muestra `Módulo / Lista / Nombre seguro`; sin ese nodo conserva el
   `title` estático de la vista. El módulo conserva obtención, autorización y
   escape de ese nombre: el breadcrumb nunca consulta entidades del módulo.

Comprobaciones adicionales que hace el gestor y conviene conocer:

- `install_sql_<driver>.sql` es obligatorio: `instalarModulo()` aborta si falta
  el del motor en uso, aunque el módulo no tenga tablas.
- El troceador de SQL parte por cada `;` de línea, sin conocer literales ni
  `DELIMITER`: un `;` dentro de una cadena rompe el fichero en dos sentencias.
- Sólo se aplican solas las migraciones de `db/migrations/<driver>/*.sql`,
  ordenadas por nombre. Un `.sql` suelto en `db/` no se aplica nunca.
- `icon` de módulo admite guiones; `views[].icon` no: son dos normalizadores
  distintos.
- `hooks/<fichero>.php` debe **devolver un callable**. Un punto de montaje exige
  al menos un punto en su nombre (`sidebar.main`); un anclaje de hook, no.
- `clickup_show` es hoy un no-op en módulos externos: `normalizarManifestExterno()`
  no lo copia al manifiesto normalizado, así que el reparto cae siempre a las
  vistas con `menu: true`.
- `includes/`, `lib/`, `help/` y `assets/` dentro del módulo no los lee nadie del
  core: son convención local y hay que requerirlos a mano. Además `modules/` está
  prohibido por HTTP, así que un `assets/` del módulo no se sirve; sólo `public/`
  es alcanzable, y por el alias generado.

## 3.2 ClickUp Show en el sidebar

Todo módulo externo obtiene por defecto un desplegable ClickUp Show con hasta seis vistas declaradas como `menu: true`, según su `order`. Si necesita priorizar accesos, incluir una vista no principal o definir etiquetas e iconos, puede declarar `clickup_show.links` en el manifiesto:

```json
"clickup_show": {
  "links": [
    { "view": "mi_modulo_panel", "label": "Resumen", "icon": "dashboard", "order": 10 },
    { "view": "mi_modulo_listado", "label": "Ver listado", "icon": "folder", "order": 20 }
  ]
}
```

- `view` debe referenciar una vista del mismo manifiesto; no se aceptan URLs ni acciones arbitrarias.
- El core resuelve las URLs staff y filtra cada enlace por los permisos reales del usuario.
- Si no se declara el bloque, el fallback mantiene el menú básico sin configuración adicional.

> **Estado real hoy: en un módulo externo `clickup_show` no tiene efecto.**
> El validador del manifiesto sí lo comprueba (tipos, vistas existentes,
> duplicados), pero `normalizarManifestExterno()` no copia la clave al
> manifiesto normalizado, así que `resolverEnlacesClickupShow()` nunca la ve y
> siempre cae al reparto automático por `menu: true` y `order`. Declararlo no
> rompe nada; simplemente no cambia el menú. Para priorizar accesos hoy, la
> única palanca real es `menu` + `order` en `views[]`.

## 3.3 `custom_field_surfaces`: declararse editable en la zona de campos

El CRM tiene una **zona de campos** en Configuración (`configuracion_campos`)
donde se diseñan los campos personalizados de una entidad. Quién aparece ahí
**se declara**, no se descubre: tener filas en `custom_field_definitions` no
mete a nadie en la lista, y no tener ninguna no deja a nadie fuera.

Por defecto están las tres superficies del core —Clientes, Prospectos y
Formularios—. Un módulo entra declarando `custom_field_surfaces` en su
`manifest.json`:

```json
{
  "slug": "colaboradores",
  "views": [
    { "id": "colaboradores_perfil",   "file": "perfil.php",   "permissions": ["ver", "editar", "gestionar"] },
    { "id": "col_section_settings",   "file": "ajustes.php",  "permissions": ["gestionar"] }
  ],
  "custom_field_surfaces": [
    {
      "entity_type": "collaborator",
      "label": "Colaboradores",
      "table": "col_colaboradores",
      "identity_column": "id",
      "permission": "col_section_settings.gestionar",
      "renders_at": ["colaboradores_perfil"]
    }
  ]
}
```

Qué es cada clave, y por qué la pide el core:

| Clave | Obligatoria | Para qué la usa el core |
| --- | --- | --- |
| `entity_type` | sí | Es el `entity_type` con el que `CustomFieldService` guarda y lee. `[a-z0-9_]`. No puede ser `client`, `prospect` ni `form`: son del core. |
| `label` | sí | Lo que se lee en el conmutador de superficies de la zona. |
| `table` | sí | De ahí se leen los **campos fijos** que la zona enseña en gris, para que nadie cree un `telefono_2` sin ver que `phone` ya existe. Se lee del esquema vivo. |
| `identity_column` | no (`id`) | La columna cuyo valor acaba en `custom_field_values.entity_id`. Declárala si tu clave primaria no se llama `id`. |
| `permission` | sí | El permiso que protege **esa** superficie. Formato `vista.accion`, y la parte `vista` **tiene que ser una de tus `views[].id`** (ver 3.1, regla 2: una clave fuera de ahí no recibe fila y queda denegada para siempre). |
| `renders_at` | sí | Los `views[].id` donde tu módulo pinta esos valores. Es lo que responde «¿dónde va a aparecer este campo?». Cada id tiene que estar declarado en `views[]`. |

Y lo que el core hace por ti a cambio:

- Tus definiciones viven en `custom_field_definitions` con tu `slug` en
  `owner_module_slug`, así que al desinstalar el módulo el core las limpia solo
  (`deleteDefinitionsOwnedByModule()`). No necesitas tabla propia.
- El renderizador compartido `views/partials/custom_field_control.php` pinta los
  controles con las primitivas de piel del core.
- El permiso lo comprueba el core en el POST de la zona: quien gestione los
  campos de Clientes **no** gestiona por eso los tuyos.

> **Esta clave NO falla en silencio, y es la única del manifiesto que no lo
> hace.** Todo lo demás de 3.1 se descarta sin traza; aquí cada rechazo se
> escribe en el log del servidor con su motivo
> (`normalizarSuperficiesCamposPersonalizados()` en `GestorModulos.php`) y sale
> como **error** en `php scripts/validate_module_manifests.php`. Las dos puertas
> aplican el mismo normalizador
> (`src/CustomFields/CustomFieldSurfaceRegistry::normalizeManifestKey()`), así
> que el validador no puede aprobar lo que el runtime descarta.

Motivos de rechazo, todos con mensaje: la clave no es una lista; la lista está
vacía; `entity_type` inválido o pisando una del core; falta `label`; falta
`table`; `permission` con guiones, mayúsculas o de una vista no declarada;
`renders_at` ausente, vacío o apuntando a una vista que no existe; dos entradas
con el mismo `entity_type`.

Aviso adicional del validador: si la `table` que declaras no aparece en tu SQL
de instalación, la superficie se listará **sin campos fijos**. No bloquea, pero
casi siempre significa que te falta crearla.

### 3.3.1 Lo que el almacén del core te da, y lo único que no

Si vienes de una tabla propia de campos personalizados, esto es lo que el core
cubre ya y lo único en lo que tendrás que ceder.

**Secciones.** Cada definición lleva `section_key` (`[a-z0-9_]`, por defecto
`general`), y la ficha pinta un encabezado por sección. La **etiqueta y el orden**
de una sección se declaran aparte, en `custom_field_sections
(entity_type, section_key, label, sort_order)` —solo eso: no hay `is_active` de
sección, porque apagar una escondería sus campos sin decirlo; lo que apaga un
campo es `is_active` de la definición—, y son **opcionales**:
una sección existe porque un campo la nombra, y sin fila declarada se muestra con
la etiqueta derivada de su clave. Es el mismo modelo que ya pagan
`col_profile_sections`, `mod_docuinmo_sections` y `mod_gestdoc_sections` —columna
en la definición para la pertenencia, tabla aparte para la etiqueta—, sólo que
aquí la tabla no es obligatoria. Retirar una sección **nunca pierde un campo**:
las definiciones conservan su `section_key` y vuelven a la etiqueta derivada.

**Validación declarativa**, en `validation_json` de cada definición:

| Tipos | Reglas |
| --- | --- |
| `text`, `textarea`, `email`, `tel`, `url` | `min_length`, `max_length`, `pattern` (sin delimitadores; el core la ancla) |
| `number`, `integer` | `min`, `max` |
| el resto | ninguna |

Se aplican sobre el valor **ya normalizado**, no sobre lo que llegó del
navegador, así que no pueden contradecir la normalización por tipo. El vacío no
lo gobierna la validación sino `is_required`: vaciar un campo con reglas sigue
siendo posible. Una regla sobre un tipo que no la admite, una clave inventada o
un patrón que no compila **se rechazan al guardar la definición**, con mensaje.

**Tipo `file`.** El valor es el `id` de una fila de `core_media`: una
**referencia**, no una copia, bajo el mismo `custom_fields[<clave>]` escalar. El
core comprueba que ese `id` exista antes de escribirlo y rechaza una referencia
huérfana con su cifra en el mensaje. El control lo rellena con el selector de
Medios que ya existe (`views/partials/media_picker_modal.php`, global
`coreOpenMediaPicker`), así que no necesitas endpoint de subida propio.

**Y lo único en lo que tendrás que ceder: la clave es única por ENTIDAD, no por
sección.** `custom_field_definitions` mantiene `UNIQUE (entity_type, field_key)`.
Si tu tabla llevaba `UNIQUE (seccion, field_key)` —el caso de `docuinmo` y
`gestion_documental`, que además derivan la clave de la etiqueta y por eso
repiten «Superficie» en dos secciones— **esos duplicados no caben** y el segundo
se rechaza con mensaje.

No es una limitación del índice, y por eso no se levanta: el almacén del core
está **direccionado por clave** en todas sus capas —el `name` del control es
`custom_fields[<field_key>]`, y por esa misma clave leen `saveEntityValues()`,
`getEntityValues()`, el JSON de `data-custom-fields` y el JavaScript del
listado—. Con dos definiciones de la misma clave, las dos caerían en **una sola
casilla del POST** y una de las dos se perdería en silencio, que es peor que
rechazarla.

La salida es barata y mecánica: renombra la clave al migrar
(`datos_superficie`, `valoracion_superficie`). Tus valores no se ven afectados
porque las dos tablas los direccionan **por `id` de campo** (`cf[<id>]`), no por
clave.

## 3.4 `custom_fields` y `custom_field_sections`: sembrar tus campos al instalar

3.3 te mete en la zona de campos. Esto te da **de alta las definiciones** sin
tocar SQL, sin tabla propia y sin pantalla de configuración inicial. Es la vía
por la que un módulo dice «estos campos vienen conmigo».

Las dos claves son independientes y las dos son opcionales:

- `custom_field_sections[]` declara **etiqueta y orden** de una sección. Si tus
  campos los crea el administrador en caliente —el caso de `proveedores`,
  `colaboradores`, `gestion_documental`, `docuinmo` y `sistema_seguimientos`,
  que no traen ni una definición sembrada pero sí sus secciones—, esta es la
  única que necesitas.
- `custom_fields[]` declara **definiciones concretas**. Es el caso de `energia`,
  que hoy las siembra con `INSERT` crudo desde sus migraciones.

### Ejemplo completo

```json
{
  "slug": "demo_nomina",
  "name": "Demo Nómina",
  "version": "1.0.0",
  "views": [
    { "id": "nomina_panel", "title": "Panel de nómina", "file": "panel.php",
      "menu": true, "permissions": ["ver", "gestionar"] }
  ],
  "actions": [
    { "id": "guardar", "view": "nomina_panel", "file": "guardar.php",
      "permission": "nomina_panel.gestionar", "methods": ["POST"] }
  ],
  "install_sql_mysql": "db/install.mysql.sql",

  "custom_field_surfaces": [
    { "entity_type": "nomina_empleado", "label": "Empleados de nómina",
      "table": "demo_nomina_empleados", "identity_column": "id",
      "permission": "nomina_panel.gestionar", "renders_at": ["nomina_panel"] }
  ],

  "custom_field_sections": [
    { "entity_type": "nomina_empleado", "section_key": "contrato",
      "label": "Datos de contrato", "order": 10 },
    { "entity_type": "client", "section_key": "facturacion_nomina",
      "label": "Facturación de nómina", "order": 30 }
  ],

  "custom_fields": [
    { "entity_type": "nomina_empleado", "field_key": "convenio",
      "label": "Convenio aplicable", "field_type": "select",
      "options": ["General", "Metal", "Hostelería"],
      "required": true, "section_key": "contrato", "order": 10 },

    { "entity_type": "nomina_empleado", "field_key": "antiguedad_meses",
      "label": "Antigüedad (meses)", "field_type": "integer",
      "validation": { "min": 0, "max": 600 },
      "section_key": "contrato", "order": 20 },

    { "entity_type": "client", "field_key": "centro_coste_nomina",
      "label": "Centro de coste de nómina", "field_type": "text",
      "validation": { "max_length": 40 },
      "settings": { "placeholder": "CC-0001" },
      "section_key": "facturacion_nomina", "order": 40 }
  ]
}
```

### `custom_fields[]`, clave por clave

| Clave | Obligatoria | Qué hace |
| --- | --- | --- |
| `entity_type` | sí | Contra qué superficie escribe. Ver «Dónde puedes sembrar» abajo. |
| `field_key` | sí | `[a-z0-9_]`. Es el `name` del control (`custom_fields[<field_key>]`) y la mitad de la clave única `(entity_type, field_key)`. |
| `label` | sí | Lo que se lee en el formulario y en la ficha. |
| `field_type` | no (`text`) | Uno de los **14** que admite el almacén: `text, textarea, email, tel, url, number, integer, date, datetime, bool, select, multiselect, json, file`. **No se degrada**: si escribes `checkbox`, `dropdown`, `phone` o `si_no` —los nombres de los otros vocabularios de este CRM— el manifiesto se rechaza con la lista buena. |
| `options` | sólo `select`/`multiselect` | Lista JSON de verdad (`["A","B"]`), no una cadena con JSON dentro. Un `select` sin ella se rechaza: se pintaría vacío. |
| `required` | no (`false`) | Booleano. Obligatoriedad al guardar la ficha. |
| `order` | no (`100`) | Entero. Orden dentro de la sección. |
| `section_key` | no (`general`) | `[a-z0-9_]`. Nombra una sección; si no está en `custom_field_sections[]` se pinta con la etiqueta derivada de la clave (aviso del validador, no error). |
| `settings` | no | Objeto JSON. Claves que el core lee hoy: `placeholder` y `transfer_on_conversion`. |
| `validation` | no | Objeto JSON con las reglas de 3.3.1. Una regla que el tipo no admite se rechaza. |

`is_active` no se declara: una definición sembrada nace activa. Apagarla es cosa
del administrador desde la zona, y el módulo **no la vuelve a encender**.

### `custom_field_sections[]`, clave por clave

| Clave | Obligatoria | Qué hace |
| --- | --- | --- |
| `entity_type` | sí | Misma frontera que arriba. |
| `section_key` | sí | `[a-z0-9_]`. |
| `label` | sí | La etiqueta visible. Sin ella la clave no aporta nada que la etiqueta derivada no diera ya, así que se rechaza. |
| `order` | no (`100`) | Entero. |

### Dónde puedes sembrar

Sólo dos conjuntos, y el resto se rechaza con mensaje:

1. **Las superficies EAV del core**: `client` y `prospect`. Es lo que hace hoy
   `energia` con los campos de titular. `form` **no** entra: su esquema vive
   versionado en `mod_form_versions`, y una definición EAV apuntada ahí se
   crearía sin error y no se pintaría nunca.
2. **Las superficies que tú declaras** en tu propio `custom_field_surfaces[]`.

La superficie de **otro** módulo y un `entity_type` que nadie ha declarado
quedan fuera. Si tu `custom_field_surfaces[]` es inválida, sus campos tampoco
entran: la superficie que no cuenta no habilita nada.

### Qué pasa al reinstalar, actualizar y desinstalar

**El alta la hace la sincronización, no el botón de instalar.** Es deliberado:
una actualización por ZIP sobre un módulo ya instalado no vuelve a pasar por la
instalación, así que un `custom_fields[]` nuevo en tu versión 2 no llegaría
nunca si colgase de ella. Tal como está, aparece en la siguiente sincronización.

**El módulo crea; nunca actualiza.** Si la fila `(entity_type, field_key)` no
existe, se crea entera con lo que declaras. Si ya existe y es tuya, **no se
toca ni una columna**: ni `label`, ni `order`, ni `section_key`, ni `required`,
ni `is_active`. Lo mismo con la etiqueta de una sección ya declarada.

El motivo es que sin guardar una línea base no hay forma de distinguir «el
administrador cambió la etiqueta» de «el administrador nunca la tocó», y pisar
la primera borra trabajo sin preguntar; reencender en cada sincronización un
campo que alguien apagó sería peor todavía, porque el CRM sincroniza en cada
petición. Es el mismo criterio con el que el core siembra permisos
(`sincronizarPermisosGrupo()` inserta la fila que falta y jamás reescribe
`is_allowed`) y el que ya usa `energia` (`ON DUPLICATE KEY UPDATE id = id`).

**El precio, dicho claro: no puedes corregir por manifiesto la etiqueta de un
campo que ya sembraste.** Renombra la clave, o pídeselo al administrador.

**Si la clave ya es de otro dueño** —del core o de otro módulo— no se adopta ni
se calla: se escribe el choque en el log del servidor con los dos propietarios.
Adoptarla sería peor: al desinstalarte, el core borra por `owner_module_slug` y
se llevaría datos ajenos.

**Al desinstalar**, el core borra tus definiciones y **sus valores** por
`owner_module_slug`. Ojo con esto, porque hoy ocurre **incluso si el usuario
pide conservar los datos del módulo** (`purgeData: false` no cubre las tablas
core de campos): un campo con datos de cliente dentro se va con el módulo. El
recuento vuelve en `custom_fields_cleaned` del resultado, pero ninguna vista lo
pinta todavía.

### Qué falla, y cómo te enteras

Como en 3.3, **estas dos claves no fallan en silencio**: cada rechazo se escribe
en el log del servidor y sale como **error** en
`php scripts/validate_module_manifests.php`. Las dos puertas usan el mismo
normalizador (`CustomFieldService::normalizeManifestDefinitions()` y
`::normalizeManifestSections()`), así que el validador no aprueba lo que el
runtime descarta.

Y hay una diferencia deliberada con `custom_field_surfaces`: **si una entrada de
`custom_fields[]` es inválida, no se aplica ninguna**. Media declaración de
campos es peor que ninguna —un formulario al que le faltan tres de cinco parece
completo y no lo está—. Las superficies sí son independientes entre sí, y allí
el descarte es por entrada.

Motivos de rechazo, todos con mensaje:

- la clave no es una lista, o está declarada y vacía;
- `entity_type` inválido, o fuera de tu frontera;
- `field_key` o `section_key` con mayúsculas, guiones o acentos;
- `label` vacío;
- `field_type` que no existe (te dice los 14 que sí);
- `select`/`multiselect` sin `options`; `options` que no es lista; `settings` o
  `validation` que no son objeto;
- una regla de `validation` que el tipo no admite, un `pattern` que no compila,
  `max_length < min_length` o `max < min`;
- dos entradas con el mismo `(entity_type, field_key)`, o dos secciones con el
  mismo `(entity_type, section_key)`.

**Y uno que sólo ves en ejecución**: la trampa de identidad. `upsertDefinition()`
rechaza toda clave o etiqueta que se lea como **tipo de documento**,
**nacionalidad** o **IBAN**, porque esos tres viven en columnas nativas de
`clients`/`prospects` y un campo personalizado con ese nombre se pinta, se
rellena, sale el aviso de éxito y su valor **no se guarda**. El validador de
manifiestos lo avisa también, para que no lo descubras en producción. Si vienes
con campos así, sácalos: el dato ya tiene sitio en la ficha.

## 4. Llamadas frontend recomendadas

### 4.1 Cargar vista por HTMX

```html
<button
  hx-get="router.php?view=mi_modulo_panel"
  hx-target="#main-content"
  hx-swap="innerHTML"
>
  Abrir modulo
</button>
```

### 4.2 Enviar acción

```js
fetch('router.php?view=mi_modulo_panel&action=create_item', {
  method: 'POST',
  body: new FormData(document.getElementById('form-item'))
});
```

## 4.3 Navegación SPA staff

El shell staff funciona como una SPA progresiva con carga parcial por HTMX.

Reglas:

- la vista del módulo debe poder renderizarse correctamente al entrar directa por `router.php?view=<view_id>`;
- también debe sobrevivir a swaps HTMX sin duplicar listeners;
- no asumir recarga completa del documento para inicializar JS;
- no montar listeners globales repetidos en cada swap;
- si el módulo actualiza parte de su propia UI, preferir targets locales.

Patrón seguro:

```html
<section id="mi-modulo-root">
  ...
</section>
<script data-fragment-script="mi-modulo-init">
(function () {
  const root = document.getElementById('mi-modulo-root');
  if (!root || root.dataset.initialized === '1') return;
  root.dataset.initialized = '1';
  if (window.CoreSelect) window.CoreSelect.mount(root);
  if (window.CoreFilePond) window.CoreFilePond.mount(root);
  if (window.CoreMask) window.CoreMask.mount(root);
})();
</script>
```

## 4.4 PWA y push

El shell staff puede registrar service worker y push.

Qué sí puede asumir un módulo:

- existe runtime PWA común;
- las push pertenecen al sistema global de notificaciones;
- un módulo puede originar eventos notificables, pero no debe registrar por su cuenta otro service worker.

Qué no debe hacer:

- no registrar un segundo service worker;
- no pedir permisos push con lógica propia duplicada;
- no inventar badges aislados fuera del sistema global del CRM.

## 5. JS en vistas HTMX (regla importante)

Cuando la vista entra por fragmento HTMX, inicializa JS con script marcado:

```html
<script data-fragment-script="mi-modulo-panel">
(function () {
  if (window.__miModuloPanelInit) return;
  window.__miModuloPanelInit = true;
  // init JS aqui
})();
</script>
```

Para Alpine:

```html
<div x-data="miModuloPanel()"></div>
<script data-fragment-script="mi-modulo-alpine">
window.miModuloPanel = window.miModuloPanel || function () {
  return { q: '', save() {} };
};
if (window.Alpine) {
  Alpine.data('miModuloPanel', window.miModuloPanel);
}
</script>
```

## 6. Mount points soportados

- `sidebar.main`
- `admin.settings.modules`
- `dashboard.widgets`
- `client.profile.panels`
- `layout.widgets` (widgets para layout editor)
- `calendar.providers` (si el módulo aporta eventos al calendario)

Para semantica, limites y anchors IA:
- ver `modules/HOOKS_AND_MOUNTS_CATALOG.md`

## 6.0 Cliente y prospecto: relación, panel y conversión

Un módulo **no consulta las tablas `clients` o `prospects`**, no usa el buscador
interno del core y no envía la key de API al navegador. Las dos entidades
principales del CRM llegan por tres caminos distintos, y elegir mal el camino
es el error más repetido de los módulos externos.

### a) Una RELACIÓN: tu registro apunta a un cliente o a un prospecto

Cuando tu entidad guarda a quién pertenece, declara el campo como relación en
tu `module_spec` y deja que el backend genere la columna, el selector y la
revalidación:

```json
{ "key": "cliente", "label": "Cliente", "type": "relation", "target": "client" }
```

Sólo existen dos destinos: `client` y `prospect`. El contrato es
`crm://developer/contracts/module.relations`, y de él salen tres reglas que no
son opcionales:

1. **Guarda sólo el id.** Tu tabla tiene `<campo>_id` entero y nada más. La
   etiqueta es presentación: no se persiste, no se recibe del navegador y no se
   reconstruye desde un valor guardado.
2. **El selector es `CoreEntitySelect`**, que habla con `router.php` con la
   sesión staff. Nunca lleva Bearer, API key, SQL, rutas ni un catálogo
   completo dentro del HTML.

   ```html
   <div data-core-entity-select data-core-entity-target="client" data-core-entity-name="cliente_id"></div>
   ```

3. **La action vuelve a resolver en servidor.** Con `ModuleEntityRelationService`
   y el grupo de la sesión: un id inexistente, de otro destino o que ese usuario
   no puede ver se rechaza ahí, no en el navegador. La búsqueda exige 2
   caracteres y devuelve como mucho 10 resultados; la identidad que entrega es
   mínima —`entity_type`, `id`, `label`, `secondary`— y nunca datos sensibles.

Al **editar**, el servidor resuelve otra vez el id y sólo entonces entrega
`data-core-entity-label`. Si el usuario perdió el permiso, el selector aparece
vacío: eso es correcto, no un fallo.

### b) Un PANEL CONTEXTUAL: tu módulo se asoma dentro de una ficha abierta

Aquí no hay selector: la ficha ya sabe de quién habla y te lo pasa por
contexto.

| Point | Variable que recibes |
| --- | --- |
| `client.profile.panels` | `module_mount_client_id` |
| `prospect.profile.panels` | `module_mount_prospect_id` y `module_mount_client_id` |

El mount lee esa variable y filtra **tu** tabla por ella. No la recibas por la
URL, no la deduzcas del referer y no consultes la ficha para completarla: si
necesitas un dato del cliente que el contexto no entrega, ese dato no es tuyo.

### c) La CONVERSIÓN: un prospecto convertido son dos contextos, no uno

Cuando un prospecto se convierte en cliente, el CRM no traslada tus paneles ni
reescribe tus relaciones. Por eso `prospect.profile.panels` entrega **las dos**
variables: `module_mount_prospect_id` sigue identificando al prospecto y
`module_mount_client_id` aparece cuando ya existe el cliente resultante.

La consecuencia práctica: si tu módulo tiene que seguir el rastro de los dos
lados, **guarda las dos relaciones de forma explícita** —un campo con
`target: prospect` y otro con `target: client`— en vez de intentar adivinar
una desde la otra. Una consulta implícita «del prospecto a su cliente» no
existe en el contrato público, y un módulo que la invente se rompe en el
momento en que el core cambia su forma interna de registrar la conversión.

### Qué rechaza el validador

`validate_module` es estático y aun así detecta el patrón mal hecho: un
`target` que no sea `client` o `prospect`, un mount en un point no publicado,
una variable de contexto que ese point no entrega y una tabla que tu módulo
consulta sin haberla creado en **los dos** instaladores. Pide la receta con
`resolve_module_recipe(profile, capabilities)` —las capacidades
`relations.client`, `relations.prospect`, `mount.client_profile` y
`mount.prospect_profile` devuelven contrato, point, contexto y criterio de
aceptación— antes de escribir el primer archivo.

## 6.1 Calendario: cómo proyectar contenido del módulo

Si el módulo necesita aparecer en el calendario, debe tratar `calendar.providers` como una proyección del dominio, no como un almacén alternativo.

Sirve para:

- vencimientos;
- reservas;
- renovaciones;
- mantenimientos;
- hitos de expediente;
- entregas o checkpoints.

No sirve para:

- simular tareas del CRM;
- guardar comentarios;
- usar el calendario como tabla genérica de fechas.

Reglas prácticas:

- si la acción requiere ejecución por staff, crear o vincular tarea real;
- si solo hace falta visibilidad temporal, proyectar evento al calendario;
- el evento proyectado debe llevar contexto útil: tipo, título, fecha, owner, entidad vinculada y destino de clic;
- si existe vínculo con cliente o prospecto, debe ser explícito y navegable.
- el provider recibe `month_start` y `month_end` en `$calendar_provider_context`: la consulta del módulo debe acotarse a ese rango y devolver solo eventos que lo intersecten. No cargar el histórico completo ni delegar el filtrado al navegador.

Payload semántico recomendado para un proveedor:

```json
{
  "id": "mi_modulo:hito:42",
  "title": "Renovación póliza",
  "start": "2026-07-20 10:00:00",
  "end": "2026-07-20 11:00:00",
  "allDay": false,
  "type": "event",
  "source": "mi_modulo",
  "url": "router.php?view=mi_modulo_panel&item=42",
  "extendedProps": {
    "client_id": 15,
    "prospect_id": null,
    "owner_user_id": 8,
    "kind": "renewal",
    "summary": "Renovación anual pendiente de confirmación"
  }
}
```

Aunque la forma final pueda variar según el provider, la semántica debe mantenerse: identidad estable, fechas correctas, destino de clic y relación con cliente/prospecto.

## 6.2 Notificaciones: cómo avisar al equipo

El canal común es `core_notify(...)`.

Contrato público disponible:

```php
core_notify(?int $userId, string $message, string $type = 'info', ?string $href = null, array $meta = []): void
```

Uso recomendado:

- avisar a un miembro del staff de algo que requiere atención;
- reflejar eventos operativos del módulo en campana/sidebar/toasts/push según política global;
- enlazar a la pantalla donde el usuario puede actuar.

Ejemplo:

```php
core_notify(
    (int) $responsableId,
    'Nuevo expediente pendiente de revisión',
    'warning',
    'router.php?view=mi_modulo_panel&case_id=' . (int) $caseId,
    [
        'module' => 'mi_modulo',
        'entity_type' => 'case',
        'entity_id' => (int) $caseId
    ]
);
```

Reglas:

- no emitir notificaciones por ruido;
- priorizar avisos accionables;
- si el aviso va dirigido a una persona concreta, pasar su `userId`;
- si hay CTA posible, usar `href`;
- `meta` debe ser compacto y semántico, no un volcado de columnas.

Casos típicos donde sí notificar:

- asignación a miembro del staff;
- mención operativa relevante;
- vencimiento importante;
- error de integración que bloquea trabajo;
- alta de elemento que requiere revisión humana.

Casos donde no conviene notificar por campana:

- cada pulsación menor del usuario;
- cambios cosméticos;
- eventos de sistema sin acción asociada.

## 7. Stack UI del core reutilizable

### Primitivas de piel (leer antes de escribir marcado)

La piel de un botón, un campo, una insignia o un elemento seleccionable **no se
escribe a mano**. `helpers.php` —que `router.php` ya cargó antes de incluir la
vista— expone:

- `ui_button_classes($variant, $size, $iconOnly)`
- `ui_field_classes($variant, $size, $width)`, `ui_field_label_classes($size)`,
  `ui_field_help_classes($size)`
- `ui_badge_classes($tone, $variant, $size)`, `ui_badge_state_classes($domain, $state, …)`,
  `ui_render_badge($label, …)`
- `ui_selectable_classes($shape)` + `ui_selected_attribute($activo, $modo)`, con
  `ui-selectable-track` en el contenedor

y los partials declarativos `views/partials/core_form_field.php`,
`views/partials/core_action.php` y `views/partials/module_hero.php`.

Prohibido, y los cuatro fallan sin ningún error: escribir la piel a mano; usar
matices de la paleta de Tailwind (`bg-emerald-500/10`) en vez de tonos
semánticos; componer una clase por interpolación (`'bg-' . $tono`), que Tailwind
no extrae; y llamar a una primitiva dentro de un `<script>` sin imprimirla, que
convierte el bloque entero en un `ReferenceError`.

**Ningún otro módulo de `modules/` sirve de ejemplo**: ninguno de los 86 usa las
primitivas. Copia de `modules/_plantilla/`.

### Informe de conformidad: qué está mal y en qué línea

Las cuatro prohibiciones de arriba —y el campo, el botón, la insignia y el
estado seleccionado escritos a mano— las mide un informe que consume **el mismo
criterio que las guardas del core**, no uno propio:

```
php scripts/audit_module_ui_primitives.php <slug>
```

- sin argumento: resumen de todos los módulos, ordenado por magnitud;
- con un slug: fichero y línea de cada desvío, agrupado por tipo y por fichero,
  con la primitiva que lo cierra;
- `--all` vuelca todas las líneas; `--limit=N` y `--ficheros=N` ajustan el
  detalle; `--json` para consumo automático;
- `--strict` sale 1 si hay algún desvío. **Sin `--strict` siempre sale 0**: es
  un informe, no una puerta.

Mira `views/`, `mounts/`, `hooks/`, `actions/` y `lib/` del paquete. Deja fuera
`public/` —un endpoint público sirve su propio documento HTML, sin tema ni
hojas del design system, y ahí la primitiva emitiría clases sin nada detrás— y
`tools/`, que son arneses de prueba.

`modulo-prueba` y `_plantilla` salen a **cero**: son la referencia de cómo se ve
un paquete conforme. Si tu módulo devuelve miles de desvíos, ataca por tipo y
por fichero —el informe los ordena por carga—, no línea a línea.

El campo tiene **cuatro** ejes —`ui_field_classes($variant, $size, $width,
$family)`—, y el de ancho y el de familia existen porque una utilidad escrita al
lado de la primitiva sólo gana si Tailwind la emite después: `w-full` y
`font-sans` de la primitiva se emiten **después** de `w-24` y `font-mono`.

El contrato completo, con ejemplos copiables, está en
`modules/STACK_CORE_UI.md#primitivas-de-piel-del-core-obligatorio-antes-de-escribir-marcado`.
Y si vas a migrar campos que ya existen escritos a mano —adopción falsa,
utilidades inertes en las dos direcciones, los seis casos en los que NO se migra
y cómo verificarlo—: `modules/STACK_CORE_UI.md#migrar-un-campo-escrito-a-mano`.

### Librerías disponibles

Disponible para módulos en shell staff:

- EditorJS
- Tagify
- FullCalendar
- Excalidraw
- Apache ECharts mediante `CRMECharts` (renderer único de gráficas)
- Tailwind
- List.js
- Alpine.js
- Leaflet (bajo demanda mediante `CRMAssetLoader.load('geo')`)
- Three.js (runtime local compartido mediante `CRMAssetLoader.load('three')` y `CoreThree.load()`)
- Gridstack.js
- Rete.js
- core-qr
- Tabulator

Referencia de uso: `modules/STACK_CORE_UI.md`.

## 7.2 Regla de oro de librerías

- si existe wrapper `window.Core*` o runtime `window.CRM*`, usarlo antes que tocar la librería raw;
- no asumir que una librería vendor está cargada por la shell: solicitar primero el asset documentado con `window.CRMAssetLoader.load('<asset>')`;
- para mapas, declarar `core.geo.leaflet` y ejecutar `await window.CRMAssetLoader.load('geo')` antes de acceder a `window.CoreGeoMap` o `window.L`;
- para escenas 3D, declarar `core.visual.three`, ejecutar `await window.CRMAssetLoader.load('three')` y después `await window.CoreThree.load()`; el vendor permanece en `assets/vendor/three/` y no se copia al módulo;
- el catálogo completo de wrappers y assets diferibles (`editorjs`, `filepond`, `flatpickr`, `imask`, `echarts`, `gridstack`, `geo`, `motion`, `confetti`, `three`) vive en `modules/CORE_CAPABILITIES.md`;
- los wrappers `CoreRichEditor`, `CoreFilePond`, `CoreSelect`, `CoreDatepicker`, `CoreMask`, `CRMECharts`, `CoreMotion`, `CoreConfetti` y `CorePines.copyText()` deben preferirse a las APIs raw;
- no inyectar CDNs alternativos;
- no duplicar bundles equivalentes dentro del módulo;
- toda librería debe poder remontarse tras `htmx:afterSwap`.

## 7.3 Adopción UIX por familia

Si el módulo tiene vistas staff, su `README.md` debe indicar qué familias UIX
consume:

- `adopted`: usa la primitive o compositor oficial.
- `compatible`: markup local alineado con Theme V2, HTMX y wrappers públicos.
- `legacy`: deuda temporal con siguiente lote identificable.
- `exception`: motor especializado justificado, como FullCalendar, Tabulator,
  mapas, drag and drop, canvas o editor visual.

Antes de crear una alternativa local, revisar `modules/STACK_CORE_UI.md`.
CoreHero, CoreList, CoreForm/CoreAction, CoreSelect, CorePines, CoreStates,
Theme V2 y los wrappers públicos tienen prioridad sobre markup o JavaScript
vanilla del módulo.

## 7.1 Contratos funcionales del core que deben respetarse

- Si el modulo crea trabajo operativo, debe preferir tareas reales del CRM.
- Si el modulo proyecta agenda, debe usar calendario como proyeccion o agenda real, no como almacen arbitrario.
- Si el modulo necesita contratos, presupuestos o facturacion, evaluar primero las capacidades compartidas del CRM antes de duplicar entidades.
- Si el modulo toca correo, documentar si usa salida, entrada o flujo bidireccional y alinearlo con la capa comun.
- Si el modulo aporta contexto a IA, debe hacerlo con hooks `ai.context.*` y bloques de negocio compactos.

Referencia:
- `modules/CORE_CAPABILITIES.md`
- `modules/AI_AGENTIC_RUNTIME.md`
- `modules/MAIL_AND_COMMUNICATIONS_CONTRACT.md`

## 8. Checklist antes de entregar

- `php -l` en `views/`, `actions/`, `mounts/`.
- Manifest válido.
- No rutas legacy `module=<slug>`.
- No dependencia de ficheros internos del core.
- `actions/*.php` protegidas por guard comun si son actions staff.
- `public_endpoints` separados de actions staff y con politica de autenticacion propia si aplican.
- Los `public/*.php` con formularios del navegador fuerzan `Same-Origin` en mutaciones.
- Los `public/*.php` que usan BD/helpers son autocontenidos y no dependen del router para bootstrapping basico.
- Si el cambio alcanza `payments_webhook.php`, `contracts_sign.php`, `actions/booking/public_*` o webhooks raíz equivalentes, también debe pasar `scripts/audit_external_surfaces.php`.
- Scripts HTMX inicializan sin duplicar listeners.
- UI usa tokens/tailwind del shell, sin CSS acoplado al core.
- README del módulo declara adopción UIX o excepción para las familias tocadas.
- Si el módulo avisa a staff, usa `core_notify(...)` en vez de un sistema propio.
- Si el módulo proyecta agenda, usa `calendar.providers` y no un calendario paralelo.
- Si el módulo toca cliente o prospecto, documenta esa relación en su `README.md`.

## 9. Regla de documentacion para modulos externos

Cuando el trabajo sea local a un módulo externo, la documentación principal debe quedarse dentro del propio módulo.

Estructura recomendada:

```text
modules/<slug>/
├── README.md
├── CHANGELOG.md
└── BITACORA.md
```

Uso recomendado:
- `README.md`: alcance estable, vistas, acciones, datos y contratos del módulo.
- `CHANGELOG.md`: hitos y cambios del módulo.
- `BITACORA.md`: continuidad inmediata y siguiente paso exacto, si el módulo está en desarrollo activo.

No usar `PROMPTS/bitacora_sesion.txt` ni `PROMPTS/changelog_impacto.txt` para detalle operativo interno del módulo salvo que el cambio afecte:
- contratos compartidos,
- integración con auth/portal/pagos/core,
- mounts globales,
- arquitectura o reglas transversales.

### 9.1 Obligación de documentación distribuible

La documentación de un módulo debe servir a un desarrollador que solo recibe `modules/` y no puede abrir `PROMPTS/` ni inspeccionar el core.

- Actualizar `README.md` cuando cambien contratos estables: manifest, vistas, acciones, endpoints públicos, permisos, entidades, migraciones, dependencias del core, instalación o actualización.
- Actualizar `CHANGELOG.md` cuando haya un hito entregable, cambio compatible/incompatible o paso de upgrade útil.
- Actualizar `BITACORA.md` solo para estado de relevo y siguiente paso; no copiar ahí el contrato técnico.
- Documentar una excepción o dependencia que no esté publicada antes de apoyarse en ella; no asumir que el desarrollador externo conoce internals del core.
# API modular para integraciones y agentes

Cuando un módulo deba exponer una capacidad a una API key o a un agente, debe declarar `module_api` v1, no reutilizar una action staff ni crear un endpoint global. La especificación y el ejemplo completo están en `modules/CONTRATO_MODULE_API.md`.

- Declara scopes exclusivamente como `module:<slug>:…`.
- Declara cada operación con método, scope, riesgo, confirmación y esquema de entrada.
- Implementa solo `api/provider.php`, que devuelve un callable; el core comprueba módulo activo, método y scope antes de ejecutarlo.
- Si el proveedor debe aislarse del proceso CRM, declara `provider.transport: "remote_http"`; no incluyas URL ni secreto en el manifiesto. El operador configura `MODULE_<SLUG>_RPC_URL`, `MODULE_<SLUG>_RPC_SECRET` y `MODULE_RPC_ALLOWED_HOSTS`; el servicio valida la firma HMAC, el timestamp y responde el contrato JSON documentado en `CONTRATO_MODULE_API.md`.
- Declara webhooks, pero valida HMAC/tokens, deduplica y encola en la frontera pública del módulo. Nunca expongas credenciales de proveedor en el manifiesto, payload ni logs.
