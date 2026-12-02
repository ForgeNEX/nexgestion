# Changelog

## 2026-09-24

### Accesos: UIX y controles de gestión
- `views/accesos.php` adopta `ui_field_classes()` y `ui_button_classes()` para los controles nativos, CoreSelect/CorePines y los contratos CoreListV2 existentes; las insignias TTLock usan la primitiva semántica del core.
- La vista de solo lectura mantiene inventarios y bitácora, pero ya no publica acciones POST ni permite abrir configuración/alta sin `hospitality_ops_accesos.gestionar`, coherente con manifest y guards.
- Se conserva el fallback HTML, las rutas, métodos, nombres de campos, payloads y navegación HTMX. La vista queda sin hallazgos UIX estrictos del auditor.
- Verificado con contratos UIX y render SQLite, lint focal, auditor UIX y `git diff --check`. `functional_contract_test.php` se detiene en una aserción de `.min-h-20{min-height:5rem}` en `assets/css/compiled.css`; ese artefacto y la agenda están fuera de este lote. Smoke autenticado/visual pendiente.

## 2026-08-16

### Segundo piloto CoreList `columns` en Reservas
- Reservas deja de componer localmente las filas y los formularios de sus acciones: declara columnas, enlaces `Ficha`/`Editar` y transiciones operativas mediante CoreList.
- `ListAction::post()` incorpora al core la composición reutilizable de mutaciones por fila con fallback `POST`, campos ocultos y atributos HTMX autorizados por el dominio. Se conservan las mismas actions, confirmaciones, destinos y payloads de generación de acceso, check-in, check-out y cancelación.
- El workspace de alta/edición, calendario auxiliar, ficha slideover, permisos TTLock y sublistado contextual de cobros quedan fuera de este lote. Contratos CoreList, UIX, render SQLite y funcionales verifican la adopción; queda pendiente smoke autenticado visual/HTMX.

### Piloto CoreList `columns` en Habitaciones
- Habitaciones deja de componer filas y celdas `<tr>/<td>` locales: prepara datos de inventario y declara `ListColumn`/`ListAction` para que CoreList construya la tabla completa.
- Editar conserva la misma URL administrativa, navegación HTMX, `HX-Push-Url` y fallback `href`; no cambian consultas, permisos, acciones, payloads ni modales.
- Capacidad usa la jerarquía `meta` y estados/confort reutilizan el renderer de badges del core. La receta `standard` del CoreList fija además grupos de chips y la columna estructural `Acciones`, incluida su cabecera. La validación de render SQLite y los contratos del módulo cubren la adopción; queda pendiente smoke autenticado visual/HTMX.

## 2026-08-13

### Bloqueos operativos y disponibilidad
- Bloqueos incorpora una eliminación protegida y declarada en el manifiesto; solo permite borrar registros del alojamiento activo.
- El modal CorePines de alta/edición deja de reabrirse tras un guardado correcto.
- El feed de reservas y la agenda de Hospedaje proyectan exclusivamente bloqueos programados o activos en rojo, indicando que la habitación no está disponible; cerrar o cancelar libera la proyección.

### Disponibilidad horaria y check-ins retrasados
- Alta y edición de reservas validan el intervalo completo de entrada/salida y vuelven a comprobarlo bajo bloqueo de habitación dentro de la transacción, evitando solapes de fecha u hora entre operaciones concurrentes.
- El cron existente detecta llegadas cuya hora prevista ya ha pasado sin check-in real y emite avisos urgentes idempotentes en `core_notify` y por el correo Core a administración/staff.
- La navegación de `Llegadas y salidas` muestra un contador compacto y accesible de llegadas, salidas y retrasos del día; la vista resalta cada llegada retrasada.

