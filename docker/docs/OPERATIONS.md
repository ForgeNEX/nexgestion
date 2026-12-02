# Operativa NEX OPS

Esta guía documenta la operativa real del directorio `docker/` después del refactor a `ops.py`.

## Entrada única

Todo el stack se opera desde:

```bash
python ops.py --help
```

Áreas disponibles:

- `infra`
- `crm`
- `control`
- `labs`
- `store`
- `maintenance`
- `global`
- `doctor`

Si se ejecuta `python ops.py` sin argumentos, aparece un menú interactivo. Para automatización, CI o uso desde otros sistemas, siempre usar subcomandos explícitos.

## Flujo recomendado en servidor limpio

1. Copiar el árbol completo a la ruta final, por ejemplo `/opt/nexgestion`.
2. Revisar y completar los `.env` reales.
3. Levantar infraestructura común.
4. Instalar control plane, labs y store.
5. Desplegar tenants CRM según necesidad.

Ejemplo mínimo:

```bash
python ops.py infra install
python ops.py control install
python ops.py labs deploy
python ops.py store deploy
python ops.py crm deploy --tenant-slug demo1 --admin-email admin@example.com --admin-password secret123
```

## Referencia de comandos

### `infra`

Infraestructura compartida: MariaDB, Redis y NPMplus.

```bash
python ops.py infra install [--pull] [--recreate]
python ops.py infra update
python ops.py infra status
python ops.py infra restart
```

Flags:

- `--pull`: hace `docker compose pull` antes del `up`.
- `--recreate`: fuerza recreación de contenedores y elimina huérfanos.

Notas:

- `infra update` equivale a `install --pull --recreate`.
- La recreación de infraestructura es siempre explícita: `infra update` o
  `infra install --recreate`. Un despliegue o actualización de tenant nunca
  la solicita.
- `infra install`, `infra update` e `infra restart` esperan que MariaDB, Redis
  y NPMplus estén en ejecución y que los healthchecks declarados estén sanos.
  `infra status` devuelve error mientras esa condición no se cumpla.
- `infra` ya no despliega `store`.

### `crm`

Operaciones sobre tenants CRM.

#### `crm deploy`

```bash
python ops.py crm deploy \
  --tenant-slug demo1 \
  --admin-email admin@example.com \
  --admin-password secret123 \
  [--domain demo1.nexgestion.es] \
  [--tenant-port 8180] \
  [--admin-name "Administrador"] \
  [--official-contact-name "ForgeNEX"] \
  [--official-contact-email "info@example.com"] \
  [--official-contact-phone "+34000000000"] \
  [--mariadb-container nexgestion_mariadb] \
  [--mariadb-root-password ...] \
  [--db-name crm_demo1] \
  [--db-user crm_demo1] \
  [--db-pass ...] \
  [--reset-existing] \
  [--send-email] \
  [--mail-to destino@example.com] \
  [--base-dir /ruta/tenants]
```

Obligatorios:

- `--tenant-slug`
- `--admin-email`
- `--admin-password`

Comportamiento:

- Si no se pasa `--domain`, se resuelve automáticamente como `<slug>.<OPS_TENANT_BASE_DOMAIN>`; la opción 2 del menú lo muestra como valor propuesto y permite confirmarlo con Enter.
- La opción 2 detecta un directorio de tenant existente y pide confirmación explícita antes de añadir `--reset-existing`; responder distinto de `s/sí/yes` cancela sin modificarlo.
- Si el puerto indicado está ocupado, se reasigna automáticamente al siguiente libre.
- El tenant nuevo nace desde `tenant/.env.crm`, luego se aplica `tenant/.env.override`, y al final se inyectan los valores dinámicos del tenant.
- Crea base de datos y usuario MySQL.
- Comprueba que la infraestructura compartida está disponible sin descargar ni recrear sus contenedores; espera a MariaDB antes de ejecutar SQL. Las actualizaciones de MariaDB, Redis o NPMplus se realizan exclusivamente con `infra update`.
- En un servidor vacío, ese mismo paso crea los servicios de infraestructura
  que falten con `docker compose up -d --no-recreate`; no altera servicios ya
  existentes.
