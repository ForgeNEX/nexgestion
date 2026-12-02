# Perfil operativo de prospectos

## Objetivo
Aplicar el patrón de perfil CRM a Prospectos sin duplicar datos ni romper HTMX: identidad y acciones compactas a la izquierda, widgets visuales en el centro y contexto vivo extensible a la derecha.

## Criterios de aceptación
- El panel izquierdo expone identidad, contacto, etiquetas y acciones de prospecto.
- El panel derecho se expande y contrae sin recarga completa, cargando su contenido desde `activity_quick`.
- El centro deja de contener formularios o listados operativos de interacción/tareas.
- Las extensiones pueden inyectar señales de solo lectura mediante un hook propio.

## Tareas
- [x] Auditar la vista de detalle y el endpoint de contexto existentes.
- [x] Reorganizar el detalle en el shell de tres zonas.
- [x] Convertir el endpoint rápido en contexto no duplicado y extensible.
- [x] Validar sintaxis y el diff.
