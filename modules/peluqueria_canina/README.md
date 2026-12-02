# Módulo `peluqueria_canina`

Módulo externo para gestión de peluquería canina en el CRM:

- Perfiles de mascotas vinculadas a clientes del core.
- Recepción operativa (entrada/salida, estado actual).
- Catálogo de productos y registro de aplicaciones.
- Historial de mascotas atendidas.
- Perfil público por mascota vía URL/QR con acción rápida `Marcar salida`.

## Estructura

- `manifest.json`: definición de vistas, acciones, mounts y permisos.
- `views/`: pantallas del módulo (`gestion_perros`, `recepcion`, `gestion_productos`, `historial`).
- `actions/`: lógica de guardado y operaciones (`save_pet`, `save_product`, `toggle_status`, `apply_product`).
- `mounts/`: integración en sidebar, dashboard y perfil de cliente.
- `db/`: SQL de instalación/desinstalación.
- `db/migrations/`: migraciones versionadas e idempotentes aplicadas por el
  gestor de módulos al instalar o actualizar el paquete.

## Modelo de datos

Tablas principales:

- `peluqueria_canina_perros`
  - `cliente_id` (FK lógica a `clients.id`)
  - `nombre`, `tamano`, `tipo_pelo`, `alergias`, `preferencias`
  - `productos_recomendados`
  - `en_peluqueria` (0/1), `estado`
  - `public_token` (token público para URL/QR)
  - `created_at`, `updated_at`

- `peluqueria_canina_productos`
  - `nombre`, `descripcion`, `precio`, `activo`
  - `created_at`, `updated_at`

- `peluqueria_canina_perro_productos`
  - historial de productos aplicados:
  - `perro_id`, `producto_id`, `notas`, `aplicado_por`, `aplicado_at`

## Vistas

- `peluqueria_perros`:
  - alta/edición de mascotas.
  - listado clicable con modal de detalle completo.
  - contacto del dueño con `tel:` y botón WhatsApp.

- `peluqueria_recepcion`:
  - KPI operativos en tiempo real.
  - mover mascota entrada/salida.
  - registrar producto aplicado.
  - acción por fila: `QR/URL` + `Marcar salida`.

- `peluqueria_productos`:
  - alta y consulta de catálogo de productos.

- `peluqueria_historial`:
  - histórico de mascotas atendidas.
  - búsqueda por mascota/dueño/teléfono.
  - total de aplicaciones y última aplicación.

## Hook en cliente (core)

Mount `client.profile.panels`:

- Panel “Mascotas del Cliente” en ficha 360.
- Lista de mascotas del cliente abierto (`module_mount_client_id`).
- Alta rápida de mascota vinculada al cliente.

## Vista pública por QR/URL

Archivo raíz:

- `public_peluqueria.php`

Flujo:

1. En recepción, botón `QR/URL` genera enlace público por `public_token`.
2. El trabajador escanea/abre el enlace.
3. Se muestra perfil público de la mascota.
4. Botón rápido `Marcar salida` actualiza:
   - `en_peluqueria = 0`
   - `estado = 'finalizado'`

## Permisos

Permisos por vista (prefijo implícito del módulo):

- `peluqueria_recepcion`: `ver`, `gestionar`
- `peluqueria_perros`: `ver`, `crear`, `editar`, `eliminar`
- `peluqueria_productos`: `ver`, `crear`, `editar`, `eliminar`
- `peluqueria_historial`: `ver`

Permisos usados en sidebar/mounts:

- `peluqueria_recepcion.ver`
- `peluqueria_perros.ver`
- `peluqueria_productos.ver`
- `peluqueria_historial.ver`

## Integración de navegación

Sidebar (`sidebar.main`):

- Gestión Mascotas
- Recepción Peluquería
- Productos Peluquería
- Historial Mascotas

Otros mounts:

- `dashboard.widgets`: KPI perros en peluquería.
- `client.profile.panels`: panel de mascotas en ficha cliente.

## Endpoints de acción (router)

- `view=peluqueria_perros&action=save_pet`
- `view=peluqueria_productos&action=save_product`
- `view=peluqueria_recepcion&action=toggle_status`
- `view=peluqueria_recepcion&action=apply_product`

Todos devuelven estructura de resultado compatible con el router del CRM (`ok`, `error/message`, `redirect`).

## Notas técnicas

- Formularios del módulo están adaptados a HTMX (`hx-post`, `hx-target=#main-content`) para evitar recargas duras.
- La migración `20260922_000001_add_public_tokens_and_indexes.sql` mantiene
  compatibilidad de instalaciones existentes (alta de `public_token` e índices
  operativos); ninguna acción, vista o mount ejecuta DDL.
- Se recomienda HTTPS para uso de enlaces públicos y QR en producción.

## Checklist de despliegue

1. Instalar/actualizar módulo.
2. Verificar permisos de grupo.
3. Validar aparición en sidebar.
4. Probar flujo completo:
   - Alta mascota
   - Entrada recepción
   - Generar QR/URL
   - Marcar salida desde vista pública
   - Revisar historial

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`,
  `ui_field_label_classes()`, `ui_badge_classes()`): adopted en todas las
  vistas staff y el mount de cliente. No conserva shims locales de UI.
- Selectores: compatible — `<select>` nativo con clases del shell.
- Overlays y confirmaciones: compatible — modales propios HTMX-safe; sin `window.confirm()`.
- Estados e insignias: adopted con `ui_badge_classes()`.
- Excepciones: ninguna.

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **Sin ficheros de negocio en el paquete:** `tmp/ (capturas de pantalla)` movida a `modules/_legacy_storage/peluqueria_canina/` (reversible). El código ya escribía por `app_module_upload_dir('peluqueria_canina', …)`; la carpeta era resto de seeds/pruebas.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 7 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **35** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Guard con degradación controlada fuera del core:** si no existen `<raíz>/db.php` ni `auth.php` (harness de preview) solo valida el método HTTP; en producción el bloque no se ejecuta.

**Normalización (2026-09-22) — UI staff y runtime de render:**

- Los formularios, botones e insignias de las vistas staff y de
  `client_pets_panel` consumen las primitivas oficiales del core. El auditor
  `audit_module_ui_primitives.php peluqueria_canina` queda en **0 desvíos**.
- Se retiraron los shims de UI y toda ejecución de DDL/conexión ad hoc; el
  gestor de módulos aplica la migración versionada al actualizar el paquete.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- La vista pública bajo `public/` queda fuera del shell y del tema del CRM por
  contrato; las superficies staff no tienen deuda de primitivas.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php peluqueria_canina`.
