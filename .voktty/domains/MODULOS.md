# MODULOS

## Actualización 2026-09-22 — instalación local por ZIP y MCP

Labs y la tienda externa se retiran del CRM. La sesión autorizada de Módulos
es el único punto de carga: recibe un ZIP atestado mediante MCP, lo valida
antes de extraerlo y después conserva los estados separados de instalación y
activación. No consulta catálogos, compras, invitaciones, SSO ni entitlements
remotos. La futura plataforma comercial queda fuera de este repositorio.

## Actualizacion 2026-08-09 - Familia ERP / unidades y cantidades

- Catálogo publica unidad base y precisión `0..4`; pieza exige enteros y las
  magnitudes fraccionarias conservan su escala sin redondeo silencioso.
- Ventas, Compras, Recepción y Envíos fotografían unidad/precisión en sus líneas;
  POS hereda el contrato de Ventas y la API de stock expone el contexto de unidad.
- Almacenes y todos los workflows validan cantidades antes de mutar; un rechazo
  no deja reservas, movimientos, documentos ni saldos parciales.
- El máximo operativo es `99.999.999,9999`; las fronteras web preservan el texto
  hasta validar escala y los listados formatean con el snapshot documental.
- Dashboard, informes y API agrupan stock por unidad o usan conteos de líneas;
  no comparan ni suman kg, piezas, litros, metros u horas entre sí.
- Instalaciones y migraciones MySQL/SQLite convergen a 43 tablas. La
  certificación MySQL cubre compra, stock, venta, envío, devolución y TPV.
- Quedan fuera conversiones, variantes, identificadores alternativos, tarifas,
  explosión de packs e importadores.

## Actualizacion 2026-08-09 - Familia ERP / producto no inventariable

- Catálogo publica `is_stock_managed` como política independiente de
  `product_type`; el formulario la solicita y el servidor valida únicamente
  `0/1`.
- Ventas/POS reservan y consumen sólo snapshots inventariables; un servicio puro
  puede quedar entregado sin almacén ni expedición. Envíos rechaza líneas no
  inventariables por snapshot.
- Compras y Recepción documentan servicios sin entrada física. Las devoluciones
  conservan sus efectos comerciales y de fidelización sin reingreso de stock.
- Almacenes rechaza centralmente productos no inventariables en entradas,
  salidas, transferencias, conteos, ubicaciones y reubicaciones; sus vistas y la
  API de stock los excluyen.
- Las tres columnas nuevas tienen migraciones emparejadas y pruebas
  fresh/legacy. Datos anteriores conservan política inventariable por defecto.

## Actualizacion 2026-08-09 - Familia ERP / convergencia administrada

- Los seis módulos ERP con deuda estructural de ERP-200B publican migraciones
  locales emparejadas; Catálogo añadió después su primera migración funcional
  en ERP-300B. Todas se ejecutan por `GestorModulos`.
- Instalación nueva y actualización legacy convergen por driver en columnas,
  FKs, uniques e índices, preservando datos centinela.
- Envíos ya no escribe `erp_sales_order_lines`: consume el servicio propietario
  y atómico de Ventas para incrementar la cantidad expedida.
- `ensure_schema` se conserva como fallback runtime y no forma parte de la
  certificación de upgrade.

## Actualizacion 2026-08-09 - Familia ERP / contrato de datos

- `modules/ERP_DATA_CONTRACT.md` y su JSON homónimo son la referencia
  distribuible de ownership para los siete `erp_logistica_*`.
- Los instaladores MySQL/SQLite, writers literales, servicios de mutación y
  excepciones cruzadas se validan con
  `tests/erp_data_ownership_contract_test.php`.
- Un módulo consumidor no adquiere ownership por leer una tabla ni por iniciar
  un workflow; debe mutar mediante el servicio del propietario y compartir la
  transacción de negocio.
- `ERP-200A` fijó la deuda; `ERP-200B` la cerró con migraciones y pruebas de
  convergencia mediante el actualizador real.

## Actualizacion 2026-08-09 - Familia ERP / atomicidad de expedición y devolución

- `erp_shipping_create_shipment()` agrega solicitudes por línea, producto y
  ubicación antes de escribir. Un split válido se admite, pero no puede superar
  pendiente, saldo físico ni disponibilidad libre de reservas ajenas.
- Crear una expedición, crear una devolución o cambiar su gestión es una única
  frontera transaccional cuando el llamador no aporta otra: stock, movimientos,
  reservas, estados, fidelización y cantidades derivadas se revierten juntos.
- `returned_quantity` se sincroniza desde devoluciones no rechazadas y una
  transición ya recibida no vuelve a aplicar stock o puntos.
- La certificación de concurrencia MySQL e interacción HTTP/HTMX queda separada
  de las regresiones SQLite. `ERP-100C` certifica el ciclo secuencial en una base
  MySQL temporal y las 32 vistas mediante el router real con sesiones efímeras;
  no equivale a una prueba de carreras paralelas ni a un E2E visual.

## Actualizacion 2026-08-09 - Familia ERP / actions y navegación fail-closed

- Las actions staff de los siete `erp_logistica_*` solo se ejecutan desde el
  dispatcher declarado: `router.php` marca `ROUTER_MODULE_CONTEXT` antes del
  include y los guards locales rechazan cualquier invocación física.
- La imagen Docker instala `55-deny-direct-modules.conf` como segunda barrera
  Nginx; Apache conserva el bloqueo equivalente en `.htaccess`.
- `erp_logistica_envios_download_delivery_note` queda declarada como action GET
  con permiso `erp_log_env_albaranes.ver`; el enlace de albaranes deja de usar
  el path físico del módulo.
- Se retiraron 28 `mounts/sidebar_*.php` no declarados ni cargados. La
  navegación ERP se deriva exclusivamente de `views[].menu`,
  `clickup_show.links` y mounts presentes en el manifest.
- `tests/erp_capability_contract_test.php` impide actions/mounts físicos no
  declarados, enlaces directos desde vistas, guards tardíos y ausencia de las
  barreras del router/Docker.

## Actualizacion 2026-07-14 - `formularios` deja de ser modulo externo
- `Formularios` ha sido migrado al core y ya no debe modelarse como modulo opcional en `modules/`.
- Lo que antes era `modules/formularios` vive ahora en:
  - `src/Forms/lib.php`
  - `views/formularios/`
  - `actions/formularios/`
  - `mounts/formularios_client_panel.php`
  - `mounts/formularios_prospect_panel.php`
  - `public/formularios_form.php`
- Regla documental:
  - cualquier evolucion futura de `Formularios` debe tratarse ya como cambio de core y documentarse en `.voktty/domains/CORE.md`, `RUTAS_CONTRATOS.md` y `.voktty/architecture/MAPA_TECNICO.md`, no como lifecycle de modulo externo.

## Objetivo
Documentar contratos, ciclo de vida e integracion de modulos opcionales desinstalables.

## Actualizacion 2026-08-11 - navegación contextual del topbar

- La navegación CRM core declara sus submenús en
  `views/partials/core_workspace_context_nav.php`; esos accesos no se
  externalizan a manifests porque forman parte del contrato fijo del CRM.
- Los módulos externos pueden aportar enlaces o controles dentro de su propio
  grupo del menú `Módulos` mediante un mount declarado en el punto
  `topbar.module_menu`, igual que las altas rápidas usan `topbar.actions`.
- `GestorModulos::obtenerMontajes()` filtra ambos puntos por módulo activo,
  acceso del grupo y permiso declarado en el manifest antes de renderizar el
  fragmento. El módulo no debe duplicar esa comprobación en el topbar.
- Los accesos core de creación también se filtran por su permiso operativo;
  si el usuario no puede ver la vista no existe el grupo, y si no puede crear
  no aparece la entrada `Nuevo ...`.

## Actualizacion 2026-07-26 - publicacion oficial por allowlist
- La presencia de un modulo en `modules/` ya no implica publicacion en produccion.
- La compuerta de publicacion oficial es la allowlist raiz `.allowmodules`.
- Cada slug de `.allowmodules` publica ese manifiesto; `*` publica todos los
  directorios de `modules/` que tengan `manifest.json`. Puede convivir con
  slugs explícitos, que se deduplican al resolver la publicación.
- Un módulo externo incluido en la imagen publicada puede instalarse y
  reinstalarse en cualquier tenant. La publicación física sustituye al
  entitlement comercial como autorización; `installed` y `enabled` siguen
  siendo estados independientes del tenant.
- `build.bat` y `build.sh` preparan y publican la imagen Docker oficial.
- `python docker/export_module_catalog.py` exporta al Control Plane unicamente los slugs incluidos en `.allowmodules`.
- El JSON exportado desde build es tecnico, no comercial: deja de fijar precios oficiales.
- El pricing oficial (`sale_enabled`, `billing_type`, `amount_cents`, `currency`, `sales_channels`) vive en `official_module_catalog` dentro del Control Plane.
- Consecuencia operativa:
  - un modulo puede existir localmente para desarrollo o pruebas sin estar publicado;
  - solo al agregar su slug a `.allowmodules` y ejecutar build/push pasa a produccion y puede venderse como modulo oficial.

## Documentación distribuible para desarrolladores externos

La documentación que un desarrollador externo necesita para construir o mantener un módulo debe vivir en `modules/`, no depender de `PROMPTS/`.

- Contrato transversal público: `modules/README.md`, `modules/INICIAR_IA.md` y `modules/EXTERNAL_DEV_GUIDE.md`.
- Contrato específico y estable: `modules/<slug>/README.md`.
- Hitos, compatibilidad y pasos de actualización: `modules/<slug>/CHANGELOG.md`.
- Relevo inmediato: `modules/<slug>/BITACORA.md` cuando exista trabajo activo.

Al modificar un módulo, la IA debe actualizar estos archivos locales cuando cambie una vista, acción, endpoint público, permiso, manifest, migración, entidad, integración core o procedimiento de instalación/actualización útil para otro desarrollador. `PROMPTS` solo recibe el impacto compartido.

En `gestion_prospectos_clientes`, las mutaciones staff se declaran como
`actions[]` y pasan por el dispatcher del router más el guard común del módulo;
una vista no ejecuta DML directamente. `gpc_kanban` protege el borrado de
prospectos sin fase con la acción `kanban_delete_stageless` y el permiso
granular `gpc_kanban.eliminar`.

## Contrato operativo vigente
- Runtime modular gestionado por `GestorModulos`.
- En producción, la presencia del manifiesto en la imagen publicada autoriza
  el módulo. `tenant_owned_modules` y `MODULES_ALLOWED` son datos legacy de
  compatibilidad y no bloquean la instalación, activación, desinstalación ni
  reinstalación de módulos publicados.
- Publicación e instalación son estados separados: retirar un módulo de una
  imagen futura no desinstala ni purga una instalación existente; mientras el
  manifiesto siga en la imagen, el tenant puede instalarlo o reinstalarlo.
- Estados por modulo: `installed` y `enabled` separados.
- Ciclo soportado:
  - instalar (SQL opcional por driver),
  - activar/desactivar,
  - desinstalar (limpieza opcional por SQL).
- Permisos por grupo en `module_group_access` y `module_group_permissions`.
- Interoperabilidad declarativa en manifiesto:
  - `depends_on`: dependencias duras (bloquean install/enable si faltan).
  - `conflicts_with`: conflictos duros (bloquean install/enable si el conflicto esta activo).
  - `suggests`: dependencias blandas (informativas/optativas en runtime).
  - `provides`: capacidades expuestas por el modulo (dot notation).
  - `consumes`: capacidades requeridas/consumidas por el modulo (dot notation).

## Manifiestos y estructura
- La intención generativa de un módulo se expresa primero en el contrato MCP
  versionado `module.spec`; el backend la traduce después a `manifest.json`,
  SQL y archivos del workspace. Un spec no acepta rutas, SQL arbitrario,
  credenciales ni tablas core y no sustituye la validación ni la instalación
  manual.
- Fuente de verdad de contrato externo: este documento, `.voktty/architecture/FRAMEWORK.md` y el `manifest.json` real de cada módulo.
- Contrato actual usa `manifest.json` por modulo.
- La identidad visible del modulo en CRM (`slug`, `name`, permisos/view ids asociados) se toma del `manifest.json`, no del nombre de carpeta.
- El scaffold MCP crea, renombra y valida la identidad declarativa desde
  `manifest.json`; no existe un laboratorio intermedio.
- Contrato obligatorio de permisos en manifiesto:
  - cada `view` debe declarar `permissions` explicito (array no vacio),
  - cada `action` debe declarar `permission` valido (`view.perm`); `methods` es
    opcional y, si falta, el cargador y el diagnostico de ZIP le aplican el
    mismo defecto (`GestorModulos::METODOS_HTTP_ACCION_POR_DEFECTO`, hoy `POST`).
    Declararlo vacio o con metodos no validos sí se rechaza: el cargador
    descartaria la accion en silencio.
