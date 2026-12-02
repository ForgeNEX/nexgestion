# Changelog · gob_presupuestos

## Sin cambio de versión — 2026-09-24 · modales CorePines en banco de precios

- Los tres overlays de `banco_precios.php` (edición, histórico e importación) pasan a CorePines con diálogo etiquetado, foco inicial donde corresponde, Escape, cierre explícito y sin cierre accidental por backdrop.
- Se mantienen las acciones de guardado/importación, nombres de campos y `#main-content`/`innerHTML`. El histórico conserva su URL y actualiza explícitamente el scope Alpine portalizado al resolver la petición.
- Test contractual SQLite y runtime JSDOM con Alpine/CorePines reales pasan, junto con las pruebas PHP del módulo, preview vecino, guard JS/Alpine, lint y `git diff --check`. Auditor focal: 297 → 291 hallazgos totales, con cero scripts, interpolaciones, campos, botones o seleccionados estrictos; quedan 7 insignias y 284 tonos fuera de esta vista. Sin rebaseline; smoke autenticado/visual pendiente.
- Siguiente paso: consultar el estado vigente de auditoría y continuar con el módulo externo de mayor deuda estricta; excluir `modules_lab/` y `docker/`.

## Sin cambio de versión — 2026-09-24 · separar permisos de alta y edición

- El asistente despacha altas a `gobp_pre_create` (`gobp_presupuestos.crear`) y conserva `gobp_pre_save` como actualización (`gobp_presupuestos.editar`). Ambos wrappers validan el tipo de ID antes de incluir la persistencia transaccional compartida; así `editar` ya no puede crear con `id=0`.
- El formulario elige la acción según el registro cargado. El listado muestra alta/edición sólo cuando coinciden el permiso de acción y el permiso de vista correspondiente; no se cambia el target/swap HTMX ni `HX-Redirect`.
- Pruebas SQLite ejercitan alta y actualización sobre la lógica real y cubren permisos exclusivos, manifiesto, dispatch y payload. Tests PHP del módulo, lint y JSON del manifiesto pasan. `validate_module_manifests.php` sigue fallando sólo por el paquete `crm_gestion_obras` sin baseline UI (1004 avisos); `gob_presupuestos` no tiene errores de manifiesto.
- En el siguiente relevo se migraron los tres overlays a CorePines; véase la entrada superior.

## Sin cambio de versión — 2026-09-24 · campos Core UI de banco de precios

- `views/banco_precios.php` normaliza los ocho campos reportados por la auditoría: filtros, CRUD e importación usan CoreForm/CoreSelect, con labels asociados o nombre accesible.
- Se preservan nombres, valores, rutas, métodos, filtros y targets/swaps HTMX. El test SQLite contractual protege los diez controles visibles y payloads de alta/importación; lint y auditoría focal pasan, la vista queda en cero campos estrictos y el módulo 302 → 297, sin rebaseline.
- En el siguiente relevo los overlays restantes migraron a CorePines con un test runtime de estado Alpine portalizado.

## Sin cambio de versión — 2026-09-24 · listado operativo Core UI/permisos

- `views/presupuestos.php` normaliza siete filtros, selección y estado masivo con CoreForm/CoreChoice/CoreSelect/CoreDatepicker, labels accesibles y primitivas oficiales de acción.
- Cada affordance respeta el permiso del handler: selection depende de `bulk` o `exportar`; el envío requiere `enviar` y, para el preview PDF, también `exportar`; sin permiso de exportar se conserva envío directo confirmado. El preview adopta CorePines sin backdrop-dismiss y retiene estado Alpine al portal.
- La exportación seleccionada conserva `format=csv`, `period=all` e `ids[]`, ahora con inputs hidden creados por DOM. Filtros GET, sorting, target/swap/push URL y guards no cambian. Tests SQLite/JSDOM y lint pasan; vista en cero campos/botones estrictos, módulo 330 → 302 sin rebaseline.
- Pendiente backend: `gobp_pre_save` sólo declara y valida `gobp_presupuestos.editar`, aunque el formulario también declara `crear`; el CTA se limita a grupos con ambos permisos. Resolver mediante acción de creación separada o contrato explícito antes de habilitar `crear` por sí solo.

