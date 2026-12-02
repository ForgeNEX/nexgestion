# Expansion de ForgeNEX Mobile

## Prioridad actual

La primera vertical operativa ya existe. El orden de trabajo no sera abrir mas
modulos: primero se consolida lo que el equipo ya puede usar cada dia y despues
se amplia su alcance.

| Prioridad | Bloque | Resultado esperado |
| --- | --- | --- |
| P0 | Autorizacion, sincronizacion y calidad | Ninguna pantalla o mutacion excede los permisos CRM; las escrituras pendientes son idempotentes y recuperables. |
| P1 | Presupuestos y productividad diaria | Presupuestos permitidos, tareas filtrables y ordenables para decidir que hacer. |
| P1.5 | ChatCore interno | Conversaciones directas y canales con el mismo permiso y alcance de grupo que el módulo web. |
| P2 | Offline-first | Datos cacheados por usuario y cola local de altas de tareas, notas y presupuestos. |
| P3 | Consulta enriquecida | Tickets y agenda dejan de ser listados planos y enlazan con su contexto. |
| P4 | Distribucion y avisos | Release firmada, observabilidad y notificaciones una vez estabilizados los flujos. |

## Objetivo

Evolucionar la app Flutter de lector staff conectado a cliente operativo Android-first, sin duplicar reglas del CRM ni inventar contratos para portal de cliente.

## Pasada funcional de expansión modular

La expansión no consiste en reproducir dentro de Flutter la administración web
de cada módulo. La app será un companion operativo para tareas frecuentes,
acotadas y seguras; el CRM seguirá concentrando configuración, administración
masiva, automatizaciones, permisos y reglas de negocio.

### Mapa funcional actual

| Familia | Estado móvil | Siguiente valor funcional | Límite obligatorio |
| --- | --- | --- | --- |
| CRM base | Tareas, notas, clientes, prospectos, tickets, agenda, formularios, reservas y chat tienen consulta parcial o específica | Completar detalle, contexto y acciones de alta/seguimiento según contrato | No crear mutaciones donde el endpoint staff, permiso y alcance por registro no estén documentados |
| Facturación | Facturas, presupuestos y gastos operativos; borradores y documentos permitidos según capacidad | Consolidar UX compartida y continuar contratos de emisión/entrega fuera de Flutter | El CRM calcula, valida y decide; Flutter no duplica Veri*Factu ni libera estados |
| Fichador | Renderer nativo `time_clock_v1` operativo | Cerrar estados, incidencias, ausencias y revisión en dispositivo | Solo datos propios y transiciones declaradas por `staff_mobile` |
| Partes/rutas | Renderer nativo `route_execution_v1` operativo | Mejorar formularios, adjuntos, entregas y recuperación de borradores | Solo rutas/asignaciones del usuario; sin administración de plantillas |
| Módulos externos futuros | Sin contrato móvil no deben aparecer en Flutter | Seleccionar verticales con trabajo diario y publicar adaptador + manifiesto | No cargar HTML, JavaScript, rutas ni formularios arbitrarios del tenant |

### Orden de expansión

- [~] M1. Cerrar el shell común de módulos: catálogo remoto, estados de carga,
  error, vacío, revocación de permiso, navegación, reintento y telemetría sin
  datos sensibles. El catálogo se conserva por sección y las verticales
  existentes ya ocultan operaciones no autorizadas; `MobileAsyncView` y
  `MobileSubmitButton` ya unifican carga/error/reintento y feedback de guardado
  en módulos y finanzas. `MobileMutationRunner` añade bloqueo de mutaciones
  concurrentes y mensajes comunes de conflicto en la ficha del taller. Falta
  extender el shell a detalles financieros y sincronización.
- [x] M2. Completar el contrato declarativo: `staff_mobile.version`,
  `screen_type`, capacidades y operaciones permitidas; el cliente debe recibir
  los metadatos necesarios para explicar qué puede hacer cada usuario sin
  convertirlos en una autoridad de seguridad. El endpoint ya devuelve versión
  y operaciones autorizadas; el bloque `ui` ya valida referencias a operaciones,
  tipos de columnas/campos y límites de tamaño antes de llegar a Flutter.
- [~] M3. Crear renderers nativos seguros para `list_v1` y `form_v1`, con
  campos y acciones procedentes de un esquema cerrado del CRM; el renderer
  genérico ya cubre consulta, búsqueda, alta y edición online básica. También
  se añade `workshop_v1` como renderer específico porque el taller necesita
  transiciones, actividad, piezas y control de concurrencia.
- [x] M4. Priorizar verticales por valor operativo real: `taller_reparaciones`
  queda seleccionado como piloto externo y ya dispone de contrato, adaptador
  y primera superficie diaria: Hoy en taller, órdenes, ficha, estados,
  planificación con responsable, notas, suministro de piezas y focos de
  atención sin responsable/vencidos, además de recepción básica con cliente y
  vehículo. La recepción multimedia y firma quedan para la siguiente
  iteración.