### Hospedaje, agenda operativa y entrada única
- `Operaciones` pasa a ser una agenda de catorce días por habitación: las reservas abren su ficha operativa y los huecos libres abren una nueva reserva con habitación y fechas precompletadas.
- El lanzador, sidebar y ClickUp Show muestran `Hospedaje`. El hero conserva la navegación principal textual; Reservas y Accesos usan sus acciones interiores como iconos con tooltip CorePines. El calendario queda como acción de Reservas.
- Llegadas y salidas incorpora tarjetas de perfil de reserva, tooltip, salto a la ficha completa y descarga PDF sin exponer el PIN protegido.

## 2026-08-12

### Huéspedes CRM de reserva
- Las reservas dejan de aceptar prospectos o un nombre manual como huésped: requieren un huésped principal CRM y permiten añadir acompañantes CRM en la misma superficie SPA.
- El selector principal busca también por DNI/NIE y los acompañantes usan `CoreTagify`; ambos reutilizan el alta contextual completa de Clientes, sin formulario paralelo ni salida de Estancias.
- `res_reservation_guests` conserva la relación principal/acompañantes en instalación y migración MySQL/SQLite. La ocupación compatible de la reserva se deriva de esa lista y se valida contra la capacidad de la habitación.
- La ficha operativa muestra todos los huéspedes CRM. Esto no sustituye HOS-100: los menores siguen requiriendo la futura captura legal de responsable y parentesco.

### UIX operativo alineado con CorePines
- La ficha de reserva se presenta en un slideover de CorePines, sin cortar el listado de Estancias; sus formularios y enlaces mantienen sus fallbacks HTMX/HTML.
- El compositor UIX local normaliza filas CoreList del módulo: acciones visibles al hover/foco en escritorio y persistentes en táctil, con transiciones y foco accesible.
- Los huéspedes vinculados a CRM muestran un tooltip CorePines de contexto junto al enlace de perfil.

### Check-in adelantado y acceso TTLock
- Al marcar check-in, la reserva conserva sus fechas planificadas y registra `actual_checkin_at`.
- Si la hora real es anterior a la prevista, el mismo PIN se reprograma en toda la cadena TTLock desde la hora local en curso hasta la salida prevista. El check-in no se confirma si TTLock rechaza el adelanto.

### Ficha operativa de reserva y entrega TTLock
- `Estancias` incorpora la ficha de cada reserva, enlazada desde el huésped y desde la acción `Ficha`, con enlace al perfil CRM cuando existe cliente o prospecto relacionado.
- El PIN y sus canales de entrega quedan detrás del permiso granular `hospitality_ops_estancias.ver_codigo_acceso`: los administradores lo reciben por la sincronización estándar del manifiesto; los demás grupos necesitan una concesión explícita.
- La ficha revela y copia el PIN vigente, construye instrucciones con las fechas reales y permite copiar el mensaje o abrirlo en `wa.me`; el correo reutiliza exclusivamente la plantilla activa `Acceso listo` y registra la entrega existente.
- El resultado de aprovisionar acceso informa el número real de cerraduras del paquete, sin asumir una cadena fija.

### TTLock · cadena de accesos configurable
- Un paquete de una reserva incluye ahora cualquier número de accesos principales e intermedios activos del alojamiento, más el acceso final de su habitación; todos reciben el mismo PIN y ventana de validez.
- Se elimina la restricción artificial de una única puerta por rol. Sigue siendo obligatoria al menos una cerradura final de habitación para emitir un paquete.
- El inventario CoreListV2 de Cerraduras muestra el tramo y ofrece edición, sincronización, conciliación y eliminación local explícita. La eliminación conserva los paquetes existentes: si hay trazabilidad o credenciales vigentes, el operador debe desactivar o revocar antes.

