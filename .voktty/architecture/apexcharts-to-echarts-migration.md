# Migración completa de ApexCharts a Apache ECharts

## Objetivo

Eliminar ApexCharts del CRM, de sus módulos y de la carga global. Apache ECharts
será el único motor de gráficas soportado por el core, con contratos explícitos
para módulos internos y externos.

## Plan y criterios de salida

- [x] Inventariar los usos declarativos, directos, cargadores, CDN y documentación.
- [x] Consolidar el contrato de gráficas del core en `CRMECharts` y comprobar que
  cubre los tipos y opciones usados por las vistas declarativas.
- [x] Migrar las vistas declarativas de core y módulos de
  `data-crm-chart="apex"` a `data-crm-chart="echarts"`.
- [x] Reescribir los consumidores directos de `new ApexCharts(...)`, incluido el
  router aislado de módulos y cualquier CDN, usando la API de ECharts.
- [x] Actualizar el laboratorio de gráficas para que pruebe únicamente ECharts.
- [x] Retirar el cargador, el script global, el adaptador y el proveedor de
  ApexCharts cuando no haya consumidores restantes.
- [x] Actualizar la documentación técnica y de módulos para declarar ECharts como
  contrato único, sin referencias operativas a ApexCharts.
- [x] Validar: sintaxis PHP/JS, búsqueda estática sin cargas o instancias de
  ApexCharts, y pruebas visuales de dashboard, módulos y navegación HTMX.

## Guardas de seguridad

- No se elimina el proveedor ni la carga global hasta que todos sus consumidores
  hayan sido migrados y validados.
- Las configuraciones declarativas conservan el contrato `data-chart-config`; el
  core las traduce a opciones ECharts, evitando cambios funcionales en cada vista.
- Las rutas con gráficas directas se convierten de forma individual y se prueban
  antes de retirar cualquier compatibilidad.
