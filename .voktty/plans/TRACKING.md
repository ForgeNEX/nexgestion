# Tracking

Qué sigue, quién lo ejecuta y qué espera decisión del propietario.

## Up next

- [T-2] Corregir los 17 botones manuales en `src/Fichador/views/{admin,panel}.php` para pasar `tests/ui_button_handwritten_guard_test.php`.
- [T-3] Continuar normalización UIX en `modules/crm_gestion_obras/views/fichajes.php` (relevo heredado de `archive/2026-09-pre-oss/continuidad/BITACORA_SESION.md`), o priorizar smokes autenticados pendientes de `plans/MAPA_FUTURO.md`.

## Waiting on the owner

- [Q-1] Ejecutar `git push -u origin main` para publicar `forgenex/nexgestion` en GitHub.
- [Q-2] Rotar credenciales SMTP (`noreply@nexgestion.es`), Turnstile y secretos compartidos de `docker/.env.tools` / `docker/tenant/.env.override` tras el incidente previo y la limpieza pública.

## Agents

| Agent | Working on | State | Last update |
|---|---|---|---|
| solo | Limpieza OSS AGPL-3.0 y migración completa de memoria a `.voktty/` | done | 2026-12-02 |

## Release list

- Commit inicial público limpio (`main`, AGPL-3.0) + memoria Voktty en `.voktty/` listo para `git push -u origin main`.
