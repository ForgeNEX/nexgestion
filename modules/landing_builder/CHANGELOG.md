# Changelog

## 2026-05-05

### MVP inicial
- Se crea `landing_builder` como modulo externo instalable/desinstalable.
- Se anade `landing_builder_panel` para gestionar multiples landings.
- Se habilita endpoint publico modular para render por `slug`.
- El CTA conecta captacion con CRM.

### Persistencia de captacion
- La operativa deja de depender funcionalmente de `mod_landing_builder_leads`.
- `prospects` pasa a ser la fuente de verdad con `source=landing:<slug>`.
- El panel muestra fallback de URL publica directa cuando el alias bonito no esta configurado.
