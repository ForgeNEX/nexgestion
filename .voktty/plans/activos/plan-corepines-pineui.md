# Evolución de CorePines sobre el catálogo PineUI

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**.
> Evidencia: las tres APIs prometidas existen y estan publicadas en la fachada
> (`assets/js/core-pines.js:236` copyText, :1395 openDropdownMenu, :1188
> openAssignmentPicker, expuestas en :1513-1541); los consumidores Modal estan
> verificados uno a uno; los forks legacy desaparecieron
> (`ticket-detail-tags-popover` y `ticket-tags-popover`: 0 apariciones en `views/`);
> seis pruebas registradas en `composer.json`.
> RECONCILIACION: la tarea 2 (inventario transversal) esta ENTREGADA en otro documento,
> `matriz-adopcion-uix-framework.md`, cerrado el 2026-09-05. El plan no lo refleja.
> FALTA:
> - Los 4 consumidores de `core-pines-tabs` en `modules/`, que son los que mantienen
>   viva la piel heredada del core acotada en `03daa44`:
>   `modules/energia/views/{comercializadoras,comisiones,tarifas}.php` y
>   `modules/taller_reparaciones/views/orden.php`.
> - La tarea "implementar cada primitive con Theme V2" se desplazo a
>   `plan-corepines-modernizacion-primitivas.md`, que sigue sin iniciar.
> SIGUIENTE PASO EXACTO: migrar `modules/energia/views/comercializadoras.php` de
> `core-pines-tabs` a `.ui-selectable--segment` (variante `buttons` -> `segment`,
> segun el mapeo ya decidido en `03daa44`).
> TAMANO: mediano. 4 vistas de modulo mas una reconciliacion documental barata.
<!-- /auditoria-planes -->

Estado: fase 2 — contrato Tooltip normalizado, familia Modal de API/Webhooks, Grupos y los modales principales de Usuarios, Clientes y Prospectos implementados, junto al piloto Agentes IA con Modal, CoreSelect y Tabs; UIX-900 documenta la frontera de overlays avanzados, UIX-R100 publica `CorePines.copyText()` y UIX-R200 publica `CorePines.openDropdownMenu()`; pendiente implementación por familias.

## Objetivo

Conocer todo el catálogo PineUI, expresarlo en el contrato `CorePines` del CRM y después migrar de forma selectiva patrones vanilla a primitives core reutilizables, con criterio visual, accesibilidad, HTMX y compatibilidad modular.

## Decisiones de arquitectura

- `CorePines` es la fachada pública; no se añade una segunda API ni se carga Pines completo.
- Las implementaciones reutilizan wrappers ya existentes (`CoreSelect`, `CoreDatepicker`, `CoreList`, `CoreFilePond`) cuando resuelven mejor el caso.
- Los snippets upstream son referencias de comportamiento, no código de producción: nada de CDN, HTML de demo, datos de ejemplo ni z-index arbitrario.
- Cada primitive nueva necesita un consumidor real, API mínima, mount HTMX-safe, estados accesibles, prueba y registro en el contrato/framework.
- El barrido de vistas será gradual y clasificará cada hallazgo como `migrar`, `componer`, `mantener` o `excepción justificada`.

## Tareas

