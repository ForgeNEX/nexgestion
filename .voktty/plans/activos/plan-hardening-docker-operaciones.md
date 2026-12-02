# Endurecimiento de operaciones Docker

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**, con un incumplimiento REAL que el
> plan no marca.
> CERRADO Y VERIFICADO: espera de infraestructura (`docker/ops/services/crm.py:482`,
> :1052, :1685, :1433) con `docker/ops/tests/test_infra_readiness.py`; redaccion de
> secretos en logs y errores (`docker/ops/shell.py:12`, `crm.py:140` aplicado en :1734,
> :1741, :2114); bind restringido de tenant
> (`docker/tenant/docker-compose.yml:9`, falla si no se define); rollback previo a
> migraciones (`crm.py:1770`, invocado en :1807). El limite que el plan aun marca como
> pendiente YA esta documentado en `docker/docs/OPERATIONS.md:156-158`.
> INCUMPLIMIENTO NO DETECTADO POR EL PLAN: `docker/.env.tools` esta VERSIONADO con valores
> reales (`SMTP_HOST`, `SMTP_USER`, `SMTP_PASS` y un `MODULE_STORE_SHARED_SECRET` de 64
> caracteres), commiteado en `b2c4406`. Contradice directamente el "hecho cuando" de este
> plan. `.gitignore:3-6` ignora `.env.*`, pero el fichero ya estaba trackeado, asi que el
> ignore no aplica.
> SIGUIENTE PASO EXACTO: `git rm --cached docker/.env.tools`, dejar solo `.env.tools.example`
> y ROTAR la contrasena SMTP y el `MODULE_STORE_SHARED_SECRET`.
> BLOQUEO DURO: el secreto ya esta en el historial de git; sacarlo del indice no basta, la
> rotacion es obligatoria y afecta al canal Store<->tenants de todos los tenants.
<!-- /auditoria-planes -->

## Objetivo

Evitar interrupciones implícitas, exposición de secretos y actualizaciones de tenant irrecuperables, manteniendo el bootstrap de un servidor vacío.

## Tareas

- [x] Espera reusable de infraestructura tras `up`, `restart` y recreación explícita → pruebas simuladas de estado/health.
- [x] Redactar secretos en comandos y sacar SMTP de Store de `.env.tools` → pruebas de formato y configuración.
- [x] Restringir bind de tenants y dejar de versionar su `.env.crm` real → ejemplos y entorno local alineados.
- [x] Revertir runtime/env de tenant cuando falle antes de migraciones → regresión de rollback.
- [ ] Documentar límites: las migraciones fallidas no se revierten automáticamente → `git diff --check` y validación Compose/runtime en host.

## Hecho cuando

- Los flujos normales no recrean servicios compartidos, el bootstrap espera healthchecks y no imprime secretos.
- Las actualizaciones fallidas antes de migrar recuperan la imagen previa.
- Los secretos productivos permanecen fuera del control de versiones y Store no recibe el entorno global.
