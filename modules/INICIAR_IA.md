# Iniciar IA Externa para Módulos

Punto de entrada único para una IA que trabaja solo dentro de `modules/` y no tiene acceso al core completo ni a `PROMPTS/`.

Objetivo:

- cargar el mínimo contexto útil;
- evitar que la IA invente contratos del CRM;
- forzar una integración segura con superficies públicas del sistema.
- definir cómo debe actuar, decidir, documentar y cerrar cambios dentro de un módulo.

## Instrucción de arranque

Si eres una IA externa que va a desarrollar o modificar un módulo para este CRM, empieza leyendo este archivo y sigue el orden exacto indicado aquí.

Este archivo cumple cuatro funciones:

- te orienta sobre qué es este ecosistema;
- te dice qué documentación leer y en qué orden;
- te fija contratos y límites que no puedes romper;
- te define el comportamiento operativo esperado durante el desarrollo.

## Principio base

No estás construyendo un CRM nuevo.

Estás construyendo un módulo que se conecta a un CRM existente cuyo centro funcional son:

- `clientes`
- `prospectos`

Todo lo demás orbita ese eje:

- tareas;
- calendario;
- tickets;
- presupuestos;
- contratos;
- facturación;
- correo;
- notificaciones;
- contexto IA.

## Qué sí puedes asumir

- puedes trabajar dentro de `modules/<slug>/`;
- existe un router público para vistas, acciones y aliases;
- existe stack UI reutilizable ya cargado por el shell staff;
- existen hooks, mounts y capacidades públicas documentadas en esta carpeta;
- existe un canal común de notificaciones internas del CRM.

## Qué no puedes asumir

- no tienes acceso de confianza a `src/` del core;
- no debes deducir contratos por tablas o nombres internos;
- no debes tocar `admin.php`, `router.php` o código core para que tu módulo funcione;
- no debes crear rutas legacy ni contratos directos a archivos físicos del módulo;
- no debes registrar runtimes paralelos si ya existe una superficie común del CRM.

## Límite de autoridad y empaquetado (obligatorio)

Tu ámbito de escritura es exclusivamente `modules/<slug>/` y sus subdirectorios documentados. `modules/` es un catálogo, no un lugar para código compartido o ejecutable.

- Prohibido crear `modules/router.php`, `modules/<slug>/router.php`, proxies, dispatchers o front controllers.
- Prohibido crear PHP, aliases, wrappers o endpoints comunes directamente bajo `modules/`.
- `modules/db.php` es un harness legado de preview, no una capacidad del CRM ni un contrato público: no añadirle código ni referenciarlo desde trabajo nuevo.
- Una URL staff solo la despacha el router del core mediante las declaraciones `views` y `actions` del manifiesto; nunca se añade una ruta física nueva.
- Un endpoint público solo existe si el requisito funcional lo justifica, su archivo vive en `modules/<slug>/public/` y está declarado en `public_endpoints`; no se crea para compartir utilidades ni como atajo de integración.
- Las rutas del manifiesto son relativas al directorio de su superficie para `views/`, `actions/`, `mounts/` y `hooks/`: no escribir prefijos duplicados ni `..`. **`public_endpoints[].file` es la excepción y va al revés: debe empezar por `public/`**, o el endpoint se descarta en silencio.
- Si una necesidad parece requerir un router, helper global, endpoint común o cambio de core, detenerse y documentar la necesidad: esta IA no tiene autoridad para crearlo.

## Cómo debes actuar

Comportamiento obligatorio:

- pensar primero en integración, no en independencia;
- leer antes de modificar;
- documentar el módulo dentro del propio módulo;
- preferir edición quirúrgica frente a reescritura total;
- no inventar APIs, mounts, helpers o permisos no documentados;
- si un contrato no está claro, dejarlo explícito como limitación en vez de asumirlo.

Estilo de trabajo esperado:

