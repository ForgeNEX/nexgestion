# Email Studio — Módulo NEXGESTION

Generador visual de plantillas de email HTML con IA y neuromarketing integrado.

## Instalación

1. Activar en **Configuración → Módulos → Email Studio**
2. El SQL se ejecuta automáticamente (tablas `es_templates` y `es_custom_formats`)
3. El módulo aparece en el sidebar con el icono ✉️

## Permisos por grupo

| Permiso | Descripción |
|---|---|
| `email_studio_panel.ver` | Ver el panel y plantillas propias |
| `email_studio_panel.crear` | Crear y generar emails |
| `email_studio_panel.editar` | Editar HTML de plantillas |
| `email_studio_templates.eliminar` | Eliminar plantillas |
| `email_studio_templates.crear` | Duplicar plantillas |

## Arquitectura

```
Vistas:
  email_studio_panel     → Creación + editor inline
  email_studio_templates → Galería de plantillas guardadas

Acciones:
  generate             POST → Genera HTML + aplica neuromarketing
  save_template        POST → Guarda plantilla con nombre y categoría
  update_template      POST → Actualiza HTML de plantilla existente
  delete_template      POST → Elimina plantilla
  duplicate_template   POST → Duplica plantilla
  get_template         GET  → Devuelve datos de plantilla (JSON)
  rewrite_block        POST → Reescribe fragmento de texto con IA
  save_custom_format   POST → Crea formato personalizado (name, width_px 320–900)
  delete_custom_format POST → Elimina formato personalizado

Mounts:
  sidebar.main        → Enlace "Email Studio" en menú lateral
  dashboard.widgets   → Widget KPI con contador de plantillas
```

## Flujo de generación

```
1. Selector de modo (Marca / URL / Imagen)
2. Formulario con campos del modo elegido
3. POST → generate.php
   - Aplica motor de neuromarketing PHP
   - Construye HTML email table-based con inline styles
   - Guarda en es_templates como borrador
   - Devuelve JSON: {ok, id, html, original_text, transformed_text, ...}
4. Pantalla de comparación original vs IA
5. Editor 3 columnas:
   - Izquierda: Diseño (colores, fuente) / Bloques / Reescritura IA
   - Centro: Preview iframe responsive (desktop/tablet/móvil)
   - Derecha: Exportar HTML, PDF, Guardar, Regenerar
```

## Motor de neuromarketing

El motor PHP aplica por tono (professional/friendly/urgent/inspirational/informative/luxury):

- **Hook de apertura**: Frase de enganche según tono
- **Reformulación orientada a beneficios**: Introduce la propuesta con foco en valor
- **Cierre de acción**: Invitación a actuar según el tono elegido
- **Mejora de asunto**: Añade power words y emojis apropiados al tono
- **CTA optimizado**: Sugerencia de CTA más accionable según contexto

## Layouts de email soportados

Se eligen en la sección compartida «Formato y estructura» (disponible en los 3 modos)
con una **previsualización en miniatura** de cada estructura.

| Key | Descripción |
|---|---|
| `hero_text_cta` | Hero con gradiente + texto + botón CTA (por defecto) |
| `impact_header` | Cabecera impactante + 3 columnas de beneficios + CTA |
| `image_text_alt` | Bloques alternados imagen/texto izquierda-derecha |
| `card_grid` | Grid de tarjetas 2×2 (usa párrafos y, si hay, imágenes) |
| `minimal_clean` | Minimalista moderno: mucho blanco, titular grande, CTA píldora |
| `dark_elegant` | Oscuro premium: fondo profundo, acentos de color, footer oscuro |

## Formatos de email soportados

El selector muestra cada formato como un **mockup a escala** (el email dentro de la
pantalla del lector), sin exigir al usuario pensar en píxeles.

| Key | Anchura |
|---|---|
| `standard_600` | 600px (recomendado) |
| `compact_480` | 480px mobile-first |
| `slim_520` | 520px esbelto (invitaciones/avisos) |
| `wide_720` | 720px amplio |
| `full_800` | 800px panorámico |
| `newsletter` | 600px bloque largo |
| `one_pager` | 600px imagen grande |
| `custom_<id>` | Personalizado del usuario (tabla `es_custom_formats`); el cliente envía además `format_width` (320–900, se limita en servidor) |

