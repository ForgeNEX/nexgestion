# Mapa técnico actual de NEXGestion

Snapshot de arquitectura a 2026-08-16. Describe superficies reales del repositorio, no el historial de sesiones.

## Entradas y runtime

- `index.php`: selector de acceso.
- `admin.php`: shell del CRM para personal; `crmOpenView` concentra navegación programática, URL documental, historial HTMX acotado a `#main-content`, aborto de carreras y fallback sin HTMX. El evento `sidebarActualizado` revalida sidebar, topbar y Launchpad sin recarga completa. El icono de Medios abre `views/partials/media_utility.php` como modal global CorePines sin navegar; `elfinder_host.php` y el conector existente mantienen el gestor y sus permisos.
- `router.php`: composición de vistas y acciones HTMX del core; también despacha capacidades declaradas de módulos. La acción `apply_permission_template` aplica o previsualiza plantillas masivas de permisos desde Configuración > Seguridad. El fragmento interno `launchpad_fragment`, protegido por `crm_core/apps.ver`, recompone `views/partials/launchpad_catalog.php` desde la navegación autorizada del grupo.
- `portal.php`: acceso y experiencia de cliente.
- `api/index.php`: API REST versionada; `api/RouteContractCatalog.php` clasifica sin intervenir en despacho las audiencias externa, agentic, staff y portal. Los contratos viven en `api/*-openapi.json`.
- `error.php` y `error_handler.php`: frontera común de errores web/HTMX con identificador de solicitud, diagnóstico sanitizado y reporte técnico opcional; `actions/errors/report.php` entrega el reporte al buzón interno mediante el SMTP del CRM.
- `public/`: superficies públicas, incluidos formularios públicos.
- `sse.php`: notificaciones en tiempo real; una conexión nueva siembra el cursor con `core_notif_realtime_snapshot()` y entrega un resumen sin reproducir avisos históricos como eventos nuevos. `src/Notifications/` y `src/Jobs/` mantienen los canales Web Push y FCM móvil, siempre desacoplados mediante cola.
- `docker/control_plane/app.py`: panel separado de gestión de tenants; expone login, `/forgot-password` y `/reset-password` con tokens MySQL de un solo uso y correo SMTP de `.env.tools`. Sus índices administrativos son Tenants y Cuentas: una cuenta es la identidad canónica y acumula capacidades de cliente, partner o administración; el perfil `partners` conserva rango, jerarquía y canal como extensión comercial opcional dentro de la ficha de cuenta. Actividad enlaza las fichas y `/admin/audit` conserva la auditoría global con detalle plegado. `/admin` compone únicamente el read model de la pestaña activa, usa HTMX local como mejora progresiva sobre `#admin-panel`, comparte paginación de tablas desde `static/control-plane.js` y divide Facturación mediante `billing_view=catalog|offers|discounts`. El autoservicio `/account` compone CRM, oferta directa y cobros Stripe ya procesados, y `/account/billing/portal` abre el portal únicamente tras resolver una cuenta directa desde los tenants propiedad de la sesión. Su facturación Stripe también gestiona ofertas privadas posteriores a cortesía, con Checkout mixto, recordatorio y suspensión por vencimiento.
- El contrato de próximo pago del Control Plane conserva la proyección runtime en `tenants.next_payment_due_at` y el snapshot comercial de la solicitud en `tenant_requests.next_payment_due_at`; `20260814_0031_tenant_request_next_payment_due_at.sql` realiza el backfill legacy antes de que Partner, Administración o Cuenta lean el dato.
- La instalación de módulos del CRM es local: todo manifiesto externo presente
  en la imagen publicada por `.allowmodules` puede instalarse, activarse,
  desinstalarse y reinstalarse en cualquier tenant; `installed` y `enabled`
  continúan siendo estados locales. La sesión de Módulos también recibe ZIPs
  atestados mediante MCP, los valida antes de extraerlos y conserva su lifecycle
  bajo los permisos del tenant.

## Capas del core

