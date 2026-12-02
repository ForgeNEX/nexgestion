# Documento de Estado Técnico (Snapshot) - NEXGestión

## Actualización 2026-07-21 - Baja y retención fiscal de tenants en Control Plane
- `docker/control_plane/app.py` gobierna ahora la retención posterior a `customer.subscription.deleted` de Stripe:
  - inspecciona el ledger fiscal del tenant desde su base de datos;
  - aplica 90 días si existe actividad fiscal o la comprobación falla, y 30 días si se comprueba ausencia de actividad;
  - detiene el tenant, notifica al partner y al administrador, y deja la purga definitiva en una cola persistente cuando vence el plazo.
- El worker propio del Control Plane ejecuta el barrido de retención configurable y emite un aviso por semana de retención pendiente.
- `docker/control_plane/orchestrator.py::tenant_fiscal_activity_state()` es la comprobación aislada y fail-safe de actividad fiscal; no se toma una ventana corta ante un error de lectura.
- El CRM expone previamente el expediente técnico desde Facturación > Trazabilidad; la recuperación posterior a la suspensión se solicita a soporte antes del vencimiento.

## Actualización 2026-07-23 - Venta directa pública de tenants en Control Plane
- Se separan cuatro canales auditables: alta partner con sus ofertas/descuentos, alta interna de cortesía, invitación comercial directa y formulario público embebible.
- La ruta pública `GET|POST /order` usa solamente catálogo `direct`, congela CRM y módulos antes de Stripe y abre una suscripción con 14 días de prueba por defecto. Al vencer la prueba se cobra CRM mensual y los módulos de pago único entran una sola vez en la primera factura.
- `tenant_invitations.invitation_kind` distingue `partner` de `direct_public`; las solicitudes creadas quedan clasificadas como `direct_invitation_checkout` o `direct_public_checkout`.
- La superficie embebible tiene CSP `frame-ancestors` limitada por `CP_PUBLIC_ORDER_FRAME_ANCESTORS`; por defecto se autorizan `nexgestion.es` y `forgenex.com`, incluidos subdominios. El Checkout de Stripe sale a la ventana superior.
- `docker/control_plane/public_order_iframe.html` contiene el bloque de integración para landings autorizadas.
- Las invitaciones comerciales se envían como correo multipart con HTML, logo PNG, CTA y fallback texto plano. Los formularios de cliente usan `CP_CUSTOMER_TURNSTILE_ENABLED` separado del login y apagado por defecto; el dominio externo se deriva del slug y solo administración/soporte puede gestionar dominios personalizados.

## Actualizacion 2026-07-19 - Configuración de tenant para apps NEXGestion
- `src/Mobile/TenantQrConfig.php` define el contrato versionado de configuración inicial de tenant para las aplicaciones NEXGestion.
- El contrato QR contiene exclusivamente `type=nexgestion.tenant-config`, `version`, `tenant_url` y `tenant_name`; no transporta correo, contraseña, token, sesión ni permisos.
- `views/partials/_tenant_qr.php` concentra el render de QR, copia de URL manual y carga bajo demanda de `CoreQr`; se reutiliza en `login.php`, `portal.php` y `views/apps.php`.
- La app móvil debe guardar `tenant_url` tras el escaneo y mantener su autenticación normal posterior con correo y contraseña; el soporte de autenticación de portal en Flutter queda como fase posterior.

## Actualizacion 2026-07-19 - Sesión móvil de portal cliente
- `api/PortalSession.php` y `api/resources/PortalResource.php` incorporan tokens de portal `prt_` separados de los tokens `stf_` de staff.
- Las rutas `POST /api/v1/portal/auth/login` y `GET /api/v1/portal/auth/me` usan la misma cuenta de portal web, respetan habilitación, cliente persona, throttling y OTP, sin exponer rutas `/staff/*`.
- El bloque móvil inicial de portal incorpora `GET /api/v1/portal/summary`, `/portal/tickets` y `/portal/tickets/{id}`. `PortalResource` deriva el cliente exclusivamente de `PortalSession::requireClient()`; no se permite seleccionar ni sustituir un cliente desde la app.
- El siguiente bloque publica Knowledge readonly bajo `/api/v1/portal/knowledge/pages`: reutiliza `knowledge_fetch_portal_pages` y `knowledge_client_can_access_page`, que ya aplican estado publicado, visibilidad `portal_shared` y grants explícitos por cliente.
- Chat móvil queda bajo `/api/v1/portal/chat/*` y no implementa su propio modelo de permisos: delega acceso/publicación a los helpers CoreChat existentes de participación de cliente. La app solo envía texto plano, que el core transforma en documento de párrafo seguro.
- La lectura documental móvil comienza por presupuestos (`/api/v1/portal/budgets`) porque su ownership es determinista por `client_id`. No se replica todavía la heurística de facturas del `portal.php`; antes debe migrarse a una policy/service común.
- Flutter guarda la audiencia fija (`staff|portal`) por destino; el selector solo aparece al añadir/editar tenant y el login posterior es directo.

## Actualizacion 2026-07-19 - Plantillas documentales corporativas
- `src/Billing/DocumentTemplateCatalog.php` centraliza el catálogo versionado de plantillas PDF; la primera base es `forge_classic_v1`, preparada para añadir variantes de marca sin duplicar renderizadores.
- `BillingDocumentContext` resuelve la plantilla corporativa activa desde `billing_default_template_key`; la opción vive en `Configuración > Facturación` y queda bajo permiso `configuracion_pagos.gestionar`.
- Los borradores de facturación guardan en `billing_invoices.payload_json.template_snapshot` la plantilla, tokens, datos corporativos, logo embebido, datos bancarios y pie usados al crearse; la reimpresión consume esa instantánea y no la configuración actual.
- `src/Billing/DocumentExportService.php` concentra la adaptación de factura, presupuesto y gasto al renderer común; `document_export.php` es el entry point autenticado que genera el PDF A4 sin pasar por el router HTMX.
- La migración `20260719_000122_add_document_template_snapshots` añade `template_snapshot_json` a `core_budgets` y `core_expenses`; las creaciones por UI, REST y conversión comercial congelan ahí la identidad corporativa.

## Actualizacion 2026-07-18 - Cierre operativo CoreList v1
- `tools/refactor-audit/core-list-guard.php --files=...` valida las superficies CoreList antes de integrar cambios: raíz, paneles y marcas de columnas.
- `PROMPTS/docs/UI_CORE_LIST_MODULOS.md` publica la plantilla de adopción segura para módulos externos, sin duplicar runtime ni trasladar reglas de dominio al core.
- `tests/core_list_view_contract_test.php` cubre los cuatro pilotos y el contrato declarativo de montaje HTMX del runtime; Composer expone comandos para render, vistas y guardrail.

## Actualizacion 2026-07-18 - Lote 1 CoreList en Propuestas y Presupuestos
- `views/propuestas_presupuestos.php` delega a CoreList la apertura de filtros/columnas y la visibilidad de columnas de presupuestos.
- El editor financiero, cálculo, PDF, envío, cambios inline de estado y paginación local no se modifican.

## Actualizacion 2026-07-18 - Lote 1 CoreList en Prospectos
- `views/prospectos.php?modo=lista` delega paneles y cinco columnas estructurales a `CoreList` sin mover acciones de etiqueta, filtros de completitud, selección masiva, seguimiento ni detalle.
- La preferencia `prospects_grid_view_v1` permanece en `user_settings` y no se crea persistencia adicional de paneles.

## Actualizacion 2026-07-18 - Lote 1 CoreList en Tareas
- `views/tareas.php?modo=lista` declara `data-core-list="tareas"` y delega al runtime comun la apertura de filtros/columnas y la visibilidad de celdas.
- Mantiene `tasks_grid_view_v1` en servidor para orden/columnas; el panel de filtros usa la clave local nueva `crm_tasks_filters_expanded_v1` para no interpretar al reves el formato legado colapsado.
- Kanban, Plan, edición inline, asignaciones, etiquetas y acciones HTMX no cambian en esta fase.

## Actualizacion 2026-07-18 - Piloto CoreList en Tickets
- `views/tickets.php?modo=lista` adopta `data-core-list="tickets"` para delegar paneles de filtros/columnas y visibilidad de columnas al runtime comun.
- Mantiene sin cambios la consulta, URLs, IDs, acciones por fila, seleccion masiva, etiquetas y preferencia `tickets_grid_view_v1` guardada en servidor.
- `tickets_filters_expanded_v1` pasa a ser una persistencia declarativa del panel CoreList.
- `core_table_filters_panel.php` y `core_table_columns_panel.php` aceptan un mapa escapado de atributos de contrato para evitar HTML crudo en consumidores.

## Actualizacion 2026-07-18 - Fundacion CoreList v1
- `src/UI/List/` incorpora la capa UI reutilizable para listados:
  - `ListDefinition`, `ListColumn`, `ListFilter`, `ListAction` y `CoreListRenderer`.
- `assets/js/core-list.js` es el runtime idempotente de columnas y paneles declarados para fragmentos HTMX.
- `tools/refactor-audit/audit.php --ui-contract --files=...` produce un baseline tecnico por vista antes de una migracion.
- El primer consumidor previsto es `views/tickets.php`; ninguna ruta, accion o query de dominio se mueve en esta fundacion.

## Actualizacion 2026-07-14 - `formularios` migra a capacidad core nativa
- `Formularios` deja de vivir como modulo externo desinstalable y pasa a ser un modulo core nativo con slug propio `formularios`.
- Superficies ya activas:
  - bandeja staff principal `admin.php?view=formularios_submissions`
  - gestion de formularios `admin.php?view=formularios_manage`
  - builder vertical `admin.php?view=formularios_builder&id={id}`
  - endpoint publico `router.php?public_alias=formularios/form&token={token}`
- Modelo tecnico inicial:
  - `mod_forms`
  - `mod_form_versions`
  - `mod_form_public_links`
  - `mod_form_submissions`
  - `mod_form_templates`
- Decision tecnica vigente:
  - el builder es vertical por bloques, no page-builder libre,
  - cada envio guarda `schema_snapshot_json` y `answers_json`,
  - borrar/archivar un formulario no debe romper respuestas historicas,
  - la asociacion por identidad externa se resuelve por email contra `clients.email` y `prospects.email`,
  - la capacidad core expone mounts reales en `client.profile.panels` y `prospect.profile.panels` para mostrar respuestas ya vinculadas.
- Ownership tecnico actual:
  - dominio PHP compartido en `src/Forms/lib.php`
  - vistas staff en `views/formularios/`
  - acciones internas en `actions/formularios/`
  - endpoint publico en `public/formularios_form.php`
  - mounts core en `mounts/formularios_client_panel.php` y `mounts/formularios_prospect_panel.php`
- Alcance real de esta primera pasada:
  - plantillas base editables,
  - publicacion por enlace,
  - recepcion publica de respuestas,
  - vinculacion automatica simple por email,
  - sin archivos ni firma todavia.

## Actualizacion 2026-07-09 - `knowledge` se realinea con shell HTMX y lista core
- La superficie staff de `knowledge` deja de depender de una única vista monolítica para todo el dominio.
- Estructura activa actual:
  - `views/knowledge.php` como shell/orquestador del dominio
  - `views/partials/knowledge/_books_table.php`
  - `views/partials/knowledge/_reader.php`
  - `views/partials/knowledge/_manage.php`
- Comportamiento vigente:
  - `modo=lista` se centra ya en `bibliotecas/libros` como unidad principal de la matriz core,
  - `modo=leer` abre lectura documental real con:
    - índice lateral por `artículo -> página`,
    - contenido central completo,
    - panel contextual derecho,
  - la navegación interna del módulo usa ya cargas HTMX sobre `#main-content` y empuja URL canónica `admin.php?...` en vez de depender de refresh completo.
- Decisión técnica vigente:
  - `biblioteca = libro`,
  - `artículo = índice/capítulo navegable`,
  - `página = documento editable completo`,
  - la gestión técnica de bibliotecas, artículos y páginas queda separada de la lectura principal dentro de parciales específicos.

## Actualizacion 2026-07-09 - `knowledge` cambia a workspace documental
- La entrada principal `admin.php?view=knowledge&modo=lista` deja la lógica de tabla/CRUD dispersa y pasa a una experiencia orquestada de navegación documental.
- El nuevo shell de trabajo:
  - usa árbol lateral `biblioteca -> artículo -> página`,
  - prioriza lectura central antes que edición,
  - deja acciones rápidas y contexto en panel lateral,
  - concentra el alta de biblioteca, artículo y página en un modal contextual.
- El modal contextual:
  - hereda biblioteca/artículo activo cuando existen,
  - reduce pasos de alta para páginas y artículos,
  - filtra artículos por biblioteca al crear páginas.
- Las explicaciones no imprescindibles se compactan con tooltips PineUI para mantener el lienzo limpio.

## Actualizacion 2026-07-09 - arranque del dominio core `knowledge`
- El core incorpora una nueva capacidad nativa de base de conocimiento orientada a procesos, playbooks, manuales de puesto y documentación reutilizable.
- Primera superficie ya materializada:
  - `views/knowledge.php`
  - `actions/knowledge/*`
- Modelo activo inicial:
  - `knowledge_books`
  - `knowledge_articles`
  - `knowledge_pages`
  - `knowledge_page_steps`
  - `knowledge_tags`
  - `knowledge_tag_links`
  - `knowledge_book_members`
  - `knowledge_article_members`
  - `knowledge_page_revisions`
  - `knowledge_page_attachments`
  - `knowledge_activity`
  - `knowledge_portal_access`
- Estado funcional actual:
  - navegación core nueva `admin.php?view=knowledge`,
  - tabs staff base `Lista`, `Bibliotecas`, `Artículos`, `Páginas`,
  - CRUD inicial de bibliotecas, artículos y páginas,
  - primera bandeja `lista` alineada al patrón visual del core con toolbar `Filtros / Orden / Columnas / Restablecer vista`,
  - actividad básica y lectura de pasos por página,
  - schema auto-creado bajo demanda en MySQL y SQLite.
- Decisión técnica vigente:
  - el modelo fundacional es `biblioteca -> artículo -> página`, no `post/feed` ni estructura plana,
  - esta primera fase no expone todavía portal cliente ni API/acciones agenticas,
  - la edición enriquecida real (`CoreRichEditor`), tags operativos, miembros y adjuntos quedan para la siguiente pasada sobre el mismo dominio.

## Actualizacion 2026-07-09 - `knowledge` entra en fase operativa staff
- La segunda pasada de `knowledge` deja de ser solo scaffold CRUD y activa ya herramientas reales de trabajo sobre el dominio.
- Superficies nuevas ya conectadas:
  - editor de página con `CoreRichEditor`
  - editor de pasos por página
  - tags de página
  - miembros por biblioteca y por artículo
  - adjuntos por página con `CoreFilePond`
  - descarga segura de adjuntos por router
- Contrato operativo alcanzado:
  - las páginas persistidas mantienen:
    - `content_html`
    - `content_json`
    - `content_text`
  - editar una página crea snapshot en `knowledge_page_revisions`,
  - los pasos se guardan por bloque completo en `knowledge_page_steps`,
  - los tags se resuelven por nombre/slug y se enlazan contra la página en `knowledge_tag_links`,
  - bibliotecas y artículos ya pueden tener miembros explícitos (`editor`) en sus tablas dedicadas,
  - los adjuntos se guardan en storage bajo `uploads/knowledge/...` y se trazan en `knowledge_page_attachments`.
- Decisión técnica vigente:
  - en esta fase los miembros existen a nivel `book` y `article`; todavía no se crea `page_members`,
  - los tags quedan operativos solo a nivel de página en esta primera iteración,
  - la descarga de adjuntos vive dentro de `router.php?view=knowledge&action=download_attachment&id=...` y no como endpoint público independiente.

## Actualizacion 2026-07-09 - `knowledge` abre lectura readonly en portal cliente
- La tercera pasada conecta `knowledge` con `portal.php` sin romper el shell existente del portal.
- Superficies nuevas ya conectadas:
  - nueva sección `portal.php?view_section=knowledge`
  - navegación readonly `biblioteca -> artículo -> página`
  - filtros por búsqueda y tags
  - descarga de adjuntos desde portal con control de acceso por cliente
  - grants staff por cliente en bibliotecas y artículos desde `views/knowledge.php`
- Contrato operativo alcanzado:
  - `knowledge_portal_access` deja de ser solo schema reservado y pasa a gobernar la publicación real hacia clientes del portal,
  - una biblioteca publicada puede concederse completa a clientes concretos,
  - un artículo publicado puede concederse de forma más granular sobre su propia biblioteca,
  - el portal solo resuelve contenido `published + portal_shared` y nunca expone contenido draft/internal aunque exista grant.
- Decisión técnica vigente:
  - la publicación a portal se gestiona desde la propia UI staff del dominio, no desde configuración global aparte,
  - el portal mantiene un contrato readonly puro; no hay comentarios, edición ni historial cliente en esta fase,
  - el siguiente bloque recomendado pasa ya a REST/scopes `knowledge:*` y consumo agentico.

## Actualizacion 2026-07-09 - `knowledge` entra en capa API y agente
- La cuarta pasada abre ya un contrato real para trabajar el dominio desde fuera sin duplicar lógica con staff.
- Superficies nuevas ya conectadas:
  - `src/Knowledge/KnowledgeDomainService.php`
  - `api/resources/KnowledgeResource.php`
  - rutas `/api/v1/knowledge/*`
  - acciones agentic `list/create/update/publish` sobre bibliotecas, artículos y páginas
- Contrato operativo alcanzado:
  - scopes nuevos efectivos:
    - `knowledge:read`
    - `knowledge:write`
    - `knowledge:publish`
  - la Agent API y la REST pública reutilizan el mismo servicio de dominio para:
    - bibliotecas
    - artículos
    - páginas
    - pasos
    - tags
    - grants portal
  - la actualización de páginas sigue generando snapshots en `knowledge_page_revisions`.
- Decisión técnica vigente:
  - el dominio documental de negocio se expone en `/api/v1/knowledge/*`,
  - la antigua `GET /api/v1/agent/knowledge` se mantiene como knowledge runtime del agente y no se mezcla con la base documental empresarial,
  - en esta fase no se expone todavía alta/edición de adjuntos por API ni restore de revisiones.

## Actualizacion 2026-07-07 - arranque del dominio core de correo operativo para IA agentica
- El core incorpora una primera capa interna de `mailbox / thread / message` separada del flujo histórico `IMAP -> tickets`.
- Superficies nuevas ya materializadas:
  - `src/Mail/MailboxSchema.php`
  - `src/Mail/MailboxConfigService.php`
  - `src/Mail/MailMonitoringService.php`
  - `src/Mail/EmailThreadService.php`
  - `src/Mail/EmailMessageService.php`
  - `src/Mail/EmailLinkingService.php`
  - `src/Mail/ImapMailboxSyncService.php`
  - `src/Jobs/ImapMailboxSyncJob.php`
- Estado operativo alcanzado:
  - el schema nuevo se crea bajo demanda en MySQL o SQLite sin runner adicional,
  - la sync IMAP incremental puede nacer desde el buzón legado configurado en `settings` y arrancar en modo seguro `now`,
  - el correo saliente del CRM sigue registrándose en `outbound_email_logs` pero además queda ya duplicado en `email_messages` y `email_threads`,
  - `src/Mail/smtp_mailer.php` emite ya `Message-ID` reutilizable y acepta headers `In-Reply-To` / `References` para threading futuro,
  - `views/configuracion_general.php` incorpora ya telemetría operativa del buzón, lectura mínima de `email_sync_runs` / `email_threads`, slideover de detalle apoyado en `email_messages`, separación interna `Dashboard / Configuración` dentro de `Configuración > Correo` y reply manual sobre thread.
- Decisión técnica vigente:
  - fase 1 no sustituye `src/Mail/imap_ticket_ingest.php` ni el flujo actual de tickets,
  - crea el dominio paralelo sobre el que después operarán Hermes/agentes, UI de bandeja y linking transversal.

## Actualizacion 2026-07-05 - CoreChat pasa a carga incremental de mensajes antiguos
- El detail de topic deja de comportarse como historial completo en primera carga.
- Flujo activo:
  - primera hidratación => ventana reciente de mensajes,
  - si existen mensajes anteriores => el payload devuelve `paging.has_older` + `before_message_id`,
  - el cliente muestra `Cargar más mensajes` arriba del stream y pide ese tramo solo bajo demanda.
- Decisión técnica aplicada:
  - la paginación inicial se aplica al flujo principal del topic,
  - búsqueda y filtros semánticos siguen acotados por ventana propia y sin botón adicional por ahora, para no mezclar dos modelos de cursores en la misma pasada.

## Actualizacion 2026-07-07 - perfiles CRM enlazan facturacion en cliente y prospecto
- La superficie directa de perfil (`clientes` y `prospectos`) amplía su panel documental reutilizable para incluir tambien facturas del core fiscal.
- Estado operativo:
  - el bloque deja de representar solo propuestas/presupuestos y pasa a resumir `documentos comerciales y facturacion`,
  - la pestaña aparece tambien cuando la entidad no tiene presupuestos pero si facturas asociadas,
  - las facturas muestran referencia, importe, estado y estado fiscal, con salto al listado/composer de facturacion segun el caso.