- Validacion automatica disponible en `scripts/validate_module_manifests.php`.
- Para desarrollo asistido por MCP, `validate_module` añade comprobaciones
  estáticas semánticas sobre una copia aislada: controles de `ListFilter`,
  actions declaradas, ejecución efectiva del guard, salida cruda, mounts,
  URLs externas y tablas de pruebas no instaladas. También cruza los literales
  del guard con el permiso y métodos declarados y exige que cada tabla propia
  usada exista en los instaladores MySQL y SQLite. El scaffold sustituye
  `_plantilla`, `plantilla_` y `plt_` por identificadores derivados del slug;
  si reaparecen por una edición, se reportan como advertencia. Mounts y hooks
  se cruzan contra los points/anchors y variables contextuales publicados; los
  assets diferibles sólo pueden pedir un `loader_key` público. Devuelve
  `issues` estructurados (`code`, severidad, ruta, línea, regla, expectativa y
  resource público); nunca incluye ni ejecuta PHP de terceros.
- `apply_module_changes` publica un lote acotado por módulo con `dry_run`
  obligatorio y operaciones declaradas `create`/`update`/`delete`/`move`.
  La escritura se prepara fuera del árbol visible y se publica o revierte como
  una revisión; `developer:module:batch` no se hereda de escritura simple.
  `delete_draft_module` usa el scope separado `developer:module:delete-draft`
  y sólo admite módulos custom no instalados; ninguna tool instala, desinstala
  o activa un módulo.
- `preflight_module_install` requiere `developer:module:preflight` y no carga
  PHP del módulo. Ejecuta instalador y migraciones SQLite sólo en memoria,
  inspecciona tablas, columnas e índices propios, prueba uninstall y compara el
  modelo lógico con MySQL y los literales SQL que consume el código. Devuelve
  `installable`, checks y remediation estructurada; MySQL queda explícitamente
  `not_available` hasta disponer de un runner efímero certificado, sin usar la
  base ni las tablas reales del tenant. Superar el preflight no instala ni activa
  el módulo.
- `get_module_state` y `get_module_diagnostics` son readonly y tienen scopes
  separados. El primero expone estado y hashes del workspace sin sincronizar ni
  alterar el lifecycle; el segundo sólo devuelve errores saneados de views,
  actions y hooks del módulo solicitado, nunca el log global, rutas del host,
  SQL, cookies, tokens ni variables de entorno.
- El resource MCP `crm://developer/devkit/module/v1` publica un snapshot
  descargable con contratos, recetas, política de paquete, SDK y fingerprint.
  El desarrollador local valida `ModuleSpec`, ejecuta el harness, compara la
  huella, versión objetivo del CRM y política vigente antes de atestar. El
  snapshot y el SDK no admiten ni transmiten un ZIP: la carga, instalación y
  activación permanecen en la sesión autorizada de **Módulos**.
- La cobertura MCP de capacidades públicas se deriva en
  `api/mcp-public-capability-coverage.json`: cada hook/mount/provider, asset,
  primitive UI y política de paquete enlaza contrato, receta, regla, fixture y
  validador. Cambiar un schema público exige incrementar su descriptor antes
  de regenerar el baseline; CI falla si el mapa, fingerprint o changelog
  semántico no coincide con los propietarios reales.
- Promoción manual por ZIP: el paquete debe contener exactamente un `manifest.json` y una única raíz de módulo. Antes de copiar a `modules_custom`, `GestorModulos` valida `slug`, vistas, permisos, acciones, métodos y rutas declaradas; un rechazo devuelve el campo concreto que incumple. El ZIP manual no exige hash: el SHA-256 es requisito exclusivo de paquetes descargados desde tienda.
- Precedencia entre raíces de módulos (`GestorModulos::obtenerManifiestos()`): gana
  el manifiesto del núcleo; entre los externos gana la primera raíz de
  `externalModulePaths`, que es siempre `modules/` antes que
  `MODULES_CUSTOM_PATH`, y sólo se considera una copia que el cargador acepte
  (si la de `modules/` no carga, pasa a servirse la de `modules_custom/`). Las
  entradas ocultas (`.<slug>__backup_...` de una actualización por ZIP) no se
  escanean. Consecuencia operativa: un ZIP cuyo slug ya lo sirve otra copia con
  más precedencia se **rechaza** nombrando la ruta que sí se sirve, en vez de
  copiarse a `modules_custom/` y responder que se promocionó correctamente
  mientras el CRM seguía sirviendo la otra copia.
- `modules/router.php` fue retirado: era un mapa manual legado sin consumidores. La única ruta staff permitida para un módulo es el dispatcher raíz `router.php`, que resuelve vistas y acciones desde su `manifest.json`; cada módulo conserva dentro de su carpeta sus vistas, actions, guards y hooks.
- El validador de manifiestos ya contempla formato/validez para:
  - `depends_on`, `suggests`, `conflicts_with`,
  - `provides`, `consumes`.
- Direccion objetivo: `manifest v2` (versionado, acciones declarativas y bloques install/uninstall estructurados).

## Reglas de dependencia entre modulos
- No se permite activar ni instalar un modulo si incumple `depends_on`.
- No se permite activar ni instalar un modulo si choca con `conflicts_with` activo.
- No se permite desactivar o desinstalar un modulo si otros modulos activos/instalados dependen de el.
- El runtime expone catalogo de capacidades activas via `GestorModulos::obtenerCapacidadesDisponibles()`.

## Integracion con core
- Un modulo no debe requerir cambios hardcodeados en core para operar.
- Integraciones permitidas:
  - rutas/acciones declaradas por manifiesto,
  - mounts UI,
  - hooks,
  - consumo de Medios y API core por contratos.
- ClickUp Show: un módulo externo recibe un desplegable básico con hasta seis vistas `menu: true`, ordenadas por `order`. Puede declararlo explícitamente mediante `clickup_show.links`, que solo referencia `view` propias; el runtime resuelve URL y permisos por usuario.
- Las mutaciones de lifecycle y acceso emiten `sidebarActualizado`; el shell debe reconstruir sidebar, topbar y `views/partials/launchpad_catalog.php` desde `GestorModulos`. Un icono desinstalado, desactivado o revocado no puede permanecer navegable hasta un refresco completo; el `403` del dispatcher sigue siendo la barrera defensiva y no se relaja para ocultar estado obsoleto del cliente.
- Sincronizacion CRM <-> disco:
  - `GestorModulos::sincronizar()` actualiza/inserta el catalogo `modules` desde los manifiestos presentes en disco.
  - Si un modulo externo deja de existir fisicamente (rename o borrado), el CRM lo marca como no instalado/no habilitado y limpia sus permisos de grupo.
  - `GestorModulos::obtenerModulos()` no debe listar modulos externos cuyo slug ya no exista en los manifiestos actuales, para evitar registros huerfanos visibles en la UI.
- Ayuda funcional del CRM:
  - las guías propias viven en `modules/<slug>/help/*.md` y se sincronizan al corpus readonly de Labs;
  - `GestorModulos::obtenerModulosAyudaDisponibles()` solo incluye slugs instalados, activos y accesibles para el grupo del usuario;
  - el proxy staff transmite esa lista dentro del token firmado `aud=crm-help`; Labs filtra por ella antes de indexar los documentos globales del módulo.

## Contrato móvil de módulos externos (2026-07-19)
- Un módulo opcional puede declarar `staff_mobile` v1 en su `manifest.json`.
- El contrato es declarativo: `title`, `icon`, `order`, permiso base, `screen_type`, capacidades, operaciones permitidas y adaptador PHP local. No admite HTML, JavaScript ni URLs remotas para renderizar en Flutter.
- Renderizadores permitidos: `time_clock_v1`, `list_v1`, `form_v1`,
  `route_execution_v1`, `workshop_v1` y `vehicle_capture_v1`; la app solo
  implementa de forma nativa los que conoce.
- El core publica únicamente descriptores seguros mediante `GET /api/v1/staff/modules`, filtrados por instalación, activación, acceso de grupo y permiso.
- Las operaciones se ejecutan por `/api/v1/staff/modules/{slug}/{operation}`. El dispatcher vuelve a validar módulo, grupo, permiso y método antes de incluir el adaptador local, cuya ruta no llega al cliente.
- `captacion_vehiculos` publica `vehicle_capture_v1`: el renderer nativo consume
  `board`, `detail`, `new_schema`, `duplicate_check`, `duplicate_confirm`,
  `create`, `update_status`, `claim`, `transfer_request`, `activity_schema`,
  `contact_create`, `followup_create` y `followup_complete`; el adaptador
  conserva las reglas de ownership, duplicados, auditoría, actividad y tareas
  del dominio.
- Fichador es el piloto `time_clock_v1`; la administración permanece en el CRM web.

## Contrato agentic de módulos (2026-07-31)

- Los módulos nuevos que deban ser leídos u operados por IA declaran `agent_api.version=1` en su `manifest.json`.
- El bloque puede declarar entidades, modelos de lectura, endpoints de lectura, acciones, eventos, relaciones, campos de búsqueda y puntos de entrada UI.
- La declaración no crea rutas ni concede permisos: cada endpoint sigue requiriendo adaptador, scope y autorización propios.
- `agent_manifest` se conserva como alias de compatibilidad para módulos publicados antes del contrato; no se obliga a migrarlos para que sus vistas/actions staff continúen funcionando.
- `scripts/validate_module_manifests.php` valida la forma del contrato y que los endpoints agentic se mantengan dentro del namespace del propio módulo.

## Contrato API modular (2026-09-12)

- `module_api.version=1` es el contrato para scopes dinámicos, operaciones API y declaración de webhooks de un módulo; su especificación canónica vive en `.voktty/architecture/CONTRATO_MODULE_API.md`.
- Los scopes solo pueden declararse bajo `module:<slug>:…`; el core los muestra al gestionar API keys y autoriza cada operación antes de llamar al proveedor `api/provider.php` del módulo.
- `agent_api` mantiene solo descubrimiento y compatibilidad: no concede scopes ni crea rutas genéricas.
- La declaración de un webhook no convierte su endpoint en confiable: el módulo conserva validación de firma del proveedor, deduplicación y encolado.

## Estandar obligatorio de seguridad para modulos nuevos
- Todo modulo nuevo que exponga `actions/*.php` físicas debe nacer ya con cierre defensivo en origen; no se acepta depender solo de que "siempre entrará por el router".
- Contrato mínimo obligatorio para actions staff:
  - helper común local del módulo (`actions/_guard.php` o `_common.php` si el módulo ya vive sobre ese patrón),
  - carga únicamente del core real:
    - `db.php`
    - `helpers.php`
    - `auth.php`
    - `src/Modulos/GestorModulos.php`
  - validación de método HTTP permitido,
  - validación `Same-Origin` en mutaciones (`POST|PUT|PATCH|DELETE`),
  - resolución de usuario autenticado real,
  - validación de módulo instalado/habilitado,
  - validación de acceso del grupo al módulo,
  - validación del permiso granular declarado para la action.
- Regla de contrato:
  - el slug del módulo debe resolverse desde `manifest.json`;
  - no se puede inferir del nombre de carpeta cuando hay guiones, mayúsculas o nombres legacy.
- Regla de diseño:
  - las actions staff deben tomar su `permission` y `methods` desde el manifiesto o mantenerse alineadas 1:1 con él;
  - si una action necesita comportamiento especial, la excepción debe documentarse en el propio módulo.
- Prohibiciones explícitas:
  - no crear guards que dependan de rutas inexistentes del tipo `includes/auth.php` o `includes/csrf.php`,
  - no introducir helpers temporales de parcheo/verificación como parte estable del runtime del CRM,
  - no usar comprobaciones de permisos ajenas al runtime modular real si el core ya centraliza esa verdad en `GestorModulos`.
- Distinción obligatoria de superficies:
  - `actions/*.php` => actions staff internas, sujetas al guard del módulo,
  - `public_endpoints` => endpoints públicos o máquina-a-máquina; no deben copiar el guard staff por defecto y deben declarar su propio contrato de autenticación/firma/token,
  - webhooks, callbacks y cron endpoints => se consideran superficies especiales y deben documentar explícitamente su política de seguridad.
- Criterio de aceptación para un módulo nuevo:
  - manifiesto válido,
  - guards alineados con el core real,
  - ninguna action física ejecutable sin pasar por método/auth/permisos,
  - endpoints públicos diferenciados del tráfico staff.

### Fichador: contrato de canales y evidencia (2026-09-23)

`fichador` pertenece al core desde el arranque y mantiene la política de fichaje en `time_clock_settings` (`crm_clock_enabled`, `kiosk_clock_enabled`), con al menos un canal activo. El alias público `fichador/kiosco` usa código de empleado y PIN personal con bloqueo desde cualquier tablet con la URL; no exige enrolar el dispositivo. Cada evento conserva origen, tablet histórica opcional y autor de corrección dentro de hash v3. El autocierre solo recalcula y marca registros incompletos; no fabrica salidas. La clasificación mensual de tiempo parcial es revisada por RRHH y queda inválida si cambia la base diaria. Las reglas de convenio, complementarias pactadas y descansos se configuran fuera de un automatismo de «horas extra».

## Actualizacion 2026-07-05 (broker hipotecario / acciones directas blindadas)
- `modules/broker_hipotecario/actions/*` deja de depender implícitamente de que siempre entren por el dispatcher.
- Nuevo guard interno:
  - `modules/broker_hipotecario/actions/_guard.php`
- Reglas activas:
  - toda action del broker valida método permitido,
  - toda mutación valida `CSRF/origen`,
  - toda action exige sesión staff válida,
  - toda action verifica permiso real del módulo antes de operar,
  - si alguien invoca la URL física del archivo, recibe respuesta JSON de error y no se ejecuta la mutación.