- `src/Fichador/`: dominio nativo de registro de jornada. `GestorModulos::obtenerManifiestosCore()` incorpora su descriptor con slug `fichador` e `is_core=true`: conserva las cinco vistas, acciones, permisos `fichador_*`, API staff y alias público `fichador/kiosco`. El esquema inicial pertenece a `db/migrations/{mysql,sqlite}/20260924_000001_fichador_core.sql`; el entrypoint `bin/migrate_core_and_modules.php` ejecuta después el ajuste idempotente de columnas históricas. El Dockerfile incluye `src/` desde el contexto base y `.allowmodules` ya no enumera Fichador. `src/Jobs/FichadorAutoCloseJob.php` carga el dominio del core. Integraciones físicas se presentan en Administración > Integraciones, sin conectores activos hasta validar equipo y firmware.

- `src/`: servicios y runtime de dominio; incluye `Modulos`, `UI/List`, Billing, Forms, Media, Jobs, Automation y demás capacidades core.
- `api/resources/McpDeveloperResource.php`: frontera MCP Streamable HTTP
  `GET|POST /api/v1/mcp/developer` para módulos del tenant. Compone scopes API,
  rate limiting general, idempotencia, workspace `modules_custom`, validación y
  los únicos contratos y guías que una IA externa puede descubrir.
  `ModulePlatformContextProvider` entrega a `get_platform_context` una huella
  determinista y no sensible de esos contratos/guías, runtime y capacidades
  públicas; no lee ni serializa secretos, configuración ni rutas del host.
  `src/Modulos/Developer/Contracts/` publica contratos por atributo y
  `src/Modulos/Developer/Guides/` declara las guías Markdown externas mediante
  atributo; `PublicModuleGuideCatalog` sólo resuelve esos recursos revisados.
  `resolve_module_recipe` convierte un profile `module.spec` en contratos,
  recursos, archivos, límites y aceptación revisados antes de mutar el
  workspace. Para `staff_crud`, `scaffold_module` recibe el profile/spec y
  genera manifest, SQL MySQL/SQLite, guard, actions, vista CoreList y mount
  dentro del namespace tenant; `module.workflow` obliga a validar por MCP y a instalar/activar
  desde la sesión autorizada de Módulos; `McpClientCatalog` fija
  configuraciones sin secreto únicamente para los pilotos Codex, Claude Code y
  VS Code; los demás clientes no se anuncian sin una validación real.
  `ModuleDevkitSnapshotService` publica además
  `crm://developer/devkit/module/v1`: un snapshot portable versionado de
  contratos, recetas, política de paquete y SDK con hash. El SDK permite
  validar/smoke local y comparar la huella/política contra el tenant antes de
  atestar; jamás transfiere el ZIP ni altera la instalación manual.
- Las conexiones externas personales se documentan en
  `CONTRATO_CONEXIONES_EXTERNAS.md`: cada tenant conserva localmente la
  credencial cifrada y cada usuario es dueño de su conexión. Google Calendar
  proyecta eventos CRM hacia calendarios de trabajo creados por NEXGestion, sin
  leer calendarios personales ni compartir credenciales.
- `helpers.php`: utilidades transversales de rutas públicas y resolución de la
  base canónica HTTPS de la API agentica (`app_agent_*_url`).
