# whatsapp · WhatsApp Cloud (bandeja integrada en NEXGESTION)

Módulo externo que integra la **WhatsApp Cloud API oficial de Meta** en el CRM con una interfaz
muy cercana a WhatsApp Business Web: lista de chats a la izquierda, hilo en el centro y ficha del
contacto a la derecha. Un equipo pequeño (administradores + agentes) recibe, responde, asigna,
etiqueta y resuelve conversaciones en tiempo real y, desde cualquier chat, crea clientes,
prospectos, tareas, citas, notas y envía formularios.

> No confundir con `whatsapp_bridge` (bridge QR no oficial, producto distinto). Este módulo
> se apoya en el webhook y la API que el CRM ya ofrece para acoplar módulos; la conexión de la
> línea la gestiona ese sistema y el módulo solo la muestra y la usa.

- **Slug:** `whatsapp` · **Versión:** 1.0.0 · vistas con prefijo `wa_` · tablas y helpers con prefijo `wa_`
- **Posición sugerida en el menú:** justo después de Clientes / Prospectos (`order` 160-164)
- **Depende de:** `crm_core` · **Sugiere:** `tasks`, `calendar`, `notes`, `forms`
- **Consume:** `crm_core.clients`, `crm_core.prospects`, `crm_core.ai.context`, `crm_core.notifications`

## Estructura

```text
whatsapp/
├── manifest.json            contrato con el core (5 vistas, 37 acciones, 1 endpoint público, 5 mounts, 2 hooks)
├── BUILD_SPEC.md            especificación interna de construcción
├── views/                   inbox · contactos · etiquetas · dashboard · configuracion
├── actions/                 acciones staff + _guard.php (guard común)
├── includes/                helpers · whatsapp_api · ai_helper · export_helper · ui_common · dashboard_stats
├── public/webhook.php       webhook entrante de la Cloud API (GET verificación + POST eventos)
├── api/provider.php         proveedor `module_api` v1 de lectura para agentes/API keys
├── helpers.php              adaptador `agent_api` v1 (lectura para la API del CRM / scopes)
├── mounts/                  ficha de cliente · ficha de prospecto · icono de barra superior · widget de dashboard · botón de ajustes
├── hooks/                   ai.context.customer · ai.context.prospect
├── help/                    ayuda contextual (help.json, changelog.json y guías .md)
└── db/                      install/uninstall (MySQL + SQLite)
```

## Vistas

| Vista | Fichero | Permisos | Qué hace |
|---|---|---|---|
| `wa_inbox` | `views/inbox.php` | ver, responder, asignar, etiquetar, resolver, notas, gestionar | Bandeja de 3 columnas: chats con pestañas Abiertas · Pendientes · Resueltas · Todas y filtros; hilo con burbujas, estados de entrega, separadores de fecha, mensajes de sistema y notas internas; redactor con Responder / Nota interna, IA y bloqueo de la ventana de 24 h; ficha del contacto con vínculo CRM, acciones rápidas, resumen IA, actividad vinculada, historial y datos de la conversación. |
| `wa_contactos` | `views/contactos.php` | ver, crear, editar, eliminar, gestionar | Todos los números que han conversado: vínculo a cliente/prospecto, etiquetas, fechas, nº de conversaciones, agente habitual y opt-out «No contactar». Búsqueda en tiempo real, filtros, ordenación, paginación (25), acciones por fila y masivas, exportación. |
| `wa_etiquetas` | `views/etiquetas.php` | ver, crear, editar, eliminar | Etiquetas de color (nombre único, descripción, activa) con recuento de conversaciones; al eliminar una en uso se retira de ellas previa confirmación. |
| `wa_dashboard` | `views/dashboard.php` | ver | KPIs del periodo, gráficas (por día, por agente, por etiqueta, por franja horaria), rankings, filtros por periodo/agente/etiqueta, exportación e **Informe IA**. |
| `wa_configuracion` | `views/configuracion.php` | gestionar (solo administradores) | Conexión de la línea y webhook, agentes y roles, automatizaciones, notificaciones, IA y firma. |

