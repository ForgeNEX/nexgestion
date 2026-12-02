# CRM UI Primitives — Fase 1: crm-picker Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace all flat `<select>` relationship fields with a searchable, badge-based picker component (`crm-picker`), demonstrated on the Tareas entity (assignee field in table rows and create form).

**Architecture:** Alpine.js (already loaded in admin.php) powers `crmPicker` component state. A new `router.php?view=crm_search` endpoint returns JSON search results. A PHP helper `crm_field_picker()` generates Alpine component HTML — module devs never write JS. Two modes: `inline` (auto-saves on change via fetch) and `form` (updates hidden inputs for form submission).

**Tech Stack:** PHP 8.x, Alpine.js 3.x (already loaded), HTMX 1.9.10 (already loaded), vanilla CSS (new `assets/css/crm-ui.css`)

---

## File Map

| Action | File | Responsibility |
|---|---|---|
| Create | `views/crm_search.php` | JSON search endpoint — users/clients/prospects by query |
| Create | `actions/tareas/assign_users.php` | Sync task assignees, returns JSON |
| Create | `assets/js/crm-ui.js` | Alpine `crmPicker` component definition |
| Create | `assets/css/crm-ui.css` | Picker dropdown styles (position, z-index, shadows) |
| Create | `src/UI/CrmField.php` | `crm_field_picker()` PHP helper function |
| Modify | `router.php` | Add `crm_search` GET route + `assign_users` to tareas actions |
| Modify | `admin.php` | Load `crm-ui.js` + `crm-ui.css` |
| Modify | `helpers.php` | Require `src/UI/CrmField.php` |
| Modify | `views/tareas.php` | Replace `<select multiple>` in create form + add picker to table rows |

---

## Task 1: Create `views/crm_search.php` (search JSON endpoint)

**Files:**
- Create: `views/crm_search.php`

- [ ] **Step 1: Create the search view file**

```php
<?php
// views/crm_search.php — JSON search endpoint for crm-picker components
// Reached via router.php?view=crm_search&type=users&q=...
// $pdo, $gestor_modulos, $current_group_id are provided by router.php

header('Content-Type: application/json; charset=utf-8');

$type  = strtolower(trim((string) ($_GET['type'] ?? '')));
$q     = trim((string) ($_GET['q'] ?? ''));
$limit = max(1, min(30, (int) ($_GET['limit'] ?? 10)));
$like  = '%' . $q . '%';

$results = [];

if ($type === 'users') {
    $stmt = $pdo->prepare(
        'SELECT id, name, email FROM users
         WHERE (name LIKE :q1 OR email LIKE :q2)
         ORDER BY name ASC LIMIT :lim'
    );
    $stmt->bindValue(':q1', $like);
    $stmt->bindValue(':q2', $like);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $results[] = [
            'id'       => (int)    $row['id'],
            'label'    => (string) $row['name'],
            'sublabel' => (string) $row['email'],
            'avatar'   => null,
            'badge'    => null,
        ];
    }

} elseif ($type === 'clients') {
    if (!$gestor_modulos->tienePermiso('crm_core', 'clientes.ver', $current_group_id)) {
        echo json_encode(['ok' => false, 'error' => 'Sin permiso', 'results' => []]);
        exit;
    }
    $stmt = $pdo->prepare(
        'SELECT id, name, email FROM clients
         WHERE (name LIKE :q1 OR email LIKE :q2)
         ORDER BY name ASC LIMIT :lim'
    );
    $stmt->bindValue(':q1', $like);
    $stmt->bindValue(':q2', $like);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $results[] = [
            'id'       => (int)    $row['id'],
            'label'    => (string) $row['name'],
            'sublabel' => (string) $row['email'],
            'avatar'   => null,
            'badge'    => null,
        ];
    }

} elseif ($type === 'prospects') {
    if (!$gestor_modulos->tienePermiso('crm_core', 'prospectos.ver', $current_group_id)) {
        echo json_encode(['ok' => false, 'error' => 'Sin permiso', 'results' => []]);
        exit;
    }
    $stmt = $pdo->prepare(
        'SELECT id, name, email FROM prospects
         WHERE (name LIKE :q1 OR email LIKE :q2)
         ORDER BY name ASC LIMIT :lim'
    );
    $stmt->bindValue(':q1', $like);
    $stmt->bindValue(':q2', $like);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $results[] = [
            'id'       => (int)    $row['id'],
            'label'    => (string) $row['name'],
            'sublabel' => (string) $row['email'],
            'avatar'   => null,
            'badge'    => null,
        ];
    }

} else {
    // Allow modules to register custom search types via hook
    $customTypes = [];
    if (function_exists('do_hook')) {
        $customTypes = do_hook('crm_search.types', []);
    }
    if (isset($customTypes[$type]) && is_callable($customTypes[$type])) {
        $results = (array) ($customTypes[$type])($q, $limit);
    }
}

echo json_encode(['ok' => true, 'results' => $results], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
```

