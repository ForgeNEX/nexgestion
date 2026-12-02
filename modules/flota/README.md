# FLOTA · Compraventa de vehículos (concesionario)

Módulo NEXGESTION `flota` v1.1.0. Controla la entrada y salida de cada vehículo
del inventario (alta, ciclo de vida, ubicación física, documentación y fotos) y
permite vincular cada vehículo a un cliente del CRM cuando se reserva o vende,
con importe de señal/reserva y precio final negociado.

## Vistas

| Vista | Fichero | Qué hace |
|---|---|---|
| `flota_panel` | views/panel.php | Inventario con vista dual tabla ⇄ tarjetas, KPIs clicables, búsqueda en tiempo real (matrícula/marca/modelo/cliente), filtros (estado, marca, fechas, precio), orden por columna, paginación 25, días en stock, export e import |
| `flota_vehiculo` | views/vehiculo.php | Ficha completa: técnica, precios (compra solo-admin), ubicación editable inline, **situación legal y administrativa**, **equipamiento y llaves**, **estado físico y mecánico**, galería con lightbox, documentos, panel reserva/venta, adquisición (con enlace «Ver la captación de origen») e historial de cambios |
| `flota_vehiculo_form` | views/vehiculo_form.php | Alta/edición con 8 secciones colapsables (identificación, estado y ubicación, precios, adquisición, situación legal, equipamiento, estado físico y notas), tabindex + Enter→siguiente, validación de matrícula en vivo (verde/rojo) |
| `flota_importar` | views/importar.php | Importación CSV en 3 pasos con plantilla descargable y validación de duplicados |
| `flota_config` | views/config.php | Estados del ciclo de vida configurables (nombre+color+orden), fuentes de adquisición y datos de empresa para PDF |

## Reglas de negocio clave

- **Soft delete**: un vehículo nunca se borra de la BD (`deleted_at`); los
  listados filtran `deleted_at IS NULL` y el histórico se conserva.
- **Ciclo de vida**: 6 estados de sistema (En tránsito → En preparación →
  Disponible → Reservado → Vendido → De baja, claves inmutables) + estados
  personalizados desde Configuración (nombre + color de chip). Eliminar un
  estado con vehículos exige reasignación a un estado destino.
- **Operaciones (Sección 5)**: vincular con tipo *Reserva* exige señal (>0) y
  cambia el vehículo a Reservado automáticamente; tipo *Venta* exige precio
  final (>0, puede diferir del precio de lista) y lo cambia a Vendido con
  `fecha_venta`. Convertir una reserva crea una operación de venta NUEVA
  (la reserva queda `convertida`); cancelar devuelve el vehículo a Disponible.
  El histórico de vínculos nunca se sobrescribe.
- **Historial (`fl_historial`)**: todo cambio relevante (estado, precios,
  cliente, campos, fotos, documentos, operaciones) queda registrado con
  usuario y fecha, visible en la ficha.
- **Días en stock**: desde `fecha_alta` hasta hoy (o hasta `fecha_venta`).
- **Fuente de adquisición (Sección 6)**: lista viva `fl_fuentes` — el texto
  nuevo se guarda para futuras selecciones (`fl_fuente_touch`).
- **Compatibilidad con Captación de vehículos**: `fl_vehiculos` replica 1:1 las
  columnas de `cv_captaciones` para situación legal, equipamiento y estado
  físico, y los desplegables comparten CLAVES (`combustible`, `cambio`,
  `etiqueta_dgt`, `uso_anterior`, `num_llaves`, `rueda_repuesto`,
  `estado_general`, `estado_pintura`, `estado_neumaticos` — catálogos
  `fl_etiquetas_dgt()`, `fl_usos_anteriores()`, `fl_num_llaves()`,
  `fl_ruedas_repuesto()`, `fl_estados_generales()`, `fl_estados_pintura()`,
  `fl_estados_neumaticos()`). Así «Pasar a inventario» copia cada dato a su
  columna (nada se acumula ya como texto en `notas`) y `captacion_id` guarda el
  enlace inverso a la captación de origen. La definición común de esos campos
  vive en `fl_campos_captacion()`: la usan el formulario, el guardado y el
  historial.

## Acciones (27, contrato Accion/Entrada/Salida/Efecto/Permiso)

- `vehiculo_save` — POST ficha completa → valida (matrícula única, precio>0…);
  errores `{errors, old}` / éxito HX-Location a la ficha (dentro del shell;
  HX-Redirect provocaba navegación completa y el core desviaba al Dashboard).
  `flota_vehiculo_form.crear`.
