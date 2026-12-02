# CoreHero / ModuleHero

Estado: contrato inicial estable, UIX-500, 2026-08-16. Actualizado 2026-09-12
(lote 1 de `.voktty/plans/activos/plan-frontera-hero-toolbar.md`): `hero-canvas`
pasa de ser la variante piloto del Dashboard a ser la variante por defecto de
las vistas Core; se retira el resto de la documentación de Espacios
(`$espaciosEmbedded`, `$espaciosDashboardEmbedding`, `space-module-nav`), que
el código ya no implementa desde MD4-500; y se fija la regla de Personalizar
como acción de rejilla, nunca de hero.

## Objetivo

`views/partials/module_hero.php` es la cabecera contractual de una superficie
staff. Presenta identidad, descripcion y acciones de superficie sin trasladar
al shell global la navegacion interna de cada vista.

El topbar y `core_workspace_context_nav.php` siguen siendo navegacion global del
CRM. CoreHero pertenece al contenido renderizado en `#main-content` o, cuando
la vista esta embebida dentro de `#config-seccion` (shell SPA de
Configuracion), a la navegacion secundaria de esa seccion.

## API del partial

La vista prepara variables PHP antes de incluir el partial:

```php
$moduleHeroKey = 'default';
$moduleHeroTitle = 'Reservas';
$moduleHeroDescription = 'Gestion operativa de reservas y su calendario.';
$moduleHeroSectionClass = 'mb-6';
$moduleHeroActionsHtml = trim((string) ob_get_clean());
include __DIR__ . '/../../../views/partials/module_hero.php';
```

| Variable | Tipo | Regla |
| --- | --- | --- |
| `$moduleHeroTitle` | string requerido | Titulo visible de la superficie. Si llega vacio, el partial no renderiza. |
| `$moduleHeroKey` | string opcional | Identidad visual semantica. Debe ser estable y no sustituye permisos ni rutas. |
| `$moduleHeroDescription` | string opcional | Contexto breve de la superficie; no debe repetir ayuda extensa ni instrucciones operativas. |
| `$moduleHeroActionsHtml` | HTML servidor opcional | Slot de acciones ya autorizadas y escapadas por el dominio. El partial lo emite sin reescapar. |
| `$moduleHeroSectionClass` | string opcional | Separacion externa adicional de la cabecera. No se usa para cambiar piel interna ni sustituye el ritmo base de CoreHero. |
| `$moduleHeroHideTitle` | bool opcional | Mantiene el titulo accesible con `sr-only` cuando una composicion superior ya lo muestra. |
| `$moduleHeroOnCanvas` | bool opcional | Variante editorial sobre lienzo: `data-ds-surface="hero-canvas"`. Ajusta únicamente geometría tipográfica y de acento; no cambia la piel común. |

El partial siempre publica `data-ds-component="module-hero"` y
`data-ds-surface="hero|hero-canvas"`. Theme V2 y los tokens son dueños de
superficie, separación, color, borde, radio, sombra, densidad, foco y estados.

### Ejemplo minimo completo desde un modulo (copiable)

El fragmento de arriba deja fuera lo unico que suele salir mal: de donde sale
`$moduleHeroActionsHtml`. Este si se puede copiar tal cual. La ruta
`__DIR__ . '/../../../views/partials/'` es la de una vista en
`modules/<slug>/views/`; desde una vista del core es `__DIR__ . '/partials/'`.

```php
<?php
    $moduleHeroTitle = 'Servicios';
    $moduleHeroDescription = 'Catalogo de servicios del modulo.';
    $moduleHeroOnCanvas = true;          // variante por defecto sobre lienzo continuo
    $moduleHeroSectionClass = 'mb-6';

    /*
     * EL SLOT DE ACCIONES SE COMPONE CON UN BUFFER. El partial lo emite SIN
     * reescapar: todo lo que entra aqui tiene que llegar ya autorizado y ya
     * escapado por el dominio.
     */
    ob_start();
    include __DIR__ . '/partials/section_nav.php';   // navegacion entre superficies hermanas
?>
    <a href="admin.php?view=mi_modulo_items&open_create=1"
       hx-get="router.php?view=mi_modulo_items&open_create=1"
       hx-target="#main-content"
       hx-swap="innerHTML"
       hx-push-url="admin.php?view=mi_modulo_items&open_create=1"
       class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex">Nuevo servicio</a>
<?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
```