- [ ] **Step 2: Register the route in `router.php`**

Find the block in `router.php` that starts around line 633:
```php
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'tareas' && isset($_GET['action'])) {
```

Add this block BEFORE that line:

```php
// CRM Search — unified picker search endpoint
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'crm_search') {
    require __DIR__ . '/views/crm_search.php';
    exit;
}
```

- [ ] **Step 3: Manual smoke test**

Open in browser (logged in as staff):
```
router.php?view=crm_search&type=users&q=a
```
Expected response:
```json
{"ok":true,"results":[{"id":1,"label":"Admin","sublabel":"admin@ejemplo.com","avatar":null,"badge":null}]}
```

---

## Task 2: Create `actions/tareas/assign_users.php` + register in router

**Files:**
- Create: `actions/tareas/assign_users.php`
- Modify: `router.php` (tareas POST block, ~line 587)

- [ ] **Step 1: Create the action file**

```php
<?php
// actions/tareas/assign_users.php — Sync task assignees inline (returns JSON via router)

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_task_utils.php';

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'ID de tarea no válido.'];
}

$userIds = tareas_parse_int_list($_POST['user_ids'] ?? []);

try {
    if (!tareas_entity_exists($pdo, 'tasks', $id)) {
        return ['ok' => false, 'error' => 'Tarea no encontrada.'];
    }

    $pdo->beginTransaction();
    tareas_sync_asignados($pdo, $id, $userIds);
    $pdo->commit();

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error al asignar usuarios a tarea: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar los asignados.'];
}
```

- [ ] **Step 2: Register in `router.php` tareas POST block**

In `router.php` around line 587, find:
```php
$allowed_actions = ['create', 'update', 'delete', 'toggle_status', 'update_status', 'create_label', 'update_label', 'delete_label', 'create_category', 'update_category', 'delete_category', 'create_step', 'update_step', 'delete_step', 'save_steps_bulk', 'thread_post'];
$permission_map = [
```

Replace `$allowed_actions` array to add `assign_users`:
```php
$allowed_actions = ['create', 'update', 'delete', 'toggle_status', 'update_status', 'assign_users', 'create_label', 'update_label', 'delete_label', 'create_category', 'update_category', 'delete_category', 'create_step', 'update_step', 'delete_step', 'save_steps_bulk', 'thread_post'];
```

Add `assign_users` to `$permission_map`:
```php
'assign_users' => 'tareas.editar',
```

Find the JSON exit check around line 623:
```php
if ($action === 'thread_post') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($task_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
```

Replace with:
```php
if ($action === 'thread_post' || $action === 'assign_users') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($task_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
```

- [ ] **Step 3: Manual smoke test**

Using curl or Postman (with session cookie):
```
POST router.php?view=tareas&action=assign_users
Body: id=1&user_ids[]=2
```
Expected: `{"ok":true,"error":null}`

---

## Task 3: Create `assets/js/crm-ui.js` (Alpine crmPicker component)

**Files:**
- Create: `assets/js/crm-ui.js`

- [ ] **Step 1: Create the JS file**

