# Modulo Prueba (descargable)

Carpeta lista para empaquetar como `modulo-prueba.zip`.

## Contenido
- `manifest.json`
- `db/install.mysql.sql`
- `db/install.sqlite.sql`
- `db/uninstall.mysql.sql`
- `db/uninstall.sqlite.sql`
- `views/panel.php`
- `views/admin.php`
- `actions/create_note.php`
- `actions/delete_note.php`
- `mounts/sidebar_link.php`
- `mounts/dashboard_widget.php`
- `mounts/config_button.php`
- `mounts/client_panel.php`

## Instalación rápida
1. Renombra esta carpeta a `modulo_prueba` (si quieres mantener convención exacta del slug).
2. Copia la carpeta en `modules/modulo_prueba/`.
3. En CRM: `Configuración > Módulos > Instalar`.
4. Activa y asigna permisos del view `modulo_prueba_panel`.

## Qué demuestra
- Manifest declarativo completo.
- SQL idempotente mysql/sqlite.
- Acción segura con retorno estándar `['ok'=>bool,'error'=>string|null]`.
- Mounts reales en sidebar, dashboard, settings y ficha de cliente.
