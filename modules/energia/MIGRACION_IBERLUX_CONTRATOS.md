# Migración Iberlux: contrato, titular y liquidación

Este documento fija la equivalencia para la futura importación. No ejecuta ni autoriza una carga de datos: la importación empieza únicamente después de validar los escenarios operativos de alta, edición, cambio de estado, renovación y liquidación en `energia`.

## Orden de carga

1. Comercializadoras y tarifas, conservando el identificador Iberlux como referencia de importación.
2. Usuarios, gerencias y relaciones de cobertura, mediante una tabla explícita de equivalencias de usuarios.
3. Clientes del core y sus campos `energia` reutilizables. El IBAN del titular usa `iban_cliente` y el IBAN del suministro usa `iban_contrato`.
4. Contratos y relaciones de renovación. Las referencias se resuelven en una segunda pasada para no depender del orden de inserción.
5. Documentos, sucesos y liquidaciones históricas, conservando la procedencia y sin recalcular períodos ya cerrados.

Cada fase debe tener modo `dry-run`, informe de conflictos y una clave de idempotencia basada en el `id`/referencia de Iberlux. No se mezclan cargas de prueba con el tenant productivo.

## Plan futuro: paquete de traslado íntegro

La migración final no consultará Iberlux desde el tenant de NEXGestión. Se
realizará mediante un paquete cerrado y verificable: **Iberlux exporta → el
paquete se valida → un tenant nuevo importa**. De esta forma la salida es
auditable, repetible y equivale a lo que entra.

### Precondición de identidad

El tenant de destino se crea para este traslado y no contiene contratos de
Energía. El importador insertará explícitamente
`mod_energia_contratos.id = contratos.id` de Iberlux; por tanto, el contrato
`#12798` seguirá siendo `#12798` en NEXGestión. Antes de escribir, el
importador bloqueará la ejecución si detecta una colisión de ID o una secuencia
incompatible. Al terminar, reajustará los autoincrementos de todas las tablas
importadas al mayor identificador insertado.

Los identificadores de entidades del core que puedan existir durante el
bootstrap del tenant (por ejemplo usuarios) no se fuerzan si tienen riesgo de
colisión. Se preservan mediante una tabla explícita de equivalencias y por su
`legacy_iberlux_id`; las relaciones contractuales siempre se resuelven antes de
importar sucesos, documentos y liquidaciones. No se admite una renumeración
silenciosa de contratos.

### Contenido y ubicación del paquete

El código de exportación/importación vivirá en `modules/energia/tools/`, pero
**ningún dato de migración se guarda dentro del módulo**. Cada ejecución usa
rutas de `uploads/`:

```text
uploads/migrations/iberlux/<lote>/
  manifest.json
  data/<entidad>.jsonl
  documents_manifest.jsonl
  documents/contract/<id_iberlux>/<archivo>
  reports/preflight.json
  reports/dry-run.json
  reports/reconciliation.json
```

`manifest.json` declarará versión del formato, tenant/origen, fecha de corte,
conteos por entidad, hashes SHA-256 y esquema esperado. Los JSONL conservarán
el payload legado íntegro además de los campos normalizados. El paquete no
incluye contraseñas, tokens ni sesiones; los accesos de portal se recrean con
recuperación de contraseña.

### Documentación contractual

Cada archivo exportado tendrá en `documents_manifest.jsonl` su contrato de
origen, ruta original, nombre, MIME detectado, tamaño, hash SHA-256 y fechas.
El importador validará primero el manifiesto y después copiará el archivo a:

```text
uploads/media/contract/<id_iberlux>/<archivo>
```

También creará el registro correspondiente en `core_media` con
`entity_type=contract` y `entity_id=<id_iberlux>`. Así la carpeta que abre
elFinder y la que muestra el expediente son exactamente la misma, sin rutas
internas de Iberlux ni adjuntos huérfanos. Se rechazarán rutas relativas
inseguras, enlaces simbólicos, hashes erróneos y documentos sin contrato.

