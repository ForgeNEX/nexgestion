# Adaptación MCP para autonomía verificable de agentes

Estado: activo · Inicio: 2026-09-13 · Sustituye la fase de aceptación ciega del plan MCP base.

## Objetivo

Eliminar las suposiciones que impidieron a un agente crear un CRUD instalable:
el agente debe poder conocer sus permisos, inspeccionar su workspace, consumir
schemas completos, validar por niveles y demostrar ejecución aislada antes de
que un usuario instale manualmente el módulo.

El usuario objetivo es un **vibecoder**: expresa el resultado funcional y no
conoce rutas, PDO, guards, HTMX, CoreList, manifests, drivers SQL ni lifecycle
de módulos. La IA conectada tampoco debe reconstruir esos contratos por
intuición. El MCP traduce la intención a capacidades públicas, genera el
pegamento repetible y bloquea una entrega incoherente antes de la instalación.

## Decisiones no negociables

- El workspace remoto continúa en `modules_custom`; el MCP no modifica core.
- Instalar, activar, desactivar y cargar el ZIP siguen siendo gestos manuales
  de la sesión Módulos. Ninguna tool nueva los ejecuta en remoto.
- Todo contrato del core que necesite un módulo se publica como descriptor,
  schema, receta o harness; nunca mediante lectura del código privado.
- Todo el conocimiento debe ser descubrible, pero el agente recibe por defecto
  sólo el contexto aplicable a su receta para no enterrar reglas críticas en un
  manual gigante.
- PHP de un módulo no instalado nunca se ejecuta dentro de PHP-FPM ni con
  secretos, red o datos reales del tenant. El smoke runtime requiere aislamiento
  efectivo; si no está disponible, se informa `not_available`, no un falso pass.
- Las tools existentes mantienen compatibilidad. Las respuestas nuevas usan
  datos estructurados además del bloque de texto compatible con clientes MCP.
- Cada hito se entrega en un commit exclusivo y preserva cambios ajenos del
  árbol. No se mezclan refactors de core ni módulos de negocio.

## Estados de entrega

El MCP distinguirá estados que hoy aparecen mezclados bajo `valid=true`:

1. `draft`: workspace editable, todavía sin garantías.
2. `static_valid`: manifiesto, fuentes y contratos estáticos coherentes.
3. `installable`: scripts aplicables y paquete estructuralmente instalable.
4. `executable`: vistas y acciones superan el smoke aislado.
5. `runtime_observed`: el módulo instalado manualmente coincide con el hash
   validado y no registra un fallo atribuible pendiente.
6. `package_attested`: el índice del ZIP local recibió la atestación vigente;
   no implica instalación ni activación.

Una tool no puede elevar el estado si alguna compuerta anterior quedó
`failed` o `not_run`.

## Superficie autorizada del plan

- Runtime MCP: `api/resources/McpDeveloperResource.php` y schemas OpenAPI
  generados desde sus definiciones.
- Servicios públicos: `src/Modulos/Developer/`.
- Scaffold y documentación distribuible: `modules/_plantilla/` y documentos
  públicos de `modules/` ya registrados como resources MCP.
- Validadores/generadores: `scripts/` exclusivamente cuando sean propietarios
  del contrato modular o MCP.
- Pruebas: `tests/mcp_*` y fixtures nuevos, aislados de módulos reales.
- Operación del runner: `docker/` sólo en el hito de sandbox y sin cambiar la
  publicación, proxy o lifecycle de tenants.
- Documentación canónica: este plan, `.voktty/domains/MODULOS.md`, mapa,
  framework y continuidad cuando el hito cambie efectivamente esos contratos.

Quedan fuera: instalar o activar por MCP, exponer logs globales, purgar OPcache,
dar acceso arbitrario al filesystem, permitir lectura de core, modificar
`test/control_mantenimientos` o convertir el MCP en un editor general del CRM.

## Hitos

### MCPADAPT-010 — Observabilidad y permisos del workspace

- [x] Publicar `developer:module:read` sin ampliar escritura.
- [x] Añadir contexto de autorización, lista, manifiesto/índice y lectura
  acotada de módulos custom mediante la misma guardia anti-traversal.
- [x] Convertir errores de scope de tools en payloads estructurados con
  `required_scope`; sincronizar OpenAPI, instrucciones y UI de configuración.
- [x] Probar que todo resource anunciado por MCP es legible.

Checkpoint: después de scaffold, un agente puede comprobar permisos, leer el
manifiesto y hashes, y corregir un archivo sin adivinar tools ni rutas.

### MCPADAPT-020 — Schemas instalables y navegación canónica

- [x] Derivar schemas completos de `views`, `actions`, `mounts`, permisos y
  `module_api` desde el normalizador/validador canónico.
- [x] Publicar ejemplo pequeño instalado en CI: sidebar navegable con fallback,
  vista, acción POST y scripts por driver.
- [x] Documentar que `module_api` es opcional y publicar un ejemplo separado
  cuando se necesite.

Checkpoint: el manifest y el sidebar no dependen de prueba y error.

### MCPADAPT-030 — Contrato de datos de módulos

- [x] Inventariar bootstrap, guard, CSRF, transacciones, consultas, respuestas
  HTMX y compatibilidad MySQL/SQLite existentes.
- [x] Exponer sólo la interfaz pública ya comprobada como `module.data`; no
  crear una API paralela ni dar conexión cruda al agente.
- [x] Añadir un CRUD de referencia con persistencia, búsqueda, paginación,
  permisos y mensajes.

Checkpoint: un módulo externo implementa CRUD real sin leer internals del core.

### MCPADAPT-035 — Receta CRUD inspeccionable

- [x] Publicar una receta MCP que enumere los archivos canónicos del scaffold,
  el scope de lectura requerido y las guías públicas que debe consultar un
  agente antes de escribir UI o datos.
- [x] Hacer que las instrucciones copiables y el workflow incluyan la lectura
  efectiva del workspace y de la guía UI, en vez de sólo nombrar primitives.

Checkpoint: con `developer:module:read`, un agente puede llegar a un CRUD
canónico desde `resources/list` sin adivinar archivos, helpers ni ejemplos.

### MCPADAPT-036 — Navegación primaria única

- [x] Decidir y documentar la relación entre `views[].menu` y `sidebar.main`.
- [x] Evitar que la plantilla o un módulo nuevo declare dos entradas primarias
  para la misma vista; validar esa incoherencia antes de instalar.