- Decision tecnica vigente:
  - `billing_invoices` aun no guarda `client_id` ni `prospect_id`,
  - la asociacion visible en perfil se resuelve por igualdad determinista de NIF/DNI normalizado entre la ficha CRM y `billing_invoices.customer_tax_id`,
  - se descartan por ahora heuristicas por nombre para no contaminar perfiles con facturas ajenas.

## Actualizacion 2026-07-07 - tablas core convergen en footer y paginacion reales
- `whiteboards`, `Gestion > Propuestas y presupuestos` y `Gestion > Facturacion (mode=list)` se alinean mejor con el contrato unificado de tablas del core.
- Estado operativo:
  - toolbar con `Filtros`, `Orden`, `Columnas` y `Restablecer vista`,
  - paneles reutilizables oficiales para filtros/columnas,
  - footer real con resumen dinámico, selector `Por pagina` y navegación de páginas,
  - filtrado/orden/paginación gobernados por una única capa de runtime por vista.
- Decision tecnica vigente:
  - `propuestas_presupuestos` deja de apoyarse en `Tabulator` para la paginación del listado principal de presupuestos y evita la doble autoridad entre tabla y footer,
  - la vista separa ahora las `Columnas` de la tabla del configurador del editor de líneas (`Editor lineas`) para no contaminar el patrón común.

## Actualizacion 2026-07-12 - calendario core: composer con preview viva e iconos Lucide
- `views/calendario_fullcalendar.php` evoluciona el modal de alta/edicion a un composer de doble panel.
- Estado operativo:
  - preview viva del evento embebida en el mismo modal mediante un `FullCalendar` secundario,
  - refresco inmediato al tocar titulo, fechas, all-day, color, tipo o entidad enlazada,
  - ancho de preview ajustable desde el propio modal,
  - selector de icono con set controlado de Lucide para dar semantica visual estable al evento.
- Decision tecnica vigente:
  - `core_calendar_events` soporta ya atributo `icon` como identificador logico persistido,
  - `CalendarService` normaliza el icono recibido contra whitelist y aplica fallback por `event_type`,
  - si la columna `icon` no existe todavia en una instalacion antigua, el servicio intenta crearla bajo demanda para mantener compatibilidad sin migracion manual inmediata.

## Actualizacion 2026-07-05 - CoreChat añade busqueda superior de texto y hashtags
- La cabecera conversacional incorpora una lupa mínima para buscar sin salir del topic activo.
- Comportamiento operativo:
  - una consulta normal busca texto sobre `body_text`,
  - una consulta que empieza por `#` activa el flujo de hashtag ya existente,
  - ambas comparten el alcance `topic`, `canal` o `global`,
  - en búsquedas amplias se siguen exponiendo topics relacionados y el origen contextual del mensaje.
- Decisión técnica aplicada:
  - no se crea endpoint separado de search; se amplía `topic_detail` para mantener un único contrato de hidratación de conversación,
  - la búsqueda textual se resuelve en backend sobre mensajes persistidos, no como filtro cliente sobre el DOM visible.

## Actualizacion 2026-07-05 - CoreChat incorpora hashtags globales y filtros conversacionales
- `CoreChat` añade una segunda capa de organización semántica además de `canal -> topic`: hashtags persistidos sobre mensajes.
- Comportamiento operativo ya cerrado:
  - escribir `#algo` en texto libre o insertarlo desde sugerencia crea un hashtag normalizado,
  - el composer sugiere hashtags existentes por `hashtag_lookup`,
  - cada topic expone nube superior de hashtags frecuentes,
  - pulsar un hashtag activa filtro en el topic actual por defecto,
  - el mismo filtro puede ampliarse a alcance `canal` o `global`,
  - en alcances amplios la conversación muestra origen `canal/topic` y topics relacionados.
- Decisión técnica aplicada:
  - los hashtags son globales al dominio `CoreChat`, no privados por canal, para favorecer reuso transversal y búsqueda empresarial,
  - la normalización se hace por `slug` (`#Cierre_Mes`, `#cierre-mes` y `#cierre mes` convergen),
  - el renderer PHP enlaza hashtags tanto si vienen como nodo estructurado `hashtagEntity` como si aparecen en texto plano,
  - `message_post` sincroniza hashtags tras persistir el mensaje y `topic_detail` puede rehidratar el mismo topic o una vista filtrada por hashtag/scope.
- Persistencia asociada:
  - `chat_hashtags`
  - `chat_message_hashtags`
- Contratos internos nuevos o ampliados:
  - `GET router.php?view=corechat&action=hashtag_lookup&q={texto}&limit={n}`
  - `GET router.php?view=corechat&action=topic_detail&topic_id={id}&tag={slug}&scope={topic|channel|global}`

## Actualizacion 2026-07-04 - CoreChat activa mentions operativas y notificacion de usuario
- `CoreChat` deja de limitar `@` a un lookup mínimo y pasa a resolver menciones sobre entidades core reutilizando `App\Search\SearchService`.
- Alcance funcional ya cerrado:
  - menciones a `usuarios`, `clientes`, `prospectos`, `tareas`, `notas`, `tickets`, `eventos de calendario`, `pizarras` y `documentos comerciales`,
  - inserción de menciones enriquecidas con tipo, subtítulo y tooltip PineUI,
  - links persistidos tanto inline como en el resumen de menciones del mensaje,
  - campana + email SMTP al mencionar usuarios,
  - integración de estas menciones en la campana global del topbar reutilizando `chat_notifications`,
  - permalinks de `CoreChat` por `channel_id/topic_id` para abrir el contexto exacto del topic enlazado.
- Decisión técnica aplicada:
  - no se reutiliza la vista de Spotlight; se reutiliza únicamente su backend de búsqueda (`SearchService`) para mantener una API de mentions específica y controlable,
  - las notificaciones por correo se lanzan después del `commit` del mensaje para no convertir una caída SMTP en pérdida de conversación.

## Actualizacion 2026-07-04 - CoreChat soporta media remota embebida
- El composer de `CoreChat` admite ya inserción guiada por diálogo de:
  - imágenes remotas por URL directa (`png`, `jpg`, `jpeg`, `gif`, `webp`, `avif`),
  - vídeos de YouTube por enlace (`watch`, `youtu.be`, `shorts`, `embed`, `live`).
- Decisión técnica aplicada:
  - no se permite HTML arbitrario ni upload en este flujo; el editor persiste nodos tipados `remoteImage` y `youtubeEmbed`,
  - el renderer PHP vuelve a validar la URL antes de generar HTML, para que el contrato no dependa de la validación cliente,
  - los embeds se fuerzan a un marco visual estándar para no deformar la conversación,
  - un mensaje compuesto solo por media embebida se considera ya contenido válido aunque `body_text` quede en placeholders (`[Imagen]`, `[Video YouTube]`).

## Actualizacion 2026-07-04 - CoreChat activa unread, follow mode y estado operativo por topic
- El workspace deja de apoyarse en placeholders de actividad y calcula ya `unread` y `mentions` reales sobre mensajes, followers y menciones persistidas.
- Estado funcional alcanzado en esta pasada:
  - unread real por topic,
  - agregación de unread/mentions por canal,
  - badges reales en launcher,
  - follow mode editable (`watching`, `participating`, `muted`),
  - estado editable de topic (`open`, `resolved`, `archived`),
  - marcar leído por visibilidad real del mensaje dentro del viewport, no por simple apertura del topic.
- Decisión técnica aplicada:
  - mientras `chat_notifications` no esté poblada por un pipeline completo, los contadores del shell se derivan directamente de `chat_messages`, `chat_topic_followers` y `chat_mentions`,
  - `message_read` hace upsert seguro sobre follower/member para no perder persistencia en primeras aperturas,
  - `message_read` valida ahora acceso real al topic antes de persistir lectura para evitar altas implícitas en canales privados,
  - `unread_counters` se calcula solo sobre topics accesibles al usuario, evitando inflar badges con actividad fuera de alcance.

## Actualizacion 2026-07-04 - CoreChat cierra CRUD operativo de canales y topics
- `CoreChat` deja ya de ser solo lectura + composer y entra en fase operativa básica de workspace.
- La shell del chat soporta ahora:
  - menú contextual PineUI sobre huecos vacíos de canales/topics para crear,
  - menú contextual sobre cada canal/topic para renombrar, archivar o eliminar,
  - doble clic sobre canal/topic para renombrado inline,
  - recarga de workspace por `bootstrap_state` al cambiar de canal o tras CRUD, evitando estados stale en Alpine.
- Decisión de permisos vigente en esta pasada:
  - admins del core pueden por defecto crear y gestionar canales/topics,
  - también puede gestionar un canal su creador o un miembro con rol `owner/admin`,
  - la gestión de un topic hereda además al creador del topic y al gestor del canal contenedor,
  - la lógica vive centralizada en `actions/corechat/_common.php` y no en wrappers aislados.
- Contratos internos nuevos o ampliados:
  - `POST channel_create`, `channel_rename`, `channel_archive`, `channel_delete`,
  - `POST topic_rename`, `topic_archive`, `topic_delete`,
  - `GET bootstrap_state` acepta ya `channel_id` y `topic_id` para rehidratar workspace coherente.

## Actualizacion 2026-07-04 - arranque fundacional de `CoreChat` como capacidad core
- Se inicia `CoreChat` dentro del core, explícitamente fuera del modelo de módulo externo y fuera del patrón de modal flotante.
- El shell staff incorpora ya launcher persistente visible en cualquier vista de `admin.php`, con destino a `admin.php?view=corechat` y contadores pensados para unread/menciones operativas.
- La primera iteración deja listo el esqueleto técnico real:
  - vista core dedicada `views/corechat.php`,
  - runtime JS `corechat-shell` sobre Alpine,
  - CSS específico heredando tokens del tema del core,
  - contratos JSON iniciales `bootstrap_state` y `unread_counters`.
- La base de datos queda ya preparada para no rehacer después al introducir Tiptap, menciones a entidades, realtime o agentes IA:
  - canales,
  - membresía,
  - topics,
  - followers,
  - mensajes versionados,
  - menciones,
  - links de entidad,
  - notificaciones,
  - event log,
  - agentes y ejecuciones de agente.
- Decisión arquitectónica vigente:
  - `CoreChat` será el centro operativo transversal del CRM,
  - el botón flotante solo lanza la vista completa,
  - no se implementará como mini chat ni overlay efímero,
  - la capa visual hereda el sistema de temas del core,
  - Tiptap será primitive oficial del dominio conversacional y no un parche local.

## Actualizacion 2026-07-03 - `energia` conecta renovaciones al lifecycle modular del core
- La réplica Iberlux dentro de `modules/energia` ya no se limita al monitor manual de vencimientos: expone también sus renovaciones pendientes al anchor `module.lifecycle.collect`.
- Alcance real de la pasada:
  - settings modulares para activar/desactivar alertas, ventana de aviso y creación de tarea,
  - provider `hooks/lifecycle_collect.php` que transforma vencimientos pendientes en deadlines consumibles por el cron unificado,
  - widget/dashboard del módulo con visibilidad de renovaciones pendientes, vencidas y en ventana de alerta.
- Regla operativa aplicada:
  - solo se automatizan contratos pendientes de renovar;
  - si ya existe renovación hija activa, el contrato no vuelve a entrar en alertas ni tareas automáticas.

## Actualizacion 2026-07-02 - `energia` entra en fase Iberlux dentro del CRM actual
- `modules/energia` deja de ser solo un mini-CRM sectorial aislado y empieza a absorber el contrato funcional de Iberlux desde una arquitectura modular compatible con el CRM base.
- Primera bajada real ya cerrada:
  - integración del módulo en la ficha 360 de cliente mediante mounts modulares (`client.profile.panels` y `layout.widgets`),
  - creación contextual de contratos energéticos preasignados al cliente,
  - ampliación de `mod_energia_contratos` para soportar mejor casos duales, CAES y trazabilidad comercial.
- Nuevos campos estructurales del módulo ya contemplados:
  - `referencia_externa`
  - `referencia_comercializadora`
  - `comercializadora_gas_id`
  - `cups_gas`
  - `potencia_gas`
  - `tarifa_gas`
  - `fecha_activacion`
  - `fecha_cancelacion`
  - `comision_pagada_comercializadora`
  - `fecha_pago_comercializadora`
- Apertura funcional actual:
  - el servicio `caes` entra ya en contrato del módulo,
  - dual/mixto deja de depender solo de `datos_json` y gana soporte estructural mínimo.
- Siguiente capa natural del proyecto Iberlux sobre `energia`:
  1. timeline/actividad por contrato,
  2. calculadora de ahorro,
  3. bajas/incidencias y dashboard operativo más cercano al CRM Iberlux original,
  4. capa de liquidaciones/comisiones más fiel al modelo Iberlux por comercial, gerente y director.

## Actualizacion 2026-07-01 - Arranque del core fiscal VERI*FACTU
- Se incorpora una nueva familia core de facturación fiscal en `src/Billing/Verifactu`.
- La arquitectura queda separada en:
  - motor adaptado `Engine/*` para modelos, QR y cliente AEAT;
  - servicio CRM `VerifactuService` para persistencia y orquestación.
- Se agregan nuevas tablas core:
  - `billing_invoices`
  - `billing_invoice_breakdowns`
  - `billing_verifactu_submissions`
- Alcance real del hito:
  - crear una factura fiscal base,
  - calcular hash y QR,
  - persistir XML,
  - preparar/envíar remisión a AEAT.
- No entra todavía en esta pasada:
  - editor visual,
  - PDF comercial,
  - API pública de facturación,
  - rectificativas/anulaciones.

## Actualización 2026-07-21 - Validación local de certificado fiscal
- `VerifactuService::validateCertificate()` abre el P12/PFX configurado antes de guardarlo o usarlo para una remisión: valida lectura, contraseña, presencia de clave privada, vigencia y sujeto público, sin registrar ni devolver la contraseña.
- `Configuración > Facturación` expone la acción interna `validate_certificate` en el mismo formulario: la comprobación no persiste cambios ni realiza tráfico hacia AEAT; la remisión de pruebas continúa siendo un paso separado y explícito.

## 1. Identidad del Proyecto
- **Nombre y propósito**: `NEXGestión`, CRM modular en etapa MVP para gestión comercial y operativa.
- **Enfoque funcional actual**: Gestión de clientes, prospectos, usuarios, grupos, tareas avanzadas, campañas email, portal de clientes y auditoría core con configuración centralizada por permisos de grupo.
- **Estrategia de producto**: Base núcleo extensible para habilitar/deshabilitar módulos al estilo arquitectura modular (core + módulos externos).
- **Stack real en uso**: PHP 8.x (Vanilla), HTMX, Alpine.js, Tailwind CSS (CDN), Composer (autoload PSR-4), PDO con MySQL y soporte SQLite. Stack real ya integrado en el core: Elfinder, EditorJS, PWA, SPA, Tagify, Virtual Select, Fullcalendar, Excalidraw, ApacheCharts, ListJs, Leaflet, Gridstack.js, Retejs, core-qr, Tabulator, jsPDF, auto-animate, motion-one, canvas-confetti, Lucide icons, cal-heatmap, IMask, signature_pad, split.js, PineUI, GrapesJS y FilePond.
- **Criterio de uso del stack**: las librerías activas no se aplican por disponibilidad sino por retorno real. Contrato base actual:
  - `CoreSelect` para selects ricos/unificados,
  - `CoreFilePond` para cargas de archivos con valor UX,
  - `CoreTagify` para relaciones/etiquetas,
  - `CorePines.openContextMenu` para menús contextuales,
  - `CorePines.openSlideover` para detalle lateral reutilizable.
- **Criterio obligatorio de implementación UI**:
  - cuando exista primitive oficial del core para un patrón visible, debe usarse por defecto;
  - las vistas nuevas y los refactors visibles no se consideran cerrados si introducen controles vanilla en casos ya cubiertos por el runtime común;
  - cualquier excepción debe responder a una UX especializada o a una limitación técnica real, y debe quedar justificada.
- **Diseño UI**: Estética "Robotics Lab" con branding en español (`NEXGestión`).
- **Puntos de entrada**:
  - `index.php` (selector de acceso staff/cliente)
  - `admin.php` (shell SPA + layout principal para staff)
  - `portal.php` (login y panel de cliente)
  - `portal_impersonate.php` (entrada de impersonacion staff -> portal cliente)
  - `router.php` (enrutamiento HTMX de vistas/acciones)
  - `login.php` / `logout.php` (autenticación staff)
  - `portal_logout.php` (cierre de sesión cliente)
  - `forgot_password.php` / `reset_password.php` (recuperación de contraseña staff/cliente)

