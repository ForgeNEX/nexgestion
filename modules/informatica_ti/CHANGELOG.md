# Changelog

## 2026-09-25 — Contratos UIX en mantenimiento e intervenciones

- El formulario de intervención adopta `ui_field_classes()` y
  `ui_button_classes()`; cliente, activo y plan usan `CoreSelect` con el motor
  correspondiente al tamaño del catálogo.
- El filtrado dependiente proyecta opciones mediante `CoreSelect.setOptions()`
  desde el catálogo maestro y conserva por separado la relación
  `data-client-id`, ya que CoreSelect normaliza los nodos option.
- Los listeners de medios y sincronización quedan delegados una sola vez en
  `#main-content`; los fragmentos posteriores rehidratan los selects sin
  duplicar handlers. Se mantienen action, names, values, pestaña, formato de
  fecha y contrato HTMX.
- Prueba runtime JSDOM de cambio cliente/activo/plan, `FormData` y swap HTMX;
  pruebas CoreSelect existentes, PHP lint y diff-check pasan. Sin rebaseline.

## 2026-09-20 (3)

### El mismo patron de pestañas en IT Servicios e IT Licencias
- Replica lo hecho en IT Mantenimiento: en `IT Licencias` los tres
  formularios de alta (Nuevo proveedor / Nueva licencia en inventario /
  Vender licencia a cliente) vivian juntos arriba, lejos de sus tres
  tablas respectivas -"Vender licencia a cliente" llegaba a quedar a DOS
  tablas de distancia de "Licencias activas en clientes"-.
- Pasa a tres pestañas (Proveedores / Catálogo / Ventas a cliente), cada
  una con su alta pegada a su tabla. El filtro de cliente, que solo
  afecta a las licencias vendidas -no a proveedores ni catalogo-, se
  queda dentro de la pestaña Ventas en vez de arriba como en
  Mantenimiento, porque aqui NO es compartido por las tres.
- `IT Servicios` pasa a dos pestañas (Servicios / Historial facturado):
  separa el estado editable (con su alta) del log de solo lectura que
  antes colgaba justo debajo en el mismo scroll.
- Misma persistencia de pestaña vía `<input type="hidden" name="tab">`
  atado a Alpine, y mismo criterio de verificacion: render completo
  contra sqlite en memoria, con comprobaciones de que cada alta cae
  ahora dentro de su panel y antes de su tabla, y de que la pestaña
  sobrevive a un POST simulado.

## 2026-09-20 (2)

### IT Mantenimiento deja de ser un solo scroll largo
- La pantalla mezclaba KPIs, filtros, dos formularios de alta y CUATRO
  tablas (Activos, Incidencias, Planes, Intervenciones) en una sola
  columna. El caso mas visible: «Registro rápido de intervención» quedaba
  literalmente al fondo, despues de las otras tres tablas -ya no era
  rapido, habia que bajar toda la pantalla para usarlo-.
- Pasa a cuatro pestañas (Activos / Incidencias / Planes / Intervenciones),
  cada una con SU PROPIO formulario de alta pegado a SU PROPIA tabla. El
  filtro de cliente (el unico campo que afecta a las cuatro consultas) se
  queda visible arriba de las pestañas; los filtros especificos de activos
  (buscar equipo, tipo, estado, companion) se quedan dentro de la pestaña
  Activos, que es la unica a la que afectan.
- De paso se completa un hueco: `create_maintenance_plan.php` existia desde
  el origen del modulo pero ningun formulario lo llamaba -codigo muerto-.
  Ahora la pestaña «Planes» tiene su «Nuevo plan preventivo».
- La pestaña activa viaja en cada envio (`<input type="hidden" name="tab">`
  con el valor de Alpine), igual que se corrigio para `booking_panel.php`
  en el core: sin esto, guardar cualquier alta devolvia siempre a la
  primera pestaña.
- El mini-formulario «Ver detalle de companion» y el filtro de cliente
  dejan de ser navegacion dura a `router.php` (perdian la barra lateral):
  pasan a HTMX contra `#main-content`.
- Verificado igual que el resto del lote: sin tocar la base de datos real,
  render completo (dato + HTML) contra sqlite en memoria, con
  comprobaciones especificas de que «Registro rápido» cae ya DENTRO del
  panel de Intervenciones y de que la pestaña sobrevive a un POST
  simulado.

## 2026-09-20

### Inventario tipo GLPI sobre el activo generico
- `mod_it_assets` gana campos de inventario: fabricante, modelo, etiqueta de
  inventario, IP, MAC, fecha y coste de compra, fin de garantia, responsable
  (`assigned_user_id`) y proveedor de compra (`supplier_id`).
- El tipo de activo pasa de texto libre a un catalogo cerrado y extensible
  (`it_inventory_asset_type_catalog()`): ordenador, dispositivo de red,
  telefono, monitor, impresora, bastidor/rack, servidor, otro.
- `IT Mantenimiento` (alta) y `IT Companion` (ficha funcional) incorporan
  los campos nuevos con selects de responsable/proveedor y datepickers; la
  tabla de equipos gana columna «Responsable» con el proveedor como
  subtitulo.
