# whatsapp — Especificación de construcción (uso interno de agentes)

Módulo NEXGESTION `whatsapp` (WhatsApp Cloud API oficial de Meta — NO confundir con
`whatsapp_bridge`, que es un bridge QR no oficial y un producto distinto). Slug real: `whatsapp`
(el manifest exige `^[a-z0-9_]+$`, por eso no es `WHATSAPP`).

**Ya existen y están validados con `php -l`:** `manifest.json`, `db/install.{mysql,sqlite}.sql`,
`db/uninstall.*.sql`, `actions/_guard.php`, `includes/helpers.php`, `includes/whatsapp_api.php`,
`includes/ai_helper.php`, `includes/export_helper.php`. **Léelos con Read antes de escribir nada** —
no dupliques su lógica, solo consúmelos.

## Contrato de módulo (resumen — el manifest.json es la fuente de verdad)

- Cada acción declarada en `manifest.json` bajo `actions[]` referencia `view` + `file` (en
  `actions/<file>`) + `permission` (`"<view_id>.<permiso>"`) + `methods`. **El core resuelve por el
  PAR (view, action)**: si un botón de una vista dispara una acción que en el manifest está
  declarada bajo OTRA vista, el botón queda mudo (200 pero no pasa nada). No inventes acciones
  nuevas sin decírmelo — usa exactamente los ids/ficheros ya definidos en el manifest para tu parte.
- Contrato de acciones: la acción devuelve un **array** (nunca hace echo). El core lo usa como
  flash HTML si la petición es HTMX/navegador, o lo emite como JSON si es `ajax=1`/fetch. Si la
  acción escribe su propio body (exports, PDF), hace su propio `header()`+echo+`exit` y luego
  `return;` sin array.
- Cabecera obligatoria de cada acción:
  ```php
  <?php
  require_once __DIR__ . '/_guard.php';
  require_once __DIR__ . '/../includes/helpers.php';
  $boot = wa_action_bootstrap(['wa_inbox.responder'], ['POST']); // permisos y métodos según el manifest
  if (!$boot['ok']) { return $boot; }
  global $pdo;
  // ... lógica ...
  return ['ok' => true, 'mensaje' => '...'];
  ```
- Vistas: reciben `$pdo` (PDO global), `$current_user`/`$current_user_id`/`$current_group_id` ya
  resueltos por el core (mismo patrón que `_guard.php` deja en `$GLOBALS`). En preview standalone
  (sin core real) estas globales pueden no existir — las vistas deben usar
  `wa_current_user_id()` (helpers.php, devuelve 0 si no hay sesión) y no asumir que `$pdo` es
  SQLite o MySQL (usar SQL portable; ya usamos `PDO::ATTR_DRIVER_NAME` donde hace falta, ver
  `wa_set_setting()` en helpers.php como ejemplo).
- **No existe `/workspace/router.php`** — no hay preview funcional clicable. Verifica SOLO con
  `php -l` sobre cada fichero que crees, y con lectura cruzada del manifest (pares view/action,
  permisos). No prometas una demo end-to-end.

## Navegación y UI (obligatorio, ver memoria `hxboost-navegacion-modulos`)

- Enlaces internos: `href="router.php?view=wa_x" hx-get="router.php?view=wa_x"
  hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"`.
- Forms de guardado: `hx-post="router.php?view=<view>&action=<action>" hx-target="#main-content"
  hx-swap="innerHTML"`.
- **Nunca `window.confirm`.** Usa un modal propio con patrón promesa (ver ejemplo abajo, cópialo
  y ajústalo con prefijo `wa` en vez de `gr`).
- Cada script de vista lleva guard de versión (constante `WA_JS = 'x.y.z'`) para tolerar que el
  shell del core no recarga entre ediciones — ver patrón en `hxboost-navegacion-modulos` (memoria).
- Iconos: Lucide (`data-lucide="..."`, luego `lucide.createIcons()`); si un icono se alterna con
  `x-show`/Alpine, renderiza los distintos `<i>` ya convertidos y alterna visibilidad, Lucide no
  se puede re-bindear sobre un nodo ya convertido a SVG.
- Colores WhatsApp: verde `#25D366` (acento/salientes), `#128C7E` (cabecera/oscuro), fondo de hilo
  `#e5ded6` o similar clarito, burbuja entrante `#ffffff`, burbuja saliente `#d9fdd3`.
- Todo el texto de interfaz en español.

## Helpers disponibles (léelos, no los reimplementes)

