# API REST

## Prueba de carga de solo lectura
- `tools/load_test_crm.py` simula clientes concurrentes únicamente con `GET`; no puede crear, modificar ni borrar datos.
- Escenario interactivo de 40 trabajadores: `python tools/load_test_crm.py --base-url http://127.0.0.1:8180 --clients 40 --duration 180`.
- Para rutas CRM autenticadas: añadir `--scenario crm-read --api-key <clave-con-scopes-de-lectura>`.
- La clave usada para carga debe tener un límite explícito alto (por ejemplo, `5000` req/min). Un valor vacío o `0` hereda el límite global del tenant; no significa sin límite.
- El informe separa `latency_success_ms` de `latency_all_ms`, para no confundir un `429` con la latencia de negocio. `--think-time-min` y `--think-time-max` modelan la pausa entre acciones de cada trabajador.
- El script rechaza hosts remotos salvo con `--allow-remote`; usar este flag solo en staging o con una ventana de pruebas autorizada.

## Objetivo
Centralizar contratos y operativa de la API REST publica.

## Endpoints activos v1
- `GET /v1/ping`
- `GET /v1/capabilities`
- `GET|POST|GET{id}|PUT{id}|PATCH{id} /v1/clients`
- `GET|POST|GET{id}|PUT{id}|PATCH{id} /v1/prospects`
- `POST /v1/prospects/{id}/convert`
- `POST /v1/prospects/{id}/interactions`
- `POST /v1/prospects/{id}/labels`
- `DELETE /v1/prospects/{id}/labels/{label_id}`
- `PATCH /v1/prospects/{id}/followup`
- `POST /v1/prospects/{id}/interaction-to-task`
- `POST /v1/clients/{id}/notes`
- `POST /v1/clients/{id}/interactions`
- `POST /v1/clients/{id}/tags`
- `DELETE /v1/clients/{id}/tags/{tag_id}`
- `POST /v1/clients/{id}/staff/{user_id}`
- `DELETE /v1/clients/{id}/staff/{user_id}`
- `PATCH /v1/clients/{id}/portal`
- `POST /v1/clients/{id}/portal/reset-password`
- `POST /v1/clients/{id}/interaction-to-task`
- `GET /v1/tasks/{id}/subtasks`
- `POST /v1/tasks/{id}/subtasks`
- `PATCH /v1/tasks/{id}/subtasks/{subtask_id}`
- `DELETE /v1/tasks/{id}/subtasks/{subtask_id}`
- `GET /v1/tasks/{id}/thread/messages`
- `POST /v1/tasks/{id}/thread/messages`
- `PATCH /v1/tasks/{id}/status`
- `PATCH /v1/tasks/{id}/due-date`
- `POST /v1/tasks/labels`
- `POST /v1/tasks/categories`
- `POST /v1/calendar/events`
- `GET /v1/calendar/events/{id}`
- `PATCH /v1/calendar/events/{id}`
- `DELETE /v1/calendar/events/{id}`
- `POST /v1/calendar/events/{id}/move`
- `POST /v1/calendar/events/{id}/resize`
- `POST /v1/calendar/events/{id}/invite`
- `POST /v1/calendar/events/{id}/remind`
- `GET /v1/agent/capabilities`
- `GET|POST /v1/mcp` (adaptador MCP HTTP de operaciones `module_api`)
- `GET /v1/agent/runtime-profile`
- `GET /v1/agent/knowledge`
- `GET /v1/agent/knowledge/sections/{section}`
- `GET /v1/agent/knowledge/changes`
- `PATCH /v1/agent/tenant/profile`
- `GET /v1/knowledge/books`
- `GET /v1/knowledge/books/{id}`
- `POST /v1/knowledge/books`
- `PATCH /v1/knowledge/books/{id}`
- `POST /v1/knowledge/books/{id}/portal-access`
- `GET /v1/knowledge/articles`
- `GET /v1/knowledge/articles/{id}`
- `POST /v1/knowledge/articles`
- `PATCH /v1/knowledge/articles/{id}`
- `POST /v1/knowledge/articles/{id}/portal-access`
- `GET /v1/knowledge/pages`
- `GET /v1/knowledge/pages/{id}`
- `POST /v1/knowledge/pages`
- `PATCH /v1/knowledge/pages/{id}`
- `POST /v1/knowledge/pages/{id}/steps`
- `POST /v1/knowledge/pages/{id}/tags`
- `GET /v1/forms/templates`
- `GET /v1/forms`
- `GET /v1/forms/{id}`
- `POST /v1/forms`
- `PATCH /v1/forms/{id}`
- `DELETE /v1/forms/{id}`
- `POST /v1/forms/{id}/duplicate`
- `POST /v1/forms/{id}/publish`
- `POST /v1/forms/{id}/public-links`
- `GET /v1/forms/{id}/submissions`
- `GET /v1/form-submissions`
- `GET /v1/form-submissions/{id}`
- `PATCH /v1/form-submissions/{id}`
- `POST /v1/form-submissions/{id}/link`
- `GET /v1/agent/entities/{entity_type}/{id}`
- `GET /v1/agent/related/{entity_type}/{id}/{collection}`
- `GET /v1/agent/instructions.md`
- `GET|POST /v1/agent/memory`
- `POST /v1/agent/actions/{action}`

