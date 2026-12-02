# CHANGELOG · gestor_rrss




## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 77 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **95** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 19 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **153** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/aprobar.php`, `public/invite.php`, `public/status.php`, `public/webhook.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- Hooks IA (`hooks/ai_customer_block.php`): el fichero **devuelve un callable** `(int $id, $collector)` como exige el core (EXTERNAL_DEV_GUIDE §3.1); registra el bloque con `$collector->addBlock()` cuando existe y devuelve el texto plano. Antes hacía `echo`/`return` a nivel de fichero, que el core no recoge. Mismo contenido de negocio.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## 1.0.4 — 2026-07-26

- **Las confirmaciones ya no se quedaban a medias.** Tras publicar el modal propio
  seguían apareciendo diálogos nativos en algunas acciones (desconectar cuenta,
  eliminar marca, publicar ahora) mientras otras sí usaban el modal. El marcado de
  todas era idéntico: la causa era el guard del JavaScript compartido
  (`if (window.__grSharedInit) return;`). Como el CRM es una shell que no se
  recarga al navegar, la **primera** versión del script cargada en la sesión se
  quedaba registrada para siempre y los manejadores antiguos seguían vivos hasta
  que el usuario recargaba a mano. El guard pasa a ser **versionado**: cuando llega
  una versión distinta se desmontan los manejadores anteriores y se registran los
  nuevos, sin duplicarlos. Cualquier cambio futuro del shell surte efecto en la
  siguiente navegación, sin recargar.
- **La lista se refresca al crear.** Tras dar de alta un webhook o una regla, el
  aviso de éxito aparecía pero la lista no se actualizaba. El refresco es ahora
  inmediato (antes esperaba 350 ms), conserva la sub-pestaña activa y añade un
  parámetro único para que ninguna respuesta cacheada devuelva la lista anterior.
  Si el intercambio falla, cae en una navegación normal en vez de quedarse callado.

## 1.0.3 — 2026-07-26

- **Confirmaciones con modal propio.** Las 13 acciones destructivas (eliminar
  marca, desconectar cuenta, publicar ahora, retirar, revocar invitación…) ya no
  usan `window.confirm`: bloqueaba la interfaz, no lo leen bien los lectores de
  pantalla y era imposible de automatizar. `grConfirm()` abre ahora un diálogo de
  la propia aplicación y **devuelve una promesa**. Es accesible
  (`role="alertdialog"`, `aria-modal`, `aria-labelledby`/`aria-describedby`, foco
  inicial en el botón de confirmar, foco atrapado con Tab, Escape para cancelar y
  devolución del foco al elemento de origen) y trae ganchos estables para pruebas:
  `[data-gr-modal]`, `[data-gr-confirm-accept]` y `[data-gr-confirm-cancel]`. El
  tono destructivo (rojo) se deduce del texto y puede forzarse con
  `data-gr-confirm-tone`. Las vistas no cambian: siguen usando `data-gr-confirm`.
- **Sub-pestañas al primer clic.** En Automatización, Radar y Ajustes, el primer
  clic sobre una sub-pestaña cambiaba la URL pero no el contenido y había que
  pulsar dos veces. Eran enlaces a la *misma* vista variando solo un parámetro, y
  delegarlos en la navegación del shell dejaba el primer clic sin efecto. Ahora el
  módulo atiende directamente las navegaciones a la vista ya activa (sub-pestañas,
  limpiar filtros); los enlaces a otra vista siguen gestionándose con htmx.

## 1.0.2 — 2026-07-26

Las exportaciones a Excel generan ahora un **XLSX real (OOXML)** en vez de una
tabla HTML servida con extensión `.xls`. Ese truco depende de que la aplicación
adivine el formato, y aquí fallaba: el fichero se abría con todo el marcado
(`<table border="1">…`) metido dentro de la celda A1, inservible como hoja de
cálculo. La causa concreta era el BOM UTF-8 emitido antes del `<table` y la
ausencia de envoltorio `<html><body>`, que impedían el reconocimiento del HTML.

- Nuevo generador nativo en `includes/export.php` (`gr_xlsx_emit`, `gr_zip_build`):
  construye el paquete OOXML y su contenedor ZIP con zlib, sin dependencias
  externas (el entorno no dispone de ZipArchive ni PhpSpreadsheet).
- Cabecera de fila en negrita, anchos de columna ajustados al contenido y los
  valores numéricos escritos como números, de modo que ordenan y suman en Excel,
  Numbers y Sheets. Sin avisos de seguridad al abrir.
- `gr_export_emit()` acepta `xlsx` (con `xls` y `excel` como alias, así que los
  enlaces antiguos siguen funcionando) y mantiene el CSV como estaba.
- Las cinco exportaciones (marcas, publicaciones, analítica de marca, analítica de
  agencia y eventos) ofrecen CSV y Excel, y todas quedaron verificadas abriendo el
  fichero generado con un lector de ZIP/XLSX independiente.

## 1.0.1 — 2026-07-26

Corrección de navegación en producción. Los enlaces internos llevaban solo `href`,
así que el `hx-boost` del core los interceptaba, volcaba la respuesta sobre `<body>`
y el usuario acababa en el Dashboard general perdiendo el contexto del módulo.
Afectaba a las pestañas Analítica, Automatización y Ajustes, a los botones «Nueva
marca» y, en general, a cualquier enlace interno.

