# `_plantilla` — esqueleto canonico de modulo externo

Modulo minimo, instalable y coherente cuyo **codigo es la documentacion**: una
entidad (`Servicios`) con listado, alta y edicion, escrita con las primitivas y
los compositores del core, y con dos trinquetes propios que impiden que se
pudra.

No es un modulo de demostracion. Es lo que se copia el dia que se arranca un
modulo nuevo:

```bash
cp -r modules/_plantilla modules/mi_modulo
# renombrar el slug, las vistas, las acciones, el prefijo `plt_`/`plantilla_`
# y las tablas `plt_*` del `db/`.
```

## Que trae, y por que eso y no mas

| Pieza | Fichero | Que demuestra |
| --- | --- | --- |
| Manifiesto | `manifest.json` | Vistas, acciones, montaje y SQL por motor, con las reglas REALES del gestor. |
| Datos y vocabulario | `lib.php` | La vista no consulta ni decide el vocabulario. Validacion compartida por alta y edicion. |
| Listado | `views/servicios.php` | CoreList v2 completo: busqueda, filtros, orden, paginacion, columnas, insignias y accion de fila. |
| Formulario con primitivas | `views/servicios.php` | `ui_field_classes()`, `ui_field_label_classes()`, `ui_field_help_classes()`, `ui_button_classes()`. |
| Formulario declarativo | `views/ajustes.php` | El mismo resultado con `core_form_field.php` y `core_action.php`. |
| Cabecera | ambas vistas | `views/partials/module_hero.php` con variante `hero-canvas`. |
| Pestanas | `views/partials/section_nav.php` | `ui_selectable_classes('segment')` + `ui_selected_attribute()` + **la pista** `ui-selectable-track`. |
| Seguridad | `actions/_guard.php` | Metodo, same-origin, sesion, modulo habilitado, acceso de grupo y permiso granular. |
| Acciones | `actions/*.php` | Contrato de retorno `{ok, message}` / `{ok:false, error}` y feedback global. |
| Navegación primaria | `mounts/sidebar_link.php` | Fallback y HTMX; su vista usa `menu:false` para no duplicarse. |
| Esquema | `db/*.sql` | Las cuatro variantes (instalar/desinstalar x MySQL/SQLite). |
| Trinquetes | `tools/*.php` | Ver mas abajo. |

El router entrega `$pdo` como `PDO` a las vistas y actions staff declaradas.
`lib.php` conserva funciones que reciben ese parámetro tipado: no busca aliases
ni abre conexiones. Un endpoint público no hereda ese contexto.

Deliberadamente **no** trae hooks, endpoints publicos, widgets de dashboard,
proyeccion de calendario ni contrato movil. Ese catalogo ya existe y esta
completo en `modules/modulo-prueba/`, que recorre toda la superficie del
manifiesto. Los dos son complementarios y **ninguno manda sobre el otro porque
no compiten**:

- **`_plantilla`** responde *"como se escribe un modulo hoy"*. Es lo que se
  **copia** para arrancar.
- **`modulo-prueba`** responde *"que puede declarar un modulo"*. Es donde se
  **busca la pieza** que falte: un mount, un hook IA, un endpoint publico, el
  proveedor de calendario.

Un esqueleto de 2.000 lineas no lo copia nadie, y un ejemplo de 800 lineas no
enseña lo que un manifiesto puede declarar.

Desde 2026-09-09 los dos pisan **el mismo trinquete de piel**, que es lo que
impide que dos referencias vuelvan a divergir:

```bash
php modules/_plantilla/tools/plantilla_contract_test.php                        # este esqueleto
php modules/_plantilla/tools/plantilla_contract_test.php modules/modulo-prueba  # el catalogo
```

El suelo comun -cabecera, campo, boton, insignia, seleccionado, paleta,
interpolacion, primitivas en `<script>`, finales de linea y manifiesto- lo pisan
los dos; el suelo propio de cada uno recoge lo que existe para demostrar y el
otro no.

## Verificacion

```bash
php modules/_plantilla/tools/plantilla_contract_test.php   # trinquete estatico
php modules/_plantilla/tools/plantilla_render_test.php     # recorrido completo

# el mismo trinquete, sobre el catalogo de superficie
php modules/_plantilla/tools/plantilla_contract_test.php modules/modulo-prueba
```