### HOS-100 · fundación de datos legales en desarrollo
- Se añaden migraciones idempotentes MySQL/SQLite para operador, establecimiento, expediente de estancia, viajeros y menores, partes firmados, snapshots inmutables y auditoría append-only.
- Cliente CRM, reserva operativa, estancia y viajero legal permanecen separados; las claves foráneas impiden borrar silenciosamente una reserva con evidencia relacionada.
- La PII usa el cifrado existente del framework mediante wrappers locales fail-closed: un secreto ausente o un valor en texto plano se rechazan en vez de persistirse.
- El esquema excluye copias de documentos, CVV, PAN/IBAN completos, caducidad de tarjeta y cualquier payload específico de SES.
- La instalación y la migración repetida quedan certificadas sobre SQLite y MySQL/MariaDB real, preservando reservas existentes y sin tocar la base configurada durante la prueba MySQL.
- No se añaden vistas, actions, rutas, permisos, manifiesto, serialización SES ni activación productiva.

### HOS-000 · contrato funcional y legal preparado
- Se revalidaron el Real Decreto 933/2021, la información y FAQ del Ministerio, la Sede de Hospedajes y la nota de la AEPD sobre copias de documentos.
- El README local fija la matriz de datos del supuesto profesional, momentos de captura/comunicación, responsables, retención, restricciones de privacidad y brechas del mini-PMS actual.
- La delegación del usuario cierra las decisiones de producto/ingeniería: alojamiento profesional único, outbox legal independiente, envío asistido y perfiles de mínimo privilegio.
- `HOS-100` queda autorizado solo en desarrollo y excluye datos completos de pago, serialización/envío SES y producción; asesoría/DPO, documentación autenticada, sandbox y prueba oficial siguen como compuertas.
- No se modificaron código, esquema, manifiesto, rutas, permisos ni UI.

### CoreListV2 completo y navegación SPA
- Habitaciones, Bloqueos, Limpieza, Reservas, Cobros, plantillas de Comunicación y los inventarios de Accesos habilitan búsqueda, orden y paginación reales procesados en servidor.
- Los formularios de lista conservan rutas administrativas, actualización HTMX de `#main-content` e historial mediante `HX-Push-Url`, activando la barra de progreso común del CRM sin recarga fuerte.
- Accesos conserva `Resumen`, `Cerraduras` o `Configuración` al buscar, ordenar, paginar o restablecer cada listado.
- Las filas incorporan feedback de hover/foco con tokens del framework; el alta de habitación se presenta como CTA compacto del inventario.
- Se mantienen como excepciones los sublistados contextuales o de historial limitado, sin controles vacíos: enlaces de una reserva, últimas entregas y últimos eventos técnicos.
- No se modificaron rutas, permisos, payloads, persistencia ni reglas de negocio y no fue necesario cambiar el core.

## 2026-08-11

### Barrido funcional de vistas, acciones y navegación
- Todas las acciones referenciadas por las vistas quedan contrastadas contra `manifest.json`; sus archivos, métodos, permisos y guards existen.
- Los controles de navegación HTMX incorporan `href` administrativo y los filtros GET permanecen dentro de `admin.php`, evitando abrir fragmentos sin el shell del CRM.
- Llegadas/salidas y Operaciones ejecutan check-in, check-out y reenvíos mediante aliases de acción en su propia superficie, sin saltar a otra vista tras el submit.
- La UI solo ofrece transiciones de reserva aceptadas por sus acciones: check-in desde confirmada/en curso, check-out desde en curso/check-in y cancelación únicamente en estados cancelables.
- El feed principal y el payload de reserva conservan JSON válido ante errores de autorización; FullCalendar valida estado y `Content-Type`, presenta el fallo y mantiene navegación sin HTMX.
- `tools/functional_contract_test.php` impide acciones no declaradas, formularios POST sin fallback y navegación HTMX sin enlace real.
- El render con MySQL real confirma las diez vistas y todas las consultas operativas; la auditoría de integridad no encuentra relaciones huérfanas entre alojamiento, habitación, reservas, dispositivos, credenciales y paquetes.

## 2026-08-11

