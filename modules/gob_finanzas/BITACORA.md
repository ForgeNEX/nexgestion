# Bitácora · gob_finanzas

## Relevo 2026-09-25 — formulario de factura

- `views/factura_form.php` adopta CoreForm con labels enlazados, CoreSelect nativo, CoreDatepicker, CoreSelectable, CoreButton y tokens Theme V2. Prueba contractual asegura permiso efectivo, names, URL/acción POST y destino HTMX originales.
- `facturas.php` muestra «Nueva factura» solo con el permiso que el dispatcher del POST realmente requiere. El formulario explica el bloqueo a grupos sin ese permiso. Hallazgo pendiente: manifest permite GET con `crear`, pero la acción POST del formulario exige `.editar`; no se tocó manifest/guard/handler en este corte.
- Pruebas focales, PHP lint, CoreForm guard, CoreSelect nativo, CorePines Modal, guard de fragmentos y `git diff --check` pasan. `factura_form.php` queda en cero hallazgos estrictos; el paquete baja de 273 a 239 avisos sin rebaseline. Smoke visual/autenticado pendiente.
- Hallazgo de arquitectura: las actions solo aceptan un `permission` en manifest y `router.php` lo comprueba antes de ejecutar el handler. Separar `.crear`/`.editar` requiere cambio global del contrato/dispatcher más pruebas de compatibilidad; no se puede resolver de forma fiable solo en este módulo.
- Siguiente paso exacto: obtener decisión de alcance para ampliar el contrato global de permisos alternativos en actions. Mientras tanto, mantener CTA/formulario alineados con el permiso ejecutable actual y continuar otras superficies independientes.

## Relevo 2026-09-25 — facturación UIX y permisos

- `views/facturas.php`: CorePines Modal, CoreForm/CoreButton, CoreSelect y CoreFilePond; acciones visibles alineadas con los permisos ya declarados. Rutas, names, payloads, guards, filtros y HTMX permanecen.
- Prueba focal, guards CoreForm/JS, runtime/contrato CorePines/CoreFilePond, lint y diff-check pasan. El auditor del paquete baja 345 → 273 sin rebaseline. La tabla y paleta Theme V2 siguen pendientes; no hubo smoke autenticado/visual porque no hay BD de preview disponible.
- Siguiente paso exacto: inspeccionar callers, permiso de alta/edición, contrato y render de `views/factura_form.php` antes de normalizar campos/acciones. Preservar rutas, names y POST; no tocar las otras vistas ni mounts en ese corte.

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php gob_finanzas`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.
