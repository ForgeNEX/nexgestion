# Plan de Refactor de Monolitos (Seguro e Incremental)

Fecha: 2026-05-07

## Objetivo
- Reducir archivos monolíticos sin cambiar contratos (`router.php`, `admin.php`, URLs HTMX, acciones core).
- Mejorar mantenibilidad y rendimiento de desarrollo sin regresiones funcionales.

## Inventario base (audit local)

Origen:
- `storage/reports/refactor-audit-views.md`
- `storage/reports/refactor-audit-src.md`

Top vistas:
1. `views/prospectos.php` (~3115 LOC)
2. `views/tareas.php` (~3158 LOC)
3. `views/configuracion_triggers.php` (~2005 LOC)
4. `views/notas.php` (~2071 LOC)
5. `views/partials/clientes/lista.php` (~1940 LOC)

Top core:
1. `src/Modulos/GestorModulos.php` (~3658 LOC)
2. `src/Triggers/TriggerEngine.php` (~910 LOC)
3. `src/DataPort/CsvDataPortManager.php` (~846 LOC)
4. `src/AI/AIEngine.php` (~496 LOC)

## Regla de ejecución (anti-roturas)
1. No cambiar contratos HTTP ni nombres de acciones.
2. Extraer primero lectura/normalización, luego render/side-effects.
3. Un lote = una responsabilidad (query, mapper, renderer, js-hook).
4. Cada lote con smoke manual mínimo (lista, detalle, crear, editar).
5. Sin mezclar refactor y features nuevas en el mismo lote.

## Fases

### Fase 0 - Guardrails (sin cambios de negocio)
- Mantener auditoría local:
  - `php tools/refactor-audit/audit.php --path=views ...`
  - `php tools/refactor-audit/audit.php --path=src ...`
- Marcar baseline por archivo antes/después de cada lote.

### Fase 1 - Vistas de alto impacto (bajo riesgo)
Objetivo: separar composición de datos de render.

Orden:
1. `views/tareas.php`
2. `views/prospectos.php`
3. `views/configuracion_triggers.php`

Patrón:
- Crear `views/partials/<dominio>/` por bloques UI.
- Mover SQL a `actions/<dominio>/_query_*.php` o `src/...Repository`.
- Dejar en la vista principal solo:
  - validaciones de acceso,
  - resolución de modo,
  - includes de partials.

### Fase 2 - Core de dominio
Objetivo: reducir clases “god object”.

Orden:
1. `src/Modulos/GestorModulos.php`
2. `src/Triggers/TriggerEngine.php`
3. `src/DataPort/CsvDataPortManager.php`

Patrón:
- Extraer clases internas por responsabilidad:
  - `*Repository`,
  - `*Validator`,
  - `*Renderer`/`*Presenter`,
  - `*Service`.
- Mantener fachada pública para compatibilidad.

### Fase 3 - Estandarización transversal
- Normalizar includes (rutas absolutas/consistentes).
- Unificar respuestas HTMX/JSON.
- Consolidar helpers duplicados en `src/UI` y `src/Validation`.

## DoD por lote
- Sin warnings PHP nuevos.
- Flujo principal de la pantalla intacto.
- Sin cambios en URL/acciones públicas.
- Archivo objetivo reduce LOC de forma tangible.
- Documentado en:
  - `PROMPTS/bitacora_sesion.txt`
  - `PROMPTS/changelog_impacto.txt`

## Próximo lote recomendado
- Lote R1: `views/tareas.php`
  - extraer bloque filtros,
  - extraer bloque tabla/listado,
  - encapsular obtención de dataset en helper/repository.
