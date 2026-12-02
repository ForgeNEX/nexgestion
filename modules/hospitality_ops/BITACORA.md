# Bitacora

## Accesos alineado con primitivas core (2026-09-24)
- `views/accesos.php` usa helpers CoreForm para campos y botones y conserva CoreSelect, CorePines y CoreListV2. El acento de la insignia TTLock pasa por la variante semántica del badge.
- Solo `hospitality_ops_accesos.gestionar` recibe formularios mutables y apertura de modales de gestión; `ver` mantiene los datos/listados. Guards, manifest, endpoints, payloads y semántica HTMX no cambian.
- Auditor focal: cero campos, botones, insignias o scripts estrictos en `accesos.php`. Pruebas contractuales de render/UIX, lint y diff-check pasan. `functional_contract_test.php` se detiene en una aserción de `.min-h-20{min-height:5rem}` dentro del CSS compilado; agenda y artefacto fuera de alcance. Smoke autenticado/visual pendiente.
- Siguiente paso exacto: inspeccionar callers, formularios y contratos de `modules/flota/views/config.php` (102 hallazgos estrictos; módulo limpio en Git). Preservar los POST de `estado_save`, `estado_delete`, `fuente_save`, `fuente_delete` y `config_save`, sus guards y fallbacks. Excluir `modules_lab/` y `docker/`.

## Hospedaje, agenda por habitación y navegación compacta (2026-08-13)
- `Operaciones` se convierte en la agenda principal de catorce días por habitación. Las reservas abren la ficha CorePines ya disponible y un hueco libre abre Nueva reserva con habitación, entrada y salida del día contextualizadas.
- El sidebar/lanzador expone solo `Hospedaje`; el hero conserva la navegación principal textual y las subrutas de Reservas/Accesos usan iconos con tooltip CorePines. El calendario queda dentro de Reservas. Rutas, acciones, permisos y fallbacks HTML/HTMX se conservan.
- Llegadas y salidas ofrece tarjetas de perfil, ficha CorePines y PDF operativo que omite el PIN protegido.
- Siguiente paso exacto: smoke visual autenticado con reservas y bloqueos solapados, comprobando la barra de iconos, la ficha/PDF de Llegadas y salidas y el prefill al pulsar un hueco.

## Huéspedes CRM y acompañantes en reservas (2026-08-13)
- `Estancias` exige un huésped principal CRM y permite añadir acompañantes CRM sin salir de la reserva, buscándolos por nombre, email o DNI/NIE o creándolos mediante el modal contextual canónico de Clientes.
- `res_reservation_guests` persiste la composición principal/acompañantes y el número de huéspedes se deriva de ella antes de validar la capacidad. La ficha operativa expone la lista resultante.
- La relación es operativa; no adelanta el expediente HOS-100. Para menores, la futura recepción legal deberá registrar el adulto responsable y parentesco antes de cualquier comunicación SES.
- Siguiente paso exacto: smoke manual de una nueva reserva con huésped principal, dos acompañantes y alta contextual de uno de ellos; comprobar el contador/capacidad, editar la reserva y abrir la ficha para confirmar la lista.

## UIX operativo alineado con CorePines (2026-08-13)
- Las tablas CoreList del módulo adoptan acciones progresivas: aparecen al hover/foco en escritorio y no se ocultan en dispositivos táctiles. La regla está concentrada en `views/partials/uix_contract.php` y se reinyecta de forma idempotente tras swaps HTMX.
- La ficha de reserva se abre en slideover CorePines y conserva enlaces/fallback de servidor; el huésped CRM añade tooltip de contexto.
- Siguiente paso exacto: smoke visual de cada superficie Hospitality en escritorio y móvil, comprobando hover/foco, teclado/Escape del slideover y acciones HTMX de ficha, reservas, accesos, cobros y comunicaciones.

## Check-in adelantado y acceso TTLock (2026-08-13)
- El check-in efectivo preserva las fechas contratadas, registra `actual_checkin_at` y adelanta el inicio del PIN TTLock cuando la recepción admite una llegada antes de la hora prevista.
- TTLock V4 trabaja con precisión horaria; para disponibilidad inmediata se programa desde el inicio de la hora local en curso. Si falla alguna cerradura, el check-in no cambia de estado y devuelve la incidencia.
- Siguiente paso exacto: crear una reserva de hoy con entrada futura, marcar check-in antes de esa hora y verificar que las cerraduras aceptan el PIN sin modificar la salida planificada.

