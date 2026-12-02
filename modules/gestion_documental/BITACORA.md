# Bitácora · gestdoc

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php gestdoc`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.

## Continuación 2026-09-25 — plantillas de checklist

- Hecho: `views/admin.php` conserva consulta bajo `.ver`, limita alta/borrado a `gestdoc_admin.gestionar` (coincide con manifest/guards), adopta CoreChoice/CoreButton/CoreSelect nativo con mount local y avisa el modo de solo lectura.
- Test `tools/admin_uix_contract_test.php` (SQLite `:memory:`) protege roles, payload, POSTs, métodos, target HTMX e inicialización CoreSelect. PHP lint y auditor focal pasan; strict de la vista 4 → 0, paquete 286 → 279 sin rebaseline. Sin smoke autenticado/visual.
- No se cambiaron rutas, guards ni handlers.
- Siguiente paso exacto: auditar `gob_base/views/config.php` y sus consumidores del UI compartido antes de decidir si una modificación local queda dentro del módulo o afecta a los módulos dependientes; requiere revisar permisos, actions y contratos, y acotar explícitamente los archivos.
