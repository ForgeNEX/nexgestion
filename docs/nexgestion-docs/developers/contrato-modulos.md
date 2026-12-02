# Contrato de Módulos — Especificación Técnica

> Este documento es la referencia canónica para desarrolladores que crean módulos para NexGestión.
> La fuente original está en `PROMPTS/dominios/MODULOS.md` del repositorio CRM (zona roja).
> Esta es nuestra copia de trabajo actualizada.

---

## 1. Manifiesto (`manifest.json`)

### Esquema completo

```json
{
  "slug": "string (obligatorio, único)",
  "name": "string (obligatorio, legible)",
  "version": "string (semver)",
  "description": "string",
  "icon": "string (nombre icono Lucide)",
  "views": [
    {
      "id": "string (obligatorio)",
      "title": "string",
      "permissions": ["string (array no vacío)"]
    }
  ],
  "actions": [
    {
      "id": "string (obligatorio)",
      "methods": ["GET|POST|PUT|PATCH|DELETE"],
      "permission": "string"
    }
  ],
  "mounts": {
    "sidebar.main": "ruta/al/archivo.php",
    "admin.settings.modules": "ruta/al/archivo.php",
    "topbar.actions": "ruta/al/archivo.php",
    "topbar.icons": "ruta/al/archivo.php",
    "dashboard.widgets": "ruta/al/archivo.php",
    "client.profile.panels": "ruta/al/archivo.php"
  },
  "depends_on": ["slug_modulo"],
  "conflicts_with": ["slug_modulo"],
  "suggests": ["slug_modulo"],
  "provides": ["capacidad.nombre"],
  "consumes": ["capacidad.nombre"],
  "automation_nodes": [
    {
      "key": "string (único)",
      "type": "trigger|condition|action",
      "title": "string",
      "tags": ["string"]
    }
  ],
  "staff_mobile": {
    "title": "string",
    "icon": "string",
    "order": 0,
    "screen_type": "list_v1|form_v1|time_clock_v1",
    "permission": "string",
    "operations": [
      {
        "id": "string",
        "method": "GET|POST|PUT|PATCH|DELETE",
        "permission": "string"
      }
    ]
  },
  "public_route_aliases": ["string"],
  "integration_points": {
    "register_hooks": [
      {
        "anchor": "string",
        "provider": "ruta/al/provider.php"
      }
    ]
  }
}
```

### Reglas del manifiesto

| Regla | Detalle |
|-------|---------|
| Slug | Define la identidad del módulo. Se usa en rutas, permisos y BD. **No se deduce del nombre de carpeta.** |
| Permisos en views | Cada `view` debe declarar `permissions` (array no vacío) |
| Permisos en actions | Cada `action` debe declarar `permission` y `methods` |
| Dependencias | `depends_on` bloquea install/enable, `conflicts_with` bloquea install/enable, `suggests` es informativo |
| Capacidades | `provides` expone, `consumes` requiere. Dot notation (`crm.automation.actions`) |

---

## 2. Seguridad

### Guard de acciones staff

**Toda acción en `actions/*.php` debe incluir el guard** (`_guard.php` o `_common.php`) que valide:

1. ✅ Método HTTP permitido
2. ✅ Same-Origin / CSRF en mutaciones (POST, PUT, PATCH, DELETE)
3. ✅ Sesión staff autenticada
4. ✅ Módulo instalado + habilitado
5. ✅ Acceso del grupo al módulo
6. ✅ Permiso granular de la acción

### Tipos de superficies

| Superficie | Seguridad |
|------------|-----------|
| `actions/*.php` | Guard staff obligatorio |
| `public_endpoints` | Contrato de seguridad propio (no hereda el guard) |
| Webhooks / callbacks | Documentar política de autenticación |
| `public/` | Acceso público controlado |

### Prohibiciones

- ❌ Usar `includes/auth.php` o `includes/csrf.php` (no existen)
- ❌ Inferir el slug del nombre de carpeta (usar `manifest.json`)
- ❌ Crear acciones sin guard
- ❌ Mezclar lógica staff con endpoints públicos

---