- [x] Inventariar los 42 elementos oficiales y las 5 plantillas auxiliares del repositorio upstream. → Verificar: `CONTRATO_CORE_PINES.md` y snapshot `58ef28b`.
- [x] Documentar la API actual de `CorePines`, equivalencias core, gaps y reglas de seguridad/HTMX. → Verificar: contrato enlazado desde framework, registro y guía modular.
- [x] Preparar el inventario propuesto del CRM, módulos, Marketing y piloto “vanillizado”. → Verificar: [`inventario-corepines-pineui.md`](inventario-corepines-pineui.md), con archivo, decisión, motivo, riesgo y prioridad.
- [x] Corregir el alias documental de tooltip y añadir regresión para el atributo canónico. → Verificar: consumidores legacy corregidos, `core_pines_modal_contract_test.php` pasa y todas las referencias runtime usan `data-tooltip-content`.
- [x] Diseñar e implementar la primera primitive Modal/foco sobre consumidores técnico y operativo. → Verificar: los cuatro modales de `views/configuracion_api.php`, `views/configuracion_agentes.php#agent-profile-modal` y `#label-modal` usan CorePines portalizado a `document.body`, con foco, Escape, backdrop, scroll, HTMX y regresión contractual.
- [x] Extender Modal CorePines al siguiente consumidor de Configuración, `views/grupos.php#group-modal`. → Verificar: creación, edición y consulta conservan permisos, `action=create/update`, base de permisos y target HTMX.
- [x] Extender Modal CorePines al modal principal de `views/usuarios.php#user-modal`. → Verificar: crear/editar/ver conservan `action=create/update`, CoreSelect de grupo/estado/sexo, validación DNI/NIE, sugerencias de dirección y target HTMX.
- [x] Extender Modal CorePines al modal principal de `views/partials/clientes/lista.php#client-modal`. → Verificar: crear/editar/perfil rápido conservan `action=create/update`, campos personalizados, CoreSelect/CoreDatepicker/CoreMask/CoreTagify, representantes, portal y target HTMX.
- [x] Extender Modal CorePines al modal principal de `views/prospectos.php#prospect-modal`. → Verificar: alta/edición/lectura conservan formulario, fecha interna, seis overlays y acciones de dominio.
- [x] Completar el barrido funcional de identidad y etiquetas en los modales principales de Clientes y Prospectos. → Verificar: selector de documento antes de DNI/NIE, etiqueta/placeholder dinámicos, Nacionalidad sólo para NIE, custom fields recuperados al editar y `label_ids[]` sincronizado mediante CoreTagify.
- [x] Aplicar Tabs CorePines a la navegación local de `views/configuracion_agentes.php`. → Verificar: cinco botones/triggers y paneles declarativos, relación ARIA, teclado y persistencia delegados en `window.CorePines`, con variante visual estándar de Configuración.
- [x] Diseñar la siguiente ola de primitives: dropdown/popover, accordion, command, copy, banner y controles de opción. → Verificar: `CONTRATO_CORE_OVERLAY_MENU.md` publicado; sin duplicar Select, Date Picker o tablas.
- [x] Implementar Copy to Clipboard como utilidad mínima CorePines. → Verificar: `CorePines.copyText()` usa Clipboard API, fallback `textarea`, toast y `Promise<boolean>`; Tickets y Hover Card consumen la primitive; `tests/core_pines_copy_runtime_test.js` pasa.
- [x] Implementar Dropdown Menu anclado como primitive mínima CorePines. → Verificar: `CorePines.openDropdownMenu()` usa el portal compartido de menú, posiciona desde `anchor`, conserva foco/ARIA/teclado, soporta separadores/danger/disabled y `views/tickets_view.php` migra `Más acciones` sin cambiar acciones, rutas, payloads ni fallback; `tests/core_pines_dropdown_runtime_test.js` pasa.
- [x] Reutilizar AssignmentPicker para etiquetas del detalle de Tickets antes de crear Popover genérico. → Verificar: `CorePines.openAssignmentPicker()` admite `closeOnToggle: false` y estado vacío; `views/tickets_view.php` elimina `ticket-detail-tags-popover`, conserva `assign_tag`/`unassign_tag` y `tests/tickets_view_tags_assignment_picker_contract_test.php` pasa.
- [x] Reutilizar AssignmentPicker para etiquetas por fila del listado de Tickets. → Verificar: `views/tickets.php` elimina `ticket-tags-popover`, conserva `assign_tag`/`unassign_tag`, filtros, chips y CRUD del catálogo; `tests/tickets_list_tags_assignment_picker_contract_test.php` pasa.
- [ ] Implementar cada primitive con CSS Theme V2, mount idempotente, HTMX, teclado, `Escape`, móvil y reduced motion según corresponda. → Verificar: contratos JS/CSS y smoke funcional por primitive.
- [ ] Hacer el inventario transversal del CRM y módulos con `rg` + Graphify, empezando por modales, dropdowns, tooltips, tabs, toasts, tablas, selects y datepickers vanilla. → Verificar: matriz con archivo, patrón, consumidor, riesgo y decisión.
- [ ] Migrar por familias y superficies representativas antes de ampliar el alcance: Core CRM, configuración, un módulo integrado y un módulo externo. → Verificar: no quedan forks locales en cada familia migrada y se conservan rutas/permisos.
- [ ] Ejecutar validación transversal y cerrar la documentación de impacto. → Verificar: lint/sintaxis, contratos JS/PHP, accesibilidad focalizada, `git diff --check`, referencias y `graphify update .`.

## Siguiente paso exacto

El smoke autenticado de etiquetas de Tickets en detalle y listado con
AssignmentPicker queda validado por el usuario. Siguiente: caracterizar un
Popover acotado real que no sea asignación; si no hay consumidor limpio, pasar a
CoreStates. No migrar por búsqueda global y conservar permisos, fallback
HTML/HTMX, foco, tema y feedback único.
