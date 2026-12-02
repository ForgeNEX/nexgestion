# Módulo `gestion_taller`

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
- Blueprint 2D en vista superior de un turismo genérico en `gt_orden`, con zonas verdes o rojas según sus incidencias; la leyenda es el único activador de selección y resalta la zona correspondiente en el dibujo.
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
vehículo básico. También acepta fotos del vehículo (`photos` en base64 o
multipart, hasta 12) y la operación `reception_photos` las añade a una orden ya
creada; se guardan en Documentos de la orden, igual que en la recepción web. El botón de cámara de la app, la firma, el
checklist avanzado y la creación de clientes dependen de la app del core y se implementarán en una segunda iteración, cuando quede cerrado el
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

No existe una tabla paralela de SLA: la antigüedad de una etapa se calcula con el último evento `status` de `mod_gt_work_order_events`. La configuración solo guarda el límite de horas aplicable.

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

- `mod_gt_vehicles`: vehículos asociados a clientes.
- `mod_gt_work_orders`: orden, estado, tipo, `priority`, responsable, compromiso, recepción y cobro.
- `mod_gt_work_order_events`: timeline público e interno; los eventos `status` determinan la antigüedad de etapa.
- `mod_gt_work_order_findings`: incidencias técnicas asociadas a la orden, con `component_key`, severidad, estado, autor y resolución.
- `mod_gt_parts_used`: piezas, coste, proveedor y estado de suministro. `cat_pieza_id` enlaza con el catálogo; `alm_origen` (`stock`/`pedido`), `alm_pieza_id` y `alm_descontado` llevan lo descontado del almacén (ver «Catálogo, almacén y compras»).
- `mod_gt_labor_entries`: tiempo de mano de obra; `hourly_rate` se conserva por
  compatibilidad de instalación, pero no se captura ni edita desde el taller.
- `mod_gt_estimates`: proyección compatible 1:1 y decisión del cliente; `crm_budget_id` enlaza con el presupuesto canónico de `core_budgets`.
- `mod_gt_work_order_media`: vínculo con `core_media`.
- `mod_gt_suppliers`, `mod_gt_supplier_orders` y `mod_gt_supplier_order_items`: aprovisionamiento local.
- `mod_gt_settings`: textos, notificaciones y límites operativos.

Dependencias del core: `clients`, `users`, `core_media`, notificaciones y el mailer común. Las integraciones ERP son opcionales: cada puente se activa solo si el módulo ERP está **habilitado en el CRM** (`GestorModulos::isModuleEnabled`, o su tabla principal en el preview sin core), no por tener sus ficheros en el servidor.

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

- `gt_panel`: KPIs, carga y foco de trabajo diario.
- `gt_recepcion`: alta de recepción y planificación inicial.
- `gt_activos`: búsqueda y filtros de trabajo abierto.
- `gt_kanban`: flujo visual, filtros operativos y cambio de estado.
- `gt_agenda`: compromisos y eventos.
- `gt_pedidos`: seguimiento de aprovisionamiento.
- `gt_historial`: consulta de órdenes entregadas.
- `gt_orden`: ficha operativa completa.
- `gt_config`: textos, notificaciones, proveedores y límites por etapa.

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
- `vehicle_3d_bundle`: renderer GET staff del visor; requiere `gt_orden.ver`, no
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

## Lista de espera de vehículos (integrada en 1.1.0)

Bandeja previa a la recepción, copiada de `lista_espera_vehiculos` 1.0.0 con prefijo `gtlev_` (vistas, permisos, tablas, funciones e ids DOM). Registra posible cliente (sin crearlo), vehículo, motivo, plazo con semáforo y prioridad.

