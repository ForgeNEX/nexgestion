# Librerías UI Core (Tagify, Editor.js, FullCalendar)

Fecha: 2026-05-23

## Objetivo
Definir el estándar global para reutilizar en todo el CRM core:
- `Tagify` para selección/búsqueda moderna de entidades.
- `Editor.js` para texto enriquecido estructurado.
- `FullCalendar` como único motor de calendario.

Regla: sin CDN. Todo cargado desde assets locales del proyecto.

## Alcance
Este contrato aplica a vistas core (`views/*.php`) y scripts globales (`assets/js/*`).
Los módulos externos deben consumir estos wrappers/patrones del core, no reinventar implementación.

## 1) Tagify (selección moderna)

### Wrapper oficial
- `window.CoreTagify`
- Inicialización base: `window.CoreTagify.initInput(inputEl, options)`

### Patrón recomendado
1. Mantener un `<select>` real (source of truth) para submit backend.
2. Ocultar ese `<select>` y mostrar un `<input>` para Tagify.
3. Sincronizar en ambos sentidos:
   - `select -> tagify` al cargar/editar.
   - `tagify -> select` en `change`.

### Modos
- Selección única: `maxTags: 1` + `enforceWhitelist = true`.
- Selección múltiple: `maxTags` alto + `enforceWhitelist = true`.

### Reglas de datos
- Cada opción debe mapear a objeto `{ value: "Label visible", id: "123" }`.
- El `id` es la clave para persistir; `value` solo presentación.

## 2) Editor.js (texto enriquecido)

### Wrapper oficial
- `window.CoreRichEditor`
- `createEditor({ holder, initialHtml, initialJson, autofocus, onChange })`
- `syncHidden(editor, hiddenHtmlInput, hiddenJsonInput)`
- `safeParse(json)` y `htmlToBlocks(html)` para compatibilidad.

### Patrón recomendado
1. Render editor en holder dedicado.
2. Mantener dos hidden inputs:
   - `description` (texto/html simplificado para compatibilidad legacy).
   - `description_json` (payload estructurado Editor.js).
3. Antes de submit: `await CoreRichEditor.syncHidden(...)`.
4. En edición:
   - Si hay `description_json` válido, hidratar desde JSON.
   - Si no, fallback desde `description` plano.

### Regla operativa clave
Evitar mutaciones agresivas de bloques (`clear/remove`) en secuencias repetidas.
Cuando haya cambios de contexto fuertes (nuevo/editar distinto), recrear instancia de editor de forma limpia (`destroy` + create).

## 3) FullCalendar (único calendario)

### Decisión de arquitectura
- El CRM usa solo `views/calendario_fullcalendar.php`.
- `views/calendario.php` legacy eliminado.
- `router.php?view=calendario` enruta al FullCalendar.

### Eventos y navegación
- Feed canónico: `router.php?view=calendario&action=feed`.
- Eventos con `href` tipo `preview_*` se muestran en modal flotante preview.
- Eventos editables de `core_calendar` abren formulario modal de edición.

### Regla UX
No enviar parciales `preview_*` a `#main-content` (rompe layout).
Siempre abrirlos en modal de vista previa.

## 4) Estándar de modales flotantes

Para cualquier modal nuevo:
1. Usar `z-[80]` (estándar validado contra topbar/sidebar).
2. Al abrir: `document.body.classList.add('crm-overlay-active')`.
3. Al cerrar: `document.body.classList.remove('crm-overlay-active')`.
4. Recomendado con Alpine: `x-teleport="body"` para evitar conflictos HTMX/contenedores.

## 5) Assets locales y carga

### Principio
No cargar librerías desde CDN. Usar rutas locales de `assets/`.

### Carga segura
- Cargar scripts una sola vez (patrón `loadScriptOnce`).
- Marcar scripts con dataset (`data-*`) para evitar duplicados.

## 6) Checklist de integración en un módulo core

1. Confirmar permisos y acciones backend del módulo.
2. Sustituir select/input legacy por patrón Tagify+hidden/select.
3. Sustituir textarea legacy por Editor.js + hidden html/json.
4. Si aplica agenda/fechas globales, integrar en FullCalendar.
5. Verificar modales con estándar `z-[80]` + `crm-overlay-active`.
6. Validar:
   - crear,
   - editar,
   - previsualizar,
   - submit en móvil y desktop,
   - navegación HTMX sin romper overlay.

## 7) Troubleshooting rápido

- Error `Tool paragraph is not found`:
  revisar carga de `EditorJS` y tools; usar fallback safe del wrapper.

- Error `editor.save is not a function`:
  la instancia no está lista o fue reemplazada; revalidar ciclo `create/destroy`.

- Campo Tagify guarda IDs erróneos:
  revisar mapeo `{ value, id }` y sincronización `change -> select`.

- Modal queda detrás del header:
  verificar `z-[80]` y clase `crm-overlay-active` en `body`.

