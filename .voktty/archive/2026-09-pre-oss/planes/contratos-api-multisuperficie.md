# Contratos API multisuperficie

## Objetivo

Clasificar y validar las rutas API por audiencia sin alterar URLs, credenciales ni consumidores existentes.

## Cierre (2026-07-31)

- [x] Catálogo de audiencias y contratos de ruta paralelo al router.
- [x] Auditoría por audiencia con modo estricto.
- [x] Declaración `agent_api` retrocompatible en manifiestos de módulo.
- [x] Documentación canónica y OpenAPI por audiencia.
- [x] Cobertura estricta: externa 209/209, agentic 46/46, staff 52/52 y portal 18/18.

## Decisión

No se modificaron URLs, API keys, scopes ni el despacho de `/api/v1`. La publicación pública conserva `/api/openapi.json`, que compone el contrato externo base y su extensión; los agentes ya conectados continúan utilizando las mismas rutas y el mismo descubrimiento runtime.
