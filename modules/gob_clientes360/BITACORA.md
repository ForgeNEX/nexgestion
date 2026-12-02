# Bitácora · gob_clientes360

## Continuidad 2026-09-25 — filtros e interacción manual

- `views/clientes.php` normaliza `inact` y `obra` como CoreField `choice`, conservando su condición cuando Obras no está activo, bindings Alpine y filtrado HTMX.
- `views/cliente_detalle.php` normaliza el submit Registrar como CoreButton primario; no cambia FormData, handler ni permiso.
- `tools/clientes360_uix_contract_test.js`, PHP lint y audit pasan. Total 87 → 76; estrictos 3 → 0, sin rebaseline.

Siguiente paso exacto: reauditar ranking UIX global y cruzarlo con `git status`; elegir otro módulo limpio de la lista 82, revisar README/CHANGELOG, manifest, callers, permisos y contrato antes de delimitar el próximo corte. No tocar `modules_lab/` ni `docker/`; preservar paths concurrentes, no rebaselinear.

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: abrir `router.php?view=gobcl_clientes` en el CRM real, comprobar que carga (antes respondía 400) y revisar los permisos por grupo de las claves nuevas en Configuración > Módulos.
