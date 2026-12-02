# Framework NEXGestion

## Identidad externa del tenant

`src/Auth/ForgeNexSso.php` compone League OAuth2 con PKCE y Firebase JWT para
el acceso OIDC web del panel ForgeNEX. Reutiliza `auth_external_identities`
como vínculo estable por proveedor y `sub`, y `auth_start_user_session()` para
la sesión CRM. El contrato de rutas, claims y roles vive en
`.voktty/domains/RUTAS_CONTRATOS.md`.

## Registro de jornada nativo

`src/Fichador/` es la capacidad core de fichaje. El manifiesto local conserva el slug `fichador` y sus permisos, mientras `GestorModulos` lo registra como `is_core` para impedir su desinstalación. Cualquier nuevo canal de entrada, incluidos equipos físicos, debe pasar por un adaptador con deduplicación y conciliación de eventos antes de usar el escritor transaccional `fichador_record_clock_entry()`; un evento de control de acceso sin tipo laboral inequívoco no se convierte automáticamente en entrada o salida. El contrato de rutas y permisos vive en `.voktty/domains/RUTAS_CONTRATOS.md`.

## Índices y fichas del Control Plane

Las áreas administrativas que acumulan operaciones siguen el patrón
`índice compacto → ficha de entidad`. `/admin?tab=tenants|users` presenta
identidad, estados, indicadores de decisión y acceso a la ficha; no aloja
formularios operativos extensos. `users` es la identidad canónica del Control
Plane y su índice `Cuentas` filtra capacidades acumulables de cliente, partner
o administración. El rango, la jerarquía, las comisiones y la atribución de
canal continúan en `partners` como perfil comercial opcional, compuesto dentro
de `/admin/users/{id}`. No se fusionan ambos modelos de persistencia.

La URL legacy `/admin?tab=partners` filtra Cuentas por partner y
`/admin/partners/{id}` redirige a la ficha canónica cuando existe usuario
enlazado; conserva la ficha legacy sólo para poder reparar perfiles huérfanos.
Las fichas `/admin/tenants/{slug}` y `/admin/users/{id}` componen las
operaciones existentes sin crear contratos mutables paralelos. Actividad
conserva el resumen filtrable y enlaza a la ficha del tenant; `/admin/audit`
expone la secuencia global con el detalle plegado. Este patrón pertenece al
Control Plane y no sustituye CoreList dentro de los CRM.

Los formularios movidos a una ficha conservan método, endpoint, nombres,
permisos y `_csrf`. El campo interno opcional `_return` sólo decide si la
respuesta vuelve a la ficha actual o al índice heredado; nunca concede acceso,
acepta destinos arbitrarios ni modifica el resultado de negocio.

El shell administrativo de `/admin` carga exclusivamente el read model de la
pestaña activa. La navegación principal y los filtros de lectura pueden usar
HTMX sobre `#admin-panel`, pero deben conservar el enlace GET, la URL visible y
el render de documento completo como fallback. `Facturación` añade el segmento
`billing_view=catalog|offers|discounts`; cada segmento consulta y representa
solo su propio catálogo. Las mutaciones siguen usando POST+CSRF+redirect y
regresan al segmento que las originó.

Todas las tablas server-rendered del Control Plane reciben contención horizontal
y paginación local común desde `static/control-plane.js`, salvo las que ya
tienen paginación o filtros especializados y declaran
`data-cp-table-pager="off"`. Los assets del shell son locales o diferidos,
versionados y cacheables; no se compila Tailwind en el navegador ni se carga
ECharts fuera de una vista que realmente exponga gráficos. Los vendors de
runtime pertenecen a `docker/control_plane/static/runtime/`; el panel no puede
resolverlos desde `STACK_ROOT/assets` porque el layout de producción no tiene
por qué coincidir con el checkout local del repositorio.

El autoservicio de cliente en `/account` compone `tenant_requests`, la cola de
provisioning y el lifecycle 14 días/24 horas existentes. La barra visual nunca
sustituye el estado real: proyecta el último `background_job`, y la cuenta atrás
usa `trial_ends_at` en UTC. Al vencer, el checkout propietario crea la
suscripción directa sobre la misma solicitud; el webhook activa o reactiva el
tenant sin duplicar su provisioning ni cambiar el slug.

`control_plane_customer_profiles` es la fuente canónica de los datos de
cualificación de una cuenta cliente (móvil, empresa/marca, condición de
empresa, tamaño e interés inicial). El onboarding puede precargarlo y
actualizarlo, pero no duplica esos datos de cuenta en cada tenant. La decisión
de habilitar un nuevo CRM se concentra en `customer_new_crm_availability` y se
aplica tanto al render como al POST: una prueba directa vigente no convertida
bloquea otra solicitud.

## Operaciones Docker seguras

La infraestructura compartida se administra exclusivamente mediante `ops.py infra`.
Un despliegue de tenant puede inicializar un servidor vacío, pero usa
`--no-recreate`: no hace pull ni recrea MariaDB, Redis o NPMplus que ya estén
en servicio. Las recreaciones se reservan para comandos explícitos de
infraestructura. Antes de continuar, la operación espera los estados
`running` y los healthchecks disponibles. Los tenants escuchan en loopback por
defecto y el proxy NPMplus es el borde público. La evidencia y los comandos
operativos deben redactar contraseñas; los contenedores reciben sólo los
secretos mínimos de su dominio.

## Centro de actividad de perfiles

## Relaciones de módulos con perfiles CRM

Una tabla propia de módulo puede referenciar a un cliente o prospecto sólo por
la capacidad pública `module.relations`: `CoreEntitySelect` busca mediante la
sesión staff y `ModuleEntityRelationService` vuelve a autorizar/resolver la
identidad antes de cada escritura. El módulo conserva únicamente su FK propia;
no consulta `clients`/`prospects`, no expone un Bearer al navegador y no usa un
label recibido como verdad. Al editar, el servidor vuelve a resolver la
identidad autorizada para hidratar `CoreEntitySelect`; si ya no es visible, no
expone su etiqueta. Los panels contextuales siguen usando los mounts
`client.profile.panels` / `prospect.profile.panels` y sus IDs de contexto.

Cliente y lead comparten la lectura de actividad dentro de su ficha. La lectura
se compone mediante `App\Application\Service\ProfileActivityService` y se
renderiza con `views/partials/profile_activity_hub.php`, reutilizando las
fuentes existentes de notas e interacciones sin duplicar almacenamiento. Las
acciones humanas y agenticas se distinguen por actor/origen; el detalle técnico
permanece en auditoría. En Cliente 360 la navegación estable separa las
pestañas `Notas` e `Interacciones`; ninguna depende de que el usuario conserve
un widget en el layout personalizado de Vista general.

Regla de Agentico: si una acción afecta a un cliente/lead y no tiene una entidad
de negocio propia donde vivir, debe registrar una interacción legible en el
perfil. Tareas, presupuestos, tickets, correos, citas y notas conservan sus
entidades especializadas; `crm_interactions` es el fallback de negocio. Cuando
la interacción procede de correo o ticket, conserva el tipo/id de la fuente,
su entidad padre y la referencia externa para que la ficha y Agentico puedan
volver al origen sin duplicar el contenido.

## Capas del shell y overlays