- **«Convertir a cliente»** (en cualquier momento): crea el cliente en el core sin contraseña de portal o enlaza el que ya exista (DNI/NIF normalizado > teléfono, 9 últimos dígitos > email; ignora los borrados). No toca el estado ni saca la entrada de la lista; después el hueco muestra «Ver cliente en el CRM», que abre su ficha.
- **«Enviar a Taller»**: la entrada pasa a `en_recepcion` (guarda `estado_previo`; fuera del listado, visible con el filtro «En recepción»; nada se borra) y el navegador va con `HX-Redirect` a `admin.php?view=gt_recepcion&lev_id=ID` (F5 recarga la misma recepción). La Recepción llega con la persona (bloque «Cliente nuevo», o el cliente ya convertido / ya existente preseleccionado), el vehículo (preseleccionado si ya existe por matrícula o bastidor), el motivo, la prioridad y el apellido de seguridad.
- **Al guardar la orden** (`save_order` con `lev_id`): tras validar todo, crea o reutiliza el cliente y el vehículo (con su ficha en Vehículos, `gtlev_asegurar_vehiculo`), enlaza la orden y deja la entrada `en_taller` con `cliente_id` y `orden_id`. La ficha muestra «Ver orden …».
- **Salir sin guardar** devuelve la entrada a la lista con su estado anterior (`gtlev_devolver_a_lista`): «Cancelar recepción», navegar a otra vista, «Atrás», salir o cerrar la pestaña (`sendBeacon`), o por caducidad del latido de la recepción (`lev_latido` cada minuto; 5 min sin latido → `gtlev_devolver_caducadas`, que corre al pintar la lista, la ficha y el widget).

- Vistas: `views/gtlev_lista.php`, `views/gtlev_ficha.php`, `views/gtlev_ajustes.php` (+ `views/partials/gtlev_section_nav.php`).
- Acciones: `actions/gtlev_*.php` con `actions/_guard_lista_espera.php`.
- Lógica: `lib/lista_espera.php`.
- Tablas: `gtlev_entradas`, `gtlev_adjuntos`, `gtlev_ajustes`.
- Montajes: `mounts/gtlev_sidebar_link.php`, `mounts/gtlev_dashboard_widget.php`, `mounts/gtlev_client_panel.php`.
- Prueba: `php modules/gestion_taller/tools/gtlev_render_test.php`.

## Orden de trabajo y flujo operativo (1.2.0)

Sección `gtot_*` que convierte la orden de trabajo en el centro del taller.

- **Vistas:**
  - `gtot_flujo`: tablero por fases.
  - `gtot_orden`: ficha de la orden con 12 pestañas.
  - `gtot_ajustes`: fases, reglas, impuesto, tarifa y checklist.
- **Lógica:**
  - `lib/orden_flujo.php`: catálogos, fases, sincronización con el estado del taller y reglas.
  - `lib/orden_flujo_acciones.php`: todas las escrituras.
  - Acciones finas en `actions/gtot_*.php` (ids `ot_*`), que usan el guard del módulo.
- **Datos:** tablas `mod_gt_ot_*`. Reutiliza `mod_gt_work_orders`, `mod_gt_parts_used`, `mod_gt_labor_entries`, `mod_gt_estimates`, `mod_gt_work_order_findings` y `mod_gt_work_order_events`, así que no duplica nada.
- **Fases configurables:** cada fase tiene un «estado del taller», que decide qué ve el kanban y el seguimiento, y tres reglas activables:
  - exige autorización;
  - exige trabajo terminado;
  - exige factura.

  Al avanzar se comprueban las reglas de todas las fases que se atraviesan.
- **Sincronización:** si otra sección cambia el estado de la orden, la fase se recoloca al abrirla o al listar, y queda anotado en el historial. El estado «Espera piezas» sin fase propia equivale a una pausa por pieza.

## Vehículos: ficha única e historial (1.3.0)

Sección `gtv_*`: introducir una matrícula y ver en segundos quién es el cliente, por qué entró el vehículo, qué se diagnosticó y reparó, cuánto costó, quién intervino, cuándo se entregó y qué garantía o recomendaciones quedan pendientes.

