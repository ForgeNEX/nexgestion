# Pool de tenants en caliente: onboarding instantáneo

## Estado

**Implementado, apagado y sin probar contra Docker.** Las cinco fases están en
el repositorio (`22ab6c8`, `d339c0e`, `f7208be`, `e2e45cb`, `4588311`) con 33
pruebas propias. `CP_TENANT_POOL_ENABLED=0` por defecto: desplegar esto no
cambia nada hasta que se encienda a propósito.

Lo que **no** está verificado, y no se puede verificar en el entorno de
desarrollo porque no hay Docker: que un slot real arranque, migre y responda.
Todas las pruebas ejercitan las decisiones (qué se salta el modo pool, qué se
reescribe al reclamar, qué se puede retirar) con el entorno neutralizado. El
primer `pool-fill` contra el VPS es la primera prueba de verdad.

## Puesta en marcha

En orden, parando en el primer paso que no salga como se describe:

1. **Un slot a mano, con el pool aún apagado.**
   `python3 docker/ops.py crm pool-fill`
   Debe terminar en `=== OK ===`, decir `SLOT DE RESERVA listo` e imprimir
   `POOL_RESOURCE_KEY=nxs…`. Comprobar que **no** aparece en Cloudflare, ni en
   NPMplus, ni en el Store: un slot no publica nada.
2. **Que el slot esté sano.** `docker ps` debe mostrarlo (con la etiqueta
   `com.nexgestion.tenant.domain` vacía todavía) y
   `docker exec <contenedor> php -r "require 'config.php'; echo CRM_INSTALLED;"`
   debe decir `true`.
3. **Reclamarlo a mano contra un dominio de prueba**, para ver el camino
   completo antes de automatizarlo:
   `python3 docker/ops.py crm pool-claim --resource-key nxs… --tenant-slug prueba
   --admin-email … --admin-password …`
   Ahora sí deben aparecer el DNS, el proxy y el certificado.
4. **Retirar ese tenant de prueba** con `crm pool-retire`. Debe **negarse**,
   porque ya está reclamado. Eso confirma que la guarda destructiva funciona en
   el servidor real, no sólo en las pruebas.
5. Sólo entonces, `CP_TENANT_POOL_ENABLED=1` y reiniciar el control plane. El
   worker repone el inventario solo hasta `CP_TENANT_POOL_TARGET_SIZE`.

Para volver atrás en cualquier momento: `CP_TENANT_POOL_ENABLED=0` y reiniciar.
Las altas vuelven al despliegue completo de inmediato; los slots que queden se
retiran con `crm pool-retire` uno a uno.

## Origen

Este documento nació como análisis previo — qué existe hoy, qué diseño encaja,
y qué decisiones eran técnicas frente a cuáles eran de negocio. Se conserva
entero porque el razonamiento sigue siendo el que explica el código.

## Objetivo

Que dar de alta un tenant nuevo —desde el panel de partner, desde el admin, o
desde el alta de autoservicio— sea *asignar* un tenant ya desplegado y
migrado, no *desplegarlo*. Hoy "crear" tarda minutos porque construye un stack
entero desde cero; con un pool de tenants "en caliente" (vírgenes, con imagen
descargada, esquema migrado, `sincronizar()` ya corrido) la creación pasa a
ser: coger uno del pool, escribirle dominio/credenciales/módulos, publicar su
DNS, y lanzar en background la reposición del siguiente relevo.

## Cómo se crea un tenant hoy (mapa exacto, con archivos)

Todo el trabajo vive en una sola función,
`docker/ops/services/crm.py:1159 deploy_tenant()`, invocada por
`ops.py crm deploy` desde `docker/control_plane/orchestrator.py:99
provision_tenant_via_deployer()`, encolada como `background_jobs` de tipo
`tenant_provision` (`docker/control_plane/app.py:2988
queue_tenant_provision_job()`) y ejecutada por un worker único y secuencial
(`docker/control_plane/app.py:3738 background_job_worker_loop()`, sondeo cada
`BACKGROUND_JOB_WORKER_POLL_SECONDS = 2.0`, un job a la vez — **dos altas
simultáneas ya se serializan hoy**, antes de tocar nada de este plan).

Dentro de `deploy_tenant()`, en orden:

1. Copia la plantilla `docker/tenant/docker-compose.yml` a `tenants/<slug>/`.
2. Crea `data/uploads`, `data/storage`, `modules_custom`, copia secretos
   compartidos (`provision_tenant_secrets()`, línea 257 — hoy sólo el
   `firebase-service-account.json`).
3. Escribe `tenants/<slug>/.env.crm` con **~40 variables**: nombre de
   contenedor, puerto, slug, dominio, clave de cifrado (`APP_CRYPTO_KEY`,
   aleatoria), credenciales de BD, prefijo de Redis, nombre de cookie de
   sesión, credenciales del admin, contacto oficial, credenciales de
   integración con el control plane, `CRM_INSTALLED=true` **desde el
   principio** (el tenant nunca pasa por el asistente web `install.php`).
4. Crea la base de datos y el usuario en el `nexgestion_mariadb`
   **compartido** (`CREATE DATABASE`/`CREATE USER`, línea ~1310).
5. `docker compose pull app` + `docker compose up -d` + espera activa hasta
   que responda `/login.php` (`wait_for_tenant_app_ready`, timeout 90 s).
6. Genera claves VAPID **dentro del contenedor ya vivo**
   (`generate_vapid_in_container`), las escribe en `.env.crm`, y **repite el
   pull + `up -d --force-recreate` + espera** (el tenant arranca dos veces
   durante su propia alta).
7. `docker exec … php bin/provision_tenant.php`: crea el grupo
   Administrador y el usuario admin, y llama a
   `GestorModulos::sincronizar()` — el propio comentario del script
   (`bin/provision_tenant.php:275`) documenta que esto por sí solo son
   **521 sentencias SQL** (157 permisos × 3 grupos de stock).
8. Si hay módulos autorizados: `bin/activate_tenant_modules.php`.
9. `bin/migrate_core_and_modules.php` (con fallback a
   `bin/migrate_modules.php`) — migra el core **y los 82 módulos
   instalados** que tengan migración pendiente.