- Las anclas de navegación y los formularios de filtro ahora emparejan `href` con
  `hx-get`, `hx-target="#main-content"`, `hx-swap="innerHTML"` y `hx-push-url="true"`,
  igual que el resto de módulos del CRM.
- Los formularios POST (guardar marca, guardar publicación, importar CSV) usan
  `hx-post` contra `#main-content`; el de CSV además `hx-encoding="multipart/form-data"`.
- Los formularios que gestiona el JavaScript del módulo (`gr-ajax-form`, selector de
  marca, invitaciones y respuesta de la bandeja) llevan `hx-boost="false"` para que
  htmx no los envíe por duplicado.
- Nuevo helper `grGo()`: la navegación por JavaScript (cambio de marca, calendario,
  radar y los `data-gr-redirect`) se resuelve dentro del shell en vez de con
  `window.location`. `grReload()` re-renderiza la vista actual en `#main-content`.
- Red de seguridad en el shell: un manejador de clic en fase de captura encamina
  cualquier enlace del módulo a `router.php`, incluidos los construidos dinámicamente.
- El composer serializa sus campos ocultos en fase de captura (y también en
  `htmx:configRequest`), porque htmx serializa el formulario antes de que se
  ejecutara el manejador anterior: se habrían perdido hashtags, menciones y medios.
- El desplegable «Todos los clientes» del panel ahora lista todos los clientes del
  CRM. Antes se construía a partir de las marcas existentes, así que con cero marcas
  salía vacío y no había forma de empezar a filtrar.

## 1.0.0 — 2026-07-25

Primera versión completa del ecosistema de gestión de redes sociales multi-cliente.

### Arquitectura

- Jerarquía cliente → marca → cuenta conectada, alineada con el modelo de SocialAPI.AI
  (Brand / Account / Post / Interaction / Capability).
- Aislamiento total por cliente y marca en vistas, acciones, informes y automatizaciones;
  accesos por empleado mediante `gr_asignaciones`.
- Adaptador `includes/socialapi.php`: delega en el conector del core si existe y, si no,
  simula las respuestas de forma determinista. El módulo nunca pide ni muestra claves de API.
- Esquema de 18 tablas `gr_*` para MySQL y SQLite, con SQL portable desde el origen.

### Funcionalidad

- **Panel de clientes y marcas** con identidad visual por marca y selector de marca activa
  siempre visible que recolorea toda la interfaz.
- **Cuentas conectadas** de las 12 plataformas soportadas, con capacidades por red, selección
  de página de Facebook (hasta 5), tablero de Pinterest y ubicación de Google Business, e
  invitaciones de un solo uso para que el cliente conecte sus propias cuentas.
- **Composer multi-red** con vista previa real por plataforma, validación previa que bloquea
  publicaciones que incumplen los límites de cada red, adaptación automática de texto y
  hashtags, generación asistida, importación CSV con simulación previa y flujo de aprobación
  por parte del cliente.
- **Calendario** mensual, semanal y diario con arrastrar y soltar, bandeja de borradores sin
  programar, alta manual de contenido y exportación ICS/CSV.
- **Bandeja unificada** de comentarios, mensajes, reseñas y menciones, con acciones según la
  capacidad de cada plataforma, borrador de respuesta asistido y creación de ticket o lead.
- **Radar social**: seguimiento de competidores con histórico, comparativa «tú vs competencia»,
  tendencias con evolución y marca de viralidad, detección de huecos de formato, sugerencias
  de temporada y conversión de una oportunidad en borrador programado.
- **Analítica** en modo agencia (desglose por cliente, sin mezclar datos, con panel de alertas)
  y en modo marca (crecimiento, alcance, engagement, tasa y tiempo de respuesta, top posts,
  reseñas), con exportación a Excel, CSV e informe imprimible.
- **Automatización**: webhooks salientes con firma HMAC y registro de entregas, registro
  unificado de eventos, reglas internas no-code por marca y endpoint de entrada para n8n,
  Make o Zapier.
- **Ajustes**: formatos óptimos por red editables con restauración a valores de fábrica,
  preferencias del módulo y gestión de accesos por marca.

### Integración con el core

- Mounts en barra lateral, dashboard, ficha de cliente y ajustes de módulos.
- Hook `ai.context.customer` que aporta al asistente la presencia social del cliente
  (redes conectadas, seguidores, publicaciones recientes e interacciones sin responder).
- Endpoints públicos `gestor-rrss/{invite,aprobar,webhook,status}` autocontenidos y con
  autenticación propia.

### Verificación

- Sin errores de sintaxis en todo el módulo; las 12 vistas renderizan sin avisos.
- Flujo completo probado de punta a punta: crear marca, conectar cuentas, componer y validar,
  programar, mover en el calendario, publicar, responder en la bandeja, analizar con el radar
  y consultar la analítica.
- Pruebas específicas de aislamiento entre marcas en las acciones destructivas y de edición.
- Auditoría de que cada URL de acción del front usa la vista declarada en el manifest.
