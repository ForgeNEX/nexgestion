# Hospitality Ops · PMS de recepción y cumplimiento en España

## Estado

`HOS-000` cerrado para decisión de producto/ingeniería el 2026-08-12. La
operación PMS básica sigue avanzando en desarrollo: reservas con intervalos de
fecha/hora, huéspedes CRM, bloqueos, agenda por habitación, TTLock y avisos de
llegada están implementados y verificados. `HOS-100` conserva su fundación de
datos certificada en MySQL/SQLite, mientras la capa de acceso, enmascarado y
servicios permanece pendiente. La matriz y la caracterización están preparadas en
`modules/hospitality_ops/README.md#contrato-funcional-y-legal-de-recepción-y-seshospedajes`;
se autoriza `HOS-100` únicamente en desarrollo/no producción y sin datos
completos del medio de pago ni serialización SES. Integración automática y
producción siguen bloqueadas por revisión legal/DPO, contrato autenticado,
credenciales del titular y sandbox oficial. El trabajo funcional continúa sin
presentar el CRM como canal de comunicación SES hasta superar esas compuertas.

## Objetivo

Evolucionar `modules/hospitality_ops` desde su mini-PMS actual hasta una
operación básica de alojamiento utilizable desde recepción: reservas,
viajeros, entrada/salida, habitaciones, limpieza, cobros y comunicaciones, con
registro documental y una integración auditable con SES.HOSPEDAJES.

El software debe ayudar a cumplir la obligación, pero no se declarará
“cumplimiento legal garantizado” sin validación jurídica/DPO y una prueba
aceptada contra el sistema oficial vigente.

## Ficha de alcance

- Clasificación: cambio estructural; cruza datos, permisos, UI, migraciones,
  comunicaciones, seguridad e integración externa.
- Capacidad existente a reutilizar: reservas y habitaciones `res_*`, guard de
  actions, calendario, CoreListV2, CorePines/CoreSelect/CoreMask/CoreFilePond,
  correo, notificaciones, Payments Core, cron y documentación local.
- Decisión: componer y extender el módulo; no crear otro PMS, router, runtime de
  correo, sistema de pagos o servicio paralelo.
- Paths permitidos durante la ejecución: `modules/hospitality_ops/**`, sus
  pruebas, migraciones y documentación local. El manifiesto solo cambia cuando
  cada nueva vista/action tenga contrato y prueba.
- Paths excluidos por defecto: `router.php`, `admin.php`, `src/**`, otros
  módulos y APIs públicas del core. Una carencia transversal se documentará y
  se detendrá antes de ampliar autoridad.
- Comportamiento a preservar: alojamiento único por tenant; rutas, permisos,
  payloads y aliases actuales; navegación HTMX con fallback; contratos TTLock;
  reservas y datos existentes; dialectos MySQL/SQLite.
- Antes de implementar: aislar el trabajo en una rama dedicada sin arrastrar o
  sobrescribir los cambios ajenos actualmente presentes en el worktree.

## Línea base comprobada

El módulo ya cubre alojamiento, habitaciones, reservas manuales, calendario,
llegadas/salidas, bloqueos, limpieza, accesos TTLock, enlaces de cobro,
plantillas y mensajes. Tiene guards, pruebas contractuales y navegación
operativa unificada bajo `Hospedaje`.

Hitos operativos cerrados desde la línea base:

- Reservas con huésped principal y acompañantes CRM, búsqueda por DNI/NIE y
  alta contextual de clientes sin abandonar el formulario.
- Disponibilidad por intervalo completo de fecha/hora, con segunda
  comprobación bajo bloqueo de habitación para evitar carreras; las estancias
  contiguas siguen permitidas.
- Agenda de catorce días por habitación y FullCalendar de reservas; bloqueos
  `scheduled`/`active` se muestran en rojo como indisponibilidad y se liberan
  al cerrar, cancelar o eliminar el bloqueo.