## Ficha operativa de reserva y entrega TTLock (2026-08-13)
- `Estancias` abre una ficha desde el huésped o la acción `Ficha`; enlaza al perfil CRM relacionado y muestra el contexto de estancia sin duplicar datos.
- El PIN TTLock, copia de PIN/instrucciones, enlace `wa.me` y envío de correo requieren `hospitality_ops_estancias.ver_codigo_acceso`. El administrador lo obtiene por la sincronización normal de permisos; para otros grupos debe concederse expresamente.
- El correo solo usa la plantilla activa `Acceso listo`; WhatsApp se prepara localmente y no llama a ninguna API externa. La confirmación de aprovisionamiento cuenta las cerraduras reales del paquete.
- Siguiente paso exacto: recargar `Estancias`, abrir `Ficha`, comprobar el PIN y los tres canales (copia, WhatsApp con teléfono internacional y correo); después retirar temporalmente el permiso a un grupo no administrador para confirmar que no se renderiza el código. La extensión de estancia queda pendiente en HOS-300.

## TTLock · cadena de accesos configurable (2026-08-13)
- La configuración deja de limitar el recorrido a una puerta principal, una intermedia y una habitación: puede incluir cualquier número de principales/intermedias activos del alojamiento y la cerradura final de la habitación, todos con el mismo PIN y ventana de la reserva.
- `Accesos > Cerraduras` conserva CoreListV2 y hace visible el tramo; cada fila dispone de editar, sincronizar, conciliar y eliminar. La eliminación física solo procede sin paquetes ni credenciales vigentes; de otro modo se protege la trazabilidad y se indica desactivar o revocar.
- Siguiente paso exacto: en el tenant, marcar las puertas compartidas que correspondan como principales o intermedias, dejar una cerradura final en cada habitación y probar una reserva de ensayo con el mismo PIN en toda su cadena.

## HOS-100 · fundación de datos legales (2026-08-12)
- Se implementaron instalaciones y migraciones MySQL/SQLite para operador, establecimiento, expediente de estancia, viajeros/menores, partes firmados, snapshots y auditoría, preservando `res_reservations` y el cliente CRM.
- La PII se cifra con la capacidad core existente a través de wrappers fail-closed; snapshots y evidencias son canónicos, cifrados, versionables y con hash. No se almacenan copias documentales ni datos completos del medio de pago.
- Partes, snapshots y auditoría son append-only. La retención y el legal hold quedan modelados, sin borrado automático hasta aprobación DPO/legal.
- Certificado en instalación nueva y migración idempotente con SQLite y MySQL/MariaDB real; la prueba MySQL usa y elimina bases efímeras y nunca abre la base configurada.
- No se modificaron UI, actions, rutas, permisos, manifiesto ni SES.
- Siguiente paso exacto: diseñar e implementar dentro del módulo una capa de servicio HOS-100 con enmascarado, mínimo privilegio `recepción`/`dirección`/`limpieza`, correcciones versionadas y escritura obligatoria de auditoría; mantener UI y SES fuera hasta que ese contrato tenga pruebas.

## Plan PMS de recepción y SES.HOSPEDAJES (2026-08-12)
- `HOS-000` queda aprobado para producto/ingeniería por delegación del usuario: alojamiento profesional único, outbox legal con envío asistido y perfiles `recepción`/`dirección`/`limpieza`.
- `HOS-100` se autoriza solo en desarrollo para viajeros, menores, verificación sin copia documental, partes/firma, snapshots, auditoría y retención; no incluye UI, SES ni datos completos del medio de pago.
- Bloqueos de preproducción: asesoría/DPO, especificación autenticada, credenciales de sandbox y prueba oficial, más resolución segura de los campos de pago.
- Siguiente paso exacto: caracterizar la capacidad de cifrado publicada por el framework y diseñar el modelo MySQL/SQLite de `HOS-100`, preservando reservas existentes y sin crear criptografía local.

