# CHANGELOG · google_bussines

## Sin cambio de versión — 2026-09-24 · UI del listado de fichas

- `views/listings.php` usa `ui_field_classes()` con la forma correcta (`select`/`text`), monta sus siete selectores mediante `data-core-select` y lleva las once acciones de botón a `ui_button_classes()`; el botón icon-only de baja también queda accesible con `aria-label`.
- Se preservan permisos, rutas y payloads de filtros/alta/baja/importación, `partial=table`, HTMX, errores `gb-invalid`, límite CSV de 5 MB y el flujo preview/commit.
- Ambos overlays adoptan CorePines Modal; el wizard conserva su estado dentro de la raíz portalizada, CorePines gestiona foco/Escape y CoreFilePond remonta el CSV al abrir. Se conservan `$_FILES['fichero']`, 5 MB, preview, commit y reset del control.
- Pruebas `tests/google_bussines_listing_ui_contract_test.php` y `tests/google_bussines_listings_modal_runtime_test.js`; PHP/JS lint, runtimes CorePines y CoreFilePond. Auditoría 818 → 777, vista sin campos/botones estrictos y sin rebaseline. Smoke visual autenticado pendiente.

## Sin cambio de versión — 2026-09-24 · UI SEO local

- `views/seo.php` migra campos, checks, select, botones, badges y barra de dificultad a variantes CoreForm/CoreSelect, primitivas de botón/choice/badge y progreso CoreStates accesible. El formulario de competencia adopta CorePines Modal con diálogo accesible, foco inicial, Escape y cierres declarativos; desaparecen los listeners/clases locales de cierre del modal.
- Se conservan IDs de acción, permisos, nombres de campos, `FormData`, `#gb-seo-region`, query parcial, feedback, exportación y chart ECharts. El backdrop ya no cierra porque el contrato CorePines prohíbe el cierre accidental; Escape y botones explícitos sí cierran.
- Añadida prueba focal `tests/google_bussines_seo_ui_contract_test.php`. Lint y contrato pasan. Auditoría del módulo: 899 → 818 sin rebaseline; la vista SEO ya no registra desvíos estrictos de campo, botón o insignia. Smoke visual autenticado pendiente.

## Sin cambio de versión — 2026-09-24 · UI de ficha

- `views/listing.php` ahora usa variantes correctas de campo/elección, botones oficiales, CoreSelect (native para enums cortos; PineUI para categorías y entidades) y el atributo `data-selected` enlazado por Alpine para atributos. `gb_tabs()` adopta `ui_selectable_classes()`/`aria-current`; `gb_completitud_bar()` declara CoreStates progress con rango accesible 0–100.
- Se preservan tabs/rutas, `listing_save`, `horario_save`, acciones especiales, permisos, nombres y valores de campos, formularios HTMX y callbacks Alpine/JS.
- Añadida `tests/google_bussines_listing_ui_contract_test.php`. Auditoría del módulo: 973 → 899; `listing.php` queda con 0 campos/botones y 80 hallazgos de paleta pendientes de clasificación. Línea base intacta; smoke autenticado/visual pendiente.




## Sin cambio de versión — 2026-09-23 · UI de Publicaciones

- `views/posts.php` migra búsqueda, formularios, fechas, textarea, fichero y checks a las variantes correctas de `ui_field_classes()`; acciones a `ui_button_classes()`; y selección Alpine a `ui_selectable_classes()` con `aria-pressed`.
- Superficies y texto usan tokens Theme V2; estados semánticos usan `data-ds-tone` / `data-ds-accent`, y el backdrop el token compartido CorePines. Sin cambios en rutas, permisos, payloads, publicación simulada, navegación de calendario, filtros ni swaps HTMX.
- Añadida prueba focal de contratos de la vista. Auditoría estricta: `posts.php` 155 → 0; módulo 1128 → 973. Línea base intacta; smoke autenticado/visual pendiente.

