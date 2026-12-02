# Contrato del Centro de Informes

El Centro de Informes es una superficie core independiente de `dashboard`.
Su ruta base es `admin.php?view=informes` y su catálogo se organiza por
familia, sección, grupo y módulo. Las familias son los Tabs principales
(Comercial, Actividad, Gestión económica, Operaciones y Equipo); los informes
relacionados se seleccionan dentro de la familia activa. Un informe no debe añadir una rama específica en
`admin.php`, `router.php` ni en la vista core: debe registrarse mediante el
mount `reports.catalog`.

## Mount de módulo

El manifiesto declara el punto y un fichero dentro de `mounts/`:

```json
{
  "id": "proyectos_reportes_catalogo",
  "point": "reports.catalog",
  "file": "reports_catalog.php",
  "order": 200,
  "permission": "proyectos_informes.ver"
}
```

El fichero recibe `$report_catalog` y `$report_mount`. Solo debe registrar
definiciones; no debe imprimir HTML:

```php
<?php

require_once __DIR__ . '/../includes/reportes.php';

$report_catalog->register([
    'id' => 'proyectos.horas_por_usuario',
    'module' => 'proyectos',
    'section' => 'modulos',
    'section_label' => 'Módulos',
    'group' => 'proyectos',
    'group_label' => 'Proyectos',
    'family' => 'operaciones',
    'family_label' => 'Operaciones',
    'family_order' => 50,
    'title' => 'Horas por usuario',
    'summary' => 'Horas registradas por persona y periodo.',
    'icon' => 'timer',
    'order' => 10,
    'permission' => 'informes.ver',
    'export_permission' => 'informes.exportar',
    'formats' => ['csv', 'xlsx', 'pdf'],
    'filters' => [
        ['id' => 'from', 'type' => 'date', 'label' => 'Desde'],
        ['id' => 'to', 'type' => 'date', 'label' => 'Hasta'],
    ],
    'columns' => [
        ['key' => 'user_name', 'label' => 'Usuario', 'type' => 'text'],
        ['key' => 'hours', 'label' => 'Horas', 'type' => 'number'],
    ],
    'provider' => ProyectosHorasProvider::class,
]);
```

## Proveedor de datos

El proveedor implementa `App\Reports\ReportProviderInterface` y devuelve un
`App\Reports\ReportResult`. El resultado contiene columnas, filas, totales,
metadatos y gráficos opcionales. El core usa la misma salida para la tabla, el
detalle, CSV, XLSX y PDF.

Los módulos siguen siendo propietarios de sus consultas, estados y reglas de
negocio. El core solo controla la envoltura, permisos, navegación y salida.

## Formatos

- `csv`: UTF-8 con BOM y separador `;`.
- `xlsx`: XLSX real mediante PhpSpreadsheet.
- `pdf`: PDF generado por Dompdf cuando está disponible.

Un informe puede limitar sus formatos mediante `formats`. La exportación se
valida contra el permiso `export_permission` del módulo y debe conservar los
filtros utilizados en la consulta.

La vista core ofrece a cada informe visible:

- exportación en los formatos declarados por el proveedor;
- filtros de periodo (`from`/`to`) y rangos rápidos;
- búsqueda local sobre las filas renderizadas;
- paginación local configurable a 10, 25 o 50 filas por página.

Las descargas se solicitan como navegación normal al endpoint de exportación;
no deben pasar por HTMX ni intentar insertar el binario dentro de
`#main-content`.

Los proveedores deben devolver el conjunto completo de filas para que CSV,
XLSX y PDF no queden limitados por la paginación de pantalla. Si un informe
puede producir miles de filas, el proveedor debe incorporar paginación o
agregación en su propia consulta antes de publicarlo en el catálogo.

Los gráficos pueden agrupar los datos para facilitar la lectura, pero `rows`
debe conservar registros tangibles cuando el informe representa entidades del
CRM: nombre o título, estado, fechas y contexto suficiente para identificar
cada resultado. La primera columna debe incluir `detail_url` cuando exista una
vista de detalle; esa misma fila es la que se muestra en la tabla, se busca,
se pagina y se exporta.

## Identidad y seguridad

Los identificadores son namespaced (`modulo.informe`). Los mounts se filtran
por instalación, activación, acceso al módulo y permiso antes de entrar al
catálogo. Los proveedores nunca deben aceptar nombres de tabla ni SQL desde
parámetros del navegador; los filtros se validan y se traducen a parámetros
preparados.

## Compatibilidad

`/v1/dashboard` y los widgets `dashboard.widgets` siguen siendo contratos
independientes. Un módulo puede publicar un KPI resumido en el dashboard y un
informe profundo en `reports.catalog` sin duplicar la navegación ni convertir
el dashboard en una superficie BI.

## Informes CRM core

El catálogo base publica actualmente `crm.prospectos_estado`,
`crm.clientes_etapa` y `crm.tareas_estado`. Los dos últimos alimentan las
áreas Clientes y Tareas del directorio y reutilizan sus estados normalizados;
no crean filtros paralelos ni alteran los listados operativos.

La familia Gestión económica añade `gestion.propuestas_estado`,
`gestion.presupuestos_estado` y `gestion.gastos_categoria`. Sus proveedores
leen las tablas operativas de propuestas, presupuestos y gastos, respetan el
grupo de acceso, el rango temporal y entregan cada documento o gasto como una
fila exportable, mientras el gráfico resume estados o categorías.

Los módulos también deben conservar esta separación entre detalle y resumen.
El mount de Proyectos publica `proyectos.carga_equipo`,
`proyectos.proyectos_por_fase` y `proyectos.horas_registradas`: el primero
resume la carga por persona; el segundo muestra cada proyecto activo con fase,
cliente, responsable, salud y avance; el tercero muestra cada registro del
timesheet con fecha, proyecto, tarea, persona, horas, origen y nota. En los dos
últimos casos el gráfico mantiene la agregación por fase o persona, pero la
tabla y las exportaciones operan sobre filas tangibles con enlace al detalle.