- **Vistas:**
  - `gtv_vehiculos`: panel de búsqueda.
  - `gtv_ficha`: ficha e historial.
  - `gtv_form`: alta y edición.
- **Lógica:** `lib/vehiculos.php` (catálogo de tipos y campos, historial, km) y `lib/vehiculos_acciones.php` (escrituras). Acciones `actions/gtv_*.php`.
- **Datos:**
  - Tablas propias: `mod_gt_veh_ficha` (1:1 con `mod_gt_vehicles`), `mod_gt_veh_propietarios`, `mod_gt_veh_conductores`, `mod_gt_veh_documentos`, `mod_gt_veh_km` y `mod_gt_veh_historial`.
  - El historial se arma con las órdenes del taller y, si está instalada, con la sección de orden de trabajo (diagnosis, tareas, factura y garantía).
- **Tipos de vehículo y campos:** se amplían en `gtv_tipos()` y `gtv_campos_ficha()`. El esquema SQL de la ficha se generó a partir de ese catálogo, así que un campo nuevo necesita también su columna.

## Numeración y facturación (1.4.0)

- **Numeración:** `lib/facturacion.php`, tabla `mod_gt_num_ordenes` (única por año y secuencia). `gtf_numero()` / `gtf_numeros()` devuelven el número; sin la sección se muestra `#id`.
- **Facturación:** vistas `gtf_facturacion` y `gtf_orden`, escrituras en `lib/facturacion_acciones.php`, tablas `mod_gt_fact_ordenes` y `mod_gt_fact_ajustes`.
  - El módulo no emite facturas: prepara el presupuesto del CRM (`CommercialDocumentService`, el mismo que usan la ficha del taller y `erp_logistica_ventas`) y Finanzas factura desde él.
  - Las vistas de Finanzas del core se configuran en Ajustes (por defecto `propuestas_presupuestos` e `invoices`).
- **Recomendaciones y trabajos habituales:** tablas `mod_gt_veh_recomendaciones` y `mod_gt_trabajos_tipo`, en la sección Vehículos.

## Permisos por rol (1.5.0)

- **Cómo se asignan:** el core da permisos por grupo según el manifest, y `lib/permisos.php` solo los consulta. Las capacidades finas se aplican cuando el ajuste `restricciones` (`mod_gt_perm_ajustes`) está activado. La sección «Permisos del taller» y los permisos propios (ver_todas, ver_costes, cambiar_precios, eliminar, reabrir, validar) se retiraron el 29-sep-2026: solo cuentan los permisos de cada sección (ver/editar) que da el CRM en Configuración › Módulos.
- **Administrador:**
  - Siempre puede: se detecta por la bandera o el rol del usuario, `users.is_admin`, un nombre de grupo «admin…» o los grupos marcados con acceso total.
  - Esto importa porque `tienePermiso()` devuelve `false` para claves sin fila.
- **Enganches:** `_guard.php` llama a `gt_perm_guard_accion()` en cada acción: capacidad requerida, orden ajena, y precios y costes conservados. Las listas usan `gt_perm_filtro_asignadas()`, con marcadores propios y sin repetir.
- **Permisos previstos para funciones pendientes:**
  - Pantalla del mecánico: `gt_orden.ver` + `ver_todas`.
  - Cronómetro por tarea: `gtot_orden.editar`.
  - Inventario: `gt_pedidos.editar` + `ver_costes`.
  - Citas: `gt_agenda.editar`.
  - Anticipos: `gtf_orden.editar`.
  - Paneles de gerencia: `gt_orden.ver_costes`.

## Catálogo, almacén y compras (1.6.0)

Tres secciones internas y **propias del taller**: no dependen de ningún otro módulo. Los `erp_logistica_*` y `proveedores` solo sirvieron de referencia.