- Hace `pull` y `up` del contenedor `app`.
- Genera claves VAPID por tenant.
- Ejecuta provisión inicial, migraciones y sync de rutas públicas.
- Publica DNS y proxy inverso en Cloudflare/NPMplus. Como NPMplus usa red del
  host y los tenants se enlazan a loopback, cada upstream apunta a
  `127.0.0.1:<TENANT_PORT>`; nunca a la IP pública del servidor.

#### `crm publish-edge`

```bash
python ops.py crm publish-edge --tenant <slug>
```

Republica únicamente el registro DNS y el proxy NPMplus leyendo el dominio y
puerto ya guardados en `.env.crm`. Úsalo para reparar un `502` de proxy tras un
cambio de red. No recrea el contenedor, no ejecuta migraciones y no modifica la
base de datos ni el usuario administrador.

#### `crm update`

```bash
python ops.py crm update --tenant demo1 --tag latest [--yes] [--strict-ready] [--ready-timeout 25] [--email|--no-email] [--no-report] [--base-dir /ruta/tenants]
python ops.py crm update --all --tag latest [--yes] [--strict-ready] [--ready-timeout 25] [--email|--no-email] [--no-report] [--base-dir /ruta/tenants]
```

Reglas:

- Hay que usar `--tenant <slug>` o `--all`.
- Si no se indica `--tag`, se aplica `latest`.
- `--email` y `--no-email` son excluyentes.
- `--yes` evita confirmación.

Comportamiento:

- Fusiona `tenant/.env.crm` base + env actual del tenant + `tenant/.env.override`.
- Conserva claves protegidas del tenant: slug, dominio, URL, DB, secretos únicos, etc.
- Cambia el tag de `CRM_IMAGE`.
- Recreate del contenedor `app`.
- Si el nuevo `app` no arranca o no queda listo antes de las migraciones,
  restaura el `.env.crm` y el runtime anterior. No se revierte automáticamente
  una migración que ya haya empezado: el informe identifica la fase y conserva
  la evidencia para una recuperación deliberada.
- Ejecuta migraciones core y módulos.
- Ejecuta sync del registro de módulos.
- Regenera claves VAPID si faltan.
- Verifica bridge CRM <-> Labs.
- Reconciliación declarativa del edge: actualiza DNS y el proxy NPMplus con
  `TENANT_DOMAIN` y `TENANT_PORT` de cada tenant, igual que un despliegue
  nuevo. No requiere editar NPMplus manualmente.

Para reconciliar sin actualizar imágenes ni recrear CRM ya existentes, usar
`python ops.py crm publish-edge --all`. Para uno concreto, usar
`python ops.py crm publish-edge --tenant <slug>`.
- En flujo interactivo, confirma la actualización con respuesta por defecto `sí`.
- En flujo interactivo, al finalizar pregunta si se quiere enviar correo al cliente; la respuesta por defecto es `no`.
- Opcionalmente envía correo al cliente.
- Genera un reporte detallado en `tenants/update_reports/` salvo que se use `--no-report`:
  - `update_*.md`: lectura operativa por tenant, fase fallida, comando, exit code, stdout/stderr, duración, `docker compose ps`, health y `docker logs --timestamps --tail 200`.
  - `update_*.json`: la misma evidencia estructurada para automatización y análisis posterior.
  - Cada tenant aparece aunque falle en preparación, arranque, caché, migraciones, sync, VAPID o bridge.
  - Las migraciones core/módulos fallidas se consultan desde `schema_migrations` y `module_schema_migrations` dentro del contenedor.
  - Se redactan valores de variables conocidas como secretos antes de persistir la evidencia.

#### `crm backup`

```bash
python ops.py crm backup --tenant demo1 [--output-dir /ruta/backups] [--mariadb-container nexgestion_mariadb] [--mariadb-root-password ...] [--yes] [--base-dir /ruta/tenants]
```

#### `crm restore`

```bash
python ops.py crm restore --backup /ruta/backup.tar.gz [--tenant demo1] [--tenant-port 8180] [--image-tag latest] [--mariadb-container nexgestion_mariadb] [--mariadb-root-password ...] [--yes] [--base-dir /ruta/tenants]
```

#### `crm verify`

