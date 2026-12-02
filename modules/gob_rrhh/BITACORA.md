# Bitácora · gob_rrhh

## Relevo 2026-09-23 — normalización estricta de primitivas

- Hecho: 18 campos y 9 botones migrados a las primitivas oficiales, incluida
  la guía contextual dinámica. Se preservaron bindings, acciones, datos de
  formularios y carga nativa de ficheros. Auditoría: 423 → 270, con cero
  campos y botones; baseline intacto. Lint PHP, contrato focal y guardas de
  UI/JavaScript pasan.
- Pendiente: 4 insignias y 266 detecciones de paleta; separar semántica de
  dominio/configuración de piel estructural. Smoke visual autenticado pendiente.
- Siguiente paso exacto: refrescar auditoría global de módulos externos y
  elegir el mayor backlog real de campos/botones; revisar documentación,
  contratos, mounts y callers antes de editar.

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php gob_rrhh`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.