- **Tablas:** 8 nuevas, entre los marcadores `-- ===== gtinv:inicio/fin` de `install.*.sql`:
  - `mod_gt_cat_piezas` y `mod_gt_cat_precios`;
  - `mod_gt_alm_movimientos`, `mod_gt_alm_recuentos` y `mod_gt_alm_recuento_lineas`;
  - `mod_gt_cmp_recepciones`, `mod_gt_cmp_recepcion_lineas` y `mod_gt_cmp_devoluciones`.
- **Columnas nuevas** en tablas existentes, añadidas por `gtinv_ensure_schema()`:
  - `mod_gt_parts_used`;
  - `mod_gt_suppliers`: datos fiscales, condiciones de pago y plazo;
  - `mod_gt_supplier_orders`: origen, entrega prevista, factura del proveedor y email;
  - `mod_gt_supplier_order_items`: `cat_pieza_id` y `cantidad_recibida`.
- **Lógica:**
  - `lib/catalogo.php`: utilidades `gtinv_*`, esquema y lectura del catálogo.
  - `lib/almacen.php`: `gtalm_mover` y `gtalm_sync_part`.
  - `lib/compras.php`: pedidos, recepciones, email y hoja imprimible.
  - `lib/inventario_acciones.php`: dispatcher `gtinv_accion`.
  - Cada `actions/gtinv_<op>.php` es un envoltorio fino del dispatcher.
- **Vistas:**
  - Catálogo: `gtcat_piezas` (menú), `gtcat_ficha` y `gtcat_importar`.
  - Almacén: `gtalm_almacen` (menú; pestañas existencias, movimientos, alertas, inventario, valoración y ajustes) y `gtalm_recuento`.
  - Compras: `gtcmp_pedidos` (menú), `gtcmp_pedido`, `gtcmp_proveedores`, `gtcmp_proveedor` y `gtcmp_devoluciones`.
- **Pares vista/acción:** una acción que se lanza desde dos vistas (`alm_movimiento`, `cmp_pedido_nuevo`, `cmp_proveedor_guardar`) está declarada una vez por vista en el manifest.

### Reglas del stock
- **Un único punto de cambio:** `gtalm_mover()` es lo único que cambia existencias.
  - Actualiza `stock_actual` y el coste medio ponderado (solo con las entradas con coste).
  - Deja el movimiento con el stock resultante.
  - Rechaza decimales que la unidad no admite.
  - Rechaza el stock negativo, salvo que esté permitido en los ajustes del almacén.
- **Piezas de una orden:**
  - Las **«de almacén»** (añadidas como «En stock») se descuentan al quedar «Montada». Vuelven si se desmontan, se cancelan, se borran o cambian de pieza del catálogo; si cambia la cantidad, solo se mueve la diferencia.
  - Las **«bajo pedido»** (pasan por «Pendiente de pedir»/«Pedida») van directas al vehículo y no tocan el stock.
  - `gtalm_sync_part()` es idempotente. Se llama dentro de la transacción de la pieza desde `save_part`, `update_part`, `update_part_supply`, `delete_part`, `ot_material_guardar` y la app del personal.
- **Qué da entrada al stock:** solo los pedidos de reposición (líneas con `part_id = 0`).
  - Al recibirlas, entran al coste del pedido.
  - Al recibir una línea de orden, la pieza pasa a «Recibida», se deja evento en la orden y se avisa al cliente (`part_received`).
- **Transacciones:** el DDL se hace antes de abrirlas (`gtalm_prepare`/`gtinv_ensure_schema`), porque en MySQL un CREATE/ALTER confirma la transacción.
- **Apartado en órdenes y pendiente de recibir:** son cálculos, no reservas. Las alertas sugieren reponer hasta el máximo (o el doble del mínimo), descontando lo ya pedido.
- **Recuentos:** al cerrar se aplica la diferencia con la foto del teórico, así que los movimientos hechos mientras se contaba se conservan.

### Compras
- **Estados:** `draft` → `sent` → `partial`/`received`, o bien `cancelled`.
  - Las líneas solo se editan en borrador.
  - Solo se cancela sin recepciones; al cancelar, las piezas de órdenes vuelven a «Pendiente de pedir».
