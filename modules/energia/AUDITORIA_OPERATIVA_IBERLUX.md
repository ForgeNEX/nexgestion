# Auditoría operativa Iberlux → Energía

Fecha de corte: 2026-08-01.

## Objetivo y límites

Esta auditoría no propone reconstruir Iberlux dentro de Nexgestión. Comprueba si
`modules/energia` ya permite ejecutar el trabajo diario centrado en contratos y
detecta únicamente capacidades ausentes, incompletas o desconectadas.

Quedan fuera de esta fase:

- la migración histórica de clientes, contratos, identificadores y documentos;
- bot, correo propio de Iberlux, Mercado Energético y otras utilidades auxiliares;
- copiar roles o reglas rígidas de Iberlux cuando el núcleo ya dispone de permisos
  granulares, notificaciones, archivos y componentes más potentes.

Los estados usados en esta auditoría son:

- **Conectado**: existe el flujo completo en código y sus piezas están enlazadas;
- **Incompleto**: existe, pero una regla operativa relevante no se aplica en todas
  las entradas;
- **Desconectado**: la información o configuración existe, pero no actúa como
  límite o regla efectiva;
- **Pendiente de aceptación**: hay implementación, pero todavía falta validarla
  con sesiones y escenarios reales en navegador.

## Conclusión ejecutiva

Energía ya cubre prácticamente todo el núcleo útil de Iberlux: alta multieservicio,
clientes, IBAN separado, comercializadoras y tarifas, gerencias, tabla avanzada,
Kanban, ficha contractual, incidencias, etiquetas, documentos, vencimientos,
renovaciones, desbloqueos, comisiones, liquidaciones, cronología, calendario,
calculadora y automatizaciones.

No se justifica abrir otro bloque amplio de construcción. Los huecos principales
son transversales:

1. **P0 — alcance contractual efectivo (implantado)**: la jerarquía y el permiso
   global explícito ya se resuelven como una autorización inmutable y fail-closed
   en vistas, acciones y documentos.
2. **P1 — reglas únicas de transición (implantado)**: ficha, tabla, Kanban,
   incidencias, acciones masivas y vencimiento automático consumen una misma
   operación transaccional y un catálogo de requisitos por estado.
3. **P1 — aceptación por perfiles**: existe código para casi todo el circuito, pero
   la matriz de aceptación aún no tiene evidencias con comercial, gerente,
   director, administración y perfil económico.

## Matriz de cobertura

