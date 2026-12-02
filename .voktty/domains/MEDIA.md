# MEDIA

## Objetivo
Definir el contrato vigente de `Medios` como gestor único de archivos para core y módulos externos.

## Estado vigente (2026-05)
- Driver único: elFinder.
- Legacy eliminado:
  - sin `MEDIA_DRIVER`,
  - sin vista clásica `grid/lista`,
  - sin endpoints `media&action=upload|search|delete`.
- Entrada UI:
  - El icono de Medios del topbar (y el de la cabecera móvil) abre
    `views/partials/media_utility.php` como modal CorePines sobre la vista
    actual, sin cambiar la URL ni el contenido de `#main-content`.
  - `view=media` -> `views/media.php` -> `views/media_elfinder.php` permanece
    para enlaces directos existentes.
- Host embebido:
  - `elfinder_host.php`.
- La utilidad global carga el mismo host elFinder sólo al abrirse por primera
  vez, conserva el iframe al cerrarse y ofrece `Recargar` y `Cerrar`. El modal
  ocupa casi toda la ventana; el permiso `media.ver` gobierna su icono y el
  conector conserva sus comprobaciones de lectura/escritura.
- La vista directa legacy mantiene su modo expandido y sus métricas para no
  romper enlaces guardados. El manifiesto core de `media` declara `menu:false`:
  no aparece en sidebar, Launchpad ni menú móvil.
- Conector:
  - `actions/media/elfinder_connector.php`.
- Los assets dinámicos del host embebido deben usar rutas root-relative de
  `app_path()` y conservar el mismo origen; no se debe fabricar el esquema o
  host con cabeceras del backend, porque TLS puede terminar en un proxy y
  producir URLs `http://` bloqueadas por CSP.
- El explorador conserva el tema Material Dark Blue: toolbar, árbol, área de
  trabajo, iconografía Material y barra de estado deben permanecer en la
  superficie oscura del CRM; el override no debe reintroducir botones blancos
  ni iconos legacy por una hoja CSS ausente.

## Modelo de datos y vínculo
- Persistencia de catálogo: `core_media`.
- Storage físico: `uploads/media`.
- Cuota del tenant: `MEDIA_MAX_STORAGE_BYTES` en `.env.crm` (por defecto `1073741824`, 1 GiB). Mide físicamente `uploads/media`, incluida `.trash` y las miniaturas; otros directorios de `uploads/` quedan fuera por ahora.
- La papelera conserva cuota hasta el vaciado permanente. Sólo el administrador principal del tenant puede vaciarla desde Medios y la acción se audita.
- Vinculación principal de UX: carpeta contextual por entidad.
- Compatibilidad de vínculo ID (cuando haga falta): `action=resolve_from_path` genera/recupera fila en `core_media`.

## Contrato de integración UI
Abrir modal contextual con:

```js
window.coreOpenMediaPicker({
  entityType: 'client',   // client | prospect | task | note | ...
  entityId: 123,
  contextTitle: 'Cliente #123',
  lockContext: true
});
```

Regla:
- Si es gestión contextual, no pedir ni mostrar IDs técnicos al usuario.
- `targetInputId` solo para compatibilidad temporal con formularios que aún guardan `media_id`.
- El selector universal usa `Modal` de `CorePines`: se portaliza a `document.body` al abrirse. Así queda por encima del modal o diálogo que lo invocó, conserva foco, `Escape`, backdrop y el cierre antes de un swap HTMX. Ningún llamador debe recrear un overlay local ni manipular su clase `hidden`.
- Para una acción de fila, usar el trigger declarativo `data-core-media-picker-open="1"` con `data-core-media-entity-type`, `data-core-media-entity-id` y `data-core-media-target-label`. Solo se ofrece en entidades persistentes que ya tienen contexto de Medios; no sustituye adjuntos con almacenamiento contractual propio (correo, conocimiento, firmas o fiscalidad).

## Eventos frontend
- Apertura: `core:media-picker:open`
- Selección: `core:media-picker:selected`
  - `detail.targetInputId`
  - `detail.mediaId`
  - `detail.mediaMeta`

## Rutas core activas de Medios
- `router.php?view=media&action=elfinder_connector`
- `router.php?view=media&action=resolve_from_path`
- `router.php?view=media&action=download&id={media_id}`

## Permisos
- `media.ver`: acceso a Medios.
- `media.crear`: escritura, subida y vinculación.
- Las fotos comerciales de `client` y `prospect` usan `access_scope=entity` y
  se leen por el descargador protegido sólo con `clientes.ver` o
  `prospectos.ver`, respectivamente. No requieren `media.ver`, no se sirven
  desde storage y nunca se convierten en URL pública.

## Convención de carpetas por entidad
Base recomendada:
- `client/{id}`
- `prospect/{id}`
- `task/{id}`
- `note/{id}`

Las rutas físicas mantienen siempre el ID estable. El explorador puede mostrar una etiqueta humana
(`Nombre · #id`, título de tarea/nota/gasto/ticket) sin renombrar el directorio ni alterar enlaces.

La carpeta debe existir al abrir Medios contextual (crear si falta).

