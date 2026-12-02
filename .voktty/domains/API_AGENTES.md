# API Agentica para CRM - Plan de Cobertura y Ejecucion

Fecha de consolidacion: 2026-06-23

## Refuerzo contractual 2026-08-07

- Las excepciones de `POST /api/v1/agent/actions/{action}` se transforman en
  JSON controlado con `ok=false`, `action`, `message`, `error_code`,
  `warnings`, `request_id`, `X-Request-Id` y `X-Correlation-Id`; nunca deben
  terminar en HTML.
- `agent_action_forbidden` identifica scopes insuficientes,
  `agent_action_confirmation_required` identifica una confirmación pendiente y
  `agent_action_upstream_error` identifica una excepción del servicio core o
  adaptador; el detalle técnico solo queda en logs seguros.
- `list_extractions` solo se publica como disponible cuando la configuración
  `extractions_integration_v1` tiene `is_enabled=true` y `can_read_records=true`;
  mientras tanto responde 403 JSON controlado y no se anuncia como habilitada.
- La base absoluta agentica se normaliza como `https://<tenant>/api/v1`.
  `helpers.php` elimina prefijos `/api` repetidos y fuerza HTTPS para URLs del
  CRM; las URLs de terceros no se reescriben.
- Las acciones de colección mantienen su `entity_type`, pero devuelven
  `entity_id=null` y una `canonical_url` de colección, nunca un identificador
  artificial `0`.
- `instructions.md` publica los dos métodos de autenticación por separado con
  `<API_KEY>` y usa el `X-Agent-Name` efectivo de la key o del perfil.
- `GET /api/v1/agent/capabilities`, `GET /api/v1/capabilities` e
  `instructions.md` publican `scope_catalog`: cada permiso incluye finalidad,
  acciones o endpoints, precondiciones y reglas de actuación segura. El agente
  debe leerlo junto a `action_catalog` antes de usar una capacidad nueva.
- La gestión visual de API Keys expone también `campaigns:*`,
  `communications:*`, `knowledge:*`, `mailboxes:*` y `media:*`. En
  comunicaciones el contrato agentic usa los endpoints REST de preferencias y
  supresiones; el resto se ofrece mediante acciones agenticas con sus
  `required_scopes`.

## Objetivo
- Permitir que agentes IA como Hermes operen el CRM completo desde atras, sin navegar la UI staff como un humano.
- Reutilizar la REST API existente como plano de control machine-to-machine.
- Evitar exponer `router.php?view=...&action=...` como pseudo-API publica.

## Base existente reutilizable
- REST publica versionada en `/api/v1`.
- API keys con `key_prefix + key_hash`, expiracion, rate limit y scopes.
- OpenAPI y docs publicadas.
- Endpoint de descubrimiento `GET /api/v1/capabilities`.
- UI de administracion de API keys y politicas en `Configuración API`.

Archivos base:
- `api/index.php`
- `api/Auth.php`
- `api/resources/*`
- `api/openapi.json`
- `docs/api/README.md`
- `views/configuracion_api.php`

## Audiencias y compatibilidad de contrato

- La API sigue bajo `/api/v1`; separar contratos no cambia endpoints, API keys, scopes ni payloads ya publicados.
- `RouteContractCatalog` clasifica rutas externas, agentic (`/agent/*`), staff (`/staff/*`) y portal (`/portal/*`) para que cada consumidor tenga su propia especificación.
- `scripts/audit_api_openapi.php` emite un informe no bloqueante durante el inventario histórico; `--strict` conserva el modo que falla ante operaciones sin contrato.
- Las respuestas de catálogo modular mantienen `agent_manifest` para consumidores existentes y exponen también `agent_api` más `agent_contract_source` para integraciones nuevas.
- Los módulos que necesiten scopes y operaciones ejecutables usan `module_api` v1. `GET /api/v1/agent/capabilities` expone únicamente contratos de módulos activos y filtra sus operaciones por scope de la API key; `GET|POST /agent/modules/{slug}/operations/{operation}` mantiene autenticación, auditoría y confirmación en el core.

## Contrato canónico de creación de tareas

