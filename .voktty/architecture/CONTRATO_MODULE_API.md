# Contrato `module_api` v1

`module_api` es el contrato canónico para que cualquier módulo —interno o externo— publique capacidades API consumibles por automatizaciones y agentes IA. No es una API directa del módulo: el core registra el contrato, autoriza cada llamada, conserva trazabilidad e invoca un proveedor con contexto reducido.

## Manifiesto

Un `manifest.json` puede declarar:

```json
{
  "module_api": {
    "version": 1,
    "scopes": [
      {
        "id": "module:acme:records:read",
        "title": "Acme — lectura de registros",
        "description": "Consulta registros que gestiona el módulo."
      }
    ],
    "operations": [
      {
        "id": "list_records",
        "title": "Listar registros",
        "method": "GET",
        "scope": "module:acme:records:read",
        "risk": "low",
        "input": {"required": [], "properties": ["limit", "q"]}
      }
    ],
    "webhooks": [
      {"id": "provider_events", "direction": "inbound", "event": "provider.record.updated", "authentication": "hmac_sha256"},
      {"id": "record_exported", "direction": "outbound", "event": "module.acme.record.exported", "title": "Acme — registro exportado"}
    ]
  }
}
```

Los scopes solo pueden usar el namespace exacto `module:<slug>:…`; un módulo no puede declarar, sobrescribir ni ampliar scopes core. Las operaciones son `GET` o `POST`; el riesgo `high` exige `confirmation_required=true`. Las mutaciones deben usar `Idempotency-Key` y el proveedor debe hacer su propia deduplicación de negocio.

`input.properties` admite la forma compacta histórica (`["limit", "q"]`) o un mapa declarativo. En la segunda, cada campo declara `type` (`string`, `integer`, `number`, `boolean` o `any`) y puede limitarse con `minimum`, `maximum`, `min_length`, `max_length` y `enum`. El core rechaza campos no declarados antes de ejecutar al proveedor. Ejemplo: `"conversation_id": {"type": "integer", "minimum": 1}`.

## Runtime y seguridad

- Descubrimiento: `GET /api/v1/agent/capabilities` publica los contratos activos, con cada operación marcada según los scopes de la API key.
- Ejecución: `GET|POST /api/v1/agent/modules/{slug}/operations/{operation}`. El core comprueba módulo activo, método y scope antes de llamar al proveedor.
- Implementación: el único punto de ejecución permitido es `modules/<slug>/api/provider.php`; devuelve un `callable` que recibe `module_slug`, operación, payload normalizado, principal reducido y `correlation_id`. Los secretos del proveedor no se declaran en el manifiesto ni se devuelven al agente.
- Auditoría, correlación y respuesta idempotente pertenecen a la frontera API core, no al módulo.

El proveedor devuelve `{ok, status, message, data}`. `ok` debe ser booleano; los éxitos quedan en `2xx`, los rechazos de negocio en `4xx` y cualquier estado de proveedor inválido o `5xx` se traduce a `502`. Así un módulo no puede publicar una semántica HTTP distinta de la del core.

Los webhooks de proveedores son otra frontera: se declaran para descubrimiento, pero cada entrada pública debe validar firma, limitar tamaño, deduplicar/rechazar replay y encolar antes de aplicar negocio. Un scope autoriza a un consumidor CRM; nunca autentica un webhook entrante de Meta, Google u otro proveedor.

Un webhook `outbound` debe usar `module.<slug>.<evento>` y se añade al catálogo de suscripciones CRM mientras el módulo esté activo. El callable del proveedor recibe `emit_event(event, data)`, que solo permite esos eventos declarados y reutiliza la cola, firma, reintentos y circuit breaker del dispatcher core. El proveedor no recibe el dispatcher ni una conexión adicional; debe emitir únicamente datos mínimos, sin secretos ni contenido sensible innecesario.

Un módulo PHP cargado en el mismo proceso no obtiene aislamiento de seguridad real por este contrato: es código de confianza. Cuando el proveedor no sea de confianza o deba quedar técnicamente aislado, debe ejecutarse fuera del proceso CRM y usar una API o RPC estrecha con una credencial de servicio revocable.

### Proveedor remoto HTTP

Un módulo puede declarar `"provider": {"transport": "remote_http", "timeout_seconds": 10}`. No declara URL, tokens ni secretos: el operador configura `MODULE_<SLUG>_RPC_URL`, `MODULE_<SLUG>_RPC_SECRET` y la allowlist global `MODULE_RPC_ALLOWED_HOSTS`. La URL debe ser HTTPS, sin credenciales, en puerto 443 y con un host exacto de la allowlist; no se siguen redirecciones.

El core hace `POST` JSON con `contract_version`, módulo, operación, payload, principal reducido y correlación. Firma `timestamp + "." + body` como HMAC-SHA256 en `X-Module-Rpc-Signature`; el servicio remoto debe limitar el desfase de `X-Module-Rpc-Timestamp`, verificar la firma y responder JSON `{ok:boolean, status?, message?, data?}`. Para revocar o rotar el acceso basta retirar o cambiar el secreto del entorno y reiniciar la carga de configuración. Un remoto puede devolver hasta diez eventos declarados en `events: [{event, data}]`; el core descarta los no declarados y los publica mediante la cola existente.

### Adaptador MCP HTTP

`POST /api/v1/mcp` ofrece JSON-RPC MCP para `initialize`, `ping`, `tools/list` y `tools/call`; `GET` abre el canal SSE sin estado para clientes Streamable HTTP. Solo se publican herramientas de operaciones `module_api` activas cuyo scope tenga la API key. Sus nombres son `module--<slug>--<operation>` y su schema se deriva del manifiesto. Las mutaciones requieren un id JSON-RPC y el adaptador deriva una clave de idempotencia estable; MCP no salta confirmaciones, auditoría ni scopes.

El transporte soportado es MCP `2025-06-18`: `initialize` negocia esa versión y las llamadas posteriores envían `MCP-Protocol-Version: 2025-06-18`. Los `POST` usan `Content-Type: application/json` y anuncian en `Accept` tanto `application/json` como `text/event-stream`; `GET` anuncia `text/event-stream`. La frontera limita el cuerpo a 1 MiB y rechaza un `Origin` que no sea el mismo origen del CRM (las llamadas servidor-a-servidor no envían `Origin`). MCP no acepta lotes ni ejecuta herramientas mediante notificaciones.

## Compatibilidad y adopción

`agent_api` y `agent_manifest` continúan como descubrimiento legado. No crean scopes dinámicos ni rutas nuevas. Las implementaciones nuevas deben adoptar `module_api`; la migración de un módulo existente se realiza solo cuando tenga un proveedor API real y pruebas de autorización.