- Superficies cubiertas:
  - altas/ediciones/borrados de simulaciones, expedientes, inmuebles, bancos, notas, ofertas e hitos,
  - endpoints AJAX de búsqueda/perfil de cliente.

## Actualizacion 2026-07-05 (inventario / acciones directas blindadas)
- `modules/inventario/actions/*` deja de asumir que siempre entra por `modules/router.php`.
- Nuevo guard interno:
  - `modules/inventario/actions/_guard.php`
- Reglas activas:
  - toda action valida método permitido,
  - toda mutación valida `CSRF/origen`,
  - toda action exige sesión staff válida,
  - toda action verifica permiso real del módulo antes de operar,
  - si alguien invoca la URL física del archivo, recibe JSON de error y no se ejecuta la operación.
- Superficies cubiertas:
  - movimientos de stock (`entrada`, `salida`, `ajuste`, mínimos),
  - escáner (`lookup`, alta rápida de producto, movimiento desde escaneo),
  - alertas, exportes, sugerencias IA, ajustes y ubicaciones.
- Normalización adicional:
  - los asientos y sugerencias que antes tiraban de `$_SESSION['user_id']` ahora consumen el `user_id` autenticado devuelto por el guard.

## Actualizacion 2026-07-05 (proveedores / hardening completo de actions)
- `modules/proveedores/actions/*` queda ya cerrado con el mismo patrón defensivo usado en broker e inventario.
- Nuevo guard interno:
  - `modules/proveedores/actions/_guard.php`
- Superficie ya cubierta:
  - CRUD principal de proveedor,
  - pedidos y sus líneas, recepción, facturación y transiciones,
  - contactos, notas, incidencias y evaluaciones,
  - documentos, tipos documentales y email a proveedor,
  - etiquetas, filtros, columnas, vistas y preferencias de usuario,
  - campos/secciones personalizadas y ajustes del módulo,
  - búsquedas AJAX, historial de precios, exportes, `bulk_action` y `ping`.
- Regla activa en toda la carpeta `actions`:
  - validación de método,
  - validación `CSRF/origen` en mutaciones,
  - sesión staff obligatoria,
  - permiso real de módulo,
  - fallo cerrado también al invocar la URL física del action.

## Actualizacion 2026-07-05 (sistema_seguimientos / guard transversal en _common)
- `modules/sistema_seguimientos/actions/_common.php` pasa a ser punto de cierre transversal para las actions internas del módulo `gestion_prospectos_clientes`.
- La validación toma el contrato desde `modules/sistema_seguimientos/manifest.json`:
  - resuelve `action`,
  - exige método permitido,
  - valida sesión staff y permiso exacto de módulo,
  - aplica `same-origin`/CSRF en mutaciones.
- Cobertura efectiva:
  - todas las actions que ya incluyen `_common.php`,
  - además `ping.php` y `prospect_template_csv.php` pasan ahora también por `_common.php`.
- Consecuencia:
  - una llamada directa a la URL física del action sin pasar por el flujo autorizado del router falla cerrada.

## Actualizacion 2026-07-05 (correduria_seguros / guard transversal en helpers)
- `modules/correduria_seguros/includes/helpers.php` pasa a cerrar transversalmente las actions internas del módulo cuando el include proviene de `actions/*.php`.
- La validación se resuelve contra `modules/correduria_seguros/manifest.json`:
  - identifica el action real por `action id` y fichero,
  - exige método permitido,
  - valida sesión staff y permiso exacto de módulo,
  - aplica `same-origin`/CSRF en mutaciones.
- Cobertura efectiva:
  - toda la carpeta `modules/correduria_seguros/actions/*`,
  - tanto actions que incluyen `helpers.php` directamente como las que entran por `mod_*` o `export.php`.
- Consecuencia:
  - una llamada directa a la URL física de cualquier action del módulo falla cerrada fuera del flujo autorizado del router.

## Actualizacion 2026-07-05 (docuinmo / guard transversal en _common)
- `modules/docuinmo/actions/_common.php` pasa a cerrar transversalmente las actions del módulo cuando la ejecución viene de `actions/*.php`.
- La validación se resuelve contra `modules/docuinmo/manifest.json`:
  - identifica action por `action id` y fichero,
  - exige método permitido,
  - valida sesión staff y permiso exacto del módulo,
  - aplica `same-origin`/CSRF en mutaciones.
- Cobertura efectiva:
  - toda la carpeta `modules/docuinmo/actions/*`.
- Consecuencia:
  - una llamada directa a la URL física de cualquier action del módulo falla cerrada fuera del router.

## Actualizacion 2026-07-05 (energia / guard transversal en _common)
- `modules/energia/actions/_common.php` pasa a cerrar transversalmente las actions del módulo cuando la ejecución viene de `actions/*.php`.
- La validación se resuelve contra `modules/energia/manifest.json`:
  - identifica action por `action id` y fichero,
  - exige método permitido,
  - valida sesión staff y permiso exacto del módulo,
  - aplica `same-origin`/CSRF en mutaciones.
- Cobertura efectiva:
  - toda la carpeta `modules/energia/actions/*`.
- Consecuencia:
  - una llamada directa a la URL física de cualquier action del módulo falla cerrada fuera del router.

## Actualizacion 2026-07-05 (hospitality_ops / guard transversal en lib)
- `modules/hospitality_ops/lib.php` pasa a cerrar transversalmente las actions del módulo desde `hos_bootstrap($pdo)` cuando la ejecución viene de `actions/*.php`.
- La validación se resuelve contra `modules/hospitality_ops/manifest.json`:
  - identifica action por `action id` y fichero,
  - exige método permitido,
  - valida sesión staff y permiso exacto del módulo,
  - aplica `same-origin`/CSRF en mutaciones.
- Cobertura efectiva:
  - toda la carpeta `modules/hospitality_ops/actions/*`.
- Consecuencia:
  - una llamada directa a la URL física de cualquier action del módulo falla cerrada fuera del router.

## Actualizacion 2026-07-03 (Energia / lifecycle)
- Hardening de desinstalación: `mod_energia_desbloqueos` se elimina antes de `mod_energia_contratos` en MySQL y SQLite; los scripts cubren las 13 tablas vigentes del módulo.
- `modules/energia` pasa a consumir formalmente `crm.automation.actions`.
- Contrato modular aplicado:
- `integration_points.register_hooks[]` con anchor `module.lifecycle.collect`,
- provider en `hooks/lifecycle_collect.php`,
- configuración propia en `settings` del módulo para activar o modular la emisión de alertas,
- nueva vista modular `energia_renovaciones` como bandeja jerárquica específica de contratos pendientes de renovar, separada del monitor general `energia_vencimientos` pero reutilizando el mismo snapshot de vencimientos,
- automatización inmediata desde `save_contract.php` usando `app_module_automation()` para eventos `creado`, `activado`, `baja/cancelación` y `cambio de estado`, con webhook opcional `energia.contract.*`,
  - el expediente de contrato deja además de tratar sus uploads como rutas sueltas y pasa a registrar nuevos ficheros también en `core_media` con `entity_type=energia_contract`, manteniendo fallback legacy sobre `datos_json.documentos` para instalaciones o contratos previos,
  - y cada alta/edición que adjunta nuevos documentos deja ya traza propia `documentos_adjuntados` en `mod_energia_eventos`, para que la timeline del expediente refleje también la actividad documental,
  - esa misma traza documental puede reabrir ya los archivos recién adjuntados desde el propio evento mediante CTA directos en la timeline del contrato,
  - cierre de liquidaciones gobernado por `energia_liquidacion_preflight()` como contrato interno único para cobertura jerárquica e integridad económica antes de `close_liquidacion`,
  - export estructurado `export_liquidacion_resumen_xls` reutilizando el mismo snapshot financiero del detalle para evitar divergencia entre vista y fichero exportado,
  - ese export estructurado incorpora ya también el resumen histórico asistido del detalle (comercial, carrier y cuenta) cuando existe cierre anterior comparable,
  - el mismo export estructurado reutiliza además el contrato semántico de incidencias para listar resoluciones persistidas con su contexto actual/anterior sin duplicar la lógica dentro del fichero,
  - el snapshot auditable `execution_summary` de liquidaciones conserva ya también ese resumen histórico asistido para trazabilidad posterior,
  - y suma además `issue_resolution_summary` con conteos agregados de resoluciones persistidas (`resuelta|asumida|pendiente`, `blocking|warning`) para reutilizarlo en historial/exportes sin relectura completa,
  - el muestreo `issue_resolution_summary.items` deja además de ser un resumen ciego y embebe ya `current_context` y `previous_context` con `label`, `url` y foco semántico (`focus_type`, `focus_value`, `focus_aux`) para que historial y export consuman navegación ya resuelta sin reconstruirla desde cero,
  - el historial operativo ya consume también la muestra corta `items` de ese agregado y no solo los conteos, con navegación al contexto regenerada desde `issue_code`,
  - revisión persistente de integridad económica por liquidación mediante `save_liquidacion_integrity_review`, sin mover esa trazabilidad al core ni crear tablas transversales fuera del módulo,
  - histórico modular `mod_energia_liquidacion_revisiones` para conservar anotaciones sucesivas con snapshot del preflight en el momento de cada revisión,
  - esas revisiones persistidas conservan ya también `summary_snapshot_json`, incluyendo el agregado enriquecido `issue_resolution_summary`, para que la lectura histórica de revisión no quede por detrás del runtime/export actual,
  - y el propio historial de revisiones ya puede enseñar una muestra corta navegable de incidencias agregadas usando ese snapshot persistido, no solo sus conteos,
  - resoluciones modulares por incidencia en `mod_energia_liquidacion_issue_resolutions`, manteniendo dentro del módulo la semántica de qué bloqueos/avisos fueron resueltos o asumidos,
  - esas resoluciones por incidencia generan además auditoría propia en `mod_energia_liquidacion_ejecuciones`, reutilizando el mismo `summary_snapshot` con resumen histórico asistido para que la decisión quede trazada con contexto económico,
  - el evento auditable persiste además un bloque estructurado `summary_snapshot.issue_resolution` para no depender de notas libres al reconstruir el estado exacto de la incidencia, y puede guardar también el CTA/contexto que abrió la revisión tanto en período actual como en el anterior cuando aplica,
  - ese bloque conserva además el identificador semántico del foco (`carrier`, `carrier_pending`, `owner_recoveries`, `account`, etc.) para regenerar navegación aunque cambien las URLs renderizadas,
  - el mapeo entre `issue_code` y foco navegable deja de vivir solo en `liquidacion_detalle.php` y pasa a helpers comunes de `_common.php` para futuras superficies del módulo,
  - navegación interna de conciliación sobre `router.php?view=energia_liquidacion_detalle&id={id}&account_focus={cuenta}`, reutilizada por incidencias y preview contable sin abrir una vista paralela nueva,
  - navegación contextual adicional dentro del propio detalle para refinar las líneas por `comercial`, `comercializadora` o `recoveries`, reutilizando los mismos filtros server-side ya soportados,
  - comparativa por comercial dentro del propio detalle frente a la liquidación materializada anterior, reutilizando snapshots ya cerrados y navegación a ambos períodos sin salir del módulo,
  - comparativa equivalente por comercializadora para contrastar desvíos financieros y presión operativa por carrier entre cierres consecutivos,
  - comparativa complementaria por cuenta contable dentro del preview de asientos para cerrar el eje comercial/carrier/cuenta sin sacar el análisis fuera del detalle,
  - resumen guiado de mayores desvíos históricos dentro del propio preflight para priorizar la revisión en esos tres ejes antes de recorrer todos los bloques manualmente,
  - reutilización de esos desvíos históricos dentro de incidencias relevantes de integridad para sugerir automáticamente qué comercial, carrier o cuenta revisar primero,
  - auditoría modular de transiciones y exportes de liquidación en `mod_energia_liquidacion_ejecuciones`, para no perder snapshots de preflight/dataset aunque cierre, aprobación, pago, recalculado o exportación fallen o queden trazados fuera del detalle,
  - reapertura controlada `reopen_liquidacion` para estados no pagados, manteniendo el ciclo económico y la trazabilidad enteramente dentro del módulo,
  - recalculado modular por liquidación materializada (`recalculate_liquidacion`) sobre el mismo `id`, sin reabrir periodos auxiliares ni romper la unicidad por `periodo`,
  - recalculado global visible (`recalculate_liquidaciones_batch`) que orquesta el recalculado puntual por lote sin introducir tabla de periodos paralela,
  - filtros económicos propios en `energia_liquidaciones` por comercial y comercializadora, resueltos dentro del módulo sobre líneas materializadas del período,
  - preview del período abierto que hereda esos filtros económicos cuando la propia bandeja ya está segmentada,
  - comparativa rápida en `energia_liquidaciones` contra la última liquidación materializada del mismo scope, ampliada ya a `empresa`, `directores`, `gerentes`, `recoveries BA` y `pending carrier` además del bruto, contratos y comercial,
  - navegación contextual desde esa comparativa hacia `energia_liquidacion_detalle`, reutilizando `line_type=recuperacion` cuando la lectura que se abre es de recoveries,
  - orden configurable en la propia bandeja por señales económicas del dataset (`bruto`, `importe visible`, `recoveries`) además del orden cronológico,
  - persistencia opcional por usuario de esa forma de lectura (`sort` + `per_page`) vía `user_settings`, sin sacar filtros de negocio fuera del módulo.
