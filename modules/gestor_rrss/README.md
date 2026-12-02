# gestor_rrss · Gestor de Redes Sociales (ecosistema multi-cliente)

Módulo externo de NEXGESTION para gestionar la presencia digital completa de **muchos clientes**
desde el CRM: cada cliente tiene una o varias **marcas**, y cada marca sus **cuentas conectadas**
(Instagram, Facebook, TikTok, YouTube, LinkedIn, X, Threads, Pinterest, Reddit, Google Business,
Telegram y WhatsApp). Reúne publicación multi-red, bandeja unificada, métricas, radar de
competencia y automatización en un solo lugar.

- **Versión:** 1.0.0
- **Slug:** `gestor_rrss` · vistas con prefijo `rrss_` · tablas con prefijo `gr_`
- **Superficie:** 12 vistas · 63 acciones · 4 endpoints públicos · 4 mounts · 1 hook de IA · 18 tablas

## Capa de conexión: SocialAPI.AI

El módulo consume el modelo de datos de [SocialAPI.AI](https://docs.social-api.ai/)
(Brand / Account / Post / Interaction / Capability) a través de `includes/socialapi.php`.

**La conexión y las credenciales las gestiona NEXGESTION, no este módulo.** No existe ninguna
pantalla de configuración de claves de API y el módulo nunca las pide ni las muestra: solo opera
sobre las cuentas que cada cliente ya ha autorizado, y lanza los flujos OAuth que la plataforma
ya soporta. Si el conector del core no está disponible (entorno de preview), el adaptador
**simula** las respuestas de forma determinista para que toda la interfaz sea probable de punta
a punta.

## Aislamiento por cliente y marca (principio rector)

Es la regla que atraviesa todo el módulo:

- Toda vista, lista, búsqueda, informe y acción se filtra **siempre** por la marca activa
  (`gr_active_brand()`), o se agrupa por cliente sin mezclar datos de clientes distintos.
- Cada acción valida que la entidad que va a tocar pertenece a la marca activa antes de
  modificarla; si no, devuelve error (verificado con pruebas específicas de aislamiento).
- Un empleado solo ve las marcas que tenga asignadas en `gr_asignaciones`. **Sin asignaciones
  ve todas** (perfil de agencia). Se gestiona en Ajustes → Accesos por marca.
- Se apoya en las claves con ámbito por marca de SocialAPI.AI: ninguna operación puede afectar
  a la marca de otro cliente.

## Estructura

```text
gestor_rrss/
├── manifest.json          contrato con el core (vistas, acciones, públicos, mounts, hooks)
├── BUILD_SPEC.md          especificación funcional y de convenciones del módulo
├── views/                 12 vistas
├── actions/               63 acciones + _guard.php (guard común)
├── includes/              helpers, ui, formats, socialapi, analytics, export, jobs
├── public/                invite · aprobar · webhook · status
├── mounts/                sidebar · dashboard · ficha de cliente · ajustes
├── hooks/                 ai_customer_block.php (contexto de IA del cliente)
└── db/                    install/uninstall (MySQL + SQLite) + seed de preview
```

## Vistas

| Vista | Qué hace |
|---|---|
| `rrss_panel` | Panel de agencia: KPIs y tarjetas por cliente con sus marcas dentro (logo, colores, estado de cada red). Entrar en una marca o editarla. |
| `rrss_marca_form` | Alta y edición de marca con toda su identidad (logo, colores, sector, tono, idioma, audiencia, zona, hashtags, notas) y vista previa en vivo. |
| `rrss_marca` | Hub de la marca activa: salud de cuentas, próximas publicaciones, bandeja pendiente, métricas de 30 días y oportunidades del radar. |
| `rrss_cuentas` | Rejilla de las 12 plataformas: conectar, reconectar, desconectar, elegir página/tablero/ubicación e invitar al cliente a conectar lo suyo. |
| `rrss_posts` | Listado de publicaciones con filtros, estado por cuenta de destino, reintentos, duplicar, retirar, importar CSV y exportar. |
| `rrss_post_form` | Composer multi-red: editor con medios, vista previa real por plataforma, validación en vivo, adaptación automática de texto y hashtags, IA y programación. |
| `rrss_calendario` | Calendario mensual/semanal/diario de la marca con arrastrar y soltar, bandeja de borradores sin programar y exportación ICS/CSV. |
| `rrss_inbox` | Bandeja unificada: comentarios, mensajes, reseñas y menciones, con respuesta manual o asistida y creación de ticket/lead. |
| `rrss_radar` | Competencia (histórico y comparativa), tendencias con evolución y flag viral, huecos de formato y panel de oportunidades. |
| `rrss_analitica` | Dos modos: agencia (desglose por cliente y alertas) y marca (crecimiento, alcance, engagement, top posts, reseñas, vs competencia). |
| `rrss_automatizacion` | Webhooks salientes con registro de entregas, registro unificado de eventos, reglas internas no-code y guía de integración externa. |
| `rrss_ajustes` | Formatos óptimos por red editables, preferencias del módulo y asignaciones de acceso usuario ↔ marca. |

## Formatos óptimos por red

`includes/formats.php` define el catálogo de plataformas (capacidades, destino y límite de
cuentas: Facebook admite 5 páginas por marca) y las especificaciones de formato de cada red
(proporciones, medidas, duración de vídeo, longitud de texto y número de hashtags), siguiendo
las buenas prácticas de cada plataforma. Son **editables por el administrador** en Ajustes y se
guardan en `gr_formatos`.

El composer los usa para tres cosas: vista previa a escala real con la proporción correcta,
**validación previa** que bloquea la publicación si algo incumple los límites (los avisos que no
bloquean se muestran igualmente), y **adaptación automática** del texto y los hashtags a cada
red antes de publicar.

## Publicación

`gr_publish_post()` (en `includes/jobs.php`) es el único camino de publicación, compartido por
el job diario, «publicar ahora» y «reintentar». Publica en cada destino pendiente o fallido,
consolida el estado del post (`publicado` / `parcial` / `fallido` según sus destinos), registra
el evento correspondiente y notifica si algo falló. Reintentar solo reprocesa los destinos que
no salieron.

También se puede añadir contenido manualmente aunque la marca esté conectada a la API: el
composer acepta imágenes, carruseles y vídeos subidos o por URL, y el calendario permite crear
una publicación haciendo clic en cualquier día.

## Endpoints públicos

| Alias | Para qué |
|---|---|
| `gestor-rrss/invite` | El cliente conecta **sus propias** cuentas a **su** marca con un enlace de un solo uso. |
| `gestor-rrss/aprobar` | El cliente revisa una publicación y la aprueba o pide cambios. |
| `gestor-rrss/webhook` | Entrada de eventos desde SocialAPI.AI o automatizaciones externas. |
| `gestor-rrss/status` | Salud del módulo (tablas y recuentos), con token opcional. |

Son autocontenidos (bootstrap propio), fuerzan Same-Origin en las mutaciones y tienen su propia
autenticación (token de invitación o aprobación, y firma HMAC o token en el webhook). **No
reutilizan el guard de las acciones internas.** Las URL se construyen siempre con
`app_public_url()`.

## Automatización

Cada hecho relevante pasa por `gr_evento()`, que hace tres cosas: lo registra en `gr_eventos`,
lo reenvía a los webhooks suscritos (con firma HMAC si hay secreto) y evalúa las reglas internas
de la marca. Eventos disponibles: publicación publicada, parcial, fallida o programada;
comentario, mensaje, reseña y mención; cuenta conectada o expirada; invitación usada; y
tendencia viral.

Las reglas no-code cubren, por marca: reseña o comentario negativo, mensaje con intención de
compra, publicación fallida y tendencia viral; y como acción crean ticket o lead, notifican,
generan un borrador o reintentan. Todo lo que se puede hacer desde la interfaz se puede
automatizar, siempre dentro del aislamiento por marca.

## Integraciones opcionales

Clientes (tabla `clients` del core, base del aislamiento), tickets y prospectos (desde la
bandeja), notificaciones (`core_notify`) y contexto de IA del cliente (hook
`ai.context.customer`). Si alguno no existe, el módulo sigue siendo plenamente funcional con sus
propios datos: la creación de ticket o lead detecta la tabla del core en tiempo de ejecución y,
si no la encuentra, deja constancia interna del vínculo.

## Seguridad

- Todas las acciones internas pasan por `actions/_guard.php` → `gr_action_bootstrap()`, que
  valida método HTTP, Same-Origin en mutaciones, usuario autenticado, módulo habilitado, acceso
  del grupo y permiso granular declarado en el manifest. El slug sale del manifest, nunca del
  nombre de la carpeta.
- Permisos por vista: `ver`, `crear`, `editar`, `eliminar`, `gestionar` (este último para
  conexiones, automatización y ajustes).
- Las acciones devuelven `['ok'=>bool, ...]` y es el router quien emite el JSON; las que sirven
  ficheros (exportaciones, informes, ICS) emiten su propio cuerpo y terminan.

## Exportaciones

`includes/export.php` genera CSV y **XLSX real (OOXML)**. El Excel no es HTML con
extensión `.xls`: ese atajo depende de que la aplicación adivine el formato y
termina volcando todo el marcado en la celda A1. Como el entorno no tiene
ZipArchive ni PhpSpreadsheet, `gr_xlsx_emit()` escribe las partes OOXML y
`gr_zip_build()` arma el contenedor ZIP con zlib (cabecera local, directorio
central y EOCD). El resultado abre de forma nativa en Excel, Numbers y Sheets, con
cabecera en negrita, anchos ajustados y los números como números.

`gr_export_emit($nombre, $filas, $cabeceras, $formato)` acepta `csv` y `xlsx`
(alias `xls` y `excel`). Las acciones que exportan emiten su propio cuerpo y
terminan con `return;` sin devolver array.

## Navegación dentro del shell del CRM (importante)

El core envuelve la navegación en `hx-boost` y sirve las vistas dentro de
`#main-content`. Un enlace con solo `href="router.php?view=…"` es interceptado por
ese boost, que vuelca la respuesta sobre `<body>` y termina sacando al usuario al
Dashboard general. Por eso, en este módulo:

- Toda ancla de navegación interna empareja `href` con
  `hx-get="<misma URL>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"`.
- Los formularios de filtro usan `hx-get="router.php"` con el mismo destino, y los
  de guardado `hx-post` (más `hx-encoding="multipart/form-data"` si suben ficheros).
- Los formularios que gobierna el JavaScript del módulo llevan `hx-boost="false"`
  para que htmx no los envíe además por su cuenta.
- La navegación por JavaScript usa `grGo(url)`, nunca `window.location`, y para
  refrescar se usa `grReload()`, que re-renderiza la vista en `#main-content`.
- Como red de seguridad, el shell intercepta en fase de captura los clics sobre
  enlaces a `router.php` que no lleven los atributos anteriores.
- Se exceptúan a propósito los enlaces con `hx-boost="false" target="_blank"`
  (exportaciones, informes imprimibles y páginas públicas), que sí navegan de forma
  nativa.

Cuando un manejador propio necesite rellenar campos antes de enviar un formulario
gestionado por htmx, debe registrarse en **fase de captura**: htmx engancha su
manejador en el propio `<form>` y serializa antes de que corra un listener de
burbujeo en `document`.

Caso especial: los enlaces a la **misma vista** que solo cambian parámetros
(sub-pestañas `?tab=`, limpiar filtros) los atiende el propio módulo, no el shell.
Delegarlos dejaba el primer clic sin efecto —cambiaba la URL pero no el contenido—
y obligaba a pulsar dos veces.

## Confirmaciones

Las acciones destructivas se marcan con `data-gr-confirm="¿Texto de la pregunta?"`
en el botón o el formulario; opcionalmente `data-gr-confirm-tone="danger|safe"`.
El shell abre un modal propio de la aplicación: **no se usa `window.confirm`**,
que bloquea la interfaz, no es accesible y rompe la automatización de pruebas.

`grConfirm(mensaje, opciones)` **devuelve una promesa**, no un booleano:

```js
grConfirm('¿Eliminar esta marca?').then(function (ok) { if (ok) { /* … */ } });
```

El diálogo es accesible (`role="alertdialog"`, `aria-modal`, foco inicial en
confirmar, foco atrapado, Escape para cancelar, devolución del foco al salir) y
expone `[data-gr-modal]`, `[data-gr-confirm-accept]` y `[data-gr-confirm-cancel]`
como puntos de anclaje estables para pruebas automatizadas.

## Versión del JavaScript compartido (no quitar)

El bloque de `gr_shared_js()` empieza con una constante `GR_JS` y un guard
**versionado**. El CRM es una shell que no se recarga al cambiar de vista, así que
un guard del tipo «si ya está inicializado, salir» congelaría en la sesión del
usuario la primera versión del script que se cargara: tras un despliegue seguirían
activos los manejadores viejos hasta que alguien recargase a mano. Con el guard
versionado, si llega una versión distinta se desmontan los manejadores anteriores
(`window.__grTeardown`) y se registran los nuevos, sin duplicarlos.

**Al cambiar cualquier cosa del JS de `ui.php` hay que subir `GR_JS`**, o los
usuarios con la sesión abierta seguirán ejecutando el código anterior.

## Portabilidad MySQL / SQLite

Todo el SQL es portable desde el origen: `CURRENT_TIMESTAMP` y `CURRENT_DATE`, rangos de fechas
calculados en PHP y pasados como parámetros, agrupación por semana o mes hecha en PHP, y helpers
`gr_sql_*` para lo específico de cada motor. No se usa `strftime`, `julianday`, `datetime('now')`
ni `||` como concatenación (en MySQL es un OR lógico). El esquema MySQL usa `VARCHAR` con
`DEFAULT` donde SQLite usaría `TEXT`, e índices declarados dentro del `CREATE TABLE`.

## Comprobaciones antes de dar por cerrado un cambio

```bash
php -l  en views/, actions/, includes/, public/, mounts/, hooks/
grep -rnE "strftime\(|julianday\(|datetime\('now'|date\('now'" --include=*.php .   # 0 fuera de helpers
grep -rn 'target="_blank"' --include=*.php . | grep -v 'hx-boost="false"'          # 0 resultados
grep -rn "echo json_encode" actions/                                               # solo el guard (hace exit)
```

Además: barrido de render de las 12 vistas, auditoría de que cada URL `view=…&action=…` coincide
con la vista declarada de esa acción en el manifest, y prueba del flujo completo
(marca → cuentas → publicación multi-red → calendario → publicar → bandeja → radar → analítica).

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en 77 controles de vistas y en los kits compartidos (migración del 2026-09-11); el resto (95 controles con clase condicional o propia del módulo) es legacy bajo el trinquete de `scripts/module_ui_primitives_baseline.json`: no aumentar.
- Selectores: compatible — `<select>` nativo con clases del shell.
- Overlays y confirmaciones: compatible — modales propios HTMX-safe; sin `window.confirm()`.
- Estados e insignias: compatible con Theme V2 (tonos por clase propia).
- Excepciones: arrastrar y soltar, `public/*.php` (documento HTML propio fuera del shell staff).

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/aprobar.php`, `public/invite.php`, `public/status.php`, `public/webhook.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- Hooks IA (`hooks/ai_customer_block.php`): el fichero **devuelve un callable** `(int $id, $collector)` como exige el core (EXTERNAL_DEV_GUIDE §3.1); registra el bloque con `$collector->addBlock()` cuando existe y devuelve el texto plano. Antes hacía `echo`/`return` a nivel de fichero, que el core no recoge. Mismo contenido de negocio.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**



**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 77 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **95** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php gestor_rrss`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php gestor_rrss`.