## Barrido funcional completo (2026-08-11)
- Se contrastaron las diez vistas, las acciones del manifiesto, los destinos de navegación, métodos, permisos y feedback de servidor. Los CTAs de lectura usan enlace administrativo con mejora HTMX y los formularios de mutación conservan POST explícito.
- `Llegadas y salidas` mantiene check-in, check-out y reenvío en su propia vista; `Operaciones` mantiene también el reenvío. Los aliases conservan los permisos de Estancias y Comunicaciones.
- Las acciones visibles respetan sus estados válidos y dejan de ofrecer check-in o cancelación cuando el backend los rechazaría.
- `calendar_feed` y `reservation_payload` siempre responden JSON en su contrato de lectura. El calendario valida HTTP/tipo de contenido, muestra el error sin destruir su raíz y abre la reserva mediante navegación tradicional si HTMX no existe.
- Se añadió una regresión de navegación/acciones y se ejecutaron contratos funcionales, TTLock, flujo MVP, UIX, render, manifiestos, lint PHP y sintaxis del JavaScript renderizado.
- Contra MySQL se renderizaron las diez vistas y se ejecutaron todas las consultas de lectura del módulo. Hay 1 alojamiento, 1 habitación, 2 reservas, 3 dispositivos, 6 credenciales y 2 paquetes, sin relaciones huérfanas ni cruces alojamiento/habitación inválidos.
- Los dos paquetes reales siguen en `failed` por la misma precondición externa: Portal, 1ª Planta y Habitación 1 no tienen gateway TTLock vinculado/en línea. No es un fallo de rutas ni de persistencia del CRM.
- Siguiente paso exacto: vincular las tres cerraduras a un gateway en línea, recargar sin caché y hacer un smoke autenticado de los cuatro accesos principales; después reintentar `Generar acceso` y verificar físicamente el mismo PIN, vencimiento y revocación en las tres puertas.

## Aprovisionamiento TTLock real y precondición de gateway (2026-08-11)
- El error genérico al pulsar `Generar acceso` procedía de preparar `INSERT OR IGNORE` antes de escoger el dialecto; MariaDB abortaba antes de llamar al proveedor. La sentencia se selecciona ahora por driver y el contrato prueba SQLite y MySQL.
- La lectura remota confirmó que Puerta Portal, Puerta 1ra Planta y Habitación 1 pertenecen a la cuenta y soportan contraseña V4, pero las tres publican `hasGateway=0`.
- Los diez gateways visibles en la cuenta responden `online=0` y `lock_count=0`; por tanto TTLock rechaza correctamente el alta remota con `addType=2`.
- El módulo conserva un único PIN local para las tres credenciales fallidas y el reintento consulta primero los PINes remotos, evitando duplicados cuando los gateways estén listos.
- El rechazo del proveedor se muestra ya como instrucción en español para vincular la cerradura desde la app TTLock y comprobar que el gateway esté en línea.
- Verificado con lectura real de locks/PINes/gateways, reintento real sin alta remota, contratos TTLock/bundle/MVP/funcionales/render/UIX, lint PHP y `git diff --check`.
- Siguiente paso exacto: en la app TTLock, poner al menos un gateway en línea y vincularle Puerta Portal, Puerta 1ra Planta y Habitación 1; confirmar que dejan de mostrar `hasGateway=0` y pulsar de nuevo `Generar acceso` para verificar el mismo PIN en las tres.