- `TaskService::create()` es la única ruta de negocio para crear tareas desde la UI staff, `POST /api/v1/tasks` y la acción agentic `create_task`.
- `due_at` es el único campo de vencimiento admitido (`YYYY-MM-DD HH:MM:SS` o formato ISO compatible). Los aliases como `due_date` y `due_time` se rechazan con validación, nunca se ignoran.
- El contrato cubre relaciones manuales, etiquetas, asignados y grupos, tipo de tarea, recordatorios, hooks de módulos, webhooks core y notificaciones a asignados. Cualquier nuevo campo de creación debe añadirse simultáneamente al servicio, OpenAPI y `AgentManifestRegistry`.

## Diagnostico de cobertura (snapshot 2026-06-23)

Esta matriz conserva el punto de partida de la iniciativa; no sustituye al router ni a `api/openapi.json` como fuente de verdad del runtime. Cualquier nueva operación debe actualizar su contrato OpenAPI y la acción agentic correspondiente cuando aplique.

La plataforma ya tiene una API real, pero no cubre todavia la semantica completa del CRM.

Cobertura REST core actual:
- Clientes:
  - `GET /clients`
  - `POST /clients`
  - `GET /clients/{id}`
  - `PUT|PATCH /clients/{id}`
- Prospectos:
  - `GET /prospects`
  - `POST /prospects`
  - `GET /prospects/{id}`
  - `PUT|PATCH /prospects/{id}`
- Notas:
  - `GET /notes`
  - `POST /notes`
  - `GET /notes/{id}`
  - `PUT|PATCH /notes/{id}`
  - `DELETE /notes/{id}`
- Tickets:
  - `GET /tickets`
  - `POST /tickets`
  - `GET /tickets/{id}`
- Tareas:
  - `GET /tasks`
  - `POST /tasks`
  - `GET /tasks/{id}`
  - `PUT|PATCH /tasks/{id}`
  - `POST /tasks/{id}/complete`
- Lectura operativa:
  - `GET /calendar/events`
  - `GET /dashboard`
- Infraestructura:
  - `GET /capabilities`
  - webhooks
  - inbound mappings

Problema central:
- Gran parte del comportamiento real del CRM sigue en `actions/...` del shell web.
- Por tanto, un agente externo no puede aun replicar de forma completa lo que hoy hace un usuario staff.

## Mapa de gaps por dominio

### 1. Clientes
REST actual:
- CRUD basico.

Operativa real web no expuesta aun:
- notas vinculadas,
- interacciones,
- tags,
- asignacion/desasignacion de staff,
- importacion,
- portal cliente,
- revert de snapshot,
- conversion de interaccion a tarea,
- bulk actions.

Evidencia:
- `actions/clients/add_note.php`
- `actions/clients/add_interaction.php`
- `actions/clients/assign_tag.php`
- `actions/clients/assign_staff.php`
- `actions/clients/unassign_staff.php`
- `actions/clients/toggle_portal_login.php`
- `actions/clients/send_portal_reset_email.php`
- `actions/clients/interaction_to_task.php`
- `actions/clients/bulk_delete.php`

### 2. Prospectos
REST actual:
- CRUD basico.

Operativa real web no expuesta aun:
- convertir prospecto a cliente,
- interacciones y follow-up,
- labels,
- representatives,
- scoring/followup auxiliares,
- bulk actions,
- conversion de interaccion a tarea.

Evidencia:
- `actions/prospectos/convert.php`
- `actions/prospectos/add_interaction.php`
- `actions/prospectos/assign_label.php`
- `actions/prospectos/create_representative.php`
- `actions/prospectos/update_followup_status.php`
- `actions/prospectos/save_followup_routes.php`
- `actions/prospectos/bulk_delete.php`
- `actions/prospectos/interaction_to_task.php`

### 3. Tareas
REST actual:
- CRUD razonable con assignees y labels en payload.
- `complete`.

Operativa real web no expuesta aun:
- subtareas,
- thread conversacional,
- alta/borrado de labels y categorias,
- cambio granular de status/step/due date,
- acciones sueltas que hoy usa la UI.

Evidencia:
- `actions/tareas/subtask_create.php`
- `actions/tareas/subtask_delete.php`
- `actions/tareas/subtask_toggle.php`
- `actions/tareas/thread_post.php`
- `actions/tareas/thread_messages.php`
- `actions/tareas/create_label.php`
- `actions/tareas/create_category.php`
- `actions/tareas/update_due_date.php`
- `actions/tareas/update_status.php`