## Sin cambio de versión — 2026-09-24 · catálogo Core UI/CorePines y permisos

- `views/catalogo.php` normaliza filtros, edición, importación y categorías con CoreForm/CoreSelect y labels asociados; los cuatro diálogos usan CorePines con estado Alpine preservado por `Object.create($data)`.
- Acciones de fila, edición, importación, exportación y bulk quedan ligadas a los permisos de acción del manifest. El CRUD de categorías sólo se ofrece con `gob_compras` activo y permiso de editar/eliminar.
- Se conservan nombres, rutas, métodos, serialización FormData/HTMX, filtros, destinos/swap y lógica de precio. `tools/catalogo_uix_contract_test.php` protege el render SQLite, permisos, endpoints y degradación sin Compras; la vista queda en cero hallazgos estrictos (módulo 368 → 330, sin rebaseline).

## Sin cambio de versión — 2026-09-24 · plantillas Core UI/CorePines

- `views/plantillas.php` normaliza los quince controles visibles con CoreForm/CoreSelect y labels asociados; acciones, conteo de partidas y estado favorito usan CoreButton/CoreBadge/`aria-pressed`.
- Los modales de plantilla, selección de cliente y partida pasan a CorePines, con diálogo etiquetado, foco inicial, Escape y cierre explícito. `Object.create($data)` conserva bindings tras el portal.
- Se preservan rutas, permisos del manifiesto, nombres/payloads, selección de cliente y `#main-content`/`innerHTML`. El test contractual renderiza fixtures SQLite y protege los quince controles y los tres ciclos modales. La vista queda sin hallazgos estrictos; módulo 404 → 368, sin rebaseline.

## Sin cambio de versión — 2026-09-24 · detalle UIX y modales CorePines

- `views/presupuesto_detalle.php` adopta CoreForm/CoreSelect en campos de edición y simulación, asocia labels por `for`/`id`, usa CoreButton en acciones dinámicas/estáticas y CoreSelectable para la versión actual en la lista y línea temporal.
- Los siete diálogos pasan al contrato CorePines con foco, Escape, restauración, cierre explícito, cuerpo scroll único y teardown al swap. `x-data="Object.create($data)"` mantiene acceso reactivo al estado compartido después del portal; la prueba JSDOM protege esa relación.
- Se preservan métodos/acciones, nombres, permisos, estados de edición y formularios HTMX. La prueba de render SQLite, runtime Alpine/CorePines, guard JS/Alpine, lint y auditoría focal pasan. La vista queda sin hallazgos estrictos; módulo 448 → 404, sin rebaseline.

## Sin cambio de versión — 2026-09-24 · formulario principal UIX

- `views/presupuesto_form.php` adopta CoreForm/CoreSelect en sus controles visibles, CoreButton en acciones y teclado de calculadora, y CoreSelectable con `aria-current="step"` para el paso actual. Clientes usa CoreSelect buscable; enums/unidades se mantienen nativos. Los nombres de payload ocultos, acción POST, destino y swap HTMX no cambian.
- `tools/presupuesto_form_uix_contract_test.php` protege primitivas, payload y contrato HTMX. La vista queda en cero hallazgos estrictos de campo, botón y seleccionado; el módulo baja de 521 a 448 marcas de auditoría, sin rebaseline.
- Los dos overlays Alpine propios quedan pendientes: CorePines portaliza su raíz y rompería el acceso al estado heredado del componente. Requieren rediseñar el ownership del estado antes de migrar.





## Sin cambio de versión — 2026-09-21 · Alpine en fragmentos HTMX

