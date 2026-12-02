# Module Store

Servicio Flask para catálogo de módulos + instalación remota desde CRM.

## Estado actual
El store central gestiona plugins y temas para NEXGestión. Incluye catálogo público,
flujo de desarrolladores, revisión manual por admin, cuentas internas del store,
protección anti-bots y descarga segura de paquetes.

Persistencia actual:
- MariaDB para catálogo, cuentas, submissions, licencias, registros y categorías.
- Disco para ZIPs, portadas, capturas y assets públicos.

## Endpoints
- `GET /api/v1/health`
- `GET /api/v1/catalog`
- `POST /api/v1/install-token`
- `GET /api/v1/download`
- `POST /api/v1/admin/publish` (requiere `X-STORE-ADMIN-TOKEN`)

## UI pública
- Home del store: `/`
- Plugins: por host `plugins.nexgestion.es` o `?type=plugin`
- Temas: por host `themes.nexgestion.es` o `?type=theme`
- Login: `/login`
- Registro: `/register`
- Biblioteca del usuario: `/library`
- Panel de desarrollador: `/publisher`
- Envío de plugin/tema: `/publisher/submit`

El pie público usa vínculos oficiales:
- Documentación: `https://www.nexgestion.es/index.php?page=docs-ext`
- Comunidad: `https://www.forgenex.com/comunidad`
- Términos: `https://www.forgenex.com/terminos-del-servicio`
- Privacidad: `https://www.forgenex.com/politicas-de-privacidad`
- Cookies: `https://www.forgenex.com/politicas-de-cookies`

## Cuentas del store
Las cuentas del store viven en MariaDB.

Roles soportados:
- `client`: usuario comprador/cliente.
- `developer`: usuario que puede publicar plugins o temas.
- `admin`: usuario con acceso administrativo.

Estados soportados:
- `active`: puede iniciar sesión.
- `pending`: cuenta pendiente de confirmación o revisión.
- `disabled`: cuenta bloqueada.

El admin raíz se define en la instalación inicial de Store mediante `python ops.py store install`.
Esos valores quedan persistidos en MariaDB y no deben redefinirse en cada refresh.
La instalación marca `STORE_INITIALIZED=1` en `store/.env` para que el runner distinga instalación inicial de mantenimiento.

Si no existe una cuenta `system_admin`, se crea automáticamente en el primer arranque con credenciales válidas.
Esa cuenta no se puede eliminar ni degradar desde el panel.

## Panel admin
Ruta: `/admin`

Funciones actuales:
- Ver cuentas del store.
- Filtrar cuentas por texto, rol, grupo y estado.
- Crear cuentas manualmente.
- Editar nombre, email, contraseña, rol, grupo y estado.
- Aplicar cambios rápidos de rol, grupo y estado.
- Eliminar cuentas no raíz.
- Revisar envíos pendientes de desarrolladores.
- Aprobar o rechazar envíos.
- Ver publicaciones de un desarrollador desde la columna `Publicaciones`.

## Publicaciones de desarrolladores
Ruta: `/admin/users/<user_id>/modules`

Desde esa vista el admin puede:
- Ver plugins/temas publicados por una cuenta de desarrollador.
- Buscar por nombre o slug.
- Filtrar por tipo: `plugin` o `theme`.
- Filtrar por visibilidad: `published` u `hidden`.
- Ver contadores de total, publicados y ocultos.
- Cambiar visibilidad:
  - `published`: visible en catálogo público y API.
  - `hidden`: oculto del catálogo público y de instalación.
- Eliminar un módulo del catálogo.

Eliminar un módulo desde esta vista lo quita del catálogo SQL.
No borra paquetes ZIP ni assets ya subidos en disco.

## Publicar módulo
1. Copia el ZIP a `<STORE_DATA_PATH>/packages/<slug>/<archivo>.zip`
2. Calcula SHA256 del ZIP
3. Publica metadata al catálogo:

```bash
curl -X POST "http://127.0.0.1:8091/api/v1/admin/publish" \
  -H "Content-Type: application/json" \
  -H "X-STORE-ADMIN-TOKEN: $STORE_ADMIN_TOKEN" \
  -d '{
    "module": {
      "slug": "time_tracker",
      "name": "Time Tracker",
      "description": "Seguimiento de tiempo con panel e historial.",
      "cover_image_url": "https://cdn.tu-dominio.com/mods/time_tracker/cover.jpg",
      "gallery": [
        "https://cdn.tu-dominio.com/mods/time_tracker/1.jpg",
        "https://cdn.tu-dominio.com/mods/time_tracker/2.jpg"
      ],
      "versions": [
        {
          "version": "1.2.0",
          "package_path": "time_tracker/time_tracker-1.2.0.zip",
          "sha256": "REEMPLAZAR_SHA256"
        }
      ]
    }
  }'
```

## Variables relevantes CRM
En `.env` de tenant/core:
- `MODULE_STORE_ENABLED=1`
- `MODULE_STORE_URL=http://module_store:8091` (o URL pública)
- `MODULE_STORE_TIMEOUT=10`
- `MODULE_STORE_CRM_ID=<tenant-id>`
- `MODULE_STORE_SHARED_SECRET=<mismo secret del store>`

## Protección recomendada del registro
Para endurecer el alta pública del store, el servicio ya soporta:
- `STORE_TURNSTILE_SITE_KEY`
- `STORE_TURNSTILE_SECRET_KEY`
- `STORE_REGISTER_MIN_SECONDS`
- `STORE_VERIFY_CODE_TTL`

Flujo actual:
- honeypot oculto
- tiempo mínimo de formulario
- Turnstile
- alta en estado `pending`
- confirmación por código enviado por email

Turnstile se aplica en:
- Registro.
- Login.

Si las claves están vacías, el widget no se muestra y la validación queda desactivada.
Para verlo en producción hay que definir las variables en `docker/store/.env`
y reconstruir/reiniciar el contenedor.

## Datos persistentes
El servicio usa dos capas persistentes:

- MariaDB para estado lógico del store.
- `/data` para paquetes, portadas, capturas y ficheros públicos.

La instalación unificada con `ops.py` reubica `/data` fuera del directorio sincronizado para evitar pérdida de ficheros al reemplazar el proyecto.

Archivos relevantes:
- `data/packages/`: paquetes ZIP.
- `data/public/`: portadas, capturas y assets públicos.

## Validación rápida
```bash
python -m py_compile docker/module_store/app.py
```

## Reinicio tras cambios
Desde el servidor:
```bash
python ops.py store refresh --build
```