### Aprovisionamiento TTLock en MySQL y diagnóstico de gateway
- Se corrige el reintento de paquetes para seleccionar la sentencia idempotente antes de prepararla: SQLite usa `INSERT OR IGNORE` y MySQL/MariaDB usa `INSERT IGNORE`.
- El fallo ya no se produce antes de contactar con TTLock y queda protegido por una regresión que cubre ambos dialectos.
- Los rechazos por cerraduras sin gateway se traducen a una instrucción operativa en español, manteniendo el detalle por cerradura y el PIN local para un reintento idempotente.

## 2026-08-11

### Planificador de reservas y recuperación de errores
- `Estancias` conserva el listado como superficie principal y abre la creación desde el CTA `Nueva reserva`, sin un calendario permanente ocupando la vista.
- El alta y la edición usan un espacio de trabajo de ancho completo, con el formulario a la izquierda y un FullCalendar auxiliar a la derecha; no dependen de un modal flotante.
- El calendario auxiliar, inspirado en `Nuevo evento` del calendario CRM, ofrece semana horaria, cambio a mes y disponibilidad de la habitación elegida.
- Seleccionar, mover o redimensionar el bloque provisional sincroniza entrada, salida y horas del formulario; las reservas y bloqueos existentes permanecen únicamente como referencias no editables.
- El alta se reduce a habitación, entrada/salida, huésped y personas alojadas; el cliente CRM puede crearse y seleccionarse en el mismo proceso, mientras contacto, precio y estado quedan agrupados como datos opcionales.
- Las reservas se proyectan en el calendario con sus horas reales y el feed respeta los rangos dinámicos `start`/`end` solicitados por FullCalendar.
- Alta y edición conservan los datos y reabren el espacio de trabajo dentro del shell del CRM ante fechas inválidas, solapes, bloqueos o errores de persistencia.
- El número de personas se valida contra la capacidad fija de la habitación y alimenta el indicador de ocupación `ocupados/capacidad`.

## 2026-08-11

### Configuración TTLock separada de las pruebas
- `Accesos > Configuración` muestra una tarjeta compacta de API y abre la gestión de credenciales en un modal `CorePines`, sin ocupar la superficie operativa.
- La pantalla separa la configuración persistente de las acciones remotas.
- Se corrige la persistencia silenciosa: el módulo usa su propia tabla `res_module_settings`, creada también para instalaciones existentes, y deja de depender de un `core_settings` que puede no existir.
- Se corrige el adaptador europeo para autenticar y consultar cerraduras mediante `https://euapi.ttlock.com`; `euopen.ttlock.com` queda identificado como portal, no como endpoint API.
- Al editar, Client ID y usuario se recuperan; los secretos permanecen ocultos y muestran estado `Guardado`/`Pendiente` sin exponer su valor.
- `Guardar configuración` ya no autentica ni consulta cerraduras; `Probar conexión` usa exclusivamente los secretos guardados.
- La pantalla acepta la contraseña TTLock normal y calcula el MD5 requerido por la API en servidor, manteniendo hashes MD5 de 32 caracteres para compatibilidad.
- Los secretos no se vuelven a pintar y los tokens se invalidan únicamente cuando cambia una credencial.
- Se añade `test_ttlock_connection` y su prueba contractual focalizada.

## 2026-08-11

### Limpieza visual de la operación
- Se retira el mapa incompleto del perfil de Operaciones; el alojamiento conserva su ficha y sus métricas sin una superficie vacía.
- Nueva estancia muestra únicamente la habitación seleccionable; el alojamiento se deriva automáticamente del tenant y deja de repetirse como campo visual.
- Nueva habitación reduce el contexto a la propiedad actual y concentra el modal en los datos de capacidad y confort.

### Inventario fijo de habitaciones
- El alta y edición de habitaciones se centra en la entidad física: tipo de espacio, código, nombre, capacidad máxima, camas, confort y actividad.
- Se añaden aire acondicionado, TV, calefacción y agua fría/caliente al perfil de la habitación; los huéspedes y fechas continúan en Estancias.
- El listado calcula la ocupación vigente desde reservas activas y muestra el formato `ocupados/capacidad`, manteniendo las habitaciones inactivas visibles sin permitir nuevas reservas.
- Se corrige la actualización para no depender de los selectores retirados de estado y modo de acceso.

