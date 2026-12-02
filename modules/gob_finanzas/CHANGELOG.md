# Changelog · gob_finanzas

## Sin cambio de versión — 2026-09-25 · formulario de factura (UIX)

- `views/factura_form.php` adopta labels enlazados, CoreForm/CoreSelect, CoreDatepicker, CoreSelectable, CoreButton y tokens Theme V2; se conservan rutas, names, payload y semántica HTMX.
- El CTA y el formulario solo ofrecen guardado cuando el permiso coincide con el dispatcher existente (`gobf_factura_form.editar`). Se documenta la asimetría pendiente: el acceso GET también acepta `crear`, pero el POST no.
- Pruebas focales `facturas_uix_contract_test.php` y `factura_form_uix_contract_test.php`, lint, guards y auditor UIX focal ejecutados; no se tocó manifest/guard/handler.

## Sin cambio de versión — 2026-09-25 · facturación (contratos de UI y permisos visibles)

- `views/facturas.php` compone CorePines Modal para contratos de mantenimiento y justificantes; campos, selectores, botones y carga de archivo usan las primitives del core.
- Los affordances visibles se filtran por los permisos existentes de `gobf_facturas` (`crear`, `editar`, `eliminar`, `exportar`); las acciones y guards del servidor no cambian. La tabla sigue local/HTMX y su deuda de CoreList/Theme V2 queda pendiente.
- `tools/facturas_uix_contract_test.php`, CoreForm guard, pruebas CorePines/CoreFilePond, parser de fragmentos, PHP lint y diff-check pasan. El paquete baja de 345 a 273 avisos UIX, sin rebaseline; la paleta legacy de la vista sigue en seguimiento.




## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 57 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **66** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 51 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **34** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.
- **Sin ficheros de negocio en el paquete:** `storage/ (vacía)` movida a `modules/_legacy_storage/gob_finanzas/` (reversible). El código ya escribía por `app_module_upload_dir('gob_finanzas', …)`; la carpeta era resto de seeds/pruebas.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## 1.2.0 — 2026-07-28

### Tesorería / Conciliación bancaria
- **Aviso permanente** en la cabecera del panel de conciliación: «Función en
  desarrollo: sin conexión bancaria directa, solo importación manual de CSV».
  Es un banner informativo fijo (no un toast): sigue visible mientras se trabaja.
- **Tolerancias de matching configurables**. Antes eran fijas (±0,01 € de importe
  y ±5 días de fecha). Ahora son ajustes de empresa (`gob_settings`:
  `gobf_conc_tol_importe`, `gobf_conc_tol_dias`) editables desde el propio modal
  de conciliación ANTES de lanzar la sugerencia; `gobf_tes_extracto_sugerir` las
  valida (0–1000 € / 0–365 días), las persiste y las reutiliza en el siguiente
  análisis. El resultado indica qué tolerancias se aplicaron.
- Filtros por obra, cliente y proveedor del listado: **ya existían** de la ola
  anterior (cliente/proveedor vía join a `gob_facturas`); verificados, sin cambios.

### Facturación
- **Justificante / factura original adjunta en las facturas RECIBIDAS**, con el
  mismo patrón de documentos VERSIONADOS de `gob_obras` (pestaña «documentos» +
  `gobo_doc_save.php`) que ya usaban las certificaciones: tabla propia
  `gob_factura_documentos`, fichero en `storage/` del módulo y formulario
  multipart. Nuevas acciones `gobf_facdoc_save` (alta y nueva versión),
  `gobf_facdoc_list` (histórico completo, marcando la versión vigente),
  `gobf_facdoc_delete` (borra una versión y su fichero solo si no lo referencia
  otra) y `gobf_facdoc_file` (sirve el fichero adjunto; el nombre siempre sale de
  BD y pasa por `basename()`, no hay path traversal posible). El botón con
  contador aparece solo en la pestaña **Recibidas**.
