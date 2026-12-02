# Papelera Core Reutilizable

Este documento describe la papelera global del CRM, su flujo y cómo integrarla en módulos externos.

## Resumen funcional

- Todo borrado soportado se envía a `core_trash_items`.
- La vista de gestión está en `Ajustes > Papelera` (`view=configuracion_papelera`).
- Acciones disponibles:
  - `Restaurar` (restauración parcial si faltan dependencias).
  - `Eliminar` (purga definitiva por item).
  - `Vaciar` (purga por filtro o global).

## Componentes

- Servicio: `src/Trash/TrashService.php`
- Vista Ajustes: `views/configuracion_papelera.php`
- Acciones:
  - `actions/papelera/restore.php`
  - `actions/papelera/purge.php`
  - `actions/papelera/purge_all.php`
- Router:
  - `router.php?view=configuracion_papelera`
  - `router.php?view=configuracion_papelera&action=restore`
  - `router.php?view=configuracion_papelera&action=purge`
  - `router.php?view=configuracion_papelera&action=purge_all`

## Entidades soportadas actualmente

- `client` -> `clients`
- `prospect` -> `prospects`
- `task` -> `tasks`
- `note` -> `core_notes`
- `ticket` -> `mod_tickets`
- `calendar_event` -> `core_calendar_events`

El mapeo vive en `TrashService::entityConfig()`.

## Uso en un módulo externo

### 1) Registrar el tipo de entidad en `TrashService`

Añade un caso en `entityConfig()`:

```php
'mi_entidad_mod' => ['table' => 'mod_mi_entidad', 'id_column' => 'id', 'title_column' => 'title'],
```

Opcional: si quieres restauración parcial robusta, añade columnas anulables en `nullableRelationColumns()`.

### 2) Cambiar el delete del módulo para enviar a papelera

Ejemplo en `modules/mi_modulo/actions/delete.php`:

```php
<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../src/Trash/TrashService.php';

use App\Trash\TrashService;

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'ID no válido.'];
}

$trash = new TrashService($pdo);
$actorId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
return $trash->trash('mi_entidad_mod', $id, $actorId);
```

### 3) Bulk delete (si aplica)

Itera IDs y llama `trash(...)` por cada registro (igual que core en clientes/prospectos/notas).

### 4) Permisos y menú

Para operar desde `Ajustes > Papelera`, el grupo necesita:

- `configuracion_papelera.ver`
- `configuracion_papelera.gestionar`

## Contrato de datos en `core_trash_items`

Campos relevantes:

- `entity_type`, `entity_id`, `title`
- `snapshot_json` (fila original + relaciones capturadas)
- `deleted_by_user_id`, `deleted_at`
- `status` (`trashed`, `restored`, `purged`)
- `restored_at`, `purged_at`

## Comportamiento de restauración

- Se intenta restaurar la fila original completa.
- Si falla por FK/dependencias, se reintenta con columnas de relación anulables (`NULL`).
- Relaciones auxiliares se restauran en modo tolerante (si fallan, no bloquean la restauración principal).

## Checklist de integración por módulo

1. Alta de `entity_type` en `TrashService`.
2. Reemplazo de `DELETE` físico por `TrashService::trash(...)`.
3. Prueba de flujo:
   - eliminar -> aparece en papelera,
   - restaurar -> vuelve a listar en módulo,
   - purgar -> no permite restauración.
4. Verificar permisos del grupo operador.

