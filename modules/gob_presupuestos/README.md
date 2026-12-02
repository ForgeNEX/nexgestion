# NEX Obras · Presupuestos IA (`gob_presupuestos`)

El módulo potenciado de la suite NEX Obras: motor de presupuestos con **consolidación de
precios reales en vivo** — cascada tarifa de proveedor → catálogo propio → histórico de obras
aceptadas → banco de precios externo → 0 «manual» (nada inventado; `fuente_precio` visible en
cada partida) y mano de obra por coste/hora real de `gob_categorias` (base).

- Vistas: `gobp_presupuestos` (+asistente y detalle con capítulos/partidas), `gobp_banco_precios`,
  `gobp_catalogo`, `gobp_plantillas`.
- **`gobp_presupuesto_aceptar`** (orquestador de la suite): transacción que acepta el
  presupuesto, marca la oportunidad como ganada (si `gob_seguimientos` está), crea la obra con
  baseline PEC (si `gob_obras` está) y genera pedidos borrador agrupados por proveedor (si
  `gob_compras` está). Devuelve `omitido` con los pasos saltados por módulos ausentes.
- Degradación: la cascada de precios salta el paso de tarifas sin `gob_compras`; las
  categorías de material se leen con probe (gestión oculta sin Compras); la desviación en el
  detalle usa la lib de `gob_obras` solo si está instalada.
- Catálogo: **importación masiva CSV** idempotente por código (`gobp_cat_import`; separador
  `;`/`,`/tabulador, cabecera opcional, reporte de creadas/actualizadas/descartadas).
- Detalle: «Verificar desviaciones» permite **aplicar el precio del banco a la partida en un
  clic** (`gobp_pre_aplicar_banco`, recalcula PEM/PEC y audita), **histórico visual de
  versiones** (línea temporal + tabla con el salto de PEM/PEC) y **PDF de la comparativa**
  (`gobp_pre_comparativa_pdf`: versiones + A vs B + presupuestos similares).
- Plantillas: **favoritas** (`gob_plantillas.favorita`, ordenan arriba) y **duplicado** con
  todas sus partidas para crear variantes.
- Catálogo: controles y campos adoptan CoreForm/CoreSelect, sus cuatro diálogos usan
  CorePines y cada acción visible respeta su permiso granular del manifiesto; la gestión
  de categorías se oculta también si `gob_compras` no está activo.
- Job diario de caducidad/avisos de presupuestos. Mount de presupuestos en el portal del core.
- Contrato de la suite: `../gob_base/BUILD_SPEC.md`. `provides`: `gob.presupuestos.core`.

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: legacy — cabecera propia del módulo; migrar a `views/partials/module_hero.php` en el siguiente lote.
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): 68 controles se migraron en 2026-09-11; el formulario principal `presupuesto_form.php` queda ahora sin desvíos estrictos de campos, botones ni selección. El resto sigue sujeto al trinquete de `scripts/module_ui_primitives_baseline.json`.
- Selectores: el cliente usa `CoreSelect` buscable; enums y unidades usan la fuente nativa de `CoreSelect`.
- Overlays y confirmaciones: `presupuesto_detalle.php` adopta siete diálogos CorePines, `plantillas.php` tres, `catalogo.php` cuatro, `presupuestos.php` uno para la vista previa PDF y `banco_precios.php` tres (edición, histórico e importación). Los modales usan `Object.create($data)`, foco, Escape y cierre explícito; el histórico sincroniza su resultado asíncrono con el scope ya portalizado. Las confirmaciones consumen `gobConfirm`. Los dos overlays Alpine de `presupuesto_form.php` aún no siguen Modal CorePines porque portalizar sus nodos separa el estado heredado `calc`/`ia` de su raíz. Migrarlos requiere aplicar y probar este patrón con su propio ciclo; no moverlos directamente a `body`.
- Listado: `presupuestos.php` adopta CoreForm/CoreChoice/CoreSelect/CoreDatepicker; la selección, exportación, edición, envío, aprobación, duplicado y eliminación se muestran conforme a sus permisos de acción. El preview sólo aparece con `enviar` + `exportar`; las consultas, el push URL y HTMX permanecen bajo ownership del módulo.
- Banco: filtros, CRUD e importación usan CoreForm/CoreSelect y controles con nombre accesible/label asociado; alta/edición/importación conservan endpoints y payloads HTMX; `tools/banco_precios_uix_contract_test.php` y `tools/banco_precios_modal_runtime_test.js` protegen contratos y lifecycle CorePines/Alpine.
- Permisos de UI: el catálogo sólo muestra acciones cuyos permisos de `gobp_catalogo.*` estén concedidos; categorías requiere además que `gob_compras` esté activo. El asistente de presupuestos despacha altas por `gobp_pre_create` (`gobp_presupuestos.crear`) y actualizaciones por `gobp_pre_save` (`gobp_presupuestos.editar`); cada wrapper rechaza IDs del otro tipo. Los enlaces comprueban tanto el permiso de acción como el permiso de vista `gobp_presupuesto_form.*`. La escritura común vive en `actions/_pre_save_handler.php`.
- Estados e insignias: adopted con `ui_badge_classes()` por tono semántico (kit compartido).
- Excepciones: `public/*.php` (documento HTML propio fuera del shell staff).

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**



**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 68 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **102** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php gob_presupuestos`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php gob_presupuestos`.
