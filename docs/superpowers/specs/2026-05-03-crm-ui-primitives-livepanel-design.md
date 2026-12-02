# CRM UI Primitives + LivePanel — Spec de diseño

**Fecha:** 2026-05-03  
**Estado:** aprobado por usuario  
**Entidad de referencia para implementación:** Tareas  

---

## Problema

El CRM es demasiado CRUD-based. Toda interacción de cambio de estado, asignación o edición de campo lleva al usuario a otra pantalla o recarga el formulario completo. Los módulos externos heredan este problema porque no existe ningún primitivo reutilizable: cada dev reinventa sus propios selects, modales y acciones.

Síntomas concretos:
- Los `<select>` para asignar usuarios, clientes o prospectos son listas planas sin búsqueda, inmanejables con volumen real.
- Los badges de estado, etapa o prioridad no son interactivos — no se pueden cambiar con un click.
- No existe un patrón de modal de detalle enriquecido: cada vista construye el suyo a mano.
- Un desarrollador de módulo tiene que implementar toda la UX de interacción desde cero.

---

## Objetivo

Proveer desde el core un sistema de componentes UI interactivos que:
1. Eliminen el `<select>` eterno reemplazándolo por un picker searchable con badge + `×`.
2. Permitan editar campos clave (estado, asignado, fecha, etiquetas) en vivo desde cualquier modal.
3. Ofrezcan un shell estándar `LivePanel` para modales de detalle de entidad.
4. Sean consumibles por módulos externos con una sola línea de PHP — sin que el dev escriba JS ni CSS de interacción.

---

## Arquitectura

```
crm-ui.js          ← JS único (~15 KB), auto-inicializa data-crm-* en cualquier DOM
crm-ui.css         ← estilos de primitivas (pickers, badges, dropdowns)
src/UI/            ← helpers PHP
  CrmField.php     ← crm_field_picker(), crm_field_status(), crm_field_date(), etc.
  CrmLivePanel.php ← crm_livepanel()
router.php         ← nuevo view=crm_search (endpoint JSON unificado de búsqueda)
```

Sin dependencias nuevas. Solo HTMX (ya presente) + vanilla JS.

---

## Capa 1 — Primitivas HTML (`data-crm-*`)

### 1.1 `crm-picker` — Picker searchable de entidad

Reemplaza cualquier `<select>` de relación (usuario, cliente, prospecto, entidad custom).

**Atributos:**

| Atributo | Descripción |
|---|---|
| `data-crm-picker` | Activa el componente |
| `data-type` | Tipo de entidad: `users`, `clients`, `prospects`, o tipo custom registrado |
| `data-value` | ID del valor actual (vacío si sin asignar) |
| `data-label` | Label del valor actual |
| `data-avatar` | URL de avatar (opcional) |
| `data-save-url` | Endpoint HTMX al que hace POST con `{field_value: id}` |
| `data-multiple` | Permite selección múltiple (opcional) |
| `data-placeholder` | Texto cuando no hay valor asignado |
| `data-clearable` | Muestra botón `×` para limpiar (default: true) |

**Estados visuales:**
- **Sin asignar:** `[ + Asignar usuario ]` (placeholder clicable)
- **Asignado:** `[ 👤 María García × ]` (badge con avatar + nombre + botón eliminar)
- **Abierto:** campo de texto con búsqueda + dropdown de resultados con avatares

**Comportamiento:**
1. Click en badge o placeholder → abre dropdown con campo de búsqueda
2. El usuario escribe → debounce 250ms → GET a `crm_search` → resultados en dropdown
3. Click en resultado → HTMX POST a `data-save-url` → fragmento se actualiza (solo el picker)
4. Click en `×` → HTMX POST con `field_value: null` → limpia asignación

---

### 1.2 `crm-status` — Badge de estado clickable

Reemplaza cualquier campo de estado/etapa/paso.

**Atributos:**

| Atributo | Descripción |
|---|---|
| `data-crm-status` | Activa el componente |
| `data-value` | Valor actual (slug) |
| `data-options` | JSON array: `[{value, label, color}]` |
| `data-save-url` | Endpoint HTMX al que hace POST con `{field_value: value}` |

