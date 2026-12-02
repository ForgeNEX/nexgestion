# Plan: MCP de desarrollo de módulos por tenant

Estado: activo · Inicio: 2026-09-12

## Objetivo

Sustituir la operativa diaria de desarrollo externo basada en acceso al árbol
`modules/` por un SDK público vivo servido por MCP. Un desarrollador autorizado
por el administrador de **su propio tenant** podrá elegir entre:

1. desarrollar directamente en el workspace aislado
   `MODULES_CUSTOM_PATH/<slug>` mediante MCP; o
2. desarrollar localmente con los mismos recursos MCP, generar un ZIP
   determinista, solicitar su atestación al CRM y subirlo después desde la
   sesión normal de Módulos.

El core conserva aislamiento, contratos explícitos y la decisión de
instalación/activación. MCP publica únicamente contratos, primitivas, reglas,
manifiestos y ejemplos marcados como públicos; nunca código fuente ni rutas
internas.

## Decisiones cerradas

- Cada desarrollador trabaja para el tenant que administra; el tenant es su
  frontera de confianza y conserva el código de sus módulos.
- El administrador local emite y revoca el Bearer token de desarrollador desde
  Configuración. Los scopes son de desarrollador y no amplían tokens API
  funcionales existentes.
- La edición directa es persistente en `modules_custom`. La instalación y la
  activación de cualquier módulo quedan bajo los permisos de la sesión de
  **Módulos** del tenant; no se activan automáticamente al escribir ni al
  firmar un paquete.
- El ZIP local es un artefacto distribuible, no una promoción entre tenants ni
  una publicación comercial. Puede ser aceptado por cualquier tenant que tenga
  una versión CRM y una política de firma compatibles, pero cada carga exige su
  propio permiso local.
- Un paquete firmado contiene una raíz de módulo, `manifest.json`, un índice
  canónico de archivos y hashes, y una atestación del CRM (`package_sha256`,
  `signature`, `key_id`, `policy_version`, `signed_at`). La atestación se pide
  por MCP sobre el hash exacto y **no sube ni instala** el ZIP.
- La clave de firma global permanece en el CRM; el cliente nunca recibe un
  secret/salt. Se usará una firma asimétrica versionada, con clave pública de
  verificación distribuida por el CRM y clave privada de atestación protegida
  por la configuración de despliegue. Rotar `key_id` o elevar la política
  mínima rechaza paquetes anteriores hasta que se vuelvan a atestar por MCP.
- La firma es global al producto, no al tenant ni al desarrollador. La API key
  MCP autentica la petición de atestación; la sesión y los permisos del tenant
  autorizan después la carga, instalación y activación.
- `GET|POST /api/v1/mcp/developer` será un servidor MCP separado de
  `/api/v1/mcp`, que continúa reservado a `module_api` operativo.
- La escritura no puede sobrescribir un módulo core: si el `slug` existe en
  `modules/`, se rechaza. El core conserva precedencia sobre `modules_custom`.
- Las fuentes de verdad públicas pasan por un registro generado desde
  metadatos explícitos. La reflexión no enumera clases o métodos no marcados;
  una compuerta de CI impide publicar una nueva superficie extensible sin su
  descriptor MCP, schema y recurso asociados.

## Límites

Permitidos: `api/`, `src/Modulos/`, `views/configuracion_api.php`,
`views/modulos.php`, acciones de instalación existentes, scripts locales de
paquete, configuración de despliegue de secretos, assets o primitives UI ya
existentes, un registro público bajo `src/`, migraciones estrictamente
necesarias para tokens/scopes, tests, OpenAPI y documentación canónica de
módulos/arquitectura.

Excluidos: cambios de lógica en módulos core existentes, SSH/SFTP, Labs,
Control Plane, marketplace y cambios al endpoint `/api/v1/mcp`. Se pueden
modificar únicamente los documentos públicos transversales bajo `modules/`
durante la migración de documentación, no los módulos instalados.

## Hitos reanudables

Orden de ejecución acordado: `MCPDEV-080` → `MCPDEV-100` → `MCPDEV-090`.
La distribución ZIP firmada es opcional y queda al cierre: no bloquea el
desarrollo directo por MCP ni la instalación desde Módulos de ese workspace,
pero sí bloquea intencionalmente la carga manual de artefactos ZIP locales.

