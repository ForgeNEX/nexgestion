# Bitácora · Recursos Humanos

## Relevo 2026-09-25 — ausencias UIX

`views/ausencias.php` migra campos a CoreField por tipo, selects a CoreSelect
(incluido `x-init` para el select clonado dentro del template Alpine), acciones
a CoreButton, navegación a CoreSelectable y estados de ausencia/tipo a badges
semánticos. El justificante usa CoreFilePond con los MIME derivados de los
formatos que `ausencia_save.php` ya acepta; conserva input `justificante`,
multipart, carga diferida y el límite backend real de 10 MB. No cambian rutas,
permisos, names, filtros GET, payloads ni respuesta HTMX.

`tests/recursos_humanos_ausencias_ui_contract_test.php`, lint PHP, guard JS/
Alpine y diff-check pasan. La vista queda en 0 hallazgos estrictos; el módulo
baja de 638 a 550 sin rebaseline. Deuda aún abierta en esta vista: 103 tonos
Tailwind y overlays locales no migrados a CorePines. No se infiere permiso de
mutación a partir del permiso de lectura.

Siguiente paso exacto: tomar una medición global con
`php scripts/audit_module_ui_primitives.php --limit=0`, comprobar cambios
concurrentes y elegir otra superficie por evidencia. Excluir `modules_lab/` y
`docker/`; no rebaselinear.

## Relevo 2026-09-25 — ajustes RRHH

- `views/ajustes.php` mantiene lectura para `.ver`; altas, edición local y borrados se muestran solo a `rrhh_ajustes.gestionar`, igual que las cinco actions/guards. CoreForm, CoreSelect (Pines para responsables), CoreDatepicker, CoreButton, CoreSelectable, badges y Theme V2 adoptados.
- Prueba focal SQLite renderiza departamentos, festivos y general con ambos permisos y protege names, acciones, POST y HTMX. PHP lint, CoreForm guard, pruebas de detalle/evaluaciones pasan; la vista queda con cero hallazgos UIX estrictos. Paquete 712 → 638, sin rebaseline.
- Hallazgo separado pendiente: `rrhh_empleado_form` soporta crear/editar, pero la action única declara `.crear` aunque el guard admite ambos; el router solo comprueba el permiso declarado. Es el mismo límite de permiso único observado en `gob_finanzas`; no se cambió esa ruta.
- Siguiente paso exacto: reauditar ranking global y elegir otro paquete/superficie limpia, sin tocar rutas con cambios concurrentes. Mantener `modules_lab/` y `docker/` fuera de alcance. La ampliación global para acciones con permisos alternativos queda por decidir.

## Relevo 2026-09-23 — normalización UIX

- Cerrado el corte de `views/empleado_detalle.php`: controles migrados a
  primitivas del core, pestañas con estado `aria-current`, enums con CoreSelect,
  cargas con CoreFilePond, feedback/indicadores semánticos y colores de tema.
- El formulario de ausencia solo ofrece PDF/JPG/PNG porque son los tipos que
  valida la acción real; no se alteraron rutas, permisos ni nombres de campos.
- Pasan PHP lint y `php tests/recursos_humanos_empleado_detalle_ui_contract_test.php`;
  `empleado_detalle.php` queda en 0 hallazgos. El auditor estricto del módulo
  sigue saliendo con error por 808 desvíos en las demás superficies.
- README, changelog y esta bitácora ya describen RR. HH.; el contenido anterior
  era texto de plantilla ajeno al módulo.

Siguiente paso exacto: volver a ejecutar
`php scripts/audit_module_ui_primitives.php recursos_humanos`, clasificar los
hallazgos estrictos de `views/evaluaciones.php` y revisar el contrato de sus
acciones antes de migrar sus campos, botones, estados y paleta. Preservar
rutas, permisos, valores y payloads; no regrabar la línea base. Mantener fuera
de alcance `modules_lab/` y `docker/`.

## Relevo 2026-09-24 — evaluaciones

- `views/evaluaciones.php` adopta CoreField/CoreSelect/CoreButton; los
  selectores que Alpine genera con `x-if`/`x-for` inicializan CoreSelect
  explícitamente. Puntuaciones y objetivos mantienen umbrales/estados de negocio
  con acentos semánticos Theme V2.
- Se preservan filtros, rutas, permisos, nombres/payloads y respuesta HTMX.
  Pasa el render SQLite contractual; la vista no registra hallazgos estrictos
  de campo, botón ni insignia. El censo global del módulo queda en 712, sin
  rebaseline.

Siguiente paso exacto del barrido global: inspeccionar el ranking y los diffs
concurrentes de `modules/google_bussines` (777 hallazgos; el módulo encabeza el
censo actual), y elegir una vista no bloqueada para el siguiente corte. No
pisar archivos modificados por otros trabajos; mantener `modules_lab/` y
`docker/` fuera de alcance.
