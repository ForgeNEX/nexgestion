# Roadmap Automatizacion y API (Anexo)

Fecha de consolidacion: 2026-04-28
Fuente consolidada: `PROMPTS/roadmap de automatisacion.txt`

## Objetivo
Estandarizar extensibilidad, API publica y automatizaciones externas.

## Ejes tecnicos
1. NEXHooks como contrato de extension
- Registro de hooks por modulos.
- Slots UI + hooks logicos.

2. API REST + OpenAPI
- Endpoints versionados bajo `/api`.
- Contrato OpenAPI (`api/openapi.json`) y publicacion:
  - `/api/openapi.php`
  - `/api/docs.php`
  - `/api/guide.php`

3. Webhooks salientes
- Registro de endpoints.
- Firma HMAC.
- Entrega asincrona + reintentos.

4. Espacio de nombres modular
- Capacidad de endpoints por modulo bajo patron versionado.
- Gobernanza de scopes y permisos por recurso.

5. Manifest v2 (objetivo)
- Campos para hooks, endpoints y tareas programadas.

## Estado a 2026-04-28
- API REST operativa con recursos core (clientes, prospectos, tickets, webhooks, capabilities).
- OpenAPI/ReDoc/Guide operativos.
- Webhooks asincronos operativos.
- Pendiente:
  - validacion automatica de OpenAPI en CI,
  - cierre de soporte manifesto v2 completo en runtime modular.
