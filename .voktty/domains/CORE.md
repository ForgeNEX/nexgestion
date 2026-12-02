# CORE

## Actualización 2026-08-16 (recordatorios sin loops ni ráfagas)

- Una conexión SSE sin cursor comienza en el último aviso visible y recibe `notification_summary`; el histórico pendiente actualiza la campana, pero no se convierte en una secuencia de toasts ni notificaciones de escritorio. Las reanudaciones con `Last-Event-ID` conservan la entrega incremental.
- CorePines y el fallback del shell conservan como máximo tres avisos visibles, dentro del área segura bajo la topbar y por encima del shell, pero por debajo de los modales.
- Los pasos diferidos de eventos `task.*` recargan la tarea antes de actuar y se anulan si está completada, cancelada, archivada o eliminada. El escalado de `task.overdue` puede elevar prioridad, pero nunca cambia `due_at`.
- Los recordatorios por defecto pasan a `1d,1h` para asignados directos. Una primera ejecución tardía registra todas las ventanas alcanzadas y emite sólo la más urgente; la campana usa una atención resoluble por tarea/revisión y el email se agrupa por usuario mediante `TASK_REMINDER_EMAIL_WINDOWS`.
- Completar una tarea resuelve su atención y marca como leídas todas las notificaciones enlazadas a la entidad. La cola acumulada no se borra ni se procesa como parte de este cambio; operación debe ejecutar el cron unificado con las colas `default,email,fiscal` y vigilar su drenaje.

## Actualización 2026-08-11 (ciclo de vida de avisos recurrentes)

- Los avisos recurrentes de automatización usan `notification_attention` con una `attention_key` estable por usuario y asunto lógico. `notifications` conserva el histórico y la campana transaccional existente.
- `prospect.inactive_72h` cambia de repetición por cooldown a una atención única por revisión de actividad; `task.overdue` usa una revisión derivada de `due_at`. Completar una tarea resuelve sus atenciones; reabrirla permite un nuevo aviso.
- Leer o marcar todo como leído deja la atención en `read`; `Aplazar` la deja en `snoozed` hasta una fecha limitada. Una nueva fecha límite o actividad genera una nueva clave y resuelve el aviso anterior.
- La migración 20260811 silencia copias históricas pendientes de los mensajes recurrentes conocidos, sin borrar histórico ni tocar notificaciones transaccionales, CoreChat o emails urgentes.
- `ReminderCron` mantiene la deduplicación por ventana, pero incorpora la fecha/hora de vencimiento o inicio en la revisión; reprogramar una tarea o reunión vuelve a habilitar sus ventanas sin reenviar la fecha anterior.
- Los módulos que emitan vencimientos repetibles deben conservar una clave estable y adoptar el ciclo de atención cuando el aviso represente un asunto abierto, sin modificar `core_notify()` para eventos transaccionales normales.

## Actualización 2026-08-10 (navegación de notificaciones y representantes)

- Los enlaces internos de la campana separan la URL visible (`admin.php`) de la petición de fragmento (`router.php`). Tanto los avisos renderizados inicialmente como los recibidos en vivo normalizan enlaces legacy antes de entregarlos a HTMX; una página completa nunca debe insertarse en `#main-content`.
- El evento `after_client_create` publica `representative_count`, calculado desde `client_representatives` después del commit. El preset «Empresa sin representante» exige simultáneamente `client_type=empresa` y `representative_count=0`.
- Los productores nuevos de notificaciones internas deben persistir rutas `router.php?...`; la normalización de la campana existe como compatibilidad para filas y automatizaciones anteriores.

## Actualización 2026-08-07 (Centro de actividad de perfiles)

- Cliente 360 y Prospecto 360 montan `views/partials/profile_activity_hub.php`
  como Centro de actividad común dentro del perfil.
- `App\Application\Service\ProfileActivityService` presenta juntas las notas
  heredadas (`client_notes` y la nota de perfil del lead), `core_notes` e
  `crm_interactions`, sin crear una segunda fuente de almacenamiento.
- La superficie admite actividad humana o agentica, filtros por tipo/origen y
  altas de nota/interacción desde la ficha. Las entidades especializadas
  (tareas, presupuestos, tickets y correos) mantienen sus propias vistas y se
  incorporarán progresivamente al mismo contexto.
- Las interacciones agenticas conservan fuentes `agent*`; `sent` y `completed`
  se normalizan a `contactado` para no presentarse como `pendiente`. Las
  respuestas agenticas de tickets vinculados proyectan una interacción sobre el
  cliente/lead sin sustituir el hilo del ticket.
- La regla de producto es: si una acción agentica no tiene entidad propia,
  deja rastro legible en el Centro de actividad del perfil; la auditoría técnica
  sigue separada.
- `crm_interactions` conserva referencias estructuradas al origen externo
  (`source_entity_type/id`, `source_parent_type/id`, `source_ref`). El correo
  saliente y las respuestas agenticas de tickets las rellenan; la ficha ofrece
  un enlace accionable al hilo/ticket original y Agentico puede leer el mismo
  contexto sin consultar logs técnicos.
- Cliente 360 expone además pestañas estables `Notas` e `Interacciones`. Cada
  una presenta únicamente su tipo de actividad, aunque el layout de Vista
  general haya sido personalizado y no incluya widgets de actividad.

## Actualización 2026-08-07 (Actividad legible)

- `src/Audit/audit.php` conserva el registro técnico y expone el vocabulario funcional común para actores, eventos y recursos.
- `Configuración > Auditoría` presenta los eventos humanos, del sistema y agenticos con resumen legible; `event_name`, `event_type`, metadata y correlación quedan disponibles en detalles expandibles.
- `views/partials/agent_activity_cards.php` reutiliza el mismo contrato en `Configuración > Agentes`, incluyendo enlaces para clientes, prospectos, tareas y tickets cuando la ruta staff es conocida.
- No se modifica el esquema ni se crea una segunda fuente de actividad.

## Actualización 2026-08-08 (Modo oficina)

- `App\Application\Service\ActivityObservatoryService` ofrece un read model readonly para una lectura visual retrasada de la oficina: presencia estimada desde `active_sessions`, contadores de `core_notes`/notas legacy y eventos de `core_audit_log` y `agent_activity_log`.
- `Configuración > Auditoría > Modo oficina` usa una escena 2.5D DOM/CSS con pan/zoom, feed funcional y directorio textual; cada personaje corresponde inequívocamente a `users.id` y abre su contexto con `CorePines.openSlideover()`.
- El perfil core de `users` admite `department` y `sex` opcionales mediante la migración `20260808_000140_add_user_profile_observatory_fields.sql`. El escenario crea una sala por departamento real, resuelve el estilo del avatar en servidor según `sex`, oculta el avatar de personas ausentes y mantiene visible su nombre y última conexión; las personas conectadas muestran desde cuándo están online.
- `POST /staff/auth/heartbeat` y `active_sessions.client_type` unifican la presencia de la app staff y la web: la app renueva una vez por minuto mientras está en primer plano, se pausa en segundo plano y el personaje muestra una insignia móvil; las sesiones simultáneas se etiquetan como `mixed`.
- Los perfiles IA activos enlazados a una API key mediante `agent_profile_api_keys` también son personajes estables: usan el nombre de `agent_profiles.name`, el departamento `Agentes de IA`, avatar robot determinista y detalle propio limitado a sus eventos de `agent_activity_log`.
- El botón del topbar queda junto a `Automatizar`. Reutiliza `configuracion_auditoria.ver`, visible por defecto para administradores y delegable a otros grupos sin crear un permiso paralelo.
- La actualización usa polling de 10 segundos, cursores independientes y `Cache-Control: private, no-store`. No ejecuta acciones, no copia logs y no muestra payloads técnicos por defecto.

## Actualizacion 2026-08-05 (Configuración SPA y permisos)
- `views/configuracion.php` conserva un shell persistente y concentra las subsecciones en `#config-seccion`; `assets/js/core-config-spa.js` es la primitive canónica para recargas programáticas de esa sección.
- Las vistas de Configuración y el montaje de `views/modulos.php` deben responder al target `#config-seccion` cuando están dentro del shell. Las acciones `toggle_access`, `toggle_permission` y `apply_permission_template` actualizan permisos sin hard refresh y conservan feedback y URL HTMX.
- `Configuración > Grupos` conserva la matriz universal comparativa y añade una vista contextual normal por grupo (`mode=permissions`) dentro del shell SPA. La vista muestra tarjetas de áreas por módulo; al pulsar una tarjeta abre directamente un único modal agrupado con todas sus capacidades para marcar Sí/No, aplicar o restablecer la instantánea inicial. Reutiliza `GestorModulos::obtenerMatrizPermisos()`, `obtenerMatrizAccesos()` y los endpoints existentes; no existe una segunda persistencia de permisos.
- La ficha contextual traduce las claves internas a capacidades funcionales (`Puede ver`, `Puede crear`, `Puede editar`, `Puede eliminar`) y muestra el dominio legible (`Calendario`, `Clientes`, `Tareas`); los códigos técnicos quedan reservados para el contrato interno y la matriz comparativa.
- Las acciones especiales de Configuración también se traducen a lenguaje de operador (`Puede ver las claves API`, `Puede ver los registros entrantes`, `Puede abrir el laboratorio`, `Puede publicar en el laboratorio`), sin alterar sus claves ni permisos backend.
- La ficha contextual no lista todas las acciones del `crm_core` al entrar: muestra primero un resumen progresivo por áreas con contadores y abre el detalle solo al seleccionar un área. El filtro `all` del núcleo significa resumen, no una tabla masiva.
- `admin.php` no dispara refrescos secundarios de `#main-content`/widgets para mutaciones de Configuración. Los redirects quedan limitados a expiración de sesión o salidas externas explícitas.
- `assets/js/core-scroll-preservation.js` conserva la posición del contenedor `#main-content` en toda petición HTMX, incluida Configuración; no se fuerza el top tras un swap salvo con una marca explícita de enfoque.
- El CRM usa navegación SPA también al cambiar de contexto interno: conversiones, salidas de Espacios, aplicación de temas y refrescos del sidebar retargetean fragmentos y actualizan la URL con `HX-Push-Url`; no deben emitir `HX-Redirect` como flujo normal.
- `crmOpenView` es la primitive para navegación programática del shell: por defecto crea historial con la URL equivalente de `admin.php`; `history: 'none'` refresca sin mutar historial y `replaceUrl` rehidrata sustituyendo la entrada actual. `pushUrl`, `replaceUrl` e `indicator` se expresan como atributos HTMX nativos de un origen, no como opciones de `htmx.ajax()`. Atrás/adelante restaura únicamente `#main-content` durante la vida del documento; una carga completa purga esos snapshots.
- Los toggles individuales de permisos usan una respuesta HTMX ligera y feedback optimista; no deben volver a renderizar toda la matriz ni bloquear el resto de la interfaz mientras persiste el cambio.
- El grupo stock \`Administrador\` es una plantilla protegida: el backend rechaza sus mutaciones, la sincronización fuerza todos sus accesos y permisos a permitido, y la interfaz solo lo ofrece como origen de copias.
- \`Usuarios\` y los grupos personalizados conservan edición granular. Cada grupo nuevo guarda una instantánea inmutable de su configuración inicial; \`Restablecer permisos iniciales\` recupera esa instantánea y nunca reinicia a cero ni vuelve a leer el origen actual.
- La tabla \`core_group_permission_baselines\` mantiene el origen, tipo y snapshot JSON de cada baseline. Los grupos legacy sin historial se inicializan de forma compatible desde su estado actual.
- Theme V2 usa coincidencia exacta para clases de botones y una superficie específica para las tarjetas de áreas de permisos; las clases \`hover:bg-tertiary/...\` no deben activar el estilo de botón primario.

## Actualizacion 2026-08-04 (Reparación de grupos Usuarios dañados)
- `GestorModulos::sincronizar()` repara de forma idempotente el grupo stock `Usuarios` si no tiene simultáneamente acceso a `crm_core` y `crm_core.dashboard.ver`.
- La detección no usa solamente el número de filas ni cualquier permiso concedido: `perfil.ver` puede haberse creado por defecto y no demuestra que el usuario pueda entrar al CRM.
- La reparación transaccional bloquea módulos ajenos al núcleo, habilita `crm_core`, deniega las capacidades existentes y vuelve a conceder la plantilla base operativa.
- Esta reparación solo afecta al grupo stock `Usuarios`; no sobreescribe grupos custom con configuración válida. Se ejecuta desde `bin/migrate_core_and_modules.php` y `bin/sync_module_registry.php` mediante la sincronización de `GestorModulos`.
- El orquestador `docker/ops.py` debe ejecutar ambos entrypoints como parte del update y comprobar el log `[GestorModulos] Grupo Usuarios stock reparado...`; no se debe pedir al operador una ejecución manual desde el CRM ni desde la aplicación.

## Actualizacion 2026-07-20 (Usuarios, grupos y navegación autorizada)
- `actions/usuarios/create.php` y `actions/usuarios/update.php` requieren siempre un `group_id` existente; la vista propone el grupo `Usuarios` como valor inicial.
- `GestorModulos` aplica una plantilla base operativa al grupo `Usuarios`: conserva CRM diario y perfil, pero excluye Configuración, permisos de módulos y aplicaciones.
- Las entradas de navegación modular se filtran por `<vista>.ver`; sidebar ClickUp, perfil legacy, búsqueda, launchpad, campañas y altas rápidas no muestran accesos no permitidos.
- Para grupos no administradores, la ausencia de una fila de permiso se interpreta como denegación. La matriz de grupos sigue siendo la fuente de ajuste explícito.

## Actualizacion 2026-07-19 (NEXGestion CRM / QR de tenant)
- `App\Mobile\TenantQrConfig` es el único emisor del payload de aprovisionamiento de tenant para app: valida URL HTTP(S), normaliza la barra final y serializa `type`, `version`, `tenant_url` y `tenant_name`.
- El QR es una ayuda de configuración, no una autenticación alternativa: no contiene ni crea credenciales, tokens, sesiones o permisos.
- El partial `views/partials/_tenant_qr.php` permite usar el mismo contrato en accesos staff, accesos de portal y la vista Apps; usa primero host, esquema y subruta de la petición actual para que el QR refleje el tenant realmente visitado, y deja `app_public_base_url($pdo)` solo como fallback.
- `views/apps.php` publica NEXGestion CRM para Windows y Android, enlazando respectivamente a `http://www.nexgestion.es/apps/nexgestion.zip` y a la ficha oficial de Google Play.
- La base Flutter consume ese mismo contrato mediante `TenantQrConfig` y `TenantQrScannerScreen`: persiste solo el tenant elegido y mantiene el login staff normal. El portal cliente requiere su propia API móvil antes de habilitar su sesión nativa.
- La API móvil de portal está separada en `PortalSession` / `PortalResource`: token y cache propios (`prt_` / `api_portal_session:*`), validación de cuenta habilitada, throttle y TOTP. Flutter persiste la audiencia en `CrmDestination` y nunca manda un destino portal hacia `/staff/*`.
- Su primer bloque funcional es soporte readonly: `summary`, listado de tickets y detalle con mensajes. Todas las consultas resuelven `client_id` desde el Bearer, jamás desde una entrada del móvil; reuniones y tickets no exponen información de otros clientes.
- Knowledge móvil reutiliza `knowledge_portal_access` y las comprobaciones del portal web. La API devuelve `content_text`, no HTML arbitrario, junto con la jerarquía y pasos activos para una lectura segura en Flutter.
- Chat móvil reutiliza `corechat_fetch_topics_for_client`, `corechat_fetch_client_topic_payload` y `corechat_post_client_message`. El cliente puede leer y responder solo en topics compartidos donde ya participa; las operaciones de administración permanecen exclusivamente en staff.
- Presupuestos móviles de portal se leen desde `core_budgets` y `core_budget_items` con ownership por `client_id`. La aceptación/rechazo y las facturas no se duplican todavía: las primeras generan notificaciones/email en el portal web, y las segundas usan una política de pertenencia fiscal que debe centralizarse antes.

## Actualizacion 2026-07-19 (Theme V2 / Nexo Foundation)
- `nexo-foundation` es el tema nativo predeterminado del CRM: establece una base clara, minimalista y empresarial con contraste AA, bordes sutiles y azul operativo único.
- El runtime V2 aplica sus tokens a staff, portal cliente y formulario público de Formularios; los portales no heredan navegación staff, solo foundations, componentes y recetas compatibles.
- CoreList expone ya superficies semánticas para la raíz y el panel de columnas. El runtime cubre además CoreSelect native/PineUI, Flatpickr/CoreDatepicker, slideover, menús, estado vacío y overlays.
- Las pruebas de contrato separan variables CSS locales de tokens obligatorios y el fixture de Theme Studio vuelve a probar la migración legacy de forma estable.
- El resolvedor Theme V2 corrige solo foregrounds contextuales que no alcancen WCAG AA: canvas, navegación, botones, cards, inputs, tablas, modales, dropdowns, toasts, tooltips y badges. La paleta de fondo de cada tema permanece intacta.
- El contrato comprueba esos pares para cada tema instalado y evita publicar una regresión blanco-sobre-blanco o negro-sobre-fondo oscuro.
- Nexo Foundation conserva superficies principales claras y un rail ClickUp azul marino `#172B4D`; el panel contextual es blanco para separar navegación de trabajo sin oscurecer la jornada. Sus flyouts se elevan sobre el workspace en ambos estados del rail y el activo mantiene fondo azul, icono blanco y borde azul.
- La receta clara de Nexo Foundation está orientada a uso operativo sostenido:
  lienzo `#F8FAFC`, contenido `#1E293B`, acento `#3568D4`, bordes de control
  `#6B7890` y Assistant como familia de interfaz. Estos valores se modifican
  sólo desde Theme V2; una vista no debe endurecerlos ni compensarlos con CSS
  local.
- `nexo-foundation-dark` es su pareja explícita para trabajo nocturno. La
  preferencia sigue siendo `user_settings.theme_slug`; el icono luna/sol de
  topbar sólo aparece cuando el tema declara una pareja válida en
  `meta.counterpart` y aplica el payload Theme V2 sin recarga completa.
- Ambas recetas Foundation optan por `layout.shell=framed-workspace`: la
  navegación azul oscura envuelve la topbar y el lienzo redondeado sólo en
  escritorio. La geometría y el colapso pertenecen a
  `arquitectura/CONTRATO_CORE_SHELL.md`; otros temas pueden elegir otra receta.
- Configuración > General guarda opcionalmente `business_postal_code` junto al
  país empresarial. El shell Foundation lo usa para el tiempo local de la
  cápsula superior; la integración y su fallback pertenecen a
  `arquitectura/CONTRATO_CORE_SHELL.md`.
