# Changelog — email_studio

## Sin cambio de versión — 2026-09-25 · guardado de plantilla UIX

- El botón Guardar/Actualizar adopta `ui_button_classes('primary', 'sm')`; conserva el handler, el texto dinámico y la deshabilitación por nombre vacío/envío activo.
- `tools/save_button_uix_runtime_test.js` monta el modal y factory Alpine reales y comprueba clase CoreButton, estados disabled y la invocación.
- El audit focal baja de 142 a 141 (strict 82 → 81), sin rebaseline ni cambios de action/payload.

## Sin cambio de versión — 2026-09-25 · filtros de la galería UIX

- Los seis filtros de categoría, modo y orden adoptan CoreSelectable `chip` con `aria-current` como estado de la ubicación filtrada.
- `tools/template_filters_uix_render_test.js` renderiza el fragmento real y protege URLs fallback, parámetros HTMX, query de búsqueda y `#main-content`.
- El audit focal baja de 148 a 142 (strict 88 → 82), sin rebaseline ni cambios de rutas/filtros.

## Sin cambio de versión — 2026-09-25 · modos de viewport UIX

- Escritorio/Tablet/Móvil consumen CoreButton secundario compacto + CoreSelectable `toggle` con `aria-pressed`. Se conserva `viewMode` y la expresión inline que fija ancho máximo/ancho del preview.
- `tools/preview_modes_uix_runtime_test.js` comprueba los tres estados exclusivos y las dimensiones del contenedor/iframe.
- El audit focal baja de 151 a 148 (strict 91 → 88), sin rebaseline.

## Sin cambio de versión — 2026-09-25 · tabs internos del editor UIX

- Selección, Diseño, Bloques y Texto adoptan CorePines Tabs + CoreSelectable `tab`; `editorTab` conserva su estado Alpine y los paneles mantienen montaje interno condicional. Un `x-effect` sincroniza también la activación programática originada por la selección del preview.
- `tools/editor_tabs_uix_runtime_test.js` verifica click, navegación por flechas, paneles y cambio programático; la regresión compartida `tests/core_pines_tabs_runtime_test.js` pasa.
- El audit focal baja de 155 a 151 (strict 95 → 91), sin rebaseline.

## Sin cambio de versión — 2026-09-25 · fondo de sección UIX

- El selector Color/Imagen consume CoreSelectable sobre radios nativos agrupados, accesibles por teclado y con estado `data-selected`; color, URL, posición, tamaño y repetición adoptan CoreField. Posición y tamaño declaran CoreSelect con motor nativo.
- `tools/section_background_uix_runtime_test.js` verifica el montaje nativo, los estados Alpine y los estilos aplicados al preview. El upload local/base64 y los sliders de padding permanecen intactos.
- El audit focal baja de 160 a 155 (strict 100 → 95), sin rebaseline.

## Sin cambio de versión — 2026-09-25 · controles de imagen del editor UIX

- URL clicable y texto alternativo adoptan CoreField; upload oculto, aceptación `image/*`, reemplazo base64 y sliders permanecen igual.
- `tools/image_controls_uix_runtime_test.js` verifica el preview real, URL/alt, conversión a data URL con ancho máximo 1200 y sincronización; el input no usa FilePond porque no sube archivos a Medios.
- El audit focal baja de 162 a 160 (strict 102 → 100), sin rebaseline.

## Sin cambio de versión — 2026-09-25 · controles CTA del editor UIX

- Los campos de texto, URL y colores de fondo/texto de la rama CTA consumen CoreField; se preserva `type="text"` en URL y ambos controles `range` con límites actuales.
- `tools/cta_controls_uix_runtime_test.js` verifica bindings Alpine, handlers y aplicación de valores; audit focal 166 → 162 (strict 106 → 102), sin rebaseline.

## Sin cambio de versión — 2026-09-25 · controles de selección del editor UIX