- Patrón validado:
  - la automatización temporal del módulo debe salir por el cron unificado del core,
  - la lógica de negocio y los filtros siguen residiendo dentro del módulo,
  - el core no asume semántica sectorial de renovaciones o estados de contrato; solo ejecuta acciones canónicas (`notify_bell`, `create_task`, `create_note`) cuando el módulo las solicita.

## Actualizacion 2026-06-16 (Hospitality Ops)
- `hospitality_ops` consume ya dos piezas core de forma explícita y defendible:
  - CRM base (`clients`, `prospects`) para vincular la estancia con entidades reales,
  - `Payments Core` para generar checkout por enlace sin SDK propio.
- Patrón aplicado:
  - la reserva sigue viva aunque no exista cliente CRM ni pagos activos,
  - el módulo añade valor cuando el core está disponible, pero no queda bloqueado por ello.
- Acciones nuevas declaradas en manifiesto:
  - `create_payment_link`
  - `update_payment_link_status`
- Acción nueva de conciliación:
  - `reconcile_payment_links`
- Vista nueva declarada en manifiesto:
  - `hospitality_ops_cobros`

## Actualizacion 2026-07-05 (`store_builder` MVP comercial)
- `store_builder` deja de ser solo landing demo y pasa a patrón defendible de mini e-commerce modular sobre el CRM.
- Alcance operativo actual:
  - constructor visual de portada,
  - catálogo staff con productos, categorías y ajustes comerciales en shell Alpine/PineUI-like,
  - bandeja staff de pedidos comerciales,
  - curación manual de productos/categorías de portada,
  - búsqueda y ordenación básica en storefront público,
  - storefront público bajo alias canónico,
 - checkout real vía `Payments Core`,
  - persistencia comercial propia del pedido dentro del módulo,
  - vínculo automático del comprador con `clients` y `client_portal_accounts`,
  - panel contextual en ficha de cliente,
  - superficie pública autenticada de `mis pedidos`.
- Contrato modular aplicado:
  - no integra SDKs de Stripe/PayPal/Redsys dentro del módulo,
  - usa `app_payments()->createOrder(...)` + `app_payments()->createCheckoutForOrder(...)`,
  - enlaza la orden core mediante `source_module=store_builder` y `source_ref=store_builder_order_<id>`.
- Evolución de datos dentro del módulo:
  - productos con `slug`, descripción larga y SEO básico,
  - categorías con descripción, imagen, destacado y SEO básico,
  - tablas `mod_store_builder_orders` y `mod_store_builder_order_items`,
  - `mod_store_builder_orders.client_id` para anclar el pedido al cliente CRM master,
  - seguimiento staff propio del pedido con `staff_status` e `internal_notes`.
- Contrato público vigente:
  - `router.php?public_alias=tienda` soporta `GET` y `POST`,
  - `GET` para portada/categoría/ficha de producto,
  - `POST` para `intent=checkout`,
 - `GET router.php?public_alias=tienda&checkout=1` abre checkout completo con identidad CRM,
  - el mismo endpoint soporta además intents públicos `portal_login`, `portal_logout` y `customer_status`,
  - `router.php?public_alias=tienda/pedidos` soporta `GET` autenticado por sesión del portal cliente.
 - Checkout MVP actual:
   - captura dirección de envío y facturación,
   - calcula envío estándar/recogida desde `store_settings`,
   - persiste snapshot comercial ampliado del pedido dentro del módulo.
 - Postventa actual:
   - la bandeja staff y `router.php?public_alias=tienda/pedidos` ya consumen ese snapshot,
   - el equipo y el cliente ven método de entrega, subtotal/envío, direcciones y notas sin consultar `payment_orders`.
- Regla de arquitectura:
  - el módulo posee su pedido comercial y su experiencia de tienda,
  - el core sigue poseyendo cliente master, acceso al portal, cobro, proveedores de pago y su trazabilidad financiera.
 - Integración CRM/portal ya aplicada:
   - el checkout crea o resuelve cliente persona por email en `clients`,
   - si el registro existía fuera de etapa `cliente`, se promueve a `lifecycle_stage=cliente`,
   - se sincroniza `client_portal_accounts`,
   - cuando procede se dispara welcome/reset email,
   - la ficha CRM del cliente recibe mount `client.profile.panels` con resumen de pedidos de tienda.
 - Regla UI aplicada en esta iteración:
   - nuevas superficies staff de `store_builder` deben priorizar Alpine + shell visual del core/PineUI-like antes que widgets vanilla aislados.

## Guia externa oficial (devs sin acceso a core)
- Entrada: `modules/README.md`.
- Guia operativa: `modules/EXTERNAL_DEV_GUIDE.md`.
- Stack UI reusable: `modules/STACK_CORE_UI.md`.
- Snippets: `modules/EXAMPLES/README.md`.
- Politica vigente:
  - la documentación técnica profunda de runtime queda en `.voktty/domains/` y `.voktty/architecture/` (interna),
  - la implementacion diaria de modulos externos se documenta en `modules/*` (externa/publicable).

## Actualizacion 2026-08-16 (adopcion UIX por modulos externos)

- Contrato interno: `.voktty/architecture/CONTRATO_UIX_MODULOS_EXTERNOS.md`.
- Guia distribuible: `modules/STACK_CORE_UI.md`.
- Un modulo externo con vistas staff debe declarar en su `README.md` la adopcion
  por familia (`adopted`, `compatible`, `legacy`, `exception`) cuando toque
  CoreHero, CoreList, CoreForm/CoreAction, CoreSelect, CorePines, CoreStates,
  KPI/cards, Theme V2 o wrappers públicos.
- La logica vertical, SQL, permisos, endpoints, payloads, textos, hooks,
  migraciones y motores especializados permanecen dentro de `modules/<slug>/`.
- Una excepcion UIX no autoriza duplicar runtime del core: debe justificar el
  motor o layout especializado y conservar inicializacion HTMX segura.

## Stack core reusable documentado para modulos externos
- `EditorJS`
- `Tagify`
- `FilePond`
- `FullCalendar`
- `Excalidraw`
- `Apache ECharts` mediante `CRMECharts` (renderer único de gráficas)
- `Tailwind`
- `List.js`
- `Alpine.js`
- `Leaflet` mediante `CRMAssetLoader.load('geo')`; no es global en la shell.
- `Three.js` mediante `CRMAssetLoader.load('three')` y `CoreThree.load()`; el
  vendor local pertenece al core y no se copia al módulo.
- `Gridstack.js`
- `Rete.js`
- `core-qr`
- `Tabulator`

### Assets diferibles
- Los módulos no pueden asumir vendors globales. La matriz canónica de wrappers y nombres de `CRMAssetLoader` vive en `modules/CORE_CAPABILITIES.md#assets-diferibles-de-la-shell-staff`.
- Bajo demanda: `editorjs`, `filepond`, `flatpickr`, `imask`, `echarts`, `gridstack`, `geo`, `motion`, `confetti` y `three`; los selectores se resuelven mediante `CoreSelect` native/PineUI y no cargan vendor legacy.
- Permanecen globales actualmente por compatibilidad: Tagify y Lucide. Las gráficas se cargan bajo demanda con `CRMAssetLoader.load('echarts')`; no hay un segundo renderer en el core.

## Integracion con Automatizar (builder visual)
- Los modulos externos pueden aportar nodos al lienzo visual del core sin tocar `views/configuracion_triggers.php`.
- Contrato en `manifest.json`:
  - clave `automation_nodes` (array).
  - cada nodo debe declarar:
    - `key` (unico),
    - `type` (`trigger|condition|action`),
    - `title`,
    - `tags` (opcional),
    - `defaults` (opcional, usado al insertar el nodo).
- El core fusiona:
  - nodos base (`config/automation_nodes.php`),
  - nodos de modulos activos detectados en manifiestos.
- Regla de diseno:
  - el nodo modular debe compilar a acciones/eventos que el runtime actual de `core_triggers` pueda ejecutar.

## Contrato de automatizacion modular (core)
- Los modulos externos pueden ejecutar acciones core sin tocar SSE ni crear daemons propios.
- Servicio canonico disponible en runtime:
  - `app_module_automation()` -> `App\Automation\ModuleAutomationService`
- Acciones canonicas soportadas:
  - `notify_bell` (campana/in-app, usa `core_notify`)
  - `create_task` (tabla `tasks`)
  - `create_note` (tabla `core_notes`, `source_type=module`)
  - `create_calendar_event` (tabla `core_calendar_events`)
  - `fire_webhook` (dispatcher core)
- Las acciones soportan contexto por plantilla `{{campo}}` en texto y parametros de fecha/IDs.
- Recomendacion de diseno:
  - usar hooks de dominio del modulo para eventos inmediatos (alta/renovacion/cambio de estado),
  - usar `module.lifecycle.collect` para vencimientos/recordatorios temporales.

## Contrato de lifecycle (vencimientos/recordatorios)
- Anchor estandar para providers:
  - `module.lifecycle.collect`
- El hook recibe:
  - `ModuleLifecycleCollector $collector`
  - contexto runtime (`today`, `limit`)
- El provider agrega deadlines con:
  - `event_key` (estable y namespaced por modulo),
  - `entity_id`,
  - `due_at`,
  - `context`,
  - `actions_due_today`,
  - `actions_overdue`.
- El core procesa estos deadlines desde cron unificado (`bin/cron_entry.php`) con deduplicacion diaria.
- No hay polling frontend adicional ni cambios de SSE para este flujo.

## Capacidades core disponibles para modulos externos (actual)
- Notificaciones:
  - `core_notify(...)` / `notify_bell` por `app_module_automation()`.
- Tareas:
  - `create_task` canonica por `app_module_automation()`.
- Notas:
  - `create_note` canonica por `app_module_automation()`.
- Calendario:
  - `create_calendar_event` canonica por `app_module_automation()`.
- Webhooks:
  - `app_webhook()` o `fire_webhook` canonico.
- Hooks runtime:
  - `add_hook` / `do_hook` via `GestorModulos`.
- Integracion condicional por capacidades:
  - `provides`, `consumes`, `integration_points.register_*`.

## Estado actual relevante
- `tickets` ya no es modulo externo; fue migrado a core en 2026-04-28.
- `proposals` consume recursos documentales desde Medios (no depender de assets de fabrica).
- El contrato compartido de módulos opcionales se mantiene en este documento; el detalle exclusivo vive en cada `modules/<slug>/`.

## Reglas de trabajo
- Si un cambio toca solo un módulo: actualizar primero su documentación local; actualizar este archivo solo si cambia el contrato común.
- Si el cambio cruza modulo/core: actualizar tambien `CORE.md`, `RUTAS_CONTRATOS.md` y `DATOS_MIGRACIONES.md` si aplica.

## Integracion de pagos core desde modulos (guia dev)
Objetivo: cualquier modulo externo debe cobrar usando `Payments Core` y no integrar SDKs de pago por su cuenta.

### Regla de producto
- Si `Payments Core` esta desactivado, el modulo no debe mostrar CTA de cobro o debe devolver error controlado.
- Provider/configuracion siempre se decide en `Ajustes -> Pagos` (core), no en el modulo.

### Patron backend recomendado (PHP)
1. Validar item/importe en el modulo.
2. `app_payments()->createOrder(...)` con:
   - `source_module` = slug del modulo.
   - `source_ref` unico por venta.
   - `amount_total_cents`, `currency`, `title`, `metadata`.
3. `app_payments()->createCheckoutForOrder(order_id, ['success_url' => ..., 'cancel_url' => ...])`.
4. Devolver `checkout_url` a la vista y abrir checkout.

### Contratos disponibles
- Interno core/modulos (staff auth):
  - `POST router.php?view=payments&action=create_order`
  - `POST router.php?view=payments&action=create_checkout`
- Publico provider webhook:
  - `POST payments_webhook.php?provider=stripe`

### Trazabilidad de datos
- Ordenes: `payment_orders`
- Intentos checkout: `payment_attempts`
- Transacciones pagadas: `payment_transactions`
- Eventos webhook: `payment_webhook_events`

## Regla clave
- Un modulo opcional nunca debe sostener contratos que deban vivir en core.

## Actualizacion 2026-05-29 (impacto cruzado con core-pines)
- Se define contrato reusable para modulos externos que quieran hover card de entidades core:
  - usar triggers HTML:
    - `data-hover-card="1"`
    - `data-entity-type="client|prospect|user"`
    - `data-entity-id="<id>"`
  - consumo por contrato interno core `router.php?view=hover_card`.
- Se define tambien contrato de rating centralizado:
  - persistencia oficial en `core_entity_ratings` via `POST view=hover_card&action=save_rating`.
- Regla modular:
  - no implementar ratings paralelos en `localStorage` ni tablas de modulo para cliente/prospecto/usuario si el dato buscado es la clasificacion global del CRM.
## Contexto portal cliente para módulos externos (importante)
- En mounts `client.profile.panels`, usar siempre `module_mount_client_id` como cliente objetivo.
- En contexto portal también queda disponible:
  - `portal_auth_get_active_client($pdo)` => cliente activo (empresa seleccionada o persona según contexto).
  - `$_SESSION['portal_effective_client_id']` y `$_SESSION['portal_active_client_id']` => ID efectivo del cliente mostrado.
  - `$_SESSION['portal_representative_client_id']` => persona representante autenticada.