- Los flyouts de ClickUp calculan el espacio disponible al abrirse: se anclan arriba cerca del borde inferior, abajo cuando hay espacio y reducen su altura con scroll interno si el viewport no permite mostrarlos completos.
- La receta `card=elevated` separa widgets por sombra corta y borde tenue; Nexo Foundation la usa en superficies claras para no trasladar el lenguaje de contorno de los temas cromáticos al entorno empresarial blanco.
- En esa receta, los `data-layout-item` que actúan solo como portadores de grid permanecen transparentes; la sombra se reserva para la tarjeta real interna y evita dobles fondos, picos y halos en dashboards compuestos.
- En escritorio, Nexo Foundation compacta sus canvases de dashboard a `8px` entre widgets y `10px` dentro de rejillas KPI; también neutraliza los márgenes `space-y-6` heredados. El ajuste es exclusivo del tema fundacional y no altera la densidad de temas cromáticos ni móvil.

## Actualizacion 2026-08-01 (Theme V2 / acentos semánticos)

- Theme V2 incorpora roles opt-in para texto, valor, badge, icon tile y progreso mediante `data-ds-accent`/`data-ds-accent-role`; los temas legacy reciben defaults compatibles desde `ThemeSchema`.
- CoreECharts resuelve `component.chart` y degrada a `semantic.data`, por lo que series, rejilla, ejes y tooltip se pueden editar sin cambiar configuraciones de dominio.
- El sidebar usa `component.sidebar.iconColorMode: monochrome` por defecto y toma el gris/blanco de `iconColor`; únicamente los temas que declaran `palette` consumen `iconPalette` por `view-id`. Nexo Foundation permanece monocromo.
- Theme Studio edita estados completos, series de datos y acentos del sidebar, conservando validación, borrador, publicación y rollback existentes.

## Actualizacion 2026-07-18 (`CoreList` piloto Tickets)
- `views/tickets.php?modo=lista` es el primer consumidor real de `CoreList`: declara paneles de filtros/columnas y las columnas visibles sin mover query, permisos ni acciones de Tickets al core.
- El guardado de columnas continua usando `tickets_grid_view_v1` en `user_settings`; el estado del panel de filtros conserva `tickets_filters_expanded_v1` en navegador.
- Los partials de filtros y columnas aceptan atributos declarativos como mapa escapado, nunca HTML crudo.

## Actualizacion 2026-07-18 (`CoreList` lote 1 Tareas)
- El modo lista de `Tareas` usa el mismo contrato declarativo para filtros y columnas sin alterar Kanban, Plan, edición inline ni operaciones HTMX.
- Sus preferencias de orden/columnas permanecen en `tasks_grid_view_v1`; el panel adopta `crm_tasks_filters_expanded_v1` para no invertir el significado de la clave histórica de colapsado.

## Actualizacion 2026-07-18 (`CoreList` lote 1 Prospectos)
- El listado de Prospectos declara sus paneles y columnas estructurales con CoreList, conservando acciones de dominio, filtros de completitud, etiquetas, selección masiva, seguimiento y detalle.
- `prospects_grid_view_v1` continúa siendo la fuente de preferencias por usuario en servidor.

## Actualizacion 2026-07-18 (`CoreList` lote 1 Propuestas y Presupuestos)
- El listado de presupuestos declara sus paneles y columnas con CoreList sin extraer el editor financiero ni las reglas de cálculo, PDF, envío, estado y paginación.

## Actualizacion 2026-07-18 (`CoreList` guardrails y módulos)
- `tools/refactor-audit/core-list-guard.php` valida que una vista CoreList declare raíz, paneles asociados y marcas suficientes de columnas.
- La guía de extensiones está en `.voktty/architecture/CONTRATO_CORE_LIST_MODULOS.md`; los módulos externos conservan SQL, permisos, endpoints y HTML complejo, y reutilizan exclusivamente el contrato de interfaz.
- `tests/core_list_view_contract_test.php` verifica estáticamente las cuatro superficies piloto y que el runtime conserve el montaje después de `htmx:afterSwap`.

## Actualizacion 2026-07-14 (`formularios` como capacidad core)
- `Formularios` deja de considerarse modulo externo y entra en el mapa del core como modulo nativo no desinstalable con slug `formularios`.
- Estado funcional actual:
  - vista staff principal `admin.php?view=formularios_submissions`
  - superficie de gestion `admin.php?view=formularios_manage`
  - builder `admin.php?view=formularios_builder&id={id}`
  - endpoint publico `router.php?public_alias=formularios/form&token={token}`
- Ownership tecnico actual:
  - dominio en `src/Forms/lib.php`
  - vistas en `views/formularios/`
  - acciones en `actions/formularios/`
  - mounts en `mounts/formularios_client_panel.php` y `mounts/formularios_prospect_panel.php`
  - formulario publico en `public/formularios_form.php`
- Reglas vigentes:
  - builder vertical por bloques, no page-builder libre,
  - paginacion asistida por pasos a partir de `4` preguntas reales por pagina,
  - cada envio persiste `schema_snapshot_json` y `answers_json`,
  - archivar/eliminar logicamente el formulario no rompe los envios historicos,
  - vinculacion automatica inicial por coincidencia de email contra `clients` y `prospects`.

## Actualizacion 2026-07-09 (arranque de Knowledge como capacidad core)
- Nace `Knowledge` como nueva superficie nativa del core para documentación operativa y empresarial.
- Contrato estructural inicial:
  - `biblioteca -> artículo -> página`
  - pasos estructurados por página
  - actividad/revisiones/adjuntos/tags previstos ya en schema
- Estado funcional actual:
  - vista staff `admin.php?view=knowledge`
  - tabs:
    - `Lista`
    - `Bibliotecas`
    - `Artículos`
    - `Páginas`
  - CRUD inicial de:
    - bibliotecas
    - artículos
    - páginas
  - bandeja `Lista` siguiendo ya el contrato visual de tablas del core:
    - toolbar con `Filtros`, `Orden`, `Columnas`, `Restablecer vista`
    - panel de filtros real
    - card blanca de datos
    - footer fuera de card
- Permisos granulares nuevos del core:
  - `knowledge.ver`
  - `knowledge.crear`
  - `knowledge.editar`
  - `knowledge.eliminar`
  - `knowledge.gestionar_estructura`
  - `knowledge.gestionar_miembros`
  - `knowledge.gestionar_tags`
  - `knowledge.ver_revisiones`
  - `knowledge.restaurar_revisiones`
  - `knowledge.publicar_portal`
  - `knowledge.api.read`
  - `knowledge.api.write`
  - `knowledge.api.publish`
- Límite deliberado de esta fase:
  - sin portal readonly todavía,
  - sin REST/agent layer todavía,
  - sin composer enriquecido real todavía.

## Actualizacion 2026-07-09 (Knowledge / fase operativa staff)
- `Knowledge` entra ya en modo útil para trabajo interno real, no solo scaffold.
- Superficies activadas:
  - `Páginas` usa `CoreRichEditor` para edición real del contenido,
  - `Pasos` se editan por bloque y se persisten en `knowledge_page_steps`,
  - `Tags` de página quedan operativos vía input enriquecido,
  - `Miembros` de biblioteca y artículo se gestionan desde la propia UI,
  - `Adjuntos` de página se suben con `CoreFilePond` y se descargan desde ruta interna segura.
- Estado funcional actual:
  - editar página genera ya snapshot previo en `knowledge_page_revisions`,
  - la página guarda:
    - `content_html`
    - `content_json`
    - `content_text`
  - los adjuntos viven en storage bajo `uploads/knowledge/...`,
  - cada bloque relevante deja rastro en `knowledge_activity`.
- Límite vigente:
  - todavía no hay UI de revisiones/restore,
  - todavía no hay members por `page`,
  - todavía no hay portal cliente ni API pública del dominio.

## Actualizacion 2026-07-09 (Knowledge / portal cliente readonly)
- `Knowledge` se publica ya hacia clientes autenticados del portal bajo `portal.php?view_section=knowledge`.
- Estado funcional actual:
  - la publicación se gobierna por grants explícitos en `knowledge_portal_access`,
  - staff puede asignar clientes concretos a nivel de biblioteca y de artículo desde la propia UI,
  - el portal renderiza solo contenido `published` y `portal_shared`,
  - clientes ven navegación por bibliotecas, artículos y páginas, además de pasos, tags y adjuntos descargables.
- Límite vigente:
  - no existe edición portal,
  - no existe feedback/comentario cliente sobre páginas,
  - la capa REST/IA del dominio sigue pendiente.

## Actualizacion 2026-07-09 (Knowledge / API y agentes)
- `Knowledge` expone ya una capa usable desde integraciones y agentes con scopes propios.
- Estado funcional actual:
  - API REST bajo `/api/v1/knowledge/*`,
  - superficie agentic descubierta en `Capabilities` y `AgentManifestRegistry`,
  - mismo servicio de dominio compartido entre staff, API y agentes,
  - publicación portal por cliente también operable desde API con `knowledge:publish`.
- Límite vigente:
  - no hay adjuntos write por API,
  - no hay borrado API de libros/artículos/páginas,
  - no hay restore de revisiones ni members API en esta pasada.

## Actualizacion 2026-07-07 (fase 1 de correo operativo core para IA agentica)
- El core añade una primera capa de correo operativo separada del flujo legado `IMAP -> tickets`.
- Piezas nuevas:
  - `MailboxSchema`
  - `MailboxConfigService`
  - `MailMonitoringService`
  - `EmailThreadService`
  - `EmailMessageService`
  - `EmailLinkingService`
  - `ImapMailboxSyncService`
  - `ImapMailboxSyncJob`
- Estado funcional actual:
  - el schema se crea bajo demanda sobre MySQL o SQLite,
  - la sync IMAP incremental puede leer el buzón legado configurado en `settings` sin exponer credenciales al plano agentic,
  - el correo saliente del CRM queda ya registrado tanto en `outbound_email_logs` como en `email_messages`/`email_threads`,
  - `smtp_mailer.php` soporta desde ahora `Message-ID`, `In-Reply-To` y `References`,
  - `views/configuracion_general.php` expone ya una consola operativa mínima en `Configuración > Correo` con:
    - estado del buzón proyectado,
    - último UID,
    - última sync,
    - último error,
    - sync manual,
    - ejecuciones recientes,
    - hilos recientes del nuevo dominio de correo,
    - apertura de detalle completo del hilo en slideover usando `email_messages`,
    - respuesta manual sobre el hilo reutilizando `OutboundEmailService` y las cabeceras de threading del dominio nuevo.
  - la propia sección `Correo` queda ahora dividida en dos sub-vistas:
    - `Dashboard` para observabilidad y operación,
    - `Configuración` para SMTP/IMAP y reglas técnicas.
  - `Reglas de responsable IMAP` deja de mostrarse como textarea sin contexto y gana guía visual con ejemplo JSON cargable desde la UI.
- Límite deliberado de esta fase:
  - no hay todavía bandeja UI,
  - no se sustituye `imap_ticket_ingest.php`,
  - no se habilita aún reply agentico ni autoenvío externo.

## Objetivo
Documentar arquitectura y flujos del nucleo (`crm_core`) sin detalle de micro-fixes.

## Permisos por grupos: aplicación masiva

- `GestorModulos` mantiene la capacidad core de previsualizar y aplicar una plantilla a varios grupos: Administrador, Operación CRM, Solo consulta, Sin acceso o copia de un grupo existente.
- Los grupos administrativos no admiten una plantilla masiva; las escrituras se aplican en transacción a accesos de módulos y acciones, y la mutación se audita desde el router.

## Actualizacion 2026-07-07 (homogeneizacion de listas core: whiteboards, presupuestos y facturacion)
- Tres superficies core de listado que estaban a medio camino del contrato comun quedan alineadas ya con la politica de tablas del CRM:
  - `whiteboards`
  - `propuestas_presupuestos`
  - `gestion > facturacion > mode=list`
- Contrato activo tras esta pasada:
  - toolbar en orden `Filtros -> Orden -> Columnas -> Restablecer vista`,
  - paneles de filtros/columnas renderizados mediante partials oficiales del core,
  - footer fuera de la card blanca con resumen vivo, selector `Por pagina` y navegación `Anterior/Siguiente`,
  - paginación cliente coherente con filtros y orden, sin footers vacíos ni contadores estáticos.
- Decisiones técnicas aplicadas:
  - `propuestas_presupuestos` deja de depender de `Tabulator` para paginar el HTML ya renderizado y pasa a un flujo único controlado por su propio footer/lista,
  - `propuestas_presupuestos` separa además `Columnas` de la tabla y `Editor lineas` para no mezclar el contrato de listado con la configuración del editor interno,
  - `whiteboards` y `facturacion` mantienen su filtrado/orden local pero ahora con resumen y navegación reales bajo el footer común.

## Actualizacion 2026-07-07 (perfiles CRM muestran documentos comerciales + facturacion)
- La ficha directa de cliente y prospecto deja de enseñar solo propuestas/presupuestos y pasa a consolidar tambien facturas asociadas cuando existen.
- Contrato operativo actual:
  - el panel reutilizable de entidad muestra documentos comerciales y facturacion en una misma superficie,
  - cliente y prospecto activan ya esa pestaña/bloque tambien si no hay propuestas/presupuestos pero si hay facturas relacionadas,
  - la asociacion de facturas se resuelve hoy por coincidencia determinista de NIF/DNI normalizado contra `billing_invoices.customer_tax_id`.
- Decision tecnica vigente:
  - no se usa nombre comercial ni heuristicas difusas para evitar falsos positivos,
  - el motor de facturacion actual no persiste todavia `client_id` ni `prospect_id` en `billing_invoices`,
  - por eso el perfil CRM consume facturacion por identificador fiscal normalizado y no por FK directa.
- Comportamiento visible:
  - el tab/bloque pasa a leerse como `Presupuestos / Facturas`,
  - cada factura muestra estado operativo/fiscal, referencia, importe y acceso al flujo de facturacion correspondiente.

## Actualizacion 2026-07-06 (guards modulares alineados con el core real)
- El barrido de seguridad sobre `modules/*/actions/*` deja de depender de scripts auxiliares o includes inventados.
- Contrato activo para `modules/<slug>/actions/_guard.php`:
  - carga `db.php`, `helpers.php`, `auth.php` y `src/Modulos/GestorModulos.php`,
  - valida método HTTP permitido,
  - aplica `Same-Origin` en mutaciones,
  - resuelve usuario autenticado real,
  - exige módulo instalado/habilitado,
  - exige acceso del grupo al módulo,
  - y valida permiso granular declarado por cada action.
- Regla importante:
  - el slug del módulo debe salir del `manifest.json`, no del nombre físico de carpeta cuando hay guiones o casing legacy.
- Soporte core añadido:
  - `GestorModulos` expone ya `isModuleEnabled(string $slug): bool` como helper estable para guards y runtime modular fuera del router.
- Higiene de proyecto:
  - los scripts temporales usados para parchear o verificar guards no forman parte del runtime y deben eliminarse tras su uso; no se consideran superficie estable del core.

## Actualizacion 2026-07-05 (CoreChat carga mensajes antiguos bajo demanda)
- `CoreChat` ya no necesita traer cientos de mensajes en la primera hidratación del topic.
- Contrato activo:
  - carga inicial reciente,
  - si hay más histórico, el payload expone `paging.has_older` y `paging.before_message_id`,
  - el shell muestra `Cargar más mensajes` y pide el siguiente tramo por cursor.

## Actualizacion 2026-07-05 (hardening de entrypoints laterales)
- El core refuerza ya varios entrypoints que quedaban fuera del flujo normal protegido por `router.php`.
- Reglas activas:
  - `actions/notifications/mark_read.php` y `mark_all_read.php` exigen ya la misma política `CSRF/origen` que el router para cualquier mutación staff.
  - `portal_impersonate.php` deja de ejecutar la impersonación por `GET`; ahora:
    - `GET` solo muestra una confirmación intermedia,
    - `POST` ejecuta el cambio de sesión,
    - el `POST` exige `_csrf` válido y mismo origen.
  - `router.php?view=channels&action=inbound` requiere ya firma HMAC SHA-256 en cabecera sobre el cuerpo bruto del request.
- Configuración de inbound de canales:
  - secreto global: `CHANNELS_INBOUND_SECRET`
  - secreto por proveedor: `CHANNELS_INBOUND_SECRET_{PROVIDER}`
  - cabeceras aceptadas:
    - `X-Channel-Signature`
    - `X-CRM-Signature`
    - `X-Hub-Signature-256`
  - se acepta formato plano hexadecimal o prefijo `sha256=...`

## Actualizacion 2026-07-05 (CoreChat añade busqueda superior)
- `CoreChat` dispone ya de una búsqueda superior mínima dentro de la conversación.
- Reglas activas:
  - texto libre => búsqueda por contenido persistido del mensaje,
  - `#algo` => reutiliza el filtro de hashtag,
  - ambos modos comparten alcance `topic`, `canal` y `CoreChat`,
  - en scope no local se muestra también el origen `canal/topic` de cada resultado y topics relacionados.

## Actualizacion 2026-07-05 (CoreChat endurece lectura y acceso real)
- Abrir un topic ya no marca la conversación como leída por defecto.
- El shell mueve el punto de lectura según visibilidad real del mensaje dentro del viewport y persiste el avance en bloques.
- `actions/corechat/message_read.php` valida ahora acceso efectivo al topic antes de actualizar `chat_topic_followers` o `chat_channel_members`, evitando membresías implícitas por `message_id`.
- `corechat_fetch_unread_counters(...)` calcula los badges globales solo sobre topics accesibles al usuario actual.

## Actualizacion 2026-07-05 (CoreChat incorpora hashtags conversacionales)
- `CoreChat` soporta ya hashtags persistidos como capa transversal de clasificación encima de `canal -> topic`.
- Flujo funcional activo:
  - el editor reacciona a `#` con sugerencias de hashtags existentes,
  - si el usuario escribe un hashtag nuevo en texto libre, el backend lo normaliza y lo persiste igualmente al publicar,
  - cada topic enseña nube de hashtags frecuentes en cabecera,
  - pulsar un hashtag filtra el topic actual y permite ampliar el alcance a `canal` o `CoreChat`.
- Reglas técnicas activas:
  - el identificador real es `slug` normalizado; la etiqueta visible deriva de ese slug,
  - el renderer enlaza hashtags tanto desde nodos Tiptap `hashtagEntity` como desde texto plano persistido,
  - el detalle filtrado puede devolver también `related_topics` y metadatos de origen del mensaje cuando el scope supera el topic actual.
- Persistencia asociada:
  - `chat_hashtags`
  - `chat_message_hashtags`

## Actualizacion 2026-07-04 (CoreChat inserta imagen remota y YouTube)
- `CoreChat` soporta ya media remota embebida dentro del flujo normal de respuesta del topic.
- El composer añade dos acciones nuevas:
  - imagen remota por URL directa
  - vídeo de YouTube por enlace
- Restricciones activas:
  - imágenes limitadas a `http/https` y extensiones `png`, `jpg`, `jpeg`, `gif`, `webp`, `avif`
  - vídeos limitados a URLs válidas de YouTube
  - no se acepta HTML embebido arbitrario ni subida de fichero en este flujo
- El documento Tiptap persiste nodos estructurados `remoteImage` y `youtubeEmbed`, y el renderer server-side vuelve a validar la URL antes de emitir el HTML final.
- La conversación usa un marco visual estándar para ambos casos:
  - la imagen se muestra contenida y enlaza a tamaño completo
  - el vídeo se incrusta con `youtube-nocookie` y mantiene enlace de salida a YouTube