## Planificador de reservas operativo (2026-08-11)
- La superficie principal de `Estancias` queda centrada en el listado y el CTA `Nueva reserva`; no mantiene un calendario grande visible.
- El alta/edición abre un espacio de trabajo de ancho completo: formulario a la izquierda y FullCalendar auxiliar a la derecha, con semana horaria, alternativa mensual y disponibilidad filtrada automáticamente por la habitación seleccionada.
- Clic, selección por arrastre, movimiento y redimensionado del bloque azul actualizan los campos de entrada/salida. Las reservas y bloqueos previos se muestran como contexto, sin edición silenciosa.
- El formulario distingue con etiquetas visibles los datos mínimos: habitación, entrada, salida, huésped y personas alojadas. Permite crear un cliente CRM y seleccionarlo inmediatamente sin salir del proceso; contacto y precio permanecen en un bloque opcional.
- El alojamiento único sigue derivándose internamente; la tabla de reservas ya no repite la propiedad y usa el término `Habitación`.
- Crear o editar con validación fallida vuelve a `admin.php`, conserva valores y reabre el espacio de trabajo; deja de exponer el fragmento PHP sin estilos que se percibía como crash.
- El feed interpreta `start/end`, emite reservas con hora y conserva los bloqueos como eventos de día completo.
- Verificado con render SQLite, contratos funcionales, flujo MVP TTLock, lint PHP y parseo del JavaScript inline.
- Siguiente paso exacto: recargar `Estancias`, pulsar `Nueva reserva`, crear o elegir un cliente y una habitación, ajustar las fechas en el formulario o el calendario lateral y crear la reserva antes de comprobar el PIN en las tres cerraduras importadas.

## Configuración TTLock y prueba remota (2026-08-11)
- `Accesos > Configuración` queda como tarjeta compacta de API; la edición de credenciales se abre con `CorePines` y, tras guardar, vuelve a la vista operativa.
- Se separaron tres responsabilidades: guardar credenciales, probar conexión y sincronizar actividad.
- Diagnóstico confirmado en el tenant: `core_settings` no existía y el helper ocultaba la excepción, de modo que el formulario informaba éxito sin persistir. La configuración vive ahora en `res_module_settings`, con escritura transaccional y error visible.
- El host regional se fija en `https://euapi.ttlock.com`, según la transformación publicada por el portal oficial europeo `euopen.ttlock.com`.
- Client ID y usuario se recargan al editar; Client Secret y contraseña se mantienen ocultos y la UI indica si ya están guardados.
- La contraseña se introduce como contraseña normal; `hos_ttlock_normalize_password_md5()` conserva hashes MD5 heredados y evita exigir cálculo manual.
- La prueba usa `hos_ttlock_test_connection()` y solo lee la configuración persistida; los tokens de sesión se conservan hasta que cambia una credencial.
- Verificado con `tools/ttlock_settings_contract_test.php`, `tools/functional_contract_test.php` y lint PHP.
- Siguiente paso exacto: volver a guardar una vez las cuatro credenciales reales (el intento anterior no persistió), ejecutar `Probar conexión`, descubrir las tres cerraduras y mapear sus roles.

## Limpieza visual de operación y estancias (2026-08-11)
- Se retira el mapa del perfil de Operaciones porque no aportaba valor mientras la selección de dirección no quedase resuelta de extremo a extremo.
- Nueva estancia muestra solo la habitación y comunica que el alojamiento se asigna automáticamente; el `property_id` interno y los endpoints no cambian.
- Nueva habitación deja únicamente el nombre del alojamiento como contexto y elimina el texto operativo repetido del modal.
- Siguiente paso exacto: recargar Operaciones, Nueva estancia y Nueva habitación sin caché y confirmar que no quedan bloques vacíos ni selectores de alojamiento.

## Inventario fijo de habitaciones (2026-08-11)
- La ficha de habitación ya no representa huéspedes ni ocupación manual. Define exclusivamente el espacio, su capacidad, camas, confort y si está activa para nuevas reservas.
- La ocupación visible se deriva de Estancias (`adults + children + babies`) durante la fecha actual y se presenta como `ocupados/capacidad`.
- La migración de perfil añade los atributos de confort y normaliza el tipo legado `Habitación doble` a `Habitación`.
- Verificado con contratos funcionales, render SQLite, UIX v2, flujo MVP, lint y `git diff --check`.
- Siguiente paso exacto: recargar sin caché Habitaciones, editar una habitación existente y crear una estancia para confirmar que el badge cambia de `0/N` a `X/N` sin editar la ficha física.

## Alojamiento único y perfil operativo (2026-08-11)
- Regla de dominio fijada: un tenant opera un único alojamiento; `property_id`
  permanece en tablas y payloads como relación interna compatible.
- `hos_bootstrap()` garantiza el registro por defecto `Mi alojamiento` y las
  acciones de habitaciones, estancias, bloqueos, accesos, limpieza,
  comunicaciones, cobros y calendario derivan de él.
