# Contrato de API y webhooks para modulos externos

Estado: medido 2026-09-10. **Sin implementacion iniciada.** No se ha escrito ni
un byte de codigo: este documento es el resultado de una medida en solo lectura,
para poder retomarlo sin repetirla.

Origen: el modulo `whatsapp` se da de baja como soporte del core. En su lugar,
un modulo externo (`modules/whatsapp_cloud/`, el piloto) debe poder **dejarse
gestionar por API** y **recibir webhooks por contrato**, en vez de que el core
sepa de WhatsApp por su nombre.

Regla que gobierna todo el documento: **lo construido aparte se unifica en el
mismo origen**. Casi todo lo que este contrato necesita **ya existe en el
repositorio**, implementado para otro consumidor.

---

## 0. Lo que la medida cambio del encargo

**El core esta mucho menos contaminado de lo que se supuso.** Se buscaron
`whatsapp|wa_|WhatsApp|WA_|wapp|twilio|graph.facebook|wamid|phone_number_id|waba`
fuera de `modules/` y `vendor/`. **Siete rastros en total**, no decenas. Cero
`include`/`require` del core hacia `modules/whatsapp/`. Cero entradas en los dos
`module_catalog.json`. Cero permisos con `whatsapp` en ficheros del core. Cero
canales de notificacion. **Casi todo el soporte de WhatsApp vivia dentro del
modulo, no en el core.**

**La afirmacion "los modulos verticales tienen contrato de API en 5 de 86" es
enganosa** (ver `plan-cliente-escritorio-windows-flutter.md`). Medido: 85
directorios en `modules/`, 82 con `manifest.json`. Y hay **contrato real y
generico en 7 modulos por tres vias distintas**, mas **una excepcion codificada
a mano** disfrazada de contrato. El desglose esta en el bloque 2.

**`sincronizar()` en contexto web no purga "los no-core no habilitados por
defecto"**, como se venia diciendo en sesiones anteriores. El disparador es
`is_enabled` de la fila de alias, no `enabled_by_default`. El efecto neto se
parece, pero el criterio es otro y conviene no repetir la formula equivocada.

---

## 1. Rotura confirmada: el slug no es el directorio

`modules/whatsapp_cloud/manifest.json:2` declara `"slug": "whatsapp"`. El
directorio se llama `whatsapp_cloud`. **Verificado a mano.**

`GestorModulos::normalizarManifestExterno()` (`src/Modulos/GestorModulos.php:4577-4579`)
toma el slug **del manifiesto**, y registra el modulo como `whatsapp` con
`path = modules/whatsapp_cloud`. Todo el resto de la cadena usa `$modulePath`
correctamente... salvo un punto:

```php
// src/Modulos/GestorModulos.php:2520-2522  (verificado en el arbol)
$modulePath = $isCore
    ? $this->rootPath
    : ($this->modulesPath . DIRECTORY_SEPARATOR . $moduleSlug);
```

`resolverAliasPublico()` **reconstruye la ruta desde el slug** en vez de usar el
`path` que el manifiesto ya trae resuelto y validado. Para este modulo da
`modules/whatsapp`, que no existe: `realpath()` devuelve `false`, la funcion
devuelve `null`, y `router.php:277-279` responde
`404 public_route_not_found`.

**Alcance real, dicho con precision.** Durante la medida existia en la raiz un
despachador materializado `whatsapp/webhook/` con `index.php` y
`.nex_public_alias` de esa misma fecha; al verificar despues **ya no estaba**
(otro agente trabaja en esa zona). No se puede afirmar por tanto que el webhook
este caido ahora mismo: lo que si esta confirmado es que **la resolucion fallara
siempre que ese alias vuelva a estar activo**, porque el defecto esta en el
codigo, no en el estado.

**Arreglo correcto**: que `resolverAliasPublico()` use el `path` real del
modulo. Es el **unico** punto del gestor donde se hace esa derivacion fragil, y
corregirlo elimina la clase entera de fallo "el slug no coincide con el
directorio". La alternativa (renombrar el directorio) tapa este caso y deja el
defecto.

Decision abierta: **D0** mas abajo.

Nota lateral medida: `tests/public_dispatcher_purge_guard_test.php:89` espera un
`flota/status/.nex_public_alias` que no existe en el arbol. Deducido comparando
la lista esperada con el `find`, **no ejecutado**.

---

## 2. Los siete rastros del core, con veredicto

