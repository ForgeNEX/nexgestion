# Arquitectura y Convenciones

Esta guía describe cómo está organizado el stack y qué convenciones deben respetarse al ampliarlo.

## Objetivo del refactor

La superficie soportada es:

```bash
python ops.py ...
```

No deben añadirse nuevos entrypoints paralelos salvo una necesidad técnica fuerte.

## Estructura del árbol

```text
docker/
├─ ops.py
├─ ops/
├─ infra/
├─ control_plane/
├─ labs/
├─ store/
├─ module_store/
├─ tenant/
├─ tenants/
├─ backups/
└─ .env.tools
```

## Responsabilidad por carpeta

- `ops.py`: entrypoint único.
- `ops/commands/`: definición CLI.
- `ops/services/`: lógica operativa real.
- `infra/`: solo servicios base compartidos.
- `control_plane/`: panel y bootstrap.
- `labs/`: Module Labs.
- `store/`: despliegue del Module Store.
- `module_store/`: aplicación real de la tienda y seeder.
- `tenant/`: plantilla maestra de tenants.
- `tenants/`: instancias CRM desplegadas.
- `backups/`: backups.

## Separación de responsabilidades

### Infra común

`infra/` solo debe contener:

- MariaDB
- Redis
- NPMplus

No debe contener `store`, `labs`, `control` ni tenants CRM.

### Servicios singleton

- `control`
- `labs`
- `store`

Cada uno tiene carpeta propia, `.env` propio y `docker-compose.yml` propio.

### Tenants CRM

Cada tenant tiene:

- carpeta propia en `tenants/<slug>/`
- `.env.crm`
- `docker-compose.yml`

La imagen raíz `Dockerfile` usa PHP 8.4 y declara `ext-openssl` y `ext-sodium` como requisitos de build: OpenSSL respalda la firma VERI*FACTU y Sodium la atestación Ed25519 de paquetes de módulos. El healthcheck de cada tenant verifica ambas extensiones antes del ping HTTP: una imagen sin capacidad criptográfica completa no puede quedar saludable ni pasar una actualización de tenant.
- `data/`
- `modules_custom/`
- `secrets/`, montado de solo lectura en `/run/secrets`; los secretos compartidos del template se copian durante el alta o restauración del tenant y nunca entran en Git ni en la imagen.
- DB propia
- puerto propio

## Modelo de configuración

### Capas generales

- `.env.tools`
- `infra/.env`
- `<servicio>/.env`

### Modelo de tenants

Orden de resolución actual:

1. `tenant/.env.crm`
2. `tenant/.env.override`
3. valores dinámicos generados por `ops/services/crm.py`

`tenant/.env.crm.example` es referencia saneada y fallback, no la base operativa principal.

### Qué va en cada capa tenant

`tenant/.env.crm`

- baseline compartido real
- Turnstile
- AI compartida
- SMTP por defecto
- secretos compartidos de Labs y Store
- defaults funcionales de nuevos tenants

`tenant/.env.override`

- correcciones y ajustes masivos
- cambios que deben aplicar tanto a nuevos tenants como a updates

No debe contener:

- slug
- dominio
- URL pública
- puerto específico
- DB específica
- secretos únicos por tenant

Valores dinámicos Python:

- `TENANT_SLUG`
- `TENANT_DOMAIN`
- `APP_URL`
- `TENANT_PORT`
- `TENANT_CONTAINER_NAME`
- `DB_NAME`
- `DB_USER`
- `DB_PASS`
- `APP_CRYPTO_KEY`
- `SESSION_COOKIE_NAME`
- VAPID por tenant

## Portabilidad del árbol

El árbol completo debe poder copiarse a otra ruta, por ejemplo `/opt/nexgestion`, sin cambiar el código.

`ops.py` resuelve el contexto desde su ubicación real.

## Global update

`python ops.py global update` refresca:

- infra
- control
- labs
- store

No actualiza tenants.

Los tenants se actualizan con:

```bash
python ops.py crm update ...
```

## Edge, DNS y reverse proxy

La publicación externa usa:

- Cloudflare
- NPMplus

Cada servicio publica sus propios dominios:

- `control`
- `labs`
- `store`
- cada tenant CRM

## Bridges CRM <-> Labs

Contrato operativo:

- el tenant expone `modules_custom`
- Labs crea/sincroniza bridges hacia esos módulos
- `crm verify` y `labs deploy` revisan esa relación
- la ruta física host del árbol de tenants y la ruta montada dentro del contenedor Labs se gobiernan por `.env`:
  - `LABS_TENANTS_HOST_PATH`
  - `LABS_TENANTS_MOUNT_PATH`

Archivos importantes:

- `labs/runtime.generated.json`
- `tenant/modules_custom/`
- directorio de bridges dentro de la data de Labs

## Convenciones para nuevos desarrollos

### Si se añade un comando

1. Definir flags en `ops/commands/<area>.py`.
2. Implementar lógica en `ops/services/...`.
3. Mantener la documentación actualizada en `docs/OPERATIONS.md`.
4. Si cambia el modelo del stack, documentarlo en `docs/ARCHITECTURE.md`.

### Si se añade un servicio singleton

Debe tener:

- carpeta propia
- `.env.example`
- `.env` real en producción
- `docker-compose.yml`
- comando `ops.py <area> ...`

No debe incrustarse dentro de `infra/` salvo que sea dependencia base compartida.

### Si se añade configuración tenant

- compartida base -> `tenant/.env.crm`
- compartida corregible -> `tenant/.env.override`
- única por tenant -> dinámica o local al tenant ya desplegado

## Limitaciones actuales

- `labs deploy --force-infra` y `store deploy --force-infra` existen en el parser pero no hacen nada hoy.
- El menú interactivo existe, pero la vía soportada para automatización es el CLI explícito.