```bash
python ops.py crm verify [--tenant-dir /ruta/tenant] [--tenants-base-dir /ruta/tenants] [--tenant-slug demo1] [--json]
```

### `control`

Control plane y su bootstrap.

```bash
python ops.py control install [--skip-infra]
python ops.py control start
python ops.py control migrate [--skip-infra]
python ops.py control refresh
python ops.py control restart-service
python ops.py control install-service
python ops.py control requeue-webhook --event-id evt_...
python ops.py control publish-edge --domain <dominio-control-plane> --port 8088
```

Uso recomendado:

- `control install`: instalación inicial del panel y alta inicial del superadmin.
- `control refresh`: detiene ordenadamente web y worker, aplica migraciones SQL y arranca ambos servicios. Si una migración falla, intenta restaurar ambos servicios antes de devolver el error.
- `control restart-service`: reinicio aislado de web y worker sin tocar esquema.
- `control install-service`: regenera exclusivamente la unidad systemd desde
  `control_plane/.env`, habilita y reinicia web y worker; no reinstala, no
  altera usuarios ni toca la base de datos.
- `control requeue-webhook`: reencola un evento Stripe sólo si está en `failed`
  y no tiene ya un job activo. Úsalo tras revisar el error y el efecto Stripe.

Seguridad de sesión:

- `CP_SESSION_COOKIE_SECURE=1`, `CP_SESSION_COOKIE_HTTPONLY=1` y
  `CP_SESSION_COOKIE_SAMESITE=Lax` son los valores de producción. El acceso al
  panel debe pasar por HTTPS/NPMplus; no usar el puerto directo HTTP del host
  para una sesión real.
- `CP_HOST=127.0.0.1` es el valor de producción: NPMplus, que usa red del host,
  publica HTTPS hacia ese loopback. No usar `0.0.0.0` salvo una excepción de red
  documentada y protegida por firewall equivalente.
- `CP_TRUSTED_PROXY_IPS=127.0.0.1,::1` limita el uso de `CF-Connecting-IP` y
  `X-Forwarded-For` a NPMplus. No añadir IPs externas salvo que sean proxies
  propios y verificables; de otro modo se falsearía el rate limit público.
- `control_plane/.env` contiene secretos y debe tener modo `0600`. La unidad
  systemd lo carga mediante `EnvironmentFile`, sin copiar claves ni contraseñas
  a `/etc/systemd/system/nexgestion-server.service`.

Para migrar un panel existente sin ventana de exposición, ejecutar en este orden:

```bash
python ops.py control publish-edge --domain "$CP_DOMAIN" --port "$CP_PORT"
python ops.py control install-service
```

El primer comando debe confirmar que NPMplus apunta a `127.0.0.1:<puerto>`.
El segundo regenera y reinicia la unidad, aplicando el bind loopback. Comprobar
después el acceso HTTPS público y que el puerto no escucha en una interfaz externa.
- `control refresh` aplica la migración que elimina contraseñas históricas de
  demos ya activas, fallidas o purgadas. Las credenciales de un demo se envían
  por correo cuando termina el provisioning y no se muestran en avisos web.
- La sustitución de `CP_SECRET_KEY` invalida las sesiones existentes. Debe
  programarse y verificarse como una operación explícita, nunca regenerarse de
  manera silenciosa durante un refresh.

### `labs`

Module Labs y su publicación externa.

```bash
python ops.py labs deploy [--skip-infra] [--skip-edge] [--no-pull] [--force-recreate] [--force-infra]
python ops.py labs restart
python ops.py labs logs
```

`labs deploy` inicia la infraestructura si procede, aprovisiona de forma
idempotente la base dedicada `modules_lab` usando temporalmente
`MARIADB_ROOT_PASSWORD` de `docker/infra/.env`, genera el usuario de aplicación
y escribe `DATABASE_URL` en `docker/labs/.env`. Labs nunca recibe la credencial
root de MariaDB.

Limitación actual:

- `--force-infra` está aceptada por el parser, pero no tiene efecto en la implementación actual.

### `store`

Tienda de módulos y herramientas de seeding.