## Actualizacion 2026-07-04 (CoreChat activa favoritos privados y apoyo publico)
- `CoreChat` diferencia ya dos gestos sobre mensaje:
  - `corazón`: apoyo público agregado visible para todos los miembros del topic
  - `estrella`: marca privada por usuario, sin contador global
- La hidratación del topic expone ahora en cada mensaje:
  - `support_count`
  - `has_supported`
  - `is_favorite`
- Los stores auxiliares quedan modelados en runtime con tablas:
  - `chat_message_supports`
  - `chat_message_favorites`
- Ambas se crean bajo demanda si la instalación venía de una pasada intermedia donde el dominio chat aún no las tenía materializadas.

## Actualizacion 2026-07-04 (CoreChat activa mentions core y notificacion de usuario)
- `CoreChat` soporta ya mentions `@` sobre entidades core reutilizando `App\Search\SearchService` como backend de búsqueda, pero manteniendo un contrato propio para chat.
- El lookup de menciones queda ampliado a:
  - `usuarios`
  - `clientes`
  - `prospectos`
  - `tareas`
  - `notas`
  - `tickets`
  - `eventos de calendario`
  - `pizarras`
  - `documentos comerciales`
- Las menciones se renderizan ahora como enlaces visibles con tooltip PineUI y tipo contextual, tanto en el editor como en la conversación ya persistida.
- Mencionar a un usuario genera:
  - fila en `chat_notifications` con `notification_type = mention`
  - intento de correo SMTP tras publicar el mensaje
- La campana global del shell staff consume ya también `chat_notifications`, permitiendo abrir y marcar como leídas las menciones de `CoreChat` desde el topbar.
- `admin.php?view=corechat` acepta ya `channel_id` y `topic_id` para abrir directamente el topic enlazado por una mención o permalink.

## Actualizacion 2026-07-04 (CoreChat fundacional)
- `CoreChat` nace como capacidad interna del core y no como módulo externo ni como modal flotante.
- `admin.php` monta ya un launcher flotante persistente que navega a `admin.php?view=corechat`, hereda tema/tokens del core y refresca badges por runtime JS propio.
- `router.php` expone ya los primeros contratos internos:
  - `router.php?view=corechat`
  - `router.php?view=corechat&action=bootstrap_state`
  - `router.php?view=corechat&action=unread_counters`
- La primera pasada funcional deja:
  - shell visual base con columnas `canales -> topics -> conversación`,
  - runtime Alpine para bootstrap de estado,
  - CSS específico del dominio sobre tokens del tema actual,
  - payload inicial desde DB con fallback seguro si tablas aún no existen o están vacías.
- El modelo de datos base queda ya reservado para no rehacer arquitectura cuando entren Tiptap, menciones vivas, realtime y agentes IA:
  - `chat_channels`
  - `chat_channel_members`
  - `chat_topics`
  - `chat_topic_followers`
  - `chat_messages`
  - `chat_message_edits`
  - `chat_mentions`
  - `chat_entity_links`
  - `chat_notifications`
  - `chat_events`
  - `chat_agents`
  - `chat_agent_runs`
  - `chat_agent_tool_events`

## Arquitectura vigente
- Shell staff server-driven: `index.php` + `admin.php` + `router.php`.
- Portal cliente separado: `portal.php` + `portal_auth.php`.
- Acceso web staff con ForgeNEX: `forgenex_auth.php` usa OIDC del panel para
  dueños, partners y soporte; el vínculo por `sub` vive en
  `auth_external_identities` y la sesión resultante es la sesión local CRM.
  El contrato de rutas y roles se detalla en `RUTAS_CONTRATOS.md`.
- Modulo core centralizado por `src/Modulos/GestorModulos.php` con permisos por grupo.
- Configuracion central desde `views/configuracion.php` con subsecciones embebidas.

## Flujos core activos
- Clientes: panel/lista, CRUD, importacion y vista 360.
- Prospectos: panel/lista, CRUD, conversion a cliente y etiquetas.
- Formularios CRM ordenados y tematicos: cliente usa correo como login portal, exige clave en alta de persona/autonomo y permite alta silenciosa al final; cliente y prospecto mantienen todos sus datos relevantes visibles, sin widgets destacados ni colapsadores.
- Tareas/calendario: lista, kanban, plan temporal, asignaciones y estado.
- Notas 360: feed unificado (core notes, task notes, client notes, externas).
- Campanas email: composicion, SMTP, adjuntos y despacho asíncrono.
- Portal clientes: acceso segregado, visibilidad configurable, recuperacion de password.
- Portal clientes: acceso segregado, visibilidad configurable, recuperacion de password e impersonacion controlada desde staff para validacion UX del cliente.
- Las cuentas portal de clientes no se desactivan desde UI/router. El listado ofrece impersonación de soporte y la ruta oficial prepara/reactiva únicamente la cuenta objetivo, evitando sincronizaciones masivas durante el render.
- Compatibilidad de esquema: si una instalación heredada conserva `client_portal_accounts.login_username` como columna obligatoria, el runtime la rellena con el mismo correo de `login_email`; sigue siendo un detalle interno y no un campo de formulario.
- Tickets: ya es core (listado, detalle, reply y cierre), fuera de `modules/`.

## Seguridad y sesion
- Auth staff y cliente con sesiones separadas.
- Recuperacion de password para staff/cliente con tokens.
- Auditoria core (`core_audit_log`) en login/logout y en todas las mutaciones staff (`POST|PUT|PATCH|DELETE`) desde `router.php`, incluyendo vistas/acciones de modulos externos aunque no declaren auditoria propia.
- Centro de seguridad con sesiones activas y cierre remoto por admin.

## Integraciones internas relevantes
- HTMX: carga de `#main-content` y refresco de `topbar_icons`.
- Spotlight global (`router.php?view=spotlight`) con navegacion de teclado en modal (flechas + enter).
- Spotlight cubre entidades de Usuarios, Clientes, Prospectos, Tareas, Notas, Calendario, Tickets, Medios, Intranet, Pizarras, Propuestas/Presupuestos, Campañas Email y Reservas/Citas, siempre condicionado por permisos.
- Los resultados con ruta de detalle disponible navegan por ID; las notas usan `focus_note` y abren su vista previa exacta.
- Hooks del core (NEXHooks) activos para extensibilidad.
- Triggers core para automatizaciones configurables.
- Automatizacion modular estandarizada:
  - `app_module_automation()` (acciones canonicas para modulos: campana/tarea/nota/calendario/webhook),
  - `ModuleLifecycleCron` + `ModuleLifecycleCollector` para vencimientos/recordatorios de modulos via hook `module.lifecycle.collect`.
- Medios (elFinder) como biblioteca central en sidebar y selector contextual flotante por entidad (cliente/prospecto/tarea/nota).
- Capa core de integraciones salientes (`src/Integration/*`) con:
  - cliente HTTP unificado,
  - vault cifrado de secretos,
  - jobs asincronos individuales y batch concurrente,
  - cuotas por proveedor y logging tecnico.
- Runtime de migraciones modulares:
  - soporte de actualizacion de modulos ya instalados desde admin (aplica migraciones locales pendientes por modulo).
- Motor de pagos core (`src/Payments/*`) unificado para:
  - crear ordenes de cobro desde core/modulos,
  - generar checkout por proveedor,
  - procesar webhooks de confirmacion de pago.
  - Desde 2026-06-28 el engine empieza a modelar también `payment_method` por orden/intento, preparando `Redsys` con `card|bizum` sin convertir Bizum en proveedor separado.
- Primitives UI oficiales offline en shell staff:
  - `CoreRichEditor` (`EditorJS`)
  - `CoreTagify` (`Tagify`)
  - `CoreSelect` native/PineUI sobre `<select>` nativo
  - `CoreGeoMap` (`Leaflet`)
  - `CoreFilePond` (`FilePond`)
  - `ai-util-btn` como micro-CTA IA unificado para acciones contextuales de redacción/resumen/mejora en formularios del core
  - `CorePines` como fachada documentada del catálogo PineUI; el inventario completo, las equivalencias y los gaps viven en `.voktty/architecture/CONTRATO_CORE_PINES.md`.
  - `CorePines.openContextMenu` y `CorePines.openSlideover` como contrato oficial para menus contextuales y paneles laterales reutilizables.
  - `CorePines.openModal` / `data-core-pines-modal-root="1"` como contrato oficial para diálogos accesibles reutilizables.
  - `CorePines.openTooltip` / `data-core-pines-tooltip="1"` con `data-tooltip-content` para ayudas breves inline reutilizables sin depender solo de `title`.

## Estandar obligatorio de vistas tipo tabla
- Toda nueva vista core o de modulo integrado que represente un listado/tablero tipo tabla debe adoptar por defecto el patron visual/funcional unificado del core.
- Contrato visual minimo:
  - toolbar de tabla alineada a la derecha;
  - orden de controles: `Filtros`, `Orden`, `Columnas`, `Restablecer vista` cuando aplique;
  - panel `Filtros` real gobernado por el boton `Filtros`;
  - `Columnas` gobernado por panel reutilizable;
  - card blanca conteniendo solo datos;
  - resumen, paginacion y `Por pagina` siempre fuera de la card blanca.
- Contrato de implementacion recomendado:
  - `views/partials/core_table_toolbar.php`
  - `views/partials/core_table_filters_panel.php`
  - `views/partials/core_table_filters_popover.php`
  - `views/partials/core_table_columns_panel.php`
  - `views/partials/core_table_footer.php`
- Contrato de primitives UI para nuevas vistas y refactors:
  - `select` funcional relevante -> `data-core-select` (`CoreSelect`) salvo que exista una UX especializada mejor.
  - `input[type=file]` operativo -> `data-core-filepond` (`CoreFilePond`) salvo cargas minimas sin valor UX.
  - menu contextual -> `window.CorePines.openContextMenu(...)`; no crear bloques `#*-context-menu` custom si no es imprescindible.
  - panel lateral / detalle rapido -> `window.CorePines.openSlideover(...)`.
  - diálogo centrado -> `window.CorePines.openModal(...)`; la vista conserva formulario, permisos, endpoint y feedback HTMX.
- Naturaleza del contrato:
  - estas primitives oficiales del core son contractuales, no opcionales, en vistas nuevas y en refactors visibles;
  - si ya existe primitive oficial para un patron UI, debe usarse por defecto;
  - no se permite reimplementar en vanilla un patron ya resuelto por el core salvo excepcion justificada.
- Checklist de aceptacion obligatorio para nuevas vistas/refactors visibles:
  - no dejar `select` visibles sin `data-core-select` cuando el caso encaje en `CoreSelect`;
  - no dejar `input[type=file]` visibles sin `data-core-filepond` cuando el caso encaje en `CoreFilePond`;
  - no introducir menus contextuales custom si el caso cabe en `CorePines.openContextMenu(...)`;
  - no introducir paneles laterales/detail drawers ad-hoc si el caso cabe en `CorePines.openSlideover(...)`.
  - no introducir modales ad-hoc si el caso cabe en `CorePines.openModal(...)`.
- Regla de cierre:
  - una vista nueva no se considera terminada si introduce controles vanilla en un caso ya cubierto por primitives oficiales del core.
- Politica de excepciones:
  - toda excepcion debe ser consciente, limitada y justificable por UX especializada, compatibilidad o restriccion tecnica real;
  - si se deja una excepcion, debe explicarse brevemente en el cierre tecnico o en la documentacion de impacto.
- Referencias canonicas actuales del patron:
  - `clientes`
  - `prospectos`
  - `tickets`
  - `whiteboards`
  - `propuestas_presupuestos`
- Superficies ya convergidas con este contrato de primitives:
  - `tareas`
  - `notas`
  - `tickets`
  - `extracciones`
  - `prospectos`
  - `clientes`
  - `whiteboards`
  - `modulos`
  - `configuracion_api`
  - `configuracion_triggers`
- Referencias canonicas de primitives UI ya convergidas:
  - `views/tareas.php`
  - `views/notas.php`
  - `views/extracciones.php`
  - `views/prospectos.php`
  - `views/partials/clientes/lista.php`
  - `views/modulos.php`
  - `views/mensajes.php`
  - `views/configuracion_general.php`
- Regla de gobierno:
  - no se permiten botones decorativos sin funcionalidad real;
  - no se permiten footers/paginadores dentro de la card blanca de datos;
  - no se deben introducir forks visuales en nuevos modulos salvo peticion explicita del usuario.
  - no usar librerias del stack "porque existen"; solo cuando sustituyen deuda real o mejoran claramente UX/mantenibilidad.

## Estandar obligatorio de feedback HTMX
- Toda vista core o de modulo integrado que renderice resultado de accion HTMX debe seguir el contrato unificado de feedback del core.
- Regla funcional:
  - si la accion devuelve mensaje especifico, ese mensaje debe ser el toast visible;
  - el fallback generico solo se usa cuando no existe mensaje especifico;
  - no se permite disparar un segundo toast inline si el runtime global HTMX ya va a notificar la respuesta.
- Contrato de implementacion:
  - los bloques renderizados por servidor deben marcarse con:
    - `data-action-feedback="1"`
    - `data-feedback-type="success|error"`
    - `data-feedback-message="..."`
  - el texto visible puede duplicar ese contenido en un nodo con `data-feedback-text="1"`.
- Regla de integracion:
  - el parser global de `admin.php` es la fuente de verdad para toasts HTMX;
  - las vistas solo deben inyectar `window.CorePines.toast(...)` fuera de HTMX o en flujos locales que no pasen por ese runtime.

## Ajustes admin relacionados
- `Ajustes -> API & Webhooks` incorpora gestion de cuotas de integraciones externas por proveedor.
- En el mismo panel se muestra salud de integraciones (24h): volumen, exito/fallo, latencia media y ultimos errores.
- `Ajustes -> Pagos` centraliza activacion de motor, proveedor por defecto y credenciales Stripe.
- Roadmap vigente de evolucion del motor de pagos:
  - `.voktty/plans/revision/PAYMENTS_REDSYS_PLAN.md`
  - objetivo: endurecer `Payments Core` como capa universal multi-módulo y ampliar `Redsys` con `tarjeta|Bizum` sin acoplar el negocio a Stripe.

## Limites de este documento
- API REST detallada en `.voktty/domains/API.md`.
- Booking engine y perfiles avanzados en `.voktty/domains/BOOKING.md`.
- Contratos de rutas en `.voktty/domains/RUTAS_CONTRATOS.md`.
- Datos y migraciones en `.voktty/domains/DATOS_MIGRACIONES.md`.
- Módulos opcionales en `.voktty/domains/MODULOS.md`.

## Actualizacion 2026-06-24 (Booking Engine core)
- `booking` se consolida como motor core de reservas, no solo como agenda de citas.
- Decision de producto/arquitectura:
  - el calendario general del CRM sigue siendo la agenda comun y canonica;
  - los verticales avanzados se activan como perfil unico (`generic`, `restaurant`, `vehicle_workshop`, etc.);
  - sin perfil activo adicional, el sistema opera como citas genericas.
- El detalle técnico, roadmap y contratos objetivo quedan en `.voktty/domains/BOOKING.md`.

## Actualizacion 2026-06-24 (calendario: invitados externos, preview y dispatch SMTP)
- El calendario core amplía el contrato de `core_calendar_events` para soportar invitados externos y dispatch de invitaciones sin depender de módulos.
- Capacidades nuevas del servicio:
  - persistir `invitees` externos por evento,
  - enviar invitaciones manuales o automáticas al crear/editar,
  - enviar recordatorios posteriores,
  - adjuntar `.ics` y enlace de acceso al evento.
- Integracion operativa:
  - `CalendarService` pasa a ser la capa compartida para UI, router interno y API pública;
  - la preview de evento core puede mostrar `invitees`;
  - el formulario FullCalendar expone `guest_emails` y CTA de `Enviar invitación` para `meeting|event`.
- Regla de extensibilidad:
  - los módulos que escriban en el calendario deben respetar el patrón de preview limpia como primera vista;
  - cuando necesiten invitados/recordatorios deben integrarse con la capa core de calendario en vez de emitir correos paralelos ad-hoc.

## Decisiones vigentes
- Mantener contratos de vistas/acciones core estables salvo migracion coordinada.
- Evitar lógica de módulos externos dentro del core, salvo runtime genérico.
- Registrar en changelog solo cambios de impacto.
- Para formularios staff con subida masiva de imagenes, la primitive preferente es `CoreFilePond` en vez de uploaders ad-hoc.

## Actualizacion 2026-04-29
- Prospectos incorpora modo operativo `seguimiento` (kanban) dentro de `views/prospectos.php`.
- El seguimiento de prospectos incluye:
  - drag and drop entre columnas con previsualizacion de caida,
  - ajuste visual de rutas (orden + etiqueta),
  - prioridad por estrellas por usuario,
  - alta rapida de actividad (reusa `add_interaction`).
- Tareas moderniza `Configurar flujo` en `views/tareas.php` con edicion visual de pasos y guardado masivo.
- Regla core reforzada para ambos flujos:
  - no se permite eliminar estado/paso si existen elementos asignados; hay que moverlos antes.
- Se incorpora `Payments Core` (fase inicial Stripe):
  - nueva seccion de configuracion `configuracion_pagos`,
  - endpoints internos para crear orden/checkout (`view=payments`),
  - webhook publico de pagos (`payments_webhook.php`).

## 2026-04-29 - 2FA core + PWA base
- 2FA TOTP habilitado para staff y portal cliente (con recovery codes de un solo uso).
- Perfil staff: flujo activar/confirmar/desactivar 2FA.
- Portal: flujo activar/confirmar/desactivar 2FA para la cuenta de acceso.
- PWA base: instalable desde navegador con manifest + service worker + offline fallback.

## 2026-04-30 - Centro de ayuda y novedades
- Se incorpora vista core `ayuda` consumida desde `router.php?view=ayuda`.
- Se agrega boton de ayuda en topbar (`admin.php`) para abrir Manual + Novedades sin salir del flujo de trabajo.
- El core carga ayuda desde `help/help.json` y changelog funcional desde `help/changelog.json`.
- Se habilita contrato para modulos externos:
  - `modules/<slug>/help/help.json`
  - `modules/<slug>/help/changelog.json`
- Se publica sistema documental tecnico para IA/equipo en `docs/DOCUMENTATION_SYSTEM.md` con validacion JSON por `bin/validate_help_docs.php`.

## 2026-04-30 - Calendario core canonico (fase 1)
- `src/Calendar/calendar_events.php` incorpora contrato canonico de evento para unificar fuentes core/modulares.
- Se anade agregador reusable `calendar_fetch_events_canonical(...)` por rango y contexto (`scope`, `scope_id`, `sources`).
- `views/calendario.php (legacy, fuera de ruta activa)` consume ya el agregador canonico para mantener una sola logica de ensamblado.
- Se habilita endpoint interno JSON `router.php?view=calendario&action=events` como base para vistas semana/dia/agenda y embebido en perfiles.

