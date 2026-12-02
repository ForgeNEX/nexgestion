# Módulo Propuestas

## Objetivo

Generar propuestas comerciales usando:

- plantillas HTML editables por negocio,
- adjuntos PDF seleccionables,
- gestión de archivos desde Medios (elFinder), no por IDs manuales.

## Integración con Medios (feature oficial)

Este módulo usa Medios como backend documental.

Carpetas de trabajo:

- `uploads/media/propuestas/templates`
- `uploads/media/propuestas/adjuntos`

Comportamiento:

- Botón `Abrir Medios/Templates` abre Medios directamente en `propuestas/templates`.
- Botón `Abrir Medios/Adjuntos` abre Medios directamente en `propuestas/adjuntos`.
- Los selectores de plantilla y adjunto leen desde `core_media` (no desde archivos hardcodeados).

## Primera instalación (seed de plantillas)

Si `propuestas/templates` está vacío:

- se copian placeholders HTML desde:
  - `modules/proposals/templates/placeholders/`
- luego se indexan en `core_media`.

Placeholders incluidos:

- `template_placeholder_basica.html`
- `template_placeholder_moderno.html`

## Flujo recomendado de operación

1. Abrir creación de propuesta.
2. Cargar/editar plantillas HTML en `Medios/propuestas/templates`.
3. Cargar PDFs en `Medios/propuestas/adjuntos`.
4. Seleccionar plantilla y adjuntos desde los selectores.
5. Enviar/generar propuesta.

## Consideraciones técnicas

- Se registra `filename` al indexar en `core_media` (requerido en entornos con esquema estricto).
- Se normaliza `access_scope='public'` para recursos de propuestas.
- Se aplica fallback de MIME por extensión cuando falta detección robusta.

## UX

- No se exponen campos técnicos al usuario final.
- La gestión documental se hace por carpetas de negocio comprensibles.