- Check-in adelantado que conserva la planificación y adelanta la ventana
  TTLock; paquetes con una cadena configurable de puertas y un único PIN.
- Ficha operativa de reserva, entrega protegida de PIN, correo/WhatsApp,
  check-in/out y alertas de llegada retrasada por `core_notify` y correo Core.

Brechas confirmadas en el barrido inicial:

- `res_reservations` solo representa un huésped principal mediante nombre,
  email, teléfono y un contador; no existe entidad individual de viajeros.
- No se recogen documento/soporte, nacionalidad, nacimiento, residencia,
  parentesco de menores ni firma individual.
- No existe libro-registro, cola de comunicaciones, acuse, reintento o
  auditoría de SES.HOSPEDAJES.
- Los permisos se reducen principalmente a `ver/gestionar`; no separan
  recepción, dirección, limpieza y configuración sensible.
- El cierre financiero de la reserva, folio básico y saldo conciliado siguen
  incompletos.
- El smoke autenticado/visual y la prueba física TTLock continúan pendientes.

## Decisiones adoptadas

1. Un único alojamiento profesional por tenant; `property_id` se preserva como
   relación interna y el multi-alojamiento solo se reconsiderará ante un caso
   comercial real.
2. Registro completo + outbox legal auditable + envío asistido. El adaptador
   directo no se diseña ni activa sin contrato autenticado, sandbox y
   credenciales externas al repositorio.
3. Perfiles `recepción`, `dirección` y `limpieza`; dirección concentra
   configuración sensible y excepciones, y limpieza no accede a viajeros,
   firmas, cobros ni SES.
4. La delegación del usuario cierra la aprobación de producto/ingeniería. La
   revisión legal/DPO es una compuerta de preproducción que no puede sustituir
   el equipo técnico.
5. Hospitality no persistirá copias de documentos, CVV, PAN/IBAN completos ni
   caducidad de tarjeta. Los campos de pago exigibles quedan fuera de `HOS-100`
   hasta resolverlos con Payments Core/proveedor, contrato SES y asesoría.

## Entregas

### HOS-000 · Contrato funcional y legal vigente

- [x] Revalidar BOE, Ministerio del Interior, FAQ y disponibilidad pública de
  la especificación técnica de SES.HOSPEDAJES en la fecha de ejecución.
  - [x] Fuentes públicas oficiales revalidadas el 2026-08-12.
  - La especificación técnica autenticada no es pública; queda como compuerta
    de `HOS-500` y de producción, no como dato inventado por `HOS-100`.
- [x] Construir la matriz campo oficial → momento de captura → obligatoriedad →
  responsable → retención → envío, diferenciando reserva, cancelación e inicio
  del alojamiento. Aprobada para diseño técnico; revisión legal/DPO pendiente
  antes de producción.
- [x] Caracterizar los flujos actuales y fijar criterios de aceptación sin
  tocar código.

Verificación: matriz aprobada por producto/ingeniería. La asesoría/DPO y la
prueba oficial permanecen como compuertas de preproducción; ninguna obligación
se infiere solo desde nombres de campos.

### HOS-100 · Modelo de viajeros y registro documental

- [x] Diseñar migraciones MySQL/SQLite para viajeros por reserva, relación de
  menores, verificación de identidad, partes/firmas y snapshots inmutables de
  las comunicaciones.
- [x] Separar datos de empresa, establecimiento, reserva/transacción, estancia
  y viajero; no duplicar el cliente CRM como si fuera el libro-registro.
- [ ] Definir cifrado, enmascarado, acceso, auditoría y retención de tres años;
  no almacenar CVV ni datos completos de tarjeta sin decisión PCI/legal.
  - [x] Cifrado fail-closed, auditoría append-only, retención/legal hold y
    exclusión contractual de datos prohibidos en el esquema.
  - [ ] Enmascarado, servicios de acceso con mínimo privilegio y correcciones
    versionadas instrumentadas con auditoría.