## 2026-04-30 - Calendario reusable en perfiles
- `views/clientes.php` (detalle) consume `calendar_widget` con `scope=client` para evitar duplicacion de implementacion local.
- `views/prospectos.php` (detalle) incorpora `calendar_widget` con `scope=prospect`.
- `views/calendario.php (legacy, fuera de ruta activa)` cambia feedback de drag/drop semanal a inline no bloqueante (sin `alert()`).

## Dashboards editables — contrato vigente

- La única implementación válida es `CoreDashboardGrid`: `mount()` sobre
  GridStack para geometría libre o `mountSelection()` para un grid estándar que
  sólo personaliza visibilidad.
- Contrato completo: `docs/DASHBOARD_GRIDSTACK_CONTRACT.md`.
- Editor visible único: `views/partials/core_dashboard_grid_editor.php`.
- Persistencia: `core_layouts`, por usuario, scope, entidad opcional y breakpoint.
- Cada widget declara un `data-layout-item` estable; las vistas declaran su catálogo `labels` y restricciones `widgets` antes de montar el runtime.
- No crear editores paralelos ni persistencia de dashboard en `user_settings`.
  El modo selección conserva orden y tamaños contractuales, sin drag ni resize.
- Las composiciones de versiones anteriores se normalizan automáticamente al abrirse; esa compatibilidad no es un contrato para código nuevo.

## 2026-04-30 - Grillas operativas unificadas (tabla CRM)
- Se estandariza patron de listado tipo CRM con filas interactivas y controles unificados:
  - selector de columnas visibles,
  - orden por columna,
  - persistencia por usuario.
- La persistencia se guarda en `user_settings` via `actions/usuarios/save_setting.php` con claves versionadas por vista.
- Vistas core alineadas al mismo contrato visual/funcional:
  - clientes,
  - tickets,
  - tareas (lista),
  - notas (lista),
  - usuarios,
  - auditoria de configuracion,
  - catalogo de modulos.
- Objetivo core: evitar forks de UX entre listados y permitir evolucion global de tabla sin duplicar logica por modulo.

## 2026-05-01 - Insights operativos + Inbound Engine
- Se incorpora capa core de `insights` operativos:
  - `HealthService` calcula score de salud por cliente y lo persiste en snapshots.
  - `JobMonitor` captura salud de cola worker (pending/failed/oldest/processed por ciclo).
- `bin/cron_entry.php` amplía ciclo unificado:
  - automatizaciones,
  - refresh incremental de health score,
  - procesamiento de cola,
  - snapshot de monitor de jobs.
- `Ajustes -> API & Webhooks` evoluciona a consola operativa agrupada por secciones:
  - general API,
  - keys,
  - webhooks salientes,
  - inbound,
  - salud sistema,
  - referencia.
- Se incorpora `Inbound Engine` configurable:
  - mappings por `event_name`,
  - mapeo de campos + reglas de transformacion,
  - destino `prospect|client|task`,
  - firma HMAC opcional por mapping,
  - idempotencia por `X-Idempotency-Key`.

## 2026-05-01 - Dashboard salud operativa + gobierno de roadmap
- Dashboard (`views/dashboard.php`) incorpora widget `health_ops`:
  - estado worker (`job_monitor_snapshots`),
  - backlog, errores y procesados por ciclo,
  - resumen de salud de clientes (`client_health_snapshots`).
- `actions/dashboard/stats.php` extiende agregado de datos con `health_ops`.
- Se define roadmap unificado de ejecucion en:
  - `PROMPTS/roadmap_unificado_core.txt`
- Objetivo de gobierno: operar roadmap unico con evidencia tecnica por hito.

## 2026-05-01 - Calendario reuniones + portal cliente
- Calendario core consolida comportamiento de clic/edicion:
  - vista semana evita doble apertura (preview + editor),
  - normalizacion de tipo `reunion` a `meeting` en lectura/escritura.
- Reuniones en modal operativo:
  - canal, enlace, duracion sugerida y recordatorio,
  - resumen en vivo antes de guardar.
- Politica de notificacion por tipo:
  - `task` y `note` tienden a `staff_only`,
  - `meeting` y `event` tienden a `staff_and_clients`.
- Portal cliente incorpora bloque visible de `Proximas reuniones` para el cliente activo:
  - fecha/hora, canal, duracion, recordatorio, ubicacion y enlace.
- Se incorpora preview dedicada para eventos core (incluye reuniones con metadatos parseados).

## 2026-05-01 - UX dinamica sin flash (layout widgets)
- Se cierra optimizacion anti-flash/FOUT en vistas con widgets dinamicos:
  - hidratacion temprana del layout,
  - ocultacion inicial del canvas hasta primer render estable.
- Cobertura aplicada en:
  - dashboard,
  - cliente 360,
  - prospecto 360.

## 2026-05-01 - Staff App API en core
- Se incorpora capacidad core de sesion staff para clientes moviles:
  - login por usuario/password y desafío explícito `two_factor_required` antes de pedir OTP si 2FA está habilitado,
  - token staff persistente por dispositivo en cache (`stf_*`, renovación por
    uso y caducidad tras 365 días inactivo),
  - validacion de sesion ligada a la API key que emitio el token.
- Se publica recurso API core `staff` para productividad movil:
  - `auth/me`, tareas, completar tarea, notas y agenda 7 dias.
- Decision de arquitectura:
  - contrato oficial en API v1 (no workaround de modulo),
  - app movil consume endpoints core versionados con scope dedicado (`staff:mobile`).

## 2026-05-01 - Cierre de bloque roadmap (datos/operacion)
- Se activa `InactivityRiskService` en ciclo de cron unificado para deteccion preventiva de inactividad en clientes/prospectos con emision de eventos:
  - `on_client_inactivity_risk`
  - `on_prospect_inactivity_risk`
- Se incorpora versionado por entidad en cliente/prospecto con captura `before_update` y accion de `revert_snapshot` desde UI 360.
- Se incorpora rotacion automatica de API keys en cron:
  - alertas 14/7/3/1 dias,
  - revocacion automatica al vencer.
- Se completa capa de storage con drivers `local|s3` y manager central para media core.
- Se refuerza motor de migraciones con fail-safe operativo:
  - bloqueo por fallo pendiente,
  - trazabilidad de error/checksum,
  - documento de rollback para operacion.

## 2026-05-02 - Entorno local Docker estandar
- Se incorpora stack local oficial para desarrollo rapido en cualquier PC:
  - `app`: PHP 8.3 + Apache con extensiones runtime del core.
  - `db`: MariaDB (servicio interno `db`, puerto host `3307` opcional para acceso externo).
  - `redis`: cache local.
- Flujo operativo local definido:

## 2026-05-22 - Calendario core nativo FullCalendar (reemplazo legacy)
- `views/calendario_fullcalendar.php` pasa a ser la vista nativa del calendario core.
- `router.php?view=calendario` queda fijado a FullCalendar como motor operativo por defecto.
- Se mantiene compatibilidad de acciones core existentes:
  - `feed`, `event_payload`,
  - `create_event`, `update_event`, `delete_event`,
  - `move_event`, `resize_event`.
- UX consolidada:
  - vista mes/semana/dia/lista semanal,
  - alta/edicion/eliminacion en modal guiado,
  - drag/drop y resize con guardas por permiso/capacidad de origen,
  - tooltip de evento al hover,
  - feedback inline de errores/ok (sin `alert` bloqueante).
- Regla operativa adicional:
  - el click de evento ya no debe abrir formularios de edición por defecto;
  - la superficie canonica es preview limpia con CTA de `Editar` y, cuando exista una ficha independiente, `Abrir perfil completo`;
  - si un modulo externo publica eventos en el feed comun, debe entregar una preview legible y no volcar UI cruda del modulo dentro del calendario.
  - el mismo criterio aplica tambien a eventos core derivados como `ticket` o `conversion`; no deben saltar a listados o vistas legacy como excepcion.
- Decision de arquitectura:
  - calendario legacy deja de ser camino activo del core;
  - FullCalendar queda como contrato visual/funcional base para extensiones de modulos.

## 2026-07-12 - Calendario core: modal con preview viva e iconografia persistida
- El composer del calendario core evoluciona a una superficie de trabajo de doble panel:
  - formulario operativo a la derecha,
  - preview viva del evento a la izquierda usando un `FullCalendar` embebido.
- Contrato UI vigente:
  - cualquier cambio en titulo, rango temporal, all-day, color, tipo o entidad enlazada debe reflejarse en la preview sin guardar,
  - la preview puede cambiar automaticamente entre foco diario y mensual segun el rango representado,
  - el ancho de la preview es ajustable desde el propio modal para validar rapidamente densidad y legibilidad.
- Contrato de datos vigente:
  - `core_calendar_events` soporta ya campo `icon` como atributo propio del evento,
  - el icono se normaliza contra una lista cerrada de identificadores Lucide y cae a default por `event_type` cuando falta o es invalido.
- Regla de compatibilidad:
  - instalaciones previas sin columna `icon` no requieren migracion manual inmediata; `CalendarService` intenta crearla bajo demanda en MySQL/SQLite.
- Regla visual:
  - el render canonico del calendario usa icono + titulo como contenido del evento siempre que el contexto lo permita,
- los modulos o integraciones que inyecten eventos al feed comun deben respetar esta legibilidad y no apoyarse en iconografia arbitraria fuera del set soportado.

## 2026-07-19 - Calendario escalable por rango y densidad

- La vista mensual separa agenda operativa de actividad histórica: por defecto incluye eventos, reuniones, tareas y proyecciones de módulos; leads, notas, tickets y conversiones se habilitan bajo demanda mediante `activity=1`.
- El feed canónico acepta `include_activity` en su contexto y mantiene el mismo contrato para `router.php?view=calendario&action=feed` y `action=events`.
- Los eventos propios resuelven participantes y propietarios en consultas agrupadas, evitando una consulta adicional por cada evento renderizado.
- Todo provider `calendar.providers` recibe `month_start` y `month_end` en `$calendar_provider_context` y debe filtrar sus consultas en origen por ese rango.
- FullCalendar limita la densidad visible por día y abre los eventos restantes en popover, sin descartar datos.
- El endpoint `action=feed` expone `Server-Timing: calendar-feed` para distinguir en DevTools el tiempo de datos del tiempo de descarga/renderizado del navegador.

## 2026-07-19 - ThemeV2: superficies de dashboard semánticas

- Todo contenedor de dashboard debe declarar `data-ds-component="dashboard-layout"`; los widgets reales se distinguen de carriers de grid mediante su semántica de clase.
- La receta `elevated` no transparenta elementos cuyo nombre de clase identifica una tarjeta. Esto evita que dashboards con tarjetas propias pierdan superficie, borde y sombra.
- Pizarras consume ahora tokens de tarjeta y contenido ThemeV2 en vez de colores blancos codificados.
- El adaptador ECharts no dibuja distribuciones ficticias cuando una serie circular suma cero: oculta la leyenda y muestra un estado vacío accesible al contexto.

## 2026-05-24 - GridStack como patron core reusable (Intranet + Notas Sticky)
- Se institucionaliza GridStack local (sin CDN) como motor de maquetacion para vistas tipo lienzo/tile dentro del core.
- Casos activos:
  - `Intranet` (`view=intranet`): tiles redimensionables y movibles segun permisos.
  - `Notas` modo `Sticky` (`view=notas&modo=cuadricula`): tiles movibles sin redimension (`disableResize=true`).
- Regla de permisos:
  - la capacidad de ordenar layout debe depender de permiso granular por vista (`*.layout_editar`).
  - aplicado en core:
    - `intranet.layout_editar`
    - `notas.layout_editar`
- Persistencia recomendada:
  - guardar layout por usuario en `user_settings` con claves `ui_layout_*` (whitelist dinamica en backend).
  - ejemplo aplicado:
    - `ui_layout_notes_sticky_v1`.
- Regla de filtros/paginacion sobre grid:
  - al filtrar, compactar visualmente los tiles visibles sin sobrescribir el layout base persistido.
  - al limpiar filtro, restaurar layout base.
- Regla UX:
  - handles de resize solo visibles para quien tenga permiso y en hover/focus.
- evitar superposiciones con modales usando clase global `crm-overlay-active` y z-index estandarizado.

## 2026-05-29 - Capa UI Pine core + Hover Card estandar

## 2026-05-29 - Payments Core consumido por storefront modular
- Se valida patron de consumo real de `Payments Core` desde modulo externo (`store_builder`) en endpoint publico modular.
- Flujo operativo confirmado:
  - validacion server-side de carrito en el modulo,
  - creacion de orden de pago por `app_payments()->createOrder(...)`,
  - lanzamiento de checkout proveedor por `app_payments()->createCheckoutForOrder(...)`.
- Decision de arquitectura:
  - el motor de pagos permanece centralizado en core (configuracion providers/credenciales),
  - el modulo solo orquesta su contexto comercial y delega cobro al core.
- Resultado:
  - se mantiene una unica capa de pagos para Stripe/Redsys/PayPal,
  - se evita duplicar SDKs o logica de cobro en modulos.
- Se incorpora runtime UI comun para componentes Pine-like del shell staff:
  - `assets/js/core-pines.js`
  - `assets/css/core-pines.css`
- Se define componente core `Hover Card` como patron oficial de inspeccion rapida de entidad:
  - contrato de entrada por atributos HTML:
    - `data-hover-card="1"`
    - `data-entity-type="client|prospect|user"`
    - `data-entity-id="<id>"`
  - render por endpoint interno `view=hover_card`.
- Cobertura aplicada en vistas core de alta frecuencia:
  - clientes (listas/ficha),
  - prospectos (listas/ficha),
  - tareas,
  - notas,
  - tickets.

## 2026-05-29 - Rating de entidad centralizado en DB
- El rating de cliente/prospecto/usuario deja de persistirse en `localStorage`.
- Persistencia oficial:
  - tabla `core_entity_ratings`
  - API interna de guardado `POST view=hover_card&action=save_rating`.
- Integracion funcional:
  - hover card consume rating persistido.
  - fichas 360 de cliente/prospecto muestran y editan el mismo rating compartido.
- Regla core:
  - cualquier nueva UI que muestre rating de estas entidades debe usar el contrato unico de `core_entity_ratings`.

## 2026-05-29 - Sidebar ClickUp con navmenu visual unificado
- `views/sidebar_clickup.php` migra menues flotantes a estilo comun `core-pines-navmenu`.
- Alcance de la unificacion:
  - menues de modulos,
  - menu "Mas",
  - menu de usuario/avatar.
- Decision:
  - evitar variantes ad-hoc de flyout; reutilizar bloque navmenu para mantener coherencia visual y menor deuda CSS.

## 2026-05-21 - Runtime de charts reusable + estabilidad de layout editable (histórico; sustituido)
- El runtime histórico de charts quedó sustituido el 2026-07-19 por Apache ECharts;
  sus archivos, carga global y contrato ya no forman parte del core.
- Contrato UI reusable para core y modulos:
  - toda vista actual debe declarar `data-crm-chart="echarts"` + `data-chart-config` JSON.
  - montaje centralizado vía `window.CRMECharts.autoMount(...)`.
- Se integra en dashboards de:
  - `dashboard` (core),
  - `clientes` panel,
  - `prospectos` panel,
  - `tickets` (distribucion por estado).
- Se estabilizó el editor retirado para convivir con charts (referencia histórica):
  - al abrir editor se destruyen charts del contenedor editable,
  - al cerrar editor se remontan charts de forma segura,
  - evita errores de reflow de gráficas durante plantillas/drag-drop.
- Compatibilidad de plantillas reforzada:
  - el serializador anterior aceptaba formato `breakpoints` y formato plano (`columns/order/spans`).
  - copiar `.env.docker.example` a `.env`,
  - `docker compose up -d --build`,
  - completar `install.php` en `http://localhost:8080/install.php`.

## 2026-05-24 - Ideas (Whiteboards) como modulo core operativo
- Se consolida `Ideas` en core (`view=whiteboards`) como tablero visual offline sobre Excalidraw local.
- Flujo operativo:
  - lista de tableros,
  - apertura de editor fullscreen,
  - guardado/autoguardado en `scene_json`,
  - metadata (titulo, cliente, lead, descripcion enriquecida),
  - asignacion de miembros con permiso de edicion via Tagify.
- Seguridad/permisos:
  - edicion por creador, participantes autorizados y admins.
  - admins pueden editar/eliminar tableros de terceros.
- Enlaces publicos solo lectura:
  - se incorpora visor publico por token para compartir con clientes/leads sin acceso de edicion.
  - soporte de crear/regenerar/revocar enlace desde lista de Ideas.
- Decision de arquitectura:
  - no usar CDN para editor de whiteboards ni librerias de apoyo.
  - Excalidraw queda integrado como capacidad core portable y reusable.

## 2026-05-04 - Seguridad de sesion por instalacion y fixes en clientes
- Se añade configuracion explicita de cookie de sesion en `config.php` para aislar instalaciones bajo mismo dominio:
  - `SESSION_COOKIE_NAME`
  - `SESSION_COOKIE_PATH`
  - `SESSION_COOKIE_DOMAIN`
  - `SESSION_COOKIE_SAMESITE`
- Se actualiza `.env.example` con dichas variables para despliegues multi-copia.
- Se corrige flujo `update` de clientes para evitar falso error visual cuando la actualizacion ya quedo persistida (caso persona->empresa con representante).
- Se corrige `configuracion_campos` en boton eliminar para evitar errores JS (`requestSubmit` sobre nodo nulo / token inline invalido).
- Objetivo arquitectonico:
  - reducir friccion de onboarding tecnico sin depender del entorno HestiaCP de produccion.

## 2026-05-10 - Sync explicito de registro modular en flujos Docker
- Se anade un comando CLI dedicado para sincronizar runtime modular sin depender de navegacion web:
  - `php bin/sync_module_registry.php`
- El comando fuerza:
  - sincronizacion de modulos detectados,
  - sincronizacion de `public_route_aliases`,
  - sincronizacion de dispatchers fisicos de alias publico.
- Se integra en flujos de operacion:
  - update masivo por tenant (`docker/update_tenants.py`),
  - provision/manual deploy (`docker/deployer_local.py`).
- Resultado funcional:
  - tras actualizar/provisionar, las rutas publicas modulares quedan coherentes sin pasos manuales en UI.

## 2026-05-02 - DataPort core (import/export reutilizable)
- Se incorpora capa core `DataPort` para estandarizar importacion/exportacion de datos por entidad.
- Entidades operativas bajo contrato reusable:
  - `clients`
  - `prospects`
- Importacion:
  - origen CSV subido por usuario (no archivos hardcodeados en repo),
  - upsert por `dni`/`email`,
  - reporte operativo `creados/actualizados/omitidos`.
- Exportacion:
  - descarga CSV desde la vista de clientes/prospectos con filtros base por area.
- Permisos:
  - se mantiene `clientes.importar`,
  - se añade `clientes.exportar`.
  - se añaden `prospectos.importar` y `prospectos.exportar`.
- Objetivo de arquitectura:
  - que core y modulos compartan el mismo motor (`DataPortRegistry` + manager CSV) para evitar forks de logica por vista.

