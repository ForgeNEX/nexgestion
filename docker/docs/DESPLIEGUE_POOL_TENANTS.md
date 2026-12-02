# Desplegar el pool de tenants en producción

Procedimiento para llevar a producción el pool de tenants en caliente
(`PROMPTS/planes/plan-pool-tenants-onboarding-instantaneo.md`).

## ⛔ Antes de nada: `docker/` NO se puede reemplazar entero

En este stack, `stack_root` **es** `docker/` (`docker/ops/context.py:42`,
`Path(__file__).parent.parent`). Eso significa que **todos los datos vivos
están dentro de `docker/`**:

| Ruta | Qué hay dentro | Si se borra |
| --- | --- | --- |
| `docker/tenants/<clave>/` | `.env.crm` de cada tenant, con su `APP_CRYPTO_KEY` y sus claves VAPID; `data/uploads`, `data/storage`, `modules_custom` | **Irrecuperable.** Sin `APP_CRYPTO_KEY` no se descifra lo que el tenant tuviera cifrado, aunque la base sobreviva |
| `docker/infra/mariadb_data/` | **La base de datos de todos los tenants** | Irrecuperable |
| `docker/infra/redis_data/` | Sesiones y caché | Se pierde la sesión de todo el mundo |
| `docker/infra/npmplus_data/` | Proxy y **certificados TLS** | Hay que reemitir todo; Let's Encrypt tiene límite semanal por dominio |
| `docker/backups/` | Los respaldos | Irrecuperable, y justo cuando más falta harían |
| `docker/control_plane/data/` | Datos del panel | Irrecuperable |
| `docker/labs/data/`, `docker/module_store/data/` | Workspaces y catálogo | Irrecuperable |

Un `rm -rf docker/ && cp -r docker/ ...` destruye el negocio entero. La lista
de carpetas de datos está también en `docker/ESTRUCTURA_PERSISTENCIA.txt`.

## ⛔ Y los `.env` de este repositorio son de DESARROLLO

`docker/control_plane/.env`, `docker/infra/.env`, `docker/labs/.env`,
`docker/store/.env` y `docker/.env.tools` existen aquí con valores de
desarrollo. **Copiarlos encima de los de producción rompe el stack**: se
perderían las credenciales reales de MariaDB, de SMTP, de Cloudflare, de
NPMplus y de Stripe.

De este despliegue, lo único que hay que tocar en la configuración de
producción son **seis claves nuevas**, y se **añaden**, no se reemplaza el
fichero. Están al final de la sección siguiente.

## 1. Respaldo previo (no opcional)

```bash
cd /opt/nexgestion/docker
python3 ops.py crm backup --tenant-slug <cada-uno>      # o el backup que ya uses
tar czf ~/pre-pool-$(date +%F).tar.gz control_plane/data infra/npmplus_data
mysqldump  # o el volcado de MariaDB que ya tengas programado
```

El pool nace apagado, así que el riesgo de este despliegue es bajo — pero es
la primera vez que se toca el orquestador, y un respaldo previo convierte
cualquier sorpresa en un `git checkout` en vez de un incidente.

## 2. Copiar sólo el código

Con `rsync` y exclusiones explícitas. **Nunca `cp -r` de la carpeta entera.**

```bash
rsync -av --delete \
  --exclude 'tenants/' \
  --exclude 'backups/' \
  --exclude 'infra/mariadb_data/' \
  --exclude 'infra/redis_data/' \
  --exclude 'infra/npmplus_data/' \
  --exclude 'control_plane/data/' \
  --exclude 'labs/data/' \
  --exclude 'store/data/' \
  --exclude 'module_store/data/' \
  --exclude '.env' \
  --exclude '.env.tools' \
  --exclude '.env.crm' \
  --exclude '__pycache__/' \
  --exclude '.pytest_cache/' \
  ./docker/  usuario@produccion:/opt/nexgestion/docker/
```

`--delete` con esas exclusiones es seguro y además limpia ficheros que ya no
existan. Sin las exclusiones, `--delete` es exactamente la orden de borrar
todos los datos.

Si prefieres no arriesgarte con `--delete`, quítalo: el despliegue funciona
igual, sólo deja restos de ficheros retirados.

### Las seis claves que hay que AÑADIR a `docker/control_plane/.env`

No sustituyas el fichero. Pega esto al final del que ya existe en producción:

```bash
# --- Pool de tenants en caliente -------------------------------------------
CP_TENANT_POOL_ENABLED=0
CP_TENANT_POOL_TARGET_SIZE=2
CP_TENANT_POOL_MAX_AGE_DAYS=14
CP_TENANT_POOL_PRELOADED_MODULES=
CP_TENANT_POOL_ONLY_OWN_ZONE=1
CP_TENANT_POOL_FAILURE_BRAKE=3
```

Con `CP_TENANT_POOL_ENABLED=0` el comportamiento es **idéntico al de hoy**.
Ningún otro `.env` cambia.

**Precedencia, que conviene conocer antes de depurar a ciegas.** El panel lee
su propio `.env` al arrancar (`app.py:176`, `load_env_file(ENV_FILE)`), además
de recibirlo por `EnvironmentFile` de systemd. El orden es:

1. Variable de entorno (systemd, o un `export` en tu shell) — **gana siempre**
2. `docker/control_plane/.env`
3. El valor por defecto del código, que para `ENABLED` es `0`

Dos consecuencias prácticas: un `export CP_TENANT_POOL_ENABLED=1` en una sesión
manda sobre el fichero y puede confundirte; y si la unidad de systemd estuviera
mal puesta, el panel seguiría leyendo bien su `.env`, así que la doble vía juega
a favor.

