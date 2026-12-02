# Potenciación de facturación en app_android_flutter

## Objetivo

Convertir `app_android_flutter` en el cliente operativo de facturación de
NexGestion, manteniendo el CRM como fuente única de verdad y dejando
`PROMPTS/facturas` como referencia temporal para UX, reglas de migración y
casos fiscales.

## Objetivo transversal de experiencia móvil

La app debe ser un cliente operativo sencillo y fiable desde teléfono o
tablet: permitir consultar, crear, editar y gestionar documentos sin que el
usuario tenga que conocer la infraestructura del CRM. Cada acción visible
debe respetar simultáneamente los permisos del usuario, el estado del
documento y los límites del contrato server-side.

### Principios de uso móvil

- Flujos orientados a una mano: listas con búsqueda/filtros, detalle en hoja
  inferior o pantalla dedicada y formularios divididos en secciones cortas.
- Controles táctiles de al menos 48 dp, teclado adecuado para cada campo,
  fechas seleccionables y ausencia de tablas con desplazamiento horizontal.
- Estados explícitos de carga, vacío, error recuperable, guardado, envío en
  cola y sincronización pendiente; nunca dejar al usuario sin confirmación.
- El CRM calcula totales, valida relaciones y decide el estado final. La app
  puede mostrar una estimación, pero no sustituye la respuesta del servidor.
- La interfaz oculta acciones no permitidas por capacidad, pero la seguridad
  real siempre se aplica en la API y en los servicios del CRM.

### Gestión según permiso, estado y límite

| Área | Consultar | Crear | Editar | Otras acciones y límites |
| --- | --- | --- | --- | --- |
| Facturas | `invoices:read` | Borradores con `invoices:write` | Solo `draft`; emitidas e incidencias fiscales son inmutables | Rectificativa R4 desde factura emitida; emisión, anulación y AEAT fuera de Flutter |
| Presupuestos | `proposals:read` | `proposals:write` | Solo borradores | Enviar/reintentar según estado y permiso; PDF lo genera el CRM |
| Gastos | `expenses:read` | `expenses:create` | `expenses:update` | Borrar solo con `expenses:delete`; líneas y total los recalcula el CRM |
| Clientes | `clients:read` | Según contrato específico futuro | Según contrato específico futuro | La app selecciona clientes canónicos; no crea una agenda local paralela |

Los límites de líneas, longitudes, importes, moneda, paginación, estados y
relaciones cliente/prospecto son límites del contrato del CRM. Flutter debe
presentarlos de forma comprensible y anticipar errores, pero nunca relajarlos
localmente.

## Alcance confirmado

- Facturas, clientes, gastos y presupuestos.
- Los borradores de factura enlazan con `clients.id` cuando el usuario elige un cliente del CRM; nombre y NIF quedan como snapshot del documento.
- App Flutter como vía de desarrollo futura y cliente para nuevos clientes.
- Facturas móviles inicialmente limitadas a consulta y borradores.
- Emisión, rectificación, anulación y entrega fiscal delegadas al CRM y se
  incorporarán después con contratos explícitos y permisos propios.
- POS, inventario local, licencias locales y procesos No Veri*Factu de
  `PROMPTS/facturas` quedan fuera de la app.

## Estado inicial auditado

- Se generó el grafo aislado en `PROMPTS/facturas/graphify-out/graph.json`.
- El grafo contiene 1.385 nodos y 2.055 aristas; sirve para localizar hubs,
  no sustituye la lectura semántica del código fiscal.
- Flutter ya lista facturas y crea borradores simples.
- El contrato staff de facturas no tiene detalle, líneas ni edición.
- El endpoint de alta móvil escribe directamente en `billing_invoices` y no
  reutiliza el servicio fiscal central.
- `flutter` y `dart` no están disponibles en el entorno actual; la
  compilación y verificación Flutter la ejecutará el responsable en local;
  este agente desarrolla y revisa estáticamente, pero no compila aquí.

## Referencia fiscal obligatoria