- `portal_auth_get_current_client($pdo)` devuelve la persona autenticada (representante), no necesariamente la empresa activa.

## Actualizacion 2026-04-28 (Fase 2 custom fields)
- Se incorpora vista core `configuracion_campos` (permisos `configuracion_campos.ver` y `configuracion_campos.gestionar`) para gestionar definiciones de campos personalizados sin tocar SQL manual.
- En `clientes` (modal/full), los campos dinamicos quedan interoperables con modulos via hook `client.form.fields` y prefill en edicion desde `data-custom-fields`.

## Ejemplo oficial: conectar 2 modulos por capacidades
Caso de referencia implementado:
- Proveedor: `modules/inventory_sat` (expone inventario SAT).
- Consumidor: `modules/taller_reparaciones` (usa inventario cuando existe).

### 1) Módulo proveedor (`inventory_sat`)
En `manifest.json` declara capacidad:
```json
"provides": ["sat.inventory.core"],
"consumes": []
```

### 2) Módulo consumidor (`taller_reparaciones`)
En `manifest.json` declara consumo + integración condicional:
```json
"consumes": ["sat.inventory.core"],
"integration_points": [
  {
    "capability": "sat.inventory.core",
    "register_mounts": [
      {
        "id": "tr_inventory_bridge",
        "point": "dashboard.widgets",
        "widget_id": "tr_inventory_bridge",
        "title": "Taller · Inventario SAT",
        "file": "inventory_bridge_widget.php",
        "size": "normal",
        "order": 93,
        "permission": "tr_activos.ver"
      }
    ]
  }
]
```

### 3) Comportamiento runtime esperado
- Si el proveedor está instalado/activo y publica `sat.inventory.core`, el consumidor registra automáticamente sus `register_*`.
- Si no existe esa capacidad, los registros declarados en `integration_points` no se aplican.
- No requiere `if` hardcodeado en core por slug de módulo.

### 4) Reglas para repetir este patrón
- Usar capacidades estables en dot-notation (`dominio.subdominio.capacidad`).
- El proveedor define `provides`; el consumidor define `consumes`.
- Toda integración condicional vive en `integration_points` del consumidor:
  - UI: `register_mounts`
  - Acciones: `register_actions`
  - Hooks: `register_hooks`
- Archivos declarados (`file`) deben existir dentro del propio módulo (confinados por validación).
- Validar siempre con `php scripts/validate_module_manifests.php` antes de desplegar.

## Actualizacion 2026-04-28 (broker_hipotecario)
- `broker_hipotecario` pasa a usar migraciones locales de modulo (no core) en:
  - `modules/broker_hipotecario/db/migrations/mysql/*`
  - `modules/broker_hipotecario/db/migrations/sqlite/*`
- `GestorModulos` ejecuta migraciones locales al instalar y al actualizar modulos ya instalados.
- En `Admin > Modulos` existe flujo operativo para "actualizar modulos instalados" (aplica solo pendientes por modulo).
- Ajustes de integracion del modulo:
  - `mounts/config_button.php` alineado con estilo simple de admin settings (sin icono/subtitulo).
  - `mounts/client_hipoteca_panel.php` incluye alta/borrado directo de ingresos y deudas del cliente.

### Contrato funcional del simulador (broker_hipotecario)
- Gastos de operacion:
  - base inicial desde `broker_gastos_predefinidos` activos (`activo=1`),
  - editables por operacion,
  - admite gastos manuales ad-hoc por simulacion.
- Compatibilidad legacy de datos:
  - normalizacion de base (`escrituracion/hipoteca/compraventa`) en frontend y backend,
  - restauracion tolerante de payloads heredados de titulares/gastos en `datos_json`.

## Actualizacion 2026-04-29
- Sin cambios de contrato en modulos opcionales desinstalables.
- Los cambios impactantes de la sesion se ejecutan en `crm_core` (prospectos/tareas/router interno).

## Actualizacion 2026-05-21 (UI charts reusable para modulos externos)
- Contrato disponible para modulos externos en vistas HTMX/staff:
  - contenedor con `data-crm-chart="echarts"`.
  - config por `data-chart-config` en JSON valido.
  - montaje por runtime core `window.CRMECharts.autoMount(...)` y carga diferida de ECharts.
- Regla de compatibilidad:
  - no declarar funciones JS dentro del JSON (por ejemplo `formatter`); solo datos serializables.
  - si se requiere formatter custom, debe resolverse en runtime JS del modulo, no en JSON embebido.
- Integracion con layout editable:
  - durante `layout editor` los charts se desmontan y se remontan al cerrar, para evitar reflow inestable.

## Actualizacion 2026-04-30 (energia + ayuda modular)
- `energia` consolida estructura de mini-CRM sectorial con menu operativo en sidebar:
  - `energia_contratos`
  - `energia_liquidaciones`
  - `energia_gerencias`
  - `energia_comercializadoras`
  - `energia_informes`
- `energia_contratos` agrega vista dual `lista/kanban` y cambio de estado por drag and drop (`update_contract_status`).
- `energia_estados` queda como configurador interno del pipeline (no menu principal), con edicion lista + layout.
- `energia_gerencias` amplifica centro de control:
  - miembros con rol (`lider`/`miembro`),
  - distribucion y tipo de pago,
  - comercializadoras permitidas.
- Se incorpora ayuda de modulo consumible por UI core:
  - `modules/energia/help/help.json`
  - `modules/energia/help/changelog.json`
- Regla nueva para todos los modulos:
  - mantener `README.md` tecnico + `help/help.json` + `help/changelog.json` como contrato minimo documental.

## Actualizacion 2026-07-02 (`energia` como aterrizaje de Iberlux fase 1)
- `energia` deja de vivir solo como módulo aislado y empieza a integrarse en el dominio cliente del CRM sin invadir el core.
- Integraciones modulares nuevas:
  - mount `client.profile.panels` con pestaña `Energia y Contratos`,
  - mount `layout.widgets` reutilizando el mismo bloque en `client_profile`.
- Capacidad funcional nueva ya activa:
  - desde la ficha 360 del cliente se ven contratos energéticos vinculados,
  - se puede abrir un contrato existente,
  - se puede crear un contrato nuevo preasignado al cliente CRM.
- Evolución de modelo del módulo:
  - `mod_energia_contratos` se amplía para soportar mejor contratos tipo Iberlux:
    - dual gas/luz,
    - referencias externas/comercializadora,
    - seguimiento de pago de comercializadora,
    - primera apertura explícita a CAES.

## 2026-04-30 - Booking como proveedor de calendario
- `booking` añade mount `calendar.providers` con `calendar_provider.php` para exponer citas en agenda unificada.
- Contratos de escritura del calendario (`move_event`, `resize_event`) soportan ya `source=booking` con permisos del modulo.

## 2026-06-24 - Providers modulares y preview limpia en calendario
- Regla de integracion para `calendar.providers`:
  - el `href` del evento debe priorizar rutas de preview del calendario cuando exista una vista rapida limpia;
  - no conviene abrir formularios de edicion o expedientes completos como comportamiento primario del click en la agenda comun.
- Casos ya migrados:
  - `docuinmo` usa `router.php?view=calendario&action=preview_docuinmo_item&id=...`
  - `clientes_peludos` usa `router.php?view=calendario&action=preview_clientes_peludos_event&id=...`
- Criterio visual:
  - la preview debe resumir KPI/contexto del modulo y dejar `Abrir perfil completo` como CTA secundaria.

## 2026-04-30 - Mounts `layout.widgets` y defaults de composicion
- Se amplía contrato de `layout.widgets` para defaults de ancho visual:
  - `defaults.span`
  - `defaults.span_desktop`
  - `defaults.span_tablet`
  - `defaults.span_mobile`
- `booking` añade mount `layout.widgets` (`booking_client_widget`) en `scope=client_profile` con spans recomendados.
- Regla de integracion modular: widgets de modulo para constructor deben declarar `scope` y spans para comportamiento predecible en desktop/tablet/mobile.

## 2026-05-04 - Nuevo modulo `escuela_natacion` (maqueta inicial)
- Se crea modulo externo `escuela_natacion` con manifiesto y vistas iniciales.
- Vistas de menu activas:
  - `natacion_alumnos`
  - `natacion_pool_tetris`
  - `natacion_lista_espera`
  - `natacion_finanzas`
- `natacion_dashboard` queda fuera del menu del modulo por decision funcional:
  - los widgets del dominio natacion se publicaran en el dashboard core via mounts.
- Regla tecnica de integracion definida para este modulo:
  - profesores = `users` core (grupo profesor),
  - pagador = `clients` core,
  - agenda del `Pool Tetris` sobre calendario core global (sin calendario paralelo).

## 2026-05-05 - Nuevo modulo landing_builder (MVP)
- Se incorpora modulo externo para captacion con landings publicas y CTA conectado a CRM.
- Capacidades incluidas en esta fase:
  - gestion multi-landing desde landing_builder_panel,
  - variables de plantilla (logo/hero/cta/footer),
  - endpoint publico modular landing_public (alias sugerido landing),
  - persistencia de capturas en tabla propia + alta/actualizacion de prospects.
- Alcance explicitamente fuera de esta fase:
  - reemplazo de index.php por landing,
  - constructor visual drag/drop,
  - biblioteca multimedia integrada en selector nativo.

## 2026-05-05 - landing_builder (estado consolidado MVP)

## 2026-05-29 - `work_reports` (planificador diario geoespacial)
- El modulo `work_reports` consolida un flujo dual:
  - planificacion operativa en mapa (`work_reports_planner`),
  - ejecucion documental por parte (`work_reports_create` / `work_reports_list`).
- Contrato funcional activo:
  - plan por fecha en `work_route_plans`,
  - destinos en `work_route_plan_points` con prioridad, tecnico, cliente y estado,
  - context menu sobre mapa/punto (CorePines) para alta, edicion, navegacion externa y QR,
  - selector de plantilla activa en `work_reports_create`,
  - estructura de campo enriquecida en `work_report_templates.structure_json` con:
    - `key`,
    - `placeholder`,
    - `help`,
    - `depends_on` para dependencias simples sobre checks,
  - plantillas SAT de arranque sembradas en instalacion:
    - mantenimiento preventivo/correctivo,
    - soporte tecnico en cliente,
    - montaje e instalacion,
    - diagnostico y presupuesto,
    - puesta en marcha y formacion basica.
- Integraciones core consumidas:
  - `core.geo.leaflet` (mapa, marcadores, rutas),
  - `core.qr` (QR por ruta y por destino).
- Persistencia de estilo de marcador:
  - `marker_icon`,
  - `marker_color`.
- Regla de contrato:
  - toda llamada operativa via `router.php?view=work_reports_*&action=...`.
  - no publicar endpoints directos de `modules/work_reports/*` como contrato externo.

## 2026-05-29 - `store_builder` (storefront SPA + checkout Payments Core)
- El modulo `store_builder` pasa de landing basica a storefront operativo:
  - catalogo con modal CRUD,
  - plantilla comercial de arranque,
  - editor visual GrapesJS.
- Contrato de espejo editor/publico:
  - plantilla base unica en `modules/store_builder/lib/default_template.php`.
  - `editor.php` y `public/store.php` comparten base (mismo origen visual).
- Storefront publico:
  - alias canonico `router.php?public_alias=tienda`,
  - navegacion SPA por categorias con Alpine (sin recarga),
  - modal de producto, carrito lateral, checkout inline.
- Pagos:
  - checkout real conectado a `Payments Core` con:
    - `app_payments()->createOrder(...)`
    - `app_payments()->createCheckoutForOrder(...)`
  - retorno con `payment=success|cancel` y UX de confirmacion/cancelacion en la misma tienda.
- Estado funcional actual:
  - modulo externo operativo con gestion multi-landing en landing_builder_panel.
  - landing publica operativa por URL directa del modulo:
    - /modules/landing_builder/public/landing.php?slug=<slug>.
  - soporte de alias publico landing preparado, pero depende de que exista registro habilitado en public_route_aliases.
- Captacion CTA (decisión vigente):
  - persistencia de negocio SOLO en core prospects (sin dependencia operativa de tabla de leads del modulo).
  - matching por mail y fallback por phone.
  - source normalizado a landing:<slug> para trazabilidad.
- Nota operativa:
  - si el alias bonito (/landing?...) no está disponible en el entorno, el flujo comercial no se bloquea porque la URL directa del módulo ya funciona.

## 2026-05-10 - HORECA multi-carta y public endpoint estable
- `horeca` evoluciona de carta unica a multi-carta:
  - gestion de varias cartas por slug,
  - seleccion de carta activa,
  - alta/baja de cartas desde panel.
- Se amplian acciones modulares:
  - `save_menu`
  - `delete_menu`
  - y acciones existentes de categorias/platos/configuracion pasan a operar por `menu_id`.
- Carta publica (`public/menu.php`) queda orientada a mobile con:
  - carga por `?carta=<slug>`,
  - header visual configurable por carta (color, imagen de fondo, tema SVG),
  - CTA de compartir y WhatsApp por carta.
- Se mantiene contrato de exposicion publica via alias del endpoint declarado en manifest, sin requerir URL bonita hardcodeada.

## 2026-05-10 - Politica de sincronizacion de alias en despliegue
- Se formaliza que los cambios de `public_endpoints` en manifiestos requieren sincronizacion runtime por tenant.
- La sincronizacion queda automatizada en CLI post-migracion (`bin/sync_module_registry.php`) y no depende del paso manual en admin.