## Sin cambio de versión — 2026-09-13 · verificación contra MySQL real

- **Instalador verificado en MariaDB 10.11** (modo estricto, `EMULATE_PREPARES=false`): `db/install.mysql.sql` aplica sin errores y es idempotente en segunda pasada.
- **Vistas y acciones sin errores SQL** en un barrido completo contra MySQL con datos sembrados.
- **`fputcsv()` con `escape` explícito** en `actions/{cuenta,tareas,seo,posts,reviews}_export.php`, `actions/listing_import_template.php` e `includes/export.php`: en PHP 8.4 omitirlo emite un aviso de obsoleto que, con `display_errors` activo, se colaría dentro del CSV descargado. Mismo resultado byte a byte.
- **Exportación sin `format` en el POST:** la segunda lectura de `$_POST['format']` no llevaba `??`; daba aviso y dejaba el formato vacío en vez de `csv`. Ahora cae a `csv`.

## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 66 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **200** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Insignias por tono semántico:** `xx_badge()` y `xx_countdown_chip()` del kit traducen el token de color del catálogo (`emerald`, `amber`, `red`, `indigo`…) a `ui_badge_classes('success'|'warning'|'danger'|'info'|'special'|'neutral', 'soft', 'sm')` mediante `xx_badge_tone()`; el punto de estado hereda el color (`bg-current`). Los catálogos no cambian.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: kit compartido migrado a las primitivas del core.** `includes/ui.php` (`gb_btn`, `gb_input_cls`, `gb_label`) ahora delega en `ui_button_classes()`, `ui_field_classes()` y `ui_field_label_classes()`. El fichero lleva un bloque de *shims* (`if (!function_exists('ui_button_classes'))`) que solo se ejecuta fuera del core (harness de preview) y reproduce la piel anterior; en producción gana la primitiva real.
- **Piel: 20 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **155** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.
- **Sin ficheros de negocio en el paquete:** `storage/fotos` movida a `modules/_legacy_storage/google_bussines/` (reversible). El código ya escribía por `app_module_upload_dir('google_bussines', …)`; la carpeta era resto de seeds/pruebas.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- Hooks IA (`hooks/ai_customer_context.php`): el callable acepta además `$collector` y registra el bloque con `addBlock()` cuando el core lo pasa; conserva el retorno de texto plano.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## [1.0.1] — 2026-07-30

- Normaliza mounts, hook de contexto y endpoint público al contrato instalable por ZIP.

## [1.0.0] — 2026-07-17

Primera versión completa del módulo.

- **Cuentas y conexiones (Sección 1):** multi-cuenta con 3 métodos (API OAuth,
  Administrador/Agencia, Manual/asistida), wizard de alta en 2 pasos, salud de
  token con reconexión, sincronización simulada con punto de enchufe para la
  API real (`gb_sync_pull_listing`), vista agrupada por cliente (agencia),
  export CSV/XLS/PDF.
- **Fichas / ubicaciones (Sección 2):** listado con completitud (%) y salud
  (horarios/fotos/reseñas/posts), detalle con pestañas (datos NAP completos,
  categorías, atributos, tono IA), import/export CSV, historial de cambios.
- **Horarios (Sección 3):** semana de 2 franjas con «copiar al resto»,
  horarios especiales por fecha y aviso de festivos próximos con confirmación.
- **Publicaciones (Sección 4):** editor con tipos oferta/novedad/evento, CTA,
  imagen (subida, biblioteca o IA), programación con calendario mensual,
  publicación en varias fichas a la vez (lotes), redacción IA, export.
- **Fotos (Sección 5):** categorías GBP, subida múltiple drag&drop, programación
  de subidas, sugerencias procedentes de otros módulos (aceptar/rechazar).
- **Reseñas y preguntas (Sección 6):** bandeja con KPIs, respuesta manual o con
  borrador IA (sugerir-y-aprobar; automático solo 4-5★ si la ficha lo permite),
  reseña negativa → ticket CRM, gestión de Q&A y FAQs propias.
