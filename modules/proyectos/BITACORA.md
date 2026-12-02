# BITÁCORA · proyectos

## Relevo 2026-09-24 — detalle UIX normalizado

- Hecho: `views/detalle.php` queda en cero detecciones del auditor estricto;
  el módulo baja 880 → 601. El adaptador compartido `pj_input_cls()` conserva
  `text` como default y propaga explícitamente la variante Core; `pj_label()`
  puede asociar `for` sin romper llamadas existentes. Rutas, permisos, nombres
  de payload, formularios, swaps HTMX y estado Alpine preservados.
- Verificación: test estático de contrato UIX, PHP lint, guard JS de fragmentos,
  auditoría focal y `git diff --check` pasan. `render_view.php` falla antes de
  cargar la vista por falta de tabla `groups` en la BD de preview compartida;
  no se repitió para preservar el artefacto ya modificado. Falta smoke con CRM
  autenticado.
- Pendiente deliberado: `pj_progress_bar()` y `pj_semaforo()` producen piel
  local compartida por otras vistas; el modal de IA sigue usando ciclo de vida
  local. Investigar sus consumidores y contratos antes de un corte propio.
- Siguiente paso exacto: con ranking UIX actualizado, leer documentación local,
  contratos y callers de `sistema_seguimientos`, clasificar su vista con mayor
  deuda estricta y escoger un corte aislado. Excluir `modules_lab/` y `docker/`.


## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php proyectos`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.

## Integración con Centro de Informes (2026-08-03)

- Se añade `mounts/reports_catalog.php` y el mount `reports.catalog` al
  manifiesto.
- `proyectos.carga_equipo` expone la carga por persona con rango temporal,
  detalle enlazado a `proyectos_equipo` y exportación centralizada.
- Se conserva el exportador propio del módulo para las vistas operativas; esta
  integración es una proyección del dominio hacia el catálogo core.

## Estado (2026-07-22)

Módulo generado por olas de agentes sobre el contrato de `BUILD_SPEC.md`.

- **Cimientos** (helpers, permissions, ui, export, plan, ai, jobs, _guard): completos y verificados.
- **Vistas**: roadmap, proyecto_form, plantillas, cronograma (4 modos), detalle
  (8 tabs), dashboard, equipo, ia_generador, config.
- **Acciones**: 57 en el manifest, todas tras el guard común.
- **Mounts / hooks / público**: escritos y con smoke test.
- Cableado en el preview: `router.php` (vistas/acciones derivadas del manifest,
  sidebar "Gestión de Proyectos", público `proyectos/status`) y `db.php`
  (install + seed + jobs). BD de preview sembrada con 4 proyectos realistas.

## Verificación hecha

- `php -l` limpio en todo el módulo.
- Render aislado (`tools/render_view.php`) de las vistas y sus modos/tabs sin warnings.
- Runners de acciones sobre **copia** de la BD (nunca sobre la compartida): altas,
  ediciones, validaciones, cascadas de borrado, re-planificación, notificaciones,
  exports y el flujo estrella del generador IA.
- Grep de portabilidad SQL (sin `datetime('now')`/`strftime`/`julianday`/`||`) y de
  `target="_blank"` sin `hx-boost="false"`.

## Pendiente / siguiente paso

- Verificación contra MySQL real (harness MariaDB) y en producción
  (webs.labs.forgenex.com) antes de dar por cerrada la portabilidad.
- La cuenta DeepSeek está sin saldo: el generador IA opera en modo heurístico;
  al recargar saldo, el motor LLM se activa solo (no requiere cambios de código).
