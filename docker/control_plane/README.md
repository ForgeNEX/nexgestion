# Control Plane

La operativa soportada del control plane vive en el CLI unificado:

```bash
python ops.py control --help
```

Referencia principal:

- [Operativa completa](../docs/OPERATIONS.md)
- [Arquitectura y convenciones](../docs/ARCHITECTURE.md)

## Diseño visual (tokens alineados con Theme V2 del CRM)

`templates/layout.html` define el sistema de diseño compartido por las 22 plantillas
en un bloque `:root`. Los valores están alineados con el preset `enterprise` de
Theme V2 del CRM (`src/Themes/ThemeSchema.php`): negro `#17191c` como color
primario, naranja `#ff6a00` como acento de marca/acción, tipografía Space
Grotesk (títulos) + Inter (cuerpo) + IBM Plex Mono (etiquetas/badges/tabs en
mayúsculas), y la misma escala de radios/sombras/motion.

Aviso para quien edite plantillas nuevas: por compatibilidad con
`static/control-plane-utilities.css` (Tailwind compilado, que ya referencia
estos nombres en clases arbitrarias como `bg-[var(--fgx-red)]`), se
conservaron los NOMBRES históricos de variable aunque cambiaron los
valores. En concreto, `--fgx-red`/`.btn-red` ya **no** son literalmente rojos:
son el acento naranja de marca (la mayoría de sus usos históricos son CTA
primarias, no acciones destructivas). Para una acción que borra o purga datos
de verdad, usa la clase nueva `.btn-destructive` (rojo real,
`--fgx-destructive`), no `.btn-red`.

El refresco visual se aplicó primero al sistema compartido (por eso cascada a
las 22 plantillas) y después, con detalle propio, a `login.html`,
`partner_v2.html`, `customer_onboarding.html` y `admin.html` (KPI grid
responsive). El resto de plantillas hereda paleta/tipografía/componentes pero
no ha recibido una pasada de composición dedicada todavía.

## Rendimiento de `Tenants` y `Actividad` (escaneo de tenants en disco)

`discover_tenants()` y `tenant_activity_snapshot()` (`orchestrator.py`) leen el
estado real de cada tenant ejecutando subprocesos (`docker compose ps`,
`docker exec ... mysql -e`), no vía API. Con muchos tenants, hacerlo en
secuencial escalaba linealmente y se notaba como lag real al abrir esas dos
pestañas. Ambas funciones resuelven ahora los tenants en paralelo
(`ThreadPoolExecutor`, tope de 16 hilos simultáneos) conservando el orden por
nombre; `_resolve_mysql_cli()` cachea el binario `mysql`/`mariadb` detectado
por contenedor con un lock de doble comprobación, para no repetir esa sonda
en cada una de las 4 consultas de actividad por tenant ni bajo carrera
concurrente.

La caché de proceso (`TENANTS_CACHE_TTL=8s`, `ACTIVITY_CACHE_TTL=20s` en
`app.py`) sigue aplicando encima de esto. `get_cached_tenant_activity()`
tenía un bug: cuando el caller ya traía la lista de tenants descubiertos (el
único caller real, la pestaña Actividad), se saltaba la caché por completo y
recalculaba todo en cada visita; ahora la caché se consulta siempre primero.

El tope de 16 hilos es deliberado: acota cuántos `docker exec`/`docker
compose` concurrentes puede lanzar el panel contra el daemon Docker y el
contenedor MariaDB compartido. Si el número de tenants crece mucho y el
límite empieza a notarse, es el valor a revisar (`max_workers=min(16, ...)`
en `discover_tenants()`/`tenant_activity_snapshot()`), no a eliminar sin más.

## Facturación Stripe

El catálogo comercial se administra en `Administración > Facturación`. Al publicar una
oferta mensual de CRM, el control plane crea el Product/Price correspondiente en Stripe
y conserva sus identificadores. Configura `CP_STRIPE_SECRET_KEY` y los valores asociados
en `.env` antes de publicar. Las rutas de Checkout y webhook son `/partner/requests/<id>/checkout`
y `/stripe/webhook`. Un Checkout confirmado en Stripe encola el tenant
con 14 días de prueba; las demos de partner continúan siendo independientes y duran 48 horas.

Las cancelaciones terminan el periodo actual, suspenden el tenant al finalizar y conservan
sus datos 14 días más. La tarea `python ops.py maintenance billing-lifecycle --dry-run`
permite revisar suspensiones y purgas antes de ejecutarlas.

