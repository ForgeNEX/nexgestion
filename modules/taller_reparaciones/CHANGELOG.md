# Changelog

## 0.3.7 - 2026-08-21

### Corregido

- La planificación de la orden adopta CoreForm/CoreSelect/CoreDatepicker; se
  mantienen los campos, valores, permisos y envío HTMX. CorePines omite la
  piel heredada en las etiquetas/campos que declaran la primitive.
- El alta y la edición de incidencias, piezas y mano de obra usan las variantes
  CoreForm correctas y mantienen CoreSelect/CoreDatepicker, etiquetas
  asociadas, payloads, permisos y swaps HTMX originales.
- La acción de guardar incidencias ejecuta también el bootstrap operativo del
  esquema; así una instalación existente sin la tabla de hallazgos no muestra
  todas las zonas como correctas ni rechaza el primer diagnóstico registrado.
- El bootstrap operativo del módulo repara instalaciones existentes que aún no
  tenían la tabla de incidencias técnicas; así las consultas de **Órdenes
  Activas** no quedan vacías cuando el Panel Taller sí contabiliza las órdenes.
- La ficha de orden elimina la pestaña **Cobro** y deja presupuesto, tarifas y
  pagos fuera de la superficie del taller hasta su integración posterior con el
  módulo comercial del CRM. Mano de obra solo captura concepto, minutos y
  visibilidad; las acciones de piezas y mano de obra ya no sincronizan
  automáticamente presupuestos CRM.
- **Piezas y mano de obra** dejan de ocupar formularios permanentes: sus altas
  se solicitan desde botones CTA que abren modales CorePines y cada línea se
  conserva como tarjeta compacta con edición modal y acciones mínimas de editar
  y borrar. **Órdenes Activas**
  añade badges con los conteos de diagnóstico, piezas y mano de obra por orden.
- **Órdenes Activas** separa **Ver ficha** de **Editar orden**: editar abre un
  modal CorePines contextual y persiste los datos operativos por POST/HTMX.
- La ficha de orden encapsula todos sus runtimes JavaScript para poder abrirse
  repetidamente mediante HTMX sin redeclarar `orderRoot` en el ámbito global.
- El Kanban de estados adopta la composición operativa del CRM: columnas con
  color por etapa, tarjetas enriquecidas con cliente/vehículo, tooltips, hover
  card del cliente, acciones SPA y detalle CorePines.
- El historial de la ficha presenta el timeline como tarjetas semánticas con
  icono, visibilidad, fecha y tono por etapa; los eventos conservan sus datos
  y orden originales.
- Las acciones CoreList estándar recuperan un estado hover/focus visible para
  sus botones.

### Compatibilidad

- Las órdenes activas siguen sin poder eliminarse; el borrado autorizado se
  mantiene únicamente en **Historial** para órdenes entregadas.

## 0.3.6 - 2026-08-20

### Cambiado

- La ficha de orden elimina las pestañas independientes de **Presupuesto** y
  **Medios**; conserva **Cobro** y abre los medios desde la cabecera.
- Piezas y mano de obra públicas crean o sincronizan un único presupuesto
  borrador del CRM mediante `CommercialDocumentService` y `crm_budget_id`.
- El presupuesto deja de sobrescribirse automáticamente cuando pasa de
  borrador a enviado, aprobado, rechazado o anulado.

### Compatibilidad

- `mod_tr_estimates` continúa proyectando totales y decisiones para el portal
  público mientras las instalaciones migran al documento `core_budgets`.

## 0.3.5 - 2026-08-20

### Cambiado

- El blueprint ocupa el ancho real del panel y mantiene la proporción del
  vehículo sin estiramiento horizontal.
- La leyenda queda como única fuente de selección y resalta la zona asociada
  en el dibujo; se retiran los tooltips de zonas y el clic no cambia selección.

## 0.3.4 - 2026-08-20

### Cambiado

- Diagnóstico sustituye el visor WebGL por un blueprint 2D superior del turismo;
  las zonas sanas se muestran en verde y las zonas con incidencias abiertas en
  rojo, tanto en el canvas como en la leyenda lateral.
- La leyenda y el blueprint comparten la selección de `component_key` y filtran
  las incidencias asociadas sin cambiar las acciones del módulo.
- El registro de incidencias se mueve a un Modal CorePines bajo demanda y
  conserva `save_finding`, HTMX, permisos y validaciones server-side.

## 0.3.3 - 2026-08-20

### Corregido

- El Kanban conserva columnas visibles desde tablet y no cae a una única columna
  en el viewport habitual del CRM.
- La ficha de orden vuelve a montar sus pestañas CorePines después de swaps HTMX;
  se mantiene el scope directo de la primitive para evitar botones inertes.
- La planificación de la orden deja de ocupar el panel Operativa y se presenta
  como resumen con edición bajo demanda en un modal CorePines.