### MCPDEV-010 — Contrato, amenaza y continuidad

- [x] Publicar este plan, su índice y la ficha de decisiones.
- [x] Definir rutas, scopes, invariantes de aislamiento y matriz de errores.
- [x] Fijar comandos de verificación y commits atómicos por hito.

Checkpoint: plan indexado; ningún archivo runtime cambiado.

### MCPDEV-020 — Catálogo público generado

- [x] Definir DTO/atributos para contratos, hooks, primitivas, esquemas y
  ejemplos públicos.
- [x] Construir registro determinista, versionado y sin paths/fuentes internas.
- [x] Exponer recursos MCP de catálogo y una prueba fixture de sincronización.

Checkpoint: añadir un fixture marcado altera el catálogo generado sin editar
una lista MCP manual; una entrada no marcada no aparece.

### MCPDEV-030 — Identidad, permisos y frontera HTTP

- [x] Incorporar scopes `developer:*`, emisión/revocación de token y auditoría
  sin ampliar tokens API existentes.
- [x] Registrar `GET|POST /mcp/developer`, Streamable HTTP, Origin, tamaño y
  negociación de versión.
- [x] Añadir idempotencia a `scaffold_module` y `write_module_file`; la
  activación se incorporará junto a `toggle_module`.
- [ ] Cubrir Bearer inválido/revocado, scope insuficiente, Origin cruzado,
  cuota y replay.

Checkpoint: un cliente MCP obtiene `initialize`, `tools/list` y
`resources/list` sólo con token de desarrollador autorizado.

### MCPDEV-040 — Workspace directo seguro

- [x] Implementar scaffold desde `modules/_plantilla/` hacia
  `MODULES_CUSTOM_PATH/<slug>`.
- [x] Implementar escritura atómica con lock, hash de revisión y allowlist de
  rutas del módulo.
- [x] Rechazar traversal, absoluto, NUL, symlink, extensión prohibida,
  colisión core y escrituras fuera del slug autorizado.
- [x] Exponer `scaffold_module` y `write_module_file` con scopes granulares,
  sin rutas absolutas ni fallback a `modules/`.
- [x] Incluir explícitamente `modules/_plantilla` en la imagen de tenant y
  vigilar el contexto Docker para que un despliegue no pueda publicar MCP sin
  su plantilla canónica.

Checkpoint: las pruebas de escape y concurrencia no modifican archivos fuera
del fixture; el scaffold deja un módulo válido y recuperable.

### MCPDEV-050 — Validación y activación

- [x] Adaptar el validador canónico a una copia temporal aislada del árbol
  custom, sin ejecutar comandos ni rutas aportadas por el cliente.
- [x] Resolver el binario PHP CLI de forma independiente al proceso FPM y
  fallar la construcción de la imagen si no está disponible.
- [x] Exigir durante `validate_module` los scripts MySQL y SQLite declarados
  por la plantilla, para que un manifest reescrito no llegue instalable a la
  sesión Módulos sin su esquema de driver.
- [x] Componer `GestorModulos` para instalación/activación conservando
  permisos, migraciones, dependencias y datos; la desactivación no desinstala.
- [x] Publicar schemas MCP/OpenAPI de las seis herramientas requeridas y
  verificar que sus argumentos coinciden con `tools/list`.

Checkpoint histórico: un módulo creado por MCP valida y se puede
activar/desactivar en el tenant; un manifest inválido no modifica el estado
activo. La fase MCPDEV-080 trasladará la activación productiva a la sesión
visual de Módulos y retirará `toggle_module` del flujo recomendado.

### MCPDEV-060 — Documentación, hardening y salida

- [x] Generar recursos públicos de schema, ejemplo y reglas desde el registro
  anotado, con prueba de descubrimiento y sin paths internos.
- [x] Añadir guía de conexión para clientes MCP y ejemplos seguros.
- [x] Ejecutar regresión focalizada, negativos de scope/Origin y auditoría
  OpenAPI; actualizar mapa, framework y Graphify mediante el hook de commits.
- [ ] Ejecutar el smoke autenticado contra un tenant real con una API key
  revocable y cuota configurada.

