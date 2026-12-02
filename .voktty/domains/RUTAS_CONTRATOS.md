# RUTAS Y CONTRATOS

## 2026-09-24 - Inicio de sesión con ForgeNEX en tenant CRM

- `GET /auth/forgenex/login` inicia OIDC contra
  `https://panel.forgenex.com` con client_id `TENANT_DOMAIN`, callback fijo
  `https://<TENANT_DOMAIN>/auth/forgenex/callback`, `state`, `nonce` y PKCE S256
  guardados en sesión servidor durante diez minutos.
- `GET /auth/forgenex/callback` consume el estado una sola vez, canjea el
  código como cliente público sin secreto, verifica ES256/JWKS, emisor,
  audiencia, caducidad, nonce, tenant, rol y correo verificado. No conserva
  tokens del panel: abre la sesión web staff normal y aplica el bloqueo de
  facturación del tenant. El acceso local de empleados y portal permanece.
- Solo se vincula por correo verificado en el primer acceso de una cuenta
  administradora existente; a partir de ahí se usa el `sub`. Si ya hay otra
  identidad ForgeNEX vinculada o la cuenta local no es administradora activa,
  se rechaza. `owner`, `partner` y `admin` nuevos se crean en el grupo
  Administrador como cuentas solo SSO, sin alta en RRHH/Fichador ni contraseña
  local utilizable. Un cambio de correo en el panel no cambia el vínculo.
- El botón web antiguo de Google se retira de login, portal y perfil. El
  endpoint legado `google_auth.php` se mantiene por contratos móviles previos,
  sin participar en el nuevo SSO.

## 2026-09-03 - Gestión Partner de demos y tenants

- `GET /partner?tab=demos` muestra sólo los demos atribuidos al Partner
  autenticado, con slot, URL, login, estado, expiración y credencial. La
  contraseña del demo se conserva cifrada en `demo_tenants` y nunca forma parte
  de la lectura administrativa genérica; un demo activo sin credencial puede
  regenerarse mediante `POST /partner/demos/{id}/regenerate-password`.
- `GET /partner?tab=onboarding` mantiene el slug, contacto, URL y estado de los
  tenants atribuidos que el Partner solicitó. El Partner no recibe la contraseña
  de un tenant: `POST /partner/tenants/{slug}/request-password-reset` exige
  sesión Partner, CSRF y atribución exacta, cambia la clave del administrador
  local mediante el script CLI del tenant y envía la nueva clave únicamente al
  correo administrador registrado. El panel sólo muestra el resultado operativo.
- Las acciones mutables de demos y tenants dejan auditoría sin contraseñas ni
  secretos. El acceso a otro Partner, tenant o demo responde como no encontrado
  o prohibido según la comprobación de ownership.

## 2026-08-14 - Activación comercial de módulos sin caída del tenant

- `POST /api/v1/tenant/modules/acquire` mantiene su firma HMAC y el contrato
  de compra. Si la sincronización del runtime no puede completarse, responde
  `409` con `retryable=true` y un mensaje público sin comandos, rutas ni
  identificadores Docker; el CRM cliente conserva su disponibilidad.
- La adquisición gratuita sólo se considera instalable cuando su entitlement
  está `active`. Un fallo de sincronización lo deja `sync_pending`, por lo que
  el siguiente intento vuelve a activar y sincronizar en vez de mostrarlo
  falsamente como disponible.
- `crm grant-modules` y `crm replace-modules` comparan primero el runtime
  Compose con `TENANT_CONTAINER_NAME` y el `MODULES_ALLOWED` efectivo del
  contenedor, no reinician cuando ambos ya coinciden y restauran el `.env.crm`
  y el contenedor anterior si la
  recreación falla. Nunca eliminan de forma automática un contenedor que posea
  el nombre esperado.

## 2026-08-14 - Reconciliación de runtime de tenants

- `GET /admin?tab=tenants` proyecta el runtime desde los directorios físicos
  `tenants/<slug>` y no reutiliza el estado comercial como estado Docker. Un
  registro comercial activo sin carpeta/Compose se muestra como `missing`; no
  se suspende, purga ni altera Stripe automáticamente.
- `GET /admin?tab=tenants&refresh=1` invalida sólo la caché local de runtime
  para releer el estado físico. Los registros ya `deleted` o `purged` no
  forman parte del inventario operativo; su historial permanece en las
  superficies comerciales y de auditoría.

## 2026-08-14 - Continuidad app móvil y cuenta cliente

- `GET /account` mantiene la propiedad del onboarding, precio directo vigente,
  contratación y provisioning. La app Android puede abrir esta ruta desde
  Destinos CRM para iniciar un alta, pero no recibe estados de provisioning ni
  añade automáticamente un tenant como destino.
- `GET /account?tab=crms|billing` es el espacio comprador personal de cualquier cuenta activa `customer`, `partner`, `admin_global` o `superadmin`; no altera su rol principal, atribución de canal ni permisos administrativos. Cada solicitud, cobro y tenant directo sigue ligado exclusivamente a `requester_user_id`, por lo que una cuenta partner/admin sólo ve y contrata sus propios CRM.
  `crms` es el fallback y concentra acceso, prueba y QR; `billing` separa el
  historial de cobros y el portal Stripe. Un tenant activo muestra
  `Gestionar suscripción` sólo si existe una cuenta Stripe directa propiedad
  de la misma persona.
- La misma cuenta expone el paso 1 (enlace y QR local hacia Google Play) y,
  para cada tenant listo, el paso 2 (QR local del contrato
  `nexgestion.tenant-config`). Este segundo QR sólo incluye URL y nombre;
  desde Ajustes → Destinos CRM la app lo añade y el administrador inicial usa
  la misma identidad Google propietaria ya vinculada.

## 2026-08-13 - Provisioning de altas cliente con Google

- Las solicitudes creadas en `POST /account/onboarding` generan una contraseña
  inicial aleatoria, que el worker consume únicamente al ejecutar el
  provisioning. Las lecturas de jobs y las vistas continúan recibiendo un
  payload sin credenciales.
- Tras provisionar, el correo de bienvenida se envía al email verificado de
  Google; entonces se eliminan la contraseña de la solicitud y del payload
  persistido. Los reintentos fallidos conservan esas credenciales sólo hasta
  que una creación y entrega correctas las invalidan.
- Los detalles de `background_jobs` se separan por audiencia: clientes y
  partners reciben sólo estados comerciales de provisioning, nunca comandos,
  logs de Docker ni datos de conexión. Antes de persistir un resultado se
  eliminan contraseñas de admin y MariaDB; la cola administrativa conserva el
  diagnóstico saneado para soporte interno.

## 2026-08-12 - Fichas administrativas del Control Plane

- `GET /admin?tab=tenants|users|activity`: índices compactos de lectura;
  `users` representa Cuentas y admite `account_type=all|customer|partner|admin`.
- `GET /admin?tab=partners`: compatibilidad; redirige a
  `/admin?tab=users&account_type=partner`.
- `GET /admin/tenants/{slug}`: ficha administrativa del tenant. Compone
  runtime, cuenta propietaria, atribución comercial, módulos, facturación,
  soporte y auditoría mediante las rutas mutables ya existentes.
- `GET /admin/partners/{partner_id}`: compatibilidad. Redirige a la ficha de
  cuenta vinculada; sólo renderiza el detalle legacy si el perfil quedó
  huérfano y debe repararse.
- `GET /admin/users/{user_id}`: ficha canónica de cuenta. Para Partner separa
  canal, cortesía, CRM atribuidos y comisiones; los vínculos, grants y la
  auditoría quedan plegados como histórico. No proyecta facturación de clientes
  en el canal.
- `POST /admin/users/{user_id}/courtesy`: sólo superadministración y CSRF.
  Vincula un único CRM ya creado mediante `POST /admin/tenants/create`, aún sin
  titular ni atribución, a la cuenta Partner. No provisiona ni crea otro CRM;
  registra ownership y conserva `admin_courtesy` hasta la conversión a prueba.
- `POST /admin/users/{user_id}/tenant-attributions`: sólo
  superadministración y CSRF. Atribuye manualmente un CRM cliente sin Partner
  a ese canal actualizando exclusivamente `tenants.partner_id`; no altera
  solicitud, titularidad, Stripe, facturación ni acceso delegado.
- `POST /admin/users`: alta unificada, restringida a superadmin, para grupo
  inicial `customer|partner|admin_global`; rango y partner jefe sólo se aceptan
  al crear una cuenta partner. Conserva CSRF, correo de acceso y auditoría.
- `GET /admin/audit`: últimos eventos globales en lectura, con detalle plegado;
  no crea una nueva mutación ni sustituye la auditoría por entidad.
- Los formularios de las fichas pueden enviar `_return` con la ruta exacta de
  la misma ficha. El servidor sólo reconoce ese destino interno; si falta o no
  coincide, conserva el redirect histórico al índice. `_csrf`, autorización,
  payload y efecto de cada endpoint permanecen sin cambios.

## 2026-08-12 - Navegación y facturación segmentada del Control Plane

- `GET /admin?tab={área}` conserva un documento completo como fallback y puede
  intercambiar progresivamente el contenido de `#admin-panel` mediante HTMX.
  El nodo raíz permanece estable, las navegaciones concurrentes usan política
  `replace` y sólo la solicitud más reciente puede completar el intercambio;
  esto evita que una respuesta atrasada opere sobre un target ya retirado. No
  cambia rutas, permisos ni parámetros existentes.
- `GET /admin?tab=billing&billing_view=catalog|offers|discounts` separa catálogo
  oficial, ofertas Stripe y reglas partner. Un valor desconocido vuelve a
  `catalog`; cada mutación redirige a su subvista correspondiente.
- `GET /static/runtime/htmx.min.js` y `GET /static/runtime/echarts.min.js` sirven
  las copias locales desde el paquete estático autocontenido del Control Plane;
  no dependen del árbol `assets/` del CRM ni de la ubicación del checkout en
  producción. ECharts se solicita bajo demanda en Resumen y con
  carga diferida en Partner. Los assets del shell llevan revisión en query
  string, caché `immutable` y todas las respuestas publican
  `Server-Timing: app` para medir el tiempo de Flask.
- La lectura de Demos no ejecuta purgas ni reconciliación. Ese mantenimiento se
  realiza en el worker con exclusión mutua y cadencia de cinco minutos; las
  acciones explícitas conservan sus POST, permisos y CSRF.

## 2026-08-09 - ERP dashboard v1 / corrección de magnitudes heterogéneas

- `GET /api/v1/erp/dashboard` conserva ruta, autenticación y scope `erp:read`,
  pero sustituye el escalar semánticamente inválido `stock_units` por
  `stock_by_unit[]` con `unit_code`, nombre, símbolo, precisión y cantidad.
- Es un cambio incompatible intencional de respuesta dentro de v1: ningún
  consumidor debe sumar unidades físicas distintas ni seguir esperando
  `stock_units`. La corrección se registra como breaking contractual de
  ERP-300C y no mantiene en paralelo el dato incorrecto.

## 2026-08-09 - Dispatcher staff y cierre físico de actions ERP

- Contrato único para actions ERP:
  `router.php?view={view_id}&action={action_id}`; no se admiten rutas físicas
  bajo `modules/erp_logistica_*/actions/`.
- `router.php` establece `ROUTER_MODULE_CONTEXT` solo después de resolver
  manifest, método y permiso. Los siete guards ERP exigen ese contexto antes
  de cargar lógica de dominio.
- La descarga de albarán operativo se mueve al contrato declarado GET
  `erp_logistica_envios_download_delivery_note`; conserva permiso de lectura y
  no se convierte en endpoint público.
- Docker instala el bloqueo Nginx de `/modules/`; el smoke HTTP real de la
  imagen continúa pendiente de disponer del runtime Docker/autenticado.

## 2026-08-09 - Radar HTTP, sesión y base web de entry points
- `app_base_path()` reconoce cualquier entry point PHP físico situado dentro del CRM mediante `SCRIPT_FILENAME`, sin exigir añadir cada fichero nuevo a una lista manual. En instalaciones bajo subcarpeta, `app_path('login.php')` conserva esa base tanto para superficies raíz como para `actions/`, `api/` y `modules/`.
- `GET contracts_sign.php` comprueba que el módulo y `mod_contracts` estén disponibles antes de adaptar su esquema. La ausencia del módulo devuelve 404; un token ausente o con formato inválido devuelve 400; ninguna de esas entradas crea tablas ni escala a 500.
- `tests/smoke/http_error_radar.php` es un smoke CLI no mutante para staging/tenants de prueba. Solo usa GET/HEAD, no admite credenciales y detecta 5xx, assets 404, redirecciones locales rotas y pérdida de IDs en contratos JSON/HTML de error.
- `GET actions/security/session.php` mantiene su JSON específico para clientes que lo solicitan, pero todo error incluye `message`, `request_id`, `correlation_id` y las cabeceras homónimas. Sin sesión devuelve `code=unauthenticated`; si existía una sesión que la política acaba de invalidar por inactividad devuelve `code=idle_timeout_expired`. Ambos casos conservan `authenticated=false` y `redirect_url` construido desde la base web real.
- `tests/error_experience_runtime_integration_test.php` reproduce con SQLite, sesiones, caché, logs, router y servidor temporales el 401 JSON, sesión caducada real, fragmento HTMX 401, excepción HTMX 500 y fallo SMTP 503. El SMTP se fuerza a modo custom sobre un puerto loopback cerrado y el test correlaciona el `request_id` del 500 con su detalle interno sin exponerlo en la respuesta.
- En CLI, una excepción o fatal conserva el registro interno y un `request_id`, termina con código distinto de cero y no renderiza la pantalla HTML destinada a peticiones web.

## 2026-08-09 - Errores 403 nativos del servidor
- Apache delega los `403` generados por reglas de acceso en `.htaccess` a `error.php?code=403`.
- La imagen Docker instala `docker/nginx/70-error-pages.conf` y delega los `403` de Nginx al mismo manejador.
- `error.php` conserva el estado HTTP 403 y mantiene JSON para clientes que lo solicitan; la pantalla visual se aplica a navegador y HTMX.
- Un proxy perimetral que bloquee antes del contenedor requiere su propia regla `ErrorDocument`/`error_page`; no puede ser decorado desde PHP.

## 2026-08-08 - Experiencia transversal de errores
- `error.php` renderiza la pantalla completa para errores web y un fragmento seguro para HTMX; muestra estado, ID de solicitud, operación sin query y resumen técnico sin secretos.
- `error_handler.php` registra excepciones/fatales con contexto interno y conserva el sobre JSON para `API_REQUEST`, incluyendo `request_id` y `error_code`.
- `POST actions/errors/report.php` acepta un reporte firmado temporalmente desde la pantalla de error, limitado por IP y mismo origen; el destino no es configurable desde el navegador y por defecto es `bugs@forgenex.com` mediante SMTP del CRM.
- El botón de reporte nunca incluye payloads, cookies, tokens, contraseñas ni la traza completa; el diagnóstico interno se correlaciona por el ID de solicitud.

## 2026-08-06 - Booking / agenda directa y bloqueos
- `GET admin.php?view=booking_panel&booking_tab=blocks` muestra las excepciones de disponibilidad persistidas como eventos core `booking_block`.
- `POST router.php?view=booking_panel&action=create_block` crea un bloqueo por franja, día completo o rango; exige `booking_panel.gestionar`.
- `POST router.php?view=booking_panel&action=delete_block` elimina de forma recuperable el bloqueo seleccionado; exige `booking_panel.gestionar`.
- `POST router.php?view=booking_panel&action=update_appointment` conserva las transiciones de estado y acepta además `meeting_link`/`meeting_channel` para actualizar la comunicación de una cita.
- `POST router.php?view=booking_panel&action=move_appointment` reprograma una cita confirmada mediante `BookingService`, sincroniza su evento de calendario y avisa al invitado.
- `POST router.php?view=booking_panel&action=delete_appointment` elimina una cita ya no activa; exige `booking_panel.gestionar` y no envía un correo que simule una cancelación.
- `POST actions/booking/public_book.php` crea nuevas reservas públicas como `confirmed` cuando el hueco está disponible; no existe aprobación staff en el flujo normal.

## 2026-08-05 - Configuración SPA / permisos
- `GET admin.php?view=configuracion&section={seccion}` mantiene el shell de Configuración y publica `#config-seccion` como destino de navegación interna.
- `GET router.php?view=configuracion_{seccion}` y las mutaciones HTMX de Configuración renderizan únicamente el fragmento de sección cuando reciben el target del shell; la URL visible sigue siendo `admin.php?view=configuracion&section={seccion}`.
- `POST router.php?view=modulos&action=toggle_access`, `toggle_permission` y `apply_permission_template` conservan el shell cuando se ejecutan desde Seguridad: no emiten `HX-Redirect` ni provocan reload del navegador para el flujo normal.
- `assets/js/core-config-spa.js` ofrece `window.CoreConfigSpa.reload(routerUrl, visibleUrl)` para guardados que requieren volver a hidratar la sección completa, como aplicar un tema; delega en `crmOpenView` con `replaceUrl`, por lo que no añade una entrada de historial ni conserva parámetros transitorios `_theme_refresh` en la barra de direcciones.
- Contrato SPA global: conversiones de prospecto, fichas abiertas desde Espacios, aplicación de temas y rehidratación del sidebar usan `HX-Retarget`/`HX-Reswap` y `HX-Push-Url`; el runtime `CoreScrollPreservation` devuelve el scroll al punto de la acción.
- Las navegaciones programáticas normales usan `crmOpenView` y publican `admin.php`; los refrescos de `#main-content` usan `history: 'none'`. El historial HTMX cachea sólo `#main-content` durante el documento actual y se descarta al cargar de nuevo el shell.
- `configuracion_campos&from=clientes` es una composición contextual permitida: usa el target de Clientes para devolver la configuración de campos a su anfitrión, siempre mediante HTMX.
- Checkout externo, sesión expirada y errores técnicos irrecuperables son excepciones explícitas; no forman parte del flujo SPA normal.

