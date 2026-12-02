# Guía del Desarrollador — NexGestión CRM

---

## Primeros pasos

NexGestión es un CRM extensible construido con **PHP 8.3 nativo** (sin framework), **Alpine.js + HTMX + Tailwind CSS** en el frontend, y **MariaDB** como base de datos.

### Lo que puedes hacer como desarrollador

1. **Crear módulos** que extienden el CRM sin tocar el core
2. **Integrar sistemas externos** vía API REST
3. **Desarrollar agentes IA** sobre la capa agéntica
4. **Personalizar** vistas, temas y comportamientos
5. **Vender módulos** en la tienda

---

## Arquitectura

```
/
├── router.php          ← Router único (HTMX + vistas + acciones)
├── admin.php           ← Shell del CRM para staff
├── portal.php          ← Portal del cliente
├── api/index.php       ← API REST v1
├── src/                ← Lógica core (46 carpetas)
├── actions/            ← Handlers de acciones POST (32 carpetas)
├── views/              ← Vistas y partials
├── modules/            ← Módulos instalables (tú trabajas aquí)
├── themes/             ← Temas visuales
└── assets/js/          ← JS del frontend (Alpine.js, HTMX)
```

### Principio fundamental

**Reutilizar → Componer → Extraer → Crear**

Antes de escribir código nuevo:
1. Busca si ya existe una capacidad similar en el core
2. Mira si puedes extenderla o componerla
3. Si es transversal, extráela al core
4. Solo crea desde cero si nada de lo anterior aplica

---

## Crear un módulo

### Estructura mínima

```
modules/mi_modulo/
├── manifest.json          ← Obligatorio: declara qué es el módulo
├── actions/
│   ├── _guard.php        ← Guard de seguridad (obligatorio)
│   └── mi_accion.php     ← Acciones staff
├── views/
│   └── principal.php     ← Vistas
├── mounts/                ← Fragmentos UI inyectables (opcional)
├── db/
│   ├── mysql/
│   │   ├── install.sql
│   │   └── uninstall.sql
│   └── sqlite/
│       ├── install.sql
│       └── uninstall.sql
└── README.md
```

### Manifest.json mínimo

```json
{
  "slug": "mi_modulo",
  "name": "Mi Módulo",
  "version": "1.0.0",
  "description": "Descripción breve",
  "icon": "package",
  "views": [
    {
      "id": "mi_modulo_principal",
      "title": "Mi Módulo",
      "permissions": ["mi_modulo.ver"]
    }
  ],
  "actions": [
    {
      "id": "mi_accion",
      "methods": ["POST"],
      "permission": "mi_modulo.editar"
    }
  ]
}
```

### Guard de seguridad (`actions/_guard.php`)

```php
<?php
// Cargar dependencias del core
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../../../auth.php';
require_once __DIR__ . '/../../../src/Modulos/GestorModulos.php';

// Validar método HTTP
$allowed_methods = ['POST'];
if (!in_array($_SERVER['REQUEST_METHOD'], $allowed_methods)) {
    http_response_code(405);
    die(json_encode(['ok' => false, 'message' => 'Método no permitido']));
}

// Validar Same-Origin en mutaciones
if (in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT', 'PATCH', 'DELETE'])) {
    // Verificar origen o CSRF
}

// Exigir sesión staff
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    die(json_encode(['ok' => false, 'message' => 'No autenticado']));
}

// Verificar módulo instalado y habilitado
$gestor = new \App\Modulos\GestorModulos($pdo);
if (!$gestor->isModuleEnabled('mi_modulo')) {
    http_response_code(403);
    die(json_encode(['ok' => false, 'message' => 'Módulo no disponible']));
}

// Verificar permiso granular
// ...
```

---

## API REST

### Endpoint base
```
https://<tenant>.nexgestion.es/api/v1
```

### Autenticación

```bash
curl -H "Authorization: Bearer <api_key>" \
     -H "X-Agent-Name: MiApp" \
     "https://tenant.nexgestion.es/api/v1/clients"
```

### Ejemplo: Crear un cliente

```bash
curl -X POST \
  -H "Authorization: Bearer <api_key>" \
  -H "Content-Type: application/json" \
  -d '{"name":"Nuevo Cliente S.L.","client_type":"empresa","email":"info@nuevocliente.com","phone":"+34600000000"}' \
  "https://tenant.nexgestion.es/api/v1/clients"
```

### Ejemplo: Crear un presupuesto vía capa agéntica

```bash
curl -X POST \
  -H "Authorization: Bearer <api_key>" \
  -H "X-Agent-Name: MiApp" \
  -H "Content-Type: application/json" \
  -d '{
    "title": "Presupuesto Servicios Web",
    "client_id": 42,
    "items": [
      {"concept": "Desarrollo web", "quantity": 1, "unit_price": 2500},
      {"concept": "Mantenimiento anual", "quantity": 1, "unit_price": 600}
    ]
  }' \
  "https://tenant.nexgestion.es/api/v1/agent/actions/create_budget"
```