10. `bin/sync_module_registry.php` (rutas públicas).
11. Registro en el Store central (`register_crm_in_store`, llamada HTTP).
12. Verificación de `CRM_INSTALLED` en runtime.
13. `publish_tenant_edge()` (línea 77): alta de registro A en Cloudflare
    (`cloudflare_upsert_a_record`) + alta de proxy host y certificado en
    NPMplus (`npmplus_publish_proxy`, con reintento de token y polling del
    propio NPMplus para el certificado Let's Encrypt).
14. Correo opcional de bienvenida por SMTP.

Nada de esto está grabado en la imagen. La imagen (`CRM_IMAGE:
sergewinters/nexgestion:latest`) es **una sola, compartida por todos los
tenants**; la identidad completa de un tenant vive en `.env.crm` y se lee en
cada arranque (`config.php`/`app_env()`). Un tenant que cambia de dominio,
credenciales o nombre de BD sólo necesita que se le reescriba `.env.crm` y se
reinicie — no una imagen nueva.

Confirmación de que "cambiar la identidad de un tenant ya desplegado" es un
patrón que **ya existe**: `restore_tenant()`
(`docker/ops/services/crm.py:895`) reconstruye un tenant desde un backup
`.tar.gz` en un slug de destino distinto al de origen — copia directorios,
reescribe `.env.crm` completo (nombre de contenedor, slug, dominio, BD, todo),
recrea la base de datos y la puebla desde un volcado SQL. Es la restauración
de un backup, no un pool en caliente, pero es la prueba de que "un contenedor
ya provisionado cambia de identidad sin reconstruirse" es una operación que el
propio proyecto ya hace, sólo que hoy parte de un `.tar.gz` frío, no de un
contenedor vivo.

## Qué es lento hoy, y por qué

| Paso | Coste | Se puede pre-pagar en el pool |
| --- | --- | --- |
| `docker compose pull app` (×2) | red + registro; segundos a decenas de segundos si la imagen ya está en el host | **Sí, del todo** — el pool ya la tiene descargada |
| Arranque + espera de salud (×2, por el VAPID) | hasta 90 s de timeout cada vez, normalmente unos segundos reales | **Sí** — VAPID se genera una vez al llenar el slot |
| `sincronizar()` (521 sentencias) | segundos | **Sí** — ya corrido cuando el slot se llena |
| Migraciones core + 82 módulos | crece con el catálogo de módulos; hoy no medido en este repo, pero es proporcional al número de migraciones pendientes, no al número de tenants | **Sí** — el slot vive con el esquema al día |
| DNS Cloudflare + proxy/cert NPMplus | red + emisión de certificado Let's Encrypt, variable, a veces limitada por rate-limit de Let's Encrypt | **Parcial** — ver más abajo, es el único paso que de verdad depende del dominio final |
| Alta de admin + credenciales | trivial | No aplica — es justo lo que se asigna al reclamar |

El DNS/certificado es el único paso que **no se puede pre-pagar sin saber ya
el dominio final**. Por eso el alcance de este plan se limita, para la vía
rápida, a los tenants cuyo dominio es `<slug>.nexgestion.es` (la zona que el
control plane ya posee por completo vía API de Cloudflare —
`TENANT_DOMAIN_SUFFIX` en `docker/control_plane/app.py:1185`, hoy
`nexgestion.es`). Un dominio propio de partner (campo libre en
`admin_create_tenant()`, `app.py:10720`) sigue el camino lento de hoy: no hay
forma de emitir un certificado ni apuntar un DNS que el control plane no
controla antes de que el cliente lo pida.

## Decisiones de diseño

### 1. Identidad de recurso vs. identidad de cliente — la decisión central

**Lo personal de un tenant son dos cosas: la autenticación de su cliente y su
dominio.** Todo lo demás —nombre de contenedor, nombre de base de datos,
prefijo de Redis, nombre del directorio— es fontanería que nadie necesita leer
y que, por tanto, no tiene por qué derivarse del slug del cliente ni crearse
en el momento del alta.

Esa separación **ya existe a medias en el código**, y es la mejor prueba de
que el diseño es el correcto:

- `update_tenant_domain_settings()`
  (`docker/control_plane/orchestrator.py:820`) ya cambia el dominio de un
  tenant **vivo**: reescribe `TENANT_DOMAIN`, `APP_URL`,
  `SESSION_COOKIE_DOMAIN` y `APP_TRUSTED_ORIGINS` en `.env.crm` y hace
  `compose up -d --force-recreate app`. No toca el directorio, ni el nombre
  del contenedor, ni la base de datos, ni Redis. El dominio ya es un dato
  mutable y barato.
- `bin/provision_tenant.php:224-232` ya sabe reescribir el usuario admin si
  el email existe. La autenticación ya es un dato mutable y barato.
- `_probe_tenant_status()` (`orchestrator.py:857`) devuelve
  `{"slug": entry.name}`: **el nombre del directorio ya ES el identificador
  de infraestructura**, sin más. Y como el dominio se puede cambiar sin
  renombrar el directorio, hoy ya puede existir —y de hecho existe en cuanto
  alguien use esa función— un tenant cuyo directorio se llama como el slug
  original y cuyo dominio es otro. El nombre del directorio ya está
  fosilizado y ya no describe al cliente.

Así que la decisión no es "¿desacoplamos?", es "terminamos de desacoplar lo
que ya está medio desacoplado". El diseño:

| Capa | Identificador | Vida |
| --- | --- | --- |
| Infraestructura: directorio, contenedor, base de datos, prefijo Redis, workspace de Labs, `crm_id` del Store | **clave aleatoria y permanente** (p. ej. `a7f3k9`) | se crea al llenar el slot, **no se renombra jamás** |
| Negocio: slug visible, dominio, credenciales, marca, módulos | `tenants.slug` / `tenants.domain` en la base del control plane | mutable en cualquier momento, sin cirugía de infraestructura |
| Mapa entre ambas | columna `resource_key` en `tenants` | el panel web es el único sitio donde se ve qué clave lleva cada cliente |

**Por qué esto además es casi gratis de implementar.** Los ~20 sitios que hoy
resuelven `stack_root / "tenants" / slug` (`orchestrator.py` sobre todo, más
`app.py` y `ops/services/crm.py`) **no hay que tocarlos**: basta con que el
control plane lea `tenants.resource_key` en vez de `tenants.slug` antes de
llamar al orquestador o a `ops.py`. Para toda la capa de `ops.py` el nombre
del directorio sigue siendo "el identificador del tenant", exactamente como
hoy; sólo cambia qué cadena se le pasa. La indirección vive en un único
punto: la frontera control plane → infraestructura.

**Lo que se gana de propina.** Con la clave de recurso desacoplada, cambiar
el dominio o la marca de un cliente deja de tener coste de infraestructura
para siempre — no sólo en el alta. Hoy, renombrar de verdad un tenant
implicaría mover directorio, renombrar contenedor y renombrar base de datos
(y MariaDB no tiene `RENAME DATABASE`). Con este diseño no implica nada:
`update_tenant_domain_settings()` ya lo hace.

**Sobre la ergonomía del CLI: la objeción es más débil de lo que parece.**
El nombre legible en disco importaba porque el alta se hacía a mano por
velocidad. Si el panel siempre tiene un tenant listo, la creación manual deja
de existir como vía, y con ella el motivo por el que hacía falta reconocer un
tenant de un vistazo en `docker ps`.

Conviene separar dos cosas que se confunden:

- **`ops.py` como mecanismo**: no desaparece ni pierde importancia. El
  control plane ya lo invoca por debajo para todo (`_run_ops_command()`,
  `orchestrator.py:47`) y lo seguirá haciendo. Los subcomandos nuevos
  (`pool-fill`, `pool-claim`) son piezas de ese mecanismo, no interfaz.
- **`ops.py` como interfaz humana**: eso es lo que el pool vacía. De los diez
  subcomandos de `crm`, sólo uno es creación (`deploy`). De los otros nueve,
  cuatro ya los llama el control plane sin humano de por medio
  (`grant-modules`, `replace-modules`, `sync-partner-delegate`,
  `publish-edge` masivo) y dos operan sobre todos los tenants a la vez
  (`update`, `publish-edge --all`), donde el nombre individual da igual.

Queda un residuo real: `backup`, `restore` y `publish-edge` de un tenant
concreto, que es lo que se teclea en una incidencia, posiblemente con el
panel caído. Ahí sí hace falta saber qué clave es de quién.

**Mitigación, mejor que la que había propuesto: etiquetas de Docker.**
Añadir a `docker/tenant/docker-compose.yml`:

```yaml
    labels:
      com.nexgestion.tenant.slug: "${TENANT_SLUG}"
      com.nexgestion.tenant.domain: "${TENANT_DOMAIN}"
```

Con eso, `docker ps --format '{{.Names}}\t{{.Label "com.nexgestion.tenant.domain"}}'`
sigue siendo legible aunque el contenedor se llame `a7f3k9`, y la etiqueta se
actualiza sola al reclamar porque el reclamo ya recrea el contenedor. Cuesta
dos líneas, no acopla nada y funciona con el panel caído. Descartada la idea
de una clave semi-legible tipo `iberlux-a7f3k9`: reintroduce el acoplamiento
que este cambio elimina, y se fosiliza igual en cuanto el cliente cambie de
nombre.

**La consecuencia que sí hay que asumir.** Si el panel pasa a ser la
superficie de operación, el panel pasa a ser infraestructura crítica: que
esté caído deja de ser una molestia y pasa a ser un incidente. Las etiquetas
de arriba son justo el seguro para ese caso, pero conviene decidirlo a
conciencia, no descubrirlo el día que haga falta.

### 2. Terminología — evitar una colisión de nombres que ya existe

`docker/control_plane/orchestrator.py:1296` ya usa `activity_level = "warm"`
para clasificar tenants **inactivos 14-45 días** (candidatos a revisión por
retención de facturación). Llamar "warm tenant" al pool nuevo colisiona en
código, en logs y en la cabeza de quien lo opere. Propongo **"pool"** o
**"spare"** para el slot en espera (`tenant_pool_slots`, `pool_status`,
`spare_tenant`), reservando "warm"/"cold"/"active" exclusivamente para el
significado de actividad de uso que ya tienen hoy.

### 3. Alcance: sólo la zona propia, no dominios de partner

Un pool sólo puede pre-pagar DNS+certificado de dominios que el control plane
posee. Eso es exactamente `*.nexgestion.es`. Propongo:

- **Vía rápida (pool):** alta con dominio `<slug>.nexgestion.es` — el
  autoservicio público, el alta directa del admin sin dominio propio, y el
  alta de partner cuando no pide dominio blanco. Esto cubre, a juzgar por el
  código de `admin_create_tenant()`, la mayoría de las altas: el dominio
  propio es la excepción explícita (campo que hay que rellenar a mano; si se
  deja vacío, cae solo en `{slug}.{TENANT_DOMAIN_SUFFIX}`).
- **Vía lenta (la de hoy, intacta):** cualquier alta con dominio propio de
  partner. Sigue pasando por `deploy_tenant()` completo, porque no hay nada
  que pre-pagar sin conocer ya el dominio.

Esto significa que **el pool no sustituye `deploy_tenant()`**: convive con
él. `queue_tenant_provision_job()` sigue existiendo tal cual para los casos
que el pool no cubre.

### 4. Cómo se llena el pool (reposición)

Cada vez que se reclama un slot, se encola en background el llenado del
siguiente — mismo mecanismo de `background_jobs` que ya existe, con un
`job_type` nuevo (`tenant_pool_fill`) que ejecuta una versión recortada de
`deploy_tenant()`: sin dominio real (usa un placeholder interno, p. ej.
`a7f3k9.internal` o directamente sin `APP_URL` público hasta reclamar —
hay que decidir si el slot debe ser accesible por HTTP durante la espera;
ver "Preguntas abiertas"), sin correo, sin `publish_tenant_edge()`, sin
`register_crm_in_store()` (eso se hace al reclamar, con el slug real). El
resto —pull, arranque, VAPID, `provision_tenant.php`, migraciones, sync de
registro— se ejecuta igual que hoy, contra la identidad opaca del slot.

Esto reutiliza `deploy_tenant()` con un flag (`pool_mode: bool`) en vez de
duplicar la función: mismo código, mismos puntos de fallo ya conocidos y ya
manejados (reintentos, `reset_existing`, etc.), menos pasos cuando
`pool_mode=True`.

### 5. Base de datos de control: qué hay que añadir

`docker/control_plane/migrations/mysql/` tiene 38 migraciones ya aplicadas;
esto sería la `0039`. Tabla nueva, `tenant_pool_slots`:

```sql
CREATE TABLE tenant_pool_slots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    resource_key VARCHAR(64) NOT NULL,      -- 'a7f3k9': nombre de contenedor/BD/redis para siempre
    status VARCHAR(20) NOT NULL DEFAULT 'filling', -- filling | ready | claimed | failed | retiring
    crm_image VARCHAR(255) NOT NULL,        -- imagen con la que se llenó, para detectar slots obsoletos
    filled_at DATETIME NULL,
    claimed_at DATETIME NULL,
    claimed_tenant_id BIGINT UNSIGNED NULL, -- FK a tenants.id una vez reclamado
    fill_job_id BIGINT UNSIGNED NULL,       -- FK a background_jobs
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_pool_resource_key (resource_key),
    KEY idx_pool_status (status)
);
```

Y una columna en `tenants`, que es **el mapa que el panel web enseña**:

```sql
ALTER TABLE tenants ADD COLUMN IF NOT EXISTS resource_key VARCHAR(64) NULL;
-- NULL = tenant antiguo, cuya clave de recurso es su propio slug (el
-- directorio que ya tiene en disco). Nada que migrar: la resolución es
-- `COALESCE(resource_key, slug)`.
```

Esa `COALESCE` es lo que hace que el cambio sea retrocompatible sin tocar un
solo tenant existente: los de hoy siguen resolviendo a su directorio actual,
y sólo los nacidos del pool llevan clave aleatoria. El panel web muestra
slug, dominio y —para soporte— la clave de recurso; es el único sitio donde
hace falta ver la correspondencia.

`tenant_requests` no cambia de forma. Un tenant reclamado desde el pool acaba
insertado en `tenants` igual que uno desplegado desde cero; sólo cambia el
job que lo llenó y que trae `resource_key` relleno.

### 6. Facturación y aprobación: el pool no cambia cuándo se cobra

El pool cambia **cuándo se construye el contenedor**, no cuándo se aprueba
el alta ni cuándo empieza a facturar. `queue_tenant_provision_job()`
(`app.py:2988`) ya separa "solicitud aceptada" de "aprovisionado"; con el
pool, "aprovisionado" pasa a ser casi instantáneo, pero la lógica de
`billing_status`, `next_payment_due_at` y `approval_status` que hoy vive en
`tenant_requests`/`tenants` no se toca. Un alta que hoy requiere aprobación
manual antes de desplegar seguirá requiriéndola antes de *reclamar* un slot;
sólo que reclamar es rápido, no que se salte el permiso.

### 7. Migraciones e imagen mientras el slot espera

Un slot en el pool puede llevar horas o días sin reclamarse mientras el
código del core o de un módulo avanza. Dos opciones, no excluyentes:

- El barrido de mantenimiento existente (`global_update`, que ya recorre
  `tenant_dirs()`) trata los slots del pool como un tenant más: los
  actualiza igual que a cualquier otro. Cambio mínimo: que `global_update`
  reconozca los slots (viven en `tenants/`, tienen `.env.crm`, no se
  distinguen del resto salvo por la fila en `tenant_pool_slots`).
- Al reclamar, si `crm_image` del slot no coincide con la imagen vigente,
  se puede optar por: (a) reclamar igual y dejar que el próximo
  `global_update` lo ponga al día como a cualquier tenant, o (b) rechazar el
  slot como candidato a reclamo y usar el siguiente de la cola mientras éste
  se actualiza. Recomiendo (a): es exactamente lo que ya pasa con un tenant
  desplegado ayer frente a uno desplegado hoy, y no bloquea el onboarding
  por una actualización de imagen en curso.

### 8. Seguridad: qué credenciales lleva un slot antes de reclamarse

El slot se llena con un admin y contraseña **de servicio**, aleatorios,
nunca comunicados a nadie fuera del control plane
(`bin/provision_tenant.php` ya soporta re-escribir el usuario admin
existente — el mismo camino que usa `restore_tenant()` hoy: busca por email,
si existe lo actualiza). Al reclamar, se reescribe `ADMIN_EMAIL`,
`ADMIN_NAME` y se regenera el hash de contraseña con la que el cliente
elige — usando exactamente `bin/provision_tenant.php`, que ya soporta ese
camino de "actualizar si el email ya existe" tal como está escrito hoy
(`bin/provision_tenant.php:224-232`). `APP_CRYPTO_KEY` se genera una vez, al
llenar el slot, y **no se rota al reclamar** — no hay razón para rotarla
porque no hay datos cifrados en un tenant vacío, y rotarla sin necesidad
añade riesgo sin beneficio.

## Qué NO cambia

- La imagen del CRM. Sigue siendo una sola, compartida.
- `docker/tenant/docker-compose.yml`. Sólo se le añaden dos etiquetas
  (`com.nexgestion.tenant.slug` y `.domain`) para que `docker ps` siga
  siendo legible con nombres aleatorios. Ningún cambio de servicio,
  volumen, red ni healthcheck.
- Los comandos de `ops.py` que operan sobre un tenant ya existente
  (`backup`, `restore`, `grant-modules`, `republish-edge`, `verify`, …): su
  código no cambia. Siguen recibiendo un identificador y resolviendo
  `tenants/<identificador>/`; lo único distinto es que para un tenant nacido
  del pool ese identificador es la clave aleatoria, y quien la resuelve es el
  control plane antes de llamarlos.
- Los tenants que ya existen. Sin `resource_key`, resuelven por
  `COALESCE(resource_key, slug)` a su directorio de siempre. No hay migración
  de datos, ni renombrado, ni ventana de parada.
- El camino de alta con dominio propio de partner: sigue siendo
  `deploy_tenant()` completo, sin pool.
- La facturación, aprobación y el modelo de datos de `tenant_requests`.

## Fases propuestas

### Fase 1 — `deploy_tenant()` admite modo pool, sin exponerlo aún

- Parámetro `pool_mode: bool` en `deploy_tenant()`
  (`docker/ops/services/crm.py:1159`): con `pool_mode=True`, usa
  `resource_key` en vez de `slug` para contenedor/BD/prefijo Redis, omite
  `publish_tenant_edge()`, `register_crm_in_store()` y el correo.
- Subcomando nuevo en `ops.py`: `crm pool-fill --resource-key a7f3k9`.
- Etiquetas `com.nexgestion.tenant.slug`/`.domain` en la plantilla de
  compose, para que un contenedor de nombre aleatorio siga siendo
  identificable desde `docker ps` sin depender del panel.
- Verificación: un slot llenado a mano con este comando arranca, migra,
  responde en `/login.php` con el admin de servicio, y no aparece en
  Cloudflare/NPMplus ni en el Store.

### Fase 2 — tabla de control y reclamo manual por CLI

- Migración `0039_tenant_pool_slots.sql`.
- Subcomando `ops.py crm pool-claim --resource-key a7f3k9 --tenant-slug
  <slug> --domain <slug>.nexgestion.es --admin-email … --admin-password …
  --modules-allowed …`: renombra el directorio, reescribe `.env.crm`,
  reinicia el contenedor, corre `provision_tenant.php` (rehace el admin),
  corre `activate_tenant_modules.php` si hace falta, y por fin
  `publish_tenant_edge()` + `register_crm_in_store()`.
- Verificación: reclamar un slot de prueba produce un tenant indistinguible
  de uno desplegado por la vía de hoy, medido con los mismos criterios que
  ya usa `run_verify()` (`docker/ops/services/crm.py`, comando `crm verify`).

### Fase 3 — la frontera: el control plane resuelve la clave de recurso

- `ALTER TABLE tenants ADD resource_key`.
- Un único helper en el control plane, `resource_key_for(tenant) ->
  COALESCE(resource_key, slug)`, y sustituir por él las lecturas de `slug`
  que hoy alimentan a `orchestrator.py` y a `ops.py` (las ~20 construcciones
  de `stack_root / "tenants" / slug` **no se tocan**: reciben la cadena
  correcta desde arriba).
- Verificación: un tenant antiguo (sin `resource_key`) y uno nacido del pool
  (con clave aleatoria) responden idénticamente a backup, grant-modules,
  republish-edge y verify.

### Fase 4 — integración con el alta

- `job_type` nuevo `tenant_pool_fill`, encolado automáticamente cada vez que
  el pool baja de un tamaño mínimo configurable (variable de entorno,
  ver Preguntas abiertas).
- `queue_tenant_provision_job()` gana una vía alternativa: si hay un slot
  `ready` y el dominio pedido es `*.nexgestion.es`, encola
  `tenant_pool_claim` (rápido) en vez de `tenant_provision` (lento). Si no
  hay slot disponible, cae automáticamente al camino de hoy — nunca bloquea
  un alta por falta de inventario en el pool.
- Panel de operación: listado de `tenant_pool_slots` con su estado, visible
  donde hoy se ve la cola de `background_jobs`.

### Fase 5 — barrido de mantenimiento y retirada de slots

- `global_update`/`doctor` reconocen los slots del pool (filtro por la tabla
  de control, no por convención de nombre en disco).
- Política de expiración: un slot `ready` con demasiado tiempo sin
  reclamarse se destruye y se repone (evita acumular slots con esquema
  desfasado indefinidamente); umbral configurable.

## Riesgos

- **Un slot que falla a mitad de llenado** deja un contenedor y una base de
  datos huérfanos. Mitigación: mismo patrón que `reset_existing` ya usa hoy
  en `deploy_tenant()` — `destroy_existing_tenant()` limpia por completo
  antes de reintentar; se aplica igual a un slot fallido.
- **Fuga de estado entre el admin de servicio del slot y el admin real del
  cliente** si el reclamo no reescribe algo. Mitigación: el reclamo pasa
  por `bin/provision_tenant.php` igual que un alta normal, no por un ajuste
  manual de fila en base de datos — es el mismo código que hoy crea el
  primer admin, no uno nuevo.
- **Slots acumulando desfase de esquema** si nadie los reclama en semanas.
  Cubierto en la Fase 5.
- **Dimensionamiento**: cuántos slots mantener en pool es una decisión de
  capacidad del host (RAM/CPU/conexiones a MariaDB por tenant vacío
  adicional), no algo que se pueda derivar del código. Ver preguntas
  abiertas.
- **Un slot ocupa puerto y contenedor sin facturar.** Un pool de N slots son
  N contenedores PHP-FPM ociosos. La plantilla ya los deja baratos
  (`PHP_FPM_PM_CONTROL: ondemand` y `PHP_FPM_PM_PROCESS_IDLE_TIMEOUT: 10s` en
  `docker/tenant/docker-compose.yml`), así que un slot en espera debería
  consumir poco más que su propia memoria base — pero no está medido en este
  repo y conviene medirlo antes de fijar el tamaño del pool.
- **Perder el mapa clave↔cliente** deja tenants vivos que nadie sabe de quién
  son. El mapa vive en una sola columna de la base del control plane, así que
  entra en el mismo respaldo que el resto de esa base; conviene verificar que
  ese respaldo existe y se restaura, porque con nombres legibles en disco hoy
  el mapa era implícito y ahora deja de serlo. Mitigación barata y
  recomendada: escribir también `TENANT_SLUG` y `TENANT_DOMAIN` en el
  `.env.crm` del tenant (ya se hace hoy), de modo que el mapa sea
  reconstruible escaneando el disco aunque se pierda la base del control
  plane; y las etiquetas de Docker de la sección 1, que lo hacen
  reconstruible incluso sin leer ficheros, con un solo `docker ps`.

## Preguntas abiertas: con qué valor quedaron

Ninguna bloqueaba la implementación, así que todas son perillas de entorno con
un valor por defecto conservador. Cambiar cualquiera es editar el `.env` del
control plane y reiniciar; ninguna exige tocar código.

| Pregunta | Valor puesto | Por qué ése |
| --- | --- | --- |
| Tamaño del pool | `CP_TENANT_POOL_TARGET_SIZE=2` | Con 2, reclamar uno deja otro disponible mientras se repone el relevo: el mínimo para que dos altas seguidas no esperen. |
| ¿El slot responde por HTTP antes de reclamarse? | No | No se publica DNS ni certificado hasta el reclamo. Menos superficie y no se gasta cuota de Let's Encrypt en dominios que nadie usará. |
| ¿Aplica al alta de partner? | Sí, si el dominio es de la zona propia | Es el mismo camino de código. Sólo el dominio blanco de partner queda fuera, y por una razón física, no de negocio. |
| Caducidad de un slot sin reclamar | `CP_TENANT_POOL_MAX_AGE_DAYS=14` | Con `0` no caducan solos, que es una forma válida de decir "ya los retiro yo". |
| ¿Qué pasa si cambia la imagen con slots llenos? | Se reclaman igual | Es lo mismo que le pasa a un tenant desplegado ayer frente a uno de hoy; el barrido de actualización los alcanza. Bloquear el alta por una actualización en curso sería peor. |
| ¿Módulos preactivados en el slot? | Ninguno (`CP_TENANT_POOL_PRELOADED_MODULES=`) | Sólo compensa si casi todas las altas comparten el mismo paquete. Si no, cada cliente recibe los suyos al reclamar, que ya dispara sus migraciones. |

## Enunciado original de esas preguntas

1. **Tamaño del pool.** ¿Cuántos slots en espera en todo momento? ¿Fijo, o
   basado en velocidad media de altas de los últimos N días?
2. **¿El slot en espera debe responder por HTTP antes de reclamarse?** Si
   no necesita dominio público hasta el reclamo, se puede mantener sin
   `publish_tenant_edge()` durante toda la espera (más simple, menos
   superficie), a costa de no poder "previsualizar" un slot en caliente
   desde fuera del host.
3. **¿El pool aplica también al alta desde partner (no sólo admin/público),
   incluida la comisión y el `official_contact` que hoy se escriben en el
   momento del deploy?** Técnicamente no hay obstáculo — el reclamo
   reescribe esos campos igual que el resto — pero es una decisión de qué
   flujos de negocio se benefician primero.
4. **Umbral de expiración de un slot no reclamado** antes de destruirlo y
   reponerlo (Fase 5).
5. **¿Se detiene el pool automáticamente si la imagen vigente cambia**, hasta
   que se repongan slots con la imagen nueva, o se reclama igual y se
   confía en el barrido de mantenimiento (recomendado en la sección 7)?