- Las vistas con `x-data="<fn>()"` llaman ahora a `gobAlpine('<fn>')` al final de
  su script: el shell ejecuta los `data-fragment-script` después de insertar el
  fragmento, así que Alpine evaluaba el `x-data` antes de que existiera la
  fábrica (`ReferenceError: <fn> is not defined` + cascada de `form`,
  `formOpen`…) y montaba el componente con datos vacíos. Detalle y motor del
  arreglo en `gob_base` (`gob_shared_js`, GOB_JS 1.2.5).
- Vistas tocadas: banco_precios, catalogo, plantillas, presupuesto_detalle, presupuesto_form.

## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 68 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **102** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 38 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **113** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## 1.2.1 — 2026-07-28

- Corregido (bug latente): `views/plantillas.php` consultaba `gob_materiales`
  (tabla del módulo **Compras**) sin probe, tanto en el JOIN de partidas como
  en el selector de material, de modo que la vista reventaba con un fatal en
  cualquier instalación sin `gob_compras`. Ahora usa `gob_table_exists()` y
  degrada: la plantilla funciona igual, solo sin el nombre del material ligado.

## 1.2.0 — 2026-07-28

### Nuevo

- **Banco de precios → presupuesto en un clic.** El panel «Verificar
  desviaciones» del detalle era solo de lectura: había que copiar el importe a
  mano. Ahora cada fila tiene **«Aplicar este precio»**
  (`gobp_pre_aplicar_banco`), que sustituye el precio de material de la partida
  por el del banco, recalcula unitario/importe y el PEM/PEC del presupuesto con
  `gobp_recalc_presupuesto`, marca la fuente como `banco` y deja traza en
  `gob_audit`. El precio se **vuelve a resolver en servidor** (no se confía en
  el valor pintado) y se bloquea si el presupuesto ya no es editable.
- **Histórico de versiones VISUAL.** Antes era una lista de texto. Ahora el
  detalle muestra una línea temporal (barra de PEC por versión, con el salto en
  € y % entre versiones consecutivas) y una tabla comparativa con PEM, PEC y
  salto. Nuevo helper `gobp_versiones_linaje()`, que recorre el linaje completo
  por `parent_id` (antes solo se veían la raíz y sus hijos directos).
- **PDF de la comparativa** (`gobp_pre_comparativa_pdf`, con `gob_pdf_shell` y
  la marca real de empresa): histórico de versiones con saltos, comparación
  detallada A vs B (subtotales por capítulo, PEM/PEC y diferencia, más el
  detalle de partidas de cada versión) y comparativa con los **presupuestos
  similares** del mismo tipo de obra con su media. Accesible desde la cabecera
  del detalle, desde la tarjeta de evolución y desde el modal «Comparar
  versiones».
- **Plantillas favoritas/frecuentes.** Nueva columna `gob_plantillas.favorita`
  (0/1) con estrella para alternar (`gobp_plt_favorita`); las favoritas se
  ordenan las primeras en el listado de plantillas y en el selector del
  asistente (con ★). La columna se añade de forma idempotente en instalaciones
  ya desplegadas (`gobp_plantillas_ensure_schema`).

### Mejorado

- **Importación masiva del catálogo** (`gobp_cat_import`): se puede cargar el
  fichero `.csv` con un selector (se vuelca en el cuadro de texto, lectura en
  cliente), se admite separador `;`, `,` **o tabulador**, se ignora el BOM
  UTF-8 del fichero, se normalizan unidades humanas (`m²`, `M2`, `uds`, `p.a.`…)
  y el resultado informa de **creadas / actualizadas / descartadas** (con el nº
  de las primeras líneas erróneas). Se mantiene el upsert idempotente por
  código.
- «Duplicar plantilla» pasa a llevar tooltip explicando que crea una variante
  con todas las partidas.

## 1.1.4 — 2026-07-28

- Corregido: el listado del Catálogo de precios no se refrescaba tras dar de
  alta una partida (seguía mostrando el estado vacío hasta recargar a mano). El
  botón «Guardar» llevaba `@click="formOpen=false"`: Alpine ocultaba el modal
  en el MISMO clic en que htmx serializaba el formulario y hacía el swap, lo
  que provocaba los errores de Alpine («Cannot read properties of undefined»)
  y dejaba la región sin actualizar. Ahora el alta va por `gobPost` y el modal
  se cierra —y la región se recarga— solo TRAS una respuesta correcta.
