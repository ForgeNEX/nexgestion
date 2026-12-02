# Medios (elFinder)

## Objetivo
`Medios` es el gestor único de archivos del CRM.
Desde cualquier entidad (Cliente, Prospecto, Tarea, Nota, etc.) se abre un modal flotante contextual que entra directamente en su carpeta.

## Estado actual
- Legacy eliminado (`MEDIA_DRIVER`, vista clásica y acciones legacy).
- Driver único: elFinder.
- Entrada principal: `view=media` -> `views/media.php` -> `views/media_elfinder.php`.
- Host embebido: `elfinder_host.php`.
- Conector backend: `actions/media/elfinder_connector.php`.

## Flujo funcional
1. La UI dispara `window.coreOpenMediaPicker({...})`.
2. Se abre `views/partials/media_picker_modal.php`.
3. El modal carga `elfinder_host.php?picker=1`.
4. Si hay contexto (`entityType/entityId`), el host llama al conector con `lock_context=1`.
5. El usuario selecciona archivo.
6. El modal resuelve/crea vínculo interno con `action=resolve_from_path`.
7. Se emite evento `core:media-picker:selected` para la vista llamadora.

## Contrato JS para abrir Medios
Usar siempre:

```js
window.coreOpenMediaPicker({
  entityType: 'client',   // client | prospect | task | note | ...
  entityId: 123,
  contextTitle: 'Cliente #123',
  targetInputId: '',      // opcional (si quieres guardar media_id legacy)
  targetLabelId: '',      // opcional
  lockContext: true       // recomendado para entidad
});
```

Notas:
- Para modo “solo gestión de carpeta” (nuevo patrón UX), `targetInputId` puede ir vacío.
- Si se requiere compatibilidad con formularios antiguos, usar `targetInputId` para rellenar `media_id`.

## Eventos de integración
- Abrir modal: `core:media-picker:open`
- Selección completada: `core:media-picker:selected`
  - `detail.targetInputId`
  - `detail.mediaId`
  - `detail.mediaMeta`

## Backend y permisos
- Router:
  - `action=elfinder_connector`
  - `action=resolve_from_path`
  - `action=download`
- Permisos:
  - `media.ver` para abrir Medios.
  - `media.crear` para operaciones de escritura/vinculación.

## Convención de carpetas por entidad
Medios se organiza por contexto de entidad. El conector garantiza carpeta si no existe cuando se abre en contexto.

Recomendación de mapeo estable:
- `client/{id}`
- `prospect/{id}`
- `task/{id}`
- `note/{id}`

Mantener estas claves sin cambios para no romper trazabilidad documental.

## Uso desde módulos externos
En cualquier vista/mount de módulo:
1. Incluir botón `Medios` en la cabecera de la entidad.
2. Al click, abrir modal con `entityType/entityId`.
3. No pedir IDs técnicos al usuario final.

Ejemplo mínimo:

```html
<button type="button" id="mod-open-media">Medios</button>
<script>
document.getElementById('mod-open-media')?.addEventListener('click', () => {
  window.coreOpenMediaPicker({
    entityType: 'client',
    entityId: 123,
    contextTitle: 'Cliente #123',
    lockContext: true
  });
});
</script>
```

## Regla UX obligatoria
- Un único botón `Medios` por entidad (normalmente en top/header de ficha).
- No duplicar botones de adjunto dentro de widgets secundarios.
- No mostrar términos técnicos como `entity_type`, `entity_id`, `media_id` al usuario final.

## Troubleshooting rápido
- Modal vacío: revisar carga de `elfinder_host.php` y CSP.
- Selección no vuelve al formulario: revisar listener `core:media-picker:selected`.
- No permite escribir: revisar permiso `media.crear`.
- No abre carpeta de entidad: verificar `entityType`, `entityId`, `lockContext`.
