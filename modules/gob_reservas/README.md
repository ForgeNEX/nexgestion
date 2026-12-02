# NEX Obras · Reservas y preventas (`gob_reservas`)

Preventas y reservas de la suite **NEX Obras** (troceo del monolito CORECONS
`gestion_obras`): reservas de proyecto/promoción con señal, contrato
preliminar imprimible y ciclo de estados hasta la conversión.

## Qué incluye

- **Vista `gobr_preventas`** — listado con búsqueda en vivo
  (`?partial=table` sobre `#gobr-pv-region`), KPIs (pendientes, confirmadas,
  señales acumuladas, sin contrato), filtros por estado y forma de pago con
  chips, orden y paginación, export CSV/XLS/PDF y modal de alta/edición.
  Las pendientes de más de 14 días se marcan en ámbar (recordatorio). Si
  llega `?nuevo=1&opp=N&cliente=N` (flujo «ganada» del pipeline de
  `gob_seguimientos`) abre el modal prellenado.
- **Acciones** (5):
  - `gobr_preventa_save` — alta/edición con validación (cliente + señal > 0).
  - `gobr_preventa_estado` — ciclo pendiente / confirmada / cancelada.
  - `gobr_preventa_contrato` — contrato preliminar de reserva imprimible
    (`gob_pdf_shell` con la marca `gob_empresa_*` de `gob_settings`); marca
    `contrato_generado=1`. Enlace `target="_blank"` con `hx-boost="false"`.
  - `gobr_preventa_export` — CSV/XLS/PDF con filtros y periodo.
  - `gobr_preventa_delete` — eliminación con confirmación.

## Tabla propia (uninstall dropea SOLO esta)

- `gob_preventas` — reserva: cliente (core `clients`), oportunidad ligada
  (opcional), condiciones, importe de señal, forma de pago, estado, fecha y
  flag de contrato generado.

## Integración con hermanos (degradación garantizada)

- **`gob_seguimientos` (gob_oportunidades)** — columna «Oportunidad» y select
  del modal solo si la tabla existe (`gob_table_exists` + try/catch); sin el
  hermano la vista funciona con «—», la búsqueda no filtra por oportunidad y
  `gobr_preventa_save`/`contrato` guardan/emiten sin vínculo.
- **`gob_clientes360` (gob_interacciones)** — apunte en el timeline del
  cliente al crear/cambiar estado SOLO si la tabla existe; el enlace a la
  ficha 360 se envuelve en `gob_module_active('gob_clientes360')`. Si falta,
  el cambio de estado avisa en el flash de lo omitido.
- **`gob_base`** — lib compartida obligatoria (`depends_on`); formas de pago
  (`gob_formas_pago`), UI, export y marca de empresa vienen de base.

## Verificación local

```bash
php -l gob_reservas/lib.php  # …y el resto de .php
php gob_reservas/tools/render_view.php gobr_preventas
php gob_reservas/tools/render_view.php gobr_preventas est=pendiente q=fachada
```

Estado del módulo: `router.php?public=gobr/status`.

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: legacy — cabecera propia del módulo; migrar a `views/partials/module_hero.php` en el siguiente lote.
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en 0 controles de vistas y en los kits compartidos (migración del 2026-09-11); el resto (1 controles con clase condicional o propia del módulo) es legacy bajo el trinquete de `scripts/module_ui_primitives_baseline.json`: no aumentar.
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
- Enlace cruzado a la ficha 360° actualizado al id nuevo `gobcl_cliente_detalle` (ver `gob_clientes360`).


**Segunda pasada (2026-09-11) — desviaciones corregidas:**



**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 0 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **1** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php gob_reservas`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php gob_reservas`.