## Gastos operativos REST y agentic (2026-07-19)
- API key: `GET|POST /v1/expenses` y `GET|PUT|PATCH|DELETE /v1/expenses/{id}`.
- Sesión staff: `GET|POST /v1/staff/expenses` y `GET|PUT|DELETE /v1/staff/expenses/{id}`.
- `POST /v1/expenses` admite un gasto individual (`title`, `amount`, `expense_date`) o un lote atómico mediante `lines[]`; los filtros de listado son `q`, `category`, `currency`, `client_id`, `prospect_id`, `date_from`, `date_to`, `page` y `limit`.
- Reutiliza `commercial_documents:read|write`; en staff requiere capacidad `proposals` `read|write`. No se añaden scopes.
- Acciones agentic: `list_expenses`, `read_expense`, `create_expense`, `update_expense`, `delete_expense`.

Nuevos scopes 2026-07-15 para `formularios`:
- `forms:read`
- `forms:write`
- `forms:publish`
- `forms:responses:read`
- `forms:responses:write`

Nuevas acciones agentic 2026-07-15:
- `list_form_templates`
- `list_forms`
- `read_form`
- `create_form`
- `update_form`
- `delete_form`
- `duplicate_form`
- `publish_form`
- `create_form_public_link`
- `list_form_submissions`
- `read_form_submission`
- `update_form_submission`
- `link_form_submission_entity`

Contrato de schema de formularios 2026-07-15:
- `schema[].options` admite:
  - lista escalar: `["Opción A", "Opción B"]`
  - lista objeto: `[{"label":"Opción A"},{"value":"Opción B"}]`
  - string multilínea o JSON serializado, que el core normaliza automáticamente
- la URL pública devuelta por formularios prioriza `CRM_PUBLIC_BASE_URL` o `settings.crm_public_base_url`; si no existe, usa el host/origen real del tenant actual antes de caer en otros valores de negocio.

Cabeceras agenticas soportadas:
- `X-Agent-Name`
- `X-Correlation-Id`
- `Idempotency-Key`

Transporte MCP `2025-06-18`:
- `POST /v1/mcp` usa JSON-RPC y requiere `Content-Type: application/json` y `Accept: application/json, text/event-stream`.
- Tras `initialize`, cada llamada aporta `MCP-Protocol-Version: 2025-06-18`; `GET /v1/mcp` usa `Accept: text/event-stream`.
- El endpoint solo expone herramientas `module_api` autorizadas por la API key, limita el cuerpo a 1 MiB y exige origen del mismo CRM cuando existe cabecera `Origin`.

Contrato agentic de perfil tenant 2026-07-15:
- `PATCH /v1/agent/tenant/profile`
  - admite además `business_privacy_policy_url`
  - se refleja en `runtime-profile` y `knowledge` dentro de `tenant.business_privacy_policy_url`

Refuerzos transversales 2026-06-24:
- `GET /v1/capabilities` ahora expone dominios, operaciones, features y límites efectivos.
- Respuestas JSON devuelven `X-Correlation-Id` además de `X-Request-Id`.
- Escrituras REST soportan replay idempotente cacheado por `api_key + method + path`.
- Requests autenticadas se auditan en `core_audit_log` con metadatos agentic.
- `GET /v1/agent/capabilities` expone una capa de descubrimiento de acciones canónicas y manifests agentic de módulos.
- `POST /v1/agent/actions/{action}` ejecuta comandos de negocio de alto nivel reutilizando servicios core en vez de rutas HTMX.
- `GET|POST|GET{id}|PUT{id}|PATCH{id}|DELETE{id} /v1/notes`
- `GET|POST|GET{id} /v1/tickets`
- `GET|POST|GET{id}|PUT{id}|PATCH{id}|POST{id}/complete /v1/tasks`
- `GET /v1/calendar/events`
- `GET /v1/dashboard`
- `GET|POST|DELETE{id}|POST{id}/test /v1/webhooks`
- `GET|POST|PATCH{id}|DELETE{id}|POST{id}/test /v1/inbound/mappings`
- `POST /v1/inbound/{event}`

## Autenticacion y permisos
- API Key por `Authorization: Bearer crm_<...>` o `X-API-Key`.
- Resolucion por `key_prefix` + `key_hash`.
- Scopes aplicados en recursos segun operacion.
- Scopes inbound:
  - `inbound:read` (lectura de mappings)
  - `inbound:write` (alta/edicion/borrado + ingesta)
- Scopes nuevos de automatizacion/lectura operativa:
  - `tasks:read`
  - `tasks:write`
  - `calendar:read`
  - `dashboard:read`
- Scopes nuevos agentic:
  - `agent:read`
  - `agent:memory:write`

## App staff: módulos externos móviles (2026-07-19)
- `GET /api/v1/staff/modules`: catálogo de módulos externos aptos para el companion, ya filtrado por sesión staff, módulo instalado/activo, grupo y permiso base.
- `GET|POST|PUT|PATCH|DELETE /api/v1/staff/modules/{slug}/{operation}`: dispatcher de operaciones declaradas por `staff_mobile.operations[]`; sólo admite el método y permiso declarados.
- Para `captacion_vehiculos`, el MVP usa `board`/`detail` para lectura, `new_schema`
  más `duplicate_check`/`duplicate_confirm`/`create` para altas, y
  `update_status`/`claim`/`transfer_request` para el pipeline y la propiedad de
  captación. La ficha también expone `activity_schema` y actividad operativa:
  `contact_create`, `followup_create` y `followup_complete`. La lectura exige
  `capt_ficha.ver`; las mutaciones exigen `capt_ficha.editar` y ownership
  efectivo mediante `cv_puede_editar`. La respuesta queda limitada al payload
  móvil del adaptador.
