# CRM API v1 - Guía para desarrolladores de módulos

## URLs base
- API JSON: `/api/v1`
- OpenAPI externo: `/api/openapi.json`
- Docs visuales: `/api/docs.php`
- Capacidades runtime: `/api/v1/capabilities`

## Audiencias de contrato

La API conserva las mismas URLs bajo `/api/v1`, pero separa su documentación por consumidor para no exponer como API externa rutas de portal o staff:

- externa: `api/external-openapi.json` (servido de forma combinada en `/api/openapi.json`);
- agentic: `api/agent-openapi.json` y descubrimiento runtime;
- staff: `api/staff-openapi.json`;
- portal: `api/portal-openapi.json`.

Consulta [Contratos API por superficie](CONTRATOS_SUPERFICIES.md) para compatibilidad y estado de migración.

## Autenticación
Se acepta cualquiera de estos formatos:
- `Authorization: Bearer crm_xxxxx`
- `X-API-Key: crm_xxxxx`

## Contrato estándar de respuesta
Todas las respuestas incluyen:
- `request_id` en body JSON
- header `X-Request-Id`
- header `X-Correlation-Id`

Éxito (200/201):
```json
{
  "ok": true,
  "message": "OK",
  "data": {},
  "request_id": "req_123abc"
}
```

Error (4xx/5xx):
```json
{
  "ok": false,
  "message": "Error de validación",
  "errors": [
    { "field": "name", "message": "El campo name es obligatorio" }
  ],
  "request_id": "req_123abc"
}
```

## Códigos de estado recomendados
- `200`: lectura/actualización correcta
- `201`: creación correcta
- `400`: payload o query inválida
- `401`: API key ausente o inválida
- `403`: scope insuficiente
- `404`: recurso no encontrado
- `422`: validación de negocio
- `429`: rate limit excedido

## Rate limit y CORS
Se gestionan desde **Configuración API** (`/configuracion_api.php`):
- `cors_allow_origins` ("*" o lista CSV)
- `rate_limit_per_min`
- `rate_limit_window_sec`
- override por API key con `rate_limit_per_min`

## Headers agentic soportados
Request:
- `X-Agent-Name`: nombre lógico del agente que opera la key.
- `X-Correlation-Id`: correlación externa entre pasos/workflows.
- `Idempotency-Key`: replay seguro para escrituras sensibles.

Response:
- `X-Request-Id`
- `X-Correlation-Id`
- `X-Idempotency-Replayed: 1` cuando la respuesta proviene de caché idempotente.

## Idempotencia y auditoría
- Las escrituras `POST|PUT|PATCH|DELETE` aceptan `Idempotency-Key`.
- La clave se evalúa por `api_key + method + path`.
- Si se reutiliza la misma clave con payload distinto, la API responde `409`.
- El replay actual usa TTL de 86400 segundos.
- Las requests autenticadas se registran en `core_audit_log` con:
  - `api_key_id`
  - `agent_name`
  - `request_id`
  - `correlation_id`
  - `method`
  - `path`
  - `status`

## Scopes y diseño por módulo
Convención recomendada por módulo:
- `<modulo>:read`
- `<modulo>:write`

Ejemplo para módulo tickets:
- `tickets:read`
- `tickets:write`

## Checklist para exponer un recurso de módulo
1. Crear `api/resources/<Modulo>Resource.php`.
2. Registrar rutas en `api/index.php` bajo `/api/v1`.
3. Proteger cada acción con `Auth::requireScope(...)`.
4. Responder con `Response::*` (`ok`, `created`, `validation`, `error`, etc.).
5. Añadir endpoint y schemas a `api/openapi.json`.
6. Añadir scopes en UI de administración de API keys.
7. Declarar la audiencia de contrato y actualizar su OpenAPI correspondiente.
8. Añadir tests de integración (auth, scope, validación y errores).

## Endpoint de capacidades
`GET /api/v1/capabilities` devuelve:
- API key activa (id, name, scopes)
- Endpoints core visibles
- Dominios y operaciones machine-readable
- Features agentic activas
- Headers soportados
- Límites efectivos
- Módulos instalados/habilitados

Es útil para que integradores validen en runtime qué puede hacer una key.

## Superficie agentica canónica
Endpoints:
- `GET /api/v1/agent/capabilities`
- `POST /api/v1/agent/actions/{action}`

Objetivo:
- ofrecer una capa de acciones de negocio estable para agentes IA sin obligarlos a conocer cada recurso REST o cada ruta HTMX interna.
- descubrir además manifests agentic de módulos cuando existan.

