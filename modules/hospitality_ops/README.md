# Hospitality Ops

Mini PMS modular para NEXGestion orientado a un negocio de alojamiento por tenant,
con un único alojamiento operativo por tenant y una o varias habitaciones.

## Documentacion local del modulo

- Estado tecnico y alcance: `modules/hospitality_ops/README.md`
- Contrato funcional/legal SES.HOSPEDAJES: sección homónima de este README
- Hitos del modulo: `modules/hospitality_ops/CHANGELOG.md`
- Continuidad inmediata del modulo: `modules/hospitality_ops/BITACORA.md`

Fase actual:
- `HOS-000` cerrado para producto/ingeniería y `HOS-100` autorizado solo en
  desarrollo, sin datos completos de pago ni integración SES; producción sigue
  condicionada a asesoría/DPO, contrato autenticado y sandbox,
- fundación de datos de `HOS-100` aplicada y certificada en MySQL/SQLite; aún
  no existen permisos, servicios de aplicación ni UI para operar el expediente,
- alojamiento principal y habitaciones,
- estancias manuales,
- calendario operativo,
- llegadas y salidas,
- bloqueos operativos,
- limpieza,
- accesos manuales,
- TTLock con descubrimiento, conciliacion y paquetes multi-cerradura por estancia,
- guias de acceso,
- plantillas HTML,
- envios manuales por reserva.

El lanzador global expone una única entrada, `Hospedaje`. El hero reúne la
navegación principal textual; las acciones secundarias de `Reservas` y
`Accesos` usan una barra propia de iconos con tooltip CorePines. Así se
preservan rutas y permisos sin multiplicar accesos en el sidebar ni en ClickUp
Show. El calendario compatible pertenece a `Reservas`, no a la navegación
general.

En la interfaz, `propiedad` se presenta como `alojamiento` y `unidad` como
`habitación`; los nombres de campos, tablas, rutas y acciones no cambian.

## Contexto operativo único

Cada tenant nace con un alojamiento operativo por defecto (`Mi alojamiento`)
para poder crear habitaciones y empezar a trabajar inmediatamente. El usuario
no selecciona propiedades en formularios, filtros ni listas: el alojamiento se
gestiona desde `Operaciones`, donde también se muestran categoría, ubicación,
habitaciones totales/libres y sus datos de contacto. La ubicación cartográfica
queda fuera del MVP hasta disponer de un flujo de dirección completo.
`property_id` se conserva únicamente como relación interna y compatibilidad
con los contratos existentes. Las futuras reservas externas apuntarán a las
habitaciones de este alojamiento, no a un selector multi-propiedad.

`Habitaciones` queda enfocada exclusivamente en el inventario de habitaciones;
`Bloqueos`, `Limpieza`, `Estancias`, `Accesos`, `Comunicaciones`, `Cobros` y
`Calendario` resuelven siempre el mismo contexto operativo.

## Contrato funcional de navegación

Las vistas se sirven dentro de `admin.php`; HTMX solicita los fragmentos a
`router.php` y conserva el historial administrativo. Los enlaces de navegación
tienen `href` real y los formularios declaran método y destino, por lo que una
ausencia puntual de HTMX no deja CTAs inertes. Las acciones ejecutadas desde
Operaciones o Llegadas/salidas tienen aliases declarados para devolver el
resultado a la misma superficie, manteniendo los permisos de su dominio.

`tools/functional_contract_test.php` comprueba que cada vista y acción
referenciada existe en `manifest.json`, que las mutaciones tienen fallback POST
y que no se introduce navegación HTMX basada únicamente en botones.

## Agenda por habitación

`Operaciones` es la agenda principal del alojamiento: representa catorce días
por habitación, reservas en verde y bloqueos operativos en rojo. Cada hueco libre abre
`Nueva reserva` con habitación y noche precompletadas; una banda de reserva
abre su ficha operativa en el slideover existente. No se crea una ruta, acción
ni permiso nuevos: la agenda reutiliza la lectura de calendario y los contratos
de Estancias/Bloqueos.