## 3. Ciclo de vida

```
           install.sql
              ↓
Disco → Instalado → Activado → En uso → Desactivado → Desinstalado
              ↑                      ↓                 ↓
         manifests              se oculta         uninstall.sql
                              (datos seguros)    (limpieza total)
```

### SQL de instalación

- `db/mysql/install.sql` — ejecutado en instalación
- `db/sqlite/install.sql` — ejecutado en instalación (modo portable)
- Crear tablas con prefijo del módulo (ej: `mod_mi_modulo_registros`)
- No asumir que otras tablas existen

### SQL de desinstalación

- `db/mysql/uninstall.sql` — ejecutado en desinstalación
- `db/sqlite/uninstall.sql` — ejecutado en desinstalación
- ⚠️ **Destructivo**: el usuario debe confirmar

---

## 4. Integración con el core

### Dependencias permitidas

```
✅ db.php
✅ helpers.php
✅ auth.php
✅ src/Modulos/GestorModulos.php
✅ Servicios del core vía App\*
✅ Primitivas UI (CoreSelect, CoreFilePond, etc.)
✅ Pagos vía app_payments()
✅ Automatización vía app_module_automation()
```

### Prohibido

```
❌ Modificar archivos del core
❌ Depender de rutas inventadas
❌ Usar $_SESSION directamente (usar helpers de auth)
❌ Incluir SDKs de pago (Stripe, PayPal) — usar Payments Core
❌ Crear APIs paralelas — usar la REST del core
```

---

## 5. Navegación y UI

### Registrar vistas

Las vistas declaradas en `manifest.json` → `views[]` aparecen automáticamente en:
- Menú de navegación (sidebar)
- Sistema de permisos
- Spotlight (búsqueda global)

### Montar UI

Los mounts inyectan fragmentos en puntos concretos del core sin modificar sus archivos.

Ejemplo `mounts/panel_cliente.php`:
```php
<?php
// $client_id está disponible en este contexto
$datos = obtenerDatosModulo($pdo, $client_id);
?>
<div class="mt-4">
  <h3>Mi Módulo</h3>
  <p>Datos: <?= htmlspecialchars($datos['resumen']) ?></p>
</div>
```

---

## 6. Módulos mobile

El contrato `staff_mobile` expone operaciones a la app Flutter:

- El manifiesto declara qué operaciones están disponibles
- El core publica descriptores seguros vía `GET /api/v1/staff/modules`
- Las operaciones se ejecutan por `POST /api/v1/staff/modules/{slug}/{operation}`
- El dispatcher valida módulo, grupo, permiso y método
- Los adaptadores PHP quedan del lado servidor

---

## 7. Automatizaciones

### Nodos de automatización

```json
{
  "automation_nodes": [
    {
      "key": "mi_modulo.nuevo_registro",
      "type": "trigger",
      "title": "Nuevo registro en Mi Módulo",
      "tags": ["mi_modulo"]
    }
  ]
}
```

### Lifecycle

```php
// En hooks/lifecycle_collect.php
$collector->addDeadline([
    'event_key' => 'mi_modulo.vencimiento',
    'entity_id' => $id,
    'due_at' => '2026-08-01',
    'actions_due_today' => ['notify_bell', 'create_task'],
    'actions_overdue' => ['create_task']
]);
```

---

## 8. Tienda de módulos

Para publicar en la tienda:

1. El módulo debe tener `manifest.json` válido
2. Pasar la validación: `php scripts/validate_module_manifests.php`
3. Tener guards correctos en todas las acciones
4. Documentación (`README.md`) completa
5. Si es de pago: precio definido en el manifiesto
6. Publicar desde el panel de partner en `store.nexgestion.es`

---

## 9. Validación

Antes de entregar un módulo, verifica:

```bash
# Sintaxis PHP de todas las acciones
find modules/mi_modulo/actions -name "*.php" -exec php -l {} \;

# Validar manifiesto
php scripts/validate_module_manifests.php

# Buscar patrones prohibidos
rg "includes/auth.php" modules/mi_modulo/
rg "includes/csrf.php" modules/mi_modulo/
```