`PROMPTS/referencias/Verifactu-PHP-main` es la referencia externa para el
modelo VERI*FACTU y se debe consultar antes de ampliar el ciclo fiscal:

- separa registros de alta y registros de anulación;
- exige encadenamiento, huella y validación del registro antes del envío;
- modela rectificativas por sustitución (`S`) y por diferencias (`I`);
- representa el desglose fiscal por impuesto, no por línea comercial;
- recomienda factura rectificativa para corregir/anular una factura, no usar
  un registro de anulación como sustituto comercial.

El CRM conserva su propio adaptador bajo `src/Billing/Verifactu/Engine`, pero
las futuras capacidades móviles deben invocar los servicios y contratos del
CRM. No se copiará lógica fiscal desde NEXFactu ni se duplicará el motor.
Si se reutiliza código de la referencia MIT, se conservará su atribución y se
revisará el alcance de la licencia antes de distribuirlo.

## Plan por bloques

- [x] B1. Contrato común de borradores: servicio CRM, validación server-side,
  líneas, desglose IVA y lectura aislada por tenant.
- [~] B2. Cliente Flutter: modelo de factura, líneas, detalle, alta con varias
  líneas, estados de carga/error y pruebas widget/repository. Implementado el
  flujo base; falta validar con Flutter instalado.
- [~] B3. Presupuestos y gastos: converger modelos, detalle y UX con la misma
  composición de documentos, sin duplicar reglas. Presupuestos ya permiten
  editar borradores desde el contrato staff y gastos conservan sus líneas al
  editar; el envío de presupuestos devuelve y refleja `sent`; queda cerrar
  la UX compartida y revisar reintentos de entrega. Añadidos búsqueda,
  filtros locales, reintentos de detalle y reintento explícito del envío;
  queda validar el comportamiento final en dispositivo real.
- [~] B4. Rectificativas: analizar las ideas de NEXFactu (tipo, motivo,
  factura original, por diferencias) y exponer solo las modalidades soportadas
  por `VerifactuService`. Ya existe el flujo R4 por diferencias desde el
  detalle de Flutter, con edición de líneas, motivo R1–R5 y revisión antes de
  emisión; queda decidir el soporte real de sustitución y conectar el motivo
  con el contrato fiscal de emisión.
- [ ] B5. Emisión y entrega fiscal: contrato explícito, permisos, auditoría,
  PDF, cola y estados; no se activa hasta cerrar seguridad y pruebas.
- [ ] B6. Migración NEXFactu: ETL con IDs legacy, reconciliación y piloto; no
  se copia la base SQLite directamente.

- [~] T1. Cierre móvil transversal: aplicar el patrón lista → detalle →
  formulario a facturas, presupuestos y gastos; unificar estados, permisos,
  errores recuperables, confirmaciones y límites visibles. Añadidos búsqueda
  y filtros por estado/categoría, reintentos de detalle y decisión de edición
  de presupuestos basada en el estado recibido del CRM; queda la revisión
  integral en dispositivo real.

## Criterio de cierre de B1/B2

- El CRM valida y persiste el borrador mediante un único servicio.
- El cliente puede crear una factura con varias líneas y consultar su detalle.
- El total y el desglose IVA se calculan en servidor y son coherentes.
- Las facturas de otro tenant no aparecen en la respuesta.
- El contrato queda documentado y la app mantiene estados recuperables.
- Desde móvil cada documento muestra solo las acciones permitidas por
  capacidad y estado, y explica por qué una acción no está disponible.
- Los formularios son utilizables con teclado táctil, sin desbordamiento
  horizontal, y conservan los datos introducidos tras errores recuperables.
- Las acciones de envío muestran cola/resultado y permiten reintento explícito
  cuando el contrato lo admite.
- Las listas permiten localizar documentos por texto y acotar facturas,
  presupuestos o gastos por un filtro comprensible sin alterar la paginación
  ni los límites del CRM.
- Se ejecutan lint/tests PHP. La compilación y las pruebas Flutter las ejecuta
  el responsable del proyecto en local.
