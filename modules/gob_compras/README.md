# NEX Obras · Compras y proveedores (`gob_compras`)

Módulo de compras de la suite NEX Obras: proveedores con evaluación (puntualidad/calidad),
materiales y categorías, tarifas por proveedor con historial de precios, comparador, y pedidos
de compra con líneas y máquina de estados (borrador→enviado→recibido→facturado) con
**imputación de coste real** al recibir (`gob_coste_add`, libro mayor de `gob_obras`).

- Vistas: `gobk_proveedores` (+detalle), `gobk_tarifas`, `gobk_comparador`, `gobk_pedidos`
  (+detalle), `gobk_facturas_proveedor`.
- **Facturas de proveedor**: sin tabla propia — operan sobre `gob_facturas`
  (`direccion='recibida'`, módulo Control financiero). Sin `gob_finanzas` instalado la vista
  muestra un empty-state y las acciones degradan con aviso; el pago imputa coste
  (`origen='factura_prov'`) y crea el movimiento de tesorería si Finanzas está.
- Degradación: obra opcional en pedidos (`gob_obras_options` de base), probes en todos los
  accesos a tablas ajenas. Las tarifas/materiales son la fuente del motor de precios de
  `gob_presupuestos`.
- **Comparador de precios** (`gobk_comparador`): ranking por score ponderado (precio/puntualidad/
  calidad) + **gráfico de evolución del precio por proveedor** reutilizando `gob_tarifa_historial`
  (serie escalonada, `data-crm-chart="echarts"`, sin tablas ni librerías nuevas).
- Contrato de la suite: `../gob_base/BUILD_SPEC.md`. `provides`: `gob.compras.core`.

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: legacy — cabecera propia del módulo; migrar a `views/partials/module_hero.php` en el siguiente lote.
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en 92 controles de vistas y en los kits compartidos (migración del 2026-09-11); 8 controles adicionales de `tarifas.php` migrados el 2026-09-25. Quedan 28 controles heredados bajo el trinquete de `scripts/module_ui_primitives_baseline.json`: no aumentar ni rebaselinear.
- Selectores: CoreSelect adopted en `tarifas.php` (nativo para enums, Pines para catálogos extensos); otras vistas conservan el contrato compatible de `<select>` nativo con clases del shell.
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



**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 92 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **36** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php gob_compras`.

## Normalización UIX — tarifas (2026-09-25)

`views/tarifas.php` alinea los campos, checks, botones y CoreSelect con las
primitivas oficiales. Los controles de escritura, borrado, exportación y lote
solo se renderizan con el permiso exacto declarado por la action/guard; lectura
`.ver` conserva filtros, comparación y consulta. No cambian manifest, handlers,
rutas, names, payloads ni semántica HTMX. Prueba focal:
`tools/tarifas_uix_contract_test.php`. El auditor del módulo queda en 278
avisos agregados (313 antes); no se tocó la línea base. Smoke autenticado y
visual pendiente.

Desviación contractual pendiente: el manifiesto ofrece `gobk_tarifas.crear`,
pero la action de guardado (alta y actualización) exige únicamente
`gobk_tarifas.editar`. La UI sigue el permiso ejecutable del handler y no
simula permisos alternativos; corregir la discrepancia requiere separar la
acción o ampliar el contrato global de permisos.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php gob_compras`.