- Las respuestas de módulo usan el sobre JSON de la API (`ok`, `data`, `message`); rutas internas de adaptadores y cualquier secreto quedan del lado servidor.
- Piloto `fichador`:
  - `GET /staff/modules/fichador/dashboard`
  - `POST /staff/modules/fichador/clock`
  - `POST /staff/modules/fichador/absence_create`
  - `GET /staff/modules/fichador/report`
- No se encolan operaciones de fichaje sin conexión; GPS, precisión, geovalla y secuencia son validados por el tenant en servidor.

## Rate limit
- Configuracion runtime en `settings.api_config_v1`.
- Fallback por `.env` (`API_RATE_LIMIT`, `API_RATE_WINDOW`).
- Headers de respuesta `X-RateLimit-*`.

## Antibot en formularios externos
- `POST /v1/tickets` mantiene API key + scope `tickets:write`.
- La creación pública de tickets aplica hardening adicional:
  - CORS configurable,
  - rate limit global/API key/IP,
  - Turnstile si está configurado en el tenant,
  - Honeycomb server-side opcional por payload (`crm_hp`, `crm_form_started_at` y aliases configurables),
  - bloqueo de patrones SQLi/XSS en todos los campos recibidos, no solo en campos conocidos.
- Variables `.env`:
  - `API_TICKETS_HONEYCOMB_ENABLED` (`1` por defecto),
  - `API_TICKETS_HONEYCOMB_MIN_SECONDS` (`2` por defecto),
  - `API_TICKETS_HONEYCOMB_FIELDS` (lista CSV de campos trampa).
- Compatibilidad: los campos honeycomb son recomendados para landings nuevas, pero si no llegan no se rompe la integración legacy.

## Documentacion publica API
- `GET /api/openapi.php` (JSON de contrato)
- `GET /api/docs.php` (ReDoc)
- `GET /api/guide.php` (guia de integracion para desarrollo)
- Fuente de contrato: `api/openapi.json`.
- Verificación contractual mínima:
  - `php scripts/audit_api_openapi.php`
  - compara rutas y métodos declarados en `api/index.php` frente a `api/openapi.json`.
- Política de exposición de documentación:
  - `API_DOCS_VISIBILITY=public|staff|disabled`
  - `public`: docs accesibles públicamente
  - `staff`: requiere sesión staff
  - `disabled`: devuelve no disponible
  - los tres entrypoints documentales aceptan solo `GET|HEAD` y emiten `X-Robots-Tag: noindex, nofollow, noarchive`

## Superficie agentica canónica
- La base absoluta publicada por las superficies agenticas es siempre
  `https://<tenant>/api/v1`; el runtime no duplica `/api` aunque la aplicación
  esté desplegada bajo ese prefijo.
- `POST /agent/actions/{action}` responde JSON controlado también ante
  excepciones internas, con `action`, `error_code`, `warnings`,
  `X-Request-Id` y `X-Correlation-Id`; los fallos de servicio se clasifican
  como `agent_action_upstream_error` sin exponer detalles internos.
- `list_extractions` respeta la disponibilidad de `extractions_integration_v1`:
  si la lectura externa está deshabilitada, no aparece como `enabled_for_key` y
  devuelve 403 JSON controlado.
- Las respuestas de colección usan `entity_id: null` y `canonical_url` de
  colección cuando existe; nunca representan un registro con ID `0`.
- Endpoints:
  - `GET /api/v1/agent/capabilities`
  - `GET /api/v1/agent/runtime-profile`
  - `GET /api/v1/agent/workspace`
  - `GET /api/v1/agent/search`
  - `GET /api/v1/agent/entities/{entity_type}/{id}`
  - `GET /api/v1/agent/related/{entity_type}/{id}/{collection}`
- `GET /api/v1/agent/knowledge`
- `GET /api/v1/agent/knowledge/sections/{section}`
- `GET /api/v1/agent/knowledge/changes`
- `GET /api/v1/knowledge/books`
- `GET /api/v1/knowledge/books/{id}`
- `POST /api/v1/knowledge/books`
- `PATCH /api/v1/knowledge/books/{id}`
- `POST /api/v1/knowledge/books/{id}/portal-access`
- `GET /api/v1/knowledge/articles`
- `GET /api/v1/knowledge/articles/{id}`
- `POST /api/v1/knowledge/articles`
- `PATCH /api/v1/knowledge/articles/{id}`
- `POST /api/v1/knowledge/articles/{id}/portal-access`
- `GET /api/v1/knowledge/pages`
- `GET /api/v1/knowledge/pages/{id}`
- `POST /api/v1/knowledge/pages`
- `PATCH /api/v1/knowledge/pages/{id}`
- `POST /api/v1/knowledge/pages/{id}/steps`
- `POST /api/v1/knowledge/pages/{id}/tags`

## Actualizacion 2026-07-09 (Knowledge domain API)
- Nuevo dominio REST `knowledge` para base documental empresarial, separado del `agent/knowledge` runtime.
- Scopes operativos:
  - `knowledge:read`
  - `knowledge:write`
  - `knowledge:publish`
- Estado funcional actual:
  - lectura de bibliotecas, artículos y páginas,
  - detalle completo de página con pasos, tags y adjuntos como metadatos,
  - creación/edición de bibliotecas, artículos y páginas,
  - persistencia API de pasos y tags de página,
  - publicación portal por cliente a nivel de biblioteca o artículo.
