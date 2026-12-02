# Contrato UIX del framework

Estado: activo, 2026-08-16.

## Propósito

NEXGestion no debe resolver su interfaz como una sucesión de pantallas
corregidas a mano. La UIX del CRM se trata como una capa de framework: una
capacidad repetible se declara una vez en el core, consume Theme V2 y luego las
vistas aportan datos, permisos, endpoints y reglas de dominio.

Este contrato gobierna la universalización visual y funcional de superficies
staff, módulos internos y módulos externos cuando consumen el shell del CRM. No
sustituye los contratos específicos de CoreForm, CoreList, CoreDetail,
CorePines, CoreSelect o Theme V2; los coordina.

## Referencia TailAdmin

`PROMPTS/referencias/tailadmin-free-tailwind-dashboard-template-main` se usa
como referencia MIT de disciplina compositiva. Lo que se adopta es su patrón de
framework:

- páginas que ensamblan partials por familia, no markup nuevo en cada vista;
- tablas, botones, métricas, perfil, formularios y navegación con geometría
  repetida;
- dark/light y estados resueltos en una capa común;
- dashboards que mezclan KPI, gráficos y tablas dentro de una misma gramática.

No se adopta TailAdmin como runtime ni se copian fuentes, iconos, assets, textos
demo o bloques completos. Una copia sustancial futura debe conservar el aviso
MIT y quedar justificada por un consumidor real.

## Capas de ownership

| Capa | Dueño | Puede decidir | No puede decidir |
| --- | --- | --- | --- |
| Theme V2 | `src/Themes/*`, `theme-runtime-v2.css` | tokens, intención cromática, radios, sombras, foco, densidad y recetas | rutas, datos, permisos o HTML de negocio |
| Primitive core | `views/partials/core_*`, `assets/js/core-*`, `assets/css/core-pines.css` | markup canónico, accesibilidad, lifecycle, portal, teclado, estados y API mínima | SQL, endpoints, políticas de dominio o catálogos propietarios |
| Compositor | CoreList, CoreDetail, CorePines Modal, module hero, shell | regiones, toolbar, footer, navegación, layout contractual | contenido arbitrario de celda o reglas de negocio |
| Dominio | `views/`, `actions/`, `modules/<slug>/` | datos, permisos, payloads, textos de negocio, visibilidad, callbacks y fallback | color, padding, borde, altura, hover, foco o controles duplicados cuando exista primitive |
| Guarda | `tests/`, `tools/refactor-audit/` | detectar regresiones de contrato en superficies adoptadas | bloquear legado no migrado por arrastre |

## Regla de adopción obligatoria

Antes de crear o modificar una superficie visible:

1. Buscar una capacidad existente en `REGISTRO_CAPACIDADES.md`.
2. Leer el contrato específico aplicable.
3. Clasificar la necesidad como `reutilizar`, `componer`, `extraer` o `crear`.
4. Si se repite en dos superficies o puede ser usada por módulos, extraer al
   core antes de ampliar la tercera implementación local.
5. Implementar con un consumidor real, prueba focal y documentación canónica.

Una vista nueva no puede introducir una variante local de campo, botón, selector,
tabla, popover, modal, toolbar, badge, KPI, tab, empty state, navegación o
feedback si existe una primitive aplicable.

## Gramática base de superficie

Toda vista operativa debe poder expresarse con estas piezas:

- hero/cabecera de superficie: identidad, descripción, navegación contextual y
  acciones primarias;
- toolbar: búsqueda, filtros, orden, columnas, utilidades y restablecer;
- panel de datos: CoreList/CoreTable, grid de detalle, dashboard grid o sección
  declarativa;
- acciones: CoreAction/ListAction con jerarquía, icono y fallback;
- formularios: CoreForm/CoreChoice/CoreSelect/CoreTagify/CoreRichEditor;
- overlays: Modal, Slideover, ContextMenu, AssignmentPicker, Tooltip o Hover
  Card desde CorePines;
- estados: badge, empty, loading, skeleton, error y feedback global con tokens
  semánticos.

Si una pieza de esa lista no existe aún como contrato, debe entrar en el plan
UIX antes de repetirse manualmente.

## Antipatrones bloqueantes

