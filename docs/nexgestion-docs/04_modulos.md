# 04 — Módulos: Arquitectura Portable

## Concepto

Un módulo de NexGestión es una **carpeta autocontenida** dentro de `modules/<slug>/` que extiende el CRM sin modificar el core. El sistema de módulos sigue el principio de "instalar/desinstalar sin romper nada".

## 53 módulos disponibles (Julio 2026)

### Módulos sectoriales

| Módulo | Sector |
|--------|--------|
| `energia` | Comercializadoras eléctricas y de gas |
| `correduria_seguros` | Corredurías de seguros |
| `broker_hipotecario` | Brokers hipotecarios |
| `hospitality_ops` | Hostelería y gestión hotelera |
| `docuinmo` | Inmobiliarias y gestión documental |
| `store_builder` | E-commerce básico sobre CRM |
| `servicio_tecnico` | Servicio técnico y reparaciones |
| `taller` | Talleres mecánicos |
| `inventario` | Control de stock y almacenes |
| `proveedores` | Gestión de proveedores y compras |
| `contracts` | Contratos y firma digital |
| `erp_logistica_ventas` | ERP de logística |
| `fichador` | Control horario y fichajes |
| `reservas` | Reservas y booking |
| `sat` | Servicio de atención técnica |

### Módulos funcionales

| Módulo | Función |
|--------|---------|
| `campañas` | Campañas de marketing |
| `whiteboards` | Pizarras colaborativas |
| `sistema_seguimientos` | Seguimiento comercial avanzado |
| `gestion_prospectos_clientes` | CRM avanzado |
| `recursos_humanos` | RRHH y gestión de personal |

## Estructura de un módulo

```
modules/<slug>/
├── manifest.json              ← Declaración: vistas, acciones, mounts, SQL, permisos
├── actions/                   ← Lógica backend (POST)
│   ├── _guard.php            ← Guard de seguridad obligatorio
│   └── *.php                 ← Acciones específicas
├── views/                     ← Vistas UI
├── mounts/                    ← Fragmentos UI inyectables en el core
├── db/                        ← SQL install/uninstall
│   ├── mysql/
│   │   ├── install.sql
│   │   └── uninstall.sql
│   └── sqlite/
│       ├── install.sql
│       └── uninstall.sql
├── public/                    ← Endpoints públicos (opcional)
├── public_endpoints/          ← Endpoints máquina-a-máquina
├── README.md                  ← Documentación para desarrolladores
├── CHANGELOG.md               ← Historial de cambios
└── BITACORA.md                ← Relevo de desarrollo (opcional)
```

## Manifest.json

El manifiesto es la **fuente de verdad** del módulo. Declara:

```json
{
  "slug": "nombre_modulo",
  "name": "Nombre legible",
  "version": "1.0.0",
  "description": "Descripción del módulo",
  "icon": "icon-name",
  "views": [
    {
      "id": "vista_principal",
      "title": "Título de la vista",
      "permissions": ["permiso.ver"]
    }
  ],
  "actions": [
    {
      "id": "accion_ejemplo",
      "methods": ["POST"],
      "permission": "permiso.editar"
    }
  ],
  "mounts": {
    "client.profile.panels": "mounts/panel_cliente.php",
    "dashboard.widgets": "mounts/widget_dashboard.php"
  },
  "depends_on": [],
  "conflicts_with": [],
  "suggests": [],
  "provides": ["capacidad.ejemplo"],
  "consumes": ["crm.automation.actions"],
  "staff_mobile": {
    "title": "Módulo Móvil",
    "icon": "smartphone",
    "screen_type": "list_v1",
    "permission": "modulo.ver",
    "operations": [
      {
        "id": "listar",
        "method": "GET",
        "permission": "modulo.ver"
      }
    ]
  }
}
```

## Ciclo de vida

```
Instalación → Activación → Uso → Desactivación → Desinstalación
```

- **Instalar**: ejecuta `db/<driver>/install.sql`, registra en catálogo
- **Activar**: habilita vistas, acciones, mounts y permisos
- **Usar**: el módulo funciona normalmente
- **Desactivar**: oculta el módulo pero conserva datos
- **Desinstalar**: ejecuta `db/<driver>/uninstall.sql`, elimina permisos

## Dependencias entre módulos