| # | fichero:linea | veredicto | que hacer |
|---|---|---|---|
| 1 | `whatsapp/webhook/index.php` (generado, sin seguir por git) | **muerto** | no borrar a mano: es generado. Se corrige con el arreglo del punto 1 |
| 2 | `actions/configuracion/whatsapp_status.php:1-71` | **muerto** | borrar. Es una copia huerfana **y desactualizada** de `modules/whatsapp_bridge/actions/whatsapp_status.php`, que es la que de verdad se usa (`views/status_partial.php:3` hace `require` de la suya). Lee `WSERVER_*`, variables que **ningun `.env.example` define** |
| 3 | `db/migrations/{mysql,sqlite}/20260513_000069_add_whatsapp_inbound_events.sql` | **muerto** | tabla `whatsapp_inbound_events` que **cero ficheros PHP** leen o escriben, en todo el arbol. Es el **tercer** intento del mismo registro de webhooks entrantes (ver bloque 4). Ver **D7** |
| 4 | `src/Modulos/GestorModulos.php:6948` | acoplamiento benigno | `'mail' => ['mail','email','whatsapp','comunic']`, heuristica de icono de sidebar. Al lado hay ~60 acoplamientos por nombre del mismo tipo (`voip`, `fichador`, `inmueble`...). **Quitar solo este seria incoherente**: o se deja, o se aborda el `keywordMap` entero |
| 5 | `views/prospectos.php:1693` | acoplamiento cosmetico | enlace `wa.me/<telefono>`. No depende del modulo ni se rompe sin el. Candidato a punto de montaje `prospect.phone.actions`. Baja prioridad |
| 6 | `views/extracciones.php:1189,1484,1559,1648,1655` | acoplamiento de datos | `whatsapp` como uno de cuatro valores de `contact_channel`. **Es dato del tenant, no integracion**: "contacte por WhatsApp" sigue siendo cierto sin modulo. **Quitar la opcion destruye informacion ya guardada.** Convertir en catalogo abierto conservando el valor |
| 7 | `api/resources/TicketsResource.php:323,347` | **legitimo** | `whatsapp` como una de 8 claves candidatas al extraer un telefono de un JSON de terceros. No es soporte, es tolerancia de nombres. Se queda |

---

## 3. Que hay ya construido (y por que no hay que inventar casi nada)

### 3.1 Ambitos de API: existen, pero sin una sola fuente de verdad

Un ambito es hoy **una cadena `dominio:accion`** en la columna JSON
`api_keys.scopes`. No hay clase, ni registro, ni tipo. Hay **tres listas que
nadie reconcilia**:

1. **La lista de la UI** — `views/configuracion_api.php:1408-1458`, array PHP
   literal con **51 ambitos**. Es la unica enumeracion legible del sistema, y
   **solo alimenta las casillas del formulario de alta**.
2. **La comprobacion por peticion** — `api/Auth.php:90-103`. Cada recurso llama
   `Auth::requireScope($k, 'clients:read')` con **la cadena escrita a mano**.
   Nadie valida que exista.
3. **La tabla de implicaciones** — `src/Agent/AgentScopeResolver.php:11-39`, un
   `match` de 18 casos, con `default => [$scope]`. Documentacion operativa para
   **solo 18** de los 51 en `AgentScopeCatalog.php:14-198`.

Consecuencia medida: un `requireScope($k,'clientes:read')` con errata **no
protesta en ningun sitio**; simplemente devuelve 403 para siempre.

**Y una buena noticia para el diseno**: como `AgentScopeResolver` devuelve
`[$scope]` por defecto, **los ambitos de modulo funcionan hoy sin tocar el
resolvedor**.

### 3.2 Audiencias: cinco, y se clasifican por prefijo de ruta

`api/RouteContractCatalog.php:15-42` define `external`, `agent`, `staff`,
`portal`, `companion`. Lo que las separa en ejecucion es
`api/index.php:161-168`: `staff`, `portal` y `companion` **saltan
`Auth::resolve()` por completo** y cada uno se autentica solo.

**Y hay una cuarta excepcion codificada a mano en ese mismo `if`:**

```php
// api/index.php:164
$isGoogleAdsInboundEndpoint = $method === 'POST' && $requestPath === '/integrations/google-ads/lead';
```

Un webhook de un proveedor concreto, cableado en el `if` de autenticacion.
**Si WhatsApp se resuelve asi, sera la segunda excepcion, y la tercera vendra
sola.** Ese es el argumento central de este plan.

