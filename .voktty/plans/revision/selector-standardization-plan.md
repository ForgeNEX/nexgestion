# Estandarización de selectores CoreSelect native/PineUI

## Objetivo

Completar la retirada de Virtual Select y mantener un único contrato `CoreSelect`:
`<select>` nativo como fuente de verdad para enums y catálogos cortos, y el
motor PineUI buscable sobre el mismo nodo para clientes, leads y catálogos
extensos. Las selecciones multi-valor con chips usan `CoreTagify` o combobox
remoto.

## Decisión

- **Reutilizar:** `<select>` nativo como fuente de verdad, `FormData`, validación, reset y eventos del navegador.
- **Componer:** `CoreSelect` con `data-core-select-engine="pines"` para búsquedas locales grandes; `CoreTagify` o combobox remoto para multi-valor/chips.
- **Centralizar:** el componente PineUI vive en `CoreSelect` y se expone también como `CorePines.mountSelect(root)`; no se crea un segundo selector de dominio.
- **Retirar:** loader, vendor, CSS y llamadas raw de Virtual Select.

## Alcance y exclusiones

- Alcance: `views/`, después módulos externos por familias, y finalmente el runtime/loader del selector.
- Se preservan nombres, valores, `FormData`, reset, HTMX, permisos, rutas y targets.
- Quedan fuera en esta iniciativa: rutas backend, API, base de datos, permisos y migraciones funcionales.
- No se modifica un formulario de escritura hasta caracterizar sus dependencias y su prueba focal.

## Tareas

- [x] Inventariar selectores: 611 `data-core-select`, 411 consumidores del runtime legacy, 200 nativos y 1.406 selects plain detectados por el auditor.
- [x] Implementar `CoreSelect` native/PineUI con aliases `mountAll`/`refresh`, FormData, reset, dependencias y swaps HTMX.
- [x] Migrar los pilotos de Auditoría, Papelera, Temas/Theme Studio, Agentes y Triggers sin tocar sus acciones, rutas ni targets.
- [x] Migrar presupuestos: cliente y prospecto usan PineUI buscable con el mismo `client_id`/`prospect_id` enviado por el formulario.
- [x] Clasificar módulos externos: controles cortos permanecen native; búsquedas declaradas u opciones extensas activan PineUI; multi-valor con chips conserva CoreTagify/combobox.
- [x] Retirar loader, vendor, CSS, listeners y llamadas raw de Virtual Select.
- [x] Cerrar la regresión automatizada: PHP lint, contratos SPA, pruebas CoreSelect/PineUI, Graphify, referencias y `git diff --check`.
- [x] Ejecutar segundo barrido: retirar APIs inyectadas sobre el nodo, normalizar atributos heredados y añadir guardrail estático contra reintroducciones.
- [x] Preservar búsqueda multi-valor local en Gerencias y Tickets mediante PineUI explícito y semántica `aria-multiselectable`.
- [ ] Smoke visual autenticado escritorio/móvil; queda como validación manual posterior porque esta shell no dispone de navegador Chromium.

## Verificación de cada lote

- PHP lint y contrato estático del formulario afectado.
- Prueba focal del flujo real, sin mutar datos cuando el lote sea de lectura.
- `git diff --check`, consistencia de rutas/referencias y Graphify actualizado tras cambios de código.

## Estado y siguiente paso

La migración está implementada: no quedan referencias de producción, APIs
inyectadas ni atributos heredados de Virtual Select; el vendor y su entrada de
loader están retirados. Los selectores antiguos se resuelven como native o
PineUI según el catálogo, y los multi-valor buscables de Gerencias y Tickets
usan PineUI explícito. El guardrail `tests/core_select_legacy_guard_test.php`
impide reintroducir el contrato retirado. Sólo queda el smoke visual manual
cuando haya navegador disponible.