Checkpoint: una IA externa puede descubrir, crear y validar un módulo sin
host/core; documentación y registro coinciden.

### MCPDEV-070 — Conexión visual de agentes y contexto distribuible

- [x] Reutilizar la gestión existente de API keys y sus scopes `developer:*`
  para presentar el endpoint MCP y la conexión segura dentro de Configuración.
- [x] Declarar un catálogo versionable limitado a los pilotos Codex, Claude
  Code y VS Code; cada entrada publica sólo una configuración HTTP/Bearer sin
  secreto persistido. Antigravity (`agy`), Kimi, DeepSeek y Grok quedan fuera
  del catálogo hasta completar configuración oficial y conexión real al tenant.
- [x] Ofrecer copia del endpoint, configuración/comando por cliente y archivos
  `AGENTS.md`, `CLAUDE.md` y `SKILL.md` con `${MCP_TOKEN}` como marcador. Una
  key recién creada puede completar esos textos sólo en su única visualización.
- [x] Publicar las instrucciones de módulo como resources MCP anotados, sin
  introducir rutas, fuentes ni reglas privadas del core.
- [x] Cubrir catálogo, ausencia de secretos en plantillas, markup de
  Configuración y recursos MCP; actualizar guía, mapa, framework y continuidad.

Checkpoint: un administrador puede crear una key de desarrollo y copiar una
conexión segura para su agente; el agente recibe instrucciones de módulos desde
el mismo contrato público sin requerir acceso al host.

Corte MCPDEV-070 (actualizado 2026-09-13): `McpClientCatalog` fija los
snippets sin secretos exclusivamente para los pilotos Codex, Claude Code y VS
Code; los clientes restantes no se anuncian hasta ser validados. El descriptor anotado
`module.agent.instructions` publica `AGENTS.md`, `CLAUDE.md` y `SKILL.md`.
Configuración los compone bajo **Conexión API > Agentes MCP** mediante el
portapapeles CorePines. Una key recién creada sólo se inyecta en el snippet de
esa respuesta; los renders posteriores conservan `${MCP_TOKEN}`.

### MCPDEV-071 — Certificación de pilotos MCP

- [ ] Desplegar la negociación de protocolo y probar Codex contra el endpoint
  público del tenant: `initialize`, `notifications/initialized`, `tools/list`
  y lectura de un resource autenticado.
- [ ] Repetir el mismo recorrido con el comando HTTP oficial de Claude Code,
  sin token persistido en el repositorio del módulo.
- [ ] Repetirlo con la configuración local `.vscode/mcp.json`, verificando el
  prompt secreto de VS Code. No se certifica Agent Host ni configuración cloud
  hasta contar con una prueba propia.
- [ ] Marcar una tarjeta como certificada sólo con evidencia de los cuatro
  pasos anteriores; hasta entonces mantiene el estado **piloto**. Cualquier
  cliente adicional requiere documentación de configuración y este mismo
  recorrido antes de aparecer en Configuración.

Checkpoint: Codex, Claude Code y VS Code pueden declararse soportados sólo
cuando la evidencia viva del tenant cubra transporte, autenticación, tools y
resources; el catálogo no adelanta esa conclusión.

### MCPDEV-080 — Operativa MCP como SDK externo canónico

- [x] Inventariar el contrato público hoy repartido entre
  `modules/README.md`, `modules/INICIAR_IA.md`, `modules/EXTERNAL_DEV_GUIDE.md`,
  `modules/STACK_CORE_UI.md`, `modules/CORE_CAPABILITIES.md`,
  `CONTRATO_MODULE_API.md` y el validador de manifiestos. Clasificar cada
  sección como schema, primitive, hook, regla, ejemplo o procedimiento.
- [x] Convertir esas secciones a descriptores MCP versionados y resources
  legibles por agentes; los Markdown de `modules/` se conservan como contenido
  distribuible único y `modules/README.md` actúa como índice compatible hacia
  cada URI MCP, sin copiar reglas en otra fuente.
- [x] Completar las tools de desarrollo directo: `list_contracts`,
  `get_contract_definition`, `scaffold_module`, `write_module_file` y
  `validate_module`. `toggle_module` se depreca para producción: tras una
  validación correcta, la IA devuelve el siguiente paso y el usuario instala o
  activa desde la sesión de Módulos con sus permisos actuales.