La bandeja es una superficie de pantalla completa (tipo chat) y mantiene su propia cabecera;
las otras cuatro vistas montan el hero común del core a través de `wa_shell_open()`
(`includes/ui_common.php`), que además pinta las pestañas del módulo y el flash de acción.

## Acciones

Todas las acciones están declaradas en `manifest.json` con su **vista**, permiso y métodos. El
core resuelve cada acción por el **par (vista, acción)**: un botón solo funciona si postea a la
vista bajo la que la acción está declarada.

| Vista | Acciones |
|---|---|
| `wa_inbox` | `inbox_sync` (GET, sondeo en tiempo real), `inbox_send`, `inbox_retry`, `inbox_note`, `inbox_status`, `inbox_assign`, `inbox_tag`, `inbox_archive`, `inbox_unarchive`, `inbox_mute`, `inbox_new_chat`, `inbox_link_client`, `inbox_create_client`, `inbox_create_prospect`, `inbox_create_task`, `inbox_create_appointment`, `inbox_create_note`, `inbox_task_toggle`, `inbox_send_form`, `inbox_export_chat` (GET), `ai_summary`, `ai_suggest_reply`, `ai_classify` |
| `wa_contactos` | `contacto_save` (alta y edición), `contacto_delete`, `contacto_link` (vincular / desvincular / crear cliente o prospecto), `contacto_bulk` (etiqueta, agente, no contactar, exportar selección), `contacto_export` (GET) |
| `wa_etiquetas` | `etiqueta_save`, `etiqueta_delete` |
| `wa_dashboard` | `dashboard_data` (GET, JSON), `dashboard_export` (GET), `dashboard_ai_report` |
| `wa_configuracion` | `config_save`, `config_test_connection`, `config_agent_save`, `config_agent_delete` |

Contrato: la acción **devuelve un array** (`['ok'=>true,'mensaje'=>…]` o `['ok'=>false,'error'=>…]`)
y es el core quien lo emite como JSON (`ajax=1`) o lo usa como flash al re-renderizar la vista.
Las acciones que sirven ficheros (exportaciones, PDF) emiten su propio cuerpo y terminan.

## Modelo de datos (prefijo `wa_`)

| Tabla | Contenido |
|---|---|
| `wa_contactos` | teléfono E.164 único, nombre, nombre de perfil de WhatsApp, `cliente_id`, `prospecto_id`, `no_contactar`, agente habitual, primera/última vez, nº de conversaciones |
| `wa_conversaciones` | contacto, estado `abierta|pendiente|resuelta`, agente, archivada, silenciada, no leídos, último mensaje (fecha, vista previa, tipo, dirección), `ventana_24h_expira`, primer mensaje, primera respuesta, resuelta en, veces reabierta, resumen IA, intención y sentimiento IA, urgente |
| `wa_mensajes` | conversación, dirección `in|out`, tipo `text|image|document|audio|system|note`, contenido, adjunto, `wa_message_id` único, estado `sending|sent|delivered|read|failed`, motivo de error, agente |
| `wa_etiquetas` / `wa_conversacion_etiquetas` | etiquetas de color y su asignación a conversaciones |
| `wa_tareas` / `wa_citas` / `wa_notas` / `wa_formularios_enviados` | actividad creada desde el chat, ligada a conversación y contacto |
| `wa_agentes` | usuarios del CRM con acceso al módulo: rol `admin|agente|lectura`, ve todas, activo |
| `wa_ajustes` | clave/valor de configuración (conexión, automatizaciones, IA, firma…) |
| `wa_webhook_log` | ids de mensaje ya procesados (deduplicación del webhook) |

Los teléfonos se guardan normalizados (`wa_normalize_phone`, `+34600000000`) y se muestran
siempre legibles (`wa_format_phone`, `+34 600 00 00 00`). El historial de mensajes nunca se
borra: al eliminar un contacto sus conversaciones quedan archivadas.

## Relación con clientes y prospectos