- Se retiraron los selectores de propiedad y el catálogo duplicado de
  `Habitaciones`.
- `Operaciones` concentra la edición del alojamiento mediante `CorePines`,
  muestra categoría, métricas de inventario y compone `CoreGeoMap`/Leaflet si
  existen coordenadas.
- La edición sigue disponible desde la ruta histórica de habitaciones para
  compatibilidad, pero la entrada visible queda en `Operaciones`.
- Verificado con contratos funcionales/UIX, render SQLite, flujo MVP TTLock y
  lint PHP. Pendiente: smoke autenticado en navegador del modal de alojamiento
  y del mapa con coordenadas reales.

## MVP simple y navegación operativa (2026-08-11)
- Se redujeron las entradas visibles del módulo a cuatro: `Operaciones`,
  `Habitaciones`, `Estancias` y `Accesos`.
- Se conservaron las vistas auxiliares como aliases y se añadió navegación
  mediante CTAs dentro del hero para habitaciones/bloqueos/limpieza,
  estancias/llegadas/calendario y resumen/cerraduras/configuración.
- La UI usa lenguaje de negocio (`alojamiento` y `habitación`) sin modificar
  contratos internos (`property`, `unit`, endpoints, permisos o SQL).
- El MVP TTLock queda cubierto localmente con tres roles: puerta principal,
  puerta intermedia y habitación. La prueba confirma el mismo PIN, ventana
  `checkin 08:00` → `checkout 19:00`, reintento sin duplicados, transición de
  check-in/out y revocación del paquete.
- La validación física contra las cerraduras reales sigue siendo una operación
  externa pendiente: debe ejecutarse con una reserva de prueba y comprobar
  apertura, expiración y revocación sin reutilizar datos de huéspedes reales.
- La renderización SQLite de las vistas detectó y corrigió un formulario TTLock
  anidado que podía romper el submit de sincronización masiva; el render final
  confirma un único CTA activo, navegación semántica y cero formularios
  anidados.
- Se añadió `tools/visual_smoke.js` para renderizar las vistas con CSS/JS reales
  y comprobar overflow, CTAs y contenido de accesos; no pudo arrancar en este
  entorno porque Chromium requiere librerías nativas no instaladas.
- Se aplicó `mb-6` al `ModuleHero` de las diez vistas para mantener 24px de
  separación con la primera tarjeta, toolbar o listado, conservando la
  coherencia visual de Pizarras y Calendario.
- La auditoría de fallback detectó formularios operativos que solo declaraban
  `hx-post`/`hx-get`; se añadieron sus mismos endpoints como `method`/`action`
  HTML sin cambiar payloads ni rutas.

## MVP de accesos TTLock multi-cerradura (2026-08-11)
- Decisión: no crear endpoint Python separado; el modulo reutiliza el adaptador
  TTLock, el cron unificado, `app_notify()` y `app_webhook()` del CRM.
- `res_access_bundles` agrupa tres credenciales con un mismo PIN: puerta
  principal, puerta intermedia y habitación.
- Confirmar una estancia intenta provisionar el paquete; check-out y
  cancelación intentan revocarlo. `partial_failed` y `revocation_pending` se
  reintentan desde cron con una espera mínima de cinco minutos.
- La vista `Accesos` usa `CoreListV2` para que el personal vea rápidamente qué
  cerraduras están activas y pueda reintentar sin conocer TTLock.
- Pendiente de validación externa: ejecutar una reserva real contra los tres
  locks y comprobar apertura física, expiración y revocación.