**Estados visuales:**
- Badge de color definido por `color` de la opción activa
- Click → dropdown vertical con todas las opciones disponibles, opción activa marcada
- Selección → POST + badge actualiza color y label sin reload

---

### 1.3 `crm-date` — Fecha inline editable

**Atributos:** `data-crm-date`, `data-value` (ISO), `data-save-url`, `data-format` (display).

Comportamiento: click en fecha → mini datepicker popover → selección → POST → fragmento actualizado.  
Si la fecha está vencida, aplica clase `.crm-date--overdue` automáticamente.

---

### 1.4 `crm-toggle` — Switch/checkbox sin recarga

**Atributos:** `data-crm-toggle`, `data-value` (0/1), `data-save-url`.

Comportamiento: click → POST inmediato → toggle visual optimista.

---

### 1.5 `crm-tags` — Selector múltiple de etiquetas

**Atributos:** `data-crm-tags`, `data-values` (JSON array de ids activos), `data-options` (JSON array disponibles), `data-save-url`.

Comportamiento igual al picker pero multivalor: muestra badges de colores, click `+` añade, `×` por badge elimina.

---

## Capa 2 — Endpoint de búsqueda unificado

**Ruta:** `GET router.php?view=crm_search&type={type}&q={query}&limit=10`

**Tipos core registrados por defecto:**
- `users` → busca en `crm_users` por nombre/email
- `clients` → busca en `crm_clients` por nombre/empresa/email
- `prospects` → busca en `crm_prospects` por nombre/empresa/email

**Respuesta JSON:**
```json
[
  { "id": 42, "label": "María García", "sublabel": "maria@empresa.com", "avatar": "/avatars/42.jpg", "badge": null },
  { "id": 43, "label": "Carlos López", "sublabel": "carlos@empresa.com", "avatar": null, "badge": "Admin" }
]
```

**Extensibilidad para módulos:**
Los módulos pueden registrar sus propios tipos de búsqueda via hook:
```php
add_hook('crm_search.types', function($types) {
    $types['energia_contratos'] = fn($q, $limit) => search_energia_contratos($q, $limit);
    return $types;
});
```

**Seguridad:** el endpoint valida sesión staff activa. Cada tipo aplica su propia guardia de permisos.

---

## Capa 3 — Helpers PHP (`crm_field_*`)

Los módulos no escriben HTML con `data-*` a mano. Usan helpers:

```php
// Picker de usuario
echo crm_field_picker('users', $task['assigned_user_id'], $task['assigned_user_name'], [
    'save_url'    => route('tareas', 'assign_user', $task['id']),
    'placeholder' => 'Sin asignar',
    'clearable'   => true,
]);

// Badge de estado
echo crm_field_status($task['status'], $steps_options, [
    'save_url' => route('tareas', 'update_status', $task['id']),
]);

// Fecha
echo crm_field_date($task['due_at'], [
    'save_url' => route('tareas', 'update_due', $task['id']),
    'format'   => 'd/m/Y',
]);

// Tags
echo crm_field_tags($task['tag_ids'], $available_tags, [
    'save_url' => route('tareas', 'update_tags', $task['id']),
]);
```

Cada helper genera el HTML con los `data-*` correctos. El dev no toca JS.

**Ubicación:** `src/UI/CrmField.php` con funciones globales registradas en `helpers.php`.

---

## Capa 4 — `crm_livepanel()` — Modal de detalle estándar

Shell de modal de dos columnas que cualquier módulo instancia:

```php
crm_livepanel([
    'title'       => $task['title'],
    'subtitle'    => 'Tarea #' . $task['id'],
    'entity_type' => 'task',
    'entity_id'   => $task['id'],
    'left_partial'  => 'partials/task_livepanel_body',   // descripción, checklist, comentarios
    'right_partial' => 'partials/task_livepanel_meta',   // crm_field_* campos
    'activity'    => true,   // feed de actividad core automático
    'actions'     => [
        ['label' => 'Editar', 'url' => route('tareas', 'edit', $task['id']), 'icon' => 'edit'],
        ['label' => 'Eliminar', 'action' => 'delete', 'confirm' => true, 'class' => 'danger'],
    ],
]);
```