- **Recepción:** por línea, recortada a lo pendiente, con albarán. Actualiza la tarifa del proveedor y el último coste.
- **Envío:** por email al proveedor con el mailer del core; si no hay email, se avisa. También hay hoja imprimible/PDF con los datos de empresa (`settings.business_*`).
- **Factura del proveedor:** se compara con el total del pedido.
- **Devoluciones:** pueden sacar la pieza del almacén. Si el proveedor la rechaza, vuelve sola.
- «Generar pedido a proveedor» (desde órdenes) sigue igual y marca el origen `ot`.

### Integraciones internas
- **Formulario de pieza de la orden:** selector «Pieza del catálogo», que rellena el nombre, el PVP, el coste, el proveedor y la referencia. La tarjeta muestra la referencia, el stock y lo descontado.
- **Trabajos habituales:** enlazan sus piezas con el catálogo por referencia o por nombre exacto.
- **Campos ERP del formulario de pieza** («Producto ERP» y «Proveedor ERP»): solo aparecen si esos módulos están habilitados en el CRM (`gt_erp_module_active`).
- **Permisos:**
  - Las pantallas nuevas están en la matriz recomendada (rol «Almacén / Compras»).
  - Borrar piezas, pedidos o devoluciones exige `gt_orden.eliminar`.
  - Costes y valoración se ocultan sin `gt_orden.ver_costes`, con las restricciones activas.

## Ficha única, cobro y multivehículo (1.7.0)

- **Ficha única de la orden:** `gtot_orden`.
  - `views/orden.php` ya no se abre sola: con `$GLOBALS['GT_ORDEN_EMBED'] = ['panel' => diagnostico|piezas|labor|operativa|historial, 'tab' => …]` pinta solo ese panel y envía sus formularios a `view=gtot_orden&tab=…`, que tiene sus pares en el manifest.
  - Sin embed, redirige a la ficha única (`gtot_tab_desde_clasica`).
- **Tablero único:** `gtot_flujo`. `views/kanban.php` redirige conservando `q`, `assigned_user_id`, `priority` y `attention`.
- **Acciones heredadas** (siguen declaradas por compatibilidad):
  - `save_estimate`: sin pantalla, **deprecada**. El presupuesto se edita en la ficha única y se copia a `mod_gt_estimates` y al CRM.
  - `save_payment`: registra la diferencia como cobro en `mod_gt_cobros`.
  - `update_status`: la usa la app.
- **Zonas del diagnóstico:**
  - Por familia en `lib/vehicle_components.php` (`gt_vehicle_family`, `gt_vehicle_component_catalog($tipo)`).
  - El tipo sale de `mod_gt_veh_ficha.tipo`; un vehículo sin ficha es turismo.
  - Las siluetas están en `assets/js/vehicle_3d.js`; `vehicle_3d.bundle.js` es la misma fuente envuelta en una IIFE (regenerarla al tocar la fuente).
- **Cierre** (`lib/cierre.php`):
  - Cobros: `gtcob_*`; `payment_*` = resumen.
  - Descuento por línea: `descuento_pct`.
  - Presupuesto del cliente: `gtdoc_*`, con estados `partial`/`clarification` y validez.
  - Documentos imprimibles y analítica: `gtana_datos`.
- **Recepción y tarifas** (`lib/tipos_taller.php`):
  - `gt_recepcion_perfil($tipo)`.
  - `gt_checklist_para` (plantillas por familia en `settings.checklists`).
  - `gt_tarifa_hora($orderType)`: por tipo de orden; si no, la general del flujo (`mod_gt_ot_ajustes.tarifa_hora`).
  - `gt_coste_hora`.
  - `gt_avisos_vehiculos`.
- **Permisos:**
  - `gt_analitica` está en la matriz.
  - Anular un cobro exige `gt_orden.eliminar`.
  - Enviar el presupuesto, cambiar tarifas y cambiar descuentos exigen `gt_orden.cambiar_precios`.