Los bloqueos `scheduled` y `active` hacen la habitación no disponible en el
FullCalendar y en la agenda; los bloqueos cerrados o cancelados no se
proyectan. El listado permite editar o eliminar un bloqueo tras confirmación;
al guardarlo correctamente el modal CorePines se cierra y vuelve al listado.

## Contrato UIX y listados operativos

Las superficies operativas principales reutilizan `CoreListV2` con búsqueda,
orden y paginación procesados en servidor. Sus formularios navegan por HTMX
contra `router.php`, actualizan `#main-content`, conservan `HX-Push-Url` y, por
tanto, participan en la barra superior de progreso del CRM sin recarga fuerte.
La fila activa mantiene feedback de hover y foco mediante tokens `ThemeV2`.

Este contrato se aplica a Habitaciones, Bloqueos, Limpieza, Reservas, Cobros,
plantillas de Comunicación y a los tres inventarios de Accesos. Los listados
contextuales de enlaces de cobro de una reserva, las últimas 20 entregas y los
últimos 12 eventos técnicos son ventanas breves deliberadas: usan la misma
composición visual, pero no muestran controles de búsqueda o paginación que no
aportarían valor operativo.

`Accesos` compone sus campos y botones nativos con CoreForm, usa CoreSelect y
CorePines para controles y modales, y delega los inventarios en CoreListV2.
La vista conserva lectura con `hospitality_ops_accesos.ver`, pero solo publica
formularios y acciones mutables con `hospitality_ops_accesos.gestionar`, igual
que el manifiesto y los guards de acciones. No cambian rutas, métodos, nombres
de campo, payloads ni destinos HTMX.

## Reserva manual

`Estancias` mantiene el listado como vista principal. `Nueva reserva` abre un
espacio de trabajo de ancho completo: formulario a la izquierda y un
FullCalendar auxiliar a la derecha, con semana horaria por defecto y alternativa
de mes completo. Al elegir la habitación, el calendario muestra sus reservas y
bloqueos; los campos de fecha/hora y el bloque provisional permanecen
sincronizados al hacer clic, arrastrar, mover o redimensionar. El formulario
solicita habitación, huéspedes CRM e intervalo; precio y estado administrativo
permanecen como datos opcionales.

Toda reserva tiene un huésped principal y cero o más acompañantes, siempre como
clientes CRM. El principal se busca por nombre, email o DNI/NIE; el alta
contextual reutiliza el formulario completo de Clientes y permite añadir tanto
al principal como a los acompañantes sin abandonar la reserva. La relación
operativa se guarda en `res_reservation_guests`; `adults` conserva el total
derivado para compatibilidad con la ocupación de Habitaciones. El total se
valida contra `capacity_max`; no es un campo libre que pueda diferir de los
huéspedes registrados.

Esta relación operativa no sustituye al viajero legal de HOS-100. Cuando haya
menores, el expediente legal posterior deberá recoger el adulto responsable y
su parentesco, además de las reglas de identificación y firma. Una reserva
confirmada conserva el flujo existente de provisión TTLock. La disponibilidad
se valida como intervalo de fecha y hora: no pueden solaparse dos reservas
operativas de una habitación, aunque se creen o editen simultáneamente. La
salida exacta de una estancia puede coincidir con la entrada de la siguiente.

El cron unificado compara las llegadas previstas con la hora actual de cada
alojamiento. Si una reserva sigue sin `actual_checkin_at` tras su hora de
llegada, crea una alerta urgente e idempotente mediante `core_notify` para los
administradores activos (o el staff activo con correo si no hay administrador)
y utiliza el transporte de correo Core. El botón `Llegadas y salidas` muestra
el resumen diario `L`legadas, `S`alidas y `R`etrasos; el retraso no cambia por
sí mismo el estado de la reserva.

Fuera de esta fase:
- cobros completos,
- documentos/firma,
- integraciones con canales.

## MVP de accesos TTLock

El flujo operativo no necesita un servicio Python separado: usa el adaptador del
modulo, el cron unificado y los webhooks/avisos del CRM.

