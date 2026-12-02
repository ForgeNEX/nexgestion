# Changelog

## 0.2.0 - 2026-08-02

- Se crea el esqueleto documental del módulo.
- Se añade el esquema base MySQL/SQLite para envelopes, firmantes, idempotencia,
  operaciones de proveedor, eventos, entregas, validaciones y evidencias.
- Se añade un adaptador de lectura para normalizar contratos firmados por el flujo
  gráfico legacy, sin modificar sus tablas ni elevar su cualificación legal.
- Se publica la primera implementación experimental de `crm.signatures.core` con
  servicio, acciones protegidas, proveedor simulado y pruebas de ciclo completo.
- Se identifica el flujo legado de firma de `contracts` como piloto de migración, no como capacidad reutilizable.
- Se fija la política de no custodiar claves privadas, no usar CDN y no declarar perfiles AdES/QES sin QTSP y validación verificable.