### Fases del importador

1. Validar paquete, versión de módulo/migraciones, integridad, IDs libres y
   permisos de escritura en `uploads/`.
2. Insertar catálogos, usuarios/equivalencias, gerencias, subgrupos y tarifas.
3. Insertar clientes, representantes, notas y datos sectoriales reutilizables.
4. Insertar contratos conservando su ID Iberlux, seguido de renovaciones y
   demás relaciones diferidas.
5. Importar documentos, incidencias, etiquetas, comentarios, cronología,
   comisiones históricas y liquidaciones cerradas sin recalcularlas.
6. Reajustar secuencias y emitir conciliación de filas, IDs, bytes, hashes y
   referencias antes de declarar el lote apto.

Todas las fases soportarán `dry-run`, checkpoints y reintentos idempotentes.
La carga real se ejecutará únicamente tras completar la matriz de aceptación y
aprobar explícitamente el informe de conciliación.

Antes de cualquier carga se ejecuta `modules/energia/tools/iberlux_contracts_preflight.py`. Es una auditoría estrictamente de lectura: produce un JSON con distribución y normalización de servicios/estados, referencias huérfanas, CUPS duplicados y cobertura de catálogos. Un informe con conflictos no bloquea el análisis, pero sí bloquea el inicio del importador hasta que se resuelvan los mapas de equivalencia. En particular, cualquier valor no nulo de `state_normalization` que resulte vacío debe convertirse en una decisión de catálogo antes del `dry-run`.

El preflight separa CUPS duplicados históricos de los duplicados que siguen dentro del pipeline abierto. Los primeros se preservan como contratos/renovaciones relacionados; los segundos deberán entrar en la cola de desbloqueos al importar, con su identificador Iberlux de origen, en vez de rechazarse o fusionarse automáticamente.

Las gerencias preservan además `tipo_pago`, `modo_comision` y `contratos_min`; su dirección, miembros y subgrupo de comercializadoras se reconstruyen sobre las relaciones explícitas de Energía, no sobre permisos globales heredados. Los roles de `usuario_gerencias` se conservan como `gerente`, `lider` o `miembro`; el rol no se reduce a permisos globales ni a una etiqueta libre.

## Proveedores

En la operativa Iberlux, «proveedor de energía» es el nombre de interfaz de una `comercializadora`; no existe una segunda tabla de proveedor de negocio que deba duplicarse. Por tanto se migra a `mod_energia_comercializadoras`, con sus tarifas, documentación, condiciones económicas y cuentas. Los proveedores de IA y los adaptadores del bot son infraestructura externa y quedan fuera de esta fase.

`comercializadoras.notificacion_email` de Iberlux es un indicador booleano y se carga en `notificacion_email_activa`; el destinatario opcional propio de NEXGestion vive por separado en `notificacion_email`. Así no se confunden ni se pierden los dos significados.

## Mapa del contrato