```bash
python ops.py store install [--skip-infra] [--skip-edge] [--build]
python ops.py store refresh [--skip-infra] [--skip-edge] [--build]
python ops.py store deploy [--skip-infra] [--skip-edge] [--build] [--force-infra]
python ops.py store export-seeder
python ops.py store import-seeder
```

Uso recomendado:

- `store install`: primera instalación. Fija `STORE_DATA_PATH` fuera del árbol sincronizado, aprovisiona la base MariaDB del store, genera secretos faltantes, pide el admin raíz y autoimporta seeder si el catálogo está vacío.
- `store refresh`: mantenimiento normal. Reusa la persistencia actual y no vuelve a pedir ni sobrescribir credenciales raíz.
- `store deploy`: modo inteligente; instala si detecta que Store aún no está inicializada, y en caso contrario hace refresh.
- Store recibe sólo `STORE_SMTP_*` desde `store/.env`; `store deploy` los
  sincroniza desde `.env.tools` si faltan. Ya no monta `.env.tools` completo
  dentro del contenedor.

Limitación actual:

- `--force-infra` está aceptada por el parser, pero no tiene efecto en la implementación actual.

### `maintenance`

Automatizaciones y tareas recurrentes.

```bash
python ops.py maintenance cleanup-demos
python ops.py maintenance commissions
python ops.py maintenance billing-lifecycle [--dry-run]
python ops.py maintenance run-cron [--base-dir /ruta/tenants] [--php-bin php] [--app-root /var/www/html] [--queues default,email,fiscal]
python ops.py maintenance smoke [--tenant demo1] [--base-dir /ruta/tenants] [--php-bin php] [--app-root /var/www/html]
```

`maintenance smoke` comprueba:

- que `control_plane/orchestrator.py` sigue enlazado con `ops.py` y usa `crm update --all --yes`
- que existe el `crontab` global con el marcador del scheduler de tenants
- que cada tenant objetivo tiene contenedor `running`
- que dentro del contenedor existen `bin/cron_entry.php`, `bin/provision_tenant.php` y al menos un script de migración
- que `cron_entry.php` ejecuta correctamente dentro del contenedor

En producción Docker, `crm deploy` y `crm update` instalan o actualizan automáticamente el scheduler global. Se ejecuta cada minuto y entra en cada contenedor para consumir las colas `default`, `email` y `fiscal`.

En desarrollo o una instalación autoalojada sin Docker, el cron del host debe invocar PHP directamente:

```bash
* * * * * /usr/bin/php /ruta/al/crm/bin/cron_entry.php --queue=default,email,fiscal >> /var/log/nexgestion-cron.log 2>&1
```

### `global`

Actualización conjunta de servicios comunes.

```bash
python ops.py global services
python ops.py global update
```

Comportamiento:

- `global services` actualiza `control`, `labs` y `store` sin tocar `infra`.
  En `control` usa refresh, no reinstalación.
- `global update` actualiza en cadena `infra`, `control`, `labs` y `store`.
  En `control` usa refresh, no reinstalación.
- No toca tenants CRM.

### `doctor`

Auditoría rápida del stack.

```bash
python ops.py doctor
```

## Variables clave

Archivos operativos principales:

- `.env.tools`
- `infra/.env`
- `control_plane/.env`
- `labs/.env`
- `store/.env`
- `tenant/.env.crm`
- `tenant/.env.override`

Los tenants escuchan por defecto en `127.0.0.1`; NPMplus es la entrada HTTP(S)
pública. Sólo cambiar `TENANT_BIND_IP` a una interfaz expuesta si existe una
necesidad operativa concreta y se han aplicado controles de red equivalentes.

`tenant/.env.crm` y cualquier `.env` real son configuración productiva local:
no se versionan. Los archivos `*.example` no contienen secretos y se mantienen
en paralelo con sus `.env` locales cuando se añade una variable.

Para correo de Store, definir en `store/.env`:

- `STORE_SMTP_HOST`, `STORE_SMTP_PORT`, `STORE_SMTP_ENCRYPTION`
- `STORE_SMTP_USER`, `STORE_SMTP_PASS`
- `STORE_SMTP_FROM_EMAIL`, `STORE_SMTP_FROM_NAME`

### Stripe Billing del control plane

