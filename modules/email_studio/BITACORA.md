# Bitácora · email_studio

## Continuidad 2026-09-25 — botón guardar plantilla

- Guardar/Actualizar consume CoreButton primario compacto; permanecen el nombre requerido, el guard contra doble envío, los textos dinámicos y `saveTemplate()`.
- `tools/save_button_uix_runtime_test.js` verifica el modal/factory reales, estado disabled y llamada del handler. El audit focal baja 142 → 141 (strict 82 → 81), sin rebaseline ni cambios de payload.

Siguiente paso exacto: ejecutar auditoría global (`php scripts/audit_module_ui_primitives.php --limit=0`), contrastar el ranking con README/CHANGELOG, manifest, callers, permisos y paths git; seleccionar el siguiente módulo externo limpio con deuda UIX alta. Excluir `modules_lab/` y `docker/`, preservar cambios concurrentes y no rebaselinear.

## Continuidad 2026-09-25 — filtros de la galería

- Los seis filtros de categoría, modo y orden usan CoreSelectable `chip` y `aria-current`; se conserva geometría, fallback GET existente, URLs HTMX, filtros cruzados y target `#main-content`.
- `tools/template_filters_uix_render_test.js` renderiza el fragmento real y protege las URLs/queries para búsqueda, categoría, modo y orden.
- PHP lint, render contractual, guard de fragmentos y audit focal pasan; total 148 → 142, strict 88 → 82, sin rebaseline.

## Continuidad 2026-09-25 — modos de viewport

- Escritorio/Tablet/Móvil consumen CoreButton secundario compacto + CoreSelectable `toggle`, con `aria-pressed`; se conserva el estado `viewMode` y el cálculo inline de ancho máximo del preview.
- `tools/preview_modes_uix_runtime_test.js` verifica exclusividad y anchuras desktop/tablet/móvil sobre el contenedor real del iframe.
- PHP lint, runtimes del panel, guard de fragmentos y auditoría focal pasan; Email Studio baja de 151 a 148, strict 91 a 88, sin rebaseline.

## Continuidad 2026-09-25 — tabs internos del editor

- Selección, Diseño, Bloques y Texto consumen CorePines Tabs + CoreSelectable `tab`. La raíz contiene tanto la navegación como paneles persistentes, mientras cada contenido mantiene su `x-if`; `x-effect` delega la sincronización a `CorePines.activateTab()` incluso cuando `selectEl()` cambia `editorTab`.
- `tools/editor_tabs_uix_runtime_test.js` verifica click, estado inicial Diseño, foco por flechas, paneles y cambio programático. También pasa `tests/core_pines_tabs_runtime_test.js`.
- PHP lint, runtime, guard global de fragmentos y auditoría focal pasan; el módulo baja de 155 a 151 y el strict de 95 a 91, sin rebaseline. Se conservan los cuatro destinos y las operaciones Alpine.

## Continuidad 2026-09-25 — fondo de sección del editor

- El selector Color/Imagen usa CoreSelectable `toggle` sobre radios nativos accesibles por teclado; color, URL, posición, tamaño y repetición consumen CoreField, y los dos selects de catálogo corto montan CoreSelect nativo.
- `tools/section_background_uix_runtime_test.js` comprueba estado Alpine, montaje CoreSelect y estilos de fondo sobre la fila del preview. La carga local que incrusta base64 y los sliders de padding se mantienen.
- PHP lint, runtimes del panel, guard global de fragmentos y auditor focal pasan; el total del módulo baja de 160 a 155 y el strict de 100 a 95, sin rebaseline. No cambian rutas, permisos, acciones ni payloads; smoke visual autenticado pendiente.

## Continuidad 2026-09-25 — CoreSelectable en modos de creación