| Área de trabajo Iberlux | Cobertura actual en Energía | Estado | Brecha o siguiente comprobación |
| --- | --- | --- | --- |
| Alta de luz, gas, dual, fibra, alarmas y CAES | El formulario cambia por servicio, usa catálogos de comercializadora/tarifa y conserva datos específicos. | Pendiente de aceptación | Ejecutar un alta válida y una inválida por servicio; comprobar que no aparecen ni se exigen campos ajenos. |
| Cliente titular | Buscador del cliente del núcleo, alta contextual y vínculo `client_id`; el IBAN del cliente vive en campos extensibles. | Conectado | Validar búsqueda por nombre, documento, teléfono y correo con datos de ensayo. |
| IBAN del cliente e IBAN del contrato | Se almacenan y presentan como conceptos independientes. | Conectado | Añadir prueba de regresión que impida volver a fusionarlos. |
| CUPS, potencia y dirección | Hay normalización/validación, geocodificación, zona CTE y visualización cartográfica. | Pendiente de aceptación | Probar CUPS y dirección válidos, inválidos y ambiguos; confirmar el comportamiento cuando el servicio no usa CUPS. |
| Comercializadoras por gerencia | Existe subgrupo `mod_energia_gerencia_comercializadoras`; el guardado rechaza una comercializadora no autorizada. | Conectado | Comprobar edición y renovación además del alta. |
| Tarifas dependientes de comercializadora | Catálogo y filtrado contextual disponibles en el formulario. | Conectado | Probar cada servicio y el cambio de comercializadora con una tarifa previamente seleccionada. |
| Vista avanzada | Búsqueda, filtros en vivo, periodos rápidos, KPIs filtrables, columnas, ordenación, paginación y refresco preservando interacción. | Conectado | Aceptación con volumen y dos perfiles de alcance distintos. |
| Kanban | Columnas configurables, tarjetas operativas, cambio de estado, menú contextual y alcance contractual efectivo. | Conectado | Los movimientos simples usan la transición común; los estados con motivo o fecha abren el expediente para completar sus datos. |
| Ficha del contrato | Resumen, suministro, cliente, gerencia, comercial, incidencias, cronología, archivos, fechas, renovaciones, comisiones, liquidaciones y alcance de fila. | Pendiente de aceptación | Validar la ficha con perfiles comercial, gerente, director y global. |
| Cronología y actores | Los eventos guardan actor, fecha, detalle y contexto; el actor se enlaza al perfil de usuario. | Conectado | Aceptar visualmente con altas, estados, incidencias, reasignaciones y archivos. |
| Documentación | FilePond resuelve la carga previa al alta y después se registra/gestiona en la carpeta contextual `uploads/media/contract/<id>` mediante elFinder/core media; el conector y la indexación consultan un hook genérico de autorización de entidad. | Pendiente de aceptación | Verificar apertura, listado informativo y escritura con un contrato propio y otro fuera de alcance. |
| Incidencias | Alta con motivo, prioridad y notas; resolución con estado de salida, evento y notificación. | Conectado | Ninguna entrada crea ya motivos provisionales; apertura, actualización y resolución forman parte de la transición contractual. |
| Etiquetas | Catálogo, asignación, cronología, filtros de tabla/Kanban y autorización de fila al guardar. | Conectado | Aceptar visualmente la edición desde el expediente. |
| Estados | Catálogo configurable, cambio desde ficha, tabla y Kanban, fechas operativas y eventos. | Conectado | El catálogo declara tratamiento, motivo, fecha, urgencia, política de pago y automatización para cada estado. |
| Acciones masivas | Cambio de estado o comercial, máximo de 100, comprobación de pertenencia a gerencia, evento por contrato y alcance inmutable. | Conectado | El lote comparte la transición y confirma todo o revierte todo; las alertas se emiten después del commit. |
| Vencimientos | Monitor con buscador, filtros reactivos, paginación, fecha comercial y cálculo por retrocomisión. | Conectado | Aceptar que los filtros y la página sobreviven al reemplazo HTMX. |
| Renovaciones | Relación padre-hijo, copia controlada del expediente, exclusión de documentos y detección de renovación activa. | Conectado | Verificar que el contrato origen esté dentro del alcance del actor. |
| Duplicados y desbloqueos | Detección, bloqueo, cola y decisión aprobar/rechazar con cronología y alcance del contrato asociado. | Conectado | Aceptar la cola con revisor autorizado y contrato ajeno. |
| Papelera | Archivado, restauración y purga protegida por dependencias, permiso y alcance contractual. | Conectado | Aceptar manipulación directa de ids fuera de alcance. |
| Comisiones y liquidaciones | Catálogos, cálculo por beneficiario/gerencia, materialización, recuperación e histórico con permisos económicos separados. | Conectado | Ejecutar aceptación económica; no exponer importes a perfiles sin `ver_comisiones`. |
| Notificaciones y automatismos | Campana, correo para eventos críticos, destinatarios jerárquicos, vencimiento automático y escalado de renovaciones. | Conectado | Probar deduplicación, idempotencia y entregas con usuarios reales de ensayo. |
| Calendario y calculadora | Vistas contextuales flotantes sin abandonar contratos; calendario exclusivo del seguimiento contractual; feed y precarga contextual limitados por alcance. | Pendiente de aceptación | Validación visual y manipulación de `contract_id` con dos perfiles. |
| Informes y operaciones | Resúmenes, jerarquía, renovaciones, recuperación y actividad con el mismo alcance obligatorio; los bloques económicos requieren `ver_comisiones`. | Pendiente de aceptación | Validar filtros y ausencia visual de importes con un comercial. |

## Estado de ejecución del Bloque 1

Completado en código el 2026-08-01:

- permiso explícito `energia_contratos.ver_todos`; sin él, el alcance no se abre
  por ausencia de contratos o gerencias;
- alcance reutilizable para cartera propia, equipo de gerencia/dirección y vista
  global;
- aplicación en lista, Kanban, KPIs, ficha, formulario, vencimientos,
  renovaciones, desbloqueos, calendario, informes, operaciones y ficha de cliente;
- comprobación previa en cambios de estado, incidencias, etiquetas, edición,
  renovación, sincronización de cliente, papelera, purga, duplicados y acciones
  masivas;
- autorización documental extensible mediante el hook de core
  `media.entity.access`, consumido por el conector de elFinder y su indexación;
- ocultación de datos económicos en la ficha de cliente y Operaciones cuando el
  grupo no dispone de `energia_contratos.ver_comisiones`;
- pruebas automatizadas de cartera, gerente, director, usuario sin asignación,
  vista global explícita y presencia de las protecciones documentales.

Pendiente de este bloque únicamente: aceptación navegada por perfiles y pruebas
de interacción/tema V2, incluidas en el Bloque 3.

## Hallazgo P0 resuelto: alcance contractual efectivo

Iberlux aplica `contratoScope()` en detalle, edición y actualizaciones. Aunque está
basado en roles rígidos, su propiedad útil es **fail-closed**: comercial y cualquier
perfil desconocido ven solo sus contratos; un gerente sin gerencia también queda
reducido a su propia cartera.

La brecha original consistía en usar filtros de interfaz como si fueran
autorización. Ya se mantienen separados: los filtros voluntarios solo estrechan
el resultado y el alcance contractual del actor se combina después como una
condición obligatoria que el navegador no puede sustituir.

### Corrección implantada

Se creó un servicio único de alcance contractual, independiente de los filtros de
interfaz:

```php
energia_contract_access_scope(PDO $pdo, int $actorId, ?int $groupId): array
energia_contract_is_accessible(PDO $pdo, int $contractId, int $actorId, ?int $groupId): bool
```