- `src/Application/Service/ProfileActivityService.php`: read model común del Centro de actividad de perfiles; combina notas heredadas/core e interacciones para clientes y leads, y convierte referencias de correo/ticket en enlaces de origen.
- `src/Application/Service/ActivityObservatoryService.php`: read model readonly del Modo oficina; combina sesiones, última conexión auditada, fuente web/móvil, contadores de notas, auditoría y actividad agentica con identidad estable por `users.id`, personajes IA desde `agent_profiles` asignados a API keys, agrupación por `users.department`, avatar humano/robot resuelto en servidor y cursores independientes. `POST /staff/auth/heartbeat` y `app_android_flutter/lib/core/services/mobile_presence_service.dart` renuevan la presencia staff móvil sin recargar la app.
- `src/Mobile/AppReleaseManifest.php`: resuelve y valida el manifiesto oficial de versiones de escritorio; Login y Mis aplicaciones usan su URL Windows y versión actuales, sin exponer enlaces de descarga no oficiales ni obsoletos.
- `src/Audit/audit.php`: registro de auditoría y presentador compartido de actores, eventos, recursos, enlaces staff y detalles técnicos para las superficies de trazabilidad.
- `src/Tickets/ticket_message_renderer.php`: frontera segura común para mensajes de Tickets; transforma texto plano y sanea el HTML de `CoreRichEditor` antes de renderizarlo en staff o portal cliente.
- `src/Reports/`: catálogo, contrato de proveedores, resultados normalizados y exportación del Centro de Informes. La vista core es `views/informes.php`; los módulos entran por el mount `reports.catalog`.
- `src/CustomFields/CustomFieldService.php`: extensiones de perfil de cliente/prospecto, con definiciones propiedad del core o de módulos y transferencia controlada durante conversión. `normalizeManifestDefinitions()` y `normalizeManifestSections()` son el criterio único de las claves `custom_fields[]` y `custom_field_sections[]` del manifiesto, compartido por `GestorModulos` y `scripts/validate_module_manifests.php`; `planManifestDefinitions()`/`planManifestSections()` deciden qué falta, qué ya está y qué choca de dueño.
- `src/Modulos/ModuleEntityRelationService.php` y `router.php?view=module_relations&action=search`: frontera staff autenticada para que módulos externos relacionen datos propios con cliente o prospecto. Reutiliza búsqueda core, aplica `clientes.ver`/`prospectos.ver`, devuelve identidad mínima y nunca publica tablas, rutas, API keys o Bearer al navegador; `assets/js/core-entity-select.js` es la primitive HTMX idempotente que la consume.
- `src/Modulos/Developer/ModuleWorkspaceService.php`, `ModuleWorkspaceGuard.php` y `ModuleInstallPreflightService.php`: frontera MCP de `modules_custom`. `apply_module_changes` valida paths y hashes, usa staging oculto y rollback para publicar lotes de un módulo; `deleteDraft()` sólo retira borradores que la tabla `modules` confirma como no instalados. `preflight_module_install` lee únicamente manifest/SQL/literales PHP, ejecuta SQLite en memoria e inspecciona modelo, migraciones y uninstall sin conectar al tenant; MySQL queda `not_available` hasta contar con runner certificado. `api/resources/McpDeveloperResource.php` los expone con scopes independientes, sin rutas del host ni lifecycle remoto.
- `src/Modulos/Developer/ModuleRuntimeStateService.php` y `ModuleRuntimeDiagnostics.php`: estado runtime readonly y registro acotado de fallos de módulos custom. El registro conserva request ID, tipo, ruta relativa, clase y mensaje saneado bajo `LOG_PATH`; MCP sólo puede leer las entradas del slug solicitado y no el log operativo general.
- `src/Modulos/Developer/PublicCapabilityCoverageCatalog.php` y `scripts/generate_mcp_public_capability_coverage.php`: derivan desde contratos, assets, hooks y primitives el baseline `api/mcp-public-capability-coverage.json`, con hashes de schema, changelog semántico y mapa de cobertura para CI. La generación rechaza cambios de schema sin una nueva versión del descriptor; la auditoría MCP exige que cada capacidad tenga receta, regla, fixture y validador existentes.
- `src/CustomFields/CustomFieldSurfaceRegistry.php`: registro declarado de superficies editables (core + `custom_field_surfaces[]` de módulo) y, con `manifestEntityTypeWhitelist()`, la frontera de a qué `entity_type` puede sembrar campos un módulo.
- `src/Application/Service/TaskService.php`: contrato canónico de creación de tareas compartido por la acción web, REST y acciones agentic; concentra sincronización de asignaciones/etiquetas, recordatorios, hooks, webhooks y avisos.
- `src/Application/Service/UserLifecycleService.php`: transferencia transaccional de autorías, asignaciones, preferencias, layouts y referencias hacia un usuario destino antes de eliminar una cuenta; protege al administrador principal y bloquea la autoeliminación.
- `src/Application/Service/BookingService.php`, `src/Booking/BookingCommercialLinker.php`, `src/Booking/BookingReservationProjector.php` y `src/Automation/ReminderCron.php`: booking confirma altas públicas directamente cuando el hueco está disponible, vincula de forma idempotente cliente o prospecto y proyecta reuniones al calendario core; su eliminación es transaccional entre proyección canónica, evento y legacy, y sanea espejos legacy huérfanos sin dejarlos listados. Tareas y reuniones deduplican recordatorios por revisión, mientras tareas agrupa el correo por destinatario y evita ráfagas de ventanas atrasadas.
- `src/Triggers/TriggerEngine.php` y `src/Automation/AutomationEngine.php`: runtime de automatizaciones y cron. Las tareas automáticas se identifican por `source_type/source_id`; los pasos diferidos `task.*` rehidratan estado y se anulan ante una fuente terminal. `escalate_task` actualiza prioridad en la tarea vencida original sin reutilizar `due_at` como reloj de escalado.
- `src/Billing/Verifactu/VerifactuService.php`: motor SIF fiscal. Su versión oficial (`VERIFACTU_SIF_VERSION`) es independiente de la versión técnica del CRM y la gobierna la plataforma; cada factura conserva el perfil fiscal usado al emitirse.
- `actions/`: handlers del core por dominio.
- `views/`: vistas core y `views/partials/` reutilizables; `core_workspace_context_nav.php` compone el breadcrumb contextual de escritorio integrado en `admin.php`, con catálogo de módulo/vista/padre filtrado por `GestorModulos`. `cliente_ficha.php` y `prospecto_ficha.php` son vistas `menu:false` hijas de sus listados; `src/UI/ProfileDetailRoutes.php` centraliza sus aliases GET históricos sin interceptar acciones. Las acciones `topbar.actions` permanecen en el panel lateral; la topbar no renderiza menús modulares.
- `views/partials/profile_activity_hub.php`: superficie común de actividad vinculada al perfil para clientes y leads; permite filtrar notas/interacciones por tipo y origen y abrir el correo o ticket de origen cuando existe.
- `views/partials/core_detail_section.php`, `core_field_grid.php` y `core_setting_row.php`: composición CoreDetail para lectura y configuración; las vistas aportan datos, acciones y formularios, mientras el core fija regiones semánticas y Theme V2 su presentación.
- `views/partials/core_form_field.php` y `core_action.php`: frontera declarativa para campos y acciones staff. Generan markup, accesibilidad y variantes estables; `assets/css/core-pines.css` enlaza la gramática con Theme V2 y con los aliases de Modal CorePines.
- `src/UI/List/`, `views/partials/core_list_complete.php`, `core_table.php` y `assets/js/core-list.js`: contrato CoreList v2 para tablas staff; el dominio autoriza filas, filtros y valores `ListSort`, mientras el compositor resuelve toolbar, paginación, orden por cabecera opt-in y preferencias locales sin aceptar campos SQL desde el navegador.
- `views/partials/core_table_empty_state.php`, feedback HTMX global en
  `admin.php`, `ui_render_badge()` y los acentos Theme V2 componen la frontera
  vigente de estados, badges e indicadores; `CONTRATO_CORE_STATES.md` documenta
  qué parte pertenece al core y qué parte conserva cada dominio antes de crear
  partials o guardas nuevas.