## 2026-08-03 - Facturación staff móvil B1
- `GET /staff/fiscal-invoices`: mantiene la consulta de hasta 50 facturas del tenant y exige `invoices:read`.
- `GET /staff/fiscal-invoices/{id}`: devuelve cabecera, líneas y desglose de IVA de una factura del tenant; exige `invoices:read`.
- `PUT /staff/fiscal-invoices/{id}`: exige `invoices:write` y solo actualiza documentos en borrador. Recalcula líneas, IVA y total; rechaza cualquier documento emitido. Acepta `client_id` opcional para enlazar el borrador al cliente canónico, y en rectificativas acepta además `rectification_reason_code` (`R1`–`R5`) y `rectification_reason_desc`; estos motivos se conservan como metadato para revisión y la emisión debe validarlos contra el motor fiscal vigente.
- `POST /staff/fiscal-invoices`: crea un borrador con `invoices:write`. Acepta `client_id` opcional, `customer_name`, `customer_tax_id` opcional, `description`, `issue_date`, `tax_rate`, `currency` y `lines[]` (`description`, `quantity`, `unit_price`). Si se indica `client_id`, el CRM resuelve el nombre/NIF desde `clients` y guarda esos datos como snapshot; recalcula subtotal, IVA y total.
- `POST /staff/fiscal-invoices/{id}/rectification-draft`: exige `invoices:write` y abre un borrador R4 por diferencias a partir de una factura no borrador. Conserva la factura original, enlaza `corrects_invoice_id` y genera importes inversos para revisión; después puede editarse con el `PUT` anterior.
- Los borradores se persisten mediante `VerifactuService::createDraft`; el endpoint móvil no genera huella, XML, QR ni emisión fiscal.
- La emisión de cualquier factura o rectificativa, la anulación y la remisión a AEAT siguen fuera del contrato móvil.

## 2026-08-03 - Presupuestos y gastos staff móvil B3
- `PUT /staff/commercial-documents/budget/{id}` permite a Flutter editar un presupuesto borrador mediante el mismo servicio CRM que lo crea; puede actualizar líneas, condiciones, vencimiento y relación cliente/prospecto.
- `POST /staff/commercial-documents/budget/{id}/send-email` acepta `to_email` y opcionalmente `subject`/`message`, encola el PDF y devuelve el documento con estado `sent`; puede usarse de nuevo para un reenvío explícito. El envío real queda en la cola de correo del CRM y Flutter solo refleja el resultado.
- `GET|POST|PUT /staff/expenses` y `GET /staff/expenses/{id}` mantienen las líneas de gasto en el detalle; la app debe reenviar todas las líneas al editar para que el CRM recalcule el total.
- La app no calcula ni persiste totales como fuente de verdad; la API del CRM valida relaciones, líneas, importes y grupo de trabajo.

## 2026-08-14 - Alta directa autenticada y retirada de `/order`
- `GET|POST /account/onboarding`: única alta directa. Exige cuenta local o Google, crea el request con `requester_user_id`, inicia 14 días de prueba y vuelve a `/account` para mostrar su provisión y pago.
- `GET /refer/{token}`: admite invitaciones `partner_referral`, `partner_assisted_claim` y directas; exige que la Cuenta autenticada coincida con el correo invitado. Las directas siguen el onboarding normal de 14 días.
- `GET|POST /order?token={token}`: compatibilidad temporal para enlaces directos históricos; valida el token y redirige al mismo onboarding autenticado. Sin token redirige a `/account`; nunca crea requests, tenants, clientes Stripe ni Checkouts.
- `POST /api/v1/tenant/billing/access`: contrato HMAC para que el CRM consulte si el acceso está permitido y reciba el enlace Stripe cuando el trial está bloqueado.
- `POST /stripe/webhook`: procesa Checkout, factura finalizada, aviso de fin de trial, pago, impago y reactivación; el worker aplica bloqueo al día siguiente y purga las demos después de 15 días.
- `public_order_iframe.html` queda como artefacto legacy sin ruta de alta activa; no se usa para crear CRM ni Checkout.

## 2026-08-01 - Oferta privada de cobro posterior a cortesía
- `POST /admin/tenants/{slug}/billing/private-offer`: el administrador define importes privados en céntimos para una cuota recurrente, un pago único o ambos, y envía un Checkout sin prueba.
- `POST /admin/tenants/{slug}/billing/private-offer/{contract_id}/resend`: reenvía el enlace vigente o genera uno nuevo cuando ha caducado; la fecha límite total de 15 días no se reinicia.
- El Checkout privado usa metadata de contrato y admite líneas recurrentes y de pago único en el mismo alta; el pago inicial activa el tenant y los webhooks posteriores mantienen el estado de la suscripción.
- El worker del Control Plane recuerda el enlace durante sus últimas 6 horas y suspende el tenant al llegar a la fecha límite si no se ha activado.

## Actualizacion 2026-07-19 - Contrato QR de configuración de tenant móvil
- Superficies emisoras: `GET login.php`, `GET portal.php` cuando no hay sesión de cliente y `GET admin.php?view=apps` para staff autorizado.
- El QR no añade endpoint, POST, sesión ni una ruta de autenticación nueva. Su payload JSON versionado es:
  - `type`: `nexgestion.tenant-config`
  - `version`: `1`
  - `tenant_url`: URL pública HTTP(S) canónica del tenant, sin barra final
  - `tenant_name`: nombre de presentación del tenant
- Consumidor obligatorio: la aplicación debe aceptar únicamente el tipo/version compatibles, persistir solo `tenant_url` como destino y continuar con su login normal por correo y contraseña. No se deben aceptar credenciales dentro del QR.

## Actualizacion 2026-07-19 - Sesión móvil de portal
- `POST /api/v1/portal/auth/login`: recibe `email`, `password` y opcionalmente `otp`; devuelve token Bearer `prt_` para una cuenta de `client_portal_accounts` activa y válida. Su validez se renueva por cada petición autenticada y vence tras 365 días sin uso.
- Todo bearer `prt_` incluye una huella interna de la contraseña vigente. Si la
  contraseña de `client_portal_accounts` cambia, la siguiente petición
  autenticada invalida el token y devuelve el rechazo de sesión habitual; no se
  envía ni se persiste la contraseña o su huella en el dispositivo.
- `GET /api/v1/portal/auth/me`: exige ese Bearer y devuelve solo identidad de cliente, caducidad y `audience=portal`.
- `GET /api/v1/portal/summary`: exige ese Bearer y devuelve contadores del cliente autenticado (`tickets` por estado y `upcoming_meetings`).
- `GET /api/v1/portal/tickets?status=all|open|answered_staff|answered_customer|closed`: devuelve hasta 100 tickets cuyo `client_id` coincide con el cliente del token; no acepta `client_id` por query ni body.
- `GET /api/v1/portal/tickets/{id}`: devuelve detalle y mensajes solo si ese ticket pertenece al cliente del token. Cada mensaje conserva `message` para compatibilidad y añade `message_text`, la representación segura de texto plano para consumidores no HTML como Android.
- `GET /api/v1/portal/knowledge/pages?search={texto}`: lista hasta 100 páginas publicadas y compartidas con el cliente del token. No devuelve `content_html`.
- `GET /api/v1/portal/knowledge/pages/{id}`: devuelve texto, jerarquía y pasos de una página solo tras validar el grant existente de Knowledge para ese cliente.
- `GET /api/v1/portal/chat/topics`: devuelve únicamente topics `client_shared` donde el cliente del Bearer figura como participante.
- `GET /api/v1/portal/chat/topics/{id}`: usa `corechat_client_can_access_topic` y devuelve el hilo hidratado del topic autorizado.
- `POST /api/v1/portal/chat/topics/{id}/messages`: recibe `message` de 1 a 4000 caracteres y publica como actor cliente solo tras la misma comprobación de participación; no permite crear, archivar ni moderar conversaciones.
- `GET /api/v1/portal/budgets` y `GET /api/v1/portal/budgets/{id}`: exponen presupuestos y conceptos solo mediante la FK directa `core_budgets.client_id` del cliente autenticado. Son readonly en esta fase.
- Las facturas no se exponen todavía por API móvil: el portal web actual resuelve pertenencia con una política adicional de identificador fiscal/correo/nombre que debe extraerse a servicio único antes de reutilizarse.
- Regla: el token de portal no es aceptado por rutas `/staff/*`; el token staff tampoco es aceptado por `/portal/*`.

## Actualizacion 2026-07-19 - Exportación documental corporativa
- Nuevo entry point staff: `GET document_export.php?type={billing|budget|expense}&id={id}`.
- Contrato de acceso:
  - requiere sesión staff;
  - `budget` exige `propuestas_presupuestos.ver` y verifica `group_id`;
  - `expense` exige `gastos.ver` y verifica `group_id`;
  - `billing` exige el permiso de lectura de Gestión comercial vigente.
- Salida: PDF A4 descargable mediante `App\Pdf\PdfRenderer`, compuesto por `DocumentExportService` y `BillingDocumentRenderer`; no responde fragmentos HTMX ni redirige al dashboard.

## Actualizacion 2026-07-14 (`formularios` ya en core)
- Vistas staff activas de la capacidad core:
  - `GET admin.php?view=formularios_submissions`
  - `GET admin.php?view=formularios_manage`
  - `GET admin.php?view=formularios_builder`
  - `GET admin.php?view=formularios_builder&id={id}`
- Acciones internas:
  - `POST router.php?view=formularios_builder&action=save_form`
  - `POST router.php?view=formularios_manage&action=delete_form`
  - `POST router.php?view=formularios_manage&action=update_form_meta`
  - `POST router.php?view=formularios_manage&action=save_public_link`
  - `POST router.php?view=formularios_manage&action=send_public_link_email`
  - `POST router.php?view=formularios_submissions&action=delete_submission`
  - `POST router.php?view=formularios_submissions&action=update_submission_meta`
  - `POST router.php?view=formularios_submissions&action=generate_submission_pdf`
  - `POST router.php?view=formularios_submissions&action=save_submission_statuses`
- Contrato publico:
  - `GET router.php?public_alias=formularios/form&token={token}`
  - `POST router.php?public_alias=formularios/form&token={token}`
- Regla contractual:
  - el endpoint publico renderiza siempre la version publicada apuntada por el link,
  - el POST publico exige `privacy_consent=1` como consentimiento expreso antes de persistir el envio,
  - el ultimo paso del formulario muestra un aviso legal indicando que la empresa del tenant es la responsable del tratamiento y no NexGestion ni ForgeNEX,
  - el enlace legal se resuelve desde `settings.business_privacy_policy_url` y si no existe cae a `business_website`,
  - cada envio persiste snapshot del schema usado en ese momento,
  - la asociacion automatica por email puede enlazar la respuesta a `clients` o `prospects`,
  - si llega un email valido y no existe entidad previa, el core crea automaticamente un `prospect` minimo y vincula el envio a ese lead,
  - si la coincidencia no es unica, la respuesta no se vincula automaticamente,
  - el panel de cliente hereda tambien los formularios de un `prospect` convertido a ese cliente,
  - `update_form_meta` gobierna la edicion inline de responsable/estado en la bandeja de tipos,
  - `send_public_link_email` envía desde staff un correo HTML con CTA al enlace público del formulario y autocrea enlace si aún no existía,
  - `update_submission_meta` gobierna la edicion inline de asignado/estado en la bandeja de respuestas,
  - Gestión y Respuestas refrescan sus mutaciones con el estado, destino y estrategia de intercambio declarados por CoreList; cuando están alojadas en Espacios delegan en `CRMSpaces.reload` para conservar su shell, y la navegación documental queda sólo como fallback sin HTMX,
  - el Builder consume el `redirect` JSON de `save_form` mediante `CRMSpaces.navigate` cuando está alojado y mediante el historial nativo de HTMX fuera de Espacios; guardar borrador conserva el ID del editor, publicar abre Gestión y la navegación documental queda sólo como fallback sin HTMX,
  - el ownership tecnico ya no vive en `modules/formularios`, sino en rutas core (`src/Forms`, `views/formularios`, `actions/formularios`, `public/formularios_form.php`).

## Actualizacion 2026-07-15 (`formularios` / REST + Agent API)
- Contrato REST nuevo:
  - `GET /api/v1/forms/templates`
  - `GET /api/v1/forms`
  - `GET /api/v1/forms/{id}`
  - `POST /api/v1/forms`
  - `PATCH /api/v1/forms/{id}`
  - `DELETE /api/v1/forms/{id}`
  - `POST /api/v1/forms/{id}/duplicate`
  - `POST /api/v1/forms/{id}/publish`
  - `POST /api/v1/forms/{id}/public-links`
  - `GET /api/v1/forms/{id}/submissions`
  - `GET /api/v1/form-submissions`
  - `GET /api/v1/form-submissions/{id}`
  - `PATCH /api/v1/form-submissions/{id}`
  - `POST /api/v1/form-submissions/{id}/link`
- Scopes nuevos:
  - `forms:read`
  - `forms:write`
  - `forms:publish`
  - `forms:responses:read`
  - `forms:responses:write`
- Contrato agentic nuevo:
  - `list_form_templates`
  - `list_forms`
  - `read_form`
  - `create_form`
  - `update_form`
  - `delete_form`
  - `duplicate_form`
  - `publish_form`
  - `create_form_public_link`
  - `list_form_submissions`
  - `read_form_submission`
  - `update_form_submission`
  - `link_form_submission_entity`
- Regla contractual:
  - `POST /api/v1/forms` y `PATCH /api/v1/forms/{id}` admiten `schema` o `schema_json`; si no llega esquema, pueden reutilizar plantilla o última versión existente.
  - publicar un formulario genera una nueva versión publicada y sincroniza el enlace principal público.
  - archivar/eliminar un formulario no rompe ni borra los envíos históricos.
  - `form-submissions/{id}/link` solo admite `entity_type=client|prospect`.

## Actualizacion 2026-08-12 (`onboarding` guiado personal)
- Bienvenida staff:
  - el shell muestra una única vez el recorrido educativo a cada usuario que no tenga `user_settings.crm_guided_onboarding_v1` finalizado.
  - `POST router.php?view=onboarding&action=save_state` acepta exclusivamente `status=active|completed|dismissed` y `step=0..20`; responde JSON y sólo persiste el estado del usuario autenticado.
- Regla contractual:
  - no modifica `settings`, datos de empresa, SMTP, captcha, rutas ni permisos globales.
  - las pantallas del recorrido proceden de las guías contextuales disponibles para el grupo actual; la navegación mantiene el contrato HTMX de `#main-content` y la URL de `admin.php`.

## Actualizacion 2026-07-15 (`configuracion_general` / identidad legal del negocio)
- Ajustes staff:
  - `GET admin.php?view=configuracion&section=configuracion_general`
  - `POST router.php?view=configuracion&action=save_general`
- Compatibilidad wizard antiguo:
  - `POST router.php?view=configuracion_seguridad&action=first_setup_wizard` queda fuera del flujo de bienvenida y se conserva temporalmente sólo como endpoint legado.
- Regla contractual:
  - el core formaliza `settings.business_privacy_policy_url` como URL legal pública del negocio para consentimiento y tratamiento de datos.
  - esta clave debe preferirse sobre `business_website` en cualquier superficie pública que solicite aceptación RGPD.
  - el perfil agentic del tenant también puede leer y actualizar `business_privacy_policy_url`.

## Actualizacion 2026-07-09 (Knowledge / arranque staff core)
- Nueva vista core:
  - `GET admin.php?view=knowledge`
- Contrato HTMX interno base:
  - `GET router.php?view=knowledge`
  - `POST router.php?view=knowledge&action=create_book`
  - `POST router.php?view=knowledge&action=update_book`
  - `POST router.php?view=knowledge&action=update_book_status`: actualiza exclusivamente el estado editorial de una biblioteca desde la lista; requiere `knowledge.editar`, conserva título, contenido, visibilidad y responsable, y registra la transición en la actividad del libro.
  - `POST router.php?view=knowledge&action=delete_book`
  - `POST router.php?view=knowledge&action=create_article`
  - `POST router.php?view=knowledge&action=update_article`
  - `POST router.php?view=knowledge&action=delete_article`
  - `POST router.php?view=knowledge&action=create_page`
  - `POST router.php?view=knowledge&action=update_page`
  - `POST router.php?view=knowledge&action=delete_page`
  - `POST router.php?view=knowledge&action=save_steps_bulk`
  - `POST router.php?view=knowledge&action=save_tags`
  - `POST router.php?view=knowledge&action=save_book_members`
  - `POST router.php?view=knowledge&action=save_article_members`
  - `POST router.php?view=knowledge&action=save_book_portal_access`
  - `POST router.php?view=knowledge&action=save_article_portal_access`
  - `POST router.php?view=knowledge&action=upload_attachment`
  - `GET router.php?view=knowledge&action=download_attachment&id={attachment_id}`