La topbar `#workspace-header` y el sidebar ClickUp `#sidebar-clickup-shell` forman una única capa persistente del shell (`z-index: 170` en escritorio). Desde `CRMUI-020d` el rail no abre flyouts —el panel contextual muestra el menú del grupo activo—, así que el sidebar ya no sube de capa para sostenerlos; el menú de perfil del rail conserva la suya. Los overlays de viewport —modales, Spotlight, Launchpad y paneles equivalentes— deben quedar en la capa global `z-index: 1000`; no deben resolver el problema con valores ad hoc por vista. `assets/css/crm-compact-base.css` mantiene este contrato para raíces `fixed inset-0` y, cuando una superficie abre un overlay, debe sincronizar `body.crm-overlay-active` para bajar la interacción del shell. El backdrop `#mobile-sidebar-backdrop` queda fuera de esa regla porque pertenece al propio shell móvil.

El evento `sidebarActualizado` revalida las tres proyecciones persistentes de navegación: sidebar ClickUp, topbar y catálogo del Launchpad. Sus emisiones concurrentes se serializan y conservan como máximo una revalidación pendiente. Las mutaciones de ciclo de vida de módulos usan `crm-sidebar-revalidate`, que entra por la misma compuerta deduplicada incluso desde Configuración, donde los ajustes ordinarios no refrescan el shell. El fragmento ClickUp reemplazado por HTMX se monta exclusivamente mediante el observer nativo de Alpine 3; no se invoca `Alpine.initTree()` sobre el mismo árbol porque duplicaría directivas y listeners. El grupo abierto del panel sobrevive al swap porque su estado Alpine cuelga de `#sidebar-clickup-shell`, cuyo `innerHTML` se reemplaza sin reemplazar el nodo; el frame posterior al swap sólo cierra el ciclo de revalidación. `views/partials/launchpad_catalog.php` es la única composición del catálogo y `router.php?view=launchpad_fragment` lo reconstruye desde la navegación y los mounts permitidos al grupo; `#launchpad-catalog` conserva una raíz estable y refresca sólo sus hijos para que respuestas concurrentes no intenten reemplazar un target desconectado. Instalar, activar, desactivar, desinstalar o cambiar accesos no debe requerir una recarga completa ni conservar accesos revocados en el DOM.

El sidebar no admite personalización por usuario. Su composición —qué entradas existen, en qué grupo y en qué orden— la determinan el catálogo de módulos instalados y los permisos del grupo, y el único sitio donde se ordena es el editor «Estructura de menús» de `views/configuracion_sidebar.php`. La capa de módulos fijados por usuario (`sidebar_clickup_pins_v1` en `user_settings`, menú contextual, arrastre y «aplicar a todos») se retiró por completo el 2026-09-07: era un segundo dueño de esa composición y hacía imposible que una pantalla de administración enseñara el sidebar real de nadie. Detalle y ficheros afectados en `arquitectura/CONTRATO_CORE_SHELL.md`.

La apariencia del marco puede variar por `layout.shell` de Theme V2. La receta
`framed-workspace` de Nexo Foundation usa el color de navegación detrás de la
topbar, el panel y el lienzo redondeado sin modificar navegación, HTMX ni
capas de overlays. Geometría, breakpoint y estados: `CONTRATO_CORE_SHELL.md`.

## Permisos masivos

El core concentra plantillas, previsualización y aplicación transaccional de permisos de grupos en `GestorModulos`. Las superficies solo seleccionan grupos y plantilla; no escriben matrices de acceso o permisos de forma local. La primera adopción está en `Configuración > Seguridad`.

## Shell SPA de Configuración

En los swaps HTMX, la ejecución de los `<script>` incluidos en el fragmento pertenece exclusivamente al runtime nativo de HTMX (`allowScriptTags`). El shell no debe recorrerlos ni evaluarlos de nuevo después de `htmx:afterSwap`, porque duplicaría montajes, listeners y peticiones. Las superficies cargadas fuera de HTMX, como `CoreFloatingView` mediante `fetch`, pueden ejecutar sus scripts explícitamente dentro de su propia frontera y emitir después el evento de montaje compatible.

El presupuesto de carga inicial del shell se controla con `npm run perf:shell`: sólo HTMX y su extensión SSE pueden bloquear el parser, con un máximo conjunto de 64 KiB sin comprimir. Las demás librerías conservan orden mediante `defer` o se solicitan desde `CRMAssetLoader` al aparecer su capacidad. Driver.js y su CSS pertenecen a la apertura de una guía contextual, no a cada documento del CRM. Three.js se mantiene local en `assets/vendor/three/` y se expone a consumidores mediante `CRMAssetLoader.load('three')` + `CoreThree.load()`, nunca como copia de módulo. Los fragmentos tampoco deben reinyectar vendors que ya posee el shell ni dependencias que su propia acción carga bajo demanda.

`views/configuracion.php` mantiene el shell staff y reserva `#config-seccion` para todas las subsecciones, formularios y mutaciones internas de Configuración. `assets/js/core-config-spa.js` expone `window.CoreConfigSpa` como primitive común para recargar esa sección mediante HTMX, conservar la URL y emitir `crm:configuration-updated` tras el swap. Las vistas montadas, incluida `views/modulos.php` para accesos y permisos, deben usar ese target cuando viven dentro del shell y no llamar a `crmReloadMainContent` ni a `window.location.reload()` para una operación normal. El runtime global omite los refrescos secundarios del shell para Configuración; una redirección solo queda permitida para una salida técnica/externalizada explícita, como checkout externo o sesión expirada.

`Configuración > Barra lateral` separa las dos superficies: ClickUp es exclusivo de escritorio y sus pines tienen default global propagable, pero cada usuario puede personalizarlos después; `views/sidebar_menu.php` es exclusivo del drawer responsive/móvil y usa una sola estructura global legacy. Perfil no expone ningún selector de estilo lateral.

La navegación programática del shell usa `window.crmOpenView(routerUrl, options)`. Una navegación nueva publica por defecto la URL documental equivalente de `admin.php` mediante un origen HTMX con `hx-push-url`; un refresco usa `history: 'none'`, y una rehidratación que deba normalizar la URL actual usa `replaceUrl`. `pushUrl`, `replaceUrl` e `indicator` no se pasan como claves arbitrarias de `htmx.ajax()`, porque HTMX 1.9.10 no las interpreta: deben vivir en atributos nativos del origen. `crmReloadMainContent` es siempre refresco y `CoreConfigSpa.reload()` reemplaza la URL sin crear una entrada duplicada. Sin HTMX, el fallback abre `admin.php`, nunca el fragmento de `router.php`.

El historial SPA está acotado por `hx-history-elt` a `#main-content`. El shell conserva hasta diez snapshots durante la vida del documento para que atrás/adelante restauren sólo el workspace, y elimina `htmx-history-cache` al cargar un documento completo para no reutilizar markup de otro despliegue. Antes de una petición programática se aborta la que siga activa en el mismo target, evitando que una respuesta antigua gane una carrera de navegación.

`Configuración > Seguridad > Políticas` contiene el mantenimiento explícito de caché de runtime. La acción `clear_runtime_cache` exige POST, same-origin, CSRF, pertenencia administrativa y `configuracion_seguridad.ver`; reutiliza `RuntimeCacheMaintenanceService` para purgar la caché PSR-16 del tenant, invalidar metadatos de esquema y reiniciar APCu/OPCache cuando estén disponibles. No puede borrar base de datos, documentos, medios, papelera, logs ni la sesión web actual; las sesiones bearer API/portal almacenadas en la caché de aplicación sí quedan invalidadas y el diálogo debe advertirlo antes de confirmar.

