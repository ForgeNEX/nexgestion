# Bitácora · gob_base


## Relevo 2026-09-21 — Alpine en fragmentos HTMX

- Hecho: publicado `gobAlpine()` en `gob_shared_js()` (GOB_JS 1.2.5) para registrar/reparar los componentes Alpine de las vistas que llegan por HTMX.
- Límite: probado con arnés (render de vistas + arnés de `gobAlpine` en Node con DOM/Alpine simulados); falta confirmarlo a ojo en el CRM real.
- Siguiente paso exacto: abrir las vistas afectadas en el CRM y comprobar que la consola queda limpia y los modales abren.

## Relevo 2026-09-13 — verificación contra MySQL real

- Hecho: install idempotente y barrido de vistas/acciones contra MariaDB 10.11 real sin errores SQL; corregido `fputcsv` sin `escape`.
- Límite: acciones probadas con payload mínimo (validaciones y lecturas), no formularios completos.
- Siguiente paso exacto: comprobar a ojo en el CRM real (sigue pendiente del relevo del 11-sep).

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php gob_base`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.