- [x] Publicar un resource `module.workflow` que fuerce en todo cliente IA el
  orden descubrir → scaffold/escribir → validar → abrir Módulos para
  instalar/activar, y prohíba inferir rutas, routers, secretos o código core.
- [x] Añadir pruebas de paridad: cada contrato enlazado desde los documentos
  externos aparece en MCP y cada recurso MCP tiene una referencia pública
  compatible durante la migración.

Checkpoint: un agente local o remoto puede crear un módulo completo usando
solamente MCP; la documentación bajo `modules/` no contiene reglas divergentes
ni es necesaria como contexto adicional para la IA.

### MCPDEV-100 — Catálogo autoactualizable y disciplina del core

- [x] Mover el metadato MCP al dueño real de cada superficie extensible, o
  declarar su descriptor junto al contrato canónico cuando éste no pueda llevar
  atributos. `PublicContractCatalog` seguirá descubriendo sólo ese conjunto
  explícito y seguro.
- [x] Crear `scripts/audit_mcp_public_contracts.php`: compara contratos de
  módulos, schemas de manifiesto, hooks registrados, primitives públicas y
  `module_api` contra sus descriptores MCP; falla con el símbolo y recurso que
  falta, duplicados, versiones incompatibles o documentación divergente.
- [x] Incorporar esa auditoría, generación determinista de resources/OpenAPI y
  tests de snapshot al CI y al checklist de cambios de framework. Ninguna
  ampliación de contrato público se considera terminada sin actualizar el
  descriptor, ejemplo, reglas, tests y versión.
- [x] Actualizar `AGENTS.md`, `CLAUDE.md`, `SKILL.md` y el resource de
  instrucciones para agentes con una regla de mantenimiento del core: antes de
  cerrar un cambio que toque una superficie extensible, ejecutar la auditoría,
  publicar el recurso MCP y actualizar la documentación canónica.
- [x] Mantener una matriz de migración de las guías históricas de `modules/`
  hasta lograr paridad; después conservar sólo índices/exportaciones
  compatibles y eliminar contenido duplicado mediante un cambio explícito.
- [x] Publicar una matriz de stack (`module.assets`) y puntos de extensión
  estructurados (`module.hooks`): cada activo declara si es público,
  restringido o inexistente, su wrapper/loader, y los mounts de cliente,
  prospecto, dashboard y layout exponen su contexto real. La auditoría compara
  las claves de loader con el runtime y falla ante divergencia.

#### Matriz de migración de guías públicas

| Documento distribuible | Resource MCP | Estado |
| --- | --- | --- |
| `modules/README.md` | `crm://developer/guides/overview` | Índice compatible y contenido distribuible único |
| `modules/INICIAR_IA.md` | `crm://developer/guides/agent-start` | Publicado y enlazado desde índice |
| `modules/EXTERNAL_DEV_GUIDE.md` | `crm://developer/guides/integration` | Publicado y enlazado desde índice |
| `modules/STACK_CORE_UI.md` | `crm://developer/guides/ui-stack` | Publicado y enlazado desde índice |
| `modules/CORE_CAPABILITIES.md` | `crm://developer/guides/core-capabilities` | Publicado y enlazado desde índice |
| `.voktty/architecture/CONTRATO_MODULE_API.md` | `crm://developer/guides/module-api` | Publicado y enlazado desde índice |
| `modules/MCP_DEVELOPER_GUIDE.md` | `crm://developer/guides/mcp-connection` | Publicado y enlazado desde índice |
| `modules/ERP_DATA_CONTRACT.md` | `crm://developer/guides/erp-data` | Publicado y enlazado desde índice |
| `modules/HOOKS_AND_MOUNTS_CATALOG.md` | `crm://developer/guides/hooks-and-mounts` | Publicado y enlazado desde índice |
| `modules/AI_AGENTIC_RUNTIME.md` | `crm://developer/guides/agent-runtime` | Publicado y enlazado desde índice |
| `modules/MAIL_AND_COMMUNICATIONS_CONTRACT.md` | `crm://developer/guides/communications` | Publicado y enlazado desde índice |
| `modules/UX_ANIMATION_MAP.md` | `crm://developer/guides/ux-animation` | Publicado y enlazado desde índice |
| `modules/README_MEDIOS.md` | `crm://developer/guides/media` | Publicado y enlazado desde índice |
| `modules/MCP_MODULE_PACKAGING.md` | `crm://developer/guides/packaging` | Publicado y enlazado desde índice |

