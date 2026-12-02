# ERP · Recepcion de Mercancia

## Rol en la familia ERP
Este modulo separa la recepcion fisica del pedido de compra.

La propiedad de tablas y las fronteras de escritura de toda la familia están
definidas en `../ERP_DATA_CONTRACT.md` y verificadas contra el código.

`compras` decide que se pide.
`recepcion` registra que llego realmente, cuanto y cuando.

## Objetivo
Gestionar albaranes de entrada y recepciones parciales vinculadas a pedidos de
compra ERP.

## Estado actual
MVP funcional ya operativo.

Hoy cubre:
- bandeja de recepciones
- generacion de recepcion desde pedido ERP
- recepcion parcial por linea
- alta de albaran/recepcion
- entrada automatica a stock al registrar la recepcion

Cabecera, líneas, cantidades recibidas, saldos y movimientos forman una única
transacción: un fallo intermedio revierte la recepción completa.

La cantidad recibida se valida contra la precisión fotografiada en la línea de
compra. El albarán de recepción copia su unidad histórica y admite hasta cuatro
decimales de almacenamiento sin consultar de nuevo el maestro.

La navegación se deriva de las vistas `menu: true` del manifiesto y del
ClickUp Show del core; el módulo no mantiene sidebars PHP paralelos. Sus
actions staff solo se ejecutan mediante `router.php?view=...&action=...` y
fallan cerradas ante una invocación física.

## Encaje arquitectonico
`erp_logistica_recepcion` es la capa entre:
- `erp_logistica_compras`
- `erp_logistica_almacenes`

Debe ser la puerta de entrada de mercancia al ERP.

## Modulos relacionados
- Depende de: `erp_logistica_compras`
- Impacta en: `erp_logistica_almacenes`
- Consumidor vertical previsto: `taller_reparaciones` cuando compre piezas via ERP

## Casos de uso esperados
- recepcion completa
- recepcion parcial
- albaran de entrada
- trazabilidad por proveedor y almacen

## Reglas de diseño
Debe mantener:
- tablas y filtros del core
- `data-core-select`
- mismo patron UX que compras/almacenes

## Proximos pasos recomendados
1. Añadir diferencias de recepcion.
2. Añadir backorders y pendientes reales.
3. Añadir PDF/impresion del albaran.
4. Reflejar recepciones de piezas sobre verticales como taller.

## Evolución de esquema

El instalador representa el esquema final y `db/migrations/{mysql,sqlite}`
converge índices operativos mediante `GestorModulos`. `ensure_schema` queda como
fallback de compatibilidad.