## 2. Mapa de Arquitectura (File System)
```text
/root
├── index.php                          [Puerta de entrada con elección explícita staff (login) o cliente (portal)]
├── admin.php                          [Shell SPA staff: sidebar colapsable, cabecera, carga HTMX y runtime de fragmentos]
├── portal.php                         [Login de cliente + render de paneles permitidos en modo solo lectura]
├── portal_impersonate.php             [Impersonacion controlada: staff entra al portal como cliente]
├── router.php                         [Router central de vistas y acciones POST]
├── db.php                             [Conexión PDO + bootstrap base + aplicación de migraciones pendientes]
├── config.php                         [Carga .env + constantes APP/DB/UI]
├── install.php                        [Instalador inicial: preflight, DB, admin inicial y escritura de .env]
├── auth.php                           [Login/logout/sesión de staff + usuario actual]
├── portal_auth.php                    [Autenticación de clientes de portal]
├── login.php                          [Pantalla de autenticación staff]
├── bin/
│   ├── automation_cron.php            [Runner CLI del motor de automatizaciones core]
│   └── agent_smoke.php                [Smoke test CLI del plano Agentic: key efímera + capabilities/runtime/workspace/search/instructions/actions/memory]
├── logout.php                         [Cierre de sesión staff]
├── portal_logout.php                  [Cierre de sesión cliente portal]
├── forgot_password.php                [Solicitud de recuperación de contraseña staff/cliente]
├── reset_password.php                 [Consumo de token y cambio de contraseña staff/cliente]
├── helpers.php                        [Utilidades de escape/render + catálogo/helpers de avatar]
├── composer.json                      [Autoload PSR-4]
├── .env.example                       [Plantilla de variables de entorno para instalación]
├── crm.sqlite                         [Persistencia local fallback]
├── payments_webhook.php               [Webhook de pagos (entrada externa)]
├── invite_accept.php                  [Aceptación de invitación de usuario]
├── manifest.webmanifest               [Manifest PWA]
├── service-worker.js                  [Service worker PWA/offline]
├── offline.html                       [Fallback offline]
├── /db
│   └── /migrations
│       ├── /mysql                     [Migraciones SQL versionadas del core para MySQL]
│       └── /sqlite                    [Migraciones SQL versionadas del core para SQLite]
├── /api                               [REST API pública v1 — separada del shell HTMX]
│   ├── index.php                      [Router API: CORS, auth Bearer, rate limit, dispatch a Resources]
│   ├── Auth.php                       [Resolución de API Key (prefix+hash), generateKey(), requireScope()]
│   ├── Settings.php                   [Lectura/escritura de ajustes API en settings.api_config_v1]
│   ├── RateLimit.php                  [Control de tasa por key con ventana deslizante en caché PSR-16]
│   ├── Router.php                     [Mini-router regex: add(method, pattern, fn) + dispatch()]
│   ├── Response.php                   [Respuestas JSON estándar: ok/created/error/notFound/tooManyRequests]
│   ├── docs.php                       [Swagger UI (ReDoc) consumiendo especificación local]
│   ├── openapi.php                    [Proxy JSON del contrato OpenAPI v1]
│   ├── openapi.json                   [Especificación OpenAPI v1 de endpoints públicos]
│   ├── guide.php                      [Guía técnica para desarrollo de módulos contra API]
│   └── /resources
│       ├── AgentResource.php          [Superficie agentica canónica: capabilities + runtime-profile + knowledge + memoria remota + acciones de negocio]
│       ├── ClientsResource.php        [CRUD paginado de clientes + disparo de webhooks]
│       ├── ProspectsResource.php      [CRUD paginado de prospectos + disparo de webhooks]
│       ├── NotesResource.php          [CRUD API de notas core]
│       ├── TicketsResource.php        [CRUD API de tickets core]
│       ├── CapabilitiesResource.php   [Capacidades API activas y descubrimiento de recursos]
│       ├── InboundResource.php        [Mappings + recepción de eventos inbound]
│       ├── StaffResource.php          [Endpoints staff app (auth/me/tasks/notes/calendar)]
│       └── WebhooksResource.php       [Gestión de endpoints webhook: alta/baja/test]
├── /src
│   └── /Database
│       └── MigrationRunner.php        [Runner de migraciones: schema_migrations + ejecución incremental con try/catch]
│   └── /Audit
│       └── audit.php                  [Registro de eventos core: login/logout, acciones y metadata]
│   └── /Auth
│       ├── client_portal_accounts.php [Sincronización y gestión de cuentas de acceso del portal cliente]
│       └── password_reset.php         [Flujo de recuperación con tokens para staff y cliente]
│       └── SessionTracker.php         [Registro/upsert de sesiones activas staff + expiración/cierre remoto]
│   └── /Mail
│       ├── smtp_mailer.php            [Motor SMTP reutilizable para core y módulos; emite Message-ID y acepta headers de threading]
│       ├── MailboxSchema.php          [Crea bajo demanda tablas mailboxes/email_threads/email_messages/email_entity_links/email_sync_runs]
│       ├── MailboxConfigService.php   [Proyecta la configuración IMAP legacy a `mailboxes` y mantiene el estado técnico del buzón]
│       ├── MailMonitoringService.php  [Lectura operativa de sincronizaciones recientes e hilos de correo para UI core]
│       ├── EmailThreadService.php     [Normalización de asunto, resolución y actualización de hilos de correo]
│       ├── EmailMessageService.php    [Persistencia normalizada de mensajes inbound/outbound dentro del dominio de correo]
│       ├── EmailLinkingService.php    [Resolución y enlace primario con cliente/prospecto/documento comercial]
│       └── ImapMailboxSyncService.php [Sync IMAP incremental al dominio de hilos sin tocar todavía el pipeline IMAP->tickets]
│   └── /Jobs
│       ├── ImapMailboxSyncJob.php     [Job cola para sincronizar uno o varios buzones operativos contra email_threads/email_messages]
│       └── MailCampaignJob.php        [Despacho asíncrono de campañas email del core]
│   └── /Modulos
│       └── GestorModulos.php          [Núcleo modular: vistas, activación, acceso y permisos]
│   └── /Media
│       └── MediaLibrary.php           [Subida/consulta/permiso de archivos en core_media + miniaturas]
│   └── /Themes
│       └── ThemeManager.php           [Catálogo, resolución y aplicación de temas predefinidos]
│   └── /Webhook
│       ├── WebhookDispatcher.php      [fire() encola entrega; deliverNow() cURL síncrono; retryDelivery() con backoff]
│       └── WebhookJob.php             [JobHandler: consume delivery_id y llama retryDelivery()]
│   └── /Integration
│       ├── ExternalApiClient.php      [Cliente HTTP saliente unificado con retries/timeouts y ejecucion batch concurrente]
│       ├── ExternalApiJob.php         [JobHandler para llamada saliente individual con trazabilidad]
│       ├── ExternalApiBatchJob.php    [JobHandler para lotes concurrentes con limite de concurrencia]
│       ├── IntegrationDispatcher.php  [Dispatcher de integraciones y cuotas por proveedor]
│       ├── IntegrationRateLimiter.php [Rate-limit por proveedor/minuto con cache PSR-16]
│       ├── IntegrationLogger.php      [Registro tecnico en core_integration_logs]
│       └── SecretVault.php            [Vault cifrado AES-256-GCM para secretos por proveedor]
│   └── /Jobs
│       └── MailCampaignJob.php        [JobHandler de campañas email: envía lote, marca entregas y reencola]
│   └── /Application/Service
│       └── ClientViewService.php      [Servicio de composición de datos para vista clientes (panel/lista/detalle)]
│   └── /Infrastructure/Repository
│       └── ClientRepository.php       [Repositorio de lectura/escritura de clientes y agregados relacionados]
│   ├── /AI                            [Motor IA, proveedores y builders de contexto]
│   ├── /Automation                    [Motor de automatización del core (triggers + lifecycle modular)]
│   ├── /Cache                         [Capa cache (File/Redis + manager)]
│   ├── /Calendar                      [Eventos/calendario/notificaciones]
│   ├── /CustomFields                  [Campos personalizados dinámicos]
│   ├── /DataPort                      [Import/export CSV por entidades]
│   ├── /Geo                           [Servicios geográficos (autocomplete)]
│   ├── /Insights                      [Servicios de health/churn/inactividad]
│   ├── /Log                           [Logging técnico]
│   ├── /Notifications                 [WebPush y notificaciones]
│   ├── /Payments                      [Motor de pagos + proveedores]
│   ├── /Pdf                           [Render PDF]
│   ├── /Privacy                       [RGPD/erasure]
│   ├── /Queue                         [Colas y workers]
│   ├── /Search                        [Búsqueda global]
│   ├── /Security                      [2FA, captcha y seguridad]
│   ├── /SSE                           [Eventos server-sent]
│   ├── /Storage                       [Drivers de almacenamiento local/S3]
│   ├── /Tickets                       [Notificaciones y utilidades de tickets]
│   ├── /Triggers                      [TriggerEngine y hooks]
│   ├── /UI                            [Soporte de render/contratos UI]
│   └── /Validation                    [Validadores compartidos]
│   └── /Agent                         [Registro de manifests agentic, perfiles, knowledge composer y memoria remota de agentes]
├── /actions
│   ├── /clients                       [create, update, delete, import, notas, staff, etiquetas, bulk, toggle_task_status]
│   ├── /prospectos                    [create, update, delete, convert]
│   ├── /prospectos_etiquetas          [create, update, delete]
│   ├── /usuarios                      [list, create, update, delete, save_setting]
│   ├── /grupos                        [list, create, update, delete]
│   ├── /modulos                       [toggle, toggle_access, toggle_permission, install, uninstall, save_sidebar_menu]
│   ├── /configuracion                 [save_general, save_portal_clientes, reset_portal_password_manual, send_portal_reset_email, export_auditoria]
│   ├── /configuracion_seguridad       [close_session]
│   ├── /tareas                        [create, update, delete, toggle_status, update_status, create_label, update_label, delete_label, _task_utils]
│   ├── /notas                         [create, update, delete, upsert_external, bulk_delete, bulk_assign_category]
│   ├── /media                         [upload, search, _media_link_utils]
│   ├── /perfil                        [update]
│   ├── /tickets                       [reply, close]
│   ├── /dashboard                     [stats]
│   ├── /mensajes                      [get_filters, save_campaign, dispatch_campaign, save_smtp, test_smtp, _dispatch_utils]
│   ├── /notifications                 [count/mark_read/mark_all_read/push_subscribe/push_test]
│   ├── /solicitudes_datos             [resolución de solicitudes RGPD]
│   ├── /dataport                      [import/export genérico]
│   ├── /configuracion_campos          [persistencia de campos dinámicos]
│   ├── /ai                            [acciones IA por dominio]
│   ├── /payments                      [create_order/create_checkout]
│   └── /core                          [acciones transversales (ej. address_autocomplete)]
├── /mounts
│   └── tickets_dashboard.php          [Widget de tickets para dashboard core]
├── /views
│   ├── sidebar_menu.php               [Menú lateral dinámico por módulos/permisos]
│   ├── topbar_icons.php               [Contenedor dinámico de montajes en topbar]
│   ├── dashboard.php                  [Panel de inicio]
│   ├── clientes.php                   [Orquestador de modo clientes (panel/lista/formulario/detalle) + acciones]
│   ├── prospectos.php                 [Vista dual panel/lista + CRUD + conversión + etiquetas]
│   ├── tareas.php                     [Gestión operativa de tareas + filtros + modal create/edit]
│   ├── notas.php                      [Hub 360 de notas: lista/cuadrícula/categorías + filtros + edición]
│   ├── calendario_fullcalendar.php    [Calendario core nativo (FullCalendar): mes/semana/dia/lista + CRUD/drag/resize]
│   ├── spotlight.php                  [Búsqueda global unificada con acceso directo a resultados]
│   ├── prospectos_etiquetas.php       [Gestión de etiquetas de color]
│   ├── usuarios.php                   [Gestión usuarios + validaciones DNI/NIE + sugerencias dirección]
│   ├── grupos.php                     [Gestión de grupos]
│   ├── mensajes.php                   [Campañas Email]
│   ├── perfil.php                     [Perfil de usuario con enganche de módulos core]
│   ├── configuracion.php              [Contenedor de configuración]
│   ├── configuracion_general.php      [Subsección configuración]
│   ├── configuracion_modulos.php      [Subsección configuración módulos]
│   ├── configuracion_sidebar.php      [Orden/jerarquía/icono global de menús sidebar]
│   ├── configuracion_seguridad.php    [Subsección seguridad]
│   ├── configuracion_portal_clientes.php [Ajustes de acceso y paneles visibles del portal cliente]
│   ├── configuracion_auditoria.php    [Explorador de eventos de auditoría core + filtros]
│   ├── configuracion_usuarios.php     [Usuarios embebidos en configuración]
│   ├── configuracion_grupos.php       [Grupos embebidos en configuración]
│   ├── configuracion_prospectos_etiquetas.php [Etiquetas embebidas en configuración]
│   ├── configuracion_temas.php        [Selector de temas predefinidos con preview]
│   ├── configuracion_triggers.php     [Gestión de reglas automáticas del motor core_triggers]
│   ├── modulos.php                    [Matriz de módulos/permisos]
│   ├── configuracion_api.php          [Gestion de API Keys, Webhooks, cuotas y salud de integraciones externas]
│   ├── configuracion_campos.php       [Gestión de campos personalizados]
│   ├── configuracion_pagos.php        [Ajustes del sistema de pagos]
│   ├── tickets.php                    [Listado de tickets (core)]
│   ├── tickets_view.php               [Detalle de ticket (core)]
│   └── /partials
│       ├── import_results.php         [Resultado de importación]
│       ├── media_picker_modal.php     [Modal reutilizable de Medios (elFinder) para selección contextual]
│       └── /clientes
│           ├── panel.php              [Resumen ejecutivo de clientes]
│           ├── lista.php              [Listado CRM de clientes con filtros/grid]
│           ├── formulario.php         [Alta/edición de cliente]
│           └── detalle.php            [Cliente 360 con widgets y updates parciales HTMX]
├── /modules                           [Soporte de módulos externos opcionales; detalle en PROMPTS/modulos.txt]
│   └── README.md                      [Contrato de módulos y claves opcionales install/uninstall]
├── /resources                         [Recursos de idioma y catálogos auxiliares]
├── /storage                           [Persistencia runtime (cache/logs/exports temporales)]
├── /uploads                           [Ficheros subidos por usuarios/módulos]
├── /themes                            [Temas visuales instalados]
├── /help                              [Documentación de ayuda embebida]
├── /docs                              [Documentación técnica complementaria]
├── /docker                            [Artefactos de despliegue contenedorizado]
├── /app_android                       [Cliente Android/prototipo móvil]
├── /tools                             [Utilidades de mantenimiento/refactor]
├── /tmp                               [Temporales locales]
├── /tests                             [Pruebas de humo e integración]
├── /vendor                            [Dependencias Composer]
├── /node_modules                      [Dependencias frontend/tooling]
├── /scripts
│   └── import_themes_from_design.py   [Conversión/alta de temas desde archivos design.md]
├── /assets                            [Recursos estáticos]
│   └── /css
│       ├── /src/app.css               [Entrada Tailwind con directivas @tailwind]
│       └── compiled.css               [CSS compilado (minificado) generado por tailwindcss CLI]
├── sse.php                            [Endpoint SSE: notificaciones en tiempo real con session_write_close()]
├── tailwind.config.js                 [Config Tailwind: content scans *.php + views/**/*.php]
└── /PROMPTS                           [Documentación e instrucciones de trabajo]
    ├── proyectotecnico.txt            [Estado técnico del núcleo CRM]
    ├── modulos.txt                    [Arquitectura y detalle de módulos opcionales desinstalables]
    ├── bitacora_sesion.txt            [Continuidad corta de sesión: estado, pendientes y siguiente paso]
    ├── changelog_impacto.txt          [Historial breve de cambios impactantes por fecha]
    ├── iniciar.txt                    [Guía de arranque de sesión y orden de lectura mínimo]
    ├── actualizar.txt                 [Orquestador de actualización documental por dominios]
    ├── /docs                          [Detalle técnico por dominio para reducir sobrelectura]
    │   ├── README.md                  [Mapa de lectura rápida de documentación]
    │   ├── CORE.md                    [Decisiones y flujos del núcleo]
    │   ├── MODULOS.md                 [Contrato y operación de módulos opcionales]
    │   ├── API.md                     [Contratos y operación REST API]
    │   ├── MEDIA.md                   [Estrategia universal de archivos]
    │   ├── DATOS_MIGRACIONES.md       [Modelo de datos y política de migraciones]
    │   └── RUTAS_CONTRATOS.md         [Rutas/URLs y contratos inamovibles]
    └── plan_continuacion.txt          [Plan priorizado de lo que queda por implementar]
```

## 3. Contratos Externos / URLs Inamovibles
Estos contratos internos están acoplados al frontend HTMX/Alpine y no deben romperse sin migración coordinada:
- `index.php` (selector de destino de acceso)
- `admin.php` (app shell staff)
- `portal.php` (login y panel de cliente)
- `portal_impersonate.php` (impersonacion staff -> portal cliente)
- `install.php` (flujo de instalación inicial cuando `CRM_INSTALLED=false`)
- `router.php?view={vista}` (carga de fragmentos)
- `router.php?view=calendario` (resuelto de forma nativa a FullCalendar)
- `router.php?view={vista}&action={accion}` (acciones POST)
- `router.php?public_alias={alias}` (rutas públicas de módulos + aliases internos)
- `/{alias_publico}` (resolución por rewrite/webserver hacia `router.php?public_alias=...`, sin carpetas wrapper en raíz)
- `api/v1/*` es namespace reservado del core y cualquier compatibilidad local debe delegar en `api/index.php`, nunca en `router.php` ni en marcadores `.nex_public_alias`
- mientras existan tenants que materialicen wrappers físicos `/<alias>/index.php`, esos dispatchers solo pueden ser artefactos autogenerados desde `public_route_aliases`; se auditan con `php scripts/audit_public_dispatchers.php`
- `login.php` / `logout.php` (staff)
- `portal_logout.php` (cliente)
- `forgot_password.php` / `reset_password.php` (recuperación de contraseña por token)
- `actions/usuarios/save_setting.php` (persistencia de ajustes UI de usuario)
- `router.php?view=spotlight` (buscador global transversal)
- `router.php?view=spotlight` + navegacion por teclado (`ArrowUp`, `ArrowDown`, `Enter`) en modal spotlight

## 4. Actualizacion 2026-06-16 (Hospitality Ops: CRM + links de pago)
- `modules/hospitality_ops` mantiene el foco de mini PMS manual:
  - habitaciones/unidades,
  - estancias,
  - calendario,
  - clientes CRM,
  - links de pago,
  - capa de accesos/domótica desacoplada.
- `res_reservations` pasa a admitir:
  - `client_id` opcional,
  - `prospect_id` opcional,
  manteniendo huésped manual como fuente operativa inmediata.
- Nuevo contrato de datos modular:
  - `res_payment_links`
    - soporta `manual_url` y `core_checkout`,
    - guarda estado, importe, moneda, referencia externa y enlace final.
- `views/estancias.php` se convierte en la primera superficie unificada de:
  - reserva,
  - vínculo CRM,
  - cobro por enlace.
- Integración con pagos:
  - si `app_payments()` está activo y configurado, el módulo puede generar checkout reutilizando `payment_orders` del core;
  - si no, el staff puede registrar URL manual sin bloquear la reserva.
- Evolución inmediata ya aplicada:
  - `Estancias` precarga datos del huésped desde CRM si hay vínculo seleccionado.
  - nueva vista `hospitality_ops_cobros` para seguimiento básico de enlaces de pago y estados core.
  - conciliación de cobros integrada en cron del CRM y disponible también manualmente desde la UI.
  - nuevo evento de comunicación `payment_reminder_24h` con tokens de pago reutilizables.
- `router.php?view=topbar_icons` (render dinámico de iconos modulares de cabecera)
- `router.php?view=tareas&action=toggle_status` (marcado operativo de tarea)
- `router.php?view=calendario&action=toggle_task_status` (marcado de tarea desde calendario)
- `router.php?view=clientes&action=toggle_task_status` (marcado de tarea desde cliente 360)
- `router.php?view=clientes&modo=panel|lista|formulario|detalle` (ruteo interno de vistas de clientes refactorizadas en partials)
- `router.php?view=notas&action=upsert_external` (puente de entrada para reflejar notas de módulos externos)
- `router.php?view=modulos&action=install` (instalación de módulos externos)
- `router.php?view=modulos&action=uninstall` (desinstalación de módulos externos)
- `router.php?view=mensajes&action=save_campaign` (alta/edición de campañas email)
- `router.php?view=configuracion_general&action=mail_thread_detail&thread_id={id}` (detalle HTML de hilo operativo para slideover interno en configuración)
- `router.php?view=configuracion_general&action=mail_thread_reply` (respuesta manual sobre hilo operativo usando SMTP core y persistencia en `email_messages`)
- `router.php?view=mensajes&action=dispatch_campaign` (despacho manual de campaña existente)

## 3.1. Contrato UI unificado del core
- Vistas tipo tabla/listado deben usar por defecto el patrón reusable del core:
  - `views/partials/core_table_toolbar.php`
  - `views/partials/core_table_filters_panel.php`
  - `views/partials/core_table_filters_popover.php`
  - `views/partials/core_table_columns_panel.php`
  - `views/partials/core_table_footer.php`
- Orden oficial de toolbar: `Filtros -> Orden -> Columnas -> Restablecer vista` cuando aplique.
- Los datos viven dentro de la card blanca; resumen/paginación viven fuera.
- Primitives UI oficializadas para nuevas vistas/refactors:
  - `CoreSelect`
  - `CoreFilePond`
  - `CoreTagify`
  - `CorePines.openContextMenu`
  - `CorePines.openSlideover`
- Superficies ya convergidas con este patrón:
  - `clientes`
  - `prospectos`
  - `tareas`
  - `notas`
  - `tickets`
  - `extracciones`
  - `whiteboards`
  - `modulos`
  - `configuracion_api`
  - `configuracion_triggers`

## 3.1. Contrato UI/HTMX obligatorio para feedback
- Las respuestas HTMX con resultado de acción deben integrarse con el runtime global de `admin.php`.
- Regla de producto:
  - si existe mensaje específico de acción, ese debe prevalecer sobre cualquier fallback genérico;
  - no se deben duplicar toasts entre vista y runtime global.
- Contrato técnico de marcado recomendado/obligatorio en vistas nuevas y legado tocado:
  - contenedor de feedback con `data-action-feedback="1"`
  - tipo con `data-feedback-type="success|error"`
  - mensaje normalizado con `data-feedback-message="..."`
  - texto visible opcional en nodo con `data-feedback-text="1"`
- Las vistas solo deben lanzar `window.CorePines.toast(...)` directamente cuando el flujo no venga de la notificación HTMX global.

## 3.1. Contrato UI obligatorio para vistas tipo tabla
Para cualquier vista nueva del core o modulo integrado que renderice un listado/tablero tipo tabla, se considera contrato interno obligatorio:
- usar toolbar de tabla unificada y alineada a la derecha;
- respetar orden de controles: `Filtros`, `Orden`, `Columnas`, `Restablecer vista` si aplica;
- conectar siempre el boton `Filtros` a un panel real de filtros;
- conectar siempre `Columnas` a un panel real de columnas;
- mantener la card blanca reservada a datos/tabla;
- renderizar resumen, paginacion y selector `Por pagina` fuera de la card blanca;
- reutilizar por defecto los partials:
  - `views/partials/core_table_toolbar.php`
  - `views/partials/core_table_filters_panel.php`
  - `views/partials/core_table_filters_popover.php`
  - `views/partials/core_table_columns_panel.php`
  - `views/partials/core_table_footer.php`
- tomar como referencias canonicas del patron:
  - `views/partials/clientes/lista.php`
  - `views/prospectos.php`
  - `views/tickets.php`
  - `views/whiteboards.php`
  - `views/propuestas_presupuestos.php`

Esta norma solo puede romperse si el usuario pide expresamente otro patron visual o si la vista no es realmente una tabla/listado.
- `router.php?view=mensajes&action=save_smtp` (persistencia de configuración SMTP)

## Actualizacion 2026-05-10 (snapshot ejecutivo)
- Deploy/update Docker consolida sincronizacion modular post-migracion:
  - nuevo CLI `bin/sync_module_registry.php`,
  - integrado en `docker/update_tenants.py` y `docker/deployer_local.py`.
- Objetivo funcional cerrado:
  - evitar drift entre manifiestos de modulos y `public_route_aliases` tras despliegues.
- Modulo `horeca` pasa a modelo multi-carta:
  - cartas por slug,
  - panel de gestion de cartas,
  - endpoint publico por parametro `carta`,
  - personalizacion visual por carta (fondo header + tema SVG).