Partners disponen de `/partner/billing-portal` para actualizar pagos y consultar sus
facturas. Administración puede abrir el portal de un tenant desde el listado de tenants.

La superficie externa soportada sigue siendo `ops.py`.

Al actualizar el Control Plane usa `python ops.py control refresh`: además de aplicar
migraciones y reiniciar el servicio, sincroniza `requirements.txt` dentro de su `.venv`.

## Perímetro de red y systemd

En producción `CP_HOST=127.0.0.1`: NPMplus (red de host) es la única entrada
HTTP(S) pública. Después de actualizar un panel existente, publica primero el
proxy y luego regenera sólo la unidad:

```bash
python ops.py control publish-edge --domain "$CP_DOMAIN" --port "$CP_PORT"
python ops.py control install-service
```

`install-service` no reinstala el panel ni modifica la base de datos. Regenera,
habilita y reinicia `nexgestion-server.service` y
`nexgestion-control-worker.service`: el primero sólo atiende HTTP y el segundo
consume trabajos de fondo. Ambas unidades leen `control_plane/.env` mediante
`EnvironmentFile`; ese archivo contiene los secretos y debe mantenerse con
permisos `0600`.

`CP_STACK_ROOT` debe apuntar al directorio que contiene `ops.py` y
`control_plane/` (puede ser relativo, como `..`, desde `control_plane/`). El
orquestador resuelve `ops.py` a una ruta absoluta antes de arrancar el proceso
hijo; así los trabajos de provisioning no cambian de raíz al ajustar su
directorio de ejecución.

Un evento Stripe fallido queda durablemente registrado y sólo se reintenta por
orden explícita, después de revisar su efecto externo:

```bash
python ops.py control requeue-webhook --event-id evt_...
```

### Recuperación de contraseña

El login del Control Plane ofrece `/forgot-password` para superadmins, administradores
globales y partners. El enlace `/reset-password` usa tokens hashados, de un solo uso y
con caducidad configurable mediante `CP_PASSWORD_RESET_TTL_MINUTES` (60 minutos por
defecto). El correo se envía con el SMTP definido en `.env.tools`; la respuesta pública
no confirma si el correo solicitado pertenece a una cuenta activa.

La migración `20260801_0018_password_reset_tokens.sql` se aplica con el flujo habitual
de `python ops.py control refresh` o con `python docker/control_plane/run_migrations.py`.
La oferta privada usa además `20260801_0019_private_courtesy_billing.sql` y la alta pública
usa `20260801_0020_public_self_service_trials.sql`, aplicadas por el mismo flujo de migraciones.

### Gestión Partner de demos y tenants

En `GET /partner?tab=demos`, el Partner propietario puede consultar URL, login,
estado, expiración y contraseña de sus demos. Las contraseñas se almacenan
cifradas en `demo_tenants.admin_password_encrypted`; la acción de regeneración
sirve también para demos activos antiguos cuya contraseña histórica ya fue
eliminada.

En `GET /partner?tab=onboarding`, los tenants atribuidos conservan su slug y
URL. El Partner no ve sus contraseñas: `POST /partner/tenants/{slug}/request-password-reset`
restablece al administrador local exacto y envía la nueva clave sólo a su
correo. Requiere migración aplicada, SMTP funcional y que el tenant incluya
`bin/reset_tenant_admin_password.php`.

Después de actualizar el código ejecuta `python ops.py control refresh` para
aplicar `20260903_0032_partner_demo_credentials.sql`, sincronizar dependencias y
reiniciar el servicio web y el worker.
### Flujos de alta y venta

Hay cuatro recorridos separados:

- **Partner:** crea el tenant desde su asistente, aplica solo sus ofertas y descuentos, y pasa por Stripe con la prueba configurada.
- **Administración:** crea un tenant de cortesía (`admin_courtesy`) sin cobro inicial. Desde **Tenants** puede crear una oferta privada con importes propios para ese tenant, combinando cuota mensual y pago único, y enviarla por Checkout.
- **Cuenta cliente:** `/account/onboarding` crea una solicitud propia de prueba de 14 días tras registro/login local o Google; si el provisioning falla, la tarjeta del cliente permite reintentar el mismo request conservando slug, prueba y propiedad, sin crear un segundo tenant.
- **Invitación directa:** Administración envía una invitación al correo del cliente. El destinatario abre `/refer/{token}`, se identifica con ese correo y continúa el mismo onboarding de 14 días; la facturación se gestiona después desde `/account`.
- **Compatibilidad legacy:** `/order?token=…` solo redirige los enlaces históricos al onboarding autenticado. `/order` sin token redirige a `/account`; ya no procesa formularios, Checkout ni provisioning público.

