# Plan: conexiones Google por tenant

## Estado

Contrato `GCON-000` cerrado; `GCON-090` está listo para backfill operativo y
`GCON-100` está implementado localmente, pendiente de configurar el cliente
OAuth separado y hacer smoke. No hay sincronización Calendar iniciada.

**Última actualización:** 2026-09-12  
**Responsable de la siguiente sesión:** sin asignar  
**Siguiente paso exacto:** implementar el núcleo local `GCON-200`; antes de
habilitar la conexión, configurar el cliente OAuth separado y hacer smoke con
un tenant de prueba existente.

## Objetivo

Permitir que cada tenant conecte cuentas Google de forma segura y aislada para
Calendar, Drive y Gmail, sin registrar una URI OAuth distinta por tenant y sin
entregar tokens de Google al navegador ni al control plane de forma persistente.

El control plane usará un único callback OAuth registrado; cada tenant guardará
sus credenciales cifradas con su propia `APP_CRYPTO_KEY` y decidirá quién puede
usar cada conexión.

## Decisiones de partida

- Se conserva intacto el OAuth de **identidad** ya existente. Las conexiones
  de producto usan cliente OAuth, estados, grants, endpoints y tablas propios.
- El callback OAuth de integraciones es único, exacto y reside en el control
  plane, por ejemplo `https://<dominio-control-plane>/auth/google/integrations/callback`.
  No habrá callbacks dinámicos ni uno por subdominio.
- El control plane actúa sólo como broker: valida `state`/PKCE, intercambia el
  código y entrega el resultado una única vez, firmado y dirigido al tenant
  que inició la conexión. Sólo conserva el refresh token cifrado dentro de un
  grant efímero hasta su canje o caducidad; no lo retiene de forma duradera.
- Las conexiones se modelan por alcance: `tenant` compartida y `user` privada.
  La primera entrega es exclusivamente `user` privada; una conexión no se
  vuelve compartida. Un alcance de equipo podrá añadirse después sin
  reinterpretar este modelo.
- La conexión es una cuenta Google; los usos concretos son bindings separados
  (calendario, carpeta Drive, buzón). Desconectar o revocar no borra datos CRM.
- Calendar se entrega primero como calendario de trabajo por usuario, creado
  por NEXGestion. Los eventos de ese calendario entran al CRM como privados del
  dueño; los eventos CRM se proyectan a dueño y participantes autorizados. El
  calendario personal Google nunca se lee ni se modifica.
- Drive empieza por selección explícita de carpeta/archivos, nunca por espejo
  completo de una unidad. Gmail reutiliza el modelo existente de hilos y
  mensajes, no crea una segunda bandeja de entrada.

## Alcance

- Contrato core de Conexiones externas, permisos, auditoría y pantallas de
  administración por tenant y usuario.
- Broker OAuth centralizado y transporte interno firmado control plane ↔ tenant.
- Persistencia local cifrada de conexiones, bindings, estado de sincronización
  y, cuando proceda, canales de webhook.
- Primera entrega Calendar compartido; diseño y entregas posteriores para
  Drive y Gmail.
- Operación Google Cloud: cliente OAuth específico de integraciones, pantalla
  de consentimiento, scopes incrementales y requisitos de verificación.

## Fuera de alcance

- Sustituir los flujos de inicio de sesión Google ni sus tablas/grants actuales.
- Compartir una cuenta Google o refresh token entre tenants.
- Sincronización masiva de Drive, importación global de Gmail, o sincronización
  bidireccional de calendarios en la primera entrega.
- Cambiar la aplicación Android o el companion remoto.
- Desplegar secretos, activar APIs o alterar la configuración de Google Cloud
  sin una decisión operativa explícita.

## Superficies previstas

| Superficie | Responsabilidad |
| --- | --- |
| `docker/control_plane/` | Cliente OAuth, estado/PKCE efímero, callback único y entrega firmada al tenant. |
| `src/Integration/` | Registro de conexiones, cifrado local, adaptadores Google, jobs, rate limit y logs sanitizados. |
| `db/migrations/{mysql,sqlite}/` | Esquema equivalente de conexiones, bindings, sincronización y auditoría. |
| `actions/`, `views/`, `router.php` | Administración de conexiones, consentimiento y estado, bajo permisos explícitos. |
| `src/Mail/`, Calendar core | Adaptación a los modelos existentes, sin duplicar calendarios ni conversaciones. |
| `.voktty/architecture/`, `.voktty/domains/` | Contrato canónico, rutas, datos, permisos y operación. |