Verificación: migración ida sobre instalación vacía y existente, integridad en
ambos dialectos y compatibilidad de todas las reservas actuales.

Alcance autorizado: viajeros, parentesco de menores, verificación sin copia de
documentos, partes/firmas, snapshots, auditoría y retención. Quedan excluidos
la serialización/envío SES y los datos completos del medio de pago. No se
introducirá criptografía propia: antes de persistir datos sensibles se debe
identificar y probar una capacidad de cifrado publicada por el framework.

### HOS-200 · Puesto de recepción y navegación accesible

- [ ] Prototipar una bandeja `Recepción` con llegadas, salidas, alojados,
  habitaciones no listas, saldos y comunicaciones legales pendientes.
- [ ] Reducir la navegación visible a destinos operativos y esconder
  configuración técnica según permiso, conservando todas las rutas existentes.
- [ ] Garantizar teclado, foco visible, etiquetas, errores asociados,
  contraste, objetivos táctiles y uso sin animación; HTMX debe ser mejora y no
  requisito.

Verificación: recorrido completo con teclado y lector semántico; smoke desktop
y tablet de recepción; ningún CTA depende solo de icono, color o JavaScript.

### HOS-300 · Reserva y operación hotelera básica

- [x] Cubrir reserva futura, edición, acompañantes CRM, bloqueos y detección
  de solapes de fecha/hora.
- [ ] Cubrir walk-in, no-show y cambio de habitación conservando trazabilidad
  y disponibilidad de TTLock.
- [x] Proyectar reservas y bloqueos sobre FullCalendar y la agenda por
  habitación; los bloqueos operativos impiden nuevas reservas y se expresan
  visualmente como indisponibilidad.
- [x] Permitir check-in adelantado conservando la reserva planificada y
  adelantando de forma controlada la ventana TTLock con la hora efectiva.
- [ ] Permitir extender una estancia con comprobación de solape y actualización
  o reemisión controlada de la ventana de acceso TTLock; queda fuera de la
  ficha operativa de acceso actual.
- [ ] Definir tarifas, impuestos/extras mínimos, depósito, folio/saldo y
  conciliación con Payments Core sin duplicar facturación.
- [ ] Mantener calendario como proyección y crear/vincular tareas reales para
  incidencias que requieran trabajo del staff.

Verificación: escenarios contractuales de reserva a checkout, incluidos
solape, capacidad, cambio de habitación, no-show, pago parcial y cancelación.

### HOS-400 · Check-in, parte y check-out

- [ ] Crear captura guiada de todos los viajeros, incluidos menores, con
  validación por edad/documento y relación con su acompañante adulto.
- [ ] Generar parte legible y recoger firma de cada persona mayor de 14 años,
  con evidencia de versión, fecha y responsable.
- [ ] Bloquear o advertir el check-in según la política aprobada cuando falten
  datos, firma, habitación limpia, saldo o acceso.
- [ ] Al checkout, cerrar folio, revocar acceso, marcar habitación para
  limpieza y conservar el registro sin mutaciones silenciosas.

Verificación: grupo con dos adultos y un menor, firma/evidencia, check-in,
checkout y reapertura solo mediante corrección auditada.

### HOS-500 · SES.HOSPEDAJES

- [ ] **Bloqueado.** No implementar ni activar envío, serialización o
  credenciales SES hasta recibir del titular el contrato autenticado del
  Servicio Web (esquema/WSDL, operaciones, catálogos y autenticación), sandbox
  y credenciales de prueba, además de revisión legal/DPO.
- [ ] Cuando se desbloquee: implementar cola idempotente por evento
  (`reserva`, `cancelación`, `inicio`) con estados
  pendiente/enviado/aceptado/rechazado/reintento.
- [ ] Cuando se desbloquee: registrar payload versionado, hash, intento,
  respuesta sanitizada, operador y plazo, sin exponer documentos o
  credenciales en logs/toasts.
- [ ] Cuando se desbloquee: ofrecer validación previa, envío/reintento manual,
  alerta antes de 24 h y recuperación ante caída, duplicado o rechazo de campo.

