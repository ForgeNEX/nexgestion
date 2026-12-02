2026-09-24 - `crm_gestion_obras` / permisos granulares: el alta de ausencias
usa `aus_create` (`obras_ausencias.crear`) y la actualización `aus_save`
(`obras_ausencias.editar`), ambos delegados a persistencia compartida. Los
controles de vista se filtran por permiso. Se corrige el contrato publicado del
módulo sin cambio de datos ni de core.

2026-09-24 - Módulos / permisos granulares: `sistema_seguimientos` mueve el
borrado de prospectos Kanban sin fase desde la vista de lectura al dispatcher
de `router.php`. El manifiesto y la matriz exponen `gpc_kanban.eliminar`; la
acción POST valida same-origin/sesión/acceso/permiso en el guard común y borra
prospectos y relaciones en transacción. La vista mantiene su payload y swap
HTMX. Siguiente corte: normalizar UIX de `views/campaigns.php`.

2026-09-23 - Medios / entrada global: `media` pasa a `menu:false` en el
manifiesto core. Un icono del topbar y de la cabecera móvil, visible con
`media.ver`, abre elFinder como modal CorePines sin sustituir la vista activa.
Spotlight usa la misma utilidad; `view=media`, host, conector y picker contextual
siguen disponibles para enlaces e integraciones existentes.

2026-09-13 - Shell / breadcrumb global: la casa fija vuelve siempre a
`admin.php?view=dashboard`, mientras `root_view` sigue describiendo la raíz de
cada módulo externo. La miga no replica los iconos de vistas o padres del
sidebar. Impacto: los módulos conservan navegación jerárquica sin acoplar su
catálogo visual al markup del shell.

2026-09-11 - Shell / sincronización de breadcrumb tras HTMX: corregida la
ubicación obsoleta al navegar entre fichas, por ejemplo Prospecto → Cliente.
`htmx:afterSwap` puede originarse en el nodo insertado aunque el destino real
sea `#main-content`; el runtime consulta ahora `event.detail.target` y conserva
`event.target` como fallback. La regresión reproduce ese evento y exige que la
miga cambie a `CRM / Clientes / Ficha de cliente`.

2026-09-11 - Clientes y Prospectos / fichas como vistas canónicas: se añaden
`cliente_ficha` y `prospecto_ficha` como vistas core `menu:false`, con permiso
`ver` propio y `parent_view` hacia sus listados. La migración `20260911_000206`
hereda de forma idempotente los permisos concedidos de `clientes.ver` y
`prospectos.ver` en MySQL y SQLite. `ProfileDetailRoutes` convierte únicamente
los GET históricos sin acción; los contratos de escritura no cambian. Listas,
pestañas y `crmOpenEntityDetail` navegan a la URL canónica con historial HTMX.
La miga se deriva ya sólo del manifiesto y muestra `CRM / Clientes / Ficha de
cliente` o su equivalente de Prospectos.

2026-09-11 - Shell / breadcrumb contextual en la topbar de escritorio: se
retiran de `core_workspace_context_nav.php` la marca NEXGestión y los menús
`CRM` / `Módulos` / `Acciones`, sustituidos por módulo + vista actual en un
desplegable compacto con una única acción `Subir a …`. Las vistas internas
amplían la ubicación declarando un `parent_view` autorizado en su manifiesto.
La relación superior
es determinista y autorizada por `GestorModulos::obtenerContextosNavegacionVistas()`;
incluye vistas `menu:false`, respeta permisos y nunca usa el historial como
jerarquía. `core-workspace-breadcrumb.js` actualiza la proyección tras swaps
HTMX y `popstate` con guard único. Las acciones rápidas y mounts
`topbar.actions` siguen en el panel lateral; `topbar.icons`, búsqueda y
utilidades permanecen a la derecha. No cambian respuestas, formularios ni el
drawer móvil. `topbar.module_menu` deja de tener
superficie de render en la topbar.

2026-09-08 - Módulos / Laboratorio deja de ser accesible en producción por
defecto: nuevo flag `LABS_ENABLED` (`config.php`, patrón idéntico a
`MODULE_STORE_ENABLED`, por defecto `0`) se exige además del permiso
`configuracion_modulos.abrir_laboratorio`/`invitar_laboratorio`/
`publicar_laboratorio` en `views/sidebar_menu.php`, `views/modulos.php`,
`labs_sso.php`, `labs_invite.php`, `views/partials/admin_settings_navigation.php`
y `router.php` (acceso a la vista `configuracion_modulos` y despacho de las
acciones `create_labs_invite`/`reissue_labs_invite`/`revoke_labs_invite`/
`create_labs_promotion_grant`). No se borró código ni el permiso de grupo: si
algún grupo ya tiene el permiso concedido, el flag lo bloquea igual
(fail-closed). `docker/tenant/.env.crm.example`, `docker/tenant/.env.crm` y el
provisionador `docker/ops/services/crm.py` fijan `LABS_ENABLED=0` y
`MODULE_STORE_ENABLED=0` (antes `1`) para que ni Laboratorio ni la Tienda de
apps externa salgan visibles en tenants de producción; ambas zonas de
desarrollo se activan explícitamente por entorno cuando estén listas. Impacto:
cualquier nuevo tenant o despliegue desde estos archivos nace sin Labs ni
Tienda visibles; activar cualquiera de las dos exige tocar el `.env` del
tenant, no el permiso de grupo.

2026-09-06 - Shell / el rail conmuta grupos y desaparecen los flyouts: pulsar un
icono del rail ya no navega ni abre un menu flotante; abre el menu de su grupo
en el panel contextual, con NAVEGACION y ACCIONES. Contratos afectados: el rail
no puede declarar `href`/`hx-get`, un grupo se declara solo en
`ClickupSidebarCatalog::CONTEXT_SECTION_GROUPS` con icono del catalogo existente
y orden, y las altas rapidas y sus permisos tienen dueno unico en
`src/UI/WorkspaceMenuCatalog.php`, compartido con la topbar. Desaparecen del
contrato la capa `is-flyout-open`, el ciclo `data-restore-flyout` /
`crm-sidebar-open-flyout` y `window.crmCloseSidebarFlyouts`; el grupo abierto
sobrevive al refresco en el `x-data` de `#sidebar-clickup-shell` respaldado por
`localStorage['sideshell_panel_group']`. Impacto: cualquier modulo o vista que
dependiera de abrir un flyout del rail debe usar el panel; los mounts
`topbar.actions` se renderizan ademas en el grupo de su modulo.

2026-08-17 - CorePines / AssignmentPicker con listas largas: el cierre global
por `scroll` distinguía únicamente el evento, no su origen, y cerraba el
selector al desplazar una lista larga dentro del propio panel. `assets/js/core-pines.js`
mantiene el cierre por scroll exterior/viewport, resize, Escape y clic exterior,
pero preserva el panel cuando el scroll nace dentro de
`.core-pines-assignment-picker__panel`. Impacto: Clientes, Prospectos, Tickets
y Tareas pueden usar catálogos largos en AssignmentPicker sin cierre falso; no
cambian endpoints, payloads, permisos, CSS ni consumidores de dominio.

2026-08-17 - UIX / AssignmentPicker en listado de Tareas: `views/tareas.php`
deja el popover local `task-labels-assign-popover` y reutiliza
`CorePines.openAssignmentPicker()` para alternar etiquetas por fila. Se
conservan `assign_label`/`unassign_label`, payloads, refresh HTMX, gestión del
catálogo en `task-labels-modal`, permisos implícitos y feedback de dominio. Los
nombres llegan al primitive como texto y el color se normaliza antes de estilo.
Impacto: los popovers de etiquetas/asignaciones de Tareas tampoco justifican
`openPopover()`; nuevas asignaciones contextuales deben pasar por
AssignmentPicker salvo excepción documentada.

2026-08-17 - UIX / smoke CoreStates validado: el usuario confirma que los
estados CoreStates en Prospectos y Clientes funcionan correctamente tras la
guarda opt-in. Impacto: la deuda manual de `empty`/`no_results` y columnas
ocultas en ambos consumidores piloto queda cerrada; el siguiente lote debe
elegir una familia repetible con consumidor real y no reabrir una auditoría
global de estados.

2026-08-17 - UIX / guarda CoreStates opt-in: se publica
`tools/refactor-audit/core-states-guard.php`, `composer guard:core-states` y
`tests/core_states_guard_test.php`. La guarda valida el contrato mínimo de
`views/partials/core_state.php` y sólo las superficies adoptadas
`prospectos-list` y `clientes-list`, rechazando regresiones de markup local de
`empty`/`no_results`/`error`. Impacto: nuevas adopciones de estados de bloque
deben registrarse explícitamente antes de entrar en la guarda; badges,
indicadores, loading, skeleton, progress y feedback HTMX global siguen fuera
hasta tener consumidor y contrato propios. No cambian vistas, rutas, consultas,
permisos, datos, fallback ni HTMX.

2026-08-16 - UIX / CoreStates segundo consumidor en Clientes: `views/partials/clientes/lista.php`
delega en `views/partials/core_state.php` el vacío inicial, el cero resultado
con filtros activos y el estado de columnas ocultas. Se conserva CoreList v1,
rutas, consultas, filtros, acciones, paginación, permisos, fallback y feedback
HTMX. Impacto: CoreStates ya tiene dos consumidores de bloque
(`Prospectos` y `Clientes`); el siguiente paso puede ser una guarda opt-in
limitada a `empty`/`no_results`/`error`, excluyendo badges, indicadores,
loading, skeleton y feedback global.

2026-08-16 - UIX / CoreStates runtime piloto en Prospectos: se publica
`views/partials/core_state.php` para estados de bloque con `data-core-state`,
región declarada, roles ARIA, `aria-live`, iconografía decorativa y tono Theme
V2. `views/prospectos.php` delega error operativo, cero resultados por filtros,
vacío inicial y estado de columnas ocultas sin cambiar rutas, consultas,
filtros, permisos, fallback ni feedback HTMX. Impacto: nuevas superficies con
`empty`/`no_results`/`error` debían evaluar `core_state.php` antes de crear
markup local; en ese momento la guarda global seguía pendiente hasta un segundo
consumidor real.

2026-08-16 - UIX / AssignmentPicker en listado de Tickets: `views/tickets.php`
deja el popover local `ticket-tags-popover` y reutiliza
`CorePines.openAssignmentPicker()` para alternar etiquetas por fila. Se
conservan `assign_tag`/`unassign_tag`, payloads, filtros CoreList, chips
visibles, CRUD del catálogo en su modal propio y feedback local. Impacto: los
popovers de etiquetas/asignaciones en Tickets quedan cubiertos por
AssignmentPicker; `openPopover()` sólo procede para un consumidor real que no
sea asignación.

2026-08-16 - UIX / AssignmentPicker en detalle de Tickets: `CorePines.openAssignmentPicker()` añade `closeOnToggle: false` y estado vacío declarado para alternar varias asignaciones sin cerrar el panel cuando el dominio lo necesita. `views/tickets_view.php` deja el popover local de etiquetas, conserva `assign_tag`/`unassign_tag`, payloads y feedback de error, y proyecta nombres de etiquetas como texto con colores normalizados. Impacto: los popovers de etiquetas/asignaciones no justifican `openPopover()` genérico si AssignmentPicker cubre el caso.

2026-08-16 - UIX / CorePines Copy to Clipboard: se publica
`CorePines.copyText()` como utilidad común para copiar texto con Clipboard API,
fallback `textarea`, feedback `CorePines.toast()` y retorno `Promise<boolean>`.
Impacto: nuevas superficies no deben llamar directamente
`navigator.clipboard.writeText()` ni crear fallbacks locales cuando puedan usar
CorePines. Primeros consumidores: Hover Card y `views/tickets_view.php`.
No cambian rutas, permisos, endpoints, payloads, datos, HTMX ni CSS.

2026-08-16 - UIX / adopcion para modulos externos: se publica
`.voktty/architecture/CONTRATO_UIX_MODULOS_EXTERNOS.md` y se actualiza
`modules/STACK_CORE_UI.md` para que cada modulo staff declare familias UIX como
`adopted`, `compatible`, `legacy` o `exception`. Impacto: los modulos deben
reutilizar CoreHero, CoreList, CoreForm/CoreAction, CoreSelect, CorePines,
CoreStates, Theme V2 y wrappers publicos antes de crear variantes locales,
pero conservan manifest, SQL, permisos, endpoints, payloads, textos, calculos y
motores especializados. No cambia runtime, vistas, rutas, datos, permisos, HTMX
ni CSS.

2026-08-16 - UIX / contrato CoreOverlayMenu: se publica
`.voktty/architecture/CONTRATO_CORE_OVERLAY_MENU.md` como frontera documental
para overlays ligeros, menus anclados y utilidades. Dropdown Menu, Popover
acotado y Copy to Clipboard quedan como candidatos CorePines; Command se separa
como primitive de shell/Spotlight, Banner como aviso persistente y Switch como
composicion sobre CoreChoice/native input salvo evidencia posterior. Impacto:
las nuevas superficies no deben crear listeners locales de portal, cierre, foco,
teclado o portapapeles cuando exista primitive aplicable; no se crea runtime,
partial, guarda, CSS, ruta, dato ni permiso.

2026-08-16 - UIX / contrato CoreStates: se publica
`.voktty/architecture/CONTRATO_CORE_STATES.md` como frontera documental para
empty, no_results, error, loading, skeleton, badge, indicator, progress y
feedback visual. CoreList conserva el empty tabular, el shell conserva el
feedback HTMX global y Theme V2 conserva acentos/componentes; el dominio
mantiene texto, filtros, severidad funcional, permisos, endpoints, fallback y
colores de catalogo cuando sean dato de negocio. Impacto: nuevas adopciones no
deben mezclar error con empty ni duplicar toasts HTMX; no se crea runtime,
partial, guarda, CSS, ruta, dato ni permiso.

2026-08-16 - UIX / contrato CoreKpiCard: se publica
`.voktty/architecture/CONTRATO_CORE_KPI_CARD.md` como frontera documental para
KPI/cards y dashboards mixtos. CoreDashboardGrid conserva layout, persistencia
y editor; CoreKpiCard define la estructura futura de tarjeta métrica sin
calcular datos ni inferir permisos. Impacto: nuevas métricas deben separar
label, valor, unidad, tono, ayuda, meta, tendencia, progreso y navegación, y no
usar GridStack como sustituto de una card ni colores físicos de dominio al
adoptar la primitive. No cambia runtime, vistas, rutas, datos, permisos, HTMX ni
CSS.

2026-08-16 - UIX / contrato CoreToolbar fuera de tabla: se publica
`.voktty/architecture/CONTRATO_CORE_TOOLBAR.md` como frontera documental para
barras de control no tabulares. CoreList conserva la toolbar estable de listas;
CoreHero conserva identidad/navegación/CTA; dashboards, agendas y calendarios
mantienen controles de dominio o proveedor hasta tener dos consumidores
equivalentes. Impacto: nuevas superficies no deben reutilizar
`core_table_toolbar.php` por apariencia ni mover filtros al hero. No cambia
runtime, vistas, rutas, datos, permisos, HTMX ni CSS.

2026-08-16 - UIX / contrato CoreHero: `views/partials/module_hero.php` queda
formalizado como cabecera contractual de superficie en
`.voktty/architecture/CONTRATO_CORE_HERO.md`. El contrato fija titulo,
descripcion, clave semantica, slot de acciones, embedding de Espacios y
supresion para widgets; el dominio conserva permisos, endpoints, payloads,
fallback e HTMX. Impacto: nuevas cabeceras staff deben reutilizar CoreHero y no
copiar markup local ni mover toolbar/filtros al hero. No cambia runtime, vistas,
rutas, datos, permisos ni CSS.

2026-08-16 - UIX / guarda CoreList columns por superficie: la auditoría
`core-list-guard.php` incorpora `--require-columns-surface=<id>` para exigir
que una superficie CoreList v2 concreta use `$coreListRowsMode = 'columns'` y
no entregue `$coreListRowsHtml` dentro de su bloque. Composer añade
`guard:core-list:columns-pilots` para Habitaciones (`hospitality-units`) y
Estancias (`hospitality-stays`). Impacto: la adopción declarativa de filas
queda bloqueada por surface id sin convertir listas legacy o sublistados del
mismo archivo en obligación global. No cambia runtime, vistas, rutas, datos,
permisos ni HTMX.

2026-08-16 - UIX framework / contrato marco de universalización: se publica
`.voktty/architecture/CONTRATO_UIX_FRAMEWORK.md` como fuente canónica para
ownership, reglas de adopción, antipatrones, ciclo de vida de primitives,
backlog de familias y criterios de salida. El plan activo de UIX queda ampliado
y enlazado desde arquitectura e índices. Impacto: las próximas superficies deben
decidir por capacidad (`reutilizar -> componer -> extraer -> crear`) y no por
migración estética de vista. No cambia runtime, datos, permisos, rutas ni HTMX.

2026-08-12 - Flutter/API / sesión persistida con PIN: la sesión local de cada destino queda protegida por un PIN numérico obligatorio de seis dígitos. La app conserva un verificador salado en almacenamiento seguro, bloquea temporalmente tras cinco errores con espera progresiva y no intenta validar el PIN fuera del dispositivo. El arranque solicita el PIN antes de consultar `/auth/me`; si no hay red y el PIN es correcto, conserva el flujo offline ya existente. El servidor incorpora una huella interna de `users.password_hash` o `client_portal_accounts.password_hash` en cada bearer cacheado y rechaza el token en la siguiente petición autenticada si cambia la contraseña remota. Cerrar o limpiar sesión elimina también el verificador local. Verificado aquí: lint PHP, inspección estática de Dart, pruebas unitarias añadidas para el almacén y `git diff --check`; por indicación del usuario no se ejecutan ni descargan Flutter/Dart. Siguiente paso exacto: en Windows ejecutar `dart format lib test`, `flutter analyze`, `flutter test` y `flutter build windows --release`; luego probar PIN correcto, cinco PIN erróneos, arranque sin red con PIN correcto y cambio de contraseña remoto seguido de una petición autenticada.

2026-08-12 - Control Plane / primer lote de secretos y sesión: los avisos y respuestas dejan de revelar contraseñas de demos, base de datos o resets; las credenciales demo se borran del registro y del payload de job al terminar, incluso con fallo, y una migración limpia demos terminales históricos. Las cookies de sesión pasan a `HttpOnly`, `Secure` y `SameSite=Lax` por defecto; se añaden las tres variables a ejemplo y `.env` local. No se rota `CP_SECRET_KEY` automáticamente porque invalidaría sesiones: requiere ventana explícita. Verificación: 57 pruebas Control Plane y compilación Python. Siguiente paso exacto: convertir mutaciones GET a POST con CSRF, después programar rotación de la clave de sesión y `control refresh` en HTTPS/NPMplus.

2026-08-12 - Operaciones Docker / endurecimiento de infraestructura y tenants: `crm deploy` inicializa un servidor vacío con `--no-recreate`, espera infraestructura/MariaDB y no descarga ni recrea servicios compartidos; la recreación queda en `infra update` o `infra install --recreate`. `infra status`, `install`, `update` y `restart` validan estado/health. Los comandos y reportes redactan credenciales MariaDB/SQL, Store recibe sólo `STORE_SMTP_*` en vez de montar `.env.tools`, y los tenants escuchan por defecto en loopback detrás de NPMplus. `crm update` restaura env/runtime anterior si falla antes de migraciones; una migración iniciada no se revierte automáticamente. El `.env.crm` real deja de versionarse, ejemplos quedan sin secretos y los `.env` locales afectados se alinean. La opción 2 sigue mostrando FQDN propuesto y requiere confirmación para reemplazo. Verificación: regresiones Python focales y compilación; pendiente validación Compose/runtime en host con Docker.

2026-08-10 - Energia / tarifa coherente con su suministro: el editor y la consulta dejan de presentar precios eléctricos y ajustes de gas para Fibra, Móvil, Alarmas y CAEs. Electricidad y Gas activan exclusivamente su panel técnico; los suministros no energéticos conservan condiciones comerciales y JSON avanzado. El listener pertenece al formulario para sobrevivir a la portalización CorePines, y el guardado neutraliza columnas energéticas ajenas al tipo seleccionado para impedir residuos al reclasificar una tarifa. No cambian ruta, permiso, tabla, referencia contractual ni catálogo de suministros. Verificación: regresión JSDOM con portalización y secuencia Fibra→Electricidad→Gas, contrato UIX, lint PHP y `git diff --check`. Siguiente paso exacto: smoke autenticado creando y reabriendo una tarifa de cada familia.

2026-08-10 - CorePines Tabs / visibilidad compatible con Tailwind: los paneles marcados `hidden` permanecen ahora en `display:none` aunque el consumidor componga utilidades `grid`/`flex`, y el contrato documenta las clases visuales canónicas y el estado derivado de `is-active`/`aria-selected`. Energia normaliza Comercializadoras, Tarifas y Comisiones; se conserva el runtime, teclado, ARIA, endpoints y payloads existentes. Verificación: nueva regresión JSDOM con CSS/runtime reales, contrato UIX focal y lint PHP. Siguiente paso exacto: smoke autenticado tras recarga sin caché sobre los tabs de Crear comercializadora y el editor de Tarifas.

2026-08-09 - Prospectos / filtros CoreList alineados con Clientes: la lista adopta el popover compartido de filtros con aplicación HTMX inmediata para tipo, estado, etiqueta y vínculos. El estado visible se conserva en la URL generada por cada acción y los chips permiten retirar filtros individualmente; se mantienen los parámetros de fechas heredados y no cambia el contrato SQL/router. Añadido `tests/prospect_filters_popover_contract_test.php`; verificados CoreList, lint PHP y `git diff --check`.

2026-08-09 - Prospectos / familia Modal CorePines completada: el modal principal de alta, edición y lectura adopta `settings/wide`, por lo que los 6 overlays delegan portal, foco, teclado, Escape, backdrop y scroll-lock en la fachada común. Se conservan endpoints, datos, relaciones y primitives; el submit espera la sincronización de CoreRichEditor antes de HTMX. Impacto: `RPR-023` queda resuelto y el ciclo de mantenimiento termina sin código vanilla modal pendiente. Verificación: focal 12/12, quince regresiones, lint PHP, sintaxis JavaScript, `git diff --check` y revisión independiente PASS; queda pendiente smoke visual autenticado con EditorJS real.

2026-08-09 - Prospectos / quinto overlay CorePines: la importación CSV usa Modal `settings/wide` y CoreFilePond, delegando portal, foco, teclado, Escape, backdrop y scroll-lock en las fachadas comunes. Endpoint, multipart y configuración del archivo no cambian. El diálogo sólo cierra cuando coinciden éxito HTTP y éxito DataPort; los errores permanecen visibles y el partial compartido ya no los presenta con confirmación verde. Impacto: se retira un ciclo modal vanilla y se corrige feedback ambiguo sin cambiar datos, actions, permisos, SQL ni el modal principal. Verificación: RED→GREEN 10/10, microciclo UX RED 1→GREEN, regresiones CorePines/CoreList/Prospectos, lint PHP, sintaxis JavaScript, `git diff --check` y revisión independiente PASS; queda pendiente smoke autenticado con CSV real.

2026-08-09 - Prospectos / cuarto overlay CorePines: el alta rápida de representantes usa Modal `settings/wide` y delega portal, foco, teclado, Escape, backdrop y scroll-lock en la fachada común. Gate empresa, endpoint, FormData, máscaras, CoreSelect y sincronización Tagify no cambian; el formulario semántico permite Enter y anuncia feedback. Sólo el éxito limpia/cierra; HTTP no-2xx o JSON inválido conservan datos y muestran el mensaje de dominio. Impacto: se retira un ciclo modal vanilla sin cambiar datos, actions, permisos, SQL ni los dos overlays restantes. Verificación: RED→GREEN final 11/11, regresiones CorePines/CoreList/Prospectos, lint PHP, sintaxis JavaScript, `git diff --check` y dos revisiones independientes PASS; queda pendiente smoke visual autenticado del modal anidado.

2026-08-09 - Prospectos / tercer overlay CorePines: la configuración de rutas Kanban usa Modal `settings/wide` y delega portal, foco, teclado, Escape, backdrop y scroll-lock en la fachada común. Guardado, HTMX, JSON, edición y drag no cambian; las filas añaden nombres accesibles y controles Subir/Bajar para reordenado por teclado. Impacto: se retira un ciclo modal vanilla sin cambiar datos, endpoints, permisos, SQL ni los otros tres overlays. Verificación: RED→GREEN 9/9, actualización contractual MNT-013 10/10, regresiones CorePines/CoreList/Prospectos, lint PHP, sintaxis JavaScript, `git diff --check` y revisión independiente PASS; queda pendiente smoke visual autenticado y drag táctil.

2026-08-09 - Prospectos / segundo overlay CorePines: la actividad rápida de Seguimiento usa Modal `settings/wide` y delega portal, foco, teclado, Escape, backdrop y scroll-lock en la fachada común. El disparador queda accesible y conserva el prospecto seleccionado; formulario, `add_interaction`, HTMX, CoreSelect y CoreDatepicker no cambian. Impacto: se retira un ciclo modal vanilla sin cambiar datos, endpoints, permisos, SQL, rutas Kanban ni los otros cuatro overlays. Verificación: RED→GREEN 10/10, regresiones CorePines/CoreList/Prospectos, lint PHP, sintaxis JavaScript, `git diff --check` y revisión independiente PASS; queda pendiente smoke visual autenticado.

2026-08-09 - Prospectos / primer overlay CorePines: la gestión de etiquetas usa Modal `settings/wide` y delega portal, foco, teclado, Escape, backdrop y scroll-lock en la fachada común. El disparador y los controles quedan etiquetados, con foco visible y manejo de nombres largos. Impacto: se retira un ciclo modal vanilla sin cambiar CRUD, datos, endpoints, permisos, filtros, listado ni los otros cinco overlays. Verificación: RED→GREEN 10/10, contratos CorePines/CoreList/Prospectos, lint PHP, sintaxis JavaScript, `git diff --check` y revisión independiente PASS; queda pendiente smoke visual autenticado.

2026-08-09 - Familia ERP / contrato semántico de catálogo ERP-300A: se publica una caracterización machine-readable del maestro de producto, sus snapshots y sus consumidores reales. Servicio no inventariable, unidades, identificadores alternativos, variantes, resolver de tarifas y explosión de packs quedan explícitamente pendientes en vez de anunciarse como capacidades terminadas. No cambia schema, UI, rutas, permisos ni comportamiento; ownership continúa en `ERP_DATA_CONTRACT.json`.

2026-08-09 - Familia ERP / convergencia administrada ERP-200B: Envíos deja de escribir directamente `erp_sales_order_lines` y usa un incremento atómico propiedad de Ventas. Seis módulos incorporan migraciones locales MySQL/SQLite; los instaladores convergen columnas legacy de Ventas, ubicación/FKs de Envíos e índices operativos, y la actualización elimina la unicidad histórica de pedido por expedición. `ensure_schema` queda como fallback. La certificación compara fresh-install con legacy-update y preserva datos en SQLite y MySQL efímeros, sin tocar `DB_NAME`.

2026-08-09 - Prospectos / error de listado distinguible: una incidencia PDO ya no se presenta como “0 prospectos”. La tabla muestra una alerta genérica separada del vacío real y de filtros sin coincidencias; conteos, estado vacío por columnas y paginación se ocultan durante el fallo. Impacto: se cierra `RPR-022` sin cambiar SQL, datos, rutas, acciones, permisos, CoreList, etiquetas ni modales. Verificación: RED→GREEN 10/10 con el bloque SQL real sobre SQLite, regresiones de Prospectos/CoreList/UI, lint PHP, sintaxis JavaScript, `git diff --check` y revisión independiente PASS; queda pendiente render HTTP/HTMX autenticado.

2026-08-09 - Prospectos / seguridad de etiquetas persistidas: el catálogo inline neutraliza terminadores HTML mediante codificación `JSON_HEX_*`, y los editores/asignadores representan nombres con propiedades de texto y nodos DOM controlados en lugar de `innerHTML`. Impacto: se cierra el XSS almacenado `RPR-021` sin cambiar datos, CRUD, actions, permisos, filtros, CoreList, rutas ni overlays. Verificación: contrato RED→GREEN 6/6, regresiones de Prospectos/CoreList/UI, lint PHP, sintaxis JavaScript, `git diff --check` y revisión independiente PASS; queda pendiente smoke autenticado con una fila hostil real.

2026-08-09 - Familia ERP / contrato de ownership de datos: las 42 tablas de los siete módulos tienen ahora un propietario y writers verificables en un contrato distribuible. Se fijan las mutaciones intermodulares por servicios, se protege con allowlist la interpolación de taxonomías del Catálogo y se registra la única escritura SQL cruzada heredada. No cambia el esquema ni los datos; se hace explícita la deuda de migraciones y las divergencias install/update que resolverá ERP-200B.

2026-08-09 - Familia ERP / certificación MySQL y HTTP/HTMX: se incorporan arneses seguros y reproducibles para instalar los siete esquemas en una base MySQL efímera, ejecutar el ciclo transversal y recorrer las 32 vistas mediante el router real con autenticación, permisos, Same-Origin y mutaciones representativas. Los tests no abren `DB_NAME`, no imprimen credenciales y limpian base, sesiones y servidor. No cambia runtime ni schema productivo; ERP-100 queda cerrado con límites explícitos sobre concurrencia paralela y E2E visual.

2026-08-09 - Usuarios / modal de eliminación CorePines: `#user-delete-modal` adopta Modal `settings` y delega foco, Escape, backdrop, portal, scroll-lock y retorno de foco en la fachada core. Se conservan HTMX, candidatos de transferencia, CoreSelect, UI guards y el backend transaccional; no se cambian endpoint, permiso, servicio ni datos. Verificación: contrato RED→GREEN 6/6, lifecycle, modales/perfil, CoreList/listado, lint PHP, sintaxis JavaScript y `git diff --check`; smoke autenticado/HTMX y MySQL tenant siguen pendientes. `RPR-011` queda resuelto.

2026-08-09 - Usuarios / modal de perfil CorePines: `#user-profile-modal` adopta Modal `settings/wide` y delega foco, Escape, backdrop, portal, scroll-lock y retorno de foco en la fachada core. Se preservan la lectura GET con `same-origin`, el renderer sin HTML dinámico, CalHeatmap, permisos y ambos shells; eliminación queda intencionalmente vanilla para un lote futuro. Verificación: contrato RED→GREEN 6/6, perfil XSS, modales, CoreList/listado, lifecycle, badges, lint PHP, sintaxis JavaScript y `git diff --check`; smoke autenticado/HTMX y MySQL tenant siguen pendientes.

2026-08-09 - Familia ERP / expediciones y devoluciones atómicas: se agregan las cantidades solicitadas por línea, producto y ubicación antes de expedir, respetando pendiente, stock físico y reservas de otros pedidos. Expedición y devoluciones revierten todos sus efectos ante fallos tardíos, y el contador devuelto excluye estados rechazados. No cambia schema ni el contrato fiscal. Verificación: regresiones de fallo/reintento, ciclo ERP, Finanzas, permisos, manifests y auditorías externas; MySQL y HTTP/HTMX autenticado quedan para ERP-100C.

2026-08-09 - Usuarios / adopción CoreList: el directorio compartido por Usuarios y Configuración compone su toolbar, panel de columnas, datos y paginación con los partials CoreList y declara la superficie `usuarios` v1 con preferencia estable. El runtime común sustituye los atributos y listeners locales de columnas; no cambian SQL, búsqueda/paginación, rutas, permisos, acciones, modales ni transferencias. Verificación: contrato nuevo RED→GREEN 6/6, caracterización 15/15, SQLite 11/11, contratos CoreList/Usuarios, lint PHP, sintaxis JavaScript y `git diff --check`; smoke autenticado/HTMX y volumen MySQL siguen pendientes.

2026-08-09 - Usuarios / búsqueda y paginación servidor: el directorio compartido por Usuarios y Configuración deja de cargar el conjunto completo y reemplaza los controles decorativos por búsqueda, orden y navegación GET/HTMX funcionales. La consulta usa parámetros preparados, whitelist, `LIMIT/OFFSET`, clamp y estados de error/vacío diferenciados; la eliminación conserva administrador principal y destinos de transferencia globales. No cambian esquema, permisos ni endpoints. Verificación SQLite 11/11, caracterización 15/15 y contratos relacionados; MySQL con volumen y smoke autenticado quedan pendientes.

2026-08-09 - CorePines / invitación de Usuarios: el diálogo de invitación adopta la variante Modal `settings` y delega foco, Escape, backdrop, portal, scroll y retorno de foco en la fachada core. Se mantienen endpoint, permiso de creación, campos, CoreSelect y feedback HTMX; no cambian datos ni contratos externos. Verificación: regresión focalizada 6/6, contratos de Usuarios/perfil, permisos, lint PHP y sintaxis JavaScript. Pendiente smoke visual autenticado.

2026-08-09 - Familia ERP / hardening transaccional, rutas y navegación: las reservas agregan necesidad por producto; POS y Recepción revierten íntegramente ante fallos intermedios; las actions ERP exigen despacho autorizado, Docker instala el bloqueo de `/modules/` y la descarga de albarán pasa a action GET declarada. Se retiraron 28 sidebars PHP sin consumidor y la navegación queda en manifest/ClickUp. Impacto: se cierran efectos parciales y bypasses del catálogo de permisos sin alterar schema ni facturación core. Verificación SQLite, contratos ERP, lint y auditorías externas verde; el validador global de manifests queda bloqueado solo por el esqueleto concurrente `modules/coaching`. MySQL y smoke HTTP autenticado siguen pendientes.

2026-08-09 - Seguridad frontend / perfil de Usuarios: el renderer deja de tratar como HTML los campos persistidos de identidad y actividad. Una plantilla estática conserva el layout y todos los valores dinámicos se insertan mediante `textContent` o nodos controlados; carga y error también evitan `innerHTML`. Impacto: se cierra el sink de XSS almacenado sin cambiar el endpoint JSON, permisos, datos, CalHeatmap ni contrato HTMX.

2026-08-09 - CorePines / hero de Prospectos: la lista de Prospectos usa la composición compartida `module_hero.php`, alineándose visualmente con Clientes. Impacto: se elimina la cabecera local duplicada y se agrupan título, descripción, búsqueda y acciones en un único hero; no cambian filtros, endpoints HTMX ni operaciones CRUD. Verificación: contrato `tests/prospect_module_hero_contract_test.php`, lint PHP y `git diff --check`.

2026-08-09 - Ops / evidencia de updates Docker: los reportes de `update_tenants` pasan de un resumen `OK/FAIL` a evidencia por tenant y por fase. Se conserva Markdown detallado y JSON estructurado con comandos, salidas, códigos, tiempos, health, `docker compose ps`, migraciones fallidas y `docker logs` acotados; se redactan secretos conocidos. Impacto: un fallo de despliegue queda diagnosticable desde `update_reports` sin entrar manualmente en cada contenedor.

2026-08-09 - Reparación de migración core 000140: `users.department`, `users.sex` e `idx_users_department` pasan a declararse con cláusulas `IF NOT EXISTS` en MySQL/MariaDB. Impacto: tenants con una columna creada previamente y una migración marcada como fallida pueden reintentar sin intervención manual ni borrado de datos; el runner completa lo que falte y registra la migración como aplicada.

2026-08-09 - Errores 403 del servidor web: Apache y Nginx delegan los bloqueos nativos al renderizador común `error.php?code=403`, por lo que el navegador recibe la experiencia visual del CRM con estado HTTP 403. `Dockerfile` copia e instala `docker/nginx/70-error-pages.conf`; la regla de 403 queda efectiva también para los bloqueos de ejecución en `uploads` y `storage`. No cambia el sobre JSON de API ni la autorización: solo se centraliza la presentación de los rechazos generados fuera de PHP.

2026-08-09 - Agentes IA / ownership de API Keys: se corrigió el selector que mostraba keys de otro usuario porque la consulta no aplicaba `api_keys.user_id`. Catálogo, preview, enlaces visibles y POST de vinculación ahora respetan ownership, actividad y caducidad. Impacto: desaparecen referencias cruzadas sin borrar datos históricos. Verificación: contrato Agentes IA, PHP lint y `git diff --check`. Siguiente decisión: smoke visual tras recarga sin caché.

2026-08-08 - CorePines / piloto de Agentes IA y filtro de credenciales: `views/configuracion_agentes.php#agent-profile-modal` adopta `CorePines Modal settings/wide`; los selectores de enlace/preview adoptan `CoreSelect`. El catálogo de API Keys y el POST de enlace excluyen/rechazan keys inactivas o caducadas. Impacto: se corrige el bug de credenciales antiguas y se estandariza una superficie de Configuración de alto uso sin cambiar tablas ni endpoints de agentes. Verificación: contratos CorePines/Agentes, lint PHP, `node --check`, `git diff --check` y Graphify actualizado. Siguiente decisión: smoke visual en Agentes de IA.

2026-08-08 - CorePines / migración de Editar Webhook: `views/configuracion_api.php#modal-edit-webhook` usa la variante `settings` y el Modal CorePines. Se mantienen `wh_id`, eventos, estado activo, `update_webhook`, validación, permisos y `hx-target`; se elimina la interacción vanilla local del overlay. Impacto: los cuatro modales de API Keys/Webhooks comparten ahora una superficie visual y accesible, sin cambio de endpoint ni esquema. Verificación: contratos CorePines, lint PHP, `node --check`, `git diff --check` y Graphify actualizado. Siguiente decisión: smoke visual/funcional de la familia completa.

2026-08-08 - CorePines / migración de Nuevo Webhook: `views/configuracion_api.php#modal-new-webhook` usa la variante `settings` y el Modal CorePines. Se mantienen `create_webhook`, URL, eventos, validación, permisos y HTMX; se elimina la apertura/cierre vanilla local. Impacto: la familia API/Webhooks comparte ya una superficie visual y accesible, sin cambio de endpoint ni esquema. Verificación: contratos CorePines, lint PHP, `node --check`, `git diff --check` y Graphify actualizado. Siguiente decisión: smoke visual/funcional de Nuevo Webhook.

2026-08-08 - CorePines / migración de edición de API Key: `views/configuracion_api.php#modal-edit-key` usa la variante `settings` y el Modal CorePines. Se mantienen el rellenado de datos de la fila, `key_id`, scopes, `update_api_key`, permisos y `hx-target`; se elimina la interacción vanilla local del overlay. Impacto: creación y edición comparten ahora la misma composición y accesibilidad, sin cambio de endpoint ni esquema. Verificación: contratos CorePines, lint PHP, `node --check`, `git diff --check` y Graphify actualizado. Siguiente decisión: smoke visual/funcional de editar una API Key.

2026-08-08 - CorePines / diferenciación visual y caché del piloto: el Modal `settings` de la creación de API Keys adopta una composición visual centralizada con cabecera contextual, formulario por campos, panel de scopes y footer de acciones. `admin.php` pasa a cargar `core-pines.css` mediante su URL `filemtime`-versionada, evitando servir una copia CSS obsoleta. Impacto: el piloto ya permite comparar una adopción PineUI/CorePines visible y repetible; no cambian endpoints, permisos ni esquema. Verificación: contratos CorePines, lint, `node --check`, `git diff --check` y Graphify actualizado. Siguiente decisión: smoke visual en Configuración.

2026-08-08 - CorePines / piloto operativo de Configuración: `views/configuracion_api.php#modal-new-key` adopta el Modal central desde el flujo normal `Configuración > API & Webhooks > API Keys`. Se mantienen `hx-post`, `hx-target`, scopes, permisos y cierre posterior al request; se eliminan el `fixed/z-50` y los cierres inline de ese modal. `#label-modal` queda como arnés técnico. Impacto: primera adopción visible del contrato Modal en una superficie administrativa frecuente, sin cambio de endpoints ni esquema. Verificación: lint PHP, contratos Modal/layering/scroll, `node --check`, `git diff --check` y Graphify actualizado. Siguiente decisión: smoke visual en Configuración.

2026-08-08 - CorePines / stacking context del Modal: el primer smoke visual mostró que la raíz dentro de `#main-content` quedaba limitada por el z-index del contenedor. La primitive ahora portaliza el diálogo a `document.body`, restaura su posición al cerrar y limpia roots portalizados durante swaps HTMX; el ancho máximo queda fijado en `32rem`. No cambian rutas, permisos ni persistencia. Verificación: contratos Modal/layering, lint, `node --check` y `git diff --check`. Siguiente decisión: confirmar visualmente tras recarga sin caché.

2026-08-08 - CorePines / implementación del piloto Modal: se añade la primitive global de diálogos accesibles en `assets/js/core-pines.js`/`core-pines.css`, con foco, Escape, backdrop, scroll-lock y mount HTMX-safe. `views/prospectos_etiquetas.php` es el primer consumidor y conserva íntegros su formulario, endpoints, permisos y feedback. Se normalizan dos atributos legacy de Tooltip y se añade `tests/core_pines_modal_contract_test.php`. Impacto: nueva API reusable `window.CorePines.openModal()`/`closeModal()` y nuevo contrato declarativo; no cambian rutas, esquema ni persistencia. Verificación: lint PHP, `node --check`, regresiones contractuales y `git diff --check`. Siguiente decisión: smoke visual/manual antes de migrar `grupos.php`.

2026-08-08 - CorePines / inventario de adopción PineUI: el contrato arquitectónico ahora registra también los grupos visibles de Marketing como composiciones de superficie y enlaza el inventario propuesto de barrido. El inventario cubre los 42 elementos oficiales y los 17 grupos Marketing, clasifica consumidores vanilla por `migrar`, `componer`, `mantener` o `excepción`, y fija `views/prospectos_etiquetas.php` como piloto modal. No hay cambio runtime, de rutas, permisos ni persistencia. Verificación: revisión de enlaces, cobertura nominal y `git diff --check`. Siguiente decisión: resolver tooltip y aprobar la API Modal.

2026-08-08 - Arquitectura UI / contrato CorePines: se documenta el catálogo completo de PineUI en `.voktty/architecture/CONTRATO_CORE_PINES.md` con 42 elementos oficiales, cinco plantillas auxiliares no catalogadas, dependencias relevantes, equivalencias core y reglas para no copiar snippets/CDN al CRM. Se registra `CorePines` como capacidad transversal, se enlaza el contrato desde mapa/framework/dominio Core/guía modular y se crea el plan de adopción gradual. No se modificó todavía el runtime ni se migraron vistas. El inventario deja como siguiente decisión corregir el alias de tooltip (`data-tooltip-content` frente a `data-core-pines-tooltip-message`) y probarlo antes del barrido vanilla.

2026-08-07 - Se completó la agentización de los scopes que faltaban en la UI de API Keys: `campaigns:*`, `communications:*`, `knowledge:*`, `mailboxes:*` y `media:*`. `AgentScopeCatalog` publica para cada permiso su finalidad, operaciones, precondiciones y reglas de seguridad; el contrato está disponible en `/agent/capabilities`, `/capabilities` e `instructions.md`, con `enabled_for_key` por API key. Las comunicaciones documentan sus endpoints REST y las acciones restantes reutilizan `AgentManifestRegistry`.

2026-08-07 - `list_extractions` queda protegido frente a una integración externa deshabilitada: el catálogo calcula `enabled_for_key=false` y el wrapper devuelve 403 JSON `agent_action_forbidden`; cuando `is_enabled` y `can_read_records` son verdaderos, la regresión confirma el flujo 200 del servicio core. No se habilitaron permisos ni configuración externa automáticamente.

2026-08-07 - Corrección funcional de APIs agenticas: `AgentActionService` ya dispone del factory ausente de `BookingService`, causa del 500 en `list_booking_appointments`; `BookingService` también tolera la ausencia de helpers de metadatos de recursos en contextos de bootstrap parcial. Se añadieron pruebas agenticas reales sobre SQLite para booking y extracciones. No se altera la integración n8n ni se inventan permisos o datos de tenant.

2026-08-07 - Validación externa posterior al primer refuerzo agentico: el despliegue remoto ya refleja HTTPS, `/api/v1` y JSON en errores, pero mantiene 500 funcionales en los wrappers de booking y extracciones. Se añadió diagnóstico seguro y `agent_action_upstream_error` en el código local. Las discrepancias restantes (colecciones con `/0`, Markdown fusionado y `enabled_for_key` estático) no reproducen en las pruebas locales, por lo que queda pendiente alinear despliegue/cache antes de modificar datos o permisos del tenant.

- Fecha: 2026-08-07
- Área(s): Módulos externos / permisos declarativos / endpoints públicos
- Impacto funcional y de seguridad:
  - las acciones declaradas de la familia Ofta, Proyectos y módulos relacionados
    dejan de enviar permisos cortos (`crear`, `editar`, etc.) a la primitive y
    usan las claves completas del manifest;
  - se corrigen el slug `docinmo`, los group_id tipados y cinco acciones
    compartidas con permisos divergentes;
  - Gestor RRSS compara la clave compuesta completa, sin recortarla;
  - el kiosco público de Escuela de Natación carga `db.php`/`helpers.php` y
    protege sus mutaciones con Same-Origin.
  - los 26 endpoints públicos que no hacían explícito su método ahora rechazan
    métodos no declarados con 405.
- Contratos afectados: `manifest.json`, guards locales de actions,
  `GestorModulos::tienePermiso()` y `public/kiosco.php`.
- Verificación: validación de 77 manifests, auditorías de aliases/dispatchers/
  endpoints, lint PHP de 293 ficheros, contratos de permisos y regresiones
  SQLite; el escáner genérico de seguridad sigue reportando hallazgos históricos
  fuera de este alcance.

- Fecha: 2026-08-07
- Área(s): Lead 360 / Vista General / GridStack
- Impacto funcional:
  - Vista General deja de mostrar los widgets duplicados de Notas comerciales
    y Correos;
  - Notas y Correos siguen disponibles en sus pestañas superiores y mantienen
    el contexto del prospecto;
  - el layout sube a v6 para limpiar automáticamente composiciones persistidas
    con los widgets retirados.
- Contratos afectados: `views/prospectos.php`,
  `tests/dashboard_gridstack_pilot_contract_test.php`.
- Verificación: contrato GridStack, PHP lint y `git diff --check`.

- Fecha: 2026-08-07
- Área(s): Cliente 360 / Lead 360 / GridStack / Persistencia de layouts
- Impacto funcional:
  - las posiciones y tamaños editados de los perfiles se conservan al recargar;
  - la restauración de una composición guardada respeta el orden espacial
    persistido y deja de recompactar widgets por el orden del catálogo PHP;
  - Cliente y Prospecto siguen compartiendo el runtime y el endpoint de
    `core_layouts`, sin crear almacenamiento paralelo.
  - el runtime se publica como v15 para evitar que el navegador reutilice la
    hidratación anterior.
- Contratos afectados: `assets/js/core-dashboard-grid.js`,
  `tests/dashboard_gridstack_pilot_contract_test.php`.
- Verificación: smoke GridStack, contrato GridStack, PHP lint y
  `git diff --check`.

- Fecha: 2026-08-07
- Área(s): Calendario / Flatpickr / FullCalendar / HTMX
- Impacto funcional:
  - los datepickers usan siempre un locale español válido, incluso cuando una
    vista ya cargó Flatpickr sin registrar `es.js`, eliminando `invalid locale es`;
  - el loader carga sólo el locale pendiente sin duplicar el bundle principal;
  - el formulario del calendario prioriza el `<select>` `event_type` original
    frente a colecciones auxiliares creadas por Virtual Select, evitando avisos
    falsos y manteniendo el editor operativo en fragmentos completos;
  - el binding de HTMX del datepicker espera a `document.body`.
- Contratos afectados: `assets/js/core-asset-loader.js`,
  `assets/js/core-datepicker.js`, `views/calendario_fullcalendar.php`,
  `tests/modal_layering_contract_test.php`.
- Verificación: `node --check`, PHP lint, contratos de calendario/actividad,
  regresiones core y `git diff --check`.

- Fecha: 2026-08-07
- Área(s): Calendario / FullCalendar / Iconos Core
- Impacto funcional:
  - un fragmento HTMX incompleto sin `event_type` ya no deja el calendario
    vacío; se usa `event` como tipo seguro y la agenda sigue renderizando;
  - las claves legacy del catálogo de navegación se convierten a iconos Lucide
    válidos antes del montaje, evitando el warning `icon name was not found`.
- Contratos afectados: `views/calendario_fullcalendar.php`,
  `assets/js/core-icons.js`, `tests/modal_layering_contract_test.php`.
- Verificación: PHP lint, contrato de calendario/capas, `node --check`,
  regresiones core y `git diff --check`.

- Fecha: 2026-08-07
- Área(s): Agentico / Actividad de perfil / CRM
- Impacto funcional:
  - las acciones agenticas de lectura y operación sobre correos, adjuntos,
    hilos, tickets, etiquetas, responsables y seguimiento dejan una nota
    legible asociada al cliente o prospecto cuando el contexto existe;
  - el contexto se resuelve desde la entidad explícita, el hilo/mensaje de
    correo o el ticket, incluyendo tickets asociados a prospectos;
  - las notas almacenan una referencia de origen y el Centro de actividad puede
    abrir el correo o ticket desde la ficha;
  - los envíos y respuestas que ya generan interacción nativa no se duplican;
    sin entidad enlazable se devuelve advertencia sin inventar asociación.
- Contratos afectados: `src/Agent/AgentActionService.php`,
  `src/Agent/AgentOperationProtocolRegistry.php`,
  `src/Application/Service/ProfileActivityService.php`,
  `tests/profile_activity_contract_test.php`.
- Verificación: PHP lint, contrato de actividad, regresiones core y
  `git diff --check`.

- Fecha: 2026-08-07
- Área(s): Lead 360 / Tareas / Tickets / Actividad de perfil
- Impacto funcional:
  - la ficha de prospecto reutiliza la navegación superior de Cliente 360 para
    tareas, notas, interacciones, tickets, correos y campañas;
  - Vista general y las pestañas operativas se renderizan en ramas aisladas;
    volver a Vista general recupera el layout personalizable y el perfil
    principal sin dejar únicamente el último mount modular;
  - los accesos de tareas y tickets conservan el contexto del prospecto mediante
    filtros de ruta, evitando que el usuario termine en listados globales;
  - los tickets del resumen incluyen la relación directa con el prospecto y la
    relación con el cliente cuando el lead fue convertido.
- Contratos afectados: views/prospectos.php, views/tareas.php,
  views/tickets.php, tests/profile_activity_contract_test.php.
- Verificación: contratos de actividad/GridStack, regresiones core, lint PHP y
  git diff --check.

- Fecha: 2026-08-07
- Área(s): Cliente 360 / Lead 360 / Core Hero / GridStack
- Impacto funcional:
  - Cliente y Lead reutilizan el primitive `module_hero.php`; sus CTAs de interacción, personalización, medios y retorno viven dentro del hero común;
  - el restablecimiento de widgets confirma dentro del editor; “Aceptar” restaura la composición sin cerrar el panel y “Guardar” persiste explícitamente el estado restablecido.
  - el runtime GridStack se publica como `v14` para invalidar implementaciones antiguas cacheadas en el navegador.
  - la confirmación inline se centraliza y se aplica también a Dashboard, Pizarras, Notas y Tickets.
- Contratos afectados: `views/partials/module_hero.php`, perfiles Cliente/Lead, `views/partials/core_dashboard_grid_editor.php`, `assets/js/core-dashboard-grid.js`.
- Verificación: smoke GridStack, contratos de GridStack/actividad, PHP lint, `node --check` y `git diff --check`.

- Fecha: 2026-08-07
- Área(s): Core / Calendario / Iconos / HTMX
- Impacto funcional:
  - el `boot` del calendario tolera fragmentos parciales sin formulario, campo `event_type` o botón de borrado;
  - el runtime de iconos no registra listeners sobre `document.body` hasta que el body existe, evitando el `TypeError ... addEventListener` durante swaps dinámicos.
- Contratos afectados: `views/calendario_fullcalendar.php`, `assets/js/core-icons.js`, `tests/modal_layering_contract_test.php`.
- Verificación: PHP lint, contrato de capas/modales, `node --check` y `git diff --check`.

- Fecha: 2026-08-07
- Área(s): Layout de perfiles Cliente/Lead / GridStack
- Impacto funcional:
  - “Reorganizar todo” restablece la composición de fábrica, la guarda automáticamente y mantiene abierto el editor;
  - el estado confirma “Restablecido y guardado” y, si la persistencia falla, el panel no desaparece y muestra el error para poder reintentar.
- Contratos afectados: `assets/js/core-dashboard-grid.js`, `tests/dashboard_gridstack_factory_layout_test.js`, `tests/dashboard_gridstack_pilot_contract_test.php`.
- Verificación: `node --check`, smoke JS de GridStack, contrato GridStack y `git diff --check`.

- Fecha: 2026-08-07
- Área(s): Cliente 360 / Interacciones / UX HTMX
- Impacto funcional:
  - `Registrar interacción` queda como CTA principal del hero del perfil y deja de duplicarse en la barra lateral;
  - etiquetas, responsables y medios se agrupan justo debajo del nombre del cliente;
  - los botones de interacción y diálogos usan binding delegado para seguir funcionando después de cambiar de pestaña o recibir un swap HTMX.
- Contratos afectados: `views/partials/clientes/detalle.php`, `tests/profile_activity_contract_test.php`.
- Verificación: lint PHP, contrato de actividad de perfil, regresiones core y `git diff --check`.

- Fecha: 2026-08-05
- Área(s): Grupos / Permisos / UX SPA
- Impacto funcional:
  - la gestión contextual de permisos se muestra como vista normal dentro del shell SPA, sin convertir toda la pantalla de Grupos en un modal;
  - módulo, área y búsqueda actualizan únicamente la vista contextual; al pulsar una tarjeta de área se abre directamente un modal flotante agrupado sobre el mount global;
  - el editor agrupado permite marcar todas las capacidades del área en una sola operación, aplicar, restablecer la instantánea original del área y cerrar desde la esquina superior derecha;
  - Administrador stock permanece como plantilla protegida de solo lectura y la matriz universal sigue disponible como vista comparativa.
- Contratos afectados: `router.php`, `views/grupos.php`, `views/configuracion_grupos.php`, `views/partials/grupo_permisos.php`, `tests/configuration_spa_contract_test.php`.
- Verificación: contratos SPA/configuración, contratos de grupos/permisos, regresiones de permisos, preservación de scroll, lint PHP y `git diff --check`.

- Fecha: 2026-08-05
- Área(s): Configuración / Seguridad / Permisos HTMX
- Impacto funcional:
  - los toggles individuales de acceso y permisos dejan de repintar toda la matriz después de cada click;
  - la respuesta del router es ligera, el botón se actualiza de forma optimista y solo ese control queda deshabilitado durante la petición;
  - ante error, el estado visual se revierte automáticamente.
- Contratos afectados: `views/modulos.php`, `router.php`, `tests/configuration_spa_contract_test.php`.
- Verificación: runtime del feedback optimista, contrato SPA, regresiones de permisos, lint PHP y `git diff --check`.

- Fecha: 2026-08-05
- Área(s): Core / Runtime HTMX / Navegación SPA global
- Impacto funcional:
  - se extiende el contrato SPA desde Configuración a cambios internos de contexto de todo el CRM;
  - temas, transferencias del sidebar, conversión de prospectos y fichas abiertas desde Espacios actualizan fragmentos sin hard refresh;
  - la URL visible se conserva con `HX-Push-Url` y `CoreScrollPreservation` mantiene el punto de trabajo.
- Contratos afectados:
  - `assets/js/core-config-spa.js`, `assets/js/core-scroll-preservation.js`;
  - `router.php`, `admin.php`, `views/partials/theme_studio.php`, `views/partials/theme_catalog.php` y `views/sidebar_clickup.php`;
  - `tests/scroll_preservation_contract_test.php`.
- Excepciones preservadas: sesión expirada, checkout/salida externa y recuperación técnica explícita.
- Verificación: contrato estático global, lint PHP/JS, smoke runtime HTMX y `git diff --check`.

- Fecha: 2026-08-05
- Área(s): Core / Runtime HTMX / Navegación SPA
- Impacto funcional:
  - se elimina el reset global que llevaba `#main-content` y la ventana a `scrollTop = 0` después de cada swap;
  - se añade `CoreScrollPreservation`, que restaura la posición antes/después de la petición y neutraliza `show:window:top` heredado;
  - Clientes, Prospectos, CorePines y navegación de entidades dejan de forzar el top por defecto.
- Contratos afectados:
  - `assets/js/core-scroll-preservation.js` y `window.CoreScrollPreservation`;
  - `admin.php`, `assets/js/core-entity-navigation.js`, `assets/js/core-pines.js`, `views/prospectos.php` y `views/partials/clientes/lista.php`.
- Verificación: smoke runtime de captura/restauración, contrato `tests/scroll_preservation_contract_test.php`, lint PHP/JS y `git diff --check`.

- Fecha: 2026-08-05
- Área(s): Core / Configuración / Permisos / HTMX
- Impacto funcional:
  - se estandariza el shell SPA de Configuración sobre `#config-seccion`;
  - los cambios de acceso y permisos de módulos actualizan el fragmento sin hard refresh;
  - aplicar un tema deja de reemplazar `#main-content` y vuelve a hidratar únicamente la sección de Configuración.
- Contratos afectados:
  - `assets/js/core-config-spa.js` y `window.CoreConfigSpa`;
  - `admin.php`, `views/configuracion.php`, `views/modulos.php` y `views/configuracion_temas.php`;
  - `.voktty/architecture/FRAMEWORK.md`, `CATALOGO_PATRONES_UI.md` y `.voktty/domains/RUTAS_CONTRATOS.md`.
- Verificación: lint PHP, `node --check`, `tests/configuration_spa_contract_test.php`, smoke runtime de la primitive y `git diff --check`.

- Fecha: 2026-08-04
- Área(s): Core / Migraciones / Actualización Docker
- Impacto funcional:
  - se añade `20260804_000131_reconcile_booking_migration_checksum.sql` para
    MySQL y SQLite, reconciliando únicamente los checksums históricos conocidos
    de `20260601_000085_grant_booking_to_usuarios.sql` sin reejecutar su SQL;
  - `bin/migrate_core_and_modules.php` pasa a ser el único dueño explícito del
    runner y evita la doble comprobación causada por `db.php` en CLI;
  - se documenta para operadores e IA que las migraciones aplicadas son
    inmutables y que cualquier evolución requiere un archivo nuevo por driver.
- Contratos afectados:
  - `src/Database/MigrationRunner.php` no cambia su contrato de checksum;
  - `db.php` reconoce `NEXGESTION_MIGRATION_ENTRYPOINT` como guard de ownership;
  - `docs/migraciones_fail_safe_y_rollback.md`;
  - `.voktty/domains/DATOS_MIGRACIONES.md`.
- Verificación: `php -l` de los entrypoints, `tests/migration_checksum_contract_test.php`
  y `git diff --check`.

- Fecha: 2026-08-03
- Área(s): Centro de Informes / PineUI
- Impacto funcional:
  - se normaliza la ruta visual del informe con breadcrumbs compatibles con el
    componente PineUI;
  - el directorio del slide-over incorpora búsqueda, secciones de área, grupos
    navegables, indicador de informe activo y estado sin coincidencias.
- Contratos afectados:
  - `views/informes.php`;
  - `modules_lab/components/ui/breadcrumb.tsx` (referencia visual, sin cambio).
- Verificación: PHP lint, `node --check` y render focalizado del detalle.

- Fecha: 2026-08-03
- Área(s): Centro de Informes / Navegación PineUI
- Impacto funcional:
  - el detalle de un informe ya no obliga a atravesar el directorio completo
    para cambiar de métrica;
  - se añade una barra de contexto y un slide-over PineUI reutilizando el
    directorio accesible, con selección HTMX y cierre automático.
- Contratos afectados:
  - `views/informes.php`;
  - `assets/js/core-pines.js` (solo consumidor; sin modificación).
- Verificación: lint PHP, `node --check` del JavaScript embebido y diff
  focalizado.

- Fecha: 2026-08-03
- Área(s): Centro de Informes / UX core
- Impacto funcional:
  - la portada de Informes adopta el primitive `module_hero` compartido y una
    jerarquía de directorio en lugar de una sucesión de cards de áreas;
  - se incorpora índice lateral, buscador local, fichas por informe con formatos
    visibles, estados vacíos de subzonas y navegación de detalle con informe
    activo;
  - no cambia el contrato `reports.catalog`, los permisos ni los proveedores.
- Contratos afectados:
  - `views/informes.php`;
  - `views/partials/module_hero.php` (reutilizado, sin modificación).
- Verificación: lint PHP y comprobación focalizada de la vista; pendiente una
  revisión visual en navegador con datos reales.

- Fecha: 2026-08-03
- Área(s): Centro de Informes / Energía
- Impacto funcional:
  - Energía se incorpora al catálogo común mediante `reports.catalog`, con
    subzonas separadas para contratos, operaciones e histórico de liquidaciones;
  - los informes contractuales y de incidencias respetan el alcance
    `director -> gerente -> comercial`; liquidaciones usa permiso de consulta y
    exportación separado del resto de la cartera;
  - el catálogo filtra también la navegación y el contador para no mostrar
    informes sin permiso.
- Contratos afectados:
  - `modules/energia/manifest.json`;
  - `modules/energia/mounts/reports_catalog.php`;
  - `modules/energia/README.md`;
  - `modules/energia/CHANGELOG.md`;
  - `modules/energia/BITACORA.md`;
  - `views/informes.php`.
- Verificación: lint PHP, JSON, `energia_catalog_contract_test.php`, smoke de
  proveedores sobre SQLite y exportación CSV/XLSX; el validador global mantiene
  únicamente fallos históricos de `MIGRACION_OFTA` y `taller_reparaciones`.

- Fecha: 2026-08-03
- Área(s): Centro de Informes / Runtime modular / Proyectos
- Impacto funcional:
  - se incorpora una superficie core de Informes independiente del Dashboard,
    organizada por áreas y grupos, con filtros, drill-down y exportación común;
  - se formaliza el contrato `reports.catalog` para que los módulos publiquen
    informes namespaced sin añadir ramas específicas al core;
  - Proyectos queda como primer consumidor con carga del equipo y proyectos por
    fase, reutilizando sus consultas de dominio.
- Contratos afectados:
  - `views/informes.php`;
  - `src/Reports/`;
  - `modules/proyectos/manifest.json`;
  - `modules/proyectos/mounts/reports_catalog.php`;
  - `docs/INFORMES_CATALOG_CONTRACT.md`;
  - `.voktty/plans/activos/plan-informes-extensible.md`.
- Verificación:
  - lint PHP y JSON;
  - smoke de proveedores core/Proyectos sobre SQLite;
  - smoke de exportación CSV/XLSX;
  - el validador global de manifests conserva fallos históricos fuera de este
    alcance.

- Fecha: 2026-08-03
- Área(s): App móvil / API staff / Facturación
- Impacto funcional:
  - se incorpora al plan de expansión una pasada funcional para convertir Flutter en companion operativo de módulos, con mapa de cobertura, renderers declarativos cerrados y selección por valor diario, permisos y contrato server-side;
  - `GET /staff/modules` devuelve ahora versión y operaciones móviles declaradas autorizadas para el grupo; Flutter conserva el descriptor y limita acciones de Fichador y partes/rutas según ese contrato, sin sustituir la autorización server-side;
  - las listas móviles de facturas, presupuestos y gastos incorporan búsqueda y filtros locales por estado o categoría, sin relajar los límites del contrato CRM;
  - los detalles de presupuestos y gastos permiten reintentar la carga cuando falla la red, y la edición de presupuestos se decide usando el estado actualizado recibido del CRM;
  - el envío de presupuestos ofrece reintento explícito desde el mensaje de error, manteniendo la acción limitada a los estados y permisos admitidos;
  - el plan de facturación incorpora como objetivo transversal una experiencia móvil táctil para consultar, editar y gestionar documentos según permisos, estados y límites del CRM;
  - Flutter ya puede crear borradores de factura con varias líneas y consultar su detalle;
  - el contrato modular staff incorpora `ui` declarativo para `list_v1`/`form_v1`, con límites cerrados de columnas/campos y referencias solo a operaciones autorizables;
  - Flutter incorpora un renderer genérico nativo para listas y formularios de módulos, con búsqueda, recarga, alta y edición online básica sin aceptar HTML, JavaScript ni rutas arbitrarias;
  - Flutter incorpora `MobileAsyncView` y `MobileSubmitButton` como shell común para carga, error, reintento y feedback táctil de guardado; se aplica a taller, módulos genéricos, facturas, presupuestos y gastos;
  - `MobileMutationRunner` evita mutaciones concurrentes en la ficha móvil del taller y traduce conflictos `409`, sesión y red a feedback recuperable antes de refrescar el detalle;
  - `taller_reparaciones` queda como piloto externo con `workshop_v1`: tablero diario, órdenes activas, piezas, entregas, órdenes sin responsable y vencidas, ficha, estados, planificación con responsable, recepción básica, notas y suministro de piezas desde Flutter;
  - el adaptador del taller aplica control de concurrencia para estado/planificación y bloquea escrituras sobre órdenes entregadas;
  - los borradores se pueden editar desde Flutter; el CRM recalcula importes y las rectificativas conservan motivo R1–R5 como metadato de revisión;
  - el formulario ofrece clientes del CRM y persiste `client_id`, manteniendo nombre/NIF como snapshot del borrador;
  - los presupuestos borrador se pueden editar desde Flutter, incluidos sus líneas y relación cliente/prospecto;
  - la edición de gastos conserva y reenvía todas las líneas existentes, evitando perder líneas adicionales;
  - el envío de presupuestos devuelve el estado `sent`, permite asunto/mensaje y reenvío explícito; Flutter lo refleja en el listado; las incidencias VERI*FACTU se diferencian visualmente en facturas;
  - el CRM calcula los totales y el desglose IVA en `VerifactuService`, evitando que la app móvil escriba directamente en `billing_invoices`;
  - se añade el detalle staff `GET /staff/fiscal-invoices/{id}`;
  - se añade `PUT /staff/fiscal-invoices/{id}` para editar únicamente borradores;
  - se añade `POST /staff/fiscal-invoices/{id}/rectification-draft` para abrir rectificativas R4 por diferencias desde una factura emitida;
  - la emisión de facturas o rectificativas, la anulación y la entrega fiscal continúan fuera de la app.
- Contratos afectados:
  - `src/Modulos/GestorModulos.php`;
  - `api/staff-openapi.json`;
  - `.voktty/domains/RUTAS_CONTRATOS.md`;
  - `app_android_flutter/lib/core/models/staff_mobile_module.dart`;
  - `app_android_flutter/lib/features/home/home_screen.dart`;
  - `app_android_flutter/lib/features/fichador/fichador_tab.dart`;
  - `app_android_flutter/lib/features/work_reports/work_reports_tab.dart`;
  - `app_android_flutter/lib/features/modules/generic_module_repository.dart`;
  - `app_android_flutter/lib/features/modules/generic_module_screen.dart`;
  - `app_android_flutter/lib/core/widgets/mobile_async_state.dart`;
  - `app_android_flutter/lib/core/widgets/mobile_mutation.dart`;
  - `.voktty/plans/revision/plan-expansion-app-android-flutter.md`;
  - `.voktty/plans/revision/mobile-external-modules-plan.md`;
  - `modules/taller_reparaciones/manifest.json`;
  - `modules/taller_reparaciones/api/staff_mobile.php`;
  - `modules/taller_reparaciones/README.md`;
  - `modules/taller_reparaciones/CHANGELOG.md`;
  - `app_android_flutter/lib/features/workshop/workshop_repository.dart`;
  - `app_android_flutter/lib/features/workshop/workshop_tab.dart`;
  - `.voktty/plans/revision/plan-facturacion-app-android-flutter.md`;
  - `.voktty/plans/INDICE.md`;
  - `api/resources/FiscalInvoicesResource.php`;
  - `src/Billing/Verifactu/VerifactuService.php`;
  - `api/index.php`;
  - `api/staff-openapi.json`;
  - `db/migrations/sqlite/20260721_000105_add_billing_rectification_link.sql`;
  - `db/migrations/mysql/20260803_000106_add_billing_client_link.sql`;
  - `db/migrations/sqlite/20260803_000106_add_billing_client_link.sql`;
  - `db/migrations/mysql/20260803_000107_protect_billing_client_link.sql`;
  - `api/resources/StaffResource.php`;
  - `src/Application/Service/CommercialDocumentService.php`;
  - `app_android_flutter/lib/features/budgets/budgets_tab.dart`;
  - `app_android_flutter/lib/features/budgets/budgets_repository.dart`;
  - `app_android_flutter/lib/features/budgets/budget.dart`;
  - `app_android_flutter/lib/features/expenses/expenses_tab.dart`;
  - `app_android_flutter/lib/features/invoices/invoices_tab.dart`;
  - `api/staff-openapi.json`.
- Verificación: esta ampliación no se ejecuta en este entorno por decisión del proyecto; queda pendiente revisar PHP/OpenAPI y compilar/probar Flutter en local.

- Fecha: 2026-08-02
- Área(s): Ayuda funcional / Frontend / Privacidad
- Impacto funcional:
  - la burbuja del asistente incorpora un botón visible para consultar privacidad, condiciones de uso y límites de la IA;
  - el panel explica finalidad readonly, posibles errores, prohibición de introducir secretos o datos innecesarios, tratamiento mediante el proveedor configurado y necesidad de verificación humana;
  - se enlaza la página pública `privacy.php` del tenant y se añade comportamiento accesible de diálogo/retorno/Escape.
- Contratos afectados:
  - `views/partials/crm_help/widget.php`;
  - `assets/js/crm-help.js`;
  - `assets/css/crm-help.css`;
  - no cambia el payload de `POST actions/help/chat.php` ni `/api/help/chat`.
- Verificación:
  - `node --check assets/js/crm-help.js`;
  - `php -l admin.php`;
  - `php -l views/partials/crm_help/widget.php`;
  - revisión de foco, cierre por Escape y enlace de privacidad.

- Fecha: 2026-08-02
- Área(s): Ayuda funcional / Seguridad multi-tenant / Runtime modular
- Impacto funcional:
  - las guías globales de módulos dejan de estar disponibles por defecto para todos los tenants;
  - el CRM calcula la disponibilidad con `GestorModulos` y la propaga como lista firmada en el token `crm-help`;
  - Labs filtra por slug antes de buscar y conserva separadas la documentación core y la documentación específica del tenant.
- Contratos afectados:
  - `src/Modulos/GestorModulos.php` añade `obtenerModulosAyudaDisponibles()`;
  - `src/Labs/LabsService.php` añade `help_modules` al token de ayuda;
  - `actions/help/chat.php` transmite la autorización modular;
  - `modules_lab/lib/lab/sso.ts`, `auth.ts`, `workspace.ts` y `help.ts` validan y aplican el filtro.
- Verificación:
  - `php -l` en los tres entrypoints PHP afectados;
  - prueba de firma y normalización de slugs;
  - prueba de índice aislado: 58 documentos sin autorización modular, 64 con `taller_reparaciones`.

- Fecha: 2026-08-02
- Área(s): Ayuda funcional / Modules Lab / Taller de Reparaciones
- Impacto funcional:
  - se documenta `taller_reparaciones` como primer módulo piloto del asistente con seis guías operativas en Markdown;
  - el build/sincronizador de Labs incorpora los documentos del módulo al corpus readonly y conserva rutas de navegación para aterrizar en las pantallas correspondientes;
  - se mejora la relevancia de consultas sobre presupuestos y cobros del taller mediante palabras clave específicas.
- Contratos afectados:
  - `modules/taller_reparaciones/help/*.md`;
  - `modules_lab/scripts/sync_training_docs.py`;
  - `modules_lab/docs/help/modules/taller_reparaciones/` como salida generada;
  - no cambia el payload de `GET|POST /api/help/chat`.
- Verificación:
  - `python -m py_compile modules_lab/scripts/sync_training_docs.py`;
  - sincronización reproducible;
  - carga de 64 documentos y búsquedas prioritarias de recepción, estados, presupuesto y cobro.

- Fecha: 2026-08-02
- Área(s): Ayuda CRM / Frontend / Seguridad de renderizado
- Impacto funcional:
  - las respuestas del asistente ya renderizan negritas, listas, títulos, código y enlaces Markdown en vez de mostrar sus asteriscos y marcadores;
  - el renderizador escapa el contenido y solo permite enlaces HTTPS o rutas internas controladas.
- Contratos afectados:
  - `assets/js/crm-help.js`;
  - `assets/css/crm-help.css`;
  - no cambia el payload de `POST actions/help/chat.php` ni `/api/help/chat`.
- Verificación:
  - `node --check assets/js/crm-help.js`;
  - comprobación del flujo de renderizado con respuesta Markdown y fuentes separadas.

- Fecha: 2026-08-02
- Área(s): Modules Lab / Build / Documentación
- Impacto funcional:
  - `modules_lab/build.bat` sincroniza el corpus documental antes de publicar la imagen de Labs;
  - se añade `modules_lab/build.sh` para Linux/macOS con Buildx multi-arquitectura cuando está disponible y fallback al builder clásico nativo cuando el host no tiene el plugin;
  - se mantiene separado el ciclo de build del CRM y el de Labs.
- Contratos afectados:
  - `modules_lab/build.bat`;
  - `modules_lab/build.sh`;
  - `modules_lab/docs/help/` se actualiza antes de entrar en el contexto Docker.
- Verificación:
  - `bash -n modules_lab/build.sh`;
  - sincronización documental y ejecución simulada del entrypoint con Docker sustituido por un stub seguro.

- Fecha: 2026-08-02
- Área(s): Ayuda funcional / Modules Lab / Documentación NexGestión
- Impacto funcional:
  - el asistente incorpora una selección de documentación ampliada de `docs/nexgestion-docs/` sin exponer documentación técnica, comercial, de partners, API privada ni leads;
  - los manuales de usuario, administración y portal se sincronizan con metadatos y se descomponen por secciones operativas para mejorar la respuesta a preguntas concretas;
  - se añaden filtros de audiencia y normalización de consultas conversacionales en español al índice readonly.
- Contratos afectados:
  - `modules_lab/scripts/sync_training_docs.py`;
  - `modules_lab/lib/lab/help.ts`;
  - `modules_lab/docs/help/nexgestion/` como salida generada;
  - `GET|POST /api/help/chat` consume el corpus publicado sin cambios de payload.
- Verificación:
  - `python -m py_compile modules_lab/scripts/sync_training_docs.py`;
  - sincronización reproducible;
  - búsquedas ejecutables para cliente, usuario, evento, recordatorio y funcionalidades.

- Fecha: 2026-08-02
- Area(s): Core UI / Topbar / CoreChat / Ayuda / Automatizaciones
- Impacto funcional:
  - las herramientas secundarias del topbar comparten ahora una caja óptica de 18px;
  - CoreChat deja de renderizarse a 24px y se alinea con campañas, tienda y ayuda;
  - Automatizar adopta el icono `workflow` y Ayuda el icono `circle-help`, con contraste y estados hover reforzados.
- Verificación:
  - `php -l admin.php`;
  - `php -l views/partials/corechat/launcher.php`;
  - comprobación de disponibilidad de `Workflow` y `CircleHelp` en Lucide local.

- Fecha: 2026-08-02
- Area(s): Core / Ayuda funcional / Modules Lab / Multi-tenant
- Impacto funcional:
  - se incorpora una burbuja global “Ayuda del CRM” en el topbar, al lado de CoreChat y antes de Campañas Email/Tienda de módulos;
  - la respuesta se basa en Markdown publicado, muestra fuentes y enlaza la pantalla aplicable, sin mutaciones ni conexión con Hermes/CoreChat;
  - el tenant y el usuario viajan mediante token efímero firmado con audiencia `crm-help`; el cliente no puede elegir el tenant;
  - “Ayuda y novedades” deja de aparecer en cuenta, ClickUp y Spotlight.
  - `actions/help/chat.php` queda reconocido por la puerta global de acciones directas; ya no devuelve 403 por no pasar por `router.php`.
- Contratos afectados:
  - `POST actions/help/chat.php`;
  - `GET|POST /api/help/chat` en `modules_lab`;
  - corpus canónico `docs/manuales/` y réplica `modules_lab/docs/help/`.
- Verificación:
  - `php -l` en entrypoints PHP;
  - lint dirigido y `npx tsc --noEmit` para el código de Labs;
  - smoke HTTP local 200, error seguro sin proveedor y token SSO firmado con tenant de prueba.

- Fecha: 2026-08-01
- Area(s): Control Plane / Onboarding público / Stripe Billing / Login tenant
- Impacto funcional:
  - se añade el enlace principal de alta pública para demo y tenant definitivo con slug elegido; el iframe queda como alternativa;
  - el demo no pide tarjeta, genera credenciales aleatorias y conserva el mismo tenant para el pago posterior;
  - las invitaciones directas pasan a pago inmediato con los datos completos del tenant;
  - el enlace Stripe de la factura se envía por email y el login del CRM lo muestra tras el bloqueo;
  - el worker suspende al día siguiente del trial y purga demos tras 15 días bloqueadas, cancelando antes la suscripción Stripe.
- Contratos afectados:
  - migración `docker/control_plane/migrations/mysql/20260801_0020_public_self_service_trials.sql`;
  - `GET|POST /order`, `POST /stripe/webhook` y `POST /api/v1/tenant/billing/access`;
  - `src/Marketplace/ControlPlaneClient.php` y `login.php`;
  - variables `CP_PUBLIC_TRIAL_BLOCK_DELAY_DAYS`, `CP_PUBLIC_DEMO_RETENTION_DAYS` y `CP_PUBLIC_TRIAL_REMINDER_DAYS`.
- Verificación:
  - `PYTHONPATH=docker/control_plane python -m unittest discover -s docker/control_plane/tests -p 'test_*.py'` (53 OK);
  - `python -m py_compile` del Control Plane y parseo de `public_order.html`;
  - `php -l` en `login.php` y `src/Marketplace/ControlPlaneClient.php`.

- Fecha: 2026-08-01
- Area(s): Control Plane / Facturación Stripe / Gestión de tenants
- Impacto funcional:
  - los tenants creados como `admin_courtesy` pueden recibir una oferta privada con importe personalizado por tenant;
  - la oferta admite cuota recurrente mensual, pago único o ambos, y genera Products/Prices privados en Stripe sin modificar el catálogo global;
  - el cliente paga inmediatamente mediante Checkout, el webhook activa el tenant y la cuota recurrente queda gestionable desde el portal Stripe;
  - el enlace caduca en 23 horas, se recuerda automáticamente durante las últimas 6 horas y la cortesía se suspende tras 15 días sin pago.
- Contratos afectados:
  - migración `docker/control_plane/migrations/mysql/20260801_0019_private_courtesy_billing.sql`;
  - rutas admin de creación y reenvío de oferta privada;
  - webhook `/stripe/webhook`, worker de ciclo billing y UI de Tenants;
  - variables `CP_PRIVATE_BILLING_GRACE_DAYS`, `CP_PRIVATE_BILLING_REMINDER_HOURS` y `CP_PRIVATE_BILLING_LINK_TTL_HOURS`.
- Verificacion:
  - `PYTHONPATH=docker/control_plane python -m unittest discover -s docker/control_plane/tests -p 'test_billing.py'` (40 OK);
  - `python -m py_compile` del Control Plane y parseo de `admin.html`;
  - `php -l` sobre `StripeProvider.php`, `PaymentEngine.php` y `payments_webhook.php`.

- Fecha: 2026-08-01
- Area(s): Control Plane / Autenticación / Gestión de tenants
- Impacto funcional:
  - el Control Plane incorpora recuperación de contraseña para superadmins, admins globales y partners mediante `/forgot-password` y `/reset-password`;
  - se añade la migración MySQL `20260801_0018_password_reset_tokens.sql`, con tokens hashados, expiración, uso único e invalidación de solicitudes anteriores;
  - la solicitud incorpora CSRF, honeypot y Turnstile cuando está habilitado, y conserva respuesta neutra para evitar enumeración de cuentas;
  - la recuperación de staff y portal tenant ya existente queda documentada como la capacidad equivalente del CRM.
- Contratos afectados:
  - `.voktty/domains/RUTAS_CONTRATOS.md` añade las rutas de recuperación del Control Plane;
  - `.voktty/domains/DATOS_MIGRACIONES.md` registra la tabla nueva y su ownership;
  - `docker/control_plane/README.md` documenta configuración, SMTP y operación.
- Verificación:
  - `python -m unittest discover -s docker/control_plane/tests -p 'test_*.py'` (49 OK);
  - `python -m py_compile` del Control Plane;
  - `php -l` en `login.php`, `portal.php`, `forgot_password.php`, `reset_password.php` y `src/Auth/password_reset.php`.

- Fecha: 2026-07-31
- Area(s): Core UI / Runtime modular
- Impacto funcional:
  - el sidebar ClickUp recibe enlaces básicos para todo módulo externo desde sus vistas `menu:true`, con un máximo de seis y filtrado por permiso;
  - los manifiestos pueden sustituir ese fallback mediante `clickup_show.links`, limitado a vistas propias declaradas.
- Contratos afectados:
  - manifiesto modular `clickup_show.links`, validación local y validación de paquetes ZIP.
- Verificacion:
  - `php scripts/validate_module_manifests.php` (64 manifests).

- Fecha: 2026-07-31
- Area(s): API / Contratos multisuperficie
- Impacto funcional:
  - el contrato OpenAPI externo publicado en `/api/openapi.json` compone ya la base histórica y su extensión, sin cambiar las URLs de `/api/v1`;
  - agentic, staff y portal disponen de contratos separados, y el auditor estricto comprueba cobertura total de las 325 operaciones registradas.
- Contratos afectados:
  - documentación y validación API externa, agentic, staff y portal.
- Verificacion:
  - `php scripts/audit_api_openapi.php --strict --audience=external`;
  - `php scripts/audit_api_openapi.php --strict --audience=agent`;
  - `php scripts/audit_api_openapi.php --strict --audience=staff`;
  - `php scripts/audit_api_openapi.php --strict --audience=portal`.

- Fecha: 2026-07-23
- Area(s): Arquitectura documental / Framework de desarrollo
- Impacto funcional:
  - `PROMPTS` se reorganiza como base de conocimiento portable: arquitectura, dominios, continuidad, planes, referencias y archivo tienen ownership explícito.
  - `iniciar.txt` obliga a buscar y reutilizar capacidades del framework antes de crear código, y a elevar/documentar lo transversal en vez de duplicarlo por pantalla o módulo.
  - el mapa técnico vivo pasa a `.voktty/architecture/MAPA_TECNICO.md`; la política de reutilización vive en `.voktty/architecture/FRAMEWORK.md`.
  - la actualización documental deja de depender de un prompt manual y se activa por el impacto real de rutas, contratos, datos, servicios, permisos o integraciones.
- Contratos afectados:
  - navegación y mantenimiento de la base documental compartida entre IAs.
- Archivos clave:
  - `.voktty/INIT.md`
  - `.voktty/INDEX.md`
  - `.voktty/architecture/MAPA_TECNICO.md`
  - `.voktty/architecture/FRAMEWORK.md`
  - `.voktty/plans/INDICE.md`
- Verificacion:
  - `powershell -File PROMPTS/verificar_base_conocimiento.ps1`.

- Fecha: 2026-07-22
- Area(s): Core UI / Theme V2 / Catálogo de temas
- Impacto funcional:
  - se incorpora `forge` como nuevo tema V2 claro y corporativo, inspirado en la web pública de ForgeNEX;
  - el tema extiende el catálogo global con una identidad de navegación navy, CTA rojo ladrillo y superficies blancas limpias para staff, portal y superficies públicas compatibles.
- Verificacion:
  - pendiente validación automática con `php tests/themes_contract_test.php` y `php tests/theme_studio_test.php`;
  - pendiente comprobación visual manual tras activarlo en shell y portal.

- Fecha: 2026-07-22
- Area(s): Portal cliente / Facturación
- Impacto funcional:
  - la descarga de facturas desde `portal.php?portal_billing_download=...` deja de invocar clases inexistentes y pasa a usar los renderers reales cargados por el core de facturación;
  - el portal ya no debería caer en error 500 fatal al abrir una factura válida del cliente activo.
- Verificacion:
  - `php -l portal.php` OK;
  - verificada la discrepancia de clases: existen `BillingDocumentRenderer` y `BillingDocumentContext`, no `App\\Billing\\DocumentRenderer` ni `App\\Billing\\DocumentContext`;
  - pendiente prueba manual de descarga en portal con una factura real vinculada.

- Fecha: 2026-07-22
- Area(s): Build / Control Plane / Catálogo de módulos
- Impacto funcional:
  - el exportador del catálogo del Control Plane ignora ya módulos internos de plantilla antes de validar slugs duplicados, evitando que clones accidentales de `modulo-prueba` bloqueen el build;
  - `build.bat` prepara su directorio con `pushd "%~dp0"` y deja de romperse al invocarse desde rutas UNC o shares montados.
- Verificacion:
  - `python docker/export_module_catalog.py` OK;
  - validada la fase previa del batch desde `Y:\\proyectos\\webs\\www\\crm_dehesa` con `sync_tenant_env_template.py` + `export_module_catalog.py` en contexto `cmd`.

- Fecha: 2026-07-22
- Area(s): Core UI / Theme V2 / Dashboard carriers
- Impacto funcional:
  - la receta `elevated` del runtime deja también de imponer fondo y sombra de tarjeta sobre `data-layout-item` que son heroes reales de módulo;
  - un bloque como `erpd-hero` vuelve a usar su propia superficie visual en temas claros, evitando paneles blancos gigantes sobre dashboards externos.
- Verificacion:
  - `php tests/themes_contract_test.php` OK;
  - pendiente recarga visual de `admin.php?view=erp_log_dashboard` con `nexo-foundation`.

- Fecha: 2026-07-22
- Area(s): Core UI / Theme V2 / Dashboard carriers
- Impacto funcional:
  - la receta `elevated` del runtime ya no vuelve transparentes los `data-layout-item` que son heroes reales de módulo;
  - `ERP Dashboard` recupera su bloque hero en `nexo-foundation`, evitando que el contenedor pierda el fondo y se vea “lavado” mientras otros temas oscuros sí conservaban la superficie.
- Verificacion:
  - `php tests/themes_contract_test.php` OK;
  - pendiente recarga visual de `admin.php?view=erp_log_dashboard` con `nexo-foundation`.

- Fecha: 2026-07-22
- Area(s): ERP externo / Dashboard / Render inicial
- Impacto funcional:
  - `erp_logistica_ventas` ya no renderiza su dashboard principal con opacidad cero y eventos bloqueados en el primer paint;
  - se elimina un estado inicial oculto que no tenía script de activación asociado y que provocaba el efecto visual de interfaz “lavada” en toda la pantalla.
- Verificacion:
  - `php -l modules/erp_logistica_ventas/views/dashboard.php` OK;
  - pendiente recarga manual de `admin.php?view=erp_log_dashboard` para confirmar visibilidad completa del contenedor.

- Fecha: 2026-07-22
- Area(s): ERP externo / Dashboard / UI
- Impacto funcional:
  - el dashboard principal de `erp_logistica_ventas` deja de depender para su hero y KPIs de utilidades claras translúcidas e inline gradients que se lavaban bajo `nexo-foundation`;
  - el hero fija ahora pill, CTA secundaria, CTA ghost y tarjetas laterales con estilos propios del módulo para conservar contraste sobre fondo azul;
  - las cuatro KPI cards pasan de estilos inline a variantes tonales explícitas, reduciendo blanco sobre blanco en temas claros.
- Verificacion:
  - `php -l modules/erp_logistica_ventas/views/dashboard.php` OK;
  - pendiente comprobación visual manual en `admin.php?view=erp_log_dashboard` con `nexo-foundation`.

- Fecha: 2026-07-22
- Area(s): Core UI / Theme V2 / Tema stock
- Impacto funcional:
  - `nexo-foundation` gana más separación entre `canvas`, `card`, `sunken` y `border`, manteniendo su look claro y plano pero evitando paneles y chips demasiado lavados;
  - el tema stock endurece ligeramente los tonos de texto secundarios y bordes para que las utilidades legacy corregidas por el runtime no queden visualmente blancas sobre blanco;
  - `card`, `topbar` y `toast` consumen ahora bordes/sombras más contenidas y consistentes con la nueva jerarquía.
- Verificacion:
  - pendiente de comprobación visual manual en `Configuración`, `Notas`, tablas filtradas y overlays usando `nexo-foundation`;
  - validación automática prevista con `php tests/themes_contract_test.php` y `php tests/theme_studio_test.php`.

- Fecha: 2026-07-22
- Area(s): Core UI / Theme V2 / Administración / CoreChat
- Impacto funcional:
  - el shell de `Configuración` deja de mostrar contador, toggle y botones laterales pálidos en temas oscuros; ahora consumen superficie, borde y tinta del tema activo;
  - el launcher flotante de CoreChat abandona el relleno fijo claro y pasa a una cápsula tematizada con borde y hover coherentes con la paleta del tenant.
- Verificacion:
  - pendiente de comprobación visual sobre `motor-bike` en `Configuración > Módulos` y sobre el FAB global de CoreChat.

- Fecha: 2026-07-22
- Area(s): Core UI / Theme V2 / Compatibilidad dark
- Impacto funcional:
  - el runtime V2 absorbe mejor superficies legacy claras dentro del workspace y overlays: `bg-white`, variantes translúcidas y textos `slate-*` pasan a usar tokens del tema activo;
  - slideover, context menus y hover cards respetan mejor el contraste del tema cuando su contenido interno venía con utilidades claras heredadas;
  - `Notas` elimina el gradiente KPI blanco hardcodeado y deja sus tarjetas resumen en manos de los tokens del tema.
- Verificacion:
  - pendiente de comprobación visual en `motor-bike` sobre `Notas`, slideover de correo y menús contextuales.

- Fecha: 2026-07-22
- Area(s): Core UI / Theme V2 / Catálogo de temas
- Impacto funcional:
  - se incorpora `motor-bike` como tema nativo V2 seleccionable desde el catálogo existente, sin introducir rutas, permisos ni lógica nueva de activación;
  - la identidad visual replica un storefront de motocross: navegación negro-azulada, acento turquesa, superficies oscuras de alto contraste e inputs/cards más técnicos;
  - el tema declara foundations, semántica, componentes, recetas y layout, por lo que su estilo se propaga a staff, portal y superficies públicas que ya consumen Theme V2.
- Verificacion:
  - pendiente de validación funcional con `php tests/themes_contract_test.php` y `php tests/theme_studio_test.php` tras añadir el JSON al catálogo.

- Fecha: 2026-07-19
- Area(s): Core / Autenticación / Aplicaciones NEXGestion
- Impacto funcional:
  - staff y cliente disponen de un QR de configuración de tenant desde sus respectivas pantallas de acceso; Apps lo muestra de forma permanente junto a la URL manual;
  - el contrato `nexgestion.tenant-config` solo transporta URL, nombre y versión, por lo que el login sigue requiriendo correo y contraseña y no se expone ningún secreto;
  - `admin.php?view=apps` pasa a presentar NEXGestion CRM y los enlaces oficiales de Windows y Google Play.
- Verificacion:
  - `php -l src/Mobile/TenantQrConfig.php views/partials/_tenant_qr.php login.php portal.php views/apps.php` OK;
  - `php tests/tenant_qr_config_test.php` OK.
  - la validación Flutter queda pendiente en este entorno: no dispone de los binarios `flutter`/`dart` para ejecutar `pub get`, tests o análisis.
  - corrección posterior: el QR prioriza la URL de la petición actual y el modal centra el código, con enlaces para Google Play y Windows.

- Fecha: 2026-07-19
- Area(s): API / App móvil / Portal cliente
- Impacto funcional:
  - cada destino móvil guarda una audiencia única `staff|portal`, elegida al configurarlo y no durante cada login;
  - el portal móvil autentica por contrato y token propios, sin reutilizar sesión ni endpoints del equipo;
  - el portal móvil incorpora resumen de soporte y tickets propios; el cliente se resuelve siempre desde el token `prt_`, sin aceptar `client_id` desde la app.
  - el portal móvil incorpora Knowledge readonly a partir de los grants ya existentes; el móvil recibe texto y pasos, no HTML enriquecido.
  - el chat móvil expone solo topics compartidos de CoreChat y publica textos usando el actor cliente validado por el token portal.
  - presupuestos del portal móvil se consultan y detallan por FK directa de cliente; no se expone factura hasta unificar su política de pertenencia con el portal web.
- Verificacion:
  - `php -l api/PortalSession.php api/resources/PortalResource.php api/index.php` OK.
  - `git diff --check` sobre los cambios de portal OK.

- Fecha: 2026-07-19
- Area(s): Core UI / Theme V2 / Accesibilidad
- Impacto funcional:
  - el resolvedor de temas normaliza el color de primer plano contra la superficie concreta de cada control, manteniendo paleta, fondos y recetas del tema;
  - botones, navegación, inputs, tarjetas, tablas, modales, desplegables, toasts, tooltips y estados dejan de heredar texto ilegible en temas claros, oscuros o de alto croma;
  - el contrato automático verifica contraste WCAG AA (4.5:1) para todos los temas instalados.
- Verificacion:
  - `php tests/themes_contract_test.php` OK;
  - `php tests/theme_studio_test.php` OK.

- Fecha: 2026-07-19
- Area(s): Core UI / Navegación ClickUp / Theme V2
- Impacto funcional:
  - Nexo Foundation define el rail lateral oscuro corporativo `#04132C`, preservando las superficies de trabajo claras;
  - los flyouts de navegación de ClickUp se elevan sobre el workspace en rail compacto y expandido; calculan si deben abrir hacia arriba o abajo y limitan su altura al viewport con scroll interno; el activo queda oscuro, con borde azul e icono blanco para evitar azul sobre azul.
- Verificacion:
  - `php -l views/sidebar_clickup.php` OK;
  - `php tests/themes_contract_test.php` OK.

- Fecha: 2026-07-19
- Area(s): Core UI / Theme V2 / Nexo Foundation
- Impacto funcional:
  - se incorpora la receta genérica `card=elevated`, que separa widgets claros mediante borde tenue y sombra corta;
  - Nexo Foundation la adopta en sus dashboards para sustituir el contorno dominante por una composición empresarial más sobria;
  - los portadores de grid sin superficie propia permanecen transparentes, evitando dobles fondos, picos y halos alrededor de widgets internos.
- Verificacion:
  - `php tests/themes_contract_test.php` OK;
  - `php tests/theme_studio_test.php` OK.

- Fecha: 2026-07-18
- Area(s): Core UI / Calidad / Extensibilidad
- Impacto funcional:
  - se incorpora un guardrail ejecutable para contratos CoreList;
  - se documenta la adopción del estándar por módulos externos sin copiar runtime ni lógica de dominio.
- Verificacion:
  - `php tools/refactor-audit/core-list-guard.php --files=views/tickets.php,views/tareas.php,views/prospectos.php,views/propuestas_presupuestos.php` OK;
  - `php tests/core_list_contract_test.php` OK;
  - `php tests/core_list_view_contract_test.php` OK;
  - `node --check assets/js/core-list.js` OK.

- Fecha: 2026-07-18
- Area(s): Core UI / Propuestas y Presupuestos / Refactor
- Impacto funcional:
  - la tabla de presupuestos adopta CoreList para sus paneles y columnas;
  - no cambian el editor, cálculos, PDF, envío, estado ni paginación local.
- Verificacion:
  - `php -l views/propuestas_presupuestos.php` OK;
  - `node --check assets/js/core-list.js` OK;
  - `php tests/core_list_contract_test.php` OK;
  - baseline dirigido: `storage/reports/core-ui-propuestas-pilot.*`.

- Fecha: 2026-07-18
- Area(s): Core UI / Prospectos / Refactor
- Impacto funcional:
  - Prospectos adopta `CoreList` para los paneles de filtros/columnas y sus cinco columnas principales;
  - se preservan acciones masivas, etiquetas, filtros de completitud, seguimiento, detalle y preferencias de servidor.
- Verificacion:
  - `php -l views/prospectos.php` OK;
  - `node --check assets/js/core-list.js` OK;
  - `php tests/core_list_contract_test.php` OK;
  - baseline dirigido: `storage/reports/core-ui-prospectos-pilot.*`.

- Fecha: 2026-07-18
- Area(s): Core UI / Tareas / Refactor
- Impacto funcional:
  - el modo lista de Tareas adopta `CoreList` para paneles y visibilidad de columnas;
  - no se modifican Kanban, Plan, edición inline, asignaciones, etiquetas, consultas ni endpoints HTMX;
  - la preferencia de columnas y orden continúa en `tasks_grid_view_v1`.
- Verificacion:
  - `php -l views/tareas.php` OK;
  - `node --check assets/js/core-list.js` OK;
  - `php tests/core_list_contract_test.php` OK;
  - baseline dirigido: `storage/reports/core-ui-tareas-pilot.*`.

- Fecha: 2026-07-18
- Area(s): Core UI / Tickets / Refactor
- Impacto funcional:
  - el listado de Tickets adopta el contrato `CoreList` para paneles y columnas visibles;
  - conserva URLs, acciones, filtros, orden, etiquetas, seleccion masiva y preferencias de servidor;
  - el estado del panel de filtros se conserva de forma declarativa en navegador.
- Verificacion:
  - `php -l` OK en `views/tickets.php` y partials de tabla;
  - `node --check assets/js/core-list.js` OK;
  - `php tests/core_list_contract_test.php` OK;
  - baseline dirigido: `storage/reports/core-ui-tickets-pilot.*`.

- Fecha: 2026-07-14
- Area(s): Core / Formularios / Arquitectura
- Impacto funcional:
  - `Formularios` deja de ser modulo externo y pasa a capacidad core no desinstalable con slug nativo `formularios`.
  - se conservan sin ruptura las mismas superficies funcionales:
    - `admin.php?view=formularios_submissions`
    - `admin.php?view=formularios_manage`
    - `admin.php?view=formularios_builder&id={id}`
    - `router.php?public_alias=formularios/form&token={token}`
  - el ownership tecnico se mueve a:
    - `src/Forms/lib.php`
    - `views/formularios/*`
    - `actions/formularios/*`
    - `mounts/formularios_client_panel.php`
    - `mounts/formularios_prospect_panel.php`
    - `public/formularios_form.php`
  - el modulo deja de depender de `manifest.json`, instalación o posibilidad de desinstalación accidental en producción.
- Verificacion:
  - `php -l` OK en `src/Forms/lib.php`
  - `php -l` OK en `src/Modulos/GestorModulos.php`
  - `php -l` OK en `views/formularios/*`
  - `php -l` OK en `actions/formularios/*`
  - `php -l` OK en `mounts/formularios_*`
  - `php -l public/formularios_form.php` => OK.

- Fecha: 2026-07-14
- Area(s): Core / Formularios / UX staff / Datos
- Impacto funcional:
  - `Gestionar formularios` y `Formularios recibidos` abandonan la tabla básica inicial y pasan al patrón visible estándar del CRM.
  - ambas vistas ganan:
    - toolbar con `Filtros`, `Orden`, `Columnas`, `Restablecer vista`,
    - footer fuera de card con paginación,
    - acciones hover por fila,
    - filtros cliente-side de primera pasada,
    - columnas visibles configurables en runtime.
  - `Gestionar formularios` añade edición inline de:
    - responsable (`mod_forms.owner_user_id`)
    - estado (`draft|published|archived`)
  - `Formularios recibidos` añade edición inline de:
    - asignado (`mod_form_submissions.assigned_user_id`)
    - estado (`received|reviewed|archived`)
  - nuevas acciones internas:
    - `POST router.php?view=formularios_manage&action=update_form_meta`
    - `POST router.php?view=formularios_submissions&action=update_submission_meta`
- Impacto de datos:
  - `src/Forms/lib.php` crea bajo demanda si faltan:
    - `mod_forms.owner_user_id`
    - `mod_form_submissions.assigned_user_id`
    - `mod_form_submissions.updated_at`
- Verificacion:
  - `php -l src/Forms/lib.php` => OK.
  - `php -l actions/formularios/update_form_meta.php` => OK.
  - `php -l actions/formularios/update_submission_meta.php` => OK.
  - `php -l views/formularios/manage.php` => OK.
  - `php -l views/formularios/submissions.php` => OK.
  - `php -l src/Modulos/GestorModulos.php` => OK.

- Fecha: 2026-07-14
- Area(s): Core / Formularios / UX staff / Correo
- Impacto funcional:
  - `Gestionar formularios` refuerza el patrón de `tareas` en lista:
    - `Estado` pasa a badge/select vivo por color,
    - las acciones hover quedan visibles en reposo y ganan más peso visual,
    - `Copiar` usa la CTA del tema/tenant.
  - la bandeja añade ya envío directo por correo desde cada fila:
    - nuevo modal flotante staff para indicar email destino,
    - envío HTML con botón CTA al formulario público,
    - si el formulario aún no tenía enlace público, el backend lo crea automáticamente antes de enviar.
  - nuevo contrato interno:
    - `POST router.php?view=formularios_manage&action=send_public_link_email`
- Archivos clave:
  - `views/formularios/manage.php`
  - `actions/formularios/send_public_link_email.php`
  - `src/Modulos/GestorModulos.php`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`

- Fecha: 2026-07-15
- Area(s): Core / Formularios / API / Agent API
- Impacto funcional:
  - `formularios` gana ya una superficie REST y agentic propia, alineada con el patrón del core.
  - nueva REST:
    - `/api/v1/forms/*`
    - `/api/v1/form-submissions/*`
  - nuevas capacidades:
    - listar plantillas
    - crear/editar/eliminar/duplicar formularios
    - publicar formularios y generar enlaces públicos
    - leer envíos recibidos
    - cambiar estado/asignado de envíos
    - vincular manualmente un envío a `client` o `prospect`
  - los agentes y orquestadores tipo n8n ya no dependen de pantallas HTMX ni del HTML staff para operar sobre formularios.
  - las respuestas de detalle devuelven `schema_snapshot`, `answers`, `summary` y `answer_items`, dejando el dominio listo para automatización semántica.
- Scopes nuevos:
  - `forms:read`
  - `forms:write`
  - `forms:publish`
  - `forms:responses:read`
  - `forms:responses:write`
- Archivos clave:
  - `src/Forms/lib.php`
  - `src/Forms/FormsDomainService.php`
  - `api/resources/FormsResource.php`
  - `api/index.php`
  - `src/Agent/AgentScopeResolver.php`
  - `api/resources/CapabilitiesResource.php`
  - `src/Agent/AgentManifestRegistry.php`
  - `src/Agent/AgentActionService.php`
  - `PROMPTS/docs/API.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
- Verificacion:
  - `php -l src/Forms/lib.php` => OK.
  - `php -l src/Forms/FormsDomainService.php` => OK.
  - `php -l api/resources/FormsResource.php` => OK.
  - `php -l api/index.php` => OK.
  - `php -l src/Agent/AgentScopeResolver.php` => OK.
  - `php -l api/resources/CapabilitiesResource.php` => OK.
  - `php -l src/Agent/AgentManifestRegistry.php` => OK.
  - `php -l src/Agent/AgentActionService.php` => OK.

- Fecha: 2026-07-15
- Area(s): Core / Formularios / API / Public links
- Impacto funcional:
  - el normalizador del schema de `formularios` ya tolera payloads generados por IA/API con `options` complejas.
  - se aceptan opciones como:
    - escalares simples,
    - arrays con `label`, `value`, `text`, `name` o `title`,
    - JSON serializado,
    - texto multilínea.
  - esto evita que checkbox, radio y select públicos muestren literales `Array`.
  - la generación de `public_url` de formularios prioriza:
    - `CRM_PUBLIC_BASE_URL`
    - `settings.crm_public_base_url`
    - host/origen HTTP real del tenant actual
  - con ello se evita que el enlace copiado herede `business_website` corporativo cuando el tenant vive en otro dominio como `*.nexgestion.es`.
- Archivos clave:
  - `src/Forms/lib.php`
  - `PROMPTS/docs/API.md`
- Verificacion:
  - `php -l src/Forms/lib.php` => OK.

- Fecha: 2026-07-15
- Area(s): Core / Formularios / Permisos / Notificaciones
- Impacto funcional:
  - cada nueva respuesta pública de formulario dispara notificación staff por:
    - campana interna `core_notify`
    - correo saliente, si el tenant tiene SMTP operativo
  - las notificaciones se envían solo a usuarios staff con acceso al módulo y permiso efectivo sobre `formularios_submissions`.
  - el constructor y las bandejas respetan ya permisos visibles en interfaz:
    - `formularios_builder.ver|crear|editar|gestionar`
    - `formularios_manage.ver|editar|eliminar|gestionar`
    - `formularios_submissions.ver|editar|eliminar|gestionar`
  - la vista de constructor entra en modo solo lectura si el usuario solo puede ver.
  - compartir enlaces públicos y envío por correo requieren ya `formularios_manage.gestionar`.
  - publicar formularios desde el constructor requiere ya `formularios_builder.gestionar`.
- Archivos clave:
  - `src/Forms/lib.php`
  - `actions/formularios/save_form.php`
  - `actions/formularios/update_form_meta.php`
  - `actions/formularios/save_public_link.php`
  - `actions/formularios/send_public_link_email.php`
  - `views/formularios/manage.php`
  - `views/formularios/submissions.php`
  - `views/formularios/builder.php`
- Verificacion:
  - `php -l src/Forms/lib.php` => OK.
  - `php -l actions/formularios/*.php` => OK en archivos tocados.
  - `php -l views/formularios/*.php` => OK.

- Fecha: 2026-07-14
- Area(s): Modulos externos / Formularios / CRM / Superficie publica
- Impacto funcional:
  - nace el nuevo modulo externo `formularios` con foco en formularios publicos simples construidos desde staff.
  - la landing del modulo arranca en `Formularios recibidos`, no en el builder:
    - `admin.php?view=formularios_submissions`
  - el staff dispone ademas de:
    - `admin.php?view=formularios_manage`
    - `admin.php?view=formularios_builder&id={id}`
  - el builder inicial se fija como constructor vertical por bloques, sin page-builder libre.
  - el modulo ya soporta:
    - plantillas base editables,
    - guardado de versiones,
    - publicacion por enlace,
    - recepcion publica de respuestas,
    - asociacion automatica por email con `clients` o `prospects`,
    - mounts contextuales en ficha de cliente y prospecto.
  - garantia de persistencia historica:
    - cada envio guarda `schema_snapshot_json` y `answers_json`,
    - archivar el formulario no rompe las respuestas ya recibidas.
- Archivos clave:
  - `modules/formularios/manifest.json`
  - `modules/formularios/lib.php`
  - `modules/formularios/views/submissions.php`
  - `modules/formularios/views/manage.php`
  - `modules/formularios/views/builder.php`
  - `modules/formularios/public/form.php`
  - `PROMPTS/proyectotecnico.txt`
  - `PROMPTS/docs/MODULOS.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
- Verificacion:
  - `php -l` OK sobre todos los PHP de `modules/formularios`
  - `php -l modules/formularios/public/form.php` => OK.

- Fecha: 2026-07-12
- Area(s): Core / Calendario / UX / FullCalendar
- Impacto funcional:
  - el modal de creacion/edicion del calendario core pasa a un layout de trabajo en dos zonas:
    - formulario principal,
    - preview viva del evento dentro del mismo modal.
  - la preview usa FullCalendar embebido y se recalcula al vuelo al cambiar:
    - titulo,
    - fechas,
    - duracion,
    - color,
    - tipo,
    - contacto enlazado.
  - los eventos core ganan icono persistido y personalizable con libreria cerrada de iconos Lucide.
  - el icono elegido viaja ya en todo el flujo:
    - alta,
    - edicion,
    - feed del calendario,
    - render del propio calendario,
    - preview del modal.
  - si la tabla `core_calendar_events` aun no tenia columna `icon`, el servicio del calendario la crea bajo demanda para mantener compatibilidad con instalaciones ya desplegadas.
- Archivos clave:
  - `views/calendario_fullcalendar.php`
  - `src/Application/Service/CalendarService.php`
  - `src/Calendar/calendar_events.php`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/docs/DATOS_MIGRACIONES.md`
- Verificación:
  - `php -l views/calendario_fullcalendar.php` => OK.
  - `php -l src/Application/Service/CalendarService.php` => OK.
  - `php -l src/Calendar/calendar_events.php` => OK.

- Fecha: 2026-07-09
- Area(s): Core / Knowledge / Documentacion operativa
- Impacto funcional:
  - nace una nueva capacidad core de base de conocimiento bajo `admin.php?view=knowledge`.
  - el modelo fundacional del dominio queda fijado como:
    - `biblioteca -> artículo -> página`
  - la primera iteración deja ya:
    - schema propio bajo demanda,
    - permisos granulares `knowledge.*`,
    - entrada de navegación core,
    - bandeja `Lista` con patrón visual unificado del CRM,
    - CRUD inicial de bibliotecas, artículos y páginas.
  - se reserva ya estructura para siguientes fases:
    - pasos
    - tags
    - revisiones
    - adjuntos
    - actividad
    - acceso portal
  - esta pasada no abre todavía ni portal readonly ni API/acciones agenticas; solo deja la base staff del dominio.
- Archivos clave:
  - `views/knowledge.php`
  - `actions/knowledge/_knowledge_utils.php`
  - `actions/knowledge/*.php`
  - `router.php`
  - `src/Modulos/GestorModulos.php`
  - `views/sidebar_menu.php`
  - `PROMPTS/proyectotecnico.txt`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
- Verificación:
  - `php -l` OK sobre `views/knowledge.php`
  - `php -l` OK sobre `actions/knowledge/*`
  - `php -l` OK sobre `router.php`
  - `php -l` OK sobre `src/Modulos/GestorModulos.php`

- Fecha: 2026-07-09
- Area(s): Core / Knowledge / UX operativa
- Impacto funcional:
  - `knowledge` deja de ser solo base estructural y activa ya herramientas operativas staff:
    - editor real de página con `CoreRichEditor`,
    - pasos persistidos por página,
    - tags de página,
    - miembros por biblioteca y artículo,
    - adjuntos con `CoreFilePond`,
    - descarga segura de adjuntos.
  - editar página guarda snapshot previo en `knowledge_page_revisions`, dejando el dominio preparado para una UI posterior de revisiones/restauración.
  - el contrato interno de `knowledge` se amplía con:
    - `save_steps_bulk`
    - `save_tags`
    - `save_book_members`
    - `save_article_members`
    - `upload_attachment`
    - `download_attachment`
- Archivos clave:
  - `views/knowledge.php`
  - `actions/knowledge/_knowledge_utils.php`
  - `actions/knowledge/save_steps_bulk.php`
  - `actions/knowledge/save_tags.php`
  - `actions/knowledge/save_book_members.php`
  - `actions/knowledge/save_article_members.php`
  - `actions/knowledge/upload_attachment.php`
  - `actions/knowledge/download_attachment.php`
  - `router.php`
  - `PROMPTS/proyectotecnico.txt`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
- Verificación:
  - `php -l` OK sobre nuevas actions de `knowledge`
  - `php -l` OK sobre `views/knowledge.php`
  - `php -l` OK sobre `router.php`

- Fecha: 2026-07-09
- Area(s): Core / Knowledge / Portal cliente
- Impacto funcional:
  - `knowledge` abre ya lectura readonly en `portal.php` para clientes autenticados con grants explícitos por cliente.
  - staff puede publicar por cliente a nivel:
    - biblioteca completa
    - artículo concreto
  - el portal resuelve navegación `biblioteca -> artículo -> página`, búsqueda, tags, pasos y descarga de adjuntos.
  - el control de acceso real exige siempre combinación:
    - grant en `knowledge_portal_access`
    - contenido `published`
    - visibilidad `portal_shared`
- Archivos clave:
  - `portal.php`
  - `views/knowledge.php`
  - `actions/knowledge/_knowledge_utils.php`
  - `actions/knowledge/save_book_portal_access.php`
  - `actions/knowledge/save_article_portal_access.php`
  - `router.php`
  - `PROMPTS/proyectotecnico.txt`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
- Verificación:
  - `php -l portal.php` => OK.
  - `php -l views/knowledge.php` => OK.
  - `php -l actions/knowledge/_knowledge_utils.php` => OK.
  - `php -l actions/knowledge/save_book_portal_access.php` => OK.
  - `php -l actions/knowledge/save_article_portal_access.php` => OK.
  - `php -l router.php` => OK.

- Fecha: 2026-07-09
- Area(s): Core / Knowledge / API / Agent API
- Impacto funcional:
  - nace una capa compartida `KnowledgeDomainService` para exponer el dominio documental desde fuera sin duplicar reglas de negocio.
  - se abre nueva REST bajo `/api/v1/knowledge/*` con:
    - libros,
    - artículos,
    - páginas,
    - pasos,
    - tags,
    - publicación portal por cliente.
  - se activan scopes nuevos:
    - `knowledge:read`
    - `knowledge:write`
    - `knowledge:publish`
  - el catálogo agentic gana acciones de `knowledge` para listar, crear, actualizar y publicar sin depender de llamadas REST “manuales”.
  - `GET /api/v1/agent/knowledge` no cambia de semántica: sigue siendo knowledge runtime del agente, no la base documental empresarial.
- Archivos clave:
  - `src/Knowledge/KnowledgeDomainService.php`
  - `api/resources/KnowledgeResource.php`
  - `api/index.php`
  - `api/resources/CapabilitiesResource.php`
  - `src/Agent/AgentScopeResolver.php`
  - `src/Agent/AgentManifestRegistry.php`
  - `src/Agent/AgentProfileRegistry.php`
  - `src/Agent/AgentActionService.php`
  - `PROMPTS/proyectotecnico.txt`
  - `PROMPTS/docs/API.md`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
- Verificación:
  - `php -l src/Knowledge/KnowledgeDomainService.php` => OK.
  - `php -l api/resources/KnowledgeResource.php` => OK.
  - `php -l api/index.php` => OK.
  - `php -l api/resources/CapabilitiesResource.php` => OK.
  - `php -l src/Agent/AgentScopeResolver.php` => OK.
  - `php -l src/Agent/AgentManifestRegistry.php` => OK.
  - `php -l src/Agent/AgentProfileRegistry.php` => OK.
  - `php -l src/Agent/AgentActionService.php` => OK.

- Fecha: 2026-07-07
- Area(s): Core / UX / Tablas / Whiteboards / Propuestas y presupuestos / Facturacion
- Impacto funcional:
  - `whiteboards`, `propuestas_presupuestos` y `gestion > facturacion > mode=list` cierran una primera homogeneización fuerte con la política oficial de tablas del core.
  - las tres vistas muestran ya footer operativo real con resumen dinámico, `Por página` y navegación `Anterior/Siguiente`, en vez de footers vacíos o recuentos estáticos.
  - se añade también `Restablecer vista` al toolbar y se formaliza el uso de partials comunes para filtros/columnas.
  - `propuestas_presupuestos` deja además de depender de `Tabulator` para el paginado del listado principal, evitando el modelo híbrido entre paginador embebido y footer del core.
- Archivos clave:
  - `views/whiteboards.php`
  - `views/propuestas_presupuestos.php`
  - `views/partials/gestion_facturacion.php`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/proyectotecnico.txt`
- Verificación:
  - `php -l views/whiteboards.php` => OK.
  - `php -l views/propuestas_presupuestos.php` => OK.
  - `php -l views/partials/gestion_facturacion.php` => OK.

- Fecha: 2026-07-07
- Area(s): Core / CRM / Clientes / Prospectos / Facturacion
- Impacto funcional:
  - la visita directa al perfil de cliente o prospecto muestra ya tambien el historial de facturas asociadas junto a presupuestos/documentos comerciales.
  - el panel reutilizable pasa a consolidar `documentos comerciales y facturacion` y el tab visible se renombra a `Presupuestos / Facturas`.
  - si no existen propuestas/presupuestos pero si facturas relacionadas, el bloque sigue apareciendo igualmente en la ficha.
  - la asociacion actual de facturas se resuelve de forma determinista por NIF/DNI normalizado contra `billing_invoices.customer_tax_id`, porque facturacion aun no persiste `client_id` ni `prospect_id`.
- Archivos clave:
  - `views/partials/entity_documents_panel.php`
  - `views/partials/clientes/detalle.php`
  - `views/prospectos.php`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/proyectotecnico.txt`
- Verificación:
  - `php -l views/partials/entity_documents_panel.php` => OK.
  - `php -l views/partials/clientes/detalle.php` => OK.
  - `php -l views/prospectos.php` => OK.

- Fecha: 2026-07-07
- Area(s): Core / Gestion / Propuestas y presupuestos
- Impacto funcional:
  - los presupuestos del core ganan conversación interna staff persistida, pensada para dejar cambios, ideas y contexto operativo sin salir del documento.
  - se añade la tabla `core_budget_thread_messages` bajo demanda desde runtime core, manteniendo el despliegue compatible tanto en MySQL como en SQLite.
  - el contrato interno de `propuestas_presupuestos` se amplía con:
    - `GET router.php?view=propuestas_presupuestos&action=thread_messages&budget_id={id}`
    - `POST router.php?view=propuestas_presupuestos&action=thread_post`
  - la lista de presupuestos muestra ya contador de chat antes de abrir cada documento.
  - el modal flotante de preview del presupuesto incorpora stream de mensajes con altura limitada y scroll interno, evitando que una conversación larga rompa la vista.
- Archivos clave:
  - `src/Application/Service/CommercialDocumentService.php`
  - `router.php`
  - `views/propuestas_presupuestos.php`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
  - `PROMPTS/proyectotecnico.txt`
- Verificación:
  - `php -l src/Application/Service/CommercialDocumentService.php` => OK.
  - `php -l router.php` => OK.
  - `php -l views/propuestas_presupuestos.php` => OK.

- Fecha: 2026-07-06
- Area(s): Core / API / Documentacion publica
- Impacto funcional:
  - el core deja de resolver aliases públicos reservados también en runtime:
    - `resolverAliasPublico()` ya no acepta namespaces reservados,
    - `sincronizarDispatchersPublicos()` ignora aliases reservados aunque aparezcan activos en BD,
    - `sincronizarExposicionesPublicasDesdeManifiestos()` elimina filas inválidas o reservadas para no seguir regenerándolas.
  - se añade `scripts/audit_public_dispatchers.php` para gobernar los wrappers físicos autogenerados `/<alias>/index.php`:
    - cada alias activo debe tener su dispatcher materializado,
    - cada `.nex_public_alias` debe corresponder a un alias activo,
    - ningún dispatcher gestionado puede vivir bajo namespaces reservados como `api/*`.
  - con esto ya no dependemos de borrar carpetas manualmente para detectar deriva; el runtime y la auditoría cierran el ciclo.
- Archivos clave:
  - `src/Modulos/GestorModulos.php`
  - `scripts/audit_public_dispatchers.php`
  - `modules/README.md`
  - `modules/EXTERNAL_DEV_GUIDE.md`
  - `modules/modulo-prueba/PROMPT_IA.md`
  - `PROMPTS/proyectotecnico.txt`
- Verificación:
  - `php -l src/Modulos/GestorModulos.php` => OK.
  - `php -l scripts/audit_public_dispatchers.php` => OK.
  - `php scripts/audit_public_dispatchers.php` => OK.
  - `php scripts/audit_public_aliases.php` => OK.

- Fecha: 2026-07-06
- Area(s): Core / API / Documentacion publica
- Impacto funcional:
  - `api/v1/index.php` deja de comportarse como puente legacy a `router.php?public_alias=api/v1` y pasa a delegar directamente en `api/index.php`.
  - se elimina `api/v1/.nex_public_alias` para que el namespace REST core no vuelva a confundirse con aliases públicos modulares.
  - `scripts/audit_public_aliases.php` amplía cobertura para fallar si `api/v1` vuelve a depender de `router.php`, contiene `public_alias` o reaparece el marcador `.nex_public_alias`.
  - se deja fijado además en la documentación de módulos/IA que no deben crearse carpetas wrapper en raíz (`/<alias>/index.php`); la resolución canónica es `router.php?public_alias=<alias>` vía rewrite del servidor.
  - esto cierra una deriva peligrosa: mezclar namespace REST core con infraestructura legacy de aliases públicos.
- Archivos clave:
  - `api/v1/index.php`
  - `scripts/audit_public_aliases.php`
  - `modules/README.md`
  - `modules/EXTERNAL_DEV_GUIDE.md`
  - `modules/modulo-prueba/PROMPT_IA.md`
  - `PROMPTS/proyectotecnico.txt`
- Verificación:
  - `php -l api/v1/index.php` => OK.
  - `php scripts/audit_public_aliases.php` => `OK` (`{"manifests":44,"aliases":27}`).

- Fecha: 2026-07-06
- Area(s): Core / API / Documentacion publica
- Impacto funcional:
  - se centraliza el acceso a `api/docs.php`, `api/openapi.php` y `api/guide.php` mediante `api/DocsAccess.php`.
  - esas superficies documentales pasan a:
    - aceptar solo `GET|HEAD`,
    - emitir cabeceras `noindex`,
    - poder gobernarse por `API_DOCS_VISIBILITY=public|staff|disabled`.
  - `scripts/audit_external_surfaces.php` amplía cobertura para incluir estos tres entrypoints documentales dentro del perímetro público auditado.
- Archivos clave:
  - `api/DocsAccess.php`
  - `api/docs.php`
  - `api/openapi.php`
  - `api/guide.php`
  - `scripts/audit_external_surfaces.php`
  - `PROMPTS/docs/API.md`
- Verificación:
  - `php -l` OK sobre `api/DocsAccess.php`, `api/docs.php`, `api/openapi.php`, `api/guide.php`
  - `php scripts/audit_external_surfaces.php` => `OK` (`{"surfaces":9,"mutating_surfaces":5}`)

- Fecha: 2026-07-06
- Area(s): Core / API / Contrato OpenAPI
- Impacto funcional:
  - se añade `scripts/audit_api_openapi.php` para detectar drift entre la REST core real (`api/index.php`) y el contrato documentado (`api/openapi.json`).
  - el auditor valida presencia de ruta y método HTTP, de forma que nuevas operaciones en runtime no queden invisibles en OpenAPI.
  - en la misma pasada se alinean 8 rutas que existían en runtime y no estaban documentadas:
    - `/dashboard`
    - `/inbound/mappings`
    - `/inbound/mappings/{id}`
    - `/inbound/mappings/{id}/test`
    - `/inbound/{event}`
    - `/staff/extractions/import`
    - `/staff/extractions/upload-image`
    - `/integrations/google-ads/lead`
  - con esto la API core ya no depende solo de revisión manual: queda preparada para integrarse luego en CI con una regla simple y objetiva.
- Archivos clave:
  - `scripts/audit_api_openapi.php`
  - `api/openapi.json`
  - `PROMPTS/proyectotecnico.txt`
  - `PROMPTS/docs/API.md`
- Verificación:
  - `php -l scripts/audit_api_openapi.php`
  - `php scripts/audit_api_openapi.php` => `OK` (`{"runtime_paths":93,"runtime_operations":138,"openapi_paths":94,"openapi_operations":139}`)

- Fecha: 2026-07-06
- Area(s): Core / Seguridad / Alias publicos
- Impacto funcional:
  - se detecta y corrige una colisión estructural de rutas públicas: `modules/sistema_seguimientos` declaraba `suggested_alias = api/v1`, compitiendo con la API core oficial.
  - el alias público de esa API legacy modular pasa a `gpc/api/v1`, dejando `api/v1` reservado exclusivamente para la REST core en `api/index.php`.
  - se añade `scripts/audit_public_aliases.php` para impedir dos clases de deriva:
    - módulos duplicando el mismo alias público,
    - módulos reclamando aliases reservados del core (`api/v1`, `api/openapi.php`, `api/docs.php`, `api/guide.php`, `portal`, `admin`, etc.).
  - se actualiza además la documentación de creación de módulos e IA para exigir este auditor y para prohibir explícitamente aliases core en manifiestos externos.
- Archivos clave:
  - `scripts/audit_public_aliases.php`
  - `modules/sistema_seguimientos/manifest.json`
  - `modules/sistema_seguimientos/public/api.php`
  - `modules/sistema_seguimientos/views/config.php`
  - `modules/README.md`
  - `modules/EXTERNAL_DEV_GUIDE.md`
  - `modules/modulo-prueba/PROMPT_IA.md`
  - `PROMPTS/proyectotecnico.txt`
- Verificación:
  - `php -l scripts/audit_public_aliases.php` OK.
  - `php scripts/audit_public_aliases.php` => `OK` (`{"manifests":44,"aliases":27}`).
  - `php scripts/validate_module_manifests.php` => `OK`.
  - `php -l modules/sistema_seguimientos/public/api.php` OK.
  - `php -l modules/sistema_seguimientos/views/config.php` OK.

- Fecha: 2026-07-06
- Area(s): Core / Seguridad / Endpoints publicos
- Impacto funcional:
  - se endurecen superficies públicas del core fuera de `modules/<slug>/public`, evitando que queden zonas sin contrato después del saneado modular.
  - `payments_webhook.php` y `nexgestion/webhook.php` pasan a rechazar cualquier método distinto de `POST`.
  - `actions/booking/public_get_slots.php` queda explícitamente readonly (`GET` solo).
  - `actions/booking/public_book.php` queda restringido a `POST` y exige `Same-Origin`, cerrando envíos cruzados desde navegador sobre la reserva pública.
  - `contracts_sign.php` declara ya contrato explícito `GET|POST` y exige `Same-Origin` en la escritura de firma, manteniendo además el modelo de token firmado del enlace.
  - se añade `scripts/audit_external_surfaces.php` para auditar superficies públicas del core fuera del perímetro modular; cubre actualmente pagos, firma de contratos, booking público, inbound de canales y webhook Stripe de `nexgestion`.
  - la documentación para desarrollador externo e IA se amplía para exigir también este auditor cuando se tocan endpoints públicos del core.
- Archivos clave:
  - `payments_webhook.php`
  - `nexgestion/webhook.php`
  - `contracts_sign.php`
  - `actions/booking/public_book.php`
  - `actions/booking/public_get_slots.php`
  - `scripts/audit_external_surfaces.php`
  - `modules/README.md`
  - `modules/EXTERNAL_DEV_GUIDE.md`
  - `modules/modulo-prueba/PROMPT_IA.md`
  - `PROMPTS/proyectotecnico.txt`
- Verificación:
  - `php -l` OK sobre los cinco endpoints endurecidos y el auditor nuevo.
  - `php scripts/audit_external_surfaces.php` => `OK` (`{"surfaces":6,"mutating_surfaces":5}`).
  - `php scripts/audit_public_endpoints.php` => `OK` (`{"public_files":29,"declared_public_endpoints":29,"mutating_endpoints":14}`).

- Fecha: 2026-07-06
- Area(s): Core / Seguridad / Modulos / Guards legacy
- Impacto funcional:
  - se corrige de raiz el barrido previo de guards modulares, que había dejado helpers `_guard.php` con dependencias inexistentes (`includes/auth.php`, `includes/csrf.php`) y slugs equivocados en módulos con guion.
  - los `modules/*/actions/_guard.php` pasan a bootstrapearse contra el core real (`db.php`, `helpers.php`, `auth.php`, `GestorModulos`) y validan método, `Same-Origin`, autenticación, módulo habilitado, acceso de grupo y permiso granular.
  - `src/Modulos/GestorModulos.php` incorpora `isModuleEnabled(string $slug): bool` como contrato estable para estos guards.
  - se retiran de la raíz los scripts temporales de parcheo/verificación (`auto_patch*.php`, `fix_*.php`, `patch_*.php`, `verify.php`) para no dejar tooling desechable mezclado con el runtime del CRM.
  - queda además fijado como estándar documental para módulos nuevos: toda `action` staff física debe nacer ya bajo este contrato de guard, y los `public_endpoints`/webhooks deben declararse como superficies separadas con autenticación o firma propia.
  - la norma no queda solo en `PROMPTS/*`: también se incorpora a la documentación ofrecida a desarrollador externo y a la IA generadora de módulos dentro de `modules/`.
  - se endurecen además dos superficies públicas reales para no mezclar autenticación staff con tráfico público:
    - `modules/correduria_seguros/public/portal.php` exige ya `Same-Origin` en todos los `POST`,
    - `modules/polizas/public/api.php` exige `Same-Origin` en mutaciones cuando la autenticación entra por sesión staff; la vía `X-Api-Key` sigue siendo la ruta máquina-a-máquina.
- Archivos clave:
  - `src/Modulos/GestorModulos.php`
  - `modules/*/actions/_guard.php`
  - `PROMPTS/docs/MODULOS.md`
  - `PROMPTS/proyectotecnico.txt`
  - `modules/EXTERNAL_DEV_GUIDE.md`
  - `modules/README.md`
  - `modules/modulo-prueba/PROMPT_IA.md`
  - `modules/correduria_seguros/public/portal.php`
  - `modules/polizas/public/api.php`
- Verificación:
  - `php -l` OK sobre 44 `_guard.php`
  - búsqueda negativa OK de patrones rotos y slugs legacy
  - `php -l` OK sobre `modules/correduria_seguros/public/portal.php`
  - `php -l` OK sobre `modules/polizas/public/api.php`
  - bootstrap local real:
    - `modules/correduria_seguros/public/status.php` => JSON OK
    - `modules/correduria_seguros/public/portal.php` => bloqueo `Same-Origin` OK en `POST` cruzado
    - `modules/polizas/public/api.php` => bloqueo `Same-Origin` OK en mutación con sesión staff y origen cruzado

- Fecha: 2026-07-06
- Area(s): Modulos / Todos / Seguridad / Blindaje universal
- Impacto funcional:
  - Se ejecuta un parcheo automatizado (`auto_patch_all.php`) sobre todos los módulos restantes que exponen endpoints físicos en sus directorios `actions/`.
  - Cada script de acción (`*.php`) requiere ahora obligatoriamente inicializar el contexto mediante `_guard.php`, bloqueando accesos directos.
  - La inyección incluye protección contra acceso no autenticado, fuerza revisión de método HTTP y permiso, y añade seguridad Anti-CSRF para operaciones de mutación.
  - La consistencia se validó automáticamente en todo el sistema (`verify.php`) asegurando que ningún parcheo rompiera la sintaxis PHP original de los módulos afectados.
- Archivos clave:
  - `auto_patch_all.php`
  - `verify.php`
  - `modules/*/actions/*.php`

- Fecha: 2026-07-06
- Area(s): Modulos / Taller Reparaciones / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/taller_reparaciones/actions/_guard.php` introduce el cierre base de método, auth staff, permiso real y `CSRF/origen`.
  - Aplicado al motor del taller: kanban, recepcion de vehiculos, mano de obra, piezas y ordenes a proveedores.
- Archivos clave:
  - `modules/taller_reparaciones/actions/_guard.php`
  - `modules/taller_reparaciones/actions/*.php`

- Fecha: 2026-07-06
- Area(s): Modulos / Taller SAT / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/inventory_sat/actions/_guard.php` introduce el cierre base de método, auth staff, permiso real y `CSRF/origen`.
  - Aplicado a acciones de piezas, órdenes de reparación y gestión del inventario propio del SAT.
- Archivos clave:
  - `modules/inventory_sat/actions/_guard.php`
  - `modules/inventory_sat/actions/*.php`

- Fecha: 2026-07-06
- Area(s): Modulos / Informatica TI / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/informatica_ti/actions/_guard.php` introduce el cierre base de método, auth staff, permiso real y `CSRF/origen`.
  - Aplicado a servicios, accesos, credenciales cifradas, licencias e incidencias/mantenimiento.
- Archivos clave:
  - `modules/informatica_ti/actions/_guard.php`
  - `modules/informatica_ti/actions/*.php`

- Fecha: 2026-07-06
- Area(s): Modulos / Hospitality Ops / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/hospitality_ops/actions/_guard.php` introduce el cierre base de método, auth staff, permiso real y `CSRF/origen`.
  - Aplicado masivamente a 34 archivos del módulo, protegiendo todo el CRUD de reservas, accesos IoT (TTLock), comunicaciones automatizadas, limpiezas y cobros (Payments Core).
- Archivos clave:
  - `modules/hospitality_ops/actions/_guard.php`
  - `modules/hospitality_ops/actions/*.php`

- Fecha: 2026-07-06
- Area(s): Modulos / Horeca / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/horeca/actions/_guard.php` introduce el cierre base de método, auth staff, permiso real y `CSRF/origen`.
  - blindaje aplicado a gestion de categorias, productos, menus, settings y checkout de pago.
- Archivos clave:
  - `modules/horeca/actions/_guard.php`
  - `modules/horeca/actions/*.php`

- Fecha: 2026-07-06
- Area(s): Modulos / HestiaCP / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/hestiacp/actions/_guard.php` introduce el cierre base de método, auth staff, permiso real y `CSRF/origen`.
  - blindaje aplicado a ajustes, conexion, y la vinculacion de cuentas.
- Archivos clave:
  - `modules/hestiacp/actions/_guard.php`
  - `modules/hestiacp/actions/*.php`

- Fecha: 2026-07-06
- Area(s): Modulos / Gastos / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/gastos/actions/_guard.php` introduce el cierre base de método, auth staff, permiso real y `CSRF/origen`.
  - blindaje aplicado a cuentas, categorias, y la gestion completa (subida, guardado y borrado) de las transacciones (gastos/ingresos).
- Archivos clave:
  - `modules/gastos/actions/_guard.php`
  - `modules/gastos/actions/*.php`

- Fecha: 2026-07-06
- Area(s): Modulos / Email Studio / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/email_studio/actions/_guard.php` introduce el cierre base de método, auth staff, permiso real y `CSRF/origen`.
  - blindaje aplicado a las acciones de generacion, creacion, edicion, borrado y duplicacion de plantillas.
- Archivos clave:
  - `modules/email_studio/actions/_guard.php`
  - `modules/email_studio/actions/*.php`

- Fecha: 2026-07-06
- Area(s): Modulos / E-Learning / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/elearning/actions/_guard.php` introduce el cierre base de método, auth staff, permiso real y `CSRF/origen`.
  - blindaje aplicado a la creacion y borrado de cursos y notas.
- Archivos clave:
  - `modules/elearning/actions/_guard.php`
  - `modules/elearning/actions/*.php`

- Fecha: 2026-07-06
- Area(s): Modulos / ERP Logistica Compras / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/erp_logistica_compras/actions/_guard.php` introduce el cierre base de método, auth staff, permiso real y `CSRF/origen`.
  - blindaje aplicado a operaciones de pedidos de compra, proveedores y recepcion parcial.
- Archivos clave:
  - `modules/erp_logistica_compras/actions/_guard.php`
  - `modules/erp_logistica_compras/actions/*.php`

- Fecha: 2026-07-06
- Area(s): Modulos / ERP Logistica Envios / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/erp_logistica_envios/actions/_guard.php` introduce el cierre base de método, auth staff, permiso real y `CSRF/origen`.
  - blindaje aplicado a operaciones de procesar envios, actualizar trazabilidad y guardar garantias.
- Archivos clave:
  - `modules/erp_logistica_envios/actions/_guard.php`
  - `modules/erp_logistica_envios/actions/*.php`

- Fecha: 2026-07-06
- Area(s): Modulos / Fichador / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/fichador/actions/_guard.php` introduce el mismo cierre base de método, auth staff, permiso real y `CSRF/origen`.
  - queda ya blindada toda la carpeta `modules/fichador/actions/*`, incluyendo registro de jornada, gestión de bajas, configuración, administración de empleados y procesos automáticos.
- Archivos clave:
  - `modules/fichador/actions/_guard.php`
  - `modules/fichador/actions/*.php`
- Siguiente paso recomendado:
  - localizar el siguiente módulo legacy con `actions/*` físicas expuestas y repetir el patrón.

- Fecha: 2026-07-06
- Area(s): Modulos / Real Estate / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/real_estate/actions/_guard.php` introduce el cierre base de método, auth staff, permiso real y `CSRF/origen`.
  - blindaje aplicado a operaciones CRUD y subida de imágenes.
- Archivos clave:
  - `modules/real_estate/actions/_guard.php`
  - `modules/real_estate/actions/*.php`

- Fecha: 2026-07-06
- Area(s): Modulos / Proposals / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/proposals/actions/_guard.php` introduce el cierre base de método, auth staff, permiso real y `CSRF/origen`.
  - endpoints de IA, obtención de contenido y envío pasan a estar protegidos por el marco estándar del core.
- Archivos clave:
  - `modules/proposals/actions/_guard.php`
  - `modules/proposals/actions/*.php`

06/07/2026 - Módulo Pólizas - Blindaje transversal de peticiones laterales:
  * Se introduce helper `_guard.php` que unifica validación de método HTTP, control de sesión de empleado, permisos granulares según manifest.json y políticas Anti-CSRF/Same-Origin en endpoints de mutación.
  * Se blindan las rutas físicas `save_poliza.php`, `delete_poliza.php`, `duplicate_poliza.php`, `update_poliza_status.php`, `bulk_polizas.php`, `check_policy_number.php`, `export_polizas.php` y `side_panels.php`.

- Fecha: 2026-07-05
- Area(s): Core / CoreChat / Rendimiento / Paginacion conversacional
- Impacto funcional:
  - la carga inicial del topic en `CoreChat` deja de intentar hidratar historiales largos completos y pasa a una ventana reciente con `Cargar más mensajes` bajo demanda.
  - el cliente pide mensajes antiguos solo cuando el usuario pulsa ese control; así baja el coste de primera carga en topics con mucha historia.
  - al insertar mensajes antiguos se preserva la posición de scroll del lector para evitar saltos visuales.
- Contratos afectados:
  - `GET router.php?view=corechat&action=topic_detail&topic_id={id}&before_message_id={messageId}`
- Archivos clave:
  - `actions/corechat/_common.php`
  - `actions/corechat/topic_detail.php`
  - `assets/js/corechat-shell.js`
  - `views/corechat.php`
  - `assets/css/corechat.css`
- Siguiente paso recomendado:
  - validar manualmente un topic con historial largo y pulsar varias veces `Cargar más mensajes`, comprobando que no se duplica contenido ni salta el scroll.

- Fecha: 2026-07-05
- Area(s): Core / Seguridad / Rutas laterales / Modulos
- Impacto funcional:
  - los endpoints directos de notificaciones staff ya no mutan estado fuera de la política CSRF/origen del core.
  - `portal_impersonate.php` deja de impersonar por navegación GET y pasa a confirmación GET + ejecución POST con `_csrf`.
  - el inbound universal de canales exige ya firma HMAC SHA-256 con secreto compartido por proveedor o global.
  - las acciones físicas del módulo `broker_hipotecario` quedan blindadas frente a acceso directo por URL: sesión, permiso y validación CSRF/origen antes de cualquier mutación.
- Contratos afectados:
  - `GET|POST portal_impersonate.php`
  - `POST router.php?view=channels&action=inbound`
  - `POST actions/notifications/mark_read.php`
  - `POST actions/notifications/mark_all_read.php`
- Archivos clave:
  - `portal_impersonate.php`
  - `actions/channels/inbound.php`
  - `actions/notifications/mark_read.php`
  - `actions/notifications/mark_all_read.php`
  - `modules/broker_hipotecario/actions/_guard.php`
  - `modules/broker_hipotecario/actions/*.php`
- Siguiente paso recomendado:
  - probar manualmente la impersonación desde staff, configurar `CHANNELS_INBOUND_SECRET` en entorno antes de reactivar conectores externos y repetir el mismo patrón de guard en otros módulos legacy con actions directas.

- Fecha: 2026-07-05
- Area(s): Modulos / Inventario / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/inventario/actions/*` queda blindado frente a acceso directo por URL con el mismo patrón defensivo ya aplicado en broker.
  - todas las actions validan ahora método permitido, sesión staff, permiso real del módulo y política `CSRF/origen` en mutaciones.
  - los endpoints JSON del escáner, ping y sugerencias IA fallan cerrado también fuera del router modular.
  - los registros que antes leían `$_SESSION['user_id']` pasan a usar el usuario autenticado resuelto por el guard, evitando dependencia implícita del runtime.
- Archivos clave:
  - `modules/inventario/actions/_guard.php`
  - `modules/inventario/actions/*.php`
- Siguiente paso recomendado:
  - localizar el siguiente módulo legacy con `actions/*` físicas expuestas y repetir el patrón, priorizando los que mutan datos sensibles o exponen AJAX con datos de negocio.

- Fecha: 2026-07-05
- Area(s): Modulos / Proveedores / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/proveedores/actions/_guard.php` introduce el mismo cierre base de método, auth staff, permiso real y `CSRF/origen`.
  - queda ya blindada toda la carpeta `modules/proveedores/actions/*`, incluyendo CRUD principal, pedidos, líneas, documentos, contactos, notas, incidencias, evaluaciones, etiquetas, filtros, ajustes y personalización de vistas/secciones/campos.
  - los endpoints GET renderizados (`search_*`, `pdf_pedido`, `get_price_history`, `ping`) fallan también cerrado si se llaman por URL física sin contexto autorizado.
- Archivos clave:
  - `modules/proveedores/actions/_guard.php`
  - `modules/proveedores/actions/create.php`
  - `modules/proveedores/actions/update.php`
  - `modules/proveedores/actions/delete.php`
  - `modules/proveedores/actions/create_pedido.php`
  - `modules/proveedores/actions/update_pedido.php`
  - `modules/proveedores/actions/update_pedido_estado.php`
  - `modules/proveedores/actions/registrar_recepcion.php`
  - `modules/proveedores/actions/upload_documento.php`
  - `modules/proveedores/actions/search_productos.php`
  - `modules/proveedores/actions/search_proveedores.php`
  - `modules/proveedores/actions/pdf_pedido.php`
  - `modules/proveedores/actions/get_price_history.php`
  - `modules/proveedores/actions/export*.php`
- Siguiente paso recomendado:
  - pasar a `correduria_seguros` o `sistema_seguimientos`, que siguen siendo los módulos de mayor riesgo por volumen y sensibilidad.

- Fecha: 2026-07-05
- Area(s): Modulos / Sistema de seguimientos / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/sistema_seguimientos/actions/_common.php` valida ya el contrato declarado en `manifest.json` para las actions internas del módulo.
  - cada action que incluye `_common.php` hereda control de método, auth staff, permiso exacto por `action id` y política `CSRF/origen` en mutaciones.
  - `ping.php` y `prospect_template_csv.php` dejan de quedar fuera y pasan también por el cierre común.
- Archivos clave:
  - `modules/sistema_seguimientos/actions/_common.php`
  - `modules/sistema_seguimientos/actions/ping.php`
  - `modules/sistema_seguimientos/actions/prospect_template_csv.php`
- Verificacion:
  - `php -l` OK sobre `_common.php`, `ping.php` y `prospect_template_csv.php`.
- Siguiente paso recomendado:
  - revisar si queda alguna action interna sin `_common.php` y después atacar `correduria_seguros`.

- Fecha: 2026-07-05
- Area(s): Modulos / Correduria seguros / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/correduria_seguros/includes/helpers.php` valida ya el contrato declarado en `manifest.json` cuando la ejecución viene de `actions/*.php`.
  - cada action del módulo hereda control de método, auth staff, permiso exacto por `action id` y política `CSRF/origen` en mutaciones.
  - la cobertura alcanza tanto actions que cargan `helpers.php` directamente como las que entran vía `mod_*` o `export.php`, dejando cerrada la URL física del action fuera del router.
- Archivos clave:
  - `modules/correduria_seguros/includes/helpers.php`
  - `modules/correduria_seguros/manifest.json`
  - `modules/correduria_seguros/actions/*.php`
- Verificacion:
  - `php -l` OK sobre `helpers.php` y todos los `actions/*.php` del módulo.
- Siguiente paso recomendado:
  - continuar por `docuinmo`, `energia` u `hospitality_ops`, que quedan como siguientes superficies relevantes.

- Fecha: 2026-07-05
- Area(s): Modulos / DocuInmo / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/docuinmo/actions/_common.php` valida ya el contrato declarado en `manifest.json` para las actions internas del módulo.
  - cada action hereda control de método, auth staff, permiso exacto por `action id` y política `CSRF/origen` en mutaciones.
- Archivos clave:
  - `modules/docuinmo/actions/_common.php`
  - `modules/docuinmo/manifest.json`
  - `modules/docuinmo/actions/*.php`
- Verificacion:
  - `php -l` OK sobre `_common.php` y todos los `actions/*.php` del módulo.

- Fecha: 2026-07-05
- Area(s): Modulos / Energia / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/energia/actions/_common.php` valida ya el contrato declarado en `manifest.json` para las actions internas del módulo.
  - cada action hereda control de método, auth staff, permiso exacto por `action id` y política `CSRF/origen` en mutaciones.
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/manifest.json`
  - `modules/energia/actions/*.php`
- Verificacion:
  - `php -l` OK sobre `_common.php` y todos los `actions/*.php` del módulo.

- Fecha: 2026-07-05
- Area(s): Modulos / Hospitality Ops / Seguridad / Acciones legacy
- Impacto funcional:
  - `modules/hospitality_ops/lib.php` valida ya el contrato declarado en `manifest.json` cuando la ejecución viene de `actions/*.php`.
  - cada action hereda control de método, auth staff, permiso exacto por `action id` y política `CSRF/origen` en mutaciones.
- Archivos clave:
  - `modules/hospitality_ops/lib.php`
  - `modules/hospitality_ops/manifest.json`
  - `modules/hospitality_ops/actions/*.php`
- Verificacion:
  - `php -l` OK sobre `lib.php` y todos los `actions/*.php` del módulo.

- Fecha: 2026-07-05
- Area(s): Core / CoreChat / Seguridad / Lectura conversacional
- Impacto funcional:
  - `message_read` deja de aceptar cualquier `message_id` conocido y valida acceso real del usuario al topic antes de tocar followers/members.
  - `CoreChat` deja de marcar todo como leído al abrir un topic; el avance de lectura pasa a depender de visibilidad real dentro del viewport.
  - los badges globales de `unread` y `mentions` se recalculan solo sobre topics accesibles, evitando contadores inflados por canales fuera de alcance.
- Contratos afectados:
  - `POST router.php?view=corechat&action=message_read`
  - `GET router.php?view=corechat&action=unread_counters`
- Archivos clave:
  - `actions/corechat/_common.php`
  - `actions/corechat/message_read.php`
  - `actions/corechat/unread_counters.php`
  - `assets/js/corechat-shell.js`
  - `views/corechat.php`
- Siguiente paso recomendado:
  - validar manualmente con dos usuarios que abrir un topic ya no limpia todos los no leídos de golpe, que el marcado progresa al recorrer mensajes visibles y que un usuario sin acceso no puede invocar `message_read` sobre mensajes de otro canal.

- Fecha: 2026-07-05
- Area(s): Core / CoreChat / Búsqueda conversacional
- Impacto funcional:
  - `CoreChat` añade una lupa superior mínima para buscar mensajes por texto libre y por `#hashtag` sin depender de que la etiqueta ya esté visible en la nube del topic.
  - La búsqueda reutiliza el mismo alcance `topic|canal|CoreChat`; si la consulta empieza por `#`, deriva al filtro semántico de hashtag, y si no, busca sobre `body_text` persistido.
  - En búsquedas amplias (`canal` o `global`) la conversación conserva origen `canal/topic` por mensaje y muestra topics relacionados igual que en el modo hashtag.
- Contratos afectados:
  - `GET router.php?view=corechat&action=topic_detail&topic_id={id}&search={texto}&scope={topic|channel|global}`
- Archivos clave:
  - `actions/corechat/_common.php`
  - `actions/corechat/topic_detail.php`
  - `assets/js/corechat-shell.js`
  - `views/corechat.php`
  - `assets/css/corechat.css`
- Siguiente paso recomendado:
  - probar en navegador una búsqueda por palabra normal y otra por `#hashtag`, cambiando el scope entre `topic`, `canal` y `CoreChat`.

- Fecha: 2026-07-05
- Area(s): Core / CoreChat / Hashtags / Filtrado conversacional
- Impacto funcional:
  - `CoreChat` incorpora hashtags persistidos y normalizados como primitive de organización transversal del chat.
  - Escribir `#texto` dentro del composer crea o reutiliza hashtags globales del dominio chat; el editor además sugiere hashtags existentes mediante lookup dedicado.
  - Cada topic muestra ya nube superior de hashtags frecuentes y permite filtrar mensajes por alcance `topic`, `canal` o `CoreChat`.
  - Al filtrar fuera del topic actual, la conversación enseña también el origen `canal/topic` de cada mensaje y un bloque de topics relacionados para saltar entre contextos.
  - La persistencia se apoya en tablas nuevas `chat_hashtags` y `chat_message_hashtags`, creadas por migración formal y también bajo demanda en runtime para instalaciones intermedias.
- Contratos afectados:
  - `GET router.php?view=corechat&action=topic_detail&topic_id={id}&tag={slug}&scope={topic|channel|global}`
  - `GET router.php?view=corechat&action=hashtag_lookup&q={texto}&limit={n}`
  - `POST router.php?view=corechat&action=message_post`
- Archivos clave:
  - `actions/corechat/_common.php`
  - `actions/corechat/topic_detail.php`
  - `actions/corechat/hashtag_lookup.php`
  - `views/corechat.php`
  - `assets/js/src/corechat-editor.js`
  - `assets/js/corechat-editor.bundle.js`
  - `assets/js/corechat-shell.js`
  - `assets/css/corechat.css`
  - `db/migrations/mysql/20260705_000096_add_corechat_hashtags.sql`
  - `db/migrations/sqlite/20260705_000096_add_corechat_hashtags.sql`
- Siguiente paso recomendado:
  - validación manual en navegador del flujo completo: sugerencias al escribir `#`, creación de hashtag nuevo, filtro por topic/canal/global y salto entre topics relacionados.

- Fecha: 2026-07-04
- Area(s): Core / CoreChat / Reacciones y favoritos
- Impacto funcional:
  - el corazón de `CoreChat` queda confirmado como reacción pública agregada: cada usuario puede apoyar o retirar su apoyo y el total visible se comparte con todos.
  - la estrella pasa a funcionar como marca privada por usuario: solo cambia el estado `is_favorite` del usuario actual y no altera contadores globales ni visibilidad del resto.
  - la carga inicial del topic hidrata ya `has_supported`, `support_count` e `is_favorite`, por lo que el estado visual persiste tras recarga.
  - el backend crea bajo demanda las tablas auxiliares `chat_message_supports` y `chat_message_favorites` cuando aún no existen en instalaciones ya migradas a medias.
- Contratos afectados:
  - `POST router.php?view=corechat&action=message_support`
  - `POST router.php?view=corechat&action=message_favorite`
- Archivos clave:
  - `actions/corechat/_common.php`
  - `actions/corechat/message_support.php`
  - `actions/corechat/message_favorite.php`
  - `actions/corechat/message_delete.php`
  - `views/corechat.php`
- Siguiente paso recomendado:
  - probar con dos usuarios distintos en el mismo topic para confirmar que el corazón suma globalmente y la estrella solo se refleja para quien la marca.

- Fecha: 2026-07-04
- Area(s): Core / Seguridad / CSP / CoreChat
- Impacto funcional:
  - la CSP global del shell permite ya incrustar vídeos de YouTube usados por `CoreChat`, evitando el bloqueo del iframe por `frame-src`.
  - la apertura se mantiene mínima: solo `https://www.youtube-nocookie.com` y `https://www.youtube.com`, además de `self` y `challenges.cloudflare.com` ya existentes.
- Contratos afectados:
  - cabecera `Content-Security-Policy` emitida desde `config.php`
- Archivos clave:
  - `config.php`
- Siguiente paso recomendado:
  - recargar completo el CRM y validar que el embed de YouTube ya monta sin errores de CSP en consola.

- Fecha: 2026-07-04
- Area(s): Core / CoreChat / Media remota
- Impacto funcional:
  - `CoreChat` permite ya insertar imágenes remotas y vídeos de YouTube mediante diálogo de enlace en el composer, sin subir archivos al CRM.
  - El editor persiste nodos estructurados `remoteImage` y `youtubeEmbed`, de modo que el backend renderiza media segura y homogénea en cualquier recarga del topic.
  - Las imágenes solo aceptan enlaces directos `http/https` a `png/jpg/jpeg/gif/webp/avif`; se muestran en marco estándar y enlazan a su versión grande.
  - Los vídeos validan URLs de YouTube (`watch`, `youtu.be`, `shorts`, `embed`, `live`) y se incrustan con `youtube-nocookie` dentro de una caja fija para no romper la interfaz del chat.
  - El pipeline de publicación deja de depender de texto puro: un mensaje con solo media embebida ya se considera contenido válido.
- Contratos afectados:
  - `router.php?view=corechat&action=message_post`
- Archivos clave:
  - `actions/corechat/_common.php`
  - `views/corechat.php`
  - `assets/js/src/corechat-editor.js`
  - `assets/js/corechat-editor.bundle.js`
  - `assets/js/corechat-shell.js`
  - `assets/css/corechat.css`
- Siguiente paso recomendado:
  - validación visual en navegador de los dos flujos (`imagen remota` y `YouTube`) y decidir si conviene añadir también preview previa a insertar dentro del diálogo.

- Fecha: 2026-07-04
- Area(s): Core / CoreChat / Mentions / Notificaciones / UX
- Impacto funcional:
  - `CoreChat` activa mentions `@` sobre entidades core reutilizando el índice de `SearchService` y ampliando el lookup a usuarios, clientes, leads, tareas, notas, tickets, calendario, pizarras y documentos comerciales.
  - El selector `@` muestra ahora tipo claro de entidad, subtítulo contextual y genera menciones enlazadas dentro del mensaje con tooltip PineUI para reforzar lectura y navegación.
  - Mencionar a un usuario crea ya notificación de campana en `chat_notifications` y dispara correo SMTP tras publicar el mensaje, sin bloquear el post si el email falla.
  - La campana global del topbar mezcla ya `notifications` legacy con `chat_notifications`, de modo que las menciones de `CoreChat` aparecen y pueden marcarse como leídas desde la UI general.
  - `admin.php?view=corechat` acepta ya `channel_id` y `topic_id`, de modo que los enlaces de mención y permalinks del chat abren el contexto correcto.
- Contratos afectados:
  - `router.php?view=corechat&action=mention_lookup&q={needle}&limit={n}`
  - `router.php?view=corechat&action=message_post`
  - `admin.php?view=corechat&channel_id={id}&topic_id={id}`
- Archivos clave:
  - `actions/corechat/_common.php`
  - `views/corechat.php`
  - `assets/js/corechat-editor.bundle.js`
  - `assets/css/corechat.css`
- Siguiente paso recomendado:
  - decidir si las menciones de usuario deben seguir resolviendo a `usuarios` o si conviene llevarlas a una vista de actividad/perfil más semántica dentro del core.

- Fecha: 2026-07-04
- Area(s): Core / Temas / Theme Studio / Sidebar ClickUp
- Impacto funcional:
  - `Configuración > Temas` deja de entrar directamente al editor y recupera un `Catálogo` principal con preview live por hover, aplicar rápido y entrada explícita a `Editar en Studio`.
  - Abrir un tema `legacy` en Studio ya no obliga a migrarlo en el click: el primer `Guardar` crea una copia v2 con nombre/slug propios y oculta el legacy original del catálogo mientras exista esa copia publicada.
  - Si la copia editable se elimina, el legacy vuelve a mostrarse automáticamente porque el reemplazo se modela con `meta.replacementOf`.
  - El nuevo motor de temas controla ya también el sidebar ClickUp mediante variables publicadas por `admin.php` y tokens `component.sidebar`, editables desde Studio y persistibles en JSON v2.
- Contratos afectados:
  - `router.php?view=configuracion_temas&action=studio_draft_save`
  - `router.php?view=configuracion_temas&action=studio_publish`
  - `router.php?view=configuracion_temas&action=delete_theme`
- Archivos clave:
  - `views/configuracion_temas.php`
  - `views/partials/theme_catalog.php`
  - `views/partials/theme_studio.php`
  - `src/Themes/ThemeStudioService.php`
  - `src/Themes/ThemeSchema.php`
  - `themes/atlas-command.json`
  - `views/sidebar_clickup.php`
  - `admin.php`
- Siguiente paso recomendado:
  - revisar visualmente un legacy, crear su copia v2 desde Studio, publicar, eliminar la copia y confirmar que el legacy reaparece en el catálogo y que el sidebar ClickUp responde a los nuevos tokens.

- Fecha: 2026-07-04
- Area(s): Core / CoreChat / Unread / Follow mode / Estado operativo
- Impacto funcional:
  - `CoreChat` deja de enseñar contadores vacíos y calcula ya `unread` y `mentions` reales por topic, por canal y para el launcher global.
  - Entrar en un topic marca ya leído hasta el último mensaje visible, persistiendo `last_read_message_id` aunque el usuario aún no tuviera fila previa en `chat_topic_followers` o `chat_channel_members`.
  - Cada topic soporta ya cambio explícito de `follow_mode` (`watching`, `participating`, `muted`) y de estado (`open`, `resolved`, `archived`) desde la shell.
  - La cabecera del topic activo y el menú contextual empiezan así a comportarse más cerca del modelo Zulip previsto por el plan oficial.
- Contratos afectados:
  - `router.php?view=corechat&action=unread_counters`
  - `router.php?view=corechat&action=topic_detail&topic_id={id}`
  - `router.php?view=corechat&action=message_read`
  - `router.php?view=corechat&action=topic_follow`
  - `router.php?view=corechat&action=topic_status`
- Archivos clave:
  - `actions/corechat/_common.php`
  - `actions/corechat/message_read.php`
  - `actions/corechat/topic_follow.php`
  - `actions/corechat/topic_status.php`
  - `assets/js/corechat-shell.js`
  - `views/corechat.php`
  - `router.php`
- Siguiente paso recomendado:
  - densificar visualmente la columna de topics y convertir estos contadores/estados en filtros reales (`unread`, `following`, `resolved`) antes de pasar a realtime.

- Fecha: 2026-07-04
- Area(s): Core / CoreChat / Permisos / Contratos internos / UX operativa
- Impacto funcional:
  - El workspace de `CoreChat` ya permite crear canales y topics desde menús contextuales PineUI en huecos vacíos de ambas columnas.
  - Cada canal y topic expone también acciones contextuales de `renombrar`, `archivar` y `eliminar`, además de doble clic para renombrado inline.
  - El cambio de canal deja de reutilizar topics obsoletos del bootstrap inicial y fuerza ya una recarga real de workspace por `bootstrap_state`, con selección consistente de canal/topic activo tras crear, archivar, borrar o renombrar.
  - Los permisos de gestión dejan de vivir repartidos entre wrappers heredados y pasan a un único modelo en `_common.php`: admins por defecto, creador del canal/topic y miembros `owner/admin` del canal pueden gestionar según contexto.
- Contratos afectados:
  - `router.php?view=corechat&action=bootstrap_state&channel_id={id}&topic_id={id}`
  - `router.php?view=corechat&action=channel_create`
  - `router.php?view=corechat&action=channel_rename`
  - `router.php?view=corechat&action=channel_archive`
  - `router.php?view=corechat&action=channel_delete`
  - `router.php?view=corechat&action=topic_rename`
  - `router.php?view=corechat&action=topic_archive`
  - `router.php?view=corechat&action=topic_delete`
- Archivos clave:
  - `actions/corechat/_common.php`
  - `actions/corechat/bootstrap_state.php`
  - `actions/corechat/channel_create.php`
  - `actions/corechat/channel_rename.php`
  - `actions/corechat/channel_archive.php`
  - `actions/corechat/channel_delete.php`
  - `actions/corechat/topic_rename.php`
  - `actions/corechat/topic_archive.php`
  - `actions/corechat/topic_delete.php`
  - `assets/js/corechat-shell.js`
  - `views/corechat.php`
  - `router.php`
- Siguiente paso recomendado:
  - cerrar `topic_move`, exponer acciones equivalentes desde detalle de topic si hace falta y conectar permisos finos del core cuando exista matriz específica para CoreChat más allá del fallback de admins/owners.

- Fecha: 2026-07-04
- Area(s): Core / CoreChat / Shell / Datos / Contratos internos
- Impacto funcional:
  - Arranca `CoreChat` como capacidad interna del core y como destino del nuevo launcher flotante global en `admin.php`.
  - El launcher ya no plantea modal efímero: navega al workspace completo `admin.php?view=corechat` y refresca contadores desde runtime propio.
  - `router.php` expone ya los primeros contratos internos `view=corechat`, `action=bootstrap_state` y `action=unread_counters`.
  - La base de datos queda preparada desde esta primera pasada para canales, topics, mensajes, menciones, links de entidad, notificaciones, eventos y agentes IA, evitando rehacer modelo al introducir Tiptap y menciones vivas.
- Contratos afectados:
  - `admin.php?view=corechat`
  - `router.php?view=corechat`
  - `router.php?view=corechat&action=bootstrap_state`
  - `router.php?view=corechat&action=unread_counters`
- Archivos clave:
  - `admin.php`
  - `router.php`
  - `views/corechat.php`
  - `actions/corechat/_common.php`
  - `assets/js/corechat-shell.js`
  - `assets/css/corechat.css`
  - `db/migrations/mysql/20260704_000095_create_corechat_tables.sql`
  - `db/migrations/sqlite/20260704_000095_create_corechat_tables.sql`
- Siguiente paso recomendado:
  - conectar `topic_detail` y `message_post` reales, introducir Tiptap local como composer oficial y empezar resolvers de menciones a tareas/clientes/prospectos/notas/tickets.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Contratos / Timeline / Documentacion
- Impacto funcional:
  - La timeline del contrato deja de limitarse al resumen `documentos_adjuntados` y puede abrir directamente los archivos recién cargados.
  - `save_contract` persiste en el payload del evento una muestra de `document_links` con etiqueta y ruta, y la ficha reutiliza ese payload para renderizar CTA inmediatos.
  - La actividad documental del expediente se vuelve así accionable, no solo auditable.
- Contratos afectados:
  - `mod_energia_eventos.payload_json` para `documentos_adjuntados`
- Archivos clave:
  - `modules/energia/actions/save_contract.php`
  - `modules/energia/views/form.php`
- Siguiente paso recomendado:
  - valorar si estos enlaces deben pasar por un endpoint de descarga/control de permisos en vez de exponer la ruta relativa directa.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Contratos / Timeline
- Impacto funcional:
  - El expediente de contrato deja ya traza visible cuando se adjuntan documentos nuevos en alta o edición.
  - `save_contract` registra evento `documentos_adjuntados` con recuento y nombres principales de archivo, y la timeline del contrato lo renderiza con etiqueta semántica propia.
  - La capa documental del contrato deja así de ser solo almacenamiento y pasa a integrarse también en la lectura de actividad del expediente, más cerca del comportamiento del CRM Iberlux.
- Contratos afectados:
  - `mod_energia_eventos.tipo=documentos_adjuntados`
- Archivos clave:
  - `modules/energia/actions/save_contract.php`
  - `modules/energia/actions/_common.php`
- Siguiente paso recomendado:
  - valorar si la timeline debe enseñar también CTA directos a los documentos recién adjuntados y no solo el evento resumido.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Contratos / Documentacion
- Impacto funcional:
  - El expediente de contrato deja de tratar los uploads solo como rutas incrustadas en `datos_json` y registra también los nuevos ficheros en `core_media`.
  - La ficha `Energia · Contrato` muestra ya una sección real de `Ficheros del contrato`, leyendo primero `core_media` y usando fallback sobre `datos_json.documentos` para expedientes previos.
  - El guardado de edición preserva además documentos legacy ya existentes al añadir nuevos archivos, evitando perder trazabilidad documental anterior.
- Contratos afectados:
  - `core_media.entity_type=energia_contract`
  - `mod_energia_contratos.datos_json`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/save_contract.php`
  - `modules/energia/views/form.php`
- Siguiente paso recomendado:
  - valorar si estos documentos deben vincularse también al cliente CRM o a `core_media_links` cuando el expediente necesite reutilización transversal fuera del módulo.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Revisiones / UX operativa
- Impacto funcional:
  - El historial de revisiones de `Energia · Liquidacion detalle` deja de mostrar solo conteos de incidencias persistidas y puede enseñar ya una muestra corta navegable de ese agregado.
  - Cada revisión reutiliza `summary_snapshot.issue_resolution_summary.items` para abrir el contexto actual o anterior de la incidencia sin recalcularla desde tabla viva.
  - La lectura asistida del período queda así más homogénea entre revisiones persistidas y `Historial operativo`.
- Contratos afectados:
  - `summary_snapshot_json` en `mod_energia_liquidacion_revisiones`
- Archivos clave:
  - `modules/energia/views/liquidacion_detalle.php`
- Siguiente paso recomendado:
  - valorar si la vista puede extraer a un partial común el render de incidencias agregadas para evitar deriva entre revisiones y ejecuciones.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Revisiones / Auditoria
- Impacto funcional:
  - `save_liquidacion_integrity_review` deja de persistir solo `preflight_snapshot_json` y guarda también `summary_snapshot_json` cuando el esquema de revisiones lo soporta.
  - Las revisiones históricas de `mod_energia_liquidacion_revisiones` conservan así el mismo agregado enriquecido `issue_resolution_summary` que ya usa runtime/export, en vez de quedarse ciegas respecto al estado de incidencias persistidas.
  - El detalle de liquidación puede leer ya en el historial de revisiones cuántas incidencias estaban `resueltas`, `asumidas` o `pendientes` en el momento exacto de cada anotación operativa.
- Contratos afectados:
  - `mod_energia_liquidacion_revisiones.preflight_snapshot_json`
  - `mod_energia_liquidacion_revisiones.summary_snapshot_json`
- Archivos clave:
  - `modules/energia/actions/save_liquidacion_integrity_review.php`
  - `modules/energia/actions/_common.php`
  - `modules/energia/views/liquidacion_detalle.php`
  - `modules/energia/db/migrations/mysql/20260704_000017_liquidacion_review_summary_snapshot.sql`
  - `modules/energia/db/migrations/sqlite/20260704_000017_liquidacion_review_summary_snapshot.sql`
- Siguiente paso recomendado:
  - valorar si el historial de revisiones debe mostrar también una muestra corta navegable de incidencias agregadas y no solo sus conteos.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Auditoria / Summary snapshot
- Impacto funcional:
  - El agregado `issue_resolution_summary` deja de transportar solo conteos y muestra corta textual: cada item embebe ya `current_context` y `previous_context` listos para consumo.
  - Ese contexto agregado conserva `label`, `url` y foco semántico (`focus_type`, `focus_value`, `focus_aux`), de modo que historial operativo y export pueden reutilizar navegación ya resuelta sin reconstruirla desde `issue_code` en cada superficie.
  - El runtime de snapshot y el `.xls` estructurado quedan así más alineados como contrato reutilizable de auditoría, no solo como presentación puntual de la vista.
- Contratos afectados:
  - `summary_snapshot_json` en `mod_energia_liquidacion_ejecuciones`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/export_liquidacion_resumen_xls.php`
  - `modules/energia/views/liquidacion_detalle.php`
- Siguiente paso recomendado:
  - valorar si revisiones persistidas (`mod_energia_liquidacion_revisiones`) deben guardar y reutilizar este mismo agregado enriquecido para cerrar del todo el contrato auditable de incidencias.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Auditoria / Summary snapshot
- Impacto funcional:
  - `execution_summary` deja ya de guardar solo dataset económico/histórico y añade un agregado `issue_resolution_summary` con conteos de resoluciones persistidas.
  - El detalle de `Historial operativo` puede leer así `resueltas`, `asumidas` y `pendientes` sin recalcular desde tabla viva cada evento auditado.
  - Ese mismo historial muestra ya además una muestra resumida de incidencias agregadas y su estado, no solo el contador global.
  - La muestra es ya navegable: cada incidencia puede reabrir su contexto actual o anterior regenerándolo desde el helper común y `issue_code`.
  - El mismo agregado se reutiliza también al exportar el `.xls`, alineando auditoría, historial y fichero estructurado.
- Contratos afectados:
  - `summary_snapshot_json` en `mod_energia_liquidacion_ejecuciones`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/views/liquidacion_detalle.php`
  - `modules/energia/actions/export_liquidacion_resumen_xls.php`
- Siguiente paso recomendado:
  - decidir si conviene llevar también la navegación agregada a exportes o reservarla a runtime/HTMX dentro del CRM.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Exportacion / Incidencias
- Impacto funcional:
  - `export_liquidacion_resumen_xls` deja de exportar solo dataset e histórico agregado y pasa a listar también las resoluciones persistidas de incidencia.
  - El bloque reutiliza el helper común de foco semántico para reconstruir contexto actual/anterior de cada resolución sin duplicar el mapeo dentro del export.
  - El `.xls` gana así trazabilidad más operativa cuando la revisión sale del runtime del CRM y circula como fichero.
- Contratos afectados:
  - `router.php?view=energia_liquidaciones&action=export_liquidacion_resumen_xls`
- Archivos clave:
  - `modules/energia/actions/export_liquidacion_resumen_xls.php`
  - `modules/energia/actions/_common.php`
- Siguiente paso recomendado:
  - decidir si estas resoluciones exportadas deben compactarse en resumen ejecutivo o mantenerse con URL/contexto completo para auditoría.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Incidencias / Auditoria
- Impacto funcional:
  - `save_liquidacion_issue_resolution` deja ya traza en `mod_energia_liquidacion_ejecuciones` igual que cierres, reaperturas, recálculos y exportes.
  - Cada resolución persistida conserva actor, estado, `preflight_snapshot` y `summary_snapshot`, incluyendo el resumen histórico asistido por comercial, carrier y cuenta ya incorporado al runtime.
  - El evento persiste además `summary_snapshot.issue_resolution` con `issue_code`, `scope`, `label`, estado exacto y contexto navegable (`context_url`, `context_label`), junto a su alternativa histórica (`previous_context_url`, `previous_context_label`) cuando existe.
  - Esa misma estructura guarda ahora también foco semántico (`context_focus_type`, `context_focus_value`, `context_focus_aux` y equivalentes `previous_*`) para regenerar la navegación aunque cambie la URL renderizada.
  - La lógica de mapeo entre incidencia y foco navegable deja además de vivir solo en la vista y pasa a helpers comunes de `_common.php`, preparados para reutilizarse en otras superficies del módulo.
  - El `Historial operativo` del detalle deja de tratar estas resoluciones como un cierre genérico, las muestra con etiqueta propia, refleja ya si quedaron `pendiente`, `asumida` o `resuelta` y puede reabrir tanto el contexto filtrado actual como el anterior que motivó la incidencia incluso si falta la URL persistida.
- Contratos afectados:
  - `router.php?view=energia_liquidacion_detalle&action=save_liquidacion_issue_resolution&id={id}`
- Archivos clave:
  - `modules/energia/actions/save_liquidacion_issue_resolution.php`
  - `modules/energia/views/liquidacion_detalle.php`
- Siguiente paso recomendado:
  - decidir si conviene hacer que exportes o revisiones persistidas consuman ya estos helpers comunes para no duplicar el contrato semántico en otras superficies.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Exportacion
- Impacto funcional:
  - `export_liquidacion_resumen_xls` incorpora ya un bloque de `Resumen historico asistido`.
  - El `.xls` resume el mayor desvío por comercial, carrier y cuenta frente al cierre anterior, manteniendo la exportación alineada con la lectura guiada del detalle.
  - La conciliación histórica deja así de vivir solo en pantalla y puede acompañar también la revisión offline o el envío interno del período.
  - El `summary_snapshot` de ejecuciones/exportes guarda además esa misma síntesis histórica para que el historial operativo no pierda ese contexto.
- Contratos afectados:
  - `router.php?view=energia_liquidaciones&action=export_liquidacion_resumen_xls`
- Archivos clave:
  - `modules/energia/actions/export_liquidacion_resumen_xls.php`
  - `modules/energia/actions/_common.php`
- Siguiente paso recomendado:
  - decidir si la exportación debe incluir también el contexto accionable asociado o mantenerse solo como síntesis histórica.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Detalle / Incidencias
- Impacto funcional:
  - `Energia · Liquidacion detalle` reutiliza ya los desvíos históricos también dentro de incidencias relevantes de recoveries, pending carrier, cuentas pendientes y cuadre contable.
  - La resolución deja de partir solo del contador o del listado bruto y recibe una pista de cuál comercial, carrier o cuenta empeora más frente al cierre anterior.
  - La conciliación se vuelve así más asistida y más cercana al uso diario de contabilidad en Iberlux.
- Contratos afectados:
  - `router.php?view=energia_liquidacion_detalle&id={id}&line_owner={nombre}`
  - `router.php?view=energia_liquidacion_detalle&id={id}&line_carrier={nombre}`
  - `router.php?view=energia_liquidacion_detalle&id={id}&account_focus={cuenta}`
- Archivos clave:
  - `modules/energia/views/liquidacion_detalle.php`
- Siguiente paso recomendado:
  - decidir si estas pistas históricas deben guardarse o reflejarse también en las resoluciones persistidas de incidencia.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Detalle / Preflight guiado
- Impacto funcional:
  - `Energia · Liquidacion detalle` resume ya automáticamente el principal desvío histórico por comercial, carrier y cuenta frente al cierre materializado anterior.
  - El preflight deja así de ser solo una suma de contadores y pasa a sugerir por dónde empezar la revisión operativa dentro del mismo período.
  - Cada desvío detectado abre su contexto directo mediante `line_owner`, `line_carrier` o `account_focus`.
- Contratos afectados:
  - `router.php?view=energia_liquidacion_detalle&id={id}&line_owner={nombre}`
  - `router.php?view=energia_liquidacion_detalle&id={id}&line_carrier={nombre}`
  - `router.php?view=energia_liquidacion_detalle&id={id}&account_focus={cuenta}`
- Archivos clave:
  - `modules/energia/views/liquidacion_detalle.php`
- Siguiente paso recomendado:
  - decidir si esos desvíos históricos deben influir también en el estado/resolución de incidencias de integridad o quedar solo como guía visual.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Detalle / Comparativa cuentas
- Impacto funcional:
  - `Energia · Liquidacion detalle` compara ya también el preview contable por cuenta frente a la liquidación materializada anterior.
  - La lectura resume balance actual/anterior, debe/haber y líneas por cuenta, con acceso directo al mismo `account_focus` en ambos períodos.
  - El módulo cierra así el triángulo de revisión dentro del detalle: comercial, carrier y cuenta contable.
- Contratos afectados:
  - `router.php?view=energia_liquidacion_detalle&id={id}&account_focus={cuenta}`
- Archivos clave:
  - `modules/energia/views/liquidacion_detalle.php`
- Siguiente paso recomendado:
  - decidir si conviene conectar las incidencias de integridad con esta comparativa histórica para señalar automáticamente qué cuenta empeoró respecto al cierre anterior.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Detalle / Comparativa carrier
- Impacto funcional:
  - `Energia · Liquidacion detalle` añade también comparativa por comercializadora frente a la liquidación materializada anterior.
  - La lectura resume delta de `neto`, `contracts`, `recoveries` y `pending carrier`, y permite abrir esa misma carrier en el período actual o en el anterior.
  - La revisión del período gana así una segunda dimensión más financiera, útil cuando el desvío no viene del comercial sino del mix de carrier o del pendiente de pago.
- Contratos afectados:
  - `router.php?view=energia_liquidacion_detalle&id={id}&line_carrier={nombre}`
- Archivos clave:
  - `modules/energia/views/liquidacion_detalle.php`
- Siguiente paso recomendado:
  - decidir si conviene llevar esta misma comparación al eje contable (`account_focus`) para cerrar el triángulo comercial/carrier/cuenta.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Detalle / Comparativa comercial
- Impacto funcional:
  - `Energia · Liquidacion detalle` añade una comparativa por comercial contra la liquidación materializada anterior del período.
  - La comparación resume delta de `comercial`, `neto`, `recoveries` y volumen de líneas, y permite abrir el mismo comercial filtrado tanto en el período actual como en el anterior.
  - El detalle se acerca así más a `periodo_ver.php`, donde la revisión útil no acaba en el total global sino en cómo se mueve cada responsable entre cierres consecutivos.
- Contratos afectados:
  - `router.php?view=energia_liquidacion_detalle&id={id}&line_owner={nombre}`
- Archivos clave:
  - `modules/energia/views/liquidacion_detalle.php`
- Siguiente paso recomendado:
  - decidir si conviene trasladar esta comparativa también a nivel de comercializadora o de cuentas contables cuando el desvío sea financiero y no comercial.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Detalle / Conciliacion
- Impacto funcional:
  - `Energia · Liquidacion detalle` permite ya navegar dentro del mismo período por `comercial`, `comercializadora`, `recoveries` y `cuenta contable` sin abrir pantallas paralelas.
  - Los resúmenes laterales reutilizan los filtros propios del detalle (`line_owner`, `line_carrier`, `line_type`, `account_focus`) para convertir lectura económica en revisión accionable.
  - La superficie se acerca así más a `periodo_ver.php`, donde el valor no está solo en ver totales sino en bajar rápido al subconjunto exacto que explica el desvío.
- Contratos afectados:
  - `router.php?view=energia_liquidacion_detalle&id={id}&line_owner={nombre}`
  - `router.php?view=energia_liquidacion_detalle&id={id}&line_carrier={nombre}`
  - `router.php?view=energia_liquidacion_detalle&id={id}&line_type={comision|recuperacion}`
  - `router.php?view=energia_liquidacion_detalle&id={id}&account_focus={cuenta}`
- Archivos clave:
  - `modules/energia/views/liquidacion_detalle.php`
- Siguiente paso recomendado:
  - decidir si conviene añadir una comparativa explícita por comercial dentro del detalle, no solo filtros, para acercarse más al comportamiento de `periodo_ver.php`.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Comparativa periodos
- Impacto funcional:
  - `Energia · Liquidaciones` amplía su comparativa rápida frente al último período materializado del mismo scope.
  - La comparación deja de quedarse en `bruto`, `comerciales`, `contratos` y `recoveries` y añade también `empresa`, `directores`, `gerentes`, `recuperación BA` y `pending carrier`.
  - La bandeja gana así una lectura más cercana a contabilidad para detectar variaciones de reparto y presión operativa sin abrir otra vista.
  - Esa comparativa deja además navegación accionable: recoveries abre el mismo detalle con `line_type=recuperacion` y `pending carrier` puede saltar al listado vivo de contratos pendientes del scope actual cuando el período abierto aún no existe.
- Contratos afectados:
  - `router.php?view=energia_liquidaciones`
  - `router.php?view=energia_liquidacion_detalle&id={id}&line_type={comision|recuperacion}`
- Archivos clave:
  - `modules/energia/views/liquidaciones.php`
- Siguiente paso recomendado:
  - seguir profundizando conciliación en el detalle y decidir si conviene enlazar estas métricas ampliadas con focos directos a cuentas o incidencias concretas.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Preferencias de usuario
- Impacto funcional:
  - `Energia · Liquidaciones` persiste ya por usuario su preferencia de `orden` y `por página`.
  - La preferencia vive en `user_settings` con clave modular `energia_liquidaciones_view_v1` y solo guarda forma de lectura, no filtros de negocio.
- Contratos afectados:
  - `POST actions/usuarios/save_setting.php`
  - `setting_key=energia_liquidaciones_view_v1`
- Archivos clave:
  - `modules/energia/views/liquidaciones.php`
  - `actions/usuarios/save_setting.php`
- Siguiente paso recomendado:
  - decidir si esa persistencia debe ampliarse a columnas/densidad visual y si la comparativa rápida necesita más métricas económicas.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Orden operativo
- Impacto funcional:
  - `Energia · Liquidaciones` admite ya orden configurable por `periodo`, `bruto`, `importe visible` y `recoveries`.
  - El orden se aplica sobre el dataset ya filtrado y scoped del módulo, preservando paginación y recálculo visible por página.
  - `visible_desc` ordena por el importe realmente visible para el scope/segmento activo, no por el bruto global del período.
- Contratos afectados:
  - `router.php?view=energia_liquidaciones`
  - query param `liq_sort`
- Archivos clave:
  - `modules/energia/views/liquidaciones.php`
- Siguiente paso recomendado:
  - decidir si conviene persistir preferencias de orden/vista por usuario y si la comparativa rápida debe incorporar más métricas económicas.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Comparativa periodos
- Impacto funcional:
  - `Energia · Liquidaciones` compara ahora el preview del período abierto con la última liquidación materializada anterior del mismo scope.
  - La comparación reutiliza el mismo recorte jerárquico y económico activo y muestra delta sobre `bruto`, `comerciales`, `contratos` y `recoveries`.
  - La bandeja gana así una referencia histórica inmediata sin obligar a abrir otra vista contable paralela.
- Contratos afectados:
  - `router.php?view=energia_liquidaciones`
- Archivos clave:
  - `modules/energia/views/liquidaciones.php`
  - `modules/energia/actions/_common.php`
- Siguiente paso recomendado:
  - decidir si hace falta orden económico configurable en la lista y si la comparativa debe incorporar también más métricas como `empresa`, `gerentes` o `pending carrier`.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / KPI paginados
- Impacto funcional:
  - `Energia · Liquidaciones` distingue ya entre total del conjunto filtrado y subtotal de la página actual en la cabecera KPI.
  - La vista evita así mezclar en la misma etiqueta métricas del dataset completo filtrado y métricas de las filas realmente renderizadas.
- Contratos afectados:
  - `router.php?view=energia_liquidaciones`
- Archivos clave:
  - `modules/energia/views/liquidaciones.php`
- Siguiente paso recomendado:
  - valorar comparativa directa entre preview del período abierto y última liquidación cerrada del mismo scope, y decidir si hace falta orden económico configurable en la bandeja.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Preview abierto
- Impacto funcional:
  - El preview del período abierto en `Energia · Liquidaciones` hereda ya los filtros económicos activos por `comercial` y `comercializadora`.
  - La previsión mantiene así coherencia con la lista inferior del mismo período y evita mostrar arriba una lectura global mientras abajo se trabaja una lectura segmentada.
- Contratos afectados:
  - `router.php?view=energia_liquidaciones`
  - query params `liq_owner`, `liq_carrier`
- Archivos clave:
  - `modules/energia/views/liquidaciones.php`
  - `modules/energia/actions/_common.php`
- Siguiente paso recomendado:
  - decidir si conviene comparar visualmente este preview filtrado con la última liquidación cerrada del mismo scope y si hay que distinguir mejor totales filtrados frente a totales paginados.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Filtros economicos
- Impacto funcional:
  - `Energia · Liquidaciones` añade filtros operativos por `comercial` y `comercializadora` sobre períodos ya materializados.
  - El recorte se resuelve sobre líneas reales de `mod_energia_liquidacion_items`, manteniendo el scope jerárquico automático del módulo y evitando exponer liquidaciones fuera del contexto visible.
  - El importe visible pendiente reutiliza esos filtros cuando aplica para no mezclar lectura global y lectura segmentada del período.
- Contratos afectados:
  - `router.php?view=energia_liquidaciones`
  - query params `liq_owner`, `liq_carrier`
- Archivos clave:
  - `modules/energia/views/liquidaciones.php`
  - `modules/energia/actions/_common.php`
- Siguiente paso recomendado:
  - decidir si el preview del período abierto debe adoptar también estos filtros económicos y si la UI debe distinguir mejor entre totales filtrados y totales de página.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Recalculo paginado
- Impacto funcional:
  - `Energia · Liquidaciones` corrige el lote `Recalcular visibles` para que solo envíe ids de la página actualmente renderizada.
  - Se mantiene la paginación, los filtros y el scope jerárquico ya introducidos, pero desaparece el riesgo de recalcular liquidaciones fuera del contexto visible inmediato.
- Contratos afectados:
  - `router.php?view=energia_liquidaciones`
  - `router.php?view=energia_liquidaciones&action=recalculate_liquidaciones_batch`
- Archivos clave:
  - `modules/energia/views/liquidaciones.php`
- Siguiente paso recomendado:
  - decidir si conviene diferenciar mejor en UI los totales del conjunto filtrado frente a los de la página visible y si hacen falta filtros económicos extra por responsable o carrier.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Paginacion operativa
- Impacto funcional:
  - `Energia · Liquidaciones` deja de truncarse a un `LIMIT 24` fijo y pasa a soportar paginación real en la propia vista.
  - La paginación preserva `liq_estado`, `liq_preflight`, `liq_periodo_desde`, `liq_periodo_hasta` y añade `liq_page` / `liq_per_page` como parte del contrato operativo interno.
  - `Recalcular visibles` queda alineado con la página realmente renderizada, evitando actuar sobre registros fuera de la página actual.
- Contratos afectados:
  - `router.php?view=energia_liquidaciones`
  - query params `liq_page`, `liq_per_page`
- Archivos clave:
  - `modules/energia/views/liquidaciones.php`
- Siguiente paso recomendado:
  - decidir si la bandeja debe sumar filtros económicos por carrier o responsable y si conviene diferenciar mejor totales globales del filtro frente a totales de página.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Bandeja operativa
- Impacto funcional:
  - `Energia · Liquidaciones` deja de ser una lista corta casi fija y pasa a soportar filtros operativos por estado, preflight y rango de período.
  - La vista mantiene el scope jerárquico del módulo, pero permite trabajar la capa económica de forma más cercana a `contabilidad.php` sin tocar el core.
  - `Recalcular visibles` sigue usando solo los ids renderizados por la propia vista, ahora ya depurados también por estos filtros.
- Contratos afectados:
  - `router.php?view=energia_liquidaciones`
  - query params `liq_estado`, `liq_preflight`, `liq_periodo_desde`, `liq_periodo_hasta`
- Archivos clave:
  - `modules/energia/views/liquidaciones.php`
- Siguiente paso recomendado:
  - decidir si la bandeja necesita paginación real o filtros adicionales por responsable/carrier para seguir acercando el módulo a `contabilidad.php`.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Liquidaciones / Reapertura controlada
- Impacto funcional:
  - Nueva acción `reopen_liquidacion` para reabrir períodos materializados no pagados dentro del mismo registro de liquidación.
  - La reapertura se aplica de forma conservadora y escalonada:
    - `cerrada -> borrador`
    - `aprobada -> cerrada`
  - `pagada` queda fuera del flujo para no revertir recoveries ya aplicadas ni introducir incoherencias contables sin circuito compensatorio explícito.
  - El listado y el detalle del período exponen ya CTA de reapertura y el historial operativo registra también esta transición.
- Contratos afectados:
  - `router.php?view=energia_liquidaciones&action=reopen_liquidacion`
  - `router.php?view=energia_liquidacion_detalle&action=reopen_liquidacion&id={id}`
- Archivos clave:
  - `modules/energia/actions/reopen_liquidacion.php`
  - `modules/energia/views/liquidaciones.php`
  - `modules/energia/views/liquidacion_detalle.php`
  - `modules/energia/manifest.json`
- Siguiente paso recomendado:
  - decidir si debe existir un flujo compensatorio específico para reapertura de `pagada` o si el contrato del módulo debe seguir prohibiéndolo.

- Fecha: 2026-07-04
- Area(s): Modulo externo / Energia / Renovaciones / Operaciones
- Impacto funcional:
  - Nueva vista `router.php?view=energia_renovaciones` como bandeja específica para contratos `pendientes de renovar`, separada del monitor general `energia_vencimientos`.
  - La bandeja reutiliza el mismo snapshot de vencimientos y el mismo scope jerárquico por defecto del módulo (`director -> gerente -> comercial`) para enfocar trabajo operativo real y no solo seguimiento histórico.
  - `Energia · Operaciones` y `Energia · Vencimientos` enlazan ya a esta superficie dedicada, permitiendo abrir renovación guiada sin mezclar contratos ya renovados o no pendientes.
- Contratos afectados:
  - `router.php?view=energia_renovaciones`
  - `router.php?view=energia_operaciones`
  - `router.php?view=energia_vencimientos`
  - `router.php?view=energia_contrato_form&id=0&renew_from={id}`
- Archivos clave:
  - `modules/energia/views/renovaciones.php`
  - `modules/energia/views/operaciones.php`
  - `modules/energia/views/vencimientos.php`
  - `modules/energia/manifest.json`
- Siguiente paso recomendado:
  - decidir si la bandeja debe incorporar presets extra por SLA y si el dashboard principal debe apuntar también a `energia_renovaciones`.

- Fecha: 2026-07-03
- Area(s): Modulo externo / Energia / Renovaciones / Automatizacion modular
- Impacto funcional:
  - `energia` ya publica vencimientos pendientes de renovación al anchor core `module.lifecycle.collect`, de modo que el cron unificado puede disparar notificaciones y tareas sin tocar SSE ni crear procesos propios del módulo.
  - La automatización reutiliza el estado real del monitor Iberlux de vencimientos y excluye contratos ya renovados, evitando alertas duplicadas sobre expedientes resueltos.
  - `Energia · Configuracion` permite activar/desactivar alertas, definir ventana de aviso en días y decidir si además de notificación debe abrirse tarea automática.
  - `Energia · Operaciones` consume ahora ese mismo snapshot para mostrar una cola rápida de renovaciones pendientes con CTA directo a expediente o renovación guiada.
  - El widget `Energia` del dashboard principal deja de ser un KPI plano y pasa a mostrar trabajo pendiente real (renovaciones, recoveries, desbloqueos, actividad), además de ocultar el bruto estimado cuando el usuario no tiene permiso económico.
  - Si el usuario sí puede ver comisiones, el dashboard añade también periodos de liquidación pendientes por aprobar o pagar con importe visible según su scope (comercial, gerente, director o global).
  - El módulo centraliza además un scope sectorial por defecto basado en jerarquía (`director -> gerente -> comercial`) y lo reutiliza en dashboard, contratos, vencimientos, operaciones, informes y liquidaciones cuando no hay filtros explícitos.
  - `Energia · Liquidaciones` incorpora preview del período abierto actual con contratos, recoveries y reparto estimado por comercial, acercando el comportamiento al `contabilidad.php` del CRM Iberlux sin introducir tablas core nuevas.
  - `Energia · Liquidacion detalle` añade ahora un consolidado contable por comercial y por comercializadora, útil para revisar netos, recoveries, pagos pendientes y cobertura de cuentas antes de exportar asientos.
  - `Energia · Liquidaciones` y `Energia · Liquidacion detalle` exponen ya calendario operativo del período con `corte` y `pago previsto` según la regla Iberlux del tercer viernes.
  - El preview del período abierto deja de ser solo un total y pasa a mostrar previsión neta por comercial y por comercializadora, incluyendo recoveries y contratos aún pendientes de pago por carrier.
  - `energia` puede disparar ya automatización inmediata por eventos de contrato (`creado`, `activado`, `baja/cancelación`, `cambio de estado`) usando `app_module_automation()` para notificación, tarea opcional, nota opcional y webhook saliente `energia.contract.*`, sin tocar SSE ni introducir procesos propios.
  - `Energia · Liquidacion detalle` incorpora además preview del asiento contable con cuadre `debe/haber` y agregado por cuenta, reutilizando exactamente la misma lógica de `export_liquidacion_asientos_csv`.
  - `Energia · Liquidacion detalle` incorpora también controles de integridad que comparan cabecera, líneas y asiento para detectar descuadres del período antes de cerrar o exportar.
  - El cierre `close_liquidacion` deja de depender solo de cobertura jerárquica: el mismo preflight bloquea ahora también descuadres económicos o cuentas contables ausentes y deja recoveries/pagos carrier pendientes como avisos operativos visibles en listado y detalle.
  - Nueva acción modular `export_liquidacion_resumen_xls` que genera un `.xls` estructurado con metadata de cálculo, estado de preflight, resumen por comercial, detalle contractual, resumen por comercializadora e integridad contable, acercando el módulo a `api_export_periodo.php` del CRM Iberlux sin romper los CSV existentes.
  - `Energia · Liquidacion detalle` deja de ser una tabla estática y añade búsqueda + paginación de líneas, manteniendo los resúmenes sobre el dataset completo y preservando el contexto al exportar o auditar recoveries.
  - Nueva migración `20260703_000013_liquidacion_integrity_review` y acción `save_liquidacion_integrity_review` para persistir trazabilidad operativa de la revisión económica de cada liquidación (`nota + usuario + fecha`) y arrastrarla también al export estructurado.
  - Nueva migración `20260703_000014_liquidacion_integrity_review_history` para conservar histórico de revisiones de integridad por liquidación con snapshot del preflight, evitando perder contexto cuando la nota de cabecera se actualiza.
  - Nueva migración `20260703_000015_liquidacion_issue_resolutions` y acción `save_liquidacion_issue_resolution` para registrar resolución o asunción por incidencia concreta de integridad dentro de cada liquidación.
  - El detalle de liquidación muestra ya además contexto accionable para ciertas incidencias (`missing_account_assignments`, `pending_carrier_payments`, `recoveries_pending`) con enlaces directos a comercializadoras o contratos afectados.
  - La incidencia `asiento_difference` puede reabrir ahora el mismo detalle con `account_focus={cuenta}` para aislar movimientos previstos de una cuenta contable concreta sin salir de la liquidación.
  - Nueva migración `20260703_000016_liquidacion_execution_audit` y tabla `mod_energia_liquidacion_ejecuciones` para auditar transiciones operativas y exportes principales (`close`, `approve`, `pay`, `recalculate`, `export csv`, `export asientos`, `export resumen`) con actor, resultado, versión lógica, snapshot del preflight y resumen económico/contable del dataset.
  - Nueva acción `recalculate_liquidacion` para recalcular una liquidación ya materializada sobre el mismo registro, preservando estado y recoveries tratadas, y bloqueando el commit si el nuevo preflight queda inconsistente.
  - Nueva acción `recalculate_liquidaciones_batch` para recalcular por lote las liquidaciones visibles ya materializadas, reutilizando el recalculado puntual y devolviendo resumen agregado de OK/bloqueos/errores.
  - `close_liquidacion`, `approve_liquidacion`, `pay_liquidacion`, `recalculate_liquidacion` y los exportes de liquidación dejan de ser eventos opacos: errores y ejecuciones válidas quedan trazados y visibles en `Energia · Liquidacion detalle`.
- Contratos afectados:
  - hook interno `module.lifecycle.collect`
  - `router.php?view=energia_admin&action=save_settings`
  - `router.php?view=energia_vencimientos&scope=todos&renewal_status=pendientes`
  - `router.php?view=energia_liquidacion_detalle&id={id}`
  - `router.php?view=energia_liquidacion_detalle&id={id}&account_focus={cuenta}`
  - `router.php?view=energia_liquidaciones`
  - `router.php?view=energia_liquidaciones&action=export_liquidacion_resumen_xls`
  - `router.php?view=energia_liquidacion_detalle&action=export_liquidacion_resumen_xls&id={id}`
  - `router.php?view=energia_liquidaciones&action=recalculate_liquidacion`
  - `router.php?view=energia_liquidaciones&action=recalculate_liquidaciones_batch`
  - `router.php?view=energia_liquidacion_detalle&action=recalculate_liquidacion&id={id}`
  - `router.php?view=energia_liquidacion_detalle&action=save_liquidacion_integrity_review&id={id}`
  - `router.php?view=energia_liquidacion_detalle&action=save_liquidacion_issue_resolution&id={id}`
  - `router.php?view=energia_contratos&action=save_contract`
  - contrato interno `mod_energia_liquidacion_ejecuciones`
- Archivos clave:
  - `modules/energia/hooks/lifecycle_collect.php`
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/save_settings.php`
  - `modules/energia/actions/save_contract.php`
  - `modules/energia/actions/export_liquidacion_asientos_csv.php`
  - `modules/energia/actions/recalculate_liquidacion.php`
  - `modules/energia/actions/recalculate_liquidaciones_batch.php`
  - `modules/energia/views/admin.php`
  - `modules/energia/mounts/dashboard_widget.php`
  - `modules/energia/manifest.json`
  - `modules/energia/views/liquidaciones.php`
  - `modules/energia/views/liquidacion_detalle.php`
  - `modules/energia/db/migrations/mysql/20260703_000016_liquidacion_execution_audit.sql`
  - `modules/energia/db/migrations/sqlite/20260703_000016_liquidacion_execution_audit.sql`
- Siguiente paso recomendado:
  - decidir si hace falta reapertura controlada de liquidaciones o si el recalculado puntual/global ya cubre el ciclo operativo que Iberlux necesitaba.

---

- Fecha: 2026-07-03
- Area(s): Modulo externo / Energia / Vencimientos / Renovaciones / Operaciones
- Impacto funcional:
  - El monitor `energia_vencimientos` ya no trata igual todos los contratos con retrocomisión: distingue `pendientes de renovar` frente a `ya renovados`.
  - Si un contrato ya tiene renovación hija activa, la UI evita duplicar acción y ofrece `Ver renovación` en lugar de lanzar otra renovación paralela.
  - La cabecera de contratos y `Energia · Operaciones` reutilizan ahora este resumen para elevar vencimientos reales y renovaciones ya resueltas al tablero principal.
- Contratos afectados:
  - `router.php?view=energia_vencimientos`
  - `router.php?view=energia_operaciones`
  - `router.php?view=energia_contratos`
  - contrato interno `mod_energia_contratos.renewed_from_contract_id`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/views/vencimientos.php`
  - `modules/energia/views/operaciones.php`
  - `modules/energia/views/panel.php`
- Siguiente paso recomendado:
  - decidir si el siguiente bloque debe ser cron/alertas de vencimiento o integración del estado “ya renovado” en más KPIs y filtros de cliente.

---

- Fecha: 2026-07-03
- Area(s): Modulo externo / Energia / Renovaciones / Trazabilidad
- Impacto funcional:
  - Las renovaciones de `energia` pueden persistir ya relación explícita con su contrato origen mediante `mod_energia_contratos.renewed_from_contract_id`.
  - Guardar un contrato con `renew_from` deja rastro en timeline tanto en el contrato nuevo como en el origen, acercando el histórico modular al comportamiento Iberlux.
  - El expediente y el panel 360 del cliente muestran ya si un contrato es renovación y qué renovaciones hijas se generaron desde él.
- Contratos afectados:
  - `router.php?view=energia_contrato_form&id=0&renew_from={id}`
  - `router.php?view=energia_contrato_form&id={id}`
  - contrato interno `mod_energia_contratos.renewed_from_contract_id`
  - contrato interno `mod_energia_eventos.tipo = contrato_renovado_desde|contrato_renovacion_generada`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/save_contract.php`
  - `modules/energia/views/form.php`
  - `modules/energia/mounts/client_panel.php`
  - `modules/energia/db/install.mysql.sql`
  - `modules/energia/db/install.sqlite.sql`
  - `modules/energia/db/migrations/mysql/20260703_000012_contract_renewal_links.sql`
  - `modules/energia/db/migrations/sqlite/20260703_000012_contract_renewal_links.sql`
- Siguiente paso recomendado:
  - decidir si el monitor de vencimientos debe considerar “ya renovado” como estado operativo propio para evitar duplicar trabajo.

---

- Fecha: 2026-07-03
- Area(s): Modulo externo / Energia / Vencimientos / Renovaciones
- Impacto funcional:
  - El módulo incorpora la vista `router.php?view=energia_vencimientos` para monitorizar contratos con retrocomisión vencida o próxima a vencer.
  - El cálculo opera sobre `retrocomision` y `fecha_activacion`/`fecha_alta`, clasificando vencidos, vencimientos a 30 días y vencimientos a 60 días sin tocar el core.
  - Cada registro puede abrir una renovación nueva mediante `router.php?view=energia_contrato_form&id=0&renew_from={id}`, con precarga de titular, suministro y condiciones comerciales base.
- Contratos afectados:
  - `router.php?view=energia_vencimientos`
  - `router.php?view=energia_contrato_form&id=0&renew_from={id}`
  - contrato interno `mod_energia_contratos.datos_json -> retrocomision`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/views/vencimientos.php`
  - `modules/energia/views/form.php`
  - `modules/energia/views/panel.php`
  - `modules/energia/views/operaciones.php`
  - `modules/energia/manifest.json`
- Siguiente paso recomendado:
  - decidir si la renovación debe persistir relación explícita entre contrato origen y contrato renovado para explotar histórico y reporting.

---

- Fecha: 2026-07-03
- Area(s): Modulo externo / Energia / Clientes CRM / Relink manual
- Impacto funcional:
  - Los contratos activos que siguen sin `client_id` ya pueden reintentar su vinculación CRM mediante `router.php?view=energia_contratos&action=sync_contract_client`.
  - Lista, kanban y expediente muestran ahora el estado `Sin cliente CRM` y un CTA directo `Vincular cliente` para no dejar contratos heredados fuera del 360.
  - La acción reutiliza la lógica de autocreación/enlace por documento o nombre y registra evento `cliente_crm_vinculado` en la timeline del expediente cuando resuelve el vínculo.
- Contratos afectados:
  - `router.php?view=energia_contratos&action=sync_contract_client`
  - `router.php?view=energia_contrato_form&id={id}`
  - `router.php?view=energia_contratos`
  - `router.php?view=energia_contratos&modo=kanban`
  - contrato interno `mod_energia_contratos.client_id`
  - contrato interno `mod_energia_eventos.tipo = cliente_crm_vinculado`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/sync_contract_client.php`
  - `modules/energia/views/form.php`
  - `modules/energia/views/table.php`
  - `modules/energia/views/kanban.php`
  - `modules/energia/manifest.json`
- Siguiente paso recomendado:
  - decidir si conviene añadir relink masivo o auditoría específica de contratos aún huérfanos de cliente.

---

- Fecha: 2026-07-03
- Area(s): Modulo externo / Energia / Clientes CRM / Vinculación
- Impacto funcional:
  - Guardar contrato desde `energia` intenta ya enlazar un cliente CRM por `cliente_doc` o nombre cuando no llega `client_id`.
  - Si no hay coincidencia, el módulo crea un cliente mínimo en `clients` con nombre, documento y dirección básica compatible con el core actual.
  - La tabla y el expediente del contrato exponen acceso directo a `router.php?view=clientes&modo=detalle&id={client_id}` cuando existe vínculo CRM.
  - Esto reduce contratos huérfanos y acerca el flujo modular al 360 real de cliente que exige la réplica Iberlux.
- Contratos afectados:
  - `router.php?view=energia_contratos&action=save_contract`
  - contrato interno `mod_energia_contratos.client_id`
  - core `clients`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/save_contract.php`
- Siguiente paso recomendado:
  - decidir si la vinculación automática debe abrir también lógica de tipo de cliente y representantes.

---

- Fecha: 2026-07-03
- Area(s): Modulo externo / Energia / Contratos / Papelera / Retencion
- Impacto funcional:
  - La papelera de `energia` incorpora ya purga permanente desde la vista archivada y desde el expediente en solo lectura.
  - La purga queda bloqueada cuando el contrato ya participa en `mod_energia_liquidacion_items`, evitando borrar por cascada histórico económico emitido.
  - El módulo se acerca al patrón Iberlux de papelera administrable, pero manteniendo guardas compatibles con la arquitectura modular actual.
- Contratos afectados:
  - `router.php?view=energia_contratos&archived=1`
  - `router.php?view=energia_contratos&action=purge_contract`
  - `router.php?view=energia_contrato_form&id={id}`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/purge_contract.php`
  - `modules/energia/views/table.php`
  - `modules/energia/views/form.php`
  - `modules/energia/manifest.json`
- Siguiente paso recomendado:
  - decidir si la purga debe incorporar retención mínima o quedar visible solo cuando no exista ningún rastro económico.

---

- Fecha: 2026-07-03
- Area(s): Modulo externo / Energia / Contratos / Duplicados / Titularidad
- Impacto funcional:
  - El bloqueo preventivo por duplicados de `energia` amplía criterio y ya contempla también `cliente_doc` además de `CUPS` y `CUPS gas`.
  - La cola `Energia · Desbloqueos` puede reflejar ahora conflictos de titularidad, no solo de suministro.
  - Editar `cliente_doc` revalida igualmente el expediente y puede bloquearlo o desbloquearlo igual que ocurre con los cambios de CUPS.
  - El expediente y la trazabilidad operativa quedan más cerca del alta Iberlux, donde la detección no se limita al identificador técnico del punto.
- Contratos afectados:
  - `router.php?view=energia_contratos&action=save_contract`
  - contrato interno `mod_energia_contratos.cliente_doc`
  - contrato interno `mod_energia_desbloqueos.criterio`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/save_contract.php`
- Siguiente paso recomendado:
  - valorar si la detección documental debe discriminar tipos de documento o normalizaciones específicas por país.

---

- Fecha: 2026-07-03
- Area(s): Modulo externo / Energia / Operaciones / Duplicados
- Impacto funcional:
  - La cola `Energia · Desbloqueos` deja de quedar escondida y pasa a tener contador visible en la cabecera de contratos.
  - `Energia · Operaciones` incorpora KPI específico y mini bandeja de revisiones pendientes de duplicado con acceso directo a la cola.
  - La visibilidad del trabajo bloqueado ya puede filtrarse también por jerarquía comercial desde operaciones.
- Contratos afectados:
  - `router.php?view=energia_contratos`
  - `router.php?view=energia_operaciones`
  - `router.php?view=energia_desbloqueos&estado=pendiente`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/views/panel.php`
  - `modules/energia/views/operaciones.php`
- Siguiente paso recomendado:
  - decidir si además del contador hacen falta alertas proactivas por rol o SLA interno de revisión.

---

- Fecha: 2026-07-03
- Area(s): Modulo externo / Energia / Contratos / Integridad histórica
- Impacto funcional:
  - `energia` deja de borrar contratos físicamente y pasa a archivarlos con `mod_energia_contratos.deleted_at`.
  - Las superficies activas del módulo excluyen ya contratos archivados:
    - bandeja principal `lista` y `kanban`
    - cliente 360 / widget
    - informes
    - métricas de gerencias
    - calculadora
    - generación de nuevas liquidaciones
  - El detalle y las exportaciones de liquidaciones históricas siguen resolviendo contratos archivados para no romper auditoría ni CSV ya emitidos.
  - La edición, el cambio de estado y el borrado de contrato rechazan expedientes archivados; en instalaciones sin migración aplicada el borrado mantiene fallback compatible.
- Contratos afectados:
  - `router.php?view=energia_contratos&action=delete_contract`
  - `router.php?view=energia_contratos&action=save_contract`
  - `router.php?view=energia_contratos&action=update_contract_status`
  - `router.php?view=energia_contrato_form&id={id}`
  - `router.php?view=energia_calculadora&contract_id={id}`
  - contrato interno `mod_energia_contratos.deleted_at`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/delete_contract.php`
  - `modules/energia/actions/save_contract.php`
  - `modules/energia/actions/update_contract_status.php`
  - `modules/energia/views/form.php`
  - `modules/energia/views/table.php`
  - `modules/energia/views/kanban.php`
  - `modules/energia/views/informes.php`
  - `modules/energia/views/gerencias.php`
  - `modules/energia/views/calculadora.php`
  - `modules/energia/actions/create_liquidacion.php`
  - `modules/energia/mounts/client_panel.php`
  - `modules/energia/mounts/dashboard_widget.php`
  - `modules/energia/db/install.mysql.sql`
  - `modules/energia/db/install.sqlite.sql`
  - `modules/energia/db/migrations/mysql/20260703_000010_contract_soft_delete.sql`
  - `modules/energia/db/migrations/sqlite/20260703_000010_contract_soft_delete.sql`
- Siguiente paso recomendado:
  - aplicar `20260703_000010_contract_soft_delete.sql` y decidir si conviene una bandeja explícita de archivados con restauración controlada.

---

- Fecha: 2026-07-03
- Area(s): Modulo externo / Energia / Contratos / Papelera operativa
- Impacto funcional:
  - La vista principal de contratos incorpora alternancia `Activos / Papelera` para replicar mejor el flujo Iberlux de soft delete.
  - Los contratos archivados ya se pueden consultar en lista con fecha de archivado y restaurar sin salir del módulo.
  - El modo papelera desactiva `kanban` y concentra la recuperación en una tabla controlada para evitar mutaciones laterales sobre expedientes archivados.
- Contratos afectados:
  - `router.php?view=energia_contratos&archived=1`
  - `router.php?view=energia_contratos&action=restore_contract`
  - `router.php?view=energia_contratos_table&energia-archived=1`
- Archivos clave:
  - `modules/energia/views/panel.php`
  - `modules/energia/views/table.php`
  - `modules/energia/views/kanban.php`
  - `modules/energia/actions/restore_contract.php`
  - `modules/energia/actions/_common.php`
  - `modules/energia/manifest.json`
- Siguiente paso recomendado:
  - añadir trazabilidad visible de archivado/restauración dentro del expediente y decidir si habrá purga permanente.

---

- Fecha: 2026-07-03
- Area(s): Modulo externo / Energia / Contratos / Timeline / Auditoría
- Impacto funcional:
  - El expediente de Energía vuelve a abrir contratos archivados en modo solo lectura en lugar de tratarlos como inexistentes.
  - La timeline ya muestra eventos de `contrato archivado` y `contrato restaurado` con nombre de actor cuando existe usuario vinculado.
  - La actividad reciente de operaciones reutiliza también el nombre del actor para mejorar lectura operativa y acercarse al patrón Iberlux.
- Contratos afectados:
  - `router.php?view=energia_contrato_form&id={id}`
  - contrato interno `mod_energia_eventos.actor_user_id -> users.name`
  - contrato interno `mod_energia_eventos.tipo = contrato_eliminado|contrato_restaurado`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/delete_contract.php`
  - `modules/energia/views/form.php`
  - `modules/energia/views/operaciones.php`
- Siguiente paso recomendado:
  - decidir si la auditoría operativa general debe incluir también eventos de contratos archivados fuera del expediente.

---

- Fecha: 2026-07-03
- Area(s): Modulo externo / Energia / Contratos / Duplicados / Revisión operativa
- Impacto funcional:
  - `energia` incorpora una primera réplica del bloqueo Iberlux por suministros duplicados sin tocar el core.
  - Dar de alta un contrato nuevo con `CUPS` o `CUPS gas` ya presente en contratos activos no bloqueados puede marcar el expediente como `bloqueado`.
  - El módulo genera una cola `Energia · Desbloqueos` para aprobar o rechazar el desbloqueo y dejar trazabilidad operativa.
  - Lista, kanban y expediente muestran el estado de bloqueo y su motivo para evitar operar a ciegas sobre duplicados.
- Contratos afectados:
  - `router.php?view=energia_contratos&action=save_contract`
  - `router.php?view=energia_desbloqueos`
  - `router.php?view=energia_desbloqueos&action=review_duplicate_contract`
  - contratos internos `mod_energia_contratos.bloqueado` y `mod_energia_desbloqueos`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/save_contract.php`
  - `modules/energia/actions/review_duplicate_contract.php`
  - `modules/energia/views/desbloqueos.php`
  - `modules/energia/views/panel.php`
  - `modules/energia/views/table.php`
  - `modules/energia/views/kanban.php`
  - `modules/energia/views/form.php`
  - `modules/energia/db/install.mysql.sql`
  - `modules/energia/db/install.sqlite.sql`
  - `modules/energia/db/migrations/mysql/20260703_000011_contract_duplicate_review.sql`
  - `modules/energia/db/migrations/sqlite/20260703_000011_contract_duplicate_review.sql`
- Siguiente paso recomendado:
  - aplicar `20260703_000011_contract_duplicate_review.sql` y decidir si el bloqueo por duplicado debe actuar también al editar contratos existentes.

---

- Fecha: 2026-07-03
- Area(s): Modulo externo / Energia / Contratos / Duplicados / Edición
- Impacto funcional:
  - El control de duplicados de `energia` deja de limitarse al alta y pasa a revalidarse también cuando se editan `CUPS` o `CUPS gas`.
  - Si la edición introduce un conflicto, el contrato vuelve a bloquearse y se sustituye la revisión pendiente anterior por una nueva validación.
  - Si la edición corrige el conflicto, el expediente se desbloquea automáticamente y las revisiones pendientes del mismo contrato se cierran.
- Contratos afectados:
  - `router.php?view=energia_contratos&action=save_contract`
  - contrato interno `mod_energia_contratos.bloqueado`
  - contrato interno `mod_energia_desbloqueos.estado`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/save_contract.php`
- Siguiente paso recomendado:
  - decidir si el criterio de duplicado debe ampliarse más allá de CUPS/CUPS gas y si la UI debe mostrar contador de pendientes.

---

- Fecha: 2026-06-24
- Area(s): Migraciones / Calendario / MariaDB
- Impacto funcional:
  - Corregida la migración MySQL `20260624_000090_add_calendar_invitees_and_deliveries.sql`.
  - Las FKs nuevas apuntaban a `core_calendar_events.id` y `users.id` con tipo `BIGINT UNSIGNED`, pero el esquema real del core usa `INT UNSIGNED`.
  - Se evita el error MariaDB `errno: 150 Foreign key constraint is incorrectly formed` al crear tablas de invitados y entregas del calendario.
- Contratos afectados:
  - migración core `20260624_000090_add_calendar_invitees_and_deliveries.sql`
- Archivos clave:
  - `db/migrations/mysql/20260624_000090_add_calendar_invitees_and_deliveries.sql`
- Siguiente paso recomendado:
  - relanzar `python .\\run_migrations.py` y verificar que `000090` se aplica limpia en MySQL/MariaDB.

---

- Fecha: 2026-07-02
- Area(s): Modulo externo / Energia / CRM clientes / Datos modulares
- Impacto funcional:
  - `energia` deja de ser un modulo aislado y entra en la ficha 360 de clientes mediante mounts modulares reutilizables.
  - La ficha del cliente ya puede mostrar resumen de contratos energéticos, listar contratos vinculados y abrir alta contextual preasignada al `client_id`.
  - `mod_energia_contratos` gana una primera capa de compatibilidad Iberlux para contratos duales, CAES y seguimiento comercial:
    - `referencia_externa`
    - `referencia_comercializadora`
    - `comercializadora_gas_id`
    - `cups_gas`
    - `potencia_gas`
    - `tarifa_gas`
    - `fecha_activacion`
    - `fecha_cancelacion`
    - `comision_pagada_comercializadora`
    - `fecha_pago_comercializadora`
  - El catálogo de servicios del módulo abre además soporte explícito a `caes`.
- Contratos afectados:
  - `router.php?view=energia_contratos&client_id={client_id}`
  - `router.php?view=energia_contratos&modo=kanban&client_id={client_id}`
  - `router.php?view=energia_contrato_form&id=0&client_id={client_id}`
  - contrato modular de mounts en `client.profile.panels` y `layout.widgets`
- Archivos clave:
  - `modules/energia/manifest.json`
  - `modules/energia/mounts/client_panel.php`
  - `modules/energia/views/form.php`
  - `modules/energia/views/panel.php`
  - `modules/energia/views/table.php`
  - `modules/energia/views/kanban.php`
  - `modules/energia/actions/save_contract.php`
  - `modules/energia/db/install.mysql.sql`
  - `modules/energia/db/install.sqlite.sql`
  - `modules/energia/db/migrations/mysql/20260702_000005_add_iberlux_contract_fields.sql`
  - `modules/energia/db/migrations/sqlite/20260702_000005_add_iberlux_contract_fields.sql`
- Siguiente paso recomendado:
  - aplicar la migración `000005` y avanzar con timeline/actividad de contrato + calculadora de ahorro para seguir acercando `energia` al CRM Iberlux original.

---

- Fecha: 2026-07-02
- Area(s): Modulo externo / Energia / Seguimiento operativo / Simulacion comercial
- Impacto funcional:
  - La ficha de contrato de `energia` ya expone actividad reciente real desde `mod_energia_eventos`.
  - El guardado de contratos deja trazabilidad más útil:
    - actualización general,
    - cambio de estado,
    - cambio de gerencia,
    - fecha de activación,
    - fecha de cancelación,
    - seguimiento de pago de comercializadora.
  - Se añade la vista `Energia · Calculadora` como pieza modular desacoplada del core.
  - La calculadora puede abrirse desde menú, listado o expediente y reutiliza datos del contrato para simular ahorro con reglas configurables por servicio.
  - Administración del módulo gana un nuevo ajuste JSON `mod_energia_calculator_json` para afinar parámetros sin cambiar código.
- Contratos afectados:
  - `router.php?view=energia_calculadora`
  - `router.php?view=energia_calculadora&contract_id={id}`
  - contrato interno `mod_energia_eventos -> timeline expediente`
  - setting `mod_energia_calculator_json`
- Archivos clave:
  - `modules/energia/views/calculadora.php`
  - `modules/energia/views/form.php`
  - `modules/energia/views/panel.php`
  - `modules/energia/views/admin.php`
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/save_contract.php`
  - `modules/energia/actions/save_settings.php`
  - `modules/energia/manifest.json`
- Siguiente paso recomendado:
  - si se quiere precisión Iberlux real, introducir catálogo tarifario/versionado por comercializadora y hacer que la calculadora compare ofertas concretas en vez de parámetros de referencia.

---

- Fecha: 2026-07-02
- Area(s): Modulo externo / Energia / Dashboard operativo / Bajas
- Impacto funcional:
  - `energia` incorpora una nueva superficie `Energia · Operaciones` para acercarse al panel operativo del CRM Iberlux.
  - El dashboard resume:
    - pipeline por estado,
    - distribución por servicio,
    - actividad reciente del módulo,
    - rendimiento resumido por gerencia,
    - contratos con baja o cancelación.
  - La columna `fecha_baja` deja de quedar huérfana en base de datos y pasa a ser editable desde el formulario de contrato.
  - Los cambios de baja generan ya trazabilidad en `mod_energia_eventos` y quedan visibles en timeline y dashboard.
- Contratos afectados:
  - `router.php?view=energia_operaciones`
  - contrato interno `mod_energia_contratos.fecha_baja`
  - contrato interno `mod_energia_eventos -> fecha_baja_actualizada`
- Archivos clave:
  - `modules/energia/views/operaciones.php`
  - `modules/energia/views/form.php`
  - `modules/energia/actions/save_contract.php`
  - `modules/energia/actions/_common.php`
  - `modules/energia/manifest.json`
- Siguiente paso recomendado:
  - endurecer esta superficie con filtros operativos y con una semántica más fiel de incidencias/bajas anticipadas para seguir cerrando la distancia con Iberlux.

---

- Fecha: 2026-07-02
- Area(s): Modulo externo / Energia / Jerarquía comercial / Gerencias
- Impacto funcional:
  - `energia` deja de tratar las gerencias como simple agrupación y empieza a modelar jerarquía operativa tipo Iberlux.
  - Cada gerencia puede tener ahora:
    - director,
    - gerente,
    - líderes y miembros.
  - La jerarquía queda visible en:
    - listado de gerencias,
    - detalle/configuración de gerencia,
    - dashboard `Energia · Operaciones`.
  - Se entrega además compatibilidad defensiva para instalaciones que todavía no hayan aplicado la migración nueva, evitando romper la UI mientras se regulariza el esquema.
- Contratos afectados:
  - `router.php?view=energia_gerencias`
  - `router.php?view=energia_gerencias&action=save_gerencia`
  - `router.php?view=energia_gerencias&action=save_gerencia_config`
  - contrato interno `mod_energia_gerencias.director_user_id`
- Archivos clave:
  - `modules/energia/views/gerencias.php`
  - `modules/energia/views/operaciones.php`
  - `modules/energia/actions/save_gerencia.php`
  - `modules/energia/actions/save_gerencia_config.php`
  - `modules/energia/actions/_common.php`
  - `modules/energia/db/migrations/mysql/20260702_000006_add_gerencia_hierarchy.sql`
  - `modules/energia/db/migrations/sqlite/20260702_000006_add_gerencia_hierarchy.sql`
- Siguiente paso recomendado:
  - aprovechar esta jerarquía para rehacer liquidaciones avanzadas y bajas anticipadas con reparto y recuperación por capas de equipo.

---

- Fecha: 2026-07-02
- Area(s): Modulo externo / Energia / Liquidaciones / Bajas anticipadas
- Impacto funcional:
  - `energia_liquidaciones` gana una primera capa económica más cercana a Iberlux:
    - bucket empresa,
    - bucket gerencia,
    - split interno director/gerente,
    - bucket comercial.
  - El generador puede crear además líneas de `recuperacion` cuando un contrato se da de baja/cancela dentro de la ventana de retrocomisión guardada en el expediente.
  - Los totales de liquidación se amplían con:
    - `total_directores`,
    - `total_gerentes`,
    - `total_recuperaciones`.
  - Los exportes CSV y de asientos reflejan ya si una línea es comisión normal o recuperación.
- Contratos afectados:
  - `router.php?view=energia_liquidaciones`
  - `router.php?view=energia_liquidaciones&action=create_liquidacion`
  - contrato interno `mod_energia_liquidacion_items.tipo_linea`
  - contrato interno `mod_energia_liquidaciones.total_directores|total_gerentes|total_recuperaciones`
- Archivos clave:
  - `modules/energia/actions/create_liquidacion.php`
  - `modules/energia/views/liquidaciones.php`
  - `modules/energia/actions/export_liquidacion_csv.php`
  - `modules/energia/actions/export_liquidacion_asientos_csv.php`
  - `modules/energia/actions/_common.php`
  - `modules/energia/db/migrations/mysql/20260702_000007_advanced_liquidaciones.sql`
  - `modules/energia/db/migrations/sqlite/20260702_000007_advanced_liquidaciones.sql`
- Siguiente paso recomendado:
  - abrir ahora una vista detalle de liquidación y endurecer el modelo de bajas anticipadas/recuperación pendiente para que deje de depender solo del cálculo por período.

---

- Fecha: 2026-07-02
- Area(s): Modulo externo / Energia / Auditoría económica / Recovery
- Impacto funcional:
  - `energia` incorpora una vista de detalle de liquidación accesible desde el listado principal.
  - Cada línea de recuperación puede registrar ahora:
    - estado (`pendiente`, `aplicada`, `condonada`),
    - notas,
    - fecha de resolución.
  - El pago de la liquidación aplica automáticamente las recuperaciones pendientes del periodo.
  - Los exportes CSV y contables ya pueden arrastrar la semántica de recovery auditado.
- Contratos afectados:
  - `router.php?view=energia_liquidacion_detalle&id={id}`
  - `router.php?view=energia_liquidacion_detalle&action=update_recovery_status`
  - contrato interno `mod_energia_liquidacion_items.recovery_status|recovery_notes|recovery_resolved_at`
- Archivos clave:
  - `modules/energia/views/liquidacion_detalle.php`
  - `modules/energia/actions/update_recovery_status.php`
  - `modules/energia/actions/pay_liquidacion.php`
  - `modules/energia/manifest.json`
  - `modules/energia/db/migrations/mysql/20260702_000008_liquidacion_recovery_audit.sql`
  - `modules/energia/db/migrations/sqlite/20260702_000008_liquidacion_recovery_audit.sql`
- Siguiente paso recomendado:
  - proyectar estas recuperaciones auditadas también en el dashboard operativo y en la timeline del contrato para cerrar el circuito Iberlux end-to-end.

---

- Fecha: 2026-07-02
- Area(s): Modulo externo / Energia / Operaciones / Timeline / Recovery
- Impacto funcional:
  - El dashboard `Energia · Operaciones` incorpora:
    - KPI de recoveries pendientes,
    - KPI de recoveries aplicadas,
    - tabla de recoveries auditadas con acceso al contrato.
  - La ficha del contrato ya muestra recoveries históricas con acceso directo a la liquidación origen.
  - Las acciones sobre recovery (`update_recovery_status` y aplicación automática al pagar) generan actividad visible en `mod_energia_eventos`.
- Contratos afectados:
  - `router.php?view=energia_operaciones`
  - `router.php?view=energia_contrato_form&id={id}`
  - contrato interno `mod_energia_eventos` con tipos `recovery_status_actualizado` y `recovery_aplicada_liquidacion`
- Archivos clave:
  - `modules/energia/views/operaciones.php`
  - `modules/energia/views/form.php`
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/update_recovery_status.php`
  - `modules/energia/actions/pay_liquidacion.php`
- Siguiente paso recomendado:
  - ahora sí compensa abrir filtros por responsable y un dashboard económico por director/gerente/comercial para seguir acercando el módulo al CRM Iberlux completo.

---

- Fecha: 2026-07-02
- Area(s): Modulo externo / Energia / Filtros jerárquicos / Dashboard económico
- Impacto funcional:
  - `Energia · Operaciones` y `Energia · Informes` pueden filtrarse ahora por:
    - director,
    - gerente,
    - comercial.
  - El módulo incorpora además tablas económicas resumidas por responsable para cada capa de la jerarquía.
  - Esto permite leer producción y bruto estimado sin salir del módulo sectorial ni depender del core Iberlux original.
- Contratos afectados:
  - `router.php?view=energia_operaciones&director_user_id={id}&manager_user_id={id}&owner_user_id={id}`
  - `router.php?view=energia_informes&director_user_id={id}&manager_user_id={id}&owner_user_id={id}`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/views/operaciones.php`
  - `modules/energia/views/informes.php`
- Siguiente paso recomendado:
  - endurecer ahora el cálculo económico para distinguir venta propia frente a equipo gerente/director y acercar todavía más la lectura financiera al CRM Iberlux original.

---

- Fecha: 2026-07-02
- Area(s): Modulo externo / Energia / Contratos / Bandeja operativa
- Impacto funcional:
  - La bandeja principal `Energia · Contratos` adopta ya filtros por:
    - director,
    - gerente,
    - comercial.
  - El recorte jerárquico funciona igual en:
    - vista `lista`,
    - vista `kanban`,
    - contexto de cliente (`client_id`) cuando se abre desde la ficha 360.
  - La tabla y las tarjetas muestran además responsables visibles por contrato, de modo que la jerarquía comercial deja de vivir solo en dashboards secundarios.
- Contratos afectados:
  - `router.php?view=energia_contratos`
  - `router.php?view=energia_contratos&modo=kanban`
  - `router.php?view=energia_contratos&client_id={client_id}`
  - `router.php?view=energia_contratos_table`
  - `router.php?view=energia_contratos_kanban`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/views/panel.php`
  - `modules/energia/views/table.php`
  - `modules/energia/views/kanban.php`
- Siguiente paso recomendado:
  - aprovechar esta bandeja ya jerarquizada para añadir accesos rápidos a liquidaciones o detalle económico filtrado por responsable.

---

- Fecha: 2026-07-02
- Area(s): Modulo externo / Energia / Liquidaciones / Split gerente
- Impacto funcional:
  - `energia_liquidaciones` distingue ya de forma persistente la parte del gerente en:
    - `venta_propia`,
    - `equipo`.
  - El snapshot queda guardado por línea de liquidación mediante:
    - `gerente_scope`,
    - `importe_gerente_venta_propia`,
    - `importe_gerente_equipo`.
  - El listado del periodo, el detalle y los exportes CSV/asientos reflejan este corte sin depender de recálculos posteriores.
  - Se entrega migración con backfill para liquidaciones antiguas, manteniendo trazabilidad histórica.
- Contratos afectados:
  - `router.php?view=energia_liquidaciones`
  - `router.php?view=energia_liquidacion_detalle&id={id}`
  - contrato interno `mod_energia_liquidaciones.total_venta_propia_gerente|total_equipo_gerente`
  - contrato interno `mod_energia_liquidacion_items.gerente_scope|importe_gerente_venta_propia|importe_gerente_equipo`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/create_liquidacion.php`
  - `modules/energia/actions/export_liquidacion_csv.php`
  - `modules/energia/actions/export_liquidacion_asientos_csv.php`
  - `modules/energia/views/liquidaciones.php`
  - `modules/energia/views/liquidacion_detalle.php`
  - `modules/energia/db/migrations/mysql/20260702_000009_manager_split_liquidaciones.sql`
  - `modules/energia/db/migrations/sqlite/20260702_000009_manager_split_liquidaciones.sql`
- Siguiente paso recomendado:
  - abrir un preflight de liquidaciones por cobertura jerárquica/comercial antes de consolidar periodos, siguiendo el enfoque operativo del Iberlux original.

---

- Fecha: 2026-07-02
- Area(s): Modulo externo / Energia / Liquidaciones / Preflight operativo
- Impacto funcional:
  - El cierre de liquidaciones en `energia` deja de ser ciego y exige ahora un preflight real.
  - La operación se bloquea cuando existen `comerciales_sin_cobertura` dentro del dataset del periodo.
  - El listado y el detalle exponen:
    - estado de preflight,
    - versión lógica de cálculo,
    - firma del dataset,
    - avisos de contratos sin gerencia/comercial y gerencias sin gerente/director.
- Contratos afectados:
  - `router.php?view=energia_liquidaciones`
  - `router.php?view=energia_liquidacion_detalle&id={id}`
  - `router.php?view=energia_liquidaciones&action=close_liquidacion`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/close_liquidacion.php`
  - `modules/energia/views/liquidaciones.php`
  - `modules/energia/views/liquidacion_detalle.php`
- Siguiente paso recomendado:
  - si se busca réplica más fiel de Iberlux, persistir el snapshot del preflight por periodo y propagar esa metadata también a exportes y aprobaciones.

---

- Fecha: 2026-07-03
- Area(s): Modulo externo / Energia / Gerencias / Alta de usuarios
- Impacto funcional:
  - `energia_gerencias` ya permite crear usuarios desde el propio detalle de gerencia.
  - El alta:
    - crea el usuario en `users`,
    - inicializa su `user_settings`,
    - y lo asigna al momento como `miembro` o `lider` en `mod_energia_gerencia_miembros`.
  - El acceso queda restringido a:
    - grupos con gestión del módulo,
    - o responsables directos de la gerencia (gerente/director) cuando entren por la vista autorizada.
  - El grupo del nuevo usuario se preselecciona con el grupo más frecuente ya presente en esa gerencia, reduciendo fricción operativa.
- Contratos afectados:
  - `router.php?view=energia_gerencias&modo=detalle&id={id}`
  - `router.php?view=energia_gerencias&action=create_gerencia_user`
- Archivos clave:
  - `modules/energia/actions/_common.php`
  - `modules/energia/actions/create_gerencia_user.php`
  - `modules/energia/views/gerencias.php`
  - `modules/energia/manifest.json`
- Siguiente paso recomendado:
  - si se quiere acercar más al Iberlux original, enlazar después esta alta rápida con actividad/perfil del usuario y con invitación inicial por correo.

---

- Fecha: 2026-06-24
- Area(s): Core / API admin / Permisos
- Impacto funcional:
  - `Configuración > API & Webhooks` ya permite editar una API key existente sin revocarla ni regenerarla.
  - La edición cubre nombre, scopes, expiración, rate limit, rotación programada y estado activo.
- Contratos afectados:
  - acción interna `update_api_key` en `router.php?view=configuracion_api`
- Archivos clave:
  - `views/configuracion_api.php`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
- Siguiente paso recomendado:
  - probar en navegador que una key editada cambia sus scopes efectivos en `GET /api/v1/capabilities` sin necesidad de recrearla.

---

- Fecha: 2026-06-24
- Area(s): Calendario / API / SMTP / Contratos internos
- Impacto funcional:
  - El calendario core ya soporta invitados externos por evento, envío de invitaciones con `.ics` y recordatorios reutilizando el SMTP del tenant.
  - La UI de `Calendario` añade campo de invitados externos y CTA manual de `Enviar invitación` para eventos/reuniones core.
  - La API pública gana comandos operativos para que agentes IA o flujos n8n disparen invitaciones y recordatorios sin navegar la UI.
- Contratos afectados:
  - `POST /api/v1/calendar/events/{id}/invite`
  - `POST /api/v1/calendar/events/{id}/remind`
  - `POST router.php?view=calendario&action=send_event_invites`
  - `POST router.php?view=calendario&action=send_event_reminder`
  - `GET router.php?view=calendario&action=event_payload&id={event_id}` ahora puede devolver `invitees`
- Archivos clave:
  - `src/Application/Service/CalendarService.php`
  - `router.php`
  - `api/resources/CalendarResource.php`
  - `api/openapi.json`
  - `views/calendario_fullcalendar.php`
  - `views/partials/calendar_event_preview.php`
  - `db/migrations/mysql/20260624_000090_add_calendar_invitees_and_deliveries.sql`
  - `db/migrations/sqlite/20260624_000090_add_calendar_invitees_and_deliveries.sql`
- Siguiente paso recomendado:
  - aplicar migraciones `000090`, probar envío SMTP real desde calendario y ejecutar un smoke test REST de `invite/remind` con una API key real.

---

- Fecha: 2026-06-16
- Area(s): Modulo externo / Hospitality Ops / CRM / Payments
- Impacto funcional:
  - `hospitality_ops` recupera foco de mini PMS y deja preparada la capa comercial mínima para reservas ligadas al CRM y cobros por enlace.
  - Las reservas ya admiten vínculo opcional con `clients` o `prospects` sin romper el flujo manual del huésped.
  - Se incorpora base de enlaces de pago por reserva:
    - URL manual externa,
    - checkout generado con `Payments Core` cuando el motor esté activo.
  - La vista `Estancias` expone ya:
    - selector de cliente/prospecto CRM,
    - bandeja de enlaces de pago por estancia,
    - cambio manual de estado de cada enlace.
- Contratos afectados:
  - `router.php?view=hospitality_ops_estancias&action=create_payment_link`
  - `router.php?view=hospitality_ops_estancias&action=update_payment_link_status`
  - contrato interno de `hospitality_ops` sobre `res_reservations.prospect_id`
  - nuevo contrato de datos `res_payment_links`
- Archivos clave:
  - `modules/hospitality_ops/lib.php`
  - `modules/hospitality_ops/views/estancias.php`
  - `modules/hospitality_ops/actions/create_reservation.php`
  - `modules/hospitality_ops/actions/update_reservation.php`
  - `modules/hospitality_ops/actions/create_payment_link.php`
  - `modules/hospitality_ops/actions/update_payment_link_status.php`
  - `modules/hospitality_ops/db/install.mysql.sql`
  - `modules/hospitality_ops/db/install.sqlite.sql`
  - `modules/hospitality_ops/manifest.json`
- Siguiente paso recomendado:
  - conectar el vínculo CRM con autocompletado/prefill de datos del huésped y ampliar `Cobros` con conciliación de `payment_orders` y recordatorios automáticos.

---

- Fecha: 2026-06-16
- Area(s): Modulo externo / Hospitality Ops / UX operativa / Payments Core
- Impacto funcional:
  - `Estancias` ahora precarga nombre, email y teléfono del huésped desde `clients` o `prospects` cuando se vincula una entidad CRM.
  - Se crea la vista `Cobros` como bandeja operativa base del PMS:
    - filtros por propiedad/estado,
    - resumen de pendientes, pagados y borradores,
    - lectura conjunta de `res_payment_links` y `payment_orders`.
  - `Dashboard` añade KPI y bloque corto de cobros para no perder visibilidad económica del módulo.
- Contratos afectados:
  - `router.php?view=hospitality_ops_cobros`
  - contrato interno de lectura `res_payment_links -> payment_orders -> payment_attempts`
- Archivos clave:
  - `modules/hospitality_ops/views/estancias.php`
  - `modules/hospitality_ops/views/cobros.php`
  - `modules/hospitality_ops/views/dashboard.php`
  - `modules/hospitality_ops/lib.php`
  - `modules/hospitality_ops/manifest.json`
- Siguiente paso recomendado:
  - reconciliar automáticamente `res_payment_links.status` con `payment_orders.status` y disparar recordatorios de pago previos al check-in.

---

- Fecha: 2026-06-16
- Area(s): Modulo externo / Hospitality Ops / Cron / Payments / Comunicaciones
- Impacto funcional:
  - `hospitality_ops` ya concilia `res_payment_links` contra `payment_orders` y `payment_attempts`:
    - actualiza estado PMS,
    - completa `payment_url` desde el checkout core si faltaba.
  - La conciliación se ejecuta:
    - automáticamente en `hos_run_scheduled_jobs(...)`,
    - manualmente desde la vista `Cobros`.
  - Se habilita nuevo evento de mensajería `payment_reminder_24h` para reservas con saldo pendiente y enlace de pago disponible.
  - Las plantillas del módulo ya soportan tokens de cobro:
    - `{payment_url}`
    - `{payment_amount}`
    - `{payment_currency}`
    - `{payment_status}`
- Contratos afectados:
  - `router.php?view=hospitality_ops_cobros&action=reconcile_payment_links`
  - evento interno `payment_reminder_24h` dentro de `res_message_templates.event_key`
  - salida cron `hospitality_ops.payment_reconciliation`
- Archivos clave:
  - `modules/hospitality_ops/lib.php`
  - `modules/hospitality_ops/views/cobros.php`
  - `modules/hospitality_ops/views/comunicaciones.php`
  - `modules/hospitality_ops/actions/reconcile_payment_links.php`
  - `modules/hospitality_ops/manifest.json`
- Siguiente paso recomendado:
  - reflejar también el estado pagado en `res_reservations.payment_status` y `balance_due_amount`, o bien añadir conciliación bidireccional con `payment_transactions`.

---

- 2026-06-12: Corregidos los uninstall SQL de erp_logistica_almacenes; ahora eliminan erp_location_stock_balances antes de borrar ubicaciones/almacenes, evitando el error MariaDB 1451 por claves foraneas al desinstalar la familia ERP.
- 2026-06-12: Gestor global de modulos endurecido en la resolucion de depends_on para activar/desactivar/desinstalar; todas las comparaciones pasan por normalizacion central de slugs, evitando bloqueos por dependencias mal formateadas entre modulos externos relacionados.
- 2026-06-11: Intranet realineado al patron visual del core en desktop; la cabecera editorial pasa a copy compacta + fila de metricas/controles + filtros colapsados, eliminando la composicion de dos columnas que dejaba huecos y resultados inconsistentes por cache.
CHANGELOG DE IMPACTO

Formato de entrada:
- Fecha: YYYY-MM-DD
- Area(s):
- Impacto funcional:
- Contratos afectados:
- Archivos clave:
- Siguiente paso recomendado:

---

- Fecha: 2026-06-30
- Area(s): API / Capa agentica / Contratos externos
- Impacto funcional:
  - Se crea una superficie agentica canónica encima de `/api/v1` para que agentes IA no dependan de clicks UI ni de conocer todos los recursos CRUD.
  - Nuevos endpoints públicos:
    - `GET /api/v1/agent/capabilities`
    - `POST /api/v1/agent/actions/{action}`
  - Primer set de acciones core:
    - `create_task`
    - `create_note`
    - `create_calendar_event`
    - `invite_event_participants`
    - `move_prospect_stage`
    - `log_interaction`
  - La respuesta agentica devuelve aterrizaje operativo en el CRM mediante `canonical_url`, `preview_url` y `ui_visible_in`.
  - Se incorpora además descubrimiento modular compatible:
    - módulos con `agent_manifest` quedan expuestos explícitamente;
    - módulos legacy se describen con `legacy_discovery` sin exigir refactor inmediato.
- Contratos afectados:
  - `GET /api/v1/agent/capabilities`
  - `POST /api/v1/agent/actions/{action}`
- Archivos clave:
  - `api/index.php`
  - `api/resources/AgentResource.php`
  - `src/Agent/AgentManifestRegistry.php`
  - `src/Agent/AgentActionService.php`
  - `api/resources/CapabilitiesResource.php`
  - `api/openapi.json`
  - `docs/api/README.md`
  - `PROMPTS/docs/API.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
- Siguiente paso recomendado:
  - ejecutar smoke tests reales con Hermes/OpenClaw/n8n y después ampliar la superficie canónica con más comandos de negocio.

---

- Fecha: 2026-06-10
- Area(s): Core UI / Stack UI / Gobierno de vistas
- Impacto funcional:
  - Se completa una pasada amplia de convergencia del core hacia las primitives oficiales ya cargadas en el stack.
  - Menus contextuales legacy migrados a `CorePines.openContextMenu` en:
    - `tareas`
    - `notas`
    - `extracciones`
  - Selects y uploads relevantes migrados a:
    - `CoreSelect`
    - `CoreFilePond`
  - Cobertura aplicada en superficies clave:
    - `tickets`
    - `propuestas_presupuestos`
    - `prospectos`
    - `clientes`
    - `whiteboards`
    - `modulos`
    - `configuracion_api`
    - `configuracion_triggers`
  - Se fija contractualmente que el stack no se usa por disponibilidad, sino para sustituir deuda real y unificar UX.
  - Se endurece la documentación del core para que `CoreSelect`, `CoreFilePond`, `CorePines.openContextMenu` y `CorePines.openSlideover` pasen de recomendación a criterio de aceptación obligatoria en vistas nuevas y refactors visibles.
- Contratos afectados:
  - Contrato interno de implementacion UI para vistas/refactors del core.
- Archivos clave:
  - `views/tareas.php`
  - `views/notas.php`
  - `views/extracciones.php`
  - `views/tickets.php`
  - `views/propuestas_presupuestos.php`
  - `views/prospectos.php`
  - `views/partials/clientes/lista.php`
  - `views/partials/clientes/detalle.php`
  - `views/whiteboards.php`
  - `views/modulos.php`
  - `views/configuracion_api.php`
  - `views/configuracion_triggers.php`
  - `PROMPTS/docs/CORE.md`
  - `.voktty/INIT.md`
  - `PROMPTS/proyectotecnico.txt`
- Siguiente paso recomendado:
  - mantener solo auditorias puntuales de excepciones reales; no seguir migrando componentes por inercia si no hay deuda UX o técnica clara.

---

- Fecha: 2026-06-03
- Area(s): Core UI / HTMX / Toastruntime / Documentacion
- Impacto funcional:
  - Se corrige el sistema global de toasts HTMX para evitar duplicados entre mensajes especificos de accion y fallback generico.
  - `admin.php` pasa a priorizar feedback real de la respuesta HTMX cuando existe, incluyendo parseo de bloques HTML marcados por servidor.
  - Se fija contrato interno de feedback para vistas HTMX mediante `data-action-feedback`, `data-feedback-type` y `data-feedback-message`.
  - Se actualiza la documentacion del core para exigir este contrato por defecto en nuevas vistas y en legado tocado.
- Contratos afectados:
  - Contrato interno de respuestas HTMX renderizadas dentro de `admin.php`.
  - Contrato interno de implementacion UI para vistas con mutaciones `POST` y feedback servidor.
- Archivos clave:
  - `admin.php`
  - `views/tareas.php`
  - `views/notas.php`
  - `views/partials/clientes/lista.php`
  - `views/partials/clientes/panel.php`
  - `views/partials/clientes/detalle.php`
  - `views/prospectos.php`
  - `views/grupos.php`
  - `views/usuarios.php`
  - `views/configuracion_portal_clientes.php`
  - `views/configuracion_sidebar.php`
  - `views/modulos.php`
  - `modules/booking/views/panel.php`
  - `modules/contracts/views/panel.php`
  - `.voktty/INIT.md`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/proyectotecnico.txt`
- Siguiente paso recomendado:
  - extender la marca `data-action-feedback` al resto de modulos legacy cada vez que se toquen para eliminar dependencia de heuristicas.

---

- Fecha: 2026-06-03
- Area(s): Core UI / Documentacion / Gobierno de vistas
- Impacto funcional:
  - Se institucionaliza como obligacion el patron visual/funcional unificado para vistas tipo tabla del core.
  - El patron deja de ser una preferencia de implementacion y pasa a ser regla por defecto para nuevos modulos y nuevas vistas de listado.
  - Se consolidan como referencias canonicas `clientes`, `prospectos`, `tickets`, `whiteboards` y `propuestas_presupuestos`.
- Contratos afectados:
  - Contrato interno de implementacion UI para vistas `router.php?view=*` con listados tipo tabla.
- Archivos clave:
  - `.voktty/INIT.md`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/proyectotecnico.txt`
- Siguiente paso recomendado:
  - aplicar esta regla de forma preventiva en cualquier nuevo modulo con tabla antes de cerrar la primera version visual.

---

- Fecha: 2026-06-03
- Area(s): Core / Automatizaciones / Documentos comerciales / Navegacion staff
- Impacto funcional:
  - El modulo `configuracion_triggers` deja de exponerse como builder tecnico principal y pasa a modo guiado de 3 pasos con dry-run modal reutilizable.
  - El motor de automatizacion queda corregido para senales cron reales (`prospect.inactive_72h`) y el tracing ya distingue `executed`, `no_op` y `failed`.
  - La operacion manual de automatizaciones separa `avisos` y `riesgo`, alineando UI con `AutomationEngine` e `InactivityRiskService`.
  - `Gestion > Propuestas y presupuestos` mejora formulario, calendario de validez, asistente IA de conceptos, PDF y enlaces a fichas.
  - Cliente y prospecto incorporan panel reutilizable de documentos comerciales con preview/PDF directo.
  - Se corrigen rutas reales de recientes/sidebar y apertura contextual desde top header en instalaciones bajo subcarpeta.
- Contratos afectados:
  - `router.php?view=configuracion_triggers` mantiene contrato base pero amplia uso operativo de `_action=run_signals_now|run_inactivity_now|simulate_chain`.
  - `router.php?view=propuestas_presupuestos` queda confirmado como ruta canonica del dominio comercial en lugar de `view=proposals`.
- Archivos clave:
  - `views/configuracion_triggers.php`
  - `src/Automation/AutomationEngine.php`
  - `src/Triggers/TriggerEngine.php`
  - `views/propuestas_presupuestos.php`
  - `views/partials/entity_documents_panel.php`
  - `views/partials/clientes/detalle.php`
  - `views/prospectos.php`
  - `views/sidebar_clickup.php`
  - `admin.php`
- Siguiente paso recomendado:
  - ejecutar QA end-to-end del diseñador de automatizaciones y del panel comercial en fichas antes de cerrar el bloque.

---

- Fecha: 2026-05-31
- Area(s): Core UI / Sidebar / Modulos (Tickets, Tareas, Notas)
- Impacto funcional:
  - Sidebar Clickup: resuelto error 500 por `Parse error` ajustando etiquetas PHP (`if(){}`); indicadores de notificaciones renderizados dentro del icono para UI más limpia.
  - Tickets: los asuntos en la lista ahora abren el detalle del ticket vía slide-over de PineUI, mejorando interactividad sin sobrecargar la pantalla con KPIs grandes. Se restauró el chart de distribución de tickets dentro del slide-over.
  - Tareas: el orden de tareas mueve automáticamente las tareas finalizadas al fondo de la lista.
  - Notas: se arregló la duplicación al guardar ediciones y el crasheo de IA utilitaria (bloque paragraph inválido / Error 500).
- Contratos afectados:
  - Renderizado de componentes HTMX fragmentados en el sidebar.
  - Interacciones visuales (clic en fila de ticket levanta panel lateral en lugar de recarga o modal tradicional).
- Archivos clave:
  - `views/sidebar_clickup.php`
  - Vistas y scripts vinculados a módulos Tickets, Tareas y Notas.
- Siguiente paso recomendado:
  - Verificar en entorno productivo/staging que el parser renderiza el sidebar sin crasheos y el slide-over de tickets funciona fluidamente con datos reales.

---

- Fecha: 2026-05-29
- Autor: Gemini CLI (Auto-Edit)
- Cambio: Evolución de Flyouts del Sidebar a Paneles Operativos (SaaS Pro).
- Impacto:
  - UI/UX: Implementación de estética sólida (#121212) con micro-interacciones PineUI.
  - Funcional: Añadido botón "Crear" contextual, buscador integrado y pie de página con KPIs en cada flyout.
  - Front: Refactorización estructural de `$renderItem` en `views/sidebar_clickup.php`.
- Resultado: Sidebar operativo de alta densidad informativa alineado a estándares premium.

- Fecha: 2026-05-29
- Autor: Gemini CLI (Auto-Edit)
- Cambio: Rediseño visual masivo del Sidebar estilo ClickUp (Panel 'Más').
- Impacto:
  - UI/UX: Implementación de estética Glassmorphism profesional.
  - Front: Refactorización de CSS y Tailwind en `views/sidebar_clickup.php`.
  - UX: Mejora drástica de legibilidad, contraste y feedback visual (hover scale).
- Resultado: Interfaz moderna alineada a estándares SaaS de alto nivel.

- Fecha: 2026-05-27
- Area(s): Core UI / IA Core / Modulo externo Contracts / Seguridad / Datos
- Impacto funcional:
  - Se fija regla obligatoria global para acciones `Nuevo`: abrir creacion contextual en lista/form (`open_create=1`) y no dashboard de modulo.
  - Se estabiliza navegacion in-page de alta en clientes/prospectos/tareas/notas evitando ciclos lista/dashboard.
  - `modules/contracts` evoluciona a flujo legal completo:
    - EditorJS para contenido estructurado,
    - preview con split pane local,
    - IA utilitaria contextual (`Asistente`, `Mejorar`, `Disenar Pro`),
    - firma externa por enlace tokenizado,
    - PDF firmado persistido en `core_media` y descarga staff.
  - IA core actualiza modelos DeepSeek a `deepseek-v4-flash` y `deepseek-v4-pro`.
- Contratos afectados:
  - `router.php?view=<modulo>&modo=lista&open_create=1` (patron canonico de creacion contextual).
  - `POST router.php?view=ai_utilitaria&action=run`
  - `POST router.php?view=contracts_panel&action=save_contract`
  - `POST router.php?view=contracts_panel&action=send_signature_link&ajax=1`
  - `GET router.php?view=contracts_panel&action=download_signed_pdf&id={contract_id}`
  - `GET|POST contracts_sign.php?token={token}`
- Archivos clave:
  - `admin.php`
  - `views/notas.php`
  - `views/tareas.php`
  - `modules/contracts/views/form.php`
  - `modules/contracts/views/panel.php`
  - `modules/contracts/actions/save.php`
  - `modules/contracts/actions/send_signature_link.php`
  - `modules/contracts/actions/download_signed_pdf.php`
  - `modules/contracts/lib/contracts_utils.php`
  - `contracts_sign.php`
  - `src/AI/AIEngine.php`
  - `src/AI/Provider/DeepSeekProvider.php`
- Siguiente paso recomendado:
  - completar QA E2E de contratos (creacion, preview, firma, PDF) y cerrar UI de representantes legales en Configuracion General.

- Fecha: 2026-05-26
- Area(s): Core UI / Navegacion / Configuracion General / Docker Multi-tenant
- Impacto funcional:
  - Se unifica el branding SVG del CRM en sidebar clickup, sidebar legacy y cabecera movil, con contraste automatico por tema.
  - El menu clickup mejora legibilidad al retirar iconografia de fondo en flyouts.
  - Se endurece el runtime global de ApexCharts para evitar fallos por datos `undefined` en paneles.
  - El flujo de update multi-tenant sincroniza `APP_VERSION` desde `docker/tenant/.env.crm.example` al `.env.crm` del tenant antes de recrear y antes de enviar correo.
- Contratos afectados:
  - Interno UI: render de logo desde `settings.business_logo_path` (solo SVG) en todos los sidebars/header movil.
  - Operativo Docker: `python docker/update_tenants.py ...` garantiza alineacion de version tenant/email con template.
- Archivos clave:
  - `admin.php`
  - `views/sidebar_clickup.php`
  - `views/configuracion_general.php`
  - `actions/configuracion/save_general.php`
  - `assets/js/core-charts.js`
  - `docker/update_tenants.py`
  - `docker/tenant/.env.crm.example`
- Siguiente paso recomendado:
  - validar en staging un update real y confirmar consistencia de `APP_VERSION` entre `.env.crm`, correo de actualizacion y ajustes del CRM.

---

- Fecha: 2026-05-24
- Area(s): Core / Automatizaciones / UX Visual / Contratos internos
- Impacto funcional:
  - El automatizador visual queda documentado como camino principal de construcción de flujos en el core.
  - Se formaliza la integración core+modulos para nodos del builder:
    - catálogo base central,
    - ampliación declarativa desde manifiestos externos.
  - Se fija la simulación en-lienzo como flujo de validación operativo durante el diseño de automatizaciones.
- Contratos afectados:
  - `GET|POST router.php?view=configuracion_triggers`
  - acciones internas: `_action=save_trigger|toggle_trigger|delete_trigger|install_presets|simulate_chain`
  - exportes: `router.php?view=configuracion_triggers&export_sim=json|csv`
  - contrato de nodos extensibles: `config/automation_nodes.php` + `modules/*/manifest.json -> automation_nodes`
- Archivos clave:
  - `views/configuracion_triggers.php`
  - `config/automation_nodes.php`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
  - `PROMPTS/proyectotecnico.txt`
  - `PROMPTS/bitacora_sesion.txt`
- Siguiente paso recomendado:
  - completar migración funcional de presets/rules legacy al lienzo visual y retirar gradualmente controles heredados cuando exista paridad total.

---

- Fecha: 2026-05-24
- Area(s): Core / UX Layout / Notas / Intranet / Permisos
- Impacto funcional:
  - GridStack queda estandarizado como motor de layout para experiencias tipo tiles del core.
  - `Notas` en modo `Sticky` migra a grid movible (sin resize) con persistencia real de posicion por usuario.
  - `Intranet` queda estabilizado en desktop con fallback de columnas para build local de GridStack.
  - Se anade atajo operativo: doble click en fondo del lienzo sticky para crear nota nueva.
- Contratos afectados:
  - Persistencia de layout via `POST actions/usuarios/save_setting.php` usando key `ui_layout_notes_sticky_v1`.
  - Permiso nuevo en core para orden de sticky:
    - `crm_core:notas.layout_editar`.
- Archivos clave:
  - `views/notas.php`
  - `assets/css/intranet.css`
  - `assets/vendor/gridstack/gridstack-cols-fallback.css`
  - `admin.php`
  - `src/Modulos/GestorModulos.php`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
  - `PROMPTS/docs/DATOS_MIGRACIONES.md`
- Siguiente paso recomendado:
  - replicar patron `ui_layout_* + *.layout_editar` en la siguiente vista core basada en tiles y validar matriz de permisos por grupo antes de despliegue final.

---

- Fecha: 2026-05-22
- Area(s): Core / Calendario / UX / Contratos internos
- Impacto funcional:
  - El calendario del core queda reemplazado de forma operativa por FullCalendar como motor nativo.
  - Se estabiliza la edicion de eventos core (alta/edicion/borrado) y operativa temporal (mover/redimensionar).
  - Se mejora UX con leyenda, colores por evento, vista lista semanal, tooltip hover y feedback inline.
  - Los eventos core abren edicion directa; eventos de modulos externos navegan a su vista por `href`.
- Contratos afectados:
  - `router.php?view=calendario` apunta a vista FullCalendar nativa.
  - contratos internos consolidados:
    - `GET ...&action=feed`
    - `GET ...&action=event_payload&id={event_id}`
    - `POST ...&action=create_event|update_event|delete_event|move_event|resize_event`
- Archivos clave:
  - `router.php`
  - `views/calendario_fullcalendar.php`
  - `assets/js/fullcalendar.global.min.js`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/docs/API.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
- Siguiente paso recomendado:
  - ejecutar QA E2E de calendario en produccion y retirar fallback legacy (`views/calendario.php (legacy, fuera de ruta activa)`) si ya no se desea mantener.

---

- Fecha: 2026-05-21
- Area(s): Core / Rutas publicas / Arquitectura modular
- Impacto funcional:
  - Se eliminan wrappers fisicos de alias publicos en raiz (`/<alias>/index.php`) para desacoplar core de modulos externos.
  - La resolucion de endpoints publicos queda centralizada en `router.php?public_alias=...` + rewrite del webserver.
  - Se evita mantener "codigo basura" en root cuando un modulo externo no se distribuye o no esta instalado.
- Contratos afectados:
  - Alias publicos dependen de rewrite/webserver hacia `router.php` (sin carpetas fisicas en root).
- Archivos clave:
  - `PROMPTS/proyectotecnico.txt`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
  - directorios eliminados en raiz: `horeca-menu`, `seguimiento-taller`, `presupuesto-taller`, `real_estate-listing`, `tarjeta`, `landing`, `menu`, `inmuebles`, `wf/view`, `whatsapp/webhook`
- Siguiente paso recomendado:
  - validar en cada entorno (Apache/Nginx/NPM) que la regla rewrite de alias publicos siga activa tras deploy.

---

- Fecha: 2026-05-21
- Area(s): Core / Rendimiento / Shell staff / Vistas operativas
- Impacto funcional:
  - Se reduce ruido de logging por request en `router.php`: en producción quedan priorizados errores y requests lentas; el trace completo se reserva a `LOG_LEVEL=debug`.
  - `Prospectos` panel consolida parte de sus KPIs en menos consultas agregadas para bajar carga por render.
  - `Tareas` elimina recarga duplicada de catálogos cliente/prospecto y centraliza la obtención de opciones operativas.
  - `admin.php` evita cargar datos del asistente inicial cuando el onboarding ya está completado o descartado.
- Contratos afectados:
  - Sin cambios de rutas ni payloads externos.
- Archivos clave:
  - `router.php`
  - `views/prospectos.php`
  - `views/tareas.php`
  - `admin.php`
- Siguiente paso recomendado:
  - medir TTFB y número de consultas en `Prospectos`, `Tareas` y carga inicial de `admin.php`; si siguen altos, extraer KPIs pesados a snapshots/cron.

---

- Fecha: 2026-05-21
- Area(s): Docker / Runtime produccion / Rendimiento self-hosted
- Impacto funcional:
  - Se refuerza el runtime Docker del CRM para despliegues self-hosted con tuning explicito de Nginx, PHP-FPM, OPcache, MariaDB y Redis.
  - El tenant Docker pasa a validar salud por HTTP real (`/api/v1/ping`) en lugar de un check trivial de CLI PHP.
  - El template de tenant deja Redis como backend por defecto para sesiones y cache en despliegues containerizados.
- Contratos afectados:
  - Nuevo baseline operativo de env Docker tenant:
    - `SESSION_DRIVER=redis`
    - `CACHE_DRIVER=redis`
    - `PHP_OPCACHE_VALIDATE_TIMESTAMPS=0`
    - `PHP_FPM_CLEAR_ENV=no`
  - Runtime Nginx del tenant aplica cache estatico y tuning FastCGI desde `server-opts.d`.
- Archivos clave:
  - `Dockerfile`
  - `docker/infra/docker-compose.yml`
  - `docker/tenant/docker-compose.yml`
  - `docker/tenant/.env.crm.example`
  - `docker/php/opcache.prod.ini`
  - `docker/php/performance.prod.ini`
  - `docker/nginx/60-static-cache-and-buffers.conf`
  - `docker/README.md`
- Siguiente paso recomendado:
  - reconstruir imagen, levantar un tenant de staging y medir TTFB/login/navegacion con OPcache caliente y Redis activo.

---

- Fecha: 2026-05-07
- Area(s): Deploy / Docker / Operacion multi-tenant
- Impacto funcional:
  - Se define nuevo modelo de despliegue Docker para producción en dos capas:
    - infraestructura compartida por servidor (MariaDB + Redis),
    - stack por cliente (app CRM por tenant).
  - Se estandariza plantilla de tenant con persistencia en `uploads` y `storage` y publicación por puerto para ruteo desde NPMplus remoto.
  - Se añade guía operativa para provisionado manual repetible por tenant como base de automatización futura.
- Contratos afectados:
  - Nuevo contrato operativo de despliegue en:
    - `docker/production/infra/docker-compose.yml`
    - `docker/production/tenant/docker-compose.yml`
  - Nuevo contrato de variables tenant en:
    - `docker/production/tenant/.env.crm.example`
- Archivos clave:
  - `docker/production/infra/docker-compose.yml`
  - `docker/production/infra/.env.example`
  - `docker/production/tenant/docker-compose.yml`
  - `docker/production/tenant/.env.crm.example`
  - `docs/DOCKER_PRODUCCION_MULTI_TENANT.md`
- Siguiente paso recomendado:
  - crear script idempotente de provisionado de tenant y engancharlo al flujo de alta tras pago.

---

- Fecha: 2026-05-10
- Area(s): Deploy / Docker / Modulos / Rutas publicas / HORECA
- Impacto funcional:
  - Se incorpora comando CLI de sincronizacion modular (`bin/sync_module_registry.php`) para alinear manifiestos, alias publicos y dispatchers fisicos por tenant.
  - El flujo de actualizacion (`docker/update_tenants.py`) y provision (`docker/deployer_local.py`) ejecuta esa sincronizacion de forma automatica tras migraciones.
  - `horeca` migra a operacion multi-carta (cartas por slug), con render publico por `?carta=<slug>` y configuracion visual por carta (fondo de header + tema SVG).
- Contratos afectados:
  - Nuevo contrato CLI interno: `php bin/sync_module_registry.php`.
  - Contrato operativo docker update/deploy: migracion + sync modular en secuencia.
  - Contrato publico de carta: `router.php?public_alias=menu&carta=<slug>` (y fallback directo de modulo).
- Archivos clave:
  - `bin/sync_module_registry.php`
  - `docker/update_tenants.py`
  - `docker/deployer_local.py`
  - `modules/horeca/lib/schema.php`
  - `modules/horeca/manifest.json`
  - `modules/horeca/views/panel.php`
  - `modules/horeca/public/menu.php`
  - `modules/horeca/actions/save_menu.php`
  - `modules/horeca/actions/delete_menu.php`
- Siguiente paso recomendado:
  - ejecutar update en staging sobre tenants legacy y validar consistencia de `public_route_aliases` y rutas publicas antes de pasar a produccion masiva.

---
- Fecha: 2026-05-07
- Area(s): Modulos externos / Informatica TI / Mantenimiento / Datos
- Impacto funcional:
  - Se implementa `IT Mantenimiento` con operativa real: inventario técnico, planes preventivos, intervenciones e incidencias por cliente.
  - Se habilitan acciones de alta para los cuatro flujos operativos del área de mantenimiento.
  - El panel TI en perfil cliente añade visibilidad de próximos mantenimientos e incidencias abiertas.
- Contratos afectados:
  - Nuevas acciones modulares en `view=it_mantenimiento`:
    - `action=create_asset`
    - `action=create_maintenance_plan`
    - `action=create_maintenance_log`
    - `action=create_incident`
  - Contrato de datos ampliado con tablas:
    - `mod_it_assets`
    - `mod_it_maintenance_plans`
    - `mod_it_maintenance_logs`
    - `mod_it_incidents`
- Archivos clave:
  - `modules/informatica_ti/views/mantenimiento.php`
  - `modules/informatica_ti/lib/maintenance_ops.php`
  - `modules/informatica_ti/actions/create_asset.php`
  - `modules/informatica_ti/actions/create_maintenance_plan.php`
  - `modules/informatica_ti/actions/create_maintenance_log.php`
  - `modules/informatica_ti/actions/create_incident.php`
  - `modules/informatica_ti/mounts/client_panel.php`
  - `modules/informatica_ti/manifest.json`
- Siguiente paso recomendado:
  - añadir edición/baja y selectores relacionales de activos/planes para evitar entrada manual de IDs en formularios.

---
- Fecha: 2026-05-07
- Area(s): Modulos externos / Informatica TI / Licencias / Datos
- Impacto funcional:
  - `IT Licencias` se implementa como área operativa real de inventario y venta a cliente.
  - Soporta proveedores con enlaces rápidos (web/pago), costes y notas operativas.
  - Soporta catálogo de software/licencias con precio de costo/venta y modelo de vigencia (`compra`, `vencimiento`, `lifetime`).
  - Permite venta rápida a cliente (cantidad + fechas), quedando reflejada en listado de licencias activas y vencimientos.
  - El panel TI de cliente incorpora visibilidad de licencias activas y vencimiento/lifetime en la ficha cliente.
- Contratos afectados:
  - Nuevas acciones modulares en `view=it_licencias`:
    - `action=create_license_provider`
    - `action=create_license_catalog`
    - `action=sell_license_to_client`
  - Contrato de datos del módulo ampliado con tablas:
    - `mod_it_license_providers`
    - `mod_it_license_catalog`
    - `mod_it_client_licenses`
- Archivos clave:
  - `modules/informatica_ti/views/licencias.php`
  - `modules/informatica_ti/actions/create_license_provider.php`
  - `modules/informatica_ti/actions/create_license_catalog.php`
  - `modules/informatica_ti/actions/sell_license_to_client.php`
  - `modules/informatica_ti/lib/licenses_inventory.php`
  - `modules/informatica_ti/mounts/client_panel.php`
  - `modules/informatica_ti/manifest.json`
- Siguiente paso recomendado:
  - completar CRUD de edición/baja y añadir alertas automáticas de vencimiento en dashboard/widgets.

---
- Fecha: 2026-05-07
- Area(s): Modulos externos / Informatica TI / Datos
- Impacto funcional:
  - `IT Servicios` pasa a ser vista global de servicios recurrentes por cliente con precio, ciclo y proxima facturacion visible.
  - Alta de servicios con recurrencia explicita (`recurrence_interval` + `recurrence_unit`) y fechas operativas.
  - Se implementa cierre automatico de ciclos vencidos: registra `facturado` en historial y recalcula `next_charge_at`.
  - En perfil de cliente, el panel TI muestra servicios activos, proxima facturacion e historial facturado del cliente.
- Contratos afectados:
  - Se mantiene `GET router.php?view=it_servicios`, pero su comportamiento funcional cambia a operativa recurrente global.
  - Se mantiene `POST router.php?view=it_servicios&action=create_service` ampliando payload funcional con recurrencia/fechas.
  - Contrato de datos del modulo ampliado:
    - nuevos campos en `mod_it_client_services`: `recurrence_interval`, `recurrence_unit`, `started_at`, `last_billed_at`
    - nueva tabla `mod_it_service_billing_history`
- Archivos clave:
  - `modules/informatica_ti/views/panel.php`
  - `modules/informatica_ti/actions/create_service.php`
  - `modules/informatica_ti/mounts/client_panel.php`
  - `modules/informatica_ti/lib/services_billing.php`
  - `modules/informatica_ti/db/install.mysql.sql`
  - `modules/informatica_ti/db/install.sqlite.sql`
- Siguiente paso recomendado:
  - Ejecutar validacion funcional E2E con servicios vencidos para verificar cierre multiperiodo y coherencia del historial en perfil cliente.

---
- Fecha: 2026-05-07
- Area(s): Modulos externos / Dashboard core / UX layout
- Impacto funcional:
  - El modulo `informatica_ti` deja de exponer dashboard propio (`it_dashboard`).
  - Sus bloques operativos se migran a widgets del dashboard principal, editables desde el layout core.
  - La navegacion TI queda centrada en vistas funcionales (`it_servicios`, `it_mantenimiento`, `it_licencias`, `it_credenciales`) y el panel de cliente existente.
- Contratos afectados:
  - Se retira la vista modular `router.php?view=it_dashboard`.
  - Se añaden mounts en `dashboard.widgets`:
    - `it_dashboard_kpis`
    - `it_dashboard_shortcuts`
- Archivos clave:
  - `modules/informatica_ti/manifest.json`
  - `modules/informatica_ti/mounts/dashboard_kpis.php`
  - `modules/informatica_ti/mounts/dashboard_shortcuts.php`
  - `modules/informatica_ti/views/dashboard.php` (eliminado)
  - `modules/informatica_ti/README.md`
- Siguiente paso recomendado:
  - Revisar en UI el orden por defecto de los nuevos widgets TI y ajustarlo en plantilla de dashboard si se requiere.

---
- Fecha: 2026-05-07
- Area(s): Documentacion / Gobernanza de contexto
- Impacto funcional:
  - `PROMPTS/proyectotecnico.txt` se limpia como snapshot tecnico ejecutivo y elimina bitacora cronologica duplicada.
  - Se centraliza la continuidad operativa en `PROMPTS/bitacora_sesion.txt` y el historial de impacto en `PROMPTS/changelog_impacto.txt`.
  - Se reduce ruido de lectura inicial y riesgo de divergencia entre fuentes documentales.
- Contratos afectados:
  - Flujo documental interno de arranque/cierre de sesion (sin cambios en rutas HTTP ni contratos externos).
- Archivos clave:
  - `PROMPTS/proyectotecnico.txt`
  - `PROMPTS/bitacora_sesion.txt`
  - `PROMPTS/changelog_impacto.txt`
- Siguiente paso recomendado:
  - Aplicar la misma limpieza de duplicidad en otros documentos que mezclen snapshot estable con bitacora temporal.

---
- Fecha: 2026-05-06
- Area(s): Core / Tareas / Cliente 360 / UX HTMX
- Impacto funcional:
  - Se estabiliza la vista de `Tareas` para recuperar consistencia de listado y operativa de etiquetas en UI.
  - Se añade accion de reset operativo de preferencias de vista en tareas para corregir estados persistidos que bloqueaban la visualizacion.
  - En Cliente 360 se consolida refresco parcial por widget (sin recarga completa) en acciones de etiquetas/staff/notas/agenda/interacciones/seguimientos/tareas, evitando cambios no deseados de layout.
- Contratos afectados:
  - Interno HTMX: `router.php?view=tareas&modo=lista&reset_view=1...` para saneado de vista.
  - Interno HTMX en detalle cliente: acciones de widget responden a contenedores parciales en lugar de `#main-content`.
- Archivos clave:
  - `views/tareas.php`
  - `views/partials/clientes/detalle.php`
- Siguiente paso recomendado:
  - Reintroducir filtro de tipo `tarea/proyecto` en una pasada controlada con validacion SQL/UI para no reabrir inestabilidad en tareas.

---

- Fecha: 2026-05-04
- Area(s): Seguridad / Clientes / Configuracion / Modulos externos
- Impacto funcional:
  - Se fuerza aislamiento de sesion por instalacion para despliegues bajo mismo dominio:
    - soporte en runtime para `SESSION_COOKIE_NAME`, `SESSION_COOKIE_PATH`, `SESSION_COOKIE_DOMAIN`, `SESSION_COOKIE_SAMESITE`.
  - Se corrige falso negativo en update de clientes (caso persona->empresa con representante) evitando alerta roja cuando el cambio ya fue persistido.
  - Se corrige flujo de borrado en `configuracion_campos` (boton eliminar) evitando errores JS (`requestSubmit` sobre null / token inline invalido).
  - Se crea modulo externo `escuela_natacion` (maqueta inicial):
    - menu operativo: `Alumnos`, `Pool Tetris`, `Lista de Espera`, `Finanzas`,
    - sin dashboard interno (decision de producto: widgets iran al dashboard core).
- Contratos afectados:
  - Variables de entorno nuevas: `SESSION_COOKIE_NAME`, `SESSION_COOKIE_PATH`, `SESSION_COOKIE_DOMAIN`, `SESSION_COOKIE_SAMESITE`.
  - Nuevas vistas modulares:
    - `router.php?view=natacion_alumnos`
    - `router.php?view=natacion_pool_tetris`
    - `router.php?view=natacion_lista_espera`
    - `router.php?view=natacion_finanzas`
- Archivos clave:
  - `config.php`
  - `.env.example`
  - `actions/clients/update.php`
  - `views/configuracion_campos.php`
  - `modules/escuela_natacion/manifest.json`
  - `modules/escuela_natacion/views/*`
- Siguiente paso recomendado:
  - conectar `Pool Tetris` con calendario core (reuse estricto) y definir esquema de alumnos/pagador/profesor del modulo.

---

- Fecha: 2026-05-04
- Area(s): Seguridad / Secretos / Hardening navegador
- Impacto funcional:
  - Nuevo script CLI de migración one-shot para secretos legacy en `settings`:
    - `bin/migrate_settings_secrets.php`
    - soporta `--dry-run`.
    - migra `smtp_password` y `captcha_secret_key` a formato cifrado `enc:v1:*`.
  - Endurecimiento CSP:
    - se elimina `'unsafe-eval'` de `script-src`.
- Contratos afectados:
  - Operativa de mantenimiento:
    - `php bin/migrate_settings_secrets.php --dry-run`
    - `php bin/migrate_settings_secrets.php`
  - Política de ejecución JS más estricta por CSP (posibles incompatibilidades en código que use eval implícito).
- Archivos clave:
  - `bin/migrate_settings_secrets.php`
  - `config.php`
- Siguiente paso recomendado:
  - ejecutar migración en entorno con driver DB operativo y validar login/admin/portal tras endurecer CSP.

---

- Fecha: 2026-05-04
- Area(s): Seguridad / Configuración multi-tenant / Secretos
- Impacto funcional:
  - El rate-limit de rutas públicas modulares pasa a ser configurable por tenant desde admin:
    - `public_rate_limit_read_per_min`
    - `public_rate_limit_write_per_min`
  - Se cifra at-rest en `settings` el almacenamiento de secretos operativos:
    - `smtp_password`
    - `captcha_secret_key`
  - Se añade descifrado transparente al consumir SMTP/captcha, manteniendo compatibilidad con valores legacy en texto plano.
- Contratos afectados:
  - `POST router.php?view=configuracion_general&action=save_general` amplía payload con límites públicos.
  - `router.php` guard público consume límites desde `settings` (con fallback seguro).
  - Flujo SMTP/captcha mantiene contrato funcional, pero persistencia interna pasa a formato cifrado `enc:v1:*`.
- Archivos clave:
  - `helpers.php`
  - `router.php`
  - `views/configuracion_general.php`
  - `actions/configuracion/save_general.php`
  - `src/Mail/smtp_mailer.php`
  - `src/Security/CaptchaVerifier.php`
  - `actions/mensajes/save_smtp.php`
  - `actions/mensajes/test_smtp.php`
- Siguiente paso recomendado:
  - plan de rotación de secretos existentes y migración opcional masiva de `settings` legacy a formato cifrado.

---

- Fecha: 2026-05-04
- Area(s): Seguridad / Router público / Módulos externos
- Impacto funcional:
  - Se añade guard antiabuso central en `router.php` para cualquier alias público modular resuelto por `resolverAliasPublico`.
  - El límite se aplica por `IP + alias + tipo de método` con política diferenciada:
    - lectura (`GET`): más permisiva,
    - escritura (`POST|PUT|PATCH|DELETE`): más estricta.
  - En exceso de solicitudes se responde `429` con `Retry-After: 60`.
- Contratos afectados:
  - Cualquier ruta pública modular (`/{alias_publico}`) puede recibir `429` bajo abuso.
- Archivos clave:
  - `router.php`
  - `helpers.php`
- Siguiente paso recomendado:
  - Externalizar límites de rate-limit público a `settings` para ajuste por entorno sin despliegue.

---

- Fecha: 2026-05-04
- Area(s): Seguridad / Módulos externos / Endpoints públicos
- Impacto funcional:
  - Hardening de instalación ZIP de módulos:
    - validación previa de entradas antes de extraer (`ZipSlip/path traversal`, rutas absolutas, symlinks),
    - límites de seguridad por número de archivos y tamaño descomprimido.
  - Protección antiabuso para booking público:
    - rate-limit por IP en consulta de huecos,
    - rate-limit por IP en creación pública de reserva.
- Contratos afectados:
  - `POST router.php?view=modulos&action=install_zip` endurece validación y puede rechazar ZIPs no seguros.
  - `modules/booking/actions/public_get_slots.php` puede responder `429` bajo abuso.
  - `modules/booking/actions/public_book.php` puede responder `429` bajo abuso.
- Archivos clave:
  - `src/Modulos/GestorModulos.php`
  - `helpers.php`
  - `modules/booking/actions/public_get_slots.php`
  - `modules/booking/actions/public_book.php`
- Siguiente paso recomendado:
  - Extender el rate-limit/base challenge a todos los `public_endpoints` modulares y añadir test automático de ZIP malicioso en CI.

---

- Fecha: 2026-05-04
- Area(s): Seguridad / Autenticacion / Configuracion admin
- Impacto funcional:
  - Se añade soporte de captcha activable con Cloudflare Turnstile en login staff y portal cliente.
  - La resolución de configuración prioriza `settings` (admin web) sobre `.env`, permitiendo gestión operativa sin acceso al archivo de entorno.
  - Honeypot/honeycomb y rate-limit permanecen activos como capa base incluso sin captcha.
  - Se habilita fallback seguro: si captcha no está activo o no está correctamente configurado, no se rompe el login por contraseña.
- Contratos afectados:
  - `login.php` (paso password puede exigir `cf-turnstile-response`).
  - `portal.php` (paso password puede exigir `cf-turnstile-response`).
  - `POST router.php?view=configuracion_general&action=save_general` amplía payload con:
    - `captcha_provider`
    - `captcha_site_key`
    - `captcha_secret_key`
    - `captcha_enforced_staff`
    - `captcha_enforced_portal`
- Archivos clave:
  - `src/Security/CaptchaVerifier.php`
  - `login.php`
  - `portal.php`
  - `actions/configuracion/save_general.php`
  - `views/configuracion_general.php`
  - `config.php`
- Siguiente paso recomendado:
  - Añadir verificación activa de credenciales Turnstile desde admin (botón de prueba) y mensaje de salud de configuración.

---

- Fecha: 2026-05-02
- Area(s): Core / Clientes / Contratos internos / Permisos
- Impacto funcional:
  - Se incorpora `DataPort` core reusable para importación/exportación CSV por entidad.
  - Primera entidad registrada: `clients`.
  - Clientes migra de import puntual hardcodeado a flujo profesional por archivo CSV subido (upsert por `dni/email`, reporte de `creados/actualizados/omitidos`).
  - Se habilita exportación CSV filtrada de clientes desde la misma barra operativa.
- Contratos afectados:
  - `POST router.php?view=clientes&action=dataport_import&entity=clients`
  - `GET router.php?view=clientes&action=dataport_export&entity=clients`
  - Compatibilidad mantenida: `action=import` y `action=export` en `view=clientes` redirigen al nuevo flujo.
  - Nuevo permiso core: `crm_core:clientes.exportar`.
- Archivos clave:
  - `src/DataPort/DataPortRegistry.php`
  - `src/DataPort/CsvDataPortManager.php`
  - `actions/dataport/import.php`
  - `actions/dataport/export.php`
  - `router.php`
  - `views/clientes.php`
  - `views/partials/import_results.php`
  - `src/Modulos/GestorModulos.php`
- Siguiente paso recomendado:
  - Extender el mismo contrato DataPort a `tasks` como tercera entidad para consolidar la reutilizacion core + modulos.

---

- Fecha: 2026-05-02
- Area(s): Core / Prospectos / Contratos internos / Permisos
- Impacto funcional:
  - `DataPort` se extiende a `prospects` con import/export CSV reusable.
  - Prospectos incorpora import CSV por subida de archivo (upsert por `dni/email`) y export CSV filtrada.
  - Se habilitan permisos granulares de prospectos para import/export.
- Contratos afectados:
  - `POST router.php?view=prospectos&action=dataport_import&entity=prospects`
  - `GET router.php?view=prospectos&action=dataport_export&entity=prospects`
  - Compatibilidad: aliases `action=import` y `action=export` en `view=prospectos`.
  - Nuevos permisos core: `crm_core:prospectos.importar` y `crm_core:prospectos.exportar`.
- Archivos clave:
  - `src/DataPort/DataPortRegistry.php`
  - `src/DataPort/CsvDataPortManager.php`
  - `router.php`
  - `views/prospectos.php`
  - `src/Modulos/GestorModulos.php`
- Siguiente paso recomendado:
  - Añadir `dry_run` en DataPort para validación previa de filas antes de persistir.

---

- Fecha: 2026-05-02
- Area(s): Core / Entorno local / DevEx
- Impacto funcional:
  - Se incorpora stack Docker local estandar para levantar CRM en cualquier PC con `docker compose up`.
  - Se define contenedor app con PHP 8.3 + extensiones requeridas por instalador/runtime (`pdo_mysql`, `pdo_sqlite`, `mbstring`, `intl`, `zip`, `gd`).
  - Se incorpora MariaDB + Redis en red interna de compose y puerto web local `localhost:8080`.
  - Se añade plantilla `.env.docker.example` alineada a host de DB interno (`DB_HOST=db`) para flujo `install.php` sin setup manual de base de datos.
- Contratos afectados:
  - Contrato operativo local: `docker compose up -d --build` + `install.php`.
  - Sin cambios en rutas HTTP funcionales del producto.
- Archivos clave:
  - `Dockerfile`
  - `docker-compose.yml`
  - `.env.docker.example`
  - `docker/init/01-create-dev-db.sql`
  - `docs/DOCKER_LOCAL.md`
- Siguiente paso recomendado:
  - Validar arranque E2E limpio en host nuevo (clonar -> copiar `.env.docker.example` -> `docker compose up` -> `install.php`).

---

- Fecha: 2026-05-01
- Area(s): Core / Datos / API admin / Media / Migraciones
- Impacto funcional:
  - Se cierra bloque de roadmap con capacidades operativas nuevas en core:
    - deteccion de inactividad/churn con eventos preventivos,
    - snapshots de entidad con compare/revert en cliente/prospecto,
    - rotacion automatica de API keys (alertas + revocacion),
    - storage drivers local/s3 para media,
    - hardening fail-safe de migraciones.
  - Cron unificado amplía salida/observabilidad con `inactivity` y `api_key_rotation`.
- Contratos afectados:
  - `POST router.php?view=clientes&action=revert_snapshot`
  - `POST router.php?view=prospectos&action=revert_snapshot`
  - `php bin/cron_entry.php` (JSON con `inactivity` y `api_key_rotation`)
- Archivos clave:
  - `src/Insights/InactivityRiskService.php`
  - `src/Audit/entity_snapshots.php`
  - `src/Api/ApiKeyRotationService.php`
  - `src/Storage/*`
  - `src/Database/MigrationRunner.php`
  - `src/Modulos/GestorModulos.php`
  - `bin/cron_entry.php`
  - `db/migrations/*/20260501_000051_add_core_entity_snapshots.sql`
  - `db/migrations/*/20260501_000052_add_core_inactivity_risk_signals.sql`
  - `db/migrations/*/20260501_000053_add_api_key_rotation_policy.sql`
- Siguiente paso recomendado:
  - Retomar en `5.2 i18n dinamica core + herencia a modulos` con enfoque incremental por fases.

---

- Fecha: 2026-05-01
- Area(s): Core / API REST / Seguridad / App Android
- Impacto funcional:
  - Se publica contrato core oficial para app movil de staff mediante endpoints `/api/v1/staff/*`.
  - Se incorpora autenticacion de doble capa: API key (`crm_*`) + token staff de sesion (`stf_*`).
  - Se anade scope dedicado `staff:mobile` para gobernar acceso movil sin reutilizar scopes de integracion general.
  - Se habilita fallback `X-Staff-Token` para compatibilidad con hosts que no exponen `Authorization` en PHP.
  - App Android pasa a consumir contrato core oficial y permite configurar URL/API key/usuario desde UI (sin hardcode).
- Contratos afectados:
  - `POST /api/v1/staff/auth/login`
  - `GET /api/v1/staff/auth/me`
  - `GET /api/v1/staff/tasks`
  - `POST /api/v1/staff/tasks/{id}/complete`
  - `GET /api/v1/staff/notes`
  - `GET /api/v1/staff/calendar`
  - Headers: `X-API-Key`, `Authorization`, `X-Staff-Token`
- Archivos clave:
  - `api/index.php`
  - `api/Auth.php`
  - `api/StaffSession.php`
  - `api/resources/StaffResource.php`
  - `api/resources/CapabilitiesResource.php`
  - `views/configuracion_api.php`
  - `app_android/src/core/http.js`
  - `app_android/src/core/auth.js`
  - `app_android/build_app.bat`
- Siguiente paso recomendado:
  - Completar endpoints de escritura staff (crear nota/tarea) y ajustar filtros de ownership para operativa movil completa.

---

- Fecha: 2026-05-01
- Area(s): Core / Calendario / Portal clientes / UX widgets / Webhooks salientes
- Impacto funcional:
  - Calendario core consolida reuniones con tipo canonico `meeting`, validacion operativa y modal enriquecido (canal, enlace, duracion, recordatorio).
  - Se añade preview dedicada de eventos core para modal (`preview_event`) con parseo de metadatos de reunion.
  - El portal cliente muestra `Proximas reuniones` del cliente activo, mejorando visibilidad operativa del lado cliente.
  - Se cierra optimizacion anti-flash/FOUT en vistas con widgets dinamicos (dashboard, cliente 360, prospecto 360).
  - Se formaliza cierre de `1.7` circuit breaker saliente y `2.3` anti-flash en roadmap unificado.
- Contratos afectados:
  - `GET router.php?view=calendario&action=preview_event&id={event_id}`.
  - Comportamiento contractual de `create_event/update_event` para reuniones (validacion y normalizacion de tipo).
- Archivos clave:
  - `views/calendario.php (legacy, fuera de ruta activa)`
  - `router.php`
  - `src/Calendar/calendar_events.php`
  - `views/partials/calendar_event_preview.php`
  - `portal.php`
  - `views/partials/layout_profile_editor.php`
  - `views/dashboard.php`
  - `views/clientes.php`
  - `views/prospectos.php`
  - `PROMPTS/roadmap_unificado_core.txt`
- Siguiente paso recomendado:
  - Implementar politica avanzada configurable de notificaciones por tipo/plantilla de evento y evaluar migracion de metadatos de reunion a campo estructurado.

---

- Fecha: 2026-05-01
- Area(s): Core / Dashboard / Administracion API / Seguridad de permisos / Planificacion
- Impacto funcional:
  - Se crea roadmap unificado ejecutable (`PROMPTS/roadmap_unificado_core.txt`) consolidando propuestas de `analizar.txt` y `analizar2.txt`.
  - Dashboard incorpora widget `Salud operativa` con estado de worker/cola y resumen de health score de clientes.
  - `Ajustes -> API & Webhooks` se reorganiza por grupos funcionales con submenu contextual.
  - Se implementan permisos finos por subseccion API admin y validacion backend por `_action`.
  - Se mantiene compatibilidad legacy con `configuracion_api.ver` para no romper roles existentes.
- Contratos afectados:
  - `router.php?view=configuracion_api` (misma ruta; nueva segmentacion por permisos de subseccion).
  - Contrato interno de permisos `crm_core:configuracion_api.ver_*`.
- Archivos clave:
  - `PROMPTS/roadmap_unificado_core.txt`
  - `views/dashboard.php`
  - `actions/dashboard/stats.php`
  - `views/configuracion_api.php`
  - `src/Modulos/GestorModulos.php`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/docs/API.md`
  - `PROMPTS/docs/DATOS_MIGRACIONES.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
  - `PROMPTS/bitacora_sesion.txt`
- Siguiente paso recomendado:
  - Aplicar matriz de permisos finos por grupo y continuar roadmap por prioridades (triggers encadenados, circuit breaker, atribucion de conversion).

---

- Fecha: 2026-04-28
- Area(s): Documentacion / Proceso de desarrollo
- Impacto funcional:
  - Se implanta modelo documental por dominios para reducir lectura inicial y mejorar continuidad entre sesiones.
  - Se adopta auto-documentacion por hitos de impacto (no micro-fixes).
  - Se define cierre obligatorio con bitacora + changelog.
- Contratos afectados:
  - Flujo de trabajo documental (`.voktty/INIT.md`, `PROMPTS/actualizar.txt`).
- Archivos clave:
  - `.voktty/INIT.md`
  - `PROMPTS/actualizar.txt`
  - `PROMPTS/docs/README.md`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/docs/MODULOS.md`
  - `PROMPTS/docs/API.md`
  - `PROMPTS/docs/MEDIA.md`
  - `PROMPTS/docs/DATOS_MIGRACIONES.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
  - `PROMPTS/bitacora_sesion.txt`
  - `PROMPTS/changelog_impacto.txt`
- Siguiente paso recomendado:
  - Sincronizar cada documento de dominio con el estado tecnico ya implementado en core, modulos, API y media.

---

- Fecha: 2026-04-28
- Area(s): Documentacion / Core / Modulos / API / Media / Datos / Contratos
- Impacto funcional:
  - Se ejecuta la primera sincronizacion efectiva de `PROMPTS/docs/*.md` con el estado real del proyecto.
  - Queda operativo el modelo de lectura por dominios para arranque rapido de nuevas sesiones IA.
- Contratos afectados:
  - Contrato documental de continuidad (inicio, actualizacion y cierre).
- Archivos clave:
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/docs/MODULOS.md`
  - `PROMPTS/docs/API.md`
  - `PROMPTS/docs/MEDIA.md`
  - `PROMPTS/docs/DATOS_MIGRACIONES.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
  - `PROMPTS/bitacora_sesion.txt`
  - `PROMPTS/changelog_impacto.txt`
- Siguiente paso recomendado:
  - Aplicar actualizacion documental por hito en cada cambio impactante futuro, sin volver al modelo monolitico de un unico documento.

---

- Fecha: 2026-04-28
- Area(s): Planificacion / Documentacion
- Impacto funcional:
  - `plan_continuacion.txt` pasa a plan maestro unico de prioridades.
  - Roadmaps antiguos se deprecAN y se reemplazan por anexos tematicos en `PROMPTS/docs/`.
- Contratos afectados:
  - Flujo de lectura de continuidad en inicio de sesion.
- Archivos clave:
  - `PROMPTS/plan_continuacion.txt`
  - `PROMPTS/docs/ROADMAP_MODULOS.md`
  - `PROMPTS/docs/ROADMAP_AUTOMATIZACION.md`
  - `PROMPTS/roadmap core modules.txt`
  - `PROMPTS/roadmap de automatisacion.txt`
- Siguiente paso recomendado:
  - Mantener roadmap detallado solo en anexos y prioridades globales solo en plan maestro.

---

- Fecha: 2026-04-28
- Area(s): Core UI / Navegacion HTMX / Tareas / Notas
- Impacto funcional:
  - Se mitiga bloqueo de interaccion en topbar (campana y alta rapida) durante navegacion intensa: se cancela request HTMX previa en `#main-content`, se evita cola larga y se sincroniza carga por `hx-sync`.
  - Refresco de iconos topbar desacoplado de swaps consecutivos: debounce + deduplicacion de recargas para reducir tormenta de peticiones.
  - Altas de `Tareas` y `Notas` pasan a flujo integrado en pantalla (`modo=formulario` y `crear=1`), evitando modal flotante en creacion.
- Contratos afectados:
  - Contrato UX de navegacion interna en `admin.php` (sin cambio de endpoints externos).
  - Flujo de entrada de creacion rapida para `tareas` y `notas`.
- Archivos clave:
  - `admin.php`
  - `views/tareas.php`
  - `views/notas.php`
- Siguiente paso recomendado:
  - Verificar en uso real la latencia percibida de topbar y ajustar debounce de recarga (`120ms`) si fuera necesario.
  - Si el equipo valida el patron, aplicar la misma unificacion de altas en otros modulos que aun creen por modal.

---

- Fecha: 2026-04-28
- Area(s): Portal cliente / Tickets / Notificaciones
- Impacto funcional:
  - Portal cliente ahora permite abrir tickets, ver seguimiento y responder en hilo por empresa/cliente activo.
  - Al crear/responder desde portal se generan notificaciones in-app para administradores y correos SMTP a administradores.
  - Al responder staff en `tickets_view` se envía correo al cliente y se registra notificación in-app de seguimiento.
- Contratos afectados:
  - Flujo funcional de tickets en `portal.php` (sin romper rutas staff existentes).
- Archivos clave:
  - `portal.php`
  - `actions/tickets/reply.php`
  - `src/Tickets/ticket_notifications.php`
- Siguiente paso recomendado:
  - Añadir preferencia configurable de destinatarios admin para tickets (evitar depender solo del grupo admin).

- Fecha: 2026-04-28
- Area(s): Calendario / Integracion core / Extensibilidad
- Impacto funcional:
  - Calendario renovado en formato minimalista con iconos + tooltip, leyenda visual por tipo y barras por color.
  - Soporte de eventos por rango (`start`-`end`): un mismo objeto ocupa todos los dias afectados (inicio, intermedio, fin).
  - Unificacion de fuentes core para calendario: tareas, notas, tickets, leads y conversiones.
  - Se agrega punto de extension para modulos externos via montaje `calendar.providers` (lectura de eventos).
- Contratos afectados:
  - Vista `router.php?view=calendario` (presentacion y agregacion de eventos, sin romper acciones de tarea existentes).
  - Nuevo contrato de proveedor externo por variable `$calendar_provider_events`.
- Archivos clave:
  - `views/calendario.php (legacy, fuera de ruta activa)`
  - `src/Calendar/calendar_events.php`
- Siguiente paso recomendado:
  - Implementar canal de escritura/sincronizacion con terceros (Google Calendar) y cola de notificaciones por evento.

---

- Fecha: 2026-04-28
- Area(s): Portal cliente / Clientes / UX navegacion / Spotlight
- Impacto funcional:
  - Se habilita impersonacion staff -> portal cliente desde la lista de clientes reutilizando `IR_PANEL` para evitar sobrecarga de acciones en columna.
  - Se agrega entrada dedicada `portal_impersonate.php` con control de permiso `clientes.editar`.
  - `Volver al CRM` desde portal impersonado redirige a `admin.php?view=clientes` (vuelta contextual correcta).
  - Spotlight incorpora navegacion por teclado (`ArrowUp`, `ArrowDown`, `Enter`) con resaltado del item activo.
- Contratos afectados:
  - Nuevo contrato interno: `GET portal_impersonate.php?client_id={id}`.
  - Ajuste de contrato existente: `portal_logout.php?return_to_crm=1` redirige a `admin.php?view=clientes`.
  - Contrato UX de `router.php?view=spotlight` ampliado con navegacion por teclado.
- Archivos clave:
  - `portal_impersonate.php`
  - `portal.php`
  - `portal_logout.php`
  - `portal_auth.php`
  - `views/clientes.php`
  - `admin.php`
  - `helpers.php`
- Siguiente paso recomendado:
  - Registrar eventos de auditoria especificos de impersonacion (inicio/fin) si se requiere trazabilidad legal/compliance separada de login/logout cliente.

---

- Fecha: 2026-04-28
- Area(s): Core / Seguridad / Auditoria / Modulos externos
- Impacto funcional:
  - Se corrige trazabilidad de actor staff en auditoria: los eventos de accion staff ahora guardan `actor_label`.
  - Se implementa auditoria dinamica global para mutaciones staff en `router.php` (`POST|PUT|PATCH|DELETE`), cubriendo tambien acciones de modulos externos aunque no implementen logging propio.
  - La vista de auditoria agrega fallback por `actor_user_id` para mostrar nombre/email del staff en registros historicos con `actor_label` vacio.
- Contratos afectados:
  - Sin cambio de endpoints; se amplía contrato interno de observabilidad/auditoria en `core_audit_log`.
- Archivos clave:
  - `src/Audit/audit.php`
  - `router.php`
  - `views/configuracion_auditoria.php`
  - `PROMPTS/docs/CORE.md`
- Siguiente paso recomendado:
  - Ejecutar prueba E2E de 8-10 acciones de core y 2-3 acciones de modulos para validar cobertura completa de actor/evento/metadatos.

---

- Fecha: 2026-04-28
- Area(s): Seguridad / Permisos / Grupos
- Impacto funcional:
  - Se protege la eliminación de grupos base (`Administrador`, `Usuarios`, `Clientes`) a nivel backend.
  - Se mantiene edición/renombrado de esos grupos.
  - La UI de grupos oculta la acción eliminar para grupos base para evitar intentos operativos.
- Contratos afectados:
  - Sin cambios de rutas; endurecimiento de regla de negocio en `actions/grupos/delete.php`.
- Archivos clave:
  - `actions/grupos/delete.php`
  - `views/grupos.php`
- Siguiente paso recomendado:
  - Completar hardening de permisos con ownership opcional por entidad (ej: tareas propias vs ajenas) y política explícita de acciones sensibles (impersonación, borrado masivo).

---

- Fecha: 2026-04-28
- Area(s): Modulos externos / Permisos / Escalabilidad
- Impacto funcional:
  - Se endurece contrato de manifiestos para modulos externos: toda `view` debe declarar `permissions` explicito y toda `action` debe declarar `permission` valido.
  - Instalacion por ZIP ahora rechaza modulos que no cumplan contrato de manifiesto y revierte copia en `/modules`.
  - Se añade validador reutilizable de manifiestos (`scripts/validate_module_manifests.php`) para control preventivo de calidad.
  - Se adapta `booking` para cumplir contrato en acciones `public_get_slots` y `public_book`.
- Contratos afectados:
  - Contrato interno de extensibilidad modular (`manifest.json` de modulos externos).
- Archivos clave:
  - `src/Modulos/GestorModulos.php`
  - `scripts/validate_module_manifests.php`
  - `modules/booking/manifest.json`
  - `PROMPTS/docs/MODULOS.md`
- Siguiente paso recomendado:
  - Ejecutar validador en CI/CD y usar su salida como gate de publicación/instalación de módulos nuevos.
- Tareas: añadido permiso `tareas.configurar_flujo` (router + catálogo core + plantilla recomendada).
- Tareas: gestor global de `task_categories` y `task_steps` con acciones CRUD (`create/update/delete_category`, `create/update/delete_step`).
- Tareas: vista dinámica por pasos activos (kanban/lista/filtros), soporte categoría en filtros y formularios.
- Tareas: persistencia por usuario de filtros/vista en `user_settings` (`tasks_view_filters_v1`).
- Tareas: compatibilidad dinámica de estado/slug en utilidades y actualización de estado (`update_status`).
- Portal cliente: añadido botón/formulario de solicitud de eliminación de datos (RGPD) solo con sesión autenticada.
- Backend portal: crea `data_erasure_requests` evitando duplicados pendientes y notifica en `notifications` al equipo admin.
- Nuevo view core `solicitudes_datos` con permisos `ver/gestionar` y resolución admin (`approved/rejected/partial`).
- Router: nueva gestión POST `view=solicitudes_datos` para resolver solicitudes.
- Nuevas migraciones MySQL/SQLite para tabla `data_erasure_requests`.
- Fase 2 RGPD: al aprobar solicitud en admin se ejecuta anonimización automática core y barrido dinámico de tablas con `client_id` en módulos externos.
- Se desactiva acceso portal del cliente y se anonimiza ficha principal; se desacoplan referencias en tablas core compatibles.
- Se guarda resumen técnico de ejecución en `resolution_summary` de la solicitud.
- Solicitudes RGPD: añadido reintento manual de barrido dinámico en solicitudes aprobadas/parciales (`retry_external`).
- Servicio privacidad refactorizado para separar pass dinámico externo (`privacy_external_client_detach_pass`) y reintento (`privacy_retry_external_detach`).
- Solicitudes RGPD: removido del sidebar principal (menu=false) y movido a sección Configuración.
- Plantilla de permisos inicial: retirado acceso por defecto al grupo `usuarios` para que quede orientado a admin.
- Notificaciones en campana se mantienen por tabla `notifications` y no dependen del menú.
- Portal representantes: añadido contexto de cliente activo para módulos externos (`portal_active_client_id` / `portal_effective_client_id`) y helper `portal_auth_get_active_client`.
- Se mantiene `portal_auth_get_current_client` para la persona autenticada, evitando ambigüedad representante vs empresa.
- Portal representantes/empresa: añadido helper `portal_auth_get_active_client` y contexto de sesión de cliente activo (`portal_active_client_id` / `portal_effective_client_id`).
- Corrección puntual en `modules/taller_reparaciones/public/estimate.php` para usar cliente activo (empresa) en vez de representante autenticado.
- Creado módulo placeholder `wp_connector` (manifest, vistas, acciones stub, mounts, endpoint público y SQL mysql/sqlite).
- Añadida guía `IMPLEMENTATION_GUIDE.md` con enfoque multi-entorno (CRM público vs NAT/localhost) para implementación por otra IA.
- Impersonación portal: ahora soporta empresas (entra vía representante activo y abre `company_id` de la empresa).
- Listado de clientes: botón `IR_PANEL` habilitado también para empresas con al menos un representante con portal activo.

---

- Fecha: 2026-04-28
- Area(s): Core / Integraciones externas / Admin / Datos
- Impacto funcional:
  - Se incorpora una capa core de integraciones salientes reutilizable para multiples APIs sin depender de `curl` ad-hoc por modulo.
  - Se habilita ejecucion concurrente por lotes (`curl_multi`) con limite de concurrencia controlado.
  - Se añade control de consumo por proveedor (req/min) aplicado en jobs individuales y batch.
  - Se amplía `Ajustes -> API & Webhooks` con gestion de cuotas y panel de salud (metricas 24h + ultimos errores).
- Contratos afectados:
  - `router.php?view=configuracion_api` con `_action=save_integration_rate_limit`.
  - Contrato interno de cola para jobs de integracion (`ExternalApiJob`, `ExternalApiBatchJob`).
- Archivos clave:
  - `src/Integration/ExternalApiClient.php`
  - `src/Integration/ExternalApiJob.php`
  - `src/Integration/ExternalApiBatchJob.php`
  - `src/Integration/IntegrationDispatcher.php`
  - `src/Integration/IntegrationRateLimiter.php`
  - `src/Integration/IntegrationLogger.php`
  - `src/Integration/SecretVault.php`
  - `views/configuracion_api.php`
  - `db/migrations/mysql/20260428_000025_add_core_external_integrations.sql`
  - `db/migrations/sqlite/20260428_000025_add_core_external_integrations.sql`
  - `db/migrations/mysql/20260428_000026_add_core_integration_rate_limits.sql`
  - `db/migrations/sqlite/20260428_000026_add_core_integration_rate_limits.sql`
- Siguiente paso recomendado:
  - Aplicar migraciones en todos los entornos y fijar cuotas iniciales por proveedor antes de habilitar sincronizaciones masivas.

---

- Fecha: 2026-04-28
- Area(s): Core / Modulos externos / Datos
- Impacto funcional:
  - Se implementa Fase 1 de interoperabilidad modular: manifiestos con `depends_on`, `suggests`, `conflicts_with`, `provides`, `consumes`.
  - `GestorModulos` ahora bloquea install/enable por dependencias/conflictos y bloquea disable/uninstall cuando existen modulos dependientes.
  - Se expone catalogo runtime de capacidades activas con `obtenerCapacidadesDisponibles()`.
  - Se implementa base de plataforma de campos personalizados: migraciones `custom_field_definitions` + `custom_field_values` y servicio `CustomFieldService`.
  - Alta/edicion de clientes ya persiste `custom_fields[...]` en backend; se anade hook de formulario `client.form.fields` para inyeccion de UI por core/modulos.
- Contratos afectados:
  - Contrato interno de manifiestos modulares (nuevas claves de dependencia/capacidad).
  - Contrato interno de extension de formulario cliente (`client.form.fields`).
- Archivos clave:
  - `src/Modulos/GestorModulos.php`
  - `scripts/validate_module_manifests.php`
  - `src/CustomFields/CustomFieldService.php`
  - `actions/clients/create.php`
  - `actions/clients/update.php`
  - `views/clientes.php`
  - `db/migrations/mysql/20260428_000027_add_custom_fields_platform.sql`
  - `db/migrations/sqlite/20260428_000027_add_custom_fields_platform.sql`
- Siguiente paso recomendado:
  - Fase 2: vista/configuracion de definiciones de custom fields + render core por metadata en formulario cliente y filtros por campos dinamicos.

---

- Fecha: 2026-04-28
- Area(s): Core / Clientes / Configuracion
- Impacto funcional:
  - Fase 2 custom fields completada en UI base para entidad `client`.
  - Nueva pantalla `configuracion_campos` para gestionar definiciones (`save/delete`) con permisos `configuracion_campos.ver` y `configuracion_campos.gestionar`.
  - Edicion modal de cliente ahora hidrata valores dinamicos desde `data-custom-fields` y permite desmarcar bool (fallback hidden=`0`).
- Contratos afectados:
  - Nuevo punto de configuracion `router.php?view=configuracion_campos`.
  - Persistencia `custom_fields[...]` en create/update cliente sin cambios de contrato externo.
- Archivos clave:
  - `views/configuracion.php`
  - `views/configuracion_campos.php`
  - `actions/configuracion_campos/save.php`
  - `router.php`
  - `views/clientes.php`
  - `src/CustomFields/CustomFieldService.php`
  - `src/Modulos/GestorModulos.php`
- Riesgo conocido:
  - `scripts/validate_module_manifests.php` sigue fallando por `modules/broker_hipotecario/manifest.json` (acciones sin `view`), fuera de este alcance.

- Fecha: 2026-04-28
- Area(s): Core / Modulos externos
- Impacto funcional:
  - Interconexion declarativa entre modulos implementada en runtime mediante integration_points condicionados por capacidad (capability).
  - Un modulo puede registrar acciones, mounts y hooks adicionales cuando detecta capacidades de otros modulos activos.
  - Hooks declarativos por manifiesto se cargan lazy por anchor al ejecutar do_hook (archivo hooks/*.php que devuelve callable).
- Contratos afectados:
  - manifest.json: nuevas secciones opcionales hooks[] e integration_points[] con 
egister_actions, 
egister_mounts, 
egister_hooks.
  - scripts/validate_module_manifests.php valida estructura minima de estas secciones.

---

- Fecha: 2026-04-28
- Area(s): Modulos / Datos / Contratos HTMX internos / broker_hipotecario
- Impacto funcional:
  - Se habilita actualizacion de modulos ya instalados para ejecutar migraciones locales pendientes sin reinstalar.
  - `broker_hipotecario` estabiliza simulador (inicializacion JS robusta), conversion simulacion->expediente y panel editable de perfil cliente.
  - Gastos de operacion del simulador pasan a inicializarse desde gastos predefinidos activos de admin y siguen siendo editables por operacion.
  - Se corrigen migraciones MySQL del broker para compatibilidad MariaDB y se agrega backfill de honorarios historicos.
- Contratos afectados:
  - `router.php?view=modulos&action=migrate_installed`
  - `router.php?view=broker_expedientes&convert={sim_id}`
  - `router.php?view=broker_config&action=save_gasto`
- Archivos clave:
  - `src/Modulos/GestorModulos.php`
  - `actions/modulos/migrate_installed.php`
  - `views/modulos.php`
  - `modules/broker_hipotecario/views/simulador_form.php`
  - `modules/broker_hipotecario/views/expedientes.php`
  - `modules/broker_hipotecario/actions/save_expediente.php`
  - `modules/broker_hipotecario/actions/save_gasto.php`
  - `modules/broker_hipotecario/db/migrations/mysql/20260428_000028_add_broker_gastos_base.sql`
  - `modules/broker_hipotecario/db/migrations/mysql/20260428_000029_normalize_broker_gastos_base_values.sql`
  - `modules/broker_hipotecario/db/migrations/mysql/20260428_000030_backfill_expediente_honorarios_from_simulacion.sql`
  - `modules/broker_hipotecario/db/migrations/sqlite/20260428_000030_backfill_expediente_honorarios_from_simulacion.sql`
- Siguiente paso recomendado:
  - Normalizar `modules/broker_hipotecario/manifest.json` para validacion estricta y ejecutar validacion global de manifiestos en CI.

---

- Fecha: 2026-04-29
- Area(s): Core / Prospectos / Tareas / Rutas internas
- Impacto funcional:
  - Se incorpora modo `seguimiento` en prospectos con kanban operativo, rutas configurables, prioridad por estrellas y alta rapida de actividad.
  - Se moderniza `Configurar flujo` en tareas con editor visual y guardado masivo de pasos.
  - Se simplifica UX para usuario medio ocultando slugs/flags tecnicos en editores de flujo/rutas.
  - Se aplica regla contractual de seguridad operativa: no eliminar ruta/paso con elementos asignados.
- Contratos afectados:
  - `router.php?view=prospectos&modo=seguimiento`
  - `router.php?view=prospectos&modo=seguimiento&action=update_followup_status`
  - `router.php?view=prospectos&modo=seguimiento&action=save_followup_rating`
  - `router.php?view=prospectos&modo=seguimiento&action=save_followup_routes`
  - `router.php?view=tareas&action=save_steps_bulk`
- Archivos clave:
  - `views/prospectos.php`
  - `views/tareas.php`
  - `router.php`
  - `actions/prospectos/update_followup_status.php`
  - `actions/prospectos/save_followup_rating.php`
  - `actions/prospectos/save_followup_routes.php`
  - `actions/tareas/save_steps_bulk.php`
- Siguiente paso recomendado:
  - Unificar feedback de validacion inline en modales (sin `alert()`) y cerrar prueba E2E de restricciones de borrado.

---

- Fecha: 2026-04-29
- Area(s): Core / Pagos / Datos / Contratos
- Impacto funcional:
  - Se incorpora un Payments Core extensible con proveedor inicial Stripe.
  - Se habilita configuracion admin de pagos (`Ajustes -> Pagos`) para activar motor y credenciales.
  - Se exponen contratos internos para crear orden y checkout desde core/modulos.
  - Se habilita receptor webhook publico para confirmacion asincrona de pagos.
- Contratos afectados:
  - `router.php?view=configuracion_pagos`
  - `router.php?view=payments&action=create_order`
  - `router.php?view=payments&action=create_checkout`
  - `payments_webhook.php?provider=stripe`
- Archivos clave:
  - `src/Payments/PaymentEngine.php`
  - `src/Payments/StripeProvider.php`
  - `src/Payments/PaymentProviderRegistry.php`
  - `views/configuracion_pagos.php`
  - `actions/payments/create_order.php`
  - `actions/payments/create_checkout.php`
  - `payments_webhook.php`
  - `db/migrations/mysql/20260429_000031_add_core_payments.sql`
  - `db/migrations/sqlite/20260429_000031_add_core_payments.sql`
- Siguiente paso recomendado:
  - Integrar un primer flujo de cobro real desde un modulo externo y validar ciclo completo create_order -> checkout -> webhook -> paid.
- Fecha: 2026-04-29
- Area(s): Modulos / HORECA / Pagos
- Impacto funcional:
  - `horeca` incorpora demo de cobro de producto reutilizando Payments Core (sin SDK de pago en modulo).
  - Se agrega accion `create_payment_checkout` y boton `Cobrar` por item en panel.
- Contratos afectados:
  - `router.php?view=horeca_panel&action=create_payment_checkout`
- Archivos clave:
  - `modules/horeca/manifest.json`
  - `modules/horeca/actions/create_payment_checkout.php`
  - `modules/horeca/views/panel.php`
  - `PROMPTS/docs/MODULOS.md`
- Siguiente paso recomendado:
  - Extraer este flujo demo a plantilla base reusable para cualquier modulo comercial.

---

---

- Fecha: 2026-04-29
- Area(s): Seguridad / Autenticacion / Portal cliente / PWA
- Impacto funcional:
  - Se incorpora 2FA TOTP (OTP 6 digitos) con codigos de recuperacion para staff y portal cliente.
  - Login staff y portal introducen flujo de segundo factor cuando la cuenta tiene 2FA activo.
  - `perfil` agrega autogestion 2FA para usuarios staff (activar, confirmar, desactivar).
  - Portal cliente agrega autogestion 2FA para la cuenta de acceso del representante.
  - Se habilita base PWA instalable con service worker y fallback offline de navegacion.
- Contratos afectados:
  - `login.php` (nuevo paso `auth_step=2fa`).
  - `portal.php` (nuevo paso `auth_step=2fa` + formularios `portal_2fa_action`).
  - Nuevos recursos publicos: `manifest.webmanifest`, `service-worker.js`, `offline.html`, `assets/js/pwa-register.js`.
- Archivos clave:
  - `src/Security/TwoFactorAuth.php`
  - `auth.php`
  - `portal_auth.php`
  - `actions/perfil/twofa.php`
  - `views/perfil.php`
  - `login.php`
  - `portal.php`
  - `admin.php`
  - `index.php`
  - `router.php`
  - `db/migrations/mysql/20260429_000033_add_twofa_core.sql`
  - `db/migrations/sqlite/20260429_000033_add_twofa_core.sql`
  - `manifest.webmanifest`
  - `service-worker.js`
  - `offline.html`
  - `assets/js/pwa-register.js`
- Siguiente paso recomendado:
  - Ejecutar migracion 000033 y validar E2E login+2FA en staff/portal, incluyendo consumo de codigos de recuperacion.

---

- Fecha: 2026-04-29
- Area(s): Seguridad / Autenticacion / Sesion / 2FA
- Impacto funcional:
  - Se activa hardening de seguridad en runtime: cabeceras HTTP, politicas de cookie/sesion y control de origen en mutaciones.
  - Se incorpora defensa anti-automatizacion en login staff/portal (honeypot + validacion temporal + throttle por IP+email).
  - Se endurece cifrado de secretos de integracion exigiendo `APP_CRYPTO_KEY` fuerte sin fallback debil.
  - Se corrige activacion 2FA para mostrar QR escaneable en perfil staff y portal.
- Contratos afectados:
  - `router.php` mutaciones staff requieren origen valido (y token CSRF si se envia).
  - `login.php` y `portal.php` incluyen campos de seguridad (`_csrf`, honeypot).
- Archivos clave:
  - `config.php`
  - `helpers.php`
  - `router.php`
  - `auth.php`
  - `portal_auth.php`
  - `login.php`
  - `portal.php`
  - `views/perfil.php`
  - `src/Integration/SecretVault.php`
- Siguiente paso recomendado:
  - Completar fase 1 con politicas de lockout parametrizables desde configuracion y monitor de alertas de intentos fallidos.

[2026-04-29] NUEVO MODULO: energia. Contratos como entidad central, refresco en vivo cada 12s, catalogos comercializadoras/gerencias, permisos granulares por grupo via manifest.

[2026-04-29] ENERGIA: se agrega energia_liquidaciones y reglas de visibilidad por permiso en tabla/formulario (dinero y datos sensibles).

[2026-04-29] ENERGIA: acciones nuevas approve_liquidacion, pay_liquidacion, export_liquidacion_csv + permisos energia_liquidaciones.pagar/exportar.

[2026-04-29] ENERGIA: nueva accion export_liquidacion_asientos_csv y nuevas columnas de cuentas contables en mod_energia_comercializadoras.

[2026-04-29] ENERGIA: nuevo catalogo de estados (mod_energia_estados) + vistas sidebar operativas + save_contract guarda client_id y datos_json ampliado.

[2026-04-30] ENERGIA: estados ahora soporta modo kanban y modo lista; nuevo action update_estado_layout y upsert_estado acepta activo.

[2026-04-30] ENERGIA: estados reinterpretados como pipeline de contratos en energia_contratos (kanban/lista) + configurador inline de columnas/estados.

[2026-04-30] CORE: address_autocomplete reusable via data-attributes y endpoint interno router.php?view=address_autocomplete&action=search.

[2026-04-30] ENERGIA: nuevo action save_settings para country codes del autocompletado; form contrato usa data-addr-country-codes configurable.

---

- Fecha: 2026-04-30
- Area(s): Core / Modulos / Documentacion funcional / Contratos internos
- Impacto funcional:
  - Se incorpora centro `Ayuda y Novedades` en el core para consulta funcional en producto.
  - Se estandariza contrato documental consumible por UI para core y modulos (`help.json` + `changelog.json`).
  - Se publica sistema tecnico de mantenimiento documental con esquemas JSON y validador.
  - El modulo `energia` se consolida como vertical operativa completa (contratos, estados/pipeline, gerencias, liquidaciones e informes) con rutas de gestion ampliadas.
- Contratos afectados:
  - `router.php?view=ayuda`
  - `router.php?view=energia_gerencias&action=add_gerencia_miembro`
  - `router.php?view=energia_gerencias&action=remove_gerencia_miembro`
  - `router.php?view=energia_gerencias&action=save_gerencia_config`
  - `router.php?view=energia_admin&action=save_settings`
  - `router.php?view=energia_estados&action=update_estado_layout`
  - `router.php?view=energia_contratos&action=update_contract_status`
- Archivos clave:
  - `admin.php`
  - `views/ayuda.php`
  - `src/Modulos/GestorModulos.php`
  - `help/help.json`
  - `help/changelog.json`
  - `modules/energia/help/help.json`
  - `modules/energia/help/changelog.json`
  - `docs/DOCUMENTATION_SYSTEM.md`
  - `docs/schemas/help.schema.json`
  - `docs/schemas/changelog.schema.json`
  - `bin/validate_help_docs.php`
  - `modules/energia/README.md`
- Siguiente paso recomendado:
  - Normalizar ayuda/changelog JSON en todos los modulos activos y automatizar validacion en CI antes de release.

---

- Fecha: 2026-04-30
- Area(s): Core / Calendario / Contratos internos / Extensibilidad modular
- Impacto funcional:
  - Se define contrato canonico de eventos para calendario (core + modulos) con soporte de contexto (`scope`) y ownership.
  - Se agrega agregador reusable por rango (`start/end`) y filtros (`scope`, `scope_id`, `sources`) para evitar duplicar logica de calendario por vista/modulo.
  - La vista mensual actual migra a consumo canonico manteniendo compatibilidad funcional.
  - Se habilita endpoint interno JSON para consumo de futuras vistas semana/dia/agenda.
- Contratos afectados:
  - `GET router.php?view=calendario&action=events`
  - Query params soportados: `start`, `end`, `month`, `scope`, `scope_id`, `sources`.
- Archivos clave:
  - `src/Calendar/calendar_events.php`
  - `views/calendario.php (legacy, fuera de ruta activa)`
  - `router.php`
- Siguiente paso recomendado:
  - Implementar vistas semana/dia con grilla horaria y drag/drop sobre `action=events`, seguido de acciones de escritura unificadas por `source`.

---

- Fecha: 2026-04-30
- Area(s): Core / Calendario / UX operativa / Contratos internos
- Impacto funcional:
  - El calendario core añade modo semanal por horas manteniendo modo mensual.
  - Se habilita drag&drop inicial de reubicacion de eventos movibles en vista semana.
  - Se introduce action de escritura unificada `move_event` (fase 1) para tareas core.
  - Se publica partial reusable `calendar_widget` para evitar duplicacion de implementaciones de calendario por pantalla.
- Contratos afectados:
  - `POST router.php?view=calendario&action=move_event`
  - `GET router.php?view=calendario&mode=month|week`
  - `views/partials/calendar_widget.php` (componente reusable interno)
- Archivos clave:
  - `views/calendario.php (legacy, fuera de ruta activa)`
  - `router.php`
  - `views/partials/calendar_widget.php`
  - `src/Calendar/calendar_events.php`
- Siguiente paso recomendado:
  - Integrar el widget reutilizable en detalle de cliente/prospecto y deprecar calendarios locales duplicados.

---

- Fecha: 2026-04-30
- Area(s): Core / Calendario / Cliente 360 / Prospecto 360
- Impacto funcional:
  - Se unifica visualizacion de calendario en detalle de cliente y prospecto usando el mismo componente reusable (`calendar_widget`) con scope contextual.
  - Se elimina dependencia funcional de calendarios duplicados por pantalla para avanzar hacia un unico motor de agenda.
  - Drag/drop semanal del calendario deja de usar `alert()` y migra a feedback inline no bloqueante.
- Contratos afectados:
  - Uso interno de `views/partials/calendar_widget.php` con `scope=client|prospect`.
  - `GET router.php?view=calendario` consumido como widget embebido en perfiles.
- Archivos clave:
  - `views/clientes.php`
  - `views/prospectos.php`
  - `views/calendario.php (legacy, fuera de ruta activa)`
  - `views/partials/calendar_widget.php`
- Siguiente paso recomendado:
  - Depurar codigo legacy de calendario local en perfiles y completar escritura unificada (`resize_event`) sobre contrato canonico.

---

- Fecha: 2026-04-30
- Area(s): Core / Cliente 360 / Deuda tecnica
- Impacto funcional:
  - Se retira implementacion legacy de calendario mensual embebido en detalle de cliente tras migracion a componente reusable.
  - Se reduce duplicacion de logica de agenda y se consolida uso del motor canonico por scope.
- Contratos afectados:
  - Sin cambios de endpoints; limpieza interna de implementacion.
- Archivos clave:
  - `views/clientes.php`
  - `views/partials/calendar_widget.php`
- Siguiente paso recomendado:
  - Completar escritura unificada (`resize_event`) y filtros de fuentes en UI de calendario.

---

- Fecha: 2026-04-30
- Area(s): Core / Calendario / Contratos internos
- Impacto funcional:
  - Se habilita redimensión de eventos en calendario semanal mediante contrato interno `resize_event`.
  - Fase 1 operativa para tareas core: ajuste de `due_at` por incrementos/decrementos de minutos.
  - Se añaden controles `-30m/+30m` y feedback inline en UI semanal.
- Contratos afectados:
  - `POST router.php?view=calendario&action=resize_event`
- Archivos clave:
  - `router.php`
  - `views/calendario.php (legacy, fuera de ruta activa)`
  - `src/Calendar/calendar_events.php`
- Siguiente paso recomendado:
  - Extender `resize_event` a eventos con rango real (`start_at/end_at`) y añadir política visual de solapes.

---

- Fecha: 2026-04-30
- Area(s): Core / Calendario / Contratos internos
- Impacto funcional:
  - `resize_event` amplía contrato para recibir rango explícito (`start_at`, `end_at`) además de `delta_minutes`.
  - La UI semanal ya envía ese rango por evento, habilitando compatibilidad futura con fuentes no-task de duración real.
- Contratos afectados:
  - `POST router.php?view=calendario&action=resize_event` ahora soporta:
    - `source`, `type`, `entity_id`, `delta_minutes`, `start_at`, `end_at`.
- Archivos clave:
  - `router.php`
  - `views/calendario.php (legacy, fuera de ruta activa)`
- Siguiente paso recomendado:
  - Implementar provider y escritura para `source=booking` en contrato de calendario unificado.

---

- Fecha: 2026-04-30
- Area(s): Modulos / Booking / Calendario core / Contratos internos
- Impacto funcional:
  - `booking` se integra al calendario core como proveedor de eventos (`calendar.providers`) con eventos de rango horario real.
  - Las citas de booking pasan a ser operables desde el calendario semanal (mover y redimensionar) bajo permisos del módulo.
  - El core extiende contrato de agregación externa pasando `pdo` en contexto de provider para consultas seguras.
- Contratos afectados:
  - `calendar.providers` (nuevo mount activo en módulo booking)
  - `POST router.php?view=calendario&action=move_event` soporta `source=booking`
  - `POST router.php?view=calendario&action=resize_event` soporta `source=booking`
- Archivos clave:
  - `modules/booking/manifest.json`
  - `modules/booking/mounts/calendar_provider.php`
  - `src/Calendar/calendar_events.php`
  - `router.php`
- Siguiente paso recomendado:
  - Implementar política visual/backend de solapes para booking y selector de fuentes en UI de calendario.

---

- Fecha: 2026-04-30
- Area(s): Core UI / Layout Builder / Clientes 360 / Prospectos 360 / Modulos (booking)
- Impacto funcional:
  - Se implementa constructor visual reusable con persistencia real por usuario/scope/breakpoint en `core_layouts`.
  - Se habilita drag/drop operativo en canvas para widgets complejos mediante handle de arrastre.
  - Se corrige bug de lectura de layout persistido en contexto `user + group`.
  - Se elimina parpadeo de montaje inicial (flash) al entrar a perfiles con widgets dinamicos.
  - Se normaliza Cliente 360 en widgets independientes y movibles (staff/notas/interacciones/seguimientos/conversiones, etc.).
  - Se añaden plantillas de composicion por breakpoint con `default_1` como preset inicial en cliente y prospecto.
  - `booking` se integra al constructor como `layout.widgets` con spans responsive por defecto.
- Contratos afectados:
  - `GET router.php?view=layout&action=widgets`
  - `GET router.php?view=layout&action=load`
  - `POST router.php?view=layout&action=save`
  - `POST router.php?view=layout&action=reset`
- Archivos clave:
  - `src/Layout/LayoutEngine.php`
  - `router.php`
  - `views/partials/layout_profile_editor.php`
  - `views/clientes.php`
  - `views/prospectos.php`
  - `modules/booking/manifest.json`
  - `modules/PLAYBOOK.md`
  - `db/migrations/mysql/20260430_000036_add_core_layouts.sql`
  - `db/migrations/sqlite/20260430_000036_add_core_layouts.sql`
- Siguiente paso recomendado:
  - Consolidar versionado de plantillas por scope y extender presets reutilizables a modulos externos que monten en `layout.widgets`.

---

- Fecha: 2026-04-30
- Area(s): Core UI / Listados CRM / Preferencias usuario
- Impacto funcional:
  - Se unifica el comportamiento de grillas operativas en varias vistas core con el mismo modelo de tabla (orden + columnas visibles).
  - Cada usuario conserva su configuracion por vista, mejorando continuidad operativa entre sesiones.
  - El catalogo de modulos queda alineado al mismo contrato de persistencia que leads/clientes/tickets/tareas/notas/usuarios/auditoria.
- Contratos afectados:
  - `POST actions/usuarios/save_setting.php` (ampliacion de claves permitidas para grillas).
- Archivos clave:
  - `actions/usuarios/save_setting.php`
  - `views/clientes.php`
  - `views/tickets.php`
  - `views/tareas.php`
  - `views/notas.php`
  - `views/usuarios.php`
  - `views/configuracion_auditoria.php`
  - `views/modulos.php`
- Siguiente paso recomendado:
  - Aplicar hidratacion temprana/caché de estado visual para reducir el micro-reajuste perceptible al cargar vistas con widgets y grillas dinamicas.

---

- Fecha: 2026-05-01
- Area(s): Core / API REST / Automatizacion / Seguridad / Configuracion
- Impacto funcional:
  - Se incorpora observabilidad operativa nativa del core con snapshots de salud de cliente y snapshots de cola worker.
  - El cron unificado (`bin/cron_entry.php`) pasa a ejecutar automatizacion + health refresh + cola + monitor en un único ciclo.
  - Se habilita `Inbound Engine` en API v1 para mapear eventos externos a entidades CRM (`prospect|client|task`) sin código específico por origen.
  - Se añade hardening inbound por mapping:
    - firma HMAC opcional,
    - deduplicación por idempotencia (`X-Idempotency-Key`).
  - `Ajustes -> API & Webhooks` se reorganiza por secciones y añade consola inbound + logs filtrables.
- Contratos afectados:
  - `GET|POST /api/v1/inbound/mappings`
  - `PATCH|DELETE /api/v1/inbound/mappings/{id}`
  - `POST /api/v1/inbound/mappings/{id}/test`
  - `POST /api/v1/inbound/{event}`
  - Header contractual: `X-Idempotency-Key`
- Archivos clave:
  - `api/resources/InboundResource.php`
  - `api/index.php`
  - `bin/cron_entry.php`
  - `src/Insights/HealthService.php`
  - `src/Jobs/JobMonitor.php`
  - `views/configuracion_api.php`
  - `db/migrations/*/20260430_000039_*`
  - `db/migrations/*/20260501_000040_*`
  - `db/migrations/*/20260501_000041_*`
  - `db/migrations/*/20260501_000042_*`
  - `db/migrations/*/20260501_000043_*`
- Siguiente paso recomendado:
  - Activar sandbox de pruebas inbound y controles de payload/allowlist por mapping para entornos de alta criticidad.

---

- Fecha: 2026-05-01
- Area(s): SaaS Deploy / Provisioning / Runtime Build
- Impacto funcional:
  - El despliegue SaaS deja de depender de `install.sql` y adopta provisionado desatendido canónico con `bin/provision_tenant.php` (CLI) sobre `db.php` + `MigrationRunner`.
  - El worker soporta fuente por repo (`SOURCE_MODE=repo`) con exclusiones por `.env` y ejecución post-copia de `composer`/`npm` para compatibilidad entre servidores Linux.
  - Se aplica limpieza final de instalador en tenant (`bin/` removible) y health-check antes de marcar estado final.
- Contratos afectados:
  - `PROMPTS/deploy_worker.py` (pipeline de despliegue)
  - `bin/provision_tenant.php` (nuevo contrato CLI interno de provisioning)
- Archivos clave:
  - `PROMPTS/deploy_worker.py`
  - `PROMPTS/.env.example`
  - `bin/provision_tenant.php`
- Siguiente paso recomendado:
  - Ejecutar validación E2E en staging y calibrar flags `RUN_COMPOSER_INSTALL`, `RUN_NPM_INSTALL`, `RUN_NPM_BUILD`, `REMOVE_BIN_DIR_AFTER_DEPLOY`.

- Fecha: 2026-05-02
- Area(s): Core / DataPort / Tareas
- Impacto funcional:
  - Se amplia DataPort para incluir entidad `tasks` con export/import CSV desde la vista de tareas.
  - Import de tareas soporta modo simulacion (`dry_run=1`) para validar archivos sin persistir cambios.
  - El resumen de import mantiene contadores de `creados`, `actualizados`, `omitidos` y errores por fila.
- Contratos afectados:
  - `POST router.php?view=tareas&action=dataport_import&entity=tasks`
  - `GET router.php?view=tareas&action=dataport_export&entity=tasks`
- Archivos clave:
  - `src/DataPort/CsvDataPortManager.php`
  - `src/DataPort/DataPortRegistry.php`
  - `actions/dataport/import.php`
  - `actions/dataport/export.php`
  - `router.php`
  - `views/tareas.php`
  - `src/Modulos/GestorModulos.php`
- Siguiente paso recomendado:
  - Cubrir pruebas funcionales con CSV real de tareas (simulacion y commit) y añadir plantilla base por entidad para operadores.

---

- Fecha: 2026-05-02
- Area(s): Core UX / Tareas / Clientes / Planificacion tecnica
- Impacto funcional:
  - Se simplifica cabecera de `tareas` agrupando import/export CSV en boton secundario `Datos` para reducir carga visual en flujo diario.
  - Se reubican `Sort` y `Columns` de `clientes` junto a la tabla y se limitan a `modo=lista`, optimizando la botonera superior.
  - Se formaliza roadmap operativo reutilizable para futura implementacion de `proyectos` tipo ClickUp.
- Contratos afectados:
  - Sin cambios de endpoints publicos.
  - Sin cambios de contratos internos adicionales; se mantiene contrato DataPort ya documentado.
- Archivos clave:
  - `views/tareas.php`
  - `views/clientes.php`
  - `PROMPTS/roadmap_proyectos_clickup_crm.txt`
- Siguiente paso recomendado:
  - Validar UX E2E en desktop/movil y, si se confirma mejora, adoptar el mismo patron de acciones secundarias en otras vistas core.

---

- Fecha: 2026-05-05
- Area(s): Modulos externos / Captacion comercial / Rutas publicas
- Impacto funcional:
  - Se crea modulo externo landing_builder (MVP) para construir multiples landings publicables sin tocar el core.
  - El modulo incorpora panel interno para gestionar plantillas con variables de negocio (logo, hero, CTA, footer).
  - Se habilita endpoint publico modular de landing con formulario CTA operativo.
  - El envio CTA persiste en tabla propia del modulo y sincroniza captacion en CRM via prospects (source=landing:<slug>).
- Contratos afectados:
  - Nueva vista modular interna:
    - 
outer.php?view=landing_builder_panel
  - Nueva accion modular interna:
    - POST router.php?view=landing_builder_panel&action=save_landing
    - POST router.php?view=landing_builder_panel&action=delete_landing
  - Nuevo endpoint publico modular:
    - GET|POST /landing?slug=<slug> (alias configurable desde modulos; fallback 
outer.php?public_alias=landing&slug=<slug>)
- Archivos clave:
  - modules/landing_builder/manifest.json
  - modules/landing_builder/views/panel.php
  - modules/landing_builder/actions/save_landing.php
  - modules/landing_builder/actions/delete_landing.php
  - modules/landing_builder/public/landing.php
  - modules/landing_builder/db/install.mysql.sql
  - modules/landing_builder/db/install.sqlite.sql
- Siguiente paso recomendado:
  - agregar listado operativo de leads captados dentro del panel + selector de media core para evitar URLs manuales.

---

- Fecha: 2026-05-05
- Area(s): Modulos externos / Captacion / Persistencia de datos
- Impacto funcional:
  - Se corrige estrategia de captacion de landing_builder: el formulario CTA persiste la operativa en prospects core como fuente de verdad.
  - Se elimina dependencia funcional de tabla propia del modulo para no comprometer continuidad de leads ante desinstalacion.
  - El panel del modulo incorpora fallback de URL publica directa del endpoint modular cuando el alias bonito no está disponible.
- Contratos afectados:
  - Persistencia funcional principal: prospects (source=landing:<slug>).
  - URL publica garantizada (fallback):
    - GET /modules/landing_builder/public/landing.php?slug=<slug>.
- Archivos clave:
  - modules/landing_builder/public/landing.php
  - modules/landing_builder/views/panel.php
- Siguiente paso recomendado:
  - exponer accion UI para publicar/activar alias landing y evitar dependencia de configuracion manual en public_route_aliases.

---

- Fecha: 2026-05-05
- Area(s): Core / Clientes / Geolocalizacion / Frontend HTMX
- Impacto funcional:
  - Se activa mapa operativo en Cliente 360 con Leaflet local (sin CDN) y marcador local.
  - Se elimina geocodificacion runtime en frontend del widget de cliente; el mapa consume `latitude/longitude` persistidos.
  - Se corrige inestabilidad de render en HTMX (doble inicializacion de contenedor y lienzo en blanco).
  - Se habilita fallback backend en alta/edicion de clientes para completar coordenadas cuando hay direccion y faltan lat/lng.
- Contratos afectados:
  - Sin nuevos endpoints HTTP.
  - Contrato interno de widget en cliente:
    - `data-client-map="1"`
    - `data-latitude`
    - `data-longitude`
  - Contrato de assets locales en shell:
    - `assets/vendor/leaflet/leaflet.css`
    - `assets/vendor/leaflet/leaflet.js`
    - `assets/vendor/leaflet/marker-icon.png`
    - `assets/vendor/leaflet/marker-icon-2x.png`
    - `assets/vendor/leaflet/marker-shadow.png`
- Archivos clave:
  - `admin.php`
  - `views/clientes.php`
  - `assets/js/core-address-autocomplete.js`
  - `src/Geo/AddressAutocompleteService.php`
  - `actions/clients/create.php`
  - `actions/clients/update.php`
  - `db/migrations/mysql/20260505_000063_add_client_geo_coordinates.sql`
  - `db/migrations/sqlite/20260505_000063_add_client_geo_coordinates.sql`
- Siguiente paso recomendado:
  - Ejecutar backfill de coordenadas para clientes historicos con direccion y `latitude/longitude` null antes de extender el widget a otras areas.

---

- Fecha: 2026-05-07
- Area(s): Core / HTMX / Sesiones / Migraciones / Docker
- Impacto funcional:
  - Se elimina el bloqueo de navegacion en shell staff bajo uso intensivo de sidebar, retirando el refresco automatico de topbar tras cada swap HTMX y sincronizando la navegacion sobre `#main-content`.
  - Se corrige concurrencia de sesiones activas con upsert atomico en `SessionTracker`, eliminando duplicados por `session_id`.
  - Se ajusta politica de migraciones para despliegue estable: ejecucion automatica orientada a CLI (`MIGRATIONS_AUTO_RUN=cli`) y accion manual desde `Configuracion > Seguridad` para entornos self-hosted sin pipeline.
  - Se publica operativa Docker para ciclo de vida multi-tenant (deploy/update/backup/restore/sync de plantilla env) en `docker/README.md`.
- Contratos afectados:
  - Nuevo action interno admin:
    - `POST router.php?view=configuracion_seguridad&action=run_migrations`
  - Contrato HTMX interno de sidebar:
    - navegacion sincronizada por `hx-sync` contra `#main-content`.
- Archivos clave:
  - `admin.php`
  - `views/sidebar_menu.php`
  - `src/Auth/SessionTracker.php`
  - `db.php`
  - `views/configuracion_seguridad.php`
  - `actions/configuracion_seguridad/run_migrations.php`
  - `router.php`
  - `docker/README.md`
- Siguiente paso recomendado:
  - incorporar migraciones CLI y smoke de navegacion en el pipeline remoto para que todo tenant nuevo quede operativo sin pasos manuales.







---

- Fecha: 2026-05-09
- Area(s): Core / Administracion / Seguridad / Onboarding
- Impacto funcional:
  - Se incorpora asistente de primera configuracion para el primer acceso de administrador en admin.php con modal flotante por pasos.
  - El asistente guia configuracion inicial de: datos del negocio, SMTP, modulos disponibles a instalar/activar, motor IA core y antibot login Turnstile.
  - Se anaden decisiones operativas persistentes:
    - Guardar y finalizar: persiste configuracion y marca onboarding completado.
    - Rellenar mas tarde: re-muestra el asistente en la siguiente sesion.
    - No mostrar mas: oculta el asistente de forma persistente y deriva a configuracion manual desde admin.
- Contratos afectados:
  - Nuevo action interno admin (JSON):
    - POST router.php?view=configuracion_seguridad&action=first_setup_wizard&ajax=1
  - Persistencia de estado onboarding por usuario admin en user_settings:
    - first_setup_wizard_state_v1
- Archivos clave:
  - admin.php
  - router.php
  - actions/configuracion_seguridad/first_setup_wizard.php
- Siguiente paso recomendado:
  - probar E2E con admin nuevo y admin existente para validar los tres caminos (finish, later, dismiss) y revisar mensajes UX finales.

---
- Fecha: 2026-05-09
- Area(s): Clientes / Prospectos / Tareas / UX HTMX / Datos
- Impacto funcional:
  - La conversion de interaccion a tarea en cliente y prospecto ahora deja contexto legible para operacion comercial (resumen, siguiente paso, fecha e id de interaccion origen).
  - Se añade feedback visual inmediato al usuario tras la conversion (exito/error), evitando la sensacion de que el click "no hizo nada".
  - La agenda de tareas en perfil cliente/prospecto muestra descripcion y marca de origen para entender por que existe cada seguimiento.
  - Se incorpora soporte de trazabilidad estructurada en `tasks` mediante `source_type` y `source_id` (con indices), compatible con mysql y sqlite.
- Contratos afectados:
  - `POST router.php?view=clientes&action=interaction_to_task`
  - `POST router.php?view=prospectos&action=interaction_to_task`
  - Respuesta de accion ampliada con `result_type=interaction_to_task` + `task_id`/`message` en exito y `error` en fallo.
  - Esquema `tasks` ampliado con `source_type` y `source_id`.
- Archivos clave:
  - `actions/clients/interaction_to_task.php`
  - `actions/prospectos/interaction_to_task.php`
  - `views/partials/clientes/detalle.php`
  - `views/prospectos.php`
  - `src/Infrastructure/Repository/ClientRepository.php`
  - `db/migrations/mysql/20260509_000067_add_task_source_link.sql`
  - `db/migrations/sqlite/20260509_000067_add_task_source_link.sql`
- Siguiente paso recomendado:
  - ejecutar migraciones en todos los entornos y definir filtro/reporting de tareas de seguimiento comercial por `source_type=interaction`.

---

- Fecha: 2026-05-09
- Area(s): Docker / Control Plane / Infraestructura / Seguridad operativa
- Impacto funcional:
  - Se introduce control-plane de plataforma en `docker/control_plane` para administrar infraestructura multi-tenant con roles `admin` y `partner`.
  - El aprovisionamiento de tenant deja de depender de prompts manuales para integraciones:
    - `docker/deployer_local.py` ahora soporta `--non-interactive` con parametros explicitos.
  - El panel admin ejecuta:
    - provision directo de tenant,
    - update masivo por tag,
    - control start/stop/restart de tenants descubiertos en `<stack_root>/tenants`.
  - El flujo partner queda contractual:
    - crea solicitud,
    - admin aprueba,
    - tenant queda asociado al partner para visibilidad (sin control de runtime).
  - Gestion de partners ampliada:
    - alta con envio de credenciales por SMTP (`docker/.env.tools`),
    - reset password con envio por correo,
    - eliminacion condicionada (bloqueada si existen tenants asociados).
  - Bootstrap del control-plane reforzado:
    - venv auto + ensurepip fallback + re-ejecucion en venv,
    - opcion de publicar DNS/proxy del propio panel en Cloudflare/NPMplus reutilizando logica de `deployer_local.py`.
- Contratos afectados:
  - CLI:
    - `python3 docker/deployer_local.py --non-interactive ... --send-email --mail-to ...`
    - `python3 docker/update_tenants.py --base-dir <...> --tag <...> --yes`
  - HTTP control-plane:
    - `/admin/tenants/create`, `/admin/tenants/update`, `/admin/tenants/{slug}/{action}`
    - `/admin/request/{id}/approve|reject`
    - `/admin/partners`, `/admin/partners/{id}/reset-password`, `/admin/partners/{id}/delete`
    - `/partner/requests`
- Archivos clave:
  - `docker/deployer_local.py`
  - `docker/update_tenants.py`
  - `docker/control_plane/app.py`
  - `docker/control_plane/bootstrap.py`
  - `docker/control_plane/orchestrator.py`
  - `docker/control_plane/db.py`
  - `docker/control_plane/templates/admin.html`
- Siguiente paso recomendado:
  - cerrar hardening del control-plane (2FA + lockout + auditoria de acciones administrativas) antes de apertura externa.

---

- Fecha: 2026-05-10
- Area(s): Core / Medios / UX / Documentacion tecnica
- Impacto funcional:
  - Se consolida Medios en modo elFinder-only y se retira el flujo legacy de subida/busqueda por IDs tecnicos.
  - El acceso contextual a Medios pasa a ser flotante y orientado a entidad (cliente/prospecto/tarea/nota), con foco en uso no tecnico para operacion diaria.
  - Se estabiliza la vista completa de Medios en sidebar con integracion visual al shell y carga de assets/csp alineada.
- Contratos afectados:
  - Se reemplazan rutas legacy (retiradas) `view=media&action=upload|search` por:
    - `router.php?view=media&action=elfinder_connector`
    - `router.php?view=media&action=resolve_from_path`
    - `router.php?view=media&action=download`
- Archivos clave:
  - `views/media.php`
  - `views/media_elfinder.php`
  - `views/partials/media_picker_modal.php`
  - `elfinder_host.php`
  - `actions/media/elfinder_connector.php`
  - `PROMPTS/docs/MEDIA.md`
  - `docs/media/README.md`
- Siguiente paso recomendado:
  - completar limpieza final de referencias legacy de media en vistas/acciones no migradas y validar E2E contextual en cliente/prospecto/tarea/nota.

---
- Fecha: 2026-05-12
- Area(s): Core UI / Topbar / Campañas Email / Configuración de envío
- Impacto funcional:
  - `Campañas Email` deja de mostrarse en sidebar y se expone como acceso directo en topbar.
  - `Ayuda` en topbar pasa a modo icon-only.
  - `Configurar envío` de `Campañas Email` migra a modal flotante en la propia vista del módulo.
  - La configuración de proveedor del módulo consolida regla de seguridad operativa:
    - `SMTP` como default de campañas requiere `smtp_enabled=1` global.
  - `Brevo` mantiene alcance local al módulo de campañas (no altera el motor global SMTP del core).
- Contratos afectados:
  - Navegación core (interna): `view=mensajes` removido del menú lateral y añadido acceso topbar.
  - Acción interna existente reforzada:
    - `POST router.php?view=mensajes&action=save_delivery_provider` valida estado global SMTP al seleccionar default `smtp`.
- Archivos clave:
  - `src/Modulos/GestorModulos.php`
  - `admin.php`
  - `views/mensajes.php`
  - `actions/mensajes/save_delivery_provider.php`
- Siguiente paso recomendado:
  - ejecutar QA funcional de campañas con combinaciones `default=smtp|brevo` y SMTP global on/off antes de promoción a producción.

---
- Fecha: 2026-05-12
- Area(s): Campañas Email / Datos / UX operativa
- Impacto funcional:
  - Se incorpora capa de reutilizacion documental en `Campañas Email` con plantillas persistentes.
  - Se formaliza snapshot de campaña al guardar/enviar para mantener historial fiel del contenido usado (independiente de cambios posteriores).
  - Se habilita preview de historial (HTML y texto plano) y accion de reutilizacion directa de campañas recientes.
- Contratos afectados:
  - Nuevas acciones internas:
    - `POST router.php?view=mensajes&action=save_template`
    - `POST router.php?view=mensajes&action=delete_template`
  - Contrato de datos ampliado:
    - nueva tabla `email_campaign_templates`
    - nuevas columnas en `email_campaigns`: `template_id`, `template_snapshot_subject`, `template_snapshot_content`, `delivery_provider`.
- Archivos clave:
  - `router.php`
  - `views/mensajes.php`
  - `actions/mensajes/save_template.php`
  - `actions/mensajes/delete_template.php`
  - `actions/mensajes/save_campaign.php`
  - `db/migrations/mysql/20260512_000068_add_campaign_templates_snapshot.sql`
  - `db/migrations/sqlite/20260512_000068_add_campaign_templates_snapshot.sql`
- Siguiente paso recomendado:
  - implementar tracking de eventos de proveedor (Brevo webhook) para convertir historial tecnico de envio en metricas de engagement (aperturas, clics, rebotes, desuscripciones).

---
- Fecha: 2026-05-12
- Area(s): Campañas Email / Layout Engine / UX operativa
- Impacto funcional:
  - La vista de `Campañas Email` deja de depender de una grilla fija y adopta constructor de layout editable por usuario/breakpoint.
  - Se habilita boton de edicion de widgets con persistencia en `core_layouts` para la pantalla de campañas.
  - Se corrige incidencia de render por DOM inválido (formularios anidados) en la vista de campañas.
- Contratos afectados:
  - Nuevo scope de layout interno:
    - `campaigns_main` (API interna `view=layout&action=load|save|reset`).
  - Estructura de widgets de campañas expuesta al constructor:
    - `segmentacion`, `editor`, `estado`, `logica`, `recursos`.
- Archivos clave:
  - `views/mensajes.php`
  - `views/partials/layout_profile_editor.php` (reuso)
  - `src/Layout/LayoutEngine.php` (reuso)
- Siguiente paso recomendado:
  - definir preset final de campañas para escritorio y móvil tras QA con usuarios operadores.
---
- Fecha: 2026-05-13
- Area(s): Arquitectura core / Integraciones externas / Documentacion
- Impacto funcional:
  - se formaliza politica de comunicadores externos por contrato universal (sin acoplar core a proveedor concreto).
  - se limpia documentacion tecnica de referencias legacy de proveedor especifico en el nucleo.
  - deploy/update principal del CRM queda orientado al core; los conectores dedicados se operan de forma aislada.
- Contratos afectados:
  - entrada inbound oficial: `POST router.php?view=channels&action=inbound`.
- Archivos clave:
  - `PROMPTS/proyectotecnico.txt`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
  - `PROMPTS/bitacora_sesion.txt`
  - `PROMPTS/changelog_impacto.txt`
  - `docker/README.md`
- Siguiente paso recomendado:
  - mantener cualquier implementacion de proveedor especifico fuera del core y documentada solo en su carpeta de integracion.
---
- Fecha: 2026-05-21
- Area(s): Notificaciones core / Tareas / Notas / Contratos modulares
- Impacto funcional:
  - La campana del core pasa a recibir de forma coherente eventos de tareas y notas que antes quedaban dispersos entre hooks o en la tabla legacy `task_notifications`.
  - Altas, actualizaciones, cambios de fecha, completado y comentarios de tareas ahora emiten tambien por `core_notify` hacia `notifications` y SSE.
  - Altas, actualizaciones, sincronizacion externa y comentarios de notas ahora emiten por `core_notify` hacia la campana para usuarios relacionados/asignados.
  - Las `client_notes` del core dejan de depender solo de hooks y notifican a staff relacionado via campana.
  - Se incorpora ciclo cronico de recordatorios previos para campana:
    - tareas proximas a `due_at` segun ventanas configurables,
    - reuniones de calendario con `reminder` embebido en metadata `[[MEETING_META]]`.
- Contratos afectados:
  - `core_notify()` / `notifications` se reafirma como canal canonico de campana del core.
  - `task_notifications` queda como compat legacy de escritura secundaria, no como contrato principal de UI.
  - `bin/cron_entry.php` expone ahora bloque `reminders` en su salida operativa.
- Archivos clave:
  - `actions/tareas/_task_utils.php`
  - `actions/tareas/create.php`
  - `actions/tareas/update.php`
  - `actions/tareas/update_due_date.php`
  - `actions/tareas/toggle_status.php`
  - `actions/notas/_note_utils.php`
  - `actions/notas/create.php`
  - `actions/notas/update.php`
  - `actions/notas/upsert_external.php`
  - `actions/notas/thread_post.php`
  - `actions/clients/add_note.php`
  - `src/Automation/ReminderCron.php`
  - `bin/cron_entry.php`
  - `.env.example`
  - `docker/tenant/.env.crm.example`
  - `docker/README.md`
- Siguiente paso recomendado:
  - si se quiere recordatorio por tarea configurable por usuario/entidad, añadir campo canonico de politica de aviso en schema en vez de depender solo de ventanas globales.
---
- Fecha: 2026-05-21
- Area(s): Tareas / Recordatorios / Contratos modulares / UI core
- Impacto funcional:
  - Se formaliza politica de recordatorio por tarea en el core con `reminder_policy`, `reminder_windows` y `reminder_targets`.
  - `ReminderCron` deja de depender solo de ventanas globales: ahora resuelve prioridad por tarea (`inherit|custom|none`) y destinatarios por tarea con fallback global `TASK_REMINDER_TARGETS`.
  - `ModuleAutomationService::createTask()` acepta esos campos de recordatorio para que modulos externos creen tareas con politica propia sin inyectar logica en el core.
  - `views/tareas.php` expone y persiste la politica en alta/edicion cuando el schema ya dispone de las columnas.
- Contratos afectados:
  - Nuevos defaults de entorno: `TASK_REMINDER_TARGETS`.
  - Contrato reusable de creacion de tarea para modulos externos ampliado con:
    - `reminder_policy`
    - `reminder_windows`
    - `reminder_targets`
- Archivos clave:
  - `src/Automation/ModuleAutomationService.php`
  - `src/Automation/ReminderCron.php`
  - `views/tareas.php`
  - `.env.example`
  - `docker/tenant/.env.crm.example`
  - `PROMPTS/docs/CORE.md`
- Siguiente paso recomendado:
  - si calendario tambien necesita politica por entidad, sacar `reminder` de `[[MEETING_META]]` y moverlo a columnas reales en `core_calendar_events`.
---
- Fecha: 2026-05-21
- Area(s): Calendario / Reuniones / Recordatorios / Contratos modulares
- Impacto funcional:
  - Se normaliza el contrato de reuniones del calendario a columnas reales en `core_calendar_events` para canal, enlace, duración y política de recordatorio.
  - El formulario de calendario deja de usar `[[MEETING_META]]` como fuente principal para eventos nuevos; ahora persiste campos estructurados y mantiene solo compatibilidad de lectura para eventos legacy.
  - `ReminderCron` ya resuelve recordatorios de reuniones desde schema real cuando existe, con fallback a metadata legacy en descripciones antiguas.
  - `ModuleAutomationService::createCalendarEvent()` acepta ahora metadatos de reunión y política de recordatorio reutilizable para módulos externos.
- Contratos afectados:
  - Nueva migración `20260521_000072_add_calendar_meeting_contract`.
  - Nuevo default de entorno: `CALENDAR_REMINDER_TARGETS`.
  - Contrato reusable de creación de evento ampliado con:
    - `meeting_channel`
    - `meeting_link`
    - `meeting_duration_minutes`
    - `reminder_policy`
    - `reminder_windows`
    - `reminder_targets`
- Archivos clave:
  - `db/migrations/mysql/20260521_000072_add_calendar_meeting_contract.sql`
  - `db/migrations/sqlite/20260521_000072_add_calendar_meeting_contract.sql`
  - `router.php`
  - `views/calendario.php (legacy, fuera de ruta activa)`
  - `views/partials/calendar_event_preview.php`
  - `src/Calendar/calendar_events.php`
  - `src/Automation/ReminderCron.php`
  - `src/Automation/ModuleAutomationService.php`
  - `.env.example`
  - `docker/tenant/.env.crm.example`
  - `docker/README.md`
- Siguiente paso recomendado:
  - ejecutar migraciones en staging y regrabar una reunión existente para verificar transición limpia de legacy a columnas reales.

Actualizacion 2026-05-21 - ejecucion de backfill historico de `[[MEETING_META]]`:
- Se añade script operativo `bin/backfill_calendar_meeting_contract.php` para convertir reuniones legacy de `core_calendar_events.description` a columnas reales (`meeting_*`, `reminder_*`) sin sobreescribir datos estructurados ya presentes.
- El script soporta `--dry-run`, limpia el bloque `[[MEETING_META]]` del `description` cuando corresponde y usa transaccion para el modo real.
- Ejecucion real validada con `C:\proyectos\laragon\bin\php\php-8.3.20-Win32-vs16-x64\php.exe` porque el PHP por defecto del entorno no tenia driver PDO util para MySQL.
- Resultado de la ejecucion real sobre `crm_dehesa`:
  - `{"ok":true,"dry_run":false,"scanned":0,"updated":0,"cleaned_description_only":0,"skipped":0,"errors":0}`
- Impacto operativo:
  - no quedaban reuniones historicas pendientes de migrar en la base actual.
  - el contrato estructurado ya esta efectivamente consolidado para datos vivos; el backfill queda disponible para otros tenants o restauraciones antiguas.

Hotfix 2026-05-21 - caida Nginx en update de tenants (`502 Bad Gateway`):
- Causa raiz:
  - directiva duplicada `charset` en `docker/nginx/60-static-cache-and-buffers.conf` al coexistir con la configuracion base de la imagen `serversideup/php`.
  - error de arranque observado: `nginx: [emerg] "charset" directive is duplicate`.
- Correccion aplicada:
  - eliminado `charset utf-8;` de `docker/nginx/60-static-cache-and-buffers.conf`.
- Impacto:
  - Nginx deja de abortar en bootstrap y el healthcheck puede completar; elimina el `502` provocado por fallo de startup.

Hotfix 2026-05-21 - robustez deploy/update tenants tras optimizaciones runtime:
- Causa raiz adicional detectada en produccion:
  - directivas `gzip` duplicadas contra la config base de `serversideup/php`, provocando `nginx: [emerg] "gzip" directive is duplicate`.
  - los scripts `docker/update_tenants.py` y `docker/deployer_local.py` no validaban estado real del contenedor `app` despues de `compose up`, por lo que podian continuar con tenant roto.
- Correcciones aplicadas:
  - `docker/nginx/60-static-cache-and-buffers.conf`: eliminado bloque `gzip*` completo (se deja a la imagen base).
  - `docker/update_tenants.py`:
    - nuevo wait post-arranque (`wait_for_app_ready`) con inspeccion de estado/health y timeout.
    - en fallo, adjunta `docker logs` del contenedor para diagnostico inmediato.
  - `docker/deployer_local.py`:
    - agregado `import shlex` (usado por scheduler global).
    - nuevo wait post-arranque (`wait_for_tenant_app_ready`) tras `up -d` inicial y tras `--force-recreate` de VAPID.
    - en fallo, aborta el deploy y devuelve logs del contenedor.
- Impacto:
  - se evita completar despliegues con Nginx/FPM caido.
  - el operador recibe causa tecnica directa (logs) en el mismo flujo de script.

Hotfix 2026-05-21 - cierre definitivo `502` por tuning Nginx en Docker:
- Causa final confirmada:
  - conflicto de `fastcgi_*` en `docker/nginx/60-static-cache-and-buffers.conf` contra defaults efectivos de `serversideup/php` (`fastcgi_buffers 8 8k`), disparando:
    - `fastcgi_busy_buffers_size must be less than ...`
- Correcciones definitivas:
  - `docker/nginx/60-static-cache-and-buffers.conf`: eliminado bloque `fastcgi_*` completo (ademas de `charset` y `gzip` ya retirados en hotfixes previos).
  - `docker/update_tenants.py`:
    - espera readiness HTTP real (`/api/v1/ping`) ademas de estado/health Docker.
    - en error devuelve logs del contenedor (`docker logs`) para RCA inmediata.
    - normaliza healthcheck legacy en tenants existentes (`php -v`) a healthcheck HTTP antes de recrear.
  - `docker/deployer_local.py`:
    - mismo gate de readiness HTTP real tras `up` y tras recreate por VAPID.
- Impacto:
  - se evita declarar tenant sano cuando PHP-FPM vive pero Nginx no sirve trafico.
  - deploy/update se detienen con error accionable en lugar de dejar `502` silencioso.

Actualizacion 2026-05-21 - propuesta SQL de optimizacion (fase 2):
- Se agrega script SQL objetivo para MySQL/MariaDB:
  - `db/sql/mysql/20260521_perf_phase2_indexes.sql`
- Enfoque:
  - indices compuestos sobre rutas calientes detectadas en `prospectos`, `tareas`, `notas` y campana (`notifications`).
  - sin tocar logica funcional del core; solo planificacion de acceso.
- Indices incluidos:
  - `notifications`: `(user_id, is_read, created_at, id)`
  - `crm_interactions`: `(prospect_id, next_step_at)`, `(source, prospect_id, created_at)`
  - `tasks`: `(prospect_id, due_at, id)`, `(client_id, due_at, id)`, `(status, due_at, id)`
  - `core_notes`: `(source_type, created_at, id)`, `(client_id, created_at, id)`, `(prospect_id, created_at, id)`, `(task_id, created_at, id)`
  - `core_note_assignments`: `(user_id, note_id)`
  - `task_thread_messages`: `(task_id, created_at, id)`
- Se agrega checklist operativo:
  - `PROMPTS/docs/PERF_SQL_CHECKLIST.md`
  - incluye validacion por `EXPLAIN` y bucle de slow query log.

Actualizacion 2026-05-21 - SQL phase 2 integrado a migraciones:
- Se oficializa la fase 2 como migracion versionada:
  - `db/migrations/mysql/20260521_000073_add_perf_phase2_indexes.sql`
  - `db/migrations/sqlite/20260521_000073_add_perf_phase2_indexes.sql`
- Cobertura:
  - mismos indices de rendimiento propuestos para `notifications`, `crm_interactions`, `tasks`, `core_notes`, `core_note_assignments`, `task_thread_messages`.
- Resultado operativo:
  - aplicacion una sola vez por tenant/base via `bin/migrate_core_and_modules.php`.
  - el script manual `db/sql/mysql/20260521_perf_phase2_indexes.sql` queda como fallback de operaciones.

Actualizacion 2026-05-21 - sincronizacion `.env` vs `.example` para migracion a produccion:
- Accion:
  - se agregaron solo claves faltantes (sin modificar valores ya existentes) en cada `.env` correspondiente.
- Archivos actualizados:
  - `.env` (+24 keys)
  - `docker/control_plane/.env` (+4 keys)
  - `docker/infra/.env` (+1 key)
  - `docker/tenant/.env.crm` (+16 keys)
  - `docker/w-server/.env` (+9 keys, archivo creado por ausencia)
- Archivo sin cambios:
  - `docker/.env.tools` (completo respecto a su `.example`)

Fix 2026-05-21 - `time_tracker_panel` cronómetro visual congelado:
- Síntoma:
  - al iniciar cronómetro, UI quedaba en `00:00:00` aunque al detener se guardaba duración correcta.
- Causa técnica probable:
  - dependencia de polling HTMX a `modules/time_tracker/public/live_counter.php` con fallo de refresco en runtime (ruta/cache/respuesta), mientras backend sí calculaba duración.
- Corrección aplicada:
  - `modules/time_tracker/views/panel.php` cambia contador en vivo a cálculo cliente-side (JS) usando `start_ts` renderizado por servidor.
  - se elimina dependencia de `hx-get every 1s` para el contador.
- Resultado:
  - el tiempo visible avanza en UI de forma continua y coherente con el guardado final al detener.

Fecha: 2026-05-21
Area(s): CORE, MODULOS, UI_LAYOUT, DASHBOARDS
Impacto funcional:
- Se publica runtime reusable de charts (`CRMCharts` + Apex local) para vistas core y modulares en shell staff.
- Se habilitan charts en paneles de dashboard/clientes/prospectos/tickets sin acoplar logica por vista.
- Se estabiliza la convivencia charts + layout editable (plantillas, drag/drop, columnas) evitando reflow inestable durante edicion.
- El editor de layout pasa a aceptar dos contratos de plantilla: `breakpoints` y formato plano (`columns/order/spans`).
Contratos afectados:
- Contrato UI de charts declarativos:
  - `data-crm-chart=\"apex\"`
  - `data-chart-config=\"<json>\"`
- Regla contractual: no incluir funciones serializadas en JSON (ej. `formatter`); solo datos.
Archivos clave:
- `admin.php`
- `assets/js/core-charts.js`
- `assets/vendor/apexcharts/apexcharts.min.js`
- `views/partials/layout_profile_editor.php`
- `views/dashboard.php`
- `views/partials/clientes/panel.php`
- `views/prospectos.php`
- `views/tickets.php`
- `PROMPTS/docs/CORE.md`
- `PROMPTS/docs/MODULOS.md`
- `PROMPTS/proyectotecnico.txt`
- `PROMPTS/bitacora_sesion.txt`
Siguiente paso recomendado:
- Ejecutar QA en staging aplicando plantillas multiples en `clientes` y `prospectos` y confirmar cero errores de consola con datos reales.

Fecha: 2026-05-22
Area(s): CORE, MODULOS, API, INFRA_DOCKER, SEGURIDAD
Impacto funcional:
- Se incorpora NEX Store como producto de plataforma independiente para catalogar plugins/themes y distribuirlos a CRMs.
- Se habilita flujo publisher->admin review->publicacion con metadata comercial y autoria visible.
- El CRM integra tienda remota en `modulos` con instalacion directa de paquetes firmados.
- La identidad de instancia CRM pasa a ser interna (`settings.crm_instance_id`) para reducir manipulacion via `.env`.
- El deploy de tenants puede registrar automaticamente la instancia en Store durante provisioning.
Contratos afectados:
- Router core:
  - `view=modulos&action=store_catalog`
  - `view=modulos&action=install_from_store`
- Store API:
  - `GET /api/v1/catalog`
  - `POST /api/v1/install-token`
  - `GET /api/v1/download`
  - `POST /api/v1/crm/register`
  - `POST /api/v1/crm/sso-token`
  - `GET /sso/login`
Archivos clave:
- `docker/deploy_store.py`
- `docker/store/docker-compose.yml`
- `docker/module_store/app.py`
- `docker/deployer_local.py`
- `src/Marketplace/StoreClient.php`
- `src/Marketplace/Identity.php`
- `views/modulos.php`
- `actions/modulos/store_catalog.php`
- `actions/modulos/install_from_store.php`
- `router.php`
Siguiente paso recomendado:
- completar licenciamiento para modulos de pago (compra en Store + autorizacion de descarga en CRM por cuenta/licencia).


---
- Fecha: 2026-05-22
- Area(s): Core UI / Notas / Datos / Contratos internos
- Impacto funcional:
  - Se incorpora stack global local en `admin.php` para edición rica reusable sin CDN (Editor.js + Tagify).
  - `Notas` migra su modal principal de contenido a editor por bloques con payload estructurado.
  - Se mantiene compatibilidad legacy mediante guardado dual (`content_json` + `content`).
- Contratos afectados:
  - Sin cambios en `/api/v1/*`.
  - Interno HTMX (mismas rutas):
    - `POST router.php?view=notas&action=create`
    - `POST router.php?view=notas&action=update`
  - Payload ampliado con `content_json` opcional.
- Archivos clave:
  - `admin.php`
  - `assets/js/core-rich-editor.js`
  - `assets/js/core-tagify.js`
  - `assets/vendor/editorjs/*`
  - `assets/vendor/tagify/*`
  - `views/notas.php`
  - `actions/notas/create.php`
  - `actions/notas/update.php`
  - `actions/notas/_note_utils.php`
  - `db/migrations/mysql/20260522_000074_add_core_notes_content_json.sql`
  - `db/migrations/sqlite/20260522_000074_add_core_notes_content_json.sql`
- Siguiente paso recomendado:
  - extender el mismo patrón (`content_json` + wrapper global) al resto de formularios core candidatos y retirar progresivamente inputs rígidos legacy.

---
- Fecha: 2026-05-23
- Area(s): Core UI / Arquitectura / Gobernanza técnica
- Impacto funcional:
  - `Editor.js` y `Tagify` quedan institucionalizados como stack fundamental del core para edición rica y selectores avanzados.
  - Se fija política de consumo por wrappers globales (`CoreRichEditor`, `CoreTagify`) y assets locales (sin CDN).
- Contratos afectados:
  - Sin cambios en API pública ni rutas REST.
  - Estándar interno de implementación UI para vistas core y módulos externos en shell staff.
- Archivos clave:
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/proyectotecnico.txt`
  - `PROMPTS/changelog_impacto.txt`
  - `PROMPTS/bitacora_sesion.txt`
- Siguiente paso recomendado:
  - iniciar migración incremental en `views/tareas.php` replicando patrón aplicado en `views/notas.php`.

---
- Fecha: 2026-05-24
- Area(s): CORE, DATOS, RUTAS, SEGURIDAD, UI
- Impacto funcional:
  - Se activa `Ideas` como modulo core de tableros visuales con Excalidraw local (offline) y editor fullscreen.
  - Se habilita gestion de metadatos del tablero con descripcion enriquecida y asignacion de miembros editores con Tagify.
  - Se refuerza la autorizacion: admins pueden editar/eliminar tableros de terceros; miembros asignados editan segun politica del tablero.
  - Se incorpora comparticion externa de solo lectura por token revocable para enviar a clientes/leads.
- Contratos afectados:
  - Interno HTMX:
    - `GET router.php?view=whiteboards`
    - `GET router.php?view=whiteboards&modo=editor&id={id}`
    - `POST router.php?view=whiteboards&action=save`
    - `POST router.php?view=whiteboards&action=update_meta`
    - `POST router.php?view=whiteboards&action=delete`
    - `POST router.php?view=whiteboards&action=clone`
    - `POST router.php?view=whiteboards&action=share_create`
    - `POST router.php?view=whiteboards&action=share_revoke`
    - `GET router.php?view=whiteboards&action=libraries&ajax=1`
  - Publico readonly:
    - `GET public_whiteboard.php?t={token}`
- Archivos clave:
  - `views/whiteboards.php`
  - `router.php`
  - `public_whiteboard.php`
  - `assets/js/src/whiteboards-excalidraw.jsx`
  - `assets/js/core-tagify.js`
  - `db/migrations/mysql/20260523_000075_add_core_whiteboards.sql`
  - `db/migrations/sqlite/20260523_000075_add_core_whiteboards.sql`
  - `db/migrations/mysql/20260523_000076_whiteboards_participants_and_meta_json.sql`
  - `db/migrations/sqlite/20260523_000076_whiteboards_participants_and_meta_json.sql`
  - `db/migrations/mysql/20260523_000077_whiteboards_group_permissions.sql`
  - `db/migrations/sqlite/20260523_000077_whiteboards_group_permissions.sql`
  - `db/migrations/mysql/20260523_000078_whiteboards_public_links.sql`
  - `db/migrations/sqlite/20260523_000078_whiteboards_public_links.sql`
- Siguiente paso recomendado:
  - ejecutar migraciones pendientes en entornos activos y validar flujo completo de comparticion readonly con usuario externo.

- Fecha: 2026-05-25
- Area(s): CORE, UI, DATOS, RUTAS, AUTOMATION, CALENDARIO
- Impacto funcional:
  - Se consolida el escalado del core con stack local reusable: `Editor.js`, `Tagify`, `GridStack`, `Excalidraw`, `Drawflow`, `Tabulator`.
  - `Intranet` queda operativa como tablero de noticias tipo tiles con layout persistente.
  - `Pizarra` queda operativa como lienzo visual colaborativo offline con permisos por miembros y enlace publico readonly.
  - `Automatizaciones` prioriza builder visual (n8n-like) compilando al motor actual de triggers.
  - `Calendario` incorpora sincronizacion externa por feed ICS tokenizado (Google/Outlook/Apple).
  - Nace `Gestion > Propuestas y presupuestos` con editor de lineas, preview, PDF, email SMTP y flujo propuesta->presupuesto.
  - Se incorporan descuentos por linea y global en documentos comerciales.
- Contratos afectados:
  - Internos `router.php` para `view=intranet`, `view=whiteboards`, `view=calendario(action=ics/*)`, `view=proposals`, `view=configuracion_triggers`.
  - Sin cambios en API REST publica `/api/v1/*`.
- Fecha: 2026-06-02
- Area(s): API REST / Seguridad / Tickets / Docker tenants
- Impacto funcional:
  - `POST /api/v1/tickets` incorpora Honeycomb server-side para formularios externos:
    - campos trampa configurables,
    - timing minimo opcional,
    - deteccion de patrones SQLi/XSS en payload completo.
  - El endpoint mantiene compatibilidad con integraciones legacy sin campos honeycomb, pero las nuevas landings deben enviarlos.
  - Se mejora parsing de entrada para soportar JSON y formularios `FormData`/`x-www-form-urlencoded`.
- Contratos afectados:
  - `POST /api/v1/tickets`: campos opcionales recomendados `crm_hp` y `crm_form_started_at`.
  - Variables `.env`: `API_TICKETS_HONEYCOMB_ENABLED`, `API_TICKETS_HONEYCOMB_MIN_SECONDS`, `API_TICKETS_HONEYCOMB_FIELDS`.
- Archivos clave:
  - `src/Security/HoneycombGuard.php`
  - `api/resources/TicketsResource.php`
  - `api/openapi.json`
  - `docker/tenant/.env.crm.example`
  - `docker/tenant/.env.override`
  - `PROMPTS/docs/API.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
  - `PROMPTS/estrategias/api_formularios_nexgestion_tenant.txt`
- Siguiente paso recomendado:
  - desplegar update de tenants, rotar API key de formularios si estuvo expuesta y actualizar includes/proxies de landings para enviar campos honeycomb.

- Archivos clave:
  - `PROMPTS/proyectotecnico.txt`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/docs/API.md`
  - `PROMPTS/docs/DATOS_MIGRACIONES.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
  - `PROMPTS/modulos.txt`
  - `PROMPTS/bitacora_sesion.txt`
- Siguiente paso recomendado:
  - cerrar QA E2E de automatizaciones visuales y propuestas/presupuestos antes de nuevo despliegue masivo de tenants.

- Fecha: 2026-05-25
- Area(s): Modulos externos / Documentacion / Contratos UI
- Impacto funcional:
  - Se publica guia externa oficial para desarrollo de modulos sin acceso al core.
  - Se documenta contrato de consumo del stack UI del core desde modulos externos.
  - Se separa documentacion externa (modules/*) de documentacion interna de arquitectura (PROMPTS/docs/*).
- Contratos afectados:
  - Runtime modular por `router.php?view=<view_id>` y `router.php?view=<view_id>&action=<action_id>` (sin `module=<slug>`).
  - Reglas de inicializacion HTMX-safe para JS de modulos.
  - Catalogo oficial de stack reusable: EditorJS, Tagify, FullCalendar, Excalidraw, ApexCharts, Tailwind, List.js, Alpine.js, Leaflet, Gridstack.js, Rete.js, core-qr, Tabulator.
- Archivos clave:
  - `modules/README.md`
  - `modules/EXTERNAL_DEV_GUIDE.md`
  - `modules/STACK_CORE_UI.md`
  - `modules/EXAMPLES/README.md`
  - `PROMPTS/docs/MODULOS.md`
- Siguiente paso recomendado:
  - validar con un modulo externo piloto que pueda montarse usando solo esta guia sin tocar core.

- Fecha: 2026-05-25
- Area(s): Core / Spotlight / Busqueda global
- Impacto funcional:
  - Spotlight deja de limitarse a clientes/leads y amplía búsqueda transversal a tareas, notas, calendario y tickets.
  - Se centraliza consulta de entidades de Spotlight en `SearchService` para reducir SQL duplicado en vista.
  - Se mantiene contrato de navegación existente (`router.php?view=spotlight&action=search`) sin cambios externos.
- Contratos afectados:
  - Sin cambios en rutas externas; mejora de cobertura funcional de resultados en vista Spotlight.
- Archivos clave:
  - `views/spotlight.php`
  - `src/Search/SearchService.php`
- Siguiente paso recomendado:
  - añadir búsqueda por contenido JSON (`core_notes.content_json`) y ranking por recencia/peso de entidad en una segunda iteración.

- Fecha: 2026-05-25
- Area(s): Core / UI / Navegación
- Impacto funcional:
  - Se implementa Sidebar compacto estilo ClickUp como alternativa al Sidebar Legacy.
  - Se añade selector de estilo de Sidebar en el Perfil de Usuario.
  - Se unifican acciones de módulos secundarios y montajes externos bajo el menú 'Más' del sidebar compacto.
- Contratos afectados:
  - admin.php ajusta el layout renderizando vistas condicionales de sidebar según perfil de usuario.
  - user_settings expandido para aceptar 'sidebar_style'.
- Archivos clave:
  - views/sidebar_clickup.php
  - admin.php
  - views/perfil.php
  - actions/usuarios/save_setting.php
- Siguiente paso recomendado:
  - verificar comportamiento de flyouts en pantallas táctiles y ajustar overflow-y de submenús largos.

- Fecha: 2026-05-29
- Area(s): CORE, UI, DATOS, RUTAS
- Impacto funcional:
  - Se consolida la capa `core-pines` para componentes UI reutilizables.
  - Se estandariza hover card de entidades (`client|prospect|user`) en vistas core de clientes, prospectos, tareas, notas y tickets.
  - El rating global de entidad deja de ser local y pasa a persistencia central en DB con propagacion a hover cards y fichas 360.
  - Sidebar ClickUp migra sus flyouts a navmenu visual unificado para reducir divergencia de estilos.
- Contratos afectados:
  - `GET router.php?view=hover_card&entity_type={client|prospect|user}&entity_id={id}`
  - `POST router.php?view=hover_card&action=save_rating`
- Archivos clave:
  - `assets/js/core-pines.js`
  - `assets/css/core-pines.css`
  - `views/partials/hover_card_entity.php`
  - `router.php`
  - `views/sidebar_clickup.php`
  - `views/partials/clientes/detalle.php`
  - `views/prospectos.php`
  - `db/migrations/mysql/20260528_000083_add_core_entity_ratings.sql`
  - `db/migrations/sqlite/20260528_000083_add_core_entity_ratings.sql`
- Siguiente paso recomendado:
  - cerrar barrido de adopcion `data-hover-card` en superficies restantes y validar QA visual de overlays/flyouts con datos reales.

- Fecha: 2026-05-29
- Area(s): MODULOS, CORE-PAYMENTS, UX SPA, GEO
- Impacto funcional:
  - `store_builder` se convierte en storefront operativo:
    - plantilla comercial inicial mejorada,
    - espejo editor/publico (misma base de plantilla),
    - navegacion SPA con Alpine (categorias sin recarga),
    - modal de producto + carrito lateral + checkout inline,
    - checkout real conectado a Payments Core (orden + checkout provider),
    - retorno de pago con estados `success/cancel` y UX inline.
  - `work_reports` consolida planificador diario geoespacial:
    - mapa Leaflet con context menu,
    - destinos con icono/color por punto,
    - QR de ruta y destino,
    - enlace directo a crear parte desde cada destino.
- Contratos afectados:
  - Publico:
    - `GET router.php?public_alias=tienda`
    - `GET router.php?public_alias=tienda&cat=<slug>`
    - `POST router.php?public_alias=tienda` (`intent=checkout`)
  - Interno modulo:
    - `router.php?view=work_reports_planner`
    - `router.php?view=work_reports_planner&action=*`
- Archivos clave:
  - `modules/store_builder/public/store.php`
  - `modules/store_builder/views/editor.php`
  - `modules/store_builder/lib/default_template.php`
  - `modules/store_builder/views/catalog.php`
  - `modules/store_builder/README.md`
  - `modules/work_reports/views/planner.php`
  - `modules/work_reports/actions/*route*`
  - `modules/work_reports/README.md`
  - `PROMPTS/docs/MODULOS.md`
  - `PROMPTS/docs/CORE.md`
- Siguiente paso recomendado:
  - ejecutar QA de pagos por proveedor real (Stripe/Redsys/PayPal) y añadir persistencia de pedidos storefront en modulo.

- Fecha: 2026-06-02
- Area(s): MODULOS, SAT, UX SPA, DATOS
- Impacto funcional:
  - `work_reports` deja preparado un arranque real para SAT:
    - instalacion siembra 5 plantillas base,
    - alta de parte permite elegir plantilla activa,
    - las plantillas soportan placeholders, ayudas y bloques opcionales condicionados por checks.
  - Los partes SAT y soporte pueden preguntar de forma opcional por:
    - horas extra,
    - compra de material/equipo por tecnico,
    - consumo de repuestos/consumibles,
    - desplazamiento ampliado o segunda visita segun plantilla.
- Contratos afectados:
  - `work_report_templates.structure_json` amplia su schema interno con `key`, `placeholder`, `help`, `depends_on`.
  - `router.php?view=work_reports_create` admite seleccion operativa de plantilla via `template_id`.
- Archivos clave:
  - `modules/work_reports/lib/template_fields.php`
  - `modules/work_reports/views/admin_templates.php`
  - `modules/work_reports/views/create.php`
  - `modules/work_reports/views/list.php`
  - `modules/work_reports/actions/save_template.php`
  - `modules/work_reports/db/install.mysql.sql`
  - `modules/work_reports/db/install.sqlite.sql`
- Siguiente paso recomendado:
  - ejecutar QA manual creando un parte con cada plantilla semilla y validar que los campos dependientes se muestran y ocultan correctamente.

- Fecha: 2026-06-04
- Area(s): MODULOS, INMOBILIARIA, GEO, UX STAFF, PORTAL PUBLICO
- Impacto funcional:
  - `real_estate` pasa de gestor basico de propiedades a iteracion 1 operativa para inmobiliaria:
    - cartera staff con patron core de tabla y filtros reales,
    - vista de mapa staff con Leaflet,
    - ficha ampliada con geolocalizacion, zona, agente y atributos comerciales,
    - portal publico con ficha individual por `slug`.
  - la tabla `mod_re_properties` amplía su schema con datos de territorio y operacion comercial.
  - la portada/ficha publica ya puede resolver URLs estables por inmueble sin abrir un endpoint publico nuevo.
- Contratos afectados:
  - `GET router.php?view=re_panel`
  - `GET router.php?view=re_form&id={id}`
  - `GET router.php?view=re_map`
  - `POST router.php?view=re_form&action=save_property`
  - `GET router.php?public_alias=inmuebles`
  - `GET router.php?public_alias=inmuebles&slug={slug}`
- Archivos clave:
  - `modules/real_estate/lib.php`
  - `modules/real_estate/manifest.json`
  - `modules/real_estate/views/panel.php`
  - `modules/real_estate/views/form.php`
  - `modules/real_estate/views/map.php`
  - `modules/real_estate/public/listing.php`
  - `modules/real_estate/actions/save.php`
  - `modules/real_estate/db/install.mysql.sql`
  - `modules/real_estate/db/install.sqlite.sql`
- Siguiente paso recomendado:
  - ejecutar QA manual de alta/edicion con geolocalizacion, revisar portal publico por `slug` y abordar en la siguiente iteracion zonas objetivo dibujables + matching de demanda.

- Fecha: 2026-06-04
- Area(s): MODULOS, INMOBILIARIA, GEO
- Impacto funcional:
  - se corrige el guardado staff de `real_estate` alineando `save_property` con la vista `re_form` declarada en manifest.
  - el autocompletado de direcciones deja de consultar al proveedor directo desde navegador y pasa por action interna del modulo.
- Contratos afectados:
  - `POST router.php?view=re_form&action=save_property`
  - `GET router.php?view=re_form&action=search_address&ajax=1&q={texto}`
- Archivos clave:
  - `modules/real_estate/manifest.json`
  - `modules/real_estate/actions/search_address.php`
  - `modules/real_estate/views/form.php`
- Siguiente paso recomendado:
  - validar en navegador guardado de inmueble y seleccion de sugerencia de direccion con relleno de coordenadas.

- Fecha: 2026-06-04
- Area(s): MODULOS, INMOBILIARIA, PORTAL, GEO
- Impacto funcional:
  - se corrige la navegacion publica por `slug` en `real_estate`; los enlaces `Portal` y `Ver ficha` dejan de componer URLs invalidas sobre `router.php?public_alias=...`.
  - el portal publico deja de usar enlaces relativos a ficha que podian resolverse dentro del contexto admin y ahora fuerza URL publica canonica.
  - los mapas de `re_map`, `re_form` y ficha publica esperan carga efectiva de Leaflet antes de inicializar y fuerzan iconos explicitos para evitar el `404` de `marker-shadow.png`.
- Contratos afectados:
  - `GET /router.php?public_alias=inmuebles&slug={slug}`
  - enlaces staff `Portal` en `re_panel`, `re_map`, `re_form`
- Archivos clave:
  - `modules/real_estate/views/map.php`
  - `modules/real_estate/views/form.php`
  - `modules/real_estate/views/panel.php`
  - `modules/real_estate/public/listing.php`
- Siguiente paso recomendado:
  - validar en navegador mapa staff, detalle publico y enlaces relacionados/publicos por slug desde varias rutas de entrada.

- Fecha: 2026-06-04
- Area(s): MODULOS, INMOBILIARIA, UX, STAFF
- Impacto funcional:
  - la ficha staff `re_form` gana una capa visual de mayor jerarquia con hero contextual, metricas rapidas y tarjetas mas fuertes sin alterar el flujo de guardado.
  - los selects clave del modulo inmobiliario pasan a usar `CoreSelect`/`Virtual Select` en ficha, cartera y mapa para mejorar seleccion, busqueda y consistencia.
  - `re_panel` y `re_map` reciben cabeceras hero y filtros visualmente alineados con la ficha para que el modulo tenga una identidad interna coherente.
- Contratos afectados:
  - montaje cliente `window.CoreSelect.mount(document)` en vistas `re_form`, `re_panel`, `re_map`
- Archivos clave:
  - `modules/real_estate/views/form.php`
  - `modules/real_estate/views/panel.php`
  - `modules/real_estate/views/map.php`
- Siguiente paso recomendado:
  - QA visual/funcional de `CoreSelect` en ficha y filtros, y decidir si la siguiente iteracion incorpora campos tipo tags/extras con `Tagify`.

- Fecha: 2026-06-04
- Area(s): MODULOS, INMOBILIARIA, PORTAL, UX
- Impacto funcional:
  - el portal publico `real_estate` deja de ser un catalogo visual basico y pasa a una interfaz editorial con hero, metricas, destacadas, cards reforzadas y ficha detalle publica mas orientada a conversion.
  - se mantienen los contratos existentes de listado y detalle por `slug`, por lo que no cambia la navegacion publica ya corregida.
- Contratos afectados:
  - `GET /router.php?public_alias=inmuebles`
  - `GET /router.php?public_alias=inmuebles&slug={slug}`
- Archivos clave:
  - `modules/real_estate/public/listing.php`
- Siguiente paso recomendado:
  - validar en navegador responsive real de listado y detalle, y decidir si la siguiente iteracion incorpora CTA reales configurables, WhatsApp y formulario conectado a leads del CRM.

- Fecha: 2026-06-04
- Area(s): CORE, MEDIA, MODULOS, INMOBILIARIA
- Impacto funcional:
  - el shell staff incorpora `FilePond` autoalojado como primitive oficial para subida masiva de imagenes mediante `CoreFilePond`.
  - el contrato base funciona sobre formularios `multipart/form-data` existentes, sin exigir endpoint async nuevo.
  - `real_estate` adopta esa primitive en la galeria del inmueble y endurece validacion backend de fotos por MIME, tamano y verificacion real de imagen.
- Contratos afectados:
  - `input[type="file"][data-core-filepond]`
  - carga global en `admin.php` de:
    - `assets/vendor/filepond/*`
    - `assets/js/core-filepond.js`
    - `assets/css/core-filepond.css`
  - `POST router.php?view=re_form&action=upload_image`
- Archivos clave:
  - `admin.php`
  - `assets/js/core-filepond.js`
  - `assets/css/core-filepond.css`
  - `modules/real_estate/views/form.php`
  - `modules/real_estate/actions/upload_image.php`
- Siguiente paso recomendado:
  - validar en navegador subida multiple con `CoreFilePond` y reutilizar el mismo contrato en futuras galerias o formularios con fotos operativas.

- Fecha: 2026-06-07
- Area(s): MODULOS, ERP, LOGISTICA, DATOS
- Impacto funcional:
  - la familia `erp_logistica_*` deja de estar completamente en placeholder y arranca una primera iteracion operativa sobre tres modulos base.
  - `erp_logistica_catalogo` ya permite crear y listar productos reales.
  - `erp_logistica_ventas` ya permite crear pedidos minimos enlazados a `clients` y `erp_products`.
  - `erp_logistica_almacenes` ya permite crear almacenes y aplicar ajustes manuales de stock.
- Contratos afectados:
  - `GET /router.php?view=erp_log_cat_productos`
  - `POST /router.php?view=erp_log_cat_productos&action=erp_logistica_catalogo_save_product`
  - `GET /router.php?view=erp_log_ventas_pedidos`
  - `POST /router.php?view=erp_log_ventas_pedidos&action=erp_logistica_ventas_save_order`
  - `GET /router.php?view=erp_log_alm_stock`
  - `POST /router.php?view=erp_log_alm_stock&action=erp_logistica_almacenes_save_stock`
- Archivos clave:
  - `modules/erp_logistica_catalogo/lib.php`
  - `modules/erp_logistica_catalogo/views/productos.php`
  - `modules/erp_logistica_catalogo/actions/save_product.php`
  - `modules/erp_logistica_ventas/lib.php`
  - `modules/erp_logistica_ventas/views/pedidos.php`
  - `modules/erp_logistica_ventas/actions/save_order.php`
  - `modules/erp_logistica_almacenes/lib.php`
  - `modules/erp_logistica_almacenes/views/stock.php`
  - `modules/erp_logistica_almacenes/actions/save_stock.php`
- Siguiente paso recomendado:
  - QA funcional real creando producto, pedido y ajuste de stock.
  - despues, iteracion 2 con multilinia de pedido, reservas de stock y expedicion desde ventas hacia `envios`.

- Fecha: 2026-06-07
- Area(s): CONFIGURACION, MODULOS, UX, HTMX
- Impacto funcional:
  - se corrige la gestion inline de módulos dentro de `admin.php?view=configuracion&section=configuracion_modulos`.
  - activar, desactivar, instalar, desinstalar, paginar o cambiar subpestaña deja de colisionar con la `section` del shell de configuración.
  - la URL del admin queda sincronizada en modo SPA con estado real de la vista (`modules_section`, filtros y paginación), evitando pérdida de contexto en swaps posteriores.
- Contratos afectados:
  - `admin.php?view=configuracion&section=configuracion_modulos&modules_section={catalogo|rutas|tienda}`
  - render parcial HTMX en `#config-seccion`
- Archivos clave:
  - `views/modulos.php`
- Siguiente paso recomendado:
  - validar inline en navegador: filtrar, paginar y después instalar/activar/desinstalar un módulo sin perder estado ni provocar recarga dura del shell.

- Fecha: 2026-06-07
- Area(s): SIDEBAR, CLICKUP, ERP, UX
- Impacto funcional:
  - se corrige el comportamiento del sidebar clickup con nodos agrupadores custom del ERP (`erp_catalogo`, `erp_ventas`, `erp_almacenes`, etc.) definidos en `sidebar_menu_overrides_v1`.
  - los grupos placeholder con `url="#"` y vistas hijas dejan de renderizarse como tiles navegables en `Más`.
  - sus vistas hijas reales se promocionan al grid de `Más`, evitando `hx-get` inválidos y corrigiendo tanto la clasificación visual como el bug de doble shell/panel al abrir módulos ERP.
- Contratos afectados:
  - navegación clickup en `views/sidebar_clickup.php`
  - tratamiento de nodos custom agrupadores sin vista propia
- Archivos clave:
  - `views/sidebar_clickup.php`
- Siguiente paso recomendado:
  - validar en navegador que los ERP aparecen en `Más` como apps reales y que al abrirlos no se duplica sidebar/topbar ni hay salto al panel.

- Fecha: 2026-06-07
- Area(s): ERP, LOGISTICA, ENVIOS, POS
- Impacto funcional:
  - `erp_logistica_envios` deja de ser placeholder y pasa a operar expediciones reales desde pedidos del ERP.
  - crear una expedicion ya:
    - consume un pedido listo,
    - exige almacen,
    - valida stock disponible,
    - descuenta cantidades,
    - genera trazabilidad y actualiza estado del pedido.
  - `erp_logistica_envios` añade tambien registro de garantias enlazado a pedido/expedicion.
  - `erp_logistica_pos` deja de ser placeholder y crea ventas rapidas sobre `erp_sales_orders`, sin base paralela.
- Contratos afectados:
  - `router.php?view=erp_log_env_procesar&action=erp_logistica_envios_save_shipment`
  - `router.php?view=erp_log_env_garantias&action=erp_logistica_envios_save_warranty`
  - `router.php?view=erp_log_pos_tpv&action=erp_logistica_pos_create_sale`
  - `router.php?view=erp_log_pos_kiosko&action=erp_logistica_pos_create_sale_kiosko`
- Archivos clave:
  - `modules/erp_logistica_envios/lib.php`
  - `modules/erp_logistica_envios/views/*.php`
  - `modules/erp_logistica_envios/actions/*.php`
  - `modules/erp_logistica_pos/lib.php`
  - `modules/erp_logistica_pos/views/*.php`
  - `modules/erp_logistica_pos/actions/create_sale.php`
  - `modules/erp_logistica_ventas/lib.php`
  - `modules/erp_logistica_almacenes/lib.php`
- Siguiente paso recomendado:
  - QA real creando:
    - producto,
    - stock en almacen,
    - pedido confirmado,
    - expedicion,
    - y venta TPV/kiosko;
  - despues, iteracion 3 con multilinia, reservas reales y devolucion con reposicion.

- Iteracion 2026-06-07 en familia `erp_logistica_*`:
  - se estandarizan las vistas staff principales al contrato core de tabla.
  - vistas afectadas:
    - `modules/erp_logistica_catalogo/views/productos.php`
    - `modules/erp_logistica_ventas/views/pedidos.php`
    - `modules/erp_logistica_almacenes/views/stock.php`
    - `modules/erp_logistica_envios/views/procesar.php`
    - `modules/erp_logistica_envios/views/garantias.php`
    - `modules/erp_logistica_pos/views/tpv.php`
    - `modules/erp_logistica_pos/views/kiosko.php`
  - cambio de patron:
    - la entrada por defecto pasa a ser `lista-first`;
    - las altas ya no ocupan la vista base;
    - se abren inline con `open_create` via HTMX.
  - contrato aplicado:
    - toolbar unificada a la derecha;
    - panel real de filtros;
    - panel real de columnas;
    - card blanca reservada a tabla/listado;
    - footer fuera de la card con resumen y selector `por pagina`.
  - rutas de estado UX usadas:
    - `admin.php?view=erp_log_cat_productos&open_create=product`
    - `admin.php?view=erp_log_ventas_pedidos&open_create=order`
    - `admin.php?view=erp_log_alm_stock&open_create=warehouse|adjustment`
    - `admin.php?view=erp_log_env_procesar&open_create=shipment`
    - `admin.php?view=erp_log_env_garantias&open_create=warranty`
    - `admin.php?view=erp_log_pos_tpv&open_create=sale`
    - `admin.php?view=erp_log_pos_kiosko&open_create=kiosko`
  - objetivo de producto:
    - reducir ruido visual en ERP,
    - concentrar atencion en cartera/operacion,
    - y dejar las acciones de alta como CTA contextuales.

- Iteracion 2026-06-07 en `erp_logistica_catalogo` (maestros conectados):
  - `Categorias`, `Marcas` y `Tipos` dejan el estado placeholder.
  - las tres vistas adoptan el patron `tabla primero + alta inline` ya usado en el resto del ERP.
  - se añade la entidad compartida `erp_product_types` con semillas iniciales:
    - `simple`
    - `service`
    - `pack`
  - `Productos` deja de depender de un listado hardcodeado de tipos y consume el maestro real.
  - acciones nuevas:
    - `POST /router.php?view=erp_log_cat_categorias&action=erp_logistica_catalogo_save_category`
    - `POST /router.php?view=erp_log_cat_marcas&action=erp_logistica_catalogo_save_brand`
    - `POST /router.php?view=erp_log_cat_tipos&action=erp_logistica_catalogo_save_type`
  - rutas UX de alta inline:
    - `admin.php?view=erp_log_cat_categorias&open_create=category`
    - `admin.php?view=erp_log_cat_marcas&open_create=brand`
    - `admin.php?view=erp_log_cat_tipos&open_create=type`

- Iteracion 2026-06-07 en `erp_logistica_catalogo` (atributos, etiquetas y precios):
  - `Atributos`, `Etiquetas` y `Gestion Precios` dejan el estado placeholder.
  - se incorporan nuevas entidades compartidas:
    - `erp_product_attributes`
    - `erp_product_tags`
    - `erp_product_prices`
  - `Atributos` queda preparado como diccionario funcional con:
    - `input_type`
    - `scope`
  - `Etiquetas` queda como taxonomia transversal del catalogo.
  - `Gestion Precios` se conecta a `erp_products`:
    - muestra el PVP base del producto,
    - y permite crear tarifas adicionales por producto (`precio extra`, tramo o canal).
  - acciones nuevas:
    - `POST /router.php?view=erp_log_cat_atributos&action=erp_logistica_catalogo_save_attribute`
    - `POST /router.php?view=erp_log_cat_etiquetas&action=erp_logistica_catalogo_save_tag`
    - `POST /router.php?view=erp_log_cat_precios&action=erp_logistica_catalogo_save_price`
  - rutas UX de alta inline:
    - `admin.php?view=erp_log_cat_atributos&open_create=attribute`
    - `admin.php?view=erp_log_cat_etiquetas&open_create=tag`
    - `admin.php?view=erp_log_cat_precios&open_create=price`

- Iteracion 2026-06-07 en `erp_logistica_catalogo` (packs conectados):
  - `Packs` deja el estado placeholder.
  - se incorporan nuevas entidades:
    - `erp_product_packs`
    - `erp_product_pack_items`
  - regla arquitectonica aplicada:
    - un pack no es un catalogo paralelo;
    - es un `erp_product` de tipo `pack` con composicion explicita.
  - el alta inline de pack:
    - crea el producto maestro,
    - registra cabecera de pack,
    - y persiste sus componentes en la misma transaccion.
  - accion nueva:
    - `POST /router.php?view=erp_log_cat_packs&action=erp_logistica_catalogo_save_pack`
  - ruta UX de alta inline:
    - `admin.php?view=erp_log_cat_packs&open_create=pack`

- Iteracion 2026-06-07 en `erp_logistica_almacenes` (operativa de flujo):
  - `Movimientos`, `Entradas`, `Salidas` y `Transferencias` dejan el estado placeholder.
  - las cuatro vistas adoptan el patron `tabla primero + alta inline`.
  - ampliacion de datos:
    - `erp_stock_transfers`
  - helpers nuevos:
    - consulta unificada de movimientos,
    - consulta de transferencias,
    - `entry`,
    - `exit`,
    - `transfer`.
  - reglas operativas aplicadas:
    - `Entradas` suma stock real.
    - `Salidas` valida saldo suficiente antes de restar.
    - `Transferencias` generan:
      - cabecera propia,
      - movimiento `transfer_out`,
      - movimiento `transfer_in`.
  - acciones nuevas:
    - `POST /router.php?view=erp_log_alm_entradas&action=erp_logistica_almacenes_save_entry`
    - `POST /router.php?view=erp_log_alm_salidas&action=erp_logistica_almacenes_save_exit`
    - `POST /router.php?view=erp_log_alm_transferencias&action=erp_logistica_almacenes_save_transfer`

- Iteracion 2026-06-07 en `erp_logistica_almacenes` (inventario interno):
  - `Inventario`, `Ubicaciones` y `Reubicaciones` dejan el estado placeholder.
  - entidades nuevas:
    - `erp_warehouse_locations`
    - `erp_stock_relocations`
  - reglas aplicadas:
    - `Inventario` registra conteo fisico y genera ajuste real sobre stock.
    - `Ubicaciones` modela mapa interno por almacen.
    - `Reubicaciones` registra movimientos entre ubicaciones del mismo almacen sin duplicar el saldo global.
  - acciones nuevas:
    - `POST /router.php?view=erp_log_alm_inventario&action=erp_logistica_almacenes_save_inventory`
    - `POST /router.php?view=erp_log_alm_ubicaciones&action=erp_logistica_almacenes_save_location`
    - `POST /router.php?view=erp_log_alm_reubicaciones&action=erp_logistica_almacenes_save_relocation`

- Iteracion 2026-06-07 en `erp_logistica_ventas` (devoluciones + fidelizacion):
  - `Devoluciones` y `Fidelizacion` dejan el estado placeholder.
  - nuevas entidades:
    - `erp_sales_returns`
    - `erp_sales_return_lines`
    - `erp_customer_loyalty_accounts`
    - `erp_customer_loyalty_movements`
  - interconexion aplicada:
    - `Devoluciones` se alimenta de `erp_sales_orders` y usa `erp_warehouses` como almacen de retorno.
    - si una devolucion nace como `received` o `resolved`, reinyecta stock via `movement_type='return_in'`.
    - `Fidelizacion` mantiene saldo por cliente sobre el mismo universo CRM y ERP, con ajustes inline y timeline de movimientos.
  - acciones nuevas:
    - `POST /router.php?view=erp_log_ventas_devoluciones&action=erp_logistica_ventas_save_return`
    - `POST /router.php?view=erp_log_ventas_fidelizacion&action=erp_logistica_ventas_save_loyalty`

- Iteracion 2026-06-07 en `erp_logistica_ventas` (multilinea + reservas):
  - `Pedidos de Venta` pasa de una sola linea a pedido multilinea en alta inline.
  - ampliacion de schema:
    - `erp_sales_orders.warehouse_id`
    - `erp_sales_order_lines.reserved_quantity`
    - `erp_sales_order_lines.shipped_quantity`
    - `erp_sales_order_lines.returned_quantity`
    - `erp_sales_order_reservations`
  - reglas aplicadas:
    - pedidos `confirmed/prepared` pueden reservar stock en un almacen concreto.
    - la disponibilidad real pasa a ser `saldo fisico - reservas activas`.
    - `Devoluciones` ya selecciona linea concreta del pedido, no solo cabecera.
    - `Envios` respeta reservas activas y consume la reserva del pedido al expedir.

- Iteracion 2026-06-07 en `erp_logistica_pos` + `erp_logistica_envios/trazabilidad`:
  - `TPV` y `Kiosko` pasan a crear ventas multilinea sobre el mismo motor de pedidos.
  - ambas vistas exigen almacen para que la venta confirmada quede ya conectada con disponibilidad real y reservas.
  - `Trazabilidad` se alinea al contrato de tabla del ERP:
    - toolbar,
    - filtros,
    - columnas,
    - footer,
    - paginacion cliente.

- Iteracion 2026-06-07 en `erp_logistica_ventas` (fidelizacion automatica):
  - la fidelizacion deja de depender solo de ajustes manuales.
  - reglas nuevas:
    - un pedido creado ya en estado `confirmed/prepared/shipped/delivered` genera `purchase_bonus` automatico.
    - una devolucion creada ya en estado `received/resolved` genera `return_penalty` automatico.
  - criterio actual:
    - 1 punto por cada 10 EUR de base económica redondeado a la baja.
  - se evita duplicidad de movimientos automáticos por `order_id` y `return_id`.

- Iteracion 2026-06-07 en `erp_logistica_envios` (expedicion parcial):
  - `Procesar Envios` deja de bloquear un pedido tras la primera expedicion.
  - `erp_shipments.order_id` deja de ser unico en schema nuevo y en migracion runtime.
  - la alta inline de expedicion ahora carga contexto de pedido y expide cantidades por linea.
  - las reservas se consumen por linea via `erp_sales_consume_reservation_for_line(...)`.
  - `Envios` solo descuenta stock y suma `shipped_quantity` por la cantidad realmente expedida.
  - los pedidos con lineas pendientes siguen apareciendo en cola hasta completar salida.

- Iteracion 2026-06-08 en `erp_logistica_ventas` (ficha de pedido):
  - `Pedidos de Venta` gana una ficha inline abierta desde la tabla (`open_detail=order&order_id=...`).
  - se añade accion nueva:
    - `POST /router.php?view=erp_log_ventas_pedidos&action=erp_logistica_ventas_update_order`
  - la ficha muestra:
    - lineas con pedidas/reservadas/expedidas/pendientes/devueltas,
    - expediciones del pedido,
    - devoluciones del pedido.
  - gestion protegida:
    - no permite cambiar almacén si el pedido tiene reservas activas,
    - no permite cambiar almacén si ya hay expediciones registradas,
    - no permite marcar `delivered` si quedan unidades pendientes.

- Iteracion 2026-06-08 en `erp_logistica_envios` (ficha de expedicion):
  - `Trazabilidad` incorpora `Ver ficha` por expedicion.
  - se añade accion nueva:
    - `POST /router.php?view=erp_log_env_trazabilidad&action=erp_logistica_envios_update_shipment`
  - la ficha muestra:
    - lineas expedidas,
    - pedido origen,
    - garantias asociadas.
  - gestion inline:
    - permite actualizar `status`, `carrier`, `tracking_code` y `notes`,
    - sincroniza `shipped_at` / `delivered_at`,
    - ajusta el estado del pedido origen segun el estado logistico guardado.

- Iteracion 2026-06-08 en `erp_logistica_ventas` (ficha de devolucion):
  - `Devoluciones` incorpora `Ver ficha` por registro.
  - se añade accion nueva:
    - `POST /router.php?view=erp_log_ventas_devoluciones&action=erp_logistica_ventas_update_return`
  - la ficha muestra:
    - lineas devueltas,
    - pedido origen,
    - expediciones relacionadas del pedido.
  - gestion inline segura:
    - permite actualizar `status`, `reason_code`, `warehouse_id` y `notes`,
    - si pasa de `requested` a `received/resolved`, registra la reentrada de stock y dispara fidelización automática si aún no estaba aplicada,
    - bloquea reabrir devoluciones `rejected` o revertir devoluciones con stock ya reingresado.

- Iteracion 2026-06-08 en Familia `erp_logistica_*` (dashboard transversal):
  - se crea `erp_log_dashboard` dentro de `erp_logistica_ventas` como punto de entrada unico del conglomerado ERP.
  - se añade mount de sidebar dedicado para abrir el dashboard dentro del shell HTMX.
  - el dashboard agrega datos de:
    - `erp_products`,
    - `erp_warehouses`,
    - `erp_stock_balances`,
    - `erp_sales_order_reservations`,
    - `erp_sales_orders`,
    - `erp_shipments`,
    - `erp_sales_returns`,
    - `erp_warranty_cases`.
  - la vista expone:
    - KPIs globales,
    - tendencia de 7 dias,
    - presion por almacen,
    - top productos,
    - foco operativo,
    - actividad reciente con CTA a fichas inline.
  - se corrige ademas el helper del dashboard para que las alertas de reservas antiguas apunten al `order_id` real y no a un enlace roto.

- Iteracion 2026-06-08 en Familia `erp_logistica_*` (control de integridad):
  - se añade la accion:
    - `POST /router.php?view=erp_log_dashboard&action=erp_logistica_ventas_run_integrity_audit`
  - el dashboard incorpora bloque de salud transaccional e incidencias operativas.
  - se crean helpers nuevos para recalcular y sincronizar:
    - `reserved_quantity` por linea,
    - `shipped_quantity` por linea,
    - `returned_quantity` por linea.
  - el control manual aplica correcciones conservadoras:
    - libera reservas activas en pedidos cancelados o totalmente expedidos,
    - avanza a `shipped` pedidos `confirmed/prepared` ya totalmente expedidos.
  - el snapshot de integridad detecta:
    - metricas derivadas desalineadas,
    - cantidades incompatibles,
    - pedidos `delivered` con pendiente,
    - reservas envejecidas,
    - expediciones con hitos de fecha incompletos.

- Iteracion 2026-06-08 en Familia `erp_logistica_*` (stock ubicado + picking):
  - `erp_logistica_almacenes/lib.php` incorpora:
    - `erp_location_stock_balances`,
    - helpers de saldo por ubicación,
    - `putaway` desde stock sin ubicar,
    - consumo de stock por ubicación para picking.
  - `erp_logistica_almacenes/views/ubicaciones.php` se rehace:
    - alta inline de ubicación,
    - alta inline de `Ubicar stock`,
    - tabla de ubicaciones,
    - tabla de stock ya asignado a ubicación.
  - `erp_logistica_almacenes/actions/save_entry.php` acepta `location_id` opcional para recibir y ubicar en un solo paso.
  - se añade `modules/erp_logistica_almacenes/actions/save_putaway.php` y la acción `erp_logistica_almacenes_save_putaway`.
  - `erp_logistica_almacenes/actions/save_relocation.php` pasa a transacción para proteger saldo origen/destino.
  - `erp_logistica_envios/lib.php` amplía `erp_shipment_lines` con `source_location_id`.
  - `Procesar envíos` ya permite elegir origen de picking por línea y consumir stock desde esa ubicación.
  - `Trazabilidad` muestra la ubicación origen utilizada en cada línea expedida.

- Fix 2026-06-08 en `ERP Dashboard`:
  - corregido `erp_sales_fetch_erp_dashboard_data()` para ramificar por dialecto antes de ejecutar consultas;
  - el `500` en `router.php?view=erp_log_dashboard` venía de lanzar SQL SQLite (`DATE('now')`, `datetime('now', '-6 day')`, `julianday()`) sobre MariaDB.

- Cambio 2026-06-08 en ciclo de vida de módulos:
  - `src/Modulos/GestorModulos.php` deja de fallar duro cuando un módulo externo requiere dependencias no instaladas;
  - `instalarModulo()` ahora resuelve e instala en cascada las dependencias obligatorias en orden topológico, y reactiva dependencias ya instaladas pero deshabilitadas si la instalación se hace con `enable=true`;
  - `desinstalarModulo()` ahora desinstala también dependencias obligatorias que queden huérfanas tras quitar el módulo objetivo, sin tocar dependencias compartidas por otros módulos instalados.

- Fix 2026-06-08 en `ERP Dashboard` visual:
  - `modules/erp_logistica_ventas/views/dashboard.php` se rehace para usar el layout editable del core con `layout_profile_editor` y widgets `data-layout-item`, alineado con `dashboard` y vistas tipo `clientes`;
  - corregida además una rotura visual donde la configuración del layout quedaba fuera de PHP y se imprimía como texto plano dentro de la vista.

- Fix 2026-06-09 en desinstalación en cascada de módulos:
  - `src/Modulos/GestorModulos.php` corrige `resolverPlanDesinstalacion()` para que la cascada no solo baje a dependencias huérfanas, sino que también absorba primero los módulos hijos instalados que dependan del módulo objetivo;
  - el orden de desinstalación pasa a resolverse por prioridad de dependientes, de modo que se desinstalen antes los módulos que cuelgan de otros y después sus dependencias;
  - esto aplica de forma global a cualquier módulo externo con `depends_on`, incluida la familia `erp_*`.

- Fix 2026-06-09 en activación/desactivación en cascada:
  - `src/Modulos/GestorModulos.php` deja de bloquear `desactivar` con el mensaje clásico de dependencias activas y pasa a resolver un plan de desactivación en cascada;
  - al desactivar un módulo externo, se desactivan primero sus módulos hijos activos y, si procede, dependencias que queden sin consumidores activos;
  - al activar un módulo ya instalado, el gestor reintenta activar también dependencias instaladas pero actualmente deshabilitadas, manteniendo el bloqueo solo cuando falte una dependencia obligatoria no instalada.

- Fix 2026-06-09 en SPA de `Configuración > Módulos`:
  - `admin.php` deja de disparar el refresco global de `#main-content` tras mutaciones HTMX exitosas que se ejecutan dentro de `#config-seccion`;
  - las peticiones `view=configuracion_modulos` quedan excluidas explícitamente de `crmRequestMainContentRefresh()`;
  - con ello instalar, activar, desactivar y desinstalar módulos conserva filtros, paginación y subvista activa sin hard refresh del shell.

- Mejora 2026-06-10 en responsive móvil de `Calendario`:
  - `views/calendario_fullcalendar.php` añade contención `min-w-0`, card del calendario con `overflow-hidden` y host FullCalendar sin desbordes laterales;
  - los modales de evento, preview y sincronización pasan a comportamiento fullscreen/sheet en móvil manteniendo layout de escritorio en `sm+`;
  - FullCalendar adopta configuración responsive en runtime: `listWeek` por defecto en móvil, toolbar compacta, botones más pequeños y reajuste automático al cambiar de ancho.

- Mejora 2026-06-10 en responsive móvil de `Clientes`:
  - `views/partials/clientes/lista.php` endurece la contención horizontal del listado y reduce la anchura mínima de tabla para móviles estrechos manteniendo scroll controlado;
  - la barra de acciones/filtros del listado deja de depender de anchos fijos y sus controles pasan a poder ocupar `w-full` en móvil;
  - los modales oficiales de invitación, etiquetas, reset de clave portal, ficha rápida y alta/edición de cliente pasan a fullscreen/sheet en móvil, conservando tamaño de escritorio en `sm+`.

- Mejora 2026-06-10 en responsive móvil de `Prospectos`:
  - `views/prospectos.php` adapta la toolbar del listado para que filtros, orden, columnas y reset no fuercen anchos de escritorio en móvil;
  - la tabla principal reduce su `min-width` base y la card del grid gana contención horizontal explícita para no desbordar toda la pantalla;
  - los modales de etiquetas, actividad rápida, rutas de seguimiento, alta/edición y representante rápido pasan a fullscreen/sheet en móvil, manteniendo su tamaño de escritorio a partir de `sm`.

- Mejora 2026-06-10 en responsive móvil de `Tickets`:
  - `views/tickets.php` adapta los controles principales del grid para que orden, filtros, columnas, reset y KPIs no dependan de ancho de escritorio;
  - la tabla oficial de tickets gana `min-w` controlado y su contenedor explicita `min-w-0` para evitar desbordes de toda la vista en pantallas estrechas;
  - los modales de etiquetas y perfil de remitente pasan a comportamiento fullscreen/sheet en móvil, manteniendo formato de escritorio a partir de `sm`.

- Mejora 2026-06-10 en responsive móvil de `tickets_view` y `Usuarios`:
  - `views/tickets_view.php` mejora la contención de la ficha de ticket en móvil: cabecera, bloques de mensajes, panel IA y CTA de respuesta ya no se comprimen ni fuerzan layouts de escritorio;
  - `views/usuarios.php` adapta toolbar, tabla y modales oficiales para móvil, incluyendo alta/edición, invitación y perfil, ahora con comportamiento fullscreen/sheet en pantallas estrechas;
  - con esto el barrido responsive del core cubre ya calendario, clientes, prospectos, tickets, detalle de ticket y usuarios.

- Mejora 2026-06-10 en responsive móvil de `Dashboard` y `Whiteboards`:
  - `views/dashboard.php` refuerza la contención `min-w-0` en layout y widgets, y hace más razonables en móvil las rejillas internas y tablas embebidas dentro de cards;
  - `views/whiteboards.php` adapta la toolbar principal, encapsula la tabla con scroll horizontal controlado y convierte el modal de metadatos en panel fullscreen/sheet en móvil;
  - esto extiende la estrategia responsive del core desde listados y modales hacia dashboards y vistas mixtas con widgets.

[2026-06-10] Responsive core: Notas y Tareas endurecidas para movil. Toolbar flexible, tablas con scroll horizontal controlado y modales principales convertidos a sheet/fullscreen movil en views/notas.php y views/tareas.php.

[2026-06-10] Responsive core: Configuracion y Modulos endurecidos para movil. Rail admin con mejor contencion, panel de contenido con min-w-0, filtros/formularios modulares apilables y tablas con scroll horizontal controlado en views/configuracion.php y views/modulos.php.

[2026-06-10] Core mobile navigation: el sidebar legacy ahora expone accesos visibles a Mi perfil, Configuracion y Modulos (segun permisos) en views/sidebar_menu.php, evitando depender de menus secundarios no descubribles en movil.

[2026-06-10] Fix core responsive desktop: se introduce en admin.php una capa CSS propia (`crm-mobile-fill`, `crm-mobile-row`) para desacoplar los ajustes responsive del shell de variantes `sm:*` no fiables en este build. Se corrigen whiteboards, clientes, prospectos, tickets, notas, tareas, modulos, usuarios y tickets_view para recuperar la composicion desktop de toolbars, acciones y barras de tabla sin perder el apilado movil.

[2026-06-10] Core visual: `views/intranet.php` y `assets/css/intranet.css` se alinean con el lenguaje oficial del CRM. La vista ya usa `module_hero`, separa acciones primarias de exploracion, y normaliza hero, barra de filtros y botones al mismo sistema de color, tipografia y bordes del core en lugar de mantener una cabecera paralela con CTAs y selects fuera de linea.

[2026-06-10] Core visual: segunda pasada en `Intranet`. Se añaden KPIs editoriales cortos, se afinan cards/tile grid, paginacion y densidad tipografica en `assets/css/intranet.css`, y `saveLayout` pasa a declaracion hoisted en `views/intranet.php` para evitar referencias frágiles durante la inicializacion del grid.

[2026-06-10] Core visual: `Intranet` adopta patrón de filtros plegados como `Tareas`. El panel editorial deja de cargarse abierto por defecto; `views/intranet.php` añade toolbar compacta con selector de layout y toggle de filtros, y el bloque de exploración se despliega solo bajo demanda para reducir carga visual inicial.

[2026-06-10] Core visual: tercera pasada de `Intranet` para alinearlo con el estándar `tabla-first` del CRM. `views/intranet.php` compacta la cabecera editorial en un bloque `copy + toolbar`, migra el panel de filtros al partial oficial `core_table_filters_panel.php` y elimina la gran columna vacía de escritorio. `assets/css/intranet.css` abandona la rejilla 2 columnas del head y pasa a una composición compacta y homogénea con `Tareas`.

[2026-06-10] Fix core cache-busting: `admin.php` deja de cargar `assets/css/intranet.css` con versión fija `?v=4` y pasa a resolverla por `filemtime`, evitando discrepancias de estilo entre `F5` y `Ctrl+F5` cuando el navegador conservaba una versión antigua del CSS.

[2026-06-11] Core IA utilitaria: `ai-util-btn` deja de vivir solo en `assets/css/intranet.css` y pasa a primitive global en `assets/css/core-pines.css`, con comportamiento mobile-safe (`crm-mobile-fill`) para formularios y editores del core. Se ajustan las instancias visibles en `clientes/detalle`, `prospectos`, `notas`, `mensajes`, `propuestas_presupuestos` e `intranet`.

[2026-06-12] Ciclo de vida modular: barrido preventivo sobre módulos externos con `depends_on` para asegurar desinstalación limpia. Se corrigen `uninstall.sql` incompletos en `fichador`, `taller_reparaciones`, `proveedores` SQLite y `sistema_seguimientos` MySQL/SQLite, añadiendo drops de tablas creadas pero no eliminadas (`time_clock_audit_log`, bloque de compras a proveedor en taller, etiquetas/tipos de documento en proveedores y tablas avanzadas GPC como campañas, scoring, webhooks, import batches, productos, contactos y snapshots). Validación automática final: no quedan módulos con `depends_on` cuyos `install.sql` creen tablas que sus `uninstall.sql` no borren.

[2026-06-14] Core IA utilitaria: se amplía el patrón del botón `ai-util-btn` a `Tareas` y `Calendario`. `views/tareas.php` añade IA para redactar/mejorar la descripción de tarea y para reformular mensajes rápidos del hilo interno. `views/calendario_fullcalendar.php` añade IA para redactar la descripción/agenda del evento usando título, tipo, canal, ubicación y contenido actual como contexto. Ambos reutilizan `router.php?view=ai_utilitaria&action=run`, conservan feedback estándar del core y mantienen compatibilidad móvil con `crm-mobile-fill`.

[2026-06-14] Areas: ERP Logistica, CRM clientes/prospectos
Impacto funcional:
- `erp_logistica_ventas` ya se engancha en las fichas oficiales de `Clientes` y `Prospectos` mediante hooks `client.profile.panels` y `prospect.profile.panels`.
- En `Clientes` aparece una pestaña nueva `ERP Logistica` con resumen operativo: pedidos, expediciones activas, devoluciones abiertas, puntos de fidelizacion y ultimos movimientos comerciales.
- En `Prospectos` el hook muestra contexto ERP del cliente convertido si existe `converted_client_id`; si no existe, informa que todavia no hay operativa ERP vinculada.
Contratos afectados:
- Nuevo uso de mounts en `erp_logistica_ventas`:
  - `client.profile.panels`
  - `prospect.profile.panels`
Archivos clave:
- `modules/erp_logistica_ventas/lib.php`
- `modules/erp_logistica_ventas/manifest.json`
- `modules/erp_logistica_ventas/mounts/client_panel.php`
- `modules/erp_logistica_ventas/mounts/prospect_panel.php`
Siguiente paso recomendado:
- Añadir CTA filtrados desde esos hooks hacia `Pedidos`, `Devoluciones` y `Fidelizacion` por cliente concreto, para que el salto al ERP sea aun mas contextual.

[2026-06-14] Areas: ERP Logistica, CRM clientes/prospectos
Impacto funcional:
- Las vistas `Pedidos`, `Devoluciones` y `Fidelizacion` del ERP aceptan ya `client_id` por query y filtran server-side el contexto del cliente actual.
- Los hooks ERP de la ficha de cliente enlazan ahora directamente a esas vistas ya filtradas, y las altas inline preseleccionan el cliente cuando corresponde.
Contratos afectados:
- Nuevo contexto soportado:
  - `admin.php?view=erp_log_ventas_pedidos&client_id={id}`
  - `admin.php?view=erp_log_ventas_devoluciones&client_id={id}`
  - `admin.php?view=erp_log_ventas_fidelizacion&client_id={id}`
Archivos clave:
- `modules/erp_logistica_ventas/views/pedidos.php`
- `modules/erp_logistica_ventas/views/devoluciones.php`
- `modules/erp_logistica_ventas/views/fidelizacion.php`
- `modules/erp_logistica_ventas/mounts/client_panel.php`
- `modules/erp_logistica_ventas/mounts/prospect_panel.php`
Siguiente paso recomendado:
- Extender el mismo patron contextual a `envios` para cerrar la navegacion ERP desde la ficha CRM sin filtros manuales.

[2026-06-14] Areas: ERP Logistica, CRM clientes/prospectos
Impacto funcional:
- Las vistas `Procesar envios` y `Trazabilidad` del ERP aceptan ya `client_id` por query y filtran server-side pedidos listos para expedicion y expediciones existentes al cliente actual.
- El hook `ERP Logistica` en la ficha de cliente anade acceso rapido contextual tambien a la capa logistica:
  - `admin.php?view=erp_log_env_procesar&client_id={id}`
  - `admin.php?view=erp_log_env_trazabilidad&client_id={id}`
- Si se intenta abrir un pedido o expedicion fuera del cliente contextual, la vista descarta ese detalle y mantiene el contexto consistente.
Contratos afectados:
- Nuevo contexto soportado:
  - `admin.php?view=erp_log_env_procesar&client_id={id}`
  - `admin.php?view=erp_log_env_trazabilidad&client_id={id}`
Archivos clave:
- `modules/erp_logistica_envios/lib.php`
- `modules/erp_logistica_envios/views/procesar.php`
- `modules/erp_logistica_envios/views/trazabilidad.php`
- `modules/erp_logistica_ventas/mounts/client_panel.php`
Siguiente paso recomendado:
- Extender el mismo patron contextual a `garantias` o a un timeline operativo unificado por cliente si se quiere cerrar la capa postventa desde CRM.

[2026-06-14] Areas: ERP Logistica, CRM clientes/prospectos
Impacto funcional:
- `Garantias` del ERP acepta ya `client_id` por query y filtra server-side pedidos, expediciones y casos de postventa del cliente actual.
- El hook `ERP Logistica` de la ficha de cliente anade tambien acceso directo a:
  - `admin.php?view=erp_log_env_garantias&client_id={id}`
- El alta inline de garantia reutiliza el mismo contexto: solo ofrece pedidos y expediciones del cliente activo cuando la vista entra filtrada.
Contratos afectados:
- Nuevo contexto soportado:
  - `admin.php?view=erp_log_env_garantias&client_id={id}`
Archivos clave:
- `modules/erp_logistica_envios/views/garantias.php`
- `modules/erp_logistica_ventas/mounts/client_panel.php`
Siguiente paso recomendado:
- Si se quiere cerrar la experiencia 360 del ERP en CRM, el siguiente bloque natural es un timeline unificado por cliente con pedidos, expediciones, devoluciones y garantias.

[2026-06-15] Areas: ERP Logistica, Core visual
Impacto funcional:
- La familia `erp_logistica_*` deja de abrir las altas inline con grids excesivamente anchos y visualmente descompensados en escritorio.
- Se crea una primitive comun de formularios ERP en `assets/css/core-pines.css`:
  - `.erp-inline-form-shell`
  - `.erp-inline-form-grid`
  - `.erp-inline-form-span-2`
  - `.erp-inline-form-full`
  - `.erp-inline-line-items`
  - `.erp-inline-line-row`
- Esa primitive ya queda aplicada a los formularios de entrada mas usados:
  - `TPV`
  - `Kiosko`
  - `Pedidos`
  - `Devoluciones`
  - `Procesar envios`
  - `Garantias`
  - `Stock`
  - `Productos`
  - `Precios`
- El resultado es un patron consistente: maximo dos columnas utiles, lineas de producto compactas `producto + cantidad`, notas a ancho completo y menos huecos muertos entre bloques relacionados.
Contratos afectados:
- `assets/css/core-pines.css` pasa a contener primitives visuales reutilizables para formularios inline ERP.
- `admin.php` sube el versionado de `core-pines.css` para invalidar cache y propagar el nuevo layout.
Archivos clave:
- `assets/css/core-pines.css`
- `admin.php`
- `modules/erp_logistica_pos/views/tpv.php`
- `modules/erp_logistica_pos/views/kiosko.php`
- `modules/erp_logistica_ventas/views/pedidos.php`
- `modules/erp_logistica_ventas/views/devoluciones.php`
- `modules/erp_logistica_envios/views/procesar.php`
- `modules/erp_logistica_envios/views/garantias.php`
- `modules/erp_logistica_almacenes/views/stock.php`
- `modules/erp_logistica_catalogo/views/productos.php`
- `modules/erp_logistica_catalogo/views/precios.php`
Siguiente paso recomendado:
- Extender la misma primitive a las altas inline secundarias de la familia ERP (`entradas`, `salidas`, `transferencias`, `inventario`, `packs`, etc.) para cerrar la coherencia visual completa.

[2026-06-16] Areas: ERP Logistica, Core visual
Impacto funcional:
- La misma primitive de formularios ERP ya cubre también las altas inline secundarias, con lo que la familia deja de mezclar formularios compactos y formularios abiertos en grids de cuatro columnas.
- Quedan alineadas visualmente las vistas de:
  - `Entradas`
  - `Salidas`
  - `Transferencias`
  - `Inventario`
  - `Ubicaciones`
  - `Packs`
- El patrón se consolida en toda la familia:
  - dos columnas útiles máximo en desktop
  - campos largos con `span 2`
  - notas a ancho completo
  - componentes/líneas en filas compactas
Archivos clave:
- `modules/erp_logistica_almacenes/views/entradas.php`
- `modules/erp_logistica_almacenes/views/salidas.php`
- `modules/erp_logistica_almacenes/views/transferencias.php`
- `modules/erp_logistica_almacenes/views/inventario.php`
- `modules/erp_logistica_almacenes/views/ubicaciones.php`
- `modules/erp_logistica_catalogo/views/packs.php`
Siguiente paso recomendado:
- Si se quiere rematar la madurez visual del ERP, el siguiente bloque natural es una pasada de consistencia sobre toolbars/filtros menores y estados vacíos, ya sin tocar la estructura principal de altas.

[2026-06-16] Areas: Modulos externos, Hospitality / Alojamiento
Impacto funcional:
- Nace el nuevo modulo externo `hospitality_ops` como mini PMS para alojamientos pequenos y multi-sitio.
- La primera base operativa ya cubre:
  - propiedades/sedes,
  - unidades/habitaciones,
  - estancias manuales,
  - calendario/planner base,
  - llegadas y salidas,
  - bloqueos operativos.
- Se deja preparado el contrato para evolucionar luego hacia:
  - limpieza,
  - cobros,
  - documentos,
  - accesos/domotica (`TTLock`),
  - integraciones con canales.
Contratos afectados:
- Nuevas vistas internas:
  - `router.php?view=hospitality_ops_dashboard`
  - `router.php?view=hospitality_ops_estancias`
  - `router.php?view=hospitality_ops_calendario`
  - `router.php?view=hospitality_ops_llegadas_salidas`
  - `router.php?view=hospitality_ops_habitaciones`
  - `router.php?view=hospitality_ops_bloqueos`
- Nuevas acciones internas:
  - `create_property`
  - `update_property`
  - `create_unit`
  - `update_unit`
  - `create_reservation`
  - `update_reservation`
  - `cancel_reservation`
  - `create_block`
  - `update_block`
  - `calendar_feed`
  - `reservation_payload`
Archivos clave:
- `modules/hospitality_ops/manifest.json`
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/db/install.mysql.sql`
- `modules/hospitality_ops/db/install.sqlite.sql`
- `modules/hospitality_ops/views/dashboard.php`
- `modules/hospitality_ops/views/estancias.php`
- `modules/hospitality_ops/views/calendario.php`
- `modules/hospitality_ops/views/llegadas_salidas.php`
- `modules/hospitality_ops/views/habitaciones.php`
- `modules/hospitality_ops/views/bloqueos.php`
Siguiente paso recomendado:
- Completar la segunda iteracion del modulo con formularios de edicion reales, planner FullCalendar y primera capa de limpieza/accesos.

[2026-06-16] Areas: Modulos externos, Hospitality / UX staff
Impacto funcional:
- `hospitality_ops` deja de ser solo scaffold y gana una segunda pasada operativa:
  - formularios bajo demanda con `open_create` y `open_edit`,
  - edicion real de propiedades, unidades, estancias y bloqueos,
  - filtros base en estancias, habitaciones y bloqueos,
  - calendario staff ya migrado a FullCalendar sobre el feed del modulo.
- El planner visual deja de ser una tabla estática y pasa a una vista navegable:
  - reservas en verde,
  - bloqueos en ámbar,
  - click en evento abre la edición contextual correspondiente.
Contratos afectados:
- Nuevos patrones internos soportados por las vistas del modulo:
  - `admin.php?view=hospitality_ops_estancias&open_create=stay`
  - `admin.php?view=hospitality_ops_estancias&open_edit={id}`
  - `admin.php?view=hospitality_ops_habitaciones&open_create=property|unit`
  - `admin.php?view=hospitality_ops_habitaciones&open_edit_property={id}`
  - `admin.php?view=hospitality_ops_habitaciones&open_edit_unit={id}`
  - `admin.php?view=hospitality_ops_bloqueos&open_create=block`
  - `admin.php?view=hospitality_ops_bloqueos&open_edit={id}`
Archivos clave:
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/views/calendario.php`
- `modules/hospitality_ops/views/estancias.php`
- `modules/hospitality_ops/views/habitaciones.php`
- `modules/hospitality_ops/views/bloqueos.php`
Siguiente paso recomendado:
- Tercera iteracion del modulo: limpieza operativa real, mejora del flujo de creacion contextual desde calendario y primera base de accesos/domotica.

[2026-06-16] Areas: Modulos externos, Hospitality / Operacion diaria
Impacto funcional:
- `hospitality_ops` incorpora ya una tercera pasada operativa:
  - alta contextual de estancia desde calendario con prefill de fechas,
  - nueva vista `Limpieza`,
  - transicion operativa de estado de limpieza sobre las unidades.
- La cola de limpieza se calcula sin tabla nueva:
  - unidades con `clean_status` pendiente/en proceso,
  - unidades con salida el mismo dia.
Contratos afectados:
- Nueva vista interna:
  - `router.php?view=hospitality_ops_limpieza`
- Nueva accion interna:
  - `POST router.php?view=hospitality_ops_limpieza&action=update_clean_status`
- Nuevas rutas contextuales de creacion:
  - `admin.php?view=hospitality_ops_estancias&open_create=stay&prefill_checkin={Y-m-d}&prefill_checkout={Y-m-d}`
Archivos clave:
- `modules/hospitality_ops/manifest.json`
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/views/calendario.php`
- `modules/hospitality_ops/views/estancias.php`
- `modules/hospitality_ops/views/limpieza.php`
- `modules/hospitality_ops/actions/update_clean_status.php`
Siguiente paso recomendado:
- Cuarta iteracion del modulo: prefill por unidad concreta desde planner mas rico, primera capa de check-in/check-out y base estructural de accesos/TTLock.

[2026-06-16 18:35 Europe/Paris] Core UX + cache de estilos: compactacion final de Intranet y versionado robusto de CSS transversal
Tipo: UI/UX + Core
Archivos:
- `views/intranet.php`
- `assets/css/intranet.css`
- `admin.php`
Detalle:
- Se recompacta la cabecera operativa de `Intranet` al patron corto del CRM, evitando la composicion de dos columnas que abria huecos laterales y desalineaba `Layout/Filtros`.
- Se mantiene el panel de filtros colapsable y la toolbar en flujo corto, mas cercano a `Tareas`.
- `core-pines.css` deja de cargarse con version fija y pasa a versionado por `filemtime`, igual que `intranet.css`, para evitar diferencias visuales entre `F5` y `Ctrl+F5` por cache de assets.
Impacto:
- Se estabiliza la renderizacion visual de `Intranet`.
- Se reduce el riesgo de inconsistencias de cache en cambios recientes de UI del core y formularios ERP.

[2026-06-16] Areas: Modulos externos, Hospitality / Operacion diaria + accesos base
Impacto funcional:
- `hospitality_ops` completa una cuarta pasada operativa:
  - `check-in` y `check-out` reales desde `Estancias` y `Llegadas y salidas`,
  - dashboard con foco mas cercano a operacion diaria,
  - expiracion local de credenciales al cerrar una estancia.
- La base de accesos queda creada sin acoplarla aun a proveedor externo:
  - `res_access_devices`,
  - `res_access_credentials`,
  - `res_access_logs`.
Contratos afectados:
- Nuevas acciones internas:
  - `POST router.php?view=hospitality_ops_estancias&action=complete_checkin`
  - `POST router.php?view=hospitality_ops_estancias&action=complete_checkout`
Archivos clave:
- `modules/hospitality_ops/manifest.json`
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/actions/complete_checkin.php`
- `modules/hospitality_ops/actions/complete_checkout.php`
- `modules/hospitality_ops/views/estancias.php`
- `modules/hospitality_ops/views/llegadas_salidas.php`
- `modules/hospitality_ops/views/dashboard.php`
- `modules/hospitality_ops/db/install.mysql.sql`
- `modules/hospitality_ops/db/install.sqlite.sql`
Siguiente paso recomendado:
- Quinta iteracion del modulo: vista `Accesos`, CRUD manual de dispositivos/credenciales y contrato listo para adaptador `TTLock`.

[2026-06-16] Areas: Modulos externos, Hospitality / Accesos staff
Impacto funcional:
- `hospitality_ops` completa una quinta pasada minima:
  - nueva vista `Accesos`,
  - alta/edicion manual de dispositivos por unidad,
  - alta manual de credenciales por estancia o unidad,
  - revocacion/expiracion desde staff,
  - bitacora tecnica reciente.
- La capa de accesos deja de ser solo estructura SQL y pasa a dominio operativo usable.
Contratos afectados:
- Nueva vista interna:
  - `router.php?view=hospitality_ops_accesos`
- Nuevas acciones internas:
  - `POST router.php?view=hospitality_ops_accesos&action=create_access_device`
  - `POST router.php?view=hospitality_ops_accesos&action=update_access_device`
  - `POST router.php?view=hospitality_ops_accesos&action=create_access_credential`
  - `POST router.php?view=hospitality_ops_accesos&action=revoke_access_credential`
Archivos clave:
- `modules/hospitality_ops/manifest.json`
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/views/accesos.php`
- `modules/hospitality_ops/actions/create_access_device.php`
- `modules/hospitality_ops/actions/update_access_device.php`
- `modules/hospitality_ops/actions/create_access_credential.php`
- `modules/hospitality_ops/actions/revoke_access_credential.php`
Siguiente paso recomendado:
- Sexta iteracion del modulo: adaptador `TTLock`, sincronizacion remota y auditoria tecnica por llamada API.

[2026-06-16] Areas: Modulos externos, Hospitality / TTLock
Impacto funcional:
- `hospitality_ops` completa una sexta pasada de integracion remota:
  - configuracion TTLock desde `Accesos`,
  - emision remota de PINes al crear credenciales TTLock,
  - revocacion remota al anular credenciales TTLock,
  - sync manual de registros del lock por dispositivo.
- El adaptador usa la API oficial de `TTLock` sin cambiar el modelo local del modulo.
Contratos afectados:
- Nuevas acciones internas:
  - `POST router.php?view=hospitality_ops_accesos&action=save_ttlock_settings`
  - `POST router.php?view=hospitality_ops_accesos&action=sync_ttlock_device`
- Contrato operativo extendido:
  - `create_access_credential` puede provisionar `keyboardPwd` remoto cuando el dispositivo es `ttlock`,
  - `revoke_access_credential` puede borrar `keyboardPwd` remoto cuando existe `external_credential_id`.
Archivos clave:
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/views/accesos.php`
- `modules/hospitality_ops/actions/save_ttlock_settings.php`
- `modules/hospitality_ops/actions/sync_ttlock_device.php`
- `modules/hospitality_ops/actions/create_access_credential.php`
- `modules/hospitality_ops/actions/revoke_access_credential.php`
Siguiente paso recomendado:
- Septima iteracion del modulo: descubrimiento/import de locks TTLock, auditoria remota mas rica y resincronizacion.

[2026-06-16] Areas: Modulos externos, Hospitality / Onboarding TTLock
Impacto funcional:
- `hospitality_ops` completa una septima pasada de onboarding de locks:
  - descubrimiento de locks TTLock,
  - sugerencia de unidad local por alias/nombre,
  - import o remapeo del lock a dispositivo local.
- El alta de dispositivos TTLock deja de depender solo de escribir `lockId` a mano.
Contratos afectados:
- Nueva accion interna:
  - `POST router.php?view=hospitality_ops_accesos&action=import_ttlock_lock`
- Nuevo contrato contextual:
  - `admin.php?view=hospitality_ops_accesos&show_ttlock_locks=1`
Archivos clave:
- `modules/hospitality_ops/views/accesos.php`
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/actions/import_ttlock_lock.php`
- `modules/hospitality_ops/manifest.json`
Siguiente paso recomendado:
- Octava iteracion del modulo: resincronizacion masiva, conciliacion de credenciales TTLock y auditoria operativa mas rica.

[2026-06-16] Areas: Modulos externos, Hospitality / Hotfix instalacion
Impacto funcional:
- `hospitality_ops` ya no deberia fallar al activarse en MySQL con `SQLSTATE[42S21]: Duplicate column name '2'`.
- Se corrige la SQL de seed de `res_unit_types` en `install.mysql.sql`.
Archivos clave:
- `modules/hospitality_ops/db/install.mysql.sql`

[2026-06-16] Areas: Modulos externos, Hospitality / Sync masiva TTLock
Impacto funcional:
- `hospitality_ops` completa una octava pasada TTLock:
  - sync masiva por dispositivos `ttlock`,
  - conciliacion de credenciales remotas por lock.
Contratos afectados:
- Nuevas acciones internas:
  - `POST router.php?view=hospitality_ops_accesos&action=sync_ttlock_devices_bulk`
  - `POST router.php?view=hospitality_ops_accesos&action=reconcile_ttlock_device`
Archivos clave:
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/views/accesos.php`
- `modules/hospitality_ops/actions/sync_ttlock_devices_bulk.php`
- `modules/hospitality_ops/actions/reconcile_ttlock_device.php`
Siguiente paso recomendado:
- Novena iteracion del modulo: auditoria operativa de aperturas/fallos y control de discrepancias local/remoto.

[2026-06-16] Areas: Modulos externos, Hospitality / Access journey
Impacto funcional:
- `hospitality_ops` completa una novena pasada orientada a comunicacion de acceso:
  - nueva vista `Comunicaciones`,
  - guia de acceso por unidad,
  - plantillas HTML/texto,
  - envio manual por reserva via SMTP.
- El modulo ya puede resolver acceso API o manual dentro del mismo mensaje.
Contratos afectados:
- Nueva vista interna:
  - `router.php?view=hospitality_ops_comunicaciones`
- Nuevas acciones internas:
  - `POST router.php?view=hospitality_ops_comunicaciones&action=save_access_guide`
  - `POST router.php?view=hospitality_ops_comunicaciones&action=save_message_template`
  - `POST router.php?view=hospitality_ops_comunicaciones&action=send_reservation_message`
Archivos clave:
- `modules/hospitality_ops/views/comunicaciones.php`
- `modules/hospitality_ops/actions/save_access_guide.php`
- `modules/hospitality_ops/actions/save_message_template.php`
- `modules/hospitality_ops/actions/send_reservation_message.php`
- `modules/hospitality_ops/lib.php`
Siguiente paso recomendado:
- Decima iteracion del modulo: automatizacion por evento (`booking_confirmed`, `pre_arrival_24h`, `checkin_ready`) y panel de preview richer.

[2026-06-16] Areas: Modulos externos, Hospitality / Automatizacion mensajes
Impacto funcional:
- `hospitality_ops` completa una decima pasada:
  - autoenvio en alta de reserva y check-in si existe plantilla,
  - procesado manual de `pre_arrival_24h`,
  - preview rica de mensajes antes de enviar.
Contratos afectados:
- Nuevas acciones internas:
  - `GET router.php?view=hospitality_ops_comunicaciones&action=preview_reservation_message`
  - `POST router.php?view=hospitality_ops_comunicaciones&action=process_message_automation`
Archivos clave:
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/actions/create_reservation.php`
- `modules/hospitality_ops/actions/complete_checkin.php`
- `modules/hospitality_ops/actions/preview_reservation_message.php`
- `modules/hospitality_ops/actions/process_message_automation.php`
- `modules/hospitality_ops/views/comunicaciones.php`
Siguiente paso recomendado:
- Undecima iteracion del modulo: cron real, auditoria de aperturas/fallos y deteccion de discrepancias local/remoto en panel operativo.

[2026-06-16] Areas: Modulos externos, Hospitality / Cron unificado
Impacto funcional:
- `hospitality_ops` ya usa el cron unificado del CRM en `bin/cron_entry.php`.
- El modulo puede procesar:
  - automatizacion de mensajes,
  - sync ligera TTLock opcional.
- Flags nuevas de entorno:
  - `HOSPITALITY_OPS_CRON_ENABLED=1`
  - `HOSPITALITY_OPS_MESSAGE_AUTOMATION_ENABLED=1`
  - `HOSPITALITY_OPS_TTLOCK_BULK_SYNC_ENABLED=0`
Contratos afectados:
- Nuevo contrato interno de ejecucion programada:
  - `hos_run_scheduled_jobs(PDO $pdo, ?string $now = null): array`
- Salida ampliada del cron:
  - `php bin/cron_entry.php` ahora incluye `hospitality_ops` en el JSON final.
Archivos clave:
- `bin/cron_entry.php`
- `modules/hospitality_ops/lib.php`
Siguiente paso recomendado:
- Duodecima iteracion del modulo: panel de auditoria remota con aperturas/fallos y discrepancias local/remoto visibles para staff.

[2026-06-16] Areas: Modulos externos, Hospitality / Auditoria TTLock
Impacto funcional:
- `hospitality_ops` completa una duodecima pasada sobre accesos:
  - auditoria TTLock visible desde `Accesos`,
  - comparativa local/remoto por dispositivo,
  - resumen de ultimo sync, ultima conciliacion y fallos recientes.
- El panel marca:
  - credenciales locales activas sin remoto,
  - credenciales remotas activas sin local,
  - credenciales locales activas sin `external_credential_id`,
  - conteo heuristico de registros remotos recibidos en el ultimo sync.
Archivos clave:
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/views/accesos.php`
Siguiente paso recomendado:
- Decimotercera iteracion del modulo: automatizar conciliacion correctiva o sugerencias operativas desde la propia auditoria.

[2026-06-16] Areas: Modulos externos, Hospitality / Remediacion TTLock
Impacto funcional:
- `hospitality_ops` completa una decimotercera pasada:
  - nueva accion guiada `repair_ttlock_device`,
  - la auditoria ya permite `Reparar`, `Sync` y `Conciliar` por dispositivo,
  - se muestran sugerencias operativas segun el tipo de descuadre detectado.
Contratos afectados:
- Nueva accion interna:
  - `POST router.php?view=hospitality_ops_accesos&action=repair_ttlock_device`
Archivos clave:
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/actions/repair_ttlock_device.php`
- `modules/hospitality_ops/actions/sync_ttlock_device.php`
- `modules/hospitality_ops/actions/reconcile_ttlock_device.php`
- `modules/hospitality_ops/views/accesos.php`
Siguiente paso recomendado:
- Decimocuarta iteracion del modulo: acciones correctivas mas finas sobre credenciales locales sin `external_credential_id` o revocaciones huérfanas.

[2026-06-16] Areas: Modulos externos, Hospitality / Reparacion fina credencial TTLock
Impacto funcional:
- `hospitality_ops` completa una decimocuarta pasada:
  - nueva accion `repair_ttlock_credential`,
  - las credenciales TTLock ya pueden vincularse o resincronizarse individualmente,
  - si una credencial activa referencia un `external_credential_id` inexistente en remoto, se marca localmente como `expired`.
Contratos afectados:
- Nueva accion interna:
  - `POST router.php?view=hospitality_ops_accesos&action=repair_ttlock_credential`
Archivos clave:
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/actions/repair_ttlock_credential.php`
- `modules/hospitality_ops/views/accesos.php`
Siguiente paso recomendado:
- Decimoquinta iteracion del modulo: trazabilidad de emails de acceso contra credencial concreta y disparo fino de reenvio cuando una reparacion cambie el PIN efectivo.

[2026-06-16] Areas: Modulos externos, Hospitality / Trazabilidad PIN y reenvio
Impacto funcional:
- `hospitality_ops` completa una decimoquinta pasada:
  - cada envio guarda snapshot del acceso enviado (`access_credential_id`, hash y ultimos 4 del PIN),
  - `Comunicaciones` detecta cuando el ultimo acceso enviado ha quedado desfasado respecto al PIN actual,
  - se puede reenviar una entrega concreta reutilizando su plantilla.
Contratos afectados:
- Nueva accion interna:
  - `POST router.php?view=hospitality_ops_comunicaciones&action=resend_message_delivery`
Archivos clave:
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/actions/resend_message_delivery.php`
- `modules/hospitality_ops/views/comunicaciones.php`
- `modules/hospitality_ops/db/install.mysql.sql`
- `modules/hospitality_ops/db/install.sqlite.sql`
Siguiente paso recomendado:
- Decimosexta iteracion del modulo: marcar/reintentar automaticamente `checkin_ready` o `pre_arrival` si una reparacion cambia el acceso a menos de X horas de la llegada.

[2026-06-16] Areas: Modulos externos, Hospitality / Autoaviso access_changed
Impacto funcional:
- `hospitality_ops` completa una decimosexta pasada:
  - una reparación de acceso puede disparar automáticamente `access_changed`,
  - el envío se limita a reservas abiertas con delivery desfasado y dentro del umbral configurado hacia la llegada, o ya en `checked_in`.
- Flags nuevas:
  - `HOSPITALITY_OPS_ACCESS_CHANGE_AUTOSEND_ENABLED=1`
  - `HOSPITALITY_OPS_ACCESS_CHANGE_AUTOSEND_HOURS=24`
Archivos clave:
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/actions/repair_ttlock_credential.php`
- `modules/hospitality_ops/actions/repair_ttlock_device.php`
Siguiente paso recomendado:
- Decimoséptima iteracion del modulo: registrar alerta visible en dashboard/llegadas cuando el acceso cambie pero no exista plantilla `access_changed` o el autoenvio quede fuera de umbral.

[2026-06-16] Areas: Modulos externos, Hospitality / Alertas visibles acceso cambiado
Impacto funcional:
- `hospitality_ops` completa una decimoséptima pasada:
  - `Dashboard` y `Llegadas y salidas` muestran alertas visibles cuando el acceso cambió pero sigue pendiente de comunicar,
  - la alerta cubre casos como:
    - plantilla `access_changed` ausente,
    - cambio fuera de umbral,
    - autoenvío desactivado.
- Desde las vistas operativas ya se puede reenviar acceso si existe un delivery reutilizable.
Archivos clave:
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/views/dashboard.php`
- `modules/hospitality_ops/views/llegadas_salidas.php`
Siguiente paso recomendado:
- Decimoctava iteracion del modulo: unificar estas alertas con una bandeja operativa propia o KPI drill-down filtrable por propiedad.

[2026-06-16] Areas: Modulos externos, Hospitality / Bandeja KPI por propiedad
Impacto funcional:
- `hospitality_ops` completa una decimoctava pasada:
  - `Operaciones` ya soporta filtro por propiedad y por motivo de alerta,
  - las incidencias de acceso cambiado se agrupan en KPIs/drill-down por propiedad.
Archivos clave:
- `modules/hospitality_ops/lib.php`
- `modules/hospitality_ops/views/dashboard.php`
Siguiente paso recomendado:
- Decimonovena iteracion del modulo: bandeja operativa específica con acciones masivas o SLA/antigüedad de incidencia.

[2026-06-23] Areas: Modulos externos, Escuela Natacion / Instalacion MySQL
Impacto funcional:
- `escuela_natacion` vuelve a poder instalarse en MariaDB/MySQL:
  - se corrige la sentencia final de `db/install.mysql.sql`, que estaba corrompida en UTF-16/NUL bytes al crear `mod_swim_sandbox_excedentes`,
  - desaparece el error `SQLSTATE[42000] / 1064` al activar el modulo.
- Se cierra tambien el ciclo de desinstalacion:
  - `db/uninstall.mysql.sql` ya elimina `mod_swim_sandbox_excedentes`, usada por el flujo de `cribado`.
Archivos clave:
- `modules/escuela_natacion/db/install.mysql.sql`
- `modules/escuela_natacion/db/uninstall.mysql.sql`
- `PROMPTS/docs/MODULOS.md`
Siguiente paso recomendado:
- Reintentar la instalacion del modulo en MariaDB y, si pasa, validar un ciclo completo install -> uninstall -> reinstall.

[2026-06-23] Areas: Core / Dashboard clickable y drill-down
Impacto funcional:
- `views/dashboard.php` deja de mostrar varias referencias operativas como texto plano y pasa a navegar con HTMX a superficies reales del CRM:
  - KPIs base de clientes, leads, usuarios, grupos y tareas,
  - leads recientes,
  - tareas próximas,
  - clientes por tipo,
  - carga por usuario,
  - embudo de conversión,
  - salud operativa (clientes monitorizados / salud baja),
  - atribución de conversión con CTA contextual por fuente.
- `views/tareas.php` incorpora un preset interno de entrada:
  - `dashboard_preset=overdue`
  - permite que el KPI `Tareas vencidas` abra un listado realmente vencido sin alterar el flujo normal de filtros manuales.
Archivos clave:
- `views/dashboard.php`
- `views/tareas.php`
- `PROMPTS/docs/RUTAS_CONTRATOS.md`
Siguiente paso recomendado:
- Probar en navegador el drill-down completo del dashboard y revisar si merece una tercera pasada para filtros más finos en atribución por origen real de prospecto.

[2026-06-23] Areas: Core UI / Tooltips dashboard
Impacto funcional:
- El core incorpora una primitive reusable de tooltip en `CorePines`:
  - runtime `openTooltip / closeTooltip / mountTooltips`,
  - trigger declarativo `data-core-pines-tooltip="1"`.
- `Dashboard` usa ya esa primitive con iconos de ayuda inline sobre KPIs y widgets principales para explicar métricas sin ensuciar la tarjeta con texto fijo.
- Hotfix posterior sobre el propio dashboard:
  - el trigger deja de renderizarse como `<button>` y pasa a `<span>`,
  - se evita HTML invalido dentro de cards KPI clicables,
  - el click del icono se intercepta en JS para abrir tooltip sin disparar la navegacion HTMX de la tarjeta contenedora.
Archivos clave:
- `assets/js/core-pines.js`
- `assets/css/core-pines.css`
- `views/dashboard.php`
- `PROMPTS/docs/CORE.md`
Siguiente paso recomendado:
- Validar en navegador hover/focus de tooltips del dashboard en desktop y accesibilidad básica con teclado.

[2026-06-23] Areas: API / Plan agentico CRM
Impacto funcional:
- Se consolida un plan tecnico especifico para habilitar acceso agentico completo al CRM sin depender de navegacion UI:
  - mapa de cobertura REST actual,
  - gaps por dominio,
  - decision de reutilizar `/api/v1` como plano machine-to-machine,
  - fases para cubrir clientes, prospectos, tareas, tickets, calendario, media y modulos.
- Se anade backlog ejecutable complementario:
  - epicas,
  - tareas por dominio,
  - hitos,
  - dependencias,
  - criterios de aceptacion.
- Queda explicitado que no conviene publicar `router.php?view=...&action=...` como pseudo-API estable y que la evolucion correcta pasa por servicios de dominio compartidos + OpenAPI.
Archivos clave:
- `PROMPTS/docs/API_AGENTES.md`
- `PROMPTS/docs/API_AGENTES_BACKLOG.md`
- `PROMPTS/docs/API.md`
Siguiente paso recomendado:
- Arrancar implementacion por `tickets`, `prospectos` y `clientes`, que ya quedan priorizados y troceados en backlog.

[2026-06-23] Areas: API / Tickets agenticos v1
Impacto funcional:
- Primera implementacion real del backlog agentico sobre `tickets`.
- Se crea servicio compartido `TicketService` para centralizar operaciones que antes vivian solo en `actions/tickets/*`:
  - reply,
  - close,
  - reopen,
  - assign/unassign tag,
  - upsert_contact,
  - delete,
  - detalle enriquecido con mensajes y tags.
- La UI staff de tickets reutiliza ya esa misma capa de servicio, evitando una segunda implementacion divergente.
- La API publica `/api/v1` gana endpoints operativos nuevos:
  - `DELETE /tickets/{id}`
  - `POST /tickets/{id}/reply`
  - `POST /tickets/{id}/close`
  - `POST /tickets/{id}/reopen`
  - `POST /tickets/{id}/tags`
  - `DELETE /tickets/{id}/tags/{tag_id}`
  - `PATCH /tickets/{id}/contact`
- `Capabilities` y la guia publica de API quedan alineadas con esos comandos nuevos.
Archivos clave:
- `src/Application/Service/TicketService.php`
- `api/resources/TicketsResource.php`
- `api/index.php`
- `api/resources/CapabilitiesResource.php`
- `api/openapi.json`
- `docs/api/README.md`
- `actions/tickets/reply.php`
- `actions/tickets/close.php`
- `actions/tickets/reopen.php`
- `actions/tickets/assign_tag.php`
- `actions/tickets/unassign_tag.php`
- `actions/tickets/upsert_contact.php`
- `actions/tickets/delete.php`
Siguiente paso recomendado:
- Validar flujo real end-to-end de tickets desde UI y abrir la siguiente epica agentica sobre `prospectos`.
[2026-06-23] Areas: API / Prospects agenticos v1
- Se expone operativa completa de prospectos en `/api/v1` reutilizando un servicio compartido en vez de lógica duplicada en acciones web.
- Nuevos endpoints: convertir prospecto, registrar interacciones, asignar/quitar etiquetas, mover followup y convertir interacción en tarea.
- `GET /api/v1/prospects/{id}` pasa a devolver detalle enriquecido con etiquetas e interacciones recientes, pensado para agentes y automatizaciones.

[2026-06-23] Areas: API / Clients agenticos v1
- Se extrae `ClientService` para unificar UI y REST en notas, interacciones, tags, staff, portal cliente e interacción->tarea.
- Nuevos endpoints operativos en `/api/v1/clients/{id}/...` para que un agente gestione cuentas sin navegar la ficha web.
- `GET /api/v1/clients/{id}` pasa a devolver detalle enriquecido con notas recientes, interacciones, tags, staff asignado y estado de portal.

[2026-06-23] Areas: API / Tasks agenticas avanzadas v1
- Se introduce `TaskService` para reutilizar desde UI y REST la lógica avanzada de subtareas, hilo, etiquetas, categorías y cambios granulares.
- Nuevos endpoints para subtasks, thread/messages, cambio de estado, cambio de vencimiento y alta de catálogos en `/api/v1/tasks/...`.
- La capa agentic ya puede operar trabajo estructurado sin depender del panel web para seguimiento fino.

[2026-06-23] Areas: API / Calendar write v1
- Se introduce `CalendarService` para exponer escritura sobre `core_calendar_events` sin depender de `router.php?view=calendario`.
- Nuevos endpoints REST para crear, editar, borrar, mover y redimensionar eventos propios del calendario, incluyendo participantes staff.
- La cobertura se limita a eventos core; fuentes externas del feed como booking siguen fuera del contrato write por ahora.

[2026-06-24] Areas: API / Capa agentica transversal
- `GET /api/v1/capabilities` se enriquece con dominios machine-readable, operaciones, features activas, headers soportados y límites efectivos.
- La REST añade `X-Correlation-Id`, `X-Agent-Name` e `Idempotency-Key` como contrato operativo para agentes externos.
- Se registra auditoría de requests API autenticadas en `core_audit_log` con `api_key_id`, `agent_name`, correlación, ruta y estado.
- Se soporta replay idempotente cacheado para escrituras `POST|PUT|PATCH|DELETE`, devolviendo `409` si la misma clave se reusa con payload distinto.

[2026-06-24] Areas: API / Booking integrado
- `booking` deja de depender de scripts sueltos como única capa de negocio: se introduce `src/Application/Service/BookingService.php` y el módulo actual pasa a reutilizarlo.
- Se abre REST dedicada en `/api/v1/booking/...` para servicios, ajustes, citas, cambio de estado, move/resize y lookup de slots, apta para agentes, n8n y automatizaciones externas.
- El dominio booking queda visible en `capabilities`, `openapi.json`, `docs/api/README.md` y en la UI de API keys mediante los scopes `booking:read` y `booking:write`.

[2026-06-24] Areas: Modulos / Booking promovido a core
- `booking` pasa a declararse como módulo core real en `src/Modulos/GestorModulos.php`, con `is_core=true`, `installed=1` y `enabled=1` forzados en sincronización.
- Se desacopla la superficie funcional de `modules/booking`: la vista, mounts, acciones administrativas, provider de calendario y formulario público viven ya en `views/`, `mounts/`, `actions/booking/` y `public/`.
- Se añaden migraciones core `20260624_000087_add_core_booking.sql` para MySQL y SQLite, y se elimina `modules/booking/manifest.json` para que no vuelva a registrarse como módulo externo.
[2026-06-24] Areas: Migraciones / Hotfix booking en provision inicial
- Corregida la migración core `20260601_000085_grant_booking_to_usuarios.sql` en MySQL y SQLite.
- El alta de permisos para el grupo `usuarios` ahora asegura antes la fila `modules.slug='booking'`, evitando el fallo de FK sobre `module_group_access` en instalaciones nuevas donde `booking` aún no había sido sincronizado en `modules`.
- Queda resuelto el bloqueo de `bin/provision_tenant.php` al crear tenants nuevos tras la promoción de `booking` a core.
[2026-06-24] Areas: Docker / Deployer local reset de slug existente
- `docker/deployer_local.py` soporta ya recreación limpia del mismo tenant cuando un alta anterior falló a mitad.
- Si el slug ya existe:
  - en modo interactivo pide confirmación y destruye carpeta, contenedor, base y usuario antes de recrear;
  - en modo no interactivo exige `--reset-existing`.
- Se evita así el bloqueo operativo de no poder reutilizar el mismo slug tras un fallo de código o provisión.
[2026-06-24] Areas: Calendario / Booking / Seleccion multiple
- `Calendario` integra menu contextual del core (`CorePines.openContextMenu`) sobre seleccion multiple de celdas/rangos.
- La seleccion multiple ya permite `Bloquear estos dias citas` sin pasar por formularios manuales.
- El bloqueo se persiste como `core_calendar_events.event_type='booking_block'` y se muestra/edita desde el mismo calendario.
- `BookingService` considera esos bloques como ocupacion real al calcular slots y conflictos, incluyendo bloques multi-dia.

[2026-06-24] Areas: Calendario / UX interaccion / Dia-Semana
- Ajustada la interacción de selección del calendario para no romper la creación rápida:
  - un bloque único vuelve a poder abrir alta por doble click,
  - una selección múltiple mantiene menú contextual PineUI,
  - el cálculo de “múltiple” ya distingue día completo único vs varios días y 1 slot vs varios slots.
- Se endurece además el click derecho sobre huecos en `dayGrid` y `timeGrid` para resolver mejor fecha/hora del bloque vacío.

[2026-06-24] Areas: Calendario / UX preview / Modulos externos
- El click de evento en el calendario deja de abrir formularios de edicion por defecto y pasa a usar preview limpia con CTA explicita de `Editar` y `Abrir perfil completo` solo cuando la entidad tiene ficha propia.
- `core_calendar_events` mantiene edicion disponible, pero ya no ensucia la primera vista del usuario con el formulario completo.
- Se añaden previews ligeras para eventos publicados por modulos externos:
  - `preview_docuinmo_item`
  - `preview_clientes_peludos_event`
- Los providers `docuinmo` y `clientes_peludos` actualizan su `href` para aterrizar en esas previews dentro del runtime del calendario.
- La preview de eventos core detecta y reordena metadatos tecnicos incrustados por modulos como `escuela_natacion`, evitando que cadenas tipo `[[SWIM_*]]` ensucien el detalle rapido.
- El barrido se completa sobre el feed core actual:
  - `ticket` deja de abrir `tickets_view` directo y pasa a `preview_ticket`,
  - las conversiones pasan a `preview_client` cuando ya existe cliente real, evitando caer en listados/busquedas como detalle primario.

[2026-06-24] Areas: API / Booking engine profile phase 1
- Se introduce la base del motor de perfiles de reservas con configuración global `booking_engine_config_v1`.
- Runtime nuevo:
  - `src/Booking/BookingEngineSettings.php`
  - `src/Booking/BookingProfileManager.php`
  - `src/Booking/Profile/BookingProfileInterface.php`
  - `src/Booking/Profile/GenericBookingProfile.php`
- La API publica de booking gana descubrimiento y control del perfil activo:
  - `GET /api/v1/booking/profile`
  - `PATCH /api/v1/booking/profile`
  - `GET /api/v1/booking/capabilities`
- El booking actual sigue operativo sobre citas legacy (`appointments`) pero ya queda envuelto por un perfil activo único `generic`, preparando la evolución futura hacia `restaurant`, `vehicle_workshop` y otros verticales sin abrir calendarios paralelos.

[2026-06-24] Areas: Booking / Proyeccion core fase 2
- Se crean las tablas puente del motor de reservas:
  - `booking_services`
  - `booking_reservations`
  - `booking_reservation_meta`
- Se añaden migraciones core `20260624_000088_add_booking_engine_core_tables.sql` para MySQL y SQLite.
- El runtime incorpora `src/Booking/BookingReservationProjector.php` para sincronizar:
  - servicio legacy -> `booking_services`
  - cita legacy -> `booking_reservations`
  - cita legacy -> `core_calendar_events (event_type=booking)`
- `BookingService` ya proyecta create/update/delete/status/move/resize hacia el modelo core y el calendario central.
- El provider legacy `mounts/booking_calendar_provider.php` deja de inyectar eventos para evitar duplicados, asumiendo que booking ya vive proyectado sobre el calendario core.

[2026-06-27] Areas: Control Plane / Autenticacion / Runtime SQLite
- Corregida una inconsistencia entre instalacion y runtime del `control_plane`: `bootstrap.py` crea por defecto la DB en `docker/control_plane/data/control_plane.sqlite3`, pero `app.py` caia a `docker/control_plane/control_plane.sqlite3` si faltaba `CP_DB_PATH`.
- Ese desalineado podia levantar un SQLite vacio y provocar falsos `Credenciales invalidas` aunque la clave real no hubiera cambiado.
- `app.py` resuelve ahora la DB efectiva priorizando:
  - `CP_DB_PATH` si existe,
  - la SQLite con usuarios valida entre `data/control_plane.sqlite3` y la legacy,
  - y en ultima instancia el path moderno `data/control_plane.sqlite3`.

[2026-06-27] Areas: Control Plane / Recovery manual / Ownership
- El `control_plane` ya permite reconstrucción manual tras pérdida parcial de SQLite sin tocar SQL a mano para cada vínculo.
- `POST /admin/partners` pasa a soportar modo reparación:
  - si el `contact_email` ya existe, actualiza la ficha,
  - puede recrear el login partner ausente o resetearlo con password manual/temporal.
- Se añade `POST /admin/tenants/assign` para reasignar tenants existentes a un partner desde la UI admin y sincronizar también `tenant_requests`.
- La vista `admin.html` muestra además si cada partner tiene o no login asociado (`ok` / `sin login`) para detectar rápido fichas huérfanas.

[2026-06-28] Areas: Payments Core / Redsys / Plan técnico
- Se documenta el backlog ejecutable para evolucionar `Payments Core` a capa universal multi-módulo y endurecer `Redsys` con soporte real de `tarjeta|Bizum`.
- La decisión base queda fijada:
  - `Bizum` no será proveedor top-level,
  - se modelará como `payment_method` bajo `provider_code=redsys`.
- El plan queda en `PROMPTS/docs/PAYMENTS_REDSYS_PLAN.md` e incluye:
  - migraciones mínimas del modelo de pagos,
  - helper técnico de firma/payload Redsys,
  - refactor de `RedsysProvider`,
  - checkout bridge interno,
  - callbacks robustos,
  - capa reusable para módulos,
  - futura API `/api/v1/payments/*`.

[2026-07-01] Areas: Core fiscal / Billing / VERI*FACTU
- Se incorpora la primera base técnica de VERI*FACTU al core sin esperar a la UI de facturas.
- Nuevo dominio:
  - `src/Billing/Verifactu/Engine/*`
  - `src/Billing/Verifactu/Support/UXML.php`
  - `src/Billing/Verifactu/VerifactuService.php`
- Se adapta la librería copiada desde `PROMPTS/Verifactu-PHP-main` al namespace del CRM y se desacopla del entorno local:
  - wrapper XML interno para no depender ahora de `josemmo/uxml`,
  - validación fuerte desplazada fuera de `symfony/validator` para no bloquear el runtime.
- Nuevas migraciones core:
  - `20260701_000092_add_billing_verifactu_core.sql` en MySQL y SQLite.
- Nuevas tablas:
  - `billing_invoices`
  - `billing_invoice_breakdowns`
  - `billing_verifactu_submissions`
- El servicio ya deja cubierto:
  - configuración `verifactu_config_v1` en `settings`,
  - creación de factura fiscal base,
  - hash encadenado,
  - QR,
  - persistencia de XML,
  - envío a AEAT y persistencia de respuesta.

[2026-07-01] Areas: Configuración / Facturación fiscal / Shell admin
- Se añade nueva sección de configuración visual para VERI*FACTU:
  - `configuracion_facturacion`
  - accesible desde `admin.php?view=configuracion&section=configuracion_facturacion`
- La vista usa el patrón HTMX del shell:
  - `hx-target="#config-seccion"`
  - `POST router.php?view=configuracion_facturacion`
- Se crea el helper `app_verifactu()` para no instanciar el servicio manualmente desde vistas futuras.
- El entorno sale en `test` por defecto y la contraseña del certificado queda cifrada dentro de `verifactu_config_v1`.

[2026-06-28] Areas: Payments Core / Redsys / Primera pasada de implementación
- Se crea la migración `20260628_000091_extend_core_payments_for_redsys_methods.sql` para ampliar el modelo de pagos con:
  - `payment_orders.payment_method`
  - `payment_orders.return_url_ok`
  - `payment_orders.return_url_ko`
  - metadatos técnicos adicionales en `payment_attempts`
  - `payment_transactions.provider_method`
- Se extrae capa técnica Redsys en:
  - `src/Payments/Redsys/RedsysPayload.php`
  - `src/Payments/Redsys/RedsysSignature.php`
  - `src/Payments/Redsys/RedsysResponse.php`
- `PaymentEngine` ya persiste/resuelve `payment_method`, lo propaga al checkout, valida mejor callbacks Redsys contra importe/moneda/terminal y traza más metadatos del intento.
- `RedsysProvider` deja de firmar/parsear ad-hoc y pasa a soportar `payment_method=card|bizum` con `DS_MERCHANT_PAYMETHODS`.
- `modules/horeca/actions/create_payment_checkout.php` deja de obligar Stripe y ya puede consumir `provider_code` / `payment_method`.

[2026-06-28] Areas: Payments Core / Redsys / Checkout bridge público
- Se sustituye el checkout `data:` embebido de Redsys por un endpoint público real:
  - `payments_checkout.php?attempt_id=...&token=...`
  - valida intento + token,
  - evita depender de `router.php`, que exige sesión,
  - y autoenvía el formulario firmado a Redsys o Bizum.
- `PaymentEngine`:
  - ya guarda el payload firmado de Redsys dentro del intento,
  - devuelve la URL puente como `checkout_url`,
  - y persiste esa URL también en `payment_attempts.external_checkout_url`.
- La configuración de pagos añade gobierno explícito de métodos Redsys:
  - `allow_card`
  - `allow_bizum`
  - `default_method`
- `normalizePaymentMethod()` pasa a respetar la configuración activa para impedir combinaciones incoherentes.

[2026-06-28] Areas: Configuración / Pagos Core / UX de operación
- `views/configuracion_pagos.php` se reorganiza por completo para seguir el patrón visual del resto de configuración:
  - hero superior con resumen operativo,
  - bloque propio para gobierno global,
  - workspaces de proveedor con navegación entre Stripe, Redsys/Bizum y PayPal.
- Se separan mejor credenciales, modo operativo, endpoints y reglas de cada proveedor en cards independientes.
- Se introducen botones explícitos de `Probar` y `Aplicar` dentro de cada workspace.
- El test inicial es local/no destructivo:
  - valida si la configuración mínima del proveedor está completa,
  - no dispara aún llamadas remotas reales a Stripe/Redsys/PayPal.

[2026-06-29] Areas: SMTP / Campañas / Defaults de plataforma
- El CRM ya soporta un SMTP transaccional preinyectado por plataforma mediante `.env`:
  - `SMTP_DEFAULT_ENABLED`
  - `SMTP_DEFAULT_HOST`
  - `SMTP_DEFAULT_PORT`
  - `SMTP_DEFAULT_ENCRYPTION`
  - `SMTP_DEFAULT_USERNAME`
  - `SMTP_DEFAULT_PASSWORD`
  - `SMTP_DEFAULT_FROM_NAME`
  - `SMTP_DEFAULT_FROM_EMAIL`
- `src/Mail/smtp_mailer.php` usa esos defaults cuando el tenant aún no ha guardado credenciales propias en `settings`.
- La configuración general y las acciones SMTP preservan la contraseña aunque solo exista en `.env`, evitando que el campo vacío la borre accidentalmente.
- La vista de configuración general informa que el canal SMTP puede venir gestionado por plataforma y mantiene la clave oculta.
- Política endurecida para campañas:
  - `src/Mail/campaign_mailer.php` deja de admitir SMTP como proveedor de campañas,
  - Brevo pasa a ser el único backend permitido para email marketing,
  - y `actions/mensajes/save_campaign.php` normaliza cualquier `default/smtp` hacia `brevo`.

[2026-06-29] Areas: SMTP / Configuración general / Runtime de notificaciones
- El canal SMTP transaccional abandona el fallback implícito y pasa a gobernarse por `settings.smtp_mode` con tres estados efectivos:
  - `platform`
  - `custom`
  - `disabled`
- `src/Mail/smtp_mailer.php` centraliza la resolución:
  - usa `SMTP_DEFAULT_*` del tenant cuando el modo es `platform`,
  - usa credenciales guardadas en `settings` cuando el modo es `custom`,
  - y no envía nada cuando el modo es `disabled`.
- `views/configuracion_general.php` cambia la UX SMTP:
  - ya no mezcla un checkbox de activación con credenciales,
  - expone selector explícito de modo,
  - muestra el canal de plataforma como disponible sin revelar la clave,
  - y deja claro que campañas no usan SMTP.
- `actions/configuracion/save_general.php` deja de inyectar defaults de plataforma dentro de la DB al guardar:
  - si el usuario borra un SMTP custom, vuelve a `platform` cuando existe,
  - si desactiva SMTP desde la web, el runtime ya no usa ni plataforma ni custom.
- `docker/tenant/.env.override` queda preparado con las variables `SMTP_DEFAULT_*` para nuevos tenants.

[2026-06-30] Areas: API agentica / Staff App / Tareas y Notas
- Se corrige una incoherencia de contrato en la superficie `staff` de `/api/v1`:
  - `POST /api/v1/staff/tasks` ya no crea registros con `status=pendiente` fuera del flujo visual del core.
  - Ahora normaliza `status`, `priority`, `start_at`, `due_at` y resuelve `step_id` con la misma lógica del core de tareas.
- Se habilita alta real de notas en la rama staff:
  - nuevo `POST /api/v1/staff/notes`
  - persiste en `core_notes` como nota manual con `source_module=staff_app`.
- Se actualizan contratos y descubrimiento:
  - `api/index.php`
  - `api/resources/CapabilitiesResource.php`
  - `docs/api/README.md`
  - `PROMPTS/docs/API.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
- Impacto operativo:
  - agentes como Hermes/OpenClaw que trabajen con bearer `stf_...` ya pueden crear tareas y notas que sí aparezcan en las vistas normales del CRM sin mezclar la API core general con la rama móvil.

[2026-06-30] Areas: API core de notas / OpenAPI / Compatibilidad tenant
- `api/resources/NotesResource.php` deja de encadenar `store|update -> show()`:
  - una API key con `notes:write` pero sin `notes:read` ya puede crear/editar notas y recibir respuesta correcta,
  - se elimina el falso `403` posterior a una escritura válida.
- La API core de notas ya tolera esquemas legacy:
  - autoasegura `core_note_tags`,
  - autoasegura `core_note_media_links`,
  - y evita fallos de lectura cuando esas tablas aún no existen.
- `api/resources/StaffResource.php` corrige dos inconsistencias operativas:
  - `POST /api/v1/staff/tasks/{id}/complete` ahora sincroniza también `step_id`,
  - `PUT /api/v1/staff/notes/{id}` deja de usar `NOW()` y pasa a ser compatible con SQLite.
- `api/openapi.json` queda alineado con runtime:
  - añade la familia `/api/v1/staff/*`,
  - y refleja `201` real en `POST /api/v1/notes`.

[2026-07-01] Areas: Gestión / Facturación
- `admin.php?view=gestion` pasa a comportarse como workspace con subsecciones:
  - `resumen` conserva propuestas/presupuestos,
  - `facturacion` arranca el composer visual de facturas.
- Nueva superficie inicial de facturación en `views/partials/gestion_facturacion.php`:
  - editor lateral + preview documental en vivo inspirado en `NEXFactu`,
  - alta de borradores sobre `billing_invoices`,
  - persistencia de líneas en `payload_json`,
  - resumen fiscal agregado en `billing_invoice_breakdowns`,
  - tabla operativa de últimos documentos,
  - reapertura/edición de borradores,
  - autocompletado básico desde `clients`,
  - selector visual de plantilla (`detailed|hero`) y salida `PDF / Imprimir` desde el preview.
- Impacto:
  - ya existe un primer punto de entrada funcional para empezar la migración UX de NEXFactu al CRM sin acoplar Electron ni su motor `No VERI*FACTU`;
  - la remisión AEAT y la edición/reapertura de borradores dejan de ser solo teoría y pasan a tener flujo operativo inicial.

[2026-07-01] Areas: VERI*FACTU / Gestión / Cola fiscal
- `src/Billing/Verifactu/VerifactuService.php` añade emisión real sobre borradores persistidos:
  - nuevo `issueDraft($invoiceId)`,
  - reutiliza la misma fila en `billing_invoices`,
  - calcula hash/QR/XML fiscal sobre el borrador actual,
  - y marca el documento como `issued` + `verifactu_status=ready`.
- Se corrige la compatibilidad del encadenado previo:
  - ya no se usa `CONCAT(series_code, '-', invoice_number)` para buscar hash previo,
  - ahora el hash anterior se resuelve por `invoice_id`, compatible también con SQLite.
- `views/partials/gestion_facturacion.php` incorpora operativa visible en la cola:
  - `Emitir` para borradores,
  - `Enviar AEAT` para emitidos o reintentos fallidos,
  - y lectura rápida de `CSV` o error fiscal devuelto.
- Impacto:
  - el workspace de facturación ya no solo compone borradores; también cubre la primera transición fiscal real `draft -> issued -> submit AEAT`.

[2026-07-01] Areas: Admin shell / Gestión
- `admin.php` deja de perder la query de subsección al hidratar `#main-content`:
  - la carga inicial de una vista ya usa la query actual completa,
  - así `admin.php?view=gestion&section=facturacion` abre realmente el workspace de facturación.
- `views/gestion.php` expone la navegación de subsecciones también en `resumen`:
  - tabs visibles para `Propuestas y presupuestos` y `Facturación`,
  - más CTA directo a facturación desde el hero del módulo.

[2026-07-01] Areas: Gestión / Facturación / UI
- Se estabiliza visualmente el workspace de facturación en `views/partials/gestion_facturacion.php`:
  - hero propio de billing con CTAs claros,
  - split editor/preview gobernado por CSS explícito,
  - preview sticky en escritorio,
  - soporte de impresión también desde la cabecera superior.
- Impacto:
  - se corrige la percepción de vista “rota” donde el editor ocupaba toda la pantalla y el preview quedaba fuera de escena o sin jerarquía visual suficiente.

[2026-07-01] Areas: Gestión / Facturación / Preview documental
- `views/partials/gestion_facturacion.php` da un salto desde maqueta hacia plantilla real:
  - el preview adopta una estructura documental detallada inspirada en `NEXFactu`,
  - se añaden bloques de emisor/cliente, cabecera repetible y tabla documental más seria,
  - y se empiezan a consumir datos de empresa desde `settings`.
- El flujo `PDF / Imprimir` deja de abrir un HTML casi desnudo:
  - ahora arrastra la hoja de estilo del documento (`billing-preview-print-styles`) a la ventana de impresión,
  - mitigando el PDF dañado mostrado en pruebas anteriores.

[2026-07-01] Areas: Gestión / Facturación / UX editor fiscal
- Refuerzo visual del workspace en `views/partials/gestion_facturacion.php`:
  - editor lateral convertido en bloques claros por dominio,
  - tarjetas operativas para líneas con total inmediato,
  - preview encapsulado en un frame propio y hoja A4 con jerarquía documental más fuerte.
- Impacto:
  - la vista de creación deja de sentirse como un formulario rígido del CRM y se acerca a la experiencia de composición documental de `NEXFactu`,
  - mejorando también la consistencia entre lo que se edita y lo que sale al imprimir/exportar.

[2026-07-01] Areas: Gestión / Facturación / Productivity UX
- Se añade una capa de lectura rápida en el editor:
  - resumen vivo del documento,
  - métricas instantáneas de base, IVA y total,
  - y resumen corto del receptor.
- Impacto:
  - reduce el ida y vuelta visual entre panel izquierdo y preview,
  - y acerca el módulo a un flujo de composición más rápido para usuarios administrativos.

[2026-07-01] Areas: Gestión / Facturación / Customer + Lines UX
- Nuevo refinamiento del editor en `views/partials/gestion_facturacion.php`:
  - búsqueda de cliente más legible,
  - ficha viva del receptor dentro del editor,
  - y líneas con lectura matemática inmediata.
- Impacto:
  - mejora la identificación del cliente mientras se compone el documento,
  - y hace más rápida la revisión de conceptos sin depender exclusivamente del preview.

[2026-07-01] Areas: Configuración Facturación / Gestión Facturación / Source of truth
- Se separa el gobierno del documento del composer:
  - `configuracion_facturacion` ya permite definir serie por defecto y número inicial,
  - `gestion_facturacion` consume esos valores y los muestra en modo gobernado, sin edición manual.
- Además, el preview empieza a consumir logo de negocio y mejores datos fiscales del emisor.
- Impacto:
  - reduce errores manuales de numeración,
  - alinea el documento con la configuración central del tenant,
  - y prepara mejor la salida comercial antes de la fase de renderer/PDF final.

[2026-07-01] Areas: Configuración Facturación / Preview comercial
- Se amplía la configuración comercial del documento con:
  - `IBAN`,
  - `titular`,
  - `BIC`,
  - y `nota pie comercial`.
- El preview de facturación ya refleja esa información en el bloque de notas/pago y en el footer.
- Impacto:
  - acerca la vista previa a una factura realmente entregable,
  - y reduce la necesidad de retoques manuales fuera del CRM antes de imprimir o exportar.

[2026-07-01] Areas: Billing Core / Renderer documental
- Se introduce `src/Billing/DocumentRenderer.php` como primera plantilla reutilizable del documento.
- `gestion_facturacion` ya no sostiene el HTML del preview en bruto: delega la generación al renderer.
- Impacto:
  - baja la duplicación de markup,
  - estabiliza la futura exportación PDF/email,
  - y deja un punto central para evolucionar el documento sin tocar cada vista consumidora.

[2026-07-01] Areas: Billing Core / Exportación / Print pipeline
- Se añade `src/Billing/DocumentContext.php` para compartir la carga de datos fiscales/comerciales entre configuración, composer y renderer.
- Se crea la ruta interna `router.php?view=billing_document&action=render`, que genera la hoja documental completa desde servidor.
- El botón de imprimir de `gestion_facturacion` deja de depender de `preview.outerHTML` y abre una versión A4 estable generada por backend.
- Impacto:
  - reduce la fragilidad visual del PDF/impresión,
  - elimina duplicación de reglas de contexto,
  - y deja lista la base para una futura exportación a PDF real sin rehacer la plantilla.

[2026-07-01] Areas: Gestión Facturación / Composer UX / Preview editorial
- Se reorganiza el workspace de `gestion_facturacion` con:
  - rail de progreso visual,
  - indexación por bloques,
  - toolbar propia del preview,
  - y una hoja documental con jerarquía tipográfica más marcada.
- Impacto:
  - el módulo se percibe menos como CRUD y más como composer documental,
  - mejora la lectura del flujo por parte del usuario,
  - y acerca visualmente la experiencia al editor de referencia de NEXFactu sin alterar la lógica de guardado.

[2026-07-01] Areas: Gestión Facturación / Governance UX
- Se añade dentro del composer una tarjeta `Gobernado por CRM` con:
  - identidad del emisor,
  - contacto/datos base,
  - serie y arranque comercial,
  - y accesos rápidos a los ajustes que gobiernan esos datos.
- Impacto:
  - deja explícito qué partes salen de configuración y cuáles se editan en el documento,
  - reduce la confusión operativa,
  - y alinea mejor el flujo con la idea de editor fiscal gobernado.

[2026-07-01] Areas: Gestión Facturación / Navigation flow
- La sección `facturacion` dentro de `gestion` cambia de patrón:
  - el listado de documentos fiscales pasa a ser la vista por defecto,
  - el composer se abre solo con `mode=composer` o al editar un borrador,
  - y tras guardar/emitir el flujo vuelve a la consola/listado.
- Impacto:
  - la entrada al módulo se alinea con el comportamiento del resto de áreas documentales,
  - reduce fricción cognitiva al no caer directamente en creación,
  - y prepara mejor una futura vista detalle de factura individual.

[2026-07-01] Areas: Gestión Facturación / Visual alignment
- Se rehace la estética del `listado` de facturación para alinearla con `propuestas_presupuestos`:
  - hero unificado,
  - KPIs dentro de un bloque limpio,
  - tabla-card principal,
  - y toolbar superior de control.
- Impacto:
  - el módulo deja de sentirse como una excepción visual dentro del CRM,
  - gana coherencia con el resto del ecosistema,
  - y separa claramente consola/listado frente a composer documental.

[2026-07-01] Areas: Gestión / Navigation hierarchy
- Se retira de `views/gestion.php` la acción redundante `Facturación` en el hero de la vista resumen.
- Impacto:
  - la navegación superior vuelve a ser la única autoridad para cambiar entre `Propuestas y presupuestos` y `Facturación`,
  - y baja la duplicación visual/confusión dentro del área de Gestión.

[2026-07-01] Areas: Gestión Facturación / Dashboard contrast
- Se ajusta el dashboard de facturación para que hero, bloque KPI y bloque de tabla no compartan exactamente la misma masa de color.
- Impacto:
  - mejora la lectura por capas del dashboard,
  - recupera la sensación de widgets sobre fondo operativo,
  - y alinea mejor la sección con la política visual general del CRM.

[2026-07-01] Areas: Gestión Facturación / Dashboard-first flow
- La entrada principal de `admin.php?view=gestion&section=facturacion` pasa a ser un dashboard ejecutivo, con el listado como vista secundaria y el composer como tercera capa.
- Se añaden:
  - KPIs de volumen e importes,
  - gráfica de estado documental,
  - gráfica de estado fiscal,
  - panel de atajos,
  - y actividad reciente.
- Impacto:
  - facturación queda alineada con el comportamiento de `gestión` y `propuestas_presupuestos`,
  - desaparece la sensación de caer directamente en una vista operativa rígida,
  - y el módulo gana una jerarquía más clara: ver pulso, entrar al listado, luego crear/editar.

[2026-07-01] Areas: Gestión Facturación / Configuración admin / Consistencia visual
- Se corrigen dos desajustes:
  - los bloques de `facturación` aumentan su radio para alinearse con la curvatura de `presupuestos`,
  - y los accesos a `configuracion_facturacion` dejan de saltarse el shell de `Configuración`.
- Se blinda además `admin.php` para que cualquier deep link a una subsección admin (`view=configuracion_facturacion`, etc.) sea reconducido al workspace `configuracion` con su `section` correspondiente.
- Impacto:
  - la estética entre `presupuestos` y `facturación` vuelve a ser homogénea,
  - desaparece el bug donde se perdía la barra lateral de Configuración,
  - y la navegación admin queda más robusta incluso ante enlaces directos o rutas antiguas.

[2026-07-01] Areas: Gestión Facturación / Dashboard UX
- Se refactoriza la portada de `facturación` para que se comporte como un dashboard operativo real y no como una repetición del hero:
  - se eliminan CTAs duplicadas dentro del cuerpo,
  - se pasa a una retícula de KPIs equivalente a `presupuestos`,
  - y se redistribuyen los paneles inferiores en widgets concretos: gráficas, últimos documentos y cola fiscal.
- Impacto:
  - la vista gana densidad útil,
  - pierde ruido repetido,
  - y queda más alineada con la gramática visual/operativa del resto de Gestión.
[2026-07-01] Areas: Gestión Facturación / Listado CRM
- El listado de facturas se rehace siguiendo el contrato visual y funcional de `propuestas_presupuestos`:
  - toolbar compartida,
  - footer compartido,
  - filtros plegables,
  - ordenación con PineUI/CoreSelect,
  - selector de columnas,
  - y acciones por fila con iconografía CRM.
- También se unifica la semántica de estados usando los mismos pills cromáticos que presupuestos para `borrador`, `emitido`, `AEAT OK` y `error`.
- Impacto:
  - la lista de facturación deja de sentirse como una tabla aislada,
  - gana el mismo patrón operativo que el resto del CRM,
  - y queda preparada para crecer con más filtros/acciones sin romper consistencia.
[2026-07-01] Areas: Gestión Facturación / Gestión Presupuestos / HTMX UX
- Se corrige un bug de interacción en el listado de facturación: los paneles `Filtros` y `Columnas` pasan a tener un fallback directo y además el inicializador JS se rearma tras cada `htmx:afterSwap`.
- Se corrige también la continuidad de navegación en `propuestas_presupuestos`: el tab superior `Propuestas y presupuestos / Facturación` se mantiene incluso en listado y creación, sin depender del dashboard resumen.
- Impacto:
  - el listado de facturación vuelve a ser utilizable al primer click,
  - la navegación superior de Gestión deja de desaparecer al cambiar de vista,
  - y ambas áreas quedan más robustas frente a swaps HTMX parciales.
[2026-07-01] Areas: Gestión Facturación / Tabla HTMX
- Se refuerza el patrón de toggles del listado de facturación para que `Filtros` y `Columnas` respondan igual que el listado de presupuestos, incluso tras reentrada al fragmento.
- Impacto:
  - desaparece la fragilidad del binding inicial,
  - y la tabla mantiene comportamiento consistente bajo navegación parcial.
[2026-07-01] Areas: Gestión Facturación / Composer borrador
- El editor de borradores fiscales elimina acciones de impresión/exportación y reduce copy redundante en cabecera y preview.
- El documento visual del composer pasa a mostrarse explícitamente como `BORRADOR` aunque el tipo fiscal interno siga preparándose para emisión posterior.
- Impacto:
  - se evita presentar un borrador como factura final,
  - se reduce riesgo operativo/comercial,
  - y el editor queda más limpio y menos explicativo de lo obvio.
[2026-07-01] Areas: Gestión Facturación / Composer UX
- Se retiran del editor de borradores los bloques duplicados de `Documento en curso` y `Gobernado por CRM`, ya cubiertos por la preview y por la configuración del módulo.
- Impacto:
  - menos ruido antes de empezar a escribir,
  - menos duplicidad de datos de emisor/runtime,
  - y flujo de creación más directo.
[2026-07-01] Areas: Gestión Facturación / Composer UX
- Se retira el rail de pasos del editor de borradores para evitar sobreexplicar un flujo que ya se entiende por la propia jerarquía del formulario.
- Impacto:
  - menos ruido visual,
  - menos sensación de wizard artificial,
  - y lectura más directa del editor.
[2026-07-01] Areas: Gestión Facturación / Composer UX
- La cabecera del borrador absorbe el resumen útil del receptor y el estado de avance del documento, sustituyendo copy repetido por información operativa compacta.
- Impacto:
  - mejor aprovechamiento de la banda superior,
  - menos duplicidad dentro del bloque de cliente,
  - y lectura más rápida de lo que falta por completar.
[2026-07-01] Areas: Gestión Facturación / Composer UX
- Se endurece el criterio del indicador `Receptor`: solo marca completado cuando el borrador tiene nombre y NIF/CIF.
- Impacto:
  - el progreso refleja mejor el mínimo fiscal necesario,
  - y evita falsos positivos de documento aparentemente listo.
[2026-07-01] Areas: Gestión Facturación / Composer UX
- Se retira la cabecera interna duplicada del composer de borradores, dejando al hero superior como único encabezado semántico.
- Impacto:
  - menos repetición,
  - mejor jerarquía,
  - y entrada visual más limpia al editor.
[2026-07-01] Areas: Gestión Facturación / Runtime comercial
- La divisa y la plantilla por defecto dejan de pedirse en cada borrador y pasan a configurarse en `Configuración -> Facturación` como defaults del runtime.
- Impacto:
  - menos ruido en el editor,
  - coherencia con la serie/numeración gobernadas,
  - y aplicación del cambio solo a nuevas facturas/borradores, sin reescribir emitidas.
[2026-07-01] Areas: Gestión Facturación / Tipos documentales e impuestos
- El creador fiscal adopta catálogo de tipos documentales y series por tipo, más catálogo administrable de IVA/IRPF consumido por selects en lugar de inputs manuales.
- Impacto:
  - el usuario elige documento y el sistema resuelve la serie correcta,
  - el editor deja de pedir conocimientos fiscales básicos al cliente final,
  - y el preview/totalización ya contemplan IRPF además del IVA manteniendo el guardado como borrador.
[2026-07-01] Areas: Gestión Facturación / Fechas
- Se simplifica la cabecera documental retirando `Fecha operación`; el core reutiliza la fecha de emisión y permite vencimiento vacío.
- Impacto:
  - menos ruido en el editor,
  - mejor ajuste al documento visible,
  - y preview más limpia cuando no se quiere informar vencimiento.
[2026-07-01] Areas: Gestión Facturación / Usabilidad del editor
- El editor fiscal permite colapsar y expandir por separado los bloques `Cabecera`, `Receptor`, `Conceptos` y `Cierre`.
- Impacto:
  - mejora el foco durante el relleno,
  - reduce scroll visual en documentos largos,
  - y no altera ni el guardado del borrador ni la preview sincronizada.
[2026-07-01] Areas: Gestión Facturación / Persistencia de interacción
- El colapsado del editor fiscal deja de depender de un botón dedicado: la cabecera completa de cada bloque actúa como trigger y guarda su estado en `localStorage`.
- Impacto:
  - interfaz más limpia,
  - interacción más natural al editar,
  - y recuperación automática del layout preferido al volver al borrador.
[2026-07-01] Areas: Gestión Facturación / Limpieza visual fina
- Se elimina el texto visible `Ocultar/Expandir` que seguía apareciendo dentro de las cabeceras del editor fiscal.
- Impacto:
  - desaparece ruido visual redundante,
  - la cabecera queda como único patrón de interacción,
  - y se mantiene intacta la persistencia del estado por bloque.
[2026-07-01] Areas: Gestión Facturación / Editor de conceptos
- El bloque `Conceptos y cantidades` abandona el patrón de múltiples formularios y adopta un editor único conectado a la preview del documento.
- Impacto:
  - añadir ya no crea otro bloque en la izquierda sino una línea real en la preview,
  - la preview se convierte en listado seleccionable para editar,
  - y el usuario puede actualizar una línea existente, duplicarla como nueva o eliminarla desde el mismo inspector.
[2026-07-01] Areas: Gestión Facturación / Sincronización live
- Se corrige la sincronización de la preview para que los cambios de IVA, IRPF, notas y la línea activa en edición recalculen importes y totales al instante.
- Impacto:
  - desaparecen desfases entre formulario y documento,
  - los totales reflejan siempre la fiscalidad seleccionada,
  - y editar una línea existente ya no obliga a guardar primero para ver su efecto económico.

2026-07-01 - Facturación / recálculo fiscal live\n- La vista previa del borrador ya no ignora cambios de IVA o IRPF hechos desde los selectores enriquecidos.\n- Los importes y labels fiscales se recalculan leyendo la opción real seleccionada y escuchando interacción de CoreSelect/VirtualSelect.\n- Se corrige un fallo por el que el IRPF podía quedarse siempre en 0 visualmente aunque el usuario cambiara el selector.

2026-07-01 - Facturación / compatibilidad CoreSelect fiscal\n- El composer fiscal ya soporta correctamente selectores enriquecidos de IVA e IRPF.\n- La preview y los totales leen el valor seleccionado desde el hidden de VirtualSelect y lo cruzan con el catálogo fiscal del tenant.\n- Se elimina la dependencia de select.options tras el mount visual del componente.

2026-07-01 - Facturación / preview sin cabecera duplicada\n- Se elimina la repetición del bloque 	ipo + número + fecha + ref. cliente encima de la tabla de conceptos.\n- La preview mantiene una sola cabecera documental, más limpia y coherente con el documento fiscal.

2026-07-01 - Facturación / tipo documental live\n- La preview del borrador ya refleja correctamente el tipo de documento seleccionado desde CoreSelect/VirtualSelect.\n- Serie, numeración base y etiqueta visible se resincronizan al cambiar entre Factura, Albarán, Proforma, Rectificativa o Presupuesto.\n- El tipo seleccionado pasa a gobernar visualmente y funcionalmente el documento que se guarda como borrador.

2026-07-01 - Facturación / ocultar IRPF nulo\n- La preview y el documento fiscal ya no muestran la fila de IRPF cuando el tipo seleccionado equivale a 0%.\n- Se evita ruido visual como Sin IRPF (0%) o -0,00 € en totales.

2026-07-01 - Facturación / receptor fiscal completo y alta automática de cliente
- El editor de borradores fiscales incorpora dirección, código postal, ciudad y provincia además de nombre, NIF y email.
- Al seleccionar un cliente existente desde el datalist se hidrata toda su ficha fiscal en el composer.
- La preview del documento ya dibuja el bloque receptor con formato fiscal real y oculta las líneas vacías.
- Al guardar, si el NIF introducido no existe en `clients`, el CRM crea automáticamente el cliente con sus datos fiscales básicos.

2026-07-01 - Facturación / receptor fiscal sin email y con país
- El bloque `Receptor del documento` deja de pedir y mostrar email por no formar parte del dato fiscal de factura.
- Se incorpora `País` al borrador fiscal y a la preview del documento.
- Cuando el receptor se autocompleta desde `clients`, se rellenan dirección, CP, ciudad y provincia desde CRM, y el país del borrador se fija por defecto en `España` al no existir columna nativa de país en la tabla `clients`.
[2026-07-01] Clientes / Facturación: se añade el campo estructural `country` a clientes con default España y edición en modal, incluyendo persistencia en create/update/import/export y lectura real desde el compositor de facturación al seleccionar o autocrear receptor fiscal.
[2026-07-01] Facturación: los borradores dejan de consumir numeración oficial. El guardado usa serie interna `BO` y la numeración fiscal definitiva se calcula al emitir según el tipo documental configurado.
[2026-07-01] Facturación: los borradores internos quedan separados por tipo documental y se incorpora normalización automática vía migración para recolocar borradores históricos fuera de las series fiscales reales.
[2026-07-01] Facturación: el listado operativo permite eliminar borradores reales desde acciones rápidas. La operación valida `status=draft`, borra breakdowns asociados y elimina la fila principal con confirmación HTMX sin tocar documentos ya emitidos.
[2026-07-01] Facturación: se separa la acción visual de borrador `Vista / PDF` de la acción `Emitir`. Los borradores ya no usan un POST HTMX ambiguo con icono de descarga; ahora abren una vista imprimible propia por GET fuera de HTMX y el botón de emitir queda explícito.
[2026-07-02] Facturación: el guardado/emisión/borrado del módulo ya fuerzan `HX-Push-Url` de vuelta a `admin.php?view=gestion&section=facturacion&mode=list`, evitando que HTMX restaure historial hacia el dashboard general al completar acciones sobre borradores.
[2026-07-02] Shell HTMX: se vuelve idempotente el helper global de scroll del `main-content` en `admin.php`. `resetMainContentScrollPosition` y `shouldResetShellScrollForTarget` pasan a colgar de `window` y sus listeners se enganchan una sola vez, evitando redeclaraciones y dobles binds al restaurar historial o reevaluar bloques.
[2026-07-02] Facturación UI: reorganizado el bloque "Fiscalidad y cobro" del editor de borradores para apilar los selectores uno debajo del otro y evitar la composición partida IVA/IRPF/Forma de pago.
[2026-07-02] Facturación UI: refinado el layout del compositor de borradores en las secciones "Cabecera fiscal" y "Receptor del documento" para mantener una columna izquierda más limpia, vertical y consistente con el patrón oscuro operativo del módulo.
[2026-07-02] Datos de negocio: nuevo ajuste `business_country` en Configuración general y wizard inicial. El motor de facturación ya lo usa para mostrar el país del emisor en el documento fiscal.
[2026-07-02] Facturación UI/Core: el compositor fiscal se apoya mejor en el core existente. Se añaden placeholders a `CoreSelect`, máscaras `dni_nie` y `postal_es`, ayudas tooltip y un editor multilinea para conceptos, reduciendo errores de entrada y mejorando la legibilidad del formulario.
[2026-07-02] Facturación UX: las notas y el concepto principal del borrador ganan auto-resize; además se muestra contador de caracteres en notas para reforzar que su contenido impacta directamente en la preview/documento final.
[2026-07-02] Facturación UX: los campos de fecha del creador incorporan acción explícita de calendario y presets rápidos (`Hoy`, `+30d`, `Limpiar`) sin alterar el backend ni el formato ISO que ya consume el motor fiscal.
[2026-07-02] Facturación JS: se sustituye el binding global del compositor por un binding asociado a cada `#main-content` renderizado por HTMX. Esto evita que el editor quede sin eventos activos al recargar la vista y restaura correctamente acciones como abrir calendario, presets de fecha y edición live.
[2026-07-02] Facturación UI: se elimina la envoltura manual de selector de fechas en el compositor. El módulo queda alineado con el inventario real de Pine/Core del proyecto, que no aporta un datepicker listo para usar; se mantiene el control nativo hasta integrar uno oficial en el core.
[2026-07-02] Core frontend: nuevo `CoreDatepicker` reutilizable basado en `flatpickr` con locale español, formato visual `d/m/Y`, formato persistido `Y-m-d`, soporte HTMX y eventos `input/change` reenviados al campo original para no romper vistas reactivas.
[2026-07-02] UI global: se incorporan estilos del datepicker al pipeline Tailwind (`assets/css/src/app.css` -> `assets/css/compiled.css`) usando los tokens visuales del CRM para calendario, navegación mensual, días seleccionados y alt input.
[2026-07-02] Facturación: el compositor fiscal adopta `data-core-datepicker` en emisión y vencimiento, quedando listo como referencia para extender el mismo patrón a filtros, campañas, clientes y otros módulos con fechas.
[2026-07-02] CRM fechas: se sustituye el uso disperso de `input[type=date]` por `data-core-datepicker` en reservas, API & webhooks, auditoría, propuestas/presupuestos, prospectos y clientes. El CRM empieza a converger en una única experiencia de fecha con visual `d/m/Y` y persistencia `Y-m-d`.
[2026-07-02] Core UI datepicker: ajuste de robustez visual del `altInput` generado por `flatpickr`. Ahora copia las clases utilitarias del input real y el CSS base fuerza bloque/ancho completo, corrigiendo inputs de fecha que aparecían demasiado estrechos o sin la caja esperada en módulos oscuros como Facturación.
[2026-07-02] CRM fechas: cierre del barrido global de campos `date`. El nuevo `CoreDatepicker` pasa a ser el patrón unificado también en contratos, gastos, work reports, fichador, proveedores, hospitality, tickets, seguimientos, tareas y varios módulos verticales. Los `datetime-local` se mantienen aparte para una segunda fase con selector de fecha+h ora.
[2026-07-02] CRM date/time: segunda fase completada. Los formularios con `datetime-local` y `time` pasan a `data-core-datepicker` con modo fecha+hora (`Y-m-d\TH:i` / `d/m/Y H:i`) o solo hora (`H:i`) según contexto. El frontend queda prácticamente unificado en un solo componente core para selección temporal.
[2026-07-02] CoreDatepicker UX: el componente gana tres capas operativas nuevas sin fragmentar la API. Se incorpora botón universal de limpiar, modo `compact` para filtros/toolbars densos y presets rápidos declarativos (por ejemplo `now,+1h,+1d,clear` o `+7d,+15d,+30d,clear`). Estas mejoras se activan ya en zonas de alto uso como calendario, campañas, tareas, prospectos, clientes, reservas y composer de facturación.
[2026-07-02] CoreDatepicker UI polish: ajuste fino del layout de presets para contextos comprimidos. La banda de chips gana `wrap` más controlado, ancho completo y versión compacta real; además se marcan como compactos varios datepickers de modales y paneles rápidos para que el componente no rompa la densidad del CRM en overlays y formularios oscuros.
[2026-07-02] CoreDatepicker / auditoría final: completada la convergencia del frontend sobre un único selector temporal. La revisión de vistas no deja ya `input[type=date]`, `time` o `datetime-local` operativos fuera del wrapper core; solo permanecen menciones técnicas en utilidades JS para navegación y focos de inputs.
[2026-07-02] Configuración / visual system: se incorpora el parcial reutilizable `views/partials/config_ui.php` para KPI cards y tooltips compactos, y se normalizan `configuracion_general`, `configuracion_portal_clientes` y `configuracion_papelera` al patrón actual de Configuración con hero operativo, superficies redondeadas y menos ruido descriptivo.
[2026-07-02] Configuración / shell homogénea: `configuracion_seguridad` y `configuracion_auditoria` adoptan el mismo lenguaje visual del dashboard/configuración moderna con hero, KPI cards, cards internas redondeadas y ayuda contextual en tooltip. Auditoría también cambia actor/límite/orden a `CoreSelect` para reducir inconsistencia de controles.
[2026-07-02] Configuración / wrappers de acceso: `configuracion_usuarios` y `configuracion_grupos` pasan a renderizar sus módulos en modo embebido dentro del shell de Configuración, con hero y métricas operativas. Además se corrige en Grupos la navegación hacia Auditoría de roles para que deje de romper el sidebar y respete `#config-seccion`.
[2026-07-02] Configuración / continuidad visual: se incorporan al mismo patrón `configuracion_campos`, `configuracion_sidebar`, `configuracion_temas` y el punto de entrada `configuracion_modulos`, todos con hero operativo, KPIs y menos texto fijo gracias a tooltips compartidos.
[2026-07-02] Configuración / Sidebar: los nodos creados sobre la marcha ya instancian `CoreSelect` para padre e icono en el mismo momento del append DOM, evitando mezclas entre selects enriquecidos y selects nativos dentro del editor de estructura.
[2026-07-02] Configuración / Módulos: el workspace embebido reduce explicaciones persistentes en catálogo y rutas públicas, delegando el detalle a tooltips compactos y manteniendo una lectura más densa, operativa y consistente con el resto del shell de Configuración.
[2026-07-02] Configuración / API & Webhooks: el hero y la navegación superior dejan de depender de descripciones largas y pasan al helper común de tooltips; además los KPI de claves, webhooks, inbound y health score se unifican con `crm_config_ui_stat_card`.
[2026-07-02] Configuración / Pagos: la consola por tabs mantiene su estructura operativa, pero la explicación del hero, del panel principal y de cada stack proveedor se compacta mediante tooltips del shell común para reducir ruido visual dentro de Configuración.
[2026-07-02] Configuración / Facturación: la consola VERI*FACTU y runtime comercial reduce texto fijo en hero, correlativos, series tipadas, catálogo fiscal y rollout; el contexto pasa a tooltips reutilizables para acercarla al mismo lenguaje del resto del shell.
[2026-07-02] Configuración / Etiquetas y Triggers: `configuracion_prospectos_etiquetas` y `configuracion_triggers` reciben hero + KPI embebidos y dejan de renderizarse como bloques aislados dentro de Configuración, mejorando continuidad visual y comprensión operativa.
[2026-07-02] Configuración / barrido de cierre: `configuracion_api` pierde el último bloque descriptivo fijo que aún quedaba en “Accesos externos”, y la auditoría textual deja las principales pantallas de Configuración sin restos evidentes de paneles explicativos largos fuera del sistema de tooltips compartido.
[2026-07-02] Core UI / Datepicker global: `assets/js/core-datepicker.js` amplía su montador para capturar automáticamente `input[type="date"]` en cualquier vista del CRM. El componente normaliza placeholder/formato, convierte el control a `text` para delegar en Flatpickr/Pine y permite exclusión puntual con `data-core-datepicker-skip-auto`.
[2026-07-03] Configuración / pulido final de árboles embebidos: `prospectos_etiquetas` y `modulos` se alinean más con el shell moderno de Configuración al sustituir badges/paneles/modales `rounded-md|rounded-lg` por superficies curvadas, alerts coherentes, botones del mismo lenguaje visual y menos texto fijo en el hero modular.
[2026-07-03] Configuración · cierre visual de API y Triggers. `configuracion_api.php` y `configuracion_triggers.php` abandonan varios contenedores `rounded-md` visibles y textos explicativos largos para pasar al mismo shell de Configuración con tooltips PineUI, tarjetas redondeadas y acciones secundarias coherentes con el resto del CRM.
[2026-07-03] Configuración · auditoría de cierre. La shell principal `views/configuracion.php` pasa a usar tooltip en cabecera y se certifica por código que las secciones de Configuración y sus vistas embebidas operativas comparten shell visual, radios modernos y eliminación de ayudas largas persistentes.
[2026-07-03] Tareas · guardado modal. El alta desde `views/tareas.php` separa ya la URL HTMX de render completo de la URL AJAX, evitando que el submit del modal sustituya la vista por el JSON `{"ok":true,"error":null}`. El flujo de creación vuelve a refrescar el módulo completo tras guardar.
[2026-07-03] Tareas · buscador cliente/lead. El catálogo local de sugerencias carga también teléfono cuando existe y crea aliases por `id`, `#id`, nombre, email y teléfono. El selector de entidad abre sugerencias desde el primer carácter y mantiene texto libre cuando no hay match, mejorando el enlace operativo con perfiles existentes.
[2026-07-03] Sidebar ClickUp · KPI tareas. El resumen lateral ya no interpreta como abiertas tareas en estado `realizada/completada` y detecta de forma defensiva si la fecha de vencimiento del tenant usa `due_at` o `due_date`, reduciendo discrepancias entre badge lateral y listado real.
[2026-07-03] Tareas · listado real visible. Se corrige en `views/tareas.php` un `HY093 Invalid parameter number` del query principal del listado, causado por reutilizar placeholders nombrados en la misma sentencia (`dashboard_preset` y cursores). El catch dejaba la vista vacía aunque existieran tareas; ahora la lista vuelve a renderizar los registros del tenant.
[2026-07-03] Tareas · anti falso vacío. La vista principal añade un fallback mínimo de lectura directa desde `tasks` cuando la query enriquecida falla o devuelve cero filas sin filtros activos. Con ello el módulo deja de quedar en blanco mientras el sidebar sí muestra tareas recientes. También se habilita diagnóstico bajo `?debug=1` para ver filtros efectivos, errores y si el fallback ha entrado.
[2026-07-03 14:35:52] Tareas: la vista principal ya no puede quedarse en blanco por filtros guardados invisibles. Cuando `view=tareas` llega sin filtros explícitos y la consulta filtrada devuelve 0 filas pero hay tareas reales, el módulo restablece `tasks_view_filters_v1` y muestra la lista base. Impacto: corrige la divergencia entre sidebar con actividad y tabla vacía.
[2026-07-03 14:43:30] Tareas: se elimina otra fuente de divergencia entre sidebar y tabla. Abrir `admin.php?view=tareas` sin filtros ya no reaplica filtros persistidos invisibles desde `user_settings`; la entrada limpia al módulo fuerza la vista base, vacía cursores heredados y muestra las tareas reales del tenant salvo que el usuario haya pedido filtros explícitos en la URL.
[2026-07-03 14:55:00] Dashboard notas: `admin.php?view=notas` deja de ser solo repositorio operativo y pasa a exponer un dashboard estándar del core antes de la zona de trabajo. Se reutiliza `layout_profile_editor`, se montan KPIs y gráficos Apex con la misma familia visual del dashboard principal/prospectos, y además se corrige el bug histórico por el que `modo=lista`/`modo=cuadricula` apenas influía porque la vista estaba fijada en `cuadricula`.
[2026-07-03 15:12:00] Tareas / relación con cliente o lead: el módulo soporta ya vínculo doble. Si el texto coincide con un cliente/prospecto existente, guarda `client_id` o `prospect_id`; si no coincide, conserva el nombre libre en `related_client_name` / `related_prospect_name` para no perder contexto operativo. Esto exige aplicar la migración `20260703_000092_add_task_manual_relations.sql` en MySQL o SQLite según tenant.
[2026-07-03 15:12:00] Sidebar ClickUp / tareas: el bloque lateral de tareas queda alineado con el módulo real. "Ver todos" abre lista limpia (`modo=lista&reset_view=1`), las tareas recientes abren el listado con `task_id`, el KPI "Completadas" cuenta estados cerrados reales y el KPI "Para hoy" usa funciones de fecha compatibles con el driver activo.
[2026-07-03] Tareas
- Se endureció `views/tareas.php` para que el listado no falle silenciosamente cuando el tenant no tiene todas las columnas nuevas de `tasks`.
- Los filtros, joins y carga de asignaciones en cascada ahora degradan de forma segura según el esquema disponible, alineando el módulo con el resumen del sidebar.

[2026-07-03] Tickets
- `views/tickets.php` ya usa el patrón de dashboard estandarizado del core: hero con editor de layout, widgets curvos reutilizables y gráficos Apex integrados antes de la tabla operativa.
- Se sustituyó el slideover KPI por un dashboard persistente con distribución por estado, vínculo de remitentes, pulso operativo y actividad reciente.
[2026-07-03] Clientes / Leads / Portal: los modales de alta y edición adoptan una composición SaaS compacta, temática y progresiva. En clientes se elimina el usuario portal duplicado, el correo pasa a identificar el login, la contraseña es obligatoria en alta de persona/autónomo y opcional en edición, y la bienvenida segura se envía por defecto salvo registro silencioso. Leads prioriza los datos comerciales esenciales y desplaza relaciones, dirección, notas y etiquetas a `Más información`.
- 2026-07-03: `views/tareas.php` ya no puede quedarse en falso vacío por un cursor paginado obsoleto. El listado distingue entre filtros visibles y cursor técnico, recupera la vista base cuando el cursor ya no apunta a registros válidos y vuelve a incluir `created_at/updated_at` en la consulta principal para estabilizar navegación y conteos frente al sidebar.
- 2026-07-03: `views/intranet.php` entra en el estándar visual del dashboard principal. Ahora incorpora layout editable por usuario, cards KPI con bordes/estética del core, ApexCharts para publicar/borrador y cobertura de assets, y un bloque de recientes que abre la noticia como las tiles del grid. El tablero editorial original permanece debajo como capa operativa.
- 2026-07-03: `views/whiteboards.php` ahora se alinea con el dashboard core: hero con layout editable, cards KPI unificadas, ApexCharts para vínculos y permisos, y bloque de actividad reciente. La tabla de tableros, acciones y editor Excalidraw no se alteran, pero pasan a vivir bajo un shell homogéneo con el resto de módulos core.
[2026-07-03] Clientes / Leads UI: corrección del enfoque visual de formularios. Se eliminan el widget destacado de portal y los colapsadores de información; contraseña, dirección, relaciones, notas y etiquetas vuelven a formar parte del flujo visible, ordenado mediante jerarquía tipográfica discreta. El registro silencioso queda como opción minimalista al final. CoreSelect incorpora `data-core-select-clear="false"` para selectores obligatorios sin acción de borrado.
[2026-07-03 16:45] Tareas / Sidebar ClickUp
- Corregido el caso en el que el sidebar mostraba tareas recientes pero `admin.php?view=tareas` quedaba vacío por estado persistido o deep-links con `task_id`.
- Los enlaces recientes del flyout de tareas ahora usan `reset_view=1`.
- La vista de tareas resetea filtros/cursor y usa fallback base cuando entra por contexto de ruta (`task_id`, `open_create`, modal route) y la consulta principal no devuelve filas aunque existan tareas.
[2026-07-03 17:02] Extracciones / Dashboard core
- `views/extracciones.php` ahora usa layout editable en el dashboard (`modo=panel`) con el mismo contrato visual del home.
- Hero enriquecido con `layout_profile_editor` en modo botón.
- Secciones actuales encapsuladas como widgets del shell común:
  `kpi_resumen`, `actividad_entrada`, `instalacion`, `estado_global`, `top_lotes`.
- Añadidas plantillas de layout y estética homogénea de cards/chips sin alterar la lógica de métricas, ApexCharts ni el modo lista.
[2026-07-03] Clientes / Portal: las cuentas portal pasan a considerarse permanentes. El listado deja de sincronizar todas las cuentas durante cada render, desaparecen el aviso recurrente y el control de activar/bloquear, y su lugar lo ocupa `Impersonar`, que abre el portal en nueva pestaña con contexto real de persona o empresa. La ruta oficial prepara/reactiva solo la cuenta objetivo y los endpoints staff de toggle quedan retirados.
[2026-07-03] Portal / Compatibilidad de datos: corregido el 500 al preparar cuentas en instalaciones con drift que conservan `client_portal_accounts.login_username NOT NULL`. El sincronizador detecta esa columna heredada y replica el correo internamente; `portal_impersonate.php` captura fallos de preparación y redirige con feedback controlado.
- 2026-07-03: `tareas` ahora usa lookup AJAX para vincular leads/clientes desde el editor manteniendo entrada manual, y la navegación principal al módulo fuerza una vista base limpia (`reset_view=1`) para reducir casos donde el sidebar muestra actividad pero la lista queda vacía por estado persistido.
- 2026-07-03: `views/tareas.php` ya no considera filtros "activos" a parámetros neutros como `status=` o `label_id=0`. Esto evita falsos vacíos en la tabla cuando la consulta enriquecida falla o vuelve vacía y el módulo debía recuperar la vista base con tareas reales.
- 2026-07-03: `views/media_elfinder.php` deja de ser una vista aislada con hero + iframe y pasa al estándar de dashboards core: layout editable por usuario (`media_dashboard_v1`), cards curvos homogéneos, KPIs del repositorio, ApexCharts para formatos/acceso, actividad reciente y el iframe de elFinder encapsulado como widget operativo sin perder el contexto por entidad.
- 2026-07-03: `views/tareas.php` deja de depender de la consulta enriquecida para la vista base sin filtros y pasa a reutilizar la consulta simple del sidebar como fuente primaria. Con ello se corrige el desfase donde el flyout mostraba tareas recientes pero la tabla principal quedaba vacía. También se arregla `reset_view` para limpiar de verdad las preferencias persistidas de tareas.

- 2026-07-03: iews/tareas.php incorpora un segundo fallback de consulta (	areas_view_fetch_minimal_tasks) para que la tabla principal no dependa por completo de joins/catàlogos auxiliares. También se mejora el modal de tarea para sugerir clientes y leads desde la DB incluso al enfocar, manteniendo la entrada manual cuando aún no existe relación formal.
- 2026-07-04: `views/tareas.php` pasa a guardar tareas del modal mediante `fetch` controlado a la variante `ajax=1` y luego fuerza recarga del módulo. Con eso desaparece el escenario en que una tarea quedaba creada en DB y visible en el flyout del sidebar, pero la lista principal permanecía congelada o mostraba la respuesta JSON en bruto.
2026-07-04
- Tareas: el guardado web y API ahora resuelve cliente/lead reales aunque se escriban manualmente en el campo, enlazando por id, nombre, email o teléfono si existe coincidencia única.
- Tareas: si no existe una ficha coincidente, la relación manual se conserva en `related_client_name` / `related_prospect_name` sin romper el guardado.
- Tareas: corregido el submit del modal para sincronizar cliente/lead antes de enviar, evitando respuestas `ok:true` con relación no vinculada por no haber perdido foco.
- Tareas: la clonación de tareas mantiene también relaciones manuales cuando no había un ID enlazado.
- Diagnóstico: la vista principal de tareas renderiza correctamente incluso entrando con `task_id` obsoleto; el desfase del sidebar lateral se localiza en otro widget/fuente de actividad y no en `views/tareas.php`.
- 2026-07-04: el shell ClickUp ya no conserva accesos recientes obsoletos de tareas al entrar al módulo. `admin.php` fuerza refresco del sidebar lateral cuando la navegación HTMX abre `view=tareas`, amplía el refresco automático a mutaciones `PUT/PATCH/DELETE`, y todos los accesos operativos de tareas vuelven a entrar por `modo=lista&reset_view=1` para evitar listas vacías o deep-links con `task_id` heredado.
- 2026-07-04: el refresco del sidebar ClickUp preserva y reabre el flyout activo tras el swap. Esto endurece especialmente `tareas`, donde el panel lateral ya no queda mostrando actividad reciente vieja por simple persistencia del DOM mientras el módulo principal sí se ha recargado.
- 2026-07-04: el flyout de `tareas` en ClickUp se revalida automáticamente al abrirse, con throttling y protección anti-bucle. Con ello el lateral no depende solo de mutaciones previas o navegación para dejar de enseñar tareas recientes obsoletas.
- 2026-07-04: las mutaciones de tareas hechas por `fetch` refrescan explícitamente el shell (`sidebarActualizado`). Así el sidebar ClickUp y la lista principal dejan de divergir al crear, editar, clonar, borrar o cambiar estado desde el propio módulo.
- 2026-07-04: el listado de tareas ahora detecta y comunica el vacío inconsistente. Si hay registros brutos en `tasks` pero la hidratación de la vista falla o el estado guardado la deja vacía, el usuario ve una alerta diagnóstica y puede restablecer la vista desde la propia tabla.
- 2026-07-04: ese estado diagnóstico de tareas ahora incluye una muestra real de tareas brutas detectadas (id, título, estado), para contrastar visualmente el contenido del sidebar con la fuente simple que el sistema sí está leyendo.

- 2026-07-04: Sidebar ClickUp de tareas refresca de forma fiable al abrir el flyout. Se evita que quede HTML antiguo con tareas o rutas desactualizadas por una escucha inconsistente entre window y document.body para crm-sidebar-revalidate.
[2026-07-04] Energía / Desinstalación: corregido el orden destructivo de MySQL y SQLite para eliminar `mod_energia_desbloqueos` antes de `mod_energia_contratos`. Se evita el error FK 1451 tras las migraciones de revisión de duplicados y ambos uninstall vuelven a cubrir las 13 tablas vigentes.
[2026-07-04] Energía / Esquema autónomo: corregida la detección de columnas en MariaDB mediante `information_schema`; Liquidaciones y Desbloqueos dejan de pedir migraciones ya instaladas y se neutraliza la terminología heredada del módulo.
[2026-07-04] Notas / Cuadrícula: ocultado el scrollbar interno espurio de GridStack que aparecía como una línea vertical junto a las tarjetas rotadas, manteniendo intacto el desplazamiento interno.
[2026-07-04] Notas / Preferencia de vista: Lista y Cuadrícula guardan la selección en `localStorage` y la restauran automáticamente al volver al módulo.
[2026-07-04] Notas / Dashboard estable: corregido el contrato de configuración con `CRMCharts`, montaje diferido hasta layout visible y preferencia de vista espejada en cookie para evitar la segunda carga HTMX y los errores `NaN` de ApexCharts.
[2026-07-04] Notas / ApexCharts: retirados los marcadores de formatter serializados `__crm_int__` en Origen y Tendencia; se usa `decimalsInFloat: 0`, evitando que Apex intente ejecutar una cadena como función.
[2026-07-04] Notas / Lista: el título de cada nota abre el mismo modal flotante de vista previa usado por la cuadrícula; se cierra con su control o pulsando el fondo.
[2026-07-04] Core / Spotlight: auditoría y actualización integral. Las notas navegan por ID y abren el objetivo exacto; clientes, leads, tareas y tickets usan detalle estable; se añaden Medios, Intranet, Pizarras, Propuestas/Presupuestos, Campañas Email y Reservas/Citas a la búsqueda global y al modo comando.
[2026-07-04] CoreChat / foundation: se crea la capa estructural del chat interno del CRM con tablas propias de canales, miembros, topics, mensajes, menciones, links de entidad, notificaciones, eventos y agentes. El shell incorpora launcher flotante global y vista `admin.php?view=corechat`.
[2026-07-04] CoreChat / Tiptap: el composer del chat deja de ser mockup y pasa a montar editor enriquecido real con bundle local. Ya existe bootstrap inicial, seed mínima operativa, detalle de topic, lookup unificado de menciones y persistencia inicial de mensajes con relaciones a tareas/notas/usuarios.
[2026-07-04] CoreChat / reactividad base: se activa `chat_events` para topics y un endpoint `events_since` para polling incremental. Cada `message_post` emite `message.posted`; el shell del chat refresca el topic en segundo plano y rehidrata estados de mención sin recargar la vista completa.
[2026-07-04] Core / motor de temas v2: se introduce un contrato de Design Tokens versionado con validación segura, herencia de presets, resolución de referencias, detección de ciclos y compilación determinista a variables CSS. Los 28 temas existentes se adaptan automáticamente al documento v2 mientras `admin.php` mantiene intactos sus aliases legacy; la salida nueva aún no se activa visualmente en el shell.
[2026-07-04] Core / presets y laboratorio de temas v2: el motor incorpora siete familias estructurales diferenciadas y una preview autenticada/aislada que combina paletas existentes con recipes de layout sin modificar preferencias. El shell puede publicar `--ds-*` bajo `THEME_DESIGN_SYSTEM_V2_ENABLED`, desactivado por defecto para preservar la interfaz vigente.
[2026-07-04] Core / tema canónico v2: se incorpora `Atlas Command 2.0` (`atlas-command`) como referencia completa para crear temas nativos o migrar temas legacy. Declara foundations, semántica, componentes, recipes y layouts, mantiene aliases compatibles con el selector actual y compila más de 300 variables de diseño.
[2026-07-04] Core / Theme Runtime v2: el shell y las primitives compartidas empiezan a consumir Design Tokens v2 de forma real. Atlas Command activa navegación, superficies, controles, cards, tablas, overlays, feedback, uploads, CoreChat y charts mediante un adaptador global; los temas legacy quedan excluidos y existe rollback por `THEME_DESIGN_SYSTEM_V2_ENABLED=0`.
[2026-07-04] Core / layout estructural por tema: Atlas Command deja de ser una simple capa cromática en el dashboard. Los widgets declaran tipo y tono semánticos, el tema controla orden, spans, jerarquía y composición responsive, y el usuario puede alternar entre `Tema` y `Personal` sin perder su layout guardado.
[2026-07-05] Store Builder / MVP comercial: el módulo deja la fase de landing demo y pasa a soportar catálogo staff, ajustes comerciales de tienda, storefront público con ficha por `slug`, checkout real vía Payments Core y persistencia comercial propia (`mod_store_builder_orders` + `mod_store_builder_order_items`) enlazada con `payment_orders`.
[2026-07-05] Store Builder / pedidos staff: se incorpora la vista interna `store_builder_orders` y el contrato `list_orders`, permitiendo leer pedidos comerciales del módulo, sus líneas y su sincronización básica de estado contra `payment_orders` sin mover la verdad financiera fuera del core.
[2026-07-05] Store Builder / portada curada: la configuración del módulo ya permite seleccionar manualmente productos y categorías para home (`home_product_ids`, `home_category_ids`), y el storefront respeta ese orden antes de caer al criterio automático por `featured`.
[2026-07-05] Store Builder / búsqueda pública: el storefront añade barra de búsqueda y ordenación por query string (`q`, `sort`), filtrando el catálogo visible sin crear una API pública nueva ni romper el alias `tienda`.
[2026-07-05] Store Builder / pedidos UI: la bandeja staff de pedidos se rehace sobre Alpine con filtros vivos, KPIs y detalle expandible, alineando el módulo con el stack visual del core en lugar de un render JS más básico.
[2026-07-05] Store Builder / catálogo UI: la consola staff de catálogo se rehace sobre Alpine con KPIs, filtros vivos, cards operativas y modales conectados a un estado único, sustituyendo el render manual previo y acercando el módulo al lenguaje visual del core.
[2026-07-05] Store Builder / ficha de pedido staff: el módulo añade `save_order_staff` y campos propios de seguimiento interno (`staff_status`, `internal_notes`), permitiendo trabajar la preparación/comunicación comercial sin contaminar el estado financiero real de `payment_orders`.
[2026-07-05] Store Builder / cliente CRM + portal: el checkout deja de crear solo pedido comercial y pasa a resolver o crear comprador real en `clients`, sincronizando `client_portal_accounts` y asociando `mod_store_builder_orders.client_id`. El módulo añade además `router.php?public_alias=tienda/pedidos` para que el cliente siga sus compras con el mismo acceso del portal, y un panel `client.profile.panels` en la ficha CRM para ver pedidos de tienda por cliente.
[2026-07-05] Store Builder / checkout visual CRM-first: el carrito público deja de disparar cobro directo desde un drawer mínimo y pasa a un checkout de página completa (`router.php?public_alias=tienda&checkout=1`) con dos caminos de identidad: login de cliente CRM vía portal y alta rápida enlazada a la compra. El endpoint público añade intents auxiliares `portal_login`, `portal_logout` y `customer_status` para soportar esa UX sin salir del storefront.
[2026-07-05] Store Builder / checkout con direcciones y envío MVP: el checkout público ya no envía solo nombre/email+carrito. Ahora captura dirección de envío, facturación opcional, teléfono/NIF/notas y un método de entrega calculado desde ajustes del módulo. `mod_store_builder_orders` amplía su snapshot comercial (`customer_phone`, subtotal, envío, método, direcciones, notas) mientras el cliente master sigue viviendo en `clients` y el cobro real sigue en `payment_orders`.
[2026-07-05] Store Builder / postventa visible: la bandeja staff `store_builder_orders`, el área pública autenticada `router.php?public_alias=tienda/pedidos` y el panel resumido de cliente CRM ya exponen el snapshot comercial del pedido (subtotal, envío, método de entrega, direcciones y notas del comprador). El módulo gana trazabilidad operativa sin mover la verdad financiera fuera de `payment_orders`.
[2026-07-04] Core / Theme Studio versionado: la selección local de temas se sustituye por una biblioteca única capaz de migrar manualmente legacy a borrador v2, editar foundations/recipes/layouts, previsualizar, publicar sobre el mismo slug y restaurar versiones. Toda publicación archiva primero el tema anterior y los artefactos privados quedan fuera de acceso HTTP.
[2026-07-05] CoreChat / topics compartidos con cliente: el modelo deja de inferir acceso externo desde menciones y pasa a persistirlo explícitamente. `chat_topics` añade `audience_scope`, `shared_client_id`, `shared_by_user_id` y `shared_at`; nace `chat_topic_client_participants`; y `topic_create` ya permite crear topics `internal` o `client_shared` con cliente seleccionado.
[2026-07-05] CoreChat / portal cliente: `portal.php?view_section=chat` ya permite a un cliente ver y responder topics `client_shared` en los que participa. `chat_messages.actor_type` admite `client`, `_common.php` hidrata actor desde `clients` y el flujo base staff <-> cliente queda operativo sin reutilizar los endpoints staff del router.
[2026-07-05] Core / Automatizaciones / Ticket nuevo autónomo: la ingestión IMAP deja de limitarse a crear/actualizar filas y pasa a emitir eventos reales `ticket.created` y `ticket.customer_replied` hacia `TriggerEngine`, con contexto rico (`ticket_message`, `ticket_client_email`, `ticket_department`, `ticket_source`, `client_id`, `created_by_user_id`, `guest_*`). Nace además el trigger base `Sistema: triage ticket nuevo` como playbook `run_escalation` editable: campana interna, acuse de recibo por email y tarea diferida de revisión. `configuracion_triggers` refleja ya ese engranaje madre y expone sus tokens reales.
[2026-07-05] Core / Automatizaciones / Cliente reitera ticket: se añade el trigger base `Sistema: escalar respuesta de cliente en ticket` sobre `ticket.customer_replied`, también como `run_escalation` editable. El playbook madre deja campana inmediata, push diferido y tarea de respuesta si el equipo sigue sin actuar. La vista de automatizaciones base incorpora además su ficha y preset visual para que soporte no dependa de hardcodes ni de memoria humana.
[2026-07-05] Core / Automatizaciones / Cierre vigilado de tickets: `TriggerEngine` permite ya que los pasos diferidos de un playbook rehidraten el estado actual del ticket antes de actuar y se auto-anulen si el estado ya no coincide. Sobre esa base nace `Sistema: seguimiento tras respuesta de staff en ticket` para `ticket.staff_replied`, con recordatorio a 24h y tarea a 48h solo si el ticket sigue en `answered_staff`. `TicketService` alinea además el payload de `ticket.staff_replied` con prioridad, departamento, source, owner y guest data para que el engranaje sea editable y consistente.
[2026-07-06] Core / Tickets IMAP / Owner automático: la ingesta IMAP deja de crear tickets huérfanos. `src/Mail/imap_ticket_ingest.php` resuelve ya `created_by_user_id` reutilizando el último owner activo detectado para el cliente en tickets, interacciones, tareas o notas, y solo si no encuentra nadie cae al nuevo ajuste `imap_default_owner_user_id`. `configuracion_general` añade ese fallback visible y los replies sobre tickets antiguos sin owner pueden backfillear responsable antes de disparar automatizaciones.
[2026-07-06] Core / Tickets IMAP / Routing por reglas: la asignación automática de owner gana una capa explícita editable. `configuracion_general` expone `imap_owner_rules_json` y `imap_ticket_ingest.php` evalúa reglas ordenadas por `department`, `from_email`, `from_domain`, `subject_contains` y `client_id` antes de caer al histórico del cliente o al fallback. El routing de soporte deja de depender solo de memoria operativa y pasa a ser ajustable sin hardcodes.
[2026-07-06] Core / Tickets / Trazabilidad visible de owner: `mod_tickets` incorpora `owner_assignment_source` y `owner_assignment_note` para persistir por qué se asignó un responsable IMAP. `tickets_view` muestra ya responsable, origen de asignación (`Regla IMAP`, `Histórico cliente`, `Fallback IMAP`) y detalle breve. La automatización deja rastro legible para soporte y auditoría operativa.
[2026-07-06] Core / Tickets / Trazabilidad operativa en bandeja: el listado `views/tickets.php` deja de ocultar la lógica de routing y enseña bajo el asunto el responsable detectado y la vía de asignación (`Regla IMAP`, `Histórico`, `Fallback`). Soporte puede entender desde la bandeja qué ticket nació bien encaminado y cuál cayó por red de seguridad sin abrir cada detalle.
[2026-07-06] Core / ApexCharts / Wrapper robusto: `assets/js/core-charts.js` corrige un fallo estructural del adaptador común. El sistema ya no asume que todas las vistas definen `type` y `height` en raíz; resuelve también `chart.type` y `chart.height`, sanea `xaxis.categories` anidadas y evita que configs Apex nativas de tipo donut/radial/polar se interpreten como series axiales. Se elimina así una fuente común de errores `Cannot read properties of undefined (reading 'toString')` al entrar en dashboards y paneles con charts heterogéneos.
- Fecha: 2026-07-06
- Area(s): Core / API / Agentes IA / Memoria remota
- Impacto funcional:
  - la superficie agentic del CRM deja de ser solo `capabilities + actions` y gana una capa de conocimiento vivo del tenant consumible por API.
  - nacen los contratos `runtime-profile`, `knowledge`, `knowledge/sections`, `knowledge/changes`, `instructions.md` y `agent/memory`.
  - el CRM persiste ya perfiles de agente, secciones de conocimiento, snapshots renderizados, memoria remota de trabajo y trazabilidad específica de lecturas/escrituras agentic.
  - cada acción agentic confirmada puede dejar ahora huella compacta en memoria remota para ayudar a evitar repeticiones y a mantener continuidad entre decisiones del agente.
- Contratos afectados:
  - `GET /api/v1/agent/runtime-profile`
  - `GET /api/v1/agent/knowledge`
  - `GET /api/v1/agent/knowledge/sections/{section}`
  - `GET /api/v1/agent/knowledge/changes`
  - `GET /api/v1/agent/instructions.md`
  - `GET|POST /api/v1/agent/memory`
- Archivos clave:
  - `api/index.php`
  - `api/resources/AgentResource.php`
  - `api/resources/CapabilitiesResource.php`
  - `api/openapi.json`
  - `src/Agent/AgentKnowledgeService.php`
  - `src/Agent/AgentMemoryService.php`
  - `src/Agent/AgentProfileRegistry.php`
  - `db/migrations/mysql/20260706_000106_add_agent_knowledge_and_memory.sql`
  - `db/migrations/sqlite/20260706_000106_add_agent_knowledge_and_memory.sql`
- Siguiente paso recomendado:
  - aplicar migración `000106`, probar una API key con scopes `agent:read` y `agent:memory:write`, y luego abrir la siguiente fase: UI de administración `Agentes IA` y ampliación de acciones canónicas.

- Fecha: 2026-07-06
- Area(s): Core / Admin / Agentes IA / Operación staff
- Impacto funcional:
  - `Configuración` incorpora una nueva sección `Agentes IA` dentro del shell admin.
  - staff puede ya crear y editar `agent_profiles`, enlazar `api_keys` a perfiles concretos con `agent_name`, y mantener desde interfaz los bloques persistidos de `agent_knowledge_sections`.
  - la misma vista expone preview vivo de `runtime-profile` e `instructions.md` usando una API key real seleccionable, además de memoria remota y actividad agentic recientes.
- Archivos clave:
  - `views/configuracion_agentes.php`
  - `views/configuracion.php`
  - `admin.php`
  - `router.php`
- Siguiente paso recomendado:
  - validar visualmente la nueva sección, enlazar una key real a un perfil y comprobar que el preview refleja los cambios de conocimiento antes de ampliar acciones agentic y permisos finos.

- Fecha: 2026-07-06
- Area(s): Core / API / Agentes IA / Acciones canónicas
- Impacto funcional:
  - la superficie agentic deja de quedarse en tareas/notas/calendario y gana comandos de negocio inmediatos para CRM:
    - `create_client`
    - `create_prospect`
    - `convert_prospect`
    - `reply_ticket`
    - `close_ticket`
    - `reopen_ticket`
  - `AgentActionService` reutiliza ya `ClientService`, `ProspectService` y `TicketService`, reduciendo dependencia de rutas HTMX o SQL disperso para estas operaciones.
  - la memoria automática del agente deja resúmenes más semánticos tras mutaciones y clasifica ciertos resultados como `ticket_outcome` o `crm_entity_outcome`.
- Archivos clave:
  - `src/Agent/AgentActionService.php`
  - `src/Agent/AgentManifestRegistry.php`
  - `src/Agent/AgentMemoryService.php`
  - `PROMPTS/docs/API.md`
- Siguiente paso recomendado:
  - validar por HTTP real estas nuevas acciones con una API key de alcance adecuado y decidir qué acciones deben exigir confirmación reforzada según perfil de agente.

- Fecha: 2026-07-06
- Area(s): Core / API / Agentes IA / Gobernanza de acciones
- Impacto funcional:
  - la policy de confirmación definida en `agent_profiles.confirmation_policy_json` pasa a aplicarse en tiempo de ejecución sobre `POST /api/v1/agent/actions/{action}`.
  - `agent/capabilities`, `agent/runtime-profile` y el markdown de instrucciones exponen ya `requires_confirmation` por acción, alineando descubrimiento y ejecución.
  - una acción sensible sin confirmación explícita ya no muta estado: responde `409` con una pista contractual para reenviar el payload con `confirmed: true`.
- Contratos afectados:
  - `GET /api/v1/agent/capabilities`
  - `GET /api/v1/agent/runtime-profile`
  - `GET /api/v1/agent/instructions.md`
  - `POST /api/v1/agent/actions/{action}`
- Archivos clave:
  - `src/Agent/AgentProfileRegistry.php`
  - `api/resources/AgentResource.php`
  - `src/Agent/AgentKnowledgeService.php`
  - `PROMPTS/docs/API.md`
- Siguiente paso recomendado:
  - probar por HTTP real una acción sensible sin confirmación y con confirmación para dejar cerrado el flujo completo de gobierno agentic.

- Fecha: 2026-07-06
- Area(s): Core / API / Agentes IA / Memoria remota
- Impacto funcional:
  - la memoria automática de outcomes deja de crecer de forma ciega ante reintentos idénticos del agente.
  - `AgentMemoryService` refresca ahora la entrada existente cuando la misma API key repite el mismo outcome sobre la misma entidad y el mismo tipo de memoria.
  - el agente conserva continuidad útil (`updated_at`, detalle y expiración al día) sin llenar `agent_memory_entries` de filas redundantes para el mismo estado operativo.
- Archivos clave:
  - `src/Agent/AgentMemoryService.php`
  - `PROMPTS/docs/API.md`
- Verificación:
  - `php -l src/Agent/AgentMemoryService.php`
  - prueba HTTP real local con `close_ticket` repetido dos veces sobre el mismo ticket: solo una entrada `Ticket #2 cerrado.` en memoria remota, actualizada en la segunda ejecución.
- Siguiente paso recomendado:
  - añadir una capa de lectura recomendada o cooldown semántico para que el propio agente use esta memoria compacta antes de repetir mutaciones sobre la misma entidad.

- Fecha: 2026-07-06
- Area(s): Admin UX / Configuración / Agentes IA
- Impacto funcional:
  - la pantalla `configuracion_agentes` pasa de una composición monolítica a una navegación por pestañas pensada para usuarios comunes del CRM.
  - el contenido se separa en cinco áreas claras: `Resumen`, `Perfiles`, `Conocimiento`, `Preview` y `Actividad`.
  - los formularios y acciones HTMX existentes no cambian de contrato; solo mejora la jerarquía visual y la localización de tareas.
  - la vista recuerda la última pestaña activa en recargas parciales, reduciendo fricción al guardar cambios consecutivos.
- Archivos clave:
  - `views/configuracion_agentes.php`
- Verificación:
  - `php -l views/configuracion_agentes.php`
- Siguiente paso recomendado:
  - revisar la interacción real en navegador y ajustar microcopys o pestaña por defecto según el comportamiento de usuarios administrativos no técnicos.

- Fecha: 2026-07-06
- Area(s): Core / API / Agentes IA / Verificación operativa
- Impacto funcional:
  - el repositorio gana `bin/agent_smoke.php` como smoke test reproducible del plano agentic.
  - el runner valida de punta a punta `capabilities`, `runtime-profile`, `instructions.md`, confirmación de acciones sensibles, `reply_ticket`, `convert_prospect`, creación de prospecto y escritura/lectura de memoria remota.
  - la ejecución se aísla ahora de side effects no deterministas del tenant con dos flags de runtime:
    - `CRM_DISABLE_OUTBOUND_EMAIL=1`
    - `CRM_DISABLE_TRIGGERS=1`
    - `CRM_DISABLE_MODULE_HOOKS=1`
  - con ello el smoke comprueba la API agentic real y la persistencia operativa sin disparar correos, automatizaciones externas ni hooks modulares configurables por cliente.
  - la prueba usa una API key efímera enlazada temporalmente al perfil activo, siembra ticket/prospectos temporales cuando hacen falta y limpia después todos los residuos operativos para no contaminar datos reales.
- Archivos clave:
  - `bin/agent_smoke.php`
  - `src/Application/Service/TicketService.php`
  - `src/Tickets/ticket_notifications.php`
  - `src/Application/Service/ProspectService.php`
- Verificación:
  - `php -l src/Application/Service/TicketService.php`
  - `php -l src/Tickets/ticket_notifications.php`
  - `php -l src/Application/Service/ProspectService.php`
  - `php -l bin/agent_smoke.php`
  - `php bin/agent_smoke.php`
  - resultado validado:
    - `close_ticket` sin confirmación -> `409`
    - `close_ticket` con confirmación -> `200`
    - `reply_ticket` sin confirmación -> `409`
    - `reply_ticket` con confirmación -> `200`
    - `convert_prospect` sin confirmación -> `409` en el perfil actual
    - `convert_prospect` con confirmación -> `200`
    - `create_prospect` -> `201`
    - `agent/memory` write/read -> `201/200`
- Siguiente paso recomendado:
  - decidir si esta verificación segura entra en CI/release checklist y si conviene optimizar su latencia o mantener otra variante de staging con triggers y hooks reales habilitados.

- Fecha: 2026-07-06
- Area(s): Core / API / Agentes IA / Navegación y descubrimiento
- Impacto funcional:
  - la Agent API deja de servir solo para acciones y conocimiento estático, y gana una capa de navegación total del CRM orientada a agentes externos.
  - se añade `GET /api/v1/agent/workspace`, que expone:
    - superficies core navegables del CRM,
    - rutas UI y API por área,
    - tipos de entidad y acciones comunes disponibles para la key,
    - módulos activos y su `agent_manifest` o `legacy_discovery`.
  - se añade `GET /api/v1/agent/search`, que unifica búsqueda transversal sobre dominios core (`clients`, `prospects`, `users`, `tasks`, `notes`, `calendar_events`, `tickets`, `media`, `whiteboards`, `commercial_documents`, `email_campaigns`, `booking_reservations`, etc.).
  - los resultados de búsqueda ya aterrizan al agente en superficies reales con `canonical_url`, `preview_url` y `ui_visible_in`, reduciendo la necesidad de instrucciones específicas por tenant para “moverse” por el CRM.
  - la nueva capa mantiene el modelo de acceso único:
    - `agent:read` para descubrir y leer,
    - scopes write y confirmación por perfil para mutar.
- Archivos clave:
  - `src/Agent/AgentWorkspaceService.php`
  - `api/resources/AgentResource.php`
  - `api/index.php`
  - `bin/agent_smoke.php`
  - `PROMPTS/docs/API.md`
  - `PROMPTS/proyectotecnico.txt`
- Verificación:
  - `php -l src/Agent/AgentWorkspaceService.php`
  - `php -l api/resources/AgentResource.php`
  - `php -l api/index.php`
  - `php -l bin/agent_smoke.php`
  - prueba HTTP local aislada:
    - `GET /api/v1/agent/workspace` => `200`, `10` superficies core, incluye `clients`
    - `GET /api/v1/agent/search?q=sergio&domains=clients,prospects,tickets&limit=5` => `200`, resultados reales en `clients`
- Siguiente paso recomendado:
  - decidir si se amplía aún más la lectura agentic con recursos específicos adicionales o si se prioriza la UX staff que explique este modelo de acceso único a administradores no técnicos.

- Fecha: 2026-07-06
- Area(s): Core / API / Agentes IA / Contexto de entidades
- Impacto funcional:
  - la capa agentic gana `GET /api/v1/agent/entities/{entity_type}/{id}` como endpoint canónico de apertura contextual.
  - el agente ya no depende solo de `workspace + search + show` dispersos: puede abrir una entidad core y recibir en una sola respuesta:
    - resumen operativo,
    - acciones sugeridas filtradas por scopes/perfil,
    - enlaces relacionados,
    - insights compactos,
    - memoria remota reciente sobre esa entidad.
  - cobertura inicial implementada para:
    - `client`
    - `prospect`
    - `ticket`
    - `task`
    - `note`
    - `calendar_event`
  - `agent/workspace` actualiza además su flujo recomendado para empujar al agente a consultar `agent/entities` antes de ejecutar mutaciones.
- Archivos clave:
  - `src/Agent/AgentWorkspaceService.php`
  - `api/resources/AgentResource.php`
  - `api/index.php`
  - `bin/agent_smoke.php`
  - `PROMPTS/docs/API.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
  - `PROMPTS/proyectotecnico.txt`
- Verificación:
  - `php -l src/Agent/AgentWorkspaceService.php`
  - `php -l api/resources/AgentResource.php`
  - `php -l api/index.php`
  - `php -l bin/agent_smoke.php`
  - prueba HTTP local aislada con key temporal:
    - `GET /api/v1/agent/entities/prospect/{id}` => `200`
    - `entity_type = prospect`
    - `suggested_actions = 4`
    - `recent_memory_count = 1`

- Fecha: 2026-07-06
- Area(s): Core / API / Agentes IA / Navegación relacional
- Impacto funcional:
  - la Agent API gana `GET /api/v1/agent/related/{entity_type}/{id}/{collection}` como segunda capa de navegación tras `agent/entities`.
  - el agente puede recorrer ya relaciones inmediatas relevantes sin volver a búsquedas libres:
    - clientes: notas, interacciones, tareas, tickets, staff asignado
    - prospectos: interacciones, etiquetas, tareas, notas
    - tickets: mensajes y tags
    - tareas: subtareas, hilo, asignados y etiquetas
    - notas: tags y media
    - eventos: invitees y participants
  - esto reduce el acoplamiento del agente a tablas o endpoints internos del CRM y consolida más el modelo de acceso único.
- Archivos clave:
  - `src/Agent/AgentWorkspaceService.php`
  - `api/resources/AgentResource.php`
  - `api/index.php`
  - `bin/agent_smoke.php`
  - `PROMPTS/docs/API.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
  - `PROMPTS/proyectotecnico.txt`
- Verificación:
  - `php -l src/Agent/AgentWorkspaceService.php`
  - `php -l api/resources/AgentResource.php`
  - `php -l api/index.php`
  - `php -l bin/agent_smoke.php`
  - prueba HTTP local aislada con ticket temporal:
    - `GET /api/v1/agent/related/ticket/{id}/messages?limit=10` => `200`
    - `collection = messages`
    - `count = 1`
    - `has_reply = true`
- Fecha: 2026-07-06
- Area(s): Core / Seguridad / Modulos publicos
- Impacto funcional:
  - se añade el helper core `app_require_same_origin_for_public_write()` para cerrar de forma uniforme los `POST/PUT/PATCH/DELETE` de endpoints publicos HTML del CRM.
  - las landings publicas con formulario de `Colaboradores`, `landing_builder`, `mascotas` y `modulo-prueba` rechazan ya envios cruzados antes de tocar BD.
  - los endpoints demo de `Colaboradores`, `mascotas` y `modulo-prueba` dejan de depender del bootstrap implícito del `router`: cargan ya `db/helpers` por sí mismos cuando hace falta y responden `405` si se invoca un método no previsto.
  - `wp_connector/webhook`, `horeca/menu`, `inventario/status`, `correduria_seguros/status` y `correduria_seguros/portal` pasan también a autocontrolar el método HTTP permitido en el propio archivo, cerrando el bypass por acceso directo fuera del router.
  - se mantiene separado el modelo de seguridad: formularios navegador => `Same-Origin`; webhooks/maquina-a-maquina => firma o autenticacion propia.
- Archivos clave:
  - `helpers.php`
  - `modules/Colaboradores/public/landing.php`
  - `modules/landing_builder/public/landing.php`
  - `modules/mascotas/public/landing.php`
  - `modules/modulo-prueba/public/landing.php`
  - `modules/EXTERNAL_DEV_GUIDE.md`
- Verificación:
  - `php -l helpers.php`
  - `php -l modules/Colaboradores/public/landing.php`
  - `php -l modules/landing_builder/public/landing.php`
  - `php -l modules/mascotas/public/landing.php`
  - `php -l modules/modulo-prueba/public/landing.php`
  - prueba runtime local con `POST` cruzado simulado sobre landings públicas => `Peticion rechazada (Same-Origin).`
- Automatización añadida:
  - nuevo script `scripts/audit_public_endpoints.php` que cruza `manifest.json > public_endpoints` con `modules/*/public/*.php` y falla si detecta:
    - archivos públicos sin declarar,
    - endpoints declarados sin archivo,
    - mutaciones sin señal contractual visible (`Same-Origin`, firma, token, API key o sesión).
  - el mismo barrido ha dejado ya alineados manifests y públicos del core actual: `29` archivos / `29` endpoints declarados.
- Siguiente paso recomendado:
  - seguir auditando el resto de `public/*.php` y callbacks externos para decidir si requieren solo lectura, `Same-Origin`, firma HMAC o auth por token.
- Fecha: 2026-07-06
- Area(s): Modulos / Imprenta Ops / Scaffold inicial
- Impacto funcional:
  - se crea el nuevo módulo externo `imprenta_ops` como base desinstalable para la futura operativa de imprenta.
  - esta primera pasada no introduce cálculo real todavía; fija el contrato modular, la navegación y el dominio propio mínimo del módulo.
  - el módulo añade mounts reales al shell del CRM:
    - `sidebar.main`
    - `dashboard.widgets`
    - `admin.settings.modules`
  - se documenta además una decisión estructural importante:
    - `imprenta_ops` no duplica clientes/prospectos/propuestas del CRM,
    - pero sí tendrá stock técnico, máquinas, materiales y operativa propia porque esa semántica no encaja en un inventario genérico.
- Archivos clave:
  - `modules/imprenta_ops/manifest.json`
  - `modules/imprenta_ops/README.md`
  - `modules/imprenta_ops/BITACORA.md`
  - `modules/imprenta_ops/CHANGELOG.md`
  - `modules/imprenta_ops/db/install.mysql.sql`
  - `modules/imprenta_ops/db/install.sqlite.sql`
  - `modules/imprenta_ops/views/*.php`
- Siguiente paso recomendado:
  - convertir el mockup en una primera entidad real `trabajo_tecnico` con detalle editable y contrato claro de vinculación opcional a cliente, prospecto y propuesta.
- Fecha: 2026-07-06
- Area(s): Core / API / Agentes IA / Navegación profunda
- Impacto funcional:
  - `agent/entities/{entity_type}/{id}` ahora publica `related_collections` para que un agente sepa, sin heurísticas externas, qué colecciones puede abrir sobre la entidad actual.
  - `agent/related/{entity_type}/{id}/{collection}` deja de exponer solo filas crudas y pasa a devolver items normalizados y navegables.
  - los items no canónicos, como mensajes, tags, labels, subtareas o asignaciones, incluyen `navigation_target` para anclar el siguiente salto del agente dentro del CRM.
- Archivos clave:
  - `src/Agent/AgentWorkspaceService.php`
  - `bin/agent_smoke.php`
  - `PROMPTS/docs/API.md`
  - `PROMPTS/docs/RUTAS_CONTRATOS.md`
  - `PROMPTS/proyectotecnico.txt`
  - `PROMPTS/bitacora_sesion.txt`
- Verificación:
  - `php -l src/Agent/AgentWorkspaceService.php`
  - `php -l bin/agent_smoke.php`
  - `php -l api/resources/AgentResource.php`
  - verificación runtime focalizada con key temporal:
    - `agent/entities/prospect/{id}` => `related_collections` presente
    - `agent/related/ticket/{id}/messages` => item con claves normalizadas y `navigation_target.entity_type='ticket'`
- Riesgos / notas:
  - algunos `canonical_url` siguen siendo `null` en tipos virtuales porque no representan una entidad REST independiente; la navegación correcta en esos casos pasa por `navigation_target`.
  - persisten avisos de drift en migraciones ya aplicadas, ajenos a este cambio.
- Siguiente paso recomendado:
  - extender el mismo contrato de navegación a `booking_reservation`, `media`, `commercial_document` y `user`, o construir un `agent/graph` de vecindad para multi-salto controlado.
- Fecha: 2026-07-06
- Area(s): Core / API / Agentes IA / Hardening post-diagnóstico
- Impacto funcional:
  - `GET /agent/knowledge/sections/{section}` pasa a devolver también `rendered_markdown`, lo que elimina ambigüedad para agentes externos que consumen secciones aisladas.
  - el bootstrap agentic ya no referencia una sección inexistente: `memory_write_rules` ahora se construye siempre en el conocimiento base.
  - si un tenant recién desplegado aún no ha poblado secciones editables de Agentes IA, el sistema sigue exponiendo `tenant_working_rules` como fallback visible.
  - `create_task` alinea contrato y ejecución:
    - declara `assignee_ids` en capacidades,
    - valida usuarios,
    - persiste asignaciones en `task_assignments`.
  - `log_interaction` mejora interoperabilidad con agentes externos:
    - normaliza aliases en inglés como `call`, `meeting`, `visit`, `other`,
    - devuelve URL canónica útil sobre la interacción creada.
  - `AgentKnowledgeService` evita persistir snapshots cuando no hay `api_key_id` real, eliminando una rotura por FK en contextos sintéticos o tooling interno.
- Archivos clave:
  - `src/Agent/AgentKnowledgeService.php`
  - `src/Agent/AgentActionService.php`
  - `src/Agent/AgentManifestRegistry.php`
  - `src/Application/Service/ClientService.php`
  - `src/Application/Service/ProspectService.php`
  - `PROMPTS/docs/API.md`
- Verificación:
  - `php -l src/Agent/AgentKnowledgeService.php`
  - `php -l src/Agent/AgentActionService.php`
  - `php -l src/Agent/AgentManifestRegistry.php`
  - `php -l src/Application/Service/ClientService.php`
  - `php -l src/Application/Service/ProspectService.php`
- Riesgos / notas:
  - la verificación runtime profunda con registros temporales quedó limitada por diferencias de esquema de esta instalación concreta durante el seed manual, por lo que conviene repetir smoke en staging/productivo controlado tras despliegue.
- Siguiente paso recomendado:
  - abrir el siguiente bloque de producto agentic: edición de memoria (`PATCH/DELETE`), `origin_agent`, y `PATCH /agent/tenant/profile` para cerrar personalización por tenant.
- Fecha: 2026-07-07
- Area(s): Core / Correo operativo / IA agentica
- Impacto funcional:
  - nace un dominio core de correo operativo paralelo al pipeline histórico `IMAP -> tickets`, pensado para que Hermes/agentes trabajen sobre hilos internos y no sobre credenciales IMAP/SMTP remotas.
  - se crean bajo demanda las tablas:
    - `mailboxes`
    - `email_threads`
    - `email_messages`
    - `email_entity_links`
    - `email_sync_runs`
  - se añade sync IMAP incremental hacia ese dominio mediante:
    - `src/Mail/MailboxConfigService.php`
    - `src/Mail/ImapMailboxSyncService.php`
    - `src/Jobs/ImapMailboxSyncJob.php`
  - `OutboundEmailService` mantiene `outbound_email_logs` pero registra además el saliente en `email_messages`/`email_threads`.
  - `src/Mail/smtp_mailer.php` genera ya `Message-ID` y acepta `In-Reply-To` / `References` para threading futuro.
- Archivos clave:
  - `src/Mail/MailboxSchema.php`
  - `src/Mail/MailboxConfigService.php`
  - `src/Mail/EmailThreadService.php`
  - `src/Mail/EmailMessageService.php`
  - `src/Mail/EmailLinkingService.php`
  - `src/Mail/ImapMailboxSyncService.php`
  - `src/Jobs/ImapMailboxSyncJob.php`
  - `src/Mail/smtp_mailer.php`
  - `src/Application/Service/OutboundEmailService.php`
  - `PROMPTS/proyectotecnico.txt`
  - `PROMPTS/docs/CORE.md`
- Verificación:
  - `php -l` OK en todos los archivos nuevos y modificados del lote.
- Fecha: 2026-07-07
- Area(s): Core / Configuración / Correo / Observabilidad operativa
- Impacto funcional:
  - `Configuración > Correo` deja de ser solo un formulario técnico y pasa a exponer también el estado vivo del nuevo dominio de correo operativo.
  - se añade `src/Mail/MailMonitoringService.php` para leer de forma reutilizable:
    - últimas ejecuciones de `email_sync_runs`,
    - hilos recientes de `email_threads`.
  - la vista muestra ya:
    - telemetría del buzón proyectado,
    - sync manual IMAP,
    - histórico reciente de sincronizaciones,
    - hilos recientes persistidos por el core.
  - esto no crea todavía una bandeja de correo completa, pero sí una consola mínima para validar que Hermes/runtime están trayendo y registrando conversaciones reales.
- Archivos clave:
  - `src/Mail/MailMonitoringService.php`
  - `views/configuracion_general.php`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/proyectotecnico.txt`
- Verificación:
  - `php -l src/Mail/MailMonitoringService.php` => OK.
  - `php -l views/configuracion_general.php` => OK.
- Fecha: 2026-07-07
- Area(s): Core / Configuración / Correo / Detalle de hilos
- Impacto funcional:
  - la consola de `Configuración > Correo` puede abrir ya un hilo persistido y ver la conversación completa sin salir de la pantalla.
  - se amplía `MailMonitoringService` con lectura de:
    - detalle de thread,
    - mensajes de `email_messages`.
  - se añade el contrato interno:
    - `GET router.php?view=configuracion_general&action=mail_thread_detail&thread_id={id}`
  - la respuesta se consume desde `window.CorePines.openSlideover(...)`, manteniendo el patrón oficial del core en vez de crear un modal ad-hoc.
- Archivos clave:
  - `src/Mail/MailMonitoringService.php`
  - `router.php`
  - `views/configuracion_general.php`
  - `views/partials/mail_thread_slideover.php`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/proyectotecnico.txt`
- Verificación:
  - `php -l src/Mail/MailMonitoringService.php` => OK.
  - `php -l router.php` => OK.
  - `php -l views/configuracion_general.php` => OK.
  - `php -l views/partials/mail_thread_slideover.php` => OK.
- Fecha: 2026-07-07
- Area(s): Core / Configuración / Correo / UX operativa
- Impacto funcional:
  - `Configuración > Correo` se divide internamente en dos sub-vistas para no mezclar observabilidad con formulario técnico:
    - `Dashboard`
    - `Configuración`
  - el dashboard concentra:
    - estado del buzón,
    - sync manual,
    - sincronizaciones recientes,
    - hilos recientes.
  - la vista de configuración concentra:
    - SMTP,
    - IMAP,
    - reglas técnicas.
  - `Reglas de responsable IMAP` gana una guía visual pensada para cliente final:
    - explicación de campos,
    - notas de uso,
    - ejemplo JSON visible,
    - botón `Cargar demo`.
- Archivos clave:
  - `views/configuracion_general.php`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/proyectotecnico.txt`
- Verificación:
  - `php -l views/configuracion_general.php` => OK.
  - `php -l views/configuracion.php` => OK.
- Fecha: 2026-07-08
- Area(s): Core / Configuración / Correo / Reply sobre thread
- Impacto funcional:
  - el slideover de hilo en `Configuración > Correo` deja de ser solo lectura y permite responder sobre la conversación real.
  - el reply reutiliza `OutboundEmailService`, por lo que:
    - envía por SMTP central del CRM,
    - persiste la salida en `outbound_email_logs`,
    - la registra además dentro de `email_messages`/`email_threads`,
    - respeta `In-Reply-To` y `References` del hilo.
  - nuevo contrato interno:
    - `POST router.php?view=configuracion_general&action=mail_thread_reply`
  - `MailMonitoringService` mejora además la lectura de destinatarios serializados para que el detalle del hilo sea legible también en mensajes salientes.
- Archivos clave:
  - `src/Mail/MailMonitoringService.php`
  - `router.php`
  - `views/partials/mail_thread_slideover.php`
  - `views/configuracion_general.php`
  - `PROMPTS/docs/CORE.md`
  - `PROMPTS/proyectotecnico.txt`
- Verificación:
  - `php -l src/Mail/MailMonitoringService.php` => OK.
  - `php -l router.php` => OK.
  - `php -l views/partials/mail_thread_slideover.php` => OK.
  - `php -l views/configuracion_general.php` => OK.
- Fecha: 2026-07-08
- Area(s): Core / API / Agentes / Correo
- Impacto funcional:
  - el dominio de correo ya no queda limitado a la UI de configuración.
  - se abre una superficie REST mínima para agentes:
    - `GET /api/v1/mail/threads`
    - `GET /api/v1/mail/threads/{id}`
    - `POST /api/v1/mail/threads/{id}/reply`
  - Hermes puede:
    - listar hilos con paginación y filtros,
    - leer el detalle completo con mensajes,
    - responder usando el SMTP del CRM manteniendo `In-Reply-To` y `References`.
  - el manifiesto agentico incorpora:
    - `list_mail_threads`
    - `read_mail_thread`
    - `reply_mail_thread`
  - la resolución de scopes es compatible con claves heredadas:
    - `mailboxes:read` admite `emails:read`
    - `mailboxes:reply` admite `emails:send`
- Archivos clave:
  - `api/resources/MailThreadsResource.php`
  - `api/index.php`
  - `api/resources/CapabilitiesResource.php`
  - `src/Mail/MailMonitoringService.php`
  - `src/Agent/AgentActionService.php`
  - `src/Agent/AgentManifestRegistry.php`
  - `src/Agent/AgentProfileRegistry.php`
  - `src/Agent/AgentScopeResolver.php`
- Verificación:
  - `php -l api/resources/MailThreadsResource.php` => OK.
  - `php -l src/Mail/MailMonitoringService.php` => OK.
  - `php -l src/Agent/AgentActionService.php` => OK.
  - `php -l api/index.php` => OK.
  - `php -l api/resources/CapabilitiesResource.php` => OK.
  - `php -l src/Agent/AgentManifestRegistry.php` => OK.
  - `php -l src/Agent/AgentProfileRegistry.php` => OK.
  - `php -l src/Agent/AgentScopeResolver.php` => OK.
- Fecha: 2026-07-08
- Area(s): Core / API / Agentes / Correo / Ticketing
- Impacto funcional:
  - el dominio de hilos gana mutaciones reales para cerrar la fase operativa del correo agentico.
  - nuevos endpoints REST:
    - `POST /api/v1/mail/threads/{id}/assign`
    - `POST /api/v1/mail/threads/{id}/link`
    - `POST /api/v1/mail/threads/{id}/convert-to-ticket`
  - `assign` actualiza ownership del hilo.
  - `link` fija entidad primaria del thread (`client`, `prospect`, `proposal`, `budget`, `ticket`) y deja trazabilidad en `email_entity_links`.
  - `convert-to-ticket` crea un ticket desde la conversación de correo y religa el hilo al ticket resultante.
  - nuevas acciones agenticas:
    - `assign_mail_thread`
    - `link_mail_thread_to_entity`
    - `convert_mail_thread_to_ticket`
- Archivos clave:
  - `src/Mail/MailThreadMutationService.php`
  - `src/Application/Service/TicketService.php`
  - `api/resources/MailThreadsResource.php`
  - `api/index.php`
  - `api/resources/CapabilitiesResource.php`
  - `src/Agent/AgentManifestRegistry.php`
  - `src/Agent/AgentProfileRegistry.php`
  - `src/Agent/AgentActionService.php`
- Verificación:
  - `php -l src/Mail/MailThreadMutationService.php` => OK.
  - `php -l src/Application/Service/TicketService.php` => OK.
  - `php -l api/resources/MailThreadsResource.php` => OK.
  - `php -l api/index.php` => OK.
  - `php -l api/resources/CapabilitiesResource.php` => OK.
  - `php -l src/Agent/AgentManifestRegistry.php` => OK.
  - `php -l src/Agent/AgentProfileRegistry.php` => OK.
  - `php -l src/Agent/AgentActionService.php` => OK.
- Fecha: 2026-07-08
- Area(s): Core / API / Agentes / Correo / IA
- Impacto funcional:
  - el plan entra en modo guardrail: ya se puede pedir a la IA un borrador de respuesta sin permitir todavía el autoenvío.
  - nuevo endpoint REST:
    - `POST /api/v1/mail/threads/{id}/draft-reply`
  - nuevo servicio:
    - `src/Mail/MailReplyDraftService.php`
  - el borrador usa `AIEngine` del core y se construye con:
    - contexto del hilo,
    - destinatario inbound,
    - entidad primaria enlazada si existe,
    - últimas intervenciones del thread,
    - instrucciones operativas como tono/objetivo.
  - la respuesta se devuelve estructurada con:
    - `subject`
    - `text_body`
    - `summary_short`
    - `rationale`
    - `risk_flags`
    - `approval_required`
    - `approval_mode = human`
  - nueva acción agentica:
    - `draft_mail_reply`
- Archivos clave:
  - `src/Mail/MailReplyDraftService.php`
  - `api/resources/MailThreadsResource.php`
  - `api/index.php`
  - `api/resources/CapabilitiesResource.php`
  - `src/Agent/AgentManifestRegistry.php`
  - `src/Agent/AgentProfileRegistry.php`
  - `src/Agent/AgentActionService.php`
- Verificación:
  - `php -l src/Mail/MailReplyDraftService.php` => OK.
  - `php -l api/resources/MailThreadsResource.php` => OK.
  - `php -l api/index.php` => OK.
  - `php -l api/resources/CapabilitiesResource.php` => OK.
  - `php -l src/Agent/AgentManifestRegistry.php` => OK.
  - `php -l src/Agent/AgentProfileRegistry.php` => OK.
  - `php -l src/Agent/AgentActionService.php` => OK.

- Fecha: 2026-07-08
- Area(s): Core / Configuración / Correo / IA
- Impacto funcional:
  - el dashboard de `Configuración > Correo` deja conectada la revisión humana del borrador IA sobre el propio hilo.
  - el slideover del thread ya no se limita a leer o responder manualmente:
    - puede pedir `Generar borrador IA`,
    - muestra `summary_short`, `rationale` y `risk_flags` si existen,
    - precarga asunto y cuerpo sugeridos,
    - permite editar y enviar en el mismo flujo.
  - nuevo action interno de router:
    - `mail_thread_draft`
  - el action `mail_thread_reply` admite también `reply_subject` para no forzar siempre el asunto heredado del hilo.
- Archivos clave:
  - `views/partials/mail_thread_slideover.php`
  - `views/configuracion_general.php`
  - `router.php`
- Verificación:
  - `php -l views/partials/mail_thread_slideover.php` => OK.
  - `php -l views/configuracion_general.php` => OK.
  - `php -l router.php` => OK.

- Fecha: 2026-07-08
- Area(s): Core / CRM 360 / Correo
- Impacto funcional:
  - el correo operativo sale de `Configuración` y empieza a integrarse en fichas reales del CRM.
  - clientes:
    - el 360 incorpora pestaña `Correos`
    - desde ahí se listan hilos enlazados al cliente y se pueden abrir en slideover
  - prospectos:
    - la ficha completa incorpora bloque `Correos del prospecto`
    - mismo acceso a conversación completa, draft IA y reply manual
  - el slideover de hilo deja de depender de rutas fijas de configuración:
    - ahora recibe una base de acción dinámica
    - puede reutilizarse desde distintas entidades sin duplicar la UI
  - se crean fragmentos reutilizables para:
    - detalle de hilo
    - generación de borrador IA
    - envío de respuesta
- Archivos clave:
  - `actions/mail/thread_detail_fragment.php`
  - `actions/mail/thread_draft_fragment.php`
  - `actions/mail/thread_reply_fragment.php`
  - `views/partials/entity_mail_threads_panel.php`
  - `views/partials/clientes/detalle.php`
  - `views/prospectos.php`
  - `router.php`
- Verificación:
  - `php -l actions/mail/thread_detail_fragment.php` => OK.
  - `php -l actions/mail/thread_reply_fragment.php` => OK.
  - `php -l actions/mail/thread_draft_fragment.php` => OK.
  - `php -l views/partials/entity_mail_threads_panel.php` => OK.
  - `php -l views/partials/clientes/detalle.php` => OK.
  - `php -l views/prospectos.php` => OK.
  - `php -l router.php` => OK.

- Fecha: 2026-07-08
- Area(s): Core / Correo / Navegación
- Impacto funcional:
  - nace una bandeja unificada de correo del core fuera de `Configuración`.
  - nueva vista:
    - `admin.php?view=correo`
  - capacidades de la bandeja:
    - KPIs básicos del dominio de hilos,
    - filtros por buzón, estado, entidad y pendiente de respuesta,
    - tabla paginada,
    - apertura de hilo en slideover,
    - reply manual y borrador IA dentro del hilo,
    - sync IMAP manual sin entrar en configuración,
    - visibilidad inmediata de las últimas sincronizaciones.
  - navegación:
    - se añade entrada `Correo` al sidebar.
  - refactor técnico:
    - la lógica de sync IMAP se extrae a `actions/mail/sync_now_action.php` para reutilizarse en distintas vistas.
- Archivos clave:
  - `views/correo.php`
  - `actions/mail/sync_now_action.php`
  - `router.php`
  - `views/sidebar_menu.php`
- Verificación:
  - `php -l actions/mail/sync_now_action.php` => OK.
  - `php -l views/correo.php` => OK.
  - `php -l router.php` => OK.
  - `php -l views/sidebar_menu.php` => OK.

- Fecha: 2026-07-09
- Area(s): Core / Knowledge / UX / Runtime HTMX
- Impacto funcional:
  - `knowledge` se realinea con el shell SPA del admin y deja de navegar internamente con enlaces de refresh completo.
  - la matriz principal pasa a listar `bibliotecas/libros` como superficie operativa, no artículos sueltos.
  - la lectura documental se separa ya de la gestión y abre una vista de documento con:
    - índice lateral `artículo -> página`,
    - contenido central completo,
    - panel contextual lateral.
  - la edición de bibliotecas, artículos y páginas queda desacoplada en parciales propios dentro del core.
- Archivos clave:
  - `views/knowledge.php`
  - `views/partials/knowledge/_books_table.php`
  - `views/partials/knowledge/_reader.php`
  - `views/partials/knowledge/_manage.php`
- Verificación:
  - `php -l views/knowledge.php` => OK.
  - `php -l views/partials/knowledge/_books_table.php` => OK.
  - `php -l views/partials/knowledge/_reader.php` => OK.
  - `php -l views/partials/knowledge/_manage.php` => OK.

- Fecha: 2026-07-08
- Area(s): Core / Correo / API agentica
- Impacto funcional:
  - el dominio de correo gana operación por mensaje individual, no solo por hilo.
  - nuevas rutas REST:
    - `GET /api/v1/mail/messages/{id}`
    - `POST /api/v1/mail/messages/{id}/link`
    - `POST /api/v1/mail/messages/{id}/convert-to-ticket`
  - el CRM puede:
    - leer un correo puntual con su hilo y sus links,
    - enlazar solo ese mensaje a una entidad,
    - promover opcionalmente ese enlace a entidad principal del hilo,
    - convertir el mensaje en ticket reutilizando el hilo asociado.
  - Hermes / runtime agentico recibe nuevas acciones declaradas:
    - `read_mail_message`
    - `link_mail_message_to_entity`
    - `convert_mail_message_to_ticket`
- Archivos clave:
  - `src/Mail/MailMonitoringService.php`
  - `src/Mail/MailThreadMutationService.php`
  - `api/resources/MailThreadsResource.php`
  - `api/index.php`
  - `src/Agent/AgentActionService.php`
  - `src/Agent/AgentManifestRegistry.php`
  - `src/Agent/AgentProfileRegistry.php`
- Verificación:
  - `php -l src/Mail/MailMonitoringService.php` => OK.
  - `php -l src/Mail/MailThreadMutationService.php` => OK.
  - `php -l api/resources/MailThreadsResource.php` => OK.
  - `php -l api/index.php` => OK.
  - `php -l src/Agent/AgentActionService.php` => OK.
  - `php -l src/Agent/AgentManifestRegistry.php` => OK.
  - `php -l src/Agent/AgentProfileRegistry.php` => OK.

- Fecha: 2026-07-08
- Area(s): Core / Correo / IA agentica
- Impacto funcional:
  - las respuestas generadas con borrador IA y enviadas por staff dejan trazabilidad persistente de aprobación humana.
  - el CRM guarda ese rastro dentro del mensaje outbound sin filtrarlo al SMTP externo.
  - cada reply puede conservar:
    - aprobador,
    - fecha de aprobación,
    - modo de revisión,
    - proveedor/modelo IA,
    - rationale y risk flags del draft.
  - la vista del hilo enseña esa información en el propio mensaje outbound, evitando abrir logs paralelos para auditar quién validó la respuesta.
  - la API/domino de monitorización expone ya `approval` también en lectura de mensajes.
- Archivos clave:
  - `src/Application/Service/OutboundEmailService.php`
  - `src/Mail/MailMonitoringService.php`
  - `actions/mail/thread_reply_fragment.php`
  - `views/partials/mail_thread_slideover.php`
- Verificación:
  - `php -l src/Application/Service/OutboundEmailService.php` => OK.
  - `php -l src/Mail/MailMonitoringService.php` => OK.
  - `php -l actions/mail/thread_reply_fragment.php` => OK.
  - `php -l views/partials/mail_thread_slideover.php` => OK.

- Fecha: 2026-07-08
- Area(s): Core / Correo / Adjuntos
- Impacto funcional:
  - el dominio mail ya soporta adjuntos persistidos por mensaje.
  - IMAP puede guardar adjuntos inbound dentro del core.
  - SMTP/outbound deja trazados también los adjuntos si el envío ya los incluye.
  - los hilos muestran adjuntos descargables en el slideover.
  - la API de correo ya puede devolver metadato del adjunto y, opcionalmente, su contenido embebido en base64 para casos pequeños.
- Archivos clave:
  - `src/Mail/EmailAttachmentService.php`
  - `src/Mail/MailboxSchema.php`
  - `src/Mail/ImapMailboxSyncService.php`
  - `src/Application/Service/OutboundEmailService.php`
  - `src/Mail/MailMonitoringService.php`
  - `api/resources/MailThreadsResource.php`
  - `api/index.php`
  - `views/partials/mail_thread_slideover.php`
  - `actions/mail/download_attachment.php`
- Verificación:
  - `php -l src/Mail/EmailAttachmentService.php` => OK.
  - `php -l src/Mail/MailboxSchema.php` => OK.
  - `php -l src/Mail/ImapMailboxSyncService.php` => OK.
  - `php -l src/Application/Service/OutboundEmailService.php` => OK.
  - `php -l src/Mail/MailMonitoringService.php` => OK.
  - `php -l api/resources/MailThreadsResource.php` => OK.
  - `php -l api/index.php` => OK.
  - `php -l views/partials/mail_thread_slideover.php` => OK.
  - `php -l actions/mail/download_attachment.php` => OK.

- Fecha: 2026-07-08
- Area(s): Core / Correo / Reply manual
- Impacto funcional:
  - el staff ya puede responder un hilo adjuntando archivos desde el propio slideover del correo.
  - esos adjuntos se envían por SMTP y quedan trazados en `email_attachments`.
  - el flujo no depende ya de cargar adjuntos por fuera del dominio mail.
- Archivos clave:
  - `actions/mail/thread_reply_fragment.php`
  - `views/partials/mail_thread_slideover.php`
- Verificación:
  - `php -l actions/mail/thread_reply_fragment.php` => OK.
  - `php -l views/partials/mail_thread_slideover.php` => OK.
- Fecha: 2026-07-09
- Area(s): Core / Knowledge / UX
- Impacto funcional:
  - la entrada principal de `knowledge` deja de comportarse como listado CRUD plano y pasa a workspace documental operativo.
  - el staff navega ya en lectura primero:
    - árbol lateral `biblioteca -> artículo -> página`,
    - vista central “bonita” del contenido,
    - panel lateral con acciones y contexto.
  - la creación se unifica en un modal contextual:
    - permite alta de biblioteca, artículo o página sin salir del flujo,
    - preselecciona biblioteca y artículo según el contexto activo,
    - filtra artículos por biblioteca al crear página.
  - las ayudas no críticas del flujo se mueven a tooltips PineUI para limpiar densidad visual.
- Archivos clave:
  - `views/knowledge.php`
- Verificación:
  - `php -l views/knowledge.php` => OK.
[2026-07-09 22:25:50] Conocimiento alineado con la matriz visual del CRM
- `views/knowledge.php`
  - se simplifica la hero superior para seguir el patrón de módulos como Notas/Tareas.
  - se eliminan los bloques KPI intermedios que rompían la lectura de lista.
  - se corrige el flujo HTMX del grid para que `sort` y `per_page` viajen siempre dentro del estado SPA.
  - se elimina `Libro` como acción principal del hero y se sustituyen `Libros` y `Artículos` por modales ligeros de gestión estructural.
  - `modo=bibliotecas` y `modo=articulos` pasan a ser aliases de compatibilidad que aterrizan en lista y abren el modal correspondiente.
- `views/partials/knowledge/_books_table.php`
  - se reconstruye la lista principal centrada en libros con buscador visible, chips rápidos, filtros avanzados plegables, toolbar del core y tabla homogénea con el resto del CRM.
  - la CTA principal pasa a `Nueva página`, dejando libros y artículos como gestión estructural secundaria.
  - los accesos de gestión se conectan con modales rápidos en lugar de navegación a pantallas de mantenimiento.
- `views/partials/knowledge/_manage.php`
  - se elimina la gestión heredada de bibliotecas y artículos; el archivo queda dedicado solo al editor de páginas.
[2026-07-14 10:00:00] Docker / Labs / bridge CRM <-> Labs parametrizado por entorno
- `docker/labs/docker-compose.yml`
  - Labs monta ahora no solo `/workspace`, sino también el árbol real de tenants definido por `.env`.
- `docker/labs/.env`
- `docker/labs/.env.example`
  - se añaden:
    - `LABS_TENANTS_HOST_PATH`
    - `LABS_TENANTS_MOUNT_PATH`
- `docker/ops/services/crm.py`
  - el bridge `tenants/<slug>/modules_custom` deja de apuntar a una ruta absoluta fija del host y pasa a generarse contra la ruta montada declarada por `LABS_TENANTS_MOUNT_PATH`.
  - la verificación del bridge deja de asumir que el symlink debe resolverse en el host y valida el destino contractual configurado para Labs.
- `docker/ops/services/labs.py`
  - `runtime.generated.json` expone también `tenants_mount_path`.
- Impacto:
  - el laboratorio queda desacoplado de rutas host concretas como `/opt/nexgestion`.
  - el cambio de ubicación física del stack pasa a resolverse por `.env` sin rehacer symlinks manuales ni hardcodear paths en código.
[2026-07-14 10:30:00] Module Labs / runtime de terminal endurecido + tooling CLI real
- `modules_lab/Dockerfile`
  - la imagen base sube a Node 22 para alinear el runtime con las CLIs actuales.
  - se añaden herramientas de depuración y desarrollo reales al contenedor:
    - `php`, `composer`, extensiones `mysql/sqlite/xml/mbstring/curl/zip/gd/intl`
    - `default-mysql-client`, `sqlite3`, `zip/unzip`, `tree`, `file`, `proot`
    - CLIs IA:
      - `@openai/codex`
      - `@anthropic-ai/claude-code`
      - `codebuff`
      - `agy` vía instalador oficial de Antigravity CLI
- `modules_lab/bin/forgenex-lab-shell`
  - nuevo wrapper de shell para confinar cada sesión interactiva al módulo activo usando `proot`.
- `modules_lab/lib/lab/runtime-server.ts`
  - cada sesión de terminal recibe ya `MODULES_LAB_ALLOWED_ROOT` y `MODULES_LAB_SESSION_HOME` propios.
- `modules_lab/docker-entrypoint.sh`
- `modules_lab/docker-compose.yml`
- `docker/labs/docker-compose.yml`
  - el comando shell por defecto deja de ser `/bin/bash` y pasa al wrapper confinado.
- Impacto:
  - el laboratorio se acerca al contrato de producto prometido: terminal con tooling agentic real y sin shell libre navegando por el contenedor completo.
  - el aislamiento pasa a ser por módulo activo, no solo por `cwd` inicial.
[2026-07-14 11:00:00] Module Labs / terminal protegida sin bash libre
- `modules_lab/bin/forgenex-lab-repl.py`
  - nuevo REPL protegido con allowlist de comandos.
  - bloquea operadores de shell (`;`, `&&`, pipes, redirecciones, subshells).
  - valida rutas para mantener toda operación dentro del módulo activo.
- `modules_lab/bin/forgenex-lab-shell`
  - deja de lanzar una shell interactiva del sistema y pasa a abrir el REPL protegido dentro del root virtual del módulo.
- `modules_lab/docker-entrypoint.sh`
- `modules_lab/docker-compose.yml`
- `docker/labs/docker-compose.yml`
  - se añaden:
    - `MODULES_LAB_EXEC_UID`
    - `MODULES_LAB_EXEC_GID`
    - `MODULES_LAB_ALLOWED_COMMANDS`
- Impacto:
  - el usuario del tenant ya no recibe un prompt `root@...` ni una shell Unix libre del contenedor.
  - la terminal queda orientada a desarrollo/diagnóstico del módulo, no a administración del sistema.
[2026-07-14 11:10:00] Module Labs / agentes CLI reabiertos dentro del REPL protegido
- `modules_lab/bin/forgenex-lab-repl.py`
- `modules_lab/docker-entrypoint.sh`
- `modules_lab/docker-compose.yml`
- `docker/labs/docker-compose.yml`
  - `codex`, `claude`, `codebuff` y `agy` entran ya en la allowlist por defecto del laboratorio.
- Impacto:
  - el laboratorio vuelve a ser usable como entorno agentic, pero manteniendo el modelo sin `bash` libre ni operadores arbitrarios de shell.
[2026-07-14 11:25:00] Module Labs / despliegue real deja de sobreescribir el wrapper protegido
- `docker/labs/.env`
- `docker/labs/.env.example`
- `docker/labs/runtime.generated.json.example`
- `docker/ops/services/labs.py`
- `modules_lab/README.md`
  - se elimina el override heredado que seguía forzando `MODULES_LAB_SHELL_COMMAND=/bin/bash` y `MODULES_LAB_SHELL_ARGS=--login` en el stack real.
  - el contrato por defecto de despliegue pasa a ser:
    - `MODULES_LAB_SHELL_COMMAND=/usr/local/bin/forgenex-lab-shell`
    - `MODULES_LAB_SHELL_ARGS=`
    - `MODULES_LAB_EXEC_UID=65534`
    - `MODULES_LAB_EXEC_GID=65534`
- Impacto:
  - un `labs deploy` ya no debería reabrir el terminal clásico como `root` salvo que el servidor mantenga un `.env` antiguo fuera de este repositorio o una imagen obsoleta.
[2026-07-14 12:15:00] Module Labs / ejecución de comandos corregida dentro de proot
- `modules_lab/bin/forgenex-lab-repl.py`
  - se elimina la democión por `preexec_fn + os.setuid/os.setgid` al lanzar binarios desde el REPL.
  - el runtime pasa a usar `subprocess.Popen(..., user=uid, group=gid)` en POSIX.
- Impacto:
  - se evita el fallo `OSError: [Errno 14] Bad address` observado en producción al ejecutar comandos permitidos como `ls`, `composer`, `codex` o `agy` dentro del entorno protegido con `proot`.
[2026-07-14 12:45:00] Module Labs / se abandona el REPL estricto y se vuelve a bash protegido
- `modules_lab/bin/forgenex-lab-shell`
- `modules_lab/Dockerfile`
- `modules_lab/README.md`
  - el runtime interactivo deja de depender del REPL como capa principal.
  - la sesión pasa a abrir `bash` dentro del wrapper `proot`, con:
    - `PATH` reducido a la allowlist,
    - `cd` reconducido al workspace,
    - intento de ejecución con `setpriv` sobre UID/GID sin privilegios.
  - la imagen instala explícitamente `util-linux` para disponer de `setpriv`.
- Impacto:
  - se prioriza recuperar usabilidad real para agentes CLI y herramientas de desarrollo, manteniendo un confinamiento práctico por módulo sin volver a la shell libre completa del contenedor.
[2026-07-14 13:00:00] Module Labs / bash libre dentro de la imagen pero con denylist y wrappers seguros
- `modules_lab/bin/forgenex-lab-shell`
- `modules_lab/bin/forgenex-lab-command-denied.sh`
- `modules_lab/bin/forgenex-lab-safe-php.sh`
- `modules_lab/bin/forgenex-lab-safe-composer.sh`
- `modules_lab/docker-entrypoint.sh`
- `modules_lab/docker-compose.yml`
- `modules_lab/Dockerfile`
- `docker/labs/docker-compose.yml`
- `docker/labs/.env`
- `docker/labs/.env.example`
- `docker/labs/runtime.generated.json.example`
- `docker/ops/services/labs.py`
- `modules_lab/README.md`
  - el laboratorio deja de depender de allowlist de binarios por `PATH`.
  - la shell usa el `PATH` normal de la imagen para no romper toolchains compuestas.
  - se bloquean por denylist binarios de red/admin/package-manager.
  - `php` y `composer` quedan sustituidos por wrappers seguros orientados a validación, no a ejecución.
- Impacto:
  - el producto se alinea mejor con el caso real: desarrollar archivos y usar agentes CLI sí; ejecutar código arbitrario, descargar binarios o administrar el sistema no.
[2026-07-14 13:10:00] Module Labs / limpieza final del runtime viejo
- `modules_lab/bin/forgenex-lab-repl.py`
- `modules_lab/Dockerfile`
  - se elimina del runtime la vía antigua basada en REPL protegido.
  - la imagen ya no copia ni registra el binario muerto `forgenex-lab-repl.py`.
- Impacto:
  - queda una sola estrategia activa de terminal: `bash` protegido por wrapper, sin rutas alternativas que sigan arrastrando lógica obsoleta.
[2026-07-14 13:35:00] Module Labs + CRM / identidad real de modulos y limpieza de huerfanos
- `modules_lab/lib/lab/workspace.ts`
- `modules_lab/app/actions/modules.ts`
- `modules_lab/app/actions/projects.ts`
- `modules_lab/components/template-picker.tsx`
- `modules_lab/components/playground/playground-header.tsx`
- `src/Modulos/GestorModulos.php`
- `PROMPTS/docs/MODULOS.md`
  - crear modulo desde plantilla ya exige nombre real del modulo y no reutiliza el nombre de la plantilla como identidad final.
  - renombrar o duplicar modulo desde Module Labs ahora reescribe tambien `manifest.json` para mantener alineados `slug`, `name`, ids de views/actions y permisos declarativos.
  - el CRM deja de mostrar modulos externos huerfanos en la pantalla de modulos cuando el slug antiguo ya no existe fisicamente en disco.
  - el sincronizador del core sigue marcando esos huerfanos como desinstalados/deshabilitados y limpiando permisos de grupo asociados.
- Impacto:
  - queda cerrado el contrato real de identidad modulo-carpeta-manifiesto entre laboratorio y CRM, evitando que un rename deje modulos “fantasma” o con nombre de plantilla en produccion.
[2026-07-14 14:45:00] Control Plane / provisión de tenants desacoplada en cola persistente
- `docker/control_plane/app.py`
- `docker/control_plane/db.py`
- `docker/control_plane/migrations/mysql/20260714_0006_background_jobs.sql`
- `docker/control_plane/templates/admin.html`
- `docker/control_plane/templates/partner.html`
- `docker/control_plane/templates/layout.html`
  - la creación de tenants deja de ejecutar `crm deploy` dentro de la request HTTP del navegador.
  - admin y partner encolan ahora jobs persistentes `tenant_provision` en `background_jobs`.
  - un worker interno del control plane reclama jobs pendientes, actualiza `tenant_requests` (`queued`/`running`/`provisioned`/`failed`) y materializa el tenant/registro al finalizar.
  - administración gana nueva pestaña `Colas` con historial paginado y detalle expandible de todas las tareas.
  - partner gana historial paginado propio de cola de provisioning en su dashboard, viendo solo sus tareas.
- Impacto:
  - el alta de tenant deja de bloquear la UX del navegador y pasa a tener trazabilidad persistente, multiusuario y revisable tras reinicios del panel.
[2026-07-14 15:20:00] Control Plane / limpieza definitiva a MySQL-only
- `docker/control_plane/db.py`
- `docker/control_plane/migrations.py`
- `docker/control_plane/app.py`
- `docker/control_plane/bootstrap.py`
- `docker/control_plane/.env`
- `docker/control_plane/.env.example`
  - se elimina del runtime del control plane todo soporte SQLite: conexión, auto-descubrimiento de ficheros `.sqlite3`, bootstrap alternativo y migrador dedicado.
  - `load_config()` valida ahora que cualquier `CP_DB_DRIVER` explícito sea `mysql`.
  - `bootstrap.py` deja de contemplar `CP_DB_PATH` y siempre aprovisiona/arranca contra MySQL de infra.
  - los `.env` del control plane en repo quedan limpios de `CP_DB_PATH`.
- Impacto:
  - el control plane queda con una sola ruta operativa de datos, reduciendo mantenimiento, ambigüedad de despliegue y riesgo de arrancar accidentalmente contra una base local obsoleta.
[2026-07-14 15:35:00] Control Plane / run_migrations carga .env antes de abrir MySQL
- `docker/control_plane/run_migrations.py`
  - el runner de migraciones ahora carga `docker/control_plane/.env` y el `.env` raíz antes de evaluar `CP_DB_HOST`, `CP_DB_NAME`, `CP_DB_USER` y `CP_DB_PASS`.
  - evita falsos errores de “faltan CP_DB_USER y CP_DB_NAME” cuando el comando se lanza desde menús `ops` o shells que no exportan esas variables.
- Impacto:
  - la opción de migraciones del control plane vuelve a funcionar de forma consistente en producción usando la configuración persistida en `.env`.
[2026-07-14 16:05:00] Module Labs / colapso manual de explorador, editor, terminal y chat
- `modules_lab/components/playground/playground-layout.tsx`
- `modules_lab/components/playground/playground-header.tsx`
  - se añaden controles rápidos en la cabecera del laboratorio para mostrar u ocultar explorador, editor y terminal según la prioridad visual del usuario.
  - el estado de paneles laterales y ancho del chat queda persistido en `localStorage`.
  - se evita dejar el workspace en un estado inútil forzando al menos un panel principal visible y reabriendo editor cuando hay archivos abiertos.
- Impacto:
  - el laboratorio gana una UX de trabajo más adaptable: cada usuario puede dar protagonismo al código, al árbol o a la terminal sin perder el control para recuperarlos.
[2026-07-14 16:20:00] Module Labs / Monaco afinado para PHP, JS y CSS
- `modules_lab/components/playground/monaco-editor.tsx`
  - se añade mapeo explícito de extensiones PHP (`.php`, `.phtml`, `.inc`) al lenguaje `php`.
  - el editor deja de depender de `vs-dark/light` genéricos y define temas propios `forgenex-lab-dark` y `forgenex-lab-light`, con paleta más legible para PHP/JS/CSS/HTML.
  - se afinan opciones de edición para trabajo real de laboratorio: `formatOnType`, mejor guías/indentación, `stickyScroll`, resaltado de ocurrencias, `cursorWidth`, numeración y sugerencias más útiles.
  - se extienden también los defaults de JavaScript además de TypeScript para mantener una experiencia homogénea en módulos mixtos.
- Impacto:
  - el laboratorio ofrece una lectura visual más sólida y una edición más cómoda para los stacks reales de módulos externos sin obligar al usuario a buscar temas o ajustar Monaco manualmente.
[2026-07-14 16:30:00] Module Labs / branding NexGestion aplicado a favicon y cabeceras
- `modules_lab/app/layout.tsx`
- `modules_lab/app/dashboard/layout.tsx`
- `modules_lab/app/page.tsx`
- `modules_lab/components/playground/playground-header.tsx`
  - el `metadata` global fija `favicon.ico` como icono principal de la app.
  - las cabeceras de portada, dashboard y playground ya usan `public/logo.png` de NexGestion en lugar de iconografía genérica.
  - la portada gana además un bloque hero con el logo para reforzar identidad visual desde el primer acceso.
- Impacto:
  - el laboratorio deja de sentirse como un editor Next genérico y pasa a presentarse con identidad de producto coherente con NexGestion.
[2026-07-15 11:05:00] Core / Formularios publicos con consentimiento RGPD obligatorio
- `public/formularios_form.php`
  - el formulario publico exige `privacy_consent=1` antes de aceptar el envio.
  - el ultimo paso muestra el consentimiento legal y deja claro que el responsable del tratamiento es la empresa del tenant, no NexGestion ni ForgeNEX.
  - el enlace legal se resuelve desde `settings.business_privacy_policy_url` y fallback a `business_website`.
- Impacto:
  - cualquier formulario expuesto a internet incorpora consentimiento minimo y atribucion legal coherente sin depender de una configuracion extra estricta.
[2026-07-15 11:22:00] Core / Configuracion general formaliza URL de politica de privacidad
- `views/configuracion_general.php`
- `actions/configuracion/save_general.php`
- `admin.php`
- `actions/configuracion_seguridad/first_setup_wizard.php`
- `src/Agent/AgentKnowledgeService.php`
- `src/Billing/DocumentContext.php`
- `api/openapi.json`
  - se añade `business_privacy_policy_url` como dato nativo del negocio en configuración general y wizard inicial.
  - el perfil agentic del tenant puede leer y actualizar esta URL como parte del contrato `/agent/tenant/profile`.
  - los formularios públicos ya consumen esta clave como fuente principal para consentimiento RGPD.
- Impacto:
  - la capa legal del tenant deja de depender de convenciones o fallbacks y pasa a ser una configuración core explícita y reutilizable.
[2026-07-15 11:42:00] Core / Formularios autocrea prospectos y hereda historial al cliente convertido
- `src/Forms/lib.php`
- `mounts/formularios_client_panel.php`
  - si un formulario público llega con email y no existe `client` ni `prospect`, el sistema crea un `prospect` mínimo automáticamente y vincula el envío.
  - el panel de cliente ya no solo mira `client_id`: también hereda formularios de `converted_from_prospect_id` cuando el cliente proviene de un lead convertido.
- Impacto:
  - los formularios pasan a ser una puerta real de captación: cada respuesta identificada entra en CRM con entidad viva y trazabilidad visible en perfil.
- Fecha: 2026-07-15
- Area(s): Docker / Ops / Actualizacion CRM
- Impacto funcional:
  - `python docker/ops.py` y `python ops.py crm update` pasan a asumir `latest` como tag por defecto cuando no se indica `--tag`.
  - la confirmación interactiva `Aplicar actualización con tag ...` cambia su respuesta por defecto a `sí`.
  - el envío de correo de actualización deja de decidirse antes del proceso y pasa a preguntarse al final del flujo interactivo, con respuesta por defecto `no`.
  - `--email` y `--no-email` siguen teniendo prioridad explícita en modo CLI/no interactivo.
- Archivos clave:
  - `docker/ops/cli.py`
  - `docker/ops/commands/crm.py`
  - `docker/ops/services/crm.py`
  - `docker/docs/OPERATIONS.md`
- Verificacion:
  - `python -m py_compile docker/ops/cli.py docker/ops/commands/crm.py docker/ops/services/crm.py` => OK.

[2026-07-18] Core / Accesibilidad local aislada del shell de navegación
- `admin.php`
- `assets/css/crm-compact-base.css`
  - el modal de accesibilidad queda limitado a alto contraste, escala de interfaz y espaciado entre palabras, persistidos en `localStorage` por navegador.
  - los controles se abren desde el menú de avatar y manejan foco, Escape y retorno de foco dentro del propio modal.
  - se eliminan los listeners globales de accesibilidad sobre `document` y las opciones que alteraban colores, imágenes o interacción fuera del modal.
- Impacto:
  - se elimina la interferencia con HTMX y scripts de vistas que impedía operar filtros, búsquedas y botones dentro de `Configuración`.

[2026-07-18] Core / Logo comercial reutilizable en documentos
- `actions/configuracion/save_general.php`
- `views/configuracion_general.php`
- `views/propuestas_presupuestos.php`
- `src/Billing/DocumentRenderer.php`
  - el logo del negocio admite ahora SVG y PNG, con validacion especifica para cada formato.
  - presupuestos lo muestra en su vista previa y lo rasteriza para el PDF cliente-side.
  - facturacion reutiliza el mismo activo en su previsualizacion e impresion/guardado a PDF mediante el renderer fiscal.
- Impacto:
  - la identidad comercial configurada por cada tenant se mantiene coherente en todos sus documentos.

[2026-07-18] Core / Empaquetado inteligente de layouts de widgets
- `views/partials/layout_profile_editor.php`
- `views/dashboard.php`
  - las plantillas y layouts restaurados pasan por un empaquetado conservador que completa huecos solo con widgets compactos aprobados por superficie.
  - el dashboard principal prioriza KPI antes de paneles anchos y solo permite ensanchar los gráficos de embudo y respuesta de leads cuando evita una fila incompleta.
- Impacto:
  - se corrigen los huecos evitables del editor de widgets sin recolocar calendarios, tablas, listas largas ni widgets externos.

[2026-07-18] Core / Sidebar ClickUp compacto y persistente
- `admin.php`
- `views/sidebar_clickup.php`
  - se sustituye la expansión por hover, temporizadores y bloqueo global por un control explícito persistido en `localStorage`.
  - el shell de escritorio usa anchos estables de `52px` y `172px`; logo, navegación, Más y perfil comparten una escala visual compacta.
- Impacto:
  - la navegación deja de recalcular el layout al mover el ratón y conserva la preferencia del usuario entre vistas HTMX y recargas.

[2026-07-18] Core / Carga estable de dashboards editables
- `views/partials/layout_profile_editor.php`
- `views/dashboard.php`
- `assets/js/core-motion.js`
  - los canvases de layout esperan una composición estable antes de revelarse y ya no aplican reconciliaciones remotas sobre widgets visibles.
  - se suprimen animaciones de entrada para widgets de layout y el reordenamiento interno se agrupa en una única operación DOM.
- Impacto:
  - Panel, dashboards y fichas con layout editable dejan de mostrar el efecto de widgets construyéndose o recolocándose al cargar.

[2026-07-18] Core / Cierre funcional de facturación
- `views/partials/gestion_facturacion.php`, `src/Billing/DocumentContext.php`, `src/Billing/DocumentRenderer.php`
  - El guardado de borradores incorpora el concepto en edición antes de enviar el formulario y acepta su descripción como resumen comercial.
  - Vista previa y descarga PDF muestran el logo configurado del negocio o el logo corporativo como fallback; SVG y PNG se embeben para Dompdf.
  - El botón de documento descarga PDF A4 real y el compositor fiscal reduce el espacio y anchos sobredimensionados en escritorio.
  - Se elimina la cabecera redundante del compositor; el resumen de cliente queda junto a su estado fiscal en la vista previa.

[2026-07-18] Core / Dashboard fiscal alineado con Theme V2
- `views/partials/gestion_facturacion.php`, `assets/css/theme-runtime-v2.css`
  - Facturación adopta la misma estructura semántica de `#dashboard-layout` que el panel principal; las tarjetas heredan la receta visual nativa de cualquier tema V2.
  - Se compactan tarjetas, separación de secciones y gráficos donut para recuperar densidad de escritorio.
  - Se registra el layout editable propio `billing_dashboard_v1`, aislado de las plantillas del Panel.

[2026-07-18] Core / Agenda alineada con tablas operativas
- `views/booking_panel.php`
  - La navegación por pestañas, controles de tabla y contenido tabular se separan en superficies independientes.
  - El panel de filtros cerrado deja de reservar una franja vacía antes de la barra de herramientas.
- Impacto:
  - Reservas Online usa la misma jerarquía visual clara que Tareas en escritorio.

[2026-07-18] Core / Prospectos integrado en Theme V2
- `views/prospectos.php`, `assets/css/theme-runtime-v2.css`
  - Los widgets de Prospectos se clasifican por su semántica y dejan de depender de una tarjeta blanca local.
  - Atlas aplica su receta a cualquier canvas semántico, sin alterar columnas ni plantillas guardadas.

[2026-07-18] Core / Fundacion reutilizable CoreList v1
- `src/UI/List/*`, `assets/js/core-list.js`, `tools/refactor-audit/audit.php`
  - Se incorpora el contrato interno de definicion, columnas, filtros, acciones y renderer seguro para listas.
  - El runtime de fragmentos persiste columnas declaradas y no modifica vistas que aun no adopten `data-core-list`.
  - El auditor incorpora señales UI y permite baselines dirigidos por archivo.
- Impacto:
  - Las migraciones futuras dejan de copiar armazones de tabla y listeners HTMX, manteniendo dominio y rutas existentes fuera del framework.

[2026-07-18] Gestion / Listado de presupuestos compacto
- `views/propuestas_presupuestos.php`
  - Se eliminan los KPIs duplicados del listado: el resumen economico queda centralizado en su dashboard.
  - La tabla abre con columnas operativas y densidad equivalente a Tareas; las columnas secundarias permanecen configurables.
  - Restablecer vista conserva el preset compacto y no recupera columnas secundarias.

[2026-07-18] Gestion / Listado de facturacion operativo
- `views/partials/gestion_facturacion.php`
  - Se eliminan los KPIs duplicados de la bandeja fiscal y sus calculos exclusivos.
  - Filtros y columnas pasan al contrato CoreList; se retiran listeners locales de paneles y visibilidad.
  - La tabla reduce densidad sin ocultar el estado fiscal AEAT.

[2026-07-18] Clientes / CoreList
- `views/partials/clientes/lista.php`, `views/partials/core_table_filters_popover.php`, `assets/js/core-list.js`
  - La bandeja de clientes adopta paneles y columnas declarados por CoreList sin reemplazar sus preferencias ni acciones de dominio.
  - El popover reutilizable admite cierre fuera del panel para conservar el comportamiento operativo existente.

[2026-07-18] Formularios / CoreList
- `views/formularios/manage.php`, `views/formularios/submissions.php`, `assets/js/core-list.js`
  - Las dos bandejas de Formularios adoptan paneles y columnas CoreList sin alterar gestión de estados, asignación, SLA, filtros o acciones masivas.
  - El runtime admite marcas tabulares heredadas dentro de una raíz CoreList para una transición incremental.

[2026-07-18] Pizarras / Dashboard y listado separados
- `views/whiteboards.php`, `views/sidebar_clickup.php`
  - El dashboard de Pizarras queda aislado del listado operativo; ambos comparten rutas claras con el editor.
  - El sidebar ClickUp abre el dashboard y ofrece accesos directos a listado y nuevo tablero.
  - El listado adopta CoreList para filtros y columnas sin cambiar sus acciones de colaboración o enlaces públicos.

[2026-07-18] Core / Chrome reutilizable de tablas
- `src/UI/List/ListSurface.php`, `views/partials/core_table_toolbar.php`, `views/partials/core_table_footer.php`
  - Se formalizan identidad, atributos, regiones de toolbar y pie de tabla para CoreList.
  - Los módulos pueden componer filtros, CTA y paginación sin copiar el armazón común ni sus atributos semánticos.
  - Pizarras y Facturación validan la adopción sin cambios de rutas, permisos o comportamiento de negocio.

[2026-07-18] Core / Tabla y estado vacío reutilizables
- `views/partials/core_list_header.php`, `views/partials/core_table.php`, `views/partials/core_table_empty_state.php`
  - Las tablas nuevas pueden declarar encabezados, identidad de cuerpo y estado vacío común sin duplicar contenedor responsive o marcadores CoreList.
  - Las filas siguen siendo responsabilidad del dominio para preservar permisos, HTMX y renderizadores complejos.

[2026-07-18] Core / Acciones declarativas de tabla
- `src/UI/List/ListAction.php`, `src/UI/List/CoreListRenderer.php`
  - Las acciones simples por fila admiten icono Lucide y variantes visuales, con etiqueta accesible y agrupación común.
  - Las acciones existentes de dominio permanecen sin cambios hasta su migración explícita.

[2026-07-18] Gestión / Gastos operativos
- `db/migrations/mysql/20260718_000120_add_core_expenses.sql`, `db/migrations/sqlite/20260718_000120_add_core_expenses.sql`, `views/partials/gestion_gastos.php`, `router.php`
  - Se incorpora Gastos como área de Gestión con dashboard, listado CoreList y CRUD por línea.
  - Un gasto admite fecha, importe, categoría, etiquetas, notas y relación opcional exclusiva con cliente o prospecto.
  - Los permisos granulares `gastos.ver|crear|editar|eliminar` se registran en el core y el acceso se mantiene bajo Gestión.
  - El dashboard usa layout editable propio; cliente y prospecto emplean Virtual Select con buscador dentro del modal.
- Fecha: 2026-07-18
- Area(s): App staff / Tareas / API
- Impacto funcional:
  - la lectura staff de tareas entrega etapas activas del flujo CRM, etiquetas y asignaciones manteniendo el alcance por creador o asignado;
  - la app incorpora vistas Lista, Kanban y Plan; Kanban permite mover por pulsación prolongada mediante `PATCH /staff/tasks/{id}/step` bajo permiso `tareas.editar`.
- Verificacion:
  - `php -l api/resources/StaffResource.php` OK;
  - formato Dart y `git diff --check` OK.

[2026-07-18] Compositor rápido / Presupuestos, Facturación y Gastos
- Presupuestos prioriza la tabla de conceptos, con destinatario opcional buscable, opciones plegadas y vista previa bajo demanda.
- Facturación mantiene el mismo modelo fiscal pero deja de reservar una previsualización permanente en el compositor.
- Gastos permite registrar varias líneas en una única operación con cabecera compartida de fecha, relación y etiquetas.
- Verificación: `php -l router.php`, `php -l views/propuestas_presupuestos.php`, `php -l views/partials/gestion_facturacion.php`, `php -l views/partials/gestion_gastos.php` y `git diff --check` correctos.

[2026-07-18] Unificación visual de compositores
- Presupuestos define el chrome común para Presupuestos, Facturación y Gastos: contexto compacto, líneas como foco y acciones `Opciones`/`Vista previa`.
- Facturación elimina el maquillaje de editor dividido y conserva su plantilla documental únicamente al abrir la vista previa.
- Gastos adopta la misma secuencia visual con resumen operativo en lugar de una previsualización documental.

[2026-07-18] Corrección del compositor fiscal
- Se retira la superficie visible heredada del editor fiscal. La factura nace con contexto rápido equivalente a Presupuestos; los campos de dominio se muestran sólo desde Opciones y se sincronizan con el motor fiscal existente.

[2026-07-18] Reescritura del alta de factura
- El alta ya no muestra el editor fiscal heredado. Una nueva superficie de factura replica el patrón de Presupuestos y sincroniza campos y líneas con el motor fiscal para persistencia y plantilla.

[2026-07-18] Ajuste del contexto de Nuevo presupuesto
- Cliente, prospecto y validez pasan a una rejilla proporcional estable; el calendario y selects se inicializan al abrir el modal.

[2026-07-18] Controles de cabecera y preview de factura
- Cliente usa CoreSelect; emisión y vencimiento usan CoreDatepicker con presets. La vista previa incorpora botón de cierre y cierre por clic fuera del documento.

[2026-07-18] Ajustes de interacción del compositor de factura
- Se eliminan los controles vacíos de limpiar, se compactan presets de fecha, Opciones usa listener directo y el editor abre con una única línea; Enter añade la siguiente.

[2026-07-18] Corrección de inicialización de líneas de factura
- Se protege el montaje del fragmento HTMX y se limpia el cuerpo antes de hidratarlo; el documento nace con una única línea y Enter añade una sola línea enfocada.

[2026-07-18] Paridad de interacción con Presupuestos
- Opciones de Factura adopta Alpine local y Enter se enlaza directamente al input de concepto de cada fila, igualando el comportamiento estable de Nuevo presupuesto.

[2026-07-18] Corrección del alta por lote de Gastos
- Se corrige `SQLSTATE[HY093]` evitando reutilizar el mismo placeholder PDO para ambos campos de autor. Enter crea una línea adicional de gasto y enfoca su concepto.

[2026-07-18] Compositor de Gastos estable
- Opciones pasa a estado Alpine local y la vista previa se abre sobre el propio compositor, cerrable por botón, Escape o clic fuera.

[2026-07-18] Gastos / categorías, etiquetas y analítica
- La gestión de categorías replica el patrón de Etiquetas de Tareas: alta rápida, filas editables y eliminación individual antes del guardado persistente por espacio de trabajo. Se añaden filtros clicables por etiqueta y widgets Apache ECharts de distribución por categoría y evolución diaria.

[2026-07-18] App staff / destinos CRM y segundo factor bajo demanda
- La app Flutter separa la selección del CRM del acceso: los destinos se administran desde configuración, admiten tenant `*.nexgestion.es` o URL completa y conservan una sesión cifrada independiente por destino.
- `POST /api/v1/staff/auth/login` distingue ahora un segundo factor pendiente mediante `401` y `error_code=two_factor_required`; la app solo muestra el OTP después de validar correo y contraseña.
- Impacto: se elimina la entrada técnica de tenant/URL de la pantalla principal y se mantiene aislada la sesión de cada CRM en el mismo dispositivo.

[2026-07-18] App staff / filtros de Clientes y Prospectos
- Las listas móviles permiten filtrar al instante por Empresas, Autónomos o Personas y buscar por los campos de contacto y ubicación ya cargados.
- No se modifican rutas ni respuestas de API: se reutilizan `client_type` y `prospect_type` presentes en los listados staff.

[2026-07-19] Gastos operativos / API REST y control agentic
- Se incorpora CRUD REST público y staff para gastos, con alta individual o por líneas atómica, filtros operativos y aislamiento estricto por `group_id`.
- Gastos reutiliza `commercial_documents:read|write` y la capacidad staff `proposals`; las acciones agentic permiten listar, leer, crear, editar y eliminar.
- Impacto: integraciones y agentes controlan Gastos con el mismo alcance de seguridad que Presupuestos, preservando validación de fecha, importe y vínculos CRM.

[2026-07-19] Gastos operativos / archivos vinculados
- El compositor individual puede crear un borrador válido al pulsar `Archivos`, abrir un elFinder compacto bloqueado y continuar guardando sobre ese mismo gasto.
- Cada gasto usa `uploads/media/expenses/YYYY-MM-DD/{id}` y el conector valida que el gasto pertenece al grupo activo antes de exponer la carpeta.
- La lista incorpora `Ver archivos` por gasto y el selector registra los archivos elegidos en `core_media` como `entity_type=expense`.

[2026-07-19] Gastos operativos / cabecera y conceptos
- Se añade `core_expense_lines`; cada gasto se modela como una cabecera con múltiples conceptos y la migración conserva históricos como una línea por registro.

[2026-07-18] App staff / portada productiva por tenant
- `GET /api/v1/staff/auth/me` incorpora `tenant.name` y `tenant.city` desde los ajustes de empresa para personalizar la portada móvil.
- La app adopta la paleta corporativa clara y su hero presenta identidad del tenant, ubicación y clima opcional no bloqueante; las métricas priorizan tareas, notas, agenda y pendientes.

[2026-07-19] App staff / operaciones rápidas de equipo
- `GET /api/v1/staff/members`, asignación en tareas y notas, y `POST /api/v1/staff/calendar` extienden las políticas existentes del CRM a la app companion.
- El móvil permite asignar responsables, compartir notas y crear eventos con participantes del mismo grupo, pero conserva en el CRM web la administración de permisos, recurrencias, invitaciones externas y automatizaciones.
- Seguridad: cada endpoint revalida sesión, capacidad de grupo y que los miembros seleccionados sigan activos dentro del tenant.
- Fecha: 2026-07-19
- Area(s): Core / Facturación / Documentos corporativos
- Impacto funcional:
  - se inaugura el catálogo corporativo `forge_classic_v1` y la selección global desde Configuración > Facturación;
  - los borradores fiscales congelan logo, datos de empresa, datos bancarios, pie y tokens visuales al crearse, preservando su salida histórica.
- Verificacion:
  - `php -l src/Billing/DocumentTemplateCatalog.php` OK;
  - `php -l src/Billing/DocumentContext.php` OK;
  - `php -l views/configuracion_facturacion.php` OK;
  - `php -l views/partials/gestion_facturacion.php` OK.

- Fecha: 2026-07-19
- Area(s): Gestión / Exportación documental
- Impacto funcional:
  - Facturación, Presupuestos y Gastos comparten la salida autenticada `document_export.php` y dejan de depender de los PDF simplificados de navegador;
  - el renderer incorpora el orden visual de columnas de la guía, barra corporativa roja y marca de agua en borradores.
- Verificacion:
  - `php -l src/Billing/DocumentRenderer.php` OK;
  - `php -l src/Billing/DocumentExportService.php` OK;
  - `php -l document_export.php` OK.

- Fecha: 2026-07-19
- Area(s): Datos / Gestión / API de Gastos
- Impacto funcional:
  - presupuestos y gastos congelan la plantilla corporativa al crearse mediante `template_snapshot_json`;
  - la creación de gastos por interfaz, REST/agente y la conversión comercial a presupuesto preservan la misma identidad documental.
- Verificacion:
  - `php -l src/Billing/DocumentTemplateSnapshot.php` OK;
  - `php -l src/Application/Service/ExpenseService.php` OK;
  - `php -l src/Application/Service/CommercialDocumentService.php` OK;
  - `php -l router.php` OK.

- Fecha: 2026-07-19
- Area(s): Core / Plantillas documentales
- Impacto funcional:
  - los tokens de marca almacenados en cada documento gobiernan ya el renderer PDF común;
  - una variante futura puede cambiar paleta y tratamiento visual sin bifurcar la composición ni afectar documentos históricos.
- Verificacion:
  - `php -l src/Billing/DocumentRenderer.php` OK;
  - `php -l src/Billing/DocumentExportService.php` OK.
[2026-07-19] Areas: App móvil / Módulos externos
Impacto funcional:
- Se crea el contrato declarativo `staff_mobile` para que módulos opcionales instalados y autorizados aparezcan dinámicamente en el companion Flutter.
- El core publica descubrimiento y dispatcher staff seguro; Fichador es el piloto con fichaje, ausencias y reportes propios, respetando GPS/geovalla del tenant.
- La app no ejecuta UI remota ni encola fichajes offline.
[2026-07-19] Core / Theme V2 fundacional y superficies compartidas
- `nexo-foundation` se incorpora como tema V2 nativo y predeterminado del motor, con lenguaje visual minimalista empresarial.
- Theme V2 se propaga a portal autenticado, login de portal y formulario público de Formularios, compilando los mismos tokens sin acoplarse al shell staff.
- El runtime tematiza CoreList, columnas, empty states, Virtual Select, CoreDatepicker/Flatpickr, slideover y overlays mediante contratos reutilizables.
- Se estabilizan las pruebas de contratos: las variables CSS locales no se tratan como tokens requeridos y el flujo de migración legacy de Theme Studio usa su propio fixture.

[2026-07-19] Core / Rendimiento de la shell
- FilePond, Virtual Select, Flatpickr e IMask dejan de descargarse en todas las vistas administrativas.
- `CRMAssetLoader` carga y deduplica sus scripts y estilos solo al detectar los contratos declarativos de cada primitive, incluidos fragmentos HTMX.
- No cambian rutas, permisos ni la API de los wrappers `CoreFilePond`, `CoreSelect`, `CoreDatepicker` y `CoreMask`.

[2026-07-19] Core / Gráficas bajo demanda
- Apache ECharts se difiere hasta que un contenedor de gráfica entra cerca del viewport, sin cambiar el contrato de dashboards ni los remounts HTMX.
- Los navegadores sin observador de intersección conservan la carga inmediata como compatibilidad.

[2026-07-19] Core / Layouts GridStack bajo demanda
- Intranet y Notas cargan GridStack y sus estilos al entrar en sus tableros editables; la shell administrativa deja de declararlo globalmente.
- No cambian persistencia de layouts, permisos ni las interacciones de arrastre/redimensión.

[2026-07-19] Core / Editor enriquecido bajo demanda
- EditorJS y sus plugins locales se retiran de la carga global y `CoreRichEditor` los resuelve al crear un editor.
- No cambian los contratos de edición ni de sincronización de contenido JSON/HTML.

[2026-07-19] Core / Animación bajo demanda
- Motion y canvas-confetti dejan de cargarse de forma global; sus wrappers los solicitan solo ante la primera animación o celebración válida.
- Se preservan `prefers-reduced-motion`, la preferencia de usuario y el evento `crm:celebrate`.

[2026-07-19] Core / Sidebar ClickUp cacheado
- Los recientes y KPIs enriquecidos de los flyouts del sidebar se conservan 15 segundos por grupo mediante la caché configurada (Redis o fallback de archivos).
- El badge de tickets sin leer no se comparte ni se cachea: conserva su cálculo por usuario en cada render.

[2026-07-19] Core / Geo bajo demanda
- Leaflet, su CSS y `CoreGeoMap` dejan de formar parte de la shell administrativa; se solicitan al abrir los mapas de Inmobiliaria o Partes.
- La configuración de iconos de Leaflet viaja con el runtime geo y los consumidores esperan la promesa deduplicada del cargador.

[2026-07-19] Documentación / Contrato de módulos para assets diferibles
- Las guías interna y externa establecen que `core.geo.leaflet` no garantiza globals y que las vistas deben resolver `CRMAssetLoader.load('geo')` antes de usar mapas.
- Se sustituyen los snippets de Leaflet global por `CoreGeoMap` bajo demanda y se actualiza el contrato de rutas.

[2026-07-19] Documentación / Matriz completa de assets diferibles
- La matriz pública e interna cubre EditorJS, FilePond, Virtual Select, Flatpickr, IMask, ECharts, GridStack, Geo, Motion y Confetti, con sus wrappers y claves de loader.
- Tagify, Lucide y ApexCharts se declaran expresamente como globales mientras se mantenga su contrato de compatibilidad.

[2026-07-19] Core / Estadísticas de Dashboard cacheadas
- `actions/dashboard/stats.php` conserva durante 15 segundos el agregado compartido usado por el Dashboard staff y su recurso API.
- Se evitan lecturas y recorridos repetidos de tablas operativas; si la caché falla, se conserva el cálculo directo.

[2026-07-19] Core / Índice de auditoría para Dashboard
- Las migraciones MySQL y SQLite incorporan `idx_core_audit_resource_event_created` sobre `(resource_type, event_name, created_at)` para el agregado de respuesta de leads.
- No cambia el modelo ni las consultas funcionales; reduce el coste de filtrar y ordenar auditoría en carga fría.

[2026-07-19] Core / Dashboard en frío
- Las comprobaciones de existencia de tablas se memoizan dentro de cada cálculo de estadísticas, evitando consultas de esquema repetidas entre widgets.

[2026-07-19] Core / Renderer de gráficas de Dashboard
- Se conserva ECharts como renderer oficial de las gráficas de Dashboard; no se introduce ApexCharts como alternativa.
- ApexCharts queda marcado como legado en retirada; su inventario revela consumidores core y externos que deben migrarse a ECharts antes de retirar el vendor y wrapper.

[2026-07-19] Core / Migración completa de gráficas a Apache ECharts
- Retirados ApexCharts, `core-charts.js`, su descriptor del loader, la carga global del shell, el bootstrap del router aislado y el CDN heredado.
- Las gráficas declarativas y directas de core y módulos se montan mediante `CRMECharts`; el renderer se carga bajo demanda con el descriptor `echarts`.
- El contrato de módulos pasa a ser únicamente `data-crm-chart="echarts"` y `window.CRMECharts`; se actualizan guías, capacidades y ejemplos públicos.

[2026-07-19] Core / Calendario escalable con alta densidad
- La agenda mensual oculta por defecto actividad histórica de alto volumen (leads, notas, tickets y conversiones); un control la incorpora de forma explícita sin perder acceso a esos datos.
- `calendar_fetch_core_events()` evita esas consultas cuando no son necesarias, memoiza metadatos de esquema y agrupa participantes/propietarios de eventos propios.
- La cuadrícula limita filas visibles por día y abre el resto en popover; las migraciones añaden el índice `(event_id, user_id)` para el feed agrupado.

[2026-07-19] Core / Calendario: navegación HTMX del filtro de actividad
- El control de actividad solicita expresamente el fragmento `router.php?view=calendario`; antes inyectaba `admin.php` (el shell entero) en `#main-content`.
- Se evita así la duplicación visual de sidebar/header y la redeclaración de `handleSidebarRevalidate` al alternar el filtro.

[2026-07-19] Core / Calendario: carga inicial sin duplicar iconos
- La vista deja de solicitar Lucide de nuevo cuando ya lo aporta la shell administrativa; conserva un fallback para uso embebido o aislado.
- FullCalendar e iconos de fallback se resuelven en paralelo, reduciendo la ruta crítica de la primera entrada al calendario.
- `action=feed` expone `Server-Timing: calendar-feed` para medir de forma separada backend y renderizado desde DevTools.

[2026-07-19] ThemeV2 / Dashboards: Pizarras en Nex Foundation
- Corregida la regla de carriers `elevated`: las tarjetas reales no quedan transparentes cuando usan `data-layout-item`.
- Pizarras declara el dashboard semántico y sus widgets pasan a consumir tokens ThemeV2 de superficie, borde, sombra y contenido.
- Los gráficos circulares ECharts con total cero dejan de representar segmentos equivalentes ficticios y muestran un estado vacío.
- Fecha: 2026-07-19
- Area(s): Dashboard / Analítica operativa / Rendimiento
- Impacto funcional:
  - Panel incorpora evolución semanal de leads creados y conversiones registradas; el dato reutiliza el agregado ya cacheado, sin una petición adicional ni carga global de ECharts;
  - Tickets incorpora antigüedad de abiertos por cuatro tramos, calculada en una agregación de servidor;
  - Gestión incorpora evolución mensual de importe de propuestas y presupuestos por tenant, con estado vacío cuando no hay histórico;
  - el agregado de salud del Panel reconoce ambas generaciones de `job_monitor_snapshots`, evitando que una variante de esquema cancele todo el payload analítico.
- Verificacion:
  - `php -l actions/dashboard/stats.php` OK;
  - `php -l views/dashboard.php` OK;
  - `php -l views/tickets.php` OK;
  - `php -l views/gestion.php` OK;
  - ejecución contra la BD activa: 12 puntos de evolución, agregación de antigüedad y agrupaciones mensuales OK.
- Fecha: 2026-07-19
- Area(s): Core UI / Theme V2 / Nexo Foundation
- Impacto funcional:
  - los dashboards de Nexo Foundation compactan el espacio entre widgets y sus rejillas KPI en escritorio;
  - se anulan también los márgenes verticales heredados de `space-y-6`, que antes impedían que el `gap` del canvas surtiera efecto;
  - el cambio queda aislado al tema fundacional y preserva la lectura, el tamaño táctil móvil y los temas cromáticos.
- Verificacion:
  - selectores Theme V2 comprobados contra `#dashboard-layout` y canvases `*-dashboard-layout`.

[2026-07-19] App móvil / Portal cliente v1
- Portal móvil operativo: tickets con creación y respuesta, conversaciones, conocimiento compartido, próximas reuniones y presupuestos enviados con aceptación o rechazo confirmado.
- Todas las consultas y mutaciones se resuelven por el `client_id` del token de portal; no existe selección de cliente desde la app.
- El logout móvil revoca el token `prt_` en servidor y borra la sesión persistida localmente.
- Las facturas se difieren expresamente hasta centralizar su regla de pertenencia comercial.

[2026-07-19] App móvil / Build macOS universal
- Se añade `app_android_flutter/build_macos_app.sh`, equivalente al empaquetado Windows: prepara la plataforma macOS, dependencias e icono, genera la app release y un ZIP distribuible.
- El script verifica obligatoriamente que el binario final contiene `arm64` y `x86_64`; no declara un artefacto universal sin comprobarlo.

[2026-07-21] Control Plane / Stripe / Retención fiscal de tenants
- Tras `customer.subscription.deleted`, el control plane inspecciona el ledger fiscal del tenant y aplica 90 días de retención con actividad fiscal (o ante error de comprobación) y 30 días cuando se verifica su ausencia.
- El tenant se detiene de forma efectiva, partner y administrador reciben aviso inicial y después recordatorios semanales diferenciados por destinatario.
- Al vencimiento se genera un job persistente de purga: vuelve a comprobar que el plazo terminó y destruye runtime, archivos y base de datos; el control plane conserva el estado/auditoría de la purga.
- Se añade la migración `20260721_0011_billing_retention_policy.sql` y pruebas unitarias de política de retención.
- Fecha: 2026-07-20
- Area(s): Core / Usuarios / Grupos / Permisos
- Impacto funcional:
  - el alta y edición de usuarios exige un grupo existente; la interfaz propone `Usuarios` por defecto y el servidor rechaza grupos vacíos o inexistentes;
  - el perfil base `Usuarios` pasa a un mínimo operativo sin Configuración, módulos, aplicaciones ni permisos de administración;
  - la navegación modular, el menú de perfil ClickUp, el perfil legacy, búsqueda, launchpad, campañas y altas rápidas respetan el permiso efectivo, evitando enlaces visuales hacia superficies no autorizadas;
  - permisos no registrados quedan denegados por defecto para grupos no administradores.
- Verificación:
  - sintaxis PHP de los seis archivos afectados OK;
  - comprobación runtime para `Usuarios`: `dashboard.ver=1`, `configuracion_general.ver=0`, `configuracion_modulos.ver=0`, `apps.ver=0`.

- Fecha: 2026-07-20
- Area(s): Core UI / Sidebar ClickUp
- Impacto funcional:
  - el menú contextual de fijación del sidebar conserva sus listeners globales pero vuelve a enlazar el menú renderizado por HTMX después de cada operación;
  - las opciones del componente común de menú contextual se ejecutan antes de cerrar y vaciar el panel.
- Verificación:
  - `php -l views/sidebar_clickup.php` OK;
  - `node --check assets/js/core-pines.js` OK.

- Fecha: 2026-07-20
- Area(s): Configuración / Theme Studio
- Impacto funcional:
  - el guardado de borradores conserva el reemplazo atómico en sistemas compatibles y usa una sustitución segura para volúmenes Windows/SMB que no admiten `rename()` sobre un destino existente;
  - al crear una copia v2 desde un tema legacy, la respuesta abre el nuevo slug editable y no vuelve a la fuente;
  - Studio deja de abrir un tema implícito: muestra una entrada para elegir una base o se abre desde `Editar en Studio`;
  - la preview recibe los cambios de color, tipografía, radios, estados y preset antes de guardar.
- Verificación:
  - sintaxis PHP de servicio, acciones, vistas y preview OK;
  - `php tests/theme_studio_test.php`: 12 pruebas superadas.
- Fecha: 2026-07-21
- Área(s): Facturación / VERI*FACTU
- Impacto funcional:
  - la configuración fiscal permite validar localmente el certificado P12/PFX antes de persistirlo: contraseña, clave privada, vigencia y titular público;
  - la validación no revela secretos, no guarda cambios y no remite información a AEAT;
  - el preflight de producción reutiliza la misma comprobación criptográfica, en lugar de limitarse a comprobar que la ruta sea legible.
- Verificación:
  - `php -l src/Billing/Verifactu/VerifactuService.php` => OK.
  - `php -l views/configuracion_facturacion.php` => OK.
  - la prueba de certificado queda preparada en `tests/verifactu_certificate_validation_test.php`; este entorno omite su ejecución porque no dispone de OpenSSL ni PDO SQLite.
- Fecha: 2026-07-21
- Área(s): Docker / runtime fiscal
- Impacto operativo:
  - la imagen CRM exige `ext-openssl` durante el build, requisito necesario para abrir P12/PFX y firmar remisiones VERI*FACTU;
  - el healthcheck de tenant comprueba OpenSSL antes del endpoint HTTP, por lo que una imagen incompatible no se declara saludable tras un despliegue o actualización.

- Fecha: 2026-07-21
- Área(s): Facturación / separación test-producción
- Impacto funcional:
  - con VERI*FACTU configurado en entorno `test`, emitir un borrador crea una simulación `TST` aislada, sin ejercicio ni serie fiscal oficial, encadenamiento, hash, QR ni remisión a AEAT;
  - las simulaciones se identifican explícitamente como “sin validez fiscal” en listado y documentos exportados, y no pueden encolarse, rectificarse o anularse como facturas reales;
  - métricas, numeración y última emisión fiscal cuentan exclusivamente documentos con estado `issued`.
- Verificación:
  - sintaxis PHP de servicio, exportador, renderer y vista de facturación OK.

- Fecha: 2026-07-21
- Área(s): Configuración / Facturación fiscal
- Impacto funcional:
  - la postura fiscal (motor, entorno y estado) aparece antes del runtime comercial;
  - la identidad del SIF se muestra como información administrada por plataforma y el backend ignora modificaciones enviadas desde el tenant;
  - los datos fiscales se precargan desde la configuración general cuando no existían y siguen siendo editables para reflejar una identidad fiscal distinta;
  - el certificado P12/PFX se carga mediante FilePond y se almacena fuera de la raíz pública, sin rutas de servidor expuestas al usuario.
  - la consola se organiza en pestañas: Alta fiscal, Motor y entorno, Emisor, Certificado y Documentos y series; el checklist de Alta fiscal enlaza directamente a cada área.

- Fecha: 2026-07-22
- Área(s): Theme V2 / runtime de dashboards
- Impacto funcional:
  - el runtime base de `dashboard-layout` ya no fuerza el fondo de card genérica sobre bloques `hero` que los módulos renderizan con identidad propia;
  - se corrige el lavado visual de dashboards modulares como ERP bajo temas claros (`forge`, `nexo-foundation`) y se conserva el comportamiento esperado en temas oscuros.
- Verificación:
  - `php tests/themes_contract_test.php` => OK.
  - `php tests/theme_studio_test.php` => OK.

- Fecha: 2026-07-22
- Área(s): ERP / TPV operativo
- Impacto funcional:
  - la creación de venta en `erp_logistica_pos` se reorganiza como flujo guiado de una sola pantalla en lugar de una rejilla plana de campos;
  - el formulario se divide en pasos visibles: datos de venta, líneas del ticket y notas, con un lateral fijo de resumen, checklist y CTA principal;
  - el patrón queda orientado a perfiles operativos poco técnicos y sirve como base visual para replicarlo en otras vistas `erp_*` con captura de datos;
  - `kiosko` adopta la misma estructura para mantener coherencia visual en la subfamilia POS;
  - el patrón visual se eleva a `views/partials/erp_operation_form_styles.php` como base transversal ERP; POS mantiene un wrapper local de compatibilidad, y `recepciones`, `compras/pedidos`, `envios/procesar` y `ventas/pedidos` ya consumen la base compartida en sus flujos de alta.
- Verificación:
  - `php -l modules/erp_logistica_pos/views/tpv.php` => OK.
  - `php -l modules/erp_logistica_pos/views/kiosko.php` => OK.
  - `php -l modules/erp_logistica_pos/views/_form_layout_styles.php` => OK.
  - `php -l views/partials/erp_operation_form_styles.php` => OK.
  - `php -l modules/erp_logistica_recepcion/views/recepciones.php` => OK.
  - `php -l modules/erp_logistica_compras/views/pedidos.php` => OK.
  - `php -l modules/erp_logistica_envios/views/procesar.php` => OK.
  - `php -l modules/erp_logistica_ventas/views/pedidos.php` => OK.

- Fecha: 2026-07-22
- Área(s): ERP / Almacenes / Entradas
- Impacto funcional:
  - la creación de entradas de stock en `erp_logistica_almacenes` deja de mostrarse como una rejilla inline y adopta el patrón guiado ERP compartido;
  - el alta se organiza en tres bloques visibles: destino, material recibido y contexto, con un lateral fijo de resumen, checklist y CTA principal;
  - la lógica de guardado, filtros y listado no cambia; solo se corrige la lectura operativa para perfiles poco técnicos.
- Verificación:
  - `php -l modules/erp_logistica_almacenes/views/entradas.php` => OK.

- Fecha: 2026-07-22
- Área(s): ERP / Almacenes / Salidas
- Impacto funcional:
  - la creación de salidas de stock en `erp_logistica_almacenes` abandona la rejilla inline y adopta el mismo patrón guiado compartido que entradas;
  - el flujo queda dividido en origen, material a descontar y motivo del movimiento, con lateral fijo de resumen, checklist y CTA principal;
  - la lógica de stock, filtros y listado se mantiene; cambia únicamente la organización visual y la lectura operativa.
- Verificación:
  - `php -l modules/erp_logistica_almacenes/views/salidas.php` => OK.

- Fecha: 2026-07-22
- Área(s): ERP / Almacenes / Reubicaciones
- Impacto funcional:
  - la creación de reubicaciones en `erp_logistica_almacenes` deja de presentarse como un bloque plano de campos y pasa a un flujo guiado que agrupa contexto, material y justificación;
  - origen y destino se leen como una sola operación física interna, con lateral fijo de resumen, checklist y CTA principal;
  - la lógica de guardado, filtros y listado no cambia; se corrige únicamente la jerarquía visual y la comprensión operativa.
- Verificación:
  - `php -l modules/erp_logistica_almacenes/views/reubicaciones.php` => OK.

- Fecha: 2026-07-22
- Área(s): ERP / Almacenes / Transferencias
- Impacto funcional:
  - la creación de transferencias en `erp_logistica_almacenes` abandona la rejilla inline y adopta el patrón guiado ERP compartido;
  - el flujo queda organizado como ruta entre almacenes, material transferido y contexto logístico, con lateral fijo de resumen, checklist y CTA principal;
  - la lógica de trazabilidad, filtros y listado se mantiene; cambia únicamente la organización visual y la lectura operativa.
- Verificación:
  - `php -l modules/erp_logistica_almacenes/views/transferencias.php` => OK.

- Fecha: 2026-07-22
- Área(s): ERP / Almacenes / Inventario
- Impacto funcional:
  - la creación de conteos físicos en `erp_logistica_almacenes` abandona la rejilla inline y adopta el patrón guiado ERP compartido;
  - el flujo queda dividido en ámbito del conteo, resultado físico y contexto, con lateral fijo de resumen, checklist y CTA principal;
  - la tabla de saldos y los filtros se mantienen; cambia únicamente la organización visual y la lectura operativa del alta.
- Verificación:
  - `php -l modules/erp_logistica_almacenes/views/inventario.php` => OK.

- Fecha: 2026-07-22
- Área(s): ERP / Catálogo / Maestros simples
- Impacto funcional:
  - las altas de `marcas`, `categorías`, `etiquetas` y `tipos` dejan de mostrarse como formularios inline mínimos y pasan al patrón guiado ERP compartido;
  - aun siendo formularios cortos, ahora usan la misma jerarquía visual: bloque principal, lateral de resumen, checklist y CTA fijo;
  - no cambia la lógica de guardado ni los listados; cambia únicamente la lectura operativa y la coherencia visual con el resto del ERP.
- Verificación:
  - `php -l modules/erp_logistica_catalogo/views/marcas.php` => OK.
  - `php -l modules/erp_logistica_catalogo/views/categorias.php` => OK.
  - `php -l modules/erp_logistica_catalogo/views/etiquetas.php` => OK.
  - `php -l modules/erp_logistica_catalogo/views/tipos.php` => OK.

- Fecha: 2026-07-22
- Área(s): ERP / Catálogo / Atributos
- Impacto funcional:
  - la creación de atributos en `erp_logistica_catalogo` abandona el bloque inline técnico y adopta el patrón guiado ERP compartido;
  - nombre, tipo de dato y ámbito ahora se leen como una sola definición funcional, con lateral fijo de resumen, checklist y CTA principal;
  - no cambia la lógica de guardado ni el listado; cambia únicamente la jerarquía visual y la comprensión operativa del alta.
- Verificación:
  - `php -l modules/erp_logistica_catalogo/views/atributos.php` => OK.

- Fecha: 2026-07-22
- Área(s): ERP / Catálogo / Precios
- Impacto funcional:
  - la creación de tarifas en `erp_logistica_catalogo` abandona el inline form plano y adopta el patrón guiado ERP compartido;
  - el alta se divide en producto base, definición comercial y condiciones de aplicación, con lateral fijo de resumen, checklist y CTA principal;
  - la lógica de guardado, filtros y listado no cambia; solo se corrige la lectura operativa de la creación de precios.
- Verificación:
  - `php -l modules/erp_logistica_catalogo/views/precios.php` => OK.

- Fecha: 2026-07-22
- Área(s): ERP / Catálogo / Packs
- Impacto funcional:
  - la creación de packs en `erp_logistica_catalogo` abandona el inline form antiguo y adopta el patrón guiado ERP compartido;
  - el alta se reorganiza en identidad del pack, lectura comercial y composición, con lateral fijo de resumen, checklist y CTA principal;
  - la lógica de guardado, filtros y listado no cambia; se corrige únicamente la jerarquía visual y la comprensión operativa de la composición.
- Verificación:
  - `php -l modules/erp_logistica_catalogo/views/packs.php` => OK.

- Fecha: 2026-07-22
- Área(s): ERP / Catálogo / Productos
- Impacto funcional:
  - la creación de productos en `erp_logistica_catalogo` abandona el inline form plano y adopta el patrón guiado ERP compartido;
  - el alta se reorganiza en identidad maestra, lectura económica y contexto operativo, con lateral fijo de resumen, checklist y CTA principal;
  - la lógica de guardado, filtros y listado no cambia; se corrige únicamente la jerarquía visual y la comprensión operativa de la ficha maestra.
- Verificación:
  - `php -l modules/erp_logistica_catalogo/views/productos.php` => OK.

- Fecha: 2026-07-22
- Área(s): ERP / UI compartida / Formularios guiados
- Impacto funcional:
  - el parcial `views/partials/erp_operation_form_styles.php` deja de permitir colapsos por contenido en grids y cabeceras del patrón ERP compartido;
  - los campos pasan a anclarse al ancho real de su columna, incluyendo inputs, textareas y selects enriquecidos, reduciendo compresiones como las vistas en `Nombre` o en líneas de composición;
  - `catálogo/packs` adopta además la rejilla específica de línea para `producto + cantidad`, evitando que el selector se rompa o baje fuera de la fila en composiciones repetidas.
- Verificación:
  - `php -l views/partials/erp_operation_form_styles.php` => OK.
  - `php -l modules/erp_logistica_catalogo/views/packs.php` => OK.

- Fecha: 2026-07-22
- Área(s): ERP / UI compartida / Selectores enriquecidos y POS
- Impacto funcional:
  - el wrapper visual POS `_form_layout_styles.php` adopta las mismas defensas de ancho y wrapping que el patrón ERP compartido;
  - `assets/css/theme-runtime-v2.css` deja de respetar el `max-width:250px` nativo de `VirtualSelect` dentro de `#main-content`, de modo que los selectores enriquecidos ocupan realmente la columna que les corresponde;
  - se reduce el riesgo de selects comprimidos o desalineados en vistas ERP con HTMX y DS v2, incluso fuera de `packs`.
- Verificación:
  - `php -l modules/erp_logistica_pos/views/_form_layout_styles.php` => OK.

[2026-07-22] UX ERP ventas: afinada la vista de pedidos para eliminar compactación residual en selectores de cabecera; se consolida patrón 12 / 6-6 sobre la base compartida de formularios guiados.

[2026-07-22] UX ERP: lote adicional de estandarización visual en pedidos de compra, reubicaciones y procesamiento de envíos para evitar selectores comprimidos y mejorar lectura operativa en escritorio.

[2026-07-22] Fix backend ERP informes: `modules/erp_logistica_ventas/views/informes.php` deja de lanzar `SQLSTATE[42S02]` por falta de `erp_sales_stock_reservations`; el bloque de disponibilidad se vuelve tolerante a migraciones incompletas.

[2026-07-22] Docker tenants: retirado `wserver` del template `docker/tenant/docker-compose.yml`, eliminado `docker/migrate_wserver_env_legacy.py` y borrado el placeholder `docker/tenant/data/wserver_tokens/.gitkeep`. El runtime soportado del tenant Docker queda solo con `app`, sin referencias activas al antiguo servicio WhatsApp/Baileys.

[2026-07-22] Cron Docker / cola: corregido el fatal `Cannot redeclare column_exists()` al procesar cron de tenants con jobs pendientes. `db.php` pasa a ser idempotente y los job handlers de correo, push, escalados y Verifactu dejan de recargarlo con `require`, usando `require_once`.

[2026-07-22] Cron Docker / rendimiento y aislamiento: introducido `db_runtime.php` para cron y jobs, evitando bootstrap de esquema y migraciones en cada ciclo. `db.php` mantiene el bootstrap completo para flujos de instalación/migración, pero ya reutiliza la conexión global del proceso cuando existe.

[2026-07-22] Control Plane / Checkout partner: corregido el asistente de alta cuando el catálogo contenía módulos de pago aún sin oferta Stripe para partners. El acceso a `stripe_price_id` sobre una oferta inexistente abortaba la carga del catálogo completo, ocultando incluso el selector de CRM base. Ahora el CRM y el resto de módulos siguen disponibles; los módulos sin precio publicado se muestran deshabilitados hasta sincronizarlos desde Facturación. Añadida prueba de regresión del escenario.

[2026-07-22] Control Plane / altas directas: administración puede crear un tenant en modalidad `admin_courtesy` sin una oferta mensual publicada. Checkout mantiene la exigencia de una oferta directa válida; la cortesía queda exenta de facturación hasta que administración elija posteriormente una oferta publicada desde `Comenzar cobro`, que crea el Checkout y fija esa oferta en el tenant.
- 2026-07-22: Se añadió trazabilidad operativa al envío de correos de tickets. Ahora el CRM registra si el correo se descarta por outbound deshabilitado, SMTP no disponible/incompleto, error de encolado o encolado correcto. Impacto: soporte y despliegue pueden diagnosticar incidencias de email sin depender de reproducciones ciegas ni revisar solo el cron.
- 2026-07-22: Se corrigió la mezcla conceptual entre SMTP transaccional de plataforma e IMAP operativo en la configuración de correo. En modo plataforma ya no se exponen host/usuario/remitente como si fueran credenciales del cliente, y el dashboard deja claro que la bandeja agentica depende de IMAP real. Impacto: evita configuraciones erróneas y reduce falsas expectativas de lectura/sync sobre cuentas que solo sirven para salida transaccional.
- 2026-07-22: Se endureció el guardado de configuración SMTP para limpiar automáticamente residuos de SMTP propio al volver a `smtp_mode=platform`. Impacto: evita estados híbridos históricos en `settings`, hace coherente la UI con el runtime y elimina la recarga de datos de plataforma dentro del panel “SMTP propio”.
- 2026-07-22: Se reforzó el sistema de encolado de correos. `queued_mailer` ahora deja traza cuando un correo no se puede encolar o sí entra en cola; el `Worker` registra reintentos y caída en `failed_jobs`; y `JobDispatcher` conserva `max_attempts` al reinyectar jobs fallidos. Impacto: el diagnóstico de tickets, formularios, recordatorios y otras notificaciones deja de depender de fallos silenciosos.
- 2026-07-22: Las notificaciones por correo de formularios dejan de abortar en silencio cuando outbound está desactivado, SMTP no está disponible o el encolado falla. Impacto: soporte puede distinguir entre “evento no generó email” y “evento sí generó email pero falló configuración o cola”.
- 2026-07-22: El versionado del CRM deja de depender de cambios manuales en `.env`. `build.bat` incrementa ahora una versión numérica monotónica por cada build mediante `docker/bump_app_version.py`, propagándola a `.env.example`, `.env` local y `docker/tenant/.env.crm`. Impacto: cada build queda identificada con un número único y el despliegue tenant puede sincronizar exactamente qué build está ejecutando.
- 2026-07-22: La configuración general del CRM muestra ahora la `Versión CRM` y la `Revisión assets` activas en la instancia. Impacto: soporte, QA y despliegue pueden validar desde la UI qué build y qué revisión de recursos están realmente cargadas sin inspeccionar archivos de entorno.
- 2026-07-22: Corregido un fallo de ámbito introducido al optimizar cron con `db_runtime.php`: los jobs ya no asumían una variable local `$pdo` después de que `require_once` reutilizara el bootstrap ya cargado. El error afectaba a correo y al resto de handlers de cola; ahora todos toman la conexión desde `$GLOBALS['pdo']`. Se incorpora además `bin/mail_queue_diagnose.php` para inspeccionar SMTP y cola `email` sin revelar secretos y ejecutar una prueba real por el mismo handler CLI. Impacto: los emails encolados vuelven a poder ejecutarse y soporte puede separar en minutos un problema de encolado, worker, red SMTP o credenciales.
- 2026-07-22: Corregidos los enlaces y la presentación de correos transaccionales. Las URLs absolutas usan ahora el dominio canónico del tenant (`APP_URL`/`CRM_PUBLIC_BASE_URL`) sin arrastrar rutas de cron o API; los CTA de restablecimiento, tareas, tickets y calendario apuntan al CRM correcto. El logo de plantilla pasa a PNG para compatibilidad de clientes de correo y calendario entrega sus datos con el contrato HTML compartido. Impacto: CTA operativos válidos y correos de calendario con formato visual completo.
- 2026-07-22: El portal `docker/control_plane` deja de depender de que todo el contexto comercial partner esté íntegro para poder entrar en `/partner`. `partner_dashboard()` sanea `partner_id` y encapsula con degradación segura los bloques de invitaciones, `tenant_requests`, ofertas/checkout partner, tenants, demos, perfil/comisiones/red y `background_jobs`, registrando la causa exacta en log en vez de devolver `500`. Impacto: el login partner puede seguir operativo aunque haya tablas, columnas o datos desalineados en la capa comercial auxiliar; soporte puede identificar el punto roto por las nuevas trazas `Error cargando ... del partner`.
- 2026-07-22: Corregido el asistente de alta de tenant para partners cuando aún no existe una oferta CRM marcada para ese canal. El catálogo mantiene preferencia absoluta por ofertas `partner`, pero puede usar temporalmente una oferta `direct` publicada y muestra un aviso explícito; el Checkout acepta esa misma oferta. Impacto: el paso de selección vuelve a mostrar precios y permite continuar, sin ocultar la necesidad de publicar una tarifa partner propia cuando el canal deba diferenciar precios.
- 2026-07-22: Corregido un bloqueo adicional del asistente partner: el modo resiliente de `/partner` no debe vaciar el catálogo CRM cuando falta el perfil comercial o su `partner_id`. El nivel cae a `bronze`, pero las ofertas publicadas siguen disponibles y el paso de selección puede continuar. Impacto: una cuenta partner parcialmente migrada ya no pierde acceso a las tarifas ni queda bloqueada antes de Checkout.
- 2026-07-23: Se crea el onboarding comercial público `/order` y la invitación directa por email. El cliente selecciona CRM y módulos de catálogo `direct`, sin descuentos partner; Stripe crea una suscripción con 14 días de prueba y el webhook inserta los módulos de pago único solo en la primera factura. Impacto: una landing externa puede vender sin acceso al panel y los contratos quedan congelados/auditables antes del pago.
- 2026-07-23: El alta manual de Administración pasa a ser exclusivamente `admin_courtesy`, sin selector de oferta ni conversión posterior a Checkout. Impacto: se elimina la vía de venta no asistida desde administración y se preserva la separación legal/operativa entre cortesía interna y venta al cliente.
- 2026-07-23: El iframe de venta pública se protege con `frame-ancestors` configurable, por defecto limitado a `nexgestion.es` y `forgenex.com` más sus subdominios; Stripe se abre fuera del frame. Impacto: el formulario se puede integrar de forma controlada en landings autorizadas sin exponerlo a framing de terceros.
- 2026-07-23: El `control_plane` unifica la operativa de altas y colas en una sola vista `operations` para administración y en un bloque único equivalente para partners. Cada solicitud incorpora el último estado técnico de `background_jobs`, con filtros operativos por checkout, provisioning, fallo, vivo o cerrado, y se preserva compatibilidad con las URLs antiguas de `requests` y `queues`. Impacto: menos navegación cruzada para seguimiento, menos riesgo de perder incidencias técnicas asociadas a una venta y una lectura más clara del estado real de cada alta.
- 2026-07-23: El provisioning de tenants en `control_plane` ya no deja las altas fallidas en un estado muerto ni reteniendo el `slug` técnico por restos parciales. El worker limpia artefactos antes de reintentar, reencola automáticamente hasta `CP_TENANT_PROVISION_AUTO_RETRIES` y, al agotarse, expone en administración acciones explícitas de `REINTENTAR` y `LIBERAR SLUG` sobre la solicitud fallida. Impacto: recuperación operativa sin perder la venta/contrato, menos bloqueo por slugs huérfanos y menor intervención manual en fallos transitorios de despliegue.
- 2026-07-23: Las invitaciones comerciales del `control_plane` pasan de correo plano a email HTML multipart con logo, CTA y mensaje de onboarding. Los formularios públicos de cliente usan `CP_CUSTOMER_TURNSTILE_ENABLED` separado del login y desactivado por defecto para no cargar Turnstile en dominios/iframes no autorizados; además, el dominio externo se deriva siempre del slug y deja de ser editable por cliente o partner. Impacto: menor fricción en el alta, menos errores 400 de Cloudflare y menos solicitudes con dominios inválidos introducidos por usuarios finales.
- 2026-07-23: Las invitaciones comerciales guardan desde ahora un `public_token` recuperable para mostrar acciones de copia de enlace. Administración puede copiar links pendientes o generar uno nuevo para invitaciones antiguas/caducadas sin reenviar email; partner puede copiar el enlace cuando existe y regenerarlo mediante reenvío. Impacto: el alta se puede acelerar por WhatsApp u otros canales sin romper la seguridad de los tokens ya almacenados solo como hash.
- 2026-07-23: La creación de demos efímeras en `control_plane` pasa a background jobs. El botón reserva slot y credenciales, muestra respuesta inmediata y el worker provisiona en segundo plano con notificación por correo al finalizar; la UI refleja `Creando` para jobs `queued/running`. Impacto: ningún admin/partner queda atrapado mirando un POST largo ni teme abandonar la página durante el despliegue.
- 2026-07-23: Administración incorpora una pestaña `Sistema` con métricas locales de servidor y Docker: CPU/load, RAM, disco, contenedores, consumo por contenedor, imágenes/builds antiguas, imágenes dangling, volúmenes huérfanos y errores de lectura. Impacto: soporte tiene una vista 360 rápida del ecosistema local sin entrar por SSH ni ejecutar comandos destructivos.
2026-07-23 - Booking CRM
- Fix bug: endpoint público de reserva podía devolver 500 por clase `BookingService` no cargada explícitamente.
- Nueva funcionalidad: horarios nombrados asignables por servicio; el horario global queda como fallback/compatibilidad.
- Seguridad funcional: la creación de cita valida en servidor días y franja del horario del servicio, no solo los slots mostrados al usuario.
- Operación: nueva acción de módulo `save_schedule` declarada en `GestorModulos`.

## 2026-07-23 - Primitiva visual de listados
- Corregida en el runtime común la disposición de orden y paginación de las vistas de listas: ya no se montan con Virtual Select ni heredan su ancho completo.
- La regla reconoce el contrato de toolbar/footer y los IDs estándar de grid; los filtros de negocio mantienen el selector enriquecido.
- Agenda pasa a usar el hero compartido del CRM y conserva su acción de abrir la página pública.

## 2026-07-23 - Tareas adopta el listado estándar
- La vista Lista de Tareas usa las primitivas compartidas de toolbar y footer, alineando filtros, orden, columnas y paginación con Notas.
- Se conserva toda la interacción existente: HTMX, filtros, cursor, orden y preferencias de columnas.

## 2026-07-23 - Fix visual Agenda
- La barra de filtros, orden, columnas y paginación vuelve a mostrarse horizontalmente en la Agenda.
- Se evita que los wrappers de Virtual Select expandan a ancho completo los controles compactos.

## 2026-07-23 - Unificación de horarios de reservas
- Se retira el horario global duplicado del panel de Agenda.
- Cada servicio usa su horario asignado o el horario predeterminado, sin configuraciones paralelas editables.

## 2026-07-23 - Reserva pública
- Resuelto el error 500 al confirmar una reserva desde la página pública.

## 2026-07-23 - Comunicación de reservas
- Las nuevas reservas avisan al equipo de Agenda dentro del CRM y por email HTML.
- El cliente recibe un correo HTML de reserva confirmada o no confirmada al resolver su solicitud.

## 2026-07-23 - ERP: ciclo modular de stock y limpieza de esquema

- Ventas y POS incorporan la dependencia declarativa y la capacidad de Almacenes que ya consumía su runtime; el gestor modular instala y activa ahora el proveedor de stock antes de esas superficies.
- Los SQL de instalación/desinstalación recuperan simetría: Almacenes instala el balance por ubicación y POS, Envíos y Ventas eliminan todas sus tablas propias al desinstalarse.
- Impacto: se evitan esquemas de stock creados fuera del lifecycle modular y datos operativos huérfanos tras desinstalar un módulo ERP.
- Fecha: 2026-07-23
- Area(s): App Flutter / Notificaciones core / API staff / Docker tenant
- Impacto funcional:
  - se añade FCM HTTP v1 como segundo canal del core: Web Push del navegador se conserva y la app staff recibe el mismo aviso sin acoplar tickets, tareas, agenda o fichador a Firebase;
  - cada tenant registra tokens FCM propios en `mobile_push_devices`; el token se vincula exclusivamente al usuario de la sesión staff, se desactiva si FCM lo declara inválido y no se expone en API ni logs;
  - la app inicializa FCM sólo en Android/iOS, solicita permiso tras la sesión staff, registra/renueva el token y lo revoca al cerrar sesión;
  - Android prepara Google Services y `POST_NOTIFICATIONS` durante el build; iOS sigue pendiente de su `GoogleService-Info.plist` y APNs.
- Contratos afectados:
  - `POST|DELETE /api/v1/staff/mobile-push/devices`;
  - automatizaciones `send_push_notification` y notificaciones core no marcadas como `skip_push` usan ambos canales.
- Verificacion:
  - `php -l` OK para servicio, jobs, trigger, API y helpers;
  - `api/openapi.json` válido y autoload de clases FCM OK;
  - parseo del script PowerShell OK;
  - no se ejecutó build Flutter: `flutter`/`dart` no están disponibles en este entorno.
# 2026-07-31 — Seguridad / permisos masivos por grupo

- `Configuración > Seguridad` incorpora plantillas previsualizables para aplicar permisos a varios grupos: Administrador, Operación CRM, Solo consulta, Sin acceso o copia de un grupo.
- La capacidad vive en `GestorModulos`, aplica accesos y acciones en transacción, evita modificar grupos administrativos y audita la operación.
- Contrato nuevo: `POST router.php?view=configuracion_seguridad&action=apply_permission_template`.
- Verificación: sintaxis PHP de las piezas afectadas y `php tests/permissions_contract_test.php` sin fallos.

## 2026-07-31 — Contratos API multisuperficie

- Se introduce un catálogo de audiencia paralelo al router para separar los contratos externa, agentic, staff y portal sin romper URLs, API keys, scopes ni clientes existentes.
- El catálogo modular conserva `agent_manifest` como compatibilidad y añade `agent_api`/`agent_contract_source` para nuevos consumidores.
- La auditoría de OpenAPI pasa a reportar la deuda histórica por audiencia; `--strict` permanece disponible para su futura compuerta de CI.
## 2026-07-31 — Extracciones API agenticas

- Se añade el recurso REST `/api/v1/extractions` con detalle, curación y registro de contactos ya realizados.
- Las acciones se anuncian en capabilities, OpenAPI y catálogo agentico; el contrato de importación de `app_scrapper` no cambia.
- Se incorpora auditoría persistente por extracción para acciones API/agente.
## 2026-07-31 — Lectura fiable de notificaciones

- La campana confirma la lectura masiva al abrirse y no oculta errores de persistencia.
- Las acciones de lectura validan el token CSRF de sesión sin depender del host interno de un proxy.

## 2026-07-31 — Estabilidad de cores, webhooks y migraciones

- Configuración de despliegue respeta las variables del proceso por encima del `.env` local, evitando conectar una build o un test al driver/entorno equivocado.
- Dashboard recupera sus contadores de tareas con prepares PDO nativos; Core Notify registra la aceptación SMTP en la columna real `delivered_at`; el perfil de usuario deja de responder 403 cuando el grupo posee permisos de usuarios.
- Vuelve a existir `/nexgestion/webhook.php` para Stripe con método POST, validación de firma en el provider y respuesta explícita para métodos o firmas inválidas.
- Las migraciones dejan de reportar drift falso por finales de línea y una instalación SQLite actual tolera columnas ya presentes y la sintaxis histórica `ADD COLUMN IF NOT EXISTS`. El registro de Booking se aplica mediante una migración correctiva nueva sin reescribir el historial ya ejecutado.
- Se estabilizan tareas y VERI*FACTU fuera del bootstrap web, se corrigen iconos inválidos de Energía y los contratos compartidos CoreSelect/CoreList detectados por el barrido.
- Impacto operativo pendiente: la instancia conserva 620 jobs no intentados. No se activó el worker para evitar entregar comunicaciones históricas; operaciones debe elegir entre purga controlada o replay antes de instalar/reactivar el cron.
- Cobertura verificada: 48 pruebas, guard CoreList, auditoría de superficies públicas, bootstrap MySQL/SQLite, smokes HTTP y lint completo PHP/JS sin fallos.

## 2026-08-01 - Ownership del título en el shell staff

- La topbar global deja de proyectar el nombre de la vista activa para evitar duplicarlo con la cabecera propia de cada superficie.
- Contrato UI: el shell conserva únicamente navegación y utilidades globales; cada vista es dueña de su título visible. Los `data-view-title` del sidebar siguen siendo metadatos de navegación.
- No cambian rutas, permisos, navegación HTMX ni títulos internos de vistas core o módulos.

## 2026-08-01 - Theme V2 amplía su contrato cromático

- Theme V2 incorpora acentos semánticos reutilizables para valores, badges, icon tiles y progreso, además de defaults compatibles para estados, datos y charts.
- Sidebar y CoreECharts consumen ahora las paletas publicadas por el tema; los módulos externos reciben el color `component.sidebar.iconPalette.default` sin ramas por slug.
- Theme Studio permite editar estados con superficie/borde, series de datos y acentos por `view-id`. LuX adopta el contrato para aproximar la identidad Iberlux sin CSS exclusivo por pantalla.
- Se corrige una llave sobrante que invalidaba parte del runtime CSS y se añade verificación por parseo real además de los contratos PHP existentes.

## 2026-08-01 - Theme V2 controla la cromaticidad del sidebar por tema

- Se elimina la paleta multicolor hardcodeada del sidebar: el contrato base usa `iconColorMode: monochrome` y `iconColor` como tratamiento neutral.
- Una `iconPalette` solo tiene efecto cuando el tema activa explícitamente `iconColorMode: palette`; LuX lo activa y Nexo Foundation declara gris monocromo.
- Theme Studio permite seleccionar el modo y editar el color neutral, manteniendo la paleta por módulo como capacidad opt-in.
- Corregida la captura de `$sidebar_default_accent` en la clausura que renderiza cada entrada; desaparecen los warnings de variable indefinida cuando un tema monocromo usa su fallback.

## 2026-08-02 — IA agentica como superficie operativa única

- El CRM deja de mostrar acciones del IA Core legado: resúmenes, reescritura de campos, conceptos IA, respuesta IA de tickets, configuración del motor y generación visible de borradores.
- `ai_utilitaria`, `ticket_reply_with_ai`, `draft_mail_reply` y `POST /mail/threads/{id}/draft-reply` dejan de formar parte del contrato operativo.
- Los agentes externos mantienen la capacidad de leer y responder por scopes/API (`reply_ticket`, `reply_mail_thread`); el CRM no incorpora botones que llamen automáticamente a esas APIs.
- `AIEngine` y sus providers permanecen disponibles solo como compatibilidad latente para una futura decisión arquitectónica.

## 2026-08-02 — Idempotencia de automatizaciones y escalados de tareas

- Corregido el caso en que un job diferido de `run_escalation` o una carrera entre cron/worker podía crear repetidamente la misma tarea automática; la cola conserva semántica at-least-once, pero el despacho de tareas usa ahora una clave única `(source_type, source_id)` reservada atómicamente.
- `TriggerEngine` deriva identidad estable para vencimientos, tickets nuevos, respuestas concretas de tickets e hitos de inactividad. Las respuestas se distinguen por `ticket_message_id` y conservan fallback hash para jobs históricos ya encolados.
- El trigger `Sistema: avisar tarea vencida` declara además `automation_task_overdue/{task_id}` y el runtime evita duplicar tareas legacy que aún no tenían metadatos de origen.
- `ReminderCron` mantiene su dedupe por tarea/ventana; no se modifica la periodicidad intencionada del aviso diario de vencimiento, solo la creación repetida de tareas de escalado.
- Migraciones nuevas: `20260802_000132_harden_task_overdue_automation.sql` y `20260802_000133_create_automation_task_dispatches.sql` para MySQL y SQLite.
- Verificación: lint PHP afectado, migraciones SQLite aplicadas en memoria, `trigger_task_idempotency_test.php`, batería completa de 60 tests sin fallos reportados por los runners.

## 2026-08-03 — Directorio de Informes: CRM core

- Área: Informes / CRM / Clientes y Tareas.
- Impacto funcional: el directorio deja de mostrar Clientes y Tareas como zonas vacías; ahora ofrece `Clientes por etapa` y `Tareas por estado`, con filtros temporales, gráfico, tabla y exportación CSV/XLSX/PDF según permisos del módulo.
- Seguridad: se reutilizan permisos existentes (`*.ver` y `*.exportar`) y consultas parametrizadas sobre las tablas core; no se amplía el alcance de grupo ni se inventan filtros de listado.
- Verificación: `php -l` en los archivos afectados y smoke SQLite de ambos proveedores y del catálogo.

## 2026-08-03 — Informes: jerarquía visual de detalle

- Se elimina la cabecera intermedia duplicada que repetía el informe actual entre el hero de Informes y el detalle.
- El slideshow del directorio y el botón del hero se mantienen; no cambian rutas, permisos, exportaciones ni contratos HTMX.

## 2026-08-03 — Informes modulares: Correduría de Seguros

- Área: Centro de Informes / Módulos / Correduría.
- Impacto funcional: los 10 informes de negocio de la correduría aparecen en el directorio core con submenús de cartera, renovaciones, siniestros, finanzas, comercial y cumplimiento.
- Compatibilidad: la vista propia `correduria_informes` y sus exportaciones/programación siguen intactas; el nuevo mount solo reutiliza sus constructores y permisos.
- Verificación: smoke SQLite del esquema del módulo, montaje y ejecución de los diez informes, más lint PHP y validación JSON.

## 2026-08-03 — Informes modulares: Logística y Ventas

- Área: Centro de Informes / Módulos / Logística y Ventas.
- Impacto funcional: se incorporan cuatro subinformes operativos de ventas, postventa y fidelización, con filtros de fecha, gráficos y exportación CSV/XLSX/PDF.
- Seguridad: la lectura usa `erp_log_informes.ver` y la exportación `erp_log_informes.exportar`; no se modifican permisos de pedidos, devoluciones ni dashboard.
- Verificación: smoke SQLite del módulo, ejecución de proveedores y validación del manifest.

## 2026-08-03 — Informes modulares: Recursos Humanos

- Área: Centro de Informes / Módulos / Recursos Humanos.
- Impacto funcional: se añaden submenús de Plantilla, Ausencias y Desempeño con cinco informes agregados y exportables.
- Privacidad: quedan fuera salario, documentos, DNI, notas y cualquier detalle individual; el contrato expone únicamente conteos, días y medias.
- Verificación: smoke SQLite con datos de empleados, ausencias y evaluaciones, lint PHP y validación del manifest.
- [2026-08-05] Grupos / gestión contextual de permisos
  - la matriz global permanece como vista universal comparativa entre grupos;
  - cada grupo configurable incorpora una vista `mode=permissions` con selector de módulo, filtro de dominios core, buscador de acciones y estado de acceso al módulo;
  - la ficha contextual presenta capacidades en lenguaje funcional (`Puede ver Calendario`) y reserva los identificadores técnicos para la matriz avanzada;
  - el Núcleo CRM comienza con un resumen de áreas y contadores; las acciones se cargan por dominio para evitar listas desbordadas, mientras los módulos pequeños conservan detalle directo;
  - la creación de un grupo abre directamente su gestión de permisos dentro del shell SPA;
  - la ficha contextual reutiliza las matrices y toggles existentes, de modo que sus cambios se reflejan en la matriz global sin duplicar reglas ni persistencia;
  - los operadores sin `crm_core.modulos.permisos` reciben una vista de solo lectura y el backend conserva la validación de capacidad.
## 2026-08-05 — Deduplicación y escalado de tareas automáticas

- Área: Core / Automatización / Tareas / Cron.
- Impacto funcional: `prospect.inactive_72h`, las señales de inactividad y las respuestas del mismo ticket conservan una identidad estable; las repeticiones de un seguimiento abierto actualizan la tarea existente en vez de crear otra. `task.overdue` escala la tarea original mediante `escalate_task` y deja de crear tareas hijas.
- Impacto de datos: migración `20260805_000134_dedupe_automated_task_escalation.sql` para MySQL y SQLite añade `tasks.automation_last_escalation_key` e instala los playbooks endurecidos.
- Observabilidad: nuevo informe de solo lectura `bin/audit_automated_task_duplicates.php`; no se ejecuta limpieza automática ni se eliminan tareas existentes.
- Verificación: lint PHP, migración SQLite en memoria con validación JSON, pruebas focalizadas de idempotencia/recordatorios/locks/tareas y auditoría del tenant actual (19 tareas abiertas, 0 duplicados inequívocos). El smoke MySQL y `cron_entry.php` real quedan pendientes para no mutar el tenant durante esta sesión.
- Siguiente paso exacto: aplicar la migración en staging/tenants, ejecutar el auditor por tenant y aprobar una política de fusión antes de crear cualquier comando destructivo o índice adicional.

## 2026-08-05 — Deduplicación transversal de automatizaciones

- Área: Core / Automatización / Módulos / Notificaciones / Cola.
- Impacto funcional: tareas, notas, eventos de calendario, campana y jobs automáticos pueden reutilizar una identidad estable; los reintentos ya no generan entidades paralelas del mismo hito.
- Productores cubiertos: ciclo de vida de Servicios recurrentes, licencias e incidencias IT, planes IT, contratos Energía, triggers de notas de cliente y notas externas.
- Datos: migración `20260805_000137_add_cross_entity_automation_idempotency.sql` para MySQL y SQLite. No elimina históricos ni impone claves sobre filas antiguas no identificadas.
- Verificación: lint PHP, smokes SQLite de migración/idempotencia, pruebas focalizadas de tareas, notas, calendario, cola y notificaciones. Queda pendiente aplicar en staging/tenant y revisar históricos antes de limpiar.

## 2026-08-05 — Contrato global de capas para topbar y modales

- Área(s): Shell global / Calendario / overlays compartidos.
- Impacto funcional: la topbar y el sidebar ClickUp quedan en una capa persistente común (`170`); los modales y overlays de viewport se elevan a `1000` para no quedar ocultos detrás de la topbar.
- Compatibilidad: se mantienen las clases `z-50`, `z-80` y `z-90` existentes; la regla global las normaliza sin exigir cambios en cada vista. El backdrop `#mobile-sidebar-backdrop` del sidebar móvil queda excluido.
- Calendario: formulario, preview y sincronización mantienen el estado `crm-overlay-active` de forma coordinada.
- Verificación: `tests/modal_layering_contract_test.php`, lint PHP y `git diff --check`. No se eliminan datos ni se modifican rutas o permisos.

## 2026-08-06 — Modales anidados en Modo Admin

- Área(s): Shell global / Configuración / Usuarios / overlays compartidos.
- Impacto funcional: `#main-content` se eleva temporalmente cuando contiene un overlay `fixed inset-0` visible; los modales anidados en el workspace administrativo ya pueden superar la topbar sin modificar sus clases históricas.
- Compatibilidad: se conserva el contrato global `z-index: 1000` y se excluyen estados ocultos (`hidden`, `hidden` HTML, `x-cloak` y `display:none`) del detector contextual.
- Verificación: `tests/modal_layering_contract_test.php`, smoke `jsdom`, lint PHP y `git diff --check`. No se modifican rutas, permisos ni datos.

- Fecha: 2026-08-05
- Área(s): Configuración / Grupos / Permisos
- Impacto funcional:
  - el grupo stock \`Administrador\` queda protegido como plantilla de acceso total; no admite edición ni cambios de permisos, pero sigue disponible como origen de copias;
  - \`Usuarios\` y los grupos personalizados muestran \`Restablecer permisos iniciales\`, respaldado por snapshots persistentes en \`core_group_permission_baselines\`;
  - los grupos nuevos conservan la configuración exacta del origen en el momento de crearse, incluso aunque el origen cambie después;
  - Theme V2 deja de convertir las tarjetas de áreas en botones azules por coincidencias parciales de clases CSS.
- Contratos afectados: \`GestorModulos\`, \`views/grupos.php\`, \`views/modulos.php\`, migraciones de baselines y \`theme-runtime-v2.css\`.
- Verificación: lint PHP, contratos SPA, regresiones de permisos, prueba de copia/restablecimiento y \`git diff --check\`.
- Fecha: 2026-08-06
- Área(s): Core / Booking / Calendario / Comunicaciones
- Impacto funcional:
  - las reservas públicas disponibles pasan directamente a `confirmed`, sin cola de aceptación manual;
  - `views/booking_panel.php` incorpora bloqueos operativos reutilizando `core_calendar_events` (`booking_block`) y edición opcional de videollamada por cita;
  - servicios, citas, reservas core y proyecciones de calendario conservan canal/enlace de reunión y política de recordatorios (`1d,1h`, `booking_staff,guest`);
  - la confirmación, actualización de enlace y `ReminderCron` envían correo con URL escrita y CTA cuando existe, tanto al agendado como al staff de booking;
  - se añaden migraciones `20260806_000138_booking_direct_meeting_reminders.sql` para MySQL y SQLite, y acciones protegidas `create_block`/`delete_block`.
- Contratos afectados:
  - `BookingService`, `BookingReservationProjector`, `CalendarService`, `ReminderCron`;
  - `router.php`, `actions/booking/*`, `views/booking_panel.php`;
  - `.voktty/domains/BOOKING.md`, rutas y contrato común de comunicaciones.
- Verificación: `php tests/booking_direct_agenda_contract_test.php`, lint PHP focalizado y `git diff --check`. Pendiente aplicar migraciones en tenants y smoke autenticado del cron/panel.

## 2026-08-07 — Presentación legible de auditoría y actividad agentica

- Área(s): Core / Configuración / Auditoría / Agentes.
- Impacto funcional: los eventos humanos, del sistema y de agentes se muestran con lenguaje funcional; clientes, prospectos, tareas y tickets enlazan a sus fichas cuando existe una ruta staff conocida.
- Compatibilidad: no cambia el esquema ni las fuentes `core_audit_log` y `agent_activity_log`; los nombres técnicos, payloads y `correlation_id` siguen disponibles en detalles expandibles.
- Contrato reutilizable: `src/Audit/audit.php` y `views/partials/agent_activity_cards.php` son la fuente de presentación para nuevas superficies de trazabilidad.
- Verificación: `tests/audit_presentation_test.php`, contratos de Configuración SPA, regresiones core, acciones agenticas, parseo PHP y `git diff --check`.

## 2026-08-07 — Centro de actividad de clientes y leads

- Área(s): Core / Clientes / Prospectos / Agentico / Notas / Interacciones.
- Impacto funcional: las fichas de cliente y lead incorporan un Centro de
  actividad común con notas e interacciones humanas o de IA, filtros por tipo y
  origen y alta contextual desde el perfil.
- Compatibilidad: se reutilizan `client_notes`, `core_notes` y
  `crm_interactions`; no se fusionan tablas ni se elimina la UI especializada
  existente.
- Agentico: las fuentes `agent*` ya no se degradan a `manual`, `sent/completed`
  ya no se degradan a `pendiente`, y las respuestas agenticas de tickets
  vinculados dejan una interacción en el perfil cuando existe el scope de
  escritura correspondiente.
- Nuevas piezas: `ProfileActivityService` y
  `views/partials/profile_activity_hub.php`.
- Verificación: lint PHP focalizado, smoke SQLite del read model y de
  normalización agentica, contratos existentes de Configuración/runtime/API y
  `git diff --check`. Queda revisión visual autenticada.
- Fecha: 2026-08-07
- Área(s): Core / Clientes / Prospectos / Agentico / Correo / Tickets
- Impacto funcional:
  - `crm_interactions` incorpora referencias persistentes al objeto externo que originó la actividad (`source_entity_*`, `source_parent_*`, `source_ref`);
  - los correos salientes y las respuestas agenticas a tickets vinculados quedan enlazados desde el Centro de actividad del cliente/lead;
  - la ficha muestra `Abrir correo` o `Abrir ticket` y el workspace de Agentico recibe la misma referencia estructurada;
  - se conserva el detalle original en las entidades de correo/ticket, sin duplicar cuerpos dentro de la interacción.
- Contratos afectados: migración `20260807_000139_add_crm_interaction_source_refs.sql`, `ProfileActivityService`, `ClientService`, `ProspectService`, `OutboundEmailService`, `TicketService`, `AgentActionService`, `AgentWorkspaceService`, `profile_activity_hub`.
- Verificación: smoke SQLite de migración/enlace, contrato de actividad de perfil, regresiones agenticas/core, lint PHP y `git diff --check`.

- Fecha: 2026-08-07
- Área(s): Cliente 360 / Actividad de perfil
- Impacto funcional:
  - Cliente 360 incorpora pestañas superiores estables `Notas` e `Interacciones`;
  - `Notas` muestra únicamente notas de `core_notes`/`client_notes` asociadas al cliente y siempre presenta estado vacío accionable;
  - `Interacciones` muestra únicamente interacciones humanas o agenticas; deja de depender del layout configurable de Vista general;
  - `Nueva nota` conserva `client_id`, por lo que la alta aparece tanto en la ficha como en el módulo Notas; el modal de interacción conserva la pestaña activa al guardar.
- Contratos afectados: `views/partials/clientes/detalle.php`, `views/partials/profile_activity_hub.php`, `tests/profile_activity_contract_test.php`.
- Verificación: lint PHP, contrato de actividad y `git diff --check`.
- Fecha: 2026-08-07
- Área(s): API agentica / URLs / contratos de acciones
- Impacto funcional:
  - `POST /api/v1/agent/actions/{action}` ya no deja excepciones sin controlar
    que puedan convertirse en páginas HTML;
  - la base absoluta agentica se publica como HTTPS `/api/v1` sin duplicar el
    prefijo `/api`;
  - las colecciones dejan de representar un registro ficticio con `entity_id=0`;
  - `instructions.md` deja de mostrar credenciales con formato real y separa
    los métodos de autenticación.
- Contratos afectados: `helpers.php`, `AgentResource`, `AgentKnowledgeService`,
  `AgentWorkspaceService`, `AgentActionService`, `API.md` y `API_AGENTES.md`.
- Verificación: `tests/agent_api_contract_test.php`, tests agenticos existentes,
  lint PHP y `git diff --check`. No se ejecutó todavía el smoke autenticado del
  tenant externo ni se modificaron datos de producción.
2026-08-07 - Refuerzo de seguridad y coherencia agentica posterior a auditoría: confirmación dura para acciones de riesgo aunque el perfil no la declare, validación 422 de list_knowledge_page_revisions con knowledge:read, warnings=[] estable, resolver genérico de booking_appointment, documentación de módulos publicados/activos y q obligatorio en menciones CoreChat. La configuración de tenant (Europe/Madrid y reglas reales) queda deliberadamente fuera del cambio de código.
2026-08-07 - Calidad final agentica: instructions.md ya entrega un bloque Markdown de autenticación independiente y parseable; la configuración efectiva del agente usa Europe/Madrid para tenants españoles configurados en UTC y reglas por defecto cuando el contenido persistido es placeholder, evitando warning en health sin escribir datos durante un GET.
2026-08-09 - CorePines / Tabs en Agentes IA: `views/configuracion_agentes.php` sustituye el estado visual y el ocultado local de cinco pestañas por `CorePines.Tabs`, manteniendo persistencia de sesión, saltos desde tarjetas y flujo de preview/perfiles. Impacto: segunda primitive visible del piloto de Configuración; no cambian rutas, permisos, endpoints ni persistencia. Verificación: contrato Agentes IA, lint PHP/JavaScript, `git diff --check` y Graphify actualizado. Siguiente decisión: validación visual autenticada.
2026-08-09 - CorePines / estandarización de Agentes IA: los controles de navegación adoptan la variante visual `buttons` para alinearse con Facturación, manteniendo Tabs CorePines como comportamiento accesible; el CoreHero queda reducido a la guía contextual. Impacto: se elimina una excepción visual sin alterar rutas, endpoints, permisos ni persistencia. Verificación: contrato Agentes IA, lint PHP/JavaScript y `git diff --check`. Siguiente decisión: comprobación visual autenticada.
2026-08-09 - CorePines / Modal de Grupos: `views/grupos.php#group-modal` deja la capa `fixed/z-50` y el ciclo vanilla local para usar `CorePines Modal settings`. Impacto: se centralizan foco, backdrop, Escape, scroll y portal sin alterar permisos, endpoints, base de permisos, modos del formulario ni HTMX. Verificación: contrato `tests/grupos_modal_contract_test.php`, regresión Modal, PHP lint, `node --check` y `git diff --check`. Siguiente decisión: validación visual y, si es correcta, migrar la familia de Usuarios.
2026-08-09 - Configuración / limpieza visual de permisos de grupo: `grupo_permisos.php` deja de apilar el buscador debajo de una tarjeta auxiliar vacía; cabecera, selector CoreSelect, búsqueda y ayuda comparten una banda responsive. Impacto: mejora de jerarquía visual sin cambio en permisos, endpoints, acciones HTMX ni datos. Verificación: `tests/grupo_permisos_visual_contract_test.php`, PHP lint y `git diff --check`. Siguiente decisión: validación visual autenticada.
2026-08-09 - Configuración / corrección de grid compilado en permisos: el filtro de `grupo_permisos.php` usa clases responsive presentes en `compiled.css`, evitando que CoreSelect y la ayuda colapsen a columnas mínimas. No cambian acciones ni contratos HTMX. Verificación: contrato visual, PHP lint y `git diff --check`.
2026-08-09 - CorePines / Modal principal de Usuarios: `views/usuarios.php#user-modal` deja la capa vanilla `fixed/z-50` y usa la composición `settings/wide` centralizada. Impacto: se estandariza el formulario principal sin tocar permisos, endpoints, validaciones, CoreSelect ni persistencia; los modales de invitación, perfil y borrado permanecen deliberadamente sin migrar. Verificación: `tests/usuarios_modal_contract_test.php`, regresión Modal, lint PHP/JavaScript y `git diff --check`. Siguiente decisión: validación visual autenticada.
2026-08-09 - Familia ERP / política inventariable ERP-300B: Catálogo separa tipo comercial y logística mediante `is_stock_managed`, fotografiado en líneas de venta y compra. Servicios explícitamente no inventariables se venden, cobran, compran, reciben y devuelven sin reserva, expedición, saldo ni movimiento; Almacenes los rechaza y API/informes físicos los excluyen. Tres pares de migraciones convergen fresh/legacy con `DEFAULT 1`, sin reclasificar servicios históricos. No se incorporan unidades, variantes, códigos, tarifas, packs avanzados ni importadores.
2026-08-09 - Familia ERP / unidad base y precisión ERP-300C: el maestro incorpora registro de unidades, unidad base y precisión `0..4`; los seis tipos de línea documental conservan snapshots históricos y los flujos de stock, venta, compra, recepción, envío, devolución y POS rechazan escalas incompatibles sin redondeo ni escrituras parciales. El máximo operativo es `99.999.999,9999`, aunque MySQL reserve `DECIMAL(18,4)` como margen de almacenamiento. UI, informes y API dejan de sumar magnitudes incompatibles; `/api/v1/erp/dashboard` reemplaza el escalar `stock_units` por `stock_by_unit[]` como breaking correction documentada. `GestorModulos` migra por orden topológico de dependencias y fresh/legacy converge en 43 tablas. No cambia la semántica monetaria ni se añaden conversiones, variantes, códigos, tarifas, packs avanzados o importadores.
2026-08-10 - CoreList v2 inicia el contrato completo de tablas sin romper consumidores v1. Nuevos modelos declaran búsqueda, orden, paginación, navegación, estado y resultado; las omisiones solo se permiten mediante excepciones justificadas y las whitelists se validan antes de renderizar. No cambian todavía vistas, rutas, SQL, permisos ni acciones de dominio. La iniciativa cubre quince superficies core, incluida Extracciones, y queda gobernada por `.voktty/plans/activos/plan-corelist-contrato-completo.md`.
## 2026-08-12 — CorePines / contrato transversal de modales Theme V2

- Impacto arquitectónico: Modal CorePines conserva runtime, portal y semántica; Theme V2 aporta los tokens de `component.modal` y de acciones `primary`, `secondary` y `danger`. Nexo Foundation declara la referencia completa.
- Impacto funcional: las acciones canónicas ahora tienen CTA visible y estados de foco; el cierre tiene objetivo táctil; clic fuera del diálogo y Escape cierran por defecto incluso después del portal. `data-core-pines-modal-dismissible="false"` exige cierre explícito para flujos guiados.
- Compatibilidad: no cambian rutas, payloads, permisos ni formularios. Los modales locales que aún no componen CorePines no se han modificado.
- Verificación: contrato y runtime JSDOM de Modal, contrato de temas, lint PHP/JS, `git diff --check` y Graphify actualizado.

## 2026-08-12 — Theme V2 / controles CorePines iniciales

- Impacto arquitectónico: Theme V2 incorpora `component.choice` y `component.select`; los tokens de `input` se propagan también a los campos portalizados de Modal CorePines. Nexo Foundation es la referencia completa.
- Impacto funcional: `core-pines-choice` conserva checkbox/radio nativos y su valor, pero recibe superficie, selección, foco y acento temáticos. CoreSelect PineUI consume tokens de trigger, búsqueda, menú y opciones sin modificar su `<select>` fuente ni su contrato FormData.
- Compatibilidad: no cambian rutas, datos, permisos, HTMX ni runtime de selección. La primera adopción es Accesibilidad; las familias restantes quedan gobernadas por `plan-theme-v2-core-controls.md`.
- Verificación: matriz de contraste Theme V2, contratos de controles/accesibilidad/Modal, regresiones runtime CoreSelect, lint PHP/JS, `git diff --check` y Graphify actualizado.

## 2026-08-10 — CoreList v2 completo entra en uso

- Impacto arquitectónico: las vistas v2 dejan de ensamblar partials de tabla libremente y delegan todo el chrome a `core_list_complete.php`.
- Impacto funcional: búsqueda en vivo, estado GET/HTMX, orden, columnas, reset y paginación comparten un único lifecycle; Agenda adopta el contrato sin mover consulta ni permisos.
- Compatibilidad: CoreList v1 continúa temporalmente para las superficies aún no migradas; el guard estricto se aplica solo a pilotos v2.

## 2026-08-10 — Tickets adopta CoreList v2 completo

- Impacto arquitectónico: la bandeja de Tickets deja de mantener chrome, búsqueda, orden, columnas, filtros y paginación paralelos; declara `ListDefinition`, `ListState` y `ListResult` y delega la superficie a `core_list_complete.php`.
- Impacto funcional: el filtro de etiquetas pasa al servidor, la búsqueda usa marcadores PDO portables y el estado GET/HTMX opera sobre el conjunto paginado completo. Selección, acciones masivas, gestión de etiquetas, menú contextual y Hover Card siguen perteneciendo a Tickets.
- Compatibilidad: se conserva la preferencia v1 como semilla inicial de columnas y orden, mientras la nueva clave `tickets-grid-columns-v2` evita mezclar persistencias con semántica distinta.

## 2026-08-10 — CoreSelect inicia migración a motor nativo

- Impacto arquitectónico: CoreSelect conserva su API pública y añade el motor opt-in `data-core-select-engine="native"`, que no sustituye el `<select>` ni mantiene una segunda fuente de estado. Virtual Select queda como compatibilidad para consumidores pendientes de migración.
- Primer consumidor: Tipo de cliente y Tipo de documento del modal de Clientes. `CoreIdentityProfile` concentra la matriz Persona/Autónomo/Empresa y DNI/NIE/Pasaporte/CIF para reutilizarla después en Prospectos.
- Impacto funcional: Empresa fuerza CIF; Persona y Autónomo excluyen CIF; NIE muestra y exige Nacionalidad tanto en navegador como en las acciones create/update.
- Compatibilidad: no se modifica ningún consumidor legacy ni se retira todavía Virtual Select.

## 2026-08-10 — CoreSelect nativo cubre las fichas comerciales completas

- Causa: un CoreSelect legacy obligatorio aportado por Estado, custom fields o hooks podía cancelar `submit` desde el interceptor global de Virtual Select y dejar el error fuera del viewport del modal.
- Corrección: `data-core-select-engine="native"` también funciona como opt-in de superficie. Los formularios principales de Clientes y Prospectos lo declaran en su raíz, por lo que todos sus CoreSelect descendientes conservan nodos, validación nativa y `FormData`.
- Compatibilidad: otros modales y vistas siguen en el motor que tengan declarado; no hay migración global ni retirada de Virtual Select.

## 2026-08-10 — Clientes/Prospectos eliminan esperas externas del guardado rutinario

- Causa: crear o editar enviaba avisos administrativos con entrega `urgent`; cada destinatario podía abrir SMTP síncrono y consumir su timeout dentro del clic. Clientes añadía además un fallback geográfico con timeout de 6 segundos y hasta ocho intentos encadenados.
- Corrección: las cuatro notificaciones CRUD conservan campana y push mediante entrega explícita `in_app`; el correo urgente sigue disponible para eventos que realmente lo requieren. El fallback geográfico hace una única consulta completa con presupuesto de 750 ms, sin alterar el timeout del autocompletado interactivo.
- UX: ambos botones Guardar quedan deshabilitados durante HTMX y muestran spinner más `Guardando…`, evitando doble envío y silencio visual.
- Compatibilidad: no cambian payloads, validaciones, permisos, persistencia ni rutas. El email de bienvenida del alta de Cliente conserva su contrato transaccional independiente.

## 2026-08-10 — Campana HTMX y alerta real de representantes

- Causa de navegación: el preset guardaba `admin.php?...` y la campana lo usaba literalmente como `hx-get`; HTMX insertaba el documento completo dentro de `#main-content`, duplicaba el shell y redeclaraba `handleSidebarRevalidate`.
- Corrección: la campana normaliza a `router.php` tanto el HTML inicial como las notificaciones en vivo y las respuestas de marcado como leída. La URL visible continúa siendo `admin.php`.
- Causa del falso positivo: «Empresa sin representante» solo verificaba `client_type=empresa`. `after_client_create` incorpora ahora `representative_count` consultado tras persistir las relaciones y el preset requiere empresa más contador cero.
- Datos: la migración `20260810_000143_repair_company_representative_trigger.sql` actualiza la firma legacy ya instalada en MySQL y SQLite sin tocar automatizaciones personalizadas distintas.
- Verificación: contratos de navegación y trigger, ejecución real de la migración SQLite, motor de condiciones, regresiones de Clientes/Prospectos/CoreSelect/Triggers, lint PHP y `git diff --check`.

## 2026-08-12 — Control Plane: cierre de mutaciones GET y credenciales demo

- Seguridad: las operaciones administrativas y de partner que modificaban estado mediante enlaces GET, incluido el cierre de sesión, ahora usan POST y validación CSRF centralizada. Los botones conservan su autorización y destino posterior.
- Secretos: la lectura de demos ya no expone ni mantiene en la estructura de vista la contraseña inicial; el panel indica que se ha enviado por correo.
- Compatibilidad: no se activa todavía un guardia CSRF global sobre los formularios POST históricos, para no interrumpir integraciones ni formularios no migrados. Esa cobertura se ampliará por grupos con pruebas específicas.

## 2026-08-12 — Control Plane: cobertura CSRF Admin y Partner completa

- Cobertura: los formularios restantes de operaciones, invitaciones, partners, módulos, tenants, comisiones y demos ya incluyen `_csrf` y sus endpoints se validan centralmente.
- Regresión: la suite inspecciona los formularios autenticados de Admin, Partner y salida; un formulario POST que no pertenezca al guardia o no envíe token falla la prueba.
- Límites: Stripe, APIs firmadas/HMAC y formularios públicos no usan este token de sesión.

## 2026-08-12 — Control Plane: perímetro loopback y secretos systemd

- Red: el Control Plane usa `127.0.0.1` por defecto y el publicador NPMplus lo conecta siempre por loopback; el puerto deja de necesitar exposición pública.
- Proxy: sólo se aceptan `CF-Connecting-IP` o `X-Forwarded-For` desde `CP_TRUSTED_PROXY_IPS`, evitando falsear el rate limit desde conexiones no confiables.
- Secretos: systemd lee `control_plane/.env` mediante `EnvironmentFile`; se eliminan secretos de la unidad y el archivo se restringe a modo `0600`.
- Operación: `python ops.py control install-service` regenera la unidad sin reinstalar ni modificar la base de datos. La migración ordenada publica primero NPMplus a loopback y después aplica la unidad.

## 2026-08-12 — Control Plane: recepción Stripe durable

- Flujo: `/stripe/webhook` valida la firma, persiste el evento único y lo encola; devuelve respuesta sin ejecutar provisioning, correos, suspensión ni modificaciones de facturas en la petición HTTP.
- Worker: procesa la misma lógica de negocio desde `background_jobs` y actualiza `billing_webhook_events` entre `received`, `processing`, `processed` o `failed`, con auditoría y detalle del error.
- Seguridad: no se habilita un reintento automático ciego mientras ciertos efectos Stripe no tengan claves de idempotencia por línea; un fallo permanece durable y visible, evitando duplicar cargos o módulos.

## 2026-08-12 — Control Plane: reencolado Stripe controlado

- Idempotencia: las líneas y descuentos Stripe creados desde `invoice.created` incluyen una clave determinista derivada de evento, factura y línea contractual.
- Operación: `python ops.py control requeue-webhook --event-id evt_...` sólo acepta eventos `failed` sin otro job Stripe activo y los devuelve a `received` antes de encolarlos.
- Límite: el reintento continúa siendo manual hasta que todos los efectos externos del webhook tengan garantías equivalentes.

## 2026-08-12 — Theme V2: contrato visual CoreDashboardGrid

- Impacto arquitectónico: `component.dashboardGrid` y `recipes.dashboard` pasan a ser la frontera reusable entre Theme V2 y GridStack. El tema controla lienzo, separación, superficies KPI/panel y edición; CoreDashboardGrid/LayoutEngine continúa siendo propietario de geometría, persistencia y migraciones.
- Compatibilidad: el bridge consume el widget real tras el encapsulado de GridStack y conserva el fallback HTML; no cambian scopes, coordenadas, tamaños, visibilidad, rutas ni payloads.
- Piloto: Nexo Foundation declara la primera receta completa (`framed`, `accented`, `quiet`) y sus tokens explícitos.

## 2026-08-12 — CoreDashboardGrid: alto natural por defecto

- Causa: los widgets que no declaraban modo de altura heredaban una altura fija de GridStack y estiraban su tarjeta al 100 %, dejando espacio blanco bajo KPI, tablas cortas y listas.
- Corrección: el alto natural pasa a ser la base del contrato; sólo `heightMode: 'fixed'` conserva un shell fijo. La política de altura 2 vuelve a medir los layouts anteriores y guarda el resultado una única vez, sin reordenar la cuadrícula.
- Compatibilidad: se mantienen geometría horizontal, coordenadas, scopes, visibilidad y acciones existentes. Las vistas que requieran relleno vertical estable deben declararlo de forma explícita.

## 2026-08-12 — Theme V2: interacciones CorePines temables

- Impacto arquitectónico: `component.tabs`, `component.menu`, `component.hoverCard`, `component.tooltip` y `component.rating` establecen la frontera visual de tabs, menú contextual, hover card, ayuda y valoración. CorePines conserva semántica, portalización, foco y ciclo de vida.
- Compatibilidad: las primitives mantienen sus atributos, APIs y comportamiento; el bridge inyecta variables en sus raíces, incluidas las portalizadas, por lo que las vistas no añaden colores físicos ni estilos de estado.
- Referencia: Nexo Foundation concreta los nuevos tokens y ThemeResolver normaliza los pares con texto sobre superficie para preservar contraste AA.

## 2026-08-12 — Theme V2: cobertura de primitives Core y Theme Studio

- Impacto arquitectónico: `component.datepicker`, `component.filepond`, `component.slideover` y `component.floatingView` extienden la frontera Theme V2 a herramientas y overlays portalizados; Theme Studio persiste un conjunto curado de sus tokens sin sustituir el JSON como fuente de verdad.
- Compatibilidad: Datepicker, FilePond, Slideover y Floating View conservan sus APIs, valor, foco, portalización y ciclo de vida. No cambian rutas, HTMX, permisos ni datos.
- Calidad: FilePond y Datepicker eliminan los estados físicos activos bajo Theme V2, y ThemeResolver comprueba contraste contextual para las nuevas superficies.
2026-08-12 - Configuración / mantenimiento de caché runtime: se añade una purga explícita y auditada para caché de aplicación, metadatos de esquema y OPCache/APCu disponibles, protegida por POST, same-origin, CSRF, administrador y permiso de Seguridad. No cambia datos, medios, papelera, logs ni la sesión web; invalida de forma deliberada los tokens bearer API/portal y lo comunica antes de ejecutar. Impacto: los entornos locales pueden aplicar cambios de código regenerando el runtime sin depender del pipeline de despliegue ni de una recarga fuerte.

## 2026-08-12 — Tickets: renderizado seguro compartido entre staff y portal

- Contrato: `src/Tickets/ticket_message_renderer.php` es la frontera única de representación para mensajes de Tickets, consumida por `views/tickets_view.php` y `portal.php`.
- Compatibilidad: conserva el HTML permitido generado por `CoreRichEditor` y el texto plano de clientes API; rutas, permisos, datos, notificaciones y triggers permanecen intactos.
- Corrección: elimina la pérdida de contenido HTML en staff, evita que portal muestre etiquetas literales y suprime el segundo submit HTMX que duplicaba una respuesta de soporte.

## 2026-08-12 — Tickets: contrato textual para Portal móvil

- API: `GET /portal/tickets/{id}` conserva `message` y añade `message_text`, una representación de texto plano segura derivada en servidor.
- Compatibilidad: Flutter prefiere ese campo y no interpreta HTML de `CoreRichEditor`; el fallback de `message` permite despliegue gradual.

## 2026-08-12 — Control Plane: autoservicio cliente y vendors desplegables

- Despliegue: HTMX y ECharts pasan al `static/runtime` propio del Control Plane;
  desaparece la dependencia accidental de `STACK_ROOT/assets` que devolvía 404
  y MIME HTML en producción.
- Alta: la cuenta Google crea un tenant con nombre y slug obligatorios, teléfono
  opcional, progreso proyectado desde la cola y cuenta atrás UTC del trial.
- Conversión: al vencer, el propietario puede contratar el mismo tenant mediante
  la oferta directa publicada. Se reutilizan Stripe, líneas contractuales,
  webhook y lifecycle de retención, incluida la reactivación tras suspensión.
2026-08-12 - Identidad / inicio de sesión Google multi-tenant: los tenants pueden delegar la identificación inicial en Google con un callback OAuth único en el dominio entonces configurado, sin registrar redirects por subdominio. El panel no recibe acceso a datos locales ni entrega tokens Google al navegador: emite un grant opaco de un uso, corto y canjeable sólo por HMAC desde el tenant correcto. Staff exige enlace explícito previo desde Perfil y conserva TOTP local; portal asocia el correo Google verificado a una única cuenta activa y la autocreación de cliente está desactivada por defecto. Pendiente operativo: dependencias Python, migraciones y configuración de credenciales/callback Google en el Control Plane, seguido de smoke E2E en un tenant activo.
2026-08-12 - Control Plane / identidad Google: el callback central también cubre partners y staff internos sin conceder roles por correo. Las cuentas ya existentes requieren vínculo explícito desde sesión con contraseña; una identidad nueva puede solicitar acceso Partner y queda inactiva, sin tenant ni sesión, hasta activación por superadmin. El mismo callback exacto registrado en Google despacha los flujos de tenant y panel mediante estados independientes, de un uso y caducidad corta.
2026-08-12 - Shell / Sidebar ClickUp: el refresco HTMX adopta un único lifecycle Alpine 3 y serializa revalidaciones concurrentes, evitando que el botón de expansión acumule listeners y requiera Ctrl+F5. Las superficies flotantes del sidebar pasan a consumir la paleta `component.sidebar` de Theme V2 y conservan el anclaje superior que evita desbordes.
2026-08-12 - OAuth Google / PKCE: los estados efímeros de OAuth para panel y tenants guardan ahora el `code_verifier` asociado al `code_challenge`; el callback lo usa exclusivamente al canje y no lo expone al navegador. La migración 0025 corrige el despliegue inicial que fallaba con `invalid_grant` al volver desde Google.

## 2026-08-12 — Google: alta de clientes configurable por tenant

- Configuración: `google_client_signup_enabled` se guarda en `settings` desde `Configuración > General`, bajo el permiso existente `configuracion_general.gestionar`; su ausencia equivale a desactivado.
- Seguridad y operación: el login Google consulta sólo esa clave persistida por tenant. Se elimina la variable `GOOGLE_CLIENT_SIGNUP_ENABLED` de plantillas y provisioning, por lo que un administrador puede decidirlo sin editar ni redeplegar el entorno.

## 2026-08-12 — Sidebar ClickUp: plantilla administrativa personalizable

- Operación: el grupo Administrador protegido puede copiar, desde el menú contextual, sus módulos fijados y orden a todas las cuentas staff actuales.
- Persistencia: se reutiliza `sidebar_clickup_pins_v1` en `user_settings`; cada cuenta recibe una copia propia y puede modificarla después. No se crea una política global ni una migración.
- Seguridad: el servidor exige sesión, POST same-origin, CSRF y grupo Administrador protegido, y registra la aplicación masiva en auditoría. Portal, Flutter, tema, estado expandido local y cuentas futuras quedan fuera.

## 2026-08-12 — Control Plane: cuenta de cliente directo y atribución comercial separada

- Identidad y propiedad: Google nuevo crea una cuenta cliente activa en el panel; capacidades, perfil cliente, solicitud y membresía `owner` de tenant son entidades explícitas, separadas de partner.
- Onboarding: el cliente solicita y sigue sus CRM desde `/account`; se reutilizan cola, lifecycle de prueba y provisioning existente, con 14 días iniciales y 24 horas tras un tenant facturable activo.
- Seguridad: el bootstrap Google del admin inicial exige que el `sub` ya vinculado en el panel posea ese tenant; el tenant sólo recibe un grant HMAC de un uso y el resto del staff sigue vinculándose desde Perfil.
- Canal: `POST /admin/tenants/assign` cambia sólo `tenants.partner_id` como atribución comercial actual; no transfiere la cuenta cliente, no reescribe `tenant_requests` y no toca liquidaciones históricas.

## 2026-08-12 — Control Plane: índices compactos y fichas administrativas

- Arquitectura UI: Tenants, Partners y Usuarios dejan de concentrar edición y acciones en tablas horizontales; cada índice queda orientado a decisión y abre una ficha propia.
- Operación: las fichas reutilizan los endpoints, permisos y CSRF existentes para runtime, atribución, grants, facturación, acceso y mantenimiento. `_return` sólo conserva el contexto de navegación.
- Trazabilidad: Actividad deja de imprimir errores o razones extensas en filas; enlaza a la ficha del tenant y la auditoría global dispone de una vista vertical con detalles plegados.
- Rendimiento: el dashboard ya no precarga contratos privados, grants completos, auditoría global ni snapshots de facturación que sólo requiere una ficha concreta.

## 2026-08-12 — Control Plane: Cuentas como identidad administrativa única

- Modelo: la tabla `users` permanece como identidad canónica y `partners` como perfil comercial opcional; no se mezclan propiedad, canal, jerarquía ni comisiones.
- UI: desaparece la pestaña Partners; Cuentas muestra capacidades, rango, contexto y tenants, permite filtrar cliente/partner/administración y crea cualquier grupo desde un único modal.
- Ficha: `/admin/users/{id}` incorpora la gestión completa del canal cuando la cuenta es partner. Las URLs antiguas de partner redirigen a esta ficha y conservan fallback para perfiles huérfanos.
- Apariencia: el shell sustituye el fondo de puntos y los bordes/sombras rígidos por superficies SaaS compactas; navegación de una fila, cabecera de 64 px, controles más bajos, tablas densas y títulos en frase normal reducen el peso brutalista sin cambiar contratos.

## 2026-08-12 — Control Plane: carga segmentada y navegación progresiva

- Rendimiento: `/admin` deja de construir todos los dominios en cada petición y consulta únicamente la pestaña activa. Los gráficos usan ECharts local bajo demanda en Resumen y diferido en Partner, Tailwind deja de compilarse en el navegador y los assets versionados reciben caché `immutable` y métrica `Server-Timing`.
- Navegación: tabs, filtros administrativos y paginadores de historial intercambian `#admin-panel` con HTMX local, manteniendo URL, enlaces GET y fallback de documento completo.
- Tablas y facturación: el paginador compartido cubre las tablas server-rendered y mantiene los desbordes dentro de su propia superficie. Facturación separa Catálogo, Ofertas y Descuentos; el catálogo usa tarjetas responsivas y cada POST vuelve a su tab.
- Operación: listar Demos ya no purga ni reconcilia infraestructura durante el GET; el worker ejecuta el mantenimiento periódico. El logotipo inicial baja de 465 KB a 6 KB y el footer deja de mostrar el texto decorativo `CONTROL PLANE`.

## 2026-08-12 — CoreDashboardGrid: composición determinista tras navegación SPA

- Lifecycle: una carga de layout queda vinculada a la instancia y breakpoint que la originó; respuestas tardías tras un swap HTMX o cambio responsive ya no renderizan ni guardan migraciones obsoletas.
- Composición: los widgets `heightMode: 'content'` conservan su ancla al crecer y desplazan los posteriores. Los grupos KPI responsive de Clientes, Prospectos, Tickets, Gestión y Media declaran altura natural y límites suficientes para no recortar filas móviles.
- Entrega: el runtime sube a la revisión 18 para invalidar la copia anterior en caché. No cambian rutas, permisos, payloads de layout, consultas ni datos funcionales.

## 2026-08-12 — Historial y recargas del shell SPA

- Causa corregida: `crmOpenView`, `CoreConfigSpa` y Theme Studio dejan de pasar `pushUrl`/`indicator` como opciones inertes de `htmx.ajax()` y usan atributos nativos del origen HTMX.
- Navegación: accesos rápidos, Launchpad y consumidores globales publican la URL `admin.php`, abortan solicitudes anteriores al mismo target y conservan fallback documental. Los refrescos no crean historial y aplicar un tema reemplaza la URL actual sin exponer parámetros transitorios.
- Historial: atrás/adelante restaura únicamente `#main-content` desde un caché limitado a la vida del documento; cada carga completa purga snapshots anteriores para no mezclar builds.
- Compatibilidad: no cambian rutas, parámetros, permisos, targets, swaps ni respuestas del router.

## 2026-08-13 — Theme V2: fondo opcional de iconos animados del sidebar

- Contrato: `component.sidebar.animatedIconBackground` controla el relleno de los SVG animados y resuelve a `transparent` por defecto; `component.sidebar.iconColor` conserva la propiedad del trazo.
- Integración: Theme Studio publica y persiste el token; `LineMdSidebarIcons` aplica una familia Line MD local a todas las vistas core del rail y a Más, sin introducir un color o fondo local. Sus segmentos se reconstruyen en secuencia mediante CSS bajo hover/foco; el runtime delegado queda para SVG externos y los módulos conservan el icono declarado en su manifiesto.
- Tema de referencia: `nexo-foundation` lo declara explícitamente como `transparent`; rutas, permisos, HTMX y la navegación ClickUp no cambian.
2026-08-12 - Pizarras / contrato de listado CoreList v2: el modo lista adopta el compositor completo con búsqueda de servidor, filtros vivos CoreSelect de Cliente/Lead, orden, columnas y paginación sobre el conjunto completo. Dashboard, editor, metadatos, colaboración, enlaces públicos, rutas, permisos y mutaciones permanecen en el dominio. Se retira el lifecycle local duplicado y no se habilitan acciones masivas sin endpoint autorizado. Verificación: render SQLite, contratos y guard CoreList, lint PHP y consistencia de referencias; queda pendiente smoke autenticado de la interacción HTMX y acciones por fila.
2026-08-13 - Control Plane / facturación autoservicio de cliente: `/account` incorpora el historial de cobros automáticos Stripe a partir del ledger local de `invoice.paid`, filtrado por las suscripciones de `tenant_requests` que pertenecen al usuario autenticado. El nuevo `GET /account/billing/portal` genera el portal Stripe sólo tras resolver una cuenta directa asociada a esos CRM; no acepta tenant, cuenta, correo o identificadores facturables desde el navegador. Se preservan Checkout, webhooks, contratos y el portal histórico basado en magic link.
2026-08-14 - Módulos / adquisición oficial: la tienda del topbar se limita al runtime comercial de producción y delega toda elegibilidad a Control Plane; desarrollo conserva acceso directo al catálogo local de módulos. Control Plane reconcilia los entitlements activos con `MODULES_ALLOWED` después de una adquisición gratuita, al reintentar una adquisición ya activa y al completar un Checkout Stripe, de modo que el derecho comercial y el runtime instalable convergen mediante el mismo contrato.
2026-08-14 - App móvil / alta de CRM y descarga: Destinos CRM abre la cuenta cliente del Control Plane para iniciar el alta web de un tenant, sin asumir ni seguir su provisioning. `/account` conserva el precio directo y la contratación, y añade una promoción de la app Android con enlace oficial y QR SVG generado localmente; tras el alta el usuario incorpora el CRM manualmente mediante su QR o URL.
2026-08-15 - API staff / identidad de contactos: las altas móviles de Cliente y Prospecto amplían su payload compatible con identidad, contacto, dirección, origen y notas. `ContactCreationService` pasa a aplicar la matriz canónica Persona/Autónomo/Empresa para las rutas staff y externas: Empresa requiere razón social y CIF; Persona/Autónomo no admiten CIF; NIE exige nacionalidad. No cambian URLs, permisos ni esquema.
2026-08-15 - App móvil / recuperación de destinos CRM: la persistencia local mantiene compatibilidad con tenants guardados antes de introducir la audiencia de acceso. Los registros sin `audience` se recuperan como Equipo, se normalizan y se reescriben, con lo que vuelven a estar disponibles las acciones de seleccionar, editar y eliminar.
2026-08-15 - App móvil / layout de Destinos CRM: se acota la altura del `bottomNavigationBar` que estaba ocupando todo el viewport y ocultando AppBar, estado vacío y lista pese a que los tenants sí se persistían. Sin destinos se muestran QR, URL manual y alta de prueba; con destinos reaparecen tarjetas y acciones inferiores.
2026-08-15 - API staff y app móvil / CoreChat: la app puede crear y abrir conversaciones internas dentro de un canal emitido por el CRM mediante `POST /staff/corechat/topics`. La ruta exige `corechat.publicar` y delega en el contrato canónico `corechat_create_topic`, por lo que conserva acceso por canal, eventos, seguidores y etiquetas `#` del asunto sin crear otro modelo de chat, canal ni migración.
2026-08-15 - App Windows / distribución Microsoft Store: `build_windows_app.bat` conserva la generación del ejecutable y añade el paquete MSIX con la identidad reservada `ForgeNEX.NEXGestionCRM`, publisher de ForgeNEX, versión Windows de cuatro componentes y capacidad de red. El artefacto se deja junto al ejecutable en `dist-windows\NEXGestion`; no cambia la distribución Android ni el contrato del CRM.

## 2026-08-16 — Shell SPA: revalidación concurrente del Launchpad

- Lifecycle: Tareas deja de emitir una segunda revalidación del shell tras el mismo swap y reutiliza el listener global de `#main-content`.
- Estabilidad: `#launchpad-catalog` conserva su raíz y refresca sólo los hijos; respuestas HTMX concurrentes ya no ejecutan `outerHTML` sobre un target desconectado.
- Compatibilidad: se mantienen endpoint, permiso `apps.ver`, composición del catálogo, badges y navegación.

## 2026-08-16 — Recordatorios de tareas y entrega en tiempo real sin tormentas

- El SSE inicia una conexión nueva desde el último ID visible y publica sólo un resumen de pendientes; el histórico ya no se reproduce como cientos de avisos nuevos al entrar al CRM.
- Los toasts CorePines y fallback quedan limitados a tres, con una capa y área segura explícitas bajo la topbar.
- `TriggerEngine` rehidrata tareas antes de ejecutar pasos diferidos, los cancela en estados terminales y prohíbe que `task.overdue` modifique `due_at`, incluyendo jobs antiguos ya encolados. La migración `20260816_000203_stop_task_reminder_loops.sql` alinea el trigger de sistema y su preset visual.
- `ReminderCron` usa atención resoluble por tarea/revisión, registra sin ráfaga las ventanas ya alcanzadas, reduce defaults a asignados en `1d,1h` y agrupa los correos por destinatario. Completar la entidad marca también como leídos sus avisos enlazados normales.
- No se eliminan ni se ejecutan los jobs o notificaciones acumulados durante la corrección. Operación debe aplicar migraciones y drenar de forma observada con `php bin/cron_entry.php --queue=default,email,fiscal`.

## 2026-08-16 — UIX / geometría obligatoria de CoreList v2

- Contrato: CoreList v2 posee una densidad única de cabecera y celdas bajo Theme V2; el dominio conserva contenido, semántica y acciones autorizadas, pero no el padding de tabla.
- Adopción: Notas y Pizarras validan el mismo contrato con contenidos heterogéneos (metadatos, chips, avatares, vínculos y acciones), sin cambiar rutas, permisos, filtros ni HTMX.
- Compatibilidad: la regla se limita a `data-core-list-contract="v2"`; los listados v1 y sus migraciones pendientes no se modifican.

## 2026-08-16 — UIX / bridge global de CoreForm para modales heredados

- Contrato: `CorePines.mountModals()` detecta controles nativos legacy de los modales `settings` y publica marcadores de compatibilidad consumidos por la gramática y tokens de CoreForm.
- Compatibilidad: no cambia `name`, valor, `FormData`, HTMX, CoreSelect ni el lifecycle de los formularios. Archivo, Tagify, editor enriquecido y FilePond quedan fuera, y una composición especializada puede declarar `data-core-form-compat="off"`.
- Alcance: la mejora se aplica desde el core a los consumidores existentes; no se modifica ningún endpoint, permiso, dato ni vista de Hospitality para conseguir el resultado.

## 2026-08-16 — UIX / CoreChoice para checkbox y radio

- Contrato: `core_form_choice.php` compone elección checkbox/radio nativa con variantes `compact`/`card`; el tema gobierna superficie, selección, foco y acento mediante `component.choice`.
- Compatibilidad: Modal CorePines reconoce elecciones legacy simples y las integra en la misma primitive sin crear un switch, input alternativo ni listener adicional. Scope/choice lists y wrappers enriquecidos conservan sus composiciones especializadas.
- Alcance: no cambian rutas, permisos, datos, `FormData`, HTMX ni comportamiento de los controles; la normalización procede del core y no de una migración de Hospitality.

## 2026-08-16 — UIX / guarda incremental de CoreForm

- Prevención: `core-form-guard.php` rechaza en archivos migrados controles y acciones que reintroduzcan utilidades físicas locales sin una primitive o alias contractual.
- Operación: Composer publica `test:core-form:guard` y `guard:core-form`; Perfil y las primitives son el primer conjunto cubierto, con fixture negativa para probar el rechazo.
- Compatibilidad: no se ejecuta de forma indiscriminada sobre el legado. Cada familia entra en la lista tras adoptar CoreForm/CoreChoice/CoreAction o el bridge CorePines correspondiente.

## 2026-08-16 — UIX / celdas declarativas de CoreList

- Contrato: `CoreListRenderer` puede construir filas con la estrategia opt-in `columns`; `ListColumn` declara `text`, `meta`, `badge` y `entity` sin que una vista nueva componga `<tr>/<td>` locales.
- Reutilización: `badge` usa `ui_render_badge()` y `entity` consume el Hover Card de CorePines. Las URLs, atributos HTMX y permisos de entidad los sigue declarando el dominio por fila; el core no infiere navegación.
- Compatibilidad: `legacy_rows` sigue siendo predeterminado, por lo que ninguna vista ya operativa cambia su markup ni comportamiento hasta adoptar explícitamente el modo nuevo.
2026-08-16 - CoreDetail / piloto Perfil: se incorpora la composición transversal `core_detail_section`, `core_field_grid` y `core_setting_row`, documentada en `CONTRATO_CORE_DETAIL.md` y presentada por Theme V2 con los tokens existentes de card. Perfil deja de exponer como superficie principal un formulario monolítico: usa el hero oficial, bloques de identidad, contacto, apariencia, acceso y seguridad, y delega la edición al Modal CorePines. No cambian `router.php?view=perfil&action=update`, nombres de campos, 2FA, Google, permisos, datos ni el ciclo HTMX. Verificado con contrato CoreDetail nuevo, seguridad avanzada, configuración responsive, Theme V2, lint PHP y `git diff --check`. Pendiente: smoke autenticado de Perfil en escritorio y móvil, incluyendo guardar identidad, avatar/tema, contraseña, Google y 2FA.
2026-08-16 - CoreDetail / corrección de modal Perfil: el formulario de edición recupera `core-pines-modal__body`, región que impone altura máxima y scroll propio en el contrato Modal CorePines. Se elimina el recorte vertical observado en formularios largos sin cambiar campos, submit, endpoint, HTMX, foco, portal ni permisos. Verificación: lint PHP, contrato CoreDetail y runtime modal; pendiente smoke autenticado del recorrido completo.
2026-08-16 - CoreDetail / edición contextual Perfil: Datos de contacto, Apariencia y Contraseña dejan de abrir el formulario combinado. Cada superficie abre su propio Modal CorePines y muestra sólo los controles que le corresponden; los valores exigidos por el action heredado se transmiten como ocultos. No cambian endpoint, validación, máscaras, Theme V2, seguridad ni HTMX. Verificación: contrato CoreDetail ampliado; pendiente smoke autenticado de los tres guardados.
2026-08-16 - UIX / CoreForm y CoreAction: se crea una frontera declarativa única para labels, controles, ayuda/error y acciones con iconos. Perfil deja de definir visualmente sus inputs y botones; los formularios de Clientes, Prospectos y Usuarios consumen la misma gramática mediante aliases CorePines. Theme V2 conserva la piel y no cambian rutas, datos, permisos, nombres de campo ni HTMX. La referencia TailAdmin se utiliza para formalizar la repetición de parámetros, no para migrar el runtime ni copiar vistas completas. El plan activo separa la siguiente fase tabular CoreList y la normalización posterior de capacidades como etiquetas.
2026-08-16 - UIX / primer piloto CoreList columns: Hospitalidad → Habitaciones prepara filas autorizadas como datos y deja que CoreList componga `tr`/`td`, meta, badges y acción Editar. `ListAction` reconoce `href` y genera enlace HTML, conservando fallback documental junto a los atributos HTMX que el dominio ya autorizaba. No cambian queries, permisos, rutas, payloads ni modales; el render SQLite y contratos CoreList/Hospitalidad pasan. Pendiente smoke autenticado de búsqueda, filtros, orden, columnas, paginación y Editar.
# 2026-08-16 · CoreList `columns` / receta estándar y acciones

- `core_list_complete.php` alinea ahora la cabecera estructural `Acciones` con
  la celda que ya genera `CoreListRenderer` en modo `columns`; la columna no
  entra en preferencias porque no es opcional.
- Theme V2 publica la receta declarativa `standard` para listas compuestas por
  `ListColumn`: jerarquía meta, grupos de badges y acciones sin salto. Las
  superficies heredadas `legacy_rows` permanecen sin modificación.
- Hospitalidad → Habitaciones queda cubierto por render SQLite para receta,
  cabecera y fallback HTML de Editar. No cambian rutas, permisos, consultas,
  payloads ni modales.
- Corregido el runtime de preferencias: antes ocultaba toda columna sin
  checkbox, incluida la columna estructural `actions`. Ahora solo altera las
  columnas configurables y el shell invalida `core-list.js` mediante su
  versión de archivo.
2026-08-16 - UIX / CoreList actions POST y Reservas columns: `ListAction::post()` pasa a ser el contrato común para mutaciones por fila ya autorizadas. El dominio declara `action`, atributos HTMX, campos y visibilidad; CoreList produce el formulario POST y botón homogéneo, sin absorber rutas, permisos, SQL ni reglas de negocio. Reservas es el segundo piloto `columns`: elimina su esqueleto de filas/acciones local y conserva Ficha, Editar, Generar acceso, Check-in, Check-out y Cancelar con sus endpoints, confirmaciones y payloads previos. El workspace, planificador, slideover TTLock y sublistado de enlaces de cobro no cambian. Verificación: lint PHP, contratos CoreList/compositor, UIX y funcionales de Hospitality, render SQLite, `git diff --check`; pendiente smoke autenticado visual/HTMX por estados de reserva.

2026-09-05 - UIX / CoreKpiCard general: `views/partials/core_kpi_card.php`
establece la tarjeta métrica compacta con label, valor, unidad y comparación
opcional mediante mini serie o flecha. El componente deja de presentar tooltip,
badge, progreso y texto explicativo; su CSS evita scroll interno y permite que
valor y label se ajusten sin desbordarse. Los once KPI del Dashboard CRM y los
tres de Gastos consumen la misma primitive, conservando datos, filtros,
permisos, rutas y HTMX. Las tendencias sólo se muestran cuando el dominio aporta
una comparación real; los grupos KPI de otros dashboards permanecen fuera del
lote hasta una adopción explícita.

2026-09-05 - Dashboard CRM / selección estándar: `CoreDashboardGrid` incorpora
`mountSelection()` y el Dashboard principal deja de montar GridStack. Los
bloques conservan un orden de catálogo y tamaños responsive por perfil; CSS los
refluye al quitar uno, sin coordenadas, drag, resize, compactación ni scroll
interior. Personalizar muestra una × en cada bloque visible y una lista para
recuperar los ocultos; los cambios se guardan inmediatamente en `core_layouts`.
La vista aplica esa visibilidad en servidor antes del render para evitar flashes
en navegación HTMX. Los dashboards que sí necesitan geometría libre continúan
usando `CoreDashboardGrid.mount()` y GridStack.

2026-09-05 - Dashboard CRM / flujo natural de paneles: el modo selección separa
KPI, paneles y mounts externos en grupos de presentación. Los KPI conservan su
rejilla uniforme; los gráficos, tablas y listas fluyen en dos columnas
independientes de altura natural y pasan a una columna en tablet/móvil. Un panel
alto deja de imponer la altura de fila a su vecino, sin cambiar catálogo,
visibilidad persistida, rutas, datos ni personalización.

2026-09-06 - Ficha de entidad / densidad y curaduría (CRMUI-051): las fichas de
Cliente y Prospecto dejan de reutilizar el masonry de dos columnas de altura
libre del Dashboard global y pasan a una rejilla propia `:is(#client-profile-layout,
#prospect-profile-layout) [data-dashboard-layout-group="panel"]` de 2 columnas
en tablet/escritorio y 1 en móvil, con `align-items: stretch` y un suelo de
altura por token (`--nxg-profile-card-min-height: 15rem`) para que una fila
corta no deje hueco junto a una vecina alta. Una rejilla de 3/4 columnas se
probó y se descartó por dejar gráficas ilegibles y espacio sobrante; la
densidad real la da un `span` (`'wide'`/ausente) declarado por widget en
`EntityProfileWidgetCatalog::spanFor()`, nunca en el markup — lo usan
`w_knowledge_map`/`w_timeline_heatmap` (Cliente) y `conversion_activity`/
`documents` (Prospecto). Las 17 gráficas ECharts de ambas fichas (10 Cliente,
7 Prospecto) reducen su altura de config (170px, 190px en las de span ancho) y
sustituyen su serie de relleno por el estado vacío compartido
(`views/partials/core_state.php`, `kind: empty`, `region: inline`) cuando la
condición real de datos es falsa, en vez de dibujar una gráfica vacía a altura
completa. `EntityProfileWidgetCatalog` retira `profile_base` de Prospecto
(duplicaba la tarjeta de perfil fija; su acción `Convertir`, sin otro punto de
entrada en la ficha, se reubicó como botón de icono en esa tarjeta con el
mismo `hx-post`/permiso/confirmación) y reduce `defaultVisible` a 6 ids en
Cliente (de 16 aplicables) y 5 en Prospecto (de 9), verificado contra los
datos reales de la instalación (43 clientes, 14 prospectos) en vez de por
intuición; `change_history` pasa a ser siempre el primer bloque visible en
ambas fichas. No cambian `mountSelection()`, `LayoutEngine`, rutas, permisos,
consultas ni el Dashboard global (`#dashboard-layout` conserva su `columns: 2`
de altura natural).

2026-09-13 - Shell / miga de entidad: las fichas pueden publicar un único
`data-workspace-breadcrumb-label` oculto y el shell lo proyecta como último
nivel, con fallback al título de vista. `tickets_view` declara `tickets` como
padre. Los módulos externos conservan `views[].parent_view` si referencia una
vista hermana válida; el shell no lee ni autoriza datos del módulo.

2026-09-13 - Shell / breadcrumb contextual: la topbar sustituye el desplegable
por la composición semántica PineUI de módulo, ancestro y página actual. Los
dos primeros conservan navegación HTML/HTMX con URL visible; la actual es
`aria-current="page"`. El catálogo autorizado, permisos, rutas, sincronización
HTMX/historial y utilidades del shell no cambian.

2026-09-12 - Conexiones externas / broker Google: el Control Plane incorpora
un cliente OAuth de integraciones independiente del de identidad, con callback
fijo, PKCE, grants de refresh token AES-GCM de dos minutos y canje interno
firmado por credencial exclusiva del tenant. La referencia de finalización que
ve el navegador no contiene tokens; Calendar queda limitado a
`calendar.app.created`. La configuración real y smoke operativo siguen
pendientes antes de habilitar la capacidad.
2026-09-12 - UIX / CoreHero pasa a ser una cabecera siempre sobre lienzo:
`module_hero.php` mantiene su API, atributos, acciones, rutas y variantes,
pero deja de emitir la piel legacy de tarjeta y Theme V2 aplica a todo
`data-ds-component="module-hero"` fondo, borde, radio y sombra transparentes.
La primitive reserva `--core-hero-next-surface-gap` antes de la superficie
siguiente; `hero-canvas` sólo conserva una geometría editorial distinta.
Impacto: vistas Core y módulos que consumen el partial no deben reintroducir
fondos o cards locales para su cabecera; tarjetas posteriores conservan su
propia silueta. No cambian permisos, rutas, datos, acciones ni HTMX.
2026-09-12 - UIX / receta clara Foundation para uso intensivo: la apariencia
global de `nexo-foundation` pasa a ser una receta Theme V2 de lectura sostenida:
canvas azul gris claro, tinta pizarra, acento azul moderado, navegación azul
noche, bordes de control accesibles y sombras cortas. `Assistant` se sirve
desde activos locales para interfaz, sin dependencia de red. No se cambia
markup, primitives, rutas, permisos, datos, acciones ni HTMX. La validación de
geometría deja de comparar color, fondo y familia contra un snapshot histórico:
son tokens globales; conserva la guarda de geometría y cascada local.
2026-09-12 - UIX / modo oscuro Theme V2: se incorpora la receta nativa
`nexo-foundation-dark`, acoplada explícitamente a `nexo-foundation` mediante
`meta.counterpart`. La preferencia continúa siendo `user_settings.theme_slug`:
el botón de luna/sol del topbar usa el guardado existente, recibe el payload
Theme V2 y lo aplica al documento en vivo, sin navegación completa; después
refresca sólo su propio fragmento HTMX. Las dos recetas comparten tipografía,
densidad, radios, espaciado, recetas y layout, por lo que el modo no altera
geometría ni contratos de las primitives; sólo sustituye tokens de color,
superficie, navegación, estado y sombra. No cambian rutas, permisos, datos,
acciones ni HTMX ajeno al fragmento de iconos.
2026-09-12 - UIX / KPI con evolución: `CoreKpiCard` incorpora la variante
`trend.series` sobre `CoreECharts` como sparkline Canvas compacto. El adaptador
añade `type: sparkline` sin ejes, leyenda, tooltip ni interacción; resuelve el
color desde tokens semánticos Theme V2 y conserva el indicador direccional
cuando el dominio no tiene histórico. Dashboard conecta su serie real de 12
semanas de leads, conversiones y porcentaje de conversión; no cambian rutas,
permisos, persistencia de layout, consultas ni contratos HTMX.
2026-09-12 - Dashboard / composición operativa inicial: el Panel deja de abrir
con KPIs duplicados de la navegación. Para usuarios sin selección guardada,
prioriza tareas abiertas por urgencia, tickets recientes si el grupo tiene
`tickets.ver`, leads recientes y acciones rápidas; KPI, gráficas y análisis
siguen en el catálogo de Personalizar. Las preferencias existentes permanecen
intactas. El read model común Dashboard/API añade `recent_tasks`, y el lector
de Tickets se mantiene fuera de ese endpoint para no ampliar `dashboard:read`
con registros de soporte.
2026-09-12 - Módulos / MCP de desarrollo por tenant: se incorpora la audiencia
separada `GET|POST /api/v1/mcp/developer`, autenticada con las API keys Bearer
existentes y scopes `developer:*` granulares. El backend es el único escritor
de `MODULES_CUSTOM_PATH`; valida paths, revisión y symlinks, ejecuta el
validador canónico sobre una copia aislada y compone `GestorModulos` para
activar/desactivar sin purgar datos. Los contratos, schemas, ejemplos y reglas
que puede descubrir una IA proceden únicamente de descriptores
`#[McpPublicContract]` explícitos, sin reflejar el core. La guía pública vive
en `modules/MCP_DEVELOPER_GUIDE.md`; queda pendiente únicamente el smoke con
key revocable en un tenant staging antes de archivar el plan MCP.
2026-09-12 - API / preservación de Bearer tras Apache-FastCGI: `api/.htaccess`
propaga `Authorization` a `HTTP_AUTHORIZATION` mediante `mod_setenvif`, con
fallback de `mod_rewrite`. Mantiene el contrato de API key Bearer de MCP y del
resto de `/api` cuando el SAPI no lo reenvía de forma predeterminada. No cambian
rutas, scopes, permisos, payloads ni el fallback explícito `X-API-Key`.
2026-09-12 - Módulos / contexto distribuible para agentes MCP:
`McpClientCatalog` centraliza configuraciones de cliente sin secretos y el
registro anotado incorpora `module.agent.instructions`, recurso autenticado que
publica `AGENTS.md`, `CLAUDE.md` y `SKILL.md`. La key sólo puede completar una
configuración en su revelación inicial; las plantillas persistentes usan el
marcador `MCP_TOKEN`. No cambia el endpoint, sus tools, scopes ni la frontera
de workspace del tenant.
2026-09-12 - Configuración API / conexión de agentes MCP: la sección Agentes
MCP reutiliza la administración existente de API keys y presenta endpoint,
comandos/configuraciones por cliente e instrucciones descargables del resource
anotado. No persiste ni vuelve a mostrar la key: sólo el render de creación
puede inyectarla en un snippet; las vistas posteriores usan `MCP_TOKEN`. No
cambian rutas, autenticación, scopes, cuotas ni operaciones MCP.

2026-09-13 - Media / identidad comercial: las fotos privadas de Cliente y
Prospecto se persisten dentro de la misma transacción que su alta o edición;
un fallo aborta el cambio completo. El selector de estilo sin acción explícita
preserva la referencia `avatar_media_id`. Fotos JPEG, PNG y WebP superiores a
900 KB se normalizan a WebP antes de entrar en `MediaLibrary`; GIF queda sin
recodificar para preservar animación. Se mantienen el límite de 5 MB,
`access_scope=entity`, rutas, permisos y descarga protegida.

2026-09-13 - Seguridad / CoreFilePond: la política CSP global añade
`worker-src 'self' blob:` para permitir los Web Workers locales que FilePond
usa en validación y previsualización. `script-src` no admite `blob:`, por lo
que no se amplía la superficie de ejecución de scripts.
2026-09-14 - CoreList / ordenación persistente por columna: `ListColumn` puede
declarar de forma opt-in los valores `asc`/`desc` ya autorizados por `ListSort`.
El compositor convierte esa declaración en cabeceras accesibles, conserva los
filtros y reinicia página o cursor; `core-list.js` guarda la preferencia local
sin sobreescribir un `sort` explícito en URL. Impacto: las listas pueden sumar
orden directo por cabecera sin transportar campos SQL ni duplicar runtime.
2026-09-14 - Dashboard / selección de widgets: el Dashboard CRM pasa a una
banda inicial de ocho KPI en 4×2 de escritorio y retira `Conversión total` de
la composición heredada, sin eliminarla del catálogo. CoreDashboardGrid v22
añade `allowReplace` para cambiar un bloque visible por otro oculto sólo en
Personalizar; Dashboard, Clientes y Prospectos lo adoptan y los mini dashboards
mantienen sus slots `replaceOnly`. Impacto: una preferencia anterior conserva
todos sus widgets salvo la migración puntual de esa métrica, que puede volver a
añadirse explícitamente.
2026-09-23 - Shell Foundation / tiempo local opcional: Configuración > General
añade `business_postal_code` en `settings`, sin migración ni nuevo permiso.
`PostalWeatherService` consulta Zippopotam.us/GeoNames y MET Norway desde
servidor, con caché y atribución, sólo para la cápsula de la receta Theme V2
`framed-workspace`. Si falta código postal o falla un proveedor, conserva los
consejos y no cambia rutas, HTMX ni otras recetas.
2026-09-23 - Shell CRM / scrollbars: el estilo común de Theme V2 usa pulgares
tenues derivados del tema y pistas transparentes en todas las vistas y módulos
montados en el shell. Con ratón se revelan al interactuar con la barra o al
desplazar y vuelven a ocultarse; el ancho permanece fijo. Alto contraste y
superficies con barra oculta por contrato conservan sus reglas. No cambian el
scroll, las rutas ni los intercambios HTMX.
2026-09-24 - Fichador pasa de módulo externo a capacidad core inicial. Se conserva `fichador` como slug de rutas y permisos y `time_clock_*` como fuente de registros. El build deja de seleccionarlo por `.allowmodules`; migraciones core crean el esquema inicial y el entrypoint de migración completa columnas históricas. El gestor bloquea desinstalación; el archivo legal incorpora resúmenes mensuales. Administración muestra catálogo de integraciones físicas pendientes de validación, sin ingestión activa.
2026-09-24 - El acceso web staff del tenant incorpora OIDC con `panel.forgenex.com`: Authorization Code con PKCE S256, validación ES256/JWKS y sesión CRM propia. `auth_external_identities` conserva el vínculo por `sub`; `users.forgenex_sso_only` distingue altas externas y bloquea contraseña local/restablecimiento. Apache/Nginx publican las rutas exactas del callback; los formularios web retiran Google antiguo y conservan el login local. La migración debe ejecutarse antes de servir el nuevo código.
2026-09-29 - Módulos publicados / autorización local: los módulos externos presentes en la imagen publicada quedan instalables, activables, desinstalables y reinstalables por cualquier tenant sin `tenant_owned_modules`, `MODULES_ALLOWED`, tienda ni autorización remota. La publicación por `.allowmodules` es la única frontera de distribución; la retirada de una imagen posterior no purga instalaciones existentes. Se elimina el dominio retirado del Panel de configuración y enlaces activos.
2026-09-29 - Configuración / visibilidad de ajustes: el estado `hidden` de la estructura lateral también gobierna las entradas de `AdminSettingsCatalog`. El editor las expone como filas `AJUSTE` de visibilidad exclusiva; el índice de Configuración y su drawer móvil filtran el mismo mapa. Permisos, rutas y carga HTMX siguen siendo la fuente de acceso.
