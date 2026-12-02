# Changelog · Recursos Humanos

## Sin cambio de versión — 2026-09-25 · ausencias UIX

- `views/ausencias.php` adopta CoreField/CoreSelect/CoreButton/CoreSelectable,
  badges semánticos y CoreFilePond; el select que Alpine clona para exportar
  monta CoreSelect explícitamente.
- `tests/recursos_humanos_ausencias_ui_contract_test.php` renderiza SQLite y
  protege payloads de guardar/revisar, actions/guards del manifest, filtros,
  exportación, formatos/límite del justificante y HTMX.
- La vista queda en cero hallazgos estrictos; el módulo baja de 638 a 550 sin
  rebaseline. Persisten 103 hallazgos de paleta y overlays legacy en esta vista.

## Sin cambio de versión — 2026-09-25 · ajustes RRHH UIX

- `views/ajustes.php` conserva lectura para `rrhh_ajustes.ver` y limita los cinco formularios/acciones a `rrhh_ajustes.gestionar`, que coincide con manifest y guards.
- Adopta CoreForm con labels asociados, CoreSelect nativo/Pines según catálogo, CoreDatepicker, CoreButton, CoreSelectable, badges y Theme V2; rutas, names, métodos POST, payloads y destinos HTMX se preservan.
- `tests/recursos_humanos_ajustes_ui_contract_test.php` renderiza los tres tabs en SQLite aislado con perfiles `.ver` y `.gestionar`. Lint, CoreForm guard, pruebas de regresión de detalle/evaluaciones y auditor focal pasan; la vista queda en cero hallazgos y el paquete baja de 712 a 638 sin rebaseline.

## Sin cambio de versión — 2026-09-23

- Se corrigieron README, changelog y bitácora: contenían instrucciones e
  historial copiados de `modulo-prueba` que no describían este módulo.
- `views/empleado_detalle.php` adoptó primitivas oficiales del core para
  botones, campos, etiquetas, navegación seleccionada, tonos e indicadores;
  los inputs enum usan CoreSelect y las cargas multipart usan CoreFilePond.
- El selector de justificante quedó limitado a PDF/JPG/PNG, formatos admitidos
  por `actions/ausencia_save.php`; las rutas, permisos, campos y payloads no se
  cambiaron.
- Añadida una prueba de render SQLite para las siete pestañas, incluyendo
  contratos de navegación, carga y acciones.

La normalización del módulo sigue en curso: las otras vistas y montajes
conservan deuda, por lo que la auditoría estricta de todo el módulo aún sale
con error. Esta vista focal queda en 0 hallazgos; no se actualizó la línea base.

## Sin cambio de versión — 2026-09-24

- `views/evaluaciones.php` adopta CoreField/CoreSelect/CoreButton y Theme V2
  para puntuaciones y estados de objetivos. Los selects Alpine dinámicos se
  montan mediante `CoreSelect.mount()`; no cambian acciones, permisos, filtros,
  nombres de campos, payloads ni targets HTMX.
- Añadida prueba contractual SQLite para el render y los estados extremos de la
  puntuación/objetivos. La vista queda sin hallazgos estrictos de campo, botón
  e insignia. Auditoría global de RR. HH.: 712; sin rebaseline.