### 4. Tickets
REST actual:
- listado,
- alta,
- detalle.

Operativa real web no expuesta aun:
- reply,
- close,
- reopen,
- tags,
- upsert de contacto,
- borrado.

Evidencia:
- `actions/tickets/reply.php`
- `actions/tickets/close.php`
- `actions/tickets/reopen.php`
- `actions/tickets/assign_tag.php`
- `actions/tickets/unassign_tag.php`
- `actions/tickets/upsert_contact.php`
- `actions/tickets/delete.php`

### 5. Notas
REST actual:
- CRUD bastante util.

Gap actual:
- thread de nota no expuesto,
- algunas semanticas internas enriquecidas de editor o asignaciones pueden quedar fuera del contrato.

Evidencia:
- `actions/notas/thread_post.php`
- `actions/notas/thread_messages.php`
- `actions/notas/bulk_assign_category.php`

### 6. Calendario
REST actual:
- solo lectura operativa de eventos.

Gap actual:
- no hay creacion/actualizacion/movimiento/borrado de eventos desde REST.

Evidencia:
- `router.php?view=calendario&action=create_event`
- `router.php?view=calendario&action=update_event`
- `router.php?view=calendario&action=delete_event`
- `router.php?view=calendario&action=move_event`
- `router.php?view=calendario&action=resize_event`

### 6.b Booking
Estado actual:
- integrado vía servicio core `BookingService` y REST dedicada.

Cobertura:
- `GET /booking/profile`
- `PATCH /booking/profile`
- `GET /booking/capabilities`
- servicios,
- ajustes,
- zonas o grupos,
- recursos o mesas,
- diario operativo por recurso,
- citas,
- asignación manual de recurso,
- disponibilidad por slots,
- movimiento, redimensión y cambios de estado desde API.

Capacidad agentica nueva:
- un agente puede descubrir el perfil activo del motor de reservas antes de operar;
- puede operar hoy tanto reservas genéricas como el perfil `restaurant`;
- puede gobernar la capa operativa completa del perfil activo sin usar `router.php`;
- en `restaurant`, puede decidir `party_size`, `preferred_group_id`, consultar slots filtrados y reasignar mesas/recursos;
- el contrato queda preparado para perfiles futuros como `vehicle_workshop`.

### 7. Media / documentos
REST actual:
- no hay una capa general publica para subir media, adjuntar media y relacionarla con entidades core.

Impacto:
- un agente no puede operar casos reales completos si no puede adjuntar documentos, imagenes o evidencias.

### 6.c Extracciones
Estado actual:
- los endpoints de extracciones ya aceptan API keys estándar con scopes dedicados.

Cobertura:
- `GET /integrations/extractions/records`
- `GET /integrations/extractions/export/n8n`
- `POST /integrations/extractions/records/mark-contacted`
- `POST /integrations/extractions/records/update-contact-status`

Capacidad agentica nueva:
- un agente ya no depende de una credencial exclusiva para n8n;
- puede reutilizar el mismo modelo de API key + scopes que el resto del CRM;
- extracciones queda alineado con el plano API estándar del CRM.

### 8. Modulos externos
Estado actual:
- el sistema modular soporta `views`, `actions`, `mounts`, `hooks`, `public_endpoints`.
- no existe todavia un contrato homologado de `api_resources` o `api_endpoints` integrados en `/api/v1`.

Impacto:
- aunque el core crezca, la promesa de "controlar todo el CRM" seguira incompleta si los modulos no pueden declararse dentro del plano API agentico.

## Decision de arquitectura

### Lo que si conviene hacer
- Reutilizar `/api/v1` como plano de control oficial.
- Extender la REST con recursos y comandos de negocio.
- Extraer logica de negocio desde `actions/...` hacia servicios reutilizables.
- Hacer que web y API consuman los mismos servicios.
- Mantener OpenAPI como contrato fuente.

### Lo que no conviene hacer
- No exponer `router.php?view=...&action=...` como API publica.
- No automatizar navegacion headless del panel como solucion principal.
- No crear un endpoint opaco tipo `execute_action(name, payload)`.