El servicio cumple estas reglas:

1. resolver el máximo alcance permitido por permisos del grupo y membresías de
   gerencia, sin depender de que el usuario ya tenga contratos;
2. ser **fail-closed** si el actor no tiene alcance global ni pertenencia conocida;
3. generar SQL y parámetros que no puedan ser sustituidos por `GET`/`POST`;
4. combinarse después con los filtros voluntarios de director, gerente o comercial;
5. aplicarse en cada lectura y mutación de contratos, incluidas las entidades
   dependientes y el acceso documental;
6. permitir alcance global solo mediante un permiso explícito, no por ausencia de
   datos jerárquicos.

El núcleo ya exige que cada endpoint defina su autorización; el permiso de acción
(`ver`, `editar`, `editar_estado`, etc.) y el alcance de fila deben evaluarse juntos.

## Hallazgo P1 resuelto: transición contractual única

Iberlux exige actualmente:

- motivo al entrar en un estado de incidencia;
- fecha operativa al marcar alta o baja;
- restricciones sobre contratos cuya comisión ya fue pagada;
- preparación de recuperación al producirse una baja anticipada.

No todas esas decisiones deben copiarse literalmente. Sí debe conservarse el
principio: una transición contractual es una operación de dominio y no un simple
`UPDATE estado`.

La brecha consistía en que la ficha, la tabla, el Kanban, las incidencias y los
lotes interpretaban por separado esas reglas. Ya no existen actualizaciones
directas de estado en esas entradas.

### Corrección implantada

Centralizar el dominio en una operación similar a:

```php
energia_transition_contract(PDO $pdo, int $contractId, string $nextState, array $context): array
```

La operación ejecuta de forma transaccional:

- autorización de fila y permiso de acción;
- validación de transición y campos requeridos por el estado configurado;
- apertura/resolución de incidencia cuando corresponda;
- fechas operativas;
- restricción económica de contratos pagados y preparación de los datos de baja
  anticipada que consume el cálculo auditado de recuperaciones;
- evento de cronología;
- automatización y notificaciones después del commit;
- resultado reutilizable por ficha, Kanban y acción masiva.

Las reglas viven en `mod_energia_estados`: tratamiento normal/incidencia, motivo,
fecha operativa, urgencia, admisión de contratos pagados y evento automático. La
vista de Estados permite mantenerlas con el permiso granular existente.

La tabla solo ofrece como cambio inline los estados que no requieren información
adicional. El Kanban actúa igual y dirige al expediente cuando hacen falta motivo
o fecha. La ficha y la acción masiva muestran esos campos de forma condicional.
El vencimiento automático usa la misma operación como actor de sistema.

Pruebas añadidas: alta sin/con fecha, incidencia sin/con motivo, resolución
atómica, restricción de contrato pagado y baja anticipada permitida.

## Orden de continuidad

### Bloque 1 — seguridad de alcance (P0, completado en código)

1. Definir permisos de alcance global/equipo/cartera y resolverlos con gerencias.
2. Implementar el servicio de alcance contractual fail-closed.
3. Aplicarlo a lista, Kanban, vencimientos, calendario, detalle y formulario.
4. Aplicarlo a todas las acciones de contrato y entidades dependientes.
5. Añadir pruebas de comercial, gerente, director, administrador y usuario sin
   asignación; incluir manipulación de ids y filtros.

### Bloque 2 — dominio de estados (P1, completado en código)

1. Inventariar estados activos y declarar sus requisitos.
2. Crear la operación única de transición.
3. Sustituir actualizaciones directas en ficha, Kanban y acciones masivas.
4. Cubrir incidencias, fechas, liquidaciones/recuperaciones, eventos y alertas.
5. Añadir pruebas de transiciones permitidas y rechazadas.

### Bloque 3 — aceptación operativa (P1)

1. Ejecutar la matriz de `ACEPTACION_IBERLUX.md` con datos no reales.
2. Probar los mismos escenarios con perfiles distintos.
3. Validar HTMX/Alpine, modales, filtros, consola y tema V2.
4. Convertir cualquier fallo observado en una brecha concreta; no reabrir áreas
   ya cubiertas sin evidencia.

### Bloque 4 — ajustes residuales (P2)

Solo después de la aceptación: resolver diferencias menores de productividad,
etiquetado o presentación que los trabajadores de Iberlux identifiquen en una
prueba guiada.

## Criterio de cierre de esta fase

La equivalencia operativa estará lista cuando:

- cada contrato visible o modificable esté dentro del alcance efectivo del actor;
- una transición produzca el mismo resultado desde cualquier interfaz;
- el alta, seguimiento, incidencia, vencimiento, renovación, documentación y
  liquidación estén aceptados por los perfiles correspondientes;
- no existan errores de consola ni endpoints que acepten ids fuera de alcance;
- las diferencias restantes sean mejoras futuras o módulos auxiliares, no bloqueos
  del trabajo contractual diario.

La migración histórica se mantiene como una fase posterior e independiente.
