# API Agentica CRM - Backlog Ejecutable

Fecha de consolidacion: 2026-06-23
Documento base:
- `PROMPTS/docs/API_AGENTES.md`

## Objetivo de este backlog
- Convertir el plan agentico en una secuencia de trabajo ejecutable.
- Priorizar por impacto real sobre Hermes y otros agentes.
- Reducir riesgo de duplicar logica entre UI y REST.

## Principios de ejecucion
- No crear endpoints nuevos si la logica sigue atrapada en `actions/...`.
- Cada entrega debe incluir:
  - servicio de dominio reusable,
  - endpoint REST,
  - scope,
  - OpenAPI,
  - test happy path,
  - test de auth/scope,
  - documentacion contractual.
- Siempre que una accion web y una accion API hagan lo mismo, ambas deben terminar usando el mismo servicio.

## Orden recomendado
1. Tickets
2. Prospectos
3. Clientes
4. Tareas
5. Calendario
6. Media / documentos
7. Capabilities enriquecido
8. Modulos API
9. Adaptador Hermes / MCP

Motivo:
- `tickets`, `prospectos` y `clientes` concentran el mayor gap entre operativa staff real y REST publica.
- `tareas` ya tiene una base mejor que el resto.
- `calendario` hoy solo lee.

## Epica 0 - Base estructural

### E0.1 Inventario tecnico congelado
Objetivo:
- dejar trazada una matriz exacta `actions web -> servicio -> endpoint REST`.

Trabajo:
- listar acciones por dominio,
- marcar cobertura REST actual,
- marcar cobertura planificada.

Entregables:
- tabla de mapeo en documento tecnico o ADR breve.

Criterio de aceptacion:
- cada accion relevante de `clients`, `prospectos`, `tickets`, `tareas` tiene estado `cubierta`, `faltante` o `descartada`.

Dependencias:
- ninguna.

### E0.2 Convencion REST/command
Objetivo:
- fijar naming antes de abrir endpoints.

Trabajo:
- definir cuando usar:
  - subrecurso,
  - command endpoint,
  - patch parcial,
  - delete logico vs delete duro.

Entregables:
- anexo corto en `PROMPTS/docs/API_AGENTES.md` o ADR.

Criterio de aceptacion:
- no quedan decisiones ambiguas tipo `POST /close` vs `PATCH status=closed`.

### E0.3 Servicios de dominio base
Objetivo:
- crear esqueleto para no seguir metiendo logica en controladores.

Trabajo:
- crear namespace de servicios de aplicacion:
  - `src/Application/Service/TicketService.php`
  - `src/Application/Service/ProspectService.php`
  - `src/Application/Service/ClientService.php`
  - `src/Application/Service/TaskService.php`
  - `src/Application/Service/CalendarService.php`

Entregables:
- clases base,
- contratos minimos,
- primeros métodos por dominio.

Criterio de aceptacion:
- al menos una accion web y una accion REST de un mismo dominio comparten ya servicio.

## Epica 1 - Tickets agenticos

### Contexto
REST actual:
- list,
- create,
- show.

Gap prioritario:
- reply,
- close,
- reopen,
- tags,
- contacto,
- delete.

### E1.1 Extraer servicio TicketService
Trabajo:
- mover desde `actions/tickets/*` la logica de:
  - reply,
  - close,
  - reopen,
  - tag assign/unassign,
  - upsert_contact.

Entregables:
- `TicketService`,
- refactor de acciones web para consumirlo.

Criterio de aceptacion:
- UI tickets sigue funcionando sin regresion manual obvia.

### E1.2 Endpoints REST tickets write
Endpoints objetivo:
- `POST /tickets/{id}/reply`
- `POST /tickets/{id}/close`
- `POST /tickets/{id}/reopen`
- `POST /tickets/{id}/tags`
- `DELETE /tickets/{id}/tags/{tag}`
- `PATCH /tickets/{id}/contact`
- `DELETE /tickets/{id}`

Scopes:
- `tickets:write`

Entregables:
- rutas en `api/index.php`,
- ampliacion de `TicketsResource`,
- OpenAPI.