- Query params operativos soportados en esta primera pasada:
  - `modo={lista|bibliotecas|articulos|paginas}`
  - `book_id={id}`
  - `article_id={id}`
  - `status={draft|published|archived}`
  - `visibility={internal|portal_shared}`
  - `search={texto}`
  - `sort={updated_desc|title_asc|book_asc|status_asc}`
  - `page_id={id}`
- Regla contractual:
  - `knowledge` es capacidad core, no módulo externo,
  - el modelo base expuesto por la UI es `biblioteca -> artículo -> página`,
  - la descarga de adjuntos staff sigue en `router.php`,
  - el portal cliente usa `GET portal.php?view_section=knowledge`,
  - el portal puede recibir:
    - `knowledge_book_id={id}`
    - `knowledge_article_id={id}`
    - `knowledge_page_id={id}`
    - `knowledge_search={texto}`
    - `knowledge_tag={slug}`
    - `knowledge_download_attachment_id={id}`
  - esta fase todavía no expone API pública REST del dominio.

## Actualizacion 2026-07-09 (Knowledge / REST y Agent API)
- Contrato REST nuevo:
  - `GET /api/v1/knowledge/books`
  - `GET /api/v1/knowledge/books/{id}`
  - `POST /api/v1/knowledge/books`
  - `PATCH /api/v1/knowledge/books/{id}`
  - `POST /api/v1/knowledge/books/{id}/portal-access`
  - `GET /api/v1/knowledge/articles`
  - `GET /api/v1/knowledge/articles/{id}`
  - `POST /api/v1/knowledge/articles`
  - `PATCH /api/v1/knowledge/articles/{id}`
  - `POST /api/v1/knowledge/articles/{id}/portal-access`
  - `GET /api/v1/knowledge/pages`
  - `GET /api/v1/knowledge/pages/{id}`
  - `POST /api/v1/knowledge/pages`
  - `PATCH /api/v1/knowledge/pages/{id}`
  - `POST /api/v1/knowledge/pages/{id}/steps`
  - `POST /api/v1/knowledge/pages/{id}/tags`
- Scopes nuevos:
  - `knowledge:read`
  - `knowledge:write`
  - `knowledge:publish`
- Contrato agentic nuevo:
  - `list_knowledge_books`
  - `create_knowledge_book`
  - `update_knowledge_book`
  - `publish_knowledge_book_portal`
  - `list_knowledge_articles`
  - `create_knowledge_article`
  - `update_knowledge_article`
  - `publish_knowledge_article_portal`
  - `list_knowledge_pages`
  - `read_knowledge_page`
  - `create_knowledge_page`
  - `update_knowledge_page`
  - `save_knowledge_page_steps`
  - `save_knowledge_page_tags`
- Regla contractual:
  - `GET /api/v1/agent/knowledge*` sigue reservado al runtime/memoria del agente,
  - el dominio documental empresarial vive en `/api/v1/knowledge/*`.

## Objetivo
Listar contratos externos e internos inamovibles que no deben romperse sin coordinacion.

## Actualizacion 2026-07-05 (CoreChat / hashtags y filtros)
- Endpoint interno nuevo:
  - `GET router.php?view=corechat&action=hashtag_lookup&q={texto}&limit={n}`
- Endpoint ampliado:
  - `GET router.php?view=corechat&action=topic_detail&topic_id={id}&tag={slug}&scope={topic|channel|global}`
  - `GET router.php?view=corechat&action=topic_detail&topic_id={id}&search={texto}&scope={topic|channel|global}`
  - `GET router.php?view=corechat&action=topic_detail&topic_id={id}&before_message_id={messageId}`
- Contrato funcional:
  - `hashtag_lookup` devuelve hashtags existentes para autocompletado del composer,
  - `topic_detail` puede responder el topic normal o una vista filtrada por hashtag,
  - `topic_detail` también puede responder una búsqueda textual o una búsqueda disparada desde la lupa superior,
  - `topic_detail` puede además devolver una página anterior del histórico usando `before_message_id`,
  - cuando el scope es `channel` o `global`, el payload puede incluir `related_topics` y origen `channel/topic` de cada mensaje.

## Actualizacion 2026-07-05 (hardening de seguridad sobre rutas existentes)
- `portal_impersonate.php` cambia de contrato operativo:
  - `GET portal_impersonate.php?client_id={id}` ya no impersona; solo presenta pantalla de confirmación.
  - `POST portal_impersonate.php` con `client_id` + `_csrf` válido ejecuta la impersonación.
- `POST router.php?view=channels&action=inbound` endurece autenticación:
  - exige firma HMAC SHA-256 del cuerpo bruto,
  - cabecera admitida: `X-Channel-Signature`, `X-CRM-Signature` o `X-Hub-Signature-256`,
  - secreto obtenido de `CHANNELS_INBOUND_SECRET` o `CHANNELS_INBOUND_SECRET_{PROVIDER}`.
- Endpoints laterales de notificaciones staff:
  - `POST actions/notifications/mark_read.php`
  - `POST actions/notifications/mark_all_read.php`
  - ambos quedan sujetos a la misma política `CSRF/origen` que `router.php`.

## Actualizacion 2026-07-05 (`store_builder` MVP comercial)
- Contrato público vigente del módulo:
  - `GET router.php?public_alias=tienda`
  - `POST router.php?public_alias=tienda`
- Contrato interno staff nuevo:
  - `GET router.php?view=store_builder_orders`
  - `GET router.php?view=store_builder_orders&action=list_orders&ajax=1`
  - `POST router.php?view=store_builder_orders&action=save_order_staff&ajax=1`
- Query params públicos soportados:
  - `cat={slug}` filtra catálogo por categoría.
  - `q={texto}` filtra catálogo por búsqueda libre.
  - `sort={relevance|price_asc|price_desc|name_asc}` ordena el catálogo público.
  - `product={slug}` abre ficha pública de producto.
  - `payment={success|cancel}` muestra estado post-checkout.
  - `order_id={payment_order_id}` referencia la orden core de cobro.
  - `store_order_id={store_order_id}` referencia la orden comercial local.
- Contrato funcional del `POST`:
  - payload JSON o form con `intent=checkout`,
  - `customer_name`,
  - `customer_email`,
  - `cart[]` con líneas `{id, qty}`.
- Contrato de ajustes staff ya ampliado:
  - `list_settings` y `save_settings` soportan además:
    - `home_product_ids[]|csv`
    - `home_category_ids[]|csv`
- Contrato staff de pedido:
  - `save_order_staff` admite:
    - `id`
    - `staff_status={new|reviewed|packed|fulfilled|cancelled}`
    - `internal_notes`
- Regla contractual:
  - el alias público sigue siendo el único contrato estable; no exponer `modules/store_builder/public/store.php` directamente.
  - el checkout público valida catálogo activo dentro del módulo antes de crear la orden core de pagos.
  - el retorno `success/cancel` no confirma el pago por query string; el módulo sincroniza el estado real desde `payment_orders`.
  - la bandeja `store_builder_orders` es staff-only y no sustituye la trazabilidad financiera del core; solo expone la lectura comercial del módulo.
  - `staff_status` y `internal_notes` no deben reinterpretar ni sobrescribir el estado financiero real del pago core.

## Actualizacion 2026-07-04 (CoreChat fundacional)
- Nuevo workspace core:
  - `admin.php?view=corechat`
- Nuevos contratos internos HTMX/router:
  - `router.php?view=corechat`
  - `router.php?view=corechat&action=bootstrap_state`
  - `router.php?view=corechat&action=unread_counters`
- Contrato de launcher:
  - el botón flotante global del shell navega a `view=corechat`,
  - no abre modal ni drawer efímero,
  - consume contadores de no leído/mención desde `unread_counters`.

## Entrypoints publicos
- `index.php`
- `admin.php`
- `portal.php`
- `install.php`
- `login.php`, `logout.php`, `portal_logout.php`
- `portal_impersonate.php` (uso staff autenticado con permiso `clientes.editar`)
- `forgot_password.php`, `reset_password.php`

## Contratos HTMX/router (staff)
- `router.php?view={vista}`
- `router.php?view={vista}&action={accion}`
- Vistas/acciones tecnicas relevantes:
  - `router.php?view=spotlight`
  - `router.php?view=topbar_icons`
  - `router.php?view=media&action=elfinder_connector`
  - `router.php?view=media&action=resolve_from_path`
  - `router.php?view=media&action=download`
  - `router.php?view=modulos&action=install`
  - `router.php?view=modulos&action=uninstall`
  - `router.php?view=modulos&action=migrate_installed`
  - `router.php?view=configuracion_api` + `_action=save_integration_rate_limit`
  - `router.php?view=configuracion_triggers`
  - `router.php?view=configuracion_pagos`
  - `router.php?view=payments&action=create_order`
  - `router.php?view=payments&action=create_checkout`
- `POST router.php?view=clientes&action=create`:
  - persona/autonomo requiere `email` valido y `portal_password` de al menos 8 caracteres;
  - el login portal se deriva de `email`, sin parametro de usuario separado;
  - envia bienvenida con enlace seguro por defecto; `portal_skip_welcome_email=1` crea sin comunicacion;
  - empresa conserva el contrato de representantes y no exige credencial propia.
- `POST router.php?view=clientes&action=update`:
  - persona/autonomo requiere `email`;
  - `portal_password` vacio conserva la contraseña vigente y un valor informado la reemplaza.

## Contratos portal/impersonacion
- `GET portal_impersonate.php?client_id={id}`
  - Requiere sesion staff valida.
  - Requiere permiso `crm_core:clientes.editar`.
  - No ejecuta la impersonacion; solo presenta confirmacion intermedia.
- `POST portal_impersonate.php`
  - Requiere sesion staff valida.
  - Requiere permiso `crm_core:clientes.editar`.
  - Requiere `_csrf` valido y politica same-origin.
  - Prepara y reactiva de forma puntual la cuenta portal de la persona; para empresa hace lo mismo con sus representantes y conserva la empresa como contexto activo.
  - Crea contexto de impersonacion en sesion de portal y redirige a `portal.php`.
- `GET portal_logout.php?return_to_crm=1`
  - Cierra sesion portal (incluyendo contexto de impersonacion) y redirige a `admin.php?view=clientes`.
- El contrato `toggle_portal_login` queda retirado de los routers staff: las cuentas portal de cliente son permanentes y no admiten bloqueo/desbloqueo desde la aplicación.

## API REST publica
- Base: `api/index.php` bajo `/api/`
- Recursos:
  - `/v1/ping`
  - `/v1/capabilities`
  - `/v1/agent/capabilities`
  - `/v1/agent/entities/{entity_type}/{id}`
  - `/v1/agent/related/{entity_type}/{id}/{collection}`
  - `/v1/agent/actions/{action}`
  - `/v1/clients`
  - `/v1/prospects`
  - `/v1/notes`
  - `/v1/tickets`
  - `/v1/booking`
  - `/v1/webhooks`
- `POST /v1/tickets` acepta campos antibot opcionales recomendados para formularios publicos:
  - `crm_hp` vacio,
  - `crm_form_started_at` con timestamp Unix.
  - El core puede bloquear solicitudes con honeypot relleno, timing automatizado o patrones SQLi/XSS.
- Contrato agentico canónico:
  - `GET /api/v1/agent/capabilities` descubre acciones y manifests modulares filtrados por scopes.
  - `GET /api/v1/agent/entities/{entity_type}/{id}` abre una entidad concreta con contexto operativo, memoria reciente y `related_collections` soportadas.
  - `GET /api/v1/agent/related/{entity_type}/{id}/{collection}` devuelve colecciones relacionadas de esa entidad dentro del mismo plano agentic.
  - `POST /api/v1/agent/actions/{action}` ejecuta comandos de negocio estables de alto nivel.
  - La respuesta contractual debe poder devolver:
    - `data.entity_type`
    - `data.entity_id`
    - `data.canonical_url`
    - `data.preview_url`
    - `data.ui_visible_in`
    - `data.warnings`
    - `data.payload`
  - En `agent/related`, los items deben venir normalizados y, si no son una entidad canónica, incluir `navigation_target` para indicar qué abrir a continuación.

## Documentacion API publica
- `/api/openapi.php`
- `/api/docs.php`
- `/api/guide.php`

## Convenciones de estabilidad
- No cambiar contratos sin plan de migracion.
- Si se depreca una ruta:
  - mantener compatibilidad temporal,
  - documentar fecha y reemplazo,
  - registrar impacto en changelog.

## Actualizacion 2026-04-28 (broker_hipotecario)
- Contratos internos relevantes del modulo:
  - `router.php?view=broker_simulador&action=save_simulacion`
  - `router.php?view=broker_expedientes&action=save_expediente`
  - `router.php?view=broker_expedientes&convert={sim_id}` (prefill de conversion simulacion -> expediente)
  - `router.php?view=broker_config&action=save_gasto`

## Regla clave
- Si cambia una ruta contractual, registrar plan de migracion/compatibilidad y actualizar esta hoja en el mismo cambio.

## Actualizacion 2026-07-03 (energia / conciliacion contable)
- Contrato HTMX interno relevante del modulo:
  - `router.php?view=energia_liquidacion_detalle&id={id}&account_focus={cuenta}`
  - `router.php?view=energia_liquidacion_detalle&id={id}&line_type={comision|recuperacion}`
  - `router.php?view=energia_liquidacion_detalle&id={id}&line_owner={nombre}`
  - `router.php?view=energia_liquidacion_detalle&id={id}&line_carrier={nombre}`
- Regla funcional contractual:
  - `account_focus` no abre una vista alternativa; reusa el mismo detalle de liquidación para filtrar preview contable y contexto de integridad por cuenta.
  - Las acciones del propio detalle que vuelven a renderizar la vista deben preservar este contexto mientras siga siendo aplicable.
  - `line_type` tampoco abre otra vista: reutiliza el mismo detalle para enfocar las líneas de comisiones o recoveries cuando la navegación llega desde comparativas o incidencias.
  - `line_owner` y `line_carrier` refinan la tabla de líneas dentro del mismo detalle y pueden activarse desde los resúmenes laterales de comercial y comercializadora.

## Actualizacion 2026-07-03 (energia / recalculado de liquidacion)
- Contratos HTMX internos relevantes del modulo:
  - `router.php?view=energia_liquidaciones&action=recalculate_liquidacion`
  - `router.php?view=energia_liquidaciones&action=recalculate_liquidaciones_batch`
  - `router.php?view=energia_liquidacion_detalle&action=recalculate_liquidacion&id={id}`
- Regla funcional contractual:
  - `recalculate_liquidacion` opera sobre la misma liquidación existente; no crea una nueva ni cambia el `periodo`.
  - Si el recalculado deja el preflight en estado bloqueado, la transacción debe abortarse y la liquidación previa debe permanecer intacta.
  - `recalculate_liquidaciones_batch` solo debe operar sobre los ids visibles enviados por la propia vista; no debe descubrir ni recalcular liquidaciones externas al contexto renderizado.

## Actualizacion 2026-07-04 (energia / bandeja dedicada de renovaciones)
- Contratos HTMX internos relevantes del modulo:
  - `router.php?view=energia_renovaciones`
- Regla funcional contractual:
  - `energia_renovaciones` es una bandeja específica de contratos `pendientes de renovar`; no sustituye el monitor general `energia_vencimientos`.
  - La vista debe respetar el mismo scope jerárquico por defecto del módulo (`director -> gerente -> comercial`) cuando entra sin filtros explícitos.
  - La acción operativa principal sigue siendo abrir `router.php?view=energia_contrato_form&id=0&renew_from={id}` para generar la renovación guiada desde el contrato origen.

## Actualizacion 2026-07-04 (energia / reapertura controlada de liquidaciones)
- Contratos HTMX internos relevantes del modulo:
  - `router.php?view=energia_liquidaciones&action=reopen_liquidacion`
  - `router.php?view=energia_liquidacion_detalle&action=reopen_liquidacion&id={id}`
- Regla funcional contractual:
  - `reopen_liquidacion` solo puede operar sobre liquidaciones no pagadas.
  - La reapertura es escalonada y conservadora:
    - `cerrada -> borrador`
    - `aprobada -> cerrada`
  - `pagada` no puede reabrirse desde este contrato; la vía soportada sigue siendo recalcular o ajustar explícitamente sin deshacer recoveries ya aplicadas.

## Actualizacion 2026-07-04 (energia / filtros operativos de liquidaciones)
- Contrato HTMX interno relevante del modulo:
  - `router.php?view=energia_liquidaciones`
- Query params operativos soportados:
  - `liq_estado={borrador|cerrada|aprobada|pagada}`
  - `liq_preflight={ok|blocked}`
  - `liq_periodo_desde={YYYY-MM}`
  - `liq_periodo_hasta={YYYY-MM}`
  - `liq_owner={user_id}`
  - `liq_carrier={carrier_id}`
  - `liq_sort={periodo_desc|periodo_asc|bruto_desc|bruto_asc|visible_desc|recoveries_desc}`
  - `liq_page={n}`
  - `liq_per_page={12|24|48|96}`