Checkpoint: un módulo nuevo aparece una única vez y con jerarquía consistente
en el sidebar staff.

### MCPADAPT-037 — Conexión de datos contractual

- [x] Publicar el contexto PDO real entregado por el router a vistas y actions,
  sin introducir una API paralela ni permitir acceso a tablas core.
- [x] Exigir que el scaffold y la receta usen esa única forma documentada.

Checkpoint: un agente no busca globals alternativos ni inventa un conector.

### MCPADAPT-040 — Validación semántica estructurada

- [x] Separar `validate_module` en filesystem, manifest, PHP, símbolos, SQL,
  datos, permisos, actions, UI, mounts/hooks, assets, tests y package readiness.
- [x] Devolver cada diagnóstico con `code`, `severity`, archivo relativo,
  línea cuando exista, regla, expectativa, corrección sugerida y resource MCP.
- [x] Detectar las regresiones observadas: `ListFilter` sin controles,
  `_guard.php` incluido pero no ejecutado, símbolos `plt_*` sin adaptar, tests
  que aún apuntan a la plantilla, tablas consultadas no instaladas, actions con
  salida cruda y rutas HTMX que no corresponden al manifest.
- [x] Validar relaciones cruzadas, no sólo tokens: filtro/estado/control,
  vista/action/permiso, consulta/esquema por driver, mount/vista/contexto y
  asset/loader público.
- [x] Mantener toda esta fase estática: ningún PHP del módulo es incluido.

Checkpoint: `test/control_mantenimientos` falla estáticamente con códigos
accionables por sus defectos reales, mientras el scaffold canónico pasa sin
subir su baseline UI.

Avance MCPADAPT-040A: `validate_module` sigue siendo estático, pero ya ejecuta
el criterio de conformidad UI dentro de su copia aislada y con baseline cero
del módulo validado. Así rechaza un CRUD nuevo que reemplace el scaffold por
HTML/CSS plano, también en la imagen de producción. Aún falta publicar los
resultados por nivel, verificar instalación/SQL en una base temporal y aislar
un smoke de runtime sin ejecutar código de terceros en PHP-FPM.

Avance MCPADAPT-040B: `validate_module` devuelve checks explícitos de scripts
de instalación, sintaxis PHP y contrato estático/UI. El lint recorre sólo la
copia temporal con `php -l`, sin incluir ni ejecutar archivos del módulo. SQL,
instalación, render y actions siguen `not_run` hasta disponer de un runner
aislado.

Avance MCPADAPT-040C: `semantic_contract` ya publica `issues` tipados y
estables en el resultado MCP y en OpenAPI. En la copia aislada detecta las
regresiones reproducidas: `ListFilter` sin control, guard incluido sin
bootstrap, salida cruda o `return` ausente en actions, enlaces a actions o
views no declaradas, URL externa y tablas de pruebas no instaladas. El ejemplo
público mínimo también devuelve el contrato de action, por lo que sigue
instalable. La suite `composer test:mcp` completa pasa sin incluir PHP de un
módulo externo.

Checkpoint 040C: la IA recibe ruta, línea, regla, expectativa y resource de un
error estructural antes de pedir la activación manual; el CRUD canónico y el
ejemplo MCP siguen pasando la validación.

Commit de checkpoint: `feat(mcp): enforce semantic module validation`.

Avance MCPADAPT-040D: el validador cruza ahora los literales del bootstrap de
una action con `permission` y `methods` del manifiesto, y comprueba cada tabla
consultada frente a los instaladores MySQL y SQLite por separado. Los `plt_*`
que hereda el scaffold se publican como advertencia estructurada, no como falso
verde ni bloqueo prematuro: MCPADAPT-041 es quien los sustituye de forma
coordinada junto con tablas, guard y pruebas. Las tres regresiones disponen de
fixture sin ejecutar PHP externo.

Checkpoint 040D: un CRUD que usa GET en el guard para una action POST, cambia
el permiso local o sólo crea su tabla en un driver es rechazado antes de la
instalación manual.

Commit de checkpoint: `97c9e7d` (`feat(mcp): validate module cross-contracts`).

Avance MCPADAPT-040E: los mounts y hooks se contrastan con
`PublicModuleExtensionCatalog`, que es el mismo catálogo distribuido por MCP.
El validador rechaza points o anchors no publicados, variables de contexto que
el point no entrega y llamadas a `CRMAssetLoader.load()` con un loader que no
es público. No interpreta JavaScript ni ejecuta el fichero del módulo.

Checkpoint 040E: una extensión que parece sintácticamente válida, pero que el
runtime descartaría por point, contexto o loader inexistente, falla con su
resource MCP antes de la instalación manual.

Commit de checkpoint: `499683f` (`feat(mcp): validate public module extensions`).

Avance MCPADAPT-040F: `validate_module` publica los TRECE niveles del hito en
cada respuesta, siempre completos y en orden, con `status` `passed`, `failed` o
`not_run`. Once tienen juez hoy: `manifest` y `php` los deciden los checks que
ya existían -`install_scripts`, `static_contract`, `php_syntax`- y los otros
nueve el análisis semántico. `filesystem` y `package` se declaran `not_run` y
nunca `passed`: el primero lo cubre `ModuleWorkspaceGuard` al escribir y el
segundo la atestación del ZIP, que es otra tool. Un manifiesto que falla deja
en `not_run` todo lo posterior, que es lo que la máquina de estados del plan
exige para no elevar el estado.

Cada issue añade `level` y `fix`. El nivel se decide POR CÓDIGO y no por su
prefijo: `module.actions.guard_permission_mismatch` lo emite el análisis de
actions, pero lo que está mal es el permiso, así que aparece en `permissions`,
que es donde lo busca un agente que arregla permisos. Un código sin nivel
declarado lanza en el acto, y la prueba lo comprueba contra el fuente del
servicio, no contra los issues de una corrida: una regla nueva que aquí no
dispare también tiene que decidir su nivel.

`fix` separa la corrección de la expectativa. Hasta ahora `expected` llevaba la
corrección -«Asignar a `$coreListFilterControlsHtml` un control…»- y la
expectativa no existía en ningún campo. Los diecisiete códigos declaran ahora
las tres cosas por separado: `rule` lo que exige el contrato, `expected` lo que
el validador buscaba y `fix` qué hacer.

OpenAPI publica el desglose y los dos campos nuevos; `composer test:mcp` pasa
completo y la prueba de validación comprueba, escenario a escenario, que cada
defecto cae en su nivel y que un nivel sin defecto no se contagia.