```javascript
/**
 * crm-ui.js — CRM UI Primitives
 * Registers Alpine.js components for interactive CRM fields.
 * Loaded globally in admin.php. No external dependencies.
 */
(function () {
  'use strict';

  document.addEventListener('alpine:init', function () {

    /**
     * crmPicker — Searchable entity picker (replaces <select> for relationships)
     *
     * Config object keys:
     *   type        {string}  Entity type: 'users'|'clients'|'prospects'|custom
     *   saveUrl     {string}  POST endpoint. Empty = form mode (no auto-save)
     *   placeholder {string}  Text when empty
     *   clearable   {boolean} Show × to clear (default true)
     *   multiple    {boolean} Allow multiple selections (default false)
     *   value       {number|null} Current ID (single mode)
     *   label       {string}  Current label (single mode)
     *   values      {Array}   Current selections [{id, label}] (multiple mode)
     *   fieldName   {string}  Hidden input name for form mode (e.g. 'assignee_ids[]')
     *   taskId      {number}  Entity ID sent as 'id' on POST (inline mode)
     */
    Alpine.data('crmPicker', function (config) {
      return {
        // Config
        type:        config.type        || 'users',
        saveUrl:     config.saveUrl     || '',
        placeholder: config.placeholder || '+ Asignar',
        clearable:   config.clearable   !== false,
        multiple:    config.multiple    === true,
        fieldName:   config.fieldName   || '',
        taskId:      config.taskId      || 0,

        // State
        isOpen:   false,
        query:    '',
        results:  [],
        loading:  false,
        saving:   false,
        error:    null,
        _timer:   null,

        // Values
        value:  config.value  !== undefined ? config.value  : null,
        label:  config.label  || '',
        values: Array.isArray(config.values) ? config.values.slice() : [],

        get hasValue() {
          return this.multiple ? this.values.length > 0 : this.value !== null;
        },

        open() {
          this.isOpen = true;
          this.query   = '';
          this.results = [];
          this.error   = null;
          this.$nextTick(function () {
            var input = this.$el.querySelector('.crm-picker__input');
            if (input) input.focus();
          }.bind(this));
          this.search('');
        },

        close() {
          this.isOpen  = false;
          this.query   = '';
          this.results = [];
        },

        onInput() {
          var self = this;
          clearTimeout(self._timer);
          self._timer = setTimeout(function () { self.search(self.query); }, 250);
        },

        async search(q) {
          this.loading = true;
          try {
            var base = document.baseURI || window.location.href;
            var url  = new URL('router.php', base);
            url.searchParams.set('view',  'crm_search');
            url.searchParams.set('type',  this.type);
            url.searchParams.set('q',     q);
            url.searchParams.set('limit', '10');

            var res  = await fetch(url.toString(), {
              credentials: 'same-origin',
              headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            var data = await res.json();
            this.results = (data.ok && Array.isArray(data.results)) ? data.results : [];
          } catch (e) {
            this.results = [];
          } finally {
            this.loading = false;
          }
        },

        async select(item) {
          if (this.multiple) {
            var idx = this.values.findIndex(function (v) { return v.id === item.id; });
            if (idx >= 0) {
              this.values.splice(idx, 1);
            } else {
              this.values.push({ id: item.id, label: item.label });
            }
          } else {
            this.value = item.id;
            this.label = item.label;
            this.close();
          }

          this._syncFormInputs();

          if (this.saveUrl) {
            await this._save();
          }
        },

        async clear() {
          if (this.multiple) {
            this.values = [];
          } else {
            this.value = null;
            this.label = '';
          }

          this._syncFormInputs();

          if (this.saveUrl) {
            await this._save();
          }
        },

        async removeValue(id) {
          this.values = this.values.filter(function (v) { return v.id !== id; });
          this._syncFormInputs();
          if (this.saveUrl) {
            await this._save();
          }
        },

        isSelected(id) {
          if (this.multiple) {
            return this.values.some(function (v) { return v.id === id; });
          }
          return this.value === id;
        },

        // Sync hidden <input> fields for form-mode usage
        _syncFormInputs() {
          if (!this.fieldName) return;
          var container = this.$el;
          // Remove existing hidden inputs for this field
          container.querySelectorAll('input[data-crm-hidden]').forEach(function (el) {
            el.remove();
          });
          // Add new ones
          var ids = this.multiple
            ? this.values.map(function (v) { return v.id; })
            : (this.value !== null ? [this.value] : []);

          ids.forEach(function (id) {
            var input        = document.createElement('input');
            input.type       = 'hidden';
            input.name       = this.fieldName;
            input.value      = id;
            input.dataset.crmHidden = '1';
            container.appendChild(input);
          }.bind(this));
        },

        async _save() {
          this.saving = true;
          this.error  = null;
          try {
            var body = new FormData();

            if (this.taskId) {
              body.append('id', this.taskId);
            }

            if (this.multiple) {
              this.values.forEach(function (v) {
                body.append('user_ids[]', v.id);
              });
            } else {
              body.append('field_value', this.value !== null ? this.value : '');
            }

            var res  = await fetch(this.saveUrl, {
              method:      'POST',
              credentials: 'same-origin',
              body:        body,
            });
            var data = await res.json();
            if (!data.ok) {
              this.error = data.error || 'Error al guardar';
            }
          } catch (e) {
            this.error = 'Error de conexión';
          } finally {
            this.saving = false;
          }
        },
      };
    });

  }); // alpine:init

})();
```

