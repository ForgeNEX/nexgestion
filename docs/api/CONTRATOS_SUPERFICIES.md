# Contratos API por superficie

NEXGestion conserva una única base `/api/v1`, pero documenta sus consumidores por audiencia. Esta separación no cambia ninguna URL, API key, scope ni respuesta existente.

| Audiencia | Prefijo | Contrato | Consumidor |
| --- | --- | --- | --- |
| Externa | rutas sin prefijo reservado | `api/external-openapi.json` (publicado combinado en `/api/openapi.json`) | integraciones y n8n |
| Agentic | `/agent/*` | `api/agent-openapi.json` y `GET /api/v1/agent/capabilities` | agentes IA |
| Staff | `/staff/*` | `api/staff-openapi.json` | aplicación móvil de personal |
| Portal | `/portal/*` | `api/portal-openapi.json` | aplicación de cliente |

Los contratos agentic y externo heredan la base histórica `api/openapi.json` y la amplían sin duplicarla; el endpoint público `/api/openapi.json` sirve el contrato externo combinado. Staff y Portal tienen contratos independientes. `scripts/audit_api_openapi.php --strict` valida que toda operación runtime esté documentada en su audiencia: externa 209/209, agentic 46/46, staff 52/52 y portal 18/18.

## Módulos

Los módulos nuevos declaran `agent_api.version=1` en su `manifest.json` cuando exponen solo descubrimiento de lectura o acciones agentic. El bloque declara capacidades; no publica ni ejecuta una ruta por sí mismo. Para scopes dinámicos y operaciones API ejecutables declaran además `module_api.version=1`: el core valida `module:<slug>:…`, autoriza la API key y despacha `GET|POST /agent/modules/{slug}/operations/{operation}` hacia su proveedor. `agent_manifest` se acepta solo como alias de compatibilidad para módulos ya publicados.

## Compatibilidad

No se debe versionar, mover ni retirar una ruta al separar contratos. La migración solo cambia descubrimiento, documentación y validación. El contrato runtime de una operación sigue siendo la implementación y su especificación OpenAPI asociada.