## Modelo de diseno propuesto

### A. Recursos + subrecursos + comandos
Patron recomendado:
- CRUD normal para recursos base.
- Subrecursos cuando haya colecciones relacionadas.
- Comandos explicitos para transiciones o acciones de negocio.

Ejemplos:
- `POST /clients/{id}/notes`
- `POST /clients/{id}/interactions`
- `POST /clients/{id}/tags`
- `DELETE /clients/{id}/tags/{tag}`
- `POST /clients/{id}/staff/{user_id}`
- `DELETE /clients/{id}/staff/{user_id}`
- `POST /prospects/{id}/convert`
- `POST /prospects/{id}/interactions`
- `POST /prospects/{id}/labels`
- `POST /tasks/{id}/subtasks`
- `PATCH /tasks/{id}/subtasks/{subtask_id}`
- `POST /tasks/{id}/thread/messages`
- `POST /tickets/{id}/reply`
- `POST /tickets/{id}/close`
- `POST /tickets/{id}/reopen`
- `POST /calendar/events`
- `PATCH /calendar/events/{id}`
- `DELETE /calendar/events/{id}`

### B. Servicios de aplicacion compartidos
Cada dominio debe tener una capa propia reusable:
- `ClientService`
- `ProspectService`
- `TaskService`
- `TicketService`
- `CalendarService`
- `MediaLinkService`

Uso esperado:
- `actions/...` de la UI llaman al servicio.
- `api/resources/...` llaman al mismo servicio.
- triggers, hooks y webhooks se disparan desde esa capa o en un borde bien definido.

## Requisitos especificos para agentes

### 1. Descubrimiento runtime
Extender `GET /api/v1/capabilities` para devolver:
- scopes efectivos,
- endpoints disponibles,
- modulos habilitados,
- operaciones por dominio,
- features opcionales activas,
- limites operativos relevantes.

Objetivo:
- Hermes puede autodescubrir lo que ese tenant permite.

### 2. Identidad y auditoria
Anadir soporte operativo a "service accounts" o "agent identities":
- nombre del agente,
- proposito,
- scopes,
- rotacion,
- estado activo.

Auditoria minima por request:
- `request_id`
- `api_key_id`
- `agent_name`
- `resource`
- `operation`
- `target_id`
- `actor_ip`
- `correlation_id` opcional

### 3. Idempotencia
Generalizar `Idempotency-Key` en escrituras sensibles:
- create,
- convert,
- reply,
- close/reopen,
- operaciones bulk,
- creacion de eventos o adjuntos.

### 4. Dry run y guardarrailes
Para operaciones destructivas o masivas:
- `dry_run=true`
- limites de lote
- confirmaciones de negocio en bulk
- errores accionables por item

### 5. Errores utiles para agentes
Mantener contrato consistente:
- codigos HTTP correctos,
- errores por campo,
- mensaje legible,
- codigos de regla cuando aplique.

## Modulos: extension del contrato

Objetivo:
- que los modulos externos puedan participar del plano agentico sin parches ad hoc en core.

Propuesta de manifest:
- anadir `api_resources` o `api_endpoints` a `manifest.json`.

Capacidades deseadas:
- declarar rutas,
- metodo,
- scope requerido,
- schema request/response,
- clase handler o archivo resource,
- bandera de exposicion OpenAPI,
- opcion de publicar capacidades runtime.

Consecuencia:
- `GestorModulos` podria registrar recursos API igual que hoy registra `views`, `actions`, `mounts` y `public_endpoints`.

## Fases recomendadas

### Fase 0 - Inventario y contrato
- Congelar mapa de cobertura real core.
- Definir naming y convenciones REST/command.
- Definir matriz de scopes agenticos.

Entregables:
- gap matrix por dominio,
- decision ADR corta,
- backlog priorizado.

### Fase 1 - Core agentic minimo util
- Completar clientes.
- Completar prospectos.
- Completar tickets.
- Completar tareas.
- Completar calendario write.

Criterio de salida:
- un agente puede gestionar ciclo comercial y operativo core sin tocar UI.

### Fase 2 - Media y documentos
- upload de media,
- linking/unlinking a entidades,
- preview metadata,
- permisos por tipo de archivo o entidad.