## 3. Migrar y reiniciar, en un solo comando

```bash
cd /opt/nexgestion/docker
python3 ops.py control refresh
```

`refresh` hace las cuatro cosas en el orden correcto
(`ops/services/control.py:65`): instala dependencias, **para** los dos
servicios, aplica las migraciones y los **vuelve a arrancar**. Es preferible a
lanzar `control migrate` y los `systemctl` a mano, porque migrar con el worker
vivo lo dejaría leyendo un esquema a medias.

La migración crea `tenant_pool_slots` y añade `tenants.resource_key` y
`tenants.pool_slot_id`. Es **aditiva**: sin `DROP`, sin `DELETE`, sin
`RENAME`, y `resource_key` nace `NULL` — los tenants actuales resuelven por
`COALESCE(resource_key, slug)` a su directorio de siempre.

El reinicio es obligatorio para cualquier cambio de `.env`: systemd lee
`EnvironmentFile` al arrancar, no en caliente.

Si prefieres hacerlo por pasos, los servicios se llaman **`nexgestion-server`**
y **`nexgestion-control-worker`** (`control_plane/bootstrap.py:18-19`):

```bash
systemctl stop  nexgestion-server nexgestion-control-worker
python3 ops.py control migrate
systemctl start nexgestion-server nexgestion-control-worker
```

**Punto de control:** el panel debe seguir funcionando exactamente igual, y
un alta normal debe seguir desplegando como siempre. Si algo falla aquí, el
problema no es el pool — está apagado.

## 4. Probar el pool a mano, todavía apagado

```bash
cd /opt/nexgestion/docker
python3 ops.py crm pool-fill
```

Debe terminar en `=== OK ===`, decir `SLOT DE RESERVA listo` e imprimir
`POOL_RESOURCE_KEY=nxs…`. Comprobaciones:

```bash
docker ps --format '{{.Names}}\t{{.Label "com.nexgestion.tenant.domain"}}'
docker exec nexgestion_tenant_nxs… php -r "require 'config.php'; echo CRM_INSTALLED ? 'ok' : 'NO';"
```

Y lo que **no** debe haber ocurrido: ni registro nuevo en Cloudflare, ni
proxy nuevo en NPMplus, ni alta en el Store. Un slot no publica nada.

## 5. Reclamarlo con un dominio de prueba

```bash
python3 ops.py crm pool-claim \
  --resource-key nxs… \
  --tenant-slug prueba-pool \
  --admin-email tu@correo --admin-password '<una contraseña larga>'
```

Ahora sí deben aparecer DNS, proxy y certificado, y `https://prueba-pool.nexgestion.es`
debe dejarte entrar con ese usuario.

**La comprobación que más importa** — que la operación destructiva no puede
tocar a un cliente:

```bash
python3 ops.py crm pool-retire --resource-key nxs…
```

Tiene que **fallar**, diciendo que está asignado a `prueba-pool`. Si
retirase, **para el despliegue y avísame**: significa que la guarda no
funciona en el servidor real aunque sí lo haga en las pruebas.

## 6. Medir si de verdad es instantáneo

```sql
SELECT job_type, target_slug, started_at, finished_at,
       TIMESTAMPDIFF(SECOND, started_at, finished_at) AS segundos
FROM background_jobs
WHERE job_type IN ('tenant_provision','tenant_pool_fill')
ORDER BY id DESC LIMIT 20;
```

Un alta servida por el pool aparece como `tenant_provision` pero dura
segundos; los `tenant_pool_fill` son los que se comen el tiempo, y ocurren
cuando no hay nadie esperando. Esa comparación es la respuesta.

Para referencia, el ensayo en seco del código dice que un reclamo sin módulos
son **dos pasos de Docker** (un `up -d --force-recreate` y un
`provision_tenant.php`) frente a los **diez** de un despliegue completo, que
incluyen dos descargas de imagen y las migraciones de core y módulos.

## 7. Encender el pool

```bash
# docker/control_plane/.env
CP_TENANT_POOL_ENABLED=1
systemctl restart nexgestion-control-worker
```

El barrido corre cada 600 s y rellena solo hasta `CP_TENANT_POOL_TARGET_SIZE`.
El primer relleno empieza casi de inmediato tras el reinicio.

```sql
SELECT resource_key, status, filled_at, claimed_at FROM tenant_pool_slots ORDER BY id DESC;
```

No hay pantalla en el panel para esto todavía; se consulta por SQL.

## Vuelta atrás

| Situación | Qué hacer |
| --- | --- |
| El pool se porta mal | `CP_TENANT_POOL_ENABLED=0` y `systemctl restart nexgestion-control-worker`. Las altas vuelven al despliegue completo al instante |
| Quedan slots sin usar | `python3 ops.py crm pool-retire --resource-key nxs…` uno a uno |
| Hay que revertir el código | `git checkout <commit anterior> -- docker/` y repetir el paso 3. La migración puede quedarse: es aditiva y nada la lee con el pool apagado |

## Lo que NO está verificado

Todo lo anterior se ha probado con Docker simulado, porque el entorno de
desarrollo no tiene Docker. Verificado de verdad está la lógica: 23 pruebas
en `docker/ops/tests/test_tenant_pool.py` y 21 en
`docker/control_plane/tests/test_tenant_pool_*.py`, con cada decisión de
fondo probada en rojo antes de darla por buena.

Lo que sólo dirá el servidor: que el contenedor arranque, que
`migrate_core_and_modules.php` exista en la imagen y que NPMplus emita el
certificado. Por eso los pasos 4 y 5 van a mano y con el pool apagado.