- Todos los campos y botones tocados pasan a las primitivas del core
  (`ui_field_classes()`, `ui_button_classes()`, `ui_badge_classes()`,
  `data-core-select`, `data-core-datepicker`) en vez de clases de Tailwind
  escritas a mano; la linea base de conformidad de UI del modulo baja de
  202 a 182 desvios.

### IT Proveedores (nuevo)
- Vista y CRUD de proveedores generales (hardware, conectividad, hosting...),
  distintos de `mod_it_license_providers` -que sigue siendo exclusivo de la
  venta de licencias-. Categoria, contacto, telefono, email, web, notas.
- No se borra: se desactiva (`is_active`) para no dejar huerfano el
  `supplier_id` de un activo ya guardado; la fila puede reactivarse.

### IT Software (nuevo)
- Vista y CRUD del software que corre en cada cliente: nombre, fabricante,
  version, categoria, tipo de instalacion, puestos y fecha de expiracion.
- Distinto de `IT Licencias` -que gestiona venta y facturacion-: aqui se
  registra que hay instalado y donde. Enlaza opcionalmente con el activo
  donde vive, con una entrada de `IT Licencias` y con un responsable.

### IT Documentos (nuevo)
- Vista y CRUD del indice de documentacion tecnica: titulo, tipo (manual,
  contrato, factura, configuracion, runbook, datos de red, otro), cliente,
  activo relacionado, responsable, enlace externo y notas.
- El archivo real se adjunta con el selector de medios ya usado por
  activos/incidencias/credenciales (`core_media`, `entity_type = 'it_document'`).

### Contratos y verificacion
- Nueve acciones nuevas (`create/update/toggle_supplier`,
  `create/update/delete_software`, `create/update/delete_document`), todas
  registradas en `manifest.json` con permiso propio por vista
  (`it_proveedores.*`, `it_software.*`, `it_documentos.*`), sembrado por
  migracion a partir de `it_servicios.*` para que ningun grupo existente
  se quede sin acceso al añadir el modulo.
- Cuatro migraciones nuevas (mysql + sqlite): campos de `mod_it_assets`,
  `mod_it_suppliers`, `mod_it_client_software`, `mod_it_documents`.
  `db/install.sql` no se toca -mismo patron que las tablas companion-: las
  instalaciones nuevas y las existentes reciben el esquema por el mismo
  camino de migraciones.
- Verificado end-to-end contra sqlite en memoria -esquema real, las tres
  vistas nuevas y las dos extendidas renderizadas de verdad, las doce
  acciones ejecutadas con casos positivos y negativos (email invalido,
  activo de otro cliente, responsable inexistente...)-, sin conectar con la
  base de datos real del proyecto.

## 2026-08-04

### Companion Windows
- Se añade API companion modular para `informatica_ti`.
- Se añade pairing de un solo uso generado desde activos técnicos.
- El agente adaptado usa `settings.ini` solo para el enrolamiento y protege el token con DPAPI.
- Se añaden tablas de dispositivos, pairings, inventario, snapshots y eventos.
- Se añade detalle operativo por activo con inventario, snapshots y eventos.
- Se añade revocación y rotación de tokens desde el CRM.
- Se añaden alertas persistentes y limpieza de históricos desde el ciclo modular.
- Se añaden filtros de histórico y conversión manual de alertas en incidencias vinculadas.
- Se añade conversión manual de alertas en tareas y exportación CSV del histórico del companion.
- Se endurece el transporte companion con protocolo versionado, rate limit por dispositivo y sin CORS abierto.
- IT Mantenimiento incorpora gestión global filtrable de equipos y muestra los datos técnicos recibidos del agente.
- La ficha del equipo permite edición controlada, sincronización técnica manual y reasignación segura sin romper vínculos companion.

## 2026-05-07

### Servicios recurrentes
- `IT Servicios` pasa a operar como vista global de servicios recurrentes por cliente.
- Se anaden recurrencia, fechas operativas y `mod_it_service_billing_history`.
- El panel TI del cliente muestra servicios activos, proxima facturacion e historial facturado.

### Mantenimiento
- `IT Mantenimiento` deja de ser placeholder y cubre activos, planes preventivos, intervenciones e incidencias.
- Se anaden tablas `mod_it_assets`, `mod_it_maintenance_plans`, `mod_it_maintenance_logs` y `mod_it_incidents`.
- El panel TI del cliente incorpora proximos mantenimientos e incidencias abiertas.

### Licencias
- `IT Licencias` se vuelve operativa para inventario, proveedores y venta a cliente.
- Se anaden `mod_it_license_providers`, `mod_it_license_catalog` y `mod_it_client_licenses`.
- El panel TI del cliente gana visibilidad de licencias activas y vencimientos.

### Dashboard core
- Se retira la vista propia `it_dashboard`.
- El modulo pasa a usar widgets en `dashboard.widgets`:
  - `it_dashboard_kpis`
  - `it_dashboard_shortcuts`

## Base previa
- El modulo ya aportaba `IT Servicios` e `IT Credenciales` sobre la ficha core del cliente.
- La arquitectura mantiene el principio de no duplicar la entidad cliente fuera del CRM.
