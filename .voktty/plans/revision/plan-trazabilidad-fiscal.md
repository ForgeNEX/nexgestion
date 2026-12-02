# Trazabilidad fiscal VERI*FACTU

## Goal
Mantener una cadena fiscal inmutable por SIF y obligado tributario, consultable y exportable para una inspección.

## Tasks

- [x] Crear ledger y cabeceras de cadena con índices, snapshots y bloqueos SQL. → Verificar: migración aplicada y triggers activos.
- [x] Encadenar cada emisión contra el último registro del SIF/emisor, sin separar por serie o ejercicio. → Verificar: dos series consecutivas comparten hash anterior.
- [x] Exponer consulta de trazabilidad y comprobación de cadena. → Verificar: lista secuencia, hashes, XML y estados AEAT.
- [x] Generar expediente ZIP de inspección con XML, respuestas, manifiesto y checksums. → Verificar: ZIP generado y manifiesto comprobado sin ext-zip.
- [x] Proteger ledger, envíos y exportaciones frente a edición o borrado. → Verificar: SQL directo falla y la prueba de emisión sigue pasando.

## Done When

- [x] Una inspección puede seguir y descargar la cadena fiscal completa del tenant sin depender de la tabla de facturas.
