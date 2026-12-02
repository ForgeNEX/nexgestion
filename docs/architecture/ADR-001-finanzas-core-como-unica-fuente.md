# ADR-001: Finanzas core como única fuente de documentos comerciales y fiscales

## Estado

Aceptada — 2026-07-22.

## Contexto

El CRM admite módulos externos verticales y ERP. Esos módulos suelen manejar
pedidos, reservas, trabajos, recepciones, piezas, servicios o consumos. Si cada
módulo crea su propia tabla, numeración y flujo de presupuestos, facturas o
gastos, el tenant termina con documentos duplicados y no puede garantizar el
control fiscal, Verifactu, permisos ni trazabilidad.

El core ya dispone de los dominios `propuestas_presupuestos`, `facturacion` y
`gastos`, además de sus permisos, datos fiscales y ciclo documental. Este ADR
fija cómo deben conectarse los módulos a esos dominios.

## Decisión

`Finanzas core` es el propietario exclusivo de:

- propuestas y presupuestos;
- facturas, rectificativas, sus series, numeración, PDF, QR, hashes y envío
  fiscal;
- gastos contables y sus categorías generales;
- datos fiscales del emisor, certificado y configuración Verifactu;
- aprobaciones, conversiones y cambios de estado de documentos financieros.

Un módulo externo puede ser propietario de sus propios hechos operativos:

- pedido, albarán, envío, devolución, reserva, stock, lote y almacén;
- orden de trabajo, parte, horas, piezas consumidas y coste técnico;
- orden de compra, recepción, proveedor y sus cantidades previstas/recibidas.

Cuando necesite crear un documento financiero, el módulo debe usar el servicio
o la acción del core y persistir **solo una relación trazable** con el documento
que devuelve el core. No debe copiar ni sincronizar hacia atrás el documento
financiero.

## Patrón obligatorio de integración

1. El módulo valida su permiso operativo y el permiso core necesario.
2. Construye una fotografía inmutable del hecho operativo: destinatario,
   conceptos, cantidades, precio, descuento e impuestos.
3. Invoca el servicio core correspondiente. Para presupuestos actuales:
   `App\Application\Service\CommercialDocumentService::create('budget', ...)`.
4. El documento se crea siempre en el estado permitido por el core; desde ERP
   Ventas el estado inicial es `draft`.
5. Guarda una relación única `origen_operativo → tipo_documento → id_core`, más
   una huella del origen. Un segundo intento debe recuperar el mismo vínculo.
6. A partir de ese momento, cualquier cambio comercial o fiscal se realiza en
   Finanzas. El módulo puede mostrar el estado o abrir el documento, pero no
   reescribirlo silenciosamente.

El piloto de referencia es `erp_logistica_ventas`: un pedido puede crear un
presupuesto core y guarda el enlace en `erp_sales_commercial_links`.

## Matriz de conexiones

| Hecho del módulo | Documento core posible | Momento válido | Nunca automático |
| --- | --- | --- | --- |
| Pedido de venta o TPV | Presupuesto | Acción explícita de usuario autorizado | Factura, cobro o movimiento fiscal |
| Envío, entrega o devolución | Ninguno inicialmente | Solo trazabilidad sobre el pedido | Factura rectificativa o abono |
| Orden de compra | Ninguno | Aún es una previsión operativa | Gasto contable |
| Recepción de proveedor | Ninguno inicialmente | Actualiza stock/coste operativo | Gasto contable |
| Factura/justificante real de proveedor | Gasto | Tras capturar emisor, fecha, base, IVA y justificante | Crearlo desde una simple recepción |
| Parte de trabajo/piezas | Presupuesto o gasto, según caso | Acción explícita con detalle validado | Factura directa |

## Prohibiciones

Los módulos no pueden:

- crear tablas paralelas de `facturas`, `presupuestos`, `series`, `rectificativas`
  o `gastos` para sustituir al core;
- numerar o emitir documentos fiscales;
- generar QR, hash, PDF fiscal o remisiones Verifactu;
- convertir un pedido, envío, devolución, recepción o consumo en factura/gasto
  sin la confirmación y validación del core;
- modificar desde el módulo un documento core que ya haya avanzado en su ciclo;
- asumir que una modificación de precio, IVA o stock actualiza documentos
  financieros ya creados.

## Permisos

La autorización es acumulativa, nunca heredada solo por el módulo:

- permiso operativo del módulo, por ejemplo
  `erp_log_ventas_pedidos.gestionar`;
- permiso del core sobre el efecto, por ejemplo
  `propuestas_presupuestos.crear` bajo el módulo lógico `crm_core`.

El usuario que puede gestionar un pedido pero no crear presupuestos podrá seguir
operando el pedido, pero no verá ni ejecutará la creación financiera.

## Consecuencias y trade-offs

**Ventajas**

- Un único ciclo fiscal y una única trazabilidad por tenant.
- Verifactu, series, certificados y retención se mantienen fuera de módulos
  verticales.
- Las integraciones se pueden ampliar sin migrar documentos entre silos.

**Coste aceptado**

- El módulo no puede tener un flujo de factura “rápido” independiente.
- Debe existir una acción explícita y una relación de integración por cada
  puente financiero.

Es aceptable porque evita documentos duplicados y asegura que toda factura
legal se somete a las mismas validaciones.

## Cuándo revisar esta decisión

Solo se revisará si el core expone contratos versionados adicionales para
albaranes, cobros, compras o contabilidad. Incluso entonces, serán extensiones
del mismo dominio financiero central, no implementaciones fiscales paralelas.