- `views/partials/audit_observatory.php`, `assets/css/activity-observatory.css` y `assets/js/activity-observatory.js`: escena 2.5D de lectura retrasada, con directorio textual, pan/zoom, selección de personaje y detalle contextual; no ejecuta acciones.
- `views/partials/clientes/detalle.php` y `views/prospectos.php`: montan el Centro de actividad con las fuentes de notas/interacciones, manteniendo las vistas especializadas de tareas, correos y documentos; Cliente 360 ofrece las pestañas estables `Notas` e `Interacciones` para que la actividad no dependa del layout personalizado.
- `mounts/`: extensiones contextuales de superficies core.
- `assets/`: runtime frontend y recursos; las primitives comunes viven en `assets/js/core-*.js`. `assets/js/core-pines.js` y `assets/css/core-pines.css` exponen el contrato PineUI/CorePines; `assets/js/core-select.js` ofrece la fachada native/PineUI idempotente; `assets/js/core-identity-profile.js` comparte la matriz documental de Clientes/Prospectos. `assets/vendor/pines/` conserva sólo procedencia/licencia de referencia y no se carga como runtime completo.
- `CONTRATO_CORE_OVERLAY_MENU.md` documenta la frontera de Dropdown, Popover
  acotado, Command, Banner, Switch y Copy to Clipboard sobre la base de
  CorePines. Copy, Dropdown anclado y AssignmentPicker ampliado con
  `closeOnToggle` ya tienen consumidores reales; Popover acotado sigue
  pendiente y no sustituye AssignmentPicker para etiquetas/asignaciones.
