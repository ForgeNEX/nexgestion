# clientes_peludos — Guía total para IA (desarrollo a ciegas compatible con CRM)

## 0. Propósito de este README
Este documento está escrito para que una IA o developer externo pueda:
- Entender `modules/clientes_peludos` sin abrir el core del CRM.
- Modificarlo o clonarlo a un nuevo módulo compatible.
- Evitar romper rutas, permisos, mounts, hooks, UI y SQL.

Si solo puedes leer un archivo, lee este.

---

## 1. Qué es este módulo
`clientes_peludos` es una **plantilla viva y módulo funcional** para gestión integral de expedientes de animales. Demuestra todos los contratos del sistema modular:
- `views`, `actions`, `mounts`, `hooks`, `public_endpoints`, `integration_points`
- SQL install/uninstall MySQL + SQLite

Caso funcional:
- CRUD completo de expedientes de mascotas con historial técnico/médico/comportamiento
- Filtrado avanzado por estado, etiqueta, alerta médica, raza
- Exportación CSV
- Widgets de dashboard con métricas y gráficas
- Panel en ficha de cliente CRM
- Proveedor de calendario
- Bloque de contexto IA en cliente
- Endpoints públicos (landing + status JSON)

---

## 2. Estructura del módulo
Ruta base: `modules/clientes_peludos`

```
manifest.json
README.md
AGENTE_IA.md
PROMPT_IA.md
inicio.txt
views/
  panel.php          — listado principal con filtros avanzados
  expediente.php     — ficha individual del animal
  admin.php          — vista de estadísticas admin
actions/
  create_pet.php
  update_pet.php
  add_historial.php
  update_pet_status.php
  update_pet_tags.php
  bulk_actions.php
  search_pets.php
  export_pets.php
  settings.php
  load_settings.php
  capability_echo.php
  check_table.php
  ping.php
mounts/
  dashboard_widget.php
  dashboard_widget_status.php
  dashboard_widget_breeds.php
  dashboard_widget_trend.php
  _dashboard_metrics.php    (helper interno, no montaje directo)
  config_button.php
  client_panel.php
  calendar_provider.php
hooks/
  ai_customer_block.php
  dashboard_hook.php
public/
  landing.php
  status.php
db/
  install.mysql.sql
  install.sqlite.sql
  uninstall.mysql.sql
  uninstall.sqlite.sql
```

---

## 3. Contrato del manifest (fuente de verdad)
Archivo: `manifest.json`

### 3.1 Identidad y ciclo de vida
- `slug`: `clientes_peludos`
- `name`: `Clientes Peludos`
- `version`: `2.1.0`
- `enabled_by_default`: `false`
- `depends_on`: `crm_core`
- `suggests`: `booking`
- `provides`: `clientes_peludos.expedientes`
- `consumes`: `crm_core.ai.context`

### 3.2 Views
| id | file | menu | permisos |
|----|------|------|----------|
| `clientes_peludos_panel` | `views/panel.php` | true | ver, crear, editar, gestionar |
| `clientes_peludos_expediente` | `views/expediente.php` | false | ver, crear, editar, gestionar |
| `clientes_peludos_admin` | `views/admin.php` | false | ver, gestionar |

### 3.3 Actions
| id | view | método | permiso |
|----|------|--------|---------|
| `create_pet` | panel | POST | panel.crear |
| `add_historial` | expediente | POST | expediente.editar |
| `update_pet` | expediente | POST | expediente.editar |
| `bulk_actions` | panel | POST | panel.editar |
| `update_pet_tags` | panel | POST | panel.editar |
| `update_pet_status` | panel | POST | panel.editar |
| `export_pets` | panel | POST | panel.ver |
| `search_pets` | panel | GET | panel.ver |
| `ping` | panel | GET | panel.ver |
| `load_settings` | panel | GET | panel.ver |
| `settings` | panel | POST | panel.gestionar |
| `capability_echo` | panel | GET | panel.ver |
| `check_table` | admin | GET | admin.ver |

### 3.4 Mounts
| id | point | file |
|----|-------|------|
| `clientes_peludos_dashboard` | `dashboard.widgets` | `dashboard_widget.php` |
| `clientes_peludos_dashboard_status` | `dashboard.widgets` | `dashboard_widget_status.php` |
| `clientes_peludos_dashboard_breeds` | `dashboard.widgets` | `dashboard_widget_breeds.php` |
| `clientes_peludos_dashboard_trend` | `dashboard.widgets` | `dashboard_widget_trend.php` |
| `clientes_peludos_settings` | `admin.settings.modules` | `config_button.php` |
| `clientes_peludos_client_panel` | `client.profile.panels` | `client_panel.php` |
| `clientes_peludos_calendar_provider` | `calendar.providers` | `calendar_provider.php` |