### 3.3 Claves de API

Tabla `api_keys` (`db/migrations/mysql/20260427_000011_create_api_tables.sql:2-15`
+ `20260428_000019` + `20260501_000053`). Generacion `crm_` + 32 hex
(`api/Auth.php:130-139`), se guarda `sha256` y prefijo de 8; **la clave en claro
no se persiste**. UI completa en `views/configuracion_api.php`.

**`api_keys` NO tiene `group_id`.** El tenant se deriva de
`api_keys.user_id -> users.group_id`, mediante un `groupIdForActor()`
**duplicado literalmente** en `CommercialDocumentService.php:1178-1186` y
`ExpenseService.php:18-27`, y **solo lo llaman los recursos que se acordaron**.
Ver **D1**.

**Limite de peticiones** (`api/RateLimit.php`, cifras en `api/index.php:190-197`):
60/min por clave, 180/min por IP, ventana deslizante sobre `app_cache()`.
Rutas publicas: cubo aparte en `router.php:284-319`, **180 lectura / 30
escritura** por minuto.

**Auditoria** (`api/RequestContext.php:66-103`): se escribe toda peticion con
API key valida. **Agujero medido**: la guarda de `:68` sale si `apiKey['id'] <= 0`,
y `api/index.php:166` inicializa exactamente eso para staff, portal, companion y
el inbound de Google Ads. **Esas cuatro audiencias no se auditan jamas.** Ver **D6**.

### 3.4 Contratos de modulo: hay tres buenos y una excepcion disfrazada

| clave | modulos | lo lee el core | despacha rutas |
|---|---|---|---|
| `staff_mobile` | **5** (`energia`, `captacion_vehiculos`, `fichador`, `work_reports`, `taller_reparaciones`) | si, `GestorModulos.php:4866` | si — `/staff/modules/{slug}/{operation}` |
| `portal_mobile` | 1 (`energia`) | si, `:4958` | si — `/portal/modules/{slug}/{operation}` |
| `companion_api` | 1 (`informatica_ti`) | si, `:4815` | si — `/companion/modules/{slug}/{operation}` |
| `agent_api` | 2 (`servicios_recurrentes`, `whatsapp_cloud`) | **NO por GestorModulos** | **NO** |
| `public_endpoints` | 55 | si, `:5541` | si, pero es HTML publico |

El mecanismo de las tres primeras es **bueno y es el patron a copiar**:
manifiesto declara `{version, adapter, operations[]}` -> `normalizarContrato*()`
valida y contiene la ruta dentro del modulo -> `resolverOperacion*()`
(`:2181` staff, `:2226` portal, `:2253` companion) comprueba habilitado +
operacion + metodo + permiso -> un `Resource` generico hace `require` del
adaptador -> **una ruta generica con `{slug}` como parametro**.

**Rigor desigual, importante para elegir cual copiar:**
- **`staff_mobile` es el unico con permisos** (`:2193-2210`: modulo habilitado +
  `puedeAccederModulo` + `tienePermiso` del contrato **y** de cada operacion).
- `portal_mobile` (`:2234`) solo exige que el modulo este habilitado.
- `companion_api` (`:2265-2267`) idem, y el comentario lo dice: *"la identidad
  del dispositivo se valida en el adapter"*. **El core no autentica nada.**

**`agent_api` es la excepcion.** Esta declarado en 2 manifiestos, **validado**
por `scripts/validate_module_manifests.php:421-462`, y leido por
`AgentManifestRegistry.php:2013-2075` **solo para documentacion**. Pero **no
aparece** en el array que devuelve `normalizarManifestExterno()`
(`GestorModulos.php:4795-4800` lista las otras tres). El despacho real es:

```php
// src/Agent/AgentWorkspaceService.php:324-327
return match ($moduleSlug . ':' . $model) {
    'servicios_recurrentes:recurrent_service' => $this->serviciosRecurrentesRecords($filters, $limit),
    default => null,
};
```

Un `match` con **un caso a mano**, y el adaptador invocado por **nombre de
funcion global literal** (`servicios_recurrentes_agent_list`,
`AgentWorkspaceService.php:2172,2176,2199,2203`).