## 2026-05-02 - DataPort core en tareas + simulacion
- `DataPort` amplía cobertura a entidad `tasks` bajo el mismo motor reutilizable (`DataPortRegistry` + `CsvDataPortManager`).
- Operacion disponible en vista de tareas:
  - export CSV filtrado por `search/status`,
  - import CSV con upsert y reporte por resultado.
- Se incorpora modo `dry_run` para importaciones:
  - procesa y valida archivo completo,
  - revierte transaccion al final,
  - devuelve resumen operativo sin persistencia.
- Permisos core añadidos para tareas:
  - `tareas.importar`
  - `tareas.exportar`

## 2026-05-02 - UX operativa en cabeceras (tareas/clientes)
- Se reduce ruido en acciones de baja frecuencia para mantener foco en operativa diaria.
- En tareas:
  - import/export CSV pasa a accion secundaria agrupada en un unico boton `Datos`.
- En clientes:
  - `Sort` y `Columns` se reubican junto a la tabla (solo en `modo=lista`) para liberar la botonera superior.

## 2026-05-05 - Sistema de mapas local en Cliente 360 (sin CDN)
- Se consolida widget de mapa en perfil de cliente usando Leaflet local (assets del proyecto) y sin dependencia de CDN.
- El render del mapa se vuelve estable en contexto HTMX:
  - guardas anti doble inicializacion del contenedor,
  - reintentos de carga + `invalidateSize()` diferido para evitar lienzo en blanco.
- Se fija estrategia de datos geografica:
  - el mapa ya no geocodifica en frontend en tiempo real,
  - consume `latitude/longitude` persistidos en `clients`.
- Se habilita fallback backend en alta/edicion de clientes:
  - si faltan coordenadas pero hay direccion, hace un único intento best-effort limitado a 750 ms y las persiste cuando existe una coincidencia completa,
  - el timeout general del autocompletado no se reutiliza como presupuesto del guardado ni se encadenan consultas alternativas.
- Resultado funcional:
  - arquitectura reusable para extender el mismo patron de mapa a otras vistas/modulos sin duplicar logica de geocodificacion en cliente.

## 2026-05-06 - Estabilizacion operativa de Tareas y Cliente 360
- Tareas (`views/tareas.php`) se estabiliza en dos ejes funcionales:
  - lista operativa recupera consistencia de render (incluyendo casos de paginacion/cursor y reset de vista),
  - catalogo de etiquetas desacoplado de asignaciones para que gestion y seleccion de etiquetas no desaparezcan por fallos de asignacion.
- Cliente 360 (`views/partials/clientes/detalle.php`) refuerza UX sin recarga completa:
  - mutaciones de widgets (etiquetas, staff, notas, agenda, interacciones, seguimientos, tareas de pestana) actualizan solo su bloque interno por HTMX.
  - se evita re-render global del perfil y cambios inesperados de tamano en widgets tras acciones puntuales.
- Decision vigente:
  - mantener updates parciales por widget como contrato de UI para perfiles 360 y evitar swaps a `#main-content` en acciones internas de bloque.

## 2026-05-07 - Estabilidad de navegacion HTMX y sesiones
- Se corrige bloqueo de navegacion en shell staff bajo clicks rapidos de sidebar:
  - se elimina refresco automatico de topbar tras cada `htmx:afterSwap` de `#main-content`,
  - se evita recrear listeners/flujo de refresco que terminaba en cancelaciones encadenadas de requests.
- Se refuerza coherencia de navegacion HTMX:
  - enlaces de sidebar usan sincronizacion sobre `#main-content` para reemplazo determinista.
- Se reduce contencion de sesiones PHP en rutas de lectura:
  - getters de usuario/sesion operan en modo lectura (`read_and_close`) donde aplica,
  - acciones/vistas core dejan de abrir sesion manual innecesaria cuando el router ya provee contexto de usuario.
- Se corrige race condition en seguimiento de sesiones activas:
  - `SessionTracker` pasa a upsert atomico (MySQL/SQLite) para evitar duplicados por clave primaria bajo concurrencia.
- Politica de migraciones core en runtime:
  - modo por defecto orientado a ejecucion CLI (`MIGRATIONS_AUTO_RUN=cli`) para evitar overhead en peticiones web,
  - se incorpora accion manual desde `configuracion_seguridad` para ejecutar migraciones core cuando el entorno no usa pipeline CLI.

## 2026-05-08 - Automatizacion modular lifecycle (sin tocar SSE)
- Se formaliza capa core para que modulos externos puedan interactuar con sistema de forma canonica:
  - notificaciones en campana,
  - creacion de tareas,
  - creacion de notas,
  - creacion de eventos de calendario,
  - disparo de webhooks.
- Se incorpora colector de deadlines por modulos:
  - hook estandar `module.lifecycle.collect`,
  - procesamiento en `bin/cron_entry.php` via `ModuleLifecycleCron`.
- El cron modular aplica deduplicacion diaria por clave en `settings` para evitar duplicados.
- Modulos piloto integrados al contrato:
  - `informatica_ti`
  - `servicios_recurrentes`
- Restriccion de arquitectura mantenida:
  - sin cambios en `sse.php`,
  - sin polling frontend adicional para recordatorios/vencimientos.

## 2026-05-21 - Campana canonica para tareas y notas
- La campana del core consume exclusivamente `notifications` via `sse.php` y topbar.
- Cualquier flujo operativo que deba verse en campana debe emitir por `core_notify()` o `app_notify()`.
- `task_notifications` queda solo como compatibilidad legacy; no debe usarse como contrato principal de UI nueva.
- Eventos ya alineados al contrato canonico:
  - tarea creada,
  - tarea actualizada,
  - tarea reprogramada (`due_at`),
  - tarea completada,
  - comentario en hilo de tarea,
  - nota creada/actualizada,
  - nota externa sincronizada,
  - comentario en hilo de nota.
- Recordatorios cronicos ya cubiertos:
  - tareas proximas a vencimiento via `ReminderCron` y ventanas globales (`TASK_REMINDER_WINDOWS`),
  - reuniones proximas leyendo `[[MEETING_META]].reminder` desde `core_calendar_events.description`.
- Politica reusable ya disponible para tareas:
  - schema `tasks.reminder_policy`, `tasks.reminder_windows`, `tasks.reminder_targets`,
  - UI core alineada en `views/tareas.php`,
  - `ModuleAutomationService::createTask()` acepta esos campos para modulos externos,
  - `ReminderCron` resuelve prioridad por tarea y fallback global por entorno.
- Calendario reuniones alineado al mismo criterio contractual:
  - schema `core_calendar_events.meeting_channel`, `meeting_link`, `meeting_duration_minutes`,
  - schema `core_calendar_events.reminder_policy`, `reminder_windows`, `reminder_targets`,
  - altas/ediciones nuevas dejan de depender de `[[MEETING_META]]` como fuente principal,
  - lectura mantiene compatibilidad legacy para eventos previos hasta su migracion o regrabado,
  - `ModuleAutomationService::createCalendarEvent()` acepta ya esos campos para modulos externos.

## 2026-05-09 - Control Plane de plataforma (admin/partner)
- Se incorpora capa de control-plane en `docker/control_plane` para gobierno de infraestructura multi-tenant sin entrar al CRM tenant.
- Decisiones core de flujo:
  - Admin puede operar lifecycle de tenants existentes (`start/stop/restart`) y ejecutar actualizacion masiva por tag.
  - Partner solo solicita tenants y visualiza sus tenants aprobados; no opera contenedores.
  - Aprobacion admin ejecuta provision real y asocia tenant al partner solicitante.
- Datos minimos de alta tenant en UI (admin y partner):
  - slug (subdominio),
  - nombre admin,
  - correo admin,
  - clave admin.
- Dominio final:
  - por defecto `slug.nexgestion.es` (o sufijo configurable en `CP_TENANT_DOMAIN_SUFFIX`).
- Operacion host-first:
  - `bootstrap.py` crea venv, instala dependencias y puede instalar servicio systemd.
  - SMTP de comunicaciones de partner usa `docker/.env.tools`.

## 2026-07-26 - Grants gratuitos de módulos desde Control Plane
- El control-plane añade un flujo de dos fases para módulos regalados sin checkout:
  - admin habilita, por partner, qué módulos del canal `partner` puede regalar;
  - después admin o partner conceden el módulo a un tenant concreto.
- Decisión de arquitectura:
  - no se crea un ownership alternativo dentro del CRM tenant;
  - el estado real sigue viviendo en el control-plane y se proyecta al runtime del tenant mediante `MODULES_ALLOWED`.
- Reutilización explícita:
  - `tenant_module_entitlements` se mantiene como registro único de módulos adquiridos/concedidos por tenant;
  - las concesiones manuales usan origen `admin_grant` o `partner_grant`;
  - el tenant conserva el mismo comportamiento final: instalar, desinstalar y reactivar módulos ya concedidos.


## Actualizacion 2026-05-22 (marketplace remoto reusable)
- El core expone integracion nativa con tienda remota desde `Configuracion > Modulos`:
  - lectura de catalogo remoto,
  - instalacion directa de ZIP publicado,
  - validacion hash/firma entregada por la tienda.
- Contrato de identidad de instancia:
  - el `crm_instance_id` se genera y persiste una vez en `settings`.
  - este ID se usa para firma HMAC y SSO con Store.
- Decisiones de arquitectura:
  - la tienda no vive dentro de cada tenant; es un producto de plataforma desplegable de forma independiente.
  - el core solo incorpora cliente y contratos genericos; no embebe logica de negocio de modulos externos.


## Actualizacion 2026-05-22 (UI global reusable: Editor.js + Tagify en core)
- Se incorpora stack UI global local (sin CDN) para formularios ricos reutilizables desde el shell staff:
  - `assets/vendor/editorjs/*`
  - `assets/vendor/tagify/*`
  - wrappers core:
    - `assets/js/core-rich-editor.js`
    - `assets/js/core-tagify.js`
- Politica de consumo core:
  - las vistas del core inicializan componentes via wrappers (`window.CoreRichEditor`, `window.CoreTagify`) y no acoplan lógica a cada librería.
  - los modulos externos deben consumir estos wrappers/campos del core cuando necesiten editor/tagging en shell staff.
- Primera adopcion real en `Notas`:
  - el modal principal deja `textarea` rígido y pasa a Editor.js con guardado dual (`content` + `content_json`).
  - tags del modal de opciones se normalizan con Tagify.

## Actualizacion 2026-05-23 (estandar core obligatorio UI)
- `Editor.js` + `Tagify` quedan definidos como stack fundamental del CRM core para:
  - edicion de contenido rico,
  - tags y selectores avanzados/multiseleccion con busqueda.
- Politica tecnica obligatoria:
  - sin CDN en staff shell; solo assets locales versionados en repo,
  - consumo via wrappers core (`window.CoreRichEditor`, `window.CoreTagify`),
  - evitar inputs/selects rigidos nuevos cuando el caso encaje en estos componentes.
- Regla de ownership:
  - el core provee y mantiene estos componentes globales,
  - modulos externos deben consumirlos; no duplicar librerias UI equivalentes.
- Hoja de migracion incremental (post-Notas):
  1) Tareas: campos relacionales y tags a Tagify + normalizacion de modal.
  2) Cliente 360 / Prospecto 360: notas y comentarios ricos con Editor.js.
  3) Formularios core restantes con selects legacy (busqueda/seleccion) a Tagify.
4) retirada gradual de variantes legacy cuando exista paridad funcional y QA.

## 2026-05-24 - Automatizador visual extensible (n8n-like) en core
- `Triggers` pasa a operar como automatizador guiado del core, manteniendo lienzo interno solo como compatibilidad tecnica.
- Arquitectura funcional:
  - UI principal en `views/configuracion_triggers.php` con modo simple:
    - `Cuando ocurre`,
    - `Solo si se cumple`,
    - `Entonces hacer`.
  - Drawflow local (offline) queda oculto como motor interno de compatibilidad.
  - compilacion del flujo guiado al contrato del motor actual (`core_triggers`) sin romper runtime PHP existente.
  - simulacion integrada en modal (`Prueba rapida`) para validar durante construccion sin salir del diseñador.
- Extensibilidad modular oficial:
  - catalogo base de nodos en `config/automation_nodes.php`.
  - modulos externos pueden inyectar nodos via `manifest.json` usando `automation_nodes`.
  - cada nodo modular se registra con `provider=<slug_modulo>` para trazabilidad.
- Integracion con el resto del CRM:
  - acciones visuales reutilizan servicios core (notificaciones, tareas, tickets, leads, clientes, webhooks, eventos).
  - placeholders y contexto (`{name}`, `{email}`, etc.) se normalizan para compatibilidad entre presets legacy y flujo visual.
  - mapeo evento->campos de condicion para reducir configuraciones vacias y friccion no tecnica.
- UX operativa:
  - picker de nodos en modal con busqueda, cierre por click fuera/ESC y boton cancelar.
  - alta de nodos con posicionamiento distribuido en lienzo para evitar superposicion total.
  - vista standalone de automatizaciones accesible desde topbar (icono dedicado) para trabajar sin el sidebar de ajustes.
- Regla de producto vigente:
  - el flujo guiado es la ruta recomendada y evolutiva del core para automatizaciones.
  - la capa legacy textual se mantiene solo como compatibilidad transitoria mientras se completa migracion de reglas historicas.

## 2026-07-05 - Centro de automatizacion base sobre `configuracion_triggers`
- `admin.php?view=configuracion_triggers` deja de presentarse solo como editor tecnico de reglas y pasa a ordenar la operativa como centro de automatizacion del CRM.
- La navegacion principal de la vista queda reestructurada en:
  - `Resumen`,
  - `Base`,
  - `Personalizadas`,
  - `Historial`,
  - `Avanzado`.
- Separacion funcional:
  - `Base` agrupa automatizaciones de sistema (`is_system=1`) como comportamientos madre editables/controlables por negocio,
  - `Personalizadas` concentra reglas creadas por usuario sin mezclar ruido tecnico del seed,
  - `Historial` expone ejecuciones recientes desde `core_trigger_runs`,
  - `Avanzado` conserva simulacion, grafo interno y operaciones manuales sin contaminar la lectura principal.
- El catalogo base se humaniza por categorias operativas para preparar el CRM autonomo:
  - seguimiento comercial,
  - tareas y productividad,
  - clientes inactivos,
  - automatizacion general.
- Decision de producto vigente:
  - los triggers de sistema nacen por defecto, pero deben seguir siendo pausables, editables o eliminables desde la propia configuracion;
  - la logica de eventos/notificaciones/acciones debe vivir en este engranaje madre y no dispersarse en hardcodes de UI.

## 2026-07-05 - Escalado multicanal editable en `TriggerEngine`
- El motor añade dos acciones nuevas:
  - `send_push_notification`
  - `run_escalation`
- `run_escalation` permite declarar un playbook editable dentro de `action_params_json.steps`, combinando escalones de:
  - campana (`send_notification` con `skip_push=1`),
  - push web directo,
  - email SMTP,
  - tarea,
  - emision de evento.
- Los escalones diferidos se apoyan en la cola general `jobs` y quedan sujetos al estado actual del trigger:
  - si el trigger se pausa, edita o elimina antes del vencimiento del escalon, el job se omite;
  - la validacion se hace comparando `trigger_id + updated_at`.
- Se incorpora job dedicado para pasos diferidos de escalado y para push directo:
  - `App\Jobs\TriggerEscalationStepJob`
  - `App\Jobs\SendDirectWebPushJob`
- `core_notify` mantiene el comportamiento previo por defecto, pero acepta `skip_push` para separar campana y push cuando el playbook lo exige.
- `on_client_inactivity_risk` ya expone contexto util para playbooks reales:
  - `client_name`
  - `client_email`
  - `client_type`
  - `lifecycle_stage`
  - `assigned_user_id`
  - `assigned_user_name`
  - `assigned_user_email`
- Triggers base ya convertidos a playbook madre editable:
  - `Sistema: avisar tarea vencida`
  - `Sistema: recomendar seguimiento de lead inactivo`
  - `Sistema: riesgo de inactividad cliente`

## 2026-05-25 - Gestion documental core (Propuestas/Presupuestos) + Intranet + Pizarra
- Nuevo dominio core `Gestion > Propuestas y presupuestos` orientado a operativa comercial interna.
- Arquitectura UI:
  - lista y filtros operativos en shell staff,
  - editor de lineas con `Tabulator` local (sin CDN),
  - vista previa de documento y acciones de negocio (migrar, enviar, exportar).
- Reglas funcionales nuevas:
  - propuestas y presupuestos son documentos separados,
  - se permite crear presupuesto directo o migrar desde propuesta,
  - estado editable inline sin recarga,
  - Enter en editor de lineas agrega nueva fila para carga rapida por teclado.
- Calculo comercial:
  - descuentos por linea (`discount_percent`) y descuento global (`none|percent|fixed`).
- Integracion core:
  - envio por correo usa configuracion SMTP central del CRM,
  - exportacion PDF se construye offline con librerias locales.
- Intranet:
  - tiles con color/portada, apertura en grande y persistencia de layout GridStack.
- Pizarra:
  - renombrado funcional de Ideas a Pizarra, con enfoque colaborativo y comparticion readonly por link.
- Automatizaciones:
  - el modo guiado queda como ruta principal para diseno de flujos; el builder/lienzo se mantiene solo como compatibilidad tecnica transitoria.

## 2026-07-01 - Core fiscal VERI*FACTU base
- Nace un nuevo dominio core en `src/Billing/Verifactu`.
- La integración se divide en dos capas:
  - `src/Billing/Verifactu/Engine/*`
    reutiliza y adapta la librería base copiada desde `PROMPTS/Verifactu-PHP-main`.
  - `src/Billing/Verifactu/VerifactuService.php`
    actúa como puente CRM para configuración, creación de factura fiscal, generación de hash/QR/XML y envío a AEAT.
- Decisión de integración:
  - no se añade todavía la UI de facturas ni el PDF comercial;
  - el core fiscal queda desacoplado para que luego la capa visual solo consuma este servicio.
- Ajuste técnico importante:
  - el motor se porta sin depender en runtime de `josemmo/uxml` ni `symfony/validator` instalados por Composer en este entorno;
  - se añade `src/Billing/Verifactu/Support/UXML.php` como wrapper XML interno;
  - la validación fuerte queda movida a la capa de servicio/QA posterior.
- Contrato funcional inicial del servicio:
  - `getConfig()`
  - `saveConfig(array $config)`
  - `createInvoice(array $invoice, ?int $createdByUserId = null)`
  - `submitInvoice(int $invoiceId)`
- Payload mínimo esperado para `createInvoice()`:
  - `series_code`
  - `invoice_number`
  - `issue_date`
  - `operation_date`
  - `customer_name`
  - `customer_tax_id`
  - `description`
  - `subtotal_amount`
  - `tax_amount`
  - `total_amount`
  - opcionales:
    - `tax_rate`
    - `source_module`
    - `source_ref`
    - `previous_invoice_id`