- `router.php?view=mensajes&action=test_smtp` (prueba de conectividad/envío SMTP)
- `router.php?view=configuracion_portal_clientes&action=save_portal_clientes` (persistencia global de paneles visibles portal cliente)
- `router.php?view=configuracion_portal_clientes&action=reset_portal_password_manual` (cambio manual de contraseña de cliente portal)
- `router.php?view=configuracion_portal_clientes&action=send_portal_reset_email` (envío de enlace de recuperación a cliente portal)
- `router.php?view=configuracion_sidebar&action=save_sidebar_menu` (persistencia global de orden/jerarquía/icono del sidebar)
- `router.php?view=configuracion_api` + `_action=save_integration_rate_limit` (cuotas por proveedor para integraciones salientes)
- `actions/configuracion/export_auditoria.php` (exportación CSV filtrada de eventos core_audit_log)
- `router.php?view=configuracion_seguridad&action=close_session` (cierre remoto de sesión activa por admins)
- `router.php?view=media&action=delete|download` (borrado/descarga media core)
- `router.php?view=media&action=elfinder_connector` (conector backend de Medios/elFinder)
- `router.php?view=media&action=resolve_from_path` (resolución de archivo seleccionado por ruta/hash)
- `router.php?view=address_autocomplete&action=search` (autocompletado de direcciones)
- `router.php?view=layout&action=widgets|load|save|reset` (layout engine por scope/usuario)
- `router.php?view=clientes&action=ai_customer_summary` (resumen IA cliente)
- `router.php?view=prospectos&action=ai_prospect_summary` (resumen IA prospecto)
- `router.php?view=tickets|tickets_view&action=ai_ticket_summary` (resumen IA ticket)
- `uploads/email_campaigns/{YYYY}/{MM}/*` (ruta de adjuntos de campañas)

Rutas físicas clave sincronizadas (refactor clientes):
- `views/clientes.php` (orquestador principal de la vista)
- `views/partials/clientes/panel.php` (modo panel)
- `views/partials/clientes/lista.php` (modo lista)
- `views/partials/clientes/formulario.php` (modo formulario)
- `views/partials/clientes/detalle.php` (modo detalle 360)
- `src/Application/Service/ClientViewService.php` (composición de datos de cliente)
- `src/Infrastructure/Repository/ClientRepository.php` (acceso a datos de cliente)
- `actions/clients/*.php` (acciones operativas cliente HTMX/AJAX)

API REST pública (`api/index.php` bajo `/api/`):
- `GET    /v1/ping`                        — health check sin autenticación
- `GET    /v1/capabilities`                — descubrimiento de capacidades
- `GET    /v1/agent/capabilities`          — descubrimiento de acciones canónicas y manifests modulares
- `GET    /v1/agent/runtime-profile`       — bootstrap vivo del tenant y del perfil de agente
- `GET    /v1/agent/knowledge`             — documento de conocimiento vivo del CRM filtrado por scopes
- `GET    /v1/agent/knowledge/sections/{section}` — lectura puntual de una sección de conocimiento
- `GET    /v1/agent/knowledge/changes`     — diff temporal de cambios de conocimiento
- `GET    /v1/agent/entities/{entity_type}/{id}` — ficha contextual de entidad para navegación operativa con `related_collections`
- `GET    /v1/agent/related/{entity_type}/{id}/{collection}` — lectura de colecciones relacionadas dentro del plano agentic con items normalizados
- `GET    /v1/agent/instructions.md`       — snapshot Markdown renderizado del conocimiento agentic
- `GET    /v1/agent/memory`                — lectura de memoria remota de trabajo del agente
- `POST   /v1/agent/memory`                — escritura controlada de memoria remota del agente
- `POST   /v1/agent/actions/{action}`      — ejecución de comandos agentic de alto nivel
- `GET    /v1/clients`                     — listado clientes
- `POST   /v1/clients`                     — crear cliente
- `GET    /v1/clients/{id}`                — detalle cliente
- `PUT    /v1/clients/{id}`                — reemplazo cliente
- `PATCH  /v1/clients/{id}`                — actualización parcial cliente
- `GET    /v1/prospects`                   — listado prospectos
- `POST   /v1/prospects`                   — crear prospecto
- `GET    /v1/prospects/{id}`              — detalle prospecto
- `PUT    /v1/prospects/{id}`              — reemplazo prospecto
- `PATCH  /v1/prospects/{id}`              — actualización parcial prospecto
- `GET    /v1/notes`                       — listado notas
- `POST   /v1/notes`                       — crear nota
- `GET    /v1/notes/{id}`                  — detalle nota
- `PUT    /v1/notes/{id}`                  — reemplazo nota
- `PATCH  /v1/notes/{id}`                  — actualización parcial nota
- `DELETE /v1/notes/{id}`                  — eliminar nota
- `GET    /v1/tickets`                     — listado tickets
- `POST   /v1/tickets`                     — crear ticket
- `GET    /v1/tickets/{id}`                — detalle ticket
- `GET    /v1/webhooks`                    — listar webhooks
- `POST   /v1/webhooks`                    — crear webhook

Hardening API tickets:
- `POST /v1/tickets` aplica API key/scope, CORS/rate-limit, Turnstile si esta configurado, Honeycomb server-side (`crm_hp`, `crm_form_started_at`) y bloqueo de patrones SQLi/XSS en payload completo.
- Variables operativas: `API_TICKETS_HONEYCOMB_ENABLED`, `API_TICKETS_HONEYCOMB_MIN_SECONDS`, `API_TICKETS_HONEYCOMB_FIELDS`.
- `GET    /v1/webhooks/{id}`               — detalle webhook
- `DELETE /v1/webhooks/{id}`               — eliminar webhook
- `POST   /v1/webhooks/{id}/test`          — prueba webhook
- `GET    /v1/inbound/mappings`            — listar mappings inbound
- `POST   /v1/inbound/mappings`            — crear mapping inbound
- `PATCH  /v1/inbound/mappings/{id}`       — actualizar mapping inbound
- `DELETE /v1/inbound/mappings/{id}`       — eliminar mapping inbound
- `POST   /v1/inbound/mappings/{id}/test`  — test mapping inbound
- `POST   /v1/inbound/{event}`             — ingestión inbound por evento
- `POST   /v1/staff/auth/login`            — login app staff API
- `GET    /v1/staff/auth/me`               — sesión staff actual
- `GET    /v1/staff/members`               — miembros activos del grupo para asignación rápida
- `GET    /v1/staff/tasks`                 — tareas staff
- `POST   /v1/staff/tasks/{id}/complete`   — completar tarea staff
- `GET    /v1/staff/notes`                 — notas staff
- `GET    /v1/staff/calendar`              — calendario staff
- `POST   /v1/staff/calendar`              — alta rápida de evento staff

Autenticación: `Authorization: Bearer crm_<32hex>` o header `X-API-Key`.  
Rate limit: configurable en `settings.api_config_v1` (fallback `.env`: `API_RATE_LIMIT`, `API_RATE_WINDOW`), con headers `X-RateLimit-*`.
Documentación API:
- `GET /api/openapi.php` (contrato OpenAPI JSON)
- `GET /api/docs.php` (UI de documentación)
- `GET /api/guide.php` (guía de integración)
- Nueva capa agentic 2026-07-06:
  - perfiles persistidos de agente (`agent_profiles` + `agent_profile_api_keys`),
  - secciones de conocimiento editable (`agent_knowledge_sections`),
  - snapshots renderizados (`agent_knowledge_snapshots`),
  - memoria remota de trabajo (`agent_memory_entries`),
  - trazabilidad específica (`agent_activity_log`).

## 2026-05-01 - Estado ejecutivo actualizado
- Se consolida un roadmap unico de ejecucion:
  - `PROMPTS/roadmap_unificado_core.txt`
  - fuente unificada de estado (`hecho/en curso/pendiente`) sobre automatizacion, UX operativa, API admin, datos y escalado.
- `Ajustes -> API & Webhooks` queda reorganizado por dominios operativos:
  - Conexion API, Webhooks salientes, Inbound, Salud/monitoreo y Referencia.
- Se implementa permisos finos por subseccion en API admin:
  - `configuracion_api.ver_general`
  - `configuracion_api.ver_keys`
  - `configuracion_api.ver_webhooks`
  - `configuracion_api.ver_inbound`
  - `configuracion_api.ver_salud`
  - `configuracion_api.ver_referencia`
- Dashboard incorpora widget `Salud operativa` (estado worker + backlog + errores + score de clientes) alimentado por snapshots de cron.
- Cierre de ciclo adicional 2026-05-01:
  - completados `4.2` (inactividad/churn), `4.3` (snapshots+revert), `4.5` (rotacion API keys), `5.1` (storage drivers), `5.3` (HTMX listas), `5.4` (migraciones fail-safe).
  - estado del roadmap: pausado para retomarlo en `5.2 i18n dinamica core + herencia a modulos`.
- `GET /api/docs.php`               — documentación visual ReDoc
- `GET /api/guide.php`              — guía técnica para módulos/desarrolladores

## 2026-05-04 - Estado ejecutivo actualizado (seguridad + modulo natacion)
- Seguridad de sesion por instalacion:
  - `config.php` permite aislar cookie de sesion por copia con `SESSION_COOKIE_NAME/PATH/DOMAIN/SAMESITE`.
  - `.env.example` actualizado para despliegues multi-copia bajo mismo dominio.
- Clientes:
  - corregido falso error visual en update persona->empresa con representante (persistencia correcta + cierre robusto de flujo).
  - corregido boton eliminar en `configuracion_campos` (sin errores JS de `requestSubmit`).
- Modulos externos:
  - nuevo modulo `escuela_natacion` en fase maqueta con vistas:
    - `natacion_alumnos`
    - `natacion_pool_tetris`
    - `natacion_lista_espera`
    - `natacion_finanzas`
  - dashboard propio del modulo descartado; los widgets del dominio se integraran en dashboard core.

Infraestructura de integraciones salientes core:
- `core_integration_secrets` (vault cifrado por proveedor/clave).
- `core_integration_logs` (telemetria tecnica por request saliente).
- `core_integration_rate_limits` (cuotas por proveedor en req/min).

Nota de módulos opcionales: los contratos específicos por módulo desinstalable se documentan en `PROMPTS/modulos.txt`.

## 4. Lógica de Negocio y Flujo de Datos
### 4.1 Navegación y rendering
- Navegación SPA server-driven con HTMX: enlaces del menú cargan vistas en `#main-content`.
- Convención de URL en **staff** (obligatoria):
  - petición de contenido: `router.php?view={vista}[&...params]`,
  - URL visible/historial: `admin.php?view={vista}[&...params]`.
- Regla de implementación HTMX en staff:
  - usar `hx-get` / `fetch` contra `router.php`,
  - usar `hx-push-url` / `pushUrl` con URL explícita `admin.php?...`,
  - no usar `hx-push-url="true"` ni `pushUrl: true` (evita URL cosmética y garantiza F5/deep-link).