Criterio de aceptacion:
- un agente puede operar el ciclo completo de ticket desde REST.

### E1.3 Tests tickets
Tests minimos:
- 401 sin key,
- 403 sin scope,
- 404 ticket inexistente,
- reply crea mensaje,
- close cambia estado,
- reopen cambia estado,
- tags se asignan y eliminan,
- delete responde contrato consistente.

## Epica 2 - Prospectos agenticos

### Contexto
REST actual:
- CRUD basico.

Gap prioritario:
- convert,
- interactions,
- labels,
- follow-up operativo,
- representative,
- bulk seguro.

### E2.1 Extraer ProspectService
Trabajo:
- mover logica desde:
  - `convert.php`
  - `add_interaction.php`
  - `assign_label.php`
  - `remove_label.php`
  - `update_followup_status.php`
  - `interaction_to_task.php`

Entregables:
- `ProspectService`,
- acciones web apoyadas en servicio.

### E2.2 Endpoints REST prospectos operativos
Endpoints objetivo:
- `POST /prospects/{id}/convert`
- `POST /prospects/{id}/interactions`
- `POST /prospects/{id}/labels`
- `DELETE /prospects/{id}/labels/{label}`
- `PATCH /prospects/{id}/followup`
- `POST /prospects/{id}/representatives`
- `POST /prospects/{id}/interaction-to-task`

Scopes:
- `prospects:write`
- `tasks:write` donde aplique transformar a tarea.

Criterio de aceptacion:
- Hermes puede convertir lead, registrar actividad y reencolar seguimiento sin UI.

### E2.3 Bulk seguro prospectos
Endpoints objetivo:
- `POST /prospects/bulk/delete`
- `POST /prospects/bulk/labels`

Guardarrailes:
- `dry_run`
- max items
- respuesta por item

## Epica 3 - Clientes agenticos

### Contexto
REST actual:
- CRUD basico.

Gap prioritario:
- notes,
- interactions,
- tags,
- staff assignments,
- portal,
- interaction-to-task.

### E3.1 Extraer ClientService
Trabajo:
- mover logica desde:
  - `add_note.php`
  - `add_interaction.php`
  - `assign_tag.php`
  - `remove_tag.php`
  - `assign_staff.php`
  - `unassign_staff.php`
  - `toggle_portal_login.php`
  - `send_portal_reset_email.php`
  - `interaction_to_task.php`

### E3.2 Endpoints REST clientes operativos
Endpoints objetivo:
- `POST /clients/{id}/notes`
- `POST /clients/{id}/interactions`
- `POST /clients/{id}/tags`
- `DELETE /clients/{id}/tags/{tag}`
- `POST /clients/{id}/staff/{user_id}`
- `DELETE /clients/{id}/staff/{user_id}`
- `PATCH /clients/{id}/portal`
- `POST /clients/{id}/portal/reset-password`
- `POST /clients/{id}/interaction-to-task`

Scopes:
- `clients:write`
- `notes:write` o internal reuse segun decision final
- `tasks:write` cuando se cree tarea

Criterio de aceptacion:
- un agente puede trabajar cuenta/cliente sin tener que abrir la ficha web.

## Epica 4 - Tareas agenticas completas

### Contexto
REST actual:
- buena base.

Gap prioritario:
- subtasks,
- thread/messages,
- labels/catalogo,
- categorias,
- updates granulares usados por UI.

### E4.1 Extraer TaskService
Trabajo:
- consolidar logica hoy distribuida entre `TasksResource` y `actions/tareas/*`.

### E4.2 Endpoints REST tareas avanzadas
Endpoints objetivo:
- `GET /tasks/{id}/subtasks`
- `POST /tasks/{id}/subtasks`
- `PATCH /tasks/{id}/subtasks/{subtask_id}`
- `DELETE /tasks/{id}/subtasks/{subtask_id}`
- `GET /tasks/{id}/thread/messages`
- `POST /tasks/{id}/thread/messages`
- `POST /tasks/labels`
- `DELETE /tasks/labels/{id}`
- `POST /tasks/categories`
- `DELETE /tasks/categories/{id}`

Criterio de aceptacion:
- Hermes puede gestionar una tarea compleja con checklist y conversación.