### Alojamiento único por tenant
- El bootstrap crea y conserva un alojamiento operativo por defecto cuando el
  tenant todavía no tiene uno.
- Se eliminan los selectores de propiedad de formularios, filtros y listas;
  las acciones derivan el `property_id` interno del alojamiento principal.
- `Operaciones` incorpora el perfil visual del alojamiento, estrellas,
  métricas de habitaciones, edición contextual y mapa Leaflet del core.
- `Habitaciones` deja de duplicar el catálogo de propiedades y queda centrada
  en habitaciones.
- Se añaden columnas de perfil geográfico/categoría y migraciones SQLite/MySQL
  compatibles con instalaciones existentes.

## 2026-08-11

### MVP simple de operación
- La navegación visible queda reducida a `Operaciones`, `Habitaciones`,
  `Estancias` y `Accesos`; las vistas auxiliares conservan sus rutas como
  aliases internos.
- Habitaciones y Estancias incorporan CTAs de navegación en la cabecera para
  llegar a bloqueos, limpieza, llegadas/salidas y calendario sin multiplicar
  accesos del sidebar.
- Accesos se organiza en CTAs `Resumen`, `Cerraduras` y `Configuración`, con
  el CTA activo destacado dentro del hero.
- La interfaz presenta la propiedad principal como alojamiento y las unidades
  como habitaciones; con una sola propiedad se elimina el selector operativo
  innecesario al crear habitaciones.
- Se añade una prueba local controlada del flujo TTLock de tres cerraduras,
  ventana horaria, reintento idempotente, check-in, check-out y revocación.
- Se añade render contractual de las siete vistas con navegación de CTAs,
  estado activo y ausencia de formularios anidados.
- Se prepara un smoke visual aislado con el HTML real y los assets del
  framework; queda condicionado al navegador/dependencias nativas del entorno.
- Se normaliza un espacio inferior de 24px después de cada `ModuleHero` de las
  diez vistas del módulo, alineando el ritmo vertical con Pizarras y Calendario
  sin modificar el componente global.
- Se corrige la sincronización masiva TTLock para que no use un formulario
  HTML anidado dentro de la configuración.
- Las acciones operativas del MVP recuperan `method`/`action` HTML además de
  HTMX, manteniendo funcionamiento cuando el runtime JavaScript no está
  disponible.

## 2026-08-11

### MVP TTLock multi-cerradura y operación visual
- Se añade `res_access_bundles` para representar un acceso de estancia único
  compartido por puerta principal, puerta intermedia y habitación.
- Las reservas confirmadas pueden provisionar automáticamente el mismo PIN en
  las tres cerraduras TTLock, con ventana horaria por propiedad.
- Check-out y cancelación revocan el paquete remoto; los fallos parciales quedan
  visibles y se reintentan mediante `hos_run_scheduled_jobs()`.
- `Accesos` muestra los paquetes mediante `CoreListV2`, con estado, cobertura de
  cerraduras y reintento explícito para usuarios no técnicos.
- Los secretos de conexión TTLock se guardan cifrados y ya no se vuelven a
  pintar en los formularios.
- No se modifica el core ni se introduce un servicio Python paralelo.

## 2026-08-11

### Reservas · cliente contextual y ventana TTLock
- `Nueva reserva` reutiliza el modal comercial completo de Clientes y selecciona el alta resultante en el `CoreSelect` PineUI sin abandonar el espacio de trabajo.
- Se elimina la acción local `quick_create_client`; Hospitality deja de persistir clientes mediante un formulario reducido paralelo.
- La ventana de acceso normaliza los valores `TIME` de MySQL (`HH:MM:SS`) al contrato de minutos (`HH:MM`) antes de provisionar TTLock.