La gestión contextual de permisos por grupo vive en `views/partials/grupo_permisos.php`: `Configuración > Grupos > Permisos` proyecta un único grupo desde `GestorModulos::obtenerMatrizPermisos()` y `obtenerMatrizAccesos()`, con selector de módulo, dominio core y buscador de acciones. Sus toggles publican el mismo contrato ligero hacia `configuracion_modulos`, por lo que la matriz comparativa y la ficha del grupo siempre escriben la misma fuente de verdad.

Una vista contextual como `configuracion_campos` puede apuntar al contenedor de la superficie anfitriona cuando se abre desde Clientes (`from=clientes`); sigue siendo una sustitución HTMX, no una navegación completa.

El shell carga además `assets/js/core-scroll-preservation.js`, que captura `#main-content.scrollTop` antes de cada petición HTMX y lo restaura tras `afterSwap/afterSettle`. Las vistas no deben añadir `show:window:top`, `window.scrollTo({ top: 0 })` ni resets de scroll por su cuenta: quien decide es la primitive.

**Refrescar conserva el sitio; NAVEGAR empieza por el principio.** Una superficie de navegación se marca con `data-scroll-allow-top="1"` y, cuando la petición sale de ella, la primitive lleva `#main-content` al principio en vez de restaurar. Hoy la llevan el shell de la barra lateral (`#sidebar-clickup-shell` y `#sidebar-menu-container`, cuyos catorce enlaces apuntan todos a `#main-content`) y el índice de Configuración (`[data-admin-settings-nav]`, que sustituye `#config-seccion`). Sin esa marca el usuario aterrizaba en la pantalla siguiente a la altura exacta desde la que había pulsado. Un filtro, una página de tabla o un formulario NO llevan la marca: ahí preservar es lo correcto.

Este contrato es global para el CRM: una acción interna que cambie de contexto (por ejemplo convertir un prospecto, salir de Espacios hacia una ficha, aplicar un tema o actualizar el sidebar) debe responder con `HX-Retarget`/`HX-Reswap` y, si cambia la ruta visible, `HX-Push-Url`. `HX-Redirect` queda reservado para sesión expirada, salida externa o recuperación técnica explícita.

Las mutaciones de Propuestas/Presupuestos conservan POST+redirect PRG para navegadores sin HTMX. Con `HX-Request`, el mismo router devuelve únicamente la vista actualizada a `#main-content` y publica la URL estable con `HX-Push-Url`; no inserta el documento `admin.php` dentro del workspace.

## Tareas multicanal

La creación de tareas no se implementa en adaptadores de UI, REST o agentes. Todos delegan en `TaskService::create()`, que es dueño del contrato de campos y de sus efectos operativos. Toda extensión debe actualizar el servicio, `api/openapi.json` y `AgentManifestRegistry` en el mismo cambio.

Las automatizaciones usan además la identidad persistente `source_type/source_id` para representar el evento que originó una tarea. `TriggerEngine` puede aplicar `existing_task_policy=escalate`: mientras el seguimiento siga abierto reutiliza su ID, eleva prioridad y notifica por la campana; si la tarea ya está completada devuelve `no_op`. Las acciones `task.overdue` deben escalar la tarea original mediante `escalate_task`, no crear una tarea hija ni mover su `due_at`: la fecha de negocio no funciona como reloj de escalado. Todo paso diferido de una tarea rehidrata su estado y se autoanula cuando la fuente está completada, cancelada, archivada o ya no existe. Los módulos que generen seguimientos repetibles deben declarar una identidad estable y no crear tareas por cada ciclo de polling.

Los avisos recurrentes con ciclo de atención reutilizan `app_notify_attention()` y `notification_attention`. La clave estable representa el asunto, no el ciclo del cron: leer marca `read`, `snooze` marca `snoozed` hasta una fecha y completar/cambiar la entidad marca `resolved`; al resolver también pasan a leídos los avisos transaccionales enlazados mediante `notification_entities`. `ReminderCron` cierra todas las ventanas ya alcanzadas en una primera pasada tardía, pero sólo emite la más urgente; el correo de tareas se agrupa por destinatario. Los eventos transaccionales siguen usando `core_notify()`/`app_notify()` sin esta semántica.

La misma regla se aplica a los efectos laterales de una automatización: `core_notes.automation_key`, `core_calendar_events.automation_key`, `notifications.idempotency_key` y `jobs.idempotency_key` son claves únicas opcionales para productores automáticos. Un módulo debe reutilizar o actualizar la entidad existente cuando conozca esa clave; no debe usar el título, el día de ejecución o el contenido como sustitutos ambiguos. Las migraciones `20260805_000137_add_cross_entity_automation_idempotency.sql` mantienen compatibilidad con registros históricos al dejar las claves antiguas en `NULL`.

## Acentos semánticos Theme V2

Theme V2 separa intención y presentación. Una superficie declara `data-ds-accent="primary|info|success|warning|attention|danger|special|neutral"`; sus piezas internas consumen `data-ds-accent-role="text|value|link|badge|icon|indicator"`. Badge, icon tile y progreso pueden declararse además con `data-ds-component="badge|icon-tile|progress"`. Los módulos no deben introducir una paleta física propia para esos roles.

Los gráficos consumen primero `component.chart` y degradan a `semantic.data`. El sidebar es monocromo por defecto mediante `component.sidebar.iconColor`; solo consume `iconPalette.<view-id>` cuando el tema declara `iconColorMode: palette`, usando `default` para entradas sin color específico. `App\UI\LineMdSidebarIcons` aporta la familia Line MD local (MIT) para cada vista core y para los iconos de grupo del rail; cada segmento sale normalizado con `pathLength="1"` y orden explícito. El fragmento ClickUp reconstruye esos segmentos de forma secuencial con CSS y `stroke-dashoffset` bajo hover/foco, sin depender de JavaScript, y respeta movimiento reducido. El SVG hereda el color del tema y su relleno opcional se controla exclusivamente con `component.sidebar.animatedIconBackground` (`transparent` por defecto), sin que una vista fije el fondo. `assets/js/core-clickup-sidebar-icon-motion.js`, versionado por `filemtime`, queda como fallback delegado para SVG configurables de módulos externos, cuya semántica pertenece al manifiesto. El rail y sus superficies flotantes - menú de pines y perfil - consumen fondo, contenido, divisor y estados de botón de `component.sidebar`, y el panel contextual toma su piel de `semantic.surface`/`semantic.content`; las vistas no les fijan una piel paralela bajo Theme V2. Theme Studio es el editor canónico de estados, series, iconografía y una edición curada de primitives; el JSON del tema sigue siendo la fuente publicada completa.

Guardar `theme_slug` devuelve de forma aditiva el payload resuelto por `ThemeManager::buildRuntimePayload()`. `CoreThemeRuntime` es el único aplicador en caliente: reemplaza CSS compilado, atributos `data-ds-*`, variables legacy, sidebar, fuentes, logotipo y `theme-color`, y emite `crm:theme-applied`. Un tema puede declarar en `meta.counterpart` su pareja claro/oscuro; la utilidad persistente de topbar alterna exclusivamente entre esa pareja, guarda el mismo `theme_slug` personal y refresca sólo su fragmento tras aplicar el payload. Las superficies de selección no reconstruyen por su cuenta un subconjunto del tema ni fuerzan una recarga completa; conservan su fallback local únicamente si la primitive no está disponible.