- Regla funcional contractual:
  - estos filtros refinan la bandeja, pero no amplían la visibilidad jerárquica del usuario; el scope automático del módulo sigue aplicando antes del render final.
  - `liq_owner` y `liq_carrier` deben operar sobre las líneas reales ya materializadas de cada liquidación y no sobre catálogos teóricos ajenos al período.
  - si `Energia · Liquidaciones` muestra preview del período abierto bajo esos filtros, esa previsión también debe heredar `liq_owner` / `liq_carrier` para no mezclar vista segmentada y preview global en la misma pantalla.
  - si la vista expone KPIs superiores con paginación activa, debe distinguir explícitamente entre total del conjunto filtrado y subtotal de la página renderizada.
  - `visible_desc` debe ordenar por el importe visible efectivo del scope/segmento actual, no por el bruto global del período.
  - `Recalcular visibles` solo debe operar sobre las liquidaciones visibles tras aplicar estos filtros y el scope efectivo.

## Actualizacion 2026-04-29
Contratos HTMX internos anadidos (core prospectos/tareas):
- `router.php?view=prospectos&modo=seguimiento`
- `router.php?view=prospectos&modo=seguimiento&action=update_followup_status`
- `router.php?view=prospectos&modo=seguimiento&action=save_followup_rating`
- `router.php?view=prospectos&modo=seguimiento&action=save_followup_routes`
- `router.php?view=tareas&action=save_steps_bulk`

Regla funcional contractual:
- No se permite eliminar rutas/pasos con elementos asignados (prospectos/tareas). El cliente debe moverlos antes.

Contratos de pagos anadidos:
- `POST payments_webhook.php?provider=stripe` (publico, sin sesion staff).
- `POST router.php?view=payments&action=create_order` (interno staff/auth).
- `POST router.php?view=payments&action=create_checkout` (interno staff/auth).

## 2026-04-29 - Contratos nuevos/ajustados
- `login.php`: acepta `POST auth_step=2fa` (`otp_code`, `use_recovery`).
- `portal.php`: acepta `POST auth_step=2fa` (`otp_code`, `use_recovery`).
- `portal.php`: acepta `POST portal_2fa_action={prepare_enable|confirm_enable|disable}`.
- Nuevos recursos publicos estables:
  - `GET /manifest.webmanifest`
  - `GET /service-worker.js`
  - `GET /offline.html`
  - `GET /assets/js/pwa-register.js`
- El Service Worker usa una caché estática ligada a `ASSET_VERSION`. Sólo aplica cache-first a `/assets/`; las respuestas PHP y demás recursos dinámicos permanecen en red. Las navegaciones son network-first y degradan exclusivamente a `offline.html`, sin conservar HTML autenticado.

## 2026-04-30 - Contratos internos anadidos
- Core ayuda:
  - `router.php?view=ayuda`
- Energia (operativa gerencias/estados/contratos):
  - `router.php?view=energia_gerencias&action=add_gerencia_miembro`
  - `router.php?view=energia_gerencias&action=remove_gerencia_miembro`
  - `router.php?view=energia_gerencias&action=save_gerencia_config`
  - `router.php?view=energia_admin&action=save_settings`
  - `router.php?view=energia_estados&action=update_estado_layout`
  - `router.php?view=energia_contratos&action=update_contract_status`

## 2026-07-02 - Energia contextual por cliente
- Se mantienen las mismas vistas internas del modulo, pero ahora admiten entrada contextual por cliente:
  - `GET router.php?view=energia_contratos&client_id={client_id}`
  - `GET router.php?view=energia_contratos&modo=kanban&client_id={client_id}`
  - `GET router.php?view=energia_contrato_form&id=0&client_id={client_id}`
- Naturaleza del contrato:
  - son rutas internas HTMX/staff del modulo;
  - permiten abrir Energia desde la ficha 360 de cliente sin hardcodear lógica en el core.

## 2026-04-30 - Calendario interno v1
- Nuevo contrato interno JSON:
  - `GET router.php?view=calendario&action=events`
- Query params soportados:
  - `start` (datetime parseable)
  - `end` (datetime parseable)
  - `month` (`YYYY-MM`) fallback cuando no se envian `start/end`
  - `scope` (`global|client|prospect|module`)
  - `scope_id` (entero)
  - `sources` (csv de fuentes, ej. `core,booking`)
- Salida:
  - `ok`, `range`, `scope`, `events[]` en formato canonico para UI mensual/semanal/diaria.

## 2026-04-30 - Calendario: redimensión fase 1
- Nuevo action interno `resize_event` en `router.php` para ajustar duración de eventos.
- Implementación inicial conectada a tareas core (`due_at`) con validaciones de rango y duración mínima.
- Vista semanal añade controles rápidos de duración y mantiene feedback inline no bloqueante.

## 2026-04-30 - Resize contrato ampliado
- `resize_event` admite `start_at/end_at` explícitos para eventos de rango real.
- Compatibilidad mantenida con tareas core usando fallback a `tasks.start_at/due_at`.

## 2026-04-30 - Calendario escritura multifuente
- `POST router.php?view=calendario&action=move_event`:
  - soporta `source=core,type=task` y `source=booking,type=booking|booking_appointment`.
- `POST router.php?view=calendario&action=resize_event`:
  - soporta `source=core,type=task` y `source=booking,type=booking|booking_appointment`.

## 2026-04-30 - Contratos internos Layout Builder
- Lectura de catalogo de widgets por scope:
  - `GET router.php?view=layout&action=widgets&scope={scope}`
- Lectura de layout persistido por entidad y breakpoint:
  - `GET router.php?view=layout&action=load&scope={scope}&scope_entity_id={id}&breakpoint={desktop|tablet|mobile}`
- Guardado de layout:
  - `POST router.php?view=layout&action=save`
  - payload: `scope`, `scope_entity_id`, `breakpoint`, `layout` (JSON), `meta` (JSON)
- Reset de layout del usuario:
  - `POST router.php?view=layout&action=reset`
- Scopes usados en core actualmente:
  - `client_profile`
  - `prospect_profile`

## 2026-04-30 - Contrato de persistencia grillas (user settings)
- Se amplia contrato de guardado de preferencias de usuario:
  - `POST actions/usuarios/save_setting.php`
- Claves de grilla soportadas:
  - `prospects_grid_view_v1`
  - `clients_grid_view_v1`
  - `tickets_grid_view_v1`
  - `tasks_grid_view_v1`
  - `notes_grid_view_v1`
  - `users_grid_view_v1`
  - `audit_grid_view_v1`
  - `modules_catalog_grid_view_v1`
  - `energia_liquidaciones_view_v1`
- Payload contractual:
  - `setting_key` (string permitido en whitelist)
  - `setting_value` (JSON con `sort` y `columns`)

## 2026-07-04 - Preferencia de vista en `energia_liquidaciones`
- `POST actions/usuarios/save_setting.php`
  - `setting_key=energia_liquidaciones_view_v1`
  - `setting_value` JSON con:
    - `sort`
    - `per_page`
- Regla contractual:
  - esta preferencia solo guarda la forma de lectura personal de la bandeja (`orden` + `por página`);
  - no debe persistir filtros económicos o de período que cambien el dataset visible del usuario.

## 2026-05-01 - Contratos API inbound (publicos)
- Gestion de mappings inbound:
  - `GET /api/v1/inbound/mappings`
  - `POST /api/v1/inbound/mappings`
  - `PATCH /api/v1/inbound/mappings/{id}`
  - `DELETE /api/v1/inbound/mappings/{id}`
  - `POST /api/v1/inbound/mappings/{id}/test` (simulacion, no inserta entidad)
- Ingesta inbound real:
  - `POST /api/v1/inbound/{event}`
- Headers contractuales de seguridad:
  - `X-CRM-Signature` (si el mapping exige firma HMAC SHA-256)
  - `X-Idempotency-Key` (deduplicacion por `mapping + event + key`)

## 2026-05-01 - Contrato de administracion API por secciones
- Se mantiene ruta base:
  - `router.php?view=configuracion_api`
- Se mantiene contrato de acciones POST existentes, pero ahora con guardas de permiso por seccion:
  - keys: `create_api_key`, `update_api_key`, `revoke_api_key`, `delete_api_key`
  - general: `save_api_settings`, `save_integration_rate_limit`
  - webhooks salientes: `create_webhook`, `delete_webhook`
  - inbound: `create_inbound_mapping`, `update_inbound_mapping`, `delete_inbound_mapping`, `test_inbound_mapping`, `cleanup_inbound_sandbox`
- Permisos contractuales de acceso por seccion:
  - `crm_core:configuracion_api.ver_general`
  - `crm_core:configuracion_api.ver_keys`
  - `crm_core:configuracion_api.ver_webhooks`
  - `crm_core:configuracion_api.ver_inbound`
  - `crm_core:configuracion_api.ver_salud`
  - `crm_core:configuracion_api.ver_referencia`

## 2026-05-01 - Calendario interno (preview de evento core)
- Nuevo action interno de preview:
  - `GET router.php?view=calendario&action=preview_event&id={event_id}`
- Contrato de uso:
  - pensado para modal HTML de vista previa,
  - no rompe `preview_task` ni `preview_note`.

## 2026-05-01 - API staff movil (publica v1)
- Nuevos contratos REST publicos:
  - `POST /api/v1/staff/auth/login`
  - `GET /api/v1/staff/auth/me`
  - `GET /api/v1/staff/members?for=tasks|notes|calendar`
  - `GET /api/v1/staff/tasks`
  - `POST /api/v1/staff/tasks`
  - `POST /api/v1/staff/tasks/{id}/complete`
  - `PATCH /api/v1/staff/tasks/{id}/step`
  - `GET /api/v1/staff/notes`
  - `POST /api/v1/staff/notes`
  - `GET /api/v1/staff/notes/{id}`
  - `PUT /api/v1/staff/notes/{id}`
  - `GET /api/v1/staff/calendar`
  - `POST /api/v1/staff/calendar`
- Headers contractuales:
  - `X-API-Key: crm_<...>` (obligatorio)
  - `Authorization: Bearer stf_<...>` (token staff de sesion)
  - `X-Staff-Token: stf_<...>` (fallback para hosts que no propagan Authorization)
- `POST /api/v1/staff/auth/login`:
  - con credenciales correctas de una cuenta con 2FA y sin `otp`, responde `401` con `error_code=two_factor_required`;
  - con `otp` inválido mantiene el rechazo `401` sin revelar información adicional de la cuenta.
- Los bearer `stf_` se invalidan en la siguiente petición autenticada si cambia
  `users.password_hash`. El token no contiene la contraseña: el servidor
  contrasta una huella interna de la credencial en la sesión cacheada.
- Los bearer staff se renuevan por cada petición autenticada y vencen tras 365
  días sin uso; la persistencia local protegida por PIN no amplía un bearer
  revocado o inactivo.
- `GET /api/v1/staff/auth/me`:
  - añade `tenant.name` y `tenant.city` para personalizar la portada móvil con la identidad y ubicación configuradas por la empresa.
- Regla operativa 2026-06-30:
  - `POST /api/v1/staff/tasks` debe persistir tareas compatibles con el core visual del CRM.
  - `GET /api/v1/staff/tasks` incluye `steps` (pasos activos y ordenados del flujo) y en cada item `step_id`, `step_name`, `labels` y `assignees`; mantiene el alcance de creador o asignado de la sesión staff.
  - `PATCH /api/v1/staff/tasks/{id}/step` mueve una tarea visible a un `step_id` activo y exige la capacidad staff `tasks.move` (derivada de `tareas.editar`).
  - `POST /api/v1/staff/notes` queda habilitado para alta real de notas desde agentes o app staff.
  - `GET /api/v1/staff/members` devuelve solo usuarios activos del `group_id` de la sesión y requiere capacidad `create` del recurso indicado.
  - `POST|PUT /api/v1/staff/tasks` y `POST|PUT /api/v1/staff/notes` aceptan `assignee_ids`; la consulta móvil de notas queda limitada a creador o asignado.
  - `POST /api/v1/staff/calendar` acepta el contrato breve `title`, `description`, `start_at`, `end_at` y `staff_user_ids`; fuerza evento compartido y notificación `staff_only` para no abrir en móvil configuración avanzada del calendario.
  - `POST|PUT /api/v1/notes` debe responder correctamente con scope `notes:write` aunque la key no incluya `notes:read`.
  - `/api/v1/notes` no puede asumir que existen ya `core_note_tags` o `core_note_media_links`; debe tolerar tenants legacy igual que la capa web.

## 2026-07-23 - Push móvil FCM (staff)
- Se mantienen las notificaciones Web Push del navegador y se añade el canal nativo FCM, siempre en cola y sin exponer credenciales Firebase al dispositivo.
- Nuevas rutas autenticadas con la sesión staff:
  - `POST /api/v1/staff/mobile-push/devices`
  - `DELETE /api/v1/staff/mobile-push/devices`
- Alta: recibe `token`, `platform=android|ios` y opcionalmente `app_version`; el token se asocia al `user_id` de la sesión, nunca a un `user_id` enviado por el cliente.
- Baja: recibe el mismo `token` y sólo puede desactivar un registro perteneciente al usuario staff autenticado.
- Los eventos de automatización `send_push_notification` se entregan por Web Push y FCM. Si el tenant no dispone del secreto FCM o el usuario no tiene dispositivo registrado, la automatización y el canal web no fallan.
- Las notificaciones core que no declaran `skip_push` se duplican también hacia FCM; cubren asignaciones y avisos operativos de tareas, agenda y tickets sin acoplar cada módulo a Firebase.

## 2026-06-23 - Dashboard drill-down / Tareas preset interno
- El dashboard staff ya navega a superficies operativas reales desde widgets KPI/listas.
- Se añade soporte interno en `Tareas` para drill-down exacto de vencidas:
  - `router.php?view=tareas&modo=lista&dashboard_preset=overdue`
- Naturaleza del contrato:
  - es un preset interno de entrada para UX del dashboard;
  - no sustituye a los filtros manuales existentes (`status`, `due_date`, `assignee_id`, etc.).

## 2026-05-01 - Contratos internos anadidos (snapshots y cron operativo)
- Reversion de snapshots en entidades core:
  - `POST router.php?view=clientes&action=revert_snapshot`

## 2026-05-26 - Contrato operativo Docker Update (version visible en tenant/email)
- Se mantiene el contrato CLI:
  - `python docker/update_tenants.py --base-dir <stack>/tenants --tag <tag> --yes`
- Regla operativa obligatoria en cada update:
  - `APP_VERSION` del tenant (`.env.crm`) debe sincronizarse desde `docker/tenant/.env.crm.example` antes de `compose up` y antes del envio de correo de actualizacion.
- Efecto contractual:
  - la version mostrada en ajustes del CRM y en el correo de "tenant actualizado" debe coincidir con la version de plantilla del release.
  - `POST router.php?view=prospectos&action=revert_snapshot`
- Cron unificado (salida JSON ampliada):

## 2026-05-04 - Contratos modulares nuevos (escuela_natacion)
- Nuevas vistas modulares disponibles via router:
  - `router.php?view=natacion_alumnos`
  - `router.php?view=natacion_pool_tetris`
  - `router.php?view=natacion_lista_espera`
  - `router.php?view=natacion_finanzas`
- Nota contractual:
  - el modulo no expone dashboard propio en menu;
  - los widgets del dominio se integraran en dashboard core por mounts en fases siguientes.
  - `php bin/cron_entry.php`
  - nuevos bloques de estado:
    - `inactivity`
    - `api_key_rotation`

## 2026-05-02 - DataPort core en clientes
- Nuevos contratos internos:
  - `POST router.php?view=clientes&action=dataport_import&entity=clients`

## 2026-06-24 - Booking engine profile API
- Nuevos contratos REST publicos del motor de reservas:
  - `GET /api/v1/booking/profile`
  - `PATCH /api/v1/booking/profile`
  - `GET /api/v1/booking/capabilities`
- Naturaleza del contrato:
  - exponen el perfil activo unico del motor booking y sus capacidades derivadas;
  - el runtime actual solo soporta `generic`, pero el contrato queda listo para perfiles avanzados futuros.
  - `GET router.php?view=clientes&action=dataport_export&entity=clients`

## 2026-05-22 - Calendario core nativo FullCalendar
- `router.php?view=calendario` queda resuelto de forma nativa a `views/calendario_fullcalendar.php`.
- Contratos internos activos para el motor calendario:
  - `GET router.php?view=calendario&action=feed`
  - `GET router.php?view=calendario&action=event_payload&id={event_id}`
  - `POST router.php?view=calendario&action=create_event`
  - `POST router.php?view=calendario&action=update_event`
  - `POST router.php?view=calendario&action=delete_event`
  - `POST router.php?view=calendario&action=move_event`
  - `POST router.php?view=calendario&action=resize_event`
  - `POST router.php?view=calendario&action=send_event_invites`
  - `POST router.php?view=calendario&action=send_event_reminder`
- Contratos internos de preview rapido:
  - `GET router.php?view=calendario&action=preview_event&id={event_id}`
  - `GET router.php?view=calendario&action=preview_task&id={task_id}`
  - `GET router.php?view=calendario&action=preview_note&id={note_id}`
  - `GET router.php?view=calendario&action=preview_ticket&id={ticket_id}`
  - `GET router.php?view=calendario&action=preview_prospect&id={prospect_id}`
  - `GET router.php?view=calendario&action=preview_client&id={client_id}`
  - `GET router.php?view=calendario&action=preview_docuinmo_item&id={item_id}`
  - `GET router.php?view=calendario&action=preview_clientes_peludos_event&id={event_id}`