- [ ] **Step 2: Verify no syntax errors**

Open browser console after loading a page with admin.php. Check there are no JS errors. Also verify:
```javascript
// In browser console:
typeof Alpine.data   // should be "function"
// After a page with a picker loads:
// No "Alpine: Cannot start on element..." errors
```

---

## Task 4: Create `assets/css/crm-ui.css` (picker styles)

**Files:**
- Create: `assets/css/crm-ui.css`

- [ ] **Step 1: Create the CSS file**

```css
/* crm-ui.css — CRM UI Primitives styles */

/* ── Picker container ─────────────────────────────────────────── */
.crm-picker {
  position: relative;
  display: inline-block;
  min-width: 140px;
  max-width: 100%;
  font-family: var(--font-body, sans-serif);
  font-size: 0.75rem;
}

/* ── Display: empty state ─────────────────────────────────────── */
.crm-picker__empty {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 3px 8px;
  border-radius: 4px;
  border: 1px dashed var(--color-secondary, #94a3b8);
  color: var(--color-secondary, #94a3b8);
  cursor: pointer;
  transition: border-color 0.15s, color 0.15s;
  white-space: nowrap;
  user-select: none;
}
.crm-picker__empty:hover {
  border-color: var(--color-tertiary, #1eb8a8);
  color: var(--color-tertiary, #1eb8a8);
}

/* ── Display: filled (single) ─────────────────────────────────── */
.crm-picker__badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 3px 8px;
  border-radius: 4px;
  background: var(--color-neutral, #f1f5f9);
  border: 1px solid var(--color-secondary, #94a3b8);
  color: var(--color-primary, #0f172a);
  cursor: pointer;
  transition: border-color 0.15s;
  white-space: nowrap;
  user-select: none;
  max-width: 200px;
}
.crm-picker__badge:hover {
  border-color: var(--color-tertiary, #1eb8a8);
}
.crm-picker__badge-label {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.crm-picker__clear {
  background: none;
  border: none;
  padding: 0 2px;
  cursor: pointer;
  color: var(--color-secondary, #94a3b8);
  font-size: 14px;
  line-height: 1;
  flex-shrink: 0;
}
.crm-picker__clear:hover {
  color: #ef4444;
}

/* ── Display: filled (multiple tags) ─────────────────────────── */
.crm-picker__tags {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px;
}
.crm-picker__tag {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  padding: 2px 6px;
  border-radius: 3px;
  background: color-mix(in srgb, var(--color-tertiary, #1eb8a8) 15%, transparent);
  border: 1px solid color-mix(in srgb, var(--color-tertiary, #1eb8a8) 40%, transparent);
  color: var(--color-primary, #0f172a);
  font-size: 0.7rem;
  white-space: nowrap;
}
.crm-picker__tag-remove {
  background: none;
  border: none;
  padding: 0;
  cursor: pointer;
  color: var(--color-secondary, #94a3b8);
  font-size: 13px;
  line-height: 1;
}
.crm-picker__tag-remove:hover {
  color: #ef4444;
}
.crm-picker__add-btn {
  display: inline-flex;
  align-items: center;
  padding: 2px 6px;
  border-radius: 3px;
  border: 1px dashed var(--color-secondary, #94a3b8);
  background: none;
  color: var(--color-secondary, #94a3b8);
  font-size: 0.7rem;
  cursor: pointer;
  transition: border-color 0.15s, color 0.15s;
}
.crm-picker__add-btn:hover {
  border-color: var(--color-tertiary, #1eb8a8);
  color: var(--color-tertiary, #1eb8a8);
}

/* ── Dropdown ─────────────────────────────────────────────────── */
.crm-picker__dropdown {
  position: absolute;
  top: calc(100% + 4px);
  left: 0;
  z-index: 9999;
  min-width: 220px;
  max-width: 320px;
  background: var(--color-surface, #fff);
  border: 1px solid var(--color-secondary, #94a3b8);
  border-radius: 6px;
  box-shadow: 0 8px 24px rgba(0,0,0,0.12);
  overflow: hidden;
}

.crm-picker__input {
  width: 100%;
  padding: 8px 12px;
  border: none;
  border-bottom: 1px solid var(--color-secondary, #94a3b8);
  background: var(--color-neutral, #f1f5f9);
  color: var(--color-primary, #0f172a);
  font-size: 0.75rem;
  outline: none;
  box-sizing: border-box;
}
.crm-picker__input::placeholder {
  color: var(--color-secondary, #94a3b8);
}

.crm-picker__results {
  max-height: 200px;
  overflow-y: auto;
}

.crm-picker__result {
  display: flex;
  flex-direction: column;
  width: 100%;
  padding: 7px 12px;
  background: none;
  border: none;
  text-align: left;
  cursor: pointer;
  transition: background 0.1s;
  gap: 1px;
}
.crm-picker__result:hover,
.crm-picker__result--selected {
  background: color-mix(in srgb, var(--color-tertiary, #1eb8a8) 10%, transparent);
}
.crm-picker__result-label {
  font-size: 0.75rem;
  color: var(--color-primary, #0f172a);
  font-weight: 500;
}
.crm-picker__result-sublabel {
  font-size: 0.65rem;
  color: var(--color-secondary, #94a3b8);
}

.crm-picker__status {
  padding: 8px 12px;
  font-size: 0.7rem;
  color: var(--color-secondary, #94a3b8);
  text-align: center;
}

.crm-picker__error {
  padding: 4px 8px;
  font-size: 0.65rem;
  color: #ef4444;
}

/* Saving spinner */
.crm-picker--saving::after {
  content: '';
  display: inline-block;
  width: 8px;
  height: 8px;
  border: 1px solid var(--color-tertiary, #1eb8a8);
  border-top-color: transparent;
  border-radius: 50%;
  animation: crm-spin 0.6s linear infinite;
  margin-left: 4px;
  vertical-align: middle;
}
@keyframes crm-spin {
  to { transform: rotate(360deg); }
}
```