`themes/nexo-focus.json` y `themes/nexo-focus-dark.json` constituyen una pareja opt-in independiente de Nexo Foundation. Ambos reutilizan `layout.shell=framed-workspace` y las primitives Theme V2; su paleta neutra, tipografía local Hero New y capas de superficie se resuelven por tokens. `assets/css/theme-runtime-v2.css` limita la geometría de lectura adicional a `#main-content[data-ds-page="tareas"]` bajo los slugs `nexo-focus*`: CoreMiniDashboard, CoreHero y CoreList mantienen datos, acciones y ciclo HTMX. La transparencia al 94 % y blur de 10 px sólo se aplican a utilidades flotantes de esa pareja cuando el navegador lo soporta; alto contraste y preferencia de transparencia reducida conservan fondo opaco.

## Contratos API multisuperficie

La clasificación de audiencia de una ruta API pertenece a `RouteContractCatalog` y no modifica el router. Las integraciones vigentes siguen usando `/api/v1`; los contratos externa, agentic, staff y portal se validan por separado. Los módulos nuevos usan `agent_api` para declarar capacidades agentic sin convertir acciones staff en endpoints públicos.

El catálogo MCP de desarrollo de módulos es otra audiencia: `App\Modulos\Developer\PublicContractCatalog` descubre exclusivamente descriptores con `#[McpPublicContract]` bajo `src/Modulos/Developer/Contracts/`. El metadato es la única declaración necesaria para que un contrato, schema, ejemplo o regla pública aparezca como resource en el servidor MCP; no se refleja el namespace general ni se exponen ficheros, clases o rutas internas. Los descriptores cubren manifiesto, runtime, hooks/mounts, primitives UI, runtime agéntico, ejemplo mínimo, reglas, workflow e instrucciones para agentes; el transporte y los permisos pertenecen a la frontera API, no a esos descriptores. El endpoint Streamable HTTP negocia durante `initialize` su revisión compatible y acepta notificaciones MCP con acuse `202`, por lo que clientes actuales no deben fijar la revisión antes de negociar. `PublicModuleGuideCatalog` descubre por `#[McpPublicGuide]` los Markdown distribuibles bajo `src/Modulos/Developer/Guides/`, publica su versión y los contratos relacionados, y nunca acepta URI ni path aportado por el cliente. `php scripts/audit_mcp_public_contracts.php` es la compuerta obligatoria antes de cerrar una ampliación pública: valida los resources, schema del manifiesto, hooks, primitives UI, enlaces de guías, OpenAPI e instrucciones distribuibles. `php scripts/generate_mcp_developer_openapi.php --check` verifica que las tools y sus schemas de entrada se derivan del runtime; `--write` actualiza el artefacto versionado de forma determinista. `get_platform_context` usa `ModulePlatformContextProvider` para entregar al agente un `contract_fingerprint` determinista, versiones, driver/runtime y sólo capacidades públicas; debe consultarse antes de elegir receta o continuar un workspace local y nunca incluye configuración, paths ni secretos. `initialize`, receta, scaffold y validación devuelven esa huella junto con los recursos, condiciones o próximos pasos aplicables, de modo que una IA no infiere el flujo ni puede activar remotamente. `apply_module_changes` requiere `dry_run`, hashes de revisión y el scope exclusivo `developer:module:batch`; prepara el lote bajo staging oculto y lo publica o restaura completo. `delete_draft_module` exige `developer:module:delete-draft` y falla para módulos instalados. `preflight_module_install` exige `developer:module:preflight`, sólo lee artefactos declarativos, ejecuta SQLite en memoria y devuelve checks/remediation estructurados para modelo, código y manifest; nunca incluye PHP, toca datos tenant ni convierte MySQL no certificado en una conexión de producción. Ninguna de estas tools concede instalación, activación o desinstalación: la sesión autorizada de Módulos conserva ese lifecycle. `McpClientCatalog` es el único origen de snippets de conexión: sólo anuncia los pilotos Codex, Claude Code y VS Code, con `MCP_TOKEN` como marcador salvo durante la revelación única de una key nueva. Un cliente adicional requiere configuración oficial y una conexión real al tenant antes de publicarse.

`PublicModuleExtensionCatalog` es el dueño de las fichas de compatibilidad de assets, mounts, providers y hooks. Toda entrada pública declara versión, entrada/salida, lifecycle, permiso, cardinalidad, idempotencia, error, ejemplo e incompatibilidades; `audit_mcp_public_contracts.php` impide anunciar una capacidad sin esa información. `PublicCapabilityCoverageCatalog` deriva de esos propietarios el mapa `capacidad -> contrato -> receta -> regla -> fixture`; `generate_mcp_public_capability_coverage.php --check` compara el mapa y hashes de schema con el baseline versionado, mientras `--write` rechaza cambiar un schema sin aumentar su versión y conserva el changelog semántico. Los valores describen contratos de runtime, nunca rutas de implementación o permiso implícito adicional.

`module.ui` compone esas fichas para las primitives UI consumibles por módulos y añade las server-side CoreHero, CoreForm, CoreChoice, CoreAction y CoreState. El agente debe seleccionar una ficha por su `id`, consumir sus resources requeridos y respetar su ciclo de vida; una lista, formulario, selector o overlay no se reconstruye desde HTML/CSS o una librería raw cuando ya tiene primitive pública.

`module.core-capabilities` concentra los contratos públicos transversales de campos extendibles, calendario, notificaciones, migraciones y dependencias. Las recetas lo seleccionan sólo cuando el perfil lo necesita; el descriptor no convierte las tablas, servicios ni credenciales del core en una API de módulo.

`module.communications` delimita correo, avisos staff, entrada y uso agéntico sobre el runtime compartido. Un módulo recibe APIs y reglas públicas, pero no transportes, colas, credenciales ni acceso directo a buzones.

## Conexiones externas personales

Una conexión OAuth no es una integración compartida por defecto: pertenece al
usuario que otorgó consentimiento y se cifra dentro de su tenant. Los dominios
del CRM determinan la compartición de eventos, medios o hilos mediante sus
permisos propios; no exponen cuentas ni tokens. El contrato y las fronteras
Google Calendar viven en `CONTRATO_CONEXIONES_EXTERNAS.md`.

La superficie agentica reutiliza los helpers públicos de `helpers.php` para
resolver una única base absoluta HTTPS (`/api/v1`) y no concatena el prefijo de
la aplicación con rutas API que ya lo contienen. Las colecciones agenticas no
fabrican IDs: usan `entity_id=null` y una URL de colección cuando existe.

## Ayuda funcional readonly

## Principio de construcción

NEXGestion es un framework CRM extensible, no una colección de pantallas aisladas. El core ofrece contratos, primitives y servicios; las áreas del core y los módulos externos los consumen antes de crear alternativas locales.

La universalización UIX se rige por `CONTRATO_UIX_FRAMEWORK.md`: una capacidad
visible repetible se decide en este orden `reutilizar -> componer -> extraer al
core -> crear`, y se separa en capas de Theme V2, primitive core, compositor,
dominio y guarda. TailAdmin es referencia de disciplina compositiva, no runtime
ni skin de NEXGestion. Una vista nueva no puede introducir variantes locales de
campo, botón, selector, tabla, popover, modal, toolbar, badge, KPI, tab, estado
vacío, navegación o feedback cuando exista una primitive aplicable.