El primero lee el fuente: campos, botones, seleccionables, paleta,
interpolacion, primitivas dentro de `<script>`, suelo de adopcion, finales de
linea y manifiesto. El segundo monta SQLite **en memoria**, aplica
`db/install.sqlite.sql` y renderiza listado, alta, edicion, busqueda, filtros,
estado fuera de contrato y feedback. Ninguno toca la base de datos real ni
instancia `GestorModulos`.

> Las cuatro guardas de UI del core (`composer guard:ui`) recorren `views`,
> `src`, `mounts` y `assets/js`; **`modules/` queda fuera** (la del campo lo
> recorre en modo informativo). Por eso el esqueleto trae trinquete propio.
> Si algun dia se anade `modules/_plantilla` al `$scanRoots` de esas guardas,
> pasan: el detector de campos de `plantilla_contract_test.php` usa la MISMA
> expresion regular que `tests/ui_field_handwritten_guard_test.php`.

## Reglas que el codigo aplica y conviene no perder al copiar

1. **La piel sale siempre de una primitiva.** Ni un matiz de Tailwind
   (`bg-slate-100`), ni un `--ds-component-input-*`, ni una altura propia. Si
   falta algo, se amplia la primitiva.
2. **Nunca una clase compuesta por interpolacion.** `'bg-' . $tono` no lo extrae
   Tailwind: el elemento se queda sin piel, sin ningun error, y no lo encuentra
   ni `rg` ni la guarda.
3. **`class` va antes de cualquier isla PHP suelta.** El detector corta la
   etiqueta en el primer `>` fuera de comillas, y el `?>` de una isla suelta es
   uno de ellos: con la isla delante, un campo migrado se cuenta como escrito a
   mano.
4. **Ninguna primitiva dentro de un `<script>` sin imprimirla.**
   `ui_button_classes('primary')` suelto lo lee el navegador como una funcion
   de JavaScript que no existe y mata el bloque entero con un `ReferenceError`.
5. **Una barra `segment` necesita su pista.** Sin `ui-selectable-track` en el
   contenedor, lo seleccionado es blanco sobre blanco.
6. **El toast global es la fuente de verdad.** Las vistas emiten el portador
   `data-action-feedback` y no pintan su propio recuadro.
7. **La vista no comprueba permisos; las acciones si.** El router ya resolvio
   `views[].permissions` antes de incluir la vista.
8. **La entrada primaria se declara una vez.** Esta plantilla usa
   `mounts/sidebar_link.php`, por eso `plantilla_servicios` tiene `menu:false`.
   Si se elimina el mount, la vista puede pasar a `menu:true`; no dejar ambas
   entradas apuntando a la misma vista.

## Adopcion UIX

Segun `modules/STACK_CORE_UI.md`:

- CoreHero: `adopted` en `views/servicios.php` y `views/ajustes.php`.
- CoreList: `adopted` (v2 completo) en `views/servicios.php`.
- CoreForm/CoreAction: `adopted` — via primitiva en `servicios.php`, via partial
  declarativo en `ajustes.php`.
- Primitivas de boton, insignia, campo y seleccionado: `adopted` al 100%.
- Selectores: `adopted` con `data-core-select`.
- Overlays: `adopted` con CorePines Modal; sin `window.confirm()`.
- Excepciones: ninguna.

## Contrato del gestor: lo que se descubrio leyendo `src/Modulos/GestorModulos.php`

Estas reglas las aplica el codigo y no estaban escritas en ningun contrato.
Estan aqui porque el esqueleto las cumple y romperlas falla **en silencio**.

1. **El `id` de vista solo admite `[a-z_]`.** El manifiesto valida
   `/^[a-z0-9_]+$/`, pero `router.php` valida el parametro `view` con
   `/^[a-z_]+$/`: un id con digitos entra en el sidebar y devuelve **HTTP 400**
   en cada peticion. Hay modulos vivos en ese estado.
