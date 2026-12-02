# Plantillas PDF unificadas para Gestión

## Objetivo

Definir una familia de plantillas de documento con una estética común, logo y datos empresariales, que produzca el PDF de presupuestos, borradores, facturas y gastos a partir de los datos propios de cada tipo. La empresa elegirá una plantilla activa y todos sus documentos nuevos saldrán con ella.

## Tareas

- [x] Analizar `borrador.pdf`, `FRA-2026-035.pdf` y `PRE-2026-006.pdf`; extraer estructura, tipografía, márgenes, jerarquía visual, bloques fiscales y reglas por tipo de documento. → Verificado: los tres comparten la plantilla corporativa A4 de referencia.
- [x] Inventariar los campos y las fuentes reales de datos de presupuesto, gasto y facturación (empresa, logo, cliente, líneas, impuestos, vencimiento, notas y estado). → Verificado: `DocumentContext`, `core_budgets`, `core_expenses` y `billing_invoices` cubren las fuentes necesarias; Facturación ya conserva el snapshot inicial en `payload_json`.
- [x] Crear un catálogo de plantillas versionadas: una plantilla base por defecto, con tokens de marca (colores, logo, tipografía y acentos) y variantes semánticas para presupuesto, borrador/factura y gasto; la configuración elegirá plantilla sin duplicar renderizadores. → Verificado: `forge_classic_v1` resuelve como base corporativa y admite nuevas claves sin sustituir el renderer.
- [x] Extraer un renderer compartido HTML/CSS apto para impresión, reutilizando `src/Billing/DocumentRenderer.php` como punto de partida e incorporando logo y cabecera/pie corporativos. → Verificado: `DocumentExportService` adapta los tres tipos y los tokens de la instantánea controlan el renderer común.
- [ ] Sustituir las exportaciones jsPDF simplificadas de Gastos y Facturación por el renderer común y una generación PDF que conserve diseño, imágenes y saltos de página. → Verificar: las acciones no redirigen y descargan PDF con logo, empresa, cliente y líneas correctas.
- [ ] Adaptar Presupuestos al mismo contrato de plantilla, preservando su lógica comercial actual y corrigiendo la ausencia del logo. → Verificar: `PRE-2026-006` exportado mantiene la misma composición base y contiene el logo configurado.
- [ ] Añadir una preferencia de plantilla activa en la configuración de la empresa, con una base predeterminada; los nuevos documentos la usarán automáticamente sin ofrecer todavía un constructor visual. → Verificar: la plantilla seleccionada persiste y se aplica por defecto a nuevos presupuestos, borradores, facturas y gastos.
- [x] Guardar una instantánea de `template_key` y los tokens necesarios al crear cada documento, sin modificar documentos históricos si la empresa cambia la plantilla activa. → Verificado: Facturación la conserva en `payload_json`; Presupuestos y Gastos en `template_snapshot_json`, incluidas sus rutas de servicio.
- [ ] Validar visualmente en escritorio y móvil con documentos de una y varias líneas, logo ausente/presente, cliente sin datos fiscales, varias monedas e impuestos. → Verificar: PDF legible, sin desbordes, con totales y pie coherentes; ejecutar `php -l` y las pruebas de flujo disponibles.

## Hecho cuando

- [ ] Todos los PDFs de Gestión tienen identidad visual común y usan los datos correctos de su documento.
- [ ] Logo y datos de empresa/cliente se resuelven desde configuración, no se codifican en cada módulo.
- [ ] La plantilla activa de la empresa determina todos sus documentos nuevos, con una base extensible para añadir variantes futuras.
- [ ] La exportación de cada fila funciona sin navegar al dashboard.

## Notas

No se construirá un editor de plantillas en esta fase. La implementación empezará después de recibir los tres PDF de referencia; esos archivos determinan la especificación visual final. El renderer de facturación existente ya contiene una base reutilizable, mientras que las exportaciones actuales de gastos y facturación son provisionales y deben retirarse al completar la plantilla común.
