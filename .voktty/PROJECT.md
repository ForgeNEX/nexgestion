# NEXGestión (`forgenex/nexgestion`)

Framework CRM y ERP extensible Open Source (**AGPL-3.0**) desarrollado por **ForgeNEX** (`https://forgenex.com` · `https://nexgestion.es`), cuya memoria compartida y continuidad multi-sesión/multi-IA se gestiona mediante **Voktty** (`https://github.com/voktty/voktty/`).

## What it is

NEXGestión concentra en el *core* contratos compartidos, primitivas UIX, permisos granulares, colas, migraciones duales MySQL/SQLite, API REST multisuperficie (`/api/v1`) y un servidor MCP Developer (`/api/v1/mcp/developer`), permitiendo construir y activar módulos verticales sin duplicar infraestructura.

## Map

| Component | Path | Owner | Card |
|---|---|---|---|
| Core CRM (shell, vistas, acciones, servicios) | `admin.php`, `router.php`, `src/`, `views/`, `actions/` | — | [domains/CORE.md](domains/CORE.md) |
| Rutas y contratos coordinados | `router.php`, `admin.php`, `portal.php`, `forgenex_auth.php` | — | [domains/RUTAS_CONTRATOS.md](domains/RUTAS_CONTRATOS.md) |
| Módulos externos y runtime modular | `modules/`, `src/Modulos/` | — | [domains/MODULOS.md](domains/MODULOS.md) |
| API REST v1 y audiencias | `api/`, `api/*-openapi.json` | — | [domains/API.md](domains/API.md) |
| Superficie agéntica y MCP Developer | `src/Agent/`, `src/Modulos/Developer/`, `api/resources/` | — | [domains/API_AGENTES.md](domains/API_AGENTES.md) |
| Datos y migraciones MySQL/SQLite | `db.php`, `db/migrations/{mysql,sqlite}/` | — | [domains/DATOS_MIGRACIONES.md](domains/DATOS_MIGRACIONES.md) |
| Booking y calendario | `src/Booking/`, `actions/`, `public/` | — | [domains/BOOKING.md](domains/BOOKING.md) |
| Medios y almacenamiento | `elfinder_host.php`, `src/Media/` | — | [domains/MEDIA.md](domains/MEDIA.md) |
| Rendimiento SQL y consultas | `src/`, `views/` | — | [domains/PERF_SQL.md](domains/PERF_SQL.md) |
| Arquitectura y estándares transversales | `src/UI/`, `assets/`, `themes/` | — | [architecture/FRAMEWORK.md](architecture/FRAMEWORK.md) |
| Mapa técnico de superficies | Todo el repositorio | — | [architecture/MAPA_TECNICO.md](architecture/MAPA_TECNICO.md) |
| Registro de capacidades | Todo el repositorio | — | [architecture/REGISTRO_CAPACIDADES.md](architecture/REGISTRO_CAPACIDADES.md) |
| App móvil/escritorio Flutter | `app_android_flutter/` | — | `app_android_flutter/README.md` |
| Despliegue Docker y Control Plane | `Dockerfile`, `docker/` | — | `docker/README.md` |

## Stack and environment

- **Backend**: PHP >= 8.1 (8.4 recomendado; `pdo_mysql`, `pdo_sqlite`, `mbstring`, `intl`, `zip`, `gd`, `openssl`, `sodium`), Composer (`vendor/`).
- **Frontend**: HTMX + Alpine.js 3 + Tailwind CSS v4 (`assets/css/compiled.css`), Theme V2 (`themes/*.json`), ECharts, FilePond, Tagify, Flatpickr, FullCalendar, Excalidraw.
- **Datos**: MySQL / MariaDB 10.6+ o SQLite 3; caché y sesiones en archivos o Redis.
- **Satélites**: Flutter (`app_android_flutter/`), Docker multi-etapa + Control Plane Python/Flask (`docker/`).
- **Herramientas verificadas en este entorno**: `php`, `node` v22, `npm`, `python3`, `git` (`composer` CLI no está en PATH global; ejecutar scripts PHP/Node directamente o instalar `composer`).

