# 05 — API REST y Capa Agéntica

## API REST v1

### Endpoint base
```
https://<tenant>.nexgestion.es/api/v1
```

### Autenticación

| Método | Header |
|--------|--------|
| API Key | `Authorization: Bearer <key>` o `X-API-Key: <key>` |
| Agente | `X-Agent-Name: Samantha` |
| Idempotencia | `Idempotency-Key: <uuid>` |
| Correlación | `X-Correlation-Id: <uuid>` |

### Rate Limit

- **60 req/min** por defecto (configurable por tenant)
- Headers de respuesta: `X-RateLimit-*`
- Código 429 al exceder

### Scopes disponibles

| Scope | Operaciones |
|-------|-------------|
| `clients:read/write` | CRUD de clientes |
| `prospects:read/write` | CRUD de prospectos, conversión, followup |
| `tickets:read/write` | Tickets, replies, cierre |
| `tasks:read/write` | Tareas, asignación, completado |
| `notes:read/write` | Notas enriquecidas |
| `calendar:read/write` | Eventos, invitaciones, recordatorios |
| `commercial_documents:read/write` | Presupuestos, propuestas, estados, envío |
| `emails:read/send` | Correo electrónico |
| `dashboard:read` | KPIs y métricas |
| `webhooks:read/write` | Gestión de webhooks |
| `agent:read` | Perfil runtime, instrucciones, conocimiento |
| `agent:memory:write` | Memoria remota del agente |
| `forms:read/write` | Formularios |
| `forms:publish` | Publicación de formularios |
| `forms:responses:read/write` | Submissions de formularios |
| `knowledge:read/write` | Base de conocimiento |
| `knowledge:publish` | Publicación portal de conocimiento |
| `help:read` | Acceso temporal CRM → Labs para la ayuda funcional de uso |
| `booking:read/write` | Citas y booking |
| `inbound:read/write` | Inbound API (mappings + ingesta) |
| `staff:mobile` | App móvil staff |
| `extractions:read/write` | Extracciones de datos |

`help:read` no convierte al chatbot funcional en un agente operativo. Es un
scope temporal incluido en el acceso firmado que el CRM entrega a Labs para
buscar documentación publicada y responder dudas de uso; no concede permisos
de lectura o escritura sobre clientes, facturas, tareas u otras entidades.

### Endpoints REST principales

#### Clientes
```
GET    /api/v1/clients?limit=20&page=1&search=término
POST   /api/v1/clients
GET    /api/v1/clients/{id}
PATCH  /api/v1/clients/{id}
POST   /api/v1/clients/{id}/notes
POST   /api/v1/clients/{id}/interactions
POST   /api/v1/clients/{id}/tags
DELETE /api/v1/clients/{id}/tags/{tag_id}
PATCH  /api/v1/clients/{id}/portal
POST   /api/v1/clients/{id}/portal/reset-password
```

#### Prospectos
```
GET    /api/v1/prospects?limit=10
POST   /api/v1/prospects
PATCH  /api/v1/prospects/{id}/followup
POST   /api/v1/prospects/{id}/convert
```

#### Tickets
```
GET    /api/v1/tickets
GET    /api/v1/tickets/{id}
POST   /api/v1/tickets/{id}/reply
POST   /api/v1/tickets/{id}/close
POST   /api/v1/tickets/{id}/reopen
```

#### Tareas
```
GET    /api/v1/tasks?limit=10
POST   /api/v1/tasks
PATCH  /api/v1/tasks/{id}
POST   /api/v1/tasks/{id}/complete
GET    /api/v1/tasks/{id}/subtasks
POST   /api/v1/tasks/{id}/subtasks
POST   /api/v1/tasks/{id}/thread/messages
```

#### Calendario
```
GET    /api/v1/calendar/events?start=2026-07-01T00:00:00Z&end=2026-07-31T23:59:59Z
POST   /api/v1/calendar/events
GET    /api/v1/calendar/events/{id}
PATCH  /api/v1/calendar/events/{id}
POST   /api/v1/calendar/events/{id}/invite
POST   /api/v1/calendar/events/{id}/remind
```

#### Documentos comerciales
```
GET    /api/v1/commercial-documents
GET    /api/v1/commercial-documents/budget/{id}
GET    /api/v1/commercial-documents/proposal/{id}
```

#### Formularios
```
GET    /api/v1/forms
POST   /api/v1/forms
PATCH  /api/v1/forms/{id}
DELETE /api/v1/forms/{id}
POST   /api/v1/forms/{id}/publish
POST   /api/v1/forms/{id}/duplicate
GET    /api/v1/forms/{id}/submissions
GET    /api/v1/form-submissions?form_id=9
GET    /api/v1/form-submissions/{id}
PATCH  /api/v1/form-submissions/{id}
```

#### Knowledge
```
GET    /api/v1/knowledge/books
POST   /api/v1/knowledge/books
PATCH  /api/v1/knowledge/books/{id}
POST   /api/v1/knowledge/books/{id}/portal-access
GET    /api/v1/knowledge/articles
POST   /api/v1/knowledge/articles
GET    /api/v1/knowledge/pages
POST   /api/v1/knowledge/pages
POST   /api/v1/knowledge/pages/{id}/steps
POST   /api/v1/knowledge/pages/{id}/tags
```

#### Staff Mobile
```
POST   /api/v1/staff/auth/login
GET    /api/v1/staff/auth/me
GET    /api/v1/staff/tasks
POST   /api/v1/staff/tasks
POST   /api/v1/staff/tasks/{id}/complete
GET    /api/v1/staff/notes
POST   /api/v1/staff/notes
GET    /api/v1/staff/calendar
POST   /api/v1/staff/calendar
GET    /api/v1/staff/modules
```