**Consecuencia para el piloto**: `whatsapp_cloud` declaro `agent_api`
(`manifest.json:463-553`) y **escribio el adaptador entero** (`helpers.php`,
`whatsapp_agent_list`/`whatsapp_agent_read`, ~300 lineas con joins, etiquetas por
lote y ventana de 24 h). Sus cuatro `read_endpoints` apuntan a
`/api/v1/agent/modules/whatsapp/records?model=wa_conversation`, que cae en el
`default => null` -> 404. **Ese codigo esta muerto al nacer.** Y la cabecera del
fichero (`helpers.php:10-13`) afirma *"la autorizacion (API key + scope del
modulo) la aplica el core antes de llegar aqui"*: **falso, no existe tal cosa**.

### 3.5 Webhooks: el core ya tiene casi todo

**Salientes — completo y maduro.**
`src/Webhook/CoreWebhookService.php:11-40` cataloga **30 eventos** en
`EVENT_LABELS` (constante PHP **cerrada**), `allowedEventNames()` (`:48`) es la
lista blanca de `WebhooksResource::store()` (`:87-90`).
`src/Webhook/WebhookDispatcher.php` aporta firma HMAC
(`'sha256=' . hash_hmac('sha256', $payload, $secret)`, `:123`, `:182`), cabeceras
`X-CRM-Event`/`X-CRM-Delivery`/`X-CRM-Signature` (`:137-139`), timeout 10 s,
**reintentos `[300, 1800, 7200]` con maximo 3** (`:208-211`) y **cortacircuitos**
(`:232` `canDeliverEndpoint()`, `:266` `updateCircuitBreakerState()`). Tablas
`webhook_endpoints` y `webhook_deliveries`. Secreto de 64 caracteres mostrado
**una sola vez** en el alta (`WebhooksResource:92,108,110`).

**Entrantes — existe uno generico y nadie se acuerda de el.**
`api/resources/InboundResource.php` implementa, ya hecho:

- verificacion HMAC-SHA256 con `hash_equals` (`:522-538`) y **fallo cerrado sin
  secreto** (`:525-527`);
- **limite de tamano** con 413 (`:213-216`, `:596-604`);
- **idempotencia** por `X-Idempotency-Key`, devolviendo el resultado anterior
  con `deduplicated: true` (`:217-249`, `:540-561`);
- **registro de todo**, incluidos ignorados y fallidos, con hash del payload
  (`:481-502`);
- lista blanca de campos por entidad destino (`:563-575`).

Tablas `webhook_inbound_mappings` (con `require_signature` y `signing_secret`) e
`inbound_events_log`.

**Sus dos limitaciones son exactamente lo que hay que resolver:**
1. exige el ambito `inbound:write` (`:205`) — o sea una API key del CRM, que
   Meta no va a mandar. Sirve para n8n o Zapier, no para un proveedor;
2. `target_entity` esta cerrado a `prospect`/`client`/`task`. **Un modulo no
   puede ser destino.**

### 3.6 Despachadores publicos: el mecanismo, y lo que NO aporta

Ciclo completo: manifiesto `public_endpoints[]` ->
`normalizarPublicEndpoints()` (`GestorModulos.php:5541-5601`) ->
`sincronizarExposicionesPublicasDesdeManifiestos()` (`:2802-2984`, upsert en
`public_route_aliases`) -> `sincronizarDispatchersPublicos()` (`:2557-2612`,
escribe `<alias>/index.php` + `.nex_public_alias` en la **raiz del CRM**) ->
peticion entrante `router.php:242-279` -> `resolverAliasPublico()` (`:2467-2551`)
-> `router.php:281-333` `include` del fichero.

Detalles que conviene no perder:
- La tabla `public_route_aliases` se crea en **`db.php:226-243`**, no en
  `db/migrations/`. **Sin `group_id`**: un alias es global al tenant.
- `resolverAliasPublico()` llama a `sincronizar()` (`:2477`): **cada peticion
  publica sincroniza**.
- La purga es conservadora: `eliminarDispatcherPublicoGestionado()` (`:2754-2800`)
  **aborta si hay cualquier fichero** que no sea el `index.php` y el marcador.
  El alias se lee **del contenido del marcador**, no del nombre del directorio.
- `puedePurgarDispatchersPublicos()` (`:2636-2645`) tiene dos guardas, y el
  comentario de `:2614-2635` explica por que con una honestidad util: *"la purga
  borra ficheros del repositorio, y durante el desarrollo llego a hacerlo cuatro
  veces por ejecutarse desde scripts que solo querian leer"*. Guarda 1: lista
  vacia es ambiguo (puede ser otra base) y confundirlo borra todo. Guarda 2:
  fuera de peticion web no se toca el sistema de ficheros.