Checkpoint 040F: un agente sabe qué compuerta falló, cuál pasó y cuál nadie ha
mirado todavía, y recibe la corrección separada de la expectativa.

Commit de checkpoint: `feat(mcp): report module validation levels`.

### MCPADAPT-041 — ModuleSpec y recetas generativas

- [x] Definir `module.spec` como JSON Schema versionado para identidad,
  entidades/campos, formularios, listas, permisos, navegación, extensiones,
  assets, API, datos y política de desinstalación.
- [x] Publicar perfiles iniciales `staff_crud`, `dashboard_charts`,
  `entity_profile_extension`, `calendar_provider`, `settings_module`,
  `media_module`, `module_api_provider` y `hybrid_custom`.
- [x] Añadir `resolve_module_recipe`: recibe perfil/capacidades y devuelve
  contratos, resources, archivos coordinados, límites y aceptación aplicables.
- [x] Ampliar `scaffold_module` de forma compatible para aceptar `profile` y
  `module_spec`; el backend genera manifest, SQL MySQL/SQLite, prefijo único,
  guard, actions, vistas, mounts y tests coherentes.
- [x] Corregir la generación base: ningún scaffold conserva `_plantilla`,
  `plt_*`, tablas, vistas, actions o pruebas pertenecientes al ejemplo origen.
- [x] Mantener `hybrid_custom` como salida para casos no representables sin
  debilitar las validaciones compartidas.

Checkpoint: un `staff_crud` de mantenimientos generado únicamente desde
ModuleSpec abre, filtra, crea y edita en el harness canónico sin que el agente
renombre manualmente piezas de infraestructura.

Commit previsto: `feat(mcp): generate modules from versioned specs`.

Avance MCPADAPT-041A: antes de introducir perfiles o un schema nuevo, el
scaffold compatible debe eliminar toda identidad de la plantilla en un único
paso: slug de módulo, IDs de vistas/actions, prefijo de funciones y tablas,
guard y pruebas. La garantía se comprueba sobre el árbol resultante, no sobre
una lista de sustituciones teórica.

Checkpoint 041A: `scaffold_module(slug, name)` deja un CRUD validable sin
`_plantilla`, `plantilla_` ni `plt_`, conservando su contrato de entrada actual.

Commit de checkpoint: `fix(mcp): derive scaffold identifiers from slug`.

Avance MCPADAPT-041B: `module.spec` v1 es un descriptor MCP público y
versionado. Publica perfiles, entidad/campos, navegación, permisos,
extensiones, assets, API y política de desinstalación sin aceptar código, SQL,
rutas o secretos. El catálogo lo descubre como resource automáticamente; aún
no muta el workspace ni cambia el contrato compatible de `scaffold_module`.

Checkpoint 041B: un agente puede describir un `staff_crud` mediante schema
público sin inferir la forma del manifest ni copiar el core.

Commit de checkpoint: `f760ef4` (`feat(mcp): publish module spec schema`).

Avance MCPADAPT-041C: la tool de sólo lectura `resolve_module_recipe` ya
resuelve `profile` y `capabilities` bajo `developer:contracts:read`. Para
`staff_crud` devuelve la receta canónica concreta: resources, archivos que se
deben leer, tools, límites y criterios de aceptación; los demás perfiles se
mantienen explícitamente como workspace guiado, sin prometer generación que el
backend todavía no aplica. El schema OpenAPI se deriva del runtime y las
instrucciones AGENTS/CLAUDE/SKILL la llaman antes de `scaffold_module`.
Los normalizadores y emisores internos se cubren por driver, pero no se
exponen para perfiles no implementados; `staff_crud` continúa al árbol completo
del siguiente avance.

Checkpoint 041C: una IA con sólo scope de contratos puede resolver la receta
staff y conocer exactamente qué contrato y archivo del scaffold debe usar
antes de crear o escribir un módulo.

Commit de checkpoint: `811828b` (`feat(mcp): resolve versioned module recipes`).

Avance MCPADAPT-041D: `scaffold_module` acepta de forma compatible
`profile=staff_crud` y `module_spec` v1 juntos. El backend normaliza campos,
deriva namespace y tabla propia, y genera manifest, instaladores/uninstall por
driver, guard reutilizado, actions POST, biblioteca PDO, mount y vista CoreList
con modal CorePines. Retira del árbol nuevo las actions, vistas y pruebas de la
receta de servicios que ya no pertenecen al spec. El test aislado instala el
SQL SQLite, valida, inserta, filtra y edita una entidad generada; la tool MCP
queda cubierta con el mismo payload.

Checkpoint 041D: un `staff_crud` generado desde ModuleSpec pasa el validador
canónico y persiste/lista/edita datos propios sin renombrar infraestructura.
Pendiente únicamente el smoke visual autenticado en un tenant desplegado para
certificar modal, navegación HTMX y ejecución de actions vía router.

Commit de checkpoint: `e0a9720` (`feat(mcp): generate staff CRUD workspaces`).

Avance MCPADAPT-041F: la receta dejaba de decir la verdad en tres sitios, y los
tres los pisa un agente en su primer intento.

`workspace_files` anunciaba `actions/create_servicio.php`,
`actions/update_servicio.php` y `views/servicios.php` -tres archivos que la
generación BORRA- y se callaba los dos desinstaladores y el trinquete propio
del módulo. Ahora sale del generador: `ModuleSpecWorkspaceGenerator::generatedPaths()`
más las piezas del scaffold que sobreviven, con `{slug}` como único comodín, y
un campo nuevo `workspace_files_removed` dice qué se retira. La prueba compara
la lista, archivo a archivo, contra el árbol real que deja `scaffold_module`.

Las capacidades no cambiaban nada: `relations.client` o `mount.client_profile`
se devolvían en `requested_capabilities` y la respuesta era idéntica a no
pedirlas. Ahora cada una aporta contrato, punto de extensión, variable de
contexto y criterio de aceptación; una capacidad no publicada se declara en
`unsupported_capabilities` en vez de aparentar soporte. La prueba comprueba
además que el point declarado existe en `PublicModuleExtensionCatalog` y que la
variable de contexto es una de las que ese point entrega, que es el mismo
catálogo con el que `validate_module` rechaza un mount inventado.