`CONTRATO_CORE_STATES.md` fija la frontera de estados, badges e indicadores:
`views/partials/core_state.php` cubre estados de bloque con Prospectos y
Clientes como consumidores piloto, y `composer guard:core-states` valida esas
superficies por opt-in,
CoreList mantiene su empty tabular, el shell conserva el feedback HTMX global y
Theme V2 gobierna acentos semánticos; el dominio conserva texto, filtros,
severidad funcional, permisos, endpoints y colores de catálogo que sean dato de
negocio.

`CONTRATO_CORE_OVERLAY_MENU.md` fija la frontera de overlays avanzados y menús:
Copy to Clipboard vive en `CorePines.copyText()` y Dropdown anclado en
`CorePines.openDropdownMenu()`; Popover acotado sigue como siguiente candidato
CorePines. Command pertenece al shell/Spotlight, Banner a avisos persistentes y
Switch a CoreChoice/native input salvo evidencia contraria. Los dominios no
deben crear listeners locales de portal, cierre, foco, teclado o portapapeles
cuando exista una primitive aplicable.

`CONTRATO_UIX_MODULOS_EXTERNOS.md` fija cómo adopta UIX un módulo externo: el
módulo conserva manifest, SQL, permisos, endpoints, textos, payloads, cálculos y
motores verticales especializados; el core conserva primitives, Theme V2, foco,
teclado, portal, geometría, wrappers públicos y guardas. La documentación
distribuible vive en `modules/STACK_CORE_UI.md` y en el README/CHANGELOG/
BITACORA del módulo afectado.

## Presentación de actividad y auditoría

`src/Audit/audit.php` concentra el vocabulario funcional, las etiquetas de actor/recurso y las rutas seguras de entidad que consumen `views/configuracion_auditoria.php` y `views/partials/agent_activity_cards.php`. La fuente de verdad sigue siendo `core_audit_log` para auditoría y `agent_activity_log` para actividad agentica; el presentador no reescribe ni duplica eventos.

Las superficies muestran primero un resumen legible, enlazan únicamente clientes, prospectos, tareas y tickets con rutas staff conocidas, y reservan `event_name`, `event_type`, payloads y `correlation_id` para un detalle técnico expandible. Cualquier nuevo tipo de entidad debe añadir su etiqueta y ruta en el presentador antes de aparecer como enlace.

El `ActivityObservatoryService` proyecta esas mismas fuentes junto con `active_sessions` y contadores recientes de notas en el Modo oficina 2.5D. La escena es deliberadamente retrasada y readonly: actualiza por polling de 10 segundos, usa cursores separados para auditoría/actividad agentica y no expone payloads técnicos. Cada personaje humano se identifica por `users.id`, se agrupa por `users.department` y muestra un avatar determinista cuya apariencia se resuelve en servidor desde el sexo opcional del perfil; ese dato no viaja en el snapshot general. Los perfiles IA activos asignados a API keys se proyectan como personajes robot con `agent_profiles.name`, departamento `Agentes de IA` y detalle separado de sus eventos agenticos. La presencia conserva `connected_since` y la última marca online auditada cuando ya no existe una sesión activa. `active_sessions.client_type` distingue `web`, `mobile` y `mixed`; la app staff renueva su presencia con un heartbeat cada 60 segundos en primer plano, sin recarga de UI. La selección abre el slideover canónico de `CorePines` y el directorio textual funciona como alternativa accesible. El acceso rápido del topbar reutiliza `configuracion_auditoria.ver`, por lo que los administradores lo reciben por defecto y otros grupos pueden recibirlo mediante la matriz de permisos.

## Secuencia obligatoria antes de crear código

1. Delimitar el dominio y buscar implementaciones, contratos, partials, servicios y pruebas con `rg`.
2. Consultar este documento y el documento del dominio afectado.
3. Extender o configurar la capacidad existente si satisface el caso sin romper el contrato.
4. Si falta una capacidad transversal, crearla en el core con una interfaz pequeña, documentación y una adopción real.
5. Solo crear una solución local cuando sea lógica de negocio exclusiva de un módulo externo o una excepción justificada.

No se permite copiar una vista, hero, toolbar, selector, uploader, menú contextual, endpoint o servicio existente para adaptarlo superficialmente. Primero se reutiliza, se compone o se extrae el contrato común.

## Compuerta contra implementaciones arbitrarias

La IA no convierte una petición en una oportunidad para rediseñar el producto. Debe implementar exactamente el alcance pedido sobre el framework existente y frenar antes de crear una alternativa si no ha demostrado que el contrato actual no sirve.

La decisión es siempre: **reutilizar → componer → extraer al core → crear**. Crear es el último recurso. Al crear una capacidad compartible, debe registrarla de inmediato en este documento y en `CATALOGO_PATRONES_UI.md` si afecta a UI, para que la siguiente implementación la encuentre antes de escribir código.

La profundidad de revisión es proporcional al riesgo. Una microtarea no abre historiales ni planes sin necesidad, pero nunca omite leer el archivo real, buscar equivalentes cercanos y validar el contrato directo. Un cambio funcional añade su dominio; uno estructural añade mapa, contratos y plan/continuidad relevantes.

## Reutilización frente a especialización

| Caso | Ubicación correcta |
| --- | --- |
| navegación, permisos, rutas base, HTMX, feedback, media, UI primitives, tablas, themes o contratos de datos compartidos | core/framework |
| patrón visual que puede aparecer en dos superficies | primitive, partial o contrato de framework |
| reglas, vocabulario, cálculos y flujos exclusivos de una vertical | `modules/<slug>/` |
| extensión de un módulo que necesita una capacidad core inexistente | añadir un punto de extensión al core y documentarlo; mantener la regla de negocio en el módulo |

Cuando se detecten duplicados de la misma responsabilidad dentro del alcance, se unifican antes de cerrar el cambio: se conserva el contrato compatible y se extrae la pieza común. No se convierte una limpieza no relacionada en un refactor masivo.

## Capacidades existentes que se deben inspeccionar primero

Consultar `REGISTRO_CAPACIDADES.md` según la necesidad concreta. Sus filas enlazan el punto de entrada oficial para UI, módulos, mounts, calendario, notificaciones, datos y patrones visuales.