- Alcance de esta primera pasada:
  - alta de factura fiscal base tipo `F1`,
  - desglose simple IVA régimen general,
  - encadenamiento por hash contra factura previa,
  - QR fiscal y XML persistidos,
  - envío AEAT preparado desde backend.
- Pendiente explícito para siguientes pasadas:
  - UI de configuración VERI*FACTU,
  - editor/listado de facturas,
  - PDF comercial separado del XML fiscal,
  - rectificativas/anulaciones,
  - API pública `/api/v1/billing/*` o `/api/v1/verifactu/*`.

## 2026-07-01 - Configuración VERI*FACTU en admin
- Se añade nueva sección visible en `Configuración`:
  - `configuracion_facturacion`
- Punto de acceso en shell:
  - `admin.php?view=configuracion&section=configuracion_facturacion`
- Runtime:
  - `views/configuracion_facturacion.php`
  - helper `app_verifactu()`
  - POST servido por `router.php?view=configuracion_facturacion`
- Permiso efectivo actual:
  - reutiliza `configuracion_pagos.ver` para no abrir una nueva matriz de permisos todavía.
- Comportamiento inicial:
  - el entorno por defecto es `test`,
  - la contraseña del certificado se conserva si el campo llega vacío,
  - y se almacena cifrada dentro de `verifactu_config_v1`.

## 2026-06-03 - Triggers operativos + documentos comerciales en fichas
- Automatizaciones:
  - `AutomationEngine` deja de depender de `prospects.updated_at` para la senal `prospect.inactive_72h`.
  - `TriggerEngine` registra resultado real por accion (`executed`, `no_op`, `failed`) y no exito optimista.
  - el boton manual de operacion separa:
    - `Ejecutar avisos`,
    - `Ejecutar riesgo`.
  - el dry-run del diseñador usa contexto JSON controlado por el usuario y muestra:
    - resumen por conteo,
    - resultado legible por negocio,
    - claves sugeridas y placeholders por disparador.
- Propuestas y presupuestos:
  - la ruta real operativa del core es `view=propuestas_presupuestos`.
  - la lista enlaza cliente/lead a su ficha real.
  - cada documento puede exportarse a PDF desde listado y desde ficha.
  - los presupuestos (`budget`) soportan ya conversación interna staff persistida:
    - contador visible en la tabla antes de abrir,
    - carga/alta de mensajes por `router.php`,
    - stream embebido dentro del modal de preview con scroll interno para no desbordar el slideover/modal flotante.
  - cliente y lead incorporan panel reutilizable de `Propuestas y presupuestos` cuando existen documentos asociados.

## 2026-05-26 - Sidebar unificado + branding SVG + robustez charts
- `Sidebar clickup` queda como experiencia principal desktop con flyouts y menu `Mas` para modulos secundarios.
- Branding unificado en navegacion:
  - logo del CRM tomado desde `settings.business_logo_path` (solo SVG),
  - aplicado a clickup, legacy desktop y header movil,
  - tinte automatico por tema (usa `tertiary` o `primary` segun contraste).
- `Mas` en clickup deja de usar iconografia de fondo en flyouts para priorizar legibilidad de texto.
- `ApexCharts` queda endurecido en runtime (`assets/js/core-charts.js`) para evitar errores por payloads incompletos:
  - saneo estricto de `series/labels/categories/colors`,
  - normalizacion por tipo (axis/non-axis),
  - width forzado al contenedor antes de render.
- Configuracion general (`configuracion_general`) restringe logo corporativo a SVG y validacion defensiva de contenido.

## 2026-05-27 - Regla global de "Nuevo" + IA utilitaria transversal
- Regla core obligatoria para crear entidades:
  - cualquier CTA `Nuevo` (top header o vista interna) debe abrir formulario de alta real en contexto actual.
  - se prohbe redireccionar al dashboard del modulo cuando exista vista de lista/formulario.
  - patron de enrutado consolidado:
    - `router.php?view=<modulo>&modo=lista&open_create=1`.
- IA utilitaria en shell staff:
  - se estandariza accion contextual con icono unico (`assets/icons/ai-utilitaria.svg`) y copy por tarea (`Mejorar`, `Responder`, etc.).
  - visibilidad condicionada al estado de IA en core (si IA desactivada, no se muestra).
- IA provider core:
  - actualizacion de modelos DeepSeek:
    - `deepseek-v4-flash` (default rapido),
    - `deepseek-v4-pro` (generacion/diseno avanzado).

## 2026-05-27 - Contratos (modulo externo) integrado al stack core
- `modules/contracts` adopta primitives core:
  - `EditorJS` para contenido contractual (`content_json` + fallback `content`),
  - `Tagify` en selectores aplicables,
  - split preview con libreria local `Split.js` via wrapper core (`assets/js/core-split.js`).
- Flujo legal completo en modulo:
  - redaccion manual/asistida por IA,
  - diseno HTML por IA Pro,
  - previsualizacion en plantilla estandar,
  - firma externa por enlace,
  - registro y descarga de PDF firmado desde Medios.

## 2026-06-12 - Responsive oficial del core y navegacion movil real
- Se consolida un contrato responsive transversal sobre vistas oficiales del shell:
  - `calendario`,
  - `clientes`,
  - `prospectos`,
  - `tickets`,
  - `tickets_view`,
  - `usuarios`,
  - `dashboard`,
  - `whiteboards`,
  - `notas`,
  - `tareas`,
  - `configuracion`,
  - `modulos`,
  - `intranet`.
- Helpers de shell activos:
  - `crm-mobile-fill`
  - `crm-mobile-row`
- Objetivo de estos helpers:
  - evitar que ajustes moviles rompan desktop cuando las variantes `sm:*` no compilan de forma fiable en este build.
- Navegacion movil:
  - el shell real en movil usa `sidebar legacy`,
  - ese sidebar ya incorpora accesos visibles a `Mi perfil`, `Configuracion` y `Modulos` segun permisos.

## 2026-06-12 - Intranet alineada al patron del core
- `Intranet` deja de usar una cabecera/editorial ajena al sistema y se absorbe en el patron oficial del core:
  - `module_hero`,
  - acciones primarias separadas,
  - toolbar compacta,
  - filtros plegados sobre el partial oficial,
  - tiles y cards con la misma linea de bordes, color y tipografia del CRM.
- Se corrige el cache-busting del CSS de `Intranet` via `filemtime` para evitar divergencias entre refresco normal y recarga dura.

## 2026-06-12 - IA utilitaria como primitive global del shell
- `ai-util-btn` deja de depender de estilos locales y pasa a primitive compartida del core en `assets/css/core-pines.css`.
- Regla vigente:
  - si una accion IA contextual existe en una vista del shell, debe reutilizar esta primitive y no estilos o botones ad-hoc.
- Instancias ya alineadas:
  - clientes,
  - prospectos,
  - notas,
  - mensajes,
  - propuestas/presupuestos,
  - intranet.

## 2026-06-12 - HTMX y configuracion de modulos
- `Configuracion > Modulos` ya no debe sufrir hard refresh al instalar, activar, desactivar o desinstalar.
- Regla vigente:
  - las acciones inline sobre `#config-seccion` deben preservar filtro, paginacion y subvista,
  - el shell no debe forzar recarga global si el target real de HTMX es la seccion interna de configuracion.
## 2026-07-04 - CoreChat como primitive transversal del shell
- El core incorpora una nueva primitive interna `CoreChat` accesible desde cualquier vista mediante launcher flotante y vista completa `admin.php?view=corechat`.
- Regla de integracion:
  - el launcher no abre modal efimero; abre el workspace completo del chat;
  - el shell conserva el sistema de temas actual del core, y CoreChat hereda esa tematizacion;
  - la capa visual del chat puede usar primitives mas SaaS/corporativas, pero sin romper tokens, espaciado ni contratos del shell.
- Stack activo de esta iteracion:
  - PHP/MySQL para persistencia,
  - Alpine.js para shell reactivo,
  - Tiptap como editor enriquecido y motor de menciones,
  - bundle local autocontenido sin CDN.
- Capacidades operativas ya cerradas en esta fase:
  - contexto PineUI sobre huecos vacíos para crear canales/topics,
  - contexto PineUI sobre canal/topic para renombrar, archivar o eliminar,
  - doble clic para renombrado inline,
  - recarga del workspace por `bootstrap_state` al cambiar de canal o tras CRUD para evitar estado stale.
- Regla actual de permisos:
  - admin del core puede crear y gestionar canales/topics por defecto,
  - creador del canal o miembro `owner/admin` del canal puede gestionarlo,
  - creador del topic o gestor del canal puede gestionar el topic.

## 2026-07-04 - Design Tokens v2 y compatibilidad de temas
- El core separa por responsabilidad el nuevo motor empresarial de temas:
  - esquema/defaults en `ThemeSchema`,
  - validación segura en `ThemeValidator`,
  - herencia y referencias en `ThemeResolver`,
  - compilación CSS en `ThemeCompiler`.
- Contrato:
  - un tema nativo declara `schemaVersion: "2.0"`,
  - puede heredar mediante `extends`,
  - organiza tokens en `primitive`, `semantic`, `component`, `recipes` y `layout`,
  - las referencias usan `{ruta.del.token}` y los ciclos son inválidos.
- Compatibilidad obligatoria:
  - los temas legacy continúan exponiendo `colors`, `typography`, `rounded`, `spacing` y `components`,
  - el shell actual no consume todavía las variables `--ds-*`,
  - ningún tema v2 puede activar CSS arbitrario desde JSON.
- La instalación desde ZIP pasa por el validador antes de persistir el tema.
- Test contractual: `tests/themes_contract_test.php`.

## 2026-07-04 - Presets estructurales y laboratorio v2
- Catálogo cerrado inicial: `enterprise`, `editorial`, `soft-saas`, `industrial`, `glass`, `minimal` y `terminal`.
- Cada preset puede definir:
  - foundations visuales,
  - recipes permitidas para botón/card/tabla,
  - recipe de shell, dashboard, formulario y tabla.
- Los presets desconocidos son inválidos en temas nativos v2.
- Preview:
  - vive en documento aislado para no contaminar variables del shell,
  - combina un tema instalado con un preset sin persistencia,
  - exige autenticación y permiso de configuración de temas.
- Feature flag:
  - `THEME_DESIGN_SYSTEM_V2_ENABLED`,
  - inicialmente desactivado durante la fase declarativa; habilitado por defecto desde la primera migración transversal,
  - solo publica variables `--ds-*`; la interfaz productiva sigue consumiendo aliases legacy hasta que una primitive se migre explícitamente.

## 2026-07-04 - Tema de referencia del contrato Theme 2.0
- Slug aplicable: `nexo-foundation` (sustituye a `atlas-command`, retirado al reducir el catálogo a un único tema instalado).
- Es el fixture canónico del contrato Theme 2.0 y debe conservar cobertura de:
  - `primitive`,
  - `semantic`,
  - `component`,
  - `recipes`,
  - `layout`.
- El test contractual exige que cargue como tema `native` y compile al menos 300 variables.
- Los temas nuevos deben tomar su estructura como guía; los valores visuales pueden cambiar, pero no deben volver al modelo limitado de cinco colores y tres radios.

## 2026-07-04 - Runtime visual Theme 2.0
- La presencia de tokens v2 deja de ser declarativa: `assets/css/theme-runtime-v2.css` conecta el documento compilado con primitives reales del CRM.
- Contrato de activación:
  - `THEME_DESIGN_SYSTEM_V2_ENABLED=1`,
  - tema con compatibilidad `native`,
  - `<html data-ds-v2="1">`.
- El shell expone atributos de recipe para permitir variaciones controladas sin sustituir PHP ni aceptar CSS arbitrario.
- Cobertura inicial:
  - navegación y workspace,
  - hero/card,
  - formularios y focus,
  - tablas y partials asociados,
  - overlays y feedback,
  - FilePond, CoreChat, geo y charts.
- Compatibilidad:
  - los temas legacy permanecen en `data-ds-v2="0"`,
  - el runtime sigue publicando aliases históricos para vistas aún no migradas,
  - el flag a `0` constituye el rollback global.
- Regla para código nuevo:
  - preferir aliases Tailwind semánticos (`canvas`, `card`, `content`, `muted`, `action`, estados),
  - no introducir nuevos `bg-white`, grises físicos o hexadecimales salvo necesidad funcional documentada.

## 2026-07-04 - Layout recomendado por tema
- Un tema v2 puede controlar composición sin destruir preferencias de usuario.
- Contrato:
  - `<html data-ds-layout-mode="theme|user">`,
  - widgets con `data-ds-widget-kind`,
  - tono funcional con `data-ds-tone`,
  - identidad estable mediante `data-layout-item`.
- El editor ofrece conmutador `Tema/Personal`:
  - `Tema` aplica recipes estructurales,
  - `Personal` recupera el layout guardado,
  - ambos comparten los mismos datos y permisos.
- Atlas Command es el primer renderer estructural:
  - orden temático y spans propios,
  - hero command-center,
  - cards KPI diferenciadas por intención,
  - responsive 12/6/12 columnas efectivas según breakpoint.
- Esta separación es obligatoria para futuros temas potentes: un tema no debe sobrescribir silenciosamente el layout persistido.

## 2026-07-04 - Theme Studio como interfaz única de temas
- Se retira de la navegación la selección local legacy independiente.
- La biblioteca del Studio clasifica:
  - legacy pendiente,
  - borrador v2,
  - native v2,
  - historial versionado.
- Migrar es una acción manual:
  - crea un borrador completo,
  - conserva slug y tema publicado,
  - permite preview aislada,
  - solo reemplaza al publicar.
- El editor inicial cubre foundations esenciales, preset, recipes y layouts.
- Toda publicación y rollback archivan el estado reemplazado.
- `ThemeStudioService` concentra la lógica; actions y vistas no escriben JSON directamente.
- Los bloques de feedback HTMX usan el contrato global `data-action-feedback`.

## 2026-07-04 - Catálogo rápido y copia v2 con reemplazo reversible
- La UX de temas vuelve a separar selección rápida y edición profunda:
  - `Catálogo` es la vista principal,
  - `Studio` se abre explícitamente desde `Editar en Studio`.
- Cada card del catálogo:
  - muestra foundations visibles,
  - expone preview live por hover,
  - permite aplicar el tema publicado sin pasar por Studio,
  - muestra también una muestra del sidebar ClickUp.
- Un tema legacy abierto en Studio ya no crea borrador automáticamente:
  - el primer guardado solicita `copy_name` y `copy_slug`,
  - la copia v2 publicada persiste `meta.replacementOf`,
  - el catálogo oculta el legacy reemplazado mientras exista esa copia.
- El ClickUp sidebar deja de depender solo de hardcodes:
  - `admin.php` publica variables específicas del sidebar,
  - `views/sidebar_clickup.php` consume esas variables,
  - `component.sidebar` pasa a controlar fondo y estados base de botones.

## 2026-07-05 - CoreChat / compartición explícita con cliente
- El shell de CoreChat distingue ya topics:
  - `Interno`
  - `Compartido con cliente`
- La creación de topic añade:
  - selector de alcance
  - búsqueda de cliente cuando el alcance es compartido
- Los topics compartidos muestran el cliente asociado en:
  - listado de topics
  - cabecera del topic activo
- La compartición no se activa por escribir `@cliente`:
  - la mención sigue siendo enlazable y contextual
  - el acceso futuro del panel cliente depende de `audience_scope` y `chat_topic_client_participants`
## 2026-07-05 - CoreChat / actor cliente y portal compartido
- `actions/corechat/_common.php` soporta ya dos actores humanos operativos en mensajes:
  - `user` para staff
  - `client` para portal cliente
- La hidratación de mensajes:
  - resuelve nombre/email/avatar desde `users` o `clients`,
  - asigna `role_label=Cliente` a respuestas de portal,
  - mantiene intacta la ruta existente de mensajes staff.
- Nuevos helpers del dominio:
  - `corechat_client_can_access_topic(...)`
  - `corechat_fetch_topics_for_client(...)`
  - `corechat_fetch_client_topic_payload(...)`
  - `corechat_post_client_message(...)`
- `portal.php` usa esos helpers para no mezclar autenticación staff y cliente en `router.php`.
- Criterio de producto actual:
  - el portal cliente solo ve topics explícitamente compartidos,
  - no ve el resto del canal ni puede crear channels/topics desde el portal.

## 2026-07-05 - Ticket nuevo como playbook madre
- La ingestión IMAP de tickets emite ya eventos madre al motor:
  - `ticket.created`
  - `ticket.customer_replied`
  - `ticket.status_changed`
- `ticket.created` y `ticket.customer_replied` viajan con contexto suficiente para automatización real:
  - `ticket_message`
  - `ticket_client_email`
  - `ticket_department`
  - `ticket_source`
  - `ticket_priority`
  - `client_id`
  - `created_by_user_id`
  - `guest_name`
  - `guest_email`
- Triggers base ya convertidos a playbook madre editable:
  - `Sistema: avisar tarea vencida`
  - `Sistema: recomendar seguimiento de lead inactivo`
  - `Sistema: riesgo de inactividad cliente`
  - `Sistema: triage ticket nuevo`

## 2026-07-05 - Ticket staff replied con seguimiento consciente del estado
- `TriggerEngine` deja de ejecutar escalados diferidos solo con el snapshot original:
  - un paso de `run_escalation` puede pedir rehidratación del ticket real antes de actuar
  - también puede declararse condicionado al estado vigente del ticket
- Convención actual usada por los playbooks base:
  - `_refresh_entity: ticket`
  - `_only_if_ticket_status_in: [...]`
  - `_skip_if_ticket_status_in: [...]`
- Esto permite que el cron general siga disparando pasos programados, pero sin generar ruido si el humano ya movió el caso.
- Nuevo playbook madre:
  - `Sistema: seguimiento tras respuesta de staff en ticket`
  - evento `ticket.staff_replied`
  - recordatorio a las 24h
  - tarea a las 48h
  - ambos solo si el ticket sigue en `answered_staff`
- `TicketService::reply(...)` alinea el payload `ticket.staff_replied` con el resto del dominio y expone:
  - `created_by_user_id`
  - `ticket_priority`
  - `ticket_department`
  - `ticket_source`
  - `guest_name`
  - `guest_email`

## 2026-07-08 - API mail threads para Hermes
- El dominio IMAP/SMTP del core ya tiene superficie agentica mínima sin exponer credenciales remotas.
- Endpoints nuevos:
  - `GET /api/v1/mail/threads`
  - `GET /api/v1/mail/threads/{id}`
  - `POST /api/v1/mail/threads/{id}/reply`
- Scopes:
  - nuevo contrato semántico:
    - `mailboxes:read`
    - `mailboxes:reply`
  - compatibilidad transitoria:
    - `mailboxes:read` acepta `emails:read`
    - `mailboxes:reply` acepta `emails:send`
- Acciones agenticas nuevas:
  - `list_mail_threads`
  - `read_mail_thread`
  - `reply_mail_thread`