## UIX framework v2 · cobertura de superficies estándar (2026-08-11)
- `comunicaciones.php` compone `CoreListV2` para plantillas y entregas, conservando reenvíos, preview, automatización y payloads de mensajería.
- `accesos.php` compone `CoreListV2` para dispositivos, credenciales y bitácora; alta y edición estándar usan `CorePines` y conservan los contratos de credenciales.
- TTLock settings, descubrimiento de locks y auditoría remota quedan como `EXCEPCIÓN` especializada por secretos, payload remoto y acciones de reparación/sync; no se alteran.
- `dashboard.php`, `calendario.php` y `llegadas_salidas.php` adoptan `CoreSelect` nativo y superficie `ThemeV2`; FullCalendar, tarjetas KPI y bandejas operativas permanecen como composición de dominio.
- `comunicaciones.php` mantiene como `EXCEPCIÓN` los formularios largos de guía, plantilla, envío y preview: no se fuerza `CoreRichEditor` ni un modal que pueda cambiar la semántica HTML/texto.
- No se modificaron rutas, acciones, permisos, payloads, SQL ni reglas de negocio.
- Verificado con contrato UIX del módulo, render SQLite en memoria de las diez vistas, render contextual de los modales de accesos, lint PHP y `git diff --check`.
- Siguiente paso exacto: ejecutar smoke autenticado HTMX/visual sobre accesos y comunicaciones; después decidir si los formularios largos de comunicaciones necesitan una migración CorePines/RichEditor separada.

## UIX framework v2 · bloque operativo inicial (2026-08-11)
- `limpieza.php` compone la cola mediante `CoreListV2`; conserva `date`, `property_id`, `update_clean_status`, `return_date` y `return_property_id`.
- `bloqueos.php` compone el listado mediante `CoreListV2` y mueve alta/edición contextual a `CorePines`, conservando `create_block`, `update_block`, filtros y navegación HTMX.
- `habitaciones.php` compone inventario y propiedades mediante dos superficies `CoreListV2`, y mueve alta/edición de propiedades y unidades a `CorePines`.
- `cobros.php` compone los links de cobro mediante `CoreListV2`, conservando filtros, conciliación y enlaces hacia la reserva.
- `estancias.php` compone la tabla principal y el sublistado de links mediante `CoreListV2`; el formulario de reserva usa `CorePines` y mantiene prefills CRM, links, check-in, check-out y cancelación.
- No se modificaron rutas, acciones, permisos, payloads, SQL ni reglas de negocio.
- Verificado con `tools/uix_v2_contract_test.php`, render SQLite en memoria de las tres vistas, lint PHP, validador de manifests y `git diff --check`.
- Siguiente paso exacto: mantener la matriz de datos sensibles de TTLock y validar en navegador las nuevas listas CoreList/CorePines de accesos y comunicaciones.

## Estado actual
- `hospitality_ops` ya cubre una base PMS real: reservas, calendario, housekeeping, accesos y comunicaciones.
- Su continuidad interna deja de vivir en `PROMPTS/*` y pasa a esta bitacora local del modulo.

## 2026-08-11 — Alta completa de cliente y corrección de acceso
- El CTA `Nuevo cliente` de la reserva carga el modal comercial core completo; el resultado vuelve mediante `crm:client-created`, se incorpora al catálogo PineUI y queda seleccionado sin reiniciar el formulario.
- Se retiró el alta reducida propia del módulo y su acción del manifiesto.
- `hos_reservation_access_window()` acepta la representación `TIME` de MySQL y la normaliza antes de calcular los milisegundos enviados a TTLock.
- Verificado con contratos de Clientes, Hospitality, bundle TTLock, flujo MVP, render de vistas, CoreSelect y manifiestos.
- Siguiente paso exacto: recargar Estancias, pulsar `Generar acceso` sobre una reserva confirmada y comprobar que TTLock devuelve un paquete activo para Portal, 1ª Planta y Habitación 1; después abrir `Nueva reserva > Nuevo cliente`, completar DNI y guardar para confirmar selección automática.

## 2026-08-11 — Correcciones de operación y ubicación
- El CTA de edición de `Operaciones` ahora abre explícitamente el modal CorePines al volver de una navegación HTMX.
- La ubicación se resuelve desde la dirección mediante `CoreAddressAutocomplete` y OpenStreetMap; no se solicita al usuario introducir latitud/longitud manualmente.
- El guard común de acciones usa `auth_get_current_user($pdo)` para mantener el contrato real de autenticación y evitar errores 500.

## Integraciones que importan
- CRM: reservas enlazables con `clients` y `prospects`.
- Pagos: enlaces propios en `res_payment_links` y conciliacion con `Payments Core`.
- Cron: jobs del modulo integrados en el cron unificado del CRM.
- Correo: reutiliza SMTP y runtime de comunicaciones del core para mensajes de reserva/acceso.

## Ultimo tramo consolidado