- Shell y entradas: `admin.php`, `router.php`, `portal.php`, `api/index.php`.
- Runtime modular: `src/Modulos/GestorModulos.php` y `modules/<slug>/manifest.json`. Los módulos externos pueden declarar `clickup_show.links` para el panel lateral; sin bloque explícito, `GestorModulos` deriva hasta seis enlaces de las vistas `menu: true` y filtra permisos antes de entregarlos. El breadcrumb usa todas las vistas autorizadas para poder representar también destinos `menu:false`.
- Navegación del shell: `src/UI/ClickupSidebarCatalog.php` resuelve catálogo, contadores y el mapa de grupos del rail/panel (`CONTEXT_SECTION_GROUPS`, `CONTEXT_SECTION_BY_VIEW`); `src/UI/WorkspaceMenuCatalog.php` es el dueño único de los submenús por vista (`type: 'quick'` = altas rápidas, `type: 'link'` = destinos) y del mapa de permisos de alta rápida consumidos por ACCIONES. `GestorModulos::obtenerContextosNavegacionVistas()` es el dueño del catálogo del breadcrumb. Un grupo, una acción, un permiso o una relación padre nuevos se declaran en su contrato de origen, nunca en el markup. Contrato: `CONTRATO_CORE_SHELL.md`.
- Cápsula informativa del shell: `admin.php` compone consejos breves y `src/Geo/PostalWeatherService.php` ofrece tiempo opcional desde el código postal empresarial, sin degradar el shell si falta ubicación o proveedor. Sólo la receta Theme V2 `framed-workspace` presenta la cápsula; contrato visual y atribución en `CONTRATO_CORE_SHELL.md`.
- Adopción UIX de módulos externos: `CONTRATO_UIX_MODULOS_EXTERNOS.md` y `modules/STACK_CORE_UI.md`. Un módulo staff declara qué familias adopta (`adopted`, `compatible`, `legacy`, `exception`) en su documentación local. CoreHero, CoreList, CoreForm/CoreAction, CoreSelect, CorePines, CoreStates, CoreKpiCard/Theme V2 y los wrappers públicos se reutilizan antes de crear variantes locales.
- Listados: `src/UI/List/`, `assets/js/core-list.js` y `views/partials/core_list_*`, `core_table_*`. Una tabla nueva declara el contrato completo CoreList v2 —búsqueda o excepción, filtros, orden, estado, paginación, resultado y navegación— y usa `columns` con `ListColumn`/`ListAction`; `v1` queda solo como compatibilidad de migración. La ordenación por cabecera es opt-in con `ListColumn::$sortValues`, que sólo referencia valores whitelist de `ListSort`, conserva filtros y reinicia paginación; su preferencia local no vence un `sort` explícito en URL. `ListAction` conserva fallback HTML cuando el dominio declara `href`; `ListAction::post()` declara el fallback POST, campos y atributos HTMX de una mutación ya autorizada. La selección masiva reutiliza checkbox, contador y barra declarativos de CoreList; Formularios y Tareas son consumidores, pero cada dominio conserva alcance, endpoint, permiso y validación. Theme V2 gobierna también el hover/focus-visible de `.core-list-action` en tablas estándar. El core no infiere rutas, payloads ni permisos.
- Cabecera de superficie: `views/partials/module_hero.php`, bajo `CONTRATO_CORE_HERO.md`. CoreHero presenta identidad, descripcion y acciones autorizadas de superficie; el dominio conserva textos, permisos, endpoints, fallback e HTMX. El topbar es shell global, no hero; filtros, orden, columnas y paginacion permanecen en CoreList o toolbar.
- Toolbar fuera de tabla: `CONTRATO_CORE_TOOLBAR.md` define una frontera documental, no una primitive runtime estable. CoreList sigue siendo la unica toolbar oficial para tablas; dashboards, calendarios y fichas mantienen controles locales o de proveedor hasta demostrar dos consumidores no tabulares equivalentes sin cambiar rutas, permisos, parametros ni HTMX.
- Detalle y configuración: `views/partials/core_detail_section.php`, `core_field_grid.php` y `core_setting_row.php`, bajo `CONTRATO_CORE_DETAIL.md`. Toda nueva ficha reutiliza hero, secciones, grid semántico y filas de ajuste; los formularios contextuales usan Modal CorePines y el dominio mantiene datos, permisos, endpoints y HTMX.
- Formularios y acciones: `views/partials/core_form_field.php`, `core_form_choice.php` y `core_action.php`, bajo `CONTRATO_CORE_FORM.md`. Las vistas declaran intención y atributos funcionales; CoreForm/CoreChoice/CoreAction fijan markup, espaciado y estados, Theme V2 fija la piel y CorePines mantiene aliases más un bridge automático para controles nativos legacy de Modal `settings`. No se permiten cadenas locales de utilidades para reestilizar una capacidad cubierta; las superficies migradas se validan con `composer guard:core-form`.
- Vista previa documental breve: `views/partials/core_document_quick_preview.php` compone exclusivamente la capa, cabecera y cierre de Modal CorePines para consultar un borrador temporal. `core_document_export_quick_preview.php` y `assets/js/core-document-quick-preview.js` reutilizan esa capa para un documento persistido: piden el payload protegido a `document_export.php?format=json` y sólo presentan emisor, contraparte, líneas y liquidación ya calculada por `DocumentExportService::summary()`. Ninguna primitive genera PDF, recalcula fiscalidad ni introduce persistencia; Presupuestos, Facturas y Gastos las componen sin reemplazar sus compositores in-page ni sus salidas PDF.
- Espacios colaborativos: `views/espacios.php`, `views/partials/module_hero.php` y el contexto `espacios_embed` de `router.php`. Aloja vistas core existentes sin copiar rutas, permisos ni acciones; el shell fijo mantiene el hero global y cada módulo conserva su navegación interna. Las recargas o navegaciones programáticas de una vista alojada usan `window.CRMSpaces.navigate()`/`reload()`; el shell propaga el contexto y redirige swaps HTMX heredados a `#espacios-module-content`.
- Primitives UI: `assets/js/core-pines.js`, `core-icons.js`, `core-select.js`, `core-identity-profile.js`, `core-filepond.js`, `core-tagify.js`, `core-datepicker.js`, `core-rich-editor.js`, `core-echarts.js` y `core-asset-loader.js`. CoreSelect conserva su API, pero los catálogos cortos o dependientes adoptan el motor nativo opt-in que no reemplaza el `<select>`; `CoreIdentityProfile` es su primer consumidor compartible entre Clientes y Prospectos. Theme V2 gobierna el control nativo con `component.input`, CoreSelect PineUI con `component.select` y checkbox/radio compuestos con `component.choice`; `component.tabs`, `component.menu`, `component.dropdown`, `component.hoverCard`, `component.tooltip`, `component.rating`, `component.datepicker`, `component.filepond`, `component.slideover` y `component.floatingView` cubren las primitives CorePines y sus candidatos. `CorePines.openAssignmentPicker()` cubre únicamente la asignación contextual de elementos existentes: portal, tema, foco, teclado, cierre, estado vacío y espera pertenecen al core, mientras cada dominio mantiene catálogo, endpoint, payload, permiso, feedback y recarga; sus consumidores declarados son Clientes, Prospectos, Tickets detalle/listado y Tareas listado; por defecto cierra tras alternar y `closeOnToggle: false` permite varias asignaciones en una misma apertura. `CorePines.copyText()` cubre copia local al portapapeles con Clipboard API, fallback `textarea`, toast y retorno `Promise<boolean>`; el dominio conserva el valor, sensibilidad, permiso y visibilidad del trigger. `CorePines.openDropdownMenu()` cubre menús de acciones anclados con portal compartido, colisión de viewport, foco, flechas/Home/End, `Escape`, clic exterior, `aria-expanded`, separadores, danger y disabled; el dominio conserva visibilidad, permisos, acciones, rutas, payloads, confirmaciones, fallback HTML/HTMX y feedback. Popover acotado queda gobernado por `CONTRATO_CORE_OVERLAY_MENU.md` antes de ampliar runtime y no sustituye AssignmentPicker para etiquetas/asignaciones. Los adaptadores de librerías compartidas consumen `component.richEditor` (CoreRichEditor/EditorJS), `component.tagInput` (CoreTagify), `component.calendar` (FullCalendar) y `component.dataGrid` (Tabulator), incluidos dropdowns y popups portalizados; no alteran valor, eventos ni lifecycle. CoreTagify captura el valor fuente antes de que la librería lo serialice y admite `dropdownEnabled: 0`, por lo que preserva hidratación y apertura inmediata. El layout permanece en cada superficie. Modal CorePines portalizado consume `component.modal` y botones semánticos, y gestiona cierre explícito, overlay, Escape y foco desde el runtime, nunca desde CSS local de una vista. El ciclo de valor, montaje, reset y HTMX vive en `CATALOGO_PATRONES_UI.md#contrato-coreselect`; el catálogo PineUI/CorePines, sus equivalencias, gaps y reglas de adopción viven en `CONTRATO_CORE_PINES.md`; `CoreIcons` coalesce los montajes del mismo frame para que superficies densas no recorran el DOM una vez por cada elemento.
- CorePines Tooltip admite colocación lateral, título y variante de navegación sobre la misma primitive. Un control existente usa `data-tooltip-click="passthrough"` para conservar su acción; el rail ClickUp compone el detalle con destinos autorizados y lo expone también en `aria-describedby`. API y fallback de viewport en `CONTRATO_CORE_PINES.md`; el consumidor del shell en `CONTRATO_CORE_SHELL.md`.
- Mensajes ricos de Tickets: `src/Tickets/ticket_message_renderer.php` es la única frontera de renderizado para el HTML emitido por `CoreRichEditor` y el texto plano de portal/API. Staff (`views/tickets_view.php`) y cliente web (`portal.php`) usan `tickets_render_message_html()`; Portal API entrega además `message_text` desde `tickets_render_message_text()` para Android u otros consumidores no HTML. El helper conserva el subconjunto de bloques del editor y elimina elementos, atributos y URLs no seguros antes de enviarlo al navegador.
- Onboarding guiado: `admin.php` presenta una única bienvenida personal basada en `user_settings.crm_guided_onboarding_v1`; `assets/js/context-guides.js` navega con HTMX hacia las guías permitidas y Driver.js explica cada área. El endpoint `onboarding/save_state` sólo admite progreso personal; configuración empresarial y seguridad siguen en sus vistas propias.
- Preferencias de accesibilidad: `admin.php#accessibility-modal` usa Modal CorePines y conserva sus ajustes locales en `crm_accessibility_preferences_v1`. Contraste, escala, lectura, enlaces, foco y reducción de movimiento se aplican al shell sin cambiar el tema compartido; `CoreMotion`, `CoreAutoAnimate` y `CoreConfetti` respetan `data-a11y-reduce-motion`.
- Navegación contextual de escritorio: `views/partials/core_workspace_context_nav.php` compone una miga semántica PineUI y serializa `#workspace-breadcrumb-catalog`. `GestorModulos::obtenerContextosNavegacionVistas()` deriva etiquetas, raíz interna y padre desde manifiestos y permisos, también para vistas autorizadas `menu:false`; la miga no replica iconos del sidebar y muestra únicamente la casa fija que siempre vuelve al Panel global, nunca a la `root_view` de un módulo externo. Un tercer nivel exige una vista real con `parent_view`, no metadatos improvisados por el fragmento. El normalizador de módulos externos conserva ese `parent_view` sólo si nombra otra vista del mismo manifiesto. Una ficha puede declarar un único `[data-workspace-breadcrumb-label]` oculto en `#main-content` para que el runtime use el nombre seguro de la entidad como último nivel; sin él conserva el título de vista. Los ancestros conservan fallback HTML y HTMX, mientras la vista actual es sólo ubicación (`aria-current="page"`); no hay desplegable ni dependencia de `history.back()`. Como la topbar persiste, `assets/js/core-workspace-breadcrumb.js` captura el clic de sus enlaces y entrega a HTMX la ruta vigente, en lugar de reutilizar el handler registrado para la URL inicial; conserva `href` para fallback y los clics modificados nativos. `cliente_ficha`, `prospecto_ficha` y `tickets_view` fijan este patrón; `src/UI/ProfileDetailRoutes.php` conserva como aliases sólo los GET históricos sin acción. El runtime sincroniza la URL canónica tras HTMX e historial. Las acciones y mounts `topbar.actions` permanecen en el panel lateral, `topbar.icons` se reserva para utilidades persistentes y `topbar.module_menu` ya no tiene superficie en la topbar.
- Dashboards personalizables: `assets/js/core-dashboard-grid.js` y `docs/DASHBOARD_GRIDSTACK_CONTRACT.md`. CoreDashboardGrid ofrece geometría GridStack mediante `mount()` y selección estándar mediante `mountSelection()`. El Dashboard CRM usa selección: orden fijo de catálogo, tamaños responsive por perfil, paneles en columnas independientes de altura natural y persistencia exclusiva de visibilidad, sin drag, resize, canvas oculto ni vendor GridStack. La selección abierta puede declarar `allowReplace` para intercambiar un bloque visible por uno oculto sólo dentro de Personalizar; los slots de capacidad usan `replaceOnly`. Los lienzos geométricos conservan `h`, `heightMode`, coordenadas, compactación, restauración y control de cargas asíncronas. Theme V2 controla la presentación de ambos modos mediante `component.dashboardGrid` y `recipes.dashboard`.
- KPI/cards: `CONTRATO_CORE_KPI_CARD.md` define la frontera de tarjetas métricas. CoreDashboardGrid contiene y persiste widgets; CoreKpiCard resuelve label, valor, unidad, comparación visual y navegación sin calcular datos ni inferir permisos. Una `trend.series` real se compone como sparkline Canvas de CoreECharts, sin ejes, leyenda ni tooltip; sin histórico conserva el indicador direccional. Usa altura por contenido sin scroll interior. Los once KPI del Dashboard CRM y los tres KPI de Gastos consumen `views/partials/core_kpi_card.php`; los grupos KPI de otros dashboards siguen como candidatos de lotes explícitos.
- Perfiles extensibles: `src/CustomFields/CustomFieldService.php` mantiene definiciones y valores para cliente/prospecto. Los módulos conservan ownership por `owner_module_slug`; la conversión solo traslada claves declaradas explícitamente como transferibles.
- Identidad comercial: `src/CRM/CommercialIdentity.php` es la representación persistente de Clientes y Prospectos. `CommercialIdentityService` es el único escritor de preset/foto: crea fotos en `MediaLibrary` con alcance de entidad, sustituye o retira la anterior sin huérfanos y conserva la referencia durante Prospecto → Cliente. Los modales de alta y edición de Cliente y Prospecto componen el control multipart `CoreFilePond`; las fichas sólo muestran la identidad ya definida y las altas no interactivas mantienen el fallback DiceBear. Las fotos se leen exclusivamente por el descargador protegido con permiso de entidad. Consumidores nuevos deben componer esta capacidad, no crear almacenamiento o URLs de avatar.
- Dashboard comercial: `actions/dashboard/stats.php` entrega los diez leads más recientes y su identidad persistida sólo como datos; consulta las columnas de avatar únicamente cuando la migración ya existe para no vaciar el panel durante un upgrade. `list_recent_leads` compone la primitive protegida y filtra en cliente por período (siempre/7 días) y procedencia, persistiendo esa preferencia en `localStorage` sin recargar. El widget se elimina del catálogo cuando el grupo no tiene `prospectos.ver`; no se sustituyen fotos por URLs públicas ni se vuelve a calcular el avatar en la bandeja.
- Alta declarativa de campos por manifiesto: un módulo declara `custom_field_surfaces[]` (quién es editable), `custom_field_sections[]` (etiqueta y orden de sección) y `custom_fields[]` (sus definiciones) en `manifest.json`; la forma de las tres claves y sus motivos de rechazo viven en `modules/EXTERNAL_DEV_GUIDE.md` §3.3 y §3.4, que es su documento canónico. Las decisiones del core que esa guía no gobierna: **(1) dónde se aplica** — `GestorModulos::sincronizarDefinicionesCamposPersonalizados()`, dentro de `sincronizar()` y junto a `sincronizarPermisosGrupo()`, no en `instalarModulo()`, porque una actualización por ZIP sobre un módulo ya instalado no vuelve a pasar por la instalación y su `custom_fields[]` nuevo no llegaría nunca; **(2) qué gana** — el módulo CREA la fila que falta y no actualiza ninguna columna de una fila existente, ni `label` ni `sort_order` ni `is_active`, que es el criterio de `sincronizarPermisosGrupo()` con `is_allowed` y el de `energia` con su `ON DUPLICATE KEY UPDATE id = id`; **(3) hasta dónde** — `CustomFieldSurfaceRegistry::manifestEntityTypeWhitelist()` limita el destino a las superficies EAV del core (`client`, `prospect`; `form` no, su esquema es versionado) más las que el propio manifiesto declara, y una clave que ya pertenece a otro dueño se reporta como choque en vez de adoptarse. El alta pasa siempre por `upsertDefinition()`, que es quien rechaza la identidad que el core gestiona en columna nativa. Recorrido: `tests/custom_fields_manifest_contract_journey_test.php`.
- Un solo renderizador de campos personalizados por lado: `views/partials/custom_field_control.php` es el EDITABLE (modal de cliente y de prospecto) y `views/partials/custom_field_profile_values.php` es el de SÓLO LECTURA de la ficha (perfil de cliente y de prospecto). Las dos fichas le pasan el mismo contrato de dos variables — `$custom_field_profile_groups` (salida de `CustomFieldService::groupBySection()`) y `$custom_field_profile_values` (salida de `getEntityValues()`) — así que la sección, su etiqueta y el orden salen del diseño guardado y nunca del marcado de la ficha. El renderizador de ficha NO filtra las definiciones de identidad, al contrario que el modal: el modal las oculta porque su valor ya no se puede escribir, pero una fila escrita antes de la migración de identidad sigue en `custom_field_values` y esconderla borraría de la pantalla un dato que existe. La ficha va FUERA de `#client-profile-layout` / `#prospect-profile-layout` porque `EntityProfileWidgetCatalog` comparte una sola composición entre las dos bajo el ámbito `entity_profile`, y dar de alta un widget nuevo cambiaría la composición ya guardada de la otra. Recorrido: `tests/custom_field_profile_render_journey_test.php`.
- Clave de campo repetida: `upsertDefinition()` la comprueba y la RECHAZA CON MENSAJE antes de escribir, en el alta y también al renombrar hacia una clave ocupada. `uq_custom_field_entity_key` sigue siendo la autoridad; sin esta comprobación estallaba como `PDOException` y el `catch` general de `actions/configuracion_campos/save.php` la convertía en «No se pudieron guardar los campos personalizados», que no dice ni cuál es el problema ni cómo salir.
- Extensiones de interfaz: `mounts/` y mounts declarados por módulos. Un
  `sidebar.main` es una entrada del shell persistente: conserva fallback
  `admin.php`, navegación `router.php` por HTMX hacia `#main-content`, swap
  `innerHTML` y `hx-push-url` a `admin.php`; no ejecuta scripts ni listeners
  globales. La regresión `tests/module_sidebar_alignment_contract_test.php`
  impide reintroducir mounts no integrados.
