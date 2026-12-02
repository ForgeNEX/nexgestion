# Entorno local con Docker

## Objetivo
Levantar el CRM en cualquier PC con:
- PHP 8.3 (Apache)
- MariaDB
- Redis

## 1) Preparar `.env`
Desde la raiz del proyecto:

```bash
cp .env.docker.example .env
```

En Windows PowerShell:

```powershell
Copy-Item .env.docker.example .env
```

## 2) Levantar contenedores

```bash
docker compose up -d --build
```

App: `http://localhost:8080`

## 3) Instalar CRM
Abrir en navegador:

`http://localhost:8080/install.php`

El instalador ya usara por defecto:
- Host DB: `db`
- Puerto DB: `3306`
- DB: `nexgestion`
- Usuario: `crm_user`
- Password: `crm_pass`

## 4) Comandos utiles

Parar:

```bash
docker compose down
```

Parar y borrar volumen de DB (reset completo):

```bash
docker compose down -v
```

Ver logs:

```bash
docker compose logs -f app
docker compose logs -f db
```