- Copiar una vista existente para cambiar textos y endpoints.
- Arreglar un campo, botón, tabla o modal sólo en la vista donde se detectó.
- Añadir listeners globales por vista para overlays, cierres o navegación.
- Crear un selector, dropdown, popover o toast local cuando CorePines/CoreSelect
  cubre el caso o puede ampliarse de forma mínima.
- Insertar colores, bordes, radios, sombras, alturas, padding o estados hover
  físicos en dominios ya cubiertos por Theme V2.
- Usar `$coreListRowsHtml` para nuevas tablas que pueden declararse con
  `ListColumn`.
- Resolver un problema de presentación cambiando datos, permisos, rutas o
  respuestas HTMX.

## Ciclo de vida de una primitive

1. Inventario: localizar dos consumidores reales o una necesidad modular clara.
2. Frontera: separar lo que pertenece al core de lo que pertenece al dominio.
3. API mínima: publicar datos de entrada y callbacks sin asumir rutas.
4. Primer consumidor: migración pequeña, sin cambiar comportamiento.
5. Segundo consumidor: validar que la API no era específica del primero.
6. Guarda: añadir prueba o auditor que evite volver a la variante local.
7. Documentación: registrar en Framework, Registro, Catálogo y plan si sigue
   abierto.

Una primitive sin segundo consumidor queda en observación; no se convierte en
regla global hasta demostrar reutilización.

## Backlog marco

Estas familias gobiernan la expansión del plan UIX:

| Familia | Contrato esperado | Estado |
| --- | --- | --- |
| Campos y acciones | CoreForm, CoreChoice, CoreAction | estable, con bridge legacy y guarda inicial |
| Listas y tablas | CoreList `columns`, ListColumn, ListAction | estable para nuevas listas |
| Fichas de detalle | CoreDetail | piloto Perfil cerrado, expansión pendiente |
| Overlays y acciones contextuales | CorePines Modal, Slideover, ContextMenu, DropdownMenu, AssignmentPicker, Copy + `CONTRATO_CORE_OVERLAY_MENU.md` | Copy y Dropdown implementados; Popover pendiente por consumidor |
| Selectores y entradas enriquecidas | CoreSelect, CoreTagify, CoreRichEditor, CoreFilePond, CoreDatepicker | parcial, mantener wrappers únicos |
| Toolbar y filtros | CoreList surface y `CONTRATO_CORE_TOOLBAR.md` para frontera fuera de tabla | frontera documentada, runtime pendiente |
| Heroes/cabeceras | CoreHero / `module_hero.php` | contrato inicial estable, guardas pendientes |
| KPI, métricas y dashboards mixtos | Theme V2 recipes + CoreDashboardGrid + `CONTRATO_CORE_KPI_CARD.md` | runtime piloto con Dashboard CRM y Gastos; guarda pendiente |
| Badges, empty/loading/error states | `CONTRATO_CORE_STATES.md` + tokens semánticos; partials compartidos futuros | frontera documentada, runtime pendiente |
| Navegación contextual y tabs | CorePines Tabs + shell/context nav | parcial |
| Adopción en módulos externos | `CONTRATO_UIX_MODULOS_EXTERNOS.md` + `modules/STACK_CORE_UI.md` | contrato activo; deuda y excepciones viven en cada módulo |
| Guardas de adopción | auditorías por familia | parcial |

## Verificación mínima

Cada expansión UIX debe ejecutar al menos:

- prueba focal de la primitive o contrato;
- lint/sintaxis de archivos tocados;
- regresión de consumidores adoptados;
- `git diff --check`;
- smoke autenticado cuando la capacidad dependa de HTMX, foco, overlays,
  permisos o tema;
- `graphify update .` cuando se cambie código.

Si sólo se cambia documentación, se verifican referencias con `rg` y se deja la
bitácora con el siguiente paso exacto.

## Criterio de salida

Una familia UIX se declara estable sólo cuando:

- tiene contrato canónico;
- al menos dos consumidores reales la usan o existe una justificación modular;
- existe guarda o prueba que impide volver al patrón local en superficies
  migradas;
- Theme V2 controla su piel sin estilos físicos de dominio;
- la documentación dice qué queda excluido.