Y el scaffold copiaba `tools/plantilla_contract_test.php` con el nombre del
ejemplo origen mientras su propio contenido -ya adaptado- mandaba ejecutar
`tools/<slug>_contract_test.php`: una ruta que no existía. La sustitución de
identidad se aplica ahora también al NOMBRE del archivo, con lo que se cierra
la última parte de 041A.

Checkpoint 041F: la receta y el árbol coinciden archivo a archivo, y pedir una
capacidad cambia lo que el agente recibe.

Commit de checkpoint: `feat(mcp): align module recipes with generated trees`.

Pendiente de 041E: publicar la guía de composición -relación frente a panel
contextual, y el prospecto convertido como dos contextos- y añadir el caso
ciego de "registro con cliente o prospecto" a la matriz de aceptación, que hoy
sólo cubre cliente dentro de `ACC-CRUD`.

Avance MCPADAPT-041G: `entity_profile_extension` deja de ser workspace guiado y
pasa a GENERARSE. Es el segundo perfil que el backend produce entero y el más
común después del CRUD: un panel dentro de la ficha de cliente o de prospecto.

La diferencia con `staff_crud` es UNA, y se modela como lo que es: el registro
pertenece siempre a la ficha que lo muestra, y ese dueño NO se elige en un
formulario. `module_spec` declara `host.target`, el normalizador inyecta el
campo `<target>_id` como relación obligatoria -así la columna, la validación y
el rechazo de un id no autorizado salen del mismo camino que cualquier otra
relación- y el panel lo lee del contexto del point. Un `<target>_id` declarado
a mano en `entity.fields` se rechaza: lo aporta la ficha.

El panel es de LECTURA y enlaza. Resume los últimos registros de esa ficha, su
total, y lleva a la vista propia con el dueño ya preseleccionado -sólo el id
viaja por la URL; la etiqueta la resuelve el servidor con el permiso de la
sesión y no se preselecciona si el usuario ya no puede verla-. No pinta un
formulario suyo porque una action lanzada desde un mount no tiene dónde
devolver su resultado: el contrato de action responde a la vista que la
invoca, no al fragmento de una ficha ajena.

El módulo de ficha no lleva acceso de sidebar: su panel lo sustituye, y la
receta lo declara en `workspace_files_removed`.

`module.spec` sube a v2 con `host`, y `scaffold_module` acepta el perfil nuevo
con la misma compuerta que el anterior. La prueba genera el módulo, comprueba
que la receta anuncia su árbol exacto, que el panel lee el contexto y no la
URL ni tablas core, que la columna del dueño existe en los dos drivers, que
`validate_module` lo acepta entero -incluida la conformidad UI con línea base
cero- y que el listado por ficha devuelve sólo lo de esa ficha y rechaza una
columna que no pertenece al spec.

Checkpoint 041G: «un panel de seguimiento en la ficha de cliente» sale de
`module_spec` sin que el agente escriba el patrón de contexto, la relación ni
la revalidación de servidor.

Commit de checkpoint: `feat(mcp): generate profile panel modules`.

Avance MCPADAPT-041H: `dashboard_charts` es el tercer perfil generable, y su
decisión de producto queda escrita: un widget es una AGREGACIÓN DECLARADA, no
una consulta libre. `module_spec` v3 publica `chart` con `type`
(`bar`/`line`/`donut`), `dimension` -un field propio `text`, `select`, `date` o
`datetime`- y `measure` (`count`, o `sum` de un field `integer`/`decimal`). De
esa declaración salen el SQL agregado, la serie y la gráfica, y por ahí no
entra un nombre de columna que el spec no publique: la biblioteca generada
comprueba dimensión y medida contra los fields declarados antes de consultar.

No se agrupa por una relación, y es deliberado: mostraría ids crudos, y
resolver sus etiquetas obligaría a consultar entidades del core desde un
widget, que es justo lo que `module.relations` evita. El normalizador lo
rechaza con su motivo, igual que un tipo de gráfica no publicado, una
dimensión inexistente o sumar un campo de texto.

El widget acompaña al acceso de sidebar en vez de sustituirlo: un resumen
gráfico sin sitio donde mantener sus datos es un dashboard paralelo, que es lo
que el contrato prohíbe. Carga ECharts por su loader público -ni CDN ni vendor
copiado-, recibe la serie como JSON en vez de interpolada dentro del `<script>`
y monta de nuevo sólo dentro de su root tras cada swap HTMX.

Checkpoint 041H: «un resumen gráfico de mis datos en el dashboard» sale de
`module_spec` con su tabla, su vista, su widget y su carga diferida, y pasa
`validate_module` entero -incluida la comprobación de que el loader existe y
de que ningún archivo apunta a una URL externa-.

Commit de checkpoint: `feat(mcp): generate dashboard chart modules`.

Quedan guiados `calendar_provider`, `settings_module`, `media_module`,
`module_api_provider` y `hybrid_custom`, este último por definición.

### MCPADAPT-041E — Relaciones CRM declarativas para módulos

El smoke con agentes externos confirmó un hueco real del contrato: `CoreSelect`
mejora un `<select>` ya poblado, pero no es un selector remoto; y los mounts de
perfil sólo entregan contexto de una ficha abierta. Un módulo externo no puede
ni debe consultar las tablas `clients`/`prospects`, usar `SearchService` ni
enviar el Bearer MCP al navegador. Esta fase convierte ambas entidades
principales en una capacidad pública estable para módulos.

- [x] Publicar `module.relations` v1 con los destinos iniciales `client` y
  `prospect`, forma de identidad mínima (`entity_type`, `id`, `label`,
  `secondary`), límites, ausencia de datos sensibles y semántica de una
  relación opcional/obligatoria.
- [x] Extraer una fachada core `ModuleEntityRelationService`: búsqueda y
  resolución de identidad con `SearchService` como detalle interno, límite
  estricto, parámetros preparados y autorización por sesión (`clientes.ver` o
  `prospectos.ver`). No se publica SQL, ruta física, `SearchService`, token de
  API ni acceso a entidades de otros tenants.
- [x] Añadir el endpoint/bridge staff autenticado y CSRF que consume la
  primitive `CoreEntitySelect`; la interfaz recibe sólo opciones permitidas y
  el módulo conserva únicamente IDs en su tabla propia. Cada action generada
  vuelve a resolver y validar la referencia en servidor, nunca confía en el
  valor o label enviado por el navegador.
- [x] Extender `module.spec` con `type: relation`,
  `target: client|prospect`, `required` y `allow_clear`; rechazar cualquier
  target, atributo de core o estrategia de almacenamiento no publicada.
  Generar la columna propia `<campo>_id`, el formulario con
  `CoreEntitySelect`, el listado con etiqueta segura y las validaciones de
  alta/edición para MySQL y SQLite.