## Epica 5 - Calendario write

### Contexto
REST actual:
- solo lectura.

### E5.1 Extraer CalendarService
Trabajo:
- mover logica usada por `router.php?view=calendario&action=*`.

### E5.2 Endpoints REST calendario
Endpoints objetivo:
- `POST /calendar/events`
- `PATCH /calendar/events/{id}`
- `DELETE /calendar/events/{id}`
- `POST /calendar/events/{id}/move`
- `POST /calendar/events/{id}/resize`

Scopes:
- `calendar:write` nuevo.

Criterio de aceptacion:
- agente puede crear o replanificar agenda desde REST.

## Epica 6 - Media y documentos

### E6.1 Contrato base de upload
Endpoints objetivo:
- `POST /media`
- `GET /media/{id}`
- `DELETE /media/{id}`

### E6.2 Linking por entidad
Endpoints objetivo:
- `POST /clients/{id}/media`
- `DELETE /clients/{id}/media/{media_id}`
- repetir patron para prospects, tickets, notes, tasks.

Criterio de aceptacion:
- agente puede adjuntar evidencias a cualquier entidad core relevante.

## Epica 7 - Agent identities, audit e idempotencia

### E7.1 Service accounts
Trabajo:
- modelo de identidad de agente separado del humano si se decide.

### E7.2 Auditoria enriquecida
Trabajo:
- log por request con:
  - `request_id`
  - `api_key_id`
  - `agent_name`
  - `resource`
  - `operation`
  - `target_id`
  - `correlation_id`

### E7.3 Idempotencia generalizada
Trabajo:
- soporte transversal de `Idempotency-Key` para creates y comandos sensibles.

## Epica 8 - Capabilities enriquecido

### E8.1 Descubrimiento machine-readable
Trabajo:
- hacer que `GET /capabilities` no solo liste endpoints estaticos, sino:
  - operaciones por dominio,
  - scopes resueltos,
  - modulos API disponibles,
  - features opcionales.

Criterio de aceptacion:
- Hermes puede saber por tenant qué puede hacer sin configuración manual extra.

## Epica 9 - Modulos API

### E9.1 Contrato manifest
Trabajo:
- definir `api_resources` o `api_endpoints` en `manifest.json`.

Campos minimos:
- `id`
- `method`
- `path`
- `scope`
- `handler`
- `openapi`
- `capability`

### E9.2 Registry modular
Trabajo:
- extender `GestorModulos` para descubrir y registrar recursos API de módulos habilitados.

### E9.3 Integracion OpenAPI/capabilities
Trabajo:
- exponer recursos de módulos también en contrato y capacidades runtime.

## Epica 10 - Wrapper Hermes / MCP

### E10.1 Catalogo de tools
Trabajo:
- generar capa de herramientas consumible por Hermes a partir de:
  - OpenAPI,
  - `capabilities`.

### E10.2 Restricciones operativas
Trabajo:
- mapear scopes, dry-run y seguridad a herramientas.

## Hitos de entrega

### Hito A - Ciclo ticket completo
Incluye:
- E1.1
- E1.2
- E1.3

Salida:
- un agente puede crear, responder y cerrar tickets.

### Hito B - Lead lifecycle completo
Incluye:
- E2.1
- E2.2
- parte de E2.3

Salida:
- un agente puede crear lead, etiquetarlo, registrar actividad y convertirlo.

### Hito C - Cliente operativo
Incluye:
- E3.1
- E3.2

Salida:
- un agente puede gestionar cliente y seguimiento sin UI.

### Hito D - Work management completo
Incluye:
- E4.*
- E5.*

Salida:
- un agente puede mover trabajo y agenda end-to-end.

## Criterio de exito global
Se considerara que la `API agentica v1` esta lista cuando:
- Hermes pueda operar tickets, prospectos, clientes, tareas y calendario sin abrir UI.
- La REST y la UI compartan servicios de dominio para las operaciones cubiertas.
- OpenAPI refleje la superficie real.
- `capabilities` permita descubrimiento runtime suficiente.
- Los modulos tengan una ruta clara para exponerse en el mismo plano API.