`includes/helpers.php`: `wa_current_user_id()`, `wa_settings($pdo)`, `wa_setting($pdo,$key,$default)`,
`wa_set_setting($pdo,$key,$value)`, `wa_normalize_phone($raw)`, `wa_format_phone($e164)`,
`wa_iniciales($nombre)`, `wa_fecha_relativa($ts)`, `wa_current_agent($pdo,$userId)` (→
`{rol,ve_todas,activo,registrado}`, rol ∈ admin|agente|lectura), `wa_visibility_sql($pdo,$userId,$alias)`
(fragmento SQL+params para restringir conversaciones visibles), `wa_notify(...)`/`wa_notify_admins(...)`
(no-op seguro si el core no expone `core_notify`), `wa_ensure_contacto($pdo,$telefono,$nombrePerfil,$nombre)`,
`wa_ensure_conversacion($pdo,$contactoId,$reabrirSiResuelta=true)`, `wa_system_message($pdo,$convId,$texto)`,
`wa_touch_conversacion($pdo,$convId,$direccion,$tipo,$preview)`, `wa_ventana_24h_abierta($expira)`,
`wa_puede_enviar_ahora($pdo,$convId)`, `wa_dentro_horario($pdo)`.

`includes/whatsapp_api.php`: `wa_api_configurada($pdo)`, `wa_api_send_text($pdo,$telefono,$texto)` →
`{ok,wa_message_id,error}`, `wa_api_send_test($pdo,$telefono)`, `wa_api_verify_signature($pdo,$rawBody,$header)`.

`includes/ai_helper.php`: `wa_ai_available($pdo)`, `wa_ai_resumen_conversacion($pdo,$contacto,$mensajes)`,
`wa_ai_sugerir_respuesta($pdo,$contacto,$mensajes)`, `wa_ai_clasificar($pdo,$mensajes)` →
`{ok,intencion,urgente,sentimiento}`, `wa_ai_informe_periodo($pdo,$kpis)`. Todas degradan a
heurística local si no hay IA — nunca lanzan excepción hacia la vista.

`includes/export_helper.php`: `nx_export_emit($formato,$titulo,$cabecera,$filas,$nombreBase,$subtitulo)`,
`nx_export_periodo($post,$desdeActivo,$hastaActivo)`, `wa_export_conversacion_pdf($titulo,$subtitulo,$mensajesHtml)`.

## Esquema de datos (ver db/install.sqlite.sql para tipos exactos)

`wa_contactos` (telefono único E.164, nombre, nombre_perfil_wa, cliente_id, prospecto_id,
no_contactar, agente_habitual_id, primera_vez, ultima_vez, num_conversaciones) ·
`wa_conversaciones` (contacto_id, estado abierta|pendiente|resuelta, agente_id, archivada,
silenciada, no_leidos, ultimo_mensaje_*, ventana_24h_expira, primera_respuesta_en,
primer_mensaje_en, resuelta_en, reabierta_veces, resumen_ia*, intencion_ia, sentimiento_ia,
urgente) · `wa_mensajes` (conversacion_id, direccion in|out, tipo text|image|document|audio|
system|note, contenido, adjunto_url, adjunto_nombre, wa_message_id único, estado
sending|sent|delivered|read|failed, error_motivo, agente_id, creado_en) · `wa_etiquetas` (nombre
único, color, descripcion, activa) · `wa_conversacion_etiquetas` (conversacion_id, etiqueta_id) ·
`wa_tareas` / `wa_citas` / `wa_notas` (conversacion_id, contacto_id, campos propios) ·
`wa_formularios_enviados` (conversacion_id, nombre_formulario, url, completado, respuesta_url) ·
`wa_agentes` (usuario_id único, rol admin|agente|lectura, ve_todas, activo) · `wa_ajustes`
(clave/valor) · `wa_webhook_log` (wa_message_id+tipo único, para deduplicar inbound).

## Límite de integración conocido (documentar, no inventar)

No existe una función pública documentada del core para crear Tareas/Citas/Notas/Formularios
reales desde un módulo externo. Por eso este módulo **guarda sus propias Tareas/Citas/Notas**
(tablas `wa_tareas`/`wa_citas`/`wa_notas`, arriba) ligadas a la conversación y al contacto, y las
muestra en el panel "Actividad vinculada" — así la función es 100% real y funcional dentro del
módulo, sin inventar una API cruzada que no existe. Documentar esto en el README.

---

Ahora tu parte concreta (ver el mensaje que te ha lanzado con tu asignación exacta de ficheros).
