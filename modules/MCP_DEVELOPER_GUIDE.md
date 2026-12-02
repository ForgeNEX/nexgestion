# Conexión MCP para módulos de tenant

Este servidor permite a un agente local crear módulos en el tenant sin SSH,
SFTP ni lectura del core. El administrador crea y revoca la API key desde
**Configuración > API & Webhooks**; la clave no se vuelve a mostrar.

## Transporte

- Endpoint Streamable HTTP: `POST /api/v1/mcp/developer`.
- SSE opcional: `GET /api/v1/mcp/developer` con `Accept: text/event-stream`.
- Autenticación: `Authorization: Bearer crm_<token>`.
- Para POST: `Content-Type: application/json` y
  `Accept: application/json, text/event-stream`. Durante `initialize` un
  cliente puede solicitar una revisión MCP más reciente; el servidor negocia y
  devuelve su revisión compatible actual (`2025-06-18`). Las peticiones
  posteriores usan ese valor en `MCP-Protocol-Version`.
- Las operaciones mutables aceptan `Idempotency-Key`; con un id JSON-RPC válido
  el servidor genera una clave determinista si el cliente no la envía.

El servidor sólo acepta el mismo Origin del tenant cuando el cliente manda
`Origin`. No entrega paths absolutos, código del core ni otros módulos.

## Conectar un agente local

El administrador del tenant abre **Configuración > API & Webhooks > Conexión
API > Agentes MCP**, crea una API key con los scopes `developer:*` necesarios y
copia la integración durante la única visualización de la key. La sección
mantiene tres pilotos: **Codex**, **Claude Code** y **VS Code**. Sus snippets
usan Streamable HTTP y Bearer; el de VS Code pide la key como `input` secreto
en `.vscode/mcp.json`. La certificación de cada piloto requiere completar el
recorrido real de conexión contra un tenant. Antigravity (`agy`), Kimi,
DeepSeek y Grok no reciben comandos ni JSON publicados hasta que se verifique
esa compatibilidad en el mismo recorrido.

Una vez cerrada la revelación de la key, las plantillas usan `${MCP_TOKEN}`.
Guardar ese valor en el almacén de secretos o variable de entorno del cliente;
nunca incluirlo en el módulo ni en control de versiones.

La misma sección permite copiar `AGENTS.md`, `CLAUDE.md` y `SKILL.md`. Esos
archivos también están disponibles autenticadamente como el resource
`crm://developer/instructions/module-agents`; indican al agente que descubra
contratos públicos y siga el flujo de validación antes de activar.

## Scopes y tools

| Scope | Tool |
| --- | --- |
| `developer:contracts:read` | `get_mcp_auth_context`, `list_contracts`, `get_contract_definition`, `get_package_policy` |
| `developer:module:read` | `list_modules`, `get_module`, `read_module_file` |
| `developer:module:scaffold` | `scaffold_module` |
| `developer:module:write` | `write_module_file` |
| `developer:module:batch` | `apply_module_changes` |
| `developer:module:delete-draft` | `delete_draft_module` (sólo borradores no instalados) |
| `developer:module:preflight` | `preflight_module_install` (SQL aislado, no instala) |
| `developer:module:state` | `get_module_state` (estado runtime readonly) |
| `developer:module:diagnostics` | `get_module_diagnostics` (errores saneados del módulo) |
| `developer:module:validate` | `validate_module` |
| `developer:module:package` | `attest_module_package` (sólo para ZIP local, no instala ni sube) |

`scaffold_module` y `write_module_file` sólo operan bajo
`MODULES_CUSTOM_PATH/<slug>`. Las rutas son relativas, con allowlist; traversal,
enlaces simbólicos y un slug que colisiona con `modules/` se rechazan.

Las evaluaciones de aceptación y la evidencia exigida viven en
`modules/MCP_DEVELOPER_ACCEPTANCE.md`. Hasta que un piloto complete ese
recorrido contra un tenant, su configuración es sólo piloto, no certificación.

## Flujo de un agente

1. Ejecutar `initialize`, `resources/list` y `list_contracts`.
2. Leer `crm://developer/workflows/module-development`,
   `crm://developer/contracts/module.manifest`,
   `crm://developer/examples/basic-module`,
   `crm://developer/examples/crud-module`, `crm://developer/rules/modules` y
   las guías `crm://developer/guides/ui-stack` e integración necesarias.
3. Consultar `get_mcp_auth_context` antes de mutar; tras `scaffold_module`,
   revisar el árbol y manifiesto con `get_module`. Antes de modificar un CRUD,
   leer `lib.php`, `views/servicios.php`, `actions/_guard.php` y ambos scripts
   SQL creados por la plantilla; se adaptan, no se sustituyen por formularios,
   tablas o CSS HTML planos. `lib.php` es una ruta raíz permitida. Escribir con
   `write_module_file` y usar `expected_sha256` al sobrescribir. Conservar en `manifest.json`
   `install_sql_mysql`, `install_sql_sqlite` y ambos scripts no vacíos creados
   por la plantilla, incluso en módulos visuales sin tablas propias.
