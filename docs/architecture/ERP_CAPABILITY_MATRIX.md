# Matriz de capacidades ERP y aceptación

Esta matriz impide tratar una vista declarada como producto terminado solo por
tener interfaz. Cada bloque debe mantener una acción persistente, permisos y un
caso de aceptación. La prueba `tests/erp_capability_contract_test.php` garantiza
que manifiestos, vistas, acciones y esta matriz sigan existiendo en conjunto.

| Módulo | Capacidades reales actuales | Caso de aceptación mínimo |
| --- | --- | --- |
| Catálogo (`ERP-300C`) | Maestro de productos con política inventariable, unidad base, precisión `0..4` y snapshots documentales; taxonomías planas y definiciones de tarifas, packs, atributos y etiquetas | Un producto en kg conserva tres decimales durante compra, recepción, stock, venta, expedición y devolución; una pieza rechaza fracciones y los documentos mantienen su unidad histórica. |
| Almacenes | Stock, inventario, ubicaciones, entradas, salidas, transferencias, movimientos y reubicaciones | Cada movimiento modifica balance y no permite salida/traslado superior al disponible; la suma de ubicaciones se ajusta al retirar. |
| Ventas | Pedido, reserva, devolución, fidelización, presupuesto core enlazado e informes operativos | Borrador→confirmado reserva; cancelación libera; presupuesto se crea una sola vez; indicadores se calculan desde tablas ERP. |
| Envíos | Expedición, seguimiento, consumo de reserva, albarán operativo PDF y garantías | Expedición parcial descuenta solo sus líneas; un envío entregado genera un único albarán no fiscal. |
| Compras | Proveedores, pedidos y facturas de proveedor enlazadas a Gastos core | Pedido enviado se abre en Recepción; una factura requiere comprobante y genera un único gasto core. |
| Recepción | Albarán de proveedor y entrada parcial/completa | El albarán incrementa stock y no supera lo pendiente del pedido. |
| TPV/Kiosko | Venta de mostrador, caja, arqueo y medios de pago | Crear venta requiere caja abierta, reduce stock y deja pedido entregado sin factura automática. |
| API ERP | Lectura autenticada de resumen, stock, pedidos de venta, compras y expediciones | Una API key con `erp:read` consulta `/api/v1/erp/{recurso}`; no expone escritura de stock ni emisión financiera. |
| Contrato de datos | Un propietario por tabla, writers SQL declarados y mutaciones cruzadas mediadas | Los 43 nombres de tabla coinciden por driver; cualquier writer nuevo o excepción cruzada rompe la prueba contractual. |

## Invariantes de hardening verificadas

- La reserva valida la necesidad agregada por producto y no sobre-reserva
  cuando un pedido repite el mismo producto en varias líneas.
- Una venta POS revierte pedido, stock, movimientos y pago si falla cualquier
  paso; una recepción revierte cabecera, líneas, cantidades y stock si falla
  una línea intermedia.
- Una expedición agrega solicitudes por línea, producto y ubicación, respeta
  reservas ajenas y revierte cabecera, stock, movimientos, reservas y estado
  ante un fallo tardío.
- Crear o cambiar una devolución revierte en conjunto stock, movimientos,
  fidelización y cantidades derivadas; las devoluciones rechazadas no cuentan
  como unidades devueltas y repetir una transición recibida no duplica efectos.
- Toda action física ERP está declarada en su manifest, se despacha por
  `router.php?view=...&action=...` y su guard rechaza ejecución fuera de ese
  contexto. Nginx bloquea además `/modules/` en la imagen Docker.
- La navegación ERP procede del manifest/ClickUp Show; no existen sidebars PHP
  huérfanos como segundo catálogo de enlaces.

Estas garantías se ejercitan en `tests/erp_failure_invariants_test.php` y
`tests/erp_capability_contract_test.php` sobre SQLite y contratos estáticos.
`tests/erp_data_ownership_contract_test.php` coteja
`modules/ERP_DATA_CONTRACT.json` con instaladores, PHP runtime y servicios de
mutación entre módulos.
`tests/erp_mysql_lifecycle_integration_test.php` certifica bajo opt-in una base
MySQL temporal y `tests/erp_http_htmx_integration_test.php` recorre el router
real con las 32 vistas, sesiones, permisos y mutaciones representativas. Ninguno
de los dos arneses toca el tenant configurado.

## Capacidades aún pendientes, no anunciadas como terminadas

- Catálogo: conversiones y unidades alternativas de compra/venta, identificadores alternativos, variantes y valores de
  atributos, asignación de etiquetas, resolver de tarifas y semántica completa
  de packs.
- Valoración, lotes/series, mínimos de reposición y escáner.
- API ERP de escritura, conciliación bancaria y lectura OCR.

Mientras una capacidad permanezca aquí, no debe exponerse en navegación como si
estuviera completada. Finanzas se rige adicionalmente por
[ADR-001](ADR-001-finanzas-core-como-unica-fuente.md).