- Convención de URL en **portal cliente**: mantener navegación propia en `portal.php?...` (`tab`, `company_id`, etc.), sin acoplarla al patrón de `admin.php`.
- `router.php` valida sesión, permisos por grupo y estado de módulo antes de incluir vista.
- Vista solicitada se resuelve mediante `GestorModulos::obtenerVista()`.
- Se implementa Sidebar compacto estilo ClickUp (SaaS Pro) con paneles flyout enriquecidos:
  - Cabecera: Título + Botón "Crear" contextual.
  - Quick Action: Barra de búsqueda/acción integrada.
  - Cuerpo: Navegación minimalista PineUI + Historial reciente.
  - Footer: Indicadores KPI en tiempo real (ApacheCharts/Métricas).
  - Estética: Sólida (#121212) con micro-interacciones de acento dinámico.
- `index.php` habilita ejecución de scripts de fragmento HTMX (`htmx.config.allowScriptTags=true`, `allowEval=true`) para vistas dinámicas del core y módulos.
- Tras cada swap HTMX sobre `#main-content`, el shell ejecuta scripts marcados como `script[data-fragment-script]` dentro del fragmento cargado.
- La topbar modular se renderiza por parcial `topbar_icons` y se sincroniza de forma controlada para evitar cancelaciones HTMX en cascada.
- El título de vista (`#current-view-title`) se recalcula exclusivamente en swaps cuyo target es `#main-content`, evitando sobrescrituras por renders internos como `topbar_icons`.

### 4.21 Automatizador visual del core (extensible)
- `configuracion_triggers` opera en modo simple guiado como experiencia principal:
  - `Cuando ocurre`,
  - `Solo si se cumple`,
  - `Entonces hacer`.
- Drawflow local se mantiene como capa interna de compatibilidad para compilar al runtime actual (`core_triggers`), pero deja de ser la interfaz principal para usuario final.
- El flujo de prueba (`simulate_chain`) se ejecuta en modal reutilizable dentro del diseñador, con resumen legible de `se ejecutaria / no aplicaria / se omite` sin sacar al usuario de la edición.
- Catálogo de nodos:
  - base core en `config/automation_nodes.php`,
  - ampliable por módulos externos vía `manifest.json -> automation_nodes`.
- Regla de integración core:
  - los nodos visuales deben traducir a acciones canonizadas del motor (notificación, tarea, webhook, ticket, lead, cliente, evento) manteniendo compatibilidad con reglas históricas.
- Estado UI a 2026-07-05:
  - `views/configuracion_triggers.php` se reorganiza como centro de automatización y deja de mezclar por defecto reglas base, reglas custom y utilidades técnicas en la misma capa.
  - Tabs principales:
    - `resumen`,
    - `base`,
    - `personalizadas`,
    - `historial`,
    - `avanzado`.
  - `base` consume `core_triggers.is_system=1` y lo presenta como catálogo operativo agrupado por categorías de negocio en vez de como simple listado técnico.
  - `historial` lee `core_trigger_runs` y hace visible el runtime reciente sin salir de la pantalla de configuración.
  - `avanzado` mantiene simulación/manual run/grafo como capa secundaria para no complicar la experiencia principal.
  - el editor visual soporta ya `run_escalation` como playbook guiado con campana, push, email, tarea y evento.
- Runtime de escalado a 2026-07-05:
  - `src/Triggers/TriggerEngine.php` ejecuta ahora playbooks `run_escalation` y soporta `send_push_notification`.
  - los escalones diferidos se encolan en `jobs` mediante `App\Jobs\TriggerEscalationStepJob`.
  - cada job revalida que el trigger siga activo y sin cambios (`updated_at`) antes de ejecutar el escalon.
  - `helpers.php -> app_notify()` admite `skip_push` para no mezclar campana y push cuando el flujo necesita escalado real por canales.
  - `src/Insights/InactivityRiskService.php` emite `on_client_inactivity_risk` con contexto ampliado de CRM:
    - `client_name`
    - `client_email`
    - `client_type`
    - `lifecycle_stage`
    - `assigned_user_id`
    - `assigned_user_name`
    - `assigned_user_email`
  - Triggers base ya convertidos a `run_escalation`:
    - `Sistema: avisar tarea vencida`
    - `Sistema: recomendar seguimiento de lead inactivo`
    - `Sistema: riesgo de inactividad cliente`

## Actualizacion ejecutiva 2026-04-29
- Prospectos añade modo `seguimiento` (kanban operativo) con rutas configurables, drag/drop, prioridad por estrellas y alta rapida de actividad.
- Tareas moderniza `Configurar flujo` con editor visual de pasos y guardado masivo.
- Se simplifica UX para usuario medio:
  - ocultos `slug` y estado activo/inactivo en editores de flujo/rutas,
  - IDs internos gestionados por sistema.
- Se endurece regla de negocio:
  - no eliminar ruta/paso con prospectos/tareas asignadas; mover antes.
- No hay cambios en API REST publica ni migraciones de esquema en esta sesion.

### 4.2 Sistema modular y permisos
- Módulo core: `crm_core` con catálogo de vistas y permisos granulares (`ver`, `crear`, `editar`, `eliminar`, etc.).
- Tablas de control:
  - `modules`
  - `module_group_access`
  - `module_group_permissions`
- Soporta módulos externos vía `/modules/*/manifest.json`.
- Cambios en activación/permisos de módulos emiten evento HTMX `sidebarActualizado` para refrescar menú sin F5.
- El core define vistas técnicas no navegables para render parcial reutilizable: `spotlight`, `sidebar_menu` y `topbar_icons`.
- Soporta ciclo de vida completo para extensiones:
  - instalar y activar,
  - desactivar,
  - desinstalar con limpieza opcional de datos.
- Las extensiones mantienen estado `installed` separado de `enabled` y no aparecen en navegación si no están instaladas.
- Los manifiestos de módulos externos admiten scripts SQL opcionales por driver:
  - `install_sql_mysql`, `install_sql_sqlite`
  - `uninstall_sql_mysql`, `uninstall_sql_sqlite`
  - fallback: `install_sql`, `uninstall_sql`

### 4.3 Autenticación y sesión
- Staff:
  - login por email + password hash (`password_verify`) en `login.php`.
  - usuarios inactivos no pueden iniciar sesión.
  - sesión mantiene: `user_id`, `group_id`, `user_name`, `user_email`.
  - cierre por `logout.php`.
- Cliente portal:
  - login por email de cuenta de portal (`client_portal_accounts.login_email`) + password hash en `portal.php`.
  - requieren estado `clients.lifecycle_stage='cliente'` y cuenta activa (`is_active=1`).
  - sesión mantiene: `portal_client_id`, `portal_client_name`, `portal_client_email`.
  - cierre por `portal_logout.php`.
- Recuperación de contraseña:
  - `forgot_password.php` emite token en `password_reset_tokens` para tipo `staff` o `client`.
  - `reset_password.php` consume token con caducidad/uso único y actualiza hash en `users` o `client_portal_accounts`.
  - envío de email unificado por `src/Mail/smtp_mailer.php`.
- Auditoría de seguridad:
  - intentos de login staff/cliente, cierres de sesión y acciones POST de staff registradas en `core_audit_log`.
  - superficies públicas del core fuera de `modules/<slug>/public` deben pasar `php scripts/audit_external_surfaces.php` (`payments_webhook.php`, `contracts_sign.php`, `actions/booking/public_*`, `actions/channels/inbound.php`, `nexgestion/webhook.php`).
  - los módulos no pueden reclamar aliases públicos reservados del core (`api/v1`, `api/openapi.php`, `api/docs.php`, `api/guide.php`, `portal`, `admin`); se valida con `php scripts/audit_public_aliases.php`.

### 4.3.1 Instalación y configuración por entorno
- El estado de instalación se controla con `CRM_INSTALLED` en `.env`.
- Si `CRM_INSTALLED=false`, los entrypoints (`index.php`, `admin.php`, `portal.php`, `router.php`, `login.php`, `logout.php`, `forgot_password.php`, `reset_password.php`) redirigen a `install.php`.
- Antes del formulario de instalación, `install.php` exige aceptación explícita de licencia leyendo `LICENSE.txt`.
- `install.php` ejecuta preflight de entorno, valida conexión DB (MySQL/SQLite), crea/actualiza admin inicial y finalmente marca `CRM_INSTALLED=true`.
- `config.php` ya no depende de edición manual de constantes para despliegues normales: carga variables desde `.env` mediante `phpdotenv`, con parser fallback robusto para evitar lecturas erróneas de `CRM_INSTALLED`.

### 4.3.2 Migraciones SQL del core
- `db.php` sigue asegurando esquema base mínimo y, al final del bootstrap, ejecuta `MigrationRunner::applyPending(...)`.
- Las migraciones se almacenan por driver en:
  - `db/migrations/mysql/*.sql`
  - `db/migrations/sqlite/*.sql`
- El estado aplicado se registra en `schema_migrations` (evita re-ejecución por archivo ya aplicado).
- Orden de ejecución: alfabético por nombre de archivo; convención recomendada `YYYYMMDD_HHMMSS_descripcion.sql`.

### 4.4 Configuración
- Configuración sale del sidebar y se abre desde botón superior "Ajustes".
- Subsecciones actuales:
  - General
  - Módulos
  - API & Webhooks
  - Sidebar
  - Seguridad
  - Portal clientes
  - Auditoría
  - Temas
  - Usuarios
  - Grupos
  - Etiquetas de prospectos

### 4.5 Clientes
- Vista dual:
  - `modo=panel` (dashboard de KPIs)
  - `modo=lista` (tabla operativa)
- Operaciones: crear, editar, eliminar, importar desde Excel/CSV.
- Paginador con opciones 50, 100 y todo.
- Modal de visualización en modo perfil solo lectura.
- El alta/edicion usa un formulario lineal, ordenado por secciones y sin ocultar datos relevantes:
  - correo como identificador de portal para persona/autonomo, sin campo de usuario duplicado;
  - contraseña obligatoria al crear y opcional al editar (vacio conserva la existente);
  - bienvenida con enlace seguro por defecto y `portal_skip_welcome_email=1` para alta silenciosa;
  - empresas mantienen acceso delegado mediante representantes persona.
- Las cuentas de portal de cliente permanecen activas: el listado no ejecuta sincronizaciones masivas ni expone bloqueo/desbloqueo; la acción operativa es impersonar mediante `portal_impersonate.php`, que prepara/reactiva de forma puntual la cuenta objetivo.
- `portal_impersonate.php` ya no cambia sesión por `GET`: el `GET` muestra confirmación y solo el `POST` con `_csrf` válido ejecuta la impersonación.
- El inbound universal de comunicadores externos (`POST router.php?view=channels&action=inbound`) exige ya firma HMAC SHA-256 con secreto compartido (`CHANNELS_INBOUND_SECRET` o `CHANNELS_INBOUND_SECRET_{PROVIDER}`) antes de normalizar/persistir mensajes.
- Los módulos legacy con actions físicas expuestas por URL deben blindarse en origen; `broker_hipotecario`, `inventario`, `proveedores`, `correduria_seguros`, `docuinmo`, `energia`, `hospitality_ops`, `polizas` y el resto de módulos ya corregidos aplican cierre efectivo de método, sesión staff, permiso de módulo y política CSRF/origen. En `sistema_seguimientos`, `_common.php` fuerza ese mismo contrato para las actions internas declaradas en `manifest.json`.
- Regla viva para módulos nuevos:
  - si un módulo crea `actions/*.php` staff, debe nacer con guard común alineado al core real (`db.php`, `helpers.php`, `auth.php`, `GestorModulos`) y no depender de includes o helpers inventados;
  - el slug y los permisos de las actions deben salir del `manifest.json`;
  - `public_endpoints` y webhooks no se mezclan con el guard staff: requieren contrato de autenticación/firma propio y documentación explícita.

### 4.6 Prospectos
- Vista dual:
  - `modo=panel` por defecto con KPIs
  - `modo=lista` para operación diaria
- KPI destacado: tendencia de nuevos leads últimos 30 días (gráfica SVG).
- Operaciones: crear, editar, eliminar, convertir a cliente.
- Conversión crea registro en `clients` y marca prospecto como `convertido` con trazabilidad.
- El modal presenta identidad, contacto, relaciones, ubicacion, origen, estado, notas y etiquetas en un flujo visible y ordenado, sin colapsadores.

### 4.7 Etiquetas de prospectos
- Entidades:
  - `prospect_labels` (nombre + color)
  - `prospect_label_assignments` (N:M prospecto-etiqueta)
- Gestión desde ajuste dedicado.
- Asignación múltiple en formulario de prospecto.
- Render de badges de color en lista de prospectos.

### 4.8 Usuarios
- CRUD completo con modal.
- Validación DNI/NIE (permite vacío, bloquea valor inválido).
- Sugerencias de dirección en vivo usando Nominatim (OpenStreetMap).
- Persistencia de preferencia UI (`sidebar_colapsado`) por usuario en `user_settings`.
- Perfil de usuario con selector de avatar pregenerado (familias `tech` y `dots`) validado contra catálogo permitido.
- Persistencia de avatar en `users.avatar_style` y `users.avatar_seed` con refresco de sesión tras actualización de perfil.
- Render de avatar aplicado en:
  - listado de usuarios,
  - bloque de cuenta del sidebar inferior (`Mi perfil / Cerrar sesión`),
  - resultados de usuarios en `spotlight`.

### 4.9 Tareas y calendario
- Módulo `Tareas` operativo con creación, edición, eliminación, filtrado por texto/estado/fechas/etiqueta/asignado y render en tres modos:
  - `Lista` (tabla operativa),
  - `Resumen` (kanban por estado con drag and drop),
  - `Plan` (línea temporal con bloques por rango `inicio -> límite`).
- Formulario de tareas con búsqueda en vivo para vincular `prospecto` y/o `cliente`.
- Soporte de etiquetas de tareas:
  - catálogo administrable desde modal "Gestionar etiquetas",
  - alta/edición/baja con color,
  - asignación múltiple por tarea.
- Soporte de asignaciones múltiples de usuarios por tarea con visual de avatares en cascada.
- Módulo `Calendario` integrado con tareas y eventos comerciales:
  - tareas por vencimiento,
  - llegada de leads,
  - conversiones de prospecto a cliente.
- Las tareas se pueden marcar por `checkbox` y cambian de estado a `completada` o `pendiente` mediante acciones HTMX.
- En vista `Resumen`, el movimiento entre columnas persiste estado de forma server-side (`update_status`) y se refleja en `Lista` y `Plan`.
- El estado completado se refleja visualmente con tachado en todos los puntos de render:
  - listado de tareas,
  - vista de calendario,
  - perfil cliente 360 (agenda y mini calendario).

### 4.10 Cliente 360 y operación en lista
- El perfil completo de cliente (`detalle=1`) consolida información transversal: tareas, notas, staff asignado, etiquetas, hitos y representación.
- Soporte de cliente tipo `empresa` y `persona`, con relación de representantes:
  - una empresa puede tener uno o más representantes (clientes persona),
  - una persona puede representar varias empresas.
- En lista de clientes:
  - etiquetas visibles,
  - enlaces clickeables en nombre/email/teléfono/representante,
  - modo de vista avanzada con selección múltiple y acciones masivas.
- En cliente 360 (sección notas), cada nota muestra avatar del autor cuando existe usuario asociado.

### 4.11 Spotlight global
- La cobertura de búsqueda core se centraliza en `src/Search/SearchService.php`: usuarios, clientes, prospectos, tareas, notas, calendario, tickets, medios, intranet, pizarras, documentos comerciales, campañas y reservas.
- La navegación de resultados usa identificadores estables cuando existe detalle (`clientes`, `prospectos`, `tareas`, `notas`, `tickets`, `whiteboards`, campañas); no usa títulos como identidad.
- `focus_note=<id>` fuerza la carga de la nota core objetivo, evita que filtros/paginación la oculten y abre su modal de vista previa.
- Búsqueda global accesible desde cabecera con resultados etiquetados por entidad.
- Cobertura actual: usuarios, clientes, leads/prospectos y navegación directa al objetivo.
- El render de resultados respeta la estética del tema activo.
- Resultados de usuarios en spotlight incluyen avatar junto a nombre/correo/grupo.

### 4.12 Sistema de temas (actual y estrategia futura)
- Theme V2 tiene como base predeterminada `nexo-foundation`, un tema nativo claro, minimalista y empresarial. `ThemeManager` lo resuelve cuando no existe una elección válida; los temas ya seleccionados por usuario se mantienen.
- El runtime V2 se monta ya tanto en `admin.php` como en `portal.php` y en el formulario público de Formularios. Portal y público compilan los mismos tokens y recetas sin reutilizar el chrome de navegación staff.
- Los contratos reutilizables incorporan ahora superficie semántica de lista, columnas, estado vacío, selectores enriquecidos, datepickers, slideover y overlays; los temas deben variar mediante tokens/recetas, no selectores por `slug`.
- El resolvedor V2 normaliza automáticamente el primer plano de cada pareja contextual (canvas, navegación, botones, inputs, tarjetas, tablas, overlays y estados) a contraste WCAG AA 4.5:1. Conserva el fondo y el carácter cromático del tema; solo ajusta texto e iconos, o usa negro/blanco absoluto cuando la combinación original no es legible.
- `tests/themes_contract_test.php` bloquea regresiones de contraste en los pares contextuales obligatorios de todos los temas del catálogo.
- El sistema actual usa temas predefinidos administrados por catálogo interno; el cliente final solo selecciona un tema existente.
- Existe selector en configuración con vista previa de colores predominantes para decisión rápida.
- `index.php` expone tokens activos del tema como variables CSS globales (`:root`) para consumo uniforme entre utilidades Tailwind y estilos custom:
  - `--color-primary`, `--color-secondary`, `--color-tertiary`, `--color-neutral`, `--color-surface`, `--color-on_primary`.
- Pipeline de incorporación progresiva:
  - fuente: archivos `design.md`/`txt` con estructura homogénea,
  - transformación: script `scripts/import_themes_from_design.py`,
  - alta: registro en catálogo y disponibilidad en el selector.
- Estrategia futura recomendada:
  - mantener normalizado el contrato de tokens (color, tipografía, superficies, estados),
  - incorporar nuevos temas por lote sin romper los existentes,
  - validar contraste/accesibilidad antes de publicar en catálogo,
  - versionar cada tema importado para rollback seguro.

#### 4.12.1 Método manual de implementación de temas (base `design.md.glassline`)
- Archivo base recomendado: `PROMPTS/Temas/design.md.glassline.txt`.
- El archivo debe mantener frontmatter YAML inicial (`--- ... ---`) con claves estables:
  - `version`, `name`, `description`
  - `colors` (`primary`, `secondary`, `tertiary`, `neutral`, `surface`, `on-primary`)
  - `typography` (`display`, `h1`, `body`, `label`)
  - `rounded`, `spacing`, `components`
- Procedimiento manual estándar:
  1. Duplicar el archivo base y renombrar con el nuevo tema, por ejemplo: `PROMPTS/Temas/design.md.nuevo-tema.txt`.
  2. Ajustar únicamente valores de tokens (colores, tipografía, radios, spacing) sin cambiar la estructura de claves.
  3. Validar consistencia visual mínima:
     - contraste legible entre `primary`/`surface` y `secondary`/`neutral`,
     - `tertiary` reservado a acciones principales,
     - coherencia de `rounded` y `spacing` con el estilo del tema.
  4. Importar al catálogo interno:
     - vía script: `python scripts/import_themes_from_design.py` (flujo recomendado),
     - o alta manual equivalente en el catálogo que consume `ThemeManager`.
  5. Verificar en UI:
     - aparece en `configuracion_temas`,
     - muestra preview de colores,
     - al seleccionarlo, mantiene legibilidad en clientes/prospectos/tareas/calendario/spotlight.
- Regla operativa: no se expone editor de temas al cliente final; solo selección de temas predefinidos publicados por el equipo.

### 4.13 Módulos opcionales desinstalables
- El sistema soporta módulos externos desconectables/instalables con contrato en `modules/*/manifest.json`.
- El detalle técnico profundo de módulos opcionales (estructura, contratos, modelo de datos por módulo, deuda técnica y roadmap) se mantiene en `PROMPTS/modulos.txt`.

### 4.14 Notas 360 (core)
- Módulo `Notas` operativo como hub transversal con tres modos de visualización:
  - `Lista`,
  - `Cuadrícula`,
  - `Categorías`.
- Fuentes integradas en un único feed:
  - notas núcleo (`core_notes`),
  - descripciones de tareas (`tasks.description`) reflejadas como notas operativas,
  - notas históricas de cliente (`client_notes`),
  - entradas externas vía `upsert_external`.
- Relación contextual con negocio:
  - enlace opcional a `cliente`, `prospecto` y `tarea`,
  - asignación de usuarios responsables por nota.
- Trazabilidad comercial (interacción -> tarea):
  - las tareas creadas desde interacciones de cliente/prospecto incluyen contexto en `description` (resumen, siguiente paso y fecha de interacción),
  - cuando el esquema está migrado, `tasks` guarda origen estructurado por `source_type` y `source_id`.
- Operativa disponible:
  - crear/editar/eliminar notas core,
  - edición contextual de descripciones de tareas desde el propio módulo,
  - acciones masivas (eliminación y cambio de categoría),
  - filtrado por texto, categoría, origen, cliente, prospecto y asignado.

### 4.15 Campañas Email
- La vista funcional se expone en `mensajes.php` con naming de producto `Campañas Email`.
- El panel de audiencia usa filtros dinámicos (provincia, ciudad, etiquetas, segmentos) con refresco HTMX y estimación en tiempo real.
- Flujo base de campaña implementado:
  - selección visual de plantilla (`template_key`),
  - composición y guardado por `save_campaign`,
  - adjuntos opcionales (`attachments[]`) con validaciones de tamaño/extensión y almacenamiento en `uploads/email_campaigns/{YYYY}/{MM}`.
- Configuración SMTP integrada en modal:
  - persistencia en `settings` mediante `save_smtp`,
  - prueba técnica de envío con `test_smtp` (incluye validación de conexión/autenticación).
- El envío SMTP queda centralizado en `src/Mail/smtp_mailer.php`; este mismo motor lo usan:
  - `actions/mensajes/test_smtp.php`,
  - `src/Auth/password_reset.php` (recuperación de contraseña),
  - `modules/proposals/actions/send.php` (módulo de propuestas/campañas vinculadas).
- Los resultados de acciones devuelven `result_type` para render de feedback contextual (campaña guardada, SMTP guardado, prueba SMTP OK/error).

### 4.16 Portal de clientes (core)
- El acceso de cliente se separa del staff con entrypoint propio `portal.php`; `admin.php` queda reservado al shell staff.
- `index.php` actúa como puerta de entrada neutral y redirige según sesión activa:
  - sesión staff -> `admin.php`,
  - sesión cliente -> `portal.php`,
  - sin sesión -> selector visual de destino.
- Configuración operativa en `configuracion_portal_clientes`:
  - sincroniza cuentas de portal desde `clients` (`client_portal_sync_accounts_from_clients`),
  - permite bloquear/desbloquear login por cliente,
  - permite cambio manual de contraseña o envío de recuperación por email,
  - configura enganches visibles de `client.profile.panels` y su orden global.
- Vista de cuentas con paginación (`portal_page`, `portal_per_page`) para evitar desbordes en instalaciones con gran volumen.

### 4.17 Sidebar global configurable (core)
- `configuracion_sidebar` permite ajustar orden, jerarquía padre/hijo e icono de cada vista de menú.
- La persistencia se guarda en `settings.sidebar_menu_overrides_v1` mediante `actions/modulos/save_sidebar_menu.php`.
- `GestorModulos` aplica overrides sobre el menú efectivo y valida iconos contra catálogo permitido.
- Objetivo de diseño: desacoplar ajustes de navegación global del ciclo de instalación/desinstalación de módulos externos.

### 4.18 Auditoría core
- Tabla `core_audit_log` con actor (`staff`/`client`), tipo y nombre de evento, recurso afectado, IP, user-agent y metadata JSON.
- Captura automática:
  - login/logout staff (`auth.php`, `logout.php`),
  - login/logout cliente (`portal_auth.php`, `portal_logout.php`),
  - acciones POST staff en router (`audit_log_staff_action`).
- Sección `configuracion_auditoria` ofrece:
  - filtros por actor, evento, tipo, recurso y rango de fechas,
  - exportación CSV mediante `actions/configuracion/export_auditoria.php`.

### 4.19 Analítica Core y Centro de Seguridad
- Dashboard amplía métricas con:
  - embudo de conversión prospectos→clientes (global y 30d),
  - carga de trabajo por usuario (pendientes/vencidas/completadas),
  - latencia de primera respuesta en leads con sparkline 30 días.
- Centro de seguridad en `configuracion_seguridad`:
  - tabla de sesiones activas por usuario (IP, user-agent, timestamps),
  - cierre remoto de sesión por `session_id` (solo admins),
  - expiración automática por inactividad (>30 min) vía `SessionTracker`.

### 4.20 Medios (elFinder)
- Infraestructura `core_media`:
  - subida validada por MIME/tamaño,
  - almacenamiento en `/uploads/media/{YYYY}/{MM}/`,
  - miniaturas de imágenes (GD si disponible),
  - permisos por `access_scope` (`owner_admin`, `entity`, `public`),
  - agrupación lógica por carpeta/módulo (`module_key` + `folder`).
- Endpoints operativos del core:
  - `router.php?view=media&action=elfinder_connector`,
  - `router.php?view=media&action=resolve_from_path`,
  - `router.php?view=media&action=download`.
- Operativa UI:
  - biblioteca completa en sidebar (gestión de carpetas y archivos con elFinder),
  - selector flotante contextual desde entidades (cliente/prospecto/tarea/nota),
  - resolución automática de contexto sin pedir IDs técnicos al usuario.
- Integración de selección en formularios core:
  - acciones Medios en cabecera de perfiles de cliente y prospecto,
  - selectores contextuales en tareas y notas,
  - modal compartido `views/partials/media_picker_modal.php`.

## 5. Modelo de Datos (Resumen)
Tablas principales activas:
- `groups`
- `users`
- `clients`
- `prospects`
- `tasks`
- `task_labels`
- `task_assignments`
- `client_staff_assignments`
- `core_notes`
- `core_note_assignments`
- `client_notes`
- `prospect_labels`
- `prospect_label_assignments`
- `settings`
- `email_campaigns`
- `core_audit_log`
- `client_portal_accounts`
- `client_portal_mount_visibility`
- `password_reset_tokens`
- `modules`
- `module_group_access`
- `module_group_permissions`
- `user_settings`
- `jobs`                    [cola de trabajos asíncronos: payload JSON, available_at, reserved_at]
- `failed_jobs`             [trabajos fallidos con traza de error]
- `notifications`           [notificaciones in-app: user_id, type, message, href, is_read]
- `core_triggers`           [reglas automáticas por evento: condition_json, action, params, is_system]
- `active_sessions`         [seguimiento de sesiones activas staff por session_id con TTL]
- `core_media`              [biblioteca de archivos: path, mime, size, entidad y permisos]
- `mod_tickets`             [tickets core: asunto, estado, prioridad, cliente/contacto, asignación]
- `mod_ticket_messages`     [mensajes por ticket: cuerpo, autor, adjuntos/meta]
- `api_keys`                [credenciales REST: key_prefix CHAR(8), key_hash CHAR(64), scopes JSON, expires_at]
- `webhook_endpoints`       [URLs externas suscritas: secret CHAR(64), events JSON, last_triggered_at]
- `webhook_deliveries`      [historial de entregas: status ENUM(pending/sent/failed), attempts, next_retry_at]

Notas de esquema recientes:
- `tasks` incorpora trazabilidad de origen para seguimientos comerciales:
  - `source_type` (nullable),
  - `source_id` (nullable),
  - índices por campo y compuesto (`source_type`, `source_id`).

Compatibilidad:
- Bootstrap automático para MySQL (`DB_DRIVER=mysql`) y SQLite (`DB_DRIVER=sqlite`).
- `config.php` tiene MySQL como driver por defecto.

## 6. Estado Actual del MVP
Cobertura implementada:
- Core modular con activación/desactivación y matriz de permisos.
- Login/logout staff y cliente con enforcement de sesión por contexto.
- Sidebar dinámico, colapsable, persistido por usuario.
- Sidebar global configurable (orden, jerarquía e iconos) sin alterar instalación base de módulos.
- Configuración central con subsecciones operativas.
- Portal de clientes operativo con cuentas sincronizadas, bloqueo/desbloqueo y recuperación de contraseña.
- Auditoría core operativa con consulta filtrada y exportación CSV.
- Clientes funcional (panel + lista + CRUD + importación).
- Prospectos funcional (panel + lista + CRUD + conversión + etiquetas).
- Gestión de usuarios y grupos dentro de Configuración.
- Tareas funcional (lista + resumen kanban + plan temporal + filtros + CRUD + marcado por checkbox + etiquetas + asignaciones).
- Calendario funcional interconectado con tareas.
- Eventos de leads y conversiones visibles en calendario con badges por tipo.
- Notas 360 funcional (lista/cuadrícula/categorías, filtros avanzados, edición y operaciones masivas).
- Campañas Email funcional en nivel base (filtros de audiencia, guardado de campañas, SMTP configurable y prueba SMTP, adjuntos) con motor SMTP central compartido.
- Spotlight global operativo desde cabecera.
- Perfil de usuario enganchado a módulos core reales (Tareas, Campañas Email, Notas), sin placeholders de módulos no implementados.
- Topbar modular sincronizado por render parcial (`topbar_icons`) tras cada swap HTMX de contenido.
- Runtime HTMX/Alpine estabilizado para fragmentos dinámicos mediante `data-fragment-script` + ejecución post-swap en shell.
- Carga global de Font Awesome en `index.php` para render consistente de iconos `fa-*` usados por el núcleo y por módulos.
- Sistema de temas predefinidos operativo con selector y preview.
- Ciclo de vida de módulos externos implementado (instalar/activar/desactivar/desinstalar) con limpieza de rastro.
- Módulos opcionales documentados y gestionados fuera del núcleo en `PROMPTS/modulos.txt`.
- REST API v1 operativa con autenticación por API Key (Bearer/header), rate limiting PSR-16 y CORS.
- Recursos API: capacidades, clientes, prospectos, tickets y webhooks.
- Capa agentic v2 inicial operativa:
  - `runtime-profile`,
  - `knowledge`,
  - `knowledge/sections`,
  - `knowledge/changes`,
  - `instructions.md`,
  - `agent/memory`.
- Webhooks salientes operativos: firma HMAC-SHA256 (`X-CRM-Signature`), entrega asíncrona vía cola `jobs`, reintento con backoff [5min, 30min, 2h].
- UI de gestión de API Keys y Webhook Endpoints en `Configuración > API & Webhooks`.
- UI staff inicial de `Configuración > Agentes IA` operativa para perfiles, enlaces key/perfil, bloques de conocimiento y preview vivo de `runtime-profile` + `instructions.md`.
- Superficie de navegación agentic ampliada:
  - `agent/workspace` como mapa navegable del CRM para agentes,
  - `agent/search` como búsqueda transversal unificada sobre entidades core,
  - `agent/entities/{entity_type}/{id}` como punto canónico para abrir una entidad con contexto, enlaces, memoria reciente y `related_collections`,
  - `agent/related/{entity_type}/{id}/{collection}` como profundización relacional controlada sobre una entidad ya abierta, con `navigation_target` para fragmentos sin URL canónica propia,
  - servicio dedicado `src/Agent/AgentWorkspaceService.php` para resolver superficies, rutas UI/API y descubrimiento modular por tenant.
- Documentación API operativa y accesible desde administración (`/api/docs.php`, `/api/openapi.php`, `/api/guide.php`).
- Tickets migrado a core (fuera de `modules/`) con vistas y acciones propias en router core.
- Infraestructura de cola de trabajos asíncronos (`jobs`, `failed_jobs`) lista para workers.
- Tabla `notifications` activa y endpoint SSE (`sse.php`) con session lock eliminado; UI de campana pendiente.
- Notificaciones in-app operativas (campana/topbar, panel, marcado leído individual y masivo, helper `core_notify`).
- NEXHooks operativos (`add_hook`/`do_hook`) con UI slots y logic hooks en flujo core.
- Contrato de automatizacion modular operativo para modulos externos:
  - helper `app_module_automation()` con acciones canonicas (`notify_bell`, `create_task`, `create_note`, `create_calendar_event`, `fire_webhook`),
  - ciclo de vencimientos/recordatorios por hook `module.lifecycle.collect` ejecutado en `bin/cron_entry.php` con deduplicacion diaria,
  - primer uso sectorial combinado ya activo en `modules/energia`: renovaciones por cron + eventos inmediatos de contrato desde `save_contract.php`.
- Runtime de charts reusable operativo en shell staff:
  - dashboards core con charts activos en `dashboard`, `clientes`, `prospectos` y `tickets`.
- Carga condicional de primitives de formulario:
  - `core-asset-loader.js` deduplica dependencias de UI opcionales;
  - FilePond, Virtual Select, Flatpickr e IMask se descargan solo si el documento o un fragmento HTMX declara su primitive correspondiente;
  - los wrappers core conservan el contrato declarativo y se montan tras la descarga.
- Runtime ECharts diferido por viewport: los dashboards siguen declarando sus gráficas igual, pero el proveedor se solicita al aproximarse el primer contenedor visible; los navegadores sin `IntersectionObserver` conservan el fallback inmediato.
- GridStack deja de ser global: Intranet y Notas (`modo=cuadricula`) lo resuelven bajo demanda a través del cargador de assets.
- EditorJS y sus plugins se cargan bajo demanda desde `CoreRichEditor.createEditor()`, manteniendo las superficies existentes de notas, tareas, agenda, conocimiento, intranet, prospectos, tickets y pizarras.
- Motion y canvas-confetti se resuelven bajo demanda desde sus wrappers CoreMotion/CoreConfetti, preservando preferencias de reducción de movimiento y eventos de celebración.
- Layout editor reusable estabilizado con charts:
  - `views/partials/layout_profile_editor.php` desmonta charts durante edicion y los remonta al cerrar el editor.
  - compatibilidad de plantillas en ambos formatos (`breakpoints` y plano `columns/order/spans`).
- Core Triggers operativo (motor + UI de configuración + triggers de sistema bloqueados).
- Automatizador visual operativo como ruta principal para diseño de triggers, con simulación integrada y catálogo de nodos extensible (core + módulos).
- Analítica Core completada en dashboard (embudo, carga por usuario, latencia leads).
- Centro de Seguridad operativo (sesiones activas + cierre remoto por admin).
- Medios (elFinder) operativos como biblioteca central y selector contextual por entidad.
- CSS compilado con Tailwind CLI; content scans incluyen `views/**/*.php` con rebuild activo.
- `MigrationRunner` reforzado con try/catch + transacciones, evita bloqueos en arranque ante migraciones fallidas.
- Estabilidad de navegacion HTMX en shell staff reforzada:
  - eliminado refresco automatico de topbar tras cada swap de `#main-content` para evitar cancelaciones encadenadas,
  - sincronizacion de navegacion sidebar sobre `#main-content`.
- Sesiones y concurrencia reforzadas:
  - `SessionTracker` con upsert atomico (sin duplicados de `session_id`),
  - apertura de sesion en modo lectura en rutas/getters donde aplica para reducir contencion.
- Politica de migraciones operativa ajustada:
  - default runtime hacia ejecucion CLI (`MIGRATIONS_AUTO_RUN=cli`),
  - boton manual en `Configuracion > Seguridad` para ejecutar migraciones core en entornos self-hosted sin pipeline.

Pendiente para cierre de base MVP:
- Ampliar cobertura de pruebas automatizadas (backend + render HTMX crítico).
- Endurecer gestión de secretos en despliegue (protección de `.env` en servidor web + rotación de credenciales).
- Completar cobertura de auditoría para más operaciones de negocio (actualmente centrada en auth y POST staff).

## 7. Deuda Técnica y Riesgos
- Falta guía operativa de hardening de `.env` por servidor (Apache/Nginx/IIS) para impedir exposición accidental.
- Campañas Email ya opera con cola por campaña (`MailCampaignJob` + `email_campaign_deliveries`), pero falta dashboard dedicado de seguimiento histórico por destinatario/campaña.
- No hay suite de tests automatizados integrada en repo (validación actual manual/remota).
- La auditoría core ya existe, pero falta ampliar normalización de eventos por dominio de negocio (who/when/what detallado por entidad).
- La cola de trabajos (`jobs`) dispone de worker CLI (`bin/worker.php`) y jobs activos para webhooks/campañas; pendiente estandarizar operación en supervisor/systemd en todos los despliegues.
- Falta integrar validación automática del contrato OpenAPI (`api/openapi.json`) en CI para evitar desalineación con endpoints reales.
  - existe ya auditor local `php scripts/audit_api_openapi.php` para comparar rutas/métodos de `api/index.php` contra `api/openapi.json`.
- Manifest v2 de módulos externos no actualizado: falta soporte de campos `hooks`, `api_endpoints`, `cron_tasks` en `manifest.json`.
- Pendiente de cobertura modular:
  - ampliar providers `module.lifecycle.collect` al resto de modulos sectoriales con fechas de negocio (pilotos activos: `informatica_ti`, `servicios_recurrentes`).

## 7.1 Política de migraciones SQL (obligatoria)
- Alcance: aplica al núcleo CRM (`crm_core`) y a cualquier cambio SQL en tablas del sistema.
- Regla principal: todo cambio de esquema o seed técnica debe quedar en migración versionada.
- Definición de "cambio obligado a migración":
  - `CREATE/ALTER/DROP TABLE`,
  - índices, constraints, FK,
  - seeds base del sistema (catálogos/config de arranque).
- No aplica a inserts de operación normal de negocio (crear cliente/tarea/lead desde la app).
- Regla para trabajo con IA:
  1. si la IA modifica SQL de core, debe aplicar el cambio en la BD del entorno actual para validar,
  2. debe crear archivo de migración para instalaciones futuras (no basta con cambiar `db.php`),
  3. sin migración, el cambio se considera incompleto.
- Objetivo: garantizar que una instalación nueva siempre quede en el último estado estable sin depender de cambios manuales fuera de repo.

## 8. Instrucciones de Restauración
1. Verificar dependencias Composer:
   - `composer install`
2. Preparar entorno:
   - copiar `.env.example` a `.env` (opcional, recomendado para preconfigurar),
   - o ejecutar directamente `install.php` y completar el formulario.
3. Levantar servidor local:
   - `php -S localhost:8000`
4. Si es primera ejecución (`CRM_INSTALLED=false`), abrir `install.php` para completar instalación.
5. Acceder a `index.php` para elegir destino (`login.php` staff o `portal.php` cliente).
6. En cada arranque, `db.php` aplica migraciones pendientes de `db/migrations/<driver>/`.

## 9. Continuidad de Sesion
- La bitacora cronologica de sesion y proximos pasos se mantiene exclusivamente en:
  - `PROMPTS/bitacora_sesion.txt`
- El historial de cambios impactantes se mantiene exclusivamente en:
  - `PROMPTS/changelog_impacto.txt`
- Este documento (`PROMPTS/proyectotecnico.txt`) queda como snapshot tecnico ejecutivo estable (arquitectura, contratos y estado actual), sin bitacora incremental al final.




## 2026-05-22 - Store central de modulos/temas + onboarding CRM automatico
- Se incorpora producto de tienda central (unico servicio) desacoplado del deploy de tenants:
  - deploy script dedicado `docker/deploy_store.py` (bootstrap infra opcional + deploy store + edge Cloudflare/NPMplus).
  - stack independiente en `docker/store/`.
  - backend store en `docker/module_store/`.
- Dominios funcionales del mismo backend:
  - `store.<dominio>`: catalogo global.
  - `plugins.<dominio>`: filtro plugin.
  - `themes.<dominio>`: filtro theme.
- Flujo CRM -> Store en core:
  - nueva vista de Tienda en `views/modulos.php`.
  - acciones core: `store_catalog` e `install_from_store`.
  - cliente HMAC reutilizable `src/Marketplace/StoreClient.php`.
- Identidad de instancia CRM endurecida:
  - `crm_instance_id` persistido en `settings` via `src/Marketplace/Identity.php`.
  - se elimina dependencia operativa de `MODULE_STORE_CRM_ID` editable por operador.
- Registro automatico del tenant en Store durante deploy:
  - `docker/deployer_local.py` registra CRM contra `/api/v1/crm/register` usando token admin de store cuando esta configurado.
- Store MVP completo con publicacion supervisada:
  - registro/login publisher, envio ZIP + metadata + portada + pricing.
  - panel admin para descargar, validar manualmente y aprobar/rechazar.
  - publicacion conserva autoria (`developer_name`, `developer_email`).
  - notificaciones email por SMTP reutilizando `docker/.env.tools`.
- SSO CRM -> Store habilitado:
  - token de acceso corto por `/api/v1/crm/sso-token`.
  - login federado en `/sso/login` con redireccion por tipo (`plugin|theme|all`).

## 2026-05-22 - Base UI global local para reemplazo de formularios rígidos
- Se integra stack JS local y global en shell staff para escalabilidad del core:
  - Editor.js (editor por bloques),
  - Tagify (tags/multi valor),
  - FilePond (subida masiva de imagenes con preview).
- Assets y wrappers core:
  - `assets/vendor/editorjs/*`
  - `assets/vendor/tagify/*`
  - `assets/vendor/filepond/*`
  - `assets/js/core-rich-editor.js`
  - `assets/js/core-tagify.js`
  - `assets/js/core-filepond.js`
- Primera migracion funcional en core:
  - `views/notas.php` reemplaza editor rígido del modal principal por Editor.js.
  - `actions/notas/create.php` y `actions/notas/update.php` soportan `content_json` + fallback `content`.
  - migracion SQL `20260522_000074_add_core_notes_content_json` (mysql/sqlite).
- Regla de arquitectura:
  - los modulos externos no incorporan librerías UI propias para estos casos; consumen capacidades globales provistas por core.

## 2026-05-23 - Decision arquitectonica: UI primitives oficiales del core
- Se declara oficialmente `Editor.js` + `Tagify` como primitives de UI del CRM core (staff shell).
- Alcance obligatorio:
  - nuevas pantallas core con texto enriquecido deben usar `CoreRichEditor`,
  - nuevos campos de tags/multi-select/busqueda deben usar `CoreTagify`.
- Gobernanza de migracion:
  - migracion incremental por vistas (como en Notas), evitando cambios masivos no validados,
  - mantener compatibilidad transitoria en backend (`fallback` de campos legacy) hasta cierre por modulo.
- Prioridad de ejecucion siguiente:
  1) `views/tareas.php`
  2) `views/partials/clientes/detalle.php` (bloques de notas/comentarios)
  3) `views/prospectos.php` (zonas homólogas)

