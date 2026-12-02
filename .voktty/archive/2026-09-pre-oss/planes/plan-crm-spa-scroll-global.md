# Plan cerrado — contrato SPA y preservación de scroll global

- Fecha: 2026-08-05
- Estado: cerrado
- Alcance: extender el contrato SPA desde Configuración al CRM completo, conservar la URL interna y restaurar la posición de `#main-content` tras acciones y swaps HTMX.

## Entrega

1. `CoreScrollPreservation` captura/restaura scroll vertical y horizontal y neutraliza modificadores heredados de vuelta al top.
2. Las acciones internas de temas, sidebar, conversión de prospectos y fichas desde Espacios usan retarget/reswap/push de URL.
3. Los fallbacks de navegador quedan limitados a ausencia de HTMX, sesión expirada, recuperación técnica o salida externa.
4. Se añadieron contratos estáticos, smoke runtime y documentación de framework/rutas/continuidad.

## Verificación

- `tests/scroll_preservation_contract_test.php`
- `tests/configuration_spa_contract_test.php`
- regresiones de permisos y runtime core
- lint PHP/JS y `git diff --check`