- [ ] M5. Integrar cada módulo con el mismo patrón móvil de la app: lista →
  detalle → formulario, acciones según capacidad/estado, confirmación de
  servidor, recuperación de red y límites visibles.
- [ ] M6. Validar la expansión: catálogo filtrado por tenant/grupo/permiso,
  acceso directo revocado, operación no declarada bloqueada, datos limitados
  al usuario y comportamiento usable en móvil pequeño y tablet.

### Decisiones de alcance

- `time_clock_v1` y `route_execution_v1` son verticales nativas y sirven como
  referencia de calidad, no como excepciones que permitan acoplar el sidebar a
  cada slug.
- `list_v1` y `form_v1` serán declarativos y cerrados; cualquier módulo que
  necesite mapa, cámara, GPS, firma, adjuntos complejos o flujo multiestado
  deberá justificar un renderer nativo versionado.
- La app no mostrará un módulo solo porque exista en `modules/`: debe estar
  instalado, habilitado, autorizado, tener contrato móvil válido y disponer de
  operaciones server-side comprobables.
- La primera versión móvil de cada módulo será deliberadamente menor que su
  versión web. La administración completa permanece en el CRM.

### Criterios de sostenibilidad modular

- Añadir un módulo con contrato válido no exige modificar la navegación base
  ni abrir rutas arbitrarias.
- Un permiso revocado desaparece del catálogo o devuelve un error recuperable,
  sin dejar acciones mutables activas en pantalla.
- Cada pantalla de módulo identifica estado, alcance de datos, operación en
  curso y resultado del servidor.
- El mismo contrato se puede consumir desde Android y futuras plataformas
  Flutter sin copiar reglas de negocio en la UI.

## Estado confirmado

- La app compila e inicia sesion en el PC local, y consume tareas, notas, tickets y agenda.
- Tareas: lista tipada, alta, detalle y completado optimista.
- Notas: lista tipada, alta, edicion y borrador local por nota.
- Tickets: lista tipada de consulta. Agenda: consulta compacta, pendiente de terminar de tipar.
- La sesion se guarda mediante `flutter_secure_storage`; los 401/403 cierran sesion y la red/timeout se distinguen como errores recuperables.
- Se creo una primera base visual: paleta grafito, acento turquesa, tarjetas operativas, badges semanticos y navegacion lateral.
- Hay pruebas Flutter básicas para QR, textos, recuperación de conectividad,
  snapshots persistentes, límite de adjuntos y estado visual de la outbox;
  sigue pendiente cubrir repositorios y flujos integrados.

## Decisiones

- Plataforma: Android primero, manteniendo Flutter sin dependencias nativas innecesarias. iOS se habilita cuando los flujos staff estén estabilizados.
- Navegación: cuatro destinos superiores se justifican por frecuencia de uso; cada uno tendrá su propio stack de lista a detalle. Acciones de creación y finalización estarán visibles en la zona baja, con objetivos tactiles de al menos 48 dp.
- Estado: mantener estado local por pantalla en el primer vertical; introducir Riverpod sólo al necesitar cache compartida, cola offline y sincronización entre pantallas. No añadir un gestor global ahora.
- Autorizacion: la app solo usa capacidades entregadas por el servidor para el usuario autenticado. Ocultar una accion es una mejora de UX, nunca un control de seguridad; cada endpoint debe verificar permiso y alcance de datos en servidor.
- Offline: cache y cola local cifrada por tenant y usuario. Las altas offline se representan con UUIDs locales y una `Idempotency-Key` estable; el CRM conserva sus IDs numericos definitivos y devuelve el mapeo al sincronizar. No se reservan IDs numericos desde el movil.
- Conflictos: antes de permitir ediciones offline se exigiran `updated_at`/version, respuesta 409 y una politica de resolucion. La primera cola offline cubre solo altas, no actualizaciones ni borrados.
- Cliente/portal: fuera de alcance hasta disponer de endpoints móviles autenticados y documentados equivalentes a los de staff.

## Plan

- [x] P0. Blindar la sesion: `flutter_secure_storage`, limpieza ante 401/403,
  timeout y errores de red clasificados. El bootstrap ofrece reintento/limpieza
  ante fallos locales, el logout elimina primero la sesión local y el shell
  puede salir de modo offline sin reiniciar. Pendiente verificar estos estados
  en dispositivo y Windows.