## Verification

Comandos verificados tras la liberación AGPL-3.0 (2026-12-02):

```bash
php scripts/audit_mcp_public_contracts.php
php tests/audit_mcp_public_contracts_test.php
php tests/mcp_public_capability_coverage_test.php
php tests/mcp_public_module_guide_catalog_test.php
php tests/mcp_resources_snapshot_test.php
php tests/module_devkit_snapshot_test.php
php tests/mcp_developer_contract_test.php
php tests/core_ai_legacy_cleanup_test.php
npm run perf:shell
```

Guardas UI (ver `composer.json`):

```bash
php tests/ui_badge_handwritten_guard_test.php
php tests/ui_field_handwritten_guard_test.php
php tests/ui_button_handwritten_guard_test.php   # fallo preexistente en src/Fichador/views/{admin,panel}.php
```

## Build and release

- **Compilación front**: `npm run css:build`, `npm run whiteboards:build`, `npm run corechat:build` (opcional; artefactos ya compilados en `assets/`).
- **Imagen Docker**: `./build.sh` (por defecto `forgenex/nexgestion:latest`; usar `--no-push --load` en local).
- **Licencia**: GNU AGPL-3.0 (`LICENSE` en raíz; cabeceras `SPDX-License-Identifier: AGPL-3.0-or-later`).
- **Remoto oficial**: `https://github.com/forgenex/nexgestion` (rama principal `main`).

## Project rules

- **[PR-1] 2026-12-02 — Framework primero (`reutilizar -> componer -> extraer al core -> crear`)**: antes de crear una vista, hero, toolbar, selector, tabla, modal, endpoint o servicio, buscar con `rg` y revisar `architecture/FRAMEWORK.md`, `architecture/REGISTRO_CAPACIDADES.md` y `architecture/CATALOGO_PATRONES_UI.md`. La lógica exclusiva de una vertical va en `modules/<slug>/`.
- **[PR-2] 2026-12-02 — Contratos UIX obligatorios**: listados en `CoreList v2` (`architecture/CONTRATO_CORE_LIST.md` / `CONTRATO_CORE_LIST_MODULOS.md`); selectores en `CoreSelect` (`data-core-select`); archivos en `CoreFilePond` (`data-core-filepond`); menús/overlays/slideovers en `CorePines` (`architecture/CONTRATO_CORE_OVERLAY_MENU.md`); feedback HTMX solo vía toast global (`data-action-feedback="1"`).
- **[PR-3] 2026-12-02 — Contratos públicos MCP**: al cambiar una capacidad pública de módulos, actualizar dueño, versión de schema, receta, validator y fixture, y ejecutar `php scripts/generate_mcp_public_capability_coverage.php --check` y `php scripts/audit_mcp_public_contracts.php`.
- **[PR-4] 2026-12-02 — Documentación local de módulos externos**: los módulos bajo `modules/<slug>/` mantienen su propio `README.md`, `CHANGELOG.md` y `BITACORA.md`; a `.voktty/` solo sube el punto de integración compartido.

## Traps

- **`ui_button_handwritten_guard_test.php`**: falla actualmente (preexistente) en 17 botones de `src/Fichador/views/{admin,panel}.php` heredados de `feature/fichador-cumplimiento-kiosco`.
- **`.gitignore` y credenciales**: nunca incluir `.env`, `docker/.env.tools`, `docker/tenant/.env.override` ni contraseñas reales en `.env*.example`.
- **`install.php` y `LICENSE`**: el instalador busca `LICENSE` en raíz (con fallback a `LICENSE.txt`).
- **HTMX / navegación SPA**: no usar `HX-Redirect` para navegación interna (usar `HX-Retarget`/`HX-Reswap`/`HX-Push-Url`); no invocar `Alpine.initTree()` manualmente sobre fragmentos HTMX ni resetear scroll fuera de `CoreScrollPreservation`.