## Actualizacion 2026-05-22 (store de extensiones como servicio externo)
- Se incorpora backend de Store (`docker/module_store`) como servicio de plataforma, no como modulo de tenant.
- Capacidades funcionales del servicio:
  - catalogo publico filtrable por tipo (`plugin|theme`),
  - registro/login de publishers,
  - envio de artefactos ZIP con metadata comercial,
  - cola manual de aprobacion/rechazo por admin,
  - publicacion en catalogo con autoria visible.
- Regla modular vigente:
  - el core solo consume catalogo y paquetes firmados; la logica de cada modulo sigue viviendo fuera del core.

## Actualización 2026-09-29 - Módulos publicados para todos los tenants
- La sesión Módulos enumera los manifiestos disponibles en la imagen y permite
  instalar cualquiera de los publicados, tanto en desarrollo como producción.
- No hay compra, checkout ni autorización remota para módulos oficiales.
- Los datos de entitlement históricos se conservan para compatibilidad, pero
  no alteran disponibilidad ni lifecycle del módulo publicado.

## Actualizacion 2026-05-27 - Modulo externo `contracts` (legal + firma)
- `modules/contracts` queda consolidado como modulo externo de ciclo legal completo:
  - creacion/edicion de contrato,
  - asistencia IA contextual (`Mejorar`, `Disenar Pro`, `Asistente`),
  - vista previa de documento en plantilla estandar,
  - firma externa por enlace tokenizado,
  - registro de PDF firmado en Medios core.
- Integracion obligatoria con stack core:
  - editor por bloques via `EditorJS` (`content_json`),
  - split pane local offline con `Split.js` + wrapper `core-split`,
  - firma local offline con `assets/vendor/signature_pad/signature_pad.umd.min.js`.
- Contrato de seguridad del flujo de firma:
  - limite por token/IP (rate-limit),
  - bloqueo por intentos fallidos,
  - expiracion de token configurable,
  - auditoria de eventos de firma.

## Actualizacion 2026-06-04 - Modulo externo `real_estate` (iteracion 1 operativa)
- `modules/real_estate` deja de ser solo una cartera basica y pasa a una primera capa operativa para agencia:
  - stock filtrable con toolbar/paneles/columnas/footer alineados al patron core,
  - ficha de inmueble ampliada con datos comerciales y geolocalizacion,
  - vista staff `Mapa de Inmuebles` con Leaflet,
  - portal publico con ficha individual por `slug`.
- Datos nuevos incorporados al modulo:
  - `slug`,
  - `visibility_state`,
  - `postal_code`, `province`, `neighborhood`, `zone_label`,
  - `latitude`, `longitude`,
  - `agent_user_id`,
  - `year_built`, `floor_label`, `energy_rating`,
  - `has_elevator`, `has_terrace`, `has_parking`, `has_storage_room`,
  - `is_exclusive`,
  - `captured_at`.
- Regla de compatibilidad aplicada:
  - el modulo autoasegura su schema al abrir vistas/acciones principales para no romper instalaciones previas que aun no hayan sincronizado SQL.
- Capacidades core consumidas en esta iteracion:
  - `core.geo.leaflet` para mapa staff y ubicacion de ficha,
  - `core.filepond` para carga masiva de fotos en galeria staff,
  - toolbar/filtros/footer del patron core de tablas,
  - runtime HTMX global con contrato `data-action-feedback`.
- Siguiente iteracion recomendada del modulo:
  1) zonas objetivo dibujables en mapa,
  2) demandas/matching comprador-inquilino,
  3) visitas/ofertas/reservas.

## Actualizacion 2026-06-07 - Familia `erp_logistica_*` (iteracion 1 base)
- Estado anterior:
  - `erp_logistica_catalogo`, `erp_logistica_ventas` y `erp_logistica_almacenes` estaban en placeholder visual y placeholder de acciones.
- Estado nuevo:
  - `catalogo` ya permite alta rapida de producto y listado real.
  - `ventas` ya permite crear pedido minimo enlazando `clients` y `erp_products`.
  - `almacenes` ya permite crear almacen y aplicar ajustes de stock.
- Librerias nuevas por modulo:
  - `modules/erp_logistica_catalogo/lib.php`
  - `modules/erp_logistica_ventas/lib.php`
  - `modules/erp_logistica_almacenes/lib.php`
- Entidades ERP compartidas operativas:
  - `erp_products` como maestro de producto,
  - `erp_sales_orders` y `erp_sales_order_lines` como circuito minimo de ventas,
  - `erp_warehouses`, `erp_stock_balances`, `erp_stock_movements` como base de stock.
- Criterio arquitectonico vigente:
  - `envios` y `pos` no deben crear modelos paralelos; deben consumir estas mismas entidades en iteraciones siguientes.

## Actualizacion 2026-06-07 - `erp_logistica_catalogo` (maestros iniciales)
- `erp_logistica_catalogo` ya no se limita a `Productos`.
- Vistas operativas en esta fase:
  - `Productos`
  - `Categorias`
  - `Marcas`
  - `Tipos`
- Patron UX aplicado en las cuatro:
  - entrada por listado,
  - alta inline via `open_create`,
  - toolbar/filtros/columnas/footer del patron core.
- Entidades de catalogo activas:
  - `erp_products`
  - `erp_product_categories`
  - `erp_product_brands`
  - `erp_product_types`
- Integracion vigente:
  - `Productos` consume maestros reales de categoria, marca y tipo.
  - `Ventas`, `Almacenes`, `Envios` y `POS` siguen compartiendo `erp_products` como maestro unico.
- Pendiente dentro de `catalogo`:
  - `Packs`

## Actualizacion 2026-06-07 - `erp_logistica_catalogo` (atributos, etiquetas, precios)
- Vistas operativas añadidas:
  - `Atributos`
  - `Etiquetas`
  - `Gestion Precios`
- Entidades nuevas:
  - `erp_product_attributes`
  - `erp_product_tags`
  - `erp_product_prices`
- Regla funcional vigente:
  - `Productos` sigue guardando el PVP base.
  - `Gestion Precios` añade capas comerciales adicionales por producto:
    - tramo
    - promo
    - canal
- Estado del modulo tras esta iteracion:
  - `Productos`, `Categorias`, `Marcas`, `Tipos`, `Atributos`, `Etiquetas` y `Gestion Precios` ya no son placeholder.

## Actualizacion 2026-06-07 - `erp_logistica_catalogo` (packs)
- Vista operativa añadida:
  - `Packs`
- Entidades nuevas:
  - `erp_product_packs`
  - `erp_product_pack_items`
- Regla de modelado:
  - un pack es un `erp_product` de tipo `pack`.
  - la composicion se guarda en tablas hijas, no en un modulo aislado.
- Estado del modulo tras esta iteracion:
  - `Productos`
  - `Packs`
  - `Gestion Precios`
  - `Atributos`
  - `Categorias`
  - `Marcas`
  - `Tipos`
  - `Etiquetas`
  ya no son placeholder.

## Actualizacion 2026-06-07 - `erp_logistica_almacenes` (flujo operativo)
- Vistas operativas añadidas:
  - `Movimientos`
  - `Entradas`
  - `Salidas`
  - `Transferencias`
- Entidad nueva:
  - `erp_stock_transfers`
- Estado funcional:
  - `Stock` sigue como cartera de saldos.
  - `Movimientos` centraliza la trazabilidad fisica.
  - `Entradas` y `Salidas` operan sobre stock real.
  - `Transferencias` enlazan almacenes sin duplicar producto ni saldo.
- Reglas de negocio vigentes:
  - una salida no puede dejar saldo negativo.
  - una transferencia crea salida en origen y entrada en destino.

## Actualizacion 2026-06-07 - `erp_logistica_almacenes` (inventario interno)
- Vistas operativas añadidas:
  - `Inventario`
  - `Ubicaciones`
  - `Reubicaciones`
- Entidades nuevas:
  - `erp_warehouse_locations`
  - `erp_stock_relocations`
- Estado funcional:
  - `Inventario` usa el saldo existente como hoja de conteo y genera ajustes reales.
  - `Ubicaciones` organiza el interior del almacen por codigos/zonas.
  - `Reubicaciones` registra cambios internos entre ubicaciones del mismo almacen.
- Alcance de esta fase:
  - el saldo oficial sigue siendo por `almacen + producto`.
  - las reubicaciones añaden trazabilidad interna, no un segundo balance paralelo por ubicacion.

## Actualizacion 2026-06-07 - `erp_logistica_ventas` (devoluciones + fidelizacion)
- Vistas operativas añadidas:
  - `Devoluciones`
  - `Fidelizacion`
- Entidades nuevas:
  - `erp_sales_returns`
  - `erp_sales_return_lines`
  - `erp_customer_loyalty_accounts`
  - `erp_customer_loyalty_movements`
- Estado funcional:
  - `Devoluciones` ya usa pedidos existentes como origen del retorno.
  - el modulo de ventas ya consume `Almacenes` de forma real para registrar retornos fisicos.
  - `Fidelizacion` mantiene saldo por cliente y timeline de movimientos con alta inline.
- Reglas de negocio vigentes:
  - una devolucion no puede superar la cantidad todavia devolvible de la linea.
  - si la devolucion entra como `Recibida` o `Resuelta`, el stock vuelve al almacen seleccionado con `return_in`.
  - el saldo de fidelizacion se mantiene por cliente y se ajusta mediante movimientos trazables.

## Actualizacion 2026-06-07 - `erp_logistica_ventas` (multilinea + reservas)
- Estado funcional ampliado:
  - `Pedidos de Venta` ya crea varias lineas por pedido.
  - el pedido puede reservar stock sobre un almacen concreto cuando nace como `Confirmado` o `Preparado`.
  - `Devoluciones` ya trabaja por linea concreta del pedido.
- Entidades / campos nuevos:
  - `erp_sales_order_reservations`
  - `erp_sales_orders.warehouse_id`
  - `erp_sales_order_lines.reserved_quantity`
  - `erp_sales_order_lines.shipped_quantity`
  - `erp_sales_order_lines.returned_quantity`
- Reglas de negocio vigentes:
  - la disponibilidad logistica deja de ser solo saldo bruto y pasa a considerar reservas activas.
  - `Envios` no puede ignorar reservas de otros pedidos.
  - al expedir un pedido reservado, la reserva se consume y el movimiento fisico sigue registrandose en almacenes.

## Actualizacion 2026-06-07 - `erp_logistica_pos` + `erp_logistica_envios/trazabilidad`
- `TPV` y `Kiosko`:
  - pasan a alta multilinea.
  - exigen almacen para que la venta confirmada no quede desligada de la logistica.
  - siguen reutilizando `erp_sales_orders` y no crean modelo paralelo.
- `Trazabilidad`:
  - se normaliza al patron de vistas tabla del ERP.
  - añade filtros por estado, almacen y transportista.
  - mantiene lectura pura, sin crear una segunda logica de expedicion distinta a `Procesar Envios`.

## Actualizacion 2026-06-07 - `erp_logistica_ventas` (fidelizacion automatica)
- Estado funcional ampliado:
  - `Fidelizacion` sigue permitiendo ajustes manuales.
  - ademas, ventas y devoluciones ya alimentan saldo automáticamente.
- Reglas vigentes:
  - un pedido creado directamente en estado operativo (`confirmed`, `prepared`, `shipped`, `delivered`) genera `purchase_bonus`.
  - una devolucion que ya entra en estado `received` o `resolved` genera `return_penalty`.
  - el calculo actual es simple y explicable:
    - `floor(importe / 10)` puntos.
  - no se duplica un movimiento automatico si ya existe otro del mismo tipo para ese `order_id` o `return_id`.

## Actualizacion 2026-06-07 - `erp_logistica_envios` (expedicion parcial por lineas)
- Estado funcional ampliado:
  - `Procesar Envios` deja de asumir `1 pedido = 1 expedicion`.
  - un mismo pedido puede salir en varias expediciones parciales.
  - la alta inline ya se hace en dos pasos suaves:
    - elegir pedido,
    - cargar lineas pendientes y marcar solo lo que sale ahora.
- Ajustes de modelo y reglas:
  - `erp_shipments.order_id` deja de ser unico.
  - cada linea expedida incrementa `shipped_quantity` solo por la cantidad realmente salida.
  - la reserva se consume por linea y por cantidad, no de golpe sobre todo el pedido.
  - mientras queden unidades pendientes, el pedido sigue apareciendo en la cola de envios.
  - cuando todas las lineas quedan expedidas, el pedido pasa a circuito final `shipped|delivered` segun el estado de la expedicion.

## Actualizacion 2026-06-08 - `erp_logistica_ventas` (detalle y edicion inline de pedido)
- Estado funcional ampliado:
  - `Pedidos de Venta` ya no es solo listado + alta.
  - cada pedido se puede abrir en una ficha inline desde la tabla.
- La ficha operativa muestra:
  - lineas del pedido,
  - cantidades pedidas, reservadas, expedidas, pendientes y devueltas,
  - expediciones enlazadas,
  - devoluciones enlazadas.
- Gestion inline:
  - permite actualizar `status`, `notes` y `warehouse_id` sin salir del shell.
  - protege cambios de almacen cuando ya hay reservas activas o expediciones registradas.
  - impide marcar `delivered` si el pedido aun tiene unidades pendientes de expedicion.