- `assets/js/core-asset-loader.js`: registro deduplicado de vendors bajo demanda. Driver.js se solicita al iniciar una guía; FilePond, Flatpickr, GridStack, ECharts, EditorJS, Three.js (`assets/vendor/three/` + `CoreThree`) y demás adaptadores conservan sus runtimes especializados. `scripts/audit-shell-performance.mjs` inventaria peso raw/gzip/brotli del shell y falla si aparece JavaScript bloqueante fuera de HTMX/SSE o se supera el presupuesto de 64 KiB.
- Configuración staff usa un shell HTMX persistente en `views/configuracion.php`, con `#config-seccion` como único destino de navegación y mutación interna. `assets/js/core-config-spa.js` publica `window.CoreConfigSpa` para recargas de sección; las asignaciones de permisos de `views/modulos.php` lo consumen cuando están montadas dentro de Configuración. `Configuración > Barra lateral` separa los defaults de escritorio (pines ClickUp en `settings.sidebar_clickup_defaults_v1`, propagados como preferencias individuales) de la estructura global móvil legacy (`settings.sidebar_menu_overrides_v1`).
- `assets/js/core-scroll-preservation.js` publica `window.CoreScrollPreservation` y mantiene la posición del contenedor `#main-content` durante swaps HTMX; neutraliza los modificadores heredados que ordenaban volver al top.
- El contrato SPA global exige que los cambios internos de contexto usen swaps HTMX retargeteados y `HX-Push-Url`; `router.php` conserva como excepciones explícitas únicamente sesión expirada, recuperación técnica y salidas externas.
- `src/Themes/ThemeSchema.php`, `ThemeResolver.php` y `ThemeCompiler.php`: contrato, resolución y compilación de Theme V2. `ThemeManager::buildRuntimePayload()` y `assets/js/core-theme-runtime.js` aplican en caliente el CSS compilado, atributos `data-ds-*`, compatibilidad, fuentes y metadatos del navegador; `assets/css/theme-runtime-v2.css` adapta tokens a superficies y roles semánticos; `assets/js/core-echarts.js` consume `component.chart`/`semantic.data`; Theme Studio persiste estados, series y los tokens de iconografía ClickUp. `src/UI/LineMdSidebarIcons.php` resuelve y ordena localmente los glifos Line MD para las vistas core y Más; `views/sidebar_clickup.php` ejecuta su construcción CSS secuencial y `assets/js/core-clickup-sidebar-icon-motion.js` queda como fallback para SVG externos.
- `layout.shell=framed-workspace` es la receta opt-in de Nexo Foundation para el marco oscuro del shell staff; conserva IDs, estado y ancho del sidebar. Su geometría y fallback móvil pertenecen a `CONTRATO_CORE_SHELL.md`.
- `themes/nexo-focus.json` y `themes/nexo-focus-dark.json` son una pareja Theme V2 adicional que consume esa misma receta de shell. Su ajuste opt-in de lectura en Tareas y translucidez de utilidades flotantes vive al final de `assets/css/theme-runtime-v2.css`; no introduce rutas ni runtime nuevos.
- `src/Geo/PostalWeatherService.php` lee `settings.business_postal_code`/`business_country` para la cápsula de `admin.php`; resuelve coordenadas por Zippopotam.us y previsión por MET Norway desde servidor, con caché PSR-16 y fallback sin clima. `views/configuracion_general.php` y `actions/configuracion/save_general.php` son el formulario y escritor del código postal empresarial.
- `assets/js/core-dashboard-grid.js`: dashboards personales. `mount()` usa GridStack para coordenadas/tamaños; `mountSelection()` usa flujo CSS estable y sólo persiste visibilidad. Ambos consumen Theme V2 y `LayoutEngine`.
- `db/migrations/mysql/` y `db/migrations/sqlite/`: evolución de esquema por motor.
- `admin.php?view=booking_panel` reutiliza `core_calendar_events` para los bloqueos `booking_block`; no mantiene una fuente de disponibilidad paralela.

