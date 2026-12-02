# Espacios de productividad

## Estado

Activo. La primera entrega introduce el shell persistente y conserva los accesos individuales para validar compatibilidad.

## Objetivo

Agrupar Trabajo, Pizarras, Notas, Anuncios, Formularios y Conocimiento bajo `Espacios`, sin duplicar las rutas, permisos, consultas ni acciones de sus módulos originales.

## Decisiones vigentes

- El dashboard de Espacios es una composición única y compacta: combina pulso, atención, formularios, conocimiento y accesos, y reutiliza los KPIs y gráficos ya existentes de Pizarras, Notas y Anuncios. Pizarras aporta selectivamente sus ECharts de vínculos CRM y colaboración. Todos sus bloques usan el editor oficial de layouts con scope propio; los editores locales se suprimen al alojarlos.
- El hero de Espacios permanece fijo. Cada módulo renderiza debajo su cabecera interna mediante `module_hero.php` o la cabecera equivalente de Formularios.
- La navegación interna viaja con `espacios_embed=1` y `espacios_area`; el router responde sobre `#espacios-module-content` y mantiene una URL de Espacios.
- La normalización visual usa el contrato de hero y CoreList. No se crearán variantes locales de botones, toolbars o estados para Espacios.
- El sidebar ClickUp de escritorio concentra Trabajo, Pizarras, Notas, Anuncios, Formularios y Conocimiento bajo Espacios. El sidebar legacy y móvil conserva los accesos independientes y sus dashboards.

## Próximos hitos

1. Extraer indicadores reutilizables de Tareas, Formularios y Conocimiento para ampliar el pulso sin repetir lógica de negocio.
2. Sustituir los botones locales restantes de cada cabecera por variantes semánticas comunes.
3. Probar operaciones mutantes, modales y retornos en cada área alojada.
4. Validar con usuarios la retirada gradual de accesos redundantes del sidebar.