Tres cosas que ese ejemplo fija y que no se ven en una tabla de variables:

- **La piel del boton sale de `ui_button_classes()`.** El hero no la aporta y
  no acepta que el dominio la escriba a mano.
- **El fallback `href` viaja junto al `hx-get`.** Sin el, la accion no funciona
  al abrirla en una pestana nueva ni sin JavaScript.
- **El techo del slot es 1 primaria + 1 secundaria**, mas la navegacion
  contextual. Todo lo demas -busqueda, filtros, orden, columnas, Personalizar-
  tiene su sitio y no es este.

### Referencia viva

`modules/_plantilla/views/servicios.php` y `modules/_plantilla/views/ajustes.php`
componen exactamente este patron, con la barra de seccion compartida en
`modules/_plantilla/views/partials/section_nav.php`. La prueba
`php modules/_plantilla/tools/plantilla_render_test.php` afirma sobre el HTML
renderizado que el hero sale, que la barra tiene su pista y que exactamente una
pestana esta activa.

MD4-500 retiro Espacios como contenedor (`views/espacios.php` ya no existe).
Con el desaparecieron `$espaciosEmbedded`, `$espaciosDashboardEmbedding` y la
variante `space-module-nav`: `module_hero.php` ya no los implementa. Si algun
resto de estos nombres reaparece en codigo o documentacion fuera de este
historial, es una regresion a reportar, no una API vigente.

## Variante `hero-canvas`

CoreHero es siempre una cabecera sobre lienzo: no pinta fondo, borde, radio ni
sombra de tarjeta y reserva `--core-hero-next-surface-gap` antes de la
siguiente superficie. Así una tarjeta o panel posterior conserva una silueta
propia y nunca se funde con la cabecera. Esta piel se aplica al atributo
contractual `data-ds-component="module-hero"`, no a una vista concreta.

`$moduleHeroOnCanvas` mantiene una variante editorial, no una variante de
superficie: añade barra de acento 6x32 px, `h1` de 24 px, subtítulo de 13 px y
alineación de acciones en la misma fila. La geometría vive en Theme V2
(`[data-ds-surface="hero-canvas"]`); `hero` conserva su markup y tipografía
compatibles. Ambas variantes comparten API, orden de regiones y piel limpia.

No se crea un hero paralelo ni se autorizan fondos, gradientes, bordes, radios
o sombras locales para reintroducir una banda de tarjeta. Las vistas pueden
seguir eligiendo `hero-canvas` por su jerarquía tipográfica; por ejemplo,
`views/informes.php` mantiene `hero` porque no necesita esa geometría, no
porque deba conservar una superficie diferente.

## Regiones y ownership

- Identidad: titulo, descripcion y acento visual pertenecen a CoreHero. El
  dominio decide los textos, pero no reimplementa la geometria.
- Navegacion contextual: puede vivir en `$moduleHeroActionsHtml` cuando cambia
  entre superficies hermanas del mismo modulo o area, como la navegacion
  principal de Hospitality. Debe conservar `href`, `hx-get`, `hx-target`,
  `hx-swap` y `hx-push-url`.
- Utilidades: botones secundarios de configuracion, editor de layout,
  exportacion o acciones equivalentes pueden vivir en el slot si pertenecen a
  la superficie completa y estan autorizadas.
- Accion primaria: alta o creacion de la entidad principal puede vivir al final
  del slot. El dominio conserva permiso, endpoint, payload y fallback.
- Subnavegacion: cambios de representacion dentro de una seccion ya elegida
  pueden ir bajo el hero en una barra propia, por ejemplo iconos de Reservas
  listado/calendario o Accesos resumen/cerraduras/configuracion.
- Toolbar: busqueda, filtros, orden, columnas y restablecer permanecen en
  CoreList o en el futuro contrato de toolbar. No se suben al hero.
