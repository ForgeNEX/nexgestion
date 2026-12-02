# Bitácora

## Siguiente paso exacto

Probar la adopción de `contracts` contra MySQL y seleccionar el proveedor
QTSP/sandbox después de revisar la implementación simulada.

## Pendiente

- cerrar perfiles legalmente exigibles por tipo documental;
- seleccionar QTSP y confirmar sandbox, servicios cualificados y residencia/transferencias;
- ejecutar la prueba MySQL del consumidor `contracts` y decidir la persistencia de su relación con el envelope;
- diseñar migración de firmas legacy y compatibilidad de descargas.

## Cerrado en este bloque

- el manifiesto apunta a los instaladores SQL por driver;
- el esquema base separa operación, firmantes, idempotencia, proveedor, eventos,
  entregas, validación y evidencias;
- los binarios quedan fuera de las tablas y se referencian mediante `core_media`.
- el adaptador `FirmasDigitalesLegacyContractsAdapter` traduce contratos legacy en
  modo lectura y conserva `simple`/`indeterminate` sin exponer el PNG.
- el servicio operativo ya prueba create/start/status/validate/evidence/cancel;
  el proveedor disponible es `simulated` y no se ofrece como firma legal.
- `contracts` consume `crm.signatures.core` mediante `CapabilityInvoker`, sin
  cargar PHP ni tablas de `firmas_digitales`; su ficha permite crear el sobre,
  iniciar la simulación y consultar el estado.