- **Habilitar o deshabilitar un modulo por la UI reescribe el arbol de ficheros
  del CRM.** Esa es la razon real de la regla de no instanciar `GestorModulos`
  con `rootPath` en la raiz del repositorio.

**Claves reales del manifiesto: solo siete** — `id`, `title`, `file` (obligatorio
bajo `public/`), `methods`, `suggested_alias`, `iframe_enabled`, `iframe_height`.

**No existe ninguna clave para firma, secreto, autenticacion, limite de tamano,
alcance de tenant, tipo de evento ni verificacion de origen. El vocabulario de
seguridad de un webhook entrante es literalmente inexpresable en el manifiesto
de hoy.**

**Lo que el core aporta a un `public/*.php`:** filtro de metodo (405), limite de
frecuencia, bloqueo de iframe, la constante `CRM_PUBLIC_ROUTE_CONTEXT`, y
contencion de ruta. **Nada mas.** No hay firma, ni secreto, ni origen, ni
anti-reenvio, ni **limite de tamano del cuerpo** (el limite es de *frecuencia*:
un POST de 200 MB pasa entero), ni autenticacion, ni auditoria.
`router.php:329` hace `include` directo.

### 3.7 La forma a copiar: `custom_fields[]`, no `public_endpoints`

Es el precedente mas reciente y es el correcto:

1. **Un registro propio es el dueno del criterio** —
   `CustomFieldSurfaceRegistry::normalizeManifestKey()` devuelve
   `['surfaces' => [...], 'errors' => [...]]`.
2. **`GestorModulos` lo llama en la carga** (`:5287-5300`, invocado desde
   `:4762-4764`).
3. **El validador hace `require_once` del MISMO fichero y usa la MISMA funcion**
   (`scripts/validate_module_manifests.php:39-47`): *"un validador con reglas
   propias aprobaria superficies que la aplicacion descarta"*.
4. **No falla en silencio** (`:466-471`): *"es la unica clave del manifiesto que
   no falla en silencio, y esa es la gracia"*.
5. **Composicion correcta**: `manifestEntityTypeWhitelist($ownSurfaces)` — una
   superficie mal declarada no habilita los campos que cuelgan de ella.
6. **Alta en `sincronizar()`** (`:308`), con degradacion explicita si falta la
   migracion.

**Contraste**: `normalizarPublicEndpoints()` descarta **en silencio** con
`continue` en siete puntos, el validador **reimplementa** las reglas por su
cuenta, y `obtenerExposicionesPublicas()` (`:1984`, `:2333`) es un **parche a
posteriori** que busca ficheros en `public/` que nadie declaro — precisamente
porque el descarte silencioso los hace invisibles.

---

## 4. Que necesita `whatsapp_cloud`, y las ocho piezas duplicadas

**Un solo endpoint entrante** (`manifest.json:449-462`): id `webhook`, fichero
`public/webhook.php`, `GET`+`POST`, alias `whatsapp/webhook`, iframe desactivado.

- **GET** — verificacion de suscripcion de Meta: `hub.mode`, `hub.verify_token`,
  `hub.challenge` (PHP los recibe con guion bajo). Hay que devolver el challenge
  en texto plano con 200 o Meta no completa la suscripcion.
- **POST** — `X-Hub-Signature-256: sha256=<hmac_sha256(cuerpo_crudo, app_secret)>`.
  **El HMAC es sobre el cuerpo crudo exacto**: cualquier capa que reserialice el
  JSON rompe la firma.

**Siete credenciales** en `wa_ajustes` (`db/install.mysql.sql:162-171`), tabla
clave/valor **global al tenant y sin cifrar**, entre ellas el **token permanente
de Meta** y el **secreto de firma**. El core tiene `APP_CRYPTO_KEY` en
`.env.example` y aqui no se usa.

**Lo que querria exponer** (`manifest.json:463-553`): 3 entidades, 2 modelos de
lectura, 4 endpoints de lectura... y **`actions: []` vacio**. "Dejarse
gestionar" exige escritura (enviar, asignar, etiquetar, resolver) y el modulo
tiene **37 acciones internas** de las que **ninguna** es alcanzable por API.
Ademas declara 4 eventos (`whatsapp.message.received`, `...sent`,
`...conversation.assigned`, `...resolved`) que **no van a ninguna parte**, porque
`EVENT_LABELS` es una constante cerrada.

### Las ocho piezas que el modulo construyo y el core ya tiene