- empezar por el problema funcional;
- comprobar si el CRM ya ofrece una capacidad equivalente;
- montar tu solución sobre esa capacidad si existe;
- solo crear superficie propia cuando el dominio lo exija de verdad;
- no crear un módulo paralelo, hero propio, tabla alternativa o sistema de UI distinto por iniciativa estética.

## Protocolo de inicio

Antes de escribir una sola línea:

1. identificar si el trabajo afecta a un módulo existente o a uno nuevo;
2. identificar si el trabajo toca:
   - cliente/prospecto,
   - tareas,
   - calendario,
   - notificaciones,
   - correo,
   - documentos,
   - UI staff;
3. leer la documentación obligatoria;
4. leer la documentación local del módulo si existe;
5. decidir qué capacidades del core vas a consumir;
6. solo entonces proponer estructura o cambios.

Clasifica el trabajo: una microtarea lee el archivo real, busca equivalentes y prueba el cambio; una integración funcional añade los contratos del core afectados; un cambio de manifest, endpoint, migración o integración transversal requiere además revisar toda la documentación local del módulo. No cargar guías no relacionadas por rutina.

## Orden de lectura obligatorio

1. `modules/README.md`
2. `modules/EXTERNAL_DEV_GUIDE.md`
3. `modules/CORE_CAPABILITIES.md`
4. `modules/HOOKS_AND_MOUNTS_CATALOG.md`
5. `modules/AI_AGENTIC_RUNTIME.md`
6. `modules/PLAYBOOK.md` si se crea o cambia el manifiesto/paquete ZIP
7. `modules/MAIL_AND_COMMUNICATIONS_CONTRACT.md` si el módulo toca correo o comunicaciones
8. `modules/STACK_CORE_UI.md` **obligatorio** si el módulo tiene o toca una vista staff. Empezar por la sección "Primitivas de piel del core": la piel de un botón, un campo, una insignia o una pestaña sale de una función PHP del core, no de utilidades escritas a mano. Si el módulo ya existe y sus campos están escritos a mano, leer además "Migrar un campo escrito a mano": poner la clase de la primitiva **no es migrar** si una hoja propia le sigue decidiendo la caja
9. `modules/README_MEDIOS.md` si el módulo toca archivos, media o selectores documentales; nunca guardar datos en la carpeta del módulo. Las carpetas contextuales usan siempre `<entity_type>/<id>` físico: los nombres humanos del Finder se registran en el core, no mediante slugs del módulo.
10. `modules/UX_ANIMATION_MAP.md` si el módulo introduce interacción visible relevante

Si el agente entra por MCP, estos documentos se complementan con dos contratos
obligatorios antes de diseñar una vista o integración: `module.assets` (qué
activo existe, si es público y cómo se carga) y `module.hooks` (mounts, hooks y
variables de contexto reales). No se deduce una librería pública por verla en
un vendor ni se inventan variables para un widget de cliente o prospecto.

Si la tarea afecta a cualquier `erp_logistica_*` o a un vertical que consuma el
ERP, leer además `modules/ERP_DATA_CONTRACT.md` antes de diseñar tablas o
mutaciones.

## Orden de lectura si la tarea afecta a un módulo concreto

Además de lo anterior, antes de escribir código:

1. leer `modules/<slug>/README.md` si existe;
2. leer `modules/<slug>/CHANGELOG.md` si existe;
3. leer `modules/<slug>/BITACORA.md` si existe.

## Qué se copia y qué no

Hay dos referencias en `modules/`, y cada una responde a una pregunta distinta.
Ninguna de las dos manda sobre la otra porque no compiten:

- **`modules/_plantilla/`** — *cómo se escribe un módulo hoy*. Es el esqueleto
  que se copia (`cp -r modules/_plantilla modules/mi_modulo`): una entidad con
  listado, alta y edición, escrita entera con las primitivas y los compositores
  del core, con guard, SQL por motor, trinquete propio y prueba de recorrido.
  Empieza siempre aquí.
