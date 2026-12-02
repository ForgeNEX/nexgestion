ARQUITECTURA OBJETIVO · ERP MODULAR UNIVERSAL
=============================================

Fecha: 2026-06-12
Repositorio: nexgestion
Ambito: familia `modules/erp_*`, `inventory_sat`, `taller_reparaciones`

1. DECISION ESTRATEGICA
-----------------------

La familia `erp_*` no debe evolucionar como "ERP de logistica cerrado", sino
como un ERP modular universal capaz de servir a multiples tipos de negocio.

Por tanto:

- `erp_logistica_catalogo` debe tratarse como el nucleo de catalogo maestro ERP
- `erp_logistica_almacenes` debe tratarse como el nucleo de stock/movimientos ERP
- `erp_logistica_ventas` debe tratarse como el nucleo de ventas/pedidos ERP
- `erp_logistica_envios` debe tratarse como el nucleo de envios/trazabilidad ERP
- `erp_logistica_pos` debe tratarse como el nucleo POS/Kiosko ERP

Los slugs actuales pueden mantenerse por compatibilidad, pero funcionalmente
deben pensarse como modulos transversales del ERP.

2. HALLAZGO CLAVE
-----------------

La investigacion de esquema ya confirma que:

- `erp_logistica_catalogo`
  - ya cubre productos, categorias, marcas, tipos, atributos, etiquetas,
    precios y packs
- `erp_logistica_almacenes`
  - ya cubre almacenes, balances, movimientos, transferencias, ubicaciones y
    reubicaciones

Conclusion:

- no tiene sentido reconstruir un "inventario universal" paralelo dentro de
  `inventory_sat`
- la base universal de catalogo y stock debe vivir en la familia ERP

3. CAPAS DEL ERP
----------------

3.1. ERP Core conceptual

No existe aun como modulo unico, pero debe definirse como contrato comun.

Dominios que deben considerarse core ERP:

- terceros
  - clientes
  - proveedores
  - contactos
- documentos base
  - pedido
  - albaran
  - factura
  - presupuesto ERP cuando exista
- estados documentales
- series y numeracion
- archivos, notas y etiquetas
- dashboard ERP comun
- registro de widgets/paneles por modulo

3.2. Modulos transversales ERP

Estos no son "verticales de negocio", sino piezas reutilizables:

- catalogo
- almacenes
- ventas
- compras
- recepcion / albaranes de entrada
- envios
- POS
- proyectos
- cobros/pagos

3.3. Verticales de negocio

Estos viven por encima del ERP transversal:

- `taller_reparaciones` = vertical automocion
- SAT universal ligero si se mantiene
- futuras verticales de:
  - informatica
  - moviles
  - electrodomesticos
  - distribucion especializada
  - obra/proyectos sectoriales

4. QUE DEBE SER CORE Y QUE NO
-----------------------------

4.1. Core necesario

- productos/servicios
- categorias y marcas
- almacenes y ubicaciones
- movimientos de stock
- pedidos de venta
- devoluciones
- envios y trazabilidad
- dashboard ERP registrable por widgets

4.2. Core a ampliar pronto

- proveedores
- compras
- pedidos a proveedor
- albaranes de entrada
- reservas de stock
- consumo por documento/orden
- proyectos

4.3. No meter en core

No deben entrar en el core:

- campos especificos de coche
- IMEI/serial de moviles como contrato universal obligatorio
- checklists sectoriales
- estados de operativa propios de un taller concreto
- plantillas de comunicacion de un vertical

Todo eso debe vivir en verticales o en metadata especializada.

5. PAPEL DE INVENTORY_SAT
-------------------------

`inventory_sat` no debe seguir creciendo como motor universal principal.

Rol recomendado:

- mantenerlo como SAT basico/legacy
- conservarlo para casos ligeros o compatibilidad
- no invertir en duplicar:
  - catalogo maestro
  - balances por almacen
  - movimientos
  - ubicaciones
  - transferencias

Si se toca en el futuro, que sea para:

- hacer de adaptador fino a ERP
- o para ofrecer una UI SAT ligera apoyada en tablas ERP

6. PAPEL DE TALLER_REPARACIONES
-------------------------------

`taller_reparaciones` si debe seguir creciendo, pero como vertical de
automocion.

Debe apoyarse progresivamente en ERP para:

- catalogo de piezas
- stock disponible
- movimientos
- reservas
- pedidos a proveedor
- albaranes de entrada

No debe convertirse en otro inventario generalista paralelo.