## Extensiones y productos asociados

- `modules/<slug>/`: módulos externos con manifiesto, vistas, acciones, datos y documentación local. El manifiesto puede declarar `clickup_show.links`; `GestorModulos` deriva un fallback desde `menu:true` y lo entrega filtrado por permisos a `views/sidebar_clickup.php`. `modules/firmas_digitales/` publica la implementación experimental de `crm.signatures.core` con proveedor simulado.
- `modules/sistema_seguimientos/`: el borrado de prospectos Kanban sin fase se despacha como acción POST `kanban_delete_stageless` y exige `gpc_kanban.eliminar`; la vista no muta datos fuera del dispatcher.
- `themes/`: temas visuales instalables; los documentos v2 pueden controlar foundations, estados, datos, componentes, recetas, layout y acentos de navegación por `view-id`.
- `docker/`: despliegue, operaciones, control plane, store y Labs. `crm deploy` crea infraestructura ausente con `--no-recreate`, espera su disponibilidad y nunca recrea servicios compartidos; la recreación queda en `ops.py infra update` o `infra install --recreate`. Los tenants se enlazan por defecto a loopback y NPMplus es su borde público. Store recibe un subconjunto `STORE_SMTP_*`, no el `.env.tools` completo. `crm update` recupera el env/runtime anterior si falla antes de migrar; las migraciones requieren recuperación deliberada.
- `crm sync-partner-delegate` proyecta por `docker compose exec` una delegación
  del Control Plane como Administrador local del tenant o la revoca sin
  recrearlo. Es un canal privilegiado host-local, no una API pública entre
  Control Plane y tenant; su estado comercial vive en
  `partner_tenant_delegations` y el mapeo local en `partner_delegated_admins`.
- `forgenex_auth.php` y `src/Auth/ForgeNexSso.php`: acceso web staff del tenant
  con la cuenta de ForgeNEX mediante OIDC Authorization Code + PKCE S256.
  Apache y Nginx publican `/auth/forgenex/login` y
  `/auth/forgenex/callback`; `TENANT_DOMAIN` fija client_id y redirect_uri.
  League realiza el intercambio como cliente público y Firebase JWT verifica
  ES256 contra la JWKS del emisor fijo. `auth_external_identities` enlaza el
  `sub` con `users`; las altas SSO tienen `forgenex_sso_only=1` y no aceptan
  contraseña local. El login local se conserva. El antiguo `google_auth.php`
  sigue en el árbol para compatibilidad con integraciones móviles/legadas,
  pero ya no se ofrece en los formularios web.
- `docker/control_plane/app.py`: el broker de conexiones Google de producto
  usa `CP_GOOGLE_INTEGRATION_*`, callback fijo propio, PKCE y grants AES-GCM
  efímeros por tenant/actor/capacidad. No comparte cliente, estados ni grants
  con la identidad Google; `GCON-200` añadirá el consumidor local y la
  persistencia cifrada de la conexión.
