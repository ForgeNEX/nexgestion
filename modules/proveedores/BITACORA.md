# Bitácora · proveedores

## Relevo 2026-09-24 — Core UI en perfil

- Hecho: `views/perfil.php` adopta CoreForm/CoreChoice/CoreSelect/CoreButton y
  CoreFilePond en las nueve pestañas; `tests/proveedores_perfil_uix_render_test.php`
  verifica render real, semántica HTMX, controles dinámicos y upload multipart.
  Lint PHP, test focal y guarda de JS/Alpine pasan. El auditor ya no encuentra
  campos ni botones escritos manualmente en esta vista; no se cambió el baseline.
- Hecho: el overlay de email adopta Modal CorePines; el runtime JSDOM usa HTML
  real renderizado y verifica foco, portal, cierre, Escape y beforeSwap. Mantiene
  action `send_email`, payload, estado busy y target `#main-content`.
- Hecho: edición de contacto y carga documental también adoptan Modal
  CorePines. Contacto clona su formulario desde `<template>` inerte, procesa
  HTMX en la instancia y conserva el callback after-request. Upload conserva
  el mismo input CoreFilePond y multipart; se elimina el listener Escape local.
- Hecho: historial y actualización de precio en el perfil usan Modal CorePines;
  los valores de `onclick` se codifican como JSON y el historial se construye
  con nodos/textContent, no concatenación HTML. Se preservan acción, payload,
  target HTMX y refresco posterior. Prueba JSDOM con datos hostiles cubre ambos
  flujos; también se codifican los call sites compartidos de `views/productos.php`.
- Hecho: `views/productos.php` codifica `HIST` para contexto `<script>`, compone
  el historial con DOM/textContent, declara la variación con acentos Theme V2 y
  migra historial/precio a CorePines. La prueba cubre fixture hostil, foco,
  Escape, retorno, beforeSwap y reapertura post-HTMX; conserva `update_precio`,
  payload y target. Sin cambios en actions, permisos o esquema.
- Pendiente: smoke visual autenticado y clasificar pestaña, insignias y tonos
  de dominio.
- Siguiente paso exacto: consultar el censo UIX vigente y el plan global; elegir
  el módulo/vista externa de mayor deuda estricta cuyo contrato y callers puedan
  caracterizarse, evitando repetir barridos sobre los archivos ya normalizados.
  Excluir `modules_lab/` y `docker/`.

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php proveedores`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.