- [x] Integrar intención en `resolve_module_recipe`: las capabilities
  `relations.client`, `relations.prospect`, `mount.client_profile` y
  `mount.prospect_profile` deben devolver contrato, guía, ejemplo y criterios
  de aceptación, no limitarse a repetir el texto pedido por el agente.
- [x] Publicar la guía de composición: una relación guarda una referencia de
  dominio; un panel contextual usa `client.profile.panels` o
  `prospect.profile.panels` y sus `module_mount_*_id`; un prospecto convertido
  se trata explícitamente como dos contextos, no como una consulta implícita.
- [x] Cubrir con pruebas: denegación por permisos, búsqueda limitada y
  sanitizada, ID inexistente/tipo erróneo, relación opcional, persistencia y
  render de un `staff_crud` con cliente y prospecto. Añadir una evaluación
  ciega de "registro con cliente o prospecto" al hito de certificación.

Checkpoint 041E: una petición ciega como “CRUD vinculado a clientes y
prospectos” lleva al agente a una receta generable; el módulo usa selector
remoto oficial, persiste sólo sus FKs y rechaza desde servidor una relación que
el usuario de sesión no pueda ver. Ningún archivo generado nombra o consulta
tablas core.

Commit de checkpoint: `feat(mcp): publish CRM relation composition` cierra la
guía y el caso ciego; la generación de campos de relación ya vivía en
`MCPADAPT-041E-2`.

Avance MCPADAPT-041E-1: la frontera ya existe antes de automatizarla. El
contrato `module.relations` publica exclusivamente `client` y `prospect`; el
core conserva las consultas en `ModuleEntityRelationService`, verifica el
permiso del grupo staff y devuelve identidad mínima. `CoreEntitySelect` usa el
bridge JSON same-origin de `router.php`, no transmite credenciales MCP y deja
un ID enviable. El servicio, el route bridge, el contrato y la primitive tienen
pruebas de autorización, no enumeración, identidad, FormData y ausencia de
Bearer. Falta el segundo checkpoint: que `module.spec`/receta/scaffold generen
columnas, UI y revalidación de esas relaciones sin que la IA escriba el patrón
a mano.

Avance MCPADAPT-041E-2: `module.spec` v1 acepta `type: relation` sólo con
`target: client|prospect`; el normalizador rechaza otros targets y el emisor
deriva una columna propia entera por driver. El `staff_crud` generado inserta
`CoreEntitySelect` y cada action crea `ModuleEntityRelationService` con el
grupo de sesión para resolver el ID antes de persistir. La receta dirige al
contrato de relaciones y las pruebas cubren schema, SQL, vista/action generada
y el recorrido MCP completo.

Avance MCPADAPT-041E-3: al reabrir un registro generado, la vista resuelve de
nuevo cada relación con `ModuleEntityRelationService` y pasa al selector sólo
la identidad mínima autorizada. La etiqueta no se persiste ni se toma del
navegador; una pérdida de permiso no filtra datos y la action conserva el
rechazo server-side al guardar. La generación queda cubierta para los atributos
de hidratación y el camino de denegación segura.

Avance MCPADAPT-041E-4: se cierra lo que quedaba del hito.

La guía de composición vive en `modules/EXTERNAL_DEV_GUIDE.md` §6.0 y separa
los tres caminos que los módulos mezclaban: una RELACIÓN guarda el id en tu
tabla y se pide con `CoreEntitySelect`; un PANEL CONTEXTUAL no tiene selector
porque la ficha ya entrega `module_mount_client_id` o
`module_mount_prospect_id`; y un prospecto CONVERTIDO son dos contextos, así
que se guardan dos relaciones explícitas en vez de inventar una consulta del
prospecto a su cliente, que el contrato público no ofrece. La guía declara
ahora `module.relations` entre sus contratos, que era la referencia que le
faltaba, y `mount.prospect_profile` publica las dos variables de contexto que
su point entrega de verdad.

La matriz de aceptación añade `ACC-RELATION`: un registro que apunta
indistintamente a cliente o a prospecto, incluido uno ya convertido. Y los
casos dejan de estar escritos a mano en tres sitios: el verificador de trazas
los deriva de la propia matriz y una prueba comprueba que acepta todos los que
la matriz publica y rechaza uno inventado. Antes, añadir un caso a la tabla
dejaba al verificador mudo en vez de fallar.

Avance MCPADAPT-049: barrido de coherencia antes del smoke. Lo que el MCP
PUBLICA tenía que coincidir con lo que el MCP HACE, y en tres sitios no
coincidía:

1. Las instrucciones copiables -`AGENTS.md`, `CLAUDE.md` y `SKILL.md`, que un
   piloto pega literalmente en su configuración- mandaban leer
   `views/servicios.php` después de generar, y la generación borra ese
   archivo. Ahora distinguen el scaffold canónico del árbol generado, explican
   cuándo `scaffold_module` recibe `profile` + `module_spec`, y dicen lo que
   no envejece: leer los archivos que la propia llamada devuelve, nunca una
   ruta de memoria. Una prueba falla si una instrucción nombra una pieza que
   la receta declara retirada sin nombrar su equivalente generado.
2. La receta de un perfil GUIADO anunciaba dos archivos de dieciocho, así que
   un agente no sabía que el scaffold ya le daba guard, actions, vista, mount,
   los cuatro SQL y su propio trinquete. Ahora publica el árbol canónico
   completo, comparado en prueba contra un scaffold real.
3. `module.workflow` -la secuencia que un agente sigue de punta a punta-
   citaba diez de las diecinueve tools. Faltaban el lote transaccional, la
   compuerta de instalación y el estado/diagnóstico posteriores: un agente que
   siguiera el flujo pedía la instalación manual sin ejecutar el preflight y,
   ante un 500, no sabía que podía preguntar. Ahora el flujo publica las
   diecinueve por fase -descubrir, workspace, verificar, tras la instalación
   manual y paquete local- con su orden explícito, y la auditoría falla si una
   tool del runtime no aparece en ninguna fase.

Estado del hito a nivel de código: MCPADAPT-010 a 049 cerrados; 045 diferido
por decisión de arquitectura; 050 pendiente sólo de ejecución con pilotos
reales, que es trabajo de smoke, no de código.