- Superficie agentic adicional:
  - `list_knowledge_books`
  - `create_knowledge_book`
  - `update_knowledge_book`
  - `publish_knowledge_book_portal`
  - `list_knowledge_articles`
  - `create_knowledge_article`
  - `update_knowledge_article`
  - `publish_knowledge_article_portal`
  - `list_knowledge_pages`
  - `read_knowledge_page`
  - `create_knowledge_page`
  - `update_knowledge_page`
  - `save_knowledge_page_steps`
  - `save_knowledge_page_tags`
  - `GET /api/v1/agent/instructions.md`
  - `GET /api/v1/agent/memory`
  - `POST /api/v1/agent/memory`
  - `POST /api/v1/agent/actions/{action}`
- Acciones core iniciales:
  - `create_client`
  - `create_prospect`
  - `create_task`
  - `create_note`
  - `create_calendar_event`
  - `invite_event_participants`
  - `move_prospect_stage`
  - `convert_prospect`
  - `log_interaction`
  - `reply_ticket`
  - `close_ticket`
  - `reopen_ticket`
- Contrato de respuesta por acción:
  - `ok`
  - `action`
  - `data.entity_type`
  - `data.entity_id`
  - `data.canonical_url`
  - `data.preview_url`
  - `data.ui_visible_in`
  - `data.warnings`
  - `data.payload`
- Regla operativa:
  - esta superficie no sustituye la REST por recursos; la simplifica para agentes que necesitan comandos de negocio estables.
  - `agent/capabilities` debe filtrar acciones según scopes reales de la key.
  - `agent/capabilities` y `agent/runtime-profile` exponen además `requires_confirmation` por acción según el perfil activo.
  - `agent/workspace` entrega al agente el mapa navegable del CRM activo: superficies core, entrypoints UI/API, dominios de búsqueda y módulos habilitados.
  - `agent/search` permite descubrimiento transversal por texto libre y devuelve `canonical_url`, `preview_url` y `ui_visible_in` para que el agente aterrice en la entidad correcta sin conocer antes la vista exacta.
  - `agent/entities/{entity_type}/{id}` devuelve una ficha contextual de la entidad con resumen, acciones sugeridas, enlaces relacionados, `related_collections` disponibles y memoria reciente.
  - `agent/related/{entity_type}/{id}/{collection}` permite profundizar en colecciones vecinas de una entidad ya abierta, como `messages`, `tags`, `interactions`, `tasks`, `notes`, `invitees` o `assignees`.
  - `agent/knowledge/sections/{section}` devuelve ahora la sección estructurada y además `rendered_markdown` para que un agente externo pueda consumir la sección sin reconstruirla por su cuenta.
  - los `items` de `agent/related` siguen un contrato normalizado para navegación agentic:
    - `entity_type`
    - `entity_id`
    - `title`
    - `subtitle`
    - `status`
    - `updated_at`
    - `canonical_url`
    - `preview_url`
    - `ui_visible_in`
    - `navigation_target`
    - `raw`
  - cuando el item no es una entidad canónica propia sino un fragmento operativo, `canonical_url` y `preview_url` pueden venir a `null` y el siguiente salto debe hacerse usando `navigation_target`.
  - `create_task` expone `assignee_ids` dentro del schema agentic y la acción sincroniza asignaciones en `task_assignments`.
  - `log_interaction` acepta aliases operativos habituales como `call`, `phone`, `meeting`, `visit` y `other`, normalizándolos al vocabulario core del CRM.
  - los módulos externos pueden declarar `agent_manifest` en `manifest.json`; si no existe, el runtime devuelve `legacy_discovery` derivado de `views/actions/provides/consumes`.
- Knowledge API y memoria remota:
  - `agent:read` habilita lectura de `runtime-profile`, conocimiento vivo, cambios y memoria remota.
  - `agent:memory:write` habilita escritura explícita de memoria de trabajo del agente.
  - `POST /agent/actions/{action}` genera además una entrada compacta de memoria de resultado cuando la acción devuelve `entity_id` verificable.
  - los outcomes automáticos de memoria no deben crecer sin control: si el mismo agente repite el mismo outcome sobre la misma entidad (`entity_type + entity_id + memory_type + summary_text`), la entrada existente se refresca en vez de duplicarse.
  - si el perfil de agente marca una acción como sensible, `POST /agent/actions/{action}` responde `409` hasta recibir confirmación explícita en payload (`confirmed: true`, `confirm: true` o `confirmation.confirmed: true`).
  - la memoria remota no sustituye la verdad del CRM: el agente debe consultar primero el estado real de la entidad antes de actuar.
  - para verificación operativa reproducible existe `bin/agent_smoke.php`; el runner ejecuta la Agent API con `CRM_DISABLE_OUTBOUND_EMAIL=1`, `CRM_DISABLE_TRIGGERS=1` y `CRM_DISABLE_MODULE_HOOKS=1` para no disparar side effects externos dependientes del tenant.

## Webhooks
- Registro y gestion de endpoints por API.
- Firma HMAC-SHA256 (`X-CRM-Signature`).
- Entrega asincrona con cola (`jobs`) y reintentos con backoff.

## Integraciones salientes core (no REST publica)
- El core dispone de un cliente HTTP compartido para llamadas externas (`ExternalApiClient`) con retries y timeout estandar.
- Soporta ejecucion concurrente (`requestMany`) y orquestacion asincrona mediante:
  - `ExternalApiJob` (request individual),
  - `ExternalApiBatchJob` (lote concurrente),
  - `IntegrationDispatcher` (enqueue de jobs).