Acciones core iniciales:
- `create_task`
- `create_note`
- `create_calendar_event`
- `invite_event_participants`
- `move_prospect_stage`
- `log_interaction`

Contrato de respuesta de acción:
- `ok`
- `action`
- `data.entity_type`
- `data.entity_id`
- `data.canonical_url`
- `data.preview_url`
- `data.ui_visible_in`
- `data.warnings`
- `data.payload`

Notas operativas:
- `canonical_url` apunta al recurso API estable.
- `preview_url` apunta a la vista rápida HTML del CRM cuando existe.
- `ui_visible_in` enumera superficies donde el resultado debería aparecer (`tareas`, `notas`, `calendario`, `clientes`, `prospectos`).
- `GET /api/v1/agent/capabilities` filtra acciones según los scopes reales de la API key.
- Los módulos externos nuevos declaran `agent_api.version=1` en su `manifest.json`; `agent_manifest` se mantiene como alias legacy. Si no existe contrato, el runtime expone solo descubrimiento legacy desde `views`, `actions`, `provides` y `consumes`.

## Staff App API (core)
Scope requerido en la API key:
- `staff:mobile`

Autenticación por request en app staff:
- `X-API-Key: crm_xxxxx` (obligatorio)
- `Authorization: Bearer stf_xxxxx` (excepto login)

Endpoints:
- `POST /api/v1/staff/auth/login`
- `GET /api/v1/staff/auth/me`
- `POST /api/v1/staff/auth/heartbeat` (presencia móvil; la app lo envía mientras está activa)
- `GET /api/v1/staff/tasks`
- `POST /api/v1/staff/tasks`
- `POST /api/v1/staff/tasks/{id}/complete`
- `GET /api/v1/staff/notes`
- `POST /api/v1/staff/notes`
- `GET /api/v1/staff/notes/{id}`
- `PUT /api/v1/staff/notes/{id}`
- `GET /api/v1/staff/tickets`
- `GET /api/v1/staff/calendar`

Notas operativas:
- `POST /api/v1/staff/tasks` ya crea tareas con estado core normalizado (`por_hacer`, etc.) y resuelve `step_id`, para que aparezcan en las vistas normales del CRM.
- `POST /api/v1/staff/notes` crea notas manuales en `core_notes` con `source_module=staff_app`.
- `POST|PUT /api/v1/notes` ya no dependen de `notes:read` para devolver éxito: una key con `notes:write` puede crear/editar y recibir payload correcto sin falso `403`.
- La API de notas se auto-recupera si faltan `core_note_tags` o `core_note_media_links`, igual que el flujo web.

## Tareas API
Scopes:
- `tasks:read`
- `tasks:write`

Endpoints:
- `GET /api/v1/tasks`
- `POST /api/v1/tasks`
- `GET /api/v1/tasks/{id}`
- `PUT /api/v1/tasks/{id}`
- `PATCH /api/v1/tasks/{id}`
- `POST /api/v1/tasks/{id}/complete`

Filtros de lectura soportados:
- `q`
- `status`
- `priority`
- `client_id`
- `prospect_id`
- `assignee_id`
- `due_from`
- `due_to`

## Calendario API
Scope:
- `calendar:read`

Endpoint:
- `GET /api/v1/calendar/events`

Query recomendada:
- `start` y `end` en formato ISO/date
- `scope=global|client|prospect|module`
- `scope_id`
- `type`
- `sources`

## Dashboard API
Scope:
- `dashboard:read`

Endpoint:
- `GET /api/v1/dashboard`

Secciones opcionales:
- `summary`
- `tasks`
- `leads`
- `health`
- `response`
- `clients`

La sección `tasks` incluye `upcoming_tasks` y `recent_tasks`; esta última es
una cola corta de tareas abiertas ordenada por urgencia (vencidas, hoy,
próximas y sin fecha), no una métrica adicional.

## Booking API
Scopes:
- `booking:read`
- `booking:write`

Endpoints actuales:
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

Notas:
- `booking/profile` expone el perfil activo único del motor.
- `booking/capabilities` expone capacidades derivadas del perfil activo.
- La API ya soporta operación genérica y perfil `restaurant` en runtime.
- `booking/settings` acepta `restaurant_turnover_minutes` para colchón operativo.
- `booking/slots` acepta `party_size`, `group_id` y `preferred_group_id`.
- `booking/appointments` acepta `party_size` y preferencia de zona para autoasignación.

Login payload:
```json
{
  "email": "staff@empresa.com",
  "password": "******",
  "otp": "123456"
}
```

Respuesta login (resumen):
```json
{
  "ok": true,
  "data": {
    "access_token": "stf_xxxxx",
    "token_type": "Bearer",
    "expires_in": 43200,
    "user": { "id": 1, "name": "Staff", "email": "staff@empresa.com" }
  }
}
```