Commit de checkpoint: `feat(mcp): align agent workflow with runtime tools`.

### MCPADAPT-042 — Contexto dirigido y catálogo tipado

- [x] Añadir `get_platform_context`: versión CRM/MCP, fingerprint de contratos,
  PHP, drivers soportados, locale/timezone, límites, assets y capacidades
  públicas disponibles; nunca secretos ni rutas físicas.
- [x] Enriquecer cada primitive, asset, hook, provider y mount con entrada,
  salida, lifecycle, permiso, cardinalidad, idempotencia, política de error,
  ejemplo mínimo, incompatibilidades y versión.
- [x] Cubrir explícitamente CoreList, CoreForm/Action, CoreHero, CorePines,
  custom fields, perfiles cliente/prospecto, dashboard, calendario, medios,
  comunicaciones, module API, contexto agentic, migraciones y dependencias.
- [x] Hacer que `initialize`, scaffold, recipe y validation devuelvan
  `required_resources`, `contract_fingerprint`, `next_actions` y condiciones
  pendientes; el flujo no depende de que el modelo descubra una guía opcional.
- [x] Añadir `get_contract_changes(since_fingerprint)` para que un agente local
  detecte políticas nuevas o retiradas antes de empaquetar.

Checkpoint: ante una intención como “CRUD con gráfico y panel en cliente”, la
IA recibe sólo las capacidades y recetas correspondientes, con firmas y
ejemplos suficientes, sin leer `PROMPTS` ni código core.

Checkpoint MCPADAPT-042 cerrado: el catálogo público contiene 19 contratos y
14 guías; `composer test:mcp` pasó después de cada ampliación. Commits del
checkpoint: `7233383`, `7e22721`, `85e8155`, `72cc539`, `2fbd23a`, `608249e`,
`f188448`, `85059a3`, `2db0bb8`, `35f0148`, `e2cf78e` y `dbefeaf`.

Avance MCPADAPT-042-1: `get_platform_context` devuelve un snapshot tipado de
compatibilidad antes de resolver recetas: versión CRM/MCP, PHP, driver activo y
drivers soportados, locale/timezone del runtime, perfiles permitidos, activos y
puntos de extensión públicos. Su `contract_fingerprint` se calcula de los
descriptores y guías revisados, no del filesystem ni de configuración. Las
instrucciones descargables obligan a conservarlo durante el trabajo; OpenAPI,
smoke y contrato prueban que no aparecen secretos ni rutas.

Avance MCPADAPT-042-2: `initialize`, `resolve_module_recipe`,
`scaffold_module` y `validate_module` enlazan su respuesta a la misma
`contract_fingerprint`. La receta fuerza recursos y condiciones pendientes; el
scaffold entrega las lecturas/validación siguientes y la validación termina en
corrección estructurada o instalación manual, nunca en activación remota.

Avance MCPADAPT-042-3: el catálogo existente `module.assets` y
`module.hooks` ya no entrega sólo nombres. Cada asset, mount, provider y hook
declara versión, entrada/salida, lifecycle, permiso, cardinalidad,
idempotencia, política de error, ejemplo e incompatibilidades. La auditoría
falla si una entrada futura omite uno de esos campos; los textos se derivan de
las fronteras reales de `GestorModulos`, calendario y runtime UI.

Avance MCPADAPT-042-4: `get_contract_changes` compara la huella local con el
catálogo vigente antes de escribir, validar o empaquetar. Con inventario
`id/version` opcional informa contratos añadidos, cambiados o retirados; sin él
obliga a refrescar sólo URIs públicas. Un mismatch no permite seguir por
suposición: devuelve recursos y pasos de refresh, sin exponer historial,
paths ni configuración del tenant.

Avance MCPADAPT-042-5: `module.ui` deja de enumerar primitives por nombre y
publica fichas con entrada, salida, lifecycle, permiso, cardinalidad,
idempotencia, error, ejemplo, incompatibilidades y resources. Las fichas
asset-backed se derivan de `PublicModuleExtensionCatalog`; CoreList,
CoreSelect, CoreEntitySelect y los partials server-side completan la frontera
sin exponer rutas privadas. `canvas-confetti` se clasifica como asset público
porque el loader y CoreConfetti ya lo publican en runtime.

Avance MCPADAPT-042-6: `resolve_module_recipe` deja de devolver una respuesta
genérica para perfiles válidos sin generador. Dashboard, perfil de entidad,
calendario, settings, medios, module API y hybrid custom reciben sólo sus
resources, points y criterios públicos. La receta declara explícitamente si el
perfil parte de scaffold guiado, por lo que una IA no confunde una intención
soportada con un generador que todavía no existe.

Avance MCPADAPT-042-7: `module.core-capabilities` transforma en contrato MCP
acotado los límites de custom fields, calendario, notificaciones, migraciones
y dependencias. Las recetas de perfil y calendario lo exigen antes de editar;
la guía extensa sigue siendo evidencia complementaria, no el único lugar donde
una IA descubre nombres, tipos, lifecycle o incompatibilidades.

Avance MCPADAPT-042-8: `module.communications` publica el uso de correo,
notificaciones staff, entrada y acciones IA sobre el runtime común. El agente
puede elegir el canal sin inferir SMTP, IMAP, colas o credenciales, que siguen
fuera de su frontera.

### MCPADAPT-043 — Transacciones del workspace

- [x] Añadir `apply_module_changes` con lote de create/update/delete/move,
  `expected_sha256` por archivo y `dry_run` obligatorio antes de mutaciones
  destructivas.
- [x] Validar todas las rutas con `ModuleWorkspaceGuard`, preparar el lote en
  staging y publicar atómicamente o revertirlo completo.
- [x] Devolver diff lógico, hashes resultantes, archivos afectados y próximo
  checkpoint sin revelar paths del host.
- [x] Añadir `delete_draft_module` con scope propio y sólo cuando el módulo no
  está instalado; no ofrecer borrado remoto de módulos activos.
- [x] Incluir límites de número/tamaño de operaciones, auditoría e idempotencia.

Checkpoint: la IA puede reemplazar una receta sin dejar archivos heredados y
un fallo intermedio conserva exactamente el workspace anterior.

Avance MCPADAPT-043: `apply_module_changes` exige `dry_run`, acepta sólo un
schema cerrado de operaciones y protege update/delete/move con hashes. El
workspace se bloquea, se copia a staging oculto y se publica mediante rename
con rollback; una operación fallida no deja cambios parciales. La tool devuelve
operaciones, hashes y archivos sin rutas del host. `delete_draft_module` es
separada y comprueba en `modules` que el módulo custom no esté instalado.

