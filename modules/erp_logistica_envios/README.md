# ERP · Envios y Trazabilidad

## Rol en la familia ERP
Este modulo debe ser la capa transversal de expedicion y trazabilidad del ERP.

La propiedad de tablas y las fronteras de escritura de toda la familia están
definidas en `../ERP_DATA_CONTRACT.md` y verificadas contra el código.

No es solo "logistica" en sentido estrecho; debe servir a cualquier negocio que
necesite:
- preparar envios
- seguir expediciones
- gestionar incidencias
- controlar garantias

## Objetivo
Gestionar:
- procesamiento de envios
- trazabilidad
- garantias
- integracion con ventas y stock

## Estado actual
MVP operativo de expedición y trazabilidad.

Hoy permite expedir sólo unidades pendientes de pedidos de venta, descontar el
stock físico al despachar o entregar, conservar trazabilidad, registrar
garantías e incidencias y emitir albaranes operativos descargables. Los
albaranes no son facturas ni documentos fiscales.

La creación de una expedición constituye una única frontera transaccional:
cabecera, líneas, consumo de reservas, saldo global y por ubicación,
movimientos, cantidades expedidas y estado del pedido se confirman o revierten
juntos. Antes de mutar se agregan las solicitudes por línea, producto y
ubicación; se admite dividir una línea entre ubicaciones, pero no superar su
pendiente, el stock físico ni consumir unidades reservadas por otro pedido.

La expedición valida y copia la unidad y precisión de la línea de venta; el
albarán vuelve a copiar ese snapshot. Un cambio posterior en el catálogo de
unidades no altera documentos ya emitidos.

La descarga staff de cada albarán usa exclusivamente la action GET declarada
`erp_logistica_envios_download_delivery_note`, mediante
`router.php?view=erp_log_env_albaranes&action=...`; los archivos físicos de
`actions/` no forman parte del contrato público.

La navegación se deriva de las vistas `menu: true` del manifiesto y del
ClickUp Show del core; el módulo no mantiene sidebars PHP paralelos. Todas sus
actions fallan cerradas ante una invocación física.

## Alcance previsto
- preparar expediciones
- marcar estado logistico
- registrar incidencias y garantias
- conectar con pedidos de venta y stock

## Encaje arquitectonico
Debe apoyarse en:
- `erp_logistica_ventas`
- `erp_logistica_almacenes`

Y despues alimentar dashboard ERP con:
- expediciones activas
- envios retrasados
- incidencias

## Modulos relacionados
- Depende funcionalmente de: `erp_logistica_almacenes`
- Se complementa con: `erp_logistica_ventas`

## Reglas de diseño
Debe seguir el contrato del core:
- tablas homologadas
- selects enriquecidos del core
- contexto/slideover oficiales

## Límites y próximos pasos
1. Integrar conectores de transportista y eventos de seguimiento externos.
2. Añadir etiquetas de transporte y captura de prueba de entrega.
3. Ampliar métricas de plazo y nivel de servicio por transportista.
4. Añadir avisos automáticos de retrasos o incidencias.
5. La instalación y el ciclo funcional secuencial están certificados en MySQL
   temporal; quedan para fases posteriores los bloqueos y carreras de
   expediciones realmente concurrentes.

## Evolución de esquema

El instalador y las migraciones por driver incluyen ubicación origen, FKs e
índices de expedición/albarán. La actualización elimina la unicidad histórica
de `erp_shipments.order_id`, permitiendo expediciones parciales múltiples sin
perder el índice normal que sostiene la FK.