- Personalizar (edicion de rejilla): nunca es una accion de hero. Ver seccion
  dedicada.

## Personalizar: accion de la rejilla, no del hero

El disparador de personalizacion de bloques (`data-dashboard-grid-toggle`,
compuesto por `core_dashboard_grid_editor.php`, `core_dashboard_grid_editor_unlimited.php`
o el editor inline de `core_mini_dashboard.php`) edita la rejilla que tiene
debajo, no la superficie completa: por eso vive **inmediatamente encima del
contenedor de esa rejilla** (`#dashboard-layout`, `#client-profile-layout`,
`#prospect-profile-layout` o `.core-mini-dashboard__grid`), nunca dentro de
`$moduleHeroActionsHtml`. Un hero que lo aloja compite por el mismo techo de
1 primaria + 1 secundaria que las acciones de registro, y desacopla el
control de lo que edita.

Forma: icono minimalista, sin etiqueta de texto visible, con `title` y
`aria-label` (pierde el texto que antes daba nombre accesible). Los tres
partials usan la iconografia local (`core_icon_attrs('pencil')`, autoalojada
via `data-core-icon`) y comparten una unica clase de geometria,
`.core-icon-trigger` (`assets/css/theme-runtime-v2.css`): caja de 2rem,
circular, borde/fondo/foco por tokens Theme V2 (`--ds-semantic-*`). Ningun
consumidor declara su propia caja, radio o borde.

`.core-icon-trigger` tambien la consume el disparador de la guia contextual de
pantalla (`assets/js/context-guides.js`, clase `.crm-context-guide-trigger`,
montada en tiempo de ejecucion dentro de `[data-ds-component="hero-actions"]`
para las vistas que tienen guia registrada en `router.php?view=context_guides`).
Es una pieza distinta — comportamiento, contenido y destino de la guia no
cambian — pero comparte la misma forma para leerse como la misma familia de
controles cuando ambos coinciden en pantalla. Consecuencia de que Personalizar
ya no vive en el hero: en las dos fichas (Clientes, Prospectos) y en el
Dashboard global, donde antes ambos disparadores convivian dentro de
`hero-actions`, ahora Personalizar vive sobre la rejilla y la guia (si la
vista la tiene registrada) sigue en el hero — dejan de estar pegados el uno
al otro. Ninguna de las tres vistas con Personalizar movido tiene hoy una
guia contextual registrada con `mount` en `hero-actions` para su modo ficha
(las guias de `clientes`/`prospectos` apuntan a `modo=lista`; el Dashboard
global no tiene guia registrada), asi que la separacion no es observable
todavia en ningun modo real. Si una vista futura registra una guia para una
ficha o un dashboard que tambien tiene Personalizar, la pareja no coincidira
en el mismo contenedor: la recomendacion es que su `mount` apunte junto a la
rejilla (`[data-context-guide-slot]` sobre el contenedor de layout), no al
hero, para que seguir siendo una pareja visual sea una decision explicita del
guia nuevo, no un accidente de posicion.

## Consumidores validados

- Hospitality: `modules/hospitality_ops/views/dashboard.php`,
  `estancias.php`, `calendario.php`, `llegadas_salidas.php`,
  `habitaciones.php`, `bloqueos.php`, `limpieza.php`, `accesos.php`,
  `comunicaciones.php` y `cobros.php` componen CoreHero e inyectan la
  navegacion principal con `section_actions.php`. Las subrutas operativas usan
  `section_icon_actions.php` fuera del hero.
- Core: 32 vistas/partials incluyen `module_hero.php` — Clientes (lista y
  ficha), Prospectos (lista, seguimiento, ficha), Perfil, Usuarios, Grupos,
  Tickets (lista y ficha), Dashboard, Intranet, Notas, Pizarras, Knowledge,
  Presupuestos, Facturacion, Gastos, Campanas email, Extracciones, Booking,
  Medios, Calendario, Informes y el bloque `configuracion_*` embebido en
  `#config-seccion`. 31 usan `hero-canvas` por geometría editorial;
  `views/informes.php` conserva `hero`. Todas comparten la misma superficie
  transparente de CoreHero.

