# NEX Obras · Control financiero (`gob_finanzas`)

Control financiero de la suite NEX Obras: desviaciones por obra, certificaciones (con
facturación en un clic vía `gobf_cert_facturar`: factura + marca de certificación + cobro
previsto en tesorería, en una transacción), facturación **emitida y recibida** (tabla única
`gob_facturas` con columna `direccion`), tesorería y avales.

- Vistas: `gobf_finanzas` (desviaciones), `gobf_certificaciones`, `gobf_facturas`
  (+`gobf_factura_form`), `gobf_tesoreria`.
- La vista de facturas de proveedor vive en `gob_compras` (`gobk_facturas_proveedor`) y opera
  sobre `gob_facturas` de este módulo; al desinstalar Finanzas se pierden también las recibidas.
- Pagos de facturas recibidas imputan coste real (`gob_coste_add`, origen `factura_prov`) y las
  reversiones usan `gob_coste_delete_origen` — con degradación si falta `gob_obras`.
- **Justificantes de facturas recibidas**: documentos versionados en
  `gob_factura_documentos` + fichero en `storage/` (`gobf_facdoc_save`/`_list`/`_delete`/`_file`),
  mismo patrón que los documentos de obra de `gob_obras`. Botón solo en la pestaña *Recibidas*.
- **Certificaciones**: doble aprobación obligatoria con histórico visible (quién y cuándo) en el
  listado y en el certificado PDF; al registrarse la primera aprobación se notifica
  (`gob_notify`) a los aprobadores pendientes.
- **Contratos de mantenimiento**: flag `auto_generar` por contrato + botón «Generar todas las
  pendientes». **No hay cron**: el core no invoca `includes/jobs.php`, así que la ejecución es
  siempre bajo demanda; `gobf_job_contratos_auto()` queda enganchada y consume la misma cola
  (`gobf_contratos_auto_pendientes()`) por si algún día el core ejecuta jobs diarios.
- **Conciliación bancaria**: solo importación manual de CSV (sin conexión bancaria directa, avisado
  en la propia UI). Tolerancias de matching configurables desde el modal y persistidas en
  `gob_settings` (`gobf_conc_tol_importe`, `gobf_conc_tol_dias`).
- Jobs diarios: vencimientos de facturas/tesorería + avisos de avales a 30 días
  (+ ciclos de contratos con `auto_generar`) — hoy sin ejecución programada, ver arriba.
- Contrato de la suite: `../gob_base/BUILD_SPEC.md`. `provides`: `gob.finanzas.core`.

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: legacy — cabecera propia del módulo; migrar a `views/partials/module_hero.php` en el siguiente lote.
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en 57 controles de vistas y en los kits compartidos (migración del 2026-09-11); el resto de controles anotados en `scripts/module_ui_primitives_baseline.json` continúa como deuda legacy bajo su trinquete: no aumentar.
- `views/facturas.php`: CoreForm/CoreButton, CoreSelect y CoreFilePond adopted; acciones de edición, borrado y exportación limitadas por permiso exacto; CTA de alta limitado al permiso que despacha el POST (`gobf_factura_form.editar`); Modal CorePines para contratos y justificantes. Regresión focal: `tools/facturas_uix_contract_test.php`.
- `views/factura_form.php`: CoreForm con labels enlazados, CoreSelect nativo, CoreDatepicker, CoreSelectable y CoreButton adopted. Conserva `action=gobf_fac_save`, names, payload y semántica HTMX; cero hallazgos estrictos del auditor UIX. Contrato focal: `tools/factura_form_uix_contract_test.php`.
- Selectores: adopted en `views/facturas.php` (`data-core-select`, enums nativos no buscables y catálogos buscables); otras vistas mantienen el estado anterior hasta su lote.
- Overlays: CorePines Modal adopted en `views/facturas.php`; el resto de vistas conserva su estado previo. Las confirmaciones financieras siguen delegando en `gobConfirm()`.
- Listas: `facturas.php` conserva su tabla local/HTMX como `legacy`; no se declara CoreList v2. La paleta de colores escrita a mano del listado queda pendiente de normalizar a Theme V2.
- Estados e insignias: adopted con `ui_badge_classes()` por tono semántico (kit compartido).
- Excepciones: gráficas (ECharts vía `CRMECharts`), `public/*.php` (documento HTML propio fuera del shell staff).

**Desviación de permiso detectada (pendiente de corte de manifest/dispatcher):**
`gobf_factura_form` permite abrir la vista con `crear` o `editar`, pero la
acción `gobf_fac_save` bajo esa vista exige `gobf_factura_form.editar`. Por eso
el formulario se bloquea con un mensaje y el CTA solo aparece para el permiso
efectivo del dispatcher; grupos con solo `crear` no pueden guardar. El contrato
oficial admite un único `permission` por acción y el router lo comprueba antes
del handler; resolver el modelo alta/edición requiere ampliar globalmente el
dispatcher, validadores y tests, no solo cambiar el manifest de este módulo.

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **Sin ficheros de negocio en el paquete:** `storage/ (vacía)` movida a `modules/_legacy_storage/gob_finanzas/` (reversible). El código ya escribía por `app_module_upload_dir('gob_finanzas', …)`; la carpeta era resto de seeds/pruebas.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 57 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **66** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php gob_finanzas`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php gob_finanzas`.