### Fase 3 - Descubrimiento, auditoria e idempotencia fuerte
- ampliar capabilities,
- service accounts,
- correlacion,
- dry-run,
- bulk safe operations.

### Fase 4 - Modulos
- contrato `api_resources` en manifest,
- registry modular,
- inclusion selectiva en OpenAPI/capabilities.

### Fase 5 - Adaptador para Hermes / MCP
- ofrecer wrapper MCP o catalogo de tools generado desde OpenAPI/capabilities.
- el adaptador debe apoyarse en la REST, no en la UI.

## Backlog inicial sugerido

### Prioridad alta
- Tickets:
  - reply
  - close
  - reopen
  - tags
- Prospectos:
  - convert
  - interactions
  - labels
- Clientes:
  - interactions
  - notes
  - tags
  - assignees/staff
- Tareas:
  - subtasks
  - thread/messages
- Calendario:
  - create/update/delete

### Prioridad media
- media upload/linking
- bulk operations seguras
- dry_run
- idempotencia generalizada
- capabilities enriquecido

### Prioridad estructural
- extraer servicios de dominio desde `actions/...`
- definir contrato de API modular en manifests
- validacion automatica de OpenAPI en CI

## Riesgos
- Duplicacion de logica si se implementa API sin extraer servicios desde `actions/...`.
- Drift de contrato si no se actualiza `api/openapi.json`.
- Superficies parciales que parezcan completas y rompan a agentes en casos reales.
- Modulos externos fuera del plano API si no se define contrato modular desde el principio.

## Extracciones agenticas

Las extracciones importadas por `app_scrapper` son un recurso REST de solo contexto y curación; no convierten entidades ni envían mensajes por sí mismas.

- `GET /api/v1/extractions` requiere `extractions:read` y devuelve un listado paginado filtrable.
- `GET /api/v1/extractions/{id}` requiere `extractions:read` y expone la ficha enriquecida, incluida `introduction`, payload de origen y trazabilidad agentica.
- `PATCH /api/v1/extractions/{id}` requiere `extractions:write` para revisión, cualificación, prioridad, notas, etiquetas, estados y enlace de procedencia a una entidad ya creada.
- `POST /api/v1/extractions/{id}/contact-attempts` requiere `extractions:write` y sólo registra un contacto que ya fue efectuado por un canal autorizado.

El agente crea prospectos o clientes usando los recursos core y scopes `prospects:write` o `clients:write`; después puede enlazar esa entidad de vuelta a la extracción. El envío real conserva el scope del canal, por ejemplo `emails:send`.

## Recomendacion final
La estrategia correcta es:
- expandir la API REST existente,
- extraer logica de dominio comun,
- cubrir primero el core operativo real,
- y despues montar el adaptador para Hermes encima de esa base.

No conviene:
- automatizar clicks de la UI,
- ni publicar el router HTMX interno como si fuera una API estable.
## Auditoría agentica 2026-08-07

- Las acciones de riesgo exigen confirmación explícita aunque la política editable del perfil no las enumere: envíos/respuestas externas, publicaciones, conversiones, despacho/pausa/reanudación/cancelación, archivados y borrados. El agente debe enviar confirmed=true; si no, recibe HTTP 409 con agent_action_confirmation_required.
- list_knowledge_page_revisions es lectura y requiere knowledge:read; page_id es obligatorio y su ausencia responde HTTP 422 con agent_action_validation_error, warnings=[] y errors.
- El resolver genérico usa booking_appointment y /api/v1/booking/appointments/{id}. related/.../messages devuelve una colección vacía documentada porque Booking no persiste mensajes asociados.
- agent/modules representa módulos publicados con manifest; un módulo activo sin publicación no autoriza navegación ni acciones inferidas. agent/corechat/mentions exige q no vacío.
## Calidad de instrucciones y tenant efectivo 2026-08-07

- instructions.md publica Autenticación como sección Markdown independiente y documenta exactamente un header Bearer o X-API-Key por petición.
- Para un tenant español cuyo setting legado sea UTC, el runtime agentic expone Europe/Madrid. Si las reglas operativas persistidas contienen un placeholder, el agente recibe reglas agenticas por defecto y health no lo considera una incidencia de contrato.