Cada contacto de WhatsApp puede vincularse a un **cliente** (`clients`) o a un **prospecto**
(`prospects`) del core: búsqueda por nombre o teléfono con sugerencia automática cuando el
teléfono coincide, y alta prerrellenada desde el chat o desde Contactos. El módulo inserta
solo las columnas que existen en esas tablas (las detecta en tiempo de ejecución). La ficha
del cliente y la del prospecto muestran un panel «WhatsApp» con las últimas conversaciones y
el botón «Abrir chat» (mounts `client.profile.panels` y `prospect.profile.panels`).

## Límites de integración conocidos (documentados, no inventados)

- **Tareas, citas, notas y formularios**: el core no publica una función para crearlos desde un
  módulo externo, así que el módulo los guarda en sus propias tablas (`wa_tareas`, `wa_citas`,
  `wa_notas`, `wa_formularios_enviados`), ligados al contacto y a la conversación, y los muestra
  en el bloque «Actividad vinculada» de la ficha. Cuando el core exponga esa capacidad bastará
  con sustituir el INSERT en la acción correspondiente.
- **Tiempo real**: el shell no ofrece websockets a los módulos; la bandeja sondea `inbox_sync`
  cada pocos segundos (mensajes nuevos, cambios de estado, asignaciones, notas, presencia
  «X está viendo esta conversación» y «escribiendo…»). Las automatizaciones sin cron
  (auto-cierre, alerta de sin respuesta, aviso de 24 h, fuera de horario) se evalúan de forma
  perezosa en ese mismo sondeo y en la entrada del webhook.
- **Mounts `prospect.profile.panels` y `topbar.icons`**: no aparecen en
  `HOOKS_AND_MOUNTS_CATALOG.md` (capacidad requerida no catalogada). Si el core no los monta, la
  ficha de prospecto y el contador de la barra superior simplemente no aparecen; el resto del
  módulo funciona igual.
- **Plantillas de WhatsApp** (mensajes fuera de la ventana de 24 h) y **envío de adjuntos**:
  fuera del alcance de esta fase (solo recepción de adjuntos).

## Webhook público (`public/webhook.php`, alias `whatsapp/webhook`)

- `GET`: verificación de Meta (`hub.mode`, `hub.verify_token`, `hub.challenge`) contra
  `wa_ajustes.conexion_verify_token`.
- `POST`: eventos de la Cloud API (`entry[].changes[].value.messages[]` con texto, adjuntos,
  nombre de perfil, id y marca de tiempo; `statuses[]` con entregado/leído/fallido).
  Autenticación propia: firma `X-Hub-Signature-256` (HMAC-SHA256 con el App Secret). Si no hay
  App Secret configurado, o la firma no coincide, el endpoint rechaza el procesamiento y deja
  una traza segura; nunca acepta eventos sin verificación. Los mensajes duplicados (mismo id) se ignoran gracias a
  `wa_webhook_log`, y el endpoint responde rápido (200) antes de cualquier trabajo opcional.
- Es autocontenido (carga `db.php`/`helpers.php` del core por sí mismo) y **no** reutiliza el
  guard de las acciones staff. La URL se construye siempre con `app_public_url('whatsapp/webhook')`.

## API del CRM y scopes (`module_api` v1)

El manifiesto conserva `agent_api.version=1` para descubrimiento legacy y declara
`module_api.version=1` como contrato ejecutable. Configuración › API muestra los scopes
`module:whatsapp:conversations:read` y `module:whatsapp:contacts:read` solo si el módulo está
activo. Las operaciones se ejecutan bajo `/api/v1/agent/modules/whatsapp/operations/`.

| Modelo | Listado | Detalle | Filtros |
|---|---|---|---|
| `wa_conversation` | `GET …/operations/list_conversations` | `GET …/operations/read_conversation?id={id}` | `q`, `estado`, `agente_id`, `cliente_id`, `prospecto_id`, `etiqueta_id`, `archivada`, `limit` |
| `wa_contact` | `GET …/operations/list_contacts` | `GET …/operations/read_contact?id={id}` | `q`, `cliente_id`, `prospecto_id`, `no_contactar`, `limit` |