- `views/panel.php` ahora usa CoreButton/CoreSelectable para Marca, URL e Imagen; el estado expone `aria-pressed` y Alpine enlaza exactamente un modo activo. No cambian generación, permisos, manifest, acciones ni payloads.
- `tools/mode_selector_uix_runtime_test.js`, PHP/JS lint y el audit focal pasan. `email_studio` baja de 180 a 177 hallazgos (120 a 117 strict), sin rebaseline. El panel conserva 11 hallazgos de estado seleccionado en otras zonas.
- Las guardas globales `php tests/ui_selected_handwritten_guard_test.php` y `node tests/ui_selected_render_test.js` fallan en superficies ajenas a `email_studio`: la primera encuentra ternarios en `src/Fichador/views/{admin,panel}.php`, hoy untracked; la segunda no encuentra la barra fiscal que espera. No se modificaron esos paths.

## Continuidad 2026-09-25 — CoreField en marca y paleta

- `views/panel.php`: nombre de marca, selector nativo, HEX y nombre de color consumen CoreField. Se conservan Alpine `brand.name`/`brand.colors`, `validateHex()`, el ancho `w-24` y familia mono del HEX.
- `tools/brand_fields_uix_runtime_test.js` usa el factory real de Alpine y `buildFormData()`: verifica los bindings y las claves de payload `brand_name`/`colors`. El action conserva saneamiento y persistencia existentes.
- PHP/JS lint, prueba runtime y audit focal pasan. El módulo baja de 177 a 173 hallazgos (strict 117 → 113), sin rebaseline. No se modificaron rutas, actions ni permisos. Smoke autenticado/visual sigue pendiente.

## Continuidad 2026-09-25 — controles de selección del editor

- La rama de selección de texto adopta CoreField para textarea, fuente, color e instrucción IA, y CoreButton/CoreSelectable toggle para alineación y negrita. Se mantienen los campos `sel.*` y sus handlers Alpine.
- `tools/selection_controls_uix_runtime_test.js` monta el fragmento y factory reales: verifica los bindings y cambios de estilo/estado. Se acepta el resize vertical del textarea que forma parte de CoreField.
- Pasa PHP/JS lint, runtime y guard global de fragmentos JS/Alpine. Audit focal 173 → 166 (strict 113 → 106), sin rebaseline. CTA, imagen, sección, sliders y tabs quedan pendientes; smoke visual autenticado sigue pendiente.

## Continuidad 2026-09-25 — rama CTA del editor

- Texto, URL y colores de fondo/texto de CTA usan CoreField con labels asociados; se conserva `type="text"` en la URL, los bindings y handlers (`sel.text`, `sel.href`, `applySelText()`, `applySelHref()`, `applySelStyle()`). Los dos rangos y sus límites no cambian.
- `tools/cta_controls_uix_runtime_test.js` monta el fragmento/factory Alpine reales y verifica los cuatro campos y sus eventos. Pasan el runtime focal, lint, guard JS/Alpine y audit; total 166 → 162 (strict 106 → 102), sin rebaseline. Smoke visual pendiente.

## Continuidad 2026-09-25 — rama de imagen del editor

- URL clicable y texto alternativo usan CoreField con labels asociados. El file input oculto mantiene su `accept="image/*"` y handler `replaceSelImage()`; las imágenes se convierten en cliente a base64 para incrustarse en el email, sin persistencia en Medios, por lo que no corresponde FilePond. Sliders y límites se mantienen.
- `tools/image_controls_uix_runtime_test.js` monta el fragmento/factory reales, invoca selección, prueba actualización de URL/alt y el reemplazo base64 a 1200 px con sincronización. Pasan PHP/JS lint, runtimes previos, guard global y audit: 162 → 160 (strict 102 → 100), sin rebaseline. Smoke visual pendiente.

Siguiente paso exacto: revisar el fondo de sección compartido dentro de `views/panel.php`: selector Color/Imagen, radios nativos ocultos, color sólido y campos de fondo; rastrear `applySectionBg*()` y probar estado/preview al normalizar. Dejar intactos radios/rangos/carga mientras no haya reemplazo Core que preserve su contrato. Excluir Labs/Docker y no rebaselinear.

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php email_studio`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.