1. En `Accesos > Configuración`, abrir `Gestionar configuración` y guardar Client ID, Client Secret, usuario y contraseña TTLock. La contraseña se introduce normalmente; el módulo calcula y guarda cifrado el MD5 que exige la API. Los secretos persisten en `res_module_settings`, nunca se vuelven a mostrar y el hash MD5 legado sigue siendo compatible.
2. En el bloque independiente `Pruebas y sincronización`, probar la conexión con los valores persistidos. Esta prueba no vuelve a solicitar ni modifica la contraseña.
3. Importar cada lock y asignarle un rol: `Puerta principal`, `Puerta
   intermedia` o `Habitación`.
4. Crear una estancia confirmada con fecha y hora de entrada/salida.
5. El modulo genera un único PIN de seis dígitos y lo registra en los tres
   locks activos de la propiedad/habitación.
6. Check-out o cancelación revoca los tres identificadores remotos. Si TTLock
   falla, la interfaz muestra la incidencia y el cron reintenta la operación.

El PIN nunca se muestra en la lista de paquetes: el paquete conserva su hash y
los últimos cuatro dígitos en el resumen visual, mientras la credencial local
mantiene el valor necesario para las plantillas de comunicación existentes. La
acción de generación es idempotente frente a una respuesta remota perdida,
reconciliando primero por PIN/etiqueta antes de crear otro acceso.

La cuenta europea usa `https://euapi.ttlock.com`; `euopen.ttlock.com` es el
portal de gestión y documentación, no el host de las llamadas API.

## Contrato funcional y legal de recepción y SES.HOSPEDAJES

### Estado y límite

Contrato `HOS-000` revalidado y aprobado para diseño técnico el 2026-08-12.
Caracteriza el producto y las
fuentes públicas vigentes, pero no sustituye asesoramiento jurídico ni la
documentación técnica autenticada de SES.HOSPEDAJES.

Este documento autoriza `HOS-100` solo en desarrollo/no producción y con las
exclusiones indicadas en la compuerta final. No autoriza nuevas vistas, envíos
al Ministerio ni tratamiento de datos completos del medio de pago.

### Decisiones adoptadas

1. **Alojamiento:** conservar un único alojamiento operativo por tenant y
   mantener `property_id` como relación interna compatible.
2. **Supuesto legal y SES:** tratar el producto Hotel como actividad
   profesional del Anexo I-A. Construir primero registro completo y cola
   auditable con envío asistido. El adaptador automático permanecerá
   desactivado hasta disponer de alta, credenciales de prueba y especificación
   técnica vigente obtenida desde la cuenta oficial.
3. **Perfiles:** separar en la evolución del módulo `recepción`, `dirección` y
   `limpieza`. Recepción captura y verifica viajeros; dirección administra
   establecimiento, credenciales, auditoría y excepciones; limpieza solo ve y
   cambia el estado operativo de habitaciones.
4. **Validación:** la delegación del usuario cierra la decisión de producto y
   el maintainer senior responde del diseño técnico. Una asesoría o DPO externa
   debe validar base jurídica, información al interesado, retención, firma y
   datos de pago antes de preproducción; ingeniería no suplanta esa función.
5. **Datos de pago e identidad:** no persistir copias de documentos, CVV,
   PAN/IBAN completos ni caducidad de tarjeta. La identificación de pago
   exigible se resolverá después con Payments Core/proveedor y el contrato SES
   autenticado, nunca copiando secretos a Hospitality.

Los permisos actuales `ver`/`gestionar` no implementan todavía esta separación.
La matriz de roles es una decisión de producto para una entrega posterior, no
un cambio de manifiesto dentro de `HOS-000`.

### Registro de decisiones de arquitectura

