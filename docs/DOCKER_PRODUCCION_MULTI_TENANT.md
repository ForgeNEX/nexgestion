# Docker Producción Multi-tenant (NPMplus remoto)

Este esquema separa:
- **Infra fija por servidor**: MariaDB + Redis compartidos.
- **Stack por cliente**: 1 contenedor CRM por tenant (imagen `sergewinters/nexgestion:latest`).

## 1) Levantar infra fija (una vez por servidor)

```bash
cd docker/production/infra
cp .env.example .env
# editar passwords/puertos
docker compose up -d
```

Red creada: `nexgestion_shared`

## 2) Crear tenant (repetible por cliente)

Ejemplo en servidor destino:

```bash
mkdir -p /srv/nexgestion/tenants/acme
cd /srv/nexgestion/tenants/acme
```

Copiar plantillas desde repo:
- `docker/production/tenant/docker-compose.yml`
- `docker/production/tenant/.env.crm.example` como `.env.crm`

Crear persistencia:

```bash
mkdir -p data/uploads data/storage
```

Configurar `.env.crm`:
- `TENANT_CONTAINER_NAME=nexgestion_tenant_acme`
- `TENANT_PORT=8180`
- `DB_NAME=crm_acme`
- `DB_USER=crm_acme`
- `DB_PASS=<password_fuerte>`
- `APP_CRYPTO_KEY=<secret_fuerte>`
- `REDIS_PREFIX=crm:acme:`
- `SESSION_COOKIE_NAME=nexgestion_acme_sid`

## 3) Crear DB/usuario del tenant (MariaDB compartido)

```sql
CREATE DATABASE crm_acme CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'crm_acme'@'%' IDENTIFIED BY '<password_fuerte>';
GRANT ALL PRIVILEGES ON crm_acme.* TO 'crm_acme'@'%';
FLUSH PRIVILEGES;
```

## 4) Levantar tenant

```bash
docker compose up -d
```

Queda expuesto en `0.0.0.0:8180` (según `TENANT_PORT`).

## 5) NPMplus remoto

En NPMplus (otro servidor), crear proxy:
- dominio: `acme.tu-dominio.com`
- destino: `IP_SERVIDOR_CLIENTE:8180`

## 6) Seguridad recomendada

- Mantener puertos tenant cerrados a internet general.
- Permitir solo IP de NPMplus en firewall hacia puertos tenant.
- Mantener `mariadb` y `redis` publicados solo en `127.0.0.1` (ya viene así en `infra`).

## 7) Update de todos los tenants

Por tenant:

```bash
docker compose pull
docker compose up -d
```

Recomendado para rollback: usar también tags inmutables además de `latest`.