Verificación: dobles envíos no duplican comunicación; rechazo es accionable;
reintento conserva trazabilidad; prueba oficial aceptada antes de activar
producción.

### HOS-600 · Limpieza, incidencias y relevo de turno

- [ ] Consolidar estados de habitación y cola de limpieza derivados de
  check-in/out, bloqueos e incidencias.
- [ ] Añadir notas de turno y alertas accionables usando tareas/notificaciones
  del core cuando haya responsable y trabajo real.

Verificación: salida → habitación sucia → limpieza asignada → inspeccionada →
disponible, con permisos de limpieza sin acceso a documentos de viajeros.

### HOS-700 · Seguridad, privacidad y operación

- [ ] Aplicar mínimo privilegio, cifrado de secretos/datos sensibles,
  enmascarado por defecto, auditoría de lectura/mutación y política de borrado.
- [ ] Revisar Same-Origin/CSRF, XSS, SQL parametrizado, exportaciones, backups,
  logs, correo y almacenamiento documental.
- [ ] Documentar continuidad cuando SES, correo, Payments o TTLock no estén
  disponibles.

Verificación: pruebas negativas por rol y tenant; ningún documento completo
aparece en listas, HTML, URL, logs o notificaciones.

### HOS-800 · Verificación final

- [ ] Ejecutar lint PHP, manifiestos, auditorías de superficies/storage,
  contratos del módulo, migraciones MySQL/SQLite y `git diff --check`.
- [ ] Ejecutar smoke autenticado HTMX/no-JS, accesibilidad y viewport de
  recepción; prueba física TTLock separada de datos reales.
- [ ] Ejecutar sandbox/entorno oficial de SES.HOSPEDAJES y guardar evidencias
  de aceptación, rechazo y reintento.
- [ ] Actualizar `README.md`, `CHANGELOG.md` y `BITACORA.md`; ejecutar
  `graphify update .` tras los cambios de código.

## Definición de terminado

- [ ] Recepción completa una reserva, viajeros, partes, check-in y checkout sin
  recurrir a pantallas técnicas.
- [ ] Limpieza opera sin ver datos de identidad y dirección ve cobros,
  incidencias y cumplimiento.
- [ ] Las comunicaciones exigibles quedan dentro de plazo, con acuse o rechazo
  visible y reintento idempotente.
- [ ] La retención, firma, protección de datos y transmisión fueron validadas
  por responsables competentes y probadas contra el sistema oficial.
- [ ] No se rompen rutas, permisos, reservas, cobros, mensajes ni TTLock
  existentes.

## Fuentes oficiales de partida

- Real Decreto 933/2021, texto consolidado y Anexo I:
  https://www.boe.es/buscar/doc.php?id=BOE-A-2021-17461
- Ministerio del Interior, partes y registro documental:
  https://www.interior.gob.es/opencms/es/servicios-al-ciudadano/hospedajes-y-alquiler-de-vehiculos/partes-de-entrada-y-obligaciones-de-registro-documental/
- Sede electrónica del Ministerio, trámites de Hospedajes:
  https://sede.interior.gob.es/portal/sede/tramites?codAgrupacion=Hospedajes

Estas fuentes deben volver a consultarse al reanudar: los anexos y el
procedimiento técnico pueden cambiar.

## Siguiente paso exacto

Continuar `HOS-300` con walk-in, no-show y cambio de habitación, preservando
la disponibilidad horaria, el historial de la reserva y la ventana TTLock.
Después, retomar `HOS-100` para enmascarado, mínimo privilegio
`recepción`/`dirección`/`limpieza`, correcciones versionadas y auditoría
obligatoria. No incluir todavía UI legal, datos completos del medio de pago,
serialización SES ni migración productiva. Mantener `HOS-500` bloqueado hasta
contrato autenticado, sandbox, credenciales externas del titular y revisión
legal/DPO.