## Tickets en core API (primera integración real)
Scopes:
- `tickets:read`
- `tickets:write`

Endpoints:
- `GET /api/v1/tickets`
- `POST /api/v1/tickets`
- `GET /api/v1/tickets/{id}`
- `DELETE /api/v1/tickets/{id}`
- `POST /api/v1/tickets/{id}/reply`
- `POST /api/v1/tickets/{id}/close`
- `POST /api/v1/tickets/{id}/reopen`
- `POST /api/v1/tickets/{id}/tags`
- `DELETE /api/v1/tickets/{id}/tags/{tag_id}`
- `PATCH /api/v1/tickets/{id}/contact`

Payload mínimo de creación:
```json
{
  "name": "Nombre contacto",
  "email": "contacto@dominio.com",
  "message": "Texto de la solicitud"
}
```

Payloads operativos frecuentes:
```json
{ "message": "Respuesta desde staff/API" }
```

```json
{ "tag_id": 3 }
```

```json
{ "target": "client", "link_by_email": true }
```

## Prospectos en core API (operativa agentica)
Scopes:
- `prospects:read`
- `prospects:write`

Endpoints:
- `GET /api/v1/prospects`
- `POST /api/v1/prospects`
- `GET /api/v1/prospects/{id}`
- `PUT /api/v1/prospects/{id}`
- `PATCH /api/v1/prospects/{id}`
- `POST /api/v1/prospects/{id}/convert`
- `POST /api/v1/prospects/{id}/interactions`
- `POST /api/v1/prospects/{id}/labels`
- `DELETE /api/v1/prospects/{id}/labels/{label_id}`
- `PATCH /api/v1/prospects/{id}/followup`
- `POST /api/v1/prospects/{id}/interaction-to-task`

`GET /prospects/{id}` ya devuelve un detalle enriquecido con `labels` e `interactions` recientes para evitar navegación adicional por UI.

Payloads operativos frecuentes:
```json
{
  "interaction_type": "llamada",
  "outcome": "positivo",
  "summary": "Interesado en una demo",
  "next_step": "Enviar propuesta",
  "next_step_at": "2026-06-25 10:00:00",
  "source": "ai"
}
```

```json
{ "label_id": 4 }
```

```json
{ "status": "contactado" }
```

```json
{ "interaction_id": 18 }
```

## Clientes en core API (operativa agentica)
Scopes:
- `clients:read`
- `clients:write`

Endpoints:
- `GET /api/v1/clients`
- `POST /api/v1/clients`
- `GET /api/v1/clients/{id}`
- `PUT /api/v1/clients/{id}`
- `PATCH /api/v1/clients/{id}`
- `POST /api/v1/clients/{id}/notes`
- `POST /api/v1/clients/{id}/interactions`
- `POST /api/v1/clients/{id}/tags`
- `DELETE /api/v1/clients/{id}/tags/{tag_id}`
- `POST /api/v1/clients/{id}/staff/{user_id}`
- `DELETE /api/v1/clients/{id}/staff/{user_id}`
- `PATCH /api/v1/clients/{id}/portal`
- `POST /api/v1/clients/{id}/portal/reset-password`
- `POST /api/v1/clients/{id}/interaction-to-task`

`GET /clients/{id}` ya devuelve detalle enriquecido con `notes`, `interactions`, `tags`, `staff_assignments` y `portal_account`.

Payloads operativos frecuentes:
```json
{ "note": "Cliente contactado por teléfono", "media_id": 12 }
```

```json
{
  "interaction_type": "email",
  "outcome": "positivo",
  "summary": "Acepta revisar propuesta",
  "next_step": "Enviar contrato",
  "next_step_at": "2026-06-26 09:30:00",
  "source": "ai"
}
```

```json
{ "tag_id": 7 }
```

```json
{ "new_tag_name": "VIP", "new_tag_color": "#F97316" }
```

```json
{ "role_label": "account_manager" }
```

```json
{ "enabled": true }
```

```json
{ "interaction_id": 33 }
```

## Tareas en core API (operativa agentica avanzada)
Scopes:
- `tasks:read`
- `tasks:write`

Endpoints adicionales:
- `GET /api/v1/tasks/{id}/subtasks`
- `POST /api/v1/tasks/{id}/subtasks`
- `PATCH /api/v1/tasks/{id}/subtasks/{subtask_id}`
- `DELETE /api/v1/tasks/{id}/subtasks/{subtask_id}`
- `GET /api/v1/tasks/{id}/thread/messages`
- `POST /api/v1/tasks/{id}/thread/messages`
- `PATCH /api/v1/tasks/{id}/status`
- `PATCH /api/v1/tasks/{id}/due-date`
- `POST /api/v1/tasks/labels`
- `POST /api/v1/tasks/categories`

