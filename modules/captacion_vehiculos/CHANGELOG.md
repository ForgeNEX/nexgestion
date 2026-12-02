# Changelog · Captación de vehículos

## Sin cambio de versión — 2026-09-25 · menú compartido de exportación

- `includes/export.php::cv_export_menu()` adopta CoreField/CoreSelect nativo para los filtros de periodo y CoreButton compacto para abrir el menú y elegir CSV/Excel/PDF.
- Se conservan `POST`, action/permiso del manifest, filtros ocultos, valores de periodo/formato, destino `_blank`, `hx-boost="false"` y toggles de campos dependientes.
- `tests/captacion_export_menu_ui_contract_test.php` cubre el render, los dos callers y el contrato de actions. PHP lint y prueba focal pasan; auditoría del módulo 640 → 619, sin rebaseline.

## Sin cambio de versión — 2026-09-25 · ranking de comerciales

- `views/ranking.php` adopta CoreField/CoreSelect en exportación y filtros, CoreChoice en `cols[]` y CoreButton en CSV/Excel/PDF. Se corrige el uso incorrecto de `ui_field_label_classes()` como piel de los dos inputs de fecha.
- Se preservan filtros GET, HX-target/swap/trigger/sync, sincronización de filtros tras swaps y action POST `ranking_export` con columnas/formato/permiso intactos.
- `tests/captacion_ranking_ui_contract_test.php` y PHP lint pasan; audit 619 → 597, sin rebaseline.

## Sin cambio de versión — 2026-09-24 · contrato UIX del panel

- El picker de estado/prioridad/rechazo/traspaso usa CorePines y CoreSelect, con inserción segura de valores dinámicos. Filtros adoptan CoreForm/CoreChoice, conmutador kanban/tabla CoreSelectable y barra masiva CoreButton.
- Se conservan nombres y semántica GET, permisos, callbacks, payloads, `cvVista`, y target/swap HTMX; colores de estados configurables no se sustituyen por tonos de presentación.
- Añadido runtime JSDOM del picker y contrato estático de filtros. Panel con cero hallazgos estrictos de campo/botón/seleccionado; auditoría del módulo 675 → 640, sin rebaseline. PHP lint, pruebas runtime/modal, guard JS y diff-check pasan.

## Sin cambio de versión — 2026-09-24 · primitivas del formulario

- `views/form.php` migra sus controles a CoreForm/CoreChoice, acciones estáticas/dinámicas a CoreButton y estados a tonos Theme V2; errores y bloqueos son regiones anunciables.
- Se mantienen alta mínima, preflight, rutas, permisos, IDs, tokens, payloads, HTMX y lógica de duplicados.
- Render SQLite `:memory:`, runtime JSDOM de bloqueo/aviso/archivo/liberada, PHP lint, guarda JavaScript y diff-check pasan. Captación 833 → 675; la vista queda sin paleta detectada y el baseline permanece intacto.

## Sin cambio de versión — 2026-09-23 · UIX del editor de configuración

- `views/config.php` adopta las primitivas de campos, botones, insignias y
  seleccionados; todos los selects estáticos llevan `data-core-select`, y el
  selector de destino creado dinámicamente se monta con `CoreSelect`. La carga
  nativa de un perfil JSON usa la variante `file` del core y conserva la
  alternativa de pegar JSON.
- Se conservan las seis pestañas, preview parcial HTMX, formularios, nombres,
  permisos, acciones, exportaciones, importación, paleta configurable y
  comportamiento destructivo/reordenamiento.
- Añadida prueba de render aislado SQLite in-memory para pestañas y preview.
  Auditoría focal: 347 → 140 (0 campos, 0 botones y 0 seleccionados);
  módulo: 1040 → 833, sin rebaseline. Smoke autenticado/visual pendiente.




## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 71 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **141** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Insignias por tono semántico:** `xx_badge()` y `xx_countdown_chip()` del kit traducen el token de color del catálogo (`emerald`, `amber`, `red`, `indigo`…) a `ui_badge_classes('success'|'warning'|'danger'|'info'|'special'|'neutral', 'soft', 'sm')` mediante `xx_badge_tone()`; el punto de estado hereda el color (`bg-current`). Los catálogos no cambian.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: kit compartido migrado a las primitivas del core.** `includes/ui.php` (`cv_btn`, `cv_input_cls`, `cv_label`) ahora delega en `ui_button_classes()`, `ui_field_classes()` y `ui_field_label_classes()`. El fichero lleva un bloque de *shims* (`if (!function_exists('ui_button_classes'))`) que solo se ejecuta fuera del core (harness de preview) y reproduce la piel anterior; en producción gana la primitiva real.
- **Piel: 42 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **160** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.
- **2 `<script>` inline marcados con `data-fragment-script`** (patrón HTMX-safe de STACK_CORE_UI.md) en `views/` y `mounts/`.
- **Sin ficheros de negocio en el paquete:** `storage/fotos y storage/docs` movida a `modules/_legacy_storage/captacion_vehiculos/` (reversible). El código ya escribía por `app_module_upload_dir('captacion_vehiculos', …)`; la carpeta era resto de seeds/pruebas.
- `db/seed.preview.php` ya no escribe en `storage/` del módulo: usa `app_module_upload_dir()` o un temporal del sistema.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- Hooks IA (`hooks/ai_customer_context.php`): el callable acepta además `$collector` y registra el bloque con `addBlock()` cuando el core lo pasa; conserva el retorno de texto plano.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