## 2026-06-04 - FilePond core offline para imagenes
- Se incorpora `FilePond` autoalojado en el shell staff como primitive oficial para subida masiva de imagenes.
- Capa tecnica activa:
  - vendors locales en `assets/vendor/filepond/*`,
  - wrapper `assets/js/core-filepond.js`,
  - estilos `assets/css/core-filepond.css`.
- Contrato de uso:
  - `input[type="file"][data-core-filepond]`
  - montaje automatico en `DOMContentLoaded` y tras `htmx:afterSwap`
  - modo por defecto sin endpoint nuevo:
    - `storeAsFile=true`
    - `instantUpload=false`
    - reutiliza formularios `multipart/form-data` existentes
- Capacidades activas:
  - multiples archivos,
  - drag and drop,
  - validacion de tipo y tamano,
  - preview de imagen,
  - soporte opcional futuro para endpoints async via `data-core-filepond-*-url`.
- Primera integracion real:
  - `modules/real_estate/views/form.php` usa `CoreFilePond` en la galeria del inmueble.
  - `modules/real_estate/actions/upload_image.php` valida MIME, tamano maximo y contenido real de imagen.
Actualizacion 2026-05-24 - Ideas (Whiteboards) core + enlaces publicos readonly
- Se incorpora modulo core `Ideas` (`view=whiteboards`) como capacidad oficial de tableros visuales offline.
- Editor visual basado en Excalidraw local (sin CDN), con guardado en `scene_json` y apertura fullscreen.
- Metadata de tablero integrada en modal con:
  - titulo, cliente, lead,
  - descripcion enriquecida,
  - miembros con permiso de edicion via Tagify.
- Permisos:
  - edicion por creador/participantes,
  - override admin para editar/eliminar tableros de terceros.
- Comparticion externa:
  - enlaces publicos de solo lectura por token revocable:
    - crear/regenerar/revocar enlace desde lista,
    - visor publico `public_whiteboard.php?t=...`.
- Librerias Excalidraw:
  - carga local desde `media/whiteboards-library/*.excalidrawlib` para uso portable.

Actualizacion 2026-05-24 - GridStack reusable (Intranet + Notas Sticky)
- GridStack local se consolida como patron de layout para pantallas tipo tiles del core.
- Implementaciones actuales:
  - `view=intranet`: layout editable (grupo/personal) con permisos.
  - `view=notas&modo=cuadricula`: sticky con drag y `disableResize=true`.
- Regla contractual de persistencia:
  - layouts UI se guardan en `user_settings` con clave `ui_layout_*`.
  - caso activo: `ui_layout_notes_sticky_v1`.
- Regla de permisos:
  - reorganizacion de tiles condicionada a permiso granular `*.layout_editar`.

## 2026-05-25 - Intranet tiles + Propuestas/Presupuestos + sincronizacion calendario + automatizador visual
- Se consolida `Intranet` como modulo core de noticias tipo tiles sobre `GridStack` (layout compartido por grupo y personal por usuario).
- Se estabiliza `Pizarra` (antes Ideas) como editor visual offline en fullscreen con metadatos, permisos por miembros y enlace publico readonly.
- Se consolida sincronizacion externa de calendario por feed ICS tokenizado (Google/Outlook/Apple) sin OAuth obligatorio por usuario.
- Se fortalece `Automatizaciones` como experiencia principal del core, manteniendo compilacion al motor actual de `core_triggers`.
- Se incorpora `Gestion > Propuestas y presupuestos` como capacidad core (fase 1) con:
  - flujo propuesta -> presupuesto,
  - editor tipo hoja con `Tabulator` local,
  - preview de documento y exportacion PDF offline,
  - envio por correo usando SMTP del CRM,
  - descuentos por linea y descuento global (porcentaje o fijo).
- Regla de portabilidad reafirmada:
  - librerias UI/edicion usadas por core quedan locales en repo (sin dependencia de CDN para operativa principal).

## 2026-06-03 - Automatizaciones guiadas + documentos comerciales integrados
- `Automatizaciones` deja de presentarse como builder tecnico principal:
  - panel separado en `Panel`, `Automatizaciones` y `Operacion`,
  - diseñador oculto fuera de la navegacion principal y abierto solo en crear/editar,
  - modo simple guiado con 3 pasos fijos y dry-run en modal.
- El motor core de automatizacion queda alineado con la UI real:
  - `AutomationEngine` ya no depende de `prospects.updated_at` inexistente para `prospect.inactive_72h`,
  - `TriggerEngine` acepta payload legacy/nuevo (`stage`/`lifecycle_stage`, `content`/`note`),
  - el tracing registra `executed`, `no_op` y `failed` con mensaje real.
- `Operacion` separa ejecucion manual de:
  - senales (`AutomationEngine`),
  - riesgo de inactividad (`InactivityRiskService`).
- `Gestion > Propuestas y presupuestos` evoluciona funcionalmente:
  - formulario de creacion prioriza titulo, cliente/prospecto, validez y descripcion,
  - selector de validez con calendario propio y default `hoy + 15 dias`,
  - asistente IA por lotes para conceptos,
  - export PDF mas limpia para cliente final,
  - los presupuestos incorporan hilo interno staff (`core_budget_thread_messages`) mostrado en el mismo modal de preview con scroll interno,
  - la tabla de presupuestos muestra ya contador de chat para detectar actividad antes de abrir el documento,
  - historial de propuestas/presupuestos visible desde ficha de cliente y lead.

## 2026-05-26 - Sidebar unificado (clickup/legacy/movil) + versionado update tenants
- UI core:
  - branding del CRM unificado por logo SVG configurable (`business_logo_path`) en sidebar clickup, sidebar legacy y cabecera movil.
  - contraste del logo adaptativo por tema para mantener legibilidad en temas claros/oscuros.
  - flyouts de sidebar clickup simplificados retirando iconografia de fondo para priorizar texto de acciones/recientes.
- Runtime UI:
  - hardening de `CRMCharts` (ApacheCharts) para evitar fallos por datos incompletos (`undefined.toString`) en paneles.
- Operacion Docker multi-tenant:
  - `docker/update_tenants.py` sincroniza `APP_VERSION` de cada `.env.crm` desde `docker/tenant/.env.crm.example` en cada update, y refuerza esa sync antes del correo al cliente.
  - objetivo: version visible en ajustes del tenant y version enviada por email siempre alineadas con el release template.

## 2026-05-27 - IA utilitaria + contratos externos + flujo Nuevo global
- Se consolida regla global de navegacion de creacion:
  - las acciones `Nuevo` (top header y vistas internas) deben abrir formulario real de creacion en contexto operativo (lista/form), nunca redirigir a dashboard de modulo.
  - patron canonico activo: `router.php?view=<modulo>&modo=lista&open_create=1`.
- Se estabiliza `modules/contracts` como modulo legal operativo:
  - formulario con `EditorJS` (`content_json`) y plantilla estandar de contrato renderizada por variables de empresa/cliente.
  - vista previa integrada en split pane (Split.js local offline reusable).
  - IA utilitaria en contrato:
    - accion `Mejorar` (redaccion),
    - accion `Disenar Pro` (html visual),
    - accion `Asistente` (copilot guiado para usuario no tecnico).
  - firma externa por enlace tokenizado con expiracion, bloqueo por intentos/rate-limit y auditoria.
  - registro de PDF firmado en `core_media` y descarga posterior desde CRM.
- Panel de contratos reforzado para operativa masiva:
  - busqueda, filtros por estado/vencimiento y KPIs (`total`, `draft`, `signed`, `expired`, `due_30`).
- IA core:
  - proveedor DeepSeek actualizado a modelos `deepseek-v4-flash` y `deepseek-v4-pro`.

## 2026-05-29 - PineUI core, hover cards y rating persistente
- Se consolida una capa UI core reusable para interacciones tipo PineUI:
  - `assets/js/core-pines.js`
  - `assets/css/core-pines.css`
- Se estandariza `Hover Card` por entidad con contrato unificado:
  - tipos activos: `client`, `prospect`, `user`.
  - endpoint interno unico: `router.php?view=hover_card`.
- El rating de entidades deja de ser estado local y pasa a persistencia central en DB:
  - tabla `core_entity_ratings` con unicidad por (`entity_type`, `entity_id`).
  - el dato se propaga a tarjetas hover y fichas 360 (cliente/prospecto).
- Sidebar ClickUp evoluciona a navmenu visual unificado (`core-pines-navmenu`) en:
  - flyouts principales,
  - menu "Mas",
  - menu de usuario.
- Regla de arquitectura activa:
  - nuevos componentes contextuales de perfil/entidad deben reutilizar contrato hover card + rating DB en lugar de estados front aislados.

## 2026-06-04 - Modulo externo `real_estate` (iteracion 1: cartera + mapa + ficha publica)
- `modules/real_estate` evoluciona desde CRUD basico a primera capa operativa para gestor inmobiliario.
- Capacidades activas tras esta iteracion:
  - cartera staff con patron core de tabla:
    - toolbar a la derecha,
    - filtros reales,
    - panel de columnas,
    - footer con paginacion/resumen;
  - ficha de inmueble ampliada con:
    - slug,
    - visibilidad,
    - agente responsable,
    - zona/barrio/provincia/codigo postal,
    - geolocalizacion Leaflet,
    - atributos comerciales y tecnicos;
  - vista staff `re_map` para explotar cartera geolocalizada;
  - portal publico `inmuebles` con listado y ficha individual por `slug`.
- Contrato tecnico interno del modulo:
  - helper comun `modules/real_estate/lib.php`,
  - autoajuste de schema en runtime para compatibilidad con instalaciones previas del modulo.
- Datos funcionales nuevos en `mod_re_properties`:
  - `slug`, `visibility_state`,
  - `postal_code`, `province`, `neighborhood`, `zone_label`,
  - `latitude`, `longitude`,
  - `agent_user_id`,
  - `year_built`, `floor_label`, `energy_rating`,
  - `has_elevator`, `has_terrace`, `has_parking`, `has_storage_room`,
  - `is_exclusive`,
  - `captured_at`.
- Decision de arquitectura vigente para las siguientes iteraciones del modulo:
  - mapa y territorio como capa principal de diferenciacion,
  - futuras capas sobre este baseline:
    1) zonas objetivo dibujables,
    2) demandas y matching,
    3) visitas/ofertas/reservas/cierre.

