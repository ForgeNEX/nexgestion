# ERP funcional: endurecimiento y cobertura real

Estado: supersedido y archivado el 2026-08-09. Los pendientes MySQL, HTMX e
invariantes fallidas se integraron como `ERP-100` en
`.voktty/plans/activos/plan-familia-erp-multiproposito.md`.

## Goal
Hacer que cada capacidad visible de la familia ERP ejecute un flujo real,
transaccional y trazable; Finanzas core seguirá siendo la única fuente fiscal.

## Tasks
- [x] Inventariar cada vista/acción declarada en los siete manifiestos ERP y asociarle un caso de aceptación ejecutable. → Verify: matriz `capacidad → acción → prueba` sin pantallas declaradas solo como placeholder.
- [~] Endurecer catálogo y almacenes: impedir saldos negativos, validar ubicaciones/transferencias y registrar cada ajuste con actor y motivo. → Saldos globales/ubicaciones se reconcilian en salida, traslado e inventario; queda ampliar batería SQLite/MySQL. Verify: pruebas de entrada, salida, inventario, traslado y reubicación conservan balances coherentes.
- [x] Corregir el ciclo de pedido: confirmar/preparar reserva stock, cancelar libera, envío consume y entrega exige expedición completa. Las nuevas expediciones salen enviadas/entregadas para no consumir stock en una mera preparación. → Verify: transición borrador→confirmado, cancelación y envío parcial/completo actualizan reserva y stock correctamente.
- [x] Convertir TPV/Kiosko en venta operativa inmediata: consumir stock mediante salida trazada, sin generar factura automática. → Verify: una venta TPV reduce stock, deja pedido/venta y no crea documento fiscal.
- [x] Unificar Compras y Recepción: la recepción con albarán será el único alta física desde un pedido; Compras conservará pedido y estado. → Verify: recepción parcial/completa genera un albarán, una entrada y nunca permite superar lo pedido.
- [x] Crear albarán de venta desde Envíos, enlazado a pedido y expedición, con numeración operativa y PDF no fiscal. → Verify: una expedición entregada produce un único albarán y una devolución no genera rectificativa automática.
- [x] Completar puentes con core: pedido→presupuesto y factura/justificante de proveedor→gasto con datos y evidencia obligatorios. → Verify: permisos dobles, enlace único y ausencia de tablas/documentos fiscales ERP.
- [x] Implementar Caja y Arqueo para TPV: aperturas, cierres, medios de pago, diferencias y auditoría; nunca sustituye facturación. → Verify: no hay venta TPV sin sesión de caja y el cierre cuadra o deja diferencia explicada.
- [x] Exponer paneles e informes reales: ventas, compras pendientes, rotación, stock bajo y margen estimado; API interna versionada de solo lectura con permisos. → Dashboard e informes calculan ventas, compras pendientes, expediciones, riesgo por reservas, rotación y margen operativo; `erp:read` expone solo consultas. Verify: cada KPI se calcula desde tablas operativas y no permite escribir stock ni finanzas.
- [~] Ejecutar la batería ERP completa en SQLite/MySQL, lint de acciones y smoke HTMX por vista; corregir cualquier capacidad declarada que no pase. → Lint de 114 PHP ERP, manifiestos JSON, contratos de acciones/API, puente de presupuestos y escenario transaccional SQLite verdes. Falta repetir el escenario contra MySQL y hacer smoke HTMX por cada vista declarada. Verify: informe de pruebas verde y matriz inicial completada.

## Done When
- [x] Ningún menú ERP declarado lleva a una pantalla puramente visual ni a una acción sin endpoint implementado; el contrato automático verifica manifiestos, vistas y acciones.
- [ ] Stock, reservas, recepciones, expediciones y devoluciones conservan invariantes bajo operaciones parciales y fallidas.
- [ ] Los documentos financieros salen únicamente de Finanzas core conforme a [ADR-001](../../../docs/architecture/ADR-001-finanzas-core-como-unica-fuente.md).

Este estado se conserva como evidencia histórica. No se ejecuta desde aquí.
