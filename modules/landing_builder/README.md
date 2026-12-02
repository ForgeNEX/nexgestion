# Modulo `landing_builder`

## Resumen
- Nombre: `Landing Builder`
- Slug: `landing_builder`
- Objetivo: crear multiples landings publicas con CTA conectado a captacion del CRM.
- Estado actual: MVP operativo.

## Documentacion local del modulo

- Estado tecnico y alcance: `modules/landing_builder/README.md`
- Hitos del modulo: `modules/landing_builder/CHANGELOG.md`
- Continuidad inmediata del modulo: `modules/landing_builder/BITACORA.md`

## Alcance actual

### Panel staff
- Vista interna `landing_builder_panel`.
- Alta, edicion y borrado de landings.
- Variables MVP de plantilla para logo, hero, CTA, footer y bloques JSON.

### Publicacion publica
- Endpoint publico `landing_public`.
- Alias sugerido `landing`.
- Fallback directo a `modules/landing_builder/public/landing.php?slug=<slug>`.
- La captacion publica via formulario exige `Same-Origin` en mutaciones antes de persistir leads.

### Captacion CRM
- El CTA publica o actualiza captacion en `prospects`.
- `source=landing:<slug>` queda como fuente funcional principal.

## Integraciones que importan
- `prospects` como fuente de verdad de captacion.
- alias/rutas publicas del core.

## Pendiente natural
- accion UI para publicar/activar alias sin paso manual,
- selector de media del core,
- lectura operativa de leads dentro del panel.
