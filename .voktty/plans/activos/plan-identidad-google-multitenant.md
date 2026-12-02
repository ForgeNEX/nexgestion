# Plan: identidad Google multi-tenant

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO en codigo**. No queda nada que programar.
> Evidencia: `db/migrations/mysql/20260812_000201_add_google_identity_login.sql:1` crea
> `auth_external_identities` con `UNIQUE (provider, subject, audience)` y tiene espejo
> SQLite; la identidad es estable por `sub` y no por correo
> (`src/Auth/GoogleIdentity.php:16,22-25,29-46`); callback unico y grant de un solo uso
> (`google_auth.php:103,121,140,141`); endpoints firmados en el control plane
> (`docker/control_plane/app.py:9033` y :9103, con `google_login_states`/`google_login_grants`);
> el alta publica es opcional y viene DESACTIVADA por defecto
> (`GoogleIdentity.php:54-62` devuelve `0`), con contrato probado en
> `tests/google_client_signup_settings_test.php:51-52`; el bootstrap de staff solo ocurre
> por el correo del administrador inicial (`google_auth.php:153-156`), nunca por
> emparejamiento generico.
> FALTA: el smoke que el propio plan pide (guardar Configuracion > General con el registro
> Google de clientes desmarcado, verificar rechazo, activarlo y comprobar que solo crea
> cuenta de portal).
> BLOQUEO: necesita un tenant desplegado con OAuth configurado. NO EVALUABLE desde el repo.
> SIGUIENTE PASO EXACTO: ejecutar ese smoke en un tenant desplegado y, si pasa, archivar.
<!-- /auditoria-planes -->

## Estado

Implementado; pendiente sólo de smoke operativo por tenant antes de ampliar la
integración a Calendar, Drive u otros servicios Google.

## Objetivo

Permitir que cada tenant inicie sesión con Google sin registrar una URI de
redirección por subdominio. El control plane, si se habilita con un dominio
configurado, será el único callback OAuth y los tenants decidirán localmente la
identidad y sesión.

## Alcance de esta entrega

- Staff: un usuario interno existente debe vincular explícitamente su cuenta
  Google desde su perfil antes de poder usarla para entrar. Nunca se enlaza
  staff por coincidencia de correo.
- Portal cliente: una identidad Google con correo verificado enlaza la única
  cuenta de portal activa que coincida; múltiples coincidencias se rechazan.
- Alta pública de cliente: opcional por tenant y desactivada por defecto. El
  administrador la controla en `Configuración > General`; si la activa, crea
  una persona/cliente y su cuenta de portal mínima.
- El control plane conserva el flujo OAuth y emite un grant opaco, de un solo
  uso y vida corta. El tenant lo canjea con la firma HMAC ya existente; el
  navegador no recibe tokens de Google.
- Se preserva el segundo factor local de staff y portal, auditoría y el
  control de acceso/billing existente.
- Control Plane: partners y staff internos enlazan Google explícitamente tras
  autenticarse con contraseña. Una identidad sin cuenta puede solicitar ser
  partner; crea usuario/partner inactivos y sólo un superadmin activa ambos.

## Fuera de alcance

- Sincronización de Calendar, Drive, Tasks o Keep.
- Inicio de sesión Google sin una configuración OAuth válida en el control
  plane.
- Creación automática de personal, emparejamiento staff por correo, ni acceso
  directo del control plane a las bases de datos de tenants.

## Superficies y contratos

- Tenant PHP: `login.php`, `portal.php`, perfil staff, autenticación local,
  migraciones y cliente firmado al control plane.
- Control plane Python: endpoints internos firmados para iniciar/canjear y el
  callback público único de Google.
- Persistencia local: enlace por proveedor, sujeto, audiencia e identidad
  local; persistencia del control plane para estados/grants efímeros.

## Invariantes

- El `sub` verificado de Google, no el correo, es la identidad estable.
- El callback registrado será exacto y centralizado en el dominio configurado
  para el control plane.
- Un grant sólo puede canjearse una vez, para su tenant y audiencia originales.
- No se rebaja el requisito TOTP ya activo en la cuenta local.
- La alta de clientes conserva `persona` y `lifecycle_stage=cliente`.

## Fases

1. Añadir migraciones, servicio/contrato local y endpoints HMAC del control
   plane, incluidos tests sin llamada externa.
2. Integrar la conclusión de staff y portal con los flujos locales de 2FA,
   auditoría y alta opcional de cliente.
3. Incorporar los accesos visibles y la vinculación explícita desde perfil.
4. Documentar rutas, configuración y operación; verificar PHP/Python, tests,
   referencias y actualizar Graphify.

## Verificación prevista

- Pruebas de contrato del cliente HMAC, enlaces/decisión local y grants del
  control plane con estado inválido, caducado, repetido o de tenant distinto.
- `php -l` para los puntos PHP modificados, comprobación Python y pruebas
  focalizadas.
- `git diff --check` y `graphify update .`.

## Siguiente paso exacto

En un tenant de prueba, guardar `Configuración > General` con el registro
Google de clientes desmarcado y confirmar que rechaza un correo desconocido;
activarlo y confirmar que crea únicamente la cuenta portal de cliente.