- Credenciales externas gestionadas en vault cifrado (`core_integration_secrets`).
- Telemetria tecnica persistida en `core_integration_logs`.
- Control de consumo por proveedor/minuto via `core_integration_rate_limits`.

## Pagos core (contratos HTTP no API v1)
- Endpoint publico de webhook de proveedor:
  - `POST /payments_webhook.php?provider=stripe`
  - Valida firma Stripe (`Stripe-Signature`) contra secret configurado.
- Endpoints internos HTMX/JSON para consumo de core/modulos (staff autenticado):
  - `POST router.php?view=payments&action=create_order`
  - `POST router.php?view=payments&action=create_checkout`

## Reglas de evolucion
- Todo cambio de contrato debe:
  - actualizar `api/openapi.json`,
  - reflejarse en `.voktty/domains/RUTAS_CONTRATOS.md`,
  - quedar en `.voktty/continuity/CHANGELOG_IMPACTO.md` si el cambio es impactante.

## Riesgo activo
- Pendiente incorporar validacion automatica de OpenAPI en CI para detectar drift de contrato.

## Actualizacion 2026-04-29
- No hay cambios en la API REST publica (`/api/v1/*`).
- Se anade capa HTTP de pagos fuera de `/api/v1`:
  - webhook publico `payments_webhook.php`,
  - acciones internas `view=payments` para creacion de orden y checkout.

## Actualizacion 2026-04-30
- Sin cambios de contrato en API REST publica (`/api/v1/*`).
- Sin cambios en OpenAPI (`api/openapi.json`).
- Cambios de la sesion se limitan a rutas internas HTMX de core/modulo y documentacion funcional de ayuda.

## Actualizacion 2026-05-01
- Se añade `Inbound Engine` en API publica v1:
  - gestion de mappings inbound,
  - endpoint de ingesta por `event_name`.
- Se incorpora hardening opcional por mapping con firma HMAC (`X-CRM-Signature`).
- Se incorpora idempotencia en ingesta con `X-Idempotency-Key`:
  - si llega una repeticion del mismo `mapping + event + key`, el API devuelve el resultado previo sin duplicar insercion.

## Actualizacion 2026-05-01 (admin API por dominios + permisos finos)
- `views/configuracion_api.php` se reorganiza en grupos funcionales:
  - Conexion API
  - Webhooks salientes
  - Inbound
  - Salud y monitoreo
  - Referencia
- Se añade control de acceso fino por subseccion:
  - `configuracion_api.ver_general`
  - `configuracion_api.ver_keys`
  - `configuracion_api.ver_webhooks`
  - `configuracion_api.ver_inbound`
  - `configuracion_api.ver_salud`
  - `configuracion_api.ver_referencia`
- Endurecimiento backend en POST:
  - cada `_action` valida permiso de su seccion antes de ejecutar.
- Compatibilidad:
  - si un rol solo tiene `configuracion_api.ver` (legacy), conserva acceso completo.

## Actualizacion 2026-05-01 (calendario interno: preview de evento)
- Nuevo action interno de lectura para preview de eventos core:
  - `GET router.php?view=calendario&action=preview_event&id={event_id}`
- Devuelve parcial HTML para modal de preview, incluyendo:
  - datos base del evento,
  - metadatos de reunion parseados (canal, enlace, duracion, recordatorio) cuando aplique.

## Actualizacion 2026-05-01 (Staff App API core)
- Se anade nueva familia de endpoints REST publicos para app movil de staff:
  - `POST /api/v1/staff/auth/login`
  - `GET /api/v1/staff/auth/me`
  - `GET /api/v1/staff/members?for=tasks|notes|calendar`
  - `GET /api/v1/staff/tasks`
  - `POST /api/v1/staff/tasks`
  - `POST /api/v1/staff/tasks/{id}/complete`
  - `PATCH /api/v1/staff/tasks/{id}/step`
  - `GET /api/v1/staff/notes`
  - `POST /api/v1/staff/notes`
  - `GET /api/v1/staff/notes/{id}`
  - `PUT /api/v1/staff/notes/{id}`
  - `GET /api/v1/staff/calendar`
  - `POST /api/v1/staff/calendar`
- CoreChat móvil:
  - `POST /api/v1/staff/corechat/topics` crea un topic interno en el canal
    indicado, exige `corechat.publicar` y delega en `corechat_create_topic()`;
    el acceso efectivo al canal sigue validándose en el core. El título se
    conserva sin reinterpretarlo, por lo que las etiquetas `#` quedan
    disponibles para la indexación y el feed de CoreChat.
- Scope nuevo de API key:
  - `staff:mobile`
- Contrato de autenticacion staff:
  - `X-API-Key: crm_<...>` obligatorio en todas las llamadas.
  - token staff `stf_<...>` emitido en login, renovado por cada petición válida
    y caducado después de 365 días inactivo.
  - consumo por `Authorization: Bearer stf_<...>` y fallback `X-Staff-Token`.
  - si la cuenta tiene 2FA TOTP, el primer login correcto sin `otp` responde `401` con `error_code=two_factor_required`; el cliente debe solicitar entonces los seis dígitos y repetir la misma operación.
- Compatibilidad/hardening:
  - `Auth::resolve` prioriza `X-API-Key` para no colisionar con bearer de sesion staff.
- Presentación móvil del tenant:
  - `GET /api/v1/staff/auth/me` incluye `tenant.name` y `tenant.city`, obtenidos de los ajustes de empresa (`business_name`, `business_city` o, como respaldo, `business_address`).
  - Son datos de presentación para el inicio móvil; no amplían permisos ni exponen configuraciones sensibles.