- Regla de click de evento:
  - el click sobre eventos del calendario debe abrir preview limpia dentro del runtime del calendario;
  - la edición queda como CTA explícita desde la preview o desde el menú contextual;
  - los providers modulares deben preferir `href` de preview sobre abrir formularios o expedientes crudos directamente.
- Regla de invitaciones:
  - `event_payload` puede incluir `invitees` para reflejar invitados externos;
  - los eventos core `meeting|event` pueden disparar invitaciones o recordatorios desde menú contextual, preview o API interna sin abrir el formulario crudo.
- Compatibilidad contractual:
  - `POST router.php?view=clientes&action=import` se mantiene y enruta al nuevo motor DataPort.
  - `GET router.php?view=clientes&action=export` se mantiene como alias.
- Permisos:
  - import requiere `crm_core:clientes.importar`
  - export requiere `crm_core:clientes.exportar`

## 2026-05-24 - Contrato de layouts UI por usuario (GridStack)
- Se mantiene endpoint interno de preferencias:
  - `POST actions/usuarios/save_setting.php`
- Contrato vigente para layouts:
  - `key` debe cumplir `ui_layout_[a-z0-9_]{3,80}`.
  - `value` debe ser JSON valido.
- Claves operativas activas:
  - `ui_layout_notes_sticky_v1` (layout de notas modo sticky).
- Nota de compatibilidad:
  - claves fuera del patron `ui_layout_*` son rechazadas para layouts y no persisten.

## 2026-05-02 - DataPort core en prospectos
- Nuevos contratos internos:
  - `POST router.php?view=prospectos&action=dataport_import&entity=prospects`
  - `GET router.php?view=prospectos&action=dataport_export&entity=prospects`
- Compatibilidad contractual:
  - `POST router.php?view=prospectos&action=import` se mantiene como alias.
  - `GET router.php?view=prospectos&action=export` se mantiene como alias.
- Permisos:
  - import requiere `crm_core:prospectos.importar`
  - export requiere `crm_core:prospectos.exportar`

## 2026-05-02 - DataPort core en tareas
- Nuevos contratos internos:
  - `POST router.php?view=tareas&action=dataport_import&entity=tasks`
  - `GET router.php?view=tareas&action=dataport_export&entity=tasks`
- Compatibilidad contractual:
  - `POST router.php?view=tareas&action=import` se mantiene como alias.
  - `GET router.php?view=tareas&action=export` se mantiene como alias.
- Parametros relevantes:

## 2026-05-24 - Contratos internos/publicos de Ideas (Whiteboards)
- Vista core:
  - `GET router.php?view=whiteboards`
  - `GET router.php?view=whiteboards&modo=editor&id={id}`
- Acciones internas (staff autenticado):
  - `POST router.php?view=whiteboards&action=save`
  - `POST router.php?view=whiteboards&action=update_meta`
  - `POST router.php?view=whiteboards&action=delete`
  - `POST router.php?view=whiteboards&action=clone`
  - `POST router.php?view=whiteboards&action=share_create`
  - `POST router.php?view=whiteboards&action=share_revoke`
  - `GET router.php?view=whiteboards&action=libraries&ajax=1`
- Contrato publico readonly:
  - `GET public_whiteboard.php?t={token}`
  - token revocable y acceso solo visualizacion (sin mutaciones).

## 2026-05-29 - Contratos internos hover card + rating
- Nuevas rutas internas activas:
  - `GET router.php?view=hover_card&entity_type={client|prospect|user}&entity_id={id}`
  - `POST router.php?view=hover_card&action=save_rating`
- Regla contractual:
  - `save_rating` solo admite `rating` en rango `0..5`.
  - el `entity_type` debe ser uno de `client|prospect|user`.
  - la mutacion exige permiso de edicion de la entidad.
  - import: `file` (multipart CSV), `dry_run` (`0|1`), `truncate_existing` (`0|1`, opcional)
  - export: `search`, `status`
- Permisos:
  - import requiere `crm_core:tareas.importar`
  - export requiere `crm_core:tareas.exportar`

## 2026-05-05 - Contratos modulares nuevos (landing_builder)
- Nueva vista modular interna:
  - 
outer.php?view=landing_builder_panel
- Nuevas acciones modulares internas:
  - POST router.php?view=landing_builder_panel&action=save_landing
  - POST router.php?view=landing_builder_panel&action=delete_landing
- Nuevo endpoint publico modular:
  - GET|POST /landing?slug=<slug> (alias publico configurable desde Configuracion > Modulos).
  - fallback sin rewrite: 
outer.php?public_alias=landing&slug=<slug>.
- Regla funcional contractual:
  - solo se renderizan landings con estado published.
  - el POST CTA crea/actualiza prospects y registra captura en mod_landing_builder_leads.

## 2026-05-05 - Contrato interno de mapa cliente (core)
- Sin nuevos endpoints HTTP.
- Contrato técnico de carga bajo demanda:
  - la vista declara la capacidad `core.geo.leaflet` y espera `CRMAssetLoader.load('geo')`:

## 2026-05-21 - Politica de alias publicos (sin wrappers fisicos)
- Los alias publicos de modulos se resuelven por `router.php?public_alias=...` y/o rewrite del webserver a esa entrada.
- Se elimina la estrategia de carpetas wrapper en raiz (`/<alias>/index.php`).
- Regla de arquitectura: el core no mantiene carpetas fisicas para endpoints de modulos externos.
    - `assets/vendor/leaflet/leaflet.css`
    - `assets/vendor/leaflet/leaflet.js`
    - `assets/js/core-geo.js` e iconos marker locales (`marker-icon*.png`, `marker-shadow.png`)
  - `admin.php` no declara estos assets globalmente; después de la promesa son válidos `window.L` y `window.CoreGeoMap`.
- Contrato de datos del widget en cliente 360:
  - contenedor con atributos:
    - `data-client-map="1"`
    - `data-latitude`
    - `data-longitude`
- Regla funcional:
  - si faltan coordenadas en `clients`, el widget no geocodifica en frontend y muestra estado de ausencia de coordenadas.

## 2026-05-06 - Contratos internos de estabilidad en Tareas y Cliente 360
- Tareas (interno HTMX):
  - se consolida uso de `router.php?view=tareas&modo=lista&reset_view=1...` para resetear preferencias persistidas de vista/filtros del usuario.
  - `router.php?view=tareas` mantiene contrato de filtros por query y se usa como fuente unica para refresco de lista/resumen/plan.
- Cliente 360 (interno HTMX):
  - las acciones de widgets en detalle de cliente mantienen contrato de respuesta parcial sobre contenedores internos (no swap global sobre `#main-content`) para preservar layout y estado de pantalla.

## 2026-05-07 - Contratos internos de estabilidad operativa
- Nuevo contrato interno de administración de permisos por grupos:
  - `POST router.php?view=configuracion_seguridad&action=apply_permission_template`
  - acepta `group_ids[]`, `permission_template`, `source_group_id` opcional y `bulk_mode` (`preview` o `apply`); exige `crm_core.modulos.permisos`.
  - `preview` no persiste; `apply` confirma en UI, ejecuta una transacción, rechaza modificar grupos administrativos y genera auditoría.
- Nuevo contrato interno de mantenimiento de esquema desde admin:
  - `POST router.php?view=configuracion_seguridad&action=run_migrations`
  - uso previsto: ejecucion manual de migraciones core en entornos sin pipeline CLI.
- Politica contractual de runtime:
  - migraciones automaticas web quedan desaconsejadas como default operativo; el camino recomendado es CLI o accion manual administrativa.
- Contrato HTMX de shell reforzado:
  - la navegacion sidebar sincroniza reemplazo sobre `#main-content` para evitar condiciones de carrera de swaps concurrentes.

## 2026-05-09 - Contratos del control-plane (aplicacion separada)
- Base app (`docker/control_plane/app.py`):

## 2026-08-01 - Recuperación de contraseña del Control Plane
- `GET|POST /forgot-password`: solicita un enlace temporal para una cuenta activa del Control Plane; aplica CSRF y Turnstile cuando `CP_LOGIN_TURNSTILE_ENABLED=1` con credenciales configuradas y no revela si el correo existe.
- `GET|POST /reset-password?token={token}`: valida un token hashado, de un solo uso y con caducidad; actualiza el hash de `users.password_hash` y deja inutilizados los tokens anteriores de esa cuenta.
- La recuperación tenant sigue siendo responsabilidad de `forgot_password.php` y `reset_password.php`, compartida por staff y portal cliente mediante `src/Auth/password_reset.php`.

## 2026-07-21 - Ciclo de baja Stripe y retención de tenant
- `POST /stripe/webhook` mantiene el contrato público ya existente y añade, para `customer.subscription.deleted`:
  - clasificación de actividad fiscal del tenant;
  - suspensión efectiva del contenedor;
  - ventana de retención `standard` (30 días) o `fiscal` (90 días);
  - aviso inicial al partner y administrador.
- El worker interno del control-plane, sin endpoint público adicional, programa:
  - recordatorios semanales durante la retención;
  - job persistente `tenant_retention_purge` al vencimiento;
  - purga física mediante `destroy_tenant_completely()` solo después de vencer la ventana.
- Antes de la suspensión, el aviso de cancelación ordena descargar Facturación > Trazabilidad. Una vez suspendido, la recuperación del servicio se gestiona antes del vencimiento; no hay acceso abierto indefinido al CRM.

## 2026-05-10 - Contratos de sincronizacion modular post-update
- Nuevo contrato CLI interno:
  - `php bin/sync_module_registry.php`
- Contrato operativo Docker actualizado:
  - `docker/update_tenants.py` ejecuta por tenant:
    1) `bin/migrate_core_and_modules.php` (fallback `bin/migrate_modules.php`)
    2) `bin/sync_module_registry.php`
  - `docker/deployer_local.py` ejecuta la misma sincronizacion tras migraciones.
- Regla contractual:
  - la consistencia de alias/rutas publicas de modulos queda garantizada por CLI, no por navegacion manual de admin.

## 2026-05-10 - HORECA ruta publica por carta
- Contrato publico funcional:
  - `router.php?public_alias=menu&carta=<slug>`
  - fallback directo de modulo: `modules/horeca/public/menu.php?carta=<slug>`
- Semantica:
  - `carta` identifica la carta activa a renderizar.
  - si `carta` no existe, el modulo usa primera carta activa disponible.
  - `GET|POST /login`
- `POST /logout` (requiere `_csrf` de la sesión)
- `GET /admin`
- `POST /admin/partners` (alta partner)
- `POST /admin/partners/{partner_id}/module-grants` (habilita módulos que el partner puede regalar)
- `POST /admin/partners/{partner_id}/module-grants/{module_slug}/delete` (retira ese grant del partner)
- `POST /admin/direct-invitations` (envía una invitación directa de prueba de 14 días a Cuenta autenticada)
- `POST /admin/partners/{partner_id}/reset-password` (requiere `_csrf`)
- `POST /admin/partners/{partner_id}/delete` (requiere `_csrf`)
- `POST /admin/tenants/create` (provision directo admin)
- `POST /admin/tenants/{slug}/module-entitlements` (concede un módulo gratis a un tenant final)
- `POST /admin/tenants/{slug}/module-entitlements/{module_slug}/delete` (revoca esa concesión)
- `POST /admin/tenants/{slug}/integration-client/provision` (sólo
  superadministración y CSRF; instala o reconcilia la credencial interna de
  integraciones de un tenant activo mediante recreación controlada de su app;
  no devuelve ni registra el secreto)
- `GET|POST /order` (solo compatibilidad de enlaces directos legacy con `token`; sin token redirige a `/account`)
- `POST /admin/tenants/update` (update masivo por tag)
- `POST /admin/tenants/{slug}/{action}` con `action in {start,stop,restart}` (requiere `_csrf`)
- `POST /admin/request/{id}/approve` (requiere `_csrf`; conserva el aviso de acción retirada)
- `POST /admin/request/{id}/reject` (requiere `_csrf`; conserva el aviso de acción retirada)
- Regla transversal del Control Plane: toda mutación autenticada de Admin o
  Partner requiere el campo de formulario `_csrf`; quedan fuera únicamente
  Stripe, APIs con firma/HMAC y flujos públicos que no usan la sesión del panel.
- `GET /partner`
- `POST /partner/requests`
- `POST /partner/tenants/{slug}/module-entitlements` y
  `POST /partner/tenants/{slug}/module-entitlements/{module_slug}/delete`
  se conservan sólo como compatibilidad: no conceden ni revocan derechos.
- Reglas del contrato de alta comercial:
  - partner conserva su propio asistente, ofertas y descuentos;
  - `/admin/tenants/create` solo crea `admin_courtesy`, sin oferta ni Checkout;
  - `/account/onboarding` es la única alta directa y crea la prueba de 14 días sólo después de identificar al titular; las invitaciones directas conservan ese mismo flujo y correo obligatorio;
  - `/order` no admite embedding, formulario, Checkout ni provisioning: solo preserva enlaces históricos con token mediante redirección interna segura.
- Los `partner_module_grants` y los grants históricos siguen legibles, pero no
  autorizan nuevas concesiones. Los módulos gratuitos se reclaman desde el
  CRM delegado como `free_claim` del tenant; una compra de pago sólo la inicia
  el titular, como se define en el contrato de onboarding asistido.
- Contrato operativo de provision backend:
  - control-plane ejecuta `docker/deployer_local.py --non-interactive ... --send-email --mail-to ...`.
- Contrato operativo de update backend:
  - control-plane ejecuta `docker/update_tenants.py --base-dir <stack>/tenants --tag <tag> --yes`.


## 2026-05-13 - Contrato universal de comunicadores externos
- El core no define rutas exclusivas por proveedor (WhatsApp/Telegram/SMS/etc.).
- Entrada oficial de eventos inbound desde conectores externos:
  - `POST router.php?view=channels&action=inbound`
- Reglas contractuales:
  - consumo server-to-server (sin sesion staff),
  - autenticacion/firma gestionada por el conector externo,
  - normalizacion del payload al contrato canonico de canales antes de persistir.
- Salida/dispatch desde CRM:
  - la emision se orquesta por integraciones externas configuradas en `Configuracion > API & Webhooks`.
  - el core mantiene trazabilidad neutral por `platform` y `external_ref`.


## Actualizacion 2026-05-22 (contrato interno de notas enriquecidas)
- Sin cambios en endpoints públicos `/api/v1/*`.
- Contratos internos existentes de notas se mantienen:
  - `POST router.php?view=notas&action=create`
  - `POST router.php?view=notas&action=update`
- Ampliacion de payload interno (retrocompatible):
  - `content_json` opcional (JSON Editor.js).
  - `content` sigue siendo obligatorio como fallback canonico para legacy.

## Actualizacion 2026-05-24 (automatizador visual core)
- Vista standalone:
  - `GET router.php?view=configuracion_triggers`
  - `POST router.php?view=configuracion_triggers`
- Acciones internas del builder/simulador:
  - `_action=save_trigger`
  - `_action=toggle_trigger`
  - `_action=delete_trigger`
  - `_action=install_presets`
  - `_action=simulate_chain`
  - `_action=run_signals_now`
  - `_action=run_inactivity_now`
- Exportacion de simulacion:
  - `GET router.php?view=configuracion_triggers&export_sim=json`
  - `GET router.php?view=configuracion_triggers&export_sim=csv`
- Contrato de extensibilidad:
  - nodos base desde `config/automation_nodes.php`.
  - nodos de modulos externos via `modules/*/manifest.json -> automation_nodes`.

## 2026-05-25 - Contratos internos nuevos/estabilizados
- Calendario sincronizable externo (interno/publico tokenizado):
  - `GET router.php?view=calendario&action=ics&token={token}`
  - `POST router.php?view=calendario&action=regen_ics_token`
  - `GET router.php?view=calendario&action=sync_links` (bloque UI de enlaces/QR)
- Intranet (core):
  - `GET router.php?view=intranet`
  - `GET router.php?view=intranet&action=load_layout&ajax=1&scope_key={k}&layout_mode={group|personal}`
  - `POST router.php?view=intranet&action=save_layout`
  - `POST router.php?view=intranet&action=save_news`
  - `POST router.php?view=intranet&action=delete_news`
- Propuestas y presupuestos (core):
  - `GET router.php?view=propuestas_presupuestos`
  - `GET router.php?view=propuestas_presupuestos&open_create={proposal|budget}`
  - `GET router.php?view=propuestas_presupuestos&action=thread_messages&budget_id={id}`
  - `POST router.php?view=propuestas_presupuestos&action=save_proposal`
  - `POST router.php?view=propuestas_presupuestos&action=save_budget`
  - `POST router.php?view=propuestas_presupuestos&action=delete_proposal`
  - `POST router.php?view=propuestas_presupuestos&action=delete_budget`
  - `POST router.php?view=propuestas_presupuestos&action=migrate_to_budget`
  - `POST router.php?view=propuestas_presupuestos&action=update_proposal_status`
  - `POST router.php?view=propuestas_presupuestos&action=update_budget_status`
  - `POST router.php?view=propuestas_presupuestos&action=send_document_email`
  - `POST router.php?view=propuestas_presupuestos&action=thread_post`
  - `POST router.php?view=propuestas_presupuestos&action=save_grid_config`
  - las mutaciones de formulario anteriores conservan redirect PRG hacia `admin.php?view=propuestas_presupuestos` sin HTMX; con `HX-Request: true` responden el fragmento actualizado para `#main-content` y `HX-Push-Url: admin.php?view=propuestas_presupuestos`;
  - los endpoints JSON `update_proposal_status`, `update_budget_status` y `thread_post` mantienen su formato y no participan en ese swap;
  - contrato interno vigente:
    - el hilo staff solo existe para `budget`, no para `proposal`;
    - el contador de conversación se expone ya en el listado antes de abrir el modal;
    - el modal flotante usa stream con `max-height + overflow-y-auto` para no romper la vista cuando hay muchos mensajes.