- Corregido: el mismo anti-patrón (cerrar el modal en el clic de un botón
  `type="submit"` que además dispara un POST htmx) en otros 6 modales de
  `banco_precios.php`, `plantillas.php` y `presupuesto_detalle.php`.
- Corregido: el «Simulador what-if» decía «simulación en vivo» pero lanzaba una
  petición por pulsación sin debounce; las respuestas se solapaban y llegaban
  desordenadas, de modo que el valor solo cuajaba al salir del campo. Ahora se
  agrupa a 250 ms y se descartan las respuestas obsoletas.

## 1.1.3 — 2026-07-28

- Corregido: claves duplicadas en `x-for` de la comparación de versiones
  (`presupuesto_detalle.php`). Se usaban `cap.nombre` y `pp.descripcion` como
  `:key` —que se repiten con facilidad entre dos versiones del mismo
  presupuesto— y `lado && lado.id`, que produce la MISMA clave dos veces si
  ambos lados son nulos. Alpine lanzaba «duplicate key» y errores de
  renderizado. Ahora las tres listas van indexadas, que sí es único.

## 1.1.2 — 2026-07-28

- Corregido: el borrado de categoría del Catálogo refrescaba desde
  `window.location.href` (URL de admin.php en producción), inyectando la página
  entera dentro de `#main-content` y duplicando ids. Ahora recarga el fragmento
  por `router.php`.

## 1.1.1 — 2026-07-27

### Corregido — botones muertos por selector de raíz Alpine ambiguo

- **"Generar presupuesto" (Plantillas) no hacía nada.** Causa raíz: el JS de las vistas
  localizaba el componente Alpine con
  `document.querySelector('[data-module-root="gob_presupuestos"]')`, pero el mount de
  sidebar (`mounts/sidebar_link.php`) lleva ese MISMO atributo y se pinta **antes** que
  `#main-content`. El selector devolvía el `<a>` del sidebar, `Alpine.$data()` no
  entregaba el estado de la vista y `genOpen = true` no llegaba nunca al modal → clic
  sin efecto y sin error visible. Se añade el filtro `[x-data]` al selector en las
  cinco vistas afectadas (`plantillas`, `presupuestos`, `catalogo`, `banco_precios`,
  `presupuesto_detalle`), que descarta el enlace del sidebar. Se conserva
  `data-module-root` en el mount porque lo necesita la intercepción de navegación de
  `gob_base/includes/ui.php`. Mismo fallo latente en: histórico del banco de precios,
  comparar del catálogo, preview de envío del listado, y comparar/simular/verificar
  desviaciones del detalle — todos corregidos.
- **Editar partida (detalle) no abría el modal**: el `onclick` llamaba a
  `goPreDet.openPartidaEdit()`, método que solo existía dentro del componente Alpine y
  no en el objeto `window.goPreDet`. Se añaden los delegadores `openPartidaEdit` y
  `openPartida`.
- **PDF / preview de envío desde el detalle servían HTML en vez del PDF**: `gobp_pre_pdf`
  estaba declarada en el manifest solo bajo la view `gobp_presupuestos`, pero el detalle
  la invocaba con `view=gobp_presupuesto_detalle`; el core no despachaba la acción y
  re-renderizaba la vista. Se declara `gobp_pre_pdf_det` (mismo fichero, view del
  detalle, `methods: GET/POST`) siguiendo la convención `_det` ya usada por
  duplicar/enviar/aprobar, y se actualizan las dos llamadas.
- Verificado en harness SQLite: `gobp_plt_generar` con plantilla de 4 partidas crea el
  presupuesto en borrador con 3 capítulos + 4 partidas, copia GG/BI/Indirectos, recalcula
  PEM/PEC, audita y devuelve `HX-Redirect: admin.php?view=gobp_presupuesto_detalle&id=N&saved=1`
  vía `gob_admin_url()`. Rutas de error (sin cliente / plantilla inexistente) no dejan
  registros huérfanos.