La prueba directa dura 14 días por defecto. Al finalizar, la Cuenta ofrece el pago y conserva el estado de facturación del CRM. Se permite el acceso hasta `CP_PUBLIC_TRIAL_BLOCK_DELAY_DAYS` días después del vencimiento (1 por defecto); después se suspende y la prueba se purga según `CP_PUBLIC_DEMO_RETENTION_DAYS` (15 días bloqueada por defecto).

Las ofertas privadas de tenants que estuvieron en cortesía no usan prueba: el Checkout cobra inmediatamente la cuota recurrente y/o el importe único definidos por Administración. El enlace dura 23 horas; el ciclo automático envía un recordatorio en las últimas 6 horas y suspende el tenant después de `CP_PRIVATE_BILLING_GRACE_DAYS` días sin pago (15 por defecto). La oferta y sus precios quedan congelados en `tenant_private_billing_contracts` y `tenant_private_billing_lines`, sin alterar el catálogo público.

El onboarding directo exige una Cuenta autenticada. El dominio de tenant se deriva siempre de `slug + CP_TENANT_DOMAIN_SUFFIX`; los dominios personalizados se gestionan desde Administración/Soporte.

Las invitaciones nuevas guardan `public_token` para permitir `Copiar link` desde el panel y compartirlo por canales externos como WhatsApp. Invitaciones históricas que solo conservaban `token_hash` no pueden reconstruirse; Administración puede generar un link nuevo desde la tabla.
### Catálogo de módulos incluido en cada build

`build.bat` ejecuta `python docker/prepare_allowed_modules.py` y `python docker/export_module_catalog.py` antes de construir la imagen. Ambos scripts leen la allowlist raíz `.allowmodules`: solo esos slugs entran en la imagen Docker y solo esos slugs generan `module_catalog.json`, de modo que producción no depende del árbol local completo `modules/`. La entrada `*` expande todos los directorios con `manifest.json`; puede convivir con slugs explícitos sin publicar duplicados.

El `module_catalog.json` exportado por la build ya no transporta precios. Solo publica metadatos técnicos del módulo oficial (`slug`, `name`, `description`, `version`, `icon`, autor) para que el Control Plane sincronice su registro interno.

El precio oficial, moneda, tipo de cobro, canales (`direct` / `partner`) y activación comercial se editan en `Administración > Facturación` y quedan guardados en `official_module_catalog`. Stripe replica esas decisiones del Control Plane; el `manifest.json` del módulo ya no gobierna el pricing oficial.

En local pueden convivir más módulos dentro de `modules/`, pero si su slug no está en `.allowmodules` no viajarán en la build, no aparecerán en la tienda y ningún tenant de producción podrá comprarlos o instalarlos como módulos oficiales.

Los partners pueden subir ZIPs privados solo para sus propios tenants desde su panel. Esa operación copia o actualiza el árbol del módulo únicamente en `tenants/<slug>/modules_custom`, con backup y reemplazo limpio cuando el slug ya existía. No toca `modules/`, no instala el módulo automáticamente y rechaza cualquier slug que pertenezca al catálogo oficial.

El Control Plane muestra el catálogo en la creación de tenants, guarda una instantánea de la selección en `tenant_request_modules` y la convierte en `MODULES_ALLOWED` al desplegar. El tenant instala y activa esa selección; en producción el CRM impide activar módulos internos no autorizados. Los ZIP/Labs permanecen en `modules_custom` y no se restringen. El topbar del CRM sólo muestra la tienda oficial en `MODULES_COMMERCIAL_MODE=production`: las adquisiciones gratuitas y los Checkouts de pago se validan exclusivamente aquí y, tras su confirmación, se reconcilia la lista completa de entitlements activos contra `MODULES_ALLOWED`.

### Módulos durante onboarding Partner

Los grants `Admin -> Partner -> Tenant` se conservan sólo como histórico y no
habilitan nuevas concesiones. Un Partner delegado administra el CRM de su
cliente y puede reclamar módulos oficiales gratuitos; quedan registrados como
`free_claim` del tenant y se sincronizan al runtime sin recrearlo. Los módulos
de pago exigen que quien los solicite sea la membresía `owner` activa del
tenant: sólo esa identidad crea el Checkout y su cuenta Stripe directa.