## 2026-05-27 - Contrato global de creacion contextual (`Nuevo`)
- Regla inamovible:
  - CTA `Nuevo` en top header o en vistas internas debe abrir formulario de creacion en contexto operativo, no dashboard de modulo.
- Patron de ruta contractual:
  - `router.php?view=<modulo>&modo=lista&open_create=1`
- Aplicaciones consolidadas en core:
  - `router.php?view=clientes&modo=lista&open_create=1`
  - `router.php?view=prospectos&modo=lista&open_create=1`
  - `router.php?view=tareas&modo=lista&open_create=1`
  - `router.php?view=notas&modo=lista&open_create=1`

## 2026-05-27 - Contratos internos/publicos de modulo Contracts
- Vista y acciones internas:
  - `GET router.php?view=contracts_panel`
  - `GET router.php?view=contracts_form&id={id}`
  - `POST router.php?view=contracts_panel&action=save_contract`
  - `POST router.php?view=contracts_panel&action=send_signature_link&ajax=1`
  - `GET router.php?view=contracts_panel&action=download_signed_pdf&id={contract_id}`
- Firma publica externa:
  - `GET|POST contracts_sign.php?token={token}`

## 2026-06-04 - Contratos internos/publicos de modulo `real_estate`
- Vistas internas activas:
  - `GET router.php?view=re_panel`
  - `GET router.php?view=re_form&id={property_id}`
  - `GET router.php?view=re_map`
- Acciones internas activas:
  - `POST router.php?view=re_form&action=save_property`
  - `GET router.php?view=re_form&action=search_address&ajax=1&q={texto}`
  - `POST router.php?view=re_panel&action=delete_property`
  - `POST router.php?view=re_form&action=upload_image`
  - `POST router.php?view=re_form&action=delete_image`
- Contrato UI staff:
  - `re_panel` adopta toolbar/filtros/columnas/footer del core.
  - respuestas HTMX del modulo deben marcar feedback con `data-action-feedback`.
- Contrato publico vigente:
  - alias publico canonico: `GET router.php?public_alias=inmuebles`
  - mismo endpoint resuelve:
    - listado publico,
    - ficha individual por `?slug={slug}`.
- Contrato de geolocalizacion:
  - staff usa Leaflet local bajo demanda mediante `CRMAssetLoader.load('geo')`,
  - portal publico carga Leaflet local del repo para detalle con coordenadas.

## 2026-06-07 - Contratos internos de familia `erp_logistica_*`
- `erp_logistica_catalogo`
  - `GET router.php?view=erp_log_cat_productos`
  - `POST router.php?view=erp_log_cat_productos&action=erp_logistica_catalogo_save_product`
- `erp_logistica_ventas`
  - `GET router.php?view=erp_log_ventas_pedidos`
  - `POST router.php?view=erp_log_ventas_pedidos&action=erp_logistica_ventas_save_order`
- `erp_logistica_almacenes`
  - `GET router.php?view=erp_log_alm_stock`
  - `POST router.php?view=erp_log_alm_stock&action=erp_logistica_almacenes_save_stock`
- Contrato de payload actual:
  - `save_product`: `sku`, `name`, `product_type`, `category_name`, `brand_name`, `price_cost`, `price_sale`, `description`
  - `save_order`: `client_id`, `product_id`, `quantity`, `status`, `notes`
  - `save_stock`:
    - `mode=warehouse` con `code`, `name`, `city`
    - `mode=adjustment` con `warehouse_id`, `product_id`, `quantity_delta`, `notes`

## 2026-06-12 - Contratos internos ampliados de `erp_logistica_*`
- `ERP Dashboard`
  - `GET router.php?view=erp_log_dashboard`
  - `POST router.php?view=erp_log_dashboard&action=erp_logistica_ventas_run_integrity_audit`
- `erp_logistica_ventas`
  - `POST router.php?view=erp_log_ventas_pedidos&action=erp_logistica_ventas_update_order`
  - `POST router.php?view=erp_log_ventas_devoluciones&action=erp_logistica_ventas_save_return`
  - `POST router.php?view=erp_log_ventas_devoluciones&action=erp_logistica_ventas_update_return`
  - `POST router.php?view=erp_log_ventas_fidelizacion&action=erp_logistica_ventas_save_loyalty`
- `erp_logistica_almacenes`
  - `POST router.php?view=erp_log_alm_entradas&action=erp_logistica_almacenes_save_entry`
  - `POST router.php?view=erp_log_alm_salidas&action=erp_logistica_almacenes_save_exit`
  - `POST router.php?view=erp_log_alm_transferencias&action=erp_logistica_almacenes_save_transfer`
  - `POST router.php?view=erp_log_alm_inventario&action=erp_logistica_almacenes_save_inventory`
  - `POST router.php?view=erp_log_alm_ubicaciones&action=erp_logistica_almacenes_save_location`
  - `POST router.php?view=erp_log_alm_ubicaciones&action=erp_logistica_almacenes_save_putaway`
  - `POST router.php?view=erp_log_alm_reubicaciones&action=erp_logistica_almacenes_save_relocation`
- `erp_logistica_envios`
  - `POST router.php?view=erp_log_env_procesar&action=erp_logistica_envios_save_shipment`
  - `POST router.php?view=erp_log_env_trazabilidad&action=erp_logistica_envios_update_shipment`
  - `POST router.php?view=erp_log_env_garantias&action=erp_logistica_envios_save_warranty`
- `erp_logistica_pos`
  - `POST router.php?view=erp_log_pos_tpv&action=erp_logistica_pos_create_sale`
  - `POST router.php?view=erp_log_pos_kiosko&action=erp_logistica_pos_create_sale`
- Regla contractual:
  - todas estas vistas y acciones deben seguir contrato SPA/HTMX dentro del shell; no deben responder como pagina desnuda fuera de `#main-content`.

## 2026-06-12 - Contrato de configuracion modular inline
- `Configuracion > Modulos` mantiene contrato SPA:
  - acciones de instalar, activar, desactivar y desinstalar deben refrescar la seccion HTMX interna sin hard refresh,
  - deben conservar filtro, paginacion y subvista de `configuracion_modulos`.

## 2026-06-16 - Contratos internos de modulo `hospitality_ops`
- Vistas internas activas:
  - `GET router.php?view=hospitality_ops_dashboard`
  - `GET router.php?view=hospitality_ops_estancias`
  - `GET router.php?view=hospitality_ops_calendario`
  - `GET router.php?view=hospitality_ops_llegadas_salidas`
  - `GET router.php?view=hospitality_ops_habitaciones`
  - `GET router.php?view=hospitality_ops_bloqueos`
  - `GET router.php?view=hospitality_ops_limpieza`
  - `GET router.php?view=hospitality_ops_accesos`
  - `GET router.php?view=hospitality_ops_comunicaciones`
- Acciones internas activas:
  - `POST router.php?view=hospitality_ops_habitaciones&action=create_property`
  - `POST router.php?view=hospitality_ops_habitaciones&action=update_property`
  - `POST router.php?view=hospitality_ops_habitaciones&action=create_unit`
  - `POST router.php?view=hospitality_ops_habitaciones&action=update_unit`
  - `POST router.php?view=hospitality_ops_estancias&action=create_reservation`
  - `POST router.php?view=hospitality_ops_estancias&action=update_reservation`
  - `POST router.php?view=hospitality_ops_estancias&action=cancel_reservation`
  - `POST router.php?view=hospitality_ops_estancias&action=complete_checkin`
  - `POST router.php?view=hospitality_ops_estancias&action=complete_checkout`
  - `POST router.php?view=hospitality_ops_bloqueos&action=create_block`
  - `POST router.php?view=hospitality_ops_bloqueos&action=update_block`
  - `GET router.php?view=hospitality_ops_calendario&action=calendar_feed`
  - `GET router.php?view=hospitality_ops_estancias&action=reservation_payload&id={reservation_id}`
  - `POST router.php?view=hospitality_ops_limpieza&action=update_clean_status`
  - `POST router.php?view=hospitality_ops_accesos&action=create_access_device`
  - `POST router.php?view=hospitality_ops_accesos&action=update_access_device`
  - `POST router.php?view=hospitality_ops_accesos&action=create_access_credential`
  - `POST router.php?view=hospitality_ops_accesos&action=revoke_access_credential`
  - `POST router.php?view=hospitality_ops_accesos&action=save_ttlock_settings`
  - `POST router.php?view=hospitality_ops_accesos&action=sync_ttlock_device`
  - `POST router.php?view=hospitality_ops_accesos&action=import_ttlock_lock`
  - `POST router.php?view=hospitality_ops_accesos&action=sync_ttlock_devices_bulk`
  - `POST router.php?view=hospitality_ops_accesos&action=reconcile_ttlock_device`
  - `POST router.php?view=hospitality_ops_comunicaciones&action=save_access_guide`
  - `POST router.php?view=hospitality_ops_comunicaciones&action=save_message_template`
  - `POST router.php?view=hospitality_ops_comunicaciones&action=send_reservation_message`
  - `GET router.php?view=hospitality_ops_comunicaciones&action=preview_reservation_message`
  - `POST router.php?view=hospitality_ops_comunicaciones&action=process_message_automation`
- Regla contractual:
  - todas las vistas y acciones del modulo viven dentro del shell HTMX staff;
  - no se define aun endpoint publico ni portal de huesped en esta iteracion.

## 2026-06-16 - Contrato contextual inicial de `hospitality_ops`
- El modulo soporta ya creacion/edicion contextual via query string dentro del shell:
  - `admin.php?view=hospitality_ops_estancias&open_create=stay`
  - `admin.php?view=hospitality_ops_estancias&open_create=stay&prefill_checkin={Y-m-d}&prefill_checkout={Y-m-d}`
  - `admin.php?view=hospitality_ops_estancias&open_create=stay&prefill_property_id={id}`
  - `admin.php?view=hospitality_ops_estancias&open_edit={reservation_id}`
  - `admin.php?view=hospitality_ops_habitaciones&open_create=property|unit`
  - `admin.php?view=hospitality_ops_habitaciones&open_edit_property={property_id}`
  - `admin.php?view=hospitality_ops_habitaciones&open_edit_unit={unit_id}`
  - `admin.php?view=hospitality_ops_bloqueos&open_create=block`
  - `admin.php?view=hospitality_ops_bloqueos&open_edit={block_id}`

## 2026-06-16 - Contrato operativo de transiciones en `hospitality_ops`
- `POST router.php?view=hospitality_ops_estancias&action=complete_checkin`
  - payload minimo: `reservation_id`
  - efecto: reserva/estancia a `checked_in`, unidad a `occupied`, `clean_status` de unidad a `not_required`
- `POST router.php?view=hospitality_ops_estancias&action=complete_checkout`
  - payload minimo: `reservation_id`
  - efecto: reserva/estancia a `checked_out`, unidad a `pending_cleaning`, `clean_status` de unidad a `pending`, expiracion de credenciales activas ligadas a la reserva
- Regla contractual:
  - estas acciones viven dentro del shell HTMX staff y deben devolver feedback operativo, no redireccion publica.

## 2026-06-16 - Contrato manual inicial de accesos en `hospitality_ops`
- `GET admin.php?view=hospitality_ops_accesos&open_create=device`
  - abre alta manual de dispositivo asociado a propiedad y unidad.
- `GET admin.php?view=hospitality_ops_accesos&open_edit_device={device_id}`
  - abre edicion manual de dispositivo existente.
- `GET admin.php?view=hospitality_ops_accesos&open_create=credential`
  - abre alta manual de credencial asociable a unidad, dispositivo y opcionalmente estancia.
- `POST router.php?view=hospitality_ops_accesos&action=create_access_credential`
  - payload minimo: `unit_id`, `access_type`
  - payload opcional: `reservation_id`, `access_device_id`, `provider_key`, `credential_label`, `code_value`, `valid_from`, `valid_until`, `status`
- `POST router.php?view=hospitality_ops_accesos&action=revoke_access_credential`
  - payload minimo: `id`
  - payload controlado: `status=revoked|expired`

## 2026-06-16 - Contrato inicial de integracion `TTLock`
- `POST router.php?view=hospitality_ops_accesos&action=save_ttlock_settings`
  - payload minimo: `ttlock_client_id`, `ttlock_client_secret`, `ttlock_username` y una contraseña en `ttlock_password`.
  - `ttlock_password` se normaliza a MD5 en servidor; `ttlock_password_md5` se conserva como payload legado compatible.
  - los secretos vacíos conservan el valor cifrado existente y guardar no ejecuta llamadas remotas.
  - la persistencia pertenece al módulo mediante `res_module_settings`; no depende de que el tenant tenga una tabla global `core_settings`.
  - `test_connection=1` se acepta solo por compatibilidad con clientes antiguos; la UI usa la acción separada siguiente.
- `POST router.php?view=hospitality_ops_accesos&action=test_ttlock_connection`
  - no recibe credenciales; autentica y consulta las cerraduras usando la configuración persistida.
- `POST router.php?view=hospitality_ops_accesos&action=sync_ttlock_device`
  - payload minimo: `id`
  - precondicion: dispositivo con `provider_key=ttlock` y `external_device_id={lockId}`
- Regla contractual:
  - el portal europeo es `euopen.ttlock.com`, pero OAuth y las llamadas v3 usan el endpoint regional `https://euapi.ttlock.com`;
  - la provision remota actual de `TTLock` se dispara desde `create_access_credential` solo para PINes con validez y dispositivo remoto asociado;
  - la revocacion remota actual de `TTLock` se dispara desde `revoke_access_credential` cuando existe `external_credential_id`.

## 2026-06-16 - Contrato inicial de descubrimiento `TTLock`
- `GET admin.php?view=hospitality_ops_accesos&show_ttlock_locks=1`
  - abre descubrimiento de locks remotos y formulario de mapeo a unidades.
- `POST router.php?view=hospitality_ops_accesos&action=import_ttlock_lock`
  - payload minimo: `property_id`, `unit_id`, `lock_id`
  - payload opcional: `lock_name`, `lock_alias`, `is_active`
- Regla contractual:
  - si `lock_id` ya existe como dispositivo `ttlock`, la accion actualiza el mapeo local;
  - si no existe, crea el dispositivo local nuevo con `provider_key=ttlock`.

## 2026-06-16 - Contrato inicial de sync masiva y conciliacion `TTLock`
- `POST router.php?view=hospitality_ops_accesos&action=sync_ttlock_devices_bulk`
  - payload opcional: `property_id`
  - efecto: recorre dispositivos `ttlock` del contexto y registra sync de `lockRecord/list`.
- `POST router.php?view=hospitality_ops_accesos&action=reconcile_ttlock_device`
  - payload minimo: `id`
  - efecto: lee `listKeyboardPwd` del lock remoto y crea/actualiza credenciales locales por `external_credential_id`.

## 2026-06-16 - Contrato inicial de guias y mensajes en `hospitality_ops`
- `POST router.php?view=hospitality_ops_comunicaciones&action=save_access_guide`
  - payload minimo: `property_id`, `unit_id`
  - payload util: `access_mode`, `provider_key`, `manual_code`, `lockbox_location`, `lockbox_code`, `wifi_name`, `wifi_password`, `arrival_guide_url`, `video_url`, `access_instructions_html`, `fallback_instructions_html`
- `POST router.php?view=hospitality_ops_comunicaciones&action=save_message_template`
  - payload minimo: `event_key`, `template_name`, `subject_template`, `html_template`
- `POST router.php?view=hospitality_ops_comunicaciones&action=send_reservation_message`
  - payload minimo: `reservation_id`, `template_id`
  - efecto: renderiza variables, usa SMTP del core y registra delivery en `res_message_deliveries`

## 2026-06-16 - Contrato inicial de preview y automatizacion de mensajes
- `GET router.php?view=hospitality_ops_comunicaciones&action=preview_reservation_message`
  - payload minimo por query: `reservation_id`, `template_id`
  - efecto: renderiza asunto/texto/html sin enviar.
- `POST router.php?view=hospitality_ops_comunicaciones&action=process_message_automation`
  - payload opcional: `today`
  - efecto: procesa `pre_arrival_24h` para reservas con entrada al dia siguiente.

## 2026-06-16 - Contrato interno de cron unificado para `hospitality_ops`
- Entry point usado:
  - `php bin/cron_entry.php`
- Hook interno del modulo:
  - `hos_run_scheduled_jobs(PDO $pdo, ?string $now = null): array`
- Flags de control:
  - `HOSPITALITY_OPS_CRON_ENABLED`
  - `HOSPITALITY_OPS_MESSAGE_AUTOMATION_ENABLED`
  - `HOSPITALITY_OPS_TTLOCK_BULK_SYNC_ENABLED`
- Salida contractual:
  - el JSON final del cron incorpora la clave `hospitality_ops` con resultado agregado de jobs del modulo.

