# Bitácora · peluqueria_canina

## Relevo 2026-09-22 — UI staff sin desviaciones

- Hecho: las vistas y el mount de cliente ya no abren conexión ni ejecutan DDL;
  sus campos, botones e insignias consumen primitivas oficiales. La auditoría
  de UI devuelve 0 desvíos y los guards de sidebar/HTMX/Alpine siguen verdes.
- Siguiente paso exacto: ejecutar la actualización modular en staging y
  comprobar que registra `20260922_000001_add_public_tokens_and_indexes.sql`
  antes del smoke funcional de altas, recepción y perfil público.

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php peluqueria_canina`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.