Commit de checkpoint: `feat(mcp): apply atomic module workspace changes`.

### MCPADAPT-044 — Preflight SQL instalable

- [x] Añadir `preflight_module_install` sin ejecutar PHP del módulo.
- [x] Aplicar el SQL SQLite en una base efímera y comprobar install/uninstall,
  índices, columnas y tablas propias.
- [x] Analizar MySQL con el runner disponible y, donde exista una instancia
  efímera certificada, ejecutar install/uninstall sin datos del tenant.
- [x] Comparar el modelo lógico MySQL/SQLite y cruzarlo con tablas/columnas que
  el código declara consumir.
- [x] Resolver el plan de instalación del manifest, permisos, dependencias,
  conflictos y migraciones sin escribir en `modules` ni tablas reales.
- [x] Devolver `installable`, checks por driver y remediation estructurada.

Checkpoint: un script inválido o un CRUD cuya tabla/columna no existe nunca
llega a la pantalla manual de instalación como módulo supuestamente listo.

Commit previsto: `feat(mcp): preflight module installation safely`.

Avance MCPADAPT-044: `preflight_module_install` sólo lee manifest, SQL y
literales PHP; no incluye ni ejecuta archivos del módulo. SQLite se crea en
memoria, aplica instalador y migraciones, inspecciona tablas/columnas/índices y
verifica que uninstall retire las tablas propias. El modelo lógico MySQL/SQLite
y las tablas/columnas consumidas se comparan estáticamente. MySQL devuelve
`not_available` con remediation hasta que exista un runner efímero certificado;
no se conecta al tenant. El plan de manifest valida permisos, listas de
dependencias/conflictos y migraciones sin escribir estado real.

### MCPADAPT-045 — Smoke runtime en sandbox

Estado: diferido por decisión de arquitectura (2026-09-14). El desarrollo y la
instalación de módulos pertenecen hoy exclusivamente al equipo del core y a una
sesión administrativa interna; no existe distribución ni ejecución automática
de código de terceros. Un sandbox runtime no detectaría código malicioso de
forma concluyente y añade una frontera Docker/app que retrasa la entrega sin
mejorar la frontera de confianza vigente. Se conservan `validate_module` y
`preflight_module_install`; reabrir este hito sólo si módulos de terceros o
ejecución autónoma pasan a formar parte del producto.

- [ ] Definir una imagen/worker efímero sin red, secretos ni mounts del tenant;
  sólo SDK público readonly, copia del módulo, base temporal y directorio de
  salida acotado.
- [ ] Fijar usuario no privilegiado, filesystem readonly salvo temporales,
  límites de CPU/memoria/PIDs/tiempo y sanitización de salida.
- [ ] Añadir `smoke_test_module`, disponible sólo si el runner seguro supera su
  self-check; en instalaciones sin runner devuelve `not_available`.
- [ ] Ejecutar install, resolución de manifest, render de vistas, mounts,
  formularios, acciones declaradas, persistencia, filtros, paginación,
  feedback y uninstall con fixtures sintéticos.
- [ ] Verificar que la tool no puede alcanzar red, env, filesystem del tenant,
  base real ni código core no incluido en el SDK público.

Checkpoint: el módulo generado alcanza `executable` con evidencias por vista y
acción; un fixture hostil demuestra que el sandbox contiene filesystem, red,
procesos y secretos.

Commit previsto: `feat(mcp): run module smoke tests in sandbox`.

### MCPADAPT-046 — Estado y diagnóstico después de instalación manual

- [x] Añadir `get_module_state` readonly: presente, instalado, habilitado,
  versión, origen lógico, hashes validados/runtime, dependencias, permisos y
  migraciones aplicadas/pendientes.
- [x] Capturar fallos atribuibles alrededor de includes declarados de views,
  actions, mounts y hooks mediante request ID, sin cambiar respuestas HTMX ni
  ocultar el error al log operativo normal.
- [x] Añadir `get_module_diagnostics` con archivo relativo, línea, clase,
  timestamp y mensaje sanitizado; sólo errores del módulo solicitado y con
  retención/cantidad acotadas.
- [x] No exponer stack global, SQL con valores, cookies, tokens, env, paths del
  host ni errores pertenecientes a core u otros módulos.
- [x] Comparar el fingerprint validado con el runtime para detectar edición
  posterior o diagnóstico de una revisión distinta.

Checkpoint: un 500 posterior a la instalación manual permite a la IA saber qué
archivo/revisión falló sin SSH y sin convertir MCP en acceso general a logs.

Commit previsto: `feat(mcp): expose scoped module runtime diagnostics`.

Avance MCPADAPT-046: `get_module_state` usa sólo lecturas directas de
`modules` y `module_schema_migrations`, más hashes y manifest del workspace.
No invoca la sincronización mutable de `GestorModulos` ni modifica lifecycle,
permisos o migraciones.

`ModuleRuntimeDiagnostics` registra sólo errores de views/actions/hooks de un
módulo custom con request ID, ruta relativa, clase y mensaje saneado; conserva
el log operativo y limita la retención. `get_module_diagnostics` nunca lee el
log global. Los hashes actuales de `get_module_state` permiten comparar la
revisión del workspace con la que se diagnosticó.

### MCPADAPT-047 — Devkit local, compatibilidad y paquete

- [x] Publicar un snapshot versionado descargable con schemas, recetas, SDK
  público, harness, validador local y fingerprint del contrato.
- [x] Añadir comprobación de compatibilidad entre snapshot, ModuleSpec,
  versión objetivo del CRM y políticas vigentes.
- [x] Probar el flujo local completo: crear, validar, smoke local, compactar,
  generar índice, solicitar atestación MCP y verificar el ZIP.
- [x] Mantener la carga e instalación del ZIP exclusivamente en la sesión
  Módulos; ninguna tool recibe o instala el binario.
- [x] Documentar comandos reales para Codex, Claude y VSCode como pilotos y
  marcar los demás clientes como compatibles sólo tras smoke propio.

Checkpoint: un agente puede trabajar localmente sin core, reconectar, conocer
si su contrato caducó y producir un ZIP verificable para carga manual.

Commit previsto: `feat(mcp): publish versioned local module devkit`.

