# NEX Obras · Base y Configuración (`gob_base`)

Módulo **base de la suite NEX Obras** (troceo por secciones del CRM de construcción CORECONS en
módulos externos independientes pero interrelacionados). Aporta:

- **Configuración** (`gobc_config`): datos de empresa, parámetros del motor (GG/BI/indirectos,
  umbral de desviación, IVA, días de alerta) y marca en documentos — 3 pestañas sobre `gob_settings`.
- **Tablas transversales**: `gob_settings`, `gob_numeracion` (numeración PRE/OBR/CERT/FAC/OC/INC),
  `gob_notificaciones`, `gob_auditoria`, `gob_categorias` (oficios del convenio con coste/hora;
  8 oficios sembrados en el install).
- **`lib.php` compartida** de la suite: portabilidad SQLite/MySQL, formato es-ES, settings,
  numeración, notificaciones, auditoría, permisos, probes de degradación
  (`gob_table_exists`/`gob_module_active`), contratos cross-módulo (`gob_coste_add`,
  `gob_obra_label`, `gob_coste_hora`), componentes UI y export/PDF.

## Suite

Módulos hermanos (cada uno instalable por separado; todos declaran `depends_on: gob_base`):
`gob_seguimientos` (pipeline), `gob_reservas` (preventas), `gob_clientes360`,
`gob_presupuestos` (motor IA + catálogo + plantillas + banco de precios), `gob_obras`
(obras, cronograma, incidencias, libro mayor de costes), `gob_finanzas` (certificaciones,
facturas, tesorería, avales), `gob_rrhh`, `gob_compras`, `gob_postventa`, `gob_ia`.

Sin ninguno instalado, este módulo funciona solo (configuración + notificaciones). Con cada
hermano instalado se activan sus KPIs en el widget de dashboard y sus contratos de datos.

- Contrato completo de la suite: **BUILD_SPEC.md** (leerlo antes de tocar código).
- Endpoint público: `gob/status` (estado del módulo + detección de hermanos instalados).
- El monolito `gestion_obras` original queda intacto y puede convivir (prefijos distintos).

## Capacidades

- `provides`: `gob.base.core` · `consumes`: `crm_core.clients`, `crm_core.tasks`.
- Permisos: `gobc_config.ver` / `gobc_config.gestionar` (roles y grupos los gestiona el core).

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en 8 controles de vistas y en los kits compartidos (migración del 2026-09-11); el resto (48 controles con clase condicional o propia del módulo) es legacy bajo el trinquete de `scripts/module_ui_primitives_baseline.json`: no aumentar.
- Navegación de catálogos: `ui_selectable_classes('row')` + `ui_selected_attribute(..., 'current')`; exportación usa `ui_button_classes()`. Contrato focal: `tools/config_catalog_uix_contract_test.php`.
- Selectores: compatible — `<select>` nativo con clases del shell.
- Overlays y confirmaciones: compatible — modales propios HTMX-safe; sin `window.confirm()`.
- Estados e insignias: adopted con `ui_badge_classes()` por tono semántico (kit compartido).
- Excepciones: arrastrar y soltar, `public/*.php` (documento HTML propio fuera del shell staff).

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/portal.php`, `public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- `gob_suite_map()` reconoce el prefijo nuevo `gobcl_` de `gob_clientes360` (se conserva `gob360_` para sus ids de acción).


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **Piel: kit compartido migrado a las primitivas del core.** `includes/ui.php` (`gob_btn`, `gob_submit`, `gob_input_cls`, `gob_label`; lo consume toda la suite gob_*) ahora delega en `ui_button_classes()`, `ui_field_classes()` y `ui_field_label_classes()`. El fichero lleva un bloque de *shims* (`if (!function_exists('ui_button_classes'))`) que solo se ejecuta fuera del core (harness de preview) y reproduce la piel anterior; en producción gana la primitiva real.
- `hooks/dashboard_hook.php` devuelve ahora el callable que exige el core con anclaje `dashboard_widgets` (antes devolvía un array y el core lo ignoraba); si el widget del mount ya está activo no se repite.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 8 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **48** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Insignias por tono semántico:** `xx_badge()` y `xx_countdown_chip()` del kit traducen el token de color del catálogo (`emerald`, `amber`, `red`, `indigo`…) a `ui_badge_classes('success'|'warning'|'danger'|'info'|'special'|'neutral', 'soft', 'sm')` mediante `xx_badge_tone()`; el punto de estado hereda el color (`bg-current`). Los catálogos no cambian.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php gob_base`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php gob_base`.
