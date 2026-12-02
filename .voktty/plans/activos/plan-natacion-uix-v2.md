# Barrido UIX v2 de Escuela Natación

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO en codigo**. Solo queda el smoke autenticado.
> Evidencia: las 11 vistas de menu incluyen `module_hero.php` (excepciones declaradas:
> `cribado_backup.php` y el kiosco publico); barrido de piel completo y medible:
> 0 apariciones de `<dialog`, `class="fixed inset`, `confirm(` y de paletas fisicas
> `(bg|text|border|ring)-(slate|indigo|emerald|amber|red|sky)-` en las 11 vistas;
> `data-ds-*` presente en todas; `views/alumnos.php` y `views/grupos.php` usan
> `core_list_complete.php`; las pruebas focales
> `modules/escuela_natacion/tools/uix_v2_contract_test.php` y `uix_v2_render_test.php`
> asertan exactamente las promesas del plan (hero :30, CoreSelect nativo :37,
> CoreList v2 :43-46, regiones CorePines :51-54, conservacion de FullCalendar/Tabulator
> :57-61, los 4 modales de Pool Tetris :65, kiosco sin identidad :69-70).
> FALTA: solo el smoke visual autenticado de Coordinacion, Alumnos, Agenda, Pool Tetris
> y Cribado, que exige sesion, navegador y arrastrar y soltar real. NO EVALUABLE aqui.
> DEUDA POSTERIOR AL PLAN, no imputable a el: el modulo tiene 0 usos de `ui-btn` y
> `ui-selectable`, las primitivas que el core adopto el 2026-09-07/08. Sus pruebas
> tampoco estan registradas en `composer.json`.
> SIGUIENTE PASO EXACTO: ejecutar el smoke ya redactado al final de
> `modules/escuela_natacion/BITACORA.md` y, si pasa, archivar el plan.
<!-- /auditoria-planes -->

## Objetivo

Actualizar las superficies de `modules/escuela_natacion` para consumir las
primitives UI vigentes del framework, preservando rutas, permisos, datos,
acciones, payloads y semántica HTMX.

## Alcance y límites

- Escritura funcional limitada a `modules/escuela_natacion/views/`,
  `modules/escuela_natacion/public/kiosco.php` y pruebas focales locales.
- Documentación estable y continuidad en `modules/escuela_natacion/README.md`,
  `CHANGELOG.md` y `BITACORA.md`.
- Se reutilizan `module_hero.php`, CoreList/CoreTable, CoreSelect nativo,
  CorePines y atributos semánticos Theme V2.
- Quedan fuera core, router, actions, manifest, esquema, migraciones y
  `views/cribado_backup.php`.
- FullCalendar, Tabulator y los tableros drag-and-drop se mantienen como motores
  especializados; el barrido normaliza su shell, overlays, controles y tema.
- Se preservan nombres de campos, permisos, URLs, filtros, respuestas,
  `HX-Target`, `HX-Retarget`, `HX-Reswap` y `HX-Push-Url`.

## Lotes

- [x] NAT-UIX-100: confirmar alcance, rama dedicada, contratos y superficies.
- [x] NAT-UIX-200: auditar y pilotar Coordinación, Alumnos y Agenda.
- [x] NAT-UIX-300: migrar overlays locales y confirmaciones aplicables a
  CorePines; adoptar CoreSelect nativo sin cambiar formularios.
- [x] NAT-UIX-400: componer CoreList/CoreTable y Theme V2 en las vistas
  tabulares; documentar las excepciones de Tabulator y tableros operativos.
- [x] NAT-UIX-500: extender hero, estados, acentos y montaje HTMX al resto de
  vistas staff y actualizar el kiosco público sin depender del shell.
- [x] NAT-UIX-600: ejecutar pruebas, lint, auditoría UI, `git diff --check`,
  actualizar documentación local y regenerar Graphify.

## Terminado cuando

- Cada vista de menú tiene un único hero compartido o una excepción demostrada.
- No quedan overlays vanilla ni `window.confirm()` sin excepción documentada.
- Todo select aplicable usa CoreSelect nativo y montaje HTMX idempotente.
- Las tablas estándar consumen CoreList/CoreTable; los motores especializados
  conservan su contrato y están integrados con Theme V2.
- Badges, KPI, avisos e indicadores expresan intención semántica y no una
  paleta física propia.
- Las pruebas focales y regresiones relacionadas pasan; cualquier smoke visual
  no ejecutado queda declarado con su siguiente paso exacto.

## Matriz inicial

| Superficies | Listado o motor | Overlay actual | Decisión |
| --- | --- | --- | --- |
| `dashboard`, `alumnos`, `agenda` | tablas, Tabulator y FullCalendar | modales locales, `dialog`, confirmación | piloto contractual completo |
| `grupos`, `sesion`, `credenciales`, `incidencias` | CoreTable/Tabulator | formularios inline | componer hero, tema y controles |
| `pool_tetris`, `cribado` | drag-and-drop especializado | modales locales | mantener motor; migrar overlays y tema |
| `lista_espera`, `finanzas` | tablas operativas | controles inline | adoptar CoreTable/CoreSelect/Theme V2 |
| `public/kiosco.php` | formulario público | sin overlay | actualización responsive y accesible sin wrappers staff |

## Siguiente decisión

Ejecutar el smoke visual autenticado en escritorio y móvil de Coordinación,
Alumnos, Agenda, Pool Tetris y Cribado. Confirmar foco, Escape, backdrop,
CoreSelect, CoreList, drag-and-drop y acciones HTMX antes de archivar el plan.
