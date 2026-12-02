# Bitácora · gob_obras


## Relevo 2026-09-21 — Alpine en fragmentos HTMX

- Hecho: llamada a `gobAlpine()` en las vistas con `x-data`: proyectos.
- Límite: probado con arnés (render de vistas + arnés de `gobAlpine` en Node con DOM/Alpine simulados); falta confirmarlo a ojo en el CRM real.
- Siguiente paso exacto: abrir las vistas afectadas en el CRM y comprobar que la consola queda limpia y los modales abren.

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php gob_obras`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.
