# Módulo `taller_reparaciones`

Gestión operativa de un taller de vehículos: recepción, planificación, ejecución, aprovisionamiento y comunicación con el cliente.

## Estado actual

La versión `0.3.7` mantiene el control diario del trabajo y añade diagnóstico visual por zonas, vinculación comercial y edición contextual de órdenes sin sustituir primitivas del core.

- Recepción con cliente y vehículo nuevo o existente, checklist, firma y adjuntos.
- Planificación con responsable, prioridad y entrega prometida, editable desde la orden.
- Panel **Hoy en taller** con compromisos vencidos, entregas del día, órdenes sin responsable, prioridades altas y etapas sin avance.
- Kanban persistente con filtros por responsable, prioridad y atención operativa; sus columnas usan color semántico por etapa, las tarjetas muestran cliente, vehículo, código, avería y responsables, y ofrecen navegación SPA, hover card del cliente, tooltips y cambio accesible desde el detalle CorePines.
- Tiempo en la etapa actual derivado del timeline de estados existente.
- Límites de estancamiento configurables por etapa; `0` desactiva la señal para esa etapa.
- Orden de trabajo con timeline, piezas, mano de obra y medios desde la cabecera; presupuesto y cobro quedan fuera de la ficha del taller y se gestionarán desde el módulo comercial del CRM en una fase posterior.
- Piezas y mano de obra se presentan como listas compactas de tarjetas: sus altas se solicitan mediante botones CTA que abren modales CorePines y la edición queda colapsada dentro de cada tarjeta; los contadores de ambas listas y de diagnóstico se reflejan también en Órdenes Activas.
- Historial de la orden con tarjetas visuales semánticas: cada evento muestra su tipo, visibilidad, fecha y una señal de color vinculada a la etapa del flujo.
- Blueprint 2D en vista superior de un turismo genérico en `tr_orden`, con zonas verdes o rojas según sus incidencias; la leyenda es el único activador de selección y resalta la zona correspondiente en el dibujo.
- Incidencias técnicas por orden con zona, severidad, estado, descripción, resolución y bloqueo de edición al entregar.
- Aprovisionamiento con proveedores, pedidos de piezas y puentes opcionales al ERP de catálogo, almacenes y compras.
- Agenda de taller para compromisos y eventos operativos.
- Seguimiento público por código y apellido de seguridad.
- Aprobación o rechazo público del presupuesto.
- Notificaciones internas con `core_notify()` y correo al cliente en eventos del flujo.
- Órdenes activas, historial y borrado explícito de órdenes entregadas.

### Companion móvil

El módulo expone `staff_mobile` con renderer nativo `workshop_v1`. La primera
vertical móvil cubre el trabajo diario: tablero **Hoy en taller**, filtros de
órdenes activas, piezas pendientes, entregas, órdenes sin responsable y
compromisos vencidos; además de ficha de orden, cambio de estado,
planificación, notas y seguimiento de piezas. El servidor conserva la
autoridad sobre permisos, transiciones, órdenes entregadas y conflictos de
actualización.

La recepción móvil ya permite seleccionar un cliente y reutilizar o crear un
vehículo básico. La cámara, firma, checklist avanzado, adjuntos y creación de
clientes se implementarán en una segunda iteración, cuando quede cerrado el
contrato de medios y selección de entidades.

## Criterio de arquitectura y UI

El módulo compone capacidades existentes del CRM:

- Los campos de los modales CorePines deben combinar `ui_field_classes()` y
  `ui_field_label_classes()` con los ganchos del modal y de los adaptadores
  (`data-core-select`, `data-core-datepicker`). `ui-field-block` elimina el
  espaciado heredado del modal para que no se duplique con el de la etiqueta.
- `module_hero.php` para cabeceras.
- `CoreSelect` y `CoreDatepicker` para campos enriquecidos.
- `CoreList` v2 en los seis listados tabulares de `activos`, `historial`,
  `pedidos`, `config` y `pedido_proveedor`, con columnas declarativas, búsqueda,
  filtros, orden, paginación, badges semánticos y acciones de fila con fallback
  HTML/HTMX.
- `CorePines Tabs` en `views/orden.php` para separar Resumen, Operativa,
  Diagnóstico, Piezas, Mano de obra e Historial;
  el blueprint del vehículo se carga al abrir Diagnóstico y se presenta junto a
  la leyenda de zonas. El montaje se repite de forma segura tras swaps HTMX.
- La planificación de Operativa se muestra como resumen y abre su formulario
  bajo demanda en un Modal CorePines, conservando `update_planning`, HTMX y
  permisos del módulo. Incidencias, piezas y mano de obra usan CoreForm en
  creación/edición, junto a sus wrappers CoreSelect/CoreDatepicker cuando
  corresponde; los contratos `save_finding`, `save_part`, `update_part`,
  `save_labor` y `update_labor` se mantienen.