| Decisión | Alternativa descartada | Trade-off aceptado | Disparador de revisión |
| --- | --- | --- | --- |
| Un alojamiento profesional por tenant | Multi-alojamiento desde el inicio | Menos flexibilidad a cambio de contexto, permisos y operación simples | Primer cliente contratado que necesite varios establecimientos en un tenant |
| Viajero legal separado de cliente CRM | Ampliar `clients` o copiar su ficha | Más entidades, pero evita convertir el CRM comercial en libro-registro | Contrato core público que publique una entidad legal equivalente |
| Outbox legal propia y agnóstica de proveedor | Reutilizar emails o llamar SES dentro del check-in | Persistencia adicional a cambio de idempotencia, trazabilidad y recuperación | Contrato oficial que imponga otra semántica transaccional |
| Envío asistido antes de automático | Automatizar con documentación inferida | Operación manual temporal a cambio de no enviar payloads inválidos | WSDL/esquema vigente, sandbox aceptado y credenciales del establecimiento |
| Tres perfiles con mínimo privilegio | Mantener solo `ver`/`gestionar` | Más permisos y pruebas, pero limpieza queda aislada de identidad y cobros | Modelo de roles transversal publicado por el core |
| Referencias PSP y datos enmascarados | Guardar PAN/IBAN/caducidad en el módulo | Puede requerir un flujo oficial complementario, pero reduce exposición y alcance PCI | Dictamen legal y esquema SES que exijan otra representación segura |

La arquitectura sigue siendo modular y local a `hospitality_ops`; no se crea
router, servicio de correo, sistema de pagos ni criptografía paralelos.

### Fuentes oficiales revalidadas