- Regla operativa 2026-06-30:
  - `POST /api/v1/staff/tasks` debe crear tareas compatibles con el core (`status` normalizado y `step_id` resuelto), no registros legacy con `status=pendiente`.
  - `GET /api/v1/staff/tasks` devuelve tambien las etapas activas configuradas en `task_steps` y, por cada tarea visible para el usuario, su etapa, etiquetas y asignaciones. Es un contrato de lectura para Lista, Kanban y Plan; no autoriza mover tarjetas entre etapas.
  - `PATCH /api/v1/staff/tasks/{id}/step` recibe `step_id`, exige `tareas.editar`, valida que el paso siga activo y limita el movimiento a tareas creadas o asignadas al usuario staff.
  - `POST /api/v1/staff/notes` queda disponible para agentes/staff que operen sobre la superficie móvil y necesiten alta real de notas en `core_notes`.
  - `GET /api/v1/staff/members` expone únicamente miembros activos del mismo grupo y exige la capacidad de creación del contexto solicitado; sirve exclusivamente para asignación rápida móvil.
  - Las altas y ediciones staff de tareas y notas aceptan `assignee_ids`. Las notas quedan visibles en móvil para su creador o las personas asignadas, manteniendo `notas.ver` y `notas.editar` como autoridad.
  - `POST /api/v1/staff/calendar` crea un evento operativo compartido con `staff_user_ids`; exige `calendario.crear` y reutiliza `CalendarService`, incluidos participantes, validación de solapes y notificación interna.
  - `POST|PUT /api/v1/notes` no deben exigir `notes:read` para responder éxito tras escribir; una key con `notes:write` queda soportada como caso válido.
  - la API de notas debe autoasegurar `core_note_tags` y `core_note_media_links` igual que la capa web para no romper tenants incompletos o legacy.

## Actualizacion 2026-05-01 (rotacion de API keys en admin/cron)
- Sin cambios en endpoints publicos `/api/v1/*`.
- Cambio operativo en ciclo de plataforma:
  - `bin/cron_entry.php` agrega bloque `api_key_rotation`.
  - rotacion por politica de clave (`rotation_interval_days` / `rotate_after_at`).
  - alertas in-app previas y revocacion automatica de claves vencidas.
- Cambio funcional en administracion (`views/configuracion_api.php`):
  - al crear API key se permite definir rotacion programada en dias.

## Actualizacion 2026-05-09 (control-plane de plataforma)
- Sin cambios en API REST publica del CRM (`/api/v1/*`).
- Se anade aplicacion administrativa separada (`docker/control_plane`) con endpoints HTTP propios de sesion/operacion:
  - login/logout panel,
  - dashboard admin,
  - dashboard partner,
  - acciones de provision/update/tenant-control/partner-management.
- Estos endpoints pertenecen al plano de control de infraestructura, no al contrato de API publica del CRM.

## Actualizacion 2026-05-22 (Store API de plataforma)
- API del servicio Store (externa al contrato `/api/v1` del CRM):
  - `GET /api/v1/health`
  - `GET /api/v1/catalog`
  - `POST /api/v1/install-token`
  - `GET /api/v1/download`
  - `POST /api/v1/admin/publish`
  - `POST /api/v1/crm/register`
  - `POST /api/v1/crm/sso-token`
  - `GET /sso/login`
- Seguridad:
  - HMAC CRM en headers (`X-CRM-ID`, `X-CRM-TS`, `X-CRM-SIGN`) para install-token y sso-token.
  - token admin (`X-STORE-ADMIN-TOKEN`) para publish/register.
  - download efimero firmado con TTL (`STORE_DOWNLOAD_TOKEN_TTL`).
- Nota de alcance:
  - estos endpoints pertenecen al producto Store y no cambian el OpenAPI publico del CRM.

## Actualizacion 2026-05-22 (calendario interno FullCalendar)
- Sin cambios en API REST publica `/api/v1/*` ni en `api/openapi.json`.
- Se consolida contrato interno HTMX/JSON de calendario para FullCalendar:
  - `GET router.php?view=calendario&action=feed`
  - `GET router.php?view=calendario&action=event_payload&id={event_id}`
  - `POST router.php?view=calendario&action=create_event`
  - `POST router.php?view=calendario&action=update_event`
  - `POST router.php?view=calendario&action=delete_event`
  - `POST router.php?view=calendario&action=move_event`
- `POST router.php?view=calendario&action=resize_event`

### Booking agentico
- API dedicada disponible para perfil, capacidades, servicios, agenda operativa y citas:
  - `GET /api/v1/booking/profile`
  - `PATCH /api/v1/booking/profile`
  - `GET /api/v1/booking/capabilities`
  - `GET /api/v1/booking/services`
  - `POST /api/v1/booking/services`
  - `PUT|PATCH /api/v1/booking/services/{id}`
  - `DELETE /api/v1/booking/services/{id}`
  - `GET /api/v1/booking/settings`
  - `PATCH /api/v1/booking/settings`
  - `GET /api/v1/booking/groups`
  - `POST /api/v1/booking/groups`
  - `PUT|PATCH /api/v1/booking/groups/{id}`
  - `DELETE /api/v1/booking/groups/{id}`
  - `GET /api/v1/booking/resources`
  - `POST /api/v1/booking/resources`
  - `PUT|PATCH /api/v1/booking/resources/{id}`
  - `DELETE /api/v1/booking/resources/{id}`
  - `GET /api/v1/booking/diary`
  - `GET /api/v1/booking/appointments`
  - `POST /api/v1/booking/appointments`
  - `GET /api/v1/booking/appointments/{id}`
  - `PUT|PATCH /api/v1/booking/appointments/{id}`
  - `DELETE /api/v1/booking/appointments/{id}`
  - `POST /api/v1/booking/appointments/{id}/resource`
  - `POST /api/v1/booking/appointments/{id}/status`
  - `POST /api/v1/booking/appointments/{id}/move`
  - `POST /api/v1/booking/appointments/{id}/resize`
  - `GET /api/v1/booking/slots`