## 2026-06-16 - Contrato contextual de auditoria TTLock
- `GET admin.php?view=hospitality_ops_accesos&show_ttlock_audit=1`
  - efecto: ejecuta auditoria TTLock bajo demanda para el contexto filtrado y renderiza resumen + detalle por dispositivo.
- Regla contractual:
  - la auditoria no persiste snapshot nuevo;
  - calcula el estado desde `res_access_credentials`, `res_access_logs` y lectura remota actual del proveedor.

## 2026-06-16 - Contrato de remediacion guiada TTLock
- `POST router.php?view=hospitality_ops_accesos&action=repair_ttlock_device`
  - payload minimo: `id`
  - efecto: ejecuta sync de registros, conciliacion remoto→local, reaudita y devuelve resumen operativo.

## 2026-06-16 - Contrato de reparacion fina de credencial TTLock
- `POST router.php?view=hospitality_ops_accesos&action=repair_ttlock_credential`
  - payload minimo: `id`
  - efecto: vincula, resincroniza o cierra como `expired` una credencial `ttlock` segun el estado remoto real.

## 2026-06-16 - Contrato de reenvio de delivery hospitality
- `POST router.php?view=hospitality_ops_comunicaciones&action=resend_message_delivery`
  - payload minimo: `delivery_id`
  - efecto: reutiliza `reservation_id + template_id` de una entrega existente para reenviar el acceso actualizado.

## 2026-06-16 - Contrato interno de autoenvio por acceso cambiado
- Hook interno:
  - `hos_handle_access_change_after_repair(PDO $pdo, int $reservationId): array`
- Flags de control:
  - `HOSPITALITY_OPS_ACCESS_CHANGE_AUTOSEND_ENABLED`
  - `HOSPITALITY_OPS_ACCESS_CHANGE_AUTOSEND_HOURS`

## 2026-06-27 - Control plane manual recovery
- `POST /admin/partners`
  - mantiene creación de partner,
  - además repara partners existentes por `contact_email`,
  - admite password manual vía `password`,
  - admite regeneración forzada del login partner con `repair_existing=1`.
- `POST /admin/tenants/assign`
  - payload mínimo: `slug`, `partner_id`,
  - opcional: `domain`,
  - efecto: reasigna exclusivamente la atribución comercial vigente en `tenants.partner_id`; `partner_id=0` representa venta directa.
  - preservación: no cambia el propietario de cuenta (`tenant_account_memberships`), el solicitante original (`tenant_requests`) ni el ledger histórico de comisiones. La transición queda registrada en `audit_log`.

## 2026-06-28 - Pagos core (ampliación interna para Redsys/Bizum)
- Se mantienen los mismos endpoints internos:
  - `POST router.php?view=payments&action=create_order`
  - `POST router.php?view=payments&action=create_checkout`
- Se amplía el payload admitido por `create_order`:
  - `payment_method` opcional
  - `return_url_ok` opcional
  - `return_url_ko` opcional
- Se amplía el payload admitido por `create_checkout` vía `options`:
  - `payment_method` opcional
- Contrato funcional nuevo:
  - `provider_code=redsys` ya puede distinguir `payment_method=card|bizum`.
  - la selección final del método se normaliza contra la configuración del proveedor (`allow_card`, `allow_bizum`, `default_method`).
- Contrato operativo nuevo:
  - para Redsys, `create_checkout` devuelve un puente público `payments_checkout.php?attempt_id=...&token=...` en vez de un `data:` URL.
  - `GET payments_checkout.php`
    - query mínima: `attempt_id`, `token`
    - efecto: valida el intento, carga la firma y autoenvía el formulario a Redsys/Bizum.

## 2026-06-30 - API agentica canónica v1
- Nuevos contratos REST publicos:
  - `GET /api/v1/agent/capabilities`
  - `POST /api/v1/agent/actions/{action}`
- Acciones core iniciales expuestas:
  - `create_task`
  - `create_note`
  - `create_calendar_event`
  - `invite_event_participants`
  - `move_prospect_stage`
  - `log_interaction`
- Regla contractual:
  - esta superficie complementa `/api/v1/<recurso>` y no sustituye los recursos CRUD ya existentes.
  - `agent/capabilities` debe filtrar por scopes efectivos y exponer `module_manifests`.
  - los módulos externos pueden publicar `agent_manifest` en `manifest.json`; si no existe, el runtime expone solo descubrimiento legacy.
## 2026-07-01 - Configuración fiscal VERI*FACTU

## 2026-07-19 - Gastos operativos REST y agentic
- API pública: `GET|POST /api/v1/expenses`, `GET|PUT|PATCH|DELETE /api/v1/expenses/{id}`.
- API staff: `GET|POST /api/v1/staff/expenses`, `GET|PUT|DELETE /api/v1/staff/expenses/{id}`.
- Lectura usa `commercial_documents:read` y escritura `commercial_documents:write`; staff reutiliza la capacidad `proposals` `read|write` de Presupuestos.
- El alta acepta un gasto o `lines[]` como lote atómico. Cada línea exige título, importe positivo y fecha ISO; cliente y prospecto son exclusivos y deben pertenecer al mismo grupo.
- Acciones agentic: `list_expenses`, `read_expense`, `create_expense`, `update_expense` y `delete_expense` (`entity_type=expense`, destino UI `gestion`).

## 2026-07-19 - Archivos de Gastos
- Acción interna: `POST router.php?view=gestion&section=gastos&action=create_expense_draft` crea el gasto individual válido que recibirá archivos y responde JSON.
- El compositor usa ese identificador para actualizar el mismo gasto al guardarse; no permite adjuntos previos si hay más de una línea.
- Medios se abre como contexto bloqueado `entity_type=expense&entity_id={id}`. El conector valida grupo y aísla el directorio en `uploads/media/expenses/YYYY-MM-DD/{id}`.

- Nueva subvista del shell de configuración:
  - `admin.php?view=configuracion&section=configuracion_facturacion`
- Endpoint HTMX interno:
  - `GET router.php?view=configuracion_facturacion&section=configuracion_facturacion`
  - `POST router.php?view=configuracion_facturacion`
- Acciones internas del formulario fiscal:
  - `validate_certificate=1`: valida localmente el P12/PFX y su contraseña sin guardar la configuración ni contactar con AEAT.
  - `_action=save_verifactu_config`: persiste la configuración fiscal tras sus validaciones de negocio.
- Contrato actual:
  - vista interna del admin,
  - sin API pública todavía,
  - target obligatorio `#config-seccion`.
## 2026-07-04 - CoreChat / contratos internos iniciales
- Vista shell:
  - `GET admin.php?view=corechat`
- Launcher flotante:
  - presente en el shell global del admin,
  - usa contadores de no leídos y menciones sin abandonar la navegación actual.
- Endpoints internos actuales:
  - `GET router.php?view=corechat&action=bootstrap_state`
  - `GET router.php?view=corechat&action=unread_counters`
  - `GET router.php?view=corechat&action=topic_detail&topic_id={id}`
  - `GET router.php?view=corechat&action=topic_detail&topic_id={id}&tag={slug}&scope={topic|channel|global}`
  - `GET router.php?view=corechat&action=topic_detail&topic_id={id}&search={texto}&scope={topic|channel|global}`
  - `GET router.php?view=corechat&action=topic_detail&topic_id={id}&before_message_id={messageId}`
  - `GET router.php?view=corechat&action=mention_lookup&q={texto}`
  - `GET router.php?view=corechat&action=hashtag_lookup&q={texto}`
  - `POST router.php?view=corechat&action=message_post`
  - `POST router.php?view=corechat&action=channel_create`
  - `POST router.php?view=corechat&action=channel_rename`
  - `POST router.php?view=corechat&action=channel_archive`
  - `POST router.php?view=corechat&action=channel_delete`
  - `POST router.php?view=corechat&action=topic_create`
  - `POST router.php?view=corechat&action=topic_rename`
  - `POST router.php?view=corechat&action=topic_archive`
  - `POST router.php?view=corechat&action=topic_delete`
- Contrato de `mention_lookup`:
  - responde sugerencias unificadas para usuarios, tareas y notas;
  - cada item devuelve metadatos suficientes para que Tiptap inserte una mención enlazable.
- Contrato de `bootstrap_state`:
  - admite opcionalmente `channel_id` y `topic_id`,
  - devuelve solo topics del canal activo resuelto,
  - expone bloque `permissions` global y `permissions` por canal/topic para gobernar el shell.
- Contrato de `message_post`:
  - recibe contenido enriquecido serializado desde Tiptap (`json`, `html`, `text`);
  - persiste mensaje, menciones y relaciones de entidad;
  - devuelve el mensaje hidratado para inserción optimista en Alpine.
- Contrato de CRUD de canal/topic:
  - responde siempre JSON interno,
  - la autorización se resuelve en `_common.php`,
  - admins del core pueden por defecto crear/gestionar,
  - creador del canal o miembro `owner/admin` puede gestionar su canal,
  - creador del topic o gestor del canal puede gestionar el topic.
- Contrato ampliado de `topic_create`:
  - payload mínimo:
    - `channel_id`
    - `title`
  - payload opcional nuevo:
    - `audience_scope=internal|client_shared`
    - `shared_client_id`
  - regla:
    - si `audience_scope=client_shared`, `shared_client_id` es obligatorio y debe resolver un cliente real
    - si el esquema de topics compartidos aún no existe en ese entorno, el backend rechaza esa modalidad
- Contrato de portal cliente / chat compartido:
  - `GET portal.php?view_section=chat`
  - query params soportados:
    - `chat_status=all|open|resolved|archived`
    - `chat_topic_id`
    - `company_id` cuando el portal actúa como representante
  - `POST portal.php` con:
    - `portal_chat_action=reply`
    - `chat_topic_id`
    - `message`
  - reglas:
    - solo accede al topic si existe correspondencia en `chat_topic_client_participants`
    - el mensaje se persiste en `chat_messages` con `actor_type=client`
    - el portal no expone creación de channel/topic ni acciones de moderación
- Store Builder / contratos públicos 2026-07-05:
  - `GET router.php?public_alias=tienda`
  - `GET router.php?public_alias=tienda&checkout=1`
    - checkout visual completo del módulo
    - resuelve identidad cliente antes del salto a pago
  - `POST router.php?public_alias=tienda`
    - intents auxiliares:
      - `intent=portal_login`
      - `intent=portal_logout`
      - `intent=customer_status`
    - payload JSON:
      - `intent=checkout`
      - `customer_name`
      - `customer_email`
      - `customer_phone` opcional
      - `customer_nif` opcional
      - `customer_notes` opcional
      - `shipping_method_code`
      - `shipping_address`
      - `billing_same_as_shipping`
      - `billing_address` opcional
      - `cart[]` (`id`, `qty`)
    - reglas:
      - valida líneas y total en servidor,
      - valida dirección y recalcula métodos/importes de envío en servidor,
      - crea/resuelve comprador en `clients`,
      - sincroniza acceso portal vía `client_portal_accounts`,
      - crea orden en `payment_orders` mediante `app_payments()`.
  - `GET router.php?public_alias=tienda/pedidos`
    - reglas:
      - reutiliza la sesión de `portal.php`,
      - muestra pedidos `store_builder` asociados al `client_id` autenticado,
      - si el contexto activo es empresa/representada y no hay pedidos, puede caer al cliente persona autenticado.
- Contrato de `events_since`:
  - `GET router.php?view=corechat&action=events_since&topic_id={id}&after_id={eventId}`
  - responde si el topic recibió eventos más nuevos que `after_id`;
  - devuelve `latest_event_id` y tipos de evento detectados para polling incremental.
- Preview aislada del sistema de temas v2:
  - `GET theme_preview.php?slug={theme_slug}&preset={preset_slug}`
  - requiere sesión staff activa,
  - requiere permiso `crm_core/configuracion_temas.ver`,
  - respuesta HTML de solo lectura dentro de iframe,
  - no modifica `user_settings` ni activa el tema/preset solicitado.

- Acciones internas Theme Studio (POST, sesión staff y permiso `crm_core/configuracion_temas.ver`):
  - `router.php?view=configuracion_temas&action=studio_draft_create`
  - `router.php?view=configuracion_temas&action=studio_draft_save`
  - `router.php?view=configuracion_temas&action=studio_publish`
  - `router.php?view=configuracion_temas&action=studio_rollback`
- Contrato de seguridad:
  - un borrador nunca reemplaza el tema publicado,
  - publicar archiva primero la versión vigente,
  - rollback archiva primero el estado que sustituye,
  - slugs y nombres de versión se validan contra patrones cerrados.
# Contrato de módulos móviles staff (2026-07-19)

- Descubrimiento: `GET /api/v1/staff/modules`.
- Operación declarada: `/{GET|POST|PUT|PATCH|DELETE} /api/v1/staff/modules/{slug}/{operation}`.
- El manifiesto `staff_mobile` es la fuente de verdad de pantalla, permisos y métodos. El dispatcher no acepta acciones no declaradas ni expone la ruta del adaptador PHP.
- El catálogo devuelve `version`, `screen_type`, `capabilities` y solo las `operations` declaradas cuyos permisos efectivos están disponibles para el grupo del usuario; esto sirve para la UX, pero la autorización definitiva se repite en el dispatcher.
- `list_v1` y `form_v1` pueden declarar un bloque `ui` cerrado: la lista admite hasta ocho columnas (`text|number|date|currency|status|boolean`) y la ficha hasta veinte campos (`text|multiline|number|currency|date|select|checkbox`). Cada operación referenciada debe estar declarada con el método correspondiente y el catálogo elimina las acciones no autorizadas para el grupo.
- La forma mínima es `ui.list={operation,item_id,title_field,subtitle_fields,empty_label,columns[]}` y `ui.form={save_operation,submit_label,fields[]}`. Las filas de lista se devuelven en `data.items`; el guardado recibe los valores de `fields` y, al editar, el identificador `item_id`.
- Estos esquemas solo describen la presentación; el adaptador valida tipos, relaciones, estado, alcance, auditoría y conflictos en el CRM. No se aceptan HTML, JavaScript, widgets, clases ni rutas suministradas por el módulo.
- `workshop_v1` es un renderer nativo versionado para el piloto `taller_reparaciones`: `dashboard|orders` consultan el trabajo diario con scopes `active|waiting_parts|ready_delivery|due_today|unassigned|overdue`, `order` devuelve la ficha y actividad, `reception_options|create_reception` cubren la recepción básica y las operaciones de escritura (`update_status`, `update_planning`, `add_note`, `update_part_supply`) vuelven a validar permisos, estado y concurrencia en el adaptador.
- `vehicle_capture_v1` es el renderer nativo del MVP de `captacion_vehiculos`:
  `board` devuelve columnas/contadores/items para kanban o tabla, `detail`
  devuelve ficha, contactos, seguimientos e historial, `new_schema` describe el
  alta y `activity_schema` describe las opciones de actividad. Las operaciones
  de duplicados/creación/estado/reclamación/traspaso y
  `contact_create`/`followup_create`/`followup_complete` vuelven a pasar por el
  dominio del módulo y por los permisos del dispatcher. La actividad de lectura
  usa `capt_ficha.ver`; sus mutaciones usan `capt_ficha.editar` y
  `cv_puede_editar`.
- `energy_contracts_v1` es el renderer nativo readonly de Energía: `board` y
  `detail` reutilizan el scope comercial/gerencial/directivo del módulo y no
  exponen liquidaciones ni atributos sensibles del suministro.
- `fichador` es una capacidad `is_core` no desinstalable desde la administración. Conserva las operaciones staff `dashboard`, `clock`, `absence_create` y `report` con los permisos `fichador_panel.ver|fichar`.
  - El manifest web declara cinco vistas de menú bajo el icono `clock`: `fichador_panel` (Fichar), `fichador_turnos` (Mis turnos), `fichador_reportes` (Reportes), `fichador_exportar` (Exportar) y `fichador_admin` (Administrar). Las cuatro primeras muestran solo datos propios; `fichador_admin` exige `gestionar`. Los permisos `turnos.ver`, `reportes.ver|solicitar` y `exportar.ver` se asignan por grupo tras la actualización.
  - Las acciones web de ausencia, descarga propia y confirmación mensual tienen alias sobre sus nuevas vistas (`create_absence_report`, `export_report_section`, `monthly_ack_report`); sus rutas anteriores siguen registradas pero exigen el permiso de la sección correspondiente. `export_report_admin` permite `scope=all` únicamente a `fichador_admin.gestionar`.
  - El canal CRM agrupa panel web y companion móvil; ambos rechazan `clock` si `crm_clock_enabled=0`, incluso dentro de la transacción de persistencia. Las lecturas y descargas propias siguen disponibles.
  - El alias público `fichador/kiosco` (GET/POST) exige canal kiosco activo y código de empleado + PIN personal; no usa sesión staff ni autorización/cookie de tablet. Lo despacha `public_endpoints.kiosco`, sin iframe, como las otras URLs públicas del core. El PIN se genera o revoca en la administración del módulo; se requiere sincronizar el alias por tenant.
  - `fichador_reportes` muestra con CalHeatmap local seis meses navegables de jornadas propias y ausencias pendientes/aprobadas. Su fuente combina resúmenes diarios, entradas aún sin cierre y rangos de ausencia; no expone datos de otros empleados.
  - `correct_clock` añade un fichaje con autor y motivo sin alterar el histórico. `monthly_review` publica una copia mensual de tiempo parcial tras cerrar las jornadas; `monthly_ack` registra la confirmación del trabajador. `export_report` añade `absences` y `monthly` a los datasets existentes.
  - `fichador_admin&section=integraciones` muestra Hikvision DS-K1T804AMF, DS-K1T805MBFWX y Anviz C2 Pro vía CrossChex Cloud como conectores pendientes de validación; no habilita aún la ingestión de eventos físicos.