#### Dashboard
```
GET    /api/v1/dashboard
```

---

## Capa Agéntica (`/agent/*`)

La capa agéntica permite a IAs y agentes externos operar el CRM mediante comandos de alto nivel, en lugar de construir llamadas REST individuales.

### Endpoints de descubrimiento

| Endpoint | Descripción |
|----------|-------------|
| `GET /agent/runtime-profile` | Perfil del tenant, scopes, instrucciones base |
| `GET /agent/instructions.md` | Instrucciones completas en markdown |
| `GET /agent/knowledge` | 8 secciones de conocimiento estructurado |
| `GET /agent/knowledge/sections/{section}` | Sección específica con `rendered_markdown` |
| `GET /agent/knowledge/changes` | Historial de cambios en el conocimiento |
| `GET /agent/memory` | Memoria remota compartida entre agentes |
| `POST /agent/memory` | Escribir en la memoria remota |
| `GET /agent/capabilities` | Catálogo de acciones disponibles |
| `GET /agent/entities/{entity_type}/{id}` | Ficha contextual de una entidad |
| `GET /agent/related/{entity_type}/{id}/{collection}` | Colecciones relacionadas |
| `GET /agent/search?q=término` | Búsqueda transversal por texto libre |

### Acciones agénticas (`POST /agent/actions/{action}`)

#### Clientes y prospectos

| Acción | Confirmación | Scope |
|--------|-------------|-------|
| `create_client` | **Requerida** | clients:write |
| `create_prospect` | No requerida | prospects:write |
| `convert_prospect` | **Requerida** | prospects:write |
| `move_prospect_stage` | No requerida | prospects:write |
| `log_interaction` | No requerida | clients:write, prospects:write |

#### Tareas y notas

| Acción | Scope |
|--------|-------|
| `create_task` | tasks:write |
| `create_note` | notes:write |

#### Calendario

| Acción | Scope |
|--------|-------|
| `create_calendar_event` | calendar:write |
| `invite_event_participants` | calendar:write |

#### Tickets

| Acción | Confirmación | Scope |
|--------|-------------|-------|
| `reply_ticket` | **Requerida** | tickets:write |
| `close_ticket` | **Requerida** | tickets:write |
| `reopen_ticket` | No requerida | tickets:write |

#### Documentos comerciales

| Acción | Scope |
|--------|-------|
| `create_budget` | commercial_documents:write |
| `create_proposal` | commercial_documents:write |
| `convert_proposal_to_budget` | commercial_documents:write |
| `update_commercial_document_status` | commercial_documents:write |
| `send_commercial_document` | commercial_documents:write, emails:send |
| `send_email` | emails:send |

#### Formularios

| Acción |
|--------|
| `list_form_templates` |
| `list_forms` |
| `read_form` |
| `create_form` |
| `update_form` |
| `delete_form` |
| `duplicate_form` |
| `publish_form` |
| `create_form_public_link` |
| `list_form_submissions` |
| `read_form_submission` |
| `update_form_submission` |
| `link_form_submission_entity` |

#### Knowledge

| Acción |
|--------|
| `list_knowledge_books` |
| `create_knowledge_book` |
| `update_knowledge_book` |
| `publish_knowledge_book_portal` |
| `list_knowledge_articles` |
| `create_knowledge_article` |
| `update_knowledge_article` |
| `publish_knowledge_article_portal` |
| `list_knowledge_pages` |
| `read_knowledge_page` |
| `create_knowledge_page` |
| `update_knowledge_page` |
| `save_knowledge_page_steps` |
| `save_knowledge_page_tags` |

### Formato de respuesta de acción

```json
{
  "ok": true,
  "action": "create_client",
  "data": {
    "entity_type": "client",
    "entity_id": 42,
    "canonical_url": "/admin.php?view=clientes&id=42",
    "preview_url": "/router.php?view=clientes&action=preview&id=42",
    "ui_visible_in": ["clientes", "sidebar.search"],
    "warnings": [],
    "payload": { "name": "Nuevo Cliente", "email": "cliente@test.com" }
  }
}
```

### Confirmación de acciones sensibles

Algunas acciones requieren confirmación explícita. Si el perfil del agente las marca como sensibles, la API responde `409 Conflict` hasta que el payload incluya:

```json
{
  "confirmed": true,
  "...": "..."
}
```

### Memoria remota

Los agentes tienen acceso a una memoria remota compartida:

```json
// Leer
GET /api/v1/agent/memory?entity_type=client&entity_id=42

// Escribir
POST /api/v1/agent/memory
{
  "entity_type": "client",
  "entity_id": 42,
  "summary_text": "Llamada de seguimiento realizada",
  "detail": "{\"next_step\": \"Enviar presupuesto\"}",
  "tags": ["seguimiento", "comercial"]
}
```

- Los outcomes de acciones agenticas se guardan automáticamente
- Si se repite el mismo outcome, se refresca en vez de duplicarse
- La memoria no sustituye la verdad del CRM: consultar estado real antes de actuar

---

## Resumen para integradores

1. **API REST** → para aplicaciones, sincronizaciones, automatizaciones externas
2. **Capa Agéntica** → para IAs, chatbots, asistentes virtuales
3. **Inbound API** → para recibir datos de fuentes externas
4. **Webhooks** → para notificar eventos a sistemas externos
5. **Staff App API** → para apps móviles de empleados

La API se documenta completamente en OpenAPI: `GET /api/openapi.php`