- Comportamiento:
  - la lectura de hilos soporta paginación y filtros por buzón, estado, `needs_reply`, entidad primaria y búsqueda libre.
  - la respuesta sobre hilo toma por defecto el último remitente inbound válido, reutiliza el asunto del thread y conserva cabeceras de threading.
  - el saliente sigue pasando por `OutboundEmailService`, por lo que queda trazado en:
    - `outbound_email_logs`
    - `email_messages`
    - `email_threads`

## 2026-07-08 - Gestión operativa de hilos
- Se añade capa de mutación sobre `mail threads` para no dejar la bandeja agentica en solo lectura.
- Endpoints nuevos:
  - `POST /api/v1/mail/threads/{id}/assign`
  - `POST /api/v1/mail/threads/{id}/link`
  - `POST /api/v1/mail/threads/{id}/convert-to-ticket`
- Servicio core:
  - `src/Mail/MailThreadMutationService.php`
- Acciones agenticas nuevas:
  - `assign_mail_thread`
  - `link_mail_thread_to_entity`
  - `convert_mail_thread_to_ticket`
- Reglas actuales:
  - `assign` acepta `user_id = 0` para liberar asignación.
  - `link` valida existencia real de la entidad antes de marcarla como primaria.
  - `convert-to-ticket`:
    - usa el último mensaje inbound útil como base del caso,
    - aplica `imap_ticket_department` / `imap_ticket_priority` como defaults si no se envían overrides,
    - crea el ticket mediante `TicketService::createFromMailboxThread(...)`,
    - deja el hilo relinkado a `ticket`.

## 2026-07-08 - Draft IA con aprobación obligatoria
- Se añade fase guardrail para respuestas externas: la IA puede redactar, pero no enviar.
- Endpoint nuevo:
  - `POST /api/v1/mail/threads/{id}/draft-reply`
- Servicio core:
  - `src/Mail/MailReplyDraftService.php`
- Acción agentica:
  - `draft_mail_reply`
- Comportamiento:
  - reutiliza `AIEngine` y el provider configurado del core.
  - consume:
    - detalle del hilo,
    - destinatario inbound,
    - entidad principal enlazada,
    - últimas intervenciones,
    - instrucciones de tono/objetivo.
  - devuelve siempre:
    - `needs_human_review = true`
    - `approval_required = true`
    - `approval_mode = human`
- Estado funcional:
  - el agente ya puede preparar la respuesta óptima sin tocar SMTP todavía.
  - el envío sigue pasando por `POST /api/v1/mail/threads/{id}/reply` y debe dispararse solo tras revisión humana.

## 2026-07-08 - UI de revisión y envío sobre el draft IA
- `Configuración > Correo > Dashboard` deja de ser solo una consola de observabilidad y pasa a resolver también el tramo humano del reply.
- El slideover de hilo (`views/partials/mail_thread_slideover.php`) incorpora:
  - generación de borrador IA desde UI,
  - revisión del asunto propuesto,
  - precarga del cuerpo sugerido,
  - bloque de contexto compacto con:
    - `summary_short`
    - `rationale`
    - `risk_flags`
  - edición manual + envío posterior desde el mismo panel.
- Router interno:
  - `action=mail_thread_draft` genera el draft y devuelve el mismo slideover rehidratado.
  - `action=mail_thread_reply` acepta `reply_subject` y `reply_body`.
- Resultado operativo:
  - Hermes puede sugerir la respuesta.
  - el staff valida/edita.
  - el CRM sigue siendo quien envía y registra el reply final en `email_messages` / `email_threads`.

## 2026-07-08 - Correo operativo visible en cliente y prospecto
- El dominio de `mail threads` empieza a consumirse desde vistas CRM reales, no solo desde Configuración.
- Nueva pieza reutilizable:
  - `views/partials/entity_mail_threads_panel.php`
  - lista hilos enlazados a una entidad
  - abre slideover con conversación completa
  - reutiliza draft IA + reply manual
- Cliente:
  - `views/partials/clientes/detalle.php` añade pestaña `Correos`
  - permisos:
    - lectura con `clientes.ver`
    - reply/draft con `clientes.editar`
- Prospecto:
  - `views/prospectos.php` añade bloque `Correos del prospecto` en la ficha detallada
  - permisos:
    - lectura con `prospectos.ver`
    - reply/draft con `prospectos.editar`
- Router:
  - se extraen fragmentos reutilizables:
    - `actions/mail/thread_detail_fragment.php`
    - `actions/mail/thread_draft_fragment.php`
    - `actions/mail/thread_reply_fragment.php`
  - `mail_thread_slideover.php` acepta `mailThreadActionBase` para desacoplar la UI de `Configuración > Correo`
- Implicación:
  - el core ya tiene un primer consumo transversal del correo operativo sobre entidades CRM.
  - siguiente evolución lógica:
    - enlazado más fino con documentos,
    - uso desde tickets,
    - bandeja unificada fuera de configuración.

## 2026-07-08 - Bandeja core de correo
- Se incorpora una vista operativa nueva:
  - `admin.php?view=correo`
- Objetivo:
  - sacar el dominio de correo de `Configuración > Correo` y darle una superficie diaria propia dentro del CRM.
- Capacidades:
  - KPIs de hilos,
  - filtros por buzón / estado / entidad / pendiente de respuesta / búsqueda,
  - tabla paginada de conversaciones,
  - apertura del hilo en slideover,
  - borrador IA + reply manual desde ese slideover,
  - sincronización IMAP manual,
  - histórico corto de sincronizaciones.
- Navegación:
  - `views/sidebar_menu.php` añade acceso `Correo`.
- Reutilización:
  - `actions/mail/sync_now_action.php` centraliza el disparo manual del sync IMAP.
  - `actions/mail/thread_detail_fragment.php`
  - `actions/mail/thread_draft_fragment.php`
  - `actions/mail/thread_reply_fragment.php`
- Resultado:
  - el core ya tiene una bandeja mínima real sobre la que Hermes y staff pueden trabajar sin pasar por los ajustes técnicos.

## 2026-07-08 - API de correo por mensaje
- La capa `mail` deja de ser exclusivamente thread-centric y añade operación por `message_id`.
- Nuevos endpoints:
  - `GET /api/v1/mail/messages/{id}`
  - `POST /api/v1/mail/messages/{id}/link`
  - `POST /api/v1/mail/messages/{id}/convert-to-ticket`
- `MailMonitoringService` incorpora `getMessageDetail()`:
  - devuelve el mensaje normalizado,
  - el hilo asociado,
  - y los `email_entity_links` de ese correo.
- `MailThreadMutationService` incorpora:
  - `linkMessageToEntity()`
  - `convertMessageToTicket()`
- Reglas prácticas:
  - un mensaje puede enlazarse sin reescribir necesariamente la entidad principal del hilo,
  - pero si el hilo aún no tiene entidad principal, o si se envía `set_primary=true`, el enlace del mensaje puede promoverse al hilo.
- Capa agentica:
  - nuevas acciones registradas:
    - `read_mail_message`
    - `link_mail_message_to_entity`
    - `convert_mail_message_to_ticket`
  - los perfiles y manifest ya las anuncian con scopes:
    - `mailboxes:read`
    - `mailboxes:manage`
    - `tickets:write` cuando aplica
- Implicación:
  - Hermes ya puede trabajar sobre piezas concretas de una conversación sin tener que mutar siempre el hilo entero.

## 2026-07-08 - Auditoría de aprobación humana en replies IA
- El flujo `draft IA -> revisión staff -> envío` ya deja traza persistente dentro del dominio `mail`.
- Decisión técnica:
  - no se añaden columnas nuevas todavía;
  - la auditoría se conserva en `email_messages.headers_json` bajo `_crm.approval`;
  - las cabeceras SMTP externas siguen limpias y solo contienen lo necesario para threading.
- Metadato almacenado:
  - `required`
  - `mode`
  - `approved_by_user_id`
  - `approved_by_label`
  - `approved_at`
  - `draft_generated_by`
  - `draft_provider`
  - `draft_model`
  - `draft_summary_short`
  - `draft_rationale`
  - `draft_review_note`
  - `risk_flags`
- Superficie operativa:
  - el slideover de hilo inyecta hidden fields del draft cuando el operador envía la respuesta;
  - los mensajes outbound enseñan badges compactos de aprobación y origen IA;
  - `MailMonitoringService` expone `approval` tanto en listado de mensajes del hilo como en lectura individual por `message_id`.
- Motivo:
  - permite a Hermes y al staff auditar decisiones humanas sin abrir un subsistema de compliance separado;
  - evita acoplar el primer MVP a migraciones adicionales de schema.

## 2026-07-08 - Adjuntos base en el dominio mail
- El dominio `mail` ya incorpora `email_attachments` como capa propia, separada de `core_media`.
- Decisión técnica:
  - se reutiliza `StorageManager` para el guardado físico;
  - no se reutiliza `MediaLibrary` como modelo principal porque exige `uploaded_by > 0` y el caso IMAP inbound nace como evento de sistema.
- Cobertura actual:
  - persistencia de adjuntos inbound desde IMAP;
  - persistencia de adjuntos outbound cuando el envío ya llega con `attachments`;
  - lectura de adjuntos en:
    - `getThreadMessages()`
    - `getMessageDetail()`
    - `GET /mail/attachments/{id}`
  - descarga segura interna vía `actions/mail/download_attachment.php`.
- Guardrails iniciales:
  - límite conservador de tamaño por adjunto;
  - máximo de adjuntos por mensaje;
  - bloqueo de extensiones ejecutables comunes;
  - resolución de lectura vía storage driver.
- Lo que aún falta dentro de este bloque:
  - política definitiva de lectura/anexado para Hermes;
  - mejor tratamiento de inline assets frente a adjuntos normales;
  - pruebas de compatibilidad con clientes de correo reales.

## 2026-07-08 - Composer manual con adjuntos en replies
- El slideover de hilo ya soporta `multipart/form-data` en la respuesta manual.
- Restricciones iniciales:
  - hasta 5 adjuntos;
  - hasta 15 MB por archivo;
  - bloqueo de extensiones ejecutables frecuentes.
- Comportamiento:
  - el archivo se usa para el envío SMTP;
  - después se persiste también dentro del dominio `email_attachments`;
  - el reply sigue quedando unido al hilo y visible en futuras lecturas.

## 2026-07-06 - Owner automático en tickets IMAP
- La ingestión IMAP ya no depende de que exista un owner previo manual para alimentar automatizaciones.
- `src/Mail/imap_ticket_ingest.php` resuelve `created_by_user_id` en tickets nuevos usando heurística CRM-first:
  - reglas explícitas de routing IMAP
  - último owner activo de tickets del mismo cliente
  - última interacción del cliente
  - última tarea del cliente
  - última nota del cliente
  - fallback explícito `imap_default_owner_user_id`
- Si un correo reabre un ticket existente sin owner, la ingesta puede rellenar `created_by_user_id` antes de emitir `ticket.customer_replied`.
- La configuración general expone ya ese fallback:
  - sección `IMAP → Tickets`
  - campo `Responsable IMAP por defecto`
  - pensado solo como red de seguridad cuando el histórico no permite inferencia
- La misma sección expone además `Reglas de responsable IMAP (JSON)`:
  - array ordenado, primer match gana
  - campos soportados:
    - `owner_user_id`
    - `department`
    - `from_email`
    - `from_domain`
    - `subject_contains`
    - `client_id`
  - propósito:
    - enrutar soporte/facturación/admin sin mover lógica a código
    - mantener editable el ownership desde la superficie de configuración
- Persistencia operativa:
  - `mod_tickets.owner_assignment_source`
  - `mod_tickets.owner_assignment_note`
- UI:
  - `views/tickets_view.php` enseña responsable y motivo de asignación cuando el ticket nació o fue reparado por IMAP
  - `views/tickets.php` replica esa trazabilidad en la bandeja con chips compactos bajo el asunto para evitar abrir el detalle solo para entender el routing

## Política de widgets GridStack

- `CoreDashboardGrid` es el runtime de todos los dashboards editables, incluidos módulos externos.
- El Dashboard CRM principal usa `mountSelection()`: CSS ordena y encaja sus
  bloques; los KPI usan una rejilla uniforme y los paneles de altura variable
  fluyen en columnas independientes para que un gráfico alto no deje un hueco
  bajo su vecino. Personalización sólo quita o añade y persiste `visible` en
  `core_layouts`. No carga GridStack ni oculta el canvas durante el arranque.
- El primer pintado usa una composición adaptable y compacta antes de cargar la preferencia remota; evita un canvas vacío o saltos visuales.
- `Reorganizar todo` empaqueta widgets sin huecos y puede estirar filas compatibles. El ajuste manual se preserva y no se refluye de forma destructiva.
- Los widgets con gráficos se remontan y redimensionan tras moverlos. Las gráficas nuevas usan ECharts declarativo.
- El detalle operativo y la guía de integración viven en `docs/DASHBOARD_GRIDSTACK_CONTRACT.md`.

## Sidebar ClickUp compacto persistente
- El sidebar ClickUp de escritorio no se expande con el puntero: usa un control explícito en su cabecera para alternar entre `52px` y `172px`.
- La preferencia vive en `localStorage` bajo `crm_sidebar_clickup_expanded_v2`, por navegador y usuario de dispositivo; navegar mediante HTMX no altera su estado.
- Logo, navegación, acceso a `Más` y perfil comparten una retícula compacta de `36px`; los temas pueden cambiar su apariencia, pero no deben volver a introducir geometrías de hover incompatibles.
- El drawer móvil conserva su comportamiento independiente.

## Facturación: borradores, logo y PDF
- `views/partials/gestion_facturacion.php` consolida la línea activa antes de que HTMX serialice el formulario; guardar un borrador ya no depende de pulsar primero “Añadir a la vista previa”.
- La descripción comercial toma el primer concepto válido como fallback y la validación exige una línea con descripción e importe positivo.
- `src/Billing/DocumentContext.php` entrega una URL de logo para la vista y una versión embebida para PDF. Usa el logo comercial configurado (`uploads/business`) y cae al SVG corporativo `assets/logo.svg` si no existe uno.
- El control de descarga de los borradores genera PDF A4 real mediante `App\Pdf\PdfRenderer`; se conserva la ruta imprimible HTML sin `format=pdf` para integraciones internas.
- El compositor fiscal reduce el espacio vacío del encabezado, el ancho mínimo del editor y el tamaño del marco de vista previa para mejorar la densidad en escritorio.
- El resumen de cliente se sitúa en la barra de la vista previa junto al estado fiscal; el compositor no duplica el título del hero ni reserva una cabecera vacía.

## Plantillas documentales corporativas
- `src/Billing/DocumentTemplateCatalog.php` es el catálogo común y versionado de presentación documental. La base inicial `forge_classic_v1` replica el patrón corporativo A4 de logo/contacto, acento, bloques empresa/cliente, líneas, totales y pie bancario.
- La plantilla es una decisión corporativa gestionada solo desde configuración con permiso `configuracion_pagos.gestionar`; no existe preferencia privada por usuario.
- Cada borrador fiscal conserva `template_snapshot` dentro de su `payload_json`, incluidos tokens, logo embebido, empresa, banco y pie. Los cambios de configuración afectan solo a documentos posteriores.
- `document_export.php?type=billing|budget|expense&id={id}` sirve el PDF con sesión staff y permiso del dominio. Las tres bandejas lo usan como salida única; no emplean jsPDF para el documento final.
- Presupuestos y Gastos guardan `template_snapshot_json` al crearse, tanto en la UI como por sus servicios compartidos. El exportador lo prioriza para preservar documentos históricos.
- El renderer resuelve `accent`, `accent_strong`, `ink`, `muted`, `line` y `watermark` desde los tokens de la instantánea; nuevas plantillas solo declaran tokens y no duplican HTML/CSS.

## Agenda: superficies operativas separadas
- `views/booking_panel.php` separa la navegación de Agenda, la barra de controles y la tabla con su paginador en tarjetas independientes, igual que el patrón operativo de Tareas.
- El formulario de filtros oculto usa `display: contents`; no conserva borde ni relleno cuando el panel de filtros está cerrado.
- Impacto:
  - la Agenda no deja una franja vacía antes de las herramientas ni mezcla visualmente controles, tabla y paginación.

## Dashboard fiscal Theme V2
- El dashboard de Facturación declara el mismo `#dashboard-layout`, `data-ds-component="dashboard-layout"`, `data-layout-item` y tipos de widget que el panel principal.
- No usa una capa visual propia: cada tema V2 aplica directamente su receta de fondo, borde, radio, sombra y densidad.
- Los KPI y donuts fiscales reducen su altura y separación para mantener densidad de escritorio comparable a Gestión.
- Facturación usa el scope persistente `billing_dashboard_v1` y el canvas `billing-dashboard-layout`; su editor no comparte plantillas ni orden con el Panel.

## Prospectos: contrato Theme V2
- Cada bloque del dashboard de Prospectos declara `data-ds-widget-kind` (`kpi`, `chart`, `health` o `list`) para recibir la receta correspondiente del tema activo.
- `pros-card` usa únicamente tokens de superficie, borde, radio, contenido y sombra; sus valores visuales anteriores quedan solo como fallback sin Theme V2.
- La receta Atlas se resuelve ahora mediante el contrato de dashboard y no depende del identificador del canvas del Panel.

## Fundacion CoreList v1
- `src/UI/List/` contiene objetos de definicion y render de listas sin conocimiento de SQL, permisos, URLs ni reglas de negocio.
- `assets/js/core-list.js` se monta una sola vez, restaura columnas declaradas por `localStorage` y reacciona a fragmentos `htmx:afterSwap` sin listeners por vista.
- El shell carga el runtime, que permanece inerte mientras una vista no declare `data-core-list`.
- La especificación completa vive en `.voktty/architecture/CONTRATO_CORE_LIST.md`; Tickets es el piloto y el auditor `--ui-contract` es el baseline previo obligatorio.

## Presupuestos: listado operativo
- Los KPIs de presupuestos pertenecen exclusivamente al dashboard de Gestion; el listado no duplica conteos, importes ni sus calculos.
- La vista por defecto prioriza `ID`, titulo, cliente/prospecto, estado, total, fecha y acciones. Creador, documento y chat siguen disponibles desde `Columnas`.
- `Restablecer vista` recupera esa configuracion compacta para evitar reintroducir columnas secundarias y compresion horizontal.

## Facturacion: listado operativo
- El listado fiscal no replica KPIs del dashboard de Facturacion; concentra filtros, orden, columnas, documentos y acciones de emision.
- Facturacion adopta CoreList v2 completo: la búsqueda persistente por serie, número o cliente, los filtros documental/fiscal, el orden y la paginación se resuelven en servidor sobre el conjunto completo antes de renderizar la página.
- El compositor posee el chrome y conserva abierto el popover durante filtros vivos; vista previa, PDF y acciones de borrador/AEAT siguen bajo ownership fiscal del dominio.
- Las siete columnas fiscales quedan visibles por defecto porque el estado AEAT es informacion operativa, no decorativa.
- Facturación no declara selección ni acciones masivas: emitir, remitir, rectificar, anular o revertir documentos requiere una capacidad fiscal de lote explícita y autorizada que hoy no existe.