2. **La clave de permiso de una accion solo admite `[a-z_]`.** El manifiesto
   acepta digitos, pero el sembrado de `module_group_permissions` filtra con
   `/^[a-z_]+\.[a-z_]+$/`: una clave con digitos nunca recibe fila y queda
   denegada para siempre a cualquier grupo no administrador.
3. **`views[].permissions` vacio descarta la vista entera**, y un modulo sin
   ninguna vista valida **desaparece del CRM** sin log ni aviso.
4. **`clickup_show` es un no-op en modulos externos.** `normalizarManifestExterno()`
   no lo copia al manifiesto normalizado, asi que `resolverEnlacesClickupShow()`
   nunca lo ve y siempre cae al reparto por `menu: true`.
5. **`public_endpoints[].file` DEBE empezar por `public/`** — al reves que
   `views`, `actions`, `mounts` y `hooks`, cuyas rutas son relativas a su
   directorio. Corregido en `modules/EXTERNAL_DEV_GUIDE.md` (seccion 3.1),
   `modules/README.md` y `modules/INICIAR_IA.md`, que documentaban lo contrario.
6. **`install.<driver>.sql` es obligatorio.** `instalarModulo()` lo ejecuta en
   modo estricto: si falta el del motor en uso, la instalacion aborta, aunque el
   modulo no tenga tablas.
7. **El troceador de SQL parte por cada `;` de linea**, sin conocer literales ni
   `DELIMITER`. Un `;` dentro de una cadena rompe el fichero en dos sentencias.
8. **Solo se aplican solas las migraciones de `db/migrations/<driver>/*.sql`**,
   ordenadas por nombre. Un `.sql` suelto en `db/` no se aplica nunca.
9. **`icon` de modulo admite guiones; `views[].icon`, no.** Son dos
   normalizadores distintos.
10. **`modules/` esta prohibido por HTTP** (`.htaccess`): un `assets/` dentro del
    modulo no se sirve. Solo `public/` es alcanzable, y por el alias generado.
11. **`hooks/<fichero>.php` debe DEVOLVER un callable**; un punto de montaje
    exige al menos un punto en su nombre, un anclaje de hook no.
12. **`includes/`, `lib/`, `help/` y `assets/` no los lee nadie del core.** Son
    convencion local del modulo; hay que requerirlos a mano.
13. **Un lector usa `GestorModulos::compartido($pdo, $raiz)`.** Cada
    `new GestorModulos(...)` reescanea los manifiestos y reconcilia el registro
    completo. Solo instalar/desinstalar necesita instancia propia.
14. **La cache de manifiestos (300 s) solo vigila** `manifest.json` y los mtimes
    de `views/`, `actions/` y `mounts/`. Un cambio solo en `hooks/`, `public/` o
    `db/` no la invalida.

## Documentacion relacionada

Un desarrollador externo NO tiene acceso a `PROMPTS/`. Lo que necesita esta
ahora dentro de `modules/`:

- `modules/STACK_CORE_UI.md`, seccion "Primitivas de piel del core" — la tabla
  de primitivas, los ejemplos copiables y los cuatro errores que fallan en
  silencio.
- `modules/EXTERNAL_DEV_GUIDE.md`, seccion 3.1 — las reglas del manifiesto que
  el gestor aplica y ningun contrato documentaba.
- `modules/INICIAR_IA.md` / `modules/INICIAR_IA.txt` — puerta de entrada y orden
  de lectura.

Solo para quien SI tiene el core delante:

- `PROMPTS/arquitectura/CONTRATO_CORE_FORM.md` — campos y acciones.
- `PROMPTS/arquitectura/CONTRATO_CORE_LIST_MODULOS.md` — listados desde modulos.
- `PROMPTS/arquitectura/CONTRATO_CORE_HERO.md` — cabecera de superficie.
- `PROMPTS/arquitectura/CONTRATO_CORE_PINES.md` — modales, pestanas y overlays.
- `PROMPTS/arquitectura/REGISTRO_CAPACIDADES.md` — que capacidad reutilizar.
- `modules/EXTERNAL_DEV_GUIDE.md` — contrato de integracion y empaquetado.
- `modules/STACK_CORE_UI.md` — wrappers `window.Core*` disponibles.
