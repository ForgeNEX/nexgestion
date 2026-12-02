# NEX Obras · RRHH de obra (`gob_rrhh`)

Módulo RRHH de la suite **NEX Obras** (troceo del monolito `gestion_obras`; el
monolito queda intacto y puede convivir: tablas `gob_*` vs `go_*`, vistas
`gobh_*` vs `obras_*`).

## Qué hace

- **Trabajadores** (`gobh_trabajadores` + ficha `gobh_trabajador_detalle`):
  plantilla con categoría de oficio (catálogo `gob_categorias` de gob_base),
  coste/hora individual, estado, jefes de obra, acciones en bloque y export.
  La ficha reúne horas por obra, ausencias, EPIs y formación PRL.
- **Fichajes** (`gobh_fichajes`): horas por trabajador y obra/partida
  (normal/extra). Al guardar imputa mano de obra al libro de costes de la obra
  vía `gob_coste_add()` de gob_base (horas × coste/hora).
- **Partes diarios** (`gobh_partes`): parte del tajo con estado
  pendiente/validado; `gobh_parte_sync` es idempotente por `sync_uid` (app de
  campo); validar genera el fichaje y su coste.
- **Coste/hora real** (`gobh_costes_mo`): convenio vs coste real por categoría
  (media ponderada por horas de los fichajes de 90 días,
  `gobh_recalcular_coste_hora`), ajuste manual auditado. Escribe
  `gob_categorias` (contrato con base: `gob_coste_hora()` es la fuente de mano
  de obra del motor de presupuestos).
- **Ausencias** (`gobh_ausencias`): vacaciones/baja/permiso con calendario
  laboral mensual.
- **EPIs y PRL** (`gobh_prl`): formaciones con caducidad (alerta ≤30 días) y
  entregas de EPIs.
- **Jobs diarios** (`includes/jobs.php`, runner `gobh_run_daily_jobs`,
  sentinela `gobh_last_daily_run`): caducidad/avisos PRL y recálculo del
  coste/hora real.

## Tablas propias (uninstall solo borra estas 6)

`gob_trabajadores`, `gob_fichajes`, `gob_partes`, `gob_ausencias`, `gob_prl`,
`gob_epis`. **No** son suyas: `gob_categorias` (gob_base) ni `gob_costes`
(gob_obras).

## Integración con el módulo Obras (degradación)

`gob_obras`/`gob_costes` pertenecen al módulo **gob_obras** (sugerido, no
requerido). Sin él:

- Los selects de obra (`gob_obras_options()`) quedan vacíos y muestran
  «— sin obra —»; fichajes y partes se guardan con `obra_id = NULL` (la obra es
  opcional, a diferencia del monolito).
- `gob_coste_add()` devuelve `false` sin error: la acción NO falla y el flash
  añade «(coste no imputado: módulo Obras no instalado)» como aviso suave.
- Las reversiones usan `gob_coste_delete_origen($pdo, 'fichaje', $id)` de base
  (no-op silencioso sin gob_costes).
- Los exports resuelven el nombre de obra con `gob_obra_label()` (degrada a '').
- Los joins a `gob_obras` de las vistas son condicionales
  (`gob_table_exists`).

## Dependencias

`depends_on: ["crm_core", "gob_base"]` — toda la lib compartida
(portabilidad SQL `gob_sql_*`, UI, export, permisos, probes y contratos
cross-módulo) viene de `../gob_base/lib.php`.

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: legacy — cabecera propia del módulo; migrar a `views/partials/module_hero.php` en el siguiente lote.
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): la auditoría estricta del 2026-09-23 no detecta campos ni botones manuales en el módulo. Esta pasada corrigió 18 campos y 9 botones; incluye controles dinámicos de la guía, que ahora interpolan clases oficiales. El baseline se conserva intacto. Quedan 4 insignias y 266 detecciones de paleta, clasificadas por el auditor común; no se regraban como deuda aceptada ni se migran sin distinguir datos semánticos/configurables de piel estructural.
- Selectores: compatible — `<select>` nativo con clases del shell.
- Overlays y confirmaciones: compatible — modales propios HTMX-safe; sin `window.confirm()`.
- Estados e insignias: adopted con `ui_badge_classes()` por tono semántico (kit compartido).
- Excepciones: gráficas (ECharts vía `CRMECharts`), `public/*.php` (documento HTML propio fuera del shell staff).

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **Sin ficheros de negocio en el paquete:** `storage/ (vacía)` movida a `modules/_legacy_storage/gob_rrhh/` (reversible). El código ya escribía por `app_module_upload_dir('gob_rrhh', …)`; la carpeta era resto de seeds/pruebas.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 108 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). En septiembre de 2026 la auditoría estricta posterior normalizó los controles detectados restantes; ver el resultado vigente en «Adopción UIX» y el changelog.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php gob_rrhh`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php gob_rrhh`.