- Los popovers de filtros/columnas CoreList se anclan al viewport y no salen de
  pantalla en toolbars estrechas.
- Se endurece la inicialización Alpine del explorador de Medios y sus recursos
  elFinder usan rutas same-origin para evitar el error `isFullscreen` y el CSP
  de hojas de estilo HTTP detrás de proxy.

## 0.3.2 - 2026-08-20

### Cambiado

- La ficha de orden se reorganiza con pestañas CorePines por tipo de
  información: resumen, operativa, diagnóstico, piezas, mano de obra,
  presupuesto/cobro, medios e historial.
- El visor 3D queda compacto y alineado a la derecha dentro de Diagnóstico; el
  runtime Three.js se carga al abrir esa sección y conserva selección, color,
  incidencias y fallback accesible.

### Compatibilidad

- Se mantienen rutas, permisos, campos, payloads, acciones, modal de medios y
  respuestas HTMX existentes.

## 0.3.1 - 2026-08-20

### Cambiado

- Los seis listados tabulares del módulo adoptan `CoreList` v2 con columnas
  declarativas y compositor completo del framework.
- Órdenes, proveedores y aprovisionamiento incorporan búsqueda, filtros, orden,
  paginación y estado URL cuando aplica; los estados usan badges semánticos.
- Las acciones de fila usan `ListAction`, conservan sus endpoints y payloads,
  ofrecen fallback HTML/HTMX y muestran confirmación para el borrado autorizado
  de órdenes entregadas.

### Compatibilidad

- Se mantienen rutas, permisos, nombres de campos, targets HTMX y acciones del
  módulo; no se añade borrado a superficies sin autorización existente.
- La regresión `tools/uix_v2_contract_test.php` protege la adopción del contrato.

## 0.3.0 - 2026-08-20

### Añadido

- Mapa técnico 3D local en la ficha `tr_orden`, con turismo low-poly rotatable,
  controles orbitales sin auto-rotación, selección de zonas y fallback accesible.
- Catálogo estable de zonas técnicas: motor, transmisión, ruedas, frenos,
  carrocería, lunas, luces, interior y bajos.
- Incidencias por orden con severidad, estado, descripción, autor y resolución;
  alta, edición, resolución y borrado staff bajo `tr_orden.editar`.
- Migraciones MySQL/SQLite y contrato de instalación/desinstalación para
  `mod_tr_work_order_findings`.
- Renderer de taller servido únicamente mediante acción staff declarada; consume
  el runtime Three.js `0.185.1` local y compartido del framework a través de
  `CRMAssetLoader`/`CoreThree`, sin CDN ni copia bajo `/modules/`.
- Selector de color de carrocería en Recepción, persistido en el vehículo y
  aplicado al material físico del turismo procedural o al nodo GLTF `body`.

### Compatibilidad

- Las órdenes `entregado` permanecen bloqueadas para modificar incidencias.
- El seguimiento público, el portal de presupuesto, la app móvil y el texto
  histórico de recepción no reciben incidencias técnicas en esta fase.

## Próximo release - 2026-08-03

### Añadido

- Contrato `staff_mobile` con renderer nativo `workshop_v1`.
- Tablero móvil de trabajo diario, recepción básica, ficha de orden, estados,
  planificación con responsable, notas y seguimiento de suministro de piezas.
- Filtros móviles de atención para órdenes sin responsable y compromisos
  vencidos, con contadores propios en el tablero.
- Control de concurrencia y bloqueo server-side para órdenes entregadas.

## 0.2.0 - 2026-08-02

### Añadido

- Prioridad baja, media, alta o urgente en la recepción y la orden.
- Edición de responsable, prioridad y entrega prometida desde la ficha de orden.
- Notificación core al cambiar la asignación de una orden.
- Señal configurable de etapa sin avance, calculada desde el timeline existente.
- Bloque **Hoy en taller** en el panel con foco operativo priorizado.
- Filtros de kanban por responsable, prioridad y tipo de atención.
- Prioridad y tiempo en etapa en tarjetas y detalle rápido del kanban.
- Cambio de etapa alternativo al arrastre para teclado y dispositivos táctiles.

### Cambiado

- El kanban ordena primero el trabajo urgente y de prioridad alta.
- El movimiento de tarjetas conserva mejor la posición y reinicia la señal visual de etapa tras persistir el cambio.
- El cambio de estado y su evento de timeline se confirman de forma atómica; una orden entregada no puede reabrirse desde el kanban.
- La configuración del módulo incorpora límites por etapa sin introducir tablas ni servicios paralelos al core.

### Compatibilidad

- Esquemas MySQL y SQLite actualizados con el campo `priority`.
- Migración defensiva en tiempo de ejecución para instalaciones existentes.
