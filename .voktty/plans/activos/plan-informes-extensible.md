# Plan: Centro de Informes extensible

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. Entregas 1 a 4 hechas -la 4 superada-,
> la 5 abierta y la 6 deliberadamente aplazada.
> Evidencia: `src/Reports/` contiene `ReportCatalog.php`, `ReportDefinition.php`,
> `ReportProviderInterface.php` y `ReportResult.php`; permisos por definicion en
> `views/informes.php:19-56`; exportacion real en `src/Reports/ReportExportService.php:19`
> con PDF por Dompdf (:64-69) y degradacion a HTML imprimible, gobernada en `router.php:1236`;
> cinco proveedores core. La entrega 4 esta SUPERADA: hay SEIS modulos externos con mount
> `reports.catalog` (`proyectos`, `energia`, `recursos_humanos`, `erp_logistica_ventas`,
> `coaching`, `correduria_seguros`), no uno, con contrato en `docs/INFORMES_CATALOG_CONTRACT.md`.
> El hero se recupero en `b069b74`. La entrega 6 esta correctamente ausente.
> FALTA:
> - NO HAY NINGUNA PRUEBA dedicada al catalogo de Informes: `ReportCatalog` no aparece en
>   ningun fichero de `tests/`. La verificacion "catalogo con y sin modulos habilitados" que
>   el plan exige no esta automatizada.
> - La entrega 5 no es dimensionable: el plan no enumera cuales son los informes legacy.
> SIGUIENTE PASO EXACTO: crear `tests/informes_catalog_contract_test.php` que construya
> `ReportCatalog::core()`, aserte los cinco informes core y sus permisos, y verifique que
> `registerModuleMounts([])` deja la navegacion estable sin modulos.
> TAMANO: 1 fichero de prueba (~80 lineas).
<!-- /auditoria-planes -->

Estado: activo · Inicio: 2026-08-03

## Objetivo

Crear una zona de Informes independiente del Dashboard, organizada por áreas y
submenús, con un catálogo de contratos que permita a `crm_core` y a los módulos
registrar informes propios. La misma definición debe servir para visualizar,
filtrar, enlazar al detalle y exportar en CSV, XLSX y PDF.

## Decisiones base

- La superficie principal se llama `Informes`; las estadísticas son una
  categoría dentro del catálogo.
- La ruta core es `admin.php?view=informes`.
- El Dashboard mantiene su función operativa y no se convierte en un BI.
- El core controla navegación, permisos, filtros comunes y exportación.
- Cada módulo conserva la propiedad de sus consultas y reglas de negocio.
- La primera versión no crea tablas de informes guardados ni snapshots.
- CSV y XLSX son formatos tabulares; PDF se ofrece como documento imprimible o
  PDF generado cuando el renderer está disponible.

## Contrato propuesto

Un informe se registra mediante el mount `reports.catalog`. El fichero del
mount recibe `$report_catalog` y registra una definición con:

- identificador namespaced (`crm.prospectos_estado`);
- sección y grupo de navegación;
- título, descripción, icono y orden;
- permiso de lectura y permiso de exportación;
- filtros y columnas declarados;
- proveedor de datos;
- formatos soportados y enlaces de drill-down.

El proveedor devuelve un resultado normalizado con metadatos, columnas, filas,
totales y configuraciones de gráficos. `ReportExportService` consume ese
resultado sin duplicar exportadores en cada módulo.

## Entregas

1. Catálogo, contrato y navegación core de Informes.
2. Exportador común CSV/XLSX/PDF.
3. Primer informe core: prospectos por estado, con rango de fechas y enlaces al
   listado filtrado.
4. Integración documental y primer módulo externo mediante `reports.catalog`.
5. Migración progresiva de informes existentes y ampliación CRM/Gestión.
6. API, informes guardados, programaciones y trabajos asíncronos solo después
   de estabilizar el contrato.

## Verificación

- PHP lint de todas las clases, vista y mounts.
- Prueba de catálogo con y sin módulos habilitados.
- Comprobación de permisos por grupo y de formatos de exportación.
- Verificación SQLite/MySQL de consultas agregadas.
- Comprobación de URL compartible con filtros.
- Revisión de rendimiento antes de introducir índices.

## Siguiente decisión

Cuando la primera entrega esté estable, elegir el primer módulo externo que se
integra al catálogo: Proyectos, Energía, Logística, RR. HH. u oftalmología.
