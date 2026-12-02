# Impact changelog

Cambios con impacto en arquitectura, contratos externos, esquemas de datos, seguridad, permisos o flujos entre componentes. El más reciente primero.

El historial detallado previo a la liberación Open Source (hasta 2026-09-24) se conserva en [../archive/2026-09-pre-oss/continuidad/CHANGELOG_IMPACTO.md](../archive/2026-09-pre-oss/continuidad/CHANGELOG_IMPACTO.md).

## 2026-12-02

- **Instalador web (`install.php`) y bootstrap de migraciones (`db.php`)**: corregida la precedencia de `MIGRATIONS_AUTO_RUN=cli` en `db.php` para que durante `!CRM_INSTALLED` las migraciones encadenadas (`db/migrations/{mysql,sqlite}/`) se apliquen también en la instalación web, evitado `app_path()` indefinido en `install.php` y añadida generación automática de `APP_CRYPTO_KEY` cuando falta o conserva el placeholder.
- **Continuidad con Voktty**: migrada la base de conocimiento canónica desde `PROMPTS/` (`arquitectura/`, `dominios/`, `planes/`, `continuidad/`, `archivo/`) hacia `.voktty/` (`architecture/`, `domains/`, `plans/`, `continuity/`, `archive/2026-09-pre-oss/`), vinculada desde `README.md`.
- **Liberación Open Source (AGPL-3.0) y limpieza de repositorio**:
  - Migrada la licencia de `FCRM-OCL v1.0` a **GNU AGPL-3.0** (`LICENSE` + 522 cabeceras PHP `SPDX-License-Identifier: AGPL-3.0-or-later`, `composer.json`, `package.json`, `install.php`).
  - Movida la guía pública MCP `crm://developer/guides/module-api` a `modules/CONTRATO_MODULE_API.md` y actualizado `src/Modulos/Developer/Guides/ModuleGuideDescriptors.php` para eliminar la dependencia hacia `PROMPTS/`.
  - Sanitizados secretos y referencias internas en plantillas `.env*.example`, `build.sh`, `assets/data/module_catalog.json` y `docker/control_plane/module_catalog.json`; excluidos módulos privados (`crm_oftalmologia`, `ofta_*`, `modulo-prueba`, `_legacy_storage`) y bases de datos/uploads locales; restaurados `.gitignore`, `tests/`, `app_android_flutter/` y `docs_project/`.
- Workspace kit 1.3.0 desplegado en `.voktty/`.