- La selección de texto del editor adopta CoreField textarea/select/color/text; alineación y negrita adoptan CoreButton + CoreSelectable toggle con estado `aria-pressed`.
- Se conservan los bindings y handlers Alpine (`sel.*`, apply/rewrite); el runtime real confirma cambio de alineación exclusivo, color/fuente, negrita y entrada de texto. El textarea usa la geometría CoreField y permite resize vertical.
- El audit focal baja de 173 a 166 desviaciones (strict 113 → 106), sin rebaseline. CTA, imagen, sección, sliders range, tabs, rutas y payload permanecen fuera de este corte.

## Sin cambio de versión — 2026-09-25 · campos de marca y paleta UIX

- El nombre de marca, selector de color, código HEX y nombre de color usan CoreField con variante/tamaño adecuados; HEX mantiene ancho `w-24` y familia monoespaciada por los ejes de la primitiva.
- Se mantienen `brand.name`, `brand.colors`, `validateHex()`, claves `brand_name`/`colors` y el permiso de `generate`; prueba runtime real de Alpine/FormData incluida.
- El audit focal baja de 177 a 173 desviaciones (strict 117 → 113), sin rebaseline. Action, rutas y comportamiento de generación no cambian.

## Sin cambio de versión — 2026-09-25 · selector de modo UIX

- Los botones Marca/URL/Imagen usan `ui_button_classes()` y `ui_selectable_classes('toggle')`; `aria-pressed` expresa el modo mediante Alpine sin una paleta local condicional.
- Se conservan `switchMode()`, el bloqueo del editor y la visibilidad por etapa; el grupo tiene nombre accesible y botones `type="button"`.
- `tools/mode_selector_uix_runtime_test.js` ejercita el fragmento y el factory Alpine reales. El audit de `email_studio` baja de 180 a 177 hallazgos, sin rebaseline; quedan otras desviaciones fuera de este corte.




## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 72 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **95** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 32 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **132** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.
- **Sin `window.confirm()`:** las confirmaciones pasan por `nxConfirm()` (modal `role="alertdialog"` con promesa, foco atrapado, Escape cancela) en `views/panel.php`. Los manejadores delegados usan el patrón «confirmar y reproducir el clic» (`dataset.nxConfirmed`) para no reescribir su lógica.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- **Manifiesto: declara `depends_on` y `consumes`** (`crm_core.clients`, `crm_core.mail_runtime`, `crm_core.ai.context`), como exige CORE_CAPABILITIES.md. Sin cambio de versión.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## 1.1.1 — 2026-07-17

### Corregido — "siempre genera el mismo texto"
- **Bug raíz encontrado**: el titular más grande y visible del email (el `<h2>` hero)
  se calculaba a partir de la primera frase del texto YA transformado por el motor
  de neuromarketing — y esa primera frase era el "hook" de apertura, una frase
  **fija por tono** (sin variación). Resultado: con el mismo tono, el titular
  principal del email era literalmente idéntico sin importar lo que escribieras.
  Ahora el hero title se deriva de la primera frase del **mensaje real del
  usuario**; el hook sigue existiendo pero como frase de apertura dentro del
  cuerpo, no como titular.
- Los hooks y cierres del motor de neuromarketing eran una única frase fija por
  tono; ahora cada tono tiene 3–4 variantes elegidas al azar, con el nombre de
  marca interpolado (`{brand}`) para más variedad.
- El CTA sugerido usaba siempre la primera opción de su lista cuando el usuario
  no indicaba una; ahora se elige al azar entre las opciones del tono.
- **"Reescribir con IA"** (tanto en la selección del editor como en la pestaña
  Texto) devolvía el texto **sin cambios** cuando el motor de IA no está
  disponible (p. ej. sin saldo), dando la sensación de que el botón no hacía
  nada. Ahora hay un motor local de reescritura que interpreta la instrucción
  (más corto, urgente, formal, cercano, persuasivo, más largo) y transforma el
  texto de verdad; si se usó el motor local en vez de la IA, se muestra un aviso
  discreto.