- Datos y cambios de esquema: `db/migrations/mysql/`, `db/migrations/sqlite/` y `dominios/DATOS_MIGRACIONES.md`.
- Booking core: `BookingService` mantiene la reserva pública directa y la comunicación de citas; `BookingReservationProjector` proyecta al calendario único y `ReminderCron` reutiliza el runtime común de correo para invitado y staff. Los bloqueos son eventos core `booking_block`.
- Extracciones agenticas: `src/Extracciones/ExtractionService.php` centraliza lectura, curación y auditoría para la API REST; los envíos y la conversión de entidades se mantienen en sus dominios core respectivos.
- Firmas digitales: `CONTRATO_CORE_FIRMAS.md` define `crm.signatures.core`; `modules/firmas_digitales/` publica una implementación experimental verificada con proveedor simulado, sin afirmar firma cualificada ni validación legal de producción.
- Patrones de interfaz: `CATALOGO_PATRONES_UI.md`.

El registro se amplía cuando se crea una capacidad transversal. El detalle de uso permanece en su contrato o dominio correspondiente.

## Documentación contextual, no manual

La IA actualiza documentación durante el cambio cuando crea, mueve o modifica una superficie reutilizable, una ruta, endpoint, entry point, servicio, contrato, migración, permiso, integración o flujo entre dominios. Debe actualizar el mapa técnico y solo los dominios afectados.