- El alta de incidencias técnicas se abre bajo demanda en un Modal CorePines;
  la zona seleccionada en la leyenda se preselecciona en el formulario de
  `save_finding`. El blueprint no cambia la selección al hacer clic.
- Las altas de piezas (`save_part`) y mano de obra (`save_labor`) se abren bajo
  demanda en modales CorePines. Las listas mantienen tarjetas identificables,
  edición contextual en modal CorePines y los payloads/acciones existentes. Las
  tarjetas solo exponen acciones mínimas de editar y borrar. Mano de obra solo
  captura concepto, minutos y visibilidad; no define tarifas.
- HTMX y `module_action_result` para acciones y feedback.
- CorePines para avisos de interacción.
- `core_media` para fotos y documentos.
- `core_notify()` para asignaciones y avisos internos.
- Badges semánticos Theme V2 para prioridad y atención.

Los listados tabulares se validan con
`tools/uix_v2_contract_test.php` y componen
`views/partials/core_list_complete.php` en modo `columns`. Las acciones de
orden, proveedor y suministro siguen siendo del dominio: el módulo no añade
borrados que no estén declarados en su manifiesto. `kanban`, `agenda` y el
blueprint técnico son superficies especializadas y no se fuerzan dentro de la
composición de tabla.

El blueprint técnico es una excepción UIX justificada por el canvas especializado:
el renderer pertenece al módulo y dibuja una vista superior 2D con líneas y zonas
coloreadas, sin depender de WebGL. El bundle servido por la acción staff contiene
solo la lógica de taller; el runtime Three.js compartido del framework queda
disponible para otros consumidores sin cargarlo en esta superficie. La lista de
zonas y el canvas son dos representaciones sincronizadas de `component_key`; la
leyenda gobierna la selección para evitar hit-testing de clics sobre el canvas.
La leyenda mantiene la accesibilidad cuando Canvas no está disponible.
En Recepción, el selector de color guarda el hexadecimal de la carrocería en el
vehículo y el visor lo reutiliza al abrir la orden.

No existe una tabla paralela de SLA: la antigüedad de una etapa se calcula con el último evento `status` de `mod_tr_work_order_events`. La configuración solo guarda el límite de horas aplicable.

## Estructura

- `actions/`: escrituras y operaciones.
- `views/`: superficies internas.
- `public/`: seguimiento y presupuesto públicos.
- `mounts/`: integraciones con dashboard y ficha de cliente.
- `db/`: instalación y desinstalación MySQL/SQLite.
- `help/`: ayuda funcional consumible por el CRM.
- `manifest.json`: contrato del módulo.

Guías:

- [Panel y navegación](help/01_panel-y-navegacion.md)
- [Crear una recepción](help/02-crear-recepcion.md)
- [Gestionar una orden](help/03-gestionar-orden.md)
- [Cambiar el estado](help/04-cambiar-estado.md)
- [Presupuesto y cobro](help/05-presupuesto-y-cobro.md)
- [Seguimiento del cliente](help/06-seguimiento-cliente.md)

## Modelo de datos

- `mod_tr_vehicles`: vehículos asociados a clientes.
- `mod_tr_work_orders`: orden, estado, tipo, `priority`, responsable, compromiso, recepción y cobro.
- `mod_tr_work_order_events`: timeline público e interno; los eventos `status` determinan la antigüedad de etapa.
- `mod_tr_work_order_findings`: incidencias técnicas asociadas a la orden, con `component_key`, severidad, estado, autor y resolución.
- `mod_tr_parts_used`: piezas, coste, proveedor y estado de suministro.
- `mod_tr_labor_entries`: tiempo de mano de obra; `hourly_rate` se conserva por
  compatibilidad de instalación, pero no se captura ni edita desde el taller.
- `mod_tr_estimates`: proyección compatible 1:1 y decisión del cliente; `crm_budget_id` enlaza con el presupuesto canónico de `core_budgets`.
- `mod_tr_work_order_media`: vínculo con `core_media`.
- `mod_tr_suppliers`, `mod_tr_supplier_orders` y `mod_tr_supplier_order_items`: aprovisionamiento local.
- `mod_tr_settings`: textos, notificaciones y límites operativos.

Dependencias del core: `clients`, `users`, `core_media`, notificaciones y el mailer común. Las integraciones ERP son opcionales y se activan por disponibilidad de sus módulos públicos.

## Flujo de estados

1. `recibido`
2. `diagnostico`
3. `esperando_aprobacion`
4. `esperando_piezas`
5. `reparando`
6. `control_calidad`
7. `listo_entrega`
8. `entregado`

Al pasar a `entregado` se registra `closed_at`, la orden entra en historial y su edición queda bloqueada. Cada cambio inserta un evento de estado y reinicia de forma natural el contador de etapa.

## Superficies principales