| # | construido aparte | el core ya tiene | veredicto |
|---|---|---|---|
| 1 | verificacion HMAC (`includes/whatsapp_api.php:83-92`) | `InboundResource::verifySignature()` (`:522-538`) | **duplicado y peor**: el modulo hace `return true` si no hay secreto (`:87`); el core falla cerrado (`:525-527`). El modulo se instala con el secreto vacio (`db/install.mysql.sql:169`), asi que **hasta que alguien lo configure, cualquiera puede inyectar mensajes falsos** |
| 2 | anti-reenvio por tabla propia `wa_webhook_log` | `inbound_events_log` + `findByIdempotency()` (`:540-561`) | duplicado |
| 3 | registro de entrantes (solo ids) | `inbound_events_log` (payload, hash, estado, entidad creada) | duplicado y mas pobre. **Con la tabla muerta `whatsapp_inbound_events` son tres intentos del mismo registro** |
| 4 | arranque de `$pdo` (`public/webhook.php:14-45`, 30 lineas, tres estrategias en cascada) | el core ya tiene `$pdo` vivo al hacer el `include` (`router.php:329`) | plomeria innecesaria |
| 5 | verificacion `hub.verify_token` (`:54-72`, con `hash_equals`) | nada | **legitimo del modulo** — pero el *almacenamiento del secreto* no lo es |
| 6 | almacen de secretos sin cifrar ni grupo | `webhook_endpoints.secret`, `signing_secret`, `APP_CRYPTO_KEY` sin usar | deberia darlo el core |
| 7 | adaptador de lectura por **nombre de funcion global** | `staff_mobile`/`portal_mobile`/`companion_api` resuelven **por ruta declarada** | construido contra un contrato que no existe. **Codigo muerto** |
| 8 | `wa_notify`/`wa_notify_admins` (`:311-321`) | el manifiesto declara `consumes: ["crm_core.notifications"]` | **no comprobado** si envuelve al core o lo reimplementa |

Lo que el modulo hace **bien y solo**: `hash_equals` en tiempo constante en los
dos sitios, y responder **200 incluso con firma invalida**, razonado en un
comentario: un 4xx hace que Meta reintente agresivamente y pueda desactivar la
suscripcion. Es la decision correcta.

Lo que le falta: **limite de tamano** (`file_get_contents('php://input')` en
`:82` sin comprobar longitud) y **cualquier nocion de tenant**.

---

## 5. El contrato propuesto

Cuatro claves nuevas de manifiesto, mas un almacen. **Todas nacen con la forma de
`custom_fields[]`** (3.7): un registro dueno del criterio, `GestorModulos` y el
validador llamando a la **misma** funcion, y **ningun descarte silencioso**.

### A. Arreglar la derivacion fragil (prerrequisito, ~1 linea)

`GestorModulos.php:2520-2522` deja de derivar la ruta del slug. Sin esto,
cualquier modulo cuyo directorio no coincida con su slug tiene el webhook roto.

### B. `module_scopes[]` — que el modulo declare que expone

```jsonc
"module_scopes": [{
  "id": "read",                          // ^[a-z0-9_]+$  ->  scope efectivo "<slug>:read"
  "title": "WhatsApp — lectura de conversaciones y contactos",
  "description": "...",                  // alimenta la UI y AgentScopeCatalog
  "implies": ["read"],
  "audiences": ["external", "agent"],    // de RouteContractCatalog::audiences()
  "operations": [{
    "id": "list_conversations",
    "method": "GET",
    "adapter": "api/read.php",           // contenido en el modulo, como staff_mobile
    "permission": "wa_inbox.ver",        // reusa module_group_permissions
    "filters": ["q", "estado", "agente_id", "limit"]
  }]
}]
```

- **Namespace obligatorio `<slug>:<id>`.** Un modulo **no** puede declarar
  `clients:write`. Sin esta regla, cualquier modulo instalable escala privilegios.
- **Una ruta generica**: `/api/v1/modules/{slug}/{operation}`, con un
  `resolverOperacionModulo()` calcado de `resolverOperacionStaffMobile()`
  (`:2193-2210`) — **la variante con permisos**, no la de `companion_api`.
- `Auth::requireScope()` **no cambia**: el ambito es una cadena y
  `AgentScopeResolver` ya devuelve `[$scope]` por defecto.