### 1. Cobros de reserva
- Las estancias ya pueden generar links de cobro.
- Existe conciliacion manual/automatica contra `payment_orders`.
- Pendiente natural: proyectar el estado conciliado sobre `res_reservations.payment_status` y `balance_due_amount`.

### 2. Accesos remotos
- El stack TTLock ya cubre onboarding, sync, auditoria y remediacion.
- Ya existe lectura operativa del riesgo cuando el acceso efectivo enviado no coincide con el vigente.

### 3. Comunicaciones de llegada
- Plantillas y guias de acceso son reutilizables por reserva.
- Hay eventos automatizados y reenvio fino con snapshot del acceso realmente comunicado.

## Pendiente de mas valor
- Cerrar el bucle financiero de reserva reflejando mejor el estado conciliado en la propia reserva.
- Seguir separando en docs locales lo que sea roadmap puro del modulo frente a integraciones reales con core.
- Si el modulo crece mas, dividir la documentacion local por dominios (`payments`, `accesos`, `comunicaciones`, `operaciones`).

## 2026-08-12 — CoreListV2 y navegación SPA
- Los listados operativos principales ya ofrecen búsqueda, orden, tamaño de página y paginación de servidor mediante `CoreListV2`.
- Todos sus formularios conservan fallback administrativo y navegación HTMX hacia `#main-content`, por lo que usan la barra de progreso global del CRM sin recarga completa.
- Accesos conserva la subvista activa al operar sobre paquetes, cerraduras, credenciales o bitácora.
- Habitaciones sustituye la tarjeta de alta sobredimensionada por una cabecera compacta de inventario con CTA principal; las filas de todas las listas ofrecen feedback de hover y foco.
- Los enlaces de cobro contextuales, las últimas entregas y los últimos eventos técnicos permanecen como ventanas breves sin paginación deliberadamente.
- Verificado con lint PHP, contratos funcionales/UIX/TTLock/MVP, render de vistas, prueba dinámica del estado de lista, sintaxis JavaScript y `git diff --check`.
- El smoke visual automatizado no pudo ejecutarse porque el entorno no tiene instalado el paquete `playwright`.
- Siguiente paso exacto: hacer un smoke autenticado sin caché en Habitaciones, Estancias, Accesos y Comunicaciones; comprobar barra superior, búsqueda, orden, tamaño de página, anterior/siguiente, restablecimiento y persistencia de la subvista de Accesos.

## 2026-08-13 — Disponibilidad y alertas de llegada
- Crear y editar reserva validan intervalos completos de fecha/hora y toman un bloqueo de la habitación antes de repetir la comprobación dentro de la transacción. Las franjas contiguas siguen permitidas; los solapes se rechazan.
- El cron unificado revisa check-ins retrasados, genera una alerta diaria idempotente por reserva y usuario mediante `core_notify` y solicita al Core la entrega urgente por correo a administración o, en ausencia de esta, al staff activo con correo.
- La navegación y el tablero de Llegadas y salidas muestran llegadas, salidas y retrasos; el retraso no altera el estado hasta que recepción registre la transición correspondiente.
- Verificado con lint PHP, flujo MVP SQLite, contratos funcional/UIX, render de vistas, compilación CSS, `git diff --check` y `graphify update .`.
- Siguiente paso exacto: probar en un tenant autenticado dos reservas contiguas y una solapada, y ejecutar el cron después de una hora de llegada vencida para confirmar la campana y el correo del destinatario staff real.

## 2026-08-13 — Bloqueos visibles y reversibles
- Se declara `delete_block` con el guard y permiso existentes; la fila CoreList confirma la eliminación y solo afecta al alojamiento activo.
- El modal de alta/edición ya no se reabre al recibir resultado exitoso. Los bloqueos `scheduled`/`active` se muestran en rojo en FullCalendar y Hospedaje; los cerrados/cancelados no reservan disponibilidad.
- Verificado con lint PHP, manifiestos, flujo MVP SQLite, contratos funcional/UIX, render de vistas y `git diff --check`.
- Siguiente paso exacto: smoke autenticado: crear un bloqueo, comprobar las dos agendas en rojo, intentar reservar la misma fecha, eliminarlo y confirmar que ambas agendas liberan la habitación.