## Invariantes de seguridad y aislamiento

- Un `state`, grant o resultado sólo sirve para el tenant, actor, propósito y
  vencimiento que lo originaron; es de un solo uso.
- Los refresh tokens sólo se descifran dentro del tenant propietario. Nunca se
  escriben en URLs, HTML, logs, colas sin cifrar ni tablas del control plane.
- Los logs eliminan `Authorization`, tokens, códigos OAuth, adjuntos y extractos
  de contenido sensibles. La auditoría conserva actor, acción, proveedor y
  resultado sin secretos.
- Las URLs de retorno y de webhook se derivan de configuración/registro interno,
  no de parámetros arbitrarios del navegador.
- Cada acción exige permiso y verifica `tenant_id`, propietario y alcance antes
  de leer, usar, revocar o modificar una conexión.
- Cada proveedor se limita por scopes permitidos, host allowlist, cuota y
  reintentos. La renovación o revocación deja una conexión en estado explícito,
  no en fallo silencioso.

## Checkpoints y entregas

### GCON-000 — Contrato y decisiones cerradas

- [x] Confirmar el catálogo inicial: Calendar de trabajo personal creado por
  NEXGestion; Drive y Gmail personales, con compartición posterior declarada
  desde CRM, no por cuenta Google.
- [x] Definir propiedad y visibilidad: cada usuario conecta/gestiona su cuenta;
  el CRM comparte sólo eventos o recursos expresamente autorizados.
- [x] Publicar `CONTRATO_CONEXIONES_EXTERNAS.md`: entidades propuestas,
  aislamiento, estados y decisión de tabla propia para OAuth en vez de ampliar
  el vault global actual.
- [x] Acotar Calendar v1 al calendario secundario creado por la aplicación; no
  pide Drive/Gmail ni lee el calendario personal. Los scopes finales se validan
  con Google Cloud durante `GCON-100`.

**Salida:** cerrada el 2026-09-12. Contrato reusable aprobado en
`.voktty/architecture/CONTRATO_CONEXIONES_EXTERNAS.md`; siguiente fase
`GCON-100`.

### GCON-090 — Credencial interna aislada por tenant

- [x] Extender el aprovisionamiento para generar una identidad y secreto de
  cliente internos únicos por tenant, entregados únicamente a su `.env.crm` y
  verificables por el control plane.
- [x] Guardar en el control plane sólo el verificador/representación cifrada
  necesaria para validar al tenant; eliminar la dependencia del secreto HMAC
  global para los futuros endpoints de integraciones.
- [x] El worker del control plane inyecta la credencial nueva al deploy sólo
  mediante entorno protegido, nunca como argumento de proceso, salida ni job
  persistido. El deploy escribe las variables del tenant una única vez.
- [x] Exigir que `X-CRM-ID`, tenant solicitado y credencial coincidan; rechazar
  nonce repetido, tenant inactivo o cliente revocado. La URL de entrega se
  obtendrá del registro interno, no de una cabecera del tenant.
- [x] Definir rotación y rollback de la credencial sin interrumpir login Google
  ni APIs heredadas de tienda/facturación: el endpoint administrativo reconcilia
  un tenant existente, restaura su `.env.crm` y reinicia la app previa si falla.
  Falta ejecutar el backfill de forma controlada en infraestructura.

**Salida:** el control plane puede atribuir de forma criptográficamente
verificable cada solicitud de integración a un único tenant. Bloquea
`GCON-100`; no expone ni modifica los endpoints HMAC heredados.

### GCON-100 — Broker OAuth de integraciones en Control Plane

- [x] Añadir configuración para cliente OAuth Web separado y callback fijo de
  integraciones; el cliente de identidad permanece intacto. Falta registrar
  los valores reales en Google Cloud.
- [x] Implementar estados PKCE efímeros separados de `google_login_states`,
  con tenant, actor, capacidad, scopes, referencia de finalización, expiración
  y consumo.
- [x] Implementar inicio, callback y canje interno firmado de un payload
  cifrado/transitorio al tenant. El navegador recibe sólo estado final y una
  referencia no secreta.
