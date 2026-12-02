# CoreStates / estados, badges e indicadores

Estado: contrato de frontera con partial runtime, dos consumidores piloto y guarda opt-in, UIX-800/UIX-801, 2026-08-17.

## Objetivo

`CoreStates` nombra la familia de piezas que comunican estado de interfaz o de
negocio: empty, loading, skeleton, error, badge, indicador, progreso y feedback
de acción. El contrato separa el significado funcional que decide cada dominio
de la geometría, accesibilidad y tono temable que debe converger en el core.

El repositorio ya tiene piezas parciales/runtime que no deben duplicarse:

- CoreList compone el estado vacío tabular mediante
  `views/partials/core_table_empty_state.php`.
- CoreStates compone estados de bloque mediante
  `views/partials/core_state.php` para `empty`, `no_results` y `error` en
  regiones declaradas.
- El shell procesa feedback HTMX global con `data-action-feedback`,
  `data-feedback-type` y `data-feedback-message`.
- Theme V2 resuelve acentos semánticos mediante `data-ds-accent`,
  `data-ds-accent-role` y componentes `badge`, `icon-tile` y `progress`.

UIX-800 publica un partial mínimo para `empty`, `no_results` y `error`; UIX-801
publica una guarda opt-in para las superficies adoptadas. Siguen pendientes
`loading`, `skeleton`, `feedback`, badges, indicadores y progreso como familias
propias. La primitive no convierte textos, consultas, permisos o severidades de
dominio en reglas globales.

## Taxonomía

| Familia | Uso | Dueño actual |
| --- | --- | --- |
| `empty` | No hay contenido que mostrar en una región válida. | CoreList sólo para tablas; dominio fuera de tabla. |
| `no_results` | La consulta es válida pero filtros/búsqueda no devuelven filas. | Dominio decide mensaje y filtros activos; core puede presentar. |
| `error` | Fallo operativo al cargar, guardar o ejecutar una acción. | Dominio decide causa sanitizada; core presenta alerta/feedback. |
| `loading` | Espera breve de una acción o carga concreta. | Runtime/primitive que ejecuta la acción; pendiente de contrato común. |
| `skeleton` | Placeholder estructural mientras llega contenido de lectura. | Pendiente; sólo válido si no oculta un error o permiso. |
| `badge` | Etiqueta compacta de estado, categoría o metadato. | Dominio decide label y significado; Theme/Core gobiernan forma. |
| `indicator` | Señal visual de atención, actividad, progreso o severidad. | Dominio decide condición; Theme/Core gobiernan tono y accesibilidad. |
| `feedback` | Resultado de una mutación o acción del usuario. | Shell HTMX global y CorePines toast para flujos locales no HTMX. |

## Frontera de ownership

- Theme V2 gobierna colores, superficie, borde, radio, tamaño, icon tile,
  progreso y acentos mediante tokens semánticos.
- CoreStates debe gobernar markup canónico, roles ARIA, regiones `aria-live`,
  densidad, iconografía decorativa, estructura de mensaje, estado vacío común y
  composición con feedback global.
- CoreList conserva su empty tabular. Un empty dentro de `<tbody>` no debe
  reemplazarse por un bloque genérico fuera de la tabla.
- CorePines conserva `toast()` para mensajes locales o flujos no cubiertos por
  el parser global. Una respuesta HTMX de servidor debe preferir
  `data-action-feedback`.
- El dominio conserva texto visible, código de estado, severidad funcional,
  filtros aplicados, permisos, endpoints, fallback HTTP, datos calculados,
  colores propietarios de catálogo cuando sean dato del negocio y decisión de
  mostrar u ocultar la pieza.

## API mínima inicial

`views/partials/core_state.php` se compone desde `$coreState`, con datos ya
decididos por el dominio:

| Campo | Regla |
| --- | --- |
| `kind` | En `core_state.php`: `empty`, `no_results` o `error`. La familia reserva `loading`, `skeleton`, `badge`, `indicator`, `progress` y `feedback` para primitives/consumidores posteriores. |
| `tone` | `neutral`, `info`, `success`, `warning`, `attention`, `danger` o `special`. No acepta nombres físicos de Tailwind. |
| `title` | Texto corto opcional para bloques; no sustituye el mensaje. |
| `message` | Texto visible ya sanitizado/escapable; obligatorio para empty/error/feedback. |
| `label` | Texto compacto para badge o indicador. |
| `description` | Ayuda secundaria o explicación de recuperación. |
| `icon` | Nombre semántico opcional; decorativo salvo que aporte significado textual alternativo. |
| `value` | Valor numérico o textual para indicador/progreso, ya calculado por el dominio. |
| `href` / `hx` | Acción o navegación autorizada con fallback cuando aplique. |
| `region` | `table`, `panel`, `inline`, `toast` o `modal`; evita usar un bloque de panel dentro de una tabla. |

La primitive no debe inferir severidad desde una palabra del texto, mapear
estados de negocio por nombre, abrir rutas, consultar datos ni decidir permisos.
Los atributos reservados del contrato (`class`, `role`, `aria-live`,
`data-core-state*`, `data-ds-*`) no se sobrescriben desde atributos de dominio;
las extensiones locales entran por `class`, `role`, `aria_live` o
`attributes` no reservados.

## Consumidores contrastados