- `docker/control_plane/app.py`: el mismo callback Google despacha también la
  identidad del panel. `control_plane_external_identities` vincula sólo un
  sujeto Google con un usuario existente; las solicitudes Google nuevas crean
  cuentas cliente activas y las dirige al onboarding. La propiedad de tenant
  se conserva separada de `partner_id`, que sigue siendo atribución comercial.
  `GET|POST /partner/courtesy` está retirado. Administración crea el CRM base
  como `admin_courtesy` desde Tenants y lo vincula una vez desde la ficha
  Partner, sin Stripe ni reprovisioning; al desactivar ese canal, la misma
  solicitud/tenant pasa una vez al ciclo directo de 14 días, conservando
  propietario y datos. Las
  nuevas invitaciones Partner pueden preparar un CRM mediante
  `partner_assisted_setup`: el Partner se proyecta como Administrador local y
  el destinatario reclama el tenant autenticado desde `GET /refer/<token>` /
  `/account/assisted-claim`. La reclamación inicia entonces la prueba directa,
  registra `owner` y conserva Checkout del cliente; una invitación vencida o
  revocada purga el setup no reclamado. `partner_id` sigue siendo atribución
  comercial, no ownership.
  La ficha Tenant puede además regularizar un runtime legacy sobre una cuenta
  cliente o Partner mediante `tenant_account_memberships.owner` y
  `tenant_requests.requester_user_id`, sin tocar `partner_id` ni recrear el
  runtime. `legacy_billing_starts_at` es una programación administrativa: el
  worker sólo cambia el estado a `payment_required` al llegar la fecha; el
  propietario inicia voluntariamente el Checkout directo desde Cuenta.
- `actions/onboarding/save_state.php`: persistencia JSON del recorrido guiado, aislada por usuario; `router.php?view=onboarding&action=save_state` es su único entry point staff.
- `app_android_flutter/`: cliente móvil Flutter. `BootstrapGate` elimina
  sesiones legadas y abre el login en cada arranque. El acceso usa correo,
  contraseña y OTP solo cuando el CRM lo exige; Google y el PIN local ya no
  forman parte de la app. `saved_credentials_store.dart` guarda usuario y
  contraseña opcionalmente en almacenamiento seguro por destino; no guarda
  OTP. Una sesión validada cifrada se conserva siete días para lectura offline
  de la misma cuenta y se revalida antes de sincronizar. El botón `Crear mi NEXGESTION` abre
  `https://panel.forgenex.com/account/onboarding`.
  `core/services/mobile_connection_service.dart` revalida la sesión staff al
  volver a primer plano, conmuta online/offline y sincroniza la outbox sin
  convertir un fallo de cola en un fallo de acceso.
  `cached_collection_store.dart` persiste snapshots cifrados por identidad
  también en Android, con caducidad de siete días y límite de tamaño, y
  `cached_data_notice.dart` presenta su fecha. El dashboard muestra primero
  datos locales, y el catálogo de módulos y el portal tienen fallback local;
  `local_mutation_state.dart` proyecta altas locales sobre Tareas, Notas y
  Presupuestos, mientras `mutation_outbox_status.dart` expone pendientes,
  operaciones que requieren revisión, reintento y descarte confirmado sin
  mostrar payloads. Los adjuntos de partes se validan contra el límite de 8 MB
  antes de leerlos en memoria.
- `modules/work_reports/api/staff_mobile.php`: adaptador de ejecución de rutas y partes libres para `GET/POST /staff/modules/work_reports/<operación>`; el servidor restringe cada operación al trabajador autenticado.
- `tests/` y `tools/`: validación y auditoría.

## Contratos que requieren coordinación

- URLs, endpoints y acciones: `dominios/RUTAS_CONTRATOS.md`.
- API: `dominios/API.md` y `api/openapi.json`.
- Audiencias API: `docs/api/CONTRATOS_SUPERFICIES.md`, `api/RouteContractCatalog.php` y `scripts/audit_api_openapi.php`.
- Datos y migraciones: `dominios/DATOS_MIGRACIONES.md`.
- Módulos externos: `dominios/MODULOS.md` y `src/Modulos/GestorModulos.php`.
- Framework de listados: `CONTRATO_CORE_LIST.md` y `CONTRATO_CORE_LIST_MODULOS.md`.
- Estados, badges, indicadores y feedback visual: `CONTRATO_CORE_STATES.md`.
- Framework UIX global: `CONTRATO_UIX_FRAMEWORK.md`; coordina Theme V2,
  primitives core, compositores, dominios y guardas para que una capacidad
  visible repetible no se corrija vista por vista.