---

## Task 5: Create `src/UI/CrmField.php` + register in `helpers.php`

**Files:**
- Create: `src/UI/CrmField.php`
- Modify: `helpers.php`

- [ ] **Step 1: Create `src/UI/CrmField.php`**

```php
<?php
/**
 * src/UI/CrmField.php — PHP helpers for CRM UI Primitive components.
 *
 * Usage (any view or module):
 *   echo crm_field_picker('users', $task['assigned_user_id'], $task['assigned_user_name'], [
 *       'save_url' => 'router.php?view=tareas&action=assign_users',
 *       'task_id'  => $task['id'],
 *   ]);
 */

if (!function_exists('crm_field_picker')) {

    /**
     * Renders a searchable entity picker component.
     *
     * @param string     $type      Entity type: 'users'|'clients'|'prospects'|custom
     * @param int|null   $value     Current ID (single mode) or null
     * @param string     $label     Current display label (single mode)
     * @param array      $opts {
     *   save_url   string   POST endpoint for inline saves (empty = form mode)
     *   task_id    int      Entity ID sent as 'id' on POST
     *   placeholder string  Text when no value
     *   clearable  bool     Show × button (default true)
     *   multiple   bool     Allow multiple selections (default false)
     *   values     array    Current selections for multiple mode: [{id, label}]
     *   field_name string   Hidden input name for form mode (e.g. 'assignee_ids[]')
     * }
     */
    function crm_field_picker(string $type, $value, string $label, array $opts = []): string
    {
        $saveUrl    = (string) ($opts['save_url']   ?? '');
        $taskId     = (int)    ($opts['task_id']    ?? 0);
        $placeholder = (string) ($opts['placeholder'] ?? '+ Asignar');
        $clearable  = ($opts['clearable']  ?? true)  ? true : false;
        $multiple   = ($opts['multiple']   ?? false) ? true : false;
        $values     = is_array($opts['values'] ?? null) ? $opts['values'] : [];
        $fieldName  = (string) ($opts['field_name'] ?? '');

        $normalizedValue = ($value !== null && $value !== 0 && $value !== '') ? (int) $value : null;

        $config = json_encode([
            'type'        => $type,
            'saveUrl'     => $saveUrl,
            'taskId'      => $taskId > 0 ? $taskId : 0,
            'placeholder' => $placeholder,
            'clearable'   => $clearable,
            'multiple'    => $multiple,
            'value'       => $normalizedValue,
            'label'       => $label,
            'values'      => array_values($values),
            'fieldName'   => $fieldName,
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

        // Single mode template
        $singleHtml = '
          <template x-if="!multiple">
            <div>
              <div x-show="!hasValue"
                   class="crm-picker__empty"
                   @click="open()"
                   x-text="placeholder"></div>
              <div x-show="hasValue"
                   class="crm-picker__badge"
                   :class="saving ? \'crm-picker--saving\' : \'\'">
                <span class="crm-picker__badge-label" x-text="label" @click="open()"></span>
                <button x-show="clearable"
                        type="button"
                        class="crm-picker__clear"
                        @click.stop="clear()"
                        title="Quitar">×</button>
              </div>
            </div>
          </template>';

        // Multiple mode template
        $multipleHtml = '
          <template x-if="multiple">
            <div class="crm-picker__tags">
              <template x-for="v in values" :key="v.id">
                <span class="crm-picker__tag">
                  <span x-text="v.label"></span>
                  <button type="button"
                          class="crm-picker__tag-remove"
                          @click.stop="removeValue(v.id)"
                          title="Quitar">×</button>
                </span>
              </template>
              <button type="button"
                      class="crm-picker__add-btn"
                      @click="open()"
                      :disabled="saving">+ Añadir</button>
            </div>
          </template>';

        // Dropdown template
        $dropdownHtml = '
          <div x-show="isOpen"
               x-cloak
               class="crm-picker__dropdown"
               @click.outside="close()">
            <input type="text"
                   class="crm-picker__input"
                   x-model="query"
                   @input="onInput()"
                   @keydown.escape.stop="close()"
                   placeholder="Buscar...">
            <div class="crm-picker__results">
              <div x-show="loading" class="crm-picker__status">Buscando...</div>
              <template x-for="item in results" :key="item.id">
                <button type="button"
                        class="crm-picker__result"
                        :class="isSelected(item.id) ? \'crm-picker__result--selected\' : \'\'"
                        @click="select(item)">
                  <span class="crm-picker__result-label" x-text="item.label"></span>
                  <span class="crm-picker__result-sublabel" x-text="item.sublabel"></span>
                </button>
              </template>
              <div x-show="!loading && results.length === 0 && query.length > 0"
                   class="crm-picker__status">Sin resultados</div>
            </div>
          </div>';

        // Error
        $errorHtml = '<div x-show="error" x-text="error" class="crm-picker__error"></div>';

        return '<div x-data="crmPicker(' . $config . ')" class="crm-picker" @keydown.escape.window="if(isOpen) close()">'
            . $singleHtml
            . $multipleHtml
            . $dropdownHtml
            . $errorHtml
            . '</div>';
    }

}
```