- El proveedor vive en `api/provider.php` y reutiliza `helpers.php`: `whatsapp_agent_list(PDO, filtros, límite)`
  y `whatsapp_agent_read(PDO, id, modelo)`. **Solo lectura**; no se habilita todavía el envío.
- El detalle de conversación incluye etiquetas y los últimos 20 mensajes **sin notas internas**
  (`tipo = note`). El listado excluye archivadas salvo `archivada=1`.
- Cada registro lleva `canonical_url`, `preview_url` (bandeja o contactos) y `ui_visible_in`.
- La autorización (clave de API + scope del módulo) la aplica el core antes de llegar al
  adaptador: este fichero no es un endpoint público ni sustituye al webhook.
- Eventos declarados para agentes: `whatsapp.message.received`, `whatsapp.message.sent`,
  `whatsapp.conversation.assigned`, `whatsapp.conversation.resolved`.

## Notificaciones y automatizaciones

Se usa `core_notify(...)` (con no-op seguro si el core no lo expone): nuevo mensaje en un chat
asignado a otro agente (solo a ese agente y a los administradores), conversación sin responder
más de N minutos (configurable, 30 por defecto), reapertura por el contacto, asignación y
ventana de 24 h a punto de caducar. Auto-asignación (ninguna / primer agente que responde /
reparto rotatorio), auto-cierre tras N días y mensaje fuera de horario (una vez por
conversación) se configuran en Configuración › Automatizaciones. Sonido y contador en el título
de la pestaña («(3) NEXGESTION») se gestionan en el navegador desde la bandeja.

## IA (`includes/ai_helper.php`)

Usa `src/AI/AIEngine.php` del core cuando existe y la IA está activada; si no, degrada a una
heurística local y lo dice en pantalla. Nunca envía nada por sí sola.

| Acción | Entrada | Salida | Efecto |
|---|---|---|---|
| `ai_summary` | `conversacion_id` | resumen 3-4 líneas, intención, sentimiento | guarda el resumen en la conversación |
| `ai_suggest_reply` | `conversacion_id` | texto propuesto en español con el tono configurado | no persiste: el agente lo edita y decide |
| `ai_classify` | `conversacion_id` | intención (ventas, soporte, presupuesto, reclamación, cita, otro), urgente, sentimiento | propone etiqueta; la aplica solo si `ai_auto_etiquetar=1` |
| `dashboard_ai_report` | periodo y filtros | párrafo con volumen, variación, agente destacado, etiquetas en auge, cuello de botella y recomendaciones | no persiste |

Hooks `ai.context.customer` y `ai.context.prospect`: bloque de texto compacto con las últimas
conversaciones, estado, intención detectada y pendientes del contacto vinculado.

## Exportaciones (`includes/export_helper.php`)

`nx_export_emit($formato, $titulo, $cabecera, $filas, $nombreBase, $subtitulo)` acepta `csv`
(UTF-8 con BOM y separador `;`, compatible con Excel en español), `excel` (**XLSX real OOXML**
generado sin dependencias: `wa_xlsx_emit`/`wa_zip_build`; no se sirve HTML con extensión .xls)
y `pdf` (documento imprimible con empresa, fecha y descripción de filtros).
`nx_export_periodo()` resuelve mes / año / rango / filtros actuales.
`wa_export_conversacion_pdf()` genera el PDF de un chat con sus burbujas y, si se pide, las notas internas.

## Permisos y roles

- Permisos granulares por vista en el manifest (grupo del CRM).
- Rol dentro del módulo en `wa_agentes`: **Administrador** (todo: configuración, agentes,
  etiquetas, eliminar/archivar, exportar todo, acciones masivas, dashboard completo),
  **Agente** (ve todas o solo las asignadas según ajuste; responde, asigna, cambia estado y
  etiquetas, crea notas/tareas/citas/clientes/prospectos; exporta solo lo suyo; dashboard con sus
  métricas) y **Solo lectura** (ve bandeja y contactos sin responder ni editar; puede exportar).
  Un usuario no registrado en `wa_agentes` accede como solo lectura hasta que un administrador
  lo dé de alta. `wa_visibility_sql()` aplica la restricción en las consultas.