- `matricula_check` — GET matricula,id → `{libre:bool}` (validación en vivo). `.ver`.
- `vehiculo_delete` (soft) / `vehiculo_estado` (cambio rápido con regla de
  `fecha_venta`) / `vehiculo_ubicacion` — POST id,… → `{ok,msg}` + historial.
- `vehiculo_export` — POST format csv|xls|pdf + period all|month|year|range +
  filtros del panel → emite el fichero. `flota_panel.ver`.
- `import_template` (CSV plantilla) / `import_preview` (valida filas, duplicados
  BD+fichero) / `import_commit` (inserta revalidando). `flota_importar.crear`.
- `foto_upload` (múltiple) / `foto_delete` / `foto_principal` / `foto_orden` /
  `foto_ver` (GET stream) — galería; primera foto → principal. `flota_vehiculo.editar`.
- `doc_upload` / `doc_delete` / `doc_descargar` (GET attachment) — tipos:
  ficha técnica, permiso de circulación, ITV, factura de compra, tasación, otro.
- `operacion_save` / `operacion_convertir` / `operacion_cancelar` — ciclo
  reserva/venta descrito arriba (transaccional). `flota_vehiculo.editar`.
- `cliente_buscar` (GET autocompletar sobre `clients` del core) /
  `cliente_crear` (alta rápida nombre/teléfono/email). Consume `crm_core.clients`.
- `estado_save` / `estado_delete` / `fuente_save` / `fuente_delete` /
  `config_save` — configuración. `flota_config.gestionar`.

## Capacidades del core consumidas

- `crm_core.clients` — los clientes de reservas/ventas y el origen de
  adquisición son filas de la tabla core `clients`.
- `crm_core.ai.context` — hook `ai.context.customer`
  (`hooks/ai_customer_context.php`): aporta al asistente IA las reservas,
  compras y entregas como parte de pago del cliente, en texto plano.
- `crm_core.notifications` — `fl_notify()` (best-effort, silencioso si no hay tabla).

## Mounts

`sidebar.main` (enlace), `dashboard.widgets` (KPIs de stock), 
`client.profile.panels` (vehículos del cliente, modo portal solo lectura),
`admin.settings.modules` (botón a configuración).

## Público

`public/status.php` (alias `flota/status`): JSON agregado no sensible
(versión, vistas/acciones, tablas instaladas con recuento portable
information_schema/sqlite_master, contadores).

## Almacenamiento

Fotos en `storage/fotos/` (propio del módulo). Documentos en la mediateca del
core: `uploads/media/flota_vehiculo/<vehiculo_id>/` (README_MEDIOS.md §4),
indexados en `core_media` (best-effort, `media_id` en `fl_documentos`) vía
`fl_save_documento_upload()`. Nombres con hash, extensiones whitelisted,
límites 10/20 MB. Se sirven SIEMPRE vía las acciones `foto_ver`/`doc_descargar`
(validación de path con `fl_storage_path`/`fl_documento_path` — este último
resuelve también documentos legado ya subidos en `storage/docs/` antes de
migrar a Medios), nunca por ruta directa.

## Esquema (8 tablas `fl_*`)

`fl_vehiculos`, `fl_estados` (maestro sembrado en el install), `fl_fuentes`
(maestro + lista viva), `fl_fotos`, `fl_documentos`, `fl_operaciones`,
`fl_historial`, `fl_settings` (+ `fl_import_batches` para la idempotencia del
import). Install idempotente MySQL y SQLite; datos maestros con
INSERT IGNORE / OR IGNORE.

### Migraciones

En instalaciones ya existentes el install NO se vuelve a ejecutar: los cambios
de esquema se aplican con los ficheros `db/migrate-*.sql`.