- **Contratos de mantenimiento: flag `auto_generar` (0/1) por contrato**, activable
  y desactivable desde el modal o con un clic en la columna «Auto» del listado, y
  botón **«Generar todas las pendientes»** que emite el ciclo vencido de todos los
  contratos con el flag activo (`gobf_contrato_generar_pendientes`). El botón
  manual «Generar factura del ciclo» sigue SIEMPRE disponible, con o sin flag.
  **La ejecución sigue siendo BAJO DEMANDA: no se ha inventado ningún cron.** El
  módulo tiene `includes/jobs.php`, pero ningún punto del core invoca
  `gobf_run_daily_jobs()` y no existe scheduler para módulos externos de la suite;
  se ha dejado enganchado `gobf_job_contratos_auto()` consumiendo exactamente la
  misma cola, de modo que el día que el core ejecute los jobs la generación pase a
  ser desatendida sin tocar nada más.
- La emisión del ciclo se ha extraído a `gobf_contrato_emitir_ciclo()` (lib.php),
  compartida por el botón individual, el lote y el job: una sola verdad.
- Corregido: en `gobf_contrato_save`, desmarcar «Contrato activo» no desactivaba
  nada (la ausencia del checkbox conservaba el valor previo). Ahora, cuando llega
  el formulario completo del modal, los checkbox se respetan tal cual.
- Verificada la **hora del PDF de factura**: `pagada_at` se escribe con
  `gob_sql_now()` (hora de PHP, zona `Europe/Madrid`) y el PDF la formatea con
  `gob_datetime_es()`; no hay composición manual de fechas sobre timestamps de BD.
  Comprobado en harness: la hora del PDF coincide al minuto con la del sistema, el
  desfase de ~2 h reportado quedó resuelto con la corrección global de zona
  horaria. (Las facturas marcadas como pagadas ANTES de aquella corrección
  conservan su `pagada_at` en UTC: son datos históricos, no un bug vivo.)