- La UI pública y los actions del módulo `booking` ya reutilizan `BookingService`.
- Estado actual del motor:
  - `booking/profile` expone el perfil activo del motor;
  - `booking/capabilities` expone capacidades derivadas del perfil;
  - el runtime ya soporta modo genérico y perfil `restaurant`;
  - `booking/slots` acepta `party_size`, `group_id` y `preferred_group_id`;
  - `booking/settings` acepta `restaurant_turnover_minutes`;
  - `booking/appointments` puede autoasignar recursos y devolver `resource_bundle_ids`.
- Direccion objetivo:
  - el contrato evolucionara desde `appointments` hacia `reservations`,
  - la API debera exponer `profile` y `capabilities` para agentes y automatizaciones,
  - el detalle de esa evolución queda definido en `.voktty/domains/BOOKING.md`.

### Extracciones agenticas
- Acceso recomendado ya migrado a API keys estándar:
  - scopes `extractions:read` y `extractions:write`
  - `GET /api/v1/integrations/extractions/records`
  - `GET /api/v1/integrations/extractions/export/n8n`
  - `POST /api/v1/integrations/extractions/records/mark-contacted`
  - `POST /api/v1/integrations/extractions/records/update-contact-status`
- Estado actual:
  - extracciones ya queda absorbido por el modelo estándar de API keys + scopes.

## Actualizacion 2026-05-22 (notas enriquecidas internas)
- Sin cambios en API REST pública `/api/v1/*` ni en OpenAPI.
- Contrato interno HTMX de Notas amplía payload en acciones existentes:
  - `POST router.php?view=notas&action=create`
  - `POST router.php?view=notas&action=update`
- Campo interno nuevo:
  - `content_json` (opcional) para bloques Editor.js.
- Compatibilidad mantenida:
  - `content` permanece como campo operativo legacy para consumo transversal actual.

## Actualizacion 2026-05-24 (Ideas/Whiteboards)
- Sin cambios en API REST publica `/api/v1/*` ni en `api/openapi.json`.
- Se anaden contratos internos HTMX en `router.php` para `view=whiteboards` y un endpoint publico readonly fuera de `/api/v1`:
  - `public_whiteboard.php?t={token}`.

## Actualizacion 2026-05-25 (sin cambios en API REST publica `/api/v1/*`)
- No se modifica OpenAPI publica.
- Se amplian contratos internos (router HTMX/JSON) de negocio en core:
  - sincronizacion calendario por ICS tokenizado (`view=calendario&action=ics`, `regen_ics_token`, CTA Google/Webcal, QR),
  - intranet tiles/layout (`view=intranet` + acciones de layout/noticias),
  - propuestas/presupuestos (`view=proposals`) con preview/envio/exportacion.
- Regla contractual:
  - estos cambios son internos del shell staff/public readonly puntual y no forman parte de `/api/v1`.

## Actualizacion 2026-05-27 (sin cambios en API REST publica `/api/v1/*`)
- OpenAPI publica no cambia.
- Se amplian contratos internos HTMX/JSON para contratos y operaciones documentales:
  - `POST router.php?view=contracts_panel&action=save_contract`
  - `POST router.php?view=contracts_panel&action=send_signature_link&ajax=1`
  - `GET router.php?view=contracts_panel&action=download_signed_pdf&id={contract_id}`

## Actualizacion 2026-06-20 (expansion API core para agentes IA y n8n)
- Se anade primera capa de consulta/control operativo reutilizando el modelo actual de API keys manuales + scopes:
  - `GET /api/v1/tasks`
  - `POST /api/v1/tasks`
  - `GET /api/v1/tasks/{id}`
  - `PUT|PATCH /api/v1/tasks/{id}`
  - `POST /api/v1/tasks/{id}/complete`
  - `GET /api/v1/calendar/events`
  - `GET /api/v1/dashboard`
- Nuevos scopes configurables desde `Configuración API`:
  - `tasks:read`
  - `tasks:write`
  - `calendar:read`
  - `dashboard:read`
- Objetivo operativo:
  - permitir a agentes IA y flujos n8n consultar contexto vivo, listar pendientes, leer agenda y ejecutar altas/actualizaciones de tareas sin abrir rutas internas HTMX del CRM.
- Se habilita endpoint publico de firma (fuera de `/api/v1`):
  - `GET|POST contracts_sign.php?token={token}`

## Actualizacion 2026-06-24 (calendario: invitaciones y recordatorios por API)
- El dominio `calendar` amplía su contrato machine-to-machine para disparar comunicaciones reales a participantes del evento.
- Nuevos comandos REST publicos:
  - `POST /api/v1/calendar/events/{id}/invite`
  - `POST /api/v1/calendar/events/{id}/remind`
- Ampliacion de payload en create/update de eventos core:
  - `guest_emails`
  - `send_invites`
  - `invite_targets`