### 3.5 Hooks
| id | anchor | file |
|----|--------|------|
| `clientes_peludos_ai_customer` | `ai.context.customer` | `hooks/ai_customer_block.php` |

### 3.6 Public endpoints
| alias | file | métodos |
|-------|------|---------|
| `clientes-peludos` | `public/landing.php` | GET, POST |
| `clientes-peludos-status` | `public/status.php` | GET |

---

## 4. Modelo de datos

### 4.1 `mod_clientes_peludos_pets`
| campo | tipo | descripción |
|-------|------|-------------|
| id | PK | |
| client_id | FK clients.id nullable | cliente CRM vinculado |
| pet_name | VARCHAR(120) | nombre del animal |
| breed | VARCHAR(120) nullable | raza |
| age_years | INT | edad en años |
| owner_name | VARCHAR(160) | copia del nombre del cliente CRM |
| owner_phone | VARCHAR(40) nullable | copia del teléfono |
| owner_address | VARCHAR(255) nullable | copia de la dirección |
| status | VARCHAR(40) | slug del estado (activo / inactivo / en_tratamiento o personalizado) |
| coat_type | VARCHAR(80) nullable | tipo de pelo |
| temperament_tag | VARCHAR(80) nullable | etiquetas CSV |
| last_service | VARCHAR(160) nullable | último servicio anotado |
| medical_alert | TEXT nullable | alerta médica con prefijo `[alta/media/baja]` |
| created_at | DATETIME | |
| updated_at | DATETIME | se actualiza en cada cambio |

### 4.2 `mod_clientes_peludos_historial`
| campo | tipo | descripción |
|-------|------|-------------|
| id | BIGINT PK | |
| pet_id | FK pets.id | ON DELETE CASCADE |
| entry_type | VARCHAR(30) | tecnico / medico / comportamiento |
| entry_title | VARCHAR(180) | |
| entry_notes | TEXT nullable | |
| created_by | FK users.id nullable | ON DELETE SET NULL |
| created_at | DATETIME | |

### 4.3 `mod_clientes_peludos_agenda`
| campo | tipo | descripción |
|-------|------|-------------|
| id | BIGINT PK | |
| pet_id | FK pets.id | ON DELETE CASCADE |
| event_title | VARCHAR(180) | |
| event_start | DATETIME | |
| event_end | DATETIME | |
| event_status | VARCHAR(30) | pending / confirmed / cancelled |
| notes | TEXT nullable | |
| created_at | DATETIME | |

### 4.4 `mod_clientes_peludos_states`
Estados personalizados con color y flag `is_default`.
Valores seed: Activo, Inactivo, En tratamiento.

### 4.5 `mod_clientes_peludos_tags`
Etiquetas con color. Se usan como CSV en `pets.temperament_tag`.
Valores seed: Pelo largo, Nervioso, Agresivo.

### 4.6 `mod_clientes_peludos_breeds`
Catálogo de razas predefinidas para autocompletar.
Valores seed: Beagle, Golden Retriever, Labrador, Pastor Alemán, Bulldog.

---

## 5. Flujo funcional exacto

### 5.1 Vista panel (`views/panel.php`)
- Carga lista paginada de mascotas con filtros: búsqueda, estado, etiqueta, alerta médica
- Buscador con dropdown de resultados en tiempo real (via `action=search_pets`)
- Formulario modal para crear nueva mascota (via `action=create_pet`)
- Toggle vista lista / tarjetas
- Modal filtros avanzados con gestión de estados y etiquetas (via `action=settings`)
- Selector inline de estado por mascota (via `action=update_pet_status`)
- Selector inline de etiquetas (via `action=update_pet_tags`)
- Modo bulk: seleccionar múltiples → asignar etiqueta / cambiar estado / eliminar / exportar CSV
- Click en mascota → navega a `view=clientes_peludos_expediente&id=X`

### 5.2 Vista expediente (`views/expediente.php`)
- Ficha completa del animal con historial, agenda y alerta médica
- Modal edición ficha (via `action=update_pet`)
- Modal añadir entrada historial (via `action=add_historial`)
- Botón abrir media picker (integración `core_media`)
- Volver al panel