UIX-500 fija la regla desde dos patrones contrastados: una vista Core suelta
(Clientes, Tickets, Dashboard...) y un modulo operativo con navegacion propia
(Hospitality).

## Excepciones

- Una ficha, calendario, dashboard o listado puede tener cabeceras internas de
  seccion debajo del hero. No sustituyen CoreHero como cabecera de superficie.
- Un modulo externo puede envolver CoreHero en un helper propio solo si ese
  helper delega en `views/partials/module_hero.php` y no cambia la API ni la
  geometria contractual.
- El topbar, sidebar, Launchpad y navegacion ClickUp no son CoreHero.
- `views/informes.php` no adopta `hero-canvas`, pero sí la piel compartida de
  CoreHero (ver "Variante `hero-canvas`").

## Antipatrones

- Copiar el markup del hero en una vista nueva.
- Usar cards, gradientes o cabeceras locales para reexpresar titulo y CTA.
- Mover filtros, orden, columnas o paginacion al hero.
- Emitir datos de usuario sin escapar dentro de `$moduleHeroActionsHtml`.
- Sustituir fallback `href`/POST por navegacion solo JavaScript.
- Cambiar rutas, permisos, payloads o targets HTMX para adoptar el hero.
- Meter el disparador de Personalizar (`data-dashboard-grid-toggle`) dentro de
  `$moduleHeroActionsHtml`: es una accion de rejilla, no de hero.
- Declarar geometria propia (caja, radio, borde) para un disparador de icono
  minimalista en vez de consumir `.core-icon-trigger`.
- Escribir la piel del boton del slot a mano
  (`bg-tertiary px-4 py-2 text-white`) en vez de llamar a
  `ui_button_classes()`. Es el antipatron mas repetido en `modules/`.
- Usar un matiz de la paleta de Tailwind para el acento o el boton
  (`bg-emerald-500`, `text-slate-700`) en vez de un token del tema: no cambia
  cuando cambia el tema.
- Componer la clase por interpolacion (`'bg-' . $tono`): Tailwind no la extrae,
  el elemento se queda sin piel y NO hay ningun error.
- Llamar a `ui_button_classes(...)` dentro de un `<script>` sin imprimirla. El
  navegador la lee como una funcion de JavaScript inexistente y mata el bloque
  entero con un `ReferenceError`: deja de funcionar todo lo que venia despues,
  sin error de PHP ni pagina en blanco.

## Verificacion

La verificacion actual vive en pruebas de consumidores:

```bash
php tests/espacios_shell_contract_test.php
php modules/hospitality_ops/tools/functional_contract_test.php
php modules/hospitality_ops/tools/uix_v2_contract_test.php
php tests/prospect_module_hero_contract_test.php
php tests/tickets_view_hero_contract_test.php
php tests/core_detail_composition_test.php
php tests/hero_frontier_lote1_contract_test.php
node tests/hero_canvas_personalizar_render_test.js
```

`hero_frontier_lote1_contract_test.php` fija por texto la adopcion de
`hero-canvas` (31 de 32, excepción tipográfica de Informes), que Personalizar quede fuera de
`$moduleHeroActionsHtml` y antes de su contenedor de rejilla en las dos fichas
y el Dashboard global, y que el "?" de los titulos de widget del Dashboard no
deje resto (funcion, mapa ni nodo). `hero_canvas_personalizar_render_test.js`
monta DOM real para las propiedades que un grep no puede ver: que CoreHero,
incluido `hero`, no comparte fondo de tarjeta y reserva la separación con el
siguiente bloque, que
`.core-icon-trigger` es la unica fuente de geometria para Personalizar y para
el disparador de guia contextual, y que Personalizar no es descendiente del
hero en las tres superficies movidas.

Una futura guarda de CoreHero solo debe activarse sobre superficies declaradas
como adoptadas. No debe barrer legacy ni bloquear cabeceras internas de seccion,
subnavegaciones operativas o widgets embebidos.
