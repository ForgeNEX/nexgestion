<div align="center">
  <img src="assets/logo.svg" alt="NEXGestión" width="84" height="84" />
  <h1>NEXGestión</h1>
  <p>
    <strong>Framework CRM &amp; ERP extensible Open Source</strong><br />
    Arquitectura modular en PHP 8, HTMX, Alpine.js y Theme V2 con API REST multisuperficie,
    automatizaciones, aplicación Flutter y servidor MCP nativo para desarrollo asistido por IA.
  </p>

  <p>
    <a href="LICENSE"><img src="https://img.shields.io/badge/Licencia-AGPL--3.0-blue.svg" alt="Licencia AGPL-3.0" /></a>
    <img src="https://img.shields.io/badge/PHP-%3E%3D8.1%20(8.4%20recomendado)-777BB4.svg" alt="PHP 8.1+" />
    <img src="https://img.shields.io/badge/Frontend-HTMX%20%2B%20Alpine%203%20%2B%20Tailwind%204-0f172a.svg" alt="HTMX + Alpine 3" />
    <img src="https://img.shields.io/badge/Base%20de%20datos-MySQL%20%2F%20MariaDB%20%7C%20SQLite-4479A1.svg" alt="MySQL | SQLite" />
    <img src="https://img.shields.io/badge/MCP-Developer%20Ready-10b981.svg" alt="MCP Developer Ready" />
    <a href="https://github.com/voktty/voktty/"><img src="https://img.shields.io/badge/Memoria-Voktty-6366f1.svg" alt="Memoria de proyecto con Voktty" /></a>
  </p>

  <p>
    <a href="https://nexgestion.es"><strong>nexgestion.es</strong></a> ·
    <a href="https://forgenex.com"><strong>forgenex.com</strong></a> ·
    <a href="https://github.com/forgenex/nexgestion"><strong>GitHub</strong></a> ·
    <a href="#instalación-rápida"><strong>Instalación</strong></a> ·
    <a href="#servidor-mcp-para-desarrollo-con-ia"><strong>MCP &amp; IA</strong></a>
  </p>
</div>

---

<div align="center">
  <img src="docs/screenshots/dashboard.png" alt="Panel principal de NEXGestión" width="100%" />
  <br />
  <sub><em>Panel principal de NEXGestión con barra lateral contextual, KPIs en tiempo real y shell SPA sobre HTMX + Theme V2.</em></sub>
</div>

---

## ¿Qué es NEXGestión?