### 5.3 Vista admin (`views/admin.php`)
- Estadísticas globales: total expedientes, entradas historial, eventos agenda, alertas médicas
- Listado de integraciones activas del módulo

### 5.4 `action=create_pet` (POST)
- Campos: `pet_name` (requerido), `client_id` (requerido), `breed`, `age_years`, `status`, `coat_type`, `temperament_tag`, `last_service`, `medical_alert`, `medical_severity`
- Valida cliente existe en `clients`
- Valida status contra estados conocidos y personalizados
- Construye `medical_alert` con prefijo `[severidad]`
- Retorna `['ok' => true, 'message' => '...']` o `['ok' => false, 'error' => '...']`

### 5.5 `action=update_pet` (POST)
- Igual que create pero actualiza en lugar de insertar
- Retorna `['ok' => true, 'redirect' => 'router.php?view=clientes_peludos_expediente&id=X']`

### 5.6 `action=add_historial` (POST)
- Campos: `pet_id`, `entry_type`, `entry_title`, `entry_notes`, `redirect_to`
- También acepta campos `visit_date`, `service_name`, `price_amount`, `notes_tech` para componer título automáticamente
- Actualiza `last_service` del animal
- Retorna `['ok' => true, 'redirect' => '...']`

### 5.7 `action=bulk_actions` (POST)
- Sub-acciones: `assign_tags`, `delete_pets`, `change_status`
- Campo `pet_ids` (JSON array de IDs)

### 5.8 `action=settings` (POST)
- Sub-acciones CRUD: `create`, `update`, `delete`
- Tipos: `state`, `tag`, `breed`
- Auto-crea tablas si no existen (fallback de instalación)

### 5.9 `action=export_pets` (POST)
- Genera CSV con BOM UTF-8 para compatibilidad Excel
- Separador `;`

---

## 6. Mounts: comportamiento

### 6.1 Dashboard widgets (×4)
- `dashboard_widget.php` — KPI total + activos + alertas
- `dashboard_widget_status.php` — donut chart distribución por estado
- `dashboard_widget_breeds.php` — bar/pie chart distribución por raza
- `dashboard_widget_trend.php` — line chart evolución de altas 15 días
- Todos usan `_dashboard_metrics.php` como helper compartido (SQLite compatible)

### 6.2 Panel cliente (`client_panel.php`)
- Recibe `$module_mount_client_id` del core
- Muestra mascotas del cliente con enlace directo al expediente

### 6.3 Botón configuración (`config_button.php`)
- Monta en `admin.settings.modules`
- Carga `view=clientes_peludos_admin` vía HTMX

### 6.4 Proveedor calendario (`calendar_provider.php`)
- Monta en `calendar.providers`

---

## 7. Hooks

### 7.1 Hook IA cliente (`hooks/ai_customer_block.php`)
- Firma: `function(int $clientId, mixed $collector): void`
- Si `$collector->addBlock()` existe, añade bloque con total mascotas, activas y alertas del cliente
- Accede a `$pdo` vía `$GLOBALS['pdo']` o fallback directo

---

## 8. Endpoints públicos

### 8.1 `public/landing.php`
- GET: renderiza landing HTML con formulario de contacto
- POST: captura nombre + email en `mod_prueba_public_cta` (tabla del módulo demo base)

### 8.2 `public/status.php`
- GET: responde JSON `{ok, module, cta_count, ts}`

---

## 9. Variables del core que este módulo asume
- `$pdo` (PDO inyectado por router)
- `$_SESSION['user_id']` (opcional)
- `s(string): string` — escape HTML
- `app_public_url(string $alias): string`
- Router: `router.php?view=<view>&action=<action>`
- HTMX cargado globalmente
- Target principal: `#main-content`

---

## 10. Seguridad
Implementado:
- Prepared statements en todo SQL
- Validación de entrada en acciones
- Permisos declarados por acción en manifest
- `htmlspecialchars` en toda salida PHP

No implementado (módulo de referencia, no producción final):
- Anti-CSRF explícito por acción
- Control de ownership por registro
- Rate-limits en endpoints públicos
- Auditoría detallada

---