- `views/configuracion_api.php:1408` pasa de array literal a
  `array_merge($coreScopes, $gestor->obtenerScopesDeModulos())`. **Esto solo ya
  arregla que hoy no exista una fuente de verdad.**

**Esto mata `agent_api` como excepcion**: los dos modulos migran y el `match` de
`AgentWorkspaceService.php:324-327` desaparece.

### C. `webhook_endpoints[]` — entrada de maquinas, distinta de `public_endpoints`

`public_endpoints` esta bien para HTML publico (`cita`, `formularios/form`,
`presupuesto-taller`): **paginas para personas**. Un webhook de proveedor no es
eso, y meterlo por el mismo agujero es lo que ha producido este estado.

```jsonc
"webhook_endpoints": [{
  "id": "meta_cloud",
  "file": "webhooks/meta_cloud.php",     // directorio NUEVO, no public/
  "methods": ["GET", "POST"],
  "alias": "whatsapp/webhook",

  "verification": {                       // el handshake GET, declarativo
    "style": "meta_hub",                  // meta_hub | token_echo | none
    "secret_key": "conexion_verify_token"
  },
  "signature": {
    "required": true,                     // si es true y no hay secreto: NO se procesa
    "algo": "hmac-sha256",
    "header": "X-Hub-Signature-256",
    "prefix": "sha256=",
    "payload": "raw_body",                // raw_body | timestamp.raw_body
    "secret_key": "conexion_app_secret"
  },
  "idempotency": {
    "source": "json_path",
    "path": "entry[].changes[].value.messages[].id",
    "window_hours": 72
  },
  "max_body_bytes": 1048576,
  "response": { "on_reject": 200 },       // la regla de Meta, declarada
  "audit": true
}]
```

- **Se valida** en un `src/Webhook/ModuleWebhookRegistry.php` nuevo, con
  `normalizeManifestKey($json, $slug, $modulePath): array{endpoints, errors}`,
  **copiando literalmente** `CustomFieldSurfaceRegistry`. `GestorModulos` lo
  llama junto a las demas claves (`:4762`); el validador hace `require_once`
  **del mismo fichero** y **saca cada error como ERROR**, no como descarte.
- **Se da de alta** en un paso nuevo de `sincronizar()`, entre `:313` y `:314`,
  con tabla `module_webhook_endpoints` y **reutilizando
  `sincronizarDispatchersPublicos()`** para materializar el despachador: es el
  mismo mecanismo y funciona bien.
- **Se aplica** en `router.php`, **antes** del `include` de `:329`, en este
  orden: limite de tamano (413) -> verificacion GET -> firma HMAC con
  `hash_equals`, **fallo cerrado** -> idempotencia contra `inbound_events_log`
  (respuesta previa si duplicado) -> auditoria -> `include` con `$pdo` y
  contexto ya resueltos.

**Los cuatro primeros pasos ya existen** en `InboundResource`. Extraerlos a un
`src/Webhook/InboundGuard.php` y que **ambos** consumidores lo usen: un dueno del
criterio, dos consumidores, la misma jugada que `CustomFieldSurfaceRegistry`.

### D. `module_events[]` — el cambio de menor coste y mayor efecto

```jsonc
"module_events": [
  {"id": "message.received",     "title": "Mensaje de WhatsApp recibido"},
  {"id": "conversation.resolved","title": "Conversacion resuelta"}
]
```

Evento efectivo `whatsapp.message.received`, mismo namespace obligatorio.
`CoreWebhookService::eventLabels()` pasa de constante cerrada a
`EVENT_LABELS + eventos de modulos instalados`. El modulo emite con
`CoreWebhookService::fire(...)` y **hereda gratis** firma HMAC, reintentos
`[300,1800,7200]`, cortacircuitos y `webhook_deliveries`.

**Una funcion y una constante.**

### E. `module_secrets` — almacen cifrado

`(module_slug, group_id, key, value_encrypted)` con `APP_CRYPTO_KEY`, accesible
por el modulo con un helper del core y por el guardian de webhooks para resolver
`secret_key`. Sustituye a `wa_ajustes` para las siete claves de conexion y
**resuelve de paso el multi-tenant** si se decide **D1**.

### F. Limpieza (bloque 2)

Borrar `actions/configuracion/whatsapp_status.php`. Resolver
`whatsapp_inbound_events` (**D7**). Convertir `contact_channel` en catalogo
abierto **conservando** el valor `whatsapp`. Lo demas se deja.

---

## 6. Decisiones de producto abiertas

