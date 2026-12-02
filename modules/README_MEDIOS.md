# Medios (elFinder) para módulos externos

Esta guía define el estándar oficial para integrar **Medios** en módulos externos.

## 1. Objetivo

- Evitar IDs técnicos de archivos en formularios.
- Trabajar por contexto de negocio (cliente, prospecto, tarea, propuesta, etc.).
- Reutilizar el mismo selector/visor de archivos en todo el CRM.

## 2. Activación del driver

En `.env`:

```env
MEDIA_DRIVER=elfinder
```

Parámetros opcionales de control:

```env
MEDIA_ELFINDER_READONLY=0
MEDIA_MAX_UPLOAD_BYTES=0
MEDIA_MAX_STORAGE_BYTES=0
```

## 3. Modelo recomendado de uso en módulos

### 3.1 Desde una entidad (perfil/vista concreta)

Patrón UX recomendado:

- Un único botón `Medios` en cabecera de la entidad.
- Al pulsar, abrir modal flotante de Medios.
- El modal debe abrir directamente en la carpeta de esa entidad.
- En contexto de entidad: permitir **subir / ver / eliminar**.
- Evitar mostrar campos técnicos al usuario (`entity_type`, `entity_id`, etc.).

### 3.2 Desde la vista general de Medios (sidebar)

- Gestión completa del archivo (mover, renombrar, organizar por carpetas, etc.).
- Es la vista de administración global de documentos.

## 4. Convención de carpetas

Para mantener orden y portabilidad entre módulos:

- Carpeta raíz por módulo: `uploads/media/<slug_modulo>/`
- Subcarpetas funcionales por feature:
  - `uploads/media/<slug_modulo>/templates`
  - `uploads/media/<slug_modulo>/adjuntos`
  - `uploads/media/<slug_modulo>/exportaciones`

Para entidad contextual (si aplica):

- `uploads/media/<entidad>/<id>/`

### IDs físicos y etiquetas humanas en el Finder

La carpeta contextual debe usar siempre un ID estable, incluso cuando la entidad tenga
nombre, título o código comercial:

```text
uploads/media/<entity_type>/<entity_id>/
```

No generar slugs a partir de nombres, ni renombrar la carpeta si la entidad cambia de
nombre. Así se preservan rutas, enlaces, permisos, historial y referencias ya creadas.

El Finder del core puede proyectar una etiqueta humana sin cambiar el directorio físico,
por ejemplo `Ana Morales · #344` para `client/344`. Esa proyección está disponible para
las entidades core registradas (clientes, prospectos, tareas, notas, gastos y tickets).

Si un módulo necesita que sus carpetas contextuales aparezcan con una etiqueta humana en
la vista global de Medios:

1. usar una carpeta estable `<entity_type>/<id>` y documentarla en el `README.md` del módulo;
2. no implementar una traducción visual, slug o rename dentro del módulo;
3. solicitar al mantenedor del core el registro de `entity_type`, tabla/fuente de título y
   permiso de lectura en `App\\Media\\MediaFolderLabelResolver`.

El módulo puede funcionar y almacenar archivos antes de ese registro: mientras tanto el
Finder mostrará el ID físico. La adaptación se realiza una vez en el core porque el
explorador es común a todos los módulos.

### Regla de persistencia obligatoria

El árbol `modules/<slug>` y, en producción, `modules_custom/<slug>` contienen código reemplazable. **No son almacenamiento de datos**: una actualización del CRM o una promoción ZIP puede sustituirlos por completo.

- Para una subida operativa propia del módulo, usar `app_module_upload_dir('<slug>', '<area>')`; devuelve y crea una carpeta bajo `uploads/media/<slug>/<area>`.
- Para documentos que deban aparecer en la mediateca, permisos o trazabilidad del core, usar `app_media()` y registrar el archivo en `core_media`.
- No crear ni escribir `storage/` o `uploads/` dentro del directorio del módulo. Las rutas históricas se conservan solo como compatibilidad de lectura durante la transición.
- Un ZIP actualizado preserva de forma automática los directorios heredados `storage/` y `uploads/` en `uploads/media/<slug>/`; no usar ese mecanismo para datos nuevos.

Antes de entregar un módulo ejecutar:

```bash
php scripts/audit_module_storage_paths.php
php scripts/validate_module_manifests.php
```

En una instalación que todavía tenga datos heredados dentro de `modules/`, ejecutar antes de actualizar el core:

```bash
php scripts/migrate_legacy_module_storage.php
php scripts/migrate_legacy_module_storage.php --apply
```

El primer comando es un *dry-run*. La migración copia, no borra, por lo que permite validar los datos antes de retirar el árbol antiguo.

Regla de core (autónoma):

- El core no requiere whitelist por módulo.
- Cualquier `entity_type` válido abre en `uploads/media/<entity_type>/<entity_id>/`.
- Formato válido de `entity_type`: `^[a-z0-9_]+$`.

Ejemplos:

- `uploads/media/clientes/349/`
- `uploads/media/prospectos/120/`
- `uploads/media/tareas/88/`
- `uploads/media/contract/15/`
- `uploads/media/mi_modulo_pedido/52/` (estable; la etiqueta visible se registra en core si se requiere)

## 5. Creación perezosa (lazy) de carpeta

Regla:

- Si la carpeta destino no existe al abrir Medios, crearla automáticamente antes de renderizar.

Beneficio:

- Evita errores de primera ejecución y deja el flujo listo para usuario final.

## 6. Indexación en `core_media`

Si el módulo consume archivos por consultas SQL (listas de plantillas, PDFs, etc.):

- Asegurar indexación en `core_media` de la carpeta de trabajo.
- Persistir al menos:
  - `filename`
  - `path`
  - `mime_type`
  - `access_scope`

Buenas prácticas:

- Reindexar bajo demanda al entrar en la vista.
- No asumir que todos los archivos ya existen en DB.

## 7. Tipos permitidos

La validación efectiva la hace el conector de Medios.
Los módulos deben respetar el contrato funcional:

- Multimedia (imagen/audio/video)
- Documentos
- HTML (cuando aplique, por ejemplo plantillas)

## 8. Integración mínima esperada para un módulo nuevo

Checklist:

- Botón contextual `Medios` (modal flotante).
- Carpeta de trabajo definida y documentada.
- Creación automática de carpeta si no existe.
- Lectura de archivos desde Medios (no desde assets internos del módulo para contenido de usuario).
- Textos sin tecnicismos para usuario final.

## 9. Anti-patrones (evitar)

- Pedir al usuario “ID de archivo”.
- Exponer campos internos de vinculación en UI.
- Duplicar un gestor de archivos propio dentro del módulo.
- Guardar contenido de usuario como “fichero fijo” dentro del código del módulo.