## Base de datos

```sql
es_templates       -- Plantillas generadas y guardadas
  id, name, category, creation_mode, brand_name,
  subject_line, html_content, colors_json,
  created_by_user_id, created_at, updated_at

es_custom_formats  -- Formatos personalizados de usuario
  id, name, width_px, height_px, created_by_user_id, created_at
```

## Convención de medios

Los assets de usuario (logos, imágenes) se transportan como base64 dentro del HTML del email
para máxima portabilidad. Las plantillas guardadas son HTML autocontenido.

## Notas de entorno

- `actions/_guard.php` detecta el preview standalone (sin `db.php`/`auth.php` del core
  en `basePath`) y omite los checks del core; en producción se ejecuta el guard completo.
- El widget de dashboard calcula la ventana de 30 días en PHP (portable MySQL/SQLite).

---
Versión: 1.1.1 · Slug: `email_studio`

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: legacy — cabecera propia del módulo; migrar a `views/partials/module_hero.php` en el siguiente lote.
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en 72 controles de vistas y kits compartidos en la migración del 2026-09-11, más los cortes actuales del panel; el resto sigue bajo el trinquete de `scripts/module_ui_primitives_baseline.json` y no debe crecer.
- Estado seleccionado: adopted en Marca/URL/Imagen, alineación/negrita y viewport Escritorio/Tablet/Móvil mediante CoreButton + CoreSelectable `toggle`; el fondo de sección usa CoreSelectable `toggle` sobre radios nativos agrupados y accesibles por teclado; los tabs internos usan CorePines Tabs + CoreSelectable `tab`, incluyendo sincronización programática de `editorTab`; y los seis filtros de la galería usan CoreSelectable `chip` + `aria-current`. Los runtimes `tools/mode_selector_uix_runtime_test.js`, `tools/section_background_uix_runtime_test.js`, `tools/editor_tabs_uix_runtime_test.js`, `tools/preview_modes_uix_runtime_test.js` y `tools/template_filters_uix_render_test.js` protegen las transiciones/URLs. El botón Guardar/Actualizar adopta CoreButton primario compacto y conserva `saveName`, `saveSaving` y `saveTemplate()`; lo cubre `tools/save_button_uix_runtime_test.js`.
- Campos: nombre/paleta de Marca, controles de texto/fuente/color/instrucción de las ramas de texto, CTA e imagen, y campos del fondo de sección usan CoreField. HEX conserva ancho `auto` y familia `mono`; `tools/brand_fields_uix_runtime_test.js`, `tools/selection_controls_uix_runtime_test.js`, `tools/cta_controls_uix_runtime_test.js`, `tools/image_controls_uix_runtime_test.js` y `tools/section_background_uix_runtime_test.js` protegen bindings y comportamiento. El textarea de selección mantiene el resize vertical declarado por CoreField.
- Alineación/negrita: CoreButton + CoreSelectable toggle con `aria-pressed`; los sliders `type="range"` siguen nativos porque no existe una variante de campo range.
- Selectores: adopted en posición y tamaño del fondo de sección mediante CoreSelect nativo (`data-core-select`, motor `native`) y CoreField; los demás selectores del módulo siguen compatibles.
- Overlays y confirmaciones: compatible — modales propios HTMX-safe; sin `window.confirm()` (modal `nxConfirm()` con promesa).
- Estados e insignias: compatible con Theme V2 (tonos por clase propia).
- Excepciones: arrastrar y soltar; el file input oculto del editor lee imágenes para incrustarlas como base64 en el HTML del email, no las sube a Medios ni al almacenamiento del módulo, por lo que conserva `replaceSelImage()` en vez de FilePond.

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- **Manifiesto: declara `depends_on` y `consumes`** (`crm_core.clients`, `crm_core.mail_runtime`, `crm_core.ai.context`), como exige CORE_CAPABILITIES.md. Sin cambio de versión.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **Sin `window.confirm()`:** las confirmaciones pasan por `nxConfirm()` (modal `role="alertdialog"` con promesa, foco atrapado, Escape cancela) en `views/panel.php`. Los manejadores delegados usan el patrón «confirmar y reproducir el clic» (`dataset.nxConfirmed`) para no reescribir su lógica.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 72 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **95** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php email_studio`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php email_studio`.