- Adopción UIX de módulos externos: `CONTRATO_UIX_MODULOS_EXTERNOS.md` y
  `modules/STACK_CORE_UI.md`; el core publica primitives y wrappers, el módulo
  conserva lógica vertical y documenta adopción/excepciones en su README.
- UI PineUI/CorePines: `CONTRATO_CORE_PINES.md`, `assets/js/core-pines.js` y `assets/css/core-pines.css`.
- Overlays avanzados y menús: `CONTRATO_CORE_OVERLAY_MENU.md`.
- Cabeceras de superficie: `CONTRATO_CORE_HERO.md` y `views/partials/module_hero.php`.
- Toolbar fuera de tabla: `CONTRATO_CORE_TOOLBAR.md`; documenta la frontera entre CoreHero, CoreList, calendarios/proveedores y controles de panel no tabular antes de extraer runtime.
- Dashboards CoreDashboardGrid: `assets/js/core-dashboard-grid.js`, `docs/DASHBOARD_GRIDSTACK_CONTRACT.md` y persistencia en `src/Layout/LayoutEngine.php`; GridStack queda para geometría libre y el Dashboard CRM usa selección estática. La selección abierta puede declarar intercambio con `allowReplace`; los slots fijos conservan `replaceOnly`. Los mounts externos entran por `dashboard.widgets`.
- KPI/cards: `CONTRATO_CORE_KPI_CARD.md`; separa tarjetas métricas de dominio de la persistencia/layout de CoreDashboardGrid y de los tokens Theme V2.
- Centro de Informes: `views/informes.php`, `src/Reports/`, `docs/INFORMES_CATALOG_CONTRACT.md`; los informes profundos no se mezclan con `dashboard.widgets` y se registran por `reports.catalog`.
- Extracciones agenticas: `src/Extracciones/ExtractionService.php`, `api/resources/ExtractionsResource.php`, `/api/v1/extractions` y `dominios/API_AGENTES.md`.

## Convención visual de listados

- `assets/js/core-select.js` conserva todos los `<select data-core-select>` como fuente de verdad, expone aliases de compatibilidad y se remonta de forma segura tras HTMX. Los enums y catálogos cortos usan native; clientes, leads y catálogos grandes usan el motor PineUI buscable; los multi-valor con chips usan `CoreTagify`/combobox remoto.
- Las vistas de módulo deben componer su cabecera con `views/partials/module_hero.php`; las acciones específicas se inyectan mediante `$moduleHeroActionsHtml` siguiendo `CONTRATO_CORE_HERO.md`.
- La adopción UIX de un módulo externo se declara por familia en su README:
  `adopted`, `compatible`, `legacy` o `exception`, enlazando pruebas o deuda
  local cuando existan.
- Las vistas de detalle o ajustes deben reutilizar CoreDetail (`core_detail_section.php`, `core_field_grid.php`, `core_setting_row.php`) y mover la edición contextual a Modal CorePines, sin alterar el contrato HTMX del dominio.
- Los campos y acciones staff cubiertos deben declararse con CoreForm/CoreAction. El dominio puede decidir datos, layout y comportamiento, pero no reconstruir localmente label, control, padding, radio, color, foco, hover o jerarquía de botón.
- El widget de ayuda incluye un panel visible de privacidad, condiciones y límites (`views/partials/crm_help/widget.php`), con enlace a `privacy.php`; no equivale por sí solo a una política legal completa.
- `admin.php?view=espacios` reúne Tareas, Pizarras, Notas, Intranet, Formularios y Conocimiento en un shell HTMX persistente. La vista incluye las superficies oficiales de cada área, mientras `router.php` conserva sus rutas y permisos y solo cambia el destino de renderizado cuando recibe `espacios_embed=1`. `views/espacios.php` expone `window.CRMSpaces` para que recargas y navegaciones programáticas preserven el área alojada; además normaliza acciones HTMX heredadas y evita anidar el shell en su propio contenido.

El snapshot anterior se preserva en `archivo/snapshots/proyectotecnico_antes_de_reorganizacion_2026-07-23.md` como referencia histórica no normativa.