Formato: [Keep a Changelog](https://keepachangelog.com/es-ES/1.0.0/).

## Sin cambio de versión — 2026-09-23 · UIX del asistente de importación

- `views/importar.php` normaliza botones, campos, insignias, indicadores de
  estado, superficies y valores dinámicos a primitivas oficiales y roles
  semánticos Theme V2. Se conservan plantilla, aceptación de fichero, pasos,
  revalidación del commit, datos `rows`/`descartadas`/`sync_retiradas`, permisos,
  rutas y destinos HTMX.
- Se añaden contratos estático y de render SQLite in-memory para acciones,
  permisos, payload y presentación.
- Auditoría de la vista: 137 → 0; módulo: 1177 → 1040. Sin rebaseline. Smoke
  autenticado pendiente.

## [Sin publicar] — 2026-08-11

### Añadido
- **MVP staff_mobile para Flutter.** El módulo publica el renderer nativo
  `vehicle_capture_v1`: kanban/tabla, búsqueda, ficha, alta con comprobación de
  duplicados, cambios de estado, reclamación y solicitud de traspaso. Cada
  operación conserva el permiso granular declarado en `manifest.json` y el
  adaptador vuelve a validar propiedad, estado y sesión staff.
- **Actividad operativa en la ficha móvil.** Se añaden contactos estructurados,
  seguimientos con prioridad y acciones para completar o reprogramar. La
  actividad se lee con `capt_ficha.ver`; las mutaciones requieren
  `capt_ficha.editar` y ownership efectivo. Audio y edición completa de la
  ficha quedan fuera de este MVP.

## [Sin publicar] — 2026-08-05

### Añadido
- **Las dos pestañas del panel de métricas son ahora vistas con permiso
  propio.** En Configuración → Módulos → permisos aparecen «Panel · Métricas de
  administración» (`metrica_admin`) y «Panel · Métricas del comercial»
  (`metrica_comercial`), que se conceden por grupo igual que el resto de
  pantallas. Quien tenga solo la de comercial entra directamente en su propio
  panel: no ve la pestaña de Administración, no puede abrirla escribiendo la
  URL, no se le pinta el selector de comercial y el parámetro de la URL que
  elige a otra persona se ignora, de modo que sus métricas nunca se mezclan con
  las de sus compañeros. Quien tenga la de administración ve las dos pestañas,
  la empresa completa y puede revisar a cada comercial por separado. El botón
  «Panel» de Captaciones y del Ranking lleva a la pestaña que cada usuario tiene
  concedida —y desaparece si no tiene ninguna—, y las dos vistas funcionan
  también por URL directa y con F5.
- **El permiso manda se entre por donde se entre.** El panel de métricas se
  sirve también por la vista antigua (`capt_dashboard`, el botón «Panel» de
  siempre): quien conservara ese permiso podía ver las métricas del comercial
  aunque su grupo tuviera «Panel · Métricas del comercial» en NO. Ahora, sin
  ninguna de las dos pantallas concedidas, el panel responde «Sin permiso para
  ver las métricas de captación» venga de donde venga, y el enlace al panel
  individual de un comercial solo se ofrece a quien pueda abrirlo.
- **El aviso de «teléfono ya registrado» sale ahora en todas las vistas.** Hasta
  ahora solo lo veías en la bandeja de Scrapeados; ahora el mismo chip rojo
  «Ya registrado» aparece también en el listado de captaciones, en las tarjetas
  del tablero, en la sección «En archivo», en el listado de archivadas, en la
  cabecera de la ficha y en las listas de la agenda del panel de métricas. Al
  pulsarlo se abre exactamente el mismo aviso de siempre: quién lleva la otra
  captación, desde cuándo, en qué estado está, el vehículo, el portal, el
  último contacto y el acceso directo a esa ficha. La regla es única para todo
  el módulo (otra captación viva, liberada, archivada o en la bandeja, o un
  cliente del CRM con ese número).

### Cambiado
- **Cada comercial ve solo sus captaciones en el listado y en el tablero.** En
  Captaciones (tabla y kanban) un comercial ve únicamente las captaciones que
  da de alta él y las que se le asignan desde Scrapeados; los KPIs de la
  cabecera, el tablero, la sección «En archivo», el aviso de contactos
  duplicados, el acceso a «liberadas sin dueño» y la exportación quedan
  limitados a ese mismo ámbito, de modo que cada uno ve sus propias métricas.
  El administrador sigue viendo las de todos los comerciales y usa el
  desplegable «Comercial» para revisarlos uno a uno (ese desplegable ya no se
  muestra a quien no es administrador).
- **El Panel de captación se separa en dos ámbitos: Administración y
  Comercial.** Administración mide la empresa entera (todos los comerciales) y
  añade lo que solo le importa a dirección: cartera viva del equipo y cómo está
  repartida, captaciones activas sin dueño, bandeja de Scrapeados por repartir,
  traspasos pendientes de aprobar, liberadas sin reclamar, inversión total en
  compras y una tabla del equipo comercial a comercial (carga, nuevas, compras,
  importe, conversión, llamadas, % de contacto, abandono y seguimientos
  vencidos) con acceso directo al panel individual de cada uno. Comercial mide
  a UNA sola persona: todas las tarjetas, listas de agenda, gráficas y enlaces
  salen filtrados por su `comercial_id`, y se añade su operativa propia
  (llamadas y % que le cogen, duración media, WhatsApp, correos, visitas,
  seguimientos completados y pendientes, citas, interesados, contratos,
  descartadas, días medios hasta la compra y su posición y cuota dentro del
  equipo). El administrador alterna entre los dos ámbitos y elige a qué
  comercial mira; quien no es administrador entra directamente en su propio
  panel y no puede ver el de otro cambiando la URL. El periodo seleccionado se
  conserva al cambiar de ámbito y de comercial.

## [1.5.19] — 2026-07-31

### Añadido
- **Los enlaces directos a una ficha vuelven a funcionar.** Hasta ahora, abrir
  por URL una pantalla interna (ficha, formulario, Scrapeados, Configuración…)
  llevaba al Dashboard, así que no servían ni los marcadores ni los enlaces
  compartidos. El panel de Captaciones —que sí es entrada de menú y el CRM sabe
  abrir siempre— hace ahora de puerta: `…?view=capt_panel&ir=ficha&open=12`
  abre esa ficha, `&ir=form` el formulario, y lo mismo con el resto de
  pantallas. Los permisos se siguen comprobando con los de la pantalla real.
- **La dirección de la barra ya es la buena.** Al navegar por el módulo, la URL
  que queda escrita es esa forma que sí se puede recargar, guardar en favoritos
  y pasarle a un compañero (antes se limpiaba al panel para que F5 no acabara en
  el Dashboard, y con ello se perdía el enlace a la ficha). La pestaña abierta
  de la ficha y el bloque de Configuración viajan también en el enlace.
- **Las notificaciones, tareas y eventos de calendario del CRM abren la ficha.**
  Los avisos que el módulo deja fuera (traspasos, liberaciones, archivado,
  primer contacto, seguimientos, citas) llevaban a un enlace que el CRM no sabía
  abrir y terminaban en el Dashboard; ahora apuntan a la ficha correcta.

## [1.5.18] — 2026-07-31

### Corregido
- **CRÍTICO · el control de duplicados podía dar por libre un teléfono que sí
  existía.** Si el servidor respondía con la pantalla en vez de con el
  resultado, el navegador lo interpretaba como «no hay coincidencias» y el Paso
  1 decía «Libre: nadie lo está trabajando». Ahora una respuesta sin lista de
  candidatos **no** se acepta como respuesta: el paso avisa de que no se ha
  podido comprobar y no abre el formulario, porque no comprobar no es lo mismo
  que estar libre. (El motor de detección en sí era correcto: comprobado que
  encuentra el número al 100 % escrito con espacios, guiones o prefijo +34.)
- **Al crear una captación no aparecía ninguna confirmación.** El formulario
  volvía al «Paso 1» vacío y parecía que se hubiera perdido todo, cuando la
  captación **sí quedaba guardada**: la redirección a su ficha viajaba en una
  cabecera que, con la página ya empezada, no se llega a enviar. Ahora, cuando
  eso ocurre, el aviso de éxito y el salto a la ficha van en la propia
  respuesta.
- **Los importes con texto ya no se pierden en silencio.** Escribir letras en
  «Oferta realizada (€)» o en cualquier campo de dinero, número o fecha se
  guardaba en blanco sin decir nada; ahora el campo señala el error y explica
  qué escribir.
- **El teléfono se valida de verdad.** `abc123` se aceptaba como teléfono y
  dejaba la detección de duplicados sin nada con lo que comparar. Ahora se
  rechazan las letras y se exigen los 9 dígitos (los números con prefijo
  internacional siguen admitidos), tanto en el Paso 1 como al guardar.

## [1.5.17] — 2026-07-31

### Añadido
- **Vincular a un cliente ya existente rellena los datos del propietario.**
  Cuando el teléfono coincide con alguien que ya está en Clientes y pulsas
  «Vincular a este cliente», el formulario trae su nombre, teléfonos, email,
  NIF, dirección, población, provincia y código postal: si es esa persona, sus
  datos ya los tiene el CRM y no hay que teclearlos otra vez.
  - Lo que esté **vacío** se rellena solo, y un aviso dice exactamente qué
    campos se han traído.
  - Lo que **ya hayas escrito no se pisa**: si algo no coincide, se te enseña la
    diferencia campo a campo («tienes X, en Clientes consta Y») y decides tú —
    puede que el dato viejo sea el de Clientes.
  - Las diferencias de formato no cuentan como discrepancia: el teléfono que
    disparó la coincidencia («+34 600 11 22 33» frente a «600112233»), el NIF
    con puntos o guiones y el código postal se comparan ya normalizados.
  - Funciona igual en un alta nueva (los datos viajan con el formulario) y en
    una captación ya guardada (se leen de la ficha del cliente en ese momento).

### Corregido
- El nombre del cliente se lee ahora con emparejamiento tolerante de columnas,
  igual que el resto del módulo: instalaciones con `apellido_1`, `Apellido1` o
  `last_name1` ya no perdían apellidos al mostrar de quién se trata.

## [1.5.16] — 2026-07-31

### Corregido
- **Cuando se corta la conexión, el módulo lo dice en cristiano.** Al cambiar el
  estado desde la ficha podía aparecer un `TypeError: Failed to fetch`: la
  petición no llegó a completarse (conexión interrumpida, servidor que cierra
  sin responder o página recargándose), así que **no se sabe si el cambio se
  aplicó**. Ahora el aviso lo explica —«Se ha perdido la conexión y la acción no
  ha llegado a confirmarse; recarga para ver cómo ha quedado»— y la ficha se
  refresca sola para enseñar el estado real. Repetir el cambio es seguro: pedir
  un estado que ya está puesto no hace nada ni duplica el historial.
- **Sin avisos fantasma al salir de la pantalla.** Si la página se estaba
  recargando o cerrando, el navegador cancela las peticiones en vuelo; eso ya no
  se muestra como error.

## [1.5.15] — 2026-07-31

### Cambiado
- **El enlace del anuncio ya no es obligatorio nunca.** Hasta ahora, si la
  plataforma elegida era online (Wallapop, Milanuncios, coches.net, Facebook…),
  el alta se bloqueaba con «La plataforma es online: pega el enlace del
  anuncio». Un propietario puede llegar por cualquier vía —una llamada, un
  conocido, un cartel— sin que exista anuncio que pegar, así que el campo pasa a
  ser recomendado: si lo tienes, sigue siendo el dato más valioso (cuando
  retiran el anuncio es lo único que queda), pero ya no impide guardar.

## [1.5.14] — 2026-07-31

### Corregido
- **El formulario de alta avisaba de un error cada pocos segundos.** Mientras se
  rellenaba una captación nueva aparecía en pantalla —y en la consola— un aviso
  del tipo «HTTP 200 — respuesta no JSON: `<script data-fragment-script=…`». No
  se perdía nada (el borrador se guardaba igual), pero el mensaje asustaba y
  tapaba avisos de verdad. Causa: el core de producción ya ha empezado a enviar
  la página antes de ejecutar la acción, así que el módulo no podía responder en
  el formato JSON limpio y el navegador recibía la pantalla repintada; como el
  guardado del borrador responde **a propósito sin mensaje** (es automático, no
  debe cantar cada latido), no había nada que rescatar de esa respuesta y se
  tomaba por un fallo. Ahora la respuesta de la acción viaja igualmente dentro
  de esa página y el navegador la sabe leer; el guardado automático, además, no
  emite ya ningún aviso: solo actualiza el rótulo «Borrador guardado…».
- **Las acciones rechazadas ahora dicen por qué.** Si el servidor rechaza una
  petición del módulo (sesión caducada, permisos, módulo deshabilitado), la
  respuesta es un mensaje claro en pantalla en vez de una pantalla repintada sin
  explicación.

## [1.5.13] — 2026-07-31

### Corregido
- **CRÍTICO · el alta parecía perder todo el trabajo.** Con el formulario muy
  relleno, «Crear captación» devolvía a «Paso 1 de 2» sin explicar nada y el
  registro no se creaba. La causa no era una pérdida de datos: el guardado
  fallaba en una validación (por ejemplo, plataforma online sin el enlace del
  anuncio) y la vista se repintaba con **el cuerpo del formulario oculto**, así
  que el mensaje de error quedaba dentro de un contenedor invisible. Ahora, si
  el guardado falla, el formulario **nace abierto**, con un aviso arriba del
  todo —«No se ha guardado: revisa estos N datos… lo que ya has escrito sigue
  aquí»— y un enlace por error que abre su sección plegada y lleva el foco al
  campo. Lo tecleado se conserva, como ya ocurría.
- **La importación registraba dos lotes con un solo clic.** Un doble disparo de
  la misma petición creaba un lote con las altas y otro «sin cambios», con
  resultados contradictorios en pantalla (los contactos no se duplicaban, pero
  la auditoría quedaba incoherente). `import_commit` reconoce ahora un envío
  repetido del mismo usuario, mismo fichero y mismo contenido en los últimos 25
  segundos, y devuelve el resultado del primero sin crear otro lote.
- **La bandeja de Scrapeados no se actualizaba tras asignar.** La recarga podía
  quedarse por el camino (una petición de filtros en vuelo la aborta, o el
  servidor responde 503) y la fila y el contador seguían ahí. Ahora se comprueba
  que las filas asignadas hayan desaparecido y, si no, se reintenta.
- **Las tarjetas resumen y el título de la ficha se quedaban con datos viejos**
  tras guardar un bloque (valoración en «—», «Sin matrícula» en el título). La
  cabecera y las tarjetas son ahora una región propia (`partial=cabecera`) que
  se refresca después del bloque; son regiones hermanas, nunca anidadas.
- El título de la ficha mostraba un hueco en blanco cuando la matrícula estaba
  vacía (en vez de «Sin matrícula»).

## [1.5.12] — 2026-07-31

### Cambiado
- Los botones **Ver · Editar · Eliminar** de las tarjetas del kanban pasan a la
  esquina superior derecha de la tarjeta, junto al icono de la plataforma, en
  lugar de ocupar una fila al pie.
- **El paso previo del alta solo pide el teléfono.** Antes pedía nombre y
  teléfono; ahora se limita a comprobar si ese número ya está registrado, que es
  la clave con la que se compara contra captaciones y clientes. Al salir libre,
  el formulario se abre con el teléfono puesto y el foco en el nombre del
  propietario. El servidor sigue exigiendo nombre y teléfono para guardar.

### Corregido
- **Eliminar (o cualquier acción que recargue la lista) devolvía al kanban.** La
  vista elegida se guardaba solo en el navegador (`localStorage`); si éste no
  puede guardarla —modo privado, cuota llena— el fallo se tragaba en silencio y
  cada recarga de la lista volvía al kanban. Ahora el modo de vista viaja
  también en la dirección de la región recargable (`vm=tabla|kanban`), que el
  conmutador sella al pulsarlo, así que **si borras estando en tabla te quedas
  en tabla**. `localStorage` sigue usándose como preferencia entre sesiones.

## [1.5.11] — 2026-07-31

### Corregido
- **Los pasos de la guía señalaban sitios que no correspondían.** Algunas anclas
  existen en la página pero están vacías u ocultas según el momento (el aviso de
  «qué ha pasado con la fila», que lo rellena el JS; la barra de acciones
  masivas; la sección «En archivo»; las liberadas) o viven en otra pestaña
  (ficha y Configuración): el recuadro caía sobre lo que hubiera al lado
  —normalmente la fila de indicadores— y el texto no cuadraba con lo señalado.
  Ahora un paso solo se señala si su ancla **existe, se muestra y ocupa algo**;
  si no, se explica centrado y sin recuadro, como el paso de introducción. No se
  pierde ningún paso: el asistente de importación sigue explicando sus tres
  pasos aunque solo el primero esté en pantalla.
- **Guías revisadas en las nueve secciones.** Los pasos de la ficha y de
  Configuración que describen otra pestaña ahora lo dicen en el propio texto
  («En la pestaña «Contactos y llamadas»…»), para que se entiendan cuando se
  muestran centrados.
- Textos de la guía del panel al día: la tarjeta de duplicados ya no se llama
  «duplicados bloqueados», la tabla explica las columnas de propietario y
  teléfono, y el kanban menciona los botones de ver, editar y eliminar.

## [1.5.10] — 2026-07-31

### Cambiado
- **Panel de Captaciones sin el botón «Importar»**: la importación vive donde
  aterriza lo importado, en **Scrapeados**, que conserva su botón. El resto de
  secciones queda igual.
- **Propietario y teléfono en la tabla, delante de la matrícula.** Dos columnas
  nuevas —ordenables— para identificar al contacto de un vistazo: el nombre
  enlaza a la ficha y muestra debajo población y provincia; el teléfono es
  pulsable para llamar. El propietario deja de repetirse bajo el vehículo.
- **Tarjetas del kanban con propietario, teléfono y acciones.** Cada tarjeta
  muestra el nombre y el teléfono (pulsable) y añade los botones **Ver ficha**,
  **Editar** y **Eliminar**, con los mismos permisos que el menú de la tabla:
  editar solo si la captación es tuya (o eres administrador) y eliminar solo
  para administradores.

## [1.5.9] — 2026-07-31

### Añadido
- **Pop-up de duplicado en los tres puntos de entrada.** Modal rojo bloqueante
  (`cvDupPopup`) que muestra **quién lo gestiona, desde cuándo**, estado,
  vehículo, plataforma y último contacto, con acceso a la ficha existente:
  al **asignar o «Pasar a captación» desde Scrapeados** (comprueba antes de
  hacer nada y no asigna si cancelas), al **dar de alta una captación** (en la
  comprobación previa y mientras tecleas; con nivel de bloqueo no deja
  continuar) y al **convertir el propietario en cliente** (avisa si ya existe un
  cliente con ese teléfono o email y solo actúa si confirmas). Endpoint
  compartido `telefono_check` (permiso `capt_panel.ver`, accesible a todos los
  perfiles que ven captaciones).
- **Contactos duplicados visibles desde el panel.** Aviso rojo sobre el listado
  («Hay N teléfonos repetidos en M captaciones») con botón para verlos, y filtro
  «Solo contactos duplicados». Agrupa por teléfono normalizado sobre todas las
  filas vivas, incluidas archivadas, liberadas y la bandeja de Scrapeados.
- **Sección «Duplicados existentes en los datos»** en Configuración →
  Duplicados: agrupa por teléfono los que ya conviven en la base de datos, con
  enlace a cada ficha, comercial, estado y marca de si está en la bandeja. Hasta
  ahora esa pestaña solo listaba intentos bloqueados, no los duplicados reales.

### Corregido
- **La tarjeta de duplicados del panel no se podía abrir.** Solo era un enlace
  para administradores —y llevaba a Configuración—, así que un comercial no
  tenía forma de ver ningún duplicado. Ahora se llama «Contactos duplicados»,
  cuenta los que de verdad conviven en los datos y la puede pulsar cualquiera
  para filtrar el listado por ellos.

## [1.5.8] — 2026-07-31

### Corregido
- **Recargar (F5) ya no saca al Dashboard.** Las pantallas internas del módulo
  (ficha, formulario, Scrapeados, Configuración…) se navegan por HTMX pero
  dejaban su dirección escrita en la barra, y el shell del core no sabe
  restaurar esas direcciones en una recarga: acababa llevando al Dashboard
  principal. Ahora los enlaces del módulo no escriben en la barra
  (`hx-push-url="false"`) y un guardián en `cv_shared_js()` normaliza la
  dirección a la del panel de Captaciones si algo la ha cambiado —incluida la
  redirección tras guardar (`HX-Location`), que empuja la URL por su cuenta y no
  se puede desactivar por atributo—. Recargar en cualquier punto del módulo
  devuelve al panel de Captaciones en vez de al Dashboard.
  Contrapartida asumida: el botón «atrás» del navegador ya no recorre las
  pantallas internas del módulo, y los enlaces directos a una ficha concreta
  dejan de reflejarse en la barra. El arreglo completo (que una ficha sea
  recargable por su propia URL) corresponde al core.

## [1.5.7] — 2026-07-31

### Cambiado
- **Lo importado se queda en Scrapeados hasta que se reparte.** Hasta ahora las
  filas del scrapper se creaban ya visibles en el panel de Captaciones como
  «Sin asignar», mezcladas con el trabajo real. Ahora, mientras estén pendientes
  de asignar, **no aparecen en el panel, ni en sus KPIs, ni en el dashboard, ni
  en el ranking**, y **el archivado automático no las toca** (nadie las está
  trabajando todavía, así que no tiene sentido archivarlas por inactividad).
  En cuanto se asignan o se pulsa «Pasar a captación», entran en el pipeline con
  normalidad. Condición compartida `cv_sql_no_pendiente()`.
  El **aviso de duplicado sigue viéndolas**: si un teléfono ya está en la
  bandeja, se avisa igual — que es justo para lo que sirve.
- **La ficha vuelve a donde estabas.** Abriendo una captación desde Scrapeados,
  el enlace superior dice **«Scrapeados»** y regresa a la bandeja, en vez de
  llevar al panel de Captaciones (donde esa fila aún no está). Vale tanto por el
  enlace de la bandeja (`from=scrapeados`) como por cualquier otra vía si la
  captación sigue pendiente de asignar.

## [1.5.6] — 2026-07-30

### Añadido
- **Próximas acciones y seguimientos en el Calendario.** El provider del módulo
  proyecta ahora cuatro orígenes: citas y fin de compromiso (ya existían) más la
  **próxima acción** de cada captación viva y los **seguimientos pendientes** de
  `cv_seguimientos`. Los vencidos se distinguen en el título y en
  `extendedProps.kind` (`proxima_accion_vencida`, `seguimiento_vencido`), cada
  evento enlaza a su ficha y se imputa al comercial de la captación
  (`owner_user_id` nulo si no tiene, sin romper). Ids estables por origen
  (`captacion_vehiculos:accion:<id>`, `:seguimiento:<id>`), sin duplicar la fecha
  de las citas, respetando el rango que pide el calendario (por defecto −30/+90
  días) y con un try/catch por bloque: si falta una tabla, el resto sigue saliendo.
- **Deshacer un borrado** (`captacion_restaurar`, solo administrador): el borrado
  siempre fue lógico, pero no había vuelta atrás desde la interfaz. Ahora el
  aviso posterior ofrece «Deshacer» mientras está visible, y la recuperación
  queda auditada y se notifica al comercial.

### Cambiado
- **Liberar deja de ser una acción silenciosa.** La confirmación explica qué
  implica (la captación deja de pertenecer a su comercial, pasa a «Liberada»,
  cualquiera puede reclamarla y vuelve al estado en el que estaba), pide el
  motivo y avisa de que queda en el historial. Tras liberar, un aviso persistente
  cuenta lo ocurrido y, **si la fila ya no encaja con el filtro activo, lo dice y
  explica dónde encontrarla**, con accesos a Ver ficha · Reclamarla · Ver
  liberadas. El panel muestra además un acceso rápido «N liberadas sin dueño».
- **La ficha de una captación liberada lo explica arriba del todo**: cuándo se
  liberó, quién lo hizo, el motivo, a qué estado volverá al reclamarla y el botón
  para reclamarla.
- El aviso de borrado explica que es una baja recuperable y auditada.

### Corregido
- Plural roto («captaciónes») en el recuento del panel.

## [1.5.5] — 2026-07-30

### Corregido
- **«Sin contacto > 7 días» no cuadraba con su propio filtro.** El indicador
  contaba solo captaciones vivas, pero al pulsarlo la lista aplicaba únicamente
  la condición de fecha y colaba compradas, rechazadas y liberadas (el KPI decía
  0 y la lista mostraba 4). El filtro `sc=1` aplica ahora las mismas condiciones
  que el indicador.
- **El kanban perdía captaciones.** Los estados vivos sin columna propia
  (`liberada`, o cualquiera que el administrador oculte del tablero) salían en la
  tabla pero no en el kanban, y la suma de las columnas no cuadraba con el total
  del listado. Se añade la columna de recogida **«Otros estados»**: agrupa esas
  captaciones con su recuento e importe, se abren con un clic y no admite soltar
  tarjetas (no son estados a los que se pueda arrastrar).

### Verificado
- Las 6 métricas del panel (nuevas del mes, activas, compradas del mes con su
  importe, sin contacto > 7 días, a punto de archivarse y duplicados bloqueados)
  contrastadas contra SQL independiente en 4 escenarios de filtros (sin filtros,
  por plataforma, por comercial y por búsqueda) y, en cada una, el número del
  indicador coincide exactamente con las filas que devuelve su filtro al
  pulsarla. Recuentos e importes de las 13 columnas del kanban verificados uno a
  uno, con la suma cuadrando con el total del listado.

## [1.5.4] — 2026-07-30

### Cambiado
- **La plantilla de importación pasa a ser la del scrapper.** «Descargar
  plantilla» entrega ahora un CSV con las 20 cabeceras exactas del robot de
  portales —Portal, ID Anuncio, Título, Enlace, Marca, Modelo, Año, Kilómetros,
  Combustible, Cambio, Potencia (CV), Precio (€), Precio Formato, Precio
  Anterior, Ratio €/Km, Ciudad, Provincia, Tipo Vendedor, Nombre Vendedor,
  Numero— y una fila de ejemplo real. Lo importado con ella entra en la bandeja
  **Scrapeados** sin comercial, para repartirlo desde allí. `Precio Formato` y
  `Ratio €/Km` se aceptan por fidelidad con el robot pero no se guardan.
- La plantilla completa del módulo (que sigue al motor de campos) queda como
  segunda opción en la misma pantalla: `import_template&formato=completa`.

### Añadido
- Botón **«Pasar a captación»** por fila en Scrapeados: el comercial se la queda
  él mismo (`scrapeados_asignar` con `para_mi=1`), entra en su pipeline como
  «Nuevo lead» y se abre la ficha para trabajarla, sin pasar por el desplegable
  de reparto. La acción devuelve `ficha_url` cuando se asigna una sola.

## [1.5.3] — 2026-07-30

### Corregido
- **El ajuste «Exigir la documentación obligatoria» no hacía nada.** El
  interruptor existía en Configuración → Ajustes → Paso a Inventario y se
  guardaba, pero `cv_inventario_faltan()` nunca lo leía: la documentación, el
  justificante de cancelación de cargas y la foto bloqueaban el volcado siempre,
  estuviera marcado o no.

### Cambiado
- **La documentación y la foto dejan de ser obligatorias para pasar el vehículo
  a Inventario** (el ajuste nace desactivado). El preflight solo exige los datos
  imprescindibles del vehículo: matrícula, marca, modelo, año, kilómetros y
  precio final acordado. El papeleo se completa después desde la ficha. Quien
  quiera el comportamiento anterior solo tiene que volver a marcar la casilla en
  Configuración → Ajustes → Paso a Inventario.
- Migración runtime `cv_schema_version = 153`: deja el ajuste desactivado en las
  instalaciones existentes.

## [1.5.2] — 2026-07-30

### Añadido
- **Comprobación previa obligatoria en el alta.** «Nueva captación» abre pidiendo
  solo **nombre y teléfono del propietario** con un botón *Comprobar*; el resto
  del formulario nace oculto (atributo `hidden` del servidor, sin depender de
  Alpine) y el botón Guardar no es alcanzable hasta comprobar. Si el propietario
  ya está registrado sale un **panel rojo** con el comercial que lo gestiona y
  **desde cuándo**, matrícula/marca/modelo, plataforma, estado y último contacto,
  más *Ver ficha existente* y *Solicitar traspaso*. Nivel `bloqueo` no deja
  continuar (forzado solo para administradores); `aviso`/`archivo` permiten
  *Continuar de todas formas* con confirmación registrada. En edición no hay paso
  previo y la detección en vivo mientras se teclea sigue funcionando.
- **Bandeja «Scrapeados»** (`capt_scrapeados`, botón en el panel): lista de las
  captaciones importadas pendientes de repartir con **nombre** (enlace a la ficha
  completa), **teléfono**, **coche** y **fecha de entrada**, más portal, precio,
  provincia y aviso de duplicado. Selección múltiple + selector de comercial →
  **Asignar**: sella comercial y fecha, deja la captación en fase **Nuevo lead**
  del pipeline de ese comercial, audita («Asignada desde Scrapeados») y le
  notifica. Filtros de búsqueda, portal, provincia, rango de fechas y «solo con
  aviso», orden por columnas y paginación.
- **Aviso rojo «Ya registrado» por fila** (`scrapeados_dup`): si el teléfono
  existe en otra captación —viva, archivada o en seguimiento de cualquier
  comercial— o en un cliente del CRM, el chip abre el detalle con quién la
  gestiona, desde cuándo, estado y último contacto. Motor único
  `cv_telefono_registrado()` compartido por el alta, la bandeja y el importador.

### Cambiado
- La importación en modo scrapper **ya no asigna al que importa**: las filas sin
  «Agente Asignado» resoluble se crean con comercial NULL y
  `asignacion_pendiente = 1` y esperan reparto en Scrapeados (el resumen del paso
  3 avisa con enlace). Con agente resoluble se asignan como hasta ahora. Las
  vistas muestran «Sin asignar» cuando no hay comercial.
- Migración runtime `cv_schema_version = 152`: columna `asignacion_pendiente` +
  índice `idx_cv_asig_pend`.

### Corregido
- El paso previo repoblaba vacío tras un guardado rechazado: había que reteclear
  nombre y teléfono. Ahora se precargan desde `old`.
- Si un administrador ocultaba `prop_nombre` o `prop_tel1` del bloque, lo
  comprobado se descartaba en silencio y el alta moría en la validación del
  servidor; ahora viaja en un input de respaldo.
- `scrapeados_asignar` aceptaba un id de comercial inexistente (`cv_user_name()`
  nunca devuelve vacío): ahora valida contra la lista real de usuarios.
- `scrapeados_dup` leía `$_REQUEST` (foto del arranque de la petición) y recibía
  `id=0` en cuanto el router reescribía parámetros.

## [1.5.1] — 2026-07-30

### Cambiado
- **El alta empieza por el propietario y solo exige nombre y teléfono.** El
  formulario abre por el bloque Propietario (ajuste `cv_form_bloque_primero`,
  vaciable para volver al orden puro de Configuración) y los dos campos que
  bloquean el guardado son `prop_nombre` y `prop_tel1`. **Matrícula y plataforma
  pasan a opcionales** en el motor de campos, en `captacion_save` y en la
  importación: un lead de una llamada o del scrapper casi nunca las trae. Se
  siguen validando si vienen rellenas (matrícula incompleta, plataforma
  inexistente, enlace obligatorio en plataforma online), la detección de
  duplicados por teléfono funciona igual sin matrícula y el **preflight de
  Inventario la sigue exigiendo** antes de volcar a Flota.
- `captacion_save` rellena `tipo_adquisicion` con el valor por defecto de la
  lista en las altas, como ya hacía con estado y prioridad: ningún campo con
  valor por defecto puede bloquear un alta mínima.
- Importación: la cabecera imprescindible pasa de «Matrícula» a «Teléfono
  principal» y el commit ya no descarta filas sin matrícula.
- Migración runtime `cv_schema_version = 151`: actualiza los `obligatorio` de
  `cv_campos` en instalaciones existentes y siembra `cv_form_bloque_primero`.
  El administrador puede volver a marcar lo que quiera desde Configuración.

## [1.5.0] — 2026-07-30

CRM de captación con importador del scrapper: el módulo pasa de fichar
captaciones a trabajar el ciclo completo del lead (llamadas, objeciones,
seguimientos, agenda) sincronizado con los anuncios reales de los portales.

### Añadido
- **Importador en modo `scrapper`.** `capt_importar` acepta el CSV del robot de
  Milanuncios / Wallapop / coches.net tal cual (detección automática por
  cabeceras; la fila de grupos y las filas separadoras de portal se saltan
  solas). Parseo tolerante con los datos reales: precios con punto de miles
  (`cv_scrap_precio`), fechas con años corruptos tipo `24/06/0206`
  (`cv_scrap_fecha`), teléfonos con espacios, estados en texto libre
  (`cv_estado_desde_texto`), id de anuncio extraído del enlace
  (`cv_anuncio_id_desde_url`) y comercial resuelto por nombre. «Resultado
  Contacto» crea el contacto, «Notas» la nota y su patrón `CITA:` el
  seguimiento. En este modo el requisito por fila es solo ser identificable
  (enlace, portal+id o teléfono); el modo `plantilla` queda intacto.
- **Sincronización por lotes** (`cv_import_lotes` + `cv_anuncio_eventos`). Al
  reimportar, cada fila se localiza por (plataforma, id) → URL → motor difuso y
  se clasifica nueva / actualizada / sin cambios / ya gestionada / republicada.
  Las gestionadas NUNCA ven pisado estado, comercial ni datos comerciales: solo
  se refresca el snapshot del anuncio, con evento por campo cambiado
  (`precio_baja`/`precio_sube` incluidos). Historial de lotes bajo el paso 1 y
  detalle por lote (`lote_detalle`, HTML o JSON).
- **Retiradas y republicados.** Checkbox «El fichero contiene todos los anuncios
  activos de sus portales»: los anuncios ausentes `cv_scrap_retirado_lotes`
  lotes seguidos pasan a `anuncio_estado = retirado` (aviso al comercial,
  posible vendido) y, si reaparecen, a `republicado` — sin tocar jamás el estado
  comercial. Chips llamativos en la cabecera de la ficha.
- **Registro de llamada completo** en `contacto_save`: duración, objeción
  (lista `objecion` nueva, 17 valores), interés, disponibilidad, precio
  esperado, estado del coche, grabación de audio (streaming seguro con
  `contacto_audio`) y próximo seguimiento en el mismo alta.
- **Seguimientos programados** (`cv_seguimientos` + acciones
  `seguimiento_save` / `seguimiento_completar` / `seguimiento_delete`):
  pendientes con prioridad y vencido en rojo en la ficha; completar admite
  nueva fecha (queda `reprogramado` y se encadena el siguiente). Helpers de
  dominio `cv_seguimiento_crear/completar`, `cv_seguimientos_pendientes` y
  `cv_seguimientos_agenda`.
- **Agenda del día en el dashboard**: seguimientos de hoy, vencidos, leads
  olvidados (`cv_lead_olvidado_dias`), rachas de no contesta
  (`cv_nocontesta_max`), bajadas de precio, retirados sin gestionar y
  republicados. Gráficas nuevas: distribución de objeciones, embudo del
  pipeline y conversión por plataforma. El widget del Dashboard del core suma
  «Seguimientos hoy/vencidos» y «Bajadas de precio 7d».
- **Ranking con actividad comercial**: llamadas, contestadas, % contacto,
  WhatsApps, emails, seguimientos hechos, interesados, citas, contratos
  firmados y duración media de llamada (mm:ss), además de las 13 columnas
  clásicas. La exportación CSV/Excel/PDF incluye las 23 columnas con selección.
- **Pipeline comercial**: estados no-sistema `pendiente_llamada`, `no_contesta`,
  `interesado`, `seguimiento` y `contrato_firmado`, con re-etiquetado del
  pipeline (Nuevo lead → Contactado → … → Vehículo comprado) que respeta los
  renombres previos del administrador. `cv_estado_cambiar()` centraliza todo
  cambio de estado (UPDATE + auditoría + «Cierre de compra» + touch), venga de
  la acción, del importador o de los seguimientos.
- **Mini-timeline** en la pestaña Resumen de la ficha (contactos, cambios de
  estado, eventos del anuncio y seguimientos completados en orden cronológico
  inverso) y contexto de IA enriquecido (objeciones, interés, seguimientos,
  racha, eventos del anuncio, oferta y comisión).
- **Migración runtime `cv_schema_ensure()`** (marca `cv_schema_version = 150`):
  añade en instalaciones existentes las 19 columnas de anuncio/propietario/
  valoración de `cv_captaciones`, las 11 de llamada de `cv_contactos`, las 3
  tablas nuevas, los maestros (`objecion`, `interes`, `idioma`, estados nuevos)
  y los ajustes `cv_scrap_retirado_lotes`, `cv_lead_olvidado_dias` y
  `cv_nocontesta_max`. Idempotente y sin DDL dentro de transacción.

### Corregido
- **Las métricas «Contratos firmados» y el embudo del pipeline no contaban los
  cambios de estado reales.** `cv_estado_cambiar()` audita con la ETIQUETA
  legible del estado («Contrato firmado»), pero el ranking, su exportación y el
  embudo del dashboard filtraban `cv_auditoria.valor_nuevo` solo por la clave
  (`contrato_firmado`): únicamente contaban filas sembradas a mano. Los tres
  consumidores aceptan ahora la clave O la etiqueta actual del estado.
- `actions/ranking_export.php` llevaba la copia de `cv_ranking_datos()` sin las
  métricas de actividad de la 1.5.0: pantalla y exportación mostraban números
  distintos. Copia resincronizada (misma agregación, mismos criterios) y las 10
  columnas nuevas añadidas al mapa de exportación en el orden de la vista.

## [1.4.4] — 2026-07-30

### Corregido
- **Falso «There is no active transaction» al pasar a Inventario.** La primera
  llamada del request a `fl_now()` (dentro de la transacción del volcado, vía
  `fl_fuente_touch`/`fl_historial_log`) resolvía la zona horaria con
  `fl_settings_ensure()`, que lanzaba un `CREATE TABLE IF NOT EXISTS` — y en
  MySQL cualquier DDL hace COMMIT implícito aunque la tabla ya exista. La
  transacción moría, el resto del volcado se escribía en autocommit (por eso el
  vehículo SÍ aparecía en el inventario) y el `commit()` final reventaba;
  además el catch borraba las fotos y documentos recién copiados, dejando filas
  apuntando a ficheros inexistentes. Triple arreglo: `fl_settings_ensure` y
  `cv_settings_ensure` sondean ahora la tabla con un SELECT (sin DDL) y nunca
  crean tabla dentro de una transacción; `inventario_push` calienta `fl_now()`
  ANTES de abrir la transacción; y su catch verifica si el trabajo quedó
  persistido antes de borrar ficheros o dar por fallido el volcado.
- **El primer apellido se perdía al crear el contacto en Clientes** cuando el
  core nombra la pareja de apellidos `last_name1`/`last_name2`: la lista de
  candidatas solo contemplaba `last_name`/`apellido1`… y, sin columna casada
  para el primer apellido, la palabra central del nombre («Javier Ruiz Ortega»
  → Ruiz) no se escribía en ninguna parte. Añadidas las variantes numeradas
  (`last_name1`, `surname1`, `first_surname`, `surname2`) al mapeo y al nombre
  visible (`cv_client_nombre_fila`), y red de seguridad: si solo existe columna
  de segundo apellido, los dos apellidos van juntos en ella antes que perder
  uno.

## [1.4.3] — 2026-07-30

### Corregido
- **Fechas a mano, segundo asalto.** Con el idioma ya registrado (1.4.1), el
  calendario del core arranca bien, pero al escribir la fecha su propio blur la
  re-parsea con el formato que él tenga configurado y, si no la entiende,
  REVIERTE al valor anterior en silencio — el síntoma pasó de «se guarda vacío»
  a «vuelve al original». Ahora el módulo captura la salida del campo ANTES que
  el calendario y aplica él mismo la fecha tecleada si es válida (20/11/2026,
  20-11-2026, 20.11.2026 o 2026-11-20), tanto si el calendario está sobre el
  propio campo como sobre su campo visible.
- **El error «handleSidebarRevalidate has already been declared» al abrir la
  ficha del cliente lo provocaba nuestro enlace**: «Ver en Clientes» cargaba por
  HTMX, dentro de `#main-content`, una página COMPLETA del core (`admin.php`),
  reinyectando los `<script>` de su layout. Los enlaces a páginas del core van
  ahora con navegación real (regla general: solo las vistas del propio módulo se
  cargan por HTMX). El arreglo de fondo sigue siendo del core —proteger ese
  script del layout frente a la doble declaración—, pero el módulo ya no lo
  dispara.

### Añadido
- `cliente_convertir` devuelve ahora `columnas_tabla` y `columnas_vacias`: el
  esquema real de la tabla de Clientes de la instalación y qué columnas quedaron
  sin rellenar, para diagnosticar en el acto cualquier hueco en la ficha sin
  adivinar nombres de columna.

## [1.4.2] — 2026-07-30

### Corregido
- **La pestaña Resumen mostraba dos secciones «Seguimiento».** Una era el bloque
  configurable del motor de campos (editable, con comercial, estado, prioridad,
  próxima acción y notas) y la otra un panel estático que repetía la próxima
  acción y las notas sin poder editarlas. Se retira el panel duplicado y queda
  solo el bloque editable; lo único que aportaba en exclusiva —el último
  contacto y la cuenta atrás del archivado automático— se conserva en la tarjeta
  «Último contacto» de las tarjetas resumen (p. ej. «Contactado · se archiva en
  45 d»).

## [1.4.1] — 2026-07-30

### Corregido
- **Causa raíz de las fechas que se perdían al escribirlas a mano: el calendario
  del core.** El shell monta flatpickr sobre los campos de fecha pidiendo el
  idioma «es»; en las instalaciones donde ese paquete de idioma no está cargado,
  flatpickr lanza `invalid locale es` (visible en la consola) y deja la
  inicialización a medias: lo tecleado se queda en el campo visible pero nunca
  llega al campo real que viaja con el formulario. El módulo registra ahora el
  idioma español de flatpickr si falta (idempotente, no toca nada si ya existe)
  y, como red extra, si detecta un calendario con texto válido `dd/mm/aaaa` y el
  campo real vacío, sincroniza el valor a mano al salir del campo.
- **El mapeo al crear el cliente ahora empareja columnas por forma normalizada**
  (minúsculas, sin guiones ni guiones bajos): instalaciones con `apellido_1`,
  `apellido_2`, `dni_nie` o `codigoPostal` no casaban con ningún candidato y esos
  datos quedaban vacíos aunque la columna existiera. Verificado con el caso
  reportado: «María López Fernández» → Nombre=María, apellido_1=López,
  apellido_2=Fernández, dni_nie=12345678Z y codigoPostal=41004 extraído de la
  dirección.

## [1.4.0] — 2026-07-30

### Corregido
- **El volcado a Inventario reventaba con `Unknown column 'fecha_matriculacion'`.**
  Ocurría en instalaciones donde no se había ejecutado la migración de `flota`
  (en producción el install no se vuelve a lanzar). Ya no depende de que nadie se
  acuerde: antes de insertar se leen las columnas reales de `fl_vehiculos` y las
  que falten **se crean solas**. Si no se pudieran crear (por permisos), el
  vehículo se crea igualmente con los datos que caben y se avisa, enumerando lo
  que no se ha podido copiar y la migración a ejecutar; la comprobación previa lo
  advierte ya antes de confirmar. Verificado dejando la tabla con 33 columnas: el
  volcado la dejó en 68 y terminó correctamente.
- **Las fechas escritas a mano se perdían sin avisar.** En un campo de fecha, el
  navegador deja el valor vacío mientras lo tecleado no forme una fecha válida:
  se guardaba nulo y la ficha volvía con «—» tras decir «Bloque guardado». Ahora
  el navegador no deja enviar una fecha a medias (error junto al campo) y el
  servidor acepta también el formato español `dd/mm/aaaa`; si recibe algo que no
  entiende **devuelve error y conserva el valor anterior** en vez de vaciarlo.
- **Datos perdidos al crear el cliente.** El alta escribía el nombre completo en
  una sola columna aunque la instalación tuviera nombre y apellidos separados, el
  documento solo en `nif`, y no copiaba ni el segundo teléfono ni el código
  postal. Ahora parte el nombre en nombre / primer apellido / segundo apellido
  respetando las partículas, escribe el documento en todas las variantes que
  existan (`dni`, `nie`, `documento`, `cif`…), coloca el segundo teléfono en la
  primera columna libre y extrae el código postal de la dirección. La lista de
  columnas escritas que se devuelve y se audita se construye ahora a partir del
  INSERT realmente ejecutado: no puede afirmar que rellenó algo que no rellenó.
- **«Ver en Clientes» abría el listado en vez de la ficha**: faltaba `modo=detalle`
  en la URL. Centralizado en `cv_cliente_url()`.
- **Ruido en el historial**: reguardar un bloque sin cambiar nada generaba
  entradas porque los valores se comparaban como texto (`12500.00` ≠ `12500`).
  Ahora se comparan según el tipo del campo: importes como números, sí/no como
  booleanos y fechas por su día.
- Red de seguridad en las pestañas de la ficha para el caso reportado de
  «Historial» sin respuesta al clic: si el enlace no llega a estar gobernado por
  HTMX, la pestaña se carga igualmente en lugar de provocar una navegación que el
  core desvía a otra pantalla.

### Cambiado
- **Cerrar una captación como «Comprada» exige ahora el precio final acordado.**
  Si falta, se pide en el momento sin salir de la ficha. Evita compras cerradas
  sin importe, que no sumaban en el Ranking ni en el Panel. Las captaciones ya
  cerradas sin precio siguen sin sumar hasta que se les rellene.

## [1.3.1] — 2026-07-30

### Corregido
- **El volcado a Inventario ya no depende de que alguien recuerde migrar.** En
  instalaciones donde `flota` no tenía todavía las 35 columnas nuevas, el push
  reventaba con «Unknown column 'fecha_matriculacion' in 'INSERT INTO'». Ahora
  se leen las columnas REALES de `fl_vehiculos`, se crean automáticamente las
  que falten (`ALTER TABLE`, una a una e idempotente, con traza en el log del
  servidor) y, si alguna no se puede crear (usuario de BD sin permiso de
  ALTER), **el vehículo se crea igualmente** con los datos que caben y la
  respuesta y la auditoría dicen cuáles no se pudieron copiar y qué migración
  ejecutar. La pantalla de confirmación lo avisa antes (`columnas_faltantes`).
  Funciones nuevas en `includes/inventario_map.php`: `cv_flota_columnas()`,
  `cv_flota_asegurar_columnas()`, `cv_flota_columnas_definicion()`.
- **«Pasar a Clientes» ya no pierde datos.** `cv_clients_fila_construir()`
  detecta las tablas con nombre y apellidos SEPARADOS y parte el nombre
  completo respetando las partículas («María de la Fuente Ríos» → María /
  de la Fuente / Ríos), rellenando además la columna de nombre completo si
  existe; escribe el documento de identidad en TODAS las variantes presentes
  (`nif`, `dni`, `nie`, `documento`, `cif`…), el segundo teléfono en la primera
  columna libre (`telefono2`, `movil`, `celular`…) y extrae el código postal de
  la dirección cuando no viene suelto. La lista de columnas auditada es la del
  INSERT realmente ejecutado y el mensaje de éxito resume qué se copió.
- **«Ver en Clientes» abre la ficha, no el listado.** Nuevo helper
  `cv_cliente_url()` (`admin.php?view=clientes&modo=detalle&id=N&tab=vista_general`),
  devuelto como `cliente_url` por `cliente_convertir`, `cliente_vincular`,
  `cliente_buscar` y `dup_check`.

## [1.3.0] — 2026-07-29

### Añadido
- **Volcado completo a Inventario.** `flota` incorpora 35 columnas nuevas con los
  mismos nombres y las mismas claves de desplegable que la captación (situación
  legal, ITV, cargas, propietarios, uso anterior, llaves y equipamiento, estado
  físico y mecánico, averías y observaciones) más `captacion_id`. El volcado ya
  no apelotona nada en «notas»: **49 campos viajan uno a uno a su columna**, y la
  pantalla de confirmación muestra exactamente ese mapeo. El mapa vive en un
  único sitio, `includes/inventario_map.php`, compartido por la comprobación
  previa y el volcado, para que la pantalla no pueda prometer algo distinto de lo
  que luego se escribe. Desde el vehículo se vuelve a la captación de origen.
- **Ajuste «Exigir la documentación obligatoria antes de pasar a Inventario»**
  (`cv_inventario_exigir_docs`, Configuración → Ajustes generales). Desactivado,
  el volcado solo comprueba matrícula, marca, modelo, año, kilómetros y precio
  acordado, de modo que la ficha puede pasar a Inventario con la documentación a
  medias.
- **Botón «Crear cliente con estos datos»** en el formulario, cuando la
  comprobación en vivo detecta que ese teléfono todavía no está en Clientes.
- **Guías al día**: la de la ficha explica la edición por bloques, el paso a
  Inventario y el paso a Clientes; la de Configuración, el ajuste de
  documentación; y el formulario estrena guía propia (control de duplicados,
  vínculo con Clientes, borrador automático y reglas de guardado).

### Corregido
- **El contacto creado en Clientes podía no aparecer en el listado.** El alta
  detectaba los nombres de columna pero no su tipo, nulabilidad ni valor por
  defecto: en un core con columnas de propiedad del registro, estado o borrado
  lógico, el contacto se creaba con todas ellas a NULL y quedaba filtrado fuera
  del listado; y una columna obligatoria sin valor por defecto hacía fallar el
  INSERT con un mensaje genérico. Ahora se lee el esquema real y se rellenan
  propiedad, estado, borrado lógico, tipo, origen, fechas y cualquier columna
  obligatoria suelta; si el motor rechaza el alta, se devuelve su mensaje literal
  y las columnas que se intentaron escribir.
- Misma raíz, tres fallos más: la búsqueda de cliente por teléfono consultaba una
  columna `phone` fija (donde se llamara distinto, la excepción se tragaba y **se
  creaban duplicados**), el nombre del cliente se leía igual de rígido, y el
  autocompletado no encontraba teléfonos guardados con espacios.
- `fl_combustibles()` no contemplaba `hibrido_enchufable` ni `gnc`, claves
  válidas en captación: ese dato se perdía al volcar.

## [1.2.0] — 2026-07-29

### Añadido
- **Ajuste «Exigir la documentación obligatoria antes de pasar un vehículo a
  Inventario» (`cv_inventario_exigir_docs`, por defecto `1`)**, en
  *Configuración → Ajustes generales*. Al desactivarlo, el volcado a Inventario
  solo comprueba los datos imprescindibles del vehículo (matrícula, marca,
  modelo, año, kilómetros y precio acordado) y la ficha puede pasar a Inventario
  con la documentación a medias, para completarla después.
- **Botón «Crear cliente con estos datos» en el formulario de captación.**
  Mientras se teclea, si el teléfono del propietario no corresponde a ningún
  contacto de Clientes, el panel de comprobaciones lo dice y ofrece darlo de alta
  al momento (llama a `cliente_convertir`). En un alta todavía sin guardar avisa
  de que el contacto se crea desde la ficha en cuanto se guarde la captación.
- `dup_check` devuelve `cliente_buscado`: distingue «no está en Clientes» de «no
  se ha podido comprobar porque aún no hay teléfono».
- La respuesta de `cliente_convertir` incluye `columnas_escritas` (columna y
  motivo) y la fila `cliente` releída de la base de datos, para poder
  diagnosticar el alta desde la propia pantalla.

### Corregido
- **«Le doy a crear nuevo cliente y no se crea en el módulo de Clientes».** El
  alta escribía solo `name/phone/email/…`: en los cores cuya tabla `clients`
  tiene columnas de propiedad del registro (`user_id`, `owner_id`,
  `assigned_to`, `responsable_id`, `agente_id`, `comercial_id`, `created_by`…),
  de estado (`estado`, `status`, `activo`, `is_active`, `enabled`) o de borrado
  lógico, el contacto se creaba con todas ellas a NULL y **no aparecía en el
  listado de Clientes**; y si alguna columna era `NOT NULL` sin valor por
  defecto, el INSERT fallaba. Ahora se lee el esquema real de la tabla —nombre,
  tipo, si admite NULL y valor por defecto (`PRAGMA table_info` en SQLite,
  `SHOW COLUMNS` en MySQL)— y se rellenan propiedad, estado activo (1 o
  `'activo'` según el tipo, o el valor del ENUM), borrado lógico explícito,
  tipo («Propietario de vehículo / proveedor»), origen («Captación de
  vehículos»), fechas y **toda columna obligatoria que quedara suelta**, con un
  valor neutro según su tipo.
- Si el motor rechaza el alta, se devuelve **su mensaje literal** y la lista de
  columnas que se intentaron escribir, en vez de un «no se pudo crear» genérico.
  Si la fila no se puede releer después del INSERT, tampoco se da por buena.
- La detección de «este teléfono ya es cliente» (`cv_cliente_por_telefono`) ya no
  presupone que la columna se llame `phone`: usa todas las columnas de teléfono
  que la tabla tenga (`telefono`, `movil`, `tel2`…). Igual `cv_client_name()` y
  el autocompletado con la columna de nombre.
- `cliente_vincular` rechaza vincular un contacto dado de baja en Clientes
  (borrado lógico detectado sobre las columnas que existan de verdad).

## [1.1.0] — 2026-07-29

### Añadido
- **Edición en línea de todos los datos desde la propia ficha.** Cada bloque
  (Origen del anuncio, Ubicación, Propietario, Identificación del vehículo,
  Situación legal, Equipamiento, Estado físico, Valoración, Compromiso y
  Seguimiento) tiene su botón **Editar** en la cabecera: convierte solo ese
  bloque en formulario —mismos campos, mismo orden y mismos condicionales que
  el alta, incluidos los campos personalizados— y al guardar vuelve a modo
  lectura sin recargar la ficha ni perder la posición de la pantalla.
  Acción nueva `ficha_bloque_save` (`capt_ficha.editar`).
- El guardado en línea aplica **las mismas reglas que el alta**: solo escribe
  los campos de ese bloque (el resto se descarta aunque venga en la petición),
  valida los obligatorios, normaliza matrícula, bastidor, teléfonos, nombre y
  email, **vuelve a comprobar duplicados y bloquea** si coincide con una
  captación viva de otro comercial, recalcula la fecha límite del compromiso, y
  anota cada cambio en el historial con valor anterior y nuevo.
- Solo aparece para quien puede editar la captación (comercial asignado o
  administrador) y nunca sobre una captación archivada.

### Notas
- Adjuntos, fotos, documentos, contactos y notas siguen gestionándose desde sus
  propias pestañas, que ya tienen su editor; los campos de tipo archivo o imagen
  se muestran pero no se guardan desde aquí, igual que en el formulario de alta.
- `comercial_id` y la fecha de asignación no se tocan en línea: la propiedad del
  registro se cambia con «Reasignar», que exige motivo y notifica a ambos.

## [1.0.5] — 2026-07-29

### Corregido
- **El margen estimado en vivo salía multiplicado por 100.** Con 9.800 de venta,
  7.800 de compra y 1.200 de costes mostraba «80.000,00 €» en lugar de «800,00 €».
  Los tres campos son `<input type="number">`, cuyo `value` llega siempre en
  formato máquina («9800.00»), pero el lector de importes borraba todos los
  puntos dando por hecho que eran separadores de miles. El porcentaje sí salía
  correcto —es un cociente y el factor se cancelaba—, lo que disimulaba el fallo.
  Ahora se lee el valor numérico real del campo (`valueAsNumber`) y el conversor
  de texto acepta indistintamente `1.234,56`, `1234,56`, `1234.56` y `1,234.56`,
  decidiendo el decimal por el último separador. Probado con diez casos.

## [1.0.4] — 2026-07-29

### Corregido
- **Los avisos del módulo eran invisibles, y por eso los botones parecían «no
  hacer nada».** `cvToast()` se limitaba a lanzar el evento `cp-toast` al shell
  del core; si el shell no lo escucha o la pantalla no monta su contenedor de
  avisos, no se pintaba nada — ni los éxitos ni los errores. Un fallo con
  mensaje claro del servidor (permisos, validación, respuesta inesperada) se
  perdía por completo. Ahora se avisa al shell y, si nadie pinta nada en 120 ms,
  el módulo pinta su propio aviso, con cierre manual y con más tiempo en
  pantalla para los errores. **Ningún mensaje se pierde.**
- «Crear el cliente» exigía el permiso `capt_ficha.crear`; un grupo con permiso
  de edición sobre la ficha veía el botón y recibía «Permisos insuficientes»
  (invisible, por lo anterior). Ahora vale «crear» o «editar», el mismo criterio
  que el resto de acciones de la ficha.

## [1.0.3] — 2026-07-29

### Corregido
- **Los avisos `session_start(): Session cannot be started after headers have
  already been sent` ya no ensucian la pantalla.** Aparecían repetidos entre los
  bloques del formulario porque el usuario autenticado se consultaba al core una
  vez por bloque (cada ⚙️ llama a `cv_es_admin()`), y el `session_start()` de
  `auth.php` imprime su aviso en cada llamada. Ahora `cv_current_user()` y
  `cv_es_admin()` se resuelven **una sola vez por petición**; si la sesión aún no
  está abierta y no se ha enviado nada, se abre antes de preguntar; y queda un
  filtro que descarta **ese aviso concreto** del core (cualquier otro error o
  aviso sigue su curso intacto). El arreglo de raíz sigue siendo del core: mover
  su `session_start()` al principio del arranque.

### Cambiado
- «Pasar a inventario» con la captación aún sin cerrar ya no responde con un
  aviso sin salida: abre el diálogo, explica el requisito indicando en qué estado
  está la captación y ofrece **«Marcar como comprada y continuar»**, que cierra
  la compra y repite la comprobación sin salir de la pantalla. El requisito de
  estado no se relaja: solo deja de ser un callejón sin salida.

## [1.0.2] — 2026-07-29

### Añadido
- **Botón «Pasar a Clientes»** en la cabecera de la ficha, junto a «Pasar a
  inventario». Muestra los datos del propietario que se van a copiar (nombre,
  teléfonos, email, NIF, dirección, población y tipo), crea el contacto en
  Clientes y guarda el vínculo. Si ya existe un cliente con ese teléfono no
  duplica: enlaza el existente. Una vez vinculado, el botón pasa a ser «Ver en
  Clientes» y lleva a su ficha.

### Corregido
- **«Pasar a inventario» no hacía nada visible.** El botón lanzaba un `hx-get`
  contra `#main-content`, pero la acción responde JSON, así que htmx volvía a
  pintar la misma ficha y no aparecía ninguna confirmación. Ahora el botón pide
  la comprobación previa por JSON y presenta un diálogo con el resultado: si
  falta algo, la lista de requisitos incompletos; si está todo, la
  **confirmación a dos columnas** (campo → valor que se copia) con el recuento
  de fotos y documentos y el aviso de qué campos quedan vacíos para rellenar en
  Inventario. Al confirmar se crea el vehículo y se ofrece abrirlo. El botón de
  confirmar se bloquea mientras se procesa, para que un doble clic no intente
  volcar dos veces.
- La cabecera distingue ahora los tres casos: sin Inventario instalado, captación
  aún no comprada, y **captación ya volcada** (enlace directo «Ver en Inventario»
  con la fecha del volcado en el tooltip).

## [1.0.1] — 2026-07-29

### Corregido
- **El botón «Cancelar»/«Cerrar» de los modales de la ficha no cerraba el
  diálogo.** El atributo `hidden` perdía frente a la clase `flex` de Tailwind
  (una clase del autor pesa más que el `display:none` de la hoja del navegador),
  así que ocultar el modal por JS no tenía efecto. Añadida en `includes/ui.php`
  una regla que hace ganar a `hidden` dentro del módulo.
- **Aviso repetido `session_start(): Session cannot be started after headers
  have already been sent`.** `includes/helpers.php` y `actions/_guard.php`
  cargaban `db.php`, `helpers.php`, `auth.php` y `GestorModulos` con
  `require_once`; si el core ya los había incluido por una ruta que resuelve
  distinto (enlaces simbólicos o cwd diferente), `require_once` no lo detecta y
  `auth.php` se volvía a ejecutar con la página ya iniciada. Ahora cada
  dependencia se carga solo si falta de verdad, comprobando un símbolo que ella
  define.
- Mitigado el fatal del shell del core `handleSidebarRevalidate has already been
  declared` (que HTMX muestra como `Failed to execute 'insertBefore'`) activando
  `htmx.config.refreshOnHistoryMiss`, igual que en `gob_base`. **El arreglo
  definitivo corresponde al core**: ese script del layout debe envolverse en un
  IIFE o declararse como `window.x = window.x || …`; mientras tanto el módulo
  evita el escenario que lo dispara (history-MISS que reinyecta los scripts del
  layout).
- El barrido de archivado automático ya no alcanza a las captaciones
  **liberadas**: el archivado existe para desbloquear registros retenidos por un
  comercial, y una liberada no está retenida por nadie.
- `contacto_save` interpretaba `id` como identificador del contacto, mientras que
  en el resto del módulo `id` es siempre la captación; ahora acepta `contacto_id`
  e ignora un `id` que coincida con la captación.
- Añadido el índice único que faltaba en `cv_doc_items(clave)`: sin él, el
  `INSERT IGNORE` del install re-sembraba el checklist en cada petición e
  inflaba el progreso de documentación y los avisos previos al volcado.
- Repuestas `cv_days_until()` y `cv_crm_modules()`, y corregido `cv_opt_badge()`,
  que leía una clave de color inexistente; añadidos los tonos `cyan`, `pink` y
  `zinc` a la paleta.

## [1.0.0] — 2026-07-29

Primera entrega del módulo.

### Añadido
- **Captaciones** (`capt_panel`): listado dual kanban ⇄ tabla con KPIs clicables,
  búsqueda en tiempo real (matrícula, teléfono, propietario, marca y modelo),
  filtros completos, orden por columna, paginación, acciones masivas y
  exportación a CSV, Excel y PDF por mes, año, rango, filtros activos o comercial.
- **Bloqueo de captación**: propiedad del registro por comercial con fecha de
  asignación visible, visibilidad total en solo lectura para el resto,
  solicitud de traspaso, reasignación y liberación por parte del administrador,
  y reclamación de captaciones liberadas.
- **Detección inteligente de duplicados**: normalización de teléfonos, matrículas
  (incluidas confusiones 0/O, 1/I, 8/B, 5/S, 2/Z), bastidor, nombres, email y URL
  del anuncio; bloqueo por encima del umbral configurable, aviso de posible
  duplicado con confirmación explícita registrada, y registro de todos los
  intentos.
- **Archivado automático por inactividad**: umbral global y por estado, preaviso,
  «Mantener activa» limitado, archivado manual con motivo, vista de archivo con
  sus propios filtros y exportación, y reactivación con traza completa. El
  archivo sigue apareciendo en búsquedas y en el control de duplicados.
- **Ficha de captación** por pestañas: resumen, vehículo, propietario,
  documentación con checklist y barra de progreso, valoración con margen en vivo,
  compromiso con cuenta atrás de colores, contactos y llamadas, fotos por
  categorías, notas e historial de auditoría inmutable.
- **Volcado a Inventario**: validación previa de requisitos mínimos, pantalla de
  confirmación a dos columnas, creación del vehículo en `flota` con fotos y
  documentos, y enlace bidireccional permanente.
- **Panel de métricas** (`capt_dashboard`) y **ranking de comerciales**
  (`capt_ranking`) con exportación.
- **Importación masiva** desde CSV/Excel con plantilla descargable y control de
  duplicados previo a la inserción.
- **Editor de configuración** (`capt_config`, solo administrador): campos,
  bloques y pestañas (crear, renombrar, ocultar, borrar con doble aviso,
  reordenar y mover), desplegables con color e icono, checklist de documentación,
  ajustes generales, perfiles de configuración exportables e importables, panel
  de duplicados detectados e historial de cambios de configuración.
- Integraciones con Clientes, Calendario, Tareas, Medios, Notificaciones y el
  contexto de IA del core; mounts de sidebar, widget de escritorio, panel de
  cliente y botón de configuración; endpoint público de estado.