## Seguridad

Todas las acciones staff pasan por `actions/_guard.php` → `wa_action_bootstrap()`: método HTTP,
Same-Origin en mutaciones, usuario autenticado real, módulo habilitado, acceso del grupo y
permiso granular declarado. Sin el core real (preview) el guard degrada a validar solo el método.
Las credenciales de la Cloud API viven en `wa_ajustes`, nunca en el código, y se muestran
enmascaradas. Los formularios de la interfaz nunca usan `window.confirm`: hay un modal propio
accesible (`waConfirm`, promesa) con foco atrapado y Escape.

## Navegación dentro del shell del CRM

El core envuelve la navegación en `hx-boost` y sirve las vistas en `#main-content`, así que
todo enlace interno empareja `href` con `hx-get … hx-target="#main-content" hx-swap="innerHTML"
hx-push-url="true"` (`wa_nav_attrs()`), los formularios gobernados por JS llevan
`hx-boost="false"`, la navegación por JS usa `waGo()`/`waReload()` y las descargas usan
`hx-boost="false" target="_blank"`. El JS compartido tiene guard **versionado** (`WA_JS`) con
desmontaje de manejadores para sobrevivir a ediciones sin recargar el navegador.

## UIX v2

- Hero: adopted (`views/partials/module_hero.php` vía `wa_shell_open`) en contactos, etiquetas,
  dashboard y configuración; exception en la bandeja (shell de chat a pantalla completa).
- Listados y formularios: compatible (marcado propio alineado con Theme V2/Tailwind del shell,
  sin librerías nuevas).
- Selectores: compatible (`<select>` nativo; `CoreSelect` si el shell lo monta).
- Overlays y feedback: adopted `CorePines.toast`/`copyText` cuando existen, con fallback propio; sin `window.confirm()`.
- Gráficas: adopted `CRMECharts` (`data-crm-chart="echarts"`) con fallback a ECharts raw solo si el runtime no existe.
- Iconos: Lucide (`data-lucide`) con `CoreIcons.mount()` si está disponible.
- Excepciones: el hilo de mensajes y el redactor son un motor de chat propio.

## Instalación y pruebas

1. Copiar la carpeta a `modules/whatsapp/`, instalar y activar en Configuración › Módulos
   (el manifest declara `install_sql_*`/`uninstall_sql_*`), asignar permisos por grupo.
2. Entrar en WhatsApp › Configuración: registrar al primer administrador, pegar Phone Number ID,
   WABA ID, token, App Secret y verify token; registrar en Meta la URL del webhook que muestra
   la pantalla; «Comprobar conexión» y «Enviar mensaje de prueba».
3. Validación recomendada: `php -l` en views/actions/mounts/hooks/public,
   `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`,
   `php scripts/audit_public_aliases.php`.

Para desarrollo existe un harness que imita el despacho del core (vistas por id, acciones por
par vista/acción, alias públicos, SQLite con datos demo); ver `BITACORA.md`.

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Hooks IA (`hooks/ai_context_customer.php`, `hooks/ai_context_prospect.php`): el fichero **devuelve un callable** `(int $id, $collector)` como exige el core (EXTERNAL_DEV_GUIDE §3.1); registra el bloque con `$collector->addBlock()` cuando existe y devuelve el texto plano. Antes hacía `echo`/`return` a nivel de fichero, que el core no recoge. Mismo contenido de negocio.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **1 `<script>` inline marcados con `data-fragment-script`** (patrón HTMX-safe de STACK_CORE_UI.md) en `views/` y `mounts/`.
- `views[].icon` sin guiones (`message-circle` → `inbox`, `bar-chart-2` → `activity`): el normalizador de iconos de vista del core descarta los nombres con guión.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 37 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **179** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php whatsapp`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php whatsapp`.
