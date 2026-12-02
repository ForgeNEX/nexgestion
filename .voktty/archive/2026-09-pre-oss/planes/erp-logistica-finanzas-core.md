# ERP logística con Finanzas core

Estado: cerrado y archivado el 2026-08-09. El contrato permanece vigente en
`docs/architecture/ADR-001-finanzas-core-como-unica-fuente.md`; el trabajo futuro
de la familia continúa en
`.voktty/plans/activos/plan-familia-erp-multiproposito.md`.

## Goal
Hacer que Pedidos ERP creen y enlacen presupuestos core sin duplicar documentos fiscales ni reglas comerciales.

Contrato normativo: [ADR-001: Finanzas core como única fuente](../../../docs/architecture/ADR-001-finanzas-core-como-unica-fuente.md).

## Tasks
- [x] Añadir la relación persistente pedido ERP → presupuesto core y migración compatible MySQL/SQLite. → Verify: un pedido solo puede tener un enlace activo.
- [x] Crear adaptador ERP que transforma las líneas operativas en items del `CommercialDocumentService`. → Verify: IVA, cantidades, precio y cliente coinciden.
- [x] Exponer acción con permisos de Ventas y Finanzas, idempotente por pedido. → Verify: una segunda petición abre el presupuesto existente.
- [x] Añadir la acción y estado del enlace en la ficha de pedido. → Verify: se crea/abre el presupuesto desde ERP sin emitir factura.
- [x] Validar sintaxis y pruebas de integración del adaptador. → Verify: PHP lint, test y diff limpio.

## Done When
- [x] ERP Ventas usa el documento comercial core como única fuente de presupuesto.
- [x] El pedido sigue siendo operativo: no altera stock ni emite facturas automáticamente.

## Mapa de integración de la familia ERP

| Área ERP | Integra con el core | Cuándo | No hace automáticamente |
| --- | --- | --- | --- |
| Ventas y TPV | Presupuesto | Desde un pedido, por acción explícita | Emitir factura, cobro o stock fiscal |
| Envíos y devoluciones | Ninguna por ahora | Solo aportan trazabilidad operativa al pedido | Rectificar o abonar documentos fiscales |
| Compras y recepción | Gasto | Solo al registrar una factura/justificante real del proveedor | Convertir un pedido o una recepción en gasto |
| Almacenes y catálogo | Ninguna | Precios, IVA y stock sirven de fuente operativa | Mantener una copia de presupuestos/facturas |

La integración Compras → Gasto también quedó implementada posteriormente con
número, fecha, proveedor, importe y justificante obligatorios.