### UIX framework v2 · operaciones base
- `Limpieza` adopta `CoreListV2` para la cola operativa, con filtros `CoreSelect`/`CoreDatepicker` y navegación HTMX preservada.
- `Bloqueos` adopta `CoreListV2`, filtros nativos `CoreSelect` y formularios contextuales `CorePines`.
- `Habitaciones` adopta `CoreListV2` para unidades y propiedades, y `CorePines` para alta/edición contextual.
- Se añade `tools/uix_v2_contract_test.php` para proteger la adopción de primitives y los endpoints funcionales del bloque migrado.
- `Cobros` y `Estancias` incorporan `CoreListV2`; la edición/alta de estancias usa `CorePines` y los links de pago conservan sus formularios y estados.
- `Comunicaciones` adopta `CoreListV2` para plantillas y entregas; las guías y formularios de contenido largo permanecen específicos del dominio.
- `Accesos` adopta `CoreListV2` para dispositivos, credenciales y bitácora, y `CorePines` para alta/edición estándar; TTLock descubrimiento/auditoría conserva su superficie especializada.
- `Dashboard`, `Calendario` y `Llegadas y salidas` declaran `CoreSelect` nativo y superficie `ThemeV2`; FullCalendar y las tarjetas operativas se mantienen como composiciones de dominio.

### Correcciones de navegación y ubicación
- Los formularios contextuales de `Operaciones` abren el modal `CorePines` después de swaps HTMX.
- La dirección del alojamiento usa `CoreAddressAutocomplete` con sugerencias de OpenStreetMap; las coordenadas se guardan como valores internos para `CoreGeoMap`.
- El guard común de acciones pasa el `PDO` requerido al contrato actual de autenticación, evitando errores 500 al ejecutar acciones del módulo.

## 2026-07-05

### CRM y cobros
- `Estancias` enlaza reservas con `clients` y `prospects`.
- Se anade `prospect_id` en `res_reservations`.
- Nace `res_payment_links` para enlaces de cobro manuales o apoyados en `Payments Core`.
- Se incorpora conciliacion entre `res_payment_links`, `payment_orders` y `payment_attempts`.

## 2026-06-16

### Base PMS
- Se crea el modulo `hospitality_ops` como mini PMS para alojamientos pequenos y multi-sitio.
- Se habilitan superficies de dashboard, estancias, calendario, llegadas/salidas, habitaciones y bloqueos.
- Los formularios de estancias, habitaciones y bloqueos pasan a ser operativos con edicion contextual.

### Housekeeping y operativa
- Se incorpora `hospitality_ops_limpieza` para gobernar `res_units.clean_status`.
- Se activan `complete_checkin` y `complete_checkout` con transiciones sincronizadas sobre reservas y unidades.

### Accesos y TTLock
- Se crean contratos locales `res_access_devices`, `res_access_credentials` y `res_access_logs`.
- Se incorpora el primer adaptador real `TTLock` con configuracion, descubrimiento de locks, provision de PIN, revocacion y sincronizacion.
- La auditoria TTLock evoluciona hasta incluir conciliacion, reparacion por dispositivo y reparacion fina por credencial.

### Comunicaciones y automatizacion
- Nacen guias de acceso, plantillas HTML/texto y envios manuales por reserva.
- Se activan automatizaciones de mensajes (`booking_confirmed`, `checkin_ready`, `pre_arrival_24h`).
- Los envios guardan snapshot del acceso enviado y soportan reenvio fino cuando cambia el PIN efectivo.

### Cron y alertas operativas
- El modulo se engancha al cron unificado del CRM mediante `hos_run_scheduled_jobs()`.
- Se anaden alertas visibles de acceso cambiado pendiente de comunicar.
- `Dashboard`, `Llegadas y salidas` y `Operaciones` evolucionan hacia una bandeja operativa real por propiedad, motivo y severidad.