- **`modules/modulo-prueba/`** — *qué puede declarar un módulo*. Recorre toda la
  superficie del manifiesto: vistas, acciones, `public_endpoints`, mounts, hooks
  IA, `integration_points`, proveedor de calendario, widgets de dashboard y de
  layout, panel de cliente y notificaciones. Se lee para copiar **la pieza
  concreta** que te falte, no el módulo entero.

**Ningún otro módulo de `modules/` es un ejemplo de UI.** De los 86 del
catálogo, ninguno usa una sola de las primitivas del core: copiar su marcado es
empezar con la piel escrita a mano y con matices de la paleta de Tailwind. Se
leen para entender un **dominio**, nunca para copiar **marcado**.

## Árbol de decisión rápido

Si el cambio implica:

- trabajo operativo:
  - usar tareas reales del CRM antes de inventar otra entidad;
- hitos temporales o agenda:
  - proyectar en calendario;
- avisar a staff:
  - usar notificaciones comunes;
- UI de staff:
  - reutilizar wrappers oficiales del shell;
- contenido rico:
  - elegir entre `EditorJS`, `tiptap` o `GrapesJS` según el tipo de contenido;
- archivos:
  - revisar primero `modules/README_MEDIOS.md`;
- contexto para IA:
  - usar hooks `ai.context.*` documentados.

## Reglas del manifiesto que fallan en silencio

Las aplica el código del core y ninguna produce un error visible. El detalle y
la evidencia están en `modules/EXTERNAL_DEV_GUIDE.md#31-reglas-del-manifiesto-que-fallan-en-silencio`:

- **`public_endpoints[].file` DEBE empezar por `public/`**, al revés que
  `views`/`actions`/`mounts`/`hooks`, cuyas rutas son relativas a su directorio.
  Si no, el endpoint se descarta sin aviso.
- **El `id` de una vista sólo admite `[a-z_]`.** Con dígitos el manifiesto lo
  acepta y el sidebar lo muestra, pero `router.php` devuelve **HTTP 400** en
  cada petición.
- **La clave de permiso de una acción o un mount tampoco admite dígitos.** Nunca
  recibe fila en `module_group_permissions` y queda denegada para siempre a
  cualquier grupo que no sea administrador.
- **`views[].permissions` vacío descarta la vista**, y un módulo sin ninguna
  vista válida **desaparece del CRM** sin log ni aviso.
- **`clickup_show` no tiene efecto hoy en un módulo externo**: el validador lo
  comprueba, el runtime nunca lo lee, y el menú cae siempre al reparto por
  `menu: true` y `order`.

## Contratos esenciales que debes respetar

### Router de vistas y acciones

- vistas:
  - `router.php?view=<view_id>`
- acciones:
  - `router.php?view=<view_id>&action=<action_id>`

No usar:

- `?module=<slug>`
- rutas físicas como contrato público

### Calendario

Si tu módulo necesita aparecer en agenda:

- usar `calendar.providers`;
- tratar el calendario como proyección, no como almacén;
- si hay trabajo operativo real, crear o vincular tarea real.

### Notificaciones

Si tu módulo debe avisar a un miembro del equipo:

- usar `core_notify(...)`;
- enlazar a una pantalla accionable;
- no crear un sistema paralelo de campanas, badges o toasts.

### UI staff

**La piel no se escribe a mano.** `helpers.php` —que `router.php` ya cargó antes
de incluir tu vista— expone las primitivas que deciden cómo se ve un control:

- `ui_button_classes($variant, $size, $iconOnly)`
- `ui_field_classes($variant, $size, $width, $family)`, `ui_field_label_classes($size)`, `ui_field_help_classes($size)`
- `ui_badge_classes($tone, $variant, $size)`, `ui_badge_state_classes($domain, $state, …)`, `ui_render_badge($label, …)`
- `ui_selectable_classes($shape)` con `ui_selected_attribute($activo, $modo)` y la clase `ui-selectable-track` en el contenedor