- [ ] **Step 2: Register in `helpers.php`**

Open `helpers.php`. After the opening `<?php` and copyright block (around line 11), find:
```php
// helpers.php - Funciones de utilidad reutilizables
```

Add this require after that comment:
```php
// CRM UI Primitives
require_once __DIR__ . '/src/UI/CrmField.php';
```

---

## Task 6: Load `crm-ui.js` and `crm-ui.css` in `admin.php`

**Files:**
- Modify: `admin.php`

- [ ] **Step 1: Add CSS link in `admin.php` head**

In `admin.php`, find:
```php
<link rel="stylesheet" href="<?php echo app_path('assets/css/compiled.css'); ?>">
```

Add the new CSS link immediately after:
```php
<link rel="stylesheet" href="<?php echo app_path('assets/css/crm-ui.css'); ?>">
```

- [ ] **Step 2: Add JS script in `admin.php` head**

In `admin.php`, find:
```php
<script defer src="<?php echo app_path('assets/js/core-address-autocomplete.js'); ?>"></script>
```

Add the new script immediately after:
```php
<script defer src="<?php echo app_path('assets/js/crm-ui.js'); ?>"></script>
```

- [ ] **Step 3: Verify load order**

The final order in `admin.php` must be:
1. Alpine.js CDN (`defer`)
2. `core-address-autocomplete.js` (`defer`)
3. `crm-ui.js` (`defer`)  ← new

