# Configuración: Integración de Agentes IA (OpenClaw / Hermes / n8n)

## Propósito
Esta sección detalla cómo conectar agentes de IA autónomos (como OpenClaw, Hermes Agent o flujos de n8n) a la **Agent API Canónica** de NEXGestión. A diferencia de una API REST tradicional, esta capa está diseñada específicamente para que la IA entienda qué puede hacer, ejecute comandos seguros y no "alucine" resultados.

## 1. Regla de Oro para Agentes IA
Un agente conectado al CRM **nunca debe asumir que una acción se ha completado solo porque la API respondió con un 200 OK**.
Solo se considera éxito real si la respuesta de la API cumple con:
- `ok = true`
- Contiene `data.entity_type` y `data.entity_id` (el ID real en base de datos).
- Contiene `data.canonical_url` o `data.preview_url`.

Si el agente no recibe el `entity_id` de vuelta, **no debe decirle al usuario que la tarea está hecha**.

## 2. Autenticación y Endpoint Base
Todas las llamadas de tu agente deben dirigirse a la URL base y usar los siguientes headers:

- **Endpoint Base:** `https://TU-DOMINIO/api/v1`
- **Headers Obligatorios:**
  - `Authorization: Bearer crm_xxxxxxxxx` (Token generado en Config. API).
  - `Content-Type: application/json`
  - `X-Agent-Name: Hermes` (O el nombre de tu agente).
  - `X-Correlation-Id: <id-unico>` (Opcional, para trazar el flujo).

## 3. Flujo Operativo Recomendado
Para evitar que la IA intente usar URLs incorrectas, debe seguir este patrón:

1. **Descubrimiento (Discovery):** Hacer un `GET /agent/capabilities` para leer las acciones disponibles y los permisos.
2. **Selección:** Si el usuario pide "crear una nota", el agente busca en sus *capabilities* y elige la acción oficial (`create_note`).
3. **Ejecución:** Hacer un `POST /agent/actions/{action}` con el payload.
4. **Validación:** Recibir el `entity_id` y guardarlo en la memoria del workflow.
5. **Confirmación al Humano:** "He creado la tarea #302 en el CRM".

## 4. Payloads Mínimos de las Acciones Comunes

### A. Crear Nota (`create_note`)
Usar cuando el usuario pide anotar algo en la ficha de un cliente o prospecto para dejar rastro histórico.
```json
{
  "title": "Seguimiento comercial",
  "content": "El cliente pide retomar la conversación la próxima semana.",
  "client_id": 123
}
```

### B. Crear Tarea (`create_task`)
Usar cuando hay una acción futura con vencimiento que debe aparecer en la sección de Tareas.
```json
{
  "title": "Llamar al cliente",
  "status": "por_hacer",
  "priority": "media",
  "client_id": 123,
  "due_at": "2026-07-01 12:00:00"
}
```

### C. Agendar Reunión / Calendario (`create_calendar_event`)
```json
{
  "title": "Reunión de seguimiento",
  "event_type": "meeting",
  "client_id": 123,
  "start_at": "2026-07-01 10:00:00",
  "end_at": "2026-07-01 10:30:00",
  "meeting_link": "https://meet.google.com/aaa-bbbb-ccc"
}
```

### D. Registrar Interacción de Venta (`log_interaction`)
```json
{
  "entity_type": "prospect",
  "entity_id": 123,
  "interaction_type": "llamada",
  "outcome": "pendiente",
  "summary": "No contesta, reintentar mañana.",
  "source": "hermes"
}
```

## 5. Interpretación de Errores para Agentes
Es vital que el prompt del agente sepa leer los errores HTTP de NEXGestión:
- **`401`**: La API Key no sirve. (No alucinar que el CRM está caído).
- **`403`**: Falta de permisos (scopes). (No alucinar que la entidad no existe).
- **`404`**: La acción no existe. (No alucinar que el comando funcionó pero es invisible).
- **`422`**: Faltan datos en el Payload. (No alucinar que se completó parcialmente).
- **`429`**: Rate Limit. El agente debe hacer un backoff (reintentar en 2s, 5s, 15s).

## 6. Integración visual con flujos n8n
Si usas n8n como cerebro intermedio entre OpenAI y el CRM:
1. Usa un **HTTP Request** apuntando a `/agent/capabilities`.
2. Valida la salida con un nodo **IF** (`{{$json["data"]["actions"].some(a => a.id === "create_note")}}`).
3. Dispara la acción y pasa el `entity_id` generado a tu siguiente nodo para enviarle un Slack al comercial.