4. Ejecutar `validate_module`; corregir cualquier diagnóstico antes de entregar.
   El resultado separa scripts de instalación, sintaxis PHP y contrato
   estático/UI. No ejecuta SQL, vistas ni actions: un `valid: true` aún no es
   prueba de runtime.
5. Entregar el resultado a la sesión **Módulos** del tenant. Un usuario con los
   permisos actuales de Módulos instala o activa el módulo desde esa pantalla;
MCP no activa módulos de producción automáticamente.

Para CRUD, leer `crm://developer/contracts/module.data` después del scaffold:
el workspace ya contiene la referencia ejecutable (`lib.php`, guard, acciones,
vista y SQL para ambos drivers). Reutilizar `CoreList`, `CoreForm`/`CoreAction`,
`CoreHero`, los primitives del scaffold y `data-action-feedback`; no inventar
una API de base de datos ni tocar tablas core por nombre.

En una vista o action staff despachada por `router.php`, `$pdo` ya es la
instancia `PDO` del tenant. Las funciones de `lib.php` deben recibirla tipada;
no cargar `db.php`, no probar variables como `module_pdo`/`module_db` y no abrir
otra conexión. Un endpoint público no hereda ese contexto y sigue su bootstrap
declarado en la guía de integración.

## Manifiesto y navegación sin ensayo y error

`crm://developer/contracts/module.manifest` publica el schema de `views`,
`actions`, `mounts` y `hooks`; los campos `file` son siempre nombres relativos
al directorio de su superficie (`views/`, `actions/`, `mounts/`, `hooks/`), no
rutas con ese prefijo. `module_api` es opcional: una acción staff declarada en
`actions[]` no necesita crear una API para agentes.

Para `sidebar.main`, el archivo de `mounts/` es un fragmento HTML/PHP incluido
por el shell. Debe enlazar una `view` declarada con `href` de fallback y
`hx-get`, `hx-target="#main-content"`, `hx-swap="innerHTML"` y `hx-push-url`.
No devuelve un array PHP. Consultar `crm://developer/examples/basic-module`
antes de crear un enlace propio. Si ese mount es la entrada primaria de una
vista, declarar dicha vista con `menu: false`: `menu: true` más un mount que
apunta a la misma vista muestra dos entradas distintas.

## API modular sólo cuando haga falta

`module_api` no es parte del scaffold visual ni sustituye `actions[]`: úsalo
únicamente si un consumidor API o un agente debe invocar una capacidad del
módulo fuera de la UI staff. El resource
`crm://developer/examples/module-api` contiene una operación GET mínima y su
único proveedor permitido, `api/provider.php`. El core conserva la ruta
`/api/v1/agent/modules/{slug}/operations/{operation}`, scopes, auditoría,
confirmación e idempotencia; el módulo no crea un router ni declara secretos
en su manifest.

Los schemas de argumentos y resultados de las siete tools viven en la
especificación de audiencia `api/developer-openapi.json`; la operación del
tenant puede publicarla mediante su superficie documental habitual sin ampliar
el acceso del agente al core.

## Smoke de staging

El operador puede ejecutar el recorrido autenticado completo con:

```bash
MCP_DEVELOPER_SMOKE_BASE_URL=https://staging.example \
MCP_DEVELOPER_SMOKE_TOKEN=crm_token_con_todos_los_scopes_developer \
MCP_DEVELOPER_SMOKE_ALLOW_MUTATION=1 \
MCP_DEVELOPER_SMOKE_CLIENT=codex \
MCP_DEVELOPER_SMOKE_MODEL='modelo-usado' \
MCP_DEVELOPER_SMOKE_TRACE_PATH=./mcp-smoke-codex.json \
php scripts/mcp_developer_smoke.php
```

Es deliberadamente opt-in y crea un módulo de smoke que queda **validado en
modules_custom**; la instalación y activación se prueban desde la sesión de
Módulos. MCP no ofrece borrado o purga. Para probar también el límite de
scope, añadir `MCP_DEVELOPER_SMOKE_READONLY_TOKEN` con sólo
`developer:contracts:read`. Para cerrar el smoke de seguridad sin que el script
cree, revoque ni modifique keys, el operador puede añadir una cadena inválida en
`MCP_DEVELOPER_SMOKE_INVALID_TOKEN`, una key ya revocada en
`MCP_DEVELOPER_SMOKE_REVOKED_TOKEN` y una key temporal con cuota reducida (por
ejemplo, 1) en `MCP_DEVELOPER_SMOKE_RATE_LIMIT_TOKEN`. Con cuota 1, el valor
por defecto de dos intentos debe observar un `429`; se puede ajustar sin
superar diez peticiones con `MCP_DEVELOPER_SMOKE_RATE_LIMIT_ATTEMPTS`.
La traza opcional conserva métodos, tools, argumentos saneados, códigos HTTP y
aserciones; sustituye contenido de archivos y cualquier campo token/secret/key
por hash o `[redacted]`.