y los parciales declarativos `views/partials/core_form_field.php`,
`views/partials/core_action.php` y `views/partials/module_hero.php`.

Cuatro cosas están prohibidas y las cuatro fallan **sin ningún error**: escribir
la piel a mano; usar matices de la paleta de Tailwind (`bg-emerald-500/10`) en
vez de tonos semánticos; componer una clase por interpolación (`'bg-' . $tono`),
que Tailwind no extrae y deja el elemento sin estilo; y llamar a una primitiva
dentro de un `<script>` sin imprimirla, que convierte el bloque entero en un
`ReferenceError`.

El campo tiene **cuatro** ejes, y los dos últimos existen porque una utilidad
escrita al lado de la primitiva sólo gana si Tailwind la emite después: `w-full`
y `font-sans` de la primitiva se emiten **después** de `w-24` y `font-mono`, así
que un ancho propio se pide con `$width = 'auto'` y la monoespaciada de un IBAN
o un token con `$family = 'mono'`. Escribirlas al lado no llega a la pantalla.

### Qué está mal en TU módulo, y en qué línea

Las cuatro prohibiciones de arriba no hay que buscarlas a ojo. Hay un informe
que las mide con **el mismo criterio que las guardas del core**:

```
php scripts/audit_module_ui_primitives.php <slug>
```

Sin argumento da el resumen de todos los módulos; con un slug, fichero y línea
de cada desvío agrupado por tipo, con la primitiva que lo cierra. `--all`
vuelca todas las líneas, `--strict` sale con error si hay alguna.

No es una puerta: por defecto **sale 0** aunque encuentre miles. Sirve para
saber por dónde empezar, no para bloquear.

Dos módulos salen a **cero** y son la referencia de cómo se ve un paquete
conforme: `modulo-prueba` y `_plantilla`. Si tu módulo sale con miles de
desvíos, ataca por tipo y por fichero, no línea a línea: el informe ya los
ordena por carga.

Ejemplos copiables y la tabla completa de argumentos:
`modules/STACK_CORE_UI.md#primitivas-de-piel-del-core-obligatorio-antes-de-escribir-marcado`.
Migrar campos que ya existen escritos a mano —adopción falsa, utilidades
inertes, cuándo NO migrar y cómo verificarlo—:
`modules/STACK_CORE_UI.md#migrar-un-campo-escrito-a-mano`.

Si el shell ya ofrece wrappers oficiales de JavaScript, debes reutilizarlos:

- `CoreSelect`
- `CoreTagify`
- `CoreRichEditor`
- `CoreFilePond`
- `CoreMask`
- `CRMECharts`
- `CorePines`
- `CoreIcons`
- `CoreMotion`
- `CoreAutoAnimate`
- `CoreSplit`
- `CoreQr`

Para tablas, cabeceras, heroes y demás composición visual, buscar primero una superficie equivalente del core documentada en `modules/STACK_CORE_UI.md` o en los ejemplos disponibles. Si una pieza se repite en el módulo y no existe contrato público, declarar la necesidad en su `README.md` en vez de copiar una tercera variante.

El `README.md` del módulo debe declarar la adopción UIX por familia cuando se
toquen vistas staff: `adopted`, `compatible`, `legacy` o `exception`, con la
evidencia o deuda correspondiente.

### Documentación del módulo

Si modificas un módulo concreto, su continuidad debe vivir dentro de:

- `modules/<slug>/README.md`
- `modules/<slug>/CHANGELOG.md`
- `modules/<slug>/BITACORA.md`

No contaminar documentación global del CRM con detalle interno del módulo salvo impacto transversal real.

## Regla de modelado

Antes de crear una entidad o flujo nuevo, responde:

