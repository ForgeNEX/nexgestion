# NEX Obras · Clientes 360° (`gob_clientes360`)

Módulo de la **suite NEX Obras** (troceo por secciones del CRM de construcción CORECONS en
módulos externos independientes pero interrelacionados). Es la ficha e historial unificado del
cliente sobre la tabla core `clients`, y el módulo **más transversal en lecturas** de la suite.

- **Clientes 360°** (`gobcl_clientes` (antes `gob360_clientes`)): cartera con búsqueda en vivo, KPIs, badge de
  inactividad (>180 días sin interacción) con campaña de reactivación, alta/edición en modal,
  borrado protegido y export CSV/XLS/PDF.
- **Historial 360°** (`gobcl_cliente_detalle` (antes `gob360_cliente_detalle`)): cabecera con contacto + alerta de inactividad,
  timeline unificado de interacciones (llamadas, emails, visitas, whatsapp, reuniones, notas,
  tareas, campañas) con alta manual, y pestañas de obras, presupuestos, incidencias postventa
  y facturas del cliente **solo si el módulo hermano está instalado**.
- **Job diario** (`gob360_run_daily_jobs`, sentinela `gob360_last_daily_run`): detección de
  clientes dormidos con aviso de reactivación (máx. 3/día).

## Tabla propia

`gob_interacciones` — timeline 360° (también la usan los leads de `gob_seguimientos` vía
`entity_type='lead'`). El uninstall dropea **solo** esta tabla.

## Interoperación y degradación

Requiere `crm_core` y `gob_base` (lib compartida). Todo dato ajeno se lee con
`gob_table_exists` + try/catch y su bloque entero se oculta si falta el hermano:

- `gob_obras` / `gob_presupuestos` / `gob_incidencias` / `gob_facturas`: columnas, KPIs,
  filtros y pestañas de la ficha; columnas del export; filtro de "historial" del job diario.
- `gob360_cliente_delete` hace **borrado federado**: bucle sobre un mapa estático
  tabla→columna_cliente de la suite (`gob_interacciones` y `gob_preventas` se borran,
  `gob_leads`/`gob_oportunidades` se desvinculan) con DELETE solo si la tabla existe;
  conserva el bloqueo del monolito (no borrar con obras/presupuestos/facturas asociados si
  su tabla existe) y audita el resumen por tabla en `gob_auditoria`.
- Enlaces a vistas de otros módulos (`gobp_presupuesto_detalle`) protegidos con
  `gob_module_active('gob_presupuestos')`.

## Origen

Deriva de `gestion_obras` (vistas `clientes.php`/`cliente_detalle.php`, acciones `cliente_*`,
job `go_job_clientes_inactivos`, seed de interacciones) renombrado `go_`→`gob_`,
`obras_clientes*`→`gob360_*`, `cliente_*`→`gob360_cliente_*`. El monolito queda intacto y
puede convivir en la misma instalación.

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: legacy — cabecera propia del módulo; migrar a `views/partials/module_hero.php` en el siguiente lote.
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en 20 controles de vistas/kits compartidos (2026-09-11), más dos filtros y el submit de interacción (2026-09-25). El audit focal no detecta desvíos estrictos de campo, botón, insignia o estado seleccionado; quedan 76 avisos de paleta, sin rebaseline ni aumentos.
- Selectores: compatible — `<select>` nativo con clases del shell.
- Overlays y confirmaciones: compatible — modales propios HTMX-safe; sin `window.confirm()`.
- Estados e insignias: adopted con `ui_badge_classes()` por tono semántico (kit compartido).
- Excepciones: `public/*.php` (documento HTML propio fuera del shell staff).

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- **Manifiesto: ids de vista sin dígitos.** `gobcl_clientes` (antes `gob360_clientes`) → `gobcl_clientes` y `gobcl_cliente_detalle` (antes `gob360_cliente_detalle`) → `gobcl_cliente_detalle`. El router del core sanea `view` con `/^[a-z_]+$/` (EXTERNAL_DEV_GUIDE §3.1) y respondía HTTP 400 a las dos vistas; las claves de permiso `gob360_*.*` tampoco recibían fila en `module_group_permissions`. Renombrados manifiesto (vistas, permisos de acciones y del mount), guards de las 5 acciones, enlaces de vistas/sidebar/jobs y el enlace cruzado de `gob_reservas`. Los ids de acción (`gob360_cliente_*`) y los ficheros no cambian. **Tras desplegar: revisar en Configuración > Módulos > Permisos las claves nuevas `gobcl_clientes.*` / `gobcl_cliente_detalle.*` para los grupos no administradores.** Versión 1.0.2.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**



**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 20 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **6** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php gob_clientes360`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php gob_clientes360`.