- **SEO local (Sección 7):** keywords con volumen/tendencia/dificultad/posición,
  evolución en gráfica (90 días), comparativa contra competidores locales,
  sugerencias IA.
- **Configuración IA (Sección 8):** proveedores plataforma / OpenAI / Anthropic /
  Gemini / DeepSeek / plantillas locales / sin IA; modelo por tarea; prueba de
  conexión; degradación automática a plantillas si el proveedor externo falla.
- **Radar SEO (Sección 9):** análisis periódico automático (frecuencia
  configurable) de competidores y keywords con fuentes enchufables, alertas de
  movimientos, panel «oportunidades ahora», convertir recomendación en tarea o
  post con un clic, informe periódico en lenguaje natural.
- **Dashboard:** KPIs con delta vs periodo anterior, interacción diaria
  (vistas/clics/llamadas/rutas), evolución de ranking, comparativa entre fichas,
  resumen IA del periodo.
- **Modo manual:** todo cambio sobre fichas de cuentas manuales genera tareas
  «pendiente de aplicar en Google» (checklist).
- Integración CRM: clientes core, tickets (detección runtime), notificaciones,
  hook `ai.context.customer`, mounts (sidebar, dashboard, panel de cliente,
  configuración), endpoint público `google-business/status`.

## Sin cambio de versión — 2026-09-24

- `views/config.php` adopta CoreField, CoreSelect nativo para frecuencia y
  modelos IA (options dinámicos Alpine), CoreButton y labels asociados. No
  cambian acciones, permisos, nombres POST, valores de catálogo, validaciones
  ni feedback JSON.
- Añadida prueba contractual focal de vista/manifiesto. La vista queda sin
  hallazgos estrictos de campo/botón; Google Business pasa 777 → 761 sin
  rebaseline.

## Sin cambio de versión — 2026-09-24 · UI del Radar

- `views/radar.php` usa CorePines Modal en configuración/resultados, CoreForm,
  CoreChoice, CoreSelect nativo, CoreButton y CoreBadge semántico. El resumen
  de análisis se coloca con `textContent`.
- Se preservan los nueve actions, permisos, nombres/payloads, `FormData`,
  recarga HTMX y gráfica. Añadida prueba `tests/google_bussines_radar_ui_contract_test.php`.
- PHP lint, runtime CorePines Modal, guard JS/Alpine y diff-check pasan. Vista:
  cero hallazgos estrictos y 54 cromáticos por clasificar; módulo 711 en el
  worktree actual, sin rebaseline. Smoke visual autenticado pendiente.

## Sin cambio de versión — 2026-09-24 · Reseñas y preguntas

- `views/reviews.php` adopta CoreForm, CoreSelect nativo, CoreSelectable,
  CoreButton/CoreBadge y CorePines Modal para publicar FAQ.
- Se mantienen actions, permisos, payloads, filtros/paginación y swaps HTMX;
  textos dinámicos de confirmación se escapan antes de insertarse en HTML.
- Prueba contractual, PHP lint, runtimes CorePines/CoreSelect, guarda JS/Alpine
  y diff-check pasan. Vista sin hallazgos estrictos; 31 cromáticos pendientes.
  Censo del módulo en el worktree: 642, sin rebaseline.

## Sin cambio de versión — 2026-09-24 · Fotos

- `views/fotos.php` adopta CoreFilePond, CoreForm/CoreSelect, CoreSelectable,
  CoreButton/CoreBadge y CorePines Dropdown/Modal; CoreDatepicker se monta
  antes de portalizar el diálogo.
- Se preservan actions/permisos, campos y payloads, galería, sugerencias y
  refresco HTMX. La prueba focal y guardas de contrato/runtime pasan; cero
  hallazgos estrictos y 17 cromáticos pendientes en esta vista. Sin rebaseline;
  smoke visual autenticado pendiente.