## 2026-06-07 - Familia `erp_logistica_*` (iteracion 1 real sobre catalogo, ventas y almacenes)
- Se abandona el estado `placeholder puro` en tres modulos base:
  - `erp_logistica_catalogo`
  - `erp_logistica_ventas`
  - `erp_logistica_almacenes`
- Estrategia aplicada:
  - mantener la modularidad por dominio,
  - evitar un `erp_core` adicional en esta fase,
  - compartir entidades reales mediante tablas ERP comunes consumidas por varios modulos.
- Tablas ERP introducidas:
  - `erp_product_categories`
  - `erp_product_brands`
  - `erp_products`
  - `erp_sales_orders`
  - `erp_sales_order_lines`
  - `erp_warehouses`
  - `erp_stock_balances`
  - `erp_stock_movements`
- Regla de compatibilidad:
  - los modulos autoaseguran schema en runtime con `lib.php` propio antes de leer o guardar.
  - esto evita depender de reinstalacion inmediata del modulo para empezar a operar.
- Flujo funcional minimo ya activo:
  1) alta rapida de producto en `catalogo`,
  2) alta rapida de pedido enlazando `clients` + `erp_products` en `ventas`,
  3) alta de almacen y ajuste de saldo sobre producto en `almacenes`.
- Interconexion declarativa actualizada:
  - `erp_logistica_ventas` depende de `erp_logistica_catalogo`.
  - `erp_logistica_envios` depende explicitamente de `erp_logistica_almacenes` y `erp_logistica_ventas`.
- Deuda funcional pendiente de la familia ERP:
  - multilinia real en pedidos,
  - reservas/descuento automatico de stock,
  - expediciones desde pedido,
  - TPV consumiendo el mismo modelo.

## 2026-06-12 - Core UI homogéneo, IA utilitaria y ciclo de vida modular endurecido
- El core staff consolida una pasada transversal de homogenizacion responsive y visual sobre vistas oficiales:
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
- Se fijan helpers del shell para proteger la composicion entre movil y desktop cuando el build no resuelve bien variantes responsive:
  - `crm-mobile-fill`
  - `crm-mobile-row`
- El shell movil real (`sidebar legacy`) expone ya accesos visibles a:
  - `Mi perfil`
  - `Configuracion`
  - `Modulos` (segun permisos)
- `Intranet` deja de ser una excepcion visual del core y adopta:
  - `module_hero`,
  - toolbar compacta,
  - filtros plegados,
  - tiles homogenizadas,
  - cache-busting por `filemtime`.
- El boton contextual IA (`ai-util-btn`) pasa a primitive global del core en `assets/css/core-pines.css` y deja de depender de estilos locales.
- El ciclo de vida de modulos externos se endurece en `GestorModulos`:
  - instalacion en cascada por `depends_on`,
  - activacion con reactivacion de dependencias instaladas,
  - desactivacion en cascada,
  - desinstalacion en cascada con hijos y dependencias huerfanas,
  - comparacion de dependencias normalizada por slug.

## 2026-06-12 - Barrido preventivo de modulos externos con dependencias
- Se revisan modulos externos actuales con `depends_on` para asegurar que toda tabla creada por `install.sql` tenga `DROP` en `uninstall.sql`.
- Se corrigen omisiones reales en:
  - `fichador`
  - `taller_reparaciones`
  - `proveedores` (SQLite)
  - `sistema_seguimientos` (MySQL/SQLite)
- Objetivo arquitectonico:
  - evitar errores FK `1451`,
  - evitar falsos bucles de desinstalacion,
  - hacer fiable el ciclo de vida global de modulos.
- El barrido final automatizado queda limpio para todos los modulos con `depends_on`.

## 2026-06-12 - Modulo `real_estate` y familia `erp_logistica_*` en estado operativo ampliado
- `real_estate` deja de ser un CRUD de inmuebles:
  - cartera staff con patron core,
  - ficha ampliada,
  - mapa staff,
  - geocodificacion asistida,
  - portal publico por `slug`,
  - `FilePond` selfhosted para media.
- La familia `erp_logistica_*` deja de ser MVP parcial y pasa a circuito conectado:
  - `catalogo`: maestros + packs + precios,
  - `ventas`: multilinea, reservas, devoluciones por linea, fidelizacion automatica, fichas inline,
  - `almacenes`: movimientos completos, ubicaciones, putaway, saldo por ubicacion y picking,
  - `envios`: expedicion parcial por lineas, trazabilidad, garantias y ficha inline,
  - `pos`: `TPV` y `Kiosko` sobre el mismo modelo,
  - `ERP Dashboard`: KPIs, focos operativos y control de integridad.

## 2026-06-16 - Modulo externo `hospitality_ops` (mini PMS base)
- Se incorpora `modules/hospitality_ops` como nuevo modulo externo para gestion hotelera ligera y multi-sitio.
- La primera iteracion funcional ya deja creados:
  - manifiesto portable,
  - SQL de instalacion/desinstalacion MySQL y SQLite,
  - helper comun de dominio,
  - mount de sidebar,
  - vistas staff para:
    - operaciones,
    - estancias,
    - calendario,
    - llegadas y salidas,
    - habitaciones,
    - bloqueos.
- Entidades activas de esta iteracion:
  - `res_properties`
  - `res_unit_types`
  - `res_units`
  - `res_reservations`
  - `res_maintenance_blocks`
- Decisiones de arquitectura vigentes:
  - la reserva se trata en V1 como estancia operativa unica, sin tabla separada de stay real;
  - el calendario propio del modulo es la fuente de verdad, no el calendario core;
  - la futura domotica/accesos (`TTLock` u otros) queda prevista como subsistema desacoplado, no como acoplamiento directo de `res_reservations`.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion operativa sobre calendario y limpieza)
- El modulo ya soporta navegacion contextual real desde el planner:
  - click en fecha libre -> alta de estancia con fechas prellenadas,
  - click en evento reserva/bloqueo -> apertura de su edicion contextual.
- Se incorpora la primera capa operativa de limpieza sin nueva tabla:
  - `hospitality_ops_limpieza` lista unidades con limpieza pendiente o con salida del dia,
  - el estado se gobierna sobre `res_units.clean_status`,
  - la unidad puede transicionar entre:
    - `pending`
    - `in_progress`
    - `done`
    - `reviewed`
- Esta decision mantiene la iteracion ligera y evita sobredisenar housekeeping antes de validar el flujo real.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 4: transiciones operativas y base de accesos)
- `hospitality_ops` ya no se queda en CRUD de reserva/unidad:
  - `Estancias` y `Llegadas y salidas` disparan `check-in` y `check-out` reales,
  - `Dashboard` refleja mejor la operativa diaria con pendientes de check-in, salidas y limpieza,
  - la unidad cambia de estado junto con la estancia para que operacion, housekeeping y accesos compartan la misma verdad.
- Reglas operativas ya fijadas:
  - `check-in`:
    - reserva -> `checked_in`
    - stay_status -> `checked_in`
    - unidad -> `occupied`
    - clean_status -> `not_required`
  - `check-out`:
    - reserva -> `checked_out`
    - stay_status -> `checked_out`
    - unidad -> `pending_cleaning`
    - clean_status -> `pending`
    - expira credenciales de acceso abiertas de la reserva
- Base estructural nueva para accesos/domotica:
  - `res_access_devices`
  - `res_access_credentials`
  - `res_access_logs`
- Decision arquitectonica vigente:
  - antes de integrar `TTLock`, conviene cerrar primero una capa manual de accesos;
  - eso permite validar ventanas de validez, revocacion y trazabilidad sin depender todavia de APIs externas.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 5: accesos manuales operativos)
- Se habilita ya la primera capa staff de accesos sobre el schema preparado en la iteracion anterior:
  - vista `Accesos`,
  - CRUD basico de dispositivos,
  - alta de credenciales manuales,
  - revocacion o expiracion directa,
  - bitacora tecnica reciente.
- Valor tecnico de esta pasada:
  - fija el contrato real de dominio antes de hablar con `TTLock`,
  - evita que la futura integracion API dicte prematuramente la forma del modelo,
  - deja aislado el problema en dos capas:
    - dominio local de acceso,
    - adaptador de proveedor.
- Siguiente paso de ingenieria recomendable:
  - anadir sincronizacion real con proveedor usando `provider_key`, `external_device_id` y `external_credential_id`,
  - registrar resultado tecnico en `res_access_logs` por cada llamada remota.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 6: primer adaptador TTLock)
- La integracion `TTLock` queda ya viva en un primer nivel util:
  - configuracion y prueba de conexion desde la vista `Accesos`,
  - obtencion/refresh de token contra la API oficial,
  - provision y borrado remoto de PINes sobre locks remotos,
  - sync manual de registros recientes por dispositivo.
- Alcance tecnico cerrado de esta pasada:
  - solo se soporta de momento `keyboardPwd/add`, `keyboardPwd/delete`, `lock/list` y `lockRecord/list`,
  - el flujo usa `addType=2` y `deleteType=2`, por tanto presupone gateway o soporte remoto equivalente en el lock.
- Riesgo/control explicitado:
  - no se fuerza provision remota para tipos que todavia no tienen contrato cerrado (`digital_key`, `physical_key`);
  - si la API remota falla, el dominio local conserva la credencial y la marca como `failed`, dejando traza en `res_access_logs`.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 7: descubrimiento TTLock)
- Se resuelve el primer problema real de onboarding:
  - traer locks desde la cuenta `TTLock`,
  - sugerir unidad local por nombre/codigo,
  - importar o remapear el lock sin salir del CRM.
- Valor tecnico de esta pasada:
  - reduce el alta manual repetitiva de `lockId`,
  - mantiene el control del staff sobre el mapeo final,
  - deja un contrato limpio para futuras importaciones masivas o reconciliacion automatica.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 8: sync masiva y conciliacion TTLock)
- Se cierra una primera vuelta operativa sobre el proveedor:
  - sync masiva de actividad reciente por dispositivos `ttlock`,
  - conciliacion de PINes remotos hacia el modelo local.
- Valor tecnico de esta pasada:
  - baja la brecha entre lo remoto y lo local cuando hubo alta fuera del CRM,
  - deja preparada una futura auditoria mas rica sin reabrir el modelo.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 9: access journey)
- Se incorpora la primera capa de comunicacion de acceso:
  - guias de acceso por unidad,
  - plantillas HTML/texto por evento,
  - envio manual por reserva.
- Valor tecnico de esta pasada:
  - desacopla la experiencia de acceso del proveedor,
  - permite resolver PIN remoto o fallback manual con la misma plantilla,
  - deja preparado el salto a automatizacion por eventos cuando toque.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 10: primer motor de eventos)
- Se activa la primera automatizacion segura:
  - envio al crear reserva (`booking_confirmed`) si existe plantilla,
  - envio al check-in (`checkin_ready`) si existe plantilla,
  - procesador manual de `pre_arrival_24h`.
- Se añade preview rica para que el staff vea exactamente lo que saldra antes de enviar.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 11: cron unificado)
- El modulo ya no necesita cron propio:
  - se engancha al entrypoint unificado del CRM en `bin/cron_entry.php`,
  - devuelve su bloque `hospitality_ops` dentro del JSON operativo del cron.
- Jobs programados actuales del modulo:
  - automatizacion de mensajes (`pre_arrival_24h` y futuros eventos batch),
  - sync ligera TTLock opcional sobre dispositivos ya mapeados.
- Flags de control vigentes:
  - `HOSPITALITY_OPS_CRON_ENABLED`
  - `HOSPITALITY_OPS_MESSAGE_AUTOMATION_ENABLED`
  - `HOSPITALITY_OPS_TTLOCK_BULK_SYNC_ENABLED`
- Decision de arquitectura vigente:
  - unificar cron evita runners paralelos, reduce friccion operativa y permite observabilidad unica;
  - el modulo solo expone `hos_run_scheduled_jobs()` y delega la orquestacion al core.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 12: auditoria TTLock)
- Se incorpora una primera capa visible de observabilidad operativa en `Accesos`:
  - auditoria por dispositivo `ttlock`,
  - comparativa local/remoto de credenciales activas,
  - ultimo sync, ultima conciliacion y fallos recientes.
- La pasada no introduce tablas nuevas:
  - reutiliza `res_access_credentials`,
  - reutiliza `res_access_logs`,
  - consulta estado remoto bajo demanda via API `TTLock`.
- Regla de implementacion vigente:
  - los conteos de registros remotos se interpretan de forma heuristica desde el ultimo payload sincronizado;
  - la verdad contractual sigue estando en la comparativa de credenciales y en la bitacora tecnica.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 13: remediacion guiada TTLock)
- La auditoria ya no se queda en diagnostico:
  - añade `Reparar`, `Sync` y `Conciliar` por dispositivo,
  - unifica la logica de sync y conciliacion en helpers de dominio reutilizables.
- `repair_ttlock_device` ejecuta:
  - sync de registros remotos,
  - conciliacion remoto -> local,
  - reauditoria inmediata,
  - sugerencia operativa final segun descuadres restantes.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 14: reparacion fina por credencial)
- Se baja el nivel de remediacion desde dispositivo a credencial:
  - una credencial `ttlock` sin `external_credential_id` puede intentar vincularse por `PIN`, etiqueta o ventana de validez;
  - una credencial ya enlazada puede resincronizar sus datos desde remoto;
  - si el remoto ya no existe, la credencial local activa se degrada a `expired` con traza tecnica.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 15: trazabilidad del acceso enviado)
- Se cierra el bucle entre accesos y comunicaciones:
  - `res_message_deliveries` guarda snapshot del acceso enviado,
  - la vista `Comunicaciones` marca entregas cuyo PIN ya no coincide con el vigente,
  - el staff puede reenviar una entrega reutilizando la misma plantilla.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 16: autoenvio por cambio de acceso)
- La capa de reparación ya puede cerrar el bucle sin intervención manual:
  - si el acceso cambió y el último delivery quedó desfasado,
  - y la reserva está cerca de la llegada o ya en `checked_in`,
  - se dispara automáticamente el evento `access_changed` si existe plantilla activa.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 17: alertas visibles operativas)
- Se añade una capa de visibilidad staff directa:
  - `Dashboard` muestra incidencias de acceso pendiente de comunicar,
  - `Llegadas y salidas` resalta la reserva afectada dentro del flujo diario,
  - si existe delivery reutilizable, el reenvío manual queda accesible desde la propia vista operativa.

## 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 18: drill-down por propiedad)
- La vista `Operaciones` evoluciona hacia bandeja:
  - filtro por propiedad,
  - filtro por motivo de alerta,
  - agrupación KPI por propiedad para incidencias de acceso cambiado.
- 2026-07-04: arranca `CoreChat` como capacidad nativa del core. Ya existe base de datos propia para canales, topics, mensajes, menciones, notificaciones, eventos y agentes, más launcher flotante global, vista completa `admin.php?view=corechat`, carga de estado inicial y detalle de topic.
- 2026-07-04: Tiptap queda integrado como editor real del composer de CoreChat. El flujo ya soporta lookup de menciones (`@usuario`, `@tarea`, `@nota`), serialización JSON/HTML/texto y persistencia inicial de mensajes con chips reactivos de entidad.
- 2026-07-04: CoreChat incorpora polling incremental de topic sobre `chat_events`. Publicar mensajes emite `message.posted`, el frontend consulta `events_since` y recarga silenciosamente la conversación. En paralelo, un refresco suave del detail mantiene al día el estado de menciones vivas aunque Echo aún no esté activado.
- 2026-07-05: CoreChat añade hashtags empresariales persistidos. El editor sugiere `#` existentes, `message_post` sincroniza `chat_hashtags/chat_message_hashtags`, cada topic muestra nube superior de tags y `topic_detail` soporta filtro por hashtag con alcance `topic`, `canal` o `global`.
- 2026-07-05: CoreChat incorpora además una búsqueda superior mínima de texto y `#hashtag`, reutilizando `topic_detail` con parámetro `search` y el mismo selector de alcance `topic/canal/global`.
- 2026-07-05: CoreChat reduce coste de primera carga con ventana reciente + `Cargar más mensajes` por `before_message_id`, preservando scroll al prepender mensajes antiguos.

## 2026-07-04 - Motor empresarial de temas / contrato v2
- El sistema de temas dispone de una capa arquitectónica v2 separada:
  - `ThemeSchema`: defaults legacy y presets estructurales;
  - `ThemeValidator`: contrato y rechazo de claves/valores inseguros;
  - `ThemeResolver`: herencia, aliases de referencias y detección de ciclos;
  - `ThemeCompiler`: documento resuelto a variables CSS deterministas.
- El contrato formal vive en `resources/schemas/theme-v2.schema.json`.
- Compatibilidad:
  - `ThemeManager` sigue entregando `tokens` legacy a `admin.php`,
  - expone el documento completo bajo `resolved`,
  - los temas sin `schemaVersion: 2.0` heredan `legacy-default`,
  - no hay cambio visual en producción hasta integrar explícitamente la salida v2.
- Verificación contractual: `php tests/themes_contract_test.php`.

## 2026-07-04 - Motor empresarial de temas / presets y laboratorio
- Presets estructurales registrados:
  - `enterprise`,
  - `editorial`,
  - `soft-saas`,
  - `industrial`,
  - `glass`,
  - `minimal`,
  - `terminal`.
- Los presets controlan únicamente capacidades declarativas conocidas: foundations, recipes de componentes y recipes de layout; un JSON no puede introducir CSS o plantillas PHP arbitrarias.
- `views/configuracion_temas.php` incorpora un laboratorio que carga `theme_preview.php` dentro de un iframe:
  - requiere sesión staff y permiso `crm_core/configuracion_temas.ver`,
  - no persiste tema ni preset,
  - permite combinar paleta y preset para comparar geometría, densidad y composición.
- Rollout:
  - el flag nació con valor `0` durante la fase declarativa y queda habilitado por defecto desde la migración transversal del runtime,
  - cuando se active publicará las variables `--ds-*` resueltas junto a los aliases legacy,
  - todavía no sustituye las primitives visuales productivas.

## 2026-07-04 - Tema canónico `Atlas Command 2.0`
- `themes/atlas-command.json` es la referencia oficial inicial para Theme 2.0.
- Identidad:
  - nombre: `Atlas Command 2.0`,
  - slug: `atlas-command`,
  - preset base: `enterprise`,
  - contrato: v2 nativo.
- Cobertura contractual:
  - foundations primitivas completas,
  - tokens semánticos de superficies, contenido, acciones, bordes, estados, navegación y datos,
  - tokens de button, input, card, table, badge, modal, sidebar, topbar, dropdown, tooltip, toast y chart,
  - recipes de componentes,
  - recipes de shell, dashboard, formularios, tablas y detalle.
- Debe usarse como plantilla de referencia para nuevos temas y como mapa de destino al migrar temas legacy.

## 2026-07-04 - Theme Runtime v2 / migración transversal inicial
- Activación:
  - solo para temas con `resolved.compatibility=native`,
  - controlada por `THEME_DESIGN_SYSTEM_V2_ENABLED`,
  - habilitada por defecto,
  - rollback operativo fijando el flag a `0`.
- `admin.php` publica:
  - variables compiladas `--ds-*`,
  - `data-ds-v2`,
  - tema y preset,
  - recipes de button/card/table,
  - recipe de layout del shell.
- `assets/css/theme-runtime-v2.css` adapta sin reescribir vistas:
  - shell, sidebar y topbar,
  - superficies y module hero,
  - inputs, selects y focus visible,
  - botones primarios, cards y tablas,
  - dialogs, context menus, toast y tooltips,
  - FilePond, CoreChat y geo.
- `core-charts.js` lee la paleta semántica declarada por el tema.
- Los partials core de tabla/hero exponen `data-ds-component` como contrato gradual.
- Tailwind dispone de aliases semánticos para código nuevo; los aliases históricos permanecen durante la transición.
- Los temas `legacy-adapted` no reciben el runtime v2.

## 2026-07-04 - Renderer estructural Theme 2.0 para dashboard
- El runtime distingue dos modos:
  - `theme`: aplica la composición recomendada por el tema,
  - `user`: respeta visualmente el layout personal calculado por `layout_profile_editor`.
- Persistencia:
  - `user_settings.theme_layout_mode`,
  - valores admitidos `theme|user`,
  - el cambio no reescribe layouts ni elimina preferencias previas.
- El dashboard declara intención estructural mediante:
  - `data-ds-dashboard`,
  - `data-ds-widget-kind`,
  - `data-ds-tone`,
  - `data-layout-item`.
- Atlas Command interpreta ese contrato con:
  - hero de centro de operaciones,
  - jerarquía propia para KPIs,
  - tonos semánticos por dominio,
  - orden y spans diferenciados,
  - composición responsive.
- Los temas legacy continúan usando modo personal/legacy y no reciben este renderer.

## 2026-07-04 - Theme Studio y migración manual versionada
- `Configuración > Temas` usa Theme Studio como interfaz local única.
- Ciclo de vida:
  - `legacy`,
  - borrador v2,
  - publicación `native-v2`,
  - versión archivada,
  - rollback.
- `ThemeStudioService` es el único owner de escrituras:
  - adapta legacy al contrato v2,
  - guarda borradores,
  - valida y resuelve referencias,
  - publica con reemplazo del mismo slug,
  - conserva historial y rollback.
