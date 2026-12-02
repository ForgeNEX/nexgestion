# Refactor Audit (sin IA)

Este paquete genera un informe local para priorizar monolitos PHP sin tocar funcionalidad.

## Qué analiza

- Tamaño por archivo (`LOC`, bytes)
- Número de funciones/métodos
- Longitud máxima de función (líneas)
- Señales de riesgo (SQL inline, globals, includes dinámicos)
- Score simple de prioridad para refactor

## Uso rápido

```bash
php tools/refactor-audit/audit.php
```

Opciones:

```bash
php tools/refactor-audit/audit.php --path=views --top=20
php tools/refactor-audit/audit.php --min-loc=300 --out=storage/reports/refactor-audit
php tools/refactor-audit/audit.php --files=views/tickets.php,views/prospectos.php --ui-contract --out=storage/reports/core-ui-baseline
php tools/refactor-audit/core-list-guard.php --files=views/tickets.php,views/tareas.php,views/prospectos.php,views/propuestas_presupuestos.php
php tools/refactor-audit/core-list-guard.php --require-v2 --require-columns-surface=hospitality-units --files=modules/hospitality_ops/views/habitaciones.php
php tools/refactor-audit/core-form-guard.php --files=views/perfil.php,views/mi_nueva_vista.php
php tools/refactor-audit/core-states-guard.php --surface=prospectos-list,clientes-list
```

## Salida

Genera:

- `storage/reports/refactor-audit.md`
- `storage/reports/refactor-audit.json`

`--ui-contract` añade señales de adopcion de tabla core, layouts editables, HTMX, scripts inline y primitives de formulario. `--files` limita el barrido a una lista CSV de archivos PHP, util para baselines rapidos de una migracion.

`core-list-guard.php` falla si una vista declarada como `CoreList` no tiene raiz, paneles correspondientes o marcas de columna suficientes. Con `--require-v2` exige definición, estado, resultado y compositor v2. Con `--require-columns-surface=<id>` valida una superficie concreta que debe usar `$coreListRowsMode = 'columns'` y no entregar `$coreListRowsHtml` en el bloque de esa superficie. Es apto para CI o para una validacion previa a integrar una migracion.

`core-form-guard.php` se aplica sólo a vistas nuevas o superficies ya migradas. Falla cuando un control o acción añade utilidades físicas de presentación sin CoreForm, CoreChoice, CoreAction o un alias contractual. No pretende reescribir ni bloquear el legado no incluido en `--files`.

`core-states-guard.php` se aplica sólo a superficies declaradas como adoptadas. Falla si una superficie opt-in deja de delegar `empty`/`no_results`/`error` en `core_state.php` o reintroduce markup local de estados de bloque. No audita badges, indicadores, loading, skeleton, progress ni feedback HTMX global.

La prueba de contrato de las superficies piloto se ejecuta con:

```bash
composer test:core-list:render
composer test:core-list:views
composer guard:core-list
composer guard:core-list:columns-pilots
composer test:core-form:guard
composer guard:core-form
composer test:core-states
composer guard:core-states
```

## Interpretación

- `priority_score` más alto = mejor candidato para dividir primero.
- `risk_flags` orienta el orden de extracción:
  1. helpers puros
  2. consultas SQL/repositorios
  3. servicios de dominio
  4. vista/plantillas

## Siguiente paso recomendado

Ejecutar en CI nocturna y comparar evolución del score por archivo.
