# Bitácora · inventario

## Relevo 2026-09-25 — escáner UIX y permisos

- Hecho: `views/escanear.php` adopta primitivas del core, modal CorePines y eventos locales; `.ver` mantiene consulta sin publicar mutaciones, `.editar` habilita escritura. Se preservan handlers, rutas y payloads; `tests/inventario_escanear_contract_test.php` fija ese contrato. Auditor focal: 62 hallazgos estrictos → 0; total del módulo 163, baseline intacta.
- Siguiente paso exacto: ejecutar el smoke autenticado con grupos `.ver` y `.editar` para confirmar consulta, cámara, movimiento, deshacer y alta rápida; después continuar el ranking UIX en otro módulo limpio sin tocar `modules_lab/` ni `docker/`.

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php inventario`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.
