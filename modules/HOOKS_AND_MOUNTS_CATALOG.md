# Hooks and Mounts Catalog

Catalogo publico de superficies donde un modulo puede montarse o aportar contexto.

Objetivo:
- evitar que cada modulo "descubra" puntos de montaje leyendo manifests ajenos;
- separar claramente mounts UI, providers y hooks semanticos;
- dar una base comun a las IAs que trabajan solo dentro de `modules/`.

## 1. Mounts UI

### `sidebar.main`

Uso:
- entrada principal del modulo en sidebar staff.

Esperado:
- enlace estable al panel principal del modulo;
- icono y naming alineados con el shell;
- permiso de lectura del panel principal.

### `dashboard.widgets`

Uso:
- widgets de resumen o KPI para dashboard del CRM.

Esperado:
- contenido compacto;
- no depender de JS pesado si no es necesario;
- enlazar al panel del modulo o a una vista relevante.

### `client.profile.panels`

Uso:
- paneles o pestañas dentro del perfil de cliente.

Esperado:
- mostrar informacion directamente relacionada con el cliente;
- no duplicar paneles ya existentes del core si basta con una vista resumida;
- el panel debe ser autosuficiente para un perfil abierto directamente.

Contexto público inyectado:
- `$module_mount_client` y `$module_mount_client_id`;
- `$module_mount_tab_id` cuando se pinta dentro de una pestaña;
- `$module_mount_profile_pagination_url`, `$module_mount_target` y `$module_mount_swap` para navegación contextual.

### `prospect.profile.panels`

Uso:
- paneles o pestañas dentro del perfil de prospecto, antes de su conversión.

Esperado:
- mostrar información comercial o de cualificación asociada al prospecto;
- no asumir que el prospecto ya tiene cliente;
- si ya se convirtió, tratar `$module_mount_client_id` como referencia opcional.

Contexto público inyectado:
- `$module_mount_prospect_id`;
- `$module_mount_client_id` (cero si todavía no existe cliente convertido);
- `$module_mount_tab_id`, `$module_mount_target` y `$module_mount_swap`.

### `layout.widgets`

Uso:
- widgets reubicables del layout builder del CRM.

Esperado:
- declarar `scope`, `defaults` y `constraints`;
- comportarse bien en desktop/tablet/mobile.

Contexto público inyectado:
- `$module_mount_client` y `$module_mount_client_id`;
- `$module_mount_target` y `$module_mount_swap`.

### Contexto de `dashboard.widgets`

Los widgets reciben `$module_mount_widget_id`, `$module_mount_target` y
`$module_mount_swap`, además de `$module_mount`. No deben depender de que una
ficha de cliente o prospecto esté abierta: enlazan a una vista declarada del
módulo cuando necesitan detalle.

### `admin.settings.modules`

Uso:
- entradas auxiliares en configuracion/administracion modular.

Esperado:
- solo si el modulo necesita configuracion administrativa real;
- no usarlo como acceso principal si ya existe panel funcional en sidebar.

## 2. Providers y superficies de datos

### `calendar.providers`

Uso:
- proyectar eventos de modulo en el calendario del CRM.

Esperado:
- aportar eventos canonicos del modulo;
- no crear tareas falsas si existe tarea real del CRM;
- usarlo como proyeccion, no como sustituto del dominio nativo.
- respetar el rango `month_start` / `month_end` entregado en `$calendar_provider_context`; un provider no puede devolver su histórico completo.

Casos tipicos:
- vencimientos;
- reservas;
- mantenimientos;
- renovaciones;
- entregas o hitos.

## 3. Hooks IA/contexto

### `ai.context.customer`

Uso:
- enriquecer el contexto IA de un cliente.

Esperado:
- resumen operativo del modulo sobre ese cliente;
- proximos hitos, riesgo, deuda, renovaciones, incidencias o contratos;
- texto compacto y accionable.

### `ai.context.prospect`

Uso:
- enriquecer el contexto IA de un prospecto.

Esperado:
- estado comercial del modulo;
- riesgo, scoring, oportunidad o necesidades detectadas.

### `ai.context.ticket`

Uso:
- aportar contexto del modulo cuando un ticket toca su dominio.

Esperado:
- estado de expediente, reserva, orden o entidad vinculada;
- datos suficientes para responder o clasificar mejor.

## 4. Reglas para usar hooks

- El hook debe describir negocio, no estructura SQL.
- Si el modulo no tiene informacion util, devolver bloque vacio o no montar hook.
- Evitar bloques gigantes o puramente historicos.
- Priorizar:
  - estado actual
  - siguientes pasos
  - riesgo o bloqueo
  - referencias cruzadas utiles

## 5. Naming recomendado

Para mounts:
- `modulo_sidebar`
- `modulo_dashboard`
- `modulo_client_panel`

Para hooks IA:
- `modulo_ai_customer_context`
- `modulo_ai_prospect_context`
- `modulo_ai_ticket_context`

## 6. Superficies observadas y estables

Estables y recomendadas:
- `sidebar.main`
- `dashboard.widgets`
- `client.profile.panels`
- `layout.widgets`
- `calendar.providers`
- `ai.context.customer`
- `ai.context.prospect`
- `ai.context.ticket`

El contrato MCP `module.hooks` es la fuente estructurada de estos puntos y de
sus variables de contexto. Esta guía explica el uso; no sustituye el contrato
cuando se desarrolla desde un agente.

## 7. Lo que no debe hacerse

- no inventar anchors nuevos sin documentarlos localmente;
- no usar un mount UI para pasar datos estructurados a IA;
- no usar `calendar.providers` como almacenamiento;
- no montar paneles que dependan de conocer internals del core.

## 8. Relacion con capacidades

Leer junto con:
- `modules/CORE_CAPABILITIES.md`
- `modules/AI_AGENTIC_RUNTIME.md`