7. CONTRATO DEL DASHBOARD ERP
-----------------------------

El dashboard ERP debe ser comun y dinamico.

Objetivo:

- detectar modulos ERP activos
- pintar solo bloques relevantes
- permitir que cada modulo registre sus KPIs/paneles/alertas

Contrato recomendado de mounts:

- `erp.dashboard.kpis`
- `erp.dashboard.panels`
- `erp.dashboard.alerts`
- `erp.dashboard.quicklinks`

Cada modulo ERP deberia poder registrar:

- `widget_id`
- `title`
- `file`
- `order`
- `size`
- `permission`
- `condition` opcional segun modulo activo/datos disponibles

Ejemplos:

- `erp_logistica_almacenes`
  - bajo stock
  - ocupacion por almacen
  - movimientos recientes
- `erp_logistica_ventas`
  - pedidos abiertos
  - devoluciones
  - volumen diario
- `erp_logistica_envios`
  - expediciones activas
  - incidencias
  - garantias
- futuro `erp_logistica_compras`
  - pedidos a proveedor pendientes
  - recepciones parciales
  - retrasos de proveedor
- futuro `erp_proyectos`
  - proyectos activos
  - hitos vencidos
  - imputacion estimada

8. MODULOS ERP RECOMENDADOS A CONTINUACION
------------------------------------------

8.1. `erp_logistica_compras`

Debe cubrir:

- proveedores
- pedidos a proveedor
- lineas de compra
- estados:
  - borrador
  - enviado
  - parcial
  - recibido
  - cancelado
- coste esperado
- fechas previstas

8.2. `erp_logistica_recepcion`

Debe cubrir:

- albaranes de entrada
- recepcion parcial
- diferencias con pedido
- entrada a stock
- trazabilidad de lo recibido

8.3. `erp_proyectos`

Debe cubrir:

- proyectos
- fases/hitos
- costes y materiales
- relaciones con documentos ERP

9. MATRIZ DE PROPIEDAD FUNCIONAL
--------------------------------

9.1. Vive en ERP

- catalogo maestro
- productos y servicios
- stock por almacen
- movimientos
- ubicaciones
- transferencias
- compras
- recepcion de mercancia
- pedidos de venta
- devoluciones
- trazabilidad logistica

9.2. Vive en vertical automocion

- recepcion del vehiculo
- firma y checklist de entrada
- asignacion tecnica
- fechas compromiso del taller
- timeline de reparacion
- presupuesto y cobro del taller
- agenda de taller

9.3. Vive como puente

- reservas de stock por orden de taller
- consumo real de piezas por orden
- solicitud de compra desde orden
- aviso de pieza recibida

10. ORDEN DE IMPLEMENTACION RECOMENDADO
---------------------------------------

Fase 1

- congelar crecimiento estructural de `inventory_sat`
- declarar ERP como fuente universal de catalogo/stock
- documentar contrato del dashboard ERP

Fase 2

- construir `erp_logistica_compras`
- construir proveedores y pedidos a proveedor

Fase 3

- construir `erp_logistica_recepcion`
- conectar recepcion con `erp_logistica_almacenes`

Fase 4

- tender puente `taller_reparaciones` -> ERP:
  - piezas ERP
  - reservas
  - consumo
  - compras

Fase 5

- crear `erp_proyectos`
- conectar proyectos con documentos ERP y verticales

11. REGLA DE DISEÑO Y STACK
---------------------------

Los nuevos modulos ERP deben respetar las reglas del core ya fijadas:

- tablas homologadas del core
- `data-core-select`
- `data-core-filepond`
- `window.CorePines.openContextMenu(...)`
- `window.CorePines.openSlideover(...)`
- `Apache ECharts` para gráficas del módulo
- `FullCalendar` para agendas reales
- `Tagify` para tags/relaciones
- `CoreSelect` con motor PineUI en catálogos complejos y `CoreTagify` cuando el multi-valor necesite chips

No introducir UI vanilla si ya existe primitive oficial del core.

12. CONCLUSION PRACTICA
-----------------------

La ruta correcta no es:

- hacer crecer `inventory_sat` hasta duplicar un ERP de stock

La ruta correcta si es:

- consolidar la familia `erp_*` como ERP universal modular
- usar `taller_reparaciones` como vertical automocion
- dejar `inventory_sat` en modo basico/legacy o reconvertirlo a capa ligera

Este documento sustituye cualquier intuicion previa de usar `inventory_sat`
como backend universal principal del SAT.