Payloads frecuentes:
```json
{ "title": "Llamar al cliente antes del viernes" }
```

```json
{ "checked": true }
```

```json
{ "message": "He subido el presupuesto y queda pendiente revisión legal." }
```

```json
{ "status": "en_progreso" }
```

```json
{ "due_at": "2026-06-27 18:00:00" }
```

```json
{ "name": "Bloqueado", "color": "#DC2626" }
```

```json
{ "name": "Onboarding" }
```

## Calendario API write
Scopes:
- `calendar:read`
- `calendar:write`

Endpoints:
- `GET /api/v1/calendar/events`
- `POST /api/v1/calendar/events`
- `GET /api/v1/calendar/events/{id}`
- `PATCH /api/v1/calendar/events/{id}`
- `DELETE /api/v1/calendar/events/{id}`
- `POST /api/v1/calendar/events/{id}/move`
- `POST /api/v1/calendar/events/{id}/resize`

Cobertura actual de escritura:
- `core_calendar_events` y sus participantes staff.
- No incluye todavía citas `booking` ni otras fuentes externas del feed.

## Booking API
Scopes:
- `booking:read`
- `booking:write`

Endpoints:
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

Cobertura actual:
- perfil, capacidades y configuración operativa del motor `booking`
- servicios, zonas y recursos del perfil activo
- citas/reservas de booking como dominio controlable por API
- diario operativo por recurso o mesa
- autoasignación y reasignación manual de recursos
- integración operativa con calendario vía `source=booking` y `calendar_ref=booking:{id}`

Payload mínimo de cita:
```json
{
  "service_id": 1,
  "date": "2026-06-28",
  "time": "10:00",
  "guest_name": "María Gómez",
  "guest_email": "maria@example.com"
}
```

Payload recomendado para restaurante:
```json
{
  "service_id": 1,
  "date": "2026-06-28",
  "time": "14:00",
  "guest_name": "María Gómez",
  "guest_email": "maria@example.com",
  "party_size": 4,
  "preferred_group_id": 2,
  "notes": "Mesa tranquila"
}
```

Operaciones frecuentes:
```json
{ "status": "confirmed" }
```

```json
{ "start_at": "2026-06-28 12:00:00" }
```

```json
{ "delta_minutes": 30, "start_at": "2026-06-28 12:00:00", "end_at": "2026-06-28 13:00:00" }
```

## Extracciones API
Scopes:
- `extractions:read`
- `extractions:write`

Endpoints:
- `GET /api/v1/integrations/extractions/records`
- `GET /api/v1/integrations/extractions/export/n8n`
- `POST /api/v1/integrations/extractions/records/mark-contacted`
- `POST /api/v1/integrations/extractions/records/update-contact-status`

Autenticación:
- `Authorization: Bearer crm_xxxxx` o `X-API-Key: crm_xxxxx`

Notas:
- `extractions:read` cubre lectura de registros y export compacto.
- `extractions:write` cubre marcado de contacto y actualización de estado.

Payload mínimo de creación:
```json
{
  "title": "Reunión de seguimiento",
  "event_type": "meeting",
  "start_at": "2026-06-28 10:00:00",
  "end_at": "2026-06-28 11:00:00"
}
```

Payload enriquecido frecuente:
```json
{
  "title": "Kickoff con cliente",
  "event_type": "meeting",
  "description": "Revisar alcance, calendario y responsables.",
  "location": "Oficina central",
  "start_at": "2026-06-28 10:00:00",
  "end_at": "2026-06-28 11:00:00",
  "color": "indigo",
  "client_id": 42,
  "staff_user_ids": [3, 9],
  "meeting_channel": "presencial",
  "notify_policy": "staff_and_clients"
}
```

Mover y redimensionar:
```json
{ "start_at": "2026-06-28 12:00:00" }
```

```json
{ "delta_minutes": 30, "start_at": "2026-06-28 12:00:00", "end_at": "2026-06-28 13:00:00" }
```

## Smoke tests de integración API
Script incluido:
- `tests/api_rest_smoke.php`

Ejemplo:
```bash
php tests/api_rest_smoke.php --base=https://tu-dominio.es --key=crm_xxxxx
```

Con key de solo lectura para validar `403` en escritura:
```bash
php tests/api_rest_smoke.php --base=https://tu-dominio.es --key=crm_rw_xxxxx --read-key=crm_ro_xxxxx
```