## 1.1.0 — 2026-07-27

- **Presupuestos IA**: botón "Verificar desviaciones" (bajo demanda) que compara cada
  partida contra el Banco de precios y lista las que superan el umbral configurable
  (`gob_umbral_desviacion_partidas`, o el genérico `gob_umbral_desviacion` de Control
  financiero) — `gobp_pre_verificar_desviaciones.php` + `gobp_precio_banco()`/
  `gobp_umbral_desviacion_partidas()` en lib.php.
- **Comparar versiones lado a lado**: nuevo panel en el detalle sobre el versionado ya
  existente (parent_id/version) — `gobp_pre_ver_comparar.php` (JSON de capítulos/
  partidas/PEM/PEC de dos versiones) + modal de dos columnas.
- **Flujo de aprobación interna**: nuevo estado `pendiente_aprobacion` entre
  `borrador` y `enviado` (activable con el ajuste `gobp_flujo_aprobacion`, activo por
  defecto). "Enviar" pasa a "Solicitar aprobación" cuando el flujo está activo;
  `gobp_pre_aprobar.php` (permiso `gobp_presupuestos.aprobar`) mueve a `enviado` y dej
  a registrado quién aprobó (`aprobado_por`/`aprobado_at` + `gob_audit`).
- **Preview del PDF antes de enviar**: modal con iframe sobre `gobp_pre_pdf.php`
  (marca real de empresa) con botón "Confirmar envío" dentro del modal, en el listado
  y en el detalle.
- **Banco de precios**: histórico de evolución de precio — tabla nueva
  `gob_banco_precios_historico` (item_id, precio_anterior, precio_nuevo, fecha,
  origen), registrada automáticamente en `gobp_banco_save.php` y `gobp_banco_import.php`
  cuando el precio cambia de verdad; vista con tabla + sparkline SVG inline
  (`gobp_banco_historico.php`, sin dependencia externa de gráficos).
- **Catálogo de precios**: botón "Comparar" por partida (bajo demanda) que muestra
  precio propio, precio del Banco de precios y, si `gob_compras` está activo, la
  mejor tarifa de proveedor — solo lectura cruzada (`gobp_cat_comparar.php`).
  Selección múltiple (`gob-row-check`/`gob-bulk-bar`) + edición masiva de precio
  (% o fijo) vía `gobp_cat_bulk.php` (permiso nuevo `gobp_catalogo.bulk`).
- **Plantillas**: botón "Generar presupuesto desde esta plantilla" — modal para
  elegir cliente y `gobp_plt_generar.php` crea el presupuesto completo (capítulos/
  partidas consolidadas en vivo + gg_pct/bi_pct/indirectos_pct copiados) con
  HX-Redirect al detalle nuevo.
- Documentado (sin cambios de código): los presupuestos ya copian los coeficientes
  de la plantilla en el momento de crearse (columnas propias en `gob_presupuestos`,
  no una referencia en vivo a `gob_plantillas`) — editar una plantilla después nunca
  altera presupuestos ya generados. La importación CSV de Banco de precios y de
  Catálogo (tarea nº 5 del encargo) ya existía desde 1.0.0.
- Columnas nuevas `aprobado_por`/`aprobado_at` en `gob_presupuestos` (idempotentes vía
  `gobp_aprobacion_ensure_schema()` para instalaciones ya instaladas).

## 1.0.0 — 2026-07-24

- Primera versión: troceo del dominio Presupuestos IA del monolito CORECONS.
- 6 vistas, 35 acciones, 7 tablas propias; motor de precios completo en lib.php.
- gobp_presupuesto_aceptar rediseñado como orquestador con degradación por módulos
  (oportunidad/obra/pedidos condicionados a gob_seguimientos/gob_obras/gob_compras).
- Job de caducidad de presupuestos; mount del portal de cliente.
