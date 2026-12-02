# Contrato: Conexiones externas personales

## Estado

Propuesto y aprobado funcionalmente para el primer proveedor: Google Calendar
de trabajo. La implementación comienza por el aislamiento interno `GCON-090`
antes del broker OAuth `GCON-100`.

## Propósito

Una conexión externa autoriza al CRM a operar un recurso de un usuario sin
convertir su cuenta externa ni sus credenciales en un recurso del tenant. El
usuario propietario decide conectar y desconectar; el CRM decide qué datos
propios ya autorizados se comparten según sus reglas de dominio.

La capacidad vive en el core porque Calendar, Drive, Gmail y futuros
proveedores comparten aislamiento, cifrado, consentimiento, auditoría,
renovación y revocación.

## Modelo canónico

- `external_connection`: proveedor, `owner_user_id`, sujeto remoto, scopes,
  estado, expiración y credencial cifrada localmente. La base de cada tenant
  es su frontera de aislamiento; nunca se comparte una fila ni token entre
  tenants.
- `external_binding`: una conexión enlazada a un recurso y capacidad concretos
  (por ejemplo, el calendario de trabajo Google). Una cuenta puede tener varios
  bindings sin multiplicar credenciales.
- `external_sync_state`: cursor, marca de origen, último éxito/error y
  reintentos de cada binding. No almacena contenido sensible como log técnico.
- `external_event_projection`: correspondencia idempotente entre el evento CRM,
  el binding destinatario y el identificador remoto. Es necesaria cuando un
  evento CRM se publica en los calendarios de varios participantes.

La credencial no amplía `core_integration_secrets`: ese vault está indexado por
proveedor/clave global y no expresa propietario, scopes, sujeto remoto,
caducidad ni estado OAuth.

## Propiedad, acceso y compartición

- Cualquier usuario staff autorizado para usar el Calendario puede conectar y
  gestionar **su propia** conexión. Ningún administrador ni otro usuario puede
  leer su token, Gmail, Drive o calendario por defecto.
- Conectar una cuenta no concede acceso a sus datos a otros usuarios. La
  compartición se declara desde el CRM sobre un evento o recurso y la evalúan
  los permisos/participantes del dominio, nunca el proveedor ni la cuenta.
- La revocación desconecta el binding y detiene sincronización futura; no borra
  el evento, correo o medio ya incorporado al CRM. La operación queda auditada
  sin secretos.
- Un servicio puede usar una conexión sólo tras comprobar que pertenece al
  usuario objetivo y que el binding/capacidad/scopes siguen activos.

## Google Calendar de trabajo — primera capacidad

Cada conexión Google crea un calendario secundario exclusivo, denominado para
el usuario como calendario de trabajo de NEXGestion. El calendario principal o
personal de Google queda expresamente fuera de alcance: no se lee, importa,
edita ni usa para detectar disponibilidad.

1. El usuario crea un evento en su calendario de trabajo Google.
2. El sincronizador lo incorpora al CRM como evento cuyo `owner_user_id` es
   ese usuario, con visibilidad privada y sin participantes adicionales.
3. El CRM conserva la correspondencia remota para que actualizaciones y
   borrados posteriores sean idempotentes y no formen bucles.
4. Un evento creado o modificado en el CRM se proyecta al calendario de trabajo
   de su propietario y de cada participante staff autorizado que tenga binding
   activo.
5. Añadir o retirar un participante en CRM crea, actualiza o elimina sólo la
   proyección de ese participante; no comparte el calendario Google del dueño
   ni altera su agenda personal.
6. La visibilidad y los campos entregados a cada proyección respetan la
   autorización existente en el CRM. El usuario no recibe un evento CRM al que
   no tenga acceso.

El primer alcance OAuth se limita al calendario secundario creado por la
aplicación. Drive y Gmail no se solicitan durante este consentimiento ni se
habilitan por estar disponibles en la misma cuenta Google.

## Fronteras OAuth

- El control plane posee el callback OAuth fijo y actúa como broker efímero:
  estado, PKCE, canje y entrega firmada de un solo uso al tenant originador.
