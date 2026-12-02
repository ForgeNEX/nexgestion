# Current context

Last review: 2026-12-02.

## Now

- Repositorio público preparado y limpio en rama `main` bajo licencia **AGPL-3.0** (`https://github.com/forgenex/nexgestion`).
- Documentación histórica de `PROMPTS/` migrada y saneada dentro de `.voktty/` (**Voktty** `https://github.com/voktty/voktty/`), manteniendo fuera secretos, `.db`, `.env` y sandboxes legados (`facturas/`, `reservas/`).
- Último estado de trabajo heredado de módulos antes de la limpieza OSS: normalización UIX en `modules/crm_gestion_obras/` (ver [archive/2026-09-pre-oss/continuidad/BITACORA_SESION.md](archive/2026-09-pre-oss/continuidad/BITACORA_SESION.md) y [plans/INDEX.md](plans/INDEX.md)).

## Waiting on the owner

- Ejecutar `git push -u origin main` para publicar en GitHub (`forgenex/nexgestion`).
- Rotar en servidores reales la contraseña SMTP de `noreply@nexgestion.es`, claves de Cloudflare Turnstile y secretos de `docker/.env.tools` / `docker/tenant/.env.override` expuestos antes de esta limpieza.

## Active risks

- `tests/ui_button_handwritten_guard_test.php` reporta un fallo preexistente en `src/Fichador/views/{admin,panel}.php` (17 botones sin migrar a `ui_button_classes()`).
- Los módulos `crm_oftalmologia/`, `ofta_*`, `modulo-prueba` y `_legacy_storage` fueron excluidos del repositorio público (respaldados fuera del árbol).

## Decisions that shape the work

- **[D-1] 2026-12-02**: Licencia unificada a **GNU AGPL-3.0** (`LICENSE` + 522 cabeceras PHP `SPDX-License-Identifier: AGPL-3.0-or-later`).
- **[D-2] 2026-12-02**: Nuevo historial Git desde cero en `main` (`Serge Winters <serge@forgenex.com>`, sin coautores) tras corrupción previa de `.git` sin packfiles.
- **[D-3] 2026-12-02**: Memoria compartida y continuidad unificadas en `.voktty/` con Voktty; `PROMPTS/` eliminado del repositorio.