## Un dato, un dueño

| Información | Documento canónico | Qué no debe repetirse fuera |
| --- | --- | --- |
| estructura, rutas físicas, entry points y superficies reales | `arquitectura/MAPA_TECNICO.md` | listados completos de rutas en bitácoras o planes |
| capacidad transversal, punto de extensión y regla de reutilización | este documento o su contrato específico | copias de primitives o patrones en vistas/módulos |
| contrato y detalle funcional por área | `dominios/<AREA>.md` | especificaciones de dominio en el mapa o changelog |
| estado de relevo y siguiente acción | `continuidad/BITACORA_SESION.md` | narración técnica o historial completo |
| hitos de impacto | `continuidad/CHANGELOG_IMPACTO.md` | rutas y detalle ya documentados en arquitectura/dominios |
| trabajo con dependencias abierto | `planes/INDICE.md` y su plan enlazado | roadmaps paralelos o pendientes en bitácoras |
| lógica exclusiva de un módulo externo | `modules/<slug>/README.md` y archivos locales | detalle operativo del módulo en documentación global |

Al migrar o consolidar documentación, mover el contenido al dueño canónico, sustituir la fuente anterior por una referencia breve o archivarla, y actualizar los enlaces. Nunca duplicar el texto para “asegurar” continuidad.

La bitácora registra el estado de relevo al cerrar una sesión de desarrollo; el changelog solo registra hitos de impacto. Ninguno repite el detalle técnico ya presente en el mapa o el dominio. No existe un paso manual `actualizar`: la decisión nace del alcance real del cambio.

## Planes y continuidad

Un plan solo se crea o actualiza en `planes/` cuando hay trabajo multi-sesión, dependencias o una decisión aún abierta. Debe enlazarse desde `planes/INDICE.md`; una tarea pequeña se resuelve sin crear un plan. Los planes cerrados pasan a `archivo/planes/`.

## Ciclo de vida de usuarios

`src/Application/Service/UserLifecycleService.php` es el servicio transversal para transferir referencias y eliminar un usuario. La acción `actions/usuarios/delete.php` lo usa tanto en Usuarios como en Configuración > Usuarios, manteniendo el permiso de la vista concreta. Las referencias se descubren por metadatos y por columnas comunes de autoría; las claves únicas de asignaciones se fusionan antes del `DELETE`.