### Corregido — botones que fallaban en silencio
- `update_template` existía en el manifest pero **nunca se llamaba** desde el
  frontend: editar una plantilla guardada y pulsar "Guardar plantilla" creaba
  siempre una copia nueva en vez de actualizar la existente. Ahora, al editar
  una plantilla cargada, el botón pasa a "Actualizar" y sobrescribe esa misma
  fila (con opción explícita "Guardar como plantilla nueva" si se quiere
  duplicar). `update_template.php` amplía sus campos actualizables (nombre,
  categoría, marca, asunto, colores) además del HTML.
- `saveTemplate()`, `rewriteSelection()` y `rewriteText()` ignoraban los errores
  del servidor y los fallos de red (`catch(e) {}` vacío) sin avisar al usuario;
  ahora muestran el motivo del fallo en el propio formulario/modal.

### Corregido — tarjetas de formato apretadas
- Las tarjetas de "Formato y estructura" usaban un *named group* de Tailwind
  (`group/fmt`) que no existe en ningún otro módulo del proyecto — como el CSS
  de producción se precompila a partir de clases ya usadas en el código, esa
  variante nunca se generaba y el botón de borrar formato quedaba roto. Se
  sustituyó por el patrón `group` + `opacity-0 group-hover:opacity-100` que sí
  usa el resto del proyecto. Además se quitó la 4ª columna (`xl:grid-cols-4`,
  basada en el ancho de *viewport*) que apretaba las tarjetas dentro de un panel
  con barra lateral, y se aumentó el espaciado (`gap-2.5`→`gap-4`, `p-2.5`→`p-3`).

## 1.1.0 — 2026-07-17

### Añadido
- **Selector visual de formatos**: cada formato se muestra como un mockup a escala
  (el email dentro de la pantalla del lector) con descripción en lenguaje llano —
  ya no hace falta entender medidas en píxeles.
- **Formatos nuevos**: `slim_520` (esbelto) y `wide_720` (amplio).
- **Formatos personalizados**: la tabla `es_custom_formats` (existía sin UI) ahora es
  funcional — creador inline con slider de anchura y vista previa en vivo, acciones
  `save_custom_format` / `delete_custom_format`.
- **Layouts nuevos**: `minimal_clean` (minimalista moderno, CTA píldora) y
  `dark_elegant` (oscuro premium con footer/lienzo oscuros coherentes).
- **Selector visual de estructura**: cada layout con esquema en miniatura.
- Sección «Formato y estructura» **compartida por los 3 modos** (Marca / URL / Imagen);
  los modos URL e Imagen ahora también respetan formato y layout elegidos.
- Preheader oculto en el HTML generado (texto junto al asunto en la bandeja).
- Footer moderno con enlaces sociales.

### Corregido
- `card_grid` no tenía rama en el builder PHP: se generaba como layout por defecto sin
  tarjetas. Ahora genera un grid real 2×2 con párrafos e imágenes.
- El guard común (`_guard.php`) rompía TODAS las acciones en el preview standalone
  (exigía `db.php`/`auth.php` del core inexistentes); ahora degrada a modo preview
  cuando no hay core en `basePath` (en producción no cambia nada).
- Widget del dashboard: la consulta «últimos 30 días» usaba `DATE_SUB(NOW(), ...)`
  (solo MySQL) y devolvía 0 en SQLite; la fecha se calcula ahora en PHP.
- Anchos de la vista previa tablet/móvil del editor: usaban clases Tailwind
  arbitrarias (`w-[768px]`) ausentes del CSS compilado de producción → estilo inline.
- La clase responsive `hero-title` del CSS embebido nunca se aplicaba a los `<h2>`.
- Typo «Llámada a la acción» en el bloque CTA insertable.
- «Regenerar con IA» ahora también incorpora instrucciones en modo Imagen.

## 1.0.2 — jun/jul 2026
- Selección por clic dentro del iframe de preview, edición contenteditable directa,
  adaptación de estilo desde logo/firma, `hx-history="false"` por cuota de localStorage.

## 1.0.0 — jun 2026
- Versión inicial: generación por Marca/URL/Imagen, motor de neuromarketing PHP,
  editor 3 columnas, galería de plantillas.