**Estructura visual:**
```
┌─────────────────────────────────────────────┐
│  Título de la tarea           [acciones] [×] │
├──────────────────────┬──────────────────────┤
│                      │  Asignado:            │
│  Descripción         │  [👤 María García ×]  │
│                      │                       │
│  Checklist           │  Estado:              │
│  □ item 1            │  [🟡 En Curso ▼]      │
│  □ item 2            │                       │
│                      │  Fecha límite:        │
│  Sub-tareas          │  [📅 15/05/2026]      │
│                      │                       │
│  Comentarios         │  Etiquetas:           │
│  [textarea + enviar] │  [Enhancement ×] [+]  │
├──────────────────────┴──────────────────────┤
│  Actividad                                   │
│  María García cambió estado → En Curso       │
└─────────────────────────────────────────────┘
```

**Feed de actividad:**  
Cuando `activity: true`, el `LivePanel` incluye automáticamente el partial `partials/livepanel_activity.php` que consume `core_audit_log` filtrado por `entity_type + entity_id`. Sin código adicional en el módulo.

---

## Entidad de referencia: Tareas

La migración de Tareas al nuevo sistema sirve como implementación canónica y referencia para devs de módulos.

**Campos a migrar:**

| Campo | Primitiva | Endpoint de guardado |
|---|---|---|
| Asignado a | `crm-picker` (users) | `tareas/assign_user` |
| Estado/Paso | `crm-status` | `tareas/update_status` |
| Fecha límite | `crm-date` | `tareas/update_due` |
| Categoría | `crm-picker` (custom: task_categories) | `tareas/update_category` |
| Etiquetas | `crm-tags` | `tareas/update_tags` |
| Cliente relacionado | `crm-picker` (clients) | `tareas/update_client` |

**Modal de tarea:** se crea `partials/task_livepanel_body.php` y `partials/task_livepanel_meta.php`.  
El clic en cualquier fila de la lista de tareas abre el `LivePanel` vía HTMX (sin navegación).

---

## Plan de fases

### Fase 1 — crm-picker + crm_search (impacto inmediato)
- `crm-ui.js`: inicialización de `crm-picker`, debounce, dropdown, POST HTMX.
- `crm-ui.css`: estilos del picker.
- `router.php`: nuevo `view=crm_search` con tipos `users`, `clients`, `prospects`.
- `src/UI/CrmField.php`: helper `crm_field_picker()`.
- **Demo en Tareas:** campo "Asignado a" migrado al nuevo picker.

### Fase 2 — crm-status, crm-date, crm-tags, crm-toggle
- `crm-ui.js`: inicialización de los cuatro componentes restantes.
- `src/UI/CrmField.php`: helpers `crm_field_status()`, `crm_field_date()`, `crm_field_tags()`, `crm_field_toggle()`.
- **Demo en Tareas:** estado, fecha límite y etiquetas editables inline.

### Fase 3 — LivePanel shell
- `src/UI/CrmLivePanel.php`: helper `crm_livepanel()`.
- `views/partials/livepanel_shell.php`: HTML del modal de dos columnas.
- `views/partials/livepanel_activity.php`: feed de actividad genérico.
- **Demo en Tareas:** modal completo estilo ClickUp operativo.

### Fase 4 — Migración core + documentación
- Migrar Clientes 360 y Prospectos 360 al patrón LivePanel.
- Reemplazar todos los `<select>` de relación en core por `crm-picker`.
- `docs/modulo-dev-guide.md`: guía para devs de módulos con ejemplos.

---

## Consideraciones de seguridad

- `crm_search` valida sesión staff activa en cada request.
- Cada tipo de búsqueda aplica su guardia de permisos (ej: `clients` requiere `clientes.ver`).
- Los endpoints de guardado de primitivas no son nuevos — son los mismos actions existentes, solo se les llama vía HTMX en vez de form submit completo.
- Los helpers PHP generan URLs de guardado con los mismos parámetros que ya usan las vistas.

---

## Criterios de éxito

- Un dev de módulo puede añadir un picker de usuario a su vista con **una línea de PHP**.
- Cambiar el estado de una tarea: **1 click**, sin modal adicional, sin recarga.
- Asignar un usuario: **escribir 2-3 letras**, click en resultado, **sin scroll de lista larga**.
- El LivePanel de tareas es visualmente equivalente al modal de la imagen de referencia.
- Cero dependencias nuevas añadidas al proyecto.