| Iberlux | Destino |
| --- | --- |
| `id`, `referencia_externa` | en tenant nuevo, `mod_energia_contratos.id` conserva el mismo ID; `legacy_iberlux_id` actúa además como trazabilidad/idempotencia y `referencia_externa` se preserva |
| `tipo_contrato` | `servicio` normalizado (`Luz`→`electricidad`, `Dual`→`mixto`, etc.) |
| tipo de cliente, CIF, razón social, nacionalidad, documento, nombre, apellidos, teléfono, email y nacimiento | ficha `clients` del core; Energia consume la identidad directamente y sólo conserva como custom field su clasificación sectorial |
| `tipo_suministro`, `tipo_suministro_gas` | columnas homónimas de `mod_energia_contratos` |
| `cups`, `cups_gas`, potencia, tarifas, comercializadoras | columnas del contrato y referencias al catálogo importado |
| dirección, segunda línea, código postal, ciudad y provincia | `datos_json` del suministro; las direcciones de gas además tienen columnas propias |
| direcciones de suministro, zona CTE, consumos y parámetros de control | `datos_json` del contrato; las direcciones de gas además tienen columnas propias |
| `zona_climatica`, `motivo_aislamiento`, superficie, año y consumos | `datos_json` sectorial de Energía; editables para CAES sin crear campos globales en `clients` |
| `iban` | `datos_json.iban_contrato`; nunca sobrescribe el `iban_cliente` del titular |
| `efactura` y `factura_electronica` | bandera operativa `factura_electronica`; se conserva además el valor bruto de `efactura` en la procedencia para no confundir los dos orígenes históricos |
| activación, cancelación, urgencia y fechas de entrada | columnas contractuales correspondientes |
| `renueva_contrato_id` | `renewed_from_contract_id`, resuelto en segunda pasada |
| `usuario_id` | `owner_user_id`, solo cuando exista equivalencia validada |
| `estado` | clave del catálogo `mod_energia_estados`; se normaliza antes de insertar |
| `mantenimiento`, cambios, factura electrónica, autoconsumo, CAES y notas | `datos_json` y expediente visual |
| `archivo_ruta` y adjuntos | repositorio documental del expediente y rutas en `datos_json.documentos` durante la importación |
| `created_at`, `updated_at`, `fecha_creacion` y urgencia | auditoría nativa, `legacy_fecha_creacion` y fechas operativas/`urgente_at` |
| `comision_pagada_comercializadora`, fecha de pago | columnas contractuales de carrier |
| `comisiones_config` | `mod_energia_comisiones_config`, con comercializadora, tarifa opcional, bruto Iberlux, notas, estado y `legacy_iberlux_id` |
| `comisiones_objetivos` | `mod_energia_comisiones_objetivos`, con los tramos de contratos, garantizado, comisión por contrato, bonus de mantenimiento y estado |
| `gerencia_tramos` | `mod_energia_comisiones_objetivos.gerencia_id`; el tramo de la gerencia prevalece sobre el global para su contrato |
| `gerencia_distribuciones` | regla de comisión de gerencia por tarifa, conservando en su procedencia bruto, mantenimiento y retenciones; no se recalcula una liquidación histórica desde ese catálogo |
| `gerencia_dist_gerentes` | regla fija por tarifa para el gerente indicado, con su `legacy_iberlux_id` y alcance de gerencia en la procedencia; se valida la equivalencia de usuario antes de activarla |
| `comisiones_reglas` | `mod_energia_comisiones_reglas`, con el alcance comercializadora/tarifa y beneficiario usuario o gerencia, tipo de cálculo, valor y mantenimiento |
| `contratos_comisiones` | `mod_energia_comisiones_historicas`, manteniendo beneficiario, período, regla, detalle de cálculo, importe y estado de pago sin recalcularlo |
| `incidencias` | `mod_energia_incidencias`, conservando contrato, motivo, prioridad, notas, apertura y resolución; `legacy_estado`, `legacy_prioridad` y `legacy_payload_json` preservan el valor exacto y el contexto legado sin degradarlo al ciclo operativo actual |
| `historial_incidencias` | eventos de cronología contractual con fecha, actor verificable, campo, valores anterior/nuevo y mensaje; el `legacy_iberlux_id` de la incidencia queda en el payload y permite reintentos idempotentes |
| `historial_contratos`, `historial_estados` y `contrato_comentarios` | `mod_energia_eventos`, manteniendo timestamp de origen, actor validado, mensaje y valores previos/nuevos dentro de `payload_json`; los comentarios se distinguen como evento de comentario, no se mezclan con notas de suministro |
| etiquetas de contrato | `mod_energia_etiquetas` y `mod_energia_contrato_etiquetas`; se preserva la relación many-to-many, se muestra mediante Tagify y se puede filtrar en tabla y Kanban |
| `valor_contrato_pagado`, `comision_pagada`, período/fecha de comisión | columnas de procedencia `legacy_*` y la comisión histórica correspondiente; no se infiere un reparto nuevo a partir de un booleano |
| ATR/bot (`atr_*`) | fuera de la operativa inicial; se preservarán como metadatos de procedencia, no como dependencia de negocio |