Avance MCPADAPT-047: `crm://developer/devkit/module/v1` entrega el snapshot
`nexgestion-module-devkit/v1` con ModuleSpec, contratos, recetas, política de
paquete, huella de contrato y el SDK con SHA-256. El SDK valida/compacta/inspecciona
en local y, al reconectar, compara huella, versión CRM y política antes de la
atestación. La atestación sólo recibe el índice canónico; el ZIP se conserva
local y se carga/instala manualmente desde Módulos. Codex, Claude Code y VS Code
permanecen pilotos hasta su smoke individual.

### MCPADAPT-048 — Autoactualización y compuerta de cobertura

- [x] Mantener descriptores públicos junto al propietario real de cada
  capacidad y descubrirlos por atributos/registro explícito según el runtime.
- [x] Generar catálogo, schemas, resources, fingerprints y changelog semántico
  sin duplicar fuentes de verdad.
- [x] Añadir auditoría CI que falle ante capacidad pública sin descriptor,
  descriptor sin ejemplo/validator, firma incompatible sin nueva versión o
  resource anunciado ilegible.
- [x] Extender la regla de trabajo en `PROMPTS`: todo cambio público actualiza
  descriptor, receta afectada, validator y evaluación MCP en el mismo commit.
- [x] Mantener un mapa de cobertura `capacidad -> contrato -> receta -> regla ->
  fixture`; ningún elemento se declara soportado con una columna vacía.

Checkpoint: añadir o cambiar una primitive, hook, asset o política pública sin
actualizar el MCP pone rojo CI antes de llegar a producción.

Commit previsto: `feat(mcp): enforce public capability coverage`.

Avance MCPADAPT-048: `PublicCapabilityCoverageCatalog` deriva hooks, mounts,
providers, assets públicos, primitives UI y política de paquete desde los
propietarios reales. El baseline versionado contiene hashes de schema,
fingerprint, changelog semántico y una fila completa por capacidad. El
generador rechaza cambios de schema sin aumentar la versión del descriptor y
la auditoría MCP exige que el baseline esté actualizado en CI.

### MCPADAPT-050 — Aceptación y certificación

- [x] Crear evaluaciones ciegas para CRUD con filtros, dashboard ECharts, panel
  cliente, panel prospecto, calendario, medios, module API, actualización con
  migración, dependencia modular y paquete local firmado.
- [ ] Ejecutarlas con Codex, Claude y VSCode sin instrucciones de framework por
  parte del usuario; guardar tool trace, validaciones y resultado funcional.
- [ ] Exigir primer intento instalable, sin 500, con navegación, persistencia,
  permisos, drivers, UI/HTMX y primitives conformes.
- [ ] Repetir smoke de transporte Bearer, revocación, scopes, cuota, Origin,
  idempotencia, SSE/Streamable HTTP y concurrencia de escritura.
- [ ] Publicar una matriz de soporte real por cliente/modelo; no prometer los
  que no superen initialize, tools/resources y al menos un CRUD completo.

Checkpoint: un agente crea un módulo básico instalable en primer intento y el
tenant conserva control manual de instalación/activación. La iniciativa sólo
se cierra cuando los diez recorridos tienen evidencia o una limitación
documentada y visible en la configuración MCP.

Commit previsto: `test(mcp): certify autonomous module development`.

Avance MCPADAPT-050: `modules/MCP_DEVELOPER_ACCEPTANCE.md` define los diez
enunciados ciegos, evidencia mínima y matriz de soporte no certificada. El
smoke de staging ahora verifica el catálogo completo de scopes/tools, devkit,
preflight, estado/diagnósticos y SSE además del transporte y controles de
seguridad existentes, y puede guardar su traza saneada. Faltan las ejecuciones reales y el smoke visual de cada
piloto antes de marcar soporte.

## Orden de ejecución y dependencias

1. `MCPADAPT-040`: hace visible y reparable lo que hoy pasa en falso verde.
2. `MCPADAPT-041`: reduce la superficie de generación libre con ModuleSpec.
3. `MCPADAPT-041E`: hace utilizables clientes y prospectos sin abrir el core.
4. `MCPADAPT-042`: entrega contexto exacto y versionado a cada receta.
5. `MCPADAPT-043`: permite aplicar la salida coordinada sin residuos.
6. `MCPADAPT-044`: certifica instalación y datos sin ejecutar PHP externo.
7. `MCPADAPT-045`: añade ejecución sólo después de cerrar el aislamiento.
8. `MCPADAPT-046`: observa únicamente código ya instalado manualmente.
9. `MCPADAPT-047`: lleva el mismo contrato al equipo local del desarrollador.
10. `MCPADAPT-048`: impide que futuras novedades del core vuelvan a abrir huecos.
11. `MCPADAPT-050`: certifica producto y clientes piloto.

`MCPADAPT-045` queda bloqueado hasta demostrar aislamiento; no se sustituye por
un `include` con `open_basedir`. `MCPADAPT-046` depende de una política de
retención y sanitización probada. `MCPADAPT-050` no puede comenzar mientras
alguno de los estados anteriores siga mezclado bajo un booleano genérico.

## Verificación común por hito

- Prueba focalizada nueva que falle antes del cambio y pase después.
- `php -l` sobre PHP modificado y tests MCP relacionados.
- `php scripts/generate_mcp_developer_openapi.php --check`.
- `php scripts/audit_mcp_public_contracts.php`.
- `composer test:mcp` cuando el hito toque runtime, contratos o tools.
- Revisión de rutas/scopes/referencias con `rg` y `git diff --check`.
- `graphify update .` después de modificar código.
- Actualización de documentación propietaria y continuidad sólo cuando el
  cambio real haya aterrizado; el plan no se usa como prueba de implementación.

## Siguiente paso exacto

Iniciar MCPADAPT-044 con una compuerta de diseño, sin ejecutar PHP de módulos:

1. Caracterizar los instaladores MySQL/SQLite y el modelo de manifest para
   resolver el plan de instalación sin tocar el workspace ni tablas reales.
2. Definir el resultado estructurado por driver y las condiciones explícitas de
   `not_available` para MySQL cuando no exista una instancia efímera segura.
3. Crear fixtures de SQL inválido, divergencia entre drivers y tabla/columna
   consumida pero no instalada; demostrar que ningún PHP externo se incluye.
4. Sólo tras esa evidencia, implementar `preflight_module_install`, OpenAPI,
   auditoría y `composer test:mcp` antes del commit
   `feat(mcp): preflight module installation safely`.

Preservar los cambios ajenos del árbol: no pertenecen al plan MCP.