- Persistencia en disco:
  - publicados: `themes/{slug}.json`,
  - borradores: `storage/theme-studio/drafts/{slug}.json`,
  - versiones: `storage/theme-studio/versions/{slug}/*.json`.
- El repositorio Studio deniega acceso web directo.
- Publicar no elimina la versión anterior y rollback tampoco destruye el estado reemplazado.
- Test de integración aislado: `php tests/theme_studio_test.php`.

## 2026-07-04 - Catálogo rápido + Studio especializado + sidebar ClickUp tematizable
- `Configuración > Temas` vuelve a separar intención:
  - `Catálogo` como vista principal para descubrir, previsualizar al vuelo y aplicar temas publicados,
  - `Studio` como editor especializado abierto desde `Editar en Studio`.
- El catálogo:
  - muestra nombre, descripción, swatches base y muestra del sidebar ClickUp,
  - aplica preview live por hover sin publicar,
  - permite `Aplicar` directo del tema publicado,
  - empuja al Studio solo cuando el usuario decide editar.
- Nuevo flujo legacy:
  - abrir un legacy en Studio ya no obliga a crear borrador previo,
  - el primer `Guardar` pide nombre y slug de copia v2,
  - la copia publicada guarda `meta.replacementOf={legacy_slug}`,
  - mientras exista esa copia, el legacy original se oculta del catálogo,
  - si la copia se elimina, el legacy vuelve a mostrarse.
- El shell expone variables dedicadas para `sidebar_clickup`:
  - fondo,
  - contenido,
  - divisor,
  - botón base / hover / activo,
  - acento activo.
- Esas variables se resuelven desde `component.sidebar` del tema v2 y el Studio ya permite editarlas.

## 2026-07-05 - CoreChat / topics internos vs compartidos con cliente
- CoreChat ya distingue el alcance del topic y no lo deriva nunca de una mención `@cliente` en título o mensaje.
- `chat_topics` incorpora:
  - `audience_scope` (`internal|client_shared`)
  - `shared_client_id`
  - `shared_by_user_id`
  - `shared_at`
- Nueva tabla `chat_topic_client_participants`:
  - vincula `topic_id` con `client_id`
  - guarda `portal_account_id` cuando existe
  - deja preparado el modelo para el portal cliente sin rehacer permisos
- `topic_create` soporta:
  - topic interno
  - topic compartido con cliente, exigiendo selección explícita de cliente real
- Regla de seguridad vigente:
  - `@cliente_x` sigue siendo solo referencia contextual
  - el acceso externo solo nace por acción explícita al crear o compartir el topic
## 2026-07-05 - CoreChat / portal cliente con lectura y respuesta real
- `portal.php` incorpora la sección `Chat` como superficie nativa del portal cliente.
- Fuente de autorización:
  - solo topics con `audience_scope=client_shared`
  - y solo si existe fila en `chat_topic_client_participants` para `client_id` activo.
- El portal no reutiliza directamente los endpoints staff de `router.php?view=corechat`:
  - consume helpers PHP compartidos en `actions/corechat/_common.php`,
  - mantiene así autenticación y permisos separados entre staff y cliente.
- Mensajería:
  - `chat_messages.actor_type` pasa a admitir `client`,
  - los mensajes del portal se guardan con `user_id=NULL`, `actor_type=client`, `actor_id={client_id}`.
- Hidratación:
  - la lectura de mensajes resuelve actor desde `users` o `clients` según `actor_type`,
  - el portal muestra avatar inicializado y etiqueta `Cliente` para respuestas del cliente.
- Alcance actual del portal chat:
  - listado de topics compartidos,
  - filtro por estado,
  - lectura del hilo,
  - respuesta simple por textarea,
  - autorefresco completo cada 30s.
- Queda pendiente para siguientes fases:
  - composer enriquecido en portal,
  - menciones/autocompletado también en portal,
  - refresh incremental por eventos en vez de recarga completa.

## 2026-07-05 - Automatizaciones de tickets entrantes
- `src/Mail/imap_ticket_ingest.php` emite ya eventos de automatización sobre tickets entrantes:
  - `ticket.created`
  - `ticket.customer_replied`
  - `ticket.status_changed`
- Esos eventos de ticket exponen contexto operativo:
  - `ticket_message`
  - `ticket_client_email`
  - `ticket_department`
  - `ticket_source`
  - `ticket_priority`
  - `client_id`
  - `created_by_user_id`
  - `guest_name`
  - `guest_email`
- Triggers base ya convertidos a `run_escalation`:
  - `Sistema: avisar tarea vencida`
  - `Sistema: recomendar seguimiento de lead inactivo`
  - `Sistema: riesgo de inactividad cliente`
  - `Sistema: triage ticket nuevo`
- El runtime de `src/Triggers/TriggerEngine.php` soporta además escalados diferidos con rehidratación de estado para tickets:
  - cada paso programado puede refrescar el ticket real antes de ejecutarse
  - y puede autocancelarse por estado (`answered_staff`, `closed`, etc.) sin tocar hardcodes del cron
- El catálogo base incorpora ya el playbook:
  - `Sistema: escalar respuesta de cliente en ticket`
  - `Sistema: seguimiento tras respuesta de staff en ticket`
- La misma ingestión IMAP resuelve además owner operativo del ticket:
  - reglas explícitas persistidas en `settings.imap_owner_rules_json`
  - heurística por histórico del cliente en tickets/interacciones/tareas/notas
  - fallback persistido en `settings.imap_default_owner_user_id`
- La traza persistida de esa resolución vive ya en `mod_tickets`:
  - `owner_assignment_source`
  - `owner_assignment_note`
- La superficie de configuración real de ese fallback vive en:
  - `views/configuracion_general.php`
  - persistencia/validación en `actions/configuracion/save_general.php`
- La traza se expone operativamente en:
  - `views/tickets_view.php`
  - `views/tickets.php`

## 2026-07-07 - Dominio de correo operativo paralelo al pipeline de tickets
- `src/Mail/imap_ticket_ingest.php` sigue siendo la ingesta productiva hacia tickets.
- En paralelo nace una capa core orientada a bandeja operativa y agentes:
  - `mailboxes`
  - `email_threads`
  - `email_messages`
  - `email_entity_links`
  - `email_sync_runs`
- Reglas vigentes de esta primera fase:
  - el buzón legado puede proyectarse automáticamente a `mailboxes.slug = legacy-default`,
  - la primera sync segura usa `sync_start_mode = now` y mueve `last_uid` sin importar histórico masivo,
  - el dominio nuevo registra ya el saliente del CRM vía `OutboundEmailService`, pero aún no sustituye endpoints ni UI existentes,
  - Hermes/agentes deben consumir este dominio y no credenciales IMAP/SMTP crudas cuando se abra la fase API.
## Knowledge UI Contract
- La entrada principal de `knowledge` es la lista de libros, no la lista plana de artículos o páginas.
- La shell superior debe seguir el lenguaje visual de módulos matriz del CRM: hero simple, acciones claras, sin paneles KPI intermedios.
- El grid de conocimiento debe mantener estado SPA vía HTMX para búsqueda, orden, filtros y paginación.
- `Nueva página` es la acción operativa principal; `bibliotecas` y `artículos` quedan como gestión estructural.
- `bibliotecas` y `artículos` no deben sentirse como vistas principales del módulo: su mantenimiento preferente es mediante modales rápidos de nombre + descripción y asignación estructural mínima.
- Las URLs heredadas con `modo=bibliotecas` o `modo=articulos` deben seguir funcionando, pero resolviendo a la lista con autoapertura del modal de gestión adecuado.
- `views/partials/knowledge/_manage.php` queda reservado al workspace de páginas (`modo=paginas`); no debe volver a mezclar pantallas CRUD de estructura.

## Gestion: separacion dashboard/listado
- El dashboard de Gestion es la unica superficie de KPIs de propuestas, presupuestos y facturacion.
- `views/propuestas_presupuestos.php` es una bandeja de trabajo: toolbar, filtros, columnas y tabla, sin resumen economico duplicado.
- El preset de columnas visible es compacto y orientado a operacion; las columnas secundarias se mantienen mediante el contrato CoreList.
- `views/partials/gestion_facturacion.php` aplica la misma separacion: su bandeja no calcula KPIs y delega paneles/columnas al contrato CoreList.

## Clientes: adaptacion progresiva CoreList
- La lista mantiene sus preferencias de columnas en servidor y usa CoreList como contrato de paneles y marcado de columnas.
- Los filtros avanzados, etiquetas y selección masiva continúan en el dominio Clientes hasta la extracción global de controles complejos.

## Compatibilidad de columnas CoreList
- Durante la transición, una raíz `data-core-list-contract="v1"` puede usar `data-grid-col` junto a toggles CoreList.
- La guardia valida esta vía únicamente cuando no mezcla parcialmente ambos contratos; las vistas nuevas deben declarar `data-core-list-column` de forma nativa.

## Pizarras: separacion dashboard/listado
- `views/whiteboards.php` usa `modo=dashboard` como entrada principal y `modo=lista` para la bandeja operativa; `modo=editor` conserva el workspace Excalidraw.
- El dashboard mantiene su scope de layout `whiteboards_dashboard_v1`; el listado declara `data-core-list="whiteboards"` con preferencias de columnas propias.
- El sidebar ClickUp enlaza el módulo a dashboard, listado y editor, evitando mezclar métricas y tabla en una misma carga.

## CoreList: chrome reutilizable
- `ListSurface` pertenece a `src/UI/List/` y solo modela identidad y atributos de interfaz; no recibe SQL, permisos, URLs ni reglas de negocio.
- `core_table_toolbar.php` compone regiones `leading` y `actions`; `core_table_footer.php` declara resumen, selector por página y paginación mediante atributos semánticos.
- Los módulos externos pueden usar estos partials y atributos sin copiar CSS estructural ni listeners de paneles; siguen siendo propietarios de CTA, filtros, cursores y acciones HTMX.

## CoreList: tabla estructural
- `core_list_header.php` compone el contexto inmediato de una bandeja; no sustituye al hero del módulo.
- `core_table.php` resuelve contenedor responsive, tabla, encabezados y atributos de columna a partir de una definición simple de columnas.
- `core_table_empty_state.php` ofrece el fallback vacío semántico con colspan calculado. No recibe consultas ni estado de negocio.
- Las filas siguen llegando como HTML seguro del dominio: esta frontera evita introducir SQL, permisos, URLs o renderizadores específicos en el framework.

## CoreList: acciones declarativas
- `ListAction` puede declarar variante e icono Lucide; `CoreListRenderer` produce botones con tooltip, `aria-label` y agrupación `data-core-list-actions`.
- El contrato se aplica a tablas declarativas nuevas. Las acciones complejas de vistas heredadas continúan en su dominio hasta contar con un adaptador probado.

## Gastos operativos
- Área: `Gestion > Gastos` (`admin.php?view=gestion&section=gastos`).
- Persistencia: `core_expenses`, creada solo por `db/migrations/mysql/20260718_000120_add_core_expenses.sql` y su par SQLite.
- Campos: concepto, descripción, categoría, etiquetas JSON, importe, moneda, fecha, cliente/prospecto, autor y timestamps.
- UI: dashboard operativo separado del listado; la bandeja usa CoreList y el formulario respeta la relación exclusiva entre cliente y prospecto.
- Seguridad: acciones de escritura en router con los permisos `gastos.crear`, `gastos.editar` y `gastos.eliminar`; lectura protegida con `gastos.ver`.
- Layout y overlays: el dashboard usa `gastos_dashboard_v1`; los selects de relación usan Virtual Select con búsqueda. El calendario declara `data-core-datepicker-append-to` para quedarse dentro del modal.
- API y agentes: `ExpenseService` concentra listado, lectura, alta individual/lote atómico, edición y borrado aislados por `group_id`. Expone `/api/v1/expenses` y su equivalente staff con los permisos de documentos comerciales (`commercial_documents:read|write` y `proposals:read|write`), más las acciones agentic de gasto.
- Archivos: un gasto individual puede abrir Medios en contexto bloqueado `expense/{id}`. Para adjuntar durante el alta, el compositor guarda primero ese gasto como borrador válido y luego actualiza el mismo registro; su carpeta física es `uploads/media/expenses/YYYY-MM-DD/{id}`.
- Modelo documental: `core_expenses` es la cabecera del gasto y `core_expense_lines` guarda sus conceptos. La migración 20260719_000121 conserva los gastos previos como cabeceras con una línea inicial.

## Compositor rápido comercial y fiscal
- Patrón: cabecera mínima, líneas como superficie principal, opciones secundarias plegadas y previsualización bajo demanda.
- Presupuestos: asociación CRM opcional y exclusiva mediante CoreSelect; si no se indica referencia interna, el primer concepto genera el título de trabajo.
- Facturación: conserva reglas fiscales, líneas y render de documento; la vista previa se muestra como panel temporal para evitar duplicar el lienzo de edición.
- Gastos: `save_expenses` inserta líneas válidas en lote, compartiendo fecha, relación exclusiva y etiquetas. `save_expense` continúa cubriendo la edición individual.
- Unificación: el compositor de Presupuestos es el chrome común. Facturación adapta ese shell sin sustituir su motor fiscal ni su preview de plantilla; Gastos adapta el shell con resumen de lote.
- Facturación usa una capa de contexto rápido enlazada a los campos fiscales internos. Esto permite mantener el contrato de persistencia y previsualización sin arrastrar el layout heredado.
- La interfaz de alta de factura es un compositor independiente de líneas múltiples. Sincroniza sus campos con los controles fiscales ocultos y publica sus líneas mediante `state.replaceLines()` antes del guardado o de la vista previa.
- Nuevo presupuesto monta dinámicamente sus controles de contexto y usa una rejilla CSS explícita para preservar proporciones en desktop y una columna en móvil.
- Facturación usa CoreSelect/CoreDatepicker en su cabecera rápida; la capa de preview gestiona cierre por acción explícita y click fuera del documento.
- El editor de líneas de factura normaliza el estado inicial vacío a una sola fila, crea filas por Enter y mantiene los presets de fecha como controles compactos sin clear automático.
- El shell declara `data-billing-new-document-mounted` para impedir doble inicialización del fragmento HTMX y duplicación de líneas/listeners.
- El panel de opciones de factura es Alpine local, y la creación de línea por Enter se registra directamente en el campo de descripción de cada fila.
- `save_expenses` usa placeholders separados de creación/actualización para evitar HY093 en PDO nativo; el compositor de Gastos enlaza Enter directamente por fila.
- El compositor de Gastos mantiene su estado de opciones y preview en Alpine; el resumen se renderiza en una capa modal superpuesta dentro del editor para no competir con las acciones del fondo.
- Las categorías de Gastos se persisten como JSON en `settings` por `group_id`; el gestor replica el patrón de catálogo de etiquetas con colección editable en cliente y commit único. Los widgets ECharts consumen los agregados del listado cargado y permanecen como ítems del layout `gastos_dashboard_v1`.

## Sidebar ClickUp cacheado
- Los datasets de actividad reciente y KPI de los flyouts se almacenan con clave `sidebar_clickup:metrics:v2:group:{id}` durante 15 segundos. El payload contiene solo datos ya usados para renderizar el menú y no altera sus rutas ni permisos.
- Los indicadores estrictamente personales, como tickets sin leer, quedan fuera de esa caché para evitar compartir estado entre usuarios.

## Assets diferibles del runtime staff
- `CRMAssetLoader` es el contrato único para vendors retirados de la shell: `editorjs`, `filepond`, `virtualSelect`, `flatpickr`, `imask`, `echarts`, `gridstack`, `geo`, `motion` y `confetti`.
- Los wrappers del core resuelven esos assets internamente; módulos que consuman APIs raw deben esperar explícitamente `CRMAssetLoader.load(nombre)`. Tagify y Lucide siguen globales. ApexCharts es legado en retirada: se mantiene solo mientras se migran los consumidores existentes a ECharts.

## Estadísticas de Dashboard cacheadas
- El agregado de `actions/dashboard/stats.php` se comparte 15 segundos bajo la clave `dashboard:stats:v1`. Lo consumen la vista staff y `DashboardResource`; no contiene estado personal ni modifica el filtrado existente.
- La caché evita recorridos completos de tareas, prospectos y `core_audit_log` en recargas consecutivas, con fallback transparente a cálculo directo.

## Índice de auditoría para Dashboard
- Las migraciones `20260719_000122_add_dashboard_audit_index.sql` para MySQL y SQLite crean de forma idempotente `idx_core_audit_resource_event_created (resource_type, event_name, created_at)`.
- El índice cubre el filtro y orden del cálculo de primera respuesta de leads; no se añaden índices redundantes para tareas o prospectos porque sus compuestos ya existen.

## Dashboard en frío
- `dashboard_table_exists()` memoiza su resultado por driver y tabla durante el cálculo de estadísticas. Evita repetir consultas a metadatos para `clients`, `prospects`, tareas y tablas opcionales solicitadas por más de un widget.

## Control Plane / provisioning resiliente
- El alta comercial y la cola técnica se observan como una sola operación lógica: el `tenant_request` incorpora el último `background_job` de provisioning.
- Un fallo de provisioning no debe consumar la reserva técnica del `slug`: antes de reintentar o dejar el error final, el control plane intenta limpiar directorio/stack/registro del tenant fallido.
- La cola de provisioning soporta reintentos automáticos acotados por `CP_TENANT_PROVISION_AUTO_RETRIES`; al agotarse, administración conserva acciones manuales explícitas de `REINTENTAR` y `LIBERAR SLUG`.

## Calendario escalable
- El calendario distingue **agenda operativa** y **actividad CRM**. La agenda operativa carga eventos propios, tareas y proveedores modulares; la actividad histórica de leads, notas, tickets y conversiones se solicita solo cuando el usuario la activa mediante `activity=1`.
- El feed `calendar_fetch_events_canonical()` propaga ese criterio hasta las consultas, evitando recuperar y serializar actividad no solicitada. Los participantes y propietarios de `core_calendar_events` se cargan por lotes; no se permiten consultas por evento.
- La cuadrícula mensual muestra como máximo cuatro filas por día en escritorio y dos en móvil, con el resto accesible mediante el popover estándar de FullCalendar.

## Renderer de gráficas de Dashboard
- Apache ECharts es el renderer único de las gráficas estándar y avanzadas de Dashboard, core y módulos. ApexCharts no forma parte del runtime, del vendor ni del contrato público.
- Las gráficas declarativas usan `data-crm-chart="echarts"` con `data-chart-config`; las integraciones directas usan `window.CRMECharts.render(element, config)`. El runtime se carga bajo demanda mediante `CRMAssetLoader.load('echarts')`.

## Geo bajo demanda
- El descriptor `geo` de `CRMAssetLoader` inyecta secuencialmente Leaflet y `CoreGeoMap`, junto con los estilos requeridos, cuando una vista necesita un mapa. La shell no declara esos assets.
- Inmobiliaria y Partes invocan el descriptor antes de crear sus mapas; el runtime geo configura sus iconos por defecto tras cargar Leaflet.
## Módulos externos para companion móvil (2026-07-19)
- `GestorModulos` normaliza el contrato opcional `staff_mobile` de cada `manifest.json` y conserva su metadata interna.
- `api/resources/StaffModulesResource.php` descubre módulos autorizados y despacha operaciones declaradas bajo `/api/v1/staff/modules/*`.
- La app Flutter consume ese catálogo con `StaffModulesRepository`; los renderizadores son nativos y versionados, no UI remota.
- Primer adaptador: `modules/fichador/api/staff_mobile.php` para control horario personal, ausencias y reportes.
2026-07-23 - Booking / disponibilidad
- Esquema añadido: `booking_schedules` (`name`, `work_days`, `start_time`, `end_time`, `timezone`, `is_default`, `is_active`) y `schedule_id` en `mod_booking_services`/`booking_services`.
- Regla: cada servicio debe resolver un horario activo; si no hay asignación válida, usa el horario activo por defecto y, como último fallback, `mod_booking_settings`.
- Rutas afectadas: `actions/booking/public_book.php`, `actions/booking/public_get_slots.php`, `actions/booking/save_schedule.php`, `views/booking_panel.php`, `BookingService`, `BookingReservationProjector`.
## 2026-07-23 - Booking: compatibilidad PDO en detección de solapamientos

`BookingService::findAppointmentOverlap()` no debe reutilizar un placeholder PDO nombrado cuando la conexión usa `PDO::ATTR_EMULATE_PREPARES=false` (configuración MySQL actual). Cada aparición SQL debe tener su propio parámetro (`:ignore_id_threshold`, `:ignore_id_value`); de lo contrario MySQL emite `SQLSTATE[HY093]` al confirmar reservas públicas.

## 2026-07-23 - Booking: notificaciones transaccionales

`BookingService` resuelve destinatarios internos desde usuarios activos con acceso efectivo al módulo `booking` y permiso `booking_panel.gestionar`. Al crear una reserva pública emite Core Notify y un correo HTML rico por cada gestor; ambos usan `skip_email` en la notificación core para evitar duplicar el correo específico.

Las transiciones reales a `confirmed` y `cancelled` usan una plantilla HTML propia para el huésped. La cola SMTP y cualquier error de notificación son no bloqueantes para la operación de reserva.