- [~] P0. Cerrar autorizacion staff de extremo a extremo: `/staff/auth/me` ya entrega capacidades y las rutas verifican operación en servidor; la app oculta destinos y CTAs. Tareas se limita a creador o asignado y Notas a creador, también en las mutaciones móviles. Falta un contrato explícito de asignación/propiedad para Clientes, Prospectos, Tickets, Agenda y documentos antes de limitar sus filas sin ocultar datos legítimos. Verificar: un usuario sin permiso recibe `403` aunque invoque el endpoint directamente y no ve datos fuera de su alcance.
- [~] P0. Definir el contrato de sincronizacion: existe `Idempotency-Key` durable en API y una outbox móvil cifrada con UUID estable por operación. Falta conectar las altas a la outbox y devolver/mantener el mapeo visual UUID local a ID CRM. Verificar: reintentar la misma alta desde dos reconexiones crea un unico registro.
- [ ] P0. Cerrar la calidad de los flujos existentes: tests de DTOs, repositorios mockeados y widgets de tareas/notas; una prueba de integracion para crear, editar nota y completar tarea. Verificar: `flutter analyze`, `flutter test` y APK debug pasan antes de distribuir.
- [ ] P0. Normalizar el cliente API: extraer transporte/autenticacion de `CrmApi`, terminar DTO de Agenda y retirar los mapas dinamicos de las vistas activas. Verificar: fixtures JSON de los cuatro endpoints se convierten a modelos sin heuristicas en pantalla.
- [x] P1. Crear el sistema de diseno operativo: tema base, estados vacios, badges de prioridad/estado, tarjetas y navegacion con objetivos tactiles claros.
- [~] P1. Dar profundidad y jerarquía al shell móvil: el lienzo compartido usa un fondo ambiental sobrio y las superficies se separan del fondo. Tareas reserva la descripción para su hoja contextual y en la lista prioriza vencimiento, prioridad y estado; completar ofrece progreso y confirmación visible. Notas mantiene su propia ficha. Las fichas Cliente/Prospecto enlazan también la actividad relacionada a sus detalles. Agenda ya diferencia de un vistazo el tipo y la cercanía de cada compromiso mediante icono y color semánticos; queda ampliar las acciones de detalle de los demás verticales, empezando por Presupuestos.
- [x] P1. Alta móvil de Clientes y Prospectos: `POST /staff/clients` y `POST /staff/prospects` reutilizan la creación canónica y se autorizan con `clientes.crear` y `prospectos.crear`; las listas muestran su CTA y hoja de alta sólo cuando la capacidad está presente. Verificar en dispositivo con perfiles autorizado y sin permiso, incluidos duplicado de correo y validación de nombre.
- [~] P1. Crear el vertical Presupuestos: contrato staff autenticado para listar, ver detalle, crear borrador y actualizar borrador, reutilizando el servicio de documentos comerciales sin exponer el endpoint generico basado en API key. Lista, detalle y borrador móvil están implementados con capacidades `proposals:read/write`; falta edición de borrador y prueba en dispositivo. Verificar: un usuario autorizado crea un borrador visible en CRM; uno sin permiso no puede leerlo ni crearlo desde la API ni desde la app.
- [~] P1. Finanzas móvil: Facturas ya se consultan y permiten crear únicamente borradores mediante `/staff/fiscal-invoices`; la emisión, rectificación, anulación y entrega AEAT permanecen fuera de la app. Gastos ya tiene listado, alta, edición y borrado mediante capacidades propias `expenses:read/write/delete`, sin reutilizar permisos de presupuestos. Presupuestos permite compartir PDF y encolar el envío por correo desde un borrador. Pendiente: prueba funcional en Android, Windows y macOS.
- [~] P1.5. Integrar ChatCore (`chat_interno`): contrato `/staff/chat` autenticado por token, capacidades `chat.read`, `chat.dm`, `chat.channels`, snapshot de personas/canales, lectura, envío y referencias navegables ya disponibles. Pendiente: pruebas en dispositivo con los grupos reales, polling controlado y, después, notificaciones push.
- [x] P1. Completar productividad de Tareas: filtros `pendientes`, `hoy`, `vencidas` y `completadas`; orden por vencimiento/prioridad y contador por filtro persistido por usuario/CRM. No crear edicion, reasignacion o reprogramacion sin comprobar antes el contrato API.
- [x] P1. Vertical Tareas: lista tipada, detalle, alta y completado con actualizacion inmediata tras respuesta valida.
- [x] P1. Vertical Notas: lista tipada, alta, edicion y borrador local recuperable.
- [~] P2. Cache de lectura cifrada por usuario/CRM ya aplicada a tareas, notas y presupuestos, persistente también tras cerrar el proceso Android. Los catálogos de usuarios y los esquemas financieros conservan además su último snapshot para que los formularios ya abiertos sigan operativos sin red. Las tres vistas muestran la fecha real del snapshot cuando recurren a caché. Pendiente: validar en dispositivo y definir caducidad si el dominio lo requiere.
- [~] P2. Outbox local de altas offline ya aplicada a tareas, notas y presupuestos con UUID local, `Idempotency-Key`, payload, usuario/CRM, intentos y último error; se sincroniza al abrir la app, al volver a primer plano y mediante reintento manual. La sincronización informa cambios y reconstruye el vertical activo para sustituir la tarjeta local por la entidad remota; los conflictos pueden descartarse localmente con confirmación. Pendiente: prueba integrada en dispositivo.
- [x] P2. Exponer estados de sincronizacion: cada tarjeta representa `guardado local`, `pendiente de envio` y `requiere revision`, ofrece el error sanitizado en detalle y el shell representa `sincronizado` al retirar la operación y recargar la colección. Un 403, 422 o 409 deja de reintentarse y puede descartarse desde la bandeja tras confirmación.
- [x] P2. Resiliencia de navegación: las secciones visitadas permanecen montadas al cambiar de destino, evitando recargas visuales y pérdida de contexto. El shell vuelve a sondear la sesión de forma silenciosa al reanudar y cada 15 segundos; sólo muestra carga al reintento manual. Sin red mantiene las altas que tienen outbox (tareas, notas y presupuestos) y conserva bloqueadas las mutaciones sin contrato offline.
- [ ] P3. Consolidar Tickets y Agenda: detalle cuando exista endpoint, filtros temporales y enlace al cliente o entidad relacionada. No implementar mutaciones sin contrato API. Verificar: ambas listas recargan sin perder contexto ni mostrar datos desactualizados como actuales.
- [ ] P4. Anadir notificaciones: primero deep links y preferencias; despues FCM, registro de dispositivo y avisos de tareas/tickets desde backend. Verificar: pulsar un aviso abre el detalle correcto con sesion valida.
- [ ] P4. Preparar distribucion: `applicationId` definitivo, icono, versionado, firma release/keystore fuera del repositorio, telemetria de fallos, privacidad y pruebas en dispositivo fisico. Verificar: APK/AAB release firmado se instala, actualiza y no expone secretos.

