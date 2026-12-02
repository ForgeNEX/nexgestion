# 02 — Arquitectura Técnica

## Stack tecnológico

| Capa | Tecnología | Versión |
|------|-----------|---------|
| Backend | PHP nativo (sin framework) | 8.3 |
| Frontend | HTML + Alpine.js + HTMX + Tailwind CSS | — |
| Base de datos principal | MariaDB | 10.11+ |
| Base de datos portable | SQLite | 3.x |
| Cache | Redis | 7.x |
| Tiempo real | SSE (Server-Sent Events) | — |
| Contenedor | Docker (PHP-FPM + Nginx) | — |
| Control de versiones | Git | — |
| IA agentica | API externa con scopes y acciones declarativas | v1 |

## Estructura de directorios

```
/
├── index.php              ← Entry point SPA
├── router.php             ← Router único del CRM
├── admin.php              ← Panel de administración
├── portal.php             ← Portal del cliente
├── config.php             ← Configuración global
├── db.php                 ← Capa de acceso a base de datos
├── helpers.php            ← Helpers globales
├── auth.php               ← Sistema de autenticación
├── api/                   ← API REST
│   ├── index.php          ← Entry point de la API
│   ├── openapi.json       ← Contrato OpenAPI
│   └── docs.php           ← Documentación interactiva
├── actions/               ← Handlers de acciones POST (32 carpetas)
├── src/                   ← Lógica de negocio core (46 carpetas)
├── modules/               ← Módulos instalables (53 módulos)
├── views/                 ← Vistas principales + partials
│   └── partials/          ← Componentes reutilizables
├── themes/                ← Temas visuales instalables (nexo-foundation)
├── mounts/                ← Puntos de extensión UI inyectables
├── public/                ← Superficies públicas (formularios, etc.)
├── assets/                ← CSS, JS, imágenes
│   └── js/
│       ├── core-pines.js  ← Primitivas UI (context menus, slideovers, tooltips)
│       ├── core-select.js ← Sistema de selects enriquecidos
│       ├── core-list.js   ← Framework de listados
│       └── core-icons.js  ← Iconos Lucide
├── db/
│   └── migrations/        ← Migraciones de esquema
│       ├── mysql/
│       └── sqlite/
├── tests/                 ← Tests automatizados
├── tools/                 ← Scripts de auditoría y utilidades
├── docker/                ← Infraestructura Docker
│   ├── infra/             ← Servicios compartidos (MariaDB + Redis)
│   ├── tenant/            ← Plantilla de tenant (1 CRM = 1 contenedor)
│   ├── control_plane/     ← Panel de gobierno de partners
│   ├── store/             ← Tienda de módulos
│   ├── deploy_crm.py      ← Script despliegue tenant
│   ├── deploy_control.py  ← Script despliegue control plane
│   ├── deploy_store.py    ← Script despliegue tienda
│   └── update_tenants.py  ← Actualización masiva de tenants
└── nexgestion/            ← Web corporativa + documentación
```

## Arquitectura multi-tenant

NexGestión usa un modelo de **aislamiento por contenedor**. Cada cliente tiene su propio contenedor Docker con PHP-FPM + Nginx, su propia base de datos (schema dedicado) y su propio filesystem.

```
Servidor
├── docker/infra/
│   ├── MariaDB (compartido — schemas separados por cliente)
│   └── Redis (compartido — keys prefijadas por tenant)
│
├── docker/tenants/
│   ├── cliente1/          ← Contenedor CRM propio
│   │   ├── docker-compose.yml
│   │   ├── .env.crm
│   │   └── volumen de datos propio
│   ├── cliente2/
│   │   └── ...
│   └── clienteN/
│
├── docker/control_plane/  ← Panel de gobierno del partner/admin
│   ├── app.py             ← Backend Python (Flask)
│   ├── db.py              ← Base de datos del panel
│   └── templates/         ← Interfaz de administración
│
└── docker/store/          ← Tienda de módulos
    └── app.py
```

### Ventajas del modelo

- **Aislamiento real**: un cliente no puede acceder a los datos de otro
- **Independencia de versiones**: un tenant puede actualizarse sin tocar a los demás
- **Backup individual**: cada cliente tiene sus propias copias de seguridad
- **Escalabilidad horizontal**: tenants distribuidos en múltiples servidores
- **Migración cero-downtime**: nuevo tenant en paralelo, switch DNS cuando esté listo

### Scripts de despliegue

| Script | Función |
|--------|---------|
| `deploy_crm.py` | Crear tenant nuevo desde cero: DB, contenedor, dominio, admin |
| `deploy_control.py` | Instalar/arrancar/migrar el panel de control |
| `deploy_store.py` | Desplegar tienda de módulos |
| `update_tenants.py` | Actualizar todos los tenants a nueva versión |
| `cleanup_demo_tenants.py` | Limpiar tenants demo caducados |
| `generate_partner_commissions.py` | Generar ledger de comisiones mensuales |

### Infraestructura de red

- **NPMplus**: proxy inverso con SSL automático (Let's Encrypt)
- **Cloudflare**: API para gestión de registros DNS (upsert automático de A records)
- **Subdominios**: cada tenant recibe un subdominio propio (o dominio personalizado)

## Seguridad

### Autenticación y sesión

- Sesiones staff y cliente **separadas** (no comparten namespace)
- API Key con scopes granulares (60 req/min por defecto)
- Rate limiting configurable por tenant
- Soporte 2FA/TOTP para staff

### Superficies públicas

- Formularios por token único
- Webhooks con firma HMAC-SHA256
- Protección antibot: Turnstile + honeypots
- Mismos-origen forzado en mutaciones internas

### Módulos externos

- Guards obligatorios en cada acción
- Validación de método HTTP, CSRF, autenticación y permisos
- Webhooks y endpoints públicos con contrato de seguridad propio
- Auditoría de superficies públicas con scripts dedicados

## Principios de diseño

1. **Reutilizar → Componer → Extraer → Crear** (en ese orden)
2. Las capacidades transversales van al core, no se duplican en módulos
3. Un dato, un dueño: cada hecho técnico se documenta una sola vez
4. Sin dependencia de frameworks PHP externos
5. Frontend server-driven con HTMX, no SPA