### Certificaciones
- **Histórico visible de la doble aprobación**: nueva columna «Aprobaciones» en el
  listado con quién aprobó y cuándo (n/2 + nombre + fecha-hora), y sección
  «Aprobaciones internas» en el certificado PDF. Helper
  `gobf_cert_aprobaciones_map()` (LEFT JOIN a `users`, degrada a «Usuario #id»).
- **Notificación automática al aprobador pendiente**: al registrar la primera
  aprobación, `gobf_cert_aprobar` avisa con `gob_notify()` a los usuarios que aún
  pueden aprobarla (todos menos los que ya aprobaron, con tope de 20 para no
  inundar buzones). El core no expone de forma consultable qué usuarios tienen el
  permiso `gobf_certificaciones.editar`, así que no se puede acotar más sin
  inventar una tabla de aprobadores.
- `gob_certificacion_aprobaciones.fecha` y `gob_factura_documentos.created_at` se
  insertan con la hora de PHP en vez de dejar el `DEFAULT CURRENT_TIMESTAMP` del
  motor (que en el MySQL de producción es UTC y se veía ~2 h desfasado).
- Corregido: `gobf_cert_pdf` usaba `$pdo` sin tomarlo de `$GLOBALS` — el core
  incluye las acciones en su propio ámbito y la sección «Situación de la obra»
  reventaba con «Undefined variable $pdo».

### Esquema
- Nueva tabla `gob_factura_documentos` y nueva columna
  `gob_contratos_mantenimiento.auto_generar`, en `db/install.sqlite.sql`,
  `db/install.mysql.sql` y en el `gobf_ensure_schema()` idempotente de runtime
  (instalaciones ya desplegadas se actualizan solas).

## 1.1.2 — 2026-07-28

- Corregido: el permiso declarado en el manifest para `gobf_fac_save` bajo
  `gobf_factura_form` no coincidía con el que exige el guard de la acción
  (`gobf_facturas.editar`). Ahora el manifest usa `gobf_factura_form.editar`
  (convención de la guía: `permission` = `<view>.<permiso>`) y el guard acepta
  los permisos de AMBAS vistas, así que la acción despacha tanto desde el
  formulario como desde el listado.

## 1.1.1 — 2026-07-28

- **Corregido (crítico): crear una factura emitida no persistía nada.** El
  formulario postea desde `view=gobf_factura_form`, pero `gobf_fac_save` solo
  estaba declarada en el manifest bajo `view=gobf_facturas`. El core despacha
  por el PAR (vista, acción): al no encontrarlo, NO ejecutaba la acción,
  re-renderizaba el formulario (de ahí que se vaciara), no emitía el
  `HX-Redirect` (de ahí que no navegara) y la factura nunca se creaba —el
  listado seguía a 0. La acción de servidor era correcta y se verificó que
  inserta bien. Añadida la entrada del manifest para `gobf_factura_form`.

## 1.1.0 — 2026-07-27

- **Control financiero**: proyección de flujo de caja a 6 meses (cobros de facturas
  emitidas pendientes + pagos de facturas recibidas pendientes, y pedidos de
  gob_compras aún no facturados si el módulo está instalado — degrada sin él);
  desglose agregado de coste real por categoría (todas las obras del filtro,
  donut); botón "Comprobar desviaciones" bajo demanda (`gobf_fin_desviaciones`)
  con panel resumen de obras fuera de umbral (respeta `sin_datos`).
- **Certificaciones**: documentación justificativa versionada por certificación
  (`gob_certificacion_documentos` + `storage/`, acciones `gobf_certdoc_save`/
  `gobf_certdoc_delete`/`gobf_certdoc_list`, mismo patrón que
  `gob_obras/actions/gobo_doc_save.php`); doble aprobación interna obligatoria
  antes de poder facturar (`gob_certificacion_aprobaciones`, 2 aprobaciones de
  usuarios distintos vía `gobf_cert_aprobar`, estado intermedio `aprobada` en
  `gobf_estados_certificacion()`; `gobf_cert_facturar` ahora exige `aprobada`).
- **Facturación**: botón "Recordatorios de facturas vencidas" bajo demanda
  (`gobf_fac_recordatorios` → `gob_factura_recordatorios`; sin runtime de correo
  disponible documentado en MAIL_AND_COMMUNICATIONS_CONTRACT.md, de momento solo
  registra el envío, canal='registro'); export contable CSV simplificado
  (`gobf_fac_export_contable`: fecha, número, cliente/NIF, base, IVA, total — NO
  es un formato propietario SAGE/A3, es un punto de partida documentado);
  contratos de mantenimiento (`gob_contratos_mantenimiento`) con botón manual
  "Generar factura del ciclo" (`gobf_contrato_generar`, NUNCA automático/cron;
  avanza `proxima_fecha` según periodicidad mensual/trimestral/anual).
- **Tesorería**: filtros de movimientos por obra/cliente/proveedor (cliente y
  proveedor vía join a `gob_facturas`, sin columnas nuevas); conciliación
  bancaria manual asistida — importar extracto CSV (`gobf_tes_extracto_sugerir`,
  sugerencias por importe ±0,01€ y fecha ±5 días, sin IA) y confirmar/revertir
  con `gobf_tes_conciliar` (`gob_tesoreria.conciliado`/`conciliado_ref`).
- Todas las tablas/columnas nuevas se auto-crean idempotentemente en runtime vía
  `gobf_ensure_schema()` (mismo patrón que `gobk_categorias_material_ensure_schema`
  de gob_compras) para instalaciones ya existentes, además de estar en
  `db/install.sqlite.sql` / `db/install.mysql.sql` para instalaciones nuevas.

## 1.0.0 — 2026-07-24

- Primera versión: troceo del dominio Control financiero del monolito CORECONS.
- 5 vistas, 20 acciones, 4 tablas propias (gob_facturas unificada emitidas/recibidas).
- cert_facturar transaccional conservado; reversiones de coste vía contrato de base.
- Jobs de vencimientos y avales; mount de facturas en el portal de cliente del core.
