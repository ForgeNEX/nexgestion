# Modulo Chat Interno

Modulo externo para comunicacion interna entre trabajadores con UX estilo mensajeria clasica web.

## Objetivo funcional

- Chat 1:1 entre usuarios (`DM`) con ventanas flotantes minimizables en la parte inferior.
- Canales por grupo para conversacion de equipo.
- Board de anuncios por grupo con comentarios y reacciones.
- Moderacion de anuncios por permiso (fijar, editar, borrar).
- Presencia online basada en sesiones activas del core.
- Notificaciones in-app usando `notifications` del core.

## Alcance actual (v0.1.0)

- Incluido:
  - DM 1:1.
  - Canales por grupo.
  - Board de anuncios con comentarios y like.
  - Contadores de no leidos en contactos/canales (dentro del hub).
  - Icono de acceso rapido en topbar.
- No incluido aun:
  - Adjuntos de archivos en mensajes.
  - Llamadas/voz/video.
  - Edicion o borrado de mensajes DM/canal.
  - SSE/WebSocket dedicado del modulo.

## Estructura del modulo

```text
modules/chat_interno/
├── manifest.json
├── actions/
│   ├── _common.php
│   ├── open_dm.php
│   ├── send_dm.php
│   ├── send_channel_message.php
│   ├── create_announcement.php
│   ├── comment_announcement.php
│   ├── react_announcement.php
│   ├── update_announcement.php
│   ├── delete_announcement.php
│   └── toggle_pin_announcement.php
├── views/
│   ├── hub.php
│   └── api.php
├── mounts/
│   └── topbar_chat_icon.php
├── db/
│   ├── install.mysql.sql
│   ├── install.sqlite.sql
│   ├── uninstall.mysql.sql
│   └── uninstall.sqlite.sql
└── help/
    ├── help.json
    └── changelog.json
```

## Vistas

- `chat_interno_hub`
  - Vista principal del modulo.
  - Renderiza contactos, canales, board y ventanas de chat inferiores.
- `chat_interno_api`
  - Vista interna JSON para refresco de datos.
  - Modos soportados: `snapshot`, `conversation`, `channel_messages`, `announcements`, `announcement_comments`.

## Acciones

- `open_dm`
  - Crea (si no existe) o recupera la conversacion DM entre 2 usuarios.
- `send_dm`
  - Publica mensaje en DM y notifica al receptor.
- `send_channel_message`
  - Publica mensaje en canal permitido por grupo.
- `create_announcement`
  - Publica anuncio en board del grupo y notifica al grupo.
- `comment_announcement`
  - Comenta anuncio y notifica al autor del anuncio.
- `react_announcement`
  - Toggle de reaccion (like).
- `update_announcement`
  - Edita anuncio (moderacion).
- `delete_announcement`
  - Elimina anuncio (moderacion).
- `toggle_pin_announcement`
  - Fija/desfija anuncio (moderacion).

## Permisos

- `chat_interno_hub.ver`
- `chat_interno_hub.dm`
- `chat_interno_hub.canales`
- `chat_interno_hub.anuncios_ver`
- `chat_interno_hub.anuncios_crear`
- `chat_interno_hub.anuncios_moderar`

Recomendacion minima:
- comerciales/operativos: `ver`, `dm`, `canales`, `anuncios_ver`.
- coordinacion/lideres: + `anuncios_crear`.
- administradores/comunicacion: + `anuncios_moderar`.

## Modelo de datos

- `mod_chat_channels`
  - Catalogo de canales por grupo.
  - Flag `is_announcement_board` para separar canales de board.
- `mod_chat_conversations`
  - Conversaciones `dm` o `channel`.
- `mod_chat_participants`
  - Participantes por conversacion.
  - Guarda `last_read_message_id` para no leidos.
- `mod_chat_messages`
  - Mensajes de chat (DM/canal).
- `mod_chat_announcements`
  - Publicaciones del board.
- `mod_chat_announcement_comments`
  - Comentarios sobre anuncios.
- `mod_chat_announcement_reactions`
  - Reacciones (like) por usuario.

## Integraciones con core

- Identidad y segmentacion:
  - `users`
  - `groups`
  - `users.group_id`
- Presencia:
  - `active_sessions` (online si `last_seen_at` <= 5 min y no expirada).
- Notificaciones:
  - `notifications` (via `core_notify` si existe, fallback a insercion SQL).
- Topbar:
  - mount en `topbar.icons` con acceso rapido al hub.

## Semillas iniciales

En instalacion se crean automaticamente, por cada grupo existente:
- `General - <grupo>`
- `Anuncios - <grupo>`

## Contratos de ruta interna

- Vista:
  - `router.php?view=chat_interno_hub`
  - `router.php?view=chat_interno_api&mode=<modo>`
- Acciones:
  - `router.php?view=chat_interno_hub&action=<accion>`

## Operacion y pruebas manuales

1. Instalar y activar modulo desde `Ajustes > Modulos`.
2. Asignar permisos por grupo.
3. Abrir `Chat Interno`.
4. Probar:
   - abrir DM y enviar mensaje,
   - minimizar/restaurar ventana DM,
   - publicar en canal,
   - crear anuncio + comentar + like,
   - moderar anuncio con usuario que tenga permiso.

## Troubleshooting

- Error `403` en rutas del modulo:
  - revisar permisos del grupo en `module_group_access` y `module_group_permissions`.
- `Unexpected token '<'` en frontend:
  - suele indicar respuesta HTML/errores de permiso en llamada esperada como JSON.
  - validar sesion activa y permisos `chat_interno_*`.
- Contactos en `0 online`:
  - validar que `active_sessions` se actualiza para usuarios conectados.
- Consola con errores por fragmentos HTMX:
  - recarga dura (`Ctrl+F5`) tras cambios de scripts del modulo.