**NEXGestión** es un **framework CRM/ERP extensible** desarrollado por **[ForgeNEX](https://forgenex.com)** ([nexgestion.es](https://nexgestion.es)). A diferencia de los CRMs monolíticos o cerrados, el núcleo (*core*) provee contratos compartidos, primitivas UI, seguridad por permisos granulares, colas de trabajos, migraciones duales **MySQL/SQLite** y puntos de montaje para que cualquier negocio o equipo pueda construir y desplegar verticales completas sin duplicar infraestructura.

### Galería de pantallas

<table>
  <tr>
    <td width="50%" align="center">
      <img src="docs/screenshots/clientes.png" alt="Gestión de Clientes" />
      <br /><sub><strong>Clientes 360 &amp; CoreList v2</strong> — filtros, búsqueda, etiquetas y acciones contextuales.</sub>
    </td>
    <td width="50%" align="center">
      <img src="docs/screenshots/tareas.png" alt="Gestión de Tareas" />
      <br /><sub><strong>Tareas operativas</strong> — vistas Lista, Kanban, Flujo y Calendario.</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" align="center">
      <img src="docs/screenshots/modulos.png" alt="Gestor de Módulos" />
      <br /><sub><strong>Ecosistema modular</strong> — activación en caliente, migraciones e instalación por ZIP.</sub>
    </td>
    <td width="50%" align="center">
      <img src="docs/screenshots/login.png" alt="Acceso al CRM" />
      <br /><sub><strong>Autenticación</strong> — acceso staff/portal, 2FA, QR y SSO OIDC opcional.</sub>
    </td>
  </tr>
</table>

---

## Capacidades principales

### 1. Núcleo CRM y productividad colaborativa
- **Clientes y Prospectos (Leads)**: ficha 360°, historial unificado de notas e interacciones, campos personalizados extensibles por core o módulos, conversión controlada y gestión RGPD.
- **Tareas, Calendario y Booking**: creación multicanal unificada (Web, REST y Agentes), recordatorios deduplicados, vistas Lista/Kanban/Flujo/Calendario y agenda de reservas públicas.
- **Soporte y Tickets**: hilos con saneamiento HTML seguro, etiquetas, asignación por departamento/usuario y atención desde el **Portal de Clientes** (`portal.php`).
- **Espacios colaborativos**: Notas, Pizarras vectoriales (Excalidraw), Intranet, Base de Conocimiento, Formularios públicos y Centro de Informes exportable.
- **Facturación, Gastos y Fichador nativo**: presupuestos, facturas con soporte **Verifactu**, control de gastos y registro de jornada (`src/Fichador/`) con modo kiosco y ausencias.
- **Notificaciones en tiempo real**: SSE (`sse.php`), campana de avisos con ciclo de atención, Web Push y correo transaccional encolado.

### 2. Arquitectura UIX ligera (SPA sin complejidad innecesaria)
- **PHP 8 + HTMX + Alpine.js 3 + Tailwind CSS v4**: navegación instantánea en `#main-content`, preservación automática de scroll y caché de historial acotada.
- **Theme V2 + Theme Studio**: personalización completa de tokens semánticos, superficies, tipografías y modos claro/oscuro en caliente (`themes/*.json`).
- **Primitivas compartidas**: `CoreList v2`, `CoreHero`, `CoreDetail`, `CoreForm`, `CoreSelect`, `CoreFilePond`, `CorePines` (modales, slideovers, menús contextuales y selectores de asignación).

### 3. Sistema modular extensible (`modules/`)
El repositorio incluye **más de 70 módulos verticales y conectores** listos para activar o estudiar como referencia (gestión de obras, talleres, inmobiliaria, logística ERP, reservas, hostelería, RRHH, correduría de seguros, energía, WhatsApp, VoIP, WordPress/WooCommerce, firmas digitales, entre otros):
- Cada módulo vive aislado bajo `modules/<slug>/` con su `manifest.json`, vistas, acciones, migraciones `install.mysql.sql` / `install.sqlite.sql`, permisos propios y documentación local.
- **Mounts y hooks declarativos**: permite inyectar paneles en fichas de cliente/prospecto (`client.profile.panels`), widgets en el dashboard (`dashboard.widgets`), secciones en configuración (`admin.settings.modules`) o informes en el Centro de Informes (`reports.catalog`).
- **Plantilla base**: `modules/_plantilla/` y guías para desarrolladores en [modules/EXTERNAL_DEV_GUIDE.md](modules/EXTERNAL_DEV_GUIDE.md).

### 4. API REST multisuperficie y automatizaciones
- **API versionada (`/api/v1`)** en [api/index.php](api/index.php) con documentación **OpenAPI** (`api/*-openapi.json`) y clasificación explícita por audiencias: **Externa**, **Agéntica**, **Staff** y **Portal**.
- **Seguridad e idempotencia**: API keys con scopes granulares, rate limiting, webhooks entrantes/salientes con circuit breaker y registros duraderos de idempotencia.
- **Motor de triggers y cron**: automatizaciones por eventos (`src/Triggers/`, `src/Automation/`) y worker de colas desacoplado (`bin/cron_entry.php`).

### 5. Servidor MCP para desarrollo con IA
NEXGestión expone un servidor **MCP (Model Context Protocol)** sobre Streamable HTTP en `GET|POST /api/v1/mcp/developer` ([api/resources/McpDeveloperResource.php](api/resources/McpDeveloperResource.php)):
- Permite que agentes y clientes compatibles (**Codex**, **Claude Code**, **VS Code**) consulten únicamente contratos públicos auditados (`get_platform_context`), recetas `ModuleSpec`, guías y primitivas UI.
- Incluye herramientas de *scaffolding*, validación semántica y *preflight* aislado en SQLite en memoria antes de instalar un módulo.
- Consulta la guía en [modules/MCP_DEVELOPER_GUIDE.md](modules/MCP_DEVELOPER_GUIDE.md). El repositorio incluye también definiciones de agentes y skills en `.agents/` y `.agent-skills/`.

### 6. App móvil/escritorio Flutter y stack Docker
- **Cliente Flutter** (`app_android_flutter/`): aplicación multiplataforma con autenticación staff, caché cifrada offline y cola de sincronización (*outbox*). Consulta [app_android_flutter/README.md](app_android_flutter/README.md).
- **Despliegue Docker** (`Dockerfile` y `docker/`): imagen multi-etapa optimizada sobre PHP 8.4 FPM + Nginx + OPcache y utilidades operativas en [docker/README.md](docker/README.md).

---

## Instalación rápida

### Requisitos previos
- **PHP >= 8.1** (recomendado **PHP 8.2 – 8.4**) con las extensiones:
  `pdo`, `pdo_mysql` y/o `pdo_sqlite`, `mbstring`, `intl`, `zip`, `gd`, `openssl`, `sodium`.
- **Composer** (para dependencias PHP).
- **Base de datos**: MySQL / MariaDB 10.6+ **o** SQLite 3 (ideal para probar en local sin configurar servidor SQL).
- **Opcional**: Node.js 20+ (solo si deseas recompilar CSS/bundles JS) y Redis (para caché/sesiones en producción).

### Opción 1 — Instalación en local o servidor PHP

```bash
# 1. Clonar el repositorio oficial
git clone https://github.com/forgenex/nexgestion.git
cd nexgestion

# 2. Instalar dependencias PHP
composer install --no-interaction --prefer-dist

# 3. Preparar la configuración inicial
cp .env.example .env
```

Edita `.env` si usarás MySQL/MariaDB (o déjalo preparado para usar SQLite en `./storage/crm.sqlite`) y genera una clave criptográfica segura de 64 caracteres hexadecimales para `APP_CRYPTO_KEY`:

```bash
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
```

Levanta el servidor local de pruebas (o configura Apache/Nginx apuntando a la raíz del proyecto):

```bash
php -S 127.0.0.1:8080
```

Abre en tu navegador:

```text
http://127.0.0.1:8080/install.php
```

El asistente web comprobará las extensiones, te mostrará la licencia **AGPL-3.0**, ejecutará todas las migraciones iniciales (`db/migrations/{mysql,sqlite}/`) y creará el usuario Administrador.

#### Actualizaciones de esquema (al actualizar código)
En producción `MIGRATIONS_AUTO_RUN=cli` evita ejecutar comprobaciones de esquema en cada petición web. Tras actualizar el código (`git pull`), aplica las migraciones pendientes del core y de los módulos instalados con:

```bash
php bin/migrate_core_and_modules.php
```

#### Tareas programadas (Cron)
Para ejecutar colas de correo, recordatorios y automatizaciones en producción:

```cron
* * * * * php /ruta/a/nexgestion/bin/cron_entry.php --queue=default,email,fiscal >> /var/log/nexgestion-cron.log 2>&1
```

### Opción 2 — Construcción con Docker

El repositorio incluye un [Dockerfile](Dockerfile) multi-etapa basado en `serversideup/php:8.4-fpm-nginx-bookworm` y el script [build.sh](build.sh):

```bash
# Construir imagen local sin publicar en registro remoto
./build.sh --no-push --load --image nexgestion:local
```

Para detalles del stack multi-tenant, proxy y operaciones, consulta [docker/README.md](docker/README.md).

---

## Estructura del proyecto

```text
nexgestion/
├── admin.php                 # Shell principal staff (SPA HTMX + Alpine)
├── portal.php                # Portal de clientes
├── router.php                # Enrutador y despachador de vistas/acciones core y módulos
├── api/                      # API REST v1, contratos OpenAPI y servidor MCP Developer
├── src/                      # Dominios core (Modulos, UI/List, Themes, Fichador, Billing, Agent, Jobs…)
├── views/                    # Vistas y parciales UIX reutilizables del core
├── actions/                  # Controladores de acciones HTTP/HTMX por dominio
├── db/migrations/            # Migraciones duales MySQL y SQLite
├── modules/                  # Módulos verticales extensibles y plantilla (_plantilla)
├── assets/                   # CSS compilado, Theme V2, primitivas JS (core-*.js) e iconos
├── bin/                      # Entrypoints CLI (cron, worker, provision, migraciones)
├── app_android_flutter/      # Cliente móvil y escritorio Flutter
├── docker/                   # Configuración de contenedores, Nginx, PHP-FPM y tooling
├── docs/ & docs_project/     # Documentación técnica, API y manuales de usuario
├── .voktty/                  # Memoria compartida y continuidad del proyecto (Voktty)
├── scripts/                  # Scripts de auditoría de contratos MCP y módulos
└── tests/                    # Pruebas contractuales y de regresión (PHP y Node)
```

---

## Validación y pruebas

```bash
# Contratos públicos MCP y cobertura de capacidades
composer test:mcp

# Guardas de primitivas UIX y módulos
composer guard:ui
composer guard:modulos

# Presupuesto de rendimiento del shell
npm run perf:shell
```

---

## Continuidad y memoria del proyecto (Voktty)

La memoria operativa, los contratos de arquitectura, el mapa de dominios, los planes multi-sesión y el relevo entre desarrolladores e IAs de **NEXGestión** están estructurados con **[Voktty](https://github.com/voktty/voktty/)** dentro de [`.voktty/`](.voktty/INIT.md):

- **Punto de entrada y reglas**: [`.voktty/INIT.md`](.voktty/INIT.md), [`.voktty/RULES.md`](.voktty/RULES.md) y [`.voktty/PROJECT.md`](.voktty/PROJECT.md)
- **Contexto actual**: [`.voktty/CONTEXT.md`](.voktty/CONTEXT.md)
- **Arquitectura y estándares UIX/framework**: [`.voktty/architecture/`](.voktty/architecture/README.md) ([`FRAMEWORK.md`](.voktty/architecture/FRAMEWORK.md), [`MAPA_TECNICO.md`](.voktty/architecture/MAPA_TECNICO.md), [`REGISTRO_CAPACIDADES.md`](.voktty/architecture/REGISTRO_CAPACIDADES.md))
- **Fichas de dominio**: [`.voktty/domains/`](.voktty/domains/README.md) (`CORE`, `MODULOS`, `API`, `API_AGENTES`, `DATOS_MIGRACIONES`, `RUTAS_CONTRATOS`, `BOOKING`, `MEDIA`, `PERF_SQL`)
- **Planes, seguimiento y handoffs**: [`.voktty/plans/INDEX.md`](.voktty/plans/INDEX.md), [`.voktty/plans/TRACKING.md`](.voktty/plans/TRACKING.md) y [`.voktty/continuity/CHANGELOG.md`](.voktty/continuity/CHANGELOG.md)

De este modo, cualquier persona o agente compatible (Claude Code, Codex, Antigravity, Gemini CLI, etc.) puede retomar el contexto técnico real directamente desde el repositorio sin depender de memoria local privada.

---

## Contribuir

Las contribuciones son bienvenidas mediante *Issues* y *Pull Requests* en el repositorio oficial:
**[https://github.com/forgenex/nexgestion](https://github.com/forgenex/nexgestion)**.

Antes de enviar cambios importantes:
1. Reutiliza las primitivas UIX y contratos existentes del core (`CoreList`, `CoreForm`, `CoreAction`, `CorePines`, `CoreSelect`).
2. Si modificas tablas o migraciones, mantén paridad entre `db/migrations/mysql/` y `db/migrations/sqlite/`.
3. Ejecuta las validaciones aplicables (`composer test:mcp`, `composer guard:ui`, `composer guard:modulos`) y comprueba que no incluyes archivos `.env` ni datos privados.

---

## Autoría y Licencia

Desarrollado y mantenido por **ForgeNEX** — **[forgenex.com](https://forgenex.com)** · **[nexgestion.es](https://nexgestion.es)**.

Este proyecto se distribuye bajo la licencia **GNU Affero General Public License v3.0 (AGPL-3.0)**. Consulta el archivo [LICENSE](LICENSE) para el texto completo de la licencia.

> **Nota sobre módulos y servicios comerciales:** Bajo AGPL-3.0 cualquier modificación del núcleo distribuida o expuesta en red debe mantener el código fuente disponible bajo la misma licencia. ForgeNEX ofrece además soporte profesional, alojamiento gestionado y licenciamiento comercial a través de [forgenex.com](https://forgenex.com).
