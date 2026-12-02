# Changelog · gob_clientes360

## Sin cambio de versión — 2026-09-25 · filtros e interacción UIX

- Los dos filtros de clientes adoptan CoreField `choice`; el submit de interacción manual usa CoreButton primario compacto.
- `tools/clientes360_uix_contract_test.js` verifica condiciones y bindings, filtros HTMX, submit/FormData y action/permiso del manifest.
- Audit focal 87 → 76 (estrictos 3 → 0), sin rebaseline ni cambios de rutas/payload.




## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 20 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **6** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 12 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **7** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.

## 1.0.2 — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales salvo lo indicado.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- **Manifiesto: ids de vista sin dígitos.** `gob360_clientes` → `gobcl_clientes` y `gob360_cliente_detalle` → `gobcl_cliente_detalle`. El router del core sanea `view` con `/^[a-z_]+$/` (EXTERNAL_DEV_GUIDE §3.1) y respondía HTTP 400 a las dos vistas; las claves de permiso `gob360_*.*` tampoco recibían fila en `module_group_permissions`. Renombrados manifiesto (vistas, permisos de acciones y del mount), guards de las 5 acciones, enlaces de vistas/sidebar/jobs y el enlace cruzado de `gob_reservas`. Los ids de acción (`gob360_cliente_*`) y los ficheros no cambian. **Tras desplegar: revisar en Configuración > Módulos > Permisos las claves nuevas `gobcl_clientes.*` / `gobcl_cliente_detalle.*` para los grupos no administradores.** Versión 1.0.2.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## 1.0.1 — 2026-07-30

- El manifiesto explicita los métodos HTTP de sus cinco acciones para permitir la validación e instalación por ZIP.

## 1.0.0 — 2026-07-24

- Primera versión: sección Clientes 360° del monolito CORECONS como módulo de la suite NEX Obras.
- Vistas `gob360_clientes` (cartera con KPIs, inactividad y export) y `gob360_cliente_detalle`
  (timeline 360° + pestañas de obras/presupuestos/postventa/facturas con degradación por hermano).
- 5 acciones: `gob360_cliente_save`, `gob360_cliente_delete` (borrado federado con mapa
  tabla→columna_cliente y auditoría del resumen), `gob360_cliente_export` (columnas ajenas solo
  si su tabla existe), `gob360_cliente_interaccion_save` y `gob360_cliente_reactivar`.
- Esquema: `gob_interacciones` (SQLite y MySQL) con índices `idx_gob_inter_*`; uninstall dropea
  solo la tabla propia.
- Job diario `gob360_run_daily_jobs` (sentinela `gob360_last_daily_run`): clientes dormidos
  >180 días, con filtro de historial degradable si faltan `gob_obras`/`gob_presupuestos`.
- Seed de preview idempotente sobre los clientes core de gob_base (`seed.cliente_a/b/c_id`),
  con una clienta dormida para alimentar badge, filtro y job de inactividad.
- Mount de sidebar (order 366), endpoint público `gob360/status` y herramienta de render CLI.