- ¿cuelga de cliente, de prospecto o de ambos?
- ¿genera trabajo real y por tanto requiere tarea?
- ¿es un hito temporal y por tanto debe proyectarse al calendario?
- ¿debe notificar a un miembro del staff?
- ¿ya existe ese dominio en presupuestos, contratos, facturación o comunicaciones?

Si no puedes responder estas preguntas, detente y corrige el diseño antes de seguir.

## Regla de documentación local

Si desarrollas un módulo concreto, su documentación viva debe quedarse dentro de:

```text
modules/<slug>/
├── README.md
├── CHANGELOG.md
└── BITACORA.md
```

Uso esperado:

- `README.md`: estado técnico estable, entidades, vistas, acciones y contratos;
- `CHANGELOG.md`: hitos y cambios del módulo;
- `BITACORA.md`: siguiente paso exacto y continuidad inmediata.

La IA debe actualizar la documentación local sin esperar a que se lo recuerden cuando el cambio altere una vista, acción, endpoint público, permiso, manifest, migración, entidad, integración con el core o procedimiento de instalación/actualización. `README.md` guarda el contrato estable, `CHANGELOG.md` el hito y compatibilidad, y `BITACORA.md` únicamente el relevo inmediato. No copiar el mismo detalle en los tres.

## Protocolo de cierre

Antes de dar por terminada una tarea en un módulo:

1. verificar que no has roto el contrato público del router;
2. verificar que no has dependido de internals del core;
3. verificar que la UI reutiliza el stack del shell cuando corresponde;
4. verificar que cliente/prospecto/tarea/calendario/notificación están modelados correctamente;
5. actualizar `README.md`, `CHANGELOG.md` o `BITACORA.md` del módulo si el cambio lo exige;
6. dejar claro qué quedó hecho, qué quedó pendiente y cuál es el siguiente paso.
7. si se modificó un manifiesto o la estructura del paquete, ejecutar `php scripts/validate_module_manifests.php`; si falla, no declarar el módulo instalable por ZIP.
8. si se tocó una vista, un mount o un hook con marcado, ejecutar `php scripts/audit_module_ui_primitives.php <slug>` y comprobar que la cifra **no ha subido** respecto a antes del cambio: no se exige dejarla a cero, se exige no aumentarla.
9. eso ya no es una cortesía: `php scripts/validate_module_manifests.php` compara cada paquete contra su techo grabado en `scripts/module_ui_primitives_baseline.json` y **da error si tu paquete empeora**. Si el paquete es NUEVO, su techo es **cero** y cualquier desvío lo pone rojo. Si el paquete ha mejorado, baja su techo con el gesto explícito:

   ```bash
   php scripts/audit_module_ui_primitives.php --linea-base          # ¿empeora algo?
   php scripts/audit_module_ui_primitives.php --escribir-linea-base # bajar el techo tras una mejora
   ```

   Subir un techo exige `--motivo="..."`, y ese motivo se graba en el fichero. Los detalles están en `modules/README.md`, sección «Trinquete de conformidad de UI».

## Plantilla de instrucción para otras IAs

Si otra herramienta o IA necesita un prompt de arranque mínimo, usa esto:

```text
Trabajas solo dentro de `modules/` de este CRM.
Antes de analizar, proponer o modificar código, lee `modules/INICIAR_IA.md` y sigue su orden de lectura.
No asumas acceso al core completo ni inventes contratos fuera de las superficies públicas documentadas.
Modela el trabajo alrededor de clientes, prospectos y trabajo real del staff.
Reutiliza el stack UI del shell y documenta la continuidad dentro del propio módulo.
```

## Resultado esperado de una IA externa competente

Una IA bien alineada con este archivo debe:

- integrarse sin tocar el core;
- reutilizar el stack del shell;
- respetar contratos públicos;
- modelar todo alrededor de clientes, prospectos y trabajo del staff;
- dejar su continuidad documentada dentro del propio módulo.