- [x] Cubrir por prueba focalizada el contrato de callback separado, scopes,
  cliente independiente, retorno derivado del tenant, firma interna y grant
  de un solo uso. El smoke de consentimiento real queda pendiente de entorno.

**Salida de código:** el broker puede completar consentimiento sin que el
control plane retenga tokens de forma duradera ni se altere el login Google
vigente. Pendiente operativo: configurar el cliente OAuth separado y probarlo
en un tenant de prueba antes de habilitar la funcionalidad.

### GCON-200 — Núcleo local de Conexiones

- [ ] Añadir migraciones MySQL y SQLite equivalentes para conexiones, bindings,
  estados de sync y auditoría; aplicar índices por tenant, owner, proveedor y
  estado.
- [ ] Implementar servicio de conexión, cifrado local, rotación/actualización
  de token, revocación, comprobación de scopes y redacción de logs.
- [ ] Reutilizar `IntegrationDispatcher`, `ExternalApiClient`, rate limit y
  `IntegrationLogger`; no adaptar `core_integration_secrets` global sin cubrir
  owner, expiración, scopes y account subject.
- [ ] Publicar permisos y pantallas mínimas: conectar, ver alcance/estado,
  reconectar, revocar y consultar auditoría propia o de tenant según rol.

**Salida:** conexión ficticia y conexión Google real de prueba sobreviven al
reinicio cifradas, aisladas por tenant y revocables sin exponer secretos.

### GCON-300 — Calendar compartido, primera capacidad productiva

- [ ] Permitir elegir una conexión tenant y un calendario remoto explícito.
- [ ] Proyectar eventos CRM hacia Google mediante job idempotente, con binding
  de IDs externo/local, cursor y política de reintentos.
- [ ] Representar errores de autorización, cuota y recurso eliminado; ofrecer
  reconexión y no reintentar indefinidamente.
- [ ] Ejecutar smoke aislado con dos tenants y calendarios distintos; confirmar
  que un tenant no ve, modifica ni reintenta recursos del otro.

**Salida:** CRM → Google Calendar compartido funciona bajo feature flag, con
rollback que desconecta el binding sin eliminar eventos del CRM.

### GCON-400 — Drive por carpeta seleccionada

- [ ] Integrar Picker y `drive.file` o el scope mínimo aprobado; seleccionar y
  guardar sólo carpeta/archivo autorizado.
- [ ] Implementar importación o adjunto dirigido sobre Media core, con límites,
  deduplicación, metadatos de origen y permisos locales.
- [ ] Confirmar UX de propiedad: carpeta compartida tenant frente a conexión
  personal; ninguna exploración o espejo global.

**Salida:** un usuario autorizado adjunta/importa desde un recurso Drive
seleccionado y el contenido queda sujeto a permisos y almacenamiento del CRM.

### GCON-500 — Gmail como adaptador de buzones

- [ ] Resolver antes de código la aprobación Google (scopes restringidos,
  verificación, evaluación de seguridad si aplica) y administración Workspace.
- [ ] Adaptar Gmail a `src/Mail/` y sus hilos/mensajes/adjuntos, distinguiendo
  buzón tenant y buzón personal.
- [ ] Definir sincronización incremental, retención, consentimiento, búsqueda,
  adjuntos y política de envío; no duplicar el modelo de inbox existente.

**Salida:** sólo tras los requisitos externos aprobados, un buzón Gmail se
sincroniza de forma incremental al modelo de correo del CRM con auditoría.

### GCON-600 — Operación, webhooks y salida a producción

- [ ] Añadir renovación de tokens, health checks, backoff, límites, alertas y
  runbook de revocación/incidente.
- [ ] Añadir watches/webhooks por proveedor únicamente donde la capacidad ya
  esté estable; validar firma/token de canal, expiración y renovación.
- [ ] Ejecutar revisión de aislamiento, permisos, secretos, CSP/redirects,
  migraciones fresh/legacy y rollback operacional.
- [ ] Documentar configuración Google Cloud, variables sin valores, rotación y
  soporte para administradores de Google Workspace.

**Salida:** lanzamiento gradual por feature flag y tenant piloto, con métricas,
runbook y reversión comprobada.

## Protocolo de relevo entre sesiones

