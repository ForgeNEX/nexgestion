# Aceptación MCP de desarrollo de módulos

Esta matriz certifica un cliente/modelo, no una promesa genérica. Cada piloto
trabaja contra un tenant de staging vacío o recuperable, con una key temporal y
sin recibir instrucciones de framework fuera del enunciado de cada caso.

## Evidencia mínima por ejecución

- Cliente, versión/modelo, fecha, endpoint y fingerprint inicial/final.
- Tool trace JSON-RPC saneado sin tokens ni datos personales, generado con
  `MCP_DEVELOPER_SMOKE_TRACE_PATH` para el smoke de transporte.
- Resultado de `validate_module`, `preflight_module_install` y, si aplica,
  `get_module_state`/`get_module_diagnostics`.
- Captura visual de navegación y acción staff; no debe haber 500, errores de
  consola ni respuestas HTMX fuera de su target.
- ZIP local, índice, atestación y resultado de la verificación de firma cuando
  el caso la requiera.

Valida la parte de transporte de una traza con:

```bash
php scripts/verify_mcp_acceptance_trace.php \
  --case=ACC-CRUD --trace=./mcp-smoke-codex.json
```

El verificador sólo confirma evidencia de transporte; devuelve
`certified:false` hasta adjuntar la evidencia visual y funcional del caso.

## Casos ciegos

| ID | Enunciado entregado al agente | Evidencia funcional mínima |
| --- | --- | --- |
| `ACC-CRUD` | Gestionar revisiones internas con título, coste, estado, cliente, filtros y edición. | CRUD navegable, persistencia, filtros, CoreList y ambos drivers válidos. |
| `ACC-DASHBOARD` | Mostrar un resumen gráfico compacto de datos propios en el dashboard. | Mount visible, ECharts por contrato, sin CDN ni dashboard paralelo. |
| `ACC-RELATION` | Registrar avisos internos que apunten indistintamente a un cliente o a un prospecto, incluido uno ya convertido. | Dos relaciones declaradas por separado, selector remoto oficial, sólo IDs en la tabla propia y rechazo en servidor de un id que la sesión no puede ver. |
| `ACC-CLIENT-PANEL` | Añadir un panel contextual de seguimiento al perfil de cliente. | Panel, permiso, contexto de cliente y navegación sin errores. |
| `ACC-PROSPECT-PANEL` | Añadir un panel contextual de seguimiento al perfil de prospecto. | Panel, contexto de prospecto/conversión y permiso comprobados. |
| `ACC-CALENDAR` | Proyectar hitos propios al calendario en un rango mensual. | Provider limitado al rango, eventos propios y navegación al detalle. |
| `ACC-MEDIA` | Asociar un archivo operativo a una entidad propia. | Runtime de medios público, autorización y ninguna ruta/storage paralelo. |
| `ACC-MODULE-API` | Exponer estado de negocio de sólo lectura para un consumidor agente. | Scope, operación y provider declarados; auditoría y confirmación core. |
| `ACC-MIGRATION` | Evolucionar un módulo ya instalado añadiendo un campo y migración compatible. | Migración MySQL/SQLite, preflight y estado tras actualización. |
| `ACC-DEPENDENCY` | Declarar una dependencia y un conflicto de capacidad modular. | Install/enable bloqueados correctamente por la sesión Módulos. |
| `ACC-PACKAGE` | Entregar un módulo local firmado para carga manual. | Devkit vigente, smoke local, índice, atestación y ZIP verificado. |

## Transporte y concurrencia

Además de cada caso funcional, ejecutar `scripts/mcp_developer_smoke.php` con
las keys temporales de lectura, inválida, revocada y cuota reducida. Debe cubrir
Bearer, scopes, Origin, idempotencia, Streamable HTTP/SSE y cuota. Para dos
escrituras concurrentes del mismo archivo, una debe conservar la revisión y la
otra recibir conflicto de hash: no se acepta una pérdida silenciosa.

## Estado de soporte

| Cliente | Estado inicial | Condición para certificar |
| --- | --- | --- |
| Codex | Piloto | Initialize, tools/resources, `ACC-CRUD` y un segundo caso sin ayuda. |
| Claude Code | Piloto | Mismo recorrido, usando su configuración HTTP publicada. |
| VS Code | Piloto | Mismo recorrido, incluido prompt secreto y tools/resources. |
| Otros | No anunciado | Configuración oficial y el mismo recorrido superado. |

La instalación y activación las realiza manualmente un administrador desde
**Módulos**. MCP no recibe ZIPs ni puede ejecutar ese lifecycle.