## 11. Reglas de compatibilidad UI
- Root por vista/mount: `data-module-root="<slug>"`
- Sin CSS global (body/html/*/button/table genérico)
- IDs/JS prefijados con slug (`cp-`, `clientes_peludos_`)
- Sin variables globales en `window` (IIFE/scope local)
- No tocar archivos fuera de `modules/clientes_peludos`

---

## 12. Matriz rápida de rutas

| Acción | Ruta |
|--------|------|
| Panel principal | `GET router.php?view=clientes_peludos_panel` |
| Ficha animal | `GET router.php?view=clientes_peludos_expediente&id=X` |
| Admin | `GET router.php?view=clientes_peludos_admin` |
| Crear mascota | `POST router.php?view=clientes_peludos_panel&action=create_pet` |
| Actualizar ficha | `POST router.php?view=clientes_peludos_expediente&id=X&action=update_pet` |
| Añadir historial | `POST router.php?view=clientes_peludos_expediente&id=X&action=add_historial` |
| Cambiar estado | `POST router.php?view=clientes_peludos_panel&action=update_pet_status` |
| Cambiar etiquetas | `POST router.php?view=clientes_peludos_panel&action=update_pet_tags` |
| Acciones bulk | `POST router.php?view=clientes_peludos_panel&action=bulk_actions` |
| Buscar | `GET router.php?view=clientes_peludos_panel&action=search_pets&q=X` |
| Exportar CSV | `POST router.php?view=clientes_peludos_panel&action=export_pets` |
| Ping | `GET router.php?view=clientes_peludos_panel&action=ping` |

---

## 13. Checklist de pruebas mínimas

1. Activar módulo en UI de módulos.
2. Abrir menú "Clientes Peludos".
3. Crear mascota vinculada a un cliente CRM y verificar que aparece en lista.
4. Editar ficha desde `expediente`.
5. Añadir entrada de historial.
6. Cambiar estado desde pill inline en panel.
7. Asignar etiqueta desde inline tag picker.
8. Bulk: seleccionar 2+ mascotas → cambiar estado → exportar CSV.
9. Filtros: estado, etiqueta, alerta médica — limpiar filtros.
10. Buscador live: escribir ≥2 chars → ver dropdown.
11. Panel cliente: abrir ficha CRM → verificar panel lateral con mascotas.
12. Dashboard: widgets de KPI, estado, raza y tendencia visibles.
13. Admin > Módulos: botón "Clientes Peludos" carga admin.
14. `GET router.php?view=clientes_peludos_panel&action=ping` → JSON `{ok:true, message:"pong"}`.
15. Verificar no hay fuga visual global en otras pantallas.

---

## 14. Comandos de validación

```bash
# Sintaxis PHP
find modules/clientes_peludos -name "*.php" | xargs -I{} php -l {}

# Validar manifests
php scripts/validate_module_manifests.php
```

---

## 15. Problemas comunes

| Error | Causa probable |
|-------|---------------|
| 404 + HTML en `resp.json()` | Ruta mal construida o acción no registrada en manifest |
| 403 | Permiso insuficiente para la acción declarada |
| Acción no ejecuta | Falta `id` en manifest o `methods` no coincide |
| Widget dashboard no aparece | Revisar `point`, `permission` y módulo habilitado |
| SQL error en install | Revisar compatibilidad de tipos y FKs según motor |

---

## 16. Estado del módulo
- Versión: `2.1.0`
- Estable como plantilla de referencia técnica y módulo funcional real.
- Compatible MySQL + SQLite.
- Cubre end-to-end todos los contratos modulares del CRM.

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en 47 controles de vistas y en los kits compartidos (migración del 2026-09-11); el resto (75 controles con clase condicional o propia del módulo) es legacy bajo el trinquete de `scripts/module_ui_primitives_baseline.json`: no aumentar.
- Selectores: compatible — `<select>` nativo con clases del shell.
- Overlays y confirmaciones: compatible — modales propios HTMX-safe; sin `window.confirm()` (modal `nxConfirm()` con promesa).
- Estados e insignias: compatible con Theme V2 (tonos por clase propia).
- Excepciones: gráficas (ECharts vía `CRMECharts`), Tabulator, `public/*.php` (documento HTML propio fuera del shell staff).

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **Sin `window.confirm()`:** las confirmaciones pasan por `nxConfirm()` (modal `role="alertdialog"` con promesa, foco atrapado, Escape cancela) en `views/panel.php`. Los manejadores delegados usan el patrón «confirmar y reproducir el clic» (`dataset.nxConfirmed`) para no reescribir su lógica.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 47 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **75** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Guard con degradación controlada fuera del core:** si no existen `<raíz>/db.php` ni `auth.php` (harness de preview) solo valida el método HTTP; en producción el bloque no se ejecuta.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php clientes_peludos`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php clientes_peludos`.