El catálogo de ofertas se administra desde el panel y publica Products/Prices en Stripe.
Antes de usarlo, completar en `control_plane/.env`:

- `CP_STRIPE_SECRET_KEY`: clave secreta del modo Stripe correspondiente (test o live).
- `CP_STRIPE_WEBHOOK_SECRET`: secreto de firma del endpoint de webhook; se usará al
  activar el ciclo de Checkout en el siguiente bloque.
- `CP_STRIPE_CURRENCY`: moneda ISO de las ofertas, `eur` por defecto.
- `CP_STRIPE_TRIAL_DAYS`: prueba gratuita por defecto, `14`.

No editar importes ni crear precios ad-hoc directamente en Stripe: el control plane
guarda la referencia de cada precio para preservar contratos e histórico.

El flujo comercial usa `POST /partner/requests/<id>/checkout` para partners,
`/order?mode=trial&profile=demo` para demos públicas, `/order?token=…` para enlaces
manuales de pago inmediato y `POST /stripe/webhook` como endpoint público firmado por
Stripe. Un Checkout de trial crea la suscripción sin tarjeta, genera el enlace de pago
al finalizar y encola el provisioning. Las demos públicas son tenants reales y se
bloquean un día después del vencimiento; se purgan tras 15 días bloqueadas.

`maintenance billing-lifecycle` suspende suscripciones en impago que superen
`CP_STRIPE_PAST_DUE_GRACE_DAYS` (7 por defecto) y purga tenants cancelados tras
`CP_STRIPE_RETENTION_DAYS` (14 por defecto). Usar `--dry-run` antes de habilitarlo
en producción. El scheduler global lo programa cada hora por defecto; puede ajustarse
desde `.env.tools` con `BILLING_LIFECYCLE_ENABLED`, `BILLING_LIFECYCLE_CRON_EXPR` y
`BILLING_LIFECYCLE_LOG_FILE`.

El portal alojado de Stripe se abre en `/partner/billing-portal` para el pagador partner
y desde la acción `FACTURACIÓN` del tenant para administración. Sus opciones de pago,
facturas y cancelación se habilitan desde la configuración de Customer Portal en Stripe.

Plantillas y referencias:

- `.env.tools.example`
- `infra/.env.example`
- `control_plane/.env.example`
- `labs/.env.example`
- `store/.env.example`
- `tenant/.env.crm.example`

## Rutas importantes

- `OPS_TENANTS_BASE_DIR`: base de tenants desplegados.
- `OPS_BACKUPS_BASE_DIR`: base de backups.
- `LABS_TENANTS_HOST_PATH`: ruta host real donde viven los tenants CRM para montar ese árbol dentro de Labs.
- `LABS_TENANTS_MOUNT_PATH`: ruta visible dentro del contenedor Labs que usan los symlinks del bridge hacia `modules_custom`.
- `tenant/`: plantilla maestra de nuevos tenants.
- `tenants/`: instancias desplegadas.
- `backups/`: backups generados.

## Observaciones operativas

- El árbol completo puede copiarse a otra ruta sin reescribir el código.
- `global update` no sustituye `crm update`.
- Los puertos de tenants no son fijos globales.
- Para scripting y automatización, preferir siempre `ops.py ...`.
### Cortesía administrativa y activación de cobro

El formulario de tenant directo permite `Cortesía admin: desplegar sin cobrar`. Este estado (`admin_courtesy`) solo puede crearlo un administrador y no genera cobro automático. Desde **Tenants** se crea una oferta privada con precio cerrado para ese tenant: puede incluir cuota recurrente, pago único o ambos. El Checkout cobra inmediatamente al aceptar y no aplica trial.

El enlace privado dura 23 horas. El worker del Control Plane envía un recordatorio durante las últimas 6 horas y, si no se completa el pago antes de `CP_PRIVATE_BILLING_GRACE_DAYS` días (15 por defecto), suspende el tenant. Administración puede reenviar el recordatorio o regenerar el Checkout si el enlace ya expiró. Los importes quedan congelados en el contrato privado y no modifican el catálogo global.
La migración `20260801_0019_private_courtesy_billing.sql` se aplica con `python ops.py control refresh`.
