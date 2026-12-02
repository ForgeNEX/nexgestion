# Control de mantenimientos

Módulo staff para gestionar mantenimientos propios del tenant.

## UIX adoptada

- `CoreHero`: cabecera de la superficie.
- `CoreList v2`: listado, búsqueda, filtro por estado, ordenación y paginación.
- `CorePines`: alta y edición en modal responsive.
- `ui_field_classes`, `ui_field_label_classes` y `ui_button_classes`: piel oficial del CRM.
- `data-action-feedback`: feedback global del router tras acciones HTMX.
- `sidebar.main`: navegación primaria con fallback `href`.

## Datos

La tabla propia `cm_mantenimientos` contiene equipo, fecha, técnico responsable, coste en céntimos, estado y notas. No se consulta ni modifica ninguna tabla del core.

## Acciones

- `create_mantenimiento`: alta POST protegida.
- `update_mantenimiento`: edición POST protegida.