## Regla UX obligatoria
- Un único botón `Medios` por entidad, preferentemente en cabecera de ficha.
- Evitar botones de adjunto duplicados dentro de sub-widgets.
- Evitar lenguaje técnico visible (`entity_type`, `entity_id`, `media_id`).

## Regla para módulos externos
- Los módulos deben reutilizar el modal universal de Medios.
- No crear gestores paralelos de archivos dentro del módulo.
- No depender de “assets de fábrica” para operación documental real del cliente.
- No escribir datos en `modules/<slug>` ni `modules_custom/<slug>`: ambos son código sustituible. Para subida operativa usar `app_module_upload_dir('<slug>', '<area>')`, que persiste en `uploads/media/<slug>/<area>`; para documentos de biblioteca/trazabilidad usar `app_media()`.
- La validación obligatoria de módulos incluye `php scripts/audit_module_storage_paths.php`; una ruta local `storage/` o `uploads/` dentro del módulo bloquea la entrega.

## Carga masiva de imagenes en formularios staff
- Para galerias, fotos operativas o lotes de imagenes dentro de formularios staff, la primitive oficial es `CoreFilePond`.
- Contrato base:
  - `input[type="file"][data-core-filepond]`
  - formulario `multipart/form-data`
  - comportamiento por defecto:
    - `storeAsFile=true`
    - `instantUpload=false`
    - sin endpoint async obligatorio
- Capacidades activas:
  - multiple,
  - drag and drop,
  - preview,
  - validacion de tipo/tamano,
  - selfhosted/offline desde `assets/vendor/filepond/*`.
- La CSP core declara `worker-src 'self' blob:` para sus workers de validación
  y previsualización; `blob:` no se abre en `script-src`.
- Regla de arquitectura:
  - `elFinder` sigue siendo la biblioteca documental central y selector contextual.
  - `CoreFilePond` cubre la UX de subida masiva de imagenes embebida en formularios; no sustituye Medios como biblioteca global.

## Avatar comercial de Clientes y Prospectos
- `CommercialIdentity` persiste `avatar_style`, `avatar_seed` y opcionalmente `avatar_media_id`; sin foto la representación es DiceBear determinista.
- `commercial_identity_picker.php` compone los presets persistibles como tarjetas CoreChoice con miniatura DiceBear; Clientes, Prospectos y la ficha reutilizan esa primitive. Un preset no se representa como un select porque su resultado es visual y debe poder compararse antes de guardar.
- La edición reutiliza `views/partials/commercial_identity_form.php`: un único formulario multipart con `CoreFilePond` para Cliente y Prospecto. Una foto se crea siempre con `core_media.entity_type` de la entidad, su ID y `access_scope='entity'`.
- El descargador protegido autoriza esas fotos mediante `clientes.ver` o `prospectos.ver`, según corresponda. `media.ver` no concede acceso por sí solo y no existe URL pública del fichero.
- Elegir un preset o sustituir/quitar la foto actual limpia de forma segura el medio anterior cuando todavía pertenece a esa misma entidad. La conversión Prospecto → Cliente conserva la referencia dentro de su transacción; altas no interactivas (importación, API o automatización) no requieren foto y reciben el fallback determinista.
- La foto admite hasta 5 MB. Si una imagen JPEG, PNG o WebP supera 900 KB, `CommercialIdentityService` la recodifica a WebP y reduce su resolución antes de entregarla a `MediaLibrary`; GIF conserva su fichero para no romper animaciones. Un error de avatar aborta la misma transacción de alta o edición: nunca se confirma una ficha sin la foto solicitada.

## Logo comercial del tenant
- `settings.business_logo_path` admite logos corporativos `SVG` o `PNG` de hasta 5 MB.
- El SVG se valida para impedir scripts; el PNG se comprueba como imagen PNG real antes de persistirse en `uploads/business/`.
- El mismo activo se usa en configuracion, documentos comerciales, PDF de presupuestos y previsualizacion/impresion de facturacion.

## Actualizacion 2026-05-24 (Ideas / Excalidraw libraries offline)
- Se formaliza carpeta de librerias locales para whiteboards:
  - `media/whiteboards-library/*.excalidrawlib`
- Consumo contractual:
  - `GET router.php?view=whiteboards&action=libraries&ajax=1`
  - devuelve listado de librerias locales para inyectarlas en Excalidraw del core.
- Regla operativa:
  - no depender de catalogo remoto de librerias en produccion.
  - cualquier libreria nueva se agrega como archivo local `.excalidrawlib` en esa carpeta.

## Actualizacion 2026-05-27 (contratos firmados y trazabilidad documental)
- `modules/contracts` publica PDF firmado en Medios core como documento contractual oficial.
- Contrato de almacenamiento:
  - `core_media.entity_type='contract'`
  - `core_media.entity_id=<id contrato>`
  - `core_media.original_name='Contrato firmado #<id>.pdf'`
- Contrato de descarga staff:
  - `GET router.php?view=contracts_panel&action=download_signed_pdf&id={contract_id}`.
- Regla de continuidad:
  - la firma del firmante via enlace publico termina siempre en copia PDF persistida en CRM (no solo descarga cliente-side).