- CoreList (`CONTRATO_CORE_LIST.md` y `views/partials/core_table_empty_state.php`)
  ya fija el empty de tabla con `data-core-list-empty="1"`. El dominio aporta
  `colspan` y mensaje.
- Feedback HTMX global (`admin.php`) extrae resultado desde JSON o desde
  `data-action-feedback="1"` y muestra un toast deduplicado. Los fragments no
  deben añadir otro listener global para el mismo resultado.
- `ListColumn::badge()` delega en `ui_render_badge()` cuando existe y degrada a
  `data-ds-component="badge"`. La API es útil, pero todavía usa colores
  físicos legacy en `helpers.php`.
- Theme V2 ya tematiza `data-ds-component="badge"`, `icon-tile` y `progress`
  con `data-ds-accent`; esto es el vocabulario de tono para nuevas adopciones.
- Prospectos adopta `views/partials/core_state.php` para tres estados reales
  del listado: error operativo con `data-prospects-list-error="1"` y
  `role="alert"` derivado por la primitive, vacío por filtros (`no_results`) y
  vacío inicial (`empty`). El estado cliente de columnas ocultas usa
  `no_results` inline. Sus etiquetas siguen usando color hexadecimal de
  catálogo, que es dato de dominio y no un tono global.
- Clientes adopta `views/partials/core_state.php` para el listado v1: vacío
  inicial (`empty`), cero resultados con filtros activos (`no_results`) y
  columnas ocultas sin filas visibles (`no_results` inline). Los feedback de
  acción siguen en `data-action-feedback`, no en CoreStates de bloque.

La evidencia confirma una familia reutilizable y un partial seguro para estados
de bloque. `tools/refactor-audit/core-states-guard.php` valida sólo las
superficies opt-in `prospectos-list` y `clientes-list`, además de fixtures de
regresión. Badges, indicadores, progreso, feedback HTMX, loading y skeleton no
quedan cerrados por esta adopción y requieren consumidores propios antes de una
guarda específica; no se auditan estados legacy globales.

## Reglas de composición

1. Para tablas CoreList se usa el empty de CoreList; el dominio sólo decide el
   mensaje y el `colspan`. `core_state.php` puede usarse dentro de una celda de
   una tabla legacy con `region=table`, pero no reemplaza el `<tr>` canónico de
   CoreList.
2. Para respuestas HTMX de mutación se emite `data-action-feedback="1"` con
   `data-feedback-type="success|error"` y `data-feedback-message`; no se crea un
   toast local duplicado.
3. Para badges nuevos adoptados se declara intención con `data-ds-accent` y
   `data-ds-component="badge"`; cuando el dominio ya tenga escala canónica,
   el consumidor usa `ui_badge_state_classes($dominio, $estado, ...)`, nunca
   tonos o clases locales. `ticket_priority` fija `low`/`normal` como neutros,
   `high` como aviso y `urgent` como peligro. Los colores físicos quedan como
   compatibilidad legacy o como dato explícito de catálogo propietario.
4. Un indicador de progreso usa `data-ds-component="progress"` y
   `data-ds-accent-role="indicator"`; el porcentaje llega validado por dominio.
5. `error` y `empty` no son intercambiables. Un error debe usar una región
   anunciable (`role="alert"` o `aria-live` apropiado) y no presentarse como
   lista vacía.
6. `no_results` debe poder diferenciarse de instalación vacía cuando existen
   filtros, búsqueda u otro contexto activo.
7. `loading` y `skeleton` no deben tapar un error, permiso denegado o respuesta
   vacía permanente; sólo representan espera temporal.

## Antipatrones

- Crear un bloque local con colores, radios, iconos y padding físicos para una
  superficie ya adoptada por CoreStates.
- Convertir textos de negocio, nombres de estados o colores de catálogos en
  tokens globales.
- Usar `CorePines.toast()` además de `data-action-feedback` para la misma
  respuesta HTMX.
- Presentar un fallo de carga como empty state.
- Reutilizar el empty de tabla dentro de cards, modales o dashboards.
- Crear guardas globales sobre badges/estados mientras Prospectos, Clientes y
  módulos mantengan excepciones legacy no migradas.

## Guarda opt-in

`tools/refactor-audit/core-states-guard.php` sólo se ejecuta sobre superficies
declaradas con `--surface=<id>`. Actualmente reconoce:

| Superficie | Archivo | Kinds requeridos |
| --- | --- | --- |
| `prospectos-list` | `views/prospectos.php` | `empty`, `no_results`, `error` |
| `clientes-list` | `views/partials/clientes/lista.php` | `empty`, `no_results` |

La guarda comprueba que `core_state.php` conserva el contrato mínimo, que la
superficie delega los estados de bloque en la primitive y que no reaparecen
patrones locales conocidos de empty/error/columnas ocultas. No inspecciona
badges, indicadores, loading, skeleton, progress ni `data-action-feedback`.

## Verificacion

Cambios del partial o adopciones de estado deben verificar sintaxis, render del
partial, consumidor y consistencia de diff:

```bash
php -l views/partials/core_state.php
php -l views/prospectos.php
php -l views/partials/clientes/lista.php
composer test:core-states
composer guard:core-states
git diff --check
```

Una futura ampliación de guarda deberá limitarse a nuevas superficies adoptadas,
añadir regresión de feedback HTMX si toca mutaciones, regresión Theme V2 de
acentos cuando corresponda y `graphify update .`.