| Regla | Comportamiento |
|-------|---------------|
| `depends_on: ["modulo_a"]` | No se puede instalar si falta el módulo A |
| `conflicts_with: ["modulo_b"]` | No se puede instalar si el módulo B está activo |
| `suggests: ["modulo_c"]` | Aviso informativo, no bloqueante |
| `provides: ["capacidad.x"]` | Declara capacidades que otros módulos pueden consumir |
| `consumes: ["capacidad.y"]` | Declara capacidades que necesita del core u otros módulos |

## Mount points disponibles

Los mounts son puntos de inyección donde un módulo puede insertar UI:

| Mount | Ubicación |
|-------|-----------|
| `sidebar.main` | Barra lateral de navegación |
| `admin.settings.modules` | Sección de ajustes de administración |
| `topbar.actions` | Acciones rápidas dentro del menú contextual `Acciones` |
| `topbar.icons` | Iconos/utilidades persistentes del topbar global |
| `dashboard.widgets` | Widgets del dashboard principal |
| `client.profile.panels` | Paneles extra en la ficha de cliente |
| `prospect.profile.panels` | Paneles extra en la ficha de prospecto |

## Seguridad de módulos

### Guard obligatorio

Todo módulo debe tener `actions/_guard.php` (o equivalente `_common.php`) con:

```php
// 1. Validar método HTTP permitido
// 2. Validar Same-Origin/CSRF en mutaciones (POST/PUT/PATCH/DELETE)
// 3. Exigir sesión staff autenticada
// 4. Verificar módulo instalado + habilitado
// 5. Verificar acceso del grupo al módulo
// 6. Verificar permiso granular de la acción
```

### Tipos de superficies

- `actions/*.php` → Acciones staff internas (requieren guard)
- `public_endpoints` → Endpoints máquina-a-máquina (contrato de seguridad propio)
- Webhooks/callbacks → Superficies especiales con política documentada

## Tienda de módulos

- URL: `https://store.nexgestion.es`
- Los módulos se publican, se revisan y se listan en la tienda
- Partners pueden **vender** sus módulos
- Comisiones automáticas por venta
- Los clientes instalan módulos desde el CRM con un clic
- El Control Plane gestiona la sincronización de módulos

## Automatización modular

Los módulos pueden participar en el sistema de automatizaciones del core:

### Nodos de automatización

Declarando `automation_nodes` en el manifiesto, un módulo aporta nodos al builder visual:

```json
{
  "automation_nodes": [
    {
      "key": "mi_modulo.evento_x",
      "type": "trigger",
      "title": "Cuando ocurre X en Mi Módulo",
      "tags": ["mi_modulo", "evento"]
    }
  ]
}
```

### Acciones canónicas

Los módulos pueden ejecutar acciones core sin depender de SSE ni daemons propios:

```php
app_module_automation()->notify_bell(...)
app_module_automation()->create_task(...)
app_module_automation()->create_note(...)
app_module_automation()->create_calendar_event(...)
app_module_automation()->fire_webhook(...)
```

### Lifecycle (vencimientos)

El hook `module.lifecycle.collect` permite a los módulos registrar deadlines para que el core los procese vía cron unificado.

## Pagos desde módulos

Cualquier módulo puede cobrar usando el motor de pagos del core:

1. El módulo valida el importe
2. Llama a `app_payments()->createOrder(...)` con `source_module` y `source_ref`
3. Llama a `app_payments()->createCheckoutForOrder(...)` y recibe la URL de pago
4. El core procesa Stripe y notifica al módulo vía webhook

## Módulos mobile

Un módulo puede declarar `staff_mobile` en su manifiesto para exponer operaciones a la app Flutter:

- Tipos de pantalla: `list_v1`, `form_v1`, `time_clock_v1`
- Las operaciones se ejecutan vía API REST con validación completa
- Los adaptadores PHP quedan del lado servidor (el móvil no ve rutas internas)
- El fichador es el piloto de referencia

## Reglas para creadores de módulos

1. El slug se toma del `manifest.json`, no del nombre de carpeta
2. Toda acción staff debe pasar por el guard
3. No crear dependencias de rutas inventadas (`includes/auth.php`, `includes/csrf.php`)
4. Los endpoints públicos no heredan el guard staff: tienen su propio contrato
5. La lógica de negocio vive en el módulo; el core solo aporta capacidades genéricas
6. Si una capacidad es transversal a varios módulos, debe extraerse al core