- [Real Decreto 933/2021, texto consolidado y Anexo I](https://www.boe.es/buscar/act.php?id=BOE-A-2021-17461),
  consultado el 2026-08-12. El BOE muestra como última actualización publicada
  el 2021-10-27.
- [Ministerio del Interior: Hospedajes y Alquiler de Vehículos](https://www.interior.gob.es/opencms/es/servicios-al-ciudadano/hospedajes-y-alquiler-de-vehiculos/),
  consultado el 2026-08-12. Incluye FAQ actualizada el 2025-04-09.
- [Sede electrónica: información de Hospedajes](https://sede.interior.gob.es/portal/sede/informacion_hospedajes),
  consultada el 2026-08-12. Confirma que el registro entrega credenciales para
  el procedimiento automático mediante Servicio Web.
- [Sede electrónica: trámites de Hospedajes](https://sede.interior.gob.es/portal/sede/tramites?codAgrupacion=Hospedajes),
  consultada el 2026-08-12.
- [AEPD: no solicitar copia del DNI o pasaporte en hospedajes](https://www.aepd.es/prensa-y-comunicacion/notas-de-prensa/aepd-informa-de-que-no-esta-permitido-solicitar-copia-dni-o-pasaporte-en-hospedajes),
  publicada el 2025-06-17.

No se localizó una especificación técnica pública y versionada del Servicio
Web. Antes de diseñar su adaptador se debe aportar desde el área autenticada:
versión/fecha, esquema o WSDL, operaciones, cardinalidades, catálogos, entorno
de pruebas, autenticación, códigos de error y reglas de idempotencia. Las
credenciales no se incorporarán a este documento ni al repositorio.

### Reglas normativas que gobiernan el diseño

- El hotel es sujeto obligado profesional y debe registrar entidad y
  establecimiento antes de iniciar la actividad. La comunicación se realiza
  antes de diez días desde los trámites administrativos y, en todo caso, antes
  del ejercicio efectivo; los cambios requieren nueva comunicación.
- Reserva o formalización, cancelación e inicio del servicio generan
  comunicaciones inmediatas y, como máximo, dentro de 24 horas. La asignación
  exacta de campos a cada mensaje depende del esquema oficial autenticado.
- Toda persona mayor de 14 años firma su parte de entrada. Los datos de menores
  de 14 años los proporciona el adulto acompañante. Si hay menores debe
  registrarse la relación o título que legitima la responsabilidad.
- El establecimiento responde de que los datos coincidan con el documento o
  sistema de identidad exhibido o facilitado.
- El registro informático profesional se conserva tres años desde la
  finalización del servicio.
- Se capturan los datos exigidos, no una imagen completa del DNI o pasaporte.
  La AEPD considera esa copia excesiva; la verificación presencial puede ser
  visual y la remota requiere un mecanismo proporcionado evaluado por el
  responsable del tratamiento.
- No se almacena CVV. El tratamiento de número de tarjeta, IBAN, titular y
  caducidad queda bloqueado hasta que asesoría/DPO y seguridad definan una
  solución compatible con el Anexo I, minimización y obligaciones de pago.
- El parte y la firma no se presentarán como firma avanzada o cualificada sin
  un contrato legal y técnico específico.

### Matriz oficial de datos para actividad profesional

Leyenda de momentos:

- `ALTA`: registro de entidad/establecimiento antes de operar y ante cambios.
- `RES`: reserva o formalización y sus modificaciones.
- `CAN`: anulación.
- `INI`: inicio efectivo del alojamiento/check-in.
- `FIN`: fin del servicio, desde el que se computa la conservación de tres
  años para el registro de usuarios.

La columna de obligatoriedad refleja la fuente pública. La cardinalidad y los
catálogos técnicos permanecen pendientes del esquema autenticado de SES.

| Campo oficial Anexo I-A | Captura operativa | Obligatoriedad pública | Responsable | Conservación y envío |
| --- | --- | --- | --- | --- |
| Empresa · nombre o razón social | ALTA/configuración | Anexo I-A.1 | Dirección | Mantener vigente; comunicar ALTA/cambio |
| Empresa · CIF/NIF | ALTA/configuración | Anexo I-A.1 | Dirección | Mantener vigente; comunicar ALTA/cambio |
| Empresa · municipio | ALTA/configuración | Anexo I-A.1 | Dirección | Mantener vigente; comunicar ALTA/cambio |
| Empresa · provincia | ALTA/configuración | Anexo I-A.1 | Dirección | Mantener vigente; comunicar ALTA/cambio |
| Empresa · teléfono fijo y/o móvil | ALTA/configuración | Anexo I-A.1; alternativa exacta pendiente de esquema | Dirección | Mantener vigente; comunicar ALTA/cambio |
| Empresa · correo electrónico | ALTA/configuración | Anexo I-A.1; cardinalidad pendiente | Dirección | Mantener vigente; comunicar ALTA/cambio |
| Empresa · web | ALTA/configuración | Anexo I-A.1; disponibilidad/cardinalidad pendiente | Dirección | Mantener vigente; comunicar ALTA/cambio |
| Empresa · URL del anuncio | ALTA/configuración | Anexo I-A.1; si existe, pendiente de esquema | Dirección | Mantener vigente; comunicar ALTA/cambio |
| Establecimiento · tipo | ALTA/configuración | Anexo I-A.2 | Dirección | Mantener vigente; comunicar ALTA/cambio |
| Establecimiento · denominación | ALTA/configuración | Anexo I-A.2 | Dirección | Mantener vigente; comunicar ALTA/cambio |
| Establecimiento · dirección completa | ALTA/configuración | Anexo I-A.2 | Dirección | Mantener vigente; comunicar ALTA/cambio |
| Establecimiento · código postal | ALTA/configuración | Anexo I-A.2 | Dirección | Mantener vigente; comunicar ALTA/cambio |
| Establecimiento · localidad y provincia | ALTA/configuración | Anexo I-A.2 | Dirección | Mantener vigente; comunicar ALTA/cambio |
| Viajero · nombre | RES si se conoce; completar/verificar en INI | Anexo I-A.3 | Recepción | Registro hasta FIN + 3 años; RES/CAN/INI según esquema |
| Viajero · primer apellido | RES si se conoce; completar/verificar en INI | Anexo I-A.3 | Recepción | Registro hasta FIN + 3 años; RES/CAN/INI según esquema |
| Viajero · segundo apellido | RES si se conoce; completar/verificar en INI | Condicionado a que exista; catálogo técnico pendiente | Recepción | Registro hasta FIN + 3 años; RES/CAN/INI según esquema |
| Viajero · sexo | RES si consta; verificar en INI | FAQ: cuando conste en el documento o lo aporte la persona | Recepción | Registro hasta FIN + 3 años; RES/CAN/INI según esquema |
| Viajero · número de identidad | Completar/verificar en INI; antes si el canal es fiable | Anexo I-A.3 | Recepción | Registro hasta FIN + 3 años; nunca copia completa del documento |
| Viajero · número de soporte | Completar/verificar en INI | Anexo I-A.3; aplicabilidad por documento pendiente de esquema | Recepción | Registro hasta FIN + 3 años; nunca imagen del documento |
| Viajero · tipo de documento | Completar/verificar en INI | DNI, documento UE/pasaporte según FAQ; catálogo SES pendiente | Recepción | Registro hasta FIN + 3 años; RES/CAN/INI según esquema |
| Viajero · nacionalidad | RES si se conoce; completar/verificar en INI | Anexo I-A.3 | Recepción | Registro hasta FIN + 3 años; catálogo SES pendiente |
| Viajero · fecha de nacimiento | RES si se conoce; completar/verificar en INI | Anexo I-A.3 | Recepción | Registro hasta FIN + 3 años; determina reglas de menor/firma |
| Viajero · dirección habitual | RES si se conoce; completar en INI | Anexo I-A.3 | Recepción | Registro hasta FIN + 3 años; acceso restringido |
| Viajero · localidad habitual | RES si se conoce; completar en INI | Anexo I-A.3 | Recepción | Registro hasta FIN + 3 años; catálogo pendiente |
| Viajero · país de residencia habitual | RES si se conoce; completar en INI | Anexo I-A.3 | Recepción | Registro hasta FIN + 3 años; catálogo pendiente |
| Viajero · teléfono fijo | RES/INI | Anexo I-A.3; combinación técnica pendiente | Recepción | Registro hasta FIN + 3 años; no usar con fines incompatibles |
| Viajero · teléfono móvil | RES/INI | FAQ: puede suplir ausencia de email; regla técnica pendiente | Recepción | Registro hasta FIN + 3 años; no usar con fines incompatibles |
| Viajero · correo electrónico | RES/INI | FAQ: si no existe basta móvil; regla técnica pendiente | Recepción | Registro hasta FIN + 3 años; no implica consentimiento comercial |
| Número de viajeros | RES y recalcular en INI | Anexo I-A.3 | Recepción | Registro hasta FIN + 3 años; RES/CAN/INI según esquema |
| Parentesco/título respecto de menores | RES si se conoce; verificar en INI | Obligatorio cuando haya menores | Recepción | Registro hasta FIN + 3 años; acceso restringido |
| Contrato · número de referencia | Crear en RES | Anexo I-A.4 | Sistema/recepción | Registro hasta FIN + 3 años; RES/CAN/INI según esquema |
| Contrato · fecha | Crear en RES | Anexo I-A.4 | Sistema/recepción | Registro hasta FIN + 3 años; RES/CAN/INI según esquema |
| Contrato · firmas | Parte en INI; evidencia según política aprobada | Anexo I-A.4 y art. 4 para mayores de 14 años | Viajero/recepción | Registro hasta FIN + 3 años; formato/evidencia por validar |
| Ejecución · fecha y hora de entrada | Plan en RES; efectiva en INI | Anexo I-A.4 | Recepción/sistema | Registro hasta FIN + 3 años; comunicar actualización |
| Ejecución · fecha y hora de salida | Plan en RES; efectiva al cierre | Anexo I-A.4 | Recepción/sistema | Registro hasta FIN + 3 años; comunicar actualización si procede |
| Inmueble · dirección completa | Derivar del alojamiento en RES/INI | Anexo I-A.4 | Sistema/dirección | Snapshot de transacción hasta FIN + 3 años |
| Inmueble · número de habitaciones | Derivar del alojamiento en RES/INI | Anexo I-A.4 | Sistema/dirección | Snapshot de transacción hasta FIN + 3 años |
| Inmueble · conexión a Internet | ALTA; derivar en RES/INI | Anexo I-A.4 | Dirección/sistema | Snapshot de transacción hasta FIN + 3 años |
| Pago · tipo | Al confirmar/conciliar pago | Anexo I-A.4 | Recepción/dirección | Bloqueado hasta decisión legal/técnica; FIN + 3 años si aplica |
| Pago · identificación del medio | Desde Payments Core/proveedor, sin CVV | Anexo I-A.4 | Sistema/dirección | Bloqueado: representación exacta y cifrado pendientes |
| Pago · titular del medio | Al confirmar/conciliar pago | Anexo I-A.4 | Recepción/dirección | Bloqueado: minimización y acceso pendientes |
| Pago · caducidad de tarjeta | Solo si el esquema oficial la exige al caso | Anexo I-A.4 | Sistema/dirección | Bloqueado: no diseñar almacenamiento antes de revisión |
| Pago · fecha | Al confirmar/conciliar pago | Anexo I-A.4 | Sistema | Registro hasta FIN + 3 años según decisión aprobada |

### Caracterización del flujo actual

| Momento | Implementación actual | Brecha legal/funcional |
| --- | --- | --- |
| Alojamiento | `res_properties` conserva el contexto operativo y `res_hospitality_operators`/`res_hospitality_establishments` separan titular y establecimiento; `hos_primary_property_id()` impone alojamiento único | El esquema existe, pero aún no hay servicio ni UI autorizada para mantener los datos legales o un alta SES |
| Reserva | `create_reservation.php`/`update_reservation.php` mantienen el contrato operativo; `res_stay_records` y `res_travelers` ya modelan expediente, viajeros y menores sin sustituir al cliente CRM | Los flujos actuales todavía no crean ni validan ese expediente y no existe evento SES |
| Modificación/cancelación | La edición actualiza la reserva; `cancel_reservation.php` cambia estado y revoca TTLock | No existe outbox de modificación/cancelación ni acuse/reintento SES |
| Check-in | `complete_checkin.php` cambia reserva y habitación, provisiona TTLock y puede enviar `checkin_ready` por email | No verifica expediente de todos los viajeros, parte, firma, plazo ni aceptación SES antes de completar |
| Check-out | `complete_checkout.php` cierra estado, manda habitación a limpieza y revoca accesos | No fija hora efectiva/documento final ni activa política de conservación/auditoría |
| Comunicaciones | `res_message_deliveries` registra emails de reserva/acceso con estados `pending/sent/failed` | Es mensajería al huésped; no puede reutilizarse como cola legal SES porque carece de payload/versionado/acuse/idempotencia propios |
| Cobros | `res_payment_links` concilia links con Payments Core y la reserva mantiene importes agregados | No representa los campos legales del medio de pago; no se deben copiar datos PCI desde el proveedor sin contrato aprobado |
| Permisos | Las vistas y actions usan `ver`/`gestionar` | Limpieza puede quedar expuesta a más superficie de la necesaria; falta mínimo privilegio por función |
| Auditoría | `res_compliance_audit_log` aporta la base append-only para accesos y mutaciones del expediente, además de los logs técnicos existentes | Falta instrumentar los futuros servicios de lectura/mutación y no existe auditoría de comunicaciones SES |

### Criterios de aceptación de las entregas posteriores

#### Datos y migraciones (`HOS-100`)

- Separar cliente CRM, reserva, viajeros, parte firmado y comunicaciones SES.
- Mantener MySQL/SQLite, instalaciones existentes y reservas actuales.
- Guardar snapshots inmutables versionados para la obligación legal sin usar
  la ficha CRM como libro-registro.
- Cifrar y enmascarar identidad, parentesco y datos de pago; no guardar copias
  de documentos ni CVV.
- Definir corrección auditada en lugar de editar silenciosamente evidencia ya
  comunicada.

#### Fundación de datos implementada (`HOS-100`, desarrollo)

Las instalaciones nuevas y las migraciones incrementales crean siete tablas
normalizadas sin cambiar `res_reservations`: operador, establecimiento,
expediente de estancia, viajeros, partes de entrada, snapshots de cumplimiento
y auditoría. Cliente CRM, reserva y viajero legal permanecen como entidades
distintas. La relación de un menor con su responsable es explícita y no se
guarda ninguna imagen o copia del documento.

Los atributos personales de identidad, contacto, residencia y parentesco
terminan en `_enc`. Su escritura debe usar
`hos_sensitive_encrypt_string()`, que compone la capacidad existente
`app_secret_encrypt_string()` pero rechaza su degradación a texto plano cuando
falta `APP_CRYPTO_KEY`. `hos_sensitive_decrypt_string()` rechaza valores no
cifrados. Esta capacidad core ya era dependencia de TTLock, pero todavía no
está catalogada como contrato público del framework; por tanto se documenta
como prerrequisito local y no se replica criptografía dentro del módulo.

`res_entry_forms`, `res_compliance_snapshots` y
`res_compliance_audit_log` son append-only: no tienen `updated_at`, conservan
hashes de integridad y las correcciones futuras deberán crear una nueva versión
que enlace la anterior. `retention_until`, `legal_hold_until` y `locked_at`
representan política y bloqueo; no ejecutan todavía un borrado automático.
`metadata_safe_json` queda reservado a contexto técnico sin PII; cualquier
evidencia sensible pertenece a un snapshot cifrado.

El modelo excluye CVV, PAN/IBAN completos, caducidad, copias documentales y
payloads específicos de SES. Tampoco concede acceso por sí mismo: enmascarado,
servicios con mínimo privilegio e instrumentación de auditoría son el siguiente
tramo obligatorio antes de exponer datos en una vista o action.

Pruebas reproducibles:

- `tools/compliance_schema_contract_test.php`: instalación limpia y migración
  SQLite, relaciones, idempotencia, cifrado fail-closed y snapshots canónicos.
- `tools/compliance_schema_mysql_contract_test.php`: certificación opcional en
  bases efímeras MySQL/MariaDB, activada con
  `HOSPITALITY_OPS_MYSQL_CERTIFY=1`; nunca abre la base configurada.

#### Recepción y check-in (`HOS-200`/`HOS-400`)

- Recepción puede completar todos los viajeros y distinguir menores.
- Cada mayor de 14 años deja evidencia de firma aprobada; el adulto aporta los
  datos y responsabilidad de menores de 14.
- El sistema muestra faltantes y bloquea o advierte según una política
  aprobada antes de check-in, sin depender de JavaScript.
- Limpieza opera habitaciones sin acceso a identidad, documentos, firma,
  cobros o payloads SES.

#### SES.HOSPEDAJES (`HOS-500`)

- Cada evento `reserva`, `modificación/cancelación` e `inicio` usa una clave
  idempotente y un payload versionado conforme al esquema autenticado.
- Se conservan hash, intento, operador, fecha límite, respuesta sanitizada y
  acuse/rechazo sin imprimir datos completos en HTML, URL, log o notificación.
- Una caída o rechazo deja trabajo accionable y reintentable; nunca simula una
  aceptación.
- Producción permanece desactivada hasta una prueba aceptada por el sistema
  oficial y una autorización documentada del establecimiento.

### Compuerta para cerrar HOS-000

- [x] Producto/ingeniería aprueban las decisiones mediante delegación expresa
  del usuario al maintainer senior.
- [ ] Asesoría/DPO aprueba la matriz, la información al viajero, la firma, la
  retención, la verificación de identidad y el tratamiento de datos de pago.
- [ ] Se aporta la especificación técnica autenticada vigente del Servicio Web
  y credenciales exclusivas de sandbox/prueba fuera del repositorio.
- [x] El producto objetivo se limita a un alojamiento profesional en España.
- [ ] Se valida si la representación exigida del medio de pago puede resolverse
  mediante Payments Core/proveedor sin persistir datos prohibidos o excesivos.

Se permite ejecutar `HOS-100` en desarrollo para viajeros, menores,
verificación sin copia documental, partes, firma, snapshots, auditoría y
retención. Quedan bloqueados los datos completos de pago, la serialización y el
envío SES, `HOS-200` y cualquier activación productiva hasta completar sus
compuertas.
