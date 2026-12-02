# Bitácora · colaboradores

## Relevo 2026-09-25 — perfil UIX y permisos por capacidad

- Hecho: `views/perfil.php` adopta primitivas CoreForm/CoreSelect/CoreButton,
  tonos CoreBadge, CoreSelectable y Theme V2. `.ver` mantiene lectura sin
  controles submit; `.editar` habilita edición, carga y mutaciones; el engranaje
  usa `col_section_settings.gestionar`, sin herencia entre capacidades. Test
  focal renderiza las ocho pestañas en los tres permisos; rutas, payloads y
  HTMX conservados. Auditor focal: cero hallazgos estrictos ni paleta. Carga
  Medios (foto/contrato) queda como adaptador especializado pendiente de
  revisar frente a CoreFilePond.
- Siguiente paso exacto: inspeccionar permisos, llamadores, superficie
  pública/staff, acciones y contrato de `modules/store_builder/views/catalog.php`
  (módulo limpio con 138 hallazgos estrictos; 99 en esa vista). `gestion_documental`
  tiene 168 estrictos, pero queda diferido por la complejidad de su vista de
  quince áreas.

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso histórico: comprobar a ojo en el CRM real las primitivas migradas y atacar las desviaciones restantes del módulo; la actualización vigente está en el relevo 2026-09-25 de arriba.