Checkpoint: una modificación del core que exponga un contrato para módulos no
puede integrarse sin quedar disponible, versionada y documentada por MCP; una
IA con acceso al core recibe una falla verificable en lugar de poder olvidar la
actualización.

### MCPDEV-090 — Paquete local firmado y carga controlada (hito final)

- [x] Definir el formato `nexgestion-module-package/v1`: orden y normalización
  de entradas ZIP, una única raíz, `manifest.json`, índice de hashes, límites,
  exclusiones y archivo de atestación. El hash cubre todos esos bytes lógicos;
  cambiar un archivo invalida la firma.
- [x] Añadir el resource `module.packaging` y un script público
  `nexgestion-module.py` con `pack`, `inspect` y `attest`. El script crea el
  ZIP localmente y usa MCP sólo para obtener la atestación; nunca contiene una
  clave privada global ni necesita SSH.
- [x] Exponer `get_package_policy` y `attest_module_package`. Ambos requieren
  scopes de desarrollador; la segunda herramienta recibe el manifiesto canónico
  y su SHA-256, registra auditoría y devuelve la atestación global sin escribir
  en `modules_custom` ni instalar nada.
- [x] Incorporar `ModulePackageSignatureService` en la ruta existente
  `GestorModulos::instalarModuloDesdeZip*`: verificar atestación, `key_id`,
  política mínima, hash, formato y revocaciones **antes** de extraer o mover
  archivos. Reutilizar después las comprobaciones actuales de ZIP seguro,
  manifiesto, precedencia, backups, migraciones y rollback.
- [x] Cambiar la pantalla y acción actuales de promoción ZIP para explicar la
  firma requerida y rechazar paquetes sin atestación válida. La carga sólo
  deja el módulo disponible; instalación/activación siguen siendo acciones de
  la sesión con los permisos de Módulos.
- [x] Configurar el material de firma como secreto de despliegue y un keyring
  público versionado. La rotación invalida firmas anteriores de forma
  intencional; no hay caducidad temporal obligatoria mientras la política y
  `key_id` sigan vigentes.

Checkpoint: un ZIP creado offline no se instala; un ZIP atestado por un MCP
actual se puede conservar localmente y cargar más tarde en cualquier tenant
compatible, donde se vuelven a aplicar permisos, validación e instalación
locales. Este hito no permite a MCP cargar, instalar ni activar ZIPs: la carga
e instalación siguen siendo decisiones manuales desde la sesión de Módulos.

## Verificación transversal

- Pruebas PHP focalizadas de contrato MCP, catálogo, autorización, workspace y
  ciclo de módulo.
- Pruebas deterministas de empaquetado, manipulación de archivos, firma,
  rotación de `key_id`, rechazo antes de extracción y compatibilidad de ZIP.
- `php scripts/audit_mcp_public_contracts.php` y snapshots de resources,
  OpenAPI y exportaciones Markdown cuando se cambie una superficie extensible.
- Recorrido SQLite aislado de `ModuleActivationService`: instala, activa,
  desactiva sin purgar y rechaza un manifest inválido sin cambiar estado.
- `php -l` sobre archivos modificados.
- Validadores de módulos sobre fixtures custom.
- `php scripts/audit_api_openapi.php` si se modifica OpenAPI.
- `git diff --check` antes de cada commit.
- `graphify update .` tras cada cambio de código.

## Siguiente paso exacto

Desplegar los checkpoints en un tenant de prueba y ejecutar el recorrido
funcional autenticado `pack → inspect → attest` contra el endpoint MCP público,
seguido de la carga manual desde **Módulos**. Debe rechazarse el ZIP sin
atestación y aceptarse el ZIP atestado sin activación automática. Después,
ejecutar el smoke real de Bearer, revocación, cuota y replay para cerrar
MCPDEV-030/060.