# Contrato móvil del portal cliente v1 (2026-07-19)

# Inicio de sesión Google multi-tenant (2026-08-12)

## Cuenta cliente del Control Plane

- `POST /account/profile`: actualiza el perfil comercial ligero de la cuenta cliente autenticada; exige CSRF y móvil, y acepta de forma opcional empresa/marca, condición de empresa, tamaño de equipo e interés inicial dentro del vocabulario cerrado del panel.
- `GET|POST /account/onboarding`: exige móvil además de nombre y slug. Rechaza en servidor una segunda solicitud mientras exista una prueba vigente sin contratar; `/account` oculta la acción con la misma regla. Una cuenta con algún CRM facturable activo mantiene la vía de CRM adicional de 24 horas.

- `GET /account` muestra exclusivamente los `tenant_requests` solicitados por la propia identidad autenticada, incluso si su rol principal también es partner o administración.
- Si se abre `GET /account` sin sesión —incluida la CTA de Destinos CRM de la app móvil— el Panel guarda sólo el retorno interno fijo a `/account` y redirige a `/login`; nunca responde con el 401 técnico ni acepta un destino arbitrario. Tras un login local o Google ya vinculado, consume ese retorno una sola vez.
- `GET /account` presenta antes de los CRM la tarifa directa publicada que Checkout seleccionará (importe e intervalo, nunca un precio fijo) y un resumen visual de las capacidades core incluidas. Esta vista comercial no sustituye ni publica el catálogo de módulos opcionales.
- `GET /account` muestra además los últimos cobros `invoice.paid` procesados por Stripe, sólo cuando pertenecen a suscripciones de `tenant_requests` propiedad de la cuenta cliente. `GET /account/billing/portal` abre el portal Stripe únicamente para una cuenta directa enlazada a alguno de esos CRM.
- `GET|POST /account/onboarding` crea la solicitud de tenant directo; la primera prueba es de 14 días, y una cuenta con tenant facturable activo recibe 24 horas para solicitudes adicionales. Una cuenta sin tenant pagado que ya agotó una solicitud queda pendiente de revisión.
- El onboarding reutiliza la identidad Google como propietario y exige nombre, slug y móvil; la clave local inicial se genera en servidor y se entrega por el canal de bienvenida existente. La cualificación comercial restante es opcional y se conserva en el perfil de cuenta.
- `GET /account/requests/{id}/status` devuelve únicamente al propietario autenticado el estado y progreso no sensible de su trabajo de provisioning, el porcentaje de presentación y el vencimiento UTC de la prueba; la tarjeta cliente lo consulta mientras la cola está activa.
- `POST /account/requests/{id}/retry` exige sesión cliente propietaria y CSRF, acepta exclusivamente solicitudes con `provision_status=failed`, limpia sólo sus restos parciales y vuelve a encolar el mismo request, slug y prueba. No crea un tenant adicional ni permite reintentar solicitudes ajenas o ya en curso.
- `POST /account/requests/{id}/checkout` exige sesión cliente, propiedad exacta y CSRF. Permite contratar voluntariamente durante la prueba o cuando la facturación requiere pago, reutiliza la oferta directa publicada, la cuenta Stripe, las líneas contractuales y el webhook existentes, y conserva el mismo tenant, slug y datos.
- Una identidad Google nueva del panel crea una cuenta `customer` activa y redirige a ese onboarding. La promoción a `partner` sigue siendo una operación de Administración.
- Al primer `staff` Google de un CRM creado desde esa cuenta, el canje HMAC sólo permite bootstrap si el `sub` está vinculado en el panel a una membresía del mismo tenant: `owner` enlaza sólo el administrador inicial exacto y `partner_delegate` enlaza únicamente el Administrador Partner proyectado por el deployer. El resto del staff conserva el vínculo explícito desde Perfil. La delegación no concede billing, Stripe ni propiedad de la cuenta.
- Administración puede reasignar después la atribución comercial a venta directa o a otro partner mediante `POST /admin/tenants/assign`, sin transferir la propiedad de la cuenta cliente ni recalcular liquidaciones cerradas.
- `POST /admin/tenants/{slug}/owner` regulariza la propiedad de cualquier CRM existente —incluido legacy— sobre una cuenta activa `customer` o `partner`. Si el runtime no tenía solicitud, crea únicamente su registro comercial `legacy_regularized`, enlaza la membresía `owner` y el `requester_user_id`, y nunca reprovisiona el CRM ni modifica `tenants.partner_id`.
- `POST /admin/tenants/{slug}/billing/start` guarda o elimina `legacy_billing_starts_at`. Sin fecha el tenant permanece sin cobro; una fecha futura lo deja en `billing_scheduled` y, al alcanzarse por el worker, pasa a `payment_required`. Ese cambio sólo habilita el Checkout directo para la cuenta propietaria desde `/account`: no crea una sesión Stripe ni cargo automático.

- `GET google_auth.php?action=start&audience={staff|client|staff_link}` inicia
  desde el tenant un flujo OAuth centralizado; `complete` sólo acepta el grant
  que corresponde a la sesión local, audiencia e intención de diez minutos.
- Si `audience=staff` completa correctamente la identidad Google pero no existe
  un vínculo interno, el tenant responde HTTP 403 con una pantalla HTML
  autocontenida y no almacenable: explica que primero debe entrar con contraseña
  y vincular Google desde Mi perfil, y ofrece enlaces a `login.php` y a la
  portada (`index.php`). No se crea ni activa ninguna cuenta por coincidencia de
  correo.
- El panel recibe el callback único `GET /auth/google/callback`. Los endpoints
  HMAC `POST /api/v1/tenant/google-login/start|redeem` sólo aceptan tenants
  registrados; el grant es opaco, ligado a tenant/audiencia, caduca en dos
  minutos y se consume atómicamente.
- Las conexiones Google de producto usan el cliente OAuth separado y callback
  fijo `GET /auth/google/integrations/callback`. Los endpoints internos
  `POST /api/v1/tenant/integrations/google/start|redeem` exigen credencial
  exclusiva por tenant, timestamp y nonce; el grant de refresh token queda
  AES-GCM efímero en el Control Plane, ligado a tenant/actor/capacidad y sólo
  se entrega una vez. El navegador recibe exclusivamente `completion` y
  `status` en la ruta fija `google_auth.php?action=integration_complete`.
- Staff requiere enlace local explícito en `Mi perfil`; el correo no enlaza
  personal. Portal enlaza una única cuenta activa por correo verificado y el
  alta nueva requiere que el administrador del tenant active
  `google_client_signup_enabled` en `Configuración > General`; por defecto no
  se crean cuentas nuevas.
- Google no sustituye el TOTP local: las cuentas con 2FA conservan su reto
  pendiente habitual después de la identidad externa.
- El estado OAuth de tenant y panel persiste además su `code_verifier` PKCE de
  corta vida; nunca se devuelve al navegador y se elimina al consumir/expirar
  el estado.

## Google del Control Plane

- `GET /auth/google/start?purpose=login|link` usa el mismo callback único
  `/auth/google/callback`; el estado determina si corresponde a tenant o al
  panel, nunca un parámetro del navegador.
- Las cuentas existentes (partner, admin global o superadmin) se vinculan sólo
  desde sesión local activa. Un login Google sin vínculo presenta únicamente
  la solicitud de partner; crea `partner` y `user` inactivos, sin sesión ni
  tenant, hasta activación explícita de superadmin.

- Los bearers staff y portal conservan internamente una huella de la contraseña
  usada al iniciar sesión. Cada validación autenticada compara esa huella con
  el `password_hash` actual: un cambio remoto invalida el bearer y obliga al
  móvil a borrar su sesión local protegida por PIN.

- Módulos portal declarativos: `GET /portal/modules/{slug}/{operation}`. El
  dispatcher exige módulo activo y operación/método declarados en
  `portal_mobile` v1; el adaptador recibe el `PortalSession` y aplica la
  pertenencia de dominio. Energía es el primer consumidor con `contracts` y
  `contract?id={id}`, ambos readonly y asociados al cliente del bearer.

- Autenticación: `POST /api/v1/portal/auth/login`, `GET /portal/auth/me` y `POST /portal/auth/logout`. El logout revoca exclusivamente el bearer `prt_` actual; la app también borra su copia local. El token se recibe por `Authorization: Bearer` o por el respaldo `X-Portal-Token` para despliegues donde el proxy no propaga Authorization a PHP.
- Soporte: `GET|POST /portal/tickets`, `GET /portal/tickets/{id}` y `POST /portal/tickets/{id}/messages`.
  - El token determina siempre `client_id`; no se acepta `client_id` desde el dispositivo.
  - Crear requiere asunto de 3–180 caracteres, mensaje hasta 4000 y prioridad `low|normal|high|urgent`; responder no es posible sobre tickets cerrados.
  - El detalle expone `message` por compatibilidad y `message_text` como representación segura de texto plano; las apps no interpretan HTML de mensajes.
  - Ambos flujos conservan las notificaciones y triggers del portal web.
- Agenda: `GET /portal/meetings` y `GET /portal/meetings/{id}`. Solo devuelve eventos `meeting` futuros vinculados al cliente autenticado; los metadatos internos de reunión no se exponen en la descripción.
- Comercial: `GET /portal/budgets`, `GET /portal/budgets/{id}` y `POST /portal/budgets/{id}/decision` con `decision=accept|reject`.
  - Solo un presupuesto propio con estado `sent` admite decisión; se actualiza a `accepted|rejected` y se notifica al equipo como en el portal web.
  - Facturas quedan fuera de la v1: no se deben exponer hasta centralizar la regla de pertenencia comercial heredada.
- `POST /admin/billing/modules/<module_slug>`
  - actualiza la configuracion comercial oficial de un modulo permitido por la build actual;
  - controla `sale_enabled`, `billing_type`, `amount_cents`, `currency` y `sales_channels` desde el Control Plane.
- `POST /partner/tenants/<slug>/custom-modules`
  - permite al partner subir un ZIP privado solo para un tenant suyo;
  - entrega el modulo exclusivamente en `modules_custom` del tenant;
  - rechaza slugs oficiales del catálogo publicado y no ejecuta instalacion logica automatica.

## 2026-08-14 - Cortesía y conversión de Partner

- `GET|POST /partner/courtesy` queda retirado y responde 404. La cortesía se
  crea manualmente como `admin_courtesy` desde Tenants y Administración sólo la
  selecciona y vincula desde la ficha de la cuenta Partner; no hay autoservicio
  ni provisioning adicional en esa asignación.
- La desactivación administrativa de un usuario cuyo rol principal es `partner` no desactiva su identidad: desactiva el canal, cambia el rol principal a `customer` y convierte una cortesía existente una sola vez a `customer_trial_14d`. Conserva request, tenant, propietario y datos; no reprovisiona, no crea Stripe ni cobra retrospectivamente.
- Las solicitudes de cortesía no cuentan como CRM pagado ni como prueba consumida al calcular una compra adicional desde `/account`; una vez convertidas pasan a régimen `direct_self_service` y aplican el ciclo cliente normal.

## 2026-08-14 - Referidos Partner con propiedad directa

- `GET /refer/<token>` valida una invitación `partner_referral`, conserva sólo
  su token opaco en sesión y lleva al destinatario a `/account/onboarding` tras
  autenticarse. El token sólo es válido para el email destinatario.
- `/account/onboarding` crea el CRM con `requester_user_id` del cliente y con
  `partner_id` como atribución; el Checkout posterior sigue siendo el directo
  y está limitado a ese propietario. No se comparte cuenta Stripe, datos de
  pago ni portal con el Partner.
- `POST /partner/tenant-orders/checkout` permanece como ruta de compatibilidad
  y no puede iniciar ventas nuevas; los Checkouts Stripe históricos ya creados
  continúan su ciclo mediante sus webhooks.

## 2026-08-14 - Onboarding asistido Partner

- `POST /partner/assisted-onboardings` exige sesión Partner y CSRF. Crea una
  solicitud `partner_assisted_setup` y una invitación opaca
  `partner_assisted_claim` para un email de titular distinto; no inicia prueba,
  Stripe ni propiedad del cliente. La cola provisiona el CRM con acceso local
  del futuro titular y proyecta al Partner como Administrador, para que pueda
  configurarlo antes de la reclamación. Preparar el CRM no envía correo: el
  Partner revisa su fila y usa `POST /partner/invitations/{id}/resend` para
  emitir/enviar explícitamente la invitación al titular.
- `GET /partner?tab=onboarding` reúne las invitaciones asistidas y los CRM
  atribuidos manualmente al canal por Administración. Una atribución manual se
  identifica como tal y no habilita envío de invitación, no cambia ownership ni
  concede acceso adicional al CRM.
  El read-model Partner muestra sólo contacto titular, CRM, disponibilidad,
  plazo de prueba o hito de pago y enlaces operativos; no expone importes,
  Stripe, facturas, perfiles internos ni controles de ownership.
- `POST /partner/invitations` exige sesión Partner y CSRF; envía una invitación
  de referido para que el cliente se registre localmente o con Google y complete
  sus datos en `/account/onboarding`. Es complementaria al setup asistido: no
  crea CRM ni comparte credenciales.
- `POST /partner/tenants/{slug}/customer-access` exige sesión Partner, CSRF y
  atribución comercial exacta. Reenvía sólo al correo administrador del CRM un
  enlace temporal para acceso y continuidad de facturación; el Partner no
  recibe el token ni acceso a Stripe. La pantalla puede copiar el enlace
  público no sensible `/customer/access?slug=…`, que vuelve a comprobar el
  correo del cliente antes de enviar el enlace temporal.
- `GET /refer/{token}` para esa clase de invitación conserva sólo el token en
  sesión y dirige, después de login/registro local o Google, a
  `GET|POST /account/assisted-claim`. El claim exige coincidencia exacta del
  email invitado, setup provisionado y `requester_user_id` vacío; al confirmar
  asigna el `owner`, inicia la prueba directa de 14 días y mantiene al Partner
  como `partner_delegate` revocable desde el CRM.
- Un job vencido o revocado no se provisiona. Los CRM setup ya provisionados y
  nunca reclamados se purgan por el ciclo de retención; no consumen prueba ni
  dejan un tenant reservando el subdominio.
- `POST /account/requests/{request_id}/delegates/{partner_user_id}/revoke`
  exige CSRF y la propiedad exacta de la solicitud. Retira primero la membresía
  `partner_delegate` del Control Plane para bloquear el bootstrap Google y
  sincroniza `crm sync-partner-delegate --mode=revoke` para desactivar el
  Administrador local, sin recrear el tenant. Si esa proyección falla, queda
  `revoke_failed` y el titular puede reintentarlo; Stripe, billing y ownership
  no cambian.
- En el CRM delegado, Partner puede reclamar módulos oficiales gratuitos: se
  registran como `free_claim` del tenant y no dependen de `partner_module_grants`.
  Para cualquier módulo con precio, `POST /api/v1/tenant/modules/acquire`
  exige que el email de la sesión local coincida con la membresía `owner` activa
  del tenant; sólo esa identidad crea el Checkout y la cuenta Stripe directa.
- `POST /admin/users/{user_id}/courtesy` exige superadministración y CSRF;
  selecciona una cortesía administrativa ya creada, aún sin titular, y la
  vincula como único CRM base Partner. `GET|POST /partner/courtesy` queda
  retirado y responde 404. La asignación no genera Stripe ni provisiona; al
  desactivar el canal, el mismo tenant pasa a prueba directa.
- El portal Partner nombra la capacidad histórica de ZIP como **Módulos
  privados**: `POST /partner/tenants/{slug}/custom-modules` sólo admite un ZIP
  para CRM atribuido al Partner; no representa compra ni activación de módulos
  oficiales. Los demos purgados no se muestran como historial operativo.

## 2026-09-14 - Tareas: cambio de estado por selección visible

- `POST router.php?view=tareas&action=bulk_update_status&ajax=1`
  recibe `task_ids[]` y `status`, exige `tareas.editar` y responde JSON.
- El endpoint sólo acepta IDs de la página que el cliente seleccionó mediante
  CoreList; no admite el alcance `filtered` porque la lista usa cursor.
- `TaskService::updateStatusBulk()` vuelve a comprobar existencia, pertenencia
  operativa y la regla de subtareas de cada proyecto antes de mutar. Mantiene
  los mismos eventos, notificaciones y webhooks de `updateStatus()`.

# Contrato API de extracciones agenticas (2026-07-31)

- `GET /api/v1/extractions` y `GET /api/v1/extractions/{id}` requieren `extractions:read`.
- `PATCH /api/v1/extractions/{id}` y `POST /api/v1/extractions/{id}/contact-attempts` requieren `extractions:write`.
- El detalle incluye la introducción y el payload de origen importado por `app_scrapper`; las mutaciones quedan auditadas en `core_extraction_agent_events`.
- Registrar un contacto no envía ningún mensaje. La creación de prospecto/cliente y el envío se ejecutan mediante los recursos core y sus scopes funcionales.
