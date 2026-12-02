# Changelog · gob_seguimientos




## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 33 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **21** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 26 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **19** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## 1.2.0 — 2026-07-28

- **Motivo de pérdida explotable en analítica.** VERIFICADO que
  `gobs_opp_estado` ya exigía un motivo al marcar PERDIDA y lo persistía en
  `gob_oportunidades.motivo_perdida`, pero era **texto libre** pedido con un
  `window.prompt`: imposible de agregar. Ahora:
  - nuevo catálogo configurable `gobs_motivos_perdida()`
    (`seguimientos.motivos_perdida`: precio · plazo · competencia · no
    responde · proyecto cancelado · otro). `motivo_perdida` pasa a guardar la
    CLAVE del catálogo y se valida server-side contra él.
  - nueva columna `gob_oportunidades.motivo_perdida_detalle` (texto libre
    opcional), añadida a los dos install SQL y al ensure idempotente
    (`gobs_oportunidades_ensure_columns`, dentro de `gobs_pipeline_v2_ensure`).
  - el `window.prompt` se sustituye por un modal real (select + detalle) con
    errores de campo; el kanban/tabla muestran la etiqueta del catálogo y un
    icono si hay detalle.
  - **desglose de motivos en el bloque Funnel** (`gobs_motivos_perdida_stats()`):
    nº, % y € perdidos por motivo del pipeline activo, ordenado por frecuencia.
  - los registros anteriores con texto libre NO se pierden: se agrupan bajo
    «Otro» y se listan aparte con su texto original
    (`gobs_motivo_perdida_label()` los muestra tal cual en el listado).
  - export de oportunidades: columna «Motivo pérdida» ahora con la etiqueta del
    catálogo + nueva columna «Detalle pérdida».
- PENDIENTE (fuera del ámbito de este módulo): añadir
  `'seguimientos.motivos_perdida' => ['Motivos de pérdida', 'gob_seguimientos',
  'gobs_motivos_perdida']` a `gob_catalog_registry()` de **gob_base/lib.php**
  para que el catálogo aparezca en Configuración › Catálogos y listas. El
  catálogo YA es configurable por BD (`gob_catalogos`), solo falta esa línea
  para que se pueda editar desde la UI.

## 1.1.0 — 2026-07-27

- **Revisión de oportunidades estancadas bajo demanda**: botón en la cabecera
  del Pipeline que abre un listado (oportunidad, cliente, etapa, días, agente,
  importe) ordenado por días descendente, con el umbral editable in-situ
  (`gob_pipeline_dias_estancado`, `gob_setting_get/set`, por defecto 21 —
  mismo valor que el borde ámbar de las cards, ahora también configurable).
  Nueva acción `gobs_pipeline_estancadas` (listado) y `gobs_pipeline_umbral_save`.
- **Funnel de conversión entre etapas**: nueva pestaña «Funnel» en el Pipeline
  (`gobs_funnel()` en lib.php) con entradas y % de conversión a la siguiente
  etapa. Usa el historial real de movimientos si existe (tabla nueva
  `gob_etapa_historial`, alimentada por `gobs_opp_move` y por cambios de etapa
  desde el modal de edición) y cae a un snapshot por estado actual si aún no
  hay histórico.
- **Pipelines por tipo de negocio** (obra/reforma · reserva · presupuesto):
  columna nueva `gob_oportunidades.tipo_pipeline` (por defecto `'obra'`,
  catálogo configurable `gobs_tipos_pipeline()`) con tabs de selección en el
  Pipeline que filtran el Kanban/tabla/funnel. DECISIÓN: las etapas
  (`gob_etapas`) se mantienen COMPARTIDAS entre los tres pipelines por
  simplicidad — no se ha añadido `tipo_pipeline` a `gob_etapas` (documentado
  en `gobs_tipos_pipeline()`).
- **Tareas ligadas a la oportunidad**: tabla nueva `gob_opp_tareas`
  (oportunidad_id, titulo, fecha_limite, completada, created_at) con CRUD
  simple (`gobs_opp_tarea_add/list/toggle/del`) desde un mini-panel del modal
  de edición de oportunidad; badge de tareas pendientes en la card del kanban.
  No sustituye a `gobs_opp_tarea.php` (tarea real en el módulo de tareas del
  core + timeline 360), que se mantiene intacto.
- Esquema añadido con el mismo patrón idempotente que
  `gob_clients_ensure_columns` de gob_base (`gobs_pipeline_v2_ensure`,
  invocada desde `gobs_etapas_pipeline()`): instalaciones ya desplegadas
  reciben las columnas/tablas nuevas sin re-ejecutar el install SQL.

## 1.0.0 — 2026-07-24

- Primera versión del módulo Seguimientos comerciales de la suite NEX Obras,
  adaptado (copiar+renombrar) de la sección Pipeline del monolito CORECONS
  `gestion_obras`.
- Vista `gobs_pipeline` (kanban + tabla) con 18 acciones: 9 `gobs_lead_*`,
  7 `gobs_opp_*`, 2 `gobs_etapa_*`.
- Tablas propias `gob_leads`, `gob_oportunidades`, `gob_etapas` (SQLite y
  MySQL, idempotentes; etapas de serie sembradas con INSERT [OR] IGNORE).
- Scoring IA de leads (`gobs_lead_score`) y job diario de cuellos de botella
  (`gobs_run_daily_jobs`, sentinela `gobs_last_daily_run`).
- Integración con degradación: Presupuestos IA (botón + probe server-side),
  Clientes 360° (timeline opcional) y Reservas (botón preventa).
- Seed de preview coherente con la suite (clientes de `gob_base` vía
  `seed.cliente_*_id`; guard `seed.gobs`).