## Actualizacion 2026-06-08 - `erp_logistica_envios` (ficha inline de expedicion)
- Estado funcional ampliado:
  - `Trazabilidad` deja de ser solo lectura.
  - cada expedicion se puede abrir en una ficha inline desde la tabla.
- La ficha muestra:
  - lineas expedidas,
  - pedido origen,
  - cliente,
  - almacen,
  - tracking,
  - garantias asociadas.
- Gestion inline:
  - permite actualizar `status`, `carrier`, `tracking_code` y `notes`.
  - sincroniza el estado del pedido origen en funcion del estado logistico de la expedicion.

## Actualizacion 2026-06-08 - `erp_logistica_ventas` (ficha inline de devolucion)
- Estado funcional ampliado:
  - `Devoluciones` ya no es solo alta + tabla.
  - cada devolución se puede abrir en una ficha inline desde la tabla.
- La ficha muestra:
  - líneas devueltas,
  - pedido origen,
  - expediciones del pedido relacionadas,
  - almacén de retorno,
  - motivo y estado.
- Gestión inline segura:
  - permite actualizar `status`, `reason_code`, `warehouse_id` y `notes`.
  - si la devolución pasa de `requested` a `received/resolved`, reinyecta stock y aplica fidelización automática si todavía no existía.
  - no permite reabrir una devolución `rejected`.
  - no permite revertir una devolución que ya reingresó stock.

## Actualizacion 2026-06-08 - Familia `erp_logistica_*` (dashboard transversal)
- `erp_logistica_ventas` incorpora una nueva vista de entrada: `ERP Dashboard`.
- Se publica como vista real `erp_log_dashboard` con acceso desde sidebar, no como placeholder ni landing aislada.
- La vista se comporta como hub operativo de la familia `erp_*` y cruza:
  - catálogo,
  - stock,
  - pedidos,
  - envíos,
  - devoluciones,
  - fidelización.
- El dashboard muestra:
  - KPIs operativos globales,
  - tendencia de pedidos de los últimos 7 días,
  - presión por almacén (`stock vs reservas activas`),
  - top productos por rotación,
  - foco operativo con alertas accionables,
  - actividad reciente cruzada del ERP.
- Los CTA mantienen contrato SPA/HTMX y enlazan a fichas inline ya existentes (`pedido`, `expedición`, `devolución`).

## Actualizacion 2026-06-08 - Familia `erp_logistica_*` (control de integridad ERP)
- `ERP Dashboard` incorpora una capa nueva de madurez operativa:
  - chequeo visible de salud transaccional,
  - listado de incidencias críticas y avisos,
  - acción manual `Ejecutar control ERP`.
- El control recalcula y sincroniza métricas derivadas sobre líneas:
  - `reserved_quantity`,
  - `shipped_quantity`,
  - `returned_quantity`.
- También aplica correcciones conservadoras:
  - libera reservas activas en pedidos cancelados o ya completamente expedidos,
  - avanza a `shipped` pedidos `confirmed/prepared` que ya quedaron totalmente expedidos.
- El dashboard deja visibles incoherencias que requieren criterio humano, por ejemplo:
  - cantidades incompatibles,
  - pedidos `delivered` con unidades pendientes,
  - reservas envejecidas,
  - expediciones con timestamps incompletos.

## Actualizacion 2026-06-08 - Familia `erp_logistica_*` (stock por ubicación y picking)
- `erp_logistica_almacenes` incorpora desglose físico de stock por ubicación con la nueva capa `erp_location_stock_balances`.
- `Ubicaciones` pasa a cubrir dos usos:
  - alta de ubicación,
  - `putaway` o ubicación de stock existente desde saldo sin ubicar.
- `Entradas` ya permite opcionalmente recibir y ubicar en el mismo paso.
- `Reubicaciones` deja de ser solo bitácora y pasa a mover saldo real entre ubicación origen y destino.
- `erp_logistica_envios` incorpora picking por línea:
  - en `Procesar envíos` cada línea pendiente puede elegir `origen picking`,
  - la expedición consume saldo de la ubicación elegida,
  - `Trazabilidad` muestra ya la ubicación origen usada en cada línea expedida.
- El saldo global del almacén sigue siendo el master operativo y el saldo por ubicación actúa como desglose compatible, no como modelo paralelo.

## Actualizacion 2026-06-07 - Familia `erp_logistica_*` (iteracion 2 envios + pos)
- `erp_logistica_envios` deja de ser placeholder:
  - `Procesar Envios` crea expediciones reales desde pedidos `confirmed/prepared`.
  - al crear expedicion:
    - valida stock por almacen,
    - genera `shipment_number`,
    - registra lineas de expedicion,
    - descuenta stock via `erp_stock_movements`,
    - sincroniza estado del pedido (`prepared|shipped|delivered`).
  - `Trazabilidad` ya lista expediciones reales.
  - `Garantias` ya registra casos postventa enlazados a pedido y opcionalmente a expedicion.
- `erp_logistica_pos` deja de ser placeholder:
  - `TPV` crea ventas rapidas reutilizando `erp_sales_orders`.
  - `Kiosko` crea pedidos asistidos sobre el mismo circuito, sin modelo paralelo.
  - ambas vistas usan la misma accion y helper de venta, diferenciando canal en notas (`[TPV]` / `[KIOSKO]`).
- Helpers compartidos ampliados:
  - `erp_logistica_ventas/lib.php`
    - `erp_sales_fetch_order_options`
    - `erp_sales_fetch_order_detail`
    - `erp_sales_create_order`
    - `erp_sales_update_order_status`
  - `erp_logistica_almacenes/lib.php`
    - `erp_warehouse_get_balance`
    - `erp_warehouse_register_movement`

## Actualizacion 2026-06-12 - Familia `erp_logistica_*` (estado operativo consolidado)
- La familia ya no debe tratarse como placeholders:
  - `erp_logistica_catalogo`:
    - `Productos`
    - `Categorias`
    - `Marcas`
    - `Tipos`
    - `Atributos`
    - `Etiquetas`
    - `Gestion Precios`
    - `Packs`
  - `erp_logistica_ventas`:
    - `Pedidos de Venta`
    - `Devoluciones`
    - `Fidelizacion`
    - `ERP Dashboard`
  - `erp_logistica_almacenes`:
    - `Stock`
    - `Movimientos`
    - `Entradas`
    - `Salidas`
    - `Transferencias`
    - `Inventario`
    - `Ubicaciones`
    - `Reubicaciones`
  - `erp_logistica_envios`:
    - `Procesar Envios`
    - `Trazabilidad`
    - `Garantias`
  - `erp_logistica_pos`:
    - `TPV`
    - `Kiosko`
- Regla funcional:
  - aunque se mantengan separados por modulo, deben pensarse como un unico sistema ERP compartiendo modelo de datos, estado y trazabilidad.

## Actualizacion 2026-06-14 - Familia `erp_logistica_*` (hooks CRM oficiales)
- `erp_logistica_ventas` deja de vivir solo en sus vistas propias y publica hooks reales en las fichas oficiales del CRM:
  - `client.profile.panels`
  - `prospect.profile.panels`
- Integracion resultante:
  - en `Clientes` aparece una pestaña `ERP Logistica` dentro de la ficha 360;
  - en `Prospectos` aparece un panel ERP contextual al final de la ficha, reutilizando `converted_client_id` cuando el prospecto ya fue convertido.
- El hook de cliente resume:
  - total de pedidos,
  - importe acumulado,
  - pedidos abiertos,
  - expediciones activas,
  - devoluciones abiertas,
  - saldo de fidelizacion,
  - ultimos pedidos y devoluciones.
- El hook de prospecto no crea operativa paralela:
  - si no hay cliente convertido, informa que todavia no existe contexto ERP;
  - si ya existe cliente convertido, reutiliza el mismo resumen ERP del cliente relacionado.
- Regla de diseno:
  - los hooks ERP en CRM deben ser `contexto + acceso rapido`, no sustituir las vistas profundas del ERP.
- Cierre contextual actual:
  - `erp_log_ventas_pedidos`
  - `erp_log_ventas_devoluciones`
  - `erp_log_ventas_fidelizacion`
  aceptan `client_id` por query y pueden abrirse ya filtradas desde la propia ficha CRM.
- Extensión logística del mismo contrato:
  - `erp_log_env_procesar`
  - `erp_log_env_trazabilidad`
  aceptan `client_id` por query y pueden abrirse ya filtradas desde la pestaña `ERP Logistica` del cliente.
- Extensión postventa del mismo contrato:
  - `erp_log_env_garantias`
  acepta `client_id` por query y puede abrirse ya filtrada desde la misma pestaña del cliente.
- Regla de consistencia:
  - si se intenta abrir un pedido listo para envío o una expedición fuera del `client_id` contextual, la vista debe descartar ese detalle y mantener el contexto del cliente activo.
  - en `Garantias`, el alta inline debe ofrecer solo pedidos/expediciones del cliente contextual cuando la vista entra con `client_id`.

## Actualizacion 2026-06-12 - Ciclo de vida modular global por dependencias
- `GestorModulos` ya aplica cascada general a cualquier modulo externo con `depends_on`:
  - `instalar`: instala requeridos,
  - `activar`: reactiva dependencias instaladas pero deshabilitadas,
  - `desactivar`: baja hijos y dependencias sin consumidores activos,
  - `desinstalar`: arrastra hijos y dependencias huerfanas.
- La comparacion de dependencias se normaliza por slug para evitar falsos bloqueos.

## Actualizacion 2026-06-12 - Endurecimiento de `uninstall.sql` en modulos externos
- Se corrigen huecos reales de schema en:
  - `fichador`
  - `taller_reparaciones`
  - `proveedores` (SQLite)
  - `sistema_seguimientos` (MySQL/SQLite)
- Regla documental vigente:
  - cualquier modulo externo con `depends_on` debe dejar su `uninstall.sql` alineado con lo que crea su `install.sql`,
  - si el modulo crea tablas adicionales via ensure-schema runtime, esas tablas tambien deben contemplarse en desinstalacion.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 1 base)
- Se crea el nuevo modulo externo `hospitality_ops` como mini PMS / gestion hotelera ligera para alojamientos pequenos y multi-sitio.
- Alcance operativo de esta primera iteracion:
  - propiedades/sedes,
  - unidades/habitaciones,
  - estancias manuales,
  - planner/calendario base,
  - llegadas y salidas,
  - bloqueos por mantenimiento o uso interno.
- Vistas internas activas:
  - `hospitality_ops_dashboard`
  - `hospitality_ops_estancias`
  - `hospitality_ops_calendario`
  - `hospitality_ops_llegadas_salidas`
  - `hospitality_ops_habitaciones`
  - `hospitality_ops_bloqueos`
- Contrato tecnico aplicado:
  - `manifest.json` portable sin tocar core,
  - `install.sql` y `uninstall.sql` por MySQL/SQLite,
  - helper comun `modules/hospitality_ops/lib.php`,
  - mount `sidebar.main` para abrir el modulo desde shell staff.
- Regla de arquitectura vigente:
  - la reserva/estancia no absorbe toda la logica del dominio;
  - el modulo nace preparado para una futura capa separada de accesos/domotica (`TTLock` u otros) sin acoplarla todavia a la V1.
- Siguiente iteracion natural:
  1) formularios de edicion inline reales para propiedades, unidades, estancias y bloqueos,
  2) calendario FullCalendar/resource timeline sobre el feed ya expuesto,
  3) limpieza operativa y primera capa de accesos.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 2 operativa)
- `hospitality_ops` deja de estar en modo scaffold y ya soporta una operativa staff mas real:
  - `open_create` y `open_edit` en propiedades, unidades, estancias y bloqueos,
  - planner FullCalendar sobre feed propio,
  - prefill de fechas al crear estancia desde calendario,
  - nueva vista `hospitality_ops_limpieza`.
- `Limpieza` se apoya de momento en el estado de unidad y en las salidas del dia:
  - no hay tabla propia de housekeeping todavia,
  - la cola se deriva desde `res_units.clean_status` + reservas con `checkout_date` del dia.
- Decision de arquitectura vigente:
  - la capa de limpieza sigue siendo ligera y operativa,
  - antes de crear tablas nuevas de housekeeping conviene validar el flujo real del negocio en esta superficie.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 4 check-in/out y accesos base)
- `hospitality_ops` incorpora ya una cuarta pasada de operativa diaria:
  - check-in real desde `Estancias` y `Llegadas y salidas`,
  - check-out real desde `Estancias` y `Llegadas y salidas`,
  - dashboard con foco mas operativo,
  - primera base estructural para accesos/domotica futura.
- Comportamiento operativo ya fijado:
  - `check-in` mueve la estancia a `checked_in`, marca la unidad como `occupied` y limpia la necesidad de housekeeping inmediata,
  - `check-out` mueve la estancia a `checked_out`, deja la unidad en `pending_cleaning` y expira credenciales de acceso activas ligadas a la reserva.
- Base de accesos ya creada sin integrar aun proveedor:
  - `res_access_devices`
  - `res_access_credentials`
  - `res_access_logs`
- Decision de arquitectura vigente:
  - la capa de accesos nace desacoplada del proveedor;
  - `TTLock` u otro gateway debe enganchar despues sobre estas tablas, no redisenar de nuevo el dominio de reservas.