Alpine.js CDN with `defer` fires `alpine:init` before Alpine starts, so `crm-ui.js` registering via `addEventListener('alpine:init', ...)` works correctly with `defer` as long as both scripts are `defer`.

---

## Task 7: Replace assignee `<select>` in task create form with `crm_field_picker()`

**Files:**
- Modify: `views/tareas.php` (create form, around line 812)

- [ ] **Step 1: Locate and replace the multiple select in the create form**

In `views/tareas.php`, find this block (around line 811–818):
```php
<div class="md:col-span-2">
    <label class="label-mono text-[10px] text-secondary block mb-2">Asignados</label>
    <select name="assignee_ids[]" multiple class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-none h-[118px]">
        <?php foreach ($allUsers as $user): ?>
            <option value="<?php echo (int) ($user['id'] ?? 0); ?>"><?php echo s((string) ($user['name'] ?? 'Usuario')); ?></option>
        <?php endforeach; ?>
    </select>
</div>
```

Replace with:
```php
<div class="md:col-span-2">
    <label class="label-mono text-[10px] text-secondary block mb-2">Asignados</label>
    <?php echo crm_field_picker('users', null, '', [
        'multiple'    => true,
        'placeholder' => '+ Añadir asignado',
        'field_name'  => 'assignee_ids[]',
        'save_url'    => '',  // form mode — no auto-save
    ]); ?>
</div>
```

- [ ] **Step 2: Verify the form still submits assignees correctly**

Create a new task via the form, assign 2 users via the picker. Submit. Verify in DB:
```sql
SELECT * FROM task_assignments WHERE task_id = <new_task_id>;
```
Expected: 2 rows with the selected user IDs.

---

## Task 8: Add inline picker to task list rows ("Asignado a" column)

**Files:**
- Modify: `views/tareas.php` (list row, around line 1116)

- [ ] **Step 1: Locate the "Asignado a" cell in the table row**

In `views/tareas.php`, find (around line 1116):
```php
<td data-grid-col="asignado" class="px-4 py-3 <?php echo !empty($tasksGridView['columns']['asignado']) ? '' : 'hidden'; ?>">
    <?php if (empty($taskAssignees)): ?>
        <span class="label-mono text-[9px] text-secondary">Sin asignar</span>
    <?php else: ?>
        <div class="flex items-center -space-x-2">
            <?php foreach (array_slice($taskAssignees, 0, 4) as $assignee): ?>
                <img src="..." ...>
            <?php endforeach; ?>
            <?php if (count($taskAssignees) > 4): ?>
                <span ...>+<?php echo count($taskAssignees) - 4; ?></span>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</td>
```

