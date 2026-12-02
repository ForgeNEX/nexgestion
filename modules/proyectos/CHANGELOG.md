# CHANGELOG · proyectos

## Sin cambio de versión — 2026-09-24 · detalle UIX

- `views/detalle.php` elimina sus 43 campos, ocho botones, cuatro insignias y
  209 clases cromáticas detectadas, usando las variantes oficiales de las
  primitivas Core y tokens/roles Theme V2. El adaptador `pj_input_cls()` acepta
  ahora `text|select|textarea|choice`, con `text` como default compatible;
  `pj_label()` permite `for` escapado opcional.
- Conserva rutas, permisos, acciones, nombres de controles, parámetros,
  `#main-content`/swaps HTMX, formularios, tab seleccionado y bindings Alpine.
  El censo UIX del módulo baja 880 → 601, sin cambiar la línea base.
- Pasa contrato UIX focal, PHP lint, guard de JavaScript fragmentario y
  `git diff --check`. El render CLI no pudo caracterizarse: el harness falla
  antes de incluir la vista porque la BD compartida no tiene `groups`; no se
  reintentó ni modificó esa BD. Smoke autenticado/visual pendiente.




## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 62 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **161** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Insignias por tono semántico:** `xx_badge()` y `xx_countdown_chip()` del kit traducen el token de color del catálogo (`emerald`, `amber`, `red`, `indigo`…) a `ui_badge_classes('success'|'warning'|'danger'|'info'|'special'|'neutral', 'soft', 'sm')` mediante `xx_badge_tone()`; el punto de estado hereda el color (`bg-current`). Los catálogos no cambian.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: kit compartido migrado a las primitivas del core.** `includes/ui.php` (`pj_btn`, `pj_input_cls`, `pj_label`) ahora delega en `ui_button_classes()`, `ui_field_classes()` y `ui_field_label_classes()`. El fichero lleva un bloque de *shims* (`if (!function_exists('ui_button_classes'))`) que solo se ejecuta fuera del core (harness de preview) y reproduce la piel anterior; en producción gana la primitiva real.
- **Piel: 3 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **170** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- Hooks IA (`hooks/ai_customer_block.php`, `hooks/ai_ticket_block.php`): el fichero **devuelve un callable** `(int $id, $collector)` como exige el core (EXTERNAL_DEV_GUIDE §3.1); registra el bloque con `$collector->addBlock()` cuando existe y devuelve el texto plano. Antes hacía `echo`/`return` a nivel de fichero, que el core no recoge. Mismo contenido de negocio.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## Integración con Centro de Informes — 2026-08-03

- Añadido el mount `reports.catalog`.
- Publicado `proyectos.carga_equipo` bajo `Informes → Módulos → Proyectos`.
- El informe reutiliza `pj_carga_equipo()` y delega tabla, filtros y
  exportaciones CSV/XLSX/PDF en el core, sin retirar los exportadores existentes
  de las vistas operativas.

## 1.0.0 — 2026-07-22

Primera versión del módulo de gestión de proyectos de clientes.

- **Hoja de ruta (roadmap)**: listado de proyectos con búsqueda en vivo, filtros
  (cliente/salud/responsable/fase), KPIs clicables y mini-Gantt de alto nivel por
  iniciativas e hitos. Alta/edición con asistente y opción de plantilla.
- **Cronograma**: cuatro vistas intercambiables sin recargar — Gantt (camino
  crítico, baseline, dependencias, hitos, re-planificación automática en cascada),
  Kanban con drag&drop y reasignación por avatar, Lista con búsqueda/orden/
  paginación/chips/bulk, y Calendario mensual. Modelo iniciativa → lista → tarea →
  subtarea con dependencias validadas contra ciclos.
- **Entregas e hitos, riesgos, revisiones de estado y horas** (timesheet interno
  con cronómetro, sin conexión a Facturas) en las pestañas del detalle del proyecto.
- **Equipo**: distribución de carga por persona con umbrales configurables,
  comparativa de sobrecarga y reasignación directa.
- **Plantillas** reutilizables por tipo de proyecto (estructura con offsets de días).
- **Generador de proyecto con IA**: crea roadmap + cronograma + estimación desde
  texto libre, itera en lenguaje natural y vuelca un proyecto real con sus tareas
  asignables. Motor LLM (DeepSeek) con fallback heurístico honesto.
- **Dashboard** con KPIs, gráficas (ECharts) y panel de notificaciones; selector
  de período y filtro por cliente.
- **Integraciones** con Clientes, Calendario, Tareas, Tickets, Medios, Notas y
  Notificaciones del core por detección de tabla en runtime (degradación honesta).
  Facturas sin conexión, por diseño.
- Mounts: sidebar, widget de dashboard, botón de ajustes, panel en ficha de
  cliente y proveedor de calendario. Hooks IA de cliente y ticket. Endpoint
  público de estado. SQL install/uninstall para SQLite y MySQL.