- Siguiente iteracion natural:
  1) vista operativa de accesos/PIN manual,
  2) emision manual de credenciales por estancia,
  3) adaptador real de proveedor (`TTLock`) y bitacora tecnica por dispositivo.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 5 accesos manuales staff)
- `hospitality_ops` ya expone una primera superficie funcional de accesos:
  - nueva vista `hospitality_ops_accesos`,
  - alta/edicion manual de dispositivos por unidad,
  - alta manual de credenciales por unidad o estancia,
  - revocacion/expiracion manual,
  - bitacora tecnica reciente visible para staff.
- Alcance funcional de esta iteracion:
  - registrar cerraduras o puntos de acceso aunque todavia no hablen con API externa,
  - emitir PIN/credencial manual con ventana de validez,
  - dejar trazabilidad minima para preparar sincronizacion futura.
- Decision de arquitectura vigente:
  - el flujo manual se considera la verdad inicial del dominio;
  - el adaptador `TTLock` debera sincronizar contra `res_access_devices`, `res_access_credentials` y `res_access_logs`, no crear tablas paralelas.
- Siguiente iteracion natural:
  1) payload especifico por proveedor,
  2) sincronizacion real con TTLock,
  3) eventos de auditoria mas ricos (apertura, fallo, revocacion remota, resincronizacion).

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 6 adaptador TTLock)
- `hospitality_ops` ya incorpora una primera integracion real con `TTLock`:
  - configuracion de credenciales API desde `Accesos`,
  - autenticacion y refresh de token sobre `core_settings`,
  - provision remota de PIN cuando la credencial usa proveedor `ttlock`,
  - revocacion remota de PIN,
  - sincronizacion manual de registros del lock por dispositivo.
- Reglas operativas de esta iteracion:
  - un dispositivo `TTLock` debe guardar `external_device_id` como `lockId` remoto;
  - la provision remota actual se limita a PINes (`manual_pin` o `smart_lock_pin`) con ventana de validez y gateway;
  - si TTLock falla, la credencial local queda trazada como `failed` para no perder la incidencia.
- Decision de arquitectura vigente:
  - se integra solo la capa minima defendible del proveedor;
  - todavia no se importan locks automaticamente ni se modelan webhooks/eventos push.
- Siguiente iteracion natural:
  1) descubrimiento o import de locks TTLock para mapearlos a unidades,
  2) auditoria mas rica de eventos remotos,
  3) politicas de resincronizacion y reintento.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 7 descubrimiento y mapeo TTLock)
- `hospitality_ops` ya resuelve la primera capa de onboarding de locks `TTLock`:
  - descubrimiento de locks remotos desde la cuenta configurada,
  - sugerencia automatica de unidad local por `lockAlias` / `lockName`,
  - import o remapeo directo del lock a `res_access_devices`.
- Reglas operativas ya fijadas:
  - `external_device_id` sigue siendo el `lockId` canonico remoto;
  - si el lock ya existia, el flujo lo remapea a la nueva unidad en vez de duplicarlo;
  - el import deja bitacora tecnica dedicada para distinguir alta remota inicial frente a simple update manual.
- Decision de arquitectura vigente:
  - el descubrimiento no pisa unidades automaticamente sin decision staff;
  - el mapeo asistido se mantiene server-side y explicito, sin heuristica destructiva.
- Siguiente iteracion natural:
  1) resincronizacion masiva de registros por lock o propiedad,
  2) conciliacion de credenciales remotas existentes,
  3) auditoria operativa mas rica para aperturas/fallos.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (hotfix instalacion MySQL)
- Se corrige un fallo real de activacion del modulo en MySQL.
- Causa raiz:
  - el seed inicial de `res_unit_types` en `install.mysql.sql` usaba una subconsulta derivada sin alias de columnas;
  - MySQL terminaba generando nombres de columna literales y chocaba con el duplicado `'2'`, rompiendo la instalacion con `SQLSTATE[42S21]`.
- Correccion aplicada:
  - se reemplaza el `INSERT ... SELECT * FROM (...)` por inserts idempotentes independientes por `code`.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 8 sync masiva y conciliacion TTLock)
- `hospitality_ops` ya incorpora una primera capa de operacion remota masiva sobre `TTLock`:
  - sync masiva de registros por dispositivos `ttlock` del contexto,
  - conciliacion de PINes remotos por lock hacia `res_access_credentials`.
- Alcance tecnico de esta pasada:
  - importa credenciales remotas faltantes como `smart_lock_pin`,
  - actualiza credenciales ya conocidas por `external_credential_id`,
  - deja traza diferenciada de sync masiva y conciliacion.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 9 access journey y mensajeria)
- `hospitality_ops` ya incorpora una primera capa de comunicacion operativa ligada al acceso:
  - nueva vista `hospitality_ops_comunicaciones`,
  - guia de acceso por unidad,
  - plantillas HTML/texto por evento,
  - envio manual por reserva usando SMTP del core.
- Variables ya previstas para plantillas:
  - `guest_name`,
  - `property_name`,
  - `unit_name`,
  - `door_code`,
  - `lockbox_code`,
  - `lockbox_location`,
  - `wifi_name`,
  - `wifi_password`,
  - `arrival_guide_url`,
  - `video_url`,
  - `access_instructions`,
  - `fallback_instructions`.
- Decision de arquitectura vigente:
  - el email no depende de que exista API remota;
  - si hay PIN/API, se inyecta;
  - si no, se resuelve desde guia manual/fallback de la unidad.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 10 automatizacion y preview)
- `hospitality_ops` ya incorpora la primera automatizacion util de mensajes:
  - `booking_confirmed` al crear estancia,
  - `checkin_ready` al completar check-in,
  - procesador manual de `pre_arrival_24h`.
- La vista `Comunicaciones` gana ademas preview rica:
  - asunto renderizado,
  - texto plano,
  - HTML renderizado.
- Regla operativa vigente:
  - no se reenvia un mismo evento si ya existe delivery `pending/sent` para esa reserva y evento.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 11 cron unificado)
- `hospitality_ops` ya queda integrado en el cron unificado del CRM:
  - `bin/cron_entry.php` carga el modulo si existe,
  - ejecuta `hos_run_scheduled_jobs($pdo, $now)`,
  - agrega el resultado bajo la clave `hospitality_ops`.
- Jobs batch actuales:
  - automatizacion de mensajes,
  - sync ligera TTLock opcional.
- Flags operativas actuales:
  - `HOSPITALITY_OPS_CRON_ENABLED=1`
  - `HOSPITALITY_OPS_MESSAGE_AUTOMATION_ENABLED=1`
  - `HOSPITALITY_OPS_TTLOCK_BULK_SYNC_ENABLED=0`
- Decision de arquitectura vigente:
  - no se crea cron paralelo;
  - la operacion batch del modulo queda unificada con automatizaciones, recordatorios y cola del CRM.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 12 auditoria TTLock)
- `hospitality_ops` ya incorpora una auditoria TTLock visible desde `Accesos`:
  - comparacion local/remoto por dispositivo,
  - resumen de ultimo sync y ultima conciliacion,
  - fallos recientes y descuadres de credenciales.
- Reglas operativas actuales:
  - la auditoria es bajo demanda;
  - no crea tabla nueva;
  - usa comparativa de credenciales activas y lectura remota puntual.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 13 remediacion guiada)
- `hospitality_ops` extiende la auditoria TTLock con acciones directas:
  - `Reparar`,
  - `Sync`,
  - `Conciliar`.
- La accion `Reparar` ejecuta sync + conciliacion + reauditoria y muestra sugerencias segun el descuadre restante.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 14 reparacion fina por credencial)
- `hospitality_ops` añade tambien correccion individual de credenciales `ttlock`:
  - vincular,
  - resincronizar,
  - cerrar como `expired` una referencia remota ya inexistente.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 15 trazabilidad y reenvio)
- `hospitality_ops` enlaza ya accesos y comunicaciones:
  - snapshot del acceso enviado por delivery,
  - deteccion de PIN desfasado,
  - reenvío fino reutilizando la plantilla original.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 16 autoaviso access_changed)
- `hospitality_ops` ya puede autoenviar `access_changed` tras una reparación:
  - solo para reservas abiertas,
  - solo si el último acceso enviado quedó desfasado,
  - solo dentro del umbral configurado hacia llegada o si ya están en `checked_in`.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 17 alertas visibles)
- `hospitality_ops` ya muestra alertas visibles cuando el acceso cambió y sigue pendiente de comunicar:
  - en `Operaciones`,
  - en `Llegadas y salidas`.

## Actualizacion 2026-06-16 - Modulo externo `hospitality_ops` (iteracion 18 drill-down por propiedad)
- `hospitality_ops` convierte `Operaciones` en una bandeja más accionable:
  - filtro por propiedad,
  - filtro por motivo de alerta,
  - KPIs agrupados por propiedad para incidencias de acceso cambiado.

## Actualizacion 2026-07-04 - Modulo externo `energia` (esquema autonomo)
- La instalación y actualización del módulo aplican sus cambios de esquema mediante `GestorModulos`; las pantallas no muestran instrucciones de migración.
- Se corrige la detección MariaDB/MySQL de columnas opcionales con `information_schema`.
- Se elimina de los textos, ayuda, documentación y nombre de migración internos la terminología del producto tomado inicialmente como referencia.

## Actualizacion 2026-06-23 - Modulo externo `escuela_natacion` (hardening install/uninstall MySQL)
- `escuela_natacion` corrige una rotura real de instalacion en MariaDB/MySQL:
  - `db/install.mysql.sql` tenia la sentencia final de `mod_swim_sandbox_excedentes` corrupta en encoding UTF-16/NUL bytes,
  - la activacion fallaba con `SQLSTATE[42000] / 1064` al llegar a esa tabla.
- Se alinea tambien el ciclo de desinstalacion:
  - `db/uninstall.mysql.sql` pasa a eliminar `mod_swim_sandbox_excedentes`, tabla auxiliar ya usada por el flujo de `cribado`.

## Actualizacion 2026-09-10 - La baja de un modulo honra `purge_data`
- `GestorModulos::desinstalarModulo($slug, $purgeData)` deja de limpiar los
  campos extensibles siempre. Ahora hay dos modos reales:
  - `purgeData = true`: `CustomFieldService::deleteDefinitionsOwnedByModule()`
    borra definiciones y valores, y retira las secciones de
    `custom_field_sections` que se quedan sin ningun campo. Antes ninguna rama
    borraba secciones, ni purgando.
  - `purgeData = false`: `CustomFieldService::deactivateDefinitionsOwnedByModule()`
    pone `is_active = 0` y marca `deactivated_by_uninstall = 1`. No borra ni una
    definicion ni un valor; los `id` se conservan, que es de donde cuelga
    `custom_field_values.field_id`.
- Reinstalar reactiva SOLO lo que marco la baja, via
  `CustomFieldService::reactivateDefinitionsOwnedByModule()` desde
  `sincronizarDefinicionesCamposPersonalizados()`. La regla de la fase 4 -el
  modulo crea, nunca actualiza, y no toca `is_active`- no se relaja: lo que
  apago una persona a mano no lleva la marca y no se reenciende. Cualquier
  escritura manual por `upsertDefinition()` borra la marca.
- Columna nueva: migracion `20260910_000205_add_custom_field_uninstall_deactivation`
  (MySQL y SQLite). El codigo la consulta por `definitionColumns()`, asi que una
  instalacion sin ella se comporta como antes.
- `custom_fields_cleaned` del resultado distingue los dos modos con `mode`
  (`purged` / `deactivated`) y cuenta `definitions_deleted` + `values_deleted` +
  `sections_deleted` o `definitions_deactivated`.
- La pantalla `views/modulos.php` expone la casilla «Eliminar sus datos»
  (marcada por defecto, con oculto `purge_data=0` delante para que desmarcarla
  llegue al servidor) y el `hx-confirm` describe los dos modos.
  `actions/modulos/uninstall.php` no cambia.

## Actualizacion 2026-09-10 - Capturas muertas por namespace en `GestorModulos`
- `src/Modulos/GestorModulos.php` declara `namespace App\Modulos;` y no importa
  `Throwable`. Trece `catch (Throwable $e)` sin barra resolvian a
  `App\Modulos\Throwable`, clase inexistente: no atrapaban nada, no revertian
  transaccion y no escribian log. Se reparan las trece.
- Regla nueva y verificable: `tests/namespaced_catch_resolution_test.php`
  recorre los `.php` con namespace declarado (fuera de `vendor/`, `node_modules/`
  y `PROMPTS/referencias/`) y falla si un `catch` captura un nombre que ni esta
  importado ni declarado en ese mismo namespace. Linea base a cero. Se ejecuta
  con `composer test:modulos:catch-resolution` y dentro de `composer guard:modulos`.
- Los bloques de permisos que abren transaccion condicional se cierran por
  `GestorModulos::cerrarTransaccionDePermisosFallida()`: revierten si la
  transaccion es suya y PROPAGAN si es del llamador, porque no pueden revertir
  trabajo ajeno y tragarse el fallo dejaria la transaccion del llamador sucia.
  Es la forma que ya aplicaba `copiarConfiguracionAccesoGrupo()`.
- `router.php` deja de concatenar `$e->getMessage()` en el `error` que se pinta
  al usuario para las acciones de modulos: el detalle va al log, la pantalla
  recibe un mensaje estable.
