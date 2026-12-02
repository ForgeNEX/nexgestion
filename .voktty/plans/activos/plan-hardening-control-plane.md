# Endurecimiento del Control Plane

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. Cuatro de seis frentes cerrados;
> dos abiertos y baratos.
> CERRADO Y VERIFICADO: CSRF centralizado real (`docker/control_plane/app.py:1620-1624`,
> `@app.before_request` sobre ~60 endpoints listados en :1500-1618); perimetro de proxy
> (:1351 `CP_HOST` por defecto `127.0.0.1`; :1443-1446 solo confia en cabeceras de IP si
> `remote_addr` esta en `CP_TRUSTED_PROXY_IPS`); systemd sin secretos (`bootstrap.py:278,304`
> con `EnvironmentFile=`, :325 `chmod(0o600)`, `UMask=0077`); DDL fuera de HTTP
> (`init_schema` solo se invoca desde `bootstrap.py:420-422`); secretos fuera de sesion y flash.
> ABIERTO:
> - `docker/control_plane/app.py:1055`: `app.secret_key` acepta el placeholder
>   `"dev-secret-change-me"` y el arranque NO falla. `.env.example:6` sigue repartiendo
>   `CP_SECRET_KEY=cambia-este-secret`. Las cookies existen (:1057-1059) pero son
>   desactivables por variable de entorno.
> - `docker/control_plane/requirements.txt` esta SIN PINEAR (`flask`, `stripe`, `gunicorn`
>   sin version), sin lock ni constraints, y no hay referencia a `pip-audit` ni `safety`.
> - Webhook Stripe: los estados existen y hay reencolado manual, pero no hay reintento
>   automatico global. El propio plan lo admite.
> SIGUIENTE PASO EXACTO: anadir en `docker/control_plane/app.py:1055` un guard que lance
> `RuntimeError` si `CP_SECRET_KEY` esta vacio o vale el placeholder, y pinear
> `requirements.txt`. Rotar la clave invalida las sesiones vivas: hacerlo en ventana.
<!-- /auditoria-planes -->

## Objetivo

Cerrar las vías confirmadas de CSRF, fuga de secretos y pérdida de eventos Stripe
sin alterar el contrato comercial, los roles ni los flujos de provisioning.

## Alcance y límites

- Afecta `docker/control_plane/`, su unidad systemd generada, rutas del panel,
  sesiones, webhook Stripe y pruebas.
- Reutiliza `control_plane_csrf_token()`, `control_plane_csrf_valid()`,
  `billing_webhook_events` y `background_jobs`; no crea un segundo sistema de
  autenticación ni de colas.
- Preserva permisos (`superadmin`, `admin_global`, `partner`), URLs de lectura,
  HMAC de la API tenant y la firma Stripe.
- Excluye rediseño comercial, cambios de datos de tenants, actualización de
  infraestructura compartida y rotación de secretos ya desplegados, salvo
  documentar las acciones necesarias de host.

## Tareas

- [x] Eliminar secretos de sesiones, flash y respuestas HTTP; sustituir la
  entrega temporal por correo o una revelación única server-side. → Prueba:
  decodificar la cookie después de crear demo/rotar DB y verificar ausencia de
  contraseñas.
- [ ] Configurar cookies seguras (`Secure`, `HttpOnly`, `SameSite`) y fallar al
  arrancar con `CP_SECRET_KEY` ausente o placeholder. → Prueba: configuración
  de Flask y arranque rechazado en producción inválida.
- [x] Convertir cada operación mutante administrativa/partner a `POST` y exigir
  CSRF de forma centralizada; adaptar todos los formularios/enlaces. Las
  antiguas mutaciones GET, todos los formularios autenticados visibles y las
  rutas administrativas/partner residuales están cubiertos. Webhook Stripe,
  APIs firmadas y flujos públicos conservan sus mecanismos de autenticación
  propios. → Prueba: matriz de rutas devuelve 400 sin token, el contrato
  estático impide formularios autenticados fuera del guardia y se conservan
  autorización por rol y destinos posteriores.
- [x] Fijar el perímetro proxy: bind loopback por defecto, lista explícita de
  proxies confiables para IP cliente y rate limit no falsificable. → Prueba:
  cabeceras directas no alteran la IP y NPMplus publica contra loopback.
- [x] Sustituir secretos `Environment=` del systemd por `EnvironmentFile` con
  permisos restrictivos y quoting seguro. La operación dedicada
  `control install-service` regenera sólo la unidad, sin reinstalar ni tocar la
  base de datos. → Prueba: unidad generada no contiene claves/contraseña,
  `.env` queda en `0600` y la CLI expone la operación.
- [ ] Convertir el webhook en recepción mínima idempotente y procesado desde la
  cola existente, con estados `received/processing/processed/failed`, reintento
  y observabilidad. Avance: la recepción firmada ya persiste y encola; el worker
  conserva los estados y deja fallos observables. Las líneas Stripe añadidas a
  facturas usan una clave determinista por evento/factura/línea y existe
  reencolado manual con guardias; aún no se activa reintento automático global
  hasta cubrir todos los efectos externos. → Prueba final: fallo simulado tras
  persistir vuelve a procesarse sin duplicar entitlement ni provisioning.
- [x] Quitar migraciones de la ruta HTTP normal y dejar `control refresh`/CLI
  como único aplicador; aislar el worker de Gunicorn en una unidad systemd única
  con parada ordenada. → Prueba: `db()` ya no ejecuta DDL, la unidad web no
  inicia hilos, el worker se ejecuta en su propio proceso y `refresh` detiene,
  migra y restaura ambos servicios.
- [ ] Fijar dependencias, añadir auditoría de CVEs reproducible y documentar
  despliegue/rollback. → Prueba: lock o constraints instalables, tests Control
  Plane, `git diff --check` y smoke HTTPS tras NPMplus.

## Secuencia crítica

Primero se corrigen secretos/cookies y CSRF, después webhook y worker. Los
cambios de binding/systemd se prueban en staging con NPMplus antes de producción
para no dejar el panel inaccesible. El webhook conserva los payloads recibidos
y sólo se marca procesado al completar su efecto de negocio.

## Hecho cuando

- Ninguna mutación autenticada acepta GET ni POST sin CSRF.
- Ninguna cookie, respuesta o unidad systemd contiene credenciales en claro.
- Un webhook fallido se reintenta de forma idempotente y no pierde un pago.
- El panel opera detrás del proxy HTTPS, con dependencias reproducibles y
  pruebas de regresión de seguridad en verde.