## Matriz de titular, representante y acceso

La auditoría de esquema de Iberlux identifica tres grupos que no pueden degradarse a texto dentro del contrato:

| Origen Iberlux | Destino y regla de carga |
| --- | --- |
| `clientes.notas` | nota nativa del cliente CRM con procedencia Iberlux; no se mezcla con las observaciones del suministro |
| `tipo_cliente` | campo personalizado reutilizable `clasificacion_energia` del cliente (`Residencial`, `Negocio`, `Industrial`, `Empresa`) |
| nacionalidad/NIE, documento, CIF, razón social y nacimiento | datos core del titular; la clasificación energética permanece como custom field propiedad de Energia |
| `representante_*` de cliente empresa | cliente persona relacionado mediante `client_representatives`; se busca primero por documento, se crea solo si no existe coincidencia y se conserva la relación empresa–representante |
| datos de portal de Iberlux | cuenta en `client_portal_accounts` del core. Se migra el estado y correo verificables; no se reutilizan contraseñas/tokens heredados: se fuerza recuperación de contraseña por seguridad |
| IBAN de cliente | `iban_cliente`, dato sensible de la ficha CRM. El detalle contractual debe mostrarlo separado del `iban_contrato` y marcar cuando la cuenta del suministro difiere |

La carga de representantes es una pasada posterior a los titulares, antes de contratos. Así una empresa puede conservar varios representantes y cada representante puede mantener su acceso al portal core, en vez de quedar reducido a un nombre en un campo libre.

El preflight de 2026-07-31 observó estados adicionales como `No firmado`, `Pendiente de firma`, `Contratado CAE`, `Puente`, `Pendiente de preevaluación`, `Titular incorrecto` y `Pendiente SMS`. La migración `20260731_000030_iberlux_legacy_statuses` los registra como claves configurables de Energía; el importador guardará además el texto original en la procedencia del contrato.

Los indicadores históricos de pago (`valor_contrato_pagado`, `comision_pagada`, período y fecha) no disparan liquidaciones nuevas: se guardan como procedencia de la carga y se concilian contra `mod_energia_comisiones_historicas`. Así se evita convertir un booleano legado en un pago contable nuevo.

Los tres catálogos de comisión quedan separados del histórico deliberadamente: se configuran en la vista V2 **Comisiones** y sirven para cálculos posteriores o para revisar escenarios. Nunca reescriben una liquidación materializada ni una comisión importada. La carga deberá conservar los `legacy_iberlux_id` de cada catálogo para poder repetirse sin duplicar reglas.

Durante el alta o edición de un contrato sin liquidar, la persona con permiso económico puede marcar **Aplicar catálogo al guardar**. Energía resuelve primero la configuración específica de tarifa y después la general de la comercializadora, copia el bruto como comisión estimada y deja su procedencia en el expediente. La aplicación es deliberadamente explícita: no sustituye una comisión manual ni modifica contratos ya incluidos en una liquidación.

La Calculadora vinculada al expediente muestra además una previsualización de reglas directas y del tramo objetivo mensual del comercial. Sigue la prioridad funcional de Iberlux —regla por tarifa, regla global de comercializadora y regla global— y explica el suplemento de mantenimiento. Es una lectura prospectiva del catálogo: el motor de liquidaciones conserva los importes que ya materializó como snapshots.

## Titular frente a suministro

Los campos de identidad y contacto de Iberlux (`nombre`, documento, teléfono, email, nacimiento, nacionalidad, CIF y razón social) se resuelven contra `clients` del core. El IBAN habitual también pertenece al perfil core; sólo la clasificación energética se crea mediante custom field con ownership `energia`. Ninguno de estos datos se duplica como fuente de verdad del contrato.

