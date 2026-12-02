# NEX Obras · Obras y proyectos (`gob_obras`)

Hub de la suite NEX Obras: obras con baseline y desviación financiera, cronograma con hitos,
tareas, subcontratas con hitos de pago, documentos, incidencias de obra y el **libro mayor de
coste real `gob_costes`** — la tabla que reciben los `gob_coste_add()` de RRHH (fichajes/partes),
Compras (pedidos/facturas de proveedor) y las propias subcontratas, con idempotencia por
`(origen, origen_id)`.

- Vistas: `gobo_proyectos` (listado), `gobo_proyecto_form`, `gobo_proyecto_detalle` (panel con
  tabs de cronograma/costes/incidencias/subcontratas/documentos/tareas).
- Motor propio (lib.php): `gobo_coste_real_obra`, `gobo_desviacion_obra` (umbral de
  `gob_umbral_desviacion`), `gobo_obra_progreso`. Jobs diarios: desviaciones + progreso.
- Degradación: certificar obra exige `gob_finanzas` (botón oculto + warning server-side);
  proveedores de subcontratas, presupuesto vinculado, pedidos y fichajes se muestran solo si su
  módulo está instalado (`gob_table_exists`).
- `gob_postventa` declara depends_on duro sobre este módulo (comparte `gob_incidencias` por
  `ambito`). Contrato completo de la suite: `../gob_base/BUILD_SPEC.md`.
- **Geolocalización de la obra**: enlace «Ver en mapa» (formulario y ficha), botón «Localizar
  dirección» que geocodifica BAJO DEMANDA contra **Nominatim/OpenStreetMap** (gratuito, sin clave
  API) y mapa embebido de solo lectura (iframe de OSM, sin librerías JS). Política de Nominatim
  respetada en `gobo_geocode()`: `User-Agent` identificativo, 1 petición/segundo y caché en
  `gob_geocache` (dirección consultada + coordenadas). Ajuste `gob_geocoding_enabled` (1 por
  defecto) para desactivar toda llamada saliente; sin red o con error, degrada con aviso y jamás
  inventa coordenadas.
- `provides`: `gob.obras.core` · permisos por vista (`gobo_proyectos.*`, roles en el core).

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: legacy — cabecera propia del módulo; migrar a `views/partials/module_hero.php` en el siguiente lote.
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en los kits compartidos y en `views/proyecto_detalle.php` (migración parcial del 2026-09-25; campos tipados, acciones e insignias pasan por el core). El recuento de 74 controles anotado en 2026-09-11 es histórico, no la cifra actual. El auditor focal actual informa 17 campos, 3 botones y 231 clases de paleta pendientes en otras vistas; no rebaselinear.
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

- **Sin ficheros de negocio en el paquete:** `storage/ (vacía)` movida a `modules/_legacy_storage/gob_obras/` (reversible). El código ya escribía por `app_module_upload_dir('gob_obras', …)`; la carpeta era resto de seeds/pruebas.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 8 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **74** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda: deuda rastreada por `php scripts/audit_module_ui_primitives.php gob_obras`; mantener el resultado sin rebaselinear.

**Migración parcial (2026-09-25) — detalle de obra:**

- `views/proyecto_detalle.php` usa primitivas tipadas de campo, botón e insignia. Los inputs select/check/file pasan por el adaptador local `views/_ui.php`, que delega en `ui_field_classes()` y conserva `gob-invalid` donde aplica. Rutas, permisos, nombres de campos, eventos Alpine y semántica HTMX se mantienen.
- Validación focal: `php tools/view_uix_contract_test.php`, `php -l` de la vista y el adaptador, y `php scripts/audit_module_ui_primitives.php gob_obras`. En esta fecha la vista queda sin hallazgos strict de campo/botón/insignia; la deuda de otras vistas y paleta sigue pendiente.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php gob_obras`.