| Migración | Qué añade |
|---|---|
| `migrate-2026-07-21-comercial.mysql.sql` | comercial asignado y comisión |
| `migrate-2026-07-27-medios.*.sql` | `fl_documentos.media_id` (mediateca del core) |
| `migrate-2026-07-27-settings.*.sql` | tabla `fl_settings` |
| `migrate-2026-07-27-import-batches.*.sql` | tabla `fl_import_batches` |
| **`migrate-2026-07-29-captacion.{mysql,sqlite}.sql`** | **35 columnas nuevas en `fl_vehiculos`** para el volcado 1:1 desde Captación de vehículos: `fecha_matriculacion`, `cilindrada`, `etiqueta_dgt`, `itv_vigente`, `itv_caducidad`, `num_propietarios`, `uso_anterior`, `tiene_cargas`, `cargas_importe`, `cargas_entidad`, `embargos`, `impuesto_al_dia`, `siniestros`, `siniestros_desc`, `num_llaves`, `mando_adicional`, `manuales`, `rueda_repuesto`, `gato_herramientas`, `alfombrillas`, `chaleco_triangulos`, `extras`, `estado_carroceria`, `danos_desc`, `estado_pintura`, `estado_tapiceria`, `estado_neumaticos`, `correa_cambiada`, `correa_km`, `testigos`, `testigos_desc`, `arranca_ok`, `averias`, `obs_mecanicas` y el enlace inverso `captacion_id` (+ índice `idx_fl_veh_captacion`) |

## Portabilidad SQLite/MySQL

Todo SQL de fechas/concatenación usa los helpers `fl_sql_*` de
`includes/helpers.php`; los timestamps los pone PHP. Smoke test antes de
cerrar cambios: `grep -rnE "datetime\('now'\)|date\('now'|strftime\(|julianday\(" --include='*.php' flota | grep -v includes/helpers.php`
debe salir vacío.

## Desarrollo

`BUILD_SPEC.md` es el contrato de generación (convenciones, reglas de negocio
y verificación). Preview standalone: `/workspace/router.php?view=flota_panel`
(seed demo en `db/seed.preview.php`, guard por matrícula `1234 LKD`).

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en 11 controles de vistas y en los kits compartidos (migración del 2026-09-11); el resto (83 controles con clase condicional o propia del módulo) es legacy bajo el trinquete de `scripts/module_ui_primitives_baseline.json`: no aumentar.
- Selectores: compatible — `<select>` nativo con clases del shell.
- Overlays y confirmaciones: compatible — modales propios HTMX-safe; sin `window.confirm()`.
- Estados e insignias: adopted con `ui_badge_classes()` por tono semántico (kit compartido).
- Excepciones: arrastrar y soltar, `public/*.php` (documento HTML propio fuera del shell staff).

### Configuración y acceso de solo lectura (2026-09-24)

`views/config.php` usa `ui_field_classes()`, `ui_button_classes()`,
`ui_badge_classes()`, CoreChoice para el checkbox de estado y CoreSelect nativo
para la reasignación. La vista admite `ver` y `gestionar`; en producción resuelve
`flota_config.gestionar` con el gestor/grupo del router y, en modo `ver`, presenta
los estados, fuentes y datos de empresa sin controles mutables. El modo preview
standalone conserva su fallback histórico.

Los cinco endpoints, métodos POST, nombres de campos y payloads se mantienen.
Los colores elegibles de estado continúan como dato de dominio: los chips usan
`fl_color_classes()` y no se fuerzan a los tonos semánticos de insignia.
`tools/config_uix_contract_test.php` comprueba el render SQLite en ambos modos,
la visibilidad, las primitivas y los contratos de acciones.

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- Hooks IA (`hooks/ai_customer_context.php`): el callable acepta además `$collector` y registra el bloque con `addBlock()` cuando el core lo pasa; conserva el retorno de texto plano.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **Piel: kit compartido migrado a las primitivas del core.** `includes/ui.php` (`fl_btn`, `fl_input_cls`, `fl_label`) ahora delega en `ui_button_classes()`, `ui_field_classes()` y `ui_field_label_classes()`. El fichero lleva un bloque de *shims* (`if (!function_exists('ui_button_classes'))`) que solo se ejecuta fuera del core (harness de preview) y reproduce la piel anterior; en producción gana la primitiva real.
- **Sin ficheros de negocio en el paquete:** `storage/fotos y storage/docs` movida a `modules/_legacy_storage/flota/` (reversible). El código ya escribía por `app_module_upload_dir('flota', …)`; la carpeta era resto de seeds/pruebas.
- `db/seed.preview.php` ya no escribe en `storage/` del módulo: usa `app_module_upload_dir()` o un temporal del sistema.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 11 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **83** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Insignias por tono semántico:** `xx_badge()` y `xx_countdown_chip()` del kit traducen el token de color del catálogo (`emerald`, `amber`, `red`, `indigo`…) a `ui_badge_classes('success'|'warning'|'danger'|'info'|'special'|'neutral', 'soft', 'sm')` mediante `xx_badge_tone()`; el punto de estado hereda el color (`bg-current`). Los catálogos no cambian.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php flota`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php flota`.