**D0 — ¿el slug del manifiesto puede diferir del directorio?** Si se prohibe,
hay que validarlo y renombrar `whatsapp_cloud`. **Criterio propuesto**:
permitirlo y arreglar el core, porque un ZIP se extrae con el nombre que trae y
ya hay logica de copias de seguridad que ensucia el directorio
(`GestorModulos.php:4526-4537`).

**D1 — ¿multi-tenant o mono-tenant en las integraciones?** La mas importante y la
que mas cuesta si se decide tarde. Medido: `api_keys` **sin** `group_id`,
`public_route_aliases` **sin** `group_id`, `webhook_endpoints` filtrado por
`created_by`, `wa_ajustes` global. **Hoy el sistema es de facto mono-tenant en
integraciones.** Si dos grupos necesitan lineas de WhatsApp distintas hay que
meter `group_id` en los tres sitios **y decidir como un webhook entrante
identifica su tenant** (¿alias distinto por grupo? ¿`phone_number_id` del
payload?). No es una decision tecnica.

**D2 — ¿que autentica el core y que el modulo?** `companion_api` sienta el
precedente de "el core no autentica, el adaptador si" (`:2260-2262`).
**Criterio propuesto**: para webhooks entrantes, lo contrario — el core verifica
la firma y el modulo recibe una peticion ya autenticada. Seguir el precedente de
companion repite el fallo abierto de `whatsapp_api.php:87`.

**D3 — sin secreto configurado, ¿que responde el webhook?** Meta desactiva
suscripciones ante 5xx repetidos. **Criterio propuesto**: 200 con acuse **sin
procesar nada** y alerta visible en la UI del modulo — preserva la suscripcion
sin aceptar datos no firmados. Es un compromiso, no una verdad.

**D4 — ¿escritura por API para modulos, o solo lectura primero?** `staff_mobile`
demuestra que se puede con permisos (`:2193-2210`). "Dejarse gestionar" implica
enviar y asignar desde fuera.

**D5 — ¿`public_endpoints` y `webhook_endpoints` conviven?** Hay **55 modulos**
con `public_endpoints`. **Criterio propuesto**: conviven con semanticas
distintas y `whatsapp_cloud` migra su unico endpoint. Absorber los 55 es otra
magnitud.

**D6 — ¿se auditan las audiencias que hoy no se auditan?** Staff, portal,
companion y el inbound de Google Ads son invisibles en la auditoria
(`RequestContext.php:68` + `api/index.php:166`). Hoy es un olvido; con modulos
externos recibiendo webhooks pasaria a ser una decision.

**D7 — `whatsapp_inbound_events`: ¿borrar las migraciones o anadir un `DROP`?**
Depende de si ya se aplico en produccion. **No se pudo determinar** sin mirar la
base.

---

## 7. Orden sugerido

1. **A** — la derivacion fragil (~1 linea). Desbloquea el webhook del piloto.
2. **D** — `module_events[]`. Una funcion y una constante; los 4 eventos del
   piloto empiezan a existir y heredan reintentos y cortacircuitos.
3. **F** parcial — borrar el fichero muerto y decidir **D7**.
4. **C** — `webhook_endpoints[]` + extraer `InboundGuard` de `InboundResource`.
   Es el grueso, y cierra el agujero de seguridad real (firma abierta por
   defecto, sin limite de tamano, sin auditoria).
5. **B** — `module_scopes[]`, y retirar el `match` de `AgentWorkspaceService`.
6. **E** — `module_secrets`, atado a **D1**.

**D1 conviene decidirla antes de C y E**, porque cambia el esquema de las dos.

---

## 8. Lo que no se ha comprobado

- El estado real de `public_route_aliases` en la base: prohibido tocarla. La
  rotura del punto 1 esta medida **sobre el codigo**, no ejecutada.
- Si `whatsapp_inbound_events` esta aplicada en produccion.
- Si `wa_notify`/`wa_notify_admins` envuelven `crm_core.notifications` o lo
  reimplementan.
- No se auditaron los 37 recursos de `api/resources/` uno a uno para el filtrado
  por grupo; el patron se infiere de cinco leidos.
- Los permisos `wa_*` se **infieren** sembrados desde el manifiesto por
  `sincronizarPermisosGrupo()`; no se verifico en base.
- `tests/public_dispatcher_purge_guard_test.php:89` espera un fichero que no
  existe: **deducido**, no ejecutado.
- No se ejecuto `graphify update` ni se escribio codigo.