Replace with:
```php
<td data-grid-col="asignado" class="px-4 py-3 <?php echo !empty($tasksGridView['columns']['asignado']) ? '' : 'hidden'; ?>">
    <?php
    // Build values array for the picker from existing assignees
    $pickerValues = [];
    foreach ($taskAssignees as $assignee) {
        $uid = (int) ($assignee['user_id'] ?? 0);
        if ($uid > 0) {
            $pickerValues[] = [
                'id'    => $uid,
                'label' => (string) ($assignee['name'] ?? 'Usuario'),
            ];
        }
    }
    echo crm_field_picker('users', null, '', [
        'multiple'    => true,
        'placeholder' => '+ Asignar',
        'save_url'    => 'router.php?view=tareas&action=assign_users',
        'task_id'     => $taskId,
        'values'      => $pickerValues,
    ]);
    ?>
</td>
```

- [ ] **Step 2: Test inline assignee change**

1. Open the Tareas list view.
2. Click `+ Asignar` on any row.
3. Type 2-3 letters — dropdown shows matching users.
4. Click a user — tag appears instantly.
5. Check network tab: POST to `router.php?view=tareas&action=assign_users` returns `{"ok":true}`.
6. Verify in DB: `SELECT * FROM task_assignments WHERE task_id = <id>` shows the assigned user.
7. Reload page — picker shows the tag with the assigned user.
8. Click `×` on the tag — user is removed. DB confirms removal.

---

## Task 9: Commit

**Files:** all of the above

- [ ] **Step 1: Stage and verify**

```bash
git status
```
Expected modified/new files:
- `views/crm_search.php` (new)
- `actions/tareas/assign_users.php` (new)
- `assets/js/crm-ui.js` (new)
- `assets/css/crm-ui.css` (new)
- `src/UI/CrmField.php` (new)
- `router.php` (modified)
- `admin.php` (modified)
- `helpers.php` (modified)
- `views/tareas.php` (modified)

- [ ] **Step 2: Commit**

```bash
git add views/crm_search.php actions/tareas/assign_users.php assets/js/crm-ui.js assets/css/crm-ui.css src/UI/CrmField.php router.php admin.php helpers.php views/tareas.php
git commit -m "feat: add crm-picker UI primitive + searchable user assignment in tareas

- crm_field_picker() PHP helper renders Alpine.js crmPicker component
- Unified search endpoint at router.php?view=crm_search&type=users|clients|prospects
- assign_users action syncs task_assignments inline (JSON response)
- Tareas create form: replaces <select multiple> with searchable tag picker
- Tareas list rows: assignee column is now an interactive inline picker
- Zero new dependencies (Alpine.js already loaded)

Co-Authored-By: Claude Sonnet 4.6 <noreply@anthropic.com>"
```

---

## Self-Review

### Spec coverage check:
| Spec requirement | Task |
|---|---|
| Eliminate flat `<select>` | Tasks 7, 8 |
| `crm-picker` component with search + badge + × | Task 3 |
| `crm_search` unified endpoint (users/clients/prospects) | Task 1 |
| Module extensibility via hook `crm_search.types` | Task 1 (hook stub) |
| `crm_field_picker()` PHP helper | Task 5 |
| Single line of PHP for module devs | Task 5 |
| Demo on Tareas create form | Task 7 |
| Demo on Tareas list row | Task 8 |
| Zero new dependencies | Confirmed — Alpine.js already in admin.php |

### Type consistency check:
- `config.taskId` → `body.append('id', this.taskId)` ✓ matches router `$_POST['id']`
- `config.values` → `Array<{id, label}>` — used consistently in `crmPicker` and `crm_field_picker()` ✓
- `config.fieldName` → `input.name = this.fieldName` → `$_POST['assignee_ids[]']` ✓
- `crm_search` returns `{ok, results: [{id, label, sublabel, avatar, badge}]}` — consumed by `crmPicker.search()` ✓

### Placeholder scan: None found. ✓

### Scope: Fase 1 only (crm-picker). Phases 2-4 (crm-status, crm-date, crm-tags, LivePanel) are separate plans. ✓