## Siguiente iteracion propuesta

1. Auditar e implementar las capacidades staff en API y devolverlas desde `auth/me`; bloquear rutas y datos en servidor antes de reflejarlas en Flutter.
2. Convertir la idempotencia actual en un contrato durable apto para cola offline y crear fixtures/pruebas para Tareas, Notas y Presupuestos.
3. Implementar el contrato staff de Presupuestos y su vertical movil, limitado inicialmente a lista, detalle y borrador.
4. Extraer una capa de estado asincrona reutilizable para carga, error, vacio y recarga, y despues implementar cache cifrada/outbox.
5. Implementar filtros de Tareas y revisar Tickets/Agenda solo cuando los bloques anteriores esten cerrados.

## Hoja de ruta operativa

La app movil se mantiene como cliente satelite: ejecuta trabajo diario y deja
configuracion, administracion masiva, automatizaciones y diseno de modulos en
el CRM web.

- [x] Fase 1. Inicio operativo: KPIs navegables, tareas vencidas, agenda de hoy y tickets abiertos en una unica cola de prioridad.
- [x] Fase 2. Clientes y prospectos 360: contexto de tareas, notas, tickets, presupuestos, respuestas de formularios y citas; contacto rapido y alta contextual de seguimiento cuando el permiso lo permita. Las citas se muestran solo en clientes, porque el modelo actual no relaciona reservas con prospectos.
- [ ] Fase 3. Tareas y agenda: editar, reprogramar y asignar solo tras cerrar los contratos staff y su alcance por registro.
- [ ] Fase 4. Tickets y formularios: responder, clasificar, asignar y enlazar entidades desde movil con auditoria.
- [ ] Fase 5. Presupuestos y reservas: seguimiento, envio, confirmacion y movimientos simples sin llevar configuracion administrativa al movil.
- [ ] Fase 6. ChatCore y avisos: menciones, busqueda, enlaces profundos, preferencias y notificaciones push.
- [ ] Fase 7. Offline y calidad: cola visible, mapeo de IDs, conflictos, pruebas, telemetria y distribucion firmada.

## Dependencias de backend

La primera fase ya requiere tocar el core de API de forma acotada: los contratos staff de Tareas y Notas no exponen capacidades ni aplican todavia permisos de operacion o alcance de filas. Presupuestos tiene `CommercialDocumentsResource` con scopes de API key, pero no un contrato de sesion staff movil. Para esos tres elementos, cache editable, sincronizacion y push se aprobaran endpoints moviles con autorizacion, paginacion, versionado, idempotencia durable y auditoria.

## Hecho cuando

- Un empleado puede iniciar sesión de forma segura, consultar datos cacheados y crear/completar tareas o crear/editar notas desde Android.
- La interfaz responde bien a red lenta, sesión caducada y falta de conexión sin perder trabajo del usuario.
- Las mutaciones se verifican en el CRM web y están cubiertas por pruebas automatizadas básicas.