## Clientes: contrato de listado
- La lista de clientes usa CoreList para el popover de filtros y el panel de columnas, con cierre reutilizable al clicar fuera.
- Sus filtros de integridad, etiquetas, seleccion masiva y preferencias persistentes siguen siendo responsabilidad del dominio Clientes.

## Prospectos: contrato de listado
- La lista de Prospectos usa el mismo `core_table_filters_popover.php` que Clientes; no debe volver a renderizar un panel de filtros separado para sus filtros operativos.
- Tipo, estado, etiqueta y vínculos se aplican mediante acciones HTMX inmediatas que conservan el resto de parámetros del listado; los filtros de fechas heredados siguen siendo compatibles aunque no formen parte del menú compacto.
- El estado activo se representa con chips eliminables y `Limpiar filtros` elimina sólo los parámetros `f_*`, conservando la búsqueda; SQL, permisos, acciones y persistencia permanecen bajo ownership de Prospectos.

## Formularios: contrato de listado
- Gestionar formularios y Formularios recibidos declaran paneles y columnas CoreList.
- CoreList soporta temporalmente las marcas historicas `data-grid-col` dentro de una raiz declarada, evitando reescrituras masivas de celdas de dominio.

## Agenda, conocimiento y pizarras: contrato de listado
- Agenda y la lista de libros de Conocimiento declaran paneles y columnas CoreList sin sustituir sus filtros, paginación ni acciones de dominio.
- Pizarras separa `modo=dashboard` y `modo=lista`: el dashboard concentra métricas y layout editable; el listado concentra filtros, columnas y acciones sobre tableros.
- El listado de Pizarras adopta CoreList v2 completo: búsqueda persistente por título, cliente o lead; filtros vivos CoreSelect de Cliente y Lead; orden whitelist, columnas y paginación de servidor. Las filas conservan edición, clonación, metadatos, enlaces públicos y borrado bajo ownership del dominio, sin acciones masivas.
- El acceso principal del sidebar ClickUp abre el dashboard de Pizarras; el flyout y los heroes conectan explícitamente dashboard, listado y editor.

## Carga diferida de primitives de formulario
- `assets/js/core-asset-loader.js` centraliza la descarga deduplicada de scripts y estilos opcionales del shell.
- `CoreFilePond`, `CoreSelect`, `CoreDatepicker` y `CoreMask` permanecen disponibles globalmente; sólo solicitan FilePond, Flatpickr o IMask cuando el documento o un fragmento HTMX contiene el selector declarativo correspondiente. CoreSelect no carga un vendor de select.
- La shell deja de cargar esos proveedores y sus estilos de forma incondicional; el contrato visible de `data-core-filepond`, `data-core-select`, `data-core-datepicker` y `data-core-mask` no cambia.

## Carga diferida de gráficas
- `assets/js/core-echarts.js` observa los nodos `data-crm-chart="echarts"` y solicita Apache ECharts cuando el primer gráfico se aproxima a `180px` del viewport.
- Al cargarse, monta el scope HTMX correspondiente completo para conservar el comportamiento de dashboards, resize y remounts sin solicitudes duplicadas.
- Si el navegador no soporta `IntersectionObserver`, mantiene la carga inmediata anterior como fallback funcional.

## Carga diferida de layouts GridStack
- GridStack solo se solicita desde la Intranet cuando existe el tablero y desde Notas en modo `cuadricula`.
- `CRMAssetLoader` resuelve sus estilos y script antes de que cada vista inicialice el grid; los demás dashboards y listas no reciben esa dependencia.

## Carga diferida del editor enriquecido
- `CoreRichEditor.createEditor()` solicita EditorJS y sus plugins locales solo cuando un usuario abre una superficie de edición enriquecida.
- Las vistas siguen usando el mismo contrato asíncrono y la shell deja de descargar el editor, encabezados, listas, checklist, cita y herramientas inline en cada navegación.

## Animación y celebración bajo demanda
- `CoreMotion` pide Motion únicamente al necesitar una animación de revelado o interacción; respeta la preferencia de movimiento reducido existente.
- `CoreConfetti` solicita canvas-confetti solo tras una celebración de negocio o un marcador HTMX, sin cambiar sus eventos públicos.

## Sidebar ClickUp cacheado

- Los datos enriquecidos de flyouts se cachean por grupo 15 segundos a través de `app_cache()`; funciona con Redis y conserva el fallback de archivos.
- Tickets sin leer se calcula por usuario y queda excluido del payload cacheado.

## Geo bajo demanda

- `CRMAssetLoader.load('geo')` resuelve CSS de Leaflet, Leaflet y `CoreGeoMap` en orden y deduplica la primera solicitud.
- Los mapas de Inmobiliaria y Partes deben invocar el loader antes de usar `window.L` o `window.CoreGeoMap`; estos assets no pertenecen a la shell.
- `CRMAssetLoader.load('three')` resuelve el adaptador `CoreThree`; `await window.CoreThree.load()` carga el runtime ESM local y `OrbitControls`/`GLTFLoader` desde `assets/vendor/three/`. Los módulos consumen esta frontera y no distribuyen copias de Three.js.

## Contrato vigente de assets diferibles

- La shell no declara FilePond, Flatpickr, IMask, ECharts, GridStack, EditorJS, Motion, canvas-confetti, Geo/Leaflet ni Three.js. Sus nombres de loader son, respectivamente: `filepond`, `flatpickr`, `imask`, `echarts`, `gridstack`, `editorjs`, `motion`, `confetti`, `geo` y `three`.
- Los wrappers `CoreFilePond`, `CoreSelect`, `CoreDatepicker`, `CoreMask`, `CoreRichEditor`, `CRMECharts`, `CoreMotion` y `CoreConfetti` resuelven sus dependencias internamente. `CoreThree.load()` es la frontera para escenas 3D especializadas. Una integración raw debe esperar `CRMAssetLoader.load(nombre)`.
- Tagify y Lucide continúan globales por compatibilidad. ApexCharts es legado en retirada y no debe aparecer en código nuevo; su eliminación exige migrar primero los consumidores existentes a ECharts y actualizar la matriz pública de módulos.

## Estadísticas de Dashboard cacheadas

- `actions/dashboard/stats.php` comprueba `dashboard:stats:v3` antes de ejecutar agregaciones y recorridos de tablas; guarda el mismo payload durante 15 segundos cuando `app_cache()` está disponible. Además de `upcoming_tasks`, expone `recent_tasks`: cola corta de tareas abiertas ordenada por urgencia (vencidas, hoy, próximas y sin fecha).
- El contrato es común para Dashboard staff y `DashboardResource`. Una caída de caché no altera la respuesta: se calcula directamente.

## Índice de auditoría para Dashboard

- Las migraciones MySQL/SQLite `20260719_000122_add_dashboard_audit_index.sql` añaden `idx_core_audit_resource_event_created (resource_type, event_name, created_at)`.
- Cubre la consulta de timeline de prospectos para tiempo de primera respuesta; las migraciones son idempotentes y no cambian el contrato funcional.

## Dashboard en frío

- `dashboard_table_exists()` mantiene una memoización por petición para no repetir consultas de metadatos cuando varios widgets necesitan verificar la misma tabla.

## Renderer de gráficas de Dashboard

- Las gráficas de Dashboard se montan con `CRMECharts`/ECharts. No se debe introducir ApexCharts como alternativa de renderer.
- ApexCharts queda pendiente de retirada controlada del core y de los módulos que lo declaren.
- Las visualizaciones añadidas a dashboards deben consumir agregados de servidor y declararse con `data-crm-chart="echarts"`; el runtime las carga al aproximarse al viewport, no en la shell global.
- El Panel expone `lead_evolution` (leads creados y conversiones registradas por semana, 12 semanas) desde `actions/dashboard/stats.php`; comparte la caché corta `dashboard:stats:v2` con el resto de KPIs.
- Tickets expone `antiguedad_abiertos` con cuatro rangos agregados (`<24h`, `2–3d`, `4–7d`, `>7d`) sin transferir los tickets al navegador para calcularlos.
- Gestión expone `evolucion_importe`: propuestas y presupuestos creados por mes durante los últimos doce meses, agrupados por tenant en SQL y con estado vacío explícito.
- `job_monitor_snapshots` admite contratos histórico y actual: el agregado de salud detecta las columnas disponibles y adapta `status/errors/processed/backlog` a `failed_jobs/processed_jobs_cycle/pending_jobs` sin romper el Dashboard.

## CoreList: chrome reutilizable de tabla
- `ListSurface` formaliza la identidad de una tabla, versión del contrato, preferencias y atributos de raíz, panel y columna para core y módulos externos.
- Los partials `core_table_toolbar.php` y `core_table_footer.php` admiten ID, atributos de contrato y regiones semánticas; siguen siendo compatibles con sus invocaciones previas.
- Facturación conserva el piloto histórico de composición parcial; Pizarras ya delega el chrome completo en CoreList v2 sin acoplar sus acciones de dominio al core.
- `core_table.php` compone tabla responsive, encabezados marcados y estado vacío; los módulos aportan únicamente filas seguras y reglas de dominio.
- `core_list_header.php` ofrece contexto compacto, metadatos y CTA de una bandeja sin duplicar el hero del módulo.
- `ListAction` admite variantes e iconos Lucide opcionales, generando botones accesibles y agrupados para las tablas declarativas nuevas.

## Gastos dentro de Gestión
- `core_expenses` es la fuente de gastos operativos por tenant. Solo existe mediante las migraciones centrales `20260718_000120_add_core_expenses.sql` para MySQL y SQLite.
- Cada registro conserva concepto, fecha, importe, moneda, categoría libre, etiquetas JSON, notas y una relación exclusiva opcional con cliente o prospecto.
- La sección `admin.php?view=gestion&section=gastos` contiene un dashboard compacto y una bandeja `CoreList`; el CRUD se resuelve en `router.php` mediante `gastos.ver`, `gastos.crear`, `gastos.editar` y `gastos.eliminar`.
- La bandeja de Gastos adopta CoreList v2 completo: el buscador persistente consulta concepto, descripción, categoría, etiquetas y entidad relacionada; categoría, relación, etiqueta y rango de fechas se filtran en servidor antes de ordenar y paginar. El parámetro histórico `expense_linked=1` de los KPI se normaliza visualmente como `Con relación` sin cambiar el enlace del dashboard.
- Las etiquetas de cada fila navegan como filtros vivos conservando el resto del estado CoreList. No se declara selección ni acción masiva porque Gastos todavía no expone una mutación de lote transaccional y autorizada.
- `gastos` es una vista de permisos hija, no una ruta principal: el sidebar la abre como sección de Gestión para no duplicar navegación.
- El dashboard de Gastos usa `gastos_dashboard` con `CoreDashboardGrid`; su composición es editable y no comparte preferencias con Facturación.
- `CoreSelect` admite el motor PineUI para catálogos extensos y `CoreDatepicker` admite `data-core-datepicker-append-to`, para que el selector buscable y los calendarios mantengan su capa dentro de un diálogo nativo.

## Compositor rápido de documentos
- Presupuestos inicia por sus líneas comerciales; cliente/prospecto es opcional, buscable y exclusivo. Los metadatos no operativos se agrupan en `Opciones` y la vista previa se abre bajo demanda.
- Facturación conserva su motor fiscal, cálculo y documento final, pero su previsualización deja de ocupar espacio permanente: se invoca desde el editor cuando se necesita revisar el resultado.
- Gastos permite alta por lote mediante líneas de concepto, categoría, importe y moneda con fecha, relación y etiquetas compartidas. La edición individual se conserva para ajustes posteriores.
- El chrome de Presupuestos es la referencia visual de los tres compositores: cabecera clara, acciones `Opciones` y `Vista previa`, contexto compacto y líneas como superficie principal. Facturación solo conserva en `Vista previa` su plantilla fiscal renderizada; Gastos muestra un resumen operativo.
- En Facturación el compositor visible es una capa rápida sincronizada con los campos fiscales de dominio existentes: permite refactorizar el layout sin duplicar numeración, cálculos, render de PDF ni validaciones.
- La capa de factura tiene su propio editor de líneas múltiple y reemplaza completamente la superficie visible heredada; el adaptador interno recibe las líneas antes de guardar o previsualizar.
- El contexto de alta de Presupuestos usa una rejilla CSS explícita para cliente, prospecto y validez; sus controles CoreSelect/CoreDatepicker se montan al abrir el modal para funcionar también cuando nace oculto.
- Facturación aplica el mismo CoreSelect para el cliente y CoreDatepicker para fechas. La vista previa se comporta como modal: cierre explícito o clic fuera del documento.
- El compositor de factura abre con una única línea no vacía; Enter desde el concepto añade y enfoca la siguiente. Sus accesos rápidos de fecha son compactos y no muestran control de limpiar residual.
- El montaje del compositor está protegido por `data-billing-new-document-mounted` para que una carga HTMX repetida no duplique las líneas ni listeners.
- Las Opciones de factura usan el mismo estado Alpine local que Presupuestos. Cada input de concepto vincula su propio `Enter` para añadir y enfocar una línea nueva.
- El alta por lote de Gastos usa placeholders PDO distintos para autor de creación y actualización, compatible con prepares nativos. Sus conceptos añaden línea con Enter y mantienen el foco.
- El compositor de Gastos usa estado Alpine local: `Opciones` despliega contexto sin listener delegado y `Vista previa` se presenta sobre el propio diálogo como una capa modal, con cierre explícito, Escape y clic fuera.
- Las categorías de Gastos se administran desde el botón `Categorías` con el mismo patrón de gestión de Etiquetas de Tareas: alta rápida, listado editable y borrado individual antes de guardar. Se almacenan por espacio de trabajo en `settings` (`gastos_categories_v1_group_{id}`); las históricas no se reescriben. Las etiquetas de la tabla son filtros clicables y el dashboard incorpora donut por categoría y evolución de 14 días mediante Apache ECharts.
## Actualizacion 2026-07-26 - pricing oficial de modulos gobernado por Control Plane
- Los manifests de `modules/` dejan de ser fuente de verdad para precios oficiales.
- La build exporta solo metadatos tecnicos de los modulos permitidos por `.allowmodules`.
- El Control Plane sincroniza esos metadatos en `official_module_catalog` y desde ahi administra:
  - activacion comercial,
  - tipo de cobro,
  - importe,
  - moneda,
  - canales de venta.
- Stripe recibe precios publicados desde Control Plane; no desde los manifests del modulo.

## Automatizaciones: idempotencia de tareas diferidas (2026-08-02)

- `run_escalation` se ejecuta sobre una cola at-least-once: todo `create_task` automático debe conservar una identidad lógica estable o declararla explícitamente mediante `source_type/source_id`.
- `TriggerEngine` reserva esa identidad en `automation_task_dispatches` con clave única antes de insertar la tarea. Un reintento, un segundo worker o un cron duplicado devuelve `no_op` y no crea otra tarea.
- Las identidades derivadas vigentes son `automation_task_overdue`, `automation_ticket_followup`, `automation_client_inactivity` y `automation_prospect_inactivity`; las identidades específicas antiguas de ticket se conservan solo para localizar históricos.
- `ReminderCron` deduplica por `(reminder_scope, entity_id, window_key)` y sigue siendo el productor de recordatorios periódicos; la protección de `create_task` evita que un recordatorio o escalado se convierta en una cadena de tareas duplicadas.

## Automatizaciones: un seguimiento por caso (2026-08-05)

- `prospect.inactive_72h`, `on_client_inactivity_risk` y `on_prospect_inactivity_risk` conservan una identidad estable por entidad; el nivel de días no crea otra tarea del mismo caso.
- `ticket.created`, `ticket.customer_replied` y `ticket.staff_replied` comparten `automation_ticket_followup/{ticket_id}` mientras el caso del ticket siga abierto; una respuesta no abre una tarea por cada `ticket_message_id`.
- `create_task` acepta `existing_task_policy=escalate`. Si encuentra una tarea automática abierta con el mismo `source_type/source_id`, conserva el ID, aplica la prioridad máxima, puede reprogramar `due_at` mediante `escalation_due_minutes` y registra `automation_last_escalation_key` para que un reintento at-least-once no repita el escalado.
- Una tarea automática completada no se recrea por el mismo origen. Un nuevo ciclo de negocio debe emitir una identidad de origen distinta.
- `escalate_task` actúa sobre la tarea original, comprueba el estado vigente y evita que el trigger de vencimiento cree una tarea hija que vuelva a entrar en el mismo cron.
- `bin/audit_automated_task_duplicates.php` genera un informe JSON de solo lectura para clasificar duplicados abiertos por origen o por título/entidad legacy. La limpieza requiere revisión y aprobación; no se ejecuta desde el cron.

## Automatizaciones: identidad transversal de efectos (2026-08-05)

- Los productores automáticos de módulos deben declarar una clave estable por efecto lógico: `core_notes.automation_key` para notas, `core_calendar_events.automation_key` para eventos y `notifications.idempotency_key` para campana.
- `jobs.idempotency_key` evita que dos workers o dos ejecuciones del mismo disparador encolen el mismo trabajo. La semántica de la cola sigue siendo at-least-once para fallos durante la ejecución, por lo que el handler también debe ser idempotente.
- El cron de hitos deduplica por `event/entity/event_type/fecha_del_hito`, no por el día en que se ejecuta. Un vencimiento que permanece abierto notifica y escala una vez por hito; no crea una tarea nueva cada día.
- Los eventos creados por `ModuleAutomationService` y `CalendarService` aceptan `automation_key`; una repetición devuelve el ID existente o actualiza el efecto modular, sin emitir una segunda entidad.
- Las notas externas conservan el upsert por `source_module/source_ref` y además persisten una clave hash única cuando la migración está instalada, cerrando la carrera de inserción entre dos requests.

## Ciclo de vida de usuarios (2026-08-08)

- `actions/usuarios/delete.php` no elimina usuarios directamente: exige un usuario destino existente y delega en `src/Application/Service/UserLifecycleService.php`.
- La transferencia se ejecuta en una única transacción. Se descubren las claves foráneas hacia `users`, se cubren también columnas de autoría sin FK declarada y se fusionan duplicados de asignaciones, preferencias, layouts y membresías antes de cambiar el propietario.
- El primer usuario de los grupos administrativos efectivos queda protegido como administrador principal. El servidor también bloquea que el usuario autenticado se elimine a sí mismo; las restricciones visuales son solo una ayuda adicional.
- La vista de Configuración > Usuarios abre el perfil desde el nombre/avatar. Las acciones de edición y transferencia/eliminación permanecen en el grupo de acciones contextual de la fila.
## 2026-08-09 - Deserialización segura de caché
- `FileCache` y `RedisCache` solo reconstruyen escalares, `null` y arrays escritos por el `serialize()` canónico del core; la lectura usa `allowed_classes=false` y nunca instancia objetos almacenados.
- Un payload corrupto, con datos residuales, sobre de archivo incompleto, expiración inválida, objeto/recurso o profundidad excesiva se interpreta como cache miss y devuelve el default sin warnings visibles.
- El contrato se aplica tanto a `get()` como a `getMultiple()` y conserva los valores booleanos `false`, que no deben confundirse con un fallo de deserialización.