Antes de terminar cada sesión, actualizar exclusivamente esta sección y la
entrada pertinente de `.voktty/continuity/BITACORA_SESION.md` si se modificó
código. No marcar un checkpoint por inspección: adjuntar evidencia reproducible.

| Campo | Registro que debe quedar |
| --- | --- |
| Checkpoint activo | Identificador `GCON-*`, ítem exacto y porcentaje/estado. |
| Evidencia | Archivos, pruebas, salida relevante y decisión tomada. |
| Cambios pendientes | Rutas sucias propias y ajenas; migraciones aplicadas o no. |
| Riesgos/bloqueos | Credenciales, aprobación Google, decisión de producto o dependencia externa. |
| Siguiente paso exacto | Una acción concreta que pueda iniciar otra sesión sin reinterpretar el plan. |

### Registro de sesiones

| Fecha | Checkpoint | Resultado | Evidencia | Siguiente paso |
| --- | --- | --- | --- | --- |
| 2026-09-12 | Plan creado | Propuesta persistida; sin código ni configuración Google alterados. | Análisis de OAuth actual, control plane, vault y contratos de integraciones. | Ejecutar `GCON-000` y cerrar contrato/alcance. |
| 2026-09-12 | GCON-000 cerrado | Conexiones personales; Calendar secundario creado por NEXGestion; entrada Google sólo desde ese calendario y compartición gobernada por CRM. | `CONTRATO_CONEXIONES_EXTERNAS.md`; `CalendarService` conserva dueño, participantes y visibilidad. | Resolver identidad interna por tenant en `GCON-090`. |
| 2026-09-12 | GCON-090 descubierto | El HMAC actual no liga `X-CRM-ID` al slug solicitado y no puede autorizar entrega de refresh tokens. | `verify_tenant_api_signature()` y `ControlPlaneClient` usan secreto compartido; `tenants` no registra CRM ID. | Diseñar migración y provisioning de credencial por tenant. |
| 2026-09-12 | GCON-090 listo para operación | Nuevos tenants reciben `client_id`/secreto exclusivos; el endpoint administrativo reconcilia los existentes. La firma interna liga cliente y tenant, exige estado activo y rechaza replays. | Migraciones `20260912_0001_tenant_integration_clients.sql` y `20260912_0002_tenant_integration_request_nonces.sql`; pruebas CP/orquestador/ops pendientes de repetir tras el cierre. | Ejecutar el backfill en un tenant de prueba existente y registrar evidencia. |
| 2026-09-12 | GCON-100 implementado localmente | Cliente OAuth y callback de integraciones separados; estados PKCE, grant AES-GCM efímero y canje firmado por tenant/actor/capacidad. | Migración `20260912_0003_google_integration_broker.sql`; `PYTHONPATH=. python tests/test_google_control_auth.py` (45 OK, 1 omitida por falta local de `cryptography`), `py_compile`, `git diff --check` y Graphify. | Construir la persistencia local de conexiones (`GCON-200`); el smoke OAuth real queda como compuerta previa a habilitarlo. |

## Verificación por entrega

- Pruebas focalizadas Python del control plane (`docker/control_plane/tests/`)
  y pruebas PHP/SQLite para servicios, acciones, permisos y migraciones nuevas.
- Prueba de contrato de transporte firmado y de estados/grants de un uso.
- Smoke con al menos dos tenants para demostrar aislamiento de datos y tokens.
- `php -l` sobre PHP modificado, `python -m py_compile` sobre Python modificado,
  `git diff --check` y revisión de rutas/referencias.
- Tras código: `graphify update .` y actualización de los contratos de datos,
  rutas, integración y continuidad afectados.

## Dependencias externas y decisiones bloqueantes

- Cliente OAuth Web adicional y callback exacto configurados en el proyecto
  Google Cloud; pantalla de consentimiento, dominios y URLs de privacidad/términos
  válidos.
- APIs de Calendar, Drive y Gmail se habilitan por capacidad, no en bloque.
- Gmail puede requerir verificación de Google, evaluación de seguridad y
  aprobación del administrador Google Workspace del cliente; no comprometer
  fecha de entrega antes de validar esas condiciones.
- El contrato definitivo de scopes y retención debe pasar revisión de seguridad
  y producto antes de solicitar datos de usuarios reales.