---

## Mount points

Los mounts son puntos donde inyectar UI sin modificar el core:

```json
{
  "mounts": {
    "topbar.actions": "mounts/accion_topbar.php",
    "client.profile.panels": "mounts/panel_cliente.php",
    "dashboard.widgets": "mounts/widget_dashboard.php"
  }
}
```

En tu mount, recibes las variables de contexto (`$client_id`, `$pdo`, etc.).

---

## Primitivas UI disponibles

No reinventes controles. Usa las primitivas del core:

| Necesitas | Usa |
|-----------|-----|
| Select enriquecido | `data-core-select` / `CoreSelect` |
| Upload de archivos | `data-core-filepond` / `CoreFilePond` |
| Editor de texto | `CoreRichEditor` (Editor.js) |
| Etiquetas/chips | `CoreTagify` |
| Menú contextual | `CorePines.openContextMenu(...)` |
| Panel lateral | `CorePines.openSlideover(...)` |
| Tooltip | `data-core-pines-tooltip="1"` |
| Gráficos | `CRMECharts` (Apache ECharts) |
| Mapa | `CRMAssetLoader.load('geo')` (Leaflet) |
| Calendario | `FullCalendar` |

### Ejemplo: tabla con el estándar del CRM

```php
<?php
// Toolbar estándar
include 'views/partials/core_table_toolbar.php';
// Panel de filtros
include 'views/partials/core_table_filters_panel.php';
// Panel de columnas
include 'views/partials/core_table_columns_panel.php';
?>
<div class="card">
  <table>...</table>
</div>
<?php
// Footer con paginación
include 'views/partials/core_table_footer.php';
?>
```

---

## Pagos desde un módulo

```php
// 1. Crear orden de pago
$order = app_payments()->createOrder([
    'source_module' => 'mi_modulo',
    'source_ref' => 'mi_modulo_order_' . $id,
    'amount_total_cents' => 5000,  // 50.00 €
    'currency' => 'EUR',
    'title' => 'Mi producto'
]);

// 2. Crear checkout
$checkout = app_payments()->createCheckoutForOrder($order['id'], [
    'success_url' => 'https://.../success',
    'cancel_url' => 'https://.../cancel'
]);

// 3. Redirigir al cliente a la URL de pago
header('Location: ' . $checkout['checkout_url']);
```

---

## Automatización desde un módulo

```php
// Notificar al staff
app_module_automation()->notify_bell([
    'user_ids' => [1, 2],
    'title' => 'Nuevo evento en Mi Módulo',
    'message' => 'Se ha creado un nuevo registro...'
]);

// Crear tarea
app_module_automation()->create_task([
    'title' => 'Revisar nuevo registro',
    'assignee_ids' => [1],
    'due_at' => '2026-08-01',
    'client_id' => $client_id
]);

// Disparar webhook
app_module_automation()->fire_webhook([
    'event' => 'mi_modulo.registro_creado',
    'payload' => ['id' => $id, 'nombre' => $nombre]
]);
```

---

## Estilo de código

- **PHP**: namespaces bajo `App\`, tipado estricto, PSR-4
- **HTML**: server-driven con HTMX (no SPA)
- **CSS**: Tailwind CSS + variables del tema V2
- **JS**: Alpine.js para interactividad ligera, `CRMAssetLoader` para dependencias bajo demanda
- **SQL**: migraciones en `db/migrations/<driver>/`, con soporte MySQL + SQLite

---

## Documentación de referencia

- [Contrato de módulos](contrato-modulos.md) — especificación técnica completa
- [05_api.md](../05_api.md) — API REST y capa agéntica
- [04_modulos.md](../04_modulos.md) — arquitectura de módulos
- [02_arquitectura.md](../02_arquitectura.md) — arquitectura general

## Documentación en el repositorio (zona roja)

Estos archivos están en el CRM y son la fuente canónica:

- `PROMPTS/iniciar.txt` — mando de inicio para IAs desarrolladoras
- `PROMPTS/arquitectura/FRAMEWORK.md` — contratos del framework
- `PROMPTS/arquitectura/REGISTRO_CAPACIDADES.md` — catálogo de capacidades
- `PROMPTS/arquitectura/CATALOGO_PATRONES_UI.md` — patrones visuales
- `PROMPTS/dominios/MODULOS.md` — contrato de módulos
- `modules/README.md` — guía externa para devs
- `modules/EXTERNAL_DEV_GUIDE.md` — guía operativa para devs externos
- `modules/modulo-prueba/PROMPT_IA.md` — plantilla de módulo