El tipo de cliente Iberlux (`Residencial`, `Negocio`, `Industrial`, `Empresa`) se carga como clasificación comercial en el campo reutilizable `clasificacion_energia`, propiedad de `energia`; no requiere modificar la semántica común de `clients`.

## Criterios de aceptación antes de importar

- Un contrato de luz, gas, dual, fibra, alarmas y CAES puede crearse, editarse y consultarse sin campos manuales externos.
- La vista avanzada y Kanban muestran los estados reales y se actualizan en vivo.
- Las renovaciones, vencimientos, desbloqueos, documentos y cronología no pierden el vínculo con el cliente.
- Una comercializadora y tarifa importadas son seleccionables y mantienen sus condiciones físicas.
- Los importes históricos solo aparecen en liquidaciones tras comprobar conciliación y permisos económicos.

### Recorrido de aceptación con usuarios Iberlux

La prueba de aceptación debe realizarse con datos de ensayo equivalentes a Iberlux y con, como mínimo, un comercial y un perfil de administración. No se habilita el importador mientras falle cualquiera de estos recorridos:

1. Buscar un titular existente o crearlo desde el alta de contrato. Comprobar que el **IBAN del cliente** permanece en su perfil y que el **IBAN del contrato** puede ser diferente para el suministro.
2. Dar de alta un suministro de luz y otro de gas, y un caso dual. Elegir comercializadora, tarifa, comercial y gerencia; el formulario debe limitar las comercializadoras al subgrupo autorizado por la gerencia.
3. Adjuntar documentación, guardar notas y avanzar el estado desde la ficha. La ficha debe mostrar datos técnicos, cliente, expediente, cronología y responsable sin abandonar el contrato; al activar o cancelar debe solicitar y registrar la fecha operativa correspondiente. Al abrir una incidencia se deben registrar motivo y prioridad; al resolverla, notas y estado de salida.
4. Abrir tabla avanzada, Kanban, vencimientos, renovaciones y desbloqueos en dos sesiones. Los cambios de estado, responsables y renovaciones deben reflejarse automáticamente; vencimientos y renovaciones conservan el filtro y la página seleccionada durante su refresco.
5. Crear una renovación desde un contrato vencido. La cadena padre-hijo debe quedar visible y el padre no debe volver a aparecer como pendiente de renovar.
6. Intentar un alta con CUPS o titular duplicado dentro del pipeline abierto. Debe abrirse la revisión de desbloqueo, no fusionarse ni eliminarse el expediente automáticamente.
7. Aplicar una configuración de comisión a un contrato sin liquidar y consultar la calculadora. Verificar que la previsualización es prospectiva y que no modifica una liquidación ni un pago histórico.
8. Entrar con el perfil comercial: puede consultar su alcance, pero no ve formularios para crear, editar, activar o reordenar estados. El perfil administrador sí puede configurarlos y el servidor mantiene la misma restricción.

El resultado se registra como una matriz de escenarios (servicio, rol, resultado, incidencia, evidencia). Solo después de tenerla completa se prepara un importador idempotente en modo `dry-run`; la ejecución real requiere una aprobación explícita de corte y copia de seguridad del tenant destino.

La plantilla ejecutable de esa matriz está en [`ACEPTACION_IBERLUX.md`](ACEPTACION_IBERLUX.md). Debe completarse con datos de ensayo anonimizados y las evidencias visuales correspondientes.

### Evidencia visual requerida

La aceptación no se cierra solo con pruebas de servidor. En un entorno local instalado se capturan, al menos, estas pantallas con datos de ensayo: alta de contrato (titular y suministro), detalle de contrato, vista avanzada filtrada, Kanban con estados heredados, vencimientos, desbloqueos, ficha de comercializadora, ficha tarifaria modal, gerencia y liquidación. Para cada una se verifica el tema V2, CTAs visibles según rol, pestañas/modales, selectores buscables, adjuntos y ausencia de errores de consola. Las capturas se guardan junto a la matriz como evidencia del corte; no incluyen IBAN, CUPS ni documentos reales.