- El OAuth de identidad existente queda intacto y no reutiliza sus clientes,
  estados, grants, callbacks ni tablas.
- Tras el callback, el control plane puede conservar el refresh token sólo en
  un grant efímero cifrado con AES-GCM, ligado a tenant/actor/intención y
  borrado al canjear o caducar. Su persistencia duradera ocurre únicamente en
  el tenant propietario. No aparece en navegador, URLs, HTML, logs ni jobs no
  cifrados.
- El retorno del navegador sólo comunica éxito/error y una referencia no
  secreta. Tenant, actor, intención, scopes y vencimiento proceden de estado
  interno verificable, no de parámetros de retorno controlados por el usuario.

### Broker Calendar v1

El cliente OAuth Web de integraciones es distinto al de identidad. Solicita
`openid` y `https://www.googleapis.com/auth/calendar.app.created`, con acceso
offline y consentimiento explícito. Google documenta que este scope permite
crear calendarios secundarios y operar sus eventos, sin acceso al calendario
principal del usuario.

1. El tenant autenticado inicia `calendar_work` con su usuario local y una
   referencia de finalización de un solo uso mediante
   `POST /api/v1/tenant/integrations/google/start`. El canal exige la firma
   interna por tenant; `actor_ref` y capacidad quedan ligados al estado.
2. El control plane valida una credencial interna **exclusiva de ese tenant**,
   crea estado/PKCE y devuelve la URL de consentimiento.
3. El callback fijo
   `GET /auth/google/integrations/callback` canjea el código y guarda un grant
   cifrado, efímero y de un solo uso. Redirige a la ruta fija del tenant con
   sólo la referencia de finalización y estado, nunca con el grant ni tokens.
4. La ruta local exige la misma sesión de usuario e invoca
   `POST /api/v1/tenant/integrations/google/redeem`. El control plane comprueba
   tenant, actor, capacidad, referencia y credencial por-tenant antes de
   entregar el payload por TLS.
5. La entrega borra el grant atómicamente. `GCON-200` lo cifra en la base local
   y crea el binding de calendario de trabajo.

El HMAC global heredado del store/control plane no basta para este flujo: no
liga hoy `X-CRM-ID` al tenant solicitado. Antes del broker se provisiona una
credencial interna por tenant. Cada llamada interna firma `METHOD`, `PATH`,
timestamp, nonce y cuerpo UTF-8; el control plane verifica que `client_id`,
slug y estado activo del tenant coinciden, y persiste el nonce durante cinco
minutos para rechazar replays. La URL de retorno/entrega se resuelve desde el
registro interno del tenant, nunca desde una cabecera o parámetro recibido.

El cliente OAuth de integraciones se configura por separado con
`CP_GOOGLE_INTEGRATION_*`; su callback exacto no comparte cliente, secret ni
URI con `CP_GOOGLE_*`, que sigue reservado a identidad. La única capacidad
habilitada por ahora es `calendar_work`, con `openid` y
`calendar.app.created`.

## Estados mínimos

`pending_consent` → `active` → `reauth_required` | `revoked` | `failed`.

Un binding de calendario puede estar `provisioning`, `active`, `paused`,
`error` o `disconnected`. Un error de cuota o autorización deja evidencia
sanitizada y requiere backoff o reconexión, nunca reintento infinito.

## Fuera de alcance de Calendar v1

- Leer o sincronizar el calendario personal/principal del usuario.
- Sincronización de disponibilidad personal, importación histórica masiva o
  sincronización con calendarios que no haya creado NEXGestion.
- Compartir cuentas Google, tokens o calendarios remotos entre usuarios.
- Sincronización bidireccional de un evento ya compartido fuera de los campos y
  conflictos definidos en la entrega Calendar; no se infieren conflictos.

## Adopciones futuras

- Drive: la conexión sigue siendo personal; el CRM comparte sólo el medio o
  recurso que el propietario haya incorporado/autorizado explícitamente.
- Gmail: la conexión sigue siendo personal; nadie ve mensajes por defecto. Un
  hilo o buzón compartido requiere una regla explícita en el CRM y la aprobación
  externa correspondiente a los scopes Gmail.