## App móvil y etiqueta QR (1.8.0)

- **Código de la etiqueta:**
  - `lib/movil.php`: `gtm_codigo_orden()` lo crea la primera vez (recepción, ficha o app) en `mod_gt_etiquetas`.
  - `gtm_buscar()` resuelve código, enlace del QR, nº OT, `#id`, matrícula o bastidor.
  - El QR contiene `gtm_url_movil()`: `<CRM>/admin.php?view=gtm_movil&c=CÓDIGO`. La dirección sale de Config Taller › Etiquetas o, si está vacía, de la petición (HTTPS / X-Forwarded-*).
- **QR:** `lib/qr.php` (`gtqr_matriz`, `gtqr_svg`). Probado descodificando con jsQR todas las longitudes hasta 213 bytes y las etiquetas impresas.
- **Acciones de la app:** `mov_*` en la vista `gtm_movil`, con permiso de manifest `gtm_movil.ver`. `gtm_accion()` comprueba la función (`gtm_puede`), la orden ajena y la orden cerrada, y delega en `gtot_accion()` siempre que existe la operación, para que el móvil no tenga reglas propias.
- **Lector:** botón «Escanear» (inicio y «Escanear otro» en la orden) o `admin.php?view=gtm_movil&escanear=1`: abre la cámara trasera a pantalla completa, lee y abre la orden (acepta el enlace de la etiqueta, el código suelto, el nº de orden o la matrícula) y apaga la cámara. Motores por orden: BarcodeDetector nativo (Android) → jsQR del módulo (`mov_lector_js` sirve `assets/js/vendor/jsQR.js`, Apache-2.0, licencia al lado; es el de iPhone) → ZXing del core (`assets/vendor/zxing`, respaldo jsdelivr/unpkg, como Inventario). Recorte central ampliado para QR lejanos, enfoque continuo, linterna, cambio de cámara, antirrebote; la cámara se suelta al leer, cerrar, navegar u ocultar la página. La cámara de la app necesita HTTPS (si no, lo dice y deja teclear el código); la cámara normal del móvil no.
- **Actividad:** `gtm_actividad()` = `mod_gt_work_order_events` (con usuario) + `mod_gt_movimientos` (escaneo, tiempos, tareas, fotos, diagnosis, checklist, etiqueta, recepción). `gtm_resumen_personas()` suma los minutos de `mod_gt_tiempos`.
- **Etiqueta:** vista `gtm_etiqueta`, con vista previa en iframe e impresión del iframe. `gtm_etiqueta_html()` genera un documento con `@page` a la medida de la etiqueta o una rejilla A4 (`hoja`: columnas, filas, márgenes). Para añadir una impresora, añade una entrada a `gtm_etiqueta_formatos()`.

## Normativa

- **RD 1457/1986:**
  - Validez del presupuesto: `GTDOC_VALIDEZ_MINIMA` (12 días hábiles, calculados con `gtdoc_fecha_habiles`, de lunes a viernes).
  - Renuncia al presupuesto / importe autorizado: `mod_gt_work_orders.presupuesto_opcion|presupuesto_limite`, que aplica `gtot_autorizada`.
  - Piezas sustituidas: `piezas_sustituidas`.
  - Garantía y aviso de reclamaciones: `gtdoc_avisos_legales`.
  - Resguardo de depósito: `gtdoc_html_orden`.
- **RGPD:**
  - `gtdoc_rgpd_texto`, configurable, en el resguardo y el presupuesto.
  - La etiqueta del vehículo no lleva datos del cliente de serie.
  - El QR solo abre la app con usuario.
- **Pendiente de cada taller:** revisar los textos con su asesoría y las exigencias de su comunidad autónoma (plazos o carteles adicionales). Los festivos no se descuentan de los días hábiles, lo que alarga la validez a favor del cliente.