- `tr_panel`: KPIs, carga y foco de trabajo diario.
- `tr_recepcion`: alta de recepción y planificación inicial.
- `tr_activos`: búsqueda y filtros de trabajo abierto.
- `tr_kanban`: flujo visual, filtros operativos y cambio de estado.
- `tr_agenda`: compromisos y eventos.
- `tr_pedidos`: seguimiento de aprovisionamiento.
- `tr_historial`: consulta de órdenes entregadas.
- `tr_orden`: ficha operativa completa.
- `tr_config`: textos, notificaciones, proveedores y límites por etapa.

En **Órdenes Activas**, **Ver ficha** abre el perfil SPA y **Editar orden** abre
un Modal CorePines con los datos operativos editables. Las órdenes abiertas no
se eliminan; el borrado autorizado se mantiene en **Historial** para órdenes
entregadas.

La columna **Actividad** de **Órdenes Activas** muestra badges separados para
diagnósticos, piezas y mano de obra de cada orden, incluidos los contadores a
cero, para que el alcance técnico sea visible sin abrir la ficha.

Acciones relevantes:

- `save_order`: crea vehículo/orden, recepción, planificación y adjuntos.
- `update_order`: edita datos operativos de una orden activa desde el modal de
  CoreList y registra el cambio en el timeline.
- `update_planning`: actualiza responsable, prioridad y entrega; registra timeline y notifica una nueva asignación.
- `update_status`: persiste el estado, registra timeline y notifica.
- `save_part`, `update_part`, `delete_part`: piezas.
- `save_labor`, `update_labor`, `delete_labor`: mano de obra.
- `save_finding`, `delete_finding`: alta, edición, resolución y borrado de incidencias técnicas por zona.
- `vehicle_3d_bundle`: renderer GET staff del visor; requiere `tr_orden.ver`, no
  contiene Three.js y no es un endpoint público.
- `save_estimate`: compatibilidad heredada del portal; la gestión comercial queda
  fuera de la ficha interna hasta cerrar la integración con el CRM.
- `save_payment`: acción heredada conservada para compatibilidad; no se expone
  como menú ni formulario en la ficha del taller.
- `update_part_supply`, `create_supplier_order`, `create_erp_purchase_orders`: aprovisionamiento.
- `save_config`: textos, plantillas y límites operativos.

## Reglas funcionales

- No se borran órdenes activas.
- Las órdenes entregadas son de solo lectura y se eliminan únicamente desde historial.
- El kanban revierte la tarjeta si el backend rechaza un movimiento.
- Un movimiento correcto crea el evento que inicia la nueva etapa.
- Prioridades válidas: `baja`, `media`, `alta` y `urgente`.
- Una señal **Sin avance** requiere un límite mayor que cero y una antigüedad igual o superior al límite.
- La entrega prometida es independiente de la agenda; ambas superficies leen la orden como fuente del compromiso.
- `intake_visible_damage` se conserva como texto histórico; las incidencias del mapa no duplican fotos ni eventos de timeline.
- Las incidencias solo pertenecen a la ficha staff de la orden y no se publican en seguimiento/portal ni en `staff_mobile` en esta fase.
- El taller no crea ni actualiza automáticamente presupuestos CRM al guardar
  piezas o mano de obra. La integración con `core_budgets`, el presupuesto y el
  cobro se gestionarán desde el módulo comercial del CRM en una fase posterior.
- **Medios** se abre desde la acción superior de la orden y no ocupa una pestaña interna.

## Endpoints públicos y portal

- `public/track.php`: estado mediante código y verificación de seguridad.
- `public/estimate.php`: consulta y decisión del presupuesto.
- `mounts/client_panel.php`: vehículos, última orden y acceso del cliente.

No se expone la ficha interna ni la planificación del equipo.

## Próximas prioridades razonables

1. Relacionar explícitamente una incidencia técnica con piezas y mano de obra cuando el taller cierre ese contrato.
2. Automatizar avisos de órdenes estancadas mediante el runtime común, reutilizando los límites actuales.
3. Medir duración histórica por etapa para capacidad y mejora continua.
4. Exportar historial y presupuestos a formatos operativos.
5. Resolver acceso de múltiples representantes para clientes corporativos.

## QA mínimo

- Crear recepciones con vehículo nuevo y existente, responsable, prioridad, compromiso y adjuntos.
- Editar la planificación y comprobar timeline y notificación de asignación.
- Verificar filtros del kanban y señales según límites configurados.
- Mover una tarjeta, comprobar reinicio de antigüedad y reversión ante error.
- Pasar a `entregado` y verificar historial y bloqueo.
- Validar piezas, pedido, datos operativos y endpoints públicos; presupuesto y
  cobro se validarán desde el módulo comercial del CRM cuando se implemente esa
  integración.

El módulo mantiene compatibilidad de instalación con MySQL y SQLite.