- Regla operativa:
  - las invitaciones y recordatorios se envian por SMTP del tenant con adjunto `.ics`;
  - el reparto puede apuntar a staff, contactos enlazados e invitados externos segun `targets`;
  - el detalle de evento ya puede devolver `invitees` para que UI y automatizaciones lean el estado de invitados externos.
- Objetivo:
  - permitir que n8n, agentes IA o flujos internos creen un evento y disparen invitaciones o recordatorios sin pasar por `router.php`.

## Actualizacion 2026-06-23 (plan API agentica CRM)
- Se consolida analisis especifico para evolucionar el CRM hacia un plano de control consumible por agentes IA.
- Documento de referencia:
  - `.voktty/domains/API_AGENTES.md`
  - `.voktty/plans/revision/API_AGENTES_BACKLOG.md`
- Decision arquitectonica propuesta:
  - reutilizar y ampliar `/api/v1`,
  - no exponer `router.php?view=...&action=...` como pseudo-API publica,
  - extraer logica compartida desde `actions/...` hacia servicios de dominio,
  - extender despues el sistema modular con contrato `api_resources` o equivalente en manifests.
- Gap principal identificado:
  - la REST actual cubre CRUD parcial de core, pero no aun toda la semantica operativa real de clientes, prospectos, tareas, tickets, calendario, media y modulos.

## Actualizacion 2026-06-30 (superficie agentica canónica v1)
- Se materializa la primera capa transversal prevista en el plan agentico sin romper la REST por recursos.
- Nuevos contratos REST publicos:
  - `GET /api/v1/agent/capabilities`
  - `POST /api/v1/agent/actions/{action}`
- Primer set de acciones core:
  - `create_client`
  - `create_prospect`
  - `create_task`
  - `create_note`
  - `create_calendar_event`
  - `invite_event_participants`
  - `move_prospect_stage`
  - `convert_prospect`
  - `log_interaction`
  - `reply_ticket`
  - `close_ticket`
  - `reopen_ticket`
- La respuesta ya aterriza al agente en superficies reales del CRM con:
  - `canonical_url`
  - `preview_url`
  - `ui_visible_in`
- Se añade además descubrimiento modular:
  - si un módulo declara `agent_manifest`, se expone como contrato explícito;
  - si no, el runtime devuelve `legacy_discovery` para no romper módulos existentes.

## Actualizacion 2026-06-23 (tickets write en API publica)
- `Tickets` deja de ser solo lectura/alta basica en `/api/v1` y gana comandos operativos para agentes:
  - `DELETE /api/v1/tickets/{id}`
  - `POST /api/v1/tickets/{id}/reply`
  - `POST /api/v1/tickets/{id}/close`
  - `POST /api/v1/tickets/{id}/reopen`
  - `POST /api/v1/tickets/{id}/tags`
  - `DELETE /api/v1/tickets/{id}/tags/{tag_id}`
  - `PATCH /api/v1/tickets/{id}/contact`
- La logica deja de vivir solo en `actions/tickets/*` y pasa a centralizarse en servicio de aplicacion compartido:
  - `src/Application/Service/TicketService.php`
- Objetivo:
  - permitir a agentes IA y automatizaciones operar el ciclo real de ticket sin depender de rutas HTMX internas.

## Actualizacion 2026-05-29 (hover card y rating interno)
- Sin cambios en API REST publica `/api/v1/*` ni en `api/openapi.json`.
- Se amplian contratos internos HTMX/JSON del core:
  - `GET router.php?view=hover_card&entity_type={client|prospect|user}&entity_id={id}`
  - `POST router.php?view=hover_card&action=save_rating`
- Payload contractual de guardado de rating:
  - `entity_type` (`client|prospect|user`)
  - `entity_id` (int > 0)
  - `rating` (int 0..5)
- Permisos requeridos para `save_rating`:
  - `client` -> `clientes.editar`
  - `prospect` -> `prospectos.editar`
  - `user` -> `configuracion_usuarios.editar`
## Refuerzo agentico posterior 2026-08-07

- Las acciones de riesgo requieren confirmed=true y devuelven HTTP 409 controlado si falta, aunque la política del perfil no las enumere.
- list_knowledge_page_revisions requiere knowledge:read y page_id; sin ese parámetro devuelve HTTP 422 con agent_action_validation_error.
- El resolver genérico reconoce booking_appointment y /api/v1/booking/appointments/{id}. agent/modules enumera módulos publicados; los activos sin manifest no deben considerarse navegables ni accionables. agent/corechat/mentions requiere q.
## Calidad agentica 2026-08-07

- instructions.md separa la autenticación en una sección Markdown parseable y exige escoger uno de los headers documentados.
- El runtime agentic normaliza España + UTC a Europe/Madrid y aplica reglas operativas por defecto cuando detecta un placeholder; no escribe configuración durante GET.

## Altas staff de Clientes y Prospectos (2026-08-15)

- `POST /api/v1/staff/clients` y `POST /api/v1/staff/prospects` aceptan la identidad básica compartida: `name`, tipo (`persona|autonomo|empresa`), `dni`, `document_type`, `nationality`, contacto, dirección, origen y notas.
- La validación pertenece a `ContactCreationService` y reutiliza `CoreIdentityProfile`: Empresa exige razón social, `document_type=cif` y CIF; Persona y Autónomo admiten DNI, NIE o Pasaporte, nunca CIF. NIE exige nacionalidad.
- Las rutas externas y staff conservan el mismo servicio, duplicados, webhooks, hooks de cliente, permisos y respuestas de error; la app Flutter sólo refleja estas reglas para evitar intentos inválidos.
